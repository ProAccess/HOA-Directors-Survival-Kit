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

    const includeStart = profiler.indexOf('        function insertIncludeWithFilePicker(');
    const includeEnd = profiler.indexOf('        function openIncludeFilePicker(', includeStart);
    assert.ok(includeStart >= 0 && includeEnd > includeStart);
    context.closeTemplatePanel = () => {};
    context.openFileBrowser = () => {};
    context.getCurrentTemplateDirectory = () => 'templates/Guide/';
    vm.runInContext(profiler.slice(includeStart, includeEnd), context);
    context.insertIncludeWithFilePicker('requireOnce');
    assert.match(dialogs.at(-1).dialogMsg, /Shared files are kept in a library folder named <code>common_content<\/code>/);
    assert.equal(dialogs.at(-1).buttons[1].text, 'Shared Files');

    elements.sharedContentPanel = {innerHTML: ''};
    responses.status = {status: {
        files: [{path: 'Disclaimer.md', status: 'differs_from_library', local_modified: 1600000100,
            library_modified: 1600000000, reference: '{requireOnce("common/Disclaimer.md")}', used_by: []},
            {path: 'Edited.md', status: 'edited_here', reference: '', used_by: []},
            {path: 'Both.md', status: 'both_changed', reference: '', used_by: []},
            {path: 'New.md', status: 'not_in_library', reference: '', used_by: []},
            {path: 'Removed.md', status: 'library_missing', reference: '', used_by: []}],
        missing: [{path: 'Missing.md', in_library: true, library_modified: 1600000020, used_by: ['Guide.md']}],
        available: [{path: 'Available.md', library_modified: 1600000030, reference: '{requireOnce("common/Available.md")}'}]
    }};
    await shared.open('Guide');
    assert.match(dialogs.at(-1).dialogMsg, /font-size:0\.875rem/);
    const pane = elements.sharedContentPanel.innerHTML;
    const formatted = (timestamp) => new Date(timestamp * 1000).toLocaleString(undefined, {
        year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit'
    });
    assert.ok(pane.includes(`common modified: ${formatted(1600000100)}`));
    for (const timestamp of [1600000000, 1600000020, 1600000030]) {
        assert.ok(pane.includes(`common_content modified: ${formatted(timestamp)}`));
    }
    assert.match(pane, /When versions differ[\s\S]*review them and choose a version/);
    assert.match(pane, /Modification dates reflect file writes/);
    assert.match(pane, /Differs from common_content/);
    assert.equal((pane.match(/data-operation="use_library"[^>]*>Use Shared File<\/button>\s*<button[^>]*data-operation="save_to_library"[^>]*>Replace Shared File<\/button>/g) || []).length, 3);
    assert.equal((pane.match(/>Save as Shared File<\/button>/g) || []).length, 2);
    assert.match(pane, /<th style="width:22%;">File<\/th><th style="width:16%;">Status<\/th>/);
    assert.doesNotMatch(pane.replace(/<[^>]*>/g, ''), /library/i);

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
    assert.match(alerts.pop().message, /only its own files and files in common_content/);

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
    assert.match(alerts.pop().message, /file in common_content can include only other files in common_content/);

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

    const markdownWithFences = [
        '![](images-md/missing.svg)',
        '```markdown',
        '![Board members at a meeting](images-md/meeting.jpg){width=45% position=float-left}',
        '```',
        '~~~~text',
        '![](images-md/ignored.svg)',
        '~~~',
        '![](images-md/still-ignored.svg)',
        '~~~~~',
        '![](images-md/missing.svg)',
        '```unclosed',
        '![](images-md/unclosed.svg)'
    ].join('\r\n');
    const beforeFenceChecks = checkedUrls.length;
    missing = await context.validateImageReferences(markdownWithFences, templateBase);
    assert.deepEqual(Array.from(missing, entry => entry.path), ['images-md/missing.svg']);
    assert.deepEqual(checkedUrls.slice(beforeFenceChecks), [
        templateBase + 'images-md/missing.svg',
        templateBase + 'images-md/unclosed.svg'
    ], 'only real images, including those following an unclosed fence, are checked');
    const fenceOnlyStart = checkedUrls.length;
    await context.validateImageReferences('```markdown\n![](images-md/example.jpg)\n```', templateBase);
    assert.equal(checkedUrls.length, fenceOnlyStart, 'fenced examples do not trigger image requests');
    const guide = fs.readFileSync(path.join(root,
        'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/App_User_Guide.md'), 'utf8');
    const guideExample = guide.match(/```markdown\n!\[Board members at a meeting\][\s\S]*?\n```/);
    assert.ok(guideExample, 'the author guide contains the original fenced example');
    await context.validateImageReferences(guideExample[0], templateBase);
    assert.equal(checkedUrls.length, fenceOnlyStart, 'the author guide example does not request meeting.jpg');
    const nestedFences = [
        '> ```markdown',
        '> ![](images-md/quoted.svg)',
        '> ```',
        '',
        '- Example:',
        '',
        '    ~~~~markdown',
        '    ![](images-md/list.svg)',
        '    ~~~~',
        '',
        '- ```markdown',
        '  ![](images-md/list-inline.svg)',
        '  ```',
        '',
        '![](images-md/missing.svg)'
    ].join('\n');
    const nestedStart = checkedUrls.length;
    missing = await context.validateImageReferences(nestedFences, templateBase);
    assert.deepEqual(Array.from(missing, entry => entry.path), ['images-md/missing.svg']);
    assert.deepEqual(checkedUrls.slice(nestedStart), [templateBase + 'images-md/missing.svg'],
        'nested fenced examples do not hide real image references');
    const brokenQuoteStart = checkedUrls.length;
    await context.validateImageReferences('> ```markdown\n> ![](images-md/quoted.svg)\n\n![](images-md/real.svg)\n```', templateBase);
    assert.ok(checkedUrls.slice(brokenQuoteStart).includes(templateBase + 'images-md/real.svg'),
        'a fence cannot extend beyond its block quote');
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
    await shared.showLibraryImagePicker();
    const section = dialogs.at(-1).dialogMsg;
    assert.equal(dialogs.at(-1).rightButtons[0].text, 'Done');
    assert.equal(dialogs.at(-1).rightButtons[0].onClick, 'closeImageDialog(event)');
    assert.match(section, /data-library-image="logos\/firm.png"/);
    assert.match(section, /path=common_content%2Flogos%2Ffirm.png/);
    assert.match(section, /template receives a managed copy/);
    assert.doesNotMatch(section, /Disclaimer/, 'only images are offered');
    responses['apply:ensure'] = {message: 'Added.', status: {files: [{path: 'logos/firm.png', status: 'current'}]}};
    const tile = {dataset: {libraryImage: 'logos/firm.png'}};
    await listeners.click({target: {closest: (selector) => selector === '[data-library-image]' ? tile : null}});
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.deepEqual(selectedImages.pop(), ['common/logos/firm.png', 'firm.png']);
    assert.equal(requests.at(-1).operation === 'ensure' || requests.at(-2).operation === 'ensure', true);
    storage.set('currentPathFile', 'templates/common_content/Disclaimer.md');
    await shared.showLibraryImagePicker();
    assert.match(dialogs.at(-1).dialogMsg, /shared file uses images from common_content only/);
    responses.library = new Error('Shared images unavailable');
    context.imageDialogInProgress = true;
    await shared.showLibraryImagePicker();
    assert.equal(context.imageDialogInProgress, false);
    assert.match(alerts.at(-1).message, /Shared images unavailable/);

    const pickerStart = edit.indexOf('        async function showImageSelectionDialog(');
    const pickerEnd = edit.indexOf('        // Handle image file selection from the grid', pickerStart);
    assert.ok(pickerStart >= 0 && pickerEnd > pickerStart);
    let mode = 'author-mode';
    let editingShared = false;
    let sharedPickerCalls = 0;
    let templatePickerCalls = 0;
    const imageDialogs = [];
    const pickerAlerts = [];
    let closed = 0;
    const picker = {
        console: {log() {}, error() {}},
        document: {body: {classList: {contains: (name) => name === mode}}, getElementById: () => null,
            querySelectorAll: () => []},
        HOAWorkspaceStorage: {getItem: (key) => key === 'currentPathFile' ? 'templates/Guide/Guide.md' : ''},
        HOA_CONFIG_READY: true,
        HOA_CONFIG: {url_base: 'https://example.test', url_path_file_utils: '/files'},
        HOASharedContent: {sourceDescription: shared.sourceDescription, editingLibrary: () => editingShared,
            showLibraryImagePicker: async () => { sharedPickerCalls++; }},
        getAssnID: () => '1',
        hoaFetch: async () => ({ok: true, json: async () => ({success: true, images_path: 'Guide/images-md/'})}),
        getFileList: async () => ({files: []}),
        showTemplateImagePicker: async () => { templatePickerCalls++; },
        showDialog: (options) => imageDialogs.push(options),
        closeDialog: () => { closed++; },
        setTimeout() {},
        alert: (message) => pickerAlerts.push(message)
    };
    picker.window = picker;
    vm.createContext(picker);
    vm.runInContext(edit.slice(pickerStart, pickerEnd), picker);
    await picker.showImageSelectionDialog();
    assert.deepEqual(Array.from(imageDialogs.at(-1).buttons, (button) => button.text), ['Cancel', 'Shared Files', 'This template']);
    assert.equal(imageDialogs.at(-1).dialogMsg, shared.sourceDescription);
    assert.match(imageDialogs.at(-1).buttons[0].onclick, /closeImageDialog/);
    picker.event = {};
    vm.runInContext(imageDialogs.at(-1).buttons[1].onclick, picker);
    await new Promise((resolve) => setTimeout(resolve, 0));
    assert.equal(closed, 1, 'choosing a source closes the choice dialog');
    assert.equal(sharedPickerCalls, 1, 'Shared Files opens the existing shared image picker');
    await picker.showImageSelectionDialog('template');
    assert.equal(templatePickerCalls, 1, 'This template opens the bounded template image browser');
    editingShared = true;
    await picker.showImageSelectionDialog();
    assert.equal(sharedPickerCalls, 2, 'shared files can only choose shared images');
    editingShared = false;
    mode = 'normal-mode';
    await picker.showImageSelectionDialog();
    assert.match(imageDialogs.at(-1).dialogMsg, /No images found in images-md folder/, 'normal mode skips the source choice');
    mode = 'author-mode';
    picker.imagePickerOverride = () => {};
    await picker.showImageSelectionDialog();
    assert.match(imageDialogs.at(-1).dialogMsg, /No images found in images-md folder/, 'cover builder skips the source choice');
    const stateStart = edit.indexOf('        var imageDialogInProgress = false;');
    const stateEnd = edit.indexOf('        // Handler for Insert Image from File menu', stateStart);
    assert.ok(stateStart >= 0 && stateEnd > stateStart);
    vm.runInContext(edit.slice(stateStart, stateEnd), picker);
    picker.imageDialogInProgress = true;
    picker.closeImageDialog({});
    assert.equal(picker.imageDialogInProgress, false, 'cancelling releases the image dialog lock');
    picker.document.getElementById = (id) => id === 'modal_dialog'
        ? {querySelector: (selector) => selector.includes('.modal-title') ? {textContent: 'Insert Image'} : null}
        : null;
    assert.equal(picker.isImageDialogOpen(), true, 'the modal source choice is recognized as an open image dialog');

    const selectionStart = edit.indexOf('        async function selectImageFile(');
    const selectionEnd = edit.indexOf('        // Insert the selected image into the editor', selectionStart);
    const uploadStart = edit.indexOf('        async function handleImageUploadFromSelection(');
    const uploadEnd = edit.indexOf('        // Global flag to prevent multiple image dialogs', uploadStart);
    vm.runInContext(edit.slice(selectionStart, selectionEnd) + edit.slice(uploadStart, uploadEnd), picker);
    let input;
    let selected;
    let insertions = 0;
    let uploads = 0;
    const pickerDialog = {isConnected: true, closest() { return this; }};
    picker.document.createElement = () => (input = {click() {}});
    picker.isImageFile = name => name.endsWith('.png');
    picker.uploadFileToImagesFolder = async (file, id, project, refreshBrowser) => {
        uploads++;
        assert.equal(project, 'Guide/');
        assert.equal(refreshBrowser, false, 'image picker uploads must not reopen an unrelated file browser');
        return {success: true};
    };
    picker.insertSelectedImage = () => { insertions++; };
    picker.imagePickerOverride = async image => { selected = image; };
    picker.closeDialog = ({target}) => { assert.equal(target, pickerDialog); closed++; };
    const uploadEvent = {preventDefault() {}, target: {closest: () => pickerDialog}};
    await picker.handleImageUploadFromSelection(uploadEvent);
    assert.equal(uploads, 0, 'cancelling the file chooser leaves the picker open');
    await input.onchange({target: {files: [{name: 'new.png'}]}});
    assert.equal(selected.absolutePath, 'Guide/images-md/new.png', 'uploads use the same cover selection handoff');
    assert.equal(insertions, 0, 'cover uploads do not insert into the Markdown editor');
    picker.imagePickerOverride = null;
    await picker.handleImageUploadFromSelection(uploadEvent);
    await input.onchange({target: {files: [{name: 'normal.png'}]}});
    assert.equal(insertions, 1, 'normal editor uploads still open image insertion');
    await picker.handleImageUploadFromSelection(uploadEvent);
    pickerDialog.isConnected = false;
    await input.onchange({target: {files: [{name: 'late.png'}]}});
    assert.equal(uploads, 2, 'a closed picker cannot start a late upload');
    pickerDialog.isConnected = true;
    picker.imagePickerOverride = async image => { selected = image; };
    picker.uploadFileToImagesFolder = async () => ({success: false, error: 'disk full'});
    await picker.handleImageUploadFromSelection(uploadEvent);
    await input.onchange({target: {files: [{name: 'failed.png'}]}});
    assert.match(pickerAlerts.at(-1), /disk full/, 'upload failures are reported without closing the picker');
    assert.equal(selected.fileName, 'new.png', 'failed uploads are never selected');

    const browserStart = edit.indexOf('        async function openFileBrowser(');
    const browserEnd = edit.indexOf('        // --- Function to update existing browser view ---', browserStart);
    const tableStart = edit.indexOf('        function generateFileTableRows(');
    const tableEnd = edit.indexOf('        // Helper function to determine if a file can be previewed', tableStart);
    const updateEnd = edit.indexOf('        // Function to generate directory options', browserEnd);
    const selectStart = edit.indexOf('        function selectFileForInclude(');
    const selectEnd = edit.indexOf('        // Function to update the Open button state', selectStart);
    assert.ok(browserStart >= 0 && browserEnd > browserStart && updateEnd > browserEnd && tableStart >= 0 && tableEnd > tableStart && selectStart >= 0 && selectEnd > selectStart);
    const browserDialogs = [];
    const includes = [];
    let browserClosed = 0;
    const browser = {
        console: {log() {}, error() {}},
        document: {querySelector: () => null},
        _includePickerFunction: 'requireOnce',
        getFileList: async () => ({files: [
            {name: 'Sections', type: 'directory', size: null},
            {name: 'Logo.png', type: 'file', size: 1},
            {name: 'Chapter.md', type: 'file', size: 2}
        ]}),
        generateDirectoryOptions: () => '',
        isDocumentChanged: false, currentPathFile: '', currentFile: '',
        isEditingMarkdownFile: () => true,
        currentSortColumn: 'name', currentSortDirection: 'asc',
        sortFiles: (files) => files,
        formatFileSize: (size) => String(size),
        setTimeout() {},
        showDialog: (options) => browserDialogs.push(options),
        closeDialog: () => { browserClosed++; },
        onIncludeFileSelected: (file) => includes.push(file),
        HOAWorkspaceStorage: {setItem() {}},
        clearFileSelection() {},
        event: {stopPropagation() {}}
    };
    browser.window = browser;
    vm.createContext(browser);
    vm.runInContext(edit.slice(browserStart, updateEnd) + edit.slice(tableStart, tableEnd) + edit.slice(selectStart, selectEnd), browser);
    await browser.openFileBrowser('1', 'Guide/', null, 'include_file_selection');
    const browserHtml = browserDialogs.at(-1).dialogMsg;
    assert.match(browserHtml, /Double-click a Markdown file, or click its Select button/);
    assert.match(browserHtml, /browse-table hide-checkbox-column/);
    assert.match(browserHtml, /\.hide-checkbox-column \.actions-cell \{ text-align: center; \}/);
    const rows = browserHtml.match(/<tr class="(?:directory-row|file-row)[\s\S]*?<\/tr>/g);
    assert.equal(rows.length, 3);
    assert.doesNotMatch(rows[0], /<button/);
    assert.match(rows[0], /ondblclick="handleDoubleClick/);
    assert.doesNotMatch(rows[1], /include-file-select|ondblclick=/);
    assert.match(rows[2], /class="dialog-button include-file-select"/);
    const selectClick = rows[2].match(/onclick="(event\.stopPropagation\(\); selectFileForInclude\([^"]+\))"/);
    const doubleClick = rows[2].match(/ondblclick="(selectFileForInclude\([^"]+\))"/);
    assert.ok(selectClick && doubleClick);
    vm.runInContext(selectClick[1], browser);
    vm.runInContext(doubleClick[1], browser);
    assert.deepEqual(includes, ['templates/Guide/Chapter.md', 'templates/Guide/Chapter.md']);
    assert.equal(browserClosed, 2);
    const browserDiv = {dataset: {mode: 'include_file_selection'}};
    const tableDiv = {innerHTML: ''};
    browser.document.querySelector = () => browserDiv;
    browser.document.getElementById = (id) => id === 'browser-table' ? tableDiv : null;
    await browser.updateBrowserView('1', 'Guide/Sections/', 'include_file_selection');
    assert.equal(browserDiv.dataset.currentPath, 'Guide/Sections/');
    assert.match(tableDiv.innerHTML, /browse-table hide-checkbox-column/);
    assert.match(tableDiv.innerHTML, /selectFileForInclude\('Guide\/Sections\/Chapter\.md'\)/);
    const directoryOnly = [{name: 'Sections', type: 'directory'}];
    const browseTable = browser.generateFileTable(directoryOnly, '1', 'Guide/', 'browse');
    assert.match(browseTable, /class="browse-table"/);
    assert.match(browseTable, /title="Delete Directory"/);
    const openTable = browser.generateFileTable(directoryOnly, '1', 'Guide/', 'open');
    assert.match(openTable, /class="browse-table hide-actions-column"/);
    const downloadTable = browser.generateFileTable(directoryOnly, '1', 'Guide/', 'publication_download_selection');
    assert.match(downloadTable, /class="browse-table hide-actions-column"/);

    console.log('PASS shared content editor redirection, include references, library images and previews, and save-time template updates');
})().catch((error) => {
    console.error('FAIL', error);
    process.exit(1);
});
