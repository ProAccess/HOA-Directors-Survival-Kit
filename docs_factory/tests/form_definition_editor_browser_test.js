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
        check(!(await api({action: 'profile_save', source: {}})).success, 'Profile saving must have no endpoint.');
        await HOAFormDefinitionEditor.openTemplate(folder, `${folder}_YAML.yaml`, () => {saved = true;});
        check(!!editor(), 'Visual editor missing.');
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
            button('Inspect profile definition').click();
            await wait(() => document.querySelectorAll('dialog.hoa-definition-editor').length === 2);
            const inspector = Array.from(document.querySelectorAll('dialog.hoa-definition-editor')).at(-1);
            check(!Array.from(inspector.querySelectorAll('button')).some(node => node.textContent === 'Save definition'),
                'Profile inspector exposed saving.');
            change('Input label / placeholder', 'Local-only identity label', inspector);
            button('Preview local draft', inspector).click();
            await wait(() => inspector.querySelector('.definition-preview')?.textContent.includes('Local-only identity label'));
            const profileAfter = await api({action: 'profile'});
            check(profileAfter.revision === profileBefore.revision, 'Profile draft modified the live file.');
            button('Close without saving', inspector).click();
            await wait(() => document.querySelectorAll('dialog.hoa-definition-editor').length === 1);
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
