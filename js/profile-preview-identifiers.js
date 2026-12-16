(function (root) {
    function encode(value) {
        if (typeof value !== 'string' || value.length === 0) {
            throw new TypeError('Profile preview identifiers require non-empty strings.');
        }
        return encodeURIComponent(value);
    }

    function create() {
        if (typeof root.crypto?.randomUUID !== 'function') {
            throw new Error('Secure UUID generation is required for profile preview identifiers.');
        }
        const prefix = 'hoa-profile-preview-' + root.crypto.randomUUID() + '-';
        return Object.freeze({
            profileControlName(fieldName) {
                return prefix + 'control-' + encode(fieldName);
            },
            profileControlId(fieldName) {
                return prefix + 'control-' + encode(fieldName);
            },
            profileSectionCollapseId(sectionKey) {
                return prefix + 'collapse-' + encode(sectionKey);
            },
            profileSectionId(sectionKey) {
                return prefix + 'section-' + encode(sectionKey);
            },
            profileMarkerId(markerPrefix, key) {
                const marker = encode(markerPrefix);
                return prefix + 'marker-' + marker.length + '-' + marker + '-' + encode(key);
            }
        });
    }

    root.HOAProfilePreviewIdentifiers = Object.freeze({create});
})(window);
