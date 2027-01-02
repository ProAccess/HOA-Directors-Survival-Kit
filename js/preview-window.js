(function (global) {
    'use strict';

    function geometry({ compact = false, portrait = false } = {}) {
        const screen = global.screen;
        const availableWidth = screen?.availWidth || 1100;
        const maxHeight = portrait ? 1100 : 800;
        const letterRatio = 8.5 / 11;
        const height = compact ? 1 : Math.floor(Math.min(maxHeight, screen?.availHeight || maxHeight,
            portrait ? availableWidth / letterRatio : Infinity));
        const width = compact ? 1 : portrait ? Math.round(height * letterRatio) : Math.min(1100, availableWidth);
        const ua = global.navigator?.userAgent || '';
        const macSafari = /Macintosh/.test(ua) && /Version\/[\d.]+.*Safari\//.test(ua)
            && !/Chrome|Chromium|CriOS|Edg|OPR|OPiOS|FxiOS/.test(ua);
        // Safari may expose the window width as the screen width; let it clamp to the screen edge.
        const left = macSafari ? 100000 : (screen?.availLeft || 0) + (screen?.availWidth || width) - width;
        const top = screen?.availTop || 0;
        return { width, height, left, top };
    }

    function features(options) {
        const { width, height, left, top } = geometry(options);
        return `popup=yes,width=${width},height=${height},left=${left},top=${top},menubar=yes,toolbar=yes,location=yes,status=yes,scrollbars=yes,resizable=yes`;
    }

    global.HOAPreviewWindow = {
        publicationUrl(filePath, fileName, format) {
            const outputUrl = new URL(filePath, global.location.origin);
            outputUrl.searchParams.set('cb', Date.now());
            if (format.toLowerCase() !== 'pdf') return outputUrl.href;
            const viewerUrl = new URL('pdf_preview.html', global.location.href);
            viewerUrl.searchParams.set('file', outputUrl.href);
            viewerUrl.searchParams.set('name', fileName);
            if (/^\/docs_factory\/authorfiles\/[^/]+\/templates\//.test(outputUrl.pathname)) {
                viewerUrl.searchParams.set('authorRequest', global.hoaRequestUrl('/docs_factory/utilities/file_functions.php'));
            }
            return viewerUrl.href;
        },
        reserve({ compact = false, portrait = false, progressElement = null } = {}) {
            const preview = global.open('', '_blank', features({ compact, portrait }));
            let displayed = false;
            let progressObserver = null;
            if (preview && !preview.closed) {
                preview.document.title = 'Preparing preview';
                const status = preview.document.createElement('div');
                status.setAttribute('role', 'status');
                status.style.cssText = `display:flex;align-items:center;gap:10px;font:16px sans-serif;padding:20px;white-space:${compact ? 'nowrap' : 'normal'};`;
                const spinner = preview.document.createElement('img');
                spinner.src = global.HOA_CONFIG.url_path_kit_images + 'processing.gif';
                spinner.width = 24;
                spinner.height = 24;
                spinner.alt = '';
                const message = preview.document.createElement('span');
                message.textContent = 'Preparing preview...';
                status.append(message, spinner);
                preview.document.body.replaceChildren(status);
                if (progressElement) {
                    const updateProgress = () => {
                        if (preview.closed || displayed) {
                            progressObserver?.disconnect();
                            return;
                        }
                        const text = progressElement.textContent.trim();
                        if (text) message.textContent = text;
                    };
                    progressObserver = new global.MutationObserver(updateProgress);
                    progressObserver.observe(progressElement, { childList: true, subtree: true, characterData: true });
                    updateProgress();
                }
                if (compact) {
                    preview.blur();
                    global.focus();
                }
            }
            return {
                show(url) {
                    progressObserver?.disconnect();
                    if (!preview || preview.closed) return false;
                    if (compact) {
                        const { width, height, left, top } = geometry({ portrait });
                        try {
                            preview.resizeTo(width, height);
                            preview.moveTo(left, top);
                        } catch (error) {
                            console.warn('Unable to resize or position preview window:', error);
                        }
                    }
                    preview.location.href = url;
                    displayed = true;
                    preview.focus();
                    return true;
                },
                closePending() {
                    progressObserver?.disconnect();
                    if (preview && !preview.closed && !displayed) preview.close();
                }
            };
        },
        open(url, options) {
            return global.open(url, '_blank', features(options));
        }
    };
})(window);
