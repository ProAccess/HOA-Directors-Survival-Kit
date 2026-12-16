const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');
const root = path.join(__dirname, '../..');
const context = vm.createContext({ setTimeout, clearTimeout });
for (const file of ['cover-editor.js', 'cover-pages.js']) {
    vm.runInContext(fs.readFileSync(path.join(root, 'js', file), 'utf8'), context);
}
const Pages = context.HOACoverPages;
const Editor = context.HOACoverEditor;
const copy = value => JSON.parse(JSON.stringify(value));
const yaml = {
    title: '{assn_name} Handbook',
    subtitle: '{state}',
    cover_enabled: true,
    cover_template: 'front.svg',
    cover: { output_svg: 'front.svg', output_pdf: 'front.pdf', photo_path: 'front-photo.jpg' }
};
const baseline = copy(yaml);
const editor = new Editor();
assert.equal(Pages.readBack(yaml), null);
Pages.saveBack(yaml, editor, false);
assert.deepEqual(yaml, baseline, 'old publications gain no metadata until a back design is used');
assert.throws(() => Pages.saveBack(yaml, editor, true), /Select a cover-back/);
editor.currentTemplate = 'back.svg';
assert.throws(() => Pages.saveBack(yaml, editor, true), /not loaded/);
editor.state.background = { dataUrl: 'preview' };
editor.state.elements = [{ id: 'guide', type: 'shape', shape: 'line', x: 25, y: 30, width: 100 }];
editor.state.elements[0].tintedImagePath = 'blob:temporary-preview';
editor.state.photoLocalPath = 'back-photo.jpg';
Pages.saveBack(yaml, editor, true);
assert.equal(yaml.cover_back_enabled, true);
assert.equal(yaml.cover_pages.length, 1);
assert.equal(yaml.cover_pages[0].id, 'back');
assert.equal(yaml.cover_pages[0].template, 'back.svg');
assert.equal(yaml.cover_pages[0].elements[0].tintedImagePath, undefined, 'runtime-only blob previews are not saved');
assert.deepEqual(yaml.cover, baseline.cover);
assert.equal(yaml.cover_template, baseline.cover_template);
assert.equal(yaml.title, baseline.title, 'author expressions remain unchanged');
assert.equal(yaml.subtitle, baseline.subtitle);
editor.state.elements[0].x = 40;
assert.equal(yaml.cover_pages[0].elements[0].x, 25, 'saved snapshots do not alias live state');
const restored = Pages.readBack(yaml);
restored.elements[0].x = 90;
assert.equal(yaml.cover_pages[0].elements[0].x, 25, 'read snapshots are independent');
yaml.cover_pages.push({ id: 'map-page', template: 'map.svg', future_setting: 42 });
yaml.cover_pages[0].future_back_setting = 'keep';
yaml.cover_pages[0].output_svg = 'old-back.svg';
yaml.cover_pages[0].output_digest = 'old-digest';
Pages.saveBack(yaml, editor, false);
assert.equal(yaml.cover_back_enabled, false);
assert.equal(yaml.cover_pages[0].elements[0].x, 40, 'unchecked retains latest edited design');
assert.equal(yaml.cover_pages[0].future_back_setting, 'keep');
assert.equal(yaml.cover_pages[1].future_setting, 42, 'future pages are preserved in order');
assert.equal(yaml.cover_pages[0].output_svg, undefined, 'editing a disabled design invalidates stale export references');
assert.equal(yaml.cover_pages[0].output_digest, undefined);
yaml.cover_pages[0].output_svg = 'current-back.svg';
Pages.saveBack(yaml, editor, true);
assert.equal(yaml.cover_back_enabled, true);
assert.equal(yaml.cover_pages.length, 2, 'rechecking does not duplicate back');
assert.equal(yaml.cover_pages[0].output_svg, 'current-back.svg', 'unchanged design retains its export references');
editor.state.loadError = true;
assert.throws(() => Pages.saveBack(yaml, editor, true), /not loaded/);
Pages.saveBack(yaml, editor, false);
assert.equal(yaml.cover_pages[0].elements[0].x, 40, 'disabled broken template retains saved design');
assert.throws(() => Pages.readBack({ cover_pages: {} }), /ordered list/);
assert.throws(() => Pages.readBack({ cover_back_enabled: 'true' }), /true or false/);
assert.throws(() => Pages.readBack({ cover_back_enabled: true }), /missing/);
assert.throws(() => Pages.readBack({ cover_pages: [{ id: 'back' }] }), /template and an element list/);
assert.throws(() => Pages.readBack({ cover_pages: [{ id: 'x' }, { id: 'x' }] }), /unique ID/);
console.log('PASS backward compatibility, independent back snapshots, enable/disable retention, future pages, and invalid metadata');

const convert = fs.readFileSync(path.join(root, 'docs_factory/utilities/convert_md.php'), 'utf8');
const guardStart = convert.indexOf('    $coverBack = null;');
const guardEnd = convert.indexOf('    // Helper: resolve cover path', guardStart);
assert.ok(guardStart > 0 && guardEnd > guardStart);
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
function dispatch(sections, enabled, format = 'pdf') {
    const setup = `require 'vendor/autoload.php'; use HOAKit\\CoverPages; function cover_log($message) {} $response = ['success'=>false]; $outputFileExtension = '${format}'; $paletteSections = json_decode(base64_decode('${Buffer.from(JSON.stringify([`cover_enabled: ${enabled === false ? 'false' : 'true'}\n` + (sections[0] || ''), ...sections.slice(1)])).toString('base64')}'),true);`;
    const result = spawnSync(php, ['-r', setup + convert.slice(guardStart, guardEnd) + 'echo "CONTINUE";'], { encoding: 'utf8' });
    assert.equal(result.status, 0, result.stderr);
    return result.stdout;
}
assert.equal(dispatch(['cover_enabled: true'], true), 'CONTINUE');
assert.equal(dispatch(['cover_back_enabled: false'], true), 'CONTINUE');
assert.equal(dispatch(['cover_back_enabled: true'], false), 'CONTINUE', 'disabling covers retains old publishing behavior');
const savedBackSection = 'cover_back_enabled: true\ncover_pages:\n  - id: back\n    output_svg: cover/back.svg\n';
assert.equal(dispatch([savedBackSection], true), 'CONTINUE', 'saved back can reach PDF conversion');
assert.equal(dispatch([savedBackSection], true, 'html'), 'CONTINUE', 'saved back can reach HTML conversion');
assert.match(JSON.parse(dispatch([savedBackSection], true, 'docx')).message, /PDF and HTML publishing only/);
assert.match(JSON.parse(dispatch(['cover_back_enabled: true'], true)).message, /no saved artwork/);
assert.equal(dispatch(['cover_back_enabled: false', 'cover_back_enabled: true'], true), 'CONTINUE',
    'front matter retains precedence over a stale companion value');
assert.equal(JSON.parse(dispatch(['title: Book', 'cover_back_enabled: true'], true)).success, false);
console.log('PASS PDF back dispatch, unsupported-format guard, missing-artwork errors, and metadata-source precedence');

const yamlContent = '---\n' + JSON.stringify(yaml, null, 2) + '\n---\n';
const persistence = spawnSync(php, ['-r', `
require 'docs_factory/utilities/publications_manifest.php';
$content = base64_decode('${Buffer.from(yamlContent).toString('base64')}');
$dir = sys_get_temp_dir() . '/cover-back-' . bin2hex(random_bytes(8));
mkdir($dir);
try {
    file_put_contents("$dir/Fixture.md", '');
    file_put_contents("$dir/Fixture_YAML.yaml", "old YAML");
    savePublicationPropertiesWithSpecial($dir, 'Fixture.md', 'Fixture_YAML.yaml', $content,
        ['enabled'=>false, 'label'=>'', 'description'=>'']);
    $read = file_get_contents("$dir/Fixture_YAML.yaml");
    if ($read !== $content) throw new RuntimeException('Draft YAML did not persist intact');
    $manifest = loadPublicationsManifest($dir);
    if ($manifest['publications'][0]['yaml_file'] !== 'Fixture_YAML.yaml') throw new RuntimeException('Incorrect YAML entry');
    echo $read;
} finally {
    foreach (['Fixture.md', 'Fixture_YAML.yaml', '_publications.json'] as $name) {
        if (is_file("$dir/$name")) unlink("$dir/$name");
    }
    rmdir($dir);
}
`], { encoding: 'utf8' });
assert.equal(persistence.status, 0, persistence.stderr);
assert.equal(persistence.stdout, yamlContent, 'real property-save helper preserves all back metadata on disk');
console.log('PASS real property-save persistence and readback using an isolated temporary publication');

const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const markupStart = publish.indexOf('function createPublicationPropertiesModalContent(');
const markupEnd = publish.indexOf('\n    }', markupStart);
const markupContext = vm.createContext({
    getCatalogMetadataForSelection: () => ({}),
    computeCatalogSyncStatus: () => ({ inSync: true, mismatches: [] })
});
vm.runInContext(publish.slice(markupStart, markupEnd + 6), markupContext);
for (const mode of ['author', 'normal']) {
    markupContext.getCurrentModeForStorage = () => mode;
    const markup = markupContext.createPublicationPropertiesModalContent('Fixture', 'pdf', {});
    assert.match(markup, /id="modal_coverBackEnabled"/, `${mode} mode includes the back checkbox`);
    assert.match(markup, /id="publicationCoverBackPanel" hidden/, `${mode} mode starts with the back panel hidden`);
    assert.match(markup, /PDF and HTML publishing include Front, Back, then document content/);
    assert.match(markup, /Other publication formats and duplex alignment controls do not yet support the back/);
}
console.log('PASS shared normal/author back controls, collapsed defaults, and PDF-output notice');
