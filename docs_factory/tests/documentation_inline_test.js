const assert = require('node:assert/strict');
const fs = require('node:fs');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const { spawn, spawnSync } = require('node:child_process');

const root = path.join(__dirname, '../..');
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';

function testIndependentDownloads() {
    const fixture = fs.mkdtempSync(path.join(os.tmpdir(), 'hoa-doc-guides-'));
    try {
        for (const dir of ['pages', 'vendor', 'docs_factory/utilities', 'docs_factory/Documentation/Downloads',
            'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit']) {
            fs.mkdirSync(path.join(fixture, dir), { recursive: true });
        }
        fs.copyFileSync(path.join(root, 'pages/documentation_download.php'),
            path.join(fixture, 'pages/documentation_download.php'));
        fs.copyFileSync(path.join(root, 'docs_factory/utilities/documentation_guides.php'),
            path.join(fixture, 'docs_factory/utilities/documentation_guides.php'));
        fs.writeFileSync(path.join(fixture, 'vendor/autoload.php'), '<?php\n');
        fs.writeFileSync(path.join(fixture, 'docs_factory/config.php'),
            "<?php\ndefine('APP_ROOT', dirname(__DIR__));\ndefine('OUR_AUTHOR_ID', '1');\n" +
            "$path_authorfiles = APP_ROOT . '/docs_factory/authorfiles/';\n");
        fs.writeFileSync(path.join(fixture, 'docs_factory/Documentation/Downloads/Users Guide.pdf'), '%PDF-download');
        fs.writeFileSync(path.join(fixture,
            'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/Users Guide.pdf'), '%PDF-old-template');
        const result = spawnSync(php, ['-r', '$_GET["guide"] = "users"; require $argv[1];',
            path.join(fixture, 'pages/documentation_download.php')], { encoding: 'utf8' });
        assert.equal(result.status, 0, result.stderr);
        assert.equal(result.stdout, '%PDF-download', 'the download must not depend on the author template copy');
    } finally {
        fs.rmSync(fixture, { recursive: true });
    }
}

async function run() {
    testIndependentDownloads();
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
            'docs_factory/Documentation/Downloads/Users Guide.pdf')));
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
