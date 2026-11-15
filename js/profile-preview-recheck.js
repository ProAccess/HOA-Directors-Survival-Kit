(function (root) {
    function create(data, options) {
        if (!data?.formsdata || !Array.isArray(data.sectionNames) || data.sectionNames[0] !== 'setup') {
            throw new TypeError('Profile preview recheck requires isolated definitions and section names.');
        }
        if (typeof options?.getSections !== 'function' ||
            typeof options?.getValidation !== 'function' ||
            typeof options?.isValidationCurrent !== 'function' ||
            typeof options?.onResult !== 'function' || typeof options?.onError !== 'function') {
            throw new TypeError('Profile preview recheck requires section, validation, result and error callbacks.');
        }
        let disposed = false;
        let revision = 0;
        let verifiedOnce = false;

        async function recheck() {
            if (disposed) throw new Error('Profile preview recheck instance has been disposed.');
            const currentRevision = ++revision;
            try {
                const state = await options.getValidation();
                if (disposed || currentRevision !== revision) return {status: 'stale'};
                if (state?.status !== 'ready' || !options.isValidationCurrent(state)) return {status: 'stale'};
                const sections = options.getSections();
                if (!Array.isArray(sections) || sections.length !== data.sectionNames.length ||
                    sections.some((section, index) =>
                        section?.section_key !== data.sectionNames[index] ||
                        section.section !== data.formsdata[data.sectionNames[index]] ||
                        typeof section.applySectionValidation !== 'function')) {
                    throw new Error('Profile preview cannot verify its rendered sections.');
                }
                let complete = true;
                for (let index = 1; index < sections.length; index++) {
                    if (disposed || currentRevision !== revision || !options.isValidationCurrent(state)) {
                        return {status: 'stale'};
                    }
                    const count = sections[index].applySectionValidation(state.results, true);
                    if (!Number.isInteger(count) || count < 0) {
                        throw new Error('Profile preview section returned an invalid error count.');
                    }
                    if (count > 0) complete = false;
                }
                if (disposed || currentRevision !== revision || !options.isValidationCurrent(state)) {
                    return {status: 'stale'};
                }
                if (complete) verifiedOnce = true;
                const result = {status: 'ready', complete};
                options.onResult(result);
                return result;
            } catch (error) {
                if (disposed || currentRevision !== revision) return {status: 'stale'};
                options.onError(error);
                return {status: 'error'};
            }
        }

        return Object.freeze({
            recheckProfileAfterSectionValidation: recheck,
            recheckProfileAfterFieldValidation() {
                if (disposed) throw new Error('Profile preview recheck instance has been disposed.');
                return verifiedOnce ? recheck() : Promise.resolve({status: 'skipped'});
            },
            dispose() {
                disposed = true;
                revision++;
            }
        });
    }

    root.HOAProfilePreviewRecheck = Object.freeze({create});
})(window);
