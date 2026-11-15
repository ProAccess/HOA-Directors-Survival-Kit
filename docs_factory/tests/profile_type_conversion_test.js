const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const help = fs.readFileSync(path.join(__dirname, '../../js/profile-help.js'), 'utf8');
const copy = value => JSON.parse(JSON.stringify(value));
function load(context, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, `Missing production function: ${start}`);
    vm.runInContext(source.slice(from, to), context);
}
function fixture(type, options) {
    const fields = {subject: {type, value: '', ...(options ? {options: copy(options)} : {})}};
    const context = vm.createContext({
        fields, Vue: {observable: value => value},
        window: {fields, hoaEdOrgCapture: {applyToFields() {}}},
        console: {log() {}, warn() {}}
    });
    loadExpressionValues(context);
    load(context, '        function expressionFieldValue(', '        // Helper function to call Symfony processor');
    load(context, '        function assignFields(data)', '        //=============== Test Profile Management');
    vm.runInContext(help, context);
    context.window.HOAProfileHelp.configure({fieldValue: context.expressionFieldValue});
    return {fields, context};
}

for (const [from, to, value] of [
    ['text', 'textarea', 'A single line'],
    ['textarea', 'text', 'First line\nSecond line'],
]) {
    const original = fixture(from);
    original.fields.subject.value = value;
    const saved = copy(original.fields);
    const converted = fixture(to);
    converted.context.assignFields(saved);
    assert.equal(converted.fields.subject.value, value, 'Profile loader should retain the stored string before UI editing.');
    const snapshot = converted.context.window.HOAProfileHelp.snapshot(converted.fields, {section: converted.fields});
    assert.equal(snapshot.values.subject, value);
    assert.equal(snapshot.types.subject, to);
    assert.equal(copy(converted.fields).subject.value, value, 'Serializing fields should retain the loaded string.');
}

for (const options of [{Selected: true}, {Selected: false}, {First: true, Second: false}]) {
    for (const [from, to] of [['checkbox', 'checkbox_h'], ['checkbox_h', 'checkbox']]) {
        const original = fixture(from, options);
        const saved = copy(original.fields);
        const converted = fixture(to, Object.fromEntries(Object.keys(options).map(key => [key, false])));
        converted.context.assignFields(saved);
        assert.deepEqual(copy(converted.fields.subject.options), options, 'Selections must survive loading.');
        assert.deepEqual(copy(converted.fields).subject.options, options, 'Serialized selections must survive.');
        const before = original.context.expressionFieldValue(original.fields.subject);
        const after = converted.context.expressionFieldValue(converted.fields.subject);
        const snapshot = converted.context.window.HOAProfileHelp.snapshot(converted.fields, {section: converted.fields});
        assert.deepEqual(copy(snapshot.values.subject), copy(after), 'Validation and help snapshot must use the expression value.');
        if (Object.keys(options).length === 1) {
            assert.equal(before, options.Selected);
            assert.equal(after, options.Selected);
            assert.equal(converted.fields.subject.value, options.Selected, 'Loaded single-checkbox value must match its selection.');
        } else {
            assert.deepEqual(copy(before), options);
            assert.deepEqual(copy(after), options);
        }
    }
}
console.log('PASS synthetic profile loads, serialization, and layout-independent checkbox snapshots');
