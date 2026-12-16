const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {spawnSync} = require('node:child_process');
const loadExpressionValues = require('./profile_expression_values_fixture');

const root = path.join(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const profile = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const context = vm.createContext({
    window: {HOA_CONFIG: {}},
    Logger: {debug() {}, truncate: value => String(value)},
    console: {log() {}, warn() {}},
    TextEncoder,
});
loadExpressionValues(context);
function load(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    vm.runInContext(source.slice(from, to), context);
}
load('        function makeQuoteTolerant(', '        // Helper function to call Symfony processor');
load('        function evaluateWithJavaScript(', '        // Helper function to get profile data for expression evaluation');
load('        function valueExists(', '        function valueOf(');
load('        function lengthOf(', '        function parseRequiredNumericValue(');
load('        function parseRequiredNumericValue(', '        function objJoined(');
load('        function hasText(', '        function insertFile(');
load('        function evalExpressionsSync(', '        async function resolveExpressions(');

const definitions = {};
const checks = [];
for (const [section, entries] of Object.entries(profile)) {
    if (!entries || typeof entries !== 'object') continue;
    for (const [name, field] of Object.entries(entries)) {
        if (!field || typeof field !== 'object' || !field.type) continue;
        definitions[name] = field;
        if (typeof field.errCheck === 'string' && field.errCheck.trim()) {
            assert.match(field.errCheck, /^\{[\s\S]+\}$/, `${section}.${name} must be a complete expression`);
            checks.push({section, name, expression: field.errCheck.slice(1, -1)});
        }
    }
}
assert.ok(checks.length >= 40, 'Existing profile validations must be included.');
const types = Object.fromEntries(Object.entries(definitions).map(([name, field]) => [name, field.type]));
const base = Object.fromEntries(Object.entries(definitions).map(([name, field]) => {
    if (field.type === 'checkbox' || field.type === 'checkbox_h') {
        const options = field.options || {};
        return [name, Object.keys(options).length === 1 ? false : {...options}];
    }
    return [name, ''];
}));
const cases = [];
const populated = {
    formal_name: 'Redwood Acres HOA', assn_name: 'Redwood Acres', mg_type: 'professionally-managed',
    mg_reference: 'Community Association Manager', mg_ref: 'Manager', mg_name: 'Morgan Smith',
};
const samples = [
    ['blank', ''], ['one character', 'A'], ['two characters', 'AB'],
    ['zero text', '0'], ['zero number', 0], ['null', null],
    ['whitespace', '  '], ['nonnumeric', 'not-a-number'],
    ['one', '1'], ['two', '2'], ['three', '3'],
    ['large', '5000'], ['unicode', 'é'], ['emoji', '😀'], ['leading zeroes', '01234'],
];
for (const check of checks) {
    for (const [scenario, value] of samples) {
        cases.push({check, scenario, values: {...base, ...populated, [check.name]: value}});
    }
    for (const management of ['self-managed', 'professionally-managed']) {
        cases.push({check, scenario: `management ${management}`, values: {
            ...base, ...populated, mg_type: management, [check.name]: '',
        }});
    }
}
for (const [name, values] of Object.entries({
    num_directors: ['2', '3', '4'],
    yrs_dir_term: ['0', '1', '2'],
    yr_built: ['1599', '1600', '1601'],
    yr_assn: ['1799', '1800', '1801'],
    num_homes: ['1', '2', '10000', '10001'],
    avg_home_value: ['4999', '5000', '5001'],
    dues_monthly: ['9', '10', '11'],
    budget_annual: ['99', '100', '101'],
})) {
    const check = checks.find(item => item.name === name);
    assert.ok(check, `Missing boundary check for ${name}`);
    for (const value of values) {
        cases.push({check, scenario: `boundary ${value}`, values: {...base, ...populated, [name]: value}});
    }
}
const associationTypes = ['Condominium Association', 'Cooperative Association', 'Mixed Use Association',
    'condo', 'co-op', 'Mixed-use', 'Homeowners Association'];
for (const type of associationTypes) {
    for (const value of ['', '0', '1', '50000', '50001']) {
        cases.push({check: checks.find(item => item.name === 'num_homes_bldg'),
            scenario: `building ${type} ${value || 'blank'}`,
            values: {...base, ...populated, assn_type: type, num_homes_bldg: value}});
    }
}
for (const mode of ['self-managed', 'professionally-managed']) {
    for (const value of ['', '123456', '(123) 456-7', '--- ---', '1234567', '+1 (415) 555-1212']) {
        cases.push({check: checks.find(item => item.name === 'mg_phone'),
            scenario: `phone ${mode} ${value || 'blank'}`,
            values: {...base, ...populated, mg_type: mode, mg_phone: value}});
    }
}
for (const mode of ['self-managed', 'professionally-managed']) {
    for (const value of ['', '    ', 'Jane', ' José ', 'Janet', ' José L ']) {
        cases.push({check: checks.find(item => item.name === 'mg_name'),
            scenario: `manager name ${mode} ${value || 'blank'}`,
            values: {...base, ...populated, mg_type: mode, mg_name: value}});
    }
}
for (const name of ['mg_co', 'mg_reference', 'mg_ref', 'mg_email', 'mg_address1', 'mg_city', 'mg_state_abbr', 'mg_state', 'mg_zip']) {
    for (const mode of ['self-managed', 'professionally-managed']) {
        for (const value of ['', 'AB']) {
            cases.push({check: checks.find(item => item.name === name), scenario: `own ${mode} ${value || 'blank'}`,
                values: {...base, ...populated, mg_type: mode, [name]: value}});
        }
    }
}
for (const [expression, values] of [
    ['requireFieldMin(num_directors, 0, "Invalid")', ['', '  ', '0', 0, null, 'not-a-number']],
    ['requireFieldRange(num_directors, 0, 10, "Invalid")', ['', '  ', '0', 0, null, 'not-a-number']],
    ['requireFieldLength(num_directors, 2, "Invalid")', ['é', '😀', 'AB']],
]) {
    for (const value of values) {
        cases.push({check: {name: 'synthetic', expression}, scenario: `synthetic ${JSON.stringify(value)}`,
            values: {...base, ...populated, num_directors: value}});
    }
}
// Exercise the actual dependencies independently, including checks attached to other fields.
for (const check of checks.filter(item => /mg_reference|mg_name|avg_home_value|num_homes/.test(item.expression))) {
    for (const name of ['mg_reference', 'mg_name', 'avg_home_value', 'num_homes']) {
        for (const value of ['', 'A', '1234567']) {
            cases.push({check, scenario: `${name}=${JSON.stringify(value)}`, values: {
                ...base, ...populated, [check.name]: '', [name]: value,
            }});
        }
    }
}
const backend = spawnSync(process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php', ['-r', `
    require 'vendor/autoload.php';
    require 'docs_factory/config.php';
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    $results = [];
    $service = new HOAKit\\ProfileValidationEvaluator();
    $serviceResults = [];
    foreach ($input['cases'] as $case) {
        $handler = new HOAKit\\TemplateExpressionHandler();
        $handler->setVariableTypes($input['types']);
        $results[] = $handler->evaluate($case['check']['expression'], $case['values']);
        $values = $case['values'];
        if (!array_key_exists($case['check']['name'], $values)) $values[$case['check']['name']] = '';
        $serviceResults[] = $service->evaluate(
            [$case['check']['name'] => '{' . $case['check']['expression'] . '}'], $values, $input['types']
        )[$case['check']['name']];
    }
    $guard = [];
    foreach ($input['checks'] as $check) {
        try {
            $guard[$check['name']] = ['success' => true, 'dependencies' =>
                HOAKit\\PureExpressionValidator::dependencies($check['expression'],
                    ['requireFieldLength', 'requireFieldMin', 'requireFieldRange',
                        'ifThen', 'valueExists', 'hasText', 'lengthOf', 'digitCount', 'textCharacterCount'], 'validation', true)];
        } catch (Throwable $error) {
            $guard[$check['name']] = ['success' => false, 'error' => $error->getMessage()];
        }
    }
    $failureCases = [];
    foreach (['missing_validation_xyz', '1 +', 'ifThen(true, null, "")'] as $expression) {
        $handler = new HOAKit\\TemplateExpressionHandler();
        $failureCases[] = $handler->evaluate($expression, []);
    }
    echo json_encode(['results' => $results, 'serviceResults' => $serviceResults, 'guard' => $guard, 'failureCases' => $failureCases],
        JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
`], {cwd: root, input: JSON.stringify({types, cases, checks}), encoding: 'utf8', maxBuffer: 8 * 1024 * 1024});
assert.equal(backend.status, 0, `Symfony comparison failed: ${backend.error || backend.stderr}`);
const {results: server, serviceResults, guard, failureCases} = JSON.parse(backend.stdout);
assert.equal(server.length, cases.length);
const differences = [];
const failures = [];
const outcomes = new Map();
for (const [index, test] of cases.entries()) {
    context.fields = Object.fromEntries(Object.entries(definitions).map(([name, field]) => [name, {type: field.type}]));
    let js;
    try {
        js = {success: true, result: context.evaluateWithJavaScript(test.check.expression, test.values)};
    } catch (error) {
        js = {success: false, error: error.message};
    }
    const php = server[index];
    const service = serviceResults[index];
    outcomes.set(`${test.check.name}:${test.scenario}:${test.check.expression}`, {js, php});
    if (!js.success || !php.success) failures.push({test, js, php});
    else {
        assert.equal(typeof js.result, 'string', `${test.check.name}: validation must return text in JavaScript`);
        assert.equal(typeof php.result, 'string', `${test.check.name}: validation must return text in Symfony`);
        assert.deepEqual(service, {status: js.result === '' ? 'valid' : 'invalid', message: js.result},
            `${test.check.name} (${test.scenario}): isolated service disagrees with live validation`);
        if (js.result !== php.result) differences.push({test, js, php});
    }
}
for (const item of failures) {
    assert.fail(`${item.test.check.name} (${item.test.scenario}): valid profile expression failed evaluation`);
}
assert.deepEqual(differences, [], 'All profile and synthetic validation cases must agree across both evaluators.');
const findOutcome = (name, scenario) => {
    const matches = [...outcomes.entries()].filter(([key]) => key.startsWith(`${name}:${scenario}:`));
    assert.equal(matches.length, 1, `Expected one ${name} / ${scenario} outcome`);
    return matches[0][1];
};
for (const [name, scenario, expected] of [
    ['num_directors', 'boundary 2', false], ['num_directors', 'boundary 3', true],
    ['yr_built', 'boundary 1599', false], ['yr_built', 'boundary 1600', true],
    ['num_homes', 'boundary 1', false], ['num_homes', 'boundary 2', true],
    ['num_homes', 'boundary 10000', true], ['num_homes', 'boundary 10001', false],
    ['avg_home_value', 'boundary 4999', false], ['avg_home_value', 'boundary 5000', true],
    ['dues_monthly', 'boundary 9', false], ['dues_monthly', 'boundary 10', true],
    ['budget_annual', 'boundary 99', false], ['budget_annual', 'boundary 100', true],
    ['address1', 'management self-managed', false], ['address1', 'management professionally-managed', true],
    ['mg_ref', 'management self-managed', true], ['mg_ref', 'management professionally-managed', false],
]) {
    const result = findOutcome(name, scenario);
    assert.equal(result.js.result === '', expected, `${name}: unexpected JavaScript validity at ${scenario}`);
    assert.equal(result.php.result === '', expected, `${name}: unexpected Symfony validity at ${scenario}`);
}
for (const type of associationTypes) {
    for (const value of ['', '0', '1', '50000', '50001']) {
        const valid = type === 'Homeowners Association' || ['1', '50000'].includes(value);
        const result = findOutcome('num_homes_bldg', `building ${type} ${value || 'blank'}`);
        assert.equal(result.js.result === '', valid);
        assert.equal(result.php.result === '', valid);
    }
}
for (const mode of ['self-managed', 'professionally-managed']) {
    for (const [value, enoughDigits] of [['', false], ['123456', false], ['(123) 456-7', true],
        ['--- ---', false], ['1234567', true], ['+1 (415) 555-1212', true]]) {
        const result = findOutcome('mg_phone', `phone ${mode} ${value || 'blank'}`);
        const valid = mode === 'self-managed' || enoughDigits;
        assert.equal(result.js.result === '', valid);
        assert.equal(result.php.result === '', valid);
    }
}
for (const name of ['mg_co', 'mg_reference', 'mg_ref', 'mg_email', 'mg_address1', 'mg_city', 'mg_state_abbr', 'mg_state', 'mg_zip']) {
    for (const mode of ['self-managed', 'professionally-managed']) {
        for (const value of ['', 'AB']) {
            const result = findOutcome(name, `own ${mode} ${value || 'blank'}`);
            const valid = mode === 'self-managed' || value !== '';
            assert.equal(result.js.result === '', valid, `${name}: incorrect field/management dependency`);
            assert.equal(result.php.result === '', valid, `${name}: Symfony dependency differs`);
        }
    }
}
for (const mode of ['self-managed', 'professionally-managed']) {
    for (const [value, longEnough] of [['', false], ['    ', false], ['Jane', false],
        [' José ', false], ['Janet', true], [' José L ', true]]) {
        const result = findOutcome('mg_name', `manager name ${mode} ${value || 'blank'}`);
        const valid = mode === 'self-managed' || longEnough;
        assert.equal(result.js.result === '', valid, 'Manager name JavaScript validity');
        assert.equal(result.php.result === '', valid, 'Manager name Symfony validity');
    }
}
for (const expression of [
    'requireFieldMin(num_directors, 0, "Invalid")',
    'requireFieldRange(num_directors, 0, 10, "Invalid")',
]) {
    for (const [scenario, expected] of [
        ['synthetic ""', 'Invalid'],
        ['synthetic "  "', 'Invalid'],
        ['synthetic null', 'Invalid'],
        ['synthetic 0', ''],
        ['synthetic "0"', ''],
        ['synthetic "not-a-number"', 'Invalid'],
    ]) {
        const result = outcomes.get(`synthetic:${scenario}:${expression}`);
        assert.equal(result.js.result, expected);
        assert.equal(result.php.result, expected);
    }
}
for (const scenario of ['unicode', 'emoji']) {
    const result = findOutcome('name_first', scenario);
    assert.notEqual(result.js.result, '', `One ${scenario} character must not satisfy a two-character minimum.`);
    assert.equal(result.php.result, result.js.result, `Both engines must agree for ${scenario}.`);
}
for (const [scenario, expected] of [['synthetic "é"', 'Invalid'], ['synthetic "😀"', 'Invalid'], ['synthetic "AB"', '']]) {
    const result = outcomes.get(`synthetic:${scenario}:requireFieldLength(num_directors, 2, "Invalid")`);
    assert.equal(result.js.result, expected);
    assert.equal(result.php.result, expected);
}

context.fields = Object.fromEntries(Object.entries(base).map(([name, value]) => [name, {type: types[name], value}]));
for (const expression of ['{missing_validation_xyz}', '{1 +}', '{ifThen(true, null, "")}', '{unfinished']) {
    const result = context.evalExpressionsSync(null, 'validation test', expression);
    assert.equal(result, expression, 'The current synchronous wrapper retains failed or null expressions.');
    assert.notEqual(result, '', 'The current field validator treats nonempty unresolved text as an error.');
}
assert.equal(failureCases[0].success, false, 'An unknown Symfony identifier must fail.');
assert.equal(failureCases[1].success, false, 'A malformed Symfony expression must fail.');
assert.equal(failureCases[2].success, true);
assert.equal(failureCases[2].result, null, 'A null result must not be interpreted as valid.');
const summarise = entries => {
    const groups = new Map();
    for (const {test, js, php} of entries) {
        const key = `${test.check.name}: JS=${JSON.stringify(js.success ? js.result : 'ERROR ' + js.error)}; Symfony=${JSON.stringify(php.success ? php.result : 'ERROR ' + String(php.error).replace(/<[^>]*>/g, '').slice(0, 100))}`;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(test.scenario);
    }
    for (const [key, scenarios] of groups) console.log(`${key} [${scenarios.join(', ')}]`);
};
console.log(`Inventory: ${checks.length} profile checks, ${cases.length} expression evaluations`);
const guardFailures = Object.entries(guard).filter(([, result]) => !result.success);
console.log(`Isolated pure-expression guard rejections: ${guardFailures.length}`);
for (const [name, result] of guardFailures) console.log(`${name}: ${result.error}`);
assert.deepEqual(guardFailures, [], 'Every current profile check must pass the opt-in validation guard.');
for (const [name, expected] of Object.entries({
    mg_phone: ['mg_type', 'mg_phone'],
    mg_name: ['mg_type', 'mg_name'],
    num_homes_bldg: ['assn_type', 'num_homes_bldg'],
})) {
    assert.deepEqual([...guard[name].dependencies].sort(), expected.sort(), `${name}: incorrect guard dependencies`);
}
console.log(`Evaluation failures: ${failures.length}`);
summarise(failures);
console.log(`Result differences: ${differences.length}`);
summarise(differences);
console.log('PASS profile validation comparison completed (differences are characterized, not approved)');
