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
    console.log('PASS creation status remains visible, evaluation context is restored and stopped progress cannot overwrite later phases');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
