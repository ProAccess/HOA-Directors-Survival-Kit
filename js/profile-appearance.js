(function (root) {
    function substituteIsolated(component, text) {
        if (typeof text !== 'string') {
            throw new TypeError('Profile appearance must be a string.');
        }
        if (/[{}]/.test(text.replace(/\{[^{}]*\}/g, ''))) {
            throw new Error('Unbalanced or nested braces in profile appearance.');
        }
        return text.replace(/\{([^{}]*)\}/g, (match, expression) => {
            if (expression !== 'section_hue') {
                throw new Error('Unsupported profile appearance expression: ' + expression);
            }
            const hue = component.section_hue;
            if (typeof hue !== 'number' || !Number.isInteger(hue) || hue < 0 || hue > 360) {
                throw new Error('Profile section hue must be a whole number from 0 to 360.');
            }
            return String(hue);
        });
    }

    root.HOAProfileAppearance = Object.freeze({substituteIsolated});
})(window);
