const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const functions = ['normalizeValidationPath', 'getTemplateOutputStorageKey', 'findTemplateOutputFileInfo',
    'previewTemplate', 'downloadTemplate'].map(name => {
    const start = source.search(new RegExp(`^    (?:async )?function ${name}\\(`, 'm'));
    const end = source.indexOf('\n    }', start) + '\n    }'.length;
    assert.ok(start >= 0 && end > start);
    return source.slice(start, end);
}).join('\n');
const folder = 'Directors_Handbook';
const root = 'Directors Handbook core.md';
const relative = `${folder}/Directors Handbook core.pdf`;
const storage = new Map();
const requests = [];
const previews = [];
const reservations = [];
const blockedUrls = [];
const downloads = [];
const statuses = [];
let runtime = { isAuthorMode: true, fileUserId: '7' };
let reply = { success: true, exists: true };
let httpStatus = 200;
let networkError = null;
let blocked = false;
let selectedFormat = 'pdf';
const context = vm.createContext({
    FormData,
    fields: { assn_ID: { value: '940437614505CPLAKE' } }, // author_id deliberately absent
    document: { querySelector: () => ({ querySelector: () => ({ value: selectedFormat }), dataset: {} }) },
    HOAWorkspaceStorage: {
        getItem: key => storage.get(key) || null,
        setItem: (key, value) => storage.set(key, value)
    },
    getCoverRuntimeContext: () => runtime,
    getCurrentModeForStorage: () => runtime.isAuthorMode ? 'author' : 'normal',
    appendExplicitModeFlags: (data, mode) => {
        data.append('isAuthorMode', String(mode));
        data.append('forceAuthorMode', String(mode));
    },
    hoaFetch: async (_url, { body }) => {
        requests.push(Object.fromEntries(body));
        if (networkError) throw networkError;
        return { ok: httpStatus === 200, status: httpStatus, json: async () => reply };
    },
    HOAPreviewWindow: {
        reserve: ({ portrait } = {}) => {
            const state = { closed: false, shown: false, portrait };
            reservations.push(state);
            return {
                show: url => { previews.push([url]); state.shown = !blocked; return !blocked; },
                closePending: () => { if (!state.shown) state.closed = true; }
            };
        },
        publicationUrl: (filePath, fileName, format) => format === 'html' ? filePath : `viewer:${filePath}`
    },
    showPopupBlockedDialog: url => blockedUrls.push(url),
    downloadFileSecurely: async (...args) => downloads.push(args),
    recordDownload: async () => {},
    showProcessingStatusInTemplateRow: (_id, message) => statuses.push(message),
    showFileNotFoundInRow: (_id, format, action) => statuses.push(`missing ${format} ${action}`),
    escapeHtml: text => text.replace(/</g, '&lt;').replace(/>/g, '&gt;'),
    console: { log() {}, error() {} }
});
vm.runInContext(functions, context);

async function main() {
    const firstPreview = context.previewTemplate(folder, root);
    assert.equal(reservations.length, 1, 'reserve synchronously before output lookup completes');
    assert.equal(reservations[0].portrait, true, 'reopening a publication uses the portrait preview');
    await firstPreview;
    assert.equal(requests[0].assn_ID, '7', 'uses author session, not association profile');
    assert.equal(requests[0].forceAuthorMode, 'true');
    assert.equal(requests[0].filePathRelative, relative, 'uses selected entry basename, not folder title');
    assert.equal(previews[0][0], `viewer:/docs_factory/authorfiles/7/templates/${relative}`);
    assert.equal(reservations[0].shown, true);
    assert.equal(reservations[0].closed, false);
    await context.downloadTemplate(folder, root);
    assert.equal(downloads[0][0], relative);
    assert.equal(requests.length, 1, 'existing cached output still reused');

    storage.clear();
    await context.downloadTemplate(folder, root);
    assert.equal(downloads[1][0], relative, 'cold-cache download also uses session identity');
    storage.clear();
    runtime = { isAuthorMode: false, fileUserId: '940437614505CPLAKE' };
    await context.previewTemplate(folder, `${folder}/${root}`);
    assert.equal(requests.at(-1).forceAuthorMode, 'false');
    assert.equal(previews.at(-1)[0], `viewer:/docs_factory/userfiles/940437614505CPLAKE/documents/${relative}`);

    storage.clear();
    selectedFormat = 'html';
    await context.previewTemplate(folder, root);
    assert.equal(previews.at(-1)[0], `/docs_factory/userfiles/940437614505CPLAKE/documents/${folder}/Directors Handbook core.html`);
    blocked = true;
    await context.previewTemplate(folder, root);
    assert.equal(blockedUrls.at(-1), previews.at(-1)[0]);
    assert.equal(reservations.at(-1).closed, true, 'blocked preview closes pending reservation');
    blocked = false;
    selectedFormat = 'docx';
    const beforeDocx = reservations.length;
    reply = { success: true, exists: false };
    await context.previewTemplate(folder, root);
    assert.equal(reservations.length, beforeDocx, 'Word does not reserve a preview window');
    reply = { success: true, exists: true };
    selectedFormat = 'pdf';

    for (const name of ['previewTemplate', 'downloadTemplate']) {
        storage.clear();
        runtime = { isAuthorMode: true, fileUserId: '' };
        const before = requests.length;
        await context[name](folder, root);
        assert.match(statuses.at(-1), /Author session is unavailable/);
        assert.equal(requests.length, before, 'missing author never defaults to author 1');

        runtime.fileUserId = '7';
        reply = { success: true, exists: false };
        await context[name](folder, root);
        assert.match(statuses.at(-1), /missing pdf/);
        if (name === 'previewTemplate') assert.equal(reservations.at(-1).closed, true, 'missing output closes pending reservation');
        assert.equal(storage.size, 0, 'missing files not cached');

        reply = { success: false, message: 'Access denied <details>' };
        await context[name](folder, root);
        assert.match(statuses.at(-1), /Access denied &lt;details&gt;/, 'backend errors surfaced safely');
        httpStatus = 403;
        await context[name](folder, root);
        assert.match(statuses.at(-1), /HTTP 403/);
        httpStatus = 200;
        networkError = new Error('Network unavailable');
        await context[name](folder, root);
        assert.match(statuses.at(-1), /Network unavailable/);
        if (name === 'previewTemplate') assert.equal(reservations.at(-1).closed, true, 'lookup failure closes pending reservation');
        networkError = null;
    }
    console.log('PASS template output discovery: cold/cached Preview and Download, session identity, selected entry, normal mode, missing files and explicit errors');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
