(function () {
    'use strict';
    const clone = value => JSON.parse(JSON.stringify(value));
    const identifier = /^[a-zA-Z_][a-zA-Z0-9_]*$/;
    let dialogNumber = 0;
    let helpNumber = 0;
    const controlHelp = {
        'Profile section': 'Choose the profile section whose fields you want to inspect or edit.',
        'Section hue (0–360; blank uses fallback)': 'Sets this section’s color hue from 0 to 360. Leave blank to use the fallback hue.',
        'Checkbox layout': 'Standard and Horizontal arrange the same checkbox choices differently. A single checkbox gives a yes/no value; multiple checkboxes allow multiple selections. Changing the layout does not change the choices or saved selections.',
        'Field type (read-only)': 'The stored field type determines how the profile collects and interprets this value. This type cannot be changed here.',
        'Side label': 'Text displayed beside the profile field.',
        'Input label / placeholder': 'Label or prompt shown on or near the input, depending on its field type.',
        'Help text (not evaluated)': 'Help shown to the person completing the profile. Expressions are checked when you review, but their results are not tested for every profile.',
        'Label alignment (blank: no explicit alignment)': 'Align the side label left, center, or right. Blank removes the field’s explicit alignment; inherited alignment is not consistent in the current form.',
        'Field width (blank: no explicit width)': 'Choose a predefined input width or Custom length. Blank removes the explicit field width.',
        'Custom width (px, em, rem, ch, or %)': 'Enter a non-negative number followed by px, em, rem, ch, or %, such as 25ch.',
        'Default value (read-only)': 'The initial value defined for this field. It cannot be changed here.',
        'Profile backup': 'Select a previous definition as the source for a text-only recovery draft. Nothing is restored until the draft is reviewed and saved.',
        'Definition identifier': 'Stable identifier for this template form definition. Existing identifiers cannot be changed.',
        'Title': 'Title shown for the template settings form.',
        'Description': 'Description shown to people using the template settings form.',
        'Formula reference': 'Choose a field, profile input, or table value to insert into an expression at the last expression cursor.',
        'Section label': 'Heading displayed for this form section.',
        'Section description': 'Optional explanatory text displayed with this section.',
        'New section identifier': 'Unique identifier used internally for the new section. Use letters, numbers, and underscores, beginning with a letter or underscore.',
        'New section label': 'Heading displayed for the new section. If blank, its identifier is used.',
        'Field label': 'Label displayed beside this template setting.',
        'Help': 'Help displayed for this template setting. Supported expressions may reference available settings or profile inputs.',
        'Default value': 'Starting value for this setting. Calculated fields use it only if the calculation is removed.',
        'Minimum': 'Lowest permitted value for this numeric setting. Leave blank for no minimum.',
        'Maximum': 'Highest permitted value for this numeric setting. Leave blank for no maximum.',
        'Calculation expression (blank for editable)': 'Calculate this field from other values, or leave blank so a user can enter it.',
        'Field section': 'Choose the section where this setting appears.',
        'New field identifier': 'Unique identifier used in expressions. Use letters, numbers, and underscores, beginning with a letter or underscore.',
        'New field label': 'Label displayed for the new setting. If blank, its identifier is used.',
        'New field type': 'Choose whether the new setting stores a number, text, or a yes/no value. Existing field types cannot be changed.',
        'Table label': 'Heading displayed for this table.',
        'Column label': 'Heading displayed for this table column.',
        'Column expression': 'Calculation applied to this column using available field and row references.',
        'Row label': 'Label displayed for this table row.',
        'Check expression': 'Expression that must evaluate to true for this validation check to pass.',
        'Check message': 'Message shown when this validation check does not pass.'
    };

    function node(tag, text, parent) {
        const element = document.createElement(tag);
        if (text !== null) element.textContent = text;
        if (parent) parent.appendChild(element);
        return element;
    }

    async function request(payload) {
        const base = String(window.HOA_CONFIG.url_base).replace(/\/+$/, '');
        const response = await hoaFetch(`${base}/docs_factory/utilities/form_definition_editor.php`, {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({...payload, csrf: window.HOA_AUTHOR_CATALOG_CSRF})
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.error || `Definition request failed (HTTP ${response.status}).`);
        return result;
    }

    function shell(title) {
        const focus = document.activeElement;
        const dialog = node('dialog', null);
        dialog.className = 'hoa-definition-editor';
        dialog.style.cssText = 'box-sizing:border-box;width:95vw;max-width:1300px;max-height:90vh;overflow:auto;padding:20px;border:2px solid #875000;border-radius:8px;';
        node('style', `
            .hoa-definition-editor .definition-toolbar {display:flex;gap:10px;flex-wrap:wrap;margin:12px 0;}
            .hoa-definition-editor .dialog-button {margin:0;white-space:normal;}
            .hoa-definition-editor .definition-group {border:1px solid #bbb;padding:12px;margin:12px 0;min-width:0;}
            .hoa-definition-editor .definition-group > legend {font-size:1.05rem;width:auto;padding:0 6px;}
            .hoa-definition-editor .definition-grid {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px 18px;}
            .hoa-definition-editor .definition-control label {display:flex;flex-direction:column;margin:0;font-weight:600;min-width:0;}
            .hoa-definition-editor .definition-control {position:relative;min-width:0;}
            .hoa-definition-editor .definition-control label {padding-right:26px;}
            .hoa-definition-editor .definition-help-button {position:absolute;right:2px;top:0;width:21px;height:21px;border:1px solid #666;border-radius:50%;background:#fff;color:#333;font-size:13px;font-weight:bold;line-height:18px;padding:0;cursor:pointer;}
            .hoa-definition-editor .definition-help-text {display:none;position:absolute;z-index:10;right:0;top:24px;width:min(320px,80vw);padding:9px 11px;background:#fff;border:1px solid #666;border-radius:4px;box-shadow:0 2px 6px #0003;font-weight:normal;}
            .hoa-definition-editor .definition-help-button:hover + .definition-help-text,
            .hoa-definition-editor .definition-help-button:focus-visible + .definition-help-text,
            .hoa-definition-editor .definition-help-button[aria-expanded="true"] + .definition-help-text {display:block;}
            .hoa-definition-editor .profile-section-heading {margin-top:10px;}
            .hoa-definition-editor .profile-section-appearance,
            .hoa-definition-editor .profile-field-properties {margin-top:10px;}
            .hoa-definition-editor .definition-control input,.hoa-definition-editor .definition-control select,.hoa-definition-editor .definition-control textarea,.hoa-definition-editor .definition-json {box-sizing:border-box;width:100%;padding:6px;border:1px solid #aaa;border-radius:4px;font-weight:400;}
            .hoa-definition-editor .definition-control textarea {min-height:75px;}
            .hoa-definition-editor pre {white-space:pre-wrap;overflow-wrap:anywhere;max-height:450px;overflow:auto;}
            .hoa-definition-editor .definition-json {min-height:300px;font-family:monospace;}
            .hoa-definition-editor .definition-preview {padding:12px;border:1px solid #ccc;}
            .hoa-definition-editor [role=status] {white-space:pre-wrap;}
            @media(max-width:700px){.hoa-definition-editor .definition-grid{grid-template-columns:1fr;}}
        `, dialog);
        const heading = node('h2', title, dialog);
        heading.id = `hoa-definition-editor-title-${++dialogNumber}`;
        dialog.setAttribute('aria-labelledby', heading.id);
        const toolbar = node('div', null, dialog);
        toolbar.className = 'definition-toolbar';
        const status = node('p', 'Changes are drafts until explicitly saved.', dialog);
        status.setAttribute('role', 'status');
        const body = node('div', null, dialog);
        dialog.addEventListener('focusin', event => event.stopPropagation());
        dialog.addEventListener('keydown', event => {
            event.stopPropagation();
            if (event.key === 'Escape') {
                event.preventDefault();
                if (dialog.dataset.saving !== 'true') dialog.close();
            }
        });
        dialog.addEventListener('close', () => {
            dialog.remove();
            if (focus?.isConnected) focus.focus();
        }, {once: true});
        function button(label, action, primary = false, parent = toolbar) {
            const button = node('button', label, parent);
            button.type = 'button';
            button.className = `dialog-button${primary ? ' button-default' : ''}`;
            button.addEventListener('click', async () => {
                button.disabled = true;
                try {
                    await action();
                } catch (error) {
                    status.textContent = error.message;
                    console.error('Form definition editor:', error);
                } finally {
                    button.disabled = false;
                }
            });
            return button;
        }
        document.body.appendChild(dialog);
        dialog.showModal();
        return {dialog, body, status, toolbar, button};
    }

    function control(parent, label, value, change, type = 'text', options = null, help = controlHelp[label]) {
        const container = node('div', null, parent);
        container.className = 'definition-control';
        const wrapper = node('label', label, container);
        const input = node(options ? 'select' : type === 'textarea' ? 'textarea' : 'input', null, wrapper);
        input.setAttribute('aria-label', label);
        if (options) {
            for (const option of options) {
                const item = node('option', option, input);
                item.value = option;
            }
        } else if (type !== 'textarea') input.type = type;
        input.value = value ?? '';
        input.addEventListener('input', () => change(input.value));
        if (help) {
            const button = node('button', '?', container);
            button.type = 'button';
            button.className = 'definition-help-button';
            button.setAttribute('aria-label', `About ${label}`);
            button.setAttribute('aria-expanded', 'false');
            const tip = node('span', help, container);
            tip.className = 'definition-help-text';
            tip.id = `hoa-definition-help-${++helpNumber}`;
            tip.setAttribute('role', 'tooltip');
            button.setAttribute('aria-describedby', tip.id);
            input.setAttribute('aria-describedby', tip.id);
            button.addEventListener('click', () => {
                button.setAttribute('aria-expanded', button.getAttribute('aria-expanded') === 'true' ? 'false' : 'true');
            });
        }
        return input;
    }

    function group(parent, label) {
        const fieldset = node('fieldset', null, parent);
        fieldset.className = 'definition-group';
        node('legend', label, fieldset);
        return fieldset;
    }

    function grid(parent) {
        const element = node('div', null, parent);
        element.className = 'definition-grid';
        return element;
    }

    function helpControl(parent, field, changed, label) {
        return control(parent, label, field.hlpMsg || '', value => {
            field.hlpMsg = value;
            changed();
        }, 'textarea');
    }

    function profileAdapter(source, initialDraft = source) {
        const original = clone(source);
        const draft = clone(initialDraft);
        const editableText = new Set(['label', 'placeholder', 'hlpMsg']);
        const widths = ['cf_size_tiny', 'cf_size_smallest', 'cf_size_smaller', 'cf_size_small',
            'cf_size_medium', 'cf_size_large', 'cf_size_larger', 'cf_size_largest'];
        const widthTypes = ['text', 'number', 'tel', 'email', 'url', 'textarea', 'select_smart', 'file'];
        const customWidth = /^\d+(\.\d+)?(px|em|rem|ch|%)$/;
        const own = (object, key) => Object.prototype.hasOwnProperty.call(object, key);
        const same = (left, right) => JSON.stringify(left) === JSON.stringify(right);
        function sections() {
            return Object.entries(draft).filter(([, value]) => value && typeof value === 'object' && !Array.isArray(value))
                .map(([id, value]) => ({
                    id, label: value.section_descrip || id,
                    properties: value,
                    fields: Object.entries(value).filter(([, field]) => field && typeof field === 'object' && typeof field.type === 'string')
                        .map(([fieldId, field]) => ({id: fieldId, properties: field}))
                }));
        }
        function review() {
            const changes = [];
            const errors = [];
            for (const sectionId of new Set([...Object.keys(original), ...Object.keys(draft)])) {
                const before = original[sectionId];
                const after = draft[sectionId];
                if (!before || !after || typeof before !== 'object' || typeof after !== 'object' ||
                    Array.isArray(before) || Array.isArray(after)) {
                    if (!same(before, after)) errors.push(`${sectionId}: section structure cannot be edited.`);
                    continue;
                }
                for (const fieldId of new Set([...Object.keys(before), ...Object.keys(after)])) {
                    if (fieldId === 'section_appearance' && own(before, fieldId) && own(after, fieldId) &&
                        before[fieldId] && after[fieldId] && typeof before[fieldId] === 'object' &&
                        typeof after[fieldId] === 'object' && !Array.isArray(before[fieldId]) && !Array.isArray(after[fieldId])) {
                        const oldAppearance = {...before[fieldId]};
                        const newAppearance = {...after[fieldId]};
                        const had = own(oldAppearance, 'section_hue');
                        const has = own(newAppearance, 'section_hue');
                        const oldHue = oldAppearance.section_hue;
                        const newHue = newAppearance.section_hue;
                        delete oldAppearance.section_hue;
                        delete newAppearance.section_hue;
                        if (!same(oldAppearance, newAppearance)) {
                            errors.push(`${sectionId}.section_appearance: other appearance properties cannot be edited.`);
                        }
                        if (had === has && same(oldHue, newHue)) continue;
                        if (sectionId === 'setup' || !had || typeof oldHue !== 'number' ||
                            (has && (!Number.isInteger(newHue) || newHue < 0 || newHue > 360))) {
                            errors.push(`${sectionId}.section_appearance.section_hue: enter a whole number from 0 to 360.`);
                        } else {
                            changes.push({section: sectionId, field: null, property: 'section_appearance.section_hue',
                                beforePresent: had, before: had ? oldHue : null, afterPresent: has, after: has ? newHue : null});
                        }
                        continue;
                    }
                    if (fieldId === 'section_hue') {
                        const had = own(before, fieldId);
                        const has = own(after, fieldId);
                        if (had === has && same(before[fieldId], after[fieldId])) continue;
                        if (sectionId === 'setup' || (had && typeof before[fieldId] !== 'number') ||
                            (has && (!Number.isInteger(after[fieldId]) || after[fieldId] < 0 || after[fieldId] > 360))) {
                            errors.push(`${sectionId}.section_hue: enter a whole number from 0 to 360.`);
                        } else {
                            changes.push({section: sectionId, field: null, property: fieldId,
                                beforePresent: had, before: had ? before[fieldId] : null,
                                afterPresent: has, after: has ? after[fieldId] : null});
                        }
                        continue;
                    }
                    const oldField = before[fieldId];
                    const newField = after[fieldId];
                    if (!oldField || !newField || typeof oldField !== 'object' || typeof newField !== 'object' ||
                        Array.isArray(oldField) || Array.isArray(newField) || typeof oldField.type !== 'string') {
                        if (!same(oldField, newField)) errors.push(`${sectionId}.${fieldId}: this property cannot be edited.`);
                        continue;
                    }
                    for (const key of new Set([...Object.keys(oldField), ...Object.keys(newField)])) {
                        if (own(oldField, key) === own(newField, key) && same(oldField[key], newField[key])) continue;
                        const textEditable = sectionId !== 'setup' && editableText.has(key) &&
                            (!own(oldField, key) || typeof oldField[key] === 'string') &&
                            (!own(newField, key) || typeof newField[key] === 'string');
                        const appearanceEditable = sectionId !== 'setup' &&
                            (!own(oldField, key) || typeof oldField[key] === 'string') &&
                            (!own(newField, key) || typeof newField[key] === 'string') &&
                            ((key === 'label_align' && (!own(newField, key) || ['left', 'center', 'right'].includes(newField[key]))) ||
                            (key === 'width' && widthTypes.includes(oldField.type) &&
                                (!own(newField, key) || widths.includes(newField[key]) || customWidth.test(newField[key]))));
                        const checkboxLayout = sectionId !== 'setup' && key === 'type' &&
                            ['checkbox', 'checkbox_h'].includes(oldField.type) &&
                            ['checkbox', 'checkbox_h'].includes(newField.type);
                        if (!textEditable && !appearanceEditable && !checkboxLayout) {
                            errors.push(`${sectionId}.${fieldId}.${key}: this property cannot be edited.`);
                        } else {
                            changes.push({section: sectionId, field: fieldId, property: key,
                                before: own(oldField, key) ? clone(oldField[key]) : null,
                                beforePresent: own(oldField, key), afterPresent: own(newField, key),
                                after: own(newField, key) ? clone(newField[key]) : null});
                        }
                    }
                }
            }
            return {valid: errors.length === 0, errors, changes};
        }
        return Object.freeze({sections, review, widths, widthTypes, customWidth, export: () => clone(draft)});
    }

    async function openProfile() {
        const result = await request({action: 'profile'});
        let adapter = profileAdapter(result.source);
        const ui = shell('Profile definition — inspection and local draft preview');
        node('p', 'Edit section hue, checkbox layout, and supported field text and appearance outside Setup. Defaults, Setup, options and other properties are read-only. Review checks help expression syntax, functions and field references, but does not test results or live-form behavior. Saving affects all users.', ui.body);
        const preview = node('div', null, ui.body);
        const editor = node('div', null, ui.body);
        let sections = adapter.sections();
        const invalidWidths = new Map();
        const invalidHues = new Map();
        let draftRevision = 0;
        let reviewedRevision = -1;
        let saving = false;
        let previewPanel = null;
        let previewGeneration = 0;
        function clearPreview() {
            previewGeneration++;
            if (previewPanel) {
                previewPanel.dispose();
                previewPanel = null;
            }
            preview.replaceChildren();
        }
        ui.dialog.addEventListener('close', clearPreview, {once: true});
        function changed() {
            draftRevision++;
            reviewedRevision = -1;
            ui.status.textContent = 'Local draft changed. Validate and review before relying on it.';
            clearPreview();
        }
        const picker = control(editor, 'Profile section', sections[0]?.id, render, 'text', sections.map(section => section.id));
        const properties = node('div', null, editor);
        function render() {
            properties.replaceChildren();
            const section = sections.find(item => item.id === picker.value);
            if (!section) return;
            node('h3', section.label, properties).className = 'profile-section-heading';
            const appearanceSettings = section.properties.section_appearance;
            const legacyHue = appearanceSettings?.section_hue;
            const hueTarget = legacyHue !== undefined && legacyHue !== null ? appearanceSettings : section.properties;
            const hue = hueTarget.section_hue;
            let appearanceJson;
            if (hue === undefined || typeof hue === 'number') {
                const hueInput = control(properties, 'Section hue (0–360; blank uses fallback)',
                    invalidHues.get(section.id) ?? (hue === undefined ? '' : String(hue)), value => {
                        if (value === '') {
                            delete hueTarget.section_hue;
                            invalidHues.delete(section.id);
                        } else if (/^\d+$/.test(value) && Number.isSafeInteger(Number(value)) && Number(value) <= 360) {
                            hueTarget.section_hue = Number(value);
                            invalidHues.delete(section.id);
                        } else {
                            invalidHues.set(section.id, value);
                        }
                        if (appearanceJson) appearanceJson.textContent = JSON.stringify(appearanceSettings, null, 2);
                        changed();
                    });
                hueInput.disabled = section.id === 'setup';
                if (hueTarget === appearanceSettings) {
                    node('p', 'This older definition stores its effective hue in section appearance. Clearing it uses the section hue or global default.', properties);
                }
            } else {
                node('p', 'Section hue has a non-numeric value and is preserved read-only.', properties);
            }
            const appearance = node('details', null, properties);
            appearance.className = 'profile-section-appearance';
            node('summary', 'Section appearance (read-only)', appearance);
            node('p', 'Stored section appearance only; effective values may also come from other section settings or defaults. The preview applies supported appearance settings.', appearance);
            if (Object.prototype.hasOwnProperty.call(section.properties, 'section_appearance')) {
                appearanceJson = node('pre', JSON.stringify(section.properties.section_appearance, null, 2), appearance);
            } else {
                node('p', 'No section appearance is defined.', appearance);
            }
            for (const {id, properties: field} of section.fields) {
                const box = group(properties, id);
                const fields = grid(box);
                if (['checkbox', 'checkbox_h'].includes(field.type)) {
                    const layout = control(fields, 'Checkbox layout', field.type, value => {
                        field.type = value;
                        changed();
                    }, 'text', ['checkbox', 'checkbox_h']);
                    layout.options[0].textContent = 'Standard';
                    layout.options[1].textContent = 'Horizontal';
                    layout.disabled = section.id === 'setup';
                } else {
                    control(fields, 'Field type (read-only)', field.type, () => {}).readOnly = true;
                }
                for (const [key, label] of [['label', 'Side label'], ['placeholder', 'Input label / placeholder'], ['hlpMsg', 'Help text (not evaluated)']]) {
                    if (field[key] !== undefined && typeof field[key] !== 'string') {
                        node('p', `${label}: preserved read-only (not text).`, fields);
                        continue;
                    }
                    const input = control(fields, label, field[key] ?? '', value => {field[key] = value; changed();},
                        key === 'hlpMsg' ? 'textarea' : 'text');
                    input.disabled = section.id === 'setup';
                }
                const readonly = section.id === 'setup';
                if (field.label_align === undefined || typeof field.label_align === 'string') {
                    const alignments = ['', 'left', 'center', 'right'];
                    if (field.label_align !== undefined && !alignments.includes(field.label_align)) alignments.push(field.label_align);
                    const alignment = control(fields, 'Label alignment (blank: no explicit alignment)', field.label_align ?? '', value => {
                        if (value === '') delete field.label_align;
                        else field.label_align = value;
                        changed();
                    }, 'text', alignments);
                    alignment.disabled = readonly;
                }
                if (adapter.widthTypes.includes(field.type) && (field.width === undefined || typeof field.width === 'string')) {
                    const widthKey = `${section.id}.${id}`;
                    const existing = field.width ?? '';
                    const hasCustom = invalidWidths.has(widthKey) || (existing && adapter.customWidth.test(existing));
                    const options = ['', ...adapter.widths, 'Custom length'];
                    if (existing && !adapter.widths.includes(existing) && !adapter.customWidth.test(existing)) options.push(existing);
                    const width = control(fields, 'Field width (blank: no explicit width)', hasCustom ? 'Custom length' : existing, value => {
                        invalidWidths.delete(widthKey);
                        if (value === 'Custom length') {
                            invalidWidths.set(widthKey, '');
                        } else if (value === '') {
                            delete field.width;
                        } else {
                            field.width = value;
                        }
                        changed();
                        render();
                    }, 'text', options);
                    width.disabled = readonly;
                    if (hasCustom) {
                        const custom = control(fields, 'Custom width (px, em, rem, ch, or %)', invalidWidths.get(widthKey) ?? existing, value => {
                            if (adapter.customWidth.test(value)) {
                                field.width = value;
                                invalidWidths.delete(widthKey);
                            } else {
                                invalidWidths.set(widthKey, value);
                            }
                            changed();
                        });
                        custom.disabled = readonly;
                    }
                }
                if (['string', 'number', 'boolean'].includes(typeof field.default_value)) {
                    control(fields, 'Default value (read-only)', String(field.default_value), () => {}).disabled = true;
                }
                const details = node('details', null, box);
                details.className = 'profile-field-properties';
                node('summary', 'All original properties (read-only)', details);
                node('pre', JSON.stringify(field, null, 2), details);
            }
        }
        ui.button('Validate and review changes', async () => {
            const review = adapter.review();
            const errors = [...review.errors, ...Array.from(invalidWidths.keys(), key => `${key}.width: enter a non-negative CSS length with px, em, rem, ch, or %.`),
                ...Array.from(invalidHues.keys(), key => `${key}.section_hue: enter a whole number from 0 to 360.`)];
            reviewedRevision = -1;
            clearPreview();
            const generation = previewGeneration;
            preview.className = 'definition-preview';
            node('h3', 'Local draft review', preview);
            if (errors.length) {
                const list = node('ul', null, preview);
                for (const error of errors) node('li', error, list);
                ui.status.textContent = 'Draft validation failed. Correct the listed issues.';
                return;
            }
            const submittedRevision = draftRevision;
            ui.status.textContent = 'Checking the draft against the current profile definition…';
            let checked;
            try {
                checked = await request({action: 'profile_validate', revision: result.revision, definition: adapter.export()});
            } catch (error) {
                if (submittedRevision !== draftRevision || generation !== previewGeneration || !ui.dialog.isConnected) return;
                throw error;
            }
            if (submittedRevision !== draftRevision || generation !== previewGeneration || !ui.dialog.isConnected) return;
            if (!Array.isArray(checked.changes)) throw new Error('Invalid profile draft validation response.');
            clearPreview();
            node('h3', 'Server-checked draft review', preview);
            if (!checked.changes.length) node('p', 'No changes to supported properties.', preview);
            for (const change of checked.changes) {
                const box = group(preview, [change.section, change.field, change.property].filter(part => part !== null).join(' / '));
                node('p', `Before: ${change.beforePresent ? JSON.stringify(change.before) : '(not present)'}`, box);
                node('p', `After: ${change.afterPresent ? JSON.stringify(change.after) : '(not present)'}`, box);
            }
            reviewedRevision = submittedRevision;
            ui.status.textContent = `Supported edits validated: ${checked.changes.length} change(s). Help expression results and live-form behavior were not tested.`;
        });
        ui.button('Preview local draft', () => {
            if (invalidWidths.size || invalidHues.size) {
                ui.status.textContent = 'Correct invalid custom widths or hues before previewing.';
                return;
            }
            clearPreview();
            preview.className = 'definition-preview';
            previewPanel = window.HOAProfilePreviewPanel.mount(preview, adapter.export(), {
                fetch: window.hoaFetch,
                csrf: window.HOA_AUTHOR_CATALOG_CSRF,
                registry: window.HOA_CONFIG.educationalOrganizations
            });
            ui.status.textContent = 'Profile renderer preview. Sample values are temporary; no profile or files are saved.';
        });
        ui.button('Inspect complete draft JSON', () => {
            clearPreview();
            node('pre', JSON.stringify(adapter.export(), null, 2), preview);
        });
        ui.button('Load backup into draft', async () => {
            if (saving) return;
            const requestedRevision = draftRevision;
            const generation = previewGeneration;
            const response = await request({action: 'profile_backups'});
            if (saving || !ui.dialog.isConnected || draftRevision !== requestedRevision || generation !== previewGeneration) return;
            if (!Array.isArray(response.backups)) throw new Error('Invalid backup list.');
            clearPreview();
            node('h3', 'Load backup text into draft', preview);
            node('p', 'Only eligible text is copied onto the current definition. Loading replaces your current draft; saving still requires review and confirmation.', preview);
            if (!response.backups.length) {
                node('p', 'No profile backups are available.', preview);
                return;
            }
            const choices = response.backups.map(item => item.id);
            const select = control(preview, 'Profile backup', choices[0], () => {}, 'text', choices);
            ui.button('Load selected backup', async () => {
                if (!window.confirm('Replace this local draft with eligible text from the selected backup? Nothing is saved yet.')) return;
                const submitted = draftRevision;
                const recoveryGeneration = previewGeneration;
                const recovered = await request({action: 'profile_recovery', backup: select.value, revision: result.revision});
                if (saving || !ui.dialog.isConnected || draftRevision !== submitted || recoveryGeneration !== previewGeneration) return;
                if (!recovered.definition || !Array.isArray(recovered.changes) || !Array.isArray(recovered.skipped)) throw new Error('Invalid recovery response.');
                adapter = profileAdapter(result.source, recovered.definition);
                sections = adapter.sections();
                invalidWidths.clear();
                invalidHues.clear();
                changed();
                render();
                if (recovered.skipped.length) {
                    node('h3', 'Backup items not restored', preview);
                    const list = node('ul', null, preview);
                    for (const item of recovered.skipped) node('li', item, list);
                }
                ui.status.textContent = `Backup text loaded into draft only; ${recovered.skipped.length} item(s) not restored. Validate and review before saving.`;
            }, false, preview);
        });
        ui.button('Save profile definition', async () => {
            if (saving) return;
            if (reviewedRevision !== draftRevision) throw new Error('Validate and review the current draft before saving.');
            if (!window.confirm('Save these profile-form changes for all users? A backup will be kept.')) return;
            saving = true;
            ui.dialog.dataset.saving = 'true';
            ui.toolbar.inert = true;
            editor.inert = true;
            preview.inert = true;
            try {
                await request({action: 'profile_save', revision: result.revision, definition: adapter.export()});
                ui.dialog.close();
                window.alert('Profile definition saved. Reload open profile pages to use the changes.');
            } finally {
                saving = false;
                delete ui.dialog.dataset.saving;
                ui.toolbar.inert = false;
                editor.inert = false;
                preview.inert = false;
            }
        }, true);
        ui.button('Close without saving', () => {if (!saving) ui.dialog.close();});
        render();
    }

    async function openTemplate(folder, yamlFile, onSaved) {
        const payload = {folder, yaml_file: yamlFile};
        const loaded = await request({...payload, action: 'describe'});
        const ui = shell('Template form definition');
        let draft = clone(loaded.definition);
        const original = loaded.exists ? clone(loaded.definition) : null;
        let editRevision = 0;
        let saving = false;
        let expressionTarget = null;
        ui.dialog.addEventListener('keydown', event => {
            if (saving) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);
        ui.dialog.addEventListener('cancel', event => {if (saving) event.preventDefault();});
        const profile = {};
        for (const [id, input] of Object.entries(draft.inputs)) {
            profile[id] = window.fields?.[id]?.value ?? input.default_value;
            if (profile[id] === '') profile[id] = input.default_value;
        }
        node('p', 'Authors edit definitions only in their own workspace. Saving changes the definition immediately for every publication using it—not just this Properties draft. Existing identifiers and field types are protected because templates may reference them. Cancel discards unsaved definition edits.', ui.body);
        const preview = node('div', null, ui.body);
        const editor = node('div', null, ui.body);
        // Deferred: visual controls for advanced structural edits currently handled through draft JSON.
        const jsonDetails = node('details', null, ui.body);
        node('summary', 'Advanced JSON draft — inspect / import / export', jsonDetails);
        const json = control(jsonDetails, 'Definition JSON draft', '', () => {}, 'textarea', null,
            'Inspect or edit the complete draft as JSON. Use Import JSON to apply changes to the visual draft; saving still requires validation.');
        json.className = 'definition-json';
        function changed() {
            editRevision++;
            ui.status.textContent = 'Definition draft changed. Validate and preview before saving.';
        }
        function edit(parent, label, object, key, type = 'text', options = null, help = controlHelp[label]) {
            const input = control(parent, label, object[key], value => {
                if (type === 'number') {
                    if (value === '') delete object[key];
                    else object[key] = Number(value);
                } else object[key] = value;
                changed();
            }, type, options, help);
            if (type === 'textarea' && /expression/i.test(label)) {
                input.addEventListener('focus', () => {expressionTarget = input;});
            }
            return input;
        }
        function reorder(parent, list, index, label) {
            const bar = node('div', null, parent);
            bar.className = 'definition-toolbar';
            for (const [text, offset] of [['Move up', -1], ['Move down', 1]]) {
                const button = ui.button(`${text}: ${label}`, () => {
                    const next = index + offset;
                    [list[index], list[next]] = [list[next], list[index]];
                    if (list === draft.fields) {
                        const order = new Map(draft.fields.map((field, position) => [field.id, position]));
                        for (const section of draft.sections) section.fields?.sort((a, b) => order.get(a) - order.get(b));
                    }
                    changed();
                    render();
                }, false, bar);
                button.disabled = index + offset < 0 || index + offset >= list.length;
            }
        }
        function defaultControl(parent, field, key = 'default_value') {
            control(parent, 'Default value', JSON.stringify(field[key]), value => {
                try {
                    field[key] = field.type === 'text' ? value : JSON.parse(value);
                    changed();
                } catch (error) {
                    field[key] = value;
                    changed();
                    ui.status.textContent = 'Use a number or true / false for this default.';
                }
            });
            if (field.type === 'text') parent.lastElementChild.querySelector('input').value = field[key] ?? '';
        }
        function render() {
            editor.replaceChildren();
            const metadata = grid(group(editor, 'Definition'));
            const id = edit(metadata, 'Definition identifier', draft, 'id');
            id.readOnly = !!original;
            edit(metadata, 'Title', draft, 'title');
            edit(metadata, 'Description', draft, 'description', 'textarea');
            const references = Array.from(new Set([
                ...Object.keys(draft.inputs), ...draft.fields.map(field => field.id),
                ...draft.tables.flatMap(table => [
                    ...table.columns.map(column => `ROW_${column.id}`),
                    ...table.rows.flatMap(row => table.columns.map(column => `${row.id}_${column.id}`))
                ])
            ])).sort();
            const reference = control(metadata, 'Formula reference', references[0] || '', () => {}, 'text', references);
            ui.button('Insert selected reference', () => {
                if (!expressionTarget?.isConnected) throw new Error('First place the cursor in a calculation or check expression.');
                expressionTarget.setRangeText(reference.value, expressionTarget.selectionStart, expressionTarget.selectionEnd, 'end');
                expressionTarget.dispatchEvent(new Event('input'));
                expressionTarget.focus();
            }, false, metadata);
            node('p', 'Select a formula reference here, then insert it at the last expression cursor. Allowed functions: ifThen, hasText, min, max, round, ceil. ROW_ references apply only inside table expressions. Identifiers remain stable after saving.', metadata);
            const sections = group(editor, 'Sections and ordering');
            if (!draft.sections) {
                draft.sections = [
                    {id: 'assumptions', label: 'Assumptions', fields: draft.fields.map(field => field.id)},
                    ...draft.tables.map(table => ({id: table.id, label: table.label, table: table.id}))
                ];
            }
            draft.sections.forEach((section, index) => {
                const box = group(sections, section.id);
                const fields = grid(box);
                edit(fields, 'Section label', section, 'label');
                edit(fields, 'Section description', section, 'description', 'textarea');
                node('p', section.table ? `Table: ${section.table}` : `Fields: ${section.fields.join(', ')}`, box);
                reorder(box, draft.sections, index, section.id);
            });
            const addSection = grid(sections);
            const sectionId = control(addSection, 'New section identifier', '', () => {});
            const sectionLabel = control(addSection, 'New section label', '', () => {});
            ui.button('Add section', () => {
                if (!identifier.test(sectionId.value) || draft.sections.some(item => item.id === sectionId.value)) throw new Error('Enter a unique section identifier.');
                draft.sections.push({id: sectionId.value, label: sectionLabel.value || sectionId.value, fields: []});
                changed();
                render();
            }, false, sections);
            const fieldsBox = group(editor, 'Fields');
            draft.fields.forEach((field, index) => {
                const details = node('details', null, fieldsBox);
                node('summary', `${field.label} (${field.id})`, details);
                const fields = grid(details);
                edit(fields, 'Field label', field, 'label');
                helpControl(fields, field, changed, 'Help');
                node('p', `Identifier: ${field.id}; type: ${field.type}`, details);
                if (!field.sum) {
                    defaultControl(fields, field);
                    if (field.expression) node('p', 'The default is used only if this field is made editable by clearing its calculation.', details);
                }
                if (field.type === 'number') {
                    edit(fields, 'Minimum', field, 'min', 'number');
                    edit(fields, 'Maximum', field, 'max', 'number');
                }
                if (!field.sum) {
                    const expression = control(fields, 'Calculation expression (blank for editable)', field.expression || '', value => {
                        if (value.trim()) field.expression = value;
                        else {
                            delete field.expression;
                            if (!Object.hasOwn(field, 'default_value')) field.default_value = field.type === 'number' ? 0 : field.type === 'boolean' ? false : '';
                        }
                        changed();
                    }, 'textarea');
                    expression.addEventListener('focus', () => {expressionTarget = expression;});
                } else node('p', `Aggregate: ${field.sum.table}.${field.sum.column} (preserved; edit in advanced JSON)`, details);
                const section = draft.sections.find(item => item.fields?.includes(field.id));
                control(fields, 'Field section', section?.id || '', value => {
                    for (const item of draft.sections) if (item.fields) item.fields = item.fields.filter(id => id !== field.id);
                    draft.sections.find(item => item.id === value).fields.push(field.id);
                    changed();
                }, 'text', draft.sections.filter(item => item.fields).map(item => item.id));
                reorder(details, draft.fields, index, field.id);
            });
            const addFields = grid(fieldsBox);
            const fieldId = control(addFields, 'New field identifier', '', () => {});
            const fieldLabel = control(addFields, 'New field label', '', () => {});
            const fieldType = control(addFields, 'New field type', 'number', () => {}, 'text', ['number', 'text', 'boolean']);
            ui.button('Add field', () => {
                if (!identifier.test(fieldId.value) || draft.fields.some(field => field.id === fieldId.value) || Object.hasOwn(draft.inputs, fieldId.value)) throw new Error('Enter a unique field identifier.');
                const section = draft.sections.find(item => item.fields);
                if (!section) throw new Error('Add a field section first.');
                draft.fields.push({id: fieldId.value, label: fieldLabel.value || fieldId.value, type: fieldType.value,
                    default_value: fieldType.value === 'number' ? 0 : fieldType.value === 'boolean' ? false : ''});
                section.fields.push(fieldId.value);
                changed();
                render();
            }, false, fieldsBox);
            const facts = group(editor, 'Profile inputs and sample data');
            node('p', 'Sample values affect only this preview. Input identifiers and declarations remain preserved in the advanced JSON draft.', facts);
            for (const [id, input] of Object.entries(draft.inputs)) {
                control(facts, id, String(profile[id] ?? input.default_value), value => {
                    profile[id] = input.type === 'number' ? Number(value) : input.type === 'boolean' ? value === 'true' : value;
                    changed();
                }, 'text', input.type === 'boolean' ? ['true', 'false'] : null,
                'Sample profile input used for this preview only. Changing it does not change the saved profile or input definition.');
            }
            const tables = group(editor, 'Tables');
            for (const table of draft.tables) {
                const details = node('details', null, tables);
                node('summary', `${table.label} (${table.id})`, details);
                edit(details, 'Table label', table, 'label');
                for (const column of table.columns) {
                    const fields = grid(group(details, `Column: ${column.id}`));
                    edit(fields, 'Column label', column, 'label');
                    if (column.expression) edit(fields, 'Column expression', column, 'expression', 'textarea');
                }
                for (const row of table.rows) {
                    const fields = grid(group(details, `Row: ${row.id}`));
                    edit(fields, 'Row label', row, 'label');
                    for (const column of table.columns) {
                        if (!column.expression && !column.row_expression) edit(fields, column.label, row, column.id,
                            column.type === 'number' ? 'number' : 'text', null, 'Value stored for this row and column in the template definition.');
                        if (column.row_expression) edit(fields, `${column.label} expression`, row, column.row_expression, 'textarea',
                            null, 'Calculation for this row and column using the available formula references.');
                    }
                }
            }
            const checks = group(editor, 'Validation checks');
            draft.checks.forEach((check, index) => {
                const fields = grid(group(checks, `Check ${index + 1}`));
                edit(fields, 'Check expression', check, 'expression', 'textarea');
                edit(fields, 'Check message', check, 'message');
            });
            ui.button('Add validation check', () => {
                draft.checks.push({expression: 'true', message: 'New validation check.'});
                changed();
                render();
            }, false, checks);
            json.value = JSON.stringify(draft, null, 2);
        }
        ui.button('Refresh JSON from visual draft', () => {json.value = JSON.stringify(draft, null, 2);}, false, jsonDetails);
        ui.button('Import JSON into visual draft', () => {
            const imported = JSON.parse(json.value);
            if (!imported || !Array.isArray(imported.fields) || !Array.isArray(imported.tables) ||
                !Array.isArray(imported.checks) || !imported.inputs || typeof imported.inputs !== 'object') {
                throw new Error('Import a complete settings definition with inputs, fields, tables, and checks.');
            }
            draft = imported;
            changed();
            render();
        }, false, jsonDetails);
        ui.button('Download draft JSON', () => {
            const url = URL.createObjectURL(new Blob([JSON.stringify(draft, null, 2)], {type: 'application/json'}));
            const link = node('a', null);
            link.href = url;
            link.download = 'template-settings-draft.json';
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        }, false, jsonDetails);
        ui.button('Validate and preview', async () => {
            const revision = editRevision;
            const result = await request({...payload, action: 'validate', definition: draft, profile});
            if (!ui.dialog.isConnected || editRevision !== revision) return;
            preview.replaceChildren();
            node('h3', 'Calculated sample values', preview);
            node('pre', JSON.stringify(result.values, null, 2), preview);
            ui.status.textContent = `Valid definition. ${result.checks.length} calculation checks passed. Defaults and existing saved publication values were also checked.`;
        });
        ui.button('Open form preview', async () => {
            const revision = editRevision;
            await request({...payload, action: 'validate', definition: draft, profile});
            if (!ui.dialog.isConnected || editRevision !== revision) return;
            HOATemplateSettingsPreview.previewDefinition(folder, yamlFile, clone(draft), clone(profile));
        });
        ui.button('Load previous saved definition into draft', async () => {
            const result = await request({...payload, action: 'previous'});
            draft = result.definition;
            changed();
            render();
            ui.status.textContent = 'Previous definition loaded into draft only. Validate before saving.';
        });
        ui.button('Save definition', async () => {
            if (saving) return;
            if (!window.confirm('Save this definition immediately for all publications using it? Publication Properties must then be cancelled and reopened. A previous-version backup will be kept.')) return;
            saving = true;
            editor.inert = true;
            jsonDetails.inert = true;
            try {
                await request({...payload, action: 'save', definition: draft, profile, revision: loaded.revision, definition_file: loaded.file});
                onSaved();
                ui.dialog.close();
            } finally {
                saving = false;
                editor.inert = false;
                jsonDetails.inert = false;
            }
        }, true);
        ui.button('Cancel', () => {if (!saving) ui.dialog.close();});
        render();
    }

    window.HOAFormDefinitionEditor = Object.freeze({
        openTemplate, openProfile, profileAdapter,
        previewValues(folder, yamlFile, definition, profile, draft) {
            return request({action: 'validate', folder, yaml_file: yamlFile, definition, profile, draft});
        }
    });
})();
