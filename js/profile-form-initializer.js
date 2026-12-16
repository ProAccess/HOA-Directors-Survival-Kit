(function (root) {
    function initialize(formsdata, fields, sectionNames, buildSmartSelectFieldOpts) {
        if (formsdata.appearance === undefined) {
            Object.defineProperty(formsdata, 'appearance', {value: {}});
        }

        for (const sectionKey in formsdata) {
            const section = formsdata[sectionKey];
            Object.defineProperty(section, 'section_key', {value: sectionKey});
            sectionNames.push(sectionKey);
            Object.defineProperty(section, '_section_hue', {
                value: (section.section_appearance.section_hue ?? section.section_hue)
                    ?? formsdata.setup.setup.default_appearance.default_section_hue ?? 1
            });
            Object.defineProperty(section, '_section_background_img', {
                value: (section.section_appearance.section_background_img ?? section.section_background_img)
                    ?? formsdata.setup.setup.default_appearance?.default_section_background_img
            });
            Object.defineProperty(section, '_section_color', {
                value: (section.section_appearance.section_color ?? section.section_color)
                    ?? formsdata.setup.setup.default_appearance.default_section_color
            });

            const sectionRows = [];
            let row = [];
            for (const fieldKey in section) {
                if (fieldKey.startsWith('section') || fieldKey.startsWith('setup') || fieldKey.startsWith('_')) continue;
                const field = section[fieldKey];
                fields[fieldKey] = field;
                const options = field.options ?? [];
                field.value = field.default_value ?? '';
                const labelWidth = (field.label_width ?? section.section_appearance?.section_default_label_width)
                    ?? formsdata.setup.setup.default_appearance.default_label_width ?? '150px';
                const labelAlign = (field.label_align ?? section.section_default_label_align)
                    ?? formsdata.setup.setup.default_appearance.default_label_align ?? 'left';

                if (Object.keys(options).length > 0) {
                    let opts = [];
                    if (field.type === 'select_smart') {
                        const parent = field.depends_on ? (section[field.depends_on] ?? fields[field.depends_on]) : null;
                        const parentValue = parent && parent.value ? parent.value
                            : parent && parent.default_value ? parent.default_value : '';
                        opts = buildSmartSelectFieldOpts(field, parentValue).opts;
                    }
                    field.opts = opts;
                }

                section._rows = [];
                const item = {
                    fldname: fieldKey,
                    fld: field,
                    labelWidth,
                    labelAlign,
                    row_share_width: field.row_share_width
                };
                if (field.starts_new_group === true && row.length > 0) {
                    sectionRows.push(row);
                    row = [];
                }
                row.push(item);
            }
            if (row.length > 0) sectionRows.push(row);
            section._rows = sectionRows;
        }
    }

    function initializeIsolated(definition) {
        if (!definition || typeof definition !== 'object' || Array.isArray(definition)) {
            throw new TypeError('An isolated profile definition must be an object.');
        }
        if (typeof root.HOAProfileSmartSelect?.buildIsolated !== 'function') {
            throw new Error('The isolated smart-select builder is unavailable.');
        }
        const formsdata = JSON.parse(JSON.stringify(definition));
        const fields = Object.create(null);
        const sectionNames = [];
        initialize(formsdata, fields, sectionNames, root.HOAProfileSmartSelect.buildIsolated);
        return {formsdata, fields, sectionNames};
    }

    root.HOAProfileFormInitializer = Object.freeze({initialize, initializeIsolated});
})(window);
