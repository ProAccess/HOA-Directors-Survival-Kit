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

async function checkVariantSelectionPersistence() {
    const stored = new Map();
    const context = vm.createContext({
        HOAWorkspaceStorage: {
            getItem: key => stored.get(key) ?? null,
            setItem: (key, value) => stored.set(key, value)
        },
        fields: { assn_ID: { value: 'association-A' } },
        savePublicationSelection() {},
        refreshPublicationAvailableFormats: async () => {},
        document: { getElementById: () => null, querySelectorAll: () => [] }
    });
    vm.runInContext(
        section('    function getPublicationVariantStorageKey(', '    function savePublicationSelection(') +
        section('    function setPublicationVariantOnRow(', '    function bindPublicationVariantSelectionHandlers('),
        context
    );
    function rowFor(template) {
        const row = {
            dataset: { pubName: template },
            setAttribute(name, value) {
                this.dataset[name.slice(5).replace(/-([a-z])/g, (_, c) => c.toUpperCase())] = value;
            },
            querySelector: () => ({ value: 'pdf' }),
            querySelectorAll: () => row.radios
        };
        row.radios = ['first', 'second'].map(id => ({
            value: id,
            dataset: { pubKind: id === 'second' ? 'companion' : 'publication' },
            closest: () => row,
            getAttribute: name => ({
                'data-template-name': template,
                'data-entry-file': `${id}.md`,
                'data-full-entry-path': `${template}/${id}.md`,
                'data-yaml-file': `${id}.yaml`
            })[name]
        }));
        return row;
    }

    const row = rowFor('Guide');
    await context.selectPublicationVariant(row.radios[1]);
    assert.equal(stored.get(context.getPublicationVariantStorageKey('association-A', 'Guide')), 'second');
    const cachedRow = rowFor('Guide');
    context.document.querySelectorAll = () => [cachedRow];
    context.restoreCachedPublicationVariants('association-A');
    assert.equal(cachedRow.radios[1].checked, true);
    assert.equal(cachedRow.dataset.selectedMdFile, 'Guide/second.md');
    assert.equal(cachedRow.dataset.selectedYamlFile, 'Guide/second.yaml');
    assert.equal(cachedRow.dataset.selectedPublicationId, 'second');
    assert.equal(cachedRow.dataset.pubKind, 'companion');

    const initialSelection = section('                    const rememberedId = HOAWorkspaceStorage.getItem(getPublicationVariantStorageKey(assn_ID, pubName));',
        '                    if (mdFiles.length > 0) {');
    const renderVariants = section('                if (manifestHasVariants && manifestVariants.length > 0) {',
        '                publicationCellHTML += `<div style="font-size: 90%; margin-top: 5px;">`;');
    const build = vm.runInContext(`(assn_ID, pubName, manifestVariants, primaryPublicationId) => {
        let selectedPublicationId = '', defaultMdFile = '', defaultYamlFile = '', publicationKind = '';
        let publicationCellHTML = '', templateId = 'guide', manifestHasVariants = true;
        ${initialSelection}
        ${renderVariants}
        return { selectedPublicationId, defaultMdFile, defaultYamlFile, publicationKind, publicationCellHTML };
    }`, context);
    const variants = [
        { id: 'first', entry_file: 'first.md', yaml_file: 'first.yaml', type: 'publication' },
        { id: 'second', entry_file: 'second.md', yaml_file: 'second.yaml', type: 'companion' }
    ];
    const restored = build('association-A', 'Guide', variants, 'first');
    assert.equal(restored.selectedPublicationId, 'second');
    assert.equal(restored.defaultMdFile, 'Guide/second.md');
    assert.equal(restored.defaultYamlFile, 'Guide/second.yaml');
    assert.equal(restored.publicationKind, 'companion');
    assert.match(restored.publicationCellHTML, /value="second"[^>]*checked/);
    assert.equal(build('association-B', 'Guide', variants, 'first').selectedPublicationId, 'first');
    assert.equal(build('association-A', 'Other', variants, 'first').selectedPublicationId, 'first');
    assert.equal(build('association-A', 'Guide', [variants[0]], 'first').selectedPublicationId, 'first');
    assert.equal(build('association-A', 'Guide', [variants[0]], 'missing').selectedPublicationId, 'first');

    context.refreshPublicationAvailableFormats = async () => { throw new Error('Cannot load formats'); };
    await assert.rejects(context.selectPublicationVariant(row.radios[0]), /Cannot load formats/);
    assert.equal(stored.get(context.getPublicationVariantStorageKey('association-A', 'Guide')), 'second',
        'A failed variant load must not overwrite the remembered selection');
    let finish;
    context.refreshPublicationAvailableFormats = () => new Promise(resolve => { finish = resolve; });
    const pending = context.selectPublicationVariant(row.radios[0]);
    context.fields.assn_ID.value = 'association-B';
    finish();
    await assert.rejects(pending, /selected publication changed/);
    assert.equal(stored.get(context.getPublicationVariantStorageKey('association-B', 'Guide')), undefined,
        'An association change during loading must not save the selection to the new association');
    assert.ok(source.indexOf('restoreCachedPublicationVariants(assn_ID);') <
        source.indexOf('await restoreFormatPreferences(assn_ID);'));
}

async function run() {
    await checkVariantSelectionPersistence();
    for (const mode of ['author', 'normal']) {
        const storage = new Map();
        const requests = [];
        const previews = [];
        const downloads = [];
        const template = 'HOA_Directors_Survival_Kit';
        let selection = { publicationName: template, selectedMdFile: `${template}/Administrators Guide.md` };
        let exists = true;
        const context = vm.createContext({
            console,
            FormData,
            Date,
            HOAWorkspaceStorage: {
                getItem: key => storage.get(key) || null,
                setItem: (key, value) => storage.set(key, value)
            },
            fields: { assn_ID: { value: 'association-1' } },
            getCurrentModeForStorage: () => mode,
            getAuthorID: () => '1',
            getCoverRuntimeContext: () => ({ fileUserId: '1', isAuthorMode: mode === 'author' }),
            getLastPublicationSelection: () => selection,
            appendExplicitModeFlags: () => {},
            hoaFetch: async (url, options) => {
                requests.push(options.body.get('filePathRelative'));
                return { ok: true, json: async () => ({ success: true, exists }) };
            },
            HOAPreviewWindow: {
                publicationUrl: filePath => filePath,
                open: url => { previews.push(url); return true; }
            },
            downloadFileSecurely: async (filePath, name) => downloads.push({ filePath, name }),
            showWorkingAnimation: () => {},
            hideWorkingAnimation: () => {},
            alert: message => { throw new Error(message); }
        });
        vm.runInContext(
            section('    function normalizeValidationPath(', '    // Mark a template as validated') +
            section('    function getTemplateOutputStorageKey(', '    async function addDocumentPreviewForAuthorMode(') +
            section('    async function findTemplateOutputFileInfo(', '    /**\n     * Dynamic preview function') +
            section('    async function previewCurrentDocument(', '    // Helper function to show HTML preview'),
            context
        );
        const key = context.getTemplateOutputStorageKey;
        const authorsKey = key(template, 'Authors Guide.md', 'html');
        const adminKey = key(template, selection.selectedMdFile, 'html');
        assert.notEqual(authorsKey, adminKey);
        assert.notEqual(adminKey, key(template, 'Administrators Guide.md', 'pdf'));
        assert.equal(adminKey, key(template, `templates/${template}/Administrators Guide.md`, 'HTML'));
        assert.throws(() => key(template, '', 'html'), /Markdown entry/);

        // An old folder-only record must never win over the selected entry.
        storage.set(`templateFile_${template}_html`, JSON.stringify({ fileName: 'Authors Guide.html' }));
        const discovered = await context.findTemplateOutputFileInfo(template, 'Administrators Guide.md', 'html');
        assert.equal(discovered.fileName, 'Administrators Guide.html');
        assert.deepEqual(requests, [`${template}/Administrators Guide.html`]);
        assert.ok(storage.has(adminKey));

        for (const entry of ['Authors Guide', 'Administrators Guide']) {
            context.storeGeneratedFileInfo(
                { outputFile: `${template}/Customized_${entry}.html` },
                { name: template, markdownFile: `${template}/${entry}.md`, format: 'html' }
            );
        }
        const cached = await context.findTemplateOutputFileInfo(template, 'Administrators Guide.md', 'html');
        assert.equal(cached.fileName, 'Customized_Administrators Guide.html');
        const authors = await context.findTemplateOutputFileInfo(template, 'Authors Guide.md', 'html');
        assert.equal(authors.fileName, 'Customized_Authors Guide.html');
        assert.equal(requests.length, 1);

        await context.previewCurrentDocument('html');
        assert.ok(previews[0].endsWith('/Customized_Administrators Guide.html'));
        context.storeGeneratedFileInfo(
            { outputFile: `${template}/Customized_Administrators Guide.pdf` },
            { name: template, markdownFile: selection.selectedMdFile, format: 'pdf' }
        );
        await context.downloadCurrentDocument('pdf');
        assert.equal(downloads[0].name, 'Customized_Administrators Guide.pdf');
        selection = { publicationName: template, selectedMdFile: `${template}/Authors Guide.md` };
        await context.previewCurrentDocument('html');
        assert.ok(previews[1].endsWith('/Customized_Authors Guide.html'));

        exists = false;
        assert.equal(await context.findTemplateOutputFileInfo(template, 'Unpublished Guide.md', 'html'), null);
        assert.equal(storage.has(key(template, 'Unpublished Guide.md', 'html')), false);
    }
    assert.equal(source.includes('`templateFile_${templateName}_${'), false);
    assert.equal(source.includes('`templateFile_${publicationName}_${'), false);
    console.log('PASS variant-specific outputs, legacy-cache isolation, discovery, current preview/download, and both modes');
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
