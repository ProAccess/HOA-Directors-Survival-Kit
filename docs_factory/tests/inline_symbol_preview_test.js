const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { spawnSync } = require('node:child_process');
const preview = require('../../js/inline-symbol-preview.js');

const root = path.join(__dirname, '../..');
const configured = fs.readFileSync(path.join(root, 'docs_factory/gendocs/inline-symbol-default.json'), 'utf8');
const defaultValue = preview.defaultSize(configured);
for (const suffix of ['(1.3)', '(1.3x)', '(s1.3)', '(s1.3x)', '(s1.3em)']) {
    assert.deepEqual(preview.parse('☐' + suffix, defaultValue), [{ symbol: '☐', size: 1.3, relative: true }]);
}
assert.deepEqual(preview.parse('A☐(s1.4x,c#336699,y-2px)B☑(s12pt)☒▢', defaultValue), [
    { text: 'A' }, { symbol: '☐', size: 1.4, relative: true, color: '#336699', offset: -2 },
    { text: 'B' }, { symbol: '☑', size: 12, relative: false },
    { symbol: '☒', size: defaultValue, relative: true }, { symbol: '▢', size: defaultValue, relative: true }
]);
assert.deepEqual(preview.parse('☐(optional, please)', defaultValue), [
    { symbol: '☐', size: defaultValue, relative: true }, { text: '(optional, please)' }
]);
for (const value of ['0', '-1', '101', 'null', '"1.15"', '01.15', '1.', '1.2 trailing', '']) {
    assert.throws(() => preview.defaultSize(value), /configuration/);
}
assert.equal(preview.defaultSize('1.35\n'), 1.35);

const valid = [
    '☐', 'A☑ B☒ ▢', '☐(1.3)', '☐(s12pt)', '☐(s1.4x,c#336699,y-2px)',
    '☐(c#abcdef)', '☐(y+0px)', '☐(optional, please)', '☐(12px)',
    '☐(.5x)', '☐(100x)', '☐(s1638pt)', '☐(y-1000px)'
];
const invalid = [
    '☐(s0)', '☐(s-1)', '☐(c#123)', '☐(y-2em)', '☐(1.2,1.3)',
    '☐(s12pt,c#123456,c#abcdef)', '☐(1.2,)', '☐(1.2', '☐(12pt)',
    '☐(101x)', '☐(y1001px)', '☐(1.2,bogus)'
];
for (const input of [...valid, ...invalid]) {
    const result = spawnSync(process.env.PANDOC_BIN || 'pandoc', [
        '-f', 'markdown', '-t', 'json',
        '--lua-filter=docs_factory/tests/fixtures/inline_symbol_parser_filter.lua'
    ], { cwd: root, input, encoding: 'utf8' });
    if (result.error) throw result.error;
    let parsed;
    let error;
    try { parsed = preview.parse(input, defaultValue); } catch (e) { error = e; }
    assert.equal(!error, result.status === 0, `Lua/JS acceptance differs for ${input}: ${result.stderr}`);
    if (error) continue;
    const ast = JSON.parse(result.stdout);
    const spans = [];
    const walk = value => {
        if (!value || typeof value !== 'object') return;
        if (value.t === 'Span') spans.push(value);
        for (const child of Object.values(value)) walk(child);
    };
    walk(ast);
    const browserSymbols = parsed.filter(p => p.symbol);
    assert.equal(spans.length, browserSymbols.length, input);
    for (let i = 0; i < spans.length; i++) {
        const attrs = Object.fromEntries(spans[i].c[0][2]);
        const part = browserSymbols[i];
        assert.equal(Number(attrs.size), part.size, input);
        assert.equal(attrs.relative, String(part.relative), input);
        assert.equal(attrs.color || undefined, part.color, input);
        assert.equal(attrs.offset === undefined || attrs.offset === '' ? undefined : Number(attrs.offset), part.offset, input);
    }
}
console.log('PASS browser syntax agrees with the canonical Lua parser');
