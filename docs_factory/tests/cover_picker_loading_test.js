const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../pages/publish.php'), 'utf8');
const start = source.indexOf('async function openCoverTemplateBrowser(');
const end = source.indexOf('\n    async function deleteCoverTemplate', start);
assert.ok(start >= 0 && end > start);

async function checkLoading(refresh) {
    let release;
    let loading;
    const attributes = {};
    const container = {
        style: {}, innerHTML: 'existing cards',
        prepend(node) { loading = node; },
        setAttribute(key, value) { attributes[key] = value; },
        removeAttribute(key) { delete attributes[key]; }
    };
    const editor = { element: () => container };
    const errors = [];
    const context = vm.createContext({
        publicationCoverEditor: editor, publicationCoverBackEditor: {},
        getCurrentTestProfileFilename: () => 'profile.yaml',
        getCoverRuntimeContext: () => ({ assnId: '1' }),
        COVER_TEMPLATES_API: '/templates', encodeURIComponent, window: {},
        document: { createElement: () => ({
            style: {}, setAttribute() {}, remove() { this.removed = true; }
        }) },
        hoaFetch: () => new Promise(resolve => { release = resolve; }),
        console: { error: (...args) => errors.push(args) }
    });
    vm.runInContext(source.slice(start, end), context);
    const pending = context.openCoverTemplateBrowser(editor, { refresh });
    assert.match(loading.innerHTML, /processing\.gif/);
    assert.match(loading.innerHTML, /Loading cover templates/);
    assert.equal(attributes['aria-busy'], 'true');
    assert.equal(container.innerHTML, refresh ? 'existing cards' : '');
    assert.ok(!loading.removed, 'Spinner remains while the request is pending');
    release({ ok: false, status: 500 });
    await pending;
    assert.ok(loading.removed, 'Spinner is removed after failure');
    assert.equal(attributes['aria-busy'], undefined);
    assert.match(container.innerHTML, /Unable to load cover templates/);
    assert.equal(errors.length, 1);
}

(async () => {
    await checkLoading(false);
    await checkLoading(true);
    console.log('PASS cover picker spinner appears before fetching, preserves refresh cards, and clears on errors');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
