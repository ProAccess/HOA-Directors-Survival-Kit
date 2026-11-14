const assert = require('node:assert/strict');
const fs = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const {spawn, spawnSync} = require('node:child_process');

const root = path.join(__dirname, '../..');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';

async function run() {
    const probe = net.createServer();
    await new Promise((resolve, reject) => probe.once('error', reject).listen(0, '127.0.0.1', resolve));
    const port = probe.address().port;
    await new Promise(resolve => probe.close(resolve));
    const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'hoa-validation-test-'));
    let server;
    try {
        const session = spawnSync(php, ['-d', `session.save_path=${directory}`, '-r',
            'session_id("testprofilevalidation"); session_start(); $_SESSION["login"] = true; $_SESSION["uid"] = 1; session_write_close();'],
        {cwd: root, encoding: 'utf8'});
        assert.equal(session.status, 0, session.stderr);
        server = spawn(php, ['-d', `session.save_path=${directory}`, '-S', `127.0.0.1:${port}`, '-t', root],
            {cwd: root, stdio: 'ignore'});
        const url = `http://127.0.0.1:${port}/docs_factory/utilities/profile_validation.php`;
        let response;
        for (let attempt = 0; attempt < 50; attempt++) {
            if (server.exitCode !== null) throw new Error(`PHP test server exited: ${server.exitCode}`);
            try {
                response = await fetch(url);
                break;
            } catch (error) {
                if (attempt === 49) throw error;
                await new Promise(resolve => setTimeout(resolve, 50));
            }
        }
        assert.equal(response.status, 405);
        const post = (body, authenticated = true) => fetch(url, {
            method: 'POST',
            headers: {'Content-Type': 'application/json',
                ...(authenticated ? {Cookie: 'PHPSESSID=testprofilevalidation'} : {})},
            body: typeof body === 'string' ? body : JSON.stringify(body),
        });
        for (const authenticated of [false, true]) {
            response = await post('{', authenticated);
            assert.equal(response.status, 422);
            response = await post({values: {}, checks: {phone: ''}}, authenticated);
            assert.equal(response.status, 422, 'Clients must not supply checks.');
            response = await post({values: {unknown_field: 'value'}}, authenticated);
            assert.equal(response.status, 422);
            response = await post(' '.repeat(250001), authenticated);
            assert.equal(response.status, 422);
        }
        const profile = JSON.parse(fs.readFileSync(path.join(root, 'docs_factory/formfields.json'), 'utf8'));
        const values = {};
        for (const section of Object.values(profile)) {
            if (!section || typeof section !== 'object') continue;
            for (const [name, field] of Object.entries(section)) {
                if (!field || typeof field !== 'object' || !field.type) continue;
                if (field.type === 'checkbox' || field.type === 'checkbox_h') {
                    const options = Object.fromEntries(Object.keys(field.options || {}).map(key => [key, false]));
                    values[name] = field.type === 'checkbox' && Object.keys(options).length === 1 ? false : options;
                } else values[name] = field.default_value ?? '';
            }
        }
        Object.assign(values, {mg_type: 'professionally-managed', mg_phone: '123456', mg_name: 'Janet'});
        const responses = [];
        for (const authenticated of [false, true]) {
            response = await post({values}, authenticated);
            assert.equal(response.status, 200);
            assert.match(response.headers.get('cache-control'), /no-store/);
            const body = await response.json();
            assert.equal(body.success, true);
            assert.equal(Object.keys(body.results).length, Object.keys(values).length);
            assert.equal(body.results.mg_phone.status, 'invalid');
            assert.equal(body.results.mg_name.status, 'valid');
            assert.ok(Object.values(body.results).every(result => result.status !== 'error'));
            responses.push(body);
        }
        assert.deepEqual(responses[0], responses[1], 'Guest and signed-in validation must agree.');
        values.mg_type = 'self-managed';
        values.mg_name = '';
        response = await post({values}, false);
        const self = await response.json();
        assert.equal(self.results.mg_phone.status, 'valid');
        assert.equal(self.results.mg_name.status, 'valid');
        delete values.mg_type;
        response = await post({values}, false);
        const missing = await response.json();
        assert.equal(missing.results.mg_type.status, 'error');
        assert.equal(missing.results.mg_phone.status, 'error');
        console.log('PASS guest and signed-in validation, request limits, authoritative checks and full-profile results');
    } finally {
        if (server) {
            if (server.exitCode === null && server.signalCode === null) {
                server.kill();
                await new Promise(resolve => server.once('exit', resolve));
            }
        }
        fs.rmSync(directory, {recursive: true, force: true});
    }
}
run().catch(error => {console.error(error); process.exitCode = 1;});
