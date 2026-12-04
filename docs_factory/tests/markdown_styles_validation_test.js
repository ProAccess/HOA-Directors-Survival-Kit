const assert = require('assert');
const fs = require('fs');
const path = require('path');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('const styleSlice = text.substring(startIndex,');
const end = source.indexOf('let braceCount = 1;', start);
assert(start >= 0 && end > start, 'Cannot locate the production style-marker validator');
const validate = new Function('text', `
    let i = 0, genErrNum = 0;
    const genErrors = {}, expressions = [], debugLog = [];
    while (i < text.length) {
        const startIndex = i;
        ${source.slice(start, end)}
        break;
    }
    return {expressions, debugLog};
`);

for (const input of [
    '{style pstyle=sandwich}',
    '{style pstyle="sandwich" font="Times New Roman" size=12pt}',
    "{style pstyle='sandwich';font='Times New Roman'}",
    '{style pstyle=dropcap2 dropcap.color=accent-dark}',
    '{style pstyle=dropcap3 dropcap.font="Mea Culpa" dropcap.color=#50ee40}',
    '{style size=12pt weight=bold color=#336699}',
    '{style pstyle=dropcap2 dropcap.font=serif dropcap.color=accent-dark}',
    '{style font="Font; Family" docx.lineheight=140%}',
]) {
    const result = validate(input);
    assert.strictEqual(result.expressions.length, 0, input);
    assert.strictEqual(result.debugLog[0].type, 'SKIPPED_STYLE', input);
}
for (const input of [
    '{style pstyle=}',
    '{style pstyle=sandwich unknown=1}',
    '{style pstyle=""}',
    '{style pstyle=dropcap2 dropcap.colour=accent-dark}',
    '{style pstyle=dropcap2 dropcap.font=}',
]) {
    assert.strictEqual(validate(input).expressions[0].errorType, 'style_syntax', input);
}
console.log('PASS style-marker validation accepts named styles and quoted values and rejects invalid settings');
