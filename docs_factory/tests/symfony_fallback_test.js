const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('        async function evaluateExpression(');
const end = source.indexOf('        // Translate JavaScript error messages', start);
const processorStart = source.indexOf('        async function callSymfonyProcessor(');
const processorEnd = source.indexOf('        // Profile data, then JavaScript let()', processorStart);
assert.ok(start >= 0 && end > start && processorStart >= 0 && processorEnd > processorStart);
let scenario;
let fallbackCalls = 0;
let requestData;
const warnings = [];
const context = vm.createContext({
    window: {fields: {}, _symphonyRuntimeVars: {}, _fullTemplateData: {}},
    document: {getElementById: () => null},
    Logger: {debug() {}},
    console: {log() {}, warn(...args) { warnings.push(args); }},
    recordExpressionEvalStat() {},
    appendClientAdaptiveTopicTrace() {},
    translateErrorMessage: async message => message,
    evaluateWithJavaScript: () => { fallbackCalls++; return 'fallback'; },
    hoaAjax(options) {
        requestData = options.data;
        if (scenario.rejectStart) return Promise.reject(new Error('Workspace is changing.'));
        if (scenario.xhr) options.error(scenario.xhr, scenario.status, scenario.error);
        else options.success(scenario.response);
        return Promise.resolve();
    },
});
loadExpressionValues(context);
vm.runInContext(source.slice(start, end), context);
vm.runInContext(source.slice(source.indexOf('        function expressionFieldValue('),
    source.indexOf('        // Helper function to call Symfony processor')), context);
vm.runInContext(source.slice(processorStart, processorEnd), context);

(async () => {
    scenario = {response: {success: true, errorCount: 0, processedContent: '5', runtimeVariables: {total: 5}}};
    let result = await context.evaluateExpression('3 + 2', {});
    assert.equal(result.success, true);
    assert.equal(result.value, '5');
    assert.equal(context.window.fields.total.value, 5);
    assert.equal(fallbackCalls, 0);
    scenario = {response: {success: true, errorCount: 0, processedContent: 'ok'}};
    context.window._symphonyRuntimeVars = {amount: 12, code: '00123', enabled: false};
    result = await context.evaluateExpression('zip', {zip: '01234', num_homes: 7});
    assert.deepEqual(JSON.parse(requestData.variables_json), {zip: '01234', num_homes: 7});
    assert.deepEqual(JSON.parse(requestData.runtimeVariables_json), {amount: 12, code: '00123', enabled: false});
    await context.callSymfonyProcessor(null, {amenities: {type: 'checkbox', value: '', options: {pool: true, spa: false}}}, {}, '{3 + 2}|{zip}');
    assert.deepEqual(JSON.parse(requestData.variables_json), {amenities: {pool: true, spa: false}});
    assert.equal(requestData.content, '{3 + 2}|{zip}');
    assert.equal(Object.hasOwn(requestData, 'variables'), false, 'Only the JSON map should be sent.');
    context.window._symphonyRuntimeVars = [];
    await context.evaluateExpression('zip', {zip: '01234'});
    assert.deepEqual(JSON.parse(requestData.runtimeVariables_json), {}, 'An empty runtime map must remain a JSON object.');
    result = await context.evaluateExpression('amount', {amount: Infinity});
    assert.equal(result.success, false, 'Non-finite values must not silently become null during transport.');
    assert.match(result.error, /Non-finite/);
    context.window._symphonyRuntimeVars = {total: 5};

    scenario = {response: {success: false, errorCount: 1, errors: [{error: '<b>Invalid expression</b>'}],
        runtimeVariables: {total: 99}}};
    result = await context.evaluateExpression('broken()', {});
    assert.equal(result.success, false);
    assert.equal(result.method, 'symfony-error');
    assert.equal(result.authorFriendlyError, '<b>Invalid expression</b>');
    assert.equal(context.window.fields.total.value, 5, 'Failed responses cannot update runtime variables.');
    assert.equal(context.window._symphonyRuntimeVars.total, 5);
    assert.equal(fallbackCalls, 0);

    for (const response of [
        {success: false, error: 'Processing failed'},
        {success: true, errorCount: 0, runtimeVariables: {total: 999}},
    ]) {
        scenario = {response};
        result = await context.evaluateExpression('3 + 2', {});
        assert.equal(result.success, false, 'Malformed and failed service responses must not fall back.');
        assert.equal(result.method, 'symfony-error');
        assert.equal(context.window._symphonyRuntimeVars.total, 5);
    }

    for (const xhr of [{status: 403}, {status: 500, responseJSON: {usingSymfony: true, error: 'Processor failure'}},
        {status: 503, responseJSON: {usingSymfony: true, error: 'Processor failure'}}]) {
        scenario = {xhr, status: 'error', error: 'HTTP error'};
        result = await context.evaluateExpression('3 + 2', {});
        assert.equal(result.success, false, 'HTTP errors from the application must not be hidden.');
        assert.equal(result.method, 'symfony-error');
    }
    scenario = {rejectStart: true};
    result = await context.evaluateExpression('3 + 2', {});
    assert.equal(result.success, false);
    assert.match(result.error, /Workspace is changing/);
    assert.equal(fallbackCalls, 0);

    for (const xhr of [{status: 0}, {status: 502}, {status: 503}, {status: 504}]) {
        scenario = {xhr, status: 'error', error: 'Connection unavailable'};
        result = await context.evaluateExpression('3 + 2', {});
        assert.equal(result.success, true);
        assert.equal(result.method, 'javascript-fallback');
    }
    assert.equal(fallbackCalls, 4);
    assert.equal(warnings.filter(args => args[0].includes('using JavaScript expression fallback')).length, 4,
        'Each use of fallback must report service unavailability.');
    scenario = {xhr: {status: 0}, status: 'abort', error: 'aborted'};
    result = await context.evaluateExpression('3 + 2', {});
    assert.equal(result.success, false, 'Cancelled requests must not fall back.');
    assert.equal(fallbackCalls, 4);
    console.log('PASS authoritative failures, transport-only fallback, runtime isolation and workspace transitions');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
