<!-- Publish.php included -->
<script>
    // Set up authorModeChanged event listener for autofill button and author fields - use a single setup approach
    function setupPublishAuthorModeListener() {
        document.addEventListener('authorModeChanged', function(event) {
            const isAuthorMode = event.detail.isAuthorMode;
            console.log(`Author mode changed to: ${isAuthorMode ? 'Author' : 'Normal'} mode - will restore appropriate selections`);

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
    const coverAssetExistenceCache = new Map();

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

    function initFormatDropdownForRow(row) {
        if (!row) return;
        const hidden = row.querySelector('.publish-format-select');
        const labelEl = row.querySelector('.format-dropdown-label');
        const items = row.querySelectorAll('.format-dropdown-menu [data-format]');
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

    function rememberCoverAssetExistence(url, exists) {
        if (!url) return;
        coverAssetExistenceCache.set(url, !!exists);
    }

    function cachedCoverAssetExists(url) {
        if (!url) return false;
        return coverAssetExistenceCache.has(url) ? coverAssetExistenceCache.get(url) : false;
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

    async function verifyCoverAsset(url) {
        if (!url) return false;
        if (coverAssetExistenceCache.has(url)) return coverAssetExistenceCache.get(url);
        let ok = false;
        const expect = expectedMimeForUrl(url);
        const isFileUtils = /file_functions\.php\?action=getFile/i.test(url);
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
                url
            });
            if (isFileUtils) {
                const alt = await fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        Range: 'bytes=0-0'
                    }
                });
                ok = !!alt?.ok && mimeMatches(alt);
                if (!ok && alt?.ok && !expect) {
                    // If server omits content-type but returned 200, accept
                    ok = true;
                }
                if (!ok) {
                    const resp = await fetch(url, {
                        method: 'HEAD',
                        credentials: 'same-origin'
                    });
                    ok = !!resp?.ok && mimeMatches(resp);
                }
            } else {
                const resp = await fetch(url, {
                    method: 'HEAD',
                    credentials: 'same-origin'
                });
                ok = !!resp?.ok && mimeMatches(resp);
                if (!ok && resp?.status === 405) {
                    const alt = await fetch(url, {
                        method: 'GET',
                        credentials: 'same-origin',
                        headers: {
                            Range: 'bytes=0-0'
                        }
                    });
                    ok = !!alt?.ok && mimeMatches(alt);
                }
            }
            logCoverDebug('verifyCoverAsset result', {
                url,
                ok,
                status: resp?.status,
                expect,
                contentType: resp?.headers?.get('content-type') || ''
            });
        } catch (_err) {
            ok = false;
        }
        rememberCoverAssetExistence(url, ok);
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

    function normalizeCoverAssetUrl(u) {
        if (!u) return '';
        try {
            const parsed = new URL(u, window.location.origin);
            const path = parsed.pathname || '';
            // Already a direct authorfiles/userfiles URL: keep it
            if (path.includes('/authorfiles/') || path.includes('/userfiles/')) {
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
            const userId = COVER_IS_AUTHOR_MODE ? (COVER_SESSION_AUTHOR_ID || '') : (COVER_SESSION_USER_ID || '');
            const base = COVER_IS_AUTHOR_MODE ? 'authorfiles' : 'userfiles';
            if (userId) {
                const rel = u.replace(/^\/+/, '');
                return `${window.location.origin}/docs_factory/${base}/${userId}/${rel}`;
            }
        }
        return toServedCoverUrl(u) || u;
    }

    async function refreshCoverAssetsFromFolder() {
        try {
            const sel = getLastPublicationSelection();
            if (!sel || !sel.publicationName) return;
            const assnId = COVER_IS_AUTHOR_MODE ? (COVER_SESSION_AUTHOR_ID || '') : (COVER_SESSION_USER_ID || '');
            if (!assnId) return;
            const relCoverPath = COVER_IS_AUTHOR_MODE ?
                `templates/${sel.publicationName}/cover/` :
                `${sel.publicationName}/cover/`;
            const fd = new FormData();
            fd.append('action', 'getFileList');
            fd.append('assn_ID', assnId);
            fd.append('pathFile', relCoverPath);
            const resp = await fetch(FILE_UTILS_URL, {
                method: 'POST',
                credentials: 'same-origin',
                body: fd
            });
            if (!resp.ok) return;
            const data = await resp.json();
            const files = Array.isArray(data.files) ? data.files : [];
            // Reset cached existence and known URLs before re-seeding from folder
            if (window.coverAssetExistenceCache && typeof coverAssetExistenceCache.clear === 'function') {
                coverAssetExistenceCache.clear();
            }
            coverBuilderState.savedSvgUrl = '';
            coverBuilderState.savedSvgPath = '';
            coverBuilderState.outputPdf = '';
            coverBuilderState.outputPdfPath = '';
            coverBuilderState.outputRasterUrl = '';
            coverBuilderState.outputRasterPngUrl = '';
            coverBuilderState.outputRasterJpgUrl = '';

            const base = `${window.location.origin}/docs_factory/${COVER_IS_AUTHOR_MODE ? 'authorfiles' : 'userfiles'}/${assnId}/${relCoverPath}`;
            let pngUrlFound = '';
            let jpgUrlFound = '';
            files.forEach((f) => {
                const name = f.name || '';
                const lower = name.toLowerCase();
                const url = base + name;
                if (lower.endsWith('.svg')) {
                    if (!coverBuilderState.savedSvgUrl) coverBuilderState.savedSvgUrl = url;
                    rememberCoverAssetExistence(url, true);
                }
                if (lower.endsWith('.png')) {
                    if (!pngUrlFound) pngUrlFound = url;
                    rememberCoverAssetExistence(url, true);
                }
                if (lower.endsWith('.pdf')) {
                    if (!coverBuilderState.outputPdf) coverBuilderState.outputPdf = url;
                    rememberCoverAssetExistence(url, true);
                }
                if (lower.endsWith('.jpg') || lower.endsWith('.jpeg')) {
                    if (!jpgUrlFound) jpgUrlFound = url;
                    rememberCoverAssetExistence(url, true);
                }
            });
            if (pngUrlFound) {
                coverBuilderState.outputRasterPngUrl = pngUrlFound;
                if (!coverBuilderState.outputRasterUrl) coverBuilderState.outputRasterUrl = pngUrlFound;
            }
            if (jpgUrlFound) {
                coverBuilderState.outputRasterJpgUrl = jpgUrlFound;
                if (!coverBuilderState.outputRasterUrl) coverBuilderState.outputRasterUrl = jpgUrlFound;
            }
            // If folder truly empty, ensure download buttons disable by leaving URLs empty
            updateCoverDownloadButtons();
        } catch (_e) {}
    }

    function getCoverDownloadSources() {
        // Prefer served URLs; fall back to file system paths only if no URL exists
        const rawSvg = coverBuilderState.savedSvgUrl || coverBuilderState.savedSvgPath || '';
        const rawPdf = coverBuilderState.outputPdf || coverBuilderState.outputPdfPath || '';

        // Collect raster candidates so PNG and JPG can coexist
        const rasterCandidates = [];
        if (coverBuilderState.outputRasterUrl) rasterCandidates.push(coverBuilderState.outputRasterUrl);
        if (coverBuilderState.outputRasterPngUrl) rasterCandidates.push(coverBuilderState.outputRasterPngUrl);
        if (coverBuilderState.outputRasterJpgUrl) rasterCandidates.push(coverBuilderState.outputRasterJpgUrl);
        if (fullYamlObjectForModal?.cover?.output_png) rasterCandidates.push(fullYamlObjectForModal.cover.output_png);
        if (fullYamlObjectForModal?.cover?.output_jpg) rasterCandidates.push(fullYamlObjectForModal.cover.output_jpg);
        if (fullYamlObjectForModal?.cover?.output_jpeg) rasterCandidates.push(fullYamlObjectForModal.cover.output_jpeg);

        logCoverDebug('getCoverDownloadSources raw', {
            rawSvg,
            rawPdf,
            rasterCandidates
        });

        const svg = rawSvg ? normalizeCoverAssetUrl(rawSvg) : '';
        const pdf = rawPdf ? normalizeCoverAssetUrl(rawPdf) : '';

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
            return coverAssetExistenceCache.has(url) ? !!coverAssetExistenceCache.get(url) : false;
        };

        const pdfExists = hasLocal(pdf);
        const svgExists = hasLocal(svg);
        const jpgExists = hasLocal(jpg);
        const pngExists = hasLocal(png);

        setCoverDownloadButtonState(document.getElementById('coverDownloadPdfBtn'), pdfExists);
        setCoverDownloadButtonState(document.getElementById('coverDownloadSvgBtn'), svgExists);
        setCoverDownloadButtonState(document.getElementById('coverDownloadJpgBtn'), jpgExists);
        setCoverDownloadButtonState(document.getElementById('coverDownloadPngBtn'), pngExists);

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
        if (!url) return;
        // Block raster downloads unless they point to a document cover and are verified present
        if ((kind === 'png' || kind === 'jpg') && !isDocCoverUrl(url)) return;
        if (!(coverAssetExistenceCache.has(url) ? coverAssetExistenceCache.get(url) : await verifyCoverAsset(url))) return;
        const defaultName = {
            pdf: 'cover.pdf',
            svg: 'cover.svg',
            jpg: 'cover.jpg',
            png: 'cover.png'
        } [kind];
        const name = (coverBuilderState.lastPreviewName || '').replace(/\.(png|jpg|jpeg|svg|pdf)$/i, '') || 'cover';
        const filename = name + '.' + kind;
        try {
            await downloadFileSecurely(url, filename || defaultName);
        } catch (err) {
            console.warn('downloadFileSecurely failed, falling back to direct download', err);
            downloadFile(url, filename || defaultName);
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

    // Global helper to build a served photo URL from a doc-local path
    if (typeof window.buildServedPhotoUrl !== 'function') {
        window.buildServedPhotoUrl = function buildServedPhotoUrl(path) {
            if (!path) return '';
            if (/^https?:/i.test(path) || path.startsWith('data:')) return path;
            const cleanPath = stripDocsFactoryPrefix(path);
            const isAuthorMode = !!(window.HOA_CONFIG?.session?.authorMode || COVER_IS_AUTHOR_MODE);
            const authorId = window.HOA_CONFIG?.session?.authorId || getAuthorID?.() || COVER_SESSION_AUTHOR_ID || '';
            const assnId = window.HOA_CONFIG?.session?.uid || COVER_SESSION_USER_ID || '';
            const userId = isAuthorMode ? authorId : assnId;
            return `${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(userId || '')}&path=${encodeURIComponent(cleanPath)}`;
        };
    }
    const COVER_COMPOSE_API = '<?php echo $url_base . $utilities_segment; ?>compose_cover.php';
    const COVER_SAVE_SVG_API = '<?php echo $url_base . $utilities_segment; ?>save_cover_svg.php';
    const COVER_DELETE_API = '<?php echo $url_base . $utilities_segment; ?>delete_cover_template.php';
    const COVER_AUTHOR_SEGMENT = '<?php echo $authorfiles_segment; ?>';
    const COVER_USER_SEGMENT = '<?php echo $userfiles_segment; ?>';
    const COVER_SESSION_AUTHOR_ID = <?php echo json_encode($_SESSION['author_id'] ?? null); ?>;
    const COVER_SESSION_USER_ID = <?php echo json_encode($_SESSION['uid'] ?? null); ?>;
    const COVER_IS_AUTHOR_MODE = <?php echo json_encode(isset($_SESSION['is_author_mode']) && $_SESSION['is_author_mode']); ?>;
    // Debug flag for cover merge logging; ties to PHP $debug (and HOA_CONFIG.debug) by default
    if (typeof window.COVER_MERGE_DEBUG === 'undefined') {
        window.COVER_MERGE_DEBUG = (window?.HOA_CONFIG?.debug === true) || <?php echo isset($debug) && $debug ? 'true' : 'false'; ?>;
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
                const stored = (localStorage.getItem('isAuthorMode') || '').toLowerCase() === 'true';
                return stored || fallbackBool;
            };
        }
    }
    ensureIsAuthorModeFunction();

    function addFormChangeListeners() {
        const formFields = [
            'yamlTitle', 'yamlSubtitle', 'yamlDescription', 'yamlAuthor', 'yamlAuthorPrefix', 'yamlAuthorSuffix',
            'yamlAuthorPosition', 'yamlAuthorOrganization', 'yamlDate',
            'yamlTitlePage', 'yamlToc', 'yamlTocSeparate', 'yamlTocLevels',
            'yamlTocFloat', 'yamlSectionNumbering', 'sectionHdgLabel',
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

            // Determine which YAML to load: from the RMD file or a separate _YAML.yaml file.
            const isRmd = isMarkdownFile(specificSelectedFileRelativePath);
            const fileDetails = getFileDetails(specificSelectedFileRelativePath);
            const rmdBaseName = fileDetails.baseName.replace(/\.(rmd|md)$/, '');
            const yamlFileName = `${publicationName}_YAML.yaml`;
            const yamlPathToFetch = `${publicationName}/${yamlFileName}`;

            yamlFormContainer.dataset.currentPubName = publicationName;
            yamlFormContainer.dataset.currentYamlFile = yamlPathToFetch;
            yamlDataSourceInfo = isRmd ? `RMD front matter for ${publicationName}` : `shared _YAML.yaml for ${publicationName}`;

            // Fetch YAML data from server (which creates it from template if it doesn't exist)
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

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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

            const toc = getYamlValue(parsedYaml, selectedFormatKey, 'toc', false);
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
        sessionStorage.setItem(storageKey, JSON.stringify(selectionData));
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
            const stored = sessionStorage.getItem(storageKey);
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
        sessionStorage.removeItem('selectedPublication_normal');
        sessionStorage.removeItem('selectedPublication_author');
        console.log('Cleared publication selections for both modes');
    }

    // Function to update autofill button and author fields visibility based on author mode
    function updateAuthorModeVisibility() {
        // Use the same logic as generate.php for consistency
        const bodyIsAuthorMode = document.body.classList.contains('author-mode');
        const bodyIsNormalMode = document.body.classList.contains('normal-mode');
        const localStorageAuthorMode = localStorage.getItem('isAuthorMode') === 'true';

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
                isAuthor = localStorage.getItem('isAuthorMode') === 'true';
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
                        const refreshResponse = await fetch('<?php echo $url_base; ?>refresh_author_session.php');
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

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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

    async function loadSelectedTestProfile() {
        const testProfileSelect = document.getElementById('testProfileSelect');

        if (!testProfileSelect || !testProfileSelect.value) {
            return;
        }

        const selectedProfile = testProfileSelect.value;

        try {
            const assn_ID = fields.assn_ID.value;
            const formData = new FormData();
            formData.append('action', 'loadProfile');
            formData.append('assn_ID', assn_ID);
            formData.append('filename', selectedProfile);

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            if (!response.ok) {
                throw new Error(`Failed to load profile: ${response.status}`);
            }

            const result = await response.json();

            if (result.success && result.profileData) {
                // Update global fields object directly (same as main profile form)
                const profileData = result.profileData;

                Object.keys(profileData).forEach(key => {
                    if (fields[key] && typeof fields[key] === 'object') {
                        if (fields[key].type === 'checkbox') {
                            if (fields[key].options) {
                                for (const option in fields[key].options) {
                                    fields[key].options[option] = profileData[key] && profileData[key][option] === true;
                                }
                            } else {
                                fields[key].value = profileData[key] === true;
                            }
                        } else {
                            fields[key].value = profileData[key] || '';
                        }
                    }
                });

                // Update the global test profile state using profiler_form.php function
                if (typeof setCurrentTestProfile === 'function') {
                    setCurrentTestProfile(selectedProfile, false);
                    console.log(`Successfully loaded and set current test profile: ${selectedProfile}`);
                } else {
                    console.log(`Successfully loaded test profile: ${selectedProfile} (setCurrentTestProfile not available)`);
                }
            } else {
                throw new Error(result.message || 'Failed to load profile data');
            }
        } catch (error) {
            console.error('Error loading test profile:', error);
            alert(`Failed to load profile "${selectedProfile}": ${error.message}`);

            // Reset dropdown to empty selection on error
            testProfileSelect.value = '';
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

                            // Restore saved format preferences for all templates
                            await restoreFormatPreferences(assn_ID);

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
            const localStorageAuthorMode = localStorage.getItem('isAuthorMode') === 'true';

            // Use body class as the source of truth (it's controlled by the main toggle)
            const isAuthorMode = bodyIsAuthorMode;

            // Use the appropriate color based on actual mode
            const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';

            // Get publication metadata from the same source as generate.php
            const publicationsResponse = await fetch('<?php echo $url_base; ?>pages/publications.php?primaryColor=' + encodeURIComponent(primaryColor) + '&isAuthorMode=' + isAuthorMode);
            const publicationsHTML = await publicationsResponse.text();

            // Create a temporary DOM element to parse the publications HTML
            const tempDiv = document.createElement('div');
            tempDiv.innerHTML = publicationsHTML;

            // Extract publication metadata from the .pub-container elements
            const publicationMetadata = {};
            const pubContainers = tempDiv.querySelectorAll('.pub-container');

            pubContainers.forEach(container => {
                const pubId = container.dataset.pubId;
                const pubTitle = container.dataset.pubTitle;
                const generatedDocFolderBase = container.dataset.generatedDocFolderBase;

                publicationMetadata[generatedDocFolderBase] = {
                    id: pubId,
                    title: pubTitle,
                    subtitle: container.dataset.pubSubtitle || '',
                    author: container.dataset.pubAuthor || '',
                    position: container.dataset.position || '',
                    organization: container.dataset.organization || ''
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
                item.name.search("<?php echo $customYAMLfileEnding ?>") === -1 &&
                !item.name.toLowerCase().startsWith('untitled')
            );
            publications.sort((a, b) => a.name.localeCompare(b.name));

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

                let publicationCellHTML = `<b>${displayName}</b>`;
                let defaultMdFile = '';
                const pubDirResult = await getFileList(assn_ID, pubName);

                // Check validation status for this template
                let isValidated = false;
                let validationBadge = '';
                let rowBackgroundColor = '';
                let mdFiles = [];
                let pubDirContents = null; // Declare in broader scope

                if (pubDirResult && !pubDirResult.error) {
                    pubDirContents = pubDirResult.files; // Assign here
                    mdFiles = pubDirContents.filter(file =>
                        file.type === 'file' &&
                        file.name.toLowerCase().endsWith('.md') &&
                        !file.name.toLowerCase().endsWith('.rmd') &&
                        !file.name.toLowerCase().startsWith('temp_') &&
                        !file.name.toLowerCase().startsWith('customized_') &&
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

                    if (mdFiles.length > 0) {
                        defaultMdFile = pubName + "/" + mdFiles[0].name;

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
                        if (index === 0) defaultMdFile = filePath;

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

                // Create action buttons for this template
                const templateId = pubName.replace(/[^a-zA-Z0-9]/g, '_');
                const rootMdFile = pubName.replace(/_/g, ' ') + '.md';

                const actionButtonsHTML = `
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <button class="dialog-button" style="padding: 8px; font-size: 13px; width: 100%; box-sizing: border-box; margin: 0; border: 1px solid transparent;" 
                                onclick="openPublicationInfoModal('${pubName}', '${rootMdFile}')" 
                                id="pubInfo_${templateId}">
                            📝 Enter Publication Info
                        </button>
                        <div style="border: 1px solid #ddd; border-radius: 6px; padding: 8px; background-color: #f8f9fa; width: 100%; box-sizing: border-box; margin: 0;">
                            <div class="dropdown" style="width: 100%; margin: 0 0 8px 0;">
                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle format-dropdown-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false" style="width:100%; text-align:left; display:flex; align-items:center; justify-content:space-between;">
                                    <span class="format-dropdown-label">Select format</span>
                                </button>
                                <div class="dropdown-menu format-dropdown-menu" style="width:100%;">
                                    ${publishFormats.map(format => {
                                        const tip = (format.tooltip || format.text || '').replace(/"/g, '&quot;');
                                        return `<a class="dropdown-item" href="javascript:void(0);" data-format="${format.value}" data-toggle="tooltip" data-placement="auto" data-boundary="window" data-original-title="${tip}" title="${tip}">${format.text}</a>`;
                                    }).join('')}
                                </div>
                            </div>
                            <input type="hidden" class="publish-format-select" value="${publishFormats[0]?.value || 'html'}" />
                            <button class="dialog-button button-default" style="padding: 8px; font-size: 13px; width: 100%; box-sizing: border-box; margin: 0 0 8px 0; display: block;" 
                                    onclick="testPublishTemplate('${pubName}', '${rootMdFile}').catch(e => console.error('Error in testPublishTemplate:', e));" 
                                    id="testPublish_${templateId}">
                                <span class="author-mode-text">🧪 Test Publish</span>
                                <span class="normal-mode-text">📄 Publish</span>
                            </button>
                            <div style="display: flex; gap: 8px; width: 100%;">
                                <button class="dialog-button" style="padding: 4px; font-size: 12px; box-sizing: border-box; flex: 1; margin: 0;" 
                                        onclick="previewTemplate('${pubName}', '${rootMdFile}')" 
                                        id="preview_${templateId}">
                                    👁️ Preview
                                </button>
                                <button class="dialog-button" style="padding: 4px; font-size: 12px; box-sizing: border-box; flex: 1; margin: 0;" 
                                        onclick="downloadTemplate('${pubName}', '${rootMdFile}')" 
                                        id="download_${templateId}">
                                    <i class="fas fa-file-arrow-down" style="font-size: 14px;"></i> Download
                                </button>
                            </div>
                        </div>
                        <button class="dialog-button button-default author-mode-text" style="padding: 8px; font-size: 13px; width: 100%; background: #28a745; color: white; box-sizing: border-box; margin: 0; border: 1px solid transparent;" 
                                onclick="packageAndPublishTemplate('${pubName}', '${rootMdFile}')" 
                                id="package_${templateId}" disabled
                                data-toggle="tooltip"
                                data-placement="bottom"
                                data-original-title="Once you have successfully Test Published for both the HTML and PDF formats, this button will be enabled">
                            📦 Package & Publish
                        </button>
                    </div>
                `;

                tableHTML += `<tr data-pub-name="${pubName}" 
                    data-pub-title="${publicationTitle}"
                    data-pub-subtitle="${publicationSubtitle}" 
                    data-pub-author="${publicationAuthor}"
                    data-selected-md-file="${rootMdFile}" 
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
            console.log('🔍 DEBUG: Full yamlOutputObject:', JSON.stringify(yamlOutputObject, null, 2));
            const yamlStringToSend = "---\n" + jsyaml.dump(yamlOutputObject, {
                indent: 2,
                lineWidth: -1,
                sortKeys: false,
                skipInvalid: true,
                noRefs: true
            }) + "\n---";
            console.log('🔍 DEBUG: First 1000 chars of YAML:', yamlStringToSend.substring(0, 1000));

            // Save the string to the _YAML.yaml file
            const saveFormData = new FormData();
            saveFormData.append('action', 'saveYamlString');
            saveFormData.append('assn_ID', assn_ID);
            saveFormData.append('yamlFileRelativePath', activeYamlFileForProps);
            saveFormData.append('yamlContentString', yamlStringToSend);

            const updateResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

    async function ensureYamlExists(assn_ID, publicationName) {
        const yamlPathToFetch = `${publicationName}/${publicationName}_YAML.yaml`;

        // Check if the YAML file exists and create it if it doesn't
        const formData = new FormData();
        formData.append('assn_ID', assn_ID);
        formData.append('action', 'getYamlData');
        formData.append('yamlFileRelativePath', yamlPathToFetch);

        // Pass metadata for template creation
        const currentRow = document.querySelector(`#publish_publications_table tbody tr[data-pub-name="${publicationName}"]`);
        formData.append('publicationTitle', currentRow?.dataset.pubTitle || publicationName);
        formData.append('publicationSubtitle', currentRow?.dataset.pubSubtitle || '');
        formData.append('publicationAuthor', currentRow?.dataset.pubAuthor || '');

        try {
            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });
            const result = await response.json();
            return result.success;
        } catch (error) {
            console.error("Error ensuring YAML file exists:", error);
            return false;
        }
    }

    // getSelectedPublication() function removed - template row approach doesn't use radio button selection

    // Prepare file for conversion
    async function prepareFileForConversion(pub, propsContainer, assn_ID) {
        const fileDetails = getFileDetails(pub.markdownFile);
        const publicationName = fileDetails.dirName;

        // Always use the shared YAML file for consistency
        const sharedYamlFileForMdSource = `${publicationName}/${publicationName}_YAML.yaml`;
        const generatedRmdOutputPath = `${fileDetails.dirName}/${fileDetails.baseName}${PUBLISH_CONFIG.temp_suffixes.generated}`;

        // Call the shared utility to prepare the file
        const prepareMdFormData = new FormData();
        prepareMdFormData.append('action', 'prepareRmdFile');
        prepareMdFormData.append('assn_ID', assn_ID);
        prepareMdFormData.append('markdownFileRelativePath', pub.markdownFile);
        prepareMdFormData.append('yamlFileRelativePath', sharedYamlFileForMdSource);
        prepareMdFormData.append('outputRmdFileRelativePath', generatedRmdOutputPath);

        const prepareMdResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
            method: 'POST',
            body: prepareMdFormData
        });
        const prepareMdResult = await prepareMdResponse.json();

        if (!prepareMdResult.success || !prepareMdResult.rmdPathForConversion) {
            throw new Error(prepareMdResult.message || `Failed to prepare .Rmd file from ${pub.markdownFile}.`);
        }
        return prepareMdResult.rmdPathForConversion;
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

                const createResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

            const copyResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

    async function convertFile(rmdPath, format, assn_ID) {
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
        const bodyIsAuthorMode = document.body.classList.contains('author-mode');
        const bodyIsNormalMode = document.body.classList.contains('normal-mode');
        const isAuthorMode = bodyIsAuthorMode && !bodyIsNormalMode;
        const fileOperationID = isAuthorMode ? getAuthorID() : assn_ID;

        // File operation mode determined: ${isAuthorMode ? 'Author' : 'Normal'}

        // Verify file exists before attempting conversion
        try {
            // Check if the file exists first
            const checkFormData = new FormData();
            checkFormData.append('action', 'checkFileExists');
            checkFormData.append('assn_ID', fileOperationID);
            checkFormData.append('filePathRelative', rmdPath);

            const checkResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

            // Add Author mode information for proper path resolution
            convertFormData.append('isAuthorMode', isAuthorMode ? 'true' : 'false');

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

                    const convertResponse = await fetch("<?php echo $convert_util ?>", {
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
                const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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

    async function convertSinglePublication(assn_ID, markdownFile, format, errMsgEl, templateName = null) {
        console.log(`🚀 convertSinglePublication ENTRY: ${markdownFile}, format: ${format}, templateName: ${templateName || 'undefined'}`);
        const fileDetails = getFileDetails(markdownFile);
        const publicationName = fileDetails.dirName;
        try {
            console.log(`🔧 ensureYamlExists starting for ${publicationName}`);
            // Ensure YAML file exists and is fully written
            await ensureYamlExists(assn_ID, publicationName);
            console.log(`✅ ensureYamlExists completed for ${publicationName}`);
            const propsContainer = document.getElementById('yamlEditorControlsContainer');
            let rmdPathForConversion = null;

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
                format
            };
            console.log(`🔧 prepareFileForConversion starting with:`, pub);
            try {
                rmdPathForConversion = await prepareFileForConversion(pub, propsContainer, assn_ID);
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
                const convertResult = await convertFile(rmdPathForConversion, format, assn_ID);
                console.log(`🎯 convertFile RESULT:`, convertResult);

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
                        errMsgEl.innerHTML = `<span class="success">&#9989; Successfully converted ${markdownFile.substring(markdownFile.indexOf("/")+1)} to ${formatDisplayName}. Your document is ready for download.</span>`;
                    }

                    // After success message displays for 3 seconds, scroll to preview
                    setTimeout(() => {
                        console.log('🔍 Starting delayed scroll to preview...');

                        const formatType = format.toLowerCase();
                        let targetContainer = null;

                        // Try format-specific preview containers first (author mode embedded previews)
                        if (formatType === 'html') {
                            targetContainer = document.getElementById('html-preview-container');
                            console.log('🔍 HTML embedded preview container found:', !!targetContainer);
                        } else if (formatType === 'pdf') {
                            targetContainer = document.getElementById('pdf-preview-container');
                            console.log('🔍 PDF embedded preview container found:', !!targetContainer);
                        }

                        // If no format-specific container found, use the unified Preview/Download table
                        // This works for both normal mode (always) and author mode (fallback)
                        if (!targetContainer) {
                            targetContainer = document.getElementById('unified-preview-download-table');
                            console.log('🔍 Using unified Preview/Download table:', !!targetContainer);
                        }

                        if (targetContainer) {
                            console.log('🔍 Container display style:', targetContainer.style.display);
                            if (targetContainer.style.display !== 'none') {
                                console.log('✅ Scrolling to preview area...');
                                targetContainer.scrollIntoView({
                                    behavior: 'smooth',
                                    block: 'start'
                                });
                            } else {
                                console.log('ℹ️ Container is hidden, skipping scroll');
                            }
                        } else {
                            console.log('⚠️ No preview container found - this should not happen');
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

                        errMsgEl.innerHTML = `<details><summary>${errorMessage}</summary><pre>${debugOutput}</pre></details>`;
                    } else {
                        // Normal mode: Show simplified error message
                        errMsgEl.innerHTML = `<b>❌ ${errorMessage}</b><br>Please try again or contact support if the problem persists.<br>`;
                    }

                    return {
                        success: false,
                        outputFile: null
                    };
                }
            } catch (convertError) {
                const displayName = templateName || (selectedPublication ? selectedPublication.name : markdownFile);
                console.error(`Error converting ${displayName}:`, convertError);
                errMsgEl.innerHTML += `<b>Error publishing ${displayName}:</b> ${convertError.message}<br>`;
            }
        } catch (error) {
            console.error(`Error converting ${markdownFile}:`, error);
            if (errMsgEl) {
                const displayName = templateName || markdownFile;
                errMsgEl.innerHTML += `<b>Error converting ${displayName}: ${error.message}</b><br>`;
            }
            return {
                success: false,
                message: error.message
            };
        }
    }

    // Main publishing function
    async function pubDoc(templateName = null, rootMdFile = null, selectedFormat = null, preProcessedContent = null) {
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        const assn_ID = fields.assn_ID.value;
        const propsContainer = document.getElementById('yamlEditorControlsContainer');

        try {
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
                return;
            }

            // Step 2.5: Enhanced Author Mode Integration with genDoc2()
            const currentMode = getCurrentModeForStorage();
            console.log(`🚀 PUBDOC: Current mode check: ${currentMode}, isTemplateSpecificCall: ${isTemplateSpecificCall}`);
            if (currentMode === 'author') {
                console.log("🎭 Author Mode Test Publish: Using enhanced genDoc2() pipeline");

                // Footer system removed - using integrated table row instead

                // Get selected test profile from dropdown
                const selectedProfile = getSelectedTestProfile();
                if (!selectedProfile) {
                    if (errMsgEl) errMsgEl.innerHTML = "⚠️ Please select a test profile for template testing.";
                    return;
                }

                // Extract association ID from selected test profile filename for template processing
                // e.g., "Profile_940437614505CPLAKE.json" -> "940437614505CPLAKE"
                const testProfileAssociationID = extractAssociationIdFromProfileFilename(selectedProfile.filename);
                if (!testProfileAssociationID) {
                    if (errMsgEl) errMsgEl.innerHTML = "⚠️ Invalid test profile selected. Please select a valid test profile.";
                    return;
                }

                console.log(`📋 Using test profile for validation: ${selectedProfile.filename || 'Selected Profile'}`);
                console.log(`🆔 Extracted association ID for template processing: ${testProfileAssociationID}`);

                try {
                    // Load template content (or use pre-processed content from validation)
                    let templateContent;
                    if (preProcessedContent) {
                        console.log(`✅ Using pre-processed content from validation (${preProcessedContent.length} chars) - skipping reload`);
                        templateContent = preProcessedContent;
                    } else {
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
                    const genResult = await genDoc2(templateFolderPath, templateContent, null, {
                        isAuthorMode: true,
                        selectedProfile: selectedProfile,
                        validationMode: true // Always do validation first
                    });

                    if (!genResult.success && genResult.errorType === 'TEMPLATE_VALIDATION_FAILED') {
                        // For template-specific calls, don't show validation error in main error area
                        if (!templateName) {
                            // Template has errors - show detailed error information
                            errMsgEl.innerHTML = `
                                <div class="alert alert-warning" style="background-color: #fff3cd; border: 1px solid #ffeaa7; padding: 15px; border-radius: 4px; margin: 10px 0;">
                                    <strong>⚠️ Template Validation Failed</strong><br>
                                ${genResult.message}<br>
                                <div style="margin: 10px 0;">
                                    <strong>Errors Found:</strong>
                                    <ul style="margin: 5px 0; padding-left: 20px;">
                                        ${genResult.includeErrors?.map(err => `<li><strong>Include Error:</strong> ${err.filePath} - ${err.error}</li>`).join('') || ''}
                                        ${genResult.expressionErrors?.map(err => `<li><strong>Expression Error:</strong> ${err.error}</li>`).join('') || ''}
                                    </ul>
                                </div>
                                    <button onclick="switchToEditTabForDebugging('${selectedPublication.markdownFile}')" 
                                            class="btn btn-sm btn-outline-primary" style="margin-top: 10px; padding: 5px 15px; border: 1px solid #007bff; color: #007bff; background: white; border-radius: 3px; cursor: pointer;">
                                        🔧 Open in Test & Debug
                                    </button>
                                </div>
                            `;
                        }
                        return;
                    }

                    if (genResult.success) {
                        // Template validation passed
                        console.log("✅ Template validation passed, proceeding with conversion");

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
                        console.log("🚀 Using unified convertProcessedTemplate pipeline for both Test & Debug and Test Publish");

                        const convertResult = await convertProcessedTemplate(genResult.processedContent, selectedPublication, testProfileAssociationID, errMsgEl);

                        if (convertResult.success) {
                            console.log("🎉 Template conversion successful - proceeding with preview setup");
                            await addDocumentPreviewForAuthorMode(convertResult, selectedPublication, errMsgEl, isTemplateSpecificCall);

                            if (!isTemplateSpecificCall) {
                                // Test & Debug: Package button available in template row
                                console.log('✅ Test & Debug completed - Package & Publish button available in template row');
                            } else {
                                // Test Publish: Just show success message
                                console.log("✅ Test Publish completed successfully");
                            }
                        } else {
                            console.error("❌ Document conversion failed:", convertResult);
                        }
                        return; // Both Test & Debug and Test Publish exit here with processed content
                    }

                } catch (templateError) {
                    console.error("Error in author mode template processing:", templateError);

                    errMsgEl.innerHTML = `
                        <div class="alert alert-danger" style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 4px; margin: 10px 0;">
                            <strong>❌ Template Processing Error</strong><br>
                            ${templateError.message}
                        </div>
                    `;

                    // Note: No immediate scroll on error - user can see error message in place

                    return;
                }
            }

            // Step 3: Normal Mode - Process the single publication using existing workflow
            errMsgEl.innerHTML = ""; // Clear previous messages
            console.log(`🚀 PUBDOC STEP 3: Processing publication: ${selectedPublication.name}`);
            console.log(`🚀 PUBDOC STEP 3: Is template-specific call: ${isTemplateSpecificCall}`);

            try {
                const result = await convertSinglePublication(
                    assn_ID,
                    selectedPublication.markdownFile,
                    selectedPublication.format,
                    errMsgEl,
                    templateName
                );

                if (!result.success) {
                    errMsgEl.innerHTML += `<b>Error publishing ${selectedPublication.name}:</b> ${result.message}<br>`;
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
                        await addDocumentPreviewForAuthorMode(result, selectedPublication, errMsgEl, isTemplateSpecificCall);

                    } else {
                        // Normal mode: Create embedded preview containers same as author mode
                        console.log("Publish successful - creating preview/download interface for normal mode");

                        // 🎯 UX ENHANCEMENT: Normal mode now gets same embedded preview containers as author mode
                        // This provides consistent preview experience for all users
                        await addDocumentPreviewForAuthorMode(result, selectedPublication, errMsgEl, isTemplateSpecificCall);
                    }
                }
            } catch (convError) {
                console.error(`Error converting ${selectedPublication.name}:`, convError);
                errMsgEl.innerHTML += `<b>Error publishing ${selectedPublication.name}:</b> ${convError.message}<br>`;
            }

        } catch (error) {
            console.error("Error in pubDoc:", error);
            if (errMsgEl) {
                errMsgEl.innerHTML += `<b>Publishing failed: ${error.message}</b><br>`;
            }
        }
    } // End of pubDoc function

    /**
     * Template Validation Tracking System
     * Tracks which templates have been validated and manages Package & Publish tab state
     */

    // Initialize validation tracking on page load
    window.validatedTemplates = new Map();
    window.currentTemplateBeingEdited = null;

    // Load validation state from localStorage on page load
    function initializeValidationTracking() {
        console.log('🔄 initializeValidationTracking() called');

        try {
            const stored = localStorage.getItem('hoakit_validated_templates');
            console.log('STORAGE DEBUG: Raw localStorage value:', stored ? `"${stored.substring(0, 100)}..."` : 'null');

            if (stored) {
                const data = JSON.parse(stored);
                window.validatedTemplates = new Map(Object.entries(data));
                console.log('STORAGE DEBUG: Created Map with size:', window.validatedTemplates.size);
                console.log('PERSISTENCE RESTORED: Loaded validation tracking state:', {
                    mapSize: window.validatedTemplates.size,
                    entries: Object.fromEntries(window.validatedTemplates)
                });
            } else {
                console.log('STORAGE DEBUG: No localStorage data found - creating empty Map');
                console.log('PERSISTENCE FAILED: No validation tracking data found in localStorage');
                window.validatedTemplates = new Map();
            }
        } catch (error) {
            console.warn('PERSISTENCE ERROR: Error loading validation tracking state:', error);
            window.validatedTemplates = new Map();
        }

        console.log('✅ initializeValidationTracking() completed, Map size:', window.validatedTemplates?.size || 'undefined');
    }

    // Save validation state to localStorage
    function saveValidationTracking() {
        try {
            const data = Object.fromEntries(window.validatedTemplates);
            localStorage.setItem('hoakit_validated_templates', JSON.stringify(data));
            console.log('💾 Saved validation tracking state:', data);
        } catch (error) {
            console.warn('Error saving validation tracking state:', error);
        }
    }

    // Mark a template as validated
    async function markTemplateAsValidated(templatePath, includedFiles = []) {
        if (!templatePath) return;

        // 🔧 CRITICAL PATH NORMALIZATION: Always remove 'templates/' prefix before storing
        // This ensures consistent path format regardless of where this function is called from
        let normalizedPath = templatePath;
        if (templatePath.startsWith('templates/')) {
            normalizedPath = templatePath.substring('templates/'.length);
            console.log(`🔧 Normalized validation path: ${templatePath} → ${normalizedPath}`);
        }

        window.validatedTemplates.set(normalizedPath, {
            validated: true,
            errorCount: 0,
            timestamp: Date.now(),
            validatedBy: 'test-publish'
        });

        // Also mark all included files as validated
        if (includedFiles && includedFiles.length > 0) {
            console.log(`✅ Marking ${includedFiles.length} included files as validated`);
            for (const includedFile of includedFiles) {
                let normalizedIncludedPath = includedFile;
                if (includedFile.startsWith('templates/')) {
                    normalizedIncludedPath = includedFile.substring('templates/'.length);
                }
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

        // 🔧 CRITICAL PATH NORMALIZATION: Always remove 'templates/' prefix before storing
        let normalizedPath = templatePath;
        if (templatePath.startsWith('templates/')) {
            normalizedPath = templatePath.substring('templates/'.length);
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

        if (!window.validatedTemplates) {
            return false;
        }

        // 🔧 PATH NORMALIZATION FIX: Try both with and without 'templates/' prefix
        const normalizedPath = templatePath.startsWith('templates/') ?
            templatePath.substring('templates/'.length) : templatePath;
        const prefixedPath = templatePath.startsWith('templates/') ?
            templatePath : 'templates/' + templatePath;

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

            // Check file modification time via server (async - fire and forget for cache cleanup)
            checkFileModificationTime(templatePath, validation.timestamp)
                .then(isModified => {
                    if (isModified) {
                        console.log(`🚨 CACHE INVALIDATION: Template modified since validation, clearing cache entry`);
                        // Remove from cache - all possible path formats
                        window.validatedTemplates.delete(templatePath);
                        window.validatedTemplates.delete(normalizedPath);
                        window.validatedTemplates.delete(prefixedPath);
                        // Save updated cache
                        saveValidationTracking();
                        console.log(`🔄 CACHE CLEARED: Template will be re-validated on next check`);
                    } else {
                        console.log(`✅ CACHE VALID: Template has not been modified since validation`);
                    }
                })
                .catch(error => {
                    console.log(`⚠️ CACHE CHECK ERROR: Could not check file modification time, invalidating cache to be safe:`, error);
                    // On error, invalidate cache to be safe
                    window.validatedTemplates.delete(templatePath);
                    window.validatedTemplates.delete(normalizedPath);
                    window.validatedTemplates.delete(prefixedPath);
                    saveValidationTracking();
                });

            // For immediate response, we'll trust the cache for this call
            // but the async check above will clean it up if the file was modified
        }

        const isValid = validation && validation.validated === true;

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
            const response = await fetch('/docs_factory/utilities/file_functions.php', {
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

        // 🔧 ROBUST PATH MATCHING: Try multiple path variations to ensure we find the validation key
        let normalizedPath = templatePath;
        if (templatePath.startsWith('templates/')) {
            normalizedPath = templatePath.substring('templates/'.length);
            console.log(`🔧 Normalized invalidation path: ${templatePath} → ${normalizedPath}`);
        }

        // 🎯 PATH VARIATIONS: Try multiple formats to match how validation might have been stored
        const pathVariations = [
            normalizedPath, // Standard normalized format: "1_Directors_Handbook/Directors Handbook.md"
            templatePath, // Original format (might include templates/)
            `templates/${normalizedPath}` // Prefixed format: "templates/1_Directors_Handbook/Directors Handbook.md"
        ];

        let foundKey = null;
        let deletedCount = 0;

        // Try each path variation to find and delete validation entries
        for (const pathVar of pathVariations) {
            if (window.validatedTemplates.has(pathVar)) {
                window.validatedTemplates.delete(pathVar);
                foundKey = pathVar;
                deletedCount++;
                console.log(`✅ Found and deleted validation key: ${pathVar}`);
            }
        }

        if (deletedCount > 0) {
            saveValidationTracking();
            updatePackagePublishTabState();

            // Use targeted refresh for better performance
            await refreshSpecificTemplateValidation(normalizedPath);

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

        // In the new template row approach, get the selected file from row data
        const selectedMdFile = templateRow.dataset.selectedMdFile;
        const files = [];
        if (selectedMdFile) {
            // Extract just the filename from the path  
            const fileName = selectedMdFile.split('/').pop();
            files.push({
                name: fileName
            });
        }

        return files;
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
        console.log('📍 PERSISTENCE DEBUG: Page fully reloaded, checking localStorage...');
        initializeValidationTracking();
        updatePackagePublishTabState();
        console.log('✅ DOMContentLoaded validation tracking initialization complete');
        console.log('📍 PERSISTENCE DEBUG: localStorage restoration complete after page reload');
    });

    /**
     * Template Validation Functions for Test Publish
     * Validates templates before conversion to prevent invalid documents
     */

    // Validate the selected template before conversion
    async function validateSelectedTemplate(selectedTemplate) {
        Logger.debug('🔍 Starting Test Publish template validation...', selectedTemplate);
        Logger.debug('🔍 DEBUG: validateSelectedTemplate() ENTRY POINT - function called!');

        // 🚀 SIMPLE CACHE BYPASS: If bypassCache is true, clear validation cache first
        if (selectedTemplate.bypassCache) {
            Logger.debug('🚀 BYPASSING CACHE: Clearing validation cache for Test Publish (always validate)');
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

        try {
            // Get selected test profile for validation context
            const selectedProfile = getSelectedTestProfile();
            if (!selectedProfile) {
                return {
                    isValid: false,
                    error: "No test profile selected for validation. Please select a test profile.",
                    errorType: 'no-profile'
                };
            }

            console.log('👤 Using test profile for validation:', selectedProfile.displayName || selectedProfile.filename);

            // Load template content using author ID for file operations
            const templateContent = await loadTemplateContent(selectedTemplate.selectedMdFile);
            const templateFolderPath = extractTemplateFolderPath(selectedTemplate.selectedMdFile);

            console.log('📄 Template loaded successfully');
            console.log('📁 Template folder path:', templateFolderPath);

            // 🆕 DIFFERENTIATED VALIDATION: Use Test & Debug approach with primary template validation first
            Logger.debug('🔄 Running differentiated template validation (Test & Debug approach)...');
            const validationResult = await validateTemplateWithDifferentiatedApproach(
                templateContent,
                templateFolderPath,
                selectedProfile
            );

            console.log('📊 Validation result:', validationResult);
            console.log('📏 Validation result processedContent length:', validationResult.processedContent?.length || 0);
            console.log('📄 Validation result processedContent preview:', validationResult.processedContent?.substring(0, 300));

            // Analyze validation results using same logic as before
            const analyzeResult = await analyzeValidationResult(validationResult, selectedTemplate);
            console.log('🔍 analyzeValidationResult returned:', analyzeResult);
            console.log('🔍 analyzeResult.result.processedContent length:', analyzeResult.result?.processedContent?.length || 0);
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
    async function validateTemplateWithDifferentiatedApproach(templateContent, templateFolderPath, selectedProfile) {
        Logger.debug('🔧 Starting differentiated template validation (primary template first)...');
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
            processedContent: templateContent
        };
        Logger.debug('✅ validationResult initialized with processedContent =', validationResult.processedContent.length, 'chars');

        // PHASE 0: VALIDATE PRIMARY TEMPLATE FIRST (before includes)
        Logger.debug('🔍 PHASE 0: Validating primary template before include processing...');

        try {
            // Set up profile data for validation (similar to Test & Debug)
            await setupProfileDataForValidation(selectedProfile, templateFolderPath);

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

                while ((match = includeRegex.exec(templateContent)) !== null) {
                    const placeholder = `__INCLUDE_PLACEHOLDER_${placeholderIndex}__`;
                    includePatterns.push({
                        placeholder,
                        original: match[0]
                    });
                    contentForValidation = contentForValidation.replace(match[0], placeholder);
                    placeholderIndex++;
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
                        console.log(`� Found ${primaryErrors} errors in window.templateDebugger`);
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

                        // 🆕 SMART ERROR ATTRIBUTION: Parse primary template to identify included files
                        // Since errors were found during primary template evaluation (which includes all content),
                        // the errors are likely in one of the included files
                        console.log('🔍 Parsing primary template to identify included files with errors...');
                        console.log('📋 Template content preview:', templateContent.substring(0, 200));

                        const includeRegex = /\{(include|includeOnce|require|requireOnce)\(\s*["']([^"']+)["']\s*\)\}/g;
                        let includeMatch;
                        const includedFilesList = [];

                        while ((includeMatch = includeRegex.exec(templateContent)) !== null) {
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
                        for (let i = 0; i < primaryErrorsArray.length; i++) {
                            const error = primaryErrorsArray[i];
                            validationResult.expressionErrors.push({
                                phase: 'primary-template',
                                error: error.message || error.error || error,
                                expression: error.expression || 'unknown',
                                location: 'primary template file (before includes)'
                            });
                        }

                        validationResult.totalErrors = primaryErrors;
                        validationResult.success = false;

                        // Return immediately - don't process includes if primary template has errors
                        console.log('❌ Stopping validation - primary template has errors');
                        console.log('🔍 EARLY RETURN - processedContent length:', validationResult.processedContent?.length || 0);
                        console.log('🔍 EARLY RETURN - processedContent preview:', validationResult.processedContent?.substring(0, 200));
                        return validationResult;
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
            return validationResult;
        }

        // PHASE 1: Process includes (adapted from Test & Debug)
        window.Logger.debug('Phase 1: Processing include statements');
        let currentTextContent = templateContent;
        let includesProcessed = false;
        const includedFiles = []; // Track all included files for validation

        try {
            // Support all include variants: include, includeOnce, require, requireOnce
            const regex = /\{(include|includeOnce|require|requireOnce)\(([^)]+)\)\s*\}/g;
            let matches;
            let matchCount = 0;

            while ((matches = regex.exec(currentTextContent)) !== null) {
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

                    // 🆕 VALIDATE EACH INCLUDED FILE INDIVIDUALLY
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

                    currentTextContent = currentTextContent.replace(fullMatch, fileContent);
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
                    currentTextContent = currentTextContent.replace(fullMatch, `[INCLUDE_ERROR: ${filePath} - ${includeError.message}]`);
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

        // PHASE 2: Validate expressions in combined content (adapted from Test & Debug)
        console.log("� PHASE 2: Validating expressions in combined content...");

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
                    console.log(`🔍 Found ${combinedErrors} errors in window.templateDebugger for combined content`);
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

        // Final validation assessment
        if (validationResult.totalErrors > 0) {
            validationResult.success = false;
        }

        window.Logger.debug(`Validation complete: ${validationResult.success ? 'PASSED' : 'FAILED'} (${validationResult.totalErrors} errors)`);
        return validationResult;
    }

    // Helper function to set up profile data for validation (similar to Test & Debug)
    async function setupProfileDataForValidation(selectedProfile, templateFolderPath) {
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
                // Extract publication name from folder path
                // Handle both URLs (from extractTemplateFolderPath) and relative paths
                let publicationName;
                if (templateFolderPath.startsWith('http://') || templateFolderPath.startsWith('https://')) {
                    // Extract from URL: "https://.../templates/MyPublication/" -> "MyPublication"
                    const pathParts = templateFolderPath.split('/');
                    const templatesIndex = pathParts.indexOf('templates');
                    publicationName = templatesIndex !== -1 && pathParts[templatesIndex + 1] ?
                        pathParts[templatesIndex + 1] :
                        pathParts[pathParts.length - 2] || pathParts[pathParts.length - 1];
                } else {
                    // Extract from relative path: "MyPublication/MyFile.md" -> "MyPublication"
                    publicationName = templateFolderPath.split('/')[0];
                }
                Logger.debug('📄 Loading publication metadata for:', publicationName);
                await loadPublicationMetadata(publicationName);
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

        try {
            if (isActuallyValid) {
                // Template passed validation - mark main template AND all included files as validated
                if (typeof markTemplateAsValidated === 'function') {
                    // Get included files from the existing tracking system
                    const templateFolder = validationFilePath.split('/')[0];
                    const includedFilesSet = window.templateIncludedFiles?.get(templateFolder);
                    const includedFilesList = includedFilesSet ? Array.from(includedFilesSet).map(fileName => `${templateFolder}/${fileName}`) : [];

                    await markTemplateAsValidated(validationFilePath, includedFilesList);
                    console.log(`✅ Test Publish: Marked ${validationFilePath} as validated (no errors found)`);
                    if (includedFilesList.length > 0) {
                        console.log(`✅ Also marked ${includedFilesList.length} included files as validated`);
                    }
                } else {
                    console.warn("markTemplateAsValidated function not available - validation recording skipped");
                }
            } else {
                // Template has errors - mark individual files based on validation results
                const templateFolder = validationFilePath.split('/')[0];
                const includedFilesSet = window.templateIncludedFiles?.get(templateFolder);
                const allIncludedFiles = includedFilesSet ? Array.from(includedFilesSet) : [];

                // Get list of files that had errors (filesWithErrors contains {filename, errorCount, errors})
                const filesWithErrors = result.filesWithErrors || [];
                const errorFileNames = filesWithErrors.map(f => f.filename).filter(f => f);

                console.log(`📋 Marking individual file validation: ${allIncludedFiles.length} total included files, ${errorFileNames.length} with errors`);
                console.log(`📋 Error file names:`, errorFileNames);

                // Mark each included file individually
                for (const fileName of allIncludedFiles) {
                    const hasErrors = errorFileNames.includes(fileName);
                    const fullPath = `${templateFolder}/${fileName}`;

                    if (!hasErrors) {
                        // This file passed - mark as validated
                        await markTemplateAsValidated(fullPath, []);
                        console.log(`  ✅ File validated: ${fullPath}`);
                    } else {
                        // This file had errors - invalidate it
                        if (typeof invalidateTemplate === 'function') {
                            await invalidateTemplate(fullPath);
                            console.log(`  ❌ File invalidated: ${fullPath}`);
                        }
                    }
                }

                // Always invalidate the main template when there are errors
                if (typeof invalidateTemplate === 'function') {
                    await invalidateTemplate(validationFilePath);
                    const errorCount = hasDebuggerErrors ? window.templateDebugger.totalErrors :
                        (result.totalErrors || result.expressionErrors?.length || 0);
                    console.log(`❌ Test Publish: Invalidated ${validationFilePath} due to ${errorCount} error(s)`);
                } else {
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
            console.log('✅ Tab switch completed, scheduling Test & Debug activation...');

            // Show loading dialog immediately after tab switch
            setTimeout(() => {
                showLoadingTemplateDialog(targetFile);
                console.log('📄 Loading template dialog shown');
            }, 300);

            // Wait a moment for tab to load, then find and click Test & Debug button
            setTimeout(() => {
                console.log('Looking for Test & Debug button after tab switch...');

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
                            console.log(`🎯 Found Test & Debug button with selector: ${selector}`);
                            break;
                        }
                    } catch (e) {
                        // Skip invalid selectors
                    }
                }

                if (testDebugButton) {
                    console.log('✅ Test & Debug button found - DEFERRED until after file loading');
                    // testDebugButton.click(); // DISABLED: Wait for file loading first
                    // console.log('🎉 Test & Debug button clicked successfully!');
                } else {
                    console.log('❌ Test & Debug button not found. Available buttons:');
                    const allButtons = document.querySelectorAll('button, input[type="button"], input[type="submit"]');
                    allButtons.forEach((btn, i) => {
                        console.log(`Button ${i}: ${btn.textContent || btn.value || btn.outerHTML.substring(0, 100)}`);
                    });
                }
            }, 500); // Wait 500ms for tab to fully load

            // Test setTimeout functionality first
            setTimeout(() => {
                console.log('🧪 TEST: Simple setTimeout is working!');
            }, 100);

            // Wait for tab to load, then open the correct file and activate Test & Debug
            try {
                console.log('🕐 About to schedule first setTimeout...');
                setTimeout(async () => {
                    console.log('🕐 First setTimeout executing - preparing to load file and activate Test & Debug');
                    try {
                        // Re-check current file after tab switch using correct method
                        const currentFileAfterSwitch = sessionStorage.getItem("currentPathFile") || window.currentPathFile || null;
                        console.log(`🔍 Checking file status after tab switch - current: ${currentFileAfterSwitch}, target: ${targetFile}`);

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
                                console.log(`📄 loadFileIntoEditor function available, calling with authorId: ${authorId}...`);
                                await loadFileIntoEditor(authorId, targetFile);
                                console.log('📄 loadFileIntoEditor completed');
                            } else {
                                console.log('⚠️ loadFileIntoEditor function not available');
                                // Close loading dialog and show manual instruction
                                closeLoadingTemplateDialog();
                                alert(`Please manually open the file: ${targetFile}`);
                                return;
                            }
                        } else {
                            console.log('✅ Target file already loaded, skipping file load');
                        } // Close loading dialog and wait a bit more, then activate Test & Debug
                        closeLoadingTemplateDialog();
                        setTimeout(() => {
                            console.log('Second setTimeout executing - activating Test & Debug...');
                            console.log('Activating Test & Debug...');

                            // Try multiple approaches to activate Test & Debug
                            let testDebugActivated = false;

                            // Method 1: Direct function call
                            console.log('🔍 Checking for testTemplate functions...');
                            if (typeof window.testTemplate === 'function') {
                                console.log('🐛 Using window.testTemplate()');
                                window.testTemplate();
                                testDebugActivated = true;
                            } else if (typeof testTemplate === 'function') {
                                console.log('🐛 Using testTemplate()');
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
                                    console.log('🐛 Clicking Test & Debug button as fallback');
                                    testDebugButton.click();
                                    testDebugActivated = true;
                                } else {
                                    console.warn('🐛 Test & Debug function and button not found');
                                    alert('Could not automatically activate Test & Debug. Please manually click the "Test & Debug" button in the Create Templates tab.');
                                }
                            }

                            if (testDebugActivated) {
                                console.log('✅ Test & Debug activated successfully');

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

            // Adjust path for author mode - add templates/ prefix if not already present
            let adjustedPath = markdownFile;
            if (!markdownFile.startsWith('templates/')) {
                adjustedPath = `templates/${markdownFile}`;
            }

            Logger.debug(`📄 Loading template content: ${adjustedPath}`);

            const formData = new FormData();
            formData.append('action', 'openFile');
            formData.append('assn_ID', assn_ID);
            formData.append('pathFile', adjustedPath);

            // Cache-bust to avoid stale template content during Test Publish
            formData.append('cacheBust', Date.now());

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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

    async function convertProcessedTemplate(processedContent, selectedPublication, assn_ID, errMsgEl) {
        try {
            // For Test Publish in Author Mode, create temporary file WITHOUT overwriting original
            // This prevents the original template from being replaced with evaluated content
            const fileDetails = getFileDetails(selectedPublication.markdownFile);
            const originalBaseName = fileDetails.baseName; // e.g., "Directors Handbook"
            const originalExtension = fileDetails.extension; // e.g., ".md" (includes dot)

            // Use customized filename that won't overwrite original template
            const tempFileName = `Customized_${originalBaseName}${originalExtension}`;
            const tempFilePath = `${fileDetails.dirName}/${tempFileName}`;

            console.log(`📄 Test Publish: Using customized filename: ${tempFileName} (preserving original)`);

            // Save processed content to file with original name
            const formData = new FormData();
            formData.append('action', 'saveAs');
            formData.append('assn_ID', assn_ID);
            formData.append('pathFile', tempFilePath);
            formData.append('content', processedContent);

            const saveResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: formData
            });

            const saveResult = await saveResponse.json();
            if (!saveResult.success) {
                throw new Error(`Failed to save processed template: ${saveResult.message}`);
            }

            console.log(`✅ Processed template saved to: ${tempFilePath}`);

            // Use existing conversion pipeline with the processed content
            // Pass templateName to suppress global status messages (template row handles its own status)
            const convertResult = await convertSinglePublication(
                assn_ID,
                tempFilePath,
                selectedPublication.format,
                errMsgEl,
                selectedPublication.name // Pass template name to suppress global status messages
            );

            Logger.debug(`convertProcessedTemplate result:`, convertResult);

            // If conversion successful, rename output file to use original base name
            let renamingSuccessful = false;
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
                    Logger.warn('Keeping temporary output file due to rename failure');
                    // Don't fail the entire operation for rename issues, but log the error
                }
            }

            // Clean up temporary files and artifacts (original template is preserved)
            setTimeout(async () => {
                try {
                    // Clean up the main temporary markdown file
                    const deleteFormData = new FormData();
                    deleteFormData.append('action', 'deleteFile');
                    deleteFormData.append('assn_ID', assn_ID);
                    deleteFormData.append('pathFile', tempFilePath);

                    await fetch("<?php echo $url_path_file_utils; ?>", {
                        method: 'POST',
                        body: deleteFormData
                    });
                    Logger.debug(`Cleaned up temporary file: ${tempFilePath} (original template preserved)`);

                    // Also clean up any RMarkdown companion files/directories with temporary names
                    await cleanupRMarkdownArtifacts(assn_ID, fileDetails.dirName, tempFileName, format, renamingSuccessful);

                } catch (e) {
                    Logger.warn('Failed to clean up temporary files:', e.message);
                }
            }, 5000); // Clean up after 5 seconds

            return convertResult;

        } catch (error) {
            throw new Error(`Error converting processed template: ${error.message}`);
        }
    }

    /**
     * Rename the converted output file to use the original template's base name
     * This ensures that output files use the clean base name instead of temporary names
     */
    async function renameOutputFileToOriginalBaseName(assn_ID, currentOutputFile, originalBaseName, format, dirName) {
        try {
            // Check if we're in Author Mode
            const bodyIsAuthorMode = document.body.classList.contains('author-mode');
            const bodyIsNormalMode = document.body.classList.contains('normal-mode');
            const isAuthorMode = bodyIsAuthorMode && !bodyIsNormalMode;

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
                currentOutputFile.replace(currentFileName, desiredFileName) : desiredFileName;

            // Check if the file already has the desired name (no rename needed)
            if (currentFilePath === desiredFilePath) {
                Logger.verbose(`Output file already has correct name, skipping rename: ${desiredFilePath}`);
                return desiredFileName;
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
                checkFormData.append('pathDir', targetDirPath);

                Logger.debug(`Sending conflict check request`, {
                    action: 'getFileList',
                    assn_ID: fileOperationID,
                    pathDir: targetDirPath
                });

                const checkResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

                        const deleteResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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
                            verifyFormData.append('pathDir', targetDirPath);

                            const verifyResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

                try {
                    const proactiveDeleteResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

            Logger.debug(`Sending move request`, {
                action: 'moveFile',
                assn_ID: fileOperationID,
                pathFile: currentFilePath,
                targetPathFile: desiredFilePath
            });

            const moveResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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
            return desiredFileName;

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
                `${tempBaseName}_files`, // HTML companion directory
                `${tempBaseName}_cache`, // RMarkdown cache directory
                `${tempBaseName}.Rmd`, // Generated RMarkdown file
                `${tempBaseName}.tex`, // LaTeX intermediate file
                `${tempBaseName}.log`, // LaTeX log file
                `${tempBaseName}.aux`, // LaTeX auxiliary file
            ];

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

                    const checkResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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

                        const deleteResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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
        console.log(`🔧 Switching to Edit tab for debugging: ${markdownFile}`);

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

            const response = await fetch('/docs_factory/utilities/file_functions.php', {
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
                format: format,
                filePath: downloadFilePath, // Full HTTP path for preview
                relativePath: downloadRelativePath, // Relative path for download
                fileName: fileName,
                timestamp: Date.now()
            };

            const storageKey = `templateFile_${templateName}_${format}`;
            sessionStorage.setItem(storageKey, JSON.stringify(templateFileInfo));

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

    async function addDocumentPreviewForAuthorMode(convertResult, selectedPublication, errMsgEl, skipTableCreation = false) {
        try {
            const format = selectedPublication.format;

            // Extract file information from convertResult
            const outputFile = convertResult.outputFile || '';
            const fileName = outputFile.split('/').pop() || 'document'; // Get filename from path

            // Build the complete URL path for the file
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            // Get theme colors based on current mode
            const isAuthorMode = currentMode === 'author';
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
            console.log(`🔍 Debug - outputFile: "${outputFile}"`);
            console.log(`🔍 Debug - filePath: "${filePath}"`);

            // Store file information for Preview/Download buttons (both modes, template-specific calls)
            if (skipTableCreation && selectedPublication.name) {
                storeGeneratedFileInfo(convertResult, selectedPublication);
            }

            // Create unified preview/download table - show only once and populate rows as formats complete
            let previewTableId = 'unified-preview-download-table';
            let existingTable = document.getElementById(previewTableId);

            let previewHtml = '';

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

            // Auto-trigger document preview based on format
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

            // Schedule file cleanup after 5 minutes (Author mode only)
            setTimeout(() => {
                scheduleFileCleanup(filePath, fileName);
            }, 300000); // 5 minutes = 300,000 milliseconds

        } catch (error) {
            console.error("Error adding document preview:", error);
            // Don't fail the entire process - just log the error
        }
    }



    /**
     * AUTHOR MODE ONLY: Verify HTML file and dependencies exist before preview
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

                const response = await fetch('/docs_factory/utilities/file_functions.php', {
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

        if (!container) {
            const currentMode = getCurrentModeForStorage();
            const isAuthorMode = currentMode === 'author';
            const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';
            const borderColor = primaryColor;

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

        return container;
    }

    /**
     * Ensure HTML preview container exists - creates it if needed
     */
    function ensureHtmlPreviewContainer() {
        let container = document.getElementById('html-preview-container');

        if (!container) {
            const currentMode = getCurrentModeForStorage();
            const isAuthorMode = currentMode === 'author';
            const primaryColor = isAuthorMode ? '<?php echo $color_dark_dev; ?>' : '<?php echo $color_dark_norm; ?>';
            const borderColor = primaryColor;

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

            const response = await fetch('/docs_factory/utilities/file_functions.php', {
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

            // Schedule cleanup of the preview content after 5 minutes
            setTimeout(() => {
                schedulePreviewCleanup(filePath, fileName);
            }, 5 * 60 * 1000); // 5 minutes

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

        // Open in a new window (not a tab) with specific dimensions
        const windowFeatures = 'width=1200,height=900,menubar=yes,toolbar=yes,location=yes,status=yes,scrollbars=yes,resizable=yes';
        const newWindow = window.open(htmlUrl, '_blank', windowFeatures);

        if (!newWindow) {
            alert('Unable to open new window. Please check your popup blocker settings.');
        }
    }

    /**
     * Schedule cleanup of preview files (similar to other temporary file cleanup)
     */
    async function schedulePreviewCleanup(filePath, fileName) {
        try {
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            if (currentMode === 'author' && authorId) {
                const outputFile = filePath.replace(`/docs_factory/authorfiles/${authorId}/templates/`, '');

                // Use the existing scheduleCleanup action if available
                const formData = new FormData();
                formData.append('action', 'scheduleCleanup');
                formData.append('assn_ID', authorId);
                formData.append('pathFile', outputFile);
                formData.append('max_age', '300'); // 5 minutes

                await fetch('/docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    body: formData
                });

                console.log(`🧹 Scheduled cleanup for preview file: ${fileName}`);
            }
        } catch (error) {
            console.error('Error scheduling preview cleanup:', error);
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

                const response = await fetch('/docs_factory/utilities/file_functions.php', {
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

            // For PDFs, construct proper HTTP URL since browsers need web-accessible paths
            console.log('🔍 Loading PDF preview:', filePath);

            // Convert internal file path to proper HTTP URL using current origin (avoids host mismatches)
            const origin = window.location.origin || `${location.protocol}//${location.host}`;
            let pdfUrl;
            if (filePath.startsWith('/docs_factory/')) {
                pdfUrl = origin + filePath;
            } else {
                // Fallback: assume it's already a proper URL
                pdfUrl = filePath;
            }

            // Encode spaces/specials without disturbing slashes
            pdfUrl = encodeURI(pdfUrl);

            console.log('🔍 Using PDF URL:', pdfUrl);

            // Set the PDF source with Safari-specific parameters to force controls
            const isSafari = /^((?!chrome|android).)*safari/i.test(navigator.userAgent);

            if (isSafari) {
                // Safari-specific: Add URL fragments to force PDF controls
                iframe.src = `${pdfUrl}#toolbar=1&navpanes=1&scrollbar=1&view=FitH`;
                // Also set iframe attributes that may help Safari display controls
                iframe.setAttribute('allowfullscreen', 'true');
                iframe.setAttribute('webkitallowfullscreen', 'true');
            } else {
                // For Chrome and other browsers, use standard approach
                iframe.src = pdfUrl;
            }

            // Add error handling for PDF loading
            iframe.onload = function() {
                console.log('✅ PDF preview loaded successfully');
            };

            iframe.onerror = function() {
                console.error('❌ Error loading PDF preview');
                iframe.src = 'data:text/html,<div style="padding: 20px; text-align: center; font-family: Arial, sans-serif; color: #dc3545;"><h3>❌ Error Loading PDF Preview</h3><p>Unable to display PDF content</p></div>';
            };

            // Schedule cleanup of the preview content after 5 minutes
            setTimeout(() => {
                if (document.getElementById('pdf-preview-iframe')) {
                    schedulePreviewCleanup(filePath, fileName);
                }
            }, 5 * 60 * 1000); // 5 minutes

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

            console.log('🔍 HTML ZIP Debug - filePath:', filePath);
            console.log('🔍 HTML ZIP Debug - fileName:', fileName);
            console.log('🔍 HTML ZIP Debug - currentMode:', currentMode);
            console.log('🔍 HTML ZIP Debug - authorId:', authorId);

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

            console.log('🔍 HTML ZIP Debug - htmlFilePath:', htmlFilePath);

            // Call the createHtmlZipPackage function 
            const formData = new FormData();
            formData.append('action', 'createHtmlZipPackage');
            formData.append('assn_ID', authorId || ''); // Add assn_ID for backend
            formData.append('htmlFilePath', htmlFilePath); // Correct parameter name
            formData.append('output_name', fileName.replace('.html', ''));
            formData.append('author_mode', currentMode === 'author' ? 'true' : 'false'); // Add author mode flag

            console.log('🔍 HTML ZIP Debug - POST parameters:', {
                action: 'createHtmlZipPackage',
                assn_ID: authorId || '',
                htmlFilePath: htmlFilePath,
                output_name: fileName.replace('.html', ''),
                author_mode: currentMode === 'author' ? 'true' : 'false'
            });

            const response = await fetch('/docs_factory/utilities/file_functions.php', {
                method: 'POST',
                body: formData
            });

            const result = await response.json();

            console.log('🔍 HTML ZIP Debug - backend response:', result);

            if (result.success && result.zipFilePath) {
                // Wait for ZIP file to be fully created before downloading
                console.log('⏳ Waiting for ZIP file to be fully created...');
                const isReady = await waitForZipCompletion(result.zipFilePath);

                if (!isReady) {
                    console.warn('⚠️ ZIP file may not be fully ready, but proceeding with download');
                }

                // Construct the download URL from the zipFilePath
                // Backend returns relative path like "/temp/html_pkg_xxx/file.zip"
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

                console.log(`🔍 HTML ZIP Debug - zipUrl: ${zipUrl}`);
                console.log(`🔍 HTML ZIP Debug - zipFilename: ${zipFilename}`);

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
                const response = await fetch('/docs_factory/utilities/file_functions.php', {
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
     * AUTHOR MODE ONLY: Schedule file cleanup after specified delay
     */
    function scheduleFileCleanup(filePath, fileName) {
        try {
            const formData = new FormData();
            formData.append('action', 'scheduleCleanup');
            formData.append('file_path', filePath);
            formData.append('max_age', '<?php echo $publish_config["cleanup_config"]["temp_file_max_age"]; ?>'); // 5 minutes

            fetch('/docs_factory/utilities/file_functions.php', {
                    method: 'POST',
                    body: formData
                }).then(response => response.json())
                .then(result => {
                    if (result.success) {
                        console.log(`🗑️ File cleanup scheduled for: ${fileName} (5 minutes)`);
                    } else {
                        console.warn(`Warning: Could not schedule cleanup for ${fileName}`);
                    }
                });
        } catch (error) {
            console.warn('Warning: Could not schedule file cleanup:', error);
        }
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

        const response = await fetch('/docs_factory/utilities/file_functions.php', {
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
        // Navigate to Package & Publish tab
        if (typeof activateCollapsible === 'function') {
            console.log("📦 Activating Package & Publish tab");
            activateCollapsible('package-publish');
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
                console.log('⚠️ Converting in progress, but proceeding with validation refresh for debugging');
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
        console.log('🔍 Debug: Getting last selected template from Test Publish...');

        // Get the current publication selection from Test Publish
        const lastSelection = getLastPublicationSelection();
        console.log('🔍 Debug: lastSelection from getLastPublicationSelection():', lastSelection);

        if (lastSelection && lastSelection.publicationName && lastSelection.selectedMdFile) {
            const template = {
                name: lastSelection.publicationName,
                markdownFile: lastSelection.selectedMdFile,
                format: lastSelection.formatKey || 'html'
            };
            console.log('🔍 Debug: Found template from lastSelection:', template);
            return template;
        }

        // Fallback: try to get from stored package info
        if (window.lastSelectedPublication) {
            console.log('🔍 Debug: Found template from window.lastSelectedPublication:', window.lastSelectedPublication);
            return window.lastSelectedPublication;
        }

        console.log('🔍 Debug: No template found - returning null');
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
                console.log('🔍 Debug: Set cursor on validate button, current style:', validateButton.style.cursor);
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
                console.log(`🔍 Debug: Button ${index} (${button.id}) cursor:`, button.style.cursor);
            });
        }, 100);
    } // Function to autofill Publication Properties form with user registration data
    async function autofillFromUserInfo() {
        try {
            // Get user info from database
            const formData = new FormData();
            formData.append('action', 'getUserInfo');

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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


    function onPublishTabActivated() {
        console.log("Publish tab activated. Loading publications.");
        const errMsgEl = document.getElementById('publish_pubGenErrMsg');
        if (typeof fields !== 'undefined' && fields.assn_ID && fields.assn_ID.value) {
            loadPublicationsForPublishing().then(() => {
                // Initialize tooltips after publications are loaded
                initializeFormTooltips();

                // Force initial visibility update
                updateConditionalFieldsVisibility();

                // Update Package & Publish template display
                updatePackagePublishTemplateDisplay();
            });
        } else {
            console.warn("onPublishTabActivated: fields.assn_ID.value not ready. Retrying in 1s.");
            setTimeout(() => {
                if (typeof fields !== 'undefined' && fields.assn_ID && fields.assn_ID.value) {
                    loadPublicationsForPublishing().then(() => {
                        initializeFormTooltips();
                        updateConditionalFieldsVisibility();

                        // Update Package & Publish template display
                        updatePackagePublishTemplateDisplay();
                    });
                } else {
                    console.error("fields.assn_ID.value still not available after retry.");
                }
            }, 1000);
        }
    }

    /**
     * Download a file securely through the session-authenticated file system
     * Prevents authentication dialogs by using POST-based file serving
     */
    async function downloadFileSecurely(filePath, fileName) {
        try {
            console.log('🔍 Secure download initiated:', filePath);

            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            if (currentMode === 'author' && authorId) {
                // Author mode: use session-authenticated download through downloadAuthorFile action

                // If filePath is already relative (doesn't start with '/'), use it directly
                // Otherwise extract the relative path from the full path
                let relativePath = filePath;
                if (filePath.startsWith('/')) {
                    // Full path - extract relative part
                    if (filePath.includes('/templates/')) {
                        relativePath = filePath.split('/templates/')[1];
                    } else if (filePath.startsWith('/docs_factory/authorfiles/')) {
                        // Remove the author-specific part and get just the template path
                        const pathParts = filePath.split('/');
                        const templatesIndex = pathParts.indexOf('templates');
                        if (templatesIndex !== -1 && templatesIndex < pathParts.length - 1) {
                            relativePath = pathParts.slice(templatesIndex + 1).join('/');
                        }
                    }
                }
                // If filePath doesn't start with '/', it's already relative - use as-is

                const fileUrl = '/docs_factory/utilities/file_functions.php';
                const formData = new FormData();
                formData.append('action', 'downloadAuthorFile');
                formData.append('pathFile', relativePath);

                console.log('🔍 Author download parameters:', {
                    action: 'downloadAuthorFile',
                    pathFile: relativePath,
                    author_id: authorId,
                    originalFilePath: filePath
                });

                const response = await fetch(fileUrl, {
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

                    console.log('✅ Secure author download completed:', fileName);
                } else {
                    const errorText = await response.text();
                    throw new Error(`HTTP ${response.status}: ${errorText}`);
                }
            } else {
                // Normal mode: use secure download through file_functions.php
                console.log('🔍 Using secure download for normal mode');

                const assnID = fields.assn_ID.value;
                // Normalize to a relative path under documents/{assn} for backend expectations
                let relativePath = filePath || '';
                const normalPrefix = `/docs_factory/userfiles/${assnID}/documents/`;
                if (relativePath.startsWith(normalPrefix)) {
                    relativePath = relativePath.substring(normalPrefix.length);
                } else if (relativePath.startsWith('/')) {
                    relativePath = relativePath.replace(/^\/docs_factory\/userfiles\/[^/]+\/documents\//, '');
                    relativePath = relativePath.replace(/^\/+/, '');
                }

                const formData = new FormData();
                formData.append('action', 'downloadFile');
                formData.append('assn_ID', assnID);
                // file_functions.php expects 'pathFile' for downloadFile action
                formData.append('pathFile', relativePath);

                const response = await fetch('/docs_factory/utilities/file_functions.php', {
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

                    console.log('✅ Secure download completed:', fileName);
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

    const ACCENT_DEFAULT = '#5cac34'; // matches R_header.yaml / facelift.lua / eisvogel.latex system default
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
    async function loadFullYamlObject(assn_ID, publicationName) {
        try {
            const yamlFileName = `${publicationName}_YAML.yaml`;
            const yamlPathToFetch = `${publicationName}/${yamlFileName}`;

            const formData = new FormData();
            formData.append('assn_ID', assn_ID);
            formData.append('action', 'getYamlData');
            formData.append('yamlFileRelativePath', yamlPathToFetch);

            // Pass metadata for template creation
            const currentRow = document.querySelector(`#publish_publications_table tbody tr[data-pub-name="${publicationName}"]`);
            formData.append('publicationTitle', currentRow?.dataset.pubTitle || publicationName);
            formData.append('publicationSubtitle', currentRow?.dataset.pubSubtitle || '');
            formData.append('publicationAuthor', currentRow?.dataset.pubAuthor || '');

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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
                    lastSavedCoverTemplate = obj.cover.output_svg;
                } else if (obj.cover_template) {
                    lastSavedCoverTemplate = obj.cover_template;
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
    async function openPublicationInfoModal(templateName, rootMdFile) {
        console.log(`📝 Opening publication info modal for: ${templateName}/${rootMdFile}`);

        // Reset cover download refresh guard for this modal session
        updateCoverDownloadButtons._refreshedOnce = false;
        updateCoverDownloadButtons._refreshing = false;

        // Set the template as selected so the YAML form can load its data
        const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
        if (!templateRow) {
            console.error('Template row not found:', templateName);
            return;
        }

        const formatSelect = templateRow.querySelector('.publish-format-select');
        const selectedFormat = formatSelect ? formatSelect.value : 'html';
        const selectedMdFile = `${templateName}/${rootMdFile}`;

        // Save the current selection for reference
        savePublicationSelection(templateName, selectedMdFile, selectedFormat);

        // Get association ID for form loading
        const assn_ID = fields.assn_ID.value;

        try {
            // Load existing YAML data for this template
            const yamlData = await loadYamlData(assn_ID, templateName, selectedMdFile);

            // Store extracted fields for form population
            originalYamlDataForModal = yamlData;

            // Also load and store the complete YAML object for saving
            fullYamlObjectForModal = await loadFullYamlObject(assn_ID, templateName);
            if (fullYamlObjectForModal && fullYamlObjectForModal.cover_template) {
                lastSavedCoverTemplate = fullYamlObjectForModal.cover_template;
            }

            // Create the modal content with the Publication Properties form
            const modalContent = createPublicationPropertiesModalContent(templateName, selectedFormat, yamlData);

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
                    dlgEl.addEventListener('keydown', (evt) => {
                        if (evt.key === 'Enter') {
                            evt.preventDefault();
                            evt.stopPropagation();
                        }
                    }, true);
                }

                // Update cover text when dialog fields change
                const textFields = ['modal_yamlTitle', 'modal_yamlSubtitle', 'modal_yamlDate'];
                textFields.forEach(id => {
                    const el = document.getElementById(id);
                    if (el) {
                        el.addEventListener('input', async () => {
                            await applyCoverTextFromDialog();
                            renderCoverOverlay(coverBuilderState.background);
                        });
                    }
                });

                // Refresh color swatches on accent change
                const accentInput = document.getElementById('modal_accentColor');
                if (accentInput) {
                    accentInput.addEventListener('input', () => {
                        renderCoverColorSwatches();
                    });
                }

                renderCoverColorSwatches();

                // Initialize form elements after modal is shown
                setTimeout(() => {
                    initializePublicationPropertiesForm(yamlData);
                    attachCoverUndoListeners();
                    // Re-render swatches after async cover template load may have settled
                    setTimeout(() => updateAccentSwatches(), 600);
                }, 100);

                console.log(`✅ Publication properties modal opened for template: ${templateName}`);
            } else {
                console.error('showDialog function not available');
                alert('Dialog system not available. Please try again.');
            }
        } catch (error) {
            console.error('Error opening publication properties modal:', error);
            alert(`Error opening publication form: ${error.message}`);
        }
    }

    /**
     * Save all changes from publication properties modal
     */
    async function savePublicationPropertiesModal() {
        console.log('💾 Saving all publication properties...');

        // Get association ID (same as used in openPublicationInfoModal)
        const assn_ID = fields.assn_ID.value;

        // Get the current publication selection
        const lastSelection = getLastPublicationSelection();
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

            // Deep clone to avoid modifying the original
            const yamlData = JSON.parse(JSON.stringify(fullYamlObjectForModal));

            const coverEnabled = getCheckboxValue('modal_coverEnabled');

            // Update all fields from the form
            yamlData.title = getElementValue('modal_yamlTitle').trim();
            yamlData.subtitle = getElementValue('modal_yamlSubtitle').trim();
            yamlData.description = getElementValue('modal_yamlDescription').trim();
            yamlData.author = getElementValue('modal_yamlAuthor').trim();
            yamlData.author_prefix = getElementValue('modal_yamlAuthorPrefix').trim();
            yamlData.author_suffix = getElementValue('modal_yamlAuthorSuffix').trim();
            yamlData.author_position = getElementValue('modal_yamlAuthorPosition').trim();
            yamlData.author_organization = getElementValue('modal_yamlAuthorOrganization').trim();
            yamlData.author_byline = getElementValue('modal_yamlAuthorPreview').trim(); // Computed author display
            yamlData.author_omit_byline_permission = getCheckboxValue('modal_authorOmitBylinePermission');
            yamlData.cover_enabled = coverEnabled;
            // Mirror byline so it can be written to YAML and reloaded into the cover builder
            yamlData.byline = yamlData.author_byline;
            yamlData.date = getElementValue('modal_yamlDate').trim();
            yamlData.accent_color = getElementValue('modal_accentColor').trim();
            yamlData.accent_palette = buildAccentPalette(yamlData.accent_color || ACCENT_DEFAULT);
            yamlData.toc = getCheckboxValue('modal_yamlToc');
            yamlData.toc_separate = getCheckboxValue('modal_yamlTocSeparate');
            yamlData.toc_depth = parseInt(getElementValue('modal_yamlTocLevels', '3'), 10) || 3;
            yamlData.toc_float = getCheckboxValue('modal_yamlTocFloat');
            yamlData.number_sections = getCheckboxValue('modal_yamlSectionNumbering');
            yamlData.cover_template = currentCoverTemplate || '';

            // Capture sectionator values NOW (before any cover dialog replaces this form)
            const _sectionHdgLabel = getElementValue('modal_sectionHdgLabel', 'Section');
            const _sectionHdgSep = getElementValue('modal_sectionHdgSep', '\\_--\\_');
            const _sectionHdgSize = getElementValue('modal_sectionHdgSize', 'normal');
            const _sectionHdgStyle = getElementValue('modal_sectionHdgStyle', 'normal');

            // Cover builder state persistence
            if (!yamlData.cover) yamlData.cover = {};
            // Persist edited SVG (if applicable) before final YAML save
            // Only write a new SVG file if the cover was actually modified this session;
            // if unmodified, reuse the existing template URL to avoid spurious copies.
            let svgPersistResult = null;

            // If the user cleared the cover, remove all cover data so it cannot come back on reopen
            if (coverPreviewCleared && !currentCoverTemplate) {
                yamlData.cover_enabled = false;
                delete yamlData.cover;
                delete yamlData.cover_template;
                lastSavedCoverTemplate = '';
                coverBuilderState.savedSvgUrl = '';
                coverBuilderState.savedSvgPath = '';
                coverBuilderState.outputRasterUrl = '';
                coverBuilderState.outputRasterPngUrl = '';
                coverBuilderState.outputRasterJpgUrl = '';
                coverBuilderState.outputPath = '';
                coverBuilderState.outputPdf = '';
                coverBuilderState.outputPdfPath = '';
            }
            if (coverBuilderState.savedSvgUrl && coverBuilderState.savedSvgPath) {
                // Already persisted this session — reuse
                svgPersistResult = {
                    url: coverBuilderState.savedSvgUrl,
                    path: coverBuilderState.savedSvgPath
                };
            } else if (coverBuilderState.dirty) {
                // Cover was modified — ask user: overwrite existing or save as new copy?
                const existingUrl = currentCoverTemplate || lastSavedCoverTemplate || '';
                const existingBase = existingUrl.split('?')[0].split('/').pop().replace(/_/g, ' ') || 'cover.svg';
                const choice = await new Promise((resolve) => {
                    showDialog({
                        title: '💾 Save Cover',
                        dialogMsg: `
                            <div style="padding:10px 0;">
                                <p style="margin-bottom:14px;">The cover has been modified. How would you like to save it?</p>
                                <p style="font-size:0.85em; color:#555; margin-bottom:6px;">Current file: <strong>${existingBase}</strong></p>
                            </div>`,
                        modal: true,
                        width: '420px',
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
                    // Poll until the dialog is dismissed
                    window._coverSaveChoice = null;
                    const poll = setInterval(() => {
                        // Resolve as soon as a choice is set OR the dialog is fully closed
                        if (window._coverSaveChoice) {
                            clearInterval(poll);
                            resolve(window._coverSaveChoice || 'cancel');
                            delete window._coverSaveChoice;
                            return;
                        }
                        if (!document.getElementById('modal_dialog')) {
                            clearInterval(poll);
                            resolve(window._coverSaveChoice || 'cancel');
                            delete window._coverSaveChoice;
                        }
                    }, 80);
                });

                if (choice === 'overwrite') {
                    // Derive base filename from the existing URL, strip any prior "-edited" suffix
                    const rawBase = existingUrl.split('?')[0].split('/').pop() || 'cover.svg';
                    const overwriteName = rawBase; // keep same name when overwriting
                    svgPersistResult = await persistCoverSvgIfNeeded(null, null, overwriteName, {
                        forceOverwrite: true
                    });
                } else if (choice === 'new') {
                    // Default naming adds a timestamp/edited suffix
                    svgPersistResult = await persistCoverSvgIfNeeded();
                }
                // choice === 'cancel': leave svgPersistResult null, keep currentCoverTemplate as-is
            }
            // If not dirty and no prior persist, svgPersistResult stays null and
            // currentCoverTemplate keeps pointing to the original local SVG as-is.
            if (svgPersistResult && svgPersistResult.url) {
                currentCoverTemplate = svgPersistResult.url;
                // Ensure the YAML and status bar reflect the newly saved cover (not the prior template)
                yamlData.cover_template = currentCoverTemplate;
                fullYamlObjectForModal.cover_template = svgPersistResult.url;
                lastSavedCoverTemplate = svgPersistResult.url;
                updateCoverTemplateStatusLabel();
            }

            const hasElements = Array.isArray(coverBuilderState.elements) && coverBuilderState.elements.length > 0;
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

            // Always update cover.template / cover.template_source when any template is selected,
            // even if the cover hasn't been edited (dirty=false). Without this, re-opening the
            // dialog finds the stale cover.output_svg and displays the old cover.
            const activeTpl = currentCoverTemplate || svgPersistResult?.url || '';
            if (activeTpl) {
                if (!yamlData.cover) yamlData.cover = {};
                const tplInfo = parseCoverTemplateLocation(activeTpl);
                yamlData.cover.template = tplInfo.name || yamlData.cover.template || '';
                yamlData.cover.template_source = tplInfo.source || yamlData.cover.template_source || '';
                yamlData.cover.author_omit_byline_permission = !!yamlData.author_omit_byline_permission;

                // Persist the actual template URL/path so re-open always loads this exact file
                yamlData.cover.output_svg = activeTpl;
                lastSavedCoverTemplate = activeTpl;

                // If the active template changed from what was previously saved as output_svg,
                // clear output_svg so re-open uses the correct template rather than the stale one.
                const prevOutputSvg = (yamlData.cover.output_svg || '').split('?')[0];
                const activeTplBase = activeTpl.split('?')[0];
                if (prevOutputSvg && prevOutputSvg !== activeTplBase && !svgPersistResult) {
                    delete yamlData.cover.output_svg;
                }
            }

            if (coverBuilderState.outputRasterUrl || svgPersistResult || hasElements || coverBuilderState.photoHref || coverBuilderState.photoLocalPath) {
                // Persist composed assets for this document
                if (coverBuilderState.outputPath) {
                    yamlData.cover.output_path = coverBuilderState.outputPath || yamlData.cover.output_path || '';
                }
                const cleanRasterUrl = stripDataImageUrl(coverBuilderState.outputRasterUrl);
                if (cleanRasterUrl) {
                    yamlData.cover.output_png = cleanRasterUrl;
                }
                if (svgPersistResult && svgPersistResult.url) {
                    yamlData.cover.output_svg = svgPersistResult.url;
                }
                const ensureDocLocalPhotoPath = (raw) => {
                    if (!raw) return '';
                    const base = raw.split('/').pop();
                    const sel = typeof getLastPublicationSelection === 'function' ? getLastPublicationSelection() : null;
                    const pub = sel?.publicationName || publicationName || '';
                    if (!pub || !base) return raw;
                    const isAuthor = (localStorage.getItem('isAuthorMode') || '').toLowerCase() === 'true';
                    const rel = isAuthor ? `templates/${pub}/images-md/${base}` : `${pub}/images-md/${base}`;
                    return rel;
                };
                const photoPathRaw = coverBuilderState.photoLocalPath || coverBuilderState.photoHref || '';
                const photoPathRel = stripDataImageUrl(relativizePhotoPath(ensureDocLocalPhotoPath(photoPathRaw)));
                if (photoPathRel) {
                    yamlData.cover.photo_path = photoPathRel;
                }
                const cleanPhotoHref = stripDataImageUrl(coverBuilderState.photoHref);
                if (cleanPhotoHref) {
                    yamlData.cover.photo_href = cleanPhotoHref; // backward compat
                }
                const cleanPhotoLocalPath = stripDataImageUrl(coverBuilderState.photoLocalPath);
                if (cleanPhotoLocalPath) {
                    yamlData.cover.photo_local_path = cleanPhotoLocalPath; // backward compat
                }
                if (coverBuilderState.photoId) {
                    yamlData.cover.photo_id = coverBuilderState.photoId;
                }
            }

            // Sectionator settings
            if (!yamlData.sectionator) {
                yamlData.sectionator = {};
            }
            yamlData.sectionator.section_hdg_label = _sectionHdgLabel;
            yamlData.sectionator.section_hdg_sep = _sectionHdgSep;
            yamlData.sectionator.section_hdg_size = _sectionHdgSize;
            yamlData.sectionator.section_hdg_style = _sectionHdgStyle;

            console.log('🔍 DEBUG: Saving author_byline =', yamlData.author_byline);

            // Convert to YAML string
            const yamlString = "---\n" + jsyaml.dump(yamlData, {
                indent: 2,
                lineWidth: -1,
                sortKeys: false,
                skipInvalid: true,
                noRefs: true
            }) + "\n---";

            console.log('🔍 DEBUG: YAML includes author_byline:', yamlString.includes('author_byline'));

            // Save directly using saveYamlString action
            const yamlFileName = `${lastSelection.publicationName}_YAML.yaml`;
            const yamlPathToSave = `${lastSelection.publicationName}/${yamlFileName}`;

            const saveFormData = new FormData();
            saveFormData.append('action', 'saveYamlString');
            saveFormData.append('assn_ID', assn_ID);
            saveFormData.append('yamlFileRelativePath', yamlPathToSave);
            saveFormData.append('yamlContentString', yamlString);

            const saveResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
                method: 'POST',
                body: saveFormData
            });

            const saveResult = await saveResponse.json();

            if (!saveResult.success) {
                throw new Error(saveResult.message || 'Failed to save YAML');
            }

            // Keep in-memory YAML in sync so reopening the modal shows the saved cover/template
            fullYamlObjectForModal = yamlData;
            const savedTpl = (yamlData.cover && (yamlData.cover.output_svg || yamlData.cover.template || yamlData.cover.template_source)) ||
                yamlData.cover_template || currentCoverTemplate || '';
            if (savedTpl) {
                currentCoverTemplate = savedTpl;
                lastSavedCoverTemplate = savedTpl;
            }
            if (yamlData.cover) {
                // Do not reload embedded bitmap data; rely on saved path if present
                coverBuilderState.outputRasterUrl = '';
                coverBuilderState.outputPath = yamlData.cover.output_path || coverBuilderState.outputPath;
            }

            // Keep global publication metadata fields in sync for expression evaluation contexts
            if (typeof window.syncPublicationMetadataFieldsFromYaml === 'function') {
                window.syncPublicationMetadataFieldsFromYaml(yamlData);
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
        if (typeof document.getElementById('finalizeCheckmark') !== 'undefined' && document.getElementById('finalizeCheckmark')) {
            document.getElementById('finalizeCheckmark').style.visibility = 'visible';
        }
    }

    // Track selected cover template and builder state for the modal session
    let currentCoverTemplate = '';
    let lastSavedCoverTemplate = '';
    let coverPreviewCleared = false;
    let coverElementListCollapsed = false; // start expanded so elements are visible
    let coverAspectLocked = true;
    let coverHistory = [];
    let coverHistoryIndex = -1;
    let coverTemplateSource = null; // shared | author | user
    let coverColorsAdjusted = false;
    let coverHueAdjusted = false;
    let coverSeededFromSvg = false;
    let coverBuilderState = {
        outputRasterUrl: '',
        outputRasterPngUrl: '',
        outputRasterJpgUrl: '',
        outputPath: '',
        outputPdf: '',
        outputPdfPath: '',
        elements: [],
        selectedIds: [],
        aspectLocked: true,
        seededFromSvg: false,
        colorMode: 'fill',
        photoHref: '',
        photoLocalPath: '',
        photoId: '',
        photoSwapCache: null,
        exportFormat: 'png-24',
        exportQuality: null,
        previewZoom: 1,
        lastPreviewUrl: '',
        lastPreviewName: '',
        authorOmitBylinePermission: false,
        dirty: false // true only when the cover has been modified in this session
    };
    let coverAccentApplyTimer = null;

    // Global key handler (capture) to keep undo/redo/save from falling through when cover modal is open
    if (!window._coverGlobalKeyHandler) {
        window._coverGlobalKeyHandler = function(evt) {
            const modalOpen = !!document.getElementById('modal_dialog');
            if (!modalOpen) return;
            const tag = (evt.target && evt.target.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || evt.target?.isContentEditable) return;
            const keyRaw = (evt.key || evt.code || evt.keyCode || '').toString();
            const key = keyRaw.toLowerCase();
            const keyCode = evt.keyCode;

            // Delete/backspace should always delete the selected element when modal is open (keep Backspace for Windows users)
            if (key === 'delete' || key === 'backspace' || keyCode === 46 || keyCode === 8) {
                const primaryId = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds[0] : coverBuilderState.selectedId;
                if (primaryId) {
                    evt.preventDefault();
                    evt.stopPropagation();
                    evt.stopImmediatePropagation();
                    handleCoverDeleteClick(evt, primaryId);
                }
                return;
            }

            const isMac = navigator.platform && navigator.platform.toLowerCase().includes('mac');
            const mod = isMac ? evt.metaKey : evt.ctrlKey;
            if (!mod) return;
            const isRedo = (key === 'z' && evt.shiftKey) || key === 'y';

            if (key === 's') {
                evt.preventDefault();
                evt.stopPropagation();
                evt.stopImmediatePropagation();
                return;
            }

            if (key === 'z' || isRedo) {
                evt.preventDefault();
                evt.stopPropagation();
                evt.stopImmediatePropagation();
                ensureCoverHistoryInitialized();
                if (isRedo) {
                    redoCoverChange();
                } else {
                    undoCoverChange();
                }
            }
        };
        window.addEventListener('keydown', window._coverGlobalKeyHandler, true);
        document.addEventListener('keydown', window._coverGlobalKeyHandler, true);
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

    function resetCoverHistory() {
        coverHistory = [];
        coverHistoryIndex = -1;
    }

    function ensureCoverHistoryInitialized() {
        if (coverHistory.length === 0) {
            pushCoverHistory();
        }
    }

    function captureCoverState() {
        return {
            elements: JSON.parse(JSON.stringify(coverBuilderState.elements || [])),
            selectedIds: Array.isArray(coverBuilderState.selectedIds) ? [...coverBuilderState.selectedIds] : [],
            selectedId: coverBuilderState.selectedId || '',
            background: coverBuilderState.background || null,
            aspectLocked: coverAspectLocked,
            currentCoverTemplate,
            lastSavedCoverTemplate,
            colorMode: coverBuilderState.colorMode || 'fill'
        };
    }

    function coverStatesEqual(a, b) {
        if (!a || !b) return false;
        return JSON.stringify(a) === JSON.stringify(b);
    }

    function pushCoverHistory() {
        coverBuilderState.dirty = true; // any history push means the user made a change
        const snap = captureCoverState();
        // Drop redo stack beyond current index
        if (coverHistoryIndex < coverHistory.length - 1) {
            coverHistory = coverHistory.slice(0, coverHistoryIndex + 1);
        }
        const last = coverHistory[coverHistory.length - 1];
        if (last && coverStatesEqual(last, snap)) {
            // Skip duplicate consecutive snapshots
            coverHistoryIndex = coverHistory.length - 1;
            return;
        }
        coverHistory.push(snap);
        // Limit history to 50 entries
        if (coverHistory.length > 50) {
            coverHistory.shift();
        }
        coverHistoryIndex = coverHistory.length - 1;
    }

    function restoreCoverState(targetIndex) {
        if (targetIndex < 0 || targetIndex >= coverHistory.length) return;
        coverHistoryIndex = targetIndex;
        const snap = coverHistory[coverHistoryIndex];
        coverBuilderState.elements = normalizeCoverElements(JSON.parse(JSON.stringify(snap.elements || [])));
        coverBuilderState.selectedIds = snap.selectedIds || [];
        coverBuilderState.selectedId = snap.selectedId || (snap.selectedIds ? snap.selectedIds[0] : '');
        coverBuilderState.background = snap.background || coverBuilderState.background || null;
        coverBuilderState.colorMode = snap.colorMode || 'fill';
        coverAspectLocked = !!snap.aspectLocked;
        coverBuilderState.aspectLocked = coverAspectLocked;
        currentCoverTemplate = snap.currentCoverTemplate || currentCoverTemplate;
        lastSavedCoverTemplate = snap.lastSavedCoverTemplate || lastSavedCoverTemplate;
        // dirty = true if not at the initial snapshot (index 0 = loaded state, no user edits)
        coverBuilderState.dirty = (coverHistoryIndex > 0);
        renderCoverElementList();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        updateCoverColorModeUI();
        updateAspectLockUI();
    }

    function undoCoverChange() {
        ensureCoverHistoryInitialized();
        if (coverHistoryIndex > 0) {
            restoreCoverState(coverHistoryIndex - 1);
        }
    }

    function redoCoverChange() {
        ensureCoverHistoryInitialized();
        if (coverHistoryIndex < coverHistory.length - 1) {
            restoreCoverState(coverHistoryIndex + 1);
        }
    }

    function attachCoverUndoListeners() {
        const dlg = document.getElementById('modal_dialog');
        if (!dlg) return;
        const coverKeyHandler = (evt) => {
            if (!document.getElementById('modal_dialog')) return; // only when modal open
            const tag = (evt.target && evt.target.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || evt.target?.isContentEditable) return;
            const isMac = navigator.platform && navigator.platform.toLowerCase().includes('mac');
            const mod = isMac ? evt.metaKey : evt.ctrlKey;
            const keyRaw = (evt.key || evt.code || evt.keyCode || '').toString();
            const key = keyRaw.toLowerCase();
            const isRedo = (key === 'z' && evt.shiftKey) || key === 'y';
            // Delete/backspace should work without modifier
            if (key === 'delete' || key === 'backspace') {
                const primaryId = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds[0] : coverBuilderState.selectedId;
                if (primaryId) {
                    if (window?.HOA_CONFIG?.debug) console.debug('cover delete key pressed', {
                        primaryId
                    });
                    evt.preventDefault();
                    evt.stopPropagation();
                    evt.stopImmediatePropagation();
                    handleCoverDeleteClick(evt, primaryId);
                }
                return;
            }

            if (!mod) return;
            if (key === 'z' || isRedo) {
                evt.preventDefault();
                evt.stopPropagation();
                evt.stopImmediatePropagation();
                ensureCoverHistoryInitialized();
                if (isRedo) {
                    redoCoverChange();
                } else {
                    undoCoverChange();
                }
            }
            if (key === 's') {
                // Prevent browser save dialog when focused in cover builder
                evt.preventDefault();
                evt.stopPropagation();
                evt.stopImmediatePropagation();
            }
        };

        dlg.addEventListener('keydown', coverKeyHandler, true);
        if (!window._coverKeyListener) {
            window._coverKeyListener = (evt) => coverKeyHandler(evt);
            window.addEventListener('keydown', window._coverKeyListener, true);
        }
        if (!window._coverKeyDocListener) {
            window._coverKeyDocListener = (evt) => coverKeyHandler(evt);
            document.addEventListener('keydown', window._coverKeyDocListener, true);
        }

        // Delete selected element with Delete key (avoid interfering with text inputs)
        dlg.addEventListener('keydown', (evt) => {
            const tag = (evt.target && evt.target.tagName || '').toLowerCase();
            if (tag === 'input' || tag === 'textarea' || tag === 'select' || evt.target?.isContentEditable) return;
            if (evt.key === 'Delete' || evt.key === 'Backspace') {
                const primaryId = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds[0] : coverBuilderState.selectedId;
                if (primaryId) {
                    handleCoverDeleteClick(evt, primaryId);
                }
            }
        }, true);
    }

    /**
     * Create the HTML content for the Publication Properties modal
     */
    function createPublicationPropertiesModalContent(templateName, selectedFormat, yamlData) {
        const displayName = templateName.replace(/_/g, ' ');

        return `
            <div style="height: 100%; overflow-y: auto; padding: 10px;">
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
                <hr style="margin: 20px 0;">
                <p style="margin-top: 15px; margin-bottom: 10px;">
                    <strong>Note:</strong> Not all properties are available for certain formats. See tooltips.
                </p>
               <div id="tocControls" style="display: grid; grid-template-columns: 25% 25% 25% 25%; gap: 0px; margin-bottom: 15px;">
                    <div style="text-align: center;">
                        <label for="modal_yamlToc" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Table of Contents:</label>
                        <input type="checkbox" id="modal_yamlToc" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Include a table of contents in the document"
                               onchange="updateTocControls()">
                    </div>
                     <div id="tocSeparateContainer" style="text-align: center;">
                        <label for="modal_yamlTocSeparate" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Separate Page:</label>
                        <input type="checkbox" id="modal_yamlTocSeparate" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Put table of contents on its own page (PDF format only)"
                               >
                    </div>
                    <div id="tocLevelsContainer" style="text-align: center;>
                        <label for="modal_yamlTocLevels" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Levels:</label>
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
                    <div id="tocFloatContainer" style="text-align: center;">
                        <label for="modal_yamlTocFloat" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Floating TOC:</label>
                        <input type="checkbox" id="modal_yamlTocFloat" style="transform: scale(1.2)"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Make table of contents float on the side (HTML format only)"
                               >
                    </div>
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
                <hr style="margin: 20px 0;">
                <div style="display: flex; flex-direction: column; gap: 15px; margin-bottom: 15px;">
                    <div>
                        <label for="modal_accentColor" style="display: block; font-weight: bold; margin-bottom: 5px; font-size: 0.8em;">Accent Color <span style="margin-left:10px; color:#888; font-weight:400;">(For title, headings and cover accents)</span></label>
                        <div style="display:flex; align-items:center; gap:12px; margin-bottom:6px;">
                            <input type="color" id="modal_accentColor"
                               style="width:54px; height:32px; border:1px solid #aaa; border-radius:4px; padding:2px; cursor:pointer; background:none;"
                               data-toggle="tooltip"
                               data-placement="top"
                               title="Primary accent color for headings, SVG fills, and derived shades"
                               oninput="updateAccentSwatches(); renderCoverColorSwatches();" onchange="updateAccentSwatches(); renderCoverColorSwatches();">
                            <span id="modal_accentColorHex" style="font-family:monospace; font-size:0.85em; color:#333;"></span>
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
                                            <button id="coverAddElementBtn" class="btn btn-primary btn-sm" style="padding:4px 10px;" onclick="addSelectedCoverElement()" disabled>Add</button>
                                        </div>
                                        <div id="coverElementListRow" style="display:block; position:relative;">
                                            <div id="coverElementTreeShell" style="border:1px solid #ced4da; border-radius:4px; overflow:hidden; position:relative; transition:max-height 0.15s ease;">
                                                <div id="coverElementTree" style="max-height:200px; overflow:auto; padding:4px 40px 4px 4px; font-size:0.9em;">
                                                </div>
                                                <div id="coverElementSelectOverlay" onclick="toggleCoverElementList()" style="position:absolute; top:0; right:0; bottom:0; width:28px; display:flex; align-items:center; justify-content:center; pointer-events:auto; cursor:pointer; background:#d9d9d9; z-index:2;">
                                                    <span aria-hidden="true" id="coverElementInlineChevron" style="font-size:24px; line-height:1; color:#666;">▾</span>
                                                </div>
                                            </div>
                                        </div>
                                        <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:6px;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">X</label>
                                                <input id="coverInputX" type="number" class="form-control form-control-sm" onchange="updateCoverElementField('x', this.value)">
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Y</label>
                                                <input id="coverInputY" type="number" class="form-control form-control-sm" onchange="updateCoverElementField('y', this.value)">
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Z-layer</label>
                                                <input id="coverInputZ" type="number" class="form-control form-control-sm" onchange="updateCoverElementField('z', this.value)">
                                            </div>
                                        </div>
                                        <div style="display:grid; grid-template-columns:1.25fr auto 1.25fr 1.15fr; gap:2px; align-items:end;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Width</label>
                                                <input id="coverInputW" type="number" class="form-control form-control-sm" onchange="updateCoverElementField('width', this.value)">
                                            </div>
                                            <div style="display:flex; align-items:center; justify-content:center; margin-top:20px;">
                                                <button id="coverAspectToggle" class="btn btn-light btn-sm" type="button" onclick="toggleCoverAspectLock()" title="Toggle aspect ratio lock" style="padding:4px 2px; min-width:32px;">
                                                    <span id="coverAspectIcon">🔗</span>
                                                </button>
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Height</label>
                                                <input id="coverInputH" type="number" class="form-control form-control-sm" onchange="updateCoverElementField('height', this.value)">
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Scale</label>
                                                <input id="coverInputScale" type="number" step="0.05" min="0.01" class="form-control form-control-sm" onchange="updateCoverElementField('scale', this.value)">
                                            </div>
                                        </div>
                                        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
                                            <span style="font-weight:600;">Transform</span>
                                            <button class="btn btn-light btn-sm" style="width:28px; height:28px; padding:0; display:flex; align-items:center; justify-content:center;" title="Flip horizontally" onclick="flipCoverElement('x')"><span class="material-icons" aria-hidden="true" style="font-size:18px; line-height:1;">flip</span></button>
                                            <button class="btn btn-light btn-sm" style="width:28px; height:28px; padding:0; display:flex; align-items:center; justify-content:center;" title="Flip vertically" onclick="flipCoverElement('y')"><span class="material-icons" aria-hidden="true" style="font-size:18px; line-height:1; display:inline-block; transform: rotate(90deg);">flip</span></button>
                                            <button class="btn btn-light btn-sm" style="width:28px; height:28px; padding:0; display:flex; align-items:center; justify-content:center;" title="Rotate 90° clockwise" onclick="rotateCoverElement()"><span class="material-icons" aria-hidden="true" style="font-size:18px; line-height:1;">rotate_right</span></button>
                                            <span style="display:inline-block; width:1px; height:22px; background:#ccc; margin:0 6px;"></span>
                                            <button class="btn btn-outline-primary btn-sm" style="height:28px; padding:0 8px; display:flex; align-items:center; gap:4px;" title="Replace cover photo" onclick="changeCoverPhoto()">
                                                <i class="far fa-image" aria-hidden="true"></i>
                                                <span style="font-size:12px;">Change Photo</span>
                                            </button>
                                        </div>
                                        <div style="display:flex; flex-direction:column; gap:6px;">
                                            <div>
                                                <hr style="margin:8px 0 6px;">
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Color</label>
                                                <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                                                    <div style="display:flex; gap:4px; align-items:center;">
                                                        <button id="coverColorModeFill" type="button" class="btn btn-light btn-sm" style="width:32px; height:32px; padding:0; display:flex; align-items:center; justify-content:center; background:#f8f9fa;" title="Fill color" onclick="setCoverColorMode('fill')"><i class="fas fa-fill-drip" style="color:#222; font-size:16px;"></i></button>
                                                        <button id="coverColorModeStroke" type="button" class="btn btn-light btn-sm" style="width:32px; height:32px; padding:0; display:flex; align-items:center; justify-content:center; background:#f8f9fa;" title="Stroke color" onclick="setCoverColorMode('stroke')"><i class="far fa-square" style="color:#222; font-size:19px;"></i></button>
                                                    </div>
                                                    <span style="display:inline-block; width:1px; height:24px; background:#ccc; margin:0 6px;"></span>
                                                    <input id="coverInputColor" type="color" class="form-control form-control-sm" style="width:60px; padding:0;" title="Select any color" onchange="handleCoverColorInputChange(this.value)">
                                                    <div style="display:flex; align-items:center; gap:6px; flex:1 1 auto; flex-wrap:wrap;">
                                                        <div id="coverColorSwatches" style="display:flex; gap:4px; flex-wrap:wrap; flex:1 1 auto;"></div>
                                                        <div style="display:flex; align-items:center; gap:4px; min-width:140px;">
                                                            <label style="margin:0; font-weight:bold; font-size:0.8em;">Stroke Width</label>
                                                            <input id="coverInputStrokeWidth" type="number" min="0" step="0.5" class="form-control form-control-sm" style="width:70px;" onchange="updateCoverElementField('strokeWidth', this.value)">
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div style="display:grid; grid-template-columns:auto 1fr auto; gap:6px; align-items:center;">
                                                <span style="font-weight:bold; font-size:0.8em;">Opacity</span>
                                                <input id="coverInputOpacity" type="range" min="0" max="100" step="1" class="form-control-range" onchange="updateCoverElementField('opacity', this.value)">
                                                <div style="display:flex; align-items:center; gap:4px;">
                                                    <input id="coverInputOpacityNumber" type="number" min="0" max="100" step="1" class="form-control form-control-sm" style="width:70px;" onchange="updateCoverElementField('opacity', this.value)">
                                                    <span style="font-weight:bold; font-size:0.8em;">%</span>
                                                </div>
                                            </div>
                                        </div>
                                        <hr style="margin:8px 0 6px;">
                                        <div style="display:grid; grid-template-columns:2fr 1fr; gap:6px;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Family</label>
                                                <select id="coverInputFontFamily" class="form-control form-control-sm" onchange="updateCoverElementFont('family', this.value)"></select>
                                            </div>
                        
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Size</label>
                                                <input id="coverInputFontSize" type="number" class="form-control form-control-sm" onchange="updateCoverElementFont('size', this.value)">
                                            </div>
                                        </div>
                                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:6px;">
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Weight</label>
                                                <select id="coverInputFontWeight" class="form-control form-control-sm" onchange="updateCoverElementFont('weight', this.value)">
                                                    <option value="normal">normal</option>
                                                    <option value="bold">bold</option>
                                                    <option value="600">600</option>
                                                    <option value="700">700</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label style="display:block; font-weight:bold; margin-bottom:5px; font-size:0.8em;">Font Style</label>
                                                <select id="coverInputFontStyle" class="form-control form-control-sm" onchange="updateCoverElementFont('style', this.value)">
                                                    <option value="normal">normal</option>
                                                    <option value="italic">italic</option>
                                                    <option value="oblique">oblique</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div style="display:flex; gap:6px; flex-wrap:wrap;"></div>
                                        <div>
                                            <label style="font-weight:600;">Text (read-only for defaults)</label>
                                            <textarea id="coverInputText" rows="2" class="form-control form-control-sm" onchange="updateCoverElementField('text', this.value)"></textarea>
                                        </div>
                                    </div>
                                </div>
                                <div style="display:flex; flex-direction:column; gap:10px; width:100%; overflow:hidden;">
                                    <div style="width:100%; max-width:100%; border:1px solid #ccc; border-radius:4px; background:#fff; display:flex; flex-direction:column; overflow:hidden; box-sizing:border-box;">
                                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; font-weight:600; font-size:0.9em; padding:8px 10px; border-bottom:1px solid #eee; background:#fff;">
                                            <span>Edit Cover</span>
                                            <div style="display:flex; align-items:center; gap:8px;">
                                                <span id="coverPreviewZoomLabel" style="font-size:0.85em; color:#555; min-width:44px; text-align:right;">100%</span>
                                                <button type="button" aria-label="Zoom out" title="Zoom out" onclick="adjustCoverPreviewZoom(-0.1)" style="border:1px solid #d0d0d0; background:#f8f9fa; border-radius:4px; width:30px; height:30px; display:flex; align-items:center; justify-content:center; padding:0;">
                                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                        <circle cx="11" cy="11" r="7" stroke="#444" stroke-width="2" />
                                                        <line x1="20" y1="20" x2="15.65" y2="15.65" stroke="#444" stroke-width="2" stroke-linecap="round" />
                                                        <line x1="8" y1="11" x2="14" y2="11" stroke="#444" stroke-width="2" stroke-linecap="round" />
                                                    </svg>
                                                </button>
                                                <button type="button" aria-label="Zoom in" title="Zoom in" onclick="adjustCoverPreviewZoom(0.1)" style="border:1px solid #d0d0d0; background:#f8f9fa; border-radius:4px; width:30px; height:30px; display:flex; align-items:center; justify-content:center; padding:0;">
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
                                        <div style="display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap; align-items:center; margin-bottom:8px;">
                                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                                            <label for="coverExportFormatSelect" style="margin:0; font-size:0.85em; color:#555;">Export as</label>
                                            <select id="coverExportFormatSelect" class="form-control form-control-sm" style="width:150px; min-width:140px;" onchange="handleCoverExportFormatChange(this.value)">
                                                <option value="png-24">PNG-24 (lossless)</option>
                                                <option value="jpeg-medium">JPEG – Medium</option>
                                                <option value="jpeg-medium-high">JPEG – Medium-High</option>
                                                <option value="jpeg-high">JPEG – High</option>
                                            </select>
                                        </div>
                                        <img id="coverComposeSpinner" src="<?php echo $url_path_kit_images; ?>processing.gif" alt="Processing" style="display:none; width:27px; height:27px;" />
                                        <button class="dialog-button" title="Save as template that can be used to create similar covers for your other documents." onclick="saveCoverAsTemplate()">Save as Template</button>
                                        <button class="dialog-button" title="Save your changes for this document cover." onclick="composeCoverNow()">Save Cover</button>
                                    </div>
                                        <div style="display:flex; gap:3px; justify-content:flex-end; flex-wrap:wrap; align-items:center; margin-bottom:0;">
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
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }

    /**
     * Initialize the publication properties form with existing data
     */
    function initializePublicationPropertiesForm(yamlData) {
        console.log('🔧 Initializing publication properties form with data:', yamlData);

        if (!yamlData) return;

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
            updateAccentSwatches();
        }

        // Cover template (stored separately, not a simple text field). Use last saved as fallback.
        // Prefer edited SVG if present, then template path. Never prefer output PNG (proof only).
        const reconstructedTpl = coverUrlFromMeta(yamlData.cover || {});
        currentCoverTemplate = (
            (yamlData.cover && yamlData.cover.output_svg) ||
            yamlData.cover_output_svg ||
            yamlData.cover_template ||
            reconstructedTpl ||
            (fullYamlObjectForModal && fullYamlObjectForModal.cover && fullYamlObjectForModal.cover.output_svg) ||
            (fullYamlObjectForModal && fullYamlObjectForModal.cover_template) ||
            lastSavedCoverTemplate ||
            (coverBuilderState.savedSvgUrl || '')
        ).trim();
        if (!lastSavedCoverTemplate && currentCoverTemplate) {
            lastSavedCoverTemplate = currentCoverTemplate;
        }
        coverPreviewCleared = false;

        // Cover builder state (if present in YAML)
        const fileUtilsUrl = window.fileUtilsUrl || "<?php echo $url_path_file_utils; ?>";
        const buildServedPhotoUrl = (path) => {
            if (!path) return '';
            if (/^https?:/i.test(path) || path.startsWith('data:')) return path;
            const cleanPath = stripDocsFactoryPrefix(path);
            const isAuthorMode = !!(window.HOA_CONFIG?.session?.authorMode || COVER_IS_AUTHOR_MODE);
            const authorId = window.HOA_CONFIG?.session?.authorId || getAuthorID() || '';
            const assnId = window.HOA_CONFIG?.session?.uid || COVER_SESSION_USER_ID || '';
            const userId = isAuthorMode ? authorId : assnId;
            return `${fileUtilsUrl}?action=getFile&assn_ID=${encodeURIComponent(userId || '')}&path=${encodeURIComponent(cleanPath)}`;
        };

        const coverEnabled = (typeof yamlData.cover_enabled === 'boolean') ? yamlData.cover_enabled : (typeof yamlData.cover === 'boolean' ? yamlData.cover : true);
        setCheckboxValue('modal_coverEnabled', coverEnabled);
        ensureIsAuthorModeFunction();
        setCoverCollapse(coverEnabled);
        // Keep collapse state in sync with saved flag

        coverAssetExistenceCache.clear();

        if (fullYamlObjectForModal && fullYamlObjectForModal.cover) {
            coverBuilderState.outputRasterUrl = fullYamlObjectForModal.cover.output_png || fullYamlObjectForModal.cover.output_jpg || '';
            coverBuilderState.outputRasterPngUrl = fullYamlObjectForModal.cover.output_png || '';
            coverBuilderState.outputRasterJpgUrl = fullYamlObjectForModal.cover.output_jpg || fullYamlObjectForModal.cover.output_jpeg || '';
            coverBuilderState.outputPath = fullYamlObjectForModal.cover.output_path || '';
            coverBuilderState.outputPdf = fullYamlObjectForModal.cover.output_pdf || '';
            coverBuilderState.outputPdfPath = fullYamlObjectForModal.cover.output_pdf_path || '';
            const storedPath = fullYamlObjectForModal.cover.photo_path || fullYamlObjectForModal.cover.photo_local_path || '';
            const storedHref = fullYamlObjectForModal.cover.photo_href || '';
            coverBuilderState.photoLocalPath = storedPath || '';
            // Prefer doc-local served URL when a path exists; otherwise fall back to stored href
            const docLocalHref = storedPath ? buildServedPhotoUrl(storedPath) : '';
            coverBuilderState.photoHref = docLocalHref || storedHref;
            coverBuilderState.photoId = fullYamlObjectForModal.cover.photo_id || '';
            coverBuilderState.exportFormat = fullYamlObjectForModal.cover.export_format || coverBuilderState.exportFormat || 'png-24';
            coverBuilderState.exportQuality = fullYamlObjectForModal.cover.export_quality || getExportQualityForFormat(coverBuilderState.exportFormat);
            coverBuilderState.authorOmitBylinePermission = !!(fullYamlObjectForModal.cover.author_omit_byline_permission || fullYamlObjectForModal.author_omit_byline_permission);
            coverBuilderState.savedSvgUrl = fullYamlObjectForModal.cover.output_svg || coverBuilderState.savedSvgUrl;
            coverBuilderState.savedSvgPath = fullYamlObjectForModal.cover.output_svg_path || coverBuilderState.savedSvgPath;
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
            if (!coverBuilderState.outputPdf && (coverBuilderState.savedSvgUrl || coverBuilderState.savedSvgPath)) {
                coverBuilderState.outputPdf = deriveSiblingAsset(coverBuilderState.savedSvgUrl || coverBuilderState.savedSvgPath, 'pdf');
            }
            if (!coverBuilderState.outputRasterUrl && (coverBuilderState.savedSvgUrl || coverBuilderState.savedSvgPath)) {
                const derivedJpg = deriveSiblingAsset(coverBuilderState.savedSvgUrl || coverBuilderState.savedSvgPath, 'jpg');
                coverBuilderState.outputRasterUrl = derivedJpg;
                coverBuilderState.outputRasterJpgUrl = derivedJpg;
            }
        } else {
            coverBuilderState.outputRasterUrl = '';
            coverBuilderState.outputRasterPngUrl = '';
            coverBuilderState.outputRasterJpgUrl = '';
            coverBuilderState.outputPath = '';
            coverBuilderState.outputPdf = '';
            coverBuilderState.outputPdfPath = '';
            coverBuilderState.photoHref = '';
            coverBuilderState.photoLocalPath = '';
            coverBuilderState.photoId = '';
            coverBuilderState.exportFormat = coverBuilderState.exportFormat || 'png-24';
            coverBuilderState.exportQuality = getExportQualityForFormat(coverBuilderState.exportFormat);
            coverBuilderState.authorOmitBylinePermission = false;
            coverBuilderState.savedSvgUrl = '';
            coverBuilderState.savedSvgPath = '';
        }

        // Pre-cache normalized cover asset URLs so buttons enable immediately on open
        [coverBuilderState.savedSvgUrl, coverBuilderState.outputRasterUrl, coverBuilderState.outputRasterPngUrl, coverBuilderState.outputRasterJpgUrl, coverBuilderState.outputPdf]
        .map(normalizeCoverAssetUrl)
            .forEach((u) => rememberCoverAssetExistence(u, !!u));

        // If we have a doc-local photo, rebind background to it to avoid fallback to cover_templates
        const docLocalPhotoHref = coverBuilderState.photoHref || (coverBuilderState.photoLocalPath ? buildServedPhotoUrl(coverBuilderState.photoLocalPath) : '');
        if (docLocalPhotoHref && coverBuilderState.background && coverBuilderState.background.dataUrl) {
            coverRebuildBackgroundSvg(docLocalPhotoHref, null, 'reload-doc-local-photo');
        }

        updateCoverDownloadButtons();
        validateCoverDownloadSources();

        // Sync export format dropdown with state
        const exportSel = document.getElementById('coverExportFormatSelect');
        if (exportSel) {
            exportSel.value = coverBuilderState.exportFormat || 'png-24';
        }
        const omitChk = document.getElementById('modal_authorOmitBylinePermission');
        if (omitChk) omitChk.checked = !!coverBuilderState.authorOmitBylinePermission;
        updateBylinePermissionVisibility();
        // If permission is granted, default-hide the byline element in the list view
        if (coverBuilderState.authorOmitBylinePermission && Array.isArray(coverBuilderState.elements)) {
            const bylineEl = coverBuilderState.elements.find(e => (e.id || '').toLowerCase() === 'byline');
            if (bylineEl) {
                bylineEl.visible = false;
            }
        }

        updateCoverTemplatePreview();
        updateCoverTemplateStatusLabel();

        // Seed undo/redo history for cover builder after template load
        ensureCoverHistoryInitialized();
        coverBuilderState.dirty = false; // initial history seed is not a user edit

        // Refresh accent swatches after fields are set (accent input is already
        // assigned above, so this will render the correct palette immediately)
        updateAccentSwatches();
        renderCoverColorSwatches();

        // Show saved palette from YAML if present
        if (fullYamlObjectForModal && fullYamlObjectForModal.accent_palette) {
            renderPaletteInspector('modal_accentPaletteInspector', fullYamlObjectForModal.accent_palette, 'Palette saved in YAML');
        }

        // Reapply saved cover text (including Byline) to overlays after fields are populated
        try {
            applyCoverTextFromDialog().then(() => {
                renderCoverOverlay(coverBuilderState.background);
            });
        } catch (e) {
            console.warn('cover text reapply failed', e);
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

        // Final refresh after all state is seeded: preview and download buttons
        (async () => {
            try {
                coverAssetExistenceCache.clear();
                await refreshCoverAssetsFromFolder();
                await updateCoverTemplatePreview();
                updateCoverTemplateStatusLabel();
                updateCoverDownloadButtons();
                await validateCoverDownloadSources();
            } catch (e) {
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover refresh after init failed', e);
                }
            }
        })();

        // Update dependent controls after populating
        updateTocControls();
        updateSectionControls();
        updateAuthorPreview();

        // Initialize Bootstrap tooltips for modal form elements
        setTimeout(() => {
            $('#modal_dialog [data-toggle="tooltip"]').each(function() {
                $(this).tooltip({
                    trigger: 'hover',
                    html: true,
                    container: 'body',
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

        console.log('✅ Publication properties form initialized with existing data');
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
    function applyAccentHueRemapToStyledElements(accentHex, opts = {}) {
        const baseNorm = normalizeHexColor(accentHex) || cssColorToHex(accentHex) || ACCENT_DEFAULT;
        if (!baseNorm || !Array.isArray(coverBuilderState?.elements)) return false;
        let changed = false;
        const remapColor = (val) => {
            const norm = normalizeHexColor(val) || cssColorToHex(val);
            if (!norm) return val;
            if (isNeutralHex(norm)) return val;
            return remapToAccentHue(norm, baseNorm, opts);
        };
        coverBuilderState.elements.forEach(el => {
            if (!el) return;
            const isShape = el.type === 'shape' || el.type === 'clip';
            if (!isShape) return; // leave text unchanged
            if (el.color && el.colorFromStyle) {
                const next = remapColor(el.color);
                if (next && next !== el.color) {
                    el.color = next;
                    changed = true;
                }
            }
            if (el.stroke && el.strokeFromStyle && el.stroke !== 'none' && el.stroke !== 'transparent') {
                const nextStroke = remapColor(el.stroke);
                if (nextStroke && nextStroke !== el.stroke) {
                    el.stroke = nextStroke;
                    changed = true;
                }
            }
        });
        return changed;
    }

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

    function updateAccentSwatches() {
        const input = document.getElementById('modal_accentColor');
        if (!input) return;
        const base = input.value || ACCENT_DEFAULT;
        const palette = buildAccentPalette(base);

        // Update hex label beside the picker
        const hexSpan = document.getElementById('modal_accentColorHex');
        if (hexSpan) hexSpan.textContent = base;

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

        // Recolor the active cover after the accent changes
        scheduleAccentCoverReapply();
    }

    function scheduleAccentCoverReapply() {
        if (!currentCoverTemplate && !coverBuilderState.background) return;
        if (coverAccentApplyTimer) clearTimeout(coverAccentApplyTimer);
        coverAccentApplyTimer = setTimeout(() => {
            applyAccentToActiveCover(true);
        }, 120);
    }

    async function applyAccentToActiveCover(forceBgReload = true) {
        const accentHex = getElementValue('modal_accentColor') || ACCENT_DEFAULT;
        if (!accentHex) return;
        if (!currentCoverTemplate && !coverBuilderState.background) return;

        // Determine template source; default to shared when unknown so shared/global recoloring applies
        const tplInfo = parseCoverTemplateLocation(currentCoverTemplate || '');
        if (!coverTemplateSource && tplInfo?.source) coverTemplateSource = tplInfo.source;
        const isUserTemplate = coverTemplateSource === 'user';

        coverColorsAdjusted = false;
        coverHueAdjusted = false;

        if (forceBgReload && currentCoverTemplate) {
            try {
                const bg = await loadCoverTemplateBackground(currentCoverTemplate, accentHex);
                if (bg) coverBuilderState.background = bg;
            } catch (err) {
                console.warn('cover accent background reload failed', err);
            }
        }

        if (!isUserTemplate) {
            try {
                await maybeApplyAccentPaletteToElements();
            } catch (err) {
                console.warn('cover accent palette apply failed', err);
            }
            const hueChanged = applyAccentHueRemapToStyledElements(accentHex);
            if (hueChanged) coverHueAdjusted = true;
        }

        renderCoverOverlay(coverBuilderState.background);
        renderCoverElementList();
    }

    function extractOverlayElements(svgDoc, context = 'default') {
        console.log('cover overlay extract start', {
            hasDoc: !!svgDoc,
            context
        });
        if (!svgDoc) return [];
        // getElementById is unreliable on DOMParser SVG docs; use querySelector
        const overlay = svgDoc.querySelector('#hoakit-overlays') || svgDoc.getElementById('hoakit-overlays');
        if (!overlay) {
            console.warn('extractOverlayElements: hoakit-overlays group not found in SVG doc', {
                context
            });
            return [];
        }
        if (!overlay.childNodes || overlay.childNodes.length === 0) {
            console.warn('extractOverlayElements: hoakit-overlays group is empty', {
                context
            });
            return [];
        }
        // Debug: summarize overlay nodes
        const overlayTags = Array.from(overlay.querySelectorAll('*')).map(n => (n.tagName || '').toLowerCase());
        console.debug('cover overlay debug', {
            context,
            totalNodes: overlayTags.length,
            tagCounts: overlayTags.reduce((acc, t) => {
                acc[t] = (acc[t] || 0) + 1;
                return acc;
            }, {})
        });
        const elems = [];
        let z = 0;
        const toNum = (v, d = 0) => {
            const n = parseFloat(v);
            return Number.isFinite(n) ? n : d;
        };
        // Build class style map from <style> blocks so stroke widths/colors on lines survive round-trip
        const classStyles = (() => {
            const map = {};
            const styles = Array.from(svgDoc.querySelectorAll('style'));
            const parseBlock = (txt) => {
                // capture .class { ... } blocks and also stroke/width/linecap defaults
                const re = /\.([a-zA-Z0-9_-]+)\s*\{([^}]+)\}/g;
                let m;
                while ((m = re.exec(txt)) !== null) {
                    const cls = m[1];
                    const body = m[2];
                    const props = {};
                    body.split(';').forEach(p => {
                        const [k, v] = p.split(':').map(x => x && x.trim());
                        if (!k || !v) return;
                        props[k.toLowerCase()] = v;
                    });
                    map[cls] = props;
                }
            };
            styles.forEach(s => parseBlock(s.textContent || ''));
            return map;
        })();

        const styleMap = (node) => {
            const out = {};
            // inline styles
            const inline = (node.getAttribute && node.getAttribute('style')) || '';
            if (inline) {
                inline.split(';').map(p => p.trim()).filter(Boolean).forEach(kv => {
                    const [k, v] = kv.split(':').map(x => x && x.trim());
                    if (k && v) out[k.toLowerCase()] = v;
                });
            }
            // class styles
            const clsList = ((node.getAttribute && node.getAttribute('class')) || '').split(/\s+/).filter(Boolean);
            clsList.forEach(c => {
                const props = classStyles[c];
                if (props) Object.assign(out, props);
            });
            return out;
        };
        const pickOpacity = (node) => {
            const styles = styleMap(node);
            const fo = toNum(node.getAttribute('fill-opacity'), NaN);
            const so = toNum(node.getAttribute('stroke-opacity'), NaN);
            const o = toNum(node.getAttribute('opacity'), NaN);
            const fos = toNum(styles['fill-opacity'], NaN);
            const sos = toNum(styles['stroke-opacity'], NaN);
            const os = toNum(styles['opacity'], NaN);
            const val = [fo, fos, o, os, so, sos].find(v => Number.isFinite(v));
            return Number.isFinite(val) ? val : 1;
        };
        const measureWithContext = (node) => {
            try {
                const root = svgDoc.documentElement;
                if (!root) return null;
                const tempSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                // Preserve sizing to make transforms accurate
                const vb = root.getAttribute('viewBox');
                if (vb) tempSvg.setAttribute('viewBox', vb);
                const w = root.getAttribute('width');
                const h = root.getAttribute('height');
                if (w) tempSvg.setAttribute('width', w);
                if (h) tempSvg.setAttribute('height', h);
                tempSvg.style.position = 'absolute';
                tempSvg.style.visibility = 'hidden';
                tempSvg.style.pointerEvents = 'none';
                const clone = node.cloneNode(true);
                tempSvg.appendChild(clone);
                document.body.appendChild(tempSvg);
                const bb = clone.getBBox();
                document.body.removeChild(tempSvg);
                return bb;
            } catch (_e) {
                return null;
            }
        };
        const nodeList = overlay.querySelectorAll('text,image,rect,polygon,path,line,ellipse,g');
        nodeList.forEach(node => {
            if (!node || node.nodeType !== 1) return;
            const tag = (node.tagName || '').toLowerCase();
            const idRaw = node.getAttribute('id') || `${tag}_${z}`;
            const id = idRaw.toLowerCase();
            const opacity = pickOpacity(node);
            const styles = styleMap(node);
            const hiddenAttr = node.getAttribute('data-hidden');
            const displayAttr = node.getAttribute('display') || styles['display'] || '';
            const visible = !(hiddenAttr === '1' || displayAttr === 'none');
            // Read saved z-index; fall back to document order
            const savedZ = node.getAttribute('data-z');
            const zVal = savedZ != null && savedZ !== '' ? Number(savedZ) : z;
            // Try to use bbox within a measured SVG context to include transforms
            let bbox = measureWithContext(node);
            if (!bbox || (!bbox.width && !bbox.height && !bbox.x && !bbox.y)) {
                try {
                    bbox = node.getBBox();
                } catch (_e) {}
            }
            const x = bbox ? bbox.x : toNum(node.getAttribute('x'), 0);
            let y = bbox ? bbox.y : toNum(node.getAttribute('y'), 0);
            const w = bbox ? bbox.width : toNum(node.getAttribute('width'), 0);
            const h = bbox ? bbox.height : toNum(node.getAttribute('height'), 0);

            if (tag === 'text') {
                // Read tspan children individually and join with newlines so
                // word-wrapped lines round-trip correctly (node.textContent would
                // concatenate them without any separator).
                const tspans = Array.from(node.querySelectorAll('tspan'));
                const textContent = tspans.length ?
                    tspans.map(ts => ts.textContent || '').join('\n').trim() :
                    (node.textContent || '').trim();
                const fs = toNum(node.getAttribute('font-size'), h || 18);
                const fam = canonicalizeFontFamilyForSvg(node.getAttribute('font-family') || 'OpenSans') || 'OpenSans';
                const color = node.getAttribute('fill') || '#000000';
                // Prefer data-width/data-height saved at write time; otherwise use bbox size
                const savedW = toNum(node.getAttribute('data-width'), 0);
                const savedH = toNum(node.getAttribute('data-height'), 0);
                const finalW = savedW || (w || Math.max(fs * 2, (textContent.length ? fs * 0.6 * textContent.length : 0), 20));
                const finalH = savedH || (h || fs * 1.2);
                // Nudge upward only for shared/global templates (AI exports baseline vs bbox top)
                const shouldNudge = (typeof coverTemplateSource === 'string' && coverTemplateSource.toLowerCase() === 'shared');
                if (shouldNudge) {
                    y = y - (fs * 0.9);
                }
                const lockedAttr = node.getAttribute('data-locked');
                const locked = lockedAttr === '1' || lockedAttr === 'true';
                elems.push({
                    id,
                    displayId: idRaw,
                    type: 'text',
                    x,
                    y,
                    width: finalW,
                    height: finalH,
                    color,
                    opacity,
                    font: {
                        size: fs,
                        weight: node.getAttribute('font-weight') || 'normal',
                        style: node.getAttribute('font-style') || 'normal',
                        family: fam
                    },
                    text: textContent,
                    z: zVal,
                    locked,
                    visible
                });
                z++;
                return;
            }

            if (tag === 'image') {
                const href = node.getAttribute('href') || node.getAttribute('xlink:href') || '';
                const lockedAttr = node.getAttribute('data-locked');
                const locked = lockedAttr === '1' || lockedAttr === 'true';
                elems.push({
                    id,
                    displayId: idRaw,
                    type: 'image',
                    x,
                    y,
                    width: w,
                    height: h,
                    imagePath: href,
                    opacity,
                    z: zVal,
                    locked,
                    visible
                });
                z++;
                return;
            }

            if (['rect', 'polygon', 'path', 'line', 'ellipse', 'g'].includes(tag)) {
                const fill = node.getAttribute('fill') || styles['fill'] || node.getAttribute('stroke') || styles['stroke'] || '#000000';
                const strokeAttr = node.getAttribute('stroke');
                const strokeStyle = styles['stroke'];
                const strokeRaw = (strokeAttr !== null && strokeAttr !== undefined && strokeAttr !== '') ?
                    strokeAttr :
                    ((strokeStyle !== null && strokeStyle !== undefined && strokeStyle !== '') ? strokeStyle : null);
                const strokeWidthAttr = toNum(node.getAttribute('stroke-width'), NaN);
                const strokeWidthStyle = toNum(styles['stroke-width'], NaN);
                let stroke = (strokeRaw === null || strokeRaw === undefined) ? 'none' : strokeRaw;
                if (stroke === 'transparent') stroke = 'none';
                let strokeWidth = Number.isFinite(strokeWidthAttr) ? strokeWidthAttr :
                    (Number.isFinite(strokeWidthStyle) ? strokeWidthStyle : (tag === 'line' ? 1 : 0));
                // If stroke is explicitly none/transparent, force strokeWidth to 0 even if an attr/style carried a default
                if (stroke === 'none' || stroke === 'transparent') {
                    strokeWidth = 0;
                }
                let shapeKind = 'rect';
                if (tag === 'polygon') shapeKind = 'polygon';
                else if (tag === 'path') shapeKind = 'path';
                else if (tag === 'line') shapeKind = 'line';
                else if (tag === 'ellipse') shapeKind = 'ellipse';
                else if (tag === 'g') shapeKind = 'group';
                const common = {
                    id,
                    displayId: idRaw,
                    type: tag === 'g' ? 'group' : 'shape',
                    x,
                    y,
                    width: w,
                    height: h,
                    color: fill,
                    fill,
                    stroke,
                    strokeWidth,
                    opacity,
                    z: zVal,
                    visible
                };
                z++;
                if (shapeKind === 'polygon' && node.getAttribute('points')) {
                    const ptsStr = node.getAttribute('points');
                    const pts = ptsStr.trim().split(/\s+/).map(p => p.split(/[\s,]/).filter(Boolean).map(Number)).filter(a => a.length === 2 && a.every(Number.isFinite)).map(p => ({
                        x: p[0],
                        y: p[1]
                    }));
                    common.shape = 'polygon';
                    common.points = pts;
                } else if (shapeKind === 'path' && node.getAttribute('d')) {
                    common.shape = 'path';
                    common.pathData = node.getAttribute('d');
                    common.pathViewW = w || 1;
                    common.pathViewH = h || 1;
                    common.pathOffsetX = 0;
                    common.pathOffsetY = 0;
                    common.baseWidth = w || 1;
                    common.baseHeight = h || 1;
                } else if (shapeKind === 'line') {
                    common.shape = 'line';
                    common.x1 = toNum(node.getAttribute('x1'), x);
                    common.y1 = toNum(node.getAttribute('y1'), y);
                    common.x2 = toNum(node.getAttribute('x2'), x + w);
                    common.y2 = toNum(node.getAttribute('y2'), y + h);
                    // Prefer stroke-width from styles for lines; fallback to explicit attr then default 1
                    common.strokeWidth = toNum(node.getAttribute('stroke-width'), toNum(styles['stroke-width'], 1));
                    // Recompute width/height from endpoints to avoid slope when scaling
                    common.width = Math.abs(common.x2 - common.x1) || 1;
                    common.height = Math.abs(common.y2 - common.y1) || 1;
                    console.debug('cover line extract', {
                        id: common.id,
                        rawId: idRaw,
                        cls: (node.getAttribute('class') || ''),
                        stroke: common.stroke,
                        strokeWidth: common.strokeWidth,
                        styles,
                        x1: common.x1,
                        y1: common.y1,
                        x2: common.x2,
                        y2: common.y2,
                        width: common.width,
                        height: common.height
                    });
                } else if (shapeKind === 'ellipse') {
                    common.shape = 'ellipse';
                } else if (shapeKind === 'rect') {
                    common.shape = 'rect';
                }
                elems.push(common);
                return;
            }
        });
        const isSharedTemplate = (typeof coverTemplateSource === 'string' && coverTemplateSource.toLowerCase() === 'shared');
        // Only resort z-order for non-shared templates; for shared (global) templates keep traversal order
        if (!isSharedTemplate) {
            elems.sort((a, b) => (b.z || 0) - (a.z || 0));
        }
        return elems;
    }

    // Cover template helpers
    async function updateCoverTemplatePreview() {
        if (!currentCoverTemplate && !coverPreviewCleared && lastSavedCoverTemplate) {
            currentCoverTemplate = lastSavedCoverTemplate;
        }

        if (coverPreviewCleared && !currentCoverTemplate) {
            coverBuilderState.background = null;
            renderCoverOverlay(null);
            renderCoverElementList();
            updateAddElementAvailability();
            return;
        }

        if (!currentCoverTemplate) {
            coverBuilderState.background = null;
            renderCoverOverlay(null);
            updateAddElementAvailability();
            return;
        }

        // Proof should prefer the SVG template; only fall back to composed PNG when template is non-SVG
        // Load background raster for live overlay preview from the template (not the proof PNG)
        const accentHex = getElementValue('modal_accentColor') || ACCENT_DEFAULT;
        const bg = await loadCoverTemplateBackground(currentCoverTemplate, accentHex);
        coverBuilderState.background = bg;
        const tplInfo = parseCoverTemplateLocation(currentCoverTemplate || bg?.sourceUrl || '');
        coverTemplateSource = tplInfo.source;
        const skipTransformsForLocal = coverTemplateSource === 'author' || coverTemplateSource === 'user';
        coverColorsAdjusted = false;
        coverHueAdjusted = false;
        coverBuilderState.photoSwapCache = null;
        if (bg && Array.isArray(bg.fontFamilies)) {
            coverBuilderState.fontFamilies = bg.fontFamilies;
            populateFontFamilyOptions(bg.fontFamilies);
        }
        const hasSavedElements = Array.isArray(coverBuilderState.elements) && coverBuilderState.elements.length > 0;

        if (skipTransformsForLocal) {
            // Local templates: rely solely on SVG overlays; no YAML rehydration, no heuristics
            let loaded = false;
            if (bg && bg.svgDoc) {
                console.log('cover overlay call: parsed svgDoc (local)', {
                    hasDoc: !!bg?.svgDoc,
                    rootTag: bg?.svgDoc?.documentElement?.tagName,
                    viewBox: bg?.svgDoc?.documentElement?.getAttribute?.('viewBox'),
                    width: bg?.svgDoc?.documentElement?.getAttribute?.('width'),
                    height: bg?.svgDoc?.documentElement?.getAttribute?.('height')
                });
                console.log('cover overlay call: loadCoverFromSavedSvg', {
                    hasDoc: !!bg?.svgDoc,
                    viewW: bg?.width,
                    viewH: bg?.height
                });
                const overlayElems = extractOverlayElements(bg.svgDoc, 'loadCoverFromSavedSvg');
                const protectedIds = (() => {
                    try {
                        const ids = new Set();
                        const imgNodes = Array.from(bg.svgDoc.querySelectorAll('image'));
                        for (const imgNode of imgNodes) {
                            const clipAttr = imgNode.getAttribute('clip-path');
                            if (clipAttr && clipAttr.match(/url\(#.+\)/i)) {
                                const clipId = clipAttr.replace(/.*url\(#([^\)]+)\).*/, '$1');
                                if (clipId) ids.add(clipId.toLowerCase());
                                if (imgNode.id) ids.add(imgNode.id.toLowerCase());
                                break; // take the first clipped image as the background photo
                            }
                        }
                        return ids;
                    } catch (_e) {
                        return new Set();
                    }
                })();

                const filteredOverlay = overlayElems.filter(el => {
                    const idLower = (el.id || el.displayId || '').toLowerCase();
                    if (protectedIds.has(idLower)) return false;
                    // fallback legacy block list only if we did not detect any protected ids
                    if (!protectedIds.size) {
                        return !['photo-1', 'photo_1', 'photo', 'clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1'].includes(idLower);
                    }
                    return true;
                });
                if (filteredOverlay.length) {
                    coverBuilderState.elements = normalizeCoverElements(filteredOverlay);
                    loaded = true;
                } else {
                    coverBuilderState.elements = [];
                }
                // Detect photo frame from saved SVG (mirrors what seedElementsFromSvg does for shared templates)
                if (!coverBuilderState.photoFrame) {
                    const photoNode = bg.svgDoc.querySelector('#photo_1, #photo_x5F_1') ||
                        bg.svgDoc.getElementById('photo_1') ||
                        bg.svgDoc.getElementById('photo_x5F_1');
                    if (photoNode) {
                        try {
                            const pbb = photoNode.getBBox();
                            coverBuilderState.photoFrame = {
                                x: pbb.x,
                                y: pbb.y,
                                width: pbb.width,
                                height: pbb.height,
                                intrinsicWidth: parseFloat(photoNode.getAttribute('width')) || pbb.width || null,
                                intrinsicHeight: parseFloat(photoNode.getAttribute('height')) || pbb.height || null,
                                originalTransform: photoNode.getAttribute('transform') || ''
                            };
                            if (!coverBuilderState.photoHref) {
                                const href = photoNode.getAttribute('href') || photoNode.getAttribute('xlink:href') || '';
                                if (href) coverBuilderState.photoHref = href;
                            }
                        } catch (_pbe) {}
                    }
                }
            }
            if (!loaded) {
                console.warn('Local template missing hoakit-overlays; no elements loaded');
                coverBuilderState.elements = [];
                renderCoverElementList();
                updateAddElementAvailability();
                return;
            }
            // Seed a background proxy element if a photo frame was detected and no proxy exists yet,
            // so the eye icon is available to show/hide the background photo without clicking "Change Photo"
            const hasProxy = coverBuilderState.elements.some(e => e.isBackgroundProxy || e.id === 'photo_user');
            if (!hasProxy && coverBuilderState.photoFrame) {
                const f = coverBuilderState.photoFrame;
                const zMin = coverBuilderState.elements.length ?
                    Math.min(...coverBuilderState.elements.map(e => e.z || 0)) - 1 :
                    -9999;
                const proxy = {
                    id: 'photo_user',
                    displayId: 'photo_1 (background)',
                    type: 'image',
                    x: f.x || 0,
                    y: f.y || 0,
                    width: f.width || f.intrinsicWidth || bg?.width || 800,
                    height: f.height || f.intrinsicHeight || bg?.height || 1100,
                    baseWidth: f.width || f.intrinsicWidth || bg?.width || 800,
                    baseHeight: f.height || f.intrinsicHeight || bg?.height || 1100,
                    opacity: 1,
                    z: zMin,
                    imagePath: coverBuilderState.photoHref || coverBuilderState.photoLocalPath || '',
                    scale: 1,
                    visible: true,
                    isBackgroundProxy: true,
                    locked: false,
                    targetPhotoId: 'photo_x5F_1'
                };
                coverBuilderState.elements.push(proxy);
                coverBuilderState.elements = normalizeCoverElements(coverBuilderState.elements);
            }
        } else {
            if (bg && bg.svgDoc && !hasSavedElements) {
                await seedElementsFromSvg(bg.svgDoc, bg.width, bg.height);
            }
            await applyCoverTextFromDialog();
            await maybeApplyAccentPaletteToElements();
        }

        // Ensure photo frame is hydrated immediately after load so later clicks don't trigger a rebuild that can nudge the background
        if (!coverBuilderState.photoFrame && bg && bg.svgDoc) {
            const hydratedFrame = hydratePhotoFrameFromSvg();
            if (hydratedFrame) {
                coverBuilderState.photoFrame = hydratedFrame;
                const proxyInit = coverBuilderState.elements.find(e => e.isBackgroundProxy);
                if (proxyInit) {
                    proxyInit.x = hydratedFrame.x;
                    proxyInit.y = hydratedFrame.y;
                    proxyInit.width = hydratedFrame.width;
                    proxyInit.height = hydratedFrame.height;
                    proxyInit.baseWidth = hydratedFrame.intrinsicWidth || hydratedFrame.width;
                    proxyInit.baseHeight = hydratedFrame.intrinsicHeight || hydratedFrame.height;
                    // If the template image has an href and we haven't captured it yet, keep it
                    if (!coverBuilderState.photoHref) {
                        coverBuilderState.photoHref = proxyInit.imagePath || coverBuilderState.photoLocalPath || '';
                    }
                }
            }
        }
        // Reapply persisted photo swap if available and file exists
        if ((coverBuilderState.photoHref || coverBuilderState.photoLocalPath) && coverBuilderState.background) {
            const persistedHref = coverBuilderState.photoHref || coverBuilderState.photoLocalPath;
            try {
                const resp = await fetch(persistedHref, {
                    method: 'HEAD',
                    credentials: 'same-origin'
                });
                if (resp.ok) {
                    coverRebuildBackgroundSvg(persistedHref, null, 'persisted-photo-swap');
                } else if (window?.HOA_CONFIG?.debug) {
                    console.debug('persisted photo missing, skipping swap', {
                        href: persistedHref,
                        status: resp.status
                    });
                }
            } catch (_e) {
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('persisted photo check failed, skipping swap', {
                        href: persistedHref
                    });
                }
            }
        }
        // Ensure a selectable background photo proxy exists when a photo frame is present
        (function ensurePhotoProxy() {
            const hasProxy = coverBuilderState.elements.some(e => e.isBackgroundProxy || e.id === 'photo_user');
            if (!hasProxy && coverBuilderState.photoFrame) {
                const f = coverBuilderState.photoFrame;
                const zMin = coverBuilderState.elements.length ?
                    Math.min(...coverBuilderState.elements.map(e => e.z || 0)) - 1 :
                    -9999;
                const proxy = {
                    id: 'photo_user',
                    displayId: 'photo_1 (background)',
                    type: 'image',
                    x: f.x || 0,
                    y: f.y || 0,
                    width: f.width || f.intrinsicWidth || bg?.width || 800,
                    height: f.height || f.intrinsicHeight || bg?.height || 1100,
                    baseWidth: f.width || f.intrinsicWidth || bg?.width || 800,
                    baseHeight: f.height || f.intrinsicHeight || bg?.height || 1100,
                    opacity: 1,
                    z: zMin,
                    imagePath: coverBuilderState.photoHref || coverBuilderState.photoLocalPath || '',
                    scale: 1,
                    visible: true,
                    isBackgroundProxy: true,
                    locked: false,
                    targetPhotoId: 'photo_x5F_1'
                };
                coverBuilderState.elements.push(proxy);
                coverBuilderState.elements = normalizeCoverElements(coverBuilderState.elements);
            }
        })();

        // Final filter: drop overlay items that match background clipped photo/clip IDs
        coverBuilderState.elements = normalizeCoverElements(
            filterElementsAgainstBackground(coverBuilderState.elements, coverBuilderState.background?.svgDoc)
        );

        // Apply accent palette to all elements for shared/global templates before rendering
        if (coverTemplateSource !== 'user' && !coverColorsAdjusted) {
            await maybeApplyAccentPaletteToElements();
        }

        // Re-hue only style-sourced fills/strokes to the accent hue after palette mapping (shared/global only)
        if (coverTemplateSource !== 'user' && !coverHueAdjusted) {
            const accentHex = getElementValue('modal_accentColor') || ACCENT_DEFAULT;
            const hueChanged = applyAccentHueRemapToStyledElements(accentHex);
            if (hueChanged) coverHueAdjusted = true;
        }

        renderCoverOverlay(bg);
        renderCoverElementList();
        ensureCoverHistoryInitialized();
        coverBuilderState.dirty = false; // loading a template is not a user edit
        updateAddElementAvailability();
    }

    async function openCoverTemplateBrowser() {
        const container = document.getElementById('modal_coverPickerContainer');
        if (!container) return;
        container.style.display = 'block';
        const profileFilename = typeof getCurrentTestProfileFilename === 'function' ? getCurrentTestProfileFilename() : null;
        if (!profileFilename) {
            container.innerHTML = '<div style="padding:8px; color:#b00;">Please select a profile first (top bar) before choosing a cover template.</div>';
            alert('Please select a profile first (top bar) before choosing a cover template.');
            return;
        }
        container.innerHTML = '<div style="padding:8px;">Loading cover templates...</div>';

        try {
            const resp = await fetch(COVER_TEMPLATES_API, {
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

            // Also enumerate the cover folder (author/user) to include any saved assets for this doc
            const deriveCoverFolderPath = () => {
                // Prefer explicit saved path unless it points to cover_templates (keep doc covers separate)
                const pathFromSaved = (coverBuilderState?.savedSvgPath || '').toString();
                if (pathFromSaved.includes('/') && !/cover_templates\//i.test(pathFromSaved)) {
                    return pathFromSaved.replace(/[^/]+$/, '');
                }

                // Build from current publication selection; file_functions expects pathFile relative to templates/ base
                const sel = getLastPublicationSelection();
                const pubName = sel?.publicationName;
                if (pubName) {
                    return `${pubName}/cover/`;
                }

                // Fallback: infer from URL only if it is a doc cover (not cover_templates)
                const url = coverBuilderState?.savedSvgUrl || fullYamlObjectForModal?.cover?.template || '';
                if (!url) return null;
                try {
                    const u = new URL(url, window.location.origin);
                    const pathname = (u.pathname || '').replace(/\/+$/, '');
                    if (/cover_templates\//i.test(pathname)) return null;
                    // Expect .../templates/<Pub>/cover/<file>
                    return pathname.replace(/[^/]+$/, '').replace(/^.*templates\//, '').replace(/[^/]+$/, '');
                } catch (_e) {
                    return null;
                }
            };

            const coverFolderPath = deriveCoverFolderPath();
            if (coverFolderPath) {
                try {
                    const assn = COVER_IS_AUTHOR_MODE ? (COVER_SESSION_AUTHOR_ID || '') : (COVER_SESSION_USER_ID || '');
                    const fd = new FormData();
                    fd.append('action', 'getFileList');
                    fd.append('assn_ID', assn);
                    fd.append('pathFile', coverFolderPath.replace(/^docs_factory\//, '')); // pathFile expects relative within templates/
                    const listResp = await fetch('/docs_factory/utilities/file_functions.php', {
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
                            const relPath = `${coverFolderPath.replace(/^docs_factory\//, '')}${f.name}`;
                            const served = `${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(assn)}&path=${encodeURIComponent(relPath)}`;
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
                    if (!decoded.startsWith('templates/')) return rawUrl;
                    const ownerSegment = COVER_IS_AUTHOR_MODE ? `authorfiles/${COVER_SESSION_AUTHOR_ID || ''}` : `userfiles/${COVER_SESSION_USER_ID || ''}`;
                    if (!ownerSegment.endsWith('/')) {
                        // noop, just guard for readability
                    }
                    const relTemplatePath = decoded.split('/').map(seg => encodeURIComponent(seg)).join('/');
                    return `${window.location.origin}/docs_factory/${ownerSegment}/${relTemplatePath}`;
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
                        const resp = await fetch(served, {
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
                    <div style="position:relative; border:1px solid #ddd; border-radius:6px; padding:10px; background:#fafafa; display:flex; flex-direction:column; gap:8px; cursor:pointer;" data-url="${served}" data-name="${safeName}" data-source="${source}" data-path="${relPath}" onclick="selectCoverTemplateFromCard(this)">
                        <div style="font-weight:600; font-size:0.8em; color:#333;">${safeName}</div>
                        <div style="width:100%; height:320px; border:1px solid #ccc; border-radius:4px; overflow:hidden; background:#fff; display:flex; align-items:center; justify-content:center;">
                            <object data="${preview || served}" type="${objType}" style="width:100%; height:100%; border:0; pointer-events:none;" aria-label="${safeName} preview"><div style="color:#888; text-align:center; padding:20px;">Preview not available</div></object>
                        </div>
                        <button class="btn btn-sm btn-danger" title="Delete this cover" style="position:absolute; right:8px; bottom:8px; padding:2px 8px; font-size:12px; line-height:1;"
                                onclick="event.stopPropagation(); confirmDeleteCoverTemplate('${safeName.replace(/'/g, "\'")}', '${source}', '${relPath.replace(/'/g, "\'")}')">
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
                        <button class="btn btn-sm btn-danger" title="Delete this template" style="position:absolute; right:8px; bottom:8px; padding:2px 8px; font-size:12px; line-height:1;"
                                onclick="event.stopPropagation(); confirmDeleteCoverTemplate('${safeLabel}', '${group.source}')">
                            X
                        </button>
                    ` : '';
                    return `
                        <div style="position:relative; border:1px solid #ddd; border-radius:6px; padding:10px; background:#fafafa; display:flex; flex-direction:column; gap:8px; cursor:pointer;" data-url="${previewUrl}" data-name="${safeLabel}" data-source="${group.source}" onclick="selectCoverTemplateFromCard(this)" ${t.pages && t.pages > 1 ? 'aria-disabled="true" style="opacity:0.6; cursor:not-allowed;"' : ''}>
                            <div style="font-weight:600; font-size:0.8em; color:#333;">${safeName}</div>
                            ${pagesLabel}
                            <div style="width:100%; height:320px; border:1px solid #ccc; border-radius:4px; overflow:hidden; background:#fff; display:flex; align-items:center; justify-content:center;">
                                ${isSvg ?
                                    `<object data="${previewObjectUrl}" type="image/svg+xml" style="width:100%; height:100%; border:0; pointer-events:none;" aria-label="${safeName} preview"><div style="color:#888; text-align:center; padding:20px;">Preview not available</div></object>` :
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
                        <button class="btn btn-primary btn-sm" onclick="uploadCoverTemplate()">Upload new template (SVG)</button>
                        ${canWriteGlobal ? '<button class="btn btn-outline-primary btn-sm" onclick="uploadCoverTemplate(true)">Save to Global Covers</button>' : ''}
                        <button class="btn btn-light btn-sm" onclick="hideCoverTemplateBrowser()">Close</button>
                    </div>
                </div>
                <div>${sections || fallbackEmpty}</div>
            `;


            window.selectCoverTemplateFromCard = function(card) {
                if (card.getAttribute('aria-disabled') === 'true') return;
                const url = card.getAttribute('data-url');
                currentCoverTemplate = url || '';
                lastSavedCoverTemplate = currentCoverTemplate;
                // Keep in-memory YAML mirror in sync so the status bar shows the new selection immediately
                if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
                if (!fullYamlObjectForModal.cover) fullYamlObjectForModal.cover = {};
                fullYamlObjectForModal.cover.output_svg = currentCoverTemplate;
                fullYamlObjectForModal.cover.template = (url || '').split('?')[0].split('/').pop();
                fullYamlObjectForModal.cover.template_source = (card.getAttribute('data-source') || '').trim();
                fullYamlObjectForModal.cover_template = currentCoverTemplate;
                coverPreviewCleared = false;

                // Reset cover builder state so previous template’s overlays/positions don’t leak into the new template
                coverBuilderState.elements = [];
                coverBuilderState.photoHref = '';
                coverBuilderState.photoLocalPath = '';
                coverBuilderState.photoId = '';
                coverBuilderState.outputRasterUrl = '';
                coverBuilderState.outputPath = '';
                coverBuilderState.savedSvgUrl = '';
                coverBuilderState.savedSvgPath = '';
                coverBuilderState.background = null;
                coverBuilderState.photoSwapCache = null;
                coverBuilderState.dirty = false; // fresh template selection — not dirty until user edits

                updateCoverTemplatePreview();
                updateCoverTemplateStatusLabel();
                hideCoverTemplateBrowser();
                delete window.selectCoverTemplateFromCard;
            };

            window.confirmDeleteCoverTemplate = async function(name, source, relPath) {
                if (!name || !source) return;
                const confirmed = window.confirm(`Are you sure you want to delete "${name}"?`);
                if (!confirmed) return;
                try {
                    await deleteCoverTemplate(name, source, relPath);
                    // Reload list after delete
                    openCoverTemplateBrowser();
                } catch (err) {
                    console.error('Delete cover template failed:', err);
                    alert(err.message || 'Delete failed');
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
                    Try uploading a cover PDF now:
                    <div style="margin-top:8px;"><button class="btn btn-primary btn-sm" onclick="uploadCoverTemplate()">Upload new template (SVG)</button></div>
                </div>
            `;
        }
    }

    async function deleteCoverTemplate(name, source, relPath = '') {
        const payload = {
            template_name: name,
            source: source,
            template_path: relPath || undefined
        };
        const resp = await fetch(COVER_DELETE_API, {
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

    function hideCoverTemplateBrowser() {
        const container = document.getElementById('modal_coverPickerContainer');
        if (container) {
            container.style.display = 'none';
        }
    }

    function setCoverCollapse(open) {
        const wrap = document.getElementById('modal_coverCollapse');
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
        if (source === 'user' && COVER_SESSION_USER_ID) {
            return `${COVER_USER_SEGMENT}${COVER_SESSION_USER_ID}/cover_templates/${name}`;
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
        const bar = document.getElementById('modal_coverStatusBar');
        const nameEl = document.getElementById('modal_coverStatusName');
        if (!bar || !nameEl) return;

        // If the user explicitly cleared the cover, show empty state immediately
        if (coverPreviewCleared && !currentCoverTemplate) {
            bar.style.display = 'none';
            nameEl.textContent = '';
            coverBuilderState.lastPreviewUrl = '';
            coverBuilderState.lastPreviewName = '';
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
        [coverBuilderState.outputRasterUrl, coverBuilderState.savedSvgUrl, yamlCover?.output_png, yamlCover?.output_svg].forEach(pushCandidate);

        // Fall back to the selected template if no document-specific cover exists yet
        const templateUrl = coverUrlFromMeta(yamlCover) || currentCoverTemplate || lastSavedCoverTemplate || (fullYamlObjectForModal?.cover_template || '');
        if (templateUrl) templateCandidates.push(templateUrl);

        const previewSrc = docCandidates.find(Boolean) || templateCandidates.find(Boolean) || '';
        const previewUrl = previewSrc ? toServedCoverUrl(previewSrc) : '';

        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover status preview', {
                previewSrc,
                previewUrl,
                coverPreviewCleared,
                currentCoverTemplate,
                lastSavedCoverTemplate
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
            coverBuilderState.lastPreviewUrl = previewUrl;
            coverBuilderState.lastPreviewName = clean || filename || 'cover';
            bar.style.display = 'block';
            nameEl.textContent = coverBuilderState.lastPreviewName;
        } else {
            bar.style.display = 'none';
            nameEl.textContent = '';
        }
        setCoverCollapse(getCheckboxValue('modal_coverEnabled'));
        updateCoverDownloadButtons();
    }

    function clearCoverTemplateSelection() {
        currentCoverTemplate = '';
        coverPreviewCleared = true;
        coverAspectLocked = true;
        lastSavedCoverTemplate = '';
        coverAssetExistenceCache.clear();
        if (coverBuilderState) {
            coverBuilderState.savedSvgUrl = '';
            coverBuilderState.savedSvgPath = '';
        }
        if (fullYamlObjectForModal) {
            // Remove any previously loaded cover so a save cannot repopulate it
            delete fullYamlObjectForModal.cover;
            delete fullYamlObjectForModal.cover_template;
        }
        coverBuilderState = {
            outputRasterUrl: '',
            outputPath: '',
            outputPdf: '',
            outputPdfPath: '',
            elements: [],
            background: null,
            selectedIds: [],
            aspectLocked: true,
            seededFromSvg: false,
            exportFormat: 'png-24',
            exportQuality: null,
            previewZoom: 1,
            lastPreviewUrl: '',
            lastPreviewName: '',
            authorOmitBylinePermission: false,
            dirty: false
        };
        resetCoverHistory();
        renderCoverElementList();
        renderCoverOverlay(null);
        updateCoverTemplatePreview();
        updateCoverTemplateStatusLabel();
        updateAspectLockUI();
        updateCoverDownloadButtons();
    }

    // Cached backgrounds for templates (data URL + dimensions)
    const coverTemplateCache = new Map();
    const coverSvgCache = new Map();
    const coverDragState = {
        active: false,
        id: null,
        mode: 'move',
        startX: 0,
        startY: 0,
        origX: 0,
        origY: 0,
        origW: 0,
        origH: 0,
        moved: false
    };
    const coverListDragState = {
        id: null,
        targetId: null
    };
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

    function normalizeFontFamilyName(fam) {
        if (!fam) return '';
        const f = fam.replace(/['"]/g, '').trim();
        if (!f) return '';
        const lower = f.toLowerCase();
        if (lower.includes('opensans') || lower === 'open sans') return 'Open Sans';
        return f;
    }

    const GOOGLE_FONT_MAP = {
        'open sans': 'https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&display=swap'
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
            document.head.appendChild(link);
            injectedWebFontLinks.add(href);
        });
    }

    function normalizeFontWeightValue(val) {
        if (!val && val !== 0) return '400';
        const raw = String(val).trim();
        if (/^\d+$/.test(raw)) return raw;
        const lower = raw.toLowerCase();
        if (lower.includes('extra') && lower.includes('light')) return '200';
        if (lower.includes('light')) return '300';
        if (lower.includes('medium')) return '500';
        if (lower.includes('semi') || lower.includes('demi')) return '600';
        if (lower.includes('black') || lower.includes('heavy') || lower.includes('extra bold')) return '800';
        if (lower.includes('bold')) return '700';
        return '400';
    }

    function fontWeightLabel(weightStr) {
        const w = String(weightStr);
        switch (w) {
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
                return 'Black (800)';
            default:
                return `Weight ${w}`;
        }
    }

    function ensureCoverDragListeners() {
        if (coverDragState.bound) return;
        coverDragState.bound = true;
        window.addEventListener('pointermove', handleCoverPointerMove);
        window.addEventListener('pointerup', endCoverDrag);
        window.addEventListener('pointercancel', endCoverDrag);
    }

    function normalizeHexColor(hex) {
        if (!hex) return null;
        let h = hex.trim();
        if (!h.startsWith('#')) h = '#' + h;
        if (h.length === 4) {
            h = '#' + h[1] + h[1] + h[2] + h[2] + h[3] + h[3];
        }
        if (!/^#[0-9a-fA-F]{6}$/.test(h)) return null;
        return h.toLowerCase();
    }

    function cssColorToHex(val) {
        if (!val) return null;
        const v = val.trim().toLowerCase();
        if (!v) return null;
        if (v === 'black') return '#000000';
        if (v === 'white') return '#ffffff';
        if (v === 'gray' || v === 'grey') return '#808080';
        const rgbMatch = v.match(/^rgba?\(([^)]+)\)/);
        if (rgbMatch) {
            const parts = rgbMatch[1].split(',').map(p => parseFloat(p.trim()));
            if (parts.length >= 3 && parts.every(n => Number.isFinite(n))) {
                return rgbToHex(parts[0], parts[1], parts[2]);
            }
        }
        const hex = normalizeHexColor(v);
        if (hex) return hex;
        return null;
    }

    function colorBrightness(hex) {
        const rgb = hexToRgb(hex);
        if (!rgb) return null;
        return (rgb.r + rgb.g + rgb.b) / (255 * 3); // 0..1 simple average
    }

    function isNeutralHex(hex) {
        const rgb = hexToRgb(hex);
        if (!rgb) return false;
        const max = Math.max(rgb.r, rgb.g, rgb.b);
        const min = Math.min(rgb.r, rgb.g, rgb.b);
        return (max - min) <= 2; // treat near-equal channels as gray
    }

    function colorInPalette(hex, palette) {
        if (!palette) return false;
        const norm = normalizeHexColor(hex);
        return Object.values(palette).some(c => normalizeHexColor(c) === norm);
    }

    function closestPaletteByBrightness(hex, palette) {
        const norm = normalizeHexColor(hex);
        if (!norm || !palette) return null;
        const targetB = colorBrightness(norm);
        if (targetB === null) return null;
        let best = null;
        let bestDiff = Infinity;
        Object.values(palette).forEach(val => {
            const b = colorBrightness(val);
            if (b === null) return;
            const diff = Math.abs(b - targetB);
            if (diff < bestDiff) {
                bestDiff = diff;
                best = val;
            }
        });
        return best;
    }

    async function maybeApplyAccentPaletteToElements() {
        if (coverColorsAdjusted) return;
        if (coverTemplateSource === 'user') return;
        const base = getElementValue('modal_accentColor') || ACCENT_DEFAULT;
        const palette = buildAccentPalette(base);
        if (!palette || !palette.accent) return;
        const accentDark = palette['accent-dark'] || palette.accent;
        const paletteVals = palette ? Object.values(palette).map(normalizeHexColor) : [];
        const applyPalette = (el) => {
            if (!el) return;
            // Skip neutral or palette colors
            const applyColor = (hex, isFont = false) => {
                const norm = normalizeHexColor(hex);
                if (!norm) return hex;
                if (isNeutralHex(norm)) return hex;
                if (paletteVals.includes(norm)) return hex;
                if (isFont) return accentDark;
                const mapped = closestPaletteByBrightness(norm, palette);
                return mapped || hex;
            };

            if (el.type === 'text') {
                // Map text color to accent palette (prefers accentDark for fonts)
                el.color = applyColor(el.color || '#000000', true);
                return;
            }
            if (el.type === 'shape') {
                // Apply to fill (color) and stroke; lines only have stroke
                const newFill = applyColor(el.color || '#000000', false);
                const newStroke = applyColor(el.stroke || newFill, false);
                el.color = newFill;
                el.stroke = newStroke;
            }
        };

        coverBuilderState.elements = (coverBuilderState.elements || []).map(el => {
            applyPalette(el);
            return el;
        });
        coverColorsAdjusted = true;
    }

    async function evaluateCoverExpression(rawText) {
        const text = (rawText || '').toString();
        if (!text.includes('{')) return text;
        try {
            if (typeof evalExpressions === 'function') {
                const result = await evalExpressions(null, 'cover dialog text', text, true);
                return result ?? text;
            }
            if (typeof evalExpressionsSync === 'function') {
                return evalExpressionsSync(null, 'cover dialog text', text) ?? text;
            }
        } catch (err) {
            console.warn('cover text evaluation failed', err);
        }
        return text;
    }

    async function applyCoverTextFromDialog() {
        const rawTitle = (getElementValue('modal_yamlTitle') || fullYamlObjectForModal?.cover?.title || '').trim();
        const rawSubtitle = (getElementValue('modal_yamlSubtitle') || fullYamlObjectForModal?.cover?.subtitle || '').trim();
        const rawDate = (getElementValue('modal_yamlDate') || fullYamlObjectForModal?.cover?.date || '').trim();
        const rawByline = (
            getElementValue('modal_yamlAuthorPreview') ||
            fullYamlObjectForModal?.author_byline ||
            fullYamlObjectForModal?.byline ||
            fullYamlObjectForModal?.cover?.byline ||
            ''
        ).trim();
        const [title, subtitle, date, byline] = await Promise.all([
            evaluateCoverExpression(rawTitle),
            evaluateCoverExpression(rawSubtitle),
            evaluateCoverExpression(rawDate),
            evaluateCoverExpression(rawByline)
        ]);
        const map = {
            title,
            subtitle,
            date,
            byline
        };
        const placeholderMatch = (txt, key) => {
            const t = (txt || '').trim().toLowerCase();
            return t === key || t === `${key}:` || t === `{${key}}` || t === `{${key}_complete}`;
        };

        coverBuilderState.elements.forEach(el => {
            if (el?.type !== 'text') return;
            const key = (el.id || el.displayId || '').toLowerCase();
            const mapped = map[key];
            if (mapped) {
                el.text = mapped;
                return;
            }
            if (map.byline && placeholderMatch(el.text, 'byline')) {
                el.text = map.byline;
            }
        });
    }

    function renderCoverColorSwatches() {
        const wrap = document.getElementById('coverColorSwatches');
        if (!wrap) return;
        const palette = buildAccentPalette(getElementValue('modal_accentColor') || ACCENT_DEFAULT);
        const primaryId = Array.isArray(coverBuilderState.selectedIds) ? coverBuilderState.selectedIds[0] : coverBuilderState.selectedId;
        const selEl = coverBuilderState.elements?.find(e => e.id === primaryId);
        const mode = (coverBuilderState.colorMode === 'stroke') ? 'stroke' : 'fill';
        const currentRaw = mode === 'stroke' ? (selEl?.stroke ?? '') : (selEl?.color ?? '');
        const currentColor = normalizeHexColor(currentRaw) || cssColorToHex(currentRaw);
        const currentIsNone = !currentRaw || ['transparent', 'none'].includes((currentRaw || '').toLowerCase());
        const keys = ['accent-darkest', 'accent-darker', 'accent-dark', 'accent-medium', 'accent', 'accent-light', 'accent-lighter', 'accent-lightest'];
        const swatchHtml = keys.map(k => {
            const val = palette?.[k] || '';
            const title = k.replace('accent-', '').replace('-', ' ');
            const norm = normalizeHexColor(val);
            const isSelected = norm && currentColor && norm === currentColor;
            const border = isSelected ? '2px solid #222' : '1px solid #ccc';
            const shadow = isSelected ? '0 0 0 2px #ddd' : 'none';
            return `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${border}; box-shadow:${shadow}; background:${val};" title="${title}" onclick="selectCoverColorSwatch('${val}')"></button>`;
        });
        const noneBorder = currentIsNone ? '2px solid #222' : '1px solid #ccc';
        const noneShadow = currentIsNone ? '0 0 0 2px #ddd' : 'none';
        const noFill = `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${noneBorder}; box-shadow:${noneShadow}; background:#fff; background-image:linear-gradient(135deg, transparent 45%, #d00 45%, #d00 55%, transparent 55%);" title="No fill" onclick="selectCoverColorSwatch('transparent', true)"></button>`;
        const blackNorm = normalizeHexColor('#000000');
        const whiteNorm = normalizeHexColor('#ffffff');
        const blackSelected = blackNorm && currentColor && blackNorm === currentColor;
        const whiteSelected = whiteNorm && currentColor && whiteNorm === currentColor;
        const blackBtn = `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${blackSelected ? '2px solid #222' : '1px solid #ccc'}; box-shadow:${blackSelected ? '0 0 0 2px #ddd' : 'none'}; background:#000;" title="black" onclick="selectCoverColorSwatch('#000000')"></button>`;
        const whiteBtn = `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${whiteSelected ? '2px solid #222' : '1px solid #ccc'}; box-shadow:${whiteSelected ? '0 0 0 2px #ddd' : 'none'}; background:#fff;" title="white" onclick="selectCoverColorSwatch('#ffffff')"></button>`;
        const divider = `<div style="width:1px; height:22px; background:#ccc; margin:0 4px;"></div>`;
        wrap.innerHTML = [blackBtn, whiteBtn, noFill, divider, ...swatchHtml].join('');
    }

    function selectCoverColorSwatch(val, isNone = false) {
        const mode = (coverBuilderState.colorMode === 'stroke') ? 'stroke' : 'fill';
        const targetVal = isNone ? 'transparent' : val;
        const inp = document.getElementById('coverInputColor');
        if (inp) {
            if (isNone) {
                inp.value = '#ffffff';
            } else if (val) {
                inp.value = val;
            }
        }
        updateCoverElementField(mode === 'stroke' ? 'stroke' : 'color', targetVal);
        renderCoverColorSwatches();
    }

    function handleCoverColorInputChange(val) {
        const mode = (coverBuilderState.colorMode === 'stroke') ? 'stroke' : 'fill';
        updateCoverElementField(mode === 'stroke' ? 'stroke' : 'color', val);
        renderCoverColorSwatches();
    }

    function setCoverColorMode(mode) {
        const next = mode === 'stroke' ? 'stroke' : 'fill';
        coverBuilderState.colorMode = next;
        updateCoverColorModeUI();
        syncCoverElementControls();
    }

    function updateCoverColorModeUI() {
        const mode = (coverBuilderState.colorMode === 'stroke') ? 'stroke' : 'fill';
        const fillBtn = document.getElementById('coverColorModeFill');
        const strokeBtn = document.getElementById('coverColorModeStroke');
        if (fillBtn) {
            fillBtn.classList.toggle('btn-primary', mode === 'fill');
            fillBtn.classList.toggle('btn-light', mode !== 'fill');
        }
        if (strokeBtn) {
            strokeBtn.classList.toggle('btn-primary', mode === 'stroke');
            strokeBtn.classList.toggle('btn-light', mode !== 'stroke');
        }
    }

    function clearCoverSelection() {
        coverBuilderState.selectedIds = [];
        coverBuilderState.selectedId = '';
        syncCoverElementControls();
        renderCoverOverlay(coverBuilderState.background);
    }

    function handleCoverBackgroundClick(evt) {
        // If we have a background photo proxy, select it when clicking the open background
        if (!evt || evt.target?.id === 'coverBuilderOverlaySvg') {
            const proxy = (coverBuilderState.elements || []).find(e => e.isBackgroundProxy);
            if (proxy) {
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover background click -> select proxy', {
                        proxyId: proxy.id,
                        x: proxy.x,
                        y: proxy.y,
                        w: proxy.width,
                        h: proxy.height,
                        photoHref: coverBuilderState.photoHref || proxy.imagePath || ''
                    });
                }
                coverBuilderState.selectedIds = [proxy.id];
                coverBuilderState.selectedId = proxy.id;
                renderCoverElementList();
                if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
                return;
            }
            clearCoverSelection();
        }
    }

    async function loadCoverTemplateBackground(url, accentHex = null) {
        if (!url) return null;
        const isSvg = url.toLowerCase().endsWith('.svg');
        if (!isSvg && coverTemplateCache.has(url)) return coverTemplateCache.get(url);
        // For SVG, skip cache to avoid stale rendering issues

        if (isSvg) {
            try {
                const resp = await fetch(url, {
                    credentials: 'same-origin'
                });
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                const text = await resp.text();
                const parser = new DOMParser();
                const doc = parser.parseFromString(text, 'image/svg+xml');
                const svgEl = doc.documentElement;
                const vb = svgEl.getAttribute('viewBox');
                let width = parseFloat(svgEl.getAttribute('width')) || 1000;
                let height = parseFloat(svgEl.getAttribute('height')) || 1300;
                if (vb) {
                    const parts = vb.split(/\s+/).map(parseFloat);
                    if (parts.length === 4) {
                        width = parts[2];
                        height = parts[3];
                    }
                }
                // Normalize linked image hrefs to absolute URLs so previews render reliably
                const baseForSvg = url;
                const imageNodes = Array.from(doc.querySelectorAll('image, image[xlink\\:href], image[*|href]'));
                let firstImageDataUrl = null;
                let firstImageAbsHref = null;
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover template images found', {
                        count: imageNodes.length,
                        hrefs: imageNodes.slice(0, 3).map(img => ({
                            href: img.getAttribute('href'),
                            xlink: img.getAttribute('xlink:href'),
                            ns: img.getAttributeNS('http://www.w3.org/1999/xlink', 'href')
                        }))
                    });
                }

                for (const img of imageNodes) {
                    const href = img.getAttribute('href') || img.getAttribute('xlink:href') || img.getAttributeNS('http://www.w3.org/1999/xlink', 'href');
                    if (href && !href.startsWith('data:')) {
                        try {
                            const absBase = new URL(href, baseForSvg).toString();
                            const candidates = [absBase];
                            // Some assets are stored with literal "%20" in filename; browser decodes %20 to spaces.
                            // Try an escaped-percent variant to address files literally named with "%20".
                            if (absBase.includes('%20')) {
                                candidates.push(absBase.replace(/%20/g, '%2520'));
                            }
                            // Try a normalized URI encoding variant as a final fallback.
                            candidates.push(encodeURI(decodeURI(absBase)));

                            let resolved = absBase;
                            for (const candidate of candidates) {
                                try {
                                    const testResp = await fetch(candidate, {
                                        credentials: 'same-origin'
                                    });
                                    if (testResp.ok) {
                                        resolved = candidate;
                                        break;
                                    }
                                } catch (_testErr) {}
                            }

                            img.setAttribute('href', resolved);
                            img.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', resolved);
                            if (!firstImageAbsHref) firstImageAbsHref = resolved;
                            if (!firstImageDataUrl && typeof toDataUrl === 'function') {
                                try {
                                    firstImageDataUrl = await toDataUrl(resolved);
                                } catch (_e2) {
                                    firstImageDataUrl = null;
                                }
                            }
                        } catch (_e) {
                            // leave as-is
                        }
                    } else if (href && href.startsWith('data:') && !firstImageDataUrl) {
                        firstImageDataUrl = href;
                        firstImageAbsHref = href;
                    }
                }

                // If we still didn't inline the first image, try once more using the resolved absolute href
                if (!firstImageDataUrl && firstImageAbsHref) {
                    try {
                        firstImageDataUrl = await toDataUrl(firstImageAbsHref);
                    } catch (_e3) {
                        firstImageDataUrl = null;
                    }
                }
                // Preserve base for relative refs and ensure xlink namespace is present
                if (!svgEl.getAttribute('xml:base')) {
                    svgEl.setAttribute('xml:base', baseForSvg.substring(0, baseForSvg.lastIndexOf('/') + 1));
                }
                if (!svgEl.getAttribute('xmlns:xlink')) {
                    svgEl.setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
                }
                const fontFaces = extractFontFaces(doc);
                if (fontFaces && fontFaces.length) {
                    ensureFontFacesInjected(url, fontFaces);
                }
                const fontFamilies = collectFontFamilies(doc);
                ensureFallbackFontsFromFamilies(fontFamilies);

                // Re-hue style-based fills to the accent hue for shared/global templates only (leave user/author untouched)
                (function remapStyleFillsToAccent() {
                    const tplInfo = parseCoverTemplateLocation(url || '');
                    const isSharedGlobal = tplInfo.source !== 'user' && tplInfo.source !== 'author';
                    const baseNorm = normalizeHexColor(accentHex) || cssColorToHex(accentHex) || null;
                    if (!isSharedGlobal || !baseNorm) return;
                    const styles = Array.from(doc.querySelectorAll('style'));
                    if (!styles.length) return;
                    const remapFill = (txt) => txt.replace(/fill\s*:\s*#([0-9a-fA-F]{3,8})/g, (m, hex) => {
                        const orig = '#' + hex;
                        const norm = normalizeHexColor(orig);
                        if (norm === '#ffffff') return m; // keep explicit white fills (text, highlights)
                        const mapped = remapToAccentHue(orig, baseNorm);
                        return `fill:${mapped}`;
                    });
                    styles.forEach(s => {
                        const orig = s.textContent || '';
                        const next = remapFill(orig);
                        if (next !== orig) s.textContent = next;
                    });
                })();

                // Re-hue gradient stop colors to the accent hue (shared/global only); preserve offsets/opacity
                (function remapGradientStopsToAccent() {
                    const tplInfo = parseCoverTemplateLocation(url || '');
                    const isSharedGlobal = tplInfo.source !== 'user' && tplInfo.source !== 'author';
                    const baseNorm = normalizeHexColor(accentHex) || cssColorToHex(accentHex) || null;
                    if (!isSharedGlobal || !baseNorm) return;
                    const grads = Array.from(doc.querySelectorAll('linearGradient, radialGradient'));
                    grads.forEach(g => {
                        const stops = Array.from(g.querySelectorAll('stop'));
                        stops.forEach(st => {
                            const style = st.getAttribute('style') || '';
                            const stopColorAttr = st.getAttribute('stop-color');
                            const stopOpacityAttr = st.getAttribute('stop-opacity');
                            const styleColorMatch = style.match(/stop-color\s*:\s*([^;]+)/i);
                            const styleOpacityMatch = style.match(/stop-opacity\s*:\s*([^;]+)/i);
                            const origColor = (styleColorMatch && styleColorMatch[1]) || stopColorAttr || '';
                            const norm = normalizeHexColor(origColor) || cssColorToHex(origColor);
                            if (!norm) return;
                            if (norm === '#ffffff') return; // keep explicit white stops
                            const mapped = remapToAccentHue(norm, baseNorm);
                            // Rebuild style if it contained stop-color/stop-opacity
                            if (styleColorMatch) {
                                let nextStyle = style.replace(/stop-color\s*:[^;]+/i, `stop-color:${mapped}`);
                                if (styleOpacityMatch) {
                                    // keep original opacity
                                } else if (stopOpacityAttr) {
                                    nextStyle += `;stop-opacity:${stopOpacityAttr}`;
                                }
                                st.setAttribute('style', nextStyle);
                            } else if (stopColorAttr) {
                                st.setAttribute('stop-color', mapped);
                            }
                        });
                    });
                })();

                // Render from a clone with hidden template text and removed baked overlays so UI overlay toggles work
                const renderDoc = doc.cloneNode(true);
                hideOriginalTemplateText(renderDoc);
                hideOriginalTemplateShapes(renderDoc);
                Array.from(renderDoc.querySelectorAll('#hoakit-overlays')).forEach(n => n.parentNode && n.parentNode.removeChild(n));

                const serializer = new XMLSerializer();
                const normalizedSvg = serializer.serializeToString(renderDoc);
                window._coverOriginalSvgText = normalizedSvg; // cache raw template SVG for photo swapping
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover template cached svg', {
                        hasText: !!window._coverOriginalSvgText,
                        length: window._coverOriginalSvgText?.length || 0,
                        sourceUrl: url
                    });
                }
                const svgBlob = new Blob([normalizedSvg], {
                    type: 'image/svg+xml'
                });
                const dataUrl = URL.createObjectURL(svgBlob);
                const bg = {
                    dataUrl,
                    sourceUrl: url,
                    width,
                    height,
                    svgText: normalizedSvg,
                    svgDoc: doc,
                    imageDataUrl: firstImageDataUrl || null,
                    imageAbsHref: firstImageAbsHref || null,
                    fontFamilies: fontFamilies
                };
                return bg;
            } catch (err) {
                console.error('Failed to load SVG cover template', err);
                return null;
            }
        }

        if (typeof pdfjsLib === 'undefined') {
            console.warn('pdf.js not available; cannot rasterize cover template');
            return null;
        }
        try {
            const loadingTask = pdfjsLib.getDocument(url);
            const pdf = await loadingTask.promise;
            const page = await pdf.getPage(1);
            const viewport = page.getViewport({
                scale: 1.5
            });
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            await page.render({
                canvasContext: ctx,
                viewport
            }).promise;
            const dataUrl = canvas.toDataURL('image/png');
            const bg = {
                dataUrl,
                width: viewport.width,
                height: viewport.height
            };
            coverTemplateCache.set(url, bg);
            return bg;
        } catch (err) {
            console.error('Failed to rasterize cover template', err);
            return null;
        }
    }

    function renderCoverHandles(el) {
        if (!el) return '';
        const size = 12;
        const x = Number(el.x) || 0;
        const y = Number(el.y) || 0;
        const w = Number(el.width) || 0;
        const h = Number(el.height) || 0;
        const handles = [{
                k: 'nw',
                cx: x,
                cy: y
            },
            {
                k: 'ne',
                cx: x + w,
                cy: y
            },
            {
                k: 'sw',
                cx: x,
                cy: y + h
            },
            {
                k: 'se',
                cx: x + w,
                cy: y + h
            }
        ];
        return handles.map(hd => `<rect x="${hd.cx - size/2}" y="${hd.cy - size/2}" width="${size}" height="${size}" fill="#fff" stroke="#007bff" stroke-width="2" rx="2" ry="2" cursor="nwse-resize" onpointerdown="startCoverDrag(event,'${el.id}','${hd.k}')"></rect>`).join('');
    }

    function renderCoverHandlesAtOrigin(w, h, id = '') {
        const size = 12;
        const handles = [{
                k: 'nw',
                cx: 0,
                cy: 0
            },
            {
                k: 'ne',
                cx: w,
                cy: 0
            },
            {
                k: 'sw',
                cx: 0,
                cy: h
            },
            {
                k: 'se',
                cx: w,
                cy: h
            }
        ];
        return handles.map(hd => `<rect x="${hd.cx - size/2}" y="${hd.cy - size/2}" width="${size}" height="${size}" fill="#fff" stroke="#007bff" stroke-width="2" rx="2" ry="2" cursor="nwse-resize" onpointerdown="startCoverDrag(event,'${id}','${hd.k}')"></rect>`).join('');
    }

    function renderCoverElementSvg(el) {
        if (!el) return '';
        const x = Number(el.x) || 0;
        const y = Number(el.y) || 0;
        const w = Number(el.width) || 0;
        const h = Number(el.height) || 0;
        // Background proxy: don't render the actual image to avoid double-visuals; show selection/handles only
        if (el.isBackgroundProxy) {
            const isSelected = Array.isArray(coverBuilderState.selectedIds) ? coverBuilderState.selectedIds.includes(el.id) : coverBuilderState.selectedId === el.id;
            const outline = `<rect x="${x}" y="${y}" width="${Math.max(w,1)}" height="${Math.max(h,1)}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>`;
            const handles = isSelected ? renderCoverHandles(el) : '';
            const hitbox = `<rect x="${x}" y="${y}" width="${Math.max(w,1)}" height="${Math.max(h,1)}" fill="transparent" opacity="0" onpointerdown="startCoverDrag(event,'${el.id}','move')" onclick="handleCoverElementClick(event,'${el.id}')" style="pointer-events:auto;"></rect>`;
            return `<g>${hitbox}${outline}${handles}</g>`;
        }
        const color = el.color || '#000000';
        const fill = el.fill || color;
        let stroke = (el.stroke !== undefined && el.stroke !== null && el.stroke !== '') ? el.stroke : 'none';
        if (stroke === 'transparent') stroke = 'none';
        const strokeWidthRaw = Number(el.strokeWidth);
        let strokeWidth = Number.isFinite(strokeWidthRaw) ? Math.max(0, strokeWidthRaw) : (stroke === 'none' ? 0 : 1);
        // If stroke is explicitly none/transparent, force width to 0 even if a default width was carried through
        if (stroke === 'none' || stroke === 'transparent') {
            strokeWidth = 0;
        }
        const rotation = Number(el.rotation) || 0;
        const opacity = el.opacity !== undefined ? el.opacity : 1;
        const isSelected = Array.isArray(coverBuilderState.selectedIds) ? coverBuilderState.selectedIds.includes(el.id) : coverBuilderState.selectedId === el.id;
        const selStroke = isSelected ? 'stroke="#007bff" stroke-width="2"' : '';
        const click = el.id ? `onclick="handleCoverElementClick(event,'${el.id}')"` : '';
        const drag = el.id ? `onpointerdown="startCoverDrag(event,'${el.id}','move')"` : '';
        const outline = isSelected ? `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>` : '';
        const handles = isSelected ? renderCoverHandles(el) : '';
        const selOutline = `<rect x="0" y="0" width="${w}" height="${h}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>`;
        const selHandles = renderCoverHandlesAtOrigin(w, h, el.id || '');
        if (el.type === 'text') {
            const fs = el.font?.size || 16;
            const ff = el.font?.family || '';
            const fw = el.font?.weight === 'bold' ? 'bold' : (el.font?.weight || 'normal');
            const fst = el.font?.style === 'italic' ? 'italic' : (el.font?.style || 'normal');
            const baselineY = y; // SVG text y is on the baseline
            const ascent = fs * 0.8; // approximate ascent portion of font size
            const renderY = baselineY - ascent;
            const lineH = h || fs * 1.3;
            const normFam = normalizeFontFamilyName(ff);
            const familyCSS = normFam ? `font-family:${normFam};` : '';
            const style = `font-size:${fs}px;font-weight:${fw};font-style:${fst};${familyCSS}color:${color};line-height:1.2;white-space:pre-wrap;word-break:break-word;overflow:hidden;width:100%;height:100%;`;
            const safeText = (el.text || '').replace(/&/g, '&amp;').replace(/</g, '&lt;');
            const selOutline = isSelected ? `<rect x="${x}" y="${renderY}" width="${w}" height="${lineH}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>` : '';
            const hitbox = `<rect x="${x}" y="${renderY}" width="${w}" height="${lineH}" fill="transparent" opacity="0" ${drag} ${click} style="pointer-events:auto;"></rect>`;
            const handlesText = isSelected ? renderCoverHandles({
                id: el.id,
                x,
                y: renderY,
                width: w,
                height: lineH
            }) : '';
            return `<g cursor="move">${selOutline}${hitbox}<foreignObject x="${x}" y="${renderY}" width="${w}" height="${lineH}" style="pointer-events:none;">
                <div xmlns="http://www.w3.org/1999/xhtml" style="${style} pointer-events:none;">${safeText}</div>
            </foreignObject>${handlesText}</g>`;
        }
        if (el.type === 'image' && el.imagePath) {
            const href = el.tintedImagePath || el.imagePath;
            maybeTintSvgImage(el, color, opacity);
            return `<g ${drag} ${click} cursor="move">${outline}<image href="${href}" x="${x}" y="${y}" width="${w}" height="${h}" opacity="${opacity}" ${selStroke}></image>${handles}</g>`;
        }
        if (el.type === 'shape') {
            const kind = el.shape || 'rect';
            const opacityVal = opacity;
            const flipX = el.flipX ? -1 : 1;
            const flipY = el.flipY ? -1 : 1;
            const cx = x + w / 2;
            const cy = y + h / 2;
            const needTransform = (flipX !== 1 || flipY !== 1 || rotation !== 0);
            const transform = needTransform ? `transform="translate(${cx},${cy}) rotate(${rotation}) scale(${flipX},${flipY}) translate(-${cx},-${cy})"` : '';
            const selectionGroup = isSelected ? `<g transform="translate(${x},${y}) ${needTransform ? `translate(${w/2},${h/2}) rotate(${rotation}) scale(${flipX},${flipY}) translate(${-w/2},${-h/2})` : ''}">${selOutline}${selHandles}</g>` : '';
            // Consistent hitbox so shapes can be grabbed even if fills are transparent
            const hitbox = `<rect x="${x}" y="${y}" width="${Math.max(w,1)}" height="${Math.max(h,1)}" fill="transparent" opacity="0.01" ${drag} ${click} style="pointer-events:auto;"></rect>`;
            const groupAttrs = `${drag} ${click} cursor="move"`;
            if (kind === 'ellipse') {
                return `<g ${groupAttrs}>${selectionGroup}<ellipse cx="${x + w/2}" cy="${y + h/2}" rx="${w/2}" ry="${h/2}" fill="${fill}" fill-opacity="${opacity}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacity};stroke:${stroke};" ${selStroke} ${transform}></ellipse>${hitbox}</g>`;
            }
            if (kind === 'polygon' && Array.isArray(el.points)) {
                const pts = el.points.map(p => `${p.x},${p.y}`).join(' ');
                return `<g ${groupAttrs}>${selectionGroup}<polygon points="${pts}" fill="${fill}" fill-opacity="${opacity}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacity};stroke:${stroke};" ${selStroke} ${transform}></polygon>${hitbox}</g>`;
            }
            if (kind === 'path' && el.pathData) {
                const viewW = Math.max(1, Number(el.pathViewW) || Number(el.baseWidth) || w || 1);
                const viewH = Math.max(1, Number(el.pathViewH) || Number(el.baseHeight) || h || 1);
                const targetW = Math.max(1, w || Number(el.baseWidth) || viewW);
                const targetH = Math.max(1, h || Number(el.baseHeight) || viewH);
                const scaleX = targetW / viewW;
                const scaleY = targetH / viewH;
                const fx = el.flipX ? -1 : 1;
                const fy = el.flipY ? -1 : 1;
                const rot = Number(el.rotation) || 0;
                const centerX = targetW / 2;
                const centerY = targetH / 2;
                const offX = Number(el.pathOffsetX) || 0;
                const offY = Number(el.pathOffsetY) || 0;
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover path render', {
                        id: el.id,
                        viewW,
                        viewH,
                        targetW,
                        targetH,
                        scaleX,
                        scaleY,
                        flipX: !!el.flipX,
                        flipY: !!el.flipY,
                        rotation: rot,
                        offX,
                        offY,
                        x,
                        y
                    });
                }
                const pathTransform = `translate(${x},${y}) translate(${centerX},${centerY}) rotate(${rot}) translate(${-centerX},${-centerY}) scale(${scaleX * fx},${scaleY * fy}) translate(${-offX},${-offY})`;
                // Keep selection aligned to final size without re-scaling: translate+rotate only
                const selTransform = rot !== 0 ? `translate(${x},${y}) translate(${targetW/2},${targetH/2}) rotate(${rot}) translate(-${targetW/2},-${targetH/2})` : `translate(${x},${y})`;
                const selectionGroup = isSelected ? `<g transform="${selTransform}">${selOutline}${selHandles}</g>` : '';
                // Render anchored to element top-left: translate to (x,y), rotate around element center, then scale path from its bbox origin
                return `<g ${groupAttrs}>${selectionGroup}<g transform="${pathTransform}"><path d="${el.pathData}" fill="${fill}" fill-opacity="${opacityVal}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacityVal};stroke:${stroke};" ${selStroke}></path></g>${hitbox}</g>`;
            }
            if (kind === 'line') {
                const lx1 = Number.isFinite(el.x1) ? el.x1 : x;
                const ly1 = Number.isFinite(el.y1) ? el.y1 : y;
                let lx2 = Number.isFinite(el.x2) ? el.x2 : (x + w);
                let ly2 = Number.isFinite(el.y2) ? el.y2 : (y + h);
                if (Math.abs(ly2 - ly1) < 0.5) ly2 = ly1; // keep horizontal when nearly horizontal
                // Derive bbox from endpoints to keep selection/hitbox aligned
                const minX = Math.min(lx1, lx2);
                const minY = Math.min(ly1, ly2);
                const lineW = Math.max(1, Math.abs(lx2 - lx1));
                const lineH = Math.max(1, Math.abs(ly2 - ly1));
                // If a transform matrix exists on the original SVG node, bake it in (lines should have no rotation in cover elements)
                el.x = minX;
                el.y = minY;
                el.width = lineW;
                el.height = lineH;
                const selOutlineLine = `<rect x="0" y="0" width="${lineW}" height="${lineH}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>`;
                const selHandlesLine = renderCoverHandlesAtOrigin(lineW, lineH, el.id || '');
                const selectionGroupLine = isSelected ? `<g transform="translate(${minX},${minY})">${selOutlineLine}${selHandlesLine}</g>` : '';
                return `<g ${groupAttrs}>${selectionGroupLine}<line x1="${lx1}" y1="${ly1}" x2="${lx2}" y2="${ly2}" stroke="${stroke}" stroke-width="${strokeWidth}" ${selStroke} ${transform} stroke-linecap="round" fill="none"></line>${hitbox}</g>`;
            }
            return `<g ${groupAttrs}>${selectionGroup}<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="${fill}" fill-opacity="${opacity}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacity};stroke:${stroke};" ${selStroke} ${transform}></rect>${hitbox}</g>`;
        }
        return '';
    }

    function handleCoverElementClick(evt, id) {
        if (!id) return;
        const multi = evt && (evt.metaKey || evt.ctrlKey || evt.shiftKey);

        async function toDataUrl(href) {
            const resp = await fetch(href, {
                credentials: 'same-origin'
            });
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
            const blob = await resp.blob();
            return await new Promise((resolve, reject) => {
                const reader = new FileReader();
                reader.onerror = () => reject(new Error('FileReader error'));
                reader.onload = () => resolve(reader.result);
                reader.readAsDataURL(blob);
            });
        }
        const selTarget = coverBuilderState.elements.find(e => e.id === id);
        if (selTarget && selTarget.locked) return; // locked elements are not selectable

        const ids = Array.isArray(coverBuilderState.selectedIds) ? [...coverBuilderState.selectedIds] : [];
        if (multi) {
            if (ids.includes(id)) {
                // toggle off
                const next = ids.filter(x => x !== id);
                coverBuilderState.selectedIds = next.length ? next : [id];
            } else {
                ids.push(id);
                coverBuilderState.selectedIds = ids;
            }
        } else {
            coverBuilderState.selectedIds = [id];
        }
        coverBuilderState.selectedId = coverBuilderState.selectedIds[0];
        // Keep photoFrame synced to background proxy when it is selected so its coords are preserved
        const selEl = coverBuilderState.elements.find(e => e.id === coverBuilderState.selectedId);
        if (selEl && selEl.isBackgroundProxy) {
            const beforeProxy = {
                x: selEl.x,
                y: selEl.y,
                w: selEl.width,
                h: selEl.height
            };
            const beforeFrame = coverBuilderState.photoFrame ? {
                x: coverBuilderState.photoFrame.x,
                y: coverBuilderState.photoFrame.y,
                w: coverBuilderState.photoFrame.width,
                h: coverBuilderState.photoFrame.height
            } : null;
            // If the frame is missing or zeroed, re-hydrate from the SVG before syncing
            const frame = coverBuilderState.photoFrame;
            const needsHydrate = !frame || !Number.isFinite(frame.x) || !Number.isFinite(frame.y) || !Number.isFinite(frame.width) || frame.width === 0 || !Number.isFinite(frame.height) || frame.height === 0;
            let updatedFrame = false;
            if (needsHydrate) {
                const hydrated = hydratePhotoFrameFromSvg();
                if (hydrated) {
                    selEl.x = hydrated.x;
                    selEl.y = hydrated.y;
                    selEl.width = hydrated.width;
                    selEl.height = hydrated.height;
                    selEl.baseWidth = hydrated.intrinsicWidth || hydrated.width;
                    selEl.baseHeight = hydrated.intrinsicHeight || hydrated.height;
                    updatedFrame = true;
                }
            }
            syncPhotoFrameFromProxy(selEl);
            // Do NOT rebuild background on simple selection; rebuild happens on drag/change-photo.
            const afterProxy = {
                x: selEl.x,
                y: selEl.y,
                w: selEl.width,
                h: selEl.height
            };
            const afterFrame = coverBuilderState.photoFrame ? {
                x: coverBuilderState.photoFrame.x,
                y: coverBuilderState.photoFrame.y,
                w: coverBuilderState.photoFrame.width,
                h: coverBuilderState.photoFrame.height
            } : null;
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover background click position', {
                    updatedFrame,
                    beforeProxy,
                    afterProxy,
                    beforeFrame,
                    afterFrame,
                    photoHref: coverBuilderState.photoHref || '',
                    bgVersion: coverBuilderState.background?.version || 0
                });
            }
        }
        renderCoverElementList();
        if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
    }

    function getCoverPointerCoords(evt) {
        const svg = document.getElementById('coverBuilderOverlaySvg');
        if (!svg || !svg.viewBox) return null;
        const rect = svg.getBoundingClientRect();
        const vb = svg.viewBox.baseVal;
        const x = ((evt.clientX - rect.left) / rect.width) * vb.width;
        const y = ((evt.clientY - rect.top) / rect.height) * vb.height;
        return {
            x,
            y
        };
    }

    function startCoverDrag(evt, id, mode = 'move') {
        const el = coverBuilderState.elements.find(e => e.id === id);
        if (!el) return;
        if (el.locked) {
            return;
        }
        // If background proxy lacks size, hydrate from frame/SVG or fallback to bg dimensions to enable drag
        if (el.isBackgroundProxy && (!Number.isFinite(el.width) || el.width === 0 || !Number.isFinite(el.height) || el.height === 0)) {
            const hydrated = hydratePhotoFrameFromSvg();
            const frame = hydrated || coverBuilderState.photoFrame;
            const bg = coverBuilderState.background;
            const w = frame && Number.isFinite(frame.width) && frame.width > 0 ? frame.width : (bg?.width || 800);
            const h = frame && Number.isFinite(frame.height) && frame.height > 0 ? frame.height : (bg?.height || 1100);
            el.x = frame && Number.isFinite(frame.x) ? frame.x : 0;
            el.y = frame && Number.isFinite(frame.y) ? frame.y : 0;
            el.width = w;
            el.height = h;
            el.baseWidth = el.baseWidth || w;
            el.baseHeight = el.baseHeight || h;
        }

        const pos = getCoverPointerCoords(evt);
        if (!pos) return;
        // Capture pre-drag state to allow multiple undo steps
        pushCoverHistory();
        coverBuilderState.selectedIds = [id];
        coverBuilderState.selectedId = id;
        coverDragState.active = true;
        coverDragState.id = id;
        coverDragState.mode = mode;
        coverDragState.startX = pos.x;
        coverDragState.startY = pos.y;
        coverDragState.origX = Number(el.x) || 0;
        coverDragState.origY = Number(el.y) || 0;
        coverDragState.origW = Number(el.width) || Number(el.baseWidth) || Number(el.pathViewW) || 0;
        coverDragState.origH = Number(el.height) || Number(el.baseHeight) || Number(el.pathViewH) || 0;
        coverDragState.origX1 = Number.isFinite(el.x1) ? el.x1 : null;
        coverDragState.origY1 = Number.isFinite(el.y1) ? el.y1 : null;
        coverDragState.origX2 = Number.isFinite(el.x2) ? el.x2 : null;
        coverDragState.origY2 = Number.isFinite(el.y2) ? el.y2 : null;
        coverDragState.origPoints = Array.isArray(el.points) ? el.points.map(p => ({
            x: Number(p.x) || 0,
            y: Number(p.y) || 0
        })) : null;
        coverDragState.axisLock = null; // 'x' or 'y' when modifier-constrained
        coverDragState.moved = false;
        evt.stopPropagation();
        evt.preventDefault();
    }

    function handleCoverPointerMove(evt) {
        if (!coverDragState.active) return;
        const el = coverBuilderState.elements.find(e => e.id === coverDragState.id);
        if (!el || el.locked) return;
        ensureCoverElementBases(el);
        const pos = getCoverPointerCoords(evt);
        if (!pos) return;
        let dx = pos.x - coverDragState.startX;
        let dy = pos.y - coverDragState.startY;
        // If Cmd/Meta is held while moving, lock movement to the dominant axis (horizontal or vertical)
        if (coverDragState.mode === 'move') {
            if (evt?.metaKey) {
                if (!coverDragState.axisLock) {
                    coverDragState.axisLock = Math.abs(dx) >= Math.abs(dy) ? 'x' : 'y';
                }
                if (coverDragState.axisLock === 'x') dy = 0;
                if (coverDragState.axisLock === 'y') dx = 0;
            } else {
                coverDragState.axisLock = null;
            }
        }
        // For text elements, allow free resize regardless of aspect lock
        const lockAspect = (el.type === 'text') ? false : (coverAspectLocked || (evt && evt.shiftKey));
        const baseW = el.baseWidth || coverDragState.origW || 1;
        const baseH = el.baseHeight || coverDragState.origH || 1;
        const markMoved = () => {
            if (!coverDragState.moved) {
                if (Math.abs(dx) > 0.25 || Math.abs(dy) > 0.25) coverDragState.moved = true;
            }
        };
        if (coverDragState.mode === 'move') {
            el.x = coverDragState.origX + dx;
            el.y = coverDragState.origY + dy;
            markMoved();
            if (el.shape === 'line') {
                const ox1 = Number.isFinite(coverDragState.origX1) ? coverDragState.origX1 : el.x1;
                const oy1 = Number.isFinite(coverDragState.origY1) ? coverDragState.origY1 : el.y1;
                const ox2 = Number.isFinite(coverDragState.origX2) ? coverDragState.origX2 : el.x2;
                const oy2 = Number.isFinite(coverDragState.origY2) ? coverDragState.origY2 : el.y2;
                el.x1 = (Number.isFinite(ox1) ? ox1 : 0) + dx;
                el.y1 = (Number.isFinite(oy1) ? oy1 : 0) + dy;
                el.x2 = (Number.isFinite(ox2) ? ox2 : 0) + dx;
                el.y2 = (Number.isFinite(oy2) ? oy2 : 0) + dy;
                // Update bbox so hitboxes/selection stay aligned
                const minX = Math.min(el.x1, el.x2);
                const minY = Math.min(el.y1, el.y2);
                const maxX = Math.max(el.x1, el.x2);
                const maxY = Math.max(el.y1, el.y2);
                el.x = minX;
                el.y = minY;
                el.width = Math.max(1, maxX - minX);
                el.height = Math.max(1, maxY - minY);
            }
            if (el.shape === 'polygon' && Array.isArray(coverDragState.origPoints)) {
                el.points = translatePolygon(coverDragState.origPoints, dx, dy);
                const bb = getPolygonBBox(el.points);
                if (bb) {
                    el.x = bb.x;
                    el.y = bb.y;
                    el.width = bb.width;
                    el.height = bb.height;
                }
            }
        } else {
            // resize with optional aspect lock (shift enforces lock)
            const mode = coverDragState.mode;
            let newX = coverDragState.origX;
            let newY = coverDragState.origY;
            let newW = coverDragState.origW;
            let newH = coverDragState.origH;

            if (lockAspect) {
                const sx = mode.includes('e') ? (coverDragState.origW + dx) / baseW : (mode.includes('w') ? (coverDragState.origW - dx) / baseW : null);
                const sy = mode.includes('s') ? (coverDragState.origH + dy) / baseH : (mode.includes('n') ? (coverDragState.origH - dy) / baseH : null);
                let targetScale = 1;
                if (sx !== null && sy !== null) {
                    targetScale = Math.max(sx, sy);
                } else {
                    targetScale = (sx !== null ? sx : (sy !== null ? sy : 1));
                }
                targetScale = Math.max(0.05, targetScale);

                // Preserve aspect using best-known ratios
                const ratio = (() => {
                    if (Number.isFinite(el.aspectRatio) && el.aspectRatio > 0) return el.aspectRatio;
                    const bw = Number(el.baseWidth) || Number(el.pathViewW) || baseW;
                    const bh = Number(el.baseHeight) || Number(el.pathViewH) || baseH;
                    if (bw && bh) return bh / bw;
                    return baseH && baseW ? baseH / baseW : 1;
                })();

                newW = Math.max(10, baseW * targetScale);
                newH = Math.max(10, baseH * targetScale);
                if (Number.isFinite(ratio) && ratio > 0) {
                    newH = newW * ratio;
                }
                if (mode.includes('w')) {
                    newX = coverDragState.origX + (coverDragState.origW - newW);
                }
                if (mode.includes('n')) {
                    newY = coverDragState.origY + (coverDragState.origH - newH);
                }
                el.scale = targetScale;
            } else {
                if (mode.includes('e')) {
                    newW = Math.max(10, coverDragState.origW + dx);
                }
                if (mode.includes('s')) {
                    newH = Math.max(10, coverDragState.origH + dy);
                }
                if (mode.includes('w')) {
                    newW = Math.max(10, coverDragState.origW - dx);
                    newX = coverDragState.origX + dx;
                }
                if (mode.includes('n')) {
                    newH = Math.max(10, coverDragState.origH - dy);
                    newY = coverDragState.origY + dy;
                }
                const scaleW = newW / (baseW || 1);
                const scaleH = newH / (baseH || 1);
                el.scale = Math.max(scaleW, scaleH);
            }
            if (el.shape === 'polygon' && Array.isArray(coverDragState.origPoints)) {
                const origBB = getPolygonBBox(coverDragState.origPoints) || {
                    x: coverDragState.origX,
                    y: coverDragState.origY,
                    width: coverDragState.origW,
                    height: coverDragState.origH
                };
                const originX = mode.includes('w') ? (origBB.x + origBB.width) : origBB.x;
                const originY = mode.includes('n') ? (origBB.y + origBB.height) : origBB.y;
                const sx = lockAspect ? (newW / (origBB.width || 1)) : (newW / (origBB.width || 1));
                const sy = lockAspect ? (newH / (origBB.height || 1)) : (newH / (origBB.height || 1));
                const pts = scalePolygon(coverDragState.origPoints, sx, sy, originX, originY);
                el.points = pts;
                const bb = getPolygonBBox(pts);
                if (bb) {
                    el.x = bb.x;
                    el.y = bb.y;
                    el.width = bb.width;
                    el.height = bb.height;
                } else {
                    el.x = newX;
                    el.y = newY;
                    el.width = newW;
                    el.height = newH;
                }
            } else {
                el.x = newX;
                el.y = newY;
                el.width = newW;
                el.height = newH;
            }
            if (!coverDragState.moved) {
                if (Math.abs(newW - coverDragState.origW) > 0.25 || Math.abs(newH - coverDragState.origH) > 0.25 || Math.abs(newX - coverDragState.origX) > 0.25 || Math.abs(newY - coverDragState.origY) > 0.25) {
                    coverDragState.moved = true;
                }
            }
        }
        syncCoverElementControls();
        if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
        evt.preventDefault();
    }

    function endCoverDrag() {
        if (!coverDragState.active) return;
        coverDragState.active = false;
        const finishedId = coverDragState.id;
        coverDragState.id = null;
        // Only commit and rebuild if there was real movement
        if (coverDragState.moved) {
            pushCoverHistory();
            if (finishedId) {
                applyProxyToBackgroundById(finishedId);
            }
        }
    }

    function renderCoverOverlay(bg) {
        const container = document.getElementById('coverBuilderPreview');
        if (!container) return;
        if (!bg || !bg.dataUrl) {
            container.innerHTML = '<span style="color:#888; font-size:0.9em;">Select a cover template first.</span>';
            updateAddElementAvailability();
            return;
        }
        container.setAttribute('tabindex', '0');
        container.addEventListener('mousedown', () => {
            try {
                container.focus();
            } catch (_e) {}
        }, {
            once: true,
            capture: true
        });
        const aspect = bg.width && bg.height ? `${bg.width}/${bg.height}` : '8.5/11';
        container.style.aspectRatio = aspect;
        const bgUrl = bg.dataUrl + (bg.version ? `#v=${bg.version}` : '');
        const elements = Array.isArray(coverBuilderState.elements) ? coverBuilderState.elements : [];
        // Ensure background proxy has valid box; hydrate from frame/SVG if zero
        const frame = coverBuilderState.photoFrame;
        const bgProxyHyd = elements.find(e => e.isBackgroundProxy);
        const needsHydrateFrame = !frame || !Number.isFinite(frame.x) || !Number.isFinite(frame.y) || !Number.isFinite(frame.width) || frame.width === 0 || !Number.isFinite(frame.height) || frame.height === 0;
        const needsHydrateProxy = bgProxyHyd && (!Number.isFinite(bgProxyHyd.width) || bgProxyHyd.width === 0 || !Number.isFinite(bgProxyHyd.height) || bgProxyHyd.height === 0);
        if (needsHydrateFrame || needsHydrateProxy) {
            const hydrated = hydratePhotoFrameFromSvg();
            if (hydrated) {
                coverBuilderState.photoFrame = hydrated;
                if (bgProxyHyd) {
                    bgProxyHyd.x = hydrated.x;
                    bgProxyHyd.y = hydrated.y;
                    bgProxyHyd.width = hydrated.width;
                    bgProxyHyd.height = hydrated.height;
                    bgProxyHyd.baseWidth = hydrated.intrinsicWidth || hydrated.width;
                    bgProxyHyd.baseHeight = hydrated.intrinsicHeight || hydrated.height;
                }
            } else if (bgProxyHyd) {
                const w = (frame && Number.isFinite(frame.width) && frame.width > 0) ? frame.width : (bg.width || 800);
                const h = (frame && Number.isFinite(frame.height) && frame.height > 0) ? frame.height : (bg.height || 1100);
                bgProxyHyd.x = (frame && Number.isFinite(frame.x)) ? frame.x : 0;
                bgProxyHyd.y = (frame && Number.isFinite(frame.y)) ? frame.y : 0;
                bgProxyHyd.width = w;
                bgProxyHyd.height = h;
                bgProxyHyd.baseWidth = bgProxyHyd.baseWidth || w;
                bgProxyHyd.baseHeight = bgProxyHyd.baseHeight || h;
            }
        }
        // Final safety: if proxy still zero, force to background size
        if (bgProxyHyd && (!Number.isFinite(bgProxyHyd.width) || bgProxyHyd.width === 0 || !Number.isFinite(bgProxyHyd.height) || bgProxyHyd.height === 0)) {
            const w = bg.width || frame?.width || 800;
            const h = bg.height || frame?.height || 1100;
            bgProxyHyd.width = w;
            bgProxyHyd.height = h;
            bgProxyHyd.baseWidth = bgProxyHyd.baseWidth || w;
            bgProxyHyd.baseHeight = bgProxyHyd.baseHeight || h;
        }
        const selectedSet = new Set(Array.isArray(coverBuilderState.selectedIds) ? coverBuilderState.selectedIds : []);
        if (coverBuilderState.authorOmitBylinePermission) {
            const bylineEl = elements.find(e => (e.id || '').toLowerCase() === 'byline');
            if (bylineEl && !bylineEl._omitPermissionApplied) {
                if (bylineEl.visible !== false) bylineEl.visible = false;
                bylineEl._omitPermissionApplied = true;
            }
        }
        const hideBgImage = elements.some(el => (el?.isBackgroundProxy || (el?.id || '').toLowerCase().startsWith('photo_')) && el.visible === false);
        const renderOrdered = [...elements].filter(el => el.visible !== false).sort((a, b) => (a.z || 0) - (b.z || 0));
        const selectedEls = renderOrdered.filter(el => selectedSet.has(el.id));
        const topSelectedZ = selectedEls.length ? Math.max(...selectedEls.map(el => el.z || 0)) : null;
        const svgShapes = renderOrdered.map(renderCoverElementSvg).join('');

        // If the background photo proxy is hidden, paint an opaque mask over its area so the
        // embedded photo in the background <object> is visually suppressed.
        const photoProxy = elements.find(e => e.isBackgroundProxy);
        const photoMask = (photoProxy && photoProxy.visible === false && coverBuilderState.photoFrame) ?
            (() => {
                const f = coverBuilderState.photoFrame;
                const fx = Number(f.x) || 0;
                const fy = Number(f.y) || 0;
                const fw = Number(f.width || f.intrinsicWidth) || (bg.width || 1000);
                const fh = Number(f.height || f.intrinsicHeight) || (bg.height || 1300);
                return `<rect x="${fx}" y="${fy}" width="${fw}" height="${fh}" fill="#ffffff" opacity="1" pointer-events="none"></rect>`;
            })() :
            '';
        // Hitboxes for selection: locked elements should not block picking lower z elements behind them
        // Skip hitboxes for currently selected elements so their resize handles remain clickable
        const buildHitbox = (el) => {
            const x = Number(el.x) || 0;
            const y = Number(el.y) || 0;
            const w = Math.max(1, Number(el.width) || 1);
            const h = Math.max(1, Number(el.height) || 1);
            let hx = x,
                hy = y,
                hw = w,
                hh = h;
            if (el.shape === 'line' && Number.isFinite(el.x1) && Number.isFinite(el.y1) && Number.isFinite(el.x2) && Number.isFinite(el.y2)) {
                const minX = Math.min(el.x1, el.x2);
                const minY = Math.min(el.y1, el.y2);
                const maxX = Math.max(el.x1, el.x2);
                const maxY = Math.max(el.y1, el.y2);
                hx = minX;
                hy = minY;
                hw = Math.max(1, maxX - minX || 1);
                hh = Math.max(1, maxY - minY || 1);
            }
            return {
                hx,
                hy,
                hw,
                hh
            };
        };

        // Hitboxes for unselected, draggable elements (avoid blocking selected handles)
        const selectedHitboxes = renderOrdered
            .filter(el => !selectedSet.has(el.id))
            .filter(el => !el.locked)
            .filter(el => topSelectedZ === null || (el.z || 0) >= topSelectedZ)
            .map(el => {
                const {
                    hx,
                    hy,
                    hw,
                    hh
                } = buildHitbox(el);
                const dragAttr = `onpointerdown="startCoverDrag(event,'${el.id}','move')"`;
                const clickAttr = `onclick="handleCoverElementClick(event,'${el.id}')"`;
                return `<rect x="${hx}" y="${hy}" width="${hw}" height="${hh}" fill="transparent" opacity="0" ${dragAttr} ${clickAttr} style="pointer-events:auto;"></rect>`;
            }).join('');

        // Dedicated hitboxes for currently selected elements so newly added text boxes can always be dragged
        const selectedDragHitboxes = renderOrdered
            .filter(el => selectedSet.has(el.id))
            .filter(el => !el.locked)
            // Do not overlay resize handles for images/shapes/clip or background proxy; rely on handles
            .filter(el => !el.isBackgroundProxy && (el.type === 'text'))
            .map(el => {
                const {
                    hx,
                    hy,
                    hw,
                    hh
                } = buildHitbox(el);
                return `<rect x="${hx}" y="${hy}" width="${hw}" height="${hh}" fill="transparent" opacity="0.01" onpointerdown="startCoverDrag(event,'${el.id}','move')" onclick="handleCoverElementClick(event,'${el.id}')" style="pointer-events:auto; cursor: move;"></rect>`;
            }).join('');

        // Dedicated hitbox for background proxy to guarantee selection/drag, even if ordering or locking of other elements interferes
        const bgProxyHitbox = (() => {
            const p = photoProxy;
            const isSelected = p && selectedSet.has(p.id);
            if (!p || p.locked || p.visible === false || !isSelected) return '';
            const hx = Number(p.x) || 0;
            const hy = Number(p.y) || 0;
            const hw = Number(p.width) || 1;
            const hh = Number(p.height) || 1;
            // Transparent hitbox for the selected background proxy only
            return `<rect x="${hx}" y="${hy}" width="${hw}" height="${hh}" fill="transparent" opacity="0.01" onpointerdown="startCoverDrag(event,'${p.id}','move')" onclick="handleCoverElementClick(event,'${p.id}')" style="pointer-events:all; cursor: move;"></rect>`;
        })();
        const renderBgUrl = (() => {
            if (!hideBgImage || !bg?.svgDoc) return bgUrl;
            try {
                const cloned = bg.svgDoc.cloneNode(true);
                cloned.querySelectorAll('image').forEach(img => {
                    img.setAttribute('opacity', '0');
                    img.style.opacity = '0';
                });
                const serialized = new XMLSerializer().serializeToString(cloned.documentElement);
                return 'data:image/svg+xml;utf8,' + encodeURIComponent(serialized);
            } catch (_e) {
                return bgUrl;
            }
        })();

        const zoomVal = Number(coverBuilderState.previewZoom) || 1;
        container.innerHTML = `
            <div data-cover-zoom-outer style="position:relative; width:100%; height:100%; display:flex; align-items:flex-start; justify-content:center; overflow:hidden;">
                <div data-cover-zoom-wrap style="position:relative; width:100%; height:100%; transform:scale(${zoomVal}); transform-origin:center top;">
                    <object data="${renderBgUrl}" type="image/svg+xml" style="position:absolute; inset:0; width:100%; height:100%; pointer-events:none;" onload="this.style.background='transparent'; this.style.transform='translate(0,0)';"></object>
                    <svg id="coverBuilderOverlaySvg" viewBox="0 0 ${bg.width || 1000} ${bg.height || 1300}" preserveAspectRatio="xMidYMid meet" style="position:absolute; inset:0; width:100%; height:100%; pointer-events:auto;" onclick="handleCoverBackgroundClick(event)">
                        ${photoMask}
                        ${selectedDragHitboxes}
                        ${svgShapes}
                        ${selectedHitboxes}
                        ${bgProxyHitbox}
                    </svg>
                </div>
            </div>
        `;
        ensureCoverDragListeners();
        updateAddElementAvailability();
        applyCoverPreviewZoom();
    }

    function applyCoverPreviewZoom() {
        const wrap = document.querySelector('#coverBuilderPreview [data-cover-zoom-wrap]');
        const z = Math.max(0.5, Math.min(3, Number(coverBuilderState.previewZoom) || 1));
        coverBuilderState.previewZoom = z;
        if (wrap) {
            wrap.style.transform = `scale(${z})`;
            wrap.style.transformOrigin = 'center top';
        }
        const label = document.getElementById('coverPreviewZoomLabel');
        if (label) {
            label.textContent = Math.round(z * 100) + '%';
        }
    }

    function adjustCoverPreviewZoom(delta) {
        const current = Number(coverBuilderState.previewZoom) || 1;
        coverBuilderState.previewZoom = current + delta;
        applyCoverPreviewZoom();
    }

    function renderCoverElementList() {
        const treeContainer = document.getElementById('coverElementTree');
        if (!treeContainer) return;
        coverBuilderState.elements = normalizeCoverElements(coverBuilderState.elements || []);
        const elements = Array.isArray(coverBuilderState.elements) ? coverBuilderState.elements : [];
        const isSharedTemplate = (typeof coverTemplateSource === 'string' && coverTemplateSource.toLowerCase() === 'shared');
        const needsZ = elements.some(el => typeof el.z !== 'number');
        let orderedElements;
        if (isSharedTemplate) {
            // Preserve traversal order, but normalize common text ordering to match template authoring
            const textPriority = ['title', 'subtitle', 'byline', 'date'];
            const lowerId = (el) => (el.id || el.displayId || '').toLowerCase();
            const byId = new Map();
            elements.forEach(el => byId.set(lowerId(el), el));
            const taken = new Set();
            const prioritized = [];
            textPriority.forEach(id => {
                const found = byId.get(id);
                if (found) {
                    prioritized.push(found);
                    taken.add(found);
                }
            });
            const rest = elements.filter(el => !taken.has(el));
            orderedElements = [...prioritized, ...rest];
            // Keep background proxy last
            const bgProxy = orderedElements.filter(el => el.isBackgroundProxy);
            const nonBg = orderedElements.filter(el => !el.isBackgroundProxy);
            orderedElements = [...nonBg, ...bgProxy];
            // Apply z-index: top of list highest; background proxy at -1
            const total = orderedElements.length;
            orderedElements.forEach((el, idx) => {
                el.z = (total - idx);
                if (el.isBackgroundProxy) {
                    el.z = -1; // keep behind other overlays
                }
            });
        } else {
            if (needsZ) {
                updateCoverZFromOrder(elements);
            }
            orderedElements = [...elements].sort((a, b) => (b.z || 0) - (a.z || 0));
        }
        if (!Array.isArray(coverBuilderState.selectedIds)) {
            coverBuilderState.selectedIds = [];
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover path render', {
                    id: el.id,
                    viewW,
                    viewH,
                    targetW,
                    targetH,
                    scaleX,
                    scaleY,
                    flipX: !!el.flipX,
                    flipY: !!el.flipY,
                    rotation: rot,
                    offX,
                    offY,
                    x,
                    y
                });
            }
        }
        if (!coverBuilderState.selectedIds.length && orderedElements.length) {
            coverBuilderState.selectedIds = [orderedElements[0].id];
        }
        coverBuilderState.selectedId = coverBuilderState.selectedIds[0] || '';
        const selectedSet = new Set(coverBuilderState.selectedIds);
        const tree = buildCoverElementTree(orderedElements);

        const renderNode = (node, depth = 0) => {
            const isSelected = selectedSet.has(node.id);
            const eye = node.visible === false ? '👁' : '👁';
            const eyeOpacity = node.visible === false ? 0.45 : 1;
            const effectiveLocked = !!node.locked;
            const lockIcon = effectiveLocked ? '🔒' : '🔓';
            // Emoji color doesn't respond to CSS color reliably; use button opacity for clear dimming
            const lockOpacity = effectiveLocked ? 1 : 0.35;
            const indent = depth * 14;
            const rowBg = isSelected ? '#eef2ff' : 'transparent';
            const rowBorder = isSelected ? '1px solid #cdd7ff' : '1px solid transparent';
            const dragAttrs = `draggable="true" ondragstart="handleCoverListDragStart(event,'${node.id}')" ondragover="handleCoverListDragOver(event,'${node.id}')" ondragleave="handleCoverListDragLeave(event,'${node.id}')" ondrop="handleCoverListDrop(event,'${node.id}')"`;
            const isDropTarget = coverListDragState.targetId === node.id;
            const dropStyle = isDropTarget ? 'box-shadow: inset 0 2px 0 0 #0d6efd;' : '';
            const label = node.displayId || node.id || node.type || 'element';
            const typeBadge = node.type ? `<span style="font-size:0.75em; color:#666;">${node.type}</span>` : '';
            const extraBadge = node.isBackgroundProxy ? `<span style="font-size:0.75em; color:#0a58ca;">(background)</span>` : '';
            const childHtml = (node.children || []).map(child => renderNode(child, depth + 1)).join('');
            return `
                <div class="cover-tree-row" data-id="${node.id}" onclick="selectCoverElementById('${node.id}', event)" ${dragAttrs} style="display:flex; align-items:center; gap:6px; padding:4px 6px; margin:1px 0; cursor:grab; background:${rowBg}; border-radius:4px; border:${rowBorder}; ${dropStyle}">
                    <button type="button" aria-label="Toggle visibility" title="${node.visible === false ? 'Hidden (click to show)' : 'Visible (click to hide)'}" onclick="return handleCoverVisibilityClick(event, '${node.id}')" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; min-width:0; line-height:1;">
                        <span style="opacity:${eyeOpacity * 0.8}; display:inline-block; transform: translateY(-1px); font-size:13px; color:#666;">${eye}</span>
                    </button>
                    <button type="button" aria-label="Toggle lock" title="${effectiveLocked ? 'Locked (click to unlock)' : 'Unlocked (click to lock)'}" onclick="return handleCoverLockClick(event, '${node.id}')" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; min-width:0; line-height:1; opacity:${lockOpacity * 0.9};">
                        <span style="display:inline-block; transform: translateY(-1px); font-size:13px; color:#666;">${lockIcon}</span>
                    </button>
                    <div style="flex:1; display:flex; align-items:center; gap:6px; margin-left:${indent}px;">
                        <span style="font-weight:${isSelected ? '600' : '500'}; color:#333;">${label}</span>
                        ${typeBadge}${extraBadge}
                    </div>
                    <button type="button" aria-label="Delete element" title="Delete element" onclick="return handleCoverDeleteClick(event, '${node.id}')" class="btn btn-light btn-sm" style="width:18px; height:18px; padding:0; min-width:0; line-height:1; margin-left:auto; font-size:12px; display:flex; align-items:center; justify-content:center;">
                        🗑
                    </button>
                </div>
                ${childHtml}
            `;
        };

        if (!tree.length) {
            treeContainer.innerHTML = '<div style="color:#777; padding:4px 0;">No elements loaded.</div>';
        } else {
            treeContainer.innerHTML = tree.map(n => renderNode(n, 0)).join('');
        }

        syncCoverElementControls();
        updateAspectLockUI();
        applyCoverElementListCollapseState();
        updateAddElementAvailability();
    }

    function updateAddElementAvailability() {
        const btn = document.getElementById('coverAddElementBtn');
        const sel = document.getElementById('coverAddElementSelect');
        const enabled = !!(coverBuilderState && coverBuilderState.background && coverBuilderState.background.dataUrl);
        if (btn) btn.disabled = !enabled;
        if (sel) sel.disabled = !enabled;
    }

    function handleCoverExportFormatChange(val) {
        coverBuilderState.exportFormat = val || 'png-24';
        coverBuilderState.exportQuality = getExportQualityForFormat(coverBuilderState.exportFormat);
        coverBuilderState.dirty = true;
    }

    function handleAuthorOmitBylinePermissionChange(checked) {
        coverBuilderState.authorOmitBylinePermission = !!checked;
        coverBuilderState.dirty = true;
        // If permission is granted, default-hide the byline element; user may re-show via eye icon
        const bylineEl = (coverBuilderState.elements || []).find(e => (e.id || '').toLowerCase() === 'byline');
        if (bylineEl) {
            if (checked && bylineEl.visible !== false) {
                bylineEl.visible = false;
                bylineEl._omitPermissionApplied = true;
            }
            if (!checked && bylineEl.visible === false) {
                // do not auto-show; user controls visibility; leave as-is
            }
            renderCoverElementList();
            if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
        }
    }

    function getExportQualityForFormat(format) {
        const fmt = (format || '').toLowerCase();
        if (fmt === 'jpeg-high') return 0.9;
        if (fmt === 'jpeg-medium-high') return 0.8;
        if (fmt === 'jpeg-medium') return 0.6;
        return null; // PNG or default
    }

    function toggleCoverElementList() {
        const block = document.getElementById('coverElementListRow');
        if (!block) return;
        coverElementListCollapsed = !coverElementListCollapsed;
        applyCoverElementListCollapseState();
    }

    function expandCoverElementList() {
        if (coverElementListCollapsed) {
            coverElementListCollapsed = false;
            applyCoverElementListCollapseState();
        }
    }

    // Keep background photo proxies in sync when their overlay element moves or changes
    function applyProxyToBackgroundById(id) {
        const proxy = coverBuilderState.elements.find(e => e.id === id && e.isBackgroundProxy);
        if (!proxy) return;
        syncPhotoFrameFromProxy(proxy);
        coverRebuildBackgroundSvg(coverBuilderState.photoHref || proxy.imagePath || '', proxy, 'applyProxyToBackgroundById');
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
    }

    function syncPhotoFrameFromProxy(proxy) {
        if (!proxy) return;
        coverBuilderState.photoFrame = {
            x: proxy.x,
            y: proxy.y,
            width: proxy.width,
            height: proxy.height,
            intrinsicWidth: proxy.baseWidth || proxy.width,
            intrinsicHeight: proxy.baseHeight || proxy.height,
            parentId: proxy.parentId || null
        };
    }

    function hydratePhotoFrameFromSvg() {
        const bg = coverBuilderState.background;
        if (!bg || !bg.svgDoc) return null;
        const photoId = coverBuilderState.photoId || 'photo_x5F_1';
        let node = bg.svgDoc.querySelector(`#${photoId}`) || bg.svgDoc.getElementById(photoId);
        if (!node) {
            node = bg.svgDoc.querySelector('#photo_1') || bg.svgDoc.getElementById('photo_1');
        }
        if (!node) {
            node = bg.svgDoc.querySelector('image');
        }
        if (!node) return null;
        try {
            const bb = node.getBBox();
            return {
                x: bb.x,
                y: bb.y,
                width: bb.width,
                height: bb.height,
                intrinsicWidth: parseFloat(node.getAttribute('width')) || bb.width || null,
                intrinsicHeight: parseFloat(node.getAttribute('height')) || bb.height || null,
                parentId: null
            };
        } catch (_e) {
            return null;
        }
    }

    function applyCoverElementListCollapseState() {
        const block = document.getElementById('coverElementListRow');
        const treeShell = document.getElementById('coverElementTreeShell');
        const tree = document.getElementById('coverElementTree');
        const inlineChevron = document.getElementById('coverElementInlineChevron');
        if (!block || !treeShell || !tree) return;
        if (coverElementListCollapsed) {
            treeShell.style.maxHeight = '46px';
            tree.style.maxHeight = '44px';
            block.style.display = 'block';
            if (inlineChevron) inlineChevron.textContent = '▾';
        } else {
            treeShell.style.maxHeight = 'calc(100vh - 280px)';
            tree.style.maxHeight = 'calc(100vh - 300px)';
            block.style.display = 'block';
            if (inlineChevron) inlineChevron.textContent = '▴';
        }
    }

    function toggleCoverAspectLock() {
        coverAspectLocked = !coverAspectLocked;
        coverBuilderState.aspectLocked = coverAspectLocked;
        updateAspectLockUI();
    }

    function applyCoverListDropHighlight(el, active) {
        if (!el || !el.style) return;
        el.style.boxShadow = active ? 'inset 0 2px 0 0 #0d6efd' : '';
        el.style.background = '';
    }

    function handleCoverListDragStart(evt, id) {
        const el = (coverBuilderState.elements || []).find(e => e.id === id);
        if (!el || el.locked) {
            if (evt && evt.preventDefault) evt.preventDefault();
            return;
        }
        coverListDragState.id = id;
        coverListDragState.targetId = null;
        if (evt?.dataTransfer) {
            evt.dataTransfer.effectAllowed = 'move';
            evt.dataTransfer.setData('text/plain', id);
        }
    }

    function handleCoverListDragOver(evt, targetId) {
        if (!coverListDragState.id || coverListDragState.id === targetId) return;
        if (evt && evt.preventDefault) evt.preventDefault();
        if (evt?.dataTransfer) evt.dataTransfer.dropEffect = 'move';
        coverListDragState.targetId = targetId;
        applyCoverListDropHighlight(evt?.currentTarget, true);
    }

    function handleCoverListDrop(evt, targetId) {
        if (evt && evt.preventDefault) evt.preventDefault();
        const srcId = coverListDragState.id;
        applyCoverListDropHighlight(evt?.currentTarget, false);
        coverListDragState.targetId = null;
        coverListDragState.id = null;
        if (!srcId || !targetId || srcId === targetId) return;
        const arr = coverBuilderState.elements ? [...coverBuilderState.elements] : [];
        const fromIdx = arr.findIndex(e => e.id === srcId);
        const toIdx = arr.findIndex(e => e.id === targetId);
        if (fromIdx === -1 || toIdx === -1) return;
        const [moved] = arr.splice(fromIdx, 1);
        const insertIdx = fromIdx < toIdx ? Math.max(0, toIdx - 1) : toIdx;
        arr.splice(insertIdx, 0, moved);
        coverBuilderState.elements = normalizeCoverElements(arr);
        // Recompute z-order to match the new list ordering so visual stacking follows the drag result
        updateCoverZFromOrder(coverBuilderState.elements);
        coverBuilderState.selectedIds = [moved.id];
        coverBuilderState.selectedId = moved.id;
        renderCoverElementList();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        pushCoverHistory();
    }

    function handleCoverListDragLeave(evt, targetId) {
        if (!coverListDragState.id) return;
        // Only clear highlight if leaving the current target
        if (coverListDragState.targetId === targetId) {
            coverListDragState.targetId = null;
            applyCoverListDropHighlight(evt?.currentTarget, false);
        }
    }

    function updateAspectLockUI() {
        const icon = document.getElementById('coverAspectIcon');
        const btn = document.getElementById('coverAspectToggle');
        if (icon) {
            icon.textContent = coverAspectLocked ? '🔗' : '⇆';
            icon.style.color = '';
        }
        if (btn) {
            btn.classList.remove('btn-primary');
            btn.classList.add('btn-light');
            btn.title = coverAspectLocked ? 'Aspect ratio locked (click to unlock)' : 'Aspect ratio free (click to lock)';
            btn.style.backgroundColor = '';
            btn.style.borderColor = '';
        }
    }

    function updateCoverZFromOrder(elements) {
        if (!Array.isArray(elements)) return;
        const total = elements.length;
        elements.forEach((el, idx) => {
            // Reverse z so first in list is on top (AI-style stacking order)
            el.z = total - idx;
            if (el.isBackgroundProxy) {
                el.z = -1; // keep behind overlays; selection via list/hitbox
            }
        });
    }

    function selectCoverElement(selectEl) {
        // Backward compatibility: allow string id or event target
        if (!selectEl) return;
        if (typeof selectEl === 'string') {
            selectCoverElementById(selectEl);
            return;
        }
        const ids = Array.from(selectEl.selectedOptions || []).map(o => o.value).filter(Boolean);
        if (!ids.length && selectEl.value) ids.push(selectEl.value);
        selectCoverElementById(ids[0] || '', null, ids);
    }

    function selectCoverElementById(id, evt = null, multiIds = null) {
        if (!id) return;
        if (evt) evt.stopPropagation();
        const ids = Array.isArray(multiIds) && multiIds.length ? multiIds : [id];
        coverBuilderState.selectedIds = ids;
        coverBuilderState.selectedId = ids[0] || '';
        syncCoverElementControls();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        renderCoverElementList();
        renderCoverColorSwatches();
    }

    function toggleCoverElementVisibility(id, evt) {
        if (evt) {
            evt.stopPropagation();
            evt.preventDefault();
        }
        if (!id) return;
        const el = coverBuilderState.elements.find(e => e.id === id);
        if (!el) return;
        const idLower = (id || '').toLowerCase();
        const currentVisible = !((el.visible === false) || (el.visible === 'false') || (el.visible === 0) || (el.visible === '0'));
        const nextVisible = !currentVisible;

        // Prevent hiding byline unless permission granted
        if (idLower === 'byline' && nextVisible === false && !coverBuilderState.authorOmitBylinePermission) {
            // Double-check modal checkbox state in case state desynced
            const chk = document.getElementById('modal_authorOmitBylinePermission');
            if (chk && chk.checked) {
                coverBuilderState.authorOmitBylinePermission = true;
            }
        }
        if (idLower === 'byline' && nextVisible === false && !coverBuilderState.authorOmitBylinePermission) {
            showInlineBylineWarning('Disabling a byline may be a copyright violation. Permission has not been granted to remove it.');
            return false;
        }
        pushCoverHistory();
        const childrenByParent = new Map();
        (coverBuilderState.elements || []).forEach(e => {
            const p = (e.parentId || '').toLowerCase();
            if (!childrenByParent.has(p)) childrenByParent.set(p, []);
            childrenByParent.get(p).push(e);
        });

        const cascadeIds = new Set();
        const stack = [idLower];
        while (stack.length) {
            const cur = stack.pop();
            cascadeIds.add(cur);
            const kids = childrenByParent.get(cur) || [];
            kids.forEach(k => stack.push((k.id || '').toLowerCase()));
        }

        coverBuilderState.elements = coverBuilderState.elements.map(e => {
            const key = (e.id || '').toLowerCase();
            if (cascadeIds.has(key)) {
                return Object.assign({}, e, {
                    visible: nextVisible
                });
            }
            return e;
        });
        renderCoverElementList();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        renderCoverColorSwatches();
        pushCoverHistory();
        return false;
    }

    function handleCoverVisibilityClick(evt, id) {
        console.log('cover visibility click', {
            id,
            target: evt?.target?.className
        });
        return toggleCoverElementVisibility(id, evt);
    }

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
        return !!(window?.HOA_CONFIG?.session?.authorMode || window?.HOA_CONFIG?.session?.isAuthor || window?.HOA_CONFIG?.isAuthorMode || (typeof COVER_IS_AUTHOR_MODE !== 'undefined' && COVER_IS_AUTHOR_MODE));
    }

    function updateBylinePermissionVisibility() {
        ensureIsAuthorModeFunction();
        const show = isAuthorModeActive();
        const modalWrap = document.getElementById('modal_authorOmitBylineWrap');
        if (modalWrap) modalWrap.style.display = show ? 'flex' : 'none';
        const inlineWrap = document.getElementById('yamlAuthorOmitBylineWrap');
        if (inlineWrap) inlineWrap.style.display = show ? 'flex' : 'none';
    }

    function handleCoverLockClick(evt, id) {
        if (evt) {
            evt.stopPropagation();
            evt.preventDefault();
        }
        if (!id) return false;
        const el = coverBuilderState.elements.find(e => e.id === id);
        if (!el) return false;
        pushCoverHistory();
        el.locked = !el.locked;
        coverBuilderState.dirty = true;
        // If locked, drop from selection so it cannot stay active
        if (el.locked) {
            coverBuilderState.selectedIds = (coverBuilderState.selectedIds || []).filter(selId => selId !== el.id);
            if (coverBuilderState.selectedId === el.id) {
                coverBuilderState.selectedId = coverBuilderState.selectedIds[0] || '';
            }
        }
        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover lock toggle', {
                id,
                locked: el.locked
            });
        }
        renderCoverElementList();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        return false;
    }

    function deleteCoverElementById(id) {
        if (!id) return;
        const toRemove = new Set();
        const walk = (targetId) => {
            toRemove.add(targetId.toLowerCase());
            (coverBuilderState.elements || []).forEach(el => {
                if ((el.parentId || '').toLowerCase() === targetId.toLowerCase()) {
                    walk(el.id);
                }
            });
        };
        walk(id);
        coverBuilderState.elements = (coverBuilderState.elements || []).filter(el => !toRemove.has((el.id || '').toLowerCase()));
        // Clean selection
        coverBuilderState.selectedIds = (coverBuilderState.selectedIds || []).filter(sel => !toRemove.has((sel || '').toLowerCase()));
        if (coverBuilderState.selectedIds.length === 0 && coverBuilderState.elements.length) {
            coverBuilderState.selectedIds = [coverBuilderState.elements[0].id];
        }
        coverBuilderState.selectedId = coverBuilderState.selectedIds[0] || '';
    }

    function flipCoverElement(axis) {
        const ids = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds : (coverBuilderState.selectedId ? [coverBuilderState.selectedId] : []);
        if (!ids.length) return;
        pushCoverHistory();
        coverBuilderState.elements = coverBuilderState.elements.map(el => {
            if (ids.includes(el.id)) {
                const next = Object.assign({}, el);
                if (axis === 'x') next.flipX = !next.flipX;
                if (axis === 'y') next.flipY = !next.flipY;
                return next;
            }
            return el;
        });
        renderCoverElementList();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        pushCoverHistory();
    }

    function rotateCoverElement() {
        const ids = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds : (coverBuilderState.selectedId ? [coverBuilderState.selectedId] : []);
        if (!ids.length) return;
        pushCoverHistory();
        coverBuilderState.elements = coverBuilderState.elements.map(el => {
            if (ids.includes(el.id)) {
                const next = Object.assign({}, el);
                const rot = Number(next.rotation) || 0;
                next.rotation = (rot + 90) % 360;
                return next;
            }
            return el;
        });
        renderCoverElementList();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        pushCoverHistory();
    }

    function handleCoverDeleteClick(evt, id) {
        if (evt) {
            evt.stopPropagation();
            evt.preventDefault();
        }
        if (!id) return false;
        const el = coverBuilderState.elements.find(e => e.id === id);
        if (el && el.isBackgroundProxy) {
            alert('The background photo control cannot be deleted.');
            return false;
        }
        if (el && el.locked) {
            alert('This element is locked. Unlock it to make changes.');
            return false;
        }
        pushCoverHistory();
        deleteCoverElementById(id);
        renderCoverElementList();
        if (coverBuilderState.background) {
            renderCoverOverlay(coverBuilderState.background);
        }
        renderCoverColorSwatches();
        pushCoverHistory();
        return false;
    }

    function syncCoverElementControls() {
        const primaryId = Array.isArray(coverBuilderState.selectedIds) ? coverBuilderState.selectedIds[0] : coverBuilderState.selectedId;
        coverBuilderState.selectedId = primaryId || coverBuilderState.selectedId;
        const el = coverBuilderState.elements.find(e => e.id === primaryId);
        const setVal = (id, val) => {
            const node = document.getElementById(id);
            if (node) node.value = val !== undefined && val !== null ? val : '';
        };
        if (!el) {
            setVal('coverInputX', '');
            setVal('coverInputY', '');
            setVal('coverInputW', '');
            setVal('coverInputH', '');
            setVal('coverInputScale', '');
            setVal('coverInputFontSize', '');
            setVal('coverInputColor', '#000000');
            setVal('coverInputStrokeWidth', 0);
            setVal('coverInputOpacity', 100);
            setVal('coverInputOpacityNumber', 100);
            setVal('coverInputText', '');
            setVal('coverInputZ', '');
            setVal('coverInputFontFamily', '');
            setVal('coverInputFontWeight', 'normal');
            setVal('coverInputFontStyle', 'normal');
            updateAspectLockUI();
            updateCoverColorModeUI();
            renderCoverColorSwatches();
            return;
        }
        ensureCoverElementBases(el);
        setVal('coverInputX', el.x || 0);
        setVal('coverInputY', el.y || 0);
        setVal('coverInputW', el.width || 0);
        setVal('coverInputH', el.height || 0);
        setVal('coverInputScale', (el.scale || 1).toFixed(2));
        setVal('coverInputFontSize', el.font?.size || 16);
        const mode = (coverBuilderState.colorMode === 'stroke') ? 'stroke' : 'fill';
        const currentColorVal = mode === 'stroke' ? (el.stroke || '#333333') : (el.color || '#000000');
        setVal('coverInputColor', currentColorVal);
        const inferredStrokeWidth = (() => {
            if (el.stroke === 'none' || el.stroke === 'transparent') return 0;
            if (el.strokeWidth !== undefined && el.strokeWidth !== null) return el.strokeWidth;
            return 1;
        })();
        setVal('coverInputStrokeWidth', inferredStrokeWidth);
        const opVal = el.opacity !== undefined ? el.opacity : 1;
        setVal('coverInputOpacity', Math.round(opVal * 100));
        setVal('coverInputOpacityNumber', Math.round(opVal * 100));
        setVal('coverInputText', el.text || '');
        setVal('coverInputZ', el.z || 0);
        setVal('coverInputFontFamily', el.font?.family || '');
        updateFontWeightOptionsForFamily(el.font?.family || '', el.font?.weight || '400');
        setVal('coverInputFontWeight', el.font?.weight || 'normal');
        setVal('coverInputFontStyle', el.font?.style || 'normal');
        updateAspectLockUI();
        if (Array.isArray(coverBuilderState.fontFamilies) && coverBuilderState.fontFamilies.length) {
            populateFontFamilyOptions(coverBuilderState.fontFamilies);
        } else {
            populateFontFamilyOptions([]); // default common list
        }
        updateCoverColorModeUI();
        renderCoverColorSwatches();
    }

    function ensureCoverElementBases(el) {
        if (!el) return;
        if (!Number.isFinite(el.baseWidth) || el.baseWidth <= 0) el.baseWidth = Number(el.width) || 1;
        if (!Number.isFinite(el.baseHeight) || el.baseHeight <= 0) el.baseHeight = Number(el.height) || 1;
        if (el.shape === 'polygon' && Array.isArray(el.points)) {
            if (!el.basePoints) {
                el.basePoints = el.points.map(p => ({
                    x: Number(p.x) || 0,
                    y: Number(p.y) || 0
                }));
            }
            const bb = getPolygonBBox(el.points);
            if (bb) {
                el.baseWidth = el.baseWidth || bb.width || 1;
                el.baseHeight = el.baseHeight || bb.height || 1;
            }
        }
        if (el.shape === 'path') {
            // Always anchor base dims to the path's own viewBox/bbox so scaling matches intrinsic size
            const pvw = Number(el.pathViewW) || Number(el.width) || 1;
            const pvh = Number(el.pathViewH) || Number(el.height) || 1;
            el.baseWidth = Math.max(1, pvw);
            el.baseHeight = Math.max(1, pvh);
            // Guard against tiny or zero dimensions from malformed SVGs
            el.baseWidth = Math.max(1, el.baseWidth);
            el.baseHeight = Math.max(1, el.baseHeight);
            // Keep viewBox dimensions aligned with base dimensions to avoid runaway scale factors
            if (!Number.isFinite(el.pathViewW) || el.pathViewW <= 0) {
                el.pathViewW = el.baseWidth;
            }
            if (!Number.isFinite(el.pathViewH) || el.pathViewH <= 0) {
                el.pathViewH = el.baseHeight;
                // Prefer stroke-width from styles/attr; if stroke is explicitly none and width is missing, keep width at 0
                const lineStrokeWidthAttr = toNum(node.getAttribute('stroke-width'), NaN);
                const lineStrokeWidthStyle = toNum(styles['stroke-width'], NaN);
                if (Number.isFinite(lineStrokeWidthAttr)) {
                    common.strokeWidth = lineStrokeWidthAttr;
                } else if (Number.isFinite(lineStrokeWidthStyle)) {
                    common.strokeWidth = lineStrokeWidthStyle;
                } else {
                    common.strokeWidth = (common.stroke === 'none' || common.stroke === 'transparent') ? 0 : 1;
                }
                if (common.stroke === 'none' || common.stroke === 'transparent') {
                    common.strokeWidth = 0;
                }
                el.width = el.baseWidth;
            }
            if (!Number.isFinite(el.height) || el.height <= 0) {
                el.height = el.baseHeight;
            }
            el.width = Math.max(1, el.width);
            el.height = Math.max(1, el.height);
            if (!Number.isFinite(el.aspectRatio) || el.aspectRatio <= 0) {
                el.aspectRatio = el.baseWidth ? (el.baseHeight / el.baseWidth) : null;
            }
            // Keep captured offsets; rendering will normalize by translating -offset to anchor scaling
            if (!Number.isFinite(el.pathOffsetX)) el.pathOffsetX = 0;
            if (!Number.isFinite(el.pathOffsetY)) el.pathOffsetY = 0;
        }
        if (!Number.isFinite(el.rotation)) el.rotation = 0;
        if (!Number.isFinite(el.scale) || el.scale <= 0) {
            const bw = el.baseWidth || 1;
            el.scale = (Number(el.width) || bw) / bw;
            if (!Number.isFinite(el.scale) || el.scale <= 0) el.scale = 1;
        }
    }

    function applyScaleToElement(el, scale) {
        if (el.locked) return;
        ensureCoverElementBases(el);
        const safeScale = Math.max(0.01, scale);
        const bw = Math.max(1, el.baseWidth || 1);
        const bh = Math.max(1, el.baseHeight || 1);
        const cx = (Number(el.x) || 0) + (Number(el.width) || 0) / 2;
        const cy = (Number(el.y) || 0) + (Number(el.height) || 0) / 2;
        if (el.shape === 'polygon' && Array.isArray(el.points) && Array.isArray(el.basePoints)) {
            const bbBase = getPolygonBBox(el.basePoints) || {
                cx,
                cy
            };
            const newPts = scalePolygon(el.basePoints, safeScale, safeScale, bbBase.cx ?? cx, bbBase.cy ?? cy);
            const bb = getPolygonBBox(newPts);
            if (bb) {
                el.points = newPts;
                el.x = bb.x;
                el.y = bb.y;
                el.width = bb.width;
                el.height = bb.height;
            }
        } else {
            const newW = Math.max(1, bw * safeScale);
            const newH = Math.max(1, bh * safeScale);
            el.width = newW;
            el.height = newH;
            el.x = cx - newW / 2;
            el.y = cy - newH / 2;
        }
        el.scale = safeScale;
        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover scale apply', {
                id: el.id,
                type: el.type,
                safeScale,
                baseWidth: bw,
                baseHeight: bh,
                width: el.width,
                height: el.height,
                x: el.x,
                y: el.y
            });
        }
    }

    function getPolygonBBox(points) {
        if (!Array.isArray(points) || !points.length) return null;
        const xs = points.map(p => Number(p.x) || 0);
        const ys = points.map(p => Number(p.y) || 0);
        const minX = Math.min(...xs);
        const maxX = Math.max(...xs);
        const minY = Math.min(...ys);
        const maxY = Math.max(...ys);
        return {
            x: minX,
            y: minY,
            width: maxX - minX,
            height: maxY - minY,
            cx: (minX + maxX) / 2,
            cy: (minY + maxY) / 2
        };
    }

    function translatePolygon(points, dx, dy) {
        return (points || []).map(p => ({
            x: (Number(p.x) || 0) + dx,
            y: (Number(p.y) || 0) + dy
        }));
    }

    function scalePolygon(points, sx, sy, ox, oy) {
        const originX = Number(ox) || 0;
        const originY = Number(oy) || 0;
        return (points || []).map(p => {
            const px = Number(p.x) || 0;
            const py = Number(p.y) || 0;
            return {
                x: originX + (px - originX) * sx,
                y: originY + (py - originY) * sy
            };
        });
    }

    function updateCoverElementField(field, value) {
        const ids = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds : (coverBuilderState.selectedId ? [coverBuilderState.selectedId] : []);
        if (!ids.length) return;
        pushCoverHistory();
        const applyTo = coverBuilderState.elements.filter(e => ids.includes(e.id) && !e.locked);
        if (!applyTo.length) {
            alert('This element is locked. Unlock it to make changes.');
            return;
        }
        applyTo.forEach(el => {
            ensureCoverElementBases(el);
            if (field === 'opacity') {
                const raw = parseFloat(value);
                const op = Math.max(0, Math.min(100, isNaN(raw) ? 0 : raw));
                const frac = op / 100;
                el.opacity = frac;
                const num = document.getElementById('coverInputOpacityNumber');
                const rng = document.getElementById('coverInputOpacity');
                if (num) num.value = op;
                if (rng && rng.value != op) rng.value = op;
            } else if (field === 'text') {
                el.text = value;
            } else if (field === 'imagePath') {
                el.imagePath = value;
            } else if (field === 'color') {
                const next = value || '#000000';
                el.color = next;
                el.fill = next;
                el.stroke = el.stroke === undefined ? 'none' : el.stroke;
                console.log('cover element color set', {
                    id: el.id,
                    type: el.type,
                    shape: el.shape,
                    fill: el.fill,
                    stroke: el.stroke,
                    pathDataLen: (el.pathData || '').length
                });
            } else if (field === 'stroke') {
                el.stroke = value || '#333333';
                // If any background proxy was edited, push changes to background photo
                const proxy = applyTo.find(e => e.isBackgroundProxy);
                if (proxy) {
                    coverRebuildBackgroundSvg(coverBuilderState.photoHref || proxy.imagePath || '', proxy, 'updateField:stroke');
                }
            } else if (field === 'strokeWidth') {
                const w = parseFloat(value);
                el.strokeWidth = Number.isFinite(w) ? Math.max(0, w) : el.strokeWidth;
            } else if (field === 'width') {
                if (el.isBackgroundProxy) {
                    coverRebuildBackgroundSvg(coverBuilderState.photoHref || el.imagePath || '', el, 'updateField:width-pre');
                }
                const newW = Math.max(1, parseFloat(value) || 0);
                const forceFree = el.type === 'text';
                if (coverAspectLocked && !forceFree) {
                    const scale = newW / (el.baseWidth || newW || 1);
                    applyScaleToElement(el, scale);
                } else {
                    el.width = newW;
                    el.scale = newW / (el.baseWidth || newW || 1);
                }
                if (el.isBackgroundProxy) {
                    coverRebuildBackgroundSvg(coverBuilderState.photoHref || el.imagePath || '', el, 'updateField:width-post');
                }
            } else if (field === 'height') {
                const newH = Math.max(1, parseFloat(value) || 0);
                const forceFree = el.type === 'text';
                if (coverAspectLocked && !forceFree) {
                    const scale = newH / (el.baseHeight || newH || 1);
                    applyScaleToElement(el, scale);
                } else {
                    el.height = newH;
                    el.scale = newH / (el.baseHeight || newH || 1);
                }
            } else if (field === 'scale') {
                const s = Math.max(0.01, parseFloat(value) || 1);
                applyScaleToElement(el, s);
            } else {
                el[field] = parseFloat(value) || 0;
            }
        });
        // If any background proxy was edited, push changes to background photo and ensure base dims are sane
        const proxy = applyTo.find(e => e.isBackgroundProxy);
        if (proxy) {
            if (!Number.isFinite(proxy.baseWidth) || proxy.baseWidth <= 0) proxy.baseWidth = proxy.width || coverBuilderState.photoFrame?.width || 400;
            if (!Number.isFinite(proxy.baseHeight) || proxy.baseHeight <= 0) proxy.baseHeight = proxy.height || coverBuilderState.photoFrame?.height || 300;
            coverRebuildBackgroundSvg(coverBuilderState.photoHref || proxy.imagePath || '', proxy, 'updateField:proxy-edit');
        }
        if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
        pushCoverHistory();
    }

    function updateCoverElementFont(subField, value) {
        const ids = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds : (coverBuilderState.selectedId ? [coverBuilderState.selectedId] : []);
        if (!ids.length) return;
        let normalizedVal = value;
        if (subField === 'family' && value) {
            ensureFallbackFontsFromFamilies([value]);
            updateFontWeightOptionsForFamily(value, document.getElementById('coverInputFontWeight')?.value || '400');
        }
        if (subField === 'weight') {
            normalizedVal = normalizeFontWeightValue(value);
        }
        pushCoverHistory();
        const applyTo = coverBuilderState.elements.filter(e => ids.includes(e.id) && !e.locked);
        if (!applyTo.length) {
            alert('This element is locked. Unlock it to make changes.');
            return;
        }
        applyTo.forEach(el => {
            el.font = el.font || {};
            if (subField === 'size') {
                el.font[subField] = parseFloat(normalizedVal) || 0;
            } else {
                el.font[subField] = normalizedVal || '';
            }
        });
        if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
        pushCoverHistory();
    }

    function updateFontWeightOptionsForFamily(family, currentWeight) {
        const weightSel = document.getElementById('coverInputFontWeight');
        if (!weightSel) return;
        const fam = normalizeFontFamilyName(family || '').toLowerCase();
        const normalizedCurrent = normalizeFontWeightValue(currentWeight || '400');

        // Catalog of supported weights per allowed family; keep values numeric for CSS
        const catalog = {
            'open sans': ['300', '400', '500', '600', '700', '800'],
            'arial': ['400', '700'],
            'helvetica': ['400', '700'],
            'times new roman': ['400', '700'],
            'georgia': ['400', '700'],
            'garamond': ['400', '700'],
            'courier new': ['400', '700'],
            'verdana': ['400', '700']
        };

        const weights = catalog[fam] || ['400', '600', '700'];
        const unique = Array.from(new Set(weights));
        weightSel.innerHTML = unique.map(w => `<option value="${w}">${fontWeightLabel(w)}</option>`).join('');

        // Pick the closest available weight; default to 400
        const desired = unique.includes(normalizedCurrent) ? normalizedCurrent : (unique.includes('400') ? '400' : unique[0]);
        weightSel.value = desired;
    }

    const tintedSvgCache = new Map();

    function maybeTintSvgImage(el, color, opacity) {
        if (!el || !el.imagePath || !el.imagePath.toLowerCase().endsWith('.svg')) return;
        const key = `${el.imagePath}__${color}__${opacity}`;
        if (tintedSvgCache.has(key)) {
            const cached = tintedSvgCache.get(key);
            if (cached && cached !== el.tintedImagePath) {
                el.tintedImagePath = cached;
                if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
            }
            return;
        }
        // async fetch and tint
        fetch(el.imagePath, {
            credentials: 'same-origin'
        }).then(resp => resp.text()).then(txt => {
            // Replace fills and class fills with chosen color
            let patched = txt;
            const hex = (color || '').trim();
            if (hex) {
                patched = patched.replace(/fill\s*:\s*#[0-9a-fA-F]{3,8}/g, `fill:${hex}`);
                patched = patched.replace(/fill\s*=\s*"#[0-9a-fA-F]{3,8}"/g, `fill="${hex}"`);
                patched = patched.replace(/fill\s*=\s*'#[0-9a-fA-F]{3,8}'/g, `fill='${hex}'`);
                // For paths lacking fill, inject via style on path elements
                patched = patched.replace(/<path([^>]*?)(?=>)/g, (m, attrs) => {
                    if (/fill\s*=/.test(attrs)) return `<path${attrs}`;
                    const styleMatch = attrs.match(/style\s*=\s*"([^"]*)"/);
                    if (styleMatch) {
                        const newStyle = `${styleMatch[1]};fill:${hex};`;
                        return `<path${attrs.replace(styleMatch[0], `style="${newStyle}"`)}>`;
                    }
                    return `<path${attrs} style="fill:${hex};">`;
                });
            }
            // Apply opacity if provided
            if (opacity !== undefined) {
                const op = Number(opacity);
                if (Number.isFinite(op)) {
                    patched = patched.replace(/fill-opacity\s*:\s*[0-9.]+/g, `fill-opacity:${op}`);
                    patched = patched.replace(/fill-opacity\s*=\s*"[0-9.]+"/g, `fill-opacity="${op}"`);
                    patched = patched.replace(/fill-opacity\s*=\s*'[0-9.]+'/g, `fill-opacity='${op}'`);
                }
            }
            const blob = new Blob([patched], {
                type: 'image/svg+xml'
            });
            const url = URL.createObjectURL(blob);
            tintedSvgCache.set(key, url);
            el.tintedImagePath = url;
            if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
        }).catch(() => {
            tintedSvgCache.set(key, el.imagePath);
        });
    }

    async function seedElementsFromSvg(svgDoc, viewW, viewH) {
        if (!svgDoc) return;
        console.log('cover seed start', {
            viewW,
            viewH,
            lineCount: svgDoc.querySelectorAll('line').length,
            path: coverTemplateSource || 'unknown'
        });
        const existingIds = new Set();
        const autoCounters = {
            group: 1,
            text: 1,
            image: 1,
            shape: 1,
            clip: 1
        };
        const ensureId = (typeHint, rawId) => {
            let base = (rawId || '').trim();
            if (!base) {
                base = `${typeHint || 'element'}_${autoCounters[typeHint] || 1}`;
                autoCounters[typeHint] = (autoCounters[typeHint] || 1) + 1;
            }
            let finalId = base;
            let bump = 1;
            while (existingIds.has(finalId.toLowerCase())) {
                finalId = `${base}_${bump++}`;
            }
            return finalId;
        };
        const nodeVisible = (node) => {
            const disp = (node.getAttribute('display') || '').toLowerCase();
            const vis = (node.getAttribute('visibility') || '').toLowerCase();
            const hidden = node.getAttribute('data-hidden');
            const op = parseFloat(node.getAttribute('opacity'));
            if (hidden === '1') return false;
            if (disp === 'none' || vis === 'hidden') return false;
            if (Number.isFinite(op) && op === 0) return false;
            return true;
        };
        const findParentId = (node) => {
            let p = node ? node.parentNode : null;
            while (p && p.nodeType === 1) {
                const pid = p.getAttribute && p.getAttribute('id');
                if (pid) return pid.toLowerCase();
                p = p.parentNode;
            }
            return null;
        };
        const normalizeIdForPrefix = (id) => {
            if (!id) return '';
            // Illustrator often encodes hyphen as _x002d_; normalize so type detection works for element-*, photo-*, etc.
            return id.toLowerCase().replace(/_x002d_/g, '-');
        };
        const idPrefixType = (id) => {
            if (!id) return null;
            const low = normalizeIdForPrefix(id);
            if (low.startsWith('group_') || low.startsWith('group-')) return 'group';
            if (low.startsWith('text_') || low.startsWith('text-')) return 'text';
            if (low.startsWith('photo_') || low.startsWith('photo-') || low.startsWith('image_') || low.startsWith('image-')) return 'image';
            if (low.startsWith('clip_') || low.startsWith('clip-')) return 'clip';
            if (low.startsWith('element_') || low.startsWith('element-')) return 'shape';
            return null;
        };
        const tagType = (tag) => {
            const t = (tag || '').toLowerCase();
            if (t === 'g') return 'group';
            if (t === 'text') return 'text';
            if (t === 'image') return 'image';
            if (t === 'clippath') return 'clip';
            if (['rect', 'ellipse', 'polygon', 'path', 'line'].includes(t)) return 'shape';
            return null;
        };
        // Minimal CSS parser for class styles in <style> blocks
        const styleMap = (() => {
            const map = {};
            const styles = Array.from(svgDoc.querySelectorAll('style'));
            const parseBlock = (txt) => {
                const re = /\.([a-zA-Z0-9_-]+)\s*\{([^}]+)\}/g;
                let m;
                while ((m = re.exec(txt)) !== null) {
                    const cls = m[1];
                    const body = m[2];
                    const props = {};
                    body.split(';').forEach(p => {
                        const [k, v] = p.split(':').map(s => s && s.trim());
                        if (!k || !v) return;
                        const key = k.toLowerCase();
                        if (key === 'fill') props.fill = v;
                        if (key === 'opacity') props.opacity = parseFloat(v);
                        if (key === 'fill-opacity') props.fillOpacity = parseFloat(v);
                        if (key === 'stroke') props.stroke = v;
                        if (key === 'stroke-width') props.strokeWidth = parseFloat(v);
                        if (key === 'stroke-miterlimit') props.strokeMiterlimit = parseFloat(v);
                        if (key === 'font-size') props.fontSize = parseFloat(v);
                        if (key === 'font-family') props.fontFamily = v.replace(/['"]/g, '');
                        if (key === 'font-style') props.fontStyle = v;
                        if (key === 'font-weight') props.fontWeight = v;
                    });
                    map[cls] = props;
                }
            };
            styles.forEach(s => parseBlock(s.textContent || ''));
            return map;
        })();
        const classStyle = (node) => {
            const cls = (node.getAttribute('class') || '').split(/\s+/).filter(Boolean);
            return cls.reduce((acc, c) => Object.assign(acc, styleMap[c] || {}), {});
        };
        const inlineStyle = (node) => {
            const styleTxt = (node && node.getAttribute('style')) || '';
            if (!styleTxt) return {};
            const out = {};
            styleTxt.split(';').forEach(p => {
                const [k, v] = p.split(':').map(s => s && s.trim());
                if (!k || !v) return;
                const key = k.toLowerCase();
                if (key === 'fill') out.fill = v;
                if (key === 'fill-opacity') out.fillOpacity = parseFloat(v);
                if (key === 'opacity') out.opacity = parseFloat(v);
                if (key === 'stroke') out.stroke = v;
                if (key === 'stroke-width') out.strokeWidth = parseFloat(v);
                if (key === 'font-size') out.fontSize = parseFloat(v);
                if (key === 'font-family') out.fontFamily = v.replace(/['"]/g, '');
                if (key === 'font-style') out.fontStyle = v;
                if (key === 'font-weight') out.fontWeight = v;
            });
            return out;
        };
        const mergedStyle = (node) => Object.assign({}, classStyle(node), inlineStyle(node));
        const pickText = (id, fallbackId) => svgDoc.getElementById(id) || (fallbackId ? svgDoc.getElementById(fallbackId) : null);
        const allTexts = Array.from(svgDoc.querySelectorAll('text'));
        const toNum = (v, def = 0) => {
            const n = parseFloat(v);
            return Number.isFinite(n) ? n : def;
        };
        const getOpacity = (node, cls, fallback = 1) => {
            const opAttr = toNum(node.getAttribute('opacity'), NaN);
            const fillOpAttr = toNum(node.getAttribute('fill-opacity'), NaN);
            const clsOp = Number.isFinite(cls.opacity) ? cls.opacity : NaN;
            const clsFillOp = Number.isFinite(cls.fillOpacity) ? cls.fillOpacity : NaN;
            const val = [opAttr, fillOpAttr, clsOp, clsFillOp].find(v => Number.isFinite(v));
            return Number.isFinite(val) ? val : fallback;
        };
        const parseTransformOffset = (node) => {
            const t = (node.getAttribute('transform') || '').trim();
            if (!t) return {
                tx: 0,
                ty: 0,
                a: 1,
                b: 0,
                c: 0,
                d: 1,
                e: 0,
                f: 0
            };
            // matrix(a b c d e f)
            const m = t.match(/matrix\s*\(\s*([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s*\)/);
            if (m) {
                const a = parseFloat(m[1]) || 1;
                const b = parseFloat(m[2]) || 0;
                const c = parseFloat(m[3]) || 0;
                const d = parseFloat(m[4]) || 1;
                const e = parseFloat(m[5]) || 0;
                const f = parseFloat(m[6]) || 0;
                const tx = e;
                const ty = f;
                return {
                    tx,
                    ty,
                    a,
                    b,
                    c,
                    d,
                    e,
                    f
                };
            }
            const tr = t.match(/translate\s*\(\s*([\d.+-eE]+)(?:[\s,]+([\d.+-eE]+))?\s*\)/);
            if (tr) {
                const tx = parseFloat(tr[1]) || 0;
                const ty = parseFloat(tr[2]) || 0;
                return {
                    tx,
                    ty,
                    a: 1,
                    b: 0,
                    c: 0,
                    d: 1,
                    e: tx,
                    f: ty
                };
            }
            return {
                tx: 0,
                ty: 0,
                a: 1,
                b: 0,
                c: 0,
                d: 1,
                e: 0,
                f: 0
            };
        };
        const applyMatrix = (mat, x, y) => {
            const a = Number(mat?.a) || 1;
            const b = Number(mat?.b) || 0;
            const c = Number(mat?.c) || 0;
            const d = Number(mat?.d) || 1;
            const e = Number(mat?.e) || 0;
            const f = Number(mat?.f) || 0;
            return {
                x: (a * x) + (c * y) + e,
                y: (b * x) + (d * y) + f
            };
        };

        const multiplyMatrix = (m1, m2) => {
            const a1 = m1.a,
                b1 = m1.b,
                c1 = m1.c,
                d1 = m1.d,
                e1 = m1.e,
                f1 = m1.f;
            const a2 = m2.a,
                b2 = m2.b,
                c2 = m2.c,
                d2 = m2.d,
                e2 = m2.e,
                f2 = m2.f;
            return {
                a: a1 * a2 + c1 * b2,
                b: b1 * a2 + d1 * b2,
                c: a1 * c2 + c1 * d2,
                d: b1 * c2 + d1 * d2,
                e: a1 * e2 + c1 * f2 + e1,
                f: b1 * e2 + d1 * f2 + f1
            };
        };

        const getCumulativeTransform = (node) => {
            let mat = {
                a: 1,
                b: 0,
                c: 0,
                d: 1,
                e: 0,
                f: 0
            };
            let cur = node;
            while (cur && cur !== svgDoc) {
                const m = parseTransformOffset(cur);
                mat = multiplyMatrix(mat, m);
                cur = cur.parentNode;
            }
            return mat;
        };

        const applyMatrixToRect = (mat, x, y, w, h) => {
            const pts = [
                applyMatrix(mat, x, y),
                applyMatrix(mat, x + w, y),
                applyMatrix(mat, x, y + h),
                applyMatrix(mat, x + w, y + h)
            ];
            const xs = pts.map(p => p.x);
            const ys = pts.map(p => p.y);
            const minX = Math.min(...xs);
            const maxX = Math.max(...xs);
            const minY = Math.min(...ys);
            const maxY = Math.max(...ys);
            return {
                x: minX,
                y: minY,
                width: maxX - minX,
                height: maxY - minY
            };
        };
        const seededTextNodes = new WeakSet();

        const findTextNodeByIdOrLabel = (id, label) => {
            const byId = pickText(id);
            if (byId) return byId;
            const target = (label || id || '').trim().toLowerCase();
            return allTexts.find(t => (t.textContent || '').trim().toLowerCase() === target) || null;
        };

        const elems = [];
        let zCounter = 0;

        // We add groups in DOM order during traversal to preserve stacking
        const addText = (id, label, fillDefault, sizeDefault) => {
            const node = findTextNodeByIdOrLabel(id, label);
            if (!node) return;
            // If the text node already has an id, let generic traversal handle it to avoid duplicates
            if (node.hasAttribute('id')) return;
            const nodeId = ensureId('text', id);
            const transform = getCumulativeTransform(node);
            const {
                tx,
                ty
            } = transform;
            const clsInline = inlineStyle(node);
            const clsClass = classStyle(node);
            const cls = Object.assign({}, clsClass, clsInline);
            const fsAttr = toNum(node.getAttribute('font-size'), NaN);
            const fsInline = Number.isFinite(cls.fontSize) ? cls.fontSize : NaN;
            const fsClass = Number.isFinite(clsClass.fontSize) ? clsClass.fontSize : NaN;
            let fs = Number.isFinite(fsAttr) ? fsAttr : (Number.isFinite(fsClass) ? fsClass : sizeDefault);
            const hasAttrX = node.hasAttribute('x');
            const hasAttrY = node.hasAttribute('y');
            let x = (hasAttrX ? toNum(node.getAttribute('x'), 180) : 180);
            let y = (hasAttrY ? toNum(node.getAttribute('y'), 180) : 180);
            const fill = clsInline.fill || node.getAttribute('fill') || clsClass.fill || fillDefault;
            // Use bbox when available to position by top-left of text box
            try {
                const bb = node.getBBox();
                if (bb) {
                    // getBBox excludes parent transforms; add tx/ty when falling back to bbox
                    if (!hasAttrX) x = bb.x;
                    if (!hasAttrY) y = bb.y;
                    if (!Number.isFinite(fsAttr) && !Number.isFinite(fsClass) && bb.height) {
                        fs = Math.max(fs, Math.round(bb.height));
                    }
                }
            } catch (_e) {}
            // Apply full cumulative transform to anchor and adjust width/height if bbox provided
            const mapped = applyMatrix(transform, x, y);
            x = mapped.x;
            y = mapped.y;
            // Do not nudge text; keep SVG-native positioning so it aligns with lines/shapes
            const text = (node.textContent || '').trim();
            const familyAttr = normalizeFontFamilyName(node.getAttribute('font-family'));
            if (familyAttr) {
                addFontFamilyCandidate(familyAttr);
            }
            const textEl = {
                id: nodeId.toLowerCase(),
                displayId: label || id,
                type: 'text',
                parentId: findParentId(node),
                x,
                y,
                width: viewW * 0.8,
                height: fs * 1.2,
                color: fill,
                opacity: getOpacity(node, cls, 1),
                font: {
                    size: fs,
                    weight: cls.fontWeight || 'normal',
                    style: cls.fontStyle || 'normal',
                    family: familyAttr || normalizeFontFamilyName(cls.fontFamily) || ''
                },
                text,
                colorFromStyle: Boolean(clsInline.fill || clsClass.fill),
                z: zCounter++
            };
            ensureCoverElementBases(textEl);
            elems.push(textEl);
            existingIds.add(textEl.id);
            seededTextNodes.add(node);
        };
        // Use empty default fills so dialog accent recoloring can apply when no explicit fill is present
        addText('Title', 'Title', '', 36);
        addText('Subtitle', 'Subtitle', '', 24);
        addText('Date', 'Date', '', 18);
        addText('Byline', 'Byline', '', 18);

        // Skip auto-seeding the photo image; background renders it from SVG
        let backgroundPhotoFrame = null;
        let backgroundPhotoId = null;
        const photoNode = svgDoc.getElementById('photo_1') || svgDoc.getElementById('photo_x5F_1') || svgDoc.getElementById('photo-1');
        if (photoNode) {
            try {
                const bb = photoNode.getBBox();
                backgroundPhotoFrame = {
                    x: bb.x,
                    y: bb.y,
                    width: bb.width,
                    height: bb.height,
                    parentId: findParentId(photoNode),
                    originalTransform: photoNode.getAttribute('transform') || ''
                };
                backgroundPhotoId = photoNode.getAttribute('id') || null;
                // Capture intrinsic dimensions if present
                backgroundPhotoFrame.intrinsicWidth = parseFloat(photoNode.getAttribute('width')) || bb.width || null;
                backgroundPhotoFrame.intrinsicHeight = parseFloat(photoNode.getAttribute('height')) || bb.height || null;
                const hrefRaw = photoNode.getAttribute('href') || photoNode.getAttribute('xlink:href') || '';
                if (hrefRaw) {
                    coverBuilderState.photoHref = hrefRaw;
                }
            } catch (_e) {}
        }

        // Named shapes
        const pointsBBox = (pts) => {
            const pairs = pts.trim().split(/\s+/).map(p => p.split(/[,\s]/).filter(Boolean).map(Number)).filter(a => a.length === 2 && a.every(n => Number.isFinite(n)));
            if (!pairs.length) return null;
            const xs = pairs.map(p => p[0]);
            const ys = pairs.map(p => p[1]);
            const minX = Math.min(...xs);
            const maxX = Math.max(...xs);
            const minY = Math.min(...ys);
            const maxY = Math.max(...ys);
            return {
                x: minX,
                y: minY,
                width: maxX - minX,
                height: maxY - minY
            };
        };

        const parsePolygonPoints = (pts) => {
            const pairs = pts.trim().split(/\s+/).map(p => p.split(/[\s,]/).filter(Boolean).map(Number)).filter(a => a.length === 2 && a.every(n => Number.isFinite(n)));
            return pairs.map(p => ({
                x: p[0],
                y: p[1]
            }));
        };

        const pushShape = (id, fallback) => {
            const node = svgDoc.getElementById(id) || (fallback ? svgDoc.getElementById(fallback) : null);
            if (!node) return;
            const nodeId = ensureId('shape', id); // This line is unchanged
            const {
                tx,
                ty
            } = parseTransformOffset(node);
            let x = toNum(node.getAttribute('x'), 0) + tx;
            let y = toNum(node.getAttribute('y'), 0) + ty;
            let w = toNum(node.getAttribute('width'), 100);
            let h = toNum(node.getAttribute('height'), 100);
            const tag = (node.tagName || '').toLowerCase();
            let points = null;
            let pathData = '';
            let shapeOffsetX = 0;
            let shapeOffsetY = 0;
            let shapeViewW = w;
            let shapeViewH = h;
            if (tag === 'polygon' && node.getAttribute('points')) {
                const bb = pointsBBox(node.getAttribute('points'));
                if (bb) {
                    x = bb.x + tx;
                    y = bb.y + ty;
                    w = bb.width;
                    h = bb.height;
                }
                points = parsePolygonPoints(node.getAttribute('points'));
            }
            if (tag === 'path') {
                pathData = node.getAttribute('d') || '';
                // best-effort bbox for path
                try {
                    const bb = node.getBBox();
                    if (bb) {
                        x = bb.x + tx;
                        y = bb.y + ty;
                        w = bb.width;
                        h = bb.height;
                        // Capture offsets so rendering can normalize path origin
                        shapeOffsetX = bb.x;
                        shapeOffsetY = bb.y;
                        shapeViewW = bb.width;
                        shapeViewH = bb.height;
                        if (window?.HOA_CONFIG?.debug) {
                            console.debug('cover path seed bbox', {
                                id,
                                rawId: node.getAttribute('id'),
                                bbx: bb.x,
                                bby: bb.y,
                                bbw: bb.width,
                                bbh: bb.height,
                                tx,
                                ty
                            });
                        }
                    }
                } catch (_e) {}
            }
            // If still missing dimensions, try getBBox
            if (!w || !h) {
                try {
                    const bb = node.getBBox();
                    if (bb) {
                        x = bb.x + tx;
                        y = bb.y + ty;
                        w = bb.width;
                        h = bb.height;
                        if (tag === 'path') {
                            shapeOffsetX = shapeOffsetX ?? bb.x;
                            shapeOffsetY = shapeOffsetY ?? bb.y;
                            shapeViewW = shapeViewW ?? bb.width;
                            shapeViewH = shapeViewH ?? bb.height;
                            if (window?.HOA_CONFIG?.debug) {
                                console.debug('cover path seed bbox (fallback)', {
                                    id,
                                    rawId: node.getAttribute('id'),
                                    bbx: bb.x,
                                    bby: bb.y,
                                    bbw: bb.width,
                                    bbh: bb.height,
                                    tx,
                                    ty
                                });
                            }
                        }
                    }
                } catch (_e) {}
            }
            const clsInline = inlineStyle(node);
            const clsClass = classStyle(node);
            const cls = Object.assign({}, clsClass, clsInline);
            const fill = clsInline.fill || node.getAttribute('fill') || clsClass.fill || '#cccccc';
            let stroke = clsInline.stroke || node.getAttribute('stroke') || clsClass.stroke || 'none';
            if (stroke === 'transparent') stroke = 'none';
            let strokeWidth = Number.isFinite(clsInline.strokeWidth) ? clsInline.strokeWidth : toNum(node.getAttribute('stroke-width'), clsClass.strokeWidth ?? NaN);
            if (!Number.isFinite(strokeWidth)) {
                strokeWidth = (stroke === 'none' || stroke === 'transparent') ? 0 : 1;
            }
            if (stroke === 'none' || stroke === 'transparent') {
                strokeWidth = 0;
            }
            const opacity = getOpacity(node, cls, 1);
            const shapeEl = {
                id: nodeId.toLowerCase(),
                displayId: id,
                type: 'shape',
                shape: points ? 'polygon' : (tag === 'ellipse' ? 'ellipse' : (tag === 'path' ? 'path' : (tag === 'line' ? 'line' : 'rect'))),
                parentId: findParentId(node),
                points: points || undefined,
                pathData: pathData || undefined,
                x,
                y,
                width: w,
                height: h,
                pathOffsetX: typeof shapeOffsetX === 'number' ? shapeOffsetX : 0,
                pathOffsetY: typeof shapeOffsetY === 'number' ? shapeOffsetY : 0,
                pathViewW: typeof shapeViewW === 'number' ? shapeViewW : w,
                pathViewH: typeof shapeViewH === 'number' ? shapeViewH : h,
                color: fill,
                stroke,
                strokeWidth,
                opacity: opacity,
                colorFromStyle: Boolean(clsInline.fill || clsClass.fill),
                strokeFromStyle: Boolean(clsInline.stroke || clsClass.stroke || Number.isFinite(clsInline.strokeWidth) || Number.isFinite(clsClass.strokeWidth)),
                z: zCounter++
            };
            if (tag === 'line') {
                shapeEl.x1 = toNum(node.getAttribute('x1'), x);
                shapeEl.y1 = toNum(node.getAttribute('y1'), y);
                shapeEl.x2 = toNum(node.getAttribute('x2'), x + w);
                shapeEl.y2 = toNum(node.getAttribute('y2'), y + h);
                // Recompute width/height from endpoints to preserve horizontal/vertical intent
                shapeEl.width = Math.abs(shapeEl.x2 - shapeEl.x1) || w || 1;
                shapeEl.height = Math.abs(shapeEl.y2 - shapeEl.y1) || h || 1;
                console.log('cover seed line', {
                    id: shapeEl.id,
                    rawId: node.getAttribute('id'),
                    cls: node.getAttribute('class') || '',
                    stroke: stroke,
                    strokeWidth: strokeWidth,
                    inlineStroke: clsInline.stroke,
                    inlineStrokeWidth: clsInline.strokeWidth,
                    clsStroke: cls.stroke,
                    clsStrokeWidth: cls.strokeWidth,
                    x1: shapeEl.x1,
                    y1: shapeEl.y1,
                    x2: shapeEl.x2,
                    y2: shapeEl.y2,
                    width: shapeEl.width,
                    height: shapeEl.height
                });
            }
            if (window?.HOA_CONFIG?.debug && shapeEl.shape === 'path') {
                console.debug('cover path seed final', {
                    id: shapeEl.id,
                    displayId: shapeEl.displayId,
                    x: shapeEl.x,
                    y: shapeEl.y,
                    width: shapeEl.width,
                    height: shapeEl.height,
                    pathOffsetX: shapeEl.pathOffsetX,
                    pathOffsetY: shapeEl.pathOffsetY,
                    pathViewW: shapeEl.pathViewW,
                    pathViewH: shapeEl.pathViewH,
                    baseWidth: shapeEl.baseWidth,
                    baseHeight: shapeEl.baseHeight
                });
            }
            ensureCoverElementBases(shapeEl);
            elems.push(shapeEl);
            existingIds.add(shapeEl.id);
        };
        // Rely on generic traversal for named shapes to preserve DOM order

        // Generic traversal to capture remaining nodes (including groups) with hierarchy
        const decodeId = (id) => {
            if (!id) return '';
            let s = id;
            s = s.replace(/_x5f_/gi, '_'); // underscore
            s = s.replace(/_x002d_/gi, '-'); // dash
            s = s.replace(/_x3c_/gi, ''); // strip encoded '<'
            s = s.replace(/_x3e_/gi, ''); // strip encoded '>'
            s = s.replace(/^_+|_+$/g, ''); // trim leading/trailing underscores
            return s;
        };
        const deriveDisplayId = (rawId, resolvedType) => {
            if (!rawId) return rawId;
            const decoded = decodeId(rawId);
            const m = decoded.match(/^element_(?:x5f_)?(.+)/i);
            if (m && m[1]) return m[1];
            return decoded;
        };

        const addGenericNode = (node, parentId = null) => {
            if (!node || node.nodeType !== 1) return;
            if (seededTextNodes.has(node)) return; // already added via seeding
            const tag = (node.tagName || '').toLowerCase();
            const traverseKids = () => Array.from(node.children || []).forEach(child => addGenericNode(child, parentId));
            // Skip non-rendering containers; only descend
            if (['defs', 'metadata', 'style', 'title', 'desc'].includes(tag)) return traverseKids();
            // Skip masks/patterns/clipPath as elements; descend to allow contained shapes to surface
            if (['mask', 'pattern', 'clippath'].includes(tag)) return traverseKids();
            // Skip <use> entirely (avoid duplicates); we can inline later if needed
            if (tag === 'use') return;

            let rawId = node.getAttribute('id') || '';
            // If a text node lacks id, derive one from its content to preserve ordering without duplication
            if (!rawId && tag === 'text') {
                if (seededTextNodes.has(node)) return traverseKids();
                const txt = (node.textContent || '').trim() || 'text';
                rawId = txt.toLowerCase().replace(/[^a-z0-9]+/g, '_');
                // If this derived id already exists (e.g., Title/Date/Byline placeholders), skip to avoid dup
                if (existingIds.has(rawId)) return traverseKids();
            }
            // Only surface elements that carry an id; unnamed non-text nodes create noise
            if (!rawId) return traverseKids();
            const typeFromTag = tagType(tag);
            const typeFromPrefix = idPrefixType(rawId);
            let resolvedType = typeFromTag || typeFromPrefix;

            // Fallback: only treat unknown ids as shapes if the tag is shape-like or carries geometry
            if (!resolvedType && rawId) {
                const hasGeomAttrs = node.hasAttribute('d') || node.hasAttribute('points') || node.hasAttribute('x') || node.hasAttribute('y') || node.hasAttribute('width') || node.hasAttribute('height');
                const shapeLikeTag = ['rect', 'ellipse', 'polygon', 'path', 'circle', 'line', 'polyline'].includes(tag);
                if (shapeLikeTag || hasGeomAttrs) {
                    resolvedType = 'shape';
                }
            }

            if (!resolvedType) {
                // Non-rendering/container node (e.g., switch); still walk its children
                return traverseKids();
            }

            // Only create elements for drawable tags or groups; otherwise just walk children
            const drawableTags = ['polygon', 'path', 'rect', 'ellipse', 'line', 'polyline', 'image', 'text'];
            const isGroup = tag === 'g';
            const isDrawable = drawableTags.includes(tag);
            if (!(isGroup || isDrawable || resolvedType === 'clip')) {
                return traverseKids();
            }
            const nodeId = ensureId(resolvedType, rawId);
            const nodeIdLower = nodeId.toLowerCase();
            if (!existingIds.has(nodeIdLower)) {
                const vis = nodeVisible(node);
                const clipPathAttr = node.getAttribute('clip-path') || '';
                let clipPathId = null;
                let clipPathDef = null;
                if (clipPathAttr) {
                    const m = clipPathAttr.match(/#([^\)]+)/);
                    if (m && m[1]) {
                        clipPathId = m[1];
                        const clipNode = svgDoc.getElementById(clipPathId);
                        if (clipNode) {
                            clipPathDef = clipNode.outerHTML;
                        }
                    }
                }

                const baseEl = {
                    id: nodeIdLower,
                    displayId: deriveDisplayId(rawId, resolvedType) || rawId || nodeId,
                    type: resolvedType,
                    parentId: parentId || findParentId(node),
                    visible: vis,
                    z: zCounter++,
                    clipPath: clipPathAttr || '',
                    clipPathId,
                    clipPathDef
                };
                if (resolvedType === 'group') {
                    elems.push(baseEl);
                    existingIds.add(baseEl.id);
                } else if (resolvedType === 'text') {
                    // Fallback text: bbox-based sizing
                    const transform = getCumulativeTransform(node);
                    const {
                        tx,
                        ty
                    } = transform;
                    let x = toNum(node.getAttribute('x'), 0);
                    let y = toNum(node.getAttribute('y'), 0);
                    let w = viewW * 0.8;
                    let h = 24;
                    const clsInline = inlineStyle(node);
                    const clsClass = classStyle(node);
                    const cls = Object.assign({}, clsClass, clsInline);
                    let fs = toNum(node.getAttribute('font-size'), Number.isFinite(cls.fontSize) ? cls.fontSize : 24);
                    try {
                        const bb = node.getBBox();
                        if (bb) {
                            x = bb.x;
                            y = bb.y;
                            w = bb.width || w;
                            h = bb.height || h;
                            fs = Math.max(fs, bb.height || fs);
                        }
                    } catch (_e) {}
                    // Apply cumulative transform to anchor (and indirectly to bbox)
                    const mapped = applyMatrix(transform, x, y);
                    x = mapped.x;
                    y = mapped.y;
                    const fill = clsInline.fill || node.getAttribute('fill') || clsClass.fill || '#000000';
                    const text = (node.textContent || '').trim();
                    const fam = normalizeFontFamilyName(node.getAttribute('font-family')) || normalizeFontFamilyName(cls.fontFamily) || '';
                    const textEl = Object.assign(baseEl, {
                        x,
                        y,
                        width: w,
                        height: h || fs * 1.2,
                        color: fill,
                        opacity: getOpacity(node, cls, 1),
                        font: {
                            size: fs,
                            weight: cls.fontWeight || 'normal',
                            style: cls.fontStyle || 'normal',
                            family: fam
                        },
                        text,
                        colorFromStyle: Boolean(clsInline.fill || clsClass.fill)
                    });
                    ensureCoverElementBases(textEl);
                    elems.push(textEl);
                    existingIds.add(textEl.id);
                } else if (resolvedType === 'image') {
                    const {
                        tx,
                        ty
                    } = parseTransformOffset(node);
                    let x = toNum(node.getAttribute('x'), 0) + tx;
                    let y = toNum(node.getAttribute('y'), 0) + ty;
                    let w = toNum(node.getAttribute('width'), 100);
                    let h = toNum(node.getAttribute('height'), 100);
                    try {
                        const bb = node.getBBox();
                        if (bb) {
                            if (!w) w = bb.width;
                            if (!h) h = bb.height;
                            if (!x) x = bb.x + tx;
                            if (!y) y = bb.y + ty;
                        }
                    } catch (_e) {}
                    const cls = mergedStyle(node);
                    const href = node.getAttribute('href') || node.getAttribute('xlink:href') || '';
                    const imgEl = Object.assign(baseEl, {
                        type: 'image',
                        x,
                        y,
                        width: w,
                        height: h,
                        opacity: getOpacity(node, cls, 1),
                        imagePath: href || '',
                        baseWidth: w,
                        baseHeight: h,
                        scale: 1
                    });
                    ensureCoverElementBases(imgEl);
                    elems.push(imgEl);
                    existingIds.add(imgEl.id);
                } else if (resolvedType === 'shape' || resolvedType === 'clip') {
                    const {
                        tx,
                        ty
                    } = parseTransformOffset(node);
                    let x = toNum(node.getAttribute('x'), 0) + tx;
                    let y = toNum(node.getAttribute('y'), 0) + ty;
                    let w = toNum(node.getAttribute('width'), 100);
                    let h = toNum(node.getAttribute('height'), 100);
                    let points = null;
                    let pathData = '';
                    if (tag === 'polygon' && node.getAttribute('points')) {
                        const bb = (() => {
                            const pairs = node.getAttribute('points').trim().split(/\s+/).map(p => p.split(/[\s,]/).filter(Boolean).map(Number)).filter(a => a.length === 2 && a.every(n => Number.isFinite(n)));
                            if (!pairs.length) return null;
                            const xs = pairs.map(p => p[0]);
                            const ys = pairs.map(p => p[1]);
                            return {
                                x: Math.min(...xs),
                                y: Math.min(...ys),
                                width: Math.max(...xs) - Math.min(...xs),
                                height: Math.max(...ys) - Math.min(...ys)
                            };
                        })();
                        if (bb) {
                            x = bb.x + tx;
                            y = bb.y + ty;
                            w = bb.width;
                            h = bb.height;
                        }
                        points = node.getAttribute('points').trim().split(/\s+/).map(p => p.split(/[\s,]/).filter(Boolean).map(Number)).filter(a => a.length === 2 && a.every(n => Number.isFinite(n))).map(p => ({
                            x: p[0],
                            y: p[1]
                        }));
                    }
                    if (tag === 'path') {
                        pathData = node.getAttribute('d') || '';
                        try {
                            const bb = node.getBBox();
                            if (bb) {
                                x = bb.x + tx;
                                y = bb.y + ty;
                                w = bb.width;
                                h = bb.height;
                            }
                        } catch (_e) {}
                    }
                    if (tag === 'line') {
                        // Derive dimensions from endpoints; fall back to bbox if needed
                        const x1 = toNum(node.getAttribute('x1'), x);
                        const y1 = toNum(node.getAttribute('y1'), y);
                        const x2 = toNum(node.getAttribute('x2'), x + w);
                        const y2 = toNum(node.getAttribute('y2'), y + h);
                        const minX = Math.min(x1, x2);
                        const minY = Math.min(y1, y2);
                        const lineW = Math.max(1, Math.abs(x2 - x1));
                        const lineH = Math.max(1, Math.abs(y2 - y1));
                        x = minX;
                        y = minY;
                        w = lineW;
                        h = lineH;
                    }
                    if (!w || !h) {
                        try {
                            const bb = node.getBBox();
                            if (bb) {
                                x = bb.x + tx;
                                y = bb.y + ty;
                                w = bb.width;
                                h = bb.height;
                            }
                        } catch (_e) {}
                    }
                    const clsInline = inlineStyle(node);
                    const clsClass = classStyle(node);
                    const cls = Object.assign({}, clsClass, clsInline);
                    const fill = node.getAttribute('fill') || clsInline.fill || clsClass.fill || '#cccccc';
                    let stroke = node.getAttribute('stroke') || clsInline.stroke || clsClass.stroke || 'none';
                    if (stroke === 'transparent') stroke = 'none';
                    let strokeWidth = Number.isFinite(clsInline.strokeWidth) ? clsInline.strokeWidth : toNum(node.getAttribute('stroke-width'), clsClass.strokeWidth ?? NaN);
                    if (!Number.isFinite(strokeWidth)) {
                        strokeWidth = (stroke === 'none' || stroke === 'transparent') ? 0 : 1;
                    }
                    if (stroke === 'none' || stroke === 'transparent') {
                        strokeWidth = 0;
                    }
                    const opacity = getOpacity(node, cls, 1);
                    const shapeType = points ? 'polygon' : (tag === 'ellipse' ? 'ellipse' : (tag === 'path' ? 'path' : (tag === 'line' || tag === 'polyline' ? 'line' : 'rect')));
                    const shapeEl = Object.assign(baseEl, {
                        type: resolvedType === 'clip' ? 'clip' : 'shape',
                        shape: shapeType,
                        points: points || undefined,
                        pathData: pathData || undefined,
                        x,
                        y,
                        width: w,
                        height: h,
                        color: fill,
                        stroke,
                        strokeWidth,
                        opacity: opacity,
                        colorFromStyle: Boolean(clsInline.fill || clsClass.fill),
                        strokeFromStyle: Boolean(clsInline.stroke || clsClass.stroke || Number.isFinite(clsInline.strokeWidth) || Number.isFinite(clsClass.strokeWidth))
                    });
                    if (shapeType === 'line') {
                        shapeEl.x1 = toNum(node.getAttribute('x1'), x);
                        shapeEl.y1 = toNum(node.getAttribute('y1'), y);
                        shapeEl.x2 = toNum(node.getAttribute('x2'), x + w);
                        shapeEl.y2 = toNum(node.getAttribute('y2'), y + h);
                        shapeEl.width = Math.abs(shapeEl.x2 - shapeEl.x1) || shapeEl.width || 1;
                        shapeEl.height = Math.abs(shapeEl.y2 - shapeEl.y1) || shapeEl.height || 1;
                        console.log('cover generic line', {
                            id: shapeEl.id,
                            rawId: rawId,
                            cls: node.getAttribute('class') || '',
                            stroke: stroke,
                            strokeWidth: strokeWidth,
                            inlineStroke: clsInline.stroke,
                            inlineStrokeWidth: clsInline.strokeWidth,
                            clsStroke: cls.stroke,
                            clsStrokeWidth: cls.strokeWidth,
                            x1: shapeEl.x1,
                            y1: shapeEl.y1,
                            x2: shapeEl.x2,
                            y2: shapeEl.y2,
                            width: shapeEl.width,
                            height: shapeEl.height
                        });
                    }
                    ensureCoverElementBases(shapeEl);
                    elems.push(shapeEl);
                    existingIds.add(shapeEl.id);
                }
            }
            // Ensure the parent id we pass is stable (the id we resolved for this node)
            const nextParentId = nodeIdLower;
            // Recurse children
            Array.from(node.children || []).forEach(child => addGenericNode(child, nextParentId));
        };

        const svgRoot = svgDoc.documentElement;
        Array.from(svgRoot.children || []).forEach(child => addGenericNode(child, null));

        coverBuilderState.photoFrame = backgroundPhotoFrame;
        coverBuilderState.photoId = backgroundPhotoId;

        // Drop empty groups that have no children to avoid listing inert containers
        const childrenByParent = new Map();
        elems.forEach(el => {
            const p = (el.parentId || '').toLowerCase();
            if (!p) return;
            if (!childrenByParent.has(p)) childrenByParent.set(p, []);
            childrenByParent.get(p).push(el.id);
        });
        const hasChildren = (id) => (childrenByParent.get(id) || []).length > 0;
        const filtered = elems.filter(el => (el.type || '').toLowerCase() !== 'group' || hasChildren(el.id));
        // Drop duplicate background photo_1 when an explicit photo-* exists
        const images = filtered.filter(el => (el.type || '').toLowerCase() === 'image');
        const hasNamedPhoto = images.some(img => img.displayId && img.displayId !== 'photo_1');
        const protectedIds = (() => {
            try {
                const ids = new Set();
                const findClipId = (imgNode) => {
                    let cur = imgNode;
                    while (cur && cur.nodeType === 1) {
                        const cp = cur.getAttribute && cur.getAttribute('clip-path');
                        if (cp && cp.match(/url\(#.+\)/i)) {
                            return cp.replace(/.*url\(#([^\)]+)\).*/, '$1');
                        }
                        cur = cur.parentNode;
                    }
                    return null;
                };
                const imgNodes = Array.from(svgDoc.querySelectorAll('image'));
                for (const imgNode of imgNodes) {
                    const cid = findClipId(imgNode);
                    if (cid) {
                        ids.add(cid.toLowerCase());
                        if (imgNode.id) ids.add(imgNode.id.toLowerCase());
                        break; // first clipped image treated as background photo
                    }
                }
                return ids;
            } catch (_e) {
                return new Set();
            }
        })();

        const finalFiltered = filtered.filter(el => {
            if ((el.type || '').toLowerCase() !== 'image') return true;
            if (el.displayId === 'photo_1' && hasNamedPhoto) return false;
            const idLower = (el.id || el.displayId || '').toLowerCase();
            if (protectedIds.size && protectedIds.has(idLower)) return false;
            return true;
        });
        // Reassign z based on DOM traversal order to match source stacking
        finalFiltered.forEach((el, idx) => {
            el.z = idx;
        });

        elems.length = 0;
        finalFiltered.forEach(el => elems.push(el));

        if (elems.length) {
            // Debug aid: log imported element ids/types to verify naming and presence
            if (window?.HOA_CONFIG?.debug) {
                try {
                    console.info('Cover import elements', elems.map(el => ({
                        id: el.id,
                        displayId: el.displayId,
                        type: el.type,
                        parentId: el.parentId
                    })));
                } catch (_e) {}
            }
            coverBuilderState.elements = normalizeCoverElements(elems);
            coverBuilderState.selectedIds = [elems[0].id];
            coverBuilderState.selectedId = elems[0].id;
            if (fontCandidates.size) {
                coverBuilderState.fontFamilies = Array.from(fontCandidates);
            }
            await applyCoverTextFromDialog();
            await maybeApplyAccentPaletteToElements();
            pushCoverHistory();
        }
    }

    // Gather font families from the SVG document for dropdown suggestions
    const fontCandidates = new Set();

    function addFontFamilyCandidate(fam) {
        const f = normalizeFontFamilyName((fam || '').trim());
        if (!f) return;
        fontCandidates.add(f.replace(/['"]/g, ''));
    }

    function nudgeCoverZ(delta) {
        const ids = Array.isArray(coverBuilderState.selectedIds) && coverBuilderState.selectedIds.length ? coverBuilderState.selectedIds : (coverBuilderState.selectedId ? [coverBuilderState.selectedId] : []);
        if (!ids.length) return;
        pushCoverHistory();
        const targets = coverBuilderState.elements.filter(e => ids.includes(e.id) && !e.locked);
        if (!targets.length) {
            alert('This element is locked. Unlock it to make changes.');
            return;
        }
        targets.forEach(el => {
            el.z = (el.z || 0) + delta;
        });
        renderCoverElementList();
        if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
        pushCoverHistory();
    }

    function nextElementId(prefix) {
        const existing = (coverBuilderState.elements || []).map(e => e.id || '');
        let maxN = 0;
        existing.forEach(id => {
            const m = id.match(new RegExp('^' + prefix + '_(\\d+)$'));
            if (m) {
                const n = parseInt(m[1], 10);
                if (Number.isFinite(n) && n > maxN) maxN = n;
            }
        });
        return `${prefix}_${maxN + 1}`;
    }

    // Insert a new element at the front of the array so it receives the highest z after normalization
    function insertCoverElementAtTop(newEl, selectId) {
        coverBuilderState.elements = [newEl, ...(coverBuilderState.elements || [])];
        coverBuilderState.selectedIds = [selectId || newEl.id];
        coverBuilderState.selectedId = selectId || newEl.id;
        renderCoverElementList();
        if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
    }

    function addCoverImageElement() {
        const id = nextElementId('image');
        const newEl = {
            id,
            displayId: id,
            type: 'image',
            x: 200,
            y: 200,
            width: 400,
            height: 300,
            opacity: 1,
            z: (coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 0),
            imagePath: '',
            baseWidth: 400,
            baseHeight: 300,
            scale: 1,
            visible: true
        };
        insertCoverElementAtTop(newEl, id);
        openCoverImageBrowser(id);
        pushCoverHistory();
    }

    function ensureUserPhotoElement() {
        const existing = coverBuilderState.elements.find(e => e.id === 'photo_user');
        if (existing) return existing.id;
        let frame = coverBuilderState.photoFrame;
        // Fallback: synthesize a frame from saved photoHref dimensions so local templates remain editable
        if (!frame || !Number.isFinite(frame.width) || !Number.isFinite(frame.height)) {
            if (coverBuilderState.photoHref || coverBuilderState.photoLocalPath) {
                const bg = coverBuilderState.background;
                frame = {
                    x: 0,
                    y: 0,
                    width: bg?.width || 800,
                    height: bg?.height || 1100,
                    intrinsicWidth: bg?.width || 800,
                    intrinsicHeight: bg?.height || 1100,
                    originalTransform: ''
                };
                coverBuilderState.photoFrame = frame;
            }
        }
        if (!frame || !Number.isFinite(frame.width) || !Number.isFinite(frame.height)) {
            alert('This cover template does not define a replaceable photo frame.');
            return null;
        }
        const zTop = coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 0;
        const imgEl = {
            id: 'photo_user',
            displayId: 'photo_1 (background)',
            type: 'image',
            x: frame.x,
            y: frame.y,
            width: frame.width || frame.intrinsicWidth || 400,
            height: frame.height || frame.intrinsicHeight || 300,
            baseWidth: frame.width || frame.intrinsicWidth || 400,
            baseHeight: frame.height || frame.intrinsicHeight || 300,
            opacity: 1,
            z: zTop,
            imagePath: coverBuilderState.photoHref || '',
            scale: 1,
            parentId: frame.parentId || null,
            visible: true,
            isBackgroundProxy: true,
            targetPhotoId: coverBuilderState.photoId || 'photo_x5F_1'
        };
        insertCoverElementAtTop(imgEl, 'photo_user');
        ensureCoverElementBases(imgEl);
        return 'photo_user';
    }

    function changeCoverPhoto() {
        const targetId = ensureUserPhotoElement();
        if (!targetId) return;
        openCoverImageBrowser(targetId);
    }

    function addCoverTextElement(inheritCurrentFont = false) {
        const id = nextElementId('text');
        const fontFam = inheritCurrentFont ? (document.getElementById('coverInputFontFamily')?.value || '') : '';
        const fontWeightVal = inheritCurrentFont ? (document.getElementById('coverInputFontWeight')?.value || '400') : '400';
        const fontStyleVal = inheritCurrentFont ? (document.getElementById('coverInputFontStyle')?.value || 'normal') : 'normal';
        const newEl = {
            id,
            displayId: id,
            type: 'text',
            text: 'New Text',
            x: 160,
            y: 160,
            width: 200,
            height: 40,
            baseWidth: 200,
            baseHeight: 40,
            color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            opacity: 1,
            z: (coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 1),
            font: {
                family: fontFam,
                weight: normalizeFontWeightValue(fontWeightVal),
                style: fontStyleVal,
                size: 24
            },
            visible: true
        };
        if (fontFam) {
            ensureFallbackFontsFromFamilies([fontFam]);
        }
        insertCoverElementAtTop(newEl, id);
        pushCoverHistory();
    }

    function addCoverRectElement() {
        const id = nextElementId('rect');
        const newEl = {
            id,
            displayId: id,
            type: 'shape',
            shape: 'rect',
            x: 140,
            y: 140,
            width: 180,
            height: 120,
            baseWidth: 180,
            baseHeight: 120,
            color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            stroke: 'none',
            strokeWidth: 0,
            opacity: 1,
            visible: true,
            rotation: 0,
            z: (coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 1)
        };
        insertCoverElementAtTop(newEl, id);
        pushCoverHistory();
    }

    function addCoverLineElement() {
        const id = nextElementId('line');
        const newEl = {
            id,
            displayId: id,
            type: 'shape',
            shape: 'line',
            x: 160,
            y: 200,
            width: 240,
            height: 2,
            baseWidth: 240,
            baseHeight: 2,
            color: 'transparent',
            fill: 'transparent',
            stroke: '#333333',
            strokeWidth: 2,
            opacity: 1,
            visible: true,
            rotation: 0,
            z: (coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 1)
        };
        insertCoverElementAtTop(newEl, id);
        pushCoverHistory();
    }

    function addCoverRightTriangleElement() {
        const id = nextElementId('triangle');
        const w = 180;
        const h = 140;
        const x = 180;
        const y = 180;
        const pts = [{
            x: x,
            y: y + h
        }, {
            x: x,
            y: y
        }, {
            x: x + w,
            y: y + h
        }];
        const newEl = {
            id,
            displayId: id,
            type: 'shape',
            shape: 'polygon',
            points: pts,
            basePoints: pts.map(p => ({
                ...p
            })),
            x,
            y,
            width: w,
            height: h,
            baseWidth: w,
            baseHeight: h,
            color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            stroke: '#333333',
            strokeWidth: 1,
            opacity: 1,
            visible: true,
            rotation: 0,
            z: (coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 1)
        };
        insertCoverElementAtTop(newEl, id);
        pushCoverHistory();
    }

    function addCoverCircleElement() {
        const id = nextElementId('circle');
        const size = 160;
        const x = 200;
        const y = 200;
        const newEl = {
            id,
            displayId: id,
            type: 'shape',
            shape: 'ellipse',
            x,
            y,
            width: size,
            height: size,
            baseWidth: size,
            baseHeight: size,
            color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            stroke: '#333333',
            strokeWidth: 1,
            opacity: 1,
            visible: true,
            rotation: 0,
            z: (coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 1)
        };
        insertCoverElementAtTop(newEl, id);
        pushCoverHistory();
    }

    function addCoverOvalElement() {
        const id = nextElementId('oval');
        const w = 220;
        const h = 140;
        const x = 180;
        const y = 220;
        const newEl = {
            id,
            displayId: id,
            type: 'shape',
            shape: 'ellipse',
            x,
            y,
            width: w,
            height: h,
            baseWidth: w,
            baseHeight: h,
            color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
            stroke: '#333333',
            strokeWidth: 1,
            opacity: 1,
            visible: true,
            rotation: 0,
            z: (coverBuilderState.elements.length ? Math.max(...coverBuilderState.elements.map(e => e.z || 0)) + 1 : 1)
        };
        insertCoverElementAtTop(newEl, id);
        pushCoverHistory();
    }

    function addSelectedCoverElement() {
        const select = document.getElementById('coverAddElementSelect');
        const val = (select && select.value) || 'image';
        if (val === 'text') {
            return addCoverTextElement(true);
        }
        if (val === 'image') return addCoverImageElement();
        if (val === 'line') return addCoverLineElement();
        if (val === 'rect') return addCoverRectElement();
        if (val === 'triangle') return addCoverRightTriangleElement();
        if (val === 'circle') return addCoverCircleElement();
        if (val === 'oval') return addCoverOvalElement();
    }

    async function convertSvgImageToShape(el, svgUrl) {
        if (!el || !svgUrl || !svgUrl.toLowerCase().endsWith('.svg')) return false;
        try {
            const resp = await fetch(svgUrl, {
                credentials: 'same-origin'
            });
            if (!resp.ok) return false;
            const text = await resp.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(text, 'image/svg+xml');
            const pathNode = doc.querySelector('path');
            if (!pathNode) return false;

            // Clone into a live SVG to compute bbox
            const tmpSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            tmpSvg.setAttribute('style', 'position:absolute; visibility:hidden; width:0; height:0;');
            const imported = document.importNode(pathNode, true);
            tmpSvg.appendChild(imported);
            document.body.appendChild(tmpSvg);
            let bb = null;
            try {
                bb = imported.getBBox();
            } catch (_e) {}
            document.body.removeChild(tmpSvg);

            const d = imported.getAttribute('d') || pathNode.getAttribute('d') || '';
            if (!d) return false;
            const fillAttr = imported.getAttribute('fill') || pathNode.getAttribute('fill');
            const fill = (fillAttr && fillAttr.toLowerCase() === 'none') ? '#1c75bc' : (fillAttr || '#1c75bc');
            const vbParts = (doc.documentElement.getAttribute('viewBox') || '').split(/\s+/).map(Number);
            const vbW = vbParts.length === 4 ? vbParts[2] : null;
            const vbH = vbParts.length === 4 ? vbParts[3] : null;
            const width = vbW || bb?.width || Number(el.width) || 100;
            const height = vbH || bb?.height || Number(el.height) || 100;

            el.type = 'shape';
            el.shape = 'path';
            el.pathData = d;
            el.imagePath = '';
            el.color = el.fill || fill || '#000000';
            el.fill = el.color;
            el.stroke = 'none';
            el.width = width;
            el.height = height;
            el.pathViewW = vbW || bb?.width || width || 1;
            el.pathViewH = vbH || bb?.height || height || 1;
            el.aspectRatio = (el.pathViewW && el.pathViewH) ? (el.pathViewH / el.pathViewW) : (height && width ? (height / width) : null);
            el.baseWidth = el.baseWidth && el.baseWidth > 0 ? el.baseWidth : el.pathViewW;
            el.baseHeight = el.baseHeight && el.baseHeight > 0 ? el.baseHeight : el.pathViewH;
            return true;
        } catch (err) {
            console.warn('convertSvgImageToShape failed', err);
            return false;
        }
    }

    function coverRebuildBackgroundSvg(newPhotoHref, proxyEl = null, reason = 'unknown') {
        if (!window._coverOriginalSvgText) {
            console.log('cover photo swap aborted: no cached svg');
            return;
        }
        const fallbackHref = proxyEl?.imagePath || coverBuilderState.photoHref || coverBuilderState.background?.imageAbsHref || coverBuilderState.background?.dataUrl || '';
        const activeHref = newPhotoHref || coverBuilderState.photoHref || fallbackHref;
        if (!activeHref) {
            console.warn('cover photo swap aborted: no photo href available');
            return;
        }
        // Skip redundant rebuilds if href and frame match last applied
        const cache = coverBuilderState.photoSwapCache;
        if (cache && cache.href === activeHref && proxyEl) {
            const sameBox = cache.x === proxyEl.x && cache.y === proxyEl.y && cache.w === proxyEl.width && cache.h === proxyEl.height;
            if (sameBox) {
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover photo swap skipped (no changes)', {
                        href: activeHref,
                        reason,
                        box: {
                            x: proxyEl.x,
                            y: proxyEl.y,
                            w: proxyEl.width,
                            h: proxyEl.height
                        }
                    });
                }
                return;
            }
        }
        coverBuilderState.photoHref = activeHref;
        // Debug logging can be noisy; keep it concise
        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover photo swap start', {
                href: activeHref,
                reason,
                box: proxyEl ? {
                    x: proxyEl.x,
                    y: proxyEl.y,
                    w: proxyEl.width,
                    h: proxyEl.height
                } : null
            });
        }
        const doc = new DOMParser().parseFromString(window._coverOriginalSvgText, 'image/svg+xml');

        // Remove template placeholder text so only evaluated overlays show
        ['Title', 'Subtitle', 'Date'].forEach(id => {
            const n = doc.getElementById(id);
            if (n && n.parentNode) n.parentNode.removeChild(n);
        });
        doc.querySelectorAll('text').forEach(n => {
            const t = (n.textContent || '').trim();
            if (t === 'Title' || t === 'Subtitle' || t === 'Date') {
                if (n.parentNode) n.parentNode.removeChild(n);
            }
        });

        // Swap photo href on known ids
        const targetId = coverBuilderState.photoId || 'photo_x5F_1';
        const photoNodes = doc.querySelectorAll(`image[id="${targetId}"]`);
        photoNodes.forEach(img => {
            img.setAttributeNS('http://www.w3.org/1999/xlink', 'href', activeHref);
            img.setAttribute('href', activeHref);
            if (img.hasAttribute('xlink:href')) {
                img.setAttribute('xlink:href', activeHref);
            }
            if ((img.getAttribute('href') || '').startsWith('data:')) {
                img.setAttribute('href', activeHref);
            }

            // If a proxy element is provided, map its position/size to the background photo
            if (proxyEl) {
                const px = Number(proxyEl.x) || 0;
                const py = Number(proxyEl.y) || 0;
                let pw = Number(proxyEl.width) || (coverBuilderState.photoFrame?.width) || (coverBuilderState.photoFrame?.intrinsicWidth) || 400;
                let ph = Number(proxyEl.height) || (coverBuilderState.photoFrame?.height) || (coverBuilderState.photoFrame?.intrinsicHeight) || 300;
                if (!Number.isFinite(proxyEl.baseWidth) || proxyEl.baseWidth <= 0) proxyEl.baseWidth = pw;
                if (!Number.isFinite(proxyEl.baseHeight) || proxyEl.baseHeight <= 0) proxyEl.baseHeight = ph;
                if (pw > 0 && ph > 0) {
                    img.setAttribute('width', pw);
                    img.setAttribute('height', ph);
                    img.setAttribute('x', px);
                    img.setAttribute('y', py);
                    img.removeAttribute('transform');

                    // Keep proxy in sync with what we applied
                    proxyEl.width = pw;
                    proxyEl.height = ph;
                    proxyEl.x = px;
                    proxyEl.y = py;
                }
            }
        });

        const svgString = new XMLSerializer().serializeToString(doc.documentElement);
        const dataUrl = 'data:image/svg+xml;utf8,' + encodeURIComponent(svgString);

        // Keep cached original in sync so subsequent rebuilds start from latest positions
        window._coverOriginalSvgText = svgString;

        // Keep background state in sync so overlay uses the updated photo
        if (coverBuilderState.background) {
            const nextVersion = (coverBuilderState.background.version || 0) + 1;
            coverBuilderState.background = Object.assign({}, coverBuilderState.background, {
                dataUrl,
                svgDoc: doc,
                imageAbsHref: activeHref || coverBuilderState.background.imageAbsHref || null,
                imageDataUrl: null, // will be (re)inlined during merge
                version: nextVersion
            });
        }

        // Cache last applied photo swap to prevent redundant rebuilds on click
        if (proxyEl) {
            coverBuilderState.photoSwapCache = {
                href: activeHref,
                x: proxyEl.x,
                y: proxyEl.y,
                w: proxyEl.width,
                h: proxyEl.height,
                version: coverBuilderState.background?.version || 0,
                reason
            };
        }

        // Force the live <object> to reload the updated SVG immediately so the photo tracks the proxy on first drag
        try {
            const obj = document.querySelector('#coverBuilderPreview object');
            if (obj && coverBuilderState.background) {
                const ver = coverBuilderState.background.version || 0;
                obj.data = `${coverBuilderState.background.dataUrl}#v=${ver}`;
            }
        } catch (_e) {}

        // Keep photoFrame aligned with latest proxy/image box
        if (proxyEl) {
            coverBuilderState.photoFrame = {
                x: proxyEl.x,
                y: proxyEl.y,
                width: proxyEl.width,
                height: proxyEl.height,
                intrinsicWidth: proxyEl.baseWidth || proxyEl.width,
                intrinsicHeight: proxyEl.baseHeight || proxyEl.height
            };
        }

        if (window.coverCanvas) {
            window.coverCanvas.setBackgroundImage(
                dataUrl,
                () => {
                    window.coverCanvas.renderAll();
                }, {
                    crossOrigin: 'anonymous',
                    originX: 'left',
                    originY: 'top'
                }
            );
        }
        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover photo swap done');
        }
    }

    function openCoverImageBrowser(targetId) {
        if (!targetId) return;
        if (typeof showImageSelectionDialog !== 'function') {
            alert('Image picker is unavailable. Please upload/select images from the images-md folder via the editor and try again.');
            return;
        }

        const fileUtilsUrl = (window.HOA_CONFIG && window.HOA_CONFIG.url_path_file_utils) ? window.HOA_CONFIG.url_path_file_utils : '<?php echo $url_path_file_utils; ?>';

        // Mode-aware ids and picker path
        const isAuthorMode = (localStorage.getItem('isAuthorMode') || '').toLowerCase() === 'true';
        const selection = typeof getLastPublicationSelection === 'function' ? getLastPublicationSelection() : null;
        const pubFolder = selection?.publicationName || null;
        const authorId = window.HOA_CONFIG?.session?.authorId || window.HOA_CONFIG?.session?.uid || (typeof getAuthorID === 'function' ? getAuthorID() : null) || (typeof COVER_SESSION_USER_ID !== 'undefined' ? COVER_SESSION_USER_ID : null);
        const assnId = (fields && fields.assn_ID && fields.assn_ID.value) ? fields.assn_ID.value : (typeof getAssnID === 'function' ? getAssnID() : '');
        const userId = isAuthorMode ? authorId : assnId;

        const imagesFolder = 'images-md';
        if (userId && pubFolder) {
            // Use project-relative path so get_image_path can resolve against base path
            window.coverPhotoPickerPath = `${pubFolder}/${imagesFolder}/`;
        }

        const desiredPath = window.coverPhotoPickerPath || null;
        const prevPath = desiredPath ? localStorage.getItem('currentPath') : null;
        const prevPathFile = desiredPath ? localStorage.getItem('currentPathFile') : null;
        if (desiredPath) {
            localStorage.setItem('currentPath', desiredPath);
            localStorage.setItem('currentPathFile', desiredPath);
        }

        window.imagePickerOverride = async ({
            relativePath,
            fileName,
            absolutePath
        }) => {
            const el = coverBuilderState.elements.find(e => e.id === targetId);
            if (!el) {
                if (desiredPath) {
                    if (prevPath !== null) localStorage.setItem('currentPath', prevPath);
                    else localStorage.removeItem('currentPath');
                    if (prevPathFile !== null) localStorage.setItem('currentPathFile', prevPathFile);
                    else localStorage.removeItem('currentPathFile');
                }
                return true;
            }
            const absPath = absolutePath || relativePath;
            const href = `${fileUtilsUrl}?action=getFile&assn_ID=${encodeURIComponent(userId || '')}&path=${encodeURIComponent(absPath)}`;
            const photoUrlForBg = href; // use served URL so author/userfile paths resolve correctly
            const lower = href.toLowerCase();
            if (lower.endsWith('.svg')) {
                const converted = await convertSvgImageToShape(el, href);
                if (!converted) {
                    // fallback to normal image if conversion fails
                    el.imagePath = href;
                }
            } else {
                el.imagePath = href;
            }
            // Remember local path for compose_cover to resolve without file_utils
            coverBuilderState.photoHref = href;
            coverBuilderState.photoLocalPath = absPath;
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover photo picker selected', {
                    href,
                    absPath,
                    photoUrlForBg
                });
            }
            // If this is the photo swap path, rebuild background directly (serve URL used here)
            coverRebuildBackgroundSvg(href, el, 'change-photo');
            renderCoverOverlay(coverBuilderState.background);
            renderCoverElementList();
            pushCoverHistory();
            if (desiredPath) {
                if (prevPath !== null) localStorage.setItem('currentPath', prevPath);
                else localStorage.removeItem('currentPath');
                if (prevPathFile !== null) localStorage.setItem('currentPathFile', prevPathFile);
                else localStorage.removeItem('currentPathFile');
            }
            window.imagePickerOverride = null;
            window.coverPhotoPickerPath = null;
            return true;
        };

        // Prevent double dialogs
        if (typeof imageDialogInProgress !== 'undefined') {
            imageDialogInProgress = true;
        }
        showImageSelectionDialog();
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

    function populateFontFamilyOptions(families) {
        const sel = document.getElementById('coverInputFontFamily');
        if (!sel) return;
        const allowedFamilies = ['Open Sans', 'Arial', 'Helvetica', 'Times New Roman', 'Georgia', 'Garamond', 'Courier New', 'Verdana'];
        const allowedSet = new Set(allowedFamilies.map(f => normalizeFontFamilyName(f).toLowerCase()));
        const seen = new Set();
        const entries = [];

        const addIfAllowed = (fam) => {
            const v = normalizeFontFamilyName(fam || '');
            if (!v) return;
            const key = v.toLowerCase();
            if (!allowedSet.has(key)) return;
            if (seen.has(key)) return;
            seen.add(key);
            entries.push(v);
        };

        (Array.isArray(families) ? families : []).forEach(addIfAllowed);
        allowedFamilies.forEach(addIfAllowed);

        const current = sel.value;
        entries.sort((a, b) => a.localeCompare(b, undefined, {
            sensitivity: 'base'
        }));
        sel.innerHTML = entries.map(f => `<option value="${f.replace(/"/g, '&quot;')}">${f}</option>`).join('');
        if (current && seen.has(current.toLowerCase())) {
            sel.value = current;
        }
    }

    async function coverTemplateNameExists(name, scope = (COVER_IS_AUTHOR_MODE ? 'author' : 'user')) {
        if (!name) return {
            found: false,
            source: null,
            error: null
        };
        try {
            const resp = await fetch(COVER_TEMPLATES_API, {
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
            const bg = coverBuilderState.background;
            if (!bg || !bg.svgDoc) return null; // only SVG templates can be persisted
            const elements = Array.isArray(coverBuilderState.elements) ? coverBuilderState.elements : [];
            // If an explicit merged SVG was provided, allow save even if elements are empty (e.g., base-only edits)
            if (!elements.length && !mergedSvgOverride) return null;

            const sourceUrl = sourceUrlOverride || (coverBuilderState.background && coverBuilderState.background.sourceUrl) || currentCoverTemplate;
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

            const baseName = (sourceUrl || currentCoverTemplate || '').split('/').pop() || 'cover.svg';
            const outputName = outputNameOverride || nextCoverCopyName(baseName);

            // Guard against silent overwrite unless explicitly forced
            const forceOverwrite = !!options.forceOverwrite;
            if (!forceOverwrite) {
                const targetScope = options.targetScope || (COVER_IS_AUTHOR_MODE ? 'author' : 'user');
                const exists = await coverTemplateNameExists(outputName, targetScope);
                const currentBase = (currentCoverTemplate || lastSavedCoverTemplate || '').split('?')[0].split('/').pop() || '';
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

            const resp = await fetch(COVER_SAVE_SVG_API, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    svg_content: mergedToSave,
                    output_name: outputName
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
            // Update state so subsequent operations reference the saved SVG
            coverBuilderState.savedSvgUrl = data.url;
            coverBuilderState.savedSvgPath = data.path;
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
    function buildOverlaySvgString(elems) {
        if (!Array.isArray(elems) || !elems.length) return '';
        const ordered = [...elems].sort((a, b) => (a.z || 0) - (b.z || 0));
        const esc = (s) => (s || '').toString().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
        const parts = ['<g id="hoakit-overlays">'];
        ordered.forEach(el => {
            if (!el) return;
            const x = Number(el.x) || 0;
            const y = Number(el.y) || 0;
            const w = Number(el.width) || 0;
            const h = Number(el.height) || 0;
            const color = el.color || '#000000';
            const opacity = el.opacity !== undefined ? el.opacity : 1;
            const elId = esc(el.displayId || el.id || '');
            const elZ = el.z != null ? el.z : 0;
            if (el.type === 'text') {
                const fs = el.font?.size || 16;
                const fw = el.font?.weight === 'bold' ? 'bold' : (el.font?.weight || 'normal');
                const fst = el.font?.style === 'italic' ? 'italic' : (el.font?.style || 'normal');
                const fam = esc(canonicalizeFontFamilyForSvg(el.font?.family || 'OpenSans') || 'OpenSans');
                const lines = (el.text || '').toString().split(/\r?\n/);
                const lineH = fs * 1.2;
                // SVG text y = baseline; el.y is top-of-box. Offset by +fs so visual top == el.y
                const tparts = lines.map((ln, idx) => `<tspan x="${x}" y="${y + fs + idx * lineH}">${esc(ln)}</tspan>`).join('');
                parts.push(`<text id="${elId}" data-z="${elZ}" data-width="${w}" data-height="${h}" fill="${esc(color)}" fill-opacity="${opacity}" font-size="${fs}" font-weight="${fw}" font-style="${fst}" font-family="${fam}">${tparts}</text>`);
            } else if (el.type === 'image' && el.imagePath) {
                parts.push(`<image id="${elId}" data-z="${elZ}" href="${esc(el.imagePath)}" x="${x}" y="${y}"${w ? ` width="${w}"` : ''}${h ? ` height="${h}"` : ''} opacity="${opacity}" />`);
            } else if (el.type === 'shape') {
                const fill = esc(el.fill || color);
                parts.push(`<rect id="${elId}" data-z="${elZ}" x="${x}" y="${y}" width="${w}" height="${h}" fill="${fill}" fill-opacity="${opacity}" />`);
            }
        });
        parts.push('</g>');
        return parts.join('');
    }

    async function verifySavedSvgMatches(url, expectedSvg, outputName) {
        try {
            if (!url || !expectedSvg) return;
            const resp = await fetch(url + (url.includes('?') ? '&' : '?') + 'cb=' + Date.now(), {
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

    async function buildMergedSvg(bg, elements, stripTemplateText = false) {
        try {
            const svgNS = 'http://www.w3.org/2000/svg';
            const width = Number(bg?.width) || 0;
            const height = Number(bg?.height) || 0;
            if (!width || !height) return null;

            const COVER_MERGE_DEBUG = (window?.HOA_CONFIG?.debug || window?.COVER_MERGE_DEBUG) ? true : false;
            const logCover = COVER_MERGE_DEBUG ? console.log.bind(console) : null;
            if (logCover) {
                logCover('cover merge start', {
                    width,
                    height,
                    elementsCount: Array.isArray(elements) ? elements.length : 0,
                    stripTemplateText
                });
            }

            // Track whether background photo should be hidden based on proxy visibility
            const hideBgImage = Array.isArray(elements) && elements.some(el => (el?.isBackgroundProxy || (el?.id || '').toLowerCase().startsWith('photo_')) && el.visible === false);

            let doc;
            if (bg?.svgDoc) {
                doc = bg.svgDoc.cloneNode(true);
            } else if (bg?.dataUrl) {
                // Build a fresh SVG using the raster background
                doc = document.implementation.createDocument(svgNS, 'svg');
                const root = doc.documentElement;
                root.setAttribute('xmlns', svgNS);
                root.setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
                root.setAttribute('width', width);
                root.setAttribute('height', height);
                root.setAttribute('viewBox', `0 0 ${width} ${height}`);
                const img = doc.createElementNS(svgNS, 'image');
                img.setAttribute('href', bg.dataUrl);
                img.setAttribute('x', 0);
                img.setAttribute('y', 0);
                img.setAttribute('width', width);
                img.setAttribute('height', height);
                img.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                root.appendChild(img);
            } else {
                return null;
            }

            const root = doc.documentElement;

            // Inject gentle font fallbacks so dropdown families keep their intended serif/sans/mono character when rasterized
            (() => {
                const existing = doc.getElementById('hoakit-font-fallbacks');
                if (existing && existing.parentNode) existing.parentNode.removeChild(existing);
                const style = doc.createElementNS(svgNS, 'style');
                style.setAttribute('id', 'hoakit-font-fallbacks');
                style.textContent = `
@font-face { font-family: 'GaramondFallback'; src: local('Garamond'), local('Apple Garamond'), local('EB Garamond'), local('Garamond Premr Pro'), local('GARA'), local('EBGaramond-Regular'), local('Times New Roman'), local('Georgia'); }
@font-face { font-family: 'OpenSansFallback'; src: local('Open Sans'), local('OpenSans'), local('Arial'), local('Helvetica'); }
@font-face { font-family: 'ArialFallback'; src: local('Arial'), local('Helvetica'); }
@font-face { font-family: 'HelveticaFallback'; src: local('Helvetica'), local('Arial'); }
@font-face { font-family: 'TimesFallback'; src: local('Times New Roman'), local('Times'), local('Georgia'); }
@font-face { font-family: 'GeorgiaFallback'; src: local('Georgia'), local('Times New Roman'), local('Times'); }
@font-face { font-family: 'CourierFallback'; src: local('Courier New'), local('Courier'), local('Menlo'), local('Monaco'), local('Consolas'), local('Liberation Mono'); }
@font-face { font-family: 'VerdanaFallback'; src: local('Verdana'), local('Arial'), local('Helvetica'); }

text[font-family*="Garamond"], tspan[font-family*="Garamond"] {
    font-family: 'Garamond', 'GaramondFallback', 'Apple Garamond', 'EB Garamond', 'Times New Roman', 'Georgia', serif;
}
text[font-family*="Open Sans"], tspan[font-family*="Open Sans"] {
    font-family: 'Open Sans', 'OpenSansFallback', 'Arial', 'Helvetica', sans-serif;
}
text[font-family*="Arial"], tspan[font-family*="Arial"] {
    font-family: 'Arial', 'ArialFallback', 'Helvetica', sans-serif;
}
text[font-family*="Helvetica"], tspan[font-family*="Helvetica"] {
    font-family: 'Helvetica', 'HelveticaFallback', 'Arial', sans-serif;
}
text[font-family*="Times New Roman"], tspan[font-family*="Times New Roman"] {
    font-family: 'Times New Roman', 'TimesFallback', 'Georgia', serif;
}
text[font-family*="Georgia"], tspan[font-family*="Georgia"] {
    font-family: 'Georgia', 'GeorgiaFallback', 'Times New Roman', 'Times', serif;
}
text[font-family*="Courier"], tspan[font-family*="Courier"] {
    font-family: 'Courier New', 'CourierFallback', 'Courier', 'Menlo', 'Monaco', 'Consolas', monospace;
}
text[font-family*="Verdana"], tspan[font-family*="Verdana"] {
    font-family: 'Verdana', 'VerdanaFallback', 'Arial', 'Helvetica', sans-serif;
}
`;
                // Prefer defs; otherwise prepend to root
                let defs = root.querySelector('defs');
                if (!defs) {
                    defs = doc.createElementNS(svgNS, 'defs');
                    root.insertBefore(defs, root.firstChild);
                }
                defs.appendChild(style);
            })();

            // Ensure we have a visible background image: prefer inlined data URL, else absolute href; avoid blob/object URLs
            // Normalize hrefs that may be missing a slash after cover_templates/
            const normalizeImgHref = (href) => {
                if (!href) return href;
                if (/^https?:/i.test(href) || href.startsWith('data:')) return href;
                return href.replace(/(cover_templates)([^/])/i, '$1/$2');
            };

            const toAbsolute = (href) => {
                if (!href) return href;
                if (/^https?:/i.test(href) || href.startsWith('data:')) return href;
                try {
                    return new URL(href.replace(/^\/*/, '/'), window.location.origin).toString();
                } catch (_e) {
                    return href;
                }
            };

            const candidateHref = (() => {
                if (coverBuilderState?.photoHref) return coverBuilderState.photoHref;
                if (coverBuilderState?.photoLocalPath) return coverBuilderState.photoLocalPath;
                if (bg?.imageAbsHref) return bg.imageAbsHref;
                return null;
            })();

            // Do NOT inline the photo; keep original href to preserve clip/group relationships
            let inlineHref = bg?.imageDataUrl || null;
            if (!inlineHref && candidateHref) {
                const raw = candidateHref;
                const abs = normalizeImgHref(toAbsolute(raw));
                // Only inline if already a data URL; otherwise leave as external href
                if (abs.startsWith('data:')) {
                    inlineHref = abs;
                }
            }

            const bgHref = normalizeImgHref(candidateHref || inlineHref || bg?.imageAbsHref || null);
            const targetId = coverBuilderState?.photoId || 'photo_x5F_1';
            const images = Array.from(root.querySelectorAll('image'));
            const basePhotoEl = root.querySelector('#photo_1, #photo-1');
            const hasBaseImages = images.length > 0 || !!basePhotoEl;
            const findClipChain = (img) => {
                let cur = img;
                while (cur && cur.nodeType === 1) {
                    const cAttr = cur.getAttribute('clip-path');
                    if (cAttr) return cAttr;
                    const cStyle = (cur.getAttribute('style') || '').match(/clip-path\s*:\s*url\([^\)]+\)/i);
                    if (cStyle && cStyle[0]) return cStyle[0].replace(/.*url\(([^)]+)\).*/, 'url($1)');
                    cur = cur.parentNode;
                }
                return null;
            };
            const hasClippedBase = images.some(img => !!findClipChain(img));

            if (logCover) {
                logCover('cover merge base image state', {
                    images: images.map(i => ({
                        id: i.id || '',
                        clip: findClipChain(i)
                    })),
                    basePhotoEl: basePhotoEl ? (basePhotoEl.id || '(no-id)') : null,
                    hasBaseImages,
                    hasClippedBase,
                    bgHref
                });
            }

            if (bgHref && images.length) {
                const pickImage = () => {
                    const clipped = images.find(img => !!findClipChain(img));
                    if (clipped) return clipped;
                    const byId = images.find(img => img.id === targetId);
                    if (byId) return byId;
                    return images[0] || null;
                };

                const img = pickImage();
                if (img) {
                    // Update href only; leave clip-path/group intact
                    img.setAttribute('href', bgHref);
                    img.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', bgHref);
                    img.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                    if (hideBgImage) {
                        img.setAttribute('opacity', '0');
                        img.style.opacity = '0';
                    }
                    // If no clip chain exists, wrap the image in a group with a known clip-path to restore clipping
                    const existingClip = findClipChain(img);
                    if (!existingClip) {
                        const candidateIds = ['clip_x5f_1', 'clip_1', 'clip-x5f-1', 'clip-1'];
                        let chosenClip = null;
                        for (const cid of candidateIds) {
                            if (doc.getElementById(cid) || root.getElementById(cid)) {
                                chosenClip = cid;
                                break;
                            }
                        }
                        if (chosenClip) {
                            const parent = img.parentNode;
                            const wrapper = doc.createElementNS(svgNS, 'g');
                            wrapper.setAttribute('clip-path', `url(#${chosenClip})`);
                            // Insert wrapper in place of the image
                            if (parent) {
                                parent.replaceChild(wrapper, img);
                            } else {
                                root.appendChild(wrapper);
                            }
                            wrapper.appendChild(img);
                        }
                    }
                }
            } else if (bgHref && width && height) {
                const baseImg = doc.createElementNS(svgNS, 'image');
                baseImg.setAttribute('href', bgHref);
                baseImg.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', bgHref);
                baseImg.setAttribute('x', 0);
                baseImg.setAttribute('y', 0);
                baseImg.setAttribute('width', width);
                baseImg.setAttribute('height', height);
                baseImg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                if (hideBgImage) {
                    baseImg.setAttribute('opacity', '0');
                    baseImg.style.opacity = '0';
                }
                root.insertBefore(baseImg, root.firstChild);
            }

            // Remove any prior injected overlays
            const old = doc.getElementById('hoakit-overlays');
            if (old && old.parentNode) old.parentNode.removeChild(old);

            if (stripTemplateText) {
                removeTemplateTextNodes(doc);
                hideOriginalTemplateShapes(doc);
            }

            const overlayGroup = doc.createElementNS(svgNS, 'g');
            overlayGroup.setAttribute('id', 'hoakit-overlays');

            // Gather clip defs we must promote (e.g., clip_1) before rendering
            const overlayClipIds = new Set();
            // Use root-level defs so clips are visible to base images
            let defsRoot = root.querySelector('defs');
            if (!defsRoot) {
                defsRoot = doc.createElementNS(svgNS, 'defs');
                root.insertBefore(defsRoot, root.firstChild);
            }

            // Preserve incoming order (already matches DOM traversal); do not resort by z
            const filteredElements = (() => {
                if (!hasBaseImages) return elements || [];
                const blockIds = new Set(['clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1', 'photo-1', 'photo_1', 'photo']);
                return (elements || []).filter(el => {
                    if (!el) return false;
                    const idLower = (el.id || el.displayId || '').toLowerCase();
                    return !blockIds.has(idLower);
                });
            })();

            const ordered = [...filteredElements]
                // Paint lower z first so higher z overlays draw on top in the merged SVG
                .sort((a, b) => (a?.z || 0) - (b?.z || 0));

            if (logCover) {
                logCover('cover merge overlay elements', ordered.map(el => ({
                    id: el?.id || el?.displayId || '',
                    type: el?.type,
                    shape: el?.shape,
                    kind: el?.kind
                })));
            }

            const applyHidden = (node, el) => {
                if (!node || !el) return;
                if (el.visible === false || el.visible === 'false' || el.visible === 0 || el.visible === '0') {
                    node.setAttribute('data-hidden', '1');
                    node.setAttribute('opacity', '0');
                }
            };

            // First pass: promote clip polygons (clip_1 and x5f variants) into clipPath defs; do not render them visibly
            ordered.forEach(el => {
                if (!el) return;
                const type = el.type || 'text';
                const kind = (el.shape || el.kind || type || '').toLowerCase();
                if (hasBaseImages) {
                    // If base has images, ignore overlay clip shapes entirely
                    return;
                }
                if (type === 'shape' && ['clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1'].includes(el.id)) {
                    const cpId = 'clip_1';
                    if (!overlayClipIds.has(cpId)) {
                        const cp = doc.createElementNS(svgNS, 'clipPath');
                        cp.setAttribute('id', cpId);
                        const poly = doc.createElementNS(svgNS, 'polygon');
                        poly.setAttribute('points', el.points || '');
                        if (el.fill) poly.setAttribute('fill', el.fill);
                        cp.appendChild(poly);
                        defsRoot.appendChild(cp);
                        overlayClipIds.add(cpId);
                    }
                }
            });

            ordered.forEach(el => {
                if (!el) return;
                const type = el.type || 'text';
                const kind = (el.shape || el.kind || type || '').toLowerCase();
                const idLower = (el.id || el.displayId || '').toLowerCase();
                if (hasBaseImages && ['clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1', 'photo-1', 'photo_1', 'photo'].includes(idLower)) {
                    return; // skip overlay clip/photo when base already has clipped image
                }
                const x = Number(el.x) || 0;
                const y = Number(el.y) || 0;
                const w = Number(el.width) || 0;
                const h = Number(el.height) || 0;
                const color = el.color || '#000000';
                const opacity = el.opacity !== undefined ? el.opacity : 1;
                const strokeWidth = Number(el.strokeWidth) || 0;
                const rotation = Number(el.rotation) || 0;
                const flipX = el.flipX ? -1 : 1;
                const flipY = el.flipY ? -1 : 1;
                const fs = el.font?.size || 16;
                if (type === 'text') {
                    // Use tspans (Imagick-friendly) with measured word-wrap to mirror Preview
                    const fw = el.font?.weight === 'bold' ? 'bold' : (el.font?.weight || 'normal');
                    const fst = el.font?.style === 'italic' ? 'italic' : (el.font?.style || 'normal');
                    const fam = el.font?.family ? normalizeFontFamilyName(el.font.family) : '';
                    const lineHeight = fs * 1.2;
                    const maxWidth = w > 0 ? w : 9999;

                    const ctx = (function() {
                        if (!buildMergedSvg._wrapCtx) {
                            const c = document.createElement('canvas');
                            buildMergedSvg._wrapCtx = c.getContext('2d');
                        }
                        return buildMergedSvg._wrapCtx;
                    })();
                    const fontFace = `${fw} ${fst} ${fs}px ${fam || 'sans-serif'}`.replace(/\s+/g, ' ').trim();
                    ctx.font = fontFace;

                    const wrapLines = (text) => {
                        const words = (text || '').split(/\s+/);
                        const out = [];
                        let cur = '';
                        for (const word of words) {
                            const candidate = cur ? cur + ' ' + word : word;
                            const widthCandidate = ctx.measureText(candidate).width;
                            const widthCur = cur ? ctx.measureText(cur).width : 0;
                            if (widthCandidate > maxWidth && cur) {
                                out.push(cur);
                                cur = word;
                            } else if (!cur && widthCandidate > maxWidth) {
                                // single word too long, hard-break
                                out.push(candidate);
                                cur = '';
                            } else {
                                cur = candidate;
                            }
                        }
                        if (cur) out.push(cur);
                        return out;
                    };

                    const rawLines = (el.text || '').split(/\r?\n/);
                    const wrapped = rawLines.flatMap(line => wrapLines(line));

                    const t = doc.createElementNS(svgNS, 'text');
                    t.setAttribute('id', el.displayId || el.id || '');
                    t.setAttribute('data-z', el.z != null ? el.z : 0);
                    t.setAttribute('data-locked', el.locked ? '1' : '0');
                    t.setAttribute('data-width', w);
                    t.setAttribute('data-height', h);
                    t.setAttribute('fill', color);
                    t.setAttribute('fill-opacity', opacity);
                    t.setAttribute('font-size', fs);
                    t.setAttribute('font-weight', fw);
                    t.setAttribute('font-style', fst);
                    if (fam) t.setAttribute('font-family', fam);
                    wrapped.forEach((ln, idx) => {
                        const span = doc.createElementNS(svgNS, 'tspan');
                        span.setAttribute('x', x);
                        // SVG text y = baseline; el.y is top-of-box. Offset by +fs so visual top == el.y
                        span.setAttribute('y', y + fs + idx * lineHeight);
                        span.textContent = ln;
                        t.appendChild(span);
                    });
                    applyHidden(t, el);
                    overlayGroup.appendChild(t);
                } else if (type === 'image' && el.imagePath) {
                    // Skip background proxy elements: they are UI-only helpers and the real
                    // photo image (with its clip-path) already lives in the base SVG.
                    if (el.isBackgroundProxy) {
                        coverRebuildBackgroundSvg(coverBuilderState.photoHref || el.imagePath || '', el, 'export-overlay:image-proxy');
                        return; // do not add proxy as overlay image
                    }
                    // If the base SVG already has at least one image (e.g., the clipped photo), do not add overlay images
                    if (images && images.length) return;
                    // Do not add a duplicate photo overlay if we already have a base photo image; overlays should not replace the clipped base
                    if (el.displayId && el.displayId.toLowerCase().startsWith('photo') && images.length) {
                        return;
                    }
                    // Ensure clipPath defs are present if needed
                    let overlayDefs = overlayGroup.querySelector('defs');
                    if (!overlayDefs) {
                        overlayDefs = doc.createElementNS(svgNS, 'defs');
                        overlayGroup.insertBefore(overlayDefs, overlayGroup.firstChild);
                    }
                    if (el.clipPathDef && el.clipPathId && !overlayDefs.querySelector(`#${el.clipPathId}`)) {
                        try {
                            const tmp = new DOMParser().parseFromString(`<svg xmlns="${svgNS}">${el.clipPathDef}</svg>`, 'image/svg+xml');
                            const cp = tmp.documentElement.firstElementChild;
                            if (cp) overlayDefs.appendChild(doc.importNode(cp, true));
                        } catch (_e) {}
                    }
                    const imgEl = doc.createElementNS(svgNS, 'image');
                    imgEl.setAttribute('href', el.imagePath);
                    imgEl.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', el.imagePath);
                    imgEl.setAttribute('x', x);
                    imgEl.setAttribute('y', y);
                    if (w) imgEl.setAttribute('width', w);
                    if (h) imgEl.setAttribute('height', h);
                    imgEl.setAttribute('opacity', opacity);
                    imgEl.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                    if (el.clipPath && el.clipPathId) {
                        imgEl.setAttribute('clip-path', `url(#${el.clipPathId})`);
                    }
                    // If clipPathId exists, wrap image in a group that carries clip-path, mirroring source structure
                    if (el.clipPathId) {
                        const g = doc.createElementNS(svgNS, 'g');
                        g.setAttribute('clip-path', `url(#${el.clipPathId})`);
                        g.appendChild(imgEl);
                        applyHidden(g, el);
                        overlayGroup.appendChild(g);
                    } else {
                        applyHidden(imgEl, el);
                        overlayGroup.appendChild(imgEl);
                    }
                } else if (type === 'shape') {
                    const fill = el.fill || color;
                    const stroke = el.stroke || 'none';
                    if (el.isBackgroundProxy) {
                        coverRebuildBackgroundSvg(coverBuilderState.photoHref || el.imagePath || '', el, 'export-overlay:shape-proxy');
                    }
                    const makeTransform = (extra = '') => {
                        const cx = x + w / 2;
                        const cy = y + h / 2;
                        const pieces = [
                            `translate(${cx},${cy})`,
                            `rotate(${rotation})`,
                            `scale(${flipX},${flipY})`,
                            `translate(${-cx},${-cy})`
                        ];
                        if (extra) pieces.push(extra);
                        return pieces.join(' ');
                    };

                    if (kind === 'ellipse') {
                        const ell = doc.createElementNS(svgNS, 'ellipse');
                        ell.setAttribute('id', el.displayId || el.id || '');
                        ell.setAttribute('data-z', el.z != null ? el.z : 0);
                        ell.setAttribute('data-locked', el.locked ? '1' : '0');
                        ell.setAttribute('cx', x + w / 2);
                        ell.setAttribute('cy', y + h / 2);
                        ell.setAttribute('rx', w / 2);
                        ell.setAttribute('ry', h / 2);
                        ell.setAttribute('fill', fill);
                        ell.setAttribute('fill-opacity', opacity);
                        if (stroke !== 'none' && strokeWidth > 0) {
                            ell.setAttribute('stroke', stroke);
                            ell.setAttribute('stroke-width', strokeWidth);
                        }
                        if (rotation || flipX !== 1 || flipY !== 1) {
                            ell.setAttribute('transform', makeTransform());
                        }
                        applyHidden(ell, el);
                        overlayGroup.appendChild(ell);
                    } else if (kind === 'polygon' && Array.isArray(el.points)) {
                        const poly = doc.createElementNS(svgNS, 'polygon');
                        poly.setAttribute('id', el.displayId || el.id || '');
                        poly.setAttribute('data-z', el.z != null ? el.z : 0);
                        poly.setAttribute('data-locked', el.locked ? '1' : '0');
                        const pts = el.points.map(p => `${Number(p.x) || 0},${Number(p.y) || 0}`).join(' ');
                        poly.setAttribute('points', pts);
                        poly.setAttribute('fill', fill);
                        poly.setAttribute('fill-opacity', opacity);
                        if (stroke !== 'none' && strokeWidth > 0) {
                            poly.setAttribute('stroke', stroke);
                            poly.setAttribute('stroke-width', strokeWidth);
                        }
                        if (rotation || flipX !== 1 || flipY !== 1) {
                            poly.setAttribute('transform', makeTransform());
                        }
                        applyHidden(poly, el);
                        overlayGroup.appendChild(poly);
                    } else if (type === 'image' && el.imagePath) {
                        // If base already has images, ignore overlay photo entirely
                        if (hasBaseImages) return;
                        // If no base image, allow a single overlay image and attach clip_1 if present
                        const imgEl = doc.createElementNS(svgNS, 'image');
                        imgEl.setAttribute('href', el.imagePath);
                        imgEl.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', el.imagePath);
                        imgEl.setAttribute('x', x);
                        imgEl.setAttribute('y', y);
                        if (w) imgEl.setAttribute('width', w);
                        if (h) imgEl.setAttribute('height', h);
                        imgEl.setAttribute('opacity', opacity);
                        imgEl.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                        if (overlayClipIds.has('clip_1') && root.querySelector('clipPath#clip_1')) {
                            imgEl.setAttribute('clip-path', 'url(#clip_1)');
                        }
                        applyHidden(imgEl, el);
                        overlayGroup.appendChild(imgEl);
                    } else if (type === 'shape') {
                        const r = doc.createElementNS(svgNS, 'rect');
                        r.setAttribute('id', el.displayId || el.id || '');
                        r.setAttribute('data-z', el.z != null ? el.z : 0);
                        r.setAttribute('data-locked', el.locked ? '1' : '0');
                        r.setAttribute('x', x);
                        r.setAttribute('y', y);
                        r.setAttribute('width', w);
                        r.setAttribute('height', h);
                        r.setAttribute('fill', fill);
                        r.setAttribute('fill-opacity', opacity);
                        if (stroke !== 'none' && strokeWidth > 0) {
                            r.setAttribute('stroke', stroke);
                            r.setAttribute('stroke-width', strokeWidth);
                        }
                        if (rotation || flipX !== 1 || flipY !== 1) {
                            r.setAttribute('transform', makeTransform());
                        }
                        applyHidden(r, el);
                        overlayGroup.appendChild(r);
                    }
                }
            });

            root.appendChild(overlayGroup);
            const serializer = new XMLSerializer();
            return serializer.serializeToString(doc);
        } catch (err) {
            console.error('buildMergedSvg failed:', err);
            return null;
        }
    }

    function parseCoverTemplateLocation(url) {
        if (!url) return {
            source: null,
            name: null
        };
        // Strip query/hash to avoid invalid filenames
        const cleaned = url.split('#')[0].split('?')[0];
        const name = cleaned.split('/').pop();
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
        return {
            source: COVER_IS_AUTHOR_MODE ? 'author' : 'user',
            name
        };
    }

    function toServedCoverUrl(rawUrl, assnOverride = null) {
        if (!rawUrl) return rawUrl;
        if (/authorfiles\//i.test(rawUrl) || /userfiles\//i.test(rawUrl) || /path=authorfiles%2F/i.test(rawUrl) || /path=userfiles%2F/i.test(rawUrl)) return rawUrl;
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
            if (!COVER_IS_AUTHOR_MODE) return cleaned;
            // Leave authorfiles/userfiles intact for file_utils
            return cleaned;
        };

        const currentUserId = assnOverride || (COVER_IS_AUTHOR_MODE ? (COVER_SESSION_AUTHOR_ID || '') : (COVER_SESSION_USER_ID || ''));

        try {
            const normalizedInput = normalizeFsPathToRel(rawUrl);
            const u = new URL(normalizedInput, window.location.origin);
            if (/file_functions\.php\?action=getFile/i.test(u.toString())) {
                const pathParam = u.searchParams.get('path');
                if (pathParam) {
                    const rel = ensureTemplatesPrefixIfAuthor(decodeURIComponent(pathParam));
                    return `${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`;
                }
                return rawUrl;
            }
            const pathParam = u.searchParams.get('path');
            if (pathParam) {
                const rel = ensureTemplatesPrefixIfAuthor(decodeURIComponent(pathParam));
                return `${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`;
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
                return `${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`;
            }
        } catch (_e) {}
        // Relative author-mode cover assets (e.g., Directors_Handbook/cover/...) need templates/ prefix to resolve
        if (COVER_IS_AUTHOR_MODE && !/^https?:/i.test(rawUrl) && !rawUrl.startsWith('/')) {
            const rel = ensureTemplatesPrefixIfAuthor(rawUrl);
            if (rel && rel !== rawUrl) {
                return `${FILE_UTILS_URL}?action=getFile&assn_ID=${encodeURIComponent(currentUserId || '')}&path=${encodeURIComponent(rel)}`;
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
        const sp = document.getElementById('coverComposeSpinner');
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
            const pathParam = u.searchParams.get('path');
            const candidate = (pathParam || u.pathname || '').split('/').pop();
            if (candidate) return candidate;
        } catch (_e) {}
        return (url.split('?')[0] || '').split('/').pop() || 'cover.svg';
    }

    function ensureSvgExtension(name) {
        if (!name) return 'cover.svg';
        return name.toLowerCase().endsWith('.svg') ? name : `${name}.svg`;
    }

    async function saveCoverAsTemplate() {
        if (!currentCoverTemplate || !coverBuilderState.background || !coverBuilderState.background.dataUrl) {
            showAlert && showAlert({
                title: 'Cover Builder',
                message: 'Select and load a cover template before saving.',
                type: 'warning'
            });
            return;
        }

        updateBylinePermissionVisibility();
        setCoverComposeSpinner(true);

        const tplSourceUrl = (coverBuilderState.background && coverBuilderState.background.sourceUrl) || currentCoverTemplate;
        const tpl = parseCoverTemplateLocation(tplSourceUrl);
        const elements = coverBuilderState.elements && coverBuilderState.elements.length ? coverBuilderState.elements : buildCoverElementsFromDialog();
        const elementsSnapshot = JSON.parse(JSON.stringify(elements || []));
        coverBuilderState.elements = normalizeCoverElements(elements);

        // Ensure text expressions and accent palette are applied before persisting
        await applyCoverTextFromDialog();
        await maybeApplyAccentPaletteToElements();

        const mergedSvg = await buildMergedSvg(coverBuilderState.background, coverBuilderState.elements, true);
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

        const baseName = coverFileNameFromUrl(currentCoverTemplate || tplSourceUrl || tpl.name || 'cover.svg');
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
                forceOverwrite: !!overwriteApproved
            });
            if (svgPersistResult && svgPersistResult.url) {
                currentCoverTemplate = svgPersistResult.url;
                lastSavedCoverTemplate = svgPersistResult.url;
                coverBuilderState.savedSvgUrl = svgPersistResult.url;
                coverBuilderState.savedSvgPath = svgPersistResult.path;
                coverBuilderState.dirty = false;
                if (coverBuilderState.background) {
                    coverBuilderState.background.sourceUrl = svgPersistResult.url;
                }
                // Persist selection in the in-memory YAML so reopening the dialog keeps the thumbnail
                if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
                if (!fullYamlObjectForModal.cover) fullYamlObjectForModal.cover = {};
                fullYamlObjectForModal.cover_template = svgPersistResult.url;
                // Do NOT overwrite existing doc cover output_svg; keep doc cover visible in doc section
                coverPreviewCleared = false;
                updateCoverTemplateStatusLabel();
                showAlert && showAlert({
                    title: 'Cover Builder',
                    message: 'Template saved. You can reuse it for other documents.',
                    type: 'success'
                });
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

    async function composeCoverNow() {
        if (window?.HOA_CONFIG?.debug) {
            console.debug('composeCoverNow entry');
        }
        if (!currentCoverTemplate || !coverBuilderState.background || !coverBuilderState.background.dataUrl) {
            showAlert && showAlert({
                title: 'Cover Builder',
                message: 'Select and load a cover template before composing.',
                type: 'warning'
            });
            return;
        }
        updateBylinePermissionVisibility();
        setCoverComposeSpinner(true);
        const tplSourceUrl = (coverBuilderState.background && coverBuilderState.background.sourceUrl) || currentCoverTemplate;
        const tpl = parseCoverTemplateLocation(tplSourceUrl);
        const elements = coverBuilderState.elements && coverBuilderState.elements.length ? coverBuilderState.elements : buildCoverElementsFromDialog();
        coverBuilderState.elements = normalizeCoverElements(elements);
        const elementsSnapshot = JSON.parse(JSON.stringify(coverBuilderState.elements || []));
        // Work on a local copy of YAML data for persistence
        const yamlData = JSON.parse(JSON.stringify(fullYamlObjectForModal || {}));
        const lastSelection = getLastPublicationSelection();
        const publicationName = lastSelection?.publicationName || null;

        // Ensure text expressions and accent palette are applied before composing
        await applyCoverTextFromDialog();
        await maybeApplyAccentPaletteToElements();

        if (window?.HOA_CONFIG?.debug) {
            console.debug('cover compose elements snapshot', (coverBuilderState.elements || []).map(el => ({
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
        const baseNameCompose = coverFileNameFromUrl(currentCoverTemplate || tplSourceUrl || tpl.name || 'cover.svg');
        const defaultSaveName = ensureSvgExtension(decodeURIComponent(baseNameCompose));
        const nameResult = await promptCoverSaveName(defaultSaveName, tpl.source, {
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
            const fromPath = coverBuilderState.photoLocalPath ? buildServedPhotoUrl(stripDocsFactoryPrefix(coverBuilderState.photoLocalPath)) : '';
            const fromHref = coverBuilderState.photoHref || '';
            return fromPath || fromHref || '';
        };
        const docLocalPhotoHref = deriveDocLocalPhotoHref();
        if (window?.HOA_CONFIG?.debug) {
            console.debug('composeCoverNow docLocalPhotoHref', docLocalPhotoHref, 'photoLocalPath', coverBuilderState.photoLocalPath);
        }
        if (docLocalPhotoHref) {
            coverBuilderState.photoHref = docLocalPhotoHref;
            // If href contains a path param, store it back to photoLocalPath so server gets a doc-local path
            try {
                const u = new URL(docLocalPhotoHref, window.location.origin);
                const p = u.searchParams.get('path');
                if (p) coverBuilderState.photoLocalPath = p;
            } catch (_e) {}
            coverBuilderState.elements = coverBuilderState.elements.map(el => {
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
                const localPath = coverBuilderState.photoLocalPath || normalizeImagePathForServer(stripDocsFactoryPrefix(clone.imagePath)) || coverBuilderState.photoHref;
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
            yamlData.author_omit_byline_permission = !!coverBuilderState.authorOmitBylinePermission;
            yamlData.cover = yamlData.cover || {};
            yamlData.cover.author_omit_byline_permission = !!coverBuilderState.authorOmitBylinePermission;
        }

        const exportFormat = coverBuilderState.exportFormat || 'png-24';
        const exportQuality = coverBuilderState.exportQuality != null ? coverBuilderState.exportQuality : getExportQualityForFormat(exportFormat);
        const exportExt = exportFormat.startsWith('jpeg') ? 'jpg' : 'png';
        const chosenBase = (chosenName || '').replace(/\.(svg|pdf|png|jpg|jpeg)$/i, '') || 'cover_composed';
        const outputName = `${chosenBase}.${exportExt}`;

        // Ensure background href is current (doc-local photo) before merging
        if (coverBuilderState.photoHref || coverBuilderState.photoLocalPath) {
            const hrefForBg = coverBuilderState.photoHref || buildServedPhotoUrl(coverBuilderState.photoLocalPath) || coverBuilderState.photoLocalPath;
            coverRebuildBackgroundSvg(hrefForBg, null, 'pre-compose-refresh');
            // Keep background imageAbsHref in sync so merged SVG uses doc-local
            if (coverBuilderState.background) {
                coverBuilderState.background.imageAbsHref = hrefForBg;
            }
        }

        // Force next swap to rebuild even if href/box unchanged
        coverBuilderState.photoSwapCache = null;

        // Build a merged SVG so server rasterization matches the on-screen preview
        const mergedSvgRaw = await buildMergedSvg(coverBuilderState.background, elementsNormalized, true);
        const mergedSvg = sanitizeMergedSvgString(mergedSvgRaw);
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

        const sendComposeRequest = async () => {
            const payload = {
                template_source: tpl.source,
                template_name: tpl.name,
                elements: elementsForServer,
                output_name: outputName,
                export_format: exportFormat,
                export_quality: exportQuality,
                publication: publicationName,
                merged_svg: mergedSvg || null,
                force_overwrite: composeOverwrite,
                photo_path: coverBuilderState.photoLocalPath || '',
                photo_href: coverBuilderState.photoHref || ''
            };
            if (window?.HOA_CONFIG?.debug) {
                console.debug('compose payload', payload);
            }
            const resp = await fetch(COVER_COMPOSE_API, {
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
                    svg_path: data.svg_path
                });
            }
            const servedPng = data.png ? (toServedCoverUrl(data.png) || data.png) : '';
            const servedPdf = data.pdf ? (toServedCoverUrl(data.pdf) || data.pdf) : '';
            const servedSvg = data.svg ? (toServedCoverUrl(data.svg) || data.svg) : '';

            // New compose → reset existence cache so buttons re-evaluate with fresh assets
            coverAssetExistenceCache.clear();
            const assignRaster = (url) => {
                if (!url) return;
                const low = url.toLowerCase();
                if (low.endsWith('.png')) coverBuilderState.outputRasterPngUrl = url;
                if (low.endsWith('.jpg') || low.endsWith('.jpeg')) coverBuilderState.outputRasterJpgUrl = url;
                coverBuilderState.outputRasterUrl = url;
            };
            assignRaster(servedPng);
            coverBuilderState.outputPath = data.path;
            coverBuilderState.outputPdf = servedPdf || coverBuilderState.outputPdf;
            coverBuilderState.outputPdfPath = data.pdf_path || coverBuilderState.outputPdfPath;
            if (!fullYamlObjectForModal) fullYamlObjectForModal = {};
            fullYamlObjectForModal.cover = fullYamlObjectForModal.cover || {};
            if (data.png) {
                const low = data.png.toLowerCase();
                if (low.endsWith('.png')) fullYamlObjectForModal.cover.output_png = data.png;
                if (low.endsWith('.jpg') || low.endsWith('.jpeg')) fullYamlObjectForModal.cover.output_jpg = data.png;
            }
            fullYamlObjectForModal.cover.output_pdf = data.pdf || fullYamlObjectForModal.cover.output_pdf || '';
            rememberCoverAssetExistence(data.png, true);
            rememberCoverAssetExistence(servedPng, true);
            rememberCoverAssetExistence(data.pdf || coverBuilderState.outputPdf, !!(data.pdf || coverBuilderState.outputPdf));
            rememberCoverAssetExistence(servedPdf || data.pdf, !!(servedPdf || data.pdf));
            if (data.photo_href) {
                fullYamlObjectForModal.cover.photo_href = data.photo_href;
                coverBuilderState.photoHref = data.photo_href;
            }
            if (data.photo_path) {
                fullYamlObjectForModal.cover.photo_path = data.photo_path;
                coverBuilderState.photoLocalPath = data.photo_path;
            }
            updateCoverDownloadButtons();
            validateCoverDownloadSources();
            // After compose, rescan the cover folder so download buttons reflect actual files
            try {
                await refreshCoverAssetsFromFolder();
            } catch (_e) {}
            if (data.svg) {
                coverBuilderState.savedSvgUrl = data.svg;
                coverBuilderState.savedSvgPath = data.svg_path || '';
                currentCoverTemplate = data.svg;
                lastSavedCoverTemplate = data.svg;
                if (coverBuilderState.background) {
                    coverBuilderState.background.sourceUrl = data.svg;
                    coverBuilderState.background.templateUrl = data.svg;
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
            const preview = document.getElementById('coverBuilderPreview');
            if (preview && coverBuilderState.background) {
                // Refresh background to new SVG for render, preserving current dataUrl if set
                if (svgBust) {
                    coverBuilderState.background.sourceUrl = svgBust;
                    coverBuilderState.background.templateUrl = svgBust;
                }
                renderCoverOverlay(coverBuilderState.background);
            }
            // Restore element visibility/state from snapshot so hidden elements persist after compose
            coverBuilderState.elements = normalizeCoverElements(elementsSnapshot);
            renderCoverElementList();
            // Guard against any late mutations; reapply snapshot on next tick
            setTimeout(() => {
                coverBuilderState.elements = normalizeCoverElements(elementsSnapshot);
                renderCoverElementList();
                if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
            }, 0);
            // Extra guard after async preview refresh completes
            setTimeout(() => {
                coverBuilderState.elements = normalizeCoverElements(elementsSnapshot);
                renderCoverElementList();
                if (coverBuilderState.background) renderCoverOverlay(coverBuilderState.background);
            }, 300);
            // Update proof with latest composed PNG (higher quality look than vector dialog)
            const proofBody = document.getElementById('coverBuilderProofBody');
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
                currentCoverTemplate = composedSvgUrl;
                lastSavedCoverTemplate = composedSvgUrl;
                coverBuilderState.savedSvgUrl = composedSvgUrl;
                coverBuilderState.savedSvgPath = data.svg_path || '';
                fullYamlObjectForModal.cover.output_svg = servedSvg;
                fullYamlObjectForModal.cover_template = servedSvg;
                coverPreviewCleared = false;
                rememberCoverAssetExistence(servedSvg, !!servedSvg);
                if (coverBuilderState.background) {
                    coverBuilderState.background.sourceUrl = servedSvg;
                    try {
                        const freshParser = new DOMParser();
                        const freshDoc = freshParser.parseFromString(mergedSvg, 'image/svg+xml');
                        if (freshDoc && !freshDoc.querySelector('parsererror')) {
                            coverBuilderState.background.svgDoc = freshDoc;
                        }
                    } catch (_pe) {}
                }
            }

            // Re-render status bar/thumbnail and refresh buttons after assets settled
            await updateCoverTemplatePreview();
            updateCoverTemplateStatusLabel();
            updateCoverDownloadButtons();
            validateCoverDownloadSources();
        } catch (err) {
            console.error('Compose cover failed:', err);
            showAlert && showAlert({
                title: 'Cover Builder',
                message: `Compose failed: ${err.message}`,
                type: 'danger'
            });
        } finally {
            setCoverComposeSpinner(false);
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
                        const resp = await fetch(COVER_TEMPLATES_API, {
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
                        const assn = COVER_IS_AUTHOR_MODE ? (COVER_SESSION_AUTHOR_ID || '') : (COVER_SESSION_USER_ID || '');
                        if (!assn) {
                            alert('No session user/author ID; cannot determine cover folder.');
                            return;
                        }
                        const fd = new FormData();
                        fd.append('action', 'getFileList');
                        fd.append('assn_ID', assn);
                        fd.append('pathFile', `${pubName}/cover/`);
                        const resp = await fetch('/docs_factory/utilities/file_functions.php', {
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
        if (COVER_IS_AUTHOR_MODE && COVER_SESSION_AUTHOR_ID) {
            return {
                path: `${COVER_AUTHOR_SEGMENT}${COVER_SESSION_AUTHOR_ID}/cover_templates/`,
                assn: COVER_SESSION_AUTHOR_ID,
                label: 'author cover templates'
            };
        }
        if (!COVER_IS_AUTHOR_MODE && COVER_SESSION_USER_ID) {
            return {
                path: `${COVER_USER_SEGMENT}${COVER_SESSION_USER_ID}/cover_templates/`,
                assn: COVER_SESSION_USER_ID,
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
                if (saveToGlobal) {
                    fd.append('target', 'global');
                }
                const resp = await fetch(COVER_UPLOAD_API, {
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
                const picker = document.getElementById('modal_coverPickerContainer');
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
                sectionNumbering: document.getElementById('modal_yamlSectionNumbering')?.checked || false,
                sectionHdgLabel: document.getElementById('modal_sectionHdgLabel')?.value || 'Section',
                sectionHdgSep: document.getElementById('modal_sectionHdgSep')?.value || '\\_--\\_',
                sectionHdgSize: document.getElementById('modal_sectionHdgSize')?.value || 'normal',
                sectionHdgStyle: document.getElementById('modal_sectionHdgStyle')?.value || 'normal',
                cover_template: currentCoverTemplate || ''
            };

            formData.accent_palette = buildAccentPalette(formData.accent_color || ACCENT_DEFAULT);

            // Cover builder state
            if (!formData.cover) formData.cover = {};
            if (coverBuilderState.outputPath || coverBuilderState.outputRasterUrl) {
                const tpl = parseCoverTemplateLocation(currentCoverTemplate || '');
                formData.cover.template = tpl.name || formData.cover.template || '';
                formData.cover.template_source = tpl.source || formData.cover.template_source || '';
                formData.cover.output_png = coverBuilderState.outputRasterUrl || formData.cover.output_png || '';
                formData.cover.output_path = coverBuilderState.outputPath || formData.cover.output_path || '';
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

                // Update all fields in the loaded data object
                if (userData.name) {
                    document.getElementById('modal_yamlAuthor').value = userData.name;
                    currentData.author = userData.name;
                }

                if (userData.position) {
                    document.getElementById('modal_yamlAuthorPosition').value = userData.position;
                    currentData.author_position = userData.position;
                }

                if (userData.organization) {
                    document.getElementById('modal_yamlAuthorOrganization').value = userData.organization;
                    currentData.author_organization = userData.organization;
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
                currentData.date = currentDate;

                // Save all changes in ONE operation to avoid race conditions
                await saveAllYamlData(assn_ID, lastSelection.publicationName, currentData);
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
    async function loadYamlData(assn_ID, publicationName, specificSelectedFileRelativePath) {
        try {
            const yamlFileName = `${publicationName}_YAML.yaml`;
            const yamlPathToFetch = `${publicationName}/${yamlFileName}`;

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

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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
                        toc: getYamlValue(yamlObj, selectedFormatKey, 'toc', false),
                        tocSeparate: getYamlValue(yamlObj, selectedFormatKey, 'toc_separate', false),
                        tocLevels: getYamlValue(yamlObj, selectedFormatKey, 'toc_depth', '3'),
                        tocFloat: getYamlValue(yamlObj, selectedFormatKey, 'toc_float', false),
                        sectionNumbering: getYamlValue(yamlObj, selectedFormatKey, 'number_sections', false),
                        sectionHdgLabel: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_label', 'Section'),
                        sectionHdgSep: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_sep', '\\_--\\_'),
                        sectionHdgSize: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_size', 'normal'),
                        // Include preferred_format from top-level YAML (not format-specific)
                        preferred_format: yamlObj.preferred_format || null,
                        sectionHdgStyle: getYamlValue(yamlObj, selectedFormatKey, 'sectionator.section_hdg_style', 'normal'),
                        cover_template: yamlObj.cover_template || null,
                        cover_output_svg: (yamlObj.cover && yamlObj.cover.output_svg) || null,
                        cover_output_png: null
                    };

                    // Surface cover template in the extracted subset for easier reuse
                    extractedData.cover_template = yamlObj.cover_template || null;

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
                    console.warn('YAML object could not be parsed, returning defaults');
                    return {};
                }
            } else {
                console.warn('No YAML data found in response, returning defaults');
                return {};
            }
        } catch (error) {
            console.error('Error loading YAML data:', error);
            return {};
        }
    }

    /**
     * Save individual YAML field (used for auto-save as user types)
     */
    async function saveIndividualYamlField(assn_ID, publicationName, fieldName, value) {
        try {
            const yamlFileName = `${publicationName}_YAML.yaml`;
            const yamlPathToFetch = `${publicationName}/${yamlFileName}`;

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
                if (formatSelect.dataset.userSelected === 'true') {
                    continue; // Preserve user-chosen format in this session
                }
                try {
                    const yamlData = await loadYamlData(assn_ID, pubName, null);
                    if (yamlData?.preferred_format) {
                        formatSelect.value = yamlData.preferred_format;
                        setFormatLabel(formatSelect.closest('tr'), yamlData.preferred_format);
                        // Update the previousFormat data attribute to match
                        formatSelect.dataset.previousFormat = yamlData.preferred_format;
                        restoredCount++;
                        console.log(`✅ Restored format "${yamlData.preferred_format}" for ${pubName}`);
                    }
                } catch (error) {
                    console.warn(`⚠️ Could not restore format for ${pubName}:`, error);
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
            const yamlFileName = `${publicationName}_YAML.yaml`;
            const yamlPathToFetch = `${publicationName}/${yamlFileName}`;

            // 🎯 CRITICAL FIX: Load the full YAML file to preserve structure (especially output: section)
            console.log(`🔍 Loading full YAML file to preserve structure: ${yamlPathToFetch}`);

            const formData = new FormData();
            formData.append('assn_ID', assn_ID);
            formData.append('action', 'getYamlData');
            formData.append('yamlFileRelativePath', yamlPathToFetch);
            formData.append('publicationTitle', yamlData.title || publicationName);
            formData.append('publicationSubtitle', yamlData.subtitle || '');
            formData.append('publicationAuthor', yamlData.author || '');

            const loadResponse = await fetch("<?php echo $url_path_file_utils; ?>", {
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
            fullYamlObj.toc = yamlData.toc || false;
            fullYamlObj.toc_separate = yamlData.tocSeparate || false;
            fullYamlObj.toc_depth = yamlData.tocLevels || '3';
            fullYamlObj.toc_float = yamlData.tocFloat || false;
            fullYamlObj.number_sections = yamlData.sectionNumbering || false;

            // Cover persistence
            fullYamlObj.cover_template = yamlData.cover_template || fullYamlObj.cover_template || '';
            if (yamlData.cover) {
                fullYamlObj.cover = fullYamlObj.cover || {};
                fullYamlObj.cover.template = yamlData.cover.template || fullYamlObj.cover.template || '';
                fullYamlObj.cover.template_source = yamlData.cover.template_source || fullYamlObj.cover.template_source || '';
                fullYamlObj.cover.output_png = '';
                if (yamlData.cover.output_path) fullYamlObj.cover.output_path = yamlData.cover.output_path;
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

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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
                window.syncPublicationMetadataFieldsFromYaml(fullYamlObj);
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

            const response = await fetch("<?php echo $url_path_file_utils; ?>", {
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
     * Publish a template (handles both author-mode Test Publish and normal-mode Publish)
     * In author-mode: Validates template expressions before publishing
     * In normal-mode: Skips validation (templates already validated by authors)
     */
    async function testPublishTemplate(templateName, rootMdFile) {
        const isAuthorMode = isCurrentlyInAuthorMode();
        const modeLabel = isAuthorMode ? 'Test publishing' : 'Publishing';
        console.log(`${isAuthorMode ? '🧪' : '📄'} ${modeLabel}: ${templateName}/${rootMdFile}`);

        const templateId = templateName.replace(/[^a-zA-Z0-9]/g, '_');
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

            const selectedMdFile = `${templateName}/${rootMdFile}`;
            console.log(`📝 Template: ${templateName} -> ${selectedMdFile} (${selectedFormat})`);

            // Show starting status with animation
            const startingMessage = isAuthorMode ? 'Starting Test Publish...' : 'Starting Publish...';
            showProcessingStatusInTemplateRow(templateId,
                `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> ${startingMessage}`,
                '#007bff');

            // PHASE 1: Template validation (AUTHOR MODE ONLY)
            // Normal-mode users work with pre-validated templates from the library
            // Only authors creating/testing templates need validation
            let validationResult = null; // Declare outside if block for broader scope

            if (isAuthorMode) {
                showProcessingStatusInTemplateRow(templateId,
                    '<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> Validating...',
                    window.HOA_THEME_COLORS?.darkest || '#183F71');

                console.log(`🔍 Author mode - running template validation (BYPASSING CACHE for Test Publish)...`, selectedMdFile);
                console.log(`🔍 DEBUG: About to call validateSelectedTemplate() with FORCE_BYPASS_CACHE:`, {
                    publicationName: templateName,
                    selectedMdFile: selectedMdFile,
                    formatKey: selectedFormat,
                    bypassCache: true
                });
                validationResult = await validateSelectedTemplate({
                    publicationName: templateName,
                    selectedMdFile: selectedMdFile,
                    formatKey: selectedFormat,
                    bypassCache: true // Always validate for Test Publish since validation is fast
                });

                console.log(`� Validation result:`, validationResult);

                // Check validation result and handle errors
                if (!validationResult.isValid || (validationResult.errors && validationResult.errors.length > 0)) {
                    console.log('❌ Template validation failed - stopping Test Publish');

                    // ========================================================================
                    // 🎯 VALIDATION MARKING - Mark template as FAILED (same as Test & Debug)
                    // ========================================================================
                    console.log('🔍 DEBUG: About to mark template as failed. invalidateTemplate exists?', typeof invalidateTemplate);
                    try {
                        if (typeof invalidateTemplate === 'function') {
                            console.log('🔍 DEBUG: Calling invalidateTemplate for:', selectedMdFile);
                            await invalidateTemplate(selectedMdFile);
                            const errorCount = validationResult.errors?.length || validationResult.totalErrors || '?';
                            console.log(`❌ Test Publish: Invalidated ${selectedMdFile} due to ${errorCount} error(s)`);
                        } else {
                            console.warn('⚠️ invalidateTemplate function not available');
                        }

                        // DON'T refresh badges - it wipes out Test & Debug validation data
                        // The error display already updates the UI appropriately
                        console.log('📋 Skipping badge refresh to preserve Test & Debug validation data');
                    } catch (error) {
                        console.error("❌ Error recording Test Publish validation status:", error);
                    }
                    // ========================================================================

                    // Show validation errors in the template row
                    showValidationErrorsInTemplateRow(validationResult.result || validationResult, templateId);

                    showValidationErrorsInTestPublish(validationResult, {
                        publicationName: templateName,
                        selectedMdFile: selectedMdFile,
                        formatKey: selectedFormat
                    });
                    return;
                }

                // ========================================================================
                // 🎯 VALIDATION MARKING - Mark template as VALIDATED (same as Test & Debug)
                // ========================================================================
                try {
                    await markTemplateAsValidated(selectedMdFile);
                    console.log(`✅ Test Publish: Marked ${selectedMdFile} as validated (no errors found)`);

                    // DON'T refresh badges - it wipes out Test & Debug validation data
                    // The success display already updates the UI appropriately
                    console.log('📋 Skipping badge refresh to preserve Test & Debug validation data');
                } catch (error) {
                    console.error("❌ Error recording Test Publish validation status:", error);
                }
                // ========================================================================

                console.log('✅ Template validated, proceeding with conversion');

                // Show validation success in template row
                showValidationSuccessInTemplateRow(templateId);
            } else {
                console.log('📄 Normal mode - skipping template validation (using pre-validated template from library)');
                // Ensure downstream logic has a safe shape
                validationResult = {
                    processedContent: null,
                    result: null
                };
            }

            // PHASE 2: Document conversion using modified pubDoc() with template parameters
            const formatDisplayName = PUBLISH_CONFIG.supported_formats[selectedFormat]?.display_name || selectedFormat;
            showProcessingStatusInTemplateRow(templateId,
                `<img src="<?php echo $url_path_kit_images ?>processing.gif" width="24px" style="margin-right: 8px; vertical-align: middle;"> Converting to ${formatDisplayName}...`,
                '#007bff');

            const processedContent = validationResult?.result?.processedContent || validationResult?.processedContent || null;
            window.Logger.debug(`Calling pubDoc() with template: ${templateName}/${rootMdFile}, format: ${selectedFormat}, processedContent: ${processedContent ? 'provided' : 'will load fresh'}`);
            await pubDoc(templateName, rootMdFile, selectedFormat, processedContent);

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
            showProcessingStatusInTemplateRow(templateId, 'Error occurred ❌', '#dc3545');

            // Show error details if available (same as handlePublishClick)
            const errMsgEl = document.getElementById('publish_pubGenErrMsg');
            if (errMsgEl && error.message) {
                errMsgEl.innerHTML = `Test Publish failed: ${error.message}`;
            }
        }
    }

    /**
     * Store generated file information for template-specific preview/download buttons
     */
    async function storeTemplateGeneratedFiles(templateName, selectedFormat) {
        try {
            const currentMode = getCurrentModeForStorage();
            const authorId = getAuthorID();

            if (currentMode === 'author' && authorId) {
                // Construct the expected file path based on the conversion pattern
                const fileExtension = selectedFormat === 'html' ? 'html' : selectedFormat;
                const fileName = `${templateName.replace(/[^a-zA-Z0-9]/g, '_')}.${fileExtension}`;
                const filePath = `/docs_factory/authorfiles/${authorId}/templates/${templateName}/${fileName}`;

                // Store in sessionStorage for this template
                const templateFileInfo = {
                    templateName: templateName,
                    format: selectedFormat,
                    filePath: filePath,
                    fileName: fileName,
                    timestamp: Date.now()
                };

                sessionStorage.setItem(`templateFile_${templateName}_${selectedFormat}`, JSON.stringify(templateFileInfo));
                console.log(`💾 Stored file info for ${templateName} (${selectedFormat}):`, templateFileInfo);
            }
        } catch (error) {
            console.error('Error storing template file info:', error);
        }
    }

    /**
     * Preview a template output - Updated to use template-specific generated files
     */
    async function previewTemplate(templateName, rootMdFile) {
        console.log(`👁️ Previewing: ${templateName}/${rootMdFile}`);

        const templateId = templateName.replace(/[^a-zA-Z0-9]/g, '_');

        try {
            // Get the selected format for this template
            const templateRow = document.querySelector(`tr[data-pub-name="${templateName}"]`);
            const formatSelect = templateRow.querySelector('.publish-format-select');
            const selectedFormat = formatSelect ? formatSelect.value : 'html';

            console.log(`🔍 Looking for generated file: ${templateName} (${selectedFormat})`);

            // Check if we have stored file info for this template and format
            let storedFileInfo = sessionStorage.getItem(`templateFile_${templateName}_${selectedFormat}`);
            let fileInfo = null;

            if (storedFileInfo) {
                fileInfo = JSON.parse(storedFileInfo);
                console.log(`✅ Found stored file info in sessionStorage:`, fileInfo);
            } else {
                // SessionStorage empty - check server for existing file
                console.log(`🔍 SessionStorage empty, checking server for existing ${selectedFormat.toUpperCase()} file...`);

                // Determine file extension and construct expected filename
                const fileExtension = selectedFormat.toLowerCase();
                const fileName = `${templateName.replace(/_/g, ' ')}.${fileExtension}`;
                const relativePath = `${templateName}/${fileName}`;

                // Get author ID for path construction
                const authorId = fields.author_id.value;
                const currentMode = getCurrentModeForStorage();

                // Check if file exists on server
                const formData = new FormData();
                formData.append('action', 'checkFileExists');
                formData.append('assn_ID', authorId);
                formData.append('filePathRelative', relativePath);

                try {
                    const response = await fetch('<?php echo $url_path_file_utils ?>', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success && result.exists) {
                        console.log(`✅ File exists on server: ${relativePath}`);

                        // Construct file paths (same logic as storeTemplateFileInfo)
                        const filePath = currentMode === 'author' ?
                            `/docs_factory/authorfiles/${authorId}/templates/${relativePath}` :
                            `/docs_factory/userfiles/${authorId}/documents/${relativePath}`;

                        // Populate sessionStorage with discovered file info
                        fileInfo = {
                            templateName: templateName,
                            format: selectedFormat,
                            filePath: filePath,
                            relativePath: relativePath,
                            fileName: fileName,
                            timestamp: Date.now()
                        };

                        const storageKey = `templateFile_${templateName}_${selectedFormat}`;
                        sessionStorage.setItem(storageKey, JSON.stringify(fileInfo));
                        console.log(`💾 Populated sessionStorage with discovered file:`, fileInfo);
                    } else {
                        console.log(`❌ File not found on server: ${relativePath}`);
                    }
                } catch (checkError) {
                    console.error('❌ Error checking file existence:', checkError);
                }
            }

            if (fileInfo) {
                // Show the template-specific preview (may throw error if file doesn't actually exist)
                try {
                    if (selectedFormat === 'html') {
                        await showTemplateHtmlPreview(fileInfo.filePath, fileInfo.fileName, templateName);
                    } else if (selectedFormat === 'pdf') {
                        await showTemplatePdfPreview(fileInfo.filePath, fileInfo.fileName, templateName);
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
                    // File info was stored but actual file doesn't exist (cleanup/deletion)
                    console.error('❌ Preview failed - file may have been deleted:', previewError);
                    showFileNotFoundInRow(templateId, selectedFormat, 'preview');
                }
            } else {
                console.log('❌ No generated file found for this template/format combination');

                // Show inline status message instead of modal alert
                showFileNotFoundInRow(templateId, selectedFormat, 'preview');
            }

        } catch (error) {
            console.error('Preview template error:', error);
            showProcessingStatusInTemplateRow(templateId, `Error previewing: ${error.message}`, '#dc3545');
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
            const currentMode = getCurrentModeForStorage();
            const publicationData = JSON.parse(localStorage.getItem(`publication_selection_${currentMode}`) || '{}');

            if (!publicationData.publicationName) {
                console.error('❌ No current publication selected');
                alert('No document selected. Please select a document first.');
                return;
            }

            const publicationName = publicationData.publicationName;
            const sessionKey = `templateFile_${publicationName}_${format}`;
            console.log(`🔑 Looking for sessionStorage key: ${sessionKey}`);

            const storedFileInfo = sessionStorage.getItem(sessionKey);

            if (!storedFileInfo) {
                console.error(`❌ No generated file found for ${publicationName} (${format})`);
                console.log(`🔍 Available sessionStorage keys:`, Object.keys(sessionStorage).filter(k => k.includes('templateFile')));
                alert(`No ${format.toUpperCase()} file found. Please use Test Publish button first to generate the document.`);
                return;
            }

            const fileInfo = JSON.parse(storedFileInfo);
            console.log(`✅ Found current file info:`, fileInfo);

            // Call appropriate preview function based on format
            switch (format.toLowerCase()) {
                case 'html':
                    console.log(`🌐 Calling previewHtmlEmbedded with: ${fileInfo.filePath}, ${fileInfo.fileName}`);
                    await previewHtmlEmbedded(fileInfo.filePath, fileInfo.fileName, false);
                    break;
                case 'pdf':
                    console.log(`📄 Calling previewPdfEmbedded with: ${fileInfo.filePath}, ${fileInfo.fileName}`);
                    await previewPdfEmbedded(fileInfo.filePath, fileInfo.fileName);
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
            const currentMode = getCurrentModeForStorage();
            const publicationData = JSON.parse(localStorage.getItem(`publication_selection_${currentMode}`) || '{}');

            if (!publicationData.publicationName) {
                console.error('❌ No current publication selected');
                alert('No document selected. Please select a document first.');
                return;
            }

            const publicationName = publicationData.publicationName;
            const sessionKey = `templateFile_${publicationName}_${format}`;
            const storedFileInfo = sessionStorage.getItem(sessionKey);

            if (!storedFileInfo) {
                console.error(`❌ No generated file found for ${publicationName} (${format})`);
                alert(`No ${format.toUpperCase()} file found. Please use Test Publish button first to generate the document.`);
                return;
            }

            const fileInfo = JSON.parse(storedFileInfo);
            console.log(`✅ Found current file info for download:`, fileInfo);

            // Use relativePath for downloads (file_functions.php backend), filePath for previews (HTTP URLs)
            const downloadPath = fileInfo.relativePath || fileInfo.filePath;
            console.log(`🔍 Download Debug - format: ${format}, downloadPath: ${downloadPath}, fileName: ${fileInfo.fileName}`);
            console.log(`🔍 Download Debug - using relativePath: ${!!fileInfo.relativePath}, path: "${downloadPath}"`);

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

                    const response = await fetch('/docs_factory/utilities/file_functions.php', {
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

            const response = await fetch('<?php echo $url_path_file_utils; ?>', {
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

            // Check if we have stored file info for this template and format
            let storedFileInfo = sessionStorage.getItem(`templateFile_${templateName}_${selectedFormat}`);
            let fileInfo = null;

            if (storedFileInfo) {
                fileInfo = JSON.parse(storedFileInfo);
                console.log(`✅ Found stored file info in sessionStorage:`, fileInfo);
            } else {
                // SessionStorage empty - check server for existing file
                console.log(`🔍 SessionStorage empty, checking server for existing ${selectedFormat.toUpperCase()} file...`);

                // Determine file extension and construct expected filename
                const fileExtension = selectedFormat.toLowerCase();
                const fileName = `${templateName.replace(/_/g, ' ')}.${fileExtension}`;
                const relativePath = `${templateName}/${fileName}`;

                // Get author ID for path construction
                const authorId = fields.author_id.value;
                const currentMode = getCurrentModeForStorage();

                // Check if file exists on server
                const formData = new FormData();
                formData.append('action', 'checkFileExists');
                formData.append('assn_ID', authorId);
                formData.append('filePathRelative', relativePath);

                try {
                    const response = await fetch('<?php echo $url_path_file_utils ?>', {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success && result.exists) {
                        console.log(`✅ File exists on server: ${relativePath}`);

                        // Construct file paths (same logic as storeTemplateFileInfo)
                        const filePath = currentMode === 'author' ?
                            `/docs_factory/authorfiles/${authorId}/templates/${relativePath}` :
                            `/docs_factory/userfiles/${authorId}/documents/${relativePath}`;

                        // Populate sessionStorage with discovered file info
                        fileInfo = {
                            templateName: templateName,
                            format: selectedFormat,
                            filePath: filePath,
                            relativePath: relativePath,
                            fileName: fileName,
                            timestamp: Date.now()
                        };

                        const storageKey = `templateFile_${templateName}_${selectedFormat}`;
                        sessionStorage.setItem(storageKey, JSON.stringify(fileInfo));
                        console.log(`💾 Populated sessionStorage with discovered file:`, fileInfo);
                    } else {
                        console.log(`❌ File not found on server: ${relativePath}`);
                    }
                } catch (checkError) {
                    console.error('❌ Error checking file existence:', checkError);
                }
            }

            if (fileInfo) {
                // Use the proper download system with relativePath for backend operations
                const downloadPath = fileInfo.relativePath || fileInfo.filePath;
                console.log(`🔍 Download Debug - using relativePath: ${!!fileInfo.relativePath}, path: "${downloadPath}"`);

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
            showProcessingStatusInTemplateRow(templateId, `Error downloading: ${error.message}`, '#dc3545');
        }
    }

    /**
     * Package and publish a template
     * Sets the template selection and navigates to the Package & Publish tab
     */
    async function packageAndPublishTemplate(templateName, rootMdFile) {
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
            if (!isTemplateValidated(selectedMdFile)) {
                console.log('⚠️ Template not validated yet. Must validate before packaging.');
                alert(`Template "${templateName}" must be tested and validated before packaging. Please click "Test Publish" first.`);
                return;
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
            moveToPackagePublish();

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
                pathFile: safeFolder
            };
        }

        const assnId = (typeof getAssnID === 'function') ? getAssnID() : (fields?.assn_ID?.value || '');
        return {
            assn_ID: assnId,
            pathFile: safeFolder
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
            pathFile
        } = getModeAwareFileListParams(templateFolder);

        const formData = new FormData();
        formData.append('action', 'getFileList');
        formData.append('assn_ID', assn_ID);
        formData.append('pathFile', pathFile);

        try {
            const response = await fetch('/docs_factory/utilities/file_functions.php', {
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

        if (hasErrors) {
            errorText = errorText.replace(/, $/, '');

            // Check if errors are in included files (already tracked during Phase 1 validation!)
            const filesWithErrors = validationResult.result?.filesWithErrors || validationResult.filesWithErrors || [];
            const hasIncludedFileErrors = filesWithErrors.length > 0;

            // Get primary template name from validationResult
            const selectedTemplate = validationResult.selectedTemplate || {};
            const primaryFileName = selectedTemplate.selectedMdFile ?
                selectedTemplate.selectedMdFile.split('/').pop() : 'the template';

            let errorMessage = `The selected template has issues that must be resolved before documents can be generated.`;
            let filesList = '';

            if (hasIncludedFileErrors) {
                errorMessage = `The selected template, <strong>${primaryFileName}</strong>, has issues in its included files. Please load and test each file below individually in the editor to identify and fix the errors.`;

                // Build list of files with errors
                filesList = '<ul style="margin: 10px 0; padding-left: 20px; font-size: 13px;">';
                filesWithErrors.forEach(fileInfo => {
                    const errorCountText = fileInfo.errorCount === '?' ? 'unknown error count' :
                        fileInfo.errorCount === 1 ? '1 error' : `${fileInfo.errorCount} errors`;
                    filesList += `<li><strong>${fileInfo.filename}</strong> - ${errorCountText}</li>`;
                });
                filesList += '</ul>';
            }

            statusDiv.innerHTML = `
                <div style="background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 6px; color: #721c24;">
                    <p style="margin: 0 0 15px 0; font-weight: bold;">⚠️ Template Validation Issues</p>
                    <p style="margin: 0 0 ${hasIncludedFileErrors ? '10px' : '15px'} 0;">${errorMessage}</p>
                    ${filesList}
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
            statusDiv.innerHTML = `<span style="color: ${color};">${message}</span>`;
            statusDiv.style.display = 'block';
            statusDiv.style.textAlign = 'right'; // Right-justify to appear near buttons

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