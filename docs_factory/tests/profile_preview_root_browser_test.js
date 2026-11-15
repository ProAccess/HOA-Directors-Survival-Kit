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
        if (first.$el.isConnected || !second.$el.isConnected) throw new Error('Root teardown was not isolated.');
        if (errors.flat().length) throw new Error(errors.flat().join('; '));
        return 'PASS two isolated Vue roots, proof, validation and teardown';
    } finally {
        roots.forEach(instance => instance.dispose());
        dialog.close();
        dialog.remove();
    }
}
