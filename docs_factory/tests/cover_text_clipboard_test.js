const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const listeners = new Map();
const svgNode = () => ({
    attributes: {}, children: [],
    setAttribute(name, value) { this.attributes[name] = String(value); },
    getAttribute(name) { return this.attributes[name] ?? null; },
    appendChild(child) { this.children.push(child); }
});
const context = vm.createContext({
    console, URL, setTimeout, clearTimeout,
    document: {
        createElement: () => ({ getContext: () => ({
            font: '',
            measureText(text) {
                const size = Number(this.font.match(/([\d.e+-]+)px/)[1]);
                return { width: text.length * size * 0.6, actualBoundingBoxAscent: size * 0.7,
                    actualBoundingBoxDescent: size * 0.2 };
            }
        }) }),
        createElementNS: () => svgNode()
    },
    addEventListener(type, handler) {
        if (!listeners.has(type)) listeners.set(type, new Set());
        listeners.get(type).add(handler);
    },
    removeEventListener(type, handler) { listeners.get(type)?.delete(handler); },
    canonicalizeFontFamilyForSvg: value => value,
    getElementValue(id) { return id === 'modal_yamlAuthorPreview' ? 'Destination Author' : ''; },
    fullYamlObjectForModal: {},
    alert(message) { throw new Error(message); }
});
context.window = context;
const root = path.join(__dirname, '../..');
for (const file of ['js/cover-editor.js', 'js/cover-editor-actions.js']) {
    vm.runInContext(fs.readFileSync(path.join(root, file), 'utf8'), context);
}
const makeRoot = () => ({
    id: 'editor',
    parentNode: null,
    querySelectorAll: () => [],
    contains(target) { return target === this || target.parentNode === this; }
});
const bindEditor = () => {
    const editor = new context.HOACoverEditor();
    editor.actions = context.HOACreateCoverEditorActions(editor);
    editor.bind(makeRoot());
    editor.actions.attachCoverUndoListeners();
    return editor;
};
const clipboard = {
    data: '',
    setData(type, value) { assert.equal(type, 'text/plain'); this.data = value; },
    getData(type) { assert.equal(type, 'text/plain'); return this.data; }
};
const event = (editor, target = editor.root) => ({
    target, clipboardData: clipboard,
    preventDefault() { this.prevented = true; },
    stopPropagation() {}
});
const dispatch = async (type, evt) => {
    for (const listener of listeners.get(type) || []) await listener(evt);
};

(async () => {
    const source = bindEditor();
    source.state.elements = [{
        id: 'byline-accent-dark', displayId: 'Byline-accent-dark', type: 'text', field: 'byline',
        text: 'Source Author', originalText: 'Source Author', textOverride: true,
        x: 25, y: 30, width: 200, height: 35, font: { family: 'Georgia', size: 15 },
        color: '#336699', z: 2, visible: true
    }];
    source.state.selectedIds = [source.state.elements[0].id];
    const copied = event(source);
    await dispatch('copy', copied);
    assert.ok(copied.prevented, 'copy handles the selected text element');
    assert.ok(!clipboard.data.includes('Source Author'), 'system clipboard does not expose publication text');
    source.reset();
    source.unbind();

    const destination = bindEditor();
    destination.state.background = { width: 600, height: 800, svgDoc: { querySelectorAll: () => [] } };
    destination.state.elements = [{
        id: 'byline-accent-dark', displayId: 'Byline-accent-dark', type: 'text',
        text: 'Existing', z: 4
    }];
    const pasted = event(destination);
    await dispatch('paste', pasted);
    assert.ok(pasted.prevented, 'paste handles the copied element');
    assert.equal(destination.state.elements.length, 2);
    const result = destination.state.elements[0];
    assert.equal(result.displayId, 'Byline-2-accent-dark', 'duplicate names retain their field and color rules');
    assert.equal(result.field, 'byline');
    assert.equal(result.text, 'Destination Author', 'the destination publication supplies the byline');
    assert.equal(result.templatePlaceholder, 'Byline');
    assert.equal(result.textOverride, false);
    assert.deepEqual(JSON.parse(JSON.stringify(result.font)), { family: 'Georgia', size: 15 });
    assert.equal(result.x, 25);
    assert.equal(result.z, 5);
    assert.equal(destination.state.elements[1].text, 'Existing', 'other destination elements are untouched');
    const savedText = destination.actions.createCoverTextSvgElement(result);
    assert.equal(savedText.attributes.id, 'Byline-2-accent-dark');
    assert.equal(savedText.attributes['data-cover-template-placeholder'], 'Byline',
        'the saved SVG retains the destination byline binding');
    assert.equal(savedText.attributes['data-text-override'], undefined);
    assert.ok(destination.state.dirty);
    assert.equal(destination.history.length, 2, 'paste is one undoable operation');
    destination.restoreState(0, elements => elements);
    assert.equal(destination.state.elements.length, 1, 'undo removes the pasted element');
    destination.restoreState(1, elements => elements);
    assert.equal(destination.state.elements[0].text, 'Destination Author');
    context.getElementValue = id => id === 'modal_yamlAuthorPreview' ? 'Updated Destination' : '';
    delete destination.state.elements[0].field;
    await destination.actions.applyCoverTextFromDialog();
    assert.equal(destination.state.elements[0].text, 'Updated Destination',
        'the saved name continues following destination properties without in-memory field metadata');
    await dispatch('paste', event(destination));
    assert.equal(destination.state.elements[0].displayId, 'Byline-3-accent-dark',
        'repeated pastes keep names unique without breaking the field name');

    const input = {
        parentNode: destination.root,
        closest(selector) { return selector.includes('input') ? this : null; }
    };
    const inputPaste = event(destination, input);
    await dispatch('paste', inputPaste);
    assert.equal(inputPaste.prevented, undefined, 'paste into a text field remains native');
    clipboard.data = 'ordinary clipboard text';
    const ordinaryPaste = event(destination);
    await dispatch('paste', ordinaryPaste);
    assert.equal(ordinaryPaste.prevented, undefined, 'unrelated clipboard content remains native');
    source.dispose();
    destination.dispose();
    console.log('PASS cross-cover text copy, destination binding, naming, undo, and native paste');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
