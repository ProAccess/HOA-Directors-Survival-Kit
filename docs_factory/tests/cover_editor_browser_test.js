// Run in a signed-in application page with Publication Properties open; no files are saved.
async function runCoverEditorInstanceTests() {
    const source = publicationCoverEditor.element('modal_coverBuilder');
    if (!source) throw new Error('Open Publication Properties before running the editor instance checks.');
    const original = JSON.stringify(publicationCoverEditor.state.elements);
    const fixture = document.createElement('div');
    fixture.style.cssText = 'position:fixed;inset:0;z-index:99999;background:white;overflow:auto;display:flex;gap:12px;';
    const editors = [];
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    try {
        document.body.append(fixture);
        for (const [index, color] of ['#336699', '#996633'].entries()) {
            const root = document.createElement('section');
            root.style.cssText = 'width:48%;min-width:400px;';
            root.append(source.cloneNode(true));
            fixture.append(root);
            const editor = new HOACoverEditor();
            editor.actions = HOACreateCoverEditorActions(editor);
            editor.bind(root);
            editors.push(editor);
            editor.state.background = {
                width: 600, height: 800,
                dataUrl: 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="800"><rect width="600" height="800" fill="white"/></svg>')
            };
            editor.state.elements = [{
                id: 'same-shape', type: 'shape', shape: 'rect', x: 30 + index * 100, y: 50,
                width: 100, height: 150, fill: color, color, visible: true, z: 1
            }];
            editor.state.selectedIds = ['same-shape'];
            editor.state.selectedId = 'same-shape';
            editor.actions.renderCoverElementList();
            editor.actions.renderCoverOverlay(editor.state.background);
            editor.actions.attachCoverUndoListeners();
        }
        const [front, back] = editors;
        check(front.element('coverBuilderOverlaySvg') !== back.element('coverBuilderOverlaySvg'), 'SVG roots must be independent');
        check(front.element('coverInputX') !== back.element('coverInputX'), 'Duplicate IDs must remain scoped');
        check(front.element('coverBuilderOverlaySvg').innerHTML.includes('#336699'), 'Front artwork must render');
        check(back.element('coverBuilderOverlaySvg').innerHTML.includes('#996633'), 'Back artwork must render');
        const backBefore = JSON.stringify(back.state.elements);
        const input = front.element('coverInputX');
        input.value = '45';
        input.dispatchEvent(new Event('change', { bubbles: true }));
        check(front.state.elements[0].x === 45, 'Front input must edit front');
        check(JSON.stringify(back.state.elements) === backBefore, 'Front input must not edit back');
        const backInput = back.element('coverInputX');
        backInput.value = '160';
        backInput.dispatchEvent(new Event('change', { bubbles: true }));
        check(back.state.elements[0].x === 160, 'Back input must edit back');
        check(front.state.elements[0].x === 45, 'Back input must not edit front');
        front.element('coverBuilderPreview').dispatchEvent(new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, bubbles: true
        }));
        check(front.state.elements[0].x === 30, 'Front keyboard undo must use front history');
        check(back.state.elements[0].x === 160, 'Front keyboard undo must not change back');
        front.element('coverBuilderPreview').dispatchEvent(new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, shiftKey: true, bubbles: true
        }));
        check(front.state.elements[0].x === 45, 'Front redo must restore front edit');
        back.root.querySelector('[aria-label="Zoom in"]').click();
        check(back.element('coverPreviewZoomLabel').textContent === '110%', 'Back zoom button must use back state');
        check(front.element('coverPreviewZoomLabel').textContent === '100%', 'Back zoom must not change front');
        front.root.remove();
        await new Promise(resolve => setTimeout(resolve, 0));
        check(front.root === null && front.listeners.length === 0, 'Removing front must release its listeners');
        check(back.root.isConnected && back.listeners.length > 0, 'Removing front must not close back');
        check(JSON.stringify(publicationCoverEditor.state.elements) === original, 'The real publication must remain unchanged');
        return `${checks} rendered editor-instance checks passed.`;
    } finally {
        editors.forEach(editor => editor.dispose());
        fixture.remove();
    }
}
