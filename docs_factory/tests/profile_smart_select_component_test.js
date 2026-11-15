const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('                        process_smart_select: async function()');
const end = source.indexOf('                        // ── Custom combobox helpers', start);
assert.ok(start >= 0 && end > start);
const rootStart = source.indexOf('                        buildProfileSmartSelectOptions(field, parentValue)');
const rootEnd = source.indexOf('                        // Complete EMPTY profile fields', rootStart);
assert.ok(rootStart >= 0 && rootEnd > rootStart);
const rebuilt = [];
const warnings = [];
const globalFields = {destination: {value: 'live'}, dependent: {depends_on: 'choice', type: 'select_smart', value: 'live'}};
const context = vm.createContext({
    fields: globalFields,
    CSS: {escape: value => value},
    console: {log() {}, warn: message => warnings.push(message)}
});
vm.runInContext('var methods = {' + source.slice(start, end) + '};', context);
vm.runInContext('var rootMethods = {' + source.slice(rootStart, rootEnd) + '};', context);
vm.runInContext(fs.readFileSync(path.join(__dirname, '../../js/profile-smart-select.js'), 'utf8'),
    Object.assign(context, {window: {}}));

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
    const markers = new Map(['draft_icon_destination', 'draft_errMsgID_destination'].map(id => [id, {
        classList: {removed: [], remove(name) {this.removed.push(name);}},
        textContent: 'error'
    }]));
    return {
        fields, resolve, markers,
        component: {
            $root: {
                fields,
                profileMarkerId: (prefix, key) => 'draft_' + prefix + key,
                reportProfileSmartSelectRefreshError: context.rootMethods.reportProfileSmartSelectRefreshError,
                $el: {querySelector: selector => markers.get(selector.slice(1)) || null},
                buildProfileSmartSelectOptions(field, value) {
                    rebuilt.push([field, value, parentValue]);
                    field.options._columns = [[value]];
                }
            },
            fld: choice, fldname: 'choice', validate: () => pending
        }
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
    assert.deepEqual(rebuilt.map(([, , root]) => root), ['au', 'us'], 'Each root supplies its own builder.');
    assert.equal(globalFields.destination.value, 'live');
    assert.equal(globalFields.dependent.value, 'live');
    for (const fixture of [first, second]) {
        assert.deepEqual(fixture.markers.get('draft_icon_destination').classList.removed, ['fld_err_icon_status']);
        assert.deepEqual(fixture.markers.get('draft_errMsgID_destination').classList.removed, ['errMsg_status']);
        assert.equal(fixture.markers.get('draft_errMsgID_destination').textContent, '');
    }

    const missingMarkers = fixture('us', 'A', 'First', 'first fill');
    missingMarkers.markers.clear();
    missingMarkers.fields.extra = {value: ''};
    missingMarkers.fields.choice.options.us.A.auto_fills.push({source_column: 2, dest_field: 'extra'});
    missingMarkers.resolve(['', '']);
    await context.methods.process_smart_select.call(missingMarkers.component);
    assert.equal(missingMarkers.fields.destination.value, 'first fill');
    assert.equal(missingMarkers.fields.extra.value, 'first fill', 'Missing error markers must not interrupt later autofills.');
    assert.equal(rebuilt.length, 3);

    const invalid = fixture('us', 'A', 'First', 'not applied');
    invalid.resolve(['', 'Invalid']);
    await context.methods.process_smart_select.call(invalid.component);
    assert.equal(invalid.fields.destination.value, '', 'Invalid selections do not autofill.');
    assert.equal(rebuilt.length, 3, 'Invalid selections do not refresh dependents.');

    let liveCalls = 0;
    context.buildSmartSelectFieldOpts = (field, parent) => {
        liveCalls++;
        return {field, parent};
    };
    const marker = {};
    assert.equal(context.rootMethods.buildProfileSmartSelectOptions(marker, 'us').field, marker);
    assert.equal(liveCalls, 1, 'The live root delegates to the legacy builder.');

    const isolated = fixture('us', 'A', 'First', 'fill');
    isolated.fields.dependent.options.a = {item: {option_labels: ['{window.injected = true}']}};
    isolated.component.$root.buildProfileSmartSelectOptions = context.window.HOAProfileSmartSelect.buildIsolated;
    isolated.resolve(['', '']);
    await context.methods.process_smart_select.call(isolated.component);
    assert.equal(context.window.injected, undefined, 'The isolated root must not use legacy evaluation.');
    assert.equal(liveCalls, 1);
    assert.match(warnings.at(-1), /Unsupported smart-select label expression/);
    const warningCount = warnings.length;
    const rejected = fixture('us', 'A', 'First', 'fill');
    const draftError = new Error('Unsupported draft label');
    rejected.component.$root.buildProfileSmartSelectOptions = () => { throw draftError; };
    rejected.component.$root.reportProfileSmartSelectRefreshError = (component, error) => {
        assert.equal(component, rejected.component);
        assert.equal(error, draftError);
        throw error;
    };
    rejected.resolve(['', '']);
    await assert.rejects(context.methods.process_smart_select.call(rejected.component), error => error === draftError);
    assert.equal(warnings.length, warningCount, 'A draft root chooses how to report errors.');
    assert.equal(globalFields.destination.value, 'live');
    console.log('PASS smart-select root field maps, builder selection and concurrent selections');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
