const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const source = fs.readFileSync(path.join(__dirname, '../../pages/generate.php'), 'utf8');
const start = source.indexOf('        // Keep source boundaries only where');
const end = source.indexOf('        // Author Mode Validation:', start);
assert(start >= 0 && end > start, 'cleanup must run before author-mode validation');
const block = source.slice(start, end).replace(/<\?php[\s\S]*?\?>/, '"/cleanup"');

async function run(markdown, response) {
    const calls = [];
    const context = {
        textMarkup: markdown,
        textDisplay: markdown,
        genErrors: [],
        genErrNum: 0,
        FormData,
        console: {error() {}},
        hoaFetch: async (url, options) => {
            calls.push([url, options.body.get('markdown')]);
            if (response instanceof Error) throw response;
            return {ok: response.ok, json: async () => response.body};
        }
    };
    await vm.runInNewContext(`(async () => { ${block} })()`, context);
    return {context, calls};
}

(async () => {
    const marked = '\n<!--hoa-source:start:a.md-->\n\n# A\n\n<!--hoa-source:end-->\n';
    const success = await run(marked, {ok: true, body: {success: true, markdown: '# A\n'}});
    assert.strictEqual(success.context.textMarkup, '# A\n');
    assert.strictEqual(success.context.textDisplay, '# A\n');
    assert.deepStrictEqual(success.calls, [['/cleanup', marked]]);
    console.log('PASS cleanup result reaches saved and displayed markdown');

    const failed = await run(marked, new Error('offline'));
    assert.strictEqual(failed.context.textMarkup, marked);
    assert.strictEqual(failed.context.genErrNum, 1);
    assert.match(failed.context.genErrors[0], /markers were retained/i);
    console.log('PASS analysis failure preserves markers and reports an error');

    const plain = await run('\n \n# A\n', null);
    assert.strictEqual(plain.context.textMarkup, '# A\n');
    assert.strictEqual(plain.calls.length, 0);
    console.log('PASS leading blank lines are removed without unnecessary server request');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
