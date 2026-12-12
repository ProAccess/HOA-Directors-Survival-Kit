const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const edit = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
const fileFunctions = fs.readFileSync(path.join(root, 'docs_factory/utilities/file_functions.php'), 'utf8');
const menuPublication = edit.indexOf('>New Publication</a>');
const menuVariant = edit.indexOf('>New Publication Variant...</a>');
const menuNewMarkdown = edit.indexOf('>New Markdown Doc</a>');

assert.ok(menuPublication >= 0 && menuVariant > menuPublication && menuNewMarkdown > menuVariant,
    'variant action immediately follows New Publication in the File menu');
assert.match(edit, /newPublicationVariantType[\s\S]*?<option value="internal" selected>/,
    'Internal is the default type for new variants');
assert.match(edit, /registerRequest\.append\('type', type\)/,
    'the selected variant type is sent with registration');
assert.match(edit, /createRequest\.append\('createOnly', 'true'\)/,
    'new variant masters use a create-only save');
assert.match(fileFunctions, /if \(\(\$_POST\['createOnly'\] \?\? ''\) === 'true'\)[\s\S]*?fopen\(\$createFullPath, 'x'\)/,
    'the server creates the new master exclusively instead of overwriting an existing file');
assert.match(fileFunctions, /str_contains\(\$createFileName, '#'\)/,
    'the create-only endpoint rejects hash characters in filenames');
assert.match(fileFunctions, /str_contains\(\$entryFile, '#'\)/,
    'the registration endpoint rejects filenames that the editor truncates at #');

const helperStart = edit.indexOf('function publicationVariantFilenameError(entryFile)');
const helperEnd = edit.indexOf('// --- MAIN FILE DROPDOWN HANDLER FUNCTIONS ---', helperStart);
assert.ok(helperStart >= 0 && helperEnd > helperStart, 'template-root helper exists');
const variantFunctions = edit.slice(helperStart, helperEnd)
    .replace(/<\?php echo \$url_path_file_utils; \?>/g, '/file_functions.php');
new vm.Script(variantFunctions);

let area = 'templates/';
let currentPathFile = '';
let currentPath = '';
const storage = new Map();
const context = vm.createContext({
    getCurrentAreaSegment: () => area,
    currentPathFile,
    currentPath,
    HOAWorkspaceStorage: {
        getItem: key => storage.get(key) || '',
    },
});
vm.runInContext(edit.slice(helperStart, helperEnd), context);
const templateRoot = () => context.getCurrentTemplateRootForNewPublicationVariant();
assert.ok(context.publicationVariantFilenameError('Guide#1.md'),
    'variant filenames containing # are rejected before saving');
assert.equal(context.publicationVariantFilenameError('User Guide.md'), '',
    'ordinary Markdown filenames remain valid');

context.currentPathFile = 'templates/HOA_Directors_Survival_Kit/sections/user/Chapter.md';
assert.equal(templateRoot(), 'templates/HOA_Directors_Survival_Kit/',
    'a nested file resolves to its template root');
context.currentPathFile = '';
storage.set('currentPath', 'templates/HOA_Directors_Survival_Kit/sections/');
assert.equal(templateRoot(), 'templates/HOA_Directors_Survival_Kit/',
    'the current template folder is resolved from workspace storage');
storage.set('currentPath', 'templates/common_content/');
assert.equal(templateRoot(), '', 'shared content library cannot be treated as a template');
area = 'documents/';
assert.equal(templateRoot(), '', 'normal-mode documents cannot create publication variants');

(async () => {
    area = 'templates/';
    context.currentPathFile = 'templates/HOA_Directors_Survival_Kit/Authors Guide.md';
    const dialogFields = new Map([
        ['newPublicationVariantDescription', { textContent: '' }],
        ['newPublicationVariantLabel', { value: '', dataset: {}, addEventListener() {}, focus() {} }],
        ['newPublicationVariantFile', { value: '', dataset: {}, addEventListener() {} }],
    ]);
    let dialogOptions;
    context.document = {
        querySelector: () => ({ classList: { remove() {} } }),
        getElementById: id => dialogFields.get(id) || null,
    };
    context.isDocumentChanged = false;
    context.showDialog = options => { dialogOptions = options; };
    await context.handleNewPublicationVariantFromMain();
    dialogOptions.onOpen();
    assert.equal(
        dialogFields.get('newPublicationVariantDescription').textContent,
        "Create another publication variant for the current template, 'HOA Directors Survival Kit'.",
        'dialog description names the current template as plain text'
    );
    console.log('Publication variant creation UI checks passed.');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
