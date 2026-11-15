const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'js/profile-preview-identifiers.js'), 'utf8');
const context = vm.createContext({window: {}});
vm.runInContext(source, context);
const policy = context.window.HOAProfilePreviewIdentifiers;
assert.ok(Object.isFrozen(policy));
assert.throws(() => policy.create(), /Secure UUID generation is required/);

let count = 0;
context.window.crypto = {randomUUID: () => `00000000-0000-4000-8000-${String(++count).padStart(12, '0')}`};
const first = policy.create();
const second = policy.create();
assert.ok(Object.isFrozen(first));
for (const name of ['name', 'with space', 'a"b', "a'b", 'é', 'a/b', 'a%2Fb']) {
    assert.equal(first.profileControlName(name), first.profileControlId(name));
    assert.equal(first.profileControlName(name), first.profileControlName(name));
    for (const method of ['profileControlName', 'profileControlId', 'profileSectionCollapseId', 'profileSectionId']) {
        assert.notEqual(first[method](name), second[method](name));
        assert.throws(() => first[method](''), /non-empty strings/);
        assert.throws(() => first[method](null), /non-empty strings/);
    }
}
assert.notEqual(first.profileControlId('a/b'), first.profileControlId('a%2Fb'));
assert.notEqual(first.profileControlId('example'), first.profileSectionId('example'));
assert.notEqual(first.profileSectionId('example'), first.profileSectionCollapseId('example'));
assert.notEqual(first.profileMarkerId('a', 'b-c'), first.profileMarkerId('a-b', 'c'));
assert.notEqual(first.profileMarkerId('icon_', 'name'), second.profileMarkerId('icon_', 'name'));
assert.notEqual(first.profileMarkerId('icon_', 'name'), first.profileControlId('icon_name'));
assert.throws(() => first.profileMarkerId('', 'name'), /non-empty strings/);
assert.throws(() => first.profileMarkerId('icon_', ''), /non-empty strings/);

const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
assert.match(admin, /profile-preview-identifiers\.js/);
assert.doesNotMatch(admin, /HOAProfilePreviewIdentifiers\.create\(/);
console.log('PASS profile preview identifier namespaces are distinct and validate inputs');
