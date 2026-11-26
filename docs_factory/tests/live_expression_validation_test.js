const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const {spawnSync} = require('node:child_process');

const root = path.join(__dirname, '../..');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
const source = fs.readFileSync(path.join(root, 'pages/edit.php'), 'utf8');
const start = source.indexOf('        async function evaluateExpressionForLiveValidation(');
const end = source.indexOf('        // Success detection system', start);
assert.ok(start >= 0 && end > start, 'Cannot find production live-validation helper.');
const values = {
    assn_name: 'Example HOA', mg_type: 'professional', mg_co: 'Example Management',
    mg_address1: '123 Main St', mg_address2: 'Suite 2', mg_city: 'Example City',
    mg_state: 'CA', mg_zip: '94000',
};
const context = vm.createContext({
    console: {log() {}, error() {}},
    window: {},
    fields: Object.fromEntries(Object.entries(values).map(([name, value]) => [name, {value}])),
    selectedTemplateProfile: null,
});
vm.runInContext(source.slice(start, end), context);

// Match callSymfonyProcessor's wrapping contract and use the real PHP pipeline.
context.evaluateExpression = async (expression, variables) => {
    assert.ok(!expression.startsWith('{'), 'Live validation must not double-wrap template expressions.');
    const result = spawnSync(php, ['-r', `
        require getcwd() . '/vendor/autoload.php';
        $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
        $result = (new HOAKit\\TemplateExpressionHandler())->processTemplate(
            '{' . $input['expression'] . '}', $input['variables']);
        echo json_encode($result, JSON_THROW_ON_ERROR);
    `], {cwd: root, input: JSON.stringify({expression, variables}), encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    const response = JSON.parse(result.stdout);
    return response.hasErrors ? {success: false, error: 'Expression evaluation failed'} :
        {success: true, value: response.processedContent};
};

async function main() {
    const short = 'ifThen(!hasText(mg_type, "self"), "administrative insulation\\n\\n", "")';
    const address = 'ifThen(!hasText(mg_type, "self"), " or send it to: " + ifThen(valueExists(mg_co), mg_co + ", ", "") + mg_address1 + "; " + ifThen(mg_address2 > " ", mg_address2 + "; ", "") + mg_city + ", " + mg_state + " " + mg_zip, "")';
    for (const expression of [short, `{${short}}`, `  {${short}}  `]) {
        assert.equal(await context.evaluateExpressionForLiveValidation(expression), 'administrative insulation\n\n');
    }
    assert.equal(await context.evaluateExpressionForLiveValidation(address),
        ' or send it to: Example Management, 123 Main St; Suite 2; Example City, CA 94000');
    context.fields.mg_type.value = 'self-managed';
    assert.equal(await context.evaluateExpressionForLiveValidation(address), '');
    assert.match(await context.evaluateExpressionForLiveValidation('ifThen(!, "yes", "")'), /^\[LIVE_ERROR:/);
    assert.match(await context.evaluateExpressionForLiveValidation('unknownFunction()'), /^\[LIVE_ERROR:/);
    context.evaluateExpression = async () => ({success: true, value: 0});
    assert.equal(await context.evaluateExpressionForLiveValidation('0'), 0, 'Successful zero must not become empty text.');
    context.fields = {};
    assert.match(await context.evaluateExpressionForLiveValidation(short), /^\[LIVE_ERROR: No profile loaded/,
        'Missing profiles must not be mistaken for successful evaluation.');
    console.log('PASS live correction validation: single wrapping, negation, address output, real errors and missing profiles');
}

main().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
