const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const Vue = require('../../js/vue.js');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf("                Vue.component('input-items-row',");
const end = source.indexOf("                Vue.component('input-item',", start);
assert.ok(start >= 0 && end > start);
let rowOptions;
const context = vm.createContext({
    Vue: {component(name, options) {
        assert.equal(name, 'input-items-row');
        rowOptions = options;
    }},
    formsdata: {setup: {setup: {default_appearance: {
        default_section_border_top: 'wrong-global-border'
    }}}}
});
vm.runInContext(source.slice(start, end), context);
const Row = Vue.extend(rowOptions);
function createRow(borders, section = {section_appearance: {}}) {
    const root = new Vue({data: {formsdata: {setup: {setup: {default_appearance: borders}}}}});
    const row = new Row({parent: root, propsData: {section, section_key: 'sample', row: []}});
    return {root, row};
}
const first = createRow({
    default_section_border: 'first-all',
    default_section_border_top: 'first-top',
    default_section_border_right: 'first-right',
    default_section_border_bottom: 'first-bottom',
    default_section_border_left: 'first-left'
});
const second = createRow({
    default_section_border: 'second-all',
    default_section_border_top: 'second-top',
    default_section_border_right: 'second-right',
    default_section_border_bottom: 'second-bottom',
    default_section_border_left: 'second-left'
}, {section_appearance: {section_border_left: 'section-left'}});

for (const [suffix, property] of [
    ['', 'section_border'], ['top', 'section_border_top'], ['right', 'section_border_right'],
    ['bottom', 'section_border_bottom'], ['left', 'section_border_left']
]) {
    assert.equal(first.row[property], `first-${suffix || 'all'}`);
    assert.equal(second.row[property], suffix === 'left' ? 'section-left' : `second-${suffix || 'all'}`);
}
first.root.formsdata.setup.setup.default_appearance.default_section_border_top = 'updated-first';
assert.equal(first.row.section_border_top, 'updated-first', 'Appearance must remain reactive.');
assert.equal(second.row.section_border_top, 'second-top', 'Changing one root must not affect another.');
second.root.formsdata.setup.setup.default_appearance.default_section_border_right = '';
assert.equal(second.row.section_border_right, '', 'Missing or empty borders retain the existing fallback.');
first.row.$destroy();
second.row.$destroy();
first.root.$destroy();
second.root.$destroy();
console.log('PASS profile row appearance uses its own reactive Vue root');
