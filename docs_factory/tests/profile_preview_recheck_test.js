const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const context = vm.createContext({window: {}});
vm.runInContext(fs.readFileSync(path.join(root, 'js/profile-preview-recheck.js'), 'utf8'), context);
const factory = context.window.HOAProfilePreviewRecheck;
assert.throws(() => factory.create({}, {}), /isolated/);
assert.throws(() => factory.create({formsdata: {}, sectionNames: ['setup']}, {}), /callbacks/);

function harness() {
    const data = {sectionNames: ['setup', 'first', 'second'], formsdata: {setup: {}, first: {}, second: {}}};
    const calls = [];
    const errors = [];
    const results = [];
    const state = {status: 'ready', results: {name: {status: 'valid', message: ''}}};
    let current = true;
    let counts = [0, 0];
    let validation = async () => state;
    const sections = data.sectionNames.map((name, index) => ({
        section_key: name, section: data.formsdata[name],
        applySectionValidation(received, silent) {
            calls.push([name, received, silent]);
            return counts[index - 1];
        }
    }));
    const instance = factory.create(data, {
        getSections: () => sections,
        getValidation: () => validation(),
        isValidationCurrent: value => current && value === state,
        onResult: result => results.push(result),
        onError: error => errors.push(error.message)
    });
    return {data, sections, calls, errors, results, state, instance,
        counts: value => { counts = value; }, current: value => { current = value; },
        validation: value => { validation = value; }};
}

async function run() {
    const a = harness();
    const b = harness();
    assert.equal((await a.instance.recheckProfileAfterFieldValidation()).status, 'skipped');
    a.counts([1, 0]);
    assert.equal((await a.instance.recheckProfileAfterSectionValidation()).complete, false);
    assert.equal((await a.instance.recheckProfileAfterFieldValidation()).status, 'skipped');
    a.counts([0, 0]);
    assert.equal((await a.instance.recheckProfileAfterSectionValidation()).complete, true);
    a.counts([0, 1]);
    assert.equal((await a.instance.recheckProfileAfterFieldValidation()).complete, false);
    assert.equal(a.calls.length, 6);
    assert.ok(a.calls.every(([name, state, silent]) => name !== 'setup' && state === a.state.results && silent === true));
    assert.equal(b.calls.length, 0);
    assert.equal((await b.instance.recheckProfileAfterSectionValidation()).complete, true);
    a.current(false);
    assert.equal((await a.instance.recheckProfileAfterSectionValidation()).status, 'stale');
    a.current(true);
    a.sections[1].section = b.data.formsdata.first;
    assert.equal((await a.instance.recheckProfileAfterSectionValidation()).status, 'error');
    assert.match(a.errors[0], /rendered sections/);
    a.sections[1].section = a.data.formsdata.first;
    a.counts([undefined, 0]);
    assert.equal((await a.instance.recheckProfileAfterSectionValidation()).status, 'error');
    assert.match(a.errors[1], /invalid error count/);

    a.counts([0, 0]);
    let resolveOld;
    a.validation(() => new Promise(done => { resolveOld = done; }));
    const old = a.instance.recheckProfileAfterSectionValidation();
    a.validation(async () => a.state);
    assert.equal((await a.instance.recheckProfileAfterSectionValidation()).complete, true);
    resolveOld(a.state);
    assert.equal((await old).status, 'stale');

    let resolve;
    a.validation(() => new Promise(done => { resolve = done; }));
    const pending = a.instance.recheckProfileAfterSectionValidation();
    const before = a.results.length;
    a.instance.dispose();
    resolve(a.state);
    assert.equal((await pending).status, 'stale');
    assert.equal(a.results.length, before);
    assert.throws(() => a.instance.recheckProfileAfterFieldValidation(), /disposed/);
    a.instance.dispose();
    b.instance.dispose();
    const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
    assert.ok(admin.includes('/js/profile-preview-recheck.js'));
    assert.doesNotMatch(admin, /HOAProfilePreviewRecheck\.create\(/);
    console.log('PASS isolated section rechecks, completeness, errors and disposal');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
