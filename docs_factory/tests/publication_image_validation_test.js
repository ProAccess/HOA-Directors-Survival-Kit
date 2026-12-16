const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const start = publish.indexOf('    async function validateImageReferences(');
const end = publish.indexOf('    // Helper function to set up profile data', start);
assert.ok(start >= 0 && end > start);
const checked = [];
const context = vm.createContext({
    window: {},
    hoaFetch: async url => {
        checked.push(url);
        return {ok: !url.endsWith('missing.svg')};
    },
});
vm.runInContext(publish.slice(start, end), context);

async function run() {
    const guide = fs.readFileSync(path.join(root,
        'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/sections/user/Getting_Started.md'), 'utf8');
    const base = 'https://example.test/docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/';
    assert.equal((await context.validateImageReferences(guide, base + 'sections/user/')).length, 0);
    assert.deepEqual(checked.splice(0), [
        base + 'images-md/First%20screen%20labeled.png',
        base + 'images-md/Govdocs%20screen%20labeled.png',
    ]);
    for (const name of ['First screen labeled.png', 'Govdocs screen labeled.png']) {
        assert.ok(fs.existsSync(path.join(root,
            'docs_factory/authorfiles/1/templates/HOA_Directors_Survival_Kit/images-md', name)));
    }
    const missing = await context.validateImageReferences('![](images-md/missing.svg)', base + 'sections/');
    assert.equal(missing[0].path, 'images-md/missing.svg', 'Genuinely missing images must remain errors');
    assert.equal(checked.pop(), base + 'images-md/missing.svg');
    const documentBase = 'https://example.test/docs_factory/userfiles/example/documents/Guide/';
    await context.validateImageReferences('![](images-md/photo.png)', documentBase + 'sections/');
    assert.equal(checked.pop(), documentBase + 'images-md/photo.png');
    await context.validateImageReferences('![](local-photo.png)', base + 'sections/');
    assert.equal(checked.pop(), base + 'sections/local-photo.png', 'Other paths remain section-relative');
    await context.validateImageReferences('```markdown\n![](images-md/missing.svg)\n```', base);
    assert.equal(checked.length, 0, 'Fenced examples remain excluded');
    console.log('PASS section image validation uses publication-root assets and retains genuine errors');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
