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
context.window.HOAProfileFormComponents.registerTooltip({
    component(name, options) { registrations.push({name, options}); }
});
assert.equal(registrations.length, 1);
assert.equal(registrations[0].name, 'tooltip-item');
assert.equal(registrations[0].options.props.text.name, 'String');
assert.match(registrations[0].options.template, /<slot><\/slot>/);
assert.match(registrations[0].options.template, /<span class="tooltip-text">\{\{ text \}\}<\/span>/);
assert.match(page, /profile-form-components\.js/);
assert.match(admin, /profile-form-components\.js/);
assert.equal((page.match(/HOAProfileFormComponents\.registerTooltip\(Vue\)/g) || []).length, 1);
assert.doesNotMatch(page, /Vue\.component\('tooltip-item'/);
assert.ok(page.indexOf('HOAProfileFormComponents.registerTooltip(Vue)') < page.indexOf('window.app = new Vue'));
assert.doesNotMatch(admin, /registerTooltip\(Vue\)/);
console.log('PASS profile tooltip registration is shared without mounting an editor preview');
