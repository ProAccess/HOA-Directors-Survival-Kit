(function (root) {
    function create(definition, options) {
        const callbacks = ['fetch', 'getSections', 'onValidationChange', 'onCompleteness',
            'onHelpUpdated', 'onError', 'onDebug', 'notify', 'showProof'];
        if (!options || callbacks.some(name => typeof options[name] !== 'function') ||
            typeof options.csrf !== 'string' || !options.csrf ||
            !options.registry || typeof options.registry !== 'object' || Array.isArray(options.registry)) {
            throw new TypeError('Profile preview services require explicit callbacks, CSRF and organization registry.');
        }
        const names = ['HOAProfilePreviewFoundation', 'HOAProfilePreviewHelp', 'HOAProfilePreviewValidation',
            'HOAProfilePreviewRecheck', 'HOAProfilePreviewProof', 'HOAProfilePreviewActions',
            'HOAProfilePreviewFieldEdits'];
        if (names.some(name => typeof root[name]?.create !== 'function')) {
            throw new Error('Profile preview services are unavailable.');
        }
        const foundation = root.HOAProfilePreviewFoundation.create(definition);
        const data = foundation.data;
        const actions = root.HOAProfilePreviewActions.create(data, {notify: options.notify});
        const edits = root.HOAProfilePreviewFieldEdits.create(data, options.registry);
        const help = root.HOAProfilePreviewHelp.create(data, {fetch: options.fetch, updated: options.onHelpUpdated});
        const validation = root.HOAProfilePreviewValidation.create(data, {
            fetch: options.fetch, csrf: options.csrf, timeoutMs: options.timeoutMs,
            onChange: options.onValidationChange, onError: error => options.onError(error, 'validation')
        });
        const proof = root.HOAProfilePreviewProof.create(data, {
            fetch: options.fetch, csrf: options.csrf, timeoutMs: options.timeoutMs,
            onError: error => options.onError(error, 'proof')
        });
        const recheck = root.HOAProfilePreviewRecheck.create(data, {
            getSections: options.getSections,
            getValidation: validation.getProfileComponentValidation,
            isValidationCurrent: validation.isProfileComponentValidationCurrent,
            onResult: options.onCompleteness,
            onError: error => options.onError(error, 'recheck')
        });
        let disposed = false;

        async function showProfileSectionVerified(section) {
            try {
                const result = await proof.render(section);
                if (disposed || (result.status === 'ready' && !proof.isResultCurrent(section, result))) {
                    return {status: 'stale'};
                }
                if (result.status === 'ready') options.showProof(section, result.html);
                return result;
            } catch (error) {
                if (disposed) return {status: 'stale'};
                options.onError(error, 'proof');
                return {status: 'error'};
            }
        }

        return {
            data,
            methods: {
                ...foundation.methods,
                ...actions,
                handleProfileFieldEdit: edits.handleProfileFieldEdit,
                readProfileFieldHelp: help.readProfileFieldHelp,
                getProfileComponentValidation: validation.getProfileComponentValidation,
                isProfileComponentValidationCurrent: validation.isProfileComponentValidationCurrent,
                recheckProfileAfterSectionValidation: recheck.recheckProfileAfterSectionValidation,
                recheckProfileAfterFieldValidation: recheck.recheckProfileAfterFieldValidation,
                showProfileSectionVerified,
                logProfileDebug: options.onDebug,
                reportProfileSmartSelectRefreshError(component, error) {
                    options.onError(error, 'smart-select');
                }
            },
            refreshHelp() {
                help.refresh();
            },
            dispose() {
                if (disposed) return;
                disposed = true;
                recheck.dispose();
                proof.dispose();
                validation.dispose();
                help.dispose();
            }
        };
    }

    root.HOAProfilePreviewServices = Object.freeze({create});
})(window);
