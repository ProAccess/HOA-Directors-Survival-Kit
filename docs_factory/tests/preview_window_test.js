const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const editor = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const converter = fs.readFileSync(path.join(root, 'docs_factory/utilities/convert_md.php'), 'utf8');
const script = fs.readFileSync(path.join(root, 'js/preview-window.js'), 'utf8');
const source = name => {
    const start = publish.indexOf(`async function ${name}(`);
    const end = publish.indexOf('\n    }', start);
    assert.ok(start >= 0 && end > start);
    return publish.slice(start, end + 6);
};

async function run() {
    const calls = [];
    const body = { replaceChildren(node) { this.child = node; } };
    const child = { closed: false, document: { title: '', body,
        createElement(tag) { return { tag, style: {}, setAttribute(name, value) { this[name] = value; },
            append(...items) { this.children = items; } }; } }, location: {}, focus() { calls.push('focus'); },
        blur() { calls.push('blur'); },
        resizeTo(width, height) { calls.push(['resize', width, height]); },
        moveTo(left, top) { calls.push(['move', left, top]); },
        close() { calls.push('close'); this.closed = true; } };
    const window = { screen: { availLeft: 100, availTop: 25, availWidth: 1920, availHeight: 1000 },
        HOA_CONFIG: { url_path_kit_images: 'https://example.test/docs_factory/images/' },
        location: { origin: 'https://example.test', href: 'https://example.test/pages/profiler_form.php' },
        hoaRequestUrl: input => new URL(input + '?hoa_mode=author&hoa_context=1&hoa_account=17',
            'https://example.test').href,
        focus: () => calls.push('parent-focus'),
        open: (...args) => { calls.push(args); return child; } };
    vm.runInNewContext(script, { window, URL });
    const pdfUrl = new URL(window.HOAPreviewWindow.publicationUrl('/folder/file name.pdf', 'file name.pdf', 'pdf'));
    assert.equal(pdfUrl.pathname, '/pages/pdf_preview.html');
    assert.equal(pdfUrl.searchParams.get('name'), 'file name.pdf');
    assert.match(pdfUrl.searchParams.get('file'), /file%20name\.pdf\?cb=/);
    const authorPdfUrl = new URL(window.HOAPreviewWindow.publicationUrl(
        '/docs_factory/authorfiles/1/templates/Guide/Users Guide.pdf', 'Users Guide.pdf', 'pdf'));
    const authorRequest = new URL(authorPdfUrl.searchParams.get('authorRequest'));
    assert.equal(authorRequest.pathname, '/docs_factory/utilities/file_functions.php');
    assert.equal(authorRequest.searchParams.get('hoa_mode'), 'author');
    assert.equal(authorRequest.searchParams.get('hoa_context'), '1');
    assert.equal(authorRequest.searchParams.get('hoa_account'), '17');
    const htmlUrl = new URL(window.HOAPreviewWindow.publicationUrl('/folder/file name.html', 'file name.html', 'html'));
    assert.equal(htmlUrl.pathname, '/folder/file%20name.html');
    assert.ok(htmlUrl.searchParams.has('cb'));
    assert.match(source('previewPdfEmbedded'), /HOAPreviewWindow\.publicationUrl\(filePath, fileName, 'pdf'\)/,
        'embedded PDF previews use the same workspace-aware URL builder');
    const reservation = window.HOAPreviewWindow.reserve();
    assert.match(calls[0][2], /width=1100,height=800/);
    assert.match(calls[0][2], /left=920,top=25/, 'position uses the available screen upper-right');
    assert.equal(body.child.role, 'status');
    assert.equal(body.child.children[0].textContent, 'Preparing preview...');
    assert.equal(body.child.children[1].src, 'https://example.test/docs_factory/images/processing.gif');
    assert.equal(body.child.children[1].alt, '');
    assert.match(body.child.style.cssText, /white-space:normal/, 'a long expected-time message wraps inside the window');
    assert.equal(reservation.show('https://example.test/preview'), true);
    assert.equal(child.location.href, 'https://example.test/preview');
    reservation.closePending();
    assert.ok(!child.closed, 'a completed preview stays open');
    const pending = window.HOAPreviewWindow.reserve();
    pending.closePending();
    assert.ok(child.closed, 'a cancelled or failed operation closes its pending window');
    child.closed = false;
    const observers = [];
    window.MutationObserver = class {
        constructor(callback) { this.callback = callback; observers.push(this); }
        observe(element, options) { this.element = element; this.options = options; }
        disconnect() { this.disconnected = true; }
    };
    const progressElement = { textContent: 'Checking publication manifest...' };
    const progressing = window.HOAPreviewWindow.reserve({ portrait: true, progressElement });
    assert.match(calls.at(-1)[2], /width=773,height=1000,left=1247,top=25/,
        'publication previews use the available height at the US Letter ratio');
    const progressMessage = body.child.children[0];
    assert.equal(progressMessage.textContent, progressElement.textContent);
    progressElement.textContent = '  Converting to PDF... (12s)  ';
    observers[0].callback();
    assert.equal(progressMessage.textContent, 'Converting to PDF... (12s)');
    progressElement.textContent = '';
    observers[0].callback();
    assert.equal(progressMessage.textContent, 'Converting to PDF... (12s)', 'empty status does not erase progress');
    progressing.show('/document');
    assert.equal(observers[0].disconnected, true, 'document navigation stops progress synchronization');
    progressElement.textContent = 'Late update';
    observers[0].callback();
    assert.equal(progressMessage.textContent, 'Converting to PDF... (12s)', 'finished preview is not updated');
    const cancelledProgress = window.HOAPreviewWindow.reserve({ progressElement });
    cancelledProgress.closePending();
    assert.equal(observers[1].disconnected, true, 'failure/cancellation releases the observer');
    child.closed = false;
    const closedProgress = window.HOAPreviewWindow.reserve({ progressElement });
    child.closed = true;
    observers[2].callback();
    assert.equal(observers[2].disconnected, true, 'a user-closed popup stops synchronization');
    closedProgress.closePending();
    child.closed = false;
    calls.length = 0;
    const compact = window.HOAPreviewWindow.reserve({ compact: true });
    assert.match(calls[0][2], /width=1,height=1,left=2019,top=25/, 'compact reservation starts at the screen edge');
    assert.deepEqual(calls.slice(1), ['blur', 'parent-focus']);
    calls.length = 0;
    assert.equal(compact.show('/proof'), true);
    assert.deepEqual(calls, [['resize', 1100, 800], ['move', 920, 25], 'focus'], 'expand and position before showing the preview');
    assert.equal(child.location.href, '/proof');
    compact.closePending();
    assert.equal(child.closed, false);
    const compactPending = window.HOAPreviewWindow.reserve({ compact: true });
    compactPending.closePending();
    assert.equal(child.closed, true, 'cancelled compact reservations close');
    assert.equal(compactPending.show('/proof'), false, 'closed reservations report failure');
    window.open = () => null;
    assert.equal(window.HOAPreviewWindow.reserve().show('/preview'), false, 'popup blocking is reported');
    assert.equal(window.HOAPreviewWindow.reserve({ compact: true }).show('/preview'), false, 'blocked compact reservations are reported');
    let smallFeatures;
    window.screen = { availLeft: -800, availTop: 30, availWidth: 800, availHeight: 600 };
    window.open = (_url, _target, features) => { smallFeatures = features; return null; };
    window.HOAPreviewWindow.open('/preview');
    assert.match(smallFeatures, /width=800,height=600,left=-800,top=30/);
    window.HOAPreviewWindow.open('/preview', { portrait: true });
    assert.match(smallFeatures, /width=464,height=600,left=-464,top=30/,
        'a short screen still gets a portrait preview');
    window.screen = { availLeft: 0, availTop: 0, availWidth: 500, availHeight: 1000 };
    window.HOAPreviewWindow.open('/preview', { portrait: true });
    assert.match(smallFeatures, /width=500,height=647,left=0,top=0/,
        'a narrow screen limits both dimensions to preserve the ratio');
    window.screen = { availLeft: 0, availTop: 0, availWidth: 1331, availHeight: 912 };
    window.navigator = { userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/26.6.2 Safari/605.1.15' };
    window.HOAPreviewWindow.open('/preview');
    assert.match(smallFeatures, /width=1100,height=800,left=100000,top=0/, 'desktop Safari clamps the requested position to the physical edge');
    window.navigator.userAgent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0.0.0 Safari/537.36';
    window.HOAPreviewWindow.open('/preview');
    assert.match(smallFeatures, /left=231,top=0/, 'other browsers retain screen-based positioning');

    const previewStart = editor.indexOf('async function previewDocument(');
    const previewEnd = editor.indexOf('\n        }\n', previewStart);
    const previewSource = editor.slice(previewStart, previewEnd + 10);
    assert.ok(previewStart >= 0 && previewEnd > previewStart);
    for (const scenario of ['success', 'render-failure', 'profile-change']) {
        const requests = [], nodes = new Set();
        const scope = {
            console, URL, fields: { assn_ID: { value: 'hoa' } }, currentPathFile: 'Handbook/Handbook.md',
            getCurrentAreaSegment: () => 'documents/', isDocumentChanged: true,
            prepareFileForConversion: async (pub, _container, association, options) => {
                assert.equal(pub.markdownFile, 'Handbook/Handbook.md');
                assert.equal(pub.format, 'html');
                assert.equal(association, 'hoa');
                assert.equal(options.yamlPath, 'Handbook/Handbook_YAML.yaml');
                assert.equal(options.outputRmdPath, 'Handbook/temp_Handbook.Rmd');
                return { path: options.outputRmdPath, stateAbbr: 'CA', profileFingerprint: 'profile',
                    runtimeCoverPatches: { front: { sha256: 'fixture', patches: [] } } };
            },
            publicationProfileFingerprint: () => scenario === 'profile-change' ? 'changed' : 'profile',
            window: { location: { origin: 'https://example.test' } },
            document: { createElement: () => ({ style: {} }), body: {
                appendChild: node => nodes.add(node), removeChild: node => nodes.delete(node),
                contains: node => nodes.has(node)
            } },
            FormData: class { constructor() { this.data = {}; } append(k, v) { this.data[k] = v; } },
            setTimeout: fn => fn(),
            hoaFetch: async (_url, options) => {
                requests.push(options.body.data);
                return { ok: true, json: async () => requests.length === 2
                    ? { success: scenario !== 'render-failure', message: 'render failed', output_file: 'Handbook/temp_Handbook.html' }
                    : { success: true } };
            }
        };
        vm.runInNewContext(previewSource, scope);
        if (scenario === 'render-failure') await assert.rejects(scope.previewDocument({ prepareOnly: true }), /render failed/);
        else if (scenario === 'profile-change') await assert.rejects(scope.previewDocument({ prepareOnly: true }), /profile changed/);
        else {
            const result = new URL(await scope.previewDocument({ prepareOnly: true }));
            assert.equal(result.origin + result.pathname,
                'https://example.test/docs_factory/userfiles/hoa/documents/Handbook/temp_Handbook.html');
            assert.ok(result.searchParams.has('cb'), 'regenerated previews bypass cached proof output');
        }
        assert.equal(requests.length, scenario === 'profile-change' ? 1 : 2);
        if (scenario !== 'profile-change') {
            assert.equal(requests[1].isProof, 'true', 'generated previews use the existing floating-TOC proof');
            assert.equal(requests[1].format, 'html');
            assert.equal(requests[1].markdownFile, 'Handbook/temp_Handbook.Rmd');
            assert.equal(requests[1].state_abbr, 'CA');
            assert.equal(JSON.parse(requests[1].runtime_cover_patches).front.sha256, 'fixture');
        }
        assert.equal(scope.window.previewInProgress, false);
        assert.equal(nodes.size, 0);
    }
    assert.match(converter, /output_format = 'html_document', output_options = list\([\s\S]*?toc = TRUE,[\s\S]*?toc_float = list\(collapsed = FALSE, smooth_scroll = TRUE\)/);
    const preparation = generate.indexOf('previewUrl = await previewDocument({ prepareOnly: true })');
    const handoff = generate.indexOf('await handoffDocumentToEditor(textMarkup, gen_doc_folder)', preparation);
    const display = generate.indexOf('authorModeOptions.previewWindow.show(previewUrl)', handoff);
    assert.ok(preparation >= 0 && preparation < handoff && handoff < display, 'preview is prepared before editor handoff and shown afterward');
    const agreeStart = generate.indexOf('const agreeAction = () =>');
    const agreeEnd = generate.indexOf('function registerAgree(', agreeStart);
    assert.ok(agreeStart >= 0 && agreeEnd > agreeStart);
    assert.match(generate.slice(agreeStart, agreeEnd), /sel_pub_div\?\.dataset\?\.coverOnly === 'true' \? null : \{\s*window: HOAPreviewWindow\.reserve\(\{ compact: true \}\)/, 'non-cover creation reserves a compact window during the click');
    assert.match(generate.slice(agreeStart, agreeEnd), /\.finally\(\(\) => \{[\s\S]*?previewState\?\.window\?\.closePending\(\);[\s\S]*?\}\)/, 'cancelled and failed creation closes the current pending reservation');
    const overwriteStart = generate.indexOf("                if (!copyResult.success && copyResult.message.includes('already exists')) {");
    const overwriteEnd = generate.indexOf(" else if (!copyResult.success)", overwriteStart);
    assert.ok(overwriteStart >= 0 && overwriteEnd > overwriteStart);
    const timed = [];
    for (const scenario of ['replace', 'cancel', 'cover-only', 'blocked']) {
        const events = [];
        const existing = { closePending: () => events.push('close-pending') };
        const replacement = { show: () => scenario !== 'blocked' };
        const state = scenario === 'cover-only' ? null : { window: existing };
        const scope = {
            copyResult: { success: false, message: 'already exists' }, previewState: state,
            window: { focus: () => events.push('focus-parent') },
            HOAPreviewWindow: { reserve: options => {
                assert.equal(options.compact, true);
                events.push('reserve');
                return replacement;
            } },
            closeDialog: () => events.push('close-dialog'),
            HOAProcessingTime: { exclude: ms => { assert.ok(ms >= 0); timed.push(scenario); } },
            updateErrorMessage: () => events.push('status'),
            copyTemplateDirectory: async overwrite => {
                assert.equal(overwrite, true);
                events.push('copy');
                return { success: true };
            },
            showDialog: () => {
                events.push('dialog');
                if (scenario === 'cancel') scope.window.tempCancelCreate({});
                else scope.window.tempReplaceExisting({});
            },
            setTimeout: () => {}, document: {}, templateFolderName: 'Fixture'
        };
        const operation = vm.runInNewContext(`(async () => { ${generate.slice(overwriteStart, overwriteEnd)} })()`, scope);
        if (scenario === 'cancel') await assert.rejects(operation, /User cancelled/);
        else await operation;
        const prefix = scenario === 'cover-only' ? [] : ['close-pending', 'focus-parent'];
        const suffix = scenario === 'cancel' ? ['close-dialog'] :
            ['close-dialog', ...(scenario === 'cover-only' ? [] : ['reserve']), 'status', 'copy'];
        assert.deepEqual(events, [...prefix, 'dialog', ...suffix], `${scenario} overwrite lifecycle`);
        if (state) assert.equal(state.window, scenario === 'cancel' ? null : replacement);
    }
    assert.deepEqual(timed, ['replace', 'cover-only', 'blocked'], 'time spent answering is left out of the processing time');
    assert.match(generate, /previewError[\s\S]*?Your document was created, but its preview could not be prepared/);
    const branchStart = generate.lastIndexOf('                let previewUrl', preparation);
    const branchEnd = generate.indexOf('\n            } else if (filesWithErrors.length', display);
    assert.ok(branchStart >= 0 && branchEnd > branchStart);
    for (const scenario of ['success', 'failure', 'blocked', 'no-preview']) {
        const events = [];
        const scope = {
            console, textMarkup: 'document', gen_doc_folder: 'folder/',
            authorModeOptions: { previewWindow: scenario === 'no-preview' ? null : {
                show: url => { assert.equal(url, '/proof'); events.push('show'); return scenario !== 'blocked'; }
            } },
            lockProcessingStatusMessage: () => events.push('status'),
            previewDocument: async () => { events.push('prepare'); if (scenario === 'failure') throw Error('render failed'); return '/proof'; },
            handoffDocumentToEditor: async () => events.push('handoff'),
            clearProcessingState: () => events.push('clear'),
            HOAProcessingTime: { current: () => null, end() {} },
            showAlert: () => events.push('warning'),
            showPopupBlockedDialog: () => events.push('blocked')
        };
        await vm.runInNewContext(`(async () => { ${generate.slice(branchStart, branchEnd)} })()`, scope);
        assert.deepEqual(events, scenario === 'failure' ? ['status', 'prepare', 'handoff', 'clear', 'warning'] :
            scenario === 'no-preview' ? ['handoff', 'clear'] :
            ['status', 'prepare', 'handoff', 'clear', 'show', ...(scenario === 'blocked' ? ['blocked'] : [])],
            `${scenario}: editor handoff and preview behavior`);
    }

    for (const [mode, format, ready, blocked] of [
        ['author', 'html', true, false], ['author', 'pdf', true, false],
        ['author', 'html', false, false], ['author', 'pdf', true, true],
        ['author', 'docx', true, false], ['normal', 'html', true, false],
        ['normal', 'pdf', true, false], ['normal', 'pdf', true, true], ['normal', 'html', false, false]
    ]) {
        const shown = [], alerts = [], timers = [], stored = [];
        const scope = {
            URL, Date, console, window: { location: { origin: 'https://example.test', href: 'https://example.test/pages/profiler_form.php' } },
            document: { body: { classList: { contains: () => mode === 'author' } },
                getElementById: () => ({ querySelectorAll: () => [] }) },
            getCurrentModeForStorage: () => mode, getAuthorID: () => '1',
            fields: { assn_ID: { value: 'association' } },
            storeGeneratedFileInfo: (...args) => stored.push(args),
            verifyHtmlFilesExist: async () => ready,
            showAlert: message => alerts.push(message),
            showPopupBlockedDialog: (url, _isTemplateTest, options) => alerts.push({ title: 'Popup blocked', url, options }),
            HOAPreviewWindow: window.HOAPreviewWindow,
            setTimeout: fn => timers.push(fn)
        };
        vm.runInNewContext(source('addDocumentPreviewForAuthorMode'), scope);
        const controller = { show: url => { shown.push(url); return !blocked; } };
        await scope.addDocumentPreviewForAuthorMode(
            { outputFile: `Fixture/Output.${format}` }, { name: 'Fixture', format }, null, true, controller);
        assert.equal(stored.length, 1, 'conversion result remains available to row controls');
        if (['html', 'pdf'].includes(format) && ready) {
            assert.equal(shown.length, 1);
            const url = new URL(shown[0]);
            if (format === 'pdf') {
                assert.equal(url.pathname, '/pages/pdf_preview.html');
                assert.match(url.searchParams.get('file'), /Output\.pdf\?cb=/);
            } else {
                assert.equal(url.pathname, mode === 'author' ? '/docs_factory/authorfiles/1/templates/Fixture/Output.html' :
                    '/docs_factory/userfiles/association/documents/Fixture/Output.html');
                assert.ok(url.searchParams.has('cb'));
            }
            assert.equal(alerts.length, blocked ? 1 : 0);
            if (blocked) assert.equal(alerts[0].options?.portrait, true, 'the popup-blocked fallback reopens a portrait preview');
            assert.equal(timers.length, 0, 'author HTML/PDF no longer auto-embed');
        } else if (format === 'html') {
            assert.equal(shown.length, 0);
            assert.match(alerts[0].title, /delayed/i);
        } else {
            assert.equal(shown.length, 0);
            assert.equal(timers.length, 1, 'DOCX retains its existing handling');
        }
    }
    for (const [mode, format, expected] of [['author', 'html', true], ['author', 'pdf', true],
        ['author', 'docx', false], ['normal', 'html', true], ['normal', 'pdf', true], ['normal', 'docx', false]]) {
        const events = [];
        const scope = {
            console, isCurrentlyInAuthorMode: () => mode === 'author',
            window: { HOASharedContent: { reviewRevision: async () => '' } },
            document: {
                getElementById: () => null, querySelectorAll: () => [],
                querySelector: () => ({ dataset: {}, querySelector: () => ({ value: format }) })
            },
            Logger: { debug() {} }, clearTemplateRowStatus() {}, showProcessingStatusInTemplateRow() {},
            HOAPreviewWindow: { reserve: options => {
                assert.equal(options.portrait, true, 'Publish and Test Publish request portrait previews');
                events.push('reserve');
                return { closePending: () => events.push('close') };
            } },
            HOAAttorneyReview: { isIn: text => text === 'draft' }, loadTemplateContent: async () => 'approved',
            FormData: class { append() {} }, fields: { assn_ID: { value: '1' } },
            appendExplicitModeFlags() {}, FILE_UTILS_URL: '/files',
            hoaFetch: async () => {
                events.push('request');
                return { ok: true, json: async () => ({ success: true, hasManifest: true,
                    validation: { ok: false, errors: ['test'] } }) };
            }
        };
        vm.runInNewContext(source('testPublishTemplate'), scope);
        await scope.testPublishTemplate('Fixture', 'Fixture.md');
        assert.deepEqual(events, expected ? ['reserve', 'request', 'close'] : ['request'],
            `${mode} ${format}: reserve before async work and close on validation failure`);
        if (mode === 'author') continue;
        // A document that still has its draft notice.
        scope.loadTemplateContent = async () => 'draft';
        scope.window.focus = () => events.push('focus');
        const start = publish.indexOf('    function confirmDraftPublish()');
        vm.runInNewContext(publish.slice(start, publish.indexOf('\n    }', start) + 6), scope);
        for (const answer of ['cancel', 'publish']) {
            events.length = 0;
            scope.showDialog = options => {
                events.push('ask');
                if (answer === 'publish') vm.runInNewContext(options.buttons[1].onclick.split(';')[0], scope);
                options.onClose();
            };
            await scope.testPublishTemplate('Fixture', 'Fixture.md');
            assert.deepEqual(events, [...(expected ? ['reserve', 'close'] : []), 'focus', 'ask',
                ...(answer === 'cancel' ? [] : [...(expected ? ['reserve'] : []), 'request', ...(expected ? ['close'] : [])])],
                `${format}: ${answer} while the draft notice remains`);
        }
    }
    assert.match(editor, /classList\.toggle\('button-default', !authorModeOn\)/);
    assert.match(editor, /authorModeOn \|\| options\.prepareOnly \? null : HOAPreviewWindow\.reserve\(\)/);
    assert.match(editor, /HOAPreviewWindow\.open\(htmlFileUrl\)/);
    assert.match(publish, /finally \{\s*previewWindow\?\.closePending\(\);\s*\}\s*\n    \}/);
    assert.match(source('testPublishTemplate'), /progressElement: document\.getElementById\(`template-status-\$\{templateId\}`\)/);

    const blockedStart = editor.indexOf('        function showPopupBlockedDialog(');
    const blockedEnd = editor.indexOf('\n        }\n', editor.indexOf("notification.addEventListener('keydown'", blockedStart));
    assert.ok(blockedStart >= 0 && blockedEnd > blockedStart);
    for (const [options, expected] of [[undefined, {}], [{ portrait: true }, { portrait: true }]]) {
        const buttons = {}, opened = [];
        const element = () => ({ style: {}, addEventListener() {}, focus() {} });
        const scope = {
            setTimeout() {}, alert() {},
            HOAPreviewWindow: { open: (url, previewOptions) => { opened.push([url, previewOptions]); return true; } },
            document: {
                createElement: element, body: { appendChild() {}, removeChild() {} },
                getElementById: id => (buttons[id] ??= { addEventListener: (_type, handler) => { buttons[id].click = handler; } })
            }
        };
        vm.runInNewContext(editor.slice(blockedStart, blockedEnd + 10), scope);
        scope.showPopupBlockedDialog('/preview', false, ...(options ? [options] : []));
        buttons.openPreviewBtn.click();
        assert.equal(JSON.stringify(opened), JSON.stringify([['/preview', expected]]), 'Open Preview keeps the caller\'s preview geometry');
    }
    console.log('PASS preview windows: popup handling, HTML/PDF, DOCX and normal-mode behavior');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
