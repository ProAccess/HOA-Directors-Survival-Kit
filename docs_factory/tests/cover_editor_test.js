const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const pendingTimers = new Map();
let nextTimer = 0;
const context = vm.createContext({
    hoaRequestUrl: value => value,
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
{
    // Every assignment to state.dirty (and every reset) reaches the listener, so Save buttons follow loads and saves.
    const watched = new Editor();
    const seen = [];
    watched.onStateChanged = editor => seen.push(editor.state.dirty);
    watched.state.dirty = 1;
    watched.state.dirty = false;
    watched.state.dirty = false;
    const stale = watched.state;
    watched.reset();
    stale.dirty = true;
    watched.pushHistory();
    assert.deepEqual(seen, [true, false, false, false, true], 'dirty assignments notify; a replaced state does not');
    assert.equal(JSON.parse(JSON.stringify(watched.state)).dirty, true, 'dirty still serializes with the state');
    watched.onStateChanged = () => { throw new Error('listener failure'); };
    const warnings = [];
    const savedConsole = context.console;
    context.console = { warn: () => warnings.push('warned') };
    watched.state.dirty = false;
    context.console = savedConsole;
    assert.equal(watched.state.dirty, false, 'a failing listener does not block editing');
    assert.deepEqual(warnings, ['warned'], 'a failing listener is reported');
}
{
    const revoked = [];
    context.URL = { revokeObjectURL: url => revoked.push(url) };
    const editor = new Editor();
    editor.previewObjectUrls.add('blob:preview');
    editor.reset();
    assert.deepEqual(revoked, ['blob:preview'], 'rebuilt preview URLs are released when the editor resets');
    assert.equal(editor.previewObjectUrls.size, 0);
}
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
firstControl.parentNode = firstRoot;
secondControl.parentNode = secondRoot;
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
{
    const editor = new Editor();
    const callbacks = [];
    const saveContext = vm.createContext({
        publicationCoverEditor: editor,
        elementsSnapshot: [{ id: 'title', type: 'text', text: 'Saved title', width: 100, height: 20 }],
        normalizeCoverElements: normalize,
        renderCoverElementList() {},
        renderCoverOverlay() {},
        setTimeout: callback => callbacks.push(callback)
    });
    vm.runInContext(publishing.slice(publishing.indexOf('            // Restore element visibility/state from snapshot'),
        publishing.indexOf('            // Update proof with latest composed PNG')), saveContext);
    // The saved SVG importer supplies metadata absent from the pre-save snapshot.
    editor.state.elements[0].svgId = 'title';
    editor.markDesignSaved('document');
    callbacks.forEach(callback => callback());
    assert.equal(editor.designSignature(), editor.savedDesigns.document,
        'late pre-save snapshots cannot invalidate a successful cover save');
    editor.state.elements[0].text = 'A new edit';
    callbacks.forEach(callback => callback());
    assert.equal(editor.state.elements[0].text, 'A new edit', 'save completion cannot overwrite later edits');
    assert.notEqual(editor.designSignature(), editor.savedDesigns.document, 'real edits still require saving');
    console.log('PASS completed cover saves remain clean without delayed snapshot overwrites');
}
const actionSource = fs.readFileSync(path.join(root, 'js/cover-editor-actions.js'), 'utf8');
const actionFunction = name => {
    const from = actionSource.indexOf(`function ${name}(`);
    const lineStart = actionSource.lastIndexOf('\n', from) + 1;
    const indentation = actionSource.slice(lineStart, from).match(/^ */)[0];
    const to = actionSource.indexOf(`\n${indentation}}`, from);
    assert.ok(from > 0 && to > from);
    return actionSource.slice(from, to + indentation.length + 2);
};
{
    const makeNode = () => ({
        attributes: {}, children: [],
        setAttribute(name, value) { this.attributes[name] = String(value); },
        appendChild(node) { this.children.push(node); }
    });
    const textContext = vm.createContext({
        document: {
            createElement: () => ({ getContext: () => ({ measureText: text => ({ width: text.length * 10 }) }) }),
            createElementNS: makeNode
        },
        canonicalizeFontFamilyForSvg: value => value,
        coverMeasurementFamily: el => el.font?.family || 'sans-serif',
        coverDisplayText: element => element.text,
        coverTemplatePlaceholder: () => null,
        writeCoverColorMetadata() {}, console
    });
    vm.runInContext(actionFunction('createCoverTextSvgElement'), textContext);
    for (const align of ['left', 'center', 'right']) {
        const text = textContext.createCoverTextSvgElement({
            id: 'title', x: 30, y: 100, width: 550, height: 100, align,
            text: 'Redwood Acres\nShort', font: { size: 50, family: 'serif' }
        });
        const lines = new Map();
        for (const span of text.children) {
            const y = span.attributes.y;
            if (!lines.has(y)) lines.set(y, []);
            lines.get(y).push(span);
        }
        for (const [index, spans] of Array.from(lines.values()).entries()) {
            const width = ['Redwood Acres', 'Short'][index].length * 10;
            const expected = align === 'center' ? 305 - width / 2 : align === 'right' ? 580 - width : 30;
            assert.equal(Number(spans[0].attributes.x), expected, 'every line has an explicit aligned start position');
            assert.ok(spans.every(span => span.attributes['text-anchor'] === 'start'),
                'PDF renderer does not recalculate line alignment');
        }
        assert.equal(text.attributes['data-align'], align, 'saved SVG preserves editor alignment for reload');
    }
    console.log('PASS explicit left, center, and right line positions preserve alignment metadata');
}

{
    const warnings = [];
    const canvas = {
        font: '',
        measureText(text) {
            const size = Number(this.font.match(/([\d.e+-]+)px/)[1]);
            return { width: text.length * size * .6, actualBoundingBoxAscent: size * .7,
                actualBoundingBoxDescent: size * .2 };
        }
    };
    const context = vm.createContext({
        document: {
            createElement: () => ({ getContext: () => canvas }),
            createElementNS: () => ({
                attributes: {}, children: [],
                setAttribute(key, value) { this.attributes[key] = String(value); },
                getAttribute(key) { return this.attributes[key] ?? null; },
                appendChild(child) { this.children.push(child); }
            })
        },
        canonicalizeFontFamilyForSvg: value => value,
        coverMeasurementFamily: el => el.font?.family || 'sans-serif',
        coverDisplayText: el => el.text,
        coverTemplatePlaceholder: () => 'Title',
        writeCoverColorMetadata() {},
        global: { HOA_COVER_SANDWICH_STYLE: JSON.parse(fs.readFileSync(
            path.join(root, 'docs_factory/gendocs/lua_filters/makeup_styles/markdown_styles.json'), 'utf8')).sandwich },
        console: { warn: (...args) => warnings.push(args) }
    });
    for (const name of ['cleanCoverArtworkName', 'parseCoverColorName', 'coverFieldKey',
        'setCoverElementColorRule', 'createCoverTextSvgElement', 'createCoverSandwichRules']) {
        vm.runInContext(actionFunction(name), context);
    }
    for (const mode of ['wrap', 'shrink', 'line', 'grow', 'sandwich']) {
        for (const name of [`Title-2-accent-dark-fit-${mode}`, `Title-2-fit-${mode}-accent-dark`]) {
            const parsed = context.parseCoverColorName(name);
            assert.equal(parsed.base, 'Title-2');
            assert.equal(parsed.fit, mode);
            assert.equal(parsed.rules.fill, 'accent-dark');
            assert.equal(context.coverFieldKey(name), 'title');
        }
    }
    assert.throws(() => context.parseCoverColorName('Title-fit-line-accent-dark-fit-grow'), /Conflicting/);
    assert.throws(() => context.parseCoverColorName('Title-fit-width'), /Unknown/);
    assert.throws(() => context.parseCoverColorName('Title-fit-line2'), /Unknown/);
    assert.throws(() => context.parseCoverColorName('Title-fit-'), /Unknown/);
    for (const name of ['Title-accent-dark-fit-line-baseline-fixed', 'Title-baseline-fixed-fit-line-accent-dark']) {
        const parsed = context.parseCoverColorName(name);
        assert.equal(parsed.base, 'Title');
        assert.equal(parsed.fit, 'line');
        assert.equal(parsed.baselineFixed, true);
    }
    for (const whitespace of ['_x0A_', '_x0D_', '_x09_', '\n', '\r', '\t']) {
        const parsed = context.parseCoverColorName(`Subtitle-accent-dark-fit-shrink${whitespace}`);
        assert.equal(parsed.base, 'Subtitle');
        assert.equal(parsed.fit, 'shrink', 'Illustrator invisible whitespace does not invalidate fitting');
        assert.equal(parsed.rules.fill, 'accent-dark');
    }
    const renamed = { id: 'title', displayId: 'Title-accent-dark-fit-line', type: 'text', color: '#fff', stroke: 'none' };
    context.setCoverElementColorRule(renamed, 'fill', 'hex-888888');
    assert.equal(renamed.displayId, 'Title-hex-888888-fit-line', 'recoloring preserves fitting instructions');
    const render = (fitMode, text, overrides = {}) => context.createCoverTextSvgElement({
        id: 'title', x: 10, y: 20, width: 100, height: 30, font: { size: 20, family: 'serif' },
        text, fitMode, container: { x: 10, y: 20, width: 100, height: 30 }, ...overrides
    });
    for (const mode of ['shrink', 'line', 'grow']) {
        for (const wording of ['Redwood Acres Homeowners Association', 'X'.repeat(500)]) {
            const node = render(mode, wording);
            const size = Number(node.attributes['font-size']);
            const lines = new Map();
            node.children.forEach(span => lines.set(span.attributes.y,
                (lines.get(span.attributes.y) || '') + span.textContent));
            assert.ok([...lines.values()].every(line => line.length * size * .6 <= 100 + 1e-6),
                `${mode} fits even unbroken text within width`);
            assert.ok(size * 1.2 * lines.size <= 30 + 1e-6, `${mode} fits height`);
            if (mode !== 'grow') assert.ok(size <= 20, `${mode} never enlarges`);
            if (mode !== 'shrink') assert.equal(lines.size, 1, `${mode} never wraps`);
            assert.equal(node.attributes['data-font-size'], '20', 'fitting retains the design font size');
            assert.equal(node.attributes['data-fit-mode'], mode);
        }
    }
    assert.equal(Number(render('line', 'Short').attributes['font-size']), 20);
    assert.equal(Number(render('grow', 'Short').attributes['font-size']), 25, 'growth is bounded by height');
    for (const align of ['left', 'center', 'right']) {
        const el = { id: 'title', x: 10, y: 20, width: 100, height: 30, text: 'Short',
            color: '#123456', opacity: .5, font: { size: 20, family: 'serif' }, align,
            fitMode: 'sandwich', container: { x: 10, y: 20, width: 100, height: 30 } };
        const text = context.createCoverTextSvgElement(el);
        const rules = context.createCoverSandwichRules(el, text);
        const [top, bottom] = rules.children;
        const size = Number(text.attributes['font-size']);
        const start = Number(top.attributes.x1);
        const end = Number(top.attributes.x2);
        assert.equal(size, Number(render('grow', 'Short', { align }).attributes['font-size']),
            'sandwich uses the same growth as single-line fitting');
        assert.equal(end - start, 'Short'.length * size * .6, 'rules match fitted text width');
        assert.equal(start, align === 'left' ? 10 : align === 'right' ? 110 - (end - start) : 60 - (end - start) / 2);
        assert.equal(Number(top.attributes['stroke-width']), size * .075);
        assert.equal(top.attributes.stroke, '#123456');
        assert.equal(top.attributes['stroke-opacity'], '0.5');
        assert.ok(Number(top.attributes.y1) < Number(text.attributes['data-first-baseline']));
        assert.ok(Number(bottom.attributes.y1) > Number(text.attributes['data-first-baseline']));
    }
    for (const mode of ['line', 'grow', 'sandwich']) {
        for (const wording of ['Short', 'A much longer association name', 'gy']) {
            const node = render(mode, wording, { baselineFixed: true, baselineOffset: 12 });
            const size = Number(node.attributes['font-size']);
            assert.ok(node.children.every(span => Number(span.attributes.y) === 32), 'fixed baseline never shifts');
            assert.ok(size * .2 <= 18 + 1e-8, 'fixed fitting respects space below the baseline');
            assert.equal(node.attributes['data-baseline-offset'], '12');
        }
        const enlarged = render('grow', 'Hi', { baselineFixed: true, baselineOffset: 12 });
        assert.ok(Number(enlarged.attributes['font-size']) > 20, 'fixed baseline allows growth above the box');
        assert.ok(Number(enlarged.attributes['font-size']) * .7 > 12, 'growth is not capped by space above the baseline');
    }
    assert.throws(() => render('line', 'Short', { baselineFixed: true, baselineOffset: 40 }), /inside/);
    for (const mode of ['line', 'grow', 'sandwich']) {
        for (const wording of ['Short', 'Redwood Acres Homeowners Association', 'gy lowercase']) {
            for (const align of ['left', 'center', 'right']) {
                const node = render(mode, wording, { align, leading: 100 });
                const size = Number(node.attributes['font-size']);
                assert.ok(node.children.every(span => Math.abs(Number(span.attributes.y) - size * .7 - 20) < 1e-8),
                    `${mode}: capital top stays at box top across sizes, wording and alignment; leading is irrelevant`);
            }
        }
    }
    const wrap = render('wrap', 'Redwood Acres Homeowners Association', { autoFit: true });
    assert.equal(Number(wrap.attributes['font-size']), 20, 'wrap overrides legacy auto-fit without shrinking');
    assert.ok(warnings.length > 0, 'overflow or unreadably small text is diagnosed');
    assert.throws(() => render('line', 'Title', { container: null }), /missing text container/);
    const status = { textContent: '', className: '' };
    const element = { id: 'title', text: 'X'.repeat(500), type: 'text', x: 0, y: 0,
        width: 100, height: 30, font: { size: 20, family: 'serif' },
        container: { x: 0, y: 0, width: 100, height: 30 }, fitMode: 'line' };
    context.publicationCoverEditor = {
        element: () => status,
        state: { selectedId: 'title', elements: [element] }
    };
    vm.runInContext(actionFunction('updateCoverFitStatus'), context);
    context.updateCoverFitStatus();
    assert.match(status.textContent, /Rendered size:.*very small/);
    element.fitMode = 'wrap';
    context.updateCoverFitStatus();
    assert.match(status.textContent, /overflows/);
    element.text = 'Short';
    element.fitMode = 'line';
    context.updateCoverFitStatus();
    assert.equal(status.textContent, 'Rendered size: 20 pt.');
    assert.equal(status.className, 'text-muted');
    const input = { value: '', disabled: false };
    context.publicationCoverEditor.element = id => id === 'coverInputFitMode' ? input :
        id === 'coverFitStatus' ? status : null;
    for (const name of ['ensureCoverElementBases', 'syncCoverHexField', 'updateFontWeightOptionsForFamily',
        'updateAspectLockUI', 'populateFontFamilyOptions', 'updateCoverColorModeUI', 'renderCoverColorSwatches']) {
        context[name] = () => {};
    }
    vm.runInContext(actionFunction('syncCoverElementControls'), context);
    context.publicationCoverEditor.state.selectedIds = ['title'];
    context.syncCoverElementControls();
    assert.equal(input.value, 'line', 'the dropdown shows the imported fitting mode');
    element.locked = true;
    context.syncCoverElementControls();
    assert.equal(input.disabled, true, 'locked text disables the fitting dropdown');
    context.publicationCoverEditor.state.elements = [];
    context.syncCoverElementControls();
    assert.equal(input.value, '');
    assert.equal(status.textContent, '', 'deselecting clears the fitting feedback');
    console.log('PASS fitting suffix order, diagnostics, recoloring, measurable width/height limits and design-size persistence');
}
const assetUrlContext = vm.createContext({
    URL,
    global: { location: { href: 'https://proaccess:8890/pages/profiler_form.php' } }
});
vm.runInContext(actionFunction('isSvgCoverUrl'), assetUrlContext);
assert.equal(
    assetUrlContext.isSvgCoverUrl('https://proaccess:8890/docs_factory/utilities/file_functions.php?action=getFile&path=authorfiles%2F1%2Ftemplates%2FDirectors_Binder_Spine_Art_Inserts%2Fcover%2FBinder%20spine%20front.svg'),
    true,
    'query-based publication cover URLs retain their SVG type'
);
assert.equal(
    assetUrlContext.isSvgCoverUrl('/docs_factory/authorfiles/1/cover_templates/Binder%20spine%20front.svg'),
    true,
    'direct SVG cover URLs remain recognized'
);
assert.equal(
    assetUrlContext.isSvgCoverUrl('https://proaccess:8890/docs_factory/utilities/file_functions.php?action=getFile&path=cover%2Ffront.pdf'),
    false,
    'query-based PDF URLs are not misclassified as SVGs'
);
const integration = vm.createContext({
    publicationCoverEditor: second,
    HOACoverEditor: Editor,
    navigator: { platform: 'MacIntel' },
    normalizeCoverElements: normalize,
    renderCoverElementList() {},
    renderCoverOverlay() {},
    updateCoverColorModeUI() {},
    updateAspectLockUI() {},
    handleCoverDeleteClick: (_event, id) => { integration.deletedId = id; }
});
const textEntryRule = actionSource.match(/const COVER_TEXT_ENTRY = [^;]+;/);
assert.ok(textEntryRule, 'text-entry selector exists');
vm.runInContext(textEntryRule[0].replace('const ', 'var '), integration);
vm.runInContext('var committedFieldValues = new WeakMap();', integration);
const fieldRestores = [];
integration.HOAPlainFieldHistory = {
    reset() {},
    canRedo: () => false,
    restore: (field, redo) => { fieldRestores.push({ field, redo }); }
};
for (const name of ['resetCoverHistory', 'ensureCoverHistoryInitialized', 'captureCoverState',
    'pushCoverHistory', 'restoreCoverState', 'undoCoverChange', 'redoCoverChange', 'isCoverTextEntry',
    'rememberCommittedFieldValue', 'hasUncommittedTyping', 'handleCoverEditorKeydown']) {
    vm.runInContext(actionFunction(name), integration);
}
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
// Mock controls answer closest() the way the browser does for the text-entry selector.
const input = { tagName: 'INPUT', type: 'text', closest: selector => selector === integration.COVER_TEXT_ENTRY ? input : null };
const slider = { tagName: 'INPUT', type: 'range', closest: () => null };
input.parentNode = secondRoot;
slider.parentNode = secondRoot;
secondRoot.contains = target => target === input || target === slider || target === secondControl;
const textDelete = keyEvent('Delete', input);
integration.handleCoverEditorKeydown(textDelete);
assert.equal(textDelete.prevented, undefined, 'text editing retains its Delete key');
input.value = '151.5';
const textUndo = keyEvent('z', input);
integration.handleCoverEditorKeydown(textUndo);
assert.equal(textUndo.prevented, true, 'a field whose value was never applied cannot send undo to the browser');
integration.rememberCommittedFieldValue(input);
input.value = '151';
const typingUndo = keyEvent('z', input);
integration.handleCoverEditorKeydown(typingUndo);
assert.equal(typingUndo.prevented, true, 'unapplied typing is handled without invoking browser undo');
assert.equal(fieldRestores.length, 2, 'pending edits use the centralized field history');
input.value = '151.5';
const appliedUndo = keyEvent('z', input);
integration.handleCoverEditorKeydown(appliedUndo);
assert.ok(appliedUndo.prevented && second.state.elements[0].x === 1,
    'Cmd-Z in a field after its change is applied undoes the design instead of reaching Safari');
integration.handleCoverEditorKeydown(keyEvent('y', input));
assert.equal(second.state.elements[0].x, 2, 'redo from a field restores the change');
const fieldDelete = keyEvent('Delete', input);
integration.handleCoverEditorKeydown(fieldDelete);
assert.equal(fieldDelete.prevented, undefined, 'Delete in a field still edits the field');
const sliderUndo = keyEvent('z', slider);
integration.handleCoverEditorKeydown(sliderUndo);
assert.ok(sliderUndo.prevented && second.state.elements[0].x === 1, 'Cmd-Z on a slider undoes in the Cover Builder');
integration.handleCoverEditorKeydown(keyEvent('y', slider));
assert.equal(second.state.elements[0].x, 2, 'redo from a slider restores the change');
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

const publishFunction = name => {
    const from = publishing.indexOf(`function ${name}(`);
    const to = publishing.indexOf('\n    }', from);
    assert.ok(from > 0 && to > from, `${name} exists in publish.php`);
    return publishing.slice(from, to + 6);
};
const fontContext = vm.createContext({});
const fontList = publishing.match(/const COVER_FONT_FAMILIES = \[[^\]]*\];/);
assert.ok(fontList, 'cover font list exists');
vm.runInContext(fontList[0].replace('const ', 'var '), fontContext);
['normalizeFontFamilyName', 'normalizeFontWeightValue'].forEach(name => vm.runInContext(publishFunction(name), fontContext));
assert.deepEqual([...fontContext.COVER_FONT_FAMILIES].sort(),
    ['Cormorant SC', 'Encode Sans Semi Condensed', 'Mea Culpa', 'Open Sans', 'Oswald', 'Poppins']);
for (const [raw, family] of [
    ['Oswald-Bold, Oswald', 'Oswald'],
    ["MeaCulpa-Regular, 'Mea Culpa'", 'Mea Culpa'],
    ["CormorantSC-SemiBold, 'Cormorant SC'", 'Cormorant SC'],
    ['EncodeSansSemiCondensed-Medium', 'Encode Sans Semi Condensed'],
    ['Poppins-BoldItalic', 'Poppins'],
    ["OpenSans-Bold, 'Open Sans'", 'Open Sans'],
    ['open sans', 'Open Sans'],
    ['Georgia', 'Georgia']
]) {
    assert.equal(fontContext.normalizeFontFamilyName(raw), family, `${raw} maps to ${family}`);
}
for (const [raw, weight] of [['Thin', '100'], ['Extra Light', '200'], ['Light', '300'], ['Medium', '500'],
    ['SemiBold', '600'], ['Bold', '700'], ['ExtraBold', '800'], ['Black', '900'], ['700', '700']]) {
    assert.equal(fontContext.normalizeFontWeightValue(raw), weight, `${raw} weight is ${weight}`);
}
const dockerfile = fs.readFileSync(path.join(root, 'Dockerfile.web'), 'utf8');
{
    const requests = [];
    const existing = new Set(['HOA_Directors_Survival_Kit/cover/Authors guide.jpg']);
    const assetContext = vm.createContext({
        URL, FormData, console,
        window: { location: { origin: 'https://proaccess:8890' } },
        FILE_UTILS_URL: '/docs_factory/utilities/file_functions.php',
        publicationCoverEditor: { assetExistenceCache: new Map() },
        canonicalCoverAssetKey: url => url,
        toCoverDownloadUrl: url => url,
        rememberCoverAssetExistence(url, exists) { assetContext.publicationCoverEditor.assetExistenceCache.set(url, exists); },
        updateCoverDownloadButtons() {},
        logCoverDebug() {},
        expectedMimeForUrl: () => '',
        getCoverRuntimeContext: () => ({ isAuthorMode: true, fileUserId: '1' }),
        appendExplicitModeFlags: (fd, isAuthor) => fd.append('isAuthorMode', String(isAuthor)),
        hoaFetch: async (url, options = {}) => {
            requests.push({ url, method: options.method, path: options.body?.get?.('filePathRelative') });
            if (options.body?.get?.('action') === 'checkFileExists') {
                const rel = options.body.get('filePathRelative');
                return { ok: true, json: async () => ({ success: true, exists: existing.has(rel) }) };
            }
            return { ok: false, status: 404, headers: { get: () => '' } };
        }
    });
    vm.runInContext(publishFunction('coverAssetModeRelativePath'), assetContext);
    vm.runInContext(`async ${publishFunction('verifyCoverAsset')}`, assetContext);
    const coverBase = 'https://proaccess:8890/docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/cover/Authors%20guide';
    (async () => {
        assert.equal(await assetContext.verifyCoverAsset(`${coverBase}.png`), false, 'missing PNG sibling is reported missing');
        assert.equal(await assetContext.verifyCoverAsset(`${coverBase}.jpg`), true, 'exported JPEG is found');
        assert.ok(requests.every(r => r.method === 'POST'), 'cover siblings are checked on the server without a browser 404');
        assert.deepEqual(requests.map(r => r.path), ['HOA_Directors_Survival_Kit/cover/Authors guide.png',
            'HOA_Directors_Survival_Kit/cover/Authors guide.jpg']);
        assert.equal(assetContext.coverAssetModeRelativePath('https://proaccess:8890/docs_factory/authorfiles/2/templates/X/cover/a.png'), '',
            'another author root is not mapped');
        assert.equal(assetContext.coverAssetModeRelativePath('https://proaccess:8890/docs_factory/authorfiles/1/templates/X/../../a.png'), '',
            'traversal is not mapped');
        console.log('PASS cover download sources are verified without probing missing files');
    })().catch(error => { console.error(error); process.exitCode = 1; });
}
assert.ok(/fonts-open-sans/.test(dockerfile) && /COPY docker\/fonts\/ \/usr\/local\/share\/fonts\/hoakit\//.test(dockerfile),
    'the Docker image installs every cover font');
for (const dir of ['CormorantSC', 'EncodeSansSemiCondensed', 'MeaCulpa', 'Oswald', 'Poppins']) {
    const files = fs.readdirSync(path.join(root, 'docker/fonts', dir));
    assert.ok(files.includes('OFL.txt') && files.some(file => file.endsWith('.ttf')), `${dir} ships its fonts and license`);
}
for (const family of fontContext.COVER_FONT_FAMILIES) {
    const key = family.toLowerCase();
    assert.ok(publishing.includes(`'${key}': 'https://fonts.googleapis.com/`), `${family} previews with its web font`);
    assert.ok(actionSource.includes(`'${key}': [`), `${family} lists its installed weights`);
}
console.log('PASS cover font names, weights, web-font previews, and bundled server fonts');

const nameContext = vm.createContext({ URL, window: { location: { origin: 'https://proaccess:8890' } } });
['coverFileNameFromUrl', 'nextCoverCopyName'].forEach(name => vm.runInContext(publishFunction(name), nameContext));
const publicationCoverUrl = 'https://proaccess:8890/docs_factory/utilities/file_functions.php?action=getFile&assn_ID=1' +
    '&path=Directors_Binder_Spine_Art_Inserts%2Fcover%2FBinder%20spine%20front.svg';
assert.equal(nameContext.coverFileNameFromUrl(publicationCoverUrl), 'Binder spine front.svg',
    'publication-folder covers report their real file name, not file_functions.php');
assert.equal(nameContext.coverFileNameFromUrl('https://proaccess:8890/docs_factory/publications/cover_templates/Binder%20spine%20front.svg'),
    'Binder spine front.svg', 'library cover names are decoded');
assert.equal(nameContext.nextCoverCopyName(nameContext.coverFileNameFromUrl(publicationCoverUrl)), 'Binder spine front copy 2.svg',
    'a new copy is named after the real cover file');
assert.ok(/existingBase = coverFileNameFromUrl\(existingUrl\)/.test(publishing) && /overwriteName = existingBase/.test(publishing),
    'Save Cover shows and overwrites the real file name');
console.log('PASS cover file names from publication-folder and library URLs');

const cssContext = vm.createContext({});
vm.runInContext(actionFunction('parseSvgClassRules'), cssContext);
const illustratorCss = `
  .st0 { stroke-dasharray: 8 4; }
  .st0, .st1, .st6 { fill: none; }
  .st0, .st1 { stroke: #b3b3b3; }
  /* comment */
  .st9, .st10 { font-family: OpenSans-Bold, 'Open Sans'; }
  .st11 { fill: url(data:image/png;base64,AAA=); }
  @font-face { font-family: Probe; }
  text .st1 { fill: red; }`;
const cssRules = cssContext.parseSvgClassRules({ querySelectorAll: () => [{ textContent: illustratorCss }] });
assert.deepEqual(JSON.parse(JSON.stringify(cssRules.st0)), { 'stroke-dasharray': '8 4', fill: 'none', stroke: '#b3b3b3' },
    'grouped selectors apply to every class and add to earlier rules');
assert.equal(cssRules.st6.fill, 'none', 'the first and last classes in a group both receive the rule');
assert.equal(cssRules.st1.fill, 'none', 'compound selectors do not override plain class rules');
assert.equal(cssRules.st10['font-family'], "OpenSans-Bold, 'Open Sans'", 'values containing commas are kept whole');
assert.equal(cssRules.st11.fill, 'url(data:image/png;base64,AAA=)', 'values containing colons are kept whole');
assert.ok(!('@font-face' in cssRules), '@-rules are ignored');
console.log('PASS Illustrator grouped CSS class rules');

{
    const editor = new Editor();
    const tree = { innerHTML: '' };
    let listed = [];
    editor.element = () => tree;
    const listContext = vm.createContext({
        publicationCoverEditor: editor,
        normalizeCoverElements: normalize,
        buildCoverElementTree: elements => { listed = elements.map(el => el.id); return []; },
        syncCoverElementControls() {},
        updateAspectLockUI() {},
        applyCoverElementListCollapseState() {},
        updateAddElementAvailability() {}
    });
    vm.runInContext(actionFunction('renderCoverElementList'), listContext);
    for (const source of ['shared', 'author', 'user']) {
        editor.templateSource = source;
        editor.state.elements = [
            { id: 'title', type: 'text', z: 0 },
            { id: 'Base_1', type: 'shape', z: 1 },
            { id: 'HOA-operations', type: 'text', z: 2 },
            { id: 'photo_user', type: 'image', z: -1, isBackgroundProxy: true }
        ];
        for (let render = 0; render < 2; render++) {
            listContext.renderCoverElementList();
            assert.deepEqual([...listed], ['HOA-operations', 'Base_1', 'title', 'photo_user'],
                `${source} list follows paint order instead of prioritizing named fields`);
            assert.deepEqual(editor.state.elements.map(el => el.z), [0, 1, 2, -1],
                `${source} list rendering never mutates imported layers`);
        }
    }
    console.log('PASS element lists preserve stacking order in shared, author, and user templates');
}

{
    const editor = new Editor();
    editor.templateSource = 'shared';
    const palette = { accent: '#448026', 'accent-dark': '#254716', 'accent-light': '#88bb66' };
    const paletteContext = vm.createContext({
        publicationCoverEditor: editor,
        ACCENT_DEFAULT: palette.accent,
        getElementValue: () => palette.accent,
        buildAccentPalette: () => palette
    });
    for (const name of ['cleanCoverArtworkName', 'parseCoverColorName', 'coverFieldKey', 'coverColorRuleValue', 'coverColorPalette',
        'applyCoverElementColorRules', 'setCoverElementColorRule', 'maybeApplyAccentPaletteToElements']) {
        vm.runInContext(actionFunction(name), paletteContext);
    }
    const makeElements = () => [
        { id: 'Title', type: 'text', color: '#005d9c' },
        { id: 'Base_1', type: 'shape', color: '#005d9c', stroke: '#333333' },
        { id: 'Title-2-accent-dark', type: 'text', color: '#ffffff' },
        { id: 'Base-fill-accent-stroke-hex-44813d', type: 'shape', color: '#005d9c', stroke: '#333333' },
        { id: 'Line-accent-light', type: 'shape', color: 'none', stroke: '#111111' },
        { id: 'fixed-hex-abcdef', type: 'text', color: '#123456' }
    ];
    for (const source of ['shared', 'author', 'user']) {
        editor.templateSource = source;
        editor.state.elements = makeElements();
        paletteContext.maybeApplyAccentPaletteToElements();
        const [title, base, tagged, split, line, fixed] = editor.state.elements;
        assert.equal(title.color, '#005d9c', 'untagged publication fields keep their colors');
        assert.equal(base.color, '#005d9c', 'untagged shapes keep their colors');
        assert.equal(tagged.color, palette['accent-dark'], `${source} tagged white text follows the palette`);
        assert.equal(split.color, palette.accent);
        assert.equal(split.stroke, '#44813d');
        assert.equal(line.color, 'none', 'shorthand never creates an absent fill');
        assert.equal(line.stroke, palette['accent-light']);
        assert.equal(fixed.color, '#abcdef');
    }
    const el = { id: 'stable-id', displayId: 'Title-2-accent-dark', type: 'shape', color: '#333333', stroke: '#333333' };
    paletteContext.setCoverElementColorRule(el, 'fill', 'hex-44813d');
    assert.equal(el.displayId, 'Title-2-fill-hex-44813d-stroke-accent-dark');
    paletteContext.setCoverElementColorRule(el, 'stroke', 'hex-44813d');
    assert.equal(el.displayId, 'Title-2-hex-44813d', 'matching paint instructions collapse to shorthand');
    paletteContext.setCoverElementColorRule(el, 'fill', 'accent-light');
    assert.equal(el.displayId, 'Title-2-fill-accent-light-stroke-hex-44813d');
    assert.equal(el.id, 'stable-id', 'UI identity remains stable during color edits');
    const text = { id: 'title', displayId: 'Title-accent-dark', type: 'text', color: '#005d9c', stroke: 'none' };
    paletteContext.setCoverElementColorRule(text, 'fill', 'hex-005d9c');
    assert.equal(text.displayId, 'Title-hex-005d9c', 'fill-only text does not retain an unused stroke rule');
    const line = { id: 'line', type: 'shape', color: 'none', stroke: '#333333' };
    paletteContext.setCoverElementColorRule(line, 'stroke', 'accent-dark');
    assert.equal(line.displayId, 'line-accent-dark', 'stroke-only geometry needs no unused fill rule');
    assert.equal(paletteContext.coverFieldKey(el.displayId), 'title', 'suffixes do not break numbered fields');
    assert.equal(paletteContext.parseCoverColorName('Subtitle-1-container-accent-dark').base, 'Subtitle-1-container');
    assert.equal(paletteContext.parseCoverColorName('Porch-light').base, 'Porch-light', 'ordinary words are not color instructions');
    assert.equal(paletteContext.parseCoverColorName('Panel-hex-xyzxyz').base, 'Panel-hex-xyzxyz');
    for (const name of ['Title-accent_x200B_', 'Subtitle-accent_x200B_', 'Base_1-accent_x200B_', 'Base_2-accent_x200B_']) {
        assert.equal(paletteContext.parseCoverColorName(name).rules.fill, 'accent');
        assert.equal(paletteContext.parseCoverColorName(name).rules.stroke, 'accent');
    }
    assert.equal(paletteContext.coverFieldKey('Title-accent_x200B_'), 'title');
    assert.equal(paletteContext.coverFieldKey('Subtitle-accent\u200b'), 'subtitle');
    assert.equal(paletteContext.parseCoverColorName('Panel-accent_x200B_-dark').rules.fill, 'accent-dark');
    assert.throws(() => paletteContext.coverColorRuleValue('accent-missing', palette), /Unknown cover palette shade/);
    console.log('PASS explicit palette and hex instructions, reversible names, fields, and all template levels');
}

// Cover output layout: each design saves itself; one Download Cover PDF below both.
{
    const template = publishing.slice(publishing.indexOf('function createPublicationPropertiesModalContent'),
        publishing.indexOf('function handleCoverBackEnabledToggle'));
    const live = template.replace(/<!--[\s\S]*?-->/g, '');
    assert.ok(template.includes('id="coverExportFormatSelect"') && !live.includes('id="coverExportFormatSelect"'),
        'the raster-format control is kept, commented out');
    for (const id of ['coverDownloadPdfBtn', 'coverDownloadSvgBtn', 'coverDownloadJpgBtn', 'coverDownloadPngBtn']) {
        assert.ok(template.includes(`id="${id}"`) && !live.includes(`id="${id}"`), `${id} is kept, commented out`);
    }
    assert.ok(!live.includes('data-cover-output-controls'), 'no live controls are dropped from the back clone');
    const saveRow = live.slice(live.indexOf('data-cover-save-controls'), live.indexOf('</div>', live.indexOf('data-cover-save-controls')));
    assert.ok(saveRow.includes('saveCoverDesignAsTemplate(HOACoverEditor.forElement(this))') &&
        saveRow.includes('saveCoverDesign(HOACoverEditor.forElement(this))') && saveRow.includes('>Save<'),
        'Save as Template and Save act on the design they belong to');
    const stack = [];
    let collapseClose = -1;
    for (const m of live.matchAll(/<div\b[^>]*>|<\/div>/g)) {
        if (m[0].startsWith('</')) {
            const opened = stack.pop();
            if (opened === 'modal_coverCollapse') { collapseClose = m.index; break; }
        } else {
            stack.push((m[0].match(/id="([^"]+)"/) || [])[1] || '');
        }
    }
    const collapseOpen = live.indexOf('id="modal_coverCollapse"');
    for (const id of ['modal_coverBackEnabled', 'publicationCoverBackPanel', 'coverPdfDownloadBtn']) {
        const at = live.indexOf(`id="${id}"`);
        assert.ok(at > collapseOpen && at < collapseClose, `${id} is shown only while Include cover is checked`);
    }
    assert.ok(live.indexOf('id="coverPdfDownloadBtn"') > live.indexOf('id="publicationCoverBackPanel"'),
        'Download Cover PDF sits below both designs');
}
const routing = vm.createContext({ calls: [] });
vm.runInContext(`var publicationCoverEditor = { id: 'front' }, publicationCoverBackEditor = { id: 'back' };
    function composeCoverNow() { calls.push('front save'); }
    function saveCoverBack() { calls.push('back save'); }
    function saveCoverAsTemplate() { calls.push('front template'); }
    function saveCoverBackAsTemplate() { calls.push('back template'); }
    function updateCoverSaveButton(editor) { calls.push('refresh ' + editor.id); }`, routing);
['saveCoverDesign', 'saveCoverDesignAsTemplate'].forEach(name => {
    const source = publishFunction(name);
    vm.runInContext(/\bawait\b/.test(source) && !/^async /.test(source) ? `async ${source}` : source, routing);
});
vm.runInContext(`saveCoverDesign(publicationCoverEditor); saveCoverDesign(publicationCoverBackEditor);
    saveCoverDesignAsTemplate(publicationCoverEditor); saveCoverDesignAsTemplate(publicationCoverBackEditor);`, routing);
assert.deepEqual(routing.calls.filter(call => !call.startsWith('refresh')), ['front save', 'back save', 'front template', 'back template'],
    'each design\'s buttons save that design');
setImmediate(() => assert.deepEqual(routing.calls.filter(call => call.startsWith('refresh')), ['refresh front', 'refresh back', 'refresh front', 'refresh back'],
    'both save actions refresh the originating design buttons'));

{
    // Save is enabled only for an edit or a design not yet saved with the publication.
    const buttons = vm.createContext({ URL, window: { location: { origin: 'https://proaccess:8890' } } });
    buttons.resolveCoverBackAssetUrl = asset => asset;
    vm.runInContext(publishFunction('coverFileNameFromUrl'), buttons);
    vm.runInContext(publishFunction('updateCoverSaveButton'), buttons);
    const makeEditor = (id, state, currentTemplate) => {
        const button = { title: 'Save this design', dataset: {}, disabled: false };
        const templateButton = { title: 'Save as a template', dataset: {}, disabled: false };
        return { id, button, templateButton, root: {}, currentTemplate, state,
            savedDesigns: { document: null, template: null },
            designSignature: () => JSON.stringify([state.elements || [], currentTemplate, state.dirty]),
            element: name => name === 'coverSaveDesignButton' ? button : name === 'coverSaveTemplateButton' ? templateButton : null };
    };
    const front = makeEditor('front', { background: {}, dirty: false, savedSvgUrl: 'cover/front.svg', outputPdf: 'cover/front.pdf' }, 'cover/front.svg');
    const back = makeEditor('back', { background: {}, dirty: false }, 'https://x/cover_templates/Binder%20spine%20back.svg');
    buttons.publicationCoverEditor = front;
    buttons.publicationCoverBackEditor = back;
    buttons.fullYamlObjectForModal = { cover: { output_svg: 'cover/front.svg' }, cover_template: 'cover/front.svg',
        cover_pages: [{ id: 'back', template: 'https://x/cover_templates/Binder%20spine%20back.svg', output_svg: 'cover/cover-back-1.svg' }] };
    const state = editor => (buttons.updateCoverSaveButton(editor), editor.button.disabled ? 'disabled' : 'enabled');
    assert.equal(state(front), 'disabled', 'an unchanged saved front cannot be saved again');
    assert.match(front.button.title, /No changes/, 'a disabled Save explains why');
    assert.equal(front.templateButton.disabled, false, 'an unchanged design can still be saved as a template');
    front.state.outputPdf = '';
    assert.equal(state(front), 'enabled', 'a copied SVG without its document PDF needs its first save despite an unchanged signature');
    front.state.outputPdf = 'cover/front.pdf';
    front.state.dirty = true;
    assert.equal(state(front), 'enabled', 'an edited front can be saved');
    assert.equal(front.button.title, 'Save this design', 'the original tooltip returns when Save is enabled');
    front.state.dirty = false;
    front.state.savedSvgUrl = '';
    front.savedDesigns.document = null;
    buttons.fullYamlObjectForModal.cover.output_svg = '';
    assert.equal(state(front), 'enabled', 'a newly selected front template can be saved');
    assert.equal(state(back), 'disabled', 'an unchanged saved back cannot be saved again');
    back.state.savedOutputsMissing = true;
    assert.equal(state(back), 'enabled', 'a back whose saved files are missing can be saved again to recreate them');
    back.state.savedOutputsMissing = false;
    back.currentTemplate = 'https://x/cover_templates/Other%20back.svg';
    back.savedDesigns.document = null;
    assert.equal(state(back), 'enabled', 'a newly selected back template can be saved');
    back.currentTemplate = 'https://x/cover_templates/Binder%20spine%20back.svg';
    back.state.dirty = true;
    assert.equal(state(back), 'enabled', 'an edited back can be saved');
    back.state.loadError = true;
    assert.equal(state(back), 'disabled', 'a back that failed to load cannot be saved');
    assert.equal(back.templateButton.disabled, true, 'a back that failed to load cannot be saved as a template');
    front.currentTemplate = '';
    assert.equal(state(front), 'disabled', 'Save is disabled when no design is loaded');
    assert.ok(front.templateButton.disabled && /Select a design/.test(front.templateButton.title),
        'Save as Template is disabled, with an explanation, when no design is loaded');
    front.currentTemplate = 'cover/front.svg';
    state(front);
    assert.ok(!front.templateButton.disabled && front.templateButton.title === 'Save as a template',
        'Save as Template and its tooltip return when a design is loaded');
    console.log('PASS Save buttons are enabled only when a design has something to save');
}

{
    const buttons = vm.createContext({});
    vm.runInContext(publishFunction('updateCoverSaveButton'), buttons);
    const editor = new Editor();
    const save = { dataset: {}, title: 'Save' };
    const template = { dataset: {}, title: 'Save as Template' };
    editor.root = {};
    editor.element = name => name === 'coverSaveDesignButton' ? save : template;
    editor.currentTemplate = 'global.svg';
    editor.state.background = {};
    editor.state.elements = [{ id: 'Title', text: 'Original' }];
    buttons.publicationCoverEditor = editor;
    buttons.publicationCoverBackEditor = {};
    buttons.fullYamlObjectForModal = {};
    const refresh = () => buttons.updateCoverSaveButton(editor);
    refresh();
    assert.ok(!save.disabled && !template.disabled, 'a newly loaded design can be saved to either destination');
    editor.markDesignSaved('template');
    refresh();
    assert.ok(!save.disabled && template.disabled, 'Save as Template disables only its own button');
    editor.state.savedSvgUrl = 'cover/saved.svg';
    editor.state.outputPdf = 'cover/saved.pdf';
    editor.markDesignSaved('document');
    refresh();
    assert.ok(save.disabled && template.disabled, 'both buttons disable after saving to both destinations');
    editor.state.dirty = true;
    refresh();
    assert.ok(save.disabled, 'a dirty flag alone does not defeat an unchanged saved signature');
    editor.state.elements[0].text = 'Changed';
    editor.state.dirty = true;
    refresh();
    assert.ok(!save.disabled && !template.disabled, 'an edit re-enables both destinations');
    editor.markDesignSaved('document');
    refresh();
    assert.ok(save.disabled && !template.disabled, 'document Save leaves the edited reusable template unsaved');
    editor.state.elements[0].text = 'Original';
    refresh();
    assert.ok(!save.disabled && template.disabled, 'undo compares each destination to its own saved design');
    const pending = editor.designSignature();
    editor.state.elements[0].text = 'Edited while saving';
    editor.markDesignSaved('template', pending);
    refresh();
    assert.ok(!save.disabled && !template.disabled, 'edits made during a template request remain unsaved');
    editor.reset();
    assert.equal(editor.savedDesigns.document, null);
    assert.equal(editor.savedDesigns.template, null);
    console.log('PASS independent document/template saves, changes, undo, pending edits, and reset');
}

{
    const editor = new Editor();
    editor.state.elements = [{ id: 'panel', type: 'shape', width: 100, height: 50 }];
    editor.markDesignSaved('document');
    const before = editor.designSignature();
    editor.state.elements[0].baseWidth = 100;
    editor.state.elements[0].baseHeight = 50;
    editor.state.elements[0].rotation = 0;
    editor.state.elements[0].scale = 1;
    assert.equal(editor.designSignature(), before, 'lazy geometry defaults do not create unsaved changes');
    editor.state.elements[0].rotation = 10;
    assert.notEqual(editor.designSignature(), before, 'actual rotation still requires saving');
    editor.state.elements[0].rotation = 0;
    editor.state.elements[0].width = 120;
    editor.state.elements[0].scale = 1.2;
    assert.notEqual(editor.designSignature(), before, 'actual resizing still requires saving');
    assert.ok(publishFunction('loadCoverBackDesign').includes("editor.markDesignSaved('document')"),
        'reopened back establishes its baseline after loading its saved elements and history');
    console.log('PASS unchanged lazy geometry, real rotation/resizing, and completed back-load baseline');
}

async function testFrontInitializationBaseline() {
    for (const scenario of ['saved', 'missing-pdf', 'new-template', 'closed']) {
        const editor = new Editor();
        editor.root = { isConnected: true };
        editor.element = () => ({ dataset: {}, title: 'Save' });
        editor.currentTemplate = scenario === 'new-template' ? 'new.svg' : 'saved.svg';
        editor.state.background = { dataUrl: 'initial-artwork' };
        editor.state.savedSvgUrl = 'saved.svg';
        editor.state.outputPdf = scenario === 'missing-pdf' ? '' : 'saved.pdf';
        editor.initializingCover = true;
        const yaml = { cover: { output_svg: 'saved.svg', output_pdf: scenario === 'missing-pdf' ? '' : 'saved.pdf' } };
        let resumePreview;
        const preview = new Promise(resolve => { resumePreview = resolve; });
        const scope = vm.createContext({
            publicationCoverEditor: editor, publicationCoverBackEditor: {},
            fullYamlObjectForModal: yaml,
            resolveDocumentCoverAssetUrl: value => value,
            refreshCoverAssetsFromFolder: async () => {},
            updateCoverTemplatePreview: async () => {
                editor.state.dirty = false;
                await preview;
                editor.originalSvgText = 'final-artwork';
                editor.state.dirty = false;
            },
            updateCoverTemplateStatusLabel() {}, updateCoverDownloadButtons() {},
            validateCoverDownloadSources: async () => {}
        });
        vm.runInContext(publishFunction('updateCoverSaveButton'), scope);
        vm.runInContext(`async ${publishFunction('finalizePublicationCoverInitialization')}`, scope);
        editor.onStateChanged = () => scope.updateCoverSaveButton(editor);
        const pending = scope.finalizePublicationCoverInitialization(editor);
        await Promise.resolve();
        assert.equal(editor.savedDesigns.document, null, `${scenario}: loading cannot establish an early baseline`);
        if (scenario === 'closed') editor.root.isConnected = false;
        resumePreview();
        await pending;
        if (scenario === 'saved' || scenario === 'missing-pdf') {
            assert.equal(editor.savedDesigns.document, editor.designSignature(), `${scenario}: baseline uses completed artwork`);
            assert.equal(!!editor.state.savedOutputsMissing, scenario === 'missing-pdf', `${scenario}: missing PDF enables Save`);
            editor.initializingCover = false;
            editor.state.elements.push({ id: 'title', text: 'edited' });
            editor.state.dirty = true;
            assert.notEqual(editor.savedDesigns.document, editor.designSignature(), `${scenario}: a subsequent edit remains unsaved`);
        } else {
            assert.equal(editor.savedDesigns.document, null, `${scenario}: no saved baseline is fabricated`);
        }
    }
    console.log('PASS asynchronous front initialization, missing output, real edits, and closed or new designs');
}
testFrontInitializationBaseline().catch(error => {
    console.error(error);
    process.exitCode = 1;
});

async function testInitialCoverSave() {
    for (const scenario of ['new', 'existing', 'author', 'unchecked', 'unknown', 'compose-failed', 'yaml-failed', 'closed']) {
        const editor = new Editor();
        editor.root = { isConnected: true };
        editor.currentTemplate = 'cover/source.svg';
        editor.state.background = { dataUrl: 'loaded' };
        editor.state.coverAssetsChecked = scenario !== 'unknown';
        editor.state.outputPdf = scenario === 'existing' ? 'cover/saved.pdf' : '';
        const yaml = { title: '{assn_name} Binder', cover_enabled: scenario !== 'unchecked',
            cover: { output_svg: 'cover/source.svg' } };
        const calls = [];
        const alerts = [];
        const scope = vm.createContext({
            FormData,
            publicationCoverEditor: editor,
            fullYamlObjectForModal: yaml,
            getCurrentModeForStorage: () => scenario === 'author' ? 'author' : 'normal',
            refreshCoverAssetsFromFolder: async () => {},
            composeCoverNow: async options => {
                assert.equal(options.automatic, true);
                calls.push('compose');
                if (scenario === 'compose-failed') throw new Error('Cannot render cover');
                if (scenario === 'closed') editor.root.isConnected = false;
                yaml.cover.output_svg = 'cover/customized.svg';
                yaml.cover.output_pdf = 'cover/customized.pdf';
                return true;
            },
            getLastPublicationSelection: () => ({ selectedMdFile: 'Binder/Entry.md' }),
            getCoverRuntimeContext: () => ({ assnId: 'association' }),
            resolveYamlPathForMarkdown: () => 'Binder/Entry_YAML.yaml',
            jsyaml: { dump: value => JSON.stringify(value) },
            appendExplicitModeFlags: (form, author) => assert.equal(author, false),
            FILE_UTILS_URL: '/files',
            hoaFetch: async (_url, options) => {
                calls.push('yaml');
                assert.equal(options.body.get('action'), 'saveYamlString');
                assert.equal(options.body.get('assn_ID'), 'association');
                assert.equal(options.body.get('yamlFileRelativePath'), 'Binder/Entry_YAML.yaml');
                assert.match(options.body.get('yamlContentString'), /cover\/customized\.svg/);
                assert.match(options.body.get('yamlContentString'), /\{assn_name\}/, 'automatic saving preserves template expressions in metadata');
                return { ok: scenario !== 'yaml-failed', json: async () => ({
                    success: scenario !== 'yaml-failed', message: 'Cannot write references'
                }) };
            },
            console: { error() {} },
            showAlert: alert => alerts.push(alert),
            updateCoverSaveButton() {}
        });
        vm.runInContext(`async ${publishFunction('saveInitialPublicationCover')}`, scope);
        await scope.saveInitialPublicationCover();
        if (['existing', 'author', 'unchecked', 'unknown'].includes(scenario)) {
            assert.deepEqual(calls, [], `${scenario}: no cover is overwritten or saved without a verified missing output`);
        } else if (scenario === 'closed') {
            assert.deepEqual(calls, ['compose'], 'closing the dialog prevents a stale YAML save');
        } else if (scenario === 'compose-failed' || scenario === 'yaml-failed') {
            assert.equal(alerts.length, 1, `${scenario}: the user sees the automatic save failure`);
            assert.equal(editor.state.savedOutputsMissing, true, 'Save remains available for recovery');
        } else {
            assert.deepEqual(calls, ['compose', 'yaml'], 'first save writes both artwork and durable publication references');
            assert.equal(alerts.length, 0);
        }
    }
    console.log('PASS automatic initial cover persistence, existing-cover preservation, author mode, closed dialogs, and explicit failures');
}
testInitialCoverSave().catch(error => {
    console.error(error);
    process.exitCode = 1;
});

{
    const calls = [];
    const scope = vm.createContext({
        document: {
            getElementById: id => id === 'modal_accentColor' ? { value: '#448026' } : null,
            querySelectorAll: () => []
        },
        ACCENT_DEFAULT: '#448026',
        buildAccentPalette: () => ({}),
        renderCoverColorSwatches: () => calls.push('front swatches'),
        scheduleAccentCoverReapply: () => calls.push('front recolor'),
        publicationCoverBackEditor: { actions: {
            renderCoverColorSwatches: () => calls.push('back swatches'),
            scheduleAccentCoverReapply: () => calls.push('back recolor')
        } }
    });
    vm.runInContext(publishFunction('updateAccentSwatches'), scope);
    scope.updateAccentSwatches(false);
    assert.deepEqual(calls, ['front swatches', 'back swatches'], 'initial swatches do not schedule an edit');
    calls.length = 0;
    scope.updateAccentSwatches();
    assert.deepEqual(calls, ['front swatches', 'back swatches', 'front recolor', 'back recolor'],
        'user accent changes still recolor both covers');
    const init = publishFunction('initializePublicationPropertiesForm');
    assert.equal((init.match(/updateAccentSwatches\(false\)/g) || []).length, 2, 'both initial swatch updates avoid recoloring');
    assert.match(publishing, /setTimeout\(\(\) => updateAccentSwatches\(false\), 600\)/,
        'the delayed initialization swatch refresh does not mark covers dirty');
    console.log('PASS initialization swatches do not schedule dirty recoloring; user accent changes still do');
}

async function testTemplateSaveDestinations() {
    for (const side of ['front', 'back']) {
        for (const succeeds of [true, false]) {
            const front = new Editor(), back = new Editor();
            const editor = side === 'front' ? front : back;
            editor.currentTemplate = 'global.svg';
            editor.state.background = { dataUrl: 'artwork', sourceUrl: 'global.svg' };
            editor.state.elements = [{ id: 'Title', text: 'Changed' }];
            editor.state.dirty = true;
            editor.state.savedSvgUrl = 'document.svg';
            editor.savedDesigns.document = 'previous design';
            let preparedTemplates = 0;
            editor.actions = { applyCoverTextFromDialog: async () => {},
                coverElementsForTemplate: elements => { preparedTemplates++; return elements; },
                buildMergedSvg: async () => '<svg/>' };
            const errors = [], alerts = [];
            const scope = vm.createContext({
                publicationCoverEditor: front, publicationCoverBackEditor: back,
                window: {}, console: { error: (...args) => errors.push(args) },
                fullYamlObjectForModal: { cover: { output_svg: 'document.svg' } },
                updateBylinePermissionVisibility() {}, setCoverComposeSpinner() {},
                parseCoverTemplateLocation: () => ({ source: 'shared', name: 'global.svg' }),
                normalizeCoverElements: elements => elements,
                applyCoverTextFromDialog: async () => {}, maybeApplyAccentPaletteToElements: async () => {},
                buildMergedSvg: async () => '<svg/>', sanitizeMergedSvgString: svg => svg,
                coverFileNameFromUrl: () => 'global.svg', ensureSvgExtension: name => name,
                promptCoverSaveName: async () => ({ name: 'reusable.svg' }),
                persistCoverSvgIfNeeded: async () => {
                    if (!succeeds) throw Error('test failure');
                    return { url: 'author/reusable.svg', path: 'author/reusable.svg' };
                },
                withCoverSpinner: async (_editor, work) => work(),
                getCoverRuntimeContext: () => ({ assnId: '1' }), COVER_SAVE_SVG_API: '/save',
                hoaFetch: async () => ({ ok: succeeds, status: succeeds ? 200 : 500,
                    json: async () => ({ success: succeeds, error: 'test failure' }) }),
                updateCoverTemplateStatusLabel() {}, showAlert: alert => alerts.push(alert)
            });
            for (const name of ['saveCoverAsTemplate', 'saveCoverBackAsTemplate']) {
                const fn = publishFunction(name);
                vm.runInContext(`async ${fn}`, scope);
            }
            await (side === 'front' ? scope.saveCoverAsTemplate() : scope.saveCoverBackAsTemplate());
            assert.equal(preparedTemplates, 1, `${side} template save prepares template-specific elements`);
            assert.equal(editor.savedDesigns.template, succeeds ? editor.designSignature() : null,
                `${side} template save records its baseline only on success`);
            assert.equal(editor.savedDesigns.document, 'previous design', `${side} template save leaves the document baseline alone`);
            assert.equal(editor.state.savedSvgUrl, 'document.svg', `${side} template save does not masquerade as a document save`);
            assert.equal(editor.state.dirty, true, `${side} template save does not clear document changes`);
            assert.equal(errors.length, succeeds ? 0 : 1, `${side} template save errors are reported`);
            assert.equal(alerts.length, succeeds ? 0 : 1, `${side} template save alerts only on failure`);
            if (!succeeds) assert.match(alerts[0].message, /Save failed/);
        }
    }
    console.log('PASS actual front/back template save success and failure paths preserve document save status');
}
async function testSvgPersistenceDestinations() {
    for (const savedDocument of [false, true]) {
        const editor = new Editor();
        const save = { dataset: {}, title: 'Save' };
        const template = { dataset: {}, title: 'Save as Template' };
        editor.root = {};
        editor.element = name => name === 'coverSaveDesignButton' ? save : template;
        editor.currentTemplate = 'author/cover-example-1.svg';
        editor.state.background = { svgDoc: {}, dataUrl: 'artwork' };
        editor.state.elements = [{ id: 'Title', type: 'text', text: 'Publication title' }];
        editor.actions = { coverElementsForTemplate: elements => elements };
        if (savedDocument) {
            editor.state.savedSvgUrl = 'cover/document.svg';
            editor.state.savedSvgPath = '/publication/cover/document.svg';
        }
        const originalUrl = editor.state.savedSvgUrl;
        const originalPath = editor.state.savedSvgPath;
        const scope = vm.createContext({
            publicationCoverEditor: editor, publicationCoverBackEditor: {},
            fullYamlObjectForModal: {}, window: {}, console,
            sanitizeMergedSvgString: svg => svg,
            coverFileNameFromUrl: () => 'cover-example-1.svg',
            getLastPublicationSelection: () => ({ publicationName: 'Fixture' }),
            getCoverRuntimeContext: () => ({ assnId: '1' }),
            COVER_SAVE_SVG_API: '/save',
            hoaFetch: async () => ({ ok: true, text: async () => JSON.stringify({
                success: true, url: 'author/cover-example-1.svg', path: '/author/cover-example-1.svg'
            }) })
        });
        vm.runInContext(`async ${publishFunction('persistCoverSvgIfNeeded')}`, scope);
        vm.runInContext(publishFunction('updateCoverSaveButton'), scope);
        scope.updateCoverSaveButton(editor);
        const disabledBefore = save.disabled;
        const baselineBefore = editor.savedDesigns.document;
        const result = await scope.persistCoverSvgIfNeeded('<svg><g id="hoakit-overlays"/></svg>',
            editor.currentTemplate, 'cover-example-1.svg', { saveMode: 'template', forceOverwrite: true });
        assert.ok(result?.url, 'template persistence succeeds');
        editor.markDesignSaved('template');
        scope.updateCoverSaveButton(editor);
        assert.equal(editor.state.savedSvgUrl, originalUrl, 'template persistence preserves document SVG URL');
        assert.equal(editor.state.savedSvgPath, originalPath, 'template persistence preserves document SVG path');
        assert.equal(editor.savedDesigns.document, baselineBefore, 'template persistence does not establish a document baseline');
        assert.equal(save.disabled, disabledBefore, 'template persistence leaves publication Save availability unchanged');
        assert.equal(template.disabled, true, 'template destination alone is marked saved');
        if (!savedDocument) assert.equal(save.disabled, false, 'newly loaded cover remains available to save to publication');
        await scope.persistCoverSvgIfNeeded('<svg><g id="hoakit-overlays"/></svg>',
            editor.currentTemplate, 'cover-example-1.svg', { saveMode: 'document', forceOverwrite: true });
        assert.equal(editor.state.savedSvgUrl, 'author/cover-example-1.svg', 'document persistence still records its SVG URL');
        assert.equal(editor.state.savedSvgPath, '/author/cover-example-1.svg', 'document persistence still records its SVG path');
    }
    console.log('PASS real SVG persistence keeps template and document save state independent');
}
testSvgPersistenceDestinations().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
testTemplateSaveDestinations().catch(error => {
    console.error(error);
    process.exitCode = 1;
});

(async () => {
    const downloads = vm.createContext({ URL, window: { location: { origin: 'https://proaccess:8890' } }, setTimeout });
    downloads.resolveCoverBackAssetUrl = asset => asset?.startsWith('cover/') ?
        'https://proaccess:8890/docs_factory/authorfiles/1/templates/Binder/' + asset : asset;
    vm.runInContext(publishFunction('coverFileNameFromUrl'), downloads);
    vm.runInContext(`async ${publishFunction('downloadCoverPdf')}`, downloads);
    vm.runInContext(`var COVER_PDF_DOWNLOAD_API = '/download'; var alerts = [], requests = [], backChecked = true;
        var getCheckboxValue = () => backChecked;
        var getLastPublicationSelection = () => ({ publicationName: 'Binder' });
        var getCoverRuntimeContext = () => ({ assnId: '' });
        var showAlert = a => alerts.push(a);
        var refreshed = [];
        var updateCoverSaveButton = editor => refreshed.push(editor === publicationCoverBackEditor ? 'back' : 'front');
        var document = { getElementById: () => null };
        var hoaFetch = async (url, init) => { requests.push(JSON.parse(init.body)); return { ok: false, json: async () => ({ error: 'stop' }) }; };
        var publicationCoverEditor = { currentTemplate: 'front.svg', state: { background: {}, dirty: false } };
        var publicationCoverBackEditor = { currentTemplate: 'https://proaccess:8890/docs_factory/authorfiles/1/templates/Binder/cover/back.svg', state: { background: {}, dirty: false } };
        var fullYamlObjectForModal = { cover: { output_pdf: 'https://proaccess:8890/docs_factory/authorfiles/1/templates/Binder/cover/Binder%20front.pdf' },
            cover_pages: [{ id: 'back', template: 'cover/back.svg', output_pdf: 'cover/cover-back-1.pdf' }] };`, downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.alerts.length, 1, 'a failed request is reported');
    assert.deepEqual(JSON.parse(JSON.stringify(downloads.requests[0])),
        { publication: 'Binder', front_pdf: 'Binder front.pdf', back_pdf: 'cover-back-1.pdf', assn_id: '' },
        'the saved front and back PDFs are requested by file name');
    assert.equal(downloads.requests.length, 1, 'an unchanged reopened back resolves its relative saved template before checking');
    vm.runInContext(`requests.length = 0; alerts.length = 0;
        publicationCoverBackEditor.currentTemplate = 'https://proaccess:8890/docs_factory/authorfiles/1/templates/Other/cover/back.svg';`, downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.requests.length, 0, 'same-named artwork in another folder does not count as the saved back');
    vm.runInContext(`publicationCoverBackEditor.currentTemplate = resolveCoverBackAssetUrl('cover/back.svg');
        requests.length = 0; alerts.length = 0;`, downloads);
    vm.runInContext('backChecked = false; requests.length = 0; alerts.length = 0;', downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.requests[0].back_pdf, '', 'the back is left out when Include cover back is unchecked');
    assert.equal(downloads.refreshed.length, 0, 'an error that names no design enables no Save button');
    vm.runInContext(`backChecked = true; requests.length = 0; alerts.length = 0;
        hoaFetch = async (url, init) => { requests.push(JSON.parse(init.body));
            return { ok: false, json: async () => ({ error: 'The back cover PDF is missing. Click Save under the back cover first.', side: 'back' }) }; };`, downloads);
    await downloads.downloadCoverPdf();
    assert.ok(downloads.publicationCoverBackEditor.state.savedOutputsMissing && !downloads.publicationCoverEditor.state.savedOutputsMissing &&
        JSON.stringify(downloads.refreshed) === '["back"]' && /back cover PDF is missing/.test(downloads.alerts[0].message),
        'a missing back PDF enables the back\'s Save button so its files can be recreated');
    vm.runInContext(`backChecked = true; requests.length = 0; alerts.length = 0;
        publicationCoverEditor.state.dirty = true; publicationCoverBackEditor.currentTemplate = 'cover/other.svg';`, downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.requests.length, 0, 'unsaved designs are not downloaded');
    assert.ok(/front cover has unsaved changes/.test(downloads.alerts[0].message) &&
        /back cover has unsaved changes/.test(downloads.alerts[0].message), 'the user is told which design to save');
    vm.runInContext(`backChecked = true; requests.length = 0; alerts.length = 0;
        publicationCoverEditor.state.dirty = false; publicationCoverBackEditor.state.dirty = false;
        publicationCoverBackEditor.currentTemplate = resolveCoverBackAssetUrl('cover/back.svg');
        fullYamlObjectForModal.cover.output_pdf = ''; fullYamlObjectForModal.cover_pages[0].output_pdf = '';`, downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.requests.length, 0, 'missing PDF metadata blocks download');
    assert.match(downloads.alerts[0].message, /No saved front cover PDF/);
    assert.match(downloads.alerts[0].message, /No saved back cover PDF/);
    console.log('PASS per-design Save buttons, retired raster controls, and Download Cover PDF');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});

context.ACCENT_DEFAULT = '#448026';
context.getElementValue = () => '';
context.buildAccentPalette = () => ({ accent: '#448026', 'accent-dark': '#254716' });
vm.runInContext(actionSource, context);
const front = new Editor();
const back = new Editor();
front.actions = context.HOACreateCoverEditorActions(front);
back.actions = context.HOACreateCoverEditorActions(back);
{
    const fitting = new Editor();
    context.normalizeCoverElements = normalize;
    fitting.actions = context.HOACreateCoverEditorActions(fitting);
    const text = { id: 'title', displayId: 'Title-fit-wrap-accent-dark', type: 'text',
        x: 10, y: 20, width: 100, height: 30, text: 'Title', font: { size: 18 }, fitMode: 'wrap' };
    fitting.state.elements = [text];
    fitting.state.selectedId = text.id;
    fitting.state.selectedIds = [text.id];
    context.confirm = () => false;
    fitting.actions.updateCoverElementField('fitMode', 'line');
    assert.equal(text.fitMode, 'wrap', 'declining container creation preserves the fitting mode');
    assert.equal(text.container, undefined);
    context.confirm = () => true;
    for (const mode of ['line', 'shrink', 'grow', 'sandwich', 'wrap', '']) {
        fitting.actions.updateCoverElementField('fitMode', mode);
        assert.equal(text.fitMode, mode || null);
        assert.equal(text.displayId, 'Title-accent-dark' + (mode ? `-fit-${mode}` : ''));
        assert.equal(text.font.size, 18, 'changing fitting retains the design size');
        assert.deepEqual(copy(text.container), { x: 10, y: 20, width: 100, height: 30 });
    }
    assert.equal(back.state.elements.length, 0, 'front fitting changes do not affect the back editor');
    fitting.markDesignSaved('document');
    fitting.actions.updateCoverElementField('fitMode', 'sandwich');
    assert.notEqual(fitting.designSignature(), fitting.savedDesigns.document, 'a fitting change requires saving');
    fitting.actions.undoCoverChange();
    assert.equal(fitting.state.elements[0].fitMode, null, 'undo restores the previous fitting mode');
    fitting.actions.redoCoverChange();
    assert.equal(fitting.state.elements[0].fitMode, 'sandwich', 'redo restores fitting and its suffix');
    const alerts = [];
    context.alert = message => alerts.push(message);
    fitting.state.elements[0].locked = true;
    fitting.actions.updateCoverElementField('fitMode', 'grow');
    assert.equal(fitting.state.elements[0].fitMode, 'sandwich', 'locked text cannot change fitting');
    fitting.state.elements[0].locked = false;
    fitting.actions.updateCoverElementField('fitMode', 'width');
    assert.ok(alerts.length >= 2, 'invalid modes and locked selections are reported');
    delete context.confirm;
    delete context.alert;
    fitting.dispose();
    assert.ok(publishing.indexOf('id="coverInputFitMode"') > publishing.indexOf('id="coverInputAlign"'),
        'Text Fitting is below the Weight/Style/Align row');
    for (const mode of ['wrap', 'shrink', 'line', 'grow', 'sandwich']) {
        assert.ok(publishing.includes(`<option value="${mode}">`), `the UI includes ${mode}`);
    }
    console.log('PASS fitting UI changes, container confirmation, suffixes, isolation, undo/redo and save state');
}
const bindingEnd = publishing.indexOf('} = publicationCoverEditor.actions');
const bindingStart = publishing.lastIndexOf('const {', bindingEnd) + 'const {'.length;
const bindings = publishing.slice(bindingStart, bindingEnd).split(',').map(name => name.trim()).filter(Boolean);
assert.deepEqual(bindings.sort(), Object.keys(front.actions).sort(),
    'every extracted action has exactly one single-cover compatibility binding');
const frontLabel = { id: 'coverPreviewZoomLabel', textContent: '' };
const backLabel = { id: 'coverPreviewZoomLabel', textContent: '' };
const frontRoot = makeRoot(frontLabel);
const backRoot = makeRoot(backLabel);
frontLabel.parentNode = frontRoot;
backLabel.parentNode = backRoot;
front.bind(frontRoot);
back.bind(backRoot);
assert.equal(Editor.forElement(frontLabel), front);
assert.equal(Editor.forElement(backLabel), back);
assert.throws(() => front.bind(backRoot), /already belongs/);
assert.throws(() => Editor.forElement({}), /bound editor/);
front.actions.adjustCoverPreviewZoom(0.5);
back.actions.adjustCoverPreviewZoom(-0.2);
assert.equal(frontLabel.textContent, '150%');
assert.equal(backLabel.textContent, '80%');
{
    // A choice of template clears the design before its background loads; every render refreshes Save buttons.
    const rendered = new Editor();
    rendered.actions = context.HOACreateCoverEditorActions(rendered);
    const preview = { id: 'coverBuilderPreview', innerHTML: '', style: {}, setAttribute() {}, addEventListener() {} };
    const previewRoot = makeRoot(preview, 'renderRoot');
    preview.parentNode = previewRoot;
    rendered.bind(previewRoot);
    let refreshes = 0;
    rendered.onStateChanged = () => refreshes++;
    rendered.actions.renderCoverOverlay(null);
    assert.ok(/Select a cover template/.test(preview.innerHTML) && refreshes === 1,
        'rendering an empty preview refreshes the Save buttons');
    rendered.unbind();
}
{
    // Several elements can be selected from the Elements list (as on the canvas) and recolored together.
    const multi = new Editor();
    multi.actions = context.HOACreateCoverEditorActions(multi);
    // The Elements list shows the topmost element first, so its order differs from the stored order.
    const shownOrder = ['title', 'line-c', 'line-b', 'line-a'];
    const rows = shownOrder.map(id => ({ id: '', getAttribute: name => name === 'data-id' ? id : null }));
    const listRoot = {
        id: 'multiRoot', parentNode: {}, isConnected: true,
        querySelectorAll: selector => selector.includes('cover-tree-row') ? rows : [],
        contains: () => false
    };
    multi.bind(listRoot);
    multi.state.elements = [
        { id: 'line-a', type: 'shape', shape: 'rect', color: '#111111', x: 0, y: 0, width: 4, height: 100 },
        { id: 'line-b', type: 'shape', shape: 'rect', color: '#222222', x: 10, y: 0, width: 4, height: 100 },
        { id: 'line-c', type: 'shape', shape: 'rect', color: '#444444', x: 20, y: 0, width: 4, height: 100 },
        { id: 'title', type: 'text', text: 'Title', color: '#333333', x: 0, y: 0, width: 100, height: 20, font: { size: 16 } }
    ];
    const click = (id, mods = {}) => multi.actions.selectCoverElementById(id, { stopPropagation() {}, ...mods });
    click('line-a');
    click('line-b', { metaKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['line-a', 'line-b'], 'Command-click adds a row to the selection');
    const priorConsole = context.console;
    context.console = { log() {}, warn() {}, debug() {}, info() {} };
    multi.actions.updateCoverElementField('color', '#005d9c');
    context.console = priorConsole;
    assert.deepEqual(multi.state.elements.map(el => el.color), ['#005d9c', '#005d9c', '#444444', '#333333'],
        'a color change applies to every selected element and nothing else');
    click('line-b', { metaKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['line-a'], 'Command-click on a selected row removes it');
    click('title');
    click('line-b', { shiftKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['title', 'line-c', 'line-b'],
        'Shift-click selects the rows from the last clicked row to this one, in the order shown');
    click('line-a', { shiftKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['title', 'line-c', 'line-b', 'line-a'],
        'a further Shift-click extends the range from the same starting row');
    click('line-c');
    click('line-a', { shiftKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['line-c', 'line-b', 'line-a'], 'a Shift-click range replaces the selection');
    click('title', { metaKey: true });
    click('line-c', { metaKey: true, shiftKey: true });
    assert.deepEqual([...multi.state.selectedIds].sort(), ['line-a', 'line-b', 'line-c', 'title'],
        'Command-Shift-click adds a range to the selection');
    click('title');
    assert.deepEqual([...multi.state.selectedIds], ['title'], 'a plain click selects only that row');
    multi.selectionAnchor = null;
    multi.state.selectedIds = ['line-c'];
    click('line-a', { shiftKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['line-c', 'line-b', 'line-a'],
        'before any click, a Shift-click range starts at the row already selected');
    multi.unbind();
    // On the canvas each click is preceded by a press that starts a drag; a modified press must keep the selection.
    const overlay = {
        id: 'coverBuilderOverlaySvg',
        viewBox: { baseVal: { width: 100, height: 100 } },
        getBoundingClientRect: () => ({ left: 0, top: 0, width: 100, height: 100 })
    };
    const canvasRoot = makeRoot(overlay, 'canvasRoot');
    overlay.parentNode = canvasRoot;
    multi.bind(canvasRoot);
    const event = (mods = {}) => ({ clientX: 5, clientY: 5, stopPropagation() {}, preventDefault() {}, ...mods });
    const press = (id, mods) => {
        multi.actions.startCoverDrag(event(mods), id);
        multi.actions.endCoverDrag?.();
        multi.actions.handleCoverElementClick(event(mods), id);
    };
    context.console = { log() {}, warn() {}, debug() {}, info() {} };
    press('line-a');
    press('line-b', { shiftKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['line-a', 'line-b'], 'Shift-click on the canvas adds an element');
    press('title', { metaKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['line-a', 'line-b', 'title'], 'Command-click on the canvas adds an element');
    press('line-b', { ctrlKey: true });
    assert.deepEqual([...multi.state.selectedIds], ['line-a', 'title'], 'a modified click on a selected element removes it');
    multi.actions.startCoverDrag(event({ metaKey: true }), 'title');
    multi.drag.moved = true;
    multi.actions.handleCoverElementClick(event({ metaKey: true }), 'title');
    assert.deepEqual([...multi.state.selectedIds], ['line-a', 'title'], 'a Command-drag keeps the dragged element selected');
    press('line-b');
    assert.deepEqual([...multi.state.selectedIds], ['line-b'], 'a plain canvas click selects only that element');
    multi.state.elements = [
        { id: 'text', type: 'text', x: 10, y: 20, width: 40, height: 20, text: 'Title', font: { size: 16 } },
        { id: 'line', type: 'shape', shape: 'line', x: 20, y: 30, width: 20, height: 10, x1: 20, y1: 30, x2: 40, y2: 40 },
        { id: 'polygon', type: 'shape', shape: 'polygon', x: 30, y: 40, width: 10, height: 10,
            points: [{ x: 30, y: 40 }, { x: 40, y: 40 }, { x: 30, y: 50 }] },
        { id: 'image', type: 'image', x: 40, y: 50, width: 20, height: 30 },
        { id: 'path', type: 'shape', shape: 'path', x: 50, y: 60, width: 20, height: 30,
            pathData: 'M0 0L20 30', pathViewW: 20, pathViewH: 30 },
        { id: 'group', type: 'group', x: 60, y: 70, width: 20, height: 30 },
        { id: 'locked', type: 'shape', shape: 'rect', x: 70, y: 80, width: 10, height: 10, locked: true },
        { id: 'other', type: 'shape', shape: 'rect', x: 80, y: 90, width: 10, height: 10 }
    ];
    multi.state.selectedIds = multi.state.elements.slice(0, -1).map(el => el.id);
    multi.state.selectedId = 'text';
    multi.history = [];
    multi.historyIndex = -1;
    const beforeMove = copy(multi.state.elements);
    const selectedBefore = [...multi.state.selectedIds];
    multi.actions.startCoverDrag(event(), 'polygon');
    assert.deepEqual([...multi.state.selectedIds], selectedBefore, 'pressing a selected element preserves the whole selection');
    multi.actions.handleCoverPointerMove(event({ clientX: 15, clientY: 12 }));
    multi.actions.handleCoverPointerMove(event({ clientX: 25, clientY: 17 }));
    const afterMove = copy(multi.state.elements);
    for (let i = 0; i < 6; i++) {
        assert.equal(afterMove[i].x, beforeMove[i].x + 20, `${afterMove[i].id} moves by the same horizontal delta`);
        assert.equal(afterMove[i].y, beforeMove[i].y + 12, `${afterMove[i].id} moves by the same vertical delta`);
        assert.equal(afterMove[i].width, beforeMove[i].width);
        assert.equal(afterMove[i].height, beforeMove[i].height);
    }
    assert.deepEqual([afterMove[1].x1, afterMove[1].y1, afterMove[1].x2, afterMove[1].y2], [40, 42, 60, 52]);
    assert.deepEqual(afterMove[2].points, [{ x: 50, y: 52 }, { x: 60, y: 52 }, { x: 50, y: 62 }]);
    assert.equal(afterMove[4].pathData, beforeMove[4].pathData);
    assert.equal(afterMove[6].x, beforeMove[6].x, 'locked elements do not move');
    assert.deepEqual(afterMove[7], beforeMove[7], 'unselected elements do not change');
    multi.actions.endCoverDrag();
    multi.actions.handleCoverElementClick(event(), 'polygon');
    assert.deepEqual([...multi.state.selectedIds], selectedBefore, 'the trailing click does not collapse a dragged selection');
    multi.actions.undoCoverChange();
    assert.deepEqual(copy(multi.state.elements).map(el => [el.x, el.y]), beforeMove.map(el => [el.x, el.y]), 'one undo restores the entire move');
    multi.actions.redoCoverChange();
    assert.deepEqual(copy(multi.state.elements).map(el => [el.x, el.y]), afterMove.map(el => [el.x, el.y]), 'one redo restores the entire move');
    multi.actions.startCoverDrag(event({ metaKey: true }), 'text');
    multi.actions.handleCoverPointerMove(event({ clientX: 25, clientY: 9, metaKey: true }));
    multi.actions.endCoverDrag();
    for (let i = 0; i < 6; i++) {
        assert.equal(multi.state.elements[i].x, afterMove[i].x + 20, 'Command constrains the entire selection horizontally');
        assert.equal(multi.state.elements[i].y, afterMove[i].y);
    }
    const beforeShift = copy(multi.state.elements);
    multi.actions.startCoverDrag(event({ shiftKey: true }), 'polygon');
    multi.actions.handleCoverPointerMove(event({ clientX: 8, clientY: 25, shiftKey: true }));
    for (let i = 0; i < 6; i++) {
        assert.equal(multi.state.elements[i].x, beforeShift[i].x, 'Shift constrains the whole selection vertically');
        assert.equal(multi.state.elements[i].y, beforeShift[i].y + 20);
    }
    multi.actions.handleCoverPointerMove(event({ clientX: 35, clientY: 26, shiftKey: true }));
    assert.equal(multi.state.elements[0].x, beforeShift[0].x, 'the chosen axis stays fixed while Shift is held');
    multi.actions.handleCoverPointerMove(event({ clientX: 35, clientY: 26 }));
    assert.equal(multi.state.elements[0].x, beforeShift[0].x + 30, 'releasing Shift restores free movement');
    multi.actions.handleCoverPointerMove(event({ clientX: 35, clientY: 26, shiftKey: true }));
    assert.equal(multi.state.elements[0].y, beforeShift[0].y, 'pressing Shift again chooses the current dominant axis');
    multi.actions.endCoverDrag();
    multi.actions.handleCoverElementClick(event({ shiftKey: true }), 'polygon');
    assert.deepEqual([...multi.state.selectedIds], selectedBefore, 'Shift-drag keeps the entire selection');
    const beforeResize = copy(multi.state.elements);
    multi.actions.startCoverDrag(event(), 'text', 'se');
    multi.actions.handleCoverPointerMove(event({ clientX: 15, clientY: 10 }));
    multi.actions.endCoverDrag();
    assert.equal(multi.state.elements[0].width, beforeResize[0].width + 10, 'resize handles resize only their own element');
    assert.deepEqual(copy(multi.state.elements.slice(1)), beforeResize.slice(1));
    multi.actions.startCoverDrag(event(), 'other');
    multi.actions.handleCoverPointerMove(event({ clientX: 15, clientY: 10 }));
    multi.actions.endCoverDrag();
    assert.deepEqual([...multi.state.selectedIds], ['other'], 'dragging an unselected element starts a new selection');
    context.console = priorConsole;
    multi.unbind();
    console.log('PASS multi-selection recoloring, dragging, geometry, axis constraint, resize and undo/redo');
}
assert.equal(front.state.previewZoom, 1.5);
assert.equal(back.state.previewZoom, 0.8);
front.actions.toggleCoverAspectLock();
assert.equal(front.state.aspectLocked, false);
assert.equal(back.state.aspectLocked, true);
front.actions.pushCoverHistory();
assert.equal(front.history.length, 1);
assert.equal(back.history.length, 0);
const eventListeners = [];
context.window = {
    addEventListener(type, handler) { eventListeners.push({ type, handler }); },
    removeEventListener(type, handler) {
        const index = eventListeners.findIndex(entry => entry.type === type && entry.handler === handler);
        if (index >= 0) eventListeners.splice(index, 1);
    }
};
front.actions.ensureCoverDragListeners();
back.actions.ensureCoverDragListeners();
assert.equal(eventListeners.length, 6, 'each editor owns its three pointer handlers');
front.reset();
front.actions.ensureCoverDragListeners();
assert.equal(eventListeners.length, 6, 'reset does not duplicate pointer listeners');
front.unbind();
assert.equal(eventListeners.length, 3, 'closing front leaves back pointer handlers intact');
assert.throws(() => Editor.forElement(frontLabel), /bound editor/);
assert.equal(Editor.forElement(backLabel), back);
back.unbind();
assert.equal(eventListeners.length, 0);
assert.ok(/HOACoverEditor\.forElement\(this\)\.actions\.updateCoverElementField/.test(publishing));
assert.ok(/HOACoverEditor\.forElement\(this\)\.actions\.startCoverDrag/.test(actionSource));
console.log('PASS independent action closures, DOM ownership, zoom, history, aspect controls, and pointer cleanup');

(async () => {
    const backgroundOnlyUrl = 'data:image/svg+xml;base64,PHN2Zy8+';
    const backgroundOnlyEditor = {
        currentTemplate: 'local-static.svg',
        previewCleared: false,
        savedTemplate: '',
        previewVersion: 0,
        templateSource: null,
        state: { elements: [], background: null },
        sessionGuard: () => () => true
    };
    let renderedBackground = null;
    const backgroundOnlyContext = vm.createContext({
        publicationCoverEditor: backgroundOnlyEditor,
        ACCENT_DEFAULT: '#336699',
        getElementValue: () => '',
        loadCoverTemplateBackground: async () => ({
            dataUrl: backgroundOnlyUrl,
            width: 600,
            height: 800,
            svgDoc: {
                documentElement: { tagName: 'svg', getAttribute: () => null },
                querySelectorAll: () => [],
                querySelector: () => null,
                getElementById: () => null
            }
        }),
        parseCoverTemplateLocation: () => ({ source: 'author' }),
        extractOverlayElements: () => [],
        findCoverPhotoNode: () => null,
        normalizeCoverElements: elements => elements,
        renderCoverElementList() {},
        updateAddElementAvailability() {},
        renderCoverOverlay: background => { renderedBackground = background; },
        window: {},
        console
    });
    vm.runInContext(`async ${actionFunction('updateCoverTemplatePreview')}`, backgroundOnlyContext);
    await backgroundOnlyContext.updateCoverTemplatePreview();
    assert.equal(backgroundOnlyEditor.state.elements.length, 0, 'static cover SVGs may have no editable overlay elements');
    assert.equal(renderedBackground?.dataUrl, backgroundOnlyUrl,
        'static cover SVG background still renders when no overlay group exists');
    console.log('PASS static SVG background renders without editable overlay elements');
    let explicitOverlay = false;
    backgroundOnlyContext.parseCoverTemplateLocation = () => ({ source: 'shared' });
    const loadBackgroundOnly = backgroundOnlyContext.loadCoverTemplateBackground;
    backgroundOnlyContext.loadCoverTemplateBackground = async () => {
        const bg = await loadBackgroundOnly();
        bg.svgDoc.querySelector = selector =>
            explicitOverlay && selector === '#hoakit-overlays' ? {} : null;
        return bg;
    };
    explicitOverlay = true;
    renderedBackground = null;
    await backgroundOnlyContext.updateCoverTemplatePreview();
    assert.equal(renderedBackground?.dataUrl, backgroundOnlyUrl,
        'global templates with explicit overlays use the group-preserving import path');
    backgroundOnlyContext.parseCoverTemplateLocation = () => ({ source: 'author' });
    backgroundOnlyContext.extractOverlayElements = () => [{ id: 'title', type: 'text' }];
    backgroundOnlyContext.applyCoverTextFromDialog = async () => {};
    backgroundOnlyContext.hydratePhotoFrameFromSvg = () => null;
    backgroundOnlyContext.filterElementsAgainstBackground = elements => elements;
    backgroundOnlyContext.maybeApplyAccentPaletteToElements = async () => {};
    backgroundOnlyContext.ensureCoverHistoryInitialized = () => {};
    backgroundOnlyContext.hoaFetch = async () => ({ ok: true });
    backgroundOnlyContext.coverRebuildBackgroundSvg = () => {
        backgroundOnlyEditor.state.background = { dataUrl: 'reconstructed-photo' };
    };
    backgroundOnlyEditor.state.photoHref = 'saved-photo.jpg';
    await backgroundOnlyContext.updateCoverTemplatePreview();
    assert.equal(renderedBackground.dataUrl, 'reconstructed-photo',
        'preview renders the rebuilt background with the saved photo, not the original template background');
    backgroundOnlyEditor.state.photoHref = '';
    backgroundOnlyEditor.state.elements = [];
    backgroundOnlyContext.parseCoverTemplateLocation = () => ({ source: 'shared' });
    assert.match(publishFunction('initializePublicationPropertiesForm'),
        /state\.photoHref = resolveDocumentCoverAssetUrl\(storedHref \|\| docLocalHref\)/,
        'a saved photo URL is preferred over an incompatible file proxy');
    let legacySeeded = false;
    backgroundOnlyContext.seedElementsFromSvg = async () => {
        legacySeeded = true;
        backgroundOnlyEditor.previewVersion++;
    };
    explicitOverlay = false;
    backgroundOnlyEditor.sessionGuard = () => {
        const version = backgroundOnlyEditor.previewVersion;
        return () => version === backgroundOnlyEditor.previewVersion;
    };
    await backgroundOnlyContext.updateCoverTemplatePreview();
    assert.equal(legacySeeded, true, 'global templates without explicit overlays keep legacy seeding');

    const pending = [];
    context.fullYamlObjectForModal = {};
    context.getElementValue = id => ({
        modal_yamlAuthor: 'Jane Director', modal_yamlAuthorPosition: 'Board President',
        modal_yamlAuthorPreview: 'Jane Director, Board President'
    })[id] || '';
    front.state.elements = ['author', 'position', 'byline'].map(field => ({
        id: field, field, type: 'text', text: field[0].toUpperCase() + field.slice(1)
    }));
    await front.actions.applyCoverTextFromDialog();
    assert.deepEqual(front.state.elements.map(el => el.text),
        ['Jane Director', 'Board President', 'Jane Director, Board President']);
    assert.deepEqual(front.actions.coverElementsForTemplate(front.state.elements).map(el => el.text),
        ['Author', 'Position', 'Byline'], 'new publication fields restore reusable placeholders');
    const getValue = context.getElementValue;
    let firmValue = 'Example Firm';
    context.getElementValue = id => id === 'modal_yamlFirm' ? firmValue : getValue(id);
    const firmElement = { id: 'Firm-accent-dark', type: 'text', text: 'Firm' };
    await front.actions.applyCoverTextFromDialog({ elements: [firmElement] });
    assert.equal(firmElement.text, 'Example Firm', 'Firm is populated from Publication Properties');
    assert.equal(front.actions.coverElementsForTemplate([firmElement])[0].text, 'Firm',
        'reusable artwork retains the Firm placeholder');
    firmValue = '';
    await front.actions.applyCoverTextFromDialog({ elements: [firmElement] });
    assert.equal(firmElement.text, '', 'clearing Firm clears the linked cover field');
    await front.actions.applyCoverTextFromDialog({
        elements: [firmElement], values: { firm: '{assn_name} Firm' },
        evaluateText: async text => text.replace('{assn_name}', 'Example'), allowEmpty: true
    });
    assert.equal(firmElement.text, 'Example Firm', 'runtime Firm values evaluate expressions');
    context.getElementValue = getValue;
    front.state.selectedId = 'author';
    front.state.selectedIds = ['author'];
    front.actions.updateCoverElementField('text', 'An override');
    assert.equal(front.state.elements[0].textOverride, true);
    front.actions.updateCoverElementField('text', '');
    assert.equal(front.state.elements[0].textOverride, false, 'clearing releases a publication-field override');
    await front.actions.applyCoverTextFromDialog();
    assert.equal(front.state.elements[0].text, 'Jane Director', 'reloading text restores the publication value');
    front.state.elements[0].text = '';
    front.state.elements[0].textOverride = true;
    await front.actions.applyCoverTextFromDialog();
    assert.equal(front.state.elements[0].text, 'Jane Director', 'legacy empty overrides restore the publication value');
    assert.equal(front.state.elements[0].textOverride, false);
    front.state.elements.push({ id: 'fixed-text', type: 'text', text: 'Original artwork text' });
    front.state.selectedId = 'fixed-text';
    front.state.selectedIds = ['fixed-text'];
    front.actions.updateCoverElementField('text', 'Replacement');
    front.actions.updateCoverElementField('text', '   ');
    await front.actions.applyCoverTextFromDialog();
    assert.equal(front.state.elements.at(-1).text, 'Original artwork text', 'clearing restores unlinked artwork text');
    const listeners = new Map();
    let bylineVersion = 0;
    let rendered = 0;
    let refreshed = 0;
    const liveEditors = [0, 1].map(() => ({
        state: { background: {}, elements: [{ text: '' }], dirty: false },
        actions: {
            async applyCoverTextFromDialog() {
                assert.ok(bylineVersion > 0, 'composite byline updates before cover substitution');
                this.editor.state.elements[0].text = `Byline ${bylineVersion}`;
            },
            renderCoverOverlay() { rendered++; }
        }
    }));
    liveEditors.forEach(editor => { editor.actions.editor = editor; });
    const liveContext = vm.createContext({
        document: { getElementById: id => ({ addEventListener: (event, callback) => listeners.set(id, callback) }) },
        publicationCoverEditor: liveEditors[0], publicationCoverBackEditor: liveEditors[1],
        updateAuthorPreview() { bylineVersion++; },
        refreshCatalogSyncBadgeFromForm() { refreshed++; }
    });
    vm.runInContext(publishing.slice(publishing.indexOf('                const textFields ='),
        publishing.indexOf('                // Explicit palette instructions')), liveContext);
    for (const field of ['Author', 'AuthorPosition', 'AuthorPrefix', 'AuthorSuffix', 'AuthorOrganization']) {
        liveEditors.forEach(editor => { editor.state.dirty = false; });
        await listeners.get(`modal_yaml${field}`)();
        assert.ok(liveEditors.every(editor => editor.state.dirty), `${field} updates both cover designs`);
    }
    assert.equal(rendered, 10);
    assert.equal(refreshed, 5);
    liveEditors.forEach(editor => { editor.state.dirty = false; });
    await listeners.get('modal_yamlTitle')();
    assert.ok(liveEditors.every(editor => !editor.state.dirty), 'unchanged metadata keeps covers clean');
    liveEditors[1].state.background = null;
    await listeners.get('modal_yamlAuthor')();
    assert.equal(liveEditors[1].state.dirty, false, 'a cover that has not been loaded stays clean');
    console.log('PASS Author/Position and composite byline live updates preserve independent cover dirty state');
    context.getElementValue = id => id === 'modal_yamlTitle' ? '{assn_name}' : '';
    context.evalExpressions = () => new Promise(resolve => pending.push(resolve));
    front.state.elements = [{ id: 'title', type: 'text', text: 'Front' }];
    back.state.elements = [{ id: 'title', type: 'text', text: 'Back' }];
    const frontUpdate = front.actions.applyCoverTextFromDialog();
    const backUpdate = back.actions.applyCoverTextFromDialog();
    assert.equal(pending.length, 2);
    pending[1]('Back Association');
    await backUpdate;
    assert.equal(back.state.elements[0].text, 'Back Association');
    assert.equal(front.state.elements[0].text, 'Front');
    pending[0]('Front Association');
    await frontUpdate;
    assert.equal(front.state.elements[0].text, 'Front Association');
    assert.equal(back.state.elements[0].text, 'Back Association');
    front.state.elements[0].text = 'My custom cover title';
    front.state.elements[0].textOverride = true;
    const overriddenUpdate = front.actions.applyCoverTextFromDialog();
    pending.pop()('Publication title must not replace custom wording');
    await overriddenUpdate;
    assert.equal(front.state.elements[0].text, 'My custom cover title', 'manual cover override survives publication metadata refresh');
    front.state.elements[0].textOverride = false;
    const linkedTitle = front.state.elements[0];
    front.state.elements = ['title', 'subtitle', 'date', 'byline', 'custom'].map(field => ({
        id: field, field, type: 'text', text: 'Custom ' + field, textOverride: true
    }));
    const allOverridesUpdate = front.actions.applyCoverTextFromDialog();
    pending.pop()('Default title');
    await allOverridesUpdate;
    for (const element of front.state.elements) {
        assert.equal(element.text, 'Custom ' + element.field, 'all manually edited text fields survive metadata refresh');
    }
    const templateElements = front.actions.coverElementsForTemplate(front.state.elements);
    for (const field of ['title', 'subtitle', 'date', 'byline']) {
        const element = templateElements.find(item => item.field === field);
        assert.equal(element.text, field[0].toUpperCase() + field.slice(1), 'template restores a linked field placeholder');
        assert.equal(element.textOverride, false, 'template restores the field binding');
        assert.equal(front.state.elements.find(item => item.field === field).text, 'Custom ' + field,
            'template preparation does not alter the current cover');
    }
    assert.equal(templateElements.find(item => item.field === 'custom').text, 'Custom custom',
        'unlinked manual text remains unchanged');
    const editedField = {
        id: 'title', field: 'title', type: 'text', text: 'Test association',
        originalText: 'Previous test association', templatePlaceholder: '{assn_name}',
        x: 42, y: 17, width: 200, rotation: 15, font: { family: 'Serif', size: 24 }
    };
    const [savedField] = front.actions.coverElementsForTemplate([editedField]);
    assert.equal(savedField.text, '{assn_name}', 'the original expression is restored');
    assert.equal(savedField.originalText, '{assn_name}', 'saved metadata does not retain the old profile text');
    assert.equal(savedField.x, 42);
    assert.equal(savedField.y, 17);
    assert.equal(savedField.width, 200);
    assert.equal(savedField.rotation, 15);
    assert.deepEqual(savedField.font, { family: 'Serif', size: 24 });
    assert.equal(editedField.originalText, 'Previous test association', 'the live editor is not modified');
    vm.runInContext(fs.readFileSync(path.join(root, 'js/template-balanced-expressions.js'), 'utf8'), context);
    context.findBalancedExpressions = context.window.HOATemplateBalancedExpressions.find;
    const [legacyField] = front.actions.coverElementsForTemplate([{
        ...editedField, originalText: 'For {assn_name}', templatePlaceholder: null
    }]);
    assert.equal(legacyField.text, 'For {assn_name}', 'a legacy field retains its original expression');
    assert.equal(legacyField.originalText, 'For {assn_name}');
    context.getElementValue = id => id === 'modal_yamlTitle' ? 'Publication title' : '';
    context.evalExpressions = async (_profile, _context, source) => source.replace('{assn_name}', 'Current association');
    front.state.elements = [legacyField];
    await front.actions.applyCoverTextFromDialog();
    assert.equal(front.state.elements[0].text, 'For Current association',
        'reopened expressions use the current profile rather than the publication title');
    assert.equal(front.actions.coverElementsForTemplate(front.state.elements)[0].text, 'For {assn_name}',
        'the reusable expression survives preview evaluation');
    const snapshotValues = { title: '', subtitle: '', date: '', byline: '', author: '', position: '' };
    await front.actions.applyCoverTextFromDialog({
        values: snapshotValues,
        evaluateText: async source => source.replace('{assn_name}', 'Snapshot association'),
        allowEmpty: true
    });
    assert.equal(front.state.elements[0].text, 'For Snapshot association', 'isolated evaluation uses the supplied profile');
    front.state.elements = [{ id: 'title', field: 'title', type: 'text', text: 'Previous profile', templatePlaceholder: 'Title' }];
    await front.actions.applyCoverTextFromDialog({ values: snapshotValues, evaluateText: async source => source, allowEmpty: true });
    assert.equal(front.state.elements[0].text, '', 'empty profile fields cannot retain old cover text');
    await assert.rejects(front.actions.applyCoverTextFromDialog({
        values: snapshotValues, evaluateText: async () => { throw new Error('Invalid expression'); }, allowEmpty: true
    }), /Invalid expression/);
    let finishAbortedEvaluation;
    const abortedEvaluation = new Promise(resolve => { finishAbortedEvaluation = resolve; });
    const abortController = new AbortController();
    front.state.elements = [{ id: 'title', field: 'title', type: 'text', text: 'Before timeout' }];
    const abortedUpdate = front.actions.applyCoverTextFromDialog({
        values: snapshotValues, evaluateText: () => abortedEvaluation, signal: abortController.signal
    });
    abortController.abort();
    finishAbortedEvaluation('Late response');
    await abortedUpdate;
    assert.equal(front.state.elements[0].text, 'Before timeout', 'timed-out evaluation cannot change the cover later');
    context.getElementValue = id => id === 'modal_yamlTitle' ? '{assn_name}' : '';
    context.evalExpressions = () => new Promise(resolve => pending.push(resolve));
    front.state.elements = [linkedTitle];
    const staleUpdate = front.actions.applyCoverTextFromDialog();
    front.reset();
    front.state.elements = [{ id: 'title', type: 'text', text: 'New session' }];
    pending[2]('Old session');
    await staleUpdate;
    assert.equal(front.state.elements[0].text, 'New session', 'late evaluation cannot overwrite a reset editor');
    front.bind(makeRoot(frontLabel));
    const closedUpdate = front.actions.applyCoverTextFromDialog();
    front.unbind();
    pending[3]('Closed dialog');
    await closedUpdate;
    assert.equal(front.state.elements[0].text, 'New session', 'late evaluation cannot overwrite a closed editor');
    const obsoletePreviewUpdate = front.actions.applyCoverTextFromDialog();
    front.previewVersion++;
    pending[4]('Obsolete preview');
    await obsoletePreviewUpdate;
    assert.equal(front.state.elements[0].text, 'New session', 'a newer preview invalidates older text evaluation');
    console.log('PASS reversed async completion, independent text evaluation, and reset/close session guards');

    const pickerStart = publishing.indexOf('async function openCoverImageBrowser(');
    const pickerEnd = publishing.indexOf('\n    }', pickerStart);
    vm.runInContext(publishing.slice(pickerStart, pickerEnd + 6), context);
    const storage = new Map([['isAuthorMode', 'true'], ['currentPath', 'previous/'], ['currentPathFile', 'previous/file']]);
    context.HOAWorkspaceStorage = {
        getItem: key => storage.get(key) ?? null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: key => storage.delete(key)
    };
    context.window.HOA_CONFIG = { url_path_file_utils: '/files', session: { authorId: '1' } };
    context.fields = { assn_ID: { value: 'association' } };
    context.getLastPublicationSelection = () => ({ publicationName: 'Fixture' });
    let pickerOptions;
    context.showImageSelectionDialog = async (source, options) => { pickerOptions = options; };
    const pickerEditor = new Editor();
    let pickerRenders = 0;
    pickerEditor.actions = {
        coverRebuildBackgroundSvg() {},
        renderCoverOverlay() { pickerRenders++; },
        renderCoverElementList() {},
        pushCoverHistory() {}
    };
    pickerEditor.state.elements = [{ id: 'photo' }];
    await context.openCoverImageBrowser('photo', pickerEditor);
    await context.window.imagePickerOverride({ absolutePath: 'Fixture/images-md/photo.png' });
    assert.equal(pickerEditor.state.photoLocalPath, 'Fixture/images-md/photo.png');
    assert.equal(pickerRenders, 1, 'image picker renders the originating editor');
    assert.equal(front.state.photoLocalPath, '');
    assert.equal(storage.get('currentPath'), 'previous/');
    assert.equal(context.window.imagePickerOverride, null);
    await context.openCoverImageBrowser('photo', pickerEditor);
    const closedPickerSelection = context.window.imagePickerOverride;
    pickerOptions.onClose();
    assert.equal(storage.get('currentPath'), 'previous/', 'closing the picker restores the workspace path');
    assert.equal(storage.get('currentPathFile'), 'previous/file');
    assert.equal(context.window.imagePickerOverride, null);
    await closedPickerSelection({ absolutePath: 'Fixture/images-md/closed.png' });
    assert.equal(pickerEditor.state.photoLocalPath, 'Fixture/images-md/photo.png',
        'a selection completing after the picker closes cannot alter the cover');
    context.showImageSelectionDialog = async () => false;
    await context.openCoverImageBrowser('photo', pickerEditor);
    assert.equal(storage.get('currentPath'), 'previous/', 'a picker load failure restores the workspace path');
    assert.equal(context.window.imagePickerOverride, null);
    context.showImageSelectionDialog = async (source, options) => { pickerOptions = options; };
    await context.openCoverImageBrowser('photo', pickerEditor);
    const stalePicker = context.window.imagePickerOverride;
    pickerEditor.reset();
    pickerEditor.state.elements = [{ id: 'photo' }];
    await stalePicker({ absolutePath: 'Fixture/images-md/obsolete.png' });
    assert.equal(pickerEditor.state.photoLocalPath, '');
    assert.equal(pickerRenders, 1, 'stale image selection cannot render a reset editor');
    assert.equal(storage.get('currentPath'), 'previous/');
    console.log('PASS originating-editor image picker, path restoration, and stale selection cancellation');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
