const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const editor = fs.readFileSync(path.join(__dirname, '../../pages/edit.php'), 'utf8');
const profiler = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const fields = {
    assn_name: {type: 'text', value: 'Example'},
    restricted_commons: {type: 'checkbox_h', value: '', options: {patios: true, decks: true, garages: false}},
    incorporated: {type: 'checkbox', value: '', options: {Incorporated: true}}
};
let captured;
const context = vm.createContext({
    fields, selectedTemplateProfile: null,
    console: {log() {}, warn() {}, error() {}},
    Logger: {debug() {}, verbose() {}, error() {}, truncate: value => value},
    HOAWorkspaceStorage: {getItem: () => ''},
    resetProgressiveMode() {}, setTestDebugPhase() {}, setPhaseCounts() {}, updateNavCounters() {},
    normalizeErrorsList: items => items,
    processTemplateResults: (errors, content) => content,
    evaluateExpression: async (expression, data) => ({success: true, value: context.evaluateWithJavaScript(expression, data)}),
});
context.window = context;
context.location = {origin: 'https://example.test'};
context.templateDebugger = {reset() {}};
context.buildFixQueueFromEvaluation = async (content, data) => {
    captured = data;
    return {fixQueue: [], evaluatedText: content.replace(/\{([^{}]+)\}/g,
        (_, expression) => context.evaluateWithJavaScript(expression, data))};
};
require('./profile_expression_values_fixture')(context);
function load(source, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    vm.runInContext(source.slice(from, to), context);
}
load(profiler, '        function expressionFieldValue(', '        // Helper function to call Symfony processor');
load(profiler, '        function makeQuoteTolerant(', '        function expressionFieldValue(');
load(profiler, '        function evaluateWithJavaScript(', '        // Helper function to get profile data for expression evaluation');
load(editor, '        async function processTemplateExpressions(', '        // Helper function: Calculate unique sub-expression count');
load(editor, '        async function evaluateExpressionForLiveValidation(', '        // Success detection system');

(async () => {
    const text = 'Result: {objJoined(restricted_commons)}';
    assert.equal(await context.processTemplateExpressions(text), 'Result: patios, decks');
    assert.deepEqual(JSON.parse(JSON.stringify(captured.restricted_commons)), fields.restricted_commons.options);
    assert.equal(captured.incorporated, true, 'single-option checkbox uses its selection');
    assert.equal(await context.evaluateExpressionForLiveValidation('{objJoined(restricted_commons)}'), 'patios, decks');
    fields.restricted_commons.options = {patios: false, decks: false, garages: false};
    assert.equal(await context.processTemplateExpressions(text), 'Result: [Nothing selected from list of items]');
    assert.equal(await context.evaluateExpressionForLiveValidation('{objJoined(restricted_commons)}'),
        '[Nothing selected from list of items]');
    fields.restricted_commons.options.patios = true;
    context.selectedTemplateProfile = fields;
    context.fields = null;
    assert.equal(await context.processTemplateExpressions(text), 'Result: patios',
        'selected profile fallback preserves checkbox groups');
    assert.equal(await context.evaluateExpressionForLiveValidation('{objJoined(restricted_commons)}'), 'patios',
        'live validation selected profile fallback preserves checkbox groups');
    console.log('PASS Test & Debug and live validation preserve selected and empty checkbox groups');
})().catch(error => { console.error(error); process.exitCode = 1; });
