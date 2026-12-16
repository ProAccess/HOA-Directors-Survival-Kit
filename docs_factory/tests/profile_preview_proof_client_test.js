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
    setTimeout: fn => { timers.set(++timerId, fn); return timerId; },
    clearTimeout: id => timers.delete(id)
});
context.window = context;
for (const file of ['profile-expression-values.js', 'profile-preview-proof.js']) {
    vm.runInContext(fs.readFileSync(path.join(root, 'js', file), 'utf8'), context);
}
const factory = context.HOAProfilePreviewProof;
assert.throws(() => factory.create({}, {}), /isolated/);
assert.throws(() => factory.create({fields: {}, formsdata: {}}, {}), /dependencies/);

function draft(value) {
    return {
        fields: {
            name: {type: 'text', value},
            choices: {type: 'checkbox_h', options: {pool: true, clubhouse: false}}
        },
        formsdata: {section: {section_proof: '<em>{name}</em>'}}
    };
}
const errors = [[], []];
function options(index) {
    return {
        csrf: 'test-token',
        fetch: (url, init) => new Promise(resolve => requests.push({index, url, init, resolve})),
        onError: error => errors[index].push(error.message)
    };
}
function reply(index, body, ok = true, status = 200) {
    requests[index].resolve({ok, status, json: async () => body});
}

async function run() {
    const firstData = draft('First');
    const secondData = draft('Second');
    const first = factory.create(firstData, options(0));
    const second = factory.create(secondData, options(1));
    const section = firstData.formsdata.section;
    assert.throws(() => first.render(secondData.formsdata.section), /does not belong/);
    const pending = first.render(section);
    const duplicate = first.render(section);
    const other = second.render(secondData.formsdata.section);
    assert.equal(requests.length, 2);
    assert.equal(requests[0].url, '/docs_factory/utilities/form_definition_editor.php');
    assert.deepEqual(JSON.parse(requests[0].init.body), {
        action: 'profile_preview_proof', csrf: 'test-token', proof: '<em>{name}</em>',
        types: {name: 'text', choices: 'checkbox_h'},
        values: {name: 'First', choices: {pool: true, clubhouse: false}}
    });
    reply(0, {success: true, read_only: true, html: '<em>First</em>'});
    reply(1, {success: true, read_only: true, html: '<em>Second</em>'});
    const result = await pending;
    assert.equal((await duplicate), result);
    assert.equal((await other).html, '<em>Second</em>');
    assert.equal(first.isResultCurrent(section, result), true);
    firstData.fields.choices.options.pool = false;
    assert.equal(first.isResultCurrent(section, result), false);
    const old = first.render(section);
    section.section_proof = '{name} changed';
    const latest = first.render(section);
    assert.equal((await old).status, 'stale');
    assert.equal(requests[2].init.signal.aborted, true);
    assert.equal(JSON.parse(requests[3].init.body).proof, '{name} changed');
    reply(3, {success: true, read_only: true, html: 'First changed'});
    const newest = await latest;
    assert.equal(first.isResultCurrent(section, newest), true);
    reply(2, {success: true, read_only: true, html: 'obsolete'});

    first.invalidate();
    const bad = first.render(section);
    reply(4, {success: false, error: 'Invalid proof expression.'}, false, 422);
    assert.equal((await bad).status, 'error');
    assert.equal(errors[0][0], 'Invalid proof expression.');
    const malformed = first.render(section);
    reply(5, {success: true, html: 'unsafe'});
    assert.equal((await malformed).status, 'error');
    assert.match(errors[0][1], /Invalid profile proof response/);
    const timeout = first.render(section);
    assert.equal(timers.size, 1);
    [...timers.values()][0]();
    assert.equal((await timeout).status, 'error');
    assert.match(errors[0][2], /timed out/);
    assert.equal(requests[6].init.signal.aborted, true);
    assert.equal(timers.size, 0);

    const removed = first.render(section);
    delete firstData.formsdata.section;
    reply(7, {success: true, read_only: true, html: 'obsolete'});
    assert.equal((await removed).status, 'stale');
    firstData.formsdata.section = section;
    const changedWithoutRequest = first.render(section);
    firstData.fields.name.value = 'Changed';
    reply(8, {success: true, read_only: true, html: 'obsolete'});
    assert.equal((await changedWithoutRequest).status, 'stale');
    firstData.fields.name.value = 'First';
    const hanging = first.render(section);
    first.dispose();
    first.dispose();
    assert.equal((await hanging).status, 'stale');
    assert.equal(requests[9].init.signal.aborted, true);
    assert.equal(timers.size, 0);
    assert.throws(() => first.render(section), /disposed/);
    assert.equal(errors[1].length, 0);
    second.dispose();

    const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
    assert.ok(admin.indexOf('/js/profile-expression-values.js') < admin.indexOf('/js/profile-preview-proof.js'));
    assert.doesNotMatch(admin, /HOAProfilePreviewProof\.create\(/);
    console.log('PASS preview proof projection, isolation, freshness, retry, timeout and disposal');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
