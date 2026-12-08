// Resolve educational organizations from the server-configured registry.
(function (window) {
    const KEY_ID = 'HOA_EDU_ID';
    const registry = window.HOA_CONFIG && window.HOA_CONFIG.educationalOrganizations;
    // Pages that load this script without the registry partial skip capture.
    if (!registry) return;
    const fieldNames = [...new Set(['edu_id', ...Object.values(registry).flatMap(Object.keys)])];
    if (typeof window.HOAEducationalOrgFieldEdits?.create !== 'function') {
        throw new Error('Educational organization field editing is unavailable.');
    }
    const handleFieldEdit = window.HOAEducationalOrgFieldEdits.create(registry);
    let urlId = '';
    let rememberedId = '';

    function normalize(value) {
        return String(value ?? '').trim().toLowerCase();
    }

    function isKnown(id) {
        return Object.prototype.hasOwnProperty.call(registry, id);
    }

    function readStoredId() {
        try {
            const id = normalize(window.localStorage.getItem(KEY_ID));
            if (id && !isKnown(id)) {
                console.warn('ed-org: ignoring unknown stored edu_id:', id);
                return '';
            }
            return id;
        } catch (error) {
            console.warn('ed-org: cannot read browser storage; using this page only', error);
            return rememberedId;
        }
    }

    function captureFromUrl() {
        const params = new URLSearchParams(window.location.search);
        urlId = '';
        if (!params.has('edu_id')) return false;
        const id = normalize(params.get('edu_id'));
        if (!isKnown(id)) {
            console.warn('ed-org: ignoring unknown edu_id in URL:', id);
            return false;
        }
        urlId = id;
        rememberedId = id;
        try {
            window.localStorage.setItem(KEY_ID, id);
        } catch (error) {
            console.warn('ed-org: cannot remember edu_id; using this page only', error);
        }
        return true;
    }

    function getStored() {
        const id = readStoredId();
        if (id === 'null') return { id: '' };
        return { id, ...(id ? registry[id] : {}) };
    }

    function applyToFields(fieldsObj, profileData) {
        for (const key of fieldNames) {
            if (!Object.prototype.hasOwnProperty.call(fieldsObj, key)) {
                fieldsObj[key] = { value: '', type: 'text' };
            }
            // Profile loads must not inherit organization values from the previous profile.
            if (profileData !== undefined) {
                const saved = profileData[key];
                fieldsObj[key].value = saved && typeof saved === 'object'
                    ? (saved.value ?? '') : (saved ?? '');
            }
        }

        let id;
        if (profileData === undefined) {
            id = urlId || readStoredId() || window.HOA_CONFIG.defaults.edu_id;
            if (!isKnown(id)) {
                throw new Error('ed-org: default edu_id is not in the organization registry: ' + id);
            }
        } else {
            // A saved profile without a known edu_id is unlinked; keep its saved values exactly.
            id = (urlId === 'null' ? '' : urlId) || normalize(fieldsObj.edu_id.value);
            if (id === 'null' || !isKnown(id)) return;
        }
        fieldsObj.edu_id.value = id === 'null' ? '' : id;
        for (const key of fieldNames) {
            if (key !== 'edu_id') fieldsObj[key].value = '';
        }
        for (const [key, value] of Object.entries(registry[id])) {
            fieldsObj[key].value = value;
        }
    }

    function clearStored() {
        urlId = '';
        rememberedId = '';
        try {
            window.localStorage.removeItem(KEY_ID);
        } catch (error) {
            console.warn('ed-org: cannot clear browser storage', error);
        }
    }

    captureFromUrl();
    window.hoaEdOrgCapture = { captureFromUrl, applyToFields, handleFieldEdit, clearStored, getStored };
})(window);
