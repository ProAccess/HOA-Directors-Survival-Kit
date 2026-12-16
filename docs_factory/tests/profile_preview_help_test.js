const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const source = name => fs.readFileSync(path.join(root, 'js', name), 'utf8');
const timers = new Map();
const requests = [];
const logs = [];
let timerId = 0;
const context = vm.createContext({
    Vue: {observable: value => value},
    AbortController,
    console: {warn: (...args) => logs.push(args), error: (...args) => logs.push(args)},
    setTimeout: (fn, delay) => {timers.set(++timerId, {fn, delay}); return timerId;},
    clearTimeout: id => timers.delete(id)
});
context.window = context;
vm.runInContext(source('profile-preview-help.js'), context);
const factory = context.HOAProfilePreviewHelp;
assert.throws(() => factory.create(null, {}), /requires isolated fields/);
assert.throws(() => factory.create({fields: {}, formsdata: {}}, {}), /requires fetch and update/);
assert.throws(() => factory.create({fields: {}, formsdata: {}}, {fetch() {}, updated() {}}),
    /dependencies are unavailable/);
for (const name of ['profile-expression-values.js', 'template-balanced-expressions.js', 'profile-help.js']) {
    vm.runInContext(source(name), context);
}
const definitions = () => ({section: {
    name: {type: 'text', value: 'Draft', hlpMsg: 'Hello {name}, enabled: {enabled}.'},
    enabled: {type: 'checkbox', options: {Yes: true}}
}});
function draft(name) {
    const formsdata = definitions();
    formsdata.section.name.value = name;
    return {formsdata, fields: {name: formsdata.section.name, enabled: formsdata.section.enabled}};
}
function flush() {
    for (const [id, timer] of [...timers]) {
        if (timer.delay === 120) {timers.delete(id); timer.fn();}
    }
}
function respond(request, values) {
    request.resolve({ok: true, json: async () => ({
        success: true, results: values.map(result => ({success: true, result}))
    })});
}
const tick = () => new Promise(resolve => setImmediate(resolve));

async function run() {
    const firstData = draft('First');
    const secondData = draft('Second');
    context.fields = {name: {value: 'Live secret'}};
    context.formsdata = definitions();
    const updates = [0, 0];
    const options = index => ({
        fetch: (url, init) => new Promise(resolve => requests.push({
            index, url, signal: init.signal, body: JSON.parse(init.body), resolve
        })),
        updated: () => updates[index]++
    });
    const first = factory.create(firstData, options(0));
    const second = factory.create(secondData, options(1));
    const text = firstData.fields.name.hlpMsg;
    assert.equal(first.readProfileFieldHelp('Plain help'), 'Plain help');
    assert.equal(first.readProfileFieldHelp(text), 'Hello [Loading help...], enabled: [Loading help...].');
    assert.equal(second.readProfileFieldHelp(text), 'Hello [Loading help...], enabled: [Loading help...].');
    flush();
    assert.equal(requests.length, 2);
    assert.equal(requests[0].url, '/docs_factory/utilities/profile_help.php');
    assert.equal(requests[0].body.values.name, 'First');
    assert.equal(requests[0].body.values.enabled, true);
    assert.equal(requests[1].body.values.name, 'Second');
    assert.ok(!JSON.stringify(requests).includes('Live secret'));
    respond(requests[1], ['Second', true]);
    respond(requests[0], ['First', true]);
    await tick();
    assert.deepEqual(updates, [1, 1]);
    assert.equal(first.readProfileFieldHelp(text), 'Hello First, enabled: true.');
    assert.equal(second.readProfileFieldHelp(text), 'Hello Second, enabled: true.');

    firstData.fields.name.value = 'Changed';
    firstData.fields.enabled.options.Yes = false;
    first.refresh();
    flush();
    assert.equal(requests[2].body.values.name, 'Changed');
    assert.equal(requests[2].body.values.enabled, false);
    assert.equal(second.readProfileFieldHelp(text), 'Hello Second, enabled: true.');
    respond(requests[2], ['Changed', false]);
    await tick();
    assert.equal(first.readProfileFieldHelp(text), 'Hello Changed, enabled: false.');

    firstData.fields.name.value = 'Error';
    first.refresh();
    flush();
    requests[3].resolve({ok: false, status: 503});
    await tick();
    assert.equal(first.readProfileFieldHelp(text),
        'Hello [Help unavailable: {name}], enabled: [Help unavailable: {enabled}].');
    assert.ok(logs.some(args => String(args[0]).includes('Profile help unavailable')));

    firstData.fields.name.value = 'Pending';
    first.refresh();
    flush();
    firstData.fields.name.value = 'Queued';
    first.refresh();
    first.dispose();
    first.dispose();
    assert.equal(requests[4].signal.aborted, true);
    assert.equal([...timers.values()].filter(timer => timer.delay === 120).length, 0);
    const beforeLate = updates[0];
    respond(requests[4], ['Late', false]);
    await tick();
    assert.equal(updates[0], beforeLate);
    assert.throws(() => first.readProfileFieldHelp('Plain'), /disposed/);
    assert.throws(() => first.refresh(), /disposed/);
    assert.equal(second.readProfileFieldHelp(text), 'Hello Second, enabled: true.');
    second.dispose();

    const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
    assert.ok(admin.indexOf('/js/vue.js') < admin.indexOf('/js/profile-help.js'));
    assert.ok(admin.indexOf('/js/profile-help.js') < admin.indexOf('/js/profile-preview-help.js'));
    assert.ok(admin.indexOf('/js/template-balanced-expressions.js') < admin.indexOf('/js/profile-preview-help.js'));
    assert.ok(admin.indexOf('/js/profile-expression-values.js') < admin.indexOf('/js/profile-preview-help.js'));
    assert.doesNotMatch(admin, /HOAProfilePreviewHelp\.create\(/);
    console.log('PASS isolated preview help uses draft snapshots, independent caches and disposal');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
