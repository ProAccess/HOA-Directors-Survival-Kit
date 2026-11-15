const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const definition = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const source = fs.readFileSync(path.join(root, 'js/profile-smart-select.js'), 'utf8');
const context = vm.createContext({window: {liveMutation: 0}, console});
vm.runInContext(source, context);
const {buildLegacy, buildIsolated} = context.window.HOAProfileSmartSelect;
const copy = value => JSON.parse(JSON.stringify(value));

for (const section of Object.values(definition)) {
    for (const [name, field] of Object.entries(section)) {
        if (field?.type !== 'select_smart' || !field.options || !Object.keys(field.options).length) continue;
        const parents = field.depends_on
            ? Object.keys(field.options).filter(key => !key.startsWith('_') && key !== 'option_labels' && key !== 'auto_fills')
            : [''];
        for (const parent of parents) {
            const legacy = copy(field);
            const isolated = copy(field);
            buildLegacy(legacy, parent);
            buildIsolated(isolated, parent);
            assert.deepEqual(copy(isolated), copy(legacy), `${name}, parent ${parent}: isolated options must match live options`);
        }
    }
}

const first = {options: {_select_column: 1, entry: {option_labels: ['{_column[0]} name', '{1}']}}};
const second = copy(first);
buildIsolated(first, '');
assert.deepEqual(copy(first.options._columns), [['entry', 'entry name', '1']]);
assert.equal(second.opts, undefined, 'Building one definition must not modify another.');
buildIsolated(second, '');
assert.deepEqual(copy(second), copy(first));
for (const label of [
    '{window.liveMutation = 1}', '{_column.constructor}', '{_column[0].toUpperCase()}',
    '${window.liveMutation = 1}', '`bad`', '\\n', '{broken', 'broken}', '{{1}}'
]) {
    const unsafe = {options: {item: {option_labels: [label]}}};
    assert.throws(() => buildIsolated(unsafe, ''), /smart-select/i, label);
}
assert.equal(context.window.liveMutation, 0, 'Draft labels must not execute JavaScript.');
const unsupported = {options: {item: {option_labels: ['{1 + 2}']}}};
buildLegacy(unsupported, '');
assert.equal(unsupported.options._columns[0][1], '3', 'Live legacy labels remain supported.');
assert.throws(() => buildIsolated(copy(unsupported), ''), /Unsupported smart-select label expression/);
console.log('PASS smart-select live compatibility, current-definition parity and isolated label rejection');
