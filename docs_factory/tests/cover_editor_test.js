const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const pendingTimers = new Map();
let nextTimer = 0;
const context = vm.createContext({
    setTimeout(callback) {
        const id = ++nextTimer;
        pendingTimers.set(id, callback);
        return id;
    },
    clearTimeout(id) { pendingTimers.delete(id); },
    MutationObserver: class {
        constructor(callback) { this.callback = callback; }
        observe() { this.connected = true; }
        disconnect() { this.connected = false; }
    }
});
vm.runInContext(fs.readFileSync(path.join(root, 'js/cover-editor.js'), 'utf8'), context);
const Editor = context.HOACoverEditor;
const first = new Editor();
const second = new Editor();
const copy = value => JSON.parse(JSON.stringify(value));
const normalize = elements => elements.map(element => ({ ...element, visible: element.visible !== false }));
const makeRoot = (element, id = 'editor') => ({
    id,
    parentNode: {},
    isConnected: true,
    querySelectorAll: () => [element],
    contains: target => target === element
});

assert.notEqual(first.state, second.state);
assert.notEqual(first.state.elements, second.state.elements);
assert.notEqual(first.state.selectedIds, second.state.selectedIds);
first.currentTemplate = 'first.svg';
first.savedTemplate = 'first-saved.svg';
first.templateSource = 'author';
first.state.savedSvgUrl = 'first-saved.svg';
first.state.outputPdf = 'first.pdf';
first.state.outputRasterJpgUrl = 'first.jpg';
first.state.photoHref = 'first-photo.jpg';
first.state.previewZoom = 1.75;
first.state.elements.push({ id: 'title', text: 'First side', x: 10 });
first.state.selectedIds.push('title');
first.state.aspectLocked = false;
first.drag.active = true;
first.listDrag.id = 'title';
first.colorsAdjusted = true;
first.originalSvgText = '<svg id="first"/>';
for (const name of ['assetExistenceCache', 'templateCache', 'svgCache', 'tintedSvgCache']) {
    first[name].set('first', true);
    assert.equal(second[name].size, 0, `${name} belongs to one editor`);
}
assert.equal(second.currentTemplate, '');
assert.equal(second.savedTemplate, '');
assert.equal(second.templateSource, null);
assert.equal(second.state.elements.length, 0);
assert.equal(second.state.outputPdf, '');
assert.equal(second.state.photoHref, '');
assert.equal(second.state.previewZoom, 1);
assert.equal(second.state.aspectLocked, true);
assert.equal(second.drag.active, false);
assert.equal(second.listDrag.id, null);
assert.equal(second.colorsAdjusted, false);
assert.equal(second.originalSvgText, '');
console.log('PASS independent cover state, output assets, caches, drag state, and palette flags');

first.pushHistory();
first.pushHistory();
assert.equal(first.history.length, 1, 'duplicate snapshots are not appended');
first.state.elements[0].x = 20;
first.pushHistory();
assert.equal(first.history.length, 2);
first.restoreState(0, normalize);
assert.equal(first.state.elements[0].x, 10);
assert.equal(first.state.dirty, false);
first.state.selectedIds.push('extra');
assert.deepEqual(copy(first.history[0].selectedIds), ['title'], 'restored selections do not mutate history');
first.restoreState(1, normalize);
assert.equal(first.state.elements[0].x, 20);
assert.equal(first.state.dirty, true);
assert.equal(first.state.aspectLocked, false);
assert.equal(first.currentTemplate, 'first.svg');
assert.equal(first.savedTemplate, 'first-saved.svg');
first.restoreState(0, normalize);
first.state.elements[0].x = 30;
first.pushHistory();
assert.equal(first.history.length, 2, 'editing after undo replaces redo branch');
assert.equal(first.history[1].elements[0].x, 30);
assert.equal(first.restoreState(-1, normalize), false);
assert.equal(first.restoreState(100, normalize), false);
assert.equal(second.history.length, 0);
for (let x = 31; x < 100; x++) {
    first.state.elements[0].x = x;
    first.pushHistory();
}
assert.equal(first.history.length, 50, 'history limit is unchanged');
assert.equal(first.historyIndex, 49);
first.resetHistory();
assert.equal(first.history.length, 0);
assert.equal(first.historyIndex, -1);
console.log('PASS undo/redo snapshots, selection isolation, redo branching, and 50-entry history limit');

const firstControl = { id: 'coverInputX', value: '10' };
const secondControl = { id: 'coverInputX', value: '20' };
const firstRoot = makeRoot(firstControl);
const secondRoot = makeRoot(secondControl);
first.bind(firstRoot);
second.bind(secondRoot);
assert.equal(first.element('coverInputX'), firstControl);
assert.equal(second.element('coverInputX'), secondControl, 'duplicate IDs resolve within their own editor root');
assert.equal(first.element('missing'), null);
assert.equal(first.element('editor'), firstRoot);
assert.throws(() => first.bind(null), /DOM root/);
console.log('PASS instance-scoped controls with duplicate IDs and invalid-root reporting');

let firstUpdates = 0;
let secondUpdates = 0;
first.scheduleAccentUpdate(() => firstUpdates++, 120);
first.scheduleAccentUpdate(() => firstUpdates += 2, 120);
second.scheduleAccentUpdate(() => secondUpdates++, 120);
assert.equal(pendingTimers.size, 2, 'debouncing one editor does not cancel another');
const callbacks = [...pendingTimers.values()];
pendingTimers.clear();
callbacks.forEach(callback => callback());
assert.equal(firstUpdates, 2);
assert.equal(secondUpdates, 1);
assert.equal(first.accentApplyTimer, null);
assert.equal(second.accentApplyTimer, null);

const listeners = new Set();
const eventTarget = {
    addEventListener(type, handler) { listeners.add(handler); },
    removeEventListener(type, handler) { listeners.delete(handler); }
};
const handler = () => {};
first.listen(eventTarget, 'keydown', handler, true);
assert.equal(listeners.size, 1);
first.scheduleAccentUpdate(() => firstUpdates++, 120);
const observer = first.observer;
firstRoot.isConnected = false;
observer.callback();
assert.equal(listeners.size, 0, 'removing the editor releases its listeners');
assert.equal(pendingTimers.size, 0, 'removing the editor cancels pending accent work');
assert.equal(first.root, null);
assert.equal(observer.connected, false);
assert.equal(second.root, secondRoot, 'closing one editor does not unbind another');
first.bind(makeRoot(firstControl));
const reboundRoot = first.root;
observer.callback();
assert.equal(first.root, reboundRoot, 'a stale removal notification cannot unbind a newer dialog');
first.state.elements.push({ id: 'discard' });
first.dispose();
assert.equal(first.root, null);
assert.equal(first.state.elements.length, 0);
assert.equal(first.state.outputPdf, '');
assert.equal(first.currentTemplate, '');
assert.equal(first.state.previewZoom, 1);
assert.equal(first.state.dirty, false);
assert.equal(first.drag.active, false);
assert.equal(first.assetExistenceCache.size, 0);
assert.equal(first.originalSvgText, '');
console.log('PASS per-instance debounce, close cleanup, disposal, and reset defaults');

const publishing = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const section = (start, end) => {
    const from = publishing.indexOf(start);
    const to = publishing.indexOf(end, from);
    assert.ok(from > 0 && to > from);
    return publishing.slice(from, to);
};
const integration = vm.createContext({
    publicationCoverEditor: second,
    navigator: { platform: 'MacIntel' },
    normalizeCoverElements: normalize,
    renderCoverElementList() {},
    renderCoverOverlay() {},
    updateCoverColorModeUI() {},
    updateAspectLockUI() {},
    handleCoverDeleteClick: (_event, id) => { integration.deletedId = id; }
});
vm.runInContext(section('function resetCoverHistory(', 'function attachCoverUndoListeners('), integration);
vm.runInContext(section('function handleCoverEditorKeydown(', 'function normalizeCoverElements('), integration);
second.state.elements = [{ id: 'second-title', x: 1 }];
second.state.selectedIds = ['second-title'];
integration.pushCoverHistory();
second.state.elements[0].x = 2;
integration.pushCoverHistory();
const keyEvent = (key, target = secondControl) => ({
    key, target, metaKey: true,
    preventDefault() { this.prevented = true; },
    stopPropagation() {},
    stopImmediatePropagation() {}
});
integration.handleCoverEditorKeydown(keyEvent('z'));
assert.equal(second.state.elements[0].x, 1, 'existing keyboard adapter undoes within the bound editor');
integration.handleCoverEditorKeydown(keyEvent('y'));
assert.equal(second.state.elements[0].x, 2, 'existing keyboard adapter redoes');
const input = { tagName: 'INPUT' };
secondRoot.contains = target => target === input || target === secondControl;
const textDelete = keyEvent('Delete', input);
integration.handleCoverEditorKeydown(textDelete);
assert.equal(textDelete.prevented, undefined, 'text editing retains its Delete key');
integration.handleCoverEditorKeydown(keyEvent('Delete', { tagName: 'DIV' }));
assert.equal(integration.deletedId, undefined, 'another dialog cannot delete this editor selection');
integration.handleCoverEditorKeydown(keyEvent('Delete'));
assert.equal(integration.deletedId, 'second-title');
const save = keyEvent('s');
integration.handleCoverEditorKeydown(save);
assert.equal(save.prevented, true, 'browser Save remains suppressed in the editor');
assert.ok(!/window\._cover(?:GlobalKeyHandler|KeyListener|KeyDocListener)/.test(publishing),
    'legacy permanent keyboard handlers are removed');
assert.ok(!/\b(?:let|const)\s+(?:coverBuilderState|currentCoverTemplate|coverHistory|coverDragState)\b/.test(publishing),
    'legacy mutable editor globals are not reintroduced');
console.log('PASS single-cover adapters, scoped keyboard shortcuts, text-input protection, and global-state removal');
