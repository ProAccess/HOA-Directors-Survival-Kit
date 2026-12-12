const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/edit.php'), 'utf8');
const start = source.indexOf('        function getTemplateImagePickerRoot()');
const end = source.indexOf('        // Show the image selection dialog for project folders', start);
assert.ok(start >= 0 && end > start);
const formStart = source.indexOf('        function createImageConfigForm(');
const formEnd = source.indexOf('        function initializeImageConfigForm(', formStart);
assert.ok(formStart >= 0 && formEnd > formStart);
const uploadStart = source.indexOf('        async function handleImageUploadFromSelection(');
const uploadEnd = source.indexOf('        // Global flag to prevent multiple image dialogs', uploadStart);
assert.ok(uploadStart >= 0 && uploadEnd > uploadStart);
const chooserStart = source.indexOf('        async function showImageSelectionDialog(');
const chooserEnd = source.indexOf('        // Handle image file selection from the grid', chooserStart);
assert.ok(chooserStart >= 0 && chooserEnd > chooserStart);

class Element {
    constructor(tag) {
        this.tagName = tag;
        this.children = [];
        this.style = {};
        this.dataset = {};
        this.isConnected = true;
        this.textContent = '';
    }
    appendChild(child) { this.children.push(child); return child; }
    append(...children) { children.forEach(child => this.appendChild(child)); }
    replaceChildren() { this.children = []; }
}

const contents = new Element('div');
const dialog = new Element('dialog');
dialog.querySelector = selector => selector === '#templateImagePickerContents' ? contents : null;
const requested = [];
const selections = [];
const listings = {
    'Guide/': [
        {name: 'sections', type: 'directory'},
        {name: 'images-md', type: 'directory'},
        {name: 'outside', type: 'directory', is_symlink: true},
        {name: 'root.png', type: 'file'}
    ],
    'Guide/images-md/': [
        {name: 'cover photo.png', type: 'file'},
        {name: 'secret.png', type: 'file', is_symlink: true},
        {name: 'child', type: 'directory'}
    ],
    'Guide/images-md/child/': [{name: 'diagram.svg', type: 'file'}],
    'Guide/sections/': [{name: 'more-images', type: 'directory'}],
    'Guide/sections/more-images/': [{name: 'map.png', type: 'file'}]
};
const context = {
    console, encodeURIComponent,
    document: {
        createElement: tag => new Element(tag),
        querySelectorAll: () => [dialog],
        body: {classList: {contains: name => name === 'author-mode'}}
    },
    HOAWorkspaceStorage: {getItem: key => key === 'currentPathFile' ? 'templates/Guide/sections/user/Getting_Started.md' : ''},
    HOA_CONFIG: {url_path_file_utils: '/files'},
    getAssnID: () => '1',
    getFileList: async (_id, folder) => {
        requested.push(folder);
        return folder in listings ? {files: listings[folder]} : {error: 'Directory does not exist'};
    },
    isImageFile: name => /\.(png|svg)$/i.test(name),
    hoaRequestUrl: value => value,
    getProjectFolderPath: () => 'templates/Guide/sections/user/',
    selectImageFile: (...args) => selections.push(args),
    handleImageUploadFromSelection() {},
    showDialog() {}
};
context.window = context;
vm.createContext(context);
vm.runInContext(source.slice(start, end), context);
vm.runInContext(source.slice(formStart, formEnd), context);
vm.runInContext(source.slice(uploadStart, uploadEnd), context);
const findButton = text => {
    const visit = node => {
        if (node.tagName === 'button' && node.textContent === text) return node;
        for (const child of node.children) {
            const found = visit(child);
            if (found) return found;
        }
        return null;
    };
    return visit(contents);
};

(async () => {
    assert.equal(context.getTemplateImagePickerRoot(), 'Guide/');
    await context.showTemplateImagePicker();
    assert.deepEqual(requested, ['Guide/']);
    assert.ok(findButton('images-md/'));
    assert.ok(!findButton('outside/'), 'symlinked directories cannot lead outside the template');
    assert.ok(!findButton('root.png'), 'files outside image folders are not selectable');
    assert.ok(findButton('Upload Image to images-md'), 'upload remains available');
    await findButton('images-md/').onclick();
    assert.ok(!findButton('secret.png'), 'symlinked image files are not offered');
    const imageButton = contents.children.find(child => child.tagName === 'div' &&
        child.children.some(button => button.children.some(label => label.textContent === 'cover photo.png'))).children[0];
    imageButton.onclick();
    assert.equal(selections[0][0], 'images-md/cover photo.png', 'insertion is relative to the template root');
    assert.match(imageButton.children[0].src, /Guide%2Fimages-md%2Fcover%20photo.png/);
    const form = context.createImageConfigForm('images-md/cover photo.png', 'cover photo.png');
    assert.match(form, /path=Guide%2Fimages-md%2Fcover%20photo.png/,
        'configuration preview resolves from the template root, not the nested chapter folder');
    await findButton('child/').onclick();
    assert.ok(contents.children.some(child => child.children.some(button =>
        button.children.some(label => label.textContent === 'diagram.svg'))));
    await findButton('Up one folder').onclick();
    await findButton('Up one folder').onclick();
    assert.ok(!findButton('Up one folder'), 'navigation cannot go above the template root');
    await findButton('sections/').onclick();
    await findButton('more-images/').onclick();
    assert.ok(contents.children.some(child => child.children.some(button =>
        button.children.some(label => label.textContent === 'map.png'))));
    listings['Guide/sections/more-images/'] = undefined;
    await findButton('Up one folder').onclick();
    delete listings['Guide/sections/more-images/'];
    await findButton('more-images/').onclick();
    assert.match(contents.textContent, /Directory does not exist/, 'failed folder listing is visible');
    let input;
    let uploadProject;
    let imageApiUrl;
    context.document.createElement = () => {
        input = {click() {}};
        return input;
    };
    context.HOA_CONFIG.url_base = 'https://example.test';
    context.hoaFetch = async url => {
        imageApiUrl = url;
        return {ok: true, json: async () => ({success: true, images_path: 'Guide/images-md/'})};
    };
    context.uploadFileToImagesFolder = async (_file, _id, project) => {
        uploadProject = project;
        return {success: true};
    };
    await context.handleImageUploadFromSelection({
        preventDefault() {},
        target: {closest: () => dialog}
    });
    await input.onchange({target: {files: [{name: 'new.png'}]}});
    assert.equal(new URL(imageApiUrl).searchParams.get('current_path'), 'Guide/');
    assert.equal(uploadProject, 'Guide/', 'uploads from a nested chapter use the template root');
    assert.equal(selections.at(-1)[0], 'images-md/new.png');
    let templateCalls = 0;
    let sharedCalls = 0;
    context.showTemplateImagePicker = async () => { templateCalls++; };
    context.HOASharedContent = {
        editingLibrary: () => false,
        showLibraryImagePicker: async () => { sharedCalls++; }
    };
    vm.runInContext(source.slice(chooserStart, chooserEnd), context);
    await context.showImageSelectionDialog('template');
    await context.showImageSelectionDialog('shared');
    assert.equal(templateCalls, 1, 'This template uses the new browser');
    assert.equal(sharedCalls, 1, 'Shared Files retains its existing picker');
    console.log('PASS template image browsing, root-relative paths, bounded navigation, and errors');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
