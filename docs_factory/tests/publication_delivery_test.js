const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const os = require('node:os');
const { spawnSync } = require('node:child_process');
const root = path.join(__dirname, '../..');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const result = spawnSync(process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php', ['-r', `
require 'docs_factory/utilities/publications_manifest.php';
require 'docs_factory/utilities/publication_catalog.php';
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
    check($settings === ['customized' => false, 'customize' => true, 'available_formats' => ['docx', 'pdf']], 'Read legacy fixed settings without changing their meaning');
    file_put_contents($yaml, "customized: true\\ncustomize: false");
    check(getPublicationDeliverySettings($dir, $entry)['customize'] === false &&
        getPublicationDeliverySettings($dir, $entry)['customized'] === true, 'Conversion without customization is distinct from fixed downloads');
    file_put_contents($yaml, "customized: true\\ncover_enabled: true\\ncover:\\n  output_svg: cover/front.svg\\n");
    check(!isCoverOnlyPublication($dir, $entry), 'Body content is not classified as cover-only');
    check(getPublicationAiEnhancementAllowed($dir, $entry), 'Legacy body documents allow AI enhancement');
    foreach (['', " \\r\\n\\t", "---\\ntitle: Insert\\n---\\n"] as $emptyBody) {
        file_put_contents("$dir/$entry", $emptyBody);
        check(isCoverOnlyPublication($dir, $entry), 'Empty or metadata-only entry with enabled cover is cover-only');
        check(!getPublicationAiEnhancementAllowed($dir, $entry), 'Legacy cover-only documents default AI enhancement off');
    }
    foreach (["customized: false\\ncover_template: front.svg", "cover_enabled: false\\ncover_template: front.svg", "title: No cover"] as $notCoverOnly) {
        file_put_contents($yaml, $notCoverOnly);
        check(!isCoverOnlyPublication($dir, $entry), 'Fixed, disabled, or unconfigured cover is not cover-only');
    }
    file_put_contents("$dir/_publications.json", json_encode(['publications' => [
        ['entry_file' => $entry, 'yaml_file' => 'Explicit_Cover_YAML.yaml']
    ]]));
    file_put_contents("$dir/Explicit_Cover_YAML.yaml", "cover_template: front.svg");
    check(isCoverOnlyPublication($dir, $entry), 'Cover-only classification honors explicit manifest YAML mapping');
    file_put_contents("$dir/Explicit_Cover_YAML.yaml", "cover_template: front.svg\\ncover:\\n  output_svg: ''");
    check(isCoverOnlyPublication($dir, $entry), 'Empty output SVG does not hide a configured cover template');
    foreach ([true, false] as $allowed) {
        file_put_contents("$dir/Explicit_Cover_YAML.yaml", "cover_template: front.svg\\nallow_ai_enhancement: " . ($allowed ? 'true' : 'false'));
        check(getPublicationAiEnhancementAllowed($dir, $entry) === $allowed,
            'AI enhancement setting reloads from explicit manifest YAML');
    }
    file_put_contents("$dir/Explicit_Cover_YAML.yaml", "allow_ai_enhancement: 'yes'");
    try { getPublicationAiEnhancementAllowed($dir, $entry); throw new LogicException('Invalid AI setting accepted'); }
    catch (RuntimeException $e) { check(str_contains($e->getMessage(), 'Allow AI Enhancement'), 'Invalid AI setting reports its field'); }
    unlink("$dir/Explicit_Cover_YAML.yaml");
    unlink("$dir/_publications.json");
    file_put_contents("$dir/$entry", 'Unmodified document');
    file_put_contents($yaml, "customized: false\\navailable_formats: [pdf, docx]");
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
    foreach (["customized: nope", "customize: nope", "customized: false\\navailable_formats: [html]"] as $invalid) {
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
    file_put_contents("$dir/examples/Universal Guide.html", 'Legacy HTML example');
    $data['link_example_html'] = 'Universal Guide.html';
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, 'Download:') && str_contains($html, 'Universal%20Guide.docx') &&
        str_contains($html, 'Universal%20Guide.pdf'), 'Fixed card links to both exact example filenames');
    check(!str_contains($html, 'AI Enhance') && !str_contains($html, 'Create &amp; Edit') &&
        !str_contains($html, 'pub-checkbox'), 'Fixed card skips generation controls and selection');
    check(str_contains($html, "class='pub-examples'") && str_contains($html, "class='pub-examples-label'>EXAMPLE")
        && str_contains($html, 'pdf_icon.svg') && str_contains($html, "target='_blank'"),
        'Fixed card retains left-side PDF example preview alongside downloads');
    check(!str_contains($html, 'www-icon.svg') && !str_contains($html, 'Universal Guide.html'),
        'Existing legacy HTML example is not offered');
    $data['link_example_pdf'] = 'Missing.pdf';
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(!str_contains($html, 'pdf_icon.svg') && !str_contains($html, 'www-icon.svg'),
        'An HTML-only example does not produce a catalog preview link');
    $data['link_example_pdf'] = 'Universal Guide.pdf';
    $data['available_formats'] = ['pdf'];
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, '>Download PDF</a>') && !str_contains($html, 'Download:')
        && !str_contains($html, 'PDF (.pdf)'), 'PDF-only card uses a self-labeled Download PDF button');
    check(str_contains($html, 'download href=') && str_contains($html, 'Universal%20Guide.pdf'),
        'PDF-only button retains its direct download target');
    $data['customized'] = true;
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, 'Create &amp; Edit') && str_contains($html, 'AI Enhance'), 'Customized actions');
    check(!str_contains($html, 'pub-checkbox') && !str_contains($html, 'pub-select'), 'Customized card has no selection checkbox or column');
    check(!str_contains($html, 'Download:'), 'Customized cards do not download samples as final documents');
    $data['cover_only'] = true;
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, "data-cover-only='true'") && str_contains($html, 'Create &amp; Customize</button>')
        && !str_contains($html, 'AI Enhance'), 'Customized cover-only card offers cover editing without AI enhancement');
    $data['cover_only'] = false;
    $data['customize'] = false;
    $data['allow_ai_enhancement'] = true;
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, "data-customize='false'") && str_contains($html, 'Create &amp; Edit') &&
        !str_contains($html, 'ai-enhance-checkbox'), 'Conversion without customization retains creation and cannot enable AI');
    $data['customize'] = true;
    $data['allow_ai_enhancement'] = false;
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(!str_contains($html, 'ai-enhance-checkbox') && str_contains($html, 'Create &amp; Edit'),
        'Author can disable AI for ordinary customized body documents');
    $data['allow_ai_enhancement'] = true;
    ob_start(); renderPublicationEntry($data, ''); $html = ob_get_clean();
    check(str_contains($html, "id='aiEnhanceCreate_1' checked> AI Enhance") &&
        strpos($html, 'ai-enhance-checkbox') < strpos($html, 'publication-create-button'),
        'Allowed AI enhancement is checked by default before Create and Edit');
    file_put_contents("$dir/Imported Guide.PDF", 'Imported PDF');
    file_put_contents("$dir/Imported Guide.DOCX", 'Imported Word');
    file_put_contents("$dir/examples/Universal Guide.html", '<p>Existing instant preview</p>');
    $imported = importPublicationDownloadFiles($dir, $entry, "$dir/Imported Guide.PDF");
    check($imported === ['base_name' => 'Universal Guide', 'available_formats' => ['docx', 'pdf']], 'Canonical name and actual formats');
    check(file_get_contents("$dir/examples/Universal Guide.pdf") === 'Imported PDF' &&
        file_get_contents("$dir/examples/Universal Guide.docx") === 'Imported Word', 'Both imported copies renamed to entry stem');
    check(file_get_contents("$dir/Imported Guide.PDF") === 'Imported PDF' &&
        file_get_contents("$dir/Imported Guide.DOCX") === 'Imported Word', 'Originals unchanged');
    check(file_get_contents("$dir/examples/Universal Guide.html") === '<p>Existing instant preview</p>', 'HTML preview untouched');
    check(!file_exists("$dir/examples/Imported Guide.pdf"), 'No alternative download filename metadata');
    file_put_contents("$dir/Only Word.docx", 'Only Word');
    importPublicationDownloadFiles($dir, $entry, "$dir/Only Word.docx");
    check(file_get_contents("$dir/examples/Universal Guide.pdf") === 'Imported PDF', 'Word-only replacement retains existing PDF');
    file_put_contents("$dir/Empty.pdf", '');
    file_put_contents("$dir/Not allowed.html", '<p>HTML</p>');
    foreach (['Empty.pdf', 'Not allowed.html'] as $invalid) {
        try { importPublicationDownloadFiles($dir, $entry, "$dir/$invalid"); throw new LogicException('Invalid import accepted'); }
        catch (RuntimeException $e) {}
    }
    file_put_contents("$dir/Bad Pair.pdf", 'PDF');
    file_put_contents("$dir/Bad Pair.docx", '');
    try { importPublicationDownloadFiles($dir, $entry, "$dir/Bad Pair.pdf"); throw new LogicException('Empty companion accepted'); }
    catch (RuntimeException $e) {}
    check(file_get_contents("$dir/examples/Universal Guide.pdf") === 'Imported PDF', 'Invalid pair rejected before replacing either file');
    symlink("$dir/Imported Guide.PDF", "$dir/Linked.pdf");
    try { importPublicationDownloadFiles($dir, $entry, "$dir/Linked.pdf"); throw new LogicException('Symlink accepted'); }
    catch (RuntimeException $e) {}
    unlink("$dir/examples/Universal Guide.pdf");
    check(getPublicationDownloadFiles($dir, $entry)['available_formats'] === ['docx'], 'Missing PDF clears its checkbox on reload');
    file_put_contents("$dir/_publications.json", json_encode([
        'template_id' => 'test', 'primary_publication' => 'guide',
        'publications' => [['id' => 'guide', 'label' => 'Guide', 'entry_file' => $entry,
            'yaml_file' => 'Universal-Guide_YAML.yaml', 'type' => 'publication']]
    ]));
    file_put_contents("$dir/Universal-Guide_YAML.yaml", "customized: false\\navailable_formats: [docx]");
    check(getPublicationDeliverySettings($dir, $entry) === ['customized' => false, 'customize' => true, 'available_formats' => ['docx']],
        'Delivery uses explicit manifest YAML filename, not a guessed underscore filename');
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

const endpointSource = fs.readFileSync(path.join(root, 'docs_factory/utilities/file_functions.php'), 'utf8');
const endpointStart = endpointSource.indexOf("    } elseif ($action === 'publicationDownloadFiles') {");
const endpointEnd = endpointSource.indexOf("    } elseif ($action === 'publicationPreparationCache') {", endpointStart);
assert.ok(endpointStart >= 0 && endpointEnd > endpointStart);
const endpoint = endpointSource.slice(endpointSource.indexOf("        header('Content-Type: application/json');", endpointStart), endpointEnd);
const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'publication-download-endpoint-'));
const base = path.join(fixture, 'templates');
fs.mkdirSync(path.join(base, 'Guide'), { recursive: true });
fs.mkdirSync(path.join(fixture, 'templates-other'));
fs.writeFileSync(path.join(base, 'Guide', 'Entry.md'), 'Entry');
fs.writeFileSync(path.join(base, 'Source.pdf'), 'PDF source');
fs.writeFileSync(path.join(base, 'Source.docx'), 'Word source');
fs.writeFileSync(path.join(fixture, 'templates-other', 'Other.pdf'), 'Outside');
fs.symlinkSync(path.join(fixture, 'templates-other'), path.join(base, 'Linked'));
function requestDownload(overrides = {}, session = { login: true, is_author_mode: true, author_id: 1 }, retired = false) {
    const setup = `
require 'docs_factory/utilities/publications_manifest.php';
require 'docs_factory/utilities/request_context.php';
$input = json_decode($argv[1], true, 512, JSON_THROW_ON_ERROR);
$_POST = $input['post'];
$_SESSION = $input['session'];
$GLOBALS['hoa_request_context'] = ['mode' => !empty($_SESSION['is_author_mode']) ? 'author' : 'normal', 'explicit' => true];
$rel_pages_base_dir = $input['base'] . '/';
$path_authorfiles = $input['base'];
$GLOBALS['retired'] = $input['retired'];
function validatePath($path) { return $path; }
function guardCatalogWritePaths($paths, $root) {
    if ($GLOBALS['retired']) throw new RuntimeException('Template is frozen for retirement.');
}
`;
    const result = spawnSync(process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php',
        ['-r', setup + endpoint, JSON.stringify({
            post: { publicationEntryPath: 'Guide/Entry.md', operation: 'status', ...overrides },
            session, base, retired
        })], { cwd: root, encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr || result.stdout);
    return JSON.parse(result.stdout);
}
try {
    assert.deepEqual(requestDownload(), { success: true, base_name: 'Entry', available_formats: [] });
    assert.deepEqual(requestDownload({ operation: 'import', sourceFilePath: 'Source.pdf' }),
        { success: true, base_name: 'Entry', available_formats: ['docx', 'pdf'] });
    assert.equal(fs.readFileSync(path.join(base, 'Guide/examples/Entry.pdf'), 'utf8'), 'PDF source');
    assert.equal(fs.readFileSync(path.join(base, 'Guide/examples/Entry.docx'), 'utf8'), 'Word source');
    assert.equal(fs.readFileSync(path.join(base, 'Source.pdf'), 'utf8'), 'PDF source');
    for (const session of [{}, { login: true }, { login: true, is_author_mode: true }]) {
        assert.equal(requestDownload({}, session).success, false, 'author identity and login required');
    }
    for (const sourceFilePath of ['../templates-other/Other.pdf', '/etc/passwd', 'Linked/Other.pdf', 'missing.pdf']) {
        assert.equal(requestDownload({ operation: 'import', sourceFilePath }).success, false, sourceFilePath);
    }
    assert.equal(requestDownload({ publicationEntryPath: '../templates-other/Entry.md' }).success, false);
    assert.equal(requestDownload({ operation: 'bad' }).success, false);
    assert.equal(requestDownload({}, { login: true, is_author_mode: true, author_id: 1 }, true).success, false,
        'retirement freeze still blocks import route');
    console.log('PASS actual download endpoint copies, authentication, confinement, symlinks, and retirement guard');
} finally {
    fs.rmSync(fixture, { recursive: true, force: true });
}

function section(source, start, end, from = 0) {
    const first = source.indexOf(start, from);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first, start);
    return source.slice(first, last);
}
const prePublished = { checked: false };
const customize = { checked: true };
const allowAi = { checked: true };
const panel = { hidden: false };
const downloads = { hidden: true };
const context = vm.createContext({
    getCurrentModeForStorage: () => 'author',
    document: { getElementById: id => id === 'modal_prePublished' ? prePublished :
        id === 'modal_customize' ? customize : id === 'modal_availableDownloads' ? downloads : panel }
});
const initialization = section(publish, "        const prePublished = document.getElementById('modal_prePublished');",
    '        const availableFormats =', publish.indexOf('function initializePublicationPropertiesForm('));
for (const value of [undefined, true, false]) {
    context.yamlData = { customized: value };
    vm.runInContext(`{ ${initialization} }`, context);
    assert.equal(prePublished.checked, value === false);
    assert.equal(customize.checked, true);
}
context.yamlData = { customized: true, customize: false };
vm.runInContext(`{ ${initialization} }`, context);
assert.equal(customize.checked, false);
context.panel = downloads;
context.prePublished = prePublished;
context.customize = customize;
context.allowAi = allowAi;
const toggle = section(publish, '        panel.onDeliveryChanged = () => {', '        panel.onDeliveryChanged();');
vm.runInContext(toggle, context);
for (const fixed of [true, false]) {
    for (const customization of [true, false]) {
        prePublished.checked = fixed;
        customize.checked = customization;
        downloads.onDeliveryChanged();
        assert.equal(customize.disabled, fixed);
        assert.equal(allowAi.disabled, fixed || !customization);
        assert.equal(panel.hidden, fixed);
        assert.equal(downloads.hidden, !fixed);
        assert.equal(allowAi.checked, true, 'disabled AI preference is retained');
    }
}
assert.ok(publish.indexOf('id="modal_prePublished"') < publish.indexOf('id="modal_customize"'));
assert.ok(!generate.includes('aiEnhanceCreateTop') && !generate.includes('aiEnhanceCreateBottom'));
context.sel_pub_div = { querySelector: () => ({ checked: false }) };
vm.runInContext(section(generate, '    function isCreateAiEnhanceEnabled()', '    // Expose'), context);
assert.equal(context.isCreateAiEnhanceEnabled(), false);
context.sel_pub_div = { querySelector: () => ({ checked: true }) };
assert.equal(context.isCreateAiEnhanceEnabled(), true);
context.sel_pub_div = { dataset: { coverOnly: 'true' }, querySelector: () => ({ checked: true }) };
assert.equal(context.isCreateAiEnhanceEnabled(), false, 'cover-only creation cannot enable AI from a stale checkbox');
context.sel_pub_div = { dataset: { allowAiEnhancement: 'false' }, querySelector: () => ({ checked: true }) };
assert.equal(context.isCreateAiEnhanceEnabled(), false, 'author-disabled AI cannot be enabled by a stale checkbox');
context.sel_pub_div = { dataset: { customize: 'false' }, querySelector: () => ({ checked: true }) };
assert.equal(context.isCreateAiEnhanceEnabled(), false, 'AI cannot run without customization');
context.sel_pub_div = '';
assert.equal(context.isCreateAiEnhanceEnabled(), false);
context.canCreateDocument = true;
context.isProfileComplete = true;
let profileRecheck = () => {};
context.checkSectionsVerified = () => profileRecheck();
context.profileValidationIsCurrent = () => context.isProfileComplete && profileRecheck() !== false;
context.disableGenDocsButton = () => { context.isProfileComplete = false; };
context.genErrNum = 0;
context.sel_pub_folder = '';
context.sel_pub_filename = '';
context.updateErrorMessage = message => { context.message = message; };
context.showDialog = options => { context.dialog = options; };
context.Event = class Event { constructor(type) { this.type = type; } };
context.document.getElementById = () => ({ innerHTML: '' });
vm.runInContext(section(generate, '    async function genDoc(', '    // Generate document'), context);
const card = {
    classList: { contains: () => false },
    dataset: {
        customized: 'true', pubId: '12', pubTitle: 'Universal Guide',
        templateFolderPath: '/templates/Test/', templateFilename: 'Universal Guide.md',
        generatedDocFolderBase: 'Universal_Guide', authorId: '7', templateFolderName: 'Test'
    }
};
context.genDoc(card);
assert.equal(context.sel_pub_div, card, 'card action selects its own publication without a checkbox');
assert.equal(context.sel_pub_ID, '12');
assert.equal(context.sel_pub_folder, '/templates/Test/');
assert.equal(context.sel_pub_filename, 'Universal Guide.md');
assert.equal(context.sel_pub_generated_folder, 'Universal_Guide');
assert.equal(context.dialog.title, 'NO WARRANTY OF ANY KIND', 'existing agreement flow retained');
context.dialog = null;
profileRecheck = () => false;
context.genDoc(card);
assert.equal(context.dialog, null, 'a stale completed profile cannot start creation');
assert.match(context.message, /complete your association profile/);
profileRecheck = () => {};
context.isProfileComplete = false;
context.genDoc(card);
assert.equal(context.dialog, null, 'incomplete profile cannot start creation');
assert.match(context.message, /complete your association profile/);
context.isProfileComplete = true;
context.genDoc({ ...card, dataset: { ...card.dataset, customized: 'false' } });
assert.equal(context.dialog, null, 'fixed-download cards cannot start customized generation');
let warning = '';
context.window = { confirm: message => { warning = message; return false; } };
const literalCard = { ...card, dataset: { ...card.dataset, customize: 'false' } };
context.genDoc(literalCard);
assert.match(warning, /Customize is unchecked.*not be suitable for normal use/);
assert.equal(context.dialog, null, 'canceling the warning stops document creation');
context.window.confirm = () => true;
context.genDoc(literalCard);
assert.equal(context.dialog.title, 'NO WARRANTY OF ANY KIND', 'continuing proceeds through the normal agreement');
context.dialog = null;
context.canCreateDocument = false;
context.genDoc(card);
assert.equal(context.dialog, null, 'signed-out users cannot start generation');
assert.ok(!generate.includes('.pub-checkbox'), 'generation no longer depends on removed checkboxes');
assert.ok(generate.includes('const pubContainer = sel_pub_div;'), 'template copy uses the item selected by its Create & Edit action');
assert.ok(publish.includes("if (templateRow.dataset.customized === 'false')"));
assert.ok(publish.includes("if (currentMode === 'author' && customizedPublication)"));
assert.ok(publish.includes("formData.append('publicationEntryFile', publicationEntryFile)"));
assert.ok(publish.includes('sourceMarkdownFile.split(\'/\').pop()'), 'download name comes from originating publication, not later row selection');
console.log('PASS Customized initialization/toggle, hidden settings, per-card AI, retired global actions, and fixed author publishing route');
