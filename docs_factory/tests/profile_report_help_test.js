const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('        async function createReport()');
const end = source.indexOf('    </script>', start);
assert.ok(start >= 0 && end > start);
const fields = {
    formal_name: {value: 'Redwood'},
    assn_ID: {value: '123'},
    city: {value: 'Example'},
    state: {value: 'CA'},
    example: {value: 'chosen', type: 'text'},
    restricted_commons: {value: '', type: 'checkbox_h', options: {patios: true, garages: false}},
};
const formsdata = {
    details: {
        section_descrip: 'Details',
        example: {label: 'Example', hlpMsg: 'For {formal_name} <please>.'},
        restricted_commons: {label: 'Restricted commons', hlpMsg: 'Common areas.'},
    },
};
let html = '';
let printed = 0;
let blocked = false;
let alert = '';
const context = vm.createContext({
    fields, formsdata,
    window: {open: () => blocked ? null : {
        document: {open() {}, write(text) {html = text;}, close() {}},
        print() {printed++;},
    }},
    evalExpressionsSync: (field, description, text, options) => {
        assert.match(description, /hlpMsg/);
        assert.equal(options.help, true);
        return text.replace('{formal_name}', fields.formal_name.value);
    },
    escapeHtml: text => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'),
    showAlert: message => {alert = message;},
    console,
    structuredClone,
    expressionFieldValue: field => field.value,
    HOAProfileHelp: {
        ready: async captured => text => text.replace('{formal_name}', captured.formal_name.value),
    },
});
vm.runInContext(source.slice(start, end), context);
async function run() {
await context.createReport();
assert.match(html, /For Redwood &lt;please&gt;\./);
assert.match(html, /patios<br>&emsp;garages/);
assert.match(html, /<br>true<br>false/);
assert.equal(printed, 1);
fields.formal_name.value = 'Cypress';
const pending = context.createReport();
fields.formal_name.value = 'Changed while loading';
await pending;
assert.match(html, /For Cypress &lt;please&gt;\./);
assert.match(html, /Profile for Cypress/);
assert.equal(printed, 2, 'The report must be repeatable after profile values change.');
assert.equal(Object.hasOwn(fields.example, 'evaluatedHlpMsg'), false, 'Report help must not mutate profile fields.');
blocked = true;
await context.createReport();
assert.match(alert, /pop-up/i);
console.log('PASS printable profile help, updated values, safe text and blocked pop-up handling');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
