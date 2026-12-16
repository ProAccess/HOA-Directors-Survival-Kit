const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const definition = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
const original = JSON.stringify(definition);
let sequence = 0;
const context = vm.createContext({
    Vue: {observable: value => value}, AbortController, setTimeout, clearTimeout, console
});
context.window = context;
context.crypto = {randomUUID: () => `00000000-0000-4000-8000-${String(++sequence).padStart(12, '0')}`};
for (const name of [
    'profile-smart-select.js', 'profile-form-initializer.js', 'profile-preview-identifiers.js',
    'profile-appearance.js', 'profile-disable-rules.js', 'profile-preview-foundation.js',
    'profile-expression-values.js', 'template-balanced-expressions.js', 'profile-help.js',
    'profile-preview-help.js', 'profile-validation.js', 'profile-preview-validation.js',
    'profile-preview-recheck.js', 'profile-preview-proof.js', 'profile-preview-actions.js',
    'ed-org-field-edits.js', 'profile-preview-field-edits.js', 'profile-preview-services.js'
]) {
    vm.runInContext(fs.readFileSync(path.join(root, 'js', name), 'utf8'), context);
}
const factory = context.HOAProfilePreviewServices;
assert.throws(() => factory.create(definition, {}), /explicit callbacks/);
const requests = [];
function makePreview() {
    const errors = [];
    const proofs = [];
    const completions = [];
    const notifications = [];
    const debug = [];
    let sections = [];
    const preview = factory.create(definition, {
        csrf: 'token', registry: {},
        fetch: (url, init) => new Promise(resolve => requests.push({url, init, resolve})),
        getSections: () => sections,
        onValidationChange() {},
        onCompleteness: result => completions.push(result),
        onHelpUpdated() {},
        onError: (error, source) => errors.push([source, error.message]),
        onDebug: message => debug.push(message),
        notify: message => notifications.push(message),
        showProof: (section, html) => proofs.push([section, html])
    });
    sections = preview.data.sectionNames.map(name => ({
        section_key: name, section: preview.data.formsdata[name],
        applySectionValidation: () => 0
    }));
    return {preview, errors, proofs, completions, notifications, debug};
}
const reply = (index, body) => requests[index].resolve({ok: true, json: async () => body});

async function run() {
    const a = makePreview();
    const b = makePreview();
    const first = a.preview;
    const other = b.preview;
    assert.notEqual(first.data.fields, other.data.fields);
    first.data.fields.assn_name.value = 'First';
    other.data.fields.assn_name.value = 'Second';
    assert.equal(JSON.stringify(definition), original);
    const section = first.data.formsdata.ar_Assets_fields;
    const pending = first.methods.showProfileSectionVerified(section);
    assert.equal(JSON.parse(requests[0].init.body).values.assn_name, 'First');
    reply(0, {success: true, read_only: true, html: '<em>First</em>'});
    assert.equal((await pending).status, 'ready');
    assert.equal(a.proofs[0][1], '<em>First</em>');
    assert.equal(b.proofs.length, 0);

    const stale = first.methods.showProfileSectionVerified(section);
    first.data.fields.assn_name.value = 'Changed';
    assert.equal((await stale).status, 'stale');
    assert.equal(a.proofs.length, 1, 'Cached proof must not display after values change.');
    first.methods.reportProfileSmartSelectRefreshError(null, new Error('Options failed.'));
    assert.deepEqual(a.errors[0], ['smart-select', 'Options failed.']);
    first.methods.logProfileDebug('Preview diagnostic');
    assert.deepEqual(a.debug, ['Preview diagnostic']);
    assert.deepEqual(b.debug, []);

    const validation = first.methods.getProfileComponentValidation();
    const payload = JSON.parse(requests[1].init.body);
    const results = Object.fromEntries(Object.keys(payload.values).map(key =>
        [key, {status: 'valid', message: ''}]));
    reply(1, {success: true, results});
    assert.equal((await validation).status, 'ready');
    assert.equal((await first.methods.recheckProfileAfterSectionValidation()).complete, true);
    assert.equal(a.completions.length, 1);
    assert.equal(b.completions.length, 0);
    const blocked = Object.entries(first.data.fields).find(([, field]) => field.type === 'button');
    assert.ok(blocked);
    first.methods.executeProfileButtonAction({fldname: blocked[0], fld: blocked[1]});
    assert.match(a.notifications[0], /unavailable/);

    first.data.fields.assn_name.value = 'Pending';
    const pendingProof = first.methods.showProfileSectionVerified(section);
    first.dispose();
    first.dispose();
    assert.equal((await pendingProof).status, 'stale');
    assert.equal(requests[2].init.signal.aborted, true);
    assert.equal(a.proofs.length, 1);
    assert.equal((await other.methods.recheckProfileAfterFieldValidation()).status, 'skipped');
    other.dispose();
    const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
    assert.ok(admin.indexOf('profile-preview-foundation.js') < admin.indexOf('profile-preview-services.js'));
    assert.doesNotMatch(admin, /HOAProfilePreviewServices\.create\(/);
    console.log('PASS isolated preview service composition, freshness and teardown');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
