const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const packageSource = fs.readFileSync(path.join(__dirname, '../../pages/package_publish.php'), 'utf8');
function section(start, end) {
    const first = source.indexOf(start);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first);
    return source.slice(first, last).replace(/<\?php[\s\S]*?\?>/g, '');
}
const render = { toggleAttribute(name, value) { this.hidden = value; } };
const fixed = { toggleAttribute(name, value) { this.hidden = value; } };
const row = {
    dataset: { pubName: 'Guide', selectedMdFile: 'Guide/Guide.md' },
    querySelector: selector => selector === '.publication-render-controls' ? render :
        selector === '.publication-fixed-downloads' ? fixed : null,
    querySelectorAll: () => [], getAttribute(name) { return name === 'data-selected-md-file' ? this.dataset.selectedMdFile : 'Guide'; }
};
const button = { closest: () => row, style: {}, disabled: true };
let ready = true;
let moved = 0;
const context = vm.createContext({
    console, document: { querySelector: () => row, getElementById: () => button },
    $: () => ({ attr() {} }), setFormatLabel() {},
    requestFixedPublicationReadiness: async () => ({ ready, customized: false, reason: 'Missing PDF' }),
    HOAAuthorPublication: { remember() {} }, savePublicationSelection() {},
    isTemplateValidated() { throw new Error('Fixed publication must not run expression validation.'); },
    window: {}, alert(message) { context.alertMessage = message; },
    moveToPackagePublish: async () => { moved++; }
});
vm.runInContext(section('    function applyPublicationAvailableFormats(', '    async function requestFixedPublicationReadiness('), context);
context.applyPublicationAvailableFormats(row, { customized: false });
assert.equal(render.hidden, true);
assert.equal(fixed.hidden, false);
vm.runInContext(section('    async function updatePackagePublishButtonState(', '    /**'), context);
vm.runInContext(section('    async function packageAndPublishTemplate(', '    // Helper: resolve mode-aware'), context);
vm.runInContext(section('    function getFileDetails(', '    function isMarkdownFile('), context);
const finalizeStart = packageSource.indexOf('    function finalizePublicationInfo(');
const finalizeEnd = packageSource.indexOf('    /**', finalizeStart);
assert.ok(finalizeStart >= 0 && finalizeEnd > finalizeStart);
let openedPublication;
context.openPublicationInfoModal = (templateName, rootMdFile) => {
    openedPublication = { templateName, rootMdFile };
};
context.showAlert = message => { context.alertMessage = message; };
vm.runInContext(packageSource.slice(finalizeStart, finalizeEnd), context);
for (const file of ['Guide.md', 'Companion Guide.md']) {
    for (const field of ['path', 'markdownFile']) {
        context.window.currentTemplateData = { name: 'Guide', [field]: `Guide/${file}` };
        context.finalizePublicationInfo();
        assert.deepEqual(openedPublication, { templateName: 'Guide', rootMdFile: file },
            'Finalize passes the selected manifest entry filename, not a folder-qualified path.');
    }
}
context.window.currentTemplateData = { name: 'Guide', path: 'Guide.md' };
context.finalizePublicationInfo();
assert.equal(openedPublication.rootMdFile, 'Guide.md', 'Bare filenames remain supported.');
context.window.currentTemplateData = null;
openedPublication = null;
context.finalizePublicationInfo();
assert.equal(openedPublication, null, 'No selection cannot open publication properties.');
assert.match(context.alertMessage, /No template selected/);
async function main() {
    await context.updatePackagePublishButtonState('guide');
    assert.equal(button.disabled, false, 'Uploaded files enable catalog Publish without HTML.');
    await context.packageAndPublishTemplate('Guide', 'Guide.md');
    assert.equal(moved, 1, 'Fixed publication bypasses expression validation and routes to packaging.');
    ready = false;
    await context.updatePackagePublishButtonState('guide');
    assert.equal(button.disabled, true);
    await context.packageAndPublishTemplate('Guide', 'Guide.md');
    assert.equal(moved, 1, 'Missing required files block packaging even if action is called directly.');
    assert.match(context.alertMessage, /Missing PDF/);
    context.applyPublicationAvailableFormats(row, { customized: true });
    assert.equal(render.hidden, false, 'Switching back restores generation controls.');
    assert.equal(fixed.hidden, true);
    console.log('PASS fixed controls, uploaded-file readiness, direct packaging gates, customized restoration, and Finalize entry paths');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
