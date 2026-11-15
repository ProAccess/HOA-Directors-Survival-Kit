const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('                        profileControlName(fieldName)');
const end = source.indexOf('                        showProfileSectionVerified(', start);
assert.ok(start >= 0 && end > start);
const context = vm.createContext({});
vm.runInContext('var root = {' + source.slice(start, end) + '};', context);
assert.equal(context.root.profileControlName('example'), 'input_example');
assert.equal(context.root.profileControlId('example'), 'input_example');
assert.equal(context.root.profileSectionCollapseId('example'), 'accordion-example');
assert.equal(context.root.profileMarkerId('icon_', 'example'), 'icon_example');
assert.equal(context.root.profileMarkerId('sec_err_msg_', 'example'), 'sec_err_msg_example');
const templateStart = source.indexOf('                    template: `<div v-if="fld.type');
const templateEnd = source.indexOf('                HOAProfileFormComponents.registerTooltip(Vue);', templateStart);
assert.ok(templateStart >= 0 && templateEnd > templateStart);
const template = source.slice(templateStart, templateEnd);
const names = template.match(/:name="\$root\.profileControlName\(fldname\)"/g) || [];
assert.equal(names.length, 6, 'Text, textarea, smart select, both checkbox layouts and radio use the root name policy.');
assert.doesNotMatch(template, /:name="\\'input_/);
assert.equal((template.match(/:id="\$root\.profileControlId\(fldname\)"/g) || []).length, 3);
assert.equal((template.match(/:for="\$root\.profileControlId\(fldname\)"/g) || []).length, 2);
assert.doesNotMatch(template, /id="input_textarea"/);
assert.doesNotMatch(template, /for="option"/);
assert.equal((template.match(/<label(?: style="margin: 0;")?><input type="(?:checkbox|radio)"/g) || []).length, 3,
    'Checkbox and radio option labels contain their controls.');
const moduleSource = fs.readFileSync(path.join(__dirname, '../../js/profile-form-components.js'), 'utf8');
const componentContext = vm.createContext({window: {}});
vm.runInContext(moduleSource, componentContext);
let rowTemplate;
componentContext.window.HOAProfileFormComponents.registerRow({
    component(name, options) {
        assert.equal(name, 'input-items-row');
        rowTemplate = options.template;
    }
});
assert.match(rowTemplate, /:for="[^"]*\$root\.profileControlId\(item\.fldname\) : null"/);
assert.doesNotMatch(rowTemplate, /for=item\.fldname|fld_\\' \+ \\'item\.fldname/);
console.log('PASS profile control names preserve live names and use the root policy');
