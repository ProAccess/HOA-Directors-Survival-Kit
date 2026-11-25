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

async function run() {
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
