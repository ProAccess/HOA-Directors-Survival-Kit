const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/admin.php'), 'utf8');
const script = source.slice(source.indexOf('<!-- Backups & Server Health, Restore Files, Recent Errors -->'))
    .match(/<script>([\s\S]*?)<\/script>/)[1];

class Element {
    constructor(tag = 'div') {
        this.tag = tag;
        this.children = [];
        this.listeners = {};
        this.attributes = {};
        this.style = {};
        this.value = '';
        this.disabled = false;
        this.textContent = '';
    }
    set innerHTML(value) {
        assert.equal(value, '', 'history uses DOM text rather than interpolated HTML');
        this.children = [];
    }
    appendChild(child) { this.children.push(child); return child; }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(name, handler) { this.listeners[name] = handler; }
}

const elements = new Map();
const get = (id) => {
    if (!elements.has(id)) elements.set(id, new Element());
    return elements.get(id);
};
const jobs = [
    {
        id: '20261115-031500-abcdef', action: 'housekeeping', state: 'failed',
        requested_by: 'Daily schedule', requested_at: '2026-11-15T03:15:00-08:00',
        started_at: '2026-11-15T03:15:01-08:00', finished_at: '2026-11-15T03:15:02-08:00',
        summary: 'The daily cleanup failed.',
        output: 'Missing table\n<script>alert("not executable")</script>\nAPI_KEY=[REDACTED]'
    },
    { id: '20261115-145800-bbbbbb', action: 'backup_now', state: 'succeeded', summary: 'Off-site backup complete.' },
    { id: '20261115-150000-cccccc', action: 'verify', state: 'running', output: 'Checking snapshot...' }
];
const requests = [];
const copied = [];
const errors = [];
const navigator = { clipboard: { writeText: async (text) => copied.push(text) } };
let nextJobs = jobs;
vm.runInNewContext(script, {
    document: {
        getElementById: get,
        createElement: (tag) => new Element(tag),
        querySelectorAll: () => [],
        querySelector: get
    },
    navigator,
    Option: class extends Element {
        constructor(text, value) { super('option'); this.textContent = text; this.value = value; }
    },
    URLSearchParams,
    console: { error: (...args) => errors.push(args) },
    fetch: async (url, options) => {
        const request = Object.fromEntries(new URLSearchParams(options.body));
        requests.push(request);
        assert.equal(request.action, 'status', 'viewing/copying history never submits work');
        return { json: async () => ({ success: true, jobs: nextJobs, status: {}, errors: {} }) };
    }
});

const flush = () => new Promise(setImmediate);
async function main() {
    await flush();
    const rows = get('opsJobsTable').children;
    assert.equal(rows.length, 3, 'all operation types appear');
    for (const [index, row] of rows.entries()) {
        const result = row.children[3];
        const details = result.children[0];
        assert.equal(details.tag, 'details', 'native keyboard-accessible disclosure');
        assert.equal(details.className, 'ops-job-details', 'compact inline disclosure styling applied');
        assert.equal(details.children[0].textContent, 'View details');
        assert.ok(details.children[0].attributes['aria-label'].includes(jobs[index].id));
        const report = details.children[1].textContent;
        assert.ok(report.includes('Job ID: ' + jobs[index].id));
        assert.ok(report.includes('Status: ' + jobs[index].state));
        assert.equal(details.children[2].type, 'button', 'copy cannot submit a form');
        assert.equal(details.children[3].attributes.role, 'status');
    }
    const details = rows[0].children[3].children[0];
    const report = details.children[1].textContent;
    for (const label of ['Operation: Daily cleanup', 'Requested by: Daily schedule', 'Requested:', 'Started:', 'Finished:', 'Result: The daily cleanup failed.']) {
        assert.ok(report.includes(label), label);
    }
    assert.ok(report.includes(jobs[0].output), 'multiline diagnostics, including HTML-like text, rendered literally');
    assert.equal(details.children[1].children.length, 0, 'diagnostics never parsed as HTML');
    assert.equal(rows[0].children[3].style.color, '#c0392b', 'failed result remains highlighted');
    assert.ok(rows[1].children[3].children[0].children[1].textContent.includes('No diagnostic output recorded.'));
    assert.equal(rows[2].children[3].textContent, 'Running\u2026', 'existing running label preserved');
    const copy = details.children[2];
    const feedback = details.children[3];
    await copy.listeners.click();
    assert.equal(copied[0], report, 'copies exactly the displayed report');
    assert.equal(feedback.textContent, 'Copied.');
    assert.equal(copy.disabled, false);

    navigator.clipboard.writeText = async () => { throw new Error('Permission denied'); };
    await copy.listeners.click();
    assert.ok(feedback.textContent.includes('Copy failed; select and copy'));
    assert.equal(copy.disabled, false, 'failed copy can be retried');
    navigator.clipboard = undefined;
    await copy.listeners.click();
    assert.equal(errors.length, 2, 'denied and unavailable clipboard failures reported explicitly');
    assert.equal(requests.length, 1, 'view/copy controls do not make server requests');
    console.log('PASS activity details for failed, successful, and running jobs; literal output; copy success/failures; read-only behavior');
}
main().catch((error) => { console.error(error); process.exitCode = 1; });
