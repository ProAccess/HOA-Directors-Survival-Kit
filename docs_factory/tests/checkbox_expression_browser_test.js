// Run in a disposable, hydrated application page.
async function runCheckboxExpressionBrowserTests() {
    const single = fields.incorporated.options;
    const multiple = fields.restricted_commons.options;
    const savedSingle = {...single};
    const savedMultiple = {...multiple};
    const savedRuntime = window._symphonyRuntimeVars;
    let checks = 0;
    const check = (actual, expected, label) => {
        if (actual !== expected) throw new Error(`${label}: ${JSON.stringify(actual)} !== ${JSON.stringify(expected)}`);
        checks++;
    };
    try {
        window._symphonyRuntimeVars = {};
        for (const key of Object.keys(multiple)) multiple[key] = false;
        multiple.patios = true;
        multiple.garages = true;
        single.Incorporated = false;
        let data = buildCurrentEvaluationData(fields);
        const proof = formsdata.ar_Ownership_fields.section_proof;
        check(evalExpressionsSync(null, 'section proof', proof).includes('patios, garages'), true, 'Profile proof list');
        check((await evaluateExpression('ifThen(incorporated, "yes", "no")', data)).value, 'no', 'Unchecked Symfony');
        check((await evaluateExpression('objJoined(restricted_commons, ", ")', data)).value, 'patios, garages', 'Selected Symfony');
        single.Incorporated = true;
        data = buildCurrentEvaluationData(fields);
        check((await evaluateExpression('ifThen(incorporated, "yes", "no")', data)).value, 'yes', 'Checked Symfony');
        for (const key of Object.keys(multiple)) multiple[key] = false;
        data = buildCurrentEvaluationData(fields);
        check((await evaluateExpression('objJoined(restricted_commons)', data)).value,
            '[Nothing selected from list of items]', 'Empty Symfony');
        check(evalExpressionsSync(null, 'section proof', '{objJoined(restricted_commons)}'),
            '[Nothing selected from list of items]', 'Empty JavaScript');
        return `PASS ${checks} live checkbox expression checks`;
    } finally {
        Object.assign(single, savedSingle);
        Object.assign(multiple, savedMultiple);
        window._symphonyRuntimeVars = savedRuntime;
    }
}
