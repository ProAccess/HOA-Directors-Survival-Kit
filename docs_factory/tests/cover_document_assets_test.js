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
