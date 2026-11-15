const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('                        applyDisableRules: function()');
const end = source.indexOf('                        process_smart_select:', start);
assert.ok(start >= 0 && end > start);
const context = vm.createContext({CSS: {escape: value => value}, Logger: {debug() {}}});
vm.runInContext('var methods = {' + source.slice(start, end) + '};', context);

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
            $root: {$el: {querySelector(selector) {
                const match = /^\[name="([^"]+)"\]$/.exec(selector);
                assert.ok(match);
                return nodes.get(match[1]) || null;
            }}},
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
console.log('PASS disable rules scope targets to their form and preserve rule behavior');
