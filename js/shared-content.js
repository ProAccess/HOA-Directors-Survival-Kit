/* Shared content: the author's library in templates/common_content/ and the copies each template keeps in common/. */
(function () {
    'use strict';
    const ENDPOINT = '/docs_factory/utilities/shared_content_actions.php';
    const STATUS = {
        current: ['Up to date', '#155724'],
        library_updated: ['common_content has a newer version', '#856404'],
        edited_here: ['Copy changed outside common_content — choose a version', '#856404'],
        both_changed: ['Copy and common_content both changed — choose a version', '#721c24'],
        differs_from_library: ['Differs from common_content — choose a version', '#721c24'],
        not_in_library: ['Only in this template — not in common_content', '#856404'],
        library_missing: ['Removed from common_content', '#721c24']
    };
    let openTemplate = '';
    let busy = false;
    const LIBRARY = 'common_content';
    const COPIES = 'common';
    const sourceDescription = '<p>Choose where the file comes from.</p><p>Shared files are kept in a library folder named <code>common_content</code> and can be shared by multiple templates.</p>';

    const isAuthorMode = () => document.body.classList.contains('author-mode');
    const isLibraryFolder = (name) => String(name || '').toLowerCase() === LIBRARY;
    const stripArea = (path) => String(path || '').replace(/#.*$/, '').trim().replace(/^\/+/, '').replace(/^(?:(?:templates|documents)\/)+/, '');
    // The template (or library) folder of the file open in the editor, or '' when none is open.
    function currentFolder() {
        const path = stripArea((typeof HOAWorkspaceStorage !== 'undefined' && HOAWorkspaceStorage.getItem('currentPathFile')) || window.currentPathFile || '');
        return path.includes('/') ? path.split('/')[0] : '';
    }
    const editingLibrary = () => isAuthorMode() && isLibraryFolder(currentFolder());

    // Library masters use template-relative common/ references, but their images live at the library root.
    function libraryImageReference(path) {
        return String(path || '').replace(/^(?:\.\/)?common\//i, '');
    }

    function libraryImagePreviewPath(path) {
        if (!editingLibrary() || !/^(?:\.\/)?common\//i.test(path)) return null;
        const current = (typeof HOAWorkspaceStorage !== 'undefined' && HOAWorkspaceStorage.getItem('currentPathFile')) || window.currentPathFile || '';
        const prefix = String(current).startsWith('templates/') ? 'templates/' : '';
        return prefix + LIBRARY + '/' + libraryImageReference(path);
    }

    function libraryImageValidationUrl(baseUrl, path) {
        const root = String(baseUrl).match(/^(.*\/authorfiles\/[^/]+\/templates\/common_content\/)/i);
        if (!root || !/^(?:\.\/)?common\//i.test(path)) return null;
        return root[1] + libraryImageReference(path).split('/').map(encodeURIComponent).join('/');
    }

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    })[c]);
    const rows = () => [...document.querySelectorAll('#publish_publications_table tr[data-pub-name]')];
    const panel = () => document.getElementById('sharedContentPanel');

    async function request(action, parameters = {}) {
        const response = await hoaFetch(ENDPOINT, {
            method: 'POST',
            body: new URLSearchParams({action, csrf: window.HOA_AUTHOR_CATALOG_CSRF || '', ...parameters})
        });
        let result;
        try {
            result = await response.json();
        } catch (error) {
            throw new Error(`Shared content request failed (HTTP ${response.status}).`);
        }
        if (!response.ok || !result.success) throw new Error(result.error || 'Shared content request failed. Please retry.');
        return result;
    }

    function renderSummary(row, summary) {
        const line = row.querySelector('.shared-content-status');
        if (!line) return;
        let text;
        let color = '';
        if (!summary || summary.error) {
            text = 'Shared content status unavailable' + (summary?.error ? ': ' + summary.error : '.');
            color = '#721c24';
        } else if (!summary.files && !summary.missing) {
            text = 'No shared content.';
        } else {
            const count = summary.files + summary.missing;
            text = `${count} shared file${count === 1 ? '' : 's'}`;
            if (summary.attention) {
                text += ` — ${summary.attention} need${summary.attention === 1 ? 's' : ''} attention before packaging.`;
                color = '#856404';
            } else {
                text += ', up to date.';
            }
        }
        if (summary?.retest?.length) {
            text += ` Retest recommended: shared content changed since Test Publish (${summary.retest.join(', ')}). Rebuild before publishing.`;
            color = '#856404';
        }
        if (summary?.unpublished?.length) {
            const destinations = summary.unpublished.map((name) => name === 'live' ? 'live website' : 'local catalog');
            text += ` Shared changes not yet recorded as published from this installation to: ${destinations.join(', ')}.`;
            color = '#856404';
        }
        line.innerHTML = `<span style="color:${color || 'inherit'}">${escapeHtml(text)}</span> ` +
            `<button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-shared-content-open>Manage shared content…</button>`;
    }

    async function refresh() {
        if (!document.body.classList.contains('author-mode')) return;
        const list = rows().filter((row) => row.querySelector('.shared-content-status'));
        if (!list.length) return;
        try {
            const result = await request('summary', {templates: JSON.stringify(list.map((row) => row.dataset.pubName))});
            for (const row of list) {
                const summary = result.templates[row.dataset.pubName];
                renderSummary(row, summary);
                if (summary?.retest?.length && window.validatedTemplates) {
                    let removed = false;
                    for (const key of window.validatedTemplates.keys()) {
                        const normalized = String(key).replace(/^templates\//, '');
                        if (summary.retest.some((entry) => normalized === `${row.dataset.pubName}/${entry}`)) {
                            window.validatedTemplates.delete(key);
                            removed = true;
                        }
                    }
                    if (removed && typeof saveValidationTracking === 'function') saveValidationTracking();
                    if (removed && typeof updateTemplateValidationBadge === 'function') updateTemplateValidationBadge(row.dataset.pubName);
                }
            }
            const current = window.currentTemplateData?.name;
            const currentSummary = result.templates[current];
            if (currentSummary && window.currentTemplateData.packageReady
                && window.currentTemplateData.packageSharedRevision !== currentSummary.revision
                && typeof setTemplatePackageReadiness === 'function') {
                setTemplatePackageReadiness(false);
            }
            const warning = document.getElementById('sharedContentPackageWarning');
            if (warning) {
                const entries = currentSummary?.retest || [];
                warning.textContent = currentSummary?.error
                    ? `Shared content status could not be checked: ${currentSummary.error}`
                    : entries.length
                    ? `Retest recommended: shared content changed since Test Publish for ${entries.join(', ')}. You may package now, but review the change and test before publishing.`
                    : '';
                warning.hidden = !entries.length && !currentSummary?.error;
            }
        } catch (error) {
            for (const row of list) renderSummary(row, {error: error.message});
            const warning = document.getElementById('sharedContentPackageWarning');
            if (warning && window.currentTemplateData) {
                warning.textContent = `Shared content status could not be checked: ${error.message}`;
                warning.hidden = false;
                if (window.currentTemplateData.packageReady && typeof setTemplatePackageReadiness === 'function') {
                    setTemplatePackageReadiness(false);
                }
            }
        }
    }

    function actionButton(label, operation, item, extra = '') {
        return `<button type="button" class="btn btn-sm btn-outline-secondary mr-1 mb-1" data-operation="${operation}"
            data-path="${escapeHtml(item.path)}" data-local="${escapeHtml(item.local_sha256 ?? '')}"
            data-library="${escapeHtml(item.library_sha256 ?? '')}" ${extra}>${label}</button>`;
    }

    function referenceCell(reference) {
        return `<code style="word-break:break-all;">${escapeHtml(reference)}</code>
            <button type="button" class="btn btn-link btn-sm p-0 ml-1" data-copy-reference="${escapeHtml(reference)}">Copy</button>`;
    }

    function usedBy(list) {
        return list && list.length ? escapeHtml(list.join(', ')) : '<em>Not referenced</em>';
    }

    function modifiedDate(label, timestamp) {
        if (timestamp == null) return '';
        const date = new Date(timestamp * 1000);
        const text = Number.isNaN(date.getTime()) ? 'unavailable' : date.toLocaleString(undefined, {
            year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit'
        });
        return `<div style="font-size:0.9em; color:#555;">${label} modified: ${escapeHtml(text)}</div>`;
    }

    function render(status, message = '', isError = false) {
        const target = panel();
        if (!target) return;
        const copyActions = {
            library_updated: (item) => actionButton('Update', 'update', item),
            edited_here: (item) => actionButton('Use Shared File', 'use_library', item) + actionButton('Replace Shared File', 'save_to_library', item),
            both_changed: (item) => actionButton('Use Shared File', 'use_library', item) + actionButton('Replace Shared File', 'save_to_library', item),
            differs_from_library: (item) => actionButton('Use Shared File', 'use_library', item) + actionButton('Replace Shared File', 'save_to_library', item),
            not_in_library: (item) => actionButton('Save as Shared File', 'save_to_library', item),
            library_missing: (item) => actionButton('Save as Shared File', 'save_to_library', item)
        };
        const updatable = status.files.filter((item) => item.status === 'library_updated').length;
        let html = `
            <p style="margin-bottom:8px;">Edit shared files in <code>templates/common_content/</code>. This template keeps its own
            copies of the shared files it uses. Saving a shared file updates unedited copies automatically. When versions differ
            and the app cannot determine which to keep, review them and choose a version. Modification dates reflect file writes,
            not necessarily which version is correct.</p>
            <div role="status" aria-live="polite" style="min-height:1.5em; margin-bottom:8px; color:${isError ? '#721c24' : '#155724'};">${escapeHtml(message)}</div>`;
        if (status.warning) html += `<div class="alert alert-warning py-2">${escapeHtml(status.warning)}</div>`;
        if (status.missing.length) {
            html += `<h6>Referenced but missing from this template</h6><table class="table table-sm"><thead><tr><th>File</th><th>Used by</th><th></th></tr></thead><tbody>`;
            for (const item of status.missing) {
                html += `<tr><td>common/${escapeHtml(item.path)}${modifiedDate('common_content', item.library_modified)}</td><td>${usedBy(item.used_by)}</td><td>${item.in_library
                    ? actionButton('Add to template', 'add', item)
                    : '<span style="color:#721c24;">Not in common_content</span>'}</td></tr>`;
            }
            html += '</tbody></table>';
        }
        html += `<h6 style="display:flex; align-items:center; gap:8px;">This template's copies${updatable > 1
            ? ` <button type="button" class="btn btn-sm btn-outline-secondary" data-operation="update_all">Update all (${updatable})</button>` : ''}</h6>`;
        if (status.files.length) {
            html += '<table class="table table-sm" style="table-layout:fixed; width:100%; overflow-wrap:anywhere;"><thead><tr><th style="width:22%;">File</th><th style="width:16%;">Status</th><th>Used by</th><th>Reference</th><th></th></tr></thead><tbody>';
            for (const item of status.files) {
                const [label, color] = STATUS[item.status] || [item.status, 'inherit'];
                html += `<tr><td>common/${escapeHtml(item.path)}${modifiedDate('common', item.local_modified)}${modifiedDate('common_content', item.library_modified)}</td><td style="color:${color};">${escapeHtml(label)}</td>
                    <td>${usedBy(item.used_by)}</td><td>${referenceCell(item.reference)}</td><td>${copyActions[item.status]?.(item) || ''}</td></tr>`;
            }
            html += '</tbody></table>';
        } else {
            html += '<p><em>This template has no shared content copies.</em></p>';
        }
        html += '<h6>Available in common_content</h6>';
        if (status.available.length) {
            html += '<table class="table table-sm"><thead><tr><th>File</th><th>Reference</th><th></th></tr></thead><tbody>';
            for (const item of status.available) {
                html += `<tr><td>${escapeHtml(item.path)}${modifiedDate('common_content', item.library_modified)}</td><td>${referenceCell(item.reference)}</td><td>${actionButton('Add to template', 'add', item)}</td></tr>`;
            }
            html += '</tbody></table>';
        } else {
            html += '<p><em>No other shared files. Add files to <code>templates/common_content/</code> to share them.</em></p>';
        }
        target.innerHTML = html;
    }

    async function load(message = '', isError = false) {
        const folder = openTemplate;
        const result = await request('status', {templateName: folder});
        if (folder === openTemplate) render(result.status, message, isError);
    }

    async function open(templateName) {
        openTemplate = templateName;
        showDialog({
            modal: true,
            title: `Shared content — ${escapeHtml(templateName.replace(/_/g, ' '))}`,
            dialogMsg: '<div id="sharedContentPanel" style="font-size:0.875rem; line-height:1.4;"><p>Loading shared content…</p></div>',
            width: 'min(94vw, 1000px)',
            buttons: [{text: 'Close', class: 'btn btn-primary btn-md', onclick: 'closeDialog()'}]
        });
        try {
            await load();
        } catch (error) {
            const target = panel();
            if (target) target.innerHTML = `<p style="color:#721c24;">${escapeHtml(error.message)}</p>`;
        }
    }

    const confirmations = {
        use_library: (path) => `Replace this template's copy of common/${path} with common_content/${path}? Changes made to the copy will be lost.`,
        save_to_library: (path, hadLibrary) => hadLibrary
            ? `Replace common_content/${path} with this template's copy? Other unedited template copies will be updated automatically.`
            : null
    };

    async function apply(button) {
        if (busy) return;
        const operation = button.dataset.operation;
        const path = button.dataset.path || '';
        const confirmation = confirmations[operation]?.(path, !!button.dataset.library);
        if (confirmation && !window.confirm(confirmation)) return;
        const parameters = {templateName: openTemplate, operation, path};
        if (operation !== 'update_all') {
            if (operation !== 'add') parameters.expected_local = button.dataset.local || '';
            parameters.expected_library = button.dataset.library || '';
        }
        busy = true;
        panel()?.querySelectorAll('button').forEach((control) => { control.disabled = true; });
        try {
            const result = await request('apply', parameters);
            render(result.status, result.message, !!result.propagationWarning);
            if (typeof invalidateTemplateCache === 'function') invalidateTemplateCache();
        } catch (error) {
            try {
                await load(error.message, true);
            } catch (reloadError) {
                const target = panel();
                if (target) target.innerHTML = `<p style="color:#721c24;">${escapeHtml(error.message)}</p>`;
            }
        } finally {
            busy = false;
            panel()?.querySelectorAll('button').forEach((control) => { control.disabled = false; });
            refresh();
        }
    }

    /** The library file to open instead of a template's managed copy, or null. Keeps any "templates/" prefix. */
    function libraryPathFor(path) {
        if (!isAuthorMode()) return null;
        const raw = String(path || '');
        const prefix = raw.startsWith('templates/') ? 'templates/' : '';
        const segments = stripArea(raw).split('/').filter(Boolean);
        if (segments.length < 3 || isLibraryFolder(segments[0]) || segments[1].toLowerCase() !== COPIES) return null;
        return prefix + LIBRARY + '/' + segments.slice(2).join('/');
    }

    /**
     * The template-relative reference for a library file used by the file being edited. A template
     * receives its copy (with dependencies) first; a library file refers to other library files directly.
     */
    async function referenceForLibraryFile(path) {
        const relative = stripArea(path).replace(new RegExp('^' + LIBRARY + '/', 'i'), '');
        const folder = currentFolder();
        if (!folder) throw new Error('Open the template file that should use this shared file, then try again.');
        if (!isLibraryFolder(folder)) {
            const result = await request('apply', {templateName: folder, operation: 'ensure', path: relative});
            const item = result.status.files.find((file) => file.path === relative);
            if (item && item.status !== 'current' && typeof showAlert === 'function') {
                showAlert({title: 'Shared content', message: result.message, type: 'warning'});
            }
            refresh();
        }
        return COPIES + '/' + relative;
    }

    async function libraryImages() {
        return (await request('library')).files.filter((file) => file.image);
    }

    function imageTile(file) {
        const assn = typeof getAssnID === 'function' ? getAssnID() : '';
        const url = hoaRequestUrl(`${window.HOA_CONFIG.url_path_file_utils}?action=getFile&assn_ID=${encodeURIComponent(assn)}&path=${encodeURIComponent(LIBRARY + '/' + file.path)}`);
        return `<div class="image-selection-item" data-library-image="${escapeHtml(file.path)}" role="button" tabindex="0"
                style="text-align:center; cursor:pointer; padding:8px; border:2px solid transparent; border-radius:4px;">
            <img src="${escapeHtml(url)}" alt="" style="width:100px; height:60px; object-fit:contain; border-radius:3px;"
                 onerror="this.style.visibility='hidden'">
            <div style="font-size:11px; margin-top:4px; word-break:break-word;">${escapeHtml(file.path)}</div></div>`;
    }

    function imageGrid(files) {
        return `<div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:10px;">${files.map(imageTile).join('')}</div>`;
    }

    async function showLibraryImagePicker() {
        let files;
        try {
            files = await libraryImages();
        } catch (error) {
            if (typeof imageDialogInProgress !== 'undefined') imageDialogInProgress = false;
            showAlert({title: 'common_content images', message: error.message, type: 'danger'});
            return;
        }
        showDialog({
            modal: !!window.imagePickerForceModal,
            title: 'Select Image to Insert',
            dialogMsg: `<div style="padding:5px 20px 20px 20px;">
                <p style="font-style:italic;">${editingLibrary()
                    ? 'A shared file uses images from common_content only, so its images work in every template.'
                    : 'The template receives a managed copy of each selected shared image.'}
                Upload images to <code>templates/common_content/</code> with the file browser.</p>
                ${files.length ? imageGrid(files) : '<p><em>No images in common_content yet.</em></p>'}</div>`,
            rightButtons: [{class: 'dialog-button', text: 'Done', onClick: 'closeImageDialog(event)'}]
        });
    }

    async function chooseLibraryImage(tile) {
        if (tile.dataset.busy) return;
        tile.dataset.busy = '1';
        try {
            const reference = await referenceForLibraryFile(tile.dataset.libraryImage);
            selectImageFile(reference, reference.split('/').pop(), tile);
        } catch (error) {
            showAlert({title: 'common_content images', message: error.message, type: 'danger'});
        } finally {
            delete tile.dataset.busy;
        }
    }

    /** While a library master is edited, show its common/ images from the library itself. */
    function previewHtml(html) {
        if (!editingLibrary()) return html;
        const current = stripArea((typeof HOAWorkspaceStorage !== 'undefined' && HOAWorkspaceStorage.getItem('currentPathFile')) || window.currentPathFile || '');
        const parent = '../'.repeat(Math.max(0, current.split('/').length - 2));
        return String(html).replace(/(<img\b[^>]*\bsrc=["'])(?:\.\/)?common\//gi, '$1' + parent);
    }

    document.addEventListener('hoakit:file-saved', (event) => {
        const result = event.detail?.sharedPropagation;
        if (!result) return;
        const updated = result.updated.map((name) => name.replace(/_/g, ' '));
        const skipped = result.skipped.map((item) => `${item.template.replace(/_/g, ' ')}: ${item.reason}`);
        if (updated.length || skipped.length || result.error) {
            showAlert({
                title: 'Shared content',
                message: escapeHtml((updated.length ? `Updated: ${updated.join(', ')}. Test Publish and rebuild each affected template before publishing. ` : '')
                    + (skipped.length ? `Not updated: ${skipped.join(' ')}. ` : '') + (result.error || '')),
                type: skipped.length || result.error ? 'warning' : 'success'
            });
        }
        if (typeof invalidateTemplateCache === 'function') invalidateTemplateCache();
        if (result.updated.includes(window.currentTemplateData?.name) && typeof setTemplatePackageReadiness === 'function') {
            setTemplatePackageReadiness(false);
        }
        refresh();
    });
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && isAuthorMode()) refresh();
    });

    document.addEventListener('click', async (event) => {
        const libraryImage = event.target.closest('[data-library-image]');
        if (libraryImage) {
            chooseLibraryImage(libraryImage);
            return;
        }
        const opener = event.target.closest('[data-shared-content-open]');
        if (opener) {
            const row = opener.closest('tr[data-pub-name]');
            if (row) open(row.dataset.pubName);
            return;
        }
        const copy = event.target.closest('#sharedContentPanel [data-copy-reference]');
        if (copy) {
            try {
                await navigator.clipboard.writeText(copy.dataset.copyReference);
                copy.textContent = 'Copied';
            } catch (error) {
                copy.textContent = 'Select and copy';
            }
            return;
        }
        const action = event.target.closest('#sharedContentPanel [data-operation]');
        if (action) apply(action);
    });

    window.HOASharedContent = {
        refresh, open, libraryPathFor, referenceForLibraryFile, sourceDescription, showLibraryImagePicker,
        previewHtml, editingLibrary, isLibraryFolder, libraryImagePreviewPath, libraryImageValidationUrl,
        reviewRevision: async (templateName) => (await request('review', {templateName})).revision,
        markTested: async (templateName, entry, revision) => {
            await request('tested', {templateName, entry, revision});
            await refresh();
        }
    };
})();
