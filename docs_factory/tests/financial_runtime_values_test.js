const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('        async function evaluateExpression(');
const end = source.indexOf('        // Translate JavaScript error messages', start);
assert.ok(start >= 0 && end > start);
let fallbackCalls = 0;
let rejectSymfony = false;
const context = vm.createContext({
    window: {fields: {}, _symphonyRuntimeVars: {}, _fullTemplateData: {}},
    Logger: {debug() {}},
    recordExpressionEvalStat() {},
    appendClientAdaptiveTopicTrace() {},
    callSymfonyProcessor: async (expression) => {
        if (rejectSymfony) throw {error: 'Symfony unavailable', serviceUnavailable: true};
        const name = expression.match(/let\("([^"]+)"/)[1];
        const values = {a: 14, b: 10, total: 24, caption: 'Example'};
        context.window._symphonyRuntimeVars[name] = values[name];
        return {result: ''};
    },
    evaluateWithJavaScript: () => { fallbackCalls++; return ''; }
});
vm.runInContext(source.slice(start, end), context);
(async () => {
    const data = {a: '14', b: '10', total: '1410'};
    for (const expression of ['let("a",14)', 'let("b",10)', 'let("total",a+b)', 'let("caption","Example")']) {
        const result = await context.evaluateExpression(expression, data);
        assert.equal(result.method, 'symfony');
    }
    assert.equal(fallbackCalls, 0, 'Successful Symfony assignments must not be evaluated again.');
    assert.equal(data.total, 24);
    assert.equal(context.window.fields.total.value, 24);
    assert.equal(context.window._fullTemplateData.total, 24);
    assert.equal(data.caption, 'Example');
    rejectSymfony = true;
    const fallback = await context.evaluateExpression('let("fallback",1)', data);
    assert.equal(fallback.method, 'javascript-fallback');
    assert.equal(fallbackCalls, 1, 'Actual Symfony failures retain the fallback.');
    console.log('PASS authoritative Symfony assignments, numeric/string preservation, reassignment and genuine fallback');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
