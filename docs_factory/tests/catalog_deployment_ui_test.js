const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../../js/catalog-deployment.js'), 'utf8');
const page = fs.readFileSync(path.join(__dirname, '../../pages/package_publish.php'), 'utf8');
const ids = ['catalogDeploymentControls', 'catalogDeploymentStatus', 'catalogDeploymentReview',
    'catalogDeploymentCheckStatus', 'catalogDeploymentConfirm', 'catalogDeploymentCancel',
    'catalogDestinationLocal', 'catalogDestinationLive', 'catalogLiveDestinationLabel', 'catalogDeploymentSetup',
    'catalogDeploymentSummary', 'catalogDeploymentPublications', 'submitCheckmark', 'submitPackageBtn',
    'packageTemplateBtn', 'finalizePublicationInfoBtn'];
function fixture(available = true) {
    const elements = Object.fromEntries(ids.map(id => [id, {
        hidden: false, disabled: id === 'packageTemplateBtn', textContent: '', style: {}, children: [],
        listeners: {}, addEventListener(event, handler) { this.listeners[event] = handler; },
        replaceChildren() { this.children = []; }, appendChild(child) { this.children.push(child); },
    }]));
    elements.catalogDestinationLocal.checked = true;
    elements.catalogDestinationLive.checked = false;
    const requests = [];
    const replies = new Map();
    const gates = new Map();
    let failPublish = false;
    const completed = {
        success: true, status: 'completed',
        result: {success: true, published: true, message: 'Template published.', warnings: []},
    };
    const context = vm.createContext({
        window: {HOA_AUTHOR_CATALOG_CSRF: 'fixture-csrf', currentTemplateData: {name: 'Handbook'}},
        FormData, console: {error() {}},
        document: {readyState: 'complete', getElementById: id => elements[id], createElement: () => ({textContent: ''})},
        hoaFetch: async (url, options) => {
            const action = options.body.get('action');
            assert.equal(options.body.get('csrf'), 'fixture-csrf');
            requests.push(action);
            if (gates.has(action)) await gates.get(action);
            if (action === 'publish' && failPublish) throw new Error('Connection timed out.');
            const result = action === 'configuration' ? {
                success: true, available, origin: 'https://live.example.invalid', message: available ? '' : 'One-time setup required.',
            } : action === 'stage' ? {
                success: true, status: 'ready', releaseId: 'release-1', confirmation: 'opaque',
                authorId: 77, templateName: 'Handbook', replacing: true,
                publications: [{title: '<Guide>', entryFile: 'Guide.md'}],
            } : completed;
            return {ok: true, status: 200, json: async () => replies.has(action) ? replies.get(action) : result};
        },
    });
    vm.runInContext(source, context);
    assert.deepEqual(requests, [], 'Normal windows must not initialize an author-only endpoint.');
    context.window.HOACatalogDeployment.configure();
    return {elements, requests, context, completed, setFailure: value => { failPublish = value; },
        setReply: (action, value) => replies.set(action, value),
        hold(action) {
            let release;
            gates.set(action, new Promise(resolve => { release = resolve; }));
            return release;
        }};
}

(async () => {
    const unavailable = fixture(false);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(unavailable.elements.catalogDestinationLive.disabled, true);
    assert.equal(unavailable.elements.catalogDestinationLocal.checked, true);
    assert.match(unavailable.elements.catalogDeploymentSetup.textContent, /setup required/);
    await unavailable.context.window.HOACatalogDeployment.prepare();
    assert.equal(unavailable.elements.packageTemplateBtn.disabled, true, 'Unconfigured preparation must not enable packaging controls.');

    const invalid = fixture();
    await new Promise(resolve => setImmediate(resolve));
    invalid.setReply('stage', null);
    await invalid.context.window.HOACatalogDeployment.prepare();
    assert.match(invalid.elements.catalogDeploymentStatus.textContent, /invalid response/);
    assert.equal(invalid.elements.catalogDeploymentReview.hidden, true);

    const stale = fixture();
    await new Promise(resolve => setImmediate(resolve));
    const releaseStage = stale.hold('stage');
    const preparing = stale.context.window.HOACatalogDeployment.prepare();
    await stale.context.window.HOACatalogDeployment.prepare();
    assert.equal(stale.requests.filter(action => action === 'stage').length, 1, 'Double-click preparation must upload once.');
    assert.equal(stale.context.window.HOACatalogDeployment.isBusy(), true);
    stale.context.window.currentTemplateData = {name: 'Another template'};
    stale.context.window.HOACatalogDeployment.reset();
    releaseStage();
    await preparing;
    assert.match(stale.elements.catalogDeploymentStatus.textContent, /selection changed/);
    assert.equal(stale.elements.catalogDeploymentReview.hidden, true, 'Stale upload must not become a confirmable release.');

    const f = fixture();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(f.elements.catalogDestinationLive.disabled, false);
    await f.context.window.HOACatalogDeployment.prepare();
    assert.deepEqual(f.requests, ['configuration', 'stage'], 'Upload must not immediately publish.');
    assert.equal(f.elements.catalogDeploymentReview.hidden, false);
    assert.match(f.elements.catalogDeploymentSummary.textContent, /live\.example\.invalid.*account #77/);
    assert.equal(f.elements.catalogDeploymentPublications.children[0].textContent, '<Guide> (Guide.md)');
    assert.equal(f.elements.packageTemplateBtn.disabled, true, 'Readiness-related disabled state must survive remote preparation.');
    const releasePublish = f.hold('publish');
    f.setFailure(true);
    const publishing = f.elements.catalogDeploymentConfirm.listeners.click();
    await f.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(f.requests.filter(action => action === 'publish').length, 1, 'Double-click confirmation must send one request.');
    releasePublish();
    await publishing;
    assert.match(f.elements.catalogDeploymentStatus.textContent, /Check live publication status/);
    assert.equal(f.elements.catalogDeploymentCheckStatus.hidden, false);
    f.setFailure(false);
    await f.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.match(f.elements.submitCheckmark.textContent, /Published to live catalog/);
    assert.equal(f.requests.filter(action => action === 'stage').length, 1, 'Lost response must not trigger another upload.');
    f.completed.result.published = false;
    f.completed.result.message = 'Catalog visibility is disabled.';
    await f.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.match(f.elements.submitCheckmark.textContent, /visibility restricted/);
    f.context.window.HOACatalogDeployment.reset();
    assert.equal(f.elements.catalogDeploymentReview.hidden, true);
    assert.equal(f.elements.catalogDeploymentCheckStatus.hidden, true);

    const start = page.indexOf('    async function submitPackage()');
    const end = page.indexOf("        document.getElementById('submitCheckmark')", start);
    let remoteCalls = 0;
    let localCalls = 0;
    assert.ok(start >= 0 && end > start);
    const route = vm.runInNewContext(page.slice(start, end) + 'local();}\nsubmitPackage;', {
        document: {getElementById: () => ({checked: true})},
        window: {HOACatalogDeployment: {prepare: async () => { remoteCalls++; }}},
        local: () => { localCalls++; },
    });
    await route();
    assert.equal(remoteCalls, 1);
    assert.equal(localCalls, 0, 'Live destination must bypass local catalog and email submission.');
    assert.ok(page.includes("APP_ENV === 'development' && (int)($_SESSION['user_type'] ?? 0) === USER_TYPE_ADMIN"));
    assert.ok(page.includes('src="/js/catalog-deployment.js"'));
    console.log('PASS local/live routing, setup gating, confirmation, safe rendering, readiness and lost-response status recovery');
})().catch(error => { console.error(error); process.exitCode = 1; });
