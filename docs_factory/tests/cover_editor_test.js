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
const actionSource = fs.readFileSync(path.join(root, 'js/cover-editor-actions.js'), 'utf8');
const actionFunction = name => {
    const from = actionSource.indexOf(`function ${name}(`);
    const lineStart = actionSource.lastIndexOf('\n', from) + 1;
    const indentation = actionSource.slice(lineStart, from).match(/^ */)[0];
    const to = actionSource.indexOf(`\n${indentation}}`, from);
    assert.ok(from > 0 && to > from);
    return actionSource.slice(from, to + indentation.length + 2);
};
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
assert.equal(textUndo.prevented, undefined, 'a field whose value was never applied keeps its own undo');
integration.rememberCommittedFieldValue(input);
input.value = '151';
const typingUndo = keyEvent('z', input);
integration.handleCoverEditorKeydown(typingUndo);
assert.equal(typingUndo.prevented, undefined, 'unapplied typing in a field is undone by the field');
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
    function saveCoverBackAsTemplate() { calls.push('back template'); }`, routing);
['saveCoverDesign', 'saveCoverDesignAsTemplate'].forEach(name => vm.runInContext(publishFunction(name), routing));
vm.runInContext(`saveCoverDesign(publicationCoverEditor); saveCoverDesign(publicationCoverBackEditor);
    saveCoverDesignAsTemplate(publicationCoverEditor); saveCoverDesignAsTemplate(publicationCoverBackEditor);`, routing);
assert.deepEqual([...routing.calls], ['front save', 'back save', 'front template', 'back template'],
    'each design\'s buttons save that design');

(async () => {
    const downloads = vm.createContext({ URL, window: { location: { origin: 'https://proaccess:8890' } }, setTimeout });
    vm.runInContext(publishFunction('coverFileNameFromUrl'), downloads);
    vm.runInContext(`async ${publishFunction('downloadCoverPdf')}`, downloads);
    vm.runInContext(`var COVER_PDF_DOWNLOAD_API = '/download'; var alerts = [], requests = [], backChecked = true;
        var getCheckboxValue = () => backChecked;
        var getLastPublicationSelection = () => ({ publicationName: 'Binder' });
        var getCoverRuntimeContext = () => ({ assnId: '' });
        var showAlert = a => alerts.push(a);
        var document = { getElementById: () => null };
        var fetch = async (url, init) => { requests.push(JSON.parse(init.body)); return { ok: false, json: async () => ({ error: 'stop' }) }; };
        var publicationCoverEditor = { currentTemplate: 'front.svg', state: { background: {}, dirty: false } };
        var publicationCoverBackEditor = { currentTemplate: 'cover/back.svg', state: { background: {}, dirty: false } };
        var fullYamlObjectForModal = { cover: { output_pdf: 'https://proaccess:8890/docs_factory/authorfiles/1/templates/Binder/cover/Binder%20front.pdf' },
            cover_pages: [{ id: 'back', template: 'cover/back.svg', output_pdf: 'cover/cover-back-1.pdf' }] };`, downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.alerts.length, 1, 'a failed request is reported');
    assert.deepEqual(JSON.parse(JSON.stringify(downloads.requests[0])),
        { publication: 'Binder', front_pdf: 'Binder front.pdf', back_pdf: 'cover-back-1.pdf', assn_id: '' },
        'the saved front and back PDFs are requested by file name');
    vm.runInContext('backChecked = false; requests.length = 0; alerts.length = 0;', downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.requests[0].back_pdf, '', 'the back is left out when Include cover back is unchecked');
    vm.runInContext(`backChecked = true; requests.length = 0; alerts.length = 0;
        publicationCoverEditor.state.dirty = true; publicationCoverBackEditor.currentTemplate = 'cover/other.svg';`, downloads);
    await downloads.downloadCoverPdf();
    assert.equal(downloads.requests.length, 0, 'unsaved designs are not downloaded');
    assert.ok(/front cover has unsaved changes/.test(downloads.alerts[0].message) &&
        /back cover has unsaved changes/.test(downloads.alerts[0].message), 'the user is told which design to save');
    console.log('PASS per-design Save buttons, retired raster controls, and Download Cover PDF');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});

vm.runInContext(actionSource, context);
const front = new Editor();
const back = new Editor();
front.actions = context.HOACreateCoverEditorActions(front);
back.actions = context.HOACreateCoverEditorActions(back);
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
    context.localStorage = {
        getItem: key => storage.get(key) ?? null,
        setItem: (key, value) => storage.set(key, value),
        removeItem: key => storage.delete(key)
    };
    context.window.HOA_CONFIG = { url_path_file_utils: '/files', session: { authorId: '1' } };
    context.fields = { assn_ID: { value: 'association' } };
    context.getLastPublicationSelection = () => ({ publicationName: 'Fixture' });
    context.showImageSelectionDialog = async () => {};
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
