const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const os = require('node:os');
const { spawnSync } = require('node:child_process');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
function section(start, end, from = 0) {
    const first = source.indexOf(start, from);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first, start);
    return source.slice(first, last).replace(/<\?php[\s\S]*?\?>/g, '');
}
const helpers = section('    function getPublicationAvailableFormats(', '    function initFormatDropdownForRow(');
const formats = ['docx', 'html', 'pdf', 'latex'];
function createRow() {
    const items = formats.map(format => ({
        hidden: false, style: {}, getAttribute: () => format
    }));
    const input = { value: 'html', dataset: {} };
    return {
        dataset: { pubName: 'Test', selectedMdFile: 'Test/A.md', templateId: 'test' },
        items, input, label: {},
        querySelectorAll: () => items,
        querySelector: selector => selector === '.publish-format-select' ? input : null
    };
}
const context = vm.createContext({
    console: { log() {}, warn() {}, error() {} }, FormData,
    setFormatLabel: (row, format) => { row.label.textContent = format; },
    updatePreviewDownloadButtonStates: async () => {},
    updatePackagePublishButtonState: async () => {},
    resolvePublicationAiEnhancementAllowed: async () => true
});
vm.runInContext(helpers, context);
assert.deepEqual(Array.from(context.getPublicationAvailableFormats({})), ['docx', 'pdf']);
assert.throws(() => context.getPublicationAvailableFormats({ available_formats: ['html'] }), /Word or PDF/);
assert.deepEqual(Array.from(context.getPublicationAvailableFormats({ available_formats: ['pdf', 'pdf'] })), ['pdf']);
for (const invalid of [[], ['latex'], ['pdf', 'bad'], 'pdf', false]) {
    assert.throws(() => context.getPublicationAvailableFormats({ available_formats: invalid }), /at least one supported/);
}
for (const mode of ['normal', 'author']) {
    const row = createRow();
    context.applyPublicationAvailableFormats(row, { available_formats: ['pdf'], preferred_format: 'docx' });
    assert.equal(row.input.value, 'docx', mode);
    assert.equal(row.input.dataset.previousFormat, 'docx');
    assert.equal(row.label.textContent, 'docx');
    assert.deepEqual(row.items.filter(item => !item.hidden).map(item => item.getAttribute()), formats);
    context.applyPublicationAvailableFormats(row, {});
    assert.deepEqual(row.items.filter(item => !item.hidden).map(item => item.getAttribute()), formats);
    row.input.value = 'html';
    row.input.dataset.userSelected = 'true';
    context.applyPublicationAvailableFormats(row, { preferred_format: 'pdf' });
    assert.equal(row.input.value, 'html', 'allowed user selection preserved');
    context.applyPublicationAvailableFormats(row, { available_formats: ['docx'], preferred_format: 'pdf' });
    assert.equal(row.input.value, 'html', 'HTML remains available separately');
    row.input.dataset.userSelected = 'false';
    context.applyPublicationAvailableFormats(row, { customized: false, available_formats: ['pdf'], preferred_format: 'latex' });
    assert.equal(row.input.value, 'latex', 'fixed download choices do not restrict supported publishing formats');
}

const controls = ['docx', 'pdf'].map(value => ({ value, checked: true }));
let settingsCollectCalls = 0;
context.document = { querySelectorAll: () => controls, getElementById: () => null };
context.HOATemplateSettingsPreview = {
    collect: container => {
        assert.equal(container, null);
        settingsCollectCalls++;
        return null;
    }
};
context.authorProperties = true;
context.initializePublicationDownloadPicker = () => {};
const initialization = section('        const availableFormats =', '        const specialCheckbox =',
    source.indexOf('function initializePublicationPropertiesForm('));
context.yamlData = { available_formats: ['html', 'pdf'] };
vm.runInContext(initialization, context);
assert.deepEqual(controls.filter(control => control.checked).map(control => control.value), ['pdf']);
const save = section('            const yamlData = JSON.parse', '            HOACoverPages.saveBack',
    source.indexOf('async function savePublicationPropertiesNow('));
context.fullYamlObjectForModal = { title: 'Keep', output: { pdf_document: {} }, preferred_format: 'docx' };
context.getCheckboxValue = id => id === 'modal_prePublished';
const saved = vm.runInContext(`(() => { ${save}; return yamlData; })()`, context);
assert.equal(settingsCollectCalls, 1, 'author save collects template settings');
context.authorProperties = false;
context.fullYamlObjectForModal = {
    title: 'Keep', customized: false, allow_ai_enhancement: true, available_formats: ['docx']
};
const normalSaved = vm.runInContext(`(() => { ${save}; return yamlData; })()`, context);
assert.equal(settingsCollectCalls, 1, 'normal save does not collect template settings');
assert.equal(normalSaved.customized, false, 'normal save preserves the hidden delivery setting');
assert.equal(normalSaved.allow_ai_enhancement, true, 'normal save preserves the hidden AI setting');
assert.deepEqual(Array.from(normalSaved.available_formats), ['docx'], 'normal save preserves hidden downloads');
context.authorProperties = true;
context.fullYamlObjectForModal = { title: 'Keep', output: { pdf_document: {} }, preferred_format: 'docx' };
assert.deepEqual(Array.from(saved.available_formats), ['pdf']);
assert.equal(saved.preferred_format, 'docx');
assert.equal(saved.customized, false);
assert.equal(saved.title, 'Keep');
assert.ok(saved.output.pdf_document);
context.fullYamlObjectForModal.preferred_format = 'html';
assert.equal(vm.runInContext(`(() => { ${save}; return yamlData; })()`, context).preferred_format, 'html',
    'separate HTML publishing preference survives property saves');
controls.forEach(control => { control.checked = false; });
assert.throws(() => vm.runInContext(`(() => { ${save} })()`, context), /at least one supported/);
context.getCheckboxValue = id => id !== 'modal_prePublished';
context.fullYamlObjectForModal.available_formats = ['pdf'];
assert.deepEqual(Array.from(vm.runInContext(`(() => { ${save}; return yamlData; })()`, context).available_formats), ['pdf'],
    'customized saves retain hidden download settings without requiring selections');

const propertiesStart = source.indexOf('function createPublicationPropertiesModalContent(');
const markup = section('                <div style="margin-bottom:15px;">',
    '                <div style="display: grid; grid-template-columns: 1fr 1fr;', propertiesStart);
for (const mode of ['normal', 'author']) {
    context.getCurrentModeForStorage = () => mode;
    const html = vm.runInContext('`' + markup + '`', context);
    assert.ok(!html.includes('Make available as'));
    assert.equal(html.includes('id="modal_specialTemplate"'), mode === 'author');
    assert.ok(!html.includes('<p '), 'Special explanation moved out of visible panel');
    if (mode === 'author') {
        assert.match(html, /<label for="modal_specialTemplate"[^>]*data-toggle="tooltip"[^>]*title="/);
    }
    const downloadMarkup = section('                <fieldset id="modal_availableDownloads"',
        '                <div id="modal_customizationSettings"');
    const downloadHtml = vm.runInContext('`' + downloadMarkup + '`', context);
    assert.ok(downloadHtml.includes('Available downloads:'));
    assert.match(downloadHtml, /id="modal_availableDownloads" hidden/);
    for (const label of ['Word (.docx)', 'PDF (.pdf)']) assert.ok(downloadHtml.includes(label));
    assert.ok(!downloadHtml.includes('Web (.html)'));
    assert.match(downloadHtml, /<legend[^>]*data-toggle="tooltip"[^>]*title="/);
}

const tooltipOptions = [];
context.$ = target => ({
    each(callback) { callback.call({}); },
    tooltip(options) { tooltipOptions.push(options); },
    on() {}
});
context.setTimeout = callback => callback();
const tooltipInitialization = section('        // Initialize Bootstrap tooltips for modal form elements',
    '        await finalizePublicationCoverInitialization(');
vm.runInContext(tooltipInitialization, context);
assert.equal(tooltipOptions[0].trigger, 'hover focus');
assert.equal(tooltipOptions[0].container, 'body');
assert.match(tooltipOptions[0].template, /class="tooltip publication-properties-tooltip"/);
assert.match(source, /\.tooltip\.publication-properties-tooltip\s*\{\s*z-index:\s*3001;/);
const entryPoint = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
assert.ok(entryPoint.includes("dlg.style.zIndex = '3000'"));

async function run() {
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'publication-formats-'));
    const yamlFile = path.join(directory, 'Test_YAML.yaml');
    try {
        const backend = fs.readFileSync(path.join(__dirname, '../utilities/file_functions.php'), 'utf8');
        const first = backend.indexOf("    } elseif ($action === 'saveYamlString')");
        const last = backend.indexOf("    } elseif ($action === 'prepareRmdFile')", first);
        assert.ok(first >= 0 && last > first);
        const result = spawnSync(process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php',
            ['-r', `
                $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
                require $input['autoload'];
                $_POST = [
                    'yamlFileRelativePath' => 'Test_YAML.yaml',
                    'yamlContentString' => "title: Keep\\navailable_formats:\\n  - html\\n  - pdf\\n"
                ];
                $action = 'saveYamlString';
                $assn_ID = 'test';
                $area_segment = 'templates/';
                $rel_pages_base_dir = $input['directory'] . '/';
                function validatePath($path) { return $path; }
                function pruneSupersededCoverBacks($path) {}
                eval('if (false) {' . $input['handler'] . '}');
            `], {
                input: JSON.stringify({
                    directory, handler: backend.slice(first, last),
                    autoload: path.join(__dirname, '../../vendor/autoload.php')
                }),
                encoding: 'utf8'
            });
        assert.equal(result.status, 0, result.stderr || result.stdout);
        const savedResult = JSON.parse(result.stdout);
        assert.equal(savedResult.success, true, savedResult.message);
        assert.equal(fs.readFileSync(yamlFile, 'utf8'), 'title: Keep\navailable_formats:\n  - html\n  - pdf\n',
            'actual saveYamlString handler persists available_formats on disk');
    } finally {
        if (fs.existsSync(yamlFile)) fs.unlinkSync(yamlFile);
        fs.rmdirSync(directory);
    }
    const load = section('    async function loadYamlData(', '    /**\n     * Save individual YAML field');
    context.document.querySelector = () => null;
    context.resolveYamlPathForMarkdown = md => md.replace('.md', '_YAML.yaml');
    context.getSelectedYamlPathForTemplate = () => 'Test/A_YAML.yaml';
    context.PUBLISH_CONFIG = { supported_formats: {} };
    context.getYamlValue = (yaml, format, key, fallback) => yaml[key] ?? fallback;
    let response = { success: true, yamlObject: { title: 'Test', available_formats: ['pdf'] } };
    context.hoaFetch = async () => ({ ok: true, json: async () => response });
    vm.runInContext(load, context);
    const loaded = await context.loadYamlData('1', 'Test', 'Test/A.md', true);
    assert.deepEqual(Array.from(loaded.available_formats), ['pdf'], 'persisted YAML property is retrieved');
    response = { success: false, message: 'Cannot read YAML' };
    await assert.rejects(context.loadYamlData('1', 'Test', 'Test/A.md', true), /Cannot read YAML/);
    const row = createRow();
    let finish;
    context.loadYamlData = () => new Promise(resolve => { finish = resolve; });
    const pending = context.refreshPublicationAvailableFormats(row, '1');
    row.dataset.selectedMdFile = 'Test/B.md';
    finish({ available_formats: ['pdf'] });
    await pending;
    assert.equal(row.input.value, 'html', 'late response for previous variant is ignored');
    context.loadYamlData = async () => ({ available_formats: ['pdf'] });
    await context.refreshPublicationAvailableFormats(row, '1');
    assert.equal(row.input.value, 'html', 'new variant retains HTML for separate web publishing');
    assert.ok(source.includes('await refreshPublicationAvailableFormats(row, fields.assn_ID.value)'));
    assert.ok(source.includes('applyPublicationAvailableFormats(savedRow, yamlData)'));
    assert.ok(source.includes('await refreshPublicationAvailableFormats(row, assn_ID)'));
    console.log('PASS available format defaults, validation, properties, save/reload, both-mode dropdowns, variants, stale loads, and explicit errors');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
