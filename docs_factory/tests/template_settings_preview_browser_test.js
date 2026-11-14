// Run in a disposable, hydrated author-mode application page.
async function runTemplateSettingsPreviewTests() {
    const fixture = {
        budget_annual: 220000, num_homes: 150, dues_monthly: 680, pools: 1, hot_tubs: 1,
        tennis_courts: 2, pickle_ball_courts: 0, streets: 1, driveways: 4, parking_lots: 0,
        clubhouses: 1, elevators: 1, laundry_rooms: 1, assn_type: 'Condominium'
    };
    const originalFields = new Map(Object.keys(fixture).map(id => [id, window.fields[id]]));
    const host = document.createElement('div');
    document.body.appendChild(host);
    let parentDialog = null;
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    const wait = async predicate => {
        for (let attempt = 0; attempt < 200; attempt++) {
            if (predicate()) return;
            await new Promise(resolve => setTimeout(resolve, 50));
        }
        throw new Error('Timed out waiting for draft preview.');
    };
    const dialog = () => document.querySelector('dialog[aria-labelledby="hoa-settings-preview-title"]');
    const status = () => dialog()?.querySelector('p[role="status"]')?.textContent || '';
    const input = label => Array.from(dialog().querySelectorAll('input')).find(node => node.getAttribute('aria-label') === label);
    const output = label => Array.from(dialog().querySelectorAll('output')).find(node => node.getAttribute('aria-label') === label)?.textContent;
    const click = label => Array.from(dialog().querySelectorAll('button')).find(node => node.textContent === label).click();
    const change = (label, value) => {
        const node = input(label);
        node.value = value;
        node.dispatchEvent(new Event('input'));
    };
    try {
        for (const [id, value] of Object.entries(fixture)) {
            window.fields[id] = {...window.fields[id], value: String(value)};
        }
        await HOATemplateSettingsPreview.initialize(host, 'Directors_Handbook');
        check(host.textContent.includes('Template-Special Settings') &&
            host.textContent.includes('Author may create additional form(s) for more information specific to this template.'),
            'Template-Special Settings label or explanation is missing.');
        check(!!host.querySelector('button'), 'Handbook draft preview missing.');
        check(host.querySelector('button').classList.contains('dialog-button'), 'Configure must use the shared button style.');
        host.querySelector('button').click();
        await wait(() => status().includes('checks passed'));
        check(Array.from(dialog().querySelectorAll('button')).every(node => node.classList.contains('dialog-button')),
            'Settings actions must use the shared button style.');
        check(Array.from(dialog().querySelectorAll('.button-default')).length === 1 &&
            dialog().querySelector('.button-default').textContent === 'Apply to Publication Properties',
            'Apply must be the primary settings action.');
        const originalCost = output('Roofs: Replacement cost');
        check(originalCost === (177460.9375).toLocaleString(undefined, {maximumFractionDigits: 2}),
            'The browser preview must match the nonzero financial baseline.');
        check(dialog().querySelectorAll('tbody tr').length === 21, 'Expected all reserve components.');
        check(dialog().querySelectorAll('.settings-section').length === 9, 'Expected definition-driven sections.');
        const utilityFields = dialog().querySelector('[data-section-id="utilities"]');
        check(Array.from(utilityFields.querySelectorAll('input,output')).slice(0, 4)
            .map(node => node.getAttribute('aria-label')).join('|') ===
            'Utility weight: Electricity|Electricity % of utilities|Utility weight: Water|Water % of utilities',
            'Utility assumptions must sit next to their calculated shares.');
        const cashFields = dialog().querySelector('[data-section-id="balance_assumptions"]');
        const cashControls = Array.from(cashFields.querySelectorAll('input,output'));
        check(cashControls.slice(0, 4).map(node => node.getAttribute('aria-label')).join('|') ===
            'Operating cash / monthly expense|Operating cash|Reserve cash / annual transfer|Reserve cash',
            'Balance-sheet assumptions must sit next to their calculated amounts.');
        check(Array.from(dialog().querySelectorAll('.settings-field label')).every(label =>
            label.control?.id === label.htmlFor), 'A field label is not associated with its control.');
        const ids = Array.from(dialog().querySelectorAll('[id]')).map(node => node.id);
        check(new Set(ids).size === ids.length, 'Layout duplicated a field/control.');
        check(dialog().querySelectorAll('td details').length === 0, 'Formula details must not inflate table rows.');
        check(dialog().querySelectorAll('.settings-section > details').length === 8,
            'Expected one consolidated formula explanation per calculated section.');
        const pairedFields = Array.from(utilityFields.querySelectorAll('.settings-field')).slice(0, 2);
        const pairedRects = pairedFields.map(node => node.querySelector('input,output').getBoundingClientRect());
        check(Array.from(dialog().querySelectorAll('.settings-field')).every(node => {
            const label = node.querySelector('label').getBoundingClientRect();
            const control = node.querySelector('input,output').getBoundingClientRect();
            return control.top - label.bottom <= 5 && control.top >= label.bottom;
        }), 'Labels must sit immediately above their controls.');
        if (getComputedStyle(utilityFields.querySelector('.settings-grid')).gridTemplateColumns.split(' ').length === 2) {
            check(Math.abs(pairedRects[0].top - pairedRects[1].top) < 1, 'Input and result are not vertically aligned.');
            check(Math.abs(pairedRects[0].height - pairedRects[1].height) < 1, 'Input and result heights differ.');
        }
        check(dialog().scrollWidth <= dialog().clientWidth + 1, 'Table caused horizontal overflow outside its scroll region.');
        change('Operating allocation %', '68');
        check(input('Reserve allocation %').value === '32', 'Operating edit did not immediately update reserves.');
        change('Reserve allocation %', '35.5');
        check(input('Operating allocation %').value === '64.5', 'Reserve edit did not immediately update operating.');
        change('Operating allocation %', '');
        check(input('Reserve allocation %').value === '35.5', 'Blank input changed its complement.');
        change('Operating allocation %', '101');
        check(input('Reserve allocation %').value === '35.5', 'Out-of-range input changed its complement.');
        change('Operating allocation %', '0');
        check(input('Reserve allocation %').value === '100', 'Zero percentage was discarded.');
        change('Reserve allocation %', '0');
        check(input('Operating allocation %').value === '100', 'Reverse zero percentage was discarded.');
        change('Operating allocation %', '67');
        change('Roofs: Allocation weight', '0');
        check(output('Roofs: Replacement cost') === 'Needs recalculation', 'Stale results must be marked.');
        click('Calculate Preview');
        await wait(() => status().includes('checks passed'));
        check(output('Roofs: Replacement cost') === '0', 'Explicit zero was discarded.');
        click('Restore Definition Defaults');
        await wait(() => status().includes('checks passed'));
        check(output('Roofs: Replacement cost') === originalCost, 'Defaults did not restore results.');
        change('Roofs: Remaining life', '30');
        click('Calculate Preview');
        await wait(() => status().includes('Preview failed:'));
        check(status().includes('Remaining life'), 'Missing field-specific validation message.');
        check(input('Roofs: Remaining life').value === '30', 'Failed calculation lost the draft.');
        click('Cancel');
        await wait(() => !dialog());
        host.querySelector('button').click();
        await wait(() => status().includes('checks passed'));
        check(input('Roofs: Remaining life').value === '18', 'Discarded draft survived reopening.');
        dialog().dispatchEvent(new Event('cancel', {cancelable: true}));
        dialog().close();
        await wait(() => !dialog());
        await HOATemplateSettingsPreview.initialize(host, 'Directors_Binder_Cover_Art_Inserts');
        check(host.textContent.includes('Template-Special Settings') &&
            host.textContent.includes('Author may create additional form(s) for more information specific to this template.'),
            'Definition creation must show the settings label and explanation.');
        check(host.querySelector('button')?.textContent === 'Create template settings form…',
            'A template without settings should offer definition creation, not value controls.');
        check(!document.getElementById('modal_dialog'), 'Keyboard test requires no existing parent dialog.');
        showDialog({
            modal: true, title: 'Settings keyboard test', dialogMsg: '',
            buttons: [{text: 'Cancel', onclick: 'closeDialog()'}]
        });
        parentDialog = document.getElementById('modal_dialog');
        parentDialog.querySelector('#modal_dlgText').appendChild(host);
        await HOATemplateSettingsPreview.initialize(host, 'Directors_Handbook');
        const configure = host.querySelector('button');
        configure.focus();
        configure.click();
        await wait(() => status().includes('checks passed'));
        const roof = input('Roofs: Allocation weight');
        roof.focus();
        check(document.activeElement === roof, 'The parent focus trap stole child input focus.');
        change('Roofs: Allocation weight', '0');
        roof.dispatchEvent(new KeyboardEvent('keydown', {key: 'Enter', bubbles: true, cancelable: true}));
        await wait(() => status().includes('checks passed'));
        check(parentDialog.isConnected && !!dialog(), 'Enter activated the parent dialog.');
        check(output('Roofs: Replacement cost') === '0', 'Enter did not calculate the draft.');
        roof.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true, cancelable: true}));
        await wait(() => !dialog());
        check(parentDialog.isConnected, 'Escape closed the parent dialog.');
        check(document.activeElement === configure, 'Escape did not restore Configure button focus.');
        configure.click();
        await wait(() => status().includes('checks passed'));
        check(input('Roofs: Allocation weight').value === '14', 'Escape retained unapplied edits.');
        click('Cancel');
        await wait(() => !dialog());
        return {checks, originalCost};
    } finally {
        if (dialog()) {
            const node = dialog();
            node.close();
            node.remove();
        }
        if (parentDialog?.isConnected) closeDialog();
        host.remove();
        for (const [id, field] of originalFields) {
            if (field === undefined) delete window.fields[id];
            else window.fields[id] = field;
        }
    }
}
