const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const match = source.match(/if \(location\.protocol !== 'https:' &&[\s\S]*?location\.replace\(`https:\$\{location\.href\.substring\(location\.protocol\.length\)\}`\);\s*\}/);
assert(match, 'Expected HTTPS redirect block');

function redirect(url, enabled) {
    const parsed = new URL(url);
    let target = null;
    const location = {
        protocol: parsed.protocol,
        hostname: parsed.hostname,
        href: parsed.href,
        replace(value) { target = value; }
    };
    const script = match[0].replace(/<\?php echo getenv\('ALLOW_LOCAL_HTTP'\) === '1' \? 'true' : 'false'; \?>/, String(enabled));
    vm.runInNewContext(script, { location });
    return target;
}

assert.strictEqual(redirect('http://localhost:18080/pages/profiler_form.php', true), null);
assert.strictEqual(redirect('http://localhost:18080/pages/profiler_form.php', false), 'https://localhost:18080/pages/profiler_form.php');
assert.strictEqual(redirect('http://example.org/pages/profiler_form.php', true), 'https://example.org/pages/profiler_form.php');
assert.strictEqual(redirect('http://localhost.example.org/pages/profiler_form.php', true), 'https://localhost.example.org/pages/profiler_form.php');
assert.strictEqual(redirect('https://example.org/pages/profiler_form.php', true), null);
console.log('Profiler HTTPS redirect tests passed.');
