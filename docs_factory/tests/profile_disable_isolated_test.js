const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadProfileInput = require('./profile_input_component_fixture');

const root = path.join(__dirname, '../..');
const page = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const definition = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const context = vm.createContext({window: {mutated: false}, CSS: {escape: value => value}});
vm.runInContext(fs.readFileSync(path.join(root, 'js/profile-disable-rules.js'), 'utf8'), context);
const isolated = context.window.HOAProfileDisableRules.evaluateIsolated;
const start = page.indexOf('                        evaluateProfileDisableCondition(component, rule, disableRules)');
const end = page.indexOf('                        // Complete EMPTY profile fields', start);
assert.ok(start >= 0 && end > start);
vm.runInContext('var live = {' + page.slice(start, end) + '};', context);
const conditions = new Set();
for (const section of Object.values(definition)) {
    for (const field of Object.values(section)) {
        if (!field || typeof field !== 'object' || !field.disable) continue;
        const rules = Array.isArray(field.disable) ? field.disable : [field.disable];
        for (const rule of rules) conditions.add(rule.condition);
    }
}
assert.equal(conditions.size, 3, 'Check every distinct condition in the current definition.');
for (const condition of conditions) {
    const rule = {condition};
    for (const value of ['', 'HOMEOWNERS', 'Homeowners Association', 'self-managed', 'SELF', 'other', ['self']]) {
        const component = {fld: {value}};
        assert.equal(isolated(component, rule), context.live.evaluateProfileDisableCondition(component, rule, [rule]),
            `${condition} with ${JSON.stringify(value)}`);
    }
}
for (const value of [null, 0, true, undefined]) {
    for (const condition of [...conditions].filter(c => c.includes('String('))) {
        const rule = {condition}, component = {fld: {value}};
        assert.equal(isolated(component, rule), context.live.evaluateProfileDisableCondition(component, rule, [rule]));
    }
    assert.throws(() => isolated({fld: {value}}, {condition: '{!!this.fld.value.includes("self")}'}),
        /requires a string or array/);
}
for (const condition of ['true', '{window.mutated=true}', '{this.fld.value.includes("self")}',
    '{!!this.fld.value.includes("self")};window.mutated=true', null]) {
    assert.throws(() => isolated({fld: {value: 'self'}}, {condition}), /Unsupported profile disable condition/);
}
assert.equal(context.window.mutated, false);
context.field = loadProfileInput(context).methods;
function fixture(value) {
    const logs = [];
    const node = {
        disabled: false,
        setAttribute() { this.disabled = true; },
        removeAttribute() { this.disabled = false; }
    };
    const component = {
        fld: {value, disable: {condition: '{!!this.fld.value.includes("self")}', targets: ['target']}},
        $root: {
            profileControlName: name => 'draft_' + name,
            evaluateProfileDisableCondition: isolated,
            logProfileDebug: message => logs.push(message),
            $el: {querySelector: selector => selector === '[name="draft_target"]' ? node : null}
        }
    };
    return {component, node, logs};
}
const first = fixture('self-managed'), second = fixture('external');
context.field.applyDisableRules.call(first.component);
assert.equal(first.node.disabled, true);
assert.equal(second.node.disabled, false);
assert.deepEqual(first.logs, ['Disabled: target']);
assert.deepEqual(second.logs, []);
first.component.fld.value = 'external';
context.field.applyDisableRules.call(first.component);
assert.equal(first.node.disabled, false);
assert.deepEqual(first.logs, ['Disabled: target', 'Enabled: target']);
first.component.fld.disable.condition = '{window.mutated=true}';
assert.throws(() => context.field.applyDisableRules.call(first.component), /Unsupported profile disable condition/);
assert.equal(first.node.disabled, false);
assert.equal(context.window.mutated, false);
console.log('PASS isolated disable rules match current conditions and reject unsupported expressions');
