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
    const formStart = source.indexOf('    function createPublicationPropertiesModalContent(');
    const formEnd = source.indexOf('    function handleCoverBackEnabledToggle(', formStart);
    assert.ok(formStart >= 0 && formEnd > formStart);
    const formContext = vm.createContext({
        getCatalogMetadataForSelection: () => ({}),
        computeCatalogSyncStatus: () => ({ inSync: true, mismatches: [] }),
        getCurrentModeForStorage: () => mode,
    });
    vm.runInContext(source.slice(formStart, formEnd), formContext);
    for (mode of ['normal', 'author']) {
        for (const coverOnly of [false, true]) {
            const html = formContext.createPublicationPropertiesModalContent('Example', 'pdf', { coverOnly }, 'Example/test.md')
                .replace(/<!--[\s\S]*?-->/g, '');
            let depth = 0;
            for (const tag of html.matchAll(/<\/?div\b[^>]*>/gi)) {
                depth += /^<\/div/i.test(tag[0]) ? -1 : 1;
                assert.ok(depth >= 0, 'Properties markup must not close a dialog container');
            }
            assert.equal(depth, 0, `${mode} properties markup must close its containers before the dialog footer`);
        }
    }
    mode = 'normal';
}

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
        setAttribute() {},
        addEventListener(_type, callback) { this.click = callback; },
    });
    const header = { children: [], appendChild(node) { this.children.push(node); } };
    let closed = false;
    const setup = vm.createContext({
        dlgEl: { querySelector: selector => selector === '.modal-header' ? header : selector === '.modal-body' ? body : null },
        document: { createElement: makeElement },
        publicationCoverEditor: {},
        closeDialog: () => { closed = true; },
    });
    vm.runInContext(source.slice(setupStart, setupEnd), setup);
    assert.match(header.children[0].innerHTML, /processing\.gif" alt="" width="24" height="24"/,
        'Initialization status displays the existing processing animation');
    assert.match(header.children[0].innerHTML, /Loading publication properties and cover designs/,
        'Initialization animation accompanies the status message');
    assert.ok(source.includes("dlgEl.querySelector('.modal-header [role=\"status\"]')?.remove()"),
        'The initialization indicator is removed when properties are ready');
    assert.ok(source.includes("dlgEl.querySelector('.modal-header [role=\"status\"]').textContent = 'Loading failed."),
        'Initialization failure replaces the animation with an explicit error');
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
    const sectionEnd = source.indexOf('id="modal_templateSettingsPreview"', wrapper);
    assert.ok(wrapper > source.indexOf('id="modal_yamlDate"'));
    for (const id of ['tocControls', 'indexControls', 'sectionControls']) {
        const index = source.indexOf(`id="${id}"`, wrapper);
        assert.ok(index > wrapper && index < sectionEnd);
    }
    assert.ok(source.includes("getCurrentModeForStorage() !== 'author' && yamlData.coverOnly ? 'hidden' : ''"));
    assert.ok(!source.includes('modal_authorOverridesSettings'), 'No publication should show the legacy financial controls.');
    assert.doesNotMatch(source, /\byamlData\.special_author_overrides\s*=(?!=)/,
        'Saving must not create or overwrite legacy data.');
    assert.ok(source.includes('JSON.parse(JSON.stringify(fullYamlObjectForModal))'),
        'Publication save retains the original YAML data.');
    console.log('PASS cover-only Properties detection and legacy override preservation');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
