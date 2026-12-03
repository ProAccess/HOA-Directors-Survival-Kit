const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');
const loadBalancedExpressions = require('./template_balanced_expressions_fixture');
const { spawnSync } = require('node:child_process');
const yaml = require('../../js/js-yaml.min.js');

const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
const fields = { assn_name: { value: 'RedWood Acres' } };
let yamlSource;
let preparedRequest;
let expressionCalls = 0;
let settingsCalls = 0;
let rejectSettings = false;
const context = vm.createContext({
    fields,
    console,
    Logger: { debug() {} },
    jsyaml: yaml,
    FormData,
    getFileDetails: () => ({ dirName: 'Handbook', baseName: 'Customized_Handbook' }),
    getCurrentModeForStorage: () => 'author',
    isPublicationPreparationRebuildRequested: () => false,
    resolveYamlPathForMarkdown: () => 'Handbook/Handbook_YAML.yaml',
    PUBLISH_CONFIG: { temp_suffixes: { generated: '.Rmd' } },
    appendExplicitModeFlags: (form, author) => form.append('isAuthorMode', String(author)),
    HOATemplateSettingsPreview: {
        async resolveRuntime(yamlPath) {
            assert.equal(yamlPath, 'Handbook/Handbook_YAML.yaml');
            settingsCalls++;
            if (rejectSettings) throw new Error('Invalid template settings.');
        },
        clearRuntime() {},
    },
    evaluateExpression: async (expression, data) => {
        expressionCalls++;
        const result = spawnSync(php, ['-r', `
            require 'vendor/autoload.php';
            require 'docs_factory/config.php';
            $input = json_decode(stream_get_contents(STDIN), true);
            echo json_encode((new HOAKit\\TemplateExpressionHandler())->evaluate($input[0], $input[1]));
        `], { cwd: root, input: JSON.stringify([expression, data]), encoding: 'utf8' });
        assert.equal(result.status, 0, result.stderr);
        const evaluated = JSON.parse(result.stdout);
        return { success: evaluated.success, value: evaluated.result, error: evaluated.error };
    },
    hoaFetch: async (url, options) => {
        const form = options.body;
        if (form.get('action') === 'getYamlData') {
            assert.equal(form.get('yamlFileRelativePath'), 'Handbook/Handbook_YAML.yaml');
            return { ok: true, json: async () => ({ success: true, data: yamlSource }) };
        }
        assert.equal(form.get('action'), 'prepareRmdFile');
        preparedRequest = form;
        return { ok: true, json: async () => ({ success: true, rmdPathForConversion: 'Handbook/Customized_Handbook.Rmd' }) };
    },
});
context.window = context;
loadExpressionValues(context);
loadBalancedExpressions(context);

function loadSection(source, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from);
    vm.runInContext(source.slice(from, to), context);
}
loadSection(profiler, 'function findBalancedExpressions(', '// Build fix queue');
loadSection(profiler, 'function expressionFieldValue(', '// Helper function to call Symfony processor');
loadSection(profiler, 'function syncPublicationMetadataFieldsFromYaml(', '// Load publication metadata from YAML');
loadSection(publish, 'async function prepareFileForConversion(', '// Race condition detection');

async function run() {
    const metadata = {
        title: '{assn_name} Directors Handbook',
        subtitle: 'An orientation and guide for operating {assn_name}',
        description: 'Three plus two is {3 + 2}.',
        author: 'A. Author',
        date: 'Revision 2026',
        output: { pdf_document: { template: 'eisvogel.latex' } },
        'header-includes': ['\\usepackage{fontawesome5}'],
        cover: { title: '{assn_name}', template: 'example.svg' },
    };
    yamlSource = '---\r\n' + yaml.dump(metadata).replace(/\n/g, '\r\n') + '\r\n---\r\n';
    const originalSource = yamlSource;
    const prepare = () => context.prepareFileForConversion({ markdownFile: 'Handbook/Customized_Handbook.md' }, null, 'test-association');
    await prepare();
    let generated = yaml.load(preparedRequest.get('runtimeYamlContent').replace(/\n---$/, ''));
    assert.equal(fields.pub_title.value, 'RedWood Acres Directors Handbook');
    assert.equal(fields.pub_subtitle.value, 'An orientation and guide for operating RedWood Acres');
    assert.equal(generated.title, fields.pub_title.value);
    assert.equal(generated.subtitle, fields.pub_subtitle.value);
    assert.equal(generated.description, 'Three plus two is 5.');
    assert.deepEqual(generated.output, metadata.output);
    assert.deepEqual(generated['header-includes'], metadata['header-includes']);
    assert.deepEqual(generated.cover, metadata.cover);
    assert.equal(yamlSource, originalSource, 'author YAML is unchanged');

    fields.assn_name.value = 'Cypress Point Lakes';
    await prepare();
    generated = yaml.load(preparedRequest.get('runtimeYamlContent').replace(/\n---$/, ''));
    assert.equal(generated.title, 'Cypress Point Lakes Directors Handbook');
    assert.equal(generated.subtitle, 'An orientation and guide for operating Cypress Point Lakes');
    assert.equal(fields.pub_title.value, generated.title);
    assert.equal(yamlSource, originalSource);

    const callsBeforeLiteral = expressionCalls;
    yamlSource = yaml.dump({ ...metadata, customize: false });
    const literalPreparation = await prepare();
    generated = yaml.load(preparedRequest.get('runtimeYamlContent').replace(/\n---$/, ''));
    assert.equal(generated.title, metadata.title, 'disabled customization preserves metadata expressions');
    assert.equal(expressionCalls, callsBeforeLiteral, 'disabled customization does not evaluate metadata');
    assert.equal(literalPreparation.allowAiEnhancement, false, 'conversion cannot enable AI without customization');
    await context.syncPublicationMetadataForDelivery({ customize: false, title: '{not_a_real_field}' });
    assert.equal(fields.pub_title.value, '{not_a_real_field}', 'Properties synchronization keeps disabled expressions literal');
    await context.syncPublicationMetadataForDelivery({ customized: false, title: '{not_a_real_field}' });
    assert.equal(fields.pub_title.value, '{not_a_real_field}', 'pre-published metadata is not evaluated');
    assert.equal(expressionCalls, callsBeforeLiteral);

    fields.assn_name.value = 'O\'Brien: "Acres"\nSecond line';
    yamlSource = originalSource;
    await prepare();
    generated = yaml.load(preparedRequest.get('runtimeYamlContent').replace(/\n---$/, ''));
    assert.equal(generated.title, fields.assn_name.value + ' Directors Handbook', 'YAML-sensitive values round-trip');

    const plainCalls = expressionCalls;
    await context.evaluatePublicationMetadataFields({ title: 'Plain title', subtitle: '' });
    assert.equal(fields.pub_title.value, 'Plain title');
    assert.equal(fields.pub_subtitle.value, '');
    assert.equal(expressionCalls, plainCalls, 'literal metadata needs no evaluator calls');

    const functions = await context.evaluatePublicationMetadataFields({
        title: '{upperCase(assn_name)}',
        subtitle: '{assn_name} / {assn_name}',
    });
    assert.equal(functions.title, fields.assn_name.value.toUpperCase());
    assert.equal(functions.subtitle, `${fields.assn_name.value} / ${fields.assn_name.value}`);
    assert.equal(metadata.title, '{assn_name} Directors Handbook', 'evaluation never mutates the input metadata');

    await assert.rejects(context.evaluatePublicationMetadataFields({ title: '{not_a_real_field}' }), /Publication title:/);
    await assert.rejects(context.evaluatePublicationMetadataFields({ title: '{assn_name' }), /incomplete expression/);
    yamlSource = "---\ntitle: '{not_a_real_field}'\n---";
    preparedRequest = null;
    await assert.rejects(prepare(), /Publication title:/);
    assert.equal(preparedRequest, null, 'invalid metadata never reaches Rmd generation');
    assert.ok(settingsCalls >= 4, 'publication preparation resolves the selected settings');
    rejectSettings = true;
    yamlSource = 'title: Valid metadata\n';
    await assert.rejects(prepare(), /Invalid template settings/);
    assert.equal(preparedRequest, null, 'invalid settings never reach Rmd generation');

    let titlePage = false;
    let savedYaml;
    const yamlContext = vm.createContext({
        console, FormData, jsyaml: yaml,
        document: { querySelector: () => ({ querySelector: () => ({ value: 'pdf' }) }) },
        PUBLISH_CONFIG: { supported_formats: { pdf: { format: 'pdf_document' } } },
        getElementValue: (id, fallback = '') => fallback,
        getCheckboxValue: id => id === 'yamlTitlePage' && titlePage,
        savePublicationTocSetting: () => {},
        appendExplicitModeFlags: () => {},
        hoaFetch: async (url, options) => {
            savedYaml = options.body.get('yamlContentString');
            return { json: async () => ({ success: true }) };
        }
    });
    const saveStart = publish.indexOf('    async function saveYamlChanges(');
    const saveEnd = publish.indexOf('    async function ensureYamlExists(', saveStart);
    assert.ok(saveStart >= 0 && saveEnd > saveStart);
    vm.runInContext(publish.slice(saveStart, saveEnd).replace(/<\?php[\s\S]*?\?>/g, ''), yamlContext);
    for (titlePage of [false, true]) {
        const props = {
            dataset: { currentPubName: 'Test', currentYamlFile: 'Test_YAML.yaml',
                originalYamlObject: JSON.stringify({ titlepage: 'no', output: { pdf_document: {} } }) },
            classList: { contains: () => true }
        };
        const result = await yamlContext.saveYamlChanges(props, '1', null);
        assert.equal(result.success, true, result.message);
        assert.equal(yaml.load(savedYaml.replace(/\n---$/, '')).titlepage, titlePage,
            'title-page checkbox saves a YAML boolean');
    }
    console.log('PASS publication fields, profile switching, YAML preservation, math, escaping, and error propagation');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
