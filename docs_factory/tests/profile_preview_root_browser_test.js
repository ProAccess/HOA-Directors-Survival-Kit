// Run on a disposable Forms Editor page signed in as an administrator.
async function runProfilePreviewRootTests() {
    const response = await fetch('/docs_factory/utilities/form_definition_editor.php', {
        method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'profile', csrf: window.HOA_AUTHOR_CATALOG_CSRF})
    });
    const payload = await response.json();
    if (!response.ok || !payload.success) throw new Error('Administrator profile access required.');
    const original = JSON.stringify(payload.source);
    const dialog = document.createElement('dialog');
    dialog.style.cssText = 'width:95vw;max-width:1200px;height:85vh;';
    const hosts = [document.createElement('div'), document.createElement('div')];
    hosts.forEach(host => dialog.appendChild(host));
    document.body.appendChild(dialog);
    dialog.showModal();
    const roots = [];
    const errors = [[], []];
    const proofs = [[], []];
    const states = [[], []];
    try {
        for (let index = 0; index < hosts.length; index++) {
            roots.push(HOAProfilePreviewRoot.mount(hosts[index], payload.source, {
                fetch: window.fetch.bind(window),
                csrf: window.HOA_AUTHOR_CATALOG_CSRF,
                registry: window.HOA_CONFIG.educationalOrganizations,
                onValidationChange: state => states[index].push(state),
                onCompleteness() {},
                onHelpUpdated() {},
                onValuesChanged() {},
                onError: (error, source) => errors[index].push(`${source}: ${error.message}`),
                onDebug() {},
                notify() {},
                showProof: (section, html) => proofs[index].push({section, html})
            }));
        }
        await Vue.nextTick();
        await Vue.nextTick();
        const [first, second] = roots.map(item => item.root);
        if (errors.flat().length) throw new Error(errors.flat().join('; '));
        if (first.$refs.theSection.length !== first.sectionNames.length ||
            second.$refs.theSection.length !== second.sectionNames.length) {
            throw new Error('Each root must render all profile sections.');
        }
        const id1 = first.profileControlId('assn_name');
        const id2 = second.profileControlId('assn_name');
        if (id1 === id2 || !first.$el.querySelector(`#${CSS.escape(id1)}`) ||
            !second.$el.querySelector(`#${CSS.escape(id2)}`)) {
            throw new Error('Profile controls must exist with isolated identifiers.');
        }
        first.fields.assn_name.value = 'First draft';
        second.fields.assn_name.value = 'Second draft';
        await Vue.nextTick();
        if (first.fields.assn_name.value === second.fields.assn_name.value ||
            JSON.stringify(payload.source) !== original) throw new Error('Preview drafts are not isolated.');
        const findInput = (root, fieldName) => root.$refs.theSection
            .flatMap(section => section.$refs.theRow || [])
            .flatMap(row => row.$refs.theInput || [])
            .find(item => item.fldname === fieldName);
        const idSection = first.$refs.theSection.find(section => section.section_key === 'ar_ID_fields');
        const secondIdSection = second.$refs.theSection.find(section => section.section_key === 'ar_ID_fields');
        first.$root.$emit('bv::toggle::collapse', first.profileSectionCollapseId('ar_ID_fields'));
        second.$root.$emit('bv::toggle::collapse', second.profileSectionCollapseId('ar_ID_fields'));
        await new Promise(resolve => setTimeout(resolve, 400));
        const informal = findInput(first, 'assn_name');
        const informalElement = informal.$el.querySelector('input');
        informalElement.value = '';
        informalElement.dispatchEvent(new Event('input', {bubbles: true}));
        const fieldResult = await informal.validate(false);
        if (!fieldResult || !fieldResult[1].includes('required')) {
            throw new Error('Invalid field entry must report its validation message.');
        }
        const errorElement = first.$el.querySelector('#' + CSS.escape(first.profileMarkerId('errMsgID_', 'assn_name')));
        if (!errorElement?.textContent.includes('required') ||
            second.$el.querySelector('#' + CSS.escape(second.profileMarkerId('errMsgID_', 'assn_name')))?.textContent) {
            throw new Error('Field validation feedback must remain within its own root.');
        }
        const invalidCount = await idSection.validateSec(false);
        if (!first.$refs.theSection.includes(idSection)) {
            throw new Error('A second root must not replace the first root’s section components.');
        }
        if (!(invalidCount > 0) || proofs[0].length !== 0) {
            throw new Error(`Incomplete section validation: ${invalidCount}, proofs: ${proofs[0].length}, errors: ${errors[0].join('; ')}`);
        }
        informalElement.value = 'First draft';
        informalElement.dispatchEvent(new Event('input', {bubbles: true}));
        await informal.validate(false);
        const firstCountry = findInput(first, 'country');
        const secondCountry = findInput(second, 'country');
        firstCountry.onComboFocus();
        secondCountry.onComboFocus();
        const firstPanel = firstCountry._comboPortal;
        const secondPanel = secondCountry._comboPortal;
        if (firstPanel?.parentElement !== dialog || secondPanel?.parentElement !== dialog) {
            throw new Error('Each dropdown must use its own dialog-owned portal.');
        }
        const choice = secondPanel.querySelector('div');
        if (!choice) throw new Error('Dropdown did not present a selectable option.');
        const expected = choice.textContent;
        choice.dispatchEvent(new MouseEvent('mousedown', {bubbles: true, cancelable: true}));
        await Vue.nextTick();
        if (!secondCountry.fld.value || firstCountry.fld.value === secondCountry.fld.value) {
            throw new Error(`Dropdown selection must affect only its own root: ${expected}`);
        }
        if (await idSection.validateSec(true) === null || await secondIdSection.validateSec(true) === null) {
            throw new Error('Both rendered sections must accept silent validation.');
        }
        secondCountry.onComboFocus();
        const remainingPanel = secondCountry._comboPortal;
        if (remainingPanel?.parentElement !== dialog) throw new Error('Second dropdown did not reopen.');
        const result = await first.showProfileSectionVerified(first.formsdata.ar_Assets_fields);
        if (result.status !== 'ready' || proofs[0].length !== 1 || proofs[1].length !== 0 ||
            !proofs[0][0].html.includes('First draft')) throw new Error('Proof did not use the isolated draft.');
        const validation = await first.getProfileComponentValidation();
        if (validation.status !== 'ready') throw new Error('Draft validation failed.');
        const complete = await first.recheckProfileAfterSectionValidation();
        if (complete.status !== 'ready' || typeof complete.complete !== 'boolean') {
            throw new Error(`Rendered sections did not support isolated rechecking: ${JSON.stringify(complete)} ${errors[0].join('; ')}`);
        }
        roots[0].dispose();
        if (first.$el.isConnected || !second.$el.isConnected || firstPanel.isConnected || !remainingPanel.isConnected) {
            throw new Error('Root and portal teardown was not isolated.');
        }
        const after = await fetch('/docs_factory/utilities/form_definition_editor.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action: 'profile', csrf: window.HOA_AUTHOR_CATALOG_CSRF})
        });
        const saved = await after.json();
        if (!after.ok || !saved.success || saved.revision !== payload.revision) {
            throw new Error('Preview interaction must not modify the saved profile definition.');
        }
        if (errors.flat().length) throw new Error(errors.flat().join('; '));
        return 'PASS isolated Vue roots, input feedback, dropdowns, proof, validation and teardown';
    } finally {
        roots.forEach(instance => instance.dispose());
        dialog.close();
        dialog.remove();
    }
}
