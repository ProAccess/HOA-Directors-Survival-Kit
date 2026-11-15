const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const moduleSource = fs.readFileSync(path.join(root, 'js/profile-form-components.js'), 'utf8');
const page = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
const context = vm.createContext({window: {}});
vm.runInContext(moduleSource, context);
assert.ok(Object.isFrozen(context.window.HOAProfileFormComponents));
const registrations = [];
const vue = {
    component(name, options) { registrations.push({name, options}); }
};
context.window.HOAProfileFormComponents.registerSection(vue);
context.window.HOAProfileFormComponents.registerTooltip(vue);
assert.equal(registrations.length, 2);
assert.equal(registrations[0].name, 'input-section');
assert.equal(typeof registrations[0].options.methods.validateSec, 'function');
assert.match(registrations[0].options.template, /<input-items-row/);
assert.equal(registrations[1].name, 'tooltip-item');
assert.equal(registrations[1].options.props.text.name, 'String');
assert.match(registrations[1].options.template, /<slot><\/slot>/);
assert.match(registrations[1].options.template, /<span class="tooltip-text">\{\{ text \}\}<\/span>/);
assert.match(page, /profile-form-components\.js/);
assert.match(admin, /profile-form-components\.js/);
assert.equal((page.match(/HOAProfileFormComponents\.registerTooltip\(Vue\)/g) || []).length, 1);
assert.equal((page.match(/HOAProfileFormComponents\.registerSection\(Vue\)/g) || []).length, 1);
assert.doesNotMatch(page, /Vue\.component\('tooltip-item'/);
assert.doesNotMatch(page, /Vue\.component\('input-section'/);
assert.ok(page.indexOf('HOAProfileFormComponents.registerSection(Vue)') < page.indexOf("Vue.component('input-items-row'"));
assert.ok(page.indexOf('HOAProfileFormComponents.registerTooltip(Vue)') < page.indexOf('window.app = new Vue'));
assert.doesNotMatch(admin, /register(?:Section|Tooltip)\(Vue\)/);
console.log('PASS profile section and tooltip registrations are shared without mounting an editor preview');
