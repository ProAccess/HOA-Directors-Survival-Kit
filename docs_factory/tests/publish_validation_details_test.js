const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadBalancedExpressions = require('./template_balanced_expressions_fixture');
const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const parser = fs.readFileSync(path.join(root, 'js/template-balanced-expressions.js'), 'utf8');
const optionDeclarations = (profiler + '\n' + parser).match(/const optionToken = [^\n]+/g);
assert.equal(optionDeclarations.length, 3);
for (const declaration of optionDeclarations) {
    const accepts = vm.runInNewContext(`${declaration}\n(value) => new RegExp('^' + optionToken + '(\\\\s+' + optionToken + ')*$').test(value)`);
    for (const options of [
        'position=float-right width=50% adjust_frame_ht=2 close_frame',
        'width=50% position=float-left adjust_frame_ht=-2 close_frame',
        'width=50% pdf_anchor_strict close_frame',
        'width=50% close_frame=true'
    ]) assert.equal(accepts(options), true, options);
    assert.equal(accepts('3 + 2'), false);
    assert.equal(accepts('ifThen(close_frame, 1, 0)'), false);
}
const balancedStart = profiler.indexOf('        function findBalancedExpressions(content)');
const balancedEnd = profiler.indexOf('\n        }', balancedStart) + '\n        }'.length;
const context = vm.createContext({window: {}});
loadBalancedExpressions(context);
const balanced = vm.runInContext(profiler.slice(balancedStart, balancedEnd) + '\nfindBalancedExpressions', context);
assert.equal(balanced('![Caption](image.png){width=50% position=float-left adjust_frame_ht=-2 close_frame}').length, 0);
assert.equal(balanced('{3 + 2}').length, 1);
assert.equal(balanced('{close_frame}').length, 1);
assert.equal(balanced('{missing_variable}').length, 1);
const from = publish.indexOf('            const detailItems =');
const to = publish.indexOf('            // If final pipeline failed', from);
assert.ok(from >= 0 && to > from);
let displayed;
vm.runInNewContext(publish.slice(from, to), {
    error: {
        message: 'Template has 2 errors.',
        includeErrors: [{filePath: 'tables.md', error: 'File not found'}],
        expressionErrors: [{location: 'line 55', error: 'Unknown variable', expression: 'unknown < 3'}]
    },
    templateId: 'Handbook',
    showProcessingStatusInTemplateRow: (id, message) => { displayed = message; }
});
assert.ok(displayed.includes('tables.md'));
assert.ok(displayed.includes('File not found'));
assert.ok(displayed.includes('line 55'));
assert.ok(displayed.includes('unknown &lt; 3'));
assert.ok(publish.includes('validationError.expressionErrors = genResult.expressionErrors || [];'));
assert.ok(publish.includes('if (!templateError.detailsRendered) errMsgEl.innerHTML'));
assert.ok(publish.includes('if (errMsgEl && !error.detailsRendered)'));
console.log('PASS image boolean options, genuine expressions, specific row errors, HTML escaping and detail preservation');
