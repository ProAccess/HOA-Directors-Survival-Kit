const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync('js/local-housekeeping.js', 'utf8');

function fixture(statuses) {
    const calls = [];
    const dialogs = [];
    const alerts = [];
    let closed = 0;
    const window = { HOA_LOCAL_HOUSEKEEPING: { csrf: 'fixture-csrf' } };
    vm.runInNewContext(source, {
        window,
        document: { getElementById: () => null },
        URLSearchParams,
        Date,
        setTimeout: callback => { callback(); },
        console: { error: () => {} },
        showDialog: value => dialogs.push(value),
        showAlert: (...args) => alerts.push(args),
        closeDialog: () => { closed++; },
        fetch: async (_url, options) => {
            calls.push(Object.fromEntries(options.body));
            const result = statuses.shift();
            assert.ok(result, 'expected request fixture exists');
            return { ok: result.success, json: async () => result };
        }
    });
    return { api: window.HOALocalHousekeeping, calls, dialogs, alerts, closed: () => closed };
}

async function run() {
    let test = fixture([{ success: true, needsRepair: false, running: false, lastExit: 0 }]);
    await test.api.check();
    assert.equal(test.dialogs.length, 0);
    assert.equal(test.calls.length, 1);

    test = fixture([{ success: true, needsRepair: true, running: false, lastExit: null }]);
    await test.api.check();
    assert.equal(test.calls.length, 1, 'detection never installs without approval');
    assert.equal(test.dialogs.length, 1);
    assert.equal(test.dialogs[0].buttons[0].onClick, 'closeDialog(event)');
    assert.equal(test.dialogs[0].buttons[1].onClick, 'HOALocalHousekeeping.install(event)');

    test = fixture([
        { success: true },
        { success: true, needsRepair: false, running: true, lastExit: null },
        { success: true, needsRepair: false, running: false, lastExit: 0 }
    ]);
    const event = { currentTarget: { disabled: false } };
    await test.api.install(event);
    assert.equal(test.calls[0].approved, '1');
    assert.equal(test.calls[0].csrf, 'fixture-csrf');
    assert.equal(test.calls.length, 3, 'verification waits for first run completion');
    assert.equal(event.currentTarget.disabled, true);
    assert.equal(test.closed(), 1);
    assert.equal(test.alerts[0][1], 'Local housekeeping ready');

    test = fixture([
        { success: true },
        { success: true, needsRepair: false, running: false, lastExit: 1 }
    ]);
    await test.api.install({ currentTarget: {} });
    assert.equal(test.alerts[0][2], 'error');
    assert.match(test.alerts[0][0], /housekeeping failed/);

    test = fixture([{ success: true, needsRepair: false, running: false, lastExit: 1 }]);
    await test.api.check();
    assert.match(test.dialogs[0].dialogMsg, /previous housekeeping run failed/);

    test = fixture([{ success: false, error: 'Not authorized' }]);
    await test.api.check();
    assert.equal(test.dialogs.length, 0);
    assert.equal(test.alerts[0][0], 'Not authorized');
    console.log('PASS developer approval, healthy schedule, first-run verification, failed-run retry and explicit errors');
}

run().catch(error => { console.error(error); process.exitCode = 1; });
