const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const fieldStart = source.indexOf('                        getHelp: function()');
const fieldEnd = source.indexOf('                        screenAndReformatInput(event)', fieldStart);
const rootStart = source.indexOf('                        readProfileFieldHelp(text)');
const rootEnd = source.indexOf('                        buildProfileSmartSelectOptions(', rootStart);
assert.ok(fieldStart >= 0 && fieldEnd > fieldStart && rootStart >= 0 && rootEnd > rootStart);
const fields = {name: {value: 'live'}};
const formsdata = {section: {name: {hlpMsg: 'Hello {name}'}}};
const calls = [];
const context = vm.createContext({
    fields, formsdata,
    HOAProfileHelp: {read(text, source, definitions) {
        calls.push({text, source, definitions});
        return 'live help';
    }}
});
vm.runInContext('var fieldMethods = {' + source.slice(fieldStart, fieldEnd) + '};', context);
vm.runInContext('var rootMethods = {' + source.slice(rootStart, rootEnd) + '};', context);
const live = {$root: {readProfileFieldHelp: context.rootMethods.readProfileFieldHelp}, fld: {hlpMsg: 'Hello {name}'}};
assert.equal(context.fieldMethods.getHelp.call(live), 'live help');
assert.equal(calls.length, 1);
assert.equal(calls[0].source, fields);
assert.equal(calls[0].definitions, formsdata);
assert.equal(calls[0].text, 'Hello {name}');

const received = [];
const draft = {$root: {readProfileFieldHelp(text) {
    received.push(text);
    return 'draft help';
}}, fld: {hlpMsg: 'Draft {name}'}};
assert.equal(context.fieldMethods.getHelp.call(draft), 'draft help');
assert.deepEqual(received, ['Draft {name}']);
assert.equal(calls.length, 1, 'The draft root must not call the live help service.');
draft.fld = {};
assert.equal(context.fieldMethods.getHelp.call(draft), 'draft help');
assert.equal(draft.fld.hlpMsg, '');
assert.equal(received[1], '');
draft.$root.readProfileFieldHelp = () => { throw new Error('Draft help unavailable'); };
assert.throws(() => context.fieldMethods.getHelp.call(draft), /Draft help unavailable/);
console.log('PASS profile field help delegates to its own root and preserves live service');
