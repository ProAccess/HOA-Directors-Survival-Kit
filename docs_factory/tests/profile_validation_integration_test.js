const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const clientSource = fs.readFileSync(path.join(root, 'js/profile-validation.js'), 'utf8');
const requests = [];
const errors = [];
let authorMode = false;
const elements = new Map();
for (const id of ['profileValidationStatus', 'profileValidationRetry', 'genDocsButton']) {
    elements.set(id, {
        textContent: '', hidden: false, disabled: true,
        classList: {add() {}, remove() {}},
        setAttribute(name) { if (name === 'disabled') this.disabled = true; },
        removeAttribute(name) { if (name === 'disabled') this.disabled = false; },
    });
}
const context = vm.createContext({
    AbortController, setTimeout, clearTimeout,
    console: {error: (...args) => errors.push(args)},
    document: {getElementById: id => elements.get(id) || null},
    fields: {name: {value: 'Alice'}},
    formsdata: {},
    sectionNames: ['setup', 'profile'],
    HOAProfileHelp: {snapshot: fields => ({values: {name: fields.name.value}})},
    isAuthorMode: () => authorMode,
    getCurrentTestProfile: () => null,
    hoaFetch: (_url, options) => new Promise((resolve, reject) => {
        requests.push({resolve, reject, options});
        options.signal.addEventListener('abort', () => reject(new Error('aborted')), {once: true});
    }),
    profileFieldsReady: Promise.resolve(),
    isProfileComplete: false,
    formVerifiedAtLeastOnce: false,
    currentActiveActivity: 'profile',
    updateButtonStates() {},
    confetti() {},
});
context.window = context;
vm.runInContext(clientSource, context);
const configStart = source.indexOf('        let activeTestProfileLoad = null;');
const configEnd = source.indexOf('        HOAProfileHelp.configure(', configStart);
assert.ok(configStart >= 0 && configEnd > configStart);
vm.runInContext(source.slice(configStart, configEnd), context);
const helpersStart = source.indexOf('        async function getCurrentProfileValidation()');
const helpersEnd = source.indexOf('        /*         function goBack()', helpersStart);
assert.ok(helpersStart >= 0 && helpersEnd > helpersStart);
vm.runInContext(source.slice(helpersStart, helpersEnd), context);
let latestMessage = '';
context.app = {$refs: {theSection: [{section_key: 'setup'}, {
    section_key: 'profile',
    applySectionValidation(results) {
        latestMessage = results.name.message;
        return results.name.status === 'valid' ? 0 : 1;
    },
}]}};
const reply = (index, status, message) => requests[index].resolve({
    ok: true, json: async () => ({success: true, results: {name: {status, message}}}),
});
const flush = () => new Promise(resolve => setImmediate(resolve));

async function run() {
    const first = context.checkSectionsVerified(false);
    await flush();
    assert.equal(requests.length, 1);
    assert.equal(context.profileValidationIsCurrent(), false);
    assert.equal(elements.get('genDocsButton').disabled, true);
    assert.match(elements.get('profileValidationStatus').textContent, /Checking/);
    reply(0, 'valid', '');
    assert.equal(await first, true);
    assert.equal(context.isProfileComplete, true);
    assert.equal(elements.get('genDocsButton').disabled, false);
    const section = context.app.$refs.theSection.pop();
    assert.equal(context.profileValidationIsCurrent(), false, 'A partially rendered form cannot be treated as complete.');
    context.app.$refs.theSection.push(section);
    errors.length = 0;

    context.fields.name.value = 'Changed';
    assert.equal(context.profileValidationIsCurrent(), false, 'A change blocks creation before the Vue watcher runs.');
    const old = context.checkSectionsVerified(false);
    await flush();
    context.fields.name.value = 'New';
    const current = context.checkSectionsVerified(false);
    await flush();
    assert.equal(await old, false);
    reply(2, 'invalid', 'Required.');
    assert.equal(await current, false);
    assert.equal(latestMessage, 'Required.');
    assert.equal(context.isProfileComplete, false);

    context.fields.name.value = 'Valid again';
    const failing = context.checkSectionsVerified(false);
    await flush();
    requests[3].reject(new Error('network'));
    assert.equal(await failing, false);
    assert.equal(errors.length, 1, 'Transport failures must be logged.');
    assert.equal(elements.get('profileValidationRetry').hidden, false);
    assert.match(elements.get('profileValidationStatus').textContent, /try again/i);
    assert.equal(context.profileValidationIsCurrent(), false);
    const retry = context.checkSectionsVerified(false);
    await flush();
    reply(4, 'valid', '');
    assert.equal(await retry, true);
    assert.equal(elements.get('profileValidationRetry').hidden, true);
    assert.equal(context.isProfileComplete, true);

    authorMode = true;
    assert.equal(context.profileValidationIsCurrent(), false, 'Changing mode invalidates identical values.');
    authorMode = false;
    const restored = context.checkSectionsVerified(false);
    await flush();
    reply(5, 'valid', '');
    assert.equal(await restored, true);
    vm.runInContext('testProfileLoadVersion++', context);
    assert.equal(context.profileValidationIsCurrent(), false, 'Switching profiles invalidates identical values.');
    const loading = vm.runInContext('activeTestProfileLoad = {filename: "next"}; checkSectionsVerified(false)', context);
    assert.equal(await loading, false);
    assert.equal(requests.length, 6, 'Validation must wait for profile hydration.');

    const agreementStart = generate.indexOf('    const agreeAction = () => {');
    const agreementEnd = generate.indexOf('    function registerAgree(', agreementStart);
    assert.ok(agreementStart >= 0 && agreementEnd > agreementStart);
    const agreementEvents = [];
    const agreement = vm.createContext({
        canCreateDocument: true,
        profileValidationIsCurrent: () => false,
        closeDialog: () => agreementEvents.push('close'),
        disableGenDocsButton: () => agreementEvents.push('disable'),
        checkSectionsVerified: () => agreementEvents.push('recheck'),
        updateErrorMessage: message => agreementEvents.push(message),
    });
    vm.runInContext(generate.slice(agreementStart, agreementEnd) + '\nthis.agreeAction = agreeAction;', agreement);
    agreement.agreeAction();
    assert.deepEqual(agreementEvents.slice(0, 3), ['close', 'disable', 'recheck']);
    assert.match(agreementEvents[3], /verify your current association profile/i);

    const loadStart = source.indexOf('        // A remembered ID that this browser may no longer use');
    const loadEnd = source.indexOf('        //=============== Load profile from association ID', loadStart);
    assert.ok(loadStart >= 0 && loadEnd > loadStart);
    const loads = [];
    const assigned = [];
    const timers = [];
    const saves = [];
    let activeAssociation = 'revoked';
    let baseline;
    let loadRechecks = 0;
    const alerts = [];
    const loadContext = vm.createContext({
        URLSearchParams, Date, Number,
        console: {log() {}, error() {}},
        normalProfileLoadActive: false, normalProfileLoadVersion: 0,
        profileValidation: {invalidate() {}},
        hoaFetch: (_url, options) => new Promise(resolve => loads.push({resolve, options})),
        document: {getElementById: () => null},
        assignFields: data => { assigned.push(data.name); loadContext.fields.name.value = data.name; },
        refreshAllDependentSelectFields() {}, refreshAllFieldDisableStates() {},
        fields: {name: {value: 'Revoked profile'}, assn_ID: {value: 'revoked'}}, setCookie() {},
        formsdata: {setup: {assn_ID: {default_value: '(Not yet determined)'}}},
        escapeHtml: value => String(value).replaceAll('<', '&lt;'),
        showAlert: (message, title) => alerts.push([message, title]),
        window: {HOA_WORKSPACE_BOOTSTRAP: {account: null}},
        HOAWorkspaceStorage: {
            setItem: (_key, value) => { activeAssociation = value; },
            getItem: () => activeAssociation,
            removeItem: () => { activeAssociation = null; },
        },
        updateProfileLastSaved() {},
        HOAWorkspace: {
            markProfileBaseline: () => { baseline = loadContext.fields.name.value; },
            hasProfileChanges: () => loadContext.fields.name.value !== baseline,
            profileFingerprint: () => loadContext.fields.name.value,
        },
        isAuthorMode: () => false,
        setInterval: callback => timers.push(callback),
        computeAssnIdFromFields: () => 'later',
        saveUserProfile: (fields, options) => saves.push([fields.name.value, options.automatic]),
        checkSectionsVerified: () => loadRechecks++,
    });
    const autoSaveStart = source.indexOf('        let profileAutoSaveTimerId = null;');
    const autoSaveEnd = source.indexOf('        //=============== Code to save user-entered form fields', autoSaveStart);
    assert.ok(autoSaveStart >= 0 && autoSaveEnd > autoSaveStart);
    vm.runInContext(source.slice(autoSaveStart, autoSaveEnd).replace(/<\?php.*?\?>/g, '10'), loadContext);
    vm.runInContext(source.slice(loadStart, loadEnd), loadContext);
    const denied = loadContext.loadJsonProfile('revoked');
    loads[0].resolve({ok: false, json: async () => ({accessDenied: true, message: 'Access denied.'})});
    assert.equal(await denied, false);
    assert.equal(timers.length, 0, 'A refused load does not restart autosave.');
    assert.equal(loadContext.fields.assn_ID.value, 'revoked', 'A manually requested ID is left for the user to correct.');
    assert.equal(activeAssociation, 'revoked');

    const rememberedDenial = 'This association\'s profile belongs to registered directors. Sign in to use it.';
    const remembered = loadContext.loadJsonProfile('revoked', {remembered: true});
    loads[1].resolve({ok: false, json: async () => ({accessDenied: true, message: rememberedDenial})});
    assert.equal(await remembered, false);
    assert.equal(loadContext.fields.assn_ID.value, '(Not yet determined)',
        'A denied remembered association no longer names itself on catalog and publishing requests.');
    assert.equal(activeAssociation, null, 'The tab forgets the denied association; the cookie still reopens it after sign-in.');
    const [rememberedAlert, rememberedTitle] = alerts.at(-1);
    assert.equal(rememberedTitle, 'Sign in to open your profile', 'A signed-out visitor is asked to sign in first.');
    assert.ok(rememberedAlert.includes('remembered association revoked') && rememberedAlert.includes(rememberedDenial),
        'The visitor sees which remembered association failed and the server\'s reason.');
    assert.ok(rememberedAlert.includes('Login/New account') && !rememberedAlert.includes('Load Profile'));
    loadContext.window.HOA_WORKSPACE_BOOTSTRAP.account = 12;
    loadContext.fields.assn_ID.value = 'revoked';
    const signedInDenial = loadContext.loadJsonProfile('revoked', {remembered: true});
    loads[2].resolve({ok: false, json: async () => ({accessDenied: true, message: 'Your account does not have access.'})});
    assert.equal(await signedInDenial, false);
    assert.equal(alerts.at(-1)[1], 'Saved profile not opened');
    assert.match(alerts.at(-1)[0], /Load Profile/, 'A signed-in user is directed to an association they can access.');

    // The Load Profile dialog shows the reason, but the denied remembered ID is still forgotten.
    const dialogError = {textContent: ''};
    loadContext.document.getElementById = id => (id === 'loadMsg_red' ? dialogError : null);
    loadContext.fields.assn_ID.value = 'revoked';
    activeAssociation = 'revoked';
    const alertCount = alerts.length;
    const deniedWithDialog = loadContext.loadJsonProfile('revoked', {remembered: true});
    loads[3].resolve({ok: false, json: async () => ({accessDenied: true, message: 'Denied while dialog open.'})});
    assert.equal(await deniedWithDialog, false);
    assert.equal(dialogError.textContent, 'Denied while dialog open.');
    assert.equal(loadContext.fields.assn_ID.value, '(Not yet determined)', 'The open dialog does not keep a denied ID in the fields.');
    assert.equal(activeAssociation, null, 'The open dialog does not keep a denied ID in tab storage.');
    assert.equal(alerts.length, alertCount, 'The dialog already shows the reason, so no alert is added.');
    loadContext.document.getElementById = () => null;

    // A denial body read after a newer load of the same profile succeeds must not undo that load.
    loadContext.fields.assn_ID.value = 'revoked';
    activeAssociation = 'revoked';
    let releaseDenial;
    const staleDenial = loadContext.loadJsonProfile('revoked', {remembered: true});
    loads[4].resolve({ok: false, json: () => new Promise(resolve => { releaseDenial = resolve; })});
    await new Promise(resolve => setImmediate(resolve));
    const newer = loadContext.loadJsonProfile('revoked');
    loads[5].resolve({ok: true, json: async () => ({name: 'Restored profile'}), headers: {get: () => null}});
    assert.equal(await newer, true);
    releaseDenial({accessDenied: true, message: 'Stale denial.'});
    assert.equal(await staleDenial, null);
    assert.equal(loadContext.fields.assn_ID.value, 'revoked', 'A stale denial leaves the newer profile\'s ID in place.');
    assert.equal(activeAssociation, 'revoked', 'A stale denial leaves the newer profile in tab storage.');
    assert.equal(alerts.length, alertCount, 'A stale denial shows no alert.');
    assigned.length = 0;
    timers.length = 0;
    vm.runInContext('profileAutoSaveTimerId = null;', loadContext);
    loadRechecks = 0;
    loads.splice(3, 3);

    loads.splice(0, 2); // Keep the later request indexes below unchanged.
    activeAssociation = 'revoked';
    const earlier = loadContext.loadJsonProfile('earlier');
    const later = loadContext.loadJsonProfile('later');
    loads[2].resolve({ok: true, json: async () => ({name: 'later'}), headers: {get: () => null}});
    assert.equal(await later, true);
    assert.equal(loadRechecks, 1, 'The latest profile does not wait for an obsolete request.');
    assert.equal(timers.length, 1, 'A successful reload restarts autosave.');
    assert.equal(loads[2].options.associationId, 'later', 'Load addresses the target, not the revoked association.');
    assert.equal(loads[2].options.body.get('assn_ID'), 'later');
    timers[0]();
    assert.equal(saves.length, 0, 'The freshly loaded values are not automatically written back.');
    loadContext.fields.name.value = 'Updated profile';
    timers[0]();
    assert.equal(saves.length, 0, 'An unsettled edit is not saved.');
    timers[0]();
    assert.deepEqual(saves, [['Updated profile', true]], 'The timer saves subsequent edits to the loaded profile.');
    loads[1].resolve({ok: true, json: async () => ({name: 'earlier'}), headers: {get: () => null}});
    assert.equal(await earlier, null);
    assert.deepEqual(assigned, ['later'], 'An older profile response cannot overwrite a newer profile.');
    assert.equal(loadRechecks, 1, 'An obsolete response does not trigger another validation.');
    assert.equal(timers.length, 1, 'An obsolete response does not start another timer.');
    console.log('PASS profile validation UI state, stale snapshots, retry, and profile-switch gating');

    // Startup can ask for the remembered association before formfields.json has loaded.
    const cookieStart = source.indexOf('        // Before formfields.json loads there is no field');
    const cookieEnd = source.indexOf('        // Shows when the profile on screen was last saved', cookieStart);
    const stored = new Map([['assn_ID', '123456789012ASSOCI']]);
    const early = vm.createContext({
        formsdata: {}, isAuthorMode: () => false, document: {cookie: ''}, console,
        HOAWorkspaceStorage: {getItem: key => stored.get(key) ?? null, setItem: (key, value) => stored.set(key, value)}
    });
    vm.runInContext(source.slice(cookieStart, cookieEnd), early);
    assert.equal(early.loadCookie(), '123456789012ASSOCI', 'The remembered ID is available before the profile form loads.');
    stored.clear();
    early.document.cookie = 'assn_ID=123456789012COOKIE';
    early.formsdata = {setup: {assn_ID: {value: ''}}};
    assert.equal(early.loadCookie(), '123456789012COOKIE');
    assert.equal(early.formsdata.setup.assn_ID.value, '123456789012COOKIE', 'A loaded form shows the remembered ID.');

    const modeStart = source.indexOf('        function onAuthorModeChanged(isAuthorMode)');
    const modeEnd = source.indexOf('        // DISABLED: setupTestDataIfNeeded()', modeStart);
    const startupLoads = [];
    const startup = vm.createContext({
        updateProgressButtonSvgs() {}, updateButtonClickHandlers() {}, clearCurrentTestProfile() {},
        updateProfileContextIndicators() {}, updateAuthorModeUI() {}, console, window: {},
        loadCookie: () => '123456789012ASSOCI', loadJsonProfile: id => startupLoads.push(id)
    });
    vm.runInContext(source.slice(modeStart, modeEnd), startup);
    startup.onAuthorModeChanged(false);
    assert.deepEqual(startupLoads, [], 'The startup mode notice leaves profile loading to the startup auto-load.');
    assert.equal(source.match(/loadJsonProfile\([^)]*remembered: true/g)?.length, 1,
        'Startup opens the remembered profile once; a second load would discard the first response.');
    console.log('PASS remembered association startup does not depend on the profile form being loaded');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
