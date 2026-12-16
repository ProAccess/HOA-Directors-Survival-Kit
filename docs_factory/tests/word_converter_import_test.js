const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const script = fs.readFileSync(path.join(root, 'docs_factory/utilities/word_to_markdown_converter.js'), 'utf8');
const editor = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
const context = vm.createContext({ console: { log() {}, warn() {}, error() {} }, window: {} });
vm.runInContext(script + '\nthis.Converter = WordToMarkdownConverter;', context);
const converter = new context.Converter();
assert.equal(converter.fieldMap.size, 0);
assert.equal(converter.convertDocument('# Committees\n\nOrdinary handbook text.'), '# Committees\n\nOrdinary handbook text.');
assert.equal(converter.convertMergeField('{ MERGEFIELD committee_name }'), '{committee_name}');
const mapped = new context.Converter('external_name,field_name,type\nCommunity,assn_name,text\n');
assert.equal(mapped.convertMergeField('{ MERGEFIELD Community }'), '{assn_name}');

const start = editor.indexOf('        async function loadWordConverter()');
const end = editor.indexOf('        // Word to Markdown converter functions', start);
assert.ok(start >= 0 && end > start);
context.wordConverterClass = null;
context.window.WordToMarkdownConverter = context.Converter;
vm.runInContext(editor.slice(start, end), context);
(async () => {
    const first = await context.loadWordConverter();
    assert.equal(first.converter.fieldMap.size, 0);
    assert.equal((await context.loadWordConverter()).converter, first.converter);
    assert.equal(editor.includes('/templates/dev_Directors_Handbook/field_mapping.csv'), false);
    assert.ok(editor.includes("updateUnifiedProgress(30, 'Extracting Word text and field codes...')"));
    assert.ok(editor.includes('The DOCX archive does not contain word/document.xml.'));
    assert.ok(editor.includes('Loading the DOCX archive reader timed out.'));
    assert.ok(editor.includes('Loading the Word converter timed out.'));
    console.log('PASS ordinary documents, retained Word names, explicit mappings, cached initialization and import diagnostics');
})().catch(error => { console.error(error); process.exitCode = 1; });
