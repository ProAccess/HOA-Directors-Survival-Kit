const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const section = (source, startMarker, endMarker) => {
    const start = source.indexOf(startMarker);
    const end = source.indexOf(endMarker, start);
    assert.ok(start >= 0 && end > start, `Missing section: ${startMarker}`);
    return source.slice(start, end);
};

async function run() {
    const updater = section(profiler, '            function updateGenerationProgressStatus(message) {',
        '            // 🔒 Protect fenced code blocks');
    const finalStatus = section(profiler, '            {\n                const statusCtx = window._genStatusContext || null;\n                Logger.debug(`Expression finalization complete.`);',
        '            // Reset evaluation timer');
    for (const [context, expected] of [
        [{ isAuthorModeTestPublish: false }, 'Assembling components and evaluating expressions...'],
        [{ isAuthorModeTestPublish: true }, ''],
        [null, '']
    ]) {
        const nodes = {
            pubGenErrMsg: { innerHTML: 'old', style: {} },
            pubGenErrMsgTop: { innerHTML: 'old', style: {} }
        };
        const scope = {
            window: { _genStatusContext: context },
            document: { getElementById: id => nodes[id] },
            Logger: { debug() {} }, console
        };
        vm.runInNewContext(`${updater}\n${finalStatus}`, scope);
        for (const node of Object.values(nodes)) {
            if (expected) {
                assert.ok(node.innerHTML.includes(expected));
                assert.equal(node.style.display, '');
            } else {
                assert.equal(node.innerHTML, '');
                assert.equal(node.style.display, 'none');
            }
        }
    }

    const contextCode = section(generate, '                const previousGenStatusContext = window._genStatusContext;',
        '                // Collapse excessive blank runs globally');
    for (const fail of [false, true]) {
        const previous = { marker: 'previous' };
        const scope = {
            window: { _genStatusContext: previous }, docWindow_param: null, passNumber: 1,
            governingOverlayActive: false, isAuthorModeTestPublish: false, processedContent: 'body',
            resolveExpressions: async () => {
                assert.notEqual(scope.window._genStatusContext, previous);
                if (fail) throw new Error('test failure');
                return 'resolved';
            }
        };
        const operation = vm.runInNewContext(`(async () => { let textMarkup; ${contextCode} return textMarkup; })()`, scope);
        if (fail) await assert.rejects(operation, /test failure/);
        else assert.equal(await operation, 'resolved');
        assert.equal(scope.window._genStatusContext, previous, 'evaluation context is restored');
    }

    const ticker = section(generate, '    function startCompositionFinalizeTicker(',
        '    function applyLargeFileSideBySideGuardForGeneratedContent(');
    let tick, finishRequest;
    const messages = [], rowMessages = [];
    const scope = {
        window: { _createDocGenerationContext: { create_ai_enhance_enabled: true },
            _publishStartTimedStatus: message => rowMessages.push(message) },
        buildCompositionFinalizeStatus: () => ({ headline: 'working', detail: '' }),
        buildCompositionFinalizeElapsed: seconds => `${seconds}s`,
        buildPublishRowAiStatus: () => 'working',
        showProcessingMessage: (...args) => messages.push(args),
        fetchCompositionProgress: () => new Promise(resolve => { finishRequest = resolve; }),
        setInterval: callback => { tick = callback; return 1; },
        clearInterval() {}
    };
    vm.runInNewContext(ticker, scope);
    const stop = scope.startCompositionFinalizeTicker('', 'id', 'folder', 'run');
    const pending = tick();
    stop();
    finishRequest({ step: 1 });
    await pending;
    assert.equal(messages.length, 1, 'stopped ticker cannot overwrite a later phase');
    assert.deepEqual(rowMessages, ['working', 'Assembling components and evaluating expressions...']);

    const progressHelpers = section(generate, '    let processingStatusLocked = false;',
        '    var is_author =');
    const messageHelper = section(generate, '    function showProcessingMessage(',
        '    // The tab switch and editor initialization');
    let now = 0, progressTick;
    const statusNodes = {
        pubGenErrMsg: { innerHTML: '', style: {} },
        pubGenErrMsgTop: { innerHTML: '', style: {} }
    };
    const progressScope = {
        performance: { now: () => now },
        setInterval: callback => { progressTick = callback; return 42; },
        clearInterval: id => assert.equal(id, 42),
        document: { getElementById: id => statusNodes[id], querySelectorAll: () => [] },
        canCreateDocument: true
    };
    vm.runInNewContext(progressHelpers + messageHelper, progressScope);
    progressScope.startCreateDocProgressTimer();
    progressScope.showProcessingMessage('Extracting...');
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /Elapsed: 0s/);
    now = 12500;
    progressTick();
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /Elapsed: 12s/);
    progressScope.showProcessingMessage('Assembling...', '', 'Elapsed: 0s');
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /Assembling/);
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /Elapsed: 12s/);
    assert.equal((statusNodes.pubGenErrMsg.innerHTML.match(/Elapsed:/g) || []).length, 1);
    progressScope.lockProcessingStatusMessage('Preparing preview...');
    now = 21400;
    progressTick();
    assert.match(statusNodes.pubGenErrMsgTop.innerHTML, /Preparing preview/);
    assert.match(statusNodes.pubGenErrMsgTop.innerHTML, /Elapsed: 21s/);
    progressScope.clearProcessingState();
    progressTick();
    assert.equal(statusNodes.pubGenErrMsg.innerHTML, '', 'stopped timer cannot restore a cleared status');
    progressScope.startCreateDocProgressTimer();
    progressScope.showProcessingMessage('Next document...');
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /Elapsed: 0s/, 'a new document gets a fresh timer');
    progressScope.clearProcessingState();

    const statusRouteNodes = {
        pubGenErrMsg: { innerHTML: '', style: {} },
        pubGenErrMsgTop: { innerHTML: '', style: {} }
    };
    const statusRouteScope = {
        window: { _genStatusContext: { isAuthorModeTestPublish: false } },
        document: { getElementById: id => statusRouteNodes[id] },
        updateErrorMessage: message => progressScope.updateErrorMessage(message),
        console
    };
    progressScope.startCreateDocProgressTimer();
    now += 9000;
    vm.runInNewContext(`${updater}\nupdateGenerationProgressStatus('Evaluating expressions...');`, statusRouteScope);
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /Evaluating expressions/);
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /Elapsed: 9s/, 'expression progress uses the same creation timer');
    progressScope.clearProcessingState();

    const generation = section(generate, '    async function genDoc2(', '    // Note: writeToEditor function');
    let evaluations = 0, includes = 0, saved = '', editorContent = '';
    const literal = '\n# Codes\n\n{assn_name}\n\n{requireOnce("part.md")}\n\n{3 + 2}\n';
    const generationScope = {
        window: { HOA_CONFIG: {} },
        console: { log() {}, warn() {}, error() {} },
        fields: { assn_ID: { value: 'association' } },
        sel_pub_ID: 'ordinary', sel_pub_generated_folder: 'Guide', sel_pub_name: 'Guide',
        sel_pub_filename: 'Guide.md', sel_pub_folder: '/templates/', sel_pub_div: { dataset: { customize: 'false' } },
        document: { getElementById: () => ({ innerHTML: '' }) },
        HOAWorkspaceStorage: { setItem() {} },
        Logger: { debug() {} },
        loadPublicationMetadata: async () => true,
        resolveExpressions: async text => { evaluations++; return text.replace('{assn_name}', 'Example HOA'); },
        getFile: async () => { includes++; return 'Included text'; },
        markPublicationSource: text => text,
        showProcessingMessage() {}, lockProcessingStatusMessage() {}, clearProcessingState() {},
        saveToFile: async (_id, _path, content) => { saved = content; },
        cleanupGeneratedMarkdownFiles: async () => { throw new Error('Unexpanded includes must be retained'); },
        handoffDocumentToEditor: async content => { editorContent = content; },
    };
    generationScope.window.fields = generationScope.fields;
    vm.runInNewContext(generation.replace(/<\?php[\s\S]*?\?>/g, 'false'), generationScope);
    const authorResult = await generationScope.genDoc2('/templates/', literal, null, {
        isAuthorMode: true, validationMode: true, customize: false, aiEnhanceEnabled: true
    });
    assert.equal(authorResult.processedContent, literal, 'author no-customization path retains literal codes and whitespace');
    assert.equal(evaluations, 0);
    assert.equal(includes, 0);
    assert.equal(generationScope.window._createDocGenerationContext.create_ai_enhance_enabled, false);
    const normalResult = await generationScope.genDoc2('/documents/', literal, null, {});
    assert.equal(normalResult.success, true);
    assert.equal(saved, literal, 'normal creation saves the original Markdown with literal codes');
    assert.equal(editorContent, literal, 'normal creation hands the same source to the editor');
    assert.equal(evaluations, 0);
    assert.equal(includes, 0);

    const customizedResult = await generationScope.genDoc2('/templates/', literal, null, {
        isAuthorMode: true, validationMode: true, skipPreValidation: true
    });
    assert.equal(customizedResult.success, true, JSON.stringify(customizedResult));
    assert.ok(customizedResult.processedContent.includes('Example HOA'));
    assert.ok(customizedResult.processedContent.includes('Included text'));
    assert.ok(evaluations > 0 && includes > 0, 'legacy customized processing still runs');
    console.log('PASS creation status remains visible, evaluation context is restored and stopped progress cannot overwrite later phases');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
