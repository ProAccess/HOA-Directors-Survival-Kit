// Run in a disposable author page with an owned settings --browser-fixture only.
async function runFormDefinitionEditorTests(folder) {
    if (!/^TemplateSettingsTest_[a-f0-9]{12}$/.test(folder)) throw new Error('Use an owned settings fixture.');
    let checks = 0;
    const check = (ok, message) => {if (!ok) throw new Error(message); checks++;};
    const wait = async predicate => {
        for (let attempt = 0; attempt < 200; attempt++) {
            if (predicate()) return;
            await new Promise(resolve => setTimeout(resolve, 50));
        }
        throw new Error('Timed out waiting for the definition editor.');
    };
    const api = async data => {
        const response = await hoaFetch(`${HOA_CONFIG.url_base}docs_factory/utilities/form_definition_editor.php`, {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({folder, csrf: HOA_AUTHOR_CATALOG_CSRF, ...data})
        });
        return {status: response.status, ...await response.json()};
    };
    const editor = () => document.querySelector('dialog.hoa-definition-editor');
    const button = (text, parent = editor()) => Array.from(parent.querySelectorAll('button')).find(node => node.textContent === text);
    const input = (label, parent = editor()) => Array.from(parent.querySelectorAll('input,textarea,select'))
        .find(node => node.getAttribute('aria-label') === label);
    const change = (label, value, parent) => {
        const node = input(label, parent);
        if (!node) throw new Error('Missing input: ' + label);
        node.value = value;
        node.dispatchEvent(new Event('input', {bubbles: true}));
    };
    const status = () => editor()?.querySelector('[role="status"]')?.textContent || '';
    const initial = await api({action: 'describe'});
    check(initial.success, initial.error || 'Cannot describe definition');
    let saved = false;
    const originalConfirm = window.confirm;
    try {
        check((await api({action: 'describe', csrf: 'invalid'})).status === 403, 'Invalid CSRF was accepted.');
        check(!(await api({action: 'describe', folder: '../other'})).success, 'Traversal folder was accepted.');
        check(!(await api({action: 'profile_save', source: {}})).success, 'Incomplete profile save must be rejected.');
        await HOAFormDefinitionEditor.openTemplate(folder, `${folder}_YAML.yaml`, () => {saved = true;});
        check(!!editor(), 'Visual editor missing.');
        check(!button('Inspect profile definition'), 'Template editor must not offer profile inspection.');
        const titleInput = input('Title');
        const titleHelp = editor().querySelector('[aria-label="About Title"]');
        check(titleHelp && titleInput.getAttribute('aria-describedby') === titleHelp.getAttribute('aria-describedby') &&
            document.getElementById(titleInput.getAttribute('aria-describedby')).textContent.includes('template settings'),
            'Template form fields must have accessible, relevant help.');
        titleHelp.click();
        check(titleHelp.getAttribute('aria-expanded') === 'true', 'Help must open by activating the button.');
        titleHelp.click();
        check(titleHelp.getAttribute('aria-expanded') === 'false', 'Help must close by activating the button again.');
        change('Title', 'Fixture definition revised');
        change('New section identifier', 'added_section');
        change('New section label', 'Added section');
        button('Add section').click();
        await wait(() => button('Move up: added_section'));
        button('Move up: added_section').click();
        change('New field identifier', 'test_assumption');
        change('New field label', 'Test assumption');
        button('Add field').click();
        await wait(() => Array.from(editor().querySelectorAll('summary')).some(node => node.textContent.includes('(test_assumption)')));
        const field = Array.from(editor().querySelectorAll('details')).find(node =>
            node.querySelector(':scope > summary')?.textContent.includes('(test_assumption)'));
        field.open = true;
        change('Default value', '12', field);
        change('Help', 'Amount: {test_assumption}; homes: {num_homes}.', field);
        change('Field section', 'added_section', field);
        button('Refresh JSON from visual draft').click();
        const draft = JSON.parse(input('Definition JSON draft').value);
        check(draft.sections.find(section => section.id === 'added_section').fields.includes('test_assumption'),
            'Field assignment did not update layout.');
        check(draft.sections[draft.sections.length - 2].id === 'added_section', 'Section ordering did not update.');
        check(draft.fields.find(field => field.id === 'test_assumption').default_value === 12, 'Default editor discarded a number.');
        check(draft.fields.find(field => field.id === 'test_assumption').hlpMsg === 'Amount: {test_assumption}; homes: {num_homes}.',
            'Help editor did not use the shared field property.');
        const expression = input('Calculation expression (blank for editable)', field);
        expression.focus();
        expression.setSelectionRange(0, 0);
        change('Formula reference', 'budget_base');
        button('Insert selected reference').click();
        check(expression.value === 'budget_base', 'Reference picker did not insert at the expression cursor.');
        change('Calculation expression (blank for editable)', 'unknown_field + 1', field);
        button('Validate and preview').click();
        await wait(() => status().includes('unknown field'));
        check(status().includes('unknown_field'), 'Invalid formula did not identify its reference.');
        change('Calculation expression (blank for editable)', '', field);
        button('Validate and preview').click();
        await wait(() => status().includes('Valid definition.'));
        check(editor().querySelector('pre').textContent.includes('"test_assumption": 12'), 'Preview did not use the visual draft.');
        button('Open form preview').click();
        await wait(() => document.querySelector('dialog.hoa-settings-preview p[role="status"]')?.textContent.includes('checks passed'));
        const formPreview = document.querySelector('dialog.hoa-settings-preview');
        check(formPreview.querySelector('input[aria-label="Test assumption"]').value === '12',
            'Rendered form preview did not use the unsaved definition.');
        check(formPreview.textContent.includes('Amount: 12; homes:'), 'Rendered form preview did not evaluate help text.');
        const previewInput = formPreview.querySelector('input[aria-label="Test assumption"]');
        previewInput.value = '15';
        previewInput.dispatchEvent(new Event('input', {bubbles: true}));
        check(formPreview.textContent.includes('Help needs recalculation.'), 'Changed help was not marked stale.');
        button('Calculate Preview', formPreview).click();
        await wait(() => formPreview.textContent.includes('Amount: 15; homes:'));
        check(Array.from(formPreview.querySelectorAll('button')).find(node => node.textContent === 'Apply to Publication Properties').hidden,
            'Definition preview must not apply publication values.');
        Array.from(formPreview.querySelectorAll('button')).find(node => node.textContent === 'Cancel').click();
        await wait(() => !document.querySelector('dialog.hoa-settings-preview'));
        if (initial.is_admin) {
            const profileBefore = await api({action: 'profile'});
            const validProfile = await api({action: 'profile_validate', revision: profileBefore.revision, definition: profileBefore.source});
            check(validProfile.success && validProfile.read_only && validProfile.changes.length === 0,
                'Server must accept an unchanged profile draft.');
            const staleProfile = await api({action: 'profile_validate', revision: 'stale', definition: profileBefore.source});
            check(!staleProfile.success && staleProfile.status === 422, 'Stale profile revisions must be rejected.');
            const forged = JSON.parse(JSON.stringify(profileBefore.source));
            forged.ar_ID_fields.name_first.errCheck = '';
            const forgedResult = await api({action: 'profile_validate', revision: profileBefore.revision, definition: forged});
            check(!forgedResult.success && forgedResult.status === 422, 'Unsupported profile edits must be rejected on the server.');
            const changedType = JSON.parse(JSON.stringify(profileBefore.source));
            changedType.ar_ID_fields.name_first.type = 'number';
            const typeResult = await api({action: 'profile_validate', revision: profileBefore.revision, definition: changedType});
            check(!typeResult.success && typeResult.status === 422 && typeResult.error.includes('type'),
                'Existing profile field types must be protected on the server.');
            const invalidHelp = JSON.parse(JSON.stringify(profileBefore.source));
            invalidHelp.ar_ID_fields.name_first.hlpMsg = 'Name: {unknown_profile_field}';
            const invalidHelpResult = await api({action: 'profile_validate', revision: profileBefore.revision, definition: invalidHelp});
            check(!invalidHelpResult.success && invalidHelpResult.status === 422 &&
                invalidHelpResult.error.includes('unknown_profile_field'), 'Invalid help must be rejected with its unknown reference.');
            const badCsrf = await api({action: 'profile_validate', revision: profileBefore.revision, definition: profileBefore.source, csrf: 'invalid'});
            check(!badCsrf.success && badCsrf.status === 403, 'Profile validation must reject invalid CSRF.');
            const badSaveCsrf = await api({action: 'profile_save', revision: profileBefore.revision, definition: profileBefore.source, csrf: 'invalid'});
            check(!badSaveCsrf.success && badSaveCsrf.status === 403, 'Profile save must reject invalid CSRF.');
            await HOAFormDefinitionEditor.openProfile();
            await wait(() => document.querySelectorAll('dialog.hoa-definition-editor').length === 2);
            const inspector = Array.from(document.querySelectorAll('dialog.hoa-definition-editor')).at(-1);
            const hueLabel = 'Section hue (0–360; blank uses fallback)';
            const reviewButtons = () => Array.from(inspector.querySelectorAll('button'))
                .filter(node => node.textContent === 'Validate and review changes').length;
            check(reviewButtons() === 1, 'Profile inspector must have one review action.');
            check(input(hueLabel, inspector).disabled && input(hueLabel, inspector).value === '200',
                'Setup must show its preserved hue read-only.');
            check(!input('Appearance hue (0–360; blank uses section hue)', inspector), 'The editor must offer only one hue control.');
            const appearance = () => inspector.querySelector('.profile-section-appearance');
            const disclosureGap = element =>
                element.getBoundingClientRect().top - element.previousElementSibling.getBoundingClientRect().bottom;
            check(appearance()?.querySelector('summary')?.textContent === 'Section appearance (read-only)' &&
                JSON.stringify(JSON.parse(appearance().querySelector('pre').textContent)) ===
                    JSON.stringify(profileBefore.source.setup.section_appearance),
                'Setup must show its complete stored appearance read-only.');
            check(disclosureGap(appearance()) >= 10 &&
                disclosureGap(inspector.querySelector('.profile-field-properties')) >= 10,
                'Profile disclosures must have at least 10px above them.');
            check(!appearance().querySelector('input,textarea,select,button') &&
                appearance().textContent.includes('effective values'),
                'Appearance inspection must not expose editing or claim effective values.');
            check(input('Input label / placeholder', inspector).disabled, 'Setup controls must be read-only.');
            const setupCheckbox = Array.from(inspector.querySelectorAll('fieldset')).find(node =>
                node.querySelector(':scope > legend')?.textContent === 'appearance_params');
            check(input('Checkbox layout', setupCheckbox).disabled, 'Setup checkbox layout must be read-only.');
            change('Profile section', 'ar_Ownership_fields', inspector);
            const checkboxField = Array.from(inspector.querySelectorAll('fieldset')).find(node =>
                node.querySelector(':scope > legend')?.textContent === 'restricted_commons');
            check(input('Checkbox layout', checkboxField).value === 'checkbox_h', 'Horizontal checkbox layout must be selected.');
            const layoutHelp = checkboxField.querySelector('[aria-label="About Checkbox layout"]');
            const helpText = document.getElementById(input('Checkbox layout', checkboxField).getAttribute('aria-describedby'));
            check(layoutHelp && helpText.textContent === 'Standard and Horizontal arrange the same checkbox choices differently. A single checkbox gives a yes/no value; multiple checkboxes allow multiple selections. Changing the layout does not change the choices or saved selections.',
                'Checkbox layout help must explain single and multiple choices.');
            check(!input('Checkbox layout', checkboxField).disabled, 'Help must not disable editable controls.');
            change('Checkbox layout', 'checkbox', checkboxField);
            button('Validate and review changes', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Supported edits validated: 1'));
            check(inspector.querySelector('.definition-preview').textContent.includes('restricted_commons / type') &&
                inspector.querySelector('.definition-preview').textContent.includes('"checkbox"'),
                'Checkbox layout change must be reviewed by the server.');
            change('Checkbox layout', 'checkbox_h', checkboxField);
            change('Profile section', 'ar_ID_fields', inspector);
            check(JSON.stringify(JSON.parse(appearance().querySelector('pre').textContent)) ===
                JSON.stringify(profileBefore.source.ar_ID_fields.section_appearance),
                'Appearance inspection must follow the selected section.');
            check(reviewButtons() === 1, 'Switching sections must not duplicate review actions.');
            check(!!button('Save profile definition', inspector), 'Profile save action is missing.');
            change(hueLabel, '361', inspector);
            change('Profile section', 'ar_GovDocs_fields', inspector);
            change('Profile section', 'ar_ID_fields', inspector);
            check(input(hueLabel, inspector).value === '361', 'Invalid section hue must survive section changes.');
            button('Validate and review changes', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Draft validation failed'));
            check(inspector.querySelector('.definition-preview').textContent.includes('section_hue'), 'Invalid hue must block review.');
            change(hueLabel, '0', inspector);
            button('Validate and review changes', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Supported edits validated: 1'));
            check(inspector.querySelector('.definition-preview').textContent.includes('After: 0'), 'Hue zero must be reviewed by the server.');
            change(hueLabel, String(profileBefore.source.ar_ID_fields.section_hue), inspector);
            const nameField = Array.from(inspector.querySelectorAll('fieldset')).find(node =>
                node.querySelector(':scope > legend')?.textContent === 'name_first');
            check(input('Field type (read-only)', nameField).readOnly &&
                input('Field type (read-only)', nameField).value === profileBefore.source.ar_ID_fields.name_first.type,
                'Field type must be visible and read-only.');
            change('Field width (blank: no explicit width)', 'Custom length', nameField);
            let refreshedName = Array.from(inspector.querySelectorAll('fieldset')).find(node =>
                node.querySelector(':scope > legend')?.textContent === 'name_first');
            change('Custom width (px, em, rem, ch, or %)', 'wrong', refreshedName);
            button('Validate and review changes', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Draft validation failed'));
            check(inspector.querySelector('.definition-preview').textContent.includes('width'),
                'Invalid custom width must block review.');
            change('Profile section', 'ar_GovDocs_fields', inspector);
            change('Profile section', 'ar_ID_fields', inspector);
            refreshedName = Array.from(inspector.querySelectorAll('fieldset')).find(node =>
                node.querySelector(':scope > legend')?.textContent === 'name_first');
            check(input('Custom width (px, em, rem, ch, or %)', refreshedName).value === 'wrong',
                'Invalid width input must survive section changes.');
            change('Custom width (px, em, rem, ch, or %)', '25ch', refreshedName);
            button('Validate and review changes', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Supported edits validated: 1'));
            check(inspector.querySelector('.definition-preview').textContent.includes('25ch'),
                'Server review must include valid custom width.');
            change('Field width (blank: no explicit width)', profileBefore.source.ar_ID_fields.name_first.width || '', refreshedName);
            button('Save profile definition', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Validate and review'));
            check(inspector.open, 'An unreviewed draft must not save.');
            change('Input label / placeholder', 'Local-only identity label', inspector);
            button('Validate and review changes', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Supported edits validated: 1'));
            check(inspector.querySelector('.definition-preview').textContent.includes('Local-only identity label'),
                'Draft review must show the edited value.');
            check(inspector.querySelector('.definition-preview').textContent.includes('Before:'),
                'Draft review must show the original value.');
            const originalFetch = hoaFetch;
            let releaseValidation;
            try {
                hoaFetch = async (url, options) => {
                    if (String(url).includes('form_definition_editor.php') && JSON.parse(options.body).action === 'profile_validate') {
                        const response = await originalFetch(url, options);
                        await new Promise(resolve => {releaseValidation = resolve;});
                        return response;
                    }
                    return originalFetch(url, options);
                };
                button('Validate and review changes', inspector).click();
                await wait(() => !!releaseValidation);
                change('Input label / placeholder', 'Changed during validation', inspector);
                releaseValidation();
                await wait(() => !button('Validate and review changes', inspector).disabled);
                check(inspector.querySelector('[role="status"]').textContent.includes('Local draft changed'),
                    'An old server response must not validate newer edits.');
                check(!inspector.querySelector('.definition-preview').textContent.includes('Local-only identity label'),
                    'A stale review must not be shown.');
            } finally {
                hoaFetch = originalFetch;
            }
            const recoveryFetch = hoaFetch;
            const recoveryConfirm = window.confirm;
            try {
                hoaFetch = async (url, options) => {
                    if (String(url).includes('form_definition_editor.php')) {
                        const action = JSON.parse(options.body).action;
                        if (action === 'profile_backups') return {ok: true, json: async () => ({success: true,
                            backups: [{id: 'formfields.json.bak-20000101-000000-test'}]})};
                        if (action === 'profile_recovery') {
                            const recovered = JSON.parse(JSON.stringify(profileBefore.source));
                            recovered.ar_ID_fields.name_first.placeholder = 'Changed during validation';
                            return {ok: true, json: async () => ({success: true, definition: recovered,
                                changes: [{}], skipped: ['New field retained']})};
                        }
                    }
                    return recoveryFetch(url, options);
                };
                window.confirm = () => true;
                button('Load backup into draft', inspector).click();
                await wait(() => !!button('Load selected backup', inspector));
                button('Load selected backup', inspector).click();
                await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Backup text loaded'));
                check(inspector.querySelector('.definition-preview').textContent.includes('New field retained'),
                    'Recovery must display skipped backup items.');
            } finally {
                hoaFetch = recoveryFetch;
                window.confirm = recoveryConfirm;
            }
            button('Preview local draft', inspector).click();
            await wait(() => !!inspector.querySelector('.hoa-profile-preview-root'));
            check(inspector.querySelector('.hoa-profile-preview-root').textContent.includes('Changed during validation'),
                'Shared renderer must display the recovered draft label.');
            const profileAfter = await api({action: 'profile'});
            check(profileAfter.revision === profileBefore.revision, 'Profile draft modified the live file.');
            button('Validate and review changes', inspector).click();
            await wait(() => inspector.querySelector('[role="status"]').textContent.includes('Supported edits validated: 1'));
            const previousFetch = hoaFetch;
            const previousAlert = window.alert;
            let simulatedSave = null;
            try {
                hoaFetch = async (url, options) => {
                    if (String(url).includes('form_definition_editor.php') && JSON.parse(options.body).action === 'profile_save') {
                        simulatedSave = JSON.parse(options.body);
                        return {ok: true, json: async () => ({success: true, revision: 'simulated'})};
                    }
                    return previousFetch(url, options);
                };
                window.confirm = () => true;
                window.alert = () => {};
                button('Save profile definition', inspector).click();
                await wait(() => !inspector.isConnected);
                check(simulatedSave?.revision === profileBefore.revision &&
                    simulatedSave.definition.ar_ID_fields.name_first.placeholder === 'Changed during validation',
                    'Save must submit the reviewed draft and original revision.');
            } finally {
                hoaFetch = previousFetch;
                window.alert = previousAlert;
                window.confirm = originalConfirm;
            }
            await wait(() => document.querySelectorAll('dialog.hoa-definition-editor').length === 1);
            const inspectionFetch = hoaFetch;
            const inspectionSource = {
                missing: {section_descrip: 'Missing'},
                empty: {section_descrip: 'Empty', section_appearance: {}},
                unusual: {section_descrip: 'Unusual', section_appearance: {future: ['<img src=x>'], nil: null},
                    future_field: {type: 'future-control'}},
                null_value: {section_descrip: 'Null', section_appearance: null},
                legacy: {section_descrip: 'Legacy', section_hue: 210, section_appearance: {section_hue: 200, border: 'retained'}}
            };
            let inspectionDialog;
            try {
                hoaFetch = async () => ({ok: true, json: async () => ({success: true, source: inspectionSource, revision: 'test'})});
                await HOAFormDefinitionEditor.openProfile();
                inspectionDialog = Array.from(document.querySelectorAll('dialog.hoa-definition-editor')).at(-1);
                const inspect = id => {
                    change('Profile section', id, inspectionDialog);
                    return inspectionDialog.querySelector('.profile-section-appearance');
                };
                const missing = inspect('missing');
                check(missing.textContent.includes('No section appearance is defined.') && !missing.querySelector('pre'),
                    'Absent appearance must be distinguished from an existing value.');
                check(inspect('empty').querySelector('pre').textContent === '{}', 'Empty appearance must remain visible.');
                const unusual = inspect('unusual');
                check(JSON.stringify(JSON.parse(unusual.querySelector('pre').textContent)) ===
                    JSON.stringify(inspectionSource.unusual.section_appearance) && !unusual.querySelector('img'),
                    'Unknown appearance properties must be displayed as text.');
                check(input('Field type (read-only)', inspectionDialog).value === 'future-control' &&
                    input('Field type (read-only)', inspectionDialog).readOnly,
                    'Unknown field types must be displayed without being changed.');
                check(inspect('null_value').querySelector('pre').textContent === 'null', 'Null appearance must remain visible.');
                inspect('legacy');
                check(input(hueLabel, inspectionDialog).value === '200' &&
                    inspectionDialog.textContent.includes('older definition stores its effective hue'),
                    'Single hue control must show the effective legacy value.');
                change(hueLabel, '0', inspectionDialog);
                check(JSON.parse(inspectionDialog.querySelector('.profile-section-appearance pre').textContent).section_hue === 0,
                    'Editing a legacy hue must update the stored override.');
                change(hueLabel, '', inspectionDialog);
                inspect('empty');
                inspect('legacy');
                check(input(hueLabel, inspectionDialog).value === '210' &&
                    !('section_hue' in JSON.parse(inspectionDialog.querySelector('.profile-section-appearance pre').textContent)),
                    'Removing a legacy hue must reveal the section fallback without deleting the appearance object.');
            } finally {
                if (inspectionDialog?.open) inspectionDialog.close();
                hoaFetch = inspectionFetch;
            }
        }
        window.confirm = () => true;
        button('Save definition').click();
        await wait(() => saved);
        await wait(() => !editor());
        const persisted = await api({action: 'describe'});
        check(persisted.definition.title === 'Fixture definition revised', 'Definition save did not persist.');
        check(persisted.definition.fields.some(field => field.id === 'test_assumption' && field.default_value === 12),
            'Saved definition lost its new field.');
        check(persisted.definition.fields.some(field => field.id === 'test_assumption' && field.hlpMsg === 'Amount: {test_assumption}; homes: {num_homes}.'),
            'Saved definition lost its help text.');
        const conflict = await api({action: 'save', definition: initial.definition, revision: initial.revision, definition_file: initial.file, profile: {}});
        check(!conflict.success && conflict.error.includes('another window'), 'Stale definition save was accepted.');
        const previous = await api({action: 'previous'});
        check(previous.definition.title === initial.definition.title, 'Previous definition backup was lost.');
        return {checks, savedOwnedFixture: true, profileUntouched: true};
    } finally {
        window.confirm = originalConfirm;
        for (const dialog of document.querySelectorAll('dialog.hoa-definition-editor')) {
            dialog.close();
            dialog.remove();
        }
    }
}
