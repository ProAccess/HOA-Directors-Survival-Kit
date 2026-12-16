// Run on a disposable Forms Editor page signed in as an administrator.
async function runProfilePreviewPanelTests() {
    const response = await fetch('/docs_factory/utilities/form_definition_editor.php', {
        method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({action: 'profile', csrf: window.HOA_AUTHOR_CATALOG_CSRF})
    });
    const definition = await response.json();
    if (!response.ok || !definition.success) throw new Error('Administrator profile access required.');
    const dialog = document.createElement('dialog');
    const hosts = [document.createElement('div'), document.createElement('div')];
    hosts.forEach(host => dialog.appendChild(host));
    document.body.appendChild(dialog);
    dialog.showModal();
    const mounted = [];
    try {
        const options = {fetch: window.fetch.bind(window), csrf: window.HOA_AUTHOR_CATALOG_CSRF,
            registry: window.HOA_CONFIG.educationalOrganizations};
        mounted.push(HOAProfilePreviewPanel.mount(hosts[0], definition.source, options));
        mounted.push(HOAProfilePreviewPanel.mount(hosts[1], definition.source, {...options, csrf: 'invalid'}));
        await Vue.nextTick();
        const [first, second] = mounted.map(item => item.root);
        const panel = hosts[0].querySelector('.hoa-profile-preview-panel');
        const alert = panel.querySelector('[role=alert]');
        const status = panel.querySelector('[role=status]');
        const proof = panel.querySelector('section');
        first.fields.assn_name.value = '<img src=x onerror=alert(1)>';
        await Vue.nextTick();
        const result = await first.showProfileSectionVerified(first.formsdata.ar_Assets_fields);
        if (result.status !== 'ready' || proof.hidden || proof.querySelector('img') ||
            !proof.textContent.includes('<img src=x onerror=alert(1)>')) {
            throw new Error('Proof must display safe rendered draft values.');
        }
        first.fields.assn_name.value = 'Changed';
        await Vue.nextTick();
        if (!proof.hidden || !status.textContent.includes('changed')) {
            throw new Error('Changing values must hide stale proof and update status.');
        }
        const failed = await second.getProfileComponentValidation();
        const otherAlert = hosts[1].querySelector('[role=alert]');
        if (failed.status !== 'error' || !otherAlert.textContent.includes('validation') ||
            alert.textContent !== '') throw new Error('Validation errors must be visible and isolated.');
        const blocked = Object.entries(first.fields).find(([, field]) => field.type === 'button');
        first.executeProfileButtonAction({fldname: blocked[0], fld: blocked[1]});
        if (!status.textContent.includes('unavailable')) throw new Error('Blocked actions need visible feedback.');
        mounted[0].dispose();
        mounted[0].dispose();
        if (hosts[0].querySelector('.hoa-profile-preview-panel') ||
            !hosts[1].querySelector('.hoa-profile-preview-panel')) {
            throw new Error('Panel teardown must not remove another preview.');
        }
        return 'PASS preview panel proof safety, stale clearing, visible errors and teardown';
    } finally {
        mounted.forEach(item => item.dispose());
        dialog.close();
        dialog.remove();
    }
}
