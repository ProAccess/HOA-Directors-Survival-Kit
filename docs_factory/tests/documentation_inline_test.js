const assert = require('node:assert/strict');
const fs = require('node:fs');
const net = require('node:net');
const path = require('node:path');
const { spawn } = require('node:child_process');

const root = path.join(__dirname, '../..');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';

async function run() {
    const probe = net.createServer();
    await new Promise((resolve, reject) => probe.once('error', reject).listen(0, '127.0.0.1', resolve));
    const port = probe.address().port;
    await new Promise(resolve => probe.close(resolve));
    const server = spawn(php, ['-S', `127.0.0.1:${port}`, '-t', root], {
        cwd: root,
        stdio: 'ignore',
        env: { ...process.env, APP_ENV: 'production' }
    });
    let serverError;
    server.on('error', error => { serverError = error; });
    try {
        const url = `http://127.0.0.1:${port}/pages/documentation_download.php`;
        let response;
        for (let attempt = 0; attempt < 50; attempt++) {
            if (serverError) throw serverError;
            if (server.exitCode !== null) throw new Error(`PHP test server exited: ${server.exitCode}`);
            try {
                response = await fetch(`${url}?guide=users`);
                break;
            } catch (error) {
                if (attempt === 49) throw error;
                await new Promise(resolve => setTimeout(resolve, 50));
            }
        }
        assert.equal(response.status, 200);
        assert.match(response.headers.get('content-type'), /^application\/pdf\b/);
        assert.equal(response.headers.get('content-disposition'), 'inline; filename="Users Guide.pdf"');
        assert.match(response.headers.get('cache-control'), /no-store/);
        const pdf = Buffer.from(await response.arrayBuffer());
        assert.deepEqual(pdf, fs.readFileSync(path.join(root,
            'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Users Guide.pdf')));
        response = await fetch(`${url}?guide=authors`);
        assert.equal(response.status, 403, 'anonymous users cannot view restricted guides');
        console.log('PASS inline PDF response and restricted guide authorization');
    } finally {
        if (server.pid && server.exitCode === null && server.signalCode === null) {
            server.kill();
            await new Promise(resolve => server.once('exit', resolve));
        }
    }
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
