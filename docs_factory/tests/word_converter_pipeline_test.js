const assert = require('node:assert/strict');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { WordToMarkdownConverter } = require('../utilities/word_to_markdown_converter.js');

const php = process.env.PHP_BIN || 'php';
const fixture = JSON.parse(execFileSync(php, [path.join(__dirname, 'word_converter_cross_paragraph_test.php'), '--json'], { encoding: 'utf8' }));
const converter = new WordToMarkdownConverter();
const output = converter.convertDocument(fixture.content);
const expected = '{ifThen(mg_has == "true", "Administrative insulation\u2014We let our " + mg_ref + " do the dirty work of sending enforcement notices. That is one of the services our " + mg_reference + " provides.\\n\\n", "")}';
assert.ok(output.includes(expected), 'The complete Word paragraph must become a native conditional without rewriting prose.');
const advisory = converter.conversionAdvisories.find(item => item.field === fixture.field);
assert.ok(advisory, 'The legacy text/Boolean comparison must retain its field-type advisory.');
assert.equal(advisory.text, expected);
assert.equal(output.slice(advisory.start, advisory.start + advisory.text.length), expected, 'The advisory must link to the native expression.');

const results = JSON.parse(execFileSync(php, ['-r', `
require $argv[1];
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$results = [];
foreach (['true', 'false'] as $flag) {
    $results[] = (new HOAKit\\TemplateExpressionHandler())->evaluate($input['expression'], [
        'mg_has' => $flag, 'mg_ref' => 'Manager', 'mg_reference' => 'Association Manager'
    ]);
}
echo json_encode($results, JSON_THROW_ON_ERROR);
`, path.join(__dirname, '../../vendor/autoload.php')], {
    encoding: 'utf8', input: JSON.stringify({ expression: expected.slice(1, -1) })
}));
assert.equal(results[0].success, true, results[0].error);
assert.equal(results[0].result, 'Administrative insulation\u2014We let our Manager do the dirty work of sending enforcement notices. That is one of the services our Association Manager provides.\n\n');
assert.equal(results[1].success, true, results[1].error);
assert.equal(results[1].result, '');
console.log('PASS real Committee DOCX extraction -> native IF conversion -> advisory offsets -> Symfony true/false evaluation');
