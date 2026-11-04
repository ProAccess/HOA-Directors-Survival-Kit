const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../utilities/download_retired_template.php'), 'utf8');
const script = source.match(/<script nonce[^>]*>([\s\S]*?)<\/script>/)[1];
function run(hash) {
    const calls = [];
    const elements = {
        status: {},
        token: {},
        download: {submit() { calls.push('submit'); }}
    };
    vm.runInNewContext(script, {
        URLSearchParams,
        window: {
            location: {hash, pathname: '/docs_factory/utilities/download_retired_template.php'},
            history: {replaceState(state, title, url) { calls.push(url); }}
        },
        document: {getElementById: (id) => elements[id]}
    });
    return {calls, elements};
}
const token = 'a'.repeat(64);
const valid = run('#token=' + token);
assert.equal(valid.elements.token.value, token);
assert.deepEqual(valid.calls, ['/docs_factory/utilities/download_retired_template.php', 'submit']);
assert.equal(valid.elements.download.action, '/docs_factory/utilities/download_retired_template.php');
for (const hash of ['', '#token=bad', '#token=' + token + 'extra']) {
    const invalid = run(hash);
    assert.equal(invalid.calls.length, 1, 'invalid secret must never be submitted');
    assert.match(invalid.elements.status.textContent, /incomplete/);
}
assert.match(source, /method="post"/);
assert.match(source, /\$_POST\['token'\]/);
assert.doesNotMatch(source, /\$_GET\['token'\]/);
console.log('PASS private download fragment is cleared before POST, with no token in access-log URL');
console.log('PASS malformed links fail visibly without a download request');
