const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const functionStart = source.indexOf('async function composeCoverNow(');
const functionEnd = source.indexOf('\n    }', functionStart);
assert.ok(functionStart > 0 && functionEnd > functionStart);
const compose = source.slice(functionStart, functionEnd + 6);

async function checkComposePhoto(background, proxy = false, automatic = false, conflict = false) {
    let request;
    let merged;
    let rebuilds = 0;
    const failures = [];
    const image = { id: 'photo', svgId: 'Photo', type: 'image', imagePath: 'https://test.local/gazebo.jpg' };
    const elements = [image];
    if (proxy) elements.push({ id: 'photo_user', type: 'image', isBackgroundProxy: true, imagePath: 'old.jpg' });
    const context = vm.createContext({
        URL, console: { error: (...args) => failures.push(args), log() {}, debug() {} },
        window: { location: { origin: 'https://test.local' } },
        publicationCoverEditor: {
            root: { isConnected: true },
            savedDesigns: { document: null, template: null },
            designSignature: () => 'fixture',
            currentTemplate: 'global.svg',
            state: { elements, photoHref: 'old-canopy.jpg', photoLocalPath: 'old-canopy.jpg',
                background: { dataUrl: 'background', svgDoc: { querySelectorAll: () =>
                    [{ closest: () => background ? null : {} }] } } }
        },
        getCoverRuntimeContext: () => ({ assnId: '1' }),
        updateBylinePermissionVisibility() {},
        setCoverComposeSpinner() {},
        parseCoverTemplateLocation: () => ({ source: 'shared', name: 'global.svg' }),
        normalizeCoverElements: elements => elements.map(el => ({ ...el })),
        fullYamlObjectForModal: { cover: { photo_path: 'old-canopy.jpg', photo_href: 'old-canopy.jpg' } },
        getLastPublicationSelection: () => ({ publicationName: 'Binder' }),
        applyCoverTextFromDialog: async () => {},
        maybeApplyAccentPaletteToElements: async () => {},
        coverFileNameFromUrl: () => 'Binder.svg',
        ensureSvgExtension: name => name,
        nextCoverCopyName: () => 'Binder copy 2.svg',
        promptCoverSaveName: async () => {
            assert.equal(automatic, false, 'initial cover saving does not require a name prompt');
            return { name: 'Binder.svg', overwriteApproved: true };
        },
        stripDocsFactoryPrefix: path => path,
        buildServedPhotoUrl: path => path,
        getExportQualityForFormat: () => 90,
        coverRebuildBackgroundSvg: () => rebuilds++,
        buildMergedSvg: async (_bg, elements) => {
            merged = elements;
            return '<svg><image id="Photo" href="gazebo.jpg"/></svg>';
        },
        sanitizeMergedSvgString: svg => svg,
        COVER_COMPOSE_API: '/compose_cover.php',
        hoaFetch: async (_url, options) => {
            request = JSON.parse(options.body);
            return { ok: false, status: conflict ? 409 : 500, text: async () => '{"success":false,"error":"test stop"}' };
        },
        showAlert() {}
    });
    vm.runInContext(compose, context);
    if (automatic) {
        await assert.rejects(context.composeCoverNow({ automatic }),
            conflict ? /already exists/ : /test stop/);
        assert.equal(request.output_name, 'Binder copy 2.jpg', 'automatic saving writes a separate document cover');
        assert.equal(request.force_overwrite, false, 'automatic saving never approves an overwrite');
        assert.equal(request.portable_svg, undefined, 'automatic saving retains linked images in the saved SVG');
    } else {
        await context.composeCoverNow();
    }
    assert.ok(request, 'The actual Save path submits a compose request');
    assert.equal(merged.find(el => el.svgId === 'Photo').imagePath, image.imagePath,
        'Compose retains the editable gazebo photo');
    assert.equal(request.photo_href, background || proxy ? 'old-canopy.jpg' : '',
        'Background metadata is sent only for a design with a background photo');
    assert.equal(request.photo_path, background || proxy ? 'old-canopy.jpg' : '');
    assert.equal(rebuilds, background || proxy ? 1 : 0);
    assert.equal(failures.length, 1, 'The intentionally failed compose request is reported');
    assert.match(String(failures[0][1]), conflict ? /already exists/ : /test stop/);
}

(async () => {
    const helpersStart = source.indexOf('const relativizePhotoPath =');
    const helpersEnd = source.indexOf('const coverAssetStem =', helpersStart);
    const photoStart = source.indexOf('const photoPathRaw =', helpersEnd);
    const photoEnd = source.indexOf('if (publicationCoverEditor.state.photoId)', photoStart);
    assert.ok(helpersStart > 0 && helpersEnd > helpersStart && photoStart > helpersEnd && photoEnd > photoStart);
    for (const [photoHref, photoLocalPath, expected] of [
        ['data:image/jpeg;base64,/some/embedded/Z', '', undefined],
        ['https://test.local/file_functions.php?action=getFile&path=templates%2FHandbook%2Fimages-md%2FPool%20photo.jpg&hoa_mode=author', '',
            'templates/Handbook/images-md/Pool photo.jpg'],
        ['', 'templates/Handbook/images-md/Pool photo.jpg', 'templates/Handbook/images-md/Pool photo.jpg'],
        ['', 'docs_factory/authorfiles/1/cover_photos/Pool photo.jpg', 'docs_factory/authorfiles/1/cover_photos/Pool photo.jpg']
    ]) {
        const context = vm.createContext({
            URL, window: {location: {origin: 'https://test.local'}},
            publicationCoverEditor: {state: {photoHref, photoLocalPath}},
            yamlData: {cover: {}},
            normalizePossiblyEncodedPath: value => decodeURIComponent(value || '')
        });
        vm.runInContext(source.slice(helpersStart, helpersEnd) + source.slice(photoStart, photoEnd), context);
        assert.equal(context.yamlData.cover.photo_path, expected,
            'Properties save must exclude embedded data and retain real photo paths without inventing a filename');
        if (photoHref.startsWith('data:')) {
            assert.equal(context.yamlData.cover.photo_href, undefined, 'Embedded photo data must not be stored in YAML');
        }
    }
    await checkComposePhoto(false);
    await checkComposePhoto(true);
    await checkComposePhoto(false, true);
    await checkComposePhoto(false, false, true);
    await checkComposePhoto(false, false, true, true);
    const cleanupStart = compose.indexOf('if (!hasBackgroundPhoto) {');
    const cleanupEnd = compose.indexOf('\n            if (data.photo_href)', cleanupStart);
    assert.ok(cleanupStart > 0 && cleanupEnd > cleanupStart);
    const context = vm.createContext({
        hasBackgroundPhoto: false,
        fullYamlObjectForModal: { cover: { photo_href: 'old.jpg', photo_path: 'old.jpg', output_svg: 'Binder.svg' } },
        yamlData: { cover: { photo_local_path: 'old.jpg', photo_id: 'photo-1' } },
        publicationCoverEditor: { state: { photoHref: 'old.jpg', photoLocalPath: 'old.jpg', photoId: 'photo-1', photoFrame: {} } }
    });
    vm.runInContext(compose.slice(cleanupStart, cleanupEnd), context);
    assert.deepEqual(JSON.parse(JSON.stringify(context.fullYamlObjectForModal.cover)), { output_svg: 'Binder.svg' });
    assert.deepEqual(JSON.parse(JSON.stringify(context.yamlData.cover)), {});
    assert.equal(context.publicationCoverEditor.state.photoHref, '');
    assert.equal(context.publicationCoverEditor.state.photoFrame, null);
    console.log('PASS document Save ignores stale photo metadata for overlay-only covers and preserves actual backgrounds');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
