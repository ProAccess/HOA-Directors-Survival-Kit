const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
function section(source, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    return source.slice(from, to);
}

const events = [];
let content = '';
let copySuccess = true;
let modalSuccess = true;
let failActivation = false;
let message = '';
const context = vm.createContext({
    FormData,
    console: { log() {}, warn() {}, error() {} },
    Logger: { verbose() {}, debug() {} },
    fields: { assn_ID: { value: 'association' } },
    canCreateDocument: true,
    profileValidationIsCurrent: () => true,
    sel_pub_generated_folder: 'Cover_Inserts',
    sel_pub_div: { dataset: { coverOnly: 'true', authorId: '1', templateFolderName: 'Cover_Template' } },
    updateErrorMessage: text => { message = text; },
    clearProcessingState: () => events.push('clear'),
    showEditorHandoffOverlay: () => events.push('overlay'),
    hideEditorHandoffOverlay: () => events.push('hide'),
    afterNextPaint: async () => events.push('paint'),
    invalidateTemplateCache: () => events.push('invalidate'),
    activateCollapsible: async activity => {
        assert.equal(activity, 'publish');
        events.push('publish');
        if (failActivation) throw new Error('Cannot load Publish');
        await Promise.resolve();
        events.push('publish-ready');
    },
    openPublicationInfoModal: async (folder, entry) => {
        assert.equal(folder, 'Cover_Inserts');
        assert.equal(entry, 'Cover Inserts.md', 'modal receives the entry filename without a duplicate folder');
        assert.ok(events.includes('publish-ready'), 'Publish is ready before Properties opens');
        events.push('properties');
        return modalSuccess;
    },
    genDoc2: async (_folder, body) => {
        assert.equal(body, content);
        events.push('generate-body');
    },
    hoaFetch: async (_url, options) => {
        if (options) {
            assert.equal(options.body.get('action'), 'copyTemplateDirectory');
            assert.equal(options.body.get('destinationFolderName'), 'Cover_Inserts');
            assert.equal(options.body.get('templateFolderName'), 'Cover_Template');
            events.push('copy');
            return { ok: true, text: async () => JSON.stringify({ success: copySuccess, message: 'Copy denied' }) };
        }
        events.push('read');
        return { ok: true, text: async () => content };
    },
});
vm.runInContext(section(generate, '    function markdownBodyIsEmpty(', '    async function genDoc2('), context);
const publishContext = vm.createContext({
    isCurrentlyInAuthorMode: () => false,
    HOAAuthorPublication: { consumeReturn: () => false },
    console: { log() {} },
    document: { getElementById: () => null },
    fields: { assn_ID: { value: 'association' } },
    loadPublicationsForPublishing: async () => { await Promise.resolve(); events.push('table-ready'); },
    initializeFormTooltips() {},
    updateConditionalFieldsVisibility() {},
    updatePackagePublishTemplateDisplay() {},
    setTimeout,
});
vm.runInContext(section(publish, '    async function onPublishTabActivated()', '    /**\n     * Download a file securely'), publishContext);

async function run() {
    let validationCurrent = false;
    context.profileValidationIsCurrent = () => validationCurrent;
    context.disableGenDocsButton = () => events.push('disabled');
    context.checkSectionsVerified = () => events.push('recheck');
    let closed = false;
    await context.genDoc1('/templates/', 'Cover Inserts.md', {closed: false, close: () => {closed = true;}});
    assert.equal(closed, true, 'An obsolete generation window must be closed.');
    assert.deepEqual(events, ['disabled', 'recheck'], 'A stale profile cannot copy the template.');
    assert.match(message, /verify your current association profile/i);
    validationCurrent = true;
    events.length = 0;
    await publishContext.onPublishTabActivated();
    assert.deepEqual(events, ['table-ready'], 'Publish activation resolves after the publication table loads');
    for (const body of ['', ' \r\n\t', '---\ntitle: Cover\n---\n']) {
        events.length = 0;
        content = body;
        await context.genDoc1('/templates/', 'Cover Inserts.md', null);
        assert.deepEqual(events, ['copy', 'read', 'overlay', 'invalidate', 'publish', 'publish-ready', 'properties', 'paint', 'hide', 'clear']);
    }
    events.length = 0;
    content = 'Actual body content';
    await context.genDoc1('/templates/', 'Cover Inserts.md', null);
    assert.deepEqual(events, ['copy', 'read', 'generate-body'], 'body added since catalog load keeps normal generation');
    content = '';
    context.sel_pub_div.dataset.coverOnly = 'false';
    message = '';
    await context.genDoc1('/templates/', 'Cover Inserts.md', null);
    assert.match(message, /Template file is empty/, 'ordinary empty templates remain errors');
    context.sel_pub_div.dataset.coverOnly = 'true';
    modalSuccess = false;
    message = '';
    await context.genDoc1('/templates/', 'Cover Inserts.md', null);
    assert.match(message, /Properties could not be opened/);
    assert.equal(events.at(-1), 'clear');
    assert.ok(events.includes('hide'), 'failed modal opening releases the loading screen');
    modalSuccess = true;
    failActivation = true;
    await assert.rejects(context.handoffCoverOnlyPublication('Cover_Inserts', 'Cover Inserts.md'), /Cannot load Publish/);
    assert.equal(events.at(-1), 'hide');
    failActivation = false;
    copySuccess = false;
    events.length = 0;
    await context.genDoc1('/templates/', 'Cover Inserts.md', null);
    assert.match(message, /Copy denied/);
    assert.deepEqual(events, ['copy', 'clear'], 'failed copy cannot open Properties');
    assert.ok(profiler.includes('await onPublishTabActivated();'), 'tab activation waits for publishing initialization');

    let savedSelection;
    let failFormats = false;
    const row = {
        dataset: {},
        setAttribute(name, value) {
            const key = name.slice(5).replace(/-([a-z])/g, (_match, letter) => letter.toUpperCase());
            this.dataset[key] = value;
        },
        querySelector: () => ({ value: 'pdf' }),
    };
    const radio = {
        value: 'cover',
        dataset: { pubKind: 'companion', fullEntryPath: 'Cover_Inserts/Cover Inserts.md' },
        closest: () => row,
        getAttribute: name => ({
            'data-template-name': 'Cover_Inserts',
            'data-entry-file': 'Cover Inserts.md',
            'data-full-entry-path': 'Cover_Inserts/Cover Inserts.md',
            'data-yaml-file': 'Explicit_Cover_YAML.yaml',
        })[name],
    };
    const variantContext = vm.createContext({
        document: { getElementById: () => null },
        fields: { assn_ID: { value: 'association' } },
        refreshPublicationAvailableFormats: async selectedRow => {
            assert.equal(selectedRow.dataset.selectedMdFile, 'Cover_Inserts/Cover Inserts.md');
            if (failFormats) throw new Error('Cannot read publication formats');
        },
        savePublicationSelection: (...args) => { savedSelection = args; },
        HOAWorkspaceStorage: { setItem() {} },
        getPublicationVariantStorageKey: () => 'variant',
    });
    vm.runInContext(section(publish, '    function setPublicationVariantOnRow(', '    function bindPublicationVariantSelectionHandlers('), variantContext);
    await variantContext.selectPublicationVariant(radio);
    assert.equal(radio.checked, true);
    assert.equal(row.dataset.selectedYamlFile, 'Cover_Inserts/Explicit_Cover_YAML.yaml',
        'companion selection retains its explicit YAML mapping for subsequent Publish');
    assert.deepEqual(savedSelection, ['Cover_Inserts', 'Cover_Inserts/Cover Inserts.md', 'pdf']);
    failFormats = true;
    await assert.rejects(variantContext.selectPublicationVariant(radio), /Cannot read publication formats/);

    let clicked;
    let inserted;
    const button = { style: {}, addEventListener: (_name, listener) => { clicked = listener; } };
    const body = { firstChild: {}, insertBefore: element => { inserted = element; } };
    const event = {};
    let closedWith;
    const returnStart = publish.indexOf("const returnButton = document.createElement('button');");
    const returnEnd = publish.indexOf('publicationCoverEditor.bind(dlgEl);', returnStart);
    assert.ok(returnStart >= 0 && returnEnd > returnStart, 'Return button setup exists');
    vm.runInNewContext(publish.slice(returnStart, returnEnd), {
        body,
        document: { createElement: () => button },
        closeDialog: value => { closedWith = value; },
    });
    assert.equal(inserted.textContent, '\u2190 Return');
    assert.equal(inserted.type, 'button');
    clicked(event);
    assert.equal(closedWith, event, 'Return closes its own Properties dialog using the shared lifecycle');
    console.log('PASS cover-only copy, Publish/Properties handoff ordering, empty-body routing, failure recovery, and Return control');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
