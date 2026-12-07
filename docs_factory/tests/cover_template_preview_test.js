// Run in any application-origin page. No publication files or real editor state are changed.
async function runCoverPhotoPersistenceTests() {
    const response = await fetch('../js/cover-editor-actions.js');
    if (!response.ok) throw new Error(`Cannot load cover actions: HTTP ${response.status}`);
    const factory = new Function('globalThis', 'getElementValue', 'ACCENT_DEFAULT', 'buildAccentPalette',
        await response.text() + ';return globalThis.HOACreateCoverEditorActions;')(
        { location }, () => '', '#37728c', () => ({}));
    const canvas = document.createElement('canvas');
    canvas.width = 400;
    canvas.height = 600;
    const context = canvas.getContext('2d');
    context.fillStyle = '#247b43';
    context.fillRect(0, 0, canvas.width, canvas.height);
    const photoHref = canvas.toDataURL();
    const original = `<svg xmlns="http://www.w3.org/2000/svg" width="612" height="792" viewBox="0 0 612 792">
        <defs><clipPath id="clip-1"><polygon points="612,0 612,792 60,792"/></clipPath></defs>
        <rect width="612" height="792" fill="white"/>
        <g clip-path="url(#clip-1)"><image id="photo-1" width="400" height="600"
            transform="translate(59.1 -36.6) scale(1.2)" href="${photoHref}"/></g></svg>`;
    let saved = new DOMParser().parseFromString(original, 'image/svg+xml');
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    for (let cycle = 0; cycle < 3; cycle++) {
        const editor = new HOACoverEditor();
        editor.actions = factory(editor);
        editor.originalSvgText = new XMLSerializer().serializeToString(saved);
        editor.state.photoId = 'photo-1';
        editor.state.photoHref = photoHref;
        const bg = { width: 612, height: 792, svgDoc: saved };
        editor.state.background = bg;
        const frame = editor.actions.hydratePhotoFrameFromSvg();
        check(frame && (cycle ? frame.x === 20 && frame.y === -40 && frame.width === 600 && frame.height === 900 :
            Math.abs(frame.x - 59.1) < .001 && Math.abs(frame.y + 36.6) < .001 &&
            Math.abs(frame.width - 480) < .001 && Math.abs(frame.height - 720) < .001),
            `Load ${cycle + 1} reads the saved photo attributes and Illustrator transform, not a detached empty bbox`);
        const proxy = {
            id: 'photo_user', type: 'image', isBackgroundProxy: true, imagePath: photoHref,
            x: cycle ? frame.x : 20,
            y: cycle ? frame.y : -40,
            width: cycle ? frame.width : 600,
            height: cycle ? frame.height : 900,
            visible: true
        };
        editor.state.elements = [proxy];
        const beforeSvg = new XMLSerializer().serializeToString(saved);
        const beforeState = JSON.stringify(editor.state.elements);
        const merged = await editor.actions.buildMergedSvg(bg, editor.state.elements);
        check(!!merged, `Save ${cycle + 1} exports a cover`);
        check(new XMLSerializer().serializeToString(saved) === beforeSvg &&
            editor.originalSvgText === beforeSvg && JSON.stringify(editor.state.elements) === beforeState,
            `Save ${cycle + 1} does not mutate the live background or photo proxy`);
        saved = new DOMParser().parseFromString(merged, 'image/svg+xml');
        const output = saved.querySelector('image');
        check(saved.querySelectorAll('image').length === 1 && !saved.querySelector('#hoakit-overlays image'),
            `Save/reopen ${cycle + 1} keeps exactly one clipped photo`);
        check(Number(output.getAttribute('x')) === 20 && Number(output.getAttribute('y')) === -40 &&
            Number(output.getAttribute('width')) === 600 && Number(output.getAttribute('height')) === 900 &&
            !output.hasAttribute('transform'),
            `Save/reopen ${cycle + 1} preserves the adjusted photo position and size`);
        check(output.closest('g').getAttribute('clip-path') === 'url(#clip-1)' &&
            saved.querySelector('#clip-1 polygon').getAttribute('points') === '612,0 612,792 60,792',
            `Save/reopen ${cycle + 1} preserves Illustrator clipping`);
        const blobUrl = URL.createObjectURL(new Blob([merged], { type: 'image/svg+xml' }));
        try {
            const raster = new Image();
            raster.src = blobUrl;
            await raster.decode();
            const proof = document.createElement('canvas');
            proof.width = 612;
            proof.height = 792;
            const proofContext = proof.getContext('2d');
            proofContext.drawImage(raster, 0, 0);
            const pixel = proofContext.getImageData(610, 400, 1, 1).data;
            check(pixel[0] === 36 && pixel[1] === 123 && pixel[2] === 67 && pixel[3] === 255,
                `Save/reopen ${cycle + 1} paints the adjusted photo through the right margin`);
        } finally {
            URL.revokeObjectURL(blobUrl);
        }
    }
    return { checks };
}

// Run in a signed-in application page. No covers are saved or selected in the real editor.
async function runHandbookCoverTextTest() {
    const url = '/docs_factory/publications/authors/1/templates/Directors_Handbook/cover/Cover-Directors%20Handbook.svg';
    const response = await fetch(url, { cache: 'no-store' });
    if (!response.ok) throw new Error(`Cannot load Handbook artwork: HTTP ${response.status}`);
    const source = await response.text();
    const editor = new HOACoverEditor();
    editor.actions = HOACreateCoverEditorActions(editor);
    try {
        for (const name of ['Example Association', 'Another Association']) {
            const title = `${name} Directors Handbook`;
            const subtitle = `A guide for ${name}`;
            const svg = new DOMParser().parseFromString(source, 'image/svg+xml');
            const patches = await editor.actions.prepareRuntimeCoverPatches(svg,
                { title, subtitle, date: '', byline: '', author: '', position: '' },
                async text => text, '#52992e');
            const texts = patches.map(patch => {
                if (!patch.text_svg) return patch.group_text || '';
                const text = new DOMParser().parseFromString(patch.text_svg, 'image/svg+xml');
                return Array.from(text.querySelectorAll('tspan'), span => span.textContent).join(' ');
            });
            if (!texts.includes(title) || !texts.includes(subtitle)) {
                throw new Error(`Handbook cover did not render the current profile: ${name}`);
            }
        }
        if (!source.includes('data-text="Title"') || !source.includes('data-text="Subtitle"')) {
            throw new Error('The reusable Handbook cover no longer contains its placeholders.');
        }
        return 'PASS Handbook cover renders current title and subtitle without changing its source';
    } finally {
        editor.dispose();
    }
}

// Run in a signed-in application page. No covers are saved or selected in the real editor.
async function runCopiedCoverPreviewTest() {
    const [pageResponse, actionsResponse] = await Promise.all([
        fetch('/pages/profiler_form.php?hoa_mode=author'),
        fetch('/js/cover-editor-actions.js')
    ]);
    if (!pageResponse.ok || !actionsResponse.ok) throw new Error('Cannot load cover preview code.');
    const page = await pageResponse.text();
    const start = page.indexOf('    function resolveDocumentCoverAssetUrl(');
    const end = page.indexOf('    function normalizeCoverAssetUrl(', start);
    if (start < 0 || end <= start) throw new Error('Cannot find document cover resolver.');
    const resolve = new Function('window', 'getCurrentModeForStorage', 'getLastPublicationSelection',
        'getCoverRuntimeContext', page.slice(start, end) + ';return resolveDocumentCoverAssetUrl;')(
        window, () => 'normal', () => ({selectedMdFile: 'Handbook/Handbook.md'}),
        () => ({fileUserId: 'fixture'}));
    const imageUrl = `${location.origin}/docs_factory/userfiles/fixture/documents/Handbook/images-md/meadow.jpg`;
    const coverUrl = `${location.origin}/docs_factory/userfiles/fixture/documents/Handbook/cover/Cover.svg`;
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100">' +
        '<image id="photo-1" width="100" height="100" href="https://old.example/docs_factory/authorfiles/1/templates/Handbook/images-md/meadow.jpg"/></svg>';
    const requests = [];
    const factory = new Function('globalThis', 'hoaFetch', 'resolveDocumentCoverAssetUrl', 'toDataUrl',
        await actionsResponse.text() + ';return globalThis.HOACreateCoverEditorActions;')(
        {location}, async url => {
            requests.push(String(url));
            if (url === coverUrl) return new Response(svg, {headers: {'Content-Type': 'image/svg+xml'}});
            if (url === imageUrl) return new Response('fixture image');
            throw new Error(`Unexpected preview request: ${url}`);
        }, resolve, async () => 'data:image/png;base64,AA==');
    const editor = new HOACoverEditor();
    editor.actions = factory(editor);
    try {
        const source = resolve('https://old.example/docs_factory/authorfiles/1/templates/Handbook/cover/Cover.svg');
        const background = await editor.actions.loadCoverTemplateBackground(source);
        if (!background?.svgDoc || background.svgDoc.querySelector('image')?.getAttribute('href') !== imageUrl ||
            !requests.includes(coverUrl) || !requests.includes(imageUrl)) {
            throw new Error('Copied cover preview did not use both document-local assets.');
        }
        return 'PASS copied cover preview uses the document-local cover and photo';
    } finally {
        editor.dispose();
    }
}

// Run in a signed-in application page. No covers are saved or selected in the real editor.
async function runCoverTemplatePreviewTests() {
    const actionsResponse = await fetch('../js/cover-editor-actions.js');
    if (!actionsResponse.ok) throw new Error(`Cannot load cover actions: HTTP ${actionsResponse.status}`);
    const testUrls = new Set();
    let fixtureSvg = '';
    const factory = new Function('globalThis', 'fetch', await actionsResponse.text() +
        ';return globalThis.HOACreateCoverEditorActions;')({ location }, (url, options) =>
        testUrls.has(String(url)) ? Promise.resolve(new Response(fixtureSvg, {
            headers: { 'Content-Type': 'image/svg+xml' }
        })) : fetch(url, options));
    const editor = new HOACoverEditor();
    editor.actions = factory(editor);
    const fixture = document.createElement('section');
    fixture.style.cssText = 'position:absolute;left:-10000px;width:600px;';
    fixture.innerHTML = '<div id="coverElementTree"></div><div id="coverBuilderPreview"></div>';
    document.body.appendChild(fixture);
    editor.bind(fixture);
    let checks = 0;
    const check = (ok, label) => {
        if (!ok) throw new Error(label);
        checks++;
    };
    const templateUrl = new URL('../docs_factory/publications/cover_templates/Binder%20cover%20inserts.svg',
        document.baseURI).href;
    const bg = await editor.actions.loadCoverTemplateBackground(templateUrl);
    try {
        check(!!bg?.svgDoc, 'The global binder SVG loads');
        editor.currentTemplate = templateUrl;
        await editor.actions.updateCoverTemplatePreview();
        let photo = editor.state.elements.find(el => el.svgId === 'Photo');
        check(photo?.type === 'image', 'Explicit Photo remains editable when loading a global template');
        check(photo.imagePath === new URL('gazebo on lake-2400.jpg', templateUrl).href,
            'The linked photo resolves against the global template folder');
        const image = new Image();
        image.src = photo.imagePath;
        await image.decode();
        check(image.naturalWidth === 2400 && image.naturalHeight === 782,
            'The actual linked global-folder photo loads and decodes');
        check(Math.abs(photo.x) < .01 && Math.abs(photo.y - 477.93) < .01 &&
            Math.abs(photo.width - 595.2) < .1 && Math.abs(photo.height - 193.936) < .1,
            'The photo retains its Illustrator translation and scale');
        check(editor.element('coverBuilderPreview').querySelector('image')?.getAttribute('href') === photo.imagePath,
            'The loaded editor renders the photo');
        fixtureSvg = new XMLSerializer().serializeToString(bg.svgDoc);
        for (const scope of ['global', 'author', 'document']) {
            const url = scope === 'global' ? templateUrl : new URL(scope === 'author' ?
                '../docs_factory/authorfiles/1/cover_templates/preview-test.svg' :
                '../docs_factory/utilities/file_functions.php?action=getFile&path=Test%2Fcover%2Fpreview-test.svg',
                document.baseURI).href;
            if (scope !== 'global') testUrls.add(url);
            const card = document.createElement('div');
            card.setAttribute('data-url', url);
            card.innerHTML = '<div data-cover-card-preview style="width:595.3px;height:841.9px"></div>';
            fixture.appendChild(card);
            try {
                await editor.actions.renderCoverTemplateCardPreview(card);
                const shadow = card.querySelector('[data-cover-card-preview]').shadowRoot;
                check(!!shadow?.querySelector('svg'), `${scope} preview renders in an isolated SVG`);
                check(shadow.querySelector('image').getAttribute('href') === photo.imagePath,
                    `${scope} preview retains its linked photo`);
                const lettering = shadow.querySelector('#Base-lettering');
                check(lettering.getAttribute('data-glyph-scale-x') === '0.668' &&
                    lettering.querySelectorAll('tspan').length > 1,
                    `${scope} preview uses the same condensed text renderer as the editor`);
                const drawn = lettering.getBoundingClientRect();
                const line = shadow.querySelector('#Underline-1').getBoundingClientRect();
                check(Math.abs(drawn.width - line.width) < 12 && drawn.right <= line.right + 12,
                    `${scope} preview lettering fits its designed underline`);
            } finally {
                testUrls.delete(url);
            }
        }
        const merged = await editor.actions.buildMergedSvg(editor.state.background, editor.state.elements);
        const doc = new DOMParser().parseFromString(merged, 'image/svg+xml');
        check(doc.querySelectorAll('image').length === 1 && doc.querySelector('#hoakit-overlays > #Photo'),
            `Export preserves the explicit photo without adding a full-page duplicate (${Array.from(doc.querySelectorAll('image'))
                .map(node => node.getAttribute('id') || 'no-id').join(', ')})`);
        const reopened = editor.actions.extractOverlayElements(doc).find(el => el.svgId === 'Photo');
        check(reopened?.imagePath === photo.imagePath, 'The exported photo survives reopening');
        const secondBg = bg.svgDoc.cloneNode(true);
        const backgroundPhoto = secondBg.createElementNS('http://www.w3.org/2000/svg', 'image');
        backgroundPhoto.setAttribute('href', photo.imagePath);
        backgroundPhoto.setAttribute('width', '10');
        backgroundPhoto.setAttribute('height', '10');
        secondBg.documentElement.insertBefore(backgroundPhoto, secondBg.documentElement.firstChild);
        const withBackground = await editor.actions.buildMergedSvg(
            { ...bg, svgDoc: secondBg }, editor.state.elements);
        const both = new DOMParser().parseFromString(withBackground, 'image/svg+xml');
        check(both.querySelectorAll('image').length === 2 && both.querySelector('#hoakit-overlays > #Photo'),
            'An explicit overlay photo is retained even when background artwork also has an image');
        check(filterElementsAgainstBackground(editor.state.elements, bg.svgDoc).some(el => el.svgId === 'Photo'),
            'Shared background filtering does not discard an explicit overlay Photo');
        const legacyUrl = new URL('../docs_factory/publications/cover_templates/cover-example-1.svg', document.baseURI).href;
        const legacyBg = await editor.actions.loadCoverTemplateBackground(legacyUrl);
        editor.state.elements = [];
        editor.state.background = legacyBg;
        await editor.actions.seedElementsFromSvg(legacyBg.svgDoc, legacyBg.width, legacyBg.height);
        check(!editor.state.elements.some(el => /-container$/i.test(el.displayId || el.id)),
            'Legacy import does not list container rectangles as editable artwork');
        const legacyTitle = editor.state.elements.find(el => el.field === 'title');
        const legacySubtitle = editor.state.elements.find(el => el.field === 'subtitle');
        check(Math.abs(legacyTitle?.container?.width - 485.3) < .1 &&
            Math.abs(legacySubtitle?.container?.width - 435.6) < .1,
            'Legacy Title and Subtitle reuse author-drawn container widths');
        const expectedTriangles = {
            'shape-2-accent-darker': [
                { x: .29, y: 556.619 }, { x: .29, y: 791.698 }, { x: 67.217, y: 791.698 },
                { x: 157.304, y: 666.706 }, { x: .29, y: 556.619 }
            ],
            'shape-1-accent-light': [
                { x: 157.304, y: 666.706 }, { x: 67.217, y: 791.698 },
                { x: 335.573, y: 791.697 }, { x: 157.304, y: 666.706 }
            ]
        };
        const checkTriangles = (elements, stage) => {
            for (const [id, points] of Object.entries(expectedTriangles)) {
                const triangle = elements.find(el => (el.svgId || el.displayId || el.id) === id);
                check(JSON.stringify(triangle?.points) === JSON.stringify(points),
                    `${stage}: ${id} retains every Illustrator vertex`);
                check(triangle.width > 0 && triangle.height > 0 && triangle.visible !== false &&
                    triangle.fill !== 'none', `${stage}: ${id} remains visible with nonzero geometry`);
            }
        };
        checkTriangles(editor.state.elements, 'Legacy import');
        const checkDate = (elements, stage) => {
            const date = elements.find(el => (el.displayId || el.id) === 'Date');
            check(date && Math.abs(date.x - 16.61) < .001 &&
                Math.abs(date.y + date.font.size - 665.455) < .001,
                `${stage}: unnamed Date retains its Illustrator baseline`);
            check(Object.keys(expectedTriangles).every(id =>
                date.z > elements.find(el => (el.svgId || el.displayId || el.id) === id).z),
                `${stage}: Date paints above both triangles as in Illustrator`);
        };
        checkDate(editor.state.elements, 'Legacy import');
        const legacyMerged = new DOMParser().parseFromString(
            await editor.actions.buildMergedSvg(legacyBg, editor.state.elements), 'image/svg+xml');
        check(!Array.from(legacyMerged.querySelectorAll('[id]')).some(node => /-container$/i.test(node.id)),
            'Export removes legacy layout containers from printed artwork');
        const ids = Array.from(legacyMerged.querySelectorAll('[id]')).map(node => node.id);
        check(new Set(ids).size === ids.length, 'Legacy Save replaces root artwork without duplicating exported IDs');
        const legacyReopened = editor.actions.extractOverlayElements(legacyMerged);
        check(legacyReopened.length > 0,
            'Legacy saved cover reopens successfully in the explicit-overlay importer');
        checkTriangles(legacyReopened, 'First Save/reopen');
        checkDate(legacyReopened, 'First Save/reopen');
        const savedAgain = new DOMParser().parseFromString(await editor.actions.buildMergedSvg(
            { ...legacyBg, svgDoc: legacyMerged }, legacyReopened), 'image/svg+xml');
        checkTriangles(editor.actions.extractOverlayElements(savedAgain), 'Second Save/reopen');
        checkDate(editor.actions.extractOverlayElements(savedAgain), 'Second Save/reopen');
        const rasterUrl = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(savedAgain)],
            { type: 'image/svg+xml' }));
        try {
            const raster = new Image();
            raster.src = rasterUrl;
            await raster.decode();
            const canvas = document.createElement('canvas');
            canvas.width = legacyBg.width;
            canvas.height = legacyBg.height;
            const context = canvas.getContext('2d');
            context.drawImage(raster, 0, 0, canvas.width, canvas.height);
            for (const [id, x, y] of [
                ['shape-2-accent-darker', 20, 750], ['shape-1-accent-light', 180, 750]
            ]) {
                const pixel = Array.from(context.getImageData(x, y, 1, 1).data);
                context.clearRect(0, 0, 1, 1);
                if (id === 'shape-1-accent-light') {
                    const shader = savedAgain.getElementById('shader-accent-ligher');
                    context.globalAlpha = Number(shader.getAttribute('fill-opacity'));
                    context.fillStyle = shader.getAttribute('fill');
                    context.fillRect(0, 0, 1, 1);
                }
                context.globalAlpha = Number(savedAgain.getElementById(id).getAttribute('fill-opacity'));
                context.fillStyle = savedAgain.getElementById(id).getAttribute('fill');
                context.fillRect(0, 0, 1, 1);
                context.globalAlpha = 1;
                const expected = Array.from(context.getImageData(0, 0, 1, 1).data);
                check(pixel.every((channel, index) => Math.abs(channel - expected[index]) <= 1) && pixel[3] > 0,
                    `${id} actually paints its expected color after two Saves (${pixel}; expected ${expected})`);
            }
        } finally {
            URL.revokeObjectURL(rasterUrl);
        }
        const spacesDoc = legacyMerged.cloneNode(true);
        Object.keys(expectedTriangles).forEach(id => {
            const node = spacesDoc.getElementById(id);
            node.setAttribute('points', node.getAttribute('points').replaceAll(',', ' '));
        });
        checkTriangles(editor.actions.extractOverlayElements(spacesDoc), 'Space-separated overlay import');
        const duplicated = legacyMerged.cloneNode(true);
        const shape = duplicated.querySelector('#hoakit-overlays > polygon, #hoakit-overlays > rect');
        check(!!shape, 'Saved legacy fixture contains editable shapes');
        duplicated.documentElement.insertBefore(shape.cloneNode(true), duplicated.documentElement.firstChild);
        const recovered = editor.actions.extractOverlayElements(duplicated);
        check(recovered.length > 0 &&
            Array.from(duplicated.querySelectorAll('[id]')).filter(node => node.id === shape.id).length === 1,
            'Older saved files recover duplicate root/overlay shapes while preserving the editable copy');
        return { passed: checks };
    } finally {
        if (bg?.dataUrl?.startsWith('blob:')) URL.revokeObjectURL(bg.dataUrl);
        if (editor.state.background?.dataUrl?.startsWith('blob:')) URL.revokeObjectURL(editor.state.background.dataUrl);
        editor.dispose();
        fixture.remove();
    }
}
