const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const editor = fs.readFileSync(path.join(__dirname, '../../pages/edit.php'), 'utf8');
const start = editor.indexOf('        const wordConversionWarnings = {');
const end = editor.indexOf('        // Open Word to Markdown Converter in a dialog', start);
assert.ok(start >= 0 && end > start);
const script = editor.slice(start, end).replace("<?php echo $dlg_width_normal; ?>", '560');
const element = tag => ({
    tag, children: [], scrollTop: 0,
    append(...children) { this.children.push(...children); },
    replaceChildren(...children) { this.children = children; },
    setAttribute(name, value) { this[name] = value; },
    addEventListener(event, callback) { this[event] = callback; }
});
const main = element('main');
let navigationNotice;
const document = {
    documentElement: {}, head: element('head'), body: element('body'),
    createElement: element,
    querySelector: selector => { assert.equal(selector, 'main'); return main; },
    getElementById: () => navigationNotice
};
let opens = 0;
let focused = 0;
let features;
const popup = { document, closed: false, focus() { focused++; }, close() { this.closed = true; } };
const alerts = [];
const window = {
    screen: { availLeft: 100, availTop: 25, availWidth: 1920, availHeight: 1000 },
    open(url, target, options) {
        opens++;
        features = options;
        popup.closed = false;
        return popup;
    }
};
const context = vm.createContext({ window, console, Set,
    theEditor: {},
    escapeHtml: text => text.replace(/</g, '&lt;'),
    showAlert: (...args) => alerts.push(args)
});
vm.runInContext(script + '\nthis.report = wordConversionWarnings;', context);
const report = context.report;
report.start();
assert.equal(opens, 1);
assert.match(features, /width=560,height=800,left=1460,top=25/);
assert.equal(document.title, 'Word conversion warnings');
assert.equal(document.body.children[2].children[0].textContent, 'Close');
report.add(['Stage one', '<img src=x onerror=alert(1)>']);
main.scrollTop = 90;
report.add(['Stage one', 'Stage two']);
report.finish();
assert.equal(main.children[1].children.length, 3, 'Both stages survive and duplicates are removed');
assert.equal(main.children[1].children[1].textContent, '<img src=x onerror=alert(1)>', 'Warnings must be plain text');
assert.equal(main.scrollTop, 90);
assert.equal(focused, 1, 'Async updates must not steal focus while editing');
assert.equal(alerts.length, 0, 'Working popups must not block editing with alerts');
document.body.children[2].children[0].click();
assert.equal(popup.closed, true);
report.open();
assert.equal(opens, 2);
assert.equal(main.children[1].children.length, 3, 'Reopening retains the report');
report.start();
assert.equal(opens, 2, 'Subsequent conversions reuse the live window');
assert.equal(report.messages.length, 0, 'New conversions clear stale warnings');
report.finish();
assert.match(main.children[0].textContent, /No conversion warnings/);
const fullField = '{ IF ' + 'x'.repeat(120) + ' A }';
report.setAdvisories([
    { field: fullField, message: 'A Word field could not be converted', start: 5, text: fullField, before: 'First', after: 'After', line: 2 },
    { field: fullField, message: 'A Word field could not be converted', start: 200, text: fullField, before: 'Second', after: 'End', line: 9 },
    { field: fullField.replace(' A }', ' B }'), message: 'A Word field could not be converted', start: 400, text: 'other', before: 'Third', after: '', line: 14 }
], 'converted template');
assert.equal(report.groups.length, 2, 'Long fields sharing the first 100 characters must remain distinct');
assert.equal(report.groups[0].occurrences.length, 2);
assert.match(main.children[1].children[0].children[0].textContent, /2 occurrence/);
assert.equal(main.children[1].children[0].children[1].textContent, fullField);
assert.match(main.children[1].children[0].children[2].textContent, /First\[ISSUE\]After/);
navigationNotice = main.children[2];
report.goTo(report.groups[0].occurrences[0]);
assert.match(navigationNotice.textContent, /Copy the converted template/);
const markers = [];
let selection;
let scrolled;
const cm = {
    posFromIndex: index => ({ line: 0, ch: index }),
    markText(from, to) {
        const marker = { location: { from, to }, find() { return this.location; }, clear() { this.location = undefined; } };
        markers.push(marker);
        return marker;
    },
    setSelection(from, to) { selection = { from, to }; },
    scrollIntoView(location) { scrolled = location; },
    focus() {}
};
context.theEditor.codemirror = cm;
window.focus = () => {};
report.bindEditor(cm, 'converted template');
assert.equal(markers.length, 3);
markers[1].location = { from: { line: 4, ch: 5 }, to: { line: 4, ch: 30 } };
navigationNotice = main.children[2];
main.children[1].children[0].children[3].click();
assert.deepEqual(selection, markers[1].location, 'Occurrence link must use its current marker position');
assert.equal(scrolled, markers[1].location);
markers[1].clear();
report.goTo(report.groups[0].occurrences[1]);
assert.match(navigationNotice.textContent, /not available/);
report.start();
assert.equal(markers[0].find(), undefined, 'A new report releases old editor markers');
popup.closed = true;
window.open = () => null;
report.start();
report.add(['<unsafe>']);
assert.equal(alerts.length, 1);
assert.match(alerts[0][0], /&lt;unsafe>/);
assert.match(alerts[0][0], /wordConversionWarnings.open/);
assert.equal(report.messages[0], '<unsafe>', 'Blocked popups must not lose warnings');
report.finish('Import failed.');
assert.doesNotMatch(report.status, /No conversion warnings/);
assert.ok(editor.indexOf('wordConversionWarnings.start();', editor.indexOf('async function importDocxFile()')) <
    editor.indexOf('await loadJSZip()', editor.indexOf('async function importDocxFile()')),
    'Reserve the popup before awaiting work');
console.log('PASS warning window geometry, reuse, retained stages, text safety, focus and blocked-popup fallback');
