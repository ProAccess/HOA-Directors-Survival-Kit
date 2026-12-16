(function (root) {
    function create(registry) {
        if (!registry || typeof registry !== 'object' || Array.isArray(registry)) {
            throw new TypeError('An educational organization registry is required.');
        }
        const fieldNames = [...new Set(['edu_id', ...Object.values(registry).flatMap(Object.keys)])];

        return function handleFieldEdit(fields, name) {
            if (name === 'edu_id' || !fieldNames.includes(name) || !fields.edu_id) return false;
            const id = String(fields.edu_id.value ?? '').trim().toLowerCase();
            if (!Object.prototype.hasOwnProperty.call(registry, id)) return false;
            const edited = String(fields[name]?.value ?? '');
            if (edited === String(registry[id][name] ?? '')) return false;
            fields.edu_id.value = '';
            for (const key of fieldNames) {
                if (key !== 'edu_id' && fields[key] &&
                    !Object.prototype.hasOwnProperty.call(fields[key], 'placeholder')) {
                    fields[key].value = '';
                }
            }
            return true;
        };
    }

    root.HOAEducationalOrgFieldEdits = Object.freeze({create});
})(window);
