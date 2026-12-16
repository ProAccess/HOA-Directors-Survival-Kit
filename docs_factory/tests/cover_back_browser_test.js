// Run in a temporary signed-in tab with an existing front cover open. Saves are intercepted.
async function runCoverBackBrowserTests() {
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    const front = publicationCoverEditor;
    const back = publicationCoverBackEditor;
    // Publication Properties schedules its initial accent refresh after 600 ms.
    await new Promise(resolve => setTimeout(resolve, 1000));
    const selection = getLastPublicationSelection();
    const initialYaml = JSON.parse(JSON.stringify(fullYamlObjectForModal));
    const frontElements = JSON.stringify(front.state.elements);
    check(!!back.root && back.root.hidden, 'A legacy publication starts with a hidden back editor');
    const checkbox = document.getElementById('modal_coverBackEnabled');
    checkbox.click();
    check(!back.root.hidden && checkbox.getAttribute('aria-expanded') === 'true', 'Checking reveals the back editor');
    await loadCoverBackDesign({ template: front.currentTemplate, elements: [] });
    check(!!back.state.background?.dataUrl, 'Back template loads');
    check(back.state.elements.length > 0, 'Back imports template elements');
    check(JSON.stringify(front.state.elements) === frontElements, 'Back loading leaves front artwork unchanged');
    check(back.element('coverInputX') !== front.element('coverInputX'), 'Back controls are independent');
    const id = back.state.elements.find(element => !element.locked).id;
    back.actions.selectCoverElementById(id);
    const x = back.state.elements.find(element => element.id === id).x;
    const input = back.element('coverInputX');
    input.value = String(x + 7);
    input.dispatchEvent(new Event('change', { bubbles: true }));
    check(back.state.elements.find(element => element.id === id).x === x + 7, 'Back controls edit the back');
    check(JSON.stringify(front.state.elements) === frontElements, 'Back edits do not change front');
    back.element('coverBuilderPreview').dispatchEvent(new KeyboardEvent('keydown', {
        key: 'z', metaKey: true, ctrlKey: true, bubbles: true
    }));
    check(back.state.elements.find(element => element.id === id).x === x, 'Nested back keyboard undo targets back');
    check(JSON.stringify(front.state.elements) === frontElements, 'Nested back undo does not change front');
    back.element('coverBuilderPreview').dispatchEvent(new KeyboardEvent('keydown', {
        key: 'z', metaKey: true, ctrlKey: true, shiftKey: true, bubbles: true
    }));
    check(back.state.elements.find(element => element.id === id).x === x + 7, 'Nested back redo targets back');
    checkbox.click();
    check(back.root.hidden, 'Unchecking hides back');
    check(back.state.elements.find(element => element.id === id).x === x + 7, 'Unchecking retains edits');
    checkbox.click();
    const beforeSave = JSON.stringify(back.state.elements);
    const originalFetch = window.fetch;
    let savedYaml;
    let saveCount = 0;
    let composePayload;
    window.fetch = async (url, options) => {
        const body = options?.body;
        if (String(url).includes('compose_cover.php')) {
            composePayload = JSON.parse(body);
            return new Response(JSON.stringify({
                success: true, svg: '/cover-test/back.svg', pdf: '/cover-test/back.pdf',
                png: '/cover-test/back.png', path: '/cover-test/back.png'
            }), { status: 200 });
        }
        if (body instanceof FormData && body.get('action') === 'saveYamlString') {
            savedYaml = jsyaml.load(body.get('yamlContentString').replace(/^---\s*\n/, '').replace(/\n---\s*$/, ''));
            saveCount++;
            return new Response(JSON.stringify({ success: true }), { status: 200 });
        }
        return originalFetch(url, options);
    };
    try {
        await savePublicationPropertiesModal();
    } finally {
        window.fetch = originalFetch;
    }
    check(saveCount === 1, 'Publication Properties submits exactly one YAML save');
    check(savedYaml.cover_back_enabled === true, 'Include cover back is persisted');
    const frontStem = decodeURIComponent(String(initialYaml.cover?.output_svg || '').split('/').pop()).replace(/\.svg$/i, '');
    check(composePayload.force_overwrite === true &&
        composePayload.output_name === `${coverBackOutputName(back.currentTemplate, initialYaml)}.png` &&
        composePayload.output_name !== `${frontStem}.png`,
        'Back files are named after its template, never the front cover\'s name, and replaced in place');
    check(composePayload.publication === selection.publicationName, 'Back export targets the selected publication');
    check(composePayload.merged_svg.includes('hoakit-overlays'), 'Back export includes edited overlay artwork');
    check(savedYaml.cover_pages.find(page => page.id === 'back').output_svg === 'cover/back.svg',
        'Back assets are stored only in their supplemental page record');
    check(composePayload.portable_svg === true, 'Back export embeds images for copied or packaged publications');
    check(savedYaml.cover_pages.find(page => page.id === 'back').elements.find(element => element.id === id).x === x + 7,
        'Back geometry is in the saved YAML');
    check(savedYaml.title === initialYaml.title, 'Title expressions remain intact');
    check(savedYaml.cover.output_svg === initialYaml.cover.output_svg, 'Front-cover asset remains selected');
    check(back.root === null && back.listeners.length === 0, 'Closing the outer dialog cleans up nested back listeners');
    const rootMdFile = selection.selectedMdFile.slice(selection.publicationName.length + 1);
    await openPublicationInfoModal(selection.publicationName, rootMdFile);
    await new Promise(resolve => setTimeout(resolve, 200));
    fullYamlObjectForModal = savedYaml;
    await initializeCoverBackEditor();
    check(!back.root.hidden, 'Saved enabled back reopens visibly');
    check(JSON.stringify(back.state.elements) === beforeSave, 'Saved back artwork round-trips through YAML');
    const titleInput = document.getElementById('modal_yamlTitle');
    const originalTitle = titleInput.value;
    titleInput.value = 'Changed publication title';
    await loadCoverBackDesign(savedYaml.cover_pages.find(page => page.id === 'back'));
    check(back.state.elements.find(element => element.id.toLowerCase() === 'title').text === 'Changed publication title',
        'Default back title refreshes rather than retaining a prior profile value');
    check(back.state.elements.find(element => element.id === id).x === x + 7, 'Metadata refresh retains saved geometry');
    titleInput.value = originalTitle;
    await loadCoverBackDesign(savedYaml.cover_pages.find(page => page.id === 'back'));
    document.getElementById('modal_coverBackEnabled').click();
    const disabledYaml = JSON.parse(JSON.stringify(savedYaml));
    HOACoverPages.saveBack(disabledYaml, back, false);
    check(disabledYaml.cover_back_enabled === false, 'Disabled flag persists');
    check(JSON.stringify(disabledYaml.cover_pages[0].elements) === beforeSave, 'Disabling retains saved back artwork');
    return `${checks} cover-back editor/export/save/reopen checks passed (composition and YAML save intercepted; no publication files changed).`;
}
