const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const yaml = require('../../js/js-yaml.min.js');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
let stored;
let format = 'docx';
const context = vm.createContext({
    console: { log() {}, warn() {}, error() {} },
    FormData,
    jsyaml: yaml,
    PUBLISH_CONFIG: { supported_formats: {
        docx: { format: 'word_document' },
        pdf: { format: 'pdf_document' },
        html: { format: 'html_document' },
        latex: { format: 'latex_document' },
    } },
    resolveYamlPathForMarkdown: () => 'Handbook/Handbook_YAML.yaml',
    getSelectedYamlPathForTemplate: () => 'Handbook/Handbook_YAML.yaml',
    document: { querySelector: () => ({
        dataset: {},
        querySelector: () => ({ value: format }),
    }) },
    fetch: async () => ({
        ok: true,
        json: async () => ({ success: true, data: stored }),
    }),
});
function load(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from);
    vm.runInContext(source.slice(from, to), context);
}
load('function getYamlValue(', 'async function loadYamlPropertiesToForm(');
load('async function loadYamlData(', 'async function saveIndividualYamlField(');

async function run() {
    const original = {
        title: 'Handbook',
        toc: true,
        output: {
            word_document: { toc: true, reference_docx: 'reference.dotx' },
            pdf_document: { toc: true },
            html_document: { toc: true },
            latex_document: { toc: true },
        },
    };
    for (const selected of ['docx', 'pdf', 'html', 'latex']) {
        format = selected;
        const data = structuredClone(original);
        for (const enabled of [false, true, false]) {
            context.savePublicationTocSetting(data, enabled, selected);
            stored = yaml.dump(data);
            const restored = await context.loadYamlData('test', 'Handbook', 'Handbook/main.md');
            assert.equal(restored.toc, enabled, `${selected}: save/reopen ${enabled}`);
            const parsed = yaml.load(stored);
            const key = context.PUBLISH_CONFIG.supported_formats[selected].format;
            assert.equal(parsed.output[key].toc, enabled, 'renderer receives the saved setting');
            assert.equal(parsed.output.word_document.reference_docx, 'reference.dotx');
            for (const other of Object.keys(parsed.output).filter(name => name !== key)) {
                assert.equal(parsed.output[other].toc, true, 'other format overrides remain unchanged');
            }
        }
    }
    for (const fixture of [{}, { toc: false }, { toc: true }]) {
        stored = yaml.dump({ title: 'Defaults', ...fixture });
        assert.equal((await context.loadYamlData('test', 'Handbook')).toc, fixture.toc ?? true);
    }
    const inherited = { toc: false, output: { word_document: { reference_docx: 'reference.dotx' } } };
    stored = yaml.dump(inherited);
    format = 'docx';
    assert.equal((await context.loadYamlData('test', 'Handbook')).toc, false);
    stored = yaml.dump({ toc: true, output: { word_document: { toc: false } } });
    assert.equal((await context.loadYamlData('test', 'Handbook')).toc, false, 'explicit format false beats global true');
    const noOutput = {};
    context.savePublicationTocSetting(noOutput, false, 'html');
    assert.equal(noOutput.toc, false);
    assert.equal(noOutput.output, undefined, 'no unnecessary output configuration is created');

    // Both modal save paths must use the same precedence-aware writer.
    assert.match(source, /savePublicationTocSetting\(yamlData, getCheckboxValue\('modal_yamlToc'\), lastSelection\.formatKey\)/);
    assert.match(source, /savePublicationTocSetting\(fullYamlObj, yamlData\.toc \?\? true, getLastPublicationSelection\(\)\?\.formatKey\)/);
    console.log('PASS TOC defaults, true/false save/reopen in all formats, inheritance, and format preservation');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
