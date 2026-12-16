// Run in a disposable, hydrated application page.
async function runNumericExpressionTransportTests() {
    const savedRuntime = window._symphonyRuntimeVars;
    const savedFields = new Map(['num_homes', 'test_numeric_total'].map(key =>
        [key, {exists: Object.hasOwn(window.fields, key), value: window.fields[key]}]));
    const fullData = window._fullTemplateData;
    const savedData = new Map(['num_homes', 'test_numeric_total'].map(key =>
        [key, {exists: !!fullData && Object.hasOwn(fullData, key), value: fullData?.[key]}]));
    let checks = 0;
    const check = (actual, expected, label) => {
        if (actual !== expected) throw new Error(`${label}: ${JSON.stringify(actual)} !== ${JSON.stringify(expected)}`);
        checks++;
    };
    try {
        window._symphonyRuntimeVars = {};
        const values = {zip: '01234', assn_ID: '00123', num_homes: '14'};
        check((await evaluateExpression('zip', values)).value, '01234', 'Postal code');
        check((await evaluateExpression('requireFieldLength(zip, 5, "short")', values)).value, '', 'Postal code length');
        check((await evaluateExpression('assn_ID', values)).value, '00123', 'Association identifier');
        check((await evaluateExpression('num_homes + 2', values)).value, '16', 'Numeric profile field');
        check((await evaluateExpression('3 + 2', values)).value, '5', 'Arithmetic');
        await evaluateExpression('let("test_numeric_total", 14)', values);
        await evaluateExpression('let("test_numeric_total", test_numeric_total + 10)', values);
        check(window._symphonyRuntimeVars.test_numeric_total, 24, 'Numeric runtime assignment');
        await evaluateExpression('let("num_homes", "00123")', values);
        check(window._symphonyRuntimeVars.num_homes, '00123', 'Text runtime assignment');
        check((await evaluateExpression('num_homes', values)).value, '00123', 'Runtime name collision');
        check((await callSymfonyProcessor(null, values, {}, '{zip}|{num_homes}|{3 + 2}')).result,
            '01234|00123|5', 'Batch evaluation');

        const url = new URL('../docs_factory/utilities/symfony_expression_processor.php', location.href);
        const send = async fields => {
            const response = await hoaFetch(url.toString(), {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: new URLSearchParams(fields)
            });
            return {status: response.status, body: await response.json()};
        };
        const legacy = await send({action: 'processTemplate', content: '{3 + 2}', 'variables[zip]': '01234'});
        check(legacy.body.processedContent, '5', 'Legacy form request');
        check(Array.isArray(legacy.body.runtimeVariables), false, 'Empty runtime map');
        const checkbox = await send({
            action: 'processTemplate',
            content: '{ifThen(amenities["pool"], "yes", "no")}|{ifThen(amenities["spa"], "yes", "no")}',
            variables_json: JSON.stringify({amenities: {pool: true, spa: false}}),
            runtimeVariables_json: '{}'
        });
        check(checkbox.body.processedContent, 'yes|no', 'Checkbox transport');
        for (const invalid of ['[]', '{bad']) {
            const response = await send({action: 'processTemplate', content: '{3 + 2}', variables_json: invalid});
            check(response.status, 500, 'Invalid JSON status');
            check(response.body.success, false, 'Invalid JSON result');
        }
        return `PASS ${checks} numeric expression transport checks`;
    } finally {
        window._symphonyRuntimeVars = savedRuntime;
        for (const [key, saved] of savedFields) {
            if (saved.exists) window.fields[key] = saved.value;
            else delete window.fields[key];
        }
        if (fullData) {
            for (const [key, saved] of savedData) {
                if (saved.exists) fullData[key] = saved.value;
                else delete fullData[key];
            }
        }
    }
}
