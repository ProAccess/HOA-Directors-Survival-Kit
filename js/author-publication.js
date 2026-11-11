/* Author catalog destinations live inside the main application, never browser history. */
(function () {
    'use strict';
    let entries = [];
    let origin = null;
    let returning = false;
    let withdrawing = false;
    let busy = false;
    let chosen = null;
    let preview = null;

    const rows = () => [...document.querySelectorAll('#publish_publications_table tr[data-pub-name]')];
    const rowFor = (folder) => rows().find((row) => row.dataset.pubName === folder);
    const rootFor = (row) => getSelectedRootMdFileForTemplate(row.dataset.pubName, '');
    const rootEntry = (row) => entries.find((entry) =>
        entry.pub_template_folder === row.dataset.pubName && entry.pub_filename === rootFor(row).split('/').pop());
    const selectedEntry = (row) => rootEntry(row) || entries.find((entry) => entry.pub_template_folder === row.dataset.pubName);
    const panel = () => document.getElementById('authorWithdrawalDestination');
    const status = (text) => { document.getElementById('authorWithdrawalMessage').textContent = text; };

    async function request(action, parameters = {}) {
        const response = await hoaFetch('/docs_factory/utilities/publish_to_catalog.php', {
            method: 'POST',
            body: new URLSearchParams({action, csrf: window.HOA_AUTHOR_CATALOG_CSRF, ...parameters})
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.error || 'Catalog request failed. Please retry.');
        return result;
    }

    function renderStatuses() {
        for (const row of rows()) {
            const entry = selectedEntry(row);
            const button = row.querySelector('.author-unpublish');
            const label = row.querySelector('.author-catalog-status');
            if (button) button.disabled = !entry;
            if (label) label.textContent = entry
                ? (entry.frozen ? 'Package frozen for retirement. ' : '')
                    + (rootEntry(row) ? entry.catalog_status.reason : 'Package has catalog entries; the selected development root is not in the catalog.')
                : 'Not submitted to catalog.';
        }
    }

    async function refreshStatuses() {
        try {
            entries = (await request('authorStatus')).entries;
            renderStatuses();
        } catch (error) {
            entries = [];
            for (const row of rows()) {
                const button = row.querySelector('.author-unpublish');
                const label = row.querySelector('.author-catalog-status');
                if (button) button.disabled = true;
                if (label) label.textContent = 'Catalog status unavailable: ' + error.message;
            }
        }
    }

    function remember(folder, root) {
        // An update selected from the withdrawal destination keeps its original return point.
        if (withdrawing && origin?.folder === folder) return;
        const row = rowFor(folder);
        const format = row?.querySelector('.publish-format-select')?.value || 'html';
        origin = {folder, root, format, scroll: window.scrollY, focus: document.activeElement};
        savePublicationSelection(folder, folder + '/' + root.split('/').pop(), format);
    }

    function showPackaging() {
        withdrawing = false;
        const packaging = document.querySelector('#page_package-publish .package-publish-container');
        if (packaging) packaging.hidden = false;
        if (panel()) panel().hidden = true;
    }

    async function returnToPublish() {
        if (busy) return;
        showPackaging();
        if (origin) savePublicationSelection(origin.folder, origin.folder + '/' + origin.root.split('/').pop(), origin.format);
        // Preserve the live table, filters, expanded rows, YAML controls and test profile.
        returning = !!origin;
        await activateCollapsible('publish');
        requestAnimationFrame(() => {
            origin?.focus?.focus({preventScroll: true});
            window.scrollTo(0, origin?.scroll || 0);
        });
    }

    function destination() {
        if (panel()) return panel();
        const container = document.createElement('section');
        container.id = 'authorWithdrawalDestination';
        container.className = 'package-publish-container';
        container.innerHTML = `
            <h3>Unpublish</h3>
            <p id="authorWithdrawalMessage" role="status" aria-live="polite"></p>
            <label for="authorWithdrawalChoice">Catalog entry to hide or show</label>
            <select id="authorWithdrawalChoice" class="form-control"></select>
            <h4 style="margin-top: 15px;">Related catalog entries</h4>
            <ul id="authorWithdrawalEntries"></ul>
            <h4>Options</h4>
            <div class="row align-items-end">
            <div class="col-12 col-md-6 col-xl-3 d-flex flex-column mb-4">
            <small id="authorUpdateDescription" class="d-flex align-items-end flex-grow-1 mb-2">Replace the published version with a new version. You do not need to hide the current version first.</small>
            <button type="button" class="dialog-button author-catalog-action" data-author-action="update" title="Replace the published version with a new version." aria-describedby="authorUpdateDescription">Publish updated version…</button>
            </div>
            <div class="col-12 col-md-6 col-xl-3 d-flex flex-column mb-4">
            <small id="authorHideDescription" class="d-flex align-items-end flex-grow-1 mb-2">Temporarily hide the selected entry so users cannot select it. Your template files remain untouched and safe.</small>
            <button type="button" class="dialog-button author-catalog-action" data-author-action="withdraw" title="Temporarily hide in catalog so it cannot be selected by users." aria-describedby="authorHideDescription">Temporarily hide in catalog</button>
            </div>
            <div class="col-12 col-md-6 col-xl-3 d-flex flex-column mb-4">
            <small id="authorShowDescription" class="d-flex align-items-end flex-grow-1 mb-2">Make the selected entry available to users again. Any administrator restrictions still apply. Your template files remain untouched.</small>
            <button type="button" class="dialog-button author-catalog-action" data-author-action="restore" title="Unhide the selected entry in the catalog, making it selectable again by users. (Any administrator restrictions still apply.)" aria-describedby="authorShowDescription">Show in catalog</button>
            </div>
            <div class="col-12 col-md-6 col-xl-3 d-flex flex-column mb-4">
            <small id="authorRemoveDescription" class="d-flex align-items-end flex-grow-1 mb-2">Remove all catalog entries listed above and their published files. Your original development template files remain untouched and safe. Documents users have already created are not changed.</small>
            <button type="button" class="dialog-button author-catalog-action" data-author-action="remove" title="Remove the published catalog entry(s) listed above and their related files. Your original development template files remain untouched and safe." aria-describedby="authorRemoveDescription">Unpublish/remove publication and related files</button>
            </div>
            </div>`;
        container.addEventListener('click', (event) => {
            const action = event.target.closest('[data-author-action]')?.dataset.authorAction;
            if (action) handleAction(action);
        });
        container.addEventListener('change', (event) => {
            if (event.target.id !== 'authorWithdrawalChoice' || busy || !preview) return;
            const entry = preview.entries.find((item) => Number(item.pub_id) === Number(event.target.value));
            if (entry) {
                chosen = entry;
                renderPreview();
                buttons();
            }
        });
        document.getElementById('page_package-publish').appendChild(container);
        return container;
    }

    function buttons() {
        document.getElementById('authorWithdrawalChoice').disabled = busy || !preview || preview.frozen;
        panel().querySelectorAll('[data-author-action]').forEach((button) => {
            const action = button.dataset.authorAction;
            const entry = preview?.entries.find((item) => Number(item.pub_id) === Number(chosen?.pub_id));
            button.disabled = busy || (action !== 'return' && (!entry || preview.frozen))
                || (action === 'withdraw' && !!Number(entry?.pub_author_withdrawn))
                || (action === 'restore' && !Number(entry?.pub_author_withdrawn));
        });
    }

    async function loadPreview(message = '') {
        preview = await request('authorPreview', {pub_id: chosen.pub_id, templateName: chosen.pub_template_folder});
        renderPreview();
        status(message || (preview.frozen ? 'Changes to this publication are on hold because removal is pending. Please contact an administrator.'
            : 'Review the catalog entries below, then choose what you would like to do.'));
    }

    function renderPreview() {
        const list = document.getElementById('authorWithdrawalEntries');
        const choice = document.getElementById('authorWithdrawalChoice');
        list.replaceChildren();
        choice.replaceChildren();
        for (const entry of preview.entries) {
            const option = document.createElement('option');
            option.value = entry.pub_id;
            option.textContent = `${entry.pub_title} (${entry.pub_filename})`;
            choice.appendChild(option);
            const item = document.createElement('li');
            item.textContent = `${entry.pub_title} (${entry.pub_filename})`
                + (Number(entry.pub_id) === Number(chosen.pub_id) ? ' — selected entry' : '')
                + (Number(entry.pub_author_withdrawn) ? ' — hidden by you' : '')
                + (!Number(entry.pub_enable) ? ' — hidden by administrator' : '');
            list.appendChild(item);
        }
        choice.value = chosen.pub_id;
    }

    async function openWithdrawal(row) {
        if (busy) return;
        chosen = selectedEntry(row);
        if (!chosen) return;
        remember(row.dataset.pubName, rootFor(row));
        withdrawing = true;
        const container = destination();
        container.hidden = false;
        document.querySelector('#page_package-publish .package-publish-container').hidden = true;
        preview = null;
        document.getElementById('authorWithdrawalEntries').replaceChildren();
        document.getElementById('authorWithdrawalChoice').replaceChildren();
        status('Loading current catalog entries…');
        busy = true;
        buttons();
        try {
            await activateCollapsible('package-publish');
            window.scrollTo(0, 0);
            await loadPreview();
        }
        catch (error) { status(error.message); }
        finally { busy = false; buttons(); }
    }

    async function handleAction(action) {
        if (busy) return;
        if (action === 'return') return returnToPublish();
        if (!preview || preview.frozen) return;
        if (action === 'update') {
            // Same validation and HTML/PDF prerequisites as the Publish… row action.
            return packageAndPublishTemplate(chosen.pub_template_folder, origin.root);
        }
        if (!['withdraw', 'restore', 'remove'].includes(action)) return;
        const confirmation = action === 'remove'
            ? `Remove all ${preview.entries.length} published catalog entries listed above and their related files? Your original development template files remain untouched and safe. Documents users have already created are not changed.`
            : (action === 'withdraw' ? 'Temporarily hide the selected catalog entry so users cannot select it?' : 'Show the selected entry in the catalog again? Any administrator restrictions still apply.');
        if (!window.confirm(confirmation)) return;
        busy = true;
        buttons();
        try {
            const result = await request(action, {pub_id: chosen.pub_id, templateName: chosen.pub_template_folder, confirmation: preview.confirmation});
            if (action === 'remove') {
                preview = null;
                status(result.message);
            } else {
                await loadPreview(result.message);
            }
            await refreshStatuses();
        } catch (error) {
            // Disable stale confirmations. Reopen to obtain a fresh preview.
            preview = null;
            status(error.message + ' Return to Publish and reopen Unpublish to review the current state.');
            await refreshStatuses();
        } finally {
            busy = false;
            buttons();
        }
    }

    document.addEventListener('change', (event) => {
        if (event.target.closest('#publish_publications_table')) renderStatuses();
    });
    window.HOAAuthorPublication = {
        refreshStatuses, remember, showPackaging, returnToPublish, openWithdrawal,
        selectionChanged: renderStatuses,
        get withdrawing() { return withdrawing; },
        consumeReturn() { const value = returning; returning = false; return value; }
    };
})();
