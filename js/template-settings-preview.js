(function () {
    'use strict';
    const initializationVersions = new WeakMap();
    const publicationStates = new WeakMap();

    function element(tag, text, parent) {
        const node = document.createElement(tag);
        if (text !== null) node.textContent = text;
        if (parent) parent.appendChild(node);
        return node;
    }

    async function request(folder, payload) {
        const base = String(window.HOA_CONFIG.url_base).replace(/\/+$/, '');
        const response = await hoaFetch(`${base}/docs_factory/utilities/template_settings_preview.php`, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({folder, ...payload})
        });
        const result = await response.json();
        if (!response.ok || !result.success) throw new Error(result.error || `Settings preview failed (HTTP ${response.status}).`);
        return result;
    }

    function profileSnapshot(definition) {
        const profile = {};
        for (const id of Object.keys(definition.inputs)) {
            const field = window.fields?.[id];
            const value = field && typeof field === 'object' && 'value' in field ? field.value : field;
            if (value !== '' && value !== undefined && value !== null) profile[id] = value;
        }
        return profile;
    }

    function clearRuntime() {
        for (const id of Object.keys(window.fields || {})) {
            if (!id.startsWith('pub_setting_')) continue;
            delete window.fields[id];
            if (window._fullTemplateData) delete window._fullTemplateData[id];
            if (window._symphonyRuntimeVars) delete window._symphonyRuntimeVars[id];
        }
    }

    function open(folder, definition, state) {
        const previousFocus = document.activeElement;
        const profile = state.profile || profileSnapshot(definition);
        const dialog = element('dialog', null);
        dialog.className = 'hoa-settings-preview';
        dialog.style.cssText = 'box-sizing:border-box;width:95vw;max-width:1400px;max-height:90vh;overflow:auto;padding:20px;border:2px solid #875000;border-radius:8px;';
        element('style', `
            .hoa-settings-preview .settings-section {margin:20px 0;padding:16px;border:1px solid #c8c8c8;border-radius:6px;min-width:0;}
            .hoa-settings-preview .settings-section h3 {margin:0 0 8px;font-size:1.2rem;}
            .hoa-settings-preview .settings-grid {display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px 24px;}
            .hoa-settings-preview .settings-field {display:flex;flex-direction:column;min-width:0;}
            .hoa-settings-preview .settings-field label {display:block;min-height:0;margin:auto 0 4px;line-height:1.4;font-weight:600;}
            .hoa-settings-preview .settings-field input,
            .hoa-settings-preview .settings-field output {display:block;box-sizing:border-box;width:100%;min-height:40px;padding:8px 10px;border:1px solid #aaa;border-radius:4px;line-height:1.4;}
            .hoa-settings-preview output {background:#f2f4f6;color:#24292e;font-variant-numeric:tabular-nums;}
            .hoa-settings-preview .settings-field output {border-color:#d0d5da;}
            .hoa-settings-preview .settings-help {margin:4px 0 0;color:#505860;font-size:.85rem;}
            .hoa-settings-preview .settings-formulas {margin-top:12px;font-size:.85rem;}
            .hoa-settings-preview .settings-formulas dd {overflow-wrap:anywhere;margin:0 0 12px;}
            .hoa-settings-preview .settings-scroll {max-width:100%;overflow-x:auto;}
            .hoa-settings-preview table {margin:0;font-size:.85rem;}
            .hoa-settings-preview th {vertical-align:middle;}
            .hoa-settings-preview td {vertical-align:middle;text-align:right;}
            .hoa-settings-preview td input {width:90px;box-sizing:border-box;}
            .hoa-settings-preview td output {display:block;padding:4px;min-width:75px;}
            .hoa-settings-preview .settings-legend {font-size:.85rem;color:#505860;}
            .hoa-settings-preview .dialog-button {margin:0;white-space:normal;}
            @media (max-width:700px) {
                .hoa-settings-preview .settings-grid {grid-template-columns:minmax(0,1fr);}
                .hoa-settings-preview .settings-field label {min-height:0;}
                .hoa-settings-preview .settings-section {padding:12px;}
            }
        `, dialog);
        const title = element('h2', definition.title, dialog);
        title.id = 'hoa-settings-preview-title';
        dialog.setAttribute('aria-labelledby', title.id);
        element('p', definition.description, dialog);
        element('p', state.previewOnly
            ? 'Isolated form-definition preview using sample profile values. No values or definitions are saved here.'
            : 'Uses a snapshot of the current profile. Apply returns your changes to Publication Properties; its Save commits them. Cancel in either dialog discards its pending changes.', dialog);
        const controls = element('div', null, dialog);
        controls.style.cssText = 'display:flex;gap:12px;flex-wrap:wrap;margin-bottom:12px;';
        const calculate = element('button', 'Calculate Preview', controls);
        const reset = element('button', 'Restore Definition Defaults', controls);
        const apply = element('button', 'Apply to Publication Properties', controls);
        const close = element('button', 'Cancel', controls);
        for (const button of [calculate, reset, apply, close]) {
            button.type = 'button';
            button.className = 'dialog-button';
        }
        apply.classList.add('button-default');
        apply.hidden = !!state.previewOnly;
        const status = element('p', 'Enter assumptions, then calculate.', dialog);
        status.setAttribute('role', 'status');
        const form = element('div', null, dialog);
        const inputs = new Map();
        const outputs = new Map();
        const helpNodes = new Map();
        let revision = 0;
        let busy = false;
        let defaults = {};

        function formula(field) {
            return field.expression || (field.sum ? `Sum of ${field.sum.table}.${field.sum.column}` : field.row_expression ? 'Profile-dependent applicability' : '');
        }

        function fieldControl(field, id, parent, label) {
            if (field.expression || field.sum || field.row_expression) {
                const output = element('output', 'Not calculated', parent);
                output.id = `hoa-settings-field-${id}`;
                output.title = formula(field);
                output.setAttribute('aria-label', label);
                output.setAttribute('aria-live', 'off');
                outputs.set(id, output);
                return;
            }
            const input = element('input', null, parent);
            input.id = `hoa-settings-field-${id}`;
            input.setAttribute('aria-label', label);
            input.title = 'Editable assumption. Apply, then Save Publication Properties to use it in generated documents.';
            input.type = field.type === 'boolean' ? 'checkbox' : field.type === 'number' ? 'number' : 'text';
            if (field.type === 'number') input.step = 'any';
            if (field.min !== undefined) input.min = field.min;
            if (field.max !== undefined) input.max = field.max;
            input.addEventListener('input', () => {
                for (const pair of definition.percentage_pairs || []) {
                    if (!pair.includes(id) || input.value === '' || !input.validity.valid) continue;
                    const other = inputs.get(pair.find(fieldId => fieldId !== id));
                    other.value = String(Number((100 - input.valueAsNumber).toFixed(10)));
                }
                revision++;
                for (const output of outputs.values()) output.textContent = 'Needs recalculation';
                for (const help of helpNodes.values()) {
                    if (help.dynamic) help.node.textContent = 'Help needs recalculation.';
                }
                status.textContent = 'Draft changed. Calculate Preview to refresh results.';
            });
            inputs.set(id, input);
        }

        element('p', 'White controls are editable assumptions. Shaded values are calculated. Formula details are available at the end of each section.', form).className = 'settings-legend';
        function explanations(fields, parent) {
            const calculated = fields.filter(field => formula(field));
            if (!calculated.length) return;
            const details = element('details', null, parent);
            details.className = 'settings-formulas';
            element('summary', 'How calculated', details);
            const list = element('dl', null, details);
            for (const field of calculated) {
                element('dt', field.label, list);
                element('dd', formula(field), list);
            }
        }
        function renderFields(fields, parent) {
            const grid = element('div', null, parent);
            grid.className = 'settings-grid';
            for (const field of fields) {
                const wrapper = element('div', null, grid);
                wrapper.className = 'settings-field';
                const label = element('label', field.label, wrapper);
                label.htmlFor = `hoa-settings-field-${field.id}`;
                fieldControl(field, field.id, wrapper, field.label);
                if (field.hlpMsg) {
                    const help = element('p', field.hlpMsg.includes('{') ? 'Calculating help…' : field.hlpMsg, wrapper);
                    help.className = 'settings-help';
                    help.id = `hoa-settings-help-${field.id}`;
                    wrapper.querySelector('input,output').setAttribute('aria-describedby', help.id);
                    helpNodes.set(field.id, {node: help, dynamic: field.hlpMsg.includes('{')});
                }
            }
            explanations(fields, parent);
        }
        function renderTable(table, parent) {
            const scroll = element('div', null, parent);
            scroll.className = 'settings-scroll';
            scroll.tabIndex = 0;
            scroll.setAttribute('role', 'region');
            scroll.setAttribute('aria-label', `${table.label} (scroll horizontally for all columns)`);
            const tableNode = element('table', null, scroll);
            tableNode.className = 'table table-bordered table-sm';
            element('caption', table.label, tableNode);
            const head = element('tr', null, element('thead', null, tableNode));
            element('th', 'Component', head).scope = 'col';
            for (const column of table.columns) element('th', column.label, head).scope = 'col';
            const body = element('tbody', null, tableNode);
            for (const row of table.rows) {
                const tr = element('tr', null, body);
                element('th', row.label, tr).scope = 'row';
                for (const column of table.columns) {
                    fieldControl(column, `${row.id}_${column.id}`, element('td', null, tr), `${row.label}: ${column.label}`);
                    if (!column.expression && !column.row_expression) defaults[`${row.id}_${column.id}`] = row[column.id];
                }
            }
            explanations(table.columns, parent);
        }
        const sections = definition.sections || [
            {id: 'assumptions', label: 'Assumptions and results', fields: definition.fields.map(field => field.id)},
            ...definition.tables.map(table => ({id: table.id, label: table.label, table: table.id}))
        ];
        for (const section of sections) {
            const node = element('section', null, form);
            node.className = 'settings-section';
            node.dataset.sectionId = section.id;
            const heading = element('h3', section.label, node);
            heading.id = `hoa-settings-section-${section.id}`;
            node.setAttribute('aria-labelledby', heading.id);
            if (section.description) element('p', section.description, node);
            if (section.table) {
                renderTable(definition.tables.find(table => table.id === section.table), node);
            } else {
                renderFields(section.fields.map(id => definition.fields.find(field => field.id === id)), node);
            }
        }
        for (const field of definition.fields) {
            if (!field.expression && !field.sum) defaults[field.id] = field.default_value;
        }
        const profileDetails = element('details', null, form);
        element('summary', 'Profile inputs and their origins', profileDetails);
        for (const [id, input] of Object.entries(definition.inputs)) {
            element('p', `${id}: ${profile[id] ?? input.default_value} (${id in profile ? 'Profile' : 'Definition default'})`, profileDetails);
        }
        function restore(values = {}) {
            for (const [id, input] of inputs) {
                const value = Object.prototype.hasOwnProperty.call(values, id) ? values[id] : defaults[id];
                if (input.type === 'checkbox') input.checked = value;
                else input.value = value;
                input.dispatchEvent(new Event('input'));
            }
        }
        async function preview() {
            if (busy) return;
            const draft = {};
            for (const [id, input] of inputs) {
                if (!input.reportValidity()) return;
                draft[id] = input.type === 'checkbox' ? input.checked : input.value;
            }
            busy = true;
            calculate.disabled = true;
            apply.disabled = true;
            const version = revision;
            status.textContent = 'Calculating on the server…';
            try {
                const result = state.previewOnly
                    ? await HOAFormDefinitionEditor.previewValues(folder, state.yamlFile, definition, profile, draft)
                    : await request(folder, {profile, draft, yaml_file: state.yamlFile});
                if (!dialog.isConnected || version !== revision) return;
                for (const [id, output] of outputs) {
                    const value = result.values[id];
                    output.textContent = typeof value === 'number'
                        ? value.toLocaleString(undefined, {maximumFractionDigits: 2}) : String(value);
                }
                for (const [id, help] of helpNodes) help.node.textContent = result.help[id];
                status.textContent = `Not saved yet. ${result.checks.length} checks passed.`;
                return result;
            } catch (error) {
                if (dialog.isConnected && version === revision) {
                    status.textContent = `Preview failed: ${error.message}`;
                    for (const output of outputs.values()) output.textContent = 'Invalid preview';
                    for (const help of helpNodes.values()) {
                        if (help.dynamic) help.node.textContent = 'Help unavailable: preview failed.';
                    }
                }
                console.error('Template settings preview:', error);
            } finally {
                busy = false;
                calculate.disabled = false;
                apply.disabled = false;
            }
        }
        calculate.addEventListener('click', preview);
        // The enclosing Bootstrap dialog also traps focus and handles Enter globally.
        dialog.addEventListener('focusin', event => event.stopPropagation());
        dialog.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                dialog.close();
            } else if (event.key === 'Enter' || event.key === 'Return') {
                event.stopPropagation();
                if (event.target instanceof HTMLInputElement) {
                    event.preventDefault();
                    preview();
                }
            }
        });
        reset.addEventListener('click', () => { restore(); preview(); });
        apply.addEventListener('click', async () => {
            const result = await preview();
            if (!result || !dialog.isConnected) return;
            state.draft = result.draft;
            state.note.textContent = 'Settings applied to this dialog. Save Publication Properties to commit them; Cancel discards them.';
            dialog.close();
        });
        close.addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            dialog.remove();
            if (previousFocus?.isConnected) previousFocus.focus();
        }, {once: true});
        document.body.appendChild(dialog);
        restore(state.draft);
        dialog.showModal();
        preview();
    }

    window.HOATemplateSettingsPreview = Object.freeze({
        clearRuntime,
        previewDefinition(folder, yamlFile, definition, profile) {
            open(folder, definition, {previewOnly: true, profile, yamlFile, draft: {}});
        },
        async initialize(container, folder, yamlPath = '') {
            if (!container) return;
            const version = (initializationVersions.get(container) || 0) + 1;
            initializationVersions.set(container, version);
            container.replaceChildren();
            publicationStates.delete(container);
            if (getCurrentModeForStorage() !== 'author' || !folder) return;
            const yamlFile = yamlPath ? yamlPath.split('/').pop() : `${folder}_YAML.yaml`;
            const state = {ready: false, yamlFile};
            publicationStates.set(container, state);
            const note = element('span', 'Checking for template-specific draft settings…', container);
            try {
                const result = await request(folder, {action: 'describe', yaml_file: yamlFile});
                if (!container.isConnected || initializationVersions.get(container) !== version) return;
                container.replaceChildren();
                Object.assign(state, result, {ready: true});
                const heading = element('div', null, container);
                heading.style.cssText = 'display:block;font-weight:bold;margin-bottom:5px;font-size:0.8em;';
                element('span', 'Template-Special Settings', heading);
                const explanation = element('span', 'Author may create additional form(s) for more information specific to this template.', heading);
                explanation.style.cssText = 'margin-left:10px;color:#888;font-weight:400;';
                const addDefinitionEditor = () => {
                    const edit = element('button', result.available ? 'Edit form definition…' : 'Create template settings form…', container);
                    edit.type = 'button';
                    edit.className = 'dialog-button';
                    edit.addEventListener('click', async () => {
                        edit.disabled = true;
                        try {
                            await HOAFormDefinitionEditor.openTemplate(folder, yamlFile, () => {
                                state.ready = false;
                                state.error = 'The form definition was saved. Cancel and reopen Publication Properties before saving values.';
                                container.replaceChildren();
                                element('p', state.error, container);
                            });
                        } catch (error) {
                            window.alert(`Cannot open the definition editor: ${error.message}`);
                            console.error('Form definition editor:', error);
                        } finally {
                            edit.disabled = false;
                        }
                    });
                };
                if (!result.available) {
                    addDefinitionEditor();
                    return;
                }
                state.note = element('p', '', container);
                state.note.setAttribute('role', 'status');
                const button = element('button', `Configure ${result.definition.title}…`, container);
                button.type = 'button';
                button.className = 'dialog-button';
                button.addEventListener('click', () => open(folder, result.definition, state));
                addDefinitionEditor();
            } catch (error) {
                state.error = error.message;
                if (container.isConnected && initializationVersions.get(container) === version) {
                    note.textContent = `Cannot load template-specific settings: ${error.message}`;
                }
                console.error('Template settings definition:', error);
            }
        },
        collect(container, yaml) {
            const state = publicationStates.get(container);
            if (!state) return null;
            if (!state.ready) throw new Error(state.error || 'Wait for template settings to finish loading.');
            if (!state.available) return null;
            yaml.template_settings = {
                version: 1, definition: state.definition_file,
                definition_id: state.definition.id, values: {...state.draft}
            };
            return {
                yamlRevision: state.yaml_revision, definitionRevision: state.definition_revision,
                profile: profileSnapshot(state.definition)
            };
        },
        async resolveRuntime(yamlPath) {
            clearRuntime();
            const profile = {};
            for (const [id, field] of Object.entries(window.fields || {})) {
                if (id.startsWith('pub_')) continue;
                const value = field && typeof field === 'object' && 'value' in field ? field.value : field;
                if (value !== '' && value !== undefined && value !== null) profile[id] = value;
            }
            const data = new FormData();
            data.append('action', 'resolveTemplateSettings');
            data.append('assn_ID', String(window.fields?.assn_ID?.value || ''));
            data.append('yamlFileRelativePath', yamlPath);
            data.append('profile', JSON.stringify(profile));
            const base = String(window.HOA_CONFIG.url_base).replace(/\/+$/, '');
            const response = await hoaFetch(`${base}/docs_factory/utilities/file_functions.php`, {method: 'POST', body: data});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error(result.message || 'Cannot resolve publication settings.');
            for (const [id, value] of Object.entries(result.values)) {
                window.fields[`pub_setting_${id}`] = {value, type: 'text'};
            }
        }
    });
})();
