const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../js/workspace-context.js'), 'utf8');

function storage() {
    const data = new Map();
    return {
        get length() { return data.size; },
        key: index => [...data.keys()][index],
        getItem: key => data.get(key) ?? null,
        setItem: (key, value) => data.set(key, String(value)),
        removeItem: key => data.delete(key)
    };
}
const shared = storage();
function windowFor(mode, session = storage(), account = '1', explicit = true) {
    const calls = [];
    const navigations = [];
    const events = {};
    const context = {
        URL, Request, Headers, Promise, Set,
        HOA_WORKSPACE_BOOTSTRAP: {mode, account, association: 'association-A'},
        localStorage: shared, sessionStorage: session,
        location: {
            href: `https://test.local/pages/profiler_form.php${explicit ? '?hoa_mode=' + mode : ''}`,
            origin: 'https://test.local',
            assign: url => navigations.push(url),
            replace: url => navigations.push(url)
        },
        history: {replaceState(_state, _title, url) { context.location.href = url; }},
        addEventListener: (name, callback) => { events[name] = callback; },
        fetch: async (url, options) => {
            calls.push({url, options});
            return {ok: true, json: async () => ({success: true, isAuthorMode: options.headers.get('X-HOA-Mode') === 'author'})};
        }
    };
    context.window = context;
    vm.createContext(context);
    vm.runInContext(source, context);
    return {context, calls, navigations, events, session};
}

function modeToggleFor(mode, account = 'mode-preference') {
    const fixture = windowFor(mode, storage(), account);
    const {context} = fixture;
    const checkbox = {checked: mode === 'author', disabled: false};
    const alerts = [];
    let dialog;
    let optOut;
    Object.assign(context, {
        showDialog(options) {
            dialog = options;
            const input = options.modalTitleSuffix?.match(/<input\b[^>]*\btype="checkbox"[^>]*>/)?.[0];
            optOut = input ? {
                id: input.match(/\bid="([^"]+)"/)?.[1],
                checked: /\schecked(?=[\s=>])/.test(input)
            } : null;
        },
        closeDialog() { dialog = null; },
        validateModeSync() {},
        setTimeout() {},
        showAlert(message) { alerts.push(message); },
        event: {currentTarget: {closest: () => ({
            querySelector: selector => selector === `#${optOut?.id}` ? optOut : null
        })}}
    });
    const profiler = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
    const modeSwitch = profiler.match(/^        async function toggleAuthorMode\([\s\S]+?(?=^        function updateAuthorModeVisuals\()/m)[0];
    vm.runInContext(modeSwitch.replace(/<\?php.*?\?>/g, ''), context);
    return {
        ...fixture, checkbox, alerts,
        get dialog() { return dialog; },
        toggle() {
            checkbox.checked = mode === 'normal';
            return context.toggleAuthorMode(checkbox);
        },
        checkOptOut() { optOut.checked = true; },
        click(text) { return vm.runInContext(dialog.buttons.find(button => button.text === text).onclick, context); }
    };
}

(async () => {
    const normal = windowFor('normal');
    const author = windowFor('author');
    const anotherNormal = windowFor('normal');
    for (const [fixture, value] of [[normal, 'normal.md'], [author, 'template.md'], [anotherNormal, 'other.md']]) {
        fixture.context.HOAWorkspaceStorage.setItem('currentPathFile', value);
    }
    shared.setItem('isAuthorMode', 'true');
    shared.setItem('currentPathFile', 'obsolete-shared.md');
    assert.equal(normal.context.HOAWorkspaceStorage.getItem('isAuthorMode'), 'false');
    assert.equal(author.context.HOAWorkspaceStorage.getItem('isAuthorMode'), 'true');
    assert.equal(normal.context.HOAWorkspaceStorage.getItem('currentPathFile'), 'normal.md');
    assert.equal(author.context.HOAWorkspaceStorage.getItem('currentPathFile'), 'template.md');
    assert.equal(anotherNormal.context.HOAWorkspaceStorage.getItem('currentPathFile'), 'other.md');
    const refresh = windowFor('normal', normal.session);
    assert.equal(refresh.context.HOAWorkspaceStorage.getItem('currentPathFile'), 'normal.md');
    const otherAccount = windowFor('normal', normal.session, '2');
    assert.equal(otherAccount.context.HOAWorkspaceStorage.getItem('currentPathFile'), null);
    const sameTabAuthor = windowFor('author', normal.session);
    assert.equal(sameTabAuthor.context.HOAWorkspaceStorage.getItem('currentPathFile'), null);
    assert.throws(() => normal.context.HOAWorkspaceStorage.setItem('isAuthorMode', 'true'), /confirmed workspace/);

    const variantKey = 'publicationVariant_["association-A","Guide"]';
    normal.context.HOAWorkspaceStorage.setItem(variantKey, 'second');
    assert.equal(windowFor('normal').context.HOAWorkspaceStorage.getItem(variantKey), 'second',
        'Publication variants survive a new browser session.');
    assert.equal(author.context.HOAWorkspaceStorage.getItem(variantKey), null,
        'Publication variants are isolated by mode.');
    assert.equal(otherAccount.context.HOAWorkspaceStorage.getItem(variantKey), null,
        'Publication variants are isolated by account.');
    normal.context.HOAWorkspaceStorage.removeItem(variantKey);

    author.context.HOAWorkspaceStorage.setItem('hoakit_validated_templates_author', '{"Guide":{"validated":true}}');
    assert.equal(windowFor('author').context.HOAWorkspaceStorage.getItem('hoakit_validated_templates_author'),
        '{"Guide":{"validated":true}}', 'Author validation survives a new browser session.');
    assert.equal(windowFor('author', storage(), '2').context.HOAWorkspaceStorage.getItem('hoakit_validated_templates_author'),
        null, 'Persisted validation is scoped to the author account.');
    assert.equal(normal.context.HOAWorkspaceStorage.getItem('hoakit_validated_templates_author'), null,
        'Persisted author validation is isolated from normal mode.');
    author.context.HOAWorkspaceStorage.removeItem('hoakit_validated_templates_author');

    author.context.HOAWorkspaceStorage.setItem('lastSelectedTestProfile', 'Profile_A.json');
    const switchingAuthor = windowFor('author', author.session);
    await switchingAuthor.context.HOAWorkspace.switchMode(false);
    const switchedNormal = windowFor('normal', author.session);
    assert.equal(switchedNormal.context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), null,
        'Normal mode must not restore an author test profile.');
    await switchedNormal.context.HOAWorkspace.switchMode(true);
    const returnedAuthor = windowFor('author', author.session);
    assert.equal(returnedAuthor.context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), 'Profile_A.json',
        'Checkbox mode-switch navigation preserves the author selection.');
    const newAuthorTab = windowFor('author');
    assert.equal(newAuthorTab.context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), 'Profile_A.json',
        'A new tab or browser session restores the remembered author profile.');
    author.context.HOAWorkspaceStorage.setItem('lastSelectedTestProfile', 'Profile_B.json');
    assert.equal(newAuthorTab.context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), 'Profile_A.json',
        'Another window selecting a profile must not replace this tab selection.');
    assert.equal(windowFor('author', storage(), '2').context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), null,
        'Remembered profiles are account scoped.');
    author.context.HOAWorkspaceStorage.removeItem('lastSelectedTestProfile');
    assert.equal(windowFor('author').context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), null,
        'Explicit deselection clears the remembered preference.');
    const oldSession = storage();
    oldSession.setItem('hoa.workspace.v1:1:author:lastSelectedTestProfile', 'Legacy.json');
    assert.equal(windowFor('author', oldSession).context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), 'Legacy.json');
    assert.equal(windowFor('author').context.HOAWorkspaceStorage.getItem('lastSelectedTestProfile'), 'Legacy.json',
        'An existing tab selection migrates to the persistent preference.');
    windowFor('author', oldSession).context.HOAWorkspaceStorage.removeItem('lastSelectedTestProfile');

    await Promise.all([normal, author].map(({context}) =>
        context.hoaFetch('/docs_factory/utilities/file_functions.php', {method: 'POST', body: 'action=getFileList'})));
    for (const fixture of [normal, author]) {
        const headers = fixture.calls[0].options.headers;
        assert.equal(headers.get('X-HOA-Mode'), fixture.context.HOAWorkspace.mode);
        assert.equal(headers.get('X-HOA-Context'), '1');
        assert.equal(headers.get('X-HOA-Account'), '1');
        assert.equal(headers.get('X-HOA-Association'), fixture === normal ? 'association-A' : null);
        const image = new URL(fixture.context.hoaRequestUrl('/docs_factory/utilities/file_functions.php?action=getFile'));
        assert.equal(image.searchParams.get('hoa_mode'), fixture.context.HOAWorkspace.mode);
        assert.equal(image.searchParams.get('hoa_context'), '1');
        assert.equal(image.searchParams.get('hoa_account'), '1');
    }

    const recovery = windowFor('normal');
    const profiler = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
    const directorsStart = profiler.indexOf('        async function hoaDirectorsRequest(payload)');
    const directorsEnd = profiler.indexOf('        function directorsButton(', directorsStart);
    assert.ok(directorsStart >= 0 && directorsEnd > directorsStart);
    vm.runInContext(profiler.slice(directorsStart, directorsEnd), recovery.context);
    recovery.context.fetch = async (_url, {headers, body}) => {
        const request = JSON.parse(body);
        assert.equal(headers.get('X-HOA-Mode'), 'normal');
        assert.equal(headers.get('X-HOA-Context'), '1');
        assert.equal(headers.get('X-HOA-Account'), '1');
        const intended = request.action === 'mine' ? null : request.assn_ID;
        const authorized = headers.get('X-HOA-Association') === intended;
        return {ok: authorized, json: async () => ({
            success: authorized, associations: [{assn_id: 'association-B'}],
            error: authorized ? undefined : 'This request still names the previous association.'
        })};
    };
    const available = await recovery.context.hoaDirectorsRequest({action: 'mine'});
    assert.equal(available.associations[0].assn_id, 'association-B');
    await recovery.context.hoaDirectorsRequest({action: 'overview', assn_ID: available.associations[0].assn_id});
    assert.equal(recovery.context.hoaRequestHeaders()['x-hoa-association'], 'association-A',
        'An account-wide or targeted request does not change the loaded association.');
    const accountWide = new Request('https://test.local/docs_factory/utilities/association_directors.php', {
        method: 'POST', headers: {'Content-Type': 'application/json', 'X-HOA-Association': 'association-A'},
    });
    await recovery.context.hoaFetch(accountWide, {associationId: null, body: JSON.stringify({action: 'mine'})});

    author.context.fields = {assn_ID: {value: '(Not yet determined)'}};
    const editorSource = fs.readFileSync(path.join(__dirname, '../../pages/edit.php'), 'utf8');
    const imageUrls = editorSource.match(/const apiUrl = `[^`]*get_image_path\.php[^`]*`;/g);
    assert.equal(imageUrls.length, 2, 'picker and upload both resolve image paths');
    for (const fixture of [normal, author]) {
        Object.assign(fixture.context, {
            pathForAPI: 'Example/', assn_ID: 'association-A', assn_ID_upload: 'association-A'
        });
        for (const base of ['https://test.local/', 'https://test.local']) {
            fixture.context.apiUrlBase = base;
            for (const declaration of imageUrls) {
                const url = vm.runInContext(`(() => { ${declaration} return apiUrl; })()`, fixture.context);
                assert.equal(new URL(url).pathname, '/docs_factory/utilities/get_image_path.php');
                await fixture.context.hoaFetch(url);
                const headers = fixture.calls.at(-1).options.headers;
                assert.equal(headers.get('X-HOA-Mode'), fixture.context.HOAWorkspace.mode);
                assert.equal(headers.get('X-HOA-Context'), '1', 'image request carries context even with a trailing base slash');
            }
        }
    }
    assert.equal(author.context.hoaRequestHeaders()['x-hoa-association'], undefined, 'Uninitialized profile is not an association ID');
    author.context.fields.assn_ID.value = 'test-profile-association';
    assert.equal(author.context.hoaRequestHeaders()['x-hoa-association'], 'test-profile-association');
    await normal.context.hoaFetch('https://external.invalid/image.svg');
    assert.equal(normal.calls.at(-1).options.headers, undefined, 'No workspace headers are sent externally');
    assert.equal(normal.context.hoaRequestUrl('/image.svg'), 'https://test.local/image.svg');
    let xhrHeaders = {};
    normal.context.hoaOpenRequest({
        open() {},
        setRequestHeader: (key, value) => { xhrHeaders[key] = value; }
    }, 'POST', '/endpoint.php', false);
    assert.equal(xhrHeaders['x-hoa-mode'], 'normal');

    let finish;
    normal.context.fetch = (_url, options) => {
        if (String(_url).includes('sync_author_mode')) return Promise.resolve({
            ok: true, json: async () => ({success: true, isAuthorMode: options.headers.get('X-HOA-Mode') === 'author'})
        });
        return new Promise(resolve => { finish = resolve; });
    };
    const inFlight = normal.context.hoaFetch('/docs_factory/utilities/file_functions.php');
    const switching = normal.context.HOAWorkspace.switchMode(true);
    await Promise.resolve();
    assert.equal(normal.navigations.length, 0, 'Switch waits for in-flight requests');
    await assert.rejects(normal.context.hoaFetch('/docs_factory/utilities/file_functions.php'), /changing/);
    finish({ok: true});
    await inFlight;
    await switching;
    assert.equal(new URL(normal.navigations[0]).searchParams.get('hoa_mode'), 'author');
    assert.equal(author.context.HOAWorkspaceStorage.getItem('currentPathFile'), 'template.md');
    const restoredMode = windowFor('normal', normal.session, '1', false);
    assert.equal(new URL(restoredMode.navigations[0]).searchParams.get('hoa_mode'), 'author');
    assert.equal(restoredMode.context.HOAWorkspace.isLeaving(), true, 'A redirected page must not report cancelled startup requests');
    const staying = windowFor('normal');
    assert.equal(staying.context.HOAWorkspace.isLeaving(), false);
    staying.events.pagehide();
    assert.equal(staying.context.HOAWorkspace.isLeaving(), true, 'A reload cancels requests without a failure alert');
    staying.events.pageshow({persisted: true});
    assert.equal(staying.context.HOAWorkspace.isLeaving(), false, 'A page restored from the back-forward cache is active again');

    const failure = windowFor('normal');
    failure.context.fetch = async () => ({ok: false, json: async () => ({error: 'Author access removed'})});
    await assert.rejects(failure.context.HOAWorkspace.switchMode(true), /Author access removed/);
    assert.equal(failure.context.HOAWorkspace.mode, 'normal');
    assert.equal(failure.navigations.length, 0);

    const profile = windowFor('normal');
    profile.context.fields = {assn_ID: {value: 'association-A'}, assn_name: {value: 'Saved name'},
        restricted_commons: {type: 'checkbox_h', value: '', options: {patios: false}}};
    profile.context.HOAWorkspace.markProfileBaseline();
    profile.context.fields.restricted_commons.options.patios = true;
    assert.equal(profile.context.HOAWorkspace.hasProfileChanges(), true, 'Horizontal checkbox changes are unsaved profile changes');
    profile.context.fields.restricted_commons.options.patios = false;
    profile.context.fields.pub_title = {value: 'Publication metadata is not a profile edit'};
    assert.equal(profile.context.HOAWorkspace.hasProfileChanges(), false);
    profile.context.fields.assn_name.value = 'Unsaved name';
    assert.equal(profile.context.HOAWorkspace.hasProfileChanges(), true);
    await assert.rejects(profile.context.HOAWorkspace.switchMode(true), /Save your profile changes/);
    assert.equal(profile.navigations.length, 0, 'Unconfirmed profile edits cannot be lost to a reload');
    await profile.context.HOAWorkspace.switchMode(true, {discardProfile: true});
    assert.equal(profile.navigations.length, 1, 'Explicit discard allows the confirmed switch');

    const cancel = modeToggleFor('normal');
    await cancel.toggle();
    assert.equal(cancel.dialog.title, 'Switch to Author mode?');
    assert.match(cancel.dialog.modalTitleSuffix, /Don't show again/);
    assert.equal(cancel.dialog.dialogMsg,
        'Author Mode enables HOA professionals to create specialized templates users can select from the <strong><em>Create Documents</em></strong> menu, enabling creation of handbooks and documents customized for their specific associations.');
    cancel.checkOptOut();
    await cancel.click('Cancel');
    assert.equal(cancel.checkbox.checked, false);
    assert.equal(cancel.navigations.length, 0, 'Cancel does not switch modes');

    const leaveUnchecked = modeToggleFor('normal');
    await leaveUnchecked.toggle();
    await leaveUnchecked.click('Continue');
    assert.equal(leaveUnchecked.navigations.length, 1, 'Continue switches even with the option unchecked');

    const rejected = modeToggleFor('normal');
    rejected.context.fetch = async () => ({ok: false, json: async () => ({error: 'Author access removed'})});
    await rejected.toggle();
    rejected.checkOptOut();
    await rejected.click('Continue');
    assert.deepEqual(rejected.alerts, ['Author access removed']);
    assert.equal(rejected.checkbox.checked, false);

    const optIn = modeToggleFor('normal');
    await optIn.toggle();
    optIn.checkOptOut();
    await optIn.click('Continue');
    assert.equal(optIn.navigations.length, 1);

    const repeat = modeToggleFor('normal');
    await repeat.toggle();
    assert.equal(repeat.dialog, undefined, 'The same account skips the prompt in a new browser session');
    assert.equal(new URL(repeat.navigations[0]).searchParams.get('hoa_mode'), 'author');

    const dirtyProfile = modeToggleFor('normal');
    dirtyProfile.context.fields = {assn_name: {value: 'Saved name'}};
    dirtyProfile.context.HOAWorkspace.markProfileBaseline();
    dirtyProfile.context.fields.assn_name.value = 'Unsaved name';
    await dirtyProfile.toggle();
    assert.match(dirtyProfile.dialog.dialogMsg, /Your profile has unsaved changes/);
    assert.ok(dirtyProfile.dialog.buttons.some(button => button.text === 'Discard Profile Changes & Switch'));
    assert.equal(dirtyProfile.navigations.length, 0, 'The opt-out never discards profile changes');

    const dirtyDocument = modeToggleFor('normal');
    dirtyDocument.context.isDocumentChanged = true;
    await dirtyDocument.toggle();
    assert.equal(dirtyDocument.dialog.title, 'Close Document to Switch Mode');
    assert.equal(dirtyDocument.navigations.length, 0, 'The opt-out never dismisses the document warning');

    const backToNormal = modeToggleFor('author');
    await backToNormal.toggle();
    assert.equal(backToNormal.dialog, undefined, 'Returning to Normal mode does not prompt for confirmation');
    assert.equal(new URL(backToNormal.navigations[0]).searchParams.get('hoa_mode'), 'normal');

    const authorProfile = modeToggleFor('author');
    authorProfile.context.fields = {assn_name: {value: 'Saved name'}};
    authorProfile.context.HOAWorkspace.markProfileBaseline();
    authorProfile.context.fields.assn_name.value = 'Unsaved name';
    await authorProfile.toggle();
    assert.equal(authorProfile.dialog.title, 'Unsaved profile changes');
    await authorProfile.click('Cancel');
    assert.equal(authorProfile.checkbox.checked, true);
    assert.equal(authorProfile.navigations.length, 0, 'Cancel preserves the unsaved author profile');
    await authorProfile.toggle();
    await authorProfile.click('Discard Profile Changes & Switch');
    assert.equal(new URL(authorProfile.navigations[0]).searchParams.get('hoa_mode'), 'normal');

    const authorDocument = modeToggleFor('author');
    authorDocument.context.isDocumentChanged = true;
    let documentClosed = false;
    authorDocument.context.clearEditor = () => { documentClosed = true; };
    await authorDocument.toggle();
    assert.equal(authorDocument.dialog.title, 'Close Document to Switch Mode');
    assert.equal(authorDocument.navigations.length, 0, 'An unsaved document still needs an explicit choice');
    await authorDocument.click('Discard Changes & Switch Mode');
    assert.equal(documentClosed, true);
    assert.equal(authorDocument.dialog, null, 'No second confirmation after resolving the open document');
    assert.equal(new URL(authorDocument.navigations[0]).searchParams.get('hoa_mode'), 'normal');

    const anotherUser = modeToggleFor('normal', 'another-mode-preference');
    await anotherUser.toggle();
    assert.equal(anotherUser.dialog.title, 'Switch to Author mode?', 'The opt-out is isolated by account');

    const failedSave = windowFor('normal');
    let failSave;
    failedSave.context.fetch = () => new Promise(resolve => { failSave = resolve; });
    const saving = failedSave.context.hoaFetch('/docs_factory/utilities/file_functions.php', {method: 'POST'});
    const blockedSwitch = failedSave.context.HOAWorkspace.switchMode(true);
    failSave({ok: false, status: 500});
    await saving;
    await assert.rejects(blockedSwitch, /pending operation failed/);
    assert.equal(failedSave.navigations.length, 0, 'A failed in-flight write cannot be hidden by navigation');

    normal.events.storage({key: 'hoa.logout'});
    assert.equal(normal.session.length, 0);
    assert.equal(normal.navigations.at(-1), '/pages/login.php');
    console.log('PASS window/account/mode storage isolation, refresh, request transports, safe switching, confirmation opt-out, errors, and logout');
})().catch(error => { console.error(error); process.exitCode = 1; });
