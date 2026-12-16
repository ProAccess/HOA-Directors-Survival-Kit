'use strict';

const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('        function conditionalPlural(fn, form, str, post)');
const end = source.indexOf('        function upperCase(text)', start);
assert(start >= 0 && end > start, 'Live conditionalPlural and its numberToWords helper must be present.');

const fields = {
    count: { value: '2' },
    blank: { value: '' },
    zero: { value: '0' },
    one: { value: '1' },
    invalid: { value: 'not a number' },
    decimal: { value: '2.7' },
    negative: { value: '-1' },
    five: { value: '5' }
};
const errors = [];
const context = vm.createContext({ fields, Logger: { debug: message => errors.push(message) } });
vm.runInContext(source.slice(start, end), context);

const cases = [
    ['count', 2, 'two homes, '],
    ['blank', 2, ''],
    ['zero', 2, ''],
    ['one', 2, 'one home, '],
    ['invalid', 2, ''],
    ['decimal', 1, '2.7 homes, '],
    ['negative', 1, '-1 home, '],
    ['unknown', 1, ''],
    [2, 1, '2 homes, '],
    ['2', 1, '2 homes, '],
    [{ value: '2' }, 1, '2 homes, '],
    ['five', 0, 'homes'],
    ['five', '2', '5 homes, ']
];
for (const [value, format, expected] of cases) {
    assert.strictEqual(context.conditionalPlural(value, format, 'home', ', '), expected,
        `Unexpected JavaScript conditionalPlural result for ${JSON.stringify(value)}, format ${format}`);
}
assert.deepStrictEqual(errors, [], 'Characterized cases must not trigger the fallback catch.');
console.log('PASS JavaScript fallback conditionalPlural edge cases characterized');
