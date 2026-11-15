const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
function load(context, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from);
    vm.runInContext(source.slice(from, to), context);
}
const fields = {
    incorporated: {type: 'checkbox', value: true, options: {Incorporated: false}},
    restricted_commons: {type: 'checkbox_h', value: '', options: {patios: true, garages: false}},
    appearance_params: {type: 'checkbox', value: '', options: {Hue: true, Border: false}},
    horizontal_single: {type: 'checkbox_h', value: '', options: {Yes: false}},
};
const context = vm.createContext({
    fields, window: {fields, hoaEdOrgCapture: {applyToFields() {}}},
    console: {log() {}, warn() {}}, Logger: {debug() {}, truncate: value => value},
});
loadExpressionValues(context);
load(context, '        function expressionFieldValue(', '        // Helper function to call Symfony processor');
load(context, '        function makeQuoteTolerant(', '        function expressionFieldValue(');
load(context, '        function evaluateWithJavaScript(', '        // Helper function to get profile data for expression evaluation');
load(context, '        function valueExists(', '        function valueOf(');
load(context, '        function evalExpressionsSync(', '        async function resolveExpressions(');
load(context, '        function buildCurrentEvaluationData(', '        function expressionBatchKey(');
load(context, '        function assignFields(data)', '        //=============== Test Profile Management');

assert.equal(context.expressionFieldValue(fields.incorporated), false, 'Options, not stale value, decide a single checkbox.');
assert.equal(context.expressionFieldValue(fields.horizontal_single), false, 'Single horizontal checkbox must be a Boolean.');
assert.deepEqual(JSON.parse(JSON.stringify(context.expressionFieldValue(fields.restricted_commons))),
    {patios: true, garages: false});
assert.notEqual(context.expressionFieldValue(fields.restricted_commons), fields.restricted_commons.options);
assert.equal(context.evalExpressionsSync(null, 'test', '{ifThen(incorporated, "yes", "no")}'), 'no');
assert.equal(context.evalExpressionsSync(null, 'test', '{ifThen(horizontal_single, "yes", "no")}'), 'no');
assert.equal(context.evalExpressionsSync(null, 'test', '{objJoined(restricted_commons)}'), 'patios');
const snapshot = context.buildCurrentEvaluationData(fields);
assert.equal(snapshot.incorporated, false);
assert.equal(snapshot.restricted_commons.patios, true);
assert.equal(snapshot.appearance_params.Hue, true);

context.assignFields({
    incorporated: {options: {Incorporated: true}},
    horizontal_single: {options: {Yes: true}},
    restricted_commons: {options: {patios: false, garages: true}},
});
assert.equal(context.expressionFieldValue(fields.incorporated), true);
assert.equal(fields.horizontal_single.value, true);
assert.equal(context.expressionFieldValue(fields.horizontal_single), true);
assert.equal(context.evalExpressionsSync(null, 'test', '{ifThen(horizontal_single, "yes", "no")}'), 'yes');
assert.equal(context.evalExpressionsSync(null, 'test', '{objJoined(restricted_commons)}'), 'garages');
context.assignFields({restricted_commons: {options: {patios: true}}});
assert.equal(fields.horizontal_single.value, false, 'Missing horizontal single checkbox must clear its stored value.');
assert.equal(fields.restricted_commons.options.garages, false, 'Missing options cannot retain a previous profile selection.');
assert.equal(context.evalExpressionsSync(null, 'test', '{objJoined(restricted_commons)}'), 'patios');
assert.equal(context.expressionFieldValue(fields.incorporated), false, 'A checkbox missing from a profile cannot retain an earlier selection.');
context.assignFields({incorporated: {options: {Incorporated: true}}});
assert.equal(context.evalExpressionsSync(null, 'test', '{objJoined(restricted_commons)}'), '[Nothing selected from list of items]',
    'A checkbox group missing from a profile cannot retain an earlier selection.');
console.log('PASS checkbox snapshots, synchronous proofs, runtime snapshots and profile switching');
