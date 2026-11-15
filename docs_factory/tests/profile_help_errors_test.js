const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadProfileInput = require('./profile_input_component_fixture');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const warnings = [];
let author = false;
const context = vm.createContext({
    fields: {name: {value: 'Redwood'}},
    window: {HOA_CONFIG: {}},
    Logger: {debug() {}, truncate: value => value},
    console: {warn: (...args) => warnings.push(args), log() {}, error() {}},
    isAuthorMode: () => author,
    expressionFieldValue: field => field.value,
    evaluateWithJavaScript: (expression, values) => {
        if (expression === 'name') return values.name;
        if (expression === 'nothing') return null;
        throw new Error('Unknown expression');
    },
    escapeHtml: text => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'),
    HOAProfileHelp: {
        snapshot: () => ({values: {}}),
        read: text => help(text),
    },
});
function load(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from);
    vm.runInContext(source.slice(from, to), context);
}
load('        function evalExpressionsSync(', '        async function resolveExpressions(');
const help = text => context.evalExpressionsSync(null, 'profile help', text, {help: true});
assert.equal(help('For {name}: {missing}, then {name}.'), 'For Redwood: [Help unavailable], then Redwood.');
assert.equal(help('Null: {nothing}.'), 'Null: [Help unavailable].');
assert.equal(context.evalExpressionsSync(null, 'validation', '{missing}'), '{missing}',
    'Validation and other non-help callers retain their existing behavior.');
author = true;
assert.equal(help('Bad: {missing}.'), 'Bad: [Help unavailable: {missing}].');
assert.equal(help('Null: {nothing}.'), 'Null: [Help unavailable: {nothing}].');
assert.ok(warnings.every(args => args[0].includes('profile help') || args[0].includes('validation')));
context.fields.missing = {value: 'available'};
context.evaluateWithJavaScript = (expression, values) => values[expression];
assert.equal(help('Recovered: {missing}.'), 'Recovered: available.');

context.sectionNames = ['details'];
context.formsdata = {details: {
    section_descrip: 'Details',
    example: {label: 'Example', hlpMsg: 'Bad: {<script>}.'},
}};
load('        function getProfileVariables()', '        // Make function globally accessible');
load('        function getVariablesTabContent()', '        function getFunctionsTabContent()');
const description = context.getProfileVariables()[0].variables[0].helpMsg;
assert.match(description, /Help unavailable: \{<script>\}/);
const html = context.getVariablesTabContent();
assert.ok(html.includes('&lt;script&gt;'), 'Author diagnostics must be escaped in the variable list.');
assert.ok(!html.includes('<script>'), 'A failed expression must not become HTML.');
context.HOAProfileHelp.snapshot = () => ({values: {example: false}});
assert.match(context.getVariablesTabContent(), /Current: false/);
context.HOAProfileHelp.snapshot = () => ({values: {example: 0}});
assert.match(context.getVariablesTabContent(), /Current: 0/);
context.HOAProfileHelp.snapshot = () => ({values: {example: '<img>'}});
assert.match(context.getVariablesTabContent(), /Current: &lt;img&gt;/);
assert.match(source, /return HOAProfileHelp\.read\(text, fields, formsdata\)/,
    'The live root must use the shared Symfony help cache.');
const field = loadProfileInput(context);
assert.match(field.methods.getHelp.toString(), /this\.\$root\.readProfileFieldHelp\(this\.fld\.hlpMsg\)/,
    'Profile tooltips must delegate help to their root.');
console.log('PASS help-only errors, author diagnostics, recovery and escaped variable descriptions');
