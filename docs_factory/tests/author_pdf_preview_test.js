const assert = require('node:assert/strict');
const fs = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const { spawn, spawnSync } = require('node:child_process');

const root = path.join(__dirname, '../..');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
const sessionDir = fs.mkdtempSync(path.join(os.tmpdir(), 'hoa-pdf-preview-'));
const script = `
session_id('previewtest');
session_start();
$_SESSION = ['login' => $argv[1] === 'yes', 'author_id' => '1'];
session_write_close();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['action' => 'downloadAuthorFile', 'previewAuthorId' => $argv[2], 'pathFile' => $argv[3]];
register_shutdown_function(static function () { fwrite(STDERR, 'HTTP ' . (http_response_code() ?: 200)); });
chdir($argv[4] . '/docs_factory/utilities');
require 'file_functions.php';
`;
async function run() {
  try {
    function request(login, author, file) {
        const result = spawnSync(php, ['-d', `session.save_path=${sessionDir}`, '-r', script,
            login, author, file, root], { maxBuffer: 16 * 1024 * 1024, env: { ...process.env, APP_ENV: 'production' } });
        assert.equal(result.status, 0, result.stderr.toString());
        return { body: result.stdout, status: result.stderr.toString() };
    }
    const guide = 'HOA_Directors_Survival_Kit/Users Guide.pdf';
    const success = request('yes', '1', guide);
    assert.match(success.status, /HTTP 200$/);
    assert.deepEqual(success.body, fs.readFileSync(path.join(root, 'docs_factory/authorfiles/1/templates', guide)));
    for (const [login, author] of [['no', '1'], ['yes', '2']]) {
        const denied = request(login, author, guide);
        assert.match(denied.status, /HTTP 403$/);
        assert.doesNotMatch(denied.body.toString(), /^%PDF-/);
    }
    assert.match(request('yes', '1', 'HOA_Directors_Survival_Kit/missing.pdf').status, /HTTP 404$/);
    const setup = spawnSync(php, ['-d', `session.save_path=${sessionDir}`, '-r', `
        session_id('previewhttp');
        session_start();
        $_SESSION = ['login' => true, 'is_author' => true, 'author_id' => '1', 'uid' => 17];
        session_write_close();
    `]);
    assert.equal(setup.status, 0, setup.stderr.toString());
    const probe = net.createServer();
    await new Promise((resolve, reject) => probe.once('error', reject).listen(0, '127.0.0.1', resolve));
    const port = probe.address().port;
    await new Promise(resolve => probe.close(resolve));
    const server = spawn(php, ['-d', `session.save_path=${sessionDir}`, '-S', `127.0.0.1:${port}`, '-t', root],
        { cwd: root, stdio: 'ignore', env: { ...process.env, APP_ENV: 'production' } });
    let serverError;
    server.on('error', error => { serverError = error; });
    try {
        const base = `http://127.0.0.1:${port}/docs_factory/utilities/file_functions.php`;
        const body = () => {
            const form = new FormData();
            form.append('action', 'downloadAuthorFile');
            form.append('previewAuthorId', '1');
            form.append('pathFile', guide);
            return form;
        };
        const options = () => ({ method: 'POST', headers: { Cookie: 'PHPSESSID=previewhttp' }, body: body() });
        let response;
        for (let attempt = 0; attempt < 50; attempt++) {
            if (serverError) throw serverError;
            if (server.exitCode !== null) throw new Error(`PHP test server exited: ${server.exitCode}`);
            try {
                response = await fetch(base, options());
                break;
            } catch (error) {
                if (attempt === 49) throw error;
                await new Promise(resolve => setTimeout(resolve, 50));
            }
        }
        assert.equal(response.status, 409, 'HTTP requires an explicit workspace context');
        const storage = () => ({ getItem: () => null, setItem() {}, removeItem() {} });
        const workspace = {
            URL, Request, Headers, Promise, Set,
            HOA_WORKSPACE_BOOTSTRAP: { mode: 'author', account: '17' },
            localStorage: storage(), sessionStorage: storage(),
            location: { href: `http://127.0.0.1:${port}/pages/profiler_form.php?hoa_mode=author`,
                origin: `http://127.0.0.1:${port}` },
            addEventListener() {}
        };
        workspace.window = workspace;
        vm.createContext(workspace);
        vm.runInContext(fs.readFileSync(path.join(root, 'js/workspace-context.js'), 'utf8'), workspace);
        vm.runInContext(fs.readFileSync(path.join(root, 'js/preview-window.js'), 'utf8'), workspace);
        const viewer = new URL(workspace.HOAPreviewWindow.publicationUrl(
            `/docs_factory/authorfiles/1/templates/${guide}`, 'Users Guide.pdf', 'pdf'));
        const requestUrl = viewer.searchParams.get('authorRequest');
        assert.ok(requestUrl, 'author preview includes the actual workspace request URL');
        response = await fetch(requestUrl, options());
        assert.equal(response.status, 200);
        assert.deepEqual(Buffer.from(await response.arrayBuffer()),
            fs.readFileSync(path.join(root, 'docs_factory/authorfiles/1/templates', guide)));
        response = await fetch(`${base}?hoa_mode=author&hoa_context=1&hoa_account=18`, options());
        assert.equal(response.status, 409, 'a stale account context must be rejected');
    } finally {
        if (server.pid && server.exitCode === null && server.signalCode === null) {
            server.kill();
            await new Promise(resolve => server.once('exit', resolve));
        }
    }
    console.log('PASS author preview downloads the requested PDF only for the matching signed-in author');
  } finally {
    for (const name of fs.readdirSync(sessionDir)) fs.unlinkSync(path.join(sessionDir, name));
    fs.rmdirSync(sessionDir);
  }
}
run().catch(error => { console.error(error); process.exitCode = 1; });
