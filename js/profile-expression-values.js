(function (root) {
    function fieldValue(field) {
        if (!field || typeof field !== 'object') return field;
        if ((field.type === 'checkbox' || field.type === 'checkbox_h') &&
            field.options && typeof field.options === 'object' && !Array.isArray(field.options)) {
            const options = Object.keys(field.options);
            if (options.length === 1) return field.options[options[0]] === true;
            return {...field.options};
        }
        return 'value' in field ? field.value : field;
    }

    root.HOAProfileExpressionValues = Object.freeze({fieldValue});
})(window);
