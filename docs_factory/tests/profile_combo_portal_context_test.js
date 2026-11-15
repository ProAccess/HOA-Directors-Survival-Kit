const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
function extract(start, end) {
    const first = source.indexOf(start);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first, start);
    return source.slice(first, last);
}
let nextTimer = 0;
const timers = new Map();
const panels = [];
const context = vm.createContext({
    setTimeout(callback, delay) {
        assert.equal(delay, 180);
        const id = ++nextTimer;
        timers.set(id, callback);
        return id;
    },
    clearTimeout(id) { timers.delete(id); },
    document: {
        createElement() {
            return {
                style: {},
                setAttribute(name, value) { this[name] = value; },
                remove() { this.removed = true; }
            };
        },
        body: {appendChild(panel) { panels.push(panel); }}
    }
});
vm.runInContext('var methods = {' + extract('                        comboFilteredOpts: function()',
    '                        /*                         clean_input:') + '};', context);
vm.runInContext('var lifecycle = {' + extract('                    beforeDestroy: function()',
    '                    template: `<div v-if="fld.type') + '};', context);
assert.match(source, /ref="comboInput"\s+:id="\$root\.profileControlId\(fldname\)"/);

function fixture(left) {
    const component = {
        ...context.methods,
        fldname: 'shared',
        fld: {value: 'initial'},
        $refs: {comboInput: {getBoundingClientRect: () => ({bottom: 20, left, width: 120})}},
        _comboRefreshPortal() {},
        process_smart_select() { this.processed++; },
        processed: 0
    };
    return component;
}
const first = fixture(10);
const second = fixture(300);
first.onComboFocus();
second.onComboFocus();
assert.equal(panels[0].style.left, '10px');
assert.equal(panels[1].style.left, '300px');
assert.equal(panels[0]['data-combo-portal'], 'shared');
first.comboFilter = 'draft';
first.comboDirty = true;
first.onComboBlur();
assert.equal(timers.size, 1);
first.onComboFocus();
assert.equal(timers.size, 0, 'Refocusing cancels the pending blur.');
assert.equal(first.processed, 0);
assert.equal(panels[0].removed, true);
assert.equal(panels[1].removed, undefined);
first.comboFilter = 'changed';
first.comboDirty = true;
first.onComboBlur();
context.lifecycle.beforeDestroy.call(first);
assert.equal(timers.size, 0, 'Destroying the component cancels pending blur processing.');
assert.equal(first.processed, 0);
assert.equal(first.fld.value, 'initial');
assert.equal(panels[2].removed, true);
assert.equal(panels[1].removed, undefined, 'Destroying one component leaves the other portal intact.');
second.comboFilter = 'chosen';
second.comboDirty = true;
second.onComboBlur();
const callback = timers.values().next().value;
timers.clear();
callback();
assert.equal(second.fld.value, 'chosen');
assert.equal(second.processed, 1);
assert.equal(second._comboBlurTimer, null);
assert.equal(panels[1].removed, true);
console.log('PASS smart-select portals use their own inputs and clean up pending blur work');
