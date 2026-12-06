const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const folder = 'Directors_Binder_Cover_Art_Inserts';
const generated = `${folder}/temp_hoakit_${'a'.repeat(32)}_Directors Binder Cover Inserts.pdf`;
const final = `${folder}/Directors Binder Cover Inserts.pdf`;
const files = new Map();
const requests = [];
let failPromotion = false;
const context = vm.createContext({
    FormData,
    crypto: {randomUUID: () => 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa'},
    document: { body: { classList: { contains: name => name === 'author-mode' } } },
    getAuthorID: () => '1',
    appendExplicitModeFlags: (data, author) => {
        data.append('isAuthorMode', String(author));
        data.append('forceAuthorMode', String(author));
    },
    Logger: { debug() {}, verbose() {}, error() {}, warn() {} },
    console: { log() {} },
    getFileDetails: () => ({ dirName: folder, baseName: 'Directors Binder Cover Inserts', extension: '.md' }),
    convertSinglePublication: async () => ({ success: true, outputFile: final }),
    cleanupRMarkdownArtifacts: async () => {},
    setTimeout() {},
    hoaFetch: async (_url, { body }) => {
        const action = body.get('action');
        requests.push(action);
        if (action === 'saveAs') return { ok: true, json: async () => ({ success: true }) };
        if (action === 'deleteFile') return { ok: true, json: async () => ({ success: true }) };
        assert.equal(body.get('assn_ID'), '1', 'finalization uses author ID, not test profile ID');
        assert.equal(body.get('forceAuthorMode'), 'true', 'finalization explicitly selects author files');
        let result;
        if (action === 'publishPreparedOutput') {
            assert.equal(body.get('pathFile'), generated);
            assert.equal(body.get('targetPathFile'), final);
            assert.equal(body.get('publicationEntryFile'), 'Directors Binder Cover Inserts.md');
            if (failPromotion) result = { success: false, message: 'Permission denied' };
            else {
                assert.ok(files.has(generated), 'new output must exist');
                files.set(final, files.get(generated));
                files.delete(generated);
                result = { success: true };
            }
        } else throw new Error(`Unexpected action: ${action}`);
        return { ok: result.success, json: async () => result };
    }
});
const start = source.indexOf('async function convertProcessedTemplate(');
const end = source.indexOf('async function cleanupRMarkdownArtifacts(', start);
assert.ok(start >= 0 && end > start);
vm.runInContext(source.slice(start, end), context);

async function run() {
    const publication = { markdownFile: `${folder}/Directors Binder Cover Inserts.md`, format: 'pdf', name: folder };
    files.set(generated, 'NEW ONE-PAGE COVER');
    files.set(final, 'OLD TWO-PAGE PDF');
    assert.equal(await context.renameOutputFileToOriginalBaseName('test-profile', generated,
        'Directors Binder Cover Inserts', 'pdf', folder, true, 'Directors Binder Cover Inserts.md'), final);
    const result = await context.convertProcessedTemplate('', publication, 'test-profile', {});
    assert.equal(result.outputFile, final, 'preview receives the complete path of the finalized new output');
    assert.equal(files.get(final), 'NEW ONE-PAGE COVER');
    assert.ok(!files.has(generated));

    requests.length = 0;
    assert.equal(await context.renameOutputFileToOriginalBaseName('test-profile', final, 'Directors Binder Cover Inserts', 'pdf', folder), final);
    assert.equal(requests.length, 0, 'already-final output requires no destructive operations');

    files.set(generated, 'NEW ONE-PAGE COVER');
    failPromotion = true;
    await assert.rejects(context.renameOutputFileToOriginalBaseName('test-profile', generated,
        'Directors Binder Cover Inserts', 'pdf', folder, true, 'Directors Binder Cover Inserts.md'),
        /Permission denied/);
    assert.ok(files.has(generated), 'failed finalization preserves generated output for recovery');
    assert.equal(files.get(final), 'NEW ONE-PAGE COVER', 'failed finalization preserves the prior output');
    console.log('3 publication output handoff tests passed');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
