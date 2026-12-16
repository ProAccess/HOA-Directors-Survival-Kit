(function (root) {
    function create(data, options) {
        if (!data || !data.fields || !data.formsdata) {
            throw new TypeError('Profile preview help requires isolated fields and definitions.');
        }
        if (typeof options?.fetch !== 'function' || typeof options?.updated !== 'function') {
            throw new TypeError('Profile preview help requires fetch and update functions.');
        }
        if (typeof root.HOAProfileHelp?.create !== 'function' ||
            typeof root.HOAProfileExpressionValues?.fieldValue !== 'function' ||
            typeof root.HOATemplateBalancedExpressions?.find !== 'function') {
            throw new Error('Profile preview help dependencies are unavailable.');
        }

        const help = root.HOAProfileHelp.create({
            fieldValue: root.HOAProfileExpressionValues.fieldValue,
            parse: root.HOATemplateBalancedExpressions.find,
            author: () => true,
            fetch: options.fetch,
            updated: options.updated
        });
        const fields = data.fields;
        const definitions = data.formsdata;
        return Object.freeze({
            readProfileFieldHelp(text) {
                return help.read(text, fields, definitions);
            },
            refresh() {
                help.refresh([fields], definitions);
            },
            dispose() {
                help.dispose();
            }
        });
    }

    root.HOAProfilePreviewHelp = Object.freeze({create});
})(window);
