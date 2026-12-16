const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const { spawnSync } = require('node:child_process');

const root = path.join(__dirname, '../..');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
const utilities = path.join(root, 'docs_factory/utilities');
const backend = fs.readFileSync(path.join(utilities, 'file_functions.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const edit = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'yaml-initialization-'));
const folder = 'Existing Publication';
const yamlPath = `${folder}/${folder}_YAML.yaml`;
const absoluteYamlPath = path.join(dir, yamlPath);
const stalePath = 'Deleted Publication/Deleted Publication_YAML.yaml';

function section(source, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, `Cannot locate ${start}`);
    return source.slice(from, to);
}

const handler = section(backend, "    } elseif ($action === 'getYamlData'", "    } elseif ($action === 'prepareRmdFile')");
const validator = section(backend, 'function validatePath(', 'function getFileList(');

function request(action, relativePath = yamlPath, extra = {}) {
    const result = spawnSync(php, ['-r', `
        $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        $_POST = $input['post'];
        $_SESSION = ['author_id' => 'test-author'];
        $action = $_POST['action'];
        $assn_ID = 'test-association';
        $area_segment = 'templates/';
        $rel_pages_base_dir = $input['base'] . '/';
        $path_authorfiles = $input['base'] . '/authorfiles';
        $utilitiesDir = $input['utilities'];
        function getPublicationAuthorFallbackFromUserRecord($author) { return $author; }
        eval(str_replace('__DIR__', var_export($utilitiesDir, true), $input['validator']));
        eval('if (false) {' . str_replace('__DIR__', '$utilitiesDir', $input['handler']) . '}');
    `], {
        input: JSON.stringify({
            post: { action, yamlFileRelativePath: relativePath, publicationTitle: 'A Test Title',
                publicationSubtitle: '{assn_name} subtitle', publicationAuthor: 'A. Author', ...extra },
            base: dir, utilities, handler, validator
        }),
        encoding: 'utf8'
    });
    assert.equal(result.status, 0, result.stderr);
    assert.equal(result.stderr, '', 'endpoint should not emit PHP warnings');
    return JSON.parse(result.stdout);
}

async function run() {
    fs.mkdirSync(path.join(dir, folder));
    for (const action of ['getYamlData', 'initializeYamlData']) {
        const missing = request(action, stalePath);
        assert.equal(missing.success, false);
        assert.match(missing.message, /Publication folder not found/);
        assert.ok(!fs.existsSync(path.join(dir, 'Deleted Publication')), 'stale requests never recreate a folder');
    }

    for (let i = 0; i < 3; i++) {
        const defaults = request('getYamlData', `templates/${yamlPath}`);
        assert.equal(defaults.success, true);
        assert.equal(defaults.is_template, true);
        assert.equal(defaults.persisted, false);
        assert.equal(defaults.data, defaults.yaml_content);
        assert.match(defaults.data, /A Test Title/);
        assert.match(defaults.data, /\{assn_name\} subtitle/);
        assert.ok(!fs.existsSync(absoluteYamlPath), 'repeated background reads do not write YAML');
        assert.deepEqual(fs.readdirSync(path.join(dir, folder)), []);
    }

    const initialized = request('initializeYamlData');
    assert.equal(initialized.success, true);
    assert.equal(initialized.persisted, true);
    assert.equal(fs.readFileSync(absoluteYamlPath, 'utf8'), initialized.data);
    const authored = '---\ntitle: "{assn_name} Custom Title"\ncustom_setting: keep\n---\n';
    fs.writeFileSync(absoluteYamlPath, authored);
    const oldTime = new Date('2020-01-01T00:00:00Z');
    fs.utimesSync(absoluteYamlPath, oldTime, oldTime);
    for (const action of ['getYamlData', 'initializeYamlData']) {
        const existing = request(action);
        assert.equal(existing.success, true);
        assert.equal(existing.is_template, false);
        assert.equal(existing.persisted, true);
        assert.equal(existing.data, authored);
        assert.equal(fs.readFileSync(absoluteYamlPath, 'utf8'), authored);
        assert.equal(fs.statSync(absoluteYamlPath).mtimeMs, oldTime.getTime(), 'existing YAML is never rewritten');
    }

    const saved = request('saveYamlData', yamlPath, { yamlPathFile: yamlPath, yamlContent: authored });
    assert.equal(saved.success, true, 'explicit property save remains supported');
    const staleSave = request('saveYamlData', stalePath, { yamlPathFile: stalePath, yamlContent: authored });
    assert.equal(staleSave.success, false);
    assert.match(staleSave.message, /Publication folder not found/);
    assert.ok(!fs.existsSync(path.join(dir, 'Deleted Publication')));

    let response = { success: true };
    const actions = [];
    const context = vm.createContext({
        FormData,
        console: { log() {}, error() {} },
        getCurrentAreaSegment: () => 'templates/',
        resolveYamlPathForMarkdown: () => yamlPath,
        getSelectedYamlPathForTemplate: () => yamlPath,
        document: { querySelector: () => null },
        appendExplicitModeFlags: data => data.append('forceAuthorMode', 'true'),
        hoaFetch: async (_url, { body }) => {
            actions.push(body.get('action'));
            return { ok: true, json: async () => response };
        }
    });
    vm.runInContext(section(publish, 'async function ensureYamlExists(', '// getSelectedPublication()'), context);
    vm.runInContext(section(edit, 'async function createPublicationYamlFile(', 'async function createPublicationMarkdownFile('), context);
    assert.equal(await context.ensureYamlExists('test', folder), true);
    assert.equal((await context.createPublicationYamlFile('test', folder, 'Title', '', '')).success, true);
    assert.deepEqual(actions, ['initializeYamlData', 'initializeYamlData']);
    response = { success: false, message: 'Publication folder not found.' };
    await assert.rejects(context.ensureYamlExists('test', folder), /Publication folder not found/);
    assert.equal((await context.createPublicationYamlFile('test', folder, 'Title', '', '')).success, false);

    const reader = section(publish, 'async function loadYamlPropertiesToForm(', 'async function handleSelectionChangeForYamlForm(');
    assert.ok(reader.includes("append('action', 'getYamlData')"), 'opening properties stays read-only');
    assert.equal((edit.match(/yamlFormData\.append\('action', 'initializeYamlData'\)/g) || []).length, 2,
        'both proof workflows explicitly initialize YAML');
    console.log('YAML initialization tests passed: read-only defaults, stale paths, explicit creation, preservation, saves, and client dispatch');
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
}).finally(() => {
    if (fs.existsSync(absoluteYamlPath)) fs.unlinkSync(absoluteYamlPath);
    fs.rmdirSync(path.join(dir, folder));
    fs.rmdirSync(dir);
});
