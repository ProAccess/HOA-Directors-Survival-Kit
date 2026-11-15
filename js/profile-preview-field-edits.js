(function (root) {
    function create(data, registry) {
        if (!data || !data.fields || typeof data.fields !== 'object') {
            throw new TypeError('Profile preview field edits require isolated fields.');
        }
        if (typeof root.HOAEducationalOrgFieldEdits?.create !== 'function') {
            throw new Error('Educational organization field editing is unavailable.');
        }
        const fields = data.fields;
        const handleEdit = root.HOAEducationalOrgFieldEdits.create(registry);
        return Object.freeze({
            handleProfileFieldEdit(name) {
                if (typeof name !== 'string' || !Object.prototype.hasOwnProperty.call(fields, name)) {
                    throw new Error('Edited field does not belong to this profile preview.');
                }
                return handleEdit(fields, name);
            }
        });
    }

    root.HOAProfilePreviewFieldEdits = Object.freeze({create});
})(window);
