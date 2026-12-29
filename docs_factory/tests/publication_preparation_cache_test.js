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
const governing = { checked: false };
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
const statuses = [];
const validations = [];
const context = vm.createContext({
    console: { log() {}, info() {}, warn() {}, error() {} },
    Logger: { debug() {}, verbose() {} },
    escapeHtml: text => String(text).replace(/[&<>"']/g, char =>
        ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char])),
    FormData, Date, setInterval, clearInterval, setTimeout,
    performance: { now: () => (clock += 1000) },
    FILE_UTILS_URL: '/file-utils',
    HOAProcessingTime: { begin: () => ({}), note: () => 'This usually takes about 2 minutes.', end() {} },
    fields: {
        assn_ID: { value: 'test-association' }, assn_name: { value: 'Acres' }, pub_title: { value: '' },
        restricted_commons: { value: '', type: 'checkbox_h', options: { patios: false, balconies: false } },
    },
    HOA_CONFIG: {},
    HOASharedContent: {reviewRevision: async () => 'revision', markTested: async () => {}},
    HOAPreviewWindow: { reserve: () => ({ show: () => true, closePending() {} }) },
    document: {
        getElementById: id => id.startsWith('rebuildPreparation_') ? rebuild :
            id.startsWith('legalOpt_') ? legal : id.startsWith('governingIntegration_') ? governing :
                id === 'publish_pubGenErrMsg' ? errorArea : null,
        querySelector: () => row,
        querySelectorAll: () => [],
    },
    getCurrentModeForStorage: () => 'author',
    isCurrentlyInAuthorMode: () => true,
    getAuthorID: () => '1',
    getSelectedTestProfile: () => ({ filename: 'Profile_test-association.json' }),
    extractAssociationIdFromProfileFilename: filename => filename?.replace(/^Profile_|\.json$/g, ''),
    appendExplicitModeFlags: (fd, authorMode) => fd.append('isAuthorMode', String(authorMode)),
    showProcessingStatusInTemplateRow: (_id, message) => statuses.push(message),
    clearTemplateRowStatus() {},
    showValidationSuccessInTemplateRow() {},
    markTemplateAsValidated: async (file, dependencies) => { validations.push({file, dependencies}); },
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
    genDoc2: async (_path, _content, _window, options) => {
        generationCalls++;
        context.lastGenerationOptions = options;
        context.fields.budget_base_example = { value: generationCalls * 100 };
        context.fields.month_fiscal_end = { value: 'December' };
        vm.runInContext('let("operating_share", 0.67)', context);
        return failGeneration ? { success: false, message: 'Generation failed' } :
            { success: true, processedContent: `Resolved ${context.fields.assn_name.value}, revision ${revision}` };
    },
    validateSelectedTemplate: async () => {
        validationCalls++;
        assert.equal(context._createDocGenerationContext.create_ai_enhance_enabled, false,
            'validation cannot inherit governing AI from an earlier run');
        assert.equal(context._createDocGenerationContext.disable_ai_overlay, true);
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
context.templateIncludedFiles = new Map([['Test', new Set(['common/Introduction.md', 'nested/Section.md'])]]);
context.formsdata = {
    setup: { assn_ID: context.fields.assn_ID },
    identification: { assn_name: context.fields.assn_name },
    ownership: { restricted_commons: context.fields.restricted_commons },
};
const letStart = profiler.indexOf('                function let(varName, value) {');
const letEnd = profiler.indexOf('                // -------------------------------------------------------', letStart);
assert.ok(letStart >= 0 && letEnd > letStart);
vm.runInContext(profiler.slice(letStart, letEnd), context);
vm.runInContext(section('    function normalizeValidationPath(', '    // Mark a template as validated'), context);
vm.runInContext(section('    function isPublicationPreparationRebuildRequested(', '    async function prepareFileForConversion('), context);
vm.runInContext(section('    async function pubDoc(', '    /**\n     * Template Validation Tracking System'), context);
vm.runInContext(section('    async function testPublishTemplate(', '    async function findTemplateOutputFileInfo('), context);

async function run() {
    const previousGenerationContext = {create_ai_enhance_enabled: true, assn_id: 'previous'};
    context._createDocGenerationContext = previousGenerationContext;
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(context._createDocGenerationContext, previousGenerationContext, 'validation restores the previous context');
    assert.equal(generationCalls, 1);
    assert.equal(validationCalls, 1);
    assert.deepEqual(Array.from(validations.at(-1).dependencies),
        ['Test/common/Introduction.md', 'Test/nested/Section.md'],
        'Test Publish records nested includes relative to the selected template.');
    format.value = 'docx';
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(generationCalls, 1, 'PDF to Word skips unchanged assembly');
    assert.equal(validationCalls, 1, 'unchanged validated assembly skips duplicate validation');
    assert.deepEqual(rendered.map(item => item.format), ['pdf', 'docx'], 'each format still invokes rendering');
    assert.equal(rendered[0].content, rendered[1].content);
    assert.ok(context.fields.operating_share && context.fields.budget_base_example,
        'production let() and Symfony-style runtime fields were added during generation without aborting');

    const fetchNormally = context.hoaFetch;
    let cacheReads = 0;
    const rendersBeforeCacheSwitch = rendered.length;
    context.hoaFetch = async (url, options) => {
        const response = await fetchNormally(url, options);
        if (options.body.get('action') === 'publicationPreparationCache'
            && options.body.get('operation') === 'read' && ++cacheReads === 2) {
            context.fields.assn_name.value = 'Changed during cache lookup';
        }
        return response;
    };
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(rendered.length, rendersBeforeCacheSwitch, 'cache-hit assembly cannot render under a changed profile');
    assert.match(statuses.at(-1), /profile or preparation settings changed/);
    context.hoaFetch = fetchNormally;
    context.fields.assn_name.value = 'Acres';

    const validateNormally = context.validateSelectedTemplate;
    revision++;
    const rendersBeforeSwitch = rendered.length;
    context.validateSelectedTemplate = async () => {
        context.fields.assn_name.value = 'Changed during validation';
        return { isValid: true, errors: [], processedContent: 'Old profile content' };
    };
    await context.testPublishTemplate('Test', 'source.md', true);
    assert.equal(rendered.length, rendersBeforeSwitch, 'profile changes during validation cannot reach conversion');
    assert.match(statuses.at(-1), /profile or preparation settings changed/);
    context.validateSelectedTemplate = validateNormally;
    context.fields.assn_name.value = 'Acres';
    revision--;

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
    governing.checked = true;
    await context.testPublishTemplate('Test', 'source.md', false);
    assert.equal(generationCalls, 5, 'governing choice rebuilds instead of reusing unintegrated content');
    assert.equal(context.lastGenerationOptions.governingIntegrationEnabled, true);
    assert.equal(context.lastGenerationOptions.aiEnhanceEnabled, false);
    await context.testPublishTemplate('Test', 'source.md', false);
    assert.equal(generationCalls, 5, 'unchanged governing choice reuses prepared content');
    governing.checked = false;
    await context.testPublishTemplate('Test', 'variant.md', false);
    assert.equal(generationCalls, 6, 'variant has an independent cache slot');
    rebuild.checked = true;
    await context.testPublishTemplate('Test', 'variant.md', false);
    assert.equal(generationCalls, 7, 'explicit rebuild bypasses both assembly and validation reuse');
    rebuild.checked = false;

    failGeneration = true;
    revision++;
    const recordsBeforeFailure = JSON.stringify(Array.from(records));
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /Generation failed/);
    assert.equal(context._publishStartTimedStatus, undefined, 'failed publishing releases its row-status callback');
    assert.equal(JSON.stringify(Array.from(records)), recordsBeforeFailure, 'failed generation cannot poison existing cache');
    failGeneration = false;
    const generateNormally = context.genDoc2;
    context.genDoc2 = async () => {
        context.fields.assn_name.value = 'Changed during cover-only assembly';
        return { success: true, processedContent: '' };
    };
    await assert.rejects(context.pubDoc('Test', 'variant.md', 'pdf', null, 'Test', false), /changed during publishing/,
        'cover-only assembly checks the original profile even without caching a body');
    context.fields.assn_name.value = 'Other Acres';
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
    let completedPublishStatus;
    context.convertSinglePublication = async () => {
        completedPublishStatus = context._publishStartTimedStatus;
        return { success: true };
    };
    const previewArguments = [];
    context.addDocumentPreviewForAuthorMode = async (...args) => previewArguments.push(args);
    const reservedWindow = { show() {}, closePending() {} };
    await context.pubDoc('Test', 'source.md', 'pdf', null, 'Test', false, reservedWindow);
    assert.equal(previewArguments[0][4], reservedWindow, 'normal publishing forwards the reserved window');
    assert.equal(context._publishStartTimedStatus, undefined,
        'a completed publish cannot leave its row-status callback available to later document creation');
    const statusCount = statuses.length;
    completedPublishStatus('Assembling components and evaluating expressions...');
    assert.equal(statuses.length, statusCount, 'a retained callback cannot restart a completed publication status');
    await context.pubDoc('Test', 'source.md', 'pdf');
    assert.equal(previewArguments[1][4], null, 'packaging conversion does not reserve a preview window');
    assert.equal(context._publishStartTimedStatus, undefined, 'publishing without a row also releases the callback');
    let conversionAttempted = false;
    const temporaryContext = vm.createContext({
        console, FormData,
        crypto: { randomUUID: () => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa' },
        getFileDetails: () => ({ dirName: 'Test', baseName: 'Spine', extension: '.md' }),
        appendExplicitModeFlags: (data, author) => data.append('isAuthorMode', String(author)),
        hoaFetch: async (_url, { body }) => {
            assert.equal(body.get('pathFile'), `Test/temp_hoakit_${'a'.repeat(32)}_Spine.md`);
            assert.equal(body.get('testPublishTemporary'), 'true');
            assert.equal(body.get('isAuthorMode'), 'true');
            return { json: async () => ({ success: false, message: 'registered publication entry' }) };
        },
        convertSinglePublication: async () => { conversionAttempted = true; }
    });
    vm.runInContext(section('    async function convertProcessedTemplate(', '    async function renameOutputFileToOriginalBaseName('), temporaryContext);
    await assert.rejects(temporaryContext.convertProcessedTemplate('resolved text',
        { markdownFile: 'Test/Spine.md', format: 'pdf' }, 'test-association', null), /registered publication entry/);
    assert.equal(conversionAttempted, false, 'a rejected temporary write cannot start conversion');
    let nextId = 0;
    const pending = [];
    const files = new Map();
    const cleanupPaths = [];
    const concurrentContext = vm.createContext({
        console, FormData,
        crypto: { randomUUID: () => (++nextId).toString().repeat(32) },
        getFileDetails: () => ({ dirName: 'Test', baseName: 'Spine', extension: '.md' }),
        appendExplicitModeFlags: (data, author) => data.append('isAuthorMode', String(author)),
        Logger: { debug() {}, verbose() {}, warn() {}, error() {} },
        hoaFetch: async (_url, { body }) => {
            const name = body.get('pathFile');
            if (body.get('action') === 'saveAs') files.set(name, body.get('content'));
            else if (body.get('action') === 'deleteFile') {
                cleanupPaths.push(name);
                files.delete(name);
            } else throw new Error('Unexpected request');
            return { ok: true, json: async () => ({success: true}) };
        },
        convertSinglePublication: async (...args) => {
            assert.equal(args[5], 'Test/Spine.md', 'conversion retains the original publication entry');
            return new Promise(resolve => pending.push({path: args[1], resolve}));
        },
        cleanupRMarkdownArtifacts: async () => {}
    });
    vm.runInContext(section('    async function convertProcessedTemplate(', '    async function renameOutputFileToOriginalBaseName('), concurrentContext);
    const first = concurrentContext.convertProcessedTemplate('First profile',
        { markdownFile: 'Test/Spine.md', format: 'pdf' }, 'test-association', null);
    const second = concurrentContext.convertProcessedTemplate('Second profile',
        { markdownFile: 'Test/Spine.md', format: 'pdf' }, 'test-association', null);
    await new Promise(setImmediate);
    assert.equal(pending.length, 2);
    assert.notEqual(pending[0].path, pending[1].path);
    assert.equal(files.get(pending[0].path), 'First profile');
    assert.equal(files.get(pending[1].path), 'Second profile');
    pending[0].resolve({success: false});
    await first;
    assert.equal(files.get(pending[1].path), 'Second profile', 'one cleanup does not delete another publish input');
    pending[1].resolve({success: false});
    await second;
    assert.equal(files.size, 0);
    assert.equal(cleanupPaths.length, 2, 'both failed conversions clean their own inputs');
    const outputRequests = [];
    const outputContext = vm.createContext({
        console, FormData,
        document: {body: {classList: {contains: name => name === 'author-mode'}}},
        getAuthorID: () => '1',
        appendExplicitModeFlags: (data, author) => data.append('isAuthorMode', String(author)),
        Logger: { debug() {}, verbose() {}, error() {} },
        hoaFetch: async (_url, { body }) => {
            outputRequests.push(body);
            return {ok: true, json: async () => ({success: true})};
        }
    });
    vm.runInContext(section('    async function renameOutputFileToOriginalBaseName(', '    async function cleanupRMarkdownArtifacts('), outputContext);
    const output = await outputContext.renameOutputFileToOriginalBaseName('test-association',
        `Test/temp_hoakit_${'a'.repeat(32)}_Spine.pdf`, 'Spine', 'pdf', 'Test', true, 'Spine.md');
    assert.equal(output, 'Test/Spine.pdf');
    assert.equal(outputRequests.length, 1, 'output replacement does not delete the previous file first');
    assert.equal(outputRequests[0].get('action'), 'publishPreparedOutput');
    assert.equal(outputRequests[0].get('targetPathFile'), 'Test/Spine.pdf');
    assert.equal(outputRequests[0].get('publicationEntryFile'), 'Spine.md');
    await outputContext.renameOutputFileToOriginalBaseName('association',
        `Test/temp_hoakit_${'b'.repeat(32)}_Spine.pdf`, 'Spine', 'pdf', 'Test', false);
    assert.equal(outputRequests[1].get('isAuthorMode'), 'false', 'normal publishing retains its workspace mode');
    assert.equal(outputRequests[1].get('publicationEntryFile'), null, 'normal publishing does not save catalog examples');
    let publishSequence = 0;
    let activeFingerprint = 'profile';
    let changeDuringPreparation = false;
    let currentMode = 'normal';
    let switchModeDuringPreparation = false;
    const conversions = [];
    const removed = [];
    const finalized = [];
    const scrollCallbacks = [];
    const messages = [];
    let previewContainer = null;
    let scrollCount = 0;
    const normalContext = vm.createContext({
        console: {log: (...args) => messages.push(args.join(' ')), error() {}, warn() {}},
        FormData,
        document: {getElementById: id => id === 'pdf-preview-container' ? previewContainer : null},
        setTimeout: (callback, delay) => { if (delay === 3000) scrollCallbacks.push(callback); },
        escapeHtml: text => String(text),
        getCurrentModeForStorage: () => currentMode,
        getFileDetails: name => {
            const slash = name.lastIndexOf('/');
            const dirName = name.slice(0, slash);
            const fileName = name.slice(slash + 1);
            const dot = fileName.lastIndexOf('.');
            return {dirName, baseName: fileName.slice(0, dot), extension: fileName.slice(dot)};
        },
        ensureYamlExists: async () => {},
        prepareFileForConversion: async () => ({
            path: `Test/temp_hoakit_${String(++publishSequence).repeat(32)}_Spine.Rmd`,
            allowAiEnhancement: true,
            runtimeCoverPatches: null,
            profileFingerprint: changeDuringPreparation ? (activeFingerprint = 'changed', 'profile') : activeFingerprint,
            stateAbbr: switchModeDuringPreparation ? (currentMode = 'author', 'CA') : 'CA'
        }),
        publicationProfileFingerprint: () => activeFingerprint,
        convertFile: (path, _format, _id, _ai, _patches, state, authorMode) =>
            new Promise(resolve => conversions.push({path, resolve, state, authorMode})),
        renameOutputFileToOriginalBaseName: async (_id, path) => {
            finalized.push(path);
            return 'Test/Spine.pdf';
        },
        appendExplicitModeFlags: (data, author) => data.append('isAuthorMode', String(author)),
        hoaFetch: async (_url, {body}) => {
            assert.equal(body.get('action'), 'deleteFile');
            assert.equal(body.get('isAuthorMode'), 'false');
            removed.push(body.get('pathFile'));
            return {ok: true, json: async () => ({success: true})};
        },
        hideWorkingAnimation() {},
        PUBLISH_CONFIG: {supported_formats: {pdf: {ext: 'pdf', display_name: 'PDF'}}}
    });
    vm.runInContext(section('    async function convertSinglePublication(', '    // Main publishing function'), normalContext);
    const normalOne = normalContext.convertSinglePublication('association', 'Test/Spine.md', 'pdf', {innerHTML: ''}, 'Test');
    const normalTwo = normalContext.convertSinglePublication('association', 'Test/Spine.md', 'pdf', {innerHTML: ''}, 'Test');
    await new Promise(setImmediate);
    assert.equal(conversions.length, 2);
    assert.equal(conversions[0].state, 'CA', 'conversion receives jurisdiction captured with preparation');
    assert.equal(conversions[0].authorMode, false, 'conversion uses the initial workspace mode');
    assert.notEqual(conversions[0].path, conversions[1].path);
    conversions[1].resolve({success: true, output_file: conversions[1].path.replace(/\.Rmd$/, '.pdf')});
    assert.equal((await normalTwo).outputFile, 'Test/Spine.pdf');
    assert.equal(scrollCallbacks.length, 1);
    scrollCallbacks[0]();
    assert.ok(!messages.some(message => message.includes('No preview container found')),
        'a separate preview window does not produce a missing-container warning');
    previewContainer = {style: {display: 'block'}, scrollIntoView: () => { scrollCount++; }};
    scrollCallbacks[0]();
    assert.equal(scrollCount, 1, 'visible embedded previews still scroll into view');
    previewContainer.style.display = 'none';
    scrollCallbacks[0]();
    assert.equal(scrollCount, 1, 'hidden embedded previews do not scroll');
    previewContainer = null;
    assert.deepEqual(removed, [conversions[1].path]);
    conversions[0].resolve({success: true, output_file: conversions[0].path.replace(/\.Rmd$/, '.pdf')});
    assert.equal((await normalOne).outputFile, 'Test/Spine.pdf');
    assert.deepEqual(removed, [conversions[1].path, conversions[0].path]);
    assert.equal(finalized.length, 2, 'each normal publish finalizes its own conversion result');
    const invalid = normalContext.convertSinglePublication('association', 'Test/Spine.md', 'pdf', {innerHTML: ''}, 'Test');
    await new Promise(setImmediate);
    conversions[2].resolve({success: true, output_file: 'Test/Spine.pdf'});
    assert.equal((await invalid).success, false, 'a stale final output cannot stand in for the current run');
    assert.equal(finalized.length, 2);
    changeDuringPreparation = true;
    const changed = await normalContext.convertSinglePublication('association', 'Test/Spine.md', 'pdf', {innerHTML: ''}, 'Test');
    assert.equal(changed.success, false);
    assert.match(changed.message, /profile changed while preparing/);
    assert.equal(conversions.length, 3, 'a profile switch during Rmd preparation prevents conversion');
    assert.equal(removed.length, 4, 'the rejected run still removes its prepared Rmd');
    changeDuringPreparation = false;
    activeFingerprint = 'profile';
    switchModeDuringPreparation = true;
    const changedMode = await normalContext.convertSinglePublication('association', 'Test/Spine.md', 'pdf', {innerHTML: ''}, 'Test');
    assert.equal(changedMode.success, false);
    assert.match(changedMode.message, /publishing mode changed/);
    assert.equal(conversions.length, 3, 'a mode switch during Rmd preparation prevents conversion');
    assert.equal(removed.length, 5, 'the prepared Rmd is removed from the original workspace');
    assert.ok(source.includes("prepareMdFormData.append('forceRebuild'"), 'rebuild reaches Rmd preparation');
    assert.ok(source.includes("convertFormData.append('forceRebuild'"), 'rebuild reaches legal preparation');
    assert.ok(source.includes('publication-rebuild-checkbox'), 'rebuild control is present in publishing rows');
    console.log('PASS preparation reuse through actual author publish/validation routing, both render orders, rebuilds, input changes, and errors');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
