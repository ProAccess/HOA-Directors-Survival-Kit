// Run on a disposable loaded profile page.
async function runProfileComboModalTests() {
    const dialog = document.createElement('dialog');
    const hosts = [document.createElement('div'), document.createElement('div')];
    hosts.forEach(host => dialog.appendChild(host));
    document.body.appendChild(dialog);
    const roots = [];
    try {
        const response = await fetch('/docs_factory/utilities/form_definition_editor.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({action: 'profile', csrf: window.HOA_AUTHOR_CATALOG_CSRF})
        });
        const body = await response.json();
        if (!response.ok || !body.success) throw new Error(body.error || 'Cannot load profile definition.');
        dialog.showModal();
        for (const host of hosts) {
            const ids = HOAProfilePreviewIdentifiers.create();
            const methods = HOAProfilePreviewFoundation.create(body.source).methods;
            const definition = {
                type: 'select_smart', value: '', opts: ['Alpha', 'Beta'],
                hlpMsg: '', placeholder: 'Choose'
            };
            const root = new Vue({
                data: {field: definition},
                methods: {
                    ...ids,
                    getProfileComboPortalContainer: methods.getProfileComboPortalContainer,
                    readProfileFieldHelp: text => text
                },
                template: '<div><input-item ref="item" :fld="field" fldname="modal_combo" :section="{}" /></div>'
            }).$mount(host);
            roots.push(root);
            root.$refs.item.process_smart_select = () => {};
        }
        await Vue.nextTick();
        const [first, second] = roots.map(root => root.$refs.item);
        first.onComboFocus();
        second.onComboFocus();
        const firstPanel = first._comboPortal;
        const secondPanel = second._comboPortal;
        if (firstPanel.parentElement !== dialog || secondPanel.parentElement !== dialog) {
            throw new Error('Portals must belong to their modal dialog.');
        }
        if (window.app.getProfileComboPortalContainer() !== document.body) {
            throw new Error('The live profile must retain its body-level portal.');
        }
        first.onComboBlur();
        roots[0].$destroy();
        roots[0].$el.remove();
        await new Promise(resolve => setTimeout(resolve, 220));
        if (firstPanel.isConnected || !secondPanel.isConnected) {
            throw new Error('Destroying one root must not affect another root portal.');
        }
        const option = secondPanel.firstElementChild;
        const rect = option.getBoundingClientRect();
        const hit = document.elementFromPoint(rect.left + 5, rect.top + 5);
        if (!hit || !secondPanel.contains(hit)) throw new Error('The modal portal cannot receive pointer input.');
        hit.dispatchEvent(new MouseEvent('mousedown', {bubbles: true, cancelable: true}));
        if (second.fld.value !== 'Alpha' || secondPanel.isConnected) throw new Error('Option selection failed.');
        return 'PASS modal dropdown pointer selection and isolated cleanup';
    } finally {
        for (const root of roots) {
            root.$destroy();
            root.$el.remove();
        }
        dialog.close();
        dialog.remove();
    }
}
