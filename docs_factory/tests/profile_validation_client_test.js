const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const requests = [];
const timers = new Map();
const updates = [];
const errors = [];
let timerId = 0;
const context = vm.createContext({
    AbortController,
    setTimeout: fn => {timers.set(++timerId, fn); return timerId;},
    clearTimeout: id => timers.delete(id),
});
context.window = context;
vm.runInContext(fs.readFileSync(path.join(__dirname, '../../js/profile-validation.js'), 'utf8'), context);
let values = {name: 'Alice', phone: '1234567'};
let profileContext = 'normal';
const client = context.HOAProfileValidation.create({
    snapshot: () => ({...values}),
    context: () => profileContext,
    onChange: state => updates.push(state.status),
    onError: error => errors.push(error.message),
    fetch: (_url, options) => new Promise((resolve, reject) => {
        requests.push({options, resolve, reject});
        options.signal.addEventListener('abort', () => reject(new Error('aborted')), {once: true});
    }),
});
const reply = (index, results) => requests[index].resolve({
    ok: true, json: async () => ({success: true, results}),
});
const valid = () => ({name: {status: 'valid', message: ''}, phone: {status: 'valid', message: ''}});

async function run() {
    assert.equal(client.current().status, 'idle');
    const first = client.validate();
    assert.equal(client.current().status, 'pending');
    assert.deepEqual(JSON.parse(requests[0].options.body), {values});
    const duplicate = client.validate();
    assert.equal(requests.length, 1, 'Identical in-flight requests must be shared.');
    reply(0, valid());
    assert.equal((await first).status, 'ready');
    assert.equal((await duplicate).status, 'ready');
    values.phone = '123';
    assert.equal(client.current().status, 'idle', 'A changed snapshot invalidates ready state.');
    const old = client.validate();
    values.phone = '1234567';
    const latest = client.validate();
    assert.equal((await old).status, 'stale');
    reply(2, valid());
    assert.equal((await latest).status, 'ready');
    assert.equal(client.current().status, 'ready');
    values.name = 'Edited during request';
    const edited = client.validate();
    values.phone = '9';
    reply(3, valid());
    assert.equal((await edited).status, 'stale');
    assert.equal(client.current().status, 'idle');

    const invalid = client.validate();
    reply(4, {name: {status: 'valid', message: ''}, phone: {status: 'invalid', message: 'Too short.'}});
    assert.equal((await invalid).results.phone.message, 'Too short.');
    const failed = client.validate();
    reply(5, {name: {status: 'valid', message: ''}, phone: {status: 'error', message: 'Bad expression.'}});
    assert.equal((await failed).status, 'error');
    assert.equal(client.current().results, null);
    const malformed = client.validate();
    reply(6, {name: {status: 'valid', message: ''}});
    assert.equal((await malformed).status, 'error');
    const offline = client.validate();
    requests[7].reject(new Error('network'));
    assert.equal((await offline).status, 'error');
    const timeout = client.validate();
    const timeoutCallback = [...timers.values()][0];
    timeoutCallback();
    assert.equal((await timeout).status, 'error');
    const retry = client.validate();
    reply(9, valid());
    assert.equal((await retry).status, 'ready');
    profileContext = 'author';
    assert.equal(client.current().status, 'idle', 'A mode or profile switch invalidates identical values.');
    client.invalidate();
    assert.equal(client.current().status, 'idle');
    assert.equal(timers.size, 0, 'Completed requests must clear timers.');
    assert.ok(errors.length >= 4, 'Failures must be reported.');
    assert.ok(updates.includes('pending') && updates.includes('error'));

    let reentrantClient, reentrant, resolveReentrant;
    let reentrantRequests = 0;
    reentrantClient = context.HOAProfileValidation.create({
        snapshot: () => ({name: 'Alice'}),
        context: () => 'normal',
        onChange: state => {
            if (state.status === 'pending') reentrant = reentrantClient.validate();
        },
        onError: error => { throw error; },
        fetch: () => {
            reentrantRequests++;
            return new Promise(resolve => {resolveReentrant = resolve;});
        },
    });
    const outer = reentrantClient.validate();
    assert.ok(reentrant && typeof reentrant.then === 'function', 'A reentrant caller must receive the pending promise.');
    assert.equal(reentrantRequests, 1, 'Reentrant validation must not start another request.');
    resolveReentrant({ok: true, json: async () => ({success: true, results: {
        name: {status: 'valid', message: ''},
    }})});
    assert.equal((await outer).status, 'ready');
    assert.equal((await reentrant).status, 'ready');

    let replacedClient, replacement;
    let replacementValue = 'old';
    const replacementRequests = [];
    replacedClient = context.HOAProfileValidation.create({
        snapshot: () => ({name: replacementValue}),
        context: () => 'normal',
        onChange() {},
        onError: () => {
            replacementValue = 'new';
            replacement = replacedClient.validate();
        },
        fetch: () => new Promise((resolve, reject) => replacementRequests.push({resolve, reject})),
    });
    const replaced = replacedClient.validate();
    replacementRequests[0].reject(new Error('offline'));
    assert.equal((await replaced).status, 'stale');
    assert.equal(replacedClient.current().status, 'pending', 'An error callback must not overwrite a newer request.');
    replacementRequests[1].resolve({ok: true, json: async () => ({success: true, results: {
        name: {status: 'valid', message: ''},
    }})});
    assert.equal((await replacement).status, 'ready');

    let invalidatedClient;
    let unexpectedRequests = 0;
    invalidatedClient = context.HOAProfileValidation.create({
        snapshot: () => ({name: 'Alice'}),
        context: () => 'normal',
        onChange: state => {
            if (state.status === 'pending') invalidatedClient.invalidate();
        },
        onError: error => { throw error; },
        fetch: () => {unexpectedRequests++;},
    });
    assert.equal((await invalidatedClient.validate()).status, 'stale');
    assert.equal(unexpectedRequests, 0, 'Invalidation during notification must prevent the obsolete fetch.');

    let ignoreAbortResolve;
    let lateValues = {name: 'old'};
    const ignoredAbort = context.HOAProfileValidation.create({
        snapshot: () => ({...lateValues}),
        context: () => 'normal',
        onChange() {},
        onError() {},
        fetch: () => new Promise(resolve => {ignoreAbortResolve = resolve;}),
    });
    const late = ignoredAbort.validate();
    lateValues = {name: 'new'};
    assert.equal(ignoredAbort.current().status, 'idle');
    ignoreAbortResolve({ok: true, json: async () => ({success: true, results: {
        name: {status: 'valid', message: ''},
    }})});
    assert.equal((await late).status, 'stale', 'A transport that ignores abort cannot apply a stale response.');
    assert.equal(ignoredAbort.current().status, 'idle');

    const hung = ignoredAbort.validate();
    [...timers.values()][0]();
    assert.equal((await hung).status, 'error', 'Timeout must work even when fetch ignores abort.');
    assert.equal(timers.size, 0);

    for (const result of [
        {status: 'valid', message: 'Unexpected message'},
        {status: 'invalid', message: ''},
        {status: 'invalid', message: null},
        {status: 'unexpected', message: 'Bad status'},
    ]) {
        const malformedClient = context.HOAProfileValidation.create({
            snapshot: () => ({name: 'Alice'}),
            context: () => 'normal',
            onChange() {},
            onError() {},
            fetch: async () => ({ok: true, json: async () => ({success: true, results: {name: result}})}),
        });
        assert.equal((await malformedClient.validate()).status, 'error');
    }
    console.log('PASS profile validation client snapshots, stale responses, failures, timeout and retry');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
