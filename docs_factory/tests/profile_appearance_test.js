const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const page = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const context = vm.createContext({window: {mutation: 0}});
vm.runInContext(fs.readFileSync(path.join(root, 'js/profile-appearance.js'), 'utf8'), context);
const {substituteIsolated} = context.window.HOAProfileAppearance;
const start = page.indexOf('                        substituteProfileAppearance(component, text)');
const end = page.indexOf('                        showProfileSectionVerified(', start);
assert.ok(start >= 0 && end > start);
vm.runInContext('var live = {' + page.slice(start, end) + '};', context);
const definition = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const appearanceKeys = ['section_background_img', 'section_border', 'section_border_top',
    'section_border_right', 'section_border_bottom', 'section_border_left'];
let checked = 0;
for (const section of Object.values(definition)) {
    const appearance = section.section_appearance || {};
    const component = {section_hue: appearance.section_hue ?? section.section_hue
        ?? definition.setup.setup.default_appearance.default_section_hue ?? 1};
    for (const key of appearanceKeys) {
        for (const text of [appearance[key], section[key], definition.setup.setup.default_appearance['default_' + key]]) {
            if (typeof text !== 'string') continue;
            assert.equal(substituteIsolated(component, text), context.live.substituteProfileAppearance(component, text),
                `${section.section_descrip}: ${key}`);
            checked++;
        }
    }
}
assert.ok(checked > 20, 'Current definition appearance must be covered.');
assert.equal(substituteIsolated({section_hue: 0}, '{section_hue}/{section_hue}'), '0/0');
assert.equal(substituteIsolated({section_hue: 360}, 'hsl({section_hue},0%,0%)'), 'hsl(360,0%,0%)');
assert.equal(substituteIsolated({}, 'solid black'), 'solid black');
for (const text of ['{window.mutation=1}', '{section_hue.constructor}', '{section_hue + 1}',
    '{ section_hue }', '{}', '{broken', 'broken}', '{{section_hue}}']) {
    assert.throws(() => substituteIsolated({section_hue: 1}, text), /profile appearance/i, text);
}
for (const hue of [-1, 361, 1.5, '42', NaN, Infinity, undefined]) {
    assert.throws(() => substituteIsolated({section_hue: hue}, '{section_hue}'), /section hue/i);
}
assert.throws(() => substituteIsolated({section_hue: 1}, null), /must be a string/);
assert.equal(context.window.mutation, 0);
context.i = 'existing global index';
let nestedCalls = 0;
const outer = {
    get section_hue() {
        nestedCalls++;
        assert.equal(context.live.substituteProfileAppearance({section_hue: 9}, '{section_hue}'), '9');
        return 42;
    },
    section_color: 'blue'
};
assert.equal(context.live.substituteProfileAppearance(outer, '{section_hue}/{section_color}'), '42/blue',
    'Nested appearance interpolation must not skip the outer substitution.');
assert.equal(nestedCalls, 1);
assert.equal(context.i, 'existing global index', 'Appearance interpolation must not write a global index.');
assert.equal(context.live.substituteProfileAppearance({section_hue: 42}, '{section_hue}-{section_hue}'), '42-42');
console.log(`PASS isolated profile appearance matches ${checked} current values and rejects unsafe substitutions`);
