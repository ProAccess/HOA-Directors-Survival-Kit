const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const timers = new Map();
const requests = [];
let timerId = 0;
const context = vm.createContext({
    AbortController,
    setTimeout: fn => {timers.set(++timerId, fn); return timerId;},
    clearTimeout: id => timers.delete(id)
});
context.window = context;
for (const file of ['profile-expression-values.js', 'profile-validation.js', 'profile-preview-validation.js']) {
    vm.runInContext(fs.readFileSync(path.join(root, 'js', file), 'utf8'), context);
}
const factory = context.HOAProfilePreviewValidation;
assert.throws(() => factory.create({}, {}), /requires isolated fields/);
assert.throws(() => factory.create({fields: {}}, {}), /dependencies/);
function draft(value) {
    return {fields: {
        name: {type: 'text', value, errCheck: '{name}'},
        choices: {type: 'checkbox_h', options: {pool: true, clubhouse: false}}
    }};
}
const updates = [[], []];
const errors = [];
function options(index) {
    return {
        csrf: 'test-token',
        fetch: (url, init) => new Promise(resolve => requests.push({index, url, init, resolve})),
        onChange: state => updates[index].push(state),
        onError: error => errors.push(error.message)
    };
}
const results = message => ({
    name: message ? {status: 'invalid', message} : {status: 'valid', message: ''},
    choices: {status: 'valid', message: ''}
});
const reply = (index, fields) => requests[index].resolve({
    ok: true, json: async () => ({success: true, read_only: true, results: fields})
});

async function run() {
    const firstData = draft('First');
    const secondData = draft('Second');
    const first = factory.create(firstData, options(0));
    const second = factory.create(secondData, options(1));
    const pending = first.getProfileComponentValidation();
    const duplicate = first.getProfileComponentValidation();
    const other = second.getProfileComponentValidation();
    assert.equal(requests.length, 2);
    assert.equal(requests[0].url, '/docs_factory/utilities/form_definition_editor.php');
    assert.deepEqual(JSON.parse(requests[0].init.body), {
        action: 'profile_preview_validation', csrf: 'test-token',
        fields: {name: {type: 'text', errCheck: '{name}'}, choices: {type: 'checkbox_h', errCheck: ''}},
        values: {name: 'First', choices: {pool: true, clubhouse: false}}
    });
    assert.equal(JSON.parse(requests[1].init.body).values.name, 'Second');
    reply(0, results('Enter a name.'));
    reply(1, results(''));
    const ready = await pending;
    assert.equal((await duplicate), ready);
    assert.equal((await other).status, 'ready');
    assert.equal(ready.results.name.message, 'Enter a name.');
    assert.equal(first.isProfileComponentValidationCurrent(ready), true);
    assert.equal(await first.getProfileComponentValidation(), ready);
    firstData.fields.choices.errCheck = '';
    assert.equal(first.isProfileComponentValidationCurrent(ready), true,
        'Initializing an absent check to an empty string must not stale a result.');

    firstData.fields.name.errCheck = '{different}';
    assert.equal(first.isProfileComponentValidationCurrent(ready), false);
    const old = first.getProfileComponentValidation();
    firstData.fields.name.value = 'Changed';
    const latest = first.getProfileComponentValidation();
    assert.equal((await old).status, 'stale');
    assert.equal(requests[2].init.signal.aborted, true);
    assert.equal(JSON.parse(requests[3].init.body).fields.name.errCheck, '{different}');
    reply(3, results(''));
    assert.equal((await latest).status, 'ready');
    reply(2, results('Obsolete'));
    assert.equal(first.isProfileComponentValidationCurrent(ready), false);

    firstData.fields.choices.options.pool = false;
    const failure = first.getProfileComponentValidation();
    assert.equal(JSON.parse(requests[4].init.body).values.choices.pool, false);
    reply(4, {name: {status: 'error', message: 'Bad check.'}, choices: results('').choices});
    assert.equal((await failure).status, 'error');
    assert.ok(errors.length > 0);
    const retry = first.getProfileComponentValidation();
    reply(5, results(''));
    assert.equal((await retry).status, 'ready');

    first.invalidate();
    const hanging = first.getProfileComponentValidation();
    const before = updates[0].length;
    first.dispose();
    first.dispose();
    assert.equal(requests[6].init.signal.aborted, true);
    assert.equal((await hanging).status, 'stale', 'Disposal must settle even if transport ignores abort.');
    assert.equal(timers.size, 0);
    reply(6, results('Late'));
    assert.equal(updates[0].length, before);
    assert.throws(() => first.getProfileComponentValidation(), /disposed/);
    assert.equal((await second.getProfileComponentValidation()).status, 'ready');
    second.dispose();

    const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
    assert.ok(admin.indexOf('/js/profile-validation.js') < admin.indexOf('/js/profile-preview-validation.js'));
    assert.doesNotMatch(admin, /HOAProfilePreviewValidation\.create\(/);
    console.log('PASS preview validation projection, isolation, freshness, retry and disposal');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
