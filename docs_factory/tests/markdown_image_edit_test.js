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
