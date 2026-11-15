const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.join(__dirname, '../..');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const requests = [];
const logs = [];
const timers = new Map();
let timerId = 0;
let updates = 0;
let author = false;
const context = vm.createContext({
    Vue: {observable: value => value},
    AbortController,
    console: {warn: (...args) => logs.push(args), error: (...args) => logs.push(args)},
    setTimeout: (fn, delay) => {timers.set(++timerId, {fn, delay}); return timerId;},
    clearTimeout: id => timers.delete(id),
    document: {getElementById: () => null},
});
context.window = context;
function load(start, end) {
    const from = profiler.indexOf(start);
    const to = profiler.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    vm.runInContext(profiler.slice(from, to), context);
}
load('        function expressionFieldValue(', '        // Helper function to call Symfony processor');
load('        function findBalancedExpressions(', '        // Build fix queue from evaluation results');
vm.runInContext(fs.readFileSync(path.join(root, 'js/profile-help.js'), 'utf8'), context);
const help = context.HOAProfileHelp;
help.configure({
    fieldValue: context.expressionFieldValue,
    parse: context.findBalancedExpressions,
    author: () => author,
    updated: () => updates++,
    fetch: (_url, options) => new Promise((resolve, reject) => {
        options.signal.addEventListener('abort', () => reject(new Error('Request timed out')), {once: true});
        requests.push({body: JSON.parse(options.body), resolve, reject});
    }),
});
const definitions = {details: {
    name: {type: 'text', hlpMsg: 'For {name}: {3 + 2}.'},
    enabled: {type: 'checkbox', options: {Yes: false}, hlpMsg: 'Plain help.'},
    options: {type: 'checkbox_h', options: {Patios: false, Garages: false}},
    count: {type: 'number'},
}};
const source = {
    name: {value: 'Redwood'},
    enabled: {value: false, options: {Yes: true}},
    options: {options: {Patios: true, Garages: false}},
    count: {value: '012'},
};
context.fields = source;
context.formsdata = definitions;
const respond = (index, results) => requests[index].resolve({
    ok: true, json: async () => ({success: true, results}),
});
const result = value => ({success: true, result: value});
const tick = () => new Promise(resolve => setImmediate(resolve));
const flush = () => {
    for (const [id, timer] of [...timers]) {
        if (timer.delay === 120) {timers.delete(id); timer.fn();}
    }
};

async function run() {
    const snapshot = help.snapshot(source, definitions);
    assert.equal(snapshot.values.enabled, true, 'Single checkbox must use its option state.');
    assert.deepEqual(JSON.parse(JSON.stringify(snapshot.values.options)), {Patios: true, Garages: false});
    assert.equal(snapshot.types.count, 'number');
    assert.equal(snapshot.values.count, '012', 'Normalization belongs to Symfony, not this transport.');
    assert.equal(help.read('Plain help.', source, definitions), 'Plain help.');
    assert.equal(requests.length, 0);
    assert.equal(help.read('For {name}: {3 + 2}.', source, definitions),
        'For [Loading help...]: [Loading help...].');
    help.read('For {name}: {3 + 2}.', source, definitions);
    assert.equal(timers.size, 1, 'Repeated reads must share a debounced batch.');
    flush();
    assert.equal(requests.length, 1);
    const first = help.ready(source, definitions);
    respond(0, [result('Redwood'), result(5)]);
    const render = await first;
    assert.equal(render('For {name}: {3 + 2}.'), 'For Redwood: 5.');
    assert.equal(help.read('For {name}: {3 + 2}.', source, definitions), 'For Redwood: 5.');
    assert.equal(requests.length, 1, 'Completed snapshots must be reused.');

    source.name.value = 'Old';
    help.read('For {name}: {3 + 2}.', source, definitions);
    flush();
    source.name.value = 'Latest';
    const latest = help.ready(source, definitions);
    respond(2, [result('Latest'), result(5)]);
    await latest;
    const beforeLate = updates;
    respond(1, [result('Old'), result(5)]);
    await tick();
    assert.equal(updates, beforeLate, 'Stale responses must not notify the live UI.');
    assert.equal(help.read('For {name}: {3 + 2}.', source, definitions), 'For Latest: 5.');

    const selected = {name: {value: 'Selected'}, enabled: {value: false}};
    const selectedHelp = help.ready(selected, definitions);
    assert.equal(requests[3].body.values.name, 'Selected', 'Selected profile must have its own snapshot.');
    respond(3, [result('Selected'), result(5)]);
    assert.equal((await selectedHelp)('For {name}: {3 + 2}.'), 'For Selected: 5.');
    assert.equal(source.name.value, 'Latest', 'Help must never replace live profile values.');

    source.name.value = 'Failure';
    const failure = help.ready(source, definitions);
    respond(4, [{success: false, result: null, error: 'Unknown name'}, result(5)]);
    await failure;
    assert.equal(help.read('For {name}: {3 + 2}.', source, definitions), 'For [Help unavailable]: 5.');
    author = true;
    const authorHelp = help.ready(source, definitions);
    respond(5, [{success: false, result: null, error: 'Unknown name'}, result(5)]);
    assert.equal((await authorHelp)('For {name}: {3 + 2}.'), 'For [Help unavailable: {name}]: 5.');
    source.name.value = 'Offline';
    const offline = help.ready(source, definitions);
    requests[6].reject(new Error('Network unavailable'));
    assert.equal((await offline)('For {name}: {3 + 2}.'),
        'For [Help unavailable: {name}]: [Help unavailable: {3 + 2}].');
    source.name.value = 'Recovered';
    const recovered = help.ready(source, definitions);
    respond(7, [result('Recovered'), result(5)]);
    assert.equal((await recovered)('For {name}: {3 + 2}.'), 'For Recovered: 5.');
    assert.ok(logs.length >= 3, 'Technical errors must be logged.');

    const many = {section: {name: {type: 'text', hlpMsg: Array.from({length: 201}, (_, i) => `{${i}}`).join(' ')}}};
    const batchHelp = help.ready({name: ''}, many);
    assert.equal(requests[8].body.expressions.length, 200);
    respond(8, Array.from({length: 200}, (_, i) => result(i)));
    await tick();
    assert.equal(requests[9].body.expressions.length, 1);
    respond(9, [result(200)]);
    assert.equal((await batchHelp)(many.section.name.hlpMsg).split(' ').length, 201);
    source.name.value = 'Malformed';
    const malformed = help.ready(source, definitions);
    requests[10].resolve({ok: true, json: async () => ({success: true, results: []})});
    assert.equal((await malformed)('For {name}: {3 + 2}.'),
        'For [Help unavailable: {name}]: [Help unavailable: {3 + 2}].');
    source.name.value = 'Null result';
    const nullHelp = help.ready(source, definitions);
    respond(11, [result(null), result(5)]);
    assert.equal((await nullHelp)('For {name}: {3 + 2}.'), 'For [Help unavailable: {name}]: 5.');
    source.name.value = 'Timeout';
    const timedOut = help.ready(source, definitions);
    const timeout = [...timers.values()].find(timer => timer.delay === 15000);
    assert.ok(timeout, 'Requests must have a bounded timeout.');
    timeout.fn();
    assert.equal((await timedOut)('For {name}: {3 + 2}.'),
        'For [Help unavailable: {name}]: [Help unavailable: {3 + 2}].');
    const incompleteDefinition = {section: {name: {type: 'text', hlpMsg: 'Missing {name'}}};
    const incomplete = help.ready({name: 'Never render this value'}, incompleteDefinition);
    assert.equal((await incomplete)('Missing {name'), 'Missing [Help unavailable: {name}]',
        'An unclosed expression must not be rendered as successful help.');
    assert.equal(requests.length, 13, 'Incomplete expressions must not be sent as valid expressions.');

    const isolatedRequests = [];
    const isolatedUpdates = [0, 0];
    function makeInstance(index) {
        return help.create({
            fieldValue: context.expressionFieldValue,
            parse: context.findBalancedExpressions,
            author: () => true,
            updated: () => isolatedUpdates[index]++,
            fetch: (_url, options) => new Promise(resolve => {
                isolatedRequests.push({index, body: JSON.parse(options.body), resolve});
            })
        });
    }
    const one = makeInstance(0);
    const two = makeInstance(1);
    assert.notEqual(one.state, two.state);
    assert.notEqual(one.state, help.state);
    const sameSource = {name: {value: 'Draft'}};
    const pendingOne = one.ready(sameSource, definitions);
    const pendingTwo = two.ready(sameSource, definitions);
    assert.equal(isolatedRequests.length, 2, 'Instances must not share requests or cache entries.');
    assert.equal(isolatedRequests[0].body.values.name, 'Draft');
    isolatedRequests[1].resolve({ok: true, json: async () => ({success: true, results: [result('Second'), result(5)]})});
    assert.equal((await pendingTwo)('For {name}: {3 + 2}.'), 'For Second: 5.');
    assert.deepEqual(isolatedUpdates, [0, 1]);
    isolatedRequests[0].resolve({ok: true, json: async () => ({success: true, results: [result('First'), result(5)]})});
    assert.equal((await pendingOne)('For {name}: {3 + 2}.'), 'For First: 5.');
    assert.deepEqual(isolatedUpdates, [1, 1]);
    assert.equal(one.read('For {name}: {3 + 2}.', sameSource, definitions), 'For First: 5.');
    assert.equal(two.read('For {name}: {3 + 2}.', sameSource, definitions), 'For Second: 5.');
    console.log('PASS debounced Symfony help, typed snapshots, selected profiles, stale responses, errors, recovery and batching');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
