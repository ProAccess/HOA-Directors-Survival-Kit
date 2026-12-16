const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const editor = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
function section(source, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    return source.slice(from, to).replace(/<\?php[\s\S]*?\?>/g, '/endpoint');
}
const stored = new Map();
const requests = [];
const alerts = [];
let publicationLoads = 0;
const context = vm.createContext({
    console: { log() {}, error() {} },
    HOAProfileHelp: {refresh() {}},
    profileValidation: {invalidate() {}},
    checkSectionsVerified() {},
    FormData,
    fields: { assn_ID: { value: 'test' }, assn_name: { value: '' } },
    HOAWorkspaceStorage: {
        getItem: key => stored.get(key) || null,
        setItem: (key, value) => stored.set(key, value)
    },
    HOAWorkspace: { markProfileBaseline() {} },
    resolveProfileAssociationId: () => 'test',
    hoaFetch: (_url, options) => new Promise(resolve => {
        requests.push({ filename: options.body.get('filename'), resolve });
    }),
    assignFields(data) {
        context.fields.assn_name.value = data.assn_name.value;
    },
    applyTestProfileAssnId() {},
    refreshAllFieldDisableStates() {},
    closeDialog() {},
    updateProfileLastSaved() {},
    setCurrentTestProfile: filename => { context.currentProfile = { filename }; },
    getCurrentTestProfile: () => context.currentProfile,
    updateProfileContextIndicators() {},
    updateProfileSelectorDisplay() {},
    Logger: { verbose() {}, debug() {} },
    showAlert: message => alerts.push(message),
    document: { getElementById: () => null },
    isCurrentlyInAuthorMode: () => true,
    HOAAuthorPublication: { consumeReturn: () => false },
    loadPublicationsForPublishing: async () => { publicationLoads++; },
    initializeFormTooltips() {},
    updateConditionalFieldsVisibility() {},
    updatePackagePublishTemplateDisplay() {},
    setProfileDataLoaded() {}
});
context.window = context;
vm.runInContext(section(profiler, '        let resolveProfileFieldsReady;', '        let hydratedTestProfileFilename = null;') +
    'let hydratedTestProfileFilename = null;', context);
vm.runInContext(section(profiler, '        function loadTestProfile(filename', '        function clearFormForNewTestProfile()'), context);
vm.runInContext(section(publish, '    async function onPublishTabActivated()', '    /**\n     * Download a file securely'), context);
vm.runInContext(section(editor, '        async function loadProfileData(filename)', '        // Ensure Dev-profiles'), context);
vm.runInContext(section(profiler, '        async function populateGlobalProfileSelector()', '        /**\n         * Update display to show currently loaded profile'), context);
const tick = () => new Promise(resolve => setImmediate(resolve));
const respond = (request, name) => request.resolve({
    ok: true, json: async () => ({ success: true, profileData: { assn_name: { value: name } } })
});
async function run() {
    const first = context.loadTestProfile('A.json');
    assert.equal(context.loadTestProfile('A.json'), first, 'same profile shares the actual pending promise');
    await tick();
    assert.equal(requests.length, 0, 'profile fetch waits for field initialization');
    vm.runInContext('resolveProfileFieldsReady()', context);
    await tick();
    const publishing = context.onPublishTabActivated();
    await tick();
    assert.equal(publicationLoads, 0, 'Publish waits for hydration');
    respond(requests[0], 'Association A');
    await first;
    await publishing;
    assert.equal(publicationLoads, 1);
    context.fields.assn_name.value = 'Unsaved edit';
    await context.onPublishTabActivated();
    assert.equal(requests.length, 1, 'returning to Publish does not reload a hydrated profile');
    assert.equal(context.fields.assn_name.value, 'Unsaved edit');
    const old = context.loadTestProfile('A.json');
    const latest = context.loadTestProfile('B.json');
    await tick();
    respond(requests[2], 'Association B');
    await latest;
    respond(requests[1], 'Old A');
    assert.equal(await old, null);
    assert.equal(context.fields.assn_name.value, 'Association B', 'late response cannot replace the latest choice');
    assert.equal(context.currentProfile.filename, 'B.json');
    const failure = context.loadTestProfile('C.json');
    await tick();
    const beforeFailedPublish = publicationLoads;
    const failedPublish = context.onPublishTabActivated();
    requests[3].resolve({ ok: false, status: 500 });
    await assert.rejects(failure, /500/);
    await assert.rejects(failedPublish, /500/);
    assert.equal(publicationLoads, beforeFailedPublish, 'failed hydration blocks Publish initialization');
    assert.equal(alerts.length, 1, 'load failures are visible');
    const retry = context.loadTestProfile('C.json');
    await tick();
    respond(requests[4], 'Association C');
    await retry;
    assert.equal(context.fields.assn_name.value, 'Association C', 'failed request does not leave a stuck loading flag');
    const editorLoad = context.loadProfileData('D.json');
    await tick();
    respond(requests[5], 'Association D');
    await editorLoad;
    assert.equal(context.fields.assn_name.value, 'Association D', 'editor uses authoritative field hydration');
    const dropdown = {
        value: '',
        innerHTML: '',
        appendChild(option) {
            if (option.selected) this.value = option.value;
        }
    };
    context.document = {
        getElementById: id => id === 'globalTestProfileSelect' ? dropdown : null,
        createElement: () => ({})
    };
    context.getTestProfiles = async () => [{filename: 'D.json', displayName: 'Association D'}];
    vm.runInContext('hydratedTestProfileFilename = null', context);
    const restoration = context.populateGlobalProfileSelector();
    await tick();
    assert.equal(dropdown.value, 'D.json', 'selector restores the remembered profile after author-mode entry');
    respond(requests[6], 'Restored Association D');
    await restoration;
    assert.equal(context.fields.assn_name.value, 'Restored Association D', 'restoration hydrates the actual form, not just the dropdown');
    assert.equal(context.currentProfile.filename, 'D.json');
    console.log('PASS profile initialization barrier, shared promises, Publish readiness, unsaved edits, stale loads, failures, and editor hydration');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
