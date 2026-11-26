const assert = require('node:assert/strict');
const { WordToMarkdownConverter } = require('../utilities/word_to_markdown_converter.js');

const converter = new WordToMarkdownConverter('external_name,field_name,type\nCommunity,assn_name,text\n');
const cases = [
    ['{={DATE \\@ "yyyy"} - 2}', '{new Date().getFullYear() - 2}'],
    ['{ = { DATE \\@ \u201cyyyy\u201d } + 1 }', '{new Date().getFullYear() + 1}'],
    ['{ DATE \\@ "yyyy" \\* MERGEFORMAT }', '{new Date().getFullYear()}'],
    ['{={DATE \\@ "yyyy"}-{MERGEFIELD yr_assn}}', '{new Date().getFullYear() - yr_assn}'],
    ['{ = ({DATE \\@ "yyyy"} - 2) * 3 }', '{( new Date().getFullYear() - 2 ) * 3}'],
    ['{ IF {={DATE \\@ "yyyy"} - 2} > 2020 "Recent" "Older" }',
        '{ifThen(new Date().getFullYear() - 2 > 2020, "Recent", "Older")}'],
    ['Year: { IF {MERGEFIELD count} > 0 "{={DATE \\@ "yyyy"} - 2}" "" }',
        'Year: {ifThen(count > 0, (new Date().getFullYear() - 2), "")}'],
    ['{ IF {MERGEFIELD count} > 0 "Year: {={DATE \\@ "yyyy"} - 2}." "" }',
        '{ifThen(count > 0, "Year: " + (new Date().getFullYear() - 2) + ".", "")}'],
    ['{ = { MERGEFIELD count } + 1 }', '{count + 1}'],
    ['{ = 3 + 2 }', '{3 + 2}'],
    ['{ IF { MERGEFIELD Community } = "Redwood" "Yes" "No" }',
        '{ifThen(assn_name == "Redwood", "Yes", "No")}'],
    ['{ IF { MERGEFIELD count } >= 3 "Hello { MERGEFIELD Community }!" "" }',
        '{ifThen(count >= 3, "Hello " + assn_name + "!", "")}'],
    ['{ IF { MERGEFIELD state } <> "CA" "{ IF { MERGEFIELD count } = 1 "One" "Many" }" "California" }',
        '{ifThen(state != "CA", ifThen(count == 1, "One", "Many"), "California")}'],
    ['{ IF { MERGEFIELD Community \\* MERGEFORMAT } = "Redwood" ? "Yes" : "" }',
        '{ifThen(assn_name == "Redwood", "Yes", "")}'],
    ['{ IF { MERGEFIELD Community } = "Redwood" "Yes" "No" \\* MERGEFORMAT }',
        '{ifThen(assn_name == "Redwood", "Yes", "No")}'],
    ['- First\n    - Nested\n\n1. Numbered\n\n{x} and {ifThen(true, "a", "b")}',
        '- First\n    - Nested\n\n1. Numbered\n\n{x} and {ifThen(true, "a", "b")}'],
    ['«Community» and { INCLUDETEXT "shared.md" }', '{assn_name} and {include("shared.md")}'],
    ['{ IF { MERGEFIELD state } = "CA" "Line 1\nLine 2" "A \\"quoted\\" value" }',
        '{ifThen(state == "CA", "Line 1\\nLine 2", "A \\"quoted\\" value")}'],
    ['{IF {MERGEFIELD mg_has}= \u201ctrue\u201d "Administrative insulation\u2014We let our {MERGEFIELD mg_ref} do the dirty work of sending enforcement notices. That is one of the services our {MERGEFIELD mg_reference} provides.\n\n" ""}',
        '{ifThen(mg_has == "true", "Administrative insulation\u2014We let our " + mg_ref + " do the dirty work of sending enforcement notices. That is one of the services our " + mg_reference + " provides.\\n\\n", "")}'],
    ['{ IF { MERGEFIELD state } = \u201cCA\u201d \u201cCalifornia\u201d \u201cOther\u201d }',
        '{ifThen(state == "CA", "California", "Other")}'],
    ['{ IF { MERGEFIELD count } > 0 "Keep the \u201cquoted\u201d prose and owner\u2019s text." }',
        '{ifThen(count > 0, "Keep the \u201cquoted\u201d prose and owner\u2019s text.", "")}'],
];
for (const [source, expected] of cases) {
    assert.equal(converter.convertDocument(source), expected);
    if (source.includes('mg_has')) {
        assert.match(converter.conversionWarnings[0], /profile field type/);
        assert.equal(converter.conversionAdvisories[0].text, expected);
    } else {
        assert.deepEqual(converter.conversionWarnings, []);
    }
}
assert.equal(converter.convertDocument('{ IF { MERGEFIELD flag } = "false" "No" "Yes" }'),
    '{ifThen(flag == "false", "No", "Yes")}');
assert.match(converter.conversionWarnings[0], /profile field type/);
for (const source of [
    '{ IF { MERGEFIELD state } = "CA" "{ DATE }" "No" }',
    '{ MERGEFIELD count \\# "0.00" }',
    '{ = SUM(ABOVE) }',
    '{ = {DATE \\@ "yy"} - 2 }',
    '{ = {DATE \\@ "yyyy"} - }',
    '{ = ({DATE \\@ "yyyy"} - 2 }',
    '{ = {DATE \\@ "yyyy"} - 2 \\# "0.00" }',
    '{ = {DATE \\@ "yyyy"} - 2 garbage }',
    '{ IF { MERGEFIELD state } = "CA" "Yes" ',
    '{IF { MERGEFIELD mg_has }= "true" "Administrative insulation {MERGEFIELD mg_reference 1 provides. "',
    '{ IF { MERGEFIELD state } = \u201cCA" "Mixed quotes must be reviewed" "" }',
]) {
    assert.equal(converter.convertDocument(source), source);
    assert.ok(converter.conversionWarnings.length, source);
}
const prefix = '{ SET bookmark "' + 'x'.repeat(140);
const fieldA = prefix + 'A" }';
const fieldB = prefix + 'B" }';
const source = '{ MERGEFIELD Community }\nFirst ' + fieldA + ' after.\nSecond ' + fieldA + '\nThird ' + fieldB;
const converted = converter.convertDocument(source);
assert.equal(converter.conversionAdvisories.length, 3);
assert.equal(converter.conversionAdvisories[0].field, fieldA);
assert.equal(converter.conversionAdvisories[2].field, fieldB);
for (const issue of converter.conversionAdvisories) {
    assert.equal(converted.slice(issue.start, issue.start + issue.text.length), issue.text, 'Offsets must refer to converted Markdown');
    assert.ok(issue.before.length && issue.before.length <= 80);
    assert.equal(issue.line, converted.slice(0, issue.start).split('\n').length);
}
assert.ok(converter.conversionWarnings[0].endsWith(fieldA), 'Do not truncate the field in diagnostics');
converter.convertDocument('{ IF { MERGEFIELD flag } = "false" "No" "Yes" }');
assert.equal(converter.conversionAdvisories.length, 1);
assert.equal(converter.conversionAdvisories[0].text, '{ifThen(flag == "false", "No", "Yes")}');
converter.convertDocument('{ IF unfinished');
assert.equal(converter.conversionAdvisories[0].field, '{ IF unfinished');
assert.equal(converter.conversionAdvisories[0].start, 0);
console.log('PASS Word field conversion, nested conditionals, Markdown preservation and explicit warnings');
