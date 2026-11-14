const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('                        validateSec(silent)');
const end = source.indexOf('                        removeSecStatus()', start);
assert.ok(start >= 0 && end > start);
const dialogs = [];
const calls = [];
const context = vm.createContext({
    document: {getElementById: () => ({classList: {add() {}, remove() {}}})},
    evalExpressionsSync: (_field, _description, text) => text,
    showDialog: dialog => dialogs.push(dialog),
    confetti() {},
    console: {log() {}},
});
vm.runInContext('var methods = {' + source.slice(start, end) + '};', context);
const section = {
    $root: {$emit() {}},
    $refs: {theRow: [
        {$refs: {}},
        {$refs: {theInput: [{validate: silent => {calls.push(silent); return ['', ''];}}]}},
    ]},
    $children: [],
    section: {section_descrip: 'Governing Documents', section_proof: 'Proof text.'},
    section_key: 'ar_GovDocs_fields',
    lastSecState: '',
};
assert.equal(context.methods.validateSec.call(section, false), 0);
assert.equal(dialogs.length, 1, 'Hidden upload rows must not prevent the verification dialog.');
assert.match(dialogs[0].dialogMsg, /Proof text\./);
assert.equal(section.section._section_errors, 0);
assert.equal(context.methods.validateSec.call(section, true), 0);
assert.equal(dialogs.length, 1, 'Silent validation must not show a dialog.');
section.$refs.theRow.push({$refs: {theInput: [{validate: () => ['', 'Required field.']}]}});
assert.equal(context.methods.validateSec.call(section, false), 1);
assert.equal(section.section.section_errMsg, '1 issue ');
assert.equal(dialogs.length, 1, 'Invalid entries must not receive a verification dialog.');
assert.deepEqual(calls, [false, true, false], 'Visible inputs must still be validated.');
console.log('PASS section validation with hidden upload rows, visible errors and silent checks');
