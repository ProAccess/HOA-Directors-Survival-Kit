const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const generate = fs.readFileSync(path.join(__dirname, '../../pages/generate.php'), 'utf8');
const start = source.indexOf("            if (getCurrentModeForStorage() !== 'author' && yamlData.cover_enabled");
const end = source.indexOf('            yamlData = await ensurePublicationPropertiesAuthorDefaults', start);
assert.ok(start >= 0 && end > start);
const helperStart = generate.indexOf('    function markdownBodyIsEmpty(');
const helperEnd = generate.indexOf('    async function handoffCoverOnlyPublication(', helperStart);
let mode = 'normal';
let content = '';
const context = vm.createContext({
    getCurrentModeForStorage: () => mode,
    loadTemplateContent: async () => content,
    selectedMdFile: 'Cover/Cover.md',
});
vm.runInContext(generate.slice(helperStart, helperEnd), context);
const detect = () => vm.runInContext(`(async () => { ${source.slice(start, end)} })()`, context);

{
    const setupStart = source.indexOf("const body = dlgEl.querySelector('.modal-body');");
    const setupEnd = source.indexOf('publicationCoverEditor.bind(dlgEl);', setupStart);
    assert.ok(setupStart >= 0 && setupEnd > setupStart);
    const content = {};
    const body = {
        firstChild: content,
        children: [content],
        insertBefore(node, before) { this.children.splice(this.children.indexOf(before), 0, node); },
    };
    const makeElement = () => ({
        style: {},
        addEventListener(_type, callback) { this.click = callback; },
    });
    let closed = false;
    const setup = vm.createContext({
        dlgEl: { querySelector: () => body },
        document: { createElement: makeElement },
        closeDialog: () => { closed = true; },
    });
    vm.runInContext(source.slice(setupStart, setupEnd), setup);
    const [button, form] = body.children;
    assert.equal(button.textContent, '← Return');
    assert.equal(button.id, 'publicationPropertiesReturn');
    assert.equal(button.style.padding, '10px 0 0 5px');
    assert.equal(form, content, 'Return appears before the form, outside the header');
    assert.ok(source.includes('.modal-header .close, #publicationPropertiesReturn'),
        'Return is disabled while publication properties are saved');
    button.click({});
    assert.equal(closed, true, 'Return still closes the dialog');
}

async function run() {
    for (const body of ['', ' \r\n', '---\ntitle: Cover\n---\n']) {
        content = body;
        context.yamlData = { cover_enabled: true, cover_template: 'cover.svg', allow_ai_enhancement: true };
        await detect();
        assert.equal(context.yamlData.coverOnly, true, 'cover-only detection is independent of AI permission');
    }
    content = 'Document body';
    await detect();
    assert.equal(context.yamlData.coverOnly, false);
    mode = 'author';
    context.yamlData = { cover_template: 'cover.svg' };
    content = '';
    await detect();
    assert.equal(context.yamlData.coverOnly, undefined, 'author controls remain unchanged');
    mode = 'normal';
    context.yamlData = { cover_enabled: false, cover_template: 'cover.svg' };
    await detect();
    assert.equal(context.yamlData.coverOnly, undefined, 'disabled cover does not hide body controls');
    context.yamlData = { cover_template: 'cover.svg' };
    content = null;
    await assert.rejects(detect(), /Cannot read publication content/);
    const wrapper = source.indexOf('<div id="modal_bodyDocumentSettings"');
    const sectionEnd = source.indexOf('Special Author Overrides', wrapper);
    assert.ok(wrapper > source.indexOf('id="modal_yamlDate"'));
    for (const id of ['tocControls', 'indexControls', 'sectionControls']) {
        const index = source.indexOf(`id="${id}"`, wrapper);
        assert.ok(index > wrapper && index < sectionEnd);
    }
    assert.ok(source.includes("getCurrentModeForStorage() !== 'author' && yamlData.coverOnly ? 'hidden' : ''"));
    assert.ok(source.includes('id="modal_authorOverridesSettings" ${getCurrentModeForStorage() === \'author\' ? \'\' : \'hidden\'}'));
    const saveStart = source.indexOf('// Special author overrides (optional, template-level)');
    const saveEnd = source.indexOf('            savePublicationTocSetting(', saveStart);
    const saveOverrides = source.slice(saveStart, saveEnd);
    const original = { enabled: true, budget: { operating_pct: 75, reserves_pct: 25 }, extra: 'preserve' };
    const saveContext = vm.createContext({
        authorProperties: false,
        yamlData: { special_author_overrides: original },
        templateSettingsSave: null,
        getCheckboxValue: () => false,
        getElementValue: (_id, fallback) => fallback,
    });
    vm.runInContext(saveOverrides, saveContext);
    assert.equal(saveContext.yamlData.special_author_overrides, original, 'normal save leaves hidden author overrides untouched');
    saveContext.authorProperties = true;
    vm.runInContext(saveOverrides, saveContext);
    assert.equal(saveContext.yamlData.special_author_overrides.enabled, false, 'author save still updates overrides');
    console.log('PASS normal-mode cover-only Properties detection, body/author preservation, and explicit failures');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
