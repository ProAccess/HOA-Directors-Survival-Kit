const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

// Test profiles take their association ID from their file name (Profile_<assn_ID>.json);
// normal mode keeps computing it from the address and remembering it in a cookie.
const root = path.join(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
function extract(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, `missing ${start}`);
    return source.slice(from, to);
}

const profile = name => JSON.parse(fs.readFileSync(
    path.join(root, 'docs_factory/authorfiles/1/test_profiles', name), 'utf8'));
const context = vm.createContext({ console: { warn() {}, log() {} } });
vm.runInContext(
    extract('function generateChecksum(', '//=============== Code to save user-entered form fields') +
    extract('function computeAssnIdFromFields(', '//=============== Code to calculate unique author identifier'),
    context
);
let cookieWrites = 0;
context.saveCookie = () => { cookieWrites++; };
function useProfile(data) {
    // fields entries point at formsdata objects, as in the app
    const copy = JSON.parse(JSON.stringify(data));
    context.formsdata = { setup: { assn_ID: copy.assn_ID } };
    context.fields = copy;
    return copy;
}

// The calculation is unchanged: C.P. Lakes's own fields still produce its stored ID
const cpLakes = useProfile(profile('Profile_940437614505CPLAKE.json'));
assert.equal(context.computeAssnIdFromFields(), '940437614505CPLAKE');
assert.equal(cookieWrites, 0, 'computing an ID has no side effects');

// Deliberately mismatch a copy; the author's real test profile need not remain incorrect.
const mismatchedRedwood = profile('Profile_940437866123REDWOO.json');
mismatchedRedwood.assn_ID.value = '940437614505CPLAKE';
const redwood = useProfile(mismatchedRedwood);
assert.equal(redwood.assn_ID.value, '940437614505CPLAKE', 'fixture still has the stored mismatch');
context.applyTestProfileAssnId('Profile_940437866123REDWOO.json');
assert.equal(redwood.assn_ID.value, '940437866123REDWOO');
assert.equal(context.formsdata.setup.assn_ID.value, '940437866123REDWOO', 'displayed ID is updated');
assert.equal(cookieWrites, 0, 'loading a test profile never touches the normal-mode cookie');

// A name without an ID keeps the stored value when loading...
const named = useProfile(mismatchedRedwood);
context.applyTestProfileAssnId('Redwood test.json');
assert.equal(named.assn_ID.value, '940437614505CPLAKE');
// ...and saving it uses the ID computed from the profile's own address and name
context.applyTestProfileAssnId('Redwood test.json', true);
assert.equal(named.assn_ID.value, context.computeAssnIdFromFields());
assert.match(named.assn_ID.value, /^99551\d{4}123REDWOO$/);
assert.equal(cookieWrites, 0);

// Parsing the file name
assert.equal(context.testProfileAssnIdFromFilename('Profile_940437614505CPLAKE.json'), '940437614505CPLAKE');
for (const name of ['Profile_940437614505CPLAKE backup.json', 'Profile_940437866123REDWOO-old.json', 'test_profile.json', '', null]) {
    assert.equal(context.testProfileAssnIdFromFilename(name), '', `no ID in ${name}`);
}

// Normal mode is unchanged: create_assn_ID() computes, displays and remembers the ID
useProfile(profile('Profile_940437614505CPLAKE.json'));
context.formsdata.setup.assn_ID.value = '';
assert.equal(context.create_assn_ID(), '940437614505CPLAKE');
assert.equal(context.formsdata.setup.assn_ID.value, '940437614505CPLAKE');
assert.equal(cookieWrites, 1);
const incomplete = useProfile(cpLakes);
incomplete.zip.value = '';
assert.equal(context.create_assn_ID(), '', 'incomplete fields give an empty ID');
assert.equal(cookieWrites, 1, 'incomplete fields do not touch the cookie');

// Wiring: loading and saving a test profile apply the file-name ID
assert.match(extract('async function loadTestProfileIntoFields(', 'function clearFormForNewTestProfile('),
    /assignFields\(result\.profileData\);\s*applyTestProfileAssnId\(filename\);/);
assert.match(extract('async function saveTestProfile(', 'const JsonData = JSON.stringify(fields)'),
    /applyTestProfileAssnId\(filename, true\);/);

console.log('PASS test profile IDs come from file names; normal-mode ID and cookie unchanged');
