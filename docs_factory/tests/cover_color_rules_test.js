// Run in a signed-in application page. Fixtures stay in memory; no cover files are saved.
async function runCoverColorRuleTests() {
    const response = await fetch(new URL('../js/cover-editor-actions.js', document.baseURI));
    if (!response.ok) throw new Error(`Cannot load cover actions: HTTP ${response.status}`);
    const source = await response.text();
    let accent = '#44813d';
    const textInputs = {};
    const factory = new Function('globalThis', 'getElementValue', 'buildAccentPalette', 'ACCENT_DEFAULT',
        'evaluateCoverExpression', 'fullYamlObjectForModal',
        source + ';return globalThis.HOACreateCoverEditorActions;')(
        { location }, id => textInputs[id] ?? accent, buildAccentPalette, accent, async value => value, {});
    const editor = new HOACoverEditor();
    editor.actions = factory(editor);
    const fixture = document.createElement('section');
    fixture.hidden = true;
    fixture.innerHTML = '<div id="coverElementTree"></div><div id="coverColorSwatches"></div>';
    document.body.appendChild(fixture);
    editor.bind(fixture);
    const parse = text => new DOMParser().parseFromString(text, 'image/svg+xml');
    const svgNS = 'http://www.w3.org/2000/svg';
    const original = `<svg xmlns="${svgNS}" viewBox="0 0 600 800">
      <defs><style>.shared { fill:#005d9c; stroke:#333333; stroke-width:2; }</style>
        <linearGradient id="gradient"><stop stop-color="#ff0000"/><stop offset="1" stop-color="#0000ff"/></linearGradient>
        <clipPath id="frame"><rect width="100" height="100"/></clipPath>
      </defs>
      <g id="Background-accent-light"><rect id="Backdrop" width="600" height="800" fill="#ffffff"/></g>
      <g id="hoakit-overlays">
        <rect id="Untouched" class="shared" width="100" height="50"/>
        <rect id="Title-2-container" x="30" y="40" width="300" height="100" fill="none"/>
        <text id="Title-2-accent-dark" x="30" y="60" font-size="20" fill="#ffffff">Title</text>
        <g id="Panel-accent">
          <rect id="Inherited" width="100" height="40" fill="#000000" stroke="#ffffff"/>
          <g id="Nested-fill-accent-light">
            <path id="Child" d="M0 0 L100 0 L100 50 Z" fill="#123456" stroke="#123456"/>
            <rect id="Fixed-hex-44813d" width="20" height="20" fill="#ff0000"/>
          </g>
          <path id="Line" d="M0 0 L100 0" fill="none" stroke="#005d9c"/>
          <rect id="Gradient" width="30" height="30" fill="url(#gradient)" stroke="none"/>
          <image id="Picture" href="data:image/png;base64,AA==" width="10" height="10"/>
        </g>
        <rect id="Referenced" width="10" height="10" fill="#123456" stroke="#333333" stroke-width="2"/>
        <g id="Reference-user"><use href="#Referenced"/></g>
      </g>
    </svg>`;
    let checks = 0;
    const check = (condition, label) => {
        if (!condition) throw new Error(label);
        checks++;
    };
    const nodeFill = (doc, id) => doc.getElementById(id).getAttribute('fill');
    try {
        const doc = parse(original);
        editor.state.elements = editor.actions.extractOverlayElements(doc);
        const palette = buildAccentPalette(accent);
        const invisibleNames = parse(`<svg xmlns="${svgNS}" viewBox="0 0 600 800">
          <g id="hoakit-overlays">
            <rect id="Title-container" x="20" y="20" width="400" height="100" fill="none"/>
            <text id="Title-accent_x200B_" x="20" y="40" fill="#005d9c">Title</text>
            <rect id="Subtitle-container" x="20" y="140" width="400" height="80" fill="none"/>
            <text id="Subtitle-accent_x200B_" x="20" y="160" fill="#005d9c">Subtitle</text>
            <rect id="Base_1-accent_x200B_" width="600" height="100" fill="#005d9c"/>
            <rect id="Base_2-accent\u200b" width="600" height="100" fill="#005d9c"/>
          </g></svg>`);
        const imported = editor.actions.extractOverlayElements(invisibleNames);
        for (const field of ['title', 'subtitle']) {
            const text = imported.find(el => el.field === field);
            check(text?.color === palette.accent && text.container?.width === 400,
                `Illustrator's encoded zero-width space preserves ${field} identity, container, and accent color`);
        }
        check(imported.filter(el => el.type === 'shape').every(el => el.color === palette.accent),
            'Encoded and literal zero-width spaces do not block rectangle accent rules');
        check(invisibleNames.getElementById('Title-accent') !== null &&
            !new XMLSerializer().serializeToString(invisibleNames).includes('_x200B_'),
            'Import removes invisible characters from SVG IDs');
        const priorElements = editor.state.elements;
        editor.state.elements = imported;
        textInputs.modal_yamlTitle = 'Association Directors Handbook';
        textInputs.modal_yamlSubtitle = 'Practical Board Guidance';
        await editor.actions.applyCoverTextFromDialog();
        check(imported.find(el => el.field === 'title').text === textInputs.modal_yamlTitle &&
            imported.find(el => el.field === 'subtitle').text === textInputs.modal_yamlSubtitle,
            'Title and Subtitle with encoded zero-width spaces receive Publication Properties values');
        editor.state.elements = priorElements;
        const linkedNames = parse(`<svg xmlns="${svgNS}">
          <style>#Mark_x200B_ {fill:#123456} #Mark_x200B_extra {fill:#654321}</style>
          <g id="hoakit-overlays">
            <rect id="Mark_x200B_" data-name="Mark\u200b" width="20" height="20"/>
            <g id="Linked"><use href="#Mark_x200B_"/></g>
          </g></svg>`);
        editor.actions.extractOverlayElements(linkedNames);
        check(linkedNames.querySelector('use').getAttribute('href') === '#Mark' &&
            linkedNames.getElementById('Mark').getAttribute('data-name') === 'Mark',
            'Import cleans author names and updates fragment links');
        check(linkedNames.querySelector('style').textContent.includes('#Mark {') &&
            linkedNames.querySelector('style').textContent.includes('#Mark_x200B_extra'),
            'Import updates ID selectors without altering longer unrelated IDs');
        const conflicting = parse(`<svg xmlns="${svgNS}"><g id="hoakit-overlays">
          <rect id="Same"/><rect id="Same_x200B_"/></g></svg>`);
        let conflict = false;
        try { editor.actions.extractOverlayElements(conflicting); } catch (error) {
            conflict = error.message.includes('names conflict');
        }
        check(conflict && conflicting.getElementById('Same_x200B_') !== null,
            'Conflicting clean IDs are reported before mutating the SVG');
        check(nodeFill(doc, 'Backdrop') === palette['accent-light'], 'Background group instructions apply outside editable overlays');
        check(editor.state.elements.find(el => el.id === 'untouched').color === '#005d9c',
            'Untagged artwork retains its class-based color');
        const title = editor.state.elements.find(el => el.type === 'text');
        check(title.field === 'title' && title.container?.width === 300 && title.color === palette['accent-dark'],
            'Numbered publication fields and their containers work with color suffixes');
        const panel = editor.state.elements.find(el => el.type === 'group' && el.displayId === 'Panel-accent');
        let group = parse(panel.groupSvg);
        check(nodeFill(group, 'Inherited') === palette.accent, 'Group shorthand overrides black and white solid paints');
        check(nodeFill(group, 'Child') === palette['accent-light'] &&
            group.getElementById('Child').getAttribute('stroke') === palette.accent,
            'Nearest nested instructions win independently for fill and stroke');
        check(nodeFill(group, 'Fixed-hex-44813d') === '#44813d', 'Child fixed-color suffix overrides a parent palette rule');
        check(nodeFill(group, 'Line') === 'none' && nodeFill(group, 'Gradient') === 'url(#gradient)' &&
            group.getElementById('Gradient').getAttribute('stroke') === 'none',
            'Absent paints and gradients are preserved');
        check(doc.querySelector('linearGradient stop').getAttribute('stop-color') === '#ff0000' &&
            doc.querySelector('clipPath rect').getAttribute('fill') === null,
            'Gradient definitions and clipping geometry are not recolored');
        const select = el => {
            editor.state.selectedIds = [el.id];
            editor.state.selectedId = el.id;
        };
        let referenced = editor.state.elements.find(el => el.id === 'referenced');
        select(referenced);
        editor.actions.selectCoverColorSwatch(palette['accent-dark'], false, 'accent-dark');
        check(referenced.displayId === 'Referenced-fill-accent-dark' &&
            referenced.color === palette['accent-dark'], 'Palette clicks record the shade, not its resolved hex');
        referenced = editor.state.elements.find(el => el.id === 'referenced');
        editor.state.colorMode = 'stroke';
        editor.actions.handleCoverColorInputChange('#44813d');
        referenced = editor.state.elements.find(el => el.id === 'referenced');
        check(referenced.displayId === 'Referenced-fill-accent-dark-stroke-hex-44813d' &&
            referenced.stroke === '#44813d', `Fixed stroke changes do not replace the adaptive fill (${referenced.displayId})`);
        editor.state.colorMode = 'fill';
        editor.actions.handleCoverColorInputChange(palette['accent-dark']);
        referenced = editor.state.elements.find(el => el.id === 'referenced');
        check(referenced.displayId.includes('-fill-hex-'), 'A hex equal to a palette shade is still fixed');
        check(fixture.querySelector('button[title="dark"]').style.borderWidth === '1px',
            'A fixed hex does not show a palette shade as selected merely because the values match');
        editor.actions.selectCoverColorSwatch(palette['accent-light'], false, 'accent-light');
        referenced = editor.state.elements.find(el => el.id === 'referenced');
        check(referenced.displayId === 'Referenced-fill-accent-light-stroke-hex-44813d',
            'A new palette choice replaces a hex instruction without stacking suffixes');
        const adaptiveName = referenced.displayId;
        editor.actions.undoCoverChange();
        check(editor.state.elements.find(el => el.id === 'referenced').displayId.includes('-fill-hex-'),
            'Undo restores the prior color instruction');
        editor.actions.redoCoverChange();
        check(editor.state.elements.find(el => el.id === 'referenced').displayId === adaptiveName,
            'Redo restores the adaptive name');
        accent = '#9040b0';
        await editor.actions.maybeApplyAccentPaletteToElements();
        let active = editor.state.elements.find(el => el.id === 'referenced');
        check(active.color === buildAccentPalette(accent)['accent-light'] && active.stroke === '#44813d',
            'Accent changes update palette paints but not fixed paints');
        const bg = { width: 600, height: 800, svgDoc: doc };
        const merged = await editor.actions.buildMergedSvg(bg, editor.state.elements);
        check(!!merged, 'The composed SVG builds');
        const saved = parse(merged);
        check(saved.querySelector('use').getAttribute('href') === '#' + adaptiveName,
            'Renaming an exported element updates SVG fragment references');
        check(nodeFill(saved, 'Backdrop') === buildAccentPalette(accent)['accent-light'],
            'Export recolors background and nested artwork using the same rules');
        editor.templateSource = 'user';
        editor.state.elements = editor.actions.extractOverlayElements(saved);
        active = editor.state.elements.find(el => el.displayId === adaptiveName);
        check(active?.color === buildAccentPalette(accent)['accent-light'] && active.stroke === '#44813d',
            'Saved user covers reopen with independent adaptive and fixed paints');
        accent = '#2060a0';
        await editor.actions.maybeApplyAccentPaletteToElements();
        check(active.color === buildAccentPalette(accent)['accent-light'] && active.stroke === '#44813d',
            'Reopened user covers still follow future accent changes');
        const savedPanel = editor.state.elements.find(el => el.displayId === 'Panel-accent');
        group = parse(savedPanel.groupSvg);
        check(nodeFill(group, 'Child') === buildAccentPalette(accent)['accent-light'] &&
            nodeFill(group, 'Fixed-hex-44813d') === '#44813d',
            'Nested child precedence survives save, reopen, and another accent change');
        select(active);
        editor.actions.selectCoverColorSwatch('transparent', true);
        active = editor.state.elements.find(el => el.id === active.id);
        check(active.color === 'none' || active.color === 'transparent', 'No Fill removes only the chosen paint');
        const noFill = parse(await editor.actions.buildMergedSvg(bg, editor.state.elements));
        editor.state.elements = editor.actions.extractOverlayElements(noFill);
        active = editor.state.elements.find(el => el.displayId.startsWith('Referenced-'));
        select(active);
        editor.actions.selectCoverColorSwatch(buildAccentPalette(accent).accent, false, 'accent');
        active = editor.state.elements.find(el => el.id === active.id);
        check(active.color === buildAccentPalette(accent).accent && active.stroke === '#44813d',
            'A palette choice can restore a fill after saving and reopening No Fill');
        let editablePanel = editor.state.elements.find(el => el.displayId === 'Panel-accent');
        select(editablePanel);
        editor.actions.handleCoverColorInputChange('#abcdef');
        editablePanel = editor.state.elements.find(el => el.id === editablePanel.id);
        group = parse(editablePanel.groupSvg);
        check(nodeFill(group, 'Inherited') === '#abcdef' &&
            nodeFill(group, 'Child') === buildAccentPalette(accent)['accent-light'] &&
            nodeFill(group, 'Line') === 'none',
            'Group color edits preserve explicit child choices and absent paints');
        editor.actions.selectCoverColorSwatch('transparent', true);
        editablePanel = editor.state.elements.find(el => el.id === editablePanel.id);
        group = parse(editablePanel.groupSvg);
        check(nodeFill(group, 'Inherited') === 'none' &&
            nodeFill(group, 'Child') === buildAccentPalette(accent)['accent-light'],
            'Group No Fill affects inheriting children, not explicitly tagged children');
        const groupNoFill = parse(await editor.actions.buildMergedSvg(bg, editor.state.elements));
        editor.state.elements = editor.actions.extractOverlayElements(groupNoFill);
        editablePanel = editor.state.elements.find(el => el.displayId.startsWith('Panel-'));
        select(editablePanel);
        editor.actions.selectCoverColorSwatch(buildAccentPalette(accent)['accent-dark'], false, 'accent-dark');
        editablePanel = editor.state.elements.find(el => el.id === editablePanel.id);
        group = parse(editablePanel.groupSvg);
        check(nodeFill(group, 'Inherited') === buildAccentPalette(accent)['accent-dark'] &&
            nodeFill(group, 'Line') === 'none',
            'A saved group can regain its painted fills without filling stroke-only children');
        editor.state.elements = [title];
        select(title);
        editor.actions.selectCoverColorSwatch(palette.accent, false, 'accent');
        const renamedTitle = editor.state.elements[0];
        check(renamedTitle.displayId === 'Title-2-accent' && renamedTitle.field === 'title' &&
            !renamedTitle.displayId.includes('stroke'),
            'Fill-only text uses a clean shorthand without phantom stroke instructions');
        editor.state.colorMode = 'stroke';
        const titleName = renamedTitle.displayId;
        editor.actions.selectCoverColorSwatch('transparent', true);
        check(editor.state.elements[0].displayId === titleName,
            'No Stroke on already unstroked text does not add stroke-none');
        editor.state.colorMode = 'fill';
        editor.actions.handleCoverColorInputChange('#005d9c');
        check(editor.state.elements[0].displayId === 'Title-2-hex-005d9c',
            'Fixed text fill replaces the palette rule without retaining an unused stroke shade');
        const inheritedDoc = parse(`<svg xmlns="${svgNS}"><g id="Outer-accent-dark"><g id="hoakit-overlays">
          <rect id="InheritedTop" width="10" height="10" fill="#ffffff"/>
        </g></g></svg>`);
        editor.state.elements = editor.actions.extractOverlayElements(inheritedDoc);
        accent = '#b04020';
        await editor.actions.maybeApplyAccentPaletteToElements();
        check(editor.state.elements[0].color === buildAccentPalette(accent)['accent-dark'],
            'An instruction above hoakit-overlays remains effective in editor state');
        const inheritedSaved = parse(editor.actions.buildOverlaySvgString(editor.state.elements));
        const inheritedReopened = editor.actions.extractOverlayElements(inheritedSaved)[0];
        check(inheritedReopened.inheritedColorRules.fill === 'accent-dark',
            'Inherited instructions survive export even when an outer group is not exported');
        const namedDoc = parse(`<svg xmlns="${svgNS}"><g id="hoakit-overlays">
          <text id="encoded" data-name="Subtitle-2-accent-light" x="20" y="40" font-size="16" fill="#ffffff">Subtitle</text>
        </g></svg>`);
        const named = editor.actions.extractOverlayElements(namedDoc)[0];
        check(named.field === 'subtitle' && named.displayId === 'Subtitle-2-accent-light' &&
            named.svgId === 'encoded', 'Illustrator data-name preserves field and color instructions separately from encoded ids');
        return { passed: checks };
    } finally {
        editor.dispose();
        fixture.remove();
    }
}
