(function () {
    let pending = null;
    let busy = false;
    let available = false;
    let origin = '';
    let generation = 0;
    const disabledStates = new Map();
    const element = id => document.getElementById(id);
    const status = message => { element('catalogDeploymentStatus').textContent = message; };

    async function request(action, values = {}) {
        const body = new FormData();
        body.append('action', action);
        body.append('csrf', window.HOA_AUTHOR_CATALOG_CSRF || '');
        for (const [key, value] of Object.entries(values)) body.append(key, value);
        const response = await hoaFetch('/docs_factory/utilities/catalog_deployment_actions.php', {method: 'POST', body});
        const result = await response.json();
        if (!result || typeof result !== 'object' || Array.isArray(result)) throw new Error('The publication endpoint returned an invalid response.');
        if (!response.ok || result.success !== true) throw new Error(result.error || `Publication request failed (HTTP ${response.status}).`);
        return result;
    }

    function setBusy(value) {
        busy = value;
        for (const id of ['submitPackageBtn', 'packageTemplateBtn', 'finalizePublicationInfoBtn',
            'catalogDeploymentConfirm', 'catalogDeploymentCancel', 'catalogDestinationLocal']) {
            if (value) disabledStates.set(id, element(id).disabled);
            element(id).disabled = value || (disabledStates.get(id) ?? false);
        }
        if (!value) disabledStates.clear();
        element('catalogDestinationLive').disabled = value || !available;
    }

    function reset() {
        generation++;
        pending = null;
        const review = element('catalogDeploymentReview');
        if (!review) return;
        review.hidden = true;
        element('catalogDeploymentCheckStatus').hidden = true;
        status('');
    }

    function completed(result, release, current) {
        if (current !== generation || window.currentTemplateData?.name !== release.templateName) {
            status(`Live release for ${release.templateName}: ${result.result?.message || result.message || result.status}.`);
            return;
        }
        if (result.status !== 'completed' || result.result?.success !== true) {
            status(result.message || 'Publication has not completed. Check status again before preparing another release.');
            return;
        }
        element('catalogDeploymentReview').hidden = true;
        const warnings = result.result.warnings || [];
        status(`Live website ${origin}: ${result.result.message}${warnings.length ? ' ' + warnings.join(' ') : ''}`);
        const mark = element('submitCheckmark');
        mark.textContent = result.result.published ? '✓ Published to live catalog' : '✓ Installed on live site; catalog visibility restricted';
        mark.style.visibility = 'visible';
        mark.style.color = result.result.published ? '#28a745' : '#856404';
    }

    async function prepare() {
        if (busy) return;
        try {
            if (!available) throw new Error('Live publishing is not configured.');
            const templateName = window.currentTemplateData?.name;
            if (!templateName) throw new Error('Select a template and create its package first.');
            reset();
            const current = generation;
            setBusy(true);
            status(`Uploading and validating the package on ${origin}. Nothing is published until you confirm.`);
            const result = await request('stage', {templateName});
            if (current !== generation || window.currentTemplateData?.name !== templateName) {
                throw new Error('The template selection changed during preparation. Prepare the selected template again.');
            }
            if (result.status !== 'ready' || !result.releaseId || !result.confirmation ||
                result.templateName !== templateName || !Number.isInteger(result.authorId) || result.authorId <= 0 ||
                !Array.isArray(result.publications) || !result.publications.length ||
                !result.publications.every(publication => typeof publication.title === 'string' && typeof publication.entryFile === 'string')) {
                throw new Error('The live website did not return a valid release review.');
            }
            pending = result;
            element('catalogDeploymentSummary').textContent =
                `${origin} — author account #${result.authorId}. ${result.replacing ? 'Replace the existing' : 'Install a new'} package for ${templateName}.`;
            const list = element('catalogDeploymentPublications');
            list.replaceChildren();
            for (const publication of result.publications) {
                const item = document.createElement('li');
                item.textContent = `${publication.title} (${publication.entryFile})`;
                list.appendChild(item);
            }
            element('catalogDeploymentReview').hidden = false;
            element('catalogDeploymentCheckStatus').hidden = false;
            status('Package validated on the live website. Review the destination and publications, then confirm.');
        } catch (error) {
            console.error('Live publication preparation failed:', error);
            status(error.message);
        } finally {
            if (busy) setBusy(false);
        }
    }

    async function publish() {
        if (busy || !pending) return;
        const release = pending;
        const current = generation;
        setBusy(true);
        status(`Publishing the confirmed release to ${origin}...`);
        try {
            completed(await request('publish', {releaseId: release.releaseId}), release, current);
        } catch (error) {
            console.error('Live publication failed:', error);
            status(`${error.message} Use Check live publication status before preparing another release.`);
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
            completed(await request('status', {releaseId: release.releaseId}), release, current);
        } catch (error) {
            console.error('Live publication status failed:', error);
            status(error.message);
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
        for (const id of ['catalogDestinationLocal', 'catalogDestinationLive']) {
            element(id).addEventListener('change', () => {
                reset();
                element('submitPackageBtn').textContent = element('catalogDestinationLive').checked ? 'Prepare live publication' : 'Submit Package';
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
