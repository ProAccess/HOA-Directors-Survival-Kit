const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const iconStart = source.indexOf('                        getIconError(iconErrorArray)');
const iconEnd = source.indexOf('\n                    },', iconStart);
assert.ok(iconStart >= 0 && iconEnd > iconStart);
function createElements() {
    const result = new Map();
    for (const id of ['icon_name', 'errMsgID_name']) {
        const classes = new Set();
        result.set(id, {
            textContent: '',
            classList: {add: name => classes.add(name), remove: name => classes.delete(name)},
            classes,
        });
    }
    return result;
}
const elements = createElements();
const otherElements = createElements();
const iconContext = vm.createContext({CSS: {escape: value => value}});
vm.runInContext('var methods = {' + source.slice(iconStart, iconEnd) + '};', iconContext);
const row = {section: {name: {}}, $el: {querySelector: selector => elements.get(selector.slice(1))}};
const otherRow = {section: {name: {}}, $el: {querySelector: selector => otherElements.get(selector.slice(1))}};
const maliciousMessage = '<img src=x onerror=alert(1)>';
iconContext.methods.getIconError.call(row, ['name', 'okToError', maliciousMessage]);
assert.equal(elements.get('errMsgID_name').textContent, maliciousMessage);
assert.equal(elements.get('errMsgID_name').innerHTML, undefined, 'Messages must never be inserted as HTML.');
assert.ok(elements.get('errMsgID_name').classes.has('errMsg_status'));
assert.equal(otherElements.get('errMsgID_name').textContent, '', 'A matching field in another row must not be changed.');
iconContext.methods.getIconError.call(otherRow, ['name', 'okToError', 'Other form error.']);
assert.equal(elements.get('errMsgID_name').textContent, maliciousMessage);
assert.ok(otherElements.get('icon_name').classes.has('fld_err_icon_status'));
iconContext.methods.getIconError.call(row, ['name', '', 'A different error.']);
assert.equal(elements.get('errMsgID_name').textContent, 'A different error.', 'An unchanged error state must still refresh its message.');
iconContext.methods.getIconError.call(row, ['name', 'errorToOk', '']);
assert.equal(elements.get('errMsgID_name').textContent, '');
assert.ok(!elements.get('errMsgID_name').classes.has('errMsg_status'));
assert.equal(otherElements.get('errMsgID_name').textContent, 'Other form error.');
assert.ok(otherElements.get('icon_name').classes.has('fld_err_icon_status'));

const start = source.indexOf('                        async validateSec(silent)');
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
        {$refs: {theInput: [{fldname: 'name', applyValidationResult: result => {calls.push(result); return ['', result.message];}}]}},
    ]},
    $children: [],
    section: {section_descrip: 'Governing Documents', section_proof: 'Proof text.'},
    section_key: 'ar_GovDocs_fields',
    lastSecState: '',
};
const validResults = {name: {status: 'valid', message: ''}};
assert.equal(context.methods.applySectionValidation.call(section, validResults, false), 0);
assert.equal(dialogs.length, 1, 'Hidden upload rows must not prevent the verification dialog.');
assert.match(dialogs[0].dialogMsg, /Proof text\./);
assert.equal(section.section._section_errors, 0);
assert.equal(context.methods.applySectionValidation.call(section, validResults, true), 0);
assert.equal(dialogs.length, 1, 'Silent validation must not show a dialog.');
section.$refs.theRow.push({$refs: {theInput: [{fldname: 'other', applyValidationResult: result => ['', result.message]}]}});
const invalidResults = {...validResults, other: {status: 'invalid', message: 'Required field.'}};
assert.equal(context.methods.applySectionValidation.call(section, invalidResults, false), 1);
assert.equal(section.section.section_errMsg, '1 issue ');
assert.equal(dialogs.length, 1, 'Invalid entries must not receive a verification dialog.');
assert.deepEqual(calls, [validResults.name, validResults.name, validResults.name], 'Visible inputs must still be validated.');
const verifyStart = source.indexOf('        function sectionsVerify(silent, results)');
const verifyEnd = source.indexOf('        async function genVerify(', verifyStart);
assert.ok(verifyStart >= 0 && verifyEnd > verifyStart);
const checked = [];
context.window = {app: {$refs: {theSection: [
    {section_key: 'setup'},
    {section_key: 'first', applySectionValidation: (_results, silent) => {checked.push(['first', silent]); return 1;}},
    {section_key: 'second', applySectionValidation: (_results, silent) => {checked.push(['second', silent]); return 0;}},
]}}};
context.sectionNames = ['setup', 'first', 'second'];
vm.runInContext(source.slice(verifyStart, verifyEnd), context);
assert.equal(context.sectionsVerify(true, invalidResults), false);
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
context.profileValidation = {current() {}};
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
async function checkStaleSection() {
    let resolve;
    const pending = new Promise(done => {resolve = done;});
    context.getCurrentProfileValidation = () => pending;
    context.profileValidation = {current: () => ({status: 'idle'})};
    const validation = context.methods.validateSec.call(section, false);
    resolve({status: 'stale'});
    assert.equal(await validation, null);
    assert.equal(dialogs.length, 1, 'A stale response must not open a proof dialog.');
    console.log('PASS section validation with hidden upload rows, visible errors, silent checks and stale responses');
}
checkStaleSection().catch(error => {console.error(error); process.exitCode = 1;});
