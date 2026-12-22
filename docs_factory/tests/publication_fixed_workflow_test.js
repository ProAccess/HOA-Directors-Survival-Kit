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
    $: () => ({ attr() { return this; }, tooltip() { return this; } }), setFormatLabel() {},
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
    vm.runInContext(section('    async function checkTemplateFiles(', '    /**'), context);
    context.getModeAwareFileListParams = () => ({ assn_ID: '1', pathFile: 'Guide' });
    context.getCurrentModeForStorage = () => 'author';
    context.FormData = FormData;
    let files = [{ name: 'Guide.pdf', isDir: false }];
    context.hoaFetch = async () => ({ ok: true, json: async () => ({ files }) });
    await context.updatePackagePublishButtonState('guide');
    assert.equal(button.disabled, false, 'PDF alone enables packaging for a customized publication.');
    files = [{ name: 'Guide.html', isDir: false }];
    await context.updatePackagePublishButtonState('guide');
    assert.equal(button.disabled, true, 'HTML alone does not enable packaging.');
    context.hoaFetch = async () => ({ ok: false, json: async () => ({ error: 'Listing failed' }) });
    await assert.rejects(context.checkTemplateFiles('Guide', 'Guide'), /Listing failed/);
    await context.updatePackagePublishButtonState('guide');
    assert.equal(button.disabled, true, 'A failed file check cannot enable packaging.');
    vm.runInContext(section('    async function moveToPackagePublish(', '    /**'), context);
    vm.runInContext(section('    async function generateMissingVersions(', '    /**'), context);
    const savedMove = context.moveToPackagePublish;
    let proceeded = 0, missing = 0, generated;
    context.getLastPublicationSelection = () => ({ publicationName: 'Guide', selectedMdFile: 'Guide/Guide.md' });
    context.proceedToPackagePublish = () => { proceeded++; };
    context.showMissingFilesDialog = async () => { missing++; };
    context.pubDoc = async (...args) => { generated = args; };
    context.hoaFetch = async () => ({ ok: true, json: async () => ({ files }) });
    files = [{ name: 'Guide.pdf', isDir: false }];
    await savedMove();
    assert.equal(proceeded, 1, 'PDF alone opens the packaging destination.');
    files = [{ name: 'Guide.html', isDir: false }];
    await savedMove();
    assert.equal(missing, 1, 'An HTML-only publication prompts for a PDF.');
    context.hoaFetch = async () => ({ ok: false, json: async () => ({ error: 'Listing failed' }) });
    await savedMove();
    assert.equal(proceeded, 1, 'A file listing error does not enter packaging.');
    assert.match(context.alertMessage, /Unable to verify the PDF/);
    await context.generateMissingVersions({ publicationName: 'Guide', selectedMdFile: 'Guide/Guide.md' });
    assert.equal(generated[2], 'pdf', 'The missing-example workflow generates only PDF.');
    context.moveToPackagePublish = async () => { moved++; };
    context.applyPublicationAvailableFormats(row, { customized: true, customize: false });
    await context.packageAndPublishTemplate('Guide', 'Guide.md');
    assert.equal(moved, 2, 'Non-customized conversion does not require expression validation.');
    let status;
    context.getLastPublicationSelection = () => ({ publicationName: 'Guide', selectedMdFile: 'Guide/Guide.md' });
    context.enablePackagingButtons = () => {};
    context.updateValidationStatus = (_state, message) => { status = message; };
    const validateStart = packageSource.indexOf('    async function validateTemplate()');
    const validateEnd = packageSource.indexOf('    /**', validateStart);
    vm.runInContext(packageSource.slice(validateStart, validateEnd), context);
    assert.equal(await context.validateTemplate(), true);
    assert.match(status, /expression validation is not applicable/);

    let confirmed = false, warning = '', publishCalls = 0, tested = 0;
    const literalRow = {
        dataset: { customized: 'true', customize: 'false' },
        querySelector: () => ({ value: 'docx' })
    };
    const literalContext = vm.createContext({
        console: { log() {}, warn() {}, error() {} },
        document: {
            querySelector: () => literalRow,
            querySelectorAll: () => [],
            getElementById: () => null
        },
        window: {
            confirm: message => { warning = message; return confirmed; },
            HOASharedContent: {
                reviewRevision: async () => 'revision',
                markTested: async () => { tested++; }
            }
        },
        FormData,
        FILE_UTILS_URL: '/file-utils',
        fields: { assn_ID: { value: '1' } },
        Logger: { debug() {} },
        PUBLISH_CONFIG: { supported_formats: { docx: { display_name: 'Word' } } },
        isCurrentlyInAuthorMode: () => true,
        clearTemplateRowStatus() {},
        showProcessingStatusInTemplateRow() {},
        appendExplicitModeFlags() {},
        hoaFetch: async () => ({ ok: true, json: async () => ({ success: true, hasManifest: false }) }),
        pubDoc: async (...args) => { publishCalls++; assert.equal(args[5], false); return { success: true }; },
        validateSelectedTemplate: () => { throw new Error('Literal publishing must not evaluate expressions'); },
        updatePreviewDownloadButtonStates: async () => {},
        updatePackagePublishButtonState: async () => {}
    });
    vm.runInContext(section('    async function testPublishTemplate(', '    async function findTemplateOutputFileInfo('), literalContext);
    await literalContext.testPublishTemplate('Guide', 'Guide.md');
    assert.match(warning, /Customize is unchecked.*not be suitable for normal use/);
    assert.equal(publishCalls, 0, 'canceling the warning stops Test Publish');
    confirmed = true;
    await literalContext.testPublishTemplate('Guide', 'Guide.md');
    assert.equal(publishCalls, 1, 'continuing renders without the expression validation pipeline');
    assert.equal(tested, 1, 'successful rendering records the shared-content test revision');
    console.log('PASS fixed controls, uploaded-file readiness, direct packaging gates, customized restoration, and Finalize entry paths');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
