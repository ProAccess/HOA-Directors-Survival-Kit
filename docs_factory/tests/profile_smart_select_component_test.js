const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('                        process_smart_select: async function()');
const end = source.indexOf('                        // ── Custom combobox helpers', start);
assert.ok(start >= 0 && end > start);
const rebuilt = [];
const globalFields = {destination: {value: 'live'}, dependent: {depends_on: 'choice', type: 'select_smart', value: 'live'}};
const context = vm.createContext({
    fields: globalFields,
    document: {getElementById: () => ({classList: {remove() {}}, innerHTML: ''})},
    buildSmartSelectFieldOpts(field, value) {
        rebuilt.push([field, value]);
        field.options._columns = [[value]];
    },
    console: {log() {}, warn() {}}
});
vm.runInContext('var methods = {' + source.slice(start, end) + '};', context);

function fixture(parentValue, key, label, fill) {
    let resolve;
    const pending = new Promise(done => {resolve = done;});
    const choice = {
        type: 'select_smart', depends_on: 'parent', value: label,
        options: {
            _select_column: 1, _record_column: 0, _columns: [[key, label, fill]],
            [parentValue]: {[key]: {auto_fills: [{source_column: 2, dest_field: 'destination'}]}}
        }
    };
    const fields = {
        parent: {value: parentValue},
        choice,
        destination: {value: ''},
        dependent: {type: 'select_smart', depends_on: 'choice', value: 'stale', options: {_record_column: 0}}
    };
    return {
        fields, resolve,
        component: {$root: {fields}, fld: choice, fldname: 'choice', validate: () => pending}
    };
}

async function run() {
    const first = fixture('us', 'A', 'First', 'first fill');
    const second = fixture('au', 'B', 'Second', 'second fill');
    const one = context.methods.process_smart_select.call(first.component);
    const two = context.methods.process_smart_select.call(second.component);
    second.resolve(['', '']);
    await two;
    first.resolve(['', '']);
    await one;
    assert.equal(first.fields.choice.value, 'A');
    assert.equal(second.fields.choice.value, 'B');
    assert.equal(first.fields.destination.value, 'first fill');
    assert.equal(second.fields.destination.value, 'second fill');
    assert.equal(first.fields.dependent.value, '');
    assert.equal(second.fields.dependent.value, '');
    assert.deepEqual(rebuilt.map(([, value]) => value), ['B', 'A']);
    assert.equal(rebuilt[0][0], second.fields.dependent);
    assert.equal(rebuilt[1][0], first.fields.dependent);
    assert.equal(globalFields.destination.value, 'live');
    assert.equal(globalFields.dependent.value, 'live');

    const invalid = fixture('us', 'A', 'First', 'not applied');
    invalid.resolve(['', 'Invalid']);
    await context.methods.process_smart_select.call(invalid.component);
    assert.equal(invalid.fields.destination.value, '', 'Invalid selections do not autofill.');
    assert.equal(rebuilt.length, 2, 'Invalid selections do not refresh dependents.');
    console.log('PASS smart-select component root field maps and concurrent selections');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
