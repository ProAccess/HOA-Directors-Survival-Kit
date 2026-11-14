const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');

const root = path.join(__dirname, '../..');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const result = spawnSync(php, ['-r', `
require 'docs_factory/utilities/publications_manifest.php';
function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
function rejected($callback, $message) {
    try { $callback(); } catch (InvalidArgumentException $e) { return; }
    throw new RuntimeException($message);
}
$dir = sys_get_temp_dir() . '/special-publication-' . bin2hex(random_bytes(8));
mkdir($dir);
$entry = 'Test Cover.md';
$yaml = 'Test_Cover_YAML.yaml';
$originalYaml = 'title: Original';
$newYaml = 'title: New';
$settings = ['enabled' => true, 'label' => 'Binder Art', 'description' => 'Cover and spine inserts.'];
try {
    file_put_contents("$dir/$entry", '');
    file_put_contents("$dir/$yaml", $originalYaml);
    chmod("$dir/$yaml", 0644);
    $saved = savePublicationPropertiesWithSpecial($dir, $entry, $yaml, $newYaml, $settings);
    check($saved['type'] === 'companion', 'Special maps to Companion');
    check($saved['label'] === 'Test Cover', 'Special label does not overwrite publication label');
    check($saved['special_label'] === 'Binder Art', 'Label persists');
    check($saved['special_description'] === $settings['description'], 'Description persists');
    check(file_get_contents("$dir/$yaml") === $newYaml, 'YAML saves with settings');
    check((fileperms("$dir/$yaml") & 0777) === 0644, 'YAML permissions preserved');
    $manifest = requirePackagedPublicationsManifest($dir);
    check($manifest['publications'][0]['special_label'] === 'Binder Art', 'Packaged manifest retains label');
    file_put_contents("$dir/$yaml", 'new YAML');
    rejected(fn() => requirePackagedPublicationsManifest($dir), 'Scalar YAML cannot serve as publication metadata');
    file_put_contents("$dir/$yaml", $newYaml);
    $manifest['publications'][] = [
        'id' => 'guide', 'label' => 'Guide', 'entry_file' => 'Guide.md',
        'yaml_file' => 'Guide_YAML.yaml', 'type' => 'internal', 'custom_field' => 'keep'
    ];
    file_put_contents("$dir/Guide.md", '');
    file_put_contents("$dir/Guide_YAML.yaml", 'title: Internal');
    savePublicationsManifest($dir, $manifest);
    foreach ([
        ['enabled' => 'true', 'label' => 'One', 'description' => 'Description']
    ] as $invalid) {
        rejected(fn() => savePublicationPropertiesWithSpecial($dir, $entry, $yaml, 'title: Bad', $invalid), 'Invalid settings accepted');
        check(file_get_contents("$dir/$yaml") === $newYaml, 'Invalid save leaves YAML intact');
        check(loadPublicationsManifest($dir) === $manifest, 'Invalid save leaves manifest intact');
    }
    foreach ([['', ''], ['Label', ''], ['', 'Description'], ['One two three four five', 'Description']] as [$label, $description]) {
        $saved = savePublicationPropertiesWithSpecial($dir, $entry, $yaml, 'title: Optional',
            ['enabled' => true, 'label' => $label, 'description' => $description]);
        check($saved['type'] === 'companion' && $saved['special_label'] === $label
            && $saved['special_description'] === $description, 'Optional Special text persists without changing classification');
    }
    $off = $settings;
    $off['enabled'] = false;
    $saved = savePublicationPropertiesWithSpecial($dir, $entry, $yaml, 'title: Ordinary', $off);
    check($saved['type'] === 'publication' && $saved['special_label'] === 'Binder Art', 'Unchecking restores Publication and retains text');
    check(loadPublicationsManifest($dir)['publications'][1] === $manifest['publications'][1], 'Other variants preserved');
    rejected(fn() => savePublicationPropertiesWithSpecial($dir, 'Guide.md', 'Guide_YAML.yaml', 'BAD', $settings), 'Internal cannot become Special');
    $saved = savePublicationPropertiesWithSpecial($dir, 'Guide.md', 'Guide_YAML.yaml', 'title: Updated internal', $off);
    check($saved['type'] === 'internal' && $saved['custom_field'] === 'keep', 'Internal stays internal');
    rejected(fn() => savePublicationPropertiesWithSpecial($dir, $entry, 'Wrong_YAML.yaml', 'BAD', $settings), 'YAML mapping must match');
    rejected(fn() => savePublicationPropertiesWithSpecial($dir, '../Test Cover.md', $yaml, 'BAD', $settings), 'Entry path rejected');

    // A YAML commit failure must restore the manifest.
    $before = loadPublicationsManifest($dir);
    unlink("$dir/$yaml");
    mkdir("$dir/$yaml");
    set_error_handler(static fn() => true);
    try {
        savePublicationPropertiesWithSpecial($dir, $entry, $yaml, 'cannot commit', $settings);
        throw new LogicException('Expected YAML commit failure');
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(), 'rolled back'), 'Rollback is reported explicitly');
    } finally { restore_error_handler(); }
    check(loadPublicationsManifest($dir) === $before, 'Failed YAML commit restores original manifest');
    rmdir("$dir/$yaml");
    file_put_contents("$dir/$yaml", 'YAML');
    file_put_contents("$dir/_publications.json", 'invalid');
    try {
        savePublicationPropertiesWithSpecial($dir, $entry, $yaml, 'BAD', $settings);
        throw new LogicException('Malformed manifest accepted');
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(), 'invalid'), 'Malformed manifest rejected');
    }
    check(file_get_contents("$dir/_publications.json") === 'invalid', 'Malformed manifest not overwritten');

    $source = file_get_contents('pages/publications.php');
    $start = strpos($source, 'function renderPublicationEntry(');
    $end = strpos($source, 'mysqli_close($conn);', $start);
    eval(substr($source, $start, $end - $start));
    $entryData = [
        'kind' => 'companion', 'special_label' => '<Binder>', 'special_description' => 'Cover & spine.',
        'pub_id' => 1, 'pub_title' => 'Test', 'pub_subtitle' => 'Original subtitle', 'pub_author' => '',
        'position' => '', 'organization' => '', 'template_folder_url' => '', 'template_dir_name' => '',
        'base_pub_filename' => $entry, 'author_id' => 1, 'generated_doc_folder_base' => '',
        'pin_order' => null, 'link_example_pdf' => '', 'link_example_html' => '', 'pub_description' => ''
    ];
    ob_start(); renderPublicationEntry($entryData, ''); $html = ob_get_clean();
    check(str_contains($html, "<div class='pub-title'>&lt;Binder&gt;</div>")
        && str_contains($html, "<div class='pub-subtitle'>Cover &amp; spine.</div>"), 'Catalog substitutes and escapes Special display text');
    check(str_contains($html, "data-pub-title='Test'") && str_contains($html, "data-pub-subtitle='Original subtitle'"),
        'Special display text does not replace document generation metadata');
    check(!str_contains($html, 'pub-special-heading'), 'Special text is not duplicated above the card');
    check(!str_contains($html, 'Companion items') && !str_contains($html, 'border-bottom'), 'No shared heading or rule');
    foreach (['special_label', 'special_description'] as $field) {
        $empty = $entryData; $empty[$field] = '';
        ob_start(); renderPublicationEntry($empty, ''); $html = ob_get_clean();
        check(str_contains($html, "<div class='pub-title'>" . ($field === 'special_label' ? 'Test' : '&lt;Binder&gt;') . "</div>")
            && str_contains($html, "<div class='pub-subtitle'>" . ($field === 'special_description' ? 'Original subtitle' : 'Cover &amp; spine.') . "</div>"),
            'Each empty Special field independently falls back to publication metadata');
    }
    $empty = $entryData; $empty['special_label'] = ''; $empty['special_description'] = '';
    ob_start(); renderPublicationEntry($empty, ''); $html = ob_get_clean();
    check(str_contains($html, "<div class='pub-title'>Test</div>") && str_contains($html, "<div class='pub-subtitle'>Original subtitle</div>")
        && str_contains($html, "data-pub-kind='companion'"), 'Empty Special text retains original display and classification');
    $entryData['kind'] = 'publication';
    ob_start(); renderPublicationEntry($entryData, ''); $html = ob_get_clean();
    check(str_contains($html, "<div class='pub-title'>Test</div>") && str_contains($html, "<div class='pub-subtitle'>Original subtitle</div>"),
        'Unchecking Special ignores retained Label and Brief description');
    $entryData['kind'] = 'companion';
    $entryData['special_label'] = '   ';
    $entryData['special_description'] = " \\t ";
    ob_start(); renderPublicationEntry($entryData, ''); $html = ob_get_clean();
    check(str_contains($html, "<div class='pub-title'>Test</div>") && str_contains($html, "<div class='pub-subtitle'>Original subtitle</div>"),
        'Whitespace-only Special fields use original display text');
    echo "PASS Special persistence, validation, packaging, variants, rollback, and catalog rendering\\n";
} finally {
    foreach (scandir($dir) as $file) {
        if ($file !== '.' && $file !== '..') {
            $target = "$dir/$file";
            if (is_dir($target)) rmdir($target); else unlink($target);
        }
    }
    rmdir($dir);
}
`], { cwd: root, encoding: 'utf8' });
assert.equal(result.status, 0, result.stderr || result.stdout);
process.stdout.write(result.stdout);

const ids = ['modal_specialTemplate', 'modal_specialPanel', 'modal_specialInternalNotice',
    'modal_specialLabel', 'modal_specialDescription'];
const elements = Object.fromEntries(ids.map(id => [id, {
    checked: false, disabled: false, hidden: true, value: '', setAttribute(key, value) { this[key] = value; }
}]));
const start = publish.indexOf("const specialCheckbox = document.getElementById('modal_specialTemplate');",
    publish.indexOf('function initializePublicationPropertiesForm('));
const end = publish.indexOf('// Populate text input fields', start);
const context = vm.createContext({ authorProperties: true, document: { getElementById: id => elements[id] } });
for (const special of [
    { enabled: false }, { enabled: true, label: 'Binder Art', description: 'Inserts' },
    { enabled: false, internal: true }
]) {
    vm.runInContext(`{ const yamlData = ${JSON.stringify({ specialPublication: special })}; ${publish.slice(start, end)} }`, context);
    assert.equal(elements.modal_specialTemplate.checked, special.enabled);
    assert.equal(elements.modal_specialTemplate.disabled, !!special.internal);
    assert.equal(elements.modal_specialPanel.hidden, !special.enabled);
    assert.equal(elements.modal_specialLabel.value, special.label || '');
    assert.equal(elements.modal_specialDescription.value, special.description || '');
}
const change = publish.match(/onchange="(document\.getElementById\('modal_specialPanel'\)[^"]+)"/)[1];
for (const checked of [true, false]) {
    elements.modal_specialTemplate.checked = checked;
    vm.runInContext(`(function(){${change}}).call(document.getElementById('modal_specialTemplate'))`, context);
    assert.equal(elements.modal_specialPanel.hidden, !checked);
    assert.equal(elements.modal_specialTemplate['aria-expanded'], String(checked));
}
const validationStart = publish.indexOf("const specialCheckbox = document.getElementById('modal_specialTemplate');",
    publish.indexOf('async function savePublicationPropertiesModal('));
const validationEnd = publish.indexOf('const coverEnabled', validationStart);
elements.modal_specialTemplate.checked = true;
context.getElementValue = id => elements[id].value;
elements.modal_specialLabel.value = 'One two three four';
elements.modal_specialDescription.value = 'Description';
assert.doesNotThrow(() => vm.runInContext(`{${publish.slice(validationStart, validationEnd)}}`, context));
assert.ok(publish.includes('>Label (optional)</label>'));
assert.ok(!publish.includes('up to 3 words'));
elements.modal_specialLabel.value = 'Binder Art';
assert.doesNotThrow(() => vm.runInContext(`{${publish.slice(validationStart, validationEnd)}}`, context));
for (const [label, description] of [['', ''], ['Label', ''], ['', 'Description']]) {
    elements.modal_specialLabel.value = label;
    elements.modal_specialDescription.value = description;
    assert.doesNotThrow(() => vm.runInContext(`{${publish.slice(validationStart, validationEnd)}}`, context));
}
console.log('PASS Special controls, initialization, expand/collapse, internal protection, and client validation');
