const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const start = source.indexOf('    function resolveDocumentCoverAssetUrl(');
const end = source.indexOf('    function normalizeCoverAssetUrl(', start);
assert.ok(start >= 0 && end > start);
let mode = 'normal';
let selection = {selectedMdFile: 'Handbook/Handbook.md'};
const context = vm.createContext({
    URL,
    window: {location: {origin: 'https://live.example'}},
    getCurrentModeForStorage: () => mode,
    getLastPublicationSelection: () => selection,
    getCoverRuntimeContext: () => ({fileUserId: 'assoc123'})
});
vm.runInContext(source.slice(start, end), context);
const resolve = context.resolveDocumentCoverAssetUrl;
const cover = 'https://old.example/docs_factory/authorfiles/1/templates/Handbook/cover/Cover%20Design.svg';
const image = 'https://old.example/docs_factory/authorfiles/1/templates/Handbook/images-md/meadow.jpg';
assert.equal(resolve(cover), 'https://live.example/docs_factory/userfiles/assoc123/documents/Handbook/cover/Cover%20Design.svg');
assert.equal(resolve(image), 'https://live.example/docs_factory/userfiles/assoc123/documents/Handbook/images-md/meadow.jpg');
assert.equal(resolve('https://old.example/docs_factory/utilities/file_functions.php?action=getFile&path=' +
    encodeURIComponent('docs_factory/authorfiles/1/templates/Handbook/cover/Cover Design.svg')),
    resolve(cover));
const shared = 'https://live.example/docs_factory/publications/cover_templates/Shared.svg';
assert.equal(resolve(shared), shared, 'shared covers remain in the shared library');
mode = 'author';
assert.equal(resolve(cover), cover, 'author artwork is unchanged');
mode = 'normal';
selection = null;
assert.throws(() => resolve(cover), /current document/);
selection = {selectedMdFile: '../Handbook/Handbook.md'};
assert.throws(() => resolve(image), /current document/);
console.log('PASS document-local cover and photo URLs, author and shared assets, and invalid selection');

async function checkSavedCoverDiscovery() {
    const from = source.indexOf('    async function refreshCoverAssetsFromFolder(');
    const to = source.indexOf('    function getCoverDownloadSources(', from);
    assert.ok(from >= 0 && to > from);
    for (const scenario of ['saved', 'template-only', 'missing-folder', 'denied']) {
        const editor = { root: {}, currentTemplate: 'cover/Front Cover.svg', state: {},
            assetExistenceCache: new Map() };
        const response = scenario === 'missing-folder' ? { error: 'Directory does not exist.' } :
            scenario === 'denied' ? { error: 'Access Denied: Invalid path.' } : {
                files: [{ name: 'back.pdf' }, { name: 'Front Cover.svg' },
                    ...(scenario === 'saved' ? [{ name: 'Front Cover.pdf' }] : [])]
            };
        const errors = [];
        const scope = vm.createContext({
            FormData,
            window: { location: { origin: 'https://live.example' } },
            publicationCoverEditor: editor,
            getLastPublicationSelection: () => ({ publicationName: 'Binder Inserts' }),
            getCoverRuntimeContext: () => ({ fileUserId: 'assoc123', isAuthorMode: false }),
            FILE_UTILS_URL: '/files',
            appendExplicitModeFlags() {},
            hoaFetch: async (_url, options) => {
                assert.equal(options.body.get('pathFile'), 'Binder Inserts/cover/');
                return { ok: true, json: async () => response };
            },
            coverFileNameFromUrl: () => 'Front Cover.svg',
            rememberCoverAssetExistence() {},
            updateCoverDownloadButtons() {},
            console: { error: error => errors.push(error) }
        });
        vm.runInContext(source.slice(from, to), scope);
        await scope.refreshCoverAssetsFromFolder();
        if (scenario === 'saved') {
            assert.equal(editor.state.outputPdf, 'https://live.example/docs_factory/userfiles/assoc123/documents/Binder%20Inserts/cover/Front%20Cover.pdf');
            assert.equal(editor.state.savedOutputsMissing, false);
        } else if (scenario === 'denied') {
            assert.equal(editor.state.coverAssetsChecked, false, 'an access error is not treated as an empty folder');
            assert.equal(errors.length, 1, 'a failed check is reported');
        } else {
            assert.equal(editor.state.outputPdf, '', 'a back PDF cannot make the front design appear saved');
            assert.equal(editor.state.savedOutputsMissing, true);
            assert.equal(editor.state.coverAssetsChecked, true, 'a confirmed missing folder permits the first save');
        }
    }
    console.log('PASS document cover-folder URLs, exact front output matching, missing folders, and failed discovery');
}
checkSavedCoverDiscovery().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
