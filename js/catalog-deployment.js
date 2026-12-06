(function () {
    let pending = null;
    let busy = false;
    let available = false;
    let origin = '';
    let generation = 0;
    let visibilityOverride = null;
    let uploadPhase = null;
    let awaitingConfirmation = false;
    let celebratedReleaseId = null;
    const preparationButtons = ['submitPackageBtn', 'packageTemplateBtn', 'finalizePublicationInfoBtn'];
    const reviewDisabledStates = new Map();
    const disabledStates = new Map();
    const element = id => document.getElementById(id);
    function status(message, label = '', state = 'info') {
        const detail = element('catalogDeploymentStatus');
        const mark = element('submitCheckmark');
        const color = state === 'error' ? '#dc3545' : state === 'warning' ? '#856404' :
            state === 'success' ? '#28a745' : '#0056b3';
        detail.textContent = message;
        detail.style.color = color;
        detail.setAttribute('role', state === 'error' ? 'alert' : 'status');
        mark.replaceChildren();
        mark.textContent = label;
        mark.style.visibility = label ? 'visible' : 'hidden';
        mark.style.color = color;
        mark.setAttribute('aria-busy', state === 'processing' ? 'true' : 'false');
        if (state === 'processing') {
            const spinner = document.createElement('img');
            spinner.src = mark.getAttribute('data-processing-src');
            spinner.width = 24;
            spinner.height = 24;
            spinner.alt = 'Processing';
            spinner.style.verticalAlign = 'middle';
            spinner.style.marginRight = '6px';
            mark.prepend(spinner);
        }
    }

    function duration(seconds) {
        const rounded = Math.ceil(seconds);
        return rounded >= 60 ? `${Math.floor(rounded / 60)}m ${rounded % 60}s` : `${rounded}s`;
    }

    function uploadProgress(progress) {
        if (!progress || !['preparing', 'connecting', 'uploading', 'validating'].includes(progress.phase) ||
            !['sent', 'total', 'elapsed', 'bytesPerSecond'].every(key => Number.isFinite(progress[key]) && progress[key] >= 0) ||
            progress.sent > progress.total ||
            (progress.remainingSeconds !== null && (!Number.isFinite(progress.remainingSeconds) || progress.remainingSeconds < 0))) {
            throw new Error('The publication endpoint returned invalid upload measurements.');
        }
        const labels = {preparing: 'Checking the local package…', connecting: 'Connecting securely to the live website…',
            uploading: 'Uploading the package…', validating: 'Upload complete — awaiting live website validation…'};
        if (uploadPhase !== progress.phase) {
            status(`${labels[progress.phase]} Nothing is published until you review and confirm.`,
                labels[progress.phase], 'processing');
            uploadPhase = progress.phase;
        }
        const bar = element('catalogDeploymentProgressBar');
        element('catalogDeploymentProgress').hidden = false;
        let detail = labels[progress.phase];
        if (progress.total > 0) {
            const percent = progress.sent / progress.total * 100;
            bar.value = percent;
            detail = `${progress.phase === 'validating' ? 'Upload complete' : 'Uploading'}: ${percent.toFixed(1)}% — ` +
                `${(progress.sent / 1000000).toFixed(1)} / ${(progress.total / 1000000).toFixed(1)} MB sent.`;
            if (progress.phase === 'uploading') {
                detail += ` ${(progress.bytesPerSecond / 1000000).toFixed(2)} MB/s average.`;
                if (progress.remainingSeconds !== null) detail += ` About ${duration(progress.remainingSeconds)} remaining for upload.`;
            } else {
                detail += ' Waiting for the live website to finish validation; not published.';
            }
        } else {
            bar.removeAttribute('value');
        }
        element('catalogDeploymentProgressText').textContent = `${detail} Elapsed: ${duration(progress.elapsed)}.`;
    }

    async function streamedResult(response, onProgress) {
        if (!response.body?.getReader) throw new Error('This browser cannot display live upload progress. Use a current browser.');
        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        let result;
        let finished = false;
        function consume(line) {
            if (!line.trim()) return;
            if (finished) throw new Error('Unexpected data after the publication result.');
            const event = JSON.parse(line);
            if (event?.type === 'progress') onProgress(event.progress);
            else if (event?.type === 'result') {
                result = event.result;
                finished = true;
            } else throw new Error('The publication endpoint returned an invalid progress event.');
        }
        try {
            while (true) {
                const {done, value} = await reader.read();
                buffer += done ? decoder.decode() : decoder.decode(value, {stream: true});
                if (buffer.length > 1048576) throw new Error('The publication progress response is too large.');
                let newline;
                while ((newline = buffer.indexOf('\n')) >= 0) {
                    consume(buffer.slice(0, newline));
                    buffer = buffer.slice(newline + 1);
                }
                if (done) break;
            }
            consume(buffer);
            if (!finished) throw new Error('The upload connection ended before a validated release was returned. Nothing was published by this preparation.');
            return result;
        } finally {
            reader.releaseLock();
        }
    }

    async function request(action, values = {}, onProgress = null) {
        const body = new FormData();
        body.append('action', action);
        body.append('csrf', window.HOA_AUTHOR_CATALOG_CSRF || '');
        if (onProgress) body.append('progress', '1');
        for (const [key, value] of Object.entries(values)) body.append(key, value);
        const response = await hoaFetch('/docs_factory/utilities/catalog_deployment_actions.php', {method: 'POST', body});
        const result = onProgress && response.headers?.get('Content-Type')?.includes('application/x-ndjson')
            ? await streamedResult(response, onProgress) : await response.json();
        if (!result || typeof result !== 'object' || Array.isArray(result)) throw new Error('The publication endpoint returned an invalid response.');
        if (!response.ok || result.success !== true) throw new Error(result.error || `Publication request failed (HTTP ${response.status}).`);
        return result;
    }

    function setBusy(value) {
        busy = value;
        for (const id of ['submitPackageBtn', 'packageTemplateBtn', 'finalizePublicationInfoBtn',
            'catalogDeploymentConfirm', 'catalogDeploymentCancel', 'catalogDeploymentCheckStatus',
            'catalogDestinationLocal', 'catalogDeploymentHidden']) {
            if (value) disabledStates.set(id, element(id).disabled);
            element(id).disabled = value || (disabledStates.get(id) ?? false);
        }
        if (!value) disabledStates.clear();
        if (awaitingConfirmation) {
            for (const id of preparationButtons) element(id).disabled = true;
        }
        element('catalogDestinationLive').disabled = value || !available;
        element('submitPackageBtn').disabled = value || awaitingConfirmation || window.currentTemplateData?.packageReady !== true;
    }

    function setReviewLock(value) {
        if (awaitingConfirmation === value) return;
        awaitingConfirmation = value;
        for (const id of preparationButtons) {
            if (value) {
                reviewDisabledStates.set(id, disabledStates.get(id) ?? element(id).disabled);
                element(id).disabled = true;
            } else if (busy) {
                disabledStates.set(id, reviewDisabledStates.get(id));
            } else {
                element(id).disabled = reviewDisabledStates.get(id);
            }
        }
        if (!value) {
            reviewDisabledStates.clear();
            element('submitPackageBtn').disabled = busy || window.currentTemplateData?.packageReady !== true;
        }
    }

    function reset() {
        generation++;
        pending = null;
        visibilityOverride = null;
        const review = element('catalogDeploymentReview');
        if (!review) return;
        setReviewLock(false);
        review.hidden = true;
        element('catalogDeploymentActions').hidden = true;
        element('catalogDeploymentConfirm').hidden = false;
        element('catalogDeploymentCancel').hidden = false;
        uploadPhase = null;
        element('catalogDeploymentProgress').hidden = true;
        element('catalogDeploymentProgressText').textContent = '';
        element('catalogDeploymentProgressBar').removeAttribute('value');
        element('catalogDeploymentCheckStatus').hidden = true;
        element('catalogDeploymentHidden').checked = false;
        element('catalogDeploymentHidden').indeterminate = true;
        visibilityHelp();
        status('');
    }

    function visibilityHelp() {
        element('catalogDeploymentVisibilityHelp').textContent = visibilityOverride === null
            ? (pending ? 'Existing visibility is preserved. A mixed checkbox means some publications are hidden; new publications default to visible.'
                : 'Existing visibility will be checked during review and preserved unless you change this option. New publications default to visible.')
            : (visibilityOverride ? 'All publications in this package will be hidden from the live catalog. This does not make their files private.'
                : 'All publications in this package will be shown in the live catalog, including any previously hidden entries.');
    }

    function completed(result, release, current) {
        if (current !== generation || window.currentTemplateData?.name !== release.templateName) {
            status(`Live release for ${release.templateName}: ${result.result?.message || result.message || result.status}.`,
                'Live release status — see details below', 'warning');
            return;
        }
        if (result.status !== 'completed' || result.result?.success !== true) {
            status(result.message || 'Publication has not completed. Check status again before preparing another release.',
                result.status === 'failed' ? 'Live publication failed' : 'Live publication not confirmed',
                result.status === 'failed' ? 'error' : 'warning');
            return;
        }
        element('catalogDeploymentReview').hidden = true;
        element('catalogDeploymentConfirm').hidden = true;
        element('catalogDeploymentCancel').hidden = true;
        setReviewLock(false);
        const warnings = result.result.warnings || [];
        window.HOASharedContent?.refresh();
        status(`Live website ${origin}: ${result.result.message}${warnings.length ? ' ' + warnings.join(' ') : ''}`,
            result.result.published ? '✓ Published to live catalog' : '✓ Installed on live site; catalog visibility restricted',
            result.result.published && !warnings.length ? 'success' : 'warning');
        if (result.result.published === true && result.result.validation?.valid !== false &&
            celebratedReleaseId !== release.releaseId) {
            celebratedReleaseId = release.releaseId;
            if (typeof window.confetti === 'function') {
                try {
                    window.confetti({particleCount: 150, spread: 90, origin: {y: 0.6}, zIndex: 1060});
                } catch (error) {
                    console.warn('Live publication succeeded, but the confetti animation failed:', error);
                }
            } else {
                console.warn('Live publication succeeded, but the confetti animation is unavailable.');
            }
        }
    }

    async function prepare() {
        if (busy) return;
        if (awaitingConfirmation) {
            status('Confirm or cancel the current preparation before preparing another release.',
                'Live release awaiting confirmation', 'warning');
            return;
        }
        try {
            if (!available) throw new Error('Live publishing is not configured.');
            const templateName = window.currentTemplateData?.name;
            if (!templateName) throw new Error('Select a template and create its package first.');
            if (window.currentTemplateData.packageReady !== true || window.currentTemplateData.packageInProgress) {
                throw new Error('Click Package Template and wait for its green check mark before preparing a live publication.');
            }
            const selectedVisibility = visibilityOverride;
            reset();
            visibilityOverride = selectedVisibility;
            visibilityHelp();
            const current = generation;
            setBusy(true);
            status(`Checking the package for ${origin}. Nothing is published until you confirm.`,
                'Preparing live publication…', 'processing');
            const result = await request('stage', {templateName}, progress => {
                if (current === generation) uploadProgress(progress);
            });
            if (current !== generation || window.currentTemplateData?.name !== templateName || window.currentTemplateData.packageReady !== true) {
                throw new Error('The template selection changed during preparation. Prepare the selected template again.');
            }
            if (result.status !== 'ready' || !result.releaseId || !result.confirmation ||
                result.templateName !== templateName || !Number.isInteger(result.authorId) || result.authorId <= 0 ||
                !Array.isArray(result.publications) || !result.publications.length ||
                !result.publications.every(publication => typeof publication.title === 'string' && typeof publication.entryFile === 'string' &&
                    typeof publication.enabled === 'boolean')) {
                throw new Error('The live website did not return a valid release review.');
            }
            pending = result;
            const hiddenCount = result.publications.filter(publication => !publication.enabled).length;
            element('catalogDeploymentHidden').checked = visibilityOverride ?? (hiddenCount === result.publications.length);
            element('catalogDeploymentHidden').indeterminate = visibilityOverride === null && hiddenCount > 0 && hiddenCount < result.publications.length;
            visibilityHelp();
            element('catalogDeploymentSummary').textContent =
                `${origin} — author account #${result.authorId}. ${result.replacing ? 'Replace the existing' : 'Install a new'} package for ${templateName}.`;
            const list = element('catalogDeploymentPublications');
            list.replaceChildren();
            for (const publication of result.publications) {
                const item = document.createElement('li');
                item.textContent = `${publication.title} (${publication.entryFile}) — ${publication.enabled ? 'shown' : 'hidden'} unless overridden above`;
                list.appendChild(item);
            }
            element('catalogDeploymentReview').hidden = false;
            element('catalogDeploymentActions').hidden = false;
            element('catalogDeploymentCheckStatus').hidden = false;
            setReviewLock(true);
            element('catalogDeploymentProgress').hidden = true;
            status('Package validated on the live website. Review the destination and publications, then confirm. Nothing has been published yet.',
                '✓ Ready for live confirmation');
        } catch (error) {
            console.error('Live publication preparation failed:', error);
            if (!element('catalogDeploymentProgress').hidden) {
                element('catalogDeploymentProgressText').textContent =
                    `Preparation stopped. Last reported activity: ${element('catalogDeploymentProgressText').textContent}`;
            }
            status(error.message, 'Live preparation failed — see details below', 'error');
        } finally {
            if (busy) setBusy(false);
        }
    }

    async function publish() {
        if (busy || !pending) return;
        const release = pending;
        const current = generation;
        setBusy(true);
        try {
            if (window.currentTemplateData?.name !== release.templateName ||
                window.currentTemplateData.packageReady !== true || window.currentTemplateData.packageInProgress) {
                throw new Error('The package is no longer ready. Click Package Template again, then prepare and review a fresh live release.');
            }
            status(`Publishing the confirmed release to ${origin}...`, 'Publishing to live website…', 'processing');
            const values = {releaseId: release.releaseId};
            if (visibilityOverride !== null) values.catalogHidden = visibilityOverride ? '1' : '0';
            completed(await request('publish', values), release, current);
        } catch (error) {
            console.error('Live publication failed:', error);
            status(`${error.message} Use Check live publication status before preparing another release.`,
                'Live publication not confirmed — check status', 'error');
        } finally {
            setBusy(false);
        }
    }

    async function checkStatus() {
        if (busy || !pending) return;
        const release = pending;
        const current = generation;
        setBusy(true);
        try {
            status(`Checking the release on ${origin}...`, 'Checking live publication status…', 'processing');
            completed(await request('status', {releaseId: release.releaseId}), release, current);
        } catch (error) {
            console.error('Live publication status failed:', error);
            status(error.message, 'Live status check failed — see details below', 'error');
        } finally {
            setBusy(false);
        }
    }

    function initialize() {
        if (!element('catalogDeploymentControls')) return;
        element('catalogDeploymentControls').hidden = false;
        element('catalogDeploymentConfirm').addEventListener('click', publish);
        element('catalogDeploymentCancel').addEventListener('click', reset);
        element('catalogDeploymentCheckStatus').addEventListener('click', checkStatus);
        element('catalogDeploymentHidden').addEventListener('change', () => {
            visibilityOverride = element('catalogDeploymentHidden').checked;
            element('catalogDeploymentHidden').indeterminate = false;
            visibilityHelp();
        });
        for (const id of ['catalogDestinationLocal', 'catalogDestinationLive']) {
            element(id).addEventListener('change', () => {
                reset();
                const live = element('catalogDestinationLive').checked;
                const button = element('submitPackageBtn');
                button.textContent = live ? 'Publish to Live Website…' : 'Publish to Local Catalog';
                button.setAttribute(button.hasAttribute('data-original-title') ? 'data-original-title' : 'title', live
                    ? 'Upload and validate the package on the live website. Review the release and catalog visibility, then confirm separately to publish.'
                    : "Install this package in this computer's development catalog. The live website is not changed.");
                element('catalogDeploymentVisibility').hidden = !element('catalogDestinationLive').checked;
            });
        }
    }

    async function configure() {
        if (!element('catalogDeploymentControls')) return;
        try {
            const config = await request('configuration');
            if (typeof config.origin !== 'string' || typeof config.message !== 'string' || typeof config.available !== 'boolean') {
                throw new Error('The publication endpoint returned an invalid configuration.');
            }
            available = config.available === true;
            origin = config.origin;
            element('catalogLiveDestinationLabel').textContent = `Live website — ${origin}`;
            element('catalogDeploymentSetup').textContent = config.message;
            element('catalogDestinationLive').disabled = !available;
        } catch (error) {
            console.error('Live publishing configuration failed:', error);
            element('catalogDeploymentSetup').textContent = `Live publishing unavailable: ${error.message}`;
        }
    }

    window.HOACatalogDeployment = Object.freeze({reset, prepare, configure, isBusy: () => busy});
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialize, {once: true});
    else initialize();
})();
