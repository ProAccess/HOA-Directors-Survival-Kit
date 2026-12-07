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
    'packageTemplateBtn', 'finalizePublicationInfoBtn', 'catalogDeploymentVisibility',
    'catalogDeploymentHidden', 'catalogDeploymentVisibilityHelp', 'catalogDeploymentProgress',
    'catalogDeploymentProgressBar', 'catalogDeploymentProgressText', 'catalogDeploymentActions'];
function fixture(available = true, packageReady = true) {
    const elements = Object.fromEntries(ids.map(id => [id, {
        hidden: false, disabled: id === 'packageTemplateBtn', textContent: '', style: {}, children: [],
        attributes: {}, hasAttribute(name) { return Object.hasOwn(this.attributes, name); },
        getAttribute(name) { return this.attributes[name] ?? null; },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
        listeners: {}, addEventListener(event, handler) { this.listeners[event] = handler; },
        replaceChildren() { this.children = []; }, appendChild(child) { this.children.push(child); },
        prepend(child) { this.children.unshift(child); },
    }]));
    elements.catalogDestinationLocal.checked = true;
    elements.catalogDestinationLive.checked = false;
    elements.submitCheckmark.attributes['data-processing-src'] = '/images/processing.gif';
    elements.submitPackageBtn.disabled = !packageReady;
    const requests = [];
    const fields = [];
    const replies = new Map();
    const gates = new Map();
    const errors = new Map();
    let failPublish = false;
    let stream = null;
    const celebrations = [];
    const completed = {
        success: true, status: 'completed',
        result: {success: true, published: true, message: 'Template published.', warnings: []},
    };
    const context = vm.createContext({
        window: {HOA_AUTHOR_CATALOG_CSRF: 'fixture-csrf', currentTemplateData: {name: 'Handbook', packageReady},
            confetti: options => celebrations.push(options)},
        FormData, TextDecoder, console: {error() {}, warn() {}},
        document: {readyState: 'complete', getElementById: id => elements[id], createElement: tag => ({tagName: tag, textContent: '', style: {}})},
        hoaFetch: async (url, options) => {
            const action = options.body.get('action');
            assert.equal(options.body.get('csrf'), 'fixture-csrf');
            requests.push(action);
            fields.push(Object.fromEntries(options.body));
            if (gates.has(action)) await gates.get(action);
            if (errors.has(action)) throw errors.get(action);
            if (action === 'publish' && failPublish) throw new Error('Connection timed out.');
            if (action === 'stage' && stream) return {
                ok: true, headers: {get: () => 'application/x-ndjson'},
                body: stream,
            };
            const result = action === 'configuration' ? {
                success: true, available, origin: 'https://live.example.invalid', message: available ? '' : 'One-time setup required.',
            } : action === 'stage' ? {
                success: true, status: 'ready', releaseId: 'release-1', confirmation: 'opaque',
                authorId: 77, templateName: 'Handbook', replacing: true,
                publications: [{title: '<Guide>', entryFile: 'Guide.md', enabled: true}],
            } : completed;
            return {ok: true, status: 200, json: async () => replies.has(action) ? replies.get(action) : result};
        },
    });
    vm.runInContext(source, context);
    assert.deepEqual(requests, [], 'Normal windows must not initialize an author-only endpoint.');
    context.window.HOACatalogDeployment.configure();
    return {elements, requests, fields, context, completed, celebrations, setFailure: value => { failPublish = value; },
        setReply: (action, value) => replies.set(action, value),
        setStream: value => { stream = value; },
        setError: (action, error) => errors.set(action, error),
        hold(action) {
            let release;
            gates.set(action, new Promise(resolve => { release = resolve; }));
            return release;
        }};
}

(async () => {
    const unpackaged = fixture(true, false);
    await new Promise(resolve => setImmediate(resolve));
    unpackaged.elements.catalogDestinationLive.checked = true;
    unpackaged.elements.catalogDestinationLive.listeners.change();
    assert.equal(unpackaged.elements.submitPackageBtn.disabled, true, 'Selecting Live must not enable an unpackaged template.');
    await unpackaged.context.window.HOACatalogDeployment.prepare();
    assert.deepEqual(unpackaged.requests, ['configuration'], 'Direct preparation must not upload an old ZIP before packaging succeeds.');
    assert.match(unpackaged.elements.catalogDeploymentStatus.textContent, /Click Package Template/);
    unpackaged.elements.catalogDestinationLive.checked = false;
    unpackaged.elements.catalogDestinationLocal.listeners.change();
    assert.equal(unpackaged.elements.submitPackageBtn.disabled, true, 'Switching back to Local must preserve the packaging prerequisite.');

    const unavailable = fixture(false);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(unavailable.elements.catalogDestinationLive.disabled, true);
    assert.equal(unavailable.elements.catalogDestinationLocal.checked, true);
    assert.match(unavailable.elements.catalogDeploymentSetup.textContent, /setup required/);
    await unavailable.context.window.HOACatalogDeployment.prepare();
    assert.equal(unavailable.elements.packageTemplateBtn.disabled, true, 'Unconfigured preparation must not enable packaging controls.');
    assert.match(unavailable.elements.submitCheckmark.textContent, /preparation failed/);
    assert.equal(unavailable.elements.submitCheckmark.style.visibility, 'visible');

    const invalid = fixture();
    await new Promise(resolve => setImmediate(resolve));
    invalid.setReply('stage', null);
    await invalid.context.window.HOACatalogDeployment.prepare();
    assert.match(invalid.elements.catalogDeploymentStatus.textContent, /invalid response/);
    assert.equal(invalid.elements.catalogDeploymentReview.hidden, true);
    assert.equal(invalid.elements.submitCheckmark.children.length, 0, 'Invalid responses must clear the spinner.');

    const tlsFailure = fixture();
    await new Promise(resolve => setImmediate(resolve));
    tlsFailure.setReply('stage', {success: false, error: "SSL: no alternative certificate subject name matches target hostname 'www.hoakit.org'"});
    await tlsFailure.context.window.HOACatalogDeployment.prepare();
    assert.match(tlsFailure.elements.submitCheckmark.textContent, /preparation failed/);
    assert.match(tlsFailure.elements.catalogDeploymentStatus.textContent, /SSL:.*www\.hoakit\.org/);
    assert.equal(tlsFailure.elements.catalogDeploymentStatus.attributes.role, 'alert');
    assert.equal(tlsFailure.elements.submitCheckmark.attributes['aria-busy'], 'false');
    assert.equal(tlsFailure.elements.submitCheckmark.children.length, 0);

    const networkFailure = fixture();
    await new Promise(resolve => setImmediate(resolve));
    networkFailure.setError('stage', new Error('Network disconnected.'));
    await networkFailure.context.window.HOACatalogDeployment.prepare();
    assert.match(networkFailure.elements.catalogDeploymentStatus.textContent, /Network disconnected/);
    assert.equal(networkFailure.elements.submitCheckmark.style.visibility, 'visible');
    assert.equal(networkFailure.elements.submitCheckmark.children.length, 0);

    const stale = fixture();
    await new Promise(resolve => setImmediate(resolve));
    const releaseStage = stale.hold('stage');
    const preparing = stale.context.window.HOACatalogDeployment.prepare();
    await stale.context.window.HOACatalogDeployment.prepare();
    assert.equal(stale.requests.filter(action => action === 'stage').length, 1, 'Double-click preparation must upload once.');
    assert.equal(stale.context.window.HOACatalogDeployment.isBusy(), true);
    assert.equal(stale.elements.submitCheckmark.style.visibility, 'visible', 'Live preparation must immediately show feedback beneath the publishing button.');
    assert.match(stale.elements.submitCheckmark.textContent, /Preparing live publication/);
    assert.equal(stale.elements.submitCheckmark.children[0].src, '/images/processing.gif');
    assert.equal(stale.elements.submitCheckmark.children[0].width, 24);
    assert.equal(stale.elements.submitCheckmark.children[0].alt, 'Processing');
    assert.equal(stale.elements.submitCheckmark.attributes['aria-busy'], 'true');
    stale.context.window.currentTemplateData = {name: 'Another template'};
    stale.context.window.HOACatalogDeployment.reset();
    releaseStage();
    await preparing;
    assert.match(stale.elements.catalogDeploymentStatus.textContent, /selection changed/);
    assert.equal(stale.elements.catalogDeploymentReview.hidden, true, 'Stale upload must not become a confirmable release.');
    assert.equal(stale.elements.submitCheckmark.children.length, 0);

    const f = fixture();
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(f.elements.catalogDestinationLive.disabled, false);
    await f.context.window.HOACatalogDeployment.prepare();
    assert.deepEqual(f.requests, ['configuration', 'stage'], 'Upload must not immediately publish.');
    assert.equal(f.celebrations.length, 0, 'Preparation must not celebrate before live publication.');
    assert.equal(f.elements.catalogDeploymentReview.hidden, false);
    assert.equal(f.elements.catalogDeploymentActions.hidden, false);
    assert.equal(f.elements.finalizePublicationInfoBtn.disabled, true);
    assert.equal(f.elements.submitPackageBtn.disabled, true);
    assert.equal(f.elements.catalogDeploymentConfirm.disabled, false);
    assert.equal(f.elements.catalogDeploymentCheckStatus.disabled, false);
    assert.match(f.elements.submitCheckmark.textContent, /Ready for live confirmation/);
    assert.match(f.elements.catalogDeploymentStatus.textContent, /Nothing has been published yet/);
    assert.equal(f.elements.submitCheckmark.children.length, 0, 'A ready review must replace the spinner, not claim publication success.');
    assert.match(f.elements.catalogDeploymentSummary.textContent, /live\.example\.invalid.*account #77/);
    assert.equal(f.elements.catalogDeploymentPublications.children[0].textContent, '<Guide> (Guide.md) — shown unless overridden above');
    assert.equal(f.elements.catalogDeploymentHidden.checked, false);
    assert.equal(f.elements.catalogDeploymentHidden.indeterminate, false);
    assert.equal(f.elements.packageTemplateBtn.disabled, true, 'Readiness-related disabled state must survive remote preparation.');
    const requestCount = f.requests.length;
    await f.context.window.HOACatalogDeployment.prepare();
    assert.equal(f.requests.length, requestCount, 'A direct prepare call must not discard an unconfirmed release.');
    assert.match(f.elements.catalogDeploymentStatus.textContent, /Confirm or cancel/);
    const releasePublish = f.hold('publish');
    f.setFailure(true);
    const publishing = f.elements.catalogDeploymentConfirm.listeners.click();
    assert.match(f.elements.submitCheckmark.textContent, /Publishing to live website/);
    assert.equal(f.elements.submitCheckmark.children[0].src, '/images/processing.gif');
    assert.equal(f.elements.catalogDeploymentHidden.disabled, true, 'Visibility must be locked during confirmation.');
    assert.equal(f.fields.at(-1).catalogHidden, undefined, 'Default confirmation must preserve visibility.');
    await f.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(f.requests.filter(action => action === 'publish').length, 1, 'Double-click confirmation must send one request.');
    releasePublish();
    await publishing;
    assert.equal(f.celebrations.length, 0, 'An unconfirmed publication must not celebrate.');
    assert.match(f.elements.catalogDeploymentStatus.textContent, /Check live publication status/);
    assert.equal(f.elements.catalogDeploymentCheckStatus.hidden, false);
    assert.equal(f.elements.submitCheckmark.children.length, 0);
    assert.match(f.elements.submitCheckmark.textContent, /not confirmed/);
    assert.equal(f.elements.finalizePublicationInfoBtn.disabled, true, 'An uncertain confirmation must keep preparation locked.');
    assert.equal(f.elements.submitPackageBtn.disabled, true);
    f.setFailure(false);
    const releaseStatus = f.hold('status');
    const checking = f.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.match(f.elements.submitCheckmark.textContent, /Checking live publication status/);
    assert.equal(f.elements.submitCheckmark.children[0].src, '/images/processing.gif');
    releaseStatus();
    await checking;
    assert.equal(f.celebrations.length, 1, 'A status-confirmed live publication celebrates.');
    await f.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.equal(f.celebrations.length, 1, 'Repeated status checks must not replay the celebration.');
    assert.match(f.elements.submitCheckmark.textContent, /Published to live catalog/);
    assert.equal(f.elements.finalizePublicationInfoBtn.disabled, false, 'Status-confirmed success must unlock preparation.');
    assert.equal(f.elements.submitPackageBtn.disabled, false);
    assert.equal(f.elements.packageTemplateBtn.disabled, true, 'Success must restore the pre-existing disabled state.');
    assert.equal(f.elements.catalogDeploymentActions.hidden, false, 'Status must remain accessible after success.');
    assert.equal(f.elements.catalogDeploymentConfirm.hidden, true);
    assert.equal(f.elements.catalogDeploymentCancel.hidden, true);
    assert.equal(f.elements.catalogDeploymentCheckStatus.hidden, false);
    assert.equal(f.elements.submitCheckmark.children.length, 0);
    assert.equal(f.requests.filter(action => action === 'stage').length, 1, 'Lost response must not trigger another upload.');
    f.completed.result.published = false;
    f.completed.result.message = 'Catalog visibility is disabled.';
    await f.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.match(f.elements.submitCheckmark.textContent, /visibility restricted/);
    f.setReply('status', {success: true, status: 'failed', message: 'Database activation failed.'});
    await f.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.match(f.elements.submitCheckmark.textContent, /Live publication failed/);
    assert.equal(f.elements.submitCheckmark.style.color, '#dc3545');
    f.setError('status', new Error('Status connection failed.'));
    await f.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.match(f.elements.submitCheckmark.textContent, /status check failed/);
    assert.equal(f.elements.submitCheckmark.children.length, 0);
    f.context.window.HOACatalogDeployment.reset();
    assert.equal(f.elements.catalogDeploymentReview.hidden, true);
    assert.equal(f.elements.catalogDeploymentCheckStatus.hidden, true);
    assert.equal(f.elements.catalogDeploymentActions.hidden, true);
    assert.equal(f.elements.submitCheckmark.style.visibility, 'hidden', 'Reset must clear stale success or error feedback.');

    const cancelled = fixture();
    cancelled.elements.packageTemplateBtn.disabled = false;
    await new Promise(resolve => setImmediate(resolve));
    await cancelled.context.window.HOACatalogDeployment.prepare();
    assert.ok(['finalizePublicationInfoBtn', 'packageTemplateBtn', 'submitPackageBtn'].every(id => cancelled.elements[id].disabled));
    cancelled.setReply('status', {success: true, status: 'ready', message: 'Awaiting confirmation.'});
    await cancelled.elements.catalogDeploymentCheckStatus.listeners.click();
    assert.equal(cancelled.elements.finalizePublicationInfoBtn.disabled, true, 'A status check without completion must not unlock preparation.');
    cancelled.elements.catalogDeploymentCancel.listeners.click();
    assert.ok(['finalizePublicationInfoBtn', 'packageTemplateBtn', 'submitPackageBtn'].every(id => !cancelled.elements[id].disabled),
        'Cancel must restore all originally enabled preparation buttons, even after a status request.');
    assert.equal(cancelled.elements.catalogDeploymentActions.hidden, true);
    await cancelled.context.window.HOACatalogDeployment.prepare();
    await cancelled.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(cancelled.elements.submitPackageBtn.disabled, false, 'Direct successful confirmation must unlock preparation too.');
    assert.equal(cancelled.celebrations.length, 1, 'Direct live confirmation celebrates.');

    const restricted = fixture();
    await new Promise(resolve => setImmediate(resolve));
    restricted.completed.result.published = false;
    await restricted.context.window.HOACatalogDeployment.prepare();
    await restricted.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(restricted.celebrations.length, 0, 'A release with restricted catalog visibility does not claim publication success.');

    const animationFailure = fixture();
    animationFailure.context.window.confetti = () => { throw new Error('Animation unavailable'); };
    await new Promise(resolve => setImmediate(resolve));
    await animationFailure.context.window.HOACatalogDeployment.prepare();
    await animationFailure.elements.catalogDeploymentConfirm.listeners.click();
    assert.match(animationFailure.elements.submitCheckmark.textContent, /Published to live catalog/,
        'An animation failure must not turn a successful publication into a reported failure.');

    const invalidated = fixture();
    await new Promise(resolve => setImmediate(resolve));
    await invalidated.context.window.HOACatalogDeployment.prepare();
    invalidated.context.window.currentTemplateData.packageReady = false;
    await invalidated.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(invalidated.requests.includes('publish'), false, 'Invalidated packaging must block a previously prepared release.');
    assert.equal(invalidated.elements.submitPackageBtn.disabled, true, 'Busy-state cleanup must not re-enable an invalidated package.');
    assert.match(invalidated.elements.catalogDeploymentStatus.textContent, /package is no longer ready/);

    const hidden = fixture();
    await new Promise(resolve => setImmediate(resolve));
    hidden.elements.catalogDestinationLive.checked = true;
    hidden.elements.catalogDestinationLive.listeners.change();
    assert.equal(hidden.elements.submitPackageBtn.textContent, 'Publish to Live Website…');
    assert.match(hidden.elements.submitPackageBtn.attributes.title, /Upload and validate.*confirm separately/);
    assert.equal(hidden.elements.catalogDeploymentVisibility.hidden, false);
    assert.equal(hidden.elements.catalogDeploymentHidden.indeterminate, true, 'Visibility is unknown until live review.');
    hidden.elements.catalogDeploymentHidden.checked = true;
    hidden.elements.catalogDeploymentHidden.listeners.change();
    await hidden.context.window.HOACatalogDeployment.prepare();
    assert.equal(hidden.elements.catalogDeploymentHidden.checked, true, 'An explicit pre-upload choice must survive preparation.');
    await hidden.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(hidden.fields.at(-1).catalogHidden, '1');
    hidden.elements.catalogDestinationLive.checked = false;
    hidden.elements.submitPackageBtn.attributes['data-original-title'] = hidden.elements.submitPackageBtn.attributes.title;
    hidden.elements.submitPackageBtn.attributes.title = '';
    hidden.elements.catalogDestinationLocal.listeners.change();
    assert.equal(hidden.elements.submitPackageBtn.textContent, 'Publish to Local Catalog');
    assert.match(hidden.elements.submitPackageBtn.attributes['data-original-title'], /development catalog.*live website is not changed/);
    assert.equal(hidden.elements.submitPackageBtn.attributes.title, '', 'Updating an initialized tooltip must not also enable a duplicate native tooltip.');
    assert.equal(hidden.elements.catalogDeploymentVisibility.hidden, true);

    const mixed = fixture();
    await new Promise(resolve => setImmediate(resolve));
    mixed.setReply('stage', {success: true, status: 'ready', releaseId: 'mixed', confirmation: 'opaque',
        authorId: 77, templateName: 'Handbook', replacing: true,
        publications: [{title: 'Visible', entryFile: 'Visible.md', enabled: true},
            {title: 'Hidden', entryFile: 'Hidden.md', enabled: false}]});
    await mixed.context.window.HOACatalogDeployment.prepare();
    assert.equal(mixed.elements.catalogDeploymentHidden.indeterminate, true);
    await mixed.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(mixed.fields.at(-1).catalogHidden, undefined, 'Mixed visibility must be preserved unless changed.');
    mixed.elements.catalogDeploymentHidden.checked = false;
    mixed.elements.catalogDeploymentHidden.listeners.change();
    await mixed.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(mixed.fields.at(-1).catalogHidden, '0', 'Explicitly unchecking must request visible publications.');

    const existingHidden = fixture();
    await new Promise(resolve => setImmediate(resolve));
    existingHidden.setReply('stage', {success: true, status: 'ready', releaseId: 'hidden', confirmation: 'opaque',
        authorId: 77, templateName: 'Handbook', replacing: true,
        publications: [{title: 'Hidden', entryFile: 'Hidden.md', enabled: false}]});
    await existingHidden.context.window.HOACatalogDeployment.prepare();
    assert.equal(existingHidden.elements.catalogDeploymentHidden.checked, true);
    assert.equal(existingHidden.elements.catalogDeploymentHidden.indeterminate, false);
    await existingHidden.elements.catalogDeploymentConfirm.listeners.click();
    assert.equal(existingHidden.fields.at(-1).catalogHidden, undefined, 'Existing hidden entries must stay hidden by default.');

    const start = page.indexOf('    async function submitPackage()');
    const end = page.indexOf("        document.getElementById('submitCheckmark')", start);
    let remoteCalls = 0;
    let localCalls = 0;
    assert.ok(start >= 0 && end > start);
    const route = vm.runInNewContext(page.slice(start, end) + 'local();}\nsubmitPackage;', {
        document: {getElementById: () => ({checked: true})},
        window: {currentTemplateData: {name: 'Handbook', packageReady: true, packageSharedRevision: ''},
            HOASharedContent: {reviewRevision: async () => ''},
            HOACatalogDeployment: {prepare: async () => { remoteCalls++; }}},
        requestTemplatePackageReadiness: async () => ({ready: true}),
        local: () => { localCalls++; },
    });
    await route();
    assert.equal(remoteCalls, 1);
    assert.equal(localCalls, 0, 'Live destination must bypass local catalog and email submission.');
    assert.ok(page.includes("APP_ENV === 'development' && (int)($_SESSION['user_type'] ?? 0) === USER_TYPE_ADMIN"));
    assert.ok(page.includes('src="/js/catalog-deployment.js"'));
    assert.match(page, /APP_ENV === 'production' \? 'true' : 'false'.*publicationSuccess && publishResult\.published/,
        'Local catalog publication must not celebrate outside production.');
    assert.match(page, /<button[^>]*id="submitPackageBtn"[^>]*\bdisabled\b/,
        'Publishing must be disabled in the initial HTML before any scripts run.');
    assert.ok(page.indexOf('id="catalogDeploymentStatus"') > page.indexOf('id="submitCheckmark"'),
        'Live result details must appear below the action buttons, not above them.');
    const layoutIds = ['catalogDeploymentControls', 'templateActionButtons', 'catalogDeploymentVisibility',
        'catalogDeploymentReview', 'catalogDeploymentActions', 'catalogDeploymentCancel', 'catalogDeploymentCheckStatus',
        'catalogDeploymentConfirm', 'catalogDeploymentStatus'];
    for (let i = 1; i < layoutIds.length; i++) {
        assert.ok(page.indexOf(`id="${layoutIds[i]}"`) > page.indexOf(`id="${layoutIds[i - 1]}"`),
            `${layoutIds[i]} must follow ${layoutIds[i - 1]} in the publishing workflow.`);
    }
    assert.match(page, /Review catalog visibility beside the publishing button above\./);
    assert.match(page, /id="catalogDeploymentConfirm"[^>]*class="dialog-button button-default"/,
        'Live confirmation must be visually distinguished as the primary action.');
    assert.match(page, /id="catalogDeploymentActions" style="margin-top: 10px;" hidden/,
        'The bottom action row must have a 10px top gap without overriding its hidden state.');
    async function streamingFixture(events, expectedError = null) {
        const f = fixture();
        await new Promise(resolve => setImmediate(resolve));
        const chunks = new TextEncoder().encode(events.map(event => JSON.stringify(event)).join('\n') + '\n');
        let offset = 0;
        const observed = [];
        f.setStream({getReader: () => ({
            async read() {
                observed.push(f.elements.catalogDeploymentProgressText.textContent);
                if (offset >= chunks.length) return {done: true};
                const value = chunks.slice(offset, offset += 7);
                return {done: false, value};
            },
            releaseLock() {},
        })});
        await f.context.window.HOACatalogDeployment.prepare();
        assert.equal(f.fields.at(-1).progress, '1', 'Preparation must request server-side transfer measurements.');
        if (expectedError) {
            assert.match(f.elements.catalogDeploymentStatus.textContent, expectedError);
            assert.equal(f.elements.catalogDeploymentReview.hidden, true);
        }
        return {f, observed};
    }
    const measured = {phase: 'uploading', sent: 25000000, total: 100000000, elapsed: 50,
        bytesPerSecond: 500000, remainingSeconds: 150};
    const ready = {success: true, status: 'ready', releaseId: 'release-1', confirmation: 'opaque',
        authorId: 77, templateName: 'Handbook', replacing: false,
        publications: [{title: 'Guía', entryFile: 'Guide.md', enabled: true}]};
    const {f: streamed, observed} = await streamingFixture([
        {type: 'progress', progress: measured},
        {type: 'progress', progress: {...measured, phase: 'validating', sent: 100000000, remainingSeconds: null}},
        {type: 'result', result: ready},
    ]);
    assert.ok(observed.some(text => /25.0%.*25.0 \/ 100.0 MB.*0.50 MB\/s.*2m 30s/.test(text)),
        'Live progress must display measured bytes, percentage, speed and estimated upload time before the final result.');
    assert.ok(observed.some(text => /Upload complete.*not published/.test(text)));
    assert.equal(streamed.elements.catalogDeploymentReview.hidden, false);
    assert.equal(streamed.elements.catalogDeploymentProgress.hidden, true);
    assert.equal(streamed.elements.catalogDeploymentPublications.children[0].textContent.includes('Guía'), true,
        'UTF-8 characters must survive split stream chunks.');
    const {f: failedStream} = await streamingFixture([
        {type: 'progress', progress: measured},
        {type: 'result', result: {success: false, error: 'Live upload timed out.'}},
    ], /Live upload timed out/);
    assert.match(failedStream.elements.catalogDeploymentProgressText.textContent, /Preparation stopped.*25.0%/);
    assert.equal(failedStream.elements.catalogDeploymentProgressBar.value, 25);
    failedStream.context.window.HOACatalogDeployment.reset();
    assert.equal(failedStream.elements.catalogDeploymentProgress.hidden, true);
    await streamingFixture([{type: 'progress', progress: measured}], /connection ended before a validated release/);
    await streamingFixture([{type: 'progress', progress: {...measured, sent: -1}}], /invalid upload measurements/);
    await streamingFixture([{type: 'unexpected'}], /invalid progress event/);
    assert.match(page, /id="submitCheckmark" data-processing-src="<\?php echo \$url_path_kit_images \?>processing\.gif"/);
    for (const id of ['catalogDeploymentConfirm', 'catalogDeploymentCancel', 'catalogDeploymentCheckStatus',
        'finalizePublicationInfoBtn', 'packageTemplateBtn', 'submitPackageBtn']) {
        const tag = page.match(new RegExp(`<button\\b[^>]*\\bid="${id}"[^>]*>`));
        assert.ok(tag && tag[0].includes('data-toggle="tooltip"') && tag[0].includes('title="'), `${id} must have a tooltip.`);
    }
    for (const id of ['catalogDestinationLocal', 'catalogDestinationLive', 'catalogDeploymentHidden']) {
        const label = page.match(new RegExp(`<label\\b([^>]*)>\\s*<input\\b[^>]*\\bid="${id}"`));
        assert.ok(label && label[1].includes('data-toggle="tooltip"') && label[1].includes('title="'),
            `${id} must have a tooltip on its label, including when its input is disabled.`);
    }
    console.log('PASS local/live routing, setup gating, confirmation, safe rendering, readiness and lost-response status recovery');
})().catch(error => { console.error(error); process.exitCode = 1; });
