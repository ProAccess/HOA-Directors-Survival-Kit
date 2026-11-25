const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('(function guardBrowserUndoShortcuts()');
const end = source.indexOf('})();', start);
assert.ok(start >= 0 && end > start);
const handlers = {};
let clock = 0;
const notifications = [];
const historyScope = {};
vm.runInNewContext(source.slice(start, end + 5), {
    globalThis: historyScope,
    Date: {now: () => clock},
    InputEvent: class {
        constructor(type, options) { Object.assign(this, {type}, options); }
    },
    document: {
        addEventListener(type, callback) { handlers[type] = callback; },
        execCommand() { throw new Error('Browser undo must never be invoked, even with no field history.'); },
    },
});
function field(value) {
    return {
        value, selectionStart: value.length, selectionEnd: value.length, selectionDirection: 'none',
        closest(selector) { return selector === '.CodeMirror' ? null : this; },
        setSelectionRange(start, end, direction) {
            this.selectionStart = start;
            this.selectionEnd = end;
            this.selectionDirection = direction;
        },
        dispatchEvent(event) {
            notifications.push(event.inputType);
            handlers[event.type]({...event, target: this});
        },
    };
}
function focus(target) { handlers.focusin({target}); }
function edit(target, value, inputType = 'insertText', delay = 100) {
    clock += delay;
    handlers.beforeinput({target, inputType});
    target.value = value;
    target.setSelectionRange(value.length, value.length, 'none');
    handlers.input({target, inputType});
}
function key(target, overrides = {}) {
    const event = {
        key: 'z', metaKey: true, ctrlKey: false, altKey: false, shiftKey: false,
        defaultPrevented: false,
        target,
        preventDefault() { this.defaultPrevented = true; },
        ...overrides,
    };
    handlers.keydown(event);
    return event.defaultPrevented;
}
for (const initial of ['Original title', 'Original subtitle', 'November 17']) {
    const target = field(initial);
    focus(target);
    edit(target, initial + 'a');
    edit(target, initial + 'ab');
    assert.equal(key(target), true);
    assert.equal(target.value, initial, 'The first undo must restore the value before the typing run.');
    assert.equal(target.selectionStart, initial.length);
    assert.equal(key(target), true, 'An exhausted undo must still consume the shortcut.');
    assert.equal(target.value, initial);
    assert.equal(key(target, {shiftKey: true}), true);
    assert.equal(target.value, initial + 'ab', 'Redo must work after undo restored the focus-time value.');
    focus(target);
    key(target);
    assert.equal(target.value, initial, 'Refocusing must preserve field history.');
    edit(target, initial + ' pasted', 'insertFromPaste');
    key(target, {key: 'y', metaKey: false, ctrlKey: true});
    assert.equal(target.value, initial + ' pasted', 'New typing must discard the prior redo branch.');
    key(target, {metaKey: false, ctrlKey: true});
    assert.equal(target.value, initial);
}
assert.ok(notifications.includes('historyUndo') && notifications.includes('historyRedo'),
    'Undo and redo must notify existing form and cover-preview input listeners.');
const first = field('First');
const second = field('Second');
focus(first);
edit(first, 'Changed first');
focus(second);
edit(second, 'Changed second');
key(first);
assert.equal(first.value, 'First');
assert.equal(second.value, 'Changed second', 'Field histories must be independent.');
second.value = 'Loaded from server';
key(second);
assert.equal(second.value, 'Loaded from server', 'Programmatic replacement must not undo into stale loaded data.');
focus(first);
edit(first, 'Paste', 'insertFromPaste');
edit(first, 'Cut', 'deleteByCut');
key(first);
assert.equal(first.value, 'Paste', 'Paste and cut must be separate undo steps.');
key(first);
assert.equal(first.value, 'First');
edit(first, 'Paused');
edit(first, 'Paused edit', 'insertText', 1500);
key(first);
assert.equal(first.value, 'Paused', 'A typing pause must start a separate undo step.');
first.readOnly = true;
key(first);
assert.equal(first.value, 'Paused', 'Undo must not modify read-only fields.');
first.readOnly = false;
assert.equal(key(first, {defaultPrevented: true}), true);
assert.equal(first.value, 'Paused', 'CodeMirror and Cover Builder retain their own handled shortcuts.');
for (const options of [{key: 's'}, {altKey: true}, {metaKey: false, ctrlKey: false}, {isComposing: true}]) {
    assert.equal(key(first, options), false);
}
assert.equal(key({}), true, 'Undo outside fields must not reach browser tab history.');
const bounded = field('0');
focus(bounded);
for (let i = 1; i <= 60; i++) edit(bounded, String(i), 'insertFromPaste');
for (let i = 0; i < 60; i++) key(bounded);
assert.equal(bounded.value, '10', 'Each field must retain at most 50 undo steps.');
const number = field('1');
number.selectionStart = null;
number.selectionEnd = null;
number.setSelectionRange = () => { throw new Error('Number inputs do not support caret positioning.'); };
focus(number);
handlers.beforeinput({target: number});
number.value = '2';
handlers.input({target: number, inputType: 'insertText'});
key(number);
assert.equal(number.value, '1');
historyScope.HOAPlainFieldHistory.reset(number);
number.value = '3';
handlers.input({target: number, inputType: 'insertText'});
assert.equal(historyScope.HOAPlainFieldHistory.restore(number, false), true,
    'A reset seeds the pre-edit value even when number inputs omit beforeinput.');
assert.equal(number.value, '1');
assert.equal(historyScope.HOAPlainFieldHistory.canRedo(number), true);
assert.equal(historyScope.HOAPlainFieldHistory.restore(number, true), true);
assert.equal(number.value, '3');
historyScope.HOAPlainFieldHistory.reset(number);
assert.equal(historyScope.HOAPlainFieldHistory.canRedo(number), false);
assert.equal(historyScope.HOAPlainFieldHistory.restore(number, false), false,
    'Applied field edits clear typing history and report exhaustion.');
const codeMirror = field('Editor text');
codeMirror.closest = selector => selector === '.CodeMirror' ? {} : codeMirror;
focus(codeMirror);
edit(codeMirror, 'Editor text changed');
codeMirror.closest = selector => selector === '.CodeMirror' ? null : codeMirror;
key(codeMirror);
assert.equal(codeMirror.value, 'Editor text changed', 'CodeMirror must not acquire a duplicate plain-field undo history.');
console.log('PASS first undo, exhausted-history safety, redo, typing groups, refocus, independent fields, input notifications and bounded history');
