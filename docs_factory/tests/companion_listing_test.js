const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const catalog = fs.readFileSync(path.join(root, 'pages/publications.php'), 'utf8');

assert.ok(catalog.includes("data-pub-kind='"), 'catalog cards expose publication type');
assert.ok(publish.includes("kind: container.dataset.pubKind || 'publication'"),
    'legacy templates can use catalog type');
assert.ok(publish.includes("publicationKind = selectedPub.type || 'publication'"),
    'local manifest selection takes precedence over catalog type');
assert.ok(publish.includes('data-pub-kind="${publicationKind === \'companion\' ? \'companion\' : \'publication\'}"'));
for (const mode of ['normal', 'author']) {
    const palette = mode === 'normal' ? 'norm' : 'dev';
    const selector = `.${mode}-mode .pub-container[data-pub-kind="companion"] .pub-header`;
    const start = profiler.indexOf(selector);
    assert.ok(start >= 0);
    const block = profiler.slice(start, profiler.indexOf('}', start));
    assert.equal(block.includes(`.${mode}-mode tr[data-pub-kind="companion"] .template-list-title`), mode === 'normal');
    assert.ok(block.includes(`$color_medium_${palette}`), 'both listings use the next lighter palette shade');
}
assert.ok(!profiler.includes('.author-mode tr[data-pub-kind="companion"] .template-list-title'),
    'author-mode Test Publish titles have no companion banner styling');

let handler;
const attributes = {};
const row = {
    setAttribute: (key, value) => { attributes[key] = value; },
    querySelector: () => ({ value: 'pdf' })
};
let kind = 'companion';
const radio = {
    dataset: { get pubKind() { return kind; } },
    value: 'variant',
    getAttribute: name => ({
        'data-template-name': 'Example',
        'data-entry-file': 'Example.md',
        'data-full-entry-path': 'Example/Example.md',
        'data-yaml-file': 'Example_YAML.yaml'
    })[name],
    closest: () => row
};
const table = { dataset: {}, addEventListener: (_event, callback) => { handler = callback; } };
const context = vm.createContext({
    document: { getElementById: id => id === 'publish_publications_table' ? table : null },
    savePublicationSelection() {}
});
const start = publish.indexOf('function bindPublicationVariantSelectionHandlers(');
const end = publish.indexOf("table.dataset.variantHandlersBound = '1';", start);
assert.ok(start > 0 && end > start);
vm.runInContext(publish.slice(start, end) + "table.dataset.variantHandlersBound = '1';\n}", context);
context.bindPublicationVariantSelectionHandlers();

async function run() {
    for (kind of ['companion', 'publication', '']) {
        await handler({ target: { closest: () => radio } });
        assert.equal(attributes['data-pub-kind'], kind || 'publication',
            'switching variants updates or removes companion banner styling');
    }
    console.log('PASS companion palette selectors, catalog/manifest type wiring, and variant switching');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
