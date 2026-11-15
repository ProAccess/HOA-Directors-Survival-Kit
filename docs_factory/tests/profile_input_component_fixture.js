const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../js/profile-form-components.js'), 'utf8');

module.exports = function loadProfileInput(context) {
    if (!context.window) context.window = {};
    vm.runInContext(source, context);
    let component;
    context.window.HOAProfileFormComponents.registerInput({
        component(name, options) {
            assert.equal(name, 'input-item');
            component = options;
        }
    });
    assert.ok(component);
    return component;
};
