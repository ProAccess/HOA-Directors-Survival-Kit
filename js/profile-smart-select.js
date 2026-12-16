(function (root) {
    function evaluateIsolatedLabel(label, column) {
        if (typeof label !== 'string') {
            throw new TypeError('Smart-select option labels must be strings.');
        }
        if (label.includes('`') || label.includes('\\') || label.includes('${')) {
            throw new Error('Unsupported smart-select label syntax in isolated context.');
        }
        if (/[{}]/.test(label.replace(/\{[^{}]+\}/g, ''))) {
            throw new Error('Unbalanced or nested braces in smart-select label in isolated context.');
        }
        return label.replace(/\{([^{}]+)\}/g, (match, expression) => {
            const text = expression.trim();
            if (/^\d+$/.test(text)) return String(Number(text));
            const columnIndex = /^_column\[(\d+)\]$/.exec(text);
            if (columnIndex) return String(column[Number(columnIndex[1])]);
            throw new Error('Unsupported smart-select label expression in isolated context: ' + expression);
        });
    }

    function build(fld_obj, parent_value, evaluateLabel) {
        const outerOptions = (fld_obj && fld_obj.options) ? fld_obj.options : {};
        let optionsToIterate;
        if (fld_obj && fld_obj.depends_on) {
            const key = (parent_value == null ? '' : parent_value.toString()).toLowerCase();
            const narrowed = outerOptions[key];
            optionsToIterate = (narrowed && typeof narrowed === 'object') ? narrowed : {};
        } else {
            optionsToIterate = outerOptions || {};
        }

        const _select_column = (outerOptions._select_column ?? 0);
        const convertBraceToTemplateFormat = (str) => str.replace(/\{([^}]+)\}/g, '${$1}');
        let _common_columns = [];
        let _column = [];
        const option_labels = outerOptions.option_labels ?? [];
        if (option_labels.length) {
            for (const o in option_labels) {
                const r = evaluateLabel
                    ? evaluateLabel(option_labels[o], _column)
                    : eval('`' + convertBraceToTemplateFormat(option_labels[o]) + '`');
                _column.push(r);
            }
            _common_columns.push(_column);
        }

        let _columns = [];
        _column = [];
        const opts = [];
        for (const opt in optionsToIterate) {
            if (opt === '_columns' || opt === '_select_column' || opt === '_record_column') continue;
            const entry = optionsToIterate[opt];
            if (typeof entry === 'string' || typeof entry === 'boolean') {
                opts.push(entry);
            } else if (typeof entry === 'object' && entry !== null && opt !== 'option_labels' && opt !== 'auto_fills') {
                _column = [opt];
                if (entry.option_labels !== undefined) {
                    for (const o in entry.option_labels) {
                        const r = evaluateLabel
                            ? evaluateLabel(entry.option_labels[o], _column)
                            : eval('`' + convertBraceToTemplateFormat(entry.option_labels[o]) + '`');
                        _column.push(r);
                    }
                    _columns.push(_column);
                } else {
                    _column = _column.concat(_common_columns.flat());
                    _columns.push(_column);
                }
                if (_column[_select_column] === undefined || _column[_select_column] === 0) {
                    opts[opt] = _column[0];
                } else {
                    opts.push(_column[_select_column > _column.length - 1 ? 0 : _select_column]);
                }
            }
        }

        try {
            fld_obj.options['_columns'] = _columns;
        } catch (e) {
            console.log("Note: 'select_smart' field is not configured for autofill/column-select. " + e);
        }
        fld_obj.opts = opts;
        return {opts: opts, _columns: _columns};
    }

    root.HOAProfileSmartSelect = Object.freeze({
        buildLegacy(field, parentValue) {
            return build(field, parentValue);
        },
        buildIsolated(field, parentValue) {
            return build(field, parentValue, evaluateIsolatedLabel);
        }
    });
})(window);
