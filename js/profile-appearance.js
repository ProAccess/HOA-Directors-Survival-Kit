(function (root) {
    const safeWords = new Set([
        'linear-gradient', 'hsl', 'hsla', 'rgb', 'rgba', 'solid', 'dashed', 'dotted',
        'double', 'none', 'transparent', 'black', 'white', 'gray', 'grey',
        'red', 'green', 'blue', 'top', 'bottom', 'left', 'right', 'to',
        'px', 'pt', 'em', 'rem', 'deg'
    ]);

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

    function safeCss(component, text) {
        const result = substituteIsolated(component, text);
        const withoutColors = result.replace(/#[0-9a-fA-F]{3,8}\b/g, '');
        if (!/^[a-zA-Z0-9\s#.,()%+-]*$/.test(result) ||
            withoutColors.includes('#') ||
            (withoutColors.match(/[a-zA-Z][a-zA-Z-]*/g) || []).some(word => !safeWords.has(word.toLowerCase()))) {
            throw new Error('Unsupported profile preview appearance CSS.');
        }
        return result;
    }

    function validateDefinition(definition) {
        const defaults = definition?.setup?.setup?.default_appearance;
        if (!defaults || typeof defaults !== 'object' || Array.isArray(defaults)) {
            throw new Error('Profile preview appearance defaults are unavailable.');
        }
        const validateLength = (value, label) => {
            if (value !== undefined && (typeof value !== 'string' ||
                !/^\d+(?:\.\d+)?(?:px|em|rem|ch|%)$/.test(value))) {
                throw new Error('Unsupported profile preview ' + label + '.');
            }
        };
        const validateAlign = value => {
            if (value !== undefined && !['left', 'right', 'center'].includes(value)) {
                throw new Error('Unsupported profile preview label alignment.');
            }
        };
        validateLength(defaults.default_label_width, 'label width');
        validateAlign(defaults.default_label_align);
        for (const [sectionName, section] of Object.entries(definition)) {
            if (!section || typeof section !== 'object' || Array.isArray(section) ||
                !section.section_appearance || typeof section.section_appearance !== 'object' ||
                Array.isArray(section.section_appearance)) {
                throw new Error('Invalid profile preview section appearance: ' + sectionName);
            }
            const appearance = section.section_appearance;
            const hue = appearance.section_hue ?? section.section_hue ?? defaults.default_section_hue ?? 1;
            if (!Number.isInteger(hue) || hue < 0 || hue > 360) {
                throw new Error('Profile section hue must be a whole number from 0 to 360.');
            }
            const component = {section_hue: hue};
            for (const key of ['section_background_img', 'section_border', 'section_border_top',
                'section_border_right', 'section_border_bottom', 'section_border_left']) {
                for (const value of [appearance[key], section[key], defaults['default_' + key]]) {
                    if (value !== undefined && value !== null) safeCss(component, value);
                }
            }
            validateLength(appearance.section_default_label_width, 'label width');
            validateAlign(section.section_default_label_align);
            for (const [name, field] of Object.entries(section)) {
                if (!field || typeof field !== 'object' || Array.isArray(field) || !field.type) continue;
                validateLength(field.label_width, 'label width');
                validateAlign(field.label_align);
                if (field.width !== undefined &&
                    (typeof field.width !== 'string' ||
                     !/^(?:cf_size_(?:tiny|smallest|smaller|small|medium|large|larger|largest)|\d+(?:\.\d+)?(?:px|em|rem|ch|%))$/.test(field.width))) {
                    throw new Error('Unsupported profile preview field width: ' + name);
                }
            }
        }
    }

    root.HOAProfileAppearance = Object.freeze({substituteIsolated, safeCss, validateDefinition});
})(window);
