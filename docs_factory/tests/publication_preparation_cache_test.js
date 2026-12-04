const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const profiler = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
function section(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    return source.slice(from, to).replace(/<\?php[\s\S]*?\?>/g, '');
}
const records = new Map();
const rebuild = { checked: false };
const legal = { checked: true };
const errorArea = { innerHTML: '' };
const format = { value: 'pdf' };
const row = { dataset: { customized: 'true' }, querySelector: () => format };
let revision = 1;
let generationCalls = 0;
let validationCalls = 0;
let failGeneration = false;
let failCache = false;
let coverSettings = {};
let failConversion = false;
let conversionMessage = 'Saved cover could not be loaded';
let clock = 0;
const rendered = [];
const context = vm.createContext({
    console: { log() {}, info() {}, warn() {}, error() {} },
    Logger: { debug() {}, verbose() {} },
    escapeHtml: text => String(text).replace(/[&<>"']/g, char =>
        ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char])),
    FormData, Date, setInterval, clearInterval, setTimeout,
    performance: { now: () => (clock += 1000) },
    FILE_UTILS_URL: '/file-utils',
    fields: {
        assn_ID: { value: 'test-association' }, assn_name: { value: 'Acres' }, pub_title: { value: '' },
        restricted_commons: { value: '', type: 'checkbox_h', options: { patios: false, balconies: false } },
    },
    HOA_CONFIG: {},
    HOASharedContent: {reviewRevision: async () => 'revision', markTested: async () => {}},
    HOAPreviewWindow: { reserve: () => ({ show: () => true, closePending() {} }) },
    document: {
        getElementById: id => id.startsWith('rebuildPreparation_') ? rebuild :
            id.startsWith('legalOpt_') ? legal : id === 'publish_pubGenErrMsg' ? errorArea : null,
        querySelector: () => row,
        querySelectorAll: () => [],
    },
    getCurrentModeForStorage: () => 'author',
    isCurrentlyInAuthorMode: () => true,
    getAuthorID: () => '1',
    getSelectedTestProfile: () => ({ filename: 'Profile_test-association.json' }),
    extractAssociationIdFromProfileFilename: filename => filename?.replace(/^Profile_|\.json$/g, ''),
    appendExplicitModeFlags: (fd, authorMode) => fd.append('isAuthorMode', String(authorMode)),
    showProcessingStatusInTemplateRow() {},
    clearTemplateRowStatus() {},
    showValidationSuccessInTemplateRow() {},
    markTemplateAsValidated: async () => {},
    updatePreviewDownloadButtonStates: async () => {},
    updatePackagePublishButtonState: async () => {},
    saveYamlChanges: async () => ({ success: true }),
    loadTemplateContent: async () => 'Source',
    loadYamlData: async (assnId, name, markdownFile, requireSuccess) => {
        assert.equal(requireSuccess, true, 'cover-only metadata must load successfully');
        assert.equal(markdownFile, 'Test/variant.md');
        return coverSettings;
    },
    extractTemplateFolderPath: () => '/Test',
    resetIncludedFiles() {},
    genDoc2: async () => {
        generationCalls++;
        context.fields.budget_base_example = { value: generationCalls * 100 };
        context.fields.month_fiscal_end = { value: 'December' };
        vm.runInContext('let("operating_share", 0.67)', context);
        return failGeneration ? { success: false, message: 'Generation failed' } :
            { success: true, processedContent: `Resolved ${context.fields.assn_name.value}, revision ${revision}` };
    },
    validateSelectedTemplate: async () => {
        validationCalls++;
        return { isValid: true, errors: [], processedContent: 'Validated source' };
    },
    convertProcessedTemplate: async (content, publication) => {
        if (failConversion) return { success: false, message: conversionMessage };
        rendered.push({ content, format: publication.format, entry: publication.markdownFile });
        return { success: true, outputFile: publication.name + '.' + publication.format };
    },
    addDocumentPreviewForAuthorMode: async () => {},
    PUBLISH_CONFIG: { supported_formats: { pdf: { display_name: 'PDF' }, docx: { display_name: 'Word' } } },
    hoaFetch: async (url, { body: fd }) => {
        if (fd.get('action') === 'getPublicationsManifestStatus') {
            return { ok: true, json: async () => ({ success: true, hasManifest: false }) };
        }
        assert.equal(fd.get('action'), 'publicationPreparationCache');
        if (failCache) return { ok: false, json: async () => ({ success: false, message: 'Cache unavailable' }) };
        const slot = `${fd.get('assn_ID')}:${fd.get('isAuthorMode')}:${fd.get('markdownFileRelativePath')}`;
        const fingerprint = JSON.stringify([JSON.parse(fd.get('preparationContext')), revision]);
        if (fd.get('operation') === 'store') {
            assert.equal(fd.get('fingerprint'), fingerprint, 'store verifies original input snapshot');
            records.set(slot, { fingerprint, content: fd.get('processedContent') });
        }
        const cached = records.get(slot);
        const hit = fd.get('operation') === 'read' && fd.get('forceRebuild') !== 'true' && cached?.fingerprint === fingerprint;
        return { ok: true, json: async () => ({
            success: true, fingerprint, cacheHit: hit, processedContent: hit ? cached.content : null,
        }) };
    },
});
context.window = context;
context.formsdata = {
    setup: { assn_ID: context.fields.assn_ID },
    identification: { assn_name: context.fields.assn_name },
    ownership: { restricted_commons: context.fields.restricted_commons },
};
const letStart = profiler.indexOf('                function let(varName, value) {');
const letEnd = profiler.indexOf('                // -------------------------------------------------------', letStart);
assert.ok(letStart >= 0 && letEnd > letStart);
vm.runInContext(profiler.slice(letStart, letEnd), context);
vm.runInContext(section('    function isPublicationPreparationRebuildRequested(', '    async function prepareFileForConversion('), context);
vm.runInContext(section('    async function pubDoc(', '    /**\n     * Template Validation Tracking System'), context);
vm.runInContext(section('    async function testPublishTemplate(', '    async function findTemplateOutputFileInfo('), context);

async function run() {
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(generationCalls, 1);
    assert.equal(validationCalls, 1);
    format.value = 'docx';
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(generationCalls, 1, 'PDF to Word skips unchanged assembly');
    assert.equal(validationCalls, 1, 'unchanged validated assembly skips duplicate validation');
    assert.deepEqual(rendered.map(item => item.format), ['pdf', 'docx'], 'each format still invokes rendering');
    assert.equal(rendered[0].content, rendered[1].content);
    assert.ok(context.fields.operating_share && context.fields.budget_base_example,
        'production let() and Symfony-style runtime fields were added during generation without aborting');

    format.value = 'pdf';
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(generationCalls, 1, 'Word to PDF reuses assembly');
    revision++;
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(generationCalls, 2, 'changed disk dependencies rebuild');
    context.fields.assn_name.value = 'Other Acres';
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(generationCalls, 3, 'changed unsaved profile rebuilds');
    await context.testPublishTemplate('Test', 'source.md', false);
    assert.equal(generationCalls, 4, 'AI choice rebuilds');
    await context.testPublishTemplate('Test', 'variant.md', false);
    assert.equal(generationCalls, 5, 'variant has an independent cache slot');
    rebuild.checked = true;
    await context.testPublishTemplate('Test', 'variant.md', false);
    assert.equal(generationCalls, 6, 'explicit rebuild bypasses both assembly and validation reuse');
    rebuild.checked = false;

    failGeneration = true;
    revision++;
    const recordsBeforeFailure = JSON.stringify(Array.from(records));
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /Generation failed/);
    assert.equal(JSON.stringify(Array.from(records)), recordsBeforeFailure, 'failed generation cannot poison existing cache');
    failGeneration = false;
    const generateNormally = context.genDoc2;
    context.genDoc2 = async () => ({ success: true, processedContent: '' });
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /did not produce publishable content/);
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'html', null, 'Test', false), /did not produce publishable content/);
    assert.equal(JSON.stringify(Array.from(records)), recordsBeforeFailure, 'empty success results cannot enter cache');
    coverSettings = { cover_enabled: true, cover_output_svg: 'cover/front.svg' };
    const rendersBeforeCover = rendered.length;
    await context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false);
    assert.equal(rendered.length, rendersBeforeCover + 1, 'cover-only PDF reaches conversion');
    assert.equal(rendered.at(-1).content, '', 'empty body is preserved without placeholder content');
    assert.equal(JSON.stringify(Array.from(records)), recordsBeforeFailure, 'cover-only body is not stored in assembly cache');
    await context.pubDoc('Test', 'variant.md', 'html', null, 'Test', false);
    assert.equal(rendered.length, rendersBeforeCover + 2, 'cover-only HTML reaches conversion');
    assert.equal(rendered.at(-1).content, '', 'HTML preserves the empty body for cover injection');
    assert.equal(JSON.stringify(Array.from(records)), recordsBeforeFailure, 'cover-only HTML is not stored in assembly cache');
    coverSettings.cover_enabled = false;
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /enable the cover/);
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'html', null, 'Test', false), /enable the cover/);
    coverSettings.cover_enabled = true;
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'docx', null, 'Test', false), /select PDF/);
    coverSettings = { cover_template: 'cover/front.svg' };
    await context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false);
    assert.equal(rendered.at(-1).content, '', 'legacy cover metadata retains cover-only behavior');
    failConversion = true;
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /Saved cover could not be loaded/);
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'html', null, 'Test', false), /Saved cover could not be loaded/);
    conversionMessage = 'Style marker: {style pstyle=dropcap3} | Nearby text: <img src=x onerror=alert(1)>';
    errorArea.innerHTML = '';
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /Style marker/);
    assert.ok(errorArea.innerHTML.includes('{style pstyle=dropcap3}'), 'style marker is shown');
    assert.ok(errorArea.innerHTML.includes('&lt;img src=x onerror=alert(1)&gt;'), 'source is displayed as text');
    assert.ok(!errorArea.innerHTML.includes('<img src=x'), 'source cannot inject HTML');
    failConversion = false;
    context.genDoc2 = async () => ({ success: true });
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /did not produce publishable content/);
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'html', null, 'Test', false), /did not produce publishable content/);
    context.genDoc2 = generateNormally;
    failCache = true;
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /Cache unavailable/);
    failCache = false;
    const normalFetch = context.hoaFetch;
    context.hoaFetch = async () => ({ok: false, status: 500, json: async () => { throw new SyntaxError('Unexpected end of JSON'); }});
    await assert.rejects(context.requestPublicationAssemblyCache('Test/source.md', true), /HTTP 500.*server log/,
        'empty server errors report the HTTP status instead of a JSON parser error');
    context.hoaFetch = normalFetch;

    const state = await context.requestPublicationAssemblyCache('Test/source.md', true);
    context.fields.assn_name.value = 'Profile changed while generating';
    await assert.rejects(context.requestPublicationAssemblyCache('Test/source.md', true, state, 'Stale content'), /changed during publishing/,
        'in-flight profile changes cannot be stored under an old context');
    const checkboxState = await context.requestPublicationAssemblyCache('Test/source.md', true);
    context.fields.restricted_commons.options.patios = true;
    await assert.rejects(context.requestPublicationAssemblyCache('Test/source.md', true, checkboxState, 'Stale checkbox content'), /changed during publishing/,
        'checkbox selections are deep-snapshotted even when value stays unchanged');
    const configState = await context.requestPublicationAssemblyCache('Test/source.md', true);
    context.HOA_CONFIG.overlayRefreshBudget = 2;
    await assert.rejects(context.requestPublicationAssemblyCache('Test/source.md', true, configState, 'Stale settings'), /changed during publishing/,
        'configuration snapshot cannot change through a shared reference');
    const stableState = await context.requestPublicationAssemblyCache('Test/source.md', true);
    delete context.fields.operating_share;
    context.fields.another_calculated_value = { value: 42 };
    await context.requestPublicationAssemblyCache('Test/source.md', true, stableState, 'Stable profile content');
    const saved = Array.from(records.values()).find(record => record.content === 'Stable profile content');
    assert.ok(saved);
    const storedContext = JSON.parse(saved.fingerprint)[0];
    assert.ok(!('another_calculated_value' in storedContext.fields) && !('budget_base_example' in storedContext.fields),
        'runtime additions and removals never enter cache input fingerprints');
    context.getCurrentModeForStorage = () => 'normal';
    context.convertSinglePublication = async () => ({ success: true });
    const previewArguments = [];
    context.addDocumentPreviewForAuthorMode = async (...args) => previewArguments.push(args);
    const reservedWindow = { show() {}, closePending() {} };
    await context.pubDoc('Test', 'source.md', 'pdf', null, 'Test', false, reservedWindow);
    assert.equal(previewArguments[0][4], reservedWindow, 'normal publishing forwards the reserved window');
    await context.pubDoc('Test', 'source.md', 'pdf');
    assert.equal(previewArguments[1][4], null, 'packaging conversion does not reserve a preview window');
    assert.ok(source.includes("prepareMdFormData.append('forceRebuild'"), 'rebuild reaches Rmd preparation');
    assert.ok(source.includes('publication-rebuild-checkbox'), 'rebuild control is present in publishing rows');
    console.log('PASS preparation reuse through actual author publish/validation routing, both render orders, rebuilds, input changes, and errors');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
