(function (window) {
    'use strict';
    const config = window.HOA_WORKSPACE_BOOTSTRAP;
    const mode = config.mode;
    const account = String(config.account || 'guest');
    const prefix = `hoa.workspace.v1:${account}:${mode}:`;
    const modeKey = `hoa.workspace.v1:${account}:mode`;
    const pending = new Map();
    const preferences = new Set([
        'editorSideBySide', 'editorShowLineNumbers', 'hoaSearchDialogPosition',
        'useSymfonyProcessing', 'templateHelperLastTab'
    ]);
    function storageFor(key) {
        return preferences.has(key) || key.startsWith('publicationVariant_') || key === 'skipAuthorModeConfirmation' ||
            (mode === 'author' && key === 'hoakit_validated_templates_author') ? localStorage : sessionStorage;
    }
    function storageKey(key) {
        if (preferences.has(key)) return key;
        if (key === 'editorOpenRequest' || key === 'legalPackagesReturnContext') {
            return `hoa.handoff:${account}:${key}`;
        }
        return prefix + key;
    }
    function remembersAuthorProfile(key) {
        return mode === 'author' && key === 'lastSelectedTestProfile';
    }
    let transitioning = false;
    let profileBaseline = null;
    function profileFingerprint(data = typeof fields !== 'undefined' ? fields : {}) {
        return JSON.stringify(Object.entries(data)
            .filter(([key, field]) => !key.startsWith('pub_') && field && typeof field === 'object' && 'value' in field)
            .map(([key, field]) => [key, field.value,
                (field.type === 'checkbox' || field.type === 'checkbox_h') ? field.options : null]));
    }

    // This document keeps running until a navigation commits; its cancelled
    // requests must not be reported as failures.
    let leaving = false;
    function leave(href) {
        leaving = true;
        window.location.replace(href);
    }
    window.addEventListener('pagehide', () => { leaving = true; });
    window.addEventListener('pageshow', (event) => { if (event.persisted) leaving = false; });

    const entry = new URL(window.location.href);
    if (!entry.searchParams.has('hoa_mode')) {
        const remembered = sessionStorage.getItem(modeKey);
        entry.searchParams.set('hoa_mode', remembered === 'author' ? 'author' : mode);
        if (remembered === 'author' && mode !== 'author') {
            leave(entry.href);
        } else {
            window.history.replaceState(window.history.state, '', entry.href);
        }
    }
    sessionStorage.setItem(modeKey, entry.searchParams.get('hoa_mode'));

    window.HOAWorkspaceStorage = Object.freeze({
        getItem(key) {
            if (key === 'isAuthorMode') return String(mode === 'author');
            const value = storageFor(key).getItem(storageKey(key));
            if (!remembersAuthorProfile(key)) return value;
            if (value !== null) {
                if (localStorage.getItem(storageKey(key)) === null) {
                    localStorage.setItem(storageKey(key), value);
                }
                return value;
            }
            const remembered = localStorage.getItem(storageKey(key));
            if (remembered !== null) sessionStorage.setItem(storageKey(key), remembered);
            return remembered;
        },
        setItem(key, value) {
            if (key === 'isAuthorMode') {
                if (String(value) !== String(mode === 'author')) {
                    throw new Error('Use the confirmed workspace mode switch to change mode.');
                }
                return;
            }
            storageFor(key).setItem(storageKey(key), String(value));
            if (remembersAuthorProfile(key)) localStorage.setItem(storageKey(key), String(value));
        },
        removeItem(key) {
            if (key !== 'isAuthorMode') {
                storageFor(key).removeItem(storageKey(key));
                if (remembersAuthorProfile(key)) localStorage.removeItem(storageKey(key));
            }
        }
    });

    function isApplicationUrl(url) {
        return url.origin === window.location.origin &&
            /^\/(?:pages|docs_factory\/utilities)\/[^?#]+\.php$/.test(url.pathname);
    }

    function association() {
        const active = typeof fields !== 'undefined' && fields?.assn_ID?.value;
        if (active && active !== '(Not yet determined)') return String(active);
        return String(window.HOAWorkspaceStorage.getItem('assn_ID') ||
            (mode === 'normal' ? config.association : '') || '');
    }

    function urlForMode(input, requestedMode = mode) {
        const url = new URL(input, window.location.href);
        if (isApplicationUrl(url)) {
            url.searchParams.set('hoa_mode', requestedMode);
            url.searchParams.set('hoa_context', '1');
            url.searchParams.set('hoa_account', account);
            if (association()) url.searchParams.set('hoa_assn', association());
        }
        return url.href;
    }

    function headersForMode(requestedMode = mode, initial = {}, associationId = association()) {
        const headers = new Headers(initial);
        headers.set('X-HOA-Mode', requestedMode);
        headers.set('X-HOA-Context', '1');
        headers.set('X-HOA-Account', account);
        if (associationId === null) headers.delete('X-HOA-Association');
        else if (associationId) headers.set('X-HOA-Association', associationId);
        return headers;
    }

    function track(operation, mustSucceed = false) {
        pending.set(operation, mustSucceed);
        operation.then(() => pending.delete(operation), () => pending.delete(operation));
        return operation;
    }

    window.hoaRequestUrl = urlForMode;
    window.hoaRequestHeaders = function () {
        return Object.fromEntries(headersForMode());
    };
    window.hoaFetch = function (input, {associationId, ...options} = {}) {
        const url = new URL(typeof input === 'string' || input instanceof URL ? input : input.url, window.location.href);
        if (!isApplicationUrl(url)) return window.fetch(input, options);
        if (transitioning) return Promise.reject(new Error('Workspace is changing. Wait for the page to reload.'));
        const headers = headersForMode(mode, options.headers || (input instanceof Request ? input.headers : {}), associationId);
        const method = String(options.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
        return track(window.fetch(input, {...options, headers}), !['GET', 'HEAD'].includes(method));
    };
    window.hoaAjax = function (options) {
        if (transitioning) return Promise.reject(new Error('Workspace is changing. Wait for the page to reload.'));
        const method = String(options.method || options.type || 'GET').toUpperCase();
        return track(window.jQuery.ajax({...options, headers: {...options.headers, ...window.hoaRequestHeaders()}}), !['GET', 'HEAD'].includes(method));
    };
    window.hoaOpenRequest = function (request, method, url, async = true) {
        if (transitioning) throw new Error('Workspace is changing. Wait for the page to reload.');
        request.open(method, url, async);
        for (const [key, value] of Object.entries(window.hoaRequestHeaders())) request.setRequestHeader(key, value);
        if (async) {
            track(new Promise((resolve) => request.addEventListener('loadend',
                () => resolve({ok: request.status >= 200 && request.status < 400}), {once: true})), !['GET', 'HEAD'].includes(method.toUpperCase()));
        }
    };

    window.HOAWorkspace = Object.freeze({
        mode,
        isLeaving() {
            return leaving;
        },
        async responseError(response, action) {
            if (response.headers.get('Content-Type')?.includes('application/json')) {
                const data = await response.json().catch(error => {
                    console.error('Could not read workspace error response:', error);
                    return null;
                });
                const reason = data?.message || data?.error;
                if (typeof reason === 'string' && reason.trim()) return new Error(reason);
            }
            return new Error(`${action} (HTTP ${response.status}). ${response.status === 403
                ? 'The server refused the request. If reloading does not help, contact the site administrator.'
                : 'Reload the page and try again. If the problem persists, contact the site administrator.'}`);
        },
        markProfileBaseline(data) {
            profileBaseline = profileFingerprint(data);
        },
        hasProfileChanges() {
            return profileBaseline !== null && profileFingerprint() !== profileBaseline;
        },
        profileFingerprint() {
            return profileFingerprint();
        },
        async validate(author) {
            const requestedMode = author ? 'author' : 'normal';
            const response = await window.fetch('/docs_factory/utilities/sync_author_mode.php', {
                method: 'POST',
                headers: headersForMode(requestedMode)
            });
            const result = await response.json();
            if (!response.ok || !result.success || result.isAuthorMode !== author) {
                throw new Error(result.error || 'Could not validate workspace mode. Reload the application.');
            }
            return true;
        },
        async switchMode(author, {discardProfile = false} = {}) {
            if (transitioning) throw new Error('A workspace switch is already in progress.');
            transitioning = true;
            try {
                const inFlight = [...pending];
                const results = await Promise.allSettled(inFlight.map(([operation]) => operation));
                if (results.some((result, index) => inFlight[index][1] &&
                    (result.status === 'rejected' || result.value?.ok === false))) {
                    throw new Error('A pending operation failed. Resolve its error before switching modes.');
                }
                await this.validate(author);
                if (this.hasProfileChanges() && !discardProfile) {
                    throw new Error('Save your profile changes before switching, or use the mode toggle to discard them explicitly.');
                }
                const nextMode = author ? 'author' : 'normal';
                const next = new URL(window.location.href);
                next.searchParams.set('hoa_mode', nextMode);
                sessionStorage.setItem(modeKey, nextMode);
                window.location.assign(next.href);
            } catch (error) {
                transitioning = false;
                throw error;
            }
        }
    });

    window.addEventListener('storage', (event) => {
        if (event.key !== 'hoa.logout') return;
        for (let index = sessionStorage.length - 1; index >= 0; index--) {
            const key = sessionStorage.key(index);
            if (key.startsWith('hoa.workspace.v1:') || key.startsWith('hoa.handoff:')) sessionStorage.removeItem(key);
        }
        leave('/pages/login.php');
    });
})(window);
