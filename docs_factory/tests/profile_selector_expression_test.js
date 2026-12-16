const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const errors = [];
const context = vm.createContext({
    fields: {
        formal_name: {value: 'Redwood Acres'},
        incorporated: {value: true},
        state: {value: 'California'},
    },
    console: {error: (...args) => errors.push(args)},
    valueExists() {},
    lengthOf() {},
    pluralize() {},
    upperCase() {},
    lowerCase() {},
    titleCase() {},
    yearsSince() {},
});
function load(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    vm.runInContext(source.slice(from, to), context);
}
load('        function hasText(', '        function insertFile(');
load('        function evaluateTemplateExpression(', '        //=============== End Global Profile Selector Bar');

const description = "{formal_name}{incorporated ? ', a ' + state + ' corporation' : ''}; association";
assert.equal(context.evaluateTemplateExpression(description), 'Redwood Acres, a California corporation; association');
context.fields.incorporated.value = false;
assert.equal(context.evaluateTemplateExpression(description), 'Redwood Acres; association');
assert.equal(context.evaluateTemplateExpression("{hasText(formal_name, 'REDWOOD') ? 'matched' : 'absent'}"), 'matched');
assert.equal(context.evaluateTemplateExpression("{hasText(formal_name, 'Oak') ? 'matched' : 'absent'}"), 'absent');
assert.equal(context.evaluateTemplateExpression('{formal_name}'), 'Redwood Acres');
assert.deepEqual(errors, [], 'Valid selector expressions must not log evaluation errors.');
console.log('PASS profile selector corporation description and production hasText binding');
