const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadProfileInput = require('./profile_input_component_fixture');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const rootStart = source.indexOf('                        evaluateProfileDisableCondition(component, rule, disableRules)');
const rootEnd = source.indexOf('                        // Complete EMPTY profile fields', rootStart);
assert.ok(rootStart >= 0 && rootEnd > rootStart);
const logged = [];
const context = vm.createContext({CSS: {escape: value => value}, Logger: {debug: message => logged.push(message)}});
context.methods = loadProfileInput(context).methods;
vm.runInContext('var rootMethods = {' + source.slice(rootStart, rootEnd) + '};', context);
const logStart = source.indexOf('                        logProfileDebug(message)');
assert.ok(logStart >= 0 && rootStart > logStart);
vm.runInContext('var loggerRoot = {' + source.slice(logStart, rootStart) + '};', context);
context.loggerRoot.logProfileDebug('live diagnostic');
assert.deepEqual(logged, ['live diagnostic']);

function form() {
    const nodes = new Map();
    for (const key of ['target', 'other']) {
        nodes.set('input_' + key, {
            disabled: false,
            setAttribute(name) { assert.equal(name, 'disabled'); this.disabled = true; },
            removeAttribute(name) { assert.equal(name, 'disabled'); this.disabled = false; }
        });
    }
    return {
        nodes,
        component: {
            $root: {
                profileControlName: name => 'input_' + name,
                evaluateProfileDisableCondition: context.rootMethods.evaluateProfileDisableCondition,
                logProfileDebug: context.loggerRoot.logProfileDebug,
                $el: {querySelector(selector) {
                    const match = /^\[name="([^"]+)"\]$/.exec(selector);
                    assert.ok(match);
                    return nodes.get(match[1]) || null;
                }}
            },
            fld: {value: 'yes', disable: [
                {condition: 'this.fld.value === "yes"', targets: ['target', 'absent']},
                {condition: 'this.fld.value === "no"', targets: ['other']}
            ]}
        }
    };
}
const first = form();
const second = form();
context.methods.applyDisableRules.call(first.component);
assert.equal(first.nodes.get('input_target').disabled, true);
assert.equal(first.nodes.get('input_other').disabled, false);
assert.equal(second.nodes.get('input_target').disabled, false);
first.component.fld.value = 'no';
context.methods.applyDisableRules.call(first.component);
assert.equal(first.nodes.get('input_target').disabled, false);
assert.equal(first.nodes.get('input_other').disabled, true);
assert.equal(second.nodes.get('input_other').disabled, false);
second.component.fld.disable = {condition: 'true', targets: ['target']};
context.methods.applyDisableRules.call(second.component);
assert.equal(second.nodes.get('input_target').disabled, true);
assert.equal(first.nodes.get('input_target').disabled, false);
second.component.$root.evaluateProfileDisableCondition = (component, rule, rules) => {
    assert.equal(component, second.component);
    assert.equal(rule, rules[0]);
    return false;
};
context.methods.applyDisableRules.call(second.component);
assert.equal(second.nodes.get('input_target').disabled, false, 'A root supplies its own evaluation policy.');
second.component.$root.evaluateProfileDisableCondition = () => { throw new Error('Unsupported draft condition'); };
assert.throws(() => context.methods.applyDisableRules.call(second.component), /Unsupported draft condition/);
assert.equal(second.nodes.get('input_target').disabled, false, 'A failed condition must not toggle the target.');
second.component.$root.profileControlName = name => 'draft_' + name;
const draftTarget = {disabled: false, setAttribute() { this.disabled = true; }, removeAttribute() { this.disabled = false; }};
second.nodes.set('draft_target', draftTarget);
second.component.$root.evaluateProfileDisableCondition = () => true;
second.component.fld.disable = {condition: 'true', targets: ['target']};
context.methods.applyDisableRules.call(second.component);
assert.equal(draftTarget.disabled, true, 'Disable lookups use the root control-name policy.');
assert.equal(second.nodes.get('input_target').disabled, false);
const component = {fld: {value: 'self-managed'}};
const rules = [{condition: '{!!this.fld.value.includes("self")}'}];
assert.equal(context.rootMethods.evaluateProfileDisableCondition(component, rules[0], rules), true);
assert.equal(context.rootMethods.evaluateProfileDisableCondition(component, {condition: 'rule === disableRules[0]'}, [
    {condition: 'other'}
]), false);
assert.throws(() => context.rootMethods.evaluateProfileDisableCondition(component, {condition: 'missingIdentifier'}, []),
    error => error.name === 'ReferenceError');
console.log('PASS disable rules use root evaluation with live context and isolated failure propagation');
