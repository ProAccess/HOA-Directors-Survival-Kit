const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
function extract(start, end) {
    const first = source.indexOf(start);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first, start);
    return source.slice(first, last);
}
const liveFields = {edu_org: {value: 'Live'}};
const calls = [];
const context = vm.createContext({
    fields: liveFields,
    window: {hoaEdOrgCapture: {handleFieldEdit(fields, name) { calls.push([fields, name]); }}}
});
vm.runInContext('var field = {' + extract('                        reformatInput() {',
    '                        async validate(silent)') + '};', context);
vm.runInContext('var root = {' + extract('                        handleProfileFieldEdit(fieldName)',
    '                        buildProfileSmartSelectOptions(') + '};', context);

const live = {$root: context.root, fldname: 'edu_org', fld: {type: 'text', value: 'Live'},
    validate(silent) { assert.equal(silent, false); calls.push('validate'); }};
context.field.reformatInput.call(live);
assert.equal(calls[0][0], liveFields);
assert.equal(calls[0][1], 'edu_org');
assert.equal(calls[1], 'validate');

const events = [];
const draftFields = {edu_org: {value: 'Draft'}};
const draft = {$root: {handleProfileFieldEdit(name) { events.push([name, draftFields[name].value]); }},
    fldname: 'edu_org', fld: draftFields.edu_org,
    validate(silent) { events.push(['validate', silent]); }};
draft.fld.type = 'email';
draft.fld.value = 'DRAFT@EXAMPLE.COM';
context.field.reformatInput.call(draft);
assert.deepEqual(events, [['edu_org', 'draft@example.com'], ['validate', false]]);
assert.equal(calls.length, 2, 'The draft handler must not access the live profile.');
assert.equal(liveFields.edu_org.value, 'Live');
draft.$root.handleProfileFieldEdit = () => { throw new Error('Edit handler failed'); };
assert.throws(() => context.field.reformatInput.call(draft), /Edit handler failed/);
assert.equal(events.length, 2, 'A failed handler must not be reported as a successful validation.');
console.log('PASS profile field edits use root-specific handlers and preserve live behavior');
