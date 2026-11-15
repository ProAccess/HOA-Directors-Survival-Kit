// Run on a disposable Forms Editor page signed in as an administrator.
async function runProfilePreviewProofEndpointTests() {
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
            body: JSON.stringify(data)
        });
        return {status: response.status, cache: response.headers.get('cache-control'), body: await response.json()};
    }
    const before = await post({action: 'profile', csrf});
    check(before.body.success && typeof before.body.revision === 'string', 'Administrator profile access required.');
    const payload = {
        action: 'profile_preview_proof', csrf,
        proof: '<em>{name}</em><br>{conditionalPlural("count", 2, "home", "")} {objJoined(choices)}',
        types: {name: 'text', count: 'number', choices: 'checkbox_h'},
        values: {name: '<img src=x onerror=alert(1)>', count: '2', choices: {pool: true, deck: false}}
    };
    const first = await post(payload);
    check(first.status === 200 && first.body.success && first.body.read_only && first.cache.includes('no-store'),
        'Preview proof must be successful, read-only and uncached.');
    check(first.body.html === '<em>&lt;img src=x onerror=alert(1)&gt;</em><br>two homes pool',
        'Proof output must use draft data and escape values.');
    const changed = await post({...payload, values: {...payload.values, count: '1'}});
    check(changed.body.success && changed.body.html.includes('one home'), 'Changed draft values must take effect.');
    for (const bad of [
        {...payload, csrf: 'invalid'},
        {...payload, proof: null},
        {...payload, proof: '{missing}'},
        {...payload, proof: '{let("name", "x")}'},
        {...payload, types: []},
        {...payload, values: []},
        {...payload, values: {...payload.values, choices: []}},
        {...payload, types: {...payload.types, count: null}},
        {...payload, values: {name: 'x'}},
        {...payload, values: {...payload.values, extra: 'x'}},
        {...payload, unexpected: true}
    ]) {
        const response = await post(bad);
        check(response.status === (bad.csrf === 'invalid' ? 403 : 422) && !response.body.success,
            'Invalid proof request must be rejected.');
    }
    const guest = await post(payload, 'omit');
    check(guest.status === 403 && !guest.body.success, 'Unsigned requests must be rejected.');
    const oversized = await post({...payload, proof: 'x'.repeat(250001)});
    check(oversized.status === 422 && !oversized.body.success, 'Oversized requests must be rejected.');
    const after = await post({action: 'profile', csrf});
    check(after.body.revision === before.body.revision, 'Preview proof must not change the saved definition.');
    return `PASS ${checks} draft proof endpoint checks`;
}
