const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const source = name => fs.readFileSync(path.join(root, 'js', name), 'utf8');
const definition = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const original = JSON.stringify(definition);
let sequence = 0;
const context = vm.createContext({
    window: {crypto: {randomUUID: () => `00000000-0000-4000-8000-${String(++sequence).padStart(12, '0')}`}},
    console
});
vm.runInContext(source('profile-preview-foundation.js'), context);
assert.ok(Object.isFrozen(context.window.HOAProfilePreviewFoundation));
assert.throws(() => context.window.HOAProfilePreviewFoundation.create(definition), /isolation helpers are unavailable/);
for (const name of ['profile-smart-select.js', 'profile-form-initializer.js',
    'profile-preview-identifiers.js', 'profile-appearance.js', 'profile-disable-rules.js']) {
    vm.runInContext(source(name), context);
}
const first = context.window.HOAProfilePreviewFoundation.create(definition);
const second = context.window.HOAProfilePreviewFoundation.create(definition);
assert.notEqual(first.data.formsdata, second.data.formsdata);
assert.equal(first.data.fields.country, first.data.formsdata.ar_ID_fields.country);
first.data.fields.country.value = 'Changed locally';
assert.notEqual(second.data.fields.country.value, 'Changed locally');
assert.equal(JSON.stringify(definition), original);
for (const method of ['profileControlName', 'profileControlId', 'profileSectionId', 'profileSectionCollapseId']) {
    assert.notEqual(first.methods[method]('same'), second.methods[method]('same'));
}
assert.notEqual(first.methods.profileMarkerId('icon_', 'same'), second.methods.profileMarkerId('icon_', 'same'));
const dialog = {open: true};
const element = {closest: name => name === 'dialog' ? dialog : null, contains: child => child === owned};
const owned = {};
assert.equal(first.methods.getProfileComboPortalContainer.call({$el: element}, {$el: owned}), dialog);
assert.throws(() => first.methods.getProfileComboPortalContainer.call({$el: element}, {$el: {}}), /own open dialog/);
dialog.open = false;
assert.throws(() => first.methods.getProfileComboPortalContainer.call({$el: element}, {$el: owned}), /own open dialog/);
assert.throws(() => first.methods.getProfileComboPortalContainer.call({$el: {closest: () => null}}, {$el: owned}), /own open dialog/);
assert.equal(first.methods.substituteProfileAppearance({section_hue: 42}, 'hsl({section_hue}, 50%, 50%)'),
    'hsl(42, 50%, 50%)');
assert.throws(() => first.methods.substituteProfileAppearance({section_hue: 42}, '{unknown}'),
    /Unsupported profile appearance/);
assert.throws(() => first.methods.substituteProfileAppearance({section_hue: 42}, 'url(https://example.invalid/x)'),
    /Unsupported profile preview appearance CSS/);
const unsafe = JSON.parse(original);
unsafe.ar_ID_fields.section_appearance.section_background_img = 'url(https://example.invalid/x)';
assert.throws(() => context.window.HOAProfilePreviewFoundation.create(unsafe),
    /Unsupported profile preview appearance CSS/);
assert.equal(first.methods.evaluateProfileDisableCondition(
    {fld: {value: 'Homeowners Association'}},
    {condition: '{String(this.fld.value).toLowerCase().includes("homeowners")}'}), true);
assert.throws(() => first.methods.evaluateProfileDisableCondition(
    {fld: {value: 'x'}}, {condition: '{window.mutated=true}'}), /Unsupported profile disable condition/);
assert.notEqual(context.window.mutated, true);

const field = first.data.fields.state_abbr;
assert.ok(first.methods.buildProfileSmartSelectOptions(field, 'us').opts.length > 0);
assert.throws(() => first.methods.buildProfileSmartSelectOptions(second.data.fields.state_abbr, 'us'),
    /does not belong to this profile preview/);
const otherOptions = JSON.stringify(second.data.fields.state_abbr.options);
field.options.option_labels = ['{window.mutated=true}'];
assert.throws(() => first.methods.buildProfileSmartSelectOptions(field, 'us'),
    /Unsupported smart-select label expression/);
assert.equal(JSON.stringify(second.data.fields.state_abbr.options), otherOptions);
assert.equal(context.window.mutated, undefined);
for (const name of ['getProfileComponentValidation', 'readProfileFieldHelp', 'uploadProfileDocument',
    'executeProfileButtonAction', 'showProfileSectionVerified', 'reportProfileSmartSelectRefreshError']) {
    assert.equal(first.methods[name], undefined, `${name} must not silently use a live or placeholder service`);
}

const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
const index = admin.indexOf('profile-preview-foundation.js');
assert.ok(index > admin.indexOf('profile-form-initializer.js'));
assert.ok(index > admin.indexOf('profile-preview-identifiers.js'));
assert.ok(index > admin.indexOf('profile-appearance.js'));
assert.ok(index > admin.indexOf('profile-disable-rules.js'));
assert.ok(index < admin.indexOf('form-definition-editor.js'));
assert.doesNotMatch(admin, /HOAProfilePreviewFoundation\.create\(/);
console.log('PASS profile preview foundation combines isolated state and restricted policies');
