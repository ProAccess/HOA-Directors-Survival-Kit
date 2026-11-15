const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const moduleSource = fs.readFileSync(path.join(__dirname, '../../js/profile-form-components.js'), 'utf8');
const iconStart = source.indexOf('                        getIconError(iconErrorArray)');
const iconEnd = source.indexOf('\n                    },', iconStart);
assert.ok(iconStart >= 0 && iconEnd > iconStart);
function createElements() {
    const result = new Map();
    for (const id of ['icon_name', 'errMsgID_name']) {
        const classes = new Set();
        result.set(id, {
            textContent: '',
            classList: {add: name => classes.add(name), remove: name => classes.delete(name)},
            classes,
        });
    }
    return result;
}
const elements = createElements();
const otherElements = createElements();
const iconContext = vm.createContext({CSS: {escape: value => value}});
vm.runInContext('var methods = {' + source.slice(iconStart, iconEnd) + '};', iconContext);
const markerId = (prefix, key) => prefix + key;
const row = {section: {name: {}}, $root: {profileMarkerId: markerId}, $el: {querySelector: selector => elements.get(selector.slice(1))}};
const otherRow = {section: {name: {}}, $root: {profileMarkerId: (prefix, key) => 'draft_' + markerId(prefix, key)},
    $el: {querySelector: selector => otherElements.get(selector.slice('#draft_'.length))}};
const maliciousMessage = '<img src=x onerror=alert(1)>';
iconContext.methods.getIconError.call(row, ['name', 'okToError', maliciousMessage]);
assert.equal(elements.get('errMsgID_name').textContent, maliciousMessage);
assert.equal(elements.get('errMsgID_name').innerHTML, undefined, 'Messages must never be inserted as HTML.');
assert.ok(elements.get('errMsgID_name').classes.has('errMsg_status'));
assert.equal(otherElements.get('errMsgID_name').textContent, '', 'A matching field in another row must not be changed.');
iconContext.methods.getIconError.call(otherRow, ['name', 'okToError', 'Other form error.']);
assert.equal(elements.get('errMsgID_name').textContent, maliciousMessage);
assert.ok(otherElements.get('icon_name').classes.has('fld_err_icon_status'));
iconContext.methods.getIconError.call(row, ['name', '', 'A different error.']);
assert.equal(elements.get('errMsgID_name').textContent, 'A different error.', 'An unchanged error state must still refresh its message.');
iconContext.methods.getIconError.call(row, ['name', 'errorToOk', '']);
assert.equal(elements.get('errMsgID_name').textContent, '');
assert.ok(!elements.get('errMsgID_name').classes.has('errMsg_status'));
assert.equal(otherElements.get('errMsgID_name').textContent, 'Other form error.');
assert.ok(otherElements.get('icon_name').classes.has('fld_err_icon_status'));

const dialogs = [];
const calls = [];
const context = vm.createContext({
    CSS: {escape: value => value},
    evalExpressionsSync: (_field, _description, text) => text,
    showDialog: dialog => dialogs.push(dialog),
    confetti() {},
    console: {log() {}},
    window: {},
});
vm.runInContext(moduleSource, context);
context.window.HOAProfileFormComponents.registerSection({
    component(name, options) {
        assert.equal(name, 'input-section');
        context.methods = options.methods;
    }
});
const proofStart = source.indexOf('                        showProfileSectionVerified(section)');
const proofEnd = source.indexOf('                        getProfileComponentValidation()', proofStart);
assert.ok(proofStart >= 0 && proofEnd > proofStart);
vm.runInContext('var proofMethods = {' + source.slice(proofStart, proofEnd) + '};', context);
function sectionMarkers() {
    const markers = new Map();
    for (const prefix of ['sec_err_icon_', 'sec_ok_icon_', 'sec_err_msg_']) {
        const classes = new Set();
        markers.set(prefix + 'ar_GovDocs_fields', {
            classes,
            classList: {add: name => classes.add(name), remove: name => classes.delete(name)}
        });
    }
    return markers;
}
const markers = sectionMarkers();
const otherMarkers = sectionMarkers();
context.errs = 'existing count';
context.okToError = 'existing error transition';
context.errorToOk = 'existing success transition';
const section = {
    $el: {querySelector: selector => markers.get(selector.slice(1))},
    $root: {$emit() {}, profileMarkerId: markerId, showProfileSectionVerified: context.proofMethods.showProfileSectionVerified},
    $refs: {theRow: [
        {$refs: {}},
        {$refs: {theInput: [{fldname: 'name', applyValidationResult: result => {calls.push(result); return ['', result.message];}}]}},
    ]},
    $children: [],
    section: {section_descrip: 'Governing Documents', section_proof: 'Proof text.'},
    section_key: 'ar_GovDocs_fields',
    lastSecState: '',
};
const validResults = {name: {status: 'valid', message: ''}};
assert.equal(context.methods.applySectionValidation.call(section, validResults, false), 0);
assert.equal(dialogs.length, 1, 'Hidden upload rows must not prevent the verification dialog.');
assert.match(dialogs[0].dialogMsg, /Proof text\./);
assert.equal(section.section._section_errors, 0);
assert.ok(markers.get('sec_ok_icon_ar_GovDocs_fields').classes.has('sec_ok_icon_status'));
assert.equal(otherMarkers.get('sec_ok_icon_ar_GovDocs_fields').classes.size, 0);
assert.equal(context.methods.applySectionValidation.call(section, validResults, true), 0);
assert.equal(dialogs.length, 1, 'Silent validation must not show a dialog.');
section.$refs.theRow.push({$refs: {theInput: [{fldname: 'other', applyValidationResult: result => ['', result.message]}]}});
const invalidResults = {...validResults, other: {status: 'invalid', message: 'Required field.'}};
assert.equal(context.methods.applySectionValidation.call(section, invalidResults, false), 1);
assert.equal(section.section.section_errMsg, '1 issue ');
assert.ok(markers.get('sec_err_icon_ar_GovDocs_fields').classes.has('sec_err_icon_status'));
assert.ok(markers.get('sec_err_msg_ar_GovDocs_fields').classes.has('sec_errMsg_status'));
assert.equal(context.errs, 'existing count', 'Section validation must not overwrite shared global state.');
assert.equal(context.okToError, 'existing error transition');
assert.equal(context.errorToOk, 'existing success transition');
assert.equal(otherMarkers.get('sec_err_icon_ar_GovDocs_fields').classes.size, 0);
assert.equal(dialogs.length, 1, 'Invalid entries must not receive a verification dialog.');
assert.deepEqual(calls, [validResults.name, validResults.name, validResults.name], 'Visible inputs must still be validated.');
const localProofs = [];
const separate = {...section, $refs: {theRow: [section.$refs.theRow[1]]},
    section: {section_descrip: 'Draft'}, lastSecState: '',
    $root: {profileMarkerId: markerId, showProfileSectionVerified: value => localProofs.push(value)}};
assert.equal(context.methods.applySectionValidation.call(separate, validResults, false), 0);
assert.equal(localProofs[0], separate.section);
assert.equal(dialogs.length, 1, 'A separate root must not open the live proof dialog.');
assert.equal(context.methods.applySectionValidation.call(separate, validResults, true), 0);
assert.equal(localProofs.length, 1, 'Silent validation must not show a proof.');
const nestedMarkers = sectionMarkers();
let nested = false;
const nestedSection = {
    ...section,
    $el: {querySelector: selector => nestedMarkers.get(selector.slice(1))},
    $refs: {theRow: [section.$refs.theRow[1]]},
    section: {section_descrip: 'Nested'},
    lastSecState: '',
    $root: {profileMarkerId: markerId, showProfileSectionVerified() {}}
};
const outerMarkers = sectionMarkers();
const outerSection = {
    ...section,
    $el: {querySelector: selector => outerMarkers.get(selector.slice(1))},
    section: {section_descrip: 'Outer'},
    lastSecState: '',
    $root: {
        profileMarkerId(prefix, key) {
            if (!nested) {
                nested = true;
                context.methods.applySectionValidation.call(nestedSection, validResults, false);
            }
            return markerId(prefix, key);
        },
        showProfileSectionVerified() { throw new Error('Invalid outer section cannot be verified'); }
    }
};
assert.equal(context.methods.applySectionValidation.call(outerSection, invalidResults, false), 1);
assert.ok(outerMarkers.get('sec_err_icon_ar_GovDocs_fields').classes.has('sec_err_icon_status'),
    'Nested validation must not overwrite the outer section transition.');
assert.ok(outerMarkers.get('sec_err_msg_ar_GovDocs_fields').classes.has('sec_errMsg_status'));
assert.ok(nestedMarkers.get('sec_ok_icon_ar_GovDocs_fields').classes.has('sec_ok_icon_status'));
otherMarkers.get('sec_err_icon_ar_GovDocs_fields').classes.add('sec_err_icon_status');
otherMarkers.get('sec_err_msg_ar_GovDocs_fields').classes.add('sec_errMsg_status');
context.methods.removeSecStatus.call(section);
assert.equal(markers.get('sec_err_icon_ar_GovDocs_fields').classes.size, 0);
assert.equal(markers.get('sec_err_msg_ar_GovDocs_fields').classes.size, 0);
assert.ok(otherMarkers.get('sec_err_icon_ar_GovDocs_fields').classes.has('sec_err_icon_status'));
assert.ok(otherMarkers.get('sec_err_msg_ar_GovDocs_fields').classes.has('sec_errMsg_status'));
const verifyStart = source.indexOf('        function sectionsVerify(silent, results)');
const verifyEnd = source.indexOf('        async function genVerify(', verifyStart);
assert.ok(verifyStart >= 0 && verifyEnd > verifyStart);
const checked = [];
context.window = {app: {$refs: {theSection: [
    {section_key: 'setup'},
    {section_key: 'first', applySectionValidation: (_results, silent) => {checked.push(['first', silent]); return 1;}},
    {section_key: 'second', applySectionValidation: (_results, silent) => {checked.push(['second', silent]); return 0;}},
]}}};
context.sectionNames = ['setup', 'first', 'second'];
vm.runInContext(source.slice(verifyStart, verifyEnd), context);
assert.equal(context.sectionsVerify(true, invalidResults), false);
assert.deepEqual(checked, [['first', true], ['second', true]], 'All sections must be rechecked even after an error.');

const watchStart = source.indexOf('                        this.$watch(\n', source.indexOf('window.app = new Vue'));
const watchEnd = source.indexOf('                        // Cover the default/no-profile-loaded case', watchStart);
assert.ok(watchStart >= 0 && watchEnd > watchStart);
let watchGetter, watchCallback, rechecks = 0;
const root = {
    fields: {mg_type: {type: 'radio', value: 'self-managed'}, amenity: {
        type: 'checkbox_h', value: '', options: {pool: false},
    }},
    $watch(getter, callback) { watchGetter = getter; watchCallback = callback; },
};
context.formVerifiedAtLeastOnce = false;
context.checkSectionsVerified = () => rechecks++;
context.profileValidation = {current() {}};
vm.runInContext('(function () {' + source.slice(watchStart, watchEnd) + '}).call(root);',
    Object.assign(context, {root}));
const before = watchGetter();
root.fields.amenity.options.pool = true;
assert.notEqual(watchGetter(), before, 'Checkbox option changes must be observed.');
watchCallback();
assert.equal(rechecks, 0, 'Unverified forms do not receive automatic full rechecks.');
context.formVerifiedAtLeastOnce = true;
watchCallback();
assert.equal(rechecks, 1, 'Verified profiles recheck when a value changes.');
async function checkStaleSection() {
    let resolve;
    const pending = new Promise(done => {resolve = done;});
    section.$root.getProfileComponentValidation = () => pending;
    section.$root.isProfileComponentValidationCurrent = () => false;
    const validation = context.methods.validateSec.call(section, false);
    resolve({status: 'stale'});
    assert.equal(await validation, null);
    assert.equal(dialogs.length, 1, 'A stale response must not open a proof dialog.');
    console.log('PASS section validation with hidden upload rows, visible errors, silent checks and stale responses');
}
checkStaleSection().catch(error => {console.error(error); process.exitCode = 1;});
