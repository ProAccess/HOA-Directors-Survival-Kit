const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/pdf_preview.html'), 'utf8');
const script = source.match(/<script>([\s\S]*?)<\/script>/)[1];

async function viewer(file, fail = false, missingViewer = false, authorResponse = {}) {
    const nodes = new Map();
    const events = {};
    const requests = [];
    let destroyed = false;
    let revoked = null;
    const fetches = [];
    let instance;
    let linkService;
    const getNode = id => {
        if (!nodes.has(id)) nodes.set(id, { hidden: true, textContent: '', disabled: true });
        return nodes.get(id);
    };
    class EventBus {
        constructor() { this.listeners = {}; }
        on(name, callback) { this.listeners[name] = callback; }
        dispatch(name, event = {}) { this.listeners[name]?.(event); }
    }
    class PDFLinkService {
        constructor() { linkService = this; }
        setViewer(value) { this.viewer = value; }
        setDocument(value) { this.document = value; }
    }
    class PDFViewer {
        constructor({eventBus, annotationEditorMode}) {
            instance = this;
            this.annotationEditorMode = annotationEditorMode;
            this.eventBus = eventBus;
            this.page = 1;
            this.scale = 1;
        }
        setDocument(document) {
            this.document = document;
            if (document) {
                this.firstPagePromise = Promise.resolve();
                this.eventBus.dispatch('pagesinit');
            }
        }
        get currentPageNumber() { return this.page; }
        set currentPageNumber(value) { this.page = value; this.eventBus.dispatch('pagechanging'); }
        get currentScale() { return this.scale; }
        set currentScaleValue(value) {
            this.scaleValue = value;
            this.scale = value === 'page-height' ? 1 : value === 'page-width' ? 2 : value;
            this.eventBus.dispatch('scalechanging');
        }
    }
    class PreviewURL extends URL {
        static createObjectURL() { return 'blob:https://example.test/author-pdf'; }
        static revokeObjectURL(url) { revoked = url; }
    }
    const context = {
        URL: PreviewURL, URLSearchParams, FormData, console: { error() {} },
        location: { href: 'https://example.test/pages/pdf_preview.html', origin: 'https://example.test',
            search: '?file=' + encodeURIComponent(file) + '&name=Binder.pdf' +
                (authorResponse.requestUrl === null ? '' : '&authorRequest=' + encodeURIComponent(
                    authorResponse.requestUrl ?? 'https://example.test/docs_factory/utilities/file_functions.php?hoa_mode=author&hoa_context=1&hoa_account=17')) },
        document: { getElementById: getNode },
        addEventListener: (name, callback) => { events[name] = callback; },
        fetch: async (url, options) => {
            fetches.push({ url, options });
            return {
                ok: authorResponse.ok ?? true,
                status: authorResponse.status ?? 200,
                headers: { get: () => authorResponse.contentType ?? 'application/pdf' },
                json: async () => ({ error: 'Workspace context rejected.' }),
                blob: async () => ({})
            };
        },
        pdfjsLib: {
            AnnotationEditorType: { DISABLE: -1 },
            GlobalWorkerOptions: {},
            getDocument(url) {
                requests.push(url);
                return {
                    destroy() { destroyed = true; },
                    promise: fail ? Promise.reject(new Error('Invalid PDF')) : Promise.resolve({ numPages: 2 })
                };
            }
        },
        pdfjsViewer: missingViewer ? undefined : { EventBus, PDFLinkService, PDFViewer }
    };
    context.window = context;
    vm.runInNewContext(script, context);
    await new Promise(resolve => setImmediate(resolve));
    return { nodes, events, requests, fetches, instance, linkService,
        destroyed: () => destroyed, revoked: () => revoked };
}

async function run() {
    const url = 'https://example.test/cover.pdf?cb=123';
    const v = await viewer(url);
    assert.equal(v.requests[0], url, 'fetches the fresh PDF URL');
    assert.equal(v.instance.annotationEditorMode, -1, 'preview does not enable annotation editing');
    assert.equal(v.instance.scaleValue, 'page-height', 'opens fitted to height');
    assert.equal(v.nodes.get('pageNumber').textContent, 'Page 1 of 2');
    assert.equal(v.nodes.get('previous').disabled, true);
    assert.equal(v.nodes.get('next').disabled, false);
    assert.equal(v.nodes.get('download').href, url);
    assert.equal(v.nodes.get('download').download, 'Binder.pdf');

    v.instance.currentPageNumber = 2;
    assert.equal(v.nodes.get('pageNumber').textContent, 'Page 2 of 2', 'updates when scrolling changes the page');
    assert.equal(v.nodes.get('next').disabled, true);
    v.nodes.get('previous').onclick();
    assert.equal(v.instance.currentPageNumber, 1);
    v.nodes.get('next').onclick();
    assert.equal(v.instance.currentPageNumber, 2);
    v.nodes.get('zoomIn').onclick();
    assert.equal(v.nodes.get('zoom').textContent, '125%');
    v.nodes.get('fit').onclick();
    assert.equal(v.instance.scaleValue, 'page-width');
    v.nodes.get('fitHeight').onclick();
    assert.equal(v.instance.scaleValue, 'page-height');

    v.instance.eventBus.dispatch('pagerendered', {error: new Error('Bad page')});
    assert.match(v.nodes.get('status').textContent, /Unable to display.*Bad page/);
    v.events.pagehide();
    assert.equal(v.instance.document, null);
    assert.equal(v.linkService.document, null);
    assert.equal(v.destroyed(), true, 'closing the viewer releases PDF resources');

    const broken = await viewer(url, true);
    assert.match(broken.nodes.get('status').textContent, /Unable to display.*Invalid PDF/);
    assert.equal(broken.nodes.get('download').hidden, false, 'download stays available on load failure');
    const missing = await viewer(url, false, true);
    assert.match(missing.nodes.get('status').textContent, /rendering library could not be loaded/);
    const external = await viewer('https://other.test/document.pdf');
    assert.equal(external.requests.length, 0, 'rejects off-site PDFs');
    assert.match(external.nodes.get('status').textContent, /PDF must be on this site/);
    const author = await viewer('https://example.test/docs_factory/authorfiles/1/templates/Guide/Users%20Guide.pdf?cb=123');
    assert.equal(author.fetches.length, 1);
    const endpoint = new URL(author.fetches[0].url);
    assert.equal(endpoint.pathname, '/docs_factory/utilities/file_functions.php');
    assert.equal(endpoint.searchParams.get('hoa_mode'), 'author');
    assert.equal(endpoint.searchParams.get('hoa_context'), '1');
    assert.equal(endpoint.searchParams.get('hoa_account'), '17');
    assert.equal(author.fetches[0].options.body.get('action'), 'downloadAuthorFile');
    assert.equal(author.fetches[0].options.body.get('previewAuthorId'), '1');
    assert.equal(author.fetches[0].options.body.get('pathFile'), 'Guide/Users Guide.pdf');
    assert.equal(author.requests[0], 'blob:https://example.test/author-pdf');
    assert.equal(author.nodes.get('open').href, author.requests[0]);
    assert.equal(author.nodes.get('download').href, author.requests[0]);
    author.events.pagehide();
    assert.equal(author.revoked(), author.requests[0], 'closing an author preview releases its PDF');
    const forbidden = await viewer('https://example.test/docs_factory/authorfiles/2/templates/Guide/Users%20Guide.pdf',
        false, false, {ok: false, status: 403});
    assert.equal(forbidden.requests.length, 0);
    assert.equal(forbidden.nodes.get('download').hidden, true);
    assert.match(forbidden.nodes.get('status').textContent, /HTTP 403/);
    const wrongType = await viewer('https://example.test/docs_factory/authorfiles/1/templates/Guide/file.pdf',
        false, false, {contentType: 'text/html'});
    assert.equal(wrongType.requests.length, 0);
    assert.match(wrongType.nodes.get('status').textContent, /did not return a PDF/);
    const missingContext = await viewer('https://example.test/docs_factory/authorfiles/1/templates/Guide/file.pdf',
        false, false, {requestUrl: null});
    assert.equal(missingContext.fetches.length, 0);
    assert.match(missingContext.nodes.get('status').textContent, /workspace context is missing/);
    const invalidEndpoint = await viewer('https://example.test/docs_factory/authorfiles/1/templates/Guide/file.pdf',
        false, false, {requestUrl: 'https://other.test/docs_factory/utilities/file_functions.php'});
    assert.equal(invalidEndpoint.fetches.length, 0);
    assert.match(invalidEndpoint.nodes.get('status').textContent, /Invalid author preview request/);
    const conflict = await viewer('https://example.test/docs_factory/authorfiles/1/templates/Guide/file.pdf',
        false, false, {ok: false, status: 409, contentType: 'application/json'});
    assert.match(conflict.nodes.get('status').textContent, /Workspace context rejected.*409/);
    console.log('PASS PDF preview sizing, page navigation, errors, cleanup, and same-origin restriction');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
