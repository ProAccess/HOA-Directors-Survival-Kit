const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadProfileInput = require('./profile_input_component_fixture');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
function extract(start, end) {
    const first = source.indexOf(start);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first, start);
    return source.slice(first, last);
}
const requests = [];
const queue = [];
let associationId = '123456789012ASSOCI';
let authorMode = false;
let currentProfile = {filename: 'Profile_123456789012TESTAA.json', isNew: false};
class FormDataStub {
    constructor() { this.values = {}; }
    append(key, value) { this.values[key] = value; }
}
const context = vm.createContext({
    FormData: FormDataStub,
    getAssnID: () => associationId,
    isAuthorMode: () => authorMode,
    getCurrentTestProfile: () => currentProfile,
    testProfileLoadVersion: 0,
    normalProfileLoadVersion: 0,
    fields: {assn_ID: {value: '123456789012TESTAA'}},
    window: {HOA_CONFIG: {url_path_file_utils: '/files'}, isCreateAiEnhanceEnabled: () => true},
    hoaFetch: async (url, options) => {
        requests.push({url, values: options.body.values});
        assert.ok(queue.length, 'Unexpected upload or processing request');
        return queue.shift();
    }
});
context.field = loadProfileInput(context).methods;
vm.runInContext(extract('        function isUsableAssnID(', '        function getAssnID('), context);
vm.runInContext('var root = {' + extract('                        async uploadProfileDocument(component, file)',
    '                        executeProfileButtonAction(') +
    extract('                            governingProfileAssociationId()', '                            async fetchGoverningDocsRetentionStatus()') + '};', context);

function response(ok, status, data) {
    return {ok, status, json: async () => data};
}
function fixture(root) {
    return {
        ...context.field, $root: root,
        fld: {accept: '.pdf,.txt', upload_target: 'governing_docs/'},
        $set(obj, key, value) { obj[key] = value; }
    };
}
async function run() {
    const events = [];
    const draft = fixture({uploadProfileDocument(component, file) {
        events.push([component, file]);
    }});
    const first = {name: 'draft.pdf'};
    await draft.onFileSelected({target: {files: [first]}});
    draft.fld.isDragOver = true;
    await draft.onFileDrop({dataTransfer: {files: [first]}});
    await draft.onFileSelected({target: {files: []}});
    await draft.onFileDrop({});
    assert.equal(draft.fld.isDragOver, false);
    assert.equal(events.length, 2);
    assert.equal(events[0][0], draft);
    assert.equal(events[0][1], first);
    assert.equal(events[1][1], first);
    assert.equal(requests.length, 0, 'Draft policy must not invoke the live workflow.');
    assert.equal(draft.uploadSelectedFile, undefined);
    assert.equal(draft.processGoverningDocumentByPath, undefined);
    draft.$root.uploadProfileDocument = async () => { throw new Error('Uploads disabled in preview'); };
    await assert.rejects(draft.onFileSelected({target: {files: [first]}}), /Uploads disabled in preview/);

    const liveEvents = [];
    const live = fixture({
        ...context.root,
        addGoverningSuggestions: suggestions => liveEvents.push(['suggestions', suggestions]),
        persistProfileIfReady: () => liveEvents.push(['persist']),
        fetchGoverningDocsRetentionStatus: () => liveEvents.push(['retention'])
    });
    await live.onFileSelected({target: {files: [{name: 'bad.exe'}]}});
    assert.match(live.fld.uploadStatus, /Unsupported format/);
    assert.equal(requests.length, 0);
    for (associationId of ['', '(Not yet determined)']) {
        await live.onFileSelected({target: {files: [first]}});
        assert.match(live.fld.uploadStatus, /association ID unavailable/);
        assert.equal(requests.length, 0, 'An undetermined association ID must not reach the server.');
    }
    associationId = '123456789012ASSOCI';
    queue.push(response(false, 409, {error: 'File already exists'}),
        response(true, 200, {characters: 42, suggestions: [{field: 'name'}]}));
    await live.onFileDrop({dataTransfer: {files: [first]}});
    assert.equal(requests.length, 2);
    assert.equal(requests[0].url, '/files');
    assert.equal(requests[0].values.action, 'uploadFile');
    assert.equal(requests[0].values.fileToUpload, first);
    assert.equal(requests[1].values.action, 'processGoverningDocument');
    assert.equal(requests[1].values.assn_ID, '123456789012ASSOCI');
    assert.equal(requests[1].values.pathFile, 'governing_docs/draft.pdf');
    assert.equal(requests[1].values.ai_enhance_enabled, '1');
    assert.deepEqual(liveEvents.map(event => event[0]), ['suggestions', 'persist', 'retention']);
    assert.equal(live.fld.value, 'governing_docs/draft.pdf');
    assert.equal(live.fld.uploading, false);
    assert.equal(live.fld.uploadStatus, 'Analyzed (42 chars). Review the form below.');

    queue.push(response(true, 200, {}), response(true, 200, {characters: 10, suggestions: []}));
    await live.onFileSelected({target: {files: [first]}});
    assert.equal(requests.length, 4);
    assert.equal(live.fld.uploadStatus, 'Analyzed (10 chars). Review the form below.');
    assert.deepEqual(liveEvents.map(event => event[0]), ['suggestions', 'persist', 'retention', 'persist', 'retention']);

    queue.push(response(false, 500, {error: 'Upload error'}));
    await live.onFileSelected({target: {files: [first]}});
    assert.equal(live.fld.uploading, false);
    assert.equal(live.fld.uploadStatus, 'Upload error');
    assert.equal(liveEvents.length, 5);
    queue.push(response(true, 200, {}), response(false, 500, {error: 'Processing error'}));
    await live.onFileSelected({target: {files: [first]}});
    assert.equal(live.fld.uploading, false);
    assert.equal(live.fld.uploadStatus, 'Processing error');
    assert.equal(liveEvents.length, 5);
    authorMode = true;
    currentProfile.isNew = true;
    await live.onFileSelected({target: {files: [first]}});
    assert.match(live.fld.uploadStatus, /Save the profile first/);
    assert.equal(requests.length, 7);
    currentProfile.isNew = false;
    queue.push(response(true, 200, {}), response(true, 200, {characters: 12, suggestions: []}));
    await live.onFileSelected({target: {files: [first]}});
    assert.equal(requests[7].values.assn_ID, '123456789012TESTAA');
    assert.equal(requests[8].values.assn_ID, '123456789012TESTAA');
    assert.equal(live.fld.uploadStatus, 'Analyzed (12 chars). Review the form below.');
    const previousValue = live.fld.value;
    queue.push({ok: true, status: 200, json: async () => {
        currentProfile = {filename: 'other-test-profile.json', isNew: false};
        return {};
    }});
    await live.onFileSelected({target: {files: [{name: 'other.pdf'}]}});
    assert.equal(requests.length, 10, 'A profile change must not start analysis for the newly selected profile.');
    assert.equal(live.fld.value, previousValue);
    assert.equal(live.fld.uploadStatus, 'Uploading...', 'A stale upload must not update the new profile.');
    console.log('PASS profile uploads use root policies and preserve live upload behavior');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
