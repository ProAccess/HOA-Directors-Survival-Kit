const assert = require('node:assert/strict');
const vm = require('node:vm');
const loadProfileInput = require('./profile_input_component_fixture');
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
const component = loadProfileInput(context);
context.methods = component.methods;
context.lifecycle = component;
assert.match(component.template, /ref="comboInput"\s+:id="\$root\.profileControlId\(fldname\)"/);

function fixture(left, container = context.document.body) {
    const component = {
        ...context.methods,
        fldname: 'shared',
        fld: {value: 'initial'},
        $root: {getProfileComboPortalContainer: () => container},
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
const dialogPanels = [];
const dialog = {appendChild(panel) { dialogPanels.push(panel); }};
const inside = fixture(500, dialog);
inside.onComboFocus();
assert.equal(dialogPanels.length, 1, 'Preview portal must use the root-supplied container.');
assert.equal(dialogPanels[0].style.left, '500px');
context.lifecycle.beforeDestroy.call(inside);
assert.equal(dialogPanels[0].removed, true);
console.log('PASS smart-select portals use their own inputs and clean up pending blur work');
