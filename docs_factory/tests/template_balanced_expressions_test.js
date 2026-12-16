const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadBalancedExpressions = require('./template_balanced_expressions_fixture');

const context = vm.createContext({window: {}});
loadBalancedExpressions(context);
const api = context.window.HOATemplateBalancedExpressions;
assert.ok(Object.isFrozen(api));
const plain = result => JSON.parse(JSON.stringify(result));
assert.deepEqual(plain(api.find('Before {3 + 2}, {name}!')), [
    {fullMatch: '{3 + 2}', innerExpression: '3 + 2', startIndex: 7, endIndex: 14},
    {fullMatch: '{name}', innerExpression: 'name', startIndex: 16, endIndex: 22}
]);
assert.deepEqual(plain(api.find('A {ifThen(x, "{literal}", {other})} B')), [
    {fullMatch: '{ifThen(x, "{literal}", {other})}', innerExpression: 'ifThen(x, "{literal}", {other})',
        startIndex: 2, endIndex: 35}
]);
assert.deepEqual(plain(api.find('![x](x.png){width=50% .figure} {3 + 2}')).map(item => item.innerExpression), ['3 + 2']);
assert.deepEqual(plain(api.find('Incomplete {name')), [
    {fullMatch: '{name', innerExpression: 'name', startIndex: 11, endIndex: 16, isIncomplete: true}
]);
assert.deepEqual(plain(api.find('no expressions')), []);
const root = path.join(__dirname, '../..');
const page = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const start = page.indexOf('        function findBalancedExpressions(content)');
const end = page.indexOf('        // Build fix queue from evaluation results', start);
assert.ok(start >= 0 && end > start);
vm.runInContext(page.slice(start, end), context);
assert.deepEqual(plain(context.findBalancedExpressions('{3 + 2}')), plain(api.find('{3 + 2}')));
assert.ok(page.indexOf('template-balanced-expressions.js') < page.indexOf('profile-help.js'));
assert.match(fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8'), /template-balanced-expressions\.js/);
console.log('PASS shared balanced-expression parser and live wrapper');
