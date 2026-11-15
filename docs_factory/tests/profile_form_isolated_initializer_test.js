const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const initializer = fs.readFileSync(path.join(root, 'js/profile-form-initializer.js'), 'utf8');
const smartSelect = fs.readFileSync(path.join(root, 'js/profile-smart-select.js'), 'utf8');
const definition = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const original = JSON.stringify(definition);
const context = vm.createContext({window: {mutated: false}, console});
vm.runInContext(initializer, context);
const initialize = context.window.HOAProfileFormInitializer.initializeIsolated;
assert.throws(() => initialize(definition), /isolated smart-select builder is unavailable/);
vm.runInContext(smartSelect, context);
for (const invalid of [null, undefined, [], 'invalid']) {
    assert.throws(() => initialize(invalid), /profile definition must be an object/);
}

const first = initialize(definition);
const second = initialize(definition);
assert.deepEqual(Array.from(first.sectionNames), Object.keys(definition));
assert.deepEqual(Array.from(second.sectionNames), Array.from(first.sectionNames));
assert.equal(Object.getPrototypeOf(first.fields), null);
assert.equal(first.fields.country, first.formsdata.ar_ID_fields.country);
assert.notEqual(first.formsdata, second.formsdata);
assert.notEqual(first.fields.country, second.fields.country);
assert.ok(first.fields.state_abbr.opts.length > 0);
assert.deepEqual(Array.from(first.fields.state_abbr.opts), Array.from(second.fields.state_abbr.opts));
for (const name of first.sectionNames) {
    for (const row of first.formsdata[name]._rows) {
        for (const item of row) assert.equal(item.fld, first.fields[item.fldname]);
    }
}
first.fields.country.value = 'Draft only';
first.fields.state_abbr.opts.push('Draft option');
assert.notEqual(second.fields.country.value, 'Draft only');
assert.ok(!second.fields.state_abbr.opts.includes('Draft option'));
assert.equal(JSON.stringify(definition), original);

const invalidDefinition = JSON.parse(original);
invalidDefinition.ar_ID_fields.state_abbr.options.option_labels = ['{window.mutated=true}'];
const invalidOriginal = JSON.stringify(invalidDefinition);
assert.throws(() => initialize(invalidDefinition), /Unsupported smart-select label expression/);
assert.equal(context.window.mutated, false);
assert.equal(JSON.stringify(invalidDefinition), invalidOriginal, 'Failed initialization must not mutate the draft.');
assert.equal(first.fields.country.value, 'Draft only', 'A failed initialization must not affect another instance.');

const page = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
assert.ok(page.indexOf('profile-smart-select.js') < page.indexOf('profile-form-initializer.js'));
assert.ok(page.indexOf('profile-form-initializer.js') < page.indexOf('form-definition-editor.js'));
assert.doesNotMatch(page, /initializeIsolated\(/, 'Loading the helpers must not enable the preview.');
console.log('PASS isolated profile initialization clones drafts and uses restricted smart-select evaluation');
