// Shared content in the editor: managed-copy redirection, include references, library previews and
// the result of automatic template updates after a library file is saved.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '..', '..');
const listeners = {};
const storage = new Map();
const requests = [];
const dialogs = [];
const alerts = [];
const inserted = [];
let responses = {};
let publishRows = [];
const elements = {};

const context = {
    console, URLSearchParams, setTimeout,
    document: {
        body: {classList: {contains: (name) => name === context.mode}},
        addEventListener: (name, callback) => { listeners[name] = callback; },
        getElementById: (id) => elements[id] || null,
        querySelectorAll: (selector) => selector === '#publish_publications_table tr[data-pub-name]' ? publishRows : []
    },
    HOAWorkspaceStorage: {getItem: (key) => storage.get(key) ?? null},
    HOA_AUTHOR_CATALOG_CSRF: 'token',
    hoaFetch: async (url, options) => {
        const body = Object.fromEntries(new URLSearchParams(options.body));
        requests.push(body);
        const key = body.action + (body.operation ? ':' + body.operation : '');
        const result = responses[key];
        if (result instanceof Error) return {ok: false, status: 409, json: async () => ({success: false, error: result.message})};
        return {ok: true, status: 200, json: async () => ({success: true, ...result})};
    },
    showDialog: (options) => dialogs.push(options),
    closeDialog: () => {},
    showAlert: (options) => alerts.push(options),
    insertTemplateVariable: (text) => inserted.push(text),
    mode: 'author-mode'
};
context.window = context;
vm.createContext(context);
vm.runInContext(fs.readFileSync(path.join(root, 'js/shared-content.js'), 'utf8'), context);

const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const callback = profiler.match(/window\.onIncludeFileSelected = async function[\s\S]*?\n        \};\n/);
assert.ok(callback, 'include selection callback is present');
vm.runInContext(callback[0], context);
assert.match(profiler, /const includeFunction = \(functionSignature\.match\(\/\^\\\{\(include\|includeOnce\|require\|requireOnce\)\\\(\/\)/,
    'all four include statements open the file picker');

(async () => {
    const shared = context.HOASharedContent;

    // Managed copies open their library file; other paths are untouched.
    assert.equal(shared.libraryPathFor('templates/Directors_Handbook/common/Disclaimer.md'), 'templates/common_content/Disclaimer.md');
    assert.equal(shared.libraryPathFor('Guide/common/logos/firm.png'), 'common_content/logos/firm.png');
    assert.equal(shared.libraryPathFor('templates/Guide/Guide.md'), null);
    assert.equal(shared.libraryPathFor('templates/common_content/Disclaimer.md'), null);
    assert.equal(shared.libraryPathFor('templates/Guide/1_Guide/common/x.md'), null);
    context.mode = 'normal-mode';
    assert.equal(shared.libraryPathFor('documents/Guide/common/Disclaimer.md'), null, 'normal mode documents are not redirected');
    context.mode = 'author-mode';

    // A template includes a library file through its own managed copy.
    storage.set('currentPathFile', 'templates/Guide/sections/Chapter.md');
    responses['apply:ensure'] = {message: 'Added common/Disclaimer.md.', status: {files: [{path: 'Disclaimer.md', status: 'current'}]}};
    responses.summary = {templates: {}};
    context._includePickerFunction = 'requireOnce';
    await context.onIncludeFileSelected('templates/common_content/Disclaimer.md');
    assert.deepEqual(inserted.pop(), '{requireOnce("common/Disclaimer.md")}');
    const ensure = requests.find((r) => r.operation === 'ensure');
    assert.equal(ensure.templateName, 'Guide');
    assert.equal(ensure.path, 'Disclaimer.md');
    assert.equal(ensure.csrf, 'token');

    // Template files are referenced from the template root, even from a subfolder.
    context._includePickerFunction = 'include';
    await context.onIncludeFileSelected('templates/Guide/sections/Other.md');
    assert.equal(inserted.pop(), '{include("sections/Other.md")}', 'template paths are root-relative');

    // Other templates' files are refused.
    await context.onIncludeFileSelected('templates/Other/Body.md');
    assert.equal(inserted.length, 0);
    assert.match(alerts.pop().message, /only its own files and shared library files/);

    // A copy needing attention still yields the reference, with a warning.
    responses['apply:ensure'] = {message: 'common/Disclaimer.md is already in this template but needs attention.',
        status: {files: [{path: 'Disclaimer.md', status: 'library_updated'}]}};
    context._includePickerFunction = 'includeOnce';
    await context.onIncludeFileSelected('templates/common_content/Disclaimer.md');
    assert.equal(inserted.pop(), '{includeOnce("common/Disclaimer.md")}');
    assert.match(alerts.pop().message, /needs attention/);

    // A failed ensure inserts nothing.
    responses['apply:ensure'] = new Error('Template is busy. Please retry.');
    await context.onIncludeFileSelected('templates/common_content/Disclaimer.md');
    assert.equal(inserted.length, 0);
    assert.match(alerts.pop().message, /busy/);

    // A library file refers to other library files directly and cannot include template files.
    storage.set('currentPathFile', 'templates/common_content/Disclaimer.md');
    const before = requests.length;
    context._includePickerFunction = 'requireOnce';
    await context.onIncludeFileSelected('templates/common_content/Signature.md');
    assert.equal(inserted.pop(), '{requireOnce("common/Signature.md")}');
    assert.equal(requests.length, before, 'no copy is made when editing the library itself');
    context._includePickerFunction = 'requireOnce';
    await context.onIncludeFileSelected('templates/Guide/Body.md');
    assert.equal(inserted.length, 0);
    assert.match(alerts.pop().message, /shared library file can include only other shared library files/);

    // Library previews show common/ images from the library itself.
    assert.equal(shared.previewHtml('<p><img src="common/logo.png" alt=""></p>'), '<p><img src="logo.png" alt=""></p>');
    assert.equal(shared.libraryImagePreviewPath('common/logos/firm logo.svg'),
        'templates/common_content/logos/firm logo.svg');
    assert.equal(shared.libraryImagePreviewPath('images-md/logo.png'), null);
    storage.set('currentPathFile', 'templates/common_content/sections/Disclaimer.md');
    assert.equal(shared.libraryImagePreviewPath('common/logo.svg'), 'templates/common_content/logo.svg',
        'nested library documents resolve shared images from the library root');
    assert.equal(shared.previewHtml('<img src="common/logo.png">'), '<img src="../logo.png">',
        'nested library editor previews resolve from the library root');
    storage.set('currentPathFile', 'templates/Guide/Guide.md');
    assert.equal(shared.previewHtml('<img src="common/logo.png">'), '<img src="common/logo.png">', 'template previews are unchanged');
    assert.equal(shared.libraryImagePreviewPath('common/logo.svg'), null, 'template previews use their managed copies');

    // Exercise the real configuration dialog URL, not only the picker thumbnail.
    const edit = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
    const formStart = edit.indexOf('        function createImageConfigForm(');
    const formEnd = edit.indexOf('        function initializeImageConfigForm(', formStart);
    assert.ok(formStart >= 0 && formEnd > formStart);
    context.getProjectFolderPath = () => 'templates/common_content/sections/';
    context.getAssnID = () => '1';
    context.HOA_CONFIG = {url_path_file_utils: '/docs_factory/utilities/file_functions.php'};
    context.hoaRequestUrl = (url) => url;
    vm.runInContext(edit.slice(formStart, formEnd), context);
    storage.set('currentPathFile', 'templates/common_content/sections/Disclaimer.md');
    const form = context.createImageConfigForm('common/divider-decoration.svg', 'divider-decoration.svg');
    assert.match(form, /path=templates%2Fcommon_content%2Fdivider-decoration.svg/);
    assert.doesNotMatch(form, /common_content%2Fsections%2Fcommon/);

    // Validate the same reference against the library, and template references against their copies.
    const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
    const validationStart = publish.indexOf('    async function validateImageReferences(');
    const validationEnd = publish.indexOf('    // Helper function to set up profile data', validationStart);
    assert.ok(validationStart >= 0 && validationEnd > validationStart);
    const checkedUrls = [];
    context.Logger = {debug() {}};
    const originalFetch = context.hoaFetch;
    context.hoaFetch = async (url) => {
        checkedUrls.push(url);
        return {ok: !url.endsWith('missing.svg')};
    };
    vm.runInContext(publish.slice(validationStart, validationEnd), context);
    const libraryBase = 'https://example.test/docs_factory/authorfiles/1/templates/common_content/sections/';
    let missing = await context.validateImageReferences('![](common/divider-decoration.svg)', libraryBase);
    assert.equal(missing.length, 0);
    assert.equal(checkedUrls.pop(), 'https://example.test/docs_factory/authorfiles/1/templates/common_content/divider-decoration.svg');
    await context.validateImageReferences('![](common/logos/firm logo.svg "Logo")', libraryBase);
    assert.equal(checkedUrls.pop(), 'https://example.test/docs_factory/authorfiles/1/templates/common_content/logos/firm%20logo.svg');
    missing = await context.validateImageReferences('![](common/missing.svg)', libraryBase);
    assert.equal(missing[0].path, 'common/missing.svg', 'genuinely missing library images remain errors');
    const templateBase = 'https://example.test/docs_factory/authorfiles/1/templates/Guide/';
    await context.validateImageReferences('![](common/divider-decoration.svg)', templateBase);
    assert.equal(checkedUrls.pop(), templateBase + 'common/divider-decoration.svg');
    missing = await context.validateImageReferences('![](common/missing.svg)', templateBase);
    assert.equal(missing[0].path, 'common/missing.svg');
    assert.equal(checkedUrls.pop(), templateBase + 'common/missing.svg');
    context.hoaFetch = originalFetch;

    // Saving reports the server-side update and any protected copies.
    await listeners['hoakit:file-saved']({detail: {pathFile: 'templates/common_content/Disclaimer.md',
        sharedPropagation: {updated: ['Guide'], skipped: [{template: 'Handbook', reason: 'needs review'}]}}});
    const report = alerts.pop();
    assert.match(report.message, /Updated: Guide/);
    assert.match(report.message, /Handbook: needs review/);
    assert.equal(report.type, 'warning');

    // Saving an ordinary template file or an unused library file shows no report.
    const alertCount = alerts.length;
    await listeners['hoakit:file-saved']({detail: {pathFile: 'templates/Guide/Guide.md'}});
    await listeners['hoakit:file-saved']({detail: {pathFile: 'common_content/Disclaimer.md',
        sharedPropagation: {updated: [], skipped: []}}});
    assert.equal(alerts.length, alertCount);

    // Review status survives a reload and invalidates only the affected publication.
    const line = {innerHTML: ''};
    publishRows = [{dataset: {pubName: 'Guide'}, querySelector: () => line}];
    elements.sharedContentPackageWarning = {hidden: true, textContent: ''};
    context.currentTemplateData = {name: 'Guide'};
    context.validatedTemplates = new Map([['Guide/Guide.md', {validated: true}], ['Guide/Other.md', {validated: true}]]);
    responses.summary = {templates: {Guide: {files: 1, missing: 0, attention: 0,
        retest: ['Guide.md'], revision: 'new'}}};
    await shared.refresh();
    assert.match(line.innerHTML, /Retest recommended/);
    assert.match(elements.sharedContentPackageWarning.textContent, /You may package now/);
    assert.equal(context.validatedTemplates.has('Guide/Guide.md'), false);
    assert.equal(context.validatedTemplates.has('Guide/Other.md'), true);
    publishRows = [];

    // Library images: a template's image dialog lists them, and choosing one inserts its managed copy.
    context.HOA_CONFIG = {url_path_file_utils: '/docs_factory/utilities/file_functions.php'};
    context.hoaRequestUrl = (url) => url;
    context.getAssnID = () => '1';
    const selectedImages = [];
    context.selectImageFile = (reference, name, tile) => selectedImages.push([reference, name]);
    storage.set('currentPathFile', 'templates/Guide/Guide.md');
    responses.library = {files: [{path: 'logos/firm.png', image: true}, {path: 'Disclaimer.md', image: false}]};
    const section = await shared.imagePickerSection();
    assert.match(section, /data-library-image="logos\/firm.png"/);
    assert.match(section, /path=common_content%2Flogos%2Ffirm.png/);
    assert.doesNotMatch(section, /Disclaimer/, 'only images are offered');
    responses['apply:ensure'] = {message: 'Added.', status: {files: [{path: 'logos/firm.png', status: 'current'}]}};
    const tile = {dataset: {libraryImage: 'logos/firm.png'}};
    await listeners.click({target: {closest: (selector) => selector === '[data-library-image]' ? tile : null}});
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.deepEqual(selectedImages.pop(), ['common/logos/firm.png', 'firm.png']);
    assert.equal(requests.at(-1).operation === 'ensure' || requests.at(-2).operation === 'ensure', true);
    context.imagePickerOverride = () => {};
    assert.equal(await shared.imagePickerSection(), '', 'cover builder image selection is unchanged');
    delete context.imagePickerOverride;
    context.mode = 'normal-mode';
    assert.equal(await shared.imagePickerSection(), '', 'normal mode image selection is unchanged');
    context.mode = 'author-mode';

    console.log('PASS shared content editor redirection, include references, library images and previews, and save-time template updates');
})().catch((error) => {
    console.error('FAIL', error);
    process.exit(1);
});
