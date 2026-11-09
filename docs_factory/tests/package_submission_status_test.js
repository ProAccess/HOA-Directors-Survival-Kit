const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../pages/package_publish.php'), 'utf8');
const start = source.indexOf('function displayPackageSubmissionOutcome(');
const end = source.indexOf('\n    /**', start);
assert.ok(start >= 0 && end > start);
const indicator = { style: {} };
const alerts = [];
const context = vm.createContext({
    document: { getElementById: () => indicator },
    showAlert: (message, title, type) => alerts.push({ message, title, type }),
});
vm.runInContext(source.slice(start, end), context);
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: true, issues: [] },
    message: 'Validation passed. Existing catalog entry remains disabled.',
});
assert.equal(indicator.textContent, 'Submitted — catalog disabled');
assert.equal(alerts.at(-1).type, 'warning');
assert.doesNotMatch(alerts.at(-1).message, /validation issues/i);
assert.match(alerts.at(-1).message, /Validation passed/);
assert.equal(alerts.at(-1).title, 'Submitted — Not Yet Visible to Users');
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: true, issues: [] },
});
assert.match(alerts.at(-1).message, /Ask a site administrator to enable it in the Template Catalog/);
assert.match(alerts.at(-1).message, /do not need to rebuild or submit/);
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: false, issues: ['Missing description'] },
});
assert.match(indicator.textContent, /validation issues/);
assert.match(alerts.at(-1).message, /Missing description/);
assert.match(alerts.at(-1).message, /Your package was submitted/);
assert.match(alerts.at(-1).message, /Finalize Publication Info.*Save Publication Properties.*Package Template.*Submit Package/);
assert.match(alerts.at(-1).message, /not visible to users/);
assert.match(alerts.at(-1).message, /catalog administrator must enable it/);
context.displayPackageSubmissionOutcome({
    success: true, published: true, validation: { valid: false, issues: ['Missing title'] },
});
assert.match(alerts.at(-1).message, /currently enabled/);
assert.doesNotMatch(alerts.at(-1).message, /administrator must enable/);
context.displayPackageSubmissionOutcome({
    success: true, published: false, validation: { valid: false, issues: [] },
});
assert.match(alerts.at(-1).message, /Metadata validation did not pass/);
context.displayPackageSubmissionOutcome({ success: false, error: 'Server rejected package' });
assert.equal(indicator.textContent, 'Submission failed');
assert.equal(alerts.at(-1).type, 'error');
const alertCount = alerts.length;
context.displayPackageSubmissionOutcome({
    success: true, published: true, validation: { valid: true, issues: [] },
});
assert.equal(indicator.textContent, '✓ Submitted and enabled');
assert.equal(indicator.style.color, '#28a745');
assert.equal(alerts.length, alertCount);
assert.ok(source.indexOf('displayPackageSubmissionOutcome(publishResult ||') < source.indexOf('// Step 5: Send email notification'));
assert.doesNotMatch(source, /disabled due to validation issues/);
console.log('PASS disabled, validation-failed, enabled, failed, and notification-independent submission statuses');
