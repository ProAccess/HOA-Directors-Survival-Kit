// Shared helper to capture educational organization params from URL and store/apply them.
(function (window) {
    const KEY_NAME = 'HOA_EDU_ORG_NAME';
    const KEY_ABBREV = 'HOA_EDU_ORG_ABBREV';

    function sanitize(val, opts = {}) {
        if (!val) return '';
        let v = String(val).trim();
        // Strip wrapping quotes if present
        if ((v.startsWith('"') && v.endsWith('"')) || (v.startsWith("'") && v.endsWith("'"))) {
            v = v.substring(1, v.length - 1).trim();
        }
        const { min = 2, max = 100 } = opts;
        if (v.length < min || v.length > max) return '';
        return v;
    }

    function captureFromUrl() {
        try {
            const params = new URLSearchParams(window.location.search);
            let stored = false;

            if (params.has('edu_org')) {
                const name = sanitize(params.get('edu_org'), { min: 2, max: 120 });
                if (name) {
                    localStorage.setItem(KEY_NAME, name);
                    stored = true;
                }
            }

            if (params.has('edu_org_abbrev')) {
                const abbrev = sanitize(params.get('edu_org_abbrev'), { min: 2, max: 20 });
                if (abbrev) {
                    localStorage.setItem(KEY_ABBREV, abbrev);
                    stored = true;
                }
            }

            return stored;
        } catch (err) {
            console.error('ed-org capture: failed to parse URL params', err);
            return false;
        }
    }

    function getStored() {
        return {
            name: localStorage.getItem(KEY_NAME) || '',
            abbrev: localStorage.getItem(KEY_ABBREV) || ''
        };
    }

    function applyToFields(fieldsObj) {
        if (!fieldsObj) return;
        const { name, abbrev } = getStored();

        if (name && fieldsObj.edu_org && !fieldsObj.edu_org.value) {
            fieldsObj.edu_org.value = name;
        }
        if (abbrev && fieldsObj.edu_org_abbrev && !fieldsObj.edu_org_abbrev.value) {
            fieldsObj.edu_org_abbrev.value = abbrev;
        }

        // Fallback defaults: if both fields are still empty after URL/localStorage apply,
        // use configured defaults from server-side config.
        const orgIsEmpty = !(fieldsObj.edu_org && fieldsObj.edu_org.value && String(fieldsObj.edu_org.value).trim());
        const abbrevIsEmpty = !(fieldsObj.edu_org_abbrev && fieldsObj.edu_org_abbrev.value && String(fieldsObj.edu_org_abbrev.value).trim());
        if (orgIsEmpty && abbrevIsEmpty) {
            const defaultOrg = sanitize(window?.HOA_CONFIG?.defaults?.edu_org, { min: 2, max: 120 });
            const defaultAbbrev = sanitize(window?.HOA_CONFIG?.defaults?.edu_org_abbrev, { min: 2, max: 20 });

            if (defaultOrg && fieldsObj.edu_org) {
                fieldsObj.edu_org.value = defaultOrg;
            }
            if (defaultAbbrev && fieldsObj.edu_org_abbrev) {
                fieldsObj.edu_org_abbrev.value = defaultAbbrev;
            }

            if ((defaultOrg || defaultAbbrev) && typeof Logger !== 'undefined' && Logger.debug) {
                Logger.debug('ed-org defaults applied from config', {
                    appliedEduOrg: !!defaultOrg,
                    appliedEduOrgAbbrev: !!defaultAbbrev,
                    eduOrg: defaultOrg || '',
                    eduOrgAbbrev: defaultAbbrev || ''
                });
            }
        }
    }

    function clearStored() {
        localStorage.removeItem(KEY_NAME);
        localStorage.removeItem(KEY_ABBREV);
    }

    // Auto-capture on script load
    const storedFromUrl = captureFromUrl();
    const { name: _storedName, abbrev: _storedAbbrev } = getStored();
    if (typeof Logger !== 'undefined' && Logger.debug) {
        Logger.debug('ed-org capture init', {
            capturedFromUrl: storedFromUrl,
            storedNamePresent: !!_storedName,
            storedAbbrevPresent: !!_storedAbbrev
        });
    }

    // Expose a small API
    window.hoaEdOrgCapture = {
        captureFromUrl,
        applyToFields,
        clearStored,
        getStored
    };
})(window);
