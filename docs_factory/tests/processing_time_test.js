const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../js/processing-time.js'), 'utf8');
const requests = [];
let reply = { success: true, usual_seconds: null, busy: false };
const window = { hoaFetch: async (_url, { body }) => {
    requests.push(Object.fromEntries(body.entries()));
    return { ok: true, json: async () => reply };
} };
vm.runInNewContext(source, { window, FormData, console });
const times = window.HOAProcessingTime;
const settled = () => new Promise(resolve => setImmediate(resolve));
const start = options => times.begin({ url: '/', kind: 'publish', publication: 'guide', format: 'PDF', now: 0, ...options });
const work = (total, done, reason = 'first_time') => ({ ai_topics_total: total, ai_topics_done: done, ai_reason: reason, ai_seconds_per_topic: 9 });

(async () => {
    let run = start({ options: ['test', 'law'], state: 'ms' });
    await settled();
    assert.deepEqual(requests.pop(), { action: 'processingTime', run_kind: 'publish', run_publication: 'guide', run_entry: '', run_format: 'pdf', run_options: 'law+test', run_state: 'MS' });
    assert.equal(times.note(run, 1000), '', 'nothing is promised before runs have been timed');

    // 35 topics at 9 seconds is 5.3 minutes; the margin and rounding make it 7.
    times.customizing(work(35, 0), 0);
    assert.equal(times.note(run, 0), 'Customizing 35 topics to your CC&Rs and Bylaws, which adds about 7 minutes. ' +
        'The results are saved, so your next documents will be faster. About 7 minutes left.');
    for (let done = 1; done <= 20; done++) times.customizing(work(35, done), done * 9000);
    assert.match(times.note(run, 180000), /adds about 7 minutes.*About 3 minutes left\.$/, 'the opening sentence stays put while the time left falls');
    const usualPace = times.note(run, 180000);
    times.customizing(null, 180000);

    times.customizing(work(35, 0), 0);
    for (let done = 1; done <= 20; done++) times.customizing(work(35, done), done * 18000);
    assert.notEqual(times.note(run, 360000), usualPace, 'a slower run gets a longer countdown');
    assert.match(times.note(run, 360000), /About 6 minutes left\.$/);
    assert.match(times.note(run, 360000 + 200000), /Taking longer than usual, still working\.$/, 'a stalled topic is not shown as nearly done');
    times.customizing(null, 560000);

    for (const [reason, opening] of [['documents_changed', 'Your governing documents have changed or were read again. Updating 1 topic adds less than a minute.'],
        ['guidance_updated', 'State guidance has been updated. Refreshing 1 topic adds less than a minute.'],
        ['unheard_of', 'Updating 1 topic for your association, which adds less than a minute.']]) {
        times.customizing(work(1, 0, reason), 0);
        assert.equal(times.note(run, 0), `${opening} Less than a minute left.`);
        times.customizing(null, 0);
    }
    times.customizing(work(0, 0), 0);
    assert.equal(times.note(run, 0), '', 'saved topics are not announced as a delay');

    reply = { success: true, usual_seconds: 110, busy: false };
    run = start();
    await settled();
    assert.equal(times.note(run, 1000), 'This usually takes about 2 minutes.');
    times.customizing(work(10, 0), 10000);
    times.customizing(null, 110000);
    assert.equal(times.note(run, 200000), 'This usually takes about 2 minutes.', 'time spent customizing topics does not count as running late');
    assert.equal(times.note(run, 230000), 'Taking longer than usual, still working.');
    requests.length = 0;
    times.exclude(30000);
    times.end(run, true, 200000);
    times.end(run, true, 900000);
    await settled();
    assert.deepEqual(requests.map(request => request.seconds), ['70'], 'a run is timed once, without the customization or the wait for an answer');

    reply = { success: true, usual_seconds: null, busy: true };
    run = start();
    await settled();
    assert.equal(times.note(run, 0), 'The server is busy, so this may take longer.');
    requests.length = 0;
    const newer = start({ publication: 'Other' });
    times.end(run, false);
    assert.equal(times.current(), newer, 'an older run ending does not disturb a newer one');
    await settled();
    assert.ok(requests.every(request => !('seconds' in request)), 'an unsuccessful run is not timed');
    assert.equal(times.partsLeft([40, 40, 40], 0), 'About 2 minutes left');
    assert.equal(times.partsLeft([40, 40, 40], 39), 'About 2 minutes left', 'the later parts still count in full');
    assert.equal(times.partsLeft([40], 55), 'Less than a minute left', 'a part that runs over does not go below zero');
    assert.equal(times.partsLeft([40, 40], 81), 'Taking longer than usual');
    console.log('PASS processing-time estimates, countdown and records');
})().catch(error => { console.error(error); process.exit(1); });
