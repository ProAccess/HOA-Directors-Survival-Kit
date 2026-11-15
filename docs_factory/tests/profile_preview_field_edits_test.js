const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const window = {};
const context = vm.createContext({window});
const load = name => vm.runInContext(fs.readFileSync(path.join(root, 'js', name), 'utf8'), context);
load('profile-preview-field-edits.js');
const factory = window.HOAProfilePreviewFieldEdits;
assert.throws(() => factory.create({}, {}), /require isolated fields/);
assert.throws(() => factory.create({fields: {}}, {}), /unavailable/);
load('ed-org-field-edits.js');
assert.throws(() => factory.create({fields: {}}, null), /registry is required/);

const registry = {cai: {edu_org: 'Example', edu_org_abbrev: 'EX', edu_org_logo: 'logo.png'}};
function fields() {
    return {
        edu_id: {value: ' CAI '},
        edu_org: {value: 'Example', placeholder: 'Organization'},
        edu_org_abbrev: {value: 'EX', placeholder: 'Abbreviation'},
        edu_org_logo: {value: 'logo.png'},
        assn_name: {value: 'Association'}
    };
}
const first = fields();
const second = fields();
const live = fields();
window.fields = live;
Object.defineProperty(window, 'localStorage', {get() {throw new Error('Storage must not be accessed');}});
const firstPolicy = factory.create({fields: first}, registry);
const secondPolicy = factory.create({fields: second}, registry);
assert.equal(firstPolicy.handleProfileFieldEdit('edu_org'), false);
assert.equal(firstPolicy.handleProfileFieldEdit('assn_name'), false);
first.edu_org.value = 'Custom';
assert.equal(firstPolicy.handleProfileFieldEdit('edu_org'), true);
assert.equal(first.edu_id.value, '');
assert.equal(first.edu_org_logo.value, '');
assert.equal(first.edu_org.value, 'Custom');
assert.equal(first.edu_org_abbrev.value, 'EX');
assert.equal(second.edu_id.value, ' CAI ');
assert.equal(live.edu_id.value, ' CAI ');
assert.equal(secondPolicy.handleProfileFieldEdit('edu_org'), false);
assert.equal(firstPolicy.handleProfileFieldEdit('edu_org'), false);
assert.throws(() => firstPolicy.handleProfileFieldEdit('not_a_field'), /does not belong/);
const unlinked = {edu_org: {value: 'Custom', placeholder: 'Organization'}};
assert.equal(factory.create({fields: unlinked}, registry).handleProfileFieldEdit('edu_org'), false);

const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
assert.ok(admin.indexOf('/js/ed-org-field-edits.js') < admin.indexOf('/js/profile-preview-field-edits.js'));
assert.ok(admin.includes('window.HOA_CONFIG.educationalOrganizations ='));
assert.doesNotMatch(admin, /HOAProfilePreviewFieldEdits\.create\(/);
console.log('PASS isolated preview field edits reuse unlink rule without live state or storage');
