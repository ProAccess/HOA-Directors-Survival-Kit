// Run in a disposable, hydrated author-mode application page.
async function runTemplateStyleHelperBrowserTests() {
    if (!isAuthorMode() || document.getElementById('templatePanel').classList.contains('show')) {
        throw new Error('Use an author-mode page with the template panel closed.');
    }
    const previousTab = HOAWorkspaceStorage.getItem('templateHelperLastTab');
    const host = document.createElement('div');
    host.style.cssText = 'position:fixed;left:-10000px;top:0;width:500px;';
    const textarea = document.createElement('textarea');
    host.appendChild(textarea);
    document.body.appendChild(host);
    const fixture = new EasyMDE({element: textarea, spellChecker: false, status: false, initialValue: 'Board decisions.'});
    const cm = fixture.codemirror;
    const check = (condition, message) => { if (!condition) throw new Error(message); };
    const panel = () => document.getElementById('panelStylesContent');
    const set = (label, value) => {
        const control = panel().querySelector(`[aria-label="${label}"]`);
        check(!!control, `Missing ${label} control.`);
        control.value = value;
        control.dispatchEvent(new Event('change', {bubbles: true}));
    };
    const click = label => {
        const button = Array.from(document.getElementById('templatePanelFooter').querySelectorAll('button')).find(node => node.textContent === label);
        check(button && !button.disabled, `${label} is unavailable: ${panel().querySelector('[role=status]')?.textContent}`);
        button.click();
    };
    const openStyles = async () => {
        showVariablePicker({codemirror: cm, insertValue: value => cm.replaceSelection(value)});
        for (let i = 0; i < 100 && !document.getElementById('templatePanel').classList.contains('show'); i++) {
            await new Promise(resolve => setTimeout(resolve, 50));
        }
        check(document.getElementById('templatePanel').classList.contains('show'), 'Template panel did not open.');
        await new Promise(resolve => setTimeout(resolve, 0));
        showPanelTab('styles');
    };
    const checkApplied = () => {
        check(!document.getElementById('templatePanel').classList.contains('show'), 'Apply did not close the panel.');
        check(document.activeElement === cm.getInputField(), 'Apply did not return focus to the editor.');
    };
    try {
        cm.setCursor({line: 0, ch: 16});
        await openStyles();
        const footer = document.getElementById('templatePanelFooter');
        const buttons = Array.from(footer.querySelectorAll('button'));
        check(!footer.hidden && buttons.map(button => button.textContent).join(',') === 'Cancel,Remove Marker,Apply',
            'Styles footer buttons are missing or out of order.');
        const footerRect = footer.getBoundingClientRect();
        const applyRect = buttons[2].getBoundingClientRect();
        const panelRect = document.getElementById('templatePanel').getBoundingClientRect();
        check(footerRect.top >= panelRect.top && footerRect.bottom <= panelRect.bottom,
            'Styles footer is outside the visible panel.');
        check(applyRect.right <= footerRect.right && footerRect.right - applyRect.right < 30,
            'Styles footer actions are not right-aligned.');
        const scrollArea = panel().parentElement;
        check(scrollArea.scrollHeight > scrollArea.clientHeight, 'Styles content did not overflow for the scroll test.');
        scrollArea.scrollTop = scrollArea.scrollHeight;
        check(footer.getBoundingClientRect().top === footerRect.top, 'Styles footer moved while scrolling.');
        set('Paragraph style', 'dropcap2');
        set('Drop-cap font', 'serif');
        click('Cancel');
        check(cm.getValue() === 'Board decisions.', 'Cancel changed the document.');
        check(!document.getElementById('templatePanel').classList.contains('show') &&
            document.activeElement === cm.getInputField(), 'Cancel did not close the panel and return focus.');
        await openStyles();
        set('Paragraph style', 'dropcap2');
        set('Drop-cap font', 'serif');
        cm.setCursor({line: 0, ch: 0});
        click('Apply');
        check(document.getElementById('templatePanel').classList.contains('show') &&
            panel().querySelector('[role=status]').textContent.includes('cursor changed'),
            'A failed Apply did not leave the panel open with an error.');
        cm.setCursor({line: 0, ch: 16});
        showPanelTab('styles');
        set('Paragraph style', 'dropcap2');
        set('Drop-cap font', 'serif');
        click('Apply');
        check(cm.getValue() === 'Board decisions.{style pstyle=dropcap2 dropcap.font=serif}', 'Drop-cap insertion failed.');
        checkApplied();
        await openStyles();
        set('Drop-cap font', 'sans');
        click('Apply');
        check(cm.getValue() === 'Board decisions.{style pstyle=dropcap2 dropcap.font=sans}', 'Marker edit failed.');
        checkApplied();
        await openStyles();
        click('Remove Marker');
        check(cm.getValue() === 'Board decisions.', 'Marker removal changed the paragraph.');
        check(document.getElementById('templatePanel').classList.contains('show'), 'Remove Marker unexpectedly closed the panel.');
        cm.undo();
        check(cm.getValue() === 'Board decisions.{style pstyle=dropcap2 dropcap.font=sans}', 'Removal was not independently undoable.');
        cm.setValue('Sign here:  today');
        cm.setCursor({line: 0, ch: 11});
        showPanelTab('styles');
        set('Style type', 'formline');
        set('Width', '50px');
        set('Thickness', '1px');
        click('Apply');
        check(cm.getValue() === 'Sign here: {formline width=50px thickness=1px} today', 'Inline form-line insertion failed.');
        checkApplied();
        await openStyles();
        set('Width', '75px');
        click('Apply');
        check(cm.getValue() === 'Sign here: {formline width=75px thickness=1px} today', 'Form-line edit failed.');
        checkApplied();
        await openStyles();
        showPanelTab('functions');
        check(document.getElementById('panelFunctionsContent').style.display === 'block', 'Functions tab did not open.');
        check(footer.hidden && footer.children.length === 0, 'Styles footer remained visible on another tab.');
        showPanelTab('variables');
        check(document.getElementById('panelVariablesContent').style.display === 'block', 'Variables tab did not open.');
        return 'PASS actual template panel, EasyMDE, marker editing, and independent undo';
    } finally {
        closeTemplatePanel();
        fixture.toTextArea();
        host.remove();
        if (previousTab === null) HOAWorkspaceStorage.removeItem('templateHelperLastTab');
        else HOAWorkspaceStorage.setItem('templateHelperLastTab', previousTab);
    }
}
