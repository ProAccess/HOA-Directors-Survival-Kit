// Run on a disposable Forms Editor page signed in as an administrator.
async function runProfilePreviewEditorTests() {
    const api = async () => {
        const response = await fetch('/docs_factory/utilities/form_definition_editor.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action: 'profile', csrf: window.HOA_AUTHOR_CATALOG_CSRF})
        });
        const body = await response.json();
        if (!response.ok || !body.success) throw new Error('Administrator profile access required.');
        return body;
    };
    const wait = async predicate => {
        for (let i = 0; i < 150; i++) {
            if (predicate()) return;
            await new Promise(resolve => setTimeout(resolve, 20));
        }
        throw new Error('Timed out waiting for editor preview.');
    };
    const before = await api();
    await HOAFormDefinitionEditor.openProfile();
    const dialog = Array.from(document.querySelectorAll('dialog.hoa-definition-editor')).at(-1);
    const button = label => Array.from(dialog.querySelectorAll('button')).find(item => item.textContent === label);
    try {
        button('Preview local draft').click();
        await wait(() => !!dialog.querySelector('.hoa-profile-preview-root'));
        const firstElement = dialog.querySelector('.hoa-profile-preview-root');
        const first = firstElement.__vue__;
        if (!first || !dialog.querySelector('.hoa-profile-preview-panel [role=status]')) {
            throw new Error('Preview must mount shared components with visible status.');
        }
        const checkbox = firstElement.querySelector('input[type=checkbox]');
        if (!checkbox || getComputedStyle(checkbox).width === '100%' ||
            getComputedStyle(checkbox.parentElement).flexDirection === 'column') {
            throw new Error('Editor styles must not turn preview checkboxes into full-width vertical controls.');
        }
        const sample = firstElement.querySelector('input[id$="-control-name_first"]');
        if (!sample) throw new Error('Preview sample name field is missing.');
        sample.value = 'Sample preview only';
        sample.dispatchEvent(new Event('input', {bubbles: true}));
        await wait(() => first.fields.name_first.value === 'Sample preview only');
        button('Inspect complete draft JSON').click();
        await wait(() => !firstElement.isConnected);
        if (!first._isDestroyed || !dialog.textContent.includes('"ar_ID_fields"') ||
            dialog.querySelector('.definition-preview').textContent.includes('Sample preview only')) {
            throw new Error('Switching views must dispose the preview root.');
        }
        const originalFetch = window.hoaFetch;
        let release;
        let started;
        const pending = new Promise(resolve => { release = resolve; });
        const requested = new Promise(resolve => { started = resolve; });
        try {
            window.hoaFetch = async (url, options) => {
                if (String(url).includes('form_definition_editor.php') &&
                    JSON.parse(options.body).action === 'profile_validate') {
                    started();
                    await pending;
                }
                return originalFetch(url, options);
            };
            button('Validate and review changes').click();
            await requested;
            button('Preview local draft').click();
            await wait(() => !!dialog.querySelector('.hoa-profile-preview-root'));
            const current = dialog.querySelector('.hoa-profile-preview-root');
            release();
            await wait(() => !button('Validate and review changes').disabled);
            if (!current.isConnected || dialog.querySelector('.hoa-profile-preview-root') !== current) {
                throw new Error('A stale review must not replace the newer preview.');
            }
        } finally {
            release();
            window.hoaFetch = originalFetch;
        }
        button('Preview local draft').click();
        await wait(() => !!dialog.querySelector('.hoa-profile-preview-root'));
        const secondElement = dialog.querySelector('.hoa-profile-preview-root');
        const second = secondElement.__vue__;
        const selector = Array.from(dialog.querySelectorAll('.definition-control label'))
            .find(label => label.textContent.includes('Profile section'))?.querySelector('select');
        selector.value = 'ar_ID_fields';
        selector.dispatchEvent(new Event('input', {bubbles: true}));
        const name = Array.from(dialog.querySelectorAll('fieldset'))
            .find(fieldset => fieldset.querySelector(':scope > legend')?.textContent === 'name_first');
        const label = Array.from(name.querySelectorAll('.definition-control label'))
            .find(item => item.textContent.includes('Input label / placeholder'));
        const input = label.querySelector('input');
        input.value = 'Local preview test label';
        input.dispatchEvent(new Event('input', {bubbles: true}));
        input.dispatchEvent(new Event('change', {bubbles: true}));
        await wait(() => !secondElement.isConnected);
        if (!second._isDestroyed) throw new Error('Editing the draft must dispose its old preview.');
        button('Preview local draft').click();
        await wait(() => dialog.querySelector('.hoa-profile-preview-root')?.textContent.includes('Local preview test label'));
        const third = dialog.querySelector('.hoa-profile-preview-root').__vue__;
        button('Close without saving').click();
        await wait(() => !dialog.isConnected);
        if (!third._isDestroyed) throw new Error('Closing the editor must dispose its preview.');
        const after = await api();
        if (after.revision !== before.revision) throw new Error('Preview must not modify the saved definition.');
        return 'PASS Forms Editor preview mounting, draft refresh, view changes and teardown';
    } finally {
        if (dialog.open) dialog.close();
    }
}
