const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');
const root = path.join(__dirname, '../..');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const result = spawnSync(process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php', ['-r', `
require 'docs_factory/utilities/publications_manifest.php';
function check($ok, $message) { if (!$ok) throw new RuntimeException($message); }
$dir = sys_get_temp_dir() . '/delivery-' . bin2hex(random_bytes(8));
mkdir($dir);
$entry = 'Universal Guide.md';
$yaml = "$dir/" . derivePublicationYamlFilename($entry);
$manifest = ['publications' => [['entry_file' => $entry, 'type' => 'publication']]];
try {
    file_put_contents("$dir/$entry", 'Unmodified document');
    check(getPublicationDeliverySettings($dir, $entry)['customized'], 'Legacy defaults to customized');
    file_put_contents($yaml, "---\\ntitle: Guide\\ncustomized: false\\navailable_formats: [pdf, docx, html]\\n---");
    $settings = getPublicationDeliverySettings($dir, $entry);
    check($settings === ['customized' => false, 'available_formats' => ['docx', 'pdf']], 'Read saved settings; legacy HTML excluded');
    try { validatePublicationDownloadFiles($dir, $manifest); throw new LogicException('Missing downloads accepted'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'Publish the required'), 'Missing file error explicit'); }
    file_put_contents("$dir/converted.pdf", 'PDF version one');
    file_put_contents("$dir/converted.docx", 'Word version one');
    savePublicationExampleOutput($dir, $entry, "$dir/converted.pdf", 'pdf');
    savePublicationExampleOutput($dir, $entry, "$dir/converted.docx", 'docx');
    validatePublicationDownloadFiles($dir, $manifest);
    check(file_get_contents("$dir/examples/Universal Guide.pdf") === 'PDF version one', 'PDF exact bytes');
    check(file_get_contents("$dir/examples/Universal Guide.docx") === 'Word version one', 'Word exact bytes');
    file_put_contents("$dir/converted.pdf", 'PDF version two');
    savePublicationExampleOutput($dir, $entry, "$dir/converted.pdf", 'pdf');
    check(file_get_contents("$dir/examples/Universal Guide.pdf") === 'PDF version two', 'Successful republish replaces download');
    file_put_contents("$dir/converted.pdf", '');
    try { savePublicationExampleOutput($dir, $entry, "$dir/converted.pdf", 'pdf'); throw new LogicException('Empty output accepted'); }
    catch (RuntimeException $e) {}
    check(file_get_contents("$dir/examples/Universal Guide.pdf") === 'PDF version two', 'Failure retains previous download');
    check(!glob("$dir/examples/.publication-*"), 'Staging files cleaned');
    foreach (["customized: nope", "customized: false\\navailable_formats: [html]"] as $invalid) {
        file_put_contents($yaml, $invalid);
        try { getPublicationDeliverySettings($dir, $entry); throw new LogicException('Bad settings accepted'); }
        catch (RuntimeException $e) {}
    }
    $source = file_get_contents('pages/publications.php');
    $start = strpos($source, 'function renderPublicationEntry(');
    $end = strpos($source, 'mysqli_close($conn);', $start);
    eval(substr($source, $start, $end - $start));
    $data = [
        'pub_id' => 1, 'pub_title' => 'Universal', 'pub_subtitle' => '', 'pub_author' => 'Author',
        'position' => '', 'organization' => '', 'kind' => 'companion', 'pin_order' => null,
        'template_folder_url' => '', 'template_dir_name' => 'Test', 'base_pub_filename' => $entry,
        'author_id' => 1, 'generated_doc_folder_base' => 'Universal_Guide',
        'pub_description' => 'Description', 'pub_examples_folder_filesystem' => "$dir/examples/",
        'pub_examples_folder_url' => '/examples/', 'link_example_pdf' => 'Universal Guide.pdf',
        'link_example_html' => '', 'customized' => false, 'available_formats' => ['docx', 'pdf']
    ];
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, 'Download:') && str_contains($html, 'Universal%20Guide.docx') &&
        str_contains($html, 'Universal%20Guide.pdf'), 'Fixed card links to both exact example filenames');
    check(!str_contains($html, 'AI enhance') && !str_contains($html, 'Create &amp; Edit') &&
        !str_contains($html, 'pub-checkbox'), 'Fixed card skips generation controls and selection');
    $data['customized'] = true;
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, 'Create &amp; Edit') && str_contains($html, 'AI enhance'), 'Customized actions');
    check(!str_contains($html, 'Download:'), 'Customized cards do not download samples as final documents');
    echo "PASS delivery settings, actual published copies, failed republish preservation, readiness validation, and fixed/customized catalog rendering\\n";
} finally {
    foreach (glob("$dir/examples/*") ?: [] as $file) unlink($file);
    if (is_dir("$dir/examples")) rmdir("$dir/examples");
    foreach (glob("$dir/*") as $file) unlink($file);
    rmdir($dir);
}
`], { cwd: root, encoding: 'utf8' });
assert.equal(result.status, 0, result.stderr || result.stdout);
process.stdout.write(result.stdout);

function section(source, start, end, from = 0) {
    const first = source.indexOf(start, from);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first, start);
    return source.slice(first, last);
}
const checkbox = { checked: true, setAttribute(key, value) { this[key] = value; } };
const panel = { hidden: false };
const context = vm.createContext({
    document: { getElementById: id => id === 'modal_customized' ? checkbox : panel }
});
const initialization = section(publish, "        const customized = document.getElementById('modal_customized');",
    '        const availableFormats =', publish.indexOf('function initializePublicationPropertiesForm('));
for (const value of [undefined, true, false]) {
    context.yamlData = { customized: value };
    vm.runInContext(`{ ${initialization} }`, context);
    assert.equal(checkbox.checked, value !== false);
    assert.equal(panel.hidden, value === false);
}
const toggle = publish.match(/onchange="(document\.getElementById\('modal_customizationSettings'\)[^"]+)"/)[1];
for (const checked of [true, false]) {
    checkbox.checked = checked;
    vm.runInContext(`(function(){${toggle}}).call(document.getElementById('modal_customized'))`, context);
    assert.equal(panel.hidden, !checked);
}
assert.ok(publish.indexOf('id="modal_customized"') < publish.indexOf('id="modal_yamlDate"'));
assert.ok(!generate.includes('aiEnhanceCreateTop') && !generate.includes('aiEnhanceCreateBottom'));
context.sel_pub_div = { querySelector: () => ({ checked: false }) };
vm.runInContext(section(generate, '    function isCreateAiEnhanceEnabled()', '    // Expose'), context);
assert.equal(context.isCreateAiEnhanceEnabled(), false);
context.sel_pub_div = { querySelector: () => ({ checked: true }) };
assert.equal(context.isCreateAiEnhanceEnabled(), true);
context.sel_pub_div = '';
assert.equal(context.isCreateAiEnhanceEnabled(), false);
context.canCreateDocument = true;
context.genErrNum = 0;
context.sel_pub_folder = '';
context.sel_pub_filename = '';
context.updateErrorMessage = message => { context.message = message; };
context.showDialog = options => { context.dialog = options; };
context.Event = class Event { constructor(type) { this.type = type; } };
context.document.getElementById = () => ({ innerHTML: '' });
vm.runInContext(section(generate, '    async function genDoc(', '    // Generate document'), context);
const selected = {
    checked: false, disabled: false,
    dispatchEvent(event) {
        assert.equal(event.type, 'change');
        context.sel_pub_folder = '/templates/Test/';
        context.sel_pub_filename = 'Universal Guide.md';
        context.sel_pub_div = { classList: { contains: () => false } };
    }
};
const card = { querySelector: () => selected, dataset: { customized: 'true' } };
context.genDoc(card);
assert.equal(selected.checked, true, 'card action selects its own publication before creating');
assert.equal(context.dialog.title, 'NO WARRANTY OF ANY KIND', 'existing agreement flow retained');
context.dialog = null;
selected.disabled = true;
context.genDoc(card);
assert.equal(context.dialog, null, 'incomplete profile cannot start creation');
assert.match(context.message, /complete your association profile/);
assert.ok(publish.includes("if (templateRow.dataset.customized === 'false')"));
assert.ok(publish.includes("if (currentMode === 'author' && customizedPublication)"));
assert.ok(publish.includes("convertFormData.append('publicationEntryFile'"));
assert.ok(publish.includes('markdownFile.split(\'/\').pop()'), 'download name comes from originating publication, not later row selection');
console.log('PASS Customized initialization/toggle, hidden settings, per-card AI, retired global actions, and fixed author publishing route');
