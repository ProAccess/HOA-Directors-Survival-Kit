const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const edit = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const section = (source, startMarker, endMarker) => {
    const start = source.indexOf(startMarker);
    const end = source.indexOf(endMarker, start);
    assert.ok(start >= 0 && end > start, `Missing section: ${startMarker}`);
    return source.slice(start, end);
};

const timingModule = fs.readFileSync(path.join(root, 'js/processing-time.js'), 'utf8');
const loadTiming = (hoaFetch = async () => ({ ok: false })) => {
    const window = { hoaFetch };
    vm.runInNewContext(timingModule, { window, FormData, console: { warn() {} } });
    return window.HOAProcessingTime;
};
const escapeText = text => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;');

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
        window: { _createDocGenerationContext: { composition_ai_enabled: true },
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
    delete scope.window._publishStartTimedStatus;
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
        canCreateDocument: true, escapeHtml: escapeText, HOAProcessingTime: loadTiming()
    };
    vm.runInNewContext((progressHelpers + messageHelper).replace(/<\?php[\s\S]*?\?>/g, ''), progressScope);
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
    progressScope.HOAProcessingTime = { note: () => 'This usually takes about 2 minutes & more.' };
    progressTick();
    assert.match(statusNodes.pubGenErrMsg.innerHTML, /^<img[^>]*><span[^>]*>This usually takes about 2 minutes &amp; more\.<\/span><br><span[^>]*> Next document/,
        'the expected time sits above the current step and leaves the spinner first');
    progressScope.clearProcessingState();

    const timedStatusCode = section(publish, '        let statusTimerHandle = null;',
        '        window._publishStartTimedStatus = startTimedStatus;');
    let publishTick;
    const publishMessages = [];
    const publishScope = {
        window: {},
        templateRowId: 'row', Date: { now: () => now }, escapeHtml: escapeText, HOAProcessingTime: loadTiming(),
        showProcessingStatusInTemplateRow: (_id, message) => publishMessages.push(message),
        setInterval: callback => { publishTick = callback; return 1; },
        clearInterval() {}
    };
    vm.runInNewContext(`${timedStatusCode.replace(/<\?php[\s\S]*?\?>/g, '')}
        this.setStatus = startTimedStatus; this.stopStatus = stopTimedStatus;`, publishScope);
    publishScope.setStatus('Analyzing...');
    assert.match(publishMessages.at(-1), /Analyzing\.\.\. \(0s\)/);
    now += 2000;
    publishTick();
    assert.match(publishMessages.at(-1), /Analyzing\.\.\. \(2s\)/);
    publishScope.setStatus('Assembling...');
    publishTick();
    assert.match(publishMessages.at(-1), /Assembling\.\.\. \(2s\)/);
    const newerPublishStatus = () => {};
    publishScope.window._publishStartTimedStatus = newerPublishStatus;
    publishScope.stopStatus();
    assert.equal(publishScope.window._publishStartTimedStatus, newerPublishStatus,
        'an older publish cannot remove a newer publish callback');
    const messageCount = publishMessages.length;
    publishScope.setStatus('Stale callback');
    publishTick();
    assert.equal(publishMessages.length, messageCount, 'stopped publish callbacks cannot restart or update the timer');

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
        window: { HOA_CONFIG: {} }, HOAProcessingTime: loadTiming(),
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
        showProcessingMessage() {}, lockProcessingStatusMessage() {}, unlockProcessingStatusMessage() {}, hideEditorHandoffOverlay() {}, updateErrorMessage() {}, clearProcessingState() {},
        saveToFile: async (_id, _path, content) => { saved = content; },
        cleanupGeneratedMarkdownFiles: async () => { throw new Error('Unexpanded includes must be retained'); },
        handoffDocumentToEditor: async content => { editorContent = content; },
    };
    generationScope.window.fields = generationScope.fields;
    vm.runInNewContext(fs.readFileSync(path.join(root, 'js/attorney-review.js'), 'utf8'), { window: generationScope.window });
    generationScope.HOAAttorneyReview = generationScope.window.HOAAttorneyReview;
    vm.runInNewContext(fenceScanner, generationScope);
    vm.runInNewContext(generation.replace(/<\?php[\s\S]*?\?>/g, 'false'), generationScope);
    const authorResult = await generationScope.genDoc2('/templates/', literal, null, {
        isAuthorMode: true, validationMode: true, customize: false, aiEnhanceEnabled: true
    });
    assert.equal(authorResult.processedContent, literal, 'author no-customization path retains literal codes and whitespace');
    assert.equal(evaluations, 0);
    assert.equal(includes, 0);
    assert.equal(generationScope.window._createDocGenerationContext.create_ai_enhance_enabled, false);
    const authorFolderResult = await generationScope.genDoc2('/templates/Correct_Guide/', literal, null, {
        isAuthorMode: true, validationMode: true, customize: false
    });
    assert.equal(authorFolderResult.success, true);
    assert.equal(generationScope.window._createDocGenerationContext.generated_doc_folder, 'Correct_Guide',
        'Test Publish uses its template folder, not a previously selected normal document folder');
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

    // The draft notice: first in documents that discuss the law, absent from the rest.
    const notice = generationScope.HOAAttorneyReview;
    assert.equal(notice.isIn(customizedResult.processedContent), false);
    const noticed = await generationScope.genDoc2('/templates/', literal, null, {
        isAuthorMode: true, validationMode: true, skipPreValidation: true, attorneyReviewNotice: true
    });
    assert.match(noticed.processedContent, /^\\newpage\n\n## DRAFT: ATTORNEY REVIEW REQUIRED\n[\s\S]*<hr \/>\n\\newpage\n\n# Codes/);
    for (const [allowed, expected] of [['true', true], ['false', false]]) {
        generationScope.sel_pub_div = { dataset: { customize: 'true', allowAiEnhancement: allowed } };
        await generationScope.genDoc2('/documents/', literal, null, {});
        assert.equal(notice.isIn(saved), expected, 'a new document follows the author\'s Allow AI Enhancement setting');
    }
    generationScope.sel_pub_div = { dataset: { customize: 'false', allowAiEnhancement: 'true' } };
    assert.equal(notice.addTo(noticed.processedContent), noticed.processedContent, 'it is never added twice');
    assert.match(notice.addTo('---\ntitle: A\n---\n\n\\newpage\n\nText'), /^---\ntitle: A\n---\n\\newpage\n\n## DRAFT[\s\S]*<hr \/>\n\\newpage\n\nText$/, 'front matter stays first, with one page break after the notice');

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

    const governingRequests = [];
    const governingProgress = [];
    Object.assign(generationScope, {
        FormData, AbortController, setInterval, clearInterval,
        escapeHtml: text => String(text).replace(/</g, '&lt;'),
        hoaFetch: async (_url, {body}) => {
            governingRequests.push({action: body.get('action'), id: body.get('assn_ID')});
            return {ok: true, json: async () => body.get('action') === 'checkAiProviderHealth' ?
                {success: true, available: true} : {success: true, changed: [], cached: [], errors: []}};
        }
    });
    const authorOptions = {
        isAuthorMode: true, validationMode: true, skipPreValidation: true,
        selectedProfile: {filename: 'Profile_123456789012TESTAA.json'},
        onGoverningProgress: (message, action = '') => governingProgress.push({message, action})
    };
    for (const statute of [false, true]) {
        for (const governing of [false, true]) {
            governingRequests.length = 0;
            const result = await generationScope.genDoc2('/templates/', 'Plain text', null,
                {...authorOptions, aiEnhanceEnabled: statute, governingIntegrationEnabled: governing});
            assert.equal(result.success, true);
            assert.equal(generationScope.window._createDocGenerationContext.create_ai_enhance_enabled, governing);
            assert.equal(generationScope.window._createDocGenerationContext.composition_ai_enabled, statute);
            assert.deepEqual(governingRequests, governing ? [
                {action: 'checkAiProviderHealth', id: '123456789012TESTAA'},
                {action: 'prepareGovdocModifiedTopics', id: '123456789012TESTAA'}
            ] : [], 'Governing extraction follows its own checkbox for the selected test profile.');
        }
    }
    assert.ok(governingProgress.some(status => status.message === 'Analyzing governing-documents... accessing AI'));
    assert.ok(governingProgress.every(status => !status.action && !/button|extract|reachable|anthropic|\d+ms/i.test(status.message)),
        'progress uses plain words and offers no way to leave topics half finished');
    assert.ok(governingProgress.some(status => status.message.includes('No modifications found')));
    assert.match(governingProgress.at(-1).message, /Assembling components/);
    assert.equal(generationScope.window.cancelGovdocExtraction, undefined);

    governingProgress.length = 0;
    let poll, finishProgress, finishExtraction, extractionReady;
    const extractionReadyPromise = new Promise(resolve => { extractionReady = resolve; });
    generationScope.setInterval = callback => { poll = callback; return 42; };
    generationScope.clearInterval = () => {};
    generationScope.hoaFetch = async (_url, {body}) => {
        const action = body.get('action');
        if (action === 'checkAiProviderHealth') {
            return {ok: true, json: async () => ({success: true, available: true})};
        }
        if (action === 'getGovdocExtractionProgress') {
            return new Promise(resolve => { finishProgress = resolve; });
        }
        assert.equal(action, 'prepareGovdocModifiedTopics');
        extractionReady();
        return new Promise(resolve => { finishExtraction = resolve; });
    };
    const completedRun = generationScope.genDoc2('/templates/', 'Plain text', null,
        {...authorOptions, governingIntegrationEnabled: true});
    await extractionReadyPromise;
    const timedRun = generationScope.HOAProcessingTime.begin({url: '/', kind: 'publish', publication: 'Guide', format: 'pdf'});
    const activePoll = poll();
    finishProgress({ok: true, json: async () => ({success: true, available: true, progress: {phase: 'processing', current_topic: 'meetings/minutes_requirement',
        ai_topics_total: 9, ai_topics_done: 2, ai_reason: 'guidance_updated', ai_seconds_per_topic: 9, error_count: 0}})});
    await activePoll;
    assert.equal(governingProgress.at(-1).message, 'Topic 3 of 9 — Meetings: minutes requirement');
    assert.match(generationScope.HOAProcessingTime.note(timedRun), /^State guidance has been updated\. Refreshing 9 topics adds about 2 minutes\./);
    const latePoll = poll();
    finishExtraction({ok: true, json: async () => ({success: true, changed: [], errors: []})});
    assert.equal((await completedRun).success, true);
    finishProgress({ok: true, json: async () => ({
        success: true, available: true, progress: {phase: 'starting'}
    })});
    await latePoll;
    assert.match(governingProgress.at(-1).message, /Assembling components/,
        'a late poll cannot restore an earlier step after the topics are finished');
    assert.equal(generationScope.HOAProcessingTime.note(timedRun), '', 'the countdown ends with the step');

    const applyReportCode = section(generate, '        const applyCompositionFinalizeResult = (finalizeResult) => {',
        '        const finalizeCompositionEntries = async () => {');
    const reportResultScope = {
        window: {}, textMarkup: '', textDisplay: '', generatedFolderForRun: 'Directors_Handbook',
        assnIdForGeneration: 'association', isAuthorModeTestPublish: false,
        sel_pub_name: 'Directors Handbook', genErrors: [], genErrNum: 0,
        console: { log() {}, warn() {} }
    };
    vm.runInNewContext(`${applyReportCode}\nthis.applyResult = applyCompositionFinalizeResult;`, reportResultScope);
    reportResultScope.applyResult({
        markdown: 'body', substituted: 1, unresolved: [], window_count: 1, flagged_count: 0,
        report_path: '/safe/Report_Composition-run.md', report_content: '# Optimization report'
    });
    assert.equal(reportResultScope.window._compositionResult.report_content, '# Optimization report');
    assert.equal(reportResultScope.window._compositionResult.report_is_author_mode, false);
    assert.equal(reportResultScope.window._compositionResult.report_document_name, 'Directors Handbook');
    assert.equal(reportResultScope.window._compositionResult.report_relpath,
        'Directors_Handbook/reports/Report_Composition-run.md');

    const attorneyViewer = section(publish, '    async function viewAttorneyReport(pubName, selectedDocument) {',
        '    /** Displays the latest composition report');
    const timingWindow = {};
    vm.runInNewContext(fs.readFileSync(path.join(root, 'js/processing-time.js'), 'utf8'), { window: timingWindow });
    const timing = timingWindow.HOAProcessingTime;
    let attorneyDialog, attorneyAlert, attorneyPrint, attorneyRequest, attorneyBlob, attorneyAuthorMode = false;
    let attorneyProfile = {filename: 'Profile_123456789012TESTAA.json'};
    let attorneyDocument = 'Guide.md';
    const formatterSource = section(profiler, '        function formatLocalDateTime(value) {', '        /**');
    const formatLocalDateTime = vm.runInNewContext(`${formatterSource}; formatLocalDateTime`);
    assert.match(formatLocalDateTime('2026-12-22T16:20:52-08:00'), /^December 2[23], 2026 at \d{1,2}:20\s[AP]M \S+$/);
    assert.equal(formatLocalDateTime('2026-12-22'), 'December 22, 2026', 'a date without a time is not shifted by the time zone');
    assert.deepEqual(['', null, 'Not recorded', '55.1-1816'].map(formatLocalDateTime), ['', '', 'Not recorded', '55.1-1816']);
    const attorneyScope = {
        formatLocalDateTime,
        fields: {assn_ID: {value: 'association'}}, FormData, Blob, Date,
        isCurrentlyInAuthorMode: () => attorneyAuthorMode,
        getSelectedTestProfile: () => attorneyProfile,
        extractAssociationIdFromProfileFilename: filename => filename.replace(/^Profile_/, '').replace(/\.json$/, ''),
        getSelectedRootMdFileForTemplate: () => attorneyDocument,
        escapeHtml: text => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'),
        URL: {createObjectURL: blob => { attorneyBlob = blob; return 'blob:attorney'; }, revokeObjectURL() {}},
        showDialog: options => { attorneyDialog = options; },
        showAlert: options => { attorneyAlert = options; },
        FILE_UTILS_URL: '/files', console, HOAReportPrint: {prepare: report => { attorneyPrint = report; }},
        hoaFetch: async (_url, request) => {
            attorneyRequest = request.body;
            return {ok: true, json: async () => ({
                success: true, jurisdiction: 'California', generated_at: '2026-01-01', files_analyzed: 1,
                analyzed_documents: ['Bylaws.txt'], unavailable_documents: ['CCRs.txt'],
                topics_available: 2, topics_compared: [{topic: 'meetings/notice', date: '2026-01-01', outcome: 'unverified'}],
                topics_missing: ['election/notice'],
                defects: [{severity: 'unclassified', category: 'Potential issue', document: 'Bylaws.txt',
                    statute_reference: 'Reference', matched_text: '<unsafe>'}]
            })};
        }
    };
    vm.runInNewContext(attorneyViewer, attorneyScope);
    await attorneyScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.equal(attorneyRequest.get('action'), 'getAttorneyGoverningReport');
    assert.equal(attorneyRequest.get('assn_ID'), 'association');
    const attorneyText = await attorneyBlob.text();
    assert.match(attorneyText, /1\. \*\*Potential issue\*\*/);
    assert.match(attorneyText, /Documents without current extracted text: CCRs\.txt/);
    assert.match(attorneyText, /State-specific Adaptive Topics with saved results: 1 of 2/);
    assert.match(attorneyText, /outcome unverified/);
    assert.match(attorneyText, /Topics without a usable saved result: election\/notice/);
    assert.match(attorneyText, /not a legal opinion/);
    assert.match(attorneyText, /&lt;unsafe&gt;/);
    assert.doesNotMatch(attorneyText, /optimization|harmoniz/i);
    assert.match(attorneyDialog.title, /Report For Attorney/);
    assert.deepEqual([attorneyPrint.title, attorneyPrint.markdown], ['Report For Attorney - Guide', attorneyText], 'the Print button prints the report shown');
    attorneyAuthorMode = true;
    await attorneyScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.equal(attorneyRequest.get('assn_ID'), '123456789012TESTAA');
    assert.match(await attorneyBlob.text(), /author test profile/);
    attorneyAuthorMode = false;
    attorneyScope.hoaFetch = async () => ({ok: true, json: async () => ({
        success: true, jurisdiction: 'California', generated_at: '2026-01-01', files_analyzed: 0, analyzed_documents: [],
        unavailable_documents: ['Bylaws.txt'], defects: [], topics_available: 1, topics_compared: [],
        topics_missing: ['election/notice']
    })});
    await attorneyScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.match(await attorneyBlob.text(), /No governing documents could be screened/);
    assert.match(await attorneyBlob.text(), /No current saved comparisons are available/);
    attorneyDialog = undefined;
    attorneyScope.hoaFetch = async () => ({ok: true, json: async () => ({success: true})});
    await attorneyScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.equal(attorneyDialog, undefined);
    assert.equal(attorneyAlert.title, 'Report For Attorney Unavailable');
    attorneyDialog = undefined;
    attorneyScope.hoaFetch = async () => {
        attorneyDocument = 'Other.md';
        return {ok: true, json: async () => ({success: true})};
    };
    await attorneyScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.equal(attorneyDialog, undefined);
    assert.equal(attorneyAlert.title, 'Selection Changed');
    // Statute check: complete documents go to the AI provider only after the user agrees, and parts are reviewed one by one.
    attorneyDocument = 'Guide.md';
    const advisoryState = {done: new Set(), reviewed: [], reply: null};
    const advisoryGroup = (key, label) => ({key, label, expected_seconds: 40, reviewed_at: advisoryState.done.has(key) ? '2026-12-22T10:00:00' : '',
        sections: advisoryState.done.has(key) ? {['Code ' + key]: 'conflict'} : {}, not_applicable: []});
    const advisoryDialogs = [];
    const advisoryTimes = [];
    let advisoryAnswer = 'run';
    const advisoryScope = {
        ...attorneyScope, window: {}, AbortController, console: {error() {}}, setInterval, clearInterval, HOAProcessingTime: timing,
        document: {getElementById: id => ({closest: () => 'progress-dialog', set textContent(text) { if (id === 'attorneyAdvisoryTimeLeft') advisoryTimes.push(text); }})},
        showDialog: options => {
            advisoryDialogs.push(options);
            if (/Check Your Governing/.test(options.title)) {
                if (advisoryAnswer !== 'cancel') advisoryScope.window._attorneyAdvisoryChoice = advisoryAnswer;
                setImmediate(options.onClose);
            }
        },
        closeDialog() {},
        hoaFetch: async (_url, request) => {
            if (request.body.get('action') === 'reviewGoverningDocumentsGroup') {
                const key = request.body.get('statute_group');
                advisoryState.reviewed.push(key);
                if (advisoryState.reply) return advisoryState.reply(key);
                advisoryState.done.add(key);
                return {ok: true, status: 200, json: async () => ({success: true})};
            }
            return {ok: true, json: async () => ({
                success: true, jurisdiction: 'California', generated_at: '2026-12-22', files_analyzed: 1,
                analyzed_documents: ['Bylaws <1>.pdf'], unavailable_documents: [], topics_available: 0, topics_compared: [],
                topics_missing: [], defects: [],
                advisory: {can_run: true, provider: 'Provider', law_may_have_changed_on: advisoryState.lawChange || '', document_labels: {'Bylaws.pdf': 'Bylaws'}, groups: [advisoryGroup('a', 'Meetings'), advisoryGroup('b', 'Elections')],
                    sources: {'Code a': {url: 'https://law.test/a', checked: '2026-12-22'}},
                    findings: advisoryState.done.size ? [
                        {document: 'Bylaws.pdf', location: '6.4', quote: 'Meetings are closed to Owners.', priority: 'high',
                            points: [{section: 'Code a', effect: 'It closes meetings.', conflict: 'The statute opens them.', priority: 'high',
                                statute: [{section: 'Code a', subdivision: '(b)', quote: 'Members may attend.'}]}]},
                        {document: 'Bylaws.pdf', location: '', quote: 'A minor point.', priority: 'low',
                            points: [{section: 'Code a', effect: 'Minor.', conflict: 'Depends.', priority: 'low',
                                statute: [{section: 'Code a', subdivision: '', quote: 'Another rule.'}]}]}] : []}
            })};
        }
    };
    vm.runInNewContext(attorneyViewer, advisoryScope);
    advisoryAnswer = 'cancel';
    attorneyBlob = null;
    await advisoryScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.deepEqual([advisoryState.reviewed.length, attorneyBlob], [0, null], 'declining sends nothing and shows nothing');
    assert.match(advisoryDialogs[0].dialogMsg, /full text of these documents to our AI provider, Provider/);
    assert.match(advisoryDialogs[0].dialogMsg, /Bylaws &lt;1&gt;\.pdf/);
    assert.match(advisoryDialogs[0].dialogMsg, /attorney must review/);
    advisoryAnswer = 'skip';
    await advisoryScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.equal(advisoryState.reviewed.length, 0, 'viewing without the check sends nothing');
    assert.match(await attorneyBlob.text(), /full statute check has not been completed/);
    advisoryAnswer = 'run';
    await advisoryScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.deepEqual(advisoryState.reviewed, ['a', 'b']);
    assert.deepEqual(advisoryTimes, ['About 2 minutes left', 'Less than a minute left']);
    assert.match(advisoryDialogs.find(dialog => /Check Your/.test(dialog.title)).dialogMsg, /It takes about 2 minutes\./);
    const advisoryText = await attorneyBlob.text();
    assert.ok(advisoryText.indexOf('Members may attend') < advisoryText.indexOf('Appendix A')
        && advisoryText.indexOf('Depends.') > advisoryText.indexOf('Appendix A'), 'minor findings go to the appendix');
    assert.match(advisoryText, /This is not legal advice/);
    assert.doesNotMatch(advisoryText, /\d{4}-\d{2}-\d{2}/, 'dates are readable');
    advisoryText.split('\n').filter(line => line.includes('“')).forEach(line => assert.match(line,
        /^   - \*\*(The association’s .+ (say|says)|The statute says, .+):\*\* “|^Each line names its source/, 'every quotation names its source: ' + line));
    assert.match(advisoryText, new RegExp(['The association’s Bylaws say:\\*\\* “Meetings are closed to Owners\\.”', 'AI summary of that provision:\\*\\* It closes meetings\\.',
        'The statute says, Code a\\(b\\):\\*\\* “Members may attend\\.”', 'AI comment on the possible conflict:\\*\\* The statute opens them\\.'].map(line => '   - \\*\\*' + line).join('\\n')),
        'each line names the document, the statute or the AI as its source');
    assert.doesNotMatch(advisoryText, /This report is incomplete|may be out of date/);
    advisoryState.lawChange = '2027-01-01';
    await advisoryScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.match(await attorneyBlob.text(), /may be out of date\.\*\* It was last checked on December 22, 2026\. New laws commonly take effect on January 1, 2027/);
    advisoryState.lawChange = '';
    advisoryDialogs.length = 0;
    await advisoryScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.equal(advisoryState.reviewed.length, 2, 'a saved check is shown without asking or sending again');
    assert.doesNotMatch(advisoryDialogs[0].title, /Check Your/);
    advisoryState.done = new Set(['a']);
    advisoryState.reviewed = [];
    advisoryState.reply = () => ({ok: false, status: 429, json: async () => ({success: false, error: 'Daily limit reached.'})});
    await advisoryScope.viewAttorneyReport('Guide', 'Guide.md');
    assert.deepEqual(advisoryState.reviewed, ['b'], 'only the unfinished part is requested');
    assert.match(await attorneyBlob.text(), /This report is incomplete.*Elections.*Daily limit reached/);

    assert.doesNotMatch(edit, /onclick="viewOptimizationReport\(\)"/, 'normal editor no longer offers the debugging report');
    assert.match(publish, /Report For Attorney/);

    const reportViewer = section(publish, '    async function viewOptimizationReport(pubName) {',
        '    /**\n     * Publish a template');
    let reportDialog, reportAlert, reportRequest, revokedUrl, reportAuthorMode = false;
    let selectedReportProfile = {filename: 'Profile_123456789012TESTAA.json'};
    const reportScope = {
        window: { _compositionResult: {
            report_content: '# Report\n<review>',
            report_is_author_mode: false,
            report_document_name: 'Directors Handbook',
            report_relpath: 'Guide/reports/Report_Composition-run.md',
            report_assn_id: 'test-association'
        } },
        CURRENT_USER_IS_ADMIN: false, FormData, Blob,
        isCurrentlyInAuthorMode: () => reportAuthorMode,
        getSelectedTestProfile: () => selectedReportProfile,
        extractAssociationIdFromProfileFilename: filename => filename.replace(/^Profile_/, '').replace(/\.json$/, ''),
        escapeHtml: text => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'),
        URL: { createObjectURL: () => 'blob:report', revokeObjectURL: url => { revokedUrl = url; } },
        showDialog: options => { reportDialog = options; },
        showAlert: options => { reportAlert = options; },
        fields: { assn_ID: { value: 'different-association' } },
        FILE_UTILS_URL: '/files',
        hoaFetch: async (_url, request) => {
            reportRequest = request.body;
            return {ok: true, json: async () => ({
                content: '# Author report', error: null, filename: 'Report_Composition-latest.md'
            })};
        },
        console
    };
    vm.runInNewContext(reportViewer, reportScope);
    await reportScope.viewOptimizationReport();
    assert.equal(reportRequest, undefined, 'normal mode cannot access the optimization viewer');
    reportAuthorMode = true;
    reportScope.CURRENT_USER_IS_ADMIN = true;
    reportScope.window._compositionResult = null;
    await reportScope.viewOptimizationReport('Test Guide');
    assert.equal(reportRequest.get('assn_ID'), '123456789012TESTAA');
    assert.equal(reportRequest.get('template_folder'), 'Test Guide');
    assert.equal(reportRequest.get('latest_optimization_report'), '1');
    assert.match(reportDialog.dialogMsg, /# Author report/);
    assert.match(reportDialog.dialogMsg, /download="Report_Composition-latest\.md"/);
    reportDialog.onClose();
    assert.equal(revokedUrl, 'blob:report');
    reportRequest = undefined;
    selectedReportProfile = null;
    await reportScope.viewOptimizationReport('Test Guide');
    assert.equal(reportAlert.title, 'Select a Test Profile');
    assert.equal(reportRequest, undefined, 'a report lookup requires a selected test profile');
    selectedReportProfile = {filename: 'Profile_123456789012TESTAA.json'};
    reportScope.hoaFetch = async () => ({
        ok: false, status: 404, json: async () => ({error: 'No report'})
    });
    await reportScope.viewOptimizationReport('Test Guide');
    assert.equal(reportAlert.title, 'No Optimization Report Found');
    reportDialog = undefined;
    reportScope.hoaFetch = async () => {
        selectedReportProfile = {filename: 'Profile_123456789013TESTBB.json'};
        return {ok: true, json: async () => ({content: '# Previous profile report'})};
    };
    await reportScope.viewOptimizationReport('Test Guide');
    assert.equal(reportDialog, undefined, 'a report is not shown after switching test profiles');
    assert.equal(reportAlert.title, 'Test Profile Changed');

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
        '        // Only publications whose author allows AI enhancement');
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
