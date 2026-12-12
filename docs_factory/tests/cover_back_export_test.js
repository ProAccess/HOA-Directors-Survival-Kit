const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const { webcrypto } = require('node:crypto');
const root = path.join(__dirname, '../..');
const context = vm.createContext({ setTimeout, clearTimeout, crypto: webcrypto, TextEncoder, console, URL,
    window: { location: { origin: 'https://test.local' } } });
for (const name of ['cover-editor.js', 'cover-pages.js']) {
    vm.runInContext(fs.readFileSync(path.join(root, 'js', name), 'utf8'), context);
}
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const start = publish.indexOf('function resolveCoverBackAssetUrl(');
const end = publish.indexOf('    async function initializeCoverBackEditor(', start);
const editor = new context.HOACoverEditor();
editor.currentTemplate = 'library/front.svg';
editor.state.background = { dataUrl: 'loaded' };
editor.state.elements = [{ id: 'custom-text', type: 'text', text: 'BACK ARTWORK', x: 10 }];
editor.actions = {
    applyCoverTextFromDialog: async () => {},
    buildMergedSvg: async () => '<svg>' + JSON.stringify(editor.state.elements) + '</svg>'
};
context.publicationCoverBackEditor = editor;
context.COVER_COMPOSE_API = '/compose_cover.php';
context.sanitizeMergedSvgString = svg => svg;
context.parseCoverTemplateLocation = () => ({ source: 'shared', name: 'front.svg' });
context.getCoverRuntimeContext = () => ({ isAuthorMode: true, fileUserId: '1' });
context.runPublicationSaveCheck = (_message, operation) => operation(new AbortController().signal);
const statuses = [];
context.setPublicationSaveStatus = text => statuses.push(text);
vm.runInContext(publish.slice(start, end), context);
const yaml = { cover: { output_svg: 'front.svg', output_pdf: 'front.pdf' }, cover_enabled: true };
const frontBefore = JSON.stringify(yaml.cover);
const calls = [];
let mode = 'failure';
let modified = 'Sun, 01 Nov 2026 19:00:00 GMT';
context.hoaFetch = async (url, options) => {
    calls.push({ url, options });
    if (options.method === 'HEAD') return new Response(null, {
        status: mode === 'missing' ? 404 : 200,
        headers: { 'Content-Type': 'image/svg+xml', 'Last-Modified': modified }
    });
    if (mode === 'invalid-json') return new Response('', { status: 500 });
    if (mode === 'incomplete') return new Response(JSON.stringify({ success: true, svg: 'back.svg' }), { status: 200 });
    if (mode === 'stale') editor.reset();
    // The composer writes files named after the requested output name.
    const stem = JSON.parse(options.body).output_name.replace(/\.png$/, '');
    return new Response(JSON.stringify(mode === 'failure'
        ? { success: false, error: 'Test composition failure' }
        : { success: true, svg: `${stem}.svg`, pdf: `${stem}.pdf`, png: `${stem}.png`, path: `${stem}.png`,
            photo_href: '/generated/copy.jpg', photo_path: '/generated/copy.jpg' }), { status: 200 });
};
const save = () => {
    context.HOACoverPages.saveBack(yaml, editor, true);
    return context.persistCoverBackAssets(yaml, 'Handbook', 'association');
};

async function run() {
    await assert.rejects(save(), /Test composition failure/);
    assert.equal(yaml.cover_pages[0].output_svg, undefined, 'failed composition cannot commit export references');
    mode = 'invalid-json';
    await assert.rejects(save(), /invalid response \(HTTP 500\)/);
    mode = 'incomplete';
    await assert.rejects(save(), /could not be exported completely/);
    mode = 'success';
    await save();
    assert.equal(yaml.cover_pages[0].template, 'library/front.svg', 'back keeps its editable source template');
    assert.equal(yaml.cover_pages[0].output_svg, 'cover/front back.svg',
        'the back is named after its template, with " back" added when that is also the front cover\'s name');
    assert.equal(yaml.cover_pages[0].output_modified, modified, 'the server time of the written files is recorded');
    assert.equal(yaml.cover_pages[0].photo_href, '', 'composition does not change the editable draft photo source');
    assert.match(yaml.cover_pages[0].output_digest, /^[0-9a-f]{64}$/);
    assert.equal(JSON.stringify(yaml.cover), frontBefore, 'back export leaves the front asset family unchanged');
    const payload = JSON.parse(calls.findLast(call => call.options.method === 'POST').options.body);
    assert.equal(payload.output_name, 'front back.png');
    assert.equal(statuses.at(-1), 'Writing front back.svg, .pdf, .png, and .jpg…', 'the save status names the files being written');
    assert.equal(payload.force_overwrite, true, 'a changed back replaces its files in place');
    assert.equal(payload.portable_svg, true);
    assert.equal(payload.publication, 'Handbook');
    assert.equal(payload.assn_id, 'association');
    assert.match(payload.merged_svg, /BACK ARTWORK/);
    let postCount = calls.filter(call => call.options.method === 'POST').length;
    await save();
    assert.equal(calls.filter(call => call.options.method === 'POST').length, postCount,
        'unchanged artwork reuses verified exports rather than creating more files');
    assert.equal(calls.filter(call => call.options.method === 'HEAD').length, 4, 'one check after writing, three before reuse');
    assert.ok(calls.filter(call => call.options.method === 'HEAD').every(call =>
        call.url.startsWith('https://test.local/docs_factory/authorfiles/1/templates/Handbook/cover/')),
    'relative asset checks target the current author publication');
    context.getCoverRuntimeContext = () => ({ isAuthorMode: false, fileUserId: 'association' });
    assert.equal(context.resolveCoverBackAssetUrl('cover/back.svg', 'Copied Handbook'),
        'https://test.local/docs_factory/userfiles/association/documents/Copied%20Handbook/cover/back.svg',
        'normal mode resolves copies against the user publication, not the original author folder');
    mode = 'missing';
    await save();
    assert.equal(calls.filter(call => call.options.method === 'POST').length, ++postCount, 'missing exports are regenerated');
    mode = 'success';
    modified = 'Sun, 01 Nov 2026 19:05:00 GMT';
    await save();
    assert.equal(calls.filter(call => call.options.method === 'POST').length, ++postCount,
        'files replaced after this record was written (a save abandoned with Cancel) are regenerated');
    await save();
    assert.equal(calls.filter(call => call.options.method === 'POST').length, postCount, 'the regenerated files are then reused');
    editor.state.elements[0].x += 10;
    await save();
    assert.equal(calls.filter(call => call.options.method === 'POST').length, ++postCount, 'modified artwork is exported again');
    const names = calls.filter(call => call.options.method === 'POST' && JSON.parse(call.options.body).output_name)
        .map(call => JSON.parse(call.options.body).output_name);
    assert.ok(names.every(name => name === 'front back.png'), 'every export of this back uses the same file name');
    assert.equal(context.coverBackOutputName('https://x/cover_templates/Binder%20spine%20back.svg', yaml), 'Binder spine back',
        'a template name that differs from the front is used as is');
    assert.equal(context.coverBackOutputName('cover/cover-back-d912ef29-0b99-45dd-99ea-514fcf2e5cc4.svg', yaml), 'Cover back',
        'an old generated name is replaced by a readable one');
    editor.state.elements[0].x += 10;
    mode = 'stale';
    await assert.rejects(save(), /changed during export/);
    assert.equal(yaml.cover_pages[0].output_svg, undefined, 'obsolete asynchronous composition cannot be committed');
    assert.equal(JSON.stringify(yaml.cover), frontBefore);
    console.log('PASS back export routing, failures, portable relative assets, digest reuse, missing-file regeneration, template-based names, replaced-file detection, and stale-session protection');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
