const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../pages/edit.php'), 'utf8');
function section(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from);
    return source.slice(from, to);
}
const context = vm.createContext({});
vm.runInContext(section('        function findEditableMarkdownImage(', '        // Show the image selection dialog'), context);
vm.runInContext(section('        function buildImageMarkdown(', '        // Core upload function'), context);
function detect(text, ch, line = 0) {
    const lines = text.split('\n');
    return context.findEditableMarkdownImage({ getLine: i => lines[i] }, { line, ch });
}
const markdown = '![A caption](images-md/photo(1).png){width=50% cap_label="Long Figure Label" .custom #photo height=20%}';
const line = 'Before ' + markdown + ' after';
for (const cursor of [7, 8, 20, 7 + markdown.length]) {
    const image = detect(line, cursor);
    assert.equal(image.original, markdown);
    assert.equal(image.config.imagePath, 'images-md/photo(1).png');
    assert.equal(image.config.caption, 'A caption');
    assert.equal(image.config.cap_label, 'Long Figure Label');
}
assert.equal(detect(line, 6), null);
assert.equal(detect(line, line.length), null);
for (const text of ['\\![caption](image.png)', '`![caption](image.png)`', '    ![caption](image.png)',
    '![caption][reference]', '![broken](image.png', '![broken](image.png){width=50%']) {
    assert.equal(detect(text, 5), null, text);
}
assert.equal(detect('```\n![caption](image.png)\n```', 5, 1), null);
assert.equal(detect('~~~\n![caption](image.png)\n~~~', 5, 1), null);
const quoted = detect('![Caption [nested]](<images-md/my photo.png> "Optional (title)"){cap_text_font="Encode Sans" width=50%}', 5);
assert.equal(quoted.config.imagePath, '<images-md/my photo.png>');
assert.equal(quoted.config.markdownDestinationSuffix, ' "Optional (title)"');
const spacedMarkdown = '![](images-md/Kit case 750 transparent.png){width=40% position=float-right cap_text_style=italic}';
const spaced = detect(spacedMarkdown, 12);
assert.equal(spaced.config.imagePath, 'images-md/Kit case 750 transparent.png');
assert.equal(spaced.config.imageName, 'Kit case 750 transparent.png');
assert.equal(spaced.config.markdownDestinationSuffix, '');
assert.equal(context.buildImageMarkdown(spaced.config), spacedMarkdown);
const spacedTitle = detect('![](images-md/Kit case 750 transparent.png "Preview title"){width=40%}', 12);
assert.equal(spacedTitle.config.imagePath, 'images-md/Kit case 750 transparent.png');
assert.equal(spacedTitle.config.markdownDestinationSuffix, ' "Preview title"');
assert.equal(detect('![Caption](image.png){cap_label="Say \\"Hello\\""}', 5).config.cap_label, 'Say "Hello"');
const existing = detect(line, 20);
const updated = context.buildImageMarkdown({
    imagePath: existing.config.imagePath,
    caption: 'New [caption]',
    markdownAttributeTokens: existing.config.markdownAttributeTokens,
    markdownDestinationSuffix: existing.config.markdownDestinationSuffix,
    width: '75%', cap_label: 'Long Figure Label'
});
assert.ok(updated.includes('![New \\[caption\\]](images-md/photo(1).png){'));
assert.ok(updated.includes('.custom #photo height=20%'));
assert.ok(updated.includes('width=75%'));
assert.ok(updated.includes('cap_label="Long Figure Label"'));
assert.ok(!updated.includes('width=50%'));
assert.equal(context.buildImageMarkdown({imagePath: 'image.png', caption: 'New', width: '50%'}),
    '![New](image.png){width=50%}');
const pngWithFill = detect('![](image.png){fill=custom width=50%}', 5);
assert.match(context.buildImageMarkdown({
    imagePath: pngWithFill.config.imagePath,
    markdownAttributeTokens: pngWithFill.config.markdownAttributeTokens,
    width: '75%'
}), /fill=custom/);

const controls = Object.fromEntries([
    'caption', 'width', 'fill', 'position', 'h_padding', 'v_padding', 'cap_width', 'cap_space', 'cap_position',
    'cap_h_position', 'cap_text_align', 'cap_text_size', 'cap_text_font', 'cap_text_style', 'cap_label',
    'cap_label_style', 'cap_label_sep', 'md_cap_ht_adj', 'adjust_frame_ht', 'close_frame', 'pdf_anchor_strict'
].map(key => ['img_' + key, {id: 'img_' + key, value: '', type: 'text', tagName: 'INPUT', checked: false}]));
const formContext = vm.createContext({
    console: {log() {}, warn() {}, error() {}},
    document: {
        body: {classList: {contains: () => false}},
        getElementById: id => controls[id],
        querySelectorAll: () => Object.values(controls),
        createElement: () => ({})
    },
    getProjectFolderPath: () => 'Guide/',
    getAssnID: () => '1',
    hoaRequestUrl: value => value,
    HOA_CONFIG: {url_path_file_utils: '/files'}
});
formContext.window = formContext;
vm.runInContext(section('        function createImageConfigForm(', '        // Build markdown with image configuration'), formContext);
const form = formContext.createImageConfigForm('common/divider.svg', 'divider.svg');
assert.match(form, /<\/table>\s*<\/div>\s*$/, 'the form closes its wrapper so the dialog footer remains outside the scrollable body');
assert.match(form, /id="img_fill"/);
const svgOptions = form.match(/<datalist id="img_svg_colors">([\s\S]*?)<\/datalist>/)[1];
assert.doesNotMatch(svgOptions, /<option\b[^>]*>[^<\s]/, 'color suggestions must not display redundant labels');
assert.deepEqual([...svgOptions.matchAll(/<option value="([^"]+)"/g)].map(match => match[1]), [
    'accent', 'accent-darkest', 'accent-darker', 'accent-dark', 'accent-medium',
    'accent-light', 'accent-lighter', 'accent-lightest'
], 'color suggestions follow the palette order after accent');
assert.doesNotMatch(formContext.createImageConfigForm('common/photo.png', 'photo.png'), /id="img_fill"/);
for (const key of ['cap_position', 'cap_h_position', 'cap_text_size', 'cap_text_style', 'cap_label_style']) {
    assert.match(form, new RegExp(`<select id="img_${key}"[\\s\\S]*?<option value="">Default</option>`));
}
formContext.initializeImageConfigForm();
let config = formContext.collectImageConfigData('common/divider.svg', 'divider.svg');
assert.equal(context.buildImageMarkdown(config), '![](common/divider.svg)');
controls.img_caption.value = 'Caption';
controls.img_cap_text_style.value = 'plain';
controls.img_cap_position.value = 'below';
config = formContext.collectImageConfigData('common/divider.svg', 'divider.svg');
assert.equal(context.buildImageMarkdown(config), '![Caption](common/divider.svg){cap_position=below cap_text_style=plain}',
    'explicit values override document-level settings, even when they match a built-in default');
const original = detect('![Caption](common/divider.svg){cap_text_style=plain .custom}', 5);
formContext.initializeImageConfigForm(original.config);
config = formContext.collectImageConfigData(original.config.imagePath, original.config.imageName);
config.markdownAttributeTokens = original.config.markdownAttributeTokens;
assert.equal(context.buildImageMarkdown(config), '![Caption](common/divider.svg){.custom cap_text_style=plain}',
    'editing preserves an explicit default-valued override and unrelated attributes');
const tinted = detect('![](common/divider.svg){width=100px fill=accent-dark .custom}', 5);
formContext.initializeImageConfigForm(tinted.config);
assert.equal(controls.img_fill.value, 'accent-dark');
controls.img_fill.value = '#336699';
config = formContext.collectImageConfigData(tinted.config.imagePath, tinted.config.imageName);
config.markdownAttributeTokens = tinted.config.markdownAttributeTokens;
const recolored = context.buildImageMarkdown(config);
assert.match(recolored, /fill=#336699/);
assert.ok(!recolored.includes('fill=accent-dark'));
assert.ok(recolored.includes('.custom'));
controls.img_fill.value = '';
config = formContext.collectImageConfigData(tinted.config.imagePath, tinted.config.imageName);
config.markdownAttributeTokens = tinted.config.markdownAttributeTokens;
assert.ok(!context.buildImageMarkdown(config).includes('fill='), 'blank restores original color');
controls.img_fill.value = '#12zz';
assert.throws(() => formContext.collectImageConfigData('common/divider.svg', 'divider.svg'), /SVG color/);

const styles = () => ({properties: {}, setProperty(name, value, priority) { this.properties[name] = [value, priority]; }});
const modalDialog = {style: styles()};
const modalContent = {style: styles()};
let dialogOptions;
let initialized = 0;
const dialogContext = vm.createContext({
    console, Date,
    document: {getElementById: () => ({querySelector: selector =>
        selector === '.modal-dialog' ? modalDialog : selector === '.modal-content' ? modalContent : null})},
    createImageConfigForm: () => 'form',
    initializeImageConfigForm: () => { initialized++; },
    collectImageConfigData: () => ({imagePath: 'image.png'}),
    showDialog: options => { dialogOptions = options; options.onOpen(); },
    closeDialog() {}
});
dialogContext.window = dialogContext;
vm.runInContext(section('        function showImageConfigDialog(', '        // Create the image configuration form HTML'), dialogContext);
const dialogResult = dialogContext.showImageConfigDialog('image.png', 'image.png');
assert.equal(dialogOptions.height, '95vh');
assert.deepEqual(Array.from(dialogOptions.rightButtons, button => button.text), ['Cancel', 'Insert']);
assert.deepEqual(modalDialog.style.properties.overflow, ['hidden', 'important']);
assert.deepEqual(modalContent.style.properties.overflow, ['hidden', 'important']);
assert.equal(initialized, 1);
vm.runInContext(dialogOptions.rightButtons[0].onClick, dialogContext);
dialogResult.then(result => assert.equal(result, null));

assert.ok(source.includes('imageDoc.getRange(range.from, range.to) !== existingImage.original'));
assert.ok(source.includes("imageDoc.replaceRange(imageMarkdown, range.from, range.to, '+image-settings')"));
console.log('PASS image cursor boundaries, nested/quoted syntax, code exclusions, unknown options, captions, and replacement guards');

async function checkWorkflow(action) {
    let text = markdown;
    let resolveConfig;
    let cleared = false;
    let insertions = 0;
    const errors = [];
    const doc = {
        markText: () => ({find: () => ({from: 0, to: text.length}), clear: () => { cleared = true; }}),
        getRange: () => text,
        replaceRange: replacement => { text = replacement; }
    };
    const image = detect(markdown, 5);
    const sandbox = vm.createContext({
        window: {selectedImagePath: image.config.imagePath, selectedImageName: image.config.imageName,
            imageDialogCodeMirror: {getDoc: () => doc}, imageDialogExistingImage: image},
        imageDialogInProgress: true,
        console: {log() {}, error() {}},
        setTimeout() {},
        alert: error => errors.push(error),
        closeDialog() {},
        showImageConfigDialog: () => new Promise(resolve => { resolveConfig = resolve; }),
        buildImageMarkdown: context.buildImageMarkdown,
        insertImageWithProperPlacement: () => { insertions++; }
    });
    vm.runInContext(section('        function insertSelectedImage(', '        function insertImageWithProperPlacement('), sandbox);
    sandbox.insertSelectedImage();
    if (action === 'conflict') text += 'changed';
    const before = text;
    resolveConfig(action === 'cancel' ? null : {
        imagePath: image.config.imagePath, caption: 'Updated',
        markdownAttributeTokens: image.config.markdownAttributeTokens
    });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(insertions, 0);
    assert.equal(cleared, true);
    if (action === 'update') assert.ok(text.startsWith('![Updated]'));
    else assert.equal(text, before);
    assert.equal(errors.length, action === 'conflict' ? 1 : 0);
}
Promise.all(['update', 'cancel', 'conflict'].map(checkWorkflow)).then(() => {
    console.log('PASS actual image update workflow, cancellation, conflict rejection and bookmark cleanup');
}).catch(error => {
    console.error(error);
    process.exitCode = 1;
});
