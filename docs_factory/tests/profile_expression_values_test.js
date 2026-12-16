const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');

const context = vm.createContext({window: {}});
loadExpressionValues(context);
const helper = context.window.HOAProfileExpressionValues;
assert.ok(Object.isFrozen(helper));
for (const value of [null, undefined, 'hello', 0, false]) {
    assert.equal(helper.fieldValue(value), value);
}
assert.equal(helper.fieldValue({type: 'text', value: 'sample'}), 'sample');
assert.equal(helper.fieldValue({type: 'checkbox', value: true, options: {Yes: false}}), false);
assert.equal(helper.fieldValue({type: 'checkbox_h', value: false, options: {Yes: true}}), true);
const options = {First: true, Second: false};
const result = helper.fieldValue({type: 'checkbox', options});
assert.notEqual(result, options);
assert.deepEqual(JSON.parse(JSON.stringify(result)), options);
result.First = false;
assert.equal(options.First, true);

const root = path.join(__dirname, '../..');
const live = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
assert.match(live, /return window\.HOAProfileExpressionValues\.fieldValue\(field\)/);
assert.ok(live.indexOf('profile-expression-values.js') < live.indexOf('profile-help.js'));
assert.match(admin, /profile-expression-values\.js/);
console.log('PASS shared expression field values preserve checkbox and scalar semantics');
