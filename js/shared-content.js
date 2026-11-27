/* Shared content: the author's library in templates/common_content/ and the copies each template keeps in common/. */
(function () {
    'use strict';
    const ENDPOINT = '/docs_factory/utilities/shared_content_actions.php';
    const STATUS = {
        current: ['Up to date', '#155724'],
        library_updated: ['Library has a newer version', '#856404'],
        edited_here: ['Edited in this template — not saved to the library', '#856404'],
        both_changed: ['Changed here and in the library — choose a version', '#721c24'],
        differs_from_library: ['Differs from the library — choose a version', '#721c24'],
        not_in_library: ['Only in this template — not in the library', '#856404'],
        library_missing: ['Removed from the library', '#721c24']
    };
    let openTemplate = '';
    let busy = false;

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
        line.innerHTML = `<span style="color:${color || 'inherit'}">${escapeHtml(text)}</span> ` +
            `<button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-shared-content-open>Manage shared content…</button>`;
    }

    async function refresh() {
        if (!document.body.classList.contains('author-mode')) return;
        const list = rows().filter((row) => row.querySelector('.shared-content-status'));
        if (!list.length) return;
        try {
            const result = await request('summary', {templates: JSON.stringify(list.map((row) => row.dataset.pubName))});
            for (const row of list) renderSummary(row, result.templates[row.dataset.pubName]);
        } catch (error) {
            for (const row of list) renderSummary(row, {error: error.message});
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

    function render(status, message = '', isError = false) {
        const target = panel();
        if (!target) return;
        const copyActions = {
            library_updated: (item) => actionButton('Update', 'update', item),
            edited_here: (item) => actionButton('Save to library', 'save_to_library', item) + actionButton('Use library version', 'use_library', item),
            both_changed: (item) => actionButton('Save to library', 'save_to_library', item) + actionButton('Use library version', 'use_library', item),
            differs_from_library: (item) => actionButton('Save to library', 'save_to_library', item) + actionButton('Use library version', 'use_library', item),
            not_in_library: (item) => actionButton('Save to library', 'save_to_library', item),
            library_missing: (item) => actionButton('Save to library', 'save_to_library', item)
        };
        const updatable = status.files.filter((item) => item.status === 'library_updated').length;
        let html = `
            <p style="margin-bottom:8px;">Edit shared files in <code>templates/common_content/</code> with the editor, or edit this
            template's copy in its <code>common/</code> folder and save it to the library. This template always publishes its own
            copies, so library changes reach it only when you update them here.</p>
            <div role="status" aria-live="polite" style="min-height:1.5em; margin-bottom:8px; color:${isError ? '#721c24' : '#155724'};">${escapeHtml(message)}</div>`;
        if (status.warning) html += `<div class="alert alert-warning py-2">${escapeHtml(status.warning)}</div>`;
        if (status.missing.length) {
            html += `<h6>Referenced but missing from this template</h6><table class="table table-sm"><thead><tr><th>File</th><th>Used by</th><th></th></tr></thead><tbody>`;
            for (const item of status.missing) {
                html += `<tr><td>common/${escapeHtml(item.path)}</td><td>${usedBy(item.used_by)}</td><td>${item.in_library
                    ? actionButton('Add to template', 'add', item)
                    : '<span style="color:#721c24;">Not in the library</span>'}</td></tr>`;
            }
            html += '</tbody></table>';
        }
        html += `<h6 style="display:flex; align-items:center; gap:8px;">This template's copies${updatable > 1
            ? ` <button type="button" class="btn btn-sm btn-outline-secondary" data-operation="update_all">Update all (${updatable})</button>` : ''}</h6>`;
        if (status.files.length) {
            html += '<table class="table table-sm"><thead><tr><th>File</th><th>Status</th><th>Used by</th><th>Reference</th><th></th></tr></thead><tbody>';
            for (const item of status.files) {
                const [label, color] = STATUS[item.status] || [item.status, 'inherit'];
                html += `<tr><td>common/${escapeHtml(item.path)}</td><td style="color:${color};">${escapeHtml(label)}</td>
                    <td>${usedBy(item.used_by)}</td><td>${referenceCell(item.reference)}</td><td>${copyActions[item.status]?.(item) || ''}</td></tr>`;
            }
            html += '</tbody></table>';
        } else {
            html += '<p><em>This template has no shared content copies.</em></p>';
        }
        html += '<h6>Available in the shared library</h6>';
        if (status.available.length) {
            html += '<table class="table table-sm"><thead><tr><th>File</th><th>Reference</th><th></th></tr></thead><tbody>';
            for (const item of status.available) {
                html += `<tr><td>${escapeHtml(item.path)}</td><td>${referenceCell(item.reference)}</td><td>${actionButton('Add to template', 'add', item)}</td></tr>`;
            }
            html += '</tbody></table>';
        } else {
            html += '<p><em>No other library files. Add files to <code>templates/common_content/</code> to share them.</em></p>';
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
            dialogMsg: '<div id="sharedContentPanel"><p>Loading shared content…</p></div>',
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
        use_library: (path) => `Replace this template's copy of common/${path} with the library version? Edits made in this template will be lost.`,
        save_to_library: (path, hadLibrary) => hadLibrary
            ? `Replace the library version of ${path} with this template's copy? Other templates that use it will show a library update to review before packaging.`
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
            render(result.status, result.message);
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

    document.addEventListener('click', async (event) => {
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

    window.HOASharedContent = {refresh, open};
})();
