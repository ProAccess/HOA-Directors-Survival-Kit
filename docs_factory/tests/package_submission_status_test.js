const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../pages/package_publish.php'), 'utf8');
const js = text => text.replace(/<\?php[\s\S]*?\?>/g, 'false');
const start = source.indexOf('function displayPackageSubmissionOutcome(');
const end = source.indexOf('\n    /**', start);
assert.ok(start >= 0 && end > start);
const indicator = { style: {} };
const alerts = [];
const context = vm.createContext({
    document: { getElementById: () => indicator },
    window: {},
    showAlert: (message, title, type) => alerts.push({ message, title, type }),
});
vm.runInContext(source.slice(start, end), context);
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: true, issues: [] },
    message: 'Validation passed. Existing catalog entry remains disabled.',
});
assert.equal(indicator.textContent, 'Submitted — catalog disabled');
assert.equal(alerts.at(-1).type, 'warning');
assert.doesNotMatch(alerts.at(-1).message, /validation issues/i);
assert.match(alerts.at(-1).message, /Validation passed/);
assert.equal(alerts.at(-1).title, 'Submitted — Not Yet Visible to Users');
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: true, issues: [] },
});
assert.match(alerts.at(-1).message, /Ask a site administrator to enable it in the Template Catalog/);
assert.match(alerts.at(-1).message, /do not need to rebuild or submit/);
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: false, issues: ['Missing description'] },
});
assert.match(indicator.textContent, /validation issues/);
assert.match(alerts.at(-1).message, /Missing description/);
assert.match(alerts.at(-1).message, /Your package was submitted/);
assert.match(alerts.at(-1).message, /Finalize Publication Info.*Save Publication Properties.*Package Template.*publishing button for your selected destination/);
assert.match(alerts.at(-1).message, /not visible to users/);
assert.match(alerts.at(-1).message, /catalog administrator must enable it/);
context.displayPackageSubmissionOutcome({
    success: true, published: true, validation: { valid: false, issues: ['Missing title'] },
});
assert.match(alerts.at(-1).message, /currently enabled/);
assert.doesNotMatch(alerts.at(-1).message, /administrator must enable/);
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: false, issues: [] },
});
assert.match(alerts.at(-1).message, /Metadata validation did not pass/);
context.displayPackageSubmissionOutcome({ success: false, error: 'Server rejected package' });
assert.equal(indicator.textContent, 'Submission failed');
assert.equal(alerts.at(-1).type, 'error');
const alertCount = alerts.length;
context.displayPackageSubmissionOutcome({
    success: true, published: true, validation: { valid: true, issues: [] },
});
assert.equal(indicator.textContent, '✓ Submitted and enabled');
assert.equal(indicator.style.color, '#28a745');
assert.equal(alerts.length, alertCount);
assert.ok(source.indexOf('displayPackageSubmissionOutcome(publishResult ||') < source.indexOf('// Step 5: Send email notification'));
assert.doesNotMatch(source, /disabled due to validation issues/);
console.log('PASS disabled, validation-failed, enabled, failed, and notification-independent submission statuses');

const submitStart = source.indexOf('    async function submitPackage()');
const submitEnd = source.indexOf('\n    /**', submitStart);
assert.ok(submitStart >= 0 && submitEnd > submitStart);

async function checkSubmissionSpinner(response, reject = false) {
    let markup = '';
    const status = {
        style: {},
        get innerHTML() { return markup; },
        set innerHTML(value) { markup = value; },
        set textContent(value) { markup = value; },
        querySelector: () => markup.includes('<img') ? {} : null,
    };
    let finish;
    const request = new Promise((resolve, fail) => { finish = reject ? fail : resolve; });
    const sandbox = vm.createContext({
        document: {getElementById: id => id === 'submitCheckmark' ? status : null},
        window: {currentTemplateData: {name: 'Guide', packageReady: true, packageSharedRevision: ''},
            HOASharedContent: {reviewRevision: async () => ''}, HOA_CONFIG: {session: {authorId: 1}}},
        FormData,
        console: {log() {}, warn() {}, error() {}},
        requestTemplatePackageReadiness: async () => ({ready: true}),
        hoaFetch: () => request,
        showAlert() {},
    });
    vm.runInContext(js(source.slice(submitStart, submitEnd)), sandbox);
    const submitting = sandbox.submitPackage();
    await new Promise(setImmediate);
    assert.match(status.innerHTML, /processing\.gif/);
    assert.match(status.innerHTML, /alt="Submitting package"/);
    assert.equal(status.style.visibility, 'visible');
    finish(response);
    await submitting;
    assert.doesNotMatch(status.innerHTML, /processing\.gif/);
    assert.equal(status.style.visibility, 'hidden');
}

(async () => {
    const readinessStart = source.indexOf('    function setTemplatePackageReadiness(');
    const packageStart = source.indexOf('    async function packageTemplate(');
    const packageEnd = source.indexOf('\n    /**', packageStart);
    const initializeStart = source.indexOf('    async function initializePackagePublish(');
    const initializeEnd = source.indexOf('\n    /**', initializeStart);
    const handleStart = source.indexOf('    async function handleValidationResult(');
    const handleEnd = source.indexOf('\n    /**', handleStart);
    assert.ok(readinessStart >= 0 && packageStart >= 0 && packageEnd > packageStart && initializeStart >= 0);
    const packageSource = source.slice(readinessStart, start) +
        source.slice(initializeStart, initializeEnd) + source.slice(handleStart, handleEnd) +
        source.slice(packageStart, packageEnd) +
        source.slice(submitStart, submitEnd);
    const publishSourceForPaths = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
    const pathsStart = publishSourceForPaths.indexOf('    function normalizeValidationPath(');
    const pathsEnd = publishSourceForPaths.indexOf('    // Mark a template as validated', pathsStart);
    assert.ok(pathsStart >= 0 && pathsEnd > pathsStart);
    function packageFixture(sources = [], sourceFailure = false) {
        const nodes = Object.fromEntries(['submitPackageBtn', 'packageTemplateBtn', 'finalizePublicationInfoBtn',
            'packageCheckmark', 'finalizeCheckmark', 'submitCheckmark', 'selectedTemplateInfo',
            'templateActionButtons', 'validateTemplateButton', 'catalogDestinationLive'].map(id =>
            [id, {style: {}, disabled: false, checked: false, innerHTML: '', textContent: ''}]));
        let finish;
        const request = new Promise((resolve, reject) => { finish = {resolve, reject}; });
        const calls = [];
        const notices = [];
        let livePrepares = 0;
        let packageStatus = {success: true, ready: true, revision: ''};
        const fixture = vm.createContext({
            window: {
                currentTemplateData: {name: 'Guide', path: 'Guide/Guide.md'},
                HOASharedContent: {reviewRevision: async () => '', refresh: async () => {}},
                HOACatalogDeployment: {reset() {}, configure: async () => {}, isBusy: () => false,
                    prepare: async () => { livePrepares++; }},
            },
            document: {getElementById: id => nodes[id], querySelector: () => null},
            URLSearchParams,
            DOMParser: class { parseFromString(text) { return { text }; } },
            HOACoverEditor: class { dispose() {} },
            HOACreateCoverEditorActions: () => ({
                prepareReusableCoverPatches: async svg => [{path: [0, 0], template_text: svg.text}]
            }),
            console: {log() {}, error() {}},
            detectAvailableFormats: async () => 'PDF',
            verifyValidationTracking: async () => {},
            isTemplateValidated: () => false,
            disablePackagingButtons: () => { nodes.submitPackageBtn.disabled = true; },
            enablePackagingButtons: () => { nodes.submitPackageBtn.disabled = false; },
            updateValidationStatus() {},
            markTemplateAsValidated: async (file, dependencies) => { fixture.recordedValidation = {file, dependencies}; },
            showValidationSuccess() {},
            showValidationErrors() {},
            hoaFetch: (...args) => {
                calls.push(args);
                if (String(args[1]?.body).includes('action=packageReadiness')) {
                    return Promise.resolve({ok: true, json: async () => await packageStatus});
                }
                if (String(args[1]?.body).includes('action=listCoverSources')) {
                    return Promise.resolve({
                        ok: true,
                        json: async () => sourceFailure
                            ? {success: false, message: 'Cover sources are unavailable.'}
                            : {success: true, sources}
                    });
                }
                return request;
            },
            showAlert: (...args) => notices.push(args),
        });
        vm.runInContext(publishSourceForPaths.slice(pathsStart, pathsEnd) + js(packageSource), fixture);
        return {nodes, calls, notices, finish, fixture, livePrepares: () => livePrepares,
            setPackageStatus: value => { packageStatus = value; }};
    }

    for (const live of [false, true]) {
        const f = packageFixture();
        f.nodes.catalogDestinationLive.checked = live;
        await f.fixture.submitPackage();
        assert.equal(f.calls.length, 0, 'Unpackaged templates must not start local requests.');
        assert.equal(f.livePrepares(), 0, 'Unpackaged templates must not start a live upload.');
        assert.equal(f.notices.at(-1)[1], 'Package Required');
    }

    const f = packageFixture();
    f.fixture.setTemplatePackageReadiness(false);
    assert.equal(f.nodes.submitPackageBtn.disabled, true);
    const packaging = f.fixture.packageTemplate();
    assert.equal(f.nodes.submitPackageBtn.disabled, true, 'Publishing must stay disabled while packaging.');
    assert.equal(f.fixture.window.currentTemplateData.packageInProgress, true);
    await f.fixture.packageTemplate();
    await new Promise(setImmediate);
    assert.equal(f.calls.length, 2, 'Repeated packaging clicks must not start overlapping requests.');
    await f.fixture.submitPackage();
    assert.equal(f.calls.length, 2, 'Submission while packaging must not start a request.');
    f.finish.resolve({ok: true, json: async () => ({success: true, packageFile: 'Guide.zip'})});
    await packaging;
    assert.equal(f.fixture.window.currentTemplateData.packageReady, true);
    assert.equal(f.fixture.window.currentTemplateData.packageInProgress, false);
    assert.equal(f.nodes.submitPackageBtn.disabled, false, 'Only successful packaging enables publishing.');
    assert.equal(f.nodes.packageTemplateBtn.disabled, false);
    assert.equal(f.nodes.finalizePublicationInfoBtn.disabled, false);
    f.nodes.catalogDestinationLive.checked = true;
    await f.fixture.submitPackage();
    assert.equal(f.livePrepares(), 1, 'A successfully packaged template can proceed to live preparation.');
    f.fixture.setTemplatePackageReadiness(false);
    assert.equal(f.nodes.submitPackageBtn.disabled, true, 'Saving publication changes must require repackaging.');
    assert.equal(f.nodes.packageCheckmark.style.visibility, 'hidden');
    await f.fixture.submitPackage();
    assert.equal(f.livePrepares(), 1);
    f.fixture.setTemplatePackageReadiness(true);
    await f.fixture.initializePackagePublish({name: 'Second', path: 'Second/Second.md'});
    assert.equal(f.nodes.submitPackageBtn.disabled, true, 'A new selection must not inherit the previous package success.');
    assert.equal(f.fixture.window.currentTemplateData.packageReady, false);
    assert.equal(f.nodes.finalizeCheckmark.style.visibility, 'hidden');

    const restored = packageFixture();
    restored.fixture.isTemplateValidated = () => true;
    await restored.fixture.initializePackagePublish({name: 'Guide', path: 'Guide/Guide.md'});
    assert.equal(restored.fixture.window.currentTemplateData.packageReady, true,
        'A verified, unchanged package restores publishing readiness.');
    assert.equal(restored.nodes.submitPackageBtn.disabled, false);
    restored.nodes.catalogDestinationLive.checked = true;
    restored.setPackageStatus({success: true, ready: false, reason: 'Template changed.'});
    await restored.fixture.submitPackage();
    assert.equal(restored.livePrepares(), 0, 'A stale package cannot be sent to the live catalog.');
    assert.equal(restored.fixture.window.currentTemplateData.packageReady, false);
    assert.equal(restored.notices.at(-1)[0], 'Template changed.');

    const staleRestore = packageFixture();
    staleRestore.fixture.isTemplateValidated = () => true;
    staleRestore.setPackageStatus({success: true, ready: false});
    await staleRestore.fixture.initializePackagePublish({name: 'Guide', path: 'Guide/Guide.md'});
    assert.equal(staleRestore.nodes.submitPackageBtn.disabled, true, 'A stale package is not restored.');

    const pendingRestore = packageFixture();
    pendingRestore.fixture.isTemplateValidated = () => true;
    let finishReadiness;
    pendingRestore.setPackageStatus(new Promise(resolve => { finishReadiness = resolve; }));
    const restoring = pendingRestore.fixture.initializePackagePublish({name: 'Guide', path: 'Guide/Guide.md'});
    await new Promise(setImmediate);
    pendingRestore.fixture.setTemplatePackageReadiness(false);
    finishReadiness({success: true, ready: true, revision: ''});
    await restoring;
    assert.equal(pendingRestore.nodes.submitPackageBtn.disabled, true,
        'An obsolete readiness response cannot undo a concurrent invalidation.');

    const validated = packageFixture();
    validated.fixture.window.templateIncludedFiles = new Map([['Guide', new Set(['included.md', 'common/Introduction.md'])]]);
    validated.fixture.setTemplatePackageReadiness(false);
    assert.equal(await validated.fixture.handleValidationResult({success: true},
        {name: 'Guide', markdownFile: 'Guide/Guide.md'}), true);
    assert.equal(validated.fixture.recordedValidation.file, 'Guide/Guide.md');
    assert.deepEqual(Array.from(validated.fixture.recordedValidation.dependencies), ['Guide/included.md', 'Guide/common/Introduction.md']);
    assert.equal(validated.fixture.window.currentTemplateData.packageReady, true,
        'Manual validation restores the unchanged package without repackaging.');

    const withCover = packageFixture([{path: 'Front.svg', content: 'fixture', sha256: 'digest'}]);
    const coverRun = withCover.fixture.packageTemplate();
    await new Promise(setImmediate);
    const body = new URLSearchParams(withCover.calls[1][1].body);
    assert.deepEqual(JSON.parse(body.get('coverPatches')), {
        'Front.svg': {sha256: 'digest', patches: [{path: [0, 0], template_text: 'fixture'}]}
    }, 'packaging sends instance-generated cover patches and the captured source hash');
    withCover.finish.resolve({ok: true, json: async () => ({success: true})});
    await coverRun;

    const sourceFailed = packageFixture([], true);
    await sourceFailed.fixture.packageTemplate();
    assert.equal(sourceFailed.calls.length, 1, 'A failed source listing must not create a package.');
    assert.equal(sourceFailed.nodes.submitPackageBtn.disabled, true);
    assert.equal(sourceFailed.notices.at(-1)[0], 'Cover sources are unavailable.');

    for (const failure of ['backend', 'http', 'json', 'network', 'properties-changed']) {
        const failed = packageFixture();
        failed.fixture.setTemplatePackageReadiness(true);
        const run = failed.fixture.packageTemplate();
        assert.equal(failed.nodes.submitPackageBtn.disabled, true, 'Repackaging must immediately invalidate an earlier successful ZIP.');
        if (failure === 'network') {
            failed.finish.reject(new Error('Disconnected'));
        } else {
            if (failure === 'properties-changed') failed.fixture.setTemplatePackageReadiness(false);
            failed.finish.resolve({ok: failure !== 'http', json: async () => {
                if (failure === 'json') throw new Error('Invalid JSON');
                return {success: failure === 'properties-changed', message: 'Package failed'};
            }});
        }
        await run;
        assert.equal(failed.nodes.submitPackageBtn.disabled, true, `${failure} must not enable publishing.`);
        assert.equal(failed.fixture.window.currentTemplateData.packageReady, false);
        assert.equal(failed.fixture.window.currentTemplateData.packageInProgress, false);
        assert.ok(failed.notices.length > 0, `${failure} must surface an explicit error.`);
        if (failure === 'properties-changed') {
            assert.equal(failed.calls.length, 1, 'Changed properties must stop packaging before the create request.');
        }
        const [message, title, type] = failed.notices.at(-1);
        assert.equal(title, 'Package Error', `${failure} must show the error title in the header.`);
        assert.equal(type, 'error');
        if (failure === 'backend') assert.equal(message, 'Package failed');
        if (failure === 'http') assert.equal(message, 'Failed to communicate with packaging service');
    }
    const publishSource = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
    assert.match(publishSource, /if \(authorProperties && window\.currentTemplateData\?\.name === lastSelection\.publicationName\) \{\s*setTemplatePackageReadiness\(false\);/,
        'Saving the selected template publication properties must invalidate its package.');
    console.log('PASS package prerequisite for local/live, successful packaging, in-flight/failure guards, selection reset and metadata invalidation');

    await checkSubmissionSpinner({ok: false, status: 403});
    await checkSubmissionSpinner(new Error('Network failed'), true);
    // The existing outcome renderer must replace the spinner, not leave it below the result.
    let markup = '<img src="processing.gif">';
    const outcomeStatus = {
        style: {},
        get innerHTML() { return markup; },
        set textContent(value) { markup = value; },
    };
    const sandbox = vm.createContext({
        document: {getElementById: () => outcomeStatus},
        window: {},
        showAlert() {},
    });
    vm.runInContext(source.slice(start, end), sandbox);
    sandbox.displayPackageSubmissionOutcome({success: true, published: true, validation: {valid: true}});
    assert.equal(outcomeStatus.innerHTML, '✓ Submitted and enabled');
    assert.equal(outcomeStatus.style.visibility, 'visible');
    console.log('PASS submission spinner appears while pending, clears on early/network failure, and is replaced by success');
})().catch(error => { console.error(error); process.exitCode = 1; });
