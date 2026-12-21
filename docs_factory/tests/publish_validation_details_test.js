const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadBalancedExpressions = require('./template_balanced_expressions_fixture');
const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const parser = fs.readFileSync(path.join(root, 'js/template-balanced-expressions.js'), 'utf8');
const optionDeclarations = (profiler + '\n' + parser).match(/const optionToken = [^\n]+/g);
assert.equal(optionDeclarations.length, 3);
for (const declaration of optionDeclarations) {
    const accepts = vm.runInNewContext(`${declaration}\n(value) => new RegExp('^' + optionToken + '(\\\\s+' + optionToken + ')*$').test(value)`);
    for (const options of [
        'position=float-right width=50% adjust_frame_ht=2 close_frame',
        'width=50% position=float-left adjust_frame_ht=-2 close_frame',
        'width=50% pdf_anchor_strict close_frame',
        'width=50% close_frame=true'
    ]) assert.equal(accepts(options), true, options);
    assert.equal(accepts('3 + 2'), false);
    assert.equal(accepts('ifThen(close_frame, 1, 0)'), false);
}
const balancedStart = profiler.indexOf('        function findBalancedExpressions(content)');
const balancedEnd = profiler.indexOf('\n        }', balancedStart) + '\n        }'.length;
const context = vm.createContext({window: {}});
loadBalancedExpressions(context);
const balanced = vm.runInContext(profiler.slice(balancedStart, balancedEnd) + '\nfindBalancedExpressions', context);
assert.equal(balanced('![Caption](image.png){width=50% position=float-left adjust_frame_ht=-2 close_frame}').length, 0);
assert.equal(balanced('{3 + 2}').length, 1);
assert.equal(balanced('{close_frame}').length, 1);
assert.equal(balanced('{missing_variable}').length, 1);
const from = publish.indexOf('            const detailItems =');
const to = publish.indexOf('            // If final pipeline failed', from);
assert.ok(from >= 0 && to > from);
let displayed;
vm.runInNewContext(publish.slice(from, to), {
    error: {
        message: 'Template has 2 errors.',
        includeErrors: [{filePath: 'tables.md', error: 'File not found'}],
        expressionErrors: [{location: 'line 55', error: 'Unknown variable', expression: 'unknown < 3'}]
    },
    templateId: 'Handbook',
    showProcessingStatusInTemplateRow: (id, message) => { displayed = message; }
});
assert.ok(displayed.includes('tables.md'));
assert.ok(displayed.includes('File not found'));
assert.ok(displayed.includes('line 55'));
assert.ok(displayed.includes('unknown &lt; 3'));
assert.ok(publish.includes('validationError.expressionErrors = genResult.expressionErrors || [];'));
assert.ok(publish.includes('if (!templateError.detailsRendered) errMsgEl.innerHTML'));
assert.ok(publish.includes('if (errMsgEl && !error.detailsRendered)'));
console.log('PASS image boolean options, genuine expressions, specific row errors, HTML escaping and detail preservation');

const status = {innerHTML: '', style: {}};
const validationContext = vm.createContext({
    window: {},
    console: {log() {}, warn() {}, error() {}},
    Logger: {debug() {}},
    document: {getElementById: id => id === 'template-status-Handbook' ? status : null},
    escapeHtml: value => String(value).replace(/[&<>"']/g, char =>
        ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char])),
    clearTemplateRowStatus() { status.innerHTML = ''; status.style.display = 'none'; },
    showFileNotFoundInRow() { status.innerHTML = 'File not found'; },
    showProcessingStatusInTemplateRow() {},
    getSelectedTestProfile: () => ({filename: 'Profile_test.json'}),
    extractTemplateFolderPath: () => 'https://example.test/docs_factory/authorfiles/1/templates/Handbook/',
    saveValidationTracking() {},
    analyzeValidationResult: async (result, selectedTemplate) => ({isValid: result.success, result, selectedTemplate}),
});
const fenceStart = profiler.indexOf('        function maskFencedCodeForScanning(');
const fenceEnd = profiler.indexOf('        // 🎯 MAIN EVALUATION FUNCTION', fenceStart);
assert.ok(fenceStart >= 0 && fenceEnd > fenceStart);
vm.runInContext(profiler.slice(fenceStart, fenceEnd), validationContext);
function loadPublishFunction(start, end) {
    const from = publish.indexOf(start);
    const to = publish.indexOf(end, from);
    assert.ok(from >= 0 && to > from);
    vm.runInContext(publish.slice(from, to), validationContext);
}
loadPublishFunction('    function showValidationErrorsInTemplateRow(', '    /**\n     * Show validation success');
loadPublishFunction('    function showValidationErrorsInTestPublish(', '    /**\n     * Show dialog for handling file switch');
loadPublishFunction('    function normalizeValidationPath(', '    // Mark a template as validated');
loadPublishFunction('    async function validateSelectedTemplate(', '    async function validateTemplateWithDifferentiatedApproach(');
loadPublishFunction('    async function validateTemplateWithDifferentiatedApproach(', '    // PHASE 3 helper: scan processed content');

const failure = {
    isValid: false,
    selectedTemplate: {publicationName: 'Handbook', selectedMdFile: 'Handbook/main.md'},
    result: {
        expressionErrors: [{error: 'Unknown <field>', expression: 'unknown < 3'}],
        filesWithErrors: [{filename: 'Handbook/<include>.md', errorCount: 1}],
    },
};
validationContext.showValidationErrorsInTestPublish(failure, failure.selectedTemplate);
assert.equal(status.style.display, 'block');
assert.ok(status.innerHTML.includes('Unknown &lt;field&gt;'));
assert.ok(status.innerHTML.includes('unknown &lt; 3'));
assert.ok(status.innerHTML.includes('Handbook/&lt;include&gt;.md'));
validationContext.showValidationErrorsInTestPublish(failure, failure.selectedTemplate);
assert.equal(status.style.display, 'block', 'A repeated wrapper display must not erase the failure.');
validationContext.showValidationErrorsInTemplateRow({isValid: false, error: 'Settings <unavailable>'}, 'Handbook');
assert.ok(status.innerHTML.includes('Settings &lt;unavailable&gt;'));

async function testValidationContext() {
    const events = [];
    validationContext.loadTemplateContent = async file => file.endsWith('main.md') ?
        '{requireOnce("calculated.md")}' : '{pub_setting_budget}';
    validationContext.loadPublicationMetadata = async (folder, entry) => {
        events.push({folder, entry});
        validationContext.window.fields = {pub_setting_budget: {value: 220000}};
        return true;
    };
    validationContext.evalExpressions = async () => {
        assert.equal(validationContext.window.fields.pub_setting_budget.value, 220000);
        events.push('evaluated');
    };
    const selected = {publicationName: 'Handbook', selectedMdFile: 'Handbook/main.md', bypassCache: true};
    const result = await validationContext.validateSelectedTemplate(selected);
    assert.equal(result.isValid, true);
    assert.deepEqual(events, [{folder: 'Handbook', entry: 'Handbook/main.md'}, 'evaluated']);

    const guideRoot = path.join(root, 'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit');
    const guideRequests = [];
    validationContext.loadTemplateContent = async file => {
        guideRequests.push(file);
        const relative = file.replace(/^HOA_Directors_Survival_Kit\//, '');
        return fs.readFileSync(path.join(guideRoot, relative), 'utf8');
    };
    validationContext.loadPublicationMetadata = async () => true;
    validationContext.evalExpressions = async () => {};
    const guide = await validationContext.validateSelectedTemplate({
        publicationName: 'HOA_Directors_Survival_Kit',
        selectedMdFile: 'HOA_Directors_Survival_Kit/Authors Guide.md',
        bypassCache: true
    });
    assert.equal(guide.isValid, true, JSON.stringify(guide));
    assert.ok(guideRequests.includes('HOA_Directors_Survival_Kit/sections/author/Shared_Content.md'));
    assert.ok(!guideRequests.some(file => file.includes('Firm disclaimer.md')),
        'fenced include examples are not discovered as guide dependencies');

    validationContext.window.Logger = validationContext.Logger;
    validationContext.setupProfileDataForValidation = async () => {};
    validationContext.markPublicationSource = text => text;
    validationContext.validateImageReferences = async () => [];
    validationContext.evalExpressions = async (_type, _phase, text) => text;
    const includes = [];
    validationContext.getFile = async url => {
        includes.push(url);
        if (url.endsWith('part.md')) return 'Included text';
        throw new Error('File not found');
    };
    const fencedExample = '```text\n{requireOnce("part.md")}\n```\n';
    const expanded = await validationContext.validateTemplateWithDifferentiatedApproach(
        fencedExample + '\n{requireOnce("part.md")}', '/templates/Guide/', {}, 'Guide/main.md');
    assert.equal(expanded.success, true, JSON.stringify(expanded));
    assert.deepEqual(includes, ['/templates/Guide/part.md']);
    assert.ok(expanded.processedContent.includes(fencedExample), 'fenced example is not replaced');
    assert.ok(expanded.processedContent.includes('Included text'), 'actual include is expanded');
    const missing = await validationContext.validateTemplateWithDifferentiatedApproach(
        '```\n{requireOnce("missing.md")}\n```\n{requireOnce("missing.md")}', '/templates/Guide/', {});
    assert.equal(missing.success, false, 'a real missing include still fails validation');
    assert.equal(missing.includeErrors[0].file, 'missing.md');

    validationContext.loadTemplateContent = async () => '{requireOnce("calculated.md")}';
    validationContext.loadPublicationMetadata = async () => false;
    const failed = await validationContext.validateSelectedTemplate(selected);
    assert.equal(failed.isValid, false);
    assert.match(failed.error, /Could not load publication metadata and settings/);
    assert.equal(events.length, 2, 'Missing settings must stop evaluation with an explicit failure.');
    console.log('PASS fresh publication settings before include evaluation and persistent nested/generic validation errors');
}
testValidationContext().catch(error => { console.error(error); process.exitCode = 1; });

async function testValidationRestoration() {
    const saved = new Map();
    const storage = {
        getItem: key => saved.get(key) ?? null,
        setItem: (key, value) => saved.set(key, value)
    };
    const oldSession = new Map();
    const tracking = vm.createContext({
        console: {log() {}, warn() {}, error() {}}, HOAWorkspaceStorage: storage,
        HOA_WORKSPACE_BOOTSTRAP: {account: '1'},
        sessionStorage: {
            getItem: key => oldSession.get(key) ?? null,
            removeItem: key => oldSession.delete(key)
        },
        getCurrentModeForStorage: () => 'author',
        updatePackagePublishTabState() {}, refreshSpecificTemplateValidation: async () => {}
    });
    tracking.window = tracking;
    const start = publish.indexOf('    window.validatedTemplates = new Map();');
    const end = publish.indexOf('    // Invalidate a template (when it gets edited)', start);
    assert.ok(start >= 0 && end > start);
    vm.runInContext(publish.slice(start, end), tracking);
    tracking.checkFileModificationTime = async () => false;
    oldSession.set('hoa.workspace.v1:1:author:hoakit_validated_templates_author',
        JSON.stringify({'Guide/old.md': {validated: true, timestamp: Date.now(), dependencies: []}}));
    tracking.initializeValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/old.md'), false, 'Migrated validation waits for file checks.');
    await tracking.verifyValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/old.md'), true, 'An existing session migrates unchanged validation.');
    assert.equal(oldSession.size, 0, 'Migrated session data cannot resurrect invalidated records later.');
    saved.clear();
    tracking.validatedTemplates.clear();
    const available = new Set(['Guide/main.md', 'Guide/common/Introduction.md', 'Guide/nested/Section.md']);
    tracking.checkFileModificationTime = async file => !available.has(file);
    assert.equal(tracking.resolveValidationIncludePath('Guide', 'common/Introduction.md'), 'Guide/common/Introduction.md');
    assert.equal(tracking.resolveValidationIncludePath('Guide', 'Guide/nested/Section.md'), 'Guide/nested/Section.md');
    assert.equal(tracking.resolveValidationIncludePath('Guide', 'templates/Guide/nested/Section.md'), 'Guide/nested/Section.md');
    await tracking.markTemplateAsValidated('Guide/main.md', [
        tracking.resolveValidationIncludePath('Guide', 'common/Introduction.md'),
        tracking.resolveValidationIncludePath('Guide', 'nested/Section.md')
    ]);
    tracking.initializeValidationTracking();
    await tracking.verifyValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/main.md'), true,
        'Returning to Publish keeps a root verified when nested includes are unchanged.');
    available.delete('Guide/common/Introduction.md');
    await tracking.verifyValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/main.md'), false,
        'Removing a nested include still invalidates its root.');
    tracking.validatedTemplates.clear();
    available.add('Guide/common/Introduction.md');
    tracking.validatedTemplates.set('Guide/main.md', {
        validated: true, timestamp: Date.now(), dependencies: ['common/Introduction.md']
    });
    await tracking.verifyValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/main.md'), true,
        'An older record with a template-relative nested dependency is repaired after verification.');
    assert.equal(tracking.validatedTemplates.get('Guide/main.md').dependencies[0], 'Guide/common/Introduction.md');
    assert.match(saved.get('hoakit_validated_templates_author'), /Guide\/common\/Introduction\.md/);
    tracking.validatedTemplates.clear();
    tracking.checkFileModificationTime = async () => false;
    await tracking.markTemplateAsValidated('Guide/main.md', ['Guide/included.md']);
    tracking.initializeValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/main.md'), false, 'Stored validation is not trusted before checking files.');
    await tracking.verifyValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/main.md'), true, 'An unchanged validation survives refresh.');
    assert.equal(tracking.isTemplateValidated('Guide/included.md'), true, 'Included files retain their validation.');
    tracking.initializeValidationTracking();
    tracking.checkFileModificationTime = async file => file === 'Guide/included.md';
    await tracking.verifyValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/main.md'), false, 'An edited include invalidates the dependent entry.');
    assert.equal(tracking.isTemplateValidated('Guide/included.md'), false, 'An edited file loses its own validation.');
    const invalidationStart = publish.indexOf('    async function invalidateTemplate(');
    const invalidationEnd = publish.indexOf('    // 🎯 TARGETED UPDATE FUNCTIONS', invalidationStart);
    vm.runInContext(publish.slice(invalidationStart, invalidationEnd), tracking);
    await tracking.markTemplateAsValidated('Guide/main.md', ['Guide/included.md']);
    await tracking.invalidateTemplate('Guide/included.md');
    assert.equal(tracking.isTemplateValidated('Guide/main.md'), false, 'An editor save also invalidates dependent entries.');
    tracking.validatedTemplates.set('Guide/legacy.md', {validated: true, timestamp: Date.now()});
    await tracking.verifyValidationTracking();
    assert.equal(tracking.isTemplateValidated('Guide/legacy.md'), false,
        'Older records without dependency information require a new validation.');
    await tracking.markTemplateAsValidated('Guide/race.md');
    let finishCheck;
    tracking.checkFileModificationTime = () => new Promise(resolve => { finishCheck = resolve; });
    const checking = tracking.verifyValidationTracking();
    await tracking.markTemplateAsValidated('Guide/race.md');
    finishCheck(true);
    await checking;
    assert.equal(tracking.validatedTemplates.has('Guide/race.md'), true,
        'An older modification check cannot erase a newly validated result.');

    const row = {querySelectorAll: () => [
        {getAttribute: () => 'Guide/main.md'}, {getAttribute: () => 'Guide/included.md'}
    ]};
    tracking.document = {querySelector: () => row};
    const filesStart = publish.indexOf('    function getTemplateFiles(');
    const filesEnd = publish.indexOf('    /**', filesStart);
    vm.runInContext(publish.slice(filesStart, filesEnd), tracking);
    assert.deepEqual(Array.from(tracking.getTemplateFiles('Guide'), file => file.name), ['main.md', 'included.md'],
        'The overall badge counts every Markdown file, not just the selected one.');

    let restoredBadges = 0;
    let verified = 0;
    Object.assign(tracking, {
        fields: {assn_ID: {value: '1'}},
        document: {body: {classList: {contains: () => true}},
            getElementById: () => ({innerHTML: ''}), querySelectorAll: () => []},
        templateCache: {data: 'old badge', publicationListHash: 'same'},
        isTemplateCacheValid: () => true,
        getFileList: async () => ({files: []}),
        generatePublicationListHash: () => 'same',
        verifyValidationTracking: async () => { verified++; },
        restoreCachedPublicationVariants() {}, restoreLegalOptimizationPreference() {}, restoreFormatPreferences: async () => {},
        refreshTemplateValidationIndicators: async () => { restoredBadges++; },
        HOASharedContent: {refresh() {}}
    });
    const cacheStart = publish.indexOf('    async function loadPublicationsForPublishingSmart(');
    const cacheEnd = publish.indexOf('    /**', cacheStart);
    vm.runInContext(publish.slice(cacheStart, cacheEnd), tracking);
    await tracking.loadPublicationsForPublishingSmart();
    assert.equal(verified, 1, 'Returning to Publish verifies saved validation.');
    assert.equal(restoredBadges, 1, 'Cached table HTML receives current badges before display.');
    console.log('PASS restored validation, edited dependencies, full row badges, and cached Publish table');
}
testValidationRestoration().catch(error => { console.error(error); process.exitCode = 1; });

async function testEmptyMarkdownBadges() {
    const records = new Set();
    const makeBadge = (file, empty) => ({
        dataset: {emptyMarkdown: String(empty)},
        innerHTML: '',
        getAttribute(name) {
            if (name === 'data-file-path') return file;
            if (name === 'data-empty-markdown') return this.dataset.emptyMarkdown;
            return null;
        }
    });
    const empty = makeBadge('Guide/Guide.md', true);
    const other = makeBadge('Guide/other.md', false);
    const heading = {innerHTML: ''};
    let badges = [empty];
    const row = {style: '', querySelectorAll: () => badges};
    let onSave;
    let size = 0;
    const context = vm.createContext({
        console: {log() {}, warn() {}, error() {}},
        window: {},
        fields: {assn_ID: {value: '1'}},
        document: {
            querySelector(selector) {
                if (selector.startsWith('.template-validation-badge')) return heading;
                if (selector.startsWith('tr[')) return row;
                if (selector.includes('Guide/Guide.md')) return empty;
                if (selector.includes('Guide/other.md')) return other;
                return null;
            },
            querySelectorAll: () => badges,
            addEventListener: (_event, handler) => { onSave = handler; }
        },
        isTemplateValidated: file => records.has(file),
        normalizeValidationPath: value => value,
        invalidateTemplate: async file => { records.delete(file); },
        invalidateTemplateCache() {},
        getFileList: async () => ({files: [{name: 'Guide.md', type: 'file', size}]})
    });
    const start = publish.indexOf('    function getTemplateValidationState(');
    const end = publish.indexOf('    /**\n     * Targeted refresh for a specific template path', start);
    assert.ok(start >= 0 && end > start);
    vm.runInContext(publish.slice(start, end), context);
    assert.equal(context.getTemplateValidationState('Guide', [{name: 'Guide.md', isEmpty: true}]), 'empty');
    context.updateTemplateValidationBadge('Guide');
    context.updateFileValidationBadge('Guide/Guide.md', true);
    assert.match(heading.innerHTML, /NO MARKDOWN TO VALIDATE/);
    assert.match(empty.innerHTML, /No Markdown to validate/);
    assert.equal(records.size, 0, 'An empty file is not recorded as verified.');

    badges = [empty, other];
    context.updateTemplateValidationBadge('Guide');
    assert.match(heading.innerHTML, /NEEDS VALIDATION/, 'Empty files do not mask unvalidated content.');
    records.add('Guide/other.md');
    context.updateTemplateValidationBadge('Guide');
    assert.match(heading.innerHTML, /ALL VALIDATED/, 'Empty files do not prevent other content from passing.');
    assert.equal(context.getTemplateValidationState('Guide', [
        {name: 'other.md', isEmpty: false}, {name: 'unverified.md', isEmpty: false}
    ]), 'partial');
    assert.equal(context.getTemplateValidationState('Guide', [{name: 'unknown.md'}]), 'unvalidated',
        'Unknown file size must not be treated as empty.');

    context.refreshSpecificTemplateValidation = async file => {
        context.updateFileValidationBadge(file, true);
        context.updateTemplateValidationBadge('Guide');
    };
    const saveStart = publish.indexOf("    document.addEventListener('hoakit:file-saved'");
    const saveEnd = publish.indexOf('    /**\n     * Template Validation Functions', saveStart);
    assert.ok(saveStart >= 0 && saveEnd > saveStart);
    vm.runInContext(publish.slice(saveStart, saveEnd), context);
    badges = [empty];
    size = 12;
    await onSave({detail: {pathFile: 'Guide/Guide.md'}});
    assert.equal(empty.dataset.emptyMarkdown, 'false');
    assert.match(heading.innerHTML, /NEEDS VALIDATION/, 'Saving content removes the empty exemption.');
    assert.match(empty.innerHTML, /⚠/);
    size = 0;
    await onSave({detail: {pathFile: 'Guide/Guide.md'}});
    assert.match(heading.innerHTML, /NO MARKDOWN TO VALIDATE/, 'Saving an empty file restores the neutral label.');
    context.getFileList = async () => ({error: 'Unavailable'});
    await onSave({detail: {pathFile: 'Guide/Guide.md'}});
    assert.match(heading.innerHTML, /NEEDS VALIDATION/, 'A failed size refresh does not claim an exemption.');
    console.log('PASS empty Markdown badges, mixed validation states, editor saves, and size lookup failure');
}
testEmptyMarkdownBadges().catch(error => { console.error(error); process.exitCode = 1; });
