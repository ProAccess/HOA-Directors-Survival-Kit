const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
function section(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, `Missing source section: ${start}`);
    return source.slice(from, to);
}
const metadataCode = section('            const catalogFolderOrder = new Map();',
    '            const topLevelEntries = fileListResult.files;');
const folderCode = section('            publications.sort((a, b) => {',
    '            if (publications.length === 0)');
const variantCode = section('                    if (isAuthorMode) {\n                        manifestVariants.sort',
    '                    primaryPublicationId = manifestHasVariants');

function sorted(author) {
    const context = vm.createContext({
        isAuthorMode: author,
        publicationMetadata: {},
        // This is the rendered catalog order, not alphabetical folder or manifest order.
        pubContainers: [
            {dataset: {templateFolderName: 'Zulu', templateFilename: 'Second.md', generatedDocFolderBase: 'Second'}},
            {dataset: {templateFolderName: 'Alpha', templateFilename: 'Main.md', generatedDocFolderBase: 'Main'}},
            {dataset: {templateFolderName: 'Zulu', templateFilename: 'First.md', generatedDocFolderBase: 'First'}}
        ],
        publications: (author
            ? ['Beta draft', 'Alpha', 'Zulu', 'Another draft']
            : ['Beta draft', 'First', 'Main', 'Second', 'Another draft']).map(name => ({name})),
        pubName: 'Zulu',
        manifestVariants: ['Draft.md', 'First.md', 'Second.md', 'Other draft.md']
            .map(entry_file => ({entry_file}))
    });
    vm.runInContext(metadataCode + folderCode + variantCode, context);
    return {
        folders: Array.from(context.publications, item => item.name),
        variants: Array.from(context.manifestVariants, item => item.entry_file)
    };
}
assert.deepEqual(sorted(true), {
    folders: ['Zulu', 'Alpha', 'Another draft', 'Beta draft'],
    variants: ['Second.md', 'First.md', 'Draft.md', 'Other draft.md']
});
assert.deepEqual(sorted(false), {
    folders: ['Second', 'Main', 'First', 'Another draft', 'Beta draft'],
    variants: ['Draft.md', 'First.md', 'Second.md', 'Other draft.md']
});

const emptyCatalog = vm.createContext({
    catalogFolderOrder: new Map(), catalogDocumentOrder: new Map(), isAuthorMode: true,
    publications: [{name: 'Zulu'}, {name: 'Alpha'}]
});
vm.runInContext(folderCode, emptyCatalog);
assert.deepEqual(Array.from(emptyCatalog.publications, item => item.name), ['Alpha', 'Zulu']);
emptyCatalog.isAuthorMode = false;
emptyCatalog.publications = [{name: 'Zulu'}, {name: 'Alpha'}];
vm.runInContext(folderCode, emptyCatalog);
assert.deepEqual(Array.from(emptyCatalog.publications, item => item.name), ['Alpha', 'Zulu']);
assert.ok(source.includes('if (!publicationsResponse.ok)'));
console.log('PASS catalog order in both modes, author variants, uncataloged work and empty catalog');
