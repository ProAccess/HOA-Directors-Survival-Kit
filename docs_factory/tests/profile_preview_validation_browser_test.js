// Run on a disposable Forms Editor page signed in as an administrator.
async function runProfilePreviewValidationTests() {
    const url = '/docs_factory/utilities/form_definition_editor.php';
    const csrf = window.HOA_AUTHOR_CATALOG_CSRF;
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    async function post(data, credentials = 'same-origin') {
        const response = await fetch(url, {
            method: 'POST', credentials, headers: {'Content-Type': 'application/json'},
            body: typeof data === 'string' ? data : JSON.stringify(data)
        });
        return {status: response.status, cache: response.headers.get('cache-control'), body: await response.json()};
    }
    const before = await post({action: 'profile', csrf});
    check(before.body.success && typeof before.body.revision === 'string', 'Administrator profile access required.');
    const fields = {
        name: {type: 'text', errCheck: '{ifThen(name == "", "Enter a name.", "")}'},
        enabled: {type: 'checkbox_h'}
    };
    const values = {name: '', enabled: {pool: true, clubhouse: false}};
    const payload = {action: 'profile_preview_validation', csrf, fields, values};
    const first = await post(payload);
    check(first.status === 200 && first.body.success && first.body.read_only && first.cache.includes('no-store'),
        'Preview response must be successful, read-only and uncached.');
    check(first.body.results.name.status === 'invalid' && first.body.results.name.message === 'Enter a name.' &&
        first.body.results.enabled.status === 'valid', 'Preview must evaluate draft checks and checkbox values.');
    const changed = await post({...payload, fields: {
        ...fields, name: {type: 'text', errCheck: '{ifThen(name == "", "Different draft.", "")}'}
    }});
    check(changed.body.results.name.message === 'Different draft.', 'Changed draft checks must take effect.');
    const unsafe = await post({...payload, fields: {...fields, name: {type: 'text', errCheck: '{unknown(name)}'}}});
    check(unsafe.body.results.name.status === 'error', 'Unsupported expressions must be reported as errors.');
    const missing = await post({...payload, values: {name: ''}});
    check(missing.body.results.enabled.status === 'error', 'Missing values must be reported as errors.');
    for (const bad of [
        {...payload, csrf: 'invalid'},
        {...payload, fields: []},
        {...payload, values: []},
        {...payload, fields: {}},
        {...payload, fields: {'bad-name': {type: 'text'}}, values: {'bad-name': ''}},
        {...payload, fields: {...fields, broken: {type: null}}},
        {...payload, fields: {name: {type: 'text', label: 'extra'}}, values: {name: ''}},
        {...payload, values: {...values, unexpected: 'x'}},
        {...payload, unexpected: true}
    ]) {
        const response = await post(bad);
        const expected = bad.csrf === 'invalid' ? 403 : 422;
        check(response.status === expected && !response.body.success, 'Invalid request must be rejected.');
    }
    const guest = await post(payload, 'omit');
    check(guest.status === 403 && !guest.body.success, 'Unsigned requests must be rejected.');
    const oversized = await post(JSON.stringify({...payload, extra: 'x'.repeat(250001)}));
    check(oversized.status === 422 && !oversized.body.success, 'Oversized requests must be rejected.');
    const after = await post({action: 'profile', csrf});
    check(after.body.revision === before.body.revision, 'Preview validation must not change the saved definition.');
    return `PASS ${checks} draft validation endpoint checks`;
}
