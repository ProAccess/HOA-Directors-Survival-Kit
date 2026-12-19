<!-- Publish.php included -->
<?php
if (empty($_SESSION['author_catalog_csrf'])) {
    $_SESSION['author_catalog_csrf'] = bin2hex(random_bytes(32));
}
?>
<script>
    window.HOA_AUTHOR_CATALOG_CSRF = <?php echo json_encode($_SESSION['author_catalog_csrf']); ?>;
    window.HOA_COVER_FONT_URL = <?php echo json_encode($url_base . 'docs_factory/utilities/cover_font.php'); ?>;
    window.HOA_COVER_BUNDLED_FAMILIES = <?php echo json_encode(\HOAKit\CoverFonts::families()); ?>;
    window.HOA_COVER_SANDWICH_STYLE = <?php
        $coverStyleCatalog = json_decode(file_get_contents(__DIR__ . '/../docs_factory/gendocs/lua_filters/makeup_styles/markdown_styles.json'), true);
        echo json_encode($coverStyleCatalog['sandwich'] ?? null);
    ?>;
</script>
<script src="<?php echo $url_base; ?>js/author-publication.js?v=<?php echo (int)@filemtime(__DIR__ . '/../js/author-publication.js'); ?>"></script>
<script src="<?php echo $url_base; ?>js/shared-content.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/shared-content.js'); ?>"></script>
<script src="<?php echo $url_base; ?>js/form-definition-editor.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/form-definition-editor.js'); ?>"></script>
<script src="<?php echo $url_base; ?>js/template-settings-preview.js?v=<?php echo (int)filemtime(__DIR__ . '/../js/template-settings-preview.js'); ?>"></script>
<?php // The ?v= modification time makes browsers fetch these scripts again whenever they change. 
?>
<script src="<?php echo $url_base; ?>js/cover-editor.js?v=<?php echo (int)@filemtime(__DIR__ . '/../js/cover-editor.js'); ?>"></script>
<script src="<?php echo $url_base; ?>js/cover-editor-actions.js?v=<?php echo (int)@filemtime(__DIR__ . '/../js/cover-editor-actions.js'); ?>"></script>
<script src="<?php echo $url_base; ?>js/cover-pages.js?v=<?php echo (int)@filemtime(__DIR__ . '/../js/cover-pages.js'); ?>"></script>
<script>
    const publicationCoverEditor = new HOACoverEditor();
    const publicationCoverBackEditor = new HOACoverEditor();
    publicationCoverBackEditor.actions = HOACreateCoverEditorActions(publicationCoverBackEditor);
    // Each design's Save button is enabled only when there is something to save.
    publicationCoverEditor.onStateChanged = editor => updateCoverSaveButton(editor);
    publicationCoverBackEditor.onStateChanged = editor => updateCoverSaveButton(editor);

    // Set up authorModeChanged event listener for autofill button and author fields - use a single setup approach
    function setupPublishAuthorModeListener() {
        document.addEventListener('authorModeChanged', function(event) {
            const isAuthorMode = event.detail.isAuthorMode;
            console.log(`Author mode changed to: ${isAuthorMode ? 'Author' : 'Normal'} mode - will restore appropriate selections`);

            // Refresh validation map from mode-scoped storage to avoid carrying
            // stale valid/invalid entries between normal and author workflows.
            initializeValidationTracking();

            // 🔄 SMART RELOAD: Cache becomes invalid because author/normal modes may show different templates
            // Force reload to ensure we get the correct template set for the new mode
            console.log('🎭 Author mode change detected - invalidating cache for mode-specific reload');
            if (typeof forceReloadTemplates === 'function') {

                forceReloadTemplates().then(() => {
                    console.log(`Publications reloaded and ${isAuthorMode ? 'Author' : 'Normal'} mode selections restored`);
                }).catch(error => {
                    console.error('Error reloading publications after mode change:', error);
                });
            } else if (typeof loadPublicationsForPublishing === 'function') {
                // Fallback to original function if smart loading not available
                loadPublicationsForPublishing().then(() => {
                    console.log(`Publications reloaded and ${isAuthorMode ? 'Author' : 'Normal'} mode selections restored`);
                }).catch(error => {
                    console.error('Error reloading publications after mode change:', error);
                });
            }

            updateAuthorModeVisibility();

            // Footer system removed - using integrated table row instead
        });
    }

    // Track which cover assets actually exist before enabling downloads

    // Toggle verbose debugging in the console for cover downloads
    window.COVER_DOWNLOAD_DEBUG = (typeof window.COVER_DOWNLOAD_DEBUG === 'boolean') ? window.COVER_DOWNLOAD_DEBUG : false;

    function logCoverDebug(label, payload) {
        if (!window.COVER_DOWNLOAD_DEBUG) return;
        const stamp = new Date().toISOString();
        console.debug(`📘 CoverDownload [${stamp}] ${label}`, payload || '');
    }

    function getFormatLabel(fmt) {
        const match = publishFormats.find(f => f.value === fmt);
        return match ? match.text : fmt;
    }

    function setFormatLabel(row, fmt) {
        const labelEl = row ? row.querySelector('.format-dropdown-label') : null;
        if (labelEl) labelEl.textContent = getFormatLabel(fmt);
    }

    function getPublicationAvailableFormats(yamlData) {
        const formats = yamlData.available_formats ?? ['docx', 'pdf'];
        if (!Array.isArray(formats) || !formats.length ||
            formats.some(format => !['docx', 'html', 'pdf'].includes(format))) {
            throw new Error('Available downloads requires at least one supported download format: Word or PDF.');
        }
        const downloads = ['docx', 'pdf'].filter(format => formats.includes(format));
        if (!downloads.length) throw new Error('Select at least one download format: Word or PDF.');
        return downloads;
    }

    function getLegalOptimizationStorageKey(row) {
        const templateName = row.dataset.pubName;
        const entryPath = row.dataset.selectedMdFile;
        if (!templateName || !entryPath) {
            throw new Error('Cannot remember legal optimization without a selected publication.');
        }
        return `legalOptimization_${JSON.stringify([getCurrentModeForStorage(), templateName, normalizeValidationPath(entryPath)])}`;
    }

    function restoreLegalOptimizationPreference(row) {
        const optimization = row.querySelector('.legal-optimization-checkbox');
        if (!optimization) return;
        const saved = HOAWorkspaceStorage.getItem(getLegalOptimizationStorageKey(row));
        if (saved !== null && saved !== 'true' && saved !== 'false') {
            throw new Error('The saved legal optimization setting is invalid.');
        }
        optimization.checked = !optimization.disabled && saved !== 'false';
    }

    function applyPublicationAvailableFormats(row, yamlData) {
        if (yamlData.customize != null && typeof yamlData.customize !== 'boolean') {
            throw new Error('Customize must be checked or unchecked.');
        }
        row.dataset.customized = String(yamlData.customized !== false);
        row.dataset.customize = String(yamlData.customize !== false);
        row.dataset.allowAiEnhancement = String(yamlData.allow_ai_enhancement !== false);
        row.querySelector('.publication-render-controls')?.toggleAttribute('hidden', yamlData.customized === false);
        row.querySelector('.publication-fixed-downloads')?.toggleAttribute('hidden', yamlData.customized !== false);
        row.querySelector('.publication-fixed-readiness')?.toggleAttribute('hidden', yamlData.customized !== false);
        const optimization = row.querySelector('.legal-optimization-checkbox');
        if (optimization) {
            optimization.disabled = yamlData.customized === false || yamlData.customize === false || yamlData.allow_ai_enhancement === false;
            restoreLegalOptimizationPreference(row);
            optimization.closest('.author-mode-text').classList.toggle('publication-fixed-optimization',
                optimization.disabled);
        }
        const items = Array.from(row.querySelectorAll('.format-dropdown-menu [data-format]'));
        const formats = items.map(item => item.getAttribute('data-format'));
        items.forEach(item => {
            item.hidden = false;
            item.style.display = '';
        });
        const input = row.querySelector('.publish-format-select');
        if (!input) return;
        const preferred = input.dataset.userSelected === 'true' ? input.value :
            (yamlData.preferred_format || input.value);
        input.value = formats.includes(preferred) ? preferred : (formats[0] || input.value);
        input.dataset.previousFormat = input.value;
        setFormatLabel(row, input.value);
    }

    async function requestFixedPublicationReadiness(entryPath) {
        const data = new FormData();
        data.append('action', 'publicationDownloadFiles');
        data.append('operation', 'readiness');
        data.append('publicationEntryPath', entryPath);
        data.append('assn_ID', fields.assn_ID.value);
        data.append('forceAuthorMode', 'true');
        const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
            method: 'POST',
            body: data
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.message || 'Cannot verify fixed publication downloads.');
        return result;
    }

    async function refreshFixedPublicationActions(row) {
        const entry = row.dataset.selectedMdFile;
        const target = row.querySelector('.publication-fixed-downloads');
        if (!target) return;
        target.replaceChildren();
        const result = await requestFixedPublicationReadiness(entry);
        if (row.dataset.selectedMdFile !== entry || row.dataset.customized !== 'false') return;
        const message = row.querySelector('.publication-fixed-readiness');
        if (message) message.textContent = result.reason;
        const link = (label, format, download) => {
            const anchor = document.createElement('a');
            anchor.className = 'dialog-button';
            anchor.style.cssText = 'padding:4px; font-size:12px; box-sizing:border-box; flex:1; margin:0; text-align:center; text-decoration:none;';
            if (download) {
                const icon = document.createElement('i');
                icon.className = 'fas fa-file-arrow-down';
                icon.style.fontSize = '14px';
                anchor.append(icon, document.createTextNode(' ' + label));
            } else {
                anchor.textContent = '👁️ ' + label;
            }
            anchor.href = result.examples_url + encodeURIComponent(result.base_name + '.' + format);
            if (download) anchor.download = result.base_name + '.' + format;
            else {
                anchor.target = '_blank';
                anchor.rel = 'noopener';
            }
            target.append(anchor);
        };
        if (result.has_html) link('Preview HTML', 'html', false);
        if (result.available_formats.includes('pdf')) link('Preview PDF', 'pdf', false);
        result.available_formats.forEach(format => link('Download ' + (format === 'pdf' ? 'PDF' : 'Word'), format, true));
        return result;
    }

    async function refreshPublicationAvailableFormats(row, assn_ID) {
        const selectedPath = row.dataset.selectedMdFile;
        const yamlData = await loadYamlData(assn_ID, row.dataset.pubName, selectedPath, true);
        yamlData.allow_ai_enhancement = await resolvePublicationAiEnhancementAllowed(yamlData, selectedPath);
        if (row.dataset.selectedMdFile !== selectedPath) return;
        applyPublicationAvailableFormats(row, yamlData);
        await updatePreviewDownloadButtonStates(row.dataset.templateId);
        await updatePackagePublishButtonState(row.dataset.templateId);
    }

    function initFormatDropdownForRow(row) {
        if (!row) return;
        const hidden = row.querySelector('.publish-format-select');
        const labelEl = row.querySelector('.format-dropdown-label');
        const items = row.querySelectorAll('.format-dropdown-menu [data-format]:not([hidden])');
        if (!hidden || !labelEl || !items.length) return;

        // Dispose any existing tooltips then re-init for standard hover
        const initItemTooltips = () => {
            $(items).tooltip('dispose');
            $(items).tooltip({
                trigger: 'hover focus',
                container: 'body',
                placement: 'auto',
                boundary: 'window'
            });
        };
        initItemTooltips();

        const applySelection = (fmt, text, markUser = false) => {
            hidden.value = fmt;
            if (markUser) {
                hidden.dataset.userSelected = 'true';
            }
            labelEl.textContent = text || getFormatLabel(fmt);
            hidden.dispatchEvent(new Event('change', {
                bubbles: true
            }));
            if (typeof handleFormatChange === 'function') handleFormatChange(fmt, row);
        };

        items.forEach((item) => {
            item.addEventListener('click', (e) => {
                e.preventDefault();
                const fmt = item.getAttribute('data-format') || 'html';
                const text = (item.textContent || '').trim();
                applySelection(fmt, text, true);
                // Close dropdown after selection
                const toggle = row.querySelector('.format-dropdown-toggle');
                if (toggle) {
                    $(toggle).dropdown('toggle');
                }
            });
        });

        // Re-init tooltips when dropdown opens (ensures placement after layout)
        const toggleEl = row.querySelector('.format-dropdown-toggle');
        if (toggleEl) {
            $(toggleEl).on('shown.bs.dropdown', initItemTooltips);
        }

        // Seed initial label/value
        const current = hidden.value || 'html';
        const initialItem = Array.from(items).find(i => (i.getAttribute('data-format') || '') === current) || items[0];
        if (initialItem) {
            applySelection(initialItem.getAttribute('data-format') || 'html', (initialItem.textContent || '').trim(), false);
        }
    }

    function initFormatDropdowns() {
        document.querySelectorAll('#publish_publications_table tr[data-pub-name]').forEach(initFormatDropdownForRow);

        // Delegate click handling to ensure selection always updates
        document.addEventListener('click', (e) => {
            const item = e.target.closest('.format-dropdown-menu [data-format]');
            if (!item) return;
            e.preventDefault();
            const row = item.closest('tr[data-pub-name]');
            if (!row) return;
            const hidden = row.querySelector('.publish-format-select');
            const labelEl = row.querySelector('.format-dropdown-label');
            if (!hidden || !labelEl) return;
            const fmt = item.getAttribute('data-format') || 'html';
            const text = (item.textContent || '').trim();
            hidden.value = fmt;
            hidden.dataset.userSelected = 'true';
            labelEl.textContent = text || getFormatLabel(fmt);
            hidden.dispatchEvent(new Event('change', {
                bubbles: true
            }));
            const toggle = row.querySelector('.format-dropdown-toggle');
            if (toggle) {
                $(toggle).dropdown('hide');
            }
        }, {
            capture: true
        });

        // One-time delegated tooltip handler to ensure tooltips show on hover
        if (!window.__formatTooltipDelegated) {
            window.__formatTooltipDelegated = true;
            $(document)
                .off('.formatTips')
                .on('mouseenter.formatTips', '.format-dropdown-menu [data-toggle="tooltip"]', function() {
                    $(this).tooltip('dispose');
                    $(this).tooltip({
                        trigger: 'manual',
                        container: 'body',
                        placement: 'auto',
                        boundary: 'window'
                    }).tooltip('show');
                })
                .on('mouseleave.formatTips', '.format-dropdown-menu [data-toggle="tooltip"]', function() {
                    $(this).tooltip('hide');
                });
        }
    }

    function canonicalCoverAssetKey(url) {
        if (!url) return '';
        try {
            // normalizeCoverAssetUrl() may add proper encoding and served-path normalization
            const normalized = normalizeCoverAssetUrl(url) || url;
            return new URL(normalized, window.location.origin).toString();
        } catch (_e) {
            return String(url).replace(/\s/g, '%20');
        }
    }

    function rememberCoverAssetExistence(url, exists) {
        if (!url) return;
        publicationCoverEditor.assetExistenceCache.set(canonicalCoverAssetKey(url), !!exists);
    }

    function cachedCoverAssetExists(url) {
        if (!url) return false;
        const key = canonicalCoverAssetKey(url);
        return publicationCoverEditor.assetExistenceCache.has(key) ? publicationCoverEditor.assetExistenceCache.get(key) : false;
    }

    function expectedMimeForUrl(url) {
        const stripQuery = (s) => (s || '').split('#')[0].split('?')[0].toLowerCase();
        const probe = (s) => {
            if (s.endsWith('.png')) return 'image/png';
            if (s.endsWith('.jpg') || s.endsWith('.jpeg')) return 'image/jpeg';
            if (s.endsWith('.svg')) return 'image/svg+xml';
            if (s.endsWith('.pdf')) return 'application/pdf';
            return '';
        };
        const direct = probe(stripQuery(url || ''));
        if (direct) return direct;
        try {
            const u = new URL(url, window.location.origin);
            const qPath = stripQuery(u.searchParams.get('path') || '');
            const qp = probe(qPath);
            if (qp) return qp;
        } catch (_e) {}
        return '';
    }

    // Map a cover URL to a path relative to the current mode's file root, or '' when it is outside that root.
    function coverAssetModeRelativePath(url) {
        if (!url) return '';
        try {
            const ctx = getCoverRuntimeContext();
            if (!ctx.fileUserId) return '';
            const parsed = new URL(url, window.location.origin);
            if (parsed.origin !== window.location.origin) return '';
            const isFileUtils = /file_functions\.php$/i.test(parsed.pathname || '');
            let path = isFileUtils ? (parsed.searchParams.get('path') || '') : (parsed.pathname || '');
            for (let i = 0; i < 3; i++) {
                const decoded = decodeURIComponent(path);
                if (decoded === path) break;
                path = decoded;
            }
            const rooted = path.match(/(?:^|\/)docs_factory\/(authorfiles|userfiles)\/([^/]+)\/(templates|documents)\/(.+)$/i);
            let rel = '';
            if (rooted) {
                const expectedRoot = ctx.isAuthorMode ? 'authorfiles' : 'userfiles';
                const expectedArea = ctx.isAuthorMode ? 'templates' : 'documents';
                if (rooted[1].toLowerCase() !== expectedRoot || rooted[3].toLowerCase() !== expectedArea || rooted[2] !== ctx.fileUserId) return '';
                rel = rooted[4];
            } else if (isFileUtils && !/(?:^|\/)(?:docs_factory|authorfiles|userfiles)\//i.test(path)) {
                rel = path.replace(/^\/+/, '');
            }
            if (!rel || rel.split('/').some(part => !part || part === '.' || part === '..' || part.includes('\\'))) return '';
            return rel;
        } catch (_e) {
            return '';
        }
    }

    async function verifyCoverAsset(url) {
        if (!url) return false;
        const cacheKey = canonicalCoverAssetKey(url);
        if (publicationCoverEditor.assetExistenceCache.has(cacheKey)) return publicationCoverEditor.assetExistenceCache.get(cacheKey);
        const probeUrl = toCoverDownloadUrl(url);
        let ok = false;
        // Ask the server first so a missing optional sibling (e.g. PNG when JPEG was exported) is not a browser 404.
        const modeRelativePath = coverAssetModeRelativePath(probeUrl);
        if (modeRelativePath) {
            try {
                const ctx = getCoverRuntimeContext();
                const checkFormData = new FormData();
                checkFormData.append('action', 'checkFileExists');
                checkFormData.append('assn_ID', ctx.fileUserId);
                checkFormData.append('filePathRelative', modeRelativePath);
                appendExplicitModeFlags(checkFormData, ctx.isAuthorMode);
                const checkResponse = await hoaFetch(FILE_UTILS_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: checkFormData
                });
                const checkResult = checkResponse.ok ? await checkResponse.json() : null;
                if (checkResult && checkResult.success === true) {
                    ok = !!checkResult.exists;
                    logCoverDebug('verifyCoverAsset server check', {
                        url,
                        probeUrl,
                        modeRelativePath,
                        ok
                    });
                    rememberCoverAssetExistence(url, ok);
                    if (probeUrl !== url) rememberCoverAssetExistence(probeUrl, ok);
                    updateCoverDownloadButtons();
                    return ok;
                }
            } catch (_e) {}
        }
        const expect = expectedMimeForUrl(probeUrl);
        const isFileUtils = /file_functions\.php\?action=getFile/i.test(probeUrl);
        let status = null;
        let contentType = '';
        const mimeMatches = (resp) => {
            if (!resp) return false;
            const ct = (resp.headers?.get('content-type') || '').toLowerCase();
            if (isFileUtils) {
                // For file_utils, accept if not HTML/JSON error; content-type often generic/absent
                if (ct.includes('text/html') || ct.includes('application/json')) return false;
                return !!resp.ok;
            }
            // For direct authorfiles/userfiles, allow as long as not HTML/JSON and status is ok
            if (ct.includes('text/html') || ct.includes('application/json')) return false;
            if (!expect) return !!resp.ok;
            if (ct && ct.includes(expect)) return true;
            // If content-type missing/mismatched but status ok, accept to avoid false negatives on static files
            return !!resp.ok;
        };
        try {
            logCoverDebug('verifyCoverAsset start', {
                url,
                probeUrl
            });
            if (isFileUtils) {
                const alt = await hoaFetch(probeUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Range: 'bytes=0-0'
                    }
                });
                status = alt?.status ?? null;
                contentType = alt?.headers?.get('content-type') || '';
                ok = !!alt?.ok && mimeMatches(alt);
                if (!ok && alt?.ok && !expect) {
                    // If server omits content-type but returned 200, accept
                    ok = true;
                }
                if (!ok) {
                    const resp = await hoaFetch(probeUrl, {
                        method: 'HEAD',
                        credentials: 'same-origin'
                    });
                    status = resp?.status ?? null;
                    contentType = resp?.headers?.get('content-type') || '';
                    ok = !!resp?.ok && mimeMatches(resp);
                }
            } else {
                const resp = await hoaFetch(probeUrl, {
                    method: 'HEAD',
                    credentials: 'same-origin'
                });
                status = resp?.status ?? null;
                contentType = resp?.headers?.get('content-type') || '';
                ok = !!resp?.ok && mimeMatches(resp);
                if (!ok && resp?.status === 405) {
                    const alt = await hoaFetch(probeUrl, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            Range: 'bytes=0-0'
                        }
                    });
                    status = alt?.status ?? null;
                    contentType = alt?.headers?.get('content-type') || '';
                    ok = !!alt?.ok && mimeMatches(alt);
                }
            }
            logCoverDebug('verifyCoverAsset result', {
                url,
                probeUrl,
                ok,
                status,
                expect,
                contentType
            });
        } catch (_err) {
            ok = false;
        }
        rememberCoverAssetExistence(url, ok);
        if (probeUrl && probeUrl !== url) {
            rememberCoverAssetExistence(probeUrl, ok);
        }
        updateCoverDownloadButtons();
        return ok;
    }

    async function validateCoverDownloadSources() {
        const {
            svg,
            pdf,
            png,
            jpg
        } = getCoverDownloadSources();
        const urls = [svg, pdf, png, jpg].filter(Boolean);
        logCoverDebug('validateCoverDownloadSources', {
            svg,
            pdf,
            png,
            jpg,
            urls
        });
        if (!urls.length) return;
        await Promise.all(urls.map((url) => verifyCoverAsset(url)));
    }

    function setCoverDownloadButtonState(btn, hasFile) {
        if (!btn) return;
        btn.disabled = !hasFile;
        btn.style.opacity = hasFile ? '1' : '0.55';
        btn.style.cursor = hasFile ? 'pointer' : 'not-allowed';
    }

    function isDocCoverUrl(url) {
        if (!url) return false;
        try {
            const u = new URL(url, window.location.origin);
            const pathLow = (u.pathname || '').toLowerCase();
            const qPathLow = (u.searchParams.get('path') || '').toLowerCase();
            const hitCoverPath = pathLow.includes('/cover/') && (pathLow.includes('authorfiles/') || pathLow.includes('userfiles/'));
            const hitCoverQuery = qPathLow.includes('/cover/');
            const hitImagesMdPath = pathLow.includes('/images-md/') && (pathLow.includes('authorfiles/') || pathLow.includes('userfiles/'));
            const hitImagesMdQuery = qPathLow.includes('/images-md/');
            return hitCoverPath || hitCoverQuery || hitImagesMdPath || hitImagesMdQuery;
        } catch (_err) {
            return false;
        }
    }

    function resolveDocumentCoverAssetUrl(rawUrl) {
        if (!rawUrl || getCurrentModeForStorage() === 'author') return rawUrl;
        const url = new URL(rawUrl, window.location.origin);
        let path = url.searchParams.get('path') || url.pathname;
        for (let i = 0; i < 3; i++) {
            const decoded = decodeURIComponent(path);
            if (decoded === path) break;
            path = decoded;
        }
        const match = path.match(/(?:^|\/)(?:docs_factory\/)?(?:authorfiles|userfiles)\/[^/]+\/(?:templates|documents)\/.+?\/(cover|images-md)\/(.+)$/i);
        if (!match) return rawUrl;
        const selection = getLastPublicationSelection();
        const selectedFile = selection?.selectedMdFile || '';
        const folder = selectedFile.slice(0, selectedFile.lastIndexOf('/'));
        const assnId = getCoverRuntimeContext().fileUserId;
        const parts = [...folder.split('/'), match[1], ...match[2].split('/')];
        if (!assnId || !folder || parts.some(part => !part || part === '.' || part === '..' || part.includes('\\'))) {
            throw new Error('Cannot resolve the cover asset in the current document.');
        }
        return `${window.location.origin}/docs_factory/userfiles/${encodeURIComponent(assnId)}/documents/${parts.map(encodeURIComponent).join('/')}`;
    }

    function normalizeCoverAssetUrl(u) {
        if (!u) return '';
        u = resolveDocumentCoverAssetUrl(u);
        try {
            const parsed = new URL(u, window.location.origin);
            const path = parsed.pathname || '';
            // Keep author template paths as-is
            if (path.includes('/authorfiles/')) {
                return parsed.toString();
            }
            // For normal mode, auto-correct legacy/malformed userfiles URLs missing /documents/
            if (path.includes('/userfiles/')) {
                const fixedPath = path.replace(
                    /\/docs_factory\/userfiles\/([^/]+)\/(?!documents\/)(.+)$/i,
                    '/docs_factory/userfiles/$1/documents/$2'
                );
                if (fixedPath !== path) {
                    parsed.pathname = fixedPath;
                }
                return parsed.toString();
            }
            // Absolute filesystem path pointing into docs_factory author/user files: strip to relative
            const absMatch = path.match(/docs_factory\/(authorfiles|userfiles)\/.+/i);
            if (absMatch && absMatch[0]) {
                const rel = absMatch[0];
                const served = toServedCoverUrl(rel) || `${window.location.origin}/${rel}`;
                return served;
            }
            // file_utils wrapping authorfiles/userfiles: unwrap to direct docs_factory path
            if (path.includes('file_functions.php')) {
                const p = parsed.searchParams.get('path') || '';
                if (/authorfiles\//i.test(p) || /userfiles\//i.test(p)) {
                    return `${window.location.origin}/docs_factory/${p.replace(/^\/?/, '')}`;
                }
            }
        } catch (_e) {}
        // Relative doc cover path: convert to direct author/user files URL to avoid file_utils 404
        if (/\bcover\//i.test(u) && !/authorfiles\//i.test(u) && !/userfiles\//i.test(u)) {
            const ctx = getCoverRuntimeContext();
            const userId = ctx.fileUserId;
            const base = ctx.isAuthorMode ? 'authorfiles' : 'userfiles';
            if (userId) {
                const rel = u.replace(/^\/+/, '');
                if (ctx.isAuthorMode) {
                    return `${window.location.origin}/docs_factory/${base}/${userId}/${rel}`;
                }
                return `${window.location.origin}/docs_factory/${base}/${userId}/documents/${rel}`;
            }
        }
        return toServedCoverUrl(u) || u;
    }

    function toCoverDownloadUrl(u) {
        return normalizeCoverAssetUrl(u) || u;
    }

    async function refreshCoverAssetsFromFolder() {
        publicationCoverEditor.state.coverAssetsChecked = false;
        try {
            const editorState = publicationCoverEditor.state;
            const editorRoot = publicationCoverEditor.root;
            const sel = getLastPublicationSelection();
            if (!sel || !sel.publicationName) return;
            const ctx = getCoverRuntimeContext();
            const assnId = ctx.fileUserId;
            if (!assnId) return;
            const relCoverPath = ctx.isAuthorMode ?
                `templates/${sel.publicationName}/cover/` :
                `${sel.publicationName}/cover/`;
            if (window?.HOA_CONFIG?.debug) {
                console.debug('refreshCoverAssetsFromFolder context', {
                    publication: sel.publicationName,
                    coverContext: ctx,
                    assnId,
                    relCoverPath
                });
            }
            const fd = new FormData();
            fd.append('action', 'getFileList');
            fd.append('assn_ID', assnId);
            fd.append('pathFile', relCoverPath);
            appendExplicitModeFlags(fd, ctx.isAuthorMode);
            const resp = await hoaFetch(FILE_UTILS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            });
            if (!resp.ok) throw new Error(`Cannot check saved cover files (HTTP ${resp.status}).`);
            const data = await resp.json();
            if (publicationCoverEditor.state !== editorState || publicationCoverEditor.root !== editorRoot) return;
            if (!Array.isArray(data.files) && data.error !== 'Directory does not exist.') {
                throw new Error(data.error || data.message || 'Cannot check saved cover files.');
            }
            const files = data.files || [];
            // Reset cached existence and known URLs before re-seeding from folder
            publicationCoverEditor.assetExistenceCache.clear();
            publicationCoverEditor.state.savedSvgUrl = '';
            publicationCoverEditor.state.savedSvgPath = '';
            publicationCoverEditor.state.outputPdf = '';
            publicationCoverEditor.state.outputPdfPath = '';
            publicationCoverEditor.state.outputRasterUrl = '';
            publicationCoverEditor.state.outputRasterPngUrl = '';
            publicationCoverEditor.state.outputRasterJpgUrl = '';

            const base = `${window.location.origin}/docs_factory/${ctx.isAuthorMode ? 'authorfiles' : 'userfiles'}/${encodeURIComponent(assnId)}/${ctx.isAuthorMode ? '' : 'documents/'}${relCoverPath.split('/').map(encodeURIComponent).join('/')}`;
            const selectedStem = coverFileNameFromUrl(publicationCoverEditor.currentTemplate).replace(/\.[^.]+$/, '').toLowerCase();
            let pngUrlFound = '';
            let jpgUrlFound = '';
            files.forEach((f) => {
                const name = f.name || '';
                const lower = name.toLowerCase();
                const url = base + encodeURIComponent(name);
                rememberCoverAssetExistence(url, true);
                if (lower.replace(/\.[^.]+$/, '') !== selectedStem) return;
                if (lower.endsWith('.svg')) {
                    if (!publicationCoverEditor.state.savedSvgUrl) publicationCoverEditor.state.savedSvgUrl = url;
                    rememberCoverAssetExistence(url, true);
                }
                if (lower.endsWith('.png')) {
                    if (!pngUrlFound) pngUrlFound = url;
                    rememberCoverAssetExistence(url, true);
                }
                if (lower.endsWith('.pdf')) {
                    if (!publicationCoverEditor.state.outputPdf) publicationCoverEditor.state.outputPdf = url;
                    rememberCoverAssetExistence(url, true);
                }
                if (lower.endsWith('.jpg') || lower.endsWith('.jpeg')) {
                    if (!jpgUrlFound) jpgUrlFound = url;
                    rememberCoverAssetExistence(url, true);
                }
            });
            if (pngUrlFound) {
                publicationCoverEditor.state.outputRasterPngUrl = pngUrlFound;
                if (!publicationCoverEditor.state.outputRasterUrl) publicationCoverEditor.state.outputRasterUrl = pngUrlFound;
            }
            if (jpgUrlFound) {
                publicationCoverEditor.state.outputRasterJpgUrl = jpgUrlFound;
                if (!publicationCoverEditor.state.outputRasterUrl) publicationCoverEditor.state.outputRasterUrl = jpgUrlFound;
            }
            publicationCoverEditor.state.coverAssetsChecked = true;
            publicationCoverEditor.state.savedOutputsMissing =
                !publicationCoverEditor.state.savedSvgUrl || !publicationCoverEditor.state.outputPdf;
            // If folder truly empty, ensure download buttons disable by leaving URLs empty
            updateCoverDownloadButtons(false);
        } catch (error) {
            console.error('Cannot check saved cover files:', error);
        }
    }

    function getCoverDownloadSources() {
        // Prefer served URLs; fall back to file system paths only if no URL exists
        const rawSvg = publicationCoverEditor.state.savedSvgUrl || publicationCoverEditor.state.savedSvgPath || '';
        const rawPdf = publicationCoverEditor.state.outputPdf || publicationCoverEditor.state.outputPdfPath || '';

        // Collect raster candidates so PNG and JPG can coexist
        const rasterCandidates = [];
        if (publicationCoverEditor.state.outputRasterUrl) rasterCandidates.push(publicationCoverEditor.state.outputRasterUrl);
        if (publicationCoverEditor.state.outputRasterPngUrl) rasterCandidates.push(publicationCoverEditor.state.outputRasterPngUrl);
        if (publicationCoverEditor.state.outputRasterJpgUrl) rasterCandidates.push(publicationCoverEditor.state.outputRasterJpgUrl);
        if (fullYamlObjectForModal?.cover?.output_png) rasterCandidates.push(fullYamlObjectForModal.cover.output_png);
        if (fullYamlObjectForModal?.cover?.output_jpg) rasterCandidates.push(fullYamlObjectForModal.cover.output_jpg);
        if (fullYamlObjectForModal?.cover?.output_jpeg) rasterCandidates.push(fullYamlObjectForModal.cover.output_jpeg);

        logCoverDebug('getCoverDownloadSources raw', {
            rawSvg,
            rawPdf,
            rasterCandidates
        });

        const svg = rawSvg ? normalizeCoverAssetUrl(rawSvg) : '';
        let pdf = rawPdf ? normalizeCoverAssetUrl(rawPdf) : '';

        const deriveSibling = (src, ext) => {
            if (!src) return '';
            try {
                const u = new URL(src, window.location.origin);
                const nextPath = (u.pathname || '').replace(/\.svg$/i, `.${ext}`);
                if (nextPath && nextPath !== u.pathname) {
                    u.pathname = nextPath;
                    return u.toString();
                }
            } catch (_e) {}
            return src.replace(/\.svg(\?|$)/i, `.${ext}$1`);
        };

        const guessExt = (url) => {
            if (!url) return '';
            const stripQuery = (s) => (s || '').split('#')[0].split('?')[0].toLowerCase();
            const direct = stripQuery(url);
            if (direct.endsWith('.png')) return 'png';
            if (direct.endsWith('.jpg') || direct.endsWith('.jpeg')) return 'jpg';
            try {
                const u = new URL(url, window.location.origin);
                const qPath = u.searchParams.get('path') || '';
                const qLower = stripQuery(qPath);
                if (qLower.endsWith('.png')) return 'png';
                if (qLower.endsWith('.jpg') || qLower.endsWith('.jpeg')) return 'jpg';
            } catch (_e) {}
            return '';
        };

        let png = '';
        let jpg = '';
        const rasterList = rasterCandidates.filter(Boolean).map(normalizeCoverAssetUrl).filter(isDocCoverUrl);
        rasterList.forEach((r) => {
            const ext = guessExt(r);
            if (ext === 'png' && !png) png = r;
            if ((ext === 'jpg') && !jpg) jpg = r;
        });

        // Keep all download types aligned to the same cover basename as the selected SVG.
        if (svg) {
            const siblingPdf = deriveSibling(svg, 'pdf');
            const siblingPng = deriveSibling(svg, 'png');
            const siblingJpg = deriveSibling(svg, 'jpg');
            if (isDocCoverUrl(siblingPdf)) pdf = siblingPdf;
            if (!png && isDocCoverUrl(siblingPng)) png = siblingPng;
            if (!jpg && isDocCoverUrl(siblingJpg)) jpg = siblingJpg;
        }
        logCoverDebug('getCoverDownloadSources served', {
            svg,
            pdf,
            png,
            jpg
        });
        return {
            svg,
            pdf,
            png,
            jpg
        };
    }

    function updateCoverDownloadButtons(allowRefresh = true) {
        const {
            svg,
            pdf,
            png,
            jpg
        } = getCoverDownloadSources();

        // Enable only if we have a doc-cover URL AND we know the asset exists (cache is seeded during folder refresh)
        const hasLocal = (url) => {
            if (!url) return false;
            const inScope = isDocCoverUrl(url) || /\/(authorfiles|userfiles)\/[^/]+\/(cover|images-md)\//i.test(url);
            if (!inScope) return false;
            const key = canonicalCoverAssetKey(url);
            return publicationCoverEditor.assetExistenceCache.has(key) ? !!publicationCoverEditor.assetExistenceCache.get(key) : false;
        };

        const pdfExists = hasLocal(pdf);
        const svgExists = hasLocal(svg);
        const jpgExists = hasLocal(jpg);
        const pngExists = hasLocal(png);

        setCoverDownloadButtonState(publicationCoverEditor.element('coverDownloadPdfBtn'), pdfExists);
        setCoverDownloadButtonState(publicationCoverEditor.element('coverDownloadSvgBtn'), svgExists);
        setCoverDownloadButtonState(publicationCoverEditor.element('coverDownloadJpgBtn'), jpgExists);
        setCoverDownloadButtonState(publicationCoverEditor.element('coverDownloadPngBtn'), pngExists);

        // If any expected formats are missing, trigger a single folder refresh to pick up files present on disk.
        // After one refresh attempt, stop retrying so missing assets (e.g., deleted test files) don't create an infinite loop.
        if (allowRefresh && !(pdfExists && svgExists && (pngExists || jpgExists))) {
            if (!updateCoverDownloadButtons._refreshing && !updateCoverDownloadButtons._refreshedOnce) {
                updateCoverDownloadButtons._refreshing = true;
                updateCoverDownloadButtons._refreshedOnce = true;
                refreshCoverAssetsFromFolder().finally(() => {
                    updateCoverDownloadButtons._refreshing = false;
                    // Re-run once after refresh, but skip further refresh attempts
                    updateCoverDownloadButtons(false);
                });
            }
        }

        logCoverDebug('updateCoverDownloadButtons', {
            svg,
            pdf,
            png,
            jpg,
            pdfExists,
            svgExists,
            jpgExists,
            pngExists
        });
    }

    async function downloadCoverAsset(kind) {
        const srcs = getCoverDownloadSources();
        const url = srcs[kind] || '';
        const downloadUrl = toCoverDownloadUrl(url);
        logCoverDebug('downloadCoverAsset start', {
            kind,
            url,
            downloadUrl,
            srcs
        });
        if (!url) return;
        // Block raster downloads unless they point to a document cover and are verified present
        if ((kind === 'png' || kind === 'jpg') && !isDocCoverUrl(url)) return;
        if (!(cachedCoverAssetExists(downloadUrl) ? cachedCoverAssetExists(downloadUrl) : await verifyCoverAsset(url))) return;
        const defaultName = {
            pdf: 'cover.pdf',
            svg: 'cover.svg',
            jpg: 'cover.jpg',
            png: 'cover.png'
        } [kind];
        const name = (publicationCoverEditor.state.lastPreviewName || '').replace(/\.(png|jpg|jpeg|svg|pdf)$/i, '') || 'cover';
        const filename = name + '.' + kind;

        // Download a display-safe SVG copy with relative image hrefs resolved to absolute URLs.
        if (kind === 'svg') {
            try {
                const resp = await hoaFetch(downloadUrl, {
                    method: 'GET',
                    credentials: 'same-origin'
                });
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                const sourceText = await resp.text();
                const resolvedText = sourceText.replace(/(xlink:href|href)="(\.\.\/images-md\/[^"]+)"/gi, (_m, attr, rel) => {
                    try {
                        const abs = new URL(rel, downloadUrl).toString();
                        return `${attr}="${abs}"`;
                    } catch (_e) {
                        return `${attr}="${rel}"`;
                    }
                });
                const blob = new Blob([resolvedText], {
                    type: 'image/svg+xml'
                });
                const objectUrl = URL.createObjectURL(blob);
                downloadFile(objectUrl, filename || defaultName);
                URL.revokeObjectURL(objectUrl);
                return;
            } catch (svgErr) {
                console.warn('SVG safe-download transform failed, falling back to secure download', svgErr);
            }
        }

        try {
            await downloadFileSecurely(downloadUrl, filename || defaultName);
        } catch (err) {
            console.warn('downloadFileSecurely failed, falling back to direct download', err);
            downloadFile(downloadUrl, filename || defaultName);
        }
    }

    // Set up the event listener when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', setupPublishAuthorModeListener);
    } else {
        setupPublishAuthorModeListener();
    }

    // On dialog open, rescan cover folder so download buttons mirror actual files
    document.addEventListener('coverDialogOpened', () => {
        refreshCoverAssetsFromFolder();
    });
</script>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Publish Documents</title>
    <script src="https://cdn.jsdelivr.net/npm/js-yaml@4.1.0/dist/js-yaml.min.js"></script>
    <style>
        #publish_publications_table .publication-fixed-optimization {
            display: none !important;
        }

        .tooltip.publication-properties-tooltip {
            z-index: 3001;
        }

        .format-dropdown-menu .dropdown-item {
            font-size: 15px;
        }

        body.normal-mode .format-dropdown-toggle:hover,
        body.normal-mode .format-dropdown-toggle:focus,
        body.normal-mode .format-dropdown-toggle:active,
        body.normal-mode .format-dropdown-toggle.show {
            background-color: <?php echo $color_dark_norm; ?> !important;
            color: #fff !important;
            border-color: <?php echo $color_dark_norm; ?> !important;
        }

        body.author-mode .format-dropdown-toggle:hover,
        body.author-mode .format-dropdown-toggle:focus,
        body.author-mode .format-dropdown-toggle:active,
        body.author-mode .format-dropdown-toggle.show {
            background-color: <?php echo $color_dark_dev; ?> !important;
            color: #fff !important;
            border-color: <?php echo $color_dark_dev; ?> !important;
        }

        .yaml-input {
            float: left;
            width: 100%;
            box-sizing: border-box;
            /* Important for padding and border calculations */
            padding: 0px 5px 5px 5px;
            margin-bottom: 5px;
            font-size: 16px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        .yaml-checkbox-input {
            padding: 0px 5px 5px 5px;
            margin-bottom: 5px;
            font-size: 16px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        .yaml-label {
            font-weight: bold;
            font-size: 12px;
            color: #333;
            margin: 5px 0px 3px 0px;
            line-height: 1em;
            display: block;
        }

        #yamlEditorControlsContainer {
            /* Preserve original inline styles that are constant */
            background-color: #f8f8f8;
            border: 1px solid #ddd;
            border-radius: 5px;
            width: 100%;
            box-sizing: border-box;
            /* Important for padding and border calculations */
            padding-left: 10px;
            padding-right: 10px;

            /* Animation properties */
            max-height: 0;
            opacity: 0;
            overflow: hidden;
            /* Set initial padding and margin to 0 if they should animate from 0 */
            padding-top: 0;
            padding-bottom: 0;
            margin-top: 0;
            /* This will animate from 0 to 15px */
            /* margin-bottom: 0; /* If you want to animate margin-bottom */

            transition: max-height 0.4s ease-out,
                opacity 0.3s ease-out,
                padding-top 0.4s ease-out,
                padding-bottom 0.4s ease-out,
                margin-top 0.4s ease-out;
            /* Add margin-bottom to transition if used */
        }

        #yamlEditorControlsContainer.yaml-form-visible {
            max-height: 800px;
            /* Increased to accommodate all author fields and section controls */
            opacity: 1;
            /* Restore original padding and margin */
            padding-top: 10px;
            padding-bottom: 10px;
            margin-top: 20px;
            /* margin-bottom: 10px; /* Example if you had a bottom margin */
        }

        .publish-format-select {
            width: 90%;
            margin-top: 8px;
            box-sizing: border-box;
            font-size: 14px;
            border: 1px solid #ccc;
            border-radius: 4px;
        }

        /* Make the separator field editable like a combobox */
        #sectionHdgSep {
            background-color: white;
        }

        /* Unified checkbox styling - applies to all YAML checkboxes */
        .publication-render-controls[hidden],
        .publication-fixed-downloads[hidden] {
            display: none !important;
        }

        .yaml-checkbox-enhanced {
            border: 2px solid #666 !important;
            outline: 1px solid #333;
            border-radius: 2px;
            background-color: white !important;
        }

        /* Standard disabled state for most checkboxes */
        .yaml-checkbox-enhanced:disabled {
            border: 2px solid #444 !important;
            outline: 1px solid #222;
            background-color: #f0f0f0;
            opacity: 0.7;
        }

        /* Master control override - never appears disabled */
        .yaml-checkbox-enhanced.master-control:disabled {
            border: 2px solid #666 !important;
            outline: 1px solid #333;
            background-color: white !important;
            opacity: 1 !important;
        }

        /* Theme-aware publication table row borders */
        .normal-mode #publish_publications_table tbody tr {
            border-bottom-color: <?php echo $color_dark_norm; ?> !important;
        }

        .author-mode #publish_publications_table tbody tr {
            border-bottom-color: <?php echo $color_dark_dev; ?> !important;
        }

        /* Button text visibility based on mode */
        .normal-mode .author-mode-text {
            display: none;
        }

        .author-mode .normal-mode-text {
            display: none;
        }

        /* Default to normal mode if no class is present */
        body:not(.author-mode):not(.normal-mode) .author-mode-text {
            display: none;
        }

        /* Template row layout styles */
        #publish_publications_table .template-row-container {
            display: flex;
            flex-direction: column;
            width: 100%;
        }

        #publish_publications_table .template-row-main {
            display: flex;
            flex-direction: row;
            width: 100%;
            gap: 15px;
        }

        #publish_publications_table .template-info-area {
            flex: 1;
            min-width: 0;
            /* Allow flex child to shrink */
        }

        #publish_publications_table .template-buttons-area {
            width: 200px;
            flex-shrink: 0;
        }

        #publish_publications_table .template-status-area {
            width: 100%;
            margin-top: 10px;
            font-size: 13px;
            color: #666;
            min-height: 0px;
            border-top: 1px solid #e0e0e0;
            padding-top: 5px;
            display: none;
            /* Hidden by default */
            animation: fadeIn 0.3s ease-in;
        }

        #publish_publications_table .template-status-area:empty {
            display: none !important;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(-5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }

        }

        details {
            display: block !important;
            width: 100% !important;
            max-width: 100% !important;
            font-size: 14px;
            margin-top: 10px;
            padding: 10px;
            background-color: #f9f9f9;
            border: 1px solid #ddd;
            border-radius: 4px;
            box-sizing: border-box !important;
            overflow: hidden !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
            white-space: normal !important;
        }

        summary {
            width: 100% !important;
            max-width: 100% !important;
            cursor: pointer;
            font-weight: bold;
            color: #333;
            margin-bottom: 5px;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
            white-space: normal !important;
        }

        details[open] {
            overflow: visible !important;
        }

        details pre {
            white-space: pre-wrap !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
            word-break: break-all !important;
            /* Force breaking of long words */
            overflow-x: hidden !important;
            /* Hide horizontal overflow */
            max-width: 100% !important;
            width: 100% !important;
            background-color: #f0f0f0;
            padding: 10px;
            border-radius: 3px;
            font-size: 12px;
            line-height: 1.4;
            margin: 5px 0;
            box-sizing: border-box !important;
        }

        /* Enhanced error message container */
        .error,
        #publish_pubGenErrMsg {
            color: red;
            display: block !important;
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
            word-break: break-word !important;
            /* Force breaking of long words */
            white-space: normal !important;
            overflow: hidden !important;
        }

        /* Force container to respect boundaries */
        #publish_pubGenErrMsg * {
            max-width: 100% !important;
            box-sizing: border-box !important;
            word-wrap: break-word !important;
            overflow-wrap: break-word !important;
        }

        /* Style for the parent container to prevent overall overflow */
        /*         .error {
            max-width: 100%;
            box-sizing: border-box;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
  */
    </style>
</head>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js"></script>
<script>
    console.log('🔧 Publish.php script starting to load...');
    if (window.pdfjsLib) {
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }

    // Load configuration from PHP
    const {
        scheduleAccentCoverReapply,
        applyAccentToActiveCover,
        updateCoverTemplatePreview,
        handleCoverEditorKeydown,
        resetCoverHistory,
        ensureCoverHistoryInitialized,
        captureCoverState,
        pushCoverHistory,
        restoreCoverState,
        undoCoverChange,
        redoCoverChange,
        attachCoverUndoListeners,
        extractOverlayElements,
        ensureCoverDragListeners,
        normalizeHexColor,
        cssColorToHex,
        colorBrightness,
        isNeutralHex,
        colorInPalette,
        closestPaletteByBrightness,
        maybeApplyAccentPaletteToElements,
        evaluateCoverExpression,
        applyCoverTextFromDialog,
        coverElementsForTemplate,
        prepareRuntimeCoverPatches,
        prepareReusableCoverPatches,
        renderCoverColorSwatches,
        selectCoverColorSwatch,
        handleCoverColorInputChange,
        syncCoverHexField,
        handleCoverHexInputChange,
        setCoverColorMode,
        updateCoverColorModeUI,
        clearCoverSelection,
        handleCoverBackgroundClick,
        loadCoverTemplateBackground,
        renderCoverTemplateCardPreview,
        renderCoverHandles,
        renderCoverHandlesAtOrigin,
        renderCoverElementSvg,
        handleCoverElementClick,
        getCoverPointerCoords,
        startCoverDrag,
        handleCoverPointerMove,
        endCoverDrag,
        renderCoverOverlay,
        applyCoverPreviewZoom,
        adjustCoverPreviewZoom,
        renderCoverElementList,
        updateAddElementAvailability,
        handleCoverExportFormatChange,
        getExportQualityForFormat,
        toggleCoverElementList,
        expandCoverElementList,
        applyProxyToBackgroundById,
        syncPhotoFrameFromProxy,
        hydratePhotoFrameFromSvg,
        applyCoverElementListCollapseState,
        toggleCoverAspectLock,
        applyCoverListDropHighlight,
        handleCoverListDragStart,
        handleCoverListDragOver,
        handleCoverListDrop,
        handleCoverListDragLeave,
        updateAspectLockUI,
        updateCoverZFromOrder,
        selectCoverElement,
        selectCoverElementById,
        toggleCoverElementVisibility,
        handleCoverVisibilityClick,
        handleCoverLockClick,
        deleteCoverElementById,
        flipCoverElement,
        rotateCoverElement,
        handleCoverDeleteClick,
        syncCoverElementControls,
        ensureCoverElementBases,
        applyScaleToElement,
        getPolygonBBox,
        translatePolygon,
        scalePolygon,
        updateCoverElementField,
        updateCoverElementFont,
        alignCoverTextToContainer,
        setCoverTextCase,
        updateFontWeightOptionsForFamily,
        maybeTintSvgImage,
        seedElementsFromSvg,
        addFontFamilyCandidate,
        nudgeCoverZ,
        nextElementId,
        insertCoverElementAtTop,
        addCoverImageElement,
        ensureUserPhotoElement,
        changeCoverPhoto,
        toggleInlineCoverPhotoChooser,
        renderInlineCoverPhotoChooserItems,
        refreshInlineCoverPhotoChooser,
        selectInlineCoverPhoto,
        addCoverTextElement,
        addCoverRectElement,
        addCoverLineElement,
        addCoverRightTriangleElement,
        addCoverCircleElement,
        addCoverOvalElement,
        addSelectedCoverElement,
        convertSvgImageToShape,
        coverRebuildBackgroundSvg,
        populateFontFamilyOptions,
        createCoverTextSvgElement,
        buildOverlaySvgString,
        buildMergedSvg
    } = publicationCoverEditor.actions = HOACreateCoverEditorActions(publicationCoverEditor);

    const PUBLISH_CONFIG = <?php echo json_encode($publish_config); ?>;

    // Theme colors from config.php
    const THEME_COLOR_DARK = '<?php echo $color_dark_norm; ?>';
    const THEME_COLOR_DARK_DEV = '<?php echo $color_dark_dev; ?>';
    const THEME_COLOR_LIGHT = '<?php echo $color_light_norm; ?>';
    const THEME_COLOR_LIGHT_DEV = '<?php echo $color_light_dev; ?>';

    // Cover template resources
    const COVER_TEMPLATES_API = '<?php echo $url_base . $utilities_segment; ?>list_cover_templates.php';
    const COVER_TEMPLATES_BASE_URL = '<?php echo $url_cover_templates_global; ?>';
    const COVER_UPLOAD_API = '<?php echo $url_base . $utilities_segment; ?>upload_cover_template.php';
    const FILE_UTILS_URL = window.fileUtilsUrl || '<?php echo $url_path_file_utils; ?>';

    const stripDocsFactoryPrefix = (p) => (p || '').replace(/^docs_factory\//i, '');
    const COVER_COMPOSE_API = '<?php echo $url_base . $utilities_segment; ?>compose_cover.php';
    const COVER_SAVE_SVG_API = '<?php echo $url_base . $utilities_segment; ?>save_cover_svg.php';
    const COVER_PDF_DOWNLOAD_API = '<?php echo $url_base . $utilities_segment; ?>download_cover_pdf.php';
    const COVER_DELETE_API = '<?php echo $url_base . $utilities_segment; ?>delete_cover_template.php';
    const COVER_AUTHOR_SEGMENT = '<?php echo $authorfiles_segment; ?>';
    const COVER_USER_SEGMENT = '<?php echo $userfiles_segment; ?>';
    const COVER_SESSION_AUTHOR_ID = <?php echo json_encode($_SESSION['author_id'] ?? null); ?>;
    const COVER_SESSION_USER_ID = <?php echo json_encode($_SESSION['uid'] ?? null); ?>;
    const COVER_SESSION_ASSN_ID = <?php echo json_encode($_SESSION['assn_ID'] ?? null); ?>;
    const COVER_IS_AUTHOR_MODE = <?php echo json_encode(hoaIsAuthorMode()); ?>;
    const CURRENT_USER_IS_ADMIN = <?php echo json_encode(isset($_SESSION['user_type']) && (int)$_SESSION['user_type'] === USER_TYPE_ADMIN); ?>;
    // Debug flag for cover merge logging; ties to PHP $debug (and HOA_CONFIG.debug) by default
    if (typeof window.COVER_MERGE_DEBUG === 'undefined') {
        window.COVER_MERGE_DEBUG = (window?.HOA_CONFIG?.debug === true) || <?php echo isset($debug) && $debug ? 'true' : 'false'; ?>;
    }

    function getCoverRuntimeContext() {
        let liveAuthor = false;
        try {
            if (typeof isCurrentlyInAuthorMode === 'function') {
                liveAuthor = !!isCurrentlyInAuthorMode();
            } else if (typeof window.isAuthorMode === 'function') {
                liveAuthor = !!window.isAuthorMode();
            } else {
                const bodyAuthor = document.body.classList.contains('author-mode');
                const bodyNormal = document.body.classList.contains('normal-mode');
                liveAuthor = bodyAuthor && !bodyNormal;
                if (!liveAuthor) {
                    liveAuthor = (HOAWorkspaceStorage.getItem('isAuthorMode') || '').toLowerCase() === 'true';
                }
            }
        } catch (_e) {
            liveAuthor = !!COVER_IS_AUTHOR_MODE;
        }

        const authorId = (typeof getAuthorID === 'function' ? getAuthorID() : null) || window.HOA_CONFIG?.session?.authorId || COVER_SESSION_AUTHOR_ID || '';
        const assnId = (typeof getAssnID === 'function' ? getAssnID() : null) || fields?.assn_ID?.value || window.HOA_CONFIG?.session?.assn_ID || COVER_SESSION_ASSN_ID || '';
        const userId = COVER_SESSION_USER_ID || window.HOA_CONFIG?.session?.uid || '';
        return {
            isAuthorMode: !!liveAuthor,
            authorId: String(authorId || ''),
            assnId: String(assnId || ''),
            userId: String(userId || ''),
            fileUserId: String((liveAuthor ? authorId : assnId) || '')
        };
    }

    // Global helper to build a served photo URL from a doc-local path
    if (typeof window.buildServedPhotoUrl !== 'function') {
        window.buildServedPhotoUrl = function buildServedPhotoUrl(path) {
            if (!path) return '';
            if (/^https?:/i.test(path) || path.startsWith('data:')) return path;
            const cleanPath = stripDocsFactoryPrefix(path);
            const ctx = getCoverRuntimeContext();
            if (window?.HOA_CONFIG?.debug) {
                console.debug('buildServedPhotoUrl', {
                    inputPath: path,
                    cleanPath,
                    coverContext: ctx
                });
            }
            return hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(ctx.fileUserId || '')}&path=${encodeURIComponent(cleanPath)}`);
        };
    }


    // Add fallback values if temp_suffixes are missing
    if (!PUBLISH_CONFIG.temp_suffixes) {
        PUBLISH_CONFIG.temp_suffixes = {
            generated: '.Rmd',
            temp_edited: '_TEMP_EDITED.Rmd'
        };
    }

    // Create publishFormats array from config
    const publishFormats = Object.entries(PUBLISH_CONFIG.supported_formats).map(([key, info]) => {
        let tooltip = info.display_name;
        if (key === 'docx') {
            tooltip = "This is your main 'Master' file, the one you will edit and periodically update and export to 'html' (web format) and 'pdf', using Microsoft Word.";
        } else if (key === 'html') {
            tooltip = "This lets you see what your document will look like when you publish it on your website, if you have one. You will edit your Master 'docx' file in Microsoft Word, then export it to 'html' (web format) for your website.";
        } else if (key === 'pdf') {
            tooltip = "This is a convenient way to create a document for review by your directors and attorney. Its appearance is similar to the 'pdf' format you will create after editing your Master 'docx' file in Microsoft Word, then exporting it to 'pdf' format for viewers to download from your website, if you have one.";
        } else if (key === 'latex') {
            tooltip = "Rarely used – For users preferring to work with the 'Tex' markup language.";
        }
        return {
            value: key,
            text: info.display_name,
            tooltip
        };
    });

    // Shared helper: ensure we have a function, even if another file set a boolean with this name
    function ensureIsAuthorModeFunction() {
        if (typeof window.isAuthorModeActive !== 'function') {
            const fallbackBool = (typeof window.isAuthorModeActive === 'boolean') ? window.isAuthorModeActive : false;
            window.isAuthorModeActive = function() {
                const stored = (HOAWorkspaceStorage.getItem('isAuthorMode') || '').toLowerCase() === 'true';
                return stored || fallbackBool;
            };
        }
    }
    ensureIsAuthorModeFunction();

    function appendExplicitModeFlags(formData, modeOverride = null) {
        const isAuthor = (modeOverride === null) ? (getCurrentModeForStorage() === 'author') : !!modeOverride;
        formData.append('isAuthorMode', isAuthor ? 'true' : 'false');
        formData.append('forceAuthorMode', isAuthor ? 'true' : 'false');
        return formData;
    }

    function addFormChangeListeners() {
        const formFields = [
            'yamlTitle', 'yamlSubtitle', 'yamlDescription', 'yamlAuthor', 'yamlAuthorPrefix', 'yamlAuthorSuffix',
            'yamlAuthorPosition', 'yamlAuthorOrganization', 'yamlDate',
            'yamlTitlePage', 'yamlToc', 'yamlTocSeparate', 'yamlTocLevels',
            'yamlTocFloat', 'yamlIndexEnabled', 'yamlIndexColumns', 'yamlIndexHeadings',
            'yamlSectionNumbering', 'sectionHdgLabel',
            'sectionHdgSep', 'sectionHdgSize', 'sectionHdgStyle'
        ];

        formFields.forEach(fieldId => {
            const element = document.getElementById(fieldId);
            if (element) {
                const eventType = element.type === 'checkbox' ? 'change' : 'blur';
                element.addEventListener(eventType, function() {
                    // Debounce to avoid too many saves
                    clearTimeout(window.yamlSaveTimeout);
                    window.yamlSaveTimeout = setTimeout(async () => {
                        const propsContainer = document.getElementById('yamlEditorControlsContainer');
                        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
                        if (propsContainer.classList.contains('yaml-form-visible')) {
                            await saveYamlChanges(propsContainer, fields.assn_ID.value, errMsgEl);
                        }
                    }, 1000); // Save 1 second after user stops typing
                });
            }
        });
    }

    // Call this function after form is loaded
    // Add to loadPublicationsForPublishing() after the table is created:
    addFormChangeListeners();

    function initializeFormTooltips() {
        // Dispose any existing tooltips first
        $('.yaml-input, .yaml-label').tooltip('dispose');

        // Initialize Bootstrap tooltips using global configuration
        $('.yaml-input, .yaml-label').tooltip();

        // Add event handlers to hide tooltips on focus/input for form fields
        $('.yaml-input').on('focus', function() {
            $(this).tooltip('hide');
        });
    }

    // Helper functions for publish operations
    function getElementValue(elementId, defaultValue = '') {
        const element = document.getElementById(elementId);
        return element ? element.value : defaultValue;
    }

    function setElementValue(elementId, value) {
        const element = document.getElementById(elementId);
        if (element) element.value = value;
    }

    function getCheckboxValue(elementId, defaultValue = false) {
        const element = document.getElementById(elementId);
        return element ? element.checked : defaultValue;
    }

    function setCheckboxValue(elementId, value) {
        const element = document.getElementById(elementId);
        if (element) element.checked = !!value;
    }

    function formatMessage(template, replacements = {}) {
        return template.replace(/\{(\w+)\}/g, (match, key) => replacements[key] || match);
    }

    function getFileDetails(filePath) {
        // Add null check at the beginning
        if (!filePath || typeof filePath !== 'string') {
            console.warn("getFileDetails called with invalid filePath:", filePath);
            return {
                dirName: '',
                baseName: 'untitled',
                extension: '.md',
                fullName: 'untitled.md'
            };
        }

        const lastSlashIndex = filePath.lastIndexOf('/');
        const dirName = lastSlashIndex !== -1 ? filePath.substring(0, lastSlashIndex) : '';
        const fileName = lastSlashIndex !== -1 ? filePath.substring(lastSlashIndex + 1) : filePath;
        const lastDotIndex = fileName.lastIndexOf('.');

        const baseName = lastDotIndex !== -1 ? fileName.substring(0, lastDotIndex) : fileName;
        const extension = lastDotIndex !== -1 ? fileName.substring(lastDotIndex) : '';

        return {
            dirName: dirName,
            baseName: baseName,
            extension: extension,
            fullName: fileName
        };
    }

    function isMarkdownFile(filePath) {
        const ext = getFileDetails(filePath).extension;
        return ext === PUBLISH_CONFIG.file_extensions.markdown || ext === PUBLISH_CONFIG.file_extensions.rmarkdown;
    }

    function extractYamlFrontMatter(rmdContent) {
        if (typeof rmdContent !== 'string') return null;

        const lines = rmdContent.split(/\r?\n/); // Split by newline, handling \r\n or \n

        if (lines.length < 2 || lines[0].trim() !== '---') {
            return null; // Must start with ---
        }

        let endYamlIndex = -1;
        for (let i = 1; i < lines.length; i++) {
            if (lines[i].trim() === '---') {
                endYamlIndex = i;
                break;
            }
        }

        if (endYamlIndex === -1) {
            return null; // No closing ---
        }
        return lines.slice(1, endYamlIndex).join('\n');
    }

    /**
     * Helper function to get a value from the parsed YAML object.
     * It prioritizes the format-specific value from the 'output' block,
     * then falls back to the top-level value.
     */
    function getYamlValue(yamlObj, formatKey, propName, defaultValue) {
        // 1. Check for format-specific value in output.<format_key>
        if (yamlObj && yamlObj.output && yamlObj.output[formatKey] &&
            typeof yamlObj.output[formatKey][propName] !== 'undefined') {
            return yamlObj.output[formatKey][propName];
        }

        // 2. Fallback to top-level value
        if (yamlObj && typeof yamlObj[propName] !== 'undefined') {
            return yamlObj[propName];
        }

        // 3. Handle special case for sectionator properties (which are always global)
        if (propName.startsWith('sectionator.')) {
            const secPropName = propName.split('.')[1];
            if (yamlObj && yamlObj.sectionator && typeof yamlObj.sectionator[secPropName] !== 'undefined') {
                return yamlObj.sectionator[secPropName];
            }
        }

        // 4. Return default if not found anywhere
        return defaultValue;
    }

    function savePublicationTocSetting(yamlObj, enabled) {
        yamlObj.toc = enabled;
        for (const formatKey of ['html_document', 'pdf_document', 'word_document', 'latex_document']) {
            if (yamlObj.output?.[formatKey] && typeof yamlObj.output[formatKey] === 'object') {
                yamlObj.output[formatKey].toc = enabled;
            }
        }
    }

    async function loadYamlPropertiesToForm(assn_ID, publicationName, specificSelectedFileRelativePath) {
        const yamlFormContainer = document.getElementById('yamlEditorControlsContainer');
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        let yamlContentToParse = null;
        let parsedYaml = {};
        let yamlDataSourceInfo = '';

        // Handle hiding/resetting the form
        if (!assn_ID || !publicationName || !specificSelectedFileRelativePath) {
            if (yamlFormContainer) {
                yamlFormContainer.classList.remove('yaml-form-visible');
                // Clear data attributes when hiding
                delete yamlFormContainer.dataset.currentPubName;
                delete yamlFormContainer.dataset.currentYamlFile;
                delete yamlFormContainer.dataset.originalYamlObject;
            }
            return;
        }

        // Get the selected format to determine which properties to load
        const pubRow = document.querySelector(`tr[data-pub-name="${publicationName}"]`);
        const formatSelect = pubRow ? pubRow.querySelector('.publish-format-select') : null;
        const selectedFormat = formatSelect ? formatSelect.value : 'html';
        const selectedFormatKey = PUBLISH_CONFIG.supported_formats[selectedFormat]?.format || 'html_document';

        try {
            // Show form immediately, then populate
            yamlFormContainer.classList.add('yaml-form-visible');

            // Determine which YAML to load for the selected markdown/variant.
            const isRmd = isMarkdownFile(specificSelectedFileRelativePath);
            const fileDetails = getFileDetails(specificSelectedFileRelativePath);
            const rmdBaseName = fileDetails.baseName.replace(/\.(rmd|md)$/, '');
            const yamlPathToFetch = specificSelectedFileRelativePath ?
                resolveYamlPathForMarkdown(specificSelectedFileRelativePath) :
                getSelectedYamlPathForTemplate(publicationName);

            yamlFormContainer.dataset.currentPubName = publicationName;
            yamlFormContainer.dataset.currentYamlFile = yamlPathToFetch;
            yamlDataSourceInfo = isRmd ? `RMD front matter for ${publicationName}` : `${yamlPathToFetch}`;

            // Read existing YAML or unsaved template defaults.
            const formData = new FormData();
            formData.append('assn_ID', assn_ID);
            formData.append('action', 'getYamlData');
            formData.append('yamlFileRelativePath', yamlPathToFetch);
            // Pass metadata for template creation
            const currentRow = document.querySelector(`#publish_publications_table tbody tr[data-pub-name="${publicationName}"]`);
            formData.append('publicationTitle', currentRow?.dataset.pubTitle || publicationName);
            formData.append('publicationSubtitle', currentRow?.dataset.pubSubtitle || '');
            formData.append('publicationAuthor', currentRow?.dataset.pubAuthor || '');

            // Cache-bust to ensure the latest template content is always fetched
            formData.append('cacheBust', Date.now());

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData,
                cache: 'no-store',
                headers: {
                    'Cache-Control': 'no-cache',
                    'Pragma': 'no-cache'
                }
            });
            const result = await response.json();

            if (result.success && result.data) {
                yamlContentToParse = result.data;
            } else {
                throw new Error('Failed to load YAML data: ' + (result.message || 'Unknown error'));
            }

            // Parse the YAML content
            try {
                // Check for and clean YAML delimiters if present to ensure we have a single document
                if (typeof yamlContentToParse === 'string') {
                    let cleaned = yamlContentToParse.trim();
                    // Remove starting delimiter if present
                    if (cleaned.startsWith('---')) {
                        const firstDelimiterEnd = cleaned.indexOf('\n');
                        if (firstDelimiterEnd !== -1) {
                            cleaned = cleaned.substring(firstDelimiterEnd + 1);
                        }
                    }
                    // Remove ending delimiter if present
                    const lastDelimiterPos = cleaned.lastIndexOf('\n---');
                    if (lastDelimiterPos !== -1) {
                        cleaned = cleaned.substring(0, lastDelimiterPos);
                    }
                    cleaned = cleaned.trim();

                    // Now parse the cleaned content
                    parsedYaml = jsyaml.load(cleaned, {
                        schema: jsyaml.CORE_SCHEMA
                    }) || {};
                } else {
                    parsedYaml = {};
                }
            } catch (parseError) {
                console.error("YAML parsing failed:", parseError);
                parsedYaml = {};
            }
            if (typeof parsedYaml !== 'object') parsedYaml = {};

            // Store the original object for comparison during save
            yamlFormContainer.dataset.originalYamlObject = JSON.stringify(parsedYaml);

            // --- Populate Form Fields using the hierarchical logic ---
            // Global properties (read from top-level only)
            setElementValue('yamlTitle', parsedYaml.title || '');
            setElementValue('yamlSubtitle', parsedYaml.subtitle || '');
            setElementValue('yamlDescription', parsedYaml.description || '');
            setElementValue('yamlAuthor', parsedYaml.author || '');
            setElementValue('yamlAuthorPrefix', parsedYaml.author_prefix || '');
            setElementValue('yamlAuthorSuffix', parsedYaml.author_suffix || '');
            setElementValue('yamlAuthorPosition', parsedYaml.author_position || '');
            setElementValue('yamlAuthorOrganization', parsedYaml.author_organization || '');
            setCheckboxValue('yamlAuthorOmitBylinePermission', !!parsedYaml.author_omit_byline_permission);

            // Update author preview after loading values
            updateAuthorPreview();
            updateBylinePermissionVisibility();

            // Format default date as "January 3, 2026" instead of MM/DD/YYYY
            const defaultDate = parsedYaml.date || (() => {
                const now = new Date();
                const months = ['January', 'February', 'March', 'April', 'May', 'June',
                    'July', 'August', 'September', 'October', 'November', 'December'
                ];
                return `${months[now.getMonth()]} ${now.getDate()}, ${now.getFullYear()}`;
            })();
            setElementValue('yamlDate', defaultDate);

            // Overridable properties (use the helper function)
            const titlepage = getYamlValue(parsedYaml, selectedFormatKey, 'titlepage', true);
            setCheckboxValue('yamlTitlePage', titlepage === true || String(titlepage).toLowerCase() === 'yes');

            const toc = getYamlValue(parsedYaml, selectedFormatKey, 'toc', true);
            setCheckboxValue('yamlToc', toc === true || String(toc).toLowerCase() === 'true');

            setElementValue('yamlTocLevels', getYamlValue(parsedYaml, selectedFormatKey, 'toc_depth', 3));

            const tocOwnPage = getYamlValue(parsedYaml, selectedFormatKey, 'toc-own-page', false);
            setCheckboxValue('yamlTocSeparate', tocOwnPage === true || String(tocOwnPage).toLowerCase() === 'yes');

            const tocFloat = getYamlValue(parsedYaml, selectedFormatKey, 'toc_float', false);
            let tocFloatValue = false;
            if (typeof tocFloat === 'boolean') {
                tocFloatValue = tocFloat;
            } else if (typeof tocFloat === 'object' && tocFloat !== null) {
                // If it's an object (like {collapsed: false, smooth_scroll: true}), consider it true
                tocFloatValue = true;
            } else if (typeof tocFloat === 'string') {
                tocFloatValue = tocFloat.toLowerCase() === 'true';
            }
            setCheckboxValue('yamlTocFloat', tocFloatValue);

            // Index settings
            const indexObj = parsedYaml.index || {};
            const indexEnabled = typeof indexObj === 'boolean' ? indexObj : (indexObj.enabled === true);
            setCheckboxValue('yamlIndexEnabled', indexEnabled);
            const indexColumns = (typeof indexObj === 'object' && indexObj.columns) ? indexObj.columns : 2;
            setElementValue('yamlIndexColumns', String(indexColumns));
            const indexHeadings = typeof indexObj === 'object' ? (indexObj.headings !== false) : true;
            setCheckboxValue('yamlIndexHeadings', indexHeadings);

            // Get format-specific sectionator values
            let sectionNumbering = false;
            let sectionHdgLabel = 'Section';
            let sectionHdgSep = ':\\_';
            let sectionHdgSize = 'normal';
            let sectionHdgStyle = 'normal';

            if (parsedYaml.sectionator) {
                // Get format base name without version number (e.g., 'html5' -> 'html')
                const formatBase = selectedFormat.replace(/\d+$/, '');
                const formatPrefix = formatBase + ':';

                // First check for format-specific values with prefix
                // Only fall back to global values if format-specific ones don't exist
                // Boolean values need special handling
                if (parsedYaml.sectionator[formatPrefix + 'numbering'] !== undefined) {
                    sectionNumbering = parsedYaml.sectionator[formatPrefix + 'numbering'] === true;
                } else {
                    sectionNumbering = parsedYaml.sectionator.numbering === true;
                }

                // For string values, use a more concise approach with fallbacks
                sectionHdgLabel =
                    parsedYaml.sectionator[formatPrefix + 'hdg_label'] !== undefined ?
                    parsedYaml.sectionator[formatPrefix + 'hdg_label'] :
                    (parsedYaml.sectionator.hdg_label || sectionHdgLabel);

                sectionHdgSep =
                    parsedYaml.sectionator[formatPrefix + 'hdg_sep'] !== undefined ?
                    parsedYaml.sectionator[formatPrefix + 'hdg_sep'] :
                    (parsedYaml.sectionator.hdg_sep || sectionHdgSep);

                sectionHdgSize =
                    parsedYaml.sectionator[formatPrefix + 'hdg_label_size'] !== undefined ?
                    parsedYaml.sectionator[formatPrefix + 'hdg_label_size'] :
                    (parsedYaml.sectionator.hdg_label_size || sectionHdgSize);

                sectionHdgStyle =
                    parsedYaml.sectionator[formatPrefix + 'hdg_label_style'] !== undefined ?
                    parsedYaml.sectionator[formatPrefix + 'hdg_label_style'] :
                    (parsedYaml.sectionator.hdg_label_style || sectionHdgStyle);
            }

            // Set form values
            setCheckboxValue('yamlSectionNumbering', sectionNumbering);
            setElementValue('sectionHdgLabel', sectionHdgLabel);
            setElementValue('sectionHdgSep', sectionHdgSep);
            setElementValue('sectionHdgSize', sectionHdgSize);
            setElementValue('sectionHdgStyle', sectionHdgStyle);


            // Update visibility of conditional fields and show the form
            updateConditionalFieldsVisibility();
            yamlFormContainer.classList.add('yaml-form-visible');

        } catch (error) {
            console.error("Error loading YAML properties:", error);
            if (errMsgEl) errMsgEl.innerHTML = `<b>Error loading properties for ${publicationName}:</b> ${error.message}<br>`;
            yamlFormContainer.classList.remove('yaml-form-visible');
        }
    } // End loadYamlPropertiesToForm function

    async function handleSelectionChangeForYamlForm() {
        if (typeof fields === 'undefined' || !fields.assn_ID || !fields.assn_ID.value) {
            console.error('fields.assn_ID not available');
            return;
        }

        const assn_ID = fields.assn_ID.value;
        const tableRows = document.querySelectorAll("#publish_publications_table tbody tr");
        let publicationToLoadYamlFor = null;
        let specificFileToLoad = null;

        // Template row approach: No publication selection needed for YAML loading
        // Each template row manages its own state independently

        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        if (publicationToLoadYamlFor && specificFileToLoad) {
            await loadYamlPropertiesToForm(assn_ID, publicationToLoadYamlFor, specificFileToLoad);
        } else {
            // No suitable publication found, hide/reset the form
            await loadYamlPropertiesToForm(null, null, null);
        }

        // Update conditional fields after loading YAML
        updateConditionalFieldsVisibility();
    }

    // Function to handle conditional field visibility
    function updateConditionalFieldsVisibility() {
        // Get the currently selected format from any checked publication
        let selectedFormat = 'html'; // Default

        // Template row approach: Use default format since no global selection exists  
        // Individual template rows handle their own format selection

        // Get the TOC checkbox state
        const tocCheckbox = document.getElementById('yamlToc');
        const tocEnabled = tocCheckbox ? tocCheckbox.checked : false;

        // Get the section numbering checkbox state
        const sectionNumberingCheckbox = document.getElementById('yamlSectionNumbering');
        const sectionNumberingEnabled = sectionNumberingCheckbox ? sectionNumberingCheckbox.checked : false;

        // Check if Word format is selected
        const isWordFormat = selectedFormat === 'docx';

        console.log('TOC enabled:', tocEnabled, 'Selected format:', selectedFormat,
            'Section numbering enabled:', sectionNumberingEnabled,
            'Is Word format:', isWordFormat); // DEBUG

        // Handle TOC-dependent fields ONLY
        const tocDependentFields = ['yamlTocLevels', 'yamlTocSeparate'];
        // ... existing code for TOC fields ...

        // Handle section numbering dependent fields
        const sectionDependentFields = ['sectionHdgLabel', 'sectionHdgSep', 'sectionHdgSize', 'sectionHdgStyle'];
        sectionDependentFields.forEach(fieldId => {
            const fieldElement = document.getElementById(fieldId);

            if (!fieldElement) {
                return; // Skip this field
            }

            const containerElement = fieldElement.closest('div');

            if (!containerElement) {
                console.warn(`Container element not found for ${fieldId}`); // DEBUG
                return; // Skip this field
            }

            // Disable fields for Word format regardless of section numbering
            // Update the field state based on both section numbering AND format
            const shouldDisable = !sectionNumberingEnabled || isWordFormat;
            fieldElement.disabled = shouldDisable;

            // If Word format, add special styling and messaging
            if (isWordFormat) {
                containerElement.style.opacity = '0.4'; // Make more faded than usual
                containerElement.title = 'Not available for Word documents - Word uses its own heading numbering system';

                // Clear value if it's Word format
                if (fieldElement.tagName.toLowerCase() === 'select') {
                    // For dropdowns, don't reset value but still disable
                } else if (fieldElement.type === 'text') {
                    // Optional: You could set a placeholder instead of clearing
                    fieldElement.placeholder = 'N/A for Word';
                }
            } else {
                containerElement.style.opacity = sectionNumberingEnabled ? '1' : '0.5';
                containerElement.title = ''; // Clear any special message
            }

            console.log(`Section-dependent field ${fieldId}:`, {
                found: true,
                disabled: fieldElement.disabled,
                opacity: containerElement.style.opacity,
                sectionNumberingEnabled: sectionNumberingEnabled,
                isWordFormat: isWordFormat
            }); // DEBUG
        });

        // Handle format-dependent fields (like toc_float) and other conditions from config.php
        const fieldConditions = PUBLISH_CONFIG.field_conditions || {};
        Object.entries(fieldConditions).forEach(([fieldName, condition]) => {
            const camelCaseFieldName = fieldName.replace(/_([a-z])/g, (match, letter) => letter.toUpperCase());
            const elementId = `yaml${camelCaseFieldName.charAt(0).toUpperCase() + camelCaseFieldName.slice(1)}`;

            // Skip the master TOC checkbox - it should never be dimmed
            if (elementId === 'yamlToc') {
                return;
            }

            const fieldElement = document.getElementById(elementId);
            const containerElement = fieldElement?.closest('div');

            if (fieldElement && containerElement) {
                let shouldEnable = true;

                // Handle complex 'and' conditions
                if (condition.enabled_when?.and) {
                    const andConditions = condition.enabled_when.and;
                    shouldEnable = andConditions.every(conditionItem => {
                        // Handle format condition
                        if (conditionItem.format) {
                            return conditionItem.format.includes(selectedFormat);
                        }
                        // Handle TOC condition
                        if (conditionItem.toc !== undefined) {
                            return conditionItem.toc === tocEnabled;
                        }
                        return true;
                    });
                } else {
                    // Handle simple conditions
                    // Check format conditions
                    if (condition.enabled_when?.format) {
                        const enabledFormats = condition.enabled_when.format;
                        shouldEnable = shouldEnable && enabledFormats.includes(selectedFormat);
                    }

                    // Check TOC conditions
                    if (condition.enabled_when?.toc !== undefined) {
                        shouldEnable = shouldEnable && (condition.enabled_when.toc === tocEnabled);
                    }
                }

                fieldElement.disabled = !shouldEnable;
                containerElement.style.opacity = shouldEnable ? '1' : '0.5';

                // PRESERVE checkbox values when disabled - don't clear format-specific settings
                // The checkbox retains its saved value even when dimmed for incompatible formats
                // This ensures HTML-specific settings like Floating TOC are preserved

                console.log(`Config-driven field ${fieldName} (${elementId}):`, {
                    shouldEnable,
                    selectedFormat,
                    tocEnabled,
                    condition: condition.enabled_when
                }); // DEBUG
            } else {
                console.warn(`Field element not found for config field: ${fieldName} (${elementId})`);
            }
        });

        // Handle TOC levels - enable/disable based on TOC checkbox
        const tocLevelsElement = document.getElementById('yamlTocLevels');
        const tocLevelsContainer = tocLevelsElement?.closest('div');
        if (tocLevelsElement && tocLevelsContainer) {
            tocLevelsElement.disabled = !tocEnabled;
            tocLevelsContainer.style.opacity = tocEnabled ? '1' : '0.5';
        }

        // Update autofill button and author fields visibility based on current author mode
        updateAuthorModeVisibility();
    }

    // Publication selection persistence functions
    function getCurrentModeForStorage() {
        // Use the robust mode detection from profiler_form.php (shared scope)
        // Returns 'author' or 'normal' string for storage purposes
        return isCurrentlyInAuthorMode() ? 'author' : 'normal';
    }

    // Note: Using getAuthorID() from profiler_form.php (shared scope) instead of local function

    function getPublicationVariantStorageKey(assnId, templateName) {
        return `publicationVariant_${JSON.stringify([assnId, templateName])}`;
    }

    function savePublicationSelection(publicationName, selectedMdFile, formatKey) {
        const currentMode = getCurrentModeForStorage();
        const selectionData = {
            publicationName: publicationName,
            selectedMdFile: selectedMdFile,
            formatKey: formatKey,
            mode: currentMode,
            timestamp: Date.now()
        };
        const storageKey = `selectedPublication_${currentMode}`;
        HOAWorkspaceStorage.setItem(storageKey, JSON.stringify(selectionData));
        console.log(`Publication selection saved for ${currentMode} mode:`, selectionData);

        // Update Package & Publish tab state when template selection changes
        if (currentMode === 'author') {
            console.log('📦 Template selection changed, updating Package & Publish tab state');
            setTimeout(() => {
                updatePackagePublishTabState();
            }, 100);
        }
    }

    function getLastPublicationSelection() {
        try {
            const currentMode = getCurrentModeForStorage();
            const storageKey = `selectedPublication_${currentMode}`;
            const stored = HOAWorkspaceStorage.getItem(storageKey);
            if (stored) {
                const selectionData = JSON.parse(stored);
                console.log(`Retrieved publication selection for ${currentMode} mode:`, selectionData);
                return selectionData;
            }
        } catch (e) {
            console.warn('Error retrieving publication selection:', e);
        }
        return null;
    }

    function clearPublicationSelection() {
        // Clear selections for both modes
        HOAWorkspaceStorage.removeItem('selectedPublication_normal');
        HOAWorkspaceStorage.removeItem('selectedPublication_author');
        console.log('Cleared publication selections for both modes');
    }

    // Function to update autofill button and author fields visibility based on author mode
    function updateAuthorModeVisibility() {
        // Use the same logic as generate.php for consistency
        const bodyIsAuthorMode = document.body.classList.contains('author-mode');
        const bodyIsNormalMode = document.body.classList.contains('normal-mode');
        const localStorageAuthorMode = HOAWorkspaceStorage.getItem('isAuthorMode') === 'true';

        // Use body class as the source of truth (controlled by the main toggle)
        // If neither class is present, default to normal mode
        const isAuthorMode = bodyIsAuthorMode && !bodyIsNormalMode;

        console.log('updateAuthorModeVisibility:', {
            bodyIsAuthorMode,
            bodyIsNormalMode,
            localStorageAuthorMode,
            finalDecision: isAuthorMode
        });

        // Update autofill button visibility
        const autofillButton = document.getElementById('autofillButton');
        if (autofillButton) {
            if (isAuthorMode) {
                autofillButton.style.display = 'inline-block';
            } else {
                autofillButton.style.display = 'none';
            }
        } else {
            console.warn('Autofill button not found');
        }

        // Update author-specific fields visibility
        const authorFields = [
            'yamlDescription',
            'yamlAuthor',
            'yamlAuthorPrefix',
            'yamlAuthorSuffix',
            'yamlAuthorPosition',
            'yamlAuthorOrganization',
            'yamlAuthorPreview'
        ];

        authorFields.forEach(fieldId => {
            const fieldElement = document.getElementById(fieldId);
            if (fieldElement) {
                const containerElement = fieldElement.closest('div');
                if (containerElement) {
                    if (isAuthorMode) {
                        containerElement.style.display = '';
                    } else {
                        containerElement.style.display = 'none';
                    }
                }
            }
        });

        // Update publish button tooltip based on mode
        const publishButton = document.getElementById('publish_docs_button');
        if (publishButton) {
            const tooltipText = isAuthorMode ?
                'Click for Publish Test. This will catch and identify any issues for you to correct. If successful, your published document can be downloaded for you to review. It also will be eligible for Packaging & Publishing for distribution.' :
                'Click to publish your document. This will convert your document to the selected format and make it available for download.';

            // Update Bootstrap tooltip
            publishButton.setAttribute('data-original-title', tooltipText);

            // Refresh tooltip if it's already initialized
            if (typeof $(publishButton).tooltip === 'function') {
                $(publishButton).tooltip('dispose').tooltip();
            }
        }

        // Update test profile section visibility
        updateTestProfileVisibility();
    }

    // Test Profile Management for Test Publish Page
    async function loadTestProfiles(forceRefresh = false) {
        const testProfileSelect = document.getElementById('testProfileSelect');
        if (!testProfileSelect) return;

        const context = 'test-publish';

        // Clear cache if force refresh is requested
        if (forceRefresh && typeof clearProfileCaches === 'function') {
            console.log('🔄 Force refreshing profile cache for Test Publish');
            clearProfileCaches();
        }

        // 🚫 DEDUPLICATION: Check if already loading profile list for this context
        if (typeof isProfileListLoading === 'function' && isProfileListLoading(context)) {
            console.log(`⏩ Profile list already loading for ${context}, skipping duplicate request`);
            return;
        }

        // 📦 CACHE CHECK: Return cached profile list if available (unless force refresh)
        if (!forceRefresh && typeof getCachedProfileList === 'function') {
            const cachedList = getCachedProfileList(context);
            if (cachedList) {
                console.log(`📦 Using cached profile list for ${context}:`, cachedList.length, 'profiles');
                populateTestProfileDropdown(cachedList);
                return;
            }
        }

        // 🔒 MARK AS LOADING: Prevent duplicate requests
        if (typeof setProfileListLoading === 'function') {
            setProfileListLoading(context);
        }

        try {
            // Use same logic as Create Templates page to determine author mode
            let isAuthor = false;
            if (typeof window.isAuthorMode === 'function') {
                isAuthor = window.isAuthorMode();
            } else {
                isAuthor = HOAWorkspaceStorage.getItem('isAuthorMode') === 'true';
            }

            console.log(`🔄 Loading test profiles for ${context}...`);

            const formData = new FormData();
            formData.append('action', 'getProfileList');

            if (isAuthor) {
                // Author Mode: Use author ID to load from author's test_profiles folder
                let authorId = HOA_CONFIG?.session?.authorId;

                // Fallback to getAuthorID function if not available or empty
                if ((!authorId || authorId === '') && typeof getAuthorID === 'function') {
                    authorId = getAuthorID();
                    console.log(`🔄 Using getAuthorID() fallback, got: ${authorId}`);
                }

                // If still no author ID, try refreshing the session
                if (!authorId || authorId === '') {
                    console.warn('⚠️ Author ID missing from session, attempting refresh...');
                    try {
                        const refreshResponse = await hoaFetch('<?php echo $url_base; ?>docs_factory/utilities/refresh_author_session.php');
                        const refreshResult = await refreshResponse.json();

                        if (refreshResult.success) {
                            console.log('✅ Session refreshed, author_id:', refreshResult.author_id);
                            authorId = refreshResult.author_id;

                            // Update HOA_CONFIG with new author_id
                            if (window.HOA_CONFIG && window.HOA_CONFIG.session) {
                                window.HOA_CONFIG.session.authorId = authorId;
                            }
                        } else {
                            console.error('❌ Session refresh failed:', refreshResult.error);
                        }
                    } catch (refreshError) {
                        console.error('❌ Error refreshing session:', refreshError);
                    }
                }

                if (!authorId || authorId === '') {
                    console.error('❌ Author ID not available - cannot load test profiles');
                    console.error('HOA_CONFIG.session:', HOA_CONFIG?.session);
                    throw new Error('You must be a registered author to access test profiles.');
                }
                console.log(`🎭 Author Mode: Loading test profiles from author folder: ${authorId}`);
                formData.append('assn_ID', authorId); // Use author ID instead of fields.assn_ID.value
                formData.append('isAuthorMode', 'true');
                formData.append('forceAuthorMode', 'true');
            } else {
                // Normal Mode: Use regular association ID (though this shouldn't happen since test profiles are author-only)
                const assn_ID = fields.assn_ID.value;
                formData.append('assn_ID', assn_ID);
                formData.append('isAuthorMode', 'false');
            }

            // Cache-bust to ensure the latest template content is always fetched (prevent stale Test Publish inputs)
            formData.append('cacheBust', Date.now());

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData,
                cache: 'no-store',
                headers: {
                    'Cache-Control': 'no-cache',
                    'Pragma': 'no-cache'
                }
            });

            if (!response.ok) {
                throw new Error(`Failed to load profiles: ${response.status}`);
            }

            const result = await response.json();

            if (result.success && result.profiles) {
                // 🔓 MARK AS LOADED: Cache the result and clear loading state
                if (typeof setProfileListLoaded === 'function') {
                    setProfileListLoaded(context, result.profiles);
                }

                populateTestProfileDropdown(result.profiles);
                console.log(`✅ Loaded ${result.profiles.length} test profiles for ${context}`);
            } else {
                // 🔓 CLEAR LOADING STATE: Mark as completed even if no profiles found
                if (typeof setProfileListLoaded === 'function') {
                    setProfileListLoaded(context, []);
                }

                console.warn('No profiles found or failed to load profiles');
                populateTestProfileDropdown([]);
            }

        } catch (error) {
            console.error('Error loading test profiles:', error);

            // 🔓 CLEAR LOADING STATE: Mark as completed even on error
            if (typeof setProfileListLoaded === 'function') {
                setProfileListLoaded(context, []);
            }

            populateTestProfileDropdown([]);
        }
    }

    /**
     * Populate the test profile dropdown with profiles (extracted for reuse)
     * @param {array} profiles - Array of profile objects
     */
    function populateTestProfileDropdown(profiles) {
        const testProfileSelect = document.getElementById('testProfileSelect');
        if (!testProfileSelect) return;

        // Clear existing options
        testProfileSelect.innerHTML = '<option value="">Select a test profile...</option>';

        if (profiles && profiles.length > 0) {
            // Add profile options using same format as Create Templates page
            profiles.forEach(profile => {
                const option = document.createElement('option');
                option.value = profile.filename;
                option.textContent = profile.displayName || profile.filename.replace(/\.(json|txt)$/i, '');
                testProfileSelect.appendChild(option);
            });

            // Try to set the current profile in the dropdown if it exists
            setCurrentProfileInDropdown();
        } else {
            // Fallback to empty dropdown with message
            testProfileSelect.innerHTML = '<option value="">No profiles available</option>';
        }
    }

    function getCurrentTestProfileFilename() {
        // Use the global getCurrentTestProfile function from profiler_form.php (shared scope)
        if (typeof getCurrentTestProfile === 'function') {
            const testProfile = getCurrentTestProfile();
            if (testProfile && testProfile.filename && testProfile.isTestProfile) {
                return testProfile.filename;
            }
        }

        // Fallback: try to determine from global fields association name
        if (fields && fields.assn_name && fields.assn_name.value) {
            return fields.assn_name.value;
        }
        return null;
    }

    function setCurrentProfileInDropdown() {
        const testProfileSelect = document.getElementById('testProfileSelect');
        if (!testProfileSelect) return;

        const currentProfileFilename = getCurrentTestProfileFilename();
        if (!currentProfileFilename) return;

        // First try exact filename match
        const options = testProfileSelect.options;
        for (let i = 0; i < options.length; i++) {
            if (options[i].value === currentProfileFilename) {
                testProfileSelect.value = options[i].value;
                console.log(`Set current test profile in dropdown (exact match): ${options[i].textContent}`);
                return;
            }
        }

        // Fallback: try partial text matching
        for (let i = 0; i < options.length; i++) {
            const optionText = options[i].textContent.toLowerCase();
            const profileNameLower = currentProfileFilename.toLowerCase().replace(/\.(json|txt)$/i, '');

            // Match by display name
            if (optionText.includes(profileNameLower) || profileNameLower.includes(optionText)) {
                testProfileSelect.value = options[i].value;
                console.log(`Set current test profile in dropdown (partial match): ${options[i].textContent}`);
                return;
            }
        }
    }

    function updateTestProfileVisibility() {
        const testProfileSection = document.getElementById('testProfileSection');
        if (!testProfileSection) return;

        const bodyIsAuthorMode = document.body.classList.contains('author-mode');
        const bodyIsNormalMode = document.body.classList.contains('normal-mode');
        const isAuthorMode = bodyIsAuthorMode && !bodyIsNormalMode;

        if (isAuthorMode) {
            testProfileSection.style.display = 'block';
            // Load test profiles when showing the section - force refresh to ensure current assn_ID
            loadTestProfiles(true);
        } else {
            testProfileSection.style.display = 'none';
        }
    }

    /**
     * Smart Template Cache Management
     * Tracks template metadata and timestamps to avoid unnecessary reloads
     */
    let templateCache = {
        data: null,
        timestamp: 0,
        assn_ID: null,
        isAuthorMode: null,
        publicationListHash: null
    };

    /**
     * Generate a hash of the current publication list for change detection
     */
    function generatePublicationListHash(publications) {
        if (!publications || !Array.isArray(publications)) return null;

        // Create a simple hash from publication names and count
        const pubString = publications.map(pub => pub.name).sort().join('|');
        return btoa(pubString).slice(0, 16); // Simple hash for change detection
    }

    /**
     * Check if template cache is still valid
     */
    function isTemplateCacheValid(assn_ID, isAuthorMode) {
        if (!templateCache.data) return false;
        if (templateCache.assn_ID !== assn_ID) return false;
        if (templateCache.isAuthorMode !== isAuthorMode) return false;

        // Cache is valid for 30 seconds unless explicitly invalidated
        const cacheAge = Date.now() - templateCache.timestamp;
        const cacheMaxAge = 30000; // 30 seconds

        return cacheAge < cacheMaxAge;
    }

    /**
     * Store template data in cache
     */
    function cacheTemplateData(data, assn_ID, isAuthorMode, publicationListHash) {
        templateCache = {
            data: data,
            timestamp: Date.now(),
            assn_ID: assn_ID,
            isAuthorMode: isAuthorMode,
            publicationListHash: publicationListHash
        };
        console.log('📦 Template data cached for', assn_ID, isAuthorMode ? '(author mode)' : '(normal mode)');
    }

    /**
     * Invalidate template cache (called when templates might have changed)
     */
    function invalidateTemplateCache() {
        templateCache.data = null;
        console.log('🔄 Template cache invalidated');
    }

    /**
     * Smart wrapper for loadPublicationsForPublishing that uses caching
     */
    async function loadPublicationsForPublishingSmart(forceReload = false) {
        const assn_ID = fields.assn_ID.value;
        if (!assn_ID) {
            console.error("Cannot load publications - Association ID is missing");
            return loadPublicationsForPublishingInternal();
        }

        // Determine current author mode
        const bodyIsAuthorMode = document.body.classList.contains('author-mode');
        const isAuthorMode = bodyIsAuthorMode;
        if (isAuthorMode) {
            await verifyValidationTracking();
            updatePackagePublishTabState();
        }

        // Check if we can use cached data
        if (!forceReload && isTemplateCacheValid(assn_ID, isAuthorMode)) {
            console.log('⚡ Using cached template data - skipping reload');

            // Quick verification: check if publication list has changed
            try {
                const fileListResult = await getFileList(assn_ID, "");
                if (fileListResult && !fileListResult.error) {
                    const publications = fileListResult.files.filter(item =>
                        item.type === 'directory' &&
                        item.name !== "<?php echo rtrim($miscArea, '/'); ?>" &&
                        item.name !== "temp" &&
                        !(isAuthorMode && item.name.toLowerCase() === 'common_content') &&
                        item.name.search("<?php echo $customYAMLfileEnding ?>") === -1 &&
                        !item.name.toLowerCase().startsWith('untitled')
                    );

                    const currentHash = generatePublicationListHash(publications);
                    if (currentHash === templateCache.publicationListHash) {
                        // Publication list unchanged - use cached data
                        const publicationsDiv = document.getElementById('publish_publications_table');
                        if (publicationsDiv && templateCache.data) {
                            publicationsDiv.innerHTML = templateCache.data;
                            console.log('📋 Restored cached template table');

                            restoreCachedPublicationVariants(assn_ID);
                            document.querySelectorAll('#publish_publications_table tr[data-pub-name]').forEach(restoreLegalOptimizationPreference);
                            // Restore saved format preferences for all templates
                            await restoreFormatPreferences(assn_ID);
                            if (isAuthorMode) await refreshTemplateValidationIndicators();
                            HOASharedContent.refresh();

                            return;
                        }
                    } else {
                        console.log('📝 Publication list changed - cache invalidated');
                        invalidateTemplateCache();
                    }
                }
            } catch (error) {
                console.warn('⚠️ Cache validation failed, proceeding with reload:', error);
            }
        }

        // Cache miss or invalidated - perform full reload
        console.log('🔄 Loading publications (cache miss or invalidated)');
        return loadPublicationsForPublishingInternal();
    }

    /**
     * Original loadPublicationsForPublishing function renamed for internal use
     */
    async function getManifestVariantsForTemplate(assn_ID, templateName) {
        try {
            const fd = new FormData();
            fd.append('action', 'getPublicationsManifest');
            fd.append('assn_ID', assn_ID);
            fd.append('templateName', templateName);
            appendExplicitModeFlags(fd);

            const resp = await hoaFetch(FILE_UTILS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            });
            if (!resp.ok) return null;
            const data = await resp.json();
            if (!data || !data.success) return null;
            return data;
        } catch (e) {
            console.warn('Manifest fetch failed for template:', templateName, e);
            return null;
        }
    }

    function getSelectedRootMdFileForTemplate(templateName, fallbackRootFile = '') {
        const row = document.querySelector(`#publish_publications_table tr[data-pub-name="${templateName}"]`);
        const selectedPath = row ? (row.getAttribute('data-selected-md-file') || '') : '';
        if (selectedPath && selectedPath.includes('/')) {
            return selectedPath.split('/').pop();
        }
        if (selectedPath) return selectedPath;
        return fallbackRootFile || (templateName.replace(/_/g, ' ') + '.md');
    }

    function getSelectedYamlPathForTemplate(templateName, fallbackYamlPath = '') {
        const row = document.querySelector(`#publish_publications_table tr[data-pub-name="${templateName}"]`);
        const selectedYaml = row ? (row.getAttribute('data-selected-yaml-file') || '') : '';
        if (selectedYaml) return selectedYaml;
        return fallbackYamlPath || `${templateName}/${templateName}_YAML.yaml`;
    }

    function resolveYamlPathForMarkdown(markdownFilePath) {
        const normalizedMd = String(markdownFilePath || '').trim();
        if (!normalizedMd) return '';
        const parts = normalizedMd.split('/');
        const publicationName = parts[0] || '';
        if (!publicationName) return '';

        const row = document.querySelector(`#publish_publications_table tr[data-pub-name="${publicationName}"]`);
        if (!row) return `${publicationName}/${publicationName}_YAML.yaml`;

        const selectedMd = row.getAttribute('data-selected-md-file') || '';
        const selectedYaml = row.getAttribute('data-selected-yaml-file') || '';
        if (selectedMd === normalizedMd && selectedYaml) {
            return selectedYaml;
        }

        const radio = row.querySelector(`.publish-variant-radio[data-full-entry-path="${normalizedMd.replace(/"/g, '&quot;')}"]`);
        if (radio) {
            const yamlFile = radio.getAttribute('data-yaml-file') || '';
            if (yamlFile) return `${publicationName}/${yamlFile}`;
        }

        return selectedYaml || `${publicationName}/${publicationName}_YAML.yaml`;
    }

    function getCatalogMetadataForSelection(templateName, selectedMdFile = '') {
        const row = document.querySelector(`#publish_publications_table tr[data-pub-name="${templateName}"]`);
        if (!row) return null;

        const selectedId = row.getAttribute('data-selected-publication-id') || '';
        const normalizedMd = String(selectedMdFile || row.getAttribute('data-selected-md-file') || '').trim();

        let radio = null;
        if (selectedId) {
            radio = row.querySelector(`.publish-variant-radio[value="${selectedId}"]`);
        }
        if (!radio && normalizedMd) {
            radio = row.querySelector(`.publish-variant-radio[data-full-entry-path="${normalizedMd.replace(/"/g, '&quot;')}"]`);
        }
        if (!radio) {
            radio = row.querySelector('.publish-variant-radio:checked') || row.querySelector('.publish-variant-radio');
        }
        if (!radio) return null;

        const entryFile = radio.getAttribute('data-entry-file') || '';
        const yamlFile = radio.getAttribute('data-yaml-file') || '';
        const fullEntryPath = radio.getAttribute('data-full-entry-path') || `${templateName}/${entryFile}`;

        return {
            pubId: radio.value || '',
            label: radio.getAttribute('data-variant-label') || '',
            entryFile,
            fullEntryPath,
            yamlFile,
            fullYamlPath: yamlFile ? `${templateName}/${yamlFile}` : `${templateName}/${templateName}_YAML.yaml`,
        };
    }

    function computeCatalogSyncStatus(catalogMeta, yamlData) {
        const norm = (v) => String(v || '').replace(/\s+/g, ' ').trim().toLowerCase();
        const isExpressionTemplate = (v) => /\{[^{}]+\}/.test(String(v || ''));
        if (!catalogMeta) {
            return {
                inSync: true,
                mismatches: [],
            };
        }

        const mismatches = [];
        const yamlTitle = yamlData && yamlData.title ? String(yamlData.title) : '';
        if (catalogMeta.label && yamlTitle && !isExpressionTemplate(yamlTitle) && norm(catalogMeta.label) !== norm(yamlTitle)) {
            mismatches.push('Label vs Title');
        }

        return {
            inSync: mismatches.length === 0,
            mismatches,
        };
    }

    function refreshCatalogSyncBadgeFromForm() {
        const panel = document.getElementById('modal_catalogSyncPanel');
        const badge = document.getElementById('modal_catalogSyncBadge');
        if (!panel || !badge) return;

        const templateName = panel.getAttribute('data-template-name') || '';
        const selectedMdFile = panel.getAttribute('data-selected-md-file') || '';
        const catalogMeta = getCatalogMetadataForSelection(templateName, selectedMdFile);
        const yamlData = {
            title: (document.getElementById('modal_yamlTitle')?.value || '').trim(),
        };
        const syncStatus = computeCatalogSyncStatus(catalogMeta, yamlData);
        const inSync = syncStatus.inSync;
        const mismatchText = inSync ? '' : ` • ${syncStatus.mismatches.join(', ')}`;
        badge.textContent = `${inSync ? 'In Sync' : 'Out of Sync'}${mismatchText}`;
        badge.style.color = inSync ? '#2e7d32' : '#c96b00';
        badge.style.borderColor = inSync ? '#2e7d32' : '#c96b00';
        badge.style.background = inSync ? '#e8f5e9' : '#fff3e0';
    }

    function toggleCatalogMetadataEditor(show) {
        const editor = document.getElementById('modal_catalogEditor');
        if (!editor) return;
        editor.style.display = show ? 'block' : 'none';
    }

    async function saveCatalogMetadataInline() {
        const panel = document.getElementById('modal_catalogSyncPanel');
        if (!panel) return;

        const templateName = panel.getAttribute('data-template-name') || '';
        const pubId = panel.getAttribute('data-pub-id') || '';
        const selectedMdFile = panel.getAttribute('data-selected-md-file') || '';
        const assn_ID = fields?.assn_ID?.value || '';
        if (!templateName || !pubId || !assn_ID) {
            alert('Catalog context is incomplete. Please reopen Publication Properties.');
            return;
        }

        const label = (document.getElementById('modal_catalogEditLabel')?.value || '').trim();
        const entryFile = (document.getElementById('modal_catalogEditEntryFile')?.value || '').trim();
        const yamlFile = (document.getElementById('modal_catalogEditYamlFile')?.value || '').trim();
        const renameFiles = !!document.getElementById('modal_catalogRenameFiles')?.checked;

        const fd = new FormData();
        fd.append('action', 'updatePublicationManifest');
        fd.append('assn_ID', assn_ID);
        fd.append('templateName', templateName);
        fd.append('pubId', pubId);
        fd.append('label', label);
        fd.append('entry_file', entryFile);
        fd.append('yaml_file', yamlFile);
        fd.append('renameFiles', renameFiles ? 'true' : 'false');
        appendExplicitModeFlags(fd);

        try {
            const resp = await hoaFetch(FILE_UTILS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd,
            });
            const result = await resp.json();
            if (!resp.ok || !result.success) {
                throw new Error(result.error || `HTTP ${resp.status}`);
            }

            // Update panel display values
            const updated = result.publication || {};
            document.getElementById('modal_catalogLabel').textContent = updated.label || '(none)';
            document.getElementById('modal_catalogEntryFile').textContent = updated.entry_file || '(none)';
            document.getElementById('modal_catalogYamlFile').textContent = updated.yaml_file || '(none)';

            // Update row/radio attributes so subsequent actions are consistent.
            const row = document.querySelector(`#publish_publications_table tr[data-pub-name="${templateName}"]`);
            const radio = row ? row.querySelector(`.publish-variant-radio[value="${pubId}"]`) : null;
            if (radio) {
                if (updated.entry_file) {
                    const fullEntryPath = `${templateName}/${updated.entry_file}`;
                    radio.setAttribute('data-entry-file', updated.entry_file);
                    radio.setAttribute('data-full-entry-path', fullEntryPath);
                    if (selectedMdFile && radio.checked) {
                        row?.setAttribute('data-selected-md-file', fullEntryPath);
                        panel.setAttribute('data-selected-md-file', fullEntryPath);
                    }
                }
                if (updated.yaml_file) {
                    radio.setAttribute('data-yaml-file', updated.yaml_file);
                    if (radio.checked) {
                        row?.setAttribute('data-selected-yaml-file', `${templateName}/${updated.yaml_file}`);
                    }
                }
                if (updated.label !== undefined) {
                    radio.setAttribute('data-variant-label', updated.label);
                }
            }

            if (Array.isArray(result.warnings) && result.warnings.length) {
                alert(`Catalog saved with warnings:\n- ${result.warnings.join('\n- ')}`);
            }

            toggleCatalogMetadataEditor(false);
            refreshCatalogSyncBadgeFromForm();
            HOAAuthorPublication.selectionChanged();
        } catch (error) {
            console.error('Failed to update catalog metadata:', error);
            alert(`Failed to update catalog metadata: ${error.message}`);
        }
    }

    function setPublicationVariantOnRow(radio) {
        const templateName = radio.getAttribute('data-template-name') || '';
        const entryFile = radio.getAttribute('data-entry-file') || '';
        const fullEntryPath = radio.getAttribute('data-full-entry-path') || '';
        const yamlFile = radio.getAttribute('data-yaml-file') || '';
        const row = radio.closest('tr[data-pub-name]');
        if (!templateName || !entryFile || !row) {
            throw new Error('The publication variant is missing its template or entry file.');
        }

        radio.checked = true;
        const selectedPath = fullEntryPath || `${templateName}/${entryFile}`;
        row.setAttribute('data-selected-md-file', selectedPath);
        row.setAttribute('data-selected-publication-id', radio.value || '');
        row.setAttribute('data-pub-kind', radio.dataset.pubKind || 'publication');
        row.setAttribute('data-selected-yaml-file', yamlFile ? `${templateName}/${yamlFile}` : '');
        return { row, templateName, selectedPath };
    }

    function restoreCachedPublicationVariants(assnId) {
        document.querySelectorAll('#publish_publications_table tr[data-pub-name]').forEach(row => {
            const rememberedId = HOAWorkspaceStorage.getItem(getPublicationVariantStorageKey(assnId, row.dataset.pubName));
            const radio = Array.from(row.querySelectorAll('.publish-variant-radio'))
                .find(item => item.value === rememberedId);
            if (radio) setPublicationVariantOnRow(radio);
        });
    }

    async function selectPublicationVariant(radio) {
        const { row, templateName, selectedPath } = setPublicationVariantOnRow(radio);
        const assnId = fields.assn_ID.value;
        await refreshPublicationAvailableFormats(row, assnId);
        if (row.dataset.selectedMdFile !== selectedPath || fields.assn_ID.value !== assnId) {
            throw new Error('The selected publication changed while loading its properties. Please try again.');
        }

        const fmt = row.querySelector('.publish-format-select')?.value || 'html';
        savePublicationSelection(templateName, selectedPath, fmt);
        HOAWorkspaceStorage.setItem(getPublicationVariantStorageKey(assnId, templateName), radio.value);

        const yamlContainer = document.getElementById('yamlEditorControlsContainer');
        const currentPub = yamlContainer ? yamlContainer.dataset.currentPubName : '';
        if (yamlContainer && yamlContainer.classList.contains('yaml-form-visible') && currentPub === templateName) {
            const assn_ID = fields?.assn_ID?.value || '';
            if (assn_ID) {
                await loadYamlPropertiesToForm(assn_ID, templateName, selectedPath);
            }
        }
    }

    function bindPublicationVariantSelectionHandlers() {
        const table = document.getElementById('publish_publications_table');
        if (!table || table.dataset.variantHandlersBound === '1') return;

        table.addEventListener('change', async (e) => {
            const optimization = e.target.closest('.legal-optimization-checkbox');
            if (optimization) {
                try {
                    if (!optimization.disabled) {
                        HOAWorkspaceStorage.setItem(getLegalOptimizationStorageKey(optimization.closest('tr[data-pub-name]')),
                            String(optimization.checked));
                    }
                } catch (error) {
                    console.error('Could not remember legal optimization:', error);
                    showAlert('Legal optimization', error.message);
                }
                return;
            }
            const radio = e.target.closest('.publish-variant-radio');
            if (!radio) return;
            try {
                await selectPublicationVariant(radio);
            } catch (error) {
                console.error('Could not select publication variant:', error);
                showAlert('Publication formats', error.message);
            }
        });

        table.dataset.variantHandlersBound = '1';
    }

    async function loadPublicationsForPublishingInternal() {
        // 🔄 PERSISTENCE FIX: Ensure validation tracking is initialized before building table
        console.log('TABLE BUILD: Checking validation tracking state when building publications table...', {
            validatedTemplatesExists: !!window.validatedTemplates,
            isMap: window.validatedTemplates instanceof Map,
            hasSize: window.validatedTemplates?.size !== undefined,
            currentSize: window.validatedTemplates?.size
        });

        if (!window.validatedTemplates || !(window.validatedTemplates instanceof Map)) {
            console.log('TABLE BUILD: Validation tracking not initialized - running backup initialization...');
            initializeValidationTracking();
        } else {
            console.log('📋 TABLE BUILD: Validation tracking found with', window.validatedTemplates.size, 'entries');
        }

        const assn_ID = fields.assn_ID.value;
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        const publicationsDiv = document.getElementById('publish_publications_table');
        const yamlFormContainer = document.getElementById('yamlEditorControlsContainer');

        if (yamlFormContainer) yamlFormContainer.classList.remove('yaml-form-visible');
        if (!errMsgEl) {
            console.error("Publish: 'publish_pubGenErrMsg' div not found.");
        }

        if (!assn_ID) {
            if (errMsgEl) errMsgEl.innerHTML = "Association ID not found. Cannot load publications.";
            console.error("Publish: Association ID is missing.");
            return;
        }
        if (!publicationsDiv) {
            console.error("Publish: 'publish_publications_table' div not found.");
            if (errMsgEl) errMsgEl.innerHTML = "Publishing display area not found.";
            return;
        }
        publicationsDiv.innerHTML = '<p style="text-align:center;"><img src="<?php echo $url_path_kit_images ?>processing.gif" width="25px"> Loading publications...</p>';

        try {
            // Check actual theme state from body class as well as localStorage
            const bodyIsAuthorMode = document.body.classList.contains('author-mode');
            const localStorageAuthorMode = HOAWorkspaceStorage.getItem('isAuthorMode') === 'true';

            // Use body class as the source of truth (it's controlled by the main toggle)
            const isAuthorMode = bodyIsAuthorMode;

            // Use the appropriate color based on actual mode
            const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';

            // Get publication metadata from the same source as generate.php
            const publicationsResponse = await hoaFetch('<?php echo $url_base; ?>pages/publications.php?primaryColor=' + encodeURIComponent(primaryColor) + '&isAuthorMode=' + isAuthorMode);
            if (!publicationsResponse.ok) {
                throw new Error(`Could not load the publication catalog (HTTP ${publicationsResponse.status}).`);
            }
            const publicationsHTML = await publicationsResponse.text();

            // Create a temporary DOM element to parse the publications HTML
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = publicationsHTML;

            // Extract publication metadata from the .pub-container elements
            const publicationMetadata = {};
            const pubContainers = tempDiv.querySelectorAll('.pub-container');
            const catalogFolderOrder = new Map();
            const catalogEntryOrder = new Map();
            const catalogDocumentOrder = new Map();

            pubContainers.forEach((container, catalogIndex) => {
                const folder = container.dataset.templateFolderName;
                const entry = container.dataset.templateFilename;
                if (folder && !catalogFolderOrder.has(folder)) {
                    catalogFolderOrder.set(folder, catalogIndex);
                }
                if (folder && entry) {
                    catalogEntryOrder.set(`${folder}/${entry}`, catalogIndex);
                }
                const pubId = container.dataset.pubId;
                const pubTitle = container.dataset.pubTitle;
                const generatedDocFolderBase = container.dataset.generatedDocFolderBase;
                if (generatedDocFolderBase && !catalogDocumentOrder.has(generatedDocFolderBase)) {
                    catalogDocumentOrder.set(generatedDocFolderBase, catalogIndex);
                }

                publicationMetadata[generatedDocFolderBase] = {
                    id: pubId,
                    title: pubTitle,
                    subtitle: container.dataset.pubSubtitle || '',
                    author: container.dataset.pubAuthor || '',
                    position: container.dataset.position || '',
                    organization: container.dataset.organization || '',
                    kind: container.dataset.pubKind || 'publication'
                };
            });

            const fileListResult = await getFileList(assn_ID, "");

            if (!fileListResult || fileListResult.error) {
                publicationsDiv.innerHTML = '<p style="text-align:center; font-style:italic;">Could not retrieve publication list.</p>';
                updatePublishButtonState();
                throw new Error(fileListResult.error || "Failed to retrieve file list");
            }

            const topLevelEntries = fileListResult.files;

            // Filter out directories & files that are not publications
            const publications = topLevelEntries.filter(item =>
                item.type === 'directory' &&
                item.name !== "<?php echo rtrim($miscArea, '/'); ?>" &&
                item.name !== "temp" &&
                !(isAuthorMode && item.name.toLowerCase() === 'common_content') && // Shared content library, not a template
                item.name.search("<?php echo $customYAMLfileEnding ?>") === -1 &&
                !item.name.toLowerCase().startsWith('untitled')
            );
            publications.sort((a, b) => {
                const order = isAuthorMode ? catalogFolderOrder : catalogDocumentOrder;
                const aOrder = order.get(a.name) ?? Infinity;
                const bOrder = order.get(b.name) ?? Infinity;
                if (aOrder !== bOrder) return aOrder - bOrder;
                return a.name.localeCompare(b.name);
            });

            if (publications.length === 0) {
                publicationsDiv.innerHTML = '<p style="text-align:center; font-style:italic;">No publications available to publish.</p>';
                if (yamlFormContainer) yamlFormContainer.style.display = 'none';
                updatePublishButtonState();
                return;
            }

            let tableHTML = `
            <div class="publish-table-background">
                <table class="publish-table" style="border-spacing: 10px;">
                    <thead>
                        <tr class="publish-table-header">
                            <th style="font-size: 80%; text-align:left; padding: 8px; border-bottom: 1px solid #fff; width: 100%;">Templates & Content Files</th>
                        </tr>
                    </thead>
                    <tbody>
                        `;
            let index = 0; // Initialize index for loop
            for (const pub of publications) {
                const pubName = pub.name;
                let displayName = pubName;

                // Remove patterns like "01_" from the beginning  
                displayName = displayName.replace(/^\d+[_\s]+/, '');
                displayName = displayName.replace(/[_\-]/g, ' ');

                // Use actual publication metadata from database
                const metadata = publicationMetadata[pubName] || {};

                let publicationTitle = metadata.title || displayName;
                let publicationSubtitle = metadata.subtitle || '';
                let publicationAuthor = metadata.author || '';

                // Build comprehensive author string if position/organization available
                if (metadata.position || metadata.organization) {
                    const authorParts = [publicationAuthor];
                    if (metadata.position) authorParts.push(metadata.position);
                    if (metadata.organization) authorParts.push(metadata.organization);
                    publicationAuthor = authorParts.filter(part => part).join(', ');
                }

                let publicationKind = metadata.kind || 'publication';
                let publicationCellHTML = `<b class="template-list-title">${displayName}</b>`;
                const templateId = pubName.replace(/[^a-zA-Z0-9]/g, '_');
                let defaultMdFile = '';
                const pubDirResult = await getFileList(assn_ID, pubName);

                // Check validation status for this template
                let isValidated = false;
                let validationBadge = '';
                let rowBackgroundColor = '';
                let mdFiles = [];
                let pubDirContents = null; // Declare in broader scope
                let manifestHasVariants = false;
                let manifestVariants = [];
                let primaryPublicationId = '';
                let selectedPublicationId = '';
                let defaultYamlFile = `${pubName}/${pubName}_YAML.yaml`;

                if (pubDirResult && !pubDirResult.error) {
                    pubDirContents = pubDirResult.files; // Assign here
                    mdFiles = pubDirContents.filter(file =>
                        file.type === 'file' &&
                        file.name.toLowerCase().endsWith('.md') &&
                        !file.name.toLowerCase().endsWith('.rmd') &&
                        !file.name.toLowerCase().startsWith('temp_') &&
                        !file.name.toLowerCase().startsWith('customized_') &&
                        !file.name.toLowerCase().startsWith('report_issues in document generation-') &&
                        !file.name.toLowerCase().startsWith('untitled') &&
                        !file.name.toLowerCase().includes(' copy')
                    );

                    // 🆕 PHASE 2: Enhanced include file detection
                    // Also check for files referenced by include() statements
                    const allMdFilesSet = new Set(mdFiles.map(f => f.name));

                    // Check each main .md file for include() statements
                    for (const mdFile of [...mdFiles]) {
                        try {
                            // Load file content to check for includes
                            const fileContent = await loadTemplateContent(pubName + "/" + mdFile.name);
                            if (fileContent) {
                                const includeRegex = /\{include\(([^)]+)\)\s*\}/g;
                                let match;

                                while ((match = includeRegex.exec(fileContent)) !== null) {
                                    let includedFileName = match[1].trim().replace(/^['"]|['"]$/g, '');

                                    // Check if this included file exists in the folder but wasn't already listed
                                    const existsInFolder = pubDirContents.find(f =>
                                        f.type === 'file' &&
                                        f.name === includedFileName &&
                                        f.name.toLowerCase().endsWith('.md')
                                    );

                                    if (existsInFolder && !allMdFilesSet.has(includedFileName)) {
                                        // Add the included file to our list
                                        mdFiles.push(existsInFolder);
                                        allMdFilesSet.add(includedFileName);
                                        console.log(`📝 Added included file to validation list: ${includedFileName}`);
                                    }
                                }
                            }
                        } catch (error) {
                            console.warn(`Could not check includes for ${mdFile.name}:`, error);
                        }
                    }

                    const manifestResult = await getManifestVariantsForTemplate(assn_ID, pubName);
                    manifestHasVariants = !!(
                        manifestResult &&
                        manifestResult.hasManifest &&
                        Array.isArray(manifestResult.publications) &&
                        manifestResult.publications.length > 0
                    );
                    manifestVariants = manifestHasVariants ?
                        manifestResult.publications.filter(v => {
                            if (!v || !v.entry_file) return false;
                            const entry = String(v.entry_file).toLowerCase();
                            if (entry.startsWith('reports/')) return false;
                            if (entry.includes('/reports/')) return false;
                            if (entry.startsWith('report_issues in document generation-')) return false;
                            return true;
                        }) : [];
                    if (isAuthorMode) {
                        manifestVariants.sort((a, b) => {
                            const aOrder = catalogEntryOrder.get(`${pubName}/${a.entry_file}`) ?? Infinity;
                            const bOrder = catalogEntryOrder.get(`${pubName}/${b.entry_file}`) ?? Infinity;
                            return aOrder === bOrder ? 0 : aOrder - bOrder;
                        });
                    }
                    primaryPublicationId = manifestHasVariants ?
                        (manifestResult.manifest?.primary_publication || '') :
                        '';
                    const rememberedId = HOAWorkspaceStorage.getItem(getPublicationVariantStorageKey(assn_ID, pubName));
                    selectedPublicationId = manifestVariants.some(v => v.id === rememberedId) ?
                        rememberedId : primaryPublicationId;

                    if (mdFiles.length > 0) {
                        let defaultEntryName = mdFiles[0].name;
                        if (manifestHasVariants && primaryPublicationId) {
                            const primaryPub = manifestVariants.find(v => v.id === primaryPublicationId);
                            if (primaryPub && primaryPub.entry_file && mdFiles.some(f => f.name === primaryPub.entry_file)) {
                                defaultEntryName = primaryPub.entry_file;
                            }
                        }
                        defaultMdFile = pubName + "/" + defaultEntryName;

                        // 🆕 PHASE 2: Check validation status for template-level display
                        // This determines row background color and overall template status
                        const currentMode = getCurrentModeForStorage();
                        if (currentMode === 'author') {
                            // Check if ANY file in this template is validated
                            let hasValidatedFiles = false;
                            let hasUnvalidatedFiles = false;

                            for (const mdFile of mdFiles) {
                                const filePath = pubName + "/" + mdFile.name;
                                const fileIsValidated = isTemplateValidated(filePath);
                                if (fileIsValidated) {
                                    hasValidatedFiles = true;
                                } else {
                                    hasUnvalidatedFiles = true;
                                }
                            }

                            // Template-level badge based on overall status
                            if (hasValidatedFiles && !hasUnvalidatedFiles) {
                                // All files validated
                                validationBadge = `<span style="
                                    background: #28a745; 
                                    color: white; 
                                    padding: 2px 6px; 
                                    border-radius: 3px; 
                                    font-size: 11px; 
                                    margin-left: 8px;
                                    font-weight: normal;
                                ">✓ ALL VALIDATED</span>`;
                                rowBackgroundColor = 'background: linear-gradient(90deg, #f8fff8 0%, #ffffff 100%);';
                            } else if (hasValidatedFiles && hasUnvalidatedFiles) {
                                // Some files validated
                                validationBadge = `<span style="
                                    background: #007bff; 
                                    color: white; 
                                    padding: 2px 6px; 
                                    border-radius: 3px; 
                                    font-size: 11px; 
                                    margin-left: 8px;
                                    font-weight: normal;
                                ">◐ PARTIALLY VALIDATED</span>`;
                                rowBackgroundColor = 'background: linear-gradient(90deg, #fff5f0 0%, #ffffff 100%);';
                            } else {
                                // No files validated
                                validationBadge = `<span style="
                                    background: #ffc107; 
                                    color: #856404; 
                                    padding: 2px 6px; 
                                    border-radius: 3px; 
                                    font-size: 11px; 
                                    margin-left: 8px;
                                    font-weight: normal;
                                ">⚠ NEEDS VALIDATION</span>`;
                                rowBackgroundColor = 'background: linear-gradient(90deg, #fffdf0 0%, #ffffff 100%);';
                            }
                        }
                    }
                }

                // Add validation badge to publication cell HTML with data attribute for targeted updates
                publicationCellHTML += `<span class="template-validation-badge" data-template-name="${pubName}">${validationBadge}</span>`;

                if (manifestHasVariants && manifestVariants.length > 0) {
                    // Ensure a selected publication id exists.
                    if (!selectedPublicationId || !manifestVariants.some(v => v.id === selectedPublicationId)) {
                        selectedPublicationId = manifestVariants[0].id || '';
                    }

                    const selectedPub = manifestVariants.find(v => v.id === selectedPublicationId) || manifestVariants[0];
                    publicationKind = selectedPub.type || 'publication';
                    if (selectedPub && selectedPub.entry_file) {
                        defaultMdFile = `${pubName}/${selectedPub.entry_file}`;
                        if (selectedPub.yaml_file) {
                            defaultYamlFile = `${pubName}/${selectedPub.yaml_file}`;
                        }
                    }

                    publicationCellHTML += `<div style="font-size: 90%; margin-top: 6px; padding: 6px 8px; border: 1px solid #d7dee8; border-radius: 4px; background: #f7fbff;">`;
                    publicationCellHTML += `<div style="font-weight: 600; margin-bottom: 4px;">Publication variants</div>`;
                    manifestVariants.forEach((variant, idx) => {
                        const vid = variant.id || `variant_${idx}`;
                        const vlabel = variant.label || variant.entry_file || vid;
                        const vlabelAttr = String(vlabel || '').replace(/"/g, '&quot;');
                        const vlabelDisplay = String(vlabel).replace(/_/g, ' ');
                        const entryDisplay = String(variant.entry_file || '').replace(/_/g, ' ');
                        const yamlDisplay = String(variant.yaml_file || '');
                        const vdesc = variant.description ? `<span style="color:#666; font-size: 12px;">${variant.description}</span>` : '';
                        const checked = vid === selectedPublicationId ? 'checked' : '';
                        const fullEntryPath = `${pubName}/${variant.entry_file}`;
                        const vmeta = variant.yaml_file ? `<span style="color:#777; font-size: 11px;">(${entryDisplay} · ${yamlDisplay})</span>` : `<span style="color:#777; font-size: 11px;">(${entryDisplay})</span>`;
                        publicationCellHTML += `
                            <label style="display:flex; align-items:center; gap:6px; margin:4px 0; cursor:pointer;">
                                <input type="radio" style="margin:0; align-self:center;" class="publish-variant-radio" name="pubVariant_${templateId}" value="${vid}" data-template-name="${pubName}" data-entry-file="${variant.entry_file}" data-full-entry-path="${fullEntryPath}" data-yaml-file="${variant.yaml_file || ''}" data-variant-label="${vlabelAttr}" data-pub-kind="${variant.type === 'companion' ? 'companion' : 'publication'}" ${checked}>
                                <span>
                                    <span style="font-weight:600;">${vlabelDisplay}</span> ${vmeta}<br>${vdesc}
                                </span>
                            </label>`;
                    });
                    publicationCellHTML += `</div>`;
                }

                publicationCellHTML += `<div style="font-size: 90%; margin-top: 5px;">`;
                if (mdFiles.length > 0) {
                    publicationCellHTML += `${mdFiles.length} markdown file${mdFiles.length > 1 ? "s" : ""} found.`;

                    // 🆕 SMART BADGING: Parse primary template to identify included files
                    // Only badge files that are actually included in the template
                    let includedFilesSet = new Set();
                    let primaryTemplateFile = null;

                    // Find the primary template file (matches publication name)
                    const expectedPrimaryName = pubName.replace(/_/g, ' ') + '.md';
                    primaryTemplateFile = mdFiles.find(f => f.name === expectedPrimaryName);

                    if (primaryTemplateFile) {
                        try {
                            // Load primary template content
                            const primaryContent = await loadTemplateContent(pubName + "/" + primaryTemplateFile.name);
                            if (primaryContent) {
                                // Parse all include statements: include, includeOnce, require, requireOnce
                                const includeRegex = /\{(include|includeOnce|require|requireOnce)\(\s*["']([^"']+)["']\s*\)\}/g;
                                let match;

                                while ((match = includeRegex.exec(primaryContent)) !== null) {
                                    const includedFileName = match[2].trim();
                                    includedFilesSet.add(includedFileName);
                                    console.log(`📌 Identified included file in ${pubName}: ${includedFileName}`);
                                }
                            }
                        } catch (error) {
                            console.warn(`Could not parse primary template ${pubName}/${primaryTemplateFile.name}:`, error);
                        }
                    }

                    console.log(`📊 ${pubName}: Found ${includedFilesSet.size} included files out of ${mdFiles.length} total markdown files`);

                    // 🌐 STORE INCLUDED FILES GLOBALLY for updateFileValidationBadge to access
                    if (!window.templateIncludedFiles) {
                        window.templateIncludedFiles = new Map();
                    }
                    window.templateIncludedFiles.set(pubName, includedFilesSet);

                    mdFiles.forEach((mdFile, index) => {
                        const filePath = pubName + "/" + mdFile.name; // Relative path for value
                        if (index === 0 && !manifestHasVariants) defaultMdFile = filePath;

                        // Simple file listing without radio buttons
                        publicationCellHTML += `<div class="markdown-file-entry" style="margin-top:3px;">`;

                        let formattedDate = 'N/A';
                        if (mdFile.modified && !isNaN(parseFloat(mdFile.modified)) && isFinite(mdFile.modified)) {
                            try {
                                const date = new Date(parseFloat(mdFile.modified) * 1000);
                                if (!isNaN(date.getTime())) {
                                    formattedDate = date.toLocaleString(undefined, {
                                        year: 'numeric',
                                        month: 'numeric',
                                        day: 'numeric',
                                        hour: 'numeric',
                                        minute: '2-digit'
                                    });
                                } else {
                                    formattedDate = 'Invalid Date';
                                    console.warn(`Date object creation failed for ${mdFile.name}, timestamp: ${mdFile.modified}`);
                                }
                            } catch (e) {
                                console.error(`Error formatting date for ${mdFile.name}:`, e, "Timestamp:", mdFile.modified);
                                formattedDate = 'Date Error';
                            }
                        } else if (mdFile.hasOwnProperty('modified')) {
                            formattedDate = 'Invalid Timestamp';
                            console.warn(`Invalid or missing timestamp for ${mdFile.name}:`, mdFile.modified);
                        }

                        const fileSizeFormatted = typeof formatFileSize === 'function' ? formatFileSize(mdFile.size) : `${mdFile.size} Bytes`;

                        // 🆕 SMART BADGING: Badge included files AND primary template file
                        let fileValidationBadge = '';
                        const currentModeForFile = getCurrentModeForStorage();
                        const isIncludedFile = includedFilesSet.has(mdFile.name);
                        const isPrimaryTemplate = primaryTemplateFile && mdFile.name === primaryTemplateFile.name; // The main template file

                        if (currentModeForFile === 'author' && (isIncludedFile || isPrimaryTemplate)) {
                            // Show badges for primary template AND files that are included
                            const fileIsValidated = isTemplateValidated(filePath);

                            if (fileIsValidated) {
                                fileValidationBadge = `<span style="
                                    background: #28a745; 
                                    color: white; 
                                    padding: 1px 4px; 
                                    border-radius: 2px; 
                                    font-size: 10px; 
                                    margin-left: 6px;
                                    font-weight: normal;
                                    display: inline-block;
                                ">✓</span>`;
                            } else {
                                fileValidationBadge = `<span style="
                                    background: #ffc107; 
                                    color: #856404; 
                                    padding: 1px 4px; 
                                    border-radius: 2px; 
                                    font-size: 10px; 
                                    margin-left: 6px;
                                    font-weight: normal;
                                    display: inline-block;
                                ">⚠</span>`;
                            }
                        }
                        // Note: Files NOT in the template chain get no badge at all

                        // The span containing the text will now naturally wrap and align due to flexbox
                        publicationCellHTML += `<span style="flex-grow: 1;">${mdFile.name} (${fileSizeFormatted}, ${formattedDate})<span class="file-validation-badge" data-file-path="${filePath}">${fileValidationBadge}</span></span>`;
                        publicationCellHTML += `</div>`;
                    });
                } else {
                    publicationCellHTML += `<div style="padding-left:15px; margin-top:3px; font-style:italic;">No Markdown (.md) file found.</div>`;
                    defaultMdFile = ''; // No MD file to publish
                }
                publicationCellHTML += `</div>`;

                // Check for images-md folder and count images
                let imageCount = 0;
                const imagesFolderEntry = pubDirContents ? pubDirContents.find(f => f.type === 'directory' && f.name.toLowerCase() === 'images-md') : null;
                if (imagesFolderEntry) {
                    const imagesDirResult = await getFileList(assn_ID, pubName + "/images-md");
                    if (imagesDirResult && !imagesDirResult.error) {
                        const imagesDirContents = imagesDirResult.files;
                        imageCount = imagesDirContents.filter(f => f.type === 'file').length;
                    }
                }
                publicationCellHTML += `<div style="font-size: 90%; margin-top: 5px;">Publication folder contains ${imageCount > 0 ? imageCount : 'no'} image${imageCount > 1 ? "s" : ""}.</div>`;
                if (isAuthorMode) {
                    publicationCellHTML += `<div class="shared-content-status author-mode-text" style="font-size: 90%; margin-top: 3px;"></div>`;
                }

                // Create action buttons for this template
                const rootMdFile = (defaultMdFile && defaultMdFile.includes('/')) ?
                    defaultMdFile.split('/').pop() :
                    (pubName.replace(/_/g, ' ') + '.md');

                const actionButtonsHTML = `
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <button class="dialog-button" style="padding: 8px; font-size: 13px; width: 100%; box-sizing: border-box; margin: 0; border: 1px solid transparent;" 
                                onclick="openPublicationInfoModal('${pubName}', getSelectedRootMdFileForTemplate('${pubName}', '${rootMdFile}'))" 
                                id="pubInfo_${templateId}">
                            📝 Enter Publication Info
                        </button>
                        <div class="publication-fixed-downloads" hidden style="display:flex; flex-wrap:wrap; gap:8px; border:1px solid #ddd; border-radius:6px; padding:8px; background-color:#f8f9fa; width:100%; box-sizing:border-box;"></div>
                        <div class="publication-render-controls" style="border: 1px solid #ddd; border-radius: 6px; padding: 8px; background-color: #f8f9fa; width: 100%; box-sizing: border-box; margin: 0;">
                            <div class="dropdown" style="width: 100%; margin: 0 0 8px 0;">
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle format-dropdown-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" style="width:100%; text-align:left; display:flex; align-items:center; justify-content:space-between;">
                                    <span class="format-dropdown-label">Select format</span>
                                </button>
                                <div class="dropdown-menu format-dropdown-menu" style="width:100%;">
                                    ${publishFormats.filter(format => ['docx', 'html', 'pdf'].includes(format.value)).map(format => {
                                        const tip = (format.tooltip || format.text || '').replace(/"/g, '&quot;');
                                        return `<a class="dropdown-item" href="javascript:void(0);" data-format="${format.value}" data-toggle="tooltip" data-placement="auto" data-boundary="window" data-original-title="${tip}" title="${tip}">${format.text}</a>`;
                                    }).join('')}
                                </div>
                            </div>
                            <input type="hidden" class="publish-format-select" value="${publishFormats[0]?.value || 'html'}" />
                            <div style="margin: 0 0 6px 0; display: flex; align-items: center; gap: 6px;">
                                <input type="checkbox" class="publication-rebuild-checkbox" id="rebuildPreparation_${templateId}">
                                <label for="rebuildPreparation_${templateId}" style="margin: 0; font-size: 12px; cursor: pointer;"
                                       title="Rerun publication preparation instead of reusing unchanged content. Existing customization and AI tools keep their own cache rules. Each format is always rendered anew.">Rebuild prepared document</label>
                            </div>
                            <div class="author-mode-text" style="margin: 0 0 6px 0; display: flex; align-items: center; gap: 6px;">
                                <input type="checkbox" class="legal-optimization-checkbox" id="legalOpt_${templateId}" style="cursor: pointer; transform: scale(1.1);" data-toggle="tooltip" data-placement="top" title="When checked, optimizes language for a specific jurisdiction before publishing. Uncheck for faster test output without jurisdiction optimization. Your last choice is remembered for this publication.">
                                <label for="legalOpt_${templateId}" style="margin: 0; font-size: 12px; cursor: pointer; color: #555;" data-toggle="tooltip" data-placement="top" title="When checked, optimizes language for a specific jurisdiction before publishing. Uncheck for faster test output without jurisdiction optimization.">Legal optimization</label>
                            </div>
                            <button class="dialog-button button-default" style="padding: 8px; font-size: 13px; width: 100%; box-sizing: border-box; margin: 0 0 8px 0; display: block;" 
                                    onclick="testPublishTemplate('${pubName}', getSelectedRootMdFileForTemplate('${pubName}', '${rootMdFile}'), this.closest('td').querySelector('.legal-optimization-checkbox')?.checked).catch(e => console.error('Error in testPublishTemplate:', e));"
                                    id="testPublish_${templateId}">
                                <span class="author-mode-text">🧪 Test Publish</span>
                                <span class="normal-mode-text">📄 Publish</span>
                            </button>
                            ${CURRENT_USER_IS_ADMIN ? `
                            <button class="dialog-button author-mode-text" style="padding: 4px; font-size: 12px; width: 100%; box-sizing: border-box; margin: 0 0 8px 0; display: block;"
                                    onclick="viewOptimizationReport('${pubName}')"
                                    id="viewOptimizationReport_${templateId}"
                                    data-toggle="tooltip"
                                    data-placement="top"
                                    data-original-title="Shows the composition/AI optimization report from the most recent Test Publish run.">
                                📊 Optimization Report
                            </button>
                            ` : ''}
                            <div style="display: flex; gap: 8px; width: 100%;">
                                <button class="dialog-button" style="padding: 4px; font-size: 12px; box-sizing: border-box; flex: 1; margin: 0;" 
                                        onclick="previewTemplate('${pubName}', getSelectedRootMdFileForTemplate('${pubName}', '${rootMdFile}'))" 
                                        id="preview_${templateId}">
                                    👁️ Preview
                                </button>
                                <button class="dialog-button" style="padding: 4px; font-size: 12px; box-sizing: border-box; flex: 1; margin: 0;" 
                                        onclick="downloadTemplate('${pubName}', getSelectedRootMdFileForTemplate('${pubName}', '${rootMdFile}'))" 
                                        id="download_${templateId}">
                                    <i class="fas fa-file-arrow-down" style="font-size: 14px;"></i> Download
                                </button>
                            </div>
                        </div>
                        <div class="publication-fixed-readiness" hidden style="font-size:12px; color:#555;"></div>
                        <div style="display: flex; gap: 6px;">
                        <button class="dialog-button button-default author-mode-text" style="padding: 8px; font-size: 13px; flex: 1; min-width: 0; background: #28a745; color: white; box-sizing: border-box; margin: 0; border: 1px solid transparent;"
                            onclick="packageAndPublishTemplate('${pubName}', getSelectedRootMdFileForTemplate('${pubName}', '${rootMdFile}'))" 
                                id="package_${templateId}" disabled
                                data-toggle="tooltip"
                                data-placement="bottom"
                                data-original-title="Once you have successfully Test Published for both the HTML and PDF formats, this button will be enabled">
                            📦 Publish…
                        </button>
                        <button class="dialog-button button-default author-mode-text author-unpublish" style="padding: 8px; font-size: 13px; flex: 1; min-width: 0; background: #28a745; color: white; box-sizing: border-box; margin: 0; border: 1px solid transparent;" type="button" disabled
                            onclick="HOAAuthorPublication.openWithdrawal(this.closest('tr'))">Unpublish…</button>
                        </div>
                        <small class="author-catalog-status author-mode-text" role="status"></small>
                    </div>
                `;

                tableHTML += `<tr data-pub-name="${pubName}" 
                    data-pub-kind="${publicationKind === 'companion' ? 'companion' : 'publication'}"
                    data-pub-title="${publicationTitle}"
                    data-pub-subtitle="${publicationSubtitle}" 
                    data-pub-author="${publicationAuthor}"
                    data-selected-md-file="${defaultMdFile || (pubName + '/' + rootMdFile)}" 
                    data-selected-yaml-file="${defaultYamlFile}"
                    data-selected-publication-id="${selectedPublicationId || ''}"
                    data-template-id="${templateId}"
                    style="border-bottom: 5px solid #183F71; background: ${rowBackgroundColor};">
                <td style="vertical-align: top; text-align: left; padding: 10px;">
                    <div class="template-row-container">
                        <div class="template-row-main">
                            <div class="template-info-area">
                                ${publicationCellHTML}
                            </div>
                            <div class="template-buttons-area">
                                ${actionButtonsHTML}
                            </div>
                        </div>
                        <div id="template-status-${templateId}" class="template-status-area">
                            <!-- Status messages will appear here -->
                        </div>
                    </div>
                </td>
            </tr>`;
            }
            tableHTML += `</tbody></table></div>`;
            publicationsDiv.innerHTML = tableHTML;
            // --- End of placeholder table building ---

            if (errMsgEl && errMsgEl.innerHTML.includes('Loading publications...')) errMsgEl.innerHTML = "";

            // Initialize format dropdowns with tooltips and events
            initFormatDropdowns();
            bindPublicationVariantSelectionHandlers();
            document.querySelectorAll('#publish_publications_table tr[data-pub-name]').forEach(restoreLegalOptimizationPreference);

            // Template row buttons don't require selection restoration - each button works independently

            // Template row buttons handle their own events - no global radio button listeners needed

            // Template row buttons handle their own markdown file selection - no radio button listeners needed

            // Add format change listeners
            document.querySelectorAll('#publish_publications_table .publish-format-select').forEach(select => {
                select.addEventListener('change', async function() {
                    console.log('Format changed to:', this.value);
                    document.getElementById('format_properties').innerHTML = " for " + this.value + " format";

                    const row = this.closest('tr');
                    const checkbox = row ? row.querySelector('.publish-select-checkbox') : null;
                    const publicationName = row ? row.dataset.pubName : null;

                    // Get the previous format before saving
                    const previousFormat = this.dataset.previousFormat || this.value;

                    // IMPORTANT: First save current form values with the previous format
                    if (checkbox && checkbox.checked && publicationName &&
                        document.getElementById('yamlEditorControlsContainer').classList.contains('yaml-form-visible')) {
                        await saveYamlChanges(document.getElementById('yamlEditorControlsContainer'),
                            fields.assn_ID.value,
                            document.getElementById('publish_pubGenErrMsg'));
                    }

                    // Update the stored previous format for next time
                    this.dataset.previousFormat = this.value;

                    // Save preferred format to YAML
                    if (publicationName) {
                        try {
                            await saveIndividualYamlField(
                                fields.assn_ID.value,
                                publicationName,
                                'preferred_format',
                                this.value
                            );
                            console.log(`✅ Saved preferred format: ${this.value} for ${publicationName}`);
                        } catch (error) {
                            console.error('❌ Error saving preferred format:', error);
                        }
                    }

                    // Update conditional fields visibility based on new format
                    updateConditionalFieldsVisibility();

                    // Update Preview/Download button states based on new format
                    const templateId = row.dataset.templateId;
                    if (templateId) {
                        await updatePreviewDownloadButtonStates(templateId);
                    }

                    // Template row buttons don't need format selection saving - handled individually

                    // Now load values for the new format
                    if (checkbox && checkbox.checked && publicationName) {
                        const selectedFile = row.dataset.selectedMdFile;
                        if (selectedFile) {
                            await loadYamlPropertiesToForm(fields.assn_ID.value, publicationName, selectedFile);
                        }
                    }


                });
            });

            // Restore saved format preferences for all templates
            await restoreFormatPreferences(assn_ID);

            updatePublishButtonState();

            // Call conditional field visibility update after loading
            updateConditionalFieldsVisibility();

            // Add TOC checkbox change listener
            document.getElementById('yamlToc')?.addEventListener('change', async function() {
                // Update conditional fields when TOC checkbox changes
                updateConditionalFieldsVisibility();

                // Auto-save when TOC changes
                const propsContainer = document.getElementById('yamlEditorControlsContainer');
                const errMsgEl = document.getElementById('publish_pubGenErrMsg');
                if (propsContainer.classList.contains('yaml-form-visible')) {
                    await saveYamlChanges(propsContainer, fields.assn_ID.value, errMsgEl);
                }
            });

            // Add TOC separate checkbox change listener
            document.getElementById('yamlTocSeparate')?.addEventListener('change', function() {
                // No additional logic needed, handled by form change listeners
            });

            // Add TOC float checkbox change listener
            document.getElementById('yamlTocFloat')?.addEventListener('change', async function() {
                updateConditionalFieldsVisibility(); // Update dependent field states

                // Auto-save when TOC float changes
                const propsContainer = document.getElementById('yamlEditorControlsContainer');
                const errMsgEl = document.getElementById('publish_pubGenErrMsg');
                if (propsContainer.classList.contains('yaml-form-visible')) {
                    await saveYamlChanges(propsContainer, fields.assn_ID.value, errMsgEl);
                }
            });

            // Add section numbering checkbox change listener
            document.getElementById('yamlSectionNumbering')?.addEventListener('change', async function() {
                updateConditionalFieldsVisibility(); // Update dependent field states

                // Auto-save when section numbering changes
                const propsContainer = document.getElementById('yamlEditorControlsContainer');
                const errMsgEl = document.getElementById('publish_pubGenErrMsg');
                if (propsContainer.classList.contains('yaml-form-visible')) {
                    await saveYamlChanges(propsContainer, fields.assn_ID.value, errMsgEl);
                }
            });

            // Add event listeners for all section-related fields
            document.getElementById('sectionHdgLabel')?.addEventListener('change', function() {
                // No additional logic needed, handled by form change listeners
            });

            document.getElementById('sectionHdgSep')?.addEventListener('change', function() {
                // No additional logic needed, handled by form change listeners
            });

            document.getElementById('sectionHdgSize')?.addEventListener('change', function() {
                // No additional logic needed, handled by form change listeners
            });

            document.getElementById('sectionHdgStyle')?.addEventListener('change', function() {
                // No additional logic needed, handled by form change listeners
            });

            // Add event listeners for author fields to update preview
            document.getElementById('yamlAuthor')?.addEventListener('input', updateAuthorPreview);
            document.getElementById('yamlAuthorPrefix')?.addEventListener('input', updateAuthorPreview);
            document.getElementById('yamlAuthorSuffix')?.addEventListener('input', updateAuthorPreview);
            document.getElementById('yamlAuthorPosition')?.addEventListener('input', updateAuthorPreview);
            document.getElementById('yamlAuthorOrganization')?.addEventListener('input', updateAuthorPreview);

            if (yamlFormContainer.style.display !== 'none' && !document.querySelector("#publish_publications_table .publish-select-checkbox:checked")) {
                await loadYamlPropertiesToForm(null, null, null);
            }

            if (yamlFormContainer.style.display !== 'none' && !document.querySelector("#publish_publications_table .publish-select-checkbox:checked")) {
                await loadYamlPropertiesToForm(null, null, null);
            }

            updatePublishButtonState(); // Update Publish button state after loading publications

            // Check for HTML/PDF files and enable Package & Publish buttons
            await updateAllPackagePublishButtonStates();

            // Check for format-specific files and enable Preview/Download buttons
            await updateAllPreviewDownloadButtonStates();
            if (document.body.classList.contains('author-mode')) {
                await HOAAuthorPublication.refreshStatuses();
                HOASharedContent.refresh();
            }

            updateConditionalFieldsVisibility(); // Call conditional field visibility
            updateTestProfileVisibility(); // Update test profile section visibility

            if (yamlFormContainer.style.display !== 'none' && !document.querySelector("#publish_publications_table .publish-select-checkbox:checked")) {
                await loadYamlPropertiesToForm(null, null, null); // Explicitly hide if no checkbox is checked initially
            }

            // Load the form for the available publications (template row buttons handle individual selections)
            await handleSelectionChangeForYamlForm();

            addFormChangeListeners();

            // Update button visibility based on author/normal mode
            updateAuthorModeVisibility();

            // 📦 SMART CACHING: Cache the successful template data
            if (publicationsDiv && publicationsDiv.innerHTML && !publicationsDiv.innerHTML.includes('Failed to load')) {
                const publicationListHash = generatePublicationListHash(publications);
                cacheTemplateData(publicationsDiv.innerHTML, assn_ID, isAuthorMode, publicationListHash);
            }

        } catch (error) {
            console.error("Error loading publications for publishing:", error);
            publicationsDiv.innerHTML = `<p style="text-align:center; color:red;">Failed to load publications: ${error.message}</p>`;
            if (yamlFormContainer) yamlFormContainer.style.display = 'none';
            updatePublishButtonState();
        }
    }

    /**
     * Alias for backward compatibility - now points to smart wrapper
     */
    const loadPublicationsForPublishing = loadPublicationsForPublishingSmart;

    /**
     * Force reload templates (invalidates cache and reloads)
     * Use when you know templates have changed
     */
    function forceReloadTemplates() {
        console.log('🔄 Forcing template reload...');
        invalidateTemplateCache();
        return loadPublicationsForPublishingSmart(true);
    }

    /**
     * Hook for file operations that might affect templates
     * Call this when templates are created, deleted, or modified
     */
    function onTemplateChanged() {
        console.log('📝 Template changed detected - invalidating cache');
        invalidateTemplateCache();
    }

    // Expose cache invalidation for external use (e.g., file operations from edit.php)
    window.onTemplateChanged = onTemplateChanged;
    window.forceReloadTemplates = forceReloadTemplates;

    function addFormatChangeListeners() {
        document.querySelectorAll('#publish_publications_table .publish-format-select').forEach(select => {
            select.addEventListener('change', async function() {
                const row = this.closest('tr');
                const checkbox = row ? row.querySelector('.publish-select-checkbox') : null;
                const pubName = row ? row.dataset.pubName : null;

                // If this publication is currently selected for YAML editing, reload its YAML
                const yamlContainer = document.getElementById('yamlEditorControlsContainer');
                const currentlySelectedPub = yamlContainer ? yamlContainer.dataset.currentPubName : null;


                if (pubName && pubName === currentlySelectedPub) {
                    console.log(`Format changed for ${pubName} to ${this.value}, reloading YAML...`);

                    // Get the markdown file for this publication from row data
                    let selectedMdFile = row.dataset.selectedMdFile;

                    if (selectedMdFile) {
                        // Reload YAML properties with new format
                        await loadYamlPropertiesToForm(fields.assn_ID.value, pubName, selectedMdFile);
                    }
                }

            });
        });
    }

    function updatePublishButtonState() {
        const publishButton = document.getElementById('publish_docs_button');
        if (!publishButton) {
            return;
        }

        // In the new template row approach, check if any publications are available
        const publicationRows = document.querySelectorAll('#publish_publications_table tr[data-pub-name]');

        if (publicationRows.length > 0) {
            publishButton.removeAttribute('disabled');
            publishButton.title = 'Click to publish documents using template row buttons below';
        } else {
            publishButton.setAttribute('disabled', 'true');
            publishButton.title = 'No publications available';
        }
    }

    // Save YAML changes to appropriate destination
    async function saveYamlChanges(propsContainer, assn_ID, errMsgEl) {
        const activePubNameForProps = propsContainer.dataset.currentPubName;
        const activeYamlFileForProps = propsContainer.dataset.currentYamlFile;
        const originalYamlObjectString = propsContainer.dataset.originalYamlObject;

        if (!activePubNameForProps || !activeYamlFileForProps || !propsContainer.classList.contains('yaml-form-visible')) {
            return {
                success: true,
                message: 'No active YAML form to save.'
            };
        }

        // Get the currently selected format from the publication's row
        const pubRow = document.querySelector(`tr[data-pub-name="${activePubNameForProps}"]`);
        const formatSelect = pubRow ? pubRow.querySelector('.publish-format-select') : null;
        const selectedFormat = formatSelect ? formatSelect.value : 'html';
        const selectedFormatKey = PUBLISH_CONFIG.supported_formats[selectedFormat]?.format || 'html_document';
        console.log(`Saving properties for format: ${selectedFormat} (key: ${selectedFormatKey})`);

        try {
            // Parse original YAML
            let originalYaml = JSON.parse(originalYamlObjectString || '{}');
            if (typeof originalYaml !== 'object' || originalYaml === null) originalYaml = {};

            // Deep clone the original object to preserve all data
            const yamlOutputObject = JSON.parse(JSON.stringify(originalYaml));

            // Get current form values
            const formValues = {
                title: getElementValue('yamlTitle').trim(),
                subtitle: getElementValue('yamlSubtitle').trim(),
                description: getElementValue('yamlDescription').trim(),
                author: getElementValue('yamlAuthor').trim(),
                authorPrefix: getElementValue('yamlAuthorPrefix').trim(),
                authorSuffix: getElementValue('yamlAuthorSuffix').trim(),
                authorPosition: getElementValue('yamlAuthorPosition').trim(),
                authorOrganization: getElementValue('yamlAuthorOrganization').trim(),
                authorByline: getElementValue('yamlAuthorPreview').trim(), // Computed author display string
                authorOmitBylinePermission: getCheckboxValue('yamlAuthorOmitBylinePermission'),
                date: getElementValue('yamlDate').trim(),
                titlePage: getCheckboxValue('yamlTitlePage'),
                toc: getCheckboxValue('yamlToc'),
                tocSeparate: getCheckboxValue('yamlTocSeparate'),
                tocDepth: parseInt(getElementValue('yamlTocLevels', '3'), 10) || 3,
                tocFloat: getCheckboxValue('yamlTocFloat'),
                indexEnabled: getCheckboxValue('yamlIndexEnabled'),
                indexColumns: parseInt(getElementValue('yamlIndexColumns', '2'), 10) || 2,
                indexHeadings: getCheckboxValue('yamlIndexHeadings'),
                sectionNumbering: getCheckboxValue('yamlSectionNumbering'),
                sectionHdgLabel: getElementValue('sectionHdgLabel', 'Section'),
                sectionHdgSep: getElementValue('sectionHdgSep', ':\\_'),
                sectionHdgSize: getElementValue('sectionHdgSize', 'normal'),
                sectionHdgStyle: getElementValue('sectionHdgStyle', 'normal')
            };

            // --- SAVING LOGIC ---
            // 1. Update GLOBAL properties at the top level (except sectionator)
            yamlOutputObject.title = formValues.title;
            yamlOutputObject.subtitle = formValues.subtitle;
            yamlOutputObject.description = formValues.description;
            yamlOutputObject.author = formValues.author;
            yamlOutputObject.author_prefix = formValues.authorPrefix;
            yamlOutputObject.author_suffix = formValues.authorSuffix;
            yamlOutputObject.author_position = formValues.authorPosition;
            yamlOutputObject.author_organization = formValues.authorOrganization;
            yamlOutputObject.author_byline = formValues.authorByline;
            yamlOutputObject.author_omit_byline_permission = !!formValues.authorOmitBylinePermission;
            yamlOutputObject.date = formValues.date;
            yamlOutputObject.titlepage = formValues.titlePage;

            // Write index block at top level (like sectionator — not format-specific)
            yamlOutputObject.index = {
                enabled: formValues.indexEnabled,
                columns: formValues.indexColumns,
                headings: formValues.indexHeadings,
                heading_style: (yamlOutputObject.index && yamlOutputObject.index.heading_style) || ''
            };

            // Initialize sectionator object if needed
            if (!yamlOutputObject.sectionator) yamlOutputObject.sectionator = {};

            // Get format base name without version number
            const formatBase = selectedFormat.replace(/\d+$/, '');
            const formatPrefix = formatBase + ':';

            // Ensure there are global defaults if this is the first time setting parameters
            if (!yamlOutputObject.sectionator.numbering &&
                !Object.keys(yamlOutputObject.sectionator).some(k => k.endsWith(':numbering'))) {
                yamlOutputObject.sectionator.numbering = formValues.sectionNumbering;
            }

            if (!yamlOutputObject.sectionator.hdg_label &&
                !Object.keys(yamlOutputObject.sectionator).some(k => k.endsWith(':hdg_label'))) {
                yamlOutputObject.sectionator.hdg_label = formValues.sectionHdgLabel;
            }

            if (!yamlOutputObject.sectionator.hdg_sep &&
                !Object.keys(yamlOutputObject.sectionator).some(k => k.endsWith(':hdg_sep'))) {
                yamlOutputObject.sectionator.hdg_sep = formValues.sectionHdgSep;
            }

            if (!yamlOutputObject.sectionator.hdg_label_size &&
                !Object.keys(yamlOutputObject.sectionator).some(k => k.endsWith(':hdg_label_size'))) {
                yamlOutputObject.sectionator.hdg_label_size = formValues.sectionHdgSize;
            }

            if (!yamlOutputObject.sectionator.hdg_label_style &&
                !Object.keys(yamlOutputObject.sectionator).some(k => k.endsWith(':hdg_label_style'))) {
                yamlOutputObject.sectionator.hdg_label_style = formValues.sectionHdgStyle;
            }

            // Remove any format-specific sectionator blocks from output sections
            Object.keys(yamlOutputObject.output || {}).forEach(formatKey => {
                if (yamlOutputObject.output[formatKey] && yamlOutputObject.output[formatKey].sectionator) {
                    delete yamlOutputObject.output[formatKey].sectionator;
                }
            });

            // Ensure all supported formats have format-specific parameters
            const allFormats = ['pdf', 'html', 'docx', 'tex'];
            allFormats.forEach(otherFormat => {
                // Process all formats (including current format)

                // Ensure format-specific parameters exist or update them
                if (otherFormat === formatBase) {
                    // For current format, always update with form values
                    yamlOutputObject.sectionator[`${otherFormat}.numbering`] = formValues.sectionNumbering;
                    yamlOutputObject.sectionator[`${otherFormat}.hdg_label`] = formValues.sectionHdgLabel;
                    yamlOutputObject.sectionator[`${otherFormat}.hdg_sep`] = formValues.sectionHdgSep;
                    yamlOutputObject.sectionator[`${otherFormat}.hdg_label_size`] = formValues.sectionHdgSize;
                    yamlOutputObject.sectionator[`${otherFormat}.hdg_label_style`] = formValues.sectionHdgStyle;
                } else {
                    // For other formats, only add if missing
                    if (yamlOutputObject.sectionator[`${otherFormat}.numbering`] === undefined) {
                        yamlOutputObject.sectionator[`${otherFormat}.numbering`] =
                            yamlOutputObject.sectionator.numbering !== undefined ?
                            yamlOutputObject.sectionator.numbering : formValues.sectionNumbering;
                    }
                    // ... other parameters for other formats ...
                }
            }); // Remove any format-specific sectionator blocks from output sections
            Object.keys(yamlOutputObject.output || {}).forEach(formatKey => {
                if (yamlOutputObject.output[formatKey] && yamlOutputObject.output[formatKey].sectionator) {
                    delete yamlOutputObject.output[formatKey].sectionator;
                }
            });
            const outputBlock = yamlOutputObject.output[selectedFormatKey];
            // Save overridable properties to the specific format block
            // Only add titlepage for formats that support it (pdf, latex)
            // Always add these standard properties
            outputBlock.toc = formValues.toc;
            savePublicationTocSetting(yamlOutputObject, formValues.toc);
            outputBlock.toc_depth = formValues.tocDepth;

            // Handle properties that are only valid for certain formats to avoid errors
            // Handle properties that are only valid for certain formats to avoid errors
            if (selectedFormatKey === 'html_document') {
                if (formValues.tocFloat) {
                    outputBlock.toc_float = {
                        collapsed: false,
                        smooth_scroll: true
                    };
                } else {
                    delete outputBlock.toc_float;
                }
            } else if (selectedFormatKey === 'pdf_document' || selectedFormatKey === 'latex_document') {
                delete outputBlock.toc_float; // Not valid for PDF/latex
                delete outputBlock['toc-own-page']; // Not valid for PDF/latex
                delete outputBlock.titlepage; // Not valid for PDF/latex
            } else if (selectedFormatKey === 'rtf_document') {
                delete outputBlock.toc; // Not valid for rtf
                delete outputBlock['toc-own-page'];
                delete outputBlock.titlepage;
            } else {
                // For other formats (e.g., word_document), remove properties that don't apply
                delete outputBlock.toc_float;
                delete outputBlock['toc-own-page'];
                delete outputBlock.titlepage;
            }

            // Convert the final object back to a YAML string
            const yamlStringToSend = "---\n" + jsyaml.dump(yamlOutputObject, {
                indent: 2,
                lineWidth: -1,
                sortKeys: false,
                skipInvalid: true,
                noRefs: true
            }) + "\n---";

            // Save the string to the _YAML.yaml file
            const saveFormData = new FormData();
            saveFormData.append('action', 'saveYamlString');
            saveFormData.append('assn_ID', assn_ID);
            saveFormData.append('yamlFileRelativePath', activeYamlFileForProps);
            saveFormData.append('yamlContentString', yamlStringToSend);
            appendExplicitModeFlags(saveFormData);

            const updateResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: saveFormData
            });

            const updateResult = await updateResponse.json();

            if (updateResult.success) {
                // Update the original object in the dataset to reflect the saved state
                propsContainer.dataset.originalYamlObject = JSON.stringify(yamlOutputObject);
                return {
                    success: true,
                    message: 'YAML properties saved.'
                };
            } else {
                if (errMsgEl) errMsgEl.innerHTML += `<b>Failed to save properties: ${updateResult.message}</b><br>`;
                return {
                    success: false,
                    message: updateResult.message
                };
            }

        } catch (error) {
            console.error("Error saving YAML changes:", error);
            if (errMsgEl) errMsgEl.innerHTML += `<b>Error saving properties: ${error.message}</b><br>`;
            return {
                success: false,
                message: error.message
            };
        }
    }

    async function ensureYamlExists(assn_ID, publicationName, markdownFilePath = '') {
        const yamlPathToFetch = markdownFilePath ? resolveYamlPathForMarkdown(markdownFilePath) : getSelectedYamlPathForTemplate(publicationName);

        // Check if the YAML file exists and create it if it doesn't
        const formData = new FormData();
        formData.append('assn_ID', assn_ID);
        formData.append('action', 'initializeYamlData');
        formData.append('yamlFileRelativePath', yamlPathToFetch);
        appendExplicitModeFlags(formData);

        // Pass metadata for template creation
        const currentRow = document.querySelector(`#publish_publications_table tbody tr[data-pub-name="${publicationName}"]`);
        formData.append('publicationTitle', currentRow?.dataset.pubTitle || publicationName);
        formData.append('publicationSubtitle', currentRow?.dataset.pubSubtitle || '');
        formData.append('publicationAuthor', currentRow?.dataset.pubAuthor || '');

        try {
            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Failed to initialize publication YAML.');
            }
            return true;
        } catch (error) {
            console.error("Error ensuring YAML file exists:", error);
            throw error;
        }
    }

    // getSelectedPublication() function removed - template row approach doesn't use radio button selection

    // Prepare file for conversion
    function isPublicationPreparationRebuildRequested(markdownFile) {
        const templateId = markdownFile.split('/')[0].replace(/[^a-zA-Z0-9]/g, '_');
        return document.getElementById(`rebuildPreparation_${templateId}`)?.checked === true ||
            window.FORCE_BYPASS_CACHE === true || !!window.HOA_CONFIG?.validationForceFresh;
    }

    function capturePublicationPreparationState(aiEnabled) {
        const authorMode = getCurrentModeForStorage() === 'author';
        const profile = getSelectedTestProfile();
        if (typeof formsdata !== 'object' || formsdata === null) {
            throw new Error('The profile form is not loaded. Reload the page before publishing.');
        }
        const profileInputs = {};
        for (const section of Object.values(formsdata)) {
            if (!section || typeof section !== 'object') continue;
            for (const [key, field] of Object.entries(section)) {
                if (key.startsWith('section') || key.startsWith('setup') || key.startsWith('_') || key.startsWith('pub_')) continue;
                if (field && typeof field === 'object' && 'value' in field) {
                    profileInputs[key] = field;
                }
            }
        }
        const profileValues = {};
        // formsdata owns profile inputs; fields also contains template-created let() variables.
        for (const key of Object.keys(profileInputs).sort()) {
            const field = profileInputs[key];
            profileValues[key] = {
                value: field.value,
                ...(String(field.type).startsWith('checkbox') ? {
                    options: field.options
                } : {})
            };
        }
        if (!Object.prototype.hasOwnProperty.call(profileValues, 'assn_ID')) {
            throw new Error('The association profile is not loaded. Reload the page before publishing.');
        }
        return JSON.parse(JSON.stringify({
            context: {
                profileAssociationId: extractAssociationIdFromProfileFilename(profile?.filename) || fields.assn_ID.value,
                profileFilename: profile?.filename || '',
                fields: profileValues,
                aiEnabled,
                configuration: window.HOA_CONFIG || {}
            },
            fileOperationID: authorMode ? getAuthorID() : fields.assn_ID.value,
            authorMode
        }));
    }

    function assertPublicationPreparationState(previousState) {
        const currentState = capturePublicationPreparationState(previousState.context.aiEnabled);
        if (previousState.authorMode !== currentState.authorMode ||
                previousState.fileOperationID !== currentState.fileOperationID ||
                JSON.stringify(previousState.context) !== JSON.stringify(currentState.context)) {
            throw new Error('The profile or preparation settings changed during publishing. Publish again with the current settings.');
        }
    }

    function publicationProfileFingerprint() {
        return JSON.stringify(Object.fromEntries(
            Object.entries(fields).filter(([name]) => !name.startsWith('pub_'))
                .map(([name, field]) => [name, expressionFieldValue(field)])
        ));
    }

    async function requestPublicationAssemblyCache(markdownFile, aiEnabled, previousState = null, processedContent = null) {
        if (previousState) {
            assertPublicationPreparationState(previousState);
            if (previousState.context.aiEnabled !== aiEnabled) {
                throw new Error('The profile or preparation settings changed during publishing. Publish again with the current settings.');
            }
        }
        const state = previousState || capturePublicationPreparationState(aiEnabled);
        const fd = new FormData();
        fd.append('action', 'publicationPreparationCache');
        fd.append('assn_ID', state.fileOperationID);
        fd.append('markdownFileRelativePath', markdownFile);
        fd.append('preparationContext', JSON.stringify(state.context));
        fd.append('operation', processedContent === null ? 'read' : 'store');
        fd.append('forceRebuild', isPublicationPreparationRebuildRequested(markdownFile) ? 'true' : 'false');
        if (processedContent !== null) {
            fd.append('fingerprint', state.fingerprint);
            fd.append('processedContent', processedContent);
        }
        appendExplicitModeFlags(fd, state.authorMode);
        const response = await hoaFetch(FILE_UTILS_URL, {
            method: 'POST',
            body: fd
        });
        let result;
        try {
            result = await response.json();
        } catch (error) {
            console.error('Publication preparation returned an invalid response:', error);
            throw new Error(`Could not verify prepared publication inputs (HTTP ${response.status}). Please retry and check the server log if the problem persists.`);
        }
        if (!response.ok || result.success !== true) {
            throw new Error(result.message || `Could not verify prepared publication inputs (HTTP ${response.status}).`);
        }
        return {
            ...state,
            ...result
        };
    }

    async function prepareFileForConversion(pub, propsContainer, assn_ID, options = {}) {
        const fileDetails = getFileDetails(pub.markdownFile);
        const publicationName = fileDetails.dirName;
        const authorModeActive = getCurrentModeForStorage() === 'author';
        const startingProfile = publicationProfileFingerprint();
        const stateAbbr = String(fields.state_abbr?.value || '');

        const selectedYamlFileForMdSource = options.yamlPath || resolveYamlPathForMarkdown(pub.sourceMarkdownFile || pub.markdownFile) || `${publicationName}/${publicationName}_YAML.yaml`;
        const sourceDetails = getFileDetails(pub.sourceMarkdownFile || pub.markdownFile);
        const nonce = crypto.randomUUID().replace(/-/g, '');
        const generatedRmdOutputPath = options.outputRmdPath || `${fileDetails.dirName}/temp_hoakit_${nonce}_${sourceDetails.baseName}${PUBLISH_CONFIG.temp_suffixes.generated}`;

        // Read the selected publication afresh so profile switches and YAML edits cannot
        // reuse another publication's resolved metadata. This copy is never saved.
        const metadataFormData = new FormData();
        metadataFormData.append('action', 'getYamlData');
        metadataFormData.append('assn_ID', assn_ID);
        metadataFormData.append('yamlFileRelativePath', selectedYamlFileForMdSource);
        appendExplicitModeFlags(metadataFormData, authorModeActive);
        const metadataResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
            method: 'POST',
            body: metadataFormData
        });
        const metadataResult = await metadataResponse.json();
        if (!metadataResponse.ok || !metadataResult.success || typeof metadataResult.data !== 'string') {
            throw new Error(metadataResult.message || 'Failed to load publication metadata.');
        }
        const yamlText = metadataResult.data.trim()
            .replace(/^---[ \t]*\r?\n/, '')
            .replace(/\r?\n---[ \t]*$/, '');
        const runtimeYaml = jsyaml.load(yamlText, {
            schema: jsyaml.CORE_SCHEMA
        });
        if (!runtimeYaml || typeof runtimeYaml !== 'object' || Array.isArray(runtimeYaml)) {
            throw new Error('Publication YAML must contain a metadata object.');
        }
        let resolvedMetadata = null;
        if (runtimeYaml.customized !== false && runtimeYaml.customize !== false) {
            resolvedMetadata = await evaluatePublicationMetadataFields(runtimeYaml, selectedYamlFileForMdSource);
            if (publicationProfileFingerprint() !== startingProfile) {
                throw new Error('The profile changed while preparing the publication. Please publish again.');
            }
            for (const key of Object.keys(runtimeYaml)) {
                if (Object.prototype.hasOwnProperty.call(resolvedMetadata, key)) {
                    runtimeYaml[key] = resolvedMetadata[key];
                }
            }
        }

        let runtimeCoverPatches = null;
        if (resolvedMetadata && runtimeYaml.cover_enabled !== false && ['pdf', 'html', 'docx'].includes(pub.format)) {
            const cover = runtimeYaml.cover || {};
            const back = runtimeYaml.cover_back_enabled === true && Array.isArray(runtimeYaml.cover_pages) ?
                runtimeYaml.cover_pages.find(page => page?.id === 'back') : null;
            const sources = {
                front: cover.output_svg || (cover.template ? `cover/${String(cover.template).split('/').pop()}` : ''),
                back: back?.output_svg || ''
            };
            const rawFields = () => Object.fromEntries(Object.entries(fields).map(([name, field]) =>
                [name, expressionFieldValue(field)]));
            const profileData = JSON.parse(JSON.stringify(rawFields()));
            const coverFieldFingerprint = JSON.stringify(profileData);
            const evaluateText = async input => {
                const text = String(input ?? '');
                let result = '';
                let offset = 0;
                for (const expression of findBalancedExpressions(text)) {
                    if (expression.isIncomplete) throw new Error(`Cover text has an incomplete expression: ${expression.fullMatch}`);
                    const evaluated = await evaluateExpression(expression.innerExpression, profileData);
                    if (!evaluated.success) throw new Error(`Cover text: ${evaluated.error || 'Expression evaluation failed'}`);
                    result += text.slice(offset, expression.startIndex) + String(evaluated.value ?? '');
                    offset = expression.endIndex;
                }
                return result + text.slice(offset);
            };
            const values = {
                title: Object.hasOwn(runtimeYaml, 'title') ? resolvedMetadata.title : (cover.title || ''),
                subtitle: Object.hasOwn(runtimeYaml, 'subtitle') ? resolvedMetadata.subtitle : (cover.subtitle || ''),
                firm: runtimeYaml.firm ?? '',
                date: Object.hasOwn(runtimeYaml, 'date') ? resolvedMetadata.date : (cover.date || ''),
                author: resolvedMetadata.author || '',
                position: resolvedMetadata.author_position || '',
                byline: resolvedMetadata.author_complete ||
                    buildAuthorDisplayString(resolvedMetadata.author_prefix || '', resolvedMetadata.author || '',
                        resolvedMetadata.author_suffix || '', resolvedMetadata.author_position || '',
                        resolvedMetadata.author_organization || '')
            };
            const fileUserId = authorModeActive ? getAuthorID() : assn_ID;
            if (!fileUserId) throw new Error('The publication workspace is not available for cover rendering.');
            if (!fileDetails.dirName || fileDetails.dirName.split('/').some(part => !part || part === '.' || part === '..')) {
                throw new Error('The publication folder is invalid.');
            }
            const area = authorModeActive ? 'authorfiles' : 'userfiles';
            const folder = authorModeActive ? 'templates' : 'documents';
            const encodePath = path => path.split('/').map(segment => encodeURIComponent(segment)).join('/');
            const docRoot = `${window.location.origin}/docs_factory/${area}/${encodeURIComponent(fileUserId)}/${folder}/${encodePath(fileDetails.dirName)}/`;
            const fetchCover = async (source, optional) => {
                let raw = String(source);
                try {
                    const parsed = new URL(raw, window.location.origin);
                    raw = parsed.searchParams.get('path') || parsed.pathname;
                    for (let i = 0; i < 3; i++) {
                        const next = decodeURIComponent(raw);
                        if (next === raw) break;
                        raw = next;
                    }
                } catch (error) {
                    throw new Error(`Invalid cover artwork path: ${error.message}`);
                }
                raw = raw.replace(/^\/+/, '');
                const workspaceCover = raw.match(/^docs_factory\/(?:authorfiles|userfiles)\/[^/]+\/(?:(?:templates|documents)\/[^/]+\/cover|cover_templates)\/(.+)$/i);
                const relative = workspaceCover ? `cover/${workspaceCover[1]}` :
                    raw.startsWith('cover/') ? raw :
                    raw.startsWith('docs_factory/') ? null : raw;
                const validRelative = relative && !relative.split('/').some(part => !part || part === '.' || part === '..') &&
                    !relative.includes('\\');
                let url = validRelative ? docRoot + encodePath(relative) : null;
                if (!url && /^docs_factory\/cover_templates\/[^/]+$/i.test(raw)) {
                    url = `${window.location.origin}/${encodePath(raw)}`;
                }
                if (!url) throw new Error('The cover artwork must be in the current publication or the shared cover library.');
                let response = await hoaFetch(url, { credentials: 'same-origin', cache: 'no-store' });
                if (!response.ok && response.status === 404 && authorModeActive && workspaceCover &&
                    raw.startsWith(`docs_factory/authorfiles/${fileUserId}/cover_templates/`)) {
                    response = await hoaFetch(`${window.location.origin}/${encodePath(raw)}`, {
                        credentials: 'same-origin', cache: 'no-store'
                    });
                }
                if (!response.ok && response.status === 404 && optional) return null;
                if (!response.ok) throw new Error(`The publication cover artwork could not be loaded (HTTP ${response.status}).`);
                return response.arrayBuffer();
            };
            const updates = {};
            for (const [side, source] of Object.entries(sources)) {
                if (!source) continue;
                const bytes = await fetchCover(source, side === 'front' && !cover.output_svg);
                if (!bytes) continue;
                const svg = new DOMParser().parseFromString(new TextDecoder('utf-8', { fatal: true }).decode(bytes), 'image/svg+xml');
                if (svg.querySelector('parsererror') || svg.documentElement?.localName !== 'svg') {
                    throw new Error(`The saved ${side} cover SVG is invalid.`);
                }
                const overlay = svg.querySelector('#hoakit-overlays');
                if (!overlay || !overlay.querySelector('text')) continue;
                const editor = new HOACoverEditor();
                editor.actions = HOACreateCoverEditorActions(editor);
                try {
                    const patches = await editor.actions.prepareRuntimeCoverPatches(svg, values, evaluateText, runtimeYaml.accent_color);
                    const digest = await crypto.subtle.digest('SHA-256', bytes);
                    updates[side] = {
                        sha256: Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join(''),
                        patches
                    };
                } finally {
                    editor.dispose();
                }
            }
            if (JSON.stringify(rawFields()) !== coverFieldFingerprint || publicationProfileFingerprint() !== startingProfile) {
                throw new Error('The profile or publication changed while preparing the cover. Please publish again.');
            }
            if (Object.keys(updates).length) runtimeCoverPatches = updates;
        }

        // Call the shared utility to prepare the file
        const prepareMdFormData = new FormData();
        prepareMdFormData.append('action', 'prepareRmdFile');
        prepareMdFormData.append('assn_ID', assn_ID);
        prepareMdFormData.append('markdownFileRelativePath', pub.markdownFile);
        prepareMdFormData.append('yamlFileRelativePath', selectedYamlFileForMdSource);
        prepareMdFormData.append('outputRmdFileRelativePath', generatedRmdOutputPath);
        if (!options.outputRmdPath) prepareMdFormData.append('isolatedPublish', 'true');
        prepareMdFormData.append('isAuthorMode', authorModeActive ? 'true' : 'false');
        prepareMdFormData.append('forceAuthorMode', authorModeActive ? 'true' : 'false');
        prepareMdFormData.append('forceRebuild', isPublicationPreparationRebuildRequested(pub.markdownFile) ? 'true' : 'false');
        prepareMdFormData.append('runtimeYamlContent', "---\n" + jsyaml.dump(runtimeYaml, {
            indent: 2,
            lineWidth: -1,
            noRefs: true
        }) + "\n---");

        const prepareMdResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
            method: 'POST',
            body: prepareMdFormData
        });
        const prepareMdResult = await prepareMdResponse.json();

        if (!prepareMdResponse.ok || !prepareMdResult.success || !prepareMdResult.rmdPathForConversion) {
            throw new Error(prepareMdResult.message || `Failed to prepare .Rmd file from ${pub.markdownFile}.`);
        }
        console.info(prepareMdResult.cacheHit ? 'Reusing prepared Rmd with a fresh conversion copy.' : 'Prepared a new Rmd master.');
        return {
            path: prepareMdResult.rmdPathForConversion,
            profileFingerprint: startingProfile,
            stateAbbr,
            runtimeCoverPatches,
            allowAiEnhancement: runtimeYaml.customized !== false && runtimeYaml.customize !== false &&
                runtimeYaml.allow_ai_enhancement !== false
        };
    }

    // Race condition detection for file operations
    const raceConditionDetector = {
        activeOperations: new Set(),

        startOperation: function(operationId) {
            if (this.activeOperations.has(operationId)) {
                console.warn(`⚠️ RACE CONDITION DETECTED: Operation ${operationId} already active!`);
                return false;
            }
            this.activeOperations.add(operationId);
            console.log(`🚀 Started operation: ${operationId}`);
            return true;
        },

        endOperation: function(operationId) {
            this.activeOperations.delete(operationId);
            console.log(`✅ Completed operation: ${operationId}`);
        },

        getActiveOperations: function() {
            return Array.from(this.activeOperations);
        }
    };

    // Helper function to ensure css-md folder exists with mdstyles.css for HTML generation
    async function ensureCssMdFolderExists(assn_ID, markdownFile) {
        console.log("Checking css-md folder for HTML generation:", markdownFile);

        const fileDetails = getFileDetails(markdownFile);
        const templateDirectory = fileDetails.dirName;

        // Check if css-md folder already exists using the shared getFileList function
        try {
            const fileList = await getFileList(assn_ID, templateDirectory);
            Logger.debug("Template directory file list:", fileList);

            // Look for css-md folder in the directory listing
            const cssMdExists = Array.isArray(fileList) && fileList.some(item =>
                item.name === 'css-md' && item.type === 'directory'
            );

            if (cssMdExists) {
                // Check if mdstyles.css exists in css-md folder
                const cssFileList = await getFileList(assn_ID, templateDirectory + '/css-md');
                console.log("css-md directory file list:", cssFileList);

                const cssFileExists = Array.isArray(cssFileList) && cssFileList.some(item =>
                    item.name === 'mdstyles.css' && item.type === 'file'
                );

                if (cssFileExists) {
                    console.log("✅ css-md folder and mdstyles.css already exist");
                    return;
                }
            }

            // Create css-md folder if it doesn't exist
            if (!cssMdExists) {
                console.log("Creating css-md folder...");
                const createFolderFormData = new FormData();
                createFolderFormData.append('action', 'createFolder');
                createFolderFormData.append('assn_ID', assn_ID);
                createFolderFormData.append('parentDirectory', templateDirectory);
                createFolderFormData.append('folderName', 'css-md');
                appendExplicitModeFlags(createFolderFormData);

                const createResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: createFolderFormData
                });
                const createResult = await createResponse.json();

                if (!createResult.success) {
                    throw new Error("Failed to create css-md folder: " + createResult.message);
                }
                console.log("✅ css-md folder created");
            }

            // Copy mdstyles.css to css-md folder using global resource action
            console.log("Copying mdstyles.css to css-md folder...");
            const copyFormData = new FormData();
            copyFormData.append('action', 'copyGlobalResource');
            copyFormData.append('assn_ID', assn_ID);
            copyFormData.append('resourceType', 'mdstyles.css');
            copyFormData.append('targetFile', templateDirectory + '/css-md/mdstyles.css');
            appendExplicitModeFlags(copyFormData);

            const copyResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: copyFormData
            });
            const copyResult = await copyResponse.json();

            if (!copyResult.success) {
                throw new Error("Failed to copy mdstyles.css: " + (copyResult.error || copyResult.message || "Unknown error"));
            }
            console.log("✅ mdstyles.css copied to css-md folder");

        } catch (error) {
            console.error("Error ensuring css-md folder exists:", error);
            throw error;
        }
    }

    // Performance monitoring for conversion patterns
    const conversionMetrics = {
        attempts: [],
        patterns: new Map(),

        recordAttempt: function(format, duration, success, errorType = null) {
            const attempt = {
                format,
                duration,
                success,
                errorType,
                timestamp: new Date().toISOString()
            };
            this.attempts.push(attempt);

            // Track patterns by format
            const key = `${format}_${success ? 'success' : 'failure'}`;
            if (!this.patterns.has(key)) {
                this.patterns.set(key, []);
            }
            this.patterns.get(key).push(duration);

            // Keep only last 20 attempts to avoid memory bloat
            if (this.attempts.length > 20) {
                this.attempts = this.attempts.slice(-20);
            }

            console.log(`📈 Conversion metrics - ${format}: ${success ? '✅' : '❌'} ${duration}ms ${errorType ? `(${errorType})` : ''}`);
        },

        getStats: function() {
            const stats = {};
            for (const [key, durations] of this.patterns) {
                const avg = durations.reduce((a, b) => a + b, 0) / durations.length;
                const min = Math.min(...durations);
                const max = Math.max(...durations);
                stats[key] = {
                    count: durations.length,
                    avg: Math.round(avg),
                    min,
                    max
                };
            }
            return stats;
        }
    };

    async function convertFile(rmdPath, format, assn_ID, allowAiEnhancement = true, runtimeCoverPatches = null, stateAbbr = '', authorMode = false) {
        const conversionStartTime = performance.now();
        const operationId = `convert_${format}_${rmdPath}_${Date.now()}`;

        // Check for race conditions
        if (!raceConditionDetector.startOperation(operationId)) {
            console.error(`🚨 Aborting conversion due to race condition: ${rmdPath} (${format})`);
            return {
                success: false,
                message: `Race condition detected for ${rmdPath}. Please wait for current operation to complete.`,
                debug_output: [`Active operations: ${raceConditionDetector.getActiveOperations().join(', ')}`]
            };
        }

        // In Author Mode, use the author ID for file operations, not the test profile association ID
        const isAuthorMode = authorMode;
        const fileOperationID = isAuthorMode ? getAuthorID() : assn_ID;

        // File operation mode determined: ${isAuthorMode ? 'Author' : 'Normal'}

        // Verify file exists before attempting conversion
        try {
            // Check if the file exists first
            const checkFormData = new FormData();
            checkFormData.append('action', 'checkFileExists');
            checkFormData.append('assn_ID', fileOperationID);
            checkFormData.append('filePathRelative', rmdPath);
            appendExplicitModeFlags(checkFormData, isAuthorMode);

            const checkResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: checkFormData
            });

            const checkResult = await checkResponse.json();
            if (!checkResult.exists) {
                console.error("FILE NOT FOUND BEFORE CONVERSION:", rmdPath);
                return {
                    success: false,
                    message: `Source file not found: ${rmdPath}`,
                    debug_output: ["File verification failed - source file not found on server"]
                };
            }

            console.log("Source file verified, proceeding with conversion");

            // Prepare conversion request
            const convertFormData = new FormData();
            convertFormData.append('assn_ID', fileOperationID);
            convertFormData.append('markdownFile', rmdPath);
            convertFormData.append('format', format);
            if (runtimeCoverPatches) convertFormData.append('runtime_cover_patches', JSON.stringify(runtimeCoverPatches));

            // Add Author mode information for proper path resolution
            convertFormData.append('isAuthorMode', isAuthorMode ? 'true' : 'false');
            convertFormData.append('state_abbr', stateAbbr);

            // Append legal optimization flag — read from per-template checkbox (author mode only).
            // Normal-mode users always get legal optimization; the checkbox only affects author Test Publish.
            const templateRowForLegal = document.querySelector(`tr[data-pub-name]`)?.closest('table')?.querySelector(`tr[data-pub-name] #legalOpt_${rmdPath.split('/')[0].replace(/[^a-zA-Z0-9]/g, '_')}`);
            const legalOptCheckbox = document.querySelector(`#legalOpt_${(rmdPath.split('/')[0] || '').replace(/[^a-zA-Z0-9]/g, '_')}`);
            const deliveryRow = legalOptCheckbox?.closest('tr');
            const fixedPublication = deliveryRow?.dataset.customized === 'false' || deliveryRow?.dataset.customize === 'false';
            const legalOptEnabled = allowAiEnhancement && !fixedPublication && !legalOptCheckbox?.disabled &&
                (!isAuthorMode || !legalOptCheckbox || legalOptCheckbox.checked);
            convertFormData.append('legal_optimization', legalOptEnabled ? 'true' : 'false');
            convertFormData.append('forceRebuild', isPublicationPreparationRebuildRequested(rmdPath) ? 'true' : 'false');

            // Enhanced retry logic with intelligent delay scaling
            let attempts = 0;
            const maxAttempts = 3; // Increased from 2 for better reliability
            while (attempts < maxAttempts) {
                attempts++;
                const attemptStartTime = performance.now();

                try {
                    console.log(`🔄 Conversion attempt ${attempts} of ${maxAttempts} starting at ${new Date().toISOString()}`);

                    // Add small delay before R/pandoc requests to reduce server load
                    if (attempts > 1) {
                        await new Promise(resolve => setTimeout(resolve, 500));
                    }

                    const convertResponse = await hoaFetch("<?php echo $convert_util ?>", {
                        method: 'POST',
                        body: convertFormData
                    });

                    if (!convertResponse.ok) {
                        const errorText = await convertResponse.text();
                        console.error(`❌ HTTP ${convertResponse.status} error:`, errorText);
                        throw new Error(`Server error ${convertResponse.status}: ${errorText.substring(0, 200)}...`);
                    }

                    const responseText = await convertResponse.text();
                    let result;
                    try {
                        result = JSON.parse(responseText);
                    } catch (parseError) {
                        console.error("❌ Failed to parse JSON response:", responseText);
                        throw new Error(`Invalid JSON response: ${responseText.substring(0, 200)}...`);
                    }

                    const attemptDuration = Math.round(performance.now() - attemptStartTime);
                    console.log(`⏱️ Conversion attempt ${attempts} completed in ${attemptDuration}ms:`, result);

                    // Log timing information if available
                    if (result.timing) {
                        console.log(`📊 Server timing: ${result.timing.total_duration_ms}ms (${result.timing.start_time} to ${result.timing.end_time})`);
                    }

                    if (result.success) {
                        console.log(`✅ Conversion successful on attempt ${attempts} (${attemptDuration}ms total)`);

                        // Record successful conversion metrics
                        const serverTiming = result.timing ? result.timing.total_duration_ms : attemptDuration;
                        conversionMetrics.recordAttempt(format, serverTiming, true);
                        console.log("📊 Current conversion patterns:", conversionMetrics.getStats());

                        return result;
                    } else if (attempts < maxAttempts) {
                        // Intelligent retry conditions with different delay strategies
                        const shouldRetry =
                            result.message.includes("Load failed") ||
                            result.message.includes("LaTeX Error") ||
                            result.message.includes("YAML") ||
                            result.message.includes("Emergency stop") ||
                            attemptDuration < 1000; // Very quick failures might be race conditions

                        if (shouldRetry) {
                            // Adaptive delay based on error type and duration
                            let retryDelay = 2000; // Base delay
                            if (result.message.includes("LaTeX Error")) {
                                retryDelay = 1000; // Shorter delay for LaTeX errors (recovery should be quick)
                            } else if (attemptDuration < 1000) {
                                retryDelay = 4000; // Longer delay for suspected race conditions
                            }

                            console.log(`🔄 Retrying after ${retryDelay}ms due to: ${result.message.substring(0, 100)}`);
                            await new Promise(resolve => setTimeout(resolve, retryDelay));
                        } else {
                            console.log(`🛑 Not retrying - error type not suitable for retry: ${result.message.substring(0, 100)}`);

                            // Record failed conversion metrics
                            const errorType = result.message.includes('LaTeX') ? 'LATEX_ERROR' :
                                result.message.includes('YAML') ? 'YAML_ERROR' : 'OTHER_ERROR';
                            conversionMetrics.recordAttempt(format, attemptDuration, false, errorType);
                            console.log("📊 Current conversion patterns:", conversionMetrics.getStats());

                            return result;
                        }
                    } else {
                        // Record final failure metrics
                        const errorType = result.message.includes('LaTeX') ? 'LATEX_ERROR' :
                            result.message.includes('YAML') ? 'YAML_ERROR' : 'FINAL_FAILURE';
                        conversionMetrics.recordAttempt(format, attemptDuration, false, errorType);
                        console.log("📊 Current conversion patterns:", conversionMetrics.getStats());

                        return result;
                    }
                } catch (error) {
                    const attemptDuration = Math.round(performance.now() - attemptStartTime);
                    console.error(`❌ Conversion attempt ${attempts} failed after ${attemptDuration}ms:`, error);

                    if (attempts >= maxAttempts) {
                        return {
                            success: false,
                            message: error.message,
                            debug_output: [`Fetch error after ${attemptDuration}ms: ${error.message}`]
                        };
                    }

                    // Adaptive retry delay for network errors - increased for R/pandoc cleanup
                    // If process took >30s, it likely crashed and needs more cleanup time
                    const networkRetryDelay = attemptDuration > 30000 ? 15000 : // 15s for long-running failures
                        attemptDuration < 500 ? 8000 : // 8s for immediate failures  
                        5000; // 5s for normal failures
                    console.log(`🔄 Network error retry in ${networkRetryDelay}ms (attempt took ${attemptDuration}ms)`);
                    await new Promise(resolve => setTimeout(resolve, networkRetryDelay));
                }
            }
        } catch (error) {
            const totalDuration = Math.round(performance.now() - conversionStartTime);
            console.error("=== convertFile ERROR ===", error);

            // Record failed conversion metrics
            conversionMetrics.recordAttempt(format, totalDuration, false, 'SYSTEM_ERROR');
            console.log("📊 Current conversion patterns:", conversionMetrics.getStats());

            return {
                success: false,
                message: error.message,
                debug_output: [`Error in conversion process: ${error.message}`]
            };
        } finally {
            // Always clean up race condition tracking and record metrics
            raceConditionDetector.endOperation(operationId);

            const totalDuration = Math.round(performance.now() - conversionStartTime);
            if (totalDuration > 0) { // Only log if we actually measured something
                console.log(`⏱️ convertFile() total duration: ${totalDuration}ms for ${format} format`);
            }
        }
    }

    // Clean up temporary files
    async function cleanupTempFile(filePath, assn_ID) {
        if (filePath.endsWith(PUBLISH_CONFIG.temp_suffixes.temp_edited) || filePath.endsWith(PUBLISH_CONFIG.temp_suffixes.generated)) {
            const deleteTempData = new FormData();
            deleteTempData.append('action', 'deleteFile');
            deleteTempData.append('assn_ID', assn_ID);
            deleteTempData.append('pathFile', filePath);

            try {
                const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();

                if (result.success && result.data !== undefined) {
                    yamlContentToParse = result.data;

                    // Parse YAML content directly without template replacement
                    try {
                        let contentToParse = yamlContentToParse;

                        // Clean YAML delimiters
                        if (typeof contentToParse === 'string') {
                            let cleaned = contentToParse.trim();
                            if (cleaned.startsWith('---')) {
                                cleaned = cleaned.substring(3);
                            }
                            if (cleaned.endsWith('---')) {
                                cleaned = cleaned.substring(0, cleaned.length - 3);
                            }
                            cleaned = cleaned.trim();

                            actualYamlValues = jsyaml.load(cleaned, {
                                schema: jsyaml.CORE_SCHEMA
                            });

                        } else {
                            console.error("yamlContentToParse is not a string:", typeof yamlContentToParse);
                        }

                    } catch (parseError) {
                        console.error("YAML parsing failed:", parseError);
                        actualYamlValues = {};
                    }

                } else {
                    throw new Error('Failed to load YAML data: ' + (result.message || 'Unknown error'));
                }
            } catch (error) {
                console.error('Error loading YAML:', error);
                errMsgElement.textContent = 'Error loading YAML properties: ' + error.message;
                return;
            }
        }
    }

    async function convertSinglePublication(assn_ID, markdownFile, format, errMsgEl, templateName = null, sourceMarkdownFile = markdownFile, preparationState = null) {
        console.log(`🚀 convertSinglePublication ENTRY: ${markdownFile}, format: ${format}, templateName: ${templateName || 'undefined'}`);
        const fileDetails = getFileDetails(markdownFile);
        const publicationName = fileDetails.dirName;
        const conversionAuthorMode = getCurrentModeForStorage() === 'author';
        let rmdPathForConversion = null;
        try {
            console.log(`🔧 ensureYamlExists starting for ${publicationName}`);
            // Ensure YAML file exists and is fully written
            await ensureYamlExists(assn_ID, publicationName, sourceMarkdownFile);
            if ((getCurrentModeForStorage() === 'author') !== conversionAuthorMode) {
                throw new Error('The publishing mode changed. Please publish again.');
            }
            if (preparationState) assertPublicationPreparationState(preparationState);
            console.log(`✅ ensureYamlExists completed for ${publicationName}`);
            const propsContainer = document.getElementById('yamlEditorControlsContainer');

            // Update working animation text (only for non-template-specific calls)
            if (!templateName) {
                const workingText = document.getElementById('working_text');
                if (workingText) {
                    const fileName = markdownFile.substring(markdownFile.indexOf("/") + 1);
                    const formatDisplayName = PUBLISH_CONFIG.supported_formats[format]?.display_name || format;
                    workingText.textContent = `Converting ${fileName} to ${formatDisplayName}...`;
                }
            }

            // Prepare file with explicit promise handling
            const pub = {
                markdownFile,
                sourceMarkdownFile,
                format
            };
            console.log(`🔧 prepareFileForConversion starting with:`, pub);
            try {
                const preparation = await prepareFileForConversion(pub, propsContainer, assn_ID);
                rmdPathForConversion = preparation.path;
                if ((getCurrentModeForStorage() === 'author') !== conversionAuthorMode) {
                    throw new Error('The publishing mode changed. Please publish again.');
                }
                if (preparationState) assertPublicationPreparationState(preparationState);
                if (publicationProfileFingerprint() !== preparation.profileFingerprint) {
                    throw new Error('The profile changed while preparing the publication. Please publish again.');
                }
                pub.allowAiEnhancement = preparation.allowAiEnhancement;
                pub.runtimeCoverPatches = preparation.runtimeCoverPatches;
                pub.stateAbbr = preparation.stateAbbr;
                console.log(`✅ prepareFileForConversion SUCCESS: ${rmdPathForConversion}`);

                // For HTML format, ensure css-md folder exists with mdstyles.css
                if (format === 'html') {
                    try {
                        await ensureCssMdFolderExists(assn_ID, markdownFile);
                    } catch (cssError) {
                        console.warn("Warning: Could not create css-md folder:", cssError);
                        // Don't fail the entire conversion for CSS folder issues
                    }
                }

                // Allow file system operations to complete fully before R processing
                setTimeout(async () => {
                    // Verify file exists and is readable before proceeding
                    // This prevents R from starting before the .Rmd file is fully written
                }, 100);
            } catch (prepError) {
                console.error("File preparation error:", prepError);
                if (errMsgEl) {
                    errMsgEl.innerHTML = `<b>❌ File preparation failed:</b> ${prepError.message}`;
                }
                throw new Error(`File preparation failed: ${prepError.message}`);
            }

            // Convert with added reliability measures
            console.log(`🚀 convertFile starting: ${rmdPathForConversion}, format: ${format}`);
            try {
                const convertResult = await convertFile(rmdPathForConversion, format, assn_ID,
                    pub.allowAiEnhancement, pub.runtimeCoverPatches, pub.stateAbbr, conversionAuthorMode);
                console.log(`🎯 convertFile RESULT:`, convertResult);
                if (convertResult.success) {
                    const rmdDetails = getFileDetails(rmdPathForConversion);
                    const outputDetails = getFileDetails(convertResult.output_file);
                    const extension = PUBLISH_CONFIG.supported_formats[format]?.ext;
                    if (!convertResult.output_file || !extension
                        || outputDetails.dirName !== rmdDetails.dirName
                        || ![rmdDetails.baseName, rmdDetails.baseName.replace(/ /g, '-')].includes(outputDetails.baseName)
                        || outputDetails.extension.toLowerCase() !== `.${extension.toLowerCase()}`) {
                        throw new Error('The converter returned an output that does not match this publication run.');
                    }
                    convertResult.output_file = await renameOutputFileToOriginalBaseName(
                        assn_ID, convertResult.output_file, getFileDetails(sourceMarkdownFile).baseName,
                        format, fileDetails.dirName, conversionAuthorMode, sourceMarkdownFile.split('/').pop()
                    );
                }

                // Clear working text only for non-template-specific calls
                if (!templateName) {
                    document.getElementById('working_text').innerHTML = "";
                }

                if (convertResult.success) {
                    // Hide animation immediately when conversion completes
                    hideWorkingAnimation();

                    const formatDisplayName = PUBLISH_CONFIG.supported_formats[format]?.display_name || format;

                    // For template-specific calls, don't show success message in main error area
                    // Template row will handle its own success status
                    if (!templateName) {
                        errMsgEl.innerHTML = `<span class="success">&#9989; Conversion to ${formatDisplayName} completed. Finalizing the document...</span>`;
                    }

                    // After success message displays for 3 seconds, scroll to preview
                    setTimeout(() => {
                        const formatType = format.toLowerCase();
                        let targetContainer = null;

                        if (formatType === 'html') {
                            targetContainer = document.getElementById('html-preview-container');
                        } else if (formatType === 'pdf') {
                            targetContainer = document.getElementById('pdf-preview-container');
                        }
                        if (!targetContainer) {
                            targetContainer = document.getElementById('unified-preview-download-table');
                        }
                        if (targetContainer && targetContainer.style.display !== 'none') {
                            targetContainer.scrollIntoView({
                                behavior: 'smooth',
                                block: 'start'
                            });
                        }
                    }, 3000); // 3 second delay to let user read success message

                    return {
                        success: true,
                        outputFile: convertResult.output_file
                    };
                } else {
                    // Hide animation immediately on error
                    hideWorkingAnimation();

                    const errorMessage = `Conversion failed for ${markdownFile} (${format}): ${convertResult.message}`;
                    console.error(errorMessage, convertResult.debug_output);

                    const currentMode = getCurrentModeForStorage();
                    if (currentMode === 'author') {
                        // Author mode: Show detailed debug information
                        const debugOutput = Array.isArray(convertResult.debug_output) ?
                            convertResult.debug_output.join('\n') :
                            (convertResult.debug_output || 'No debug output available');

                        errMsgEl.innerHTML = `<details><summary>${escapeHtml(errorMessage)}</summary><pre>${escapeHtml(debugOutput)}</pre></details>`;
                    } else {
                        // Normal mode: Show simplified error message
                        errMsgEl.innerHTML = `<b>❌ ${escapeHtml(errorMessage)}</b><br>Please try again or contact support if the problem persists.<br>`;
                    }

                    return {
                        success: false,
                        outputFile: null,
                        message: convertResult.message || errorMessage,
                        debug_output: convertResult.debug_output || null
                    };
                }
            } catch (convertError) {
                const displayName = templateName || (selectedPublication ? selectedPublication.name : markdownFile);
                console.error(`Error converting ${displayName}:`, convertError);
                errMsgEl.innerHTML += `<b>Error publishing ${escapeHtml(displayName)}:</b> ${escapeHtml(convertError.message)}<br>`;
                return {
                    success: false,
                    outputFile: null,
                    message: convertError.message,
                    debug_output: null
                };
            }
        } catch (error) {
            console.error(`Error converting ${markdownFile}:`, error);
            if (errMsgEl) {
                const displayName = templateName || markdownFile;
                errMsgEl.innerHTML += `<b>Error converting ${escapeHtml(displayName)}: ${escapeHtml(error.message)}</b><br>`;
            }
            return {
                success: false,
                message: error.message
            };
        } finally {
            if (rmdPathForConversion) {
                try {
                    const formData = new FormData();
                    formData.append('action', 'deleteFile');
                    formData.append('assn_ID', assn_ID);
                    formData.append('pathFile', rmdPathForConversion);
                    appendExplicitModeFlags(formData, conversionAuthorMode);
                    const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", { method: 'POST', body: formData });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        console.warn('Could not remove the prepared publication:', result.message || 'Unknown error');
                    }
                } catch (error) {
                    console.warn('Could not remove the prepared publication:', error.message);
                }
            }
        }
    }

    // Main publishing function
    async function pubDoc(templateName = null, rootMdFile = null, selectedFormat = null, preProcessedContent = null, templateRowId = null, aiOptimizationEnabled = null, previewWindow = null, preparationState = null) {
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        const assn_ID = fields.assn_ID.value;
        const propsContainer = document.getElementById('yamlEditorControlsContainer');
        let statusTimerHandle = null;
        let statusStartedAt = null;
        let statusBaseMessage = '';
        const updatePubDocStatus = (message) => {
            if (!templateRowId) return;
            showProcessingStatusInTemplateRow(
                templateRowId,
                `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> ${message}`,
                '#007bff'
            );
        };
        const stopTimedStatus = () => {
            if (statusTimerHandle) {
                clearInterval(statusTimerHandle);
                statusTimerHandle = null;
            }
            statusStartedAt = null;
            statusBaseMessage = '';
        };
        const startTimedStatus = (baseMessage) => {
            statusBaseMessage = baseMessage;
            if (statusStartedAt === null) {
                statusStartedAt = Date.now();
            }
            const updateElapsedStatus = () => {
                const elapsedSecs = Math.max(0, Math.floor((Date.now() - statusStartedAt) / 1000));
                updatePubDocStatus(`${statusBaseMessage} (${elapsedSecs}s)`);
            };
            updateElapsedStatus();
            if (statusTimerHandle) {
                return;
            }
            statusTimerHandle = setInterval(() => {
                updateElapsedStatus();
            }, 1000);
        };
        window._publishStartTimedStatus = startTimedStatus;

        try {
            updatePubDocStatus('Saving settings...');
            // Step 1: Save YAML changes (no status message)
            const yamlSaveResult = await saveYamlChanges(propsContainer, assn_ID, errMsgEl);
            if (!yamlSaveResult.success) {
                if (errMsgEl) errMsgEl.innerHTML += `<b>Warning:</b> ${yamlSaveResult.message}<br>`;
            }

            // Step 2: Get selected publication (from template parameters)
            let selectedPublication;
            let isTemplateSpecificCall = false;
            if (templateName && rootMdFile && selectedFormat) {
                // Use provided template parameters (for template-specific calls)
                selectedPublication = {
                    name: templateName,
                    markdownFile: `${templateName}/${rootMdFile}`,
                    format: selectedFormat
                };
                isTemplateSpecificCall = true;
                console.log(`📝 Using provided template parameters: ${templateName}/${rootMdFile} (${selectedFormat})`);
            } else {
                // Template row approach - this code path should not be used
                if (errMsgEl) errMsgEl.innerHTML = "Please use the individual template row buttons to publish specific documents.";
                console.log('📝 Legacy radio button selection path - redirecting to template row buttons');
                throw new Error('No template parameters provided for publish operation.');
            }

            // Step 2.5: Enhanced Author Mode Integration with genDoc2()
            const currentMode = getCurrentModeForStorage();
            const publicationRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
            const customizedPublication = publicationRow?.dataset.customized !== 'false' &&
                publicationRow?.dataset.customize !== 'false';
            console.log(`🚀 PUBDOC: Current mode check: ${currentMode}, isTemplateSpecificCall: ${isTemplateSpecificCall}`);
            if (currentMode === 'author' && customizedPublication) {
                console.log("🎭 Author Mode Test Publish: Using enhanced genDoc2() pipeline");
                updatePubDocStatus('Preparing test profile...');

                // Footer system removed - using integrated table row instead

                // Get selected test profile from dropdown
                const selectedProfile = getSelectedTestProfile();
                if (!selectedProfile) {
                    if (errMsgEl) errMsgEl.innerHTML = "⚠️ Please select a test profile for template testing.";
                    throw new Error('Please select a test profile for template testing.');
                }

                // Extract association ID from selected test profile filename for template processing
                // e.g., "Profile_940437614505CPLAKE.json" -> "940437614505CPLAKE"
                const testProfileAssociationID = extractAssociationIdFromProfileFilename(selectedProfile.filename);
                if (!testProfileAssociationID) {
                    if (errMsgEl) errMsgEl.innerHTML = "⚠️ Invalid test profile selected. Please select a valid test profile.";
                    throw new Error('Invalid test profile selected. Please select a valid test profile.');
                }

                console.log(`📋 Using test profile for validation: ${selectedProfile.filename || 'Selected Profile'}`);
                console.log(`🆔 Extracted association ID for template processing: ${testProfileAssociationID}`);
                const templateIdForLegal = String(templateRowId || templateName || '').replace(/[^a-zA-Z0-9]/g, '_');
                const legalOptCheckboxForGeneration = document.getElementById(`legalOpt_${templateIdForLegal}`);
                const legalOptimizationEnabledForGeneration = !legalOptCheckboxForGeneration?.disabled && (typeof aiOptimizationEnabled === 'boolean' ?
                    aiOptimizationEnabled :
                    !!legalOptCheckboxForGeneration && legalOptCheckboxForGeneration.checked);
                console.log('🔧 Legal optimization handoff:', {
                    templateName,
                    templateRowId,
                    checkboxId: `legalOpt_${templateIdForLegal}`,
                    checkboxFound: !!legalOptCheckboxForGeneration,
                    checked: legalOptCheckboxForGeneration ? legalOptCheckboxForGeneration.checked : null,
                    explicitOverride: aiOptimizationEnabled,
                    enabled: legalOptimizationEnabledForGeneration
                });

                try {
                    const assemblyCache = await requestPublicationAssemblyCache(
                        selectedPublication.markdownFile, legalOptimizationEnabledForGeneration, preparationState
                    );
                    // Load template content (or use pre-processed content from validation)
                    let templateContent;
                    if (assemblyCache.cacheHit) {
                        updatePubDocStatus('Reusing unchanged prepared content...');
                    } else if (preProcessedContent) {
                        console.log(`✅ Using pre-processed content from validation (${preProcessedContent.length} chars) - skipping reload`);
                        templateContent = preProcessedContent;
                        updatePubDocStatus('Using prepared content...');
                    } else {
                        updatePubDocStatus('Loading template content...');
                        window.Logger.debug(`Loading template content from disk: ${selectedPublication.markdownFile}`);
                        templateContent = await loadTemplateContent(selectedPublication.markdownFile);
                    }
                    const templateFolderPath = extractTemplateFolderPath(selectedPublication.markdownFile);

                    window.Logger.debug(`Template loaded: ${selectedPublication.markdownFile}`);

                    // 🔄 CRITICAL FIX: Reset included files registry before genDoc2() evaluation
                    // During validation, files were marked as "included" via requireOnce()
                    // We need to reset this registry so genDoc2() can load them again for the actual conversion
                    if (typeof resetIncludedFiles === 'function') {
                        resetIncludedFiles();
                        console.log('🔄 Reset included files registry before genDoc2() conversion');
                    } else {
                        // Fallback: manually reset the registry
                        window._includedFiles = new Set();
                        console.log('🔄 Manually reset included files registry (fallback)');
                    }

                    // Use enhanced genDoc2() with author mode options
                    startTimedStatus(assemblyCache.cacheHit ?
                        'Reusing unchanged prepared content...' :
                        'Assembling components and evaluating expressions...');
                    const genResult = assemblyCache.cacheHit ? {
                            success: true,
                            processedContent: assemblyCache.processedContent
                        } :
                        await genDoc2(templateFolderPath, templateContent, null, {
                            isAuthorMode: true,
                            publicationEntryPath: selectedPublication.markdownFile,
                            selectedProfile: selectedProfile,
                            aiEnhanceEnabled: legalOptimizationEnabledForGeneration,
                            validationMode: true, // Always do validation first
                            skipPreValidation: !!preProcessedContent // Avoid duplicate base-template validation when already validated above
                        });

                    if (!genResult.success && genResult.errorType === 'TEMPLATE_VALIDATION_FAILED') {
                        // Template has errors - always show detailed error information
                        errMsgEl.innerHTML = `
                            <div class="alert alert-warning" style="background-color: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 4px; margin: 10px 0;">
                                <strong>⚠️ Template Validation Failed</strong><br>
                            ${genResult.message}<br>
                            <div style="margin: 10px 0;">
                                <strong>Errors Found:</strong>
                                <ul style="margin: 5px 0; padding-left: 20px;">
                                    ${genResult.includeErrors?.map(err => `<li><strong>Include Error:</strong> ${err.filePath} - ${err.error}</li>`).join('') || ''}
                                    ${genResult.expressionErrors?.map(err => `<li><strong>Expression Error:</strong> ${err.error}${err.expression ? `<br><code>${String(err.expression).replace(/</g, '&lt;').replace(/>/g, '&gt;')}</code>` : ''}</li>`).join('') || ''}
                                </ul>
                            </div>
                                <button onclick="switchToEditTabForDebugging('${selectedPublication.markdownFile}')" 
                                        class="btn btn-sm btn-outline-primary" style="margin-top: 10px; padding: 5px 15px; border: 1px solid #007bff; color: #007bff; background: white; border-radius: 3px; cursor: pointer;">
                                    🔧 Open in Test & Debug
                                </button>
                            </div>
                        `;
                        const validationError = new Error(genResult.message || 'Template validation failed.');
                        validationError.errorType = genResult.errorType;
                        validationError.includeErrors = genResult.includeErrors || [];
                        validationError.expressionErrors = genResult.expressionErrors || [];
                        validationError.detailsRendered = true;
                        throw validationError;
                    }

                    if (genResult.success) {
                        assertPublicationPreparationState(assemblyCache);
                        if (typeof genResult.processedContent !== 'string') {
                            throw new Error('Template generation did not produce publishable content.');
                        }
                        const emptyBody = genResult.processedContent.trim() === '';
                        if (emptyBody) {
                            const coverSettings = ['pdf', 'html'].includes(selectedPublication.format) ?
                                await loadYamlData(assn_ID, templateName, selectedPublication.markdownFile, true) :
                                null;
                            if (!coverSettings || coverSettings.cover_enabled === false ||
                                !(coverSettings.cover_output_svg || coverSettings.cover_template)) {
                                throw new Error('Template generation did not produce publishable content. For a cover-only publication, select PDF or HTML, enable the cover in Publication Properties, and save it in Cover Builder.');
                            }
                        }
                        // Cover-only publications have no assembled body to cache; the converter validates the saved artwork.
                        if (!assemblyCache.cacheHit && !emptyBody) {
                            await requestPublicationAssemblyCache(
                                selectedPublication.markdownFile, legalOptimizationEnabledForGeneration,
                                assemblyCache, genResult.processedContent
                            );
                        }
                        // Template validation passed
                        console.log("✅ Template validation passed, proceeding with conversion");
                        startTimedStatus(`Converting to ${String(selectedPublication.format || '').toUpperCase()}...`);

                        // For template-specific calls, don't show validation messages in main error area  
                        if (!templateName) {
                            errMsgEl.innerHTML = `
                                <div class="alert alert-info" style="background-color: #d1ecf1; border: 1px solid #bee5eb; padding: 15px; border-radius: 4px; margin: 10px 0;">
                                    <strong>✅ Template Validation Passed</strong><br>
                                    Template processed successfully with selected test profile. Converting to ${selectedPublication.format}...
                                </div>
                            `;

                            // 📺 VISIBILITY FIX: Ensure validation message is visible
                            setTimeout(() => {
                                errMsgEl.scrollIntoView({
                                    behavior: 'smooth',
                                    block: 'nearest'
                                });
                            }, 150);
                        }

                        // 🚀 UNIFIED PIPELINE: Both Test & Debug and Test Publish now use the same enhanced conversion

                        const convertResult = await convertProcessedTemplate(genResult.processedContent, selectedPublication, testProfileAssociationID, errMsgEl, assemblyCache);

                        if (convertResult.success) {
                            console.log("🎉 Template conversion successful - proceeding with preview setup");
                            stopTimedStatus();
                            updatePubDocStatus('Preparing preview...');
                            await addDocumentPreviewForAuthorMode(convertResult, selectedPublication, errMsgEl, isTemplateSpecificCall, previewWindow);

                            if (!isTemplateSpecificCall) {
                                // Test & Debug: Package button available in template row
                            } else {
                                // Test Publish: Just show success message
                                console.log("✅ Test Publish completed successfully");
                            }
                        } else {
                            console.error("❌ Document conversion failed:", convertResult);
                            // Surface the failure so callers (handleTestPublishTemplate) don't show a false ✅.
                            const failMsg = convertResult.message || 'Document conversion failed — no output file was produced.';
                            if (errMsgEl) {
                                errMsgEl.innerHTML = `<div class="alert alert-danger" style="background-color:#f8d7da;border:1px solid #f5c6cb;padding:15px;border-radius:4px;margin:10px 0;">
                                    <strong>❌ Conversion Failed</strong><br>${escapeHtml(failMsg)}
                                </div>`;
                            }
                            throw new Error(failMsg); // propagates to handleTestPublishTemplate catch → shows ❌ status
                        }
                        return {
                            success: true,
                            publication: selectedPublication,
                            mode: currentMode,
                            source: 'author-genDoc2'
                        }; // Both Test & Debug and Test Publish exit here with processed content
                    }

                    throw new Error(genResult?.message || 'Template generation failed before conversion.');

                } catch (templateError) {
                    stopTimedStatus();
                    console.error("Error in author mode template processing:", templateError);

                    if (!templateError.detailsRendered) errMsgEl.innerHTML = `
                        <div class="alert alert-danger" style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 4px; margin: 10px 0;">
                            <strong>❌ Template Processing Error</strong><br>
                            ${escapeHtml(templateError.message)}
                        </div>
                    `;

                    // Note: No immediate scroll on error - user can see error message in place
                    throw templateError;
                }
            }

            // Step 3: Normal Mode - Process the single publication using existing workflow
            errMsgEl.innerHTML = ""; // Clear previous messages
            console.log(`🚀 PUBDOC STEP 3: Processing publication: ${selectedPublication.name}`);
            console.log(`🚀 PUBDOC STEP 3: Is template-specific call: ${isTemplateSpecificCall}`);
            startTimedStatus(`Converting to ${String(selectedPublication.format || '').toUpperCase()}...`);

            try {
                const result = await convertSinglePublication(
                    assn_ID,
                    selectedPublication.markdownFile,
                    selectedPublication.format,
                    errMsgEl,
                    templateName
                );

                if (!result.success) {
                    errMsgEl.innerHTML += `<b>Error publishing ${escapeHtml(selectedPublication.name)}:</b> ${escapeHtml(result.message)}<br>`;
                    throw new Error(result.message || `Error publishing ${selectedPublication.name}.`);
                } else {
                    // SUCCESS: Conversion passed
                    const currentMode = getCurrentModeForStorage();
                    if (currentMode === 'author') {
                        // Author mode: Show success message and enable Package & Publish tab, but defer packaging
                        Logger.verbose("✅ Test conversion successful - ready for packaging when user chooses");

                        // Store conversion info for later packaging
                        window.testPublishData = {
                            assn_ID: assn_ID,
                            markdownFile: selectedPublication.markdownFile,
                            templateFolder: getFileDetails(selectedPublication.markdownFile).dirName
                        };

                        // Enable Package & Publish tab without packaging yet
                        enablePackagePublishTab();

                        // Show success message with preview options but no packaging info
                        stopTimedStatus();
                        updatePubDocStatus('Preparing preview...');
                        await addDocumentPreviewForAuthorMode(result, selectedPublication, errMsgEl, isTemplateSpecificCall, previewWindow);

                    } else {
                        console.log("Publish successful - creating preview/download interface for normal mode");
                        stopTimedStatus();
                        updatePubDocStatus('Preparing preview...');
                        await addDocumentPreviewForAuthorMode(result, selectedPublication, errMsgEl, isTemplateSpecificCall, previewWindow);
                    }

                    return {
                        success: true,
                        publication: selectedPublication,
                        mode: currentMode,
                        source: 'normal-convertSinglePublication',
                        result
                    };
                }
            } catch (convError) {
                stopTimedStatus();
                console.error(`Error converting ${selectedPublication.name}:`, convError);
                errMsgEl.innerHTML += `<b>Error publishing ${escapeHtml(selectedPublication.name)}:</b> ${escapeHtml(convError.message)}<br>`;
                throw convError;
            }

        } catch (error) {
            stopTimedStatus();
            console.error("Error in pubDoc:", error);
            if (errMsgEl && !error.detailsRendered) {
                errMsgEl.innerHTML += `<b>Publishing failed: ${escapeHtml(error.message)}</b><br>`;
            }
            throw error;
        }
    } // End of pubDoc function

    /**
     * Template Validation Tracking System
     * Tracks which templates have been validated and manages Package & Publish tab state
     */

    // Initialize validation tracking on page load
    window.validatedTemplates = new Map();
    window.validationTrackingPending = false;
    window.currentTemplateBeingEdited = null;

    function getValidationStorageKeyForCurrentMode() {
        const mode = getCurrentModeForStorage();
        return `hoakit_validated_templates_${mode}`;
    }

    // Load mode-scoped validation state and verify its files before reuse.
    function initializeValidationTracking() {
        try {
            const modeKey = getValidationStorageKeyForCurrentMode();
            let stored = HOAWorkspaceStorage.getItem(modeKey);

            // Existing author sessions stored this map in sessionStorage.
            if (!stored && modeKey === 'hoakit_validated_templates_author') {
                const account = String(window.HOA_WORKSPACE_BOOTSTRAP.account || 'guest');
                const legacyKey = `hoa.workspace.v1:${account}:author:${modeKey}`;
                stored = sessionStorage.getItem(legacyKey);
                if (stored) HOAWorkspaceStorage.setItem(modeKey, stored);
                sessionStorage.removeItem(legacyKey);
            }

            // One-time backward compatibility: migrate legacy shared key into
            // the current mode-scoped key, then stop using the shared key.
            if (!stored) {
                const legacy = HOAWorkspaceStorage.getItem('hoakit_validated_templates');
                if (legacy) {
                    HOAWorkspaceStorage.setItem(modeKey, legacy);
                }
            }

            const modeStored = HOAWorkspaceStorage.getItem(modeKey);

            if (modeStored) {
                const data = JSON.parse(modeStored);
                window.validatedTemplates = new Map(Object.entries(data));
            } else {
                window.validatedTemplates = new Map();
            }
            window.validationTrackingPending = window.validatedTemplates.size > 0;
        } catch (error) {
            console.warn('PERSISTENCE ERROR: Error loading validation tracking state:', error);
            window.validatedTemplates = new Map();
            window.validationTrackingPending = false;
        }
    }

    async function verifyValidationTracking() {
        const tracked = window.validatedTemplates;
        if (!(tracked instanceof Map) || tracked.size === 0) {
            window.validationTrackingPending = false;
            return;
        }
        window.validationTrackingPending = true;
        const checks = new Map();
        const modified = (path, timestamp) => {
            const key = JSON.stringify([path, timestamp]);
            if (!checks.has(key)) checks.set(key, checkFileModificationTime(path, timestamp));
            return checks.get(key);
        };
        const entries = Array.from(tracked.entries());
        const stale = await Promise.all(entries.map(async ([path, record]) => {
            if (record?.validated !== true) return null;
            if (!Number.isFinite(record.timestamp) || record.timestamp <= 0) return {stale: true};
            if (!record.isIncludedFile && !Array.isArray(record.dependencies)) return {stale: true};
            const folder = normalizeValidationPath(path).split('/')[0];
            const dependencies = Array.isArray(record.dependencies) ?
                record.dependencies.map(dependency => resolveValidationIncludePath(folder, dependency)) : [];
            const paths = [path, ...dependencies];
            const results = await Promise.all(paths.map(dependency => modified(dependency, record.timestamp)));
            return {stale: results.some(Boolean), dependencies};
        }));
        if (window.validatedTemplates !== tracked) return;
        let changed = false;
        entries.forEach(([path, record], index) => {
            if (stale[index]?.stale && tracked.get(path) === record) {
                tracked.delete(path);
                changed = true;
            } else if (stale[index] && tracked.get(path) === record && Array.isArray(record.dependencies) &&
                record.dependencies.some((dependency, i) => dependency !== stale[index].dependencies[i])) {
                tracked.set(path, {...record, dependencies: stale[index].dependencies});
                changed = true;
            }
        });
        window.validationTrackingPending = false;
        if (changed) saveValidationTracking();
    }

    // Save validation state to mode-scoped storage.
    function saveValidationTracking() {
        try {
            const data = Object.fromEntries(window.validatedTemplates);
            HOAWorkspaceStorage.setItem(getValidationStorageKeyForCurrentMode(), JSON.stringify(data));
            console.log('💾 Saved validation tracking state:', data);
        } catch (error) {
            console.warn('Error saving validation tracking state:', error);
        }
    }

    // Normalize paths from various app contexts to the canonical validation key format:
    // "TemplateName/file.md" (no leading documents/, templates/, or authorfiles prefixes).
    function normalizeValidationPath(pathValue) {
        let p = String(pathValue || '').trim();
        if (!p) return p;

        // Remove query/hash fragments if present.
        p = p.replace(/[?#].*$/, '');

        // Normalize slashes.
        p = p.replace(/\\/g, '/').replace(/\/+/g, '/');

        // Drop known leading prefixes.
        p = p.replace(/^\.?\/?documents\//, '');
        p = p.replace(/^templates\//, '');

        // Convert absolute authorfiles template path to relative template path.
        // Example: /docs_factory/authorfiles/1/templates/Directors_Handbook/file.md -> Directors_Handbook/file.md
        const m = p.match(/authorfiles\/[^/]+\/templates\/(.+)$/);
        if (m && m[1]) {
            p = m[1];
        }

        // If still prefixed with docs_factory/.../templates/, strip to template-relative.
        p = p.replace(/^\/?docs_factory\/authorfiles\/[^/]+\/templates\//, '');
        p = p.replace(/^\/?docs_factory\/userfiles\/[^/]+\/documents\/templates\//, '');

        // Remove accidental leading slash.
        p = p.replace(/^\/+/, '');

        return p;
    }

    function resolveValidationIncludePath(templateFolder, includePath) {
        const folder = normalizeValidationPath(templateFolder);
        const path = normalizeValidationPath(includePath).replace(/^\.\/+/, '');
        return path.startsWith(folder + '/') ? path : `${folder}/${path}`;
    }

    // Mark a template as validated
    async function markTemplateAsValidated(templatePath, includedFiles = []) {
        if (!templatePath) return;

        let normalizedPath = normalizeValidationPath(templatePath);
        if (normalizedPath !== templatePath) {
            console.log(`🔧 Normalized validation path: ${templatePath} → ${normalizedPath}`);
        }

        window.validatedTemplates.set(normalizedPath, {
            validated: true,
            errorCount: 0,
            timestamp: Date.now(),
            validatedBy: 'test-publish',
            dependencies: includedFiles.map(normalizeValidationPath)
        });

        // Also mark all included files as validated
        if (includedFiles && includedFiles.length > 0) {
            console.log(`✅ Marking ${includedFiles.length} included files as validated`);
            for (const includedFile of includedFiles) {
                const normalizedIncludedPath = normalizeValidationPath(includedFile);
                window.validatedTemplates.set(normalizedIncludedPath, {
                    validated: true,
                    errorCount: 0,
                    timestamp: Date.now(),
                    validatedBy: 'test-publish',
                    isIncludedFile: true
                });
                console.log(`  ✓ Included file marked as validated: ${normalizedIncludedPath}`);
            }
        }

        saveValidationTracking();
        updatePackagePublishTabState();

        // Use targeted refresh for better performance - refresh main template
        await refreshSpecificTemplateValidation(normalizedPath);

        // 🎯 FIX: Also refresh validation badges for all included files
        if (includedFiles && includedFiles.length > 0) {
            console.log(`🔄 Refreshing validation badges for ${includedFiles.length} included files`);
            for (const includedFile of includedFiles) {
                let normalizedIncludedPath = includedFile;
                if (includedFile.startsWith('templates/')) {
                    normalizedIncludedPath = includedFile.substring('templates/'.length);
                }
                await refreshSpecificTemplateValidation(normalizedIncludedPath);
            }
        }

        console.log(`✅ Template marked as validated: ${normalizedPath}`);
    }

    // Mark a template as FAILED validation with error count
    async function markTemplateAsFailedValidation(templatePath, errorCount) {
        if (!templatePath) return;

        const normalizedPath = normalizeValidationPath(templatePath);
        if (normalizedPath !== templatePath) {
            console.log(`🔧 Normalized validation path: ${templatePath} → ${normalizedPath}`);
        }

        window.validatedTemplates.set(normalizedPath, {
            validated: false,
            errorCount: errorCount || 0,
            timestamp: Date.now(),
            validatedBy: 'test-publish'
        });

        saveValidationTracking();

        // Use targeted refresh for better performance
        await refreshSpecificTemplateValidation(normalizedPath);

        console.log(`❌ Template marked as FAILED validation: ${normalizedPath} (${errorCount} errors)`);
    }

    // Check if a template is validated (with file modification time checking)
    function isTemplateValidated(templatePath) {
        console.log(`🔍 CHECKING TEMPLATE VALIDATION: ${templatePath}`);
        if (!templatePath) return false;

        if (!window.validatedTemplates || window.validationTrackingPending) {
            return false;
        }

        const normalizedPath = normalizeValidationPath(templatePath);
        const prefixedPath = normalizedPath ? 'templates/' + normalizedPath : templatePath;

        // Try to find validation data with different path formats
        let validation = window.validatedTemplates.get(templatePath) || // Exact match first
            window.validatedTemplates.get(normalizedPath) || // Without templates/ prefix
            window.validatedTemplates.get(prefixedPath); // With templates/ prefix

        // 🚨 CACHE INVALIDATION: Check if file has been modified since validation
        if (validation && validation.validated === true && validation.timestamp) {
            console.log(`🔍 CACHE CHECK: Template found in cache, checking modification time...`, {
                templatePath: templatePath,
                cachedTimestamp: validation.timestamp,
                cacheAge: Date.now() - validation.timestamp
            });

            window._validationModCheckTimes = window._validationModCheckTimes || new Map();
            const lastCheck = window._validationModCheckTimes.get(templatePath) || 0;
            const now = Date.now();
            const minIntervalMs = 3000;
            if (now - lastCheck < minIntervalMs) {
                const isValid = !!validation && validation.validated === true;
                return isValid;
            }
            window._validationModCheckTimes.set(templatePath, now);

            // Check file modification time via server (async - fire and forget for cache cleanup)
            checkFileModificationTime(templatePath, validation.timestamp)
                .then(isModified => {
                    if (isModified && window.validatedTemplates.get(templatePath) !== validation &&
                        window.validatedTemplates.get(normalizedPath) !== validation &&
                        window.validatedTemplates.get(prefixedPath) !== validation) return;
                    if (isModified) {
                        console.log(`🚨 CACHE INVALIDATION: Template modified since validation, clearing cache entry`);
                        // Remove from cache - all possible path formats
                        window.validatedTemplates.delete(templatePath);
                        window.validatedTemplates.delete(normalizedPath);
                        window.validatedTemplates.delete(prefixedPath);
                        // Save updated cache
                        saveValidationTracking();
                        refreshSpecificTemplateValidation(normalizedPath);
                        console.log(`🔄 CACHE CLEARED: Template will be re-validated on next check`);
                    } else {
                        console.log(`✅ CACHE VALID: Template has not been modified since validation`);
                    }
                })
                .catch(error => {
                    console.log(`⚠️ CACHE CHECK ERROR: Could not check file modification time, invalidating cache to be safe:`, error);
                    // On error, invalidate cache to be safe
                    if (window.validatedTemplates.get(templatePath) === validation ||
                        window.validatedTemplates.get(normalizedPath) === validation ||
                        window.validatedTemplates.get(prefixedPath) === validation) {
                        window.validatedTemplates.delete(templatePath);
                        window.validatedTemplates.delete(normalizedPath);
                        window.validatedTemplates.delete(prefixedPath);
                        saveValidationTracking();
                        refreshSpecificTemplateValidation(normalizedPath);
                    }
                });

            // For immediate response, we'll trust the cache for this call
            // but the async check above will clean it up if the file was modified
        }

        const isValid = !!validation && validation.validated === true;

        console.log(`PATH NORMALIZATION: Template validation check for "${templatePath}"`, {
            originalPath: templatePath,
            normalizedPath: normalizedPath,
            prefixedPath: prefixedPath,
            exactMatch: window.validatedTemplates.has(templatePath),
            normalizedMatch: window.validatedTemplates.has(normalizedPath),
            prefixedMatch: window.validatedTemplates.has(prefixedPath),
            foundValidation: !!validation,
            isValid: isValid,
            mapSize: window.validatedTemplates.size,
            allKeys: Array.from(window.validatedTemplates.keys())
        });

        return isValid;
    }

    // Check if file has been modified since validation timestamp
    async function checkFileModificationTime(templatePath, validationTimestamp) {
        console.log(`🔍 FILE MODIFICATION CHECK: Checking ${templatePath} against timestamp ${validationTimestamp}`);

        try {
            const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'getFileModTime',
                    assn_ID: getAuthorID(),
                    path: templatePath,
                    validationTimestamp: validationTimestamp
                })
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();
            console.log(`🔍 FILE MODIFICATION RESULT:`, result);

            if (result.success) {
                const isModified = result.isModified;
                console.log(`📅 File modification check: ${templatePath} - Modified: ${isModified}`, {
                    fileModTime: result.fileModTime,
                    validationTimestamp: validationTimestamp,
                    timeDiff: result.fileModTime - validationTimestamp
                });
                return isModified;
            } else {
                console.log(`⚠️ File modification check failed:`, result.error);
                return true; // Assume modified on error to be safe
            }
        } catch (error) {
            console.log(`❌ File modification check error:`, error);
            return true; // Assume modified on error to be safe
        }
    }

    // Invalidate a template (when it gets edited)
    async function invalidateTemplate(templatePath) {
        console.log(`🚨 INVALIDATE TEMPLATE CALLED: ${templatePath}`);
        if (!templatePath) return;

        const normalizedPath = normalizeValidationPath(templatePath);
        if (normalizedPath !== templatePath) {
            console.log(`🔧 Normalized invalidation path: ${templatePath} → ${normalizedPath}`);
        }

        // 🎯 PATH VARIATIONS: Try multiple formats to match how validation might have been stored
        const pathVariations = [
            normalizedPath, // Standard normalized format: "1_Directors_Handbook/Directors Handbook.md"
            templatePath, // Original format (might include templates/)
            `templates/${normalizedPath}`, // Prefixed format: "templates/1_Directors_Handbook/Directors Handbook.md"
            `documents/templates/${normalizedPath}`
        ];

        let foundKey = null;
        let deletedCount = 0;
        const removedKeys = [];

        // Try each path variation to find and delete validation entries
        for (const pathVar of pathVariations) {
            if (window.validatedTemplates.has(pathVar)) {
                window.validatedTemplates.delete(pathVar);
                foundKey = pathVar;
                deletedCount++;
                removedKeys.push(pathVar);
                console.log(`✅ Found and deleted validation key: ${pathVar}`);
            }
        }
        for (const [path, record] of window.validatedTemplates) {
            if (Array.isArray(record?.dependencies) &&
                record.dependencies.some(dependency => normalizeValidationPath(dependency) === normalizedPath)) {
                window.validatedTemplates.delete(path);
                removedKeys.push(path);
                deletedCount++;
            }
        }

        if (window.HOA_CONFIG?.debug) {
            console.log('🧪 Validation invalidation trace:', {
                originalPath: templatePath,
                normalizedPath,
                removedKeys,
                deletedCount
            });
        }

        if (deletedCount > 0) {
            saveValidationTracking();
            updatePackagePublishTabState();

            // Use targeted refresh for better performance
            for (const path of new Set([normalizedPath, ...removedKeys])) {
                await refreshSpecificTemplateValidation(normalizeValidationPath(path));
            }

            console.log(`❌ Template validation invalidated: ${foundKey} (${deletedCount} entries removed)`);
        } else {
            console.warn(`⚠️ Template validation not found for invalidation: ${templatePath}`, {
                normalizedPath: normalizedPath,
                triedVariations: pathVariations,
                currentValidatedTemplates: Array.from(window.validatedTemplates.keys())
            });
        }
    }

    // 🎯 TARGETED UPDATE FUNCTIONS - More efficient than full table reload

    /**
     * Update template-level validation badge without full table rebuild
     */
    function updateTemplateValidationBadge(templateName) {
        const badgeElement = document.querySelector(`.template-validation-badge[data-template-name="${templateName}"]`);
        if (!badgeElement) {
            console.warn(`🔍 Template validation badge not found for: ${templateName}`);
            return false;
        }

        // Calculate validation status for this template
        const mdFiles = getTemplateFiles(templateName); // We'll need to implement this helper
        if (!mdFiles || mdFiles.length === 0) {
            badgeElement.innerHTML = ''; // No files, no badge
            return true;
        }

        let hasValidatedFiles = false;
        let hasUnvalidatedFiles = false;

        for (const mdFile of mdFiles) {
            const filePath = templateName + "/" + mdFile.name;
            const fileIsValidated = isTemplateValidated(filePath);
            if (fileIsValidated) {
                hasValidatedFiles = true;
            } else {
                hasUnvalidatedFiles = true;
            }
        }

        // Generate badge HTML based on validation status
        let badgeHTML = '';
        if (hasValidatedFiles && !hasUnvalidatedFiles) {
            // All files validated
            badgeHTML = `<span style="
                background: #28a745; 
                color: white; 
                padding: 2px 6px; 
                border-radius: 3px; 
                font-size: 11px; 
                margin-left: 8px;
                font-weight: normal;
            ">✓ ALL VALIDATED</span>`;
        } else if (hasValidatedFiles && hasUnvalidatedFiles) {
            // Some files validated
            badgeHTML = `<span style="
                background: #007bff; 
                color: white; 
                padding: 2px 6px; 
                border-radius: 3px; 
                font-size: 11px; 
                margin-left: 8px;
                font-weight: normal;
            ">◐ PARTIALLY VALIDATED</span>`;
        } else {
            // No files validated
            badgeHTML = `<span style="
                background: #ffc107; 
                color: #856404; 
                padding: 2px 6px; 
                border-radius: 3px; 
                font-size: 11px; 
                margin-left: 8px;
                font-weight: normal;
            ">⚠ NEEDS VALIDATION</span>`;
        }

        badgeElement.innerHTML = badgeHTML;

        // Also update row background color
        const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
        if (templateRow) {
            let rowBackgroundColor = '';
            if (hasValidatedFiles && !hasUnvalidatedFiles) {
                rowBackgroundColor = 'background: linear-gradient(90deg, #f8fff8 0%, #ffffff 100%);';
            } else if (hasValidatedFiles && hasUnvalidatedFiles) {
                rowBackgroundColor = 'background: linear-gradient(90deg, #fff5f0 0%, #ffffff 100%);';
            } else {
                rowBackgroundColor = 'background: linear-gradient(90deg, #fffdf0 0%, #ffffff 100%);';
            }
            templateRow.style = `border-bottom: 5px solid #183F71; ${rowBackgroundColor}`;
        }

        console.log(`🎯 Updated template validation badge: ${templateName}`);
        return true;
    }

    /**
     * Update individual file validation badge without full table rebuild
     */
    function updateFileValidationBadge(filePath, isIncludedFile = false) {
        const badgeElement = document.querySelector(`.file-validation-badge[data-file-path="${filePath}"]`);
        if (!badgeElement) {
            console.warn(`🔍 File validation badge not found for: ${filePath}`);
            return false;
        }

        const isValid = isTemplateValidated(filePath);

        // Only show badges for included files or validated files
        // Non-included, non-validated files get no badge
        if (!isValid && !isIncludedFile) {
            badgeElement.innerHTML = ''; // No badge for non-included, non-validated files
            return true;
        }

        const badgeHTML = isValid ?
            `<span style="
                background: #28a745; 
                color: white; 
                padding: 1px 4px; 
                border-radius: 2px; 
                font-size: 10px; 
                margin-left: 6px;
                font-weight: normal;
                display: inline-block;
            ">✓</span>` :
            `<span style="
                background: #ffc107; 
                color: #856404; 
                padding: 1px 4px; 
                border-radius: 2px; 
                font-size: 10px; 
                margin-left: 6px;
                font-weight: normal;
                display: inline-block;
            ">⚠</span>`;

        badgeElement.innerHTML = badgeHTML;
        console.log(`🎯 Updated file validation badge: ${filePath} = ${isValid}`);
        return true;
    }

    /**
     * Helper function to get template files (needed for template-level badge calculation)
     */
    function getTemplateFiles(templateName) {
        // Find the template row using data-pub-name attribute
        const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
        if (!templateRow) return null;

        return Array.from(templateRow.querySelectorAll('.file-validation-badge[data-file-path]'), badge => ({
            name: badge.getAttribute('data-file-path').slice(templateName.length + 1)
        }));
    }

    /**
     * Targeted refresh for a specific template path (most efficient)
     */
    async function refreshSpecificTemplateValidation(templatePath) {
        if (!templatePath) return;

        // 🛡️ DEFENSIVE: Don't interfere with active conversion processes
        // Check if there's an active conversion by looking for conversion status elements
        const workingAnimation = document.getElementById('working_animation');
        const isConverting = workingAnimation && workingAnimation.classList.contains('show');

        if (isConverting) {
            console.log(`⚠️ Converting in progress, but proceeding with validation update: ${templatePath}`);
            // Temporarily allowing updates during conversion for debugging
            // return;
        }

        // Extract template name from path (e.g., "1_Directors_Handbook/file.md" -> "1_Directors_Handbook")
        const templateName = templatePath.split('/')[0];
        const fileName = templatePath.split('/').pop();

        console.log(`🎯 Refreshing validation for specific template: ${templateName} (triggered by ${templatePath})`);

        // Check if file is included or primary template
        let isIncludedFile = false;
        if (window.templateIncludedFiles && window.templateIncludedFiles.has(templateName)) {
            isIncludedFile = window.templateIncludedFiles.get(templateName).has(fileName);
        }
        const isPrimaryTemplate = fileName === templateName + '.md' || fileName.includes(templateName);

        // Update the specific file badge
        const fileUpdated = updateFileValidationBadge(templatePath, isIncludedFile || isPrimaryTemplate);

        // Update the template-level badge (recalculates all files in template)
        const templateUpdated = updateTemplateValidationBadge(templateName);

        if (fileUpdated || templateUpdated) {
            updatePackagePublishTabState();
            console.log(`✅ Updated validation badges for template: ${templateName}`);
        } else {
            console.warn(`⚠️ Could not find badges to update for: ${templatePath}`);
        }
    }

    // Update Package & Publish tab state based on current template validation
    function updatePackagePublishTabState() {
        const currentMode = getCurrentModeForStorage();
        if (currentMode !== 'author') {
            return; // Only applies to author mode
        }

        const selectedTemplate = getLastPublicationSelection();
        const isValid = selectedTemplate && isTemplateValidated(selectedTemplate.selectedMdFile);

        // Find the Package & Publish tab button
        const packagePublishButton = document.querySelector('img[onclick*="package-publish"]') ||
            document.getElementById('progress_publish_img');

        if (packagePublishButton) {
            if (isValid) {
                // Enable Package & Publish tab
                packagePublishButton.style.opacity = '1';
                packagePublishButton.style.cursor = 'pointer';
                packagePublishButton.style.filter = 'none';
                packagePublishButton.title = 'Package & Publish validated template';
            } else {
                // Disable Package & Publish tab
                packagePublishButton.style.opacity = '0.5';
                packagePublishButton.style.cursor = 'not-allowed';
                packagePublishButton.style.filter = 'grayscale(100%)';
                packagePublishButton.title = 'Template must be validated in Test Publish before packaging';
            }
        }

        console.log(`📦 Package & Publish tab state updated: ${isValid ? 'enabled' : 'disabled'} for template ${selectedTemplate?.selectedMdFile || 'none'}`);
    }

    // Initialize validation tracking when page loads
    document.addEventListener('DOMContentLoaded', function() {
        console.log('🔄 DOMContentLoaded fired - initializing validation tracking...');
        initializeValidationTracking();
        updatePackagePublishTabState();
        console.log('✅ DOMContentLoaded validation tracking initialization complete');
    });

    // Keep publish validation state synchronized with editor saves.
    document.addEventListener('hoakit:file-saved', async function(evt) {
        try {
            const rawPath = evt?.detail?.pathFile || '';
            const normalizedPath = normalizeValidationPath(rawPath);
            if (!normalizedPath) return;

            console.log(`🔄 Save event received; invalidating validation state for: ${normalizedPath}`);
            if (typeof invalidateTemplate === 'function') {
                await invalidateTemplate(normalizedPath);
            }
            if (typeof invalidateTemplateCache === 'function') {
                invalidateTemplateCache();
            }
        } catch (syncErr) {
            console.warn('⚠️ Could not synchronize validation state after save event:', syncErr);
        }
    });

    /**
     * Template Validation Functions for Test Publish
     * Validates templates before conversion to prevent invalid documents
     */

    // Validate the selected template before conversion
    async function validateSelectedTemplate(selectedTemplate) {
        Logger.debug('🔍 Starting Test Publish template validation...', selectedTemplate);
        const perfEnabled = !!window.HOA_CONFIG?.validationTiming;
        const perfStart = perfEnabled ? performance.now() : 0;
        const templateIdForStatus = window._currentValidationTemplateId ||
            (selectedTemplate.publicationName || (selectedTemplate.selectedMdFile || '').split('/')[0] || 'template').replace(/[^a-zA-Z0-9]/g, '_');
        const updateValidationProgress = (msg) => {
            if (typeof showProcessingStatusInTemplateRow !== 'function') return;
            showProcessingStatusInTemplateRow(
                templateIdForStatus,
                `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> Validating: ${msg}`,
                window.HOA_THEME_COLORS?.darkest || '#183F71'
            );
        };

        // 🚀 SIMPLE CACHE BYPASS: If bypassCache is true, clear validation cache first
        if (selectedTemplate.bypassCache) {
            Logger.debug('🚀 BYPASSING CACHE: Clearing validation cache for Test Publish');
            const templatePath = selectedTemplate.selectedMdFile;
            if (window.validatedTemplates && templatePath) {
                // Clear all possible path formats from cache
                const normalizedPath = templatePath.startsWith('templates/') ?
                    templatePath.substring('templates/'.length) : templatePath;
                const prefixedPath = templatePath.startsWith('templates/') ?
                    templatePath : 'templates/' + templatePath;

                window.validatedTemplates.delete(templatePath);
                window.validatedTemplates.delete(normalizedPath);
                window.validatedTemplates.delete(prefixedPath);

                Logger.debug('🗑️ CACHE CLEARED: Removed cache entries for current template only:', {
                    templatePath,
                    normalizedPath,
                    prefixedPath
                });

                // 🚫 DON'T SAVE: We're about to validate and will save the new results
                // Saving here would persist the cleared state if validation fails
                // saveValidationTracking();
            }
        }

        // Cache-first fast path: skip full re-validation when status is already valid.
        // isTemplateValidated() performs async staleness checks and self-invalidates when modified.
        if (!selectedTemplate.bypassCache && selectedTemplate.selectedMdFile && typeof isTemplateValidated === 'function') {
            const alreadyValidated = isTemplateValidated(selectedTemplate.selectedMdFile);
            if (alreadyValidated) {
                const getValidationEntry = (path) => {
                    if (!window.validatedTemplates || !path) return null;
                    const normalizedPath = path.startsWith('templates/') ? path.substring('templates/'.length) : path;
                    const prefixedPath = path.startsWith('templates/') ? path : 'templates/' + path;
                    return window.validatedTemplates.get(path) ||
                        window.validatedTemplates.get(normalizedPath) ||
                        window.validatedTemplates.get(prefixedPath) ||
                        null;
                };

                const selectedPath = selectedTemplate.selectedMdFile;
                const templateFolder = selectedPath.split('/')[0] || '';
                const includeSet = window.templateIncludedFiles?.get(templateFolder) || new Set();
                const includePaths = Array.from(includeSet)
                    .map(file => resolveValidationIncludePath(templateFolder, file));
                const pathsToVerify = [selectedPath, ...includePaths];

                // Validate staleness synchronously before trusting a cached pass.
                // If ANY dependency changed, force a full validation run now.
                if (typeof checkFileModificationTime === 'function') {
                    let staleDetected = false;

                    for (const path of pathsToVerify) {
                        const entry = getValidationEntry(path);
                        if (!entry || entry.validated !== true || !entry.timestamp) {
                            staleDetected = true;
                            break;
                        }
                        const isModified = await checkFileModificationTime(path, entry.timestamp);
                        if (isModified) {
                            staleDetected = true;
                            break;
                        }
                    }

                    if (staleDetected) {
                        Logger.debug('♻️ Cache stale for template or included file; running full validation now.');
                        updateValidationProgress('cache stale, revalidating changed files...');
                        for (const path of pathsToVerify) {
                            const normalizedPath = path.startsWith('templates/') ? path.substring('templates/'.length) : path;
                            const prefixedPath = path.startsWith('templates/') ? path : 'templates/' + path;
                            window.validatedTemplates?.delete(path);
                            window.validatedTemplates?.delete(normalizedPath);
                            window.validatedTemplates?.delete(prefixedPath);
                        }
                        saveValidationTracking();
                    } else {
                        Logger.debug('⚡ Using cached template validation status:', selectedTemplate.selectedMdFile);
                        updateValidationProgress('all validation files unchanged (cache hit)');
                        if (perfEnabled) {
                            const elapsed = Math.round(performance.now() - perfStart);
                            console.log(`⏱️ Validation timing [cache-hit]: total=${elapsed}ms template=${selectedTemplate.selectedMdFile}`);
                        }
                        return {
                            isValid: true,
                            result: {
                                success: true,
                                totalErrors: 0,
                                cachedValidation: true,
                                progressSummary: {
                                    mode: 'cache-hit',
                                    detail: 'all validation files unchanged'
                                }
                            },
                            selectedTemplate
                        };
                    }
                }

                Logger.debug('⚡ Using cached template validation status:', selectedTemplate.selectedMdFile);
                updateValidationProgress('using cached validation status');
                if (perfEnabled) {
                    const elapsed = Math.round(performance.now() - perfStart);
                    console.log(`⏱️ Validation timing [cache-hit]: total=${elapsed}ms template=${selectedTemplate.selectedMdFile}`);
                }
                return {
                    isValid: true,
                    result: {
                        success: true,
                        totalErrors: 0,
                        cachedValidation: true,
                        progressSummary: {
                            mode: 'cache-hit',
                            detail: 'cached validation status reused'
                        }
                    },
                    selectedTemplate
                };
            }
        }

        try {
            const tProfileStart = perfEnabled ? performance.now() : 0;
            // Get selected test profile for validation context
            const selectedProfile = getSelectedTestProfile();
            if (!selectedProfile) {
                return {
                    isValid: false,
                    error: "No test profile selected for validation. Please select a test profile.",
                    errorType: 'no-profile'
                };
            }
            const tProfileMs = perfEnabled ? Math.round(performance.now() - tProfileStart) : 0;

            console.log('👤 Using test profile for validation:', selectedProfile.displayName || selectedProfile.filename);

            // Load template content using author ID for file operations
            const tLoadStart = perfEnabled ? performance.now() : 0;
            const templateContent = await loadTemplateContent(selectedTemplate.selectedMdFile);
            const templateFolderPath = extractTemplateFolderPath(selectedTemplate.selectedMdFile);
            const tLoadMs = perfEnabled ? Math.round(performance.now() - tLoadStart) : 0;

            console.log('📄 Template loaded successfully');
            console.log('📁 Template folder path:', templateFolderPath);

            const templateFolder = (selectedTemplate.selectedMdFile || '').split('/')[0] || '';
            updateValidationProgress('loading publication settings');
            if (!await loadPublicationMetadata(templateFolder, selectedTemplate.selectedMdFile)) {
                throw new Error('Could not load publication metadata and settings for validation. See the console for details.');
            }

            // LEGACY MODEL (restored): precheck included files individually,
            // and only recheck files that are invalid or modified.
            const getValidationEntry = (path) => {
                if (!window.validatedTemplates || !path) return null;
                const normalizedPath = path.startsWith('templates/') ? path.substring('templates/'.length) : path;
                const prefixedPath = path.startsWith('templates/') ? path : 'templates/' + path;
                return window.validatedTemplates.get(path) ||
                    window.validatedTemplates.get(normalizedPath) ||
                    window.validatedTemplates.get(prefixedPath) ||
                    null;
            };

            const extractIncludeFileNames = (content) => {
                const out = [];
                const re = /\{(include|includeOnce|require|requireOnce)\(\s*["']([^"']+)["']\s*\)\}/g;
                const searchable = maskFencedCodeForScanning(String(content || ''));
                let m;
                while ((m = re.exec(searchable)) !== null) {
                    out.push(String(m[2] || '').trim());
                }
                return out;
            };

            // Use existing include membership map when available to avoid repeated recursive scans.
            // Recompute only when forcing fresh or when map missing.
            let discoveredIncludes = window.templateIncludedFiles?.get(templateFolder) || null;
            const shouldRecomputeIncludeGraph = true;

            if (shouldRecomputeIncludeGraph) {
                discoveredIncludes = new Set();
                const visited = new Set();
                const collectIncludesRecursive = async (relativeFilePath, content) => {
                    if (!content) return;
                    const includeNames = extractIncludeFileNames(content);
                    for (const includeName of includeNames) {
                        if (!includeName) continue;
                        if (!discoveredIncludes.has(includeName)) {
                            discoveredIncludes.add(includeName);
                        }

                        const nestedRelativePath = includeName;
                        const nestedFullPath = `${templateFolder}/${nestedRelativePath}`;
                        if (visited.has(nestedFullPath)) continue;
                        visited.add(nestedFullPath);
                        try {
                            const nestedContent = await loadTemplateContent(nestedFullPath);
                            await collectIncludesRecursive(nestedRelativePath, nestedContent);
                        } catch (nestedLoadErr) {
                            // Missing nested include will be reported during include file validation pass.
                        }
                    }
                };

                await collectIncludesRecursive(selectedTemplate.selectedMdFile, templateContent);
            }

            // Keep included-file map authoritative for badges and dependency checks.
            if (!window.templateIncludedFiles) {
                window.templateIncludedFiles = new Map();
            }
            window.templateIncludedFiles.set(templateFolder, discoveredIncludes);

            const includePaths = Array.from(discoveredIncludes).map(fileName => resolveValidationIncludePath(templateFolder, fileName));
            Logger.debug(`📌 Include-chain precheck: discovered ${includePaths.length} include file(s).`);
            updateValidationProgress(`include chain discovered (${includePaths.length} file${includePaths.length === 1 ? '' : 's'})`);

            // If no includes are present, keep current differentiated validation fallback.
            if (includePaths.length > 0) {
                const includeValidationResult = {
                    success: true,
                    includeErrors: [],
                    expressionErrors: [],
                    filesWithErrors: [],
                    totalErrors: 0,
                    processedContent: null,
                    timings: {}
                };

                let skippedValidCount = 0;
                let revalidatedCount = 0;
                let processedCount = 0;

                updateValidationProgress(`checking include files [0/${includePaths.length}]...`);

                for (const fullPath of includePaths) {
                    processedCount++;
                    const entry = getValidationEntry(fullPath);
                    let needsValidation = selectedTemplate.bypassCache || !entry || entry.validated !== true;

                    // Fast path: when not forcing fresh, trust validated entries and avoid
                    // per-file mod-time network checks on every publish click.
                    if (!needsValidation && selectedTemplate.bypassCache && entry && entry.timestamp && typeof checkFileModificationTime === 'function') {
                        const modified = await checkFileModificationTime(fullPath, entry.timestamp);
                        if (modified) {
                            needsValidation = true;
                            const normalized = fullPath.startsWith('templates/') ? fullPath.substring('templates/'.length) : fullPath;
                            const prefixed = fullPath.startsWith('templates/') ? fullPath : 'templates/' + fullPath;
                            window.validatedTemplates?.delete(fullPath);
                            window.validatedTemplates?.delete(normalized);
                            window.validatedTemplates?.delete(prefixed);
                        }
                    }

                    if (!needsValidation) {
                        skippedValidCount++;
                        const shortName = String(fullPath).split('/').pop() || fullPath;
                        updateValidationProgress(`skip unchanged ${processedCount}/${includePaths.length}: ${shortName}`);
                        Logger.debug(`✅ Include precheck: unchanged valid file skipped: ${fullPath}`);
                        continue;
                    }

                    revalidatedCount++;
                    const shortName = String(fullPath).split('/').pop() || fullPath;
                    updateValidationProgress(`checking ${processedCount}/${includePaths.length}: ${shortName}`);

                    try {
                        const fileContent = await loadTemplateContent(fullPath);

                        window.genErrNum = 0;
                        window.genErrors = [];
                        if (window.templateDebugger) {
                            window.templateDebugger.reset();
                            window.templateDebugger.originalContent = fileContent;
                            window.templateDebugger.content = fileContent;
                        }

                        if (/\{[^}]+\}/.test(fileContent) && typeof evalExpressions === 'function') {
                            await evalExpressions('template', `included-file:${fullPath}`, fileContent);
                        }

                        if (window.genErrNum > 0) {
                            includeValidationResult.success = false;
                            includeValidationResult.totalErrors += window.genErrNum;
                            includeValidationResult.filesWithErrors.push({
                                filename: fullPath,
                                errorCount: window.genErrNum,
                                errors: (window.genErrors || []).slice(1, window.genErrNum + 1)
                            });

                            for (let i = 1; i <= window.genErrNum; i++) {
                                const err = window.genErrors?.[i];
                                includeValidationResult.expressionErrors.push({
                                    phase: 'include-file',
                                    error: err?.error || err?.enhancedError || 'Expression evaluation error',
                                    expression: err?.expression || err?.fullMatch || '',
                                    filePath: fullPath,
                                    location: fullPath,
                                    lineNumber: err?.lineNumber
                                });
                            }
                        }
                    } catch (fileErr) {
                        includeValidationResult.success = false;
                        includeValidationResult.totalErrors += 1;
                        includeValidationResult.filesWithErrors.push({
                            filename: fullPath,
                            errorCount: 1,
                            errors: [{
                                error: `Failed to load/validate include file: ${fileErr.message}`
                            }]
                        });
                        includeValidationResult.includeErrors.push({
                            filePath: fullPath,
                            error: fileErr.message
                        });
                    }
                }

                // Persist cache removals for modified include dependencies.
                saveValidationTracking();

                includeValidationResult.progressSummary = {
                    mode: 'include-precheck',
                    includes: includePaths.length,
                    skipped: skippedValidCount,
                    checked: revalidatedCount,
                    errors: includeValidationResult.filesWithErrors.length
                };

                updateValidationProgress(`done includes=${includePaths.length}, skipped=${skippedValidCount}, checked=${revalidatedCount}, errors=${includeValidationResult.filesWithErrors.length}`);

                if (window.HOA_CONFIG?.debug) {
                    console.log(`🧪 Include precheck summary: includes=${includePaths.length}, skippedValid=${skippedValidCount}, revalidated=${revalidatedCount}, filesWithErrors=${includeValidationResult.filesWithErrors.length}`);
                }

                // Preserve existing flow/output shape.
                const tAnalyzeStart = perfEnabled ? performance.now() : 0;
                const analyzeResult = await analyzeValidationResult(includeValidationResult, selectedTemplate);
                const tAnalyzeMs = perfEnabled ? Math.round(performance.now() - tAnalyzeStart) : 0;
                if (perfEnabled) {
                    const totalMs = Math.round(performance.now() - perfStart);
                    console.log(`⏱️ Validation timing [include-precheck]: total=${totalMs}ms profile=${tProfileMs}ms load=${tLoadMs}ms analyze=${tAnalyzeMs}ms template=${selectedTemplate.selectedMdFile} includes=${includePaths.length}`);
                }
                return analyzeResult;
            }

            // 🆕 DIFFERENTIATED VALIDATION: Use Test & Debug approach with primary template validation first
            updateValidationProgress('running primary/combined fallback checks...');
            Logger.debug('🔄 Running differentiated template validation (Test & Debug approach)...');
            const tDiffStart = perfEnabled ? performance.now() : 0;
            const validationResult = await validateTemplateWithDifferentiatedApproach(
                templateContent,
                templateFolderPath,
                selectedProfile,
                selectedTemplate.selectedMdFile || ''
            );
            const tDiffMs = perfEnabled ? Math.round(performance.now() - tDiffStart) : 0;

            console.log('📊 Validation result:', validationResult);
            console.log('📏 Validation result processedContent length:', validationResult.processedContent?.length || 0);
            console.log('📄 Validation result processedContent preview:', validationResult.processedContent?.substring(0, 300));

            // Analyze validation results using same logic as before
            const tAnalyzeStart = perfEnabled ? performance.now() : 0;
            const analyzeResult = await analyzeValidationResult(validationResult, selectedTemplate);
            const tAnalyzeMs = perfEnabled ? Math.round(performance.now() - tAnalyzeStart) : 0;
            console.log('🔍 analyzeValidationResult returned:', analyzeResult);
            console.log('🔍 analyzeResult.result.processedContent length:', analyzeResult.result?.processedContent?.length || 0);
            if (perfEnabled) {
                const totalMs = Math.round(performance.now() - perfStart);
                const phaseTimings = validationResult?.timings || {};
                const p0 = phaseTimings.phase0Ms ?? 'n/a';
                const p1 = phaseTimings.phase1Ms ?? 'n/a';
                const p2 = phaseTimings.phase2Ms ?? 'n/a';
                const p3 = phaseTimings.phase3Ms ?? 'n/a';
                console.log(`⏱️ Validation timing [full]: total=${totalMs}ms profile=${tProfileMs}ms load=${tLoadMs}ms diff=${tDiffMs}ms analyze=${tAnalyzeMs}ms phase0=${p0}ms phase1=${p1}ms phase2=${p2}ms phase3=${p3}ms template=${selectedTemplate.selectedMdFile}`);
            }
            return analyzeResult;

        } catch (error) {
            console.error('❌ Template validation failed:', error);

            // Check if this is a file not found error - look for FILE_NOT_FOUND anywhere in the message
            if (error.message.includes('FILE_NOT_FOUND:')) {
                // Extract the original FILE_NOT_FOUND message
                const fileNotFoundMatch = error.message.match(/FILE_NOT_FOUND:\s*(.+)/);
                const cleanMessage = fileNotFoundMatch ? fileNotFoundMatch[1] : 'The template file does not exist.';

                return {
                    isValid: false,
                    error: cleanMessage,
                    errorType: 'file-not-found'
                };
            }

            // Other validation errors
            return {
                isValid: false,
                error: `Validation failed: ${error.message}`,
                errorType: 'validation-error'
            };
        }
    }

    // 🆕 NEW: Differentiated validation approach adapted from Test & Debug
    async function validateTemplateWithDifferentiatedApproach(templateContent, templateFolderPath, selectedProfile, selectedMdFile = '') {
        Logger.debug('🔧 Starting differentiated template validation (primary template first)...');
        const perfEnabled = !!window.HOA_CONFIG?.validationTiming;
        const perfTotalStart = perfEnabled ? performance.now() : 0;
        Logger.debug('📏 INITIAL CONTENT LENGTH:', templateContent.length, 'chars');
        Logger.debug('📄 INITIAL CONTENT PREVIEW (first 500 chars):', templateContent.substring(0, 500));
        Logger.debug('📄 INITIAL CONTENT PREVIEW (last 500 chars):', templateContent.substring(templateContent.length - 500));

        // Initialize validation tracking
        const validationResult = {
            success: true,
            includeErrors: [],
            expressionErrors: [],
            filesWithErrors: [], // Track which files have errors
            totalErrors: 0,
            processedContent: templateContent,
            timings: {}
        };
        Logger.debug('✅ validationResult initialized with processedContent =', validationResult.processedContent.length, 'chars');

        // PHASE 0: VALIDATE PRIMARY TEMPLATE FIRST (before includes)
        Logger.debug('🔍 PHASE 0: Validating primary template before include processing...');
        const phase0Start = perfEnabled ? performance.now() : 0;

        try {
            // Set up profile data for validation (similar to Test & Debug)
            await setupProfileDataForValidation(selectedProfile, templateFolderPath, selectedMdFile);

            // Reset template debugger for validation
            if (window.templateDebugger) {
                window.templateDebugger.reset();
                window.templateDebugger.originalContent = templateContent;
                window.templateDebugger.content = templateContent;
            }

            // 🚨 CRITICAL FIX: Reset global error state (same as Test & Debug does)
            window.genErrNum = 0;
            window.genErrors = [];
            Logger.debug('🔄 Reset global error state for fresh validation');

            // 🔧 CRITICAL FIX: Declare includePatterns at function scope so restoration can access it
            let includePatterns = [];

            // Check for expressions in the primary template only (before includes)
            const primaryTemplateHasExpressions = /\{[^}]+\}/.test(templateContent);
            console.log(`🔍 PRIMARY TEMPLATE ANALYSIS:`, {
                hasExpressions: primaryTemplateHasExpressions,
                contentLength: templateContent.length,
                contentPreview: templateContent.substring(0, 100) + '...'
            });

            if (primaryTemplateHasExpressions) {
                Logger.debug('🔧 Primary template contains expressions - validating...');

                // 🔧 CRITICAL FIX: Remove include patterns before validation
                // Include patterns should be processed by genDoc2's pattern matching, not expression evaluation
                let contentForValidation = templateContent;
                const includeRegex = /\{(include|includeOnce|require|requireOnce)\([^)]+\)\}/g;
                let match;
                let placeholderIndex = 0;

                while ((match = includeRegex.exec(maskFencedCodeForScanning(templateContent))) !== null) {
                    const placeholder = `__INCLUDE_PLACEHOLDER_${placeholderIndex}__`;
                    includePatterns.push({
                        placeholder,
                        original: match[0],
                        index: match.index
                    });
                    placeholderIndex++;
                }
                for (const item of [...includePatterns].reverse()) {
                    contentForValidation = contentForValidation.slice(0, item.index) +
                        item.placeholder + contentForValidation.slice(item.index + item.original.length);
                }

                if (includePatterns.length > 0) {
                    window.Logger.debug(`Phase 0: Replaced ${includePatterns.length} include patterns with placeholders for validation`);
                }

                // Use evalExpressions from profiler_form.php (same as Test & Debug)
                if (typeof evalExpressions === 'function') {
                    const primaryValidation = await evalExpressions('template', 'primary-template', contentForValidation);

                    // 🚨 BUG FIX: Check the actual return value from evalExpressions instead of relying on window.templateDebugger
                    // The unified evaluation system may not populate templateDebugger the same way
                    let primaryErrors = 0;
                    let primaryErrorsArray = [];

                    // Check multiple error sources
                    if (window.templateDebugger && window.templateDebugger.totalErrors > 0) {
                        primaryErrors = window.templateDebugger.totalErrors;
                        primaryErrorsArray = window.templateDebugger.errors || [];
                    }

                    // 🚨 PROPER FIX: evalExpressions() only returns processed text, errors are stored in global genErrNum
                    // Check the actual error count from global variables (how evalExpressions works)
                    if (window.genErrNum > 0) {
                        primaryErrors = Math.max(primaryErrors, window.genErrNum);
                        if (window.genErrors && Array.isArray(window.genErrors)) {
                            // Convert genErrors array to expected format (skip index 0 which is empty)
                            for (let i = 1; i <= window.genErrNum; i++) {
                                if (window.genErrors[i]) {
                                    primaryErrorsArray.push({
                                        error: window.genErrors[i].error || window.genErrors[i].enhancedError,
                                        expression: window.genErrors[i].expression,
                                        location: 'primary template file (evalExpressions)'
                                    });
                                }
                            }
                        }
                        console.log(`Found ${window.genErrNum} errors in primary template`);
                    }

                    // Also check if evalExpressions returned error information directly (legacy check)
                    if (primaryValidation && typeof primaryValidation === 'object') {
                        if (primaryValidation.totalErrors > 0) {
                            primaryErrors = Math.max(primaryErrors, primaryValidation.totalErrors);
                            if (primaryValidation.errors && Array.isArray(primaryValidation.errors)) {
                                primaryErrorsArray = primaryErrorsArray.concat(primaryValidation.errors);
                            }
                            console.log(`Found ${primaryValidation.totalErrors} errors in validation result`);
                        }
                    }

                    // Debug: Check error detection from multiple sources
                    Logger.debug(`Primary error count: ${primaryErrors} (genErrNum: ${window.genErrNum || 0})`);

                    if (primaryErrors > 0) {
                        console.log(`Primary template validation failed: ${primaryErrors} errors found`);

                        // 🆕 FILTER EXPECTED ERRORS: During Phase 0 (before includes), "Can't find variable" errors
                        // are expected because included files haven't been processed yet. Filter these out and
                        // only report errors that are genuine syntax/logic issues.
                        const filteredErrors = primaryErrorsArray.filter(err => {
                            const errMsg = (err.message || err.error || '').toLowerCase();
                            const isUndefinedVar = errMsg.includes("can't find variable") ||
                                errMsg.includes('undefined variable') ||
                                errMsg.includes('not defined');
                            if (isUndefinedVar) {
                                console.log(`  ℹ️ Filtered out expected undefined variable error (will be resolved by includes): ${err.message || err.error}`);
                                return false; // Filter out
                            }
                            return true; // Keep other error types
                        });

                        if (filteredErrors.length === 0) {
                            console.log('✅ All primary template errors were undefined variables (expected before includes). Proceeding to Phase 1...');
                            // Don't return early - continue to include processing
                        } else {
                            console.log(`Primary template validation failed: ${filteredErrors.length} genuine errors found`);

                            // 🆕 SMART ERROR ATTRIBUTION: Parse primary template to identify included files
                            // Since errors were found during primary template evaluation (which includes all content),
                            // the errors are likely in one of the included files
                            console.log('🔍 Parsing primary template to identify included files with errors...');
                            console.log('📋 Template content preview:', templateContent.substring(0, 200));

                            const includeRegex = /\{(include|includeOnce|require|requireOnce)\(\s*["']([^"']+)["']\s*\)\}/g;
                            let includeMatch;
                            const includedFilesList = [];

                            while ((includeMatch = includeRegex.exec(maskFencedCodeForScanning(templateContent))) !== null) {
                                const includedFileName = includeMatch[2].trim();
                                includedFilesList.push(includedFileName);
                                console.log(`  📌 Found included file: ${includedFileName}`);
                            }

                            console.log(`📊 Regex completed. Found ${includedFilesList.length} included files.`);

                            if (includedFilesList.length > 0) {
                                console.log(`📊 Primary template includes ${includedFilesList.length} file(s). Checking which need validation...`);

                                // Extract publication name from templateFolderPath for proper path construction
                                const pubNameMatch = templateFolderPath.match(/templates\/([^\/]+)\//);
                                const pubName = pubNameMatch ? pubNameMatch[1] : '';
                                console.log(`📁 Extracted publication name: "${pubName}" from path: ${templateFolderPath}`);

                                // Only add files that haven't been validated yet
                                // Check validation status for each file
                                let unvalidatedFiles = 0;
                                for (const fileName of includedFilesList) {
                                    // Path should be: PublicationName/filename.md
                                    const filePath = pubName ? `${pubName}/${fileName}` : fileName;

                                    // Check if this file is already validated via Test & Debug
                                    const isValidated = isTemplateValidated(filePath);
                                    console.log(`📋 Checking ${filePath}: validated=${isValidated}`);

                                    if (!isValidated) {
                                        // Only add unvalidated files to error list
                                        console.log(`📊 Adding ${filePath} to error list (not yet validated)`);

                                        validationResult.filesWithErrors.push({
                                            filename: fileName,
                                            errorCount: '?', // Unknown - errors found in combined content
                                            errors: [{
                                                error: 'Errors detected during combined template validation. Test this file individually to identify specific issues.'
                                            }]
                                        });
                                        unvalidatedFiles++;
                                    } else {
                                        console.log(`✅ Skipping ${filePath} - already validated in Test & Debug`);
                                    }
                                }

                                console.log(`📊 Found ${unvalidatedFiles} unvalidated files out of ${includedFilesList.length} total`);
                            } else {
                                console.warn('⚠️ No included files found, but errors exist. This might be a primary template issue.');
                            }

                            // Collect primary template errors
                            for (let i = 0; i < filteredErrors.length; i++) {
                                const error = filteredErrors[i];
                                validationResult.expressionErrors.push({
                                    phase: 'primary-template',
                                    error: error.message || error.error || error,
                                    expression: error.expression || 'unknown',
                                    location: 'primary template file (before includes)'
                                });
                            }

                            validationResult.totalErrors = filteredErrors.length;
                            validationResult.success = false;

                            // Return immediately - don't process includes if primary template has genuine errors
                            console.log('❌ Stopping validation - primary template has genuine errors');
                            console.log('🔍 EARLY RETURN - processedContent length:', validationResult.processedContent?.length || 0);
                            console.log('🔍 EARLY RETURN - processedContent preview:', validationResult.processedContent?.substring(0, 200));
                            return validationResult;
                        }
                    } else {
                        Logger.debug('✅ Primary template validation passed - proceeding to includes');
                    }
                } else {
                    console.warn('⚠️ evalExpressions function not available - skipping primary validation');
                }
            } else {
                console.log('ℹ️ Primary template has no expressions to validate - will still process includes');
            }

            // 🔧 CRITICAL FIX: Restore protected include patterns before Phase 1
            // Phase 0 replaced them with placeholders for validation - now restore originals
            // This must run OUTSIDE the conditionals to ensure it always executes
            if (includePatterns.length > 0) {
                for (const item of includePatterns.reverse()) {
                    templateContent = templateContent.replace(item.placeholder, item.original);
                }
                window.Logger.debug(`Phase 0: Restored ${includePatterns.length} include patterns for Phase 1 processing`);

                // Also update validationResult.processedContent so genDoc2 gets the restored content
                validationResult.processedContent = templateContent;
            }

        } catch (primaryError) {
            console.error('❌ Primary template validation failed:', primaryError);
            validationResult.expressionErrors.push({
                phase: 'primary-template',
                error: primaryError.message,
                location: 'primary template validation'
            });
            validationResult.totalErrors++;
            validationResult.success = false;
            if (perfEnabled) {
                validationResult.timings.phase0Ms = Math.round(performance.now() - phase0Start);
                validationResult.timings.totalMs = Math.round(performance.now() - perfTotalStart);
            }
            return validationResult;
        }
        if (perfEnabled) {
            validationResult.timings.phase0Ms = Math.round(performance.now() - phase0Start);
        }

        // PHASE 1: Process includes (adapted from Test & Debug)
        window.Logger.debug('Phase 1: Processing include statements');
        const phase1Start = perfEnabled ? performance.now() : 0;
        const detailedIncludeValidation = !!window.HOA_CONFIG?.validationDetailedIncludeChecks;
        let currentTextContent = templateContent;
        let includesProcessed = false;
        const includedFiles = []; // Track all included files for validation

        try {
            // Support all include variants: include, includeOnce, require, requireOnce
            const regex = /\{(include|includeOnce|require|requireOnce)\(([^)]+)\)\s*\}/g;
            let matches;
            let matchCount = 0;

            while ((matches = regex.exec(maskFencedCodeForScanning(currentTextContent))) !== null) {
                matchCount++;
                const fullMatch = matches[0];
                const includeFunction = matches[1]; // include, includeOnce, require, or requireOnce
                let filePath = matches[2].trim().replace(/^['"]|['"]$/g, '');

                console.log(`📥 Match #${matchCount}: ${includeFunction}("${filePath}")`);

                try {
                    console.log(`📥 Loading ${includeFunction} file: ${filePath}`);
                    const fullIncludeUrl = templateFolderPath + filePath;
                    Logger.debug(`🔗 Full include URL: ${fullIncludeUrl}`);

                    // Extract publication name from templateFolderPath for proper path construction
                    const pubNameMatch = templateFolderPath.match(/templates\/([^\/]+)\//);
                    const pubName = pubNameMatch ? pubNameMatch[1] : '';
                    const filePathForStorage = pubName ? `${pubName}/${filePath}` : filePath;

                    // Get the file using the same getFile function as Test & Debug
                    const fileContent = await getFile(fullIncludeUrl);

                    // Optional detailed include validation (expensive). Default off for performance.
                    if (detailedIncludeValidation) {
                        Logger.debug(`🔍 Validating included file: ${filePath}...`);

                        // Reset error state for this file
                        window.genErrNum = 0;
                        window.genErrors = [];

                        // Check if file has expressions to validate
                        if (/\{[^}]+\}/.test(fileContent)) {
                            Logger.debug(`  File has expressions - validating...`);

                            // Validate this individual file
                            if (typeof evalExpressions === 'function') {
                                await evalExpressions('template', `included-file:${filePath}`, fileContent);

                                // Check for errors in this specific file
                                if (window.genErrNum > 0) {
                                    console.log(`  ❌ Found ${window.genErrNum} errors in ${filePath}`);

                                    // DON'T mark files here - it triggers badge refresh that wipes Test & Debug data
                                    // Just track errors for display
                                    console.log(`📊 Tracking ${window.genErrNum} errors in ${filePath} for error display`);

                                    // Track this file as having errors
                                    validationResult.filesWithErrors.push({
                                        filename: filePath,
                                        errorCount: window.genErrNum,
                                        errors: window.genErrors.slice(1, window.genErrNum + 1) // Skip index 0
                                    });

                                    validationResult.totalErrors += window.genErrNum;
                                    validationResult.success = false;
                                } else {
                                    Logger.debug(`  ✅ ${filePath} validated successfully`);

                                    // DON'T mark files here - preserve Test & Debug validation data
                                    Logger.debug(`📊 File ${filePath} has no errors - no action needed`);
                                }
                            }
                        }
                    }

                    currentTextContent = currentTextContent.slice(0, matches.index) +
                        markPublicationSource(fileContent, filePath) + currentTextContent.slice(matches.index + fullMatch.length);
                    Logger.debug(`🔄 AFTER REPLACE - currentTextContent length: ${currentTextContent.length} chars`);
                    includesProcessed = true;
                    includedFiles.push(filePath);
                    regex.lastIndex = 0; // Reset regex index after modification

                    Logger.debug(`✅ Successfully included: ${filePath} (${fileContent.length} chars)`);
                    Logger.debug(`📏 CURRENT MERGED CONTENT LENGTH: ${currentTextContent.length} chars`);
                } catch (includeError) {
                    console.error(`❌ Failed to include file: ${filePath}`, includeError);
                    validationResult.includeErrors.push({
                        file: filePath,
                        error: includeError.message,
                        url: templateFolderPath + filePath
                    });
                    validationResult.filesWithErrors.push({
                        filename: filePath,
                        errorCount: 1,
                        errors: [{
                            error: `Failed to load: ${includeError.message}`
                        }]
                    });
                    validationResult.totalErrors++;
                    validationResult.success = false;
                    // Replace with error placeholder
                    currentTextContent = currentTextContent.slice(0, matches.index) +
                        `[INCLUDE_ERROR: ${filePath} - ${includeError.message}]` +
                        currentTextContent.slice(matches.index + fullMatch.length);
                    regex.lastIndex = 0;
                }
            }

            if (includesProcessed) {
                window.Logger.debug(`Phase 1 complete: Processed ${includedFiles.length} includes, content now ${currentTextContent.length} chars`);
            } else {
                window.Logger.debug("Phase 1: No includes found");
            }

        } catch (includeProcessingError) {
            console.error("❌ Error during include processing:", includeProcessingError);
            validationResult.includeErrors.push({
                file: 'include-processing',
                error: includeProcessingError.message
            });
            validationResult.totalErrors++;
        }
        if (perfEnabled) {
            validationResult.timings.phase1Ms = Math.round(performance.now() - phase1Start);
        }

        // PHASE 2: Validate expressions in combined content (adapted from Test & Debug)
        console.log("� PHASE 2: Validating expressions in combined content...");
        const phase2Start = perfEnabled ? performance.now() : 0;

        try {
            // Reset debugger for final validation
            if (window.templateDebugger) {
                window.templateDebugger.reset();
                window.templateDebugger.originalContent = currentTextContent;
                window.templateDebugger.content = currentTextContent;
            }

            // Final expression validation on combined content
            if (typeof evalExpressions === 'function') {
                const finalValidation = await evalExpressions('template', 'combined-content', currentTextContent);

                // 🚨 BUG FIX: Check both templateDebugger and evalExpressions return value for errors
                let combinedErrors = 0;
                let combinedErrorsArray = [];

                // Check window.templateDebugger
                if (window.templateDebugger && window.templateDebugger.totalErrors > 0) {
                    combinedErrors = window.templateDebugger.totalErrors;
                    combinedErrorsArray = window.templateDebugger.errors || [];
                }

                // Also check evalExpressions return value
                if (finalValidation && typeof finalValidation === 'object') {
                    if (finalValidation.totalErrors > 0) {
                        combinedErrors = Math.max(combinedErrors, finalValidation.totalErrors);
                        if (finalValidation.errors && Array.isArray(finalValidation.errors)) {
                            combinedErrorsArray = combinedErrorsArray.concat(finalValidation.errors);
                        }
                        console.log(`🔍 Found ${finalValidation.totalErrors} errors in evalExpressions return value for combined content`);
                    }
                }

                if (combinedErrors > 0) {
                    console.log(`⚠️ Found ${combinedErrors} errors in combined content`);

                    // Add combined content errors
                    for (let i = 0; i < combinedErrorsArray.length; i++) {
                        const error = combinedErrorsArray[i];
                        validationResult.expressionErrors.push({
                            phase: 'combined-content',
                            error: error.message || error.error || error,
                            expression: error.expression || 'unknown',
                            location: 'combined content (after includes)'
                        });
                    }

                    validationResult.totalErrors += combinedErrors;
                    validationResult.success = false;
                } else {
                    console.log('✅ Combined content validation passed');
                }

                validationResult.processedContent = currentTextContent;
                window.Logger.debug('Set validationResult.processedContent, length:', currentTextContent.length, 'chars');
            }

        } catch (expressionError) {
            console.error('❌ Expression validation failed:', expressionError);
            validationResult.expressionErrors.push({
                phase: 'combined-content',
                error: expressionError.message,
                location: 'expression validation'
            });
            validationResult.totalErrors++;
            validationResult.success = false;
        }
        if (perfEnabled) {
            validationResult.timings.phase2Ms = Math.round(performance.now() - phase2Start);
        }

        // PHASE 3: Verify referenced image files exist on disk
        // (catches errors that would otherwise only surface at PDF render time
        //  via place-image.lua: "Missing image file: ..."  → return code 83)
        const phase3Start = perfEnabled ? performance.now() : 0;
        try {
            const imageErrors = await validateImageReferences(currentTextContent, templateFolderPath);
            if (imageErrors.length > 0) {
                console.log(`⚠️ Found ${imageErrors.length} missing image reference(s)`);
                imageErrors.forEach(err => {
                    validationResult.expressionErrors.push({
                        phase: 'missing-image',
                        error: `Missing image file: ${err.path}`,
                        expression: err.fullMatch,
                        fullMatch: err.fullMatch,
                        location: 'image reference',
                        filePath: err.path
                    });
                });
                validationResult.totalErrors += imageErrors.length;
                validationResult.success = false;
            } else {
                console.log('✅ Image reference validation passed');
            }
        } catch (imageValidationError) {
            console.error('❌ Image validation failed:', imageValidationError);
            // Don't fail the whole validation if the image check itself errors;
            // PDF render will still catch missing images downstream.
        }
        if (perfEnabled) {
            validationResult.timings.phase3Ms = Math.round(performance.now() - phase3Start);
        }

        // Final validation assessment
        if (validationResult.totalErrors > 0) {
            validationResult.success = false;
        }

        if (perfEnabled) {
            validationResult.timings.totalMs = Math.round(performance.now() - perfTotalStart);
        }

        window.Logger.debug(`Validation complete: ${validationResult.success ? 'PASSED' : 'FAILED'} (${validationResult.totalErrors} errors)`);
        return validationResult;
    }

    // PHASE 3 helper: scan processed content for image references and verify each file exists.
    // Returns an array of { path, fullMatch } for missing images.
    async function validateImageReferences(content, templateFolderPath) {
        if (!content || !templateFolderPath) return [];

        // Normalize templateFolderPath to end with /
        const baseUrl = templateFolderPath.endsWith('/') ? templateFolderPath : templateFolderPath + '/';

        // Capture the destination, allowing spaces in filenames and an optional quoted title.
        const imageRegex = /!\[[^\]]*\]\(((?:\\.|[^)])+)\)/g;

        // Pandoc treats only closed fences as code blocks. Mask them for this scan
        // without changing the content sent to the publisher.
        const lines = content.split(/\r\n|\n|\r/);
        let fence = null;
        for (let i = 0; i < lines.length; i++) {
            let body = lines[i];
            if (fence) {
                for (let q = 0; q < fence.quotes; q++) {
                    const quote = body.match(/^ {0,3}>[ \t]?/);
                    if (!quote) {
                        fence = null;
                        break;
                    }
                    body = body.slice(quote[0].length);
                }
                if (fence && body.trim() && (body.match(/^ */)[0].length < fence.indent)) {
                    fence = null;
                }
                if (fence) {
                    const closing = body.match(/^( *)(`{3,}|~{3,})(.*)$/);
                    if (closing && closing[1].length >= fence.indent &&
                        closing[1].length <= fence.indent + 3 &&
                        closing[2][0] === fence.marker[0] &&
                        closing[2].length >= fence.marker.length && !closing[3].trim()) {
                        for (let j = fence.start; j <= i; j++) lines[j] = '';
                        fence = null;
                    }
                    continue;
                }
            }
            const opening = lines[i].match(/^((?: {0,3}>[ \t]?)*)( *)(?:([-+*]|\d{1,9}[.)])([ \t]+))?(`{3,}|~{3,})(.*)$/);
            if (opening && !(opening[5][0] === '`' && opening[6].includes('`'))) {
                const indent = opening[2].length;
                fence = {
                    start: i,
                    marker: opening[5],
                    quotes: (opening[1].match(/>/g) || []).length,
                    indent: opening[3] ? indent + opening[3].length + opening[4].length : (indent >= 4 ? indent : 0)
                };
            }
        }
        const imageContent = lines.join('\n');

        const seen = new Map(); // dedupe identical paths; key = path, value = fullMatch
        let m;
        while ((m = imageRegex.exec(imageContent)) !== null) {
            const rawPath = m[1].trim()
                .replace(/\s+(?:"(?:\\.|[^"])*"|'(?:\\.|[^'])*')$/, '')
                .replace(/^<|>$/g, '')
                .replace(/\\([\\() ])/g, '$1');
            // Skip absolute URLs, data URIs, fragment-only refs, and empty
            if (!rawPath ||
                /^(?:https?:|data:|file:|mailto:)/i.test(rawPath) ||
                rawPath.startsWith('#') ||
                rawPath.startsWith('{')) { // unresolved expression — Phase 2 will report
                continue;
            }
            if (!seen.has(rawPath)) {
                seen.set(rawPath, m[0]);
            }
        }

        if (seen.size === 0) return [];

        window.Logger?.debug(`📷 Phase 3: checking ${seen.size} unique image reference(s)...`);

        // Issue parallel HEAD requests; treat any non-2xx as missing.
        const results = await Promise.all(Array.from(seen.entries()).map(async ([path, fullMatch]) => {
            // Build URL:  base + path  (URL-encode path segments but keep slashes)
            const encodedPath = path.split('/').map(encodeURIComponent).join('/');
            // Sections share the publication's root images-md folder, as in publishing.
            const publicationRoot = baseUrl.match(/^(.*\/(?:templates|documents)\/[^/]+\/)/)?.[1];
            const imageBase = /^images-md\//.test(path) && publicationRoot ? publicationRoot : baseUrl;
            const url = window.HOASharedContent?.libraryImageValidationUrl(baseUrl, path) ?? (imageBase + encodedPath);
            try {
                const resp = await hoaFetch(url, {
                    method: 'HEAD',
                    cache: 'no-store'
                });
                return {
                    path,
                    fullMatch,
                    ok: resp.ok
                };
            } catch (e) {
                return {
                    path,
                    fullMatch,
                    ok: false
                };
            }
        }));

        return results.filter(r => !r.ok).map(r => ({
            path: r.path,
            fullMatch: r.fullMatch
        }));
    }

    // Helper function to set up profile data for validation (similar to Test & Debug)
    async function setupProfileDataForValidation(selectedProfile, templateFolderPath, selectedMdFile = '') {
        Logger.debug('🔧 Setting up profile data for validation...');

        try {
            // Load the selected profile data into global fields object
            // This mimics what Test & Debug does with profile data
            if (selectedProfile && selectedProfile.filename) {
                // The profile should already be loaded, but ensure it's available for validation
                Logger.debug('📋 Profile data ready for validation:', selectedProfile.filename);
            }

            // Load publication metadata for template expressions (pub_title, pub_author, etc.)
            if (templateFolderPath && typeof loadPublicationMetadata === 'function') {
                // Prefer the selected markdown path as the authoritative source.
                // Example: "Directors_Handbook/Directors Handbook introduction.md".
                const normalizedSelectedMd = String(selectedMdFile || '').replace(/^\/+/, '').trim();
                let publicationNameFromSelectedMd = '';
                if (normalizedSelectedMd) {
                    const selectedParts = normalizedSelectedMd.split('/').filter(Boolean);
                    const selectedStartIndex = (selectedParts[0] === 'templates' || selectedParts[0] === 'documents') ? 1 : 0;
                    publicationNameFromSelectedMd = selectedParts[selectedStartIndex] || '';
                }

                // Extract publication name from folder path and normalize
                // prefixes so "templates/Directors_Handbook/..." resolves to
                // "Directors_Handbook" instead of "templates".
                const pathText = String(templateFolderPath || '').trim();
                let rawPath = pathText;

                if (pathText.startsWith('http://') || pathText.startsWith('https://')) {
                    try {
                        rawPath = new URL(pathText).pathname || '';
                    } catch (urlErr) {
                        rawPath = pathText;
                    }
                }

                const pathParts = String(rawPath)
                    .replace(/^\/+/, '')
                    .split('/')
                    .filter(Boolean);

                let publicationName = '';
                const templatesIndex = pathParts.indexOf('templates');
                if (templatesIndex !== -1 && pathParts[templatesIndex + 1]) {
                    publicationName = pathParts[templatesIndex + 1];
                } else {
                    const startIndex = (pathParts[0] === 'templates' || pathParts[0] === 'documents') ? 1 : 0;
                    publicationName = pathParts[startIndex] || '';
                }

                if (!publicationName && pathParts.length > 0) {
                    publicationName = pathParts[pathParts.length - 1] || '';
                }

                if (publicationNameFromSelectedMd) {
                    publicationName = publicationNameFromSelectedMd;
                }

                if (publicationName === 'templates' || publicationName === 'documents') {
                    Logger.warn('⚠️ Ignoring non-publication folder token for metadata load:', publicationName, {
                        selectedMdFile,
                        templateFolderPath
                    });
                    publicationName = '';
                }

                if (!publicationName) {
                    console.warn('⚠️ Unable to resolve publication name for metadata load', {
                        selectedMdFile,
                        templateFolderPath
                    });
                    return;
                }

                Logger.debug('📄 Loading publication metadata for:', publicationName);
                const loadOk = await loadPublicationMetadata(publicationName);
                Logger.debug('✅ Publication metadata loaded and available for template expressions');
            } else {
                console.warn('⚠️ Cannot load publication metadata - missing templateFolderPath or loadPublicationMetadata function');
                // Initialize with defaults if function exists
                if (typeof initializeDefaultPublicationMetadata === 'function') {
                    initializeDefaultPublicationMetadata();
                    console.log('📋 Initialized default publication metadata');
                }
            }
        } catch (error) {
            console.warn('⚠️ Error setting up profile data:', error);
        }
    }

    // Analyze validation results and determine if template is valid
    async function analyzeValidationResult(result, selectedTemplate) {
        // Check for actual errors even if result.success is true
        const hasIncludeErrors = result.includeErrors && result.includeErrors.length > 0;
        const hasExpressionErrors = result.expressionErrors && result.expressionErrors.length > 0;
        const hasErrors = result.errors && (
            (Array.isArray(result.errors) && result.errors.length > 0) ||
            (typeof result.errors === 'object' && result.errors.totalErrors > 0)
        );

        // 🔧 ENHANCED: Also check window.templateDebugger for consistency with Test & Debug
        // This ensures Convert validation uses the same strict criteria as Test & Debug
        const hasDebuggerErrors = window.templateDebugger && window.templateDebugger.totalErrors > 0;

        // Template is only truly valid if success=true AND no actual errors found AND no debugger errors
        const isActuallyValid = result.success && !hasIncludeErrors && !hasExpressionErrors && !hasErrors && !hasDebuggerErrors;

        console.log('🔍 Validation result analysis:', {
            'result.success': result.success,
            'hasIncludeErrors': hasIncludeErrors,
            'hasExpressionErrors': hasExpressionErrors,
            'hasErrors': hasErrors,
            'hasDebuggerErrors': hasDebuggerErrors,
            'debuggerTotalErrors': window.templateDebugger?.totalErrors || 0,
            'isActuallyValid': isActuallyValid,
            'result.errors': result.errors,
            'result.errors type': typeof result.errors,
            'result.errors keys': result.errors ? Object.keys(result.errors) : 'null/undefined'
        });

        // Normalize server errors so clients (Test & Debug) always receive a populated errors array
        const combinedErrors = [];

        // Existing errors array
        if (Array.isArray(result.errors)) {
            combinedErrors.push(...result.errors);
        } else if (result.errors && typeof result.errors === 'object' && Array.isArray(result.errors.errors)) {
            combinedErrors.push(...result.errors.errors);
        }

        // Expression errors (no positions, but preserve message/expression/file)
        if (Array.isArray(result.expressionErrors)) {
            result.expressionErrors.forEach((err, idx) => {
                combinedErrors.push({
                    id: combinedErrors.length + 1,
                    error: err.error || err.message || 'Server-side validation error',
                    expression: err.expression || err.fullMatch || '',
                    fullMatch: err.fullMatch || err.expression || '',
                    filePath: err.filePath || err.location || selectedTemplate?.selectedMdFile || 'main-file',
                    phase: err.phase || 'expression-errors',
                    source: 'server'
                });
            });
        }

        // Files with errors (include files)
        if (Array.isArray(result.filesWithErrors)) {
            result.filesWithErrors.forEach(file => {
                if (Array.isArray(file.errors)) {
                    file.errors.forEach((err, idx) => {
                        combinedErrors.push({
                            id: combinedErrors.length + 1,
                            error: err.error || err.message || 'Server-side validation error',
                            expression: err.expression || err.fullMatch || '',
                            fullMatch: err.fullMatch || err.expression || '',
                            filePath: file.filename || file.filePath || file.name || 'included-file',
                            phase: 'include-file',
                            source: 'server'
                        });
                    });
                }
            });
        }

        // If we synthesized errors, attach them and update totals
        if (combinedErrors.length > 0) {
            result.errors = combinedErrors;
            if (!result.totalErrors || result.totalErrors < combinedErrors.length) {
                result.totalErrors = combinedErrors.length;
            }
        }

        // ========================================================================
        // 🎯 VALIDATION MARKING - SAME SYSTEM AS TEST & DEBUG
        // ========================================================================
        // Record validation status exactly like Test & Debug does (edit.php:14250-14280)
        // This ensures consistent badge behavior across both testing methods
        // ========================================================================

        const validationFilePath = selectedTemplate.selectedMdFile;

        // Optional mode: caller requests analysis without mutating validation map/badges.
        if (selectedTemplate?.skipValidationStateUpdates) {
            console.log('📋 Skipping validation-state mutations during pre-check analysis (read-only mode).');
            if (isActuallyValid) {
                return {
                    isValid: true,
                    result: result,
                    selectedTemplate: selectedTemplate
                };
            }
            return {
                isValid: false,
                result: result,
                selectedTemplate: selectedTemplate,
                errors: result.errors || []
            };
        }

        try {
            if (isActuallyValid) {
                // Template passed validation - mark main template AND all included files as validated
                if (typeof markTemplateAsValidated === 'function') {
                    // Get included files from the existing tracking system
                    const templateFolder = validationFilePath.split('/')[0];
                    const includedFilesSet = window.templateIncludedFiles?.get(templateFolder);
                    const includedFilesList = includedFilesSet ? Array.from(includedFilesSet).map(fileName => resolveValidationIncludePath(templateFolder, fileName)) : [];

                    await markTemplateAsValidated(validationFilePath, includedFilesList);
                    console.log(`✅ Test Publish: Marked ${validationFilePath} as validated (no errors found)`);
                    if (includedFilesList.length > 0) {
                        console.log(`✅ Also marked ${includedFilesList.length} included files as validated`);
                    }
                } else {
                    console.warn("markTemplateAsValidated function not available - validation recording skipped");
                }
            } else {
                // Template has errors - invalidate only files explicitly attributed by validation.
                const templateFolder = validationFilePath.split('/')[0];

                // Get list of files that had errors (filesWithErrors contains {filename, errorCount, errors})
                const filesWithErrors = result.filesWithErrors || [];
                const errorFileNames = filesWithErrors.map(f => f.filename).filter(f => f);

                console.log(`📋 Marking individual file validation: ${errorFileNames.length} included file(s) explicitly attributed with errors`);
                console.log(`📋 Error file names:`, errorFileNames);

                // Invalidate only included files explicitly flagged with errors.
                for (const fileName of errorFileNames) {
                    const fullPath = resolveValidationIncludePath(templateFolder, fileName);
                    if (typeof invalidateTemplate === 'function') {
                        await invalidateTemplate(fullPath);
                        console.log(`  ❌ File invalidated: ${fullPath}`);
                    }
                }

                // Invalidate parent only when errors are explicitly attributed to it.
                const rootFileName = validationFilePath.split('/').pop();
                const parentHasAttributedError = (result.expressionErrors || []).some(err => {
                    const p = String(err?.filePath || err?.location || '').trim();
                    return p === validationFilePath || p === rootFileName;
                });

                if (typeof invalidateTemplate === 'function' && parentHasAttributedError) {
                    await invalidateTemplate(validationFilePath);
                    const errorCount = hasDebuggerErrors ? window.templateDebugger.totalErrors :
                        (result.totalErrors || result.expressionErrors?.length || 0);
                    console.log(`❌ Test Publish: Invalidated parent ${validationFilePath} due to ${errorCount} error(s)`);
                } else if (typeof invalidateTemplate !== 'function') {
                    console.warn("invalidateTemplate function not available - validation invalidation skipped");
                }
            }

            // 🚫 DON'T refresh all indicators here - it would check all templates against incomplete validation map
            // The template row will update its own badge based on the invalidateTemplate() call above
            // Calling refreshTemplateValidationIndicators() here causes ALL templates to show as "Not Validated"
            // because we just cleared the one template's cache, making the validation map incomplete
            console.log("📋 Skipping global badge refresh after Test Publish to preserve other templates' validation state");

        } catch (error) {
            console.error("❌ Error recording Test Publish validation status:", error);
            // Don't throw - this shouldn't break the validation workflow
        }

        // ========================================================================

        if (isActuallyValid) {
            return {
                isValid: true,
                result: result,
                selectedTemplate: selectedTemplate
            };
        } else {
            return {
                isValid: false,
                result: result,
                selectedTemplate: selectedTemplate,
                errorType: 'template-errors',
                includeErrors: result.includeErrors || [],
                expressionErrors: result.expressionErrors || [],
                errors: result.errors || {}
            };
        }
    }

    // Display validation errors in Test Publish interface - now redirects to template row
    // Display validation errors in Test Publish interface - now redirects to template row
    function showValidationErrorsInTestPublish(validationResult, selectedTemplate) {
        console.log('🚨 showValidationErrorsInTestPublish called with:', validationResult, selectedTemplate);

        // Extract templateId from selectedTemplate
        const templateName = selectedTemplate.publicationName || selectedTemplate.selectedMdFile?.split('/')[0] || 'unknown';
        const templateId = templateName.replace(/[^a-zA-Z0-9]/g, '_');
        console.log('🎯 Redirecting validation errors to template row:', templateId);

        // Hide the global validation error section since we're now using template rows
        const errorSection = document.getElementById('validationErrorSection');
        if (errorSection) {
            errorSection.style.display = 'none';
        }

        console.log('✅ About to process error type:', validationResult.errorType);

        // Check if this is a file not found error - show in template row
        if (validationResult.errorType === 'file-not-found') {
            console.log('📁 Showing file-not-found error in template row:', templateId);
            showFileNotFoundInRow(templateId, 'source', 'validate', selectedTemplate);
            return;
        }

        // For other validation errors, show in template row
        console.log('⚠️ Showing validation errors in template row:', templateId);

        // Store template info for the fix function (still needed for the fix button)
        window.currentValidationError = {
            selectedTemplate: selectedTemplate,
            validationResult: validationResult
        };

        // Show validation errors in the template row using the existing detailed error structure
        showValidationErrorsInTemplateRow(validationResult, templateId);

        console.log(`❌ Displayed validation errors in template row for: ${selectedTemplate.selectedMdFile}`);
    }

    /**
     * Show dialog for handling file switch when current file has unsaved changes
     * Returns: Promise that resolves to 'save', 'discard', or 'cancel'
     */
    function showFileHandlingDialogForTemplateSwitch(currentFileName, targetFileName, selectedTemplate, validationResult) {
        return new Promise((resolve) => {
            const dialogMessage = `
                <div style="margin-bottom: 15px;">
                    <p><strong>Current file:</strong> "${currentFileName}"</p>
                    <p><strong>Template to debug:</strong> "${targetFileName}"</p>
                    <p style="color: #d73527; font-weight: 500; margin-top: 12px;">
                        <i class="fas fa-exclamation-triangle" style="margin-right: 8px;"></i>
                        The current file has unsaved changes.
                    </p>
                    <p style="margin-top: 12px;">To debug the template with errors, you must first close the current document.</p>
                </div>`;

            const buttons = [{
                    text: 'Cancel',
                    class: 'btn btn-secondary',
                    onclick: 'cancelFileHandlingForTemplateSwitch()'
                },
                {
                    text: 'Discard Changes & Load Template',
                    class: 'btn btn-warning',
                    onclick: 'discardAndLoadTemplate()'
                },
                {
                    text: 'Save & Load Template',
                    class: 'btn btn-primary',
                    onclick: 'saveAndLoadTemplate()'
                }
            ];

            // Create temporary functions for dialog handling
            window.cancelFileHandlingForTemplateSwitch = function() {
                closeDialog();
                cleanupFileHandlingFunctions();
                resolve('cancel');
            };

            window.saveAndLoadTemplate = async function() {
                const assn_ID = (typeof getAssnID === 'function') ? getAssnID() : null;
                if (!assn_ID) {
                    alert('Unable to determine association ID for save operation');
                    resolve('cancel');
                    return;
                }

                // saveFile is from edit.php (shared global scope)
                const saved = await saveFile(assn_ID);
                if (saved) {
                    // clearEditor is from edit.php (shared global scope)
                    clearEditor();
                    closeDialog();
                    cleanupFileHandlingFunctions();
                    resolve('save');
                } else {
                    // Save failed, stay on current file
                    closeDialog();
                    cleanupFileHandlingFunctions();
                    resolve('cancel');
                }
            };

            window.discardAndLoadTemplate = function() {
                // clearEditor is from edit.php (shared global scope)
                clearEditor();
                closeDialog();
                cleanupFileHandlingFunctions();
                resolve('discard');
            };

            window.cleanupFileHandlingFunctions = function() {
                delete window.cancelFileHandlingForTemplateSwitch;
                delete window.saveAndLoadTemplate;
                delete window.discardAndLoadTemplate;
                delete window.cleanupFileHandlingFunctions;
            };

            // Show the dialog (showDialog is from profiler_form.php - shared global scope)
            showDialog({
                title: 'Close Current Document to Load Template',
                dialogMsg: dialogMessage,
                modal: true,
                width: '<?php echo $dlg_width_normal; ?>',
                buttons: buttons
            });
        });
    }

    // Navigate to Create Templates tab and fix errors
    async function fixTemplateErrors(markdownFile, expressionErrors) {
        console.log('🔧 fixTemplateErrors() called with params:', markdownFile, expressionErrors);
        console.log('🔧 Function called at:', new Date().toISOString());
        console.log('🔧 Current validation error context available:', !!window.currentValidationError);

        // Support both parameter-based and context-based calling
        let selectedTemplate;
        let validationResult;

        if (markdownFile && expressionErrors !== undefined) {
            // Called with parameters - create template object
            selectedTemplate = {
                selectedMdFile: markdownFile,
                markdownFile: markdownFile
            };
            validationResult = {
                expressionErrors: expressionErrors
            };
            console.log('🔧 Using parameter-based template data');
        } else if (window.currentValidationError) {
            // Called without parameters - use stored context
            selectedTemplate = window.currentValidationError.selectedTemplate;
            validationResult = window.currentValidationError.validationResult;
            console.log('🔧 Using stored validation error context');
        } else {
            console.error('❌ No validation error context available');
            console.error('🔍 window.currentValidationError:', window.currentValidationError);
            console.error('🔍 Available window properties:', Object.keys(window).filter(k => k.includes('validation') || k.includes('template')));
            alert('No validation error context available. Please try validating the template again.\n\nCheck the console for debugging details.');
            return;
        }

        console.log('🔧 Fixing template errors for:', selectedTemplate);

        try {
            // Check if we need to switch files in the editor
            // These variables come from edit.php which is loaded by profiler_form.php
            const currentlyEditing = (typeof currentFile !== 'undefined') ? currentFile : null;
            const targetFile = selectedTemplate.selectedMdFile;
            const hasOpenDocument = currentlyEditing && currentlyEditing !== "<?php echo $untitledName ?>";
            const hasChanges = (typeof isDocumentChanged !== 'undefined') && isDocumentChanged;

            // If there's an open document and we're switching to a different file
            if (hasOpenDocument && currentlyEditing !== targetFile) {
                // Show confirmation dialog if there are unsaved changes
                if (hasChanges) {
                    console.log(`💾 Current file "${currentlyEditing}" has unsaved changes, showing dialog...`);

                    // Use a promise to wait for user's choice
                    const userChoice = await showFileHandlingDialogForTemplateSwitch(
                        currentlyEditing,
                        targetFile,
                        selectedTemplate,
                        validationResult
                    );

                    if (userChoice === 'cancel') {
                        console.log('❌ User cancelled file switch');
                        return; // Exit early - user cancelled
                    }
                    // If 'save' or 'discard', the dialog already handled it
                    console.log(`✅ User chose: ${userChoice}, proceeding with template load`);
                } else {
                    // No unsaved changes, just close the current file
                    console.log(`� Closing current file without changes: ${currentlyEditing}`);
                    if (typeof clearEditor === 'function') {
                        clearEditor();
                    }
                }
            } else if (!hasOpenDocument && hasChanges) {
                // Edge case: untitled document with changes
                console.log('📝 Untitled document has changes, closing without save');
                if (typeof clearEditor === 'function') {
                    clearEditor();
                }
            }

            // Navigate to Create Templates (edit) tab
            console.log('📂 Switching to Create Templates tab...');
            activateCollapsible('edit');

            // Show loading dialog immediately after tab switch
            setTimeout(() => {
                showLoadingTemplateDialog(targetFile);
            }, 300);

            // Wait a moment for tab to load, then find and click Test & Debug button
            setTimeout(() => {
                // Look for Test & Debug button with multiple selectors
                const testDebugSelectors = [
                    'button[onclick*="testTemplate"]',
                    'button[title*="Test"]',
                    'button[title*="Debug"]',
                    '.btn[onclick*="testTemplate"]',
                    '#testDebugButton',
                    'button:contains("Test & Debug")',
                    'button:contains("Test")',
                    'input[value*="Test"]',
                    'button[onclick*="previewDocument"]'
                ];

                let testDebugButton = null;
                for (const selector of testDebugSelectors) {
                    try {
                        testDebugButton = document.querySelector(selector);
                        if (testDebugButton) {
                            break;
                        }
                    } catch (e) {
                        // Skip invalid selectors
                    }
                }

                if (testDebugButton) {
                    // testDebugButton.click(); // DISABLED: Wait for file loading first
                } else {
                    console.warn('Test & Debug button not found after tab switch.');
                }
            }, 500); // Wait 500ms for tab to fully load

            // Wait for tab to load, then open the correct file and activate Test & Debug
            try {
                setTimeout(async () => {
                    try {
                        // Re-check current file after tab switch using correct method
                        const currentFileAfterSwitch = HOAWorkspaceStorage.getItem("currentPathFile") || window.currentPathFile || null;

                        if (currentFileAfterSwitch !== targetFile) {
                            console.log(`📄 Loading template file: ${targetFile}`);
                            if (typeof loadFileIntoEditor === 'function') {
                                // Get author ID for file loading
                                const authorId = (typeof getAuthorID === 'function') ? getAuthorID() : null;
                                if (!authorId) {
                                    closeLoadingTemplateDialog();
                                    showDialog('Author ID Required', 'You must be a registered author to access template management features.', [{
                                        text: 'OK',
                                        className: 'btn btn-primary',
                                        onclick: 'closeDialog()'
                                    }]);
                                    return;
                                }
                                await loadFileIntoEditor(authorId, targetFile);
                            } else {
                                console.log('⚠️ loadFileIntoEditor function not available');
                                // Close loading dialog and show manual instruction
                                closeLoadingTemplateDialog();
                                alert(`Please manually open the file: ${targetFile}`);
                                return;
                            }
                        } else {
                            console.log('Target file already loaded, skipping file load');
                        } // Close loading dialog and wait a bit more, then activate Test & Debug
                        closeLoadingTemplateDialog();
                        setTimeout(() => {
                            // Try multiple approaches to activate Test & Debug
                            let testDebugActivated = false;

                            // Method 1: Direct function call
                            if (typeof window.testTemplate === 'function') {
                                window.testTemplate();
                                testDebugActivated = true;
                            } else if (typeof testTemplate === 'function') {
                                testTemplate();
                                testDebugActivated = true;
                            }

                            // Method 2: Button click fallback (Preview button that becomes Test & Debug in author mode)
                            if (!testDebugActivated) {
                                const testDebugButton = document.querySelector('button[onclick*="previewDocument"]') ||
                                    document.querySelector('button[onclick*="testTemplate"]') ||
                                    document.querySelector('.btn[onclick*="previewDocument"]') ||
                                    document.querySelector('.dialog-button[onclick*="previewDocument"]') ||
                                    document.getElementById('testDebugButton');
                                if (testDebugButton) {
                                    testDebugButton.click();
                                    testDebugActivated = true;
                                } else {
                                    console.warn('🐛 Test & Debug function and button not found');
                                    alert('Could not automatically activate Test & Debug. Please manually click the "Test & Debug" button in the Create Templates tab.');
                                }
                            }

                            if (testDebugActivated) {
                                // Close loading dialog now that everything is ready
                                closeLoadingTemplateDialog();

                                // Optional: Show success notification
                                setTimeout(() => {
                                    const notification = document.createElement('div');
                                    notification.style.cssText = `
                                    position: fixed; top: 20px; right: 20px; z-index: 10000;
                                    background: #d4edda; color: #155724; border: 1px solid #c3e6cb;
                                    padding: 15px; border-radius: 4px; box-shadow: 0 2px 5px rgba(0,0,0,0.2);
                                    max-width: 300px; font-size: 14px;
                                `;
                                    notification.innerHTML = `
                                    <strong>✅ Template Editor Ready!</strong><br>
                                    The template has been loaded and Test & Debug is open showing any errors.
                                `;
                                    document.body.appendChild(notification);

                                    // Auto-remove after 4 seconds
                                    setTimeout(() => {
                                        if (notification.parentNode) {
                                            notification.parentNode.removeChild(notification);
                                        }
                                    }, 4000);
                                }, 500);
                            }
                        }, 800); // Reduced from 2000ms - wait for Test & Debug activation

                    } catch (error) {
                        console.error('Error loading template file:', error);
                    }
                }, 600); // Reduced from 1000ms - wait for tab switch and file loading
                console.log('✅ First setTimeout scheduled successfully');

            } catch (setTimeoutError) {
                console.error('❌ Error setting up setTimeout:', setTimeoutError);
                alert('Error setting up template loading. The tab switch worked, but auto-loading failed.');
            }

        } catch (error) {
            console.error('Error in fixTemplateErrors:', error);
            alert('Error navigating to template editor. Please manually go to Create Templates tab and use Test & Debug.');
        }
    }

    /**
     * Show loading dialog while template is being loaded
     */
    function showLoadingTemplateDialog(templateFile) {
        const dialogId = 'loadingTemplateDialog';

        // Remove any existing loading dialog
        const existingDialog = document.getElementById(dialogId);
        if (existingDialog) {
            existingDialog.remove();
        }

        const dialogHTML = `
            <div id="${dialogId}" style="
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                z-index: 10000;
                background: white;
                border: 2px solid #007bff;
                border-radius: 8px;
                padding: 30px;
                box-shadow: 0 4px 20px rgba(0,0,0,0.3);
                text-align: center;
                min-width: 300px;
            ">
                <div style="display: flex; align-items: center; justify-content: center; margin-bottom: 15px;">
                    <div style="
                        border: 3px solid #f3f3f3;
                        border-top: 3px solid #007bff;
                        border-radius: 50%;
                        width: 24px;
                        height: 24px;
                        animation: spin 1s linear infinite;
                        margin-right: 10px;
                    "></div>
                    <strong>Loading Template...</strong>
                </div>
                <div style="color: #666; font-size: 14px;">
                    Opening: <strong>${templateFile}</strong>
                </div>
                <style>
                    @keyframes spin {
                        0% { transform: rotate(0deg); }
                        100% { transform: rotate(360deg); }
                    }
                </style>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', dialogHTML);
        console.log('📄 Loading template dialog shown');
    }

    /**
     * Close loading dialog
     */
    function closeLoadingTemplateDialog() {
        const dialog = document.getElementById('loadingTemplateDialog');
        if (dialog) {
            dialog.remove();
            console.log('📄 Loading template dialog closed');
        }
    }

    // Ensure function is available globally
    console.log('🔧 About to attach fixTemplateErrors to window...');
    window.fixTemplateErrors = fixTemplateErrors;
    console.log('🔧 fixTemplateErrors function attached to window object');

    // Helper function to get currently editing file (if available)
    function getCurrentEditingFile() {
        // This would need to be implemented based on how the editor tracks current file
        // For now, return null - this can be enhanced later
        return window.currentTemplateBeingEdited || null;
    }

    /**
     * Helper Functions for Enhanced Author Mode Test Publish Integration
     */

    function getSelectedTestProfile() {
        // Use global profile selector from profiler_form.php
        // This replaces the old testProfileSelect dropdown with the new unified profile selector
        if (!window.currentTestProfile || !window.currentTestProfile.filename) {
            console.warn('⚠️ No test profile selected in global profile selector');
            return null;
        }

        Logger.debug('✅ Found test profile from global selector:', window.currentTestProfile.filename);

        return {
            filename: window.currentTestProfile.filename,
            displayName: window.currentTestProfile.filename.replace('Profile_', '').replace('.json', '') || window.currentTestProfile.filename
        };
    }

    function extractAssociationIdFromProfileFilename(profileFilename) {
        // Extract association ID from profile filename
        // e.g., "Profile_940437614505CPLAKE.json" -> "940437614505CPLAKE"
        if (!profileFilename || typeof profileFilename !== 'string') {
            return null;
        }

        // Remove "Profile_" prefix and ".json" suffix
        let extractedId = profileFilename;
        if (extractedId.startsWith('Profile_')) {
            extractedId = extractedId.substring('Profile_'.length);
        }
        if (extractedId.endsWith('.json')) {
            extractedId = extractedId.substring(0, extractedId.length - '.json'.length);
        }

        // Validate that we have a reasonable association ID (not empty)
        return extractedId.length > 0 ? extractedId : null;
    }

    async function loadTemplateContent(markdownFile) {
        try {
            const assn_ID = fields.assn_ID.value;
            const isAuthorMode = getCurrentModeForStorage() === 'author';

            // Author mode reads from author templates; normal mode reads from user documents.
            let adjustedPath = markdownFile;
            if (isAuthorMode && !markdownFile.startsWith('templates/')) {
                adjustedPath = `templates/${markdownFile}`;
            }

            Logger.debug(`📄 Loading template content: ${adjustedPath}`);

            const formData = new FormData();
            formData.append('action', 'openFile');
            formData.append('assn_ID', assn_ID);
            formData.append('pathFile', adjustedPath);
            appendExplicitModeFlags(formData, isAuthorMode);

            // Cache-bust to avoid stale template content during Test Publish
            formData.append('cacheBust', Date.now());

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData,
                cache: 'no-store',
                headers: {
                    'Cache-Control': 'no-cache',
                    'Pragma': 'no-cache'
                }
            });

            console.log(`📡 Response status: ${response.status} ${response.statusText}`);

            if (!response.ok) {
                // Handle 404 (file not found) specifically
                if (response.status === 404) {
                    console.error(`📁 HTTP 404: File does not exist: ${adjustedPath}`);
                    throw new Error(`FILE_NOT_FOUND: The template file "${markdownFile}" could not be found on the server.`);
                }
                // Other HTTP errors
                throw new Error(`HTTP ${response.status}: ${response.statusText}`);
            }

            const responseText = await response.text();
            Logger.debug(`📄 Raw response text (first 200 chars):`, responseText.substring(0, 200));

            let result;
            try {
                result = JSON.parse(responseText);
            } catch (parseError) {
                console.error(`❌ JSON parse error:`, parseError.message);
                throw new Error(`Invalid JSON response: ${parseError.message}. Response: ${responseText.substring(0, 100)}`);
            }

            Logger.debug(`📊 Parsed result:`, result);

            // Check for error first - distinguish between file not found and other errors
            if (result.error) {
                console.error(`❌ Backend reported error:`, result.error);

                // Check if this is a file not found error (only check JSON response, HTTP 404 already handled above)
                if (result.error.includes('File not found') || result.error.includes('not readable')) {
                    console.error(`📁 Backend error: File access issue: ${adjustedPath}`);
                    throw new Error(`FILE_NOT_FOUND: The template file "${markdownFile}" is not accessible or readable.`);
                }

                // Other errors (permissions, server issues, etc.)
                throw new Error(`Failed to load template: ${result.error}`);
            }

            if (result.content !== undefined) {
                const content = result.content || '';
                Logger.debug(`✅ Template loaded successfully, content length: ${content.length}`);
                return content;
            }

            // Fallback for different response formats
            if (result.success && (result.data !== undefined)) {
                const content = result.data || '';
                Logger.debug(`✅ Template loaded successfully (data field), content length: ${content.length}`);
                return content;
            }

            console.error(`❌ Unexpected response format:`, result);
            throw new Error(`Unexpected response format: No content or data field found`);
        } catch (error) {
            console.error(`❌ Error in loadTemplateContent:`, error);
            throw new Error(`Error loading template content: ${error.message}`);
        }
    }

    function extractTemplateFolderPath(markdownFile) {
        // Extract the folder path from markdownFile and ensure it matches genDoc2's expectations
        // Builds the base URL dynamically (no hardcoded host) so includes work in any env

        let basePath = markdownFile;

        // Remove templates/ prefix if present for path extraction
        if (basePath.startsWith('templates/')) {
            basePath = basePath.substring('templates/'.length);
        }

        const lastSlashIndex = basePath.lastIndexOf('/');
        const folderName = lastSlashIndex !== -1 ? basePath.substring(0, lastSlashIndex + 1) : '';

        // Derive base URL from runtime configuration or current origin to avoid DNS failures
        const rawBase = (window.HOA_CONFIG && HOA_CONFIG.url_base) ? HOA_CONFIG.url_base : window.location.origin + '/';
        const normalizedBase = rawBase.endsWith('/') ? rawBase : `${rawBase}/`;

        const authorId = (typeof getAuthorID === 'function') ? getAuthorID() : (window.HOA_CONFIG?.session?.authorId || '');

        // Full author template path for include processing (matches Test & Debug behavior)
        return `${normalizedBase}docs_factory/authorfiles/${authorId}/templates/${folderName}`;
    }

    async function convertProcessedTemplate(processedContent, selectedPublication, assn_ID, errMsgEl, preparationState = null) {
        let tempFilePath = null;
        let tempFileName = null;
        let fileDetails = null;
        let renamingSuccessful = false;
        let temporarySaved = false;
        try {
            // For Test Publish in Author Mode, create temporary file WITHOUT overwriting original
            // This prevents the original template from being replaced with evaluated content
            fileDetails = getFileDetails(selectedPublication.markdownFile);
            const originalBaseName = fileDetails.baseName; // e.g., "Directors Handbook"
            const originalExtension = fileDetails.extension; // e.g., ".md" (includes dot)

            const nonce = crypto.randomUUID().replace(/-/g, '');
            tempFileName = `temp_hoakit_${nonce}_${originalBaseName}${originalExtension}`;
            tempFilePath = `${fileDetails.dirName}/${tempFileName}`;

            console.log(`📄 Test Publish: Using customized filename: ${tempFileName} (preserving original)`);

            // Save processed content to file with original name
            const formData = new FormData();
            formData.append('action', 'saveAs');
            formData.append('assn_ID', assn_ID);
            formData.append('pathFile', tempFilePath);
            formData.append('content', processedContent);
            formData.append('testPublishTemporary', 'true');
            appendExplicitModeFlags(formData, true);

            const saveResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            const saveResult = await saveResponse.json();
            if (!saveResult.success) {
                throw new Error(`Failed to save processed template: ${saveResult.message}`);
            }
            temporarySaved = true;

            console.log(`✅ Processed template saved to: ${tempFilePath}`);

            // Use existing conversion pipeline with the processed content
            // Pass templateName to suppress global status messages (template row handles its own status)
            const convertResult = await convertSinglePublication(
                assn_ID,
                tempFilePath,
                selectedPublication.format,
                errMsgEl,
                selectedPublication.name, // Pass template name to suppress global status messages
                selectedPublication.markdownFile,
                preparationState
            );

            Logger.debug(`convertProcessedTemplate result:`, convertResult);

            // If conversion successful, rename output file to use original base name
            if (convertResult.success && convertResult.outputFile) {
                try {
                    Logger.debug(`Attempting to rename output file: ${convertResult.outputFile}`);
                    const renamedFile = await renameOutputFileToOriginalBaseName(
                        assn_ID,
                        convertResult.outputFile,
                        originalBaseName,
                        selectedPublication.format,
                        fileDetails.dirName
                    );

                    // Update the result to reflect the new filename
                    convertResult.outputFile = renamedFile;
                    renamingSuccessful = true;
                    Logger.verbose(`Output file renamed successfully to: ${renamedFile}`);
                } catch (renameError) {
                    Logger.error('Failed to rename output file to original base name:', renameError.message);
                    throw new Error(`The new document was generated, but its final output could not be saved: ${renameError.message}`);
                }
            }

            return convertResult;

        } catch (error) {
            throw new Error(`Error converting processed template: ${error.message}`);
        } finally {
            if (temporarySaved) {
                try {
                    const deleteFormData = new FormData();
                    deleteFormData.append('action', 'deleteFile');
                    deleteFormData.append('assn_ID', assn_ID);
                    deleteFormData.append('pathFile', tempFilePath);
                    appendExplicitModeFlags(deleteFormData, true);

                    const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                        method: 'POST',
                        body: deleteFormData
                    });
                    const result = await response.json();
                    if (!response.ok || !result.success) {
                        Logger.warn(`Failed to clean up temporary file ${tempFilePath}: ${result.message || 'Unknown error'}`);
                    }
                } catch (e) {
                    Logger.warn('Failed to clean up temporary file:', e.message);
                }
                await cleanupRMarkdownArtifacts(assn_ID, fileDetails.dirName, tempFileName, selectedPublication.format, renamingSuccessful);
            }
        }
    }

    /**
     * Rename the converted output file to use the original template's base name
     * This ensures that output files use the clean base name instead of temporary names
     */
    async function renameOutputFileToOriginalBaseName(assn_ID, currentOutputFile, originalBaseName, format, dirName, authorModeOverride = null, publicationEntryFile = '') {
        try {
            // Check if we're in Author Mode
            const bodyIsAuthorMode = document.body.classList.contains('author-mode');
            const bodyIsNormalMode = document.body.classList.contains('normal-mode');
            const isAuthorMode = authorModeOverride ?? (bodyIsAuthorMode && !bodyIsNormalMode);

            // In Author Mode, we need to use the author ID for file operations, not the test profile association ID
            const fileOperationID = isAuthorMode ? getAuthorID() : assn_ID;

            Logger.debug(`File operation mode check:`, {
                isAuthorMode,
                assn_ID,
                fileOperationID
            });

            // Determine the expected output file extension for this format
            const formatExtensions = {
                'pdf': '.pdf',
                'docx': '.docx',
                'html': '.html',
                'latex': '.tex'
            };

            const outputExtension = formatExtensions[format] || '.txt';

            // The currentOutputFile from convert_md.php includes the relative path (e.g., "1_Directors_Handbook/filename.html")
            // We need to construct the full path for file_functions.php
            const currentFileName = currentOutputFile.includes('/') ?
                currentOutputFile.split('/').pop() : currentOutputFile;

            // Build full paths for file operations
            const currentFilePath = currentOutputFile; // Use the path as returned from convert_md.php
            const desiredFileName = `${originalBaseName}${outputExtension}`;
            const desiredFilePath = currentOutputFile.includes('/') ?
                currentOutputFile.slice(0, currentOutputFile.lastIndexOf('/') + 1) + desiredFileName : desiredFileName;

            // Check if the file already has the desired name (no rename needed)
            if (currentFilePath === desiredFilePath) {
                Logger.verbose(`Output file already has correct name, skipping rename: ${desiredFilePath}`);
                return desiredFilePath;
            }

            if (/^temp_hoakit_[a-f0-9]{32}_/i.test(currentFileName)) {
                const formData = new FormData();
                formData.append('action', 'publishPreparedOutput');
                formData.append('assn_ID', fileOperationID);
                formData.append('pathFile', currentFilePath);
                formData.append('targetPathFile', desiredFilePath);
                if (isAuthorMode && ['pdf', 'docx'].includes(format)) {
                    formData.append('publicationEntryFile', publicationEntryFile);
                }
                appendExplicitModeFlags(formData, isAuthorMode);
                const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: formData
                });
                const result = await response.json();
                if (!response.ok || !result.success) {
                    throw new Error(result.message || 'Cannot replace the published output.');
                }
                return desiredFilePath;
            }

            Logger.debug(`Renaming output file`, {
                from: currentFilePath,
                to: desiredFilePath,
                assn_ID
            });

            // Check if target file already exists and remove it first
            const targetFileName = desiredFilePath.includes('/') ?
                desiredFilePath.split('/').pop() : desiredFilePath;
            const targetDirPath = desiredFilePath.includes('/') ?
                desiredFilePath.substring(0, desiredFilePath.lastIndexOf('/')) : '';

            Logger.debug(`Conflict resolution check`, {
                targetFileName,
                targetDirPath,
                hasTargetDir: !!targetDirPath
            });

            if (targetDirPath) {
                // Check if target file exists
                const checkFormData = new FormData();
                checkFormData.append('action', 'getFileList');
                checkFormData.append('assn_ID', fileOperationID);
                checkFormData.append('pathFile', targetDirPath + '/');
                appendExplicitModeFlags(checkFormData, isAuthorMode);

                Logger.debug(`Sending conflict check request`, {
                    action: 'getFileList',
                    assn_ID: fileOperationID,
                    pathDir: targetDirPath
                });

                const checkResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: checkFormData
                });

                const checkResult = await checkResponse.json();
                Logger.debug(`File list check result:`, checkResult); // Handle different response scenarios for conflict resolution
                if (!checkResult.success && checkResult.error === "Directory does not exist.") {
                    Logger.debug(`Target directory doesn't exist yet - no conflict possible`);
                } else if (checkResult.success && checkResult.files) {
                    Logger.debug(`Files in directory (${checkResult.files.length})`, checkResult.files.map(f => f.name));

                    const targetExists = checkResult.files.some(file => file.name === targetFileName);
                    Logger.debug(`Target file "${targetFileName}" exists: ${targetExists}`);

                    if (targetExists) {
                        Logger.debug(`Removing existing target file: ${targetFileName}`);

                        // Remove existing target file
                        const deleteFormData = new FormData();
                        deleteFormData.append('action', 'deleteFile');
                        deleteFormData.append('assn_ID', fileOperationID);
                        deleteFormData.append('pathFile', desiredFilePath);
                        appendExplicitModeFlags(deleteFormData, isAuthorMode);

                        const deleteResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                            method: 'POST',
                            body: deleteFormData
                        });

                        const deleteResult = await deleteResponse.json();
                        Logger.debug(`Delete operation result:`, deleteResult);

                        if (deleteResult.success) {
                            Logger.debug(`Existing target file removed successfully`);

                            // Verify the file was actually deleted by checking again
                            const verifyFormData = new FormData();
                            verifyFormData.append('action', 'getFileList');
                            verifyFormData.append('assn_ID', fileOperationID);
                            verifyFormData.append('pathFile', targetDirPath + '/');
                            appendExplicitModeFlags(verifyFormData, isAuthorMode);

                            const verifyResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                                method: 'POST',
                                body: verifyFormData
                            });

                            const verifyResult = await verifyResponse.json();
                            const stillExists = verifyResult.success &&
                                verifyResult.files &&
                                verifyResult.files.some(file => file.name === targetFileName);

                            if (stillExists) {
                                Logger.error(`Target file still exists after delete operation - this may cause move conflict`);
                            } else {
                                Logger.debug(`Verified target file was successfully deleted`);
                            }
                        } else {
                            Logger.error(`Failed to remove existing target file:`, deleteResult);
                            throw new Error(`Cannot proceed with rename - target file exists and could not be removed: ${deleteResult.message || deleteResult.error || 'Unknown error'}`);
                        }
                    }
                } else {
                    Logger.debug(`Directory check failed but continuing with rename operation:`, checkResult);
                }

                // ADDITIONAL PROTECTION: Always attempt to delete target file using exact move parameters
                // This handles cases where path mismatches prevent proper conflict detection
                Logger.debug(`Proactive conflict prevention: Attempting to delete target file using move parameters`, {
                    targetFilePath: desiredFilePath
                });

                const proactiveDeleteFormData = new FormData();
                proactiveDeleteFormData.append('action', 'deleteFile');
                proactiveDeleteFormData.append('assn_ID', fileOperationID);
                proactiveDeleteFormData.append('pathFile', desiredFilePath);
                appendExplicitModeFlags(proactiveDeleteFormData, isAuthorMode);

                try {
                    const proactiveDeleteResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                        method: 'POST',
                        body: proactiveDeleteFormData
                    });

                    const proactiveDeleteResult = await proactiveDeleteResponse.json();
                    Logger.debug(`Proactive delete result:`, proactiveDeleteResult);

                    if (proactiveDeleteResult.success) {
                        Logger.debug(`Target file successfully removed proactively`);
                    } else {
                        Logger.debug(`Proactive delete failed (file may not exist):`, proactiveDeleteResult.message || proactiveDeleteResult.error);
                    }
                } catch (proactiveError) {
                    Logger.debug(`Proactive delete encountered error (continuing anyway):`, proactiveError.message);
                }
            }

            // Use file_functions.php moveFile action to rename
            const moveFormData = new FormData();
            moveFormData.append('action', 'moveFile');
            moveFormData.append('assn_ID', fileOperationID);
            moveFormData.append('pathFile', currentFilePath);
            moveFormData.append('targetPathFile', desiredFilePath);
            appendExplicitModeFlags(moveFormData, isAuthorMode);

            Logger.debug(`Sending move request`, {
                action: 'moveFile',
                assn_ID: fileOperationID,
                pathFile: currentFilePath,
                targetPathFile: desiredFilePath
            });

            const moveResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: moveFormData
            });

            const moveResult = await moveResponse.json();
            Logger.debug(`Move operation result:`, moveResult);

            if (!moveResult.success) {
                const errorMsg = moveResult.message || moveResult.error || 'Unknown error from file_functions.php';
                throw new Error(`Failed to rename output file: ${errorMsg}`);
            }

            Logger.verbose(`Output file renamed to original base name: ${desiredFileName}`);
            return desiredFilePath;

        } catch (error) {
            Logger.error(`Failed to rename output file to original base name:`, error);
            throw error;
        }
    }

    /**
     * Clean up RMarkdown companion files and directories that may be generated with temporary names
     * This includes _files directories, _cache directories, and other artifacts
     */
    async function cleanupRMarkdownArtifacts(assn_ID, dirName, tempFileName, format, renamingSuccessful = true) {
        try {
            const tempBaseName = tempFileName.replace(/\.[^.]+$/, ''); // Remove extension from temp filename

            // Common RMarkdown artifact patterns to clean up
            const artifactPatterns = [
                `${tempBaseName}_cache`, // RMarkdown cache directory
                `${tempBaseName}.Rmd`, // Generated RMarkdown file
                `${tempBaseName}.tex`, // LaTeX intermediate file
                `${tempBaseName}.log`, // LaTeX log file
                `${tempBaseName}.aux`, // LaTeX auxiliary file
            ];
            if (format !== 'html') artifactPatterns.push(`${tempBaseName}_files`);

            // Only clean up output files if renaming was successful
            if (renamingSuccessful) {
                // For HTML, keep the companion _files directory and HTML to avoid breaking previews
                if (format !== 'html') {
                    artifactPatterns.push(
                        `${tempBaseName}.html`, // Temporary HTML output file
                        `${tempBaseName}.pdf`, // Temporary PDF output file
                        `${tempBaseName}.docx` // Temporary DOCX output file
                    );
                } else {
                    Logger.debug(`HTML mode: preserving ${tempBaseName}.html and ${tempBaseName}_files`);
                }

                Logger.debug(`Cleaning up RMarkdown artifacts for: ${tempBaseName} (including output files when safe)`);
            } else {
                Logger.debug(`Cleaning up RMarkdown artifacts for: ${tempBaseName} (preserving output files due to rename failure)`);
            }

            for (const artifactName of artifactPatterns) {
                try {
                    const artifactPath = `${dirName}/${artifactName}`;

                    // First check if the file/directory exists using getFileList
                    const checkFormData = new FormData();
                    checkFormData.append('action', 'getFileList');
                    checkFormData.append('assn_ID', assn_ID);
                    checkFormData.append('pathDir', dirName);
                    appendExplicitModeFlags(checkFormData, true);

                    const checkResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                        method: 'POST',
                        body: checkFormData
                    });

                    const checkResult = await checkResponse.json();

                    const fileExists = checkResult.success &&
                        checkResult.files &&
                        checkResult.files.some(file => file.name === artifactName);

                    if (fileExists) {
                        // File exists, proceed with deletion
                        const deleteFileData = new FormData();
                        deleteFileData.append('action', 'deleteFile');
                        deleteFileData.append('assn_ID', assn_ID);
                        deleteFileData.append('pathFile', artifactPath);
                        appendExplicitModeFlags(deleteFileData, true);

                        const deleteResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                            method: 'POST',
                            body: deleteFileData
                        });

                        const deleteResult = await deleteResponse.json();
                        if (!deleteResult.success) {
                            Logger.warn(`Failed to delete existing artifact: ${artifactName} - ${deleteResult.message || 'Unknown error'}`);
                        }
                    }
                } catch (e) {
                    Logger.warn(`Error checking/deleting artifact ${artifactName}:`, e.message);
                }
            }

        } catch (error) {
            Logger.warn('Failed to clean up RMarkdown artifacts:', error.message);
        }
    }

    function switchToEditTabForDebugging(markdownFile) {
        // This function should switch to the Edit tab and load the problematic template
        // Implementation depends on your tab switching system
        // Placeholder implementation - you'll need to integrate with your actual tab system
        if (typeof switchTab === 'function') {
            switchTab('edit');
        }

        // Load the problematic file in the editor
        if (typeof loadFileInEditor === 'function') {
            loadFileInEditor(markdownFile);
        }

        showAlert(`Please use the Test & Debug feature in the Edit tab to resolve template errors in: ${markdownFile}`, 'Switch to Test & Debug', 'info');
    }

    /**
     * Package template for publication after successful test conversion
     * Creates package folder, copies relevant files, creates zip, and enables Package & Publish tab
     */
    async function packageTemplateAfterSuccess(assn_ID, markdownFile, errMsgEl) {
        try {
            console.log('📦 Starting template packaging...');

            // Extract template folder from markdown file path
            const fileDetails = getFileDetails(markdownFile);
            const templateFolder = fileDetails.dirName;

            // Get author ID from global config (use correct path and fallback)
            let authorId = HOA_CONFIG?.session?.authorId;

            // Fallback to getAuthorID function if not available in config
            if (!authorId && typeof getAuthorID === 'function') {
                authorId = getAuthorID();
            }

            if (!authorId) {
                console.error("No author ID available for packaging. HOA_CONFIG:", HOA_CONFIG);
                errMsgEl.innerHTML += `<div style="margin-top: 10px; padding: 10px; background-color: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px; color: #721c24;">
                    <strong>⚠️ Packaging Error</strong><br>
                    No author ID available. Please ensure you're logged in as an author.<br>
                    <small>Test conversion succeeded, but template packaging requires author authentication.</small>
                </div>`;
                return;
            }

            console.log(`Packaging template: ${templateFolder} for author: ${authorId}`);

            // Call backend to package the template with overwrite capability
            const formData = new FormData();
            formData.append('action', 'packageTemplate');
            formData.append('author_id', authorId);
            formData.append('template_folder', templateFolder);
            formData.append('markdown_file', markdownFile);
            formData.append('overwrite_existing', 'true'); // Allow overwriting existing packages

            // Cache-bust preview fetch to avoid stale HTML reads
            formData.append('cacheBust', Date.now());

            const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                method: 'POST',
                body: formData,
                cache: 'no-store',
                headers: {
                    'Cache-Control': 'no-cache',
                    'Pragma': 'no-cache'
                }
            });

            const result = await response.json();

            if (result.success) {
                Logger.verbose("✅ Template packaged successfully:", result.package_info);

                // Store package info for Package & Publish tab (don't show packaging message on Test Publish page)
                // The packaging success message will appear on the Package & Publish tab instead
                window.currentPackageInfo = result.package_info;
                if (result.package_info.thumbnail_warnings?.length) {
                    showAlert(result.package_info.thumbnail_warnings.map(escapeHtml).join('<br>'), 'Catalog thumbnail advisories', 'warning');
                }

                // Store the template that was successfully packaged for validation
                window.lastSelectedPublication = {
                    name: templateFolder,
                    markdownFile: markdownFile,
                    format: 'docx' // Default format, could be enhanced to use actual format
                };

                // Enable Package & Publish tab by updating navigation state
                enablePackagePublishTab();

                // Update footer to show packaging completion
                updateAuthorModeFooter('packaging_complete');
            } else {
                console.error("Template packaging failed:", result.message);

                // Check if it's a "folder exists" error - this is a common development scenario
                const isFolderExistsError = result.message && result.message.includes("File exists");

                if (isFolderExistsError) {
                    errMsgEl.innerHTML += `<div style="margin-top: 10px; padding: 10px; background-color: #fff3cd; border: 1px solid #ffeaa7; border-radius: 4px; color: #856404;">
                        <strong>📦 Package Already Exists</strong><br>
                        A package for this template already exists from a previous Test Publish.<br>
                        <small>Test conversion succeeded. The existing package contains your previous work.</small>
                    </div>`;
                } else {
                    errMsgEl.innerHTML += `<div style="margin-top: 10px; padding: 10px; background-color: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px; color: #721c24;">
                        <strong>⚠️ Packaging Warning</strong><br>
                        ${result.message}<br>
                        <small>Test conversion succeeded, but template packaging failed. You can still download the converted file.</small>
                    </div>`;
                }

                // Scroll to bottom to ensure the packaging status message is visible
                setTimeout(() => {
                    window.scrollTo({
                        top: document.body.scrollHeight,
                        behavior: 'smooth'
                    });
                }, 100);
            }

        } catch (error) {
            console.error("Error packaging template:", error);

            errMsgEl.innerHTML += `<div style="margin-top: 10px; padding: 10px; background-color: #f8d7da; border: 1px solid #f5c6cb; border-radius: 4px; color: #721c24;">
                <strong>⚠️ Packaging Error</strong><br>
                ${error.message}<br>
                <small>Test conversion succeeded, but template packaging encountered an error.</small>
            </div>`;

            // Scroll to bottom to ensure the error message is visible
            setTimeout(() => {
                window.scrollTo({
                    top: document.body.scrollHeight,
                    behavior: 'smooth'
                });
            }, 100);
        }
    }

    // Footer functionality removed - now using integrated Package & Publish row in table

    // Footer mode change handling removed - using integrated Package & Publish row instead

    // updateAuthorModeFooter function removed - footer button system replaced by template row buttons

    /**
     * Add document preview functionality after successful conversion
     * Handles PDF.js preview, HTML windows, and DOCX download with auto-open
     * WORKS FOR BOTH NORMAL MODE AND AUTHOR MODE - Creates embedded preview containers
     */
    /**
     * Store generated file information in sessionStorage for Preview/Download buttons
     * Works for both author mode and normal mode
     */
    function getTemplateOutputStorageKey(templateName, markdownFile, format) {
        const entryPath = normalizeValidationPath(markdownFile);
        if (!templateName || !entryPath || !format) {
            throw new Error('Publication output requires a template, Markdown entry, and format.');
        }
        const fullEntryPath = entryPath.includes('/') ? entryPath : `${templateName}/${entryPath}`;
        return `templateFile_${JSON.stringify([templateName, fullEntryPath, format.toLowerCase()])}`;
    }

    function storeGeneratedFileInfo(convertResult, selectedPublication) {
        try {
            const format = selectedPublication.format;
            const templateName = selectedPublication.name;

            if (!templateName || !convertResult) {
                console.warn('⚠️ Cannot store file info - missing template name or convert result');
                return;
            }

            // Extract file information from convertResult
            const outputFile = convertResult.outputFile || '';
            const fileName = outputFile.split('/').pop() || 'document';

            // Build file paths based on current mode
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            let downloadFilePath = ''; // Full HTTP path for preview iframe
            let downloadRelativePath = ''; // Relative path for download (file_functions.php)

            if (currentMode === 'author' && authorId && outputFile) {
                // Author mode: construct paths for template files in authorfiles directory
                if (outputFile.includes('/')) {
                    // outputFile already has folder path (e.g., "1_Directors_Handbook/Directors Handbook.html")
                    downloadFilePath = `/docs_factory/authorfiles/${authorId}/templates/${outputFile}`;
                    downloadRelativePath = outputFile;
                } else {
                    // outputFile is just filename, need to add template folder
                    downloadFilePath = `/docs_factory/authorfiles/${authorId}/templates/${templateName}/${outputFile}`;
                    downloadRelativePath = `${templateName}/${outputFile}`;
                }
            } else {
                // Normal mode: construct paths for user documents in userfiles directory
                const assnID = fields.assn_ID.value;

                // outputFile from convert_md.php is relative path like "templateName/filename.html"
                downloadFilePath = `/docs_factory/userfiles/${assnID}/documents/${outputFile}`;
                downloadRelativePath = outputFile; // Keep relative path for file_functions.php
            }

            // Store file information in sessionStorage for Preview/Download button access
            const templateFileInfo = {
                templateName: templateName,
                markdownFile: selectedPublication.markdownFile,
                format: format,
                filePath: downloadFilePath, // Full HTTP path for preview
                relativePath: downloadRelativePath, // Relative path for download
                fileName: fileName,
                timestamp: Date.now()
            };

            const storageKey = getTemplateOutputStorageKey(templateName, selectedPublication.markdownFile, format);
            HOAWorkspaceStorage.setItem(storageKey, JSON.stringify(templateFileInfo));

            console.log(`💾 Stored file info for ${templateName} (${format}):`, templateFileInfo);
            console.log(`🔍 Storage key: ${storageKey}`);
            console.log(`🔍 Preview path: "${downloadFilePath}"`);
            console.log(`🔍 Download path: "${downloadRelativePath}"`);

            return templateFileInfo;
        } catch (error) {
            console.error('❌ Error storing file info:', error);
            return null;
        }
    }

    async function addDocumentPreviewForAuthorMode(convertResult, selectedPublication, errMsgEl, skipTableCreation = false, previewWindow = null) {
        try {
            const format = selectedPublication.format;

            // Extract file information from convertResult
            const outputFile = convertResult.outputFile || '';
            const fileName = outputFile.split('/').pop() || 'document'; // Get filename from path

            // Build the complete URL path for the file
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            // Get theme colors based on current mode
            // Use live body class check instead of cached mode, so colors update if mode changes after preview creation
            const isAuthorMode = document.body.classList.contains('author-mode');
            const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';
            const borderColor = primaryColor;
            let filePath = '';

            if (currentMode === 'author' && authorId && outputFile) {
                // Author mode: construct the path properly
                // If outputFile already contains folder path, use it directly
                // Otherwise, combine with the template folder from selectedPublication
                if (outputFile.includes('/')) {
                    // outputFile already has folder path (e.g., "Directors_Handbook/Directors Handbook.html")
                    filePath = `/docs_factory/authorfiles/${authorId}/templates/${outputFile}`;
                } else {
                    // outputFile is just filename, need to add template folder
                    const templateName = selectedPublication.name || '';
                    filePath = `/docs_factory/authorfiles/${authorId}/templates/${templateName}/${outputFile}`;
                }
            } else {
                // Normal mode: construct full path from user documents directory
                const assnID = fields.assn_ID.value;
                filePath = `/docs_factory/userfiles/${assnID}/documents/${outputFile}`;
            }

            console.log(`📄 Adding preview/download support for format: ${format}, file: ${fileName}`);

            // Store file information for Preview/Download buttons (both modes, template-specific calls)
            if (skipTableCreation && selectedPublication.name) {
                storeGeneratedFileInfo(convertResult, selectedPublication);
            }

            // Create unified preview/download table - show only once and populate rows as formats complete
            let previewTableId = 'unified-preview-download-table';
            let existingTable = document.getElementById(previewTableId);

            let previewHtml = '';

            // Update colors for existing preview containers in case mode changed
            if (existingTable) {
                const headerDivs = existingTable.querySelectorAll('[style*="background:"]');
                headerDivs.forEach(headerDiv => {
                    if (headerDiv.style.background) {
                        // Update header background to current mode color
                        headerDiv.style.background = primaryColor;
                    }
                });
            }

            if (!skipTableCreation && !existingTable) {
                console.log('🎯 Creating preview containers (table removed - using template row buttons)');
                // Create preview containers only (duplicate button table removed)
                previewHtml = `
                    <div id="${previewTableId}" style="margin-top: 40px; width: 100%;">
                        <!-- Preview containers -->
                        <div id="pdf-preview-container" style="margin-top: 30px; display: none; width: 100%;">
                            <div style="border: 2px solid ${borderColor}; border-radius: 8px; overflow: hidden; background: white; width: 100%;">
                                <div style="background: ${primaryColor}; color: white; padding: 12px; font-weight: bold; display: flex; justify-content: space-between; align-items: center;">
                                    <span>📄 PDF Preview: <span id="pdf-preview-filename"></span></span>
                                    <button onclick="closePdfPreview()" 
                                            class="dialog-button"
                                            style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 12px;">
                                        ✕ Close
                                    </button>
                                </div>
                                <iframe id="pdf-preview-iframe" style="width: 100%; height: 700px; border: none; background: white;"></iframe>
                            </div>
                        </div>
                        
                        <div id="html-preview-container" style="display: none; margin: 35px 0 20px 0; border: 2px solid ${borderColor}; border-radius: 8px; overflow: hidden; background: white; width: 100%;">
                            <div style="background: ${primaryColor}; color: white; padding: 12px; font-weight: bold; display: flex; justify-content: space-between; align-items: center;">
                                <span>📄 HTML Preview: <span id="html-preview-filename"></span></span>
                                <div style="display: flex; gap: 10px;">
                                    <button onclick="openHtmlInNewWindow()" 
                                            class="dialog-button"
                                            style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 12px;">
                                        🔗 Show in New Window
                                    </button>
                                    <button onclick="hideHtmlPreview('unified')" 
                                        class="dialog-button"
                                        style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 12px;">
                                        <span style="font-size: 1.6em; font-weight: bold;">✕</span><span style="position:relative; top:-2px;"> Close</span>
                                    </button>
                                </div>
                            </div>
                            <iframe id="html-preview-iframe" 
                                    style="width: 100%; height: 700px; border: none; background: white;" 
                                    srcdoc="Loading preview...">
                            </iframe>
                        </div>
                    </div>
                `;
            }

            // Create or update preview container
            if (!existingTable && previewHtml) {
                // Find the main container that holds both the table and form
                const publicationsTable = document.getElementById('publish_publications_table');
                let mainContainer = null;

                if (publicationsTable) {
                    // Walk up the DOM to find a suitable main container
                    let currentElement = publicationsTable.parentNode;
                    while (currentElement && currentElement.tagName !== 'BODY') {
                        // Look for a div that contains both table and form elements
                        if (currentElement.tagName === 'DIV' && currentElement.offsetWidth > 800) {
                            mainContainer = currentElement;
                            break;
                        }
                        currentElement = currentElement.parentNode;
                    }
                }

                if (mainContainer) {
                    // Create preview container and append to main container
                    const previewDiv = document.createElement('div');
                    previewDiv.innerHTML = previewHtml;
                    previewDiv.style.width = '100%';
                    previewDiv.style.marginTop = '20px';
                    previewDiv.style.clear = 'both';
                    mainContainer.appendChild(previewDiv);
                } else {
                    // Fallback: add to document body
                    const previewDiv = document.createElement('div');
                    previewDiv.innerHTML = previewHtml;
                    previewDiv.style.width = '100%';
                    previewDiv.style.maxWidth = '1200px';
                    previewDiv.style.margin = '20px auto';
                    previewDiv.style.padding = '0 20px';
                    document.body.appendChild(previewDiv);
                }
            } else if (skipTableCreation) {
                console.log('🎯 Skipping preview/download table creation for template-specific conversion');
                // Container will be created on-demand by ensureHtmlPreviewContainer()
            }

            if (previewWindow && ['html', 'pdf'].includes(format.toLowerCase())) {
                if (format.toLowerCase() === 'html' && !await verifyHtmlFilesExist(filePath, fileName)) {
                    showAlert({
                        title: 'Preview delayed',
                        message: 'The HTML preview is not ready. Use the Preview button when processing has finished.',
                        type: 'warning'
                    });
                    return;
                }
                const previewUrl = HOAPreviewWindow.publicationUrl(filePath, fileName, format);
                if (!previewWindow.show(previewUrl)) {
                    showPopupBlockedDialog(previewUrl);
                }
                return;
            }

            // Retain the previous embedded-preview path for callers without a reserved window.
            setTimeout(async () => {
                const format = selectedPublication.format.toLowerCase();
                console.log(`🚀 Auto-triggering preview for format: ${format}`);

                switch (format) {
                    case 'html':
                        // Verify HTML file and dependencies exist before preview
                        console.log(`🔍 Verifying HTML files exist before auto-preview: ${fileName}`);
                        const filesReady = await verifyHtmlFilesExist(filePath, fileName);
                        if (filesReady) {
                            console.log(`✅ HTML files verified, starting auto-preview: ${fileName}`);
                            previewHtmlEmbedded(filePath, fileName, true); // true = isAutoPreview
                        } else {
                            console.error(`❌ HTML files not ready for auto-preview: ${fileName}`);
                            // Show user-friendly message
                            const errMsgEl = document.getElementById('error_message');
                            if (errMsgEl) {
                                errMsgEl.innerHTML = `
                                    <div class="alert alert-warning" style="margin: 10px 0;">
                                        <strong>⚠️ Preview Delayed</strong><br>
                                        The HTML file is still being processed. Please click the "Preview HTML" button in a moment to view your document.
                                    </div>
                                `;
                                errMsgEl.style.display = 'block';
                            }
                        }
                        break;
                    case 'pdf':
                        previewPdfEmbedded(filePath, fileName);
                        break;
                    case 'docx':
                        // Auto-download DOCX (browsers cannot auto-open external apps)
                        console.log(`📄 DOCX format - triggering auto-download`);
                        showAlert({
                            title: '📄 DOCX File Downloading',
                            message: 'Your DOCX file is downloading. Once complete, open it from your Downloads folder to edit in Microsoft Word.',
                            type: 'info'
                        });
                        setTimeout(() => {
                            downloadFileSecurely(filePath, fileName).catch(error => {
                                console.error('Failed to auto-download DOCX:', error);
                                showAlert({
                                    title: 'Download Error',
                                    message: `Failed to download DOCX file: ${error.message}`,
                                    type: 'error'
                                });
                            });
                        }, 500);
                        break;
                    default:
                        console.log(`No auto-preview available for format: ${format}`);
                }
            }, 500); // Small delay to ensure DOM is ready

        } catch (error) {
            console.error("Error adding document preview:", error);
            if (previewWindow) {
                showAlert({
                    title: 'Preview unavailable',
                    message: `The document was published, but its preview could not be opened: ${error.message}`,
                    type: 'warning'
                });
            }
        }
    }

    /**
     * Verify the generated HTML file is complete before preview.
     * Retries with exponential backoff to handle file system write delays
     */
    async function verifyHtmlFilesExist(filePath, fileName, maxRetries = 5) {
        const currentMode = getCurrentModeForStorage();
        const authorId = getAuthorID();

        // Determine correct association ID and paths based on current mode
        let assnID, relativePath;

        if (currentMode === 'author') {
            // Author mode: use author ID, extract relative path from templates directory
            assnID = authorId;
            relativePath = filePath.replace(`/docs_factory/authorfiles/${authorId}/templates/`, '');
        } else {
            // Normal mode: use actual association ID, extract relative path from documents directory
            assnID = fields.assn_ID.value;
            relativePath = filePath.replace(`/docs_factory/userfiles/${assnID}/documents/`, '');
        }

        for (let attempt = 1; attempt <= maxRetries; attempt++) {
            console.log(`🔍 Verification attempt ${attempt}/${maxRetries} for HTML file: ${fileName}`);

            try {
                // Check if the main HTML file exists
                const formData = new FormData();
                formData.append('action', 'openFile');
                formData.append('assn_ID', assnID);
                formData.append('pathFile', relativePath);
                appendExplicitModeFlags(formData, currentMode === 'author');

                const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.content && !result.error && result.content.trim().length > 0) {
                    console.log(`✅ HTML file verified on attempt ${attempt}: ${fileName}`);

                    // Additional check: verify the HTML content is complete (has closing html tag)
                    if (result.content.includes('</html>') || result.content.includes('</HTML>')) {
                        console.log(`✅ HTML file appears complete: ${fileName}`);
                        return true;
                    } else {
                        console.log(`⚠️ HTML file incomplete on attempt ${attempt}: ${fileName}`);
                    }
                } else {
                    console.log(`❌ HTML file not ready on attempt ${attempt}: ${fileName}`);
                }
            } catch (error) {
                console.log(`❌ Error checking HTML file on attempt ${attempt}:`, error);
            }

            // Wait before retry (exponential backoff: 1s, 2s, 4s, 8s, 16s)
            if (attempt < maxRetries) {
                const delay = Math.pow(2, attempt - 1) * 1000;
                console.log(`⏱️ Waiting ${delay}ms before retry...`);
                await new Promise(resolve => setTimeout(resolve, delay));
            }
        }

        console.log(`❌ HTML file verification failed after ${maxRetries} attempts: ${fileName}`);
        return false;
    }

    /**
     * AUTHOR MODE ONLY: Preview HTML embedded on the page using iframe
     * No popups, no modals - just embedded content display
     */
    /**
     * Ensure PDF preview container exists - creates it if needed
     */
    function ensurePdfPreviewContainer() {
        let container = document.getElementById('pdf-preview-container');

        // Use live body class to determine theme colors; avoids stale mode state.
        const isAuthorMode = document.body.classList.contains('author-mode');
        const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';
        const borderColor = primaryColor;

        if (!container) {

            const containerHtml = `
                <div id="pdf-preview-container" style="margin-top: 30px; display: none; width: 100%;">
                    <div style="border: 2px solid ${borderColor}; border-radius: 8px; overflow: hidden; background: white; width: 100%;">
                        <div style="background: ${primaryColor}; color: white; padding: 12px; font-weight: bold; display: flex; justify-content: space-between; align-items: center;">
                            <span>📄 PDF Preview: <span id="pdf-preview-filename"></span></span>
                            <button onclick="closePdfPreview()" 
                                    class="dialog-button"
                                    style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 12px;">
                                ✕ Close
                            </button>
                        </div>
                        <iframe id="pdf-preview-iframe" style="width: 100%; height: 700px; border: none; background: white;"></iframe>
                    </div>
                </div>
            `;

            // Find the main container to append the preview
            const publicationsTable = document.getElementById('publish_publications_table');
            let mainContainer = null;

            if (publicationsTable) {
                // Walk up the DOM to find a suitable main container
                let currentElement = publicationsTable.parentNode;
                while (currentElement && currentElement.tagName !== 'BODY') {
                    // Look for a div that contains both table and form elements
                    if (currentElement.tagName === 'DIV' && currentElement.offsetWidth > 800) {
                        mainContainer = currentElement;
                        break;
                    }
                    currentElement = currentElement.parentNode;
                }
            }

            if (mainContainer) {
                // Create preview container and append to main container
                const previewDiv = document.createElement('div');
                previewDiv.innerHTML = containerHtml;
                previewDiv.style.width = '100%';
                previewDiv.style.marginTop = '20px';
                previewDiv.style.clear = 'both';
                mainContainer.appendChild(previewDiv);
            } else {
                // Fallback: add to document body
                const previewDiv = document.createElement('div');
                previewDiv.innerHTML = containerHtml;
                previewDiv.style.width = '100%';
                previewDiv.style.maxWidth = '1200px';
                previewDiv.style.margin = '20px auto';
                previewDiv.style.padding = '0 20px';
                document.body.appendChild(previewDiv);
            }

            container = document.getElementById('pdf-preview-container');
        }

        // Re-apply theme even when container already exists (mode may have changed).
        if (container) {
            const shell = container.firstElementChild;
            const header = shell ? shell.querySelector('div') : null;
            if (shell) {
                shell.style.borderColor = borderColor;
            }
            if (header) {
                header.style.background = primaryColor;
                header.style.color = 'white';
            }
        }

        return container;
    }

    /**
     * Ensure HTML preview container exists - creates it if needed
     */
    function ensureHtmlPreviewContainer() {
        let container = document.getElementById('html-preview-container');

        // Use live body class to determine theme colors; avoids stale mode state.
        const isAuthorMode = document.body.classList.contains('author-mode');
        const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';
        const borderColor = primaryColor;

        if (!container) {

            const containerHtml = `
                <div id="html-preview-container" style="display: none; margin: 35px 0 20px 0; border: 2px solid ${borderColor}; border-radius: 8px; overflow: hidden; background: white; width: 100%;">
                    <div style="background: ${primaryColor}; color: white; padding: 12px; font-weight: bold; display: flex; justify-content: space-between; align-items: center;">
                        <span>📄 HTML Preview: <span id="html-preview-filename"></span></span>
                        <div style="display: flex; gap: 10px;">
                            <button onclick="openHtmlInNewWindow()" 
                                    class="dialog-button"
                                    style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 12px;">
                                🔗 Show in New Window
                            </button>
                            <button onclick="hideHtmlPreview('unified')" 
                                    class="dialog-button"
                                    style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.3); color: white; padding: 6px 12px;">
                                <span style="font-size: 1.6em; font-weight: bold;">✕</span><span style="position:relative; top:-2px;"> Close</span>
                            </button>
                        </div>
                    </div>
                    <iframe id="html-preview-iframe" 
                            style="width: 100%; height: 700px; border: none; background: white;" 
                            srcdoc="Loading preview...">
                    </iframe>
                </div>
            `;

            // Find the main container to append the preview
            const publicationsTable = document.getElementById('publish_publications_table');
            let mainContainer = null;

            if (publicationsTable) {
                // Walk up the DOM to find a suitable main container
                let currentElement = publicationsTable.parentNode;
                while (currentElement && currentElement.tagName !== 'BODY') {
                    // Look for a div that contains both table and form elements
                    if (currentElement.tagName === 'DIV' && currentElement.offsetWidth > 800) {
                        mainContainer = currentElement;
                        break;
                    }
                    currentElement = currentElement.parentNode;
                }
            }

            if (mainContainer) {
                // Create preview container and append to main container
                const previewDiv = document.createElement('div');
                previewDiv.innerHTML = containerHtml;
                previewDiv.style.width = '100%';
                previewDiv.style.marginTop = '20px';
                previewDiv.style.clear = 'both';
                mainContainer.appendChild(previewDiv);
            } else {
                // Fallback: add to document body
                const previewDiv = document.createElement('div');
                previewDiv.innerHTML = containerHtml;
                previewDiv.style.width = '100%';
                previewDiv.style.maxWidth = '1200px';
                previewDiv.style.margin = '20px auto';
                previewDiv.style.padding = '0 20px';
                document.body.appendChild(previewDiv);
            }

            container = document.getElementById('html-preview-container');
        }

        // Re-apply theme even when container already exists (mode may have changed).
        if (container) {
            const header = container.firstElementChild;
            container.style.borderColor = borderColor;
            if (header) {
                header.style.background = primaryColor;
                header.style.color = 'white';
            }
        }

        return container;
    }

    async function previewHtmlEmbedded(filePath, fileName, isAutoPreview = false) {
        try {
            // Preview is available in both normal and author modes
            // Normal-mode users preview their generated documents
            // Author-mode users preview template test outputs

            // Ensure preview container exists
            const container = ensureHtmlPreviewContainer();
            const iframe = document.getElementById('html-preview-iframe');
            const filenameSpan = document.getElementById('html-preview-filename');

            if (!container || !iframe) {
                console.error('Could not create or find HTML preview container');
                return;
            }

            // For manual clicks, try to load immediately (file should already exist)
            // For auto-preview, verify file exists first
            let filesReady = true;
            if (isAutoPreview) {
                console.log(`🔍 Auto-preview: Verifying HTML file exists: ${fileName}`);
                filesReady = await verifyHtmlFilesExist(filePath, fileName, 3);
            } else {
                console.log(`👆 Manual preview: Loading existing HTML file: ${fileName}`);
            }

            if (!filesReady) {
                // Show user-friendly error message (only for auto-preview)
                if (filenameSpan) filenameSpan.textContent = fileName;
                container.style.display = 'block';
                iframe.srcdoc = `
                    <div style="background: #f8d7da; color: #721c24; padding: 20px; border: 1px solid #f5c6cb; border-radius: 4px; text-align: center; margin: 20px; font-family: Arial, sans-serif;">
                        <h4>⚠️ Preview Not Ready</h4>
                        <p>The HTML file is still being processed. Please wait a moment and try again.</p>
                        <button onclick="previewCurrentDocument('html')" 
                                style="margin-top: 10px; padding: 8px 16px; background: #007bff; color: white; border: none; border-radius: 4px; cursor: pointer;">
                            🔄 Try Again
                        </button>
                    </div>
                `;
                return;
            }

            console.log(`✅ HTML file ready for preview: ${fileName}`);

            // Determine correct association ID and paths based on current mode
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            let assnID, relativePath, baseResourcePath;

            if (currentMode === 'author') {
                // Author mode: use author ID, extract relative path from templates directory
                assnID = authorId;
                relativePath = filePath.replace(`/docs_factory/authorfiles/${authorId}/templates/`, '');
                const templateFolder = relativePath.split('/')[0];
                baseResourcePath = `/docs_factory/authorfiles/${authorId}/templates/${templateFolder}/`;
            } else {
                // Normal mode: use actual association ID, extract relative path from documents directory
                assnID = fields.assn_ID.value;
                relativePath = filePath.replace(`/docs_factory/userfiles/${assnID}/documents/`, '');
                const templateFolder = relativePath.split('/')[0];
                baseResourcePath = `/docs_factory/userfiles/${assnID}/documents/${templateFolder}/`;
            }

            // FIRST: Check if file exists by trying to fetch it (BEFORE opening preview window)
            const formData = new FormData();
            formData.append('action', 'openFile');
            formData.append('assn_ID', assnID);
            formData.append('pathFile', relativePath);

            console.log('🔍 POST parameters for embedded preview:', {
                action: 'openFile',
                assn_ID: assnID,
                pathFile: relativePath,
                originalFilePath: filePath,
                currentMode: currentMode
            });

            // Cache-bust preview fetch to avoid stale HTML reads
            formData.append('cacheBust', Date.now());

            const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                method: 'POST',
                body: formData,
                cache: 'no-store',
                headers: {
                    'Cache-Control': 'no-cache',
                    'Pragma': 'no-cache'
                }
            });

            const result = await response.json();

            console.log('🔍 POST response for embedded HTML preview:', result);

            // If file doesn't exist, throw error BEFORE opening preview window
            if (!result.content || result.error) {
                const errorMsg = result.error || 'File not found or not readable';
                console.error('Failed to load HTML content:', errorMsg);
                throw new Error(errorMsg);
            }

            // File exists! Now we can safely open the preview window
            // Update filename in header and show container
            if (filenameSpan) filenameSpan.textContent = fileName;
            container.style.display = 'block';
            iframe.srcdoc = '<div style="padding: 20px; text-align: center; font-family: Arial, sans-serif;"><h3>🔄 Loading HTML preview...</h3></div>';

            // For manual preview, scroll to container immediately
            if (!isAutoPreview) {
                setTimeout(() => {
                    container.scrollIntoView({
                        behavior: 'smooth',
                        block: 'start'
                    });
                }, 100);
            }

            // Store the actual HTML file URL for "Show in New Window" feature
            const htmlFileUrl = `${baseResourcePath}${fileName}`;
            iframe.setAttribute('data-html-url', htmlFileUrl);
            console.log('🔗 Stored HTML URL for new window:', htmlFileUrl);

            // Ensure srcdoc does not override src
            iframe.removeAttribute('srcdoc');

            // Load the file directly in the iframe so relative resources resolve naturally
            const cacheBuster = Date.now();
            iframe.src = `${htmlFileUrl}?cb=${cacheBuster}`;

            console.log('🔍 Loaded iframe src (not srcdoc) with cache buster:', iframe.src);

        } catch (error) {
            console.error('Error opening embedded HTML preview:', error);
            throw error; // Re-throw so caller can handle with showFileNotFoundInRow
        }
    }

    /**
     * Hide the embedded HTML preview
     */
    function hideHtmlPreview(fileId) {
        // Handle both old format and new unified container
        if (fileId === 'unified') {
            const container = document.getElementById('html-preview-container');
            if (container) {
                container.style.display = 'none';
                // Clear the iframe content to free memory
                const iframe = document.getElementById('html-preview-iframe');
                if (iframe) {
                    iframe.srcdoc = '';
                }
            }
        } else {
            // Legacy support for old format
            const container = document.getElementById(`htmlPreviewContainer_${fileId}`);
            if (container) {
                container.style.display = 'none';
                // Clear the iframe content to free memory
                const iframe = document.getElementById(`htmlPreviewFrame_${fileId}`);
                if (iframe) {
                    iframe.srcdoc = '';
                }
            }
        }
    }

    /**
     * Open the current HTML preview in a new detached browser window
     */
    function openHtmlInNewWindow() {
        const iframe = document.getElementById('html-preview-iframe');
        if (!iframe) {
            alert('HTML preview iframe not found.');
            return;
        }

        // Get the stored HTML file URL from data attribute
        const htmlUrl = iframe.getAttribute('data-html-url');
        if (!htmlUrl) {
            alert('No HTML preview is currently loaded.');
            return;
        }

        console.log('🔗 Opening HTML in new window:', htmlUrl);

        const newWindow = HOAPreviewWindow.open(htmlUrl);

        if (!newWindow) {
            alert('Unable to open new window. Please check your popup blocker settings.');
        }
    }


    /**
     * Preview PDF embedded on the page using iframe
     * Works for both normal mode and author mode
     */
    async function previewPdfEmbedded(filePath, fileName) {
        try {
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            // Determine correct association ID and paths based on current mode
            let assnID, relativePath;

            if (currentMode === 'author') {
                // Author mode: use author ID, extract relative path from templates directory
                assnID = authorId;
                relativePath = filePath.replace(`/docs_factory/authorfiles/${authorId}/templates/`, '');
            } else {
                // Normal mode: use actual association ID, extract relative path from documents directory
                assnID = fields.assn_ID.value;
                relativePath = filePath.replace(`/docs_factory/userfiles/${assnID}/documents/`, '');
            }

            // 🔍 VERIFY FILE EXISTS BEFORE SHOWING PREVIEW
            console.log('🔍 Verifying PDF file exists before preview:', filePath);

            try {
                const formData = new FormData();
                formData.append('action', 'checkFileExists');
                formData.append('assn_ID', assnID);
                formData.append('filePathRelative', relativePath);
                appendExplicitModeFlags(formData, currentMode === 'author');

                const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (!result.success || !result.exists) {
                    console.error('❌ PDF file does not exist:', filePath);
                    throw new Error(`File not found: ${fileName}`);
                }

                console.log('✅ PDF file exists, proceeding with preview');
            } catch (checkError) {
                console.error('❌ File existence check failed:', checkError);
                throw new Error(`Cannot access file: ${fileName}`);
            }

            // Ensure preview container exists
            const container = ensurePdfPreviewContainer();
            const iframe = document.getElementById('pdf-preview-iframe');
            const filenameSpan = document.getElementById('pdf-preview-filename');

            if (!container || !iframe) {
                console.error('Could not create or find PDF preview container');
                return;
            }

            // Update filename in header
            if (filenameSpan) filenameSpan.textContent = fileName;

            // Show container and update iframe with loading message
            container.style.display = 'block';
            iframe.src = 'about:blank';

            // Scroll to PDF preview container when manually triggered by user
            setTimeout(() => {
                container.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }, 100);

            // Render inside the app rather than depending on a browser PDF plugin.
            iframe.title = `PDF Preview: ${fileName}`;
            iframe.src = HOAPreviewWindow.publicationUrl(filePath, fileName, 'pdf');

            // Add error handling for PDF loading
            iframe.onload = function() {
                console.log('PDF preview viewer opened; rendering status is shown inside the viewer.');
            };

            iframe.onerror = function() {
                console.error('❌ Error loading PDF preview');
                iframe.src = 'data:text/html,<div style="padding: 20px; text-align: center; font-family: Arial, sans-serif; color: #dc3545;"><h3>❌ Error Loading PDF Preview</h3><p>Unable to display PDF content</p></div>';
            };

        } catch (error) {
            console.error('Error opening embedded PDF preview:', error);
            const iframe = document.getElementById('pdf-preview-iframe');
            if (iframe) {
                iframe.src = 'data:text/html,<div style="padding: 20px; text-align: center; font-family: Arial, sans-serif; color: #dc3545;"><h3>❌ Error Loading Preview</h3><p>' + error.message + '</p></div>';
            }
        }
    }

    /**
     * Close the embedded PDF preview
     */
    function closePdfPreview() {
        const container = document.getElementById('pdf-preview-container');
        if (container) {
            container.style.display = 'none';

            // Clear the iframe content to free memory
            const iframe = document.getElementById('pdf-preview-iframe');
            if (iframe) {
                iframe.src = 'about:blank';
            }
        }
    }

    /**
     * AUTHOR MODE ONLY: Download HTML with all dependencies as ZIP
     */
    async function downloadHtmlWithDependencies(filePath, fileName) {
        try {
            // For Author mode, we need to convert the full path to relative path
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();
            let htmlFilePath = filePath;

            if (currentMode === 'author' && authorId) {
                // If filePath is already relative (doesn't start with '/'), use it directly
                // Otherwise convert from full path to relative path
                if (filePath.startsWith('/')) {
                    // Full path - convert to relative
                    htmlFilePath = filePath.replace(`/docs_factory/authorfiles/${authorId}/templates/`, '');
                } else {
                    // Already relative - use as-is
                    htmlFilePath = filePath;
                }
            }

            // Call the createHtmlZipPackage function 
            const formData = new FormData();
            formData.append('action', 'createHtmlZipPackage');
            formData.append('assn_ID', authorId || ''); // Add assn_ID for backend
            formData.append('htmlFilePath', htmlFilePath); // Correct parameter name
            formData.append('output_name', fileName.replace('.html', ''));
            formData.append('author_mode', currentMode === 'author' ? 'true' : 'false'); // Add author mode flag

            const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success && result.zipFilePath) {
                // Wait for ZIP file to be fully created before downloading
                console.log('⏳ Waiting for ZIP file to be fully created...');
                const isReady = await waitForZipCompletion(result.zipFilePath);

                if (!isReady) {
                    console.warn('⚠️ ZIP file may not be fully ready, but proceeding with download');
                }

                // Construct the download URL from the zipFilePath
                // Backend returns a relative path under temp_package/html_pkg_xxx/.
                // We need to make it web-accessible by prepending the base URL
                let zipUrl;
                if (currentMode === 'author' && authorId) {
                    // Author mode: files are in authorfiles directory
                    zipUrl = window.location.origin + '/docs_factory/authorfiles/' + authorId + '/templates' + result.zipFilePath;
                } else {
                    // Normal mode: files are in userfiles directory
                    zipUrl = window.location.origin + '/docs_factory/userfiles/' + (authorId || '') + '/documents' + result.zipFilePath;
                }
                const zipFilename = result.zipFilePath.split('/').pop(); // Extract filename from path

                // Create download link
                const link = document.createElement('a');
                link.href = zipUrl;
                link.download = zipFilename;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);

                console.log(`📦 HTML ZIP package downloaded: ${zipFilename}`);
            } else {
                console.error('Backend error:', result.message);
                alert(`Error creating HTML package: ${result.message}`);
            }
        } catch (error) {
            console.error('Error downloading HTML with dependencies:', error);
            alert('Error creating HTML package. Please try the regular download instead.');
        }
    }

    /**
     * Wait for ZIP file to be fully created before downloading
     */
    async function waitForZipCompletion(zipPath, maxAttempts = 10, delayMs = 500) {
        console.log(`🔍 Checking ZIP file completion: ${zipPath}`);

        for (let attempt = 1; attempt <= maxAttempts; attempt++) {
            try {
                const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    body: new URLSearchParams({
                        action: 'checkFileSize',
                        filePath: zipPath
                    })
                });

                const result = await response.json();
                console.log(`🔍 ZIP check attempt ${attempt}: size=${result.size} bytes`);

                if (result.size && result.size > 1000) { // Reasonable minimum size for a valid ZIP
                    console.log(`✅ ZIP file ready for download: ${result.size} bytes`);
                    return true;
                }

                if (attempt < maxAttempts) {
                    console.log(`⏳ ZIP not ready, waiting ${delayMs}ms...`);
                    await new Promise(resolve => setTimeout(resolve, delayMs));
                }
            } catch (error) {
                console.error(`Error checking ZIP file on attempt ${attempt}:`, error);
                if (attempt < maxAttempts) {
                    await new Promise(resolve => setTimeout(resolve, delayMs));
                }
            }
        }

        console.warn(`⚠️ ZIP file may not be fully ready after ${maxAttempts} attempts`);
        return false;
    }

    /**
     * AUTHOR MODE ONLY: Download DOCX with enhanced instructions for opening
     */
    async function downloadAndOpenDocx(filePath, fileName) {
        try {
            // Use the reliable secure download method
            await downloadFileSecurely(filePath, fileName);

            console.log('✅ DOCX download completed:', fileName);
            console.log(`📄 DOCX downloaded: ${fileName}`);
        } catch (error) {
            // Error already handled by downloadFileSecurely with alert
            // Just re-throw to let the calling function know it failed
            throw error;
        }
    }

    /**
     * AUTHOR MODE ONLY: Generic file download helper
     */
    function downloadFile(filePath, fileName) {
        const link = document.createElement('a');
        link.href = filePath;
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }


    /**
     * AUTHOR MODE ONLY: Move to Package & Publish tab after successful Test Publish
     * Navigate to the Package & Publish tab with template data
     */
    async function moveToPackagePublish() {
        console.log("🚀 Moving to Package & Publish tab - checking prerequisites");

        // Store template data for Package & Publish tab to use
        const selectedTemplate = getLastPublicationSelection();
        if (!selectedTemplate) {
            console.error("No template selected");
            showAlert("No template selected. Please select a template first.", "Template Required", "error");
            return;
        }

        window.lastSelectedPublication = {
            name: selectedTemplate.publicationName,
            markdownFile: selectedTemplate.selectedMdFile,
            format: selectedTemplate.formatKey || 'html'
        };
        console.log("📋 Template data stored for Package & Publish:", window.lastSelectedPublication);
        const row = document.querySelector(`tr[data-pub-name="${selectedTemplate.publicationName}"]`);
        if (row?.dataset.customized === 'false') {
            const readiness = await requestFixedPublicationReadiness(selectedTemplate.selectedMdFile);
            if (!readiness.ready || readiness.customized !== false) throw new Error(readiness.reason);
            proceedToPackagePublish();
            return;
        }

        // Check for required HTML and PDF files
        // Extract template folder name from the markdown file path
        let templateFolder = selectedTemplate.publicationName;

        // If selectedMdFile includes a path, extract the folder name from it
        if (selectedTemplate.selectedMdFile && selectedTemplate.selectedMdFile.includes('/')) {
            const mdPath = selectedTemplate.selectedMdFile;
            // Remove 'templates/' prefix if present
            const cleanPath = mdPath.startsWith('templates/') ? mdPath.substring('templates/'.length) : mdPath;
            // Get the folder part (everything before the last /)
            const folderPart = cleanPath.substring(0, cleanPath.lastIndexOf('/'));
            templateFolder = folderPart || selectedTemplate.publicationName;
        }

        const baseFilename = selectedTemplate.selectedMdFile.replace(/\.md$/i, '').split('/').pop();

        console.log(`🔍 Checking for required files:`, {
            publicationName: selectedTemplate.publicationName,
            selectedMdFile: selectedTemplate.selectedMdFile,
            extractedFolder: templateFolder,
            baseFilename
        });

        try {
            const [hasHtml, hasPdf] = await checkTemplateFiles(templateFolder, baseFilename);

            console.log(`📄 File check results: HTML=${hasHtml}, PDF=${hasPdf}`);

            if (!hasHtml && !hasPdf) {
                // Neither file exists
                await showMissingFilesDialog('both', templateFolder, baseFilename, selectedTemplate);
            } else if (!hasHtml) {
                // Only HTML missing
                await showMissingFilesDialog('html', templateFolder, baseFilename, selectedTemplate);
            } else if (!hasPdf) {
                // Only PDF missing
                await showMissingFilesDialog('pdf', templateFolder, baseFilename, selectedTemplate);
            } else {
                // Both files exist - proceed to Package & Publish
                proceedToPackagePublish();
            }

        } catch (error) {
            // Check if user cancelled
            if (error.message === 'User cancelled') {
                console.log("📋 User cancelled - staying on Test Publish tab");
                return; // Don't proceed to Package & Publish
            }

            console.error("Error checking for required files:", error);
            // On error, ask user if they want to proceed anyway
            showAlert("Unable to verify required files. The Package & Publish process may fail if HTML and PDF versions haven't been created.", "File Check Warning", "warning");
            proceedToPackagePublish(); // Allow user to proceed despite error
        }
    }

    /**
     * Check if HTML and PDF files exist for a template
     */
    async function checkTemplateFiles(templateFolder, baseFilename) {
        const {
            assn_ID,
            pathFile
        } = getModeAwareFileListParams(templateFolder);

        // IMPORTANT: Do NOT add templates/ or documents/ prefix here!
        // getFileOperationBasePath() on the server chooses authorfiles vs userfiles based on session mode.
        console.log(`🔍 Checking template files:`, {
            assn_ID,
            originalTemplateFolder: templateFolder,
            cleanedTemplatePath: pathFile,
            baseFilename,
            mode: getCurrentModeForStorage()
        });

        const formData = new FormData();
        formData.append('action', 'getFileList');
        formData.append('assn_ID', assn_ID);
        formData.append('pathFile', pathFile); // Parameter must be 'pathFile' not 'path'

        const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        console.log(`📋 File list result:`, result);

        // file_functions.php returns {files: []} on success or {error: "..."} on failure
        if (result.error || !result.files || !Array.isArray(result.files)) {
            console.warn(`⚠️ Failed to get file list:`, result.error || 'No files array in response');
            return [false, false];
        }

        const htmlFile = `${baseFilename}.html`;
        const pdfFile = `${baseFilename}.pdf`;

        console.log(`🔍 Looking for files:`, {
            htmlFile: htmlFile,
            pdfFile: pdfFile,
            htmlFileLength: htmlFile.length,
            pdfFileLength: pdfFile.length
        });

        const hasHtml = result.files.some(file => {
            const matches = file.name === htmlFile && !file.isDir;
            if (file.name.includes('.html')) {
                console.log(`🔍 HTML file comparison:`, {
                    fileName: file.name,
                    fileNameLength: file.name.length,
                    expectedName: htmlFile,
                    expectedLength: htmlFile.length,
                    matches: matches,
                    isDir: file.isDir
                });
            }
            return matches;
        });

        const hasPdf = result.files.some(file => {
            const matches = file.name === pdfFile && !file.isDir;
            if (file.name.includes('.pdf')) {
                console.log(`🔍 PDF file comparison:`, {
                    fileName: file.name,
                    fileNameLength: file.name.length,
                    expectedName: pdfFile,
                    expectedLength: pdfFile.length,
                    matches: matches,
                    isDir: file.isDir
                });
            }
            return matches;
        });

        console.log(`📄 File check results:`, {
            htmlFile,
            hasHtml,
            pdfFile,
            hasPdf,
            availableFiles: result.files.map(f => f.name)
        });

        return [hasHtml, hasPdf];
    }

    /**
     * Show dialog when required HTML/PDF files are missing
     */
    async function showMissingFilesDialog(missing, templateFolder, baseFilename, selectedTemplate) {
        let message;
        if (missing === 'both') {
            message = `<p>Recent 'html' and 'pdf' versions of this template must be Test Published before packaging and publishing this template. I cannot find either of these files.</p><p>Would you like me to create the missing versions?</p>`;
        } else if (missing === 'html') {
            message = `<p>Recent 'html' and 'pdf' versions of this template must be Test Published before packaging and publishing this template. I can only find the PDF version.</p><p>Would you like me to create the missing HTML version?</p>`;
        } else {
            message = `<p>Recent 'html' and 'pdf' versions of this template must be Test Published before packaging and publishing this template. I can only find the HTML version.</p><p>Would you like me to create the missing PDF version?</p>`;
        }

        return new Promise((resolve, reject) => {
            window.tempGenerateMissing = async function(event) {
                closeDialog(event);
                try {
                    await generateMissingVersions(missing, selectedTemplate);
                    // Files generated successfully - now proceed to Package & Publish
                    proceedToPackagePublish();
                    resolve();
                } catch (err) {
                    console.error('Failed to generate missing files:', err);
                    showAlert(`Failed to generate missing files: ${err.message}`, 'Generation Error', 'error');
                    reject(err);
                } finally {
                    delete window.tempGenerateMissing;
                    delete window.tempCancelGenerate;
                }
            };

            window.tempCancelGenerate = function(event) {
                closeDialog(event);
                reject(new Error('User cancelled'));
                delete window.tempGenerateMissing;
                delete window.tempCancelGenerate;
            };

            showDialog({
                modal: true,
                title: 'Missing Required Files',
                dialogMsg: message,
                buttons: [{
                    class: "dialog-button",
                    text: "Cancel",
                    onClick: "tempCancelGenerate(event)"
                }, {
                    class: "dialog-button button-primary",
                    text: "Yes, Create Missing Files",
                    onClick: "tempGenerateMissing(event)"
                }]
            });
        });
    }

    /**
     * Generate missing HTML and/or PDF versions
     */
    async function generateMissingVersions(missing, selectedTemplate) {
        console.log(`📄 Generating missing ${missing} version(s)`);

        const formats = missing === 'both' ? ['html', 'pdf'] : [missing];

        for (const format of formats) {
            console.log(`🔄 Converting to ${format.toUpperCase()}...`);

            // Update the selected format and save
            selectedTemplate.formatKey = format;
            savePublicationSelection(selectedTemplate);

            // Trigger conversion without showing preview
            try {
                await pubDoc(selectedTemplate.publicationName, selectedTemplate.selectedMdFile, format);
                console.log(`✅ ${format.toUpperCase()} conversion completed`);
            } catch (error) {
                console.error(`❌ ${format.toUpperCase()} conversion failed:`, error);
                throw new Error(`Failed to generate ${format.toUpperCase()} version: ${error.message}`);
            }
        }

        console.log('✅ All required files generated successfully');
        // Return successfully - let the caller decide whether to navigate
    }

    /**
     * Proceed to Package & Publish tab
     */
    function proceedToPackagePublish() {
        HOAAuthorPublication.showPackaging();
        // Navigate to Package & Publish tab
        if (typeof activateCollapsible === 'function') {
            console.log("📦 Activating Package & Publish tab");
            activateCollapsible('package-publish').then(() => window.scrollTo(0, 0));
        } else {
            console.error("activateCollapsible function not available");
            alert("Unable to switch to Package & Publish tab. Please click the Package & Publish tab manually.");
        }
    }

    /**
     * AUTHOR MODE ONLY: Activate the Package & Publish tab
     */
    function activatePackagePublishTab() {
        try {
            // Use the existing activateCollapsible function to switch to package-publish tab
            if (typeof activateCollapsible === 'function') {
                console.log("📦 Activating Package & Publish tab");
                activateCollapsible('package-publish');

                // Scroll to top to ensure the new tab is visible
                setTimeout(() => {
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                }, 500); // Allow time for tab transition

            } else {
                console.error("activateCollapsible function not available");
                alert("Unable to switch to Package & Publish tab. Please click the Package & Publish tab manually.");
            }
        } catch (error) {
            console.error("Error activating Package & Publish tab:", error);
            alert("Unable to switch to Package & Publish tab. Please click the Package & Publish tab manually.");
        }
    }

    /**
     * Enable the Package & Publish tab after successful template packaging
     */
    function enablePackagePublishTab() {
        console.log("Package & Publish tab enabled - template is ready for publication");

        // Update UI state to indicate package is ready
        // The actual tab functionality is handled by the navigation system
        // No recursive call needed - this function just provides feedback
    }

    /**
     * Package & Publish Validation Bridge Function
     * Leverages existing Test & Debug infrastructure from profiler_form.php
     * Uses the same validation engine (genDoc2) as edit.php Test & Debug
     */
    async function validateTemplateForPackaging() {
        console.log('🔍 Starting Package & Publish template validation...');

        // Show progress indicator
        const progressIndicator = document.getElementById('validationProgress');
        if (progressIndicator) {
            progressIndicator.style.display = 'block';
        }

        try {
            const selection = getLastPublicationSelection();
            const row = selection && document.querySelector(`tr[data-pub-name="${selection.publicationName}"]`);
            if (row?.dataset.customized === 'false') {
                const readiness = await requestFixedPublicationReadiness(selection.selectedMdFile);
                if (!readiness.ready || readiness.customized !== false) throw new Error(readiness.reason);
                return true;
            }
            if (row?.dataset.customize === 'false') {
                enablePackagingButtons();
                updateValidationStatus('ready', 'Customization is disabled; expression validation is not applicable');
                return true;
            }
            // Check if genDoc2 function exists
            if (typeof genDoc2 !== 'function') {
                throw new Error('genDoc2 function not available. Make sure profiler_form.php has loaded properly.');
            }

            // Get the selected template from Test Publish
            const selectedTemplate = getLastSelectedTemplateFromTestPublish();
            console.log('🔍 Template selection result:', selectedTemplate);

            if (!selectedTemplate) {
                showValidationError("⚠️ No template selected from Test Publish. Please complete a successful Test Publish first.");
                return false;
            }

            console.log('📋 Validating template:', selectedTemplate);

            // Get selected test profile for validation context
            const selectedProfile = getSelectedTestProfile();
            if (!selectedProfile) {
                showValidationError("⚠️ No test profile selected for validation. Please select a test profile in Test Publish.");
                return false;
            }

            console.log('👤 Using test profile for validation:', selectedProfile.displayName || selectedProfile.filename);

            // Extract association ID from test profile for template processing
            const testProfileAssociationID = extractAssociationIdFromProfileFilename(selectedProfile.filename);
            if (!testProfileAssociationID) {
                showValidationError("⚠️ Invalid test profile selected. Please select a valid test profile.");
                return false;
            }

            // Load template content using author ID for file operations
            const templateContent = await loadTemplateContent(selectedTemplate.markdownFile);
            const templateFolderPath = extractTemplateFolderPath(selectedTemplate.markdownFile);

            console.log('📄 Template loaded successfully');
            console.log('📁 Template folder path:', templateFolderPath);

            // Use genDoc2() validation pipeline (same as Test & Debug)
            console.log('🔄 Running template validation using genDoc2()...');
            const validationResult = await genDoc2(templateFolderPath, templateContent, null, {
                isAuthorMode: true,
                publicationEntryPath: selectedTemplate.markdownFile,
                selectedProfile: selectedProfile,
                validationMode: true,
                skipProcessing: false // We want full validation including content processing
            });

            console.log('📊 Validation result:', validationResult);

            return await handleValidationResult(validationResult, selectedTemplate);

        } catch (error) {
            console.error('❌ Template validation failed:', error);
            showValidationError(`Validation failed: ${error.message}`);
            return false;
        } finally {
            // Hide progress indicator
            const progressIndicator = document.getElementById('validationProgress');
            if (progressIndicator) {
                progressIndicator.style.display = 'none';
            }
        }
    }

    /**
     * Handle validation results and update UI accordingly
     */
    async function handleValidationResult(result, selectedTemplate) {
        if (result.success) {
            // Template is valid - enable packaging buttons
            console.log('✅ Template validation passed');
            await showValidationSuccess(selectedTemplate);
            enablePackagingButtons();
            updateValidationStatus('verified', 'Template verified');
            return true;
        } else {
            // Template has errors - show detailed error info and navigation
            console.log('❌ Template validation failed:', result);
            showValidationErrors(result, selectedTemplate);
            disablePackagingButtons();
            updateValidationStatus('not-verified', 'Validation failed');
            return false;
        }
    }

    /**
     * Display validation success message
     */
    async function showValidationSuccess(selectedTemplate) {
        const resultsContainer = document.getElementById('validation-results-container');
        if (!resultsContainer) return;

        const successDisplay = `
            <div class="alert alert-success validation-results" style="background-color: #d4edda; border: 1px solid #c3e6cb; padding: 15px; border-radius: 4px; margin: 10px 0;">
                <h4 style="color: #155724; margin-bottom: 15px;">✅ Template Validation Successful</h4>
                <p style="color: #155724; margin-bottom: 15px;">
                    Template <strong>${selectedTemplate.name}</strong> has been validated and is ready for packaging.
                </p>
                <div style="background: #f8f9fa; padding: 12px; border-radius: 4px; margin-top: 10px;">
                    <strong style="color: #155724;">✨ Validation Complete:</strong>
                    <ul style="margin: 5px 0; padding-left: 20px; color: #155724;">
                        <li>All template expressions are valid</li>
                        <li>All include files are accessible</li>
                        <li>Template processes successfully with test profile</li>
                        <li>Ready for submission to template library</li>
                    </ul>
                </div>
            </div>
        `;

        resultsContainer.innerHTML = successDisplay;

        // Refresh the template table to show updated validation badges
        await refreshTemplateValidationIndicators();
    }

    /**
     * Refresh template table to show updated validation indicators
     */
    async function refreshTemplateValidationIndicators() {
        try {
            // 🛡️ DEFENSIVE: Don't interfere with active conversion processes
            const workingAnimation = document.getElementById('working_animation');
            const isConverting = workingAnimation && workingAnimation.classList.contains('show');

            if (isConverting) {
                // Temporarily allowing updates during conversion for debugging
                // return;
            }

            console.log('🎯 Refreshing validation badges with targeted updates...');

            // Get all template rows currently in the table
            const templateRows = document.querySelectorAll('tr[data-pub-name]');
            let updatedCount = 0;

            templateRows.forEach(row => {
                const templateName = row.getAttribute('data-pub-name');
                if (templateName) {
                    const success = updateTemplateValidationBadge(templateName);
                    if (success) updatedCount++;

                    // Also update individual file badges for this template
                    const fileBadges = row.querySelectorAll('.file-validation-badge[data-file-path]');
                    fileBadges.forEach(badge => {
                        const filePath = badge.getAttribute('data-file-path');
                        if (filePath) {
                            // Check if file is included or primary template
                            const fileName = filePath.split('/').pop();
                            let isIncludedFile = false;
                            if (window.templateIncludedFiles && window.templateIncludedFiles.has(templateName)) {
                                isIncludedFile = window.templateIncludedFiles.get(templateName).has(fileName);
                            }
                            const isPrimaryTemplate = fileName === templateName + '.md' || fileName.includes(templateName);
                            updateFileValidationBadge(filePath, isIncludedFile || isPrimaryTemplate);
                        }
                    });
                }
            });

            updatePackagePublishTabState(); // Also update tab state
            console.log(`✅ Updated ${updatedCount} template validation badges with targeted updates`);
        } catch (error) {
            console.error('⚠️ Failed to refresh validation badges:', error);
            // Fallback to full table reload if targeted updates fail
            console.log('🔄 Falling back to full table reload...');
            await loadPublicationsForPublishing();
        }
    }

    /**
     * Display detailed validation errors with navigation to fix them
     */
    function showValidationErrors(result, selectedTemplate) {
        const resultsContainer = document.getElementById('validation-results-container');
        if (!resultsContainer) return;

        // Build detailed error display
        let errorItemsHtml = '';

        // Include errors
        if (result.includeErrors && result.includeErrors.length > 0) {
            result.includeErrors.forEach(err => {
                errorItemsHtml += `
                    <div class="error-item" style="margin: 10px 0; padding: 10px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 4px;">
                        <strong style="color: #856404;">📁 Include Error:</strong><br>
                        <span style="color: #856404;"><strong>File:</strong> ${err.filePath}</span><br>
                        <span style="color: #856404;"><strong>Error:</strong> ${err.error}</span>
                    </div>
                `;
            });
        }

        // Expression errors
        if (result.expressionErrors && result.expressionErrors.length > 0) {
            result.expressionErrors.forEach((err, index) => {
                errorItemsHtml += `
                    <div class="error-item" style="margin: 10px 0; padding: 10px; background: #f8d7da; border-left: 4px solid #dc3545; border-radius: 4px;">
                        <strong style="color: #721c24;">⚠️ Expression Error ${index + 1}:</strong><br>
                        <span style="color: #721c24;"><strong>Error:</strong> ${err.error}</span>
                        ${err.location ? `<br><span style="color: #721c24;"><strong>Location:</strong> ${err.location}</span>` : ''}
                        ${err.expression ? `<br><span style="color: #721c24;"><strong>Expression:</strong> <code>${err.expression}</code></span>` : ''}
                    </div>
                `;
            });
        }

        const errorDisplay = `
            <div class="alert alert-danger validation-results" style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 4px; margin: 10px 0;">
                <h4 style="color: #721c24; margin-bottom: 15px;">⚠️ Template Validation Failed</h4>
                <p style="color: #721c24; margin-bottom: 15px;">
                    Template <strong>${selectedTemplate.name}</strong> contains errors that must be fixed before packaging:
                </p>
                
                ${errorItemsHtml}
                
                <div style="margin-top: 20px; padding-top: 15px; border-top: 1px solid #f5c6cb;">
                    <button onclick="fixTemplateErrors('${selectedTemplate.markdownFile}', ${JSON.stringify(result.expressionErrors || [])})" 
                            class="dialog-button button-default" 
                            style="background: #007bff; color: white; border: 1px solid #007bff; padding: 8px 16px; border-radius: 4px; cursor: pointer;">
                        🔧 Fix in Template Editor
                    </button>
                    <button onclick="runValidationAgain()" 
                            class="dialog-button" 
                            style="margin-left: 10px; padding: 8px 16px; border-radius: 4px; cursor: pointer;">
                        🔄 Validate Again
                    </button>
                </div>
            </div>
        `;

        resultsContainer.innerHTML = errorDisplay;
    }

    /**
     * Display validation error message
     */
    function showValidationError(message) {
        const resultsContainer = document.getElementById('validation-results-container');
        if (!resultsContainer) return;

        const errorDisplay = `
            <div class="alert alert-warning validation-results" style="background-color: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 4px; margin: 10px 0;">
                <h4 style="color: #856404; margin-bottom: 10px;">⚠️ Validation Error</h4>
                <p style="color: #856404; margin: 0;">${message}</p>
            </div>
        `;

        resultsContainer.innerHTML = errorDisplay;
    }

    /**
     * Show instructions dialog after opening template editor
     */
    function showFixInstructionsDialog() {
        const dialogContent = `
            <div class="alert alert-info" style="background-color: #d1ecf1; border: 1px solid #bee5eb; padding: 15px; border-radius: 4px;">
                <h4 style="color: #0c5460; margin-bottom: 15px;">🔧 Template Editor Ready</h4>
                <p style="color: #0c5460; margin-bottom: 15px;">The problematic template has been loaded and Test & Debug opened to show errors.</p>
                <ol style="margin: 5px 0; padding-left: 20px; line-height: 1.6; color: #0c5460;">
                    <li><strong>Review the highlighted errors</strong> in Test & Debug</li>
                    <li><strong>Fix the template expressions</strong> as needed</li>
                    <li><strong>Use Test & Debug to verify fixes</strong> (re-run validation)</li>
                    <li><strong>Return to Package & Publish</strong> to re-validate template</li>
                </ol>
                <div style="background: #f8f9fa; padding: 10px; border-radius: 4px; margin-top: 15px;">
                    <strong style="color: #0c5460;">💡 Tip:</strong> Make sure to test your fixes with the same test profile you're using for Package & Publish validation.
                </div>
            </div>
        `;

        showDialog({
            title: 'Template Editor Opened',
            dialogMsg: dialogContent,
            buttons: [{
                text: 'Got it',
                onclick: 'closeDialog()'
            }]
        });
    }

    /**
     * Re-run validation (called from validation results)
     */
    async function runValidationAgain() {
        console.log('🔄 Re-running template validation...');

        // Clear previous results
        const resultsContainer = document.getElementById('validation-results-container');
        if (resultsContainer) {
            resultsContainer.innerHTML = '<div class="text-center"><strong>🔄 Validating template...</strong></div>';
        }

        // Run validation again
        await validateTemplateForPackaging();
    }

    /**
     * Get the last selected template from Test Publish
     */
    function getLastSelectedTemplateFromTestPublish() {
        // Get the current publication selection from Test Publish
        const lastSelection = getLastPublicationSelection();

        if (lastSelection && lastSelection.publicationName && lastSelection.selectedMdFile) {
            return {
                name: lastSelection.publicationName,
                markdownFile: lastSelection.selectedMdFile,
                format: lastSelection.formatKey || 'html'
            };
        }

        // Fallback: try to get from stored package info
        if (window.lastSelectedPublication) {
            return window.lastSelectedPublication;
        }

        return null;
    }

    /**
     * Enable packaging buttons after successful validation
     */
    function enablePackagingButtons() {
        // Enable any packaging-related buttons in the Package & Publish interface
        const packageButtons = document.querySelectorAll('.package-action-button');
        packageButtons.forEach(button => {
            button.disabled = false;
            button.classList.remove('disabled');
            button.style.cursor = 'pointer';
            button.style.opacity = '1';
        });

        console.log('✅ Packaging buttons enabled');
    }

    /**
     * Disable packaging buttons when validation fails
     */
    function disablePackagingButtons() {
        // Disable packaging-related buttons until validation passes
        const packageButtons = document.querySelectorAll('.package-action-button');
        packageButtons.forEach(button => {
            if (button.id !== 'validateTemplateButton') { // Don't disable the validate button itself
                button.disabled = true;
                button.classList.add('disabled');
                button.style.cursor = 'not-allowed';
                button.style.opacity = '0.6';
            }
        });

        console.log('🔒 Packaging buttons disabled until validation passes');
    }

    /**
     * Update validation status in Package & Publish interface
     */
    function updateValidationStatus(status, message) {
        const validationStatusIndicator = document.getElementById('validationStatusIndicator');
        if (!validationStatusIndicator) return;

        switch (status) {
            case 'verified':
                validationStatusIndicator.innerHTML = '✅ Template verified';
                validationStatusIndicator.style.color = '#28a745';
                break;
            case 'not-verified':
                validationStatusIndicator.innerHTML = '❌ Not validated';
                validationStatusIndicator.style.color = '#dc3545';
                break;
            default:
                validationStatusIndicator.innerHTML = message || 'Not validated';
                validationStatusIndicator.style.color = '#666';
        }
    }

    /**
     * Update the Package & Publish template selection display
     */
    function updatePackagePublishTemplateDisplay() {
        const selectedTemplate = getLastSelectedTemplateFromTestPublish();

        const templateNameDisplay = document.getElementById('templateNameDisplay');
        const templateFileDisplay = document.getElementById('templateFileDisplay');

        if (selectedTemplate && templateNameDisplay && templateFileDisplay) {
            templateNameDisplay.textContent = selectedTemplate.name;
            templateNameDisplay.style.color = '#007bff';

            templateFileDisplay.textContent = selectedTemplate.markdownFile;
            templateFileDisplay.style.color = '#6c757d';

            console.log('📦 Updated Package & Publish template display:', selectedTemplate);
        } else if (templateNameDisplay && templateFileDisplay) {
            templateNameDisplay.textContent = 'No template selected from Test Publish';
            templateNameDisplay.style.color = '#6c757d';

            templateFileDisplay.textContent = 'Complete a successful Test Publish to select a template';
            templateFileDisplay.style.color = '#6c757d';
        }

        // Reset validation status when template changes
        updateValidationStatus('not-verified', 'Not validated');
        disablePackagingButtons();

        // Force cursor styles on Package & Publish buttons
        setTimeout(() => {
            const validateButton = document.getElementById('validateTemplateButton');
            if (validateButton) {
                validateButton.style.cursor = 'pointer !important';
            }

            // Apply pointer cursor to all package action buttons
            const packageButtons = document.querySelectorAll('.package-action-button');
            packageButtons.forEach((button, index) => {
                if (button.id === 'validateTemplateButton') {
                    button.style.cursor = 'pointer !important';
                    button.style.setProperty('cursor', 'pointer', 'important');
                } else {
                    button.style.cursor = button.disabled ? 'not-allowed !important' : 'pointer !important';
                    button.style.setProperty('cursor', button.disabled ? 'not-allowed' : 'pointer', 'important');
                }
            });
        }, 100);
    } // Function to autofill Publication Properties form with user registration data
    async function autofillFromUserInfo() {
        try {
            // Get user info from database
            const formData = new FormData();
            formData.append('action', 'getUserInfo');

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();

            if (result.success && result.data) {
                // Extract values from database
                const authorName = `${result.data.name_first || ''} ${result.data.name_last || ''}`.trim();
                const authorPrefix = result.data.prefix || '';
                const authorSuffix = result.data.suffix || '';
                const authorPosition = result.data.position || '';
                const authorOrganization = result.data.organization || '';

                // Set form values
                setElementValue('yamlAuthor', authorName);
                setElementValue('yamlAuthorPrefix', authorPrefix);
                setElementValue('yamlAuthorSuffix', authorSuffix);
                setElementValue('yamlAuthorPosition', authorPosition);
                setElementValue('yamlAuthorOrganization', authorOrganization);

                // Update author preview
                updateAuthorPreview();

                // Save the autofilled values to YAML file
                const propsContainer = document.getElementById('yamlEditorControlsContainer');
                const errMsgEl = document.getElementById('publish_pubGenErrMsg');
                if (propsContainer && propsContainer.classList.contains('yaml-form-visible')) {
                    await saveYamlChanges(propsContainer, fields.assn_ID.value, errMsgEl);
                }

                // Provide visual feedback
                const button = document.getElementById('autofillButton');
                if (button) {
                    button.style.backgroundColor = '#4CAF50';
                    button.style.color = 'white';
                    setTimeout(() => {
                        button.style.backgroundColor = '';
                        button.style.color = '';
                    }, 1000);
                }

            } else {
                throw new Error(result.message || 'Failed to retrieve user info from database');
            }

        } catch (error) {
            console.error('Error in autofillFromUserInfo:', error);

            // Fallback: try to use fields object if available
            if (typeof fields !== 'undefined' && fields.name_first && fields.name_last) {
                const authorName = `${fields.name_first.value || ''} ${fields.name_last.value || ''}`.trim();
                setElementValue('yamlAuthor', authorName);
                updateAuthorPreview();
            } else {
                alert('Unable to autofill: ' + error.message);
            }
        }
    }

    // Function to update author preview
    /**
     * Build author display string from individual components
     * Shared function to ensure consistent formatting across all contexts
     * 
     * @param {string} prefix - Author prefix (e.g., "Mr.", "Dr.")
     * @param {string} author - Author full name
     * @param {string} suffix - Author credentials/suffix (e.g., "CPA", "PhD")
     * @param {string} position - Author position/title
     * @param {string} organization - Author organization
     * @return {string} Formatted author display string
     */
    function buildAuthorDisplayString(prefix, author, suffix, position, organization) {
        let preview = '';
        if (prefix) preview += prefix + ' ';
        if (author) preview += author;
        if (suffix) preview += (author ? ', ' : '') + suffix;
        if (position) preview += (author || suffix ? ', ' : '') + position;
        if (organization) preview += (author || suffix || position ? ', ' : '') + organization;
        return preview.trim();
    }

    /**
     * Update author preview for main publish page
     */
    function updateAuthorPreview() {
        const prefix = getElementValue('yamlAuthorPrefix').trim();
        const author = getElementValue('yamlAuthor').trim();
        const suffix = getElementValue('yamlAuthorSuffix').trim();
        const position = getElementValue('yamlAuthorPosition').trim();
        const organization = getElementValue('yamlAuthorOrganization').trim();

        const preview = buildAuthorDisplayString(prefix, author, suffix, position, organization);
        setElementValue('yamlAuthorPreview', preview);
    }

    async function handlePublishClick() {
        const publishButton = document.getElementById('publish_docs_button');
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');

        // Clear any previous status messages
        if (errMsgEl) {
            errMsgEl.innerHTML = '';
        }

        // In the new template row approach, direct users to use individual template buttons
        const publicationRows = document.querySelectorAll('#publish_publications_table tr[data-pub-name]');

        if (publicationRows.length === 0) {
            if (errMsgEl) {
                errMsgEl.innerHTML = 'No publications available to publish.';
            }
            return;
        }

        const currentMode = getCurrentModeForStorage();
        const buttonText = currentMode === 'author' ? 'Test Publish' : 'Publish';

        if (errMsgEl) {
            errMsgEl.innerHTML = `Please use the individual "${buttonText}" buttons for each template in the table above to publish specific documents.`;
        }

        // Optionally scroll to the publications table
        const publicationsTable = document.getElementById('publish_publications_table');
        if (publicationsTable) {
            publicationsTable.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }
    }

    function showWorkingAnimation(text = 'Publishing...') {
        const workingDiv = document.getElementById('working_animation');
        const workingText = document.getElementById('working_text');

        // Clear any previous status messages when starting animation
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        if (errMsgEl) {
            errMsgEl.innerHTML = '';
        }

        if (workingDiv && workingText) {
            workingText.textContent = text;
            workingDiv.classList.add('show');
        }

        // Scroll to the conversion status area so user can see the animation and status messages
        const statusAnchor = document.getElementById('conversion-status-anchor');
        if (statusAnchor) {
            setTimeout(() => {
                statusAnchor.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center' // Center the anchor in the viewport for better visibility
                });
            }, 100); // Small delay to ensure animation is visible before scrolling
        }
    }

    function hideWorkingAnimation() {
        const workingDiv = document.getElementById('working_animation');
        const workingText = document.getElementById('working_text');
        if (workingDiv) {
            workingDiv.classList.remove('show');
        }
        if (workingText) {
            workingText.textContent = ""; // Clear the text content
            workingText.classList.remove('show');
        }
    }

    // Check if converted file exists for download


    // Update download button state


    async function onPublishTabActivated() {
        try {
            if (isCurrentlyInAuthorMode()) await ensureAuthorProfileReady();
        } catch (error) {
            console.error('Cannot initialize Publish profile:', error);
            const errorArea = document.getElementById('publish_pubGenErrMsg');
            if (errorArea) errorArea.textContent = 'Cannot load test profile: ' + error.message;
            throw error;
        }
        if (HOAAuthorPublication.consumeReturn()) {
            HOAAuthorPublication.refreshStatuses();
            return;
        }
        console.log("Publish tab activated. Loading publications.");
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        if (typeof fields !== 'undefined' && fields.assn_ID && fields.assn_ID.value) {
            return loadPublicationsForPublishing().then(() => {
                // Initialize tooltips after publications are loaded
                initializeFormTooltips();

                // Force initial visibility update
                updateConditionalFieldsVisibility();

                // Update Package & Publish template display
                updatePackagePublishTemplateDisplay();
            });
        } else {
            const message = 'Select and load a profile before opening Publish.';
            if (errMsgEl) errMsgEl.textContent = message;
            throw new Error(message);
        }
    }

    /**
     * Download a file securely through the session-authenticated file system
     * Prevents authentication dialogs by using POST-based file serving
     */
    async function downloadFileSecurely(filePath, fileName) {
        try {
            logCoverDebug('secure download initiated', {
                filePath,
                fileName
            });

            let normalizedPath = filePath || '';
            try {
                const u = new URL(filePath, window.location.origin);
                const qPath = u.searchParams.get('path');
                if (qPath) {
                    normalizedPath = decodeURIComponent(qPath);
                } else {
                    normalizedPath = decodeURIComponent(u.pathname || filePath);
                }
            } catch (_e) {
                normalizedPath = filePath || '';
            }

            if (/file_functions\.php\?action=getFile/i.test(filePath || '')) {
                const response = await hoaFetch(filePath, {
                    method: 'GET',
                    credentials: 'same-origin'
                });
                const contentType = (response.headers.get('content-type') || '').toLowerCase();
                const blob = await response.blob();
                if (response.ok && !((contentType.includes('text/plain') || contentType.includes('text/html') || contentType.includes('application/json')) && blob.size < 256)) {
                    const downloadUrl = URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = downloadUrl;
                    link.download = fileName;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    URL.revokeObjectURL(downloadUrl);
                    logCoverDebug('secure file_utils download completed', {
                        fileName,
                        size: blob.size
                    });
                    return;
                }
                const errorText = await blob.text().catch(() => 'Download failed');
                console.warn('file_utils getFile download failed, falling back to mode-specific download', {
                    status: response.status,
                    contentType,
                    size: blob.size,
                    errorText: (errorText || '').slice(0, 200)
                });
            }

            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            if (currentMode === 'author' && authorId) {
                // Author mode: use session-authenticated download through downloadAuthorFile action

                // If filePath is already relative (doesn't start with '/'), use it directly
                // Otherwise extract the relative path from the full path
                let relativePath = normalizedPath;
                if (relativePath.startsWith('/')) {
                    // Full path - extract relative part
                    if (relativePath.includes('/templates/')) {
                        relativePath = relativePath.split('/templates/')[1];
                    } else if (relativePath.startsWith('/docs_factory/authorfiles/')) {
                        // Remove the author-specific part and get just the template path
                        const pathParts = relativePath.split('/');
                        const templatesIndex = pathParts.indexOf('templates');
                        if (templatesIndex !== -1 && templatesIndex < pathParts.length - 1) {
                            relativePath = pathParts.slice(templatesIndex + 1).join('/');
                        }
                    }
                } else if (/^authorfiles\//i.test(relativePath)) {
                    relativePath = relativePath.replace(/^authorfiles\/[^/]+\/templates\//i, '');
                }
                // If filePath doesn't start with '/', it's already relative - use as-is

                const fileUrl = '/docs_factory/utilities/file_functions.php';
                const formData = new FormData();
                formData.append('action', 'downloadAuthorFile');
                formData.append('pathFile', relativePath);

                logCoverDebug('author download parameters', {
                    action: 'downloadAuthorFile',
                    pathFile: relativePath,
                    author_id: authorId,
                    originalFilePath: filePath,
                    normalizedPath
                });

                const response = await hoaFetch(fileUrl, {
                    method: 'POST',
                    body: formData
                });

                if (response.ok) {
                    const blob = await response.blob();
                    const downloadUrl = URL.createObjectURL(blob);

                    // Create temporary download link
                    const downloadLink = document.createElement('a');
                    downloadLink.href = downloadUrl;
                    downloadLink.download = fileName;
                    document.body.appendChild(downloadLink);
                    downloadLink.click();
                    document.body.removeChild(downloadLink);

                    // Clean up blob URL
                    URL.revokeObjectURL(downloadUrl);

                    logCoverDebug('secure author download completed', {
                        fileName
                    });
                } else {
                    const errorText = await response.text();
                    throw new Error(`HTTP ${response.status}: ${errorText}`);
                }
            } else {
                // Normal mode: use secure download through file_functions.php
                logCoverDebug('using secure download for normal mode', {
                    filePath,
                    normalizedPath
                });

                const assnID = fields.assn_ID.value;
                // Normalize to a relative path under documents/{assn} for backend expectations
                let relativePath = normalizedPath || '';
                const normalPrefix = `/docs_factory/userfiles/${assnID}/documents/`;
                if (relativePath.startsWith(normalPrefix)) {
                    relativePath = relativePath.substring(normalPrefix.length);
                } else if (relativePath.startsWith('/')) {
                    relativePath = relativePath.replace(/^\/docs_factory\/userfiles\/[^/]+\/(?:documents\/)?/, '');
                    relativePath = relativePath.replace(/^\/+/, '');
                } else if (/^userfiles\//i.test(relativePath)) {
                    relativePath = relativePath.replace(/^userfiles\/[^/]+\/(?:documents\/)?/i, '');
                }

                const formData = new FormData();
                formData.append('action', 'downloadFile');
                formData.append('assn_ID', assnID);
                // file_functions.php expects 'pathFile' for downloadFile action
                formData.append('pathFile', relativePath);

                const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    body: formData
                });

                if (response.ok) {
                    const blob = await response.blob();
                    const downloadUrl = URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = downloadUrl;
                    link.download = fileName;
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);

                    // Clean up blob URL
                    URL.revokeObjectURL(downloadUrl);

                    logCoverDebug('secure download completed', {
                        fileName
                    });
                } else {
                    const errorText = await response.text();
                    throw new Error(`HTTP ${response.status}: ${errorText}`);
                }
            }
        } catch (error) {
            console.error('❌ Error in secure download:', error);
            throw error; // Re-throw for higher-level error handling
        }
    }

    const ACCENT_DEFAULT = '#5cac34'; // matches R_header.yaml / makeup.lua / eisvogel.latex system default
    const ACCENT_LEVEL_CONFIG = {
        darkest: {
            s: <?php echo $accent_darker_saturation ?? 0.7; ?>,
            v: <?php echo $accent_darkest_brightness ?? 0.30; ?>
        },
        darker: {
            s: <?php echo $accent_darker_saturation ?? 0.7; ?>,
            v: <?php echo $accent_darker_brightness ?? 0.50; ?>
        },
        dark: {
            s: <?php echo $accent_dark_saturation ?? 0.7; ?>,
            v: <?php echo $accent_dark_brightness ?? 0.50; ?>
        },
        medium: {
            s: <?php echo $accent_medium_saturation ?? 0.7; ?>,
            v: <?php echo $accent_medium_brightness ?? 0.70; ?>
        },
        light: {
            s: <?php echo $accent_light_saturation ?? 0.7; ?>,
            v: <?php echo $accent_light_brightness ?? 0.80; ?>
        },
        lighter: {
            s: <?php echo $accent_lighter_saturation ?? 0.7; ?>,
            v: <?php echo $accent_lighter_brightness ?? 0.80; ?>
        },
        lightest: {
            s: <?php echo $accent_lightest_saturation ?? 0.1; ?>,
            v: <?php echo $accent_lightest_brightness ?? 1.00; ?>
        }
    };

    // Store the original YAML data when modal opens
    let originalYamlDataForModal = null; // Extracted fields for form
    let fullYamlObjectForModal = null; // Complete YAML structure from file

    /**
     * Load the complete YAML object from file (preserves all fields)
     */
    async function loadFullYamlObject(assn_ID, publicationName, specificSelectedFileRelativePath = '') {
        try {
            const yamlPathToFetch = specificSelectedFileRelativePath ?
                resolveYamlPathForMarkdown(specificSelectedFileRelativePath) :
                getSelectedYamlPathForTemplate(publicationName);

            const formData = new FormData();
            formData.append('assn_ID', assn_ID);
            formData.append('action', 'getYamlData');
            formData.append('yamlFileRelativePath', yamlPathToFetch);

            // Pass metadata for template creation
            const currentRow = document.querySelector(`#publish_publications_table tbody tr[data-pub-name="${publicationName}"]`);
            formData.append('publicationTitle', currentRow?.dataset.pubTitle || publicationName);
            formData.append('publicationSubtitle', currentRow?.dataset.pubSubtitle || '');
            formData.append('publicationAuthor', currentRow?.dataset.pubAuthor || '');

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            const result = await response.json();
            if (result.success && (result.yamlObject || result.yaml_content || result.data)) {
                let yamlObj = result.yamlObject;

                if (!yamlObj && (result.yaml_content || result.data)) {
                    const yamlContent = result.yaml_content || result.data;
                    const cleanYaml = yamlContent.replace(/^---\s*[\r\n]+|[\r\n]+---\s*$/g, '').trim();
                    yamlObj = jsyaml.load(cleanYaml);
                }

                const obj = yamlObj || {};
                // Track last saved cover (preferring output_svg, then cover_template)
                if (obj.cover && obj.cover.output_svg) {
                    publicationCoverEditor.savedTemplate = obj.cover.output_svg;
                } else if (obj.cover_template) {
                    publicationCoverEditor.savedTemplate = obj.cover_template;
                }
                return obj;
            }
            return {};
        } catch (error) {
            console.error('Error loading full YAML object:', error);
            return {};
        }
    }

    /**
     * Open publication info modal for a specific template
     */
    // Back saves write new cover-back-<uuid> files that the publication uses only once its YAML records them. When the
    // Publication Properties dialog closes (Save, Cancel, or close button), the server removes the sets its YAML does
    // not use, so abandoned and superseded back saves never accumulate.
    function pruneCoverBacksWhenDialogCloses(dialog, assnId, selectedMdFile) {
        const parent = dialog?.parentNode;
        if (!parent || typeof MutationObserver !== 'function') return;
        const yamlPath = resolveYamlPathForMarkdown(selectedMdFile);
        const observer = new MutationObserver(() => {
            if (dialog.isConnected) return;
            observer.disconnect();
            const form = new FormData();
            form.append('action', 'pruneCoverBacks');
            form.append('assn_ID', assnId);
            form.append('yamlFileRelativePath', yamlPath);
            appendExplicitModeFlags(form);
            hoaFetch("<?php echo $url_path_file_utils; ?>", {
                    method: 'POST',
                    body: form,
                    credentials: 'same-origin'
                })
                .catch(error => console.warn('Cover-back cleanup request failed:', error));
        });
        observer.observe(parent, {
            childList: true
        });
    }

    async function resolvePublicationAiEnhancementAllowed(yamlData, selectedMdFile) {
        if (yamlData.allow_ai_enhancement !== undefined && yamlData.allow_ai_enhancement !== null) {
            if (typeof yamlData.allow_ai_enhancement !== 'boolean') {
                throw new Error('AI Enhancement must be checked or unchecked.');
            }
            return yamlData.allow_ai_enhancement;
        }
        if (yamlData.cover_enabled === false || !(yamlData.cover_output_svg || yamlData.cover_template)) return true;
        const content = await loadTemplateContent(selectedMdFile);
        if (typeof content !== 'string') throw new Error('Cannot read publication content to determine the AI enhancement default.');
        return yamlData.customized === false || !markdownBodyIsEmpty(content);
    }

    function highlightPublicationRow(templateName) {
        document.querySelectorAll('#publish_publications_table tr[data-pub-name]').forEach(row => {
            const active = row.dataset.pubName === templateName;
            row.classList.toggle('publication-properties-active', active);
        });
    }

    async function openPublicationInfoModal(templateName, rootMdFile) {
        console.log(`📝 Opening publication info modal for: ${templateName}/${rootMdFile}`);

        // Reset cover download refresh guard for this modal session
        updateCoverDownloadButtons._refreshedOnce = false;
        updateCoverDownloadButtons._refreshing = false;

        // Set the template as selected so the YAML form can load its data
        const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
        if (!templateRow) {
            console.error('Template row not found:', templateName);
            alert('Publication not found in Publish. Refresh the publication list and try again.');
            return false;
        }

        const selectedMdFile = `${templateName}/${rootMdFile}`;
        // Get association ID for form loading
        const assn_ID = fields.assn_ID.value;

        try {
            const variant = Array.from(templateRow.querySelectorAll('.publish-variant-radio'))
                .find(radio => radio.dataset.fullEntryPath === selectedMdFile);
            if (variant) {
                await selectPublicationVariant(variant);
            } else {
                templateRow.dataset.selectedMdFile = selectedMdFile;
            }
            const formatSelect = templateRow.querySelector('.publish-format-select');
            const selectedFormat = formatSelect ? formatSelect.value : 'html';
            savePublicationSelection(templateName, selectedMdFile, selectedFormat);

            publicationCoverEditor.reset();
            publicationCoverBackEditor.dispose();

            // Load existing YAML data for this template
            let yamlData = await loadYamlData(assn_ID, templateName, selectedMdFile);
            yamlData.allow_ai_enhancement = await resolvePublicationAiEnhancementAllowed(yamlData, selectedMdFile);
            if (getCurrentModeForStorage() !== 'author' && yamlData.cover_enabled !== false &&
                (yamlData.cover_output_svg || yamlData.cover_template)) {
                const content = await loadTemplateContent(selectedMdFile);
                if (typeof content !== 'string') throw new Error('Cannot read publication content to determine whether it contains only covers.');
                yamlData.coverOnly = markdownBodyIsEmpty(content);
            }
            yamlData = await ensurePublicationPropertiesAuthorDefaults(yamlData);

            // Store extracted fields for form population
            originalYamlDataForModal = yamlData;

            // Also load and store the complete YAML object for saving
            fullYamlObjectForModal = await loadFullYamlObject(assn_ID, templateName, selectedMdFile);
            HOACoverPages.readBack(fullYamlObjectForModal);
            if (fullYamlObjectForModal && fullYamlObjectForModal.cover_template) {
                publicationCoverEditor.savedTemplate = fullYamlObjectForModal.cover_template;
            }

            if (getCurrentModeForStorage() === 'author') {
                const manifestResult = await getManifestVariantsForTemplate(assn_ID, templateName);
                if (!manifestResult?.success) {
                    throw new Error('Could not load template classification. Please reopen Publication Properties.');
                }
                const publication = manifestResult.publications?.find(pub => pub.entry_file === rootMdFile);
                if (manifestResult.hasManifest && !publication) {
                    throw new Error('Selected publication was not found in _publications.json.');
                }
                yamlData.specialPublication = {
                    enabled: publication?.type === 'companion',
                    internal: publication?.type === 'internal',
                    label: publication?.special_label || '',
                    description: publication?.special_description || ''
                };
            }

            window._publicationModalContext = {
                templateName,
                selectedMdFile,
            };

            // Create the modal content with the Publication Properties form
            const modalContent = createPublicationPropertiesModalContent(templateName, selectedFormat, yamlData, selectedMdFile);

            // Show the modal dialog using the shared dialog system
            if (typeof showDialog === 'function') {
                showDialog({
                    title: `📝 Publication Properties - ${templateName.replace(/_/g, ' ')}`,
                    dialogMsg: modalContent,
                    modal: true,
                    width: '90vw',
                    height: 'calc(100vh - 10px)',
                    buttons: [{
                            text: 'Cancel',
                            class: 'btn btn-primary btn-md',
                            onclick: 'closeDialog()'
                        },
                        {
                            text: 'Save Publication Properties',
                            class: 'dialog-button button-default',
                            onclick: 'savePublicationPropertiesModal()'
                        }
                    ]
                });

                // Prevent Enter/Return from closing the modal; users must click Save explicitly
                const dlgEl = document.getElementById('modal_dialog');
                if (dlgEl) {
                    const body = dlgEl.querySelector('.modal-body');
                    const footerSave = dlgEl.querySelector('.modal-footer .button-default');
                    const loadingNotice = document.createElement('span');
                    loadingNotice.style.cssText = 'display:flex; align-items:center; gap:8px; flex-wrap:wrap;';
                    loadingNotice.innerHTML = '<img src="<?php echo $url_path_kit_images; ?>processing.gif" alt="" width="24" height="24"><span>Loading publication properties and cover designs...</span>';
                    loadingNotice.setAttribute('role', 'status');
                    dlgEl.querySelector('.modal-header').appendChild(loadingNotice);
                    body.inert = true;
                    if (footerSave) footerSave.disabled = true;
                    publicationCoverEditor.initializingCover = true;
                    const returnButton = document.createElement('button');
                    returnButton.type = 'button';
                    returnButton.id = 'publicationPropertiesReturn';
                    returnButton.className = 'btn btn-link mb-3';
                    returnButton.style.padding = '10px 0 0 5px';
                    returnButton.textContent = '\u2190 Return';
                    returnButton.title = 'Return without saving Publication Properties';
                    returnButton.addEventListener('click', event => closeDialog(event));
                    body.insertBefore(returnButton, body.firstChild);
                    publicationCoverEditor.bind(dlgEl);
                    pruneCoverBacksWhenDialogCloses(dlgEl, assn_ID, selectedMdFile);
                    publicationCoverEditor.listen(dlgEl, 'keydown', (evt) => {
                        if (evt.key !== 'Enter' || evt.target.id === 'modal_specialDescription') return;
                        // Cover text boxes (front and back) accept Return as a manual line break.
                        const isCoverText = evt.target.id === 'coverInputText' || evt.target.dataset?.coverControl === 'coverInputText';
                        if (!isCoverText) evt.preventDefault();
                        evt.stopPropagation();
                        // Return applies a typed hex color; preventing the default would otherwise skip the change event.
                        if (evt.target.id === 'coverInputColorHex' || evt.target.dataset?.coverControl === 'coverInputColorHex') {
                            HOACoverEditor.forElement(evt.target).actions.handleCoverHexInputChange(evt.target);
                        }
                        if (evt.target.id === 'modal_accentColorHex') applyAccentHexInput(evt.target);
                    }, true);
                }

                // Update cover text when dialog fields change; a changed cover needs saving again.
                const textFields = ['modal_yamlTitle', 'modal_yamlSubtitle', 'modal_yamlFirm', 'modal_yamlDate', 'modal_yamlDescription',
                    'modal_yamlAuthor', 'modal_yamlAuthorPosition', 'modal_yamlAuthorPrefix',
                    'modal_yamlAuthorSuffix', 'modal_yamlAuthorOrganization'
                ];
                const coverTexts = editor => JSON.stringify((editor.state.elements || []).map(el => [el.text, el.resolvedGroupSvg]));
                textFields.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) {
                        el.addEventListener('input', async () => {
                            if (id.startsWith('modal_yamlAuthor')) updateAuthorPreview();
                            for (const editor of [publicationCoverEditor, publicationCoverBackEditor]) {
                                if (!editor.state.background) continue;
                                const before = coverTexts(editor);
                                await editor.actions.applyCoverTextFromDialog();
                                if (coverTexts(editor) !== before) editor.state.dirty = true;
                                editor.actions.renderCoverOverlay(editor.state.background);
                            }
                            refreshCatalogSyncBadgeFromForm();
                        });
                    }
                });

                // Explicit palette instructions remain adaptive at every template storage level.
                const accentInput = document.getElementById('modal_accentColor');
                if (accentInput) {
                    accentInput.addEventListener('input', () => {
                        renderCoverColorSwatches();
                        publicationCoverBackEditor.actions.renderCoverColorSwatches();
                        for (const editor of [publicationCoverEditor, publicationCoverBackEditor]) {
                            if (editor.state.background) editor.state.dirty = true;
                        }
                    });
                }

                renderCoverColorSwatches();

                // Initialize form elements after modal is shown
                setTimeout(async () => {
                    if (publicationCoverEditor.root !== dlgEl || !dlgEl.isConnected) return;
                    let loaded = false;
                    try {
                        await initializePublicationPropertiesForm(yamlData);
                        if (publicationCoverEditor.root !== dlgEl || !dlgEl.isConnected) return;
                        await initializeCoverBackEditor();
                        if (publicationCoverEditor.root !== dlgEl || !dlgEl.isConnected) return;
                        await saveInitialPublicationCover();
                        if (publicationCoverEditor.root !== dlgEl || !dlgEl.isConnected) return;
                        attachCoverUndoListeners();
                        refreshCatalogSyncBadgeFromForm();
                        setTimeout(() => updateAccentSwatches(false), 600);
                        loaded = true;
                    } catch (error) {
                        console.error('Publication properties initialization failed:', error);
                        if (dlgEl.isConnected) {
                            showAlert({
                                title: 'Publication Properties',
                                message: 'Could not load the cover designs. Close and reopen Publication Properties to try again.',
                                type: 'danger'
                            });
                        }
                    } finally {
                        if (dlgEl.isConnected && publicationCoverEditor.root === dlgEl) {
                            publicationCoverEditor.initializingCover = false;
                            if (loaded) {
                                dlgEl.querySelector('.modal-body').inert = false;
                                const footerSave = dlgEl.querySelector('.modal-footer .button-default');
                                if (footerSave) footerSave.disabled = false;
                                dlgEl.querySelector('.modal-header [role="status"]')?.remove();
                                updateCoverSaveButton(publicationCoverEditor);
                            } else {
                                dlgEl.querySelector('.modal-header [role="status"]').textContent = 'Loading failed. Close and reopen Publication Properties to try again.';
                            }
                        }
                    }
                }, 100);

                console.log(`✅ Publication properties modal opened for template: ${templateName}`);
                highlightPublicationRow(templateName);
                return true;
            } else {
                console.error('showDialog function not available');
                alert('Dialog system not available. Please try again.');
                return false;
            }
        } catch (error) {
            console.error('Error opening publication properties modal:', error);
            alert(`Error opening publication form: ${error.message}`);
            return false;
        }
    }

    /**
     * Save all changes from publication properties modal
     */
    // The status line shown beside the spinner while Publication Properties are saved; ignored when no save is showing.
    function setPublicationSaveStatus(text) {
        const status = document.getElementById('publicationSaveStatus');
        if (status) status.textContent = text;
    }

    async function runPublicationSaveCheck(message, operation) {
        const controller = new AbortController();
        let timer;
        try {
            return await Promise.race([
                operation(controller.signal),
                new Promise((_, reject) => {
                    timer = setTimeout(() => {
                        reject(new Error(message + ' timed out. Please try again.'));
                        controller.abort();
                    }, 30000);
                })
            ]);
        } finally {
            clearTimeout(timer);
        }
    }

    function requestPublicationCoverSaveChoice(existingBase) {
        return new Promise(resolve => {
            window._coverSaveChoice = null;
            showDialog({
                title: '💾 Save Cover',
                dialogMsg: `
                    <div style="padding:10px 0;">
                        <p style="margin-bottom:14px;">The cover has been modified. How would you like to save it?</p>
                        <p style="font-size:0.85em; color:#555; margin-bottom:6px;">Current file: <strong>${escapeHtml(existingBase)}</strong></p>
                    </div>`,
                modal: true,
                width: 'min(640px, 95vw)',
                onClose: () => {
                    const choice = window._coverSaveChoice || 'cancel';
                    delete window._coverSaveChoice;
                    resolve(choice);
                },
                buttons: [{
                        text: 'Cancel — don\'t save cover',
                        class: 'btn btn-light btn-sm',
                        onclick: `window._coverSaveChoice='cancel'; closeDialog();`
                    },
                    {
                        text: 'Save as new copy',
                        class: 'dialog-button btn-sm',
                        onclick: `window._coverSaveChoice='new'; closeDialog();`
                    },
                    {
                        text: 'Overwrite existing',
                        class: 'dialog-button button-default btn-sm',
                        onclick: `window._coverSaveChoice='overwrite'; closeDialog();`
                    }
                ]
            });
        });
    }

    // Saving can take a while (the back cover may be regenerated). Show progress, and accept no other click or Escape
    // until it finishes: overlapping saves would each export the back and could record a mix of them.
    async function savePublicationPropertiesModal() {
        if (savePublicationPropertiesModal.inFlight) return;
        const dialog = document.getElementById('modal_dialog');
        const saveButton = dialog?.querySelector('button[onclick*="savePublicationPropertiesModal"]');
        const footer = saveButton?.parentElement || null;
        const controls = dialog ? Array.from(dialog.querySelectorAll('.modal-footer button, .modal-header button, .modal-header .close, #publicationPropertiesReturn'))
            .filter(control => !control.disabled) : [];
        const spinner = document.createElement('img');
        spinner.src = '<?php echo $url_path_kit_images; ?>processing.gif';
        spinner.alt = 'Saving';
        spinner.style.cssText = 'width:27px; height:27px; margin-right:8px; vertical-align:middle;';
        const status = document.createElement('span');
        status.id = 'publicationSaveStatus';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        status.style.cssText = 'font-size:0.85em; color:#555; margin-right:8px; vertical-align:middle;';
        status.textContent = 'Checking publication properties…';
        const blockEscape = event => {
            if (event.key !== 'Escape') return;
            event.preventDefault();
            event.stopImmediatePropagation();
        };
        savePublicationPropertiesModal.inFlight = true;
        controls.forEach(control => {
            control.disabled = true;
        });
        if (footer && saveButton) {
            footer.insertBefore(status, saveButton);
            footer.insertBefore(spinner, saveButton);
        }
        document.addEventListener('keydown', blockEscape, true);
        try {
            await savePublicationPropertiesNow();
        } finally {
            savePublicationPropertiesModal.inFlight = false;
            document.removeEventListener('keydown', blockEscape, true);
            status.remove();
            spinner.remove();
            // After a failed save the dialog stays open for corrections.
            controls.forEach(control => {
                control.disabled = false;
            });
            document.getElementById('modal_availableDownloads')?.onDeliveryChanged?.();
        }
    }

    async function savePublicationPropertiesNow() {
        console.log('💾 Saving all publication properties...');

        // Get association ID (same as used in openPublicationInfoModal)
        const assn_ID = fields.assn_ID.value;

        // Get the current publication selection
        const modalContext = window._publicationModalContext;
        const lastSelection = modalContext ? {
            ...getLastPublicationSelection(),
            publicationName: modalContext.templateName,
            selectedMdFile: modalContext.selectedMdFile
        } : getLastPublicationSelection();
        if (!lastSelection || !lastSelection.publicationName) {
            console.log('⚠️ No publication selected, closing without save');
            closeDialog();
            return;
        }

        try {
            // Use the full YAML object stored when modal opened (preserves all fields)
            if (!fullYamlObjectForModal || Object.keys(fullYamlObjectForModal).length === 0) {
                throw new Error('No YAML data available - modal may not have loaded correctly');
            }

            const authorProperties = getCurrentModeForStorage() === 'author';
            if (authorProperties && getCheckboxValue('modal_prePublished')) {
                const downloads = document.getElementById('modal_availableDownloads');
                if (downloads?.downloadImportPending) {
                    throw new Error('Wait for the download files to finish copying before saving Publication Properties.');
                }
                if (downloads?.downloadRequest) {
                    const result = await runPublicationSaveCheck('Checking publication downloads',
                        signal => downloads.downloadRequest('status', '', signal));
                    downloads.applyDownloadStatus(result);
                }
            }
            // Deep clone to avoid modifying the original
            const yamlData = JSON.parse(JSON.stringify(fullYamlObjectForModal));
            const templateSettingsSave = authorProperties ?
                HOATemplateSettingsPreview.collect(document.getElementById('modal_templateSettingsPreview'), yamlData) :
                null;
            if (authorProperties) {
                yamlData.customized = !getCheckboxValue('modal_prePublished');
                yamlData.customize = getCheckboxValue('modal_customize');
                yamlData.allow_ai_enhancement = getCheckboxValue('modal_allowAiEnhancement');
            }
            const formatControls = document.querySelectorAll('[data-publication-available-format]');
            if (authorProperties && formatControls.length && yamlData.customized === false) {
                yamlData.available_formats = getPublicationAvailableFormats({
                    available_formats: Array.from(formatControls).filter(input => input.checked)
                        .map(input => input.value)
                });
            }
            HOACoverPages.saveBack(yamlData, publicationCoverBackEditor,
                getCheckboxValue('modal_coverBackEnabled'));

            const specialCheckbox = document.getElementById('modal_specialTemplate');
            const specialSettings = authorProperties && specialCheckbox ? {
                enabled: specialCheckbox.checked,
                label: getElementValue('modal_specialLabel').trim(),
                description: getElementValue('modal_specialDescription').trim()
            } : null;

            const coverEnabled = getCheckboxValue('modal_coverEnabled');

            // Update all fields from the form
            if (authorProperties) {
                yamlData.title = getElementValue('modal_yamlTitle').trim();
                yamlData.subtitle = getElementValue('modal_yamlSubtitle').trim();
                yamlData.firm = getElementValue('modal_yamlFirm').trim();
                yamlData.description = getElementValue('modal_yamlDescription').trim();
                yamlData.author = getElementValue('modal_yamlAuthor').trim();
                yamlData.author_prefix = getElementValue('modal_yamlAuthorPrefix').trim();
                yamlData.author_suffix = getElementValue('modal_yamlAuthorSuffix').trim();
                yamlData.author_position = getElementValue('modal_yamlAuthorPosition').trim();
                yamlData.author_organization = getElementValue('modal_yamlAuthorOrganization').trim();
                yamlData.author_byline = getElementValue('modal_yamlAuthorPreview').trim(); // Computed author display
                yamlData.author_omit_byline_permission = getCheckboxValue('modal_authorOmitBylinePermission');
                yamlData.byline = yamlData.author_byline;
            }
            yamlData.cover_enabled = coverEnabled;
            yamlData.date = getElementValue('modal_yamlDate').trim();
            yamlData.accent_color = getElementValue('modal_accentColor').trim();
            yamlData.accent_palette = buildAccentPalette(yamlData.accent_color || ACCENT_DEFAULT);

            savePublicationTocSetting(yamlData, getCheckboxValue('modal_yamlToc'));
            yamlData.toc_separate = getCheckboxValue('modal_yamlTocSeparate');
            yamlData.toc_depth = parseInt(getElementValue('modal_yamlTocLevels', '3'), 10) || 3;
            yamlData.toc_float = getCheckboxValue('modal_yamlTocFloat');
            yamlData.index = {
                enabled: getCheckboxValue('modal_yamlIndexEnabled'),
                columns: parseInt(getElementValue('modal_yamlIndexColumns', '2'), 10) || 2,
                headings: getCheckboxValue('modal_yamlIndexHeadings'),
                heading_style: (yamlData.index && yamlData.index.heading_style) || ''
            };
            yamlData.number_sections = getCheckboxValue('modal_yamlSectionNumbering');
            yamlData.cover_template = publicationCoverEditor.currentTemplate || '';

            // Capture sectionator values NOW (before any cover dialog replaces this form)
            const _sectionHdgLabel = getElementValue('modal_sectionHdgLabel', 'Section');
            const _sectionHdgSep = getElementValue('modal_sectionHdgSep', '\\_--\\_');
            const _sectionHdgSize = getElementValue('modal_sectionHdgSize', 'normal');
            const _sectionHdgStyle = getElementValue('modal_sectionHdgStyle', 'normal');

            if (yamlData.cover_back_enabled && coverEnabled) {
                await persistCoverBackAssets(yamlData, lastSelection.publicationName, assn_ID);
            }

            // Cover builder state persistence
            if (!yamlData.cover) yamlData.cover = {};
            // Persist edited SVG (if applicable) before final YAML save
            // Only write a new SVG file if the cover was actually modified this session;
            // if unmodified, reuse the existing template URL to avoid spurious copies.
            let svgPersistResult = null;

            // If the user cleared the cover, remove all cover data so it cannot come back on reopen
            if (publicationCoverEditor.previewCleared && !publicationCoverEditor.currentTemplate) {
                yamlData.cover_enabled = false;
                delete yamlData.cover;
                delete yamlData.cover_template;
                publicationCoverEditor.savedTemplate = '';
                publicationCoverEditor.state.savedSvgUrl = '';
                publicationCoverEditor.state.savedSvgPath = '';
                publicationCoverEditor.state.outputRasterUrl = '';
                publicationCoverEditor.state.outputRasterPngUrl = '';
                publicationCoverEditor.state.outputRasterJpgUrl = '';
                publicationCoverEditor.state.outputPath = '';
                publicationCoverEditor.state.outputPdf = '';
                publicationCoverEditor.state.outputPdfPath = '';
            }
            if (publicationCoverEditor.state.savedSvgUrl && publicationCoverEditor.state.savedSvgPath && !publicationCoverEditor.state.dirty) {
                // Already persisted this session and not edited since — reuse
                svgPersistResult = {
                    url: publicationCoverEditor.state.savedSvgUrl,
                    path: publicationCoverEditor.state.savedSvgPath
                };
            } else if (publicationCoverEditor.state.dirty) {
                // Cover was modified — ask user: overwrite existing or save as new copy?
                const existingUrl = publicationCoverEditor.currentTemplate || publicationCoverEditor.savedTemplate || '';
                const existingBase = coverFileNameFromUrl(existingUrl);
                setPublicationSaveStatus('Waiting for cover save choice…');
                const choice = await requestPublicationCoverSaveChoice(existingBase);

                if (choice === 'overwrite') {
                    // Keep the existing file's real name (file_functions.php URLs carry it in their path parameter).
                    const overwriteName = existingBase;
                    setPublicationSaveStatus(`Writing ${overwriteName}…`);
                    svgPersistResult = await persistCoverSvgIfNeeded(null, null, overwriteName, {
                        forceOverwrite: true,
                        saveMode: 'document'
                    });
                } else if (choice === 'new') {
                    // Default naming adds a timestamp/edited suffix
                    setPublicationSaveStatus('Writing a new copy of the front cover…');
                    svgPersistResult = await persistCoverSvgIfNeeded(null, null, null, {
                        saveMode: 'document'
                    });
                }
                // choice === 'cancel': leave svgPersistResult null, keep currentCoverTemplate as-is
            }
            // If not dirty and no prior persist, svgPersistResult stays null and
            // currentCoverTemplate keeps pointing to the original local SVG as-is.
            if (svgPersistResult && svgPersistResult.url) {
                publicationCoverEditor.currentTemplate = svgPersistResult.url;
                // Ensure the YAML and status bar reflect the newly saved cover (not the prior template)
                yamlData.cover_template = publicationCoverEditor.currentTemplate;
                fullYamlObjectForModal.cover_template = svgPersistResult.url;
                publicationCoverEditor.savedTemplate = svgPersistResult.url;
                updateCoverTemplateStatusLabel();
            }

            const hasElements = Array.isArray(publicationCoverEditor.state.elements) && publicationCoverEditor.state.elements.length > 0;
            const relativizePhotoPath = (href) => {
                if (!href) return '';
                try {
                    const urlObj = new URL(href, window.location.origin);
                    if (urlObj.searchParams.has('path')) {
                        return decodeURIComponent(urlObj.searchParams.get('path'));
                    }
                    const path = (urlObj.pathname || '').replace(/^\//, '');
                    if (path.startsWith('docs_factory/')) return path;
                } catch (_e) {}
                return href;
            };
            const stripDataImageUrl = (val) => {
                if (!val || typeof val !== 'string') return val;
                const trimmed = val.trim().toLowerCase();
                return trimmed.startsWith('data:image') ? '' : val;
            };
            const coverAssetStem = (raw) => {
                if (!raw || typeof raw !== 'string') return '';
                try {
                    const decoded = decodeURIComponent(raw.split('?')[0].split('/').pop() || '');
                    return decoded.replace(/\.(svg|png|jpg|jpeg|pdf)$/i, '').trim().toLowerCase();
                } catch (_e) {
                    return String(raw || '').replace(/\.(svg|png|jpg|jpeg|pdf)$/i, '').trim().toLowerCase();
                }
            };
            const replaceExtPreservingQuery = (url, ext) => {
                if (!url) return '';
                const parts = String(url).split('?');
                const base = parts[0].replace(/\.[^.\/]+$/i, `.${ext}`);
                return parts.length > 1 ? `${base}?${parts.slice(1).join('?')}` : base;
            };
            const normalizePossiblyEncodedPath = (raw) => {
                if (!raw || typeof raw !== 'string') return raw || '';
                let val = raw.trim();
                for (let i = 0; i < 3; i++) {
                    try {
                        const dec = decodeURIComponent(val);
                        if (dec === val) break;
                        val = dec;
                    } catch (_e) {
                        break;
                    }
                }
                return val;
            };

            // Always update cover.template / cover.template_source when any template is selected,
            // even if the cover hasn't been edited (dirty=false). Without this, re-opening the
            // dialog finds the stale cover.output_svg and displays the old cover.
            const activeTpl = publicationCoverEditor.currentTemplate || svgPersistResult?.url || '';
            if (activeTpl) {
                if (!yamlData.cover) yamlData.cover = {};
                const oldTpl = (yamlData.cover.output_svg || yamlData.cover_template || '').split('?')[0];
                const tplInfo = parseCoverTemplateLocation(activeTpl);
                yamlData.cover.template = tplInfo.name || yamlData.cover.template || '';
                yamlData.cover.template_source = tplInfo.source || yamlData.cover.template_source || '';
                yamlData.cover.author_omit_byline_permission = !!yamlData.author_omit_byline_permission;

                // Persist the actual template URL/path so re-open always loads this exact file
                yamlData.cover.output_svg = activeTpl;
                publicationCoverEditor.savedTemplate = activeTpl;

                // Template changed without composing a new cover: scrub stale prior asset paths
                // and derive sibling assets from the selected template base.
                const activeTplBase = activeTpl.split('?')[0];
                const templateChanged = !!activeTplBase && oldTpl !== activeTplBase;
                if (templateChanged && !svgPersistResult && !publicationCoverEditor.state.outputRasterUrl && !publicationCoverEditor.state.outputPath) {
                    delete yamlData.cover.output_path;
                    delete yamlData.cover.output_jpeg;
                    delete yamlData.cover.output_jpg;
                    delete yamlData.cover.output_png;
                    delete yamlData.cover.output_pdf;
                    const sibling = deriveCoverSiblingOutputUrls(activeTpl);
                    if (sibling.png) yamlData.cover.output_png = sibling.png;
                    if (sibling.jpg) yamlData.cover.output_jpg = sibling.jpg;
                    if (sibling.pdf) yamlData.cover.output_pdf = sibling.pdf;
                }
            }

            if (publicationCoverEditor.state.outputRasterUrl || svgPersistResult || hasElements || publicationCoverEditor.state.photoHref || publicationCoverEditor.state.photoLocalPath) {
                // Persist composed assets for this document
                if (publicationCoverEditor.state.outputPath) {
                    yamlData.cover.output_path = publicationCoverEditor.state.outputPath || yamlData.cover.output_path || '';
                }
                const cleanRasterUrl = stripDataImageUrl(publicationCoverEditor.state.outputRasterUrl);
                if (cleanRasterUrl) {
                    yamlData.cover.output_png = cleanRasterUrl;
                }
                if (svgPersistResult && svgPersistResult.url) {
                    yamlData.cover.output_svg = svgPersistResult.url;
                }
                // Embedded photos stay in the SVG; only actual asset paths belong in YAML.
                const photoPathRaw = stripDataImageUrl(normalizePossiblyEncodedPath(publicationCoverEditor.state.photoLocalPath || publicationCoverEditor.state.photoHref || ''));
                const photoPathRel = normalizePossiblyEncodedPath(relativizePhotoPath(photoPathRaw));
                if (photoPathRel) {
                    yamlData.cover.photo_path = photoPathRel;
                }
                const cleanPhotoHref = stripDataImageUrl(normalizePossiblyEncodedPath(publicationCoverEditor.state.photoHref));
                if (cleanPhotoHref) {
                    yamlData.cover.photo_href = cleanPhotoHref; // backward compat
                }
                const cleanPhotoLocalPath = stripDataImageUrl(normalizePossiblyEncodedPath(publicationCoverEditor.state.photoLocalPath));
                if (cleanPhotoLocalPath) {
                    yamlData.cover.photo_local_path = cleanPhotoLocalPath; // backward compat
                }
                if (publicationCoverEditor.state.photoId) {
                    yamlData.cover.photo_id = publicationCoverEditor.state.photoId;
                }
            }

            // Canonicalize output family to the selected/saved SVG stem and drop mismatched stale values.
            if (yamlData.cover && yamlData.cover.output_svg) {
                const svgStem = coverAssetStem(yamlData.cover.output_svg);
                const outPngStem = coverAssetStem(yamlData.cover.output_png || '');
                const outPathStem = coverAssetStem(yamlData.cover.output_path || '');
                const outPdfStem = coverAssetStem(yamlData.cover.output_pdf || '');
                const outJpgStem = coverAssetStem(yamlData.cover.output_jpg || yamlData.cover.output_jpeg || '');

                if (svgStem && outPngStem && outPngStem !== svgStem) delete yamlData.cover.output_png;
                if (svgStem && outPathStem && outPathStem !== svgStem) delete yamlData.cover.output_path;
                if (svgStem && outPdfStem && outPdfStem !== svgStem) delete yamlData.cover.output_pdf;
                if (svgStem && outJpgStem && outJpgStem !== svgStem) {
                    delete yamlData.cover.output_jpg;
                    delete yamlData.cover.output_jpeg;
                }

                // Always enforce sibling URLs by extension from output_svg for consistency.
                yamlData.cover.output_png = replaceExtPreservingQuery(yamlData.cover.output_svg, 'png');
                yamlData.cover.output_jpg = replaceExtPreservingQuery(yamlData.cover.output_svg, 'jpg');
                yamlData.cover.output_pdf = replaceExtPreservingQuery(yamlData.cover.output_svg, 'pdf');
            }

            // Sectionator settings
            if (!yamlData.sectionator) {
                yamlData.sectionator = {};
            }
            yamlData.sectionator.section_hdg_label = _sectionHdgLabel;
            yamlData.sectionator.section_hdg_sep = _sectionHdgSep;
            yamlData.sectionator.section_hdg_size = _sectionHdgSize;
            yamlData.sectionator.section_hdg_style = _sectionHdgStyle;

            // Convert to YAML string
            const yamlString = "---\n" + jsyaml.dump(yamlData, {
                indent: 2,
                lineWidth: -1,
                sortKeys: false,
                skipInvalid: true,
                noRefs: true
            }) + "\n---";

            // Save directly using saveYamlString action
            const yamlPathToSave = lastSelection.selectedMdFile ?
                resolveYamlPathForMarkdown(lastSelection.selectedMdFile) :
                getSelectedYamlPathForTemplate(lastSelection.publicationName);

            const saveFormData = new FormData();
            saveFormData.append('action', 'saveYamlString');
            saveFormData.append('assn_ID', assn_ID);
            saveFormData.append('yamlFileRelativePath', yamlPathToSave);
            saveFormData.append('yamlContentString', yamlString);
            if (templateSettingsSave) {
                saveFormData.append('templateSettingsYamlRevision', templateSettingsSave.yamlRevision);
                saveFormData.append('templateSettingsDefinitionRevision', templateSettingsSave.definitionRevision);
                saveFormData.append('templateSettingsProfile', JSON.stringify(templateSettingsSave.profile));
            }
            appendExplicitModeFlags(saveFormData);
            setPublicationSaveStatus(`Writing ${String(yamlPathToSave).split('/').pop()}…`);
            if (specialSettings) {
                saveFormData.append('specialPublicationSettings', JSON.stringify(specialSettings));
                saveFormData.append('publicationEntryFile', lastSelection.selectedMdFile.split('/').pop());
            }

            const saveResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: saveFormData
            });

            const saveResult = await saveResponse.json();

            if (!saveResult.success) {
                throw new Error(saveResult.message || 'Failed to save YAML');
            }

            if (authorProperties && window.currentTemplateData?.name === lastSelection.publicationName) {
                setTemplatePackageReadiness(false);
            }

            if (saveResult.publication) {
                const publication = saveResult.publication;
                const row = document.querySelector(`#publish_publications_table tr[data-pub-name="${lastSelection.publicationName}"]`);
                if (row) {
                    row.dataset.pubKind = publication.type;
                    const radio = [...row.querySelectorAll('.publish-variant-radio')]
                        .find(input => input.getAttribute('data-entry-file') === publication.entry_file);
                    if (radio) radio.dataset.pubKind = publication.type;
                }
                invalidateTemplateCache();
            }

            // Keep in-memory YAML in sync so reopening the modal shows the saved cover/template
            fullYamlObjectForModal = yamlData;
            highlightPublicationRow(lastSelection.publicationName);
            const savedRow = document.querySelector(`#publish_publications_table tr[data-pub-name="${lastSelection.publicationName}"]`);
            if (savedRow) {
                applyPublicationAvailableFormats(savedRow, yamlData);
                await updatePreviewDownloadButtonStates(savedRow.dataset.templateId);
                await updatePackagePublishButtonState(savedRow.dataset.templateId);
            }
            const savedTpl = (yamlData.cover && (yamlData.cover.output_svg || yamlData.cover.template || yamlData.cover.template_source)) ||
                yamlData.cover_template || publicationCoverEditor.currentTemplate || '';
            if (savedTpl) {
                publicationCoverEditor.currentTemplate = savedTpl;
                publicationCoverEditor.savedTemplate = savedTpl;
            }
            if (yamlData.cover) {
                // Do not reload embedded bitmap data; rely on saved path if present
                publicationCoverEditor.state.outputRasterUrl = '';
                publicationCoverEditor.state.outputPath = yamlData.cover.output_path || publicationCoverEditor.state.outputPath;
            }

            // Keep global publication metadata fields in sync for expression evaluation contexts
            if (typeof window.syncPublicationMetadataFieldsFromYaml === 'function') {
                await syncPublicationMetadataForDelivery(yamlData, yamlPathToSave);
            }

            // Refresh saved-cover label in the dialog to reflect the just-saved template
            updateCoverTemplateStatusLabel();

            console.log('✅ All publication properties saved successfully');
        } catch (error) {
            console.error('❌ Error saving publication properties:', error);
            alert('Error saving changes: ' + error.message);
            return; // Don't close if save failed
        }

        // Cleanup tooltips before closing
        if (typeof jQuery !== 'undefined') {
            jQuery('#modal_dialog [data-toggle="tooltip"]').tooltip('dispose');
        }
        closeDialog();

        // Show checkmark on Package & Publish page if opened from there
        if (window.currentTemplateData?.name === lastSelection.publicationName && document.getElementById('finalizeCheckmark')) {
            document.getElementById('finalizeCheckmark').style.visibility = 'visible';
        }
    }

    function normalizeCoverElements(elements) {
        if (!Array.isArray(elements)) return [];
        return elements.map(el => {
            const next = Object.assign({}, el);
            next.visible = el && typeof el.visible === 'boolean' ? el.visible : true;
            next.parentId = el && el.parentId ? el.parentId : null;
            next.locked = !!(el && el.locked);
            return next;
        });
    }

    function filterElementsAgainstBackground(elements, bgDoc) {
        if (!Array.isArray(elements)) return [];
        // Explicit overlay children are editable artwork, not legacy background-photo duplicates.
        if (bgDoc?.querySelector('#hoakit-overlays')) return elements;
        const COVER_MERGE_DEBUG = (window?.HOA_CONFIG?.debug || window?.COVER_MERGE_DEBUG) ? true : false;
        const protectedIds = (() => {
            try {
                const ids = new Set();
                if (!bgDoc) return ids;
                const findClipId = (imgNode) => {
                    let cur = imgNode;
                    while (cur && cur.nodeType === 1) {
                        const attrCp = cur.getAttribute && cur.getAttribute('clip-path');
                        if (attrCp && attrCp.match(/url\(#.+\)/i)) {
                            return attrCp.replace(/.*url\(#([^\)]+)\).*/, '$1');
                        }
                        const styleCp = (cur.getAttribute && cur.getAttribute('style')) || '';
                        const m = styleCp.match(/clip-path\s*:\s*url\(#([^\)]+)\)/i);
                        if (m && m[1]) return m[1];
                        cur = cur.parentNode;
                    }
                    return null;
                };

                // Prefer explicit background photo ids if present
                const photoNode = bgDoc.getElementById('photo_1') || bgDoc.getElementById('photo_x5f_1') || bgDoc.getElementById('photo-1');
                if (photoNode) {
                    if (photoNode.id) ids.add(photoNode.id.toLowerCase());
                    const cid = findClipId(photoNode);
                    if (cid) ids.add(cid.toLowerCase());

                    // Also capture patternized ids (e.g., clip_x5f_1_12345...) to filter descendants
                    const cidLower = cid ? cid.toLowerCase() : '';
                    if (cidLower && cidLower.startsWith('clip_x5f_1')) {
                        ids.add('clip_x5f_1');
                        ids.add('clip-1');
                    }
                    if (cidLower && cidLower.startsWith('clip_1')) {
                        ids.add('clip_1');
                        ids.add('clip-1');
                    }
                    if (cidLower && cidLower.startsWith('clip-1')) {
                        ids.add('clip-1');
                        ids.add('clip_x5f_1');
                        ids.add('clip_1');
                    }
                }

                // Fallback: detect first clipped image anywhere
                if (!ids.size) {
                    const imgNodes = Array.from(bgDoc.querySelectorAll('image'));
                    for (const imgNode of imgNodes) {
                        const cid = findClipId(imgNode);
                        if (cid) {
                            const cidLower = cid.toLowerCase();
                            ids.add(cidLower);
                            if (cidLower.startsWith('clip_x5f_1')) ids.add('clip_x5f_1');
                            if (cidLower.startsWith('clip_1')) ids.add('clip_1');
                            if (cidLower.startsWith('clip-1')) {
                                ids.add('clip-1');
                                ids.add('clip_x5f_1');
                                ids.add('clip_1');
                            }
                            if (imgNode.id) ids.add(imgNode.id.toLowerCase());
                            break; // first clipped image treated as background photo
                        }
                    }
                }
                if (COVER_MERGE_DEBUG) {
                    console.log('cover merge: protected ids from background', {
                        ids: Array.from(ids),
                        foundPhotoNode: !!photoNode,
                        photoNodeId: photoNode && photoNode.id,
                    });
                }
                return ids;
            } catch (_e) {
                return new Set();
            }
        })();

        const filtered = protectedIds.size ? elements.filter(el => {
            const idLower = (el.id || el.displayId || '').toLowerCase();
            return !protectedIds.has(idLower);
        }) : elements;

        // If nothing was removed and no protected ids, fall back to legacy block list to avoid duplicates
        if (!protectedIds.size) {
            const block = new Set(['photo-1', 'photo_1', 'photo', 'clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1']);
            const legacyFiltered = filtered.filter(el => {
                const idLower = (el.id || el.displayId || '').toLowerCase();
                return !block.has(idLower);
            });
            return legacyFiltered;
        }
        return filtered;
    }

    function buildCoverElementTree(elements) {
        const byId = new Map();
        elements.forEach(el => byId.set(el.id, Object.assign({}, el, {
            children: []
        })));
        const roots = [];
        elements.forEach(el => {
            const node = byId.get(el.id);
            if (node && node.parentId && byId.has(node.parentId)) {
                byId.get(node.parentId).children.push(node);
            } else if (node) {
                roots.push(node);
            }
        });
        // preserve order by existing array order
        return roots;
    }

    /**
     * Create the HTML content for the Publication Properties modal
     */
    function createPublicationPropertiesModalContent(templateName, selectedFormat, yamlData, selectedMdFile = '') {
        const displayName = templateName.replace(/_/g, ' ');
        const catalogMeta = getCatalogMetadataForSelection(templateName, selectedMdFile);
        const syncStatus = computeCatalogSyncStatus(catalogMeta, yamlData);
        const badgeColor = syncStatus.inSync ? '#2e7d32' : '#c96b00';
        const badgeBg = syncStatus.inSync ? '#e8f5e9' : '#fff3e0';
        const badgeLabel = syncStatus.inSync ? 'In Sync' : 'Out of Sync';
        const mismatchText = syncStatus.inSync ? '' : ` • ${syncStatus.mismatches.join(', ')}`;
        const catalogLabel = String(catalogMeta?.label || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const catalogEntry = String(catalogMeta?.entryFile || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const catalogYaml = String(catalogMeta?.yamlFile || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const catalogId = String(catalogMeta?.pubId || '').replace(/</g, '&lt;').replace(/>/g, '&gt;');

        return `
            <div style="height: 100%; overflow-y: auto; padding: 10px;">
                <div id="modal_authorPublicationSettings" ${getCurrentModeForStorage() === 'author' ? '' : 'hidden'}>
                <div id="modal_catalogSyncPanel" style="font-size:0.78em; color:#444; background:#f6f7f9; border:1px solid #dfe3e8; border-radius:6px; padding:8px 10px; margin-bottom:10px;"
                     data-template-name="${templateName}" data-selected-md-file="${selectedMdFile}" data-pub-id="${catalogId}">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap; margin-bottom:4px;">
                        <div style="font-weight:600;">Catalog Metadata (from _publications.json)</div>
                        <div>
                            <span id="modal_catalogSyncBadge" style="display:inline-block; padding:2px 8px; border-radius:10px; border:1px solid ${badgeColor}; color:${badgeColor}; background:${badgeBg}; font-weight:600;">${badgeLabel}${mismatchText}</span>
                            <button class="dialog-button" type="button" style="padding:2px 8px; font-size:0.78em; margin-left:8px;" onclick="toggleCatalogMetadataEditor(true)">Edit</button>
                        </div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:4px 12px;">
                        <div><b>ID:</b> <span id="modal_catalogPubId">${catalogId || '(none)'}</span></div>
                        <div><b>Primary File Name:</b> <span id="modal_catalogEntryFile">${catalogEntry || '(none)'}</span></div>
                        <div><b>Label:</b> <span id="modal_catalogLabel">${catalogLabel || '(none)'}</span></div>
                        <div><b>YAML:</b> <span id="modal_catalogYamlFile">${catalogYaml || '(none)'}</span></div>
                    </div>
                    <div id="modal_catalogEditor" style="display:none; margin-top:8px; border-top:1px solid #ddd; padding-top:8px;">
                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px;">
                            <div>
                                <label style="display:block; font-weight:600; margin-bottom:3px;">Label</label>
                                <input type="text" id="modal_catalogEditLabel" style="width:100%; padding:6px; border:1px solid #ccc; border-radius:4px;" value="${catalogLabel}">
                            </div>
                            <div>
                                <label style="display:block; font-weight:600; margin-bottom:3px;">Primary File Name (advanced)</label>
                                <input type="text" id="modal_catalogEditEntryFile" style="width:100%; padding:6px; border:1px solid #ccc; border-radius:4px;" value="${catalogEntry}">
                            </div>
                            <div>
                                <label style="display:block; font-weight:600; margin-bottom:3px;">YAML File (advanced)</label>
                                <input type="text" id="modal_catalogEditYamlFile" style="width:100%; padding:6px; border:1px solid #ccc; border-radius:4px;" value="${catalogYaml}">
                            </div>
                        </div>
                        <div style="margin-top:8px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
                            <label style="margin:0; font-size:0.88em;"><input type="checkbox" id="modal_catalogRenameFiles"> Also rename underlying files on disk</label>
                            <div>
                                <button class="dialog-button" type="button" style="padding:3px 8px; font-size:0.82em;" onclick="toggleCatalogMetadataEditor(false)">Cancel</button>
                                <button class="dialog-button button-default" type="button" style="padding:3px 8px; font-size:0.82em;" onclick="saveCatalogMetadataInline()">Save Catalog</button>
                            </div>
                        </div>
                    </div>
                </div>
                <div style="margin-bottom: 15px;">
                    <div style="padding: 10px; border-radius: 4px; margin-bottom: 15px;">
                        <button id="modal_autofillButton" class="dialog-button"
                                style="float: right; padding: 5px 10px; font-size: 14px;"
                                onclick="autofillPublicationPropertiesInModal()"
                                title="Automatically enter information from your user registration">
                            Autofill
                        </button>
                        <div style="clear: both;"></div>
                    </div>
                </div>
                
                <div style="margin-bottom:15px;">
                    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:25px; margin-bottom:10px;">
                    ${getCurrentModeForStorage() === 'author' ? `
                    <label for="modal_specialTemplate" style="font-size:0.85em; font-weight:600;"
                           data-toggle="tooltip" data-placement="top"
                           title="A Special template serves a purpose other than a normal article, manual, or guide, such as a graphic, binder cover, chart, or cheat-sheet. Enter a 1-3 word label and a brief description to appear above it in the publications catalog.">
                        <input type="checkbox" id="modal_specialTemplate" aria-controls="modal_specialPanel" aria-expanded="false"
                               onchange="document.getElementById('modal_specialPanel').hidden = !this.checked; this.setAttribute('aria-expanded', String(this.checked));">
                        Special type
                    </label>
                    ` : ''}
                    </div>
                    ${getCurrentModeForStorage() === 'author' ? `
                    <small id="modal_specialInternalNotice" hidden style="font-size:0.78em;">Internal guides retain their internal classification.</small>
                    <div id="modal_specialPanel" hidden style="padding:10px; border:1px solid #ddd; border-radius:4px;">
                        <div style="display:grid; grid-template-columns:1fr 2fr; gap:15px;">
                            <div>
                                <label for="modal_specialLabel" style="display:block; font-size:0.8em; font-weight:600;">Label (optional)</label>
                                <input type="text" id="modal_specialLabel" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px;">
                            </div>
                            <div>
                                <label for="modal_specialDescription" style="display:block; font-size:0.8em; font-weight:600;">Brief description (optional)</label>
                                <textarea id="modal_specialDescription" rows="2" style="width:100%; padding:8px; border:1px solid #ccc; border-radius:4px; resize:vertical;"></textarea>
                            </div>
                        </div>
                    </div>
                    ` : ''}
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div>
                        <label for="modal_yamlTitle" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Title:</label>
                       <textarea id="modal_yamlTitle" rows="2"
                           style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; resize: vertical;"
                           data-toggle="tooltip"
                           data-placement="top"
                           title="The main title that will appear on the document"></textarea>
                    </div>
                    <div>
                        <label for="modal_yamlSubtitle" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Subtitle:</label>
                       <textarea id="modal_yamlSubtitle" rows="2"
                           style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; resize: vertical;"
                           data-toggle="tooltip"
                           data-placement="top"
                           title="Optional subtitle that appears below the main title"></textarea>
                    </div>
                </div>
                
                <div style="margin-bottom: 15px;">
                    <label for="modal_yamlFirm" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Firm:</label>
                    <input type="text" id="modal_yamlFirm"
                           style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                           data-toggle="tooltip" data-placement="top"
                           title="Firm or organization shown in Firm fields on the cover">
                </div>

                <div style="margin-bottom: 15px;">
                    <label for="modal_yamlDescription" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Description:</label>
                    <textarea id="modal_yamlDescription" rows="3"
                              style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px; resize: vertical;"
                              data-toggle="tooltip"
                              data-placement="top"
                              title="Short description of document (less than 100 words)"
                              ></textarea>
                </div>
                
                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div>
                        <label for="modal_yamlAuthor" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Author:</label>
                        <input type="text" id="modal_yamlAuthor" 
                               style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Author name(s) to appear on the document"
                               onchange="updateAuthorPreview()">
                    </div>
                    <div>
                        <label for="modal_yamlAuthorPrefix" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Prefix:</label>
                        <input type="text" id="modal_yamlAuthorPrefix" 
                               style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Author title/prefix (e.g., Dr., Prof., Mr., Ms.)"
                               onchange="updateAuthorPreview()">
                    </div>
                    <div>
                        <label for="modal_yamlAuthorSuffix" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Credentials:</label>
                        <input type="text" id="modal_yamlAuthorSuffix" 
                               style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Author credentials/suffix (e.g., PhD, JD, CPA)" 
                               onchange="updateAuthorPreview()">
                    </div>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div>
                        <label for="modal_yamlAuthorPosition" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Position:</label>
                        <input type="text" id="modal_yamlAuthorPosition" 
                               style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Author position/title (e.g., Senior Partner, Director)"
                               onchange="updateAuthorPreview()">
                    </div>
                    <div>
                        <label for="modal_yamlAuthorOrganization" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Organization:</label>
                        <input type="text" id="modal_yamlAuthorOrganization" 
                               style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Author organization/company name"
                               onchange="updateAuthorPreview()">
                    </div>
                </div>
                
                <div style="margin-bottom: 15px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <label for="modal_yamlAuthorPreview" style="display:block; font-weight:bold; font-size:0.8em; margin:0;">Byline:</label>
                    <div id="modal_authorOmitBylineWrap" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                        <label for="modal_authorOmitBylinePermission" style="font-weight:600; margin:0; font-size:0.8em;">Permission to omit byline:</label>
                        <input type="checkbox" id="modal_authorOmitBylinePermission" style="transform: scale(1.1);" data-toggle="tooltip" data-placement="top" title="IMPORTANT: By selecting this, you are giving permission for user to omit your byline from this publication.  Note, this does prevent user from omitting it but will cause a warning to be displayed should they attempt to do so." onchange="handleAuthorOmitBylinePermissionChange(this.checked)">
                    </div>
                    <input type="text" id="modal_yamlAuthorPreview" readonly
                           style="flex:1; min-width:260px; padding: 8px; border: 1px solid #ccc; border-radius: 4px; background-color: #f5f5f5; color: #666; font-style: italic;"
                           data-toggle="tooltip"
                           data-placement="top"
                           title="Preview of how the author information will appear in the published document">
                </div>
                
                <hr style="margin: 20px 0;">
                <div style="display:flex; align-items:center; gap:20px; flex-wrap:wrap; margin-bottom:8px;">
                    <label for="modal_prePublished" style="font-size:0.85em; font-weight:600;"
                           data-toggle="tooltip" data-placement="top"
                           title="Document already is in final form, requires no customization or publication, and is ready for download in Word or PDF format.">
                        <input type="checkbox" id="modal_prePublished" onchange="document.getElementById('modal_availableDownloads').onDeliveryChanged?.()">
                        Pre-published
                    </label>
                    <label for="modal_customize" style="font-size:0.85em; font-weight:600;"
                           data-toggle="tooltip" data-placement="top"
                           title="(Normally checked)—This enables customization of documents designed for customization. If unsure, leave checked.">
                        <input type="checkbox" id="modal_customize" checked onchange="document.getElementById('modal_availableDownloads').onDeliveryChanged?.()">
                        Customize
                    </label>
                    <label for="modal_allowAiEnhancement" style="font-size:0.85em; font-weight:600;"
                           data-toggle="tooltip" data-placement="top"
                           title="(Normally checked)—Allow AI enhancement for legal topics. If unsure, leave checked.">
                        <input type="checkbox" id="modal_allowAiEnhancement">
                        AI Enhancement
                    </label>
                </div>
                <fieldset id="modal_availableDownloads" hidden style="border:0; padding:7px 0 0; margin:0;">
                    <legend tabindex="0" style="font-size:0.85em; font-weight:600; margin-bottom:4px;"
                            data-toggle="tooltip" data-placement="top"
                            title="Indicates ready-made files requiring no customization, present in the examples folder. Choose or replace files below.">Available downloads:</legend>
                    <div style="display:flex; flex-wrap:wrap; align-items:center; gap:15px; margin-bottom:8px;">
                        ${[['docx', 'Word (.docx)'], ['pdf', 'PDF (.pdf)']].map(([value, label]) =>
                            `<label for="modal_availableFormat_${value}" style="font-size:0.85em; margin:0;">
                                <input type="checkbox" id="modal_availableFormat_${value}" data-publication-available-format value="${value}" aria-readonly="true" onclick="event.preventDefault()"> ${label}
                            </label>`).join('')}
                        <div style="display:flex; align-items:center; gap:8px; flex:1 1 300px; min-width:0;">
                            <label for="modal_downloadBaseName" style="white-space:nowrap; margin:0; font-size:0.85em;">File base name:</label>
                            <input type="text" id="modal_downloadBaseName" readonly style="flex:1; min-width:0;">
                        </div>
                    </div>
                    <button type="button" id="modal_chooseDownloadFiles" class="dialog-button" ${getCurrentModeForStorage() === 'author' ? '' : 'hidden'}>Choose/replace download files…</button>
                    <div style="font-size:0.85em; margin-top:8px;">Select both PDF (.pdf) and Word (.docx) versions of the document in the file chooser. If only one version is available, select that file.</div>
                    <div id="modal_downloadStatus" role="status" style="font-size:0.85em; margin-top:8px;"></div>
                </fieldset>
                </div>
                <div id="modal_customizationSettings" style="padding-top:7px;">
                <div style="display: grid; grid-template-columns: 1fr; gap: 15px; margin-bottom: 15px; max-width: 320px;">
                    <div>
                        <label for="modal_yamlDate" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Date:</label>
                        <input type="text" id="modal_yamlDate" 
                               style="width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               placeholder="Date"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Publication date, e.g., June 15, 20XX"
                               >
                    </div>
                </div>
                <div id="modal_bodyDocumentSettings" ${getCurrentModeForStorage() !== 'author' && yamlData.coverOnly ? 'hidden' : ''}>
                <hr style="margin: 20px 0;">
                <p style="margin-top: 15px; margin-bottom: 10px;">
                    <strong>Note:</strong> Not all properties are available for certain formats. See tooltips.
                </p>
               <div id="tocControls" style="display: grid; grid-template-columns: 25% 25% 25% 25%; gap: 0px; margin-bottom: 15px;">
                    <div style="display: flex; align-items: center; justify-content: center; gap: 6px;">
                        <label for="modal_yamlToc" style="display: inline-block; font-weight: bold; margin-bottom: 0; font-size: 0.8em;">Table of Contents:</label>
                        <input type="checkbox" id="modal_yamlToc" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Include a table of contents in the document"
                               onchange="updateTocControls()">
                    </div>
                     <div id="tocSeparateContainer" style="display: flex; align-items: center; justify-content: center; gap: 6px;">
                        <label for="modal_yamlTocSeparate" style="display: inline-block; font-weight: bold; margin-bottom: 0; font-size: 0.8em;">Separate Page:</label>
                        <input type="checkbox" id="modal_yamlTocSeparate" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Put table of contents on its own page (PDF format only)"
                               >
                    </div>
                    <div id="tocLevelsContainer" style="display: flex; align-items: center; justify-content: center; gap: 6px;">
                        <label for="modal_yamlTocLevels" style="display: inline-block; font-weight: bold; margin-bottom: 0; font-size: 0.8em;">Levels:</label>
                        <select id="modal_yamlTocLevels" 
                                style="width: 50px; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                                data-toggle="tooltip"
                                data-placement="top"
                                title="Maximum heading level to include in table of contents"
                                >
                            <option value="1">1</option>
                            <option value="2">2</option>
                            <option value="3" selected>3</option>
                            <option value="4">4</option>
                            <option value="5">5</option>
                            <option value="6">6</option>
                        </select>
                    </div>
                    <div id="tocFloatContainer" style="display: flex; align-items: center; justify-content: center; gap: 6px;">
                        <label for="modal_yamlTocFloat" style="display: inline-block; font-weight: bold; margin-bottom: 0; font-size: 0.8em;">Floating TOC:</label>
                        <input type="checkbox" id="modal_yamlTocFloat" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Make table of contents float on the side (HTML format only)"
                               >
                    </div>
                </div>

                <div id="indexControls" style="display: none; grid-template-columns: 25% 25% 25% 25%; gap: 0px; margin-bottom: 15px;">
                    <div style="display: flex; align-items: center; justify-content: center; gap: 6px;">
                        <label for="modal_yamlIndexEnabled" style="display: inline-block; font-weight: bold; margin-bottom: 0; font-size: 0.8em;">Index:</label>
                        <input type="checkbox" id="modal_yamlIndexEnabled" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Append a document index at the end of docx and PDF output. Mark index entries in markdown with [term]{.index} or [term]{.index key=&quot;Entry, Sub-entry&quot;}"
                               onchange="updateIndexControls()">
                    </div>
                    <div id="indexColumnsContainer" style="display: flex; align-items: center; justify-content: center; gap: 6px;">
                        <label for="modal_yamlIndexColumns" style="display: inline-block; font-weight: bold; margin-bottom: 0; font-size: 0.8em;">Columns:</label>
                        <select id="modal_yamlIndexColumns"
                                style="width: 50px; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                                data-toggle="tooltip"
                                data-placement="top"
                                title="Number of columns in the rendered index">
                            <option value="1">1</option>
                            <option value="2" selected>2</option>
                            <option value="3">3</option>
                        </select>
                    </div>
                    <div id="indexHeadingsContainer" style="display: flex; align-items: center; justify-content: center; gap: 6px;">
                        <label for="modal_yamlIndexHeadings" style="display: inline-block; font-weight: bold; margin-bottom: 0; font-size: 0.8em;">A–Z Headings:</label>
                        <input type="checkbox" id="modal_yamlIndexHeadings" style="transform: scale(1.2)" checked
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Include letter section headings (A, B, C...) between index entries">
                    </div>
                    <div></div>
                </div>
                
                <div id="sectionControls" style="display: grid; grid-template-columns: 20% 20% 20% 20% 20%; gap: 0px; margin-bottom: 15px;">
                    <div  style="text-align: center;">
                        <label for="modal_yamlSectionNumbering" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Section Numbering:</label>
                        <input type="checkbox" id="modal_yamlSectionNumbering" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Add automatic section numbering to headings"
                               onchange="updateSectionControls()">
                    </div>
                    <div id="sectionHdgLabelContainer" style="text-align: center;">
                        <label for="modal_sectionHdgLabel" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Sec. Preface:</label>
                        <input type="text" id="modal_sectionHdgLabel" value="Section"
                               style="width: 60%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Text that appears before section numbers (for HTML and PDF formats only)"
                               >
                    </div>
                    <div id="sectionHdgSepContainer" style="text-align: center;">
                        <label for="modal_sectionHdgSep" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Separator:</label>
                        <input type="text" id="modal_sectionHdgSep" value="\_--\_"
                               style="width: 60%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Separator between preface and section number (for HTML and PDF formats only)"
                               >
                    </div>
                    <div id="sectionHdgSizeContainer" style="text-align: center;">
                        <label for="modal_sectionHdgSize" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Preface Size:</label>
                        <select id="modal_sectionHdgSize" 
                                style="width: 60%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                                data-toggle="tooltip"
                                data-placement="top"
                                title="Size of the section preface text"
                                >
                            <option value="tiny">tiny</option>
                            <option value="smaller">smaller</option>
                            <option value="small">small</option>
                            <option value="normal" selected>normal</option>
                            <option value="large">large</option>
                            <option value="larger">larger</option>
                            <option value="huge">huge</option>
                        </select>
                    </div>
                    <div id="sectionHdgStyleContainer" style="text-align: center;">
                        <label for="modal_sectionHdgStyle" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Preface Style:</label>
                        <select id="modal_sectionHdgStyle" 
                                style="width: 100px; padding: 8px; border: 1px solid #ccc; border-radius: 4px;"
                                data-toggle="tooltip"
                                data-placement="top"
                                title="Style of the section preface text"
                                >
                            <option value="plain">plain</option>
                            <option value="normal" selected>normal</option>
                            <option value="italic">italic</option>
                            <option value="bold">bold</option>
                            <option value="oblique">oblique</option>
                            <option value="bold-italic">bold-italic</option>
                        </select>
                    </div>
                 </div>
                </div>
                <hr style="margin: 20px 0;">
                <div style="display: flex; flex-direction: column; gap: 15px; margin-bottom: 15px;">
                    <div id="modal_templateSettingsPreview"></div>
                    <div>
                        <hr style="margin: 0 0 15px;">
                        <label for="modal_accentColor" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Accent Color <span style="margin-left:10px; color:#888; font-weight:400;">(For title, headings and cover accents)</span></label>
                        <div style="display:flex; align-items:center; gap:12px; margin-bottom:6px;">
                            <input type="color" id="modal_accentColor"
                               style="width:54px; height:32px; border:1px solid #aaa; border-radius:4px; padding:2px; cursor:pointer; background:none;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Primary accent color for headings, SVG fills, and derived shades"
                               oninput="updateAccentSwatches(); HOACoverEditor.forElement(this).actions.renderCoverColorSwatches();" onchange="updateAccentSwatches(); HOACoverEditor.forElement(this).actions.renderCoverColorSwatches();">
                            <input type="text" id="modal_accentColorHex" class="form-control form-control-sm" style="width:90px; font-family:monospace;" maxlength="7" spellcheck="false" autocomplete="off" placeholder="#RRGGBB" title="Hex accent color, such as #5CAC34" aria-label="Accent hex color" onchange="applyAccentHexInput(this)">
                        </div>
                        <div id="modal_accentSwatches" style="display:flex; flex-wrap:nowrap; gap:12px; align-items:flex-start; justify-content:flex-start; margin-top:4px; font-size:0.8em; color:#444; overflow-x:auto; padding-bottom:4px;">
                            <div class="accent-swatch" data-key="accent-darkest" data-label="accent-darkest" style="text-align:center; min-width:72px;"></div>
                            <div class="accent-swatch" data-key="accent-darker" data-label="accent-darker" style="text-align:center; min-width:72px;"></div>
                            <div class="accent-swatch" data-key="accent-dark" data-label="accent-dark" style="text-align:center; min-width:72px;"></div>
                            <div class="accent-swatch" data-key="accent" data-label="accent" style="text-align:center; min-width:72px;"></div>
                            <div class="accent-swatch" data-key="accent-medium" data-label="accent-medium" style="text-align:center; min-width:72px;"></div>
                            <div class="accent-swatch" data-key="accent-light" data-label="accent-light" style="text-align:center; min-width:72px;"></div>
                            <div class="accent-swatch" data-key="accent-lighter" data-label="accent-lighter" style="text-align:center; min-width:72px;"></div>
                            <div class="accent-swatch" data-key="accent-lightest" data-label="accent-lightest" style="text-align:center; min-width:72px;"></div>
                        </div>
                        <hr style="margin:8px 0;">
                    </div>
                    <div>
                        <label style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Cover:</label>
                        <div style="display:flex; align-items:flex-start; gap:10px; flex-wrap:wrap; margin-bottom:8px;">
                            <div style="display:flex; align-items:center; gap:6px;">
                                <input type="checkbox" id="modal_coverEnabled" style="transform: scale(1.1);" title="Include cover when generating output" onchange="handleCoverEnabledToggle(this.checked)">
                                <label for="modal_coverEnabled" style="margin:0; font-weight:600; font-size:0.9em;">Include cover</label>
                            </div>
                        </div>
                        <div id="modal_coverCollapse" style="display:none; overflow:hidden; max-height:0; opacity:0; transition:max-height 200ms ease, opacity 150ms ease;">
                            <div id="modal_coverPickerContainer" style="display:none; margin-bottom:10px; border:1px solid #ddd; border-radius:6px; padding:10px; max-height:420px; overflow-y:auto; background:#fff;"></div>
                            <hr style="margin:8px 0;">
                                <div style="display: flex; gap: 8px; margin-bottom: 8px; flex-wrap:wrap; align-items:center;">
                                    <button id="modal_coverTemplateBtn" class="dialog-button" style="flex: 0 0 auto; padding:5px 10px; font-size:14px; min-width:120px;"
                                            onclick="openCoverTemplateBrowser()"
                                            title="Choose a PDF cover template (single-page)">
                                        Select Cover
                                    </button>
                                    <button id="modal_coverTemplateClear" class="dialog-button" style="flex: 0 0 auto; padding:5px 10px; font-size:14px;"
                                            onclick="clearCoverTemplateSelection()"
                                            title="Remove cover selection">
                                        Clear
                                    </button>
                                </div>
                            <div id="modal_coverStatusBar" style="display:none; margin-bottom:8px; padding:6px 10px; border-radius:4px; font-size:0.82em; background:#eef6ee; border:1px solid #b2d9b2; color:#2a6a2a;">
                                <span style="font-weight:600;">✔ Saved cover:</span>
                                <span id="modal_coverStatusName" style="font-family:monospace; margin-left:4px;"></span>
                            </div>

                            <div id="modal_coverBuilder" style="margin-top:14px; border:1px solid #ddd; border-radius:6px; padding:10px; background:#fff;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; gap:8px; flex-wrap:wrap;">
                                <div style="font-weight:600;">Cover Builder</div>
                            </div>
                            <div style="display:grid; grid-template-columns: 340px 1fr; gap:12px; align-items:start;">
                                <div id="coverBuilderControls" style="border:1px solid #ccc; border-radius:4px; padding:10px; background:#f9f9f9;">
                                    <div style="display:flex; justify-content:space-between; align-items:center; gap:6px; margin-bottom:6px;">
                                        <div style="font-weight:600;">Element Controls</div>
                                    </div>
                                    <div style="display:flex; flex-direction:column; gap:8px; font-size:0.85em; color:#555;">
                                        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                            <select id="coverAddElementSelect" class="form-control form-control-sm" style="width:140px; min-width:120px;">
                                                <option value="text">text</option>
                                                <option value="image">image</option>
                                                <option value="line">line</option>
                                                <option value="rect">rectangle</option>
                                                <option value="triangle">triangle</option>
                                                <option value="circle">circle</option>
                                                <option value="oval">oval</option>
                                            </select>
                                            <button id="coverAddElementBtn" class="btn btn-primary btn-sm" style="padding:4px 10px;" onclick="HOACoverEditor.forElement(this).actions.addSelectedCoverElement()" disabled>Add</button>
                                        </div>
                                        <div id="coverElementListRow" style="display:block; position:relative;">
                                            <div id="coverElementTreeShell" style="border:1px solid #ced4da; border-radius:4px; overflow:hidden; position:relative; transition:max-height 0.15s ease;">
                                                <div id="coverElementTree" style="max-height:200px; overflow:auto; padding:4px 40px 4px 4px; font-size:0.9em;">
                                                </div>
                                                <div id="coverElementSelectOverlay" onclick="HOACoverEditor.forElement(this).actions.toggleCoverElementList()" style="position:absolute; top:0; right:0; bottom:0; width:28px; display:flex; align-items:center; justify-content:center; pointer-events:auto; cursor:pointer; background:#d9d9d9; z-index:2;">
                                                    <span aria-hidden="true" id="coverElementInlineChevron" style="font-size:24px; line-height:1; color:#666;">▾</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:6px;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">X</label>
                                                <input id="coverInputX" type="number" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('x', this.value)">
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Y</label>
                                                <input id="coverInputY" type="number" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('y', this.value)">
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Z-layer</label>
                                                <input id="coverInputZ" type="number" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('z', this.value)">
                                            </div>
                                        </div>
                                        <div style="display:grid; grid-template-columns:1.25fr auto 1.25fr 1.15fr; gap:2px; align-items:end;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Width</label>
                                                <input id="coverInputW" type="number" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('width', this.value)">
                                            </div>
                                            <div style="display:flex; align-items:center; justify-content:center; margin-top:20px;">
                                                <button id="coverAspectToggle" class="btn btn-light btn-sm" type="button" onclick="HOACoverEditor.forElement(this).actions.toggleCoverAspectLock()" title="Toggle aspect ratio lock" style="padding:4px 2px; min-width:32px;">
                                                    <span id="coverAspectIcon">🔗</span>
                                                </button>
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Height</label>
                                                <input id="coverInputH" type="number" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('height', this.value)">
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Scale</label>
                                                <input id="coverInputScale" type="number" step="0.05" min="0.01" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('scale', this.value)">
                                            </div>
                                        </div>
                                        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                            <span style="font-weight:600;">Transform</span>
                                            <button class="btn btn-light btn-sm" style="width:28px; height:28px; padding:0; display:flex; align-items:center; justify-content:center;" title="Flip horizontally" onclick="HOACoverEditor.forElement(this).actions.flipCoverElement('x')"><span class="material-icons" aria-hidden="true" style="font-size:18px; line-height:1;">flip</span></button>
                                            <button class="btn btn-light btn-sm" style="width:28px; height:28px; padding:0; display:flex; align-items:center; justify-content:center;" title="Flip vertically" onclick="HOACoverEditor.forElement(this).actions.flipCoverElement('y')"><span class="material-icons" aria-hidden="true" style="font-size:18px; line-height:1; display:inline-block; transform: rotate(90deg);">flip</span></button>
                                            <button class="btn btn-light btn-sm" style="width:28px; height:28px; padding:0; display:flex; align-items:center; justify-content:center;" title="Rotate 90° clockwise" onclick="HOACoverEditor.forElement(this).actions.rotateCoverElement()"><span class="material-icons" aria-hidden="true" style="font-size:18px; line-height:1;">rotate_right</span></button>
                                            <span style="display:inline-block; width:1px; height:22px; background:#ccc; margin:0 6px;"></span>
                                            <button class="btn btn-outline-primary btn-sm" style="height:28px; padding:0 8px; display:flex; align-items:center; gap:4px;" title="Replace cover photo" onclick="HOACoverEditor.forElement(this).actions.changeCoverPhoto()">
                                                <i class="far fa-image" aria-hidden="true"></i>
                                                <span style="font-size:12px;">Change Photo</span>
                                            </button>
                                        </div>
                                        <div id="coverInlinePhotoChooser" style="display:none; border:1px solid #ddd; border-radius:6px; background:#fff; margin-top:8px;">
                                            <div style="display:flex; align-items:center; justify-content:space-between; padding:8px 10px; border-bottom:1px solid #eee; background:#fff;">
                                                <div style="font-weight:600; font-size:0.85em;">Choose Photo</div>
                                                <div style="display:flex; gap:6px; align-items:center;">
                                                    <button class="btn btn-light btn-sm" type="button" style="padding:2px 8px; font-size:11px;" onclick="HOACoverEditor.forElement(this).actions.refreshInlineCoverPhotoChooser()">Refresh</button>
                                                    <button class="btn btn-light btn-sm" type="button" style="padding:2px 8px; font-size:11px;" onclick="HOACoverEditor.forElement(this).actions.toggleInlineCoverPhotoChooser(false)">Close</button>
                                                </div>
                                            </div>
                                            <div id="coverInlinePhotoChooserGrid" style="max-height:260px; overflow:auto; padding:8px; background:#fff;"></div>
                                        </div>
                                        <div style="display:flex; flex-direction:column; gap:6px;">
                                            <div>
                                                <hr style="margin:8px 0 6px;">
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Color</label>
                                                <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                                                    <div style="display:flex; gap:4px; align-items:center;">
                                                        <button id="coverColorModeFill" type="button" class="btn btn-light btn-sm" style="width:32px; height:32px; padding:0; display:flex; align-items:center; justify-content:center; background:#f8f9fa;" title="Fill color" onclick="HOACoverEditor.forElement(this).actions.setCoverColorMode('fill')"><i class="fas fa-fill-drip" style="color:#222; font-size:16px;"></i></button>
                                                        <button id="coverColorModeStroke" type="button" class="btn btn-light btn-sm" style="width:32px; height:32px; padding:0; display:flex; align-items:center; justify-content:center; background:#f8f9fa;" title="Stroke color" onclick="HOACoverEditor.forElement(this).actions.setCoverColorMode('stroke')"><i class="far fa-square" style="color:#222; font-size:19px;"></i></button>
                                                    </div>
                                                    <span style="display:inline-block; width:1px; height:24px; background:#ccc; margin:0 6px;"></span>
                                                    <input id="coverInputColor" type="color" class="form-control form-control-sm" style="width:60px; padding:0;" title="Select any color" oninput="HOACoverEditor.forElement(this).actions.syncCoverHexField(this.value)" onchange="HOACoverEditor.forElement(this).actions.handleCoverColorInputChange(this.value)">
                                                    <input id="coverInputColorHex" type="text" class="form-control form-control-sm" style="width:84px; font-family:monospace;" maxlength="7" spellcheck="false" autocomplete="off" placeholder="#RRGGBB" title="Hex color, such as #5FB336" aria-label="Hex color" onchange="HOACoverEditor.forElement(this).actions.handleCoverHexInputChange(this)">
                                                    <div style="display:flex; align-items:center; gap:6px; flex:1 1 auto; flex-wrap:wrap;">
                                                        <div id="coverColorSwatches" style="display:flex; gap:4px; flex-wrap:wrap; flex:1 1 auto;"></div>
                                                        <div style="display:flex; align-items:center; gap:4px; min-width:140px;">
                                                            <label style="margin:0; font-weight:bold; font-size:0.8em;">Stroke Width</label>
                                                            <input id="coverInputStrokeWidth" type="number" min="0" step="0.5" class="form-control form-control-sm" style="width:70px;" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('strokeWidth', this.value)">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div style="display:grid; grid-template-columns:auto 1fr auto; gap:6px; align-items:center;">
                                                <span style="font-weight:bold; font-size:0.8em;">Opacity</span>
                                                <input id="coverInputOpacity" type="range" min="0" max="100" step="1" class="form-control-range" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('opacity', this.value)">
                                                <div style="display:flex; align-items:center; gap:4px;">
                                                    <input id="coverInputOpacityNumber" type="number" min="0" max="100" step="1" class="form-control form-control-sm" style="width:70px;" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('opacity', this.value)">
                                                    <span style="font-weight:bold; font-size:0.8em;">%</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div id="coverTextControls" style="display:contents;">
                                        <hr style="margin:8px 0 6px;">
                                        <div style="display:grid; grid-template-columns:1.85fr 0.7fr 1.45fr; gap:6px;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Family</label>
                                                <select id="coverInputFontFamily" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementFont('family', this.value)"></select>
                                            </div>
                        
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Size</label>
                                                <input id="coverInputFontSize" type="number" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementFont('size', this.value)">
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;" title="Distance between baselines of wrapped lines. Leave empty for automatic leading (1.2 &times; font size).">Leading</label>
                                                <input id="coverInputLeading" type="number" min="0" step="0.1" class="form-control form-control-sm" placeholder="Auto" title="Distance between baselines of wrapped lines. Leave empty for automatic leading (1.2 &times; font size)." onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('leading', this.value)">
                                            </div>
                                        </div>
                                        <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:6px;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Weight</label>
                                                <select id="coverInputFontWeight" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementFont('weight', this.value)">
                                                    <option value="normal">normal</option>
                                                    <option value="bold">bold</option>
                                                    <option value="600">600</option>
                                                    <option value="700">700</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Style</label>
                                                <select id="coverInputFontStyle" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementFont('style', this.value)">
                                                    <option value="normal">normal</option>
                                                    <option value="italic">italic</option>
                                                    <option value="oblique">oblique</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Align</label>
                                                <select id="coverInputAlign" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('align', this.value)">
                                                    <option value="left">left</option>
                                                    <option value="center">center</option>
                                                    <option value="right">right</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div>
                                            <label for="coverInputFitMode" style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Text Fitting</label>
                                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                            <select id="coverInputFitMode" class="form-control form-control-sm" style="flex:1; min-width:150px;" aria-describedby="coverFitHelp coverFitStatus" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('fitMode', this.value)">
                                                <option value="">Default (legacy)</option>
                                                <option value="wrap">Wrap only</option>
                                                <option value="shrink">Wrap &amp; shrink</option>
                                                <option value="line">Single line &amp; shrink</option>
                                                <option value="grow">Single line &amp; grow/shrink</option>
                                                <option value="sandwich">Single Line Sandwich</option>
                                            </select>
                                            <label style="margin:0; font-size:0.8em; white-space:nowrap;" title="Keep the baseline at its position when checked. Text may grow above the box; width and space below the baseline still limit fitting. Moving the text box moves the baseline with it.">
                                                <input id="coverInputBaselineFixed" type="checkbox" disabled onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('baselineFixed', this.checked)"> Keep baseline fixed
                                            </label>
                                            </div>
                                            <small id="coverFitHelp" class="text-muted">Font Size is the design size. Fitting uses the text box width and height.</small>
                                            <small id="coverFitStatus" role="status" aria-live="polite" style="display:block;"></small>
                                        </div>
                                        <div>
                                            <div style="display:flex; align-items:center; justify-content:space-between; gap:6px;">
                                                <label for="coverInputText" style="font-weight:600; margin:0;" title="Clear the override to restore the publication value or original artwork text the next time the template loads.">Text (clear to restore on next load)</label>
                                                <div style="display:flex; align-items:center; gap:8px;">
                                                    <div id="coverTextCase" role="group" aria-label="Text case" style="display:flex; gap:2px;">
                                                        <button type="button" class="btn btn-light btn-sm" data-text-case="capital" aria-pressed="false" style="padding:0 6px; font-weight:600; font-size:0.8em; line-height:1.6;" title="Capital Case: capitalize the first letter of each word (click again to turn off)" aria-label="Capital Case: capitalize the first letter of each word (click again to turn off)" onclick="HOACoverEditor.forElement(this).actions.setCoverTextCase('capital')">Aa</button>
                                                        <button type="button" class="btn btn-light btn-sm" data-text-case="upper" aria-pressed="false" style="padding:0 6px; font-weight:600; font-size:0.8em; line-height:1.6;" title="Upper Case: show all letters as capitals (click again to turn off)" aria-label="Upper Case: show all letters as capitals (click again to turn off)" onclick="HOACoverEditor.forElement(this).actions.setCoverTextCase('upper')">AA</button>
                                                    </div>
                                                    <div id="coverContainerAlign" role="group" aria-label="Align text box with its container" style="display:none; gap:2px;">
                                                        <button type="button" class="btn btn-light btn-sm" style="padding:0 6px;" title="Align text box with its container's left edge" aria-label="Align text box with its container's left edge" onclick="HOACoverEditor.forElement(this).actions.alignCoverTextToContainer('left')"><i class="fas fa-caret-left" aria-hidden="true"></i></button>
                                                        <button type="button" class="btn btn-light btn-sm" style="padding:0 6px;" title="Center text box on its container" aria-label="Center text box on its container" onclick="HOACoverEditor.forElement(this).actions.alignCoverTextToContainer('center')"><i class="fas fa-caret-down" aria-hidden="true"></i></button>
                                                        <button type="button" class="btn btn-light btn-sm" style="padding:0 6px;" title="Align text box with its container's right edge" aria-label="Align text box with its container's right edge" onclick="HOACoverEditor.forElement(this).actions.alignCoverTextToContainer('right')"><i class="fas fa-caret-right" aria-hidden="true"></i></button>
                                                    </div>
                                                </div>
                                            </div>
                                            <textarea id="coverInputText" rows="2" class="form-control form-control-sm" onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField('text', this.value)"></textarea>
                                        </div>
                                        </div>
                                    </div>
                                </div>
                                <div style="display:flex; flex-direction:column; gap:10px; width:100%; overflow:hidden;">
                                    <div style="width:100%; max-width:100%; border:1px solid #ccc; border-radius:4px; background:#fff; display:flex; flex-direction:column; overflow:hidden; box-sizing:border-box;">
                                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; font-weight:600; font-size:0.9em; padding:8px 10px; border-bottom:1px solid #eee; background:#fff;">
                                            <span>Edit Cover</span>
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <span id="coverPreviewZoomLabel" style="font-size:0.85em; color:#555; min-width:44px; text-align:right;">100%</span>
                                                <button type="button" aria-label="Zoom out" title="Zoom out" onclick="HOACoverEditor.forElement(this).actions.adjustCoverPreviewZoom(-0.1)" style="border:1px solid #d0d0d0; background:#f8f9fa; border-radius:4px; width:30px; height:30px; display:flex; align-items:center; justify-content:center; padding:0;">
                                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                        <circle cx="11" cy="11" r="7" stroke="#444" stroke-width="2" />
                                                        <line x1="20" y1="20" x2="15.65" y2="15.65" stroke="#444" stroke-width="2" stroke-linecap="round" />
                                                        <line x1="8" y1="11" x2="14" y2="11" stroke="#444" stroke-width="2" stroke-linecap="round" />
                                                    </svg>
                                                </button>
                                                <button type="button" aria-label="Zoom in" title="Zoom in" onclick="HOACoverEditor.forElement(this).actions.adjustCoverPreviewZoom(0.1)" style="border:1px solid #d0d0d0; background:#f8f9fa; border-radius:4px; width:30px; height:30px; display:flex; align-items:center; justify-content:center; padding:0;">
                                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                        <circle cx="11" cy="11" r="7" stroke="#444" stroke-width="2" />
                                                        <line x1="20" y1="20" x2="15.65" y2="15.65" stroke="#444" stroke-width="2" stroke-linecap="round" />
                                                        <line x1="11" y1="8" x2="11" y2="14" stroke="#444" stroke-width="2" stroke-linecap="round" />
                                                        <line x1="8" y1="11" x2="14" y2="11" stroke="#444" stroke-width="2" stroke-linecap="round" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </div>
                                        <div id="coverBuilderPreview" style="width:100%; max-width:100%; background:#fafafa; min-height:220px; display:flex; align-items:center; justify-content:center; position:relative; overflow:hidden; box-sizing:border-box;">
                                        <span style="color:#888; font-size:0.9em;">Preview will render after a cover template is selected.</span>
                                        </div>
                                    </div>
                                        <!-- Raster export-format choice retired from the UI: covers save as SVG and PDF, and the raster
                                             image Word/HTML publishing needs is still produced at the default quality (jpeg-high).
                                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                            <label for="coverExportFormatSelect" style="margin:0; font-size:0.85em; color:#555;">Raster format</label>
                                            <select id="coverExportFormatSelect" class="form-control form-control-sm" style="width:150px; min-width:140px;" onchange="HOACoverEditor.forElement(this).actions.handleCoverExportFormatChange(this.value)">
                                                <option value="png-24">PNG-24 (lossless)</option>
                                                <option value="jpeg-medium">JPEG – Medium</option>
                                                <option value="jpeg-medium-high">JPEG – Medium-High</option>
                                                <option value="jpeg-high">JPEG – High</option>
                                            </select>
                                            <span style="font-size:0.8em; color:#555;">PDF and SVG saved automatically</span>
                                        </div>
                                        -->
                                        <!-- Shared by the front and back builders (the back clones this row); buttons act on their own design. -->
                                        <div data-cover-save-controls style="display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap; align-items:center; margin-bottom:8px;">
                                            <img id="coverComposeSpinner" src="<?php echo $url_path_kit_images; ?>processing.gif" alt="Processing" style="display:none; width:27px; height:27px;" />
                                            <button type="button" id="coverSaveTemplateButton" class="dialog-button" title="Save this design as a template you can reuse for covers of your other documents." onclick="saveCoverDesignAsTemplate(HOACoverEditor.forElement(this))">Save as Template</button>
                                            <button type="button" id="coverSaveDesignButton" class="dialog-button" title="Save this design for this document and update its cover PDF." onclick="saveCoverDesign(HOACoverEditor.forElement(this))">Save</button>
                                        </div>
                                        <!-- Per-format downloads retired from the UI in favor of Download Cover PDF (front and back).
                                        <div data-cover-output-controls style="display:flex; gap:3px; justify-content:flex-end; flex-wrap:wrap; align-items:center; margin-bottom:0;">
                                            <label style="margin:0; font-size:0.85em; color:#555;">Download cover</label>
                                            <button id="coverDownloadPdfBtn" class="dialog-button" style="padding:2px 4px; display:flex; align-items:center; gap:3px; min-width:60px; font-size:0.75em;" title="For printed version of document. Excellent quality." onclick="downloadCoverAsset('pdf')">
                                                <i class="fas fa-download" aria-hidden="true"></i><span style="padding-left:3px;">PDF</span>
                                            </button>
                                            <button id="coverDownloadSvgBtn" class="dialog-button" style="padding:2px 4px; display:flex; align-items:center; gap:3px; min-width:60px; font-size:0.75em;" title="For Web version or for inserting into a Word document. Excellent quality." onclick="downloadCoverAsset('svg')">
                                                <i class="fas fa-download" aria-hidden="true"></i><span style="padding-left:3px;">SVG</span>
                                            </button>
                                            <button id="coverDownloadJpgBtn" class="dialog-button" style="padding:2px 4px; display:flex; align-items:center; gap:3px; min-width:60px; font-size:0.75em;" title="For Web version. Good quality." onclick="downloadCoverAsset('jpg')">
                                                <i class="fas fa-download" aria-hidden="true"></i><span style="padding-left:3px;">JPG</span>
                                            </button>
                                            <button id="coverDownloadPngBtn" class="dialog-button" style="padding:2px 4px; display:flex; align-items:center; gap:3px; min-width:60px; font-size:0.75em;" title="For Web version. Good quality." onclick="downloadCoverAsset('png')">
                                                <i class="fas fa-download" aria-hidden="true"></i><span style="padding-left:3px;">PNG</span>
                                            </button>
                                        </div>
                                        -->
                                </div>
                            </div>
                        </div>
                            <div style="margin-top:12px;">
                                <label style="display:flex; align-items:center; gap:6px; font-size:0.9em; font-weight:600;">
                                    <input type="checkbox" id="modal_coverBackEnabled" aria-controls="publicationCoverBackPanel" aria-expanded="false" onchange="handleCoverBackEnabledToggle(this.checked)">
                                    Include cover back
                                </label>
                                <div style="font-size:0.8em; color:#555; margin-bottom:8px;">
                                    Design the back below and save it with its Save button or with Save Publication Properties. Unchecking keeps the design.
                                    PDF and HTML publishing include Front, Back, then document content. For PDF, both graphics must have the same page size.
                                    Other publication formats and duplex alignment controls do not yet support the back.
                                </div>
                                <div id="publicationCoverBackPanel" hidden>
                                    <div style="font-weight:600; margin-bottom:8px;">Cover Back</div>
                                    <div style="display:flex; gap:8px; margin-bottom:8px;">
                                        <button type="button" class="dialog-button" onclick="openCoverTemplateBrowser(publicationCoverBackEditor)">Select Back Template</button>
                                        <button type="button" class="dialog-button" onclick="clearCoverBackSelection()">Clear Back</button>
                                    </div>
                                    <div id="coverBackStatusBar" style="display:none; margin-bottom:8px; padding:6px 10px; border-radius:4px; font-size:0.82em; background:#eef6ee; border:1px solid #b2d9b2; color:#2a6a2a;">
                                        <span id="coverBackStatusLabel" style="font-weight:600;">✔ Saved back:</span>
                                        <span id="coverBackStatusName" style="font-family:monospace; margin-left:4px;"></span>
                                    </div>
                                    <div id="coverBackLoadStatus" role="status" style="font-size:0.85em; margin-bottom:8px;"></div>
                                    <div id="back_modal_coverPickerContainer" data-cover-control="modal_coverPickerContainer" style="display:none; margin-bottom:10px; max-height:420px; overflow:auto;"></div>
                                    <div id="coverBackEditorMount"></div>
                                </div>
                            </div>
                            <div style="display:flex; justify-content:flex-end; align-items:center; gap:8px; flex-wrap:wrap; margin-top:12px;">
                                <span style="font-size:0.8em; color:#555;">The front cover, followed by the back when included.</span>
                                <img id="coverPdfDownloadSpinner" src="<?php echo $url_path_kit_images; ?>processing.gif" alt="Processing" style="display:none; width:27px; height:27px;" />
                                <button type="button" id="coverPdfDownloadBtn" class="dialog-button" title="Download the saved cover as one PDF: the front, followed by the back when included. Save each design first." onclick="downloadCoverPdf()">
                                    <i class="fas fa-download" aria-hidden="true"></i> Download Cover PDF
                                </button>
                            </div>
                        </div>
                </div>
                </div>
            </div>
            </div>
        `;
    }

    function handleCoverBackEnabledToggle(checked) {
        const panel = document.getElementById('publicationCoverBackPanel');
        const checkbox = document.getElementById('modal_coverBackEnabled');
        if (panel) panel.hidden = !checked;
        if (checkbox) checkbox.setAttribute('aria-expanded', String(checked));
    }

    function clearCoverBackSelection() {
        publicationCoverBackEditor.reset();
        publicationCoverBackEditor.actions.renderCoverElementList();
        publicationCoverBackEditor.actions.renderCoverOverlay(null);
        document.getElementById('coverBackLoadStatus').textContent = 'No back template selected.';
        updateCoverBackStatusLabel('');
    }

    // Names the back's template above the back editor, as the front's bar names its saved cover. The back's own
    // files have generated names, so the template it was made from is the meaningful name.
    function updateCoverBackStatusLabel(templateUrl) {
        const bar = document.getElementById('coverBackStatusBar');
        const label = document.getElementById('coverBackStatusLabel');
        const nameEl = document.getElementById('coverBackStatusName');
        if (!bar || !label || !nameEl) return;
        if (!templateUrl) {
            bar.style.display = 'none';
            nameEl.textContent = '';
            return;
        }
        const name = coverFileNameFromUrl(templateUrl);
        const saved = (fullYamlObjectForModal?.cover_pages || []).find(page => page?.id === 'back');
        const isSaved = !!saved?.output_svg && !!saved.template && coverFileNameFromUrl(saved.template) === name;
        label.textContent = isSaved ? '✔ Saved back:' : 'Selected back:';
        bar.style.background = isSaved ? '#eef6ee' : '#f5f5f5';
        bar.style.borderColor = isSaved ? '#b2d9b2' : '#ccc';
        bar.style.color = isSaved ? '#2a6a2a' : '#333';
        nameEl.textContent = name;
        bar.style.display = '';
    }

    function resolveCoverBackAssetUrl(asset, publicationName = getLastPublicationSelection()?.publicationName) {
        if (!asset?.startsWith('cover/')) return asset;
        if (!publicationName) throw new Error('Select a publication before loading its cover-back artwork.');
        const context = getCoverRuntimeContext();
        const area = context.isAuthorMode ? 'authorfiles' : 'userfiles';
        const folder = context.isAuthorMode ? 'templates' : 'documents';
        return `${window.location.origin}/docs_factory/${area}/${encodeURIComponent(context.fileUserId)}/${folder}/${encodeURIComponent(publicationName)}/${asset}`;
    }

    async function persistCoverBackAssets(yamlData, publicationName, assnId) {
        const editor = publicationCoverBackEditor;
        const isCurrent = editor.sessionGuard();
        const page = HOACoverPages.readBack(yamlData);
        if (!page?.template || !editor.state.background?.dataUrl || editor.state.loadError) {
            throw new Error('Load a valid cover-back design before saving.');
        }
        setPublicationSaveStatus('Checking the cover back…');
        await runPublicationSaveCheck('Checking the cover back',
            signal => editor.actions.applyCoverTextFromDialog({ signal }));
        if (!isCurrent()) throw new Error('The cover-back editor changed during saving. Please save again.');
        HOACoverPages.saveBack(yamlData, editor, true);
        const elements = JSON.parse(JSON.stringify(editor.state.elements));
        const designSnapshot = JSON.stringify(HOACoverPages.snapshot(editor));
        const designIsCurrent = () => isCurrent() &&
            JSON.stringify(HOACoverPages.snapshot(editor)) === designSnapshot;
        const mergedSvg = sanitizeMergedSvgString(
            await editor.actions.buildMergedSvg(editor.state.background, elements, true));
        if (!isCurrent()) throw new Error('The cover-back editor changed during saving. Please save again.');
        if (!mergedSvg) throw new Error('The cover-back artwork could not be prepared. Reload its template and try again.');
        const digest = Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',
            new TextEncoder().encode(mergedSvg))), byte => byte.toString(16).padStart(2, '0')).join('');
        if (!designIsCurrent()) throw new Error('The cover-back design changed during export. Please save again.');
        // The back's files are named after its template, like the front's, and replaced in place when it changes.
        const outputName = coverBackOutputName(page.template, yamlData);
        const savedName = String(page.output_svg || '').split('/').pop().replace(/\.svg$/i, '');
        if (page.output_digest === digest && savedName === outputName && page.output_modified &&
            page.output_svg && page.output_pdf && page.output_png) {
            const assets = await Promise.all([page.output_svg, page.output_pdf, page.output_png].map(url =>
                hoaFetch(resolveCoverBackAssetUrl(url, publicationName), {
                    method: 'HEAD',
                    credentials: 'same-origin',
                    cache: 'no-store'
                })));
            if (!designIsCurrent()) throw new Error('The cover-back design changed during export. Please save again.');
            // A back saved and then abandoned with Cancel overwrites these files, so the files must still be the ones
            // this record describes; the server's modification time is compared, not the browser's clock.
            const unchanged = assets[0].headers.get('last-modified') === page.output_modified;
            if (unchanged && assets.every(asset => asset.ok && !/json|html/i.test(asset.headers.get('content-type') || ''))) return;
            console.warn('Saved back files are missing or were replaced; regenerating the cover back.');
        }
        const template = parseCoverTemplateLocation(page.template);
        setPublicationSaveStatus(`Writing ${outputName}.svg, .pdf, .png, and .jpg…`);
        const response = await hoaFetch(COVER_COMPOSE_API, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                template_source: template.source,
                template_name: template.name,
                publication: publicationName,
                assn_id: assnId,
                output_name: `${outputName}.png`,
                export_format: 'png',
                force_overwrite: true,
                portable_svg: true,
                merged_svg: mergedSvg,
                elements,
                photo_path: page.photo_path,
                photo_href: page.photo_href
            })
        });
        const responseText = await response.text();
        let result;
        try {
            result = JSON.parse(responseText);
        } catch (error) {
            console.error('Cover-back export returned invalid JSON', response.status, responseText.slice(0, 200));
            throw new Error(`The cover-back export returned an invalid response (HTTP ${response.status}). Please try saving again; check the server log if the problem persists.`);
        }
        if (!response.ok || !result?.success || !result.svg || !result.pdf || !result.png) {
            throw new Error(result?.error || 'The cover back could not be exported completely. Publication Properties were not saved.');
        }
        if (!designIsCurrent()) {
            throw new Error('The cover-back design changed during export. Please save again.');
        }
        const savedPage = yamlData.cover_pages.find(item => item.id === 'back');
        const relativeAsset = url => {
            const name = new URL(url, window.location.origin).pathname.split('/').pop();
            try {
                return 'cover/' + decodeURIComponent(name);
            } catch (_e) {
                return 'cover/' + name;
            }
        };
        savedPage.output_svg = relativeAsset(result.svg);
        savedPage.output_pdf = relativeAsset(result.pdf);
        savedPage.output_png = relativeAsset(result.png);
        savedPage.output_path = savedPage.output_png;
        savedPage.output_digest = digest;
        // The server's time for the file just written, so a later reuse check can tell whether it was replaced.
        const written = await hoaFetch(resolveCoverBackAssetUrl(savedPage.output_svg, publicationName), {
            method: 'HEAD',
            credentials: 'same-origin',
            cache: 'no-store'
        }).catch(() => null);
        savedPage.output_modified = written?.ok ? (written.headers.get('last-modified') || '') : '';
    }

    // The back's output name: its template's name, with " back" added if that is also the front's name, so the
    // two designs never overwrite each other.
    function coverBackOutputName(templateUrl, yamlData) {
        const stemOf = url => {
            let name = String(url || '').split('#')[0].split('?')[0].split('/').pop();
            try {
                name = decodeURIComponent(name);
            } catch (_e) {}
            return name.replace(/\.(svg|pdf|png|jpe?g)$/i, '').trim();
        };
        let stem = stemOf(templateUrl);
        if (!stem || /^cover-back-[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i.test(stem)) stem = 'Cover back';
        const frontEditor = typeof publicationCoverEditor !== 'undefined' ? publicationCoverEditor : null;
        const frontStems = [yamlData?.cover?.output_svg, yamlData?.cover?.output_pdf,
            frontEditor?.state?.savedSvgUrl
        ].map(stemOf).filter(Boolean).map(name => name.toLowerCase());
        return frontStems.includes(stem.toLowerCase()) ? `${stem} back` : stem;
    }

    async function initializeCoverBackEditor() {
        const editor = publicationCoverBackEditor;
        const panel = document.getElementById('publicationCoverBackPanel');
        const source = publicationCoverEditor.element('modal_coverBuilder');
        if (!panel || !source) throw new Error('The cover-back editor could not be initialized.');
        const builder = source.cloneNode(true);
        builder.querySelectorAll('[data-cover-output-controls]').forEach(node => node.remove());
        const nodes = [builder, ...builder.querySelectorAll('[id]')];
        nodes.forEach(node => {
            if (!node.id) return;
            node.setAttribute('data-cover-control', node.id);
            node.id = 'back_' + node.id;
        });
        builder.querySelectorAll('[for]').forEach(label => label.htmlFor = 'back_' + label.htmlFor);
        panel.querySelector('#coverBackEditorMount').replaceChildren(builder);
        editor.bind(panel);
        editor.actions.attachCoverUndoListeners();
        const page = HOACoverPages.readBack(fullYamlObjectForModal);
        const checkbox = document.getElementById('modal_coverBackEnabled');
        checkbox.checked = fullYamlObjectForModal.cover_back_enabled === true;
        handleCoverBackEnabledToggle(checkbox.checked);
        editor.actions.renderCoverElementList();
        editor.actions.renderCoverOverlay(null);
        if (page) await loadCoverBackDesign(page);
        else document.getElementById('coverBackLoadStatus').textContent = 'Select a template for the back design.';
    }

    async function loadCoverBackDesign(page) {
        const editor = publicationCoverBackEditor;
        editor.reset();
        editor.currentTemplate = resolveCoverBackAssetUrl(page.template);
        editor.savedTemplate = editor.currentTemplate;
        const loadingState = editor.state;
        editor.state.photoHref = page.photo_href || '';
        editor.state.photoLocalPath = page.photo_path || '';
        editor.state.photoId = page.photo_id || '';
        editor.state.authorOmitBylinePermission = !!page.author_omit_byline_permission;
        editor.state.aspectLocked = page.aspect_locked !== false;
        editor.state.exportFormat = page.export_format || 'jpeg-high';
        const status = document.getElementById('coverBackLoadStatus');
        if (!page.template) {
            status.textContent = 'No back template selected.';
            editor.actions.renderCoverElementList();
            editor.actions.renderCoverOverlay(null);
            return;
        }
        status.textContent = 'Loading cover back...';
        await editor.actions.updateCoverTemplatePreview();
        if (!editor.root || editor.state !== loadingState) return;
        if (!editor.state.background?.dataUrl && page.output_svg) {
            editor.currentTemplate = resolveCoverBackAssetUrl(page.output_svg);
            editor.savedTemplate = editor.currentTemplate;
            await editor.actions.updateCoverTemplatePreview();
            if (!editor.root || editor.state !== loadingState) return;
        }
        if (!editor.state.background?.dataUrl) {
            editor.state.loadError = true;
            status.textContent = 'The cover back could not be loaded. Select its template again before saving.';
            updateCoverBackStatusLabel('');
            return;
        }
        if (Array.isArray(page.elements) && page.elements.length) {
            editor.state.elements = normalizeCoverElements(JSON.parse(JSON.stringify(page.elements)));
            editor.state.selectedIds = [];
            editor.state.selectedId = '';
        }
        await editor.actions.applyCoverTextFromDialog();
        if (!editor.root || editor.state !== loadingState) return;
        editor.actions.renderCoverElementList();
        editor.actions.renderCoverOverlay(editor.state.background);
        editor.actions.resetCoverHistory();
        editor.actions.pushCoverHistory();
        editor.state.dirty = false;
        if (page.output_svg && page.output_pdf) editor.markDesignSaved('document');
        status.textContent = 'Back design loaded. Use Save Publication Properties to keep your changes.';
        updateCoverBackStatusLabel(page.template);
    }

    function initializePublicationDownloadPicker() {
        const panel = document.getElementById('modal_availableDownloads');
        const selection = getLastPublicationSelection();
        if (!panel || !selection?.selectedMdFile) return;
        document.getElementById('modal_downloadBaseName').value = selection.selectedMdFile.split('/').pop().replace(/\.md$/i, '');
        if (getCurrentModeForStorage() !== 'author') return;
        const entryPath = selection.selectedMdFile;
        const assnId = fields.assn_ID.value;
        const status = document.getElementById('modal_downloadStatus');
        const choose = document.getElementById('modal_chooseDownloadFiles');
        const prePublished = document.getElementById('modal_prePublished');
        const customize = document.getElementById('modal_customize');
        const allowAi = document.getElementById('modal_allowAiEnhancement');
        panel.onDeliveryChanged = () => {
            customize.disabled = prePublished.checked;
            allowAi.disabled = prePublished.checked || !customize.checked;
            document.getElementById('modal_customizationSettings').hidden = prePublished.checked;
            panel.hidden = !prePublished.checked;
            if (prePublished.checked) panel.onCustomizationChanged?.();
        };
        panel.onDeliveryChanged();
        panel.querySelectorAll('[data-publication-available-format]').forEach(input => {
            input.checked = false;
        });
        let formats = [];
        let busy = false;
        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = '.pdf,.docx';
        fileInput.multiple = true;
        panel.downloadRequest = async (operation, source = '', signal = undefined) => {
            const data = new FormData();
            data.append('action', 'publicationDownloadFiles');
            data.append('assn_ID', assnId);
            data.append('forceAuthorMode', 'true');
            data.append('publicationEntryPath', entryPath);
            data.append('operation', operation);
            if (source) {
                if (Array.isArray(source)) source.forEach(file => data.append('downloadFiles[]', file, file.name));
                else data.append('sourceFilePath', source);
            }
            const response = await hoaFetch(window.HOA_CONFIG?.url_path_file_utils || '../docs_factory/utilities/file_functions.php', {
                method: 'POST',
                body: data,
                signal
            });
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Cannot read publication downloads.');
            return result;
        };
        panel.applyDownloadStatus = result => {
            if (!panel.isConnected) return;
            formats = result.available_formats;
            panel.querySelector('#modal_downloadBaseName').value = result.base_name;
            panel.querySelectorAll('[data-publication-available-format]').forEach(input => {
                input.checked = formats.includes(input.value);
                input.disabled = false;
            });
        };
        const reportError = error => {
            console.error('Publication downloads:', error);
            status.textContent = error.message;
        };
        const browse = () => {
            if (busy) return;
            fileInput.value = '';
            fileInput.click();
        };
        fileInput.addEventListener('change', () => {
            const files = Array.from(fileInput.files || []);
            if (files.length && panel.isConnected) importFile(files);
        });
        const importFile = async source => {
            if (busy) return;
            busy = true;
            panel.downloadImportPending = true;
            choose.disabled = true;
            status.textContent = 'Copying download files…';
            try {
                const result = await panel.downloadRequest('upload', source);
                if (!panel.isConnected) return;
                panel.applyDownloadStatus(result);
                status.textContent = 'Available: ' + formats.map(format => format === 'pdf' ? 'PDF' : 'Word').join(', ') +
                    '. Original files were not changed. Save Publication Properties, then repackage/resubmit to update the catalog.';
            } catch (error) {
                reportError(error);
                try {
                    panel.applyDownloadStatus(await panel.downloadRequest('status'));
                } catch (refreshError) {
                    reportError(new Error(error.message + ' ' + refreshError.message));
                }
            } finally {
                panel.downloadImportPending = false;
                busy = false;
                choose.disabled = false;
            }
        };
        panel.onCustomizationChanged = async () => {
            if (!prePublished.checked) return;
            try {
                panel.applyDownloadStatus(await panel.downloadRequest('status'));
                if (panel.isConnected && prePublished.checked && !formats.length) {
                    status.textContent = 'Select at least one PDF (.pdf) or Word (.docx) file using Choose/replace download files.';
                }
            } catch (error) {
                reportError(error);
            }
        };
        choose.addEventListener('click', browse);
        panel.downloadRequest('status').then(result => {
            if (!panel.isConnected) return;
            panel.applyDownloadStatus(result);
            if (prePublished.checked && !formats.length) {
                status.textContent = 'Select at least one PDF (.pdf) or Word (.docx) file using Choose/replace download files.';
            }
        }).catch(reportError);
    }

    /**
     * Initialize the publication properties form with existing data
     */
    async function initializePublicationPropertiesForm(yamlData) {
        console.log('🔧 Initializing publication properties form with data:', yamlData);

        if (!yamlData) return;

        const allowAiEnhancement = document.getElementById('modal_allowAiEnhancement');
        if (allowAiEnhancement) allowAiEnhancement.checked = yamlData.allow_ai_enhancement !== false;

        const prePublished = document.getElementById('modal_prePublished');
        if (prePublished) {
            prePublished.checked = yamlData.customized === false;
            document.getElementById('modal_customize').checked = yamlData.customize !== false;
        }

        const availableFormats = getPublicationAvailableFormats(yamlData);
        document.querySelectorAll('[data-publication-available-format]').forEach(input => {
            input.checked = availableFormats.includes(input.value);
        });
        initializePublicationDownloadPicker();

        const specialCheckbox = document.getElementById('modal_specialTemplate');
        if (specialCheckbox) {
            const special = yamlData.specialPublication || {};
            specialCheckbox.checked = !!special.enabled;
            specialCheckbox.disabled = !!special.internal;
            specialCheckbox.setAttribute('aria-expanded', String(specialCheckbox.checked));
            document.getElementById('modal_specialPanel').hidden = !specialCheckbox.checked;
            document.getElementById('modal_specialInternalNotice').hidden = !special.internal;
            document.getElementById('modal_specialLabel').value = special.label || '';
            document.getElementById('modal_specialDescription').value = special.description || '';
        }

        // Populate text input fields with existing data
        const textFields = [{
                yamlKey: 'title',
                modalId: 'modal_yamlTitle'
            },
            {
                yamlKey: 'subtitle',
                modalId: 'modal_yamlSubtitle'
            },
            {
                yamlKey: 'firm',
                modalId: 'modal_yamlFirm'
            },
            {
                yamlKey: 'description',
                modalId: 'modal_yamlDescription'
            },
            {
                yamlKey: 'author',
                modalId: 'modal_yamlAuthor'
            },
            {
                yamlKey: 'authorPrefix',
                modalId: 'modal_yamlAuthorPrefix'
            },
            {
                yamlKey: 'authorSuffix',
                modalId: 'modal_yamlAuthorSuffix'
            },
            {
                yamlKey: 'authorPosition',
                modalId: 'modal_yamlAuthorPosition'
            },
            {
                yamlKey: 'authorOrganization',
                modalId: 'modal_yamlAuthorOrganization'
            },
            {
                yamlKey: 'date',
                modalId: 'modal_yamlDate'
            },
            {
                yamlKey: 'accent_color',
                modalId: 'modal_accentColor'
            },
            {
                yamlKey: 'sectionHdgLabel',
                modalId: 'modal_sectionHdgLabel'
            },
            {
                yamlKey: 'sectionHdgSep',
                modalId: 'modal_sectionHdgSep'
            }
        ];

        // Prefer values from full YAML object if accent_color missing in the extracted subset
        if ((!yamlData.accent_color || yamlData.accent_color === '') && fullYamlObjectForModal && fullYamlObjectForModal.accent_color) {
            yamlData.accent_color = fullYamlObjectForModal.accent_color;
        }

        textFields.forEach(mapping => {
            const fieldElement = document.getElementById(mapping.modalId);
            if (fieldElement && yamlData[mapping.yamlKey] !== undefined && yamlData[mapping.yamlKey] !== null && yamlData[mapping.yamlKey] !== '') {
                fieldElement.value = yamlData[mapping.yamlKey];
                console.log(`📝 Set ${mapping.modalId} = "${yamlData[mapping.yamlKey]}"`);
            }
        });

        // Populate author preview/byline from saved values (author_byline/cover.byline)
        const previewEl = document.getElementById('modal_yamlAuthorPreview');
        if (previewEl) {
            const savedPreview = (
                yamlData.author_byline ||
                yamlData.byline ||
                (fullYamlObjectForModal && fullYamlObjectForModal.cover && fullYamlObjectForModal.cover.byline) ||
                (fullYamlObjectForModal && fullYamlObjectForModal.author_byline) ||
                ''
            );
            if (savedPreview) {
                previewEl.value = savedPreview;
            } else {
                updateAuthorPreview();
            }
        }

        // Always force a valid value into the accent color input so swatches
        // render immediately on open (browser color inputs default to #000000,
        // not empty, so the old empty-check guard was never the right approach).
        const accentEl = document.getElementById('modal_accentColor');
        if (accentEl) {
            const savedAccent = yamlData.accent_color ||
                (fullYamlObjectForModal && fullYamlObjectForModal.accent_color) ||
                ACCENT_DEFAULT;
            accentEl.value = /^#[0-9a-fA-F]{6}$/.test(savedAccent) ? savedAccent : ('#' + savedAccent.replace('#', '').slice(0, 6).padEnd(6, '0'));
            // Render swatches immediately now that the value is set
            updateAccentSwatches(false);
        }

        HOATemplateSettingsPreview.initialize(
            document.getElementById('modal_templateSettingsPreview'),
            window._publicationModalContext?.templateName,
            resolveYamlPathForMarkdown(window._publicationModalContext?.selectedMdFile || '')
        );
        // Cover template (stored separately, not a simple text field). Use last saved as fallback.
        // Prefer edited SVG if present, then template path. Never prefer output PNG (proof only).
        const reconstructedTpl = coverUrlFromMeta(yamlData.cover || {});
        publicationCoverEditor.currentTemplate = (
            (yamlData.cover && yamlData.cover.output_svg) ||
            yamlData.cover_output_svg ||
            yamlData.cover_template ||
            reconstructedTpl ||
            (fullYamlObjectForModal && fullYamlObjectForModal.cover && fullYamlObjectForModal.cover.output_svg) ||
            (fullYamlObjectForModal && fullYamlObjectForModal.cover_template) ||
            publicationCoverEditor.savedTemplate ||
            (publicationCoverEditor.state.savedSvgUrl || '')
        ).trim();
        publicationCoverEditor.currentTemplate = resolveDocumentCoverAssetUrl(publicationCoverEditor.currentTemplate);
        publicationCoverEditor.savedTemplate = resolveDocumentCoverAssetUrl(publicationCoverEditor.savedTemplate);
        if (!publicationCoverEditor.savedTemplate && publicationCoverEditor.currentTemplate) {
            publicationCoverEditor.savedTemplate = publicationCoverEditor.currentTemplate;
        }
        publicationCoverEditor.previewCleared = false;

        // Cover builder state (if present in YAML)
        const fileUtilsUrl = window.fileUtilsUrl || "<?php echo $url_path_file_utils; ?>";
        const coverAssetStem = (raw) => {
            if (!raw || typeof raw !== 'string') return '';
            try {
                const decoded = decodeURIComponent(raw.split('?')[0].split('/').pop() || '');
                return decoded.replace(/\.(svg|png|jpg|jpeg|pdf)$/i, '').trim().toLowerCase();
            } catch (_e) {
                return String(raw || '').replace(/\.(svg|png|jpg|jpeg|pdf)$/i, '').trim().toLowerCase();
            }
        };
        const buildServedPhotoUrl = (path) => {
            if (!path) return '';
            if (/^https?:/i.test(path) || path.startsWith('data:')) return path;
            const cleanPath = stripDocsFactoryPrefix(path);
            const ctx = getCoverRuntimeContext();
            return hoaRequestUrl(`${fileUtilsUrl}?action=getFile&assn_ID=${encodeURIComponent(ctx.fileUserId || '')}&path=${encodeURIComponent(cleanPath)}`);
        };

        const coverEnabled = (typeof yamlData.cover_enabled === 'boolean') ? yamlData.cover_enabled : (typeof yamlData.cover === 'boolean' ? yamlData.cover : true);
        setCheckboxValue('modal_coverEnabled', coverEnabled);
        ensureIsAuthorModeFunction();
        setCoverCollapse(coverEnabled);
        // Keep collapse state in sync with saved flag

        const normalizePossiblyEncodedPath = (raw) => {
            if (!raw || typeof raw !== 'string') return raw || '';
            let val = raw.trim();
            // Decode repeatedly to collapse accidental double encoding (%2520 -> %20 -> space)
            for (let i = 0; i < 3; i++) {
                try {
                    const dec = decodeURIComponent(val);
                    if (dec === val) break;
                    val = dec;
                } catch (_e) {
                    break;
                }
            }
            return val;
        };

        publicationCoverEditor.assetExistenceCache.clear();

        if (fullYamlObjectForModal && fullYamlObjectForModal.cover) {
            publicationCoverEditor.state.outputRasterUrl = fullYamlObjectForModal.cover.output_png || fullYamlObjectForModal.cover.output_jpg || '';
            publicationCoverEditor.state.outputRasterPngUrl = fullYamlObjectForModal.cover.output_png || '';
            publicationCoverEditor.state.outputRasterJpgUrl = fullYamlObjectForModal.cover.output_jpg || fullYamlObjectForModal.cover.output_jpeg || '';
            publicationCoverEditor.state.outputPath = fullYamlObjectForModal.cover.output_path || '';
            publicationCoverEditor.state.outputPdf = fullYamlObjectForModal.cover.output_pdf || '';
            publicationCoverEditor.state.outputPdfPath = fullYamlObjectForModal.cover.output_pdf_path || '';
            const storedPath = normalizePossiblyEncodedPath(fullYamlObjectForModal.cover.photo_path || fullYamlObjectForModal.cover.photo_local_path || '');
            const storedHref = normalizePossiblyEncodedPath(fullYamlObjectForModal.cover.photo_href || '');
            publicationCoverEditor.state.photoLocalPath = storedPath || '';
            // Prefer doc-local served URL when a path exists; otherwise fall back to stored href
            const docLocalHref = storedPath ? buildServedPhotoUrl(storedPath) : '';
            publicationCoverEditor.state.photoHref = resolveDocumentCoverAssetUrl(storedHref || docLocalHref);
            publicationCoverEditor.state.photoId = fullYamlObjectForModal.cover.photo_id || '';
            publicationCoverEditor.state.exportFormat = fullYamlObjectForModal.cover.export_format || publicationCoverEditor.state.exportFormat || 'jpeg-high';
            publicationCoverEditor.state.exportQuality = fullYamlObjectForModal.cover.export_quality || getExportQualityForFormat(publicationCoverEditor.state.exportFormat);
            publicationCoverEditor.state.authorOmitBylinePermission = !!(fullYamlObjectForModal.cover.author_omit_byline_permission || fullYamlObjectForModal.author_omit_byline_permission);
            publicationCoverEditor.state.savedSvgUrl = resolveDocumentCoverAssetUrl(fullYamlObjectForModal.cover.output_svg || publicationCoverEditor.state.savedSvgUrl);
            publicationCoverEditor.state.savedSvgPath = fullYamlObjectForModal.cover.output_svg_path || publicationCoverEditor.state.savedSvgPath;

            // If a raster/PDF output family doesn't match the currently saved SVG family,
            // treat it as stale and ignore it. This prevents old cover-example-1.png
            // values from resurfacing when the selected template is cover-example-2.svg.
            const currentSvgStem = coverAssetStem(publicationCoverEditor.state.savedSvgUrl || publicationCoverEditor.state.savedSvgPath);
            if (currentSvgStem) {
                if (publicationCoverEditor.state.outputRasterUrl && coverAssetStem(publicationCoverEditor.state.outputRasterUrl) !== currentSvgStem) {
                    publicationCoverEditor.state.outputRasterUrl = '';
                    publicationCoverEditor.state.outputRasterPngUrl = '';
                    publicationCoverEditor.state.outputRasterJpgUrl = '';
                }
                if (publicationCoverEditor.state.outputPath && coverAssetStem(publicationCoverEditor.state.outputPath) !== currentSvgStem) {
                    publicationCoverEditor.state.outputPath = '';
                }
                if (publicationCoverEditor.state.outputPdf && coverAssetStem(publicationCoverEditor.state.outputPdf) !== currentSvgStem) {
                    publicationCoverEditor.state.outputPdf = '';
                }
            }
            // If sibling PDF/JPG exist but weren't stored in YAML, derive them from the SVG URL/path
            const deriveSiblingAsset = (src, ext) => {
                if (!src) return '';
                try {
                    const u = new URL(src, window.location.origin);
                    const qPath = u.searchParams.get('path');
                    if (qPath) {
                        const candidate = qPath.replace(/\.svg(\?|$)/i, `.${ext}$1`);
                        const served = toServedCoverUrl(candidate) || candidate;
                        logCoverDebug('deriveSiblingAsset (query path)', {
                            src,
                            ext,
                            candidate,
                            served
                        });
                        return served;
                    }
                    const direct = src.replace(/\.svg(\?|$)/i, `.${ext}$1`);
                    const served = toServedCoverUrl(direct) || direct;
                    logCoverDebug('deriveSiblingAsset (direct)', {
                        src,
                        ext,
                        direct,
                        served
                    });
                    return served;
                } catch (_e) {
                    const direct = src.replace(/\.svg(\?|$)/i, `.${ext}$1`);
                    const served = toServedCoverUrl(direct) || direct;
                    logCoverDebug('deriveSiblingAsset (fallback)', {
                        src,
                        ext,
                        direct,
                        served
                    });
                    return served;
                }
            };
            if (!publicationCoverEditor.state.outputPdf && (publicationCoverEditor.state.savedSvgUrl || publicationCoverEditor.state.savedSvgPath)) {
                publicationCoverEditor.state.outputPdf = deriveSiblingAsset(publicationCoverEditor.state.savedSvgUrl || publicationCoverEditor.state.savedSvgPath, 'pdf');
            }
            if (!publicationCoverEditor.state.outputRasterUrl && (publicationCoverEditor.state.savedSvgUrl || publicationCoverEditor.state.savedSvgPath)) {
                const derivedJpg = deriveSiblingAsset(publicationCoverEditor.state.savedSvgUrl || publicationCoverEditor.state.savedSvgPath, 'jpg');
                publicationCoverEditor.state.outputRasterUrl = derivedJpg;
                publicationCoverEditor.state.outputRasterJpgUrl = derivedJpg;
            }
        } else {
            publicationCoverEditor.state.outputRasterUrl = '';
            publicationCoverEditor.state.outputRasterPngUrl = '';
            publicationCoverEditor.state.outputRasterJpgUrl = '';
            publicationCoverEditor.state.outputPath = '';
            publicationCoverEditor.state.outputPdf = '';
            publicationCoverEditor.state.outputPdfPath = '';
            publicationCoverEditor.state.photoHref = '';
            publicationCoverEditor.state.photoLocalPath = '';
            publicationCoverEditor.state.photoId = '';
            publicationCoverEditor.state.exportFormat = publicationCoverEditor.state.exportFormat || 'jpeg-high';
            publicationCoverEditor.state.exportQuality = getExportQualityForFormat(publicationCoverEditor.state.exportFormat);
            publicationCoverEditor.state.authorOmitBylinePermission = false;
            publicationCoverEditor.state.savedSvgUrl = '';
            publicationCoverEditor.state.savedSvgPath = '';
        }

        // Pre-cache normalized cover asset URLs so buttons enable immediately on open
        [publicationCoverEditor.state.savedSvgUrl, publicationCoverEditor.state.outputRasterUrl, publicationCoverEditor.state.outputRasterPngUrl, publicationCoverEditor.state.outputRasterJpgUrl, publicationCoverEditor.state.outputPdf]
        .map(normalizeCoverAssetUrl)
            .forEach((u) => rememberCoverAssetExistence(u, !!u));

        // If we have a doc-local photo, rebind background to it to avoid fallback to cover_templates
        const docLocalPhotoHref = publicationCoverEditor.state.photoHref || (publicationCoverEditor.state.photoLocalPath ? buildServedPhotoUrl(publicationCoverEditor.state.photoLocalPath) : '');
        if (docLocalPhotoHref && publicationCoverEditor.state.background && publicationCoverEditor.state.background.dataUrl) {
            coverRebuildBackgroundSvg(docLocalPhotoHref, null, 'reload-doc-local-photo');
        }

        updateCoverDownloadButtons();
        validateCoverDownloadSources();

        // Sync export format dropdown with state
        const exportSel = publicationCoverEditor.element('coverExportFormatSelect');
        if (exportSel) {
            exportSel.value = publicationCoverEditor.state.exportFormat || 'jpeg-high';
        }
        const omitChk = document.getElementById('modal_authorOmitBylinePermission');
        if (omitChk) omitChk.checked = !!publicationCoverEditor.state.authorOmitBylinePermission;
        updateBylinePermissionVisibility();
        // If permission is granted, default-hide the byline element in the list view
        if (publicationCoverEditor.state.authorOmitBylinePermission && Array.isArray(publicationCoverEditor.state.elements)) {
            const bylineEl = publicationCoverEditor.state.elements.find(e => (e.id || '').toLowerCase() === 'byline');
            if (bylineEl) {
                bylineEl.visible = false;
            }
        }

        updateCoverTemplateStatusLabel();

        // Refresh accent swatches after fields are set (accent input is already
        // assigned above, so this will render the correct palette immediately)
        updateAccentSwatches(false);
        renderCoverColorSwatches();

        // Show saved palette from YAML if present
        if (fullYamlObjectForModal && fullYamlObjectForModal.accent_palette) {
            renderPaletteInspector('modal_accentPaletteInspector', fullYamlObjectForModal.accent_palette, 'Palette saved in YAML');
        }

        // Handle checkboxes
        const checkboxFields = [{
                yamlKey: 'toc',
                modalId: 'modal_yamlToc'
            },
            {
                yamlKey: 'tocSeparate',
                modalId: 'modal_yamlTocSeparate'
            },
            {
                yamlKey: 'tocFloat',
                modalId: 'modal_yamlTocFloat'
            },
            {
                yamlKey: 'indexEnabled',
                modalId: 'modal_yamlIndexEnabled'
            },
            {
                yamlKey: 'indexHeadings',
                modalId: 'modal_yamlIndexHeadings'
            },
            {
                yamlKey: 'sectionNumbering',
                modalId: 'modal_yamlSectionNumbering'
            }
        ];

        checkboxFields.forEach(mapping => {
            const checkboxElement = document.getElementById(mapping.modalId);
            if (checkboxElement && yamlData[mapping.yamlKey] !== undefined) {
                checkboxElement.checked = !!yamlData[mapping.yamlKey];
                console.log(`☑️ Set ${mapping.modalId} = ${!!yamlData[mapping.yamlKey]}`);
            }
        });

        // Handle select elements
        const selectFields = [{
                yamlKey: 'tocLevels',
                modalId: 'modal_yamlTocLevels'
            },
            {
                yamlKey: 'indexColumns',
                modalId: 'modal_yamlIndexColumns'
            },
            {
                yamlKey: 'sectionHdgSize',
                modalId: 'modal_sectionHdgSize'
            },
            {
                yamlKey: 'sectionHdgStyle',
                modalId: 'modal_sectionHdgStyle'
            }
        ];

        selectFields.forEach(mapping => {
            const selectElement = document.getElementById(mapping.modalId);
            if (selectElement && yamlData[mapping.yamlKey] !== undefined && yamlData[mapping.yamlKey] !== null) {
                selectElement.value = yamlData[mapping.yamlKey];
                console.log(`📋 Set ${mapping.modalId} = "${yamlData[mapping.yamlKey]}"`);
            }
        });

        // Update dependent controls after populating
        updateTocControls();
        updateIndexControls();
        updateSectionControls();
        updateAuthorPreview();

        // Initialize Bootstrap tooltips for modal form elements
        setTimeout(() => {
            $('#modal_dialog [data-toggle="tooltip"]').each(function() {
                $(this).tooltip({
                    trigger: 'hover focus',
                    html: true,
                    container: 'body',
                    template: '<div class="tooltip publication-properties-tooltip" role="tooltip"><div class="arrow"></div><div class="tooltip-inner"></div></div>',
                    delay: {
                        "show": 500,
                        "hide": 100
                    }
                });
            });

            // Hide tooltips on focus to prevent native tooltip conflicts
            $('#modal_dialog input, #modal_dialog select, #modal_dialog textarea').on('focus mousedown', function() {
                $(this).tooltip('hide');
            });
        }, 50);

        await finalizePublicationCoverInitialization(publicationCoverEditor);
        console.log('✅ Publication properties form initialized with existing data');
    }

    async function finalizePublicationCoverInitialization(editor) {
        const state = editor.state;
        const root = editor.root;
        const isCurrent = () => editor.state === state && editor.root === root && root?.isConnected;
        editor.assetExistenceCache.clear();
        await refreshCoverAssetsFromFolder();
        if (!isCurrent()) return;
        await updateCoverTemplatePreview();
        if (!isCurrent()) return;
        const savedSvg = fullYamlObjectForModal?.cover?.output_svg;
        if (savedSvg && editor.currentTemplate === resolveDocumentCoverAssetUrl(savedSvg) &&
            editor.state.savedSvgUrl && editor.state.background?.dataUrl && !editor.state.loadError) {
            editor.state.savedOutputsMissing = !editor.state.outputPdf;
            editor.markDesignSaved('document');
        }
        updateCoverTemplateStatusLabel();
        updateCoverDownloadButtons();
        await validateCoverDownloadSources();
    }

    async function saveInitialPublicationCover() {
        const editor = publicationCoverEditor;
        if (getCurrentModeForStorage() === 'author' || fullYamlObjectForModal?.cover_enabled === false ||
            !editor.currentTemplate ||
            !editor.state.background?.dataUrl || editor.state.loadError) return;
        const state = editor.state;
        const root = editor.root;
        const isCurrent = () => editor.state === state && editor.root === root && root?.isConnected;
        try {
            await refreshCoverAssetsFromFolder();
            if (!isCurrent() || !state.coverAssetsChecked || state.outputPdf) return;
            const saved = await composeCoverNow({ automatic: true });
            if (!isCurrent()) return;
            if (!saved) throw new Error('The initial cover could not be saved.');
            const selection = getLastPublicationSelection();
            const form = new FormData();
            form.append('action', 'saveYamlString');
            form.append('assn_ID', getCoverRuntimeContext().assnId);
            form.append('yamlFileRelativePath', resolveYamlPathForMarkdown(selection.selectedMdFile));
            form.append('yamlContentString', "---\n" + jsyaml.dump(fullYamlObjectForModal, {
                indent: 2, lineWidth: -1, noRefs: true
            }) + "\n---");
            appendExplicitModeFlags(form, false);
            const response = await hoaFetch(FILE_UTILS_URL, { method: 'POST', body: form });
            const result = await response.json();
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Could not save the initial cover references.');
            }
        } catch (error) {
            console.error('Initial cover save failed:', error);
            if (!isCurrent()) return;
            editor.state.savedOutputsMissing = true;
            showAlert({
                title: 'Cover Builder',
                message: `The initial cover was not saved automatically: ${error.message} Use Save under the front cover, then Save Publication Properties to try again.`,
                type: 'danger'
            });
        } finally {
            if (isCurrent()) updateCoverSaveButton(editor);
        }
    }

    /**
     * Update TOC controls visibility based on TOC checkbox
     * Note: Format-specific enabling/disabling removed - format selection is now per-template
     * The TOC checkbox itself is never dimmed, only its dependent controls
     */
    function updateTocControls() {
        const tocCheckbox = document.getElementById('modal_yamlToc');

        if (tocCheckbox) {
            const isEnabled = tocCheckbox.checked;

            // Apply opacity individually to dependent control containers, not the TOC checkbox itself
            const dependentContainers = ['tocSeparateContainer', 'tocLevelsContainer', 'tocFloatContainer'];
            dependentContainers.forEach(containerId => {
                const container = document.getElementById(containerId);
                if (container) {
                    container.style.opacity = isEnabled ? '1' : '0.5';
                }
            });

            // Enable/disable individual controls based only on TOC checkbox state
            ['modal_yamlTocSeparate', 'modal_yamlTocLevels', 'modal_yamlTocFloat'].forEach(id => {
                const element = document.getElementById(id);
                if (element) {
                    element.disabled = !isEnabled;
                }
            });
        }
    }

    /**
     * Update index controls visibility based on Index checkbox
     */
    function updateIndexControls() {
        const indexCheckbox = document.getElementById('modal_yamlIndexEnabled');
        if (!indexCheckbox) return;

        const isEnabled = indexCheckbox.checked;
        const dependentContainers = ['indexColumnsContainer', 'indexHeadingsContainer'];
        dependentContainers.forEach(containerId => {
            const container = document.getElementById(containerId);
            if (container) {
                container.style.opacity = isEnabled ? '1' : '0.5';
            }
        });
        ['modal_yamlIndexColumns', 'modal_yamlIndexHeadings'].forEach(id => {
            const element = document.getElementById(id);
            if (element) {
                element.disabled = !isEnabled;
            }
        });
    }

    /**
     * Update section controls visibility based on section numbering checkbox
     * Note: Format-specific enabling/disabling removed - format selection is now per-template
     * The Section Numbering checkbox itself is never dimmed, only its dependent controls
     */
    function updateSectionControls() {
        const sectionCheckbox = document.getElementById('modal_yamlSectionNumbering');

        if (sectionCheckbox) {
            const isEnabled = sectionCheckbox.checked;

            // Apply opacity individually to dependent control containers, not the Section Numbering checkbox itself
            const dependentContainers = ['sectionHdgLabelContainer', 'sectionHdgSepContainer', 'sectionHdgSizeContainer', 'sectionHdgStyleContainer'];
            dependentContainers.forEach(containerId => {
                const container = document.getElementById(containerId);
                if (container) {
                    container.style.opacity = isEnabled ? '1' : '0.5';
                }
            });

            // Enable/disable individual controls based only on section numbering checkbox state
            ['modal_sectionHdgLabel', 'modal_sectionHdgSep', 'modal_sectionHdgSize', 'modal_sectionHdgStyle'].forEach(id => {
                const element = document.getElementById(id);
                if (element) {
                    element.disabled = !isEnabled;
                }
            });
        }
    }

    /**
     * Update author preview field
     */
    /**
     * Update author preview for modal dialog
     * Uses shared buildAuthorDisplayString() function
     */
    function updateAuthorPreview() {
        const authorPreview = document.getElementById('modal_yamlAuthorPreview');
        if (!authorPreview) return;

        const prefix = document.getElementById('modal_yamlAuthorPrefix')?.value || '';
        const author = document.getElementById('modal_yamlAuthor')?.value || '';
        const suffix = document.getElementById('modal_yamlAuthorSuffix')?.value || '';
        const position = document.getElementById('modal_yamlAuthorPosition')?.value || '';
        const organization = document.getElementById('modal_yamlAuthorOrganization')?.value || '';

        const preview = buildAuthorDisplayString(prefix, author, suffix, position, organization);
        authorPreview.value = preview;
    }

    // Accent swatch helpers
    function hexToRgb(hex) {
        if (!hex) return null;
        let h = hex.replace('#', '');
        if (h.length === 3) {
            h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2];
        }
        if (h.length !== 6) return null;
        const r = parseInt(h.slice(0, 2), 16);
        const g = parseInt(h.slice(2, 4), 16);
        const b = parseInt(h.slice(4, 6), 16);
        if ([r, g, b].some(v => Number.isNaN(v))) return null;
        return {
            r,
            g,
            b
        };
    }

    function rgbToHex(r, g, b) {
        const clamp = (x) => Math.max(0, Math.min(255, Math.round(x)));
        return '#' + [clamp(r), clamp(g), clamp(b)].map(v => v.toString(16).padStart(2, '0')).join('');
    }

    function rgbToHsv(r, g, b) {
        r /= 255;
        g /= 255;
        b /= 255;
        const max = Math.max(r, g, b),
            min = Math.min(r, g, b);
        const d = max - min;
        let h = 0;
        if (d !== 0) {
            if (max === r) h = ((g - b) / d) % 6;
            else if (max === g) h = (b - r) / d + 2;
            else h = (r - g) / d + 4;
            h *= 60;
            if (h < 0) h += 360;
        }
        const s = max === 0 ? 0 : d / max;
        const v = max;
        return {
            h,
            s,
            v
        };
    }

    function hsvToHex(h, s, v) {
        const c = v * s;
        const x = c * (1 - Math.abs((h / 60) % 2 - 1));
        const m = v - c;
        let r1 = 0,
            g1 = 0,
            b1 = 0;
        if (h >= 0 && h < 60) {
            r1 = c;
            g1 = x;
            b1 = 0;
        } else if (h < 120) {
            r1 = x;
            g1 = c;
            b1 = 0;
        } else if (h < 180) {
            r1 = 0;
            g1 = c;
            b1 = x;
        } else if (h < 240) {
            r1 = 0;
            g1 = x;
            b1 = c;
        } else if (h < 300) {
            r1 = x;
            g1 = 0;
            b1 = c;
        } else {
            r1 = c;
            g1 = 0;
            b1 = x;
        }
        return rgbToHex((r1 + m) * 255, (g1 + m) * 255, (b1 + m) * 255);
    }

    // Shift a color to the accent hue while preserving its perceived shade range
    function remapToAccentHue(hexColor, accentHex, opts = {}) {
        const clamp01 = (v, min = 0, max = 1) => Math.max(min, Math.min(max, v));
        const srcRgb = hexToRgb(hexColor);
        const accentRgb = hexToRgb(accentHex);
        if (!srcRgb || !accentRgb) return hexColor;

        const srcHsv = rgbToHsv(srcRgb.r, srcRgb.g, srcRgb.b);
        const accentHsv = rgbToHsv(accentRgb.r, accentRgb.g, accentRgb.b);
        if (!srcHsv || !accentHsv) return hexColor;

        const sScale = Number.isFinite(opts.saturationScale) ? opts.saturationScale : 1;
        const vScale = Number.isFinite(opts.valueScale) ? opts.valueScale : 1;
        const minS = Number.isFinite(opts.minSaturation) ? opts.minSaturation : 0.05;
        const minV = Number.isFinite(opts.minValue) ? opts.minValue : 0.08;
        const maxV = Number.isFinite(opts.maxValue) ? opts.maxValue : 1;

        const nextH = accentHsv.h;
        const nextS = clamp01(srcHsv.s * sScale, minS, 1);
        const nextV = clamp01(srcHsv.v * vScale, minV, maxV);
        return hsvToHex(nextH, nextS, nextV);
    }

    // Re-hue only style-driven colors on non-text elements to the accent hue, preserving shade relationships


    function buildAccentPalette(baseHex) {
        const hsv = rgbToHsv(...Object.values(hexToRgb(baseHex) || {}));
        if (!hsv || Number.isNaN(hsv.h)) return {};
        const levels = {
            'accent-darkest': ACCENT_LEVEL_CONFIG.darkest,
            'accent-darker': ACCENT_LEVEL_CONFIG.darker,
            'accent-dark': ACCENT_LEVEL_CONFIG.dark,
            'accent-medium': ACCENT_LEVEL_CONFIG.medium,
            'accent': null, // actual selected color
            'accent-light': ACCENT_LEVEL_CONFIG.light,
            'accent-lighter': ACCENT_LEVEL_CONFIG.lighter,
            'accent-lightest': ACCENT_LEVEL_CONFIG.lightest
        };
        const palette = {};
        Object.keys(levels).forEach(key => {
            const lvl = levels[key];
            if (!lvl) {
                palette[key] = baseHex;
            } else {
                palette[key] = hsvToHex(hsv.h, lvl.s, lvl.v);
            }
        });
        return palette;
    }

    function renderPaletteInspector(targetId, palette, label) {
        const container = document.getElementById(targetId);
        if (!container) return;
        const keys = ['accent-darkest', 'accent-darker', 'accent-dark', 'accent-medium', 'accent', 'accent-light', 'accent-lighter', 'accent-lightest'];
        const rows = keys.map(k => {
            const val = palette?.[k] || '';
            const swatch = val ? `<span style="display:inline-block; width:36px; height:14px; border:1px solid #ccc; border-radius:3px; background:${val}; margin-right:6px;"></span>` : '';
            return `<tr><td style="padding:2px 6px;">${k}</td><td style="padding:2px 6px;">${swatch}<span style="font-family:monospace;">${val}</span></td></tr>`;
        }).join('');
        container.innerHTML = `
            <div style="margin-top:4px; font-weight:600;">${label || 'Palette'}</div>
            <table style="width:100%; border-collapse:collapse;">
                <tbody>${rows}</tbody>
            </table>
        `;
    }

    function syncAccentPicker(val) {
        // Legacy: update the accent color input and refresh swatches
        const input = document.getElementById('modal_accentColor');
        if (!input) return;
        input.value = val;
        updateAccentSwatches();
    }

    // Typed accent color: applied through the picker's own events so swatches, covers, and dirty state follow.
    function applyAccentHexInput(field) {
        const input = document.getElementById('modal_accentColor');
        if (!field || !input) return;
        const typed = field.value.trim().replace(/^#/, '');
        if (!/^([0-9a-f]{3}|[0-9a-f]{6})$/i.test(typed)) {
            field.classList.add('is-invalid');
            return;
        }
        const hex = '#' + (typed.length === 3 ? typed.replace(/./g, c => c + c) : typed).toLowerCase();
        field.classList.remove('is-invalid');
        if (input.value.toLowerCase() === hex) {
            field.value = hex.toUpperCase();
            return;
        }
        input.value = hex;
        input.dispatchEvent(new Event('input', {
            bubbles: true
        }));
        input.dispatchEvent(new Event('change', {
            bubbles: true
        }));
    }

    function updateAccentSwatches(reapplyCover = true) {
        const input = document.getElementById('modal_accentColor');
        if (!input) return;
        const base = input.value || ACCENT_DEFAULT;
        const palette = buildAccentPalette(base);

        // Update hex field beside the picker
        const hexField = document.getElementById('modal_accentColorHex');
        if (hexField) {
            hexField.value = base.toUpperCase();
            hexField.classList.remove('is-invalid');
        }

        document.querySelectorAll('#modal_accentSwatches .accent-swatch').forEach(el => {
            const key = el.getAttribute('data-key');
            const label = el.getAttribute('data-label') || key;
            const color = palette[key];
            if (!color) return;
            const width = 64;
            const height = 22;
            const labelText = `<div style="font-size:0.75em; margin-bottom:3px; color:#555;">${label}</div>`;
            const hexLabel = `<div style="font-size:0.72em; margin-top:3px; color:#555;">${color}</div>`;
            const swatchBox = `<div style="margin:0 auto; width:${width}px; height:${height}px; border:1px solid #ccc; border-radius:4px; background:${color};"></div>`;
            el.innerHTML = labelText + swatchBox + hexLabel;
        });

        // Keep Cover Builder color swatches in sync with the accent palette
        if (typeof renderCoverColorSwatches === 'function') renderCoverColorSwatches();
        publicationCoverBackEditor.actions.renderCoverColorSwatches();

        // Recolor the active front and back covers after the accent changes
        if (reapplyCover) {
            scheduleAccentCoverReapply();
            publicationCoverBackEditor.actions.scheduleAccentCoverReapply();
        }
    }

    // Cover template helpers


    async function openCoverTemplateBrowser(editor = publicationCoverEditor, options = {}) {
        const owner = editor;
        const publicationCoverEditor = owner;
        const container = publicationCoverEditor.element('modal_coverPickerContainer');
        if (!container) return;
        container.style.display = 'block';
        const profileFilename = typeof getCurrentTestProfileFilename === 'function' ? getCurrentTestProfileFilename() : null;
        if (!profileFilename) {
            container.innerHTML = '<div style="padding:8px; color:#b00;">Please select a profile first (top bar) before choosing a cover template.</div>';
            alert('Please select a profile first (top bar) before choosing a cover template.');
            return;
        }
        // A refresh (e.g., after a delete) keeps the current cards until the new list arrives, so nothing jumps.
        if (!options.refresh) container.innerHTML = '';
        const loading = document.createElement('div');
        loading.setAttribute('role', 'status');
        loading.style.cssText = 'display:flex; align-items:center; gap:8px; padding:8px;';
        loading.innerHTML = '<img src="<?php echo $url_path_kit_images; ?>processing.gif" alt="" width="27" height="27">Loading cover templates...';
        container.prepend(loading);
        container.setAttribute('aria-busy', 'true');

        try {
            const ctx = getCoverRuntimeContext();
            const resp = await hoaFetch(`${COVER_TEMPLATES_API}?assn_id=${encodeURIComponent(ctx.assnId || '')}`, {
                credentials: 'same-origin'
            });
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover template browser fetch', {
                    status: resp.status
                });
            }
            if (!resp.ok) {
                throw new Error(`HTTP ${resp.status} while loading cover templates`);
            }
            const data = await resp.json();

            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover template browser data', data);
            }

            if (!data.success) {
                throw new Error(data.error || 'Unable to load cover templates');
            }

            const groups = Array.isArray(data.groups) ? data.groups : [];
            const canWriteGlobal = !!data.can_write_global;

            // Build doc-specific cover cards solely from the cover folder (single source of truth)
            let docCoverUrls = [];
            const pushDocCover = (u) => {
                if (!u) return;
                const clean = (u || '').trim();
                if (!clean) return;
                if (!docCoverUrls.includes(clean)) docCoverUrls.push(clean);
            };

            const normalizeDocCoverFolderPath = (rawPath) => {
                if (!rawPath) return null;
                let candidate = String(rawPath).replace(/\\/g, '/');
                // Handle absolute filesystem paths that include .../docs_factory/...
                const docsFactoryMarker = '/docs_factory/';
                const markerIndex = candidate.toLowerCase().indexOf(docsFactoryMarker);
                if (markerIndex >= 0) {
                    candidate = candidate.slice(markerIndex + 1);
                }
                candidate = candidate.replace(/^\/+/, '');
                candidate = candidate.replace(/^docs_factory\//i, '');
                const ctx = getCoverRuntimeContext();
                if (ctx.isAuthorMode) {
                    return candidate.replace(/^authorfiles\/[^/]+\/templates\//i, '');
                }
                return candidate.replace(/^userfiles\/[^/]+\/documents\//i, '');
            };

            // Also enumerate the cover folder (author/user) to include any saved assets for this doc
            const deriveCoverFolderPath = () => {
                // Prefer explicit saved path unless it points to cover_templates (keep doc covers separate)
                const pathFromSaved = (publicationCoverEditor.state?.savedSvgPath || '').toString();
                if (pathFromSaved.includes('/') && !/cover_templates\//i.test(pathFromSaved)) {
                    return normalizeDocCoverFolderPath(pathFromSaved.replace(/[^/]+$/, ''));
                }

                // Build from current publication selection; file_functions expects pathFile relative to templates/ base
                const sel = getLastPublicationSelection();
                const pubName = sel?.publicationName;
                if (pubName) {
                    return `${pubName}/cover/`;
                }

                // Fallback: infer from URL only if it is a doc cover (not cover_templates)
                const url = publicationCoverEditor.state?.savedSvgUrl || fullYamlObjectForModal?.cover?.template || '';
                if (!url) return null;
                try {
                    const u = new URL(url, window.location.origin);
                    const pathname = (u.pathname || '').replace(/\/+$/, '');
                    if (/cover_templates\//i.test(pathname)) return null;
                    // Expect .../templates/<Pub>/cover/<file> or .../documents/<Pub>/cover/<file>
                    return normalizeDocCoverFolderPath(pathname.replace(/[^/]+$/, ''));
                } catch (_e) {
                    return null;
                }
            };

            const coverFolderPath = deriveCoverFolderPath();
            if (coverFolderPath) {
                try {
                    const ctx = getCoverRuntimeContext();
                    const assn = ctx.fileUserId;
                    const fd = new FormData();
                    fd.append('action', 'getFileList');
                    fd.append('assn_ID', assn);
                    fd.append('pathFile', normalizeDocCoverFolderPath(coverFolderPath));
                    const listResp = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                        method: 'POST',
                        credentials: 'same-origin',
                        body: fd
                    });
                    if (listResp.ok) {
                        const list = await listResp.json();
                        const files = Array.isArray(list.files) ? list.files : [];
                        if (window?.HOA_CONFIG?.debug) {
                            console.debug('cover folder listing', {
                                coverFolderPath,
                                files
                            });
                        }
                        files.forEach(f => {
                            const nm = (f.name || '').toLowerCase();
                            if (!nm || !nm.endsWith('.svg')) return; // only allow SVG as editable covers
                            const relPath = `${normalizeDocCoverFolderPath(coverFolderPath)}${f.name}`;
                            const served = hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(assn)}&path=${encodeURIComponent(relPath)}`);
                            pushDocCover(served);
                        });
                    }
                } catch (_e) {
                    // ignore folder listing failures
                }
            }

            const looksLikeCoverAsset = (url) => {
                if (!url) return false;
                const stem = (url.split('?')[0] || '').toLowerCase();
                return stem.endsWith('.svg') || stem.endsWith('.png') || stem.endsWith('.jpg') || stem.endsWith('.jpeg');
            };

            // For SVG previews shown in <object>, prefer direct static paths so relative image hrefs
            // resolve against the template folder (query-based file_utils URLs break relative base resolution).
            const toPreviewableCoverUrl = (rawUrl) => {
                if (!rawUrl) return rawUrl;
                try {
                    const u = new URL(rawUrl, window.location.origin);
                    if (!/file_functions\.php/i.test(u.pathname || '')) return rawUrl;
                    const qPath = u.searchParams.get('path');
                    if (!qPath) return rawUrl;
                    const decoded = decodeURIComponent(qPath).replace(/^\/+/, '');
                    const ctx = getCoverRuntimeContext();
                    const ownerSegment = ctx.isAuthorMode ? `authorfiles/${ctx.authorId || ''}` : `userfiles/${ctx.assnId || ctx.fileUserId || ''}`;
                    let relPath = decoded;

                    // Already includes mode segment
                    if (decoded.startsWith('templates/') || decoded.startsWith('documents/')) {
                        relPath = decoded;
                    } else {
                        // file_functions getFile often sends mode-base-relative paths (e.g., Publication/cover/file.svg)
                        relPath = `${ctx.isAuthorMode ? 'templates' : 'documents'}/${decoded}`;
                    }

                    const encodedPath = relPath.split('/').map(seg => encodeURIComponent(seg)).join('/');
                    return `${window.location.origin}/docs_factory/${ownerSegment}/${encodedPath}`;
                } catch (_e) {
                    return rawUrl;
                }
            };

            const validateDocCoverUrls = async (urls) => {
                const results = [];
                const isDocScoped = (url) => {
                    if (!url) return false;
                    try {
                        const u = new URL(url, window.location.origin);
                        const low = u.toString().toLowerCase();
                        if (COVER_TEMPLATES_BASE_URL && low.startsWith(COVER_TEMPLATES_BASE_URL.toLowerCase())) return false; // exclude global from doc section
                        if (low.includes('/authorfiles/') || low.includes('/userfiles/')) return true;
                        const qPath = (u.searchParams.get('path') || '').toLowerCase();
                        if (qPath.includes('authorfiles/') || qPath.includes('userfiles/')) return true;
                        // Allow file_utils-served templates/<publication>/cover/ assets
                        if (qPath.includes('templates/') && qPath.includes('/cover/')) return true;
                    } catch (_e) {}
                    return false;
                };
                for (const raw of urls) {
                    if (!looksLikeCoverAsset(raw)) continue;
                    const served = toServedCoverUrl(raw) || raw;
                    if (!isDocScoped(served)) continue; // doc section should only show local (author/user) assets
                    const safeName = (raw.split('?')[0].split('/').pop() || 'Cover').replace(/\"/g, '&quot;');
                    const isSvg = safeName.toLowerCase().endsWith('.svg');
                    const objType = isSvg ? 'image/svg+xml' : 'image/png';
                    try {
                        const resp = await hoaFetch(served, {
                            method: 'GET',
                            cache: 'no-store'
                        });
                        if (!resp || !resp.ok) continue;
                        const ct = (resp.headers.get('Content-Type') || '').toLowerCase();
                        if (!(ct.includes('image') || ct.includes('svg'))) continue;
                        const blob = await resp.blob();
                        if (!blob || !blob.size) continue;
                        results.push({
                            served,
                            safeName,
                            objType
                        });
                    } catch (_e) {
                        continue;
                    }
                }
                return results;
            };

            // Trust folder listing as source of truth; build doc covers directly from listed files
            const docCoversFromListing = docCoverUrls.map(url => {
                let nameFromUrl = (url.split('?')[0] || '').split('/').pop() || 'Cover';
                // If served via file_functions, derive name from path query
                let relPath = '';
                try {
                    const u = new URL(url, window.location.origin);
                    const qPath = u.searchParams.get('path');
                    if (qPath) {
                        const tail = qPath.split('/').pop();
                        if (tail) nameFromUrl = tail;
                        relPath = qPath;
                    }
                } catch (_e) {}
                const lower = nameFromUrl.toLowerCase();
                if (!lower.endsWith('.svg')) return null; // only SVG eligible for editor
                const safeName = nameFromUrl.replace(/"/g, '&quot;');
                const objType = 'image/svg+xml';
                const served = url;
                return {
                    served,
                    preview: toPreviewableCoverUrl(served),
                    safeName,
                    objType,
                    source: 'doc',
                    relPath
                };
            }).filter(Boolean);

            // Also run validation in debug mode for visibility, but prefer listing-based covers
            let validDocCovers = docCoversFromListing;
            if (window?.HOA_CONFIG?.debug) {
                const validated = await validateDocCoverUrls(docCoverUrls);
                console.debug('cover template browser validDocCovers (validated)', validated);
            }

            const docCovers = validDocCovers.map(({
                served,
                preview,
                safeName,
                objType,
                source = 'doc',
                relPath = ''
            }) => {
                return `
                    <div style="position:relative; border:1px solid #ddd; border-radius:6px; padding:10px; background:#fafafa; display:flex; flex-direction:column; gap:8px; cursor:pointer;" data-url="${served}" data-preview="${preview || served}" data-name="${safeName}" data-source="${source}" data-path="${relPath}" onclick="selectCoverTemplateFromCard(this)">
                        <div style="font-weight:600; font-size:0.8em; color:#333;">${safeName}</div>
                        <div style="width:100%; height:320px; border:1px solid #ccc; border-radius:4px; overflow:hidden; background:#fff; display:flex; align-items:center; justify-content:center;">
                            <div data-cover-card-preview style="width:100%; height:100%; pointer-events:none;" aria-label="${safeName} preview">Loading preview...</div>
                        </div>
                        <button type="button" class="btn btn-sm btn-danger" title="Delete this cover" style="position:absolute; right:8px; bottom:8px; padding:2px 8px; font-size:12px; line-height:1;"
                                onclick="event.stopPropagation(); confirmDeleteCoverTemplate('${safeName.replace(/'/g, "\'")}', '${source}', '${relPath.replace(/'/g, "\'")}', HOACoverEditor.forElement(this), this)">
                            X
                        </button>
                    </div>
                `;
            });

            const coverTypeLabel = (() => {
                try {
                    if (typeof isCurrentlyInAuthorMode === 'function' && isCurrentlyInAuthorMode()) {
                        return 'template';
                    }
                } catch (_e) {}
                return 'document';
            })();

            const docSection = `
                <div style="margin-bottom:12px;">
                    <div style="font-weight:600; margin-bottom:6px; font-size:0.85em;">Cover(s) for this ${coverTypeLabel}</div>
                    <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap:12px;">${docCovers.join('') || '<div style="padding:12px; color:#666; font-size:0.85em;">No saved covers yet.</div>'}</div>
                </div>
            `;

            const sections = docSection + groups.map(group => {
                // Only allow SVG templates to be selectable
                const templates = (Array.isArray(group.templates) ? group.templates : []).filter(t => (t.name || '').toLowerCase().endsWith('.svg'));
                const cards = templates.map(t => {
                    const safeName = t.name || 'Cover';
                    const previewUrl = toServedCoverUrl(t.url);
                    const previewObjectUrl = toPreviewableCoverUrl(previewUrl);
                    const safeLabel = safeName.replace(/"/g, '&quot;');
                    const isSvg = (t.name || '').toLowerCase().endsWith('.svg');
                    const pagesLabel = t.pages && t.pages > 1 ? '<div style="color:#b00; font-size:0.8em;">Multi-page PDF not allowed</div>' : '';
                    const canDelete = group.source === 'author' || group.source === 'user';
                    const deleteBtn = canDelete ? `
                        <button type="button" class="btn btn-sm btn-danger" title="Delete this template" style="position:absolute; right:8px; bottom:8px; padding:2px 8px; font-size:12px; line-height:1;"
                                onclick="event.stopPropagation(); confirmDeleteCoverTemplate('${safeLabel}', '${group.source}', '', HOACoverEditor.forElement(this), this)">
                            X
                        </button>
                    ` : '';
                    return `
                        <div style="position:relative; border:1px solid #ddd; border-radius:6px; padding:10px; background:#fafafa; display:flex; flex-direction:column; gap:8px; cursor:pointer;" data-url="${previewUrl}" data-preview="${previewObjectUrl}" data-name="${safeLabel}" data-source="${group.source}" onclick="selectCoverTemplateFromCard(this)" ${t.pages && t.pages > 1 ? 'aria-disabled="true" style="opacity:0.6; cursor:not-allowed;"' : ''}>
                            <div style="font-weight:600; font-size:0.8em; color:#333;">${safeName}</div>
                            ${pagesLabel}
                            <div style="width:100%; height:320px; border:1px solid #ccc; border-radius:4px; overflow:hidden; background:#fff; display:flex; align-items:center; justify-content:center;">
                                ${isSvg ?
                                    `<div data-cover-card-preview style="width:100%; height:100%; pointer-events:none;" aria-label="${safeName} preview">Loading preview...</div>` :
                                    `<object data="${previewObjectUrl}" type="application/pdf" style="width:100%; height:100%; border:0; pointer-events:none;" aria-label="${safeName} preview"><div style="color:#888; text-align:center; padding:20px;">Preview not available</div></object>`
                                }
                            </div>
                            ${deleteBtn}
                        </div>
                    `;
                }).join('');

                const emptyState = `
                    <div style="padding:12px; color:#666; font-size:0.85em;">
                        No edited templates saved yet.
                    </div>`;

                return `
                    <div style="margin-bottom:12px;">
                        <div style="font-weight:600; margin-bottom:6px; font-size:0.85em;">${group.label || 'Templates'}</div>
                        <div style="display:grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap:12px;">${cards || emptyState}</div>
                    </div>
                `;
            }).join('');

            const fallbackEmpty = `<div style="padding:12px; color:#666; font-size:0.85em;">No cover templates available.</div>`;

            container.innerHTML = `
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; gap:8px; flex-wrap:wrap;">
                    <div style="font-weight:600;">Select Cover</div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        ${owner === publicationCoverBackEditor ? '' : '<button class="btn btn-primary btn-sm" onclick="uploadCoverTemplate()">Upload new template (SVG)</button>'}
                        ${canWriteGlobal && owner !== publicationCoverBackEditor ? '<button class="btn btn-outline-primary btn-sm" onclick="uploadCoverTemplate(true)">Save to Global Covers</button>' : ''}
                        <button class="btn btn-light btn-sm" onclick="hideCoverTemplateBrowser(HOACoverEditor.forElement(this))">Close</button>
                    </div>
                </div>
                <div>${sections || fallbackEmpty}</div>
            `;

            container.querySelectorAll('[data-url]').forEach(card => {
                owner.actions.renderCoverTemplateCardPreview(card);
            });

            window.selectCoverTemplateFromCard = function(card) {
                if (card.getAttribute('aria-disabled') === 'true') return;
                const publicationCoverEditor = HOACoverEditor.forElement(card);
                const url = card.getAttribute('data-url') || card.getAttribute('data-preview');
                if (publicationCoverEditor === publicationCoverBackEditor) {
                    hideCoverTemplateBrowser(publicationCoverEditor);
                    loadCoverBackDesign({
                        template: url || '',
                        elements: []
                    }).catch(error => {
                        publicationCoverBackEditor.state.loadError = true;
                        console.error('Cover back selection failed:', error);
                        document.getElementById('coverBackLoadStatus').textContent = error.message;
                    });
                    return;
                }
                publicationCoverEditor.currentTemplate = url || '';
                publicationCoverEditor.savedTemplate = publicationCoverEditor.currentTemplate;
                // Keep in-memory YAML mirror in sync so the status bar shows the new selection immediately
                if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
                if (!fullYamlObjectForModal.cover) fullYamlObjectForModal.cover = {};
                fullYamlObjectForModal.cover.output_svg = publicationCoverEditor.currentTemplate;
                fullYamlObjectForModal.cover.template = (url || '').split('?')[0].split('/').pop();
                fullYamlObjectForModal.cover.template_source = (card.getAttribute('data-source') || '').trim();
                // Clear stale prior cover output fields so converter cannot keep using old assets.
                delete fullYamlObjectForModal.cover.output_path;
                delete fullYamlObjectForModal.cover.output_jpg;
                delete fullYamlObjectForModal.cover.output_jpeg;
                delete fullYamlObjectForModal.cover.output_png;
                delete fullYamlObjectForModal.cover.output_pdf;
                fullYamlObjectForModal.cover_template = publicationCoverEditor.currentTemplate;
                publicationCoverEditor.previewCleared = false;

                // Reset cover builder state so previous template’s overlays/positions don’t leak into the new template
                publicationCoverEditor.state.elements = [];
                // Preserve photo metadata across template switches; users expect subtitle/line edits
                // to keep the chosen background photo unless they explicitly change/remove it.
                const existingPhotoPath = fullYamlObjectForModal?.cover?.photo_path || fullYamlObjectForModal?.cover?.photo_local_path || '';
                const existingPhotoHref = fullYamlObjectForModal?.cover?.photo_href || '';
                publicationCoverEditor.state.photoHref = existingPhotoHref || publicationCoverEditor.state.photoHref || '';
                publicationCoverEditor.state.photoLocalPath = existingPhotoPath || publicationCoverEditor.state.photoLocalPath || '';
                publicationCoverEditor.state.photoId = fullYamlObjectForModal?.cover?.photo_id || publicationCoverEditor.state.photoId || '';
                publicationCoverEditor.state.outputRasterUrl = '';
                publicationCoverEditor.state.outputPath = '';
                publicationCoverEditor.state.savedSvgUrl = '';
                publicationCoverEditor.state.savedSvgPath = '';
                publicationCoverEditor.state.background = null;
                publicationCoverEditor.state.photoSwapCache = null;
                publicationCoverEditor.state.dirty = false; // fresh template selection — not dirty until user edits

                updateCoverTemplatePreview();
                updateCoverTemplateStatusLabel();
                hideCoverTemplateBrowser();
            };

            window.confirmDeleteCoverTemplate = async function(name, source, relPath, editor = owner, button = null) {
                if (!name || !source) return;
                const confirmed = window.confirm(`Are you sure you want to delete "${name}"?`);
                if (!confirmed) return;
                // The clicked X becomes processing.gif until the deletion and list refresh finish.
                let spinner = null;
                if (button) {
                    spinner = document.createElement('img');
                    spinner.src = '<?php echo $url_path_kit_images; ?>processing.gif';
                    spinner.alt = 'Deleting';
                    spinner.title = `Deleting ${name}`;
                    spinner.style.cssText = 'position:absolute; right:8px; bottom:8px; width:27px; height:27px;';
                    button.style.display = 'none';
                    button.after(spinner);
                }
                try {
                    await deleteCoverTemplate(name, source, relPath);
                    // Reload the list in place: rebuilding it would otherwise scroll the picker and the dialog back to the top.
                    const container = editor.element('modal_coverPickerContainer');
                    const scrolled = [];
                    for (let node = container; node; node = node.parentElement) {
                        if (node.scrollTop) scrolled.push([node, node.scrollTop]);
                    }
                    const pageScroll = window.scrollY;
                    if (container) container.style.minHeight = container.offsetHeight + 'px';
                    try {
                        await openCoverTemplateBrowser(editor, {
                            refresh: true
                        });
                    } finally {
                        if (container) container.style.minHeight = '';
                        scrolled.forEach(([node, top]) => {
                            node.scrollTop = top;
                        });
                        window.scrollTo(window.scrollX, pageScroll);
                    }
                } catch (err) {
                    console.error('Delete cover template failed:', err);
                    alert(err.message || 'Delete failed');
                } finally {
                    // Normally the refreshed list replaces the card; after a failure the X returns.
                    if (spinner) spinner.remove();
                    if (button) button.style.display = '';
                }
            };

        } catch (err) {
            console.error('Cover template load failed:', err);
            // Show inline error with upload option, keeping the main dialog intact
            container.innerHTML = `
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                    <div style="font-weight:600;">Select Cover</div>
                    <button class="btn btn-light btn-sm" onclick="hideCoverTemplateBrowser()">Close</button>
                </div>
                <div style="padding:12px; color:#b00; border:1px solid #e0b4b4; border-radius:6px; background:#fff8f8; margin-bottom:8px;">
                    Unable to load cover templates: ${err.message}
                </div>
                <div style="padding:12px; color:#666;">
                    ${owner === publicationCoverBackEditor ? 'Try selecting the back template again.' : 'Try uploading a cover SVG from the front-cover template browser.'}
                </div>
            `;
        } finally {
            loading.remove();
            container.removeAttribute('aria-busy');
        }
    }

    async function deleteCoverTemplate(name, source, relPath = '') {
        const ctx = getCoverRuntimeContext();
        const payload = {
            template_name: name,
            source: source,
            assn_id: ctx.assnId || undefined,
            template_path: relPath || undefined
        };
        const resp = await hoaFetch(COVER_DELETE_API, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        });
        const data = await resp.json();
        if (!resp.ok || !data.success) {
            throw new Error(data.error || `HTTP ${resp.status}`);
        }
        return data;
    }

    function hideCoverTemplateBrowser(editor = publicationCoverEditor) {
        const container = editor.element('modal_coverPickerContainer');
        if (container) {
            container.style.display = 'none';
        }
    }

    function setCoverCollapse(open) {
        const wrap = publicationCoverEditor.element('modal_coverCollapse');
        if (!wrap) return;
        if (wrap._coverCollapseTimer) {
            clearTimeout(wrap._coverCollapseTimer);
            wrap._coverCollapseTimer = null;
        }
        if (open) {
            wrap.style.display = 'block';
            wrap.style.opacity = '1';
            wrap.style.maxHeight = wrap.scrollHeight + 'px';
            wrap.style.overflowY = 'auto';
            wrap.style.overflowX = 'visible';
            wrap.style.pointerEvents = 'auto';
            // Drop the height clamp after the expand animation so late-rendered controls stay reachable
            wrap._coverCollapseTimer = setTimeout(() => {
                wrap.style.maxHeight = 'none';
            }, 220);
        } else {
            wrap.style.maxHeight = '0px';
            wrap.style.opacity = '0';
            wrap.style.overflowY = 'hidden';
            wrap.style.overflowX = 'hidden';
            wrap.style.pointerEvents = 'none';
            // Use a short timeout to avoid flicker before hiding
            setTimeout(() => {
                wrap.style.display = 'none';
            }, 180);
        }
    }

    function coverUrlFromMeta(cover) {
        if (!cover) return '';
        if (cover.output_svg) return cover.output_svg;
        const name = cover.template || '';
        const source = cover.template_source || '';
        if (!name) return '';
        // If template already looks like a path/URL and no source was provided, reuse it directly
        if (!source && (name.includes('/') || name.startsWith('http') || name.endsWith('.svg'))) {
            return name;
        }
        if (source === 'author' && COVER_SESSION_AUTHOR_ID) {
            return `${COVER_AUTHOR_SEGMENT}${COVER_SESSION_AUTHOR_ID}/cover_templates/${name}`;
        }
        if (source === 'user') {
            const ctx = getCoverRuntimeContext();
            const assnId = ctx.assnId || ctx.fileUserId || COVER_SESSION_ASSN_ID || '';
            if (assnId) {
                return `${COVER_USER_SEGMENT}${assnId}/cover_templates/${name}`;
            }
        }
        if (source === 'shared') {
            return `${COVER_TEMPLATES_BASE_URL}${name}`;
        }
        return '';
    }

    function handleCoverEnabledToggle(checked) {
        setCoverCollapse(checked);
    }

    function updateCoverTemplateStatusLabel() {
        const bar = publicationCoverEditor.element('modal_coverStatusBar');
        const nameEl = publicationCoverEditor.element('modal_coverStatusName');
        if (!bar || !nameEl) return;

        // If the user explicitly cleared the cover, show empty state immediately
        if (publicationCoverEditor.previewCleared && !publicationCoverEditor.currentTemplate) {
            bar.style.display = 'none';
            nameEl.textContent = '';
            publicationCoverEditor.state.lastPreviewUrl = '';
            publicationCoverEditor.state.lastPreviewName = '';
            setCoverCollapse(getCheckboxValue('modal_coverEnabled'));
            updateCoverDownloadButtons();
            return;
        }
        // Prefer most recent doc-specific cover (stored in the cover folder), not templates
        const yamlCover = (fullYamlObjectForModal && fullYamlObjectForModal.cover) ? fullYamlObjectForModal.cover : null;
        const isDocCover = (url) => {
            if (!url) return false;
            try {
                const u = new URL(url, window.location.origin);
                const pathLow = (u.pathname || '').toLowerCase();
                const qPathLow = (u.searchParams.get('path') || '').toLowerCase();
                const hasCoverPath = pathLow.includes('/cover/') || qPathLow.includes('/cover/');
                const isUserOrAuthor = pathLow.includes('authorfiles/') || pathLow.includes('userfiles/') || qPathLow.includes('authorfiles/') || qPathLow.includes('userfiles/');
                // Treat templates/<pub>/cover/* (served via file_utils) as doc-specific covers too
                const isTemplateCover = qPathLow.includes('templates/') && qPathLow.includes('/cover/');
                return hasCoverPath && (isUserOrAuthor || isTemplateCover);
            } catch (_e) {
                return false;
            }
        };

        const docCandidates = [];
        const templateCandidates = [];
        const pushCandidate = (url) => {
            if (!url) return;
            if (isDocCover(url)) docCandidates.push(url);
            else templateCandidates.push(url);
        };
        [publicationCoverEditor.state.outputRasterUrl, publicationCoverEditor.state.savedSvgUrl, yamlCover?.output_png, yamlCover?.output_svg].forEach(pushCandidate);

        // Fall back to the selected template if no document-specific cover exists yet
        const templateUrl = coverUrlFromMeta(yamlCover) || publicationCoverEditor.currentTemplate || publicationCoverEditor.savedTemplate || (fullYamlObjectForModal?.cover_template || '');
        if (templateUrl) templateCandidates.push(templateUrl);

        const previewSrc = docCandidates.find(Boolean) || templateCandidates.find(Boolean) || '';
        const previewUrl = previewSrc ? toServedCoverUrl(previewSrc) : '';

        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover status preview', {
                previewSrc,
                previewUrl,
                coverPreviewCleared: publicationCoverEditor.previewCleared,
                currentCoverTemplate: publicationCoverEditor.currentTemplate,
                lastSavedCoverTemplate: publicationCoverEditor.savedTemplate
            });
        }

        if (previewUrl) {
            let filename = (previewUrl || '').split('?')[0].split('/').pop();
            try {
                const u = new URL(previewUrl, window.location.origin);
                const qPath = u.searchParams.get('path');
                if (qPath) {
                    const tail = qPath.split('/').pop();
                    if (tail) filename = tail;
                }
            } catch (_e) {}
            const decoded = decodeURIComponent(filename || '');
            const clean = decoded.replace(/_/g, ' ');
            publicationCoverEditor.state.lastPreviewUrl = previewUrl;
            publicationCoverEditor.state.lastPreviewName = clean || filename || 'cover';
            bar.style.display = 'block';
            nameEl.textContent = publicationCoverEditor.state.lastPreviewName;
        } else {
            bar.style.display = 'none';
            nameEl.textContent = '';
        }
        setCoverCollapse(getCheckboxValue('modal_coverEnabled'));
        updateCoverDownloadButtons();
    }

    function clearCoverTemplateSelection() {
        publicationCoverEditor.reset();
        publicationCoverEditor.previewCleared = true;
        if (fullYamlObjectForModal) {
            // Remove any previously loaded cover so a save cannot repopulate it
            delete fullYamlObjectForModal.cover;
            delete fullYamlObjectForModal.cover_template;
        }
        resetCoverHistory();
        renderCoverElementList();
        renderCoverOverlay(null);
        updateCoverTemplatePreview();
        updateCoverTemplateStatusLabel();
        updateAspectLockUI();
        updateCoverDownloadButtons();
    }

    // Cached backgrounds for templates (data URL + dimensions)
    let injectedFontFaces = new Set();
    const injectedWebFontLinks = new Set();

    function hideOriginalTemplateText(doc) {
        try {
            if (!doc) return;
            const targets = ['title', 'subtitle', 'date', 'byline'];

            // Hide by id match
            targets.forEach(id => {
                const node = doc.getElementById(id.charAt(0).toUpperCase() + id.slice(1)) || doc.getElementById(id);
                if (node) applyHideInline(node);
            });

            // Hide by text content match (case-insensitive)
            const texts = Array.from(doc.querySelectorAll('text'));
            texts.forEach(t => {
                const content = (t.textContent || '').trim().toLowerCase();
                if (targets.includes(content)) {
                    applyHideInline(t);
                }
            });
        } catch (_e) {
            // fail silent; preview fallback will still render overlays
        }
    }

    function hideOriginalTemplateShapes(doc) {
        try {
            if (!doc) return;
            // Never hide shapes that live inside our overlay group
            const overlayGroup = doc.querySelector('#hoakit-overlays') || doc.getElementById('hoakit-overlays');
            const isInOverlay = (node) => overlayGroup && overlayGroup.contains(node);
            const ids = [
                'element_1', 'element_2', 'element_3',
                'element-1', 'element-2', 'element-3',
                'element_x5F_1', 'element_x5F_2', 'element_x5F_3',
                'shader', 'Shader'
            ];
            ids.forEach(id => {
                const node = doc.getElementById(id);
                if (node && node.tagName.toLowerCase() !== 'image' && !isInOverlay(node)) applyHideInline(node);
            });
            // Also hide any element_* or element-* nodes generically, but do not hide images (keep template photos)
            Array.from(doc.querySelectorAll('[id^="element_"]')).forEach(node => {
                if (node.tagName.toLowerCase() !== 'image' && !isInOverlay(node)) applyHideInline(node);
            });
            Array.from(doc.querySelectorAll('[id^="element-"]')).forEach(node => {
                if (node.tagName.toLowerCase() !== 'image' && !isInOverlay(node)) applyHideInline(node);
            });
        } catch (_e) {
            // fail silent
        }
    }

    function removeTemplateTextNodes(doc) {
        try {
            if (!doc) return;
            const targets = ['title', 'subtitle', 'date', 'byline'];
            // Never remove nodes that live inside our overlay group
            const overlayGroup = doc.querySelector('#hoakit-overlays') || doc.getElementById('hoakit-overlays');
            const isInOverlay = (node) => overlayGroup && overlayGroup.contains(node);
            const toRemove = [];
            targets.forEach(id => {
                const node = doc.getElementById(id.charAt(0).toUpperCase() + id.slice(1)) || doc.getElementById(id);
                if (node && node.parentNode && !isInOverlay(node)) toRemove.push(node);
            });
            const texts = Array.from(doc.querySelectorAll('text'));
            texts.forEach(t => {
                const content = (t.textContent || '').trim().toLowerCase();
                if (targets.includes(content) && t.parentNode && !isInOverlay(t)) {
                    toRemove.push(t);
                }
            });
            toRemove.forEach(n => {
                if (n.parentNode) n.parentNode.removeChild(n);
            });
        } catch (_e) {
            // fail silent
        }
    }

    function removeAdobePreviewBlocks(doc) {
        try {
            const nodes = Array.from(doc.getElementsByTagName('*'));
            nodes.forEach(n => {
                const name = (n.nodeName || '').toLowerCase();
                const local = (n.localName || '').toLowerCase();
                const pref = (n.prefix || '').toLowerCase();
                const isAdobe = pref === 'i' || name.includes('aipgf') || local.includes('aipgf') || name.includes('pgf');
                if (isAdobe && n.parentNode) n.parentNode.removeChild(n);
            });
            Array.from(doc.querySelectorAll('metadata')).forEach(m => {
                const txt = (m.textContent || '').toLowerCase();
                if (txt.includes('adobe illustrator') && m.parentNode) m.parentNode.removeChild(m);
            });
        } catch (_e) {}
    }

    function normalizeFontFamiliesInDoc(doc) {
        try {
            Array.from(doc.querySelectorAll('text')).forEach(t => {
                const fam = t.getAttribute('font-family');
                if (fam) {
                    t.setAttribute('font-family', canonicalizeFontFamilyForSvg(fam) || fam);
                }
            });
            Array.from(doc.querySelectorAll('font-face')).forEach(ff => {
                const fam = ff.getAttribute('font-family');
                if (fam) {
                    ff.setAttribute('font-family', canonicalizeFontFamilyForSvg(fam) || fam);
                }
            });
            Array.from(doc.querySelectorAll('style')).forEach(s => {
                const txt = s.textContent || '';
                const replaced = txt.replace(/font-family\s*:\s*([^;\n}]+)/gi, (m, p1) => {
                    const clean = canonicalizeFontFamilyForSvg(p1.replace(/['"]/g, '').trim()) || p1;
                    return `font-family:${clean}`;
                }).replace(/OpenSans/gi, 'Open Sans');
                if (replaced !== txt) s.textContent = replaced;
            });
        } catch (_e) {}
    }

    function sanitizeMergedSvgString(svgText) {
        try {
            if (!svgText) return svgText;
            const parser = new DOMParser();
            const doc = parser.parseFromString(svgText, 'image/svg+xml');
            removeTemplateTextNodes(doc);
            hideOriginalTemplateShapes(doc);
            removeAdobePreviewBlocks(doc);
            normalizeFontFamiliesInDoc(doc);
            let serialized = new XMLSerializer().serializeToString(doc);
            // Final guard: rewrite any lingering OpenSans tokens inside embedded font-face blocks
            serialized = serialized.replace(/font-family="OpenSans"/gi, 'font-family="Open Sans"');
            serialized = serialized.replace(/font-family:\s*OpenSans\b/gi, 'font-family:Open Sans');
            serialized = serialized.replace(/font-family:\s*'OpenSans'/gi, "font-family:'Open Sans'");
            serialized = serialized.replace(/font-family:\s*"OpenSans"/gi, 'font-family:"Open Sans"');
            serialized = serialized.replace(/OpenSans-Bold/gi, 'Open Sans');
            return serialized;
        } catch (_e) {
            return svgText;
        }
    }

    function applyHideInline(node) {
        node.setAttribute('visibility', 'hidden');
        node.setAttribute('fill', 'transparent');
        node.setAttribute('stroke', 'transparent');
        node.setAttribute('opacity', '0');
        node.setAttribute('fill-opacity', '0');
        node.setAttribute('stroke-opacity', '0');
        // Also clear any inline style that could override
        const existing = node.getAttribute('style') || '';
        const extra = 'visibility:hidden;fill:transparent;stroke:transparent;opacity:0;fill-opacity:0;stroke-opacity:0;';
        node.setAttribute('style', existing + extra);
    }

    function extractFontFaces(doc) {
        const faces = [];
        try {
            const styles = Array.from(doc.querySelectorAll('style'));
            styles.forEach(s => {
                const txt = s.textContent || '';
                const matches = txt.match(/@font-face[^}]*}\s*/gmi);
                if (matches) {
                    matches.forEach(m => faces.push(m.trim()));
                }
            });
        } catch (_e) {}
        return faces;
    }

    function collectFontFamilies(doc) {
        const set = new Set();
        try {
            const styles = Array.from(doc.querySelectorAll('style'));
            styles.forEach(s => {
                const txt = s.textContent || '';
                const re = /font-family\s*:\s*([^;\}\n]+)/gi;
                let m;
                while ((m = re.exec(txt)) !== null) {
                    const fam = normalizeFontFamilyName((m[1] || '').replace(/['"]/g, '').trim());
                    if (fam) set.add(fam);
                }
            });
            const texts = Array.from(doc.querySelectorAll('text'));
            texts.forEach(t => {
                const fam = normalizeFontFamilyName((t.getAttribute('font-family') || '').replace(/['"]/g, '').trim());
                if (fam) set.add(fam);
            });
        } catch (_e) {}
        return Array.from(set);
    }

    function ensureFontFacesInjected(key, faces) {
        if (!faces || !faces.length) return;
        if (injectedFontFaces.has(key)) return;
        const style = document.createElement('style');
        style.setAttribute('data-cover-fontfaces', key);
        style.textContent = faces.join('\n');
        document.head.appendChild(style);
        injectedFontFaces.add(key);
    }

    // Cover fonts installed on the publishing server (Debian fonts-open-sans plus docker/fonts).
    const COVER_FONT_FAMILIES = ['Open Sans', 'Cormorant SC', 'Encode Sans Semi Condensed', 'Mea Culpa', 'Oswald', 'Poppins'];

    function normalizeFontFamilyName(fam) {
        if (!fam) return '';
        const f = fam.replace(/['"]/g, '').trim();
        if (!f) return '';
        // Illustrator lists the PostScript name first, e.g. "Oswald-Bold, Oswald".
        for (const token of f.split(',')) {
            const key = token.trim().toLowerCase().replace(/-.*$/, '').replace(/\s+/g, '');
            const known = COVER_FONT_FAMILIES.find(name => name.toLowerCase().replace(/\s+/g, '') === key);
            if (known) return known;
        }
        if (f.toLowerCase().includes('opensans')) return 'Open Sans';
        return f;
    }

    // Preview and line-break measurement must use the same weights the server renders.
    const GOOGLE_FONT_MAP = {
        'open sans': 'https://fonts.googleapis.com/css2?family=Open+Sans:ital,wght@0,300..800;1,300..800&display=swap',
        'cormorant sc': 'https://fonts.googleapis.com/css2?family=Cormorant+SC:wght@300;400;500;600;700&display=swap',
        'encode sans semi condensed': 'https://fonts.googleapis.com/css2?family=Encode+Sans+Semi+Condensed:wght@100;200;300;400;500;600;700;800;900&display=swap',
        'mea culpa': 'https://fonts.googleapis.com/css2?family=Mea+Culpa&display=swap',
        'oswald': 'https://fonts.googleapis.com/css2?family=Oswald:wght@200..700&display=swap',
        'poppins': 'https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap'
    };

    function ensureFallbackFontsFromFamilies(families) {
        const fams = Array.isArray(families) ? families.map(f => normalizeFontFamilyName(f || '').toLowerCase()) : [];
        if (!fams.length) return;
        fams.forEach(f => {
            const href = GOOGLE_FONT_MAP[f];
            if (!href) return;
            if (injectedWebFontLinks.has(href)) return;
            const link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = href;
            // Cover editors re-measure line breaks once the font faces are declared.
            link.addEventListener('load', () => window.dispatchEvent(new Event('hoakit-webfonts-loaded')));
            document.head.appendChild(link);
            injectedWebFontLinks.add(href);
        });
    }

    function normalizeFontWeightValue(val) {
        if (!val && val !== 0) return '400';
        const raw = String(val).trim();
        if (/^\d+$/.test(raw)) return raw;
        const lower = raw.toLowerCase().replace(/[\s-]+/g, '');
        if (lower.includes('thin') || lower.includes('hairline')) return '100';
        if (lower.includes('extralight') || lower.includes('ultralight')) return '200';
        if (lower.includes('light')) return '300';
        if (lower.includes('medium')) return '500';
        if (lower.includes('semibold') || lower.includes('demibold')) return '600';
        if (lower.includes('extrabold') || lower.includes('ultrabold')) return '800';
        if (lower.includes('black') || lower.includes('heavy')) return '900';
        if (lower.includes('bold')) return '700';
        return '400';
    }

    function fontWeightLabel(weightStr) {
        const w = String(weightStr);
        switch (w) {
            case '100':
                return 'Thin (100)';
            case '200':
                return 'Extra Light (200)';
            case '300':
                return 'Light (300)';
            case '400':
                return 'Regular (400)';
            case '500':
                return 'Medium (500)';
            case '600':
                return 'Semibold (600)';
            case '700':
                return 'Bold (700)';
            case '800':
                return 'Extra Bold (800)';
            case '900':
                return 'Black (900)';
            default:
                return `Weight ${w}`;
        }
    }

    function handleAuthorOmitBylinePermissionChange(checked) {
        publicationCoverEditor.state.authorOmitBylinePermission = !!checked;
        publicationCoverEditor.state.dirty = true;
        // If permission is granted, default-hide the byline element; user may re-show via eye icon
        const bylineEl = (publicationCoverEditor.state.elements || []).find(e => (e.id || '').toLowerCase() === 'byline');
        if (bylineEl) {
            if (checked && bylineEl.visible !== false) {
                bylineEl.visible = false;
                bylineEl._omitPermissionApplied = true;
            }
            if (!checked && bylineEl.visible === false) {
                // do not auto-show; user controls visibility; leave as-is
            }
            renderCoverElementList();
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
        }
    }

    // Keep background photo proxies in sync when their overlay element moves or changes

    function showInlineBylineWarning(message) {
        const existing = document.getElementById('bylinePermissionWarning');
        if (existing) existing.remove();
        const wrapper = document.createElement('div');
        wrapper.id = 'bylinePermissionWarning';
        wrapper.style.position = 'fixed';
        wrapper.style.zIndex = '10000';
        wrapper.style.top = '20%';
        wrapper.style.left = '50%';
        wrapper.style.transform = 'translateX(-50%)';
        wrapper.style.maxWidth = '50vw';
        wrapper.style.minWidth = '280px';
        wrapper.style.background = '#fff9f0';
        wrapper.style.color = '#8a5a00';
        wrapper.style.border = '1px solid #f0c36d';
        wrapper.style.boxShadow = '0 4px 12px rgba(0,0,0,0.15)';
        wrapper.style.borderRadius = '6px';
        wrapper.style.padding = '14px 16px';
        wrapper.style.fontSize = '14px';
        wrapper.style.lineHeight = '1.4';
        wrapper.style.display = 'flex';
        wrapper.style.alignItems = 'flex-start';
        wrapper.style.gap = '10px';

        const icon = document.createElement('span');
        icon.textContent = '⚠️';
        icon.style.flexShrink = '0';
        icon.style.fontSize = '16px';

        const text = document.createElement('div');
        text.textContent = message || '';

        const closeBtn = document.createElement('button');
        closeBtn.textContent = 'Close';
        closeBtn.style.marginLeft = 'auto';
        closeBtn.style.background = '#fff';
        closeBtn.style.border = '1px solid #d8a534';
        closeBtn.style.color = '#8a5a00';
        closeBtn.style.borderRadius = '4px';
        closeBtn.style.padding = '4px 10px';
        closeBtn.style.cursor = 'pointer';
        closeBtn.onclick = () => wrapper.remove();

        wrapper.appendChild(icon);
        wrapper.appendChild(text);
        wrapper.appendChild(closeBtn);
        document.body.appendChild(wrapper);
    }

    function isAuthorModeActive() {
        return HOAWorkspace.mode === 'author';
    }

    function updateBylinePermissionVisibility() {
        ensureIsAuthorModeFunction();
        const show = isAuthorModeActive();
        const modalWrap = document.getElementById('modal_authorOmitBylineWrap');
        if (modalWrap) modalWrap.style.display = show ? 'flex' : 'none';
        const inlineWrap = document.getElementById('yamlAuthorOmitBylineWrap');
        if (inlineWrap) inlineWrap.style.display = show ? 'flex' : 'none';
    }

    // Insert a new element at the front of the array so it receives the highest z after normalization

    async function openCoverImageBrowser(targetId, editor = publicationCoverEditor) {
        const isCurrent = editor.sessionGuard();
        if (!targetId) return;
        if (typeof showImageSelectionDialog !== 'function') {
            alert('Image picker is unavailable. Please upload/select images from the images-md folder via the editor and try again.');
            return;
        }

        const fileUtilsUrl = (window.HOA_CONFIG && window.HOA_CONFIG.url_path_file_utils) ? window.HOA_CONFIG.url_path_file_utils : '<?php echo $url_path_file_utils; ?>';

        // Mode-aware ids and picker path
        const isAuthorMode = (HOAWorkspaceStorage.getItem('isAuthorMode') || '').toLowerCase() === 'true';
        const selection = typeof getLastPublicationSelection === 'function' ? getLastPublicationSelection() : null;
        const pubFolder = selection?.publicationName || null;
        const authorId = window.HOA_CONFIG?.session?.authorId || window.HOA_CONFIG?.session?.uid || (typeof getAuthorID === 'function' ? getAuthorID() : null) || (typeof COVER_SESSION_USER_ID !== 'undefined' ? COVER_SESSION_USER_ID : null);
        const assnId = (fields && fields.assn_ID && fields.assn_ID.value) ? fields.assn_ID.value : (typeof getAssnID === 'function' ? getAssnID() : '');
        const userId = isAuthorMode ? authorId : assnId;

        const imagesFolder = 'images-md';
        if (userId && pubFolder) {
            // Use project-relative path so get_image_path can resolve against base path
            window.coverPhotoPickerPath = `${pubFolder}/${imagesFolder}/`;
        } else if (userId) {
            // pubFolder not resolved: fall back to currentPath so the picker can still open.
            const currentStoredPath = HOAWorkspaceStorage.getItem('currentPath') || '';
            window.coverPhotoPickerPath = currentStoredPath || 'images-md/';
        }

        const desiredPath = window.coverPhotoPickerPath || null;
        const prevPath = desiredPath ? HOAWorkspaceStorage.getItem('currentPath') : null;
        const prevPathFile = desiredPath ? HOAWorkspaceStorage.getItem('currentPathFile') : null;
        if (desiredPath) {
            HOAWorkspaceStorage.setItem('currentPath', desiredPath);
            HOAWorkspaceStorage.setItem('currentPathFile', desiredPath);
        }

        let pickerActive = true;
        const restorePickerState = () => {
            pickerActive = false;
            if (window.imagePickerOverride && window.imagePickerOverride !== onImageSelected) return;
            if (desiredPath) {
                if (prevPath !== null) HOAWorkspaceStorage.setItem('currentPath', prevPath);
                else HOAWorkspaceStorage.removeItem('currentPath');
                if (prevPathFile !== null) HOAWorkspaceStorage.setItem('currentPathFile', prevPathFile);
                else HOAWorkspaceStorage.removeItem('currentPathFile');
            }
            window.imagePickerOverride = null;
            window.coverPhotoPickerPath = null;
        };
        const onImageSelected = async ({
            relativePath,
            fileName,
            absolutePath
        }) => {
            const el = pickerActive && isCurrent() ? editor.state.elements.find(e => e.id === targetId) : null;
            if (!el) {
                restorePickerState();
                return true;
            }
            const absPath = absolutePath || relativePath;
            const href = hoaRequestUrl(`${fileUtilsUrl}?action=getFile&assn_ID=${encodeURIComponent(userId || '')}&path=${encodeURIComponent(absPath)}`);
            const photoUrlForBg = href; // use served URL so author/userfile paths resolve correctly
            const lower = href.toLowerCase();
            if (lower.endsWith('.svg')) {
                const converted = await editor.actions.convertSvgImageToShape(el, href);
                if (!pickerActive || !isCurrent()) {
                    restorePickerState();
                    return true;
                }
                if (!converted) {
                    // fallback to normal image if conversion fails
                    el.imagePath = href;
                }
            } else {
                el.imagePath = href;
            }
            // Remember local path for compose_cover to resolve without file_utils
            editor.state.photoHref = href;
            editor.state.photoLocalPath = absPath;
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover photo picker selected', {
                    href,
                    absPath,
                    photoUrlForBg
                });
            }
            // If this is the photo swap path, rebuild background directly (serve URL used here)
            editor.actions.coverRebuildBackgroundSvg(href, el, 'change-photo');
            editor.actions.renderCoverOverlay(editor.state.background);
            editor.actions.renderCoverElementList();
            editor.actions.pushCoverHistory();
            restorePickerState();
            return true;
        };
        window.imagePickerOverride = onImageSelected;

        // Prevent double dialogs
        if (typeof imageDialogInProgress !== 'undefined') {
            imageDialogInProgress = true;
        }
        window.imagePickerForceModal = true;
        try {
            const opened = await showImageSelectionDialog(null, { onClose: restorePickerState });
            if (opened === false) restorePickerState();
        } finally {
            window.imagePickerForceModal = false;
        }
    }

    function isMacPlatform() {
        const ua = (navigator.userAgent || '').toLowerCase();
        const plat = (navigator.platform || '').toLowerCase();
        return ua.includes('mac') || plat.includes('mac');
    }

    function isWindowsPlatform() {
        const ua = (navigator.userAgent || '').toLowerCase();
        const plat = (navigator.platform || '').toLowerCase();
        return ua.includes('win') || plat.includes('win');
    }

    async function coverTemplateNameExists(name, scope = (getCoverRuntimeContext().isAuthorMode ? 'author' : 'user')) {
        if (!name) return {
            found: false,
            source: null,
            error: null
        };
        try {
            const ctx = getCoverRuntimeContext();
            const resp = await hoaFetch(`${COVER_TEMPLATES_API}?assn_id=${encodeURIComponent(ctx.assnId || '')}`, {
                credentials: 'same-origin'
            });
            if (!resp.ok) return {
                found: false,
                source: null,
                error: `HTTP ${resp.status}`
            }; // do not force prompt on errors
            const data = await resp.json();
            const templates = Array.isArray(data.templates) ? data.templates : [];
            const match = templates.find(t => (t.name || '').toLowerCase() === name.toLowerCase() && (!scope || t.source === scope));
            if (window?.HOA_CONFIG?.debug) {
                console.debug('coverTemplateNameExists', {
                    name,
                    found: !!match,
                    source: match?.source || null,
                    total: templates.length
                });
            }
            return {
                found: !!match,
                source: match?.source || null,
                error: null
            };
        } catch (e) {
            if (window?.HOA_CONFIG?.debug) {
                console.debug('coverTemplateNameExists error', {
                    name,
                    error: e?.message
                });
            }
            return {
                found: false,
                source: null,
                error: e?.message || 'fetch failed'
            }; // do not force prompt on errors
        }
    }

    async function persistCoverSvgIfNeeded(mergedSvgOverride = null, sourceUrlOverride = null, outputNameOverride = null, options = {}) {
        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover persist entry', {
                outputNameOverride,
                forceOverwrite: !!options.forceOverwrite,
                mergedProvided: !!mergedSvgOverride
            });
        }
        try {
            const bg = publicationCoverEditor.state.background;
            if (!bg || !bg.svgDoc) return null; // only SVG templates can be persisted
            const currentElements = Array.isArray(publicationCoverEditor.state.elements) ? publicationCoverEditor.state.elements : [];
            const elements = options.saveMode === 'template' ?
                publicationCoverEditor.actions.coverElementsForTemplate(currentElements) : currentElements;
            // If an explicit merged SVG was provided, allow save even if elements are empty (e.g., base-only edits)
            if (!elements.length && !mergedSvgOverride) return null;

            const sourceUrl = sourceUrlOverride || (publicationCoverEditor.state.background && publicationCoverEditor.state.background.sourceUrl) || publicationCoverEditor.currentTemplate;
            let mergedSvg = mergedSvgOverride || await buildMergedSvg(bg, elements, true);
            // If we received a merged SVG (e.g., from compose response), still strip template text/shapes
            // to avoid preserving the original Title/Subtitle in the saved file.
            mergedSvg = sanitizeMergedSvgString(mergedSvg);
            // If merged SVG is missing our overlay group but we have elements, rebuild once; if still missing, append a minimal overlay group string
            let hasOverlays = mergedSvg && mergedSvg.includes('hoakit-overlays');
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover persist: initial overlay presence', {
                    hasOverlays,
                    mergedHead: mergedSvg ? mergedSvg.slice(0, 180) : null
                });
            }
            if (!hasOverlays && Array.isArray(elements) && elements.length) {
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover persist: overlay group missing, rebuilding merge');
                }
                mergedSvg = await buildMergedSvg(bg, elements, true);
                hasOverlays = mergedSvg && mergedSvg.includes('hoakit-overlays');
                if (!hasOverlays) {
                    // Fallback: append overlays manually as a string before </svg>
                    const overlay = buildOverlaySvgString(elements);
                    if (overlay) {
                        const before = mergedSvg;
                        mergedSvg = mergedSvg.replace(/<\/svg>\s*$/i, overlay + '</svg>');
                        if (mergedSvg === before) {
                            mergedSvg = before + overlay + '</svg>';
                        }
                        hasOverlays = true;
                        if (window?.HOA_CONFIG?.debug) {
                            console.debug('cover persist: appended overlay fallback string', {
                                overlayHead: overlay.slice(0, 160)
                            });
                        }
                    }
                }
            }
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover persist: final overlay presence', {
                    hasOverlays,
                    mergedHead: mergedSvg ? mergedSvg.slice(0, 200) : null
                });
            }
            if (!mergedSvg) return null;

            // Inject a small metadata comment so saved SVGs reflect the edited state (and differ from globals)
            const stamp = `<!-- HOA-Kit cover edited ${new Date().toISOString()} elements=${elements.length} -->\n`;
            const mergedToSave = stamp + mergedSvg.replace(/^<\?xml[^>]*>\s*/i, '');

            const baseName = coverFileNameFromUrl(sourceUrl || publicationCoverEditor.currentTemplate || '');
            const outputName = outputNameOverride || nextCoverCopyName(baseName);
            const saveMode = options.saveMode || 'document';
            const publicationName = getLastPublicationSelection()?.publicationName || '';

            // Guard against silent overwrite unless explicitly forced
            const forceOverwrite = !!options.forceOverwrite;
            if (!forceOverwrite) {
                const targetScope = options.targetScope || (getCoverRuntimeContext().isAuthorMode ? 'author' : 'user');
                const exists = await coverTemplateNameExists(outputName, targetScope);
                const currentRef = publicationCoverEditor.currentTemplate || publicationCoverEditor.savedTemplate || '';
                const currentBase = currentRef ? coverFileNameFromUrl(currentRef) : '';
                const nameClashWithCurrent = currentBase && currentBase.toLowerCase() === outputName.toLowerCase();
                const shouldPrompt = exists.found || nameClashWithCurrent;
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover persist overwrite check', {
                        outputName,
                        exists,
                        currentBase,
                        nameClashWithCurrent,
                        shouldPrompt
                    });
                }
                if (shouldPrompt) {
                    const where = exists.source ? ` in ${exists.source} templates` : '';
                    const msg = exists.found ? `"${outputName}" already exists${where}. Overwrite?` : `You are about to overwrite "${outputName}" (current template). Proceed?`;
                    const ok = window.confirm(msg);
                    if (!ok) return null;
                }
            }

            const resp = await hoaFetch(COVER_SAVE_SVG_API, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    svg_content: mergedToSave,
                    output_name: outputName,
                    assn_id: getCoverRuntimeContext().assnId || '',
                    save_mode: saveMode,
                    publication: publicationName
                })
            });
            const text = await resp.text();
            let data = null;
            try {
                data = text ? JSON.parse(text) : null;
            } catch (eParse) {
                console.error('Persist SVG: invalid JSON', {
                    status: resp.status,
                    text: text?.slice(0, 200)
                });
                throw new Error(`Invalid JSON (${resp.status})`);
            }
            if (!resp.ok || !data?.success) {
                console.error('Persist SVG failed', {
                    status: resp.status,
                    data,
                    text: text?.slice(0, 200)
                });
                throw new Error((data && data.error) || `HTTP ${resp.status}`);
            }
            if (saveMode === 'document') {
                publicationCoverEditor.state.savedSvgUrl = data.url;
                publicationCoverEditor.state.savedSvgPath = data.path;
            }
            return {
                url: data.url,
                path: data.path
            };
        } catch (err) {
            console.error('Persist SVG failed:', err);
            return null;
        }
    }

    function canonicalizeFontFamilyForSvg(fam) {
        const normalized = normalizeFontFamilyName(fam || '');
        if (!normalized) return '';
        if (normalized.toLowerCase() === 'open sans') return 'Open Sans';
        return normalized;
    }

    // Minimal overlay serializer fallback (used only if DOM merge somehow drops overlays)


    async function verifySavedSvgMatches(url, expectedSvg, outputName) {
        try {
            if (!url || !expectedSvg) return;
            const resp = await hoaFetch(url + (url.includes('?') ? '&' : '?') + 'cb=' + Date.now(), {
                credentials: 'same-origin'
            });
            if (!resp.ok) return;
            const text = await resp.text();
            const sameLength = (text || '').length === (expectedSvg || '').length;
            if (sameLength && text === expectedSvg) return; // matches exactly

            // If mismatch, just warn (avoid duplicate saves)
            console.warn('Saved SVG content mismatch; not overwriting', {
                url,
                expectedLen: (expectedSvg || '').length,
                savedLen: (text || '').length
            });
        } catch (err) {
            console.warn('verifySavedSvgMatches failed', err);
        }
    }

    function parseCoverTemplateLocation(url) {
        if (!url) return {
            source: null,
            name: null
        };
        let cleaned = url.split('#')[0].split('?')[0];
        let name = cleaned.split('/').pop();
        try {
            const u = new URL(url, window.location.origin);
            const qPath = u.searchParams.get('path');
            if (qPath) {
                const decodedPath = decodeURIComponent(qPath);
                const tail = decodedPath.split('/').pop();
                if (tail) {
                    name = tail;
                    cleaned = decodedPath;
                }
            }
        } catch (_e) {}
        if (cleaned.includes('/publications/cover_templates/')) return {
            source: 'shared',
            name
        };
        if (cleaned.includes('/authorfiles/')) return {
            source: 'author',
            name
        };
        if (cleaned.includes('/userfiles/')) return {
            source: 'user',
            name
        };
        const ctx = getCoverRuntimeContext();
        return {
            source: ctx.isAuthorMode ? 'author' : 'user',
            name
        };
    }

    function deriveCoverSiblingOutputUrls(templateUrl, assnOverride = null) {
        if (!templateUrl) return {
            png: '',
            jpg: '',
            pdf: ''
        };

        const ctx = getCoverRuntimeContext();
        const currentUserId = assnOverride || ctx.fileUserId;
        const swapExt = (val, ext) => {
            if (!val) return '';
            return val.replace(/\.[^.\/\?]+(?:\?.*)?$/i, '.' + ext);
        };

        try {
            const u = new URL(templateUrl, window.location.origin);
            const qPath = u.searchParams.get('path');
            if (qPath) {
                const decodedPath = decodeURIComponent(qPath);
                const pngPath = swapExt(decodedPath, 'png');
                const jpgPath = swapExt(decodedPath, 'jpg');
                const pdfPath = swapExt(decodedPath, 'pdf');
                return {
                    png: hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(pngPath)}`),
                    jpg: hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(jpgPath)}`),
                    pdf: hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(pdfPath)}`)
                };
            }
        } catch (_e) {}

        const clean = templateUrl.split('#')[0].split('?')[0];
        const base = clean.replace(/\.[^.\/]+$/i, '');
        return {
            png: base ? `${base}.png` : '',
            jpg: base ? `${base}.jpg` : '',
            pdf: base ? `${base}.pdf` : ''
        };
    }

    function toServedCoverUrl(rawUrl, assnOverride = null) {
        if (!rawUrl) return rawUrl;
        rawUrl = resolveDocumentCoverAssetUrl(rawUrl);
        if (/authorfiles\//i.test(rawUrl) || /userfiles\//i.test(rawUrl) || /path=authorfiles%2F/i.test(rawUrl) || /path=userfiles%2F/i.test(rawUrl)) return rawUrl;
        const ctx = getCoverRuntimeContext();
        try {
            const testUrl = new URL(rawUrl, window.location.origin);
            const pathLower = (testUrl.pathname || '').toLowerCase();
            // If already an absolute authorfiles/userfiles URL, prefer it directly (avoid proxy 404s)
            if (/^https?:/i.test(testUrl.href) && (pathLower.includes('/docs_factory/authorfiles/') || pathLower.includes('/docs_factory/userfiles/'))) {
                return rawUrl;
            }
        } catch (_e) {}
        const normalizeFsPathToRel = (p) => {
            // Strip absolute filesystem prefix down to docs_factory/... if present
            if (/^\/?Users\//i.test(p)) {
                const m = p.match(/docs_factory\/(authorfiles|userfiles)\/[^\s]+$/i);
                if (m && m[0]) return m[0];
            }
            return p;
        };

        const ensureTemplatesPrefixIfAuthor = (p) => {
            if (!p) return p;
            const cleaned = p.replace(/^\/+/, '');
            if (!ctx.isAuthorMode) return cleaned;
            // Leave authorfiles/userfiles intact for file_utils
            return cleaned;
        };

        const currentUserId = assnOverride || ctx.fileUserId;

        try {
            const normalizedInput = normalizeFsPathToRel(rawUrl);
            const u = new URL(normalizedInput, window.location.origin);
            if (/file_functions\.php\?action=getFile/i.test(u.toString())) {
                const pathParam = u.searchParams.get('path');
                if (pathParam) {
                    const rel = ensureTemplatesPrefixIfAuthor(decodeURIComponent(pathParam));
                    return hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`);
                }
                return rawUrl;
            }
            const pathParam = u.searchParams.get('path');
            if (pathParam) {
                const rel = ensureTemplatesPrefixIfAuthor(decodeURIComponent(pathParam));
                return hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`);
            }
            const path = (u.pathname || '').replace(/^\//, '');
            // Cover templates are already web-served; avoid proxying through file_utils to prevent mode/path issues
            if (path.includes('/cover_templates/')) {
                return rawUrl;
            }
            if (path.startsWith('docs_factory/userfiles/') || path.startsWith('docs_factory/authorfiles/')) {
                // Preserve the userfiles/authorfiles prefix so file_utils can locate the file
                const relRaw = decodeURIComponent(path.replace(/^docs_factory\//, ''));
                const rel = ensureTemplatesPrefixIfAuthor(relRaw);
                return hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`);
            }
        } catch (_e) {}
        // Relative author-mode cover assets (e.g., Directors_Handbook/cover/...) need templates/ prefix to resolve
        if (ctx.isAuthorMode && !/^https?:/i.test(rawUrl) && !rawUrl.startsWith('/')) {
            const rel = ensureTemplatesPrefixIfAuthor(rawUrl);
            if (rel && rel !== rawUrl) {
                return hoaRequestUrl(`${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`);
            }
        }
        return rawUrl;
    }

    function buildCoverElementsFromDialog() {
        const title = getElementValue('modal_yamlTitle').trim();
        const subtitle = getElementValue('modal_yamlSubtitle').trim();
        const date = getElementValue('modal_yamlDate').trim();
        const accent = getElementValue('modal_accentColor') || ACCENT_DEFAULT;

        // Simple defaults; coordinates are absolute pixels and may be adjusted later via UI
        const baseX = 180;
        const baseW = 1400;
        const lineH = 80;
        const startY = 360;

        const elements = [];
        if (title) {
            elements.push({
                id: 'title',
                displayId: 'Title',
                type: 'text',
                x: baseX,
                y: startY,
                width: baseW,
                height: lineH,
                color: accent,
                opacity: 1,
                font: {
                    family: '',
                    size: 36,
                    weight: 'bold',
                    style: 'normal'
                },
                text: title
            });
        }
        if (subtitle) {
            elements.push({
                id: 'subtitle',
                displayId: 'Subtitle',
                type: 'text',
                x: baseX,
                y: startY + 90,
                width: baseW,
                height: lineH,
                color: '#333333',
                opacity: 1,
                font: {
                    family: '',
                    size: 24,
                    weight: 'normal',
                    style: 'normal'
                },
                text: subtitle
            });
        }
        if (date) {
            elements.push({
                id: 'date',
                displayId: 'Date',
                type: 'text',
                x: baseX,
                y: startY + 180,
                width: baseW,
                height: lineH,
                color: '#444444',
                opacity: 1,
                font: {
                    family: '',
                    size: 18,
                    weight: 'normal',
                    style: 'normal'
                },
                text: date
            });
        }
        return elements;
    }

    function setCoverComposeSpinner(visible) {
        const sp = publicationCoverEditor.element('coverComposeSpinner');
        if (!sp) return;
        sp.style.display = visible ? 'inline-block' : 'none';
    }

    function nextCoverCopyName(rawName) {
        const base = (rawName || 'cover').split('/').pop();
        let stem = base.replace(/\.svg$/i, '').replace(/(-edited)+$/i, '').trim();
        const m = stem.match(/ copy (\d+)$/i);
        if (m) {
            const n = parseInt(m[1], 10) || 1;
            stem = stem.replace(/ copy (\d+)$/i, '');
            return `${stem} copy ${n + 1}.svg`;
        }
        return `${stem} copy 2.svg`;
    }

    function coverFileNameFromUrl(url) {
        if (!url) return 'cover.svg';
        try {
            const u = new URL(url, window.location.origin);
            // file_functions.php URLs carry the file in their path parameter (already decoded).
            const pathParam = u.searchParams.get('path');
            const candidate = pathParam ? pathParam.split('/').pop() : decodeURIComponent((u.pathname || '').split('/').pop());
            if (candidate) return candidate;
        } catch (_e) {}
        return (url.split('?')[0] || '').split('/').pop() || 'cover.svg';
    }

    function ensureSvgExtension(name) {
        if (!name) return 'cover.svg';
        return name.toLowerCase().endsWith('.svg') ? name : `${name}.svg`;
    }

    async function saveCoverAsTemplate() {
        if (!publicationCoverEditor.currentTemplate || !publicationCoverEditor.state.background || !publicationCoverEditor.state.background.dataUrl) {
            showAlert && showAlert({
                title: 'Cover Builder',
                message: 'Select and load a cover template before saving.',
                type: 'warning'
            });
            return;
        }

        updateBylinePermissionVisibility();
        setCoverComposeSpinner(true);

        const tplSourceUrl = (publicationCoverEditor.state.background && publicationCoverEditor.state.background.sourceUrl) || publicationCoverEditor.currentTemplate;
        const tpl = parseCoverTemplateLocation(tplSourceUrl);
        const elements = publicationCoverEditor.state.elements && publicationCoverEditor.state.elements.length ? publicationCoverEditor.state.elements : buildCoverElementsFromDialog();
        const elementsSnapshot = JSON.parse(JSON.stringify(elements || []));
        publicationCoverEditor.state.elements = normalizeCoverElements(elements);

        // Ensure text expressions and accent palette are applied before persisting
        await applyCoverTextFromDialog();
        await maybeApplyAccentPaletteToElements();

        let mergedSvg;
        try {
            mergedSvg = await buildMergedSvg(publicationCoverEditor.state.background,
                publicationCoverEditor.actions.coverElementsForTemplate(publicationCoverEditor.state.elements), true);
        } catch (error) {
            setCoverComposeSpinner(false);
            console.error('Preparing the cover template failed:', error);
            showAlert && showAlert({
                title: 'Cover Builder',
                message: `The template could not be prepared: ${error.message}`,
                type: 'danger'
            });
            return;
        }
        const savedDesignSignature = publicationCoverEditor.designSignature();
        if (window?.HOA_CONFIG?.debug) {
            console.debug('composeCoverNow mergedSvg head', mergedSvg ? mergedSvg.slice(0, 200) : null);
        }
        if (!mergedSvg) {
            setCoverComposeSpinner(false);
            showAlert && showAlert({
                title: 'Cover Builder',
                message: 'Preview merge failed. Please reload the cover template and try again.',
                type: 'warning'
            });
            return;
        }

        const baseName = coverFileNameFromUrl(publicationCoverEditor.currentTemplate || tplSourceUrl || tpl.name || 'cover.svg');
        const defaultSaveName = ensureSvgExtension(decodeURIComponent(baseName));
        const nameResult = await promptCoverSaveName(defaultSaveName, tpl.source, {
            mode: 'template'
        });
        if (!nameResult || !nameResult.name) {
            setCoverComposeSpinner(false);
            return;
        }
        const {
            name: chosenName,
            overwriteApproved
        } = nameResult;

        try {
            const svgPersistResult = await persistCoverSvgIfNeeded(mergedSvg, tplSourceUrl, chosenName, {
                forceOverwrite: !!overwriteApproved,
                saveMode: 'template'
            });
            if (svgPersistResult && svgPersistResult.url) {
                publicationCoverEditor.currentTemplate = svgPersistResult.url;
                publicationCoverEditor.savedTemplate = svgPersistResult.url;
                publicationCoverEditor.markDesignSaved('template', savedDesignSignature);
                if (publicationCoverEditor.state.background) {
                    publicationCoverEditor.state.background.sourceUrl = svgPersistResult.url;
                }
                // Persist selection in the in-memory YAML so reopening the dialog keeps the thumbnail
                if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
                if (!fullYamlObjectForModal.cover) fullYamlObjectForModal.cover = {};
                fullYamlObjectForModal.cover_template = svgPersistResult.url;
                // Do NOT overwrite existing doc cover output_svg; keep doc cover visible in doc section
                publicationCoverEditor.previewCleared = false;
                updateCoverTemplateStatusLabel();
            } else {
                showAlert && showAlert({
                    title: 'Cover Builder',
                    message: 'Save failed. Please try again.',
                    type: 'warning'
                });
            }
        } catch (err) {
            console.error('Save cover as template failed:', err);
            showAlert && showAlert({
                title: 'Cover Builder',
                message: `Save failed: ${err.message}`,
                type: 'danger'
            });
        } finally {
            setCoverComposeSpinner(false);
        }
    }

    async function composeCoverNow({ automatic = false } = {}) {
        const initialState = publicationCoverEditor.state;
        const initialRoot = publicationCoverEditor.root;
        if (window?.HOA_CONFIG?.debug) {
            console.debug('composeCoverNow entry');
        }
        const coverCtx = getCoverRuntimeContext();
        if (window?.HOA_CONFIG?.debug) {
            console.debug('composeCoverNow context', {
                coverContext: coverCtx,
                staticCoverModeAtPageLoad: COVER_IS_AUTHOR_MODE,
                currentCoverTemplate: publicationCoverEditor.currentTemplate,
                savedSvgUrl: publicationCoverEditor.state?.savedSvgUrl || '',
                photoHref: publicationCoverEditor.state?.photoHref || '',
                photoLocalPath: publicationCoverEditor.state?.photoLocalPath || ''
            });
        }
        if (!publicationCoverEditor.currentTemplate || !publicationCoverEditor.state.background || !publicationCoverEditor.state.background.dataUrl) {
            showAlert && showAlert({
                title: 'Cover Builder',
                message: 'Select and load a cover template before composing.',
                type: 'warning'
            });
            return;
        }
        updateBylinePermissionVisibility();
        setCoverComposeSpinner(true);
        const tplSourceUrl = (publicationCoverEditor.state.background && publicationCoverEditor.state.background.sourceUrl) || publicationCoverEditor.currentTemplate;
        const tpl = parseCoverTemplateLocation(tplSourceUrl);
        const elements = publicationCoverEditor.state.elements && publicationCoverEditor.state.elements.length ? publicationCoverEditor.state.elements : buildCoverElementsFromDialog();
        publicationCoverEditor.state.elements = normalizeCoverElements(elements);
        const elementsSnapshot = JSON.parse(JSON.stringify(publicationCoverEditor.state.elements || []));
        const hasBackgroundPhoto = elements.some(el => el.isBackgroundProxy) ||
            Array.from(publicationCoverEditor.state.background.svgDoc?.querySelectorAll('image') || [])
            .some(image => !image.closest('#hoakit-overlays'));
        // Work on a local copy of YAML data for persistence
        const yamlData = JSON.parse(JSON.stringify(fullYamlObjectForModal || {}));
        const lastSelection = getLastPublicationSelection();
        const publicationName = lastSelection?.publicationName || null;

        // Ensure text expressions and accent palette are applied before composing
        await applyCoverTextFromDialog();
        await maybeApplyAccentPaletteToElements();

        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover compose elements snapshot', (publicationCoverEditor.state.elements || []).map(el => ({
                id: el.id,
                type: el.type,
                x: el.x,
                y: el.y,
                w: el.width,
                h: el.height,
                text: el.text,
                color: el.color,
                fill: el.fill,
                opacity: el.opacity
            })));
        }

        // Prompt for edited SVG name (avoid silent overwrite, keep local copy)
        // Preserve spaces; do not URL-encode for the save prompt
        const baseNameCompose = coverFileNameFromUrl(publicationCoverEditor.currentTemplate || tplSourceUrl || tpl.name || 'cover.svg');
        const defaultSaveName = ensureSvgExtension(decodeURIComponent(baseNameCompose));
        const nameResult = automatic ?
            { name: nextCoverCopyName(defaultSaveName), overwriteApproved: false } :
            await promptCoverSaveName(defaultSaveName, tpl.source, {
                mode: 'doc',
                publicationName
            });
        if (!nameResult || !nameResult.name) {
            setCoverComposeSpinner(false);
            return;
        }
        const {
            name: chosenName,
            overwriteApproved
        } = nameResult;

        const normalizeImagePathForServer = (p) => {
            if (!p) return p;
            try {
                const urlObj = new URL(p, window.location.origin);
                if (urlObj.searchParams.has('path')) {
                    return decodeURIComponent(urlObj.searchParams.get('path'));
                }
            } catch (_e) {}
            // If it already starts with authorfiles/userfiles/publications, treat as relative path
            if (/^(?:docs_factory\/)?(?:authorfiles|userfiles|publications)\//i.test(p)) {
                return p;
            }
            // If it’s an absolute URL into authorfiles/userfiles, strip origin
            if (/\/(authorfiles|userfiles|publications)\//i.test(p)) {
                const parts = p.split(/\/(authorfiles|userfiles|publications)\//i);
                if (parts.length >= 3) {
                    return parts[1] + '/' + parts[2];
                }
            }
            return p;
        };

        // Normalize background photo to doc-local served URL and update proxies before compose
        const deriveDocLocalPhotoHref = () => {
            if (!hasBackgroundPhoto) return '';
            const fromPath = publicationCoverEditor.state.photoLocalPath ? buildServedPhotoUrl(stripDocsFactoryPrefix(publicationCoverEditor.state.photoLocalPath)) : '';
            const fromHref = publicationCoverEditor.state.photoHref || '';
            return fromPath || fromHref || '';
        };
        const docLocalPhotoHref = deriveDocLocalPhotoHref();
        if (window?.HOA_CONFIG?.debug) {
            console.debug('composeCoverNow docLocalPhotoHref', docLocalPhotoHref, 'photoLocalPath', publicationCoverEditor.state.photoLocalPath);
        }
        if (docLocalPhotoHref) {
            publicationCoverEditor.state.photoHref = docLocalPhotoHref;
            // If href contains a path param, store it back to photoLocalPath so server gets a doc-local path
            try {
                const u = new URL(docLocalPhotoHref, window.location.origin);
                const p = u.searchParams.get('path');
                if (p) publicationCoverEditor.state.photoLocalPath = p;
            } catch (_e) {}
            publicationCoverEditor.state.elements = publicationCoverEditor.state.elements.map(el => {
                if (el && el.isBackgroundProxy) {
                    return {
                        ...el,
                        imagePath: docLocalPhotoHref
                    };
                }
                return el;
            });
        }

        // Normalize elements (especially background proxy) to use doc-local photo URL
        const elementsNormalized = elements.map(el => {
            if (el && el.isBackgroundProxy && docLocalPhotoHref) {
                return {
                    ...el,
                    imagePath: docLocalPhotoHref
                };
            }
            return el;
        });

        const elementsForServer = elementsNormalized.map(el => {
            const clone = {
                ...el
            };
            if (clone.isBackgroundProxy) {
                const localPath = publicationCoverEditor.state.photoLocalPath || normalizeImagePathForServer(stripDocsFactoryPrefix(clone.imagePath)) || publicationCoverEditor.state.photoHref;
                clone.imagePath = stripDocsFactoryPrefix(localPath);
            } else if (clone.type === 'image') {
                clone.imagePath = normalizeImagePathForServer(stripDocsFactoryPrefix(clone.imagePath));
            }
            delete clone.isBackgroundProxy;
            delete clone.targetPhotoId;
            return clone;
        });

        // Persist byline omit permission into YAML
        if (yamlData) {
            yamlData.author_omit_byline_permission = !!publicationCoverEditor.state.authorOmitBylinePermission;
            yamlData.cover = yamlData.cover || {};
            yamlData.cover.author_omit_byline_permission = !!publicationCoverEditor.state.authorOmitBylinePermission;
        }

        const exportFormat = publicationCoverEditor.state.exportFormat || 'jpeg-high';
        const exportQuality = publicationCoverEditor.state.exportQuality != null ? publicationCoverEditor.state.exportQuality : getExportQualityForFormat(exportFormat);
        const exportExt = exportFormat.startsWith('jpeg') ? 'jpg' : 'png';
        const chosenBase = (chosenName || '').replace(/\.(svg|pdf|png|jpg|jpeg)$/i, '') || 'cover_composed';
        const outputName = `${chosenBase}.${exportExt}`;

        // Ensure background href is current (doc-local photo) before merging
        if (hasBackgroundPhoto && (publicationCoverEditor.state.photoHref || publicationCoverEditor.state.photoLocalPath)) {
            const hrefForBg = publicationCoverEditor.state.photoHref || buildServedPhotoUrl(publicationCoverEditor.state.photoLocalPath) || publicationCoverEditor.state.photoLocalPath;
            coverRebuildBackgroundSvg(hrefForBg, null, 'pre-compose-refresh');
            // Keep background imageAbsHref in sync so merged SVG uses doc-local
            if (publicationCoverEditor.state.background) {
                publicationCoverEditor.state.background.imageAbsHref = hrefForBg;
            }
        }

        // Force next swap to rebuild even if href/box unchanged
        publicationCoverEditor.state.photoSwapCache = null;

        // Build a merged SVG so server rasterization matches the on-screen preview
        const mergedSvgRaw = await buildMergedSvg(publicationCoverEditor.state.background, elementsNormalized, true);
        const mergedSvg = sanitizeMergedSvgString(mergedSvgRaw);
        const templateMatchesSavedDesign = publicationCoverEditor.savedDesigns.template === publicationCoverEditor.designSignature();
        if (!mergedSvg) {
            setCoverComposeSpinner(false);
            showAlert && showAlert({
                title: 'Cover Builder',
                message: 'Preview merge failed. Please reload the cover template and try again.',
                type: 'warning'
            });
            return;
        }

        let composeOverwrite = !!overwriteApproved;

        const normalizePossiblyEncodedPath = (raw) => {
            if (!raw || typeof raw !== 'string') return raw || '';
            let val = raw.trim();
            for (let i = 0; i < 3; i++) {
                try {
                    const dec = decodeURIComponent(val);
                    if (dec === val) break;
                    val = dec;
                } catch (_e) {
                    break;
                }
            }
            return val;
        };

        const sendComposeRequest = async () => {
            if (automatic && (publicationCoverEditor.state !== initialState ||
                publicationCoverEditor.root !== initialRoot || !initialRoot?.isConnected)) {
                throw new Error('Publication Properties was closed before the initial cover could be saved.');
            }
            const yamlPhotoPath = (yamlData && yamlData.cover && (yamlData.cover.photo_path || yamlData.cover.photo_local_path)) || '';
            const yamlPhotoHref = (yamlData && yamlData.cover && yamlData.cover.photo_href) || '';
            const payload = {
                template_source: tpl.source,
                template_name: tpl.name,
                elements: elementsForServer,
                output_name: outputName,
                export_format: exportFormat,
                export_quality: exportQuality,
                assn_id: coverCtx.assnId || '',
                publication: publicationName,
                merged_svg: mergedSvg || null,
                force_overwrite: composeOverwrite,
                photo_path: hasBackgroundPhoto ? normalizePossiblyEncodedPath(publicationCoverEditor.state.photoLocalPath || yamlPhotoPath || '') : '',
                photo_href: hasBackgroundPhoto ? normalizePossiblyEncodedPath(publicationCoverEditor.state.photoHref || yamlPhotoHref || '') : ''
            };
            if (window?.HOA_CONFIG?.debug) {
                console.debug('compose payload', {
                    template_source: payload.template_source,
                    template_name: payload.template_name,
                    publication: payload.publication,
                    output_name: payload.output_name,
                    export_format: payload.export_format,
                    export_quality: payload.export_quality,
                    assn_id: payload.assn_id,
                    force_overwrite: payload.force_overwrite,
                    photo_path: payload.photo_path,
                    photo_href: payload.photo_href,
                    elementsCount: Array.isArray(payload.elements) ? payload.elements.length : 0,
                    coverContext: coverCtx
                });
            }
            const resp = await hoaFetch(COVER_COMPOSE_API, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify(payload)
            });
            const text = await resp.text();
            let data = null;
            try {
                data = text ? JSON.parse(text) : null;
            } catch (parseErr) {
                throw new Error(`Invalid JSON response (${resp.status}): ${text?.slice(0, 200) || ''}`);
            }
            return {
                resp,
                data,
                text
            };
        };

        try {
            let {
                resp,
                data,
                text
            } = await sendComposeRequest();

            if ((resp && resp.status === 409) || data?.conflict) {
                if (automatic) throw new Error('A cover already exists with the automatic save name. Save it manually to choose a different name.');
                const ok = window.confirm('A cover with that name already exists. Overwrite it?');
                if (!ok) {
                    setCoverComposeSpinner(false);
                    return;
                }
                composeOverwrite = true;
                ({
                    resp,
                    data,
                    text
                } = await sendComposeRequest());
            }

            if (!resp.ok || !data || !data.success) {
                throw new Error((data && data.error) || `HTTP ${resp.status}`);
            }
            if (window?.HOA_CONFIG?.debug) {
                console.debug('composeCoverNow response', {
                    width: data.width,
                    height: data.height,
                    svg: data.svg,
                    svg_path: data.svg_path,
                    png: data.png,
                    pdf: data.pdf,
                    photo_href: data.photo_href,
                    photo_path: data.photo_path,
                    cover_url_base: data.cover_url_base,
                    cover_path: data.cover_path,
                    coverContext: coverCtx
                });
            }
            const servedPng = data.png ? (toServedCoverUrl(data.png) || data.png) : '';
            const servedPdf = data.pdf ? (toServedCoverUrl(data.pdf) || data.pdf) : '';
            const servedSvg = data.svg ? (toServedCoverUrl(data.svg) || data.svg) : '';

            const clearCoverOutputFamily = (coverObj) => {
                if (!coverObj || typeof coverObj !== 'object') return;
                delete coverObj.output_png;
                delete coverObj.output_jpg;
                delete coverObj.output_jpeg;
                delete coverObj.output_pdf;
                delete coverObj.output_path;
                delete coverObj.output_svg;
                delete coverObj.output_svg_path;
            };

            // New compose → reset existence cache so buttons re-evaluate with fresh assets
            publicationCoverEditor.assetExistenceCache.clear();
            const assignRaster = (url) => {
                if (!url) return;
                const low = url.toLowerCase();
                if (low.endsWith('.png')) publicationCoverEditor.state.outputRasterPngUrl = url;
                if (low.endsWith('.jpg') || low.endsWith('.jpeg')) publicationCoverEditor.state.outputRasterJpgUrl = url;
                publicationCoverEditor.state.outputRasterUrl = url;
            };
            assignRaster(servedPng);
            publicationCoverEditor.state.outputPath = data.path;
            publicationCoverEditor.state.outputPdf = servedPdf || publicationCoverEditor.state.outputPdf;
            publicationCoverEditor.state.outputPdfPath = data.pdf_path || publicationCoverEditor.state.outputPdfPath;
            if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
            fullYamlObjectForModal.cover = fullYamlObjectForModal.cover || {};
            clearCoverOutputFamily(fullYamlObjectForModal.cover);
            if (data.png) {
                const low = data.png.toLowerCase();
                if (low.endsWith('.png')) fullYamlObjectForModal.cover.output_png = data.png;
                if (low.endsWith('.jpg') || low.endsWith('.jpeg')) fullYamlObjectForModal.cover.output_jpg = data.png;
            }
            fullYamlObjectForModal.cover.output_pdf = data.pdf || fullYamlObjectForModal.cover.output_pdf || '';
            rememberCoverAssetExistence(data.png, true);
            rememberCoverAssetExistence(servedPng, true);
            rememberCoverAssetExistence(data.pdf || publicationCoverEditor.state.outputPdf, !!(data.pdf || publicationCoverEditor.state.outputPdf));
            rememberCoverAssetExistence(servedPdf || data.pdf, !!(servedPdf || data.pdf));
            if (!hasBackgroundPhoto) {
                for (const cover of [fullYamlObjectForModal.cover, yamlData.cover]) {
                    for (const key of ['photo_href', 'photo_path', 'photo_local_path', 'photo_id']) delete cover[key];
                }
                publicationCoverEditor.state.photoHref = '';
                publicationCoverEditor.state.photoLocalPath = '';
                publicationCoverEditor.state.photoId = '';
                publicationCoverEditor.state.photoFrame = null;
            }
            if (data.photo_href) {
                fullYamlObjectForModal.cover.photo_href = data.photo_href;
                publicationCoverEditor.state.photoHref = data.photo_href;
            }
            if (data.photo_path) {
                fullYamlObjectForModal.cover.photo_path = data.photo_path;
                publicationCoverEditor.state.photoLocalPath = data.photo_path;
            }
            updateCoverDownloadButtons();
            validateCoverDownloadSources();
            // After compose, rescan the cover folder so download buttons reflect actual files
            try {
                await refreshCoverAssetsFromFolder();
            } catch (_e) {}
            if (data.svg) {
                publicationCoverEditor.state.savedSvgUrl = data.svg;
                publicationCoverEditor.state.savedSvgPath = data.svg_path || '';
                publicationCoverEditor.currentTemplate = data.svg;
                publicationCoverEditor.savedTemplate = data.svg;
                if (publicationCoverEditor.state.background) {
                    publicationCoverEditor.state.background.sourceUrl = data.svg;
                    publicationCoverEditor.state.background.templateUrl = data.svg;
                }
                fullYamlObjectForModal.cover.output_svg = data.svg;
                // Track doc-specific cover for browser: store under cover.template too
                fullYamlObjectForModal.cover.template = data.svg;
                rememberCoverAssetExistence(data.svg, true);
                rememberCoverAssetExistence(servedSvg, true);
            }
            updateCoverDownloadButtons();
            const cacheBustSrc = data.png + (data.png.includes('?') ? '&' : '?') + 'v=' + Date.now();
            const svgBust = data.svg ? data.svg + (data.svg.includes('?') ? '&' : '?') + 'v=' + Date.now() : '';
            const preview = publicationCoverEditor.element('coverBuilderPreview');
            if (preview && publicationCoverEditor.state.background) {
                // Refresh background to new SVG for render, preserving current dataUrl if set
                if (svgBust) {
                    publicationCoverEditor.state.background.sourceUrl = svgBust;
                    publicationCoverEditor.state.background.templateUrl = svgBust;
                }
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            // Restore element visibility/state from snapshot so hidden elements persist after compose
            publicationCoverEditor.state.elements = normalizeCoverElements(elementsSnapshot);
            renderCoverElementList();
            // Update proof with latest composed PNG (higher quality look than vector dialog)
            const proofBody = publicationCoverEditor.element('coverBuilderProofBody');
            if (proofBody) {
                proofBody.innerHTML = '';
                const wrapper = document.createElement('div');
                wrapper.style.width = '100%';
                wrapper.style.height = '100%';
                wrapper.style.display = 'grid';
                wrapper.style.placeItems = 'center';

                const img = document.createElement('img');
                img.src = cacheBustSrc;
                img.alt = 'Cover proof';
                img.style.width = '100%';
                img.style.height = '100%';
                img.style.objectFit = 'contain';
                img.style.display = 'block';

                img.addEventListener('load', () => {
                    const pb = proofBody.getBoundingClientRect();
                    if (window?.HOA_CONFIG?.debug) {
                        console.debug('proof image loaded', {
                            naturalWidth: img.naturalWidth,
                            naturalHeight: img.naturalHeight,
                            proofBodyWidth: pb.width,
                            proofBodyHeight: pb.height
                        });
                    }
                });

                wrapper.appendChild(img);
                proofBody.appendChild(wrapper);
            }
            // Persist into fullYamlObjectForModal so Save will capture it
            if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
            fullYamlObjectForModal.cover = fullYamlObjectForModal.cover || {};
            clearCoverOutputFamily(fullYamlObjectForModal.cover);
            fullYamlObjectForModal.cover.template = tpl.name;
            fullYamlObjectForModal.cover.template_source = tpl.source;

            fullYamlObjectForModal.cover.output_png = servedPng || '';
            fullYamlObjectForModal.cover.output_path = data.path;
            fullYamlObjectForModal.cover.output_pdf = servedPdf || fullYamlObjectForModal.cover.output_pdf || '';
            fullYamlObjectForModal.cover.export_format = exportFormat;
            fullYamlObjectForModal.cover.export_quality = exportQuality;
            rememberCoverAssetExistence(servedPng, !!servedPng);
            rememberCoverAssetExistence(servedPdf || fullYamlObjectForModal.cover.output_pdf, !!(servedPdf || fullYamlObjectForModal.cover.output_pdf));
            updateCoverDownloadButtons();
            validateCoverDownloadSources();
            updateCoverTemplateStatusLabel();

            // Server now persists SVG/bitmap into the publication cover folder; prefer those for this document
            const composedSvgUrl = data.svg || null;
            if (composedSvgUrl) {
                publicationCoverEditor.currentTemplate = composedSvgUrl;
                publicationCoverEditor.savedTemplate = composedSvgUrl;
                publicationCoverEditor.state.savedSvgUrl = composedSvgUrl;
                publicationCoverEditor.state.savedSvgPath = data.svg_path || '';
                fullYamlObjectForModal.cover.output_svg = servedSvg;
                fullYamlObjectForModal.cover_template = servedSvg;
                publicationCoverEditor.previewCleared = false;
                rememberCoverAssetExistence(servedSvg, !!servedSvg);
                if (publicationCoverEditor.state.background) {
                    publicationCoverEditor.state.background.sourceUrl = servedSvg;
                    try {
                        const freshParser = new DOMParser();
                        const freshDoc = freshParser.parseFromString(mergedSvg, 'image/svg+xml');
                        if (freshDoc && !freshDoc.querySelector('parsererror')) {
                            publicationCoverEditor.state.background.svgDoc = freshDoc;
                        }
                    } catch (_pe) {}
                }
            }

            // Re-render status bar/thumbnail and refresh buttons after assets settled
            await updateCoverTemplatePreview();
            // The saved files now match the design; later edits mark it unsaved again.
            publicationCoverEditor.state.savedOutputsMissing = false;
            publicationCoverEditor.state.dirty = false;
            publicationCoverEditor.markDesignSaved('document');
            // Reloading the composed SVG changes serialization and asset URLs, not the saved template's design.
            if (templateMatchesSavedDesign) publicationCoverEditor.markDesignSaved('template');
            updateCoverTemplateStatusLabel();
            updateCoverDownloadButtons();
            validateCoverDownloadSources();
            return true;
        } catch (err) {
            console.error('Compose cover failed:', err);
            if (automatic) throw err;
            showAlert && showAlert({
                title: 'Cover Builder',
                message: /^Compose failed:/i.test(err.message) ? err.message : `Compose failed: ${err.message}`,
                type: 'danger'
            });
        } finally {
            setCoverComposeSpinner(false);
        }
    }

    // The Save and Save as Template buttons appear under both the front and back designs; each acts on its own design.
    async function saveCoverDesign(editor = publicationCoverEditor) {
        try {
            return await (editor === publicationCoverBackEditor ? saveCoverBack() : composeCoverNow());
        } finally {
            updateCoverSaveButton(editor);
        }
    }

    // Document output and reusable templates have independent saved-design baselines.
    function updateCoverSaveButton(editor) {
        if (!editor?.root) return;
        const button = editor.element('coverSaveDesignButton');
        const templateButton = editor.element('coverSaveTemplateButton');
        const hasDesign = !!(editor.currentTemplate && editor.state.background && !editor.state.loadError);
        let needsSave = false;
        const signature = editor.designSignature();
        if (hasDesign) {
            let hasSavedOutput;
            if (editor === publicationCoverBackEditor) {
                const saved = (fullYamlObjectForModal?.cover_pages || []).find(page => page?.id === 'back');
                hasSavedOutput = !!saved?.output_svg && !!saved.template &&
                    new URL(resolveCoverBackAssetUrl(saved.template), window.location.origin).href ===
                    new URL(editor.currentTemplate, window.location.origin).href;
            } else {
                hasSavedOutput = !!editor.state.savedSvgUrl && !!editor.state.outputPdf;
            }
            needsSave = editor.state.savedOutputsMissing || !hasSavedOutput;
            if (editor.savedDesigns.document !== null) {
                needsSave = needsSave || editor.savedDesigns.document !== signature;
            } else {
                needsSave = needsSave || editor.state.dirty;
                if (!needsSave && !editor.initializingCover) editor.savedDesigns.document = signature;
            }
        }
        const setEnabled = (control, enabled, disabledTitle) => {
            if (!control) return;
            if (!control.dataset.enabledTitle) control.dataset.enabledTitle = control.title;
            control.disabled = !enabled;
            control.title = enabled ? control.dataset.enabledTitle : disabledTitle;
        };
        setEnabled(button, needsSave, hasDesign ? 'No changes to save. Edit the design to enable Save.' : 'Select a design first.');
        setEnabled(templateButton, hasDesign && editor.savedDesigns.template !== signature,
            hasDesign ? 'No changes since saving this design as a template.' : 'Select a design first.');
    }

    async function saveCoverDesignAsTemplate(editor = publicationCoverEditor) {
        try {
            return await (editor === publicationCoverBackEditor ? saveCoverBackAsTemplate() : saveCoverAsTemplate());
        } finally {
            updateCoverSaveButton(editor);
        }
    }

    async function withCoverSpinner(editor, work) {
        const spinner = editor.element('coverComposeSpinner');
        if (spinner) spinner.style.display = 'inline-block';
        try {
            return await work();
        } finally {
            if (spinner) spinner.style.display = 'none';
        }
    }

    // Composes the back's SVG/PDF/PNG now, as Save Publication Properties would, so its PDF is current for download.
    async function saveCoverBack() {
        const editor = publicationCoverBackEditor;
        const publicationName = getLastPublicationSelection()?.publicationName || '';
        const status = document.getElementById('coverBackLoadStatus');
        try {
            if (!publicationName) throw new Error('No publication is selected.');
            await withCoverSpinner(editor, async () => {
                const yamlData = JSON.parse(JSON.stringify(fullYamlObjectForModal || {}));
                HOACoverPages.saveBack(yamlData, editor, true);
                await persistCoverBackAssets(yamlData, publicationName, fields?.assn_ID?.value || '');
                if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
                fullYamlObjectForModal.cover_pages = yamlData.cover_pages;
                editor.state.savedOutputsMissing = false;
                editor.state.dirty = false;
                editor.markDesignSaved('document');
            });
            if (status) status.textContent = 'Cover back saved. Use Save Publication Properties to keep it with this publication.';
            updateCoverBackStatusLabel((fullYamlObjectForModal?.cover_pages || []).find(page => page?.id === 'back')?.template || '');
        } catch (error) {
            console.error('Saving the cover back failed:', error);
            showAlert && showAlert({
                title: 'Cover Builder',
                message: `The cover back could not be saved: ${error.message}`,
                type: 'danger'
            });
        }
    }

    // Saves the back design to My Templates; the back keeps its current design and template.
    async function saveCoverBackAsTemplate() {
        const editor = publicationCoverBackEditor;
        if (!editor.currentTemplate || !editor.state.background?.dataUrl) {
            showAlert && showAlert({
                title: 'Cover Builder',
                message: 'Select and load a back template before saving.',
                type: 'warning'
            });
            return;
        }
        const tpl = parseCoverTemplateLocation(editor.currentTemplate);
        const nameResult = await promptCoverSaveName(ensureSvgExtension(coverFileNameFromUrl(editor.currentTemplate)), tpl.source, {
            mode: 'template'
        });
        if (!nameResult?.name) return;
        try {
            await withCoverSpinner(editor, async () => {
                await editor.actions.applyCoverTextFromDialog();
                const mergedSvg = sanitizeMergedSvgString(
                    await editor.actions.buildMergedSvg(editor.state.background,
                        editor.actions.coverElementsForTemplate(editor.state.elements), true));
                if (!mergedSvg) throw new Error('The back design could not be prepared. Reload its template and try again.');
                const savedDesignSignature = editor.designSignature();
                const stamp = `<!-- HOA-Kit cover edited ${new Date().toISOString()} elements=${editor.state.elements.length} -->\n`;
                const resp = await hoaFetch(COVER_SAVE_SVG_API, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        svg_content: stamp + mergedSvg.replace(/^<\?xml[^>]*>\s*/i, ''),
                        output_name: nameResult.name,
                        assn_id: getCoverRuntimeContext().assnId || '',
                        save_mode: 'template'
                    })
                });
                const data = await resp.json().catch(() => null);
                if (!resp.ok || !data?.success) throw new Error(data?.error || `HTTP ${resp.status}`);
                editor.markDesignSaved('template', savedDesignSignature);
            });
        } catch (error) {
            console.error('Saving the back as a template failed:', error);
            showAlert && showAlert({
                title: 'Cover Builder',
                message: `Save failed: ${error.message}`,
                type: 'danger'
            });
        }
    }

    // One PDF from the saved designs: the front, followed by the back when included.
    async function downloadCoverPdf() {
        const front = publicationCoverEditor;
        const back = publicationCoverBackEditor;
        const includeBack = getCheckboxValue('modal_coverBackEnabled');
        const publicationName = getLastPublicationSelection()?.publicationName || '';
        const frontPdf = fullYamlObjectForModal?.cover?.output_pdf || '';
        const backPage = (Array.isArray(fullYamlObjectForModal?.cover_pages) ? fullYamlObjectForModal.cover_pages : [])
            .find(page => page?.id === 'back');
        const backPdf = backPage?.output_pdf || '';
        const problems = [];
        if (!front.currentTemplate || !front.state.background) {
            problems.push('Select a front cover design.');
        } else if (!frontPdf) {
            problems.push('No saved front cover PDF is available. Click Save under the front cover.');
        } else if (front.savedDesigns?.document != null ?
            front.savedDesigns.document !== front.designSignature() : front.state.dirty) {
            problems.push('The front cover has unsaved changes. Click Save under the front cover.');
        }
        if (includeBack) {
            if (!back.currentTemplate || !back.state.background) {
                problems.push('Select a back cover design, or uncheck Include cover back.');
            } else if (!backPdf) {
                problems.push('No saved back cover PDF is available. Click Save under the back cover.');
            } else if ((back.savedDesigns?.document != null ?
                    back.savedDesigns.document !== back.designSignature() : back.state.dirty) ||
                (back.savedDesigns?.document == null &&
                    new URL(resolveCoverBackAssetUrl(backPage.template), window.location.origin).href !==
                    new URL(back.currentTemplate, window.location.origin).href)) {
                problems.push('The back cover has unsaved changes. Click Save under the back cover.');
            }
        }
        if (problems.length) {
            showAlert && showAlert({
                title: 'Download Cover PDF',
                message: problems.join(' '),
                type: 'warning'
            });
            return;
        }
        const button = document.getElementById('coverPdfDownloadBtn');
        const spinner = document.getElementById('coverPdfDownloadSpinner');
        if (button) button.disabled = true;
        if (spinner) spinner.style.display = 'inline-block';
        try {
            const resp = await hoaFetch(COVER_PDF_DOWNLOAD_API, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    publication: publicationName,
                    front_pdf: coverFileNameFromUrl(frontPdf),
                    back_pdf: includeBack ? coverFileNameFromUrl(backPdf) : '',
                    assn_id: getCoverRuntimeContext().assnId || ''
                })
            });
            if (!resp.ok) {
                const data = await resp.json().catch(() => null);
                // The named design's saved PDF is missing or out of date: enable its Save button so it can be recreated.
                const stale = data?.side === 'back' ? back : (data?.side === 'front' ? front : null);
                if (stale) {
                    stale.state.savedOutputsMissing = true;
                    updateCoverSaveButton(stale);
                }
                throw new Error(data?.error || `HTTP ${resp.status}`);
            }
            const blob = await resp.blob();
            const disposition = resp.headers.get('Content-Disposition') || '';
            const encodedName = disposition.match(/filename\*=UTF-8''([^;]+)/i);
            const filename = encodedName ? decodeURIComponent(encodedName[1]) : 'cover.pdf';
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        } catch (error) {
            console.error('Cover PDF download failed:', error);
            showAlert && showAlert({
                title: 'Download Cover PDF',
                message: error.message,
                type: 'danger'
            });
        } finally {
            if (button) button.disabled = false;
            if (spinner) spinner.style.display = 'none';
        }
    }

    async function promptCoverSaveName(defaultName, tplSource, options = {}) {
        const mode = options.mode || 'template'; // 'template' | 'doc'
        const publicationNameOpt = options.publicationName || null;
        return new Promise((resolve) => {
            const dlgId = 'coverSaveNameDialog';
            const inputId = 'coverSaveNameInput';
            const msg = mode === 'doc' ?
                'Name your cover (stored with this document).' :
                `Name your edited cover template${tplSource ? ` (source: ${tplSource})` : ''}.`;
            let overwriteApproved = false;

            const onCancel = () => {
                resolve(null);
                closeDialog();
            };

            const onSave = async () => {
                const inp = document.getElementById(inputId);
                if (!inp) {
                    resolve(null);
                    closeDialog();
                    return;
                }
                let name = (inp.value || '').trim();
                if (!name) {
                    alert('Please enter a file name.');
                    return;
                }
                if (!name.toLowerCase().endsWith('.svg')) {
                    name += '.svg';
                }

                try {
                    if (mode === 'template') {
                        const ctx = getCoverRuntimeContext();
                        const resp = await hoaFetch(`${COVER_TEMPLATES_API}?assn_id=${encodeURIComponent(ctx.assnId || '')}`, {
                            credentials: 'same-origin'
                        });
                        if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                        const data = await resp.json();
                        const templates = Array.isArray(data.templates) ? data.templates : [];
                        const scopeSources = ['author', 'user'];
                        const existing = templates.find(t => scopeSources.includes(t.source) && (t.name || '').toLowerCase() === name.toLowerCase());
                        if (existing) {
                            const ok = window.confirm(`"${name}" already exists in ${existing.source} templates. Overwrite?`);
                            if (!ok) return; // keep dialog open for rename
                            overwriteApproved = true;
                        }
                    } else {
                        const pubName = publicationNameOpt || (getLastPublicationSelection()?.publicationName) || '';
                        if (!pubName) {
                            alert('No publication selected; cannot determine cover folder.');
                            return;
                        }
                        const ctx = getCoverRuntimeContext();
                        const assn = ctx.fileUserId;
                        if (!assn) {
                            alert('No session user/author ID; cannot determine cover folder.');
                            return;
                        }
                        const fd = new FormData();
                        fd.append('action', 'getFileList');
                        fd.append('assn_ID', assn);
                        fd.append('pathFile', `${pubName}/cover/`);
                        const resp = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                            method: 'POST',
                            credentials: 'same-origin',
                            body: fd
                        });
                        if (resp.ok) {
                            const list = await resp.json();
                            const files = Array.isArray(list.files) ? list.files : [];
                            const exists = files.some(f => (f.name || '').toLowerCase() === name.toLowerCase());
                            if (exists) {
                                const ok = window.confirm(`"${name}" already exists in this document's cover folder. Overwrite?`);
                                if (!ok) return; // keep dialog open for rename
                                overwriteApproved = true;
                            }
                        }
                    }
                    closeDialog();
                    resolve({
                        name,
                        overwriteApproved
                    });
                } catch (err) {
                    console.error('Cover name check failed', err);
                    alert('Unable to validate file name. Please try again.');
                }
            };

            showDialog({
                title: mode === 'doc' ? 'Save Cover' : 'Save Template',
                dialogMsg: `
                    <div id="${dlgId}" style="display:flex; flex-direction:column; gap:8px;">
                        <div>${msg}</div>
                        <input id="${inputId}" type="text" class="form-control" style="width:100%;" value="${defaultName.replace(/"/g, '&quot;')}">
                    </div>
                `,
                modal: true,
                width: '420px',
                buttons: [{
                    text: 'Cancel',
                    class: 'btn btn-secondary',
                    onclick: 'promptCoverSaveName._onCancel()'
                }, {
                    text: 'Save',
                    class: 'dialog-button button-default',
                    onclick: 'promptCoverSaveName._onSave()'
                }]
            });
            promptCoverSaveName._onCancel = onCancel;
            promptCoverSaveName._onSave = onSave;
            setTimeout(() => {
                const inp = document.getElementById(inputId);
                if (inp) {
                    inp.focus();
                    inp.select();
                }
            }, 0);
        });
    }

    function getCoverUploadTarget() {
        const ctx = getCoverRuntimeContext();
        if (ctx.isAuthorMode && ctx.authorId) {
            return {
                path: `${COVER_AUTHOR_SEGMENT}${ctx.authorId}/cover_templates/`,
                assn: ctx.authorId,
                label: 'author cover templates'
            };
        }
        if (!ctx.isAuthorMode && (ctx.assnId || ctx.fileUserId)) {
            return {
                path: `${COVER_USER_SEGMENT}${ctx.assnId || ctx.fileUserId}/cover_templates/`,
                assn: ctx.assnId || ctx.fileUserId,
                label: 'your cover templates'
            };
        }
        return null;
    }

    async function uploadCoverTemplate(saveToGlobal = false) {
        const target = getCoverUploadTarget();

        const fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = 'image/svg+xml,.svg';
        fileInput.onchange = async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            if (!file.name.toLowerCase().endsWith('.svg')) {
                showAlert && showAlert({
                    title: 'Cover Templates',
                    message: 'Please select an SVG file.',
                    type: 'warning'
                });
                return;
            }
            try {
                const fd = new FormData();
                fd.append('fileToUpload', file);
                fd.append('assn_id', target?.assn || '');
                if (saveToGlobal) {
                    fd.append('target', 'global');
                }
                const resp = await hoaFetch(COVER_UPLOAD_API, {
                    method: 'POST',
                    body: fd,
                    credentials: 'same-origin'
                });
                const result = await resp.json();
                if (!resp.ok || !result.success) {
                    throw new Error(result.error || `HTTP ${resp.status}`);
                }
                const locationLabel = result.location || (target ? target.label : 'cover templates');

                // Inline success message inside the picker to avoid closing the Publication Properties modal
                const picker = publicationCoverEditor.element('modal_coverPickerContainer');
                if (picker) {
                    picker.style.display = 'block';
                    picker.innerHTML = `
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                                <div style="font-weight:600;">Select Cover</div>
                            <button class="btn btn-light btn-sm" onclick="hideCoverTemplateBrowser()">Close</button>
                        </div>
                        <div class="alert alert-success" role="alert" style="margin-bottom:8px;">
                            Uploaded ${file.name} to ${locationLabel}.
                        </div>
                    `;
                }

                // Refresh list after upload
                openCoverTemplateBrowser();
            } catch (err) {
                console.error('Cover upload failed:', err);
                showAlert && showAlert({
                    title: 'Cover Templates',
                    message: `Upload failed: ${err.message}`,
                    type: 'error'
                });
            }
        };
        fileInput.click();
    }

    /**
     * Save individual YAML field from modal form
     */
    async function saveYamlFieldFromModal(fieldName, value) {
        console.log(`💾 Auto-saving field ${fieldName}:`, value);

        // Get current publication selection
        const lastSelection = getLastPublicationSelection();
        if (!lastSelection) {
            console.warn('No publication selected for auto-save');
            return;
        }

        try {
            const assn_ID = fields.assn_ID.value;
            await saveIndividualYamlField(assn_ID, lastSelection.publicationName, fieldName, value);
            console.log(`✅ Field ${fieldName} auto-saved successfully`);
        } catch (error) {
            console.error(`❌ Error auto-saving field ${fieldName}:`, error);
        }
    }

    /**
     * Save all publication properties from modal
     */
    async function savePublicationPropertiesFromModal(templateName, selectedMdFile) {
        console.log('💾 Saving all publication properties from modal');

        try {
            const assn_ID = fields.assn_ID.value;

            // Collect all form data
            const formData = {
                title: document.getElementById('modal_yamlTitle')?.value || '',
                subtitle: document.getElementById('modal_yamlSubtitle')?.value || '',
                firm: document.getElementById('modal_yamlFirm')?.value || '',
                description: document.getElementById('modal_yamlDescription')?.value || '',
                author: '',
                authorPrefix: '',
                authorSuffix: '',
                authorPosition: '',
                authorOrganization: '',
                date: document.getElementById('modal_yamlDate')?.value || '',
                accent_color: document.getElementById('modal_accentColor')?.value || ACCENT_DEFAULT,
                toc: document.getElementById('modal_yamlToc')?.checked || false,
                tocSeparate: document.getElementById('modal_yamlTocSeparate')?.checked || false,
                tocLevels: document.getElementById('modal_yamlTocLevels')?.value || '3',
                tocFloat: document.getElementById('modal_yamlTocFloat')?.checked || false,
                indexEnabled: document.getElementById('modal_yamlIndexEnabled')?.checked || false,
                indexColumns: document.getElementById('modal_yamlIndexColumns')?.value || '2',
                indexHeadings: document.getElementById('modal_yamlIndexHeadings')?.checked || false,
                sectionNumbering: document.getElementById('modal_yamlSectionNumbering')?.checked || false,
                sectionHdgLabel: document.getElementById('modal_sectionHdgLabel')?.value || 'Section',
                sectionHdgSep: document.getElementById('modal_sectionHdgSep')?.value || '\\_--\\_',
                sectionHdgSize: document.getElementById('modal_sectionHdgSize')?.value || 'normal',
                sectionHdgStyle: document.getElementById('modal_sectionHdgStyle')?.value || 'normal',
                cover_template: publicationCoverEditor.currentTemplate || ''
            };

            formData.accent_palette = buildAccentPalette(formData.accent_color || ACCENT_DEFAULT);

            // Cover builder state
            if (!formData.cover) formData.cover = {};
            const tpl = parseCoverTemplateLocation(publicationCoverEditor.currentTemplate || '');
            const coverAssetStem = (raw) => {
                if (!raw || typeof raw !== 'string') return '';
                try {
                    const decoded = decodeURIComponent(raw.split('?')[0].split('/').pop() || '');
                    return decoded.replace(/\.(svg|png|jpg|jpeg|pdf)$/i, '').trim().toLowerCase();
                } catch (_e) {
                    return String(raw || '').replace(/\.(svg|png|jpg|jpeg|pdf)$/i, '').trim().toLowerCase();
                }
            };
            if (publicationCoverEditor.currentTemplate) {
                formData.cover.template = tpl.name || formData.cover.template || '';
                formData.cover.template_source = tpl.source || formData.cover.template_source || '';
                formData.cover.output_svg = publicationCoverEditor.currentTemplate;
                // Avoid stale prior output_path from forcing the wrong cover.
                delete formData.cover.output_path;
                const sibling = deriveCoverSiblingOutputUrls(publicationCoverEditor.currentTemplate);
                formData.cover.output_png = sibling.png || formData.cover.output_png || '';
                formData.cover.output_jpg = sibling.jpg || formData.cover.output_jpg || '';
                formData.cover.output_pdf = sibling.pdf || formData.cover.output_pdf || '';
            }
            if (publicationCoverEditor.state.outputPath || publicationCoverEditor.state.outputRasterUrl) {
                const templateStem = coverAssetStem(publicationCoverEditor.currentTemplate || formData.cover.output_svg || '');
                const rasterStem = coverAssetStem(publicationCoverEditor.state.outputRasterUrl || '');
                const pathStem = coverAssetStem(publicationCoverEditor.state.outputPath || '');
                formData.cover.template = tpl.name || formData.cover.template || '';
                formData.cover.template_source = tpl.source || formData.cover.template_source || '';
                if (!templateStem || !rasterStem || rasterStem === templateStem) {
                    formData.cover.output_png = publicationCoverEditor.state.outputRasterUrl || formData.cover.output_png || '';
                }
                if (!templateStem || !pathStem || pathStem === templateStem) {
                    formData.cover.output_path = publicationCoverEditor.state.outputPath || formData.cover.output_path || '';
                }
            }

            // Canonicalize output family so all output_* siblings match output_svg basename.
            const replaceExtPreservingQuery = (url, ext) => {
                if (!url) return '';
                const parts = String(url).split('?');
                const base = parts[0].replace(/\.[^.\/]+$/i, `.${ext}`);
                return parts.length > 1 ? `${base}?${parts.slice(1).join('?')}` : base;
            };
            if (formData.cover.output_svg) {
                formData.cover.output_png = replaceExtPreservingQuery(formData.cover.output_svg, 'png');
                formData.cover.output_jpg = replaceExtPreservingQuery(formData.cover.output_svg, 'jpg');
                formData.cover.output_pdf = replaceExtPreservingQuery(formData.cover.output_svg, 'pdf');
            }

            // Save all data at once
            await saveAllYamlData(assn_ID, templateName, formData);
            console.log('✅ All publication properties saved successfully');

            // Refresh cover download buttons in case cover assets were just created/renamed
            updateCoverDownloadButtons();
            validateCoverDownloadSources();

        } catch (error) {
            console.error('❌ Error saving publication properties:', error);
            alert(`Error saving publication properties: ${error.message}`);
        }
    }

    async function getCurrentUserPublicationInfo() {
        try {
            const assn_ID = fields?.assn_ID?.value;
            if (!assn_ID) return null;

            const formData = new FormData();
            formData.append('action', 'getUserInfo');
            formData.append('assn_ID', assn_ID);

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            if (!response.ok) return null;

            const result = await response.json();
            if (!result.success || !result.data) return null;

            const user = result.data;
            const nameParts = [user.prefix, user.name_first, user.name_last, user.suffix]
                .map(value => String(value || '').trim())
                .filter(Boolean);

            return {
                author: nameParts.join(' ').trim() || String(user.email_author || '').trim(),
                prefix: String(user.prefix || '').trim(),
                suffix: String(user.suffix || '').trim(),
                position: String(user.position || '').trim(),
                organization: String(user.organization || '').trim()
            };
        } catch (error) {
            console.warn('Could not load current user publication info:', error);
            return null;
        }
    }

    async function ensurePublicationPropertiesAuthorDefaults(yamlData) {
        const fallback = await getCurrentUserPublicationInfo();
        if (!fallback) return yamlData;

        const next = {
            ...(yamlData || {})
        };
        if (!next.author && fallback.author) next.author = fallback.author;
        if (!next.authorPrefix && fallback.prefix) next.authorPrefix = fallback.prefix;
        if (!next.authorSuffix && fallback.suffix) next.authorSuffix = fallback.suffix;
        if (!next.authorPosition && fallback.position) next.authorPosition = fallback.position;
        if (!next.authorOrganization && fallback.organization) next.authorOrganization = fallback.organization;
        if (next.firm == null && getCurrentModeForStorage() === 'author') next.firm = fallback.organization;
        if (!next.authorByline && fallback.author) next.authorByline = fallback.author;
        if (!next.authorComplete && fallback.author) next.authorComplete = fallback.author;
        if (!next.byline && fallback.author) next.byline = fallback.author;
        return next;
    }

    /**
     * Autofill publication properties in modal from user registration data
     */
    async function autofillPublicationPropertiesInModal() {
        console.log('🔧 Autofilling publication properties in modal');

        try {
            // Get user registration data (reuse existing autofill logic)
            const userData = await getUserRegistrationData();

            if (userData) {
                // Get current publication selection
                const lastSelection = getLastPublicationSelection();
                if (!lastSelection) {
                    console.warn('No publication selected for autofill');
                    return;
                }

                const assn_ID = fields.assn_ID.value;

                // Load current YAML data once
                const currentData = await loadYamlData(assn_ID, lastSelection.publicationName, null);
                const currentDataWithDefaults = await ensurePublicationPropertiesAuthorDefaults(currentData);

                // Update all fields in the loaded data object
                if (userData.name) {
                    document.getElementById('modal_yamlAuthor').value = userData.name;
                    currentDataWithDefaults.author = userData.name;
                }

                if (userData.position) {
                    document.getElementById('modal_yamlAuthorPosition').value = userData.position;
                    currentDataWithDefaults.author_position = userData.position;
                }

                if (userData.organization) {
                    document.getElementById('modal_yamlAuthorOrganization').value = userData.organization;
                    document.getElementById('modal_yamlFirm').value = userData.organization;
                    currentDataWithDefaults.author_organization = userData.organization;
                    currentDataWithDefaults.firm = userData.organization;
                }

                // Set current date in spelled-out format (e.g., "November 18, 2025")
                const now = new Date();
                const options = {
                    year: 'numeric',
                    month: 'long',
                    day: 'numeric'
                };
                const currentDate = now.toLocaleDateString('en-US', options);
                document.getElementById('modal_yamlDate').value = currentDate;
                currentDataWithDefaults.date = currentDate;

                // Save all changes in ONE operation to avoid race conditions
                await saveAllYamlData(assn_ID, lastSelection.publicationName, currentDataWithDefaults);
                console.log('✅ All autofilled fields saved together');

                // Update author preview
                updateAuthorPreview();

                console.log('✅ Autofill completed successfully');
            }
        } catch (error) {
            console.error('❌ Error during autofill:', error);
            alert(`Error during autofill: ${error.message}`);
        }
    }

    /**
     * Load YAML data for a specific template (used by modal)
     */
    async function loadYamlData(assn_ID, publicationName, specificSelectedFileRelativePath, requireSuccess = false) {
        try {
            const yamlPathToFetch = specificSelectedFileRelativePath ?
                resolveYamlPathForMarkdown(specificSelectedFileRelativePath) :
                getSelectedYamlPathForTemplate(publicationName);

            console.log(`📄 Loading YAML data for modal: ${yamlPathToFetch}`);

            // Fetch YAML data from server (same as original loadYamlPropertiesToForm)
            const formData = new FormData();
            formData.append('assn_ID', assn_ID);
            formData.append('action', 'getYamlData');
            formData.append('yamlFileRelativePath', yamlPathToFetch);

            // Pass metadata for template creation (same as original)
            const currentRow = document.querySelector(`#publish_publications_table tbody tr[data-pub-name="${publicationName}"]`);
            formData.append('publicationTitle', currentRow?.dataset.pubTitle || publicationName);
            formData.append('publicationSubtitle', currentRow?.dataset.pubSubtitle || '');
            formData.append('publicationAuthor', currentRow?.dataset.pubAuthor || '');

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();
            console.log(`📄 YAML data response:`, result);

            if (result.success && (result.yamlObject || result.yaml_content || result.data)) {
                // Parse YAML content if we have it but not the parsed object
                let yamlObj = result.yamlObject;

                if (!yamlObj && (result.yaml_content || result.data)) {
                    console.log(`📄 YAML object not found, parsing YAML content...`);
                    try {
                        const yamlContent = result.yaml_content || result.data;
                        // Remove YAML delimiters if present
                        const cleanYaml = yamlContent.replace(/^---\s*[\r\n]+|[\r\n]+---\s*$/g, '').trim();
                        console.log(`📄 Parsing YAML content:`, cleanYaml.substring(0, 200) + '...');
                        yamlObj = jsyaml.load(cleanYaml);
                        console.log(`📄 Parsed YAML object:`, yamlObj);
                    } catch (parseError) {
                        console.error('Error parsing YAML content:', parseError);
                        if (requireSuccess) throw parseError;
                        yamlObj = null;
                    }
                }

                if (yamlObj) {
                    // Get the selected format to determine which properties to extract
                    const pubRow = document.querySelector(`tr[data-pub-name="${publicationName}"]`);
                    const formatSelect = pubRow ? pubRow.querySelector('.publish-format-select') : null;
                    const selectedFormat = formatSelect ? formatSelect.value : 'html';
                    const selectedFormatKey = PUBLISH_CONFIG.supported_formats[selectedFormat]?.format || 'html_document';

                    console.log(`📄 Extracting YAML values for format: ${selectedFormat} (${selectedFormatKey})`);

                    // Extract values using the same logic as the original loadYamlPropertiesToForm
                    const authorBylineVal =
                        getYamlValue(yamlObj, selectedFormatKey, 'author_byline', '') ||
                        yamlObj.byline ||
                        (yamlObj.cover && yamlObj.cover.byline) || '';

                    const extractedData = {
                        title: getYamlValue(yamlObj, selectedFormatKey, 'title', ''),
                        subtitle: getYamlValue(yamlObj, selectedFormatKey, 'subtitle', ''),
                        firm: getYamlValue(yamlObj, selectedFormatKey, 'firm', null),
                        description: getYamlValue(yamlObj, selectedFormatKey, 'description', ''),
                        author: getYamlValue(yamlObj, selectedFormatKey, 'author', ''),
                        authorPrefix: getYamlValue(yamlObj, selectedFormatKey, 'author_prefix', ''),
                        authorSuffix: getYamlValue(yamlObj, selectedFormatKey, 'author_suffix', ''),
                        authorPosition: getYamlValue(yamlObj, selectedFormatKey, 'author_position', ''),
                        authorOrganization: getYamlValue(yamlObj, selectedFormatKey, 'author_organization', ''),
                        authorByline: authorBylineVal,
                        authorComplete: authorBylineVal,
                        byline: authorBylineVal,
                        date: getYamlValue(yamlObj, selectedFormatKey, 'date', ''),
                        toc: getYamlValue(yamlObj, selectedFormatKey, 'toc', true),
                        tocSeparate: getYamlValue(yamlObj, selectedFormatKey, 'toc_separate', false),
                        tocLevels: getYamlValue(yamlObj, selectedFormatKey, 'toc_depth', '3'),
                        tocFloat: getYamlValue(yamlObj, selectedFormatKey, 'toc_float', false),
                        indexEnabled: (typeof yamlObj.index === 'boolean') ? yamlObj.index : !!(yamlObj.index && yamlObj.index.enabled),
                        indexColumns: (yamlObj.index && typeof yamlObj.index === 'object' && yamlObj.index.columns) ? String(yamlObj.index.columns) : '2',
                        indexHeadings: (yamlObj.index && typeof yamlObj.index === 'object') ? (yamlObj.index.headings !== false) : true,
                        sectionNumbering: getYamlValue(yamlObj, selectedFormatKey, 'number_sections', false),
                        sectionHdgLabel: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_label', 'Section'),
                        sectionHdgSep: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_sep', '\\_--\\_'),
                        sectionHdgSize: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_size', 'normal'),
                        // Include preferred_format from top-level YAML (not format-specific)
                        preferred_format: yamlObj.preferred_format || null,
                        available_formats: yamlObj.available_formats,
                        customized: yamlObj.customized,
                        customize: yamlObj.customize,
                        allow_ai_enhancement: yamlObj.allow_ai_enhancement,
                        sectionHdgStyle: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_style', 'normal'),
                        cover_template: yamlObj.cover_template || yamlObj.cover?.template || null,
                        cover_enabled: yamlObj.cover_enabled,
                        cover_output_svg: (yamlObj.cover && yamlObj.cover.output_svg) || null,
                        cover_output_png: null
                    };

                    // Surface cover template in the extracted subset for easier reuse
                    extractedData.cover_template = yamlObj.cover_template || yamlObj.cover?.template || null;

                    // 🎯 SMART DEFAULTS: If title is empty, suggest a default based on template name
                    console.log(`🔍 Smart defaults check: title="${extractedData.title}", publicationName="${publicationName}"`);
                    if (!extractedData.title || extractedData.title.trim() === '') {
                        const defaultTitle = publicationName.replace(/_/g, ' ').replace(/^\d+[_\s]*/, '').trim();
                        console.log(`🔍 Generated default title: "${defaultTitle}" from publication: "${publicationName}"`);
                        if (defaultTitle) {
                            extractedData.title = defaultTitle;
                            console.log(`📝 Applied smart default title: "${defaultTitle}" for publication: ${publicationName}`);
                        }
                    }

                    // 🎯 ENHANCED DEBUGGING: Show what we're actually returning
                    console.log(`📄 Final extracted data being returned:`, extractedData);

                    console.log(`📄 Extracted YAML data for modal:`, extractedData);
                    return extractedData;
                } else {
                    if (requireSuccess) throw new Error('Publication YAML could not be parsed.');
                    console.warn('YAML object could not be parsed, returning defaults');
                    return {};
                }
            } else {
                if (requireSuccess) throw new Error(result.message || 'No publication YAML data was returned.');
                console.warn('No YAML data found in response, returning defaults');
                return {};
            }
        } catch (error) {
            console.error('Error loading YAML data:', error);
            if (requireSuccess) throw error;
            return {};
        }
    }

    /**
     * Save individual YAML field (used for auto-save as user types)
     */
    async function saveIndividualYamlField(assn_ID, publicationName, fieldName, value) {
        try {
            const selectedMd = getLastPublicationSelection()?.selectedMdFile || '';
            const yamlPathToFetch = selectedMd ?
                resolveYamlPathForMarkdown(selectedMd) :
                getSelectedYamlPathForTemplate(publicationName);

            // Map JavaScript field names to YAML field names
            const fieldNameMap = {
                'authorPrefix': 'author_prefix',
                'authorSuffix': 'author_suffix',
                'authorPosition': 'author_position',
                'authorOrganization': 'author_organization',
                'tocSeparate': 'toc_separate',
                'tocLevels': 'toc_depth',
                'tocFloat': 'toc_float',
                'sectionNumbering': 'number_sections',
                'sectionHdgLabel': 'section_hdg_label',
                'sectionHdgSep': 'section_hdg_sep',
                'sectionHdgSize': 'section_hdg_size',
                'sectionHdgStyle': 'section_hdg_style'
            };

            // Get the actual YAML field name
            const yamlFieldName = fieldNameMap[fieldName] || fieldName;

            // Load current YAML data
            const currentData = await loadYamlData(assn_ID, publicationName, null);

            // Update the specific field using the correct YAML field name
            currentData[yamlFieldName] = value;

            // Save the updated data
            await saveAllYamlData(assn_ID, publicationName, currentData);
        } catch (error) {
            console.error(`Error saving individual YAML field ${fieldName}:`, error);
            throw error;
        }
    }

    /**
     * Restore saved format preferences for all templates from YAML files
     * Called after template table is built and format listeners are attached
     */
    async function restoreFormatPreferences(assn_ID) {
        console.log('🔄 Restoring format preferences for all templates...');

        const rows = document.querySelectorAll('#publish_publications_table tr[data-pub-name]');
        let restoredCount = 0;

        for (const row of rows) {
            const pubName = row.dataset.pubName;
            const formatSelect = row.querySelector('.publish-format-select');

            if (pubName && formatSelect) {
                try {
                    await refreshPublicationAvailableFormats(row, assn_ID);
                    restoredCount++;
                } catch (error) {
                    console.error(`Could not restore formats for ${pubName}:`, error);
                    showAlert('Publication formats', `${pubName}: ${error.message}`);
                }
            }
        }

        console.log(`✅ Format restoration complete: ${restoredCount}/${rows.length} templates`);
    }

    /**
     * Save all YAML data for a template
     * CRITICAL: Preserves the output: section and other YAML structure
     */
    async function saveAllYamlData(assn_ID, publicationName, yamlData) {
        try {
            const selectedMd = getLastPublicationSelection()?.selectedMdFile || '';
            const yamlPathToFetch = selectedMd ?
                resolveYamlPathForMarkdown(selectedMd) :
                getSelectedYamlPathForTemplate(publicationName);

            // 🎯 CRITICAL FIX: Load the full YAML file to preserve structure (especially output: section)
            console.log(`🔍 Loading full YAML file to preserve structure: ${yamlPathToFetch}`);

            const formData = new FormData();
            formData.append('assn_ID', assn_ID);
            formData.append('action', 'getYamlData');
            formData.append('yamlFileRelativePath', yamlPathToFetch);
            formData.append('publicationTitle', yamlData.title || publicationName);
            formData.append('publicationSubtitle', yamlData.subtitle || '');
            formData.append('publicationAuthor', yamlData.author || '');

            const loadResponse = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            if (!loadResponse.ok) {
                throw new Error(`Failed to load existing YAML: ${loadResponse.status}`);
            }

            const loadResult = await loadResponse.json();

            if (!loadResult.success) {
                throw new Error(loadResult.message || 'Failed to load existing YAML');
            }

            // Parse the full YAML to preserve all sections
            let fullYamlObj = {};
            if (loadResult.yaml_content || loadResult.data) {
                try {
                    const yamlContent = loadResult.yaml_content || loadResult.data;
                    const cleanYaml = yamlContent.replace(/^---\s*[\r\n]+|[\r\n]+---\s*$/g, '').trim();
                    fullYamlObj = jsyaml.load(cleanYaml) || {};
                    console.log(`📄 Loaded full YAML structure with ${Object.keys(fullYamlObj).length} top-level keys`);
                } catch (parseError) {
                    console.warn('⚠️ Could not parse existing YAML, creating fresh structure:', parseError);
                    fullYamlObj = {};
                }
            }

            // 🎯 UPDATE: Merge user changes into the full structure, preserving output: and other sections
            fullYamlObj.title = yamlData.title || '';
            fullYamlObj.subtitle = yamlData.subtitle || '';
            if (yamlData.firm != null) fullYamlObj.firm = yamlData.firm;
            fullYamlObj.description = yamlData.description || '';
            // Author/byline fields
            const authorVal = yamlData.author ?? yamlData.authorName ?? fullYamlObj.author ?? '';
            const authorPrefixVal = yamlData.author_prefix ?? yamlData.authorPrefix ?? fullYamlObj.author_prefix ?? '';
            const authorSuffixVal = yamlData.author_suffix ?? yamlData.authorSuffix ?? fullYamlObj.author_suffix ?? '';
            const authorPositionVal = yamlData.author_position ?? yamlData.authorPosition ?? fullYamlObj.author_position ?? '';
            const authorOrgVal = yamlData.author_organization ?? yamlData.authorOrganization ?? fullYamlObj.author_organization ?? '';
            const authorBylineVal = yamlData.author_byline ?? yamlData.byline ?? fullYamlObj.author_byline ?? '';

            fullYamlObj.author = authorVal;
            fullYamlObj.author_prefix = authorPrefixVal;
            fullYamlObj.author_suffix = authorSuffixVal;
            fullYamlObj.author_position = authorPositionVal;
            fullYamlObj.author_organization = authorOrgVal;
            // author_byline is the canonical byline
            fullYamlObj.author_byline = authorBylineVal;
            fullYamlObj.date = yamlData.date || '';
            fullYamlObj.accent_color = yamlData.accent_color || fullYamlObj.accent_color || '';
            const palette = yamlData.accent_palette || (fullYamlObj.accent_color ? buildAccentPalette(fullYamlObj.accent_color) : null);
            if (palette && Object.keys(palette).length > 0) {
                fullYamlObj.accent_palette = palette;
            }

            // Preserve optional template-level financial overrides
            if (yamlData.special_author_overrides && typeof yamlData.special_author_overrides === 'object') {
                fullYamlObj.special_author_overrides = yamlData.special_author_overrides;
            }

            savePublicationTocSetting(fullYamlObj, yamlData.toc ?? true);
            fullYamlObj.toc_separate = yamlData.tocSeparate || false;
            fullYamlObj.toc_depth = yamlData.tocLevels || '3';
            fullYamlObj.toc_float = yamlData.tocFloat || false;
            fullYamlObj.index = {
                enabled: !!yamlData.indexEnabled,
                columns: parseInt(yamlData.indexColumns || '2', 10) || 2,
                headings: yamlData.indexHeadings !== false,
                heading_style: (fullYamlObj.index && fullYamlObj.index.heading_style) || ''
            };
            fullYamlObj.number_sections = yamlData.sectionNumbering || false;

            // Cover persistence
            fullYamlObj.cover_template = yamlData.cover_template || fullYamlObj.cover_template || '';
            if (yamlData.cover) {
                fullYamlObj.cover = fullYamlObj.cover || {};
                fullYamlObj.cover.template = yamlData.cover.template || fullYamlObj.cover.template || '';
                fullYamlObj.cover.template_source = yamlData.cover.template_source || fullYamlObj.cover.template_source || '';
                // output_* fields represent a composed/saved cover asset family, not
                // just a selected template. Clear stale values first and only write
                // them back if we actually have fresh composed assets.
                delete fullYamlObj.cover.output_png;
                delete fullYamlObj.cover.output_jpg;
                delete fullYamlObj.cover.output_jpeg;
                delete fullYamlObj.cover.output_pdf;
                delete fullYamlObj.cover.output_path;
                delete fullYamlObj.cover.output_svg;

                if (yamlData.cover.output_png) fullYamlObj.cover.output_png = yamlData.cover.output_png;
                if (yamlData.cover.output_jpg) fullYamlObj.cover.output_jpg = yamlData.cover.output_jpg;
                if (yamlData.cover.output_jpeg) fullYamlObj.cover.output_jpeg = yamlData.cover.output_jpeg;
                if (yamlData.cover.output_pdf) fullYamlObj.cover.output_pdf = yamlData.cover.output_pdf;
                if (yamlData.cover.output_path) fullYamlObj.cover.output_path = yamlData.cover.output_path;
                if (yamlData.cover.output_svg) fullYamlObj.cover.output_svg = yamlData.cover.output_svg;

                // Canonicalize sibling outputs to the output_svg stem when present.
                const replaceExtPreservingQuery = (url, ext) => {
                    if (!url) return '';
                    const parts = String(url).split('?');
                    const base = parts[0].replace(/\.[^.\/]+$/i, `.${ext}`);
                    return parts.length > 1 ? `${base}?${parts.slice(1).join('?')}` : base;
                };
                if (fullYamlObj.cover.output_svg) {
                    fullYamlObj.cover.output_png = replaceExtPreservingQuery(fullYamlObj.cover.output_svg, 'png');
                    fullYamlObj.cover.output_jpg = replaceExtPreservingQuery(fullYamlObj.cover.output_svg, 'jpg');
                    fullYamlObj.cover.output_pdf = replaceExtPreservingQuery(fullYamlObj.cover.output_svg, 'pdf');
                }
                if (authorBylineVal) {
                    fullYamlObj.cover.byline = authorBylineVal;
                }
            }
            // Surface byline even if cover block did not exist
            if (!fullYamlObj.cover) {
                fullYamlObj.cover = {};
            }
            if (authorBylineVal) {
                fullYamlObj.cover.byline = authorBylineVal;
            }

            // Preferred format persistence
            if (yamlData.preferred_format) {
                fullYamlObj.preferred_format = yamlData.preferred_format;
            }

            // Sectionator settings
            if (!fullYamlObj.sectionator) {
                fullYamlObj.sectionator = {};
            }
            fullYamlObj.sectionator.section_hdg_label = yamlData.sectionHdgLabel || 'Section';
            fullYamlObj.sectionator.section_hdg_sep = yamlData.sectionHdgSep || '\\_--\\_';
            fullYamlObj.sectionator.section_hdg_size = yamlData.sectionHdgSize || 'normal';
            fullYamlObj.sectionator.section_hdg_style = yamlData.sectionHdgStyle || 'normal';

            // 🎯 PRESERVE: output: section and any other existing keys are automatically preserved
            console.log(`✅ Updated YAML structure - preserved output: ${!!fullYamlObj.output ? 'YES' : 'NO (WARNING!)'}`);

            // Convert full structure back to YAML string
            const yamlString = "---\n" + jsyaml.dump(fullYamlObj, {
                indent: 2,
                lineWidth: -1,
                sortKeys: false,
                skipInvalid: true,
                noRefs: true
            }) + "\n---";

            // Save to server
            const saveFormData = new FormData();
            saveFormData.append('action', 'saveYamlString');
            saveFormData.append('assn_ID', assn_ID);
            saveFormData.append('yamlFileRelativePath', yamlPathToFetch);
            saveFormData.append('yamlContentString', yamlString);

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: saveFormData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();

            if (!result.success) {
                throw new Error(result.message || 'Failed to save YAML data');
            }

            // Refresh global publication metadata fields so expression checks see latest YAML values
            if (typeof window.syncPublicationMetadataFieldsFromYaml === 'function') {
                await syncPublicationMetadataForDelivery(fullYamlObj, yamlPathToFetch);
            }

            console.log(`✅ YAML saved successfully - structure preserved`);
            return result;
        } catch (error) {
            console.error('Error saving YAML data:', error);
            throw error;
        }
    }

    /**
     * Get user registration data for autofill (reuse existing logic)
     */
    async function getUserRegistrationData() {
        try {
            const formData = new FormData();
            formData.append('action', 'getUserInfo');

            const response = await hoaFetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }

            const result = await response.json();

            if (result.success && result.data) {
                return {
                    name: `${result.data.name_first || ''} ${result.data.name_last || ''}`.trim(),
                    prefix: result.data.prefix || '',
                    suffix: result.data.suffix || '',
                    position: result.data.position || '',
                    organization: result.data.organization || ''
                };
            }
            return null;
        } catch (error) {
            console.error('Error getting user registration data:', error);
            return null;
        }
    }

    /**
     * Displays the composition/AI optimization report from the most recent Test Publish run
     * (window._compositionResult, populated by generate.php's applyCompositionFinalizeResult).
     */
    async function viewOptimizationReport(pubName) {
        if (!CURRENT_USER_IS_ADMIN) {
            return;
        }
        const compositionResult = window._compositionResult || null;
        const reportRelPath = compositionResult?.report_relpath || '';

        if (!reportRelPath) {
            showAlert({
                title: 'No Optimization Report Yet',
                message: 'Run Test Publish for this template first, then use this button to view its composition/AI optimization report.'
            });
            return;
        }

        try {
            // Test Publish may run against a test-profile assn_id different from fields.assn_ID.value.
            const assn_ID = compositionResult.report_assn_id || fields.assn_ID.value;
            const formData = new FormData();
            formData.append('action', 'readDocumentReport');
            formData.append('assn_ID', assn_ID);
            formData.append('pathFile', reportRelPath);

            const response = await hoaFetch(FILE_UTILS_URL, {
                method: 'POST',
                body: formData
            });
            const result = await response.json();

            if (result.error || typeof result.content !== 'string') {
                throw new Error(result.error || 'Report content was empty.');
            }

            const escapedContent = result.content
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;');

            showDialog({
                modal: true,
                title: `Optimization Report — ${pubName}`,
                dialogMsg: `<pre style="white-space: pre-wrap; word-break: break-word; max-height: 65vh; overflow-y: auto; font-size: 12px;">${escapedContent}</pre>`,
                width: 'min(92vw, 900px)',
                buttons: [{
                    text: 'Close',
                    class: 'btn btn-secondary',
                    onclick: 'closeDialog(event)'
                }]
            });
        } catch (error) {
            console.error('Error loading optimization report:', error);
            showAlert({
                title: 'Could Not Load Report',
                message: `Failed to load the optimization report: ${error.message}`
            });
        }
    }

    /**
     * Publish a template (handles both author-mode Test Publish and normal-mode Publish)
     * In author-mode: Validates template expressions before publishing
     * In normal-mode: Skips validation (templates already validated by authors)
     */
    async function testPublishTemplate(templateName, rootMdFile, legalOptimizationEnabledOverride = null) {
        const isAuthorMode = isCurrentlyInAuthorMode();
        let previewWindow = null;
        const modeLabel = isAuthorMode ? 'Test publishing' : 'Publishing';
        console.log(`${isAuthorMode ? '🧪' : '📄'} ${modeLabel}: ${templateName}/${rootMdFile}`);

        const templateId = templateName.replace(/[^a-zA-Z0-9]/g, '_');
        const legalOptimizationCheckbox = document.getElementById(`legalOpt_${templateId}`);
        const legalOptimizationEnabled = !legalOptimizationCheckbox?.disabled && (typeof legalOptimizationEnabledOverride === 'boolean' ?
            legalOptimizationEnabledOverride :
            !!legalOptimizationCheckbox && legalOptimizationCheckbox.checked);
        console.log('🔧 Test Publish checkbox state:', {
            templateName,
            templateId,
            checkboxFound: !!legalOptimizationCheckbox,
            checked: legalOptimizationCheckbox ? legalOptimizationCheckbox.checked : null,
            explicitOverride: legalOptimizationEnabledOverride,
            enabled: legalOptimizationEnabled
        });
        // Note: status_${templateId} div removed - now using template-status-${templateId} in table row

        // 🧹 COMPREHENSIVE STATUS CLEARING at start of each Test Publish attempt
        try {
            // Clear main error message area
            const errMsgEl = document.getElementById('publish_pubGenErrMsg');
            if (errMsgEl) {
                errMsgEl.innerHTML = '';
            }

            // Clear validation error dialog/section
            const errorSection = document.getElementById('validationErrorSection');
            if (errorSection) {
                errorSection.style.display = 'none';
            }

            // Clear any previous status messages in template row
            clearTemplateRowStatus(templateId);

            // Clear any previous dialog/modal validation errors
            const existingValidationDialogs = document.querySelectorAll('[id*="validationError"], [class*="validation-error"]');
            existingValidationDialogs.forEach(dialog => {
                if (dialog.style) dialog.style.display = 'none';
            });

            Logger.debug('✨ Cleared all previous status messages');
        } catch (clearError) {
            console.warn('Non-critical error clearing status messages:', clearError);
        }

        try {
            // Get the selected format for this template
            const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
            const formatSelect = templateRow.querySelector('.publish-format-select');
            const selectedFormat = formatSelect ? formatSelect.value : 'html';
            if (templateRow.dataset.customized !== 'false' && templateRow.dataset.customize === 'false' &&
                !window.confirm('Customize is unchecked. Published text may contain literal customization codes and may not be suitable for normal use. Continue?')) {
                return;
            }
            if (['html', 'pdf'].includes(selectedFormat.toLowerCase())) {
                previewWindow = HOAPreviewWindow.reserve({
                    progressElement: document.getElementById(`template-status-${templateId}`)
                });
            }

            const selectedMdFile = `${templateName}/${rootMdFile}`;
            console.log(`📝 Template: ${templateName} -> ${selectedMdFile} (${selectedFormat})`);
            const sharedReviewRevision = isAuthorMode ?
                await window.HOASharedContent.reviewRevision(templateName) : '';

            // PHASE 0: Manifest preflight validation (manifest-first, legacy fallback)
            // If _publications.json exists, it must validate successfully and the selected
            // entry markdown must be registered in the manifest.
            showProcessingStatusInTemplateRow(templateId,
                '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> Checking publication manifest...',
                '#007bff');

            const manifestPreflight = await (async () => {
                const fd = new FormData();
                fd.append('action', 'getPublicationsManifestStatus');
                fd.append('assn_ID', fields.assn_ID.value);
                fd.append('templateName', templateName);
                fd.append('selectedEntryFile', rootMdFile);
                appendExplicitModeFlags(fd, isAuthorMode);

                const response = await hoaFetch(FILE_UTILS_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: fd
                });
                const data = await response.json();
                if (!response.ok || !data.success) {
                    throw new Error(data.error || `Manifest preflight failed (HTTP ${response.status})`);
                }
                return data;
            })();

            if (manifestPreflight.hasManifest && !(manifestPreflight.validation && manifestPreflight.validation.ok)) {
                const errors = (manifestPreflight.validation && manifestPreflight.validation.errors) || ['Unknown manifest validation error.'];
                const warnings = (manifestPreflight.validation && manifestPreflight.validation.warnings) || [];
                const details = [];
                details.push('Manifest validation failed. Please fix _publications.json before publishing.');
                details.push('');
                details.push('Errors:');
                errors.forEach(e => details.push(`- ${e}`));
                if (warnings.length > 0) {
                    details.push('');
                    details.push('Warnings:');
                    warnings.forEach(w => details.push(`- ${w}`));
                }

                showProcessingStatusInTemplateRow(
                    templateId,
                    `❌ Cannot publish: invalid _publications.json (${errors.length} error${errors.length === 1 ? '' : 's'})`,
                    '#dc3545'
                );

                const errMsgEl = document.getElementById('publish_pubGenErrMsg');
                if (errMsgEl) {
                    errMsgEl.innerHTML = '<b>Publication Manifest Error</b><br>' + details.map(x => x === '' ? '<br>' : `${x}<br>`).join('');
                }
                return;
            }

            if (manifestPreflight.hasManifest && !manifestPreflight.selectedEntryInManifest) {
                showProcessingStatusInTemplateRow(
                    templateId,
                    '❌ Cannot publish: selected markdown is not registered in _publications.json',
                    '#dc3545'
                );
                const errMsgEl = document.getElementById('publish_pubGenErrMsg');
                if (errMsgEl) {
                    errMsgEl.innerHTML = `<b>Publication registration error</b><br>${rootMdFile} is not listed as an entry_file in ${templateName}/_publications.json.<br>`;
                }
                return;
            }

            // Show starting status with animation
            const startingMessage = isAuthorMode ? 'Starting Test Publish...' : 'Starting Publish...';
            showProcessingStatusInTemplateRow(templateId,
                `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> ${startingMessage}`,
                '#007bff');

            if (templateRow.dataset.customized === 'false') {
                return await pubDoc(templateName, rootMdFile, selectedFormat, null, templateId, false, previewWindow);
            }
            if (templateRow.dataset.customize === 'false') {
                const result = await pubDoc(templateName, rootMdFile, selectedFormat, null, templateId, false, previewWindow);
                if (!result || result.success !== true) throw new Error('Publish pipeline did not complete successfully.');
                if (isAuthorMode) await window.HOASharedContent.markTested(templateName, rootMdFile, sharedReviewRevision);
                showProcessingStatusInTemplateRow(templateId, `✅ Converted to ${PUBLISH_CONFIG.supported_formats[selectedFormat]?.display_name || selectedFormat}`, '#28a745');
                await updatePreviewDownloadButtonStates(templateId);
                await updatePackagePublishButtonState(templateId);
                return;
            }

            // PHASE 1: Template validation (AUTHOR MODE ONLY)
            // Normal-mode users work with pre-validated templates from the library
            // Only authors creating/testing templates need validation
            let validationResult = null; // Declare outside if block for broader scope

            const preparedAssembly = isAuthorMode ?
                await requestPublicationAssemblyCache(selectedMdFile, legalOptimizationEnabled) :
                null;
            if (isAuthorMode && !preparedAssembly.cacheHit) {
                showProcessingStatusInTemplateRow(templateId,
                    '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> Validating...',
                    window.HOA_THEME_COLORS?.darkest || '#183F71');
                const validationUiStartedAt = performance.now();
                const minValidationUiMs = 700;

                const forceFreshValidation = window.FORCE_BYPASS_CACHE === true || !!window.HOA_CONFIG?.validationForceFresh;
                console.log(`🔍 Author mode - running template validation (${forceFreshValidation ? 'forcing fresh' : 'cache-first'})...`, selectedMdFile);
                console.log(`🔍 About to call validateSelectedTemplate():`, {
                    publicationName: templateName,
                    selectedMdFile: selectedMdFile,
                    formatKey: selectedFormat,
                    bypassCache: forceFreshValidation
                });
                window._currentValidationTemplateId = templateId;
                try {
                    validationResult = await validateSelectedTemplate({
                        publicationName: templateName,
                        selectedMdFile: selectedMdFile,
                        formatKey: selectedFormat,
                        bypassCache: forceFreshValidation,
                        skipValidationStateUpdates: true
                    });
                } finally {
                    window._currentValidationTemplateId = null;
                }

                const validationUiElapsedMs = performance.now() - validationUiStartedAt;
                if (validationUiElapsedMs < minValidationUiMs) {
                    await new Promise(resolve => setTimeout(resolve, minValidationUiMs - validationUiElapsedMs));
                }

                console.log(`� Validation result:`, validationResult);

                // Check validation result and handle errors
                if (!validationResult.isValid || (validationResult.errors && validationResult.errors.length > 0)) {
                    console.log('❌ Template validation failed - stopping Test Publish');

                    // ========================================================================
                    // 🎯 VALIDATION MARKING - Mark template as FAILED (same as Test & Debug)
                    // ========================================================================
                    console.log('🔍 About to mark template as failed. invalidateTemplate exists?', typeof invalidateTemplate);
                    try {
                        if (typeof invalidateTemplate === 'function') {
                            const filesWithErrors = validationResult?.result?.filesWithErrors || validationResult?.filesWithErrors || [];
                            const templateFolder = selectedMdFile.split('/')[0] || '';
                            const rootExprErrors = validationResult?.result?.expressionErrors || validationResult?.expressionErrors || [];
                            const rootFileName = selectedMdFile.split('/').pop();
                            const parentHasAttributedError = rootExprErrors.some(err => {
                                const p = String(err?.filePath || err?.location || '').trim();
                                return p === selectedMdFile || p === rootFileName;
                            });

                            if (parentHasAttributedError) {
                                console.log('🔍 Calling invalidateTemplate for parent:', selectedMdFile);
                                await invalidateTemplate(selectedMdFile);
                            }

                            for (const fileErr of filesWithErrors) {
                                const rawFile = fileErr?.filename || fileErr?.filePath || '';
                                if (!rawFile) continue;
                                const fullPath = resolveValidationIncludePath(templateFolder, rawFile);
                                await invalidateTemplate(fullPath);
                                console.log(`❌ Invalidated error-attributed include file: ${fullPath}`);
                            }

                            const errorCount = validationResult.errors?.length || validationResult.totalErrors || '?';
                            if (parentHasAttributedError) {
                                console.log(`❌ Test Publish: Invalidated parent ${selectedMdFile} due to ${errorCount} error(s)`);
                            } else {
                                console.log(`❌ Test Publish: Parent retained; invalidated only error-attributed include files (${errorCount} error(s)).`);
                            }
                        } else {
                            console.warn('⚠️ invalidateTemplate function not available');
                        }

                        // DON'T refresh badges - it wipes out Test & Debug validation data
                        // The error display already updates the UI appropriately
                    } catch (error) {
                        console.error("❌ Error recording Test Publish validation status:", error);
                    }
                    // ========================================================================

                    // Show validation errors in the template row
                    showValidationErrorsInTestPublish(validationResult, {
                        publicationName: templateName,
                        selectedMdFile: selectedMdFile,
                        formatKey: selectedFormat
                    });
                    return;
                }

                console.log('✅ Validation gate passed, proceeding to final pipeline checks');

                // Reflect successful validation immediately in badges/icons
                // so users see the result before longer conversion steps complete.
                try {
                    const templateFolder = selectedMdFile.split('/')[0] || '';
                    const includeSet = window.templateIncludedFiles?.get(templateFolder) || new Set();
                    const includePaths = Array.from(includeSet).map(file =>
                        resolveValidationIncludePath(templateFolder, file)
                    );
                    await markTemplateAsValidated(selectedMdFile, includePaths);
                    console.log(`✅ Immediate badge update: marked ${1 + includePaths.length} file(s) validated after validation gate passed`);
                } catch (markError) {
                    console.warn('⚠️ Could not apply immediate validation badge update:', markError);
                }

                // Show validation success in template row
                showValidationSuccessInTemplateRow(templateId);
            } else {
                console.log(preparedAssembly?.cacheHit ?
                    'Reusing previously validated assembly with unchanged inputs.' :
                    'Normal mode - using pre-validated template from library.');
                // Ensure downstream logic has a safe shape
                validationResult = {
                    processedContent: null,
                    result: null
                };
            }

            // PHASE 2: Conversion steps (post-validation processing + conversion)
            const formatDisplayName = PUBLISH_CONFIG.supported_formats[selectedFormat]?.display_name || selectedFormat;
            const progressSummary = validationResult?.result?.progressSummary || validationResult?.progressSummary || null;
            let finalValidationMessage = preparedAssembly?.cacheHit ?
                'Reusing unchanged prepared content; starting conversion...' :
                'Starting conversion...';
            if (progressSummary?.mode === 'include-precheck') {
                finalValidationMessage = `Starting conversion... precheck summary: ${progressSummary.includes} files, skipped ${progressSummary.skipped}, checked ${progressSummary.checked}, errors ${progressSummary.errors}`;
            } else if (progressSummary?.mode === 'cache-hit') {
                finalValidationMessage = `Starting conversion... ${progressSummary.detail || 'cache hit'}`;
            }
            showProcessingStatusInTemplateRow(templateId,
                `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> ${finalValidationMessage}`,
                '#007bff');

            const processedContent = validationResult?.result?.processedContent || validationResult?.processedContent || null;
            window.Logger.debug(`Calling pubDoc() with template: ${templateName}/${rootMdFile}, format: ${selectedFormat}, processedContent: ${processedContent ? 'provided' : 'will load fresh'}`);
            const pubDocResult = await pubDoc(templateName, rootMdFile, selectedFormat, processedContent, templateId, legalOptimizationEnabled, previewWindow, preparedAssembly);
            if (!pubDocResult || pubDocResult.success !== true) {
                throw new Error('Publish pipeline did not complete successfully.');
            }

            // ========================================================================
            // 🎯 VALIDATION MARKING - Mark template as VALIDATED ONLY after final pipeline succeeds
            // ========================================================================
            if (isAuthorMode) {
                try {
                    const templateFolder = selectedMdFile.split('/')[0] || '';
                    const includeSet = window.templateIncludedFiles?.get(templateFolder) || new Set();
                    const includePaths = Array.from(includeSet).map(file =>
                        resolveValidationIncludePath(templateFolder, file)
                    );

                    await markTemplateAsValidated(selectedMdFile, includePaths);
                    await window.HOASharedContent.markTested(templateName, rootMdFile, sharedReviewRevision);
                    console.log(`✅ Test Publish: Marked ${1 + includePaths.length} file(s) validated after final pipeline succeeded`);
                } catch (error) {
                    console.error("❌ Error recording Test Publish final validation status:", error);
                    await invalidateTemplate(selectedMdFile);
                    const safeReviewError = String(error.message).replace(/[&<>"']/g, (char) =>
                        ({
                            '&': '&amp;',
                            '<': '&lt;',
                            '>': '&gt;',
                            '"': '&quot;',
                            "'": '&#39;'
                        } [char]));
                    showAlert({
                        title: 'Test Publish needs attention',
                        message: 'The document was rendered, but its shared-content test status could not be recorded: ' + safeReviewError,
                        type: 'warning'
                    });
                }
            }
            // ========================================================================

            // PHASE 3: Success - Update UI and store file info for template-specific preview
            showProcessingStatusInTemplateRow(templateId, `✅ Converted to ${formatDisplayName}`, '#28a745');

            // Update button states after successful conversion
            await updatePreviewDownloadButtonStates(templateId);
            await updatePackagePublishButtonState(templateId);

            console.log(`✅ Test Publish completed successfully: ${templateName}`);

            // Note: Auto-preview is handled by pubDoc() -> addDocumentPreviewForAuthorMode
            // No need for duplicate auto-preview logic here

        } catch (error) {
            console.error('❌ Test Publish error:', error);
            const detailItems = [...(error?.includeErrors || []), ...(error?.expressionErrors || [])];
            const detailSummary = detailItems.slice(0, 3).map(item => {
                const location = item.filePath || item.location ||
                    (item.lineNumber ? `line ${item.lineNumber}` : '');
                const explanation = String(item.error || '').replace(/<[^>]*>/g, '').replace(/\s+/g, ' ').trim();
                const expression = String(item.expression || '').trim();
                return [location, explanation, expression ? `Expression: ${expression}` : ''].filter(Boolean).join(' — ');
            }).join('; ');
            const rowErrorMsg = [(error && error.message) ? error.message : 'Unknown error', detailSummary]
                .filter(Boolean).join(' ');
            const safeRowErrorMsg = rowErrorMsg.replace(/[&<>"']/g, char =>
                ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;'
                } [char]));
            showProcessingStatusInTemplateRow(templateId, `❌ ${safeRowErrorMsg}`, '#dc3545');

            // If final pipeline failed, clear validation for the tested root file,
            // and only invalidate included files explicitly implicated by error metadata.
            if (isAuthorMode) {
                try {
                    const selectedMdFile = `${templateName}/${rootMdFile}`;
                    const templateFolder = selectedMdFile.split('/')[0] || '';

                    // Try to infer specific included files implicated by error payload.
                    const implicated = new Set();
                    const includeSet = window.templateIncludedFiles?.get(templateFolder) || new Set();
                    const knownIncludePaths = Array.from(includeSet).map(file =>
                        resolveValidationIncludePath(templateFolder, file)
                    );

                    const ingestPath = (rawPath) => {
                        if (!rawPath) return;
                        const p = String(rawPath).trim();
                        if (!p) return;
                        if (knownIncludePaths.includes(p)) {
                            implicated.add(p);
                            return;
                        }
                        const withFolder = resolveValidationIncludePath(templateFolder, p);
                        if (knownIncludePaths.includes(withFolder)) {
                            implicated.add(withFolder);
                        }
                    };

                    if (Array.isArray(error?.includeErrors)) {
                        error.includeErrors.forEach(e => ingestPath(e?.filePath || e?.filename));
                    }
                    if (Array.isArray(error?.expressionErrors)) {
                        error.expressionErrors.forEach(e => ingestPath(e?.filePath || e?.location));
                    }

                    const rootExprErrors = Array.isArray(error?.expressionErrors) ? error.expressionErrors : [];
                    const parentHasAttributedError = rootExprErrors.some(e => {
                        const p = String(e?.filePath || e?.location || '').trim();
                        return p === selectedMdFile || p === rootMdFile;
                    });

                    if (parentHasAttributedError) {
                        await invalidateTemplate(selectedMdFile);
                    }
                    for (const filePath of implicated) {
                        await invalidateTemplate(filePath);
                    }
                    if (parentHasAttributedError) {
                        console.log(`❌ Cleared validation cache for parent + implicated files after pipeline failure: ${selectedMdFile}`);
                    } else {
                        console.log(`❌ Cleared validation cache for implicated include files after pipeline failure; parent retained.`);
                    }
                } catch (invalidateError) {
                    console.error('⚠️ Could not clear validation cache after pipeline failure:', invalidateError);
                }
            }

            // Show error details if available (same as handlePublishClick)
            const errMsgEl = document.getElementById('publish_pubGenErrMsg');
            if (errMsgEl && error.message) {
                // Preserve detailed HTML already rendered by pubDoc (validation/include/expression details).
                const hasDetailedHtml = /Template Validation Failed|Expression Error|Include Error|alert alert-warning|alert alert-danger/.test(errMsgEl.innerHTML || '');
                if (!hasDetailedHtml) {
                    errMsgEl.innerHTML = `Test Publish failed: ${escapeHtml(error.message)}`;
                }
            }
        } finally {
            previewWindow?.closePending();
        }
    }

    async function findTemplateOutputFileInfo(templateName, rootMdFile, selectedFormat) {
        const storageKey = getTemplateOutputStorageKey(templateName, rootMdFile, selectedFormat);
        const storedFileInfo = HOAWorkspaceStorage.getItem(storageKey);
        if (storedFileInfo) return JSON.parse(storedFileInfo);

        const ctx = getCoverRuntimeContext();
        if (!ctx.fileUserId) {
            throw new Error(ctx.isAuthorMode ?
                'Author session is unavailable. Please sign in again before accessing template output.' :
                'Association profile is unavailable. Please select a profile before accessing document output.');
        }
        const baseFilename = rootMdFile.replace(/\.md$/i, '').split('/').pop();
        const fileName = `${baseFilename}.${selectedFormat.toLowerCase()}`;
        const relativePath = `${templateName}/${fileName}`;
        const formData = new FormData();
        formData.append('action', 'checkFileExists');
        formData.append('assn_ID', ctx.fileUserId);
        formData.append('filePathRelative', relativePath);
        appendExplicitModeFlags(formData, ctx.isAuthorMode);
        const response = await hoaFetch('<?php echo $url_path_file_utils ?>', {
            method: 'POST',
            body: formData
        });
        if (!response.ok) {
            throw new Error(`Could not check document output (HTTP ${response.status}).`);
        }
        const result = await response.json();
        if (!result.success || result.error) {
            throw new Error(result.error || result.message || 'Could not check document output.');
        }
        if (!result.exists) return null;

        const fileInfo = {
            templateName,
            markdownFile: normalizeValidationPath(rootMdFile),
            format: selectedFormat,
            filePath: `/docs_factory/${ctx.isAuthorMode ? 'authorfiles' : 'userfiles'}/${ctx.fileUserId}/${ctx.isAuthorMode ? 'templates' : 'documents'}/${relativePath}`,
            relativePath,
            fileName,
            timestamp: Date.now()
        };
        HOAWorkspaceStorage.setItem(storageKey, JSON.stringify(fileInfo));
        return fileInfo;
    }

    /**
     * Preview a template output - Updated to use template-specific generated files
     */
    async function previewTemplate(templateName, rootMdFile) {
        console.log(`👁️ Previewing: ${templateName}/${rootMdFile}`);

        const templateId = templateName.replace(/[^a-zA-Z0-9]/g, '_');

        let previewWindow = null;
        try {
            // Get the selected format for this template
            const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
            const formatSelect = templateRow.querySelector('.publish-format-select');
            const selectedFormat = formatSelect ? formatSelect.value : 'html';
            if (['html', 'pdf'].includes(selectedFormat.toLowerCase())) {
                previewWindow = HOAPreviewWindow.reserve();
            }

            console.log(`🔍 Looking for generated file: ${templateName} (${selectedFormat})`);

            const fileInfo = await findTemplateOutputFileInfo(templateName, rootMdFile, selectedFormat);

            if (fileInfo) {
                // Open the template-specific output or start its download.
                try {
                    if (['html', 'pdf'].includes(selectedFormat.toLowerCase())) {
                        const previewUrl = HOAPreviewWindow.publicationUrl(fileInfo.filePath, fileInfo.fileName, selectedFormat);
                        if (!previewWindow.show(previewUrl)) showPopupBlockedDialog(previewUrl);
                    } else if (selectedFormat === 'docx') {
                        // DOCX format - auto-download (browsers cannot auto-open external apps)
                        console.log(`📄 DOCX format - triggering auto-download`);
                        showProcessingStatusInTemplateRow(templateId,
                            `📄 Downloading DOCX - check your Downloads folder and double-click your new DOCX file`,
                            '#28a745');
                        setTimeout(() => {
                            downloadFileSecurely(fileInfo.filePath, fileInfo.fileName).catch(error => {
                                console.error('Failed to auto-download DOCX:', error);
                                showProcessingStatusInTemplateRow(templateId,
                                    `Error downloading ${selectedFormat.toUpperCase()} file`,
                                    '#dc3545');
                            });
                        }, 500);
                    } else {
                        console.log(`ℹ️ Format ${selectedFormat} does not support preview, use download instead`);
                        showProcessingStatusInTemplateRow(templateId,
                            `Preview not available for ${selectedFormat.toUpperCase()} format - use Download instead`,
                            '#dc3545');
                    }
                } catch (previewError) {
                    console.error('❌ Preview failed:', previewError);
                    showProcessingStatusInTemplateRow(templateId, `Error previewing: ${escapeHtml(previewError.message)}`, '#dc3545');
                }
            } else {
                console.log('❌ No generated file found for this template/format combination');

                // Show inline status message instead of modal alert
                showFileNotFoundInRow(templateId, selectedFormat, 'preview');
            }

        } catch (error) {
            console.error('Preview template error:', error);
            showProcessingStatusInTemplateRow(templateId, `Error previewing: ${escapeHtml(error.message)}`, '#dc3545');
        } finally {
            previewWindow?.closePending();
        }
    }

    /**
     * Dynamic preview function that looks up current document file info from sessionStorage
     * This ensures Preview buttons always use the most recent generated file
     */
    async function previewCurrentDocument(format) {
        try {
            console.log(`🔍 Dynamic preview: Looking up current document for format: ${format}`);

            // Get current publication selection
            const publicationData = getLastPublicationSelection() || {};

            if (!publicationData.publicationName) {
                console.error('❌ No current publication selected');
                alert('No document selected. Please select a document first.');
                return;
            }

            const publicationName = publicationData.publicationName;
            const sessionKey = getTemplateOutputStorageKey(publicationName, publicationData.selectedMdFile, format);
            console.log(`🔑 Looking for sessionStorage key: ${sessionKey}`);

            const storedFileInfo = HOAWorkspaceStorage.getItem(sessionKey);

            if (!storedFileInfo) {
                console.error(`❌ No generated file found for ${publicationName} (${format})`);
                console.log(`🔍 Available sessionStorage keys:`, Object.keys(sessionStorage).filter(k => k.includes('templateFile')));
                alert(`No ${format.toUpperCase()} file found. Please use Test Publish button first to generate the document.`);
                return;
            }

            const fileInfo = JSON.parse(storedFileInfo);
            console.log(`✅ Found current file info:`, fileInfo);

            // The embedded preview functions remain available for restoring the previous UI.
            switch (format.toLowerCase()) {
                case 'html':
                case 'pdf':
                    const previewUrl = HOAPreviewWindow.publicationUrl(fileInfo.filePath, fileInfo.fileName, format);
                    if (!HOAPreviewWindow.open(previewUrl)) showPopupBlockedDialog(previewUrl);
                    break;
                default:
                    console.log(`ℹ️ Format ${format} does not support preview`);
                    alert(`Preview not available for ${format.toUpperCase()} format. Use download instead.`);
            }

        } catch (error) {
            console.error(`❌ Error previewing current document (${format}):`, error);
            alert(`Error previewing document: ${error.message}`);
        }
    }

    /**
     * Dynamic download function that looks up current document file info from sessionStorage
     */
    async function downloadCurrentDocument(format) {
        try {
            console.log(`⬇️ Looking up current document for download: ${format}`);

            // Get current publication selection
            const publicationData = getLastPublicationSelection() || {};

            if (!publicationData.publicationName) {
                console.error('❌ No current publication selected');
                alert('No document selected. Please select a document first.');
                return;
            }

            const publicationName = publicationData.publicationName;
            const sessionKey = getTemplateOutputStorageKey(publicationName, publicationData.selectedMdFile, format);
            const storedFileInfo = HOAWorkspaceStorage.getItem(sessionKey);

            if (!storedFileInfo) {
                console.error(`❌ No generated file found for ${publicationName} (${format})`);
                alert(`No ${format.toUpperCase()} file found. Please use Test Publish button first to generate the document.`);
                return;
            }

            const fileInfo = JSON.parse(storedFileInfo);
            console.log(`✅ Found current file info for download:`, fileInfo);

            // Use relativePath for downloads (file_functions.php backend), filePath for previews (HTTP URLs)
            const downloadPath = fileInfo.relativePath || fileInfo.filePath;

            // Call appropriate download function based on format
            switch (format.toLowerCase()) {
                case 'html':
                    // Show processing animation for HTML downloads (ZIP packaging takes time)
                    showWorkingAnimation('Preparing HTML file for download...');
                    console.log(`🌐 Calling downloadHtmlWithDependencies with: ${downloadPath}, ${fileInfo.fileName}`);
                    try {
                        await downloadHtmlWithDependencies(downloadPath, fileInfo.fileName);
                    } finally {
                        hideWorkingAnimation();
                    }
                    break;
                case 'pdf':
                    console.log(`📄 Calling downloadFileSecurely with: ${downloadPath}, ${fileInfo.fileName}`);
                    await downloadFileSecurely(downloadPath, fileInfo.fileName);
                    break;
                case 'docx':
                    console.log(`📄 Calling downloadAndOpenDocx with: ${downloadPath}, ${fileInfo.fileName}`);
                    await downloadAndOpenDocx(downloadPath, fileInfo.fileName);
                    break;
                default:
                    console.log(`ℹ️ Unknown download format: ${format}`);
                    alert(`Download not available for ${format.toUpperCase()} format.`);
            }

        } catch (error) {
            console.error(`❌ Error downloading current document (${format}):`, error);
            hideWorkingAnimation(); // Ensure animation is hidden on error
            alert(`Error downloading document: ${error.message}`);
        }
    }

    // Helper function to show HTML preview for a specific template
    async function showTemplateHtmlPreview(filePath, fileName, templateName) {
        console.log(`🌐 Showing HTML preview for ${templateName}: ${filePath}`);

        try {
            // Use the existing previewHtmlEmbedded function (manual preview)
            await previewHtmlEmbedded(filePath, fileName, false);
        } catch (error) {
            console.error(`❌ Error showing HTML preview for ${templateName}:`, error);
            throw error; // Re-throw so caller can handle with showFileNotFoundInRow
        }
    }

    // Helper function to show PDF preview for a specific template
    async function showTemplatePdfPreview(filePath, fileName, templateName) {
        console.log(`📄 Showing PDF preview for ${templateName}: ${filePath}`);

        try {
            // Use the existing previewPdfEmbedded function (manual preview)
            await previewPdfEmbedded(filePath, fileName);
        } catch (error) {
            console.error(`❌ Error showing PDF preview for ${templateName}:`, error);
            throw error; // Re-throw so caller can handle with showFileNotFoundInRow
        }
    }

    // Helper function removed - replaced with proper download system using downloadFileSecurely

    // Helper function to wait for file generation completion and then preview
    async function waitForFileAndPreview(filePath, fileName, templateName) {
        console.log(`⏳ Waiting for file generation to complete: ${fileName}`);

        try {
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            if (currentMode !== 'author' || !authorId) {
                console.error('❌ Not in author mode or no author ID');
                return;
            }

            // Wait with progressive delays for the file to be ready
            const maxAttempts = 10;
            let attempt = 1;
            let fileReady = false;

            while (attempt <= maxAttempts && !fileReady) {
                console.log(`🔍 File readiness check ${attempt}/${maxAttempts} for: ${fileName}`);

                // Check if file exists and has content
                const outputFile = filePath.replace(`/docs_factory/authorfiles/${authorId}/templates/`, '');

                try {
                    const formData = new FormData();
                    formData.append('action', 'openFile');
                    formData.append('assn_ID', authorId);
                    formData.append('pathFile', outputFile);

                    const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.content && !result.error && result.content.trim().length > 100) {
                        // File exists and has substantial content
                        console.log(`✅ File ready for preview: ${fileName}`);
                        fileReady = true;
                        break;
                    }
                } catch (checkError) {
                    console.log(`⚠️ File check attempt ${attempt} failed:`, checkError.message);
                }

                // Progressive delay: 500ms, 1s, 1.5s, 2s, etc.
                const delay = attempt * 500;
                console.log(`⏱️ Waiting ${delay}ms before next check...`);
                await new Promise(resolve => setTimeout(resolve, delay));
                attempt++;
            }

            if (fileReady) {
                console.log(`🌐 File ready, starting preview: ${fileName}`);
                await previewHtmlEmbedded(filePath, fileName, false);
            } else {
                console.error(`❌ File not ready after ${maxAttempts} attempts: ${fileName}`);
                console.log('ℹ️ You can try clicking the Preview button manually once generation is complete');
            }

        } catch (error) {
            console.error(`❌ Error waiting for file ${fileName}:`, error);
        }
    }

    /**
     * Record document download to published table for analytics
     * 
     * @param {string} pubTitle - Title of the publication
     * @param {string} pubCategory - Category of the publication (optional)
     * @param {string} pubId - Publication ID from publications table (optional)
     * @param {string} authorId - Author ID who created the template
     * @param {string} outputFormat - Format downloaded (pdf, docx, html)
     * @param {number} fileSize - Size of the downloaded file in bytes (optional)
     * @param {string} origin - 'user' for normal downloads, 'author' for test downloads
     */
    async function recordDownload(pubTitle, pubCategory, pubId, authorId, outputFormat, fileSize = null, origin = 'user') {
        try {
            // Get current user ID from session (uid is set during login)
            const userId = <?php echo isset($_SESSION['uid']) ? $_SESSION['uid'] : 'null'; ?>;

            // Get assn_ID from cookie (not stored in database)
            const assnId = getCookie('assn_ID') || '';

            if (!userId) {
                console.warn('⚠️ Cannot record download: No user ID in session');
                return;
            }

            const formData = new FormData();
            formData.append('action', 'recordDownload');
            formData.append('user_id', userId);
            formData.append('pub_title', pubTitle);
            formData.append('assn_id', assnId);
            formData.append('output_format', outputFormat);
            formData.append('origin', origin);

            if (pubCategory) formData.append('pub_category', pubCategory);
            if (pubId) formData.append('pub_id', pubId);
            if (authorId) formData.append('author_id', authorId);
            if (fileSize) formData.append('file_size', fileSize);

            console.log(`📊 Recording ${origin} download: ${pubTitle} (${outputFormat})`);

            const response = await hoaFetch('<?php echo $url_path_file_utils; ?>', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.success) {
                console.log(`✅ Download recorded successfully (ID: ${result.download_id})`);
            } else {
                console.error('❌ Failed to record download:', result.message);
            }
        } catch (error) {
            console.error('❌ Error recording download:', error);
            // Don't throw - download tracking shouldn't break the download process
        }
    }

    /**
     * Helper function to get cookie value by name
     */
    function getCookie(name) {
        const value = `; ${document.cookie}`;
        const parts = value.split(`; ${name}=`);
        if (parts.length === 2) return parts.pop().split(';').shift();
        return null;
    }

    /**
     * Download a template output  
     * Sets the template selection and triggers the main Test Publish workflow for download
     */
    async function downloadTemplate(templateName, rootMdFile) {
        console.log(`⬇️ Downloading: ${templateName}/${rootMdFile}`);

        const templateId = templateName.replace(/[^a-zA-Z0-9]/g, '_');

        try {
            // Get the selected format for this template
            const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
            const formatSelect = templateRow.querySelector('.publish-format-select');
            const selectedFormat = formatSelect ? formatSelect.value : 'html';

            console.log(`🔍 Looking for generated file: ${templateName} (${selectedFormat})`);

            const fileInfo = await findTemplateOutputFileInfo(templateName, rootMdFile, selectedFormat);

            if (fileInfo) {
                // Use the proper download system with relativePath for backend operations
                const downloadPath = fileInfo.relativePath || fileInfo.filePath;

                // Show downloading status with processing animation
                const processingGif = '<?php echo $url_path_kit_images ?>processing.gif';
                showProcessingStatusInTemplateRow(templateId,
                    `<img src="${processingGif}" width="16px" style="vertical-align: middle;"> Downloading ${selectedFormat.toUpperCase()}...`,
                    '#007bff');

                // Determine if this is author mode (test download) or user mode (normal download)
                const currentMode = getCurrentModeForStorage();
                const downloadOrigin = (currentMode === 'author') ? 'author' : 'user';

                // Get publication details from the template row for analytics
                const pubTitle = templateRow?.dataset.pubTitle || templateName;
                const pubAuthor = templateRow?.dataset.pubAuthor || null;

                // Call appropriate download function based on format with error handling
                try {
                    switch (selectedFormat.toLowerCase()) {
                        case 'html':
                            console.log(`🌐 Calling downloadHtmlWithDependencies with: ${downloadPath}, ${fileInfo.fileName}`);
                            await downloadHtmlWithDependencies(downloadPath, fileInfo.fileName);
                            showProcessingStatusInTemplateRow(templateId, `✅ HTML downloaded`, '#28a745');
                            // Record download for analytics
                            await recordDownload(pubTitle, null, null, pubAuthor, 'html', null, downloadOrigin);
                            break;
                        case 'pdf':
                            console.log(`📄 Calling downloadFileSecurely with: ${downloadPath}, ${fileInfo.fileName}`);
                            await downloadFileSecurely(downloadPath, fileInfo.fileName);
                            showProcessingStatusInTemplateRow(templateId, `✅ PDF downloaded`, '#28a745');
                            // Record download for analytics
                            await recordDownload(pubTitle, null, null, pubAuthor, 'pdf', null, downloadOrigin);
                            break;
                        case 'docx':
                            console.log(`📄 Calling downloadAndOpenDocx with: ${downloadPath}, ${fileInfo.fileName}`);
                            await downloadAndOpenDocx(downloadPath, fileInfo.fileName);
                            showProcessingStatusInTemplateRow(templateId, `✅ DOCX downloaded`, '#28a745');
                            // Record download for analytics
                            await recordDownload(pubTitle, null, null, pubAuthor, 'docx', null, downloadOrigin);
                            break;
                        default:
                            console.log(`ℹ️ Unknown download format: ${selectedFormat}`);
                            showProcessingStatusInTemplateRow(templateId,
                                `Download not available for ${selectedFormat.toUpperCase()} format`,
                                '#ffc107');
                            alert(`Download not available for ${selectedFormat.toUpperCase()} format.`);
                    }
                } catch (downloadError) {
                    console.error(`❌ Download failed for ${selectedFormat}:`, downloadError);

                    // Check if error indicates file not found
                    const isFileNotFound = downloadError.message && (
                        downloadError.message.includes('404') ||
                        downloadError.message.includes('not found') ||
                        downloadError.message.includes('Not Found')
                    );

                    if (isFileNotFound) {
                        // Show inline status message instead of modal alert
                        showFileNotFoundInRow(templateId, selectedFormat, 'download');
                    } else {
                        showProcessingStatusInTemplateRow(templateId, `Error downloading: ${downloadError.message}`, '#dc3545');
                    }
                    return; // Exit early on download error
                }
            } else {
                console.log('❌ No generated file found for this template/format combination');

                // Show inline status message instead of modal alert
                showFileNotFoundInRow(templateId, selectedFormat, 'download');
            }

        } catch (error) {
            console.error('Download template error:', error);
            showProcessingStatusInTemplateRow(templateId, `Error downloading: ${escapeHtml(error.message)}`, '#dc3545');
        }
    }

    /**
     * Package and publish a template
     * Sets the template selection and navigates to the Package & Publish tab
     */
    async function packageAndPublishTemplate(templateName, rootMdFile) {
        HOAAuthorPublication.remember(templateName, rootMdFile);
        console.log(`📦 Package & Publish: ${templateName}/${rootMdFile}`);

        try {
            // Get the selected format for this template
            const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
            const formatSelect = templateRow.querySelector('.publish-format-select');
            const selectedFormat = formatSelect ? formatSelect.value : 'html';

            // Set this template as the currently active one for template row processing
            const selectedMdFile = `${templateName}/${rootMdFile}`;
            savePublicationSelection(templateName, selectedMdFile, selectedFormat);
            console.log(`📝 Template selection set for packaging: ${templateName} -> ${selectedMdFile}`);

            // Check if template is already validated
            if (templateRow.dataset.customized === 'false') {
                const readiness = await requestFixedPublicationReadiness(selectedMdFile);
                if (!readiness.ready || readiness.customized !== false) throw new Error(readiness.reason);
            } else if (templateRow.dataset.customize !== 'false') {
                await verifyValidationTracking();
                if (!isTemplateValidated(selectedMdFile)) {
                    console.log('⚠️ Template not validated yet. Must validate before packaging.');
                    alert(`Template "${templateName}" must be tested and validated before packaging. Please click "Test Publish" first.`);
                    return;
                }
            }

            console.log('✅ Template already validated, proceeding to Package & Publish tab');

            // Store template data for Package & Publish tab (same as moveToPackagePublish)
            window.lastSelectedPublication = {
                name: templateName,
                publicationName: templateName,
                markdownFile: selectedMdFile,
                format: selectedFormat
            };

            // Navigate to Package & Publish tab using existing function
            await moveToPackagePublish();

        } catch (error) {
            console.error('Package & Publish template error:', error);
            alert(`Error accessing Package & Publish: ${error.message}`);
        }
    }

    // Helper: resolve mode-aware parameters for file listings
    function getModeAwareFileListParams(templateFolder) {
        const isAuthorMode = getCurrentModeForStorage() === 'author';
        const safeFolder = (templateFolder || '')
            .replace(/^templates\//, '')
            .replace(/^documents\//, '')
            .replace(/^\/+/, '');

        if (isAuthorMode) {
            const authorId = window.HOA_CONFIG?.session?.uid || window.HOA_CONFIG?.session?.authorId || (typeof getAuthorID === 'function' ? getAuthorID() : null) || '1';
            return {
                assn_ID: authorId,
                pathFile: safeFolder,
                isAuthorMode: true,
                forceAuthorMode: true
            };
        }

        const assnId = (typeof getAssnID === 'function') ? getAssnID() : (fields?.assn_ID?.value || '');
        return {
            assn_ID: assnId,
            pathFile: safeFolder,
            isAuthorMode: false,
            forceAuthorMode: false
        };
    }

    /**
     * Update Package & Publish button state based on HTML/PDF file existence
     */
    /**
     * Check if a specific format file exists for a template
     * @param {string} templateFolder - Template folder name
     * @param {string} baseFilename - Base filename without extension
     * @param {string} format - File format (html, pdf, docx)
     * @returns {Promise<boolean>} - True if file exists
     */
    async function checkTemplateFileExists(templateFolder, baseFilename, format) {
        const {
            assn_ID,
            pathFile,
            isAuthorMode,
            forceAuthorMode
        } = getModeAwareFileListParams(templateFolder);

        const formData = new FormData();
        formData.append('action', 'getFileList');
        formData.append('assn_ID', assn_ID);
        formData.append('pathFile', pathFile);
        formData.append('isAuthorMode', isAuthorMode ? 'true' : 'false');
        formData.append('forceAuthorMode', forceAuthorMode ? 'true' : 'false');

        try {
            const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            if (result.error || !result.files || !Array.isArray(result.files)) {
                return false;
            }

            const targetFile = `${baseFilename}.${format}`;
            const fileExists = result.files.some(file => file.name === targetFile && !file.isDir);

            console.log(`🔍 File check for ${targetFile} (mode=${getCurrentModeForStorage()} assn_ID=${assn_ID} path=${pathFile || '[root]'}): ${fileExists ? 'EXISTS' : 'NOT FOUND'}`);
            return fileExists;
        } catch (error) {
            console.error(`Error checking file existence:`, error);
            return false;
        }
    }

    /**
     * Update Preview and Download button states based on selected format file existence
     */
    async function updatePreviewDownloadButtonStates(templateId) {
        const previewBtn = document.getElementById(`preview_${templateId}`);
        const downloadBtn = document.getElementById(`download_${templateId}`);

        if (!previewBtn || !downloadBtn) return;

        // Get template information from the row
        const templateRow = previewBtn.closest('tr');
        if (templateRow.dataset.customized === 'false') {
            try {
                await refreshFixedPublicationActions(templateRow);
            } catch (error) {
                console.error('Fixed publication downloads:', error);
                templateRow.querySelector('.publication-fixed-downloads').textContent = error.message;
            }
            return;
        }
        const publicationName = templateRow.getAttribute('data-pub-name');
        const rootMdFile = templateRow.getAttribute('data-selected-md-file');
        const formatSelect = templateRow.querySelector('.publish-format-select');
        const selectedFormat = formatSelect ? formatSelect.value : 'html';

        // Extract folder and filename
        let templateFolder = publicationName;
        if (rootMdFile && rootMdFile.includes('/')) {
            const cleanPath = rootMdFile.startsWith('templates/') ? rootMdFile.substring('templates/'.length) : rootMdFile;
            const folderPart = cleanPath.substring(0, cleanPath.lastIndexOf('/'));
            templateFolder = folderPart || publicationName;
        }

        const baseFilename = rootMdFile.replace(/\.md$/i, '').split('/').pop();

        try {
            const fileExists = await checkTemplateFileExists(templateFolder, baseFilename, selectedFormat);

            // Update both buttons
            [previewBtn, downloadBtn].forEach(btn => {
                btn.disabled = !fileExists;

                if (fileExists) {
                    btn.style.opacity = '1';
                    btn.style.cursor = 'pointer';
                } else {
                    btn.style.opacity = '0.5';
                    btn.style.cursor = 'not-allowed';
                }
            });

            // Update tooltips
            const tooltipText = fileExists ?
                `${selectedFormat.toUpperCase()} file is available` :
                `No ${selectedFormat.toUpperCase()} file exists. Click Test Publish to generate it.`;

            $(previewBtn).attr('data-original-title', tooltipText).tooltip('dispose').tooltip({
                trigger: 'hover',
                delay: {
                    "show": 1000,
                    "hide": 100
                }
            });

            $(downloadBtn).attr('data-original-title', tooltipText).tooltip('dispose').tooltip({
                trigger: 'hover',
                delay: {
                    "show": 1000,
                    "hide": 100
                }
            });

            console.log(`👁️ Preview/Download buttons for ${publicationName} (${selectedFormat}): ${fileExists ? 'enabled' : 'disabled'}`);
        } catch (error) {
            console.error(`Error updating preview/download buttons for ${publicationName}:`, error);
            previewBtn.disabled = true;
            downloadBtn.disabled = true;
        }
    }

    async function updatePackagePublishButtonState(templateId) {
        const packageBtn = document.getElementById(`package_${templateId}`);
        if (!packageBtn) return;

        // Get template information from the row
        const templateRow = packageBtn.closest('tr');
        const publicationName = templateRow.getAttribute('data-pub-name');
        const rootMdFile = templateRow.getAttribute('data-selected-md-file');
        if (templateRow.dataset.customized === 'false') {
            try {
                const readiness = await requestFixedPublicationReadiness(rootMdFile);
                if (templateRow.dataset.selectedMdFile !== rootMdFile) return;
                packageBtn.disabled = !readiness.ready || readiness.customized !== false;
                packageBtn.style.opacity = packageBtn.disabled ? '0.5' : '1';
                packageBtn.style.cursor = packageBtn.disabled ? 'not-allowed' : 'pointer';
                $(packageBtn).attr('data-original-title', readiness.reason);
            } catch (error) {
                packageBtn.disabled = true;
                console.error('Fixed publication readiness:', error);
                $(packageBtn).attr('data-original-title', error.message);
            }
            return;
        }

        // Extract folder and filename
        let templateFolder = publicationName;
        if (rootMdFile && rootMdFile.includes('/')) {
            const cleanPath = rootMdFile.startsWith('templates/') ? rootMdFile.substring('templates/'.length) : rootMdFile;
            const folderPart = cleanPath.substring(0, cleanPath.lastIndexOf('/'));
            templateFolder = folderPart || publicationName;
        }

        const baseFilename = rootMdFile.replace(/\.md$/i, '').split('/').pop();

        try {
            const [hasHtml, hasPdf] = await checkTemplateFiles(templateFolder, baseFilename);

            // Enable button only if both HTML and PDF exist
            const shouldEnable = hasHtml && hasPdf;
            packageBtn.disabled = !shouldEnable;

            // Update button appearance when disabled
            if (shouldEnable) {
                packageBtn.style.opacity = '1';
                packageBtn.style.cursor = 'pointer';
            } else {
                packageBtn.style.opacity = '0.5';
                packageBtn.style.cursor = 'not-allowed';
            }

            // Update Bootstrap tooltip with standard delay configuration
            const tooltipText = shouldEnable ?
                'Package this template for publication' :
                'Once you have successfully Test Published for both HTML and PDF formats, this button will be enabled';

            $(packageBtn).attr('data-original-title', tooltipText).tooltip('dispose').tooltip({
                trigger: 'hover',
                delay: {
                    "show": 1000,
                    "hide": 100
                }
            });

            console.log(`📦 Package & Publish button for ${publicationName}: ${shouldEnable ? 'enabled' : 'disabled'} (HTML=${hasHtml}, PDF=${hasPdf})`);
        } catch (error) {
            console.error(`Error checking files for ${publicationName}:`, error);
            packageBtn.disabled = true;
        }
    }

    /**
     * Update all Package & Publish buttons after publications table loads
     */
    async function updateAllPackagePublishButtonStates() {
        const packageButtons = document.querySelectorAll('[id^="package_"]');

        for (const button of packageButtons) {
            const templateId = button.id.replace('package_', '');
            await updatePackagePublishButtonState(templateId);
        }
    }

    /**
     * Update all Preview/Download button states after publications table loads
     */
    async function updateAllPreviewDownloadButtonStates() {
        const previewButtons = document.querySelectorAll('[id^="preview_"]');

        for (const button of previewButtons) {
            const templateId = button.id.replace('preview_', '');
            await updatePreviewDownloadButtonStates(templateId);
        }
    }

    /**
     * Unified file not found error display in template row status div
     * Handles both missing source templates and missing generated output files
     * Mode-aware: different messages for author vs normal mode
     * Context-aware: different styling/actions for source vs output files
     * 
     * @param {string} templateId - Sanitized template ID for DOM elements
     * @param {string} fileType - 'source' for template .md file, or format like 'html'/'pdf'/'docx' for generated output
     * @param {string} action - 'validate', 'preview', or 'download' - the action that failed
     * @param {object} selectedTemplate - Template info object (for source file errors)
     */
    function showFileNotFoundInRow(templateId, fileType = 'source', action = 'validate', selectedTemplate = null) {
        const statusDiv = document.getElementById(`template-status-${templateId}`);
        if (!statusDiv) {
            console.warn(`Status div not found for template ${templateId}`);
            return;
        }

        const currentMode = getCurrentModeForStorage();
        const publishButtonText = currentMode === 'author' ? 'Test Publish' : 'Publish';
        const isSourceFile = (fileType === 'source');

        if (isSourceFile) {
            // SOURCE TEMPLATE FILE MISSING (validation error) - RED, more serious
            const templateName = selectedTemplate?.publicationName || selectedTemplate?.selectedMdFile || templateId.replace(/_/g, ' ');

            if (currentMode === 'author') {
                statusDiv.innerHTML = `
                    <div style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 6px; color: #721c24;">
                        <p style="margin: 0 0 10px 0; font-weight: bold;">📁 Template Source File Not Found</p>
                        <p style="margin: 0 0 12px 0;">The template source file <strong>${templateName}.md</strong> could not be found.</p>
                        <p style="margin: 0 0 8px 0; font-weight: bold;">Possible Causes:</p>
                        <p style="margin: 0 0 4px 0;">• The template file was deleted or moved</p>
                        <p style="margin: 0 0 4px 0;">• The file was renamed to a different name</p>
                        <p style="margin: 0 0 12px 0;">• Multiple versions exist with different names</p>
                        <p style="margin: 0 0 8px 0; font-weight: bold;">To Resolve:</p>
                        <p style="margin: 0 0 8px 0;">Use the File Browser to locate and rename your template file, or create a new template with this name.</p>
                        <div style="text-align: right;">
                            <button onclick="browseTemplatesFromRow('${templateId}')" class="dialog-button" 
                                    style="background: #007bff; border-color: #007bff; color: white; padding: 6px 12px; font-size: 13px;">
                                📁 Browse Templates
                            </button>
                        </div>
                    </div>
                `;
            } else {
                // Normal mode - source file missing
                statusDiv.innerHTML = `
                    <div style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 6px; color: #721c24;">
                        <p style="margin: 0 0 10px 0; font-weight: bold;">📁 Template File Not Found</p>
                        <p style="margin: 0 0 12px 0;">The template named <strong>${templateName}.md</strong> could not be found.</p>
                        <p style="margin: 0 0 8px 0; font-weight: bold;">What to do:</p>
                        <p style="margin: 0 0 4px 0;">1. Click "Browse Templates" below to view your files</p>
                        <p style="margin: 0 0 4px 0;">2. Check if the template was renamed</p>
                        <p style="margin: 0;">3. Rename it back to <strong>${templateName}.md</strong> if needed</p>
                        <div style="text-align: right; margin-top: 12px;">
                            <button onclick="browseTemplatesFromRow('${templateId}')" class="dialog-button" 
                                    style="background: #007bff; border-color: #007bff; color: white; padding: 6px 12px; font-size: 13px;">
                                📁 Browse Templates
                            </button>
                        </div>
                    </div>
                `;
            }
        } else {
            // GENERATED OUTPUT FILE MISSING (preview/download error) - YELLOW, less serious
            const formatUpper = fileType.toUpperCase();
            const actionText = action === 'preview' ? 'Preview' : action === 'download' ? 'Download' : 'Access';
            const templateName = templateId.replace(/_/g, ' ');
            const filename = `${templateName}.${fileType}`;

            if (currentMode === 'author') {
                // Author mode: More detailed technical explanation
                statusDiv.innerHTML = `
                    <div style="background-color: #fff3cd; border: 1px solid #ffc107; padding: 15px; border-radius: 6px; color: #856404;">
                        <p style="margin: 0 0 10px 0; font-weight: bold;">📄 ${formatUpper} File Not Found</p>
                        <p style="margin: 0 0 12px 0;">The ${formatUpper} file <strong>${filename}</strong> is not available for ${actionText.toLowerCase()}.</p>
                        <p style="margin: 0 0 8px 0; font-weight: bold;">Possible Causes:</p>
                        <p style="margin: 0 0 4px 0;">• The file has not been generated yet</p>
                        <p style="margin: 0 0 4px 0;">• The file was deleted or moved</p>
                        <p style="margin: 0 0 12px 0;">• The document conversion process didn't complete successfully</p>
                        <p style="margin: 0 0 8px 0; font-weight: bold;">To Resolve:</p>
                        <p style="margin: 0;">Click the "${publishButtonText}" button above to generate a new ${formatUpper} file.</p>
                    </div>
                `;
            } else {
                // Normal mode: Simpler, action-focused message
                statusDiv.innerHTML = `
                    <div style="background-color: #fff3cd; border: 1px solid #ffc107; padding: 15px; border-radius: 6px; color: #856404;">
                        <p style="margin: 0 0 10px 0; font-weight: bold;">📄 ${formatUpper} File Not Generated</p>
                        <p style="margin: 0 0 12px 0;">No ${formatUpper} file has been generated yet for this document.</p>
                        <p style="margin: 0 0 8px 0; font-weight: bold;">To generate the file:</p>
                        <p style="margin: 0 0 4px 0;">1. Click the "${publishButtonText}" button above</p>
                        <p style="margin: 0 0 4px 0;">2. Wait for the conversion to complete</p>
                        <p style="margin: 0;">3. Then click ${actionText} again to view the document</p>
                    </div>
                `;
            }
        }

        statusDiv.style.display = 'block';
    }

    /**
     * Show validation errors in template row status div
     */
    function showValidationErrorsInTemplateRow(validationResult, templateId) {
        const statusDiv = document.getElementById(`template-status-${templateId}`);
        if (!statusDiv) {
            console.warn(`Status div not found for template ${templateId}`);
            return;
        }

        // Check if this is a file-not-found error
        if (validationResult.errorType === 'file-not-found') {
            // Extract template info from the validation result
            const selectedTemplate = validationResult.selectedTemplate || {};
            showFileNotFoundInRow(templateId, 'source', 'validate', selectedTemplate);
            return;
        }

        const selectedTemplate = validationResult.selectedTemplate || {};
        validationResult = {
            ...validationResult,
            ...validationResult.result,
            selectedTemplate
        };

        let errorText = '⚠️ Template Validation Errors: ';
        let hasErrors = false;

        if (validationResult.includeErrors && validationResult.includeErrors.length > 0) {
            errorText += `${validationResult.includeErrors.length} include error${validationResult.includeErrors.length > 1 ? 's' : ''}, `;
            hasErrors = true;
        }
        if (validationResult.expressionErrors && validationResult.expressionErrors.length > 0) {
            errorText += `${validationResult.expressionErrors.length} expression error${validationResult.expressionErrors.length > 1 ? 's' : ''}, `;
            hasErrors = true;
        }
        if (validationResult.isValid === false || validationResult.success === false ||
            validationResult.error || validationResult.errors?.length || validationResult.filesWithErrors?.length) {
            hasErrors = true;
        }

        if (hasErrors) {
            errorText = errorText.replace(/, $/, '');

            // Check if errors are in included files (already tracked during Phase 1 validation!)
            const filesWithErrors = validationResult.result?.filesWithErrors || validationResult.filesWithErrors || [];
            const hasIncludedFileErrors = filesWithErrors.length > 0;

            // Get primary template name from validationResult
            const primaryFileName = selectedTemplate.selectedMdFile ?
                selectedTemplate.selectedMdFile.split('/').pop() : 'the template';

            let errorMessage = `The selected template has issues that must be resolved before documents can be generated.`;
            let filesList = '';

            if (hasIncludedFileErrors) {
                errorMessage = `The selected template, <strong>${escapeHtml(primaryFileName)}</strong>, has issues in its included files. Please load and test each file below individually in the editor to identify and fix the errors.`;

                // Build list of files with errors
                filesList = '<ul style="margin: 10px 0; padding-left: 20px; font-size: 13px;">';
                filesWithErrors.forEach(fileInfo => {
                    const errorCountText = fileInfo.errorCount === '?' ? 'unknown error count' :
                        fileInfo.errorCount === 1 ? '1 error' : `${fileInfo.errorCount} errors`;
                    filesList += `<li><strong>${escapeHtml(fileInfo.filename)}</strong> - ${escapeHtml(errorCountText)}</li>`;
                });
                filesList += '</ul>';
            }
            const details = validationResult.errors?.length ? validationResult.errors : validationResult.expressionErrors || [];
            const errorDetails = details.slice(0, 3).map(detail =>
                `<li>${escapeHtml(detail.error || detail.message || 'Validation failed')}${detail.expression ? `<br><code>${escapeHtml(detail.expression)}</code>` : ''}</li>`
            ).join('');
            const failureDetail = validationResult.error ? `<p>${escapeHtml(validationResult.error)}</p>` : '';

            statusDiv.innerHTML = `
                <div style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 6px; color: #721c24;">
                    <p style="margin: 0 0 15px 0; font-weight: bold;">⚠️ Template Validation Issues</p>
                    <p style="margin: 0 0 ${hasIncludedFileErrors ? '10px' : '15px'} 0;">${errorMessage}</p>
                    ${filesList}
                    ${failureDetail}
                    ${errorDetails ? `<ul>${errorDetails}</ul>` : ''}
                    <div style="text-align: right;">
                        <button onclick="fixTemplateErrorsFromRow('${templateId}')" class="dialog-button" 
                                style="background: #dc3545; border-color: #dc3545; color: white; padding: 6px 12px; font-size: 13px;">
                            ↩️ Return to Editor${hasIncludedFileErrors ? ' (Main Template)' : ' to Fix Errors'}
                        </button>
                    </div>
                </div>
            `;
            statusDiv.style.display = 'block';
        } else {
            clearTemplateRowStatus(templateId);
        }
    }

    /**
     * Show validation success in template row status div
     */
    function showValidationSuccessInTemplateRow(templateId) {
        const statusDiv = document.getElementById(`template-status-${templateId}`);
        if (!statusDiv) {
            console.warn(`Status div not found for template ${templateId}`);
            return;
        }

        statusDiv.innerHTML = `<span style="color: #5cb85c; font-weight: bold;">✅ Template validation passed</span>`;
        statusDiv.style.display = 'block';
    }

    /**
     * Show processing status in template row status div
     */
    function showProcessingStatusInTemplateRow(templateId, message, color = '#007bff') {
        const statusDiv = document.getElementById(`template-status-${templateId}`);
        if (statusDiv) {
            const spinnerMatch = String(message || '').match(/<img[^>]*>/i);
            const spinnerHtml = spinnerMatch ? spinnerMatch[0] : '';
            const textOnly = spinnerHtml ? String(message).replace(spinnerMatch[0], '').trim() : String(message || '');

            statusDiv.innerHTML = `
                <div style="display:flex; align-items:center; justify-content:flex-end; gap:10px; width:100%;">
                    <span style="color: ${color};">${textOnly}</span>
                    ${spinnerHtml ? `<span style="flex:0 0 auto; width:24px; display:inline-flex; align-items:center; justify-content:center;">${spinnerHtml}</span>` : ''}
                </div>
            `;
            statusDiv.style.display = 'block';
            statusDiv.style.textAlign = 'right'; // Right-justify status block near buttons

            // Scroll to ensure status message is visible, especially for last template in table
            setTimeout(() => {
                const templateRow = statusDiv.closest('tr');
                if (templateRow) {
                    const rowRect = templateRow.getBoundingClientRect();
                    const viewportHeight = window.innerHeight;

                    // Check if the bottom of the row is outside the viewport
                    if (rowRect.bottom > viewportHeight) {
                        // Scroll the row into view, aligned to the bottom with some padding
                        templateRow.scrollIntoView({
                            behavior: 'smooth',
                            block: 'end',
                            inline: 'nearest'
                        });
                    }
                }
            }, 100); // Small delay to ensure status message is rendered before scrolling
        }
    }

    /**
     * Clear template row status div
     */
    function clearTemplateRowStatus(templateId) {
        const statusDiv = document.getElementById(`template-status-${templateId}`);
        if (statusDiv) {
            statusDiv.innerHTML = '';
            statusDiv.style.display = 'none';
        }
    }

    /**
     * Handle Browse Templates button click from template row
     */
    function browseTemplatesFromRow(templateId) {
        console.log('📁 Browse Templates button clicked from template row:', templateId);

        // Navigate to Create Templates tab first
        console.log('🔄 Switching to Create Templates tab...');
        activateCollapsible('edit');

        // Clear the template row status
        clearTemplateRowStatus(templateId);

        // Get the template directory from the table row data
        const templateRow = document.querySelector(`tr[data-template-id="${templateId}"]`);
        let templateDirectory = 'templates/'; // Default fallback

        console.log('🔍 Looking for template row with templateId:', templateId);
        console.log('🔍 Template row found:', !!templateRow);

        if (templateRow) {
            const pubName = templateRow.getAttribute('data-pub-name');
            const selectedMdFile = templateRow.getAttribute('data-selected-md-file');
            console.log('🔍 Publication name from row:', pubName);
            console.log('🔍 Selected MD file from row:', selectedMdFile);

            if (pubName) {
                // Use the publication name as the template directory
                templateDirectory = `templates/${pubName}/`;
                console.log('📂 Using publication name for directory:', pubName, '->', templateDirectory);
            } else if (selectedMdFile && selectedMdFile.includes('/')) {
                // Fallback: try to extract directory from full path if available
                const pathParts = selectedMdFile.split('/');
                if (pathParts.length > 1) {
                    const templateFolder = pathParts[0];
                    templateDirectory = `templates/${templateFolder}/`;
                    console.log('📂 Extracted template directory from path:', selectedMdFile, '->', templateDirectory);
                }
            } else {
                console.log('⚠️ Could not determine template directory from row data');
            }
        } else {
            console.log('⚠️ Template row not found, checking all rows...');
            const allRows = document.querySelectorAll('#publish_publications_table tr[data-template-id]');
            console.log('🔍 All template rows found:', allRows.length);
            allRows.forEach((row, index) => {
                console.log(`  Row ${index}: template-id="${row.getAttribute('data-template-id')}", pub-name="${row.getAttribute('data-pub-name')}"`);
            });
        }

        // Wait for tab to fully load and initialize, then trigger File > Open
        const waitForEditorAndOpenBrowser = async (attempt = 1) => {
            console.log(`📂 Attempt ${attempt}: Checking if editor is ready and opening file browser...`);

            // Check if editor is properly initialized
            const editorReady = document.querySelector('#editor-container, .CodeMirror, #edit-content') &&
                typeof openFileBrowser === 'function';

            if (!editorReady && attempt < 5) {
                console.log(`⏳ Editor not ready yet (attempt ${attempt}), waiting longer...`);
                setTimeout(() => waitForEditorAndOpenBrowser(attempt + 1), 1000);
                return;
            }

            if (editorReady) {
                console.log('✅ Editor ready, opening file browser...');
                try {
                    // Get the correct assn_ID for author mode
                    const assn_ID = (typeof getAuthorID === 'function') ? getAuthorID() : null;

                    if (!assn_ID) {
                        console.error('❌ Author ID not available for file browser');
                        showDialog('Author ID Required', 'You must be a registered author to manage files in author mode.', [{
                            text: 'OK',
                            className: 'btn btn-primary',
                            onclick: 'closeDialog()'
                        }]);
                        return;
                    }
                    console.log('📂 Opening file browser with assn_ID:', assn_ID, 'path:', templateDirectory);

                    // Call openFileBrowser with proper parameters: assn_ID, path, selectedFile, mode
                    openFileBrowser(assn_ID, templateDirectory, null, 'browse');
                    console.log('✅ File browser opened successfully to template directory');
                } catch (error) {
                    console.error('❌ Error opening file browser:', error);
                }
            } else {
                console.warn(`⚠️ Editor still not ready after ${attempt} attempts`);
            }
        };

        setTimeout(waitForEditorAndOpenBrowser, 500);
    }

    /**
     * Handle Fix Template Errors button click from template row
     */
    function fixTemplateErrorsFromRow(templateId) {
        console.log('🔧 Fix Template Errors button clicked from template row:', templateId);

        // Clear the template row status
        clearTemplateRowStatus(templateId);

        // � FIX: Always return to the main file that was tested, not included files
        // The main file is stored in window.currentValidationError from the test that was just run
        if (window.currentValidationError && window.currentValidationError.selectedTemplate) {
            console.log('✅ Using stored validation context to return to main file');
            if (typeof fixTemplateErrors === 'function') {
                console.log('✅ About to call fixTemplateErrors with stored context...');
                fixTemplateErrors();
                console.log('✅ fixTemplateErrors() call completed');
            } else {
                console.error('❌ fixTemplateErrors function not found!');
            }
        } else {
            // Fallback: No validation context available (shouldn't happen normally)
            console.warn('⚠️ No validation error context available, using fallback behavior');
            if (typeof fixTemplateErrors === 'function') {
                console.log('✅ About to call fixTemplateErrors...');
                fixTemplateErrors();
                console.log('✅ fixTemplateErrors() call completed');
            } else {
                console.error('❌ fixTemplateErrors function not found!');
            }
        }
    }

    /**
     * Show validation errors in status div (legacy function maintained for compatibility)
     */
    function showValidationErrorsInStatusDiv(validationResult, statusDiv) {
        let errorText = 'Errors: ';
        if (validationResult.includeErrors && validationResult.includeErrors.length > 0) {
            errorText += `${validationResult.includeErrors.length} include, `;
        }
        if (validationResult.expressionErrors && validationResult.expressionErrors.length > 0) {
            errorText += `${validationResult.expressionErrors.length} expression, `;
        }
        statusDiv.textContent = errorText.replace(/, $/, '');
    }
</script>

<div id="app" class="b-container">
    <!-- Test Profile Selection (Author Mode Only) - DEPRECATED: Now using global selector bar -->
    <div id="testProfileSection" class="test-profile-section" style="display: none !important;">
        <!-- Hidden: Global profile selector bar now handles profile selection -->
    </div>

    <div id="publish_publications_table" style="padding-top: 15px; text-align:center;">
        <!-- Table will be inserted here by JavaScript -->
    </div>

    <div id="yamlEditorControlsContainer">
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px;">
            <h5 style="margin: 0;">Publication Properties <span id="format_properties"></span></h5>
            <button id="autofillButton" class="dialog-button"
                data-toggle="tooltip"
                data-placement="left"
                style="display: none;"
                title="Automatically enter information from your user registration"
                onclick="autofillFromUserInfo()">
                Autofill
            </button>
        </div>
        <p style="font-size: 0.9em;">Not all properties are available for some formats</p>
        <div style="float:left; width: 500px; max-width: 100%; margin-right: 20px;">
            <label for="yamlTitle" class="yaml-label">Title:</label>
            <input type="text" id="yamlTitle" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title="The main title that will appear on the document">
        </div>
        <div style="float:left; width: 500px; max-width: 100%; margin-right: 20px;">
            <label for="yamlSubtitle" class="yaml-label">Subtitle:</label>
            <input type="text" id="yamlSubtitle" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title="Optional subtitle that appears below the main title">
        </div>
        <div style="float:left; width: 500px; max-width: 100%; margin-right: 20px; overflow: visible;">
            <label for="yamlDescription" class="yaml-label">Description:</label>
            <textarea id="yamlDescription"
                rows="4"
                style="resize: both !important; height: auto; min-height: 80px; width: 100%; min-width: 100%; max-width: calc(100vw - 220px) !important; padding: 0px 5px 5px 5px; margin-bottom: 5px; font-size: 16px; border: 1px solid #ccc; border-radius: 4px; box-sizing: border-box; float: none !important; position: relative;"
                data-toggle="tooltip"
                data-placement="right"

                title="Short description of document (less than 100 words)"></textarea>
        </div>
        <div style=" float:left; width: 250px; margin-right: 20px;">
            <label for="yamlAuthor" class="yaml-label">Author:</label>
            <input type="text" id="yamlAuthor" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title="Author name(s) to appear on the document">
        </div>
        <div style="float:left; width: 120px; margin-right: 20px;">
            <label for="yamlAuthorPrefix" class="yaml-label">Prefix:</label>
            <input type="text" id="yamlAuthorPrefix" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title="Author title/prefix (e.g., Dr., Prof., Mr., Ms.)">
        </div>
        <div style="float:left; width: 150px; margin-right: 20px;">
            <label for="yamlAuthorSuffix" class="yaml-label">Credentials:</label>
            <input type="text" id="yamlAuthorSuffix" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title="Author credentials/suffix (e.g., PhD, JD, CPA)">
        </div>
        <div style="float:left; width: 200px; margin-right: 20px;">
            <label for="yamlAuthorPosition" class="yaml-label">Position:</label>
            <input type="text" id="yamlAuthorPosition" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title="Author position/title (e.g., Senior Partner, Director)">
        </div>
        <div style="float:left; width: 250px; margin-right: 20px;">
            <label for="yamlAuthorOrganization" class="yaml-label">Organization:</label>
            <input type="text" id="yamlAuthorOrganization" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title="Author organization/company name">
        </div>
        <div style="float:left; width: 100%; margin-right: 20px; clear:left; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <label for="yamlAuthorPreview" class="yaml-label" style="margin:0;">Byline:</label>
            <div id="yamlAuthorOmitBylineWrap" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                <label for="yamlAuthorOmitBylinePermission" class="yaml-label" style="margin:0; font-weight:600;">Permission to omit byline:</label>
                <input type="checkbox" id="yamlAuthorOmitBylinePermission" class="yaml-checkbox-input yaml-checkbox-enhanced" style="transform: scale(1.1)" title="IMPORTANT: By selecting this, you are giving permission for user to omit your byline from this publication. Note, this does prevent user from omitting it but will cause a warning to be displayed should they attempt to do so." onchange="handleAuthorOmitBylinePermissionChange(this.checked)">
            </div>
            <input type="text" id="yamlAuthorPreview" class="yaml-input" readonly
                style="flex:1; min-width:260px; background-color: #f5f5f5; color: #666; font-style: italic;"
                data-toggle="tooltip"
                data-placement="right"

                title="Preview of how the author information will appear in the published document">
        </div>
        <div style="float:left; width: 230px; margin-right: 20px;">
            <label for="yamlDate" class="yaml-label">Date:</label>
            <input type="text" id="yamlDate" class="yaml-input" placeholder="Date"
                data-toggle="tooltip"
                data-placement="right"

                title="Publication date (YYYY-MM-DD format recommended)">
        </div>
        <!--         <div style="float:left; width:auto; margin-right: 20px; text-align:center; clear:left">
            <label for="yamlTitlePage" class="yaml-label">Title Page:</label>
            <input type="checkbox" id="yamlTitlePage" class="yaml-checkbox-input" style="transform: scale(1.5)" title="Whether to include a dedicated title page">
        </div>
 -->
        <div style="float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="yamlToc" class="yaml-label">Table of Contents:</label>
            <input type="checkbox" id="yamlToc" class="yaml-checkbox-input yaml-checkbox-enhanced master-control" style="transform: scale(1.2)"
                data-toggle="tooltip"
                data-placement="right"

                title="Include a table of contents in the document">
        </div>
        <div style="float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="yamlTocSeparate" class="yaml-label">Separate Page:</label>
            <input type="checkbox" id="yamlTocSeparate" class="yaml-checkbox-input yaml-checkbox-enhanced" style="transform: scale(1.2)"
                data-toggle="tooltip"
                data-placement="right"

                title="Put table of contents on its own page">
        </div>
        <div style="float:left; width: auto; margin-right: 20px;">
            <label for="yamlTocLevels" class="yaml-label">Levels:</label>
            <select id="yamlTocLevels" class="yaml-checkbox-input" default="3"
                data-toggle="tooltip"
                data-placement="right"

                title="Maximum heading level to include in table of contents (1=H1 only, 2=H1+H2, etc.)">
                <option value="1">1</option>
                <option value="2">2</option>
                <option value="3" selected>3</option>
                <option value="4">4</option>
                <option value="5">5</option>
                <option value="6">6</option>
            </select>
        </div>
        <div style="float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="yamlTocFloat" class="yaml-label">Floating TOC:</label>
            <input type="checkbox" id="yamlTocFloat" class="yaml-checkbox-input yaml-checkbox-enhanced" style="transform: scale(1.2)"
                data-toggle="tooltip"
                data-placement="right"

                title="Make table of contents float on the side (HTML format only)">
        </div>
        <div style="display:none; float:left; width: auto; margin-right: 20px; text-align:center; clear:left">
            <label for="yamlIndexEnabled" class="yaml-label">Index:</label>
            <input type="checkbox" id="yamlIndexEnabled" class="yaml-checkbox-input yaml-checkbox-enhanced master-control" style="transform: scale(1.2)"
                data-toggle="tooltip"
                data-placement="right"
                title="Append a document index at the end of docx and PDF output. Mark index entries in markdown with [term]{.index} or [term]{.index key=&quot;Entry, Sub-entry&quot;}">
        </div>
        <div style="display:none; float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="yamlIndexColumns" class="yaml-label">Columns:</label>
            <select id="yamlIndexColumns" class="yaml-checkbox-input"
                data-toggle="tooltip"
                data-placement="right"
                title="Number of columns in the rendered index">
                <option value="1">1</option>
                <option value="2" selected>2</option>
                <option value="3">3</option>
            </select>
        </div>
        <div style="display:none; float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="yamlIndexHeadings" class="yaml-label">A–Z Headings:</label>
            <input type="checkbox" id="yamlIndexHeadings" class="yaml-checkbox-input yaml-checkbox-enhanced" style="transform: scale(1.2)" checked
                data-toggle="tooltip"
                data-placement="right"
                title="Include letter section headings (A, B, C...) between index entries">
        </div>
        <div style="float:left; width: auto; margin-right: 20px; text-align:center; clear:left">
            <label for="yamlSectionNumbering" class="yaml-label">Section Numbering:</label>
            <input type="checkbox" id="yamlSectionNumbering" class="yaml-checkbox-input yaml-checkbox-enhanced master-control" style="transform: scale(1.2)"
                data-toggle="tooltip"
                data-placement="right"

                title="Add automatic section numbering to headings">
        </div>
        <div style="float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="sectionHdgLabel" class="yaml-label">Sec. Preface:</label>
            <input type="text" id="sectionHdgLabel" class="yaml-input" value="Section" style="width: 100px;"
                data-toggle="tooltip"
                data-placement="right"

                title="Text that appears before section numbers (e.g., 'Section', 'Article', 'Chapter', 'Appendix', etc.) NOTE: Word has its own numbering system you can set within Word, so this cannot be used for Word documents.">
        </div>
        <!--         <div style="float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="sectionHdgSep" class="yaml-label">Separator:</label>
            <select id="sectionHdgSep" class="yaml-input" style="width: 80px;" 
                data-toggle="tooltip" 
                data-placement="right" 
                
                title="Separator between preface and section number">
                <option value=":">:</option>
                <option value=":_">:_</option>
                <option value="--">--</option>
                <option value="_--_">_--_</option>
            </select>
        </div>
 -->
        <div style=" float:left; width: 60px; margin-right: 20px; text-align:center">
            <label for="sectionHdgSep" class="yaml-label">Separator:</label>
            <input type="text" id="sectionHdgSep" class="yaml-input"
                data-toggle="tooltip"
                data-placement="right"

                title='Separator between preface and section number. A backslash followed by an underscore ("\_") represents a space character. Two hyphens ("--") represent an em-dash. Example separators include  ":\_", "\_--\_", "--", etc. NOTE: Word has its own numbering/heading system you can set within Word, so this cannot be used for Word documents.' value="\_--\_">
        </div>

        <div style="float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="sectionHdgSize" class="yaml-label">Preface Size:</label>
            <select id="sectionHdgSize" class="yaml-input" style="width: 100px;"
                data-toggle="tooltip"
                data-placement="right"

                title="Size of the section preface text. NOTE: Word has its own numbering/heading system you can set within Word, so this cannot be used for Word documents.">
                <option value="tiny">tiny</option>
                <option value="smaller">smaller</option>
                <option value="small">small</option>
                <option value="normal" selected>normal</option>
                <option value="large">large</option>
                <option value="larger">larger</option>
                <option value="huge">huge</option>
            </select>
        </div>
        <div style="float:left; width: auto; margin-right: 20px; text-align:center">
            <label for="sectionHdgStyle" class="yaml-label">Preface Style:</label>
            <select id="sectionHdgStyle" class="yaml-input" style="width: 100px;"
                data-toggle="tooltip"
                data-placement="right"

                title="Style of the section preface text. NOTE: Word has its own numbering/heading system you can set within Word, so this cannot be used for Word documents.">
                <option value="plain">plain</option>
                <option value="normal" selected>normal</option>
                <option value="italic">italic</option>
                <option value="bold">bold</option>
                <option value="oblique">oblique</option>
                <option value="bold-oblique">bold-oblique</option>
                <option value="bold-italic">bold-italic</option>
            </select>
        </div>
    </div>

    <!-- <div style="clear: both;"></div> Clear the float -->

    <!-- Working animation and error messages - separate container for proper CSS control -->
    <div id="conversion-status-anchor" style="margin-top: 10px;">
        <div style="display: flex; align-items: center; justify-content: flex-end; gap: 10px;">
            <div id="working_text"></div>
            <div id="working_animation" class="working-animation"><img src="<?php echo $url_path_kit_images ?>processing.gif" width="35px"></div>
        </div>
        <span id="publish_pubGenErrMsg" class="error" style="text-align: right; display: block; margin-top: 5px;"></span>
    </div>

    <!-- Template Validation Error Display (Author Mode Only) -->
    <div id="validationErrorSection" style="display: none; margin-top: 20px;">
        <div class="alert alert-danger" style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 20px; border-radius: 8px; margin: 15px 0;">
            <h4 id="validationErrorTitle" style="color: #721c24; margin-bottom: 15px;">⚠️ Template Issue Detected</h4>
            <p id="validationErrorDescription" style="color: #721c24; margin-bottom: 15px;">
                The selected template has issues that must be resolved before documents can be generated.
            </p>
            <div id="validationErrorContent" style="margin-bottom: 20px;">
                <!-- Error details populated by JavaScript -->
            </div>
            <div style="text-align: center; border-top: 1px solid #f5c6cb; padding-top: 15px;">
                <button id="fixTemplateErrorsButton" onclick="
                    console.log('🔧 Fix Errors Button clicked!'); 
                    console.log('🔍 Current validation error context:', window.currentValidationError);
                    console.log('🔍 Function availability:', typeof fixTemplateErrors, typeof window.fixTemplateErrors); 
                    
                    try { 
                        if (typeof fixTemplateErrors === 'function') { 
                            console.log('✅ About to call fixTemplateErrors...'); 
                            fixTemplateErrors(); 
                            console.log('✅ fixTemplateErrors() call completed');
                        } else { 
                            console.error('❌ fixTemplateErrors function not found!');
                            alert('fixTemplateErrors function not found! Check console for details.'); 
                        } 
                    } catch(e) { 
                        console.error('❌ Error calling fixTemplateErrors:', e); 
                        alert('Error calling fixTemplateErrors: ' + e.message + '\nCheck console for details.'); 
                    }
                " class="dialog-button"
                    style="background: #dc3545; border-color: #dc3545; color: white; padding: 8px 16px;">
                    ↩️ Return to Editor to Fix Errors
                </button>
            </div>
        </div>
    </div>

</div>
</div>
</body>

</html>