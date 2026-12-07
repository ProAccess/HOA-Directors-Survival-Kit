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
    console.log('PASS window/account/mode storage isolation, refresh, request transports, safe switching, errors, and logout');
})().catch(error => { console.error(error); process.exitCode = 1; });
