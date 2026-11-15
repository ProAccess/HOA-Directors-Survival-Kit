const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const initializer = fs.readFileSync(path.join(root, 'js/profile-form-initializer.js'), 'utf8');
const definition = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const clone = value => JSON.parse(JSON.stringify(value));
const builderStart = profiler.indexOf('        function buildSmartSelectFieldOpts(');
const builderEnd = profiler.indexOf('        // ============================================================', builderStart);
assert.ok(builderStart >= 0 && builderEnd > builderStart);
const context = vm.createContext({console, window: {}});
vm.runInContext(initializer, context);
vm.runInContext(profiler.slice(builderStart, builderEnd), context);
const initialize = context.window.HOAProfileFormInitializer.initialize;

const first = clone(definition);
const second = clone(definition);
const fields = {};
const names = [];
initialize(first, fields, names, context.buildSmartSelectFieldOpts);
const otherFields = {};
const otherNames = [];
initialize(second, otherFields, otherNames, context.buildSmartSelectFieldOpts);
assert.deepEqual(names, Object.keys(definition));
assert.deepEqual(otherNames, names);
assert.equal(first.setup._section_hue, 200);
assert.equal(first.setup.section_key, 'setup');
assert.equal(Object.keys(first).includes('appearance'), false);
assert.equal(first.ar_ID_fields.country.value, definition.ar_ID_fields.country.default_value);
assert.ok(first.ar_ID_fields.state_abbr.opts.length > 0, 'Dependent options must use the country default.');
assert.equal(fields.country, first.ar_ID_fields.country);
for (const name of names) {
    for (const row of first[name]._rows) {
        for (const item of row) assert.equal(item.fld, fields[item.fldname]);
    }
}
fields.country.value = 'Changed locally';
assert.notEqual(otherFields.country.value, fields.country.value);
assert.deepEqual(definition, JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8')));

const synthetic = {
    setup: {section_appearance: {}, setup: {default_appearance: {
        default_section_hue: 12, default_section_background_img: 'default-bg',
        default_section_color: 'default-color', default_label_width: '140px', default_label_align: 'right'
    }}},
    sample: {
        section_appearance: {section_hue: 33, section_default_label_width: '100px'},
        section_hue: 44,
        child: {type: 'select_smart', depends_on: 'parent', options: {us: {Alpha: {option_labels: ['A']}}}},
        parent: {type: 'text', default_value: 'us', starts_new_group: true},
        choices: {type: 'checkbox_h', options: {One: true, Two: false}, label_width: '80px', label_align: 'center'}
    },
    empty: {section_appearance: {}}
};
const fixtureFields = {};
const fixtureNames = [];
initialize(synthetic, fixtureFields, fixtureNames, context.buildSmartSelectFieldOpts);
assert.equal(synthetic.sample._section_hue, 33);
assert.equal(synthetic.empty._section_hue, 12);
assert.equal(synthetic.empty._section_background_img, 'default-bg');
assert.equal(synthetic.empty._section_color, 'default-color');
assert.equal(synthetic.sample._rows.length, 2);
assert.equal(synthetic.sample._rows[0][0].labelWidth, '100px');
assert.equal(synthetic.sample._rows[0][0].labelAlign, 'right');
assert.equal(synthetic.sample._rows[1][1].labelWidth, '80px');
assert.equal(synthetic.sample._rows[1][1].labelAlign, 'center');
assert.equal(fixtureFields.child.opts[0], 'Alpha');
assert.deepEqual(clone(fixtureFields.choices.options), {One: true, Two: false});
assert.equal(synthetic.empty._rows.length, 0);
console.log('PASS profile initializer defaults, appearance, rows, dependencies, and isolated data');
