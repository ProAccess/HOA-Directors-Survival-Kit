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
const rootStart = source.indexOf('                        substituteProfileAppearance(component, text)');
const rootEnd = source.indexOf('                        showProfileSectionVerified(', rootStart);
assert.ok(rootStart >= 0 && rootEnd > rootStart);
vm.runInContext('var rootMethods = {' + source.slice(rootStart, rootEnd) + '};', context);
context.window = {};
vm.runInContext(fs.readFileSync(path.join(__dirname, '../../js/profile-appearance.js'), 'utf8'), context);
const Row = Vue.extend(rowOptions);
function createRow(borders, section = {section_appearance: {}}, substitute = context.rootMethods.substituteProfileAppearance) {
    const root = new Vue({
        data: {formsdata: {setup: {setup: {default_appearance: borders}}}},
        methods: {substituteProfileAppearance: substitute}
    });
    const row = new Row({parent: root, propsData: {section: Vue.observable(section), section_key: 'sample', row: []}});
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
const hue = createRow({default_section_border_top: 'hsl({section_hue}, 50%, 50%)'},
    {_section_hue: 42, _section_background_img: 'hsl({section_hue}, 80%, 94%)', section_appearance: {}});
assert.equal(hue.row.section_border_top, 'hsl(42, 50%, 50%)');
assert.equal(hue.row.section_background_img, 'hsl(42, 80%, 94%)');
hue.row.section._section_hue = 83;
assert.equal(hue.row.section_border_top, 'hsl(83, 50%, 50%)', 'Live interpolation remains reactive.');
const intercepted = [];
const draft = createRow({default_section_border_top: 'draft {section_hue}'}, {_section_hue: 15, section_appearance: {}},
    (component, text) => {
        intercepted.push([component, text]);
        if (text.includes('{unsupported}')) throw new Error('Unsupported draft appearance');
        return text.replace('{section_hue}', String(component.section_hue));
    });
assert.equal(draft.row.section_border_top, 'draft 15');
assert.equal(intercepted[0][0], draft.row);
assert.equal(intercepted[0][1], 'draft {section_hue}');
assert.throws(() => draft.row.substituteVars('{unsupported}'), /Unsupported draft appearance/);
assert.equal(hue.row.section_border_top, 'hsl(83, 50%, 50%)', 'Draft policy does not affect the live root.');
const isolated = createRow({default_section_border_top: 'hsl({section_hue}, 50%, 50%)'},
    {_section_hue: 12, section_appearance: {}}, context.window.HOAProfileAppearance.substituteIsolated);
assert.equal(isolated.row.section_border_top, 'hsl(12, 50%, 50%)');
isolated.row.section._section_hue = 24;
assert.equal(isolated.row.section_border_top, 'hsl(24, 50%, 50%)', 'Isolated interpolation remains reactive.');
assert.throws(() => isolated.row.substituteVars('{unknown}'), /Unsupported profile appearance/);
first.row.$destroy();
second.row.$destroy();
hue.row.$destroy();
draft.row.$destroy();
isolated.row.$destroy();
first.root.$destroy();
second.root.$destroy();
hue.root.$destroy();
draft.root.$destroy();
isolated.root.$destroy();
console.log('PASS profile row appearance uses root-specific interpolation and reactive state');
