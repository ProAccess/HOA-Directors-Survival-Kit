const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

let written = '';
let printed = 0;
const page = { document: { open() {}, close() {}, write(html) { written += html; } }, focus() {}, print() { printed++; } };
const window = { open: () => page };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../js/report-print.js'), 'utf8'), { window });
const printer = window.HOAReportPrint;

const html = printer.toHtml([
    '# Report: CC&Rs', '', '- Draft: Guide\\_v2', '  - Related source', '', '**Not legal advice.** Read on.', '',
    '1. **[HIGH] CC&amp;Rs, 7.5**', '   - **The Bylaws say:** “No &lt;pets&gt; \\*ever\\*”', '',
    '- [Cal. Civ. Code § 4715](https://law.test/?a=1&b=2): conflict', '<script>alert(1)</script> [x](javascript:alert)'
].join('\n'));
assert.equal(html, [
    '<h1>Report: CC&amp;Rs</h1>', '<ul>', '<li>Draft: Guide_v2</li>', '<li class="detail">Related source</li>', '</ul>',
    '<p><strong>Not legal advice.</strong> Read on.</p>',
    '<section>', '<p>1. <strong>[HIGH] CC&amp;Rs, 7.5</strong></p>', '<ul>', '<li><strong>The Bylaws say:</strong> “No &lt;pets&gt; *ever*”</li>', '</ul>', '</section>',
    '<ul>', '<li><a href="https://law.test/?a=1&amp;b=2">Cal. Civ. Code § 4715</a>: conflict</li>', '</ul>',
    '<p>&lt;script&gt;alert(1)&lt;/script&gt; [x](javascript:alert)</p>'
].join('\n'));

assert.equal(printer.print(), false, 'nothing is printed before a report is ready');
printer.prepare({ title: 'Report For Attorney - A&B', markdown: '# Ready' });
assert.equal(printer.print(), true);
assert.match(written, /<title>Report For Attorney - A&amp;B<\/title>[\s\S]*<h1>Ready<\/h1>/);
window.open = () => null;
assert.equal(printer.print(), false, 'a blocked window is reported');
assert.equal(printed, 1);
console.log('PASS report printing');
