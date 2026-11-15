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
const logs = [];
const calls = [];
const context = vm.createContext({
    console: {log: (...args) => logs.push(args)},
    theme_select: 'theme',
    theme_target: 'target',
    apply_appearance: (...args) => { calls.push(args); return 'applied'; }
});
vm.runInContext('var field = {' + extract('                        btn_function: function()',
    '                        openFilePicker()') + '};', context);
vm.runInContext('var root = {' + extract('                        executeProfileButtonAction(component)',
    '                        buildProfileSmartSelectOptions(') + '};', context);

const live = {$root: context.root, fld: {function: 'apply_appearance(theme_select, theme_target)'}};
assert.equal(context.field.btn_function.call(live), true);
assert.deepEqual(calls, [['theme', 'target']]);
assert.equal(logs.length, 1);
live.fld.function = 'this.fld.answer = 42';
assert.equal(context.root.executeProfileButtonAction(live), 42);
assert.equal(live.fld.answer, 42);
live.fld.function = 'throw new Error("Action failed")';
assert.throws(() => context.field.btn_function.call(live), /Action failed/);
assert.equal(logs.length, 1);

const draftEvents = [];
const draft = {fld: {function: 'apply_appearance(theme_select, theme_target)'}, $root: {
    executeProfileButtonAction(component) { draftEvents.push(component); }
}};
assert.equal(context.field.btn_function.call(draft), true);
assert.deepEqual(draftEvents, [draft]);
assert.equal(calls.length, 1, 'Draft actions must not reach the live evaluator.');
draft.$root.executeProfileButtonAction = () => { throw new Error('Unsupported draft action'); };
assert.throws(() => context.field.btn_function.call(draft), /Unsupported draft action/);
assert.equal(calls.length, 1);
assert.equal(logs.length, 2, 'Failed actions must not log success.');
console.log('PASS profile button actions use root-specific policies and preserve live behavior');
