<script>
    var canCreateDocument = <?php echo (isset($_SESSION['login']) && $_SESSION['login'] == true) ? 'true' : 'false'; ?>;
    var pub_folder = "<?php echo $url_publications ?>"; // Path to publications folder
    var sel_pub_folder = ""; // Selected publication folder name
    var sel_pub_ID = ""; // Selected publication ID
    var sel_pub_path = ""; // Selected publication path
    var sel_pub_path_full = ""; // Selected publication path full
    var sel_pub_filename = ""; // Selected publication filename
    var sel_pub_name = ""; // Selected publication name
    var sel_pub_generated_folder = ""; // Generated document folder base from pub_filename
    var sel_pub_div = ""; // Selected publication div
    var gen_doc_folder = ""; // Folder for generated documents
    //var gen_doc_filename = ""; // Filename for generated document
    var docWindow; // Window where doc will be displayed
    var docDisplay = ""; // Document display content
    var textEdit = ""; // Document source text
    var textMarkup = ""; // Document source text with successful substitutions plus any error tags
    var textDisplay = ""; // Document source text with successful substitutions plus error messages for display
    var genErrors = []; // Document evaluation error messages to substitute for error tags
    var filesWithErrors = []; // Track files that had template expression errors
    //var numGenErrors = 0; // Number of document evaluation error messages
    var genErrNum = 0; // Error number for document evaluation error messages

    function isCreateAiEnhanceEnabled() {
        if (sel_pub_div?.dataset?.customize === 'false' || sel_pub_div?.dataset?.allowAiEnhancement === 'false' ||
            (sel_pub_div?.dataset?.allowAiEnhancement === undefined && sel_pub_div?.dataset?.coverOnly === 'true')) return false;
        return !!sel_pub_div?.querySelector?.('.ai-enhance-checkbox')?.checked;
    }

    // Expose for later create-document flow decisions.
    window.isCreateAiEnhanceEnabled = isCreateAiEnhanceEnabled;

    // Load publications when DOM is ready
    document.addEventListener('DOMContentLoaded', function() {
        loadPublications();
    });

    // Set up authorModeChanged event listener - use a single setup approach
    function setupAuthorModeListener() {
        document.addEventListener('authorModeChanged', function(event) {
            try {
                loadPublications();
            } catch (error) {
                console.error('Generate.php: Error calling loadPublications():', error);
            }
        });
    }

    // Set up the event listener when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupAuthorModeListener);
    } else {
        setupAuthorModeListener();
    }

    let processingStatusLocked = false;
    let lockedProcessingHtml = '';
    let createDocProgressStartedAt = null;
    let createDocProgressTimer = null;
    let createDocProgressHtml = '';

    function startCreateDocProgressTimer() {
        stopCreateDocProgressTimer();
        createDocProgressStartedAt = performance.now();
        createDocProgressTimer = setInterval(() => {
            if (createDocProgressHtml) updateErrorMessage(createDocProgressHtml, true);
        }, 1000);
    }

    function stopCreateDocProgressTimer() {
        if (createDocProgressTimer !== null) clearInterval(createDocProgressTimer);
        createDocProgressTimer = null;
        createDocProgressStartedAt = null;
        createDocProgressHtml = '';
    }

    // Helper function to update both error message elements
    function updateErrorMessage(message, force = false) {
        if (processingStatusLocked && !force) {
            message = lockedProcessingHtml;
        }

        const hasMessage = String(message || '').trim() !== '';
        if (createDocProgressStartedAt !== null) {
            createDocProgressHtml = hasMessage ? message : '';
            if (hasMessage) {
                const elapsedSecs = Math.max(0, Math.floor((performance.now() - createDocProgressStartedAt) / 1000));
                message += `<br><span style="color: var(--icon-color); font-size: 0.95em; margin-left: 32px; display: inline-block;">Elapsed: ${elapsedSecs}s</span>`;
            }
        }

        const bottomError = document.getElementById('pubGenErrMsg');
        const topError = document.getElementById('pubGenErrMsgTop');

        if (bottomError) {
            bottomError.innerHTML = message;
            bottomError.style.display = hasMessage ? '' : 'none';
        }
        if (topError) {
            topError.innerHTML = message;
            topError.style.display = hasMessage ? '' : 'none';
        }
    }

    function lockProcessingStatusMessage(message) {
        lockedProcessingHtml = `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> ${message}</span>`;
        processingStatusLocked = true;
        updateErrorMessage(lockedProcessingHtml, true);
    }

    function unlockProcessingStatusMessage() {
        processingStatusLocked = false;
        lockedProcessingHtml = '';
    }

    var is_author = <?php echo (isset($_SESSION['is_author']) && $_SESSION['is_author'] == 1) ? 'true' : 'false'; ?>; // Check if user is an author
    var is_admin = <?php echo (isset($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) ? 'true' : 'false'; ?>; // Check if user is admin

    const topicTestState = {
        loading: false,
        loaded: false,
        assnId: '',
        topics: []
    };

    const topicTestStorageKeys = {
        topicKey: 'topicTest.lastTopicKey',
        forceRefresh: 'topicTest.forceRefresh'
    };

    function saveTopicTestPrefs() {
        try {
            const sel = document.getElementById('topicTestSelect');
            const forceChk = document.getElementById('topicTestForceRefresh');
            if (sel) {
                HOAWorkspaceStorage.setItem(topicTestStorageKeys.topicKey, String(sel.value || ''));
            }
            if (forceChk) {
                HOAWorkspaceStorage.setItem(topicTestStorageKeys.forceRefresh, forceChk.checked ? '1' : '0');
            }
        } catch (_) {
            // Non-fatal: sessionStorage may be unavailable.
        }
    }

    function loadTopicTestPrefs() {
        let topicKey = '';
        let forceRefresh = true;
        try {
            topicKey = String(HOAWorkspaceStorage.getItem(topicTestStorageKeys.topicKey) || '');
            const storedForce = HOAWorkspaceStorage.getItem(topicTestStorageKeys.forceRefresh);
            forceRefresh = storedForce === null ? true : storedForce === '1';
        } catch (_) {
            // Keep defaults.
        }
        return {
            topicKey,
            forceRefresh
        };
    }

    function getCurrentAssnIdForCreate() {
        try {
            return (typeof fields !== 'undefined' && fields && fields.assn_ID && fields.assn_ID.value) ? String(fields.assn_ID.value).trim() : '';
        } catch (_) {
            return '';
        }
    }

    function setTopicTestMessage(msg, kind = 'info') {
        const el = document.getElementById('topicTestStatus');
        if (!el) return;
        const safe = String(msg || '');
        const color = kind === 'error' ? '#b94a48' : (kind === 'success' ? '#2d7d46' : '#34495e');
        el.style.color = color;
        el.textContent = safe;
    }

    let topicTestElapsedTimer = null;

    // Extraction can run for minutes; a live counter distinguishes slow from hung.
    function startTopicTestElapsed(label) {
        stopTopicTestElapsed();
        const startedAt = Date.now();
        const tick = () => setTopicTestMessage(`${label} (${Math.round((Date.now() - startedAt) / 1000)}s)`);
        tick();
        topicTestElapsedTimer = setInterval(tick, 1000);
        return startedAt;
    }

    function stopTopicTestElapsed() {
        if (topicTestElapsedTimer !== null) {
            clearInterval(topicTestElapsedTimer);
            topicTestElapsedTimer = null;
        }
    }

    function setTopicTestBusy(isBusy) {
        const busy = !!isBusy;
        const top = document.getElementById('topicTestSpinnerTop');
        const bottom = document.getElementById('topicTestSpinnerBottom');
        const buttons = document.querySelectorAll('.topic-test-trigger');

        if (top) top.style.display = busy ? 'inline-block' : 'none';
        if (bottom) bottom.style.display = busy ? 'inline-block' : 'none';
        buttons.forEach(btn => {
            btn.disabled = busy;
            btn.style.opacity = busy ? '0.65' : '1';
            btn.style.pointerEvents = busy ? 'none' : 'auto';
        });
    }

    function setTopicTestRunBusy(isBusy) {
        const busy = !!isBusy;
        const btn = document.getElementById('topicTestRunBtn');
        const spinner = document.getElementById('topicTestRunSpinner');
        if (btn) {
            btn.disabled = busy;
            btn.style.opacity = busy ? '0.65' : '1';
            btn.style.pointerEvents = busy ? 'none' : 'auto';
        }
        if (spinner) {
            spinner.style.display = busy ? 'inline-block' : 'none';
        }
    }

    function showTopicTestDialog() {
        if (!is_admin) {
            alert('Admin role required.');
            return;
        }
        const assnId = getCurrentAssnIdForCreate();
        if (!assnId) {
            alert('Please load/select a profile first so an association ID is available.');
            return;
        }

        const backdrop = document.getElementById('topicTestBackdrop');
        const modal = document.getElementById('topicTestDialog');
        if (!backdrop || !modal) return;

        backdrop.style.display = 'block';
        modal.style.display = 'block';

        const output = document.getElementById('topicTestOutput');
        if (output) output.value = '';
        const prefs = loadTopicTestPrefs();
        const forceChk = document.getElementById('topicTestForceRefresh');
        if (forceChk) {
            forceChk.checked = !!prefs.forceRefresh;
        }
        setTopicTestBusy(true);
        setTopicTestMessage('Loading topic/subtopic list...');

        loadTopicTestTopicList(assnId);
    }

    function closeTopicTestDialog() {
        const backdrop = document.getElementById('topicTestBackdrop');
        const modal = document.getElementById('topicTestDialog');
        if (backdrop) backdrop.style.display = 'none';
        if (modal) modal.style.display = 'none';
    }

    async function loadTopicTestTopicList(assnId) {
        if (topicTestState.loading) return;
        if (topicTestState.loaded && topicTestState.assnId === assnId && topicTestState.topics.length > 0) {
            renderTopicTestTopicOptions(topicTestState.topics);
            setTopicTestMessage(`Loaded ${topicTestState.topics.length} topic/subtopic keys.`);
            setTopicTestBusy(false);
            return;
        }

        topicTestState.loading = true;
        try {
            const data = new FormData();
            data.append('action', 'listGovdocTopicsForTest');
            data.append('assn_ID', assnId);

            const resp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                method: 'POST',
                body: data
            });
            const json = resp.ok ? await resp.json() : null;
            if (!resp.ok || !json || !json.success) {
                throw new Error((json && json.error) ? json.error : `HTTP ${resp.status}`);
            }

            topicTestState.loaded = true;
            topicTestState.assnId = assnId;
            topicTestState.topics = Array.isArray(json.topic_keys) ? json.topic_keys : [];
            renderTopicTestTopicOptions(topicTestState.topics);
            const prefs = loadTopicTestPrefs();
            const sel = document.getElementById('topicTestSelect');
            if (sel && prefs.topicKey && topicTestState.topics.includes(prefs.topicKey)) {
                sel.value = prefs.topicKey;
                loadCachedTopicTestPreview(sel.value);
            } else if (sel) {
                loadCachedTopicTestPreview(sel.value);
            }
            setTopicTestMessage(`Loaded ${topicTestState.topics.length} topic/subtopic keys for ${json.jurisdiction_key || 'current jurisdiction'}.`);
        } catch (e) {
            setTopicTestMessage(`Failed to load topics: ${e.message}`, 'error');
        } finally {
            topicTestState.loading = false;
            setTopicTestBusy(false);
        }
    }

    function renderTopicTestTopicOptions(topics) {
        const sel = document.getElementById('topicTestSelect');
        if (!sel) return;
        const sorted = (Array.isArray(topics) ? topics.slice() : []).sort((a, b) => String(a).localeCompare(String(b)));
        let html = '<option value="">Select topic/subtopic...</option>';
        sorted.forEach(topicKey => {
            const safe = String(topicKey || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
            html += `<option value="${safe}">${safe}</option>`;
        });
        sel.innerHTML = html;
    }

    async function runTopicTest() {
        const topicSel = document.getElementById('topicTestSelect');
        const forceChk = document.getElementById('topicTestForceRefresh');
        const output = document.getElementById('topicTestOutput');
        const assnId = getCurrentAssnIdForCreate();

        if (!topicSel || !output) return;
        const topicKey = String(topicSel.value || '').trim();
        if (!assnId) {
            setTopicTestMessage('No association ID is available. Load/select a profile first.', 'error');
            return;
        }
        if (!topicKey) {
            setTopicTestMessage('Select a topic/subtopic first.', 'error');
            return;
        }

        saveTopicTestPrefs();

        output.value = '';
        setTopicTestBusy(true);
        setTopicTestRunBusy(true);
        const startedAt = startTopicTestElapsed('Running single-topic extraction test...');

        try {
            const data = new FormData();
            data.append('action', 'testGovdocTopicSubtopic');
            data.append('assn_ID', assnId);
            data.append('topic_key', topicKey);
            data.append('force_refresh', (forceChk && forceChk.checked) ? '1' : '0');

            const resp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                method: 'POST',
                body: data
            });
            const json = resp.ok ? await resp.json() : null;
            if (!resp.ok || !json || !json.success) {
                const failMessage = (json && json.error) ? json.error : `HTTP ${resp.status}`;
                const failSecs = (json && Number.isFinite(Number(json.duration_secs))) ?
                    Number(json.duration_secs) :
                    (Date.now() - startedAt) / 1000;
                throw Object.assign(new Error(failMessage), {
                    elapsedSecs: failSecs,
                    rawExcerpt: (json && json.raw_excerpt) ? String(json.raw_excerpt) : ''
                });
            }

            const status = json.ai_modified ? 'changed' : 'unchanged';
            const source = json.source || 'live';
            const duration = Number.isFinite(Number(json.duration_secs)) ?
                Number(json.duration_secs) :
                (Date.now() - startedAt) / 1000;
            stopTopicTestElapsed();
            setTopicTestMessage(`Completed: ${status} (${source}, ${duration.toFixed(2)}s).`, 'success');
            output.value = String(json.content || '');
            saveTopicTestPrefs();
        } catch (e) {
            stopTopicTestElapsed();
            const failedSecs = Number.isFinite(Number(e && e.elapsedSecs)) ?
                Number(e.elapsedSecs) :
                (Date.now() - startedAt) / 1000;
            setTopicTestMessage(`Test failed after ${failedSecs.toFixed(1)}s: ${e.message}`, 'error');
            if (e && e.rawExcerpt) {
                output.value = '--- AI response excerpt (diagnostic) ---\n\n' + e.rawExcerpt;
            }
        } finally {
            stopTopicTestElapsed();
            setTopicTestBusy(false);
            setTopicTestRunBusy(false);
        }
    }

    async function loadCachedTopicTestPreview(topicKey) {
        const output = document.getElementById('topicTestOutput');
        const assnId = getCurrentAssnIdForCreate();
        if (!output) return;

        const key = String(topicKey || '').trim();
        if (!assnId || !key) {
            output.value = '';
            setTopicTestMessage('Select a topic/subtopic, then run test.', 'info');
            return;
        }

        try {
            const data = new FormData();
            data.append('action', 'getCachedGovdocTopicSubtopic');
            data.append('assn_ID', assnId);
            data.append('topic_key', key);

            const resp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                method: 'POST',
                body: data
            });
            const json = resp.ok ? await resp.json() : null;
            if (!resp.ok || !json || !json.success) {
                throw new Error((json && json.error) ? json.error : `HTTP ${resp.status}`);
            }

            if (json.has_cache) {
                output.value = String(json.content || '');
                const source = String(json.source || 'cache');
                const when = json.updated_at ? `, updated ${json.updated_at}` : '';
                setTopicTestMessage(`Loaded cached preview from ${source}${when}.`, 'info');
            } else {
                output.value = '';
                setTopicTestMessage('No cached preview found for this topic. Click Run Test to generate one.', 'info');
            }
        } catch (e) {
            output.value = '';
            setTopicTestMessage(`Unable to load cached preview: ${e.message}`, 'error');
        }
    }


    // --- Define the action to take when "Agree" is clicked ---
    const agreeAction = () => {
        if (!canCreateDocument || !profileValidationIsCurrent()) {
            closeDialog();
            disableGenDocsButton();
            checkSectionsVerified(false);
            updateErrorMessage('Please verify your current association profile before creating a document.');
            return;
        }
        // Use closeDialog() so body scroll, key handlers, and backdrops are all cleaned up.
        // Manual dialog.remove() was previously used here but left the background dimmed.
        closeDialog();
        registerAgree(true); // Register agreement

        startCreateDocProgressTimer();
        // Show processing message immediately (using theme color instead of red)
        const processingMsg = '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> Processing...</span>';
        updateErrorMessage(processingMsg);

        // Disable Create Document buttons to prevent double-clicking
        const createButtons = document.querySelectorAll('button[onclick*="genDoc"]');
        createButtons.forEach(btn => {
            btn.disabled = true;
            btn.style.opacity = '0.6';
        });

        // Debug-only generation status window. In normal mode we keep all
        // processing in-page and skip this popup entirely.
        const showGenerationWindow = (window?.HOA_CONFIG?.debug === true) && sel_pub_div?.dataset?.coverOnly !== 'true';
        let newDocWindow = null;

        if (showGenerationWindow) {
            // Open window immediately (synchronous with user click to avoid popup blocker)
            // Start it tiny and off-screen; we'll resize/reposition after dialog.
            newDocWindow = window.open("", "DocumentGeneration", `width=1,height=1,left=-3000,top=-3000,menubar=no,toolbar=no,resizable=yes,scrollbars=yes,location=no,status=no`);
            if (!newDocWindow) { // Check if window opening was blocked
                showAlert("Pop-up blocked! Please allow pop-ups for this site to generate documents.", "Pop-up Blocked", "error");
                stopCreateDocProgressTimer();
                updateErrorMessage("Pop-up blocked. Please allow pop-ups.");
                // Re-enable buttons on error
                createButtons.forEach(btn => {
                    btn.disabled = false;
                    btn.style.opacity = '1';
                });
                return; // Stop execution if debug window failed to open
            }
            // Write blank content and minimize to dock to hide it completely
            newDocWindow.document.write('<html><head><title>Preparing...</title></head><body></body></html>');
            newDocWindow.blur();
            try {
                // Try to minimize the window (browser support varies)
                newDocWindow.minimize?.();
            } catch (e) {
                // Ignore if minimize not supported
            }
            window.focus(); // Return focus to main window so dialog can receive it
        }

        const previewState = sel_pub_div?.dataset?.coverOnly === 'true' ? null : {
            window: HOAPreviewWindow.reserve({ compact: true })
        };
        genDoc1(sel_pub_folder, sel_pub_filename, newDocWindow, previewState)
            .catch(error => {
                console.error('Document creation failed:', error);
                clearProcessingState();
                updateErrorMessage(`Error creating document: ${error.message}`);
            })
            .finally(() => {
                stopCreateDocProgressTimer();
                previewState?.window?.closePending();
            });
    };

    function registerAgree(agreed) {
        if (!agreed) {
            // Display message if needed (e.g., in pubGenErrMsg)
            updateErrorMessage("You must agree to the terms to generate documents.");
        } else {
            // Optionally clear any previous error messages
            updateErrorMessage("");
        }
    }

    function showProcessingMessage(message, detailLine = '', elapsedLine = '') {
        const detailHtml = detailLine ? `<br><span style="color: var(--icon-color); font-size: 0.95em; margin-left: 32px; display: inline-block;">${detailLine}</span>` : '';
        const elapsedHtml = elapsedLine && createDocProgressStartedAt === null ? `<br><span style="color: var(--icon-color); font-size: 0.95em; margin-left: 32px; display: inline-block;">${elapsedLine}</span>` : '';
        const html = `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> ${message}</span>${detailHtml}${elapsedHtml}`;
        updateErrorMessage(html);
    }

    // Helper function to clear processing message and re-enable buttons
    function clearProcessingState() {
        stopCreateDocProgressTimer();
        unlockProcessingStatusMessage();
        // Clear processing messages
        updateErrorMessage("", true);

        // Re-enable Create Document buttons
        const createButtons = document.querySelectorAll('button[onclick*="genDoc"]');
        createButtons.forEach(btn => {
            btn.disabled = !canCreateDocument;
            btn.style.opacity = canCreateDocument ? '1' : '0.6';
        });
    }

    // The tab switch and editor initialization are slow enough to look like a hang,
    // so the handoff is covered until the document is actually on screen.
    function showEditorHandoffOverlay(message) {
        let overlay = document.getElementById('editorHandoffOverlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'editorHandoffOverlay';
            overlay.style.setProperty('position', 'fixed', 'important');
            overlay.style.setProperty('inset', '0', 'important');
            overlay.style.setProperty('z-index', '2147483646', 'important');
            overlay.style.setProperty('display', 'flex', 'important');
            overlay.style.setProperty('align-items', 'center', 'important');
            overlay.style.setProperty('justify-content', 'center', 'important');
            overlay.style.setProperty('background', 'rgba(255,255,255,0.97)', 'important');
            overlay.style.setProperty('pointer-events', 'auto', 'important');
            overlay.innerHTML = '<div style="display:flex; align-items:center; gap:10px; font-size:1.05em; color: var(--icon-color); text-align:center; padding:0 20px;">' +
                '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" alt="">' +
                '<span id="editorHandoffMessage"></span></div>';
            document.documentElement.appendChild(overlay);
        }

        const messageEl = overlay.querySelector('#editorHandoffMessage');
        if (messageEl) {
            messageEl.textContent = message;
        }
        overlay.style.setProperty('display', 'flex', 'important');
    }

    function hideEditorHandoffOverlay() {
        const overlay = document.getElementById('editorHandoffOverlay');
        if (overlay) {
            overlay.style.display = 'none';
        }
    }

    // EasyMDE is constructed when the Edit tab first becomes visible, so readiness
    // has to be observed rather than assumed after a fixed delay.
    async function waitForEditorReady(timeoutMs = 15000) {
        const startedAt = Date.now();
        while (Date.now() - startedAt < timeoutMs) {
            if (typeof theEditor !== 'undefined' && theEditor &&
                (typeof theEditor.value === 'function' || typeof theEditor.setValue === 'function')) {
                return true;
            }
            await new Promise(resolve => setTimeout(resolve, 50));
        }
        console.warn('waitForEditorReady: editor not ready within timeout; continuing anyway.');
        return false;
    }

    // Resolves after the browser has painted, so the overlay lifts on rendered content.
    function afterNextPaint() {
        return new Promise(resolve => {
            requestAnimationFrame(() => requestAnimationFrame(resolve));
        });
    }

    function buildCompositionFinalizeStatus(markup, progress = null) {
        if (window._createDocGenerationContext?.composition_deferred_ai_optimization ||
            !window._createDocGenerationContext?.composition_ai_enabled) {
            return {
                headline: 'Assembling components and evaluating expressions...',
                detail: '',
            };
        }

        return {
            headline: 'AI analysis/optimization in progress...',
            detail: '',
        };
    }

    function buildCompositionFinalizeElapsed(elapsedSecs) {
        return `Elapsed: ${elapsedSecs}s`;
    }

    // Publish-row variant: topic and window detail are available in the composition report.
    function buildPublishRowAiStatus(progress) {
        return 'AI analysis/optimization in progress...';
    }

    async function fetchCompositionProgress(assnId, docFolder, runId) {
        if (!assnId || !docFolder) {
            return null;
        }

        try {
            const data = new FormData();
            data.append('action', 'compositionProgress');
            data.append('assn_id', String(assnId));
            data.append('generated_doc_folder', String(docFolder));
            data.append('generation_run_id', String(runId || ''));

            const resp = await hoaFetch('<?php echo $url_symfony_processor; ?>', {
                method: 'POST',
                body: data
            });
            const result = await resp.json();
            if (!result?.success || !result?.available || typeof result.progress !== 'object' || result.progress === null) {
                return null;
            }
            return result.progress;
        } catch (_e) {
            return null;
        }
    }

    function startCompositionFinalizeTicker(markup, assnId, docFolder, runId) {
        let elapsedSecs = 0;
        let inFlight = false;
        let lastProgress = null;
        let active = true;

        let status = buildCompositionFinalizeStatus(markup, lastProgress);
        const publishRowStatus = typeof window._publishStartTimedStatus === 'function' &&
            !window._createDocGenerationContext?.composition_deferred_ai_optimization &&
            window._createDocGenerationContext?.composition_ai_enabled
            ? window._publishStartTimedStatus : null;
        if (publishRowStatus) {
            publishRowStatus(buildPublishRowAiStatus(lastProgress));
        }
        showProcessingMessage(
            status.headline,
            status.detail,
            buildCompositionFinalizeElapsed(elapsedSecs)
        );
        const timerId = setInterval(async () => {
            elapsedSecs += 1;
            if (!inFlight) {
                inFlight = true;
                try {
                    const progress = await fetchCompositionProgress(assnId, docFolder, runId);
                    if (progress) {
                        lastProgress = progress;
                        if (active && publishRowStatus) {
                            publishRowStatus(buildPublishRowAiStatus(lastProgress));
                        }
                    }
                } finally {
                    inFlight = false;
                }
            }

            if (!active) return;
            status = buildCompositionFinalizeStatus(markup, lastProgress);
            showProcessingMessage(
                status.headline,
                status.detail,
                buildCompositionFinalizeElapsed(elapsedSecs)
            );
        }, 1000);

        return () => {
            active = false;
            clearInterval(timerId);
            if (publishRowStatus) {
                publishRowStatus('Assembling components and evaluating expressions...');
            }
        };
    }

    function applyLargeFileSideBySideGuardForGeneratedContent(content) {
        if (typeof theEditor === 'undefined' || !theEditor) {
            return;
        }

        const limitKB = parseInt(window.HOA_CONFIG?.sideBySideSizeLimitKB || 50, 10);
        const sizeBytes = String(content || '').length;
        const fileSizeKB = Math.round(sizeBytes / 1024);

        if (!(fileSizeKB > limitKB)) {
            return;
        }

        const wasActive = (typeof isSideBySideCurrentlyActive === 'function') ? isSideBySideCurrentlyActive(theEditor) : false;
        if (wasActive && typeof theEditor.toggleSideBySide === 'function') {
            theEditor.toggleSideBySide();
        }
        HOAWorkspaceStorage.setItem('editorSideBySide', 'false');

        if (wasActive && typeof showAlert === 'function') {
            showAlert({
                title: 'Side-by-Side Disabled for Large File',
                message: `Showing the side-by-side appearance pane for files larger than ${limitKB}KB can substantially slow performance. This file is approximately ${fileSizeKB} K. Therefore, that pane has been temporarily disabled. While not recommended, you can enable it again by clicking the Side-by-Side toolbar icon.`,
                type: 'warning',
                width: '60vw'
            });
        }
    }

    async function handoffDocumentToEditor(textMarkup, imagePath) {
        const handoffMsg = 'Finalizing document and transferring to Editor for your examination and editing.';
        lockProcessingStatusMessage(handoffMsg);
        showEditorHandoffOverlay(handoffMsg);

        const editPage = document.getElementById('page_edit');
        const priorVisibility = editPage ? editPage.style.visibility : '';
        const priorOpacity = editPage ? editPage.style.opacity : '';

        try {
            await afterNextPaint();
            if (editPage) {
                editPage.style.visibility = 'hidden';
                editPage.style.opacity = '0';
            }
            await activateCollapsible("edit");
            await waitForEditorReady();

            try {
                if (theEditor && theEditor.settings) {
                    theEditor.settings.imagePath = imagePath;
                }
            } catch (_e) {}

            applyLargeFileSideBySideGuardForGeneratedContent(textMarkup);
            writeToEditor(textMarkup);
            // Reset AFTER content load so tab switching does not trigger a duplicate save.
            isDocumentChanged = false;
            console.log("Document change flag reset after editor content loaded");

            await afterNextPaint();
            if (editPage) {
                editPage.style.visibility = priorVisibility || 'visible';
                editPage.style.opacity = priorOpacity || '1';
            }
        } finally {
            if (editPage) {
                editPage.style.visibility = priorVisibility || 'visible';
                editPage.style.opacity = priorOpacity || '1';
            }
            hideEditorHandoffOverlay();
            unlockProcessingStatusMessage();
        }
    }

    function loadPublications() {
        const requestVersion = (loadPublications.requestVersion || 0) + 1;
        loadPublications.requestVersion = requestVersion;
        // Check actual theme state from body class as well as localStorage
        const bodyIsAuthorMode = document.body.classList.contains('author-mode');
        const bodyIsNormalMode = document.body.classList.contains('normal-mode');
        const localStorageAuthorMode = HOAWorkspaceStorage.getItem('isAuthorMode') === 'true';

        // Use body class as the source of truth (it's controlled by the main toggle)
        // If neither class is present, default to normal mode
        const isAuthorMode = bodyIsAuthorMode && !bodyIsNormalMode;

        // Use the appropriate color based on actual mode
        const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';

        // Prepare profile data to send for expression evaluation
        const formData = new FormData();
        if (typeof fields !== 'undefined' && fields) {
            // Extract all field values from the Vue.js fields object
            // Note: Vue 3 Proxy objects may not enumerate properly, so we need to access known fields
            const profileData = {};

            // List of all known profile fields (from formfields.json)
            const fieldNames = [
                'assn_ID', 'name_first', 'name_last', 'positionID', 'email', 'phone',
                'formal_name', 'assn_name', 'address1', 'address2', 'city', 'state_abbr', 'state', 'zip', 'web',
                'assn_type', 'incorporated', 'num_homes', 'dwelling_type', 'maint_yard_assn', 'avg_home_value',
                'dues_monthly', 'restricted_commons', 'parking_residents_permitted', 'parking_visitors_permitted',
                'docs_name', 'docs_abbrev', 'num_directors', 'yrs_dir_term', 'yr_built', 'yr_assn',
                'month_annual_meeting', 'month_fiscal_start', 'arc_name', 'arc_abbrev', 'arc_article',
                'clubhouses', 'clubhouse_ref', 'heading', 'pools', 'tennis_courts', 'pickle_ball_courts',
                'hot_tubs', 'laundry_rooms', 'streets', 'driveways', 'parking_lots', 'elevators',
                'mg_type', 'mg_onsite', 'mg_co', 'mg_web', 'mg_reference', 'mg_ref', 'mg_name',
                'mg_email', 'mg_phone', 'mg_address1', 'mg_address2', 'mg_city', 'mg_state_abbr',
                'mg_state', 'mg_zip'
            ];

            fieldNames.forEach(key => {
                if (fields[key] && typeof fields[key] === 'object' && 'value' in fields[key]) {
                    profileData[key] = expressionFieldValue(fields[key]);
                }
            });

            formData.append('profileData', JSON.stringify(profileData));
        }

        return hoaFetch('<?php echo $url_base; ?>pages/publications.php?primaryColor=' + encodeURIComponent(primaryColor) + '&isAuthorMode=' + isAuthorMode + '&t=' + Date.now(), {
                method: 'POST',
                body: formData,
                cache: 'no-cache'
            })
            .then(response => {
                if (!response.ok) throw new Error(`Cannot load publications (HTTP ${response.status}).`);
                return response.text();
            })
            .then(data => {
                if (requestVersion !== loadPublications.requestVersion) return;
                const aiChoices = new Map(Array.from(document.querySelectorAll('.pub-container'))
                    .map(card => [card.dataset.pubId, card.querySelector('.ai-enhance-checkbox')?.checked]));
                document.getElementById('publications').innerHTML = data;
                document.querySelectorAll('.pub-container').forEach(card => {
                    const choice = aiChoices.get(card.dataset.pubId);
                    const checkbox = card.querySelector('.ai-enhance-checkbox');
                    if (checkbox && typeof choice === 'boolean') checkbox.checked = choice;
                });

                // Fix Legacy Structure warning text color after content is loaded
                setTimeout(() => {
                    const legacyWarnings = document.querySelectorAll('.legacy-warning-text-override');

                    legacyWarnings.forEach((element) => {
                        // Force the color using multiple methods
                        element.style.setProperty('color', primaryColor, 'important');
                        element.style.color = primaryColor;
                    });
                }, 100);

                $('#publications [data-toggle="tooltip"]').tooltip({
                    container: 'body',
                    trigger: 'hover focus'
                });

                // Check profile status after publications are loaded
                updateTemplateAvailability();
            })
            .catch(error => {
                if (requestVersion !== loadPublications.requestVersion) return;
                console.error('Error loading publications:', error);
                updateErrorMessage(error.message);
            });
    }

    // Use existing isProfileComplete variable to check if profile is complete
    function updateTemplateAvailability() {
        // Use the existing isProfileComplete variable from profiler_form.php
        const profileComplete = typeof isProfileComplete !== 'undefined' ? isProfileComplete : false;

        const warningIcon = document.getElementById('profileWarningIcon');
        const warningMessage = document.getElementById('profileWarningMessage');
        document.querySelectorAll('.publication-create-button').forEach(button => {
            button.disabled = !profileComplete || !canCreateDocument;
        });

        if (!profileComplete) {
            // Show warning
            if (warningIcon) warningIcon.style.display = 'inline';
            if (warningMessage) warningMessage.style.display = 'inline';

        } else {
            // Hide warning
            if (warningIcon) warningIcon.style.display = 'none';
            if (warningMessage) warningMessage.style.display = 'none';

        }
    }

    async function genDoc(publication = null) { // Prepare to generate document
        if (publication) {
            const profileComplete = profileValidationIsCurrent();
            if (!profileComplete) {
                disableGenDocsButton();
                checkSectionsVerified(false);
            }
            if (!canCreateDocument || !profileComplete || publication.dataset.customized === 'false') {
                updateErrorMessage('Sign in and complete your association profile before creating a customized document.');
                return;
            }
            if (publication.dataset.customize === 'false' && !window.confirm(
                'Customize is unchecked. The document may contain literal customization codes and may not be suitable for normal use. Continue?'
            )) return;
            sel_pub_div = publication;
            sel_pub_ID = publication.dataset.pubId;
            sel_pub_name = publication.dataset.pubTitle;
            sel_pub_folder = publication.dataset.templateFolderPath;
            sel_pub_filename = publication.dataset.templateFilename;
            sel_pub_generated_folder = publication.dataset.generatedDocFolderBase || sel_pub_name.replace(/[^a-zA-Z0-9]/g, '_');
            updateErrorMessage('');
            if (typeof showPublicationPropertiesForm === 'function') {
                showPublicationPropertiesForm(publication);
            }
        }
        genErrNum = 0; // Reset # error messages

        if (sel_pub_folder.length === 0 || sel_pub_filename.length === 0) {
            updateErrorMessage("No publication selected.");
            return;
        }
        if (sel_pub_div && sel_pub_div.classList.contains("error_div")) { // Check sel_pub_div exists
            updateErrorMessage("Selected publication template has errors. Please contact the author.");
            return;
        }
        if (document.getElementById('pubGenErrMsg').innerHTML.length > 0) { // If any template error message
            updateErrorMessage(""); // Clear any template error message
        }
        // --- Show the dialog ---
        showDialog({
            modal: true,
            title: 'NO WARRANTY OF ANY KIND',
            dialogMsg: "<span>Documents created here are provided AS-IS, with no representation of fitness or suitability for any purpose. Laws governing operation of community associations are determined by locale, are subject to change and each association is unique. Therefore, while some elements of these documents may be customized, only an attorney specializing in community association law can advise you regarding modifications needed for your association and these documents must not be distributed or used without such review. In use of any such document, you agree to hold harmless any party from any claim of damage or liability.</span>",
            buttons: [{
                class: "dialog-button button-default", // Make Agree default
                text: "Agree",
                // --- Add parentheses to CALL the function ---
                onClick: "agreeAction()"
            }, {
                class: "dialog-button",
                text: "Disagree",
                onClick: "closeDialog(event); registerAgree(false); clearProcessingState();"
            }]
        });
    }

    function markdownBodyIsEmpty(content) {
        return content.replace(/^(?:\uFEFF)?---[ \t]*\r?\n[\s\S]*?\r?\n(?:---|\.\.\.)[ \t]*(?:\r?\n|$)/, '').trim() === '';
    }

    async function handoffCoverOnlyPublication(folderName, entryFile) {
        showEditorHandoffOverlay('Opening Publication Properties to customize your cover...');
        try {
            invalidateTemplateCache();
            await activateCollapsible('publish');
            const opened = await openPublicationInfoModal(folderName, entryFile);
            if (!opened) {
                throw new Error('The cover was copied, but Publication Properties could not be opened. Open Publish and choose Enter Publication Info for this document.');
            }
            await afterNextPaint();
        } finally {
            hideEditorHandoffOverlay();
        }
    }

    // Generate document
    async function genDoc1(sel_pub_folder_param, sel_pub_filename_param, newDocWindow_param, previewState = null) { // Use distinct parameter names
        if (!canCreateDocument || !profileValidationIsCurrent()) {
            if (newDocWindow_param && !newDocWindow_param.closed) newDocWindow_param.close();
            disableGenDocsButton();
            checkSectionsVerified(false);
            updateErrorMessage('Please verify your current association profile before creating a document.');
            return;
        }
        if (newDocWindow_param && newDocWindow_param.closed) {
            console.warn("genDoc1: Document window is closed or invalid.");
            return;
        }
        // Use the parameters passed to the function
        if (sel_pub_folder_param && sel_pub_folder_param.length > 0 && sel_pub_filename_param && sel_pub_filename_param.length > 0) {

            // STEP 1: Copy entire template directory BEFORE processing
            // This ensures include() statements can find all necessary files
            const assn_ID = fields.assn_ID.value;
            // User's document folder, named for the publication's entry file
            const templateFolderName = sel_pub_generated_folder;

            const pubContainer = sel_pub_div;
            const authorId = pubContainer?.dataset.authorId || '1';
            // Catalog template folder the document is copied from
            const sourceTemplateFolder = pubContainer?.dataset.templateFolderName || '';

            console.log(`Step 1: Copying template directory ${sourceTemplateFolder} to ${templateFolderName} from author: ${authorId}`);

            const copyTemplateDirectory = async (overwrite = false) => {
                if (!canCreateDocument || !profileValidationIsCurrent()) {
                    throw new Error('Your association profile changed. Please verify it before creating a document.');
                }
                if (!sourceTemplateFolder) {
                    throw new Error('The selected publication does not identify its template folder.');
                }
                const copyFormData = new FormData();
                copyFormData.append('action', 'copyTemplateDirectory');
                copyFormData.append('assn_ID', assn_ID);
                copyFormData.append('templateFolderName', sourceTemplateFolder);
                copyFormData.append('destinationFolderName', templateFolderName);
                copyFormData.append('authorId', authorId);
                if (overwrite) {
                    copyFormData.append('overwrite', 'true');
                }

                const endpoint = '/docs_factory/utilities/file_functions.php';
                const copyResponse = await hoaFetch(endpoint, {
                    method: 'POST',
                    body: copyFormData
                });

                const rawBody = await copyResponse.text();
                let parsed;
                try {
                    parsed = JSON.parse(rawBody);
                } catch (parseErr) {
                    const snippet = String(rawBody || '').slice(0, 280).replace(/\s+/g, ' ').trim();
                    throw new Error(`Template copy returned invalid JSON (HTTP ${copyResponse.status}) from ${endpoint}. Preview: ${snippet || '[empty response]'}`);
                }

                if (!copyResponse.ok) {
                    const serverMsg = parsed?.message || parsed?.error || `HTTP ${copyResponse.status}`;
                    throw new Error(`Template copy request failed: ${serverMsg}`);
                }

                return parsed;
            };

            try {
                let copyResult = await copyTemplateDirectory(false);

                // If directory already exists, ask user what to do
                if (!copyResult.success && copyResult.message.includes('already exists')) {
                    // Closing the focused popup lets the overwrite dialog receive the first click.
                    if (previewState) {
                        previewState.window?.closePending();
                        previewState.window = null;
                        window.focus();
                    }

                    // Show dialog to user
                    await new Promise((resolve, reject) => {
                        // Create a temporary function for the Replace button
                        window.tempReplaceExisting = async function(event) {
                            // Close dialog immediately to provide feedback
                            closeDialog(event);

                            if (previewState) {
                                previewState.window = HOAPreviewWindow.reserve({ compact: true });
                            }

                            // Show processing message
                            const processingMsg = '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> Processing...</span>';
                            updateErrorMessage(processingMsg);

                            // Try again with overwrite flag
                            try {
                                copyResult = await copyTemplateDirectory(true);
                                if (!copyResult.success) {
                                    reject(new Error(copyResult.message));
                                } else {
                                    resolve();
                                }
                            } catch (err) {
                                reject(err);
                            }
                            // Clean up temporary function
                            delete window.tempReplaceExisting;
                            delete window.tempCancelCreate;
                        };

                        window.tempCancelCreate = function(event) {
                            closeDialog(event);
                            // Clean up temporary functions before rejecting
                            delete window.tempReplaceExisting;
                            delete window.tempCancelCreate;
                            reject(new Error('User cancelled document creation'));
                        };

                        showDialog({
                            modal: true,
                            title: 'Directory Already Exists',
                            dialogMsg: `<p>A document folder named "<strong>${templateFolderName}</strong>" already exists in your documents area.</p><p>Do you want to replace it with a fresh copy from the template?</p><p><em>Note: This will delete the existing folder and all its contents.</em></p>`,
                            buttons: [{
                                class: "dialog-button button-danger",
                                text: "Replace Existing",
                                onClick: "tempReplaceExisting(event)"
                            }, {
                                class: "dialog-button",
                                text: "Cancel",
                                onClick: "tempCancelCreate(event)"
                            }]
                        });

                        // Aggressively ensure dialog has focus - repeat multiple times to override window focus stealing
                        setTimeout(() => {
                            const dialog = document.getElementById('modal_dialog');
                            if (dialog) {
                                dialog.focus();
                                // Also try focusing the first button
                                const firstButton = dialog.querySelector('button.dialog-button');
                                if (firstButton) {
                                    firstButton.focus();
                                }
                            }
                        }, 150);

                        setTimeout(() => {
                            const dialog = document.getElementById('modal_dialog');
                            if (dialog) {
                                const firstButton = dialog.querySelector('button.dialog-button');
                                if (firstButton) {
                                    firstButton.focus();
                                }
                            }
                        }, 300);
                    });
                } else if (!copyResult.success) {
                    throw new Error("Failed to copy template directory: " + copyResult.message);
                }

                Logger.verbose("✅ Template directory copied successfully:", copyResult.folderName);

                // NOW resize, reposition, and populate the window (debug-only)
                if (newDocWindow_param && !newDocWindow_param.closed) {
                    const width = parseInt(window.innerWidth * 0.9);
                    const height = parseInt(window.innerHeight * 0.9);
                    const left = parseInt((window.innerWidth - width) / 2);
                    const top = parseInt((window.innerHeight - height) / 2);

                    // Resize and move window to proper position with retry for reliability
                    const resizeWindow = () => {
                        try {
                            newDocWindow_param.resizeTo(width, height);
                            newDocWindow_param.moveTo(left, top);
                            console.log(`Window resized to ${width}x${height} at position ${left},${top}`);
                        } catch (e) {
                            console.error("Error resizing window:", e);
                        }
                    };

                    // Initial resize
                    resizeWindow();

                    // Retry resize after a short delay to overcome timing issues
                    setTimeout(resizeWindow, 100);
                    setTimeout(resizeWindow, 300);

                    try {
                        newDocWindow_param.document.write(`<html><head><title>Document Generation</title><style>/* Basic styles */ body { font-family: sans-serif; } .genHeader { padding: 10px; background-color: #f0f0f0; } .genContent { padding: 10px; }</style></head><body><div class="genHeader"><h3 id="genStatusHdg">Loading Template...</h3><span id="genStatus">Processing template file: ${sel_pub_filename_param}...</span></div><div id="genDoc" class="genContent"></div></body></html>`);
                    } catch (e) {
                        console.error("Error writing initial content to newDocWindow_param:", e);
                        showAlert("Could not write to the document generation window. It might have been closed.", "Window Error", "error");
                        return;
                    }
                }

            } catch (copyError) {
                console.error("Error copying template directory:", copyError);
                try {
                    if (newDocWindow_param && !newDocWindow_param.closed) {
                        newDocWindow_param.close();
                    }
                } catch (e) {
                    console.error("Error closing document window:", e);
                }
                if (copyError.message === 'User cancelled document creation') {
                    // User chose not to overwrite — silently reset so they can try again.
                    clearProcessingState();
                } else {
                    // Genuine error — show message and reset UI.
                    clearProcessingState();
                    updateErrorMessage(`Failed to copy template: ${copyError.message}`);
                }
                return;
            }

            // STEP 2: Now fetch template from USER'S copied directory (not from publications)
            // This way include() statements will resolve from the user's directory
            const userTemplatePath = `/docs_factory/userfiles/${assn_ID}/documents/${templateFolderName}/`;

            // Try to fetch the template file with fallback mechanism
            const tryFetchTemplate = async (primaryUrl, fallbackUrl = null) => {
                try {
                    console.log(`Attempting to fetch template from: ${primaryUrl}`);
                    const response = await hoaFetch(primaryUrl);
                    if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                    if (response.ok) {
                        return response;
                    } else if (fallbackUrl && response.status === 404) {
                        console.warn(`⚠ Primary URL failed (404), trying fallback: ${fallbackUrl}`);
                        const fallbackResponse = await hoaFetch(fallbackUrl);
                        if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                        if (fallbackResponse.ok) {
                            return fallbackResponse;
                        } else {
                            throw new Error(`HTTP error! Primary: ${response.status} for ${primaryUrl}, Fallback: ${fallbackResponse.status} for ${fallbackUrl}`);
                        }
                    } else {
                        throw new Error(`HTTP error! status: ${response.status} for ${primaryUrl}`);
                    }
                } catch (fetchError) {
                    if (fallbackUrl && !fetchError.message.includes('fallback')) {
                        console.warn(`⚠ Primary fetch failed, trying fallback: ${fallbackUrl}`);
                        try {
                            const fallbackResponse = await hoaFetch(fallbackUrl);
                            if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                            if (fallbackResponse.ok) {
                                return fallbackResponse;
                            }
                        } catch (fallbackError) {
                            console.error(`Both primary and fallback failed:`, {
                                primary: fetchError.message,
                                fallback: fallbackError.message
                            });
                        }
                    }
                    throw fetchError;
                }
            };

            // Use direct file access - config.php path functions ensure proper URLs
            Logger.debug('userTemplatePath =', userTemplatePath);
            Logger.debug('sel_pub_filename_param =', sel_pub_filename_param);

            // Fetch template file from USER'S copied directory
            const templateUrl = encodeURI(userTemplatePath + sel_pub_filename_param);

            await tryFetchTemplate(templateUrl, null)
                .then(response => {
                    if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");
                    if (!response.ok) throw new Error(`HTTP error! status: ${response.status} for ${templateUrl}`);
                    return response.text();
                })
                .then(async data => {
                    if (newDocWindow_param && newDocWindow_param.closed) throw new Error("Document window closed");

                    if (pubContainer?.dataset.coverOnly === 'true' && markdownBodyIsEmpty(data)) {
                        await handoffCoverOnlyPublication(templateFolderName, sel_pub_filename_param);
                        clearProcessingState();
                    } else if (data.length > 0) {
                        // Pass the USER'S template folder path (where files were copied)
                        // This ensures include() statements resolve from the user's directory
                        const generationResult = await genDoc2(userTemplatePath, data, newDocWindow_param, {
                            publicationEntryPath: `${templateFolderName}/${sel_pub_filename_param}`,
                            previewWindow: previewState?.window || null
                        });
                        if (generationResult?.success === false) {
                            throw new Error(generationResult.message || 'Document generation failed.');
                        }
                    } else {
                        throw new Error("Template file is empty: " + sel_pub_filename_param);
                    }
                })
                .catch(error => {
                    console.error(`Error loading file "${sel_pub_filename_param}" or processing:`, error);
                    const errorMsg = `Error loading template "${sel_pub_filename_param}": ${error.message}.`;
                    updateErrorMessage(errorMsg);

                    // Clear processing state
                    clearProcessingState();

                    try {
                        if (newDocWindow_param && !newDocWindow_param.closed) {
                            newDocWindow_param.document.getElementById('genStatusHdg').innerHTML = "Error";
                            newDocWindow_param.document.getElementById('genStatus').innerHTML = errorMsg;
                        }
                    } catch (e) {
                        console.error("Error updating newDocWindow_param status:", e);
                    }
                });
        } else {
            const msg = "No publication selected, or path/filename is missing for genDoc1.";
            updateErrorMessage(msg);
            try {
                if (newDocWindow_param && !newDocWindow_param.closed) {
                    newDocWindow_param.document.getElementById('genStatusHdg').innerHTML = "Error";
                    newDocWindow_param.document.getElementById('genStatus').innerHTML = msg;
                }
            } catch (e) {
                console.error("Error updating newDocWindow_param status:", e);
            }
        }
    }
    async function genDoc2(current_template_folder_path, template_file_content, docWindow_param, authorModeOptions = null) {

        window._compositionResult = null;
        const buildLocalRunStamp = () => {
            const d = new Date();
            const pad = (n) => String(n).padStart(2, '0');
            const ms = String(d.getMilliseconds()).padStart(3, '0');
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}-${pad(d.getMinutes())}-${pad(d.getSeconds())}-${ms}`;
        };

        // Enhanced mode detection - check for Test Publish (author mode) or normal template test (dev mode)
        const templateTestMode = (typeof isTemplateTest !== 'undefined' && isTemplateTest === true) || sel_pub_ID === "test_template";
        const isAuthorModeTestPublish = authorModeOptions?.isAuthorMode || false;
        const selectedProfile = authorModeOptions?.selectedProfile || null;
        const validationMode = authorModeOptions?.validationMode || false;
        const skipPreValidation = authorModeOptions?.skipPreValidation || false;
        const customizePublication = authorModeOptions?.customize !== false &&
            (isAuthorModeTestPublish || sel_pub_div?.dataset?.customize !== 'false');
        const requireDocWindow = (window?.HOA_CONFIG?.debug === true);

        // Provide generation context to expression evaluation/Symfony processing.
        // This is consumed by adaptiveTopic() overlay logic when enabled.
        const testProfileAssnId = (() => {
            if (!isAuthorModeTestPublish || !selectedProfile?.filename) return '';
            const match = String(selectedProfile.filename).match(/Profile_([^.\/]+)\.json$/i);
            return match && match[1] ? match[1] : '';
        })();
        const assnIdForGeneration = testProfileAssnId || ((typeof fields !== 'undefined' && fields?.assn_ID?.value) ? fields.assn_ID.value : '');
        const aiEnhanceEnabled = customizePublication && ((typeof authorModeOptions?.aiEnhanceEnabled === 'boolean') ?
            authorModeOptions.aiEnhanceEnabled :
            ((typeof window.isCreateAiEnhanceEnabled === 'function') ? !!window.isCreateAiEnhanceEnabled() : false));
        const governingOverlayActive = customizePublication && (isAuthorModeTestPublish ?
            authorModeOptions?.governingIntegrationEnabled === true : aiEnhanceEnabled);
        const generationRunId = `${buildLocalRunStamp()}-${Math.random().toString(36).slice(2, 8)}`;
        const derivedFolderFromPath = (() => {
            const m = String(current_template_folder_path || '').match(/\/documents\/([^/]+)\/?$/);
            return m && m[1] ? m[1] : '';
        })();
        const authorTemplateFolderForRun = (() => {
            if (!isAuthorModeTestPublish) return '';
            return String(current_template_folder_path || '')
                .replace(/^\/+|\/+$/g, '')
                .split('/')
                .filter(Boolean)
                .pop() || '';
        })();
        const generatedFolderForRun = isAuthorModeTestPublish ?
            authorTemplateFolderForRun : (sel_pub_generated_folder || derivedFolderFromPath || '');
        let governingHealthSummary = null;
        window._createDocGenerationContext = {
            assn_id: assnIdForGeneration,
            generated_doc_folder: generatedFolderForRun,
            create_ai_enhance_enabled: governingOverlayActive,
            composition_ai_enabled: aiEnhanceEnabled,
            is_author_mode_test_publish: !!isAuthorModeTestPublish,
            generation_run_id: generationRunId,
            mode: isAuthorModeTestPublish ? 'author_test_publish' : 'normal_create_document',
            // Default to cache-friendly behavior for responsiveness.
            // Can be toggled on manually during focused overlay diagnostics.
            force_overlay_refresh: false,
            // Evaluate/report all records, but default to cache-first for speed.
            // Server-configured default can be overridden via HOA_CONFIG.overlayRefreshBudget.
            // 0=cache-first, >0=refresh first N inserts, -1=refresh all inserts.
            overlay_refresh_budget: Number(window?.HOA_CONFIG?.overlayRefreshBudget ?? <?php echo (int)$overlay_refresh_budget_default; ?>),
            // Centralized switch for detailed report traces.
            report_trace: <?php echo $generation_report_detailed_trace_enabled ? 'true' : 'false'; ?>,
            // Sentinel mode: adaptiveTopic() defers content until the document settles.
            composition_prescan_enabled: customizePublication && <?php echo !empty($composition_tuning['prescan_enabled']) ? 'true' : 'false'; ?> && !!assnIdForGeneration && !!generatedFolderForRun,
            composition_deferred_ai_optimization: false,
            composition_save_preoptimized_debug: <?php echo !empty($composition_save_preoptimized_debug) ? 'true' : 'false'; ?>,
            composition_rewrite_enabled: <?php echo !empty($composition_tuning['rewrite_enabled']) ? 'true' : 'false'; ?>,
            composition_dry_run: <?php echo !empty($composition_tuning['dry_run']) ? 'true' : 'false'; ?>
        };

        // Ensure publication metadata variables are available during expression evaluation.
        // Some include files rely on {pub_title}; if metadata is not loaded yet,
        // that expression can collapse to an empty string.
        if (customizePublication && typeof fields !== 'undefined' && fields) {
            const fallbackPubTitle = String(sel_pub_name || generatedFolderForRun || '')
                .replace(/_/g, ' ')
                .trim();

            try {
                if (typeof loadPublicationMetadata === 'function') {
                    const metadataKey = String(
                        isAuthorModeTestPublish ? authorTemplateFolderForRun : generatedFolderForRun
                    ).trim();
                    if (metadataKey !== '') {
                        if (!await loadPublicationMetadata(metadataKey, authorModeOptions?.publicationEntryPath || '')) {
                            throw new Error('Unable to resolve publication metadata for the active profile.');
                        }
                    }
                }
            } catch (pubMetaErr) {
                console.error('Publication metadata load failed during generation:', pubMetaErr);
                return {
                    success: false,
                    errorType: 'PUBLICATION_METADATA_FAILED',
                    message: pubMetaErr.message
                };
            }

            if (!fields.pub_title || typeof fields.pub_title !== 'object') {
                fields.pub_title = {
                    value: fallbackPubTitle,
                    type: 'text'
                };
            } else if (!String(fields.pub_title.value || '').trim() && fallbackPubTitle !== '') {
                fields.pub_title.value = fallbackPubTitle;
            }
        }

        // Reset run-scoped expression evaluation stats (populated by
        // evaluateExpression in profiler_form.php).
        window._expressionEvalStats = {
            total: 0,
            methodCounts: {},
            failed: 0,
            adaptiveTopicTotal: 0,
            adaptiveTopicMethodCounts: {},
            legalExistsTotal: 0,
            legalExistsMethodCounts: {},
            legalVersionTotal: 0,
            legalVersionMethodCounts: {}
        };

        // Accumulator for attorney-readable end-of-report summary.
        window._adaptiveTopicAttorneySummary = [];

        // Pre-extract ALL governing-document-customized entries.
        // We extract all available topics rather than scanning for {adaptiveTopic(...)} calls,
        // because adaptiveTopic() calls may be inside included files which haven't been resolved yet.
        if (governingOverlayActive && assnIdForGeneration) {
            const renderExtractionStatus = (message, canStop = true) => {
                const btn = canStop ? `<button type="button" class="btn btn-sm btn-outline-secondary" style="display: block; margin-top: 6px; padding: 2px 8px; font-size: 12px;" onclick="window.cancelGovdocExtraction && window.cancelGovdocExtraction()">Stop extraction</button>` : '';
                if (isAuthorModeTestPublish && typeof authorModeOptions?.onGoverningProgress === 'function') {
                    authorModeOptions.onGoverningProgress(escapeHtml(message), btn);
                } else {
                    updateErrorMessage(`<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> ${escapeHtml(message)}</span>${btn}`);
                }
            };

            renderExtractionStatus('Analyzing governing-documents... Checking AI availability');

            let progressPollHandle = null;
            let progressPollingActive = false;
            let progressStartedAt = Date.now();
            const prepAbortController = new AbortController();
            let cancelRequestedByUser = false;

            window.cancelGovdocExtraction = async () => {
                if (cancelRequestedByUser) return;
                cancelRequestedByUser = true;
                renderExtractionStatus('Analyzing governing-documents... Stop requested. The current AI request may finish; continuing with cached or standard content.', false);
                try {
                    const cancelData = new FormData();
                    cancelData.append('action', 'cancelGovdocExtraction');
                    cancelData.append('assn_ID', assnIdForGeneration);
                    // Fire-and-forget cancellation request.
                    hoaFetch("<?php echo $url_path_file_utils ?>", {
                        method: 'POST',
                        body: cancelData
                    }).catch(() => {});
                } catch (cancelErr) {
                    // Non-fatal.
                }
                prepAbortController.abort();
            };

            try {
                let canRunExtraction = true;
                const preflightData = new FormData();
                preflightData.append('action', 'checkAiProviderHealth');
                preflightData.append('assn_ID', assnIdForGeneration);

                const preflightResp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: preflightData
                });

                let preflight = null;
                try {
                    preflight = await preflightResp.json();
                } catch (preflightParseErr) {
                    preflight = null;
                }

                if (cancelRequestedByUser) {
                    canRunExtraction = false;
                } else if (!preflight || preflight.success !== true || preflight.available !== true) {
                    canRunExtraction = false;
                    const provider = (preflight && preflight.provider) ? preflight.provider : 'AI provider';
                    const reason = (preflight && preflight.reason) ? preflight.reason : 'availability check failed';
                    const latency = (preflight && Number.isFinite(Number(preflight.latency_ms))) ? ` (${Number(preflight.latency_ms)}ms)` : '';
                    renderExtractionStatus(`Analyzing governing-documents... Extraction not started because ${provider} is unavailable: ${reason}${latency}`, false);
                } else {
                    const provider = preflight.provider || 'AI provider';
                    const latency = Number.isFinite(Number(preflight.latency_ms)) ? ` (${Number(preflight.latency_ms)}ms)` : '';
                    renderExtractionStatus(`Analyzing governing-documents... ${provider} reachable${latency}, starting extraction`);
                }

                if (!canRunExtraction) {
                    // Keep generation flow alive; extraction is optional enhancement.
                } else {
                    const startExtractionProgressPolling = () => {
                        const pollOnce = async () => {
                            if (!progressPollingActive || cancelRequestedByUser) return;
                            try {
                                const progressData = new FormData();
                                progressData.append('action', 'getGovdocExtractionProgress');
                                progressData.append('assn_ID', assnIdForGeneration);

                                const progressResp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                                    method: 'POST',
                                    body: progressData
                                });

                                if (!progressResp.ok) return;
                                const progressJson = await progressResp.json();
                                if (!progressPollingActive || cancelRequestedByUser) return;
                                if (!progressJson || !progressJson.success || !progressJson.available || !progressJson.progress) return;

                                const p = progressJson.progress;
                                if (p.phase === 'processing') {
                                    const n = Number(p.current_index || 0);
                                    const total = Number(p.topics_needing_extraction || 0);
                                    const topic = (p.current_topic || '').toString();
                                    const changed = Number((p.changed_count ?? p.extracted_count) || 0);
                                    const unchanged = Number(p.unchanged_count || 0);
                                    const conflicts = Number(p.conflict_count || 0);
                                    const errors = Number(p.error_count || 0);
                                    const malformedJson = Number(p.malformed_json_count || 0);
                                    const cached = Number(p.cached_topics || 0);
                                    const failedTopicsRaw = Array.isArray(p.failed_topics) ? p.failed_topics : [];
                                    const failedTopics = failedTopicsRaw
                                        .map(t => String(t || '').trim())
                                        .filter(Boolean);
                                    const elapsedSecs = Math.max(0, Math.floor((Date.now() - progressStartedAt) / 1000));
                                    let topicWaitSecs = 0;
                                    if (p.current_topic_started_at) {
                                        const startedMs = Date.parse(p.current_topic_started_at);
                                        if (!Number.isNaN(startedMs)) {
                                            topicWaitSecs = Math.max(0, Math.floor((Date.now() - startedMs) / 1000));
                                        }
                                    }
                                    const topicLabel = topic ? `: ${topic}` : '';
                                    const waitLabel = topic ? `, waiting on AI ${topicWaitSecs}s` : '';
                                    const lastError = (p.last_error || '').toString();
                                    const failedTopicsLabel = failedTopics.length > 0 ?
                                        ` [${failedTopics.slice(0, 3).join(', ')}${failedTopics.length > 3 ? ` +${failedTopics.length - 3} more` : ''}]` :
                                        '';
                                    const shortErr = lastError ? `; last failure: ${lastError.slice(0, 140)}${lastError.length > 140 ? '...' : ''}` : '';
                                    const totalLabel = createDocProgressStartedAt === null ? `, ${elapsedSecs}s total` : '';
                                    renderExtractionStatus(`Analyzing governing-documents... Topic ${n}/${total}${topicLabel} (${changed} changed, ${unchanged} unchanged, ${cached} cached, ${conflicts} conflict(s), ${errors} failed topic(s)${failedTopicsLabel}, ${malformedJson} malformed JSON${waitLabel}${totalLabel}${shortErr})`);
                                } else if (p.phase === 'starting') {
                                    renderExtractionStatus('Analyzing governing-documents... Initializing extraction context');
                                }
                            } catch (pollErr) {
                                // Non-fatal: if polling fails, keep original status updates.
                            }
                        };

                        progressPollingActive = true;
                        progressPollHandle = setInterval(pollOnce, 1000);
                    };

                    const stopExtractionProgressPolling = () => {
                        progressPollingActive = false;
                        if (progressPollHandle) {
                            clearInterval(progressPollHandle);
                            progressPollHandle = null;
                        }
                    };

                    startExtractionProgressPolling();

                    const prepData = new FormData();
                    prepData.append('action', 'prepareGovdocModifiedTopics');
                    prepData.append('assn_ID', assnIdForGeneration);
                    prepData.append('topic_keys', JSON.stringify([])); // Empty array = extract ALL topics
                    prepData.append('generated_doc_folder', generatedFolderForRun);
                    prepData.append('generation_run_id', generationRunId);
                    // Backend will derive jurisdiction from assn profile

                    const prepResponse = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                        method: 'POST',
                        body: prepData,
                        signal: prepAbortController.signal
                    });

                    stopExtractionProgressPolling();

                    const prepResult = prepResponse.ok ? await prepResponse.json() : null;

                    if (prepResult && prepResult.success) {
                        const changedCount = (prepResult.changed || prepResult.extracted || []).length;
                        const unchangedCount = (prepResult.unchanged || []).length;
                        const cachedCount = (prepResult.cached || []).length;
                        const errorsCount = (prepResult.errors || []).length;
                        const failedTopics = (prepResult.errors || [])
                            .map(e => String(e?.topic || '').trim())
                            .filter(Boolean);
                        const uniqFailedTopics = [...new Set(failedTopics)];
                        const malformedJsonCount = Number(prepResult.malformed_json_count || 0);
                        const skippedCount = Number(prepResult.topics_skipped || 0);
                        const aborted = !!prepResult.aborted;
                        const abortReason = (prepResult.abort_reason || '').toString();
                        const conflictsCount = prepResult.conflicts_found || 0;
                        const duration = prepResult.processing_duration_secs ? prepResult.processing_duration_secs.toFixed(1) : '?';

                        const parts = [];
                        if (changedCount > 0) parts.push(`${changedCount} changed`);
                        if (unchangedCount > 0) parts.push(`${unchangedCount} unchanged`);
                        if (cachedCount > 0) parts.push(`${cachedCount} cached`);
                        if (conflictsCount > 0) parts.push(`${conflictsCount} conflict(s)`);
                        if (errorsCount > 0) {
                            const topicList = uniqFailedTopics.slice(0, 3).join(', ');
                            const more = uniqFailedTopics.length > 3 ? ` +${uniqFailedTopics.length - 3} more` : '';
                            parts.push(`${errorsCount} failed topic(s)${topicList ? ` [${topicList}${more}]` : ''}`);
                        }
                        if (malformedJsonCount > 0) parts.push(`${malformedJsonCount} malformed JSON`);
                        if (skippedCount > 0) parts.push(`${skippedCount} skipped`);

                        if (aborted && abortReason) {
                            parts.push(`stopped early: ${abortReason}`);
                        }

                        const summaryMsg = parts.length > 0 ?
                            `Customizations ready (${parts.join(', ')}) in ${duration}s` :
                            'No modifications found.';

                        renderExtractionStatus(`Analyzing governing-documents: ${summaryMsg}`, false);
                    }
                }
            } catch (prepErr) {
                progressPollingActive = false;
                if (progressPollHandle) {
                    clearInterval(progressPollHandle);
                    progressPollHandle = null;
                }
                if (prepErr && prepErr.name === 'AbortError' && cancelRequestedByUser) {
                    renderExtractionStatus('Analyzing governing-documents... Stop requested; continuing with cached or standard content.', false);
                } else {
                    console.error('🔧 prepareGovdocModifiedTopics error:', prepErr);
                    renderExtractionStatus('Governing-document extraction failed; continuing document generation.', false);
                }
            } finally {
                delete window.cancelGovdocExtraction;
                if (isAuthorModeTestPublish && typeof authorModeOptions?.onGoverningProgress === 'function') {
                    authorModeOptions.onGoverningProgress('Assembling components and evaluating expressions...');
                }
            }
        }

        // Guarantee report artifact visibility for this run, even when no
        // adaptiveTopic() overlays execute.
        if (governingOverlayActive && !isAuthorModeTestPublish && assnIdForGeneration && generatedFolderForRun) {
            try {
                const stubData = new FormData();
                stubData.append('action', 'createGenerationReportStub');
                stubData.append('assn_ID', assnIdForGeneration);
                stubData.append('generated_doc_folder', generatedFolderForRun);
                stubData.append('generation_run_id', generationRunId);
                stubData.append('mode', 'normal_create_document');

                const stubResponse = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: stubData
                });

                let stubResult = null;
                try {
                    stubResult = await stubResponse.json();
                } catch (parseErr) {
                    stubResult = null;
                }

                if (!stubResponse.ok || !stubResult || stubResult.success !== true) {
                    const reason = (stubResult && stubResult.error) ? stubResult.error : `HTTP ${stubResponse.status}`;
                    console.warn('Generation report stub not created:', reason);
                    window._createDocGenerationContext.report_stub_error = reason;
                } else {
                    window._createDocGenerationContext.report_stub_path = stubResult.report_path || '';
                    window._createDocGenerationContext.report_stub_created = !!stubResult.created;
                    console.log('Generation report stub ready:', stubResult.report_path || '(no path returned)');

                    // Run governing document health check now that AIEnhance is active.
                    // This scans full CC&Rs/Bylaws for outdated/superseded provisions.
                    if (governingOverlayActive && assnIdForGeneration) {
                        const statusMsg = 'Scanning governing documents for outdated provisions...';
                        updateErrorMessage(`<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> ${statusMsg}</span>`);
                        const healthData = new FormData();
                        healthData.append('action', 'runGoverningDocumentHealthCheck');
                        healthData.append('assn_ID', assnIdForGeneration);
                        try {
                            const healthResp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                                method: 'POST',
                                body: healthData
                            });
                            const healthResult = await healthResp.json();

                            if (healthResult && healthResult.success) {
                                let mediumSeverityCount = 0;
                                let lowSeverityCount = 0;
                                const summaryData = new FormData();
                                summaryData.append('action', 'getGoverningDocumentHealthSummary');
                                summaryData.append('assn_ID', assnIdForGeneration);

                                try {
                                    const summaryResp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                                        method: 'POST',
                                        body: summaryData
                                    });
                                    const summaryResult = await summaryResp.json();
                                    if (summaryResult && summaryResult.success && summaryResult.available) {
                                        governingHealthSummary = summaryResult;
                                        const severityCounts = (Array.isArray(summaryResult.defects) ? summaryResult.defects : []).reduce((acc, defect) => {
                                            const severity = String(defect?.severity || '').toLowerCase();
                                            if (severity === 'medium') acc.medium += 1;
                                            if (severity === 'low') acc.low += 1;
                                            return acc;
                                        }, {
                                            medium: 0,
                                            low: 0
                                        });
                                        mediumSeverityCount = severityCounts.medium;
                                        lowSeverityCount = severityCounts.low;
                                    }
                                } catch (summaryErr) {
                                    console.warn('Governing doc health summary request failed:', summaryErr);
                                }

                                const reportHint = healthResult.report_path ?
                                    ' Report will be prepended to new document.' :
                                    '';
                                const defectMsg = healthResult.total_defects > 0 ?
                                    `Governing document scan complete: ${healthResult.total_defects} potential issue(s) found (${healthResult.high_severity_count} high, ${mediumSeverityCount} medium, ${lowSeverityCount} low).${reportHint} Continuing to build and harmonize your document...` :
                                    'Governing document scan complete: No pattern matches found. Continuing to build and harmonize your document...';
                                updateErrorMessage(`<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"><span style="color: var(--icon-color);"> ${defectMsg}</span>`);
                                console.log(`Governing doc health check complete: ${healthResult.total_defects} defect(s) found (${healthResult.high_severity_count} high, ${mediumSeverityCount} medium, ${lowSeverityCount} low). Report path: ${healthResult.report_path || '[not returned]'}`);
                            } else {
                                const reason = healthResult?.error || 'The governing-document screening could not be completed.';
                                console.warn('Governing doc health check unavailable:', reason);
                                updateErrorMessage(`Governing-document screening unavailable: ${escapeHtml(reason)} Continuing document creation.`);
                            }
                        } catch (e) {
                            console.warn('Governing doc health check request failed:', e);
                            updateErrorMessage('Governing-document screening unavailable. Continuing document creation.');
                        }
                    }

                    // Force a first trace event directly from generation flow so
                    // report usefulness does not depend on later evaluator paths.
                    const traceData = new FormData();
                    traceData.append('action', 'appendGenerationReportTrace');
                    traceData.append('assn_ID', assnIdForGeneration);
                    traceData.append('generated_doc_folder', generatedFolderForRun);
                    traceData.append('generation_run_id', generationRunId);
                    traceData.append('mode', 'normal_create_document');
                    traceData.append('trace_stage', 'genDoc2_startup');
                    traceData.append('trace_payload', JSON.stringify({
                        selected_publication_folder: sel_pub_folder || '',
                        selected_publication_filename: sel_pub_filename || '',
                        template_folder_name: sel_pub_generated_folder || '',
                        derived_folder_from_path: derivedFolderFromPath,
                        current_template_folder_path: current_template_folder_path || '',
                        ai_enhance_enabled: aiEnhanceEnabled,
                        governing_overlay_active: governingOverlayActive,
                        is_author_mode_test_publish: !!isAuthorModeTestPublish
                    }));

                    const traceResp = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                        method: 'POST',
                        body: traceData
                    });

                    if (!traceResp.ok) {
                        console.warn('Generation report trace append failed with HTTP status:', traceResp.status);
                    }
                }
            } catch (stubError) {
                console.warn('Could not create generation report stub:', stubError);
                window._createDocGenerationContext.report_stub_error = stubError?.message || String(stubError);
            }
        }

        // Check document window requirements - Author Mode Test Publish doesn't need a window
        if (requireDocWindow && !templateTestMode && !isAuthorModeTestPublish && (!docWindow_param || docWindow_param.closed)) {
            console.warn("genDoc2: Document window closed or invalid at entry.");
            updateErrorMessage("Document generation cancelled: Window closed.");
            return {
                success: false,
                errorType: 'WINDOW_CLOSED',
                message: 'Document generation cancelled: Window closed.'
            };
        }

        let docDisplayElement;
        try {
            // Initial setup of the document window - skip for Author Mode Test Publish
            const windowTitle = templateTestMode ? "Template Test - Development Mode" : `Creating new document, "${sel_pub_name}"`;

            if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                docWindow_param.document.getElementById('genStatusHdg').innerHTML = windowTitle;
                docWindow_param.document.getElementById('genStatus').innerHTML = templateTestMode ? "Testing template..." : "Template loaded...";
                if (!templateTestMode) {
                    const overlayMsg = governingOverlayActive ?
                        'AI Enhance is ON: checking your governing documents for conflicts and tailoring adaptive topics.' :
                        'AI Enhance is OFF for this run: using standard adaptive topic output.';
                    docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:#555; font-size:0.95em;">${overlayMsg}</span>`;

                    if (governingOverlayActive) {
                        const harmonizationEnabled = !!window?._createDocGenerationContext?.composition_rewrite_enabled && !window?._createDocGenerationContext?.composition_dry_run;
                        const harmonizationMsg = harmonizationEnabled ?
                            'AI composition optimization is enabled: nearby duplicate lead-in wording may be reduced.' :
                            'AI composition optimization is not enabled for this run.';
                        docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:#555; font-size:0.9em;">${harmonizationMsg}</span>`;
                    }

                    if (governingOverlayActive) {
                        const reportPath = window._createDocGenerationContext?.report_stub_path || '';
                        const reportErr = window._createDocGenerationContext?.report_stub_error || '';
                        if (reportPath) {
                            docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:#555; font-size:0.9em;">Report file: ${reportPath}</span>`;
                        } else if (reportErr) {
                            docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:#b94a48; font-size:0.9em;">Report file setup warning: ${reportErr}</span>`;
                        }
                    }
                }

                // Add dev notice for template testing
                if (templateTestMode) {
                    const existingContent = docWindow_param.document.body.innerHTML;
                    const devNotice = `
                    <div style="background-color: #fff3cd; border: 1px solid #ffeaa7; padding: 10px; margin: 15px; border-radius: 4px;">
                        <strong>Development Mode:</strong> Testing template with current profile data. 
                        This simulates the document generation process.
                    </div>
                `;
                    docWindow_param.document.body.innerHTML = existingContent.replace('<div id="genDoc" class="genContent">', devNotice + '<div id="genDoc" class="genContent">');
                }

                docDisplayElement = docWindow_param.document.getElementById('genDoc');
                if (!docDisplayElement) {
                    throw new Error("Could not find #genDoc element in the new window.");
                }
            } else if (isAuthorModeTestPublish) {
                // Author Mode Test Publish doesn't need a popup window - validation only
                console.log("🎭 Author Mode Test Publish: Skipping window setup, validation mode only");
            }
        } catch (error) {
            console.error("Error initializing document window in genDoc2:", error);
            if (!templateTestMode && !isAuthorModeTestPublish) {
                showAlert("Error accessing the document generation window. It might have been closed or failed to load correctly.", "Window Access Error", "error");
                if (docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.close();
                    } catch (e) {
                        /* ignore */
                    }
                }
            }
            return {
                success: false,
                errorType: 'WINDOW_INITIALIZATION_ERROR',
                message: 'Error initializing document window: ' + error.message
            };
        }

        let currentTextContent = template_file_content;
        let includesProcessed = false;
        let includeExpansionsCount = 0;
        const passExpressionSummaries = [];
        genErrors = []; // Reset errors for this generation
        filesWithErrors = []; // Reset files with errors
        genErrNum = 0; // Reset error count

        // Enhanced error tracking for author mode Test Publish validation
        const errorTracker = {
            includeErrors: [],
            expressionErrors: [],
            totalErrors: 0,
            isAuthorMode: isAuthorModeTestPublish,
            validationMode: validationMode,
            selectedProfile: selectedProfile
        };

        // Author Mode: Load selected test profile if provided
        if (isAuthorModeTestPublish && selectedProfile) {
            console.log(`🎭 Author Mode: Processing template with test profile: ${selectedProfile.filename || 'Selected Profile'}`);

            // Note: Profile loading integration would happen here
            // The actual profile data should already be loaded in the global fields object
            // by the Test Publish system before calling genDoc2()
        }

        var regex = /\$\{include\(([^)]+)\)\s*\}/g;
        var matches;

        // 🚨 PRE-VALIDATION: Validate base template before include processing
        // This catches errors in the main template file (like {assn_namex}) before includes
        if (customizePublication && isAuthorModeTestPublish && validationMode && !skipPreValidation) {
            console.log('🔍 PRE-VALIDATION: Checking base template for errors before include processing...');

            try {
                // 🔧 IMPORTANT: Remove include patterns before validation to prevent them from being evaluated
                // Include patterns should be processed by genDoc2's pattern matching, not expression evaluation
                let contentForPreValidation = currentTextContent;

                // Temporarily replace include patterns with safe placeholders
                const includePatterns = [];
                const includeRegex = /\{(include|includeOnce|require|requireOnce)\([^)]+\)\}/g;
                let match;
                let placeholderIndex = 0;

                while ((match = includeRegex.exec(maskFencedCodeForScanning(currentTextContent))) !== null) {
                    const placeholder = `__INCLUDE_PLACEHOLDER_${placeholderIndex}__`;
                    includePatterns.push({
                        placeholder,
                        original: match[0],
                        index: match.index
                    });
                    placeholderIndex++;
                }
                for (const item of [...includePatterns].reverse()) {
                    contentForPreValidation = contentForPreValidation.slice(0, item.index) +
                        item.placeholder + contentForPreValidation.slice(item.index + item.original.length);
                }

                console.log(`🔧 PRE-VALIDATION: Temporarily replaced ${includePatterns.length} include patterns with placeholders`);

                // Use the same expression evaluation system to check base template
                const preValidationResult = await resolveExpressions(contentForPreValidation);

                // Check if any validation errors were generated during pre-validation
                if (genErrNum > 0) {
                    console.log(`🚨 PRE-VALIDATION: Found ${genErrNum} errors in base template`);

                    // Track pre-validation errors in the error tracker
                    for (let i = 1; i <= genErrNum; i++) {
                        if (genErrors[i]) {
                            errorTracker.expressionErrors.push({
                                pass: 'base-template',
                                error: genErrors[i].error || genErrors[i],
                                expression: genErrors[i].expression || 'unknown',
                                location: 'base template file'
                            });
                            errorTracker.totalErrors++;
                        }
                    }

                    const baseErrorSummary = errorTracker.expressionErrors
                        .slice(0, 3)
                        .map((e, idx) => {
                            const err = e.error || 'Unknown expression error';
                            const expr = e.expression && e.expression !== 'unknown' ? ` [expr: ${e.expression}]` : '';
                            return `${idx + 1}) ${err}${expr}`;
                        })
                        .join(' | ');

                    // Return validation failure immediately - don't process includes
                    return {
                        success: false,
                        errorType: 'TEMPLATE_VALIDATION_FAILED',
                        errors: errorTracker,
                        redirectToTestDebug: true,
                        message: `Base template has ${genErrNum} errors. Please fix errors in the main template file before processing includes.${baseErrorSummary ? ' Details: ' + baseErrorSummary : ''}`,
                        includeErrors: errorTracker.includeErrors,
                        expressionErrors: errorTracker.expressionErrors
                    };
                }

                console.log('✅ PRE-VALIDATION: Base template passed validation');

                // Reset error counters for include processing
                genErrNum = 0;
                genErrors = [];

            } catch (preValidationError) {
                console.error('❌ PRE-VALIDATION: Failed to validate base template:', preValidationError);
                errorTracker.expressionErrors.push({
                    pass: 'base-template',
                    error: preValidationError.message,
                    location: 'base template validation'
                });
                errorTracker.totalErrors++;

                return {
                    success: false,
                    errorType: 'TEMPLATE_VALIDATION_FAILED',
                    errors: errorTracker,
                    message: `Base template validation failed: ${preValidationError.message}`,
                    includeErrors: errorTracker.includeErrors,
                    expressionErrors: errorTracker.expressionErrors
                };
            }
        } else if (isAuthorModeTestPublish && validationMode && skipPreValidation) {
            console.log('⏭️ PRE-VALIDATION: Skipped (already validated in Test Publish pipeline).');
        }

        // Substitution must run after the document settles (sentinels in final
        // position) but before the pass loop exits, or entry content lands in the
        // document with its {variables} never evaluated.
        let compositionFinalizeDone = false;
        let duplicateTopicCheckDone = false;
        const postCompositionFinalize = async (enableAiRewrite) => {
            const finalizeData = new FormData();
            finalizeData.append('action', 'compositionFinalize');
            finalizeData.append('markdown', String(textMarkup || ''));
            finalizeData.append('assn_id', assnIdForGeneration);
            finalizeData.append('generated_doc_folder', generatedFolderForRun);
            finalizeData.append('generation_run_id', generationRunId);
            finalizeData.append('template_id', [sel_pub_folder, sel_pub_filename].filter(Boolean).join('/'));
            finalizeData.append('jurisdiction_key', String(window?.fields?.state_abbr?.value ? ('us/' + String(window.fields.state_abbr.value).toLowerCase()) : ''));
            finalizeData.append('create_ai_enhance_enabled', enableAiRewrite ? '1' : '0');
            finalizeData.append('defer_ai_optimization', '0');
            finalizeData.append('is_author_mode_test_publish', window._createDocGenerationContext?.is_author_mode_test_publish ? '1' : '0');
            if (window._createDocGenerationContext?.composition_save_preoptimized_debug) {
                const debugBaseName = String(sel_pub_generated_folder || generatedFolderForRun || 'document')
                    .replace(/[^a-zA-Z0-9_-]/g, '_')
                    .replace(/^_+|_+$/g, '') || 'document';
                finalizeData.append('pre_optimized_filename', `${debugBaseName}_pre-optimized.md`);
            }

            const finalizeResp = await hoaFetch('<?php echo $url_symfony_processor; ?>', {
                method: 'POST',
                body: finalizeData
            });
            return await finalizeResp.json();
        };
        const applyCompositionFinalizeResult = (finalizeResult) => {
            textMarkup = finalizeResult.markdown;
            textDisplay = textMarkup;
            window._compositionResult = {
                substituted: finalizeResult.substituted,
                unresolved: finalizeResult.unresolved || [],
                window_count: finalizeResult.window_count,
                flagged_count: finalizeResult.flagged_count,
                report_path: finalizeResult.report_path,
                report_content: finalizeResult.report_content || '',
                report_is_author_mode: !!isAuthorModeTestPublish,
                report_document_name: sel_pub_name || generatedFolderForRun,
                // Relative to the active association's documents directory.
                report_relpath: finalizeResult.report_path ?
                    `${generatedFolderForRun}/reports/${String(finalizeResult.report_path).split('/').pop()}` : '',
                // Test Publish may resolve to a test-profile assn_id different from fields.assn_ID.value.
                report_assn_id: assnIdForGeneration,
                harmonization_fallback: !!finalizeResult.harmonization_fallback
            };
            console.log(`🧩 Composition: ${finalizeResult.substituted} entries placed, ${finalizeResult.flagged_count}/${finalizeResult.window_count} windows flagged`);
            if (finalizeResult.harmonization_fallback) {
                const fallbackReason = finalizeResult.harmonization_fallback_reason || 'the optimization request failed or timed out';
                console.warn('⚠️ Composition: published with context-topic substitution but without AI composition optimization because rewrite failed or timed out.', fallbackReason);
                genErrors.push(`AI composition optimization did not run, so this document was published without it: ${fallbackReason}`);
                genErrNum++;
            }

            if ((finalizeResult.unresolved || []).length > 0) {
                console.warn('⚠️ Composition: unresolved sentinels', finalizeResult.unresolved);
                genErrors.push(`Composition could not restore ${finalizeResult.unresolved.length} Adaptive Topic placeholder(s).`);
                genErrNum++;
            }
        };
        const finalizeCompositionEntries = async () => {
            try {
                let finalizeResult = await postCompositionFinalize(aiEnhanceEnabled);

                if ((!finalizeResult?.success || typeof finalizeResult.markdown !== 'string') && aiEnhanceEnabled) {
                    const aiFailureReason = String(finalizeResult?.error || 'the optimization request returned no usable result');
                    console.warn('⚠️ AI composition optimization failed; retrying substitution without AI rewrite.', finalizeResult);
                    finalizeResult = await postCompositionFinalize(false);
                    if (finalizeResult && typeof finalizeResult.markdown === 'string') {
                        finalizeResult.harmonization_fallback = true;
                        finalizeResult.harmonization_fallback_reason = aiFailureReason;
                    }
                }

                if (!finalizeResult?.success || typeof finalizeResult.markdown !== 'string') {
                    throw new Error(finalizeResult?.error || 'compositionFinalize returned no markdown');
                }

                applyCompositionFinalizeResult(finalizeResult);
                return true;
            } catch (compositionError) {
                if (aiEnhanceEnabled) {
                    try {
                        console.warn('⚠️ AI composition optimization request failed; retrying substitution without AI rewrite.', compositionError);
                        const fallbackResult = await postCompositionFinalize(false);
                        if (fallbackResult?.success && typeof fallbackResult.markdown === 'string') {
                            fallbackResult.harmonization_fallback = true;
                            fallbackResult.harmonization_fallback_reason = String(compositionError?.message || compositionError);
                            applyCompositionFinalizeResult(fallbackResult);
                            return true;
                        }
                    } catch (fallbackError) {
                        console.error('❌ Composition fallback substitution failed:', fallbackError);
                    }
                }
                console.error('❌ Composition finalize failed:', compositionError);
                genErrors.push(`Composition finalize failed: ${compositionError.message}`);
                genErrNum++;
                return false;
            }
        };

        // --- Multi-pass processing for includes and expressions ---
        // Continue processing until no more includes or expressions are found
        let processedContent = currentTextContent;
        let passNumber = 1;
        const maxPasses = 10; // Prevent infinite loops

        if (!customizePublication) {
            textMarkup = currentTextContent;
            textDisplay = currentTextContent.replace(/[&<>"']/g, char =>
                ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]));
        }
        while (customizePublication && passNumber <= maxPasses) {
            console.log(`🔄 Processing pass ${passNumber}: checking for includes and expressions`);
            showProcessingMessage('Assembling components and evaluating expressions...');
            let contentChanged = false;
            let includesFoundThisPass = false;

            // 🔄 CRITICAL FIX: Reset included files registry at start of each pass
            // This prevents requireOnce() function calls during expression evaluation from
            // returning empty strings when files have already been marked as included
            if (typeof resetIncludedFiles === 'function') {
                resetIncludedFiles();
                console.log(`🔄 Pass ${passNumber}: Reset included files registry`);
            } else {
                window._includedFiles = new Set();
                console.log(`🔄 Pass ${passNumber}: Manually reset included files registry (fallback)`);
            }

            // --- Pass A: Process File Includes ---
            try {
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatus').innerHTML = `Pass ${passNumber}: Processing includes...`;
                }

                // Support both legacy ${include(...)} and new {requireOnce(...)}, {include(...)}, {require(...)} syntax
                regex = /(?:\$\{include\(([^)]+)\)\s*\}|\{(include|includeOnce|require|requireOnce)\(([^)]+)\)\s*\})/g;

                // Debug: Log content being searched
                console.log(`🔍 DEBUG: Pass ${passNumber} - Searching for includes in content (${processedContent.length} chars)`);
                console.log(`🔍 DEBUG: Content preview: ${processedContent.substring(0, 200)}`);
                console.log(`🔍 DEBUG: Content includes "requireOnce": ${processedContent.includes('requireOnce')}`);

                while ((matches = regex.exec(maskFencedCodeForScanning(processedContent))) !== null) {
                    if (requireDocWindow && !templateTestMode && !isAuthorModeTestPublish && (!docWindow_param || docWindow_param.closed)) {
                        throw new Error("Document window closed during include processing.");
                    }
                    includesFoundThisPass = true;
                    const fullMatch = matches[0];
                    // matches[1] is for legacy ${include(...)} syntax
                    // matches[3] is for new {requireOnce(...)} etc syntax
                    let filePath = (matches[1] || matches[3]).trim().replace(/^['"]|['"]$/g, '');
                    const includeFunction = matches[2] || 'include'; // The function name (include, requireOnce, etc.)

                    console.log(`📥 Processing ${includeFunction}("${filePath}")`);

                    try {
                        if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                            docWindow_param.document.getElementById('genStatus').innerHTML = `Pass ${passNumber}: Processing ${includeFunction}: ${filePath}...`;
                        }

                        // Properly await the getFile call
                        const result = await getFile(current_template_folder_path + filePath);
                        processedContent = processedContent.slice(0, matches.index) +
                            markPublicationSource(result, filePath) + processedContent.slice(matches.index + fullMatch.length);
                        includesProcessed = true;
                        includeExpansionsCount++;
                        contentChanged = true;
                        regex.lastIndex = 0; // Reset regex index after modification
                        console.log(`✅ ${includeFunction} processed: ${filePath} (${result.length} chars)`);
                        // Continue scanning this pass so we can expand all includes before
                        // invoking the expensive expression-resolution phase.
                        continue;
                    } catch (includeError) {
                        let errorMsg = `Unable to find or load included file: ${filePath}. Error: ${includeError.message}`;
                        console.error(`Error processing ${includeFunction}:`, includeError);
                        processedContent = processedContent.slice(0, matches.index) +
                            `\n**[Error ${++genErrNum}: Failed to ${includeFunction} file: ${filePath}]**\n` +
                            processedContent.slice(matches.index + fullMatch.length);
                        genErrors.push(`Failed to ${includeFunction} file: ${filePath} - ${includeError.message}`);

                        // Enhanced error tracking for author mode
                        if (errorTracker.isAuthorMode) {
                            errorTracker.includeErrors.push({
                                filePath: filePath,
                                error: includeError.message,
                                fullMatch: fullMatch
                            });
                            errorTracker.totalErrors++;
                        }
                        regex.lastIndex = 0;
                    }
                }

                if (includesFoundThisPass) {
                    console.log(`🔄 Pass ${passNumber}: Found and processed includes`);
                } else {
                    console.log(`🔄 Pass ${passNumber}: No includes found`);
                }

            } catch (error) {
                console.error(`Error during include processing pass ${passNumber}:`, error);
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:red;">Critical error during include processing: ${error.message}</span>`;
                    } catch (e) {
                        /* ignore */
                    }
                }
            }

            // Performance optimization: expand includes to a stable document first,
            // then run expression resolution once. Evaluating expressions on every
            // include pass repeatedly re-scans large content and triggers cap warnings.
            if (includesFoundThisPass) {
                console.log(`⏭️ Pass ${passNumber}: Skipping expression resolution until include expansion stabilizes`);
                if (passNumber === maxPasses) {
                    console.warn(`⚠️ Maximum passes (${maxPasses}) reached while expanding includes - stopping to prevent infinite loop`);
                    break;
                }
                passNumber++;
                continue;
            }

            // --- Pass B: Process Expressions ---
            try {
                // Check if document window is available for status updates (but allow template test mode and author mode to proceed)
                if (requireDocWindow && !templateTestMode && !isAuthorModeTestPublish && (!docWindow_param || docWindow_param.closed)) {
                    throw new Error("Document window closed before resolving expressions.");
                }

                // Snapshot expression-state before resolution so adaptiveTopic() activity
                // is visible even when expressions are fully consumed.
                const preResolveContent = String(processedContent || '');
                const preAdaptiveTopicMatches = preResolveContent.match(/\{\s*adaptiveTopic\s*\(/gi) || [];
                const preLegalExistsMatches = preResolveContent.match(/\{\s*legalExists\s*\(/gi) || [];
                const preLegalVersionMatches = preResolveContent.match(/\{\s*legalVersion\s*\(/gi) || [];
                const preAdaptiveTopicKeys = [];
                const adaptiveTopicKeyRegex = /\{\s*adaptiveTopic\s*\(\s*"([^"]+)"/gi;
                let adaptiveTopicKeyMatch;
                while ((adaptiveTopicKeyMatch = adaptiveTopicKeyRegex.exec(preResolveContent)) !== null) {
                    if (adaptiveTopicKeyMatch[1]) {
                        preAdaptiveTopicKeys.push(adaptiveTopicKeyMatch[1]);
                    }
                    if (preAdaptiveTopicKeys.length >= 40) {
                        break;
                    }
                }

                passExpressionSummaries.push({
                    pass_number: passNumber,
                    content_length_pre_resolution: preResolveContent.length,
                    context_topic_occurrences_pre_resolution: preAdaptiveTopicMatches.length,
                    legal_exists_occurrences_pre_resolution: preLegalExistsMatches.length,
                    legal_version_occurrences_pre_resolution: preLegalVersionMatches.length,
                    context_topics_detected_pre_resolution: preAdaptiveTopicKeys,
                });

                // Same topic inserted twice reads as redundancy no rewriting can fix;
                // it is nearly always a template authoring slip. Checked once, on the
                // first fully-expanded snapshot.
                if (!duplicateTopicCheckDone && preAdaptiveTopicMatches.length > 0) {
                    duplicateTopicCheckDone = true;
                    const topicCounts = {};
                    const allTopicsRegex = /\{\s*adaptiveTopic\s*\(\s*"([^"]+)"/gi;
                    let topicCountMatch;
                    while ((topicCountMatch = allTopicsRegex.exec(preResolveContent)) !== null) {
                        const key = topicCountMatch[1];
                        topicCounts[key] = (topicCounts[key] || 0) + 1;
                    }

                    const duplicatedTopics = Object.keys(topicCounts)
                        .filter(key => topicCounts[key] > 1)
                        .map(key => ({
                            topic_key: key,
                            count: topicCounts[key]
                        }));

                    window._duplicateAdaptiveTopics = duplicatedTopics;

                    if (duplicatedTopics.length > 0) {
                        const detail = duplicatedTopics.map(d => `${d.topic_key} (x${d.count})`).join(', ');
                        console.warn(`⚠️ Template inserts the same Adaptive Topic topic more than once: ${detail}`);
                        if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                            docWindow_param.document.getElementById('genStatus').innerHTML +=
                                `<br><span style="color:#8a6d3b; font-size:0.9em;">Duplicate Adaptive Topic topic(s): ${detail}</span>`;
                        }
                    }
                }

                // Update status for both normal mode and template author mode
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    const phaseMsg = governingOverlayActive ?
                        `Applying profile values and AI-enhanced legal checks...` :
                        `Resolving expressions...`;
                    docWindow_param.document.getElementById('genStatus').innerHTML = phaseMsg;
                }

                // Provide eval loop with live status context so it can report
                // per-topic progress (e.g., legal content topic [n/total]).
                const previousGenStatusContext = window._genStatusContext;
                window._genStatusContext = {
                    docWindow: docWindow_param,
                    passNumber,
                    governingOverlayActive: governingOverlayActive,
                    isAuthorModeTestPublish: !!isAuthorModeTestPublish
                };

                const preExpressionContent = processedContent;
                try {
                    textMarkup = await resolveExpressions(processedContent); // textMarkup is global
                } finally {
                    window._genStatusContext = previousGenStatusContext;
                }

                // Collapse excessive blank runs globally after expression evaluation.
                // Markdown treats multiple blank lines as one paragraph break, and this prevents
                // visible gaps introduced by expression-only includes (e.g., let() blocks).
                const beforeWhitespaceNormalization = textMarkup;
                textMarkup = textMarkup.replace(/(?:\r?\n[ \t]*){3,}/g, '\n\n');
                if (textMarkup !== beforeWhitespaceNormalization) {
                    console.log(`🧹 Pass ${passNumber}: Collapsed excessive blank lines`);
                }

                if (textMarkup !== preExpressionContent) {
                    processedContent = textMarkup;
                    contentChanged = true;
                    console.log(`🔄 Pass ${passNumber}: Expressions processed and content changed`);
                } else {
                    console.log(`🔄 Pass ${passNumber}: No expression changes found`);
                }

                textDisplay = textMarkup; // textDisplay is global

                // Update completion status for both modes
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    const completionMsg = governingOverlayActive ?
                        `Pass ${passNumber}: Profile values and AI-enhanced legal checks complete.` :
                        `Pass ${passNumber}: Expression resolution complete.`;
                    docWindow_param.document.getElementById('genStatus').innerHTML = completionMsg;
                }
            } catch (error) {
                console.error(`Error resolving expressions pass ${passNumber}:`, error);
                if (!isAuthorModeTestPublish && docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.document.getElementById('genStatus').innerHTML += `<br><span style="color:red;">Error resolving expressions: ${error.message}</span>`;
                    } catch (e) {
                        /* ignore */
                    }
                }
                genErrors.push(`Error during expression resolution: ${error.message}`);
                genErrNum++;

                // Enhanced error tracking for author mode
                if (errorTracker.isAuthorMode) {
                    errorTracker.expressionErrors.push({
                        pass: passNumber,
                        error: error.message
                    });
                    errorTracker.totalErrors++;
                }
            }

            // Check if we should continue to next pass
            if (!contentChanged) {
                if (window._createDocGenerationContext?.composition_prescan_enabled && !compositionFinalizeDone) {
                    const stopFinalizeTicker = startCompositionFinalizeTicker(textMarkup, assnIdForGeneration, generatedFolderForRun, generationRunId);
                    compositionFinalizeDone = true;
                    try {
                        if (await finalizeCompositionEntries()) {
                            processedContent = textMarkup;
                            console.log(`🧩 Composition: entries substituted; running one more pass to resolve their expressions`);
                            showProcessingMessage('Assembling components and evaluating expressions...');
                            passNumber++;
                            continue;
                        }
                    } finally {
                        stopFinalizeTicker();
                    }
                }
                console.log(`✅ Processing complete after ${passNumber} passes - no more changes found`);
                break;
            } else if (passNumber === maxPasses) {
                console.warn(`⚠️ Maximum passes (${maxPasses}) reached - stopping to prevent infinite loop`);
                break;
            }

            passNumber++;
        }

        // Sentinels must never survive into a finished document.
        if (window._createDocGenerationContext?.composition_prescan_enabled) {
            // Fallback for loop exits that bypass the settle point (max passes reached).
            if (!compositionFinalizeDone) {
                const stopFinalizeTicker = startCompositionFinalizeTicker(textMarkup, assnIdForGeneration, generatedFolderForRun, generationRunId);
                compositionFinalizeDone = true;
                try {
                    await finalizeCompositionEntries();
                } finally {
                    stopFinalizeTicker();
                }
            }

            const generatedMarkdown = String(textMarkup || '');
            const leftoverSentinelMatches = [...generatedMarkdown.matchAll(/<!--ctx:[^>]*-->/g)];
            const leftoverSentinels = leftoverSentinelMatches.length;
            if (leftoverSentinels > 0) {
                const sentinelLocations = leftoverSentinelMatches.slice(0, 5).map(match => {
                    const line = generatedMarkdown.slice(0, match.index || 0).split('\n').length;
                    return `line ${line}: ${match[0]}`;
                });
                const remainingDetails = sentinelLocations.join('; ');
                console.error(`❌ Composition: ${leftoverSentinels} sentinel(s) remain in the document`, sentinelLocations);
                genErrors.push(
                    `${leftoverSentinels} Adaptive Topic placeholder(s) remain unresolved in the generated document (${remainingDetails}). ` +
                    'For a documentation example, escape the opening < as &lt;. For a real Adaptive Topic, use {adaptiveTopic("topic/subtopic")} and verify that the topic resolves.'
                );
                genErrNum++;
            }

            // Only flag tokens that name a real profile field, so literal braces
            // (R chunk markers, image options) are not mistaken for variables.
            // Fenced examples are intentionally left unevaluated, so skip them.
            const leftoverTokens = (maskFencedCodeForScanning(String(textMarkup || '')).match(/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/g) || [])
                .filter(token => {
                    const name = token.slice(1, -1);
                    return !!(window.fields && Object.prototype.hasOwnProperty.call(window.fields, name));
                });
            if (leftoverTokens.length > 0) {
                const uniqueTokens = [...new Set(leftoverTokens)];
                console.error(`❌ Composition: ${leftoverTokens.length} unresolved template token(s) remain after substitution`, uniqueTokens);
                genErrors.push(`${leftoverTokens.length} unresolved template variable(s) remain in the generated document: ${uniqueTokens.slice(0, 5).join(', ')}`);
                genErrNum++;
            }
        }

        // Surface governing-document legal conflicts where attorneys will see them: at the top of the generated markdown.
        if (!templateTestMode && governingHealthSummary && Number(governingHealthSummary.total_defects || 0) > 0) {
            const assnName = String(fields?.assn_name?.value || fields?.formal_name?.value || 'the association').trim();
            const reportDate = String(governingHealthSummary.generated_at || '').trim();
            const defects = Array.isArray(governingHealthSummary.defects) ? governingHealthSummary.defects : [];
            const rawTotalDefects = defects.length;
            const severityRank = {
                high: 3,
                medium: 2,
                low: 1
            };
            const dedupedDefectsMap = new Map();
            defects.forEach(d => {
                const severityLower = String(d?.severity || 'unknown').toLowerCase();
                const category = String(d?.category || 'Potential conflict').trim();
                const documentName = String(d?.document || 'governing document').trim();
                const governingRef = String(d?.governing_reference || '').trim();
                const sourcePage = Number.isFinite(Number(d?.source_page)) ? Number(d.source_page) : null;
                const statute = String(d?.statute_reference || '').trim();
                const recommendation = String(d?.recommendation || '').trim();
                const confidence = Number(d?.confidence || 0);
                const governingRefKey = governingRef || (sourcePage ? `page:${sourcePage}` : '');
                const key = [severityLower, category, documentName, governingRefKey, statute, recommendation].join('|');

                if (!dedupedDefectsMap.has(key)) {
                    dedupedDefectsMap.set(key, {
                        category,
                        severity: severityLower.toUpperCase(),
                        severityLower,
                        documentName,
                        governingRef,
                        sourcePage,
                        statute,
                        recommendation,
                        confidence,
                        mentions: 1,
                    });
                } else {
                    const entry = dedupedDefectsMap.get(key);
                    entry.mentions += 1;
                    entry.confidence = Math.max(entry.confidence || 0, confidence);
                    dedupedDefectsMap.set(key, entry);
                }
            });

            const orderedDefects = Array.from(dedupedDefectsMap.values())
                .map(d => {
                    return {
                        category: d.category,
                        severity: d.severity,
                        severityLower: d.severityLower,
                        documentName: d.documentName,
                        governingRef: d.governingRef,
                        sourcePage: d.sourcePage,
                        statute: d.statute,
                        recommendation: d.recommendation,
                        confidence: d.confidence,
                        mentions: d.mentions,
                    };
                })
                .sort((a, b) => {
                    const rankDiff = (severityRank[b.severityLower] || 0) - (severityRank[a.severityLower] || 0);
                    if (rankDiff !== 0) return rankDiff;
                    return (b.confidence || 0) - (a.confidence || 0);
                });

            const totalDefects = orderedDefects.length;
            const highDefects = orderedDefects.filter(d => d.severityLower === 'high').length;
            const mediumDefects = orderedDefects.filter(d => d.severityLower === 'medium').length;
            const lowDefects = orderedDefects.filter(d => d.severityLower === 'low').length;
            const mergedDuplicateCount = Math.max(0, rawTotalDefects - totalDefects);

            const defectLines = orderedDefects.map((d, idx) => {
                const governingPart = d.governingRef ? ` (Governing ref: ${d.governingRef})` : (d.sourcePage ? ` (Governing ref: ${d.documentName}, page ${d.sourcePage})` : '');
                const statutePart = d.statute ? ` (Statute: ${d.statute})` : '';
                const recommendationPart = d.recommendation ? ` — ${d.recommendation}` : '';
                const mentionPart = d.mentions > 1 ? ` (appears ${d.mentions} times)` : '';
                return `${idx + 1}. **[${d.severity}] ${d.category}** in *${d.documentName}*${governingPart}${statutePart}${mentionPart}${recommendationPart}`;
            }).join('\n');

            const noLowerSeverityNote = (mediumDefects === 0 && lowDefects === 0) ?
                'No medium- or low-severity pattern matches were detected in this run.' : '';
            const generatedAtLine = reportDate ? `\nGenerated at: ${reportDate}.` : '';

            const advisoryBlock = [
                '<!-- GOVERNING-DOC-HEALTH-ADVISORY -->',
                '# ATTENTION — Possible governing documents conflicts detected',
                '',
                '**The following should be directed to your association\'s attorney for resolution before publishing or distributing.**',
                '',
                `The preliminary governing-document scan for **${assnName}** found **${totalDefects}** unique potential issue(s) from **${rawTotalDefects}** detection(s): **${highDefects} high**, **${mediumDefects} medium**, and **${lowDefects} low**.${mergedDuplicateCount > 0 ? ` (${mergedDuplicateCount} duplicate detection(s) merged.)` : ''} This does not preclude the possibility of additional conflicts. AI is imperfect and only your association's attorney can recommend adjustments and approve your documents suitable for use.`,
                '',
                '## Summary Of Potential Conflicts',
                noLowerSeverityNote,
                defectLines || '1. Potential conflict(s) detected; see governing document health report for details.',
                '',
                '## Attorney Review Required',
                'Before publication or distribution, have your association attorney review these flagged provisions and confirm required revisions. This notice is informational and not legal advice.',
                generatedAtLine,
                '',
                '---',
                ''
            ].join('\n');

            if (!String(textMarkup || '').includes('<!-- GOVERNING-DOC-HEALTH-ADVISORY -->')) {
                textMarkup = advisoryBlock + String(textMarkup || '');
                textDisplay = textMarkup;
                console.log(`⚖️ Prepended governing-document health advisory (${totalDefects} item(s), ${highDefects} high severity).`);
            }
        }

        // Report-first diagnostics: summarize what happened in the include +
        // expression phase, including insert/legal token detection.
        if (governingOverlayActive && !isAuthorModeTestPublish && assnIdForGeneration && generatedFolderForRun) {
            try {
                showProcessingMessage('Finalizing document and transferring to Editor for your examination and editing.');

                const initialAdaptiveTopicCount = (String(template_file_content || '').match(/\{\s*adaptiveTopic\s*\(/gi) || []).length;
                const initialLegalExistsCount = (String(template_file_content || '').match(/\{\s*legalExists\s*\(/gi) || []).length;
                const initialLegalVersionCount = (String(template_file_content || '').match(/\{\s*legalVersion\s*\(/gi) || []).length;
                const maxAdaptiveTopicPreResolution = passExpressionSummaries.length > 0 ? Math.max(...passExpressionSummaries.map(p => Number(p.context_topic_occurrences_pre_resolution || 0))) : 0;
                const maxLegalExistsPreResolution = passExpressionSummaries.length > 0 ? Math.max(...passExpressionSummaries.map(p => Number(p.legal_exists_occurrences_pre_resolution || 0))) : 0;
                const maxLegalVersionPreResolution = passExpressionSummaries.length > 0 ? Math.max(...passExpressionSummaries.map(p => Number(p.legal_version_occurrences_pre_resolution || 0))) : 0;
                const unresolvedAdaptiveTopicCount = (String(textMarkup || '').match(/\{\s*adaptiveTopic\s*\(/gi) || []).length;
                const unresolvedLegalExistsCount = (String(textMarkup || '').match(/\{\s*legalExists\s*\(/gi) || []).length;
                const unresolvedLegalVersionCount = (String(textMarkup || '').match(/\{\s*legalVersion\s*\(/gi) || []).length;

                const methodCounts = {};
                const adaptiveTopicMethodCounts = {};
                const evalArray = Array.isArray(window.evalExpressionsArray) ? window.evalExpressionsArray : [];
                let adaptiveTopicExpressionsEvaluated = 0;

                evalArray.forEach(expr => {
                    const method = String(expr?.evaluationMethod || 'unknown');
                    methodCounts[method] = (methodCounts[method] || 0) + 1;

                    const inner = String(expr?.innerExpression || '');
                    if (/^\s*adaptiveTopic\s*\(/i.test(inner)) {
                        adaptiveTopicExpressionsEvaluated++;
                        adaptiveTopicMethodCounts[method] = (adaptiveTopicMethodCounts[method] || 0) + 1;
                    }
                });

                const persistentStats = (window && window._expressionEvalStats && typeof window._expressionEvalStats === 'object') ? window._expressionEvalStats : {};

                const traceData = new FormData();
                traceData.append('action', 'appendGenerationReportTrace');
                traceData.append('assn_ID', assnIdForGeneration);
                traceData.append('generated_doc_folder', generatedFolderForRun);
                traceData.append('generation_run_id', generationRunId);
                traceData.append('mode', 'normal_create_document');
                traceData.append('trace_stage', 'genDoc2_post_expression_pass');
                traceData.append('trace_payload', JSON.stringify({
                    pass_count_executed: Math.max(1, passNumber - 1),
                    include_expansions_count: includeExpansionsCount,
                    includes_processed: includesProcessed,
                    initial_context_topic_occurrences: initialAdaptiveTopicCount,
                    initial_legal_exists_occurrences: initialLegalExistsCount,
                    initial_legal_version_occurrences: initialLegalVersionCount,
                    max_context_topic_occurrences_pre_resolution_by_pass: maxAdaptiveTopicPreResolution,
                    max_legal_exists_occurrences_pre_resolution_by_pass: maxLegalExistsPreResolution,
                    max_legal_version_occurrences_pre_resolution_by_pass: maxLegalVersionPreResolution,
                    unresolved_context_topic_occurrences_after_resolution: unresolvedAdaptiveTopicCount,
                    unresolved_legal_exists_occurrences_after_resolution: unresolvedLegalExistsCount,
                    unresolved_legal_version_occurrences_after_resolution: unresolvedLegalVersionCount,
                    eval_method_counts: methodCounts,
                    context_topic_expressions_evaluated: adaptiveTopicExpressionsEvaluated,
                    context_topic_eval_method_counts: adaptiveTopicMethodCounts,
                    persistent_eval_stats: {
                        total: Number(persistentStats.total || 0),
                        failed: Number(persistentStats.failed || 0),
                        method_counts: persistentStats.methodCounts || {},
                        context_topic_total: Number(persistentStats.adaptiveTopicTotal || 0),
                        context_topic_method_counts: persistentStats.adaptiveTopicMethodCounts || {},
                        legal_exists_total: Number(persistentStats.legalExistsTotal || 0),
                        legal_exists_method_counts: persistentStats.legalExistsMethodCounts || {},
                        legal_version_total: Number(persistentStats.legalVersionTotal || 0),
                        legal_version_method_counts: persistentStats.legalVersionMethodCounts || {}
                    },
                    pass_expression_summaries: passExpressionSummaries,
                    gen_error_count: genErrNum,
                    gen_errors_preview: Array.isArray(genErrors) ? genErrors.slice(0, 5) : [],
                    files_with_errors_count: Array.isArray(filesWithErrors) ? filesWithErrors.length : 0,
                    files_with_errors: Array.isArray(filesWithErrors) ? filesWithErrors : [],
                    final_markup_length: String(textMarkup || '').length
                }));

                hoaFetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: traceData
                }).then(traceResp => {
                    if (!traceResp.ok) {
                        console.warn('Post-expression trace append failed with HTTP status:', traceResp.status);
                    }
                }).catch(traceErr => {
                    console.warn('Post-expression trace append request failed:', traceErr);
                });

                // Attorney-readable summary of governing-doc overlay outcomes
                const summary = Array.isArray(window._adaptiveTopicAttorneySummary) ? window._adaptiveTopicAttorneySummary : [];
                if (summary.length > 0) {
                    const summaryData = new FormData();
                    summaryData.append('action', 'appendGenerationReportTrace');
                    summaryData.append('assn_ID', assnIdForGeneration);
                    summaryData.append('generated_doc_folder', generatedFolderForRun);
                    summaryData.append('generation_run_id', generationRunId);
                    summaryData.append('mode', 'normal_create_document');
                    summaryData.append('trace_stage', 'attorney_summary');
                    summaryData.append('trace_payload', JSON.stringify({
                        insert_outcomes: summary
                    }));
                    hoaFetch("<?php echo $url_path_file_utils ?>", {
                        method: 'POST',
                        body: summaryData
                    }).catch(summaryErr => {
                        console.warn('Attorney summary trace append request failed:', summaryErr);
                    });
                }
            } catch (traceError) {
                console.warn('Could not append post-expression trace event:', traceError);
            }
        }

        // Keep source boundaries only where the publishing link resolver needs them.
        if (customizePublication && String(textMarkup || '').includes('<!--hoa-source:')) {
            try {
                const sourceData = new FormData();
                sourceData.append('markdown', textMarkup);
                const sourceResponse = await hoaFetch(<?php echo json_encode($url_base . $url_utilities_relative . 'cleanup_publication_sources.php'); ?>, {
                    method: 'POST',
                    body: sourceData
                });
                const sourceResult = await sourceResponse.json();
                if (!sourceResponse.ok || !sourceResult.success || typeof sourceResult.markdown !== 'string') {
                    throw new Error(sourceResult.error || 'Source analysis failed.');
                }
                if (textDisplay === textMarkup) {
                    textDisplay = sourceResult.markdown;
                }
                textMarkup = sourceResult.markdown;
            } catch (sourceError) {
                console.error('Publication source cleanup failed:', sourceError);
                genErrors.push('Could not analyze included chapter links. Source markers were retained; check the server log.');
                genErrNum++;
            }
        } else if (customizePublication) {
            const withoutLeadingBlankLines = String(textMarkup || '').replace(/^(?:[ \t]*\r?\n)+/, '');
            if (textDisplay === textMarkup) {
                textDisplay = withoutLeadingBlankLines;
            }
            textMarkup = withoutLeadingBlankLines;
        }

        // Author Mode Validation: Check for errors and decide whether to continue
        if (isAuthorModeTestPublish && validationMode) {
            const trackedExpressionErrors = Array.isArray(genErrors) ? genErrors.filter(Boolean) : [];
            const trackedIncludeErrors = Array.isArray(filesWithErrors) ? filesWithErrors.filter(Boolean) : [];
            const hasAnyValidationError =
                errorTracker.totalErrors > 0 ||
                genErrNum > 0 ||
                trackedExpressionErrors.length > 0 ||
                trackedIncludeErrors.length > 0;

            if (hasAnyValidationError) {
                const dedupeErrors = (items, toKey) => {
                    const out = [];
                    const seen = new Set();
                    for (const item of items || []) {
                        const key = toKey(item);
                        if (!seen.has(key)) {
                            seen.add(key);
                            out.push(item);
                        }
                    }
                    return out;
                };

                // Backfill errorTracker from global counters so UI gets actionable details.
                if (trackedExpressionErrors.length > 0 && (!errorTracker.expressionErrors || errorTracker.expressionErrors.length === 0)) {
                    errorTracker.expressionErrors = trackedExpressionErrors.slice(0, 50).map(err => ({
                        pass: 'genDoc2',
                        error: err.error || err.enhancedError || (typeof err === 'string' ? err : JSON.stringify(err)),
                        expression: err.expression || err.fullMatch || 'unknown',
                        location: err.lineNumber ? `line ${err.lineNumber}` : 'template expression'
                    }));
                }
                if (trackedIncludeErrors.length > 0 && (!errorTracker.includeErrors || errorTracker.includeErrors.length === 0)) {
                    errorTracker.includeErrors = trackedIncludeErrors.slice(0, 50).map(fileErr => ({
                        filePath: fileErr.filePath || fileErr.filename || fileErr,
                        error: fileErr.error || 'Include-related validation error'
                    }));
                }

                // Normalize expression errors: de-duplicate cascades from merged-content passes.
                errorTracker.expressionErrors = dedupeErrors(
                    (errorTracker.expressionErrors || []).map(err => ({
                        ...err,
                        isBlockingError: !!(err.isBlockingError || err.cannotFixInDebugger),
                        errorType: err.errorType || null,
                        lineNumber: err.lineNumber || null
                    })),
                    (err) => [
                        err.errorType || '',
                        err.lineNumber || '',
                        String(err.expression || '').trim(),
                        String(err.error || '').trim()
                    ].join('|')
                );

                // If a blocking syntax error exists (for example unclosed expression),
                // report only blocking syntax errors to avoid misleading cascade counts.
                const blockingExpressionErrors = (errorTracker.expressionErrors || []).filter(err =>
                    err.isBlockingError || err.errorType === 'unclosed_expression' || /Unclosed expression/i.test(String(err.error || ''))
                );
                if (blockingExpressionErrors.length > 0) {
                    errorTracker.expressionErrors = dedupeErrors(
                        blockingExpressionErrors,
                        (err) => [err.errorType || '', err.lineNumber || '', String(err.error || '').trim()].join('|')
                    );
                }

                // Normalize include errors to unique file-level failures.
                errorTracker.includeErrors = dedupeErrors(
                    (errorTracker.includeErrors || []).map(err => ({
                        ...err,
                        filePath: err.filePath || err.filename || ''
                    })),
                    (err) => [String(err.filePath || '').trim(), String(err.error || '').trim()].join('|')
                );

                const mergedErrorCount = (errorTracker.expressionErrors || []).length + (errorTracker.includeErrors || []).length;
                errorTracker.totalErrors = mergedErrorCount;
                const errorWord = mergedErrorCount === 1 ? 'error' : 'errors';

                console.log(`🚨 Author Mode Validation: Template has ${mergedErrorCount} ${errorWord}`);

                return {
                    success: false,
                    errorType: 'TEMPLATE_VALIDATION_FAILED',
                    errors: errorTracker,
                    redirectToTestDebug: true,
                    message: `Template has ${mergedErrorCount} ${errorWord}. Please use Edit → Test & Debug to resolve ${mergedErrorCount === 1 ? 'it' : 'them'}.`,
                    includeErrors: errorTracker.includeErrors,
                    expressionErrors: errorTracker.expressionErrors
                };
            } else {
                console.log(`✅ Author Mode Validation: Template passed validation with no errors`);

                return {
                    success: true,
                    errorType: null,
                    errors: errorTracker,
                    processedContent: textMarkup,
                    message: 'Template validation passed - proceeding with conversion.'
                };
            }
        }

        // --- Prepare Final Display Content with Error Messages ---

        // Check for unprocessed include expressions (indicates files with errors)
        const unprocessedIncludes = customizePublication && maskFencedCodeForScanning(textMarkup).match(/\{(?:include|includeOnce|require|requireOnce)\s*\(\s*["']([^"']+)["']\s*\)\}/g);
        if (unprocessedIncludes && unprocessedIncludes.length > 0) {
            unprocessedIncludes.forEach(match => {
                const fileMatch = match.match(/["']([^"']+)["']/);
                if (fileMatch && fileMatch[1]) {
                    if (!filesWithErrors.includes(fileMatch[1])) {
                        filesWithErrors.push(fileMatch[1]);
                    }
                }
            });
            console.log(`⚠️ Found ${filesWithErrors.length} file(s) with unprocessed include expressions:`, filesWithErrors);
        }

        if (genErrNum > 0) {
            if (!textDisplay.startsWith('<span class="errorExplan">')) {
                textDisplay = `<span class="errorExplan">Found ${genErrors.length} error(s) in the template. See explanation(s) below (in red) for details. A document cannot be generated from a template with errors. Author should fix and test again.</span><br><br>` + textDisplay;
            }
            updateErrorMessage(`Found ${genErrors.length} error(s) in the template. Cannot generate document.`);

            let tempTextDisplay = textDisplay;
            for (let i = 0; i < genErrors.length; i++) {
                const placeholder = `**[Error ${i + 1}]**`;
                if (tempTextDisplay.includes(placeholder)) {
                    tempTextDisplay = tempTextDisplay.replace(placeholder, `<span class="errorExplan">[Error ${i + 1} &mdash; ${genErrors[i]}]</span>`);
                }
            }
            textDisplay = tempTextDisplay;
        }
        textDisplay = textDisplay.replace(/\n/g, "<br>");

        // --- Handle Template Testing vs Normal Document Generation ---
        if (templateTestMode) {
            // For template testing: Show processed markdown, save file, STOP HERE
            try {
                Logger.debug("TEMPLATE AUTHOR MODE - Processing without editor updates");

                if (docWindow_param && !docWindow_param.closed) {
                    docDisplayElement.innerHTML = textDisplay;

                    if (genErrors.length === 0) {
                        docWindow_param.document.getElementById('genStatusHdg').innerHTML = `Template test completed successfully`;
                        docWindow_param.document.getElementById('genStatus').innerHTML = `Test completed. No errors found in template. Ready for publication.`;
                    } else {
                        docWindow_param.document.getElementById('genStatusHdg').innerHTML = `Template test completed with errors`;
                        docWindow_param.document.getElementById('genStatus').innerHTML = `Errors found. See details above. Please correct the template.`;
                    }

                    docWindow_param.focus();
                }
                // Save the test file if needed
                if (typeof saveTemplateTestFile === 'function') {
                    const assn_ID = fields.assn_ID.value;
                    await saveTemplateTestFile(assn_ID, textMarkup);
                }

                return {
                    success: true,
                    errorType: null,
                    processedContent: textMarkup,
                    message: 'Template test completed successfully.'
                }; // CRITICAL: Return here to completely bypass normal document generation workflow

            } catch (error) {
                console.error("Error during template test processing:", error);
                if (docWindow_param && !docWindow_param.closed) {
                    try {
                        docWindow_param.document.getElementById('genStatusHdg').innerHTML = "Template Test Error";
                        docWindow_param.document.getElementById('genStatus').innerHTML = `Error testing template: ${error.message}`;
                    } catch (e) {
                        console.error("Error updating test window status:", e);
                    }
                }
                return {
                    success: false,
                    errorType: 'TEMPLATE_TEST_ERROR',
                    message: 'Error during template test: ' + error.message
                }; // Return even on error to prevent normal flow
            }
        }

        // --- NORMAL DOCUMENT GENERATION CONTINUES HERE ---
        // This section should NEVER be reached during template testing

        try {
            if (requireDocWindow && (!docWindow_param || docWindow_param.closed)) {
                throw new Error("Document window closed before final display and save operations.");
            }

            if (docDisplayElement) {
                docDisplayElement.innerHTML = textDisplay;
            }
            if (docWindow_param && !docWindow_param.closed) {
                docWindow_param.document.getElementById('genStatus').innerHTML = "Saving processed document...";
            }

            const assn_ID = fields.assn_ID.value;
            // The user's document keeps the catalog entry file's name
            const output_filename = sel_pub_filename;
            // Use the pre-calculated folder name from pub_filename (no pub_id prefix)
            gen_doc_folder = `${sel_pub_generated_folder}/`;
            console.log("Generated doc folder set to: " + gen_doc_folder);

            if (!assn_ID || !output_filename || !gen_doc_folder) {
                throw new Error("Missing critical information (Association ID, filename, or folder) for saving.");
            }

            // This status must appear in both AI-on and AI-off runs.
            lockProcessingStatusMessage('Finalizing document and transferring to Editor for your examination and editing.');

            // Template directory was already copied in genDoc1()
            // Now just save the processed main file (overwrite the copied template file with processed content)
            await saveToFile(assn_ID, gen_doc_folder + output_filename, textMarkup);

            // Remove temporary/auxiliary markdown files copied only for include/require processing.
            // Keep only the canonical primary markdown file in the generated folder.
            if (customizePublication) await cleanupGeneratedMarkdownFiles(assn_ID, gen_doc_folder, output_filename);

            // Update file state variables and persist path for edit preview/image resolution.
            // IMPORTANT: updateFileState writes localStorage used by getProjectFolderPath() in edit.php.
            const fullGeneratedPath = gen_doc_folder + output_filename;
            if (typeof updateFileState === 'function') {
                updateFileState(gen_doc_folder, output_filename, fullGeneratedPath);
            } else {
                currentPath = gen_doc_folder;
                currentFile = output_filename;
                currentPathFile = fullGeneratedPath;
                HOAWorkspaceStorage.setItem("currentPath", currentPath);
                HOAWorkspaceStorage.setItem("currentFile", currentFile);
                HOAWorkspaceStorage.setItem("currentPathFile", currentPathFile);
            }
            document.getElementById("showCurrentFile").innerHTML = output_filename;

            // Keep sessionStorage in sync for legacy consumers that still read it
            HOAWorkspaceStorage.setItem("currentPath", gen_doc_folder);
            HOAWorkspaceStorage.setItem("currentFile", output_filename);
            HOAWorkspaceStorage.setItem("currentPathFile", fullGeneratedPath);

            // Final status update
            if (genErrors.length === 0 && filesWithErrors.length === 0) {
                const successTitle = `A draft of your <em>${sel_pub_name}</em> has been successfully created`;
                const successMsg = "You can close this window or switch to the 'Edit Documents' tab to make further changes.";

                if (docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = successTitle;
                    docWindow_param.document.getElementById('genStatus').innerHTML = successMsg;
                    docWindow_param.focus();
                }

                let previewUrl = '';
                let previewError = null;
                if (authorModeOptions?.previewWindow) {
                    lockProcessingStatusMessage('Preparing your document preview...');
                    try {
                        previewUrl = await previewDocument({ prepareOnly: true });
                    } catch (error) {
                        console.error('Document created, but preview preparation failed:', error);
                        previewError = error;
                    }
                }

                await handoffDocumentToEditor(textMarkup, gen_doc_folder);

                clearProcessingState();
                if (previewError) {
                    showAlert({
                        title: 'Preview unavailable',
                        message: `Your document was created, but its preview could not be prepared: ${previewError.message}. Use Preview in the editor to try again.`,
                        type: 'warning'
                    });
                } else if (previewUrl && !authorModeOptions.previewWindow.show(previewUrl)) {
                    showPopupBlockedDialog(previewUrl);
                }
            } else if (filesWithErrors.length > 0 && genErrors.length === 0) {
                // Files with errors but main document processed
                const filesWithErrorsList = filesWithErrors.map(f => `<code>${f}</code>`).join(', ');
                const warningTitle = `Draft of <em>${sel_pub_name}</em> created with unprocessed files`;
                const warningMsg = `<span style="color: #d00;">The following included file(s) contain template expression errors and were not processed:</span><br><br>${filesWithErrorsList}<br><br>Please fix the errors in these files and regenerate the document.`;

                if (docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = warningTitle;
                    docWindow_param.document.getElementById('genStatus').innerHTML = warningMsg;
                    docWindow_param.focus();
                }

                // Still load the document for editing
                await handoffDocumentToEditor(textMarkup, gen_doc_folder);

                clearProcessingState();
            } else {
                const errorTitle = `Draft of <em>${sel_pub_name}</em> created with errors`;
                const errorMsg = "Errors found. See details above. Please correct the template or profile.";

                if (docWindow_param && !docWindow_param.closed) {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = errorTitle;
                    docWindow_param.document.getElementById('genStatus').innerHTML = errorMsg;
                    docWindow_param.focus();
                }

                // The document was still saved to disk with inline error markers -
                // load it for editing so the user isn't stranded with no next step.
                await handoffDocumentToEditor(textMarkup, gen_doc_folder);

                clearProcessingState();
            }

        } catch (error) {
            console.error("Error during final processing, display, or saving:", error);
            const finalErrorMsg = `Error generating document: ${error.message}`;
            unlockProcessingStatusMessage();
            hideEditorHandoffOverlay();
            updateErrorMessage(finalErrorMsg);

            // Clear processing state
            clearProcessingState();

            if (docWindow_param && !docWindow_param.closed) {
                try {
                    docWindow_param.document.getElementById('genStatusHdg').innerHTML = "Critical Error";
                    docWindow_param.document.getElementById('genStatus').innerHTML = finalErrorMsg;
                } catch (e) {
                    console.error("Error updating docWindow status with final error:", e);
                }
            }
            return {
                success: false,
                errorType: 'PROCESSING_ERROR',
                message: finalErrorMsg
            };
        }

        // Normal successful completion
        return {
            success: true,
            errorType: null,
            processedContent: textMarkup,
            message: 'Document generated successfully'
        };
    } // End genDoc2

    // Note: writeToEditor function is defined in edit.php (which loads after generate.php)
    // The edit.php version includes template testing protection and will override this function
    // No duplicate function needed here since edit.php provides the complete implementation

    // Function to save the generated doc content to a file on the server
    async function saveToFile(assn_ID, pathFile, content) {
        const formData = new FormData();
        formData.append('action', 'saveAs');
        formData.append('assn_ID', assn_ID);
        formData.append('pathFile', pathFile);
        formData.append('content', content);

        try {
            const response = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                method: 'POST',
                body: formData
            });

            const rawText = await response.text();
            let parsed;
            try {
                parsed = JSON.parse(rawText);
            } catch (_e) {
                parsed = null;
            }

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            if (parsed && parsed.error) {
                throw new Error(parsed.error);
            }

            console.log('Save successful:', parsed || rawText);
        } catch (error) {
            console.error('Error saving file:', error);
            throw error;
        }
    }

    // Keep only the primary markdown file in a generated document folder.
    async function cleanupGeneratedMarkdownFiles(assn_ID, folderPath, keepFilename) {
        try {
            const listFormData = new FormData();
            listFormData.append('action', 'getFileList');
            listFormData.append('assn_ID', assn_ID);
            listFormData.append('pathFile', folderPath);

            const listResponse = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                method: 'POST',
                body: listFormData
            });

            if (!listResponse.ok) {
                throw new Error(`Failed to list generated folder files (HTTP ${listResponse.status})`);
            }

            const listResult = await listResponse.json();
            const files = Array.isArray(listResult.files) ? listResult.files : [];
            const filesToDelete = files.filter(file => {
                if (!file || file.isDir) return false;
                const name = file.name || '';
                return /\.md$/i.test(name) && name !== keepFilename;
            });

            if (!filesToDelete.length) {
                return;
            }

            for (const file of filesToDelete) {
                const deleteFormData = new FormData();
                deleteFormData.append('action', 'deleteFile');
                deleteFormData.append('assn_ID', assn_ID);
                deleteFormData.append('pathFile', `${folderPath}${file.name}`);

                const deleteResponse = await hoaFetch("<?php echo $url_path_file_utils ?>", {
                    method: 'POST',
                    body: deleteFormData
                });

                if (!deleteResponse.ok) {
                    console.warn(`Failed to delete auxiliary markdown file: ${file.name} (HTTP ${deleteResponse.status})`);
                    continue;
                }

                const deleteResult = await deleteResponse.json();
                if (deleteResult && deleteResult.error) {
                    console.warn(`Failed to delete auxiliary markdown file: ${file.name} (${deleteResult.error})`);
                }
            }

            console.log('Cleaned auxiliary markdown files, kept primary file:', keepFilename);
        } catch (cleanupError) {
            // Cleanup failure should not block successful document creation
            console.warn('Post-generation markdown cleanup failed:', cleanupError);
        }
    }
</script>

<div id="app" class="b-container create-documents-layout">
    <style>
        body.normal-mode #pubGenErrMsgTop > img:first-child[src$="processing.gif"],
        body.normal-mode #pubGenErrMsg > img:first-child[src$="processing.gif"] {
            float: right;
            margin: 0 0 0 8px !important;
        }

        body.normal-mode #pubGenErrMsgTop,
        body.normal-mode #pubGenErrMsg {
            display: flow-root;
        }

        .ai-enhance-checkbox {
            transform: scale(1.28);
            transform-origin: center;
            cursor: pointer;
        }

        .create-documents-layout .pub-actions .dialog-button.publication-create-button,
        .create-documents-layout .pub-actions .dialog-button.publication-download-button {
            background: #fff !important;
            border-color: var(--btn-text, #183F71) !important;
            font-size: calc(.8rem + 2pt);
        }

        .create-documents-layout .pub-actions .dialog-button.publication-create-button:hover:not(:disabled),
        .create-documents-layout .pub-actions .dialog-button.publication-create-button:focus-visible,
        .create-documents-layout .pub-actions .dialog-button.publication-download-button:hover,
        .create-documents-layout .pub-actions .dialog-button.publication-download-button:focus-visible {
            background: var(--btn-hover-bg, #7fbbff) !important;
            border-color: var(--btn-text, #183F71) !important;
        }
    </style>

    <div style="padding-top:15px; display:flex; flex-wrap:wrap; align-items:center; gap:12px 20px;">
        <h6 style="flex:1 1 320px; margin:0;">
            <span id="profileWarningIcon" style="display: none;">⚠️</span>
            <span id="profileWarningMessage" style="display: none; font-size: inherit; font-weight: normal;">You must have created a valid profile and clicked the'Check Entries' button in each section in order to select a template.</span>
        </h6>

        <!-- Top-right Create Document button with error messaging -->
        <div style="margin-left:auto; max-width:100%; text-align:right; display:flex; flex-wrap:wrap; justify-content:flex-end; align-items:center; gap:10px;">
            <?php if (!(isset($_SESSION['login']) && $_SESSION['login'] == true)) { ?>
                <div style="flex-basis:100%; font-size:0.85em; color:var(--icon-color);">Please sign in to create a document.</div>
            <?php } ?>
            <?php if (isset($_SESSION['user_type']) && (int)$_SESSION['user_type'] === USER_TYPE_ADMIN) { ?>
                <span class="author-mode-text">
                    <button class="dialog-button topic-test-trigger" type="button" onclick="showTopicTestDialog()"
                        data-toggle="tooltip"
                        data-placement="bottom"
                        title="Run a fast single-topic extraction test without full document generation.">Test Topic/Subtopic</button>
                    <span id="topicTestSpinnerTop" style="display:none; color:#2c5ea4;" title="Loading topic test..."><i class="fa fa-spinner fa-spin" aria-hidden="true"></i></span>
                </span>
            <?php } ?>
        </div>
    </div>
    <p id="pubGenErrMsgTop" class="error" style="text-align:right; margin-top: 10px;"></p>
    <div id="publications" style="padding: 0px 0px;"></div>

    <!-- Publication Properties Form (shown when a publication is selected) -->
    <div id="publicationPropertiesForm" style="display: none; margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; background-color: #f9f9f9;">
        <h5>Publication Properties</h5>
        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
            <div>
                <label for="authorPrefix" style="display: block; margin-bottom: 5px;">Title/Prefix:</label>
                <input type="text" id="authorPrefix" name="authorPrefix" style="width: 100%; padding: 5px;" placeholder="Dr., Mr., Ms., etc.">
            </div>
            <div>
                <label for="authorSuffix" style="display: block; margin-bottom: 5px;">Credentials/Suffix:</label>
                <input type="text" id="authorSuffix" name="authorSuffix" style="width: 100%; padding: 5px;" placeholder="PhD, JD, CCAL, etc.">
            </div>
            <div>
                <label for="authorPosition" style="display: block; margin-bottom: 5px;">Position:</label>
                <input type="text" id="authorPosition" name="authorPosition" style="width: 100%; padding: 5px;" placeholder="Senior Partner, Director, etc.">
            </div>
            <div>
                <label for="authorOrganization" style="display: block; margin-bottom: 5px;">Organization:</label>
                <input type="text" id="authorOrganization" name="authorOrganization" style="width: 100%; padding: 5px;" placeholder="Law Firm, Consulting Group, etc.">
            </div>
        </div>
        <div style="margin-bottom: 10px;">
            <label for="authorPreview" style="display: block; margin-bottom: 5px; font-weight: bold;">Author Identification Preview:</label>
            <div id="authorPreview" style="padding: 10px; background-color: #fff; border: 1px solid #ccc; border-radius: 3px; min-height: 40px; font-style: italic; color: #666;">
                Author information will appear here as you type...
            </div>
        </div>
    </div>

    <div style="width:100%; display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-end; gap:10px;">
        <?php if (!(isset($_SESSION['login']) && $_SESSION['login'] == true)) { ?>
            <div style="flex-basis:100%; text-align:right; font-size:0.85em; color:var(--icon-color);">Please sign in to create a document.</div>
        <?php } ?>
        <?php if (isset($_SESSION['user_type']) && (int)$_SESSION['user_type'] === USER_TYPE_ADMIN) { ?>
            <span class="author-mode-text">
                <button class="dialog-button topic-test-trigger" type="button" onclick="showTopicTestDialog()"
                    data-toggle="tooltip"
                    data-placement="bottom"
                    title="Run a fast single-topic extraction test without full document generation.">Test Topic/Subtopic</button>
                <span id="topicTestSpinnerBottom" style="display:none; color:#2c5ea4;" title="Loading topic test..."><i class="fa fa-spinner fa-spin" aria-hidden="true"></i></span>
            </span>
        <?php } ?>
    </div>
    <div style="clear:both;"></div>
    <p id="pubGenErrMsg" class="error" style="text-align:right; margin-top: 10px;"></p>

    <?php if (isset($_SESSION['user_type']) && (int)$_SESSION['user_type'] === USER_TYPE_ADMIN) { ?>
        <div id="topicTestBackdrop" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.35); z-index:2000;" onclick="closeTopicTestDialog()"></div>
        <div id="topicTestDialog" style="display:none; position:fixed; left:50%; top:52%; transform:translate(-50%, -50%); width:min(920px, 96vw); max-height:90vh; overflow:auto; background:#fff; border:1px solid #cfd8e3; border-radius:8px; box-shadow:0 10px 26px rgba(0,0,0,0.25); z-index:2001; padding:14px;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:10px;">
                <strong>Test Topic/Subtopic</strong>
                <button type="button" class="dialog-button" onclick="closeTopicTestDialog()">Close</button>
            </div>
            <div style="font-size:0.9em; color:#555; margin-bottom:10px;">
                Run a single-topic extraction preview using current profile + governing documents. This avoids full-document generation and is intended for guidance-iteration testing.
            </div>
            <div style="display:flex; gap:10px; align-items:end; flex-wrap:wrap; margin-bottom:8px;">
                <div style="min-width:320px; flex:1;">
                    <label for="topicTestSelect" style="display:block; margin-bottom:4px;"><strong>Topic/Subtopic</strong></label>
                    <select id="topicTestSelect" class="form-control form-control-sm"></select>
                </div>
                <div style="display:flex; align-items:center; gap:6px; margin-bottom:4px;">
                    <input type="checkbox" id="topicTestForceRefresh" checked>
                    <label for="topicTestForceRefresh" style="margin:0; font-size:0.9em;">Force refresh (ignore cache)</label>
                </div>
                <button type="button" id="topicTestRunBtn" class="dialog-button button-default" onclick="runTopicTest()">Run Test</button>
                <span id="topicTestRunSpinner" style="display:none; color:#2c5ea4;" title="Running topic test..."><i class="fa fa-spinner fa-spin" aria-hidden="true"></i></span>
            </div>
            <div id="topicTestStatus" style="font-size:0.9em; color:#34495e; margin-bottom:8px;">Ready.</div>
            <textarea id="topicTestOutput" class="form-control" rows="18" readonly style="font-family:Menlo,Consolas,monospace; font-size:0.9em;"></textarea>
        </div>
        <script>
            (function() {
                const sel = document.getElementById('topicTestSelect');
                const force = document.getElementById('topicTestForceRefresh');
                if (sel) {
                    sel.addEventListener('change', function() {
                        saveTopicTestPrefs();
                        loadCachedTopicTestPreview(sel.value);
                    });
                }
                if (force) force.addEventListener('change', saveTopicTestPrefs);
            })();
        </script>
    <?php } ?>
</div>