(function (root) {
    function create(data, options) {
        if (!data || !data.fields || typeof data.fields !== 'object') {
            throw new TypeError('Profile preview validation requires isolated fields.');
        }
        if (typeof options?.fetch !== 'function' || typeof options?.onChange !== 'function' ||
            typeof options?.onError !== 'function' || typeof options?.csrf !== 'string' || !options.csrf) {
            throw new TypeError('Profile preview validation requires fetch, status, error and CSRF dependencies.');
        }
        if (typeof root.HOAProfileValidation?.create !== 'function' ||
            typeof root.HOAProfileExpressionValues?.fieldValue !== 'function') {
            throw new Error('Profile preview validation dependencies are unavailable.');
        }
        const fields = data.fields;
        const coordinator = root.HOAProfileValidation.create({
            snapshot: () => Object.fromEntries(Object.entries(fields).map(([name, field]) =>
                [name, root.HOAProfileExpressionValues.fieldValue(field) ?? ''])),
            context: () => Object.fromEntries(Object.entries(fields).map(([name, field]) =>
                [name, Object.prototype.hasOwnProperty.call(field, 'errCheck')
                    ? {type: field.type, errCheck: field.errCheck} : {type: field.type}])),
            request: (input, signal) => options.fetch('/docs_factory/utilities/form_definition_editor.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                signal,
                body: JSON.stringify({
                    action: 'profile_preview_validation',
                    csrf: options.csrf,
                    fields: input.context,
                    values: input.values
                })
            }),
            onChange: options.onChange,
            onError: options.onError,
            timeoutMs: options.timeoutMs
        });
        return Object.freeze({
            getProfileComponentValidation() {
                const current = coordinator.current();
                return current.status === 'ready' ? Promise.resolve(current) : coordinator.validate();
            },
            isProfileComponentValidationCurrent(state) {
                return coordinator.current() === state;
            },
            invalidate: coordinator.invalidate,
            dispose: coordinator.dispose
        });
    }

    root.HOAProfilePreviewValidation = Object.freeze({create});
})(window);
