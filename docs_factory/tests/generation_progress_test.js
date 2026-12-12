const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const edit = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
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
    const fenceScanner = section(profiler, '        function maskFencedCodeForScanning(',
        '        // 🎯 MAIN EVALUATION FUNCTION');
    let evaluations = 0, includes = 0, saved = '', editorContent = '';
    const evaluatedInputs = [];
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
        resolveExpressions: async text => {
            evaluations++;
            evaluatedInputs.push(text);
            return text.replace('{assn_name}', 'Example HOA');
        },
        getFile: async () => { includes++; return 'Included text'; },
        markPublicationSource: text => text,
        showProcessingMessage() {}, lockProcessingStatusMessage() {}, clearProcessingState() {},
        saveToFile: async (_id, _path, content) => { saved = content; },
        cleanupGeneratedMarkdownFiles: async () => { throw new Error('Unexpanded includes must be retained'); },
        handoffDocumentToEditor: async content => { editorContent = content; },
    };
    generationScope.window.fields = generationScope.fields;
    vm.runInNewContext(fenceScanner, generationScope);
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

    const fencedExample = '```text\r\n{requireOnce("part.md")}\r\n```\r\n';
    const includeExample = fencedExample + '\r\n{requireOnce("part.md")}\r\n';
    const beforeIncludes = includes;
    const fencedResult = await generationScope.genDoc2('/templates/', includeExample, null, {
        isAuthorMode: true, validationMode: true, skipPreValidation: true
    });
    assert.equal(fencedResult.success, true, JSON.stringify(fencedResult));
    assert.ok(fencedResult.processedContent.includes(fencedExample), 'literal include example is preserved');
    assert.ok(fencedResult.processedContent.includes('Included text'), 'the real include is expanded');
    assert.equal(includes, beforeIncludes + 1, 'the fenced include does not request a file');
    assert.equal(generationScope.maskFencedCodeForScanning(includeExample).length, includeExample.length,
        'masked text preserves match offsets and CRLF line endings');
    const beforePreValidation = evaluatedInputs.length;
    const prevalidated = await generationScope.genDoc2('/templates/', includeExample, null, {
        isAuthorMode: true, validationMode: true
    });
    assert.equal(prevalidated.success, true, JSON.stringify(prevalidated));
    assert.ok(evaluatedInputs[beforePreValidation].includes(fencedExample),
        'pre-validation leaves fenced includes untouched');
    assert.ok(evaluatedInputs[beforePreValidation].includes('__INCLUDE_PLACEHOLDER_0__'),
        'pre-validation protects the actual include');

    const debugLoop = section(edit, '                while ((matches = regex.exec(maskFencedCodeForScanning(currentTextContent)))',
        '                if (includesProcessed) {');
    const debugRequests = [];
    const debugScope = {
        window: { _includedFiles: new Set() },
        console: { log() {}, warn() {}, error() {} },
        Logger: { debug() {}, verbose() {}, error() {} },
        templateFolderPath: '/templates/',
        getFile: async url => { debugRequests.push(url); return 'Included text'; },
        validateIncludedFile: async () => ({isValid: true}),
        markPublicationSource: text => text,
        input: includeExample
    };
    vm.runInNewContext(fenceScanner, debugScope);
    const debugOutput = await vm.runInNewContext(`(async () => {
        let currentTextContent = input, matches, iteration = 0, includesProcessed = false;
        const maxIterations = 50, calcPrependLength = 0;
        const regex = /\\{(?:include|includeOnce|require|requireOnce)\\(([^)]+)\\)\\s*\\}/g;
        ${debugLoop}
        return currentTextContent;
    })()`, debugScope);
    assert.ok(debugOutput.includes(fencedExample), 'Test & Debug retains the fenced example');
    assert.ok(debugOutput.includes('Included text'), 'Test & Debug expands the real include');
    assert.deepEqual(debugRequests, ['/templates/part.md'], 'Test & Debug loads only the real include');

    const sharedGuide = fs.readFileSync(path.join(root,
        'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/Shared_Content.md'), 'utf8');
    const guideRequests = [];
    generationScope.getFile = async url => {
        guideRequests.push(url);
        if (url === '/templates/sections/author/Shared_Content.md') return sharedGuide;
        throw new Error(`Unexpected include request: ${url}`);
    };
    const guideResult = await generationScope.genDoc2('/templates/',
        '{requireOnce("sections/author/Shared_Content.md")}', null, {
            isAuthorMode: true, validationMode: true, skipPreValidation: true
        });
    assert.equal(guideResult.success, true, JSON.stringify(guideResult));
    assert.deepEqual(guideRequests, ['/templates/sections/author/Shared_Content.md'],
        'the guide does not request the example Firm disclaimer');
    assert.ok(guideResult.processedContent.includes('{requireOnce("common/Firm disclaimer.md")}'),
        'the shared-content example remains literal in the generated guide');

    const leftoverGuard = section(generate, '            const leftoverTokens =',
        '        // Surface governing-document legal conflicts');
    const coverGuide = fs.readFileSync(path.join(root,
        'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/author/Cover_Builder_Artwork.md'), 'utf8');
    const runLeftoverGuard = textMarkup => {
        const guardScope = { window: { fields: { assn_name: { value: 'Example HOA' } } },
            console: { error() {} }, textMarkup, genErrors: [], genErrNum: 0 };
        vm.runInNewContext(fenceScanner, guardScope);
        vm.runInNewContext(`${leftoverGuard.replace(/\n        \}\s*$/, '')}`, guardScope);
        return guardScope.genErrors;
    };
    assert.ok(coverGuide.includes('{assn_name} Directors Binder'), 'fixture still documents the variable');
    assert.deepEqual(runLeftoverGuard(coverGuide), [], 'fenced variable examples are not unresolved tokens');
    assert.equal(runLeftoverGuard(`${coverGuide}\n{assn_name} prose\n`).length, 1,
        'unresolved variables outside fences are still reported');
    console.log('PASS creation status remains visible, evaluation context is restored and stopped progress cannot overwrite later phases');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
