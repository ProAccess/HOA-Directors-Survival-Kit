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
        return { passed: checks };
    } finally {
        if (bg?.dataUrl?.startsWith('blob:')) URL.revokeObjectURL(bg.dataUrl);
        if (editor.state.background?.dataUrl?.startsWith('blob:')) URL.revokeObjectURL(editor.state.background.dataUrl);
        editor.dispose();
        fixture.remove();
    }
}
