const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const iconStart = source.indexOf('                        getIconError(iconErrorArray)');
const iconEnd = source.indexOf('\n                    },', iconStart);
assert.ok(iconStart >= 0 && iconEnd > iconStart);
const elements = new Map();
for (const id of ['icon_name', 'errMsgID_name']) {
    const classes = new Set();
    elements.set(id, {
        textContent: '',
        classList: {add: name => classes.add(name), remove: name => classes.delete(name)},
        classes,
    });
}
const iconContext = vm.createContext({document: {getElementById: id => elements.get(id)}});
vm.runInContext('var methods = {' + source.slice(iconStart, iconEnd) + '};', iconContext);
const row = {section: {name: {}}};
const maliciousMessage = '<img src=x onerror=alert(1)>';
iconContext.methods.getIconError.call(row, ['name', 'okToError', maliciousMessage]);
assert.equal(elements.get('errMsgID_name').textContent, maliciousMessage);
assert.equal(elements.get('errMsgID_name').innerHTML, undefined, 'Messages must never be inserted as HTML.');
assert.ok(elements.get('errMsgID_name').classes.has('errMsg_status'));
iconContext.methods.getIconError.call(row, ['name', '', 'A different error.']);
assert.equal(elements.get('errMsgID_name').textContent, 'A different error.', 'An unchanged error state must still refresh its message.');
iconContext.methods.getIconError.call(row, ['name', 'errorToOk', '']);
assert.equal(elements.get('errMsgID_name').textContent, '');
assert.ok(!elements.get('errMsgID_name').classes.has('errMsg_status'));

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
const verifyStart = source.indexOf('        function sectionsVerify(silent)');
const verifyEnd = source.indexOf('        async function genVerify(', verifyStart);
assert.ok(verifyStart >= 0 && verifyEnd > verifyStart);
const checked = [];
context.window = {app: {$refs: {theSection: [
    {},
    {validateSec: silent => {checked.push(['first', silent]); return 1;}},
    {validateSec: silent => {checked.push(['second', silent]); return 0;}},
]}}};
vm.runInContext(source.slice(verifyStart, verifyEnd), context);
assert.equal(context.sectionsVerify(true), false);
assert.deepEqual(checked, [['first', true], ['second', true]], 'All sections must be rechecked even after an error.');

const watchStart = source.indexOf('                        this.$watch(\n', source.indexOf('window.app = new Vue'));
const watchEnd = source.indexOf('                        // Cover the default/no-profile-loaded case', watchStart);
assert.ok(watchStart >= 0 && watchEnd > watchStart);
let watchGetter, watchCallback, rechecks = 0;
const root = {
    fields: {mg_type: {type: 'radio', value: 'self-managed'}, amenity: {
        type: 'checkbox_h', value: '', options: {pool: false},
    }},
    $watch(getter, callback) { watchGetter = getter; watchCallback = callback; },
};
context.formVerifiedAtLeastOnce = false;
context.checkSectionsVerified = () => rechecks++;
vm.runInContext('(function () {' + source.slice(watchStart, watchEnd) + '}).call(root);',
    Object.assign(context, {root}));
const before = watchGetter();
root.fields.amenity.options.pool = true;
assert.notEqual(watchGetter(), before, 'Checkbox option changes must be observed.');
watchCallback();
assert.equal(rechecks, 0, 'Unverified forms do not receive automatic full rechecks.');
context.formVerifiedAtLeastOnce = true;
watchCallback();
assert.equal(rechecks, 1, 'Verified profiles recheck when a value changes.');
console.log('PASS section validation with hidden upload rows, visible errors and silent checks');
