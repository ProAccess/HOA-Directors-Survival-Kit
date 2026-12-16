// Run in a disposable application page; no profile data is saved.
async function runProfileHelpBrowserTests() {
    await profileFieldsReady;
    const field = formsdata.ar_Ownership_fields.incorporated;
    const savedName = fields.assn_name.value;
    const savedHelp = field.hlpMsg;
    const savedProfile = selectedTemplateProfile;
    const hadDeveloperMode = Object.hasOwn(window, 'isDeveloperMode');
    const savedDeveloperMode = window.isDeveloperMode;
    const savedOpen = window.open;
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    const waitForTooltip = async expected => {
        const deadline = Date.now() + 10000;
        while (Date.now() < deadline) {
            if ([...document.querySelectorAll('.tooltip-text')].some(el => el.textContent === expected)) return;
            await new Promise(resolve => setTimeout(resolve, 50));
        }
        throw new Error('Tooltip did not refresh: ' + expected + '; current name: ' + fields.assn_name.value);
    };
    try {
        const anonymous = await fetch('/docs_factory/utilities/profile_help.php', {
            method: 'POST', credentials: 'omit', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({
                expressions: ['ifThen(valueExists(formal_name), formal_name, "the organization")',
                    'let("formal_name", "changed")'],
                values: {formal_name: ''}, types: {formal_name: 'text'},
            }),
        });
        const anonymousBody = await anonymous.json();
        check(anonymous.ok && anonymousBody.success &&
            anonymousBody.results[0].result === 'the organization',
            'Signed-out visitors must receive the blank-name help fallback.');
        check(!anonymousBody.results[1].success,
            'Signed-out help must retain the pure-function restrictions.');
        fields.assn_name.value = 'Reactive Help Check';
        await waitForTooltip('This box should be checked if Reactive Help Check is incorporated.');
        checks++;
        const response = await hoaFetch('/docs_factory/utilities/profile_help.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({expressions: ['3 + 2', 'let("name", "changed")'],
                values: {name: 'original'}, types: {name: 'text'}}),
        });
        const body = await response.json();
        check(response.ok && body.success && body.results[0].result === 5, 'Symfony arithmetic changed.');
        check(!body.results[1].success, 'Profile help accepted a runtime assignment.');
        const invalid = await hoaFetch('/docs_factory/utilities/profile_help.php', {
            method: 'POST', headers: {'Content-Type': 'application/json'}, body: '{}',
        });
        check(invalid.status === 422 && !(await invalid.json()).success, 'Invalid request was not rejected.');

        field.hlpMsg = 'Before {missing_help_xyz}, after {3 + 2}.';
        const expected = isAuthorMode()
            ? 'Before [Help unavailable: {missing_help_xyz}], after 5.'
            : 'Before [Help unavailable], after 5.';
        await waitForTooltip(expected);
        checks++;
        field.hlpMsg = savedHelp;
        await waitForTooltip('This box should be checked if Reactive Help Check is incorporated.');

        window.isDeveloperMode = true;
        selectedTemplateProfile = {assn_name: {value: 'Selected Profile Help'},
            incorporated: {type: 'checkbox', options: {Incorporated: false}}};
        await HOAProfileHelp.ready(selectedTemplateProfile, formsdata);
        const variable = getProfileVariables().flatMap(section => section.variables)
            .find(item => item.key === 'incorporated');
        check(variable.helpMsg === 'This box should be checked if Selected Profile Help is incorporated.',
            'Variable description used the live profile instead of the selected profile.');
        check(variable.value === false, 'Selected-profile checkbox lost its false value.');
        selectedTemplateProfile = savedProfile;

        let html = '';
        let printed = false;
        window.open = () => ({
            document: {open() {}, write(text) {html = text;}, close() {}},
            print() {printed = true;},
            close() {},
        });
        const report = createReport();
        fields.assn_name.value = 'Changed After Report Started';
        await report;
        check(printed && html.includes('This box should be checked if Reactive Help Check is incorporated.'),
            'Profile report did not preserve its captured help snapshot.');
        check(!html.includes('Changed After Report Started'), 'Report mixed profile snapshots.');
        return `PASS ${checks} live Symfony help, reactive tooltip, errors, selected profile and report checks`;
    } finally {
        fields.assn_name.value = savedName;
        field.hlpMsg = savedHelp;
        selectedTemplateProfile = savedProfile;
        if (hadDeveloperMode) window.isDeveloperMode = savedDeveloperMode;
        else delete window.isDeveloperMode;
        window.open = savedOpen;
        HOAProfileHelp.refresh();
    }
}
