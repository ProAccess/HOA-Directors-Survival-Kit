// Run in a signed-in application page; only independent scratch editors are used.
async function runCoverAddedImageTests() {
    const editor = new HOACoverEditor();
    editor.runtimeCoverPalette = {};
    editor.actions = HOACreateCoverEditorActions(editor);
    const parse = xml => new DOMParser().parseFromString(xml, 'image/svg+xml');
    const check = (condition, message) => { if (!condition) throw new Error(message); };
    try {
        let background = {
            width: 100, height: 100,
            svgDoc: parse('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><image id="photo_1" href="background.png" width="100" height="100"/></svg>')
        };
        let elements = [
            { id: 'photo_user', type: 'image', isBackgroundProxy: true, imagePath: 'background.png',
                x: 0, y: 0, width: 100, height: 100, z: 0, visible: true },
            { id: 'image_1', type: 'image', imagePath: '',
                x: 10, y: 15, width: 30, height: 40, z: 1, visible: true }
        ];
        editor.state.background = background;
        editor.originalSvgText = new XMLSerializer().serializeToString(background.svgDoc);
        editor.state.elements = elements;
        editor.state.photoTargetId = 'image_1';
        editor.state.photoHref = 'background.png';
        editor.state.photoLocalPath = 'background.png';
        await editor.actions.selectInlineCoverPhoto('overlay.png', 'overlay.png', 'overlay.png');
        check(editor.state.photoHref === 'background.png' && editor.state.photoLocalPath === 'background.png',
            'Choosing an added image must not change background photo state');
        check(parse(editor.originalSvgText).querySelector('image').getAttribute('href') === 'background.png',
            'Choosing an added image must not rewrite the background SVG');
        for (let i = 0; i < 3; i++) {
            const svg = await editor.actions.buildMergedSvg(background, elements);
            check(!!svg, 'Cover SVG must be created');
            const saved = parse(svg);
            const images = saved.querySelectorAll('#hoakit-overlays image');
            check(images.length === 1 && images[0].id === 'image_1',
                'Added image must survive alongside the background without duplicating its proxy');
            check(images[0].getAttribute('href') === 'overlay.png' &&
                ['x', 'y', 'width', 'height'].map(name => images[0].getAttribute(name)).join(',') === '10,15,30,40',
                'Added image retains its source and geometry');
            check(saved.querySelector(':root > image').getAttribute('href') === 'background.png',
                'Background photo remains unchanged');
            elements = editor.actions.extractOverlayElements(saved);
            check(elements.length === 1 && elements[0].id === 'image_1',
                'Added image remains editable after reopening');
            background = { ...background, svgDoc: saved };
        }
        return 'PASS added image survives repeated save and reopen with a background photo';
    } finally {
        editor.dispose();
    }
}

async function runCoverSandwichTests() {
    const editor = new HOACoverEditor();
    editor.actions = HOACreateCoverEditorActions(editor);
    const parse = xml => new DOMParser().parseFromString(xml, 'image/svg+xml');
    let checks = 0;
    const check = (condition, message) => { if (!condition) throw new Error(message); checks++; };
    try {
        const bg = { width: 400, height: 200, svgDoc: parse(
            '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200" viewBox="0 0 400 200"/>') };
        const element = {
            id: 'title', displayId: 'Title-fit-sandwich', type: 'text', x: 20, y: 30, width: 250, height: 45,
            font: { size: 20, family: 'Open Sans', weight: '400', style: 'normal' },
            align: 'center', color: '#245578', opacity: .7, text: '{assn_name}', field: 'title',
            originalText: '{assn_name}', templatePlaceholder: '{assn_name}', fitMode: 'sandwich',
            container: { x: 20, y: 30, width: 250, height: 45 }
        };
        const merged = await editor.actions.buildMergedSvg(bg, [element]);
        const doc = parse(merged);
        const text = doc.querySelector('#hoakit-overlays > text');
        const rules = text.nextElementSibling;
        const preview = parse(`<svg xmlns="http://www.w3.org/2000/svg">${editor.actions.renderCoverElementSvg(element)}</svg>`);
        check(rules.getAttribute('data-cover-sandwich') === '1' && rules.querySelectorAll('line').length === 2,
            'export has exactly two attached borders');
        check(preview.querySelector('g[data-cover-sandwich]').outerHTML === rules.outerHTML,
            'preview and exported borders match');
        let current = merged;
        for (let i = 0; i < 3; i++) {
            const restored = editor.actions.extractOverlayElements(parse(current));
            check(restored.length === 1 && restored[0].fitMode === 'sandwich' && restored[0].align === 'center',
                'save/reopen preserves one editable sandwich field and its alignment');
            current = await editor.actions.buildMergedSvg(bg, restored);
            check(parse(current).querySelectorAll('g[data-cover-sandwich] line').length === 2,
                'repeated saves do not duplicate borders');
        }
        const patches = [];
        for (const value of ['Pine', 'A considerably longer association name']) {
            patches.push((await editor.actions.prepareRuntimeCoverPatches(parse(merged), { title: value },
                async input => input.replace('{assn_name}', value), '#5cac34'))[0]);
        }
        check(patches.every(p => p.sandwich?.length === 5 && p.sandwich.every(Number.isFinite)),
            'profile rendering emits bounded numeric border geometry');
        check(patches[0].sandwich[1] - patches[0].sandwich[0] !== patches[1].sandwich[1] - patches[1].sandwich[0],
            'profile changes recompute the border width');
        const reusable = await editor.actions.prepareReusableCoverPatches(parse(merged), '#5cac34');
        check(reusable[0].template_text === '{assn_name}' && reusable[0].sandwich.length === 5,
            'reusable cover restores its expression and recomputes borders');
        const template = parse(await editor.actions.buildMergedSvg(bg, editor.actions.coverElementsForTemplate(
            [{ ...element, text: 'Previous association' }]), true));
        check(template.querySelector('#hoakit-overlays > text').getAttribute('data-text') === '{assn_name}'
            && template.querySelectorAll('g[data-cover-sandwich] line').length === 2
            && !new XMLSerializer().serializeToString(template).includes('Previous association'),
            'Save as Template restores the expression without losing sandwich borders');
        const rotated = { ...element, displayId: 'Title-accent-dark-fit-sandwich',
            rotation: 30, glyphScaleX: .8, baselineFixed: true, baselineOffset: 25 };
        const rotatedDoc = parse(await editor.actions.buildMergedSvg(bg, [rotated]));
        const rotatedText = rotatedDoc.querySelector('#hoakit-overlays > text');
        const rotatedRules = rotatedText.nextElementSibling;
        check(rotatedText.getAttribute('transform') === rotatedRules.getAttribute('transform'),
            'borders turn and scale with the text');
        check(rotatedRules.firstElementChild.getAttribute('stroke') === rotatedText.getAttribute('fill'),
            'palette changes recolor the borders with the text');
        const restoredRotated = editor.actions.extractOverlayElements(rotatedDoc)[0];
        check(restoredRotated.baselineFixed && restoredRotated.baselineOffset === 25,
            'fixed baseline survives a sandwich save/reopen');
        return `${checks} sandwich browser checks passed.`;
    } finally {
        editor.dispose();
    }
}

// Run on a fresh application page, before any cover loads Cormorant SC.
async function runCoverSandwichFontLoadTests() {
    const editor = new HOACoverEditor();
    editor.actions = HOACreateCoverEditorActions(editor);
    const parse = xml => new DOMParser().parseFromString(xml, 'image/svg+xml');
    const value = 'A Practical Guide for Directors and Their Communities';
    const svg = parse(`<svg xmlns="http://www.w3.org/2000/svg" width="500" height="100" viewBox="0 0 500 100">
        <g id="hoakit-overlays"><text id="Subtitle-fit-sandwich" data-text="{subtitle}"
            data-x="30" data-y="20" data-width="400" data-height="30" data-align="center"
            data-fit-mode="sandwich" data-container-x="30" data-container-y="20"
            data-container-width="400" data-container-height="30"
            font-family="Cormorant SC" font-weight="500" font-size="20" fill="#0000ff">{subtitle}</text>
            <g data-cover-sandwich="1"><line/><line/></g></g></svg>`);
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    try {
        check(!Array.from(document.fonts).some(face => face.family === 'HOA Cover Cormorant SC'),
            'The test requires a fresh page without the measurement font');
        const patches = await editor.actions.prepareRuntimeCoverPatches(svg, { subtitle: value },
            async input => input.replace('{subtitle}', value), '#5cac34');
        const patch = patches[0];
        check(Array.from(document.fonts).some(face => face.family === 'HOA Cover Cormorant SC'
            && face.weight === '500' && face.status === 'loaded'), 'Bundled Cormorant face loads before fitting');
        const text = parse(`<svg xmlns="http://www.w3.org/2000/svg">${patch.text_svg}</svg>`).querySelector('text');
        const [left, right] = patch.sandwich;
        check(right - left <= 400.01 && left >= 29.99 && right <= 430.01, 'Borders fit the text container');
        const response = await fetch(`${HOA_COVER_FONT_URL}?family=Cormorant%20SC&weight=500&style=normal`);
        check(response.ok, 'Bundled face is available for the rendered SVG');
        const bytes = new Uint8Array(await response.arrayBuffer());
        let binary = '';
        for (let i = 0; i < bytes.length; i += 8192) binary += String.fromCharCode(...bytes.subarray(i, i + 8192));
        const output = parse(`<svg xmlns="http://www.w3.org/2000/svg" width="500" height="100" viewBox="0 0 500 100">
            <style>@font-face{font-family:'HOA Isolated Test Font';font-weight:500;src:url(data:font/ttf;base64,${btoa(binary)})}</style>
            </svg>`);
        text.setAttribute('font-family', 'HOA Isolated Test Font');
        output.documentElement.appendChild(output.importNode(text, true));
        const image = new Image();
        image.src = 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(new XMLSerializer().serializeToString(output))));
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = 1500; canvas.height = 300;
        const ctx = canvas.getContext('2d');
        ctx.drawImage(image, 0, 0, canvas.width, canvas.height);
        const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height).data;
        let min = canvas.width, max = -1;
        for (let y = 0; y < canvas.height; y++) for (let x = 0; x < canvas.width; x++) {
            if (pixels[(y * canvas.width + x) * 4 + 3] > 80) { min = Math.min(min, x); max = Math.max(max, x); }
        }
        check(max >= 0 && min / 3 >= left - 1.5 && max / 3 <= right + 1.5,
            `Rendered text (${min / 3}–${max / 3}) must stay within its borders (${left}–${right})`);
        check(min / 3 - left < 4 && right - max / 3 < 4,
            'The isolated SVG must actually render the embedded face, not a narrower fallback');
        const oldUrl = window.HOA_COVER_FONT_URL;
        try {
            window.HOA_COVER_FONT_URL = '/missing-cover-font-endpoint';
            svg.querySelector('text').setAttribute('font-family', 'Poppins');
            let failed = false;
            try {
                await editor.actions.prepareRuntimeCoverPatches(svg, { subtitle: value }, async input => input, '#5cac34');
            } catch (error) {
                failed = /Cannot load cover font Poppins/.test(error.message);
            }
            check(failed, 'Font delivery failure must be reported instead of measuring a fallback');
        } finally {
            window.HOA_COVER_FONT_URL = oldUrl;
        }
        return 'PASS fresh-page font fitting, rendered sandwich bounds, and font-load failure';
    } finally {
        editor.dispose();
    }
}

async function runCoverFieldUndoTests(factory = HOACreateCoverEditorActions) {
    const editor = new HOACoverEditor();
    editor.actions = factory(editor);
    const root = document.createElement('div');
    root.innerHTML = '<div id="modal_coverBuilder"><input id="coverInputX" type="number">' +
        '<input id="coverInputColorHex" type="text"><textarea id="coverInputText"></textarea></div>';
    document.body.append(root);
    editor.bind(root);
    let checks = 0;
    const check = (ok, message) => { if (!ok) throw new Error(message); checks++; };
    const key = (field, redo = false) => {
        const event = new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, shiftKey: redo, bubbles: true, cancelable: true
        });
        field.dispatchEvent(event);
        check(event.defaultPrevented, 'Undo/Redo must never reach browser tab history');
    };
    try {
        editor.state.elements = [{ id: 'rect', type: 'shape', shape: 'rect', x: 10, y: 20, width: 30, height: 40 }];
        editor.state.selectedId = 'rect';
        editor.state.selectedIds = ['rect'];
        editor.actions.attachCoverUndoListeners();
        const number = editor.element('coverInputX');
        number.value = '10';
        number.addEventListener('change', () => editor.actions.updateCoverElementField('x', number.value));
        for (const field of [number, editor.element('coverInputColorHex'), editor.element('coverInputText')]) {
            field.value = field === number ? '10' : 'Original';
            field.focus();
            field.dispatchEvent(new InputEvent('beforeinput', { bubbles: true, inputType: 'insertText' }));
            field.value = field === number ? '25' : 'Changed';
            field.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'insertText' }));
            key(field);
            check(field.value === (field === number ? '10' : 'Original'), 'Pending typing is undone in every field type');
            key(field, true);
            check(field.value === (field === number ? '25' : 'Changed'), 'Pending typing can be redone');
            key(field);
            key(field);
        }
        number.focus();
        number.value = '35';
        number.dispatchEvent(new Event('change', { bubbles: true }));
        await new Promise(resolve => setTimeout(resolve, 0));
        key(number);
        check(editor.state.elements[0].x === 10, 'Applied numeric edit is undone in cover history');
        key(number, true);
        check(editor.state.elements[0].x === 35, 'Applied numeric edit can be redone');
        key(number);
        key(number);
        check(editor.state.elements[0].x === 10, 'Exhausted cover history stays inside Cover Builder');
        return { passed: true, checks };
    } finally {
        editor.dispose();
        root.remove();
    }
}

async function runCoverMultiDragTests(factory = HOACreateCoverEditorActions) {
    const editor = new HOACoverEditor();
    editor.actions = factory(editor);
    const root = document.createElement('div');
    root.style.cssText = 'position:fixed;left:-1000px;top:0;width:300px;height:300px;';
    root.innerHTML = '<div id="coverBuilderPreview"></div>';
    document.body.append(root);
    editor.bind(root);
    const check = (ok, message) => { if (!ok) throw new Error(message); };
    try {
        editor.state.elements = [
            { id: 'drag-a', type: 'shape', shape: 'rect', x: 10, y: 10, width: 30, height: 20, color: '#333333', z: 1 },
            { id: 'drag-b', type: 'shape', shape: 'rect', x: 60, y: 60, width: 30, height: 20, color: '#666666', z: 2 }
        ];
        editor.state.selectedIds = ['drag-a', 'drag-b'];
        editor.state.selectedId = 'drag-a';
        editor.state.background = {
            width: 100, height: 100,
            dataUrl: 'data:image/svg+xml,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"/>')
        };
        editor.actions.renderCoverOverlay(editor.state.background);
        editor.actions.ensureCoverDragListeners();
        const svg = root.querySelector('#coverBuilderOverlaySvg');
        const rect = svg.getBoundingClientRect();
        const vb = svg.viewBox.baseVal;
        const pointer = (name, x, y) => new PointerEvent(name, {
            bubbles: true, cancelable: true, pointerId: 1,
            clientX: rect.left + x / vb.width * rect.width,
            clientY: rect.top + y / vb.height * rect.height
        });
        const hitbox = root.querySelector('rect[onpointerdown*="drag-b"][onpointerdown*="move"]');
        check(!!hitbox, 'Actual rendered selection has a move hitbox');
        hitbox.dispatchEvent(pointer('pointerdown', 70, 70));
        window.dispatchEvent(pointer('pointermove', 80, 76));
        window.dispatchEvent(pointer('pointerup', 80, 76));
        root.querySelector('rect[onclick*="drag-b"]').dispatchEvent(new MouseEvent('click', { bubbles: true }));
        check(editor.state.elements[0].x === 20 && editor.state.elements[0].y === 16,
            'The first selected element moves through actual pointer handlers');
        check(editor.state.elements[1].x === 70 && editor.state.elements[1].y === 66,
            'The grabbed element moves by the same delta');
        check(editor.state.selectedIds.length === 2, 'The trailing click retains the selection');
        editor.actions.undoCoverChange();
        check(editor.state.elements[0].x === 10 && editor.state.elements[1].x === 60, 'One undo restores both elements');
        editor.actions.redoCoverChange();
        check(editor.state.elements[0].x === 20 && editor.state.elements[1].x === 70, 'One redo restores both elements');
        return { passed: true, checks: 6 };
    } finally {
        editor.dispose();
        root.remove();
    }
}

async function runCoverTextFittingTests(factory = HOACreateCoverEditorActions) {
    const editor = new HOACoverEditor();
    editor.actions = factory(editor);
    const controls = document.createElement('div');
    controls.hidden = true;
    const parse = svg => new DOMParser().parseFromString(svg, 'image/svg+xml');
    let checks = 0;
    const check = (ok, message) => {
        if (!ok) throw new Error(message);
        checks++;
    };
    const fixture = (name, container = true) => parse(
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 300 100"><g id="hoakit-overlays">' +
        (container ? '<rect id="Title-container" x="20" y="10" width="168" height="22" fill="none"/>' : '') +
        `<g id="${name}"><text font-family="serif" font-size="18" transform="translate(20 28)">Title</text></g>` +
        '</g></svg>');
    try {
        for (const mode of ['wrap', 'shrink', 'line', 'grow']) {
            const elements = editor.actions.extractOverlayElements(fixture(`Title-fit-${mode}-accent-dark`));
            const el = elements[0];
            check(el.type === 'text' && el.field === 'title' && el.fitMode === mode &&
                Math.abs(el.width - 168) < .001 && Math.abs(el.height - 22) < .001 && Math.abs(el.y - 10) < .001,
                `${mode}: wrapper uses the exact container bounds before first rendering`);
            el.text = 'Redwood Acres Homeowners Association';
            el.align = 'center';
            editor.state.elements = [el];
            const markup = editor.actions.buildOverlaySvgString(elements);
            const saved = parse(`<svg xmlns="http://www.w3.org/2000/svg">${markup}</svg>`);
            const text = saved.querySelector('text');
            const size = Number(text.getAttribute('font-size'));
            const lines = new Map();
            text.querySelectorAll('tspan').forEach(span => lines.set(span.getAttribute('y'),
                (lines.get(span.getAttribute('y')) || '') + span.textContent));
            if (mode !== 'wrap') {
                const ctx = document.createElement('canvas').getContext('2d');
                ctx.font = `normal normal ${size}px serif`;
                check([...lines.values()].every(line => ctx.measureText(line).width <= 168 + .001) &&
                    size * 1.2 * lines.size <= 22 + .001, `${mode}: rendered text fits both dimensions`);
            }
            if (mode === 'line' || mode === 'grow') check(lines.size === 1, `${mode}: no automatic wrapping`);
            if (mode !== 'grow') check(size <= 18, `${mode}: never grows above the designed size`);
            const reopened = editor.actions.extractOverlayElements(saved)[0];
            check(reopened.fitMode === mode && reopened.font.size === 18 && reopened.text === el.text &&
                reopened.width === el.width && reopened.height === el.height,
                `${mode}: fitting, design size, wording and dimensions survive reopen`);
            const reusable = editor.actions.coverElementsForTemplate(elements)[0];
            check(reusable.text === 'Title' && reusable.fitMode === mode,
                `${mode}: reusable template restores the placeholder without losing fitting`);
            editor.state.elements = [reopened];
            editor.state.selectedId = reopened.id;
            editor.state.selectedIds = [reopened.id];
            editor.actions.updateCoverElementField('color', '#888888');
            check(reopened.displayId.endsWith(`-fit-${mode}`), `${mode}: recoloring preserves encoded fitting`);
        }
        for (const name of ['Title-fit-line-fit-shrink', 'Title-fit-width']) {
            let message = '';
            try { editor.actions.extractOverlayElements(fixture(name)); } catch (error) { message = error.message; }
            check(/Conflicting|Unknown/.test(message), `${name}: invalid instructions are diagnosed`);
        }
        let missing = '';
        try { editor.actions.extractOverlayElements(fixture('Title-fit-line', false)); } catch (error) { missing = error.message; }
        check(missing.includes('matching container'), 'Missing text container is diagnosed');
        const encoded = fixture('Title-accent-dark-fit-line_x0A_');
        encoded.documentElement.setAttribute('fill', 'url(#Title-accent-dark-fit-line_x0A_)');
        const normalized = editor.actions.extractOverlayElements(encoded)[0];
        check(normalized.fitMode === 'line' && normalized.field === 'title',
            'Illustrator encoded newline does not break text fitting or field recognition');
        check(encoded.documentElement.getAttribute('fill') === 'url(#Title-accent-dark-fit-line)',
            'SVG references follow names normalized for encoded whitespace');
        const rootOverlay = fixture('Title-fit-line');
        const outer = rootOverlay.documentElement;
        const group = outer.querySelector('#hoakit-overlays');
        outer.setAttribute('id', 'hoakit-overlays');
        while (group.firstChild) outer.appendChild(group.firstChild);
        group.remove();
        const defs = rootOverlay.createElementNS('http://www.w3.org/2000/svg', 'defs');
        defs.setAttribute('id', 'retained-definitions');
        outer.prepend(defs);
        const rootElements = editor.actions.extractOverlayElements(rootOverlay);
        check(outer.getAttribute('id') !== 'hoakit-overlays' &&
            outer.querySelector('g#hoakit-overlays') && outer.querySelector('#retained-definitions') === defs,
            'Illustrator root-layer export becomes a nested overlay while retaining definitions');
        const merged = await editor.actions.buildMergedSvg({ svgDoc: rootOverlay, width: 300, height: 100 }, rootElements, true);
        const mergedDoc = parse(merged);
        check(!!merged && !mergedDoc.querySelector('parsererror') &&
            mergedDoc.documentElement.localName === 'svg' && mergedDoc.querySelector('#hoakit-overlays text') &&
            mergedDoc.querySelector('#retained-definitions'),
            'Root-layer artwork merges into a complete saved SVG with fitted text and definitions');
        for (const mode of ['line', 'grow']) {
            for (const wording of ['Redwood Acres', 'Redwood Acres Homeowners Association', 'gy lowercase']) {
                const el = editor.actions.extractOverlayElements(fixture(`Title-fit-${mode}`))[0];
                el.text = wording;
                el.leading = 100;
                const rendered = parse('<svg xmlns="http://www.w3.org/2000/svg">' +
                    editor.actions.buildOverlaySvgString([el]) + '</svg>').querySelector('text');
                const size = Number(rendered.getAttribute('font-size'));
                const ctx = document.createElement('canvas').getContext('2d');
                ctx.font = `normal normal 1000px ${rendered.getAttribute('font-family')}`;
                const ascent = ctx.measureText('H').actualBoundingBoxAscent * size / 1000;
                check(Math.abs(Number(rendered.querySelector('tspan').getAttribute('y')) - ascent - el.y) < .001,
                    `${mode}: capital-reference top stays fixed for ${wording}, regardless of leading`);
            }
        }
        const fixed = editor.actions.extractOverlayElements(fixture('Title-fit-line'))[0];
        const authoredFixed = editor.actions.extractOverlayElements(fixture('Title-fit-line-baseline-fixed'))[0];
        check(authoredFixed.baselineFixed && Math.abs(authoredFixed.y + authoredFixed.baselineOffset - 28) < .001,
            'Author suffix preserves the baseline positioned in the original artwork');
        fixed.text = 'Redwood Acres Homeowners Association';
        editor.state.elements = [fixed];
        editor.state.selectedId = fixed.id;
        editor.state.selectedIds = [fixed.id];
        const render = () => parse('<svg xmlns="http://www.w3.org/2000/svg">' +
            editor.actions.buildOverlaySvgString(editor.state.elements) + '</svg>');
        const before = Number(render().querySelector('text').getAttribute('data-first-baseline'));
        editor.actions.updateCoverElementField('baselineFixed', true);
        let offset = fixed.baselineOffset;
        check(Math.abs(Number(render().querySelector('tspan').getAttribute('y')) - before) < .001,
            'Checking fixed baseline preserves the current line position');
        for (const wording of ['Redwood Acres', 'gy', 'A very long homeowners association name']) {
            editor.actions.updateCoverElementField('text', wording);
            const node = render().querySelector('text');
            check(Math.abs(Number(node.querySelector('tspan').getAttribute('y')) - before) < .001,
                'Text changes resize around a fixed baseline');
            const ctx = document.createElement('canvas').getContext('2d');
            const size = Number(node.getAttribute('font-size'));
            ctx.font = `normal normal ${size}px ${node.getAttribute('font-family')}`;
            const metrics = ctx.measureText(wording);
            check(metrics.actualBoundingBoxDescent <= fixed.height - offset + .001, 'Fixed-baseline descenders fit below the line');
        }
        const reloaded = editor.actions.extractOverlayElements(render())[0];
        check(reloaded.baselineFixed && reloaded.baselineOffset === offset &&
            reloaded.displayId.includes('-baseline-fixed'), 'Baseline choice and offset survive SVG reopen');
        editor.actions.updateCoverElementField('fitMode', 'grow');
        editor.actions.updateCoverElementField('text', 'Hi');
        const grown = render().querySelector('text');
        check(Number(grown.getAttribute('font-size')) > fixed.font.size,
            'Fixed-baseline grow mode enlarges short text above the text box');
        editor.actions.updateCoverElementField('baselineFixed', false);
        editor.actions.updateCoverElementField('text', 'A longer association name');
        const newBaseline = Number(render().querySelector('text').getAttribute('data-first-baseline'));
        editor.actions.updateCoverElementField('baselineFixed', true);
        check(Math.abs(fixed.y + fixed.baselineOffset - newBaseline) < .001,
            'Rechecking captures the new current baseline');
        offset = fixed.baselineOffset;
        const template = editor.actions.coverElementsForTemplate([fixed])[0];
        check(template.baselineFixed && template.baselineOffset === offset, 'Reusable template preserves baseline settings');
        editor.actions.updateCoverElementField('color', '#888888');
        check(fixed.displayId.includes('-baseline-fixed'), 'Recoloring preserves fixed baseline suffix');
        editor.actions.updateCoverElementField('y', 20);
        check(Math.abs(Number(render().querySelector('tspan').getAttribute('y')) - offset - 20) < .001,
            'Moving the text box moves the baseline with it');
        editor.actions.updateCoverElementField('fitMode', 'wrap');
        check(!fixed.baselineFixed && !fixed.displayId.includes('-baseline-fixed'),
            'Wrapped fitting clears the single-line baseline instruction');
        editor.actions.undoCoverChange();
        check(editor.state.elements[0].baselineFixed, 'Undo restores fixed baseline');
        editor.actions.redoCoverChange();
        check(!editor.state.elements[0].baselineFixed, 'Redo restores wrapped fitting');
        controls.innerHTML = '<input id="coverInputBaselineFixed" type="checkbox" ' +
            'onchange="HOACoverEditor.forElement(this).actions.updateCoverElementField(\'baselineFixed\', this.checked)">' +
            '<select id="coverInputFitMode"><option value="wrap">wrap</option><option value="line">line</option></select>' +
            '<small id="coverFitStatus"></small><div id="coverElementTree"></div>';
        document.body.appendChild(controls);
        editor.bind(controls);
        editor.actions.syncCoverElementControls();
        const checkbox = controls.querySelector('input');
        check(checkbox.disabled, 'Checkbox is disabled for wrapped text');
        editor.actions.updateCoverElementField('fitMode', 'line');
        check(!checkbox.disabled && !checkbox.checked, 'Checkbox enables for single-line text');
        checkbox.checked = true;
        checkbox.dispatchEvent(new Event('change', { bubbles: true }));
        check(editor.state.elements[0].baselineFixed && checkbox.checked,
            'Checkbox change handler captures a fixed baseline in the owning editor');
        editor.state.elements[0].locked = true;
        editor.actions.syncCoverElementControls();
        check(checkbox.disabled, 'Locked text disables baseline checkbox');
        editor.state.elements[0].locked = false;
        editor.actions.updateCoverElementField('baselineFixed', false);
        editor.actions.updateCoverElementField('text', '');
        editor.state.elements[0].align = 'center';
        editor.actions.updateCoverElementField('baselineFixed', true);
        check(Number.isFinite(editor.state.elements[0].baselineOffset),
            'An empty centered text field can capture a baseline without visible spans');
        const custom = editor.state.elements[0];
        custom.id = 'fixed-label';
        custom.displayId = 'Fixed-label-fit-line-baseline-fixed';
        custom.field = 'fixed-label';
        custom.originalText = 'Original label';
        editor.state.selectedId = custom.id;
        editor.state.selectedIds = [custom.id];
        editor.actions.updateCoverElementField('text', 'Override label');
        editor.actions.updateCoverElementField('text', '');
        const cleared = editor.actions.extractOverlayElements(render())[0];
        check(!cleared.textOverride && cleared.originalText === 'Original label',
            'Cleared override and original wording survive SVG export/reopen');
        editor.state.elements = [cleared];
        await editor.actions.applyCoverTextFromDialog();
        check(cleared.text === 'Original label', 'Reloading cleared unlinked text restores original wording');
        const legacy = fixture('Title-fit-line');
        const legacyText = legacy.querySelector('text');
        legacyText.setAttribute('data-text', '');
        legacyText.setAttribute('data-text-override', '1');
        const legacyElement = editor.actions.extractOverlayElements(legacy)[0];
        check(!legacyElement.textOverride, 'Importer releases an empty override saved by older versions');
        const sheet = parse('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612 792">' +
            '<g id="hoakit-overlays">' + Array.from({ length: 10 }, (_, index) => {
                const suffix = index ? String(index) : '';
                const x = 20 + (index % 2) * 260;
                const y = 20 + Math.floor(index / 2) * 144;
                return ['Title', 'Subtitle', 'Author', 'Position'].map((field, row) => {
                    const name = `${field}-accent-dark-fit-line`;
                    return `<rect id="${field}-container${suffix}" data-name="${field}-container" x="${x}" y="${y + row * 24}" width="200" height="22"/>` +
                        `<g id="${name}${suffix}" data-name="${name}"><text x="${x}" y="${y + row * 24 + 16}" font-size="16">${field}</text></g>`;
                }).join('');
            }).join('') + '</g></svg>');
        const sheetElements = editor.actions.extractOverlayElements(sheet);
        check(sheetElements.length === 40, 'Ten-card sheet imports all forty text fields');
        for (const field of ['title', 'subtitle', 'author', 'position']) {
            const copies = sheetElements.filter(el => el.field === field);
            check(copies.length === 10 && new Set(copies.map(el => `${el.x},${el.y}`)).size === 10,
                `${field}: every copy has its own matching container position`);
            copies.forEach(el => { el.text = `${field} customized`; });
        }
        const sheetMerged = await editor.actions.buildMergedSvg({ svgDoc: sheet, width: 612, height: 792 }, sheetElements, true);
        const sheetDoc = parse(sheetMerged);
        const sheetIds = Array.from(sheetDoc.querySelectorAll('[id]')).map(node => node.id);
        check(new Set(sheetIds).size === sheetIds.length, 'Merged repeated artwork has unique SVG IDs');
        const reopenedSheet = editor.actions.extractOverlayElements(sheetDoc);
        check(reopenedSheet.length === 40 && reopenedSheet.every(el => el.text.endsWith(' customized')),
            'All forty repeated fields retain wording and positions through merge/reopen');
        return `${checks} browser text-fitting checks passed.`;
    } finally {
        editor.dispose();
        controls.remove();
    }
}

// Run in a signed-in application page with Publication Properties open; no files are saved.
async function runCoverEditorInstanceTests() {
    const source = publicationCoverEditor.element('modal_coverBuilder');
    if (!source) throw new Error('Open Publication Properties before running the editor instance checks.');
    const original = JSON.stringify(publicationCoverEditor.state.elements);
    const fixture = document.createElement('div');
    fixture.style.cssText = 'position:fixed;inset:0;z-index:99999;background:white;overflow:auto;display:flex;gap:12px;';
    const editors = [];
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    try {
        document.body.append(fixture);
        for (const [index, color] of ['#336699', '#996633'].entries()) {
            const root = document.createElement('section');
            root.style.cssText = 'width:48%;min-width:400px;';
            root.append(source.cloneNode(true));
            // Dialogs opened before the case buttons existed lack them; add the same controls to the test copy.
            if (!root.querySelector('#coverTextCase')) {
                const caseGroup = document.createElement('div');
                caseGroup.id = 'coverTextCase';
                caseGroup.innerHTML = ['capital', 'upper'].map(textCase =>
                    `<button type="button" data-text-case="${textCase}" aria-pressed="false"></button>`).join('');
                root.appendChild(caseGroup);
            }
            fixture.append(root);
            const editor = new HOACoverEditor();
            editor.actions = HOACreateCoverEditorActions(editor);
            editor.bind(root);
            editors.push(editor);
            editor.state.background = {
                width: 600, height: 800,
                dataUrl: 'data:image/svg+xml;utf8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="800"><rect width="600" height="800" fill="white"/></svg>')
            };
            editor.state.elements = [{
                id: 'same-shape', type: 'shape', shape: 'rect', x: 30 + index * 100, y: 50,
                width: 100, height: 150, fill: color, color, visible: true, z: 1
            }];
            editor.state.selectedIds = ['same-shape'];
            editor.state.selectedId = 'same-shape';
            editor.actions.renderCoverElementList();
            editor.actions.renderCoverOverlay(editor.state.background);
            editor.actions.attachCoverUndoListeners();
        }
        const [front, back] = editors;
        check(front.element('coverBuilderOverlaySvg') !== back.element('coverBuilderOverlaySvg'), 'SVG roots must be independent');
        check(front.element('coverInputX') !== back.element('coverInputX'), 'Duplicate IDs must remain scoped');
        check(front.element('coverBuilderOverlaySvg').innerHTML.includes('#336699'), 'Front artwork must render');
        check(back.element('coverBuilderOverlaySvg').innerHTML.includes('#996633'), 'Back artwork must render');
        const backBefore = JSON.stringify(back.state.elements);
        const input = front.element('coverInputX');
        input.value = '45';
        input.dispatchEvent(new Event('change', { bubbles: true }));
        check(front.state.elements[0].x === 45, 'Front input must edit front');
        check(JSON.stringify(back.state.elements) === backBefore, 'Front input must not edit back');
        const backInput = back.element('coverInputX');
        backInput.value = '160';
        backInput.dispatchEvent(new Event('change', { bubbles: true }));
        check(back.state.elements[0].x === 160, 'Back input must edit back');
        check(front.state.elements[0].x === 45, 'Back input must not edit front');
        front.element('coverBuilderPreview').dispatchEvent(new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, bubbles: true
        }));
        check(front.state.elements[0].x === 30, 'Front keyboard undo must use front history');
        check(back.state.elements[0].x === 160, 'Front keyboard undo must not change back');
        front.element('coverBuilderPreview').dispatchEvent(new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, shiftKey: true, bubbles: true
        }));
        check(front.state.elements[0].x === 45, 'Front redo must restore front edit');
        // Safari leaves focus on the page body after clicking rows or buttons; Cmd-Z there would reopen a closed tab.
        document.activeElement?.blur?.();
        front.element('coverElementTree').querySelector('.cover-tree-row')
            .dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, cancelable: true }));
        await new Promise(resolve => setTimeout(resolve, 0));
        check(document.activeElement === front.element('modal_coverBuilder'),
            'Clicking in the Cover Builder keeps keyboard focus inside it');
        const clickUndo = new KeyboardEvent('keydown', { key: 'z', metaKey: true, ctrlKey: true, bubbles: true, cancelable: true });
        document.activeElement.dispatchEvent(clickUndo);
        check(clickUndo.defaultPrevented && front.state.elements[0].x === 30,
            'Cmd-Z after a click undoes in the Cover Builder instead of reaching the browser');
        document.activeElement.dispatchEvent(new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, shiftKey: true, bubbles: true, cancelable: true
        }));
        check(front.state.elements[0].x === 45, 'Shift-Cmd-Z after a click redoes in the Cover Builder');
        const xInput = front.element('coverInputX');
        xInput.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, cancelable: true }));
        xInput.focus();
        await new Promise(resolve => setTimeout(resolve, 0));
        check(document.activeElement === xInput, 'Clicking a field leaves focus in the field for typing');
        const opacitySlider = front.element('coverInputOpacity');
        opacitySlider.dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, cancelable: true }));
        await new Promise(resolve => setTimeout(resolve, 0));
        check(document.activeElement === front.element('modal_coverBuilder'),
            'Using a slider leaves keyboard focus in the Cover Builder');
        const sliderUndo = new KeyboardEvent('keydown', { key: 'z', metaKey: true, ctrlKey: true, bubbles: true, cancelable: true });
        opacitySlider.dispatchEvent(sliderUndo);
        check(sliderUndo.defaultPrevented && front.state.elements[0].x === 30,
            'Cmd-Z from a focused slider undoes in the Cover Builder');
        opacitySlider.dispatchEvent(new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, shiftKey: true, bubbles: true, cancelable: true
        }));
        check(front.state.elements[0].x === 45, 'Shift-Cmd-Z from a slider redoes');
        const familySelect = front.element('coverInputFontFamily');
        familySelect.focus();
        familySelect.dispatchEvent(new Event('change', { bubbles: true }));
        await new Promise(resolve => setTimeout(resolve, 0));
        check(document.activeElement === front.element('modal_coverBuilder'),
            'Choosing from a dropdown returns keyboard focus to the Cover Builder');
        const heightInput = front.element('coverInputH');
        heightInput.focus();
        const heightBefore = front.state.elements[0].height;
        heightInput.value = String(heightBefore + 20);
        heightInput.dispatchEvent(new Event('input', { bubbles: true }));
        const typingUndo = new KeyboardEvent('keydown', { key: 'z', metaKey: true, ctrlKey: true, bubbles: true, cancelable: true });
        heightInput.dispatchEvent(typingUndo);
        check(typingUndo.defaultPrevented && Number(heightInput.value) === heightBefore,
            'Cmd-Z while typing restores the field without reaching browser undo');
        heightInput.value = String(heightBefore + 20);
        heightInput.dispatchEvent(new Event('change', { bubbles: true }));
        await new Promise(resolve => setTimeout(resolve, 0));
        check(front.state.elements[0].height === heightBefore + 20, 'Applying a field changes the design');
        const appliedUndo = new KeyboardEvent('keydown', { key: 'z', metaKey: true, ctrlKey: true, bubbles: true, cancelable: true });
        heightInput.dispatchEvent(appliedUndo);
        check(appliedUndo.defaultPrevented && front.state.elements[0].height === heightBefore &&
            Number(heightInput.value) === heightBefore,
            'Cmd-Z in a field after its change undoes the design instead of reaching Safari');
        heightInput.dispatchEvent(new KeyboardEvent('keydown', {
            key: 'z', metaKey: true, ctrlKey: true, shiftKey: true, bubbles: true, cancelable: true
        }));
        check(front.state.elements[0].height === heightBefore + 20, 'Shift-Cmd-Z in a field redoes the design');
        heightInput.blur();
        back.root.querySelector('[aria-label="Zoom in"]').click();
        check(back.element('coverPreviewZoomLabel').textContent === '110%', 'Back zoom button must use back state');
        check(front.element('coverPreviewZoomLabel').textContent === '100%', 'Back zoom must not change front');
        const overlayDoc = new DOMParser().parseFromString(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 800">' +
            '<defs><style>.artwork { fill: #005d9c; }</style></defs>' +
            '<rect id="outside" width="600" height="800" fill="white"/>' +
            '<g id="hoakit-overlays"><g id="Lettering" transform="translate(40 60)">' +
            '<g id="nested" transform="scale(2)"><path class="artwork" id="letter" d="M0 0L10 10L0 10Z"/>' +
            '<rect class="artwork" x="20" y="0" width="10" height="10"/></g>' +
            '</g><rect id="block-background" x="300" y="300" width="100" height="100" fill="#008000"/></g></svg>',
            'image/svg+xml'
        );
        front.state.elements = front.actions.extractOverlayElements(overlayDoc, 'overlay-scope-test');
        const importedCount = front.state.elements.length;
        front.state.selectedIds = [];
        front.actions.renderCoverElementList();
        const listedIds = Array.from(front.element('coverElementTree').querySelectorAll('.cover-tree-row'))
            .map(row => row.getAttribute('data-id')).sort();
        check(JSON.stringify(listedIds) === JSON.stringify(['block-background', 'lettering']),
            'Only immediate children of hoakit-overlays appear in the elements list');
        check(front.state.elements.length === importedCount && importedCount === 2,
            'Nested artwork is preserved within its group rather than flattened');
        const lettering = front.state.elements.find(el => el.id === 'lettering');
        check(lettering.x === 40 && lettering.y === 60 && lettering.width === 60 && lettering.height === 20,
            'Imported group bounds include nested transforms');
        const preservedGroup = new DOMParser().parseFromString(lettering.groupSvg, 'image/svg+xml');
        check(preservedGroup.querySelector('#letter').style.fill === 'rgb(0, 93, 156)' &&
            lettering.groupSvg.includes('scale(2)'),
            'Original class colors and nested transforms are preserved');
        const groupPreview = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        front.root.append(groupPreview);
        groupPreview.innerHTML = front.actions.renderCoverElementSvg(lettering);
        const initialBounds = groupPreview.querySelector('#Lettering').getBBox();
        check(initialBounds.x === 40 && initialBounds.y === 60 && initialBounds.width === 60 && initialBounds.height === 20,
            'Preview geometry matches the imported artwork');
        const rasterize = async svgText => {
            const image = new Image();
            image.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svgText);
            await image.decode();
            const canvas = document.createElement('canvas');
            canvas.width = 600;
            canvas.height = 800;
            const context = canvas.getContext('2d');
            context.drawImage(image, 0, 0, 600, 800);
            return context.getImageData(0, 0, 600, 800).data;
        };
        const initialMerged = await front.actions.buildMergedSvg(
            { width: 600, height: 800, svgDoc: overlayDoc }, front.state.elements);
        const originalPixels = await rasterize(new XMLSerializer().serializeToString(overlayDoc));
        const exportedPixels = await rasterize(initialMerged);
        check(originalPixels.every((value, index) => value === exportedPixels[index]),
            'Exported grouped artwork is pixel-identical to the original SVG');
        lettering.x += 15;
        lettering.width *= 2;
        groupPreview.innerHTML = front.actions.renderCoverElementSvg(lettering);
        const editedBounds = groupPreview.querySelector('#Lettering').getBBox();
        check(editedBounds.x === 55 && editedBounds.width === 120 && editedBounds.height === 20,
            'Moving and resizing a group preserves its internal layout');
        const merged = await front.actions.buildMergedSvg({ width: 600, height: 800, svgDoc: overlayDoc }, front.state.elements);
        check(!!merged, 'Grouped artwork exports successfully');
        const mergedDoc = new DOMParser().parseFromString(merged, 'image/svg+xml');
        const reimported = front.actions.extractOverlayElements(mergedDoc, 'group-round-trip');
        const savedLettering = reimported.find(el => el.id === 'lettering');
        check(reimported.length === 2 && savedLettering?.x === 55 && savedLettering?.width === 120,
            'SVG export and reimport preserve group geometry and immediate-child scope');
        lettering.visible = false;
        groupPreview.innerHTML = front.actions.buildOverlaySvgString(front.state.elements);
        check(groupPreview.querySelector('#Lettering')?.getAttribute('opacity') === '0',
            'Group visibility survives SVG serialization');
        const groupedCssDoc = new DOMParser().parseFromString(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><style>.st0 { stroke-width: 2px; }' +
            ' .st0, .st1 { fill: none; } .st0, .st1 { stroke: #b3b3b3; }</style><g id="hoakit-overlays"><g id="Guides">' +
            '<rect class="st0" width="50" height="50"/><rect class="st1" style="fill:#0000ff" x="60" width="10" height="10"/>' +
            '</g></g></svg>', 'image/svg+xml');
        const guides = front.actions.extractOverlayElements(groupedCssDoc, 'grouped-css')[0];
        const guideShapes = new DOMParser().parseFromString(guides.groupSvg, 'image/svg+xml').querySelectorAll('rect');
        check(guideShapes[0].style.fill === 'none' && guideShapes[0].style.stroke === 'rgb(179, 179, 179)' &&
            guideShapes[0].style.strokeWidth === '2px',
            "Illustrator's grouped CSS rules reach every class in imported artwork");
        check(guideShapes[1].style.fill === 'rgb(0, 0, 255)', 'An inline style still overrides its class rules');
        const subtitleInput = document.getElementById('modal_yamlSubtitle');
        const originalSubtitle = subtitleInput.value;
        const groupedText = '<g xmlns="http://www.w3.org/2000/svg"><text transform="translate(20 30)">' +
            '<tspan x="0" y="0">Subtitle</tspan></text></g>';
        const textGroup = {
            id: 'grouped-text', type: 'group', groupSvg: groupedText,
            x: 0, y: 0, width: 100, height: 100,
            groupBounds: { x: 0, y: 0, width: 100, height: 100 }
        };
        front.state.elements = [textGroup];
        try {
            subtitleInput.value = 'First profile subtitle';
            await front.actions.applyCoverTextFromDialog();
            let resolved = new DOMParser().parseFromString(textGroup.resolvedGroupSvg, 'image/svg+xml');
            check(resolved.querySelector('text').textContent === 'First profile subtitle',
                'Grouped subtitle placeholders are substituted');
            check(resolved.querySelector('text').getAttribute('transform') === 'translate(20 30)',
                'Grouped text substitution preserves transforms');
            subtitleInput.value = 'Second profile subtitle';
            await front.actions.applyCoverTextFromDialog();
            resolved = new DOMParser().parseFromString(textGroup.resolvedGroupSvg, 'image/svg+xml');
            check(resolved.querySelector('text').textContent === 'Second profile subtitle' &&
                textGroup.groupSvg === groupedText,
                'Repeated substitution uses the original placeholder without changing the source artwork');
            const groupedDocument = front.actions.buildOverlaySvgString([textGroup]);
            check(new DOMParser().parseFromString(groupedDocument, 'image/svg+xml').querySelector('text').textContent ===
                'Second profile subtitle', 'Document output uses populated grouped text');
            const savedGroupDoc = new DOMParser().parseFromString(
                `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 800">${groupedDocument}</svg>`, 'image/svg+xml');
            const savedGroup = front.actions.extractOverlayElements(savedGroupDoc, 'grouped-document-reload')[0];
            const templateGroup = front.actions.coverElementsForTemplate([savedGroup])[0];
            check(new DOMParser().parseFromString(templateGroup.groupSvg, 'image/svg+xml').querySelector('text').textContent ===
                'Subtitle', 'Template output restores grouped placeholders after a document save and reload');
            front.state.elements = [templateGroup];
            subtitleInput.value = 'Another association';
            await front.actions.applyCoverTextFromDialog();
            check(new DOMParser().parseFromString(templateGroup.resolvedGroupSvg, 'image/svg+xml').querySelector('text').textContent ===
                'Another association', 'Restored grouped placeholders follow the next publication');
            const illustratorDoc = new DOMParser().parseFromString(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2"><defs><style>' +
                '.st0 { fill: none; } .st3 { fill: #fff; font-family: OpenSans-Bold, \'Open Sans\'; ' +
                'font-size: 16px; font-weight: 700; }</style></defs><g id="hoakit-overlays">' +
                '<g id="Panel"><rect x="0" y="561.3" width="288" height="230.7" fill="#44813d"/></g>' +
                '<rect id="Subtitle-2-container" class="st0" x="382.1" y="632" width="173.6" height="147.7"/>' +
                '<text id="Subtitle-2" class="st3" transform="translate(437.6 644.2)"><tspan x="0" y="0">Subtitle</tspan></text>' +
                '<rect id="Subtitle-1-container" class="st0" x="58.1" y="632" width="173.6" height="147.7"/>' +
                '<text id="Subtitle-1" class="st3" transform="translate(113.6 644.2)"><tspan x="0" y="0">Subtitle</tspan></text>' +
                '</g></svg>', 'image/svg+xml');
            const imported = front.actions.extractOverlayElements(illustratorDoc, 'container-text-test');
            check(JSON.stringify(imported.map(el => el.displayId)) === '["Subtitle-1","Subtitle-2","Panel"]',
                'Containers are not listed, and elements list topmost first');
            front.templateSource = 'shared';
            front.state.elements = imported;
            front.actions.renderCoverElementList();
            check(imported.find(el => el.id === 'panel').z < Math.min(...imported.filter(el => el.type === 'text').map(el => el.z)),
                'Re-rendering the list keeps global-template text above the panel it sits on');
            const fields = imported.filter(el => el.type === 'text');
            const wrappedDoc = new DOMParser().parseFromString(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 466.1909 64.8509"><defs><style>' +
                '.letterhead { fill:#007550; font-family:CormorantSC-Medium, "Cormorant SC"; font-size:8px; font-weight:500; }' +
                '</style></defs><g id="hoakit-overlays">' +
                '<rect id="Subtitle-container" x="42.9138" y="46.8423" width="423.277" height="17.2484" fill="none"/>' +
                '<g id="Subtitle-accent_x200B_-dark" transform="translate(2 3)" opacity=".5">' +
                '<text class="letterhead" transform="translate(40.9142 47.6018)" opacity=".8"><tspan x="0" y="0">Subtitle</tspan></text></g>' +
                '<rect id="Decoration-container" width="100" height="50" fill="none"/>' +
                '<g id="Decoration"><rect width="100" height="50"/><text>Fixed lettering</text></g>' +
                '<rect id="Clipped-container" width="100" height="50" fill="none"/>' +
                '<g id="Clipped"><text clip-path="url(#clip)">Fixed lettering</text></g>' +
                '<rect id="Named-container" width="100" height="50" fill="none"/>' +
                '<g id="Named"><text id="Separate-text">Fixed lettering</text></g>' +
                '<g id="Without-container"><text>Fixed lettering</text></g>' +
                '</g></svg>', 'image/svg+xml');
            const wrappedElements = front.actions.extractOverlayElements(wrappedDoc, 'letterhead-text-wrapper');
            const wrappedSubtitle = wrappedElements.find(el => el.id === 'subtitle-accent-dark');
            check(wrappedSubtitle?.type === 'text' && wrappedSubtitle.field === 'subtitle' &&
                Math.abs(wrappedSubtitle.width - 423.277) < .001 && Math.abs(wrappedSubtitle.container.height - 17.2484) < .001,
                'A single-text Illustrator wrapper uses its named container instead of the placeholder bounds');
            check(wrappedSubtitle.font.size === 8 && String(wrappedSubtitle.font.weight) === '500' &&
                wrappedSubtitle.font.family === 'Cormorant SC' && Math.abs(wrappedSubtitle.opacity - .4) < .001 &&
                Math.abs(wrappedSubtitle.y + wrappedSubtitle.font.size - 50.6018) < .001,
                'Wrapper import retains CSS typography, combined opacity, and parent/child transforms');
            check(wrappedElements.filter(el => el.id !== wrappedSubtitle.id).every(el => el.type === 'group'),
                'Mixed artwork, clipped or separately named text, and groups without containers remain intact');
            front.state.elements = [wrappedSubtitle];
            subtitleInput.value = 'Community Management Services; 505 Sixth Street; Springfield, California 94051';
            await front.actions.applyCoverTextFromDialog();
            check(wrappedSubtitle.text === subtitleInput.value, 'Promoted text follows Publication Properties');
            wrappedSubtitle.width = 160;
            wrappedSubtitle.height = 40;
            wrappedSubtitle.autoFit = false;
            const wrappedSaved = front.actions.buildOverlaySvgString([wrappedSubtitle]);
            const wrappedSavedDoc = new DOMParser().parseFromString(
                `<svg xmlns="http://www.w3.org/2000/svg">${wrappedSaved}</svg>`, 'image/svg+xml');
            check(new Set([...wrappedSavedDoc.querySelectorAll('tspan')].map(span => span.getAttribute('y'))).size > 1 &&
                Number(wrappedSavedDoc.querySelector('text').getAttribute('font-size')) === 8,
                'A promoted text area wraps at its edited width without scaling its designed type');
            const reopenedSubtitle = front.actions.extractOverlayElements(wrappedSavedDoc, 'letterhead-round-trip')[0];
            check(reopenedSubtitle.type === 'text' && reopenedSubtitle.width === 160 && reopenedSubtitle.height === 40 &&
                Math.abs(reopenedSubtitle.container.width - 423.277) < .001 && reopenedSubtitle.text === wrappedSubtitle.text,
                'Text dimensions, reference container, and substituted text survive save and reopen');
            front.state.elements = imported;
            const leadingDoc = new DOMParser().parseFromString(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2"><g id="hoakit-overlays">' +
                '<rect id="Title-container" x="50" y="50" width="200" height="100" fill="none"/>' +
                '<text id="Title" font-size="16" transform="translate(150 66)"><tspan x="-30" y="0">Title</tspan>' +
                '<tspan x="-30" y="22.5">Title</tspan></text></g></svg>', 'image/svg+xml');
            const ledTitle = front.actions.extractOverlayElements(leadingDoc, 'illustrator-leading')[0];
            check(ledTitle.leading === 22.5, 'Leading is read from a multi-line Illustrator placeholder');
            check(fields.every(el => el.leading === null), 'A one-line placeholder keeps automatic leading');
            const stackingDoc = new DOMParser().parseFromString(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 850"><style>' +
                '.operations { font-family: Arial; font-size: 21px; letter-spacing: .094em; fill: #fff; }' +
                '</style><g id="hoakit-overlays">' +
                '<rect id="Base_1" x="0" y="670" width="600" height="180" fill="#54813d" data-z="5"/>' +
                '<text id="HOA-operations" class="operations" transform="translate(300 805)" text-anchor="middle">' +
                '<tspan x="0" y="0">HOMEOWNERS ASSOCIATION OPERATIONS</tspan></text>' +
                '<rect id="Rule" x="50" y="830" width="500" height="4" fill="#fff" data-z="1"/>' +
                '</g></svg>', 'image/svg+xml');
            const stacked = front.actions.extractOverlayElements(stackingDoc, 'mixed-layer-metadata');
            const operations = stacked.find(el => el.id === 'hoa-operations');
            check(JSON.stringify([...stacked].sort((a, b) => a.z - b.z).map(el => el.displayId)) ===
                '["Base_1","HOA-operations","Rule"]', 'SVG drawing order overrides stale or partial data-z metadata');
            check(operations.align === 'center' && Math.abs(operations.x + operations.width / 2 - 300) < .01 &&
                Math.abs(operations.y + operations.font.size - 805) < .01 &&
                Math.abs(operations.letterSpacing - 1.974) < .001,
                'Centered point text retains its SVG anchor, first baseline, and Illustrator tracking');
            const trackedSaved = front.actions.buildOverlaySvgString(stacked);
            const trackedDoc = new DOMParser().parseFromString(
                `<svg xmlns="http://www.w3.org/2000/svg">${trackedSaved}</svg>`, 'image/svg+xml');
            const trackedText = trackedDoc.querySelector('#HOA-operations');
            check(trackedText.querySelectorAll('tspan').length ===
                operations.text.replace(/\s/g, '').length &&
                [...trackedText.querySelectorAll('tspan')].every(span => span.getAttribute('y') === '805'),
                'Tracked lettering remains a single line at its original baseline in preview and export');
            const trackedRestored = front.actions.extractOverlayElements(trackedDoc, 'tracked-text-round-trip')
                .find(el => el.id === 'hoa-operations');
            check(trackedRestored.align === operations.align && trackedRestored.text === operations.text &&
                ['x', 'y', 'width', 'height', 'letterSpacing'].every(key =>
                    Math.abs(trackedRestored[key] - operations[key]) < .001),
                'Tracked text alignment, position, dimensions, and spacing survive save and reopen');
            const pointDoc = stackingDoc.cloneNode(true);
            const pointNode = pointDoc.querySelector('#HOA-operations');
            pointNode.removeAttribute('text-anchor');
            pointNode.setAttribute('transform', 'translate(58.27 805)');
            const point = front.actions.extractOverlayElements(pointDoc, 'unanchored-point-text')
                .find(el => el.id === 'hoa-operations');
            const measureInk = markup => {
                const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                svg.style.cssText = 'position:absolute;visibility:hidden;width:600px;height:850px';
                svg.innerHTML = `<style>${pointDoc.querySelector('style').textContent}</style><g>${markup}</g>`;
                document.body.appendChild(svg);
                try {
                    const box = svg.querySelector('g').getBBox();
                    return { x: box.x, y: box.y, width: box.width, height: box.height };
                } finally {
                    svg.remove();
                }
            };
            const pointBefore = measureInk(pointNode.outerHTML);
            const pointAfter = measureInk(front.actions.buildOverlaySvgString([point]));
            check(['x', 'y', 'width', 'height'].every(key => Math.abs(pointBefore[key] - pointAfter[key]) < 2.1),
                'Unanchored tracked lettering retains its original visible position and width');
            pointNode.setAttribute('text-anchor', 'end');
            const rightPoint = front.actions.extractOverlayElements(pointDoc, 'right-point-text')
                .find(el => el.id === 'hoa-operations');
            check(rightPoint.align === 'right' && Math.abs(rightPoint.x + rightPoint.width - 58.27) < .01,
                'Right-aligned point text retains its exported anchor');
            const fittedTracked = { ...operations, width: 100, height: 30, autoFit: true };
            const fittedTrackedDoc = new DOMParser().parseFromString(
                `<svg xmlns="http://www.w3.org/2000/svg">${front.actions.buildOverlaySvgString([fittedTracked])}</svg>`,
                'image/svg+xml');
            const fittedTrackedNode = fittedTrackedDoc.querySelector('text');
            const restoredTracking = front.actions.extractOverlayElements(fittedTrackedDoc, 'fitted-tracking')[0];
            check(Number(fittedTrackedNode.getAttribute('font-size')) < operations.font.size &&
                Number(fittedTrackedNode.getAttribute('letter-spacing')) < operations.letterSpacing &&
                Math.abs(restoredTracking.letterSpacing - operations.letterSpacing) < .001,
                'Auto-fit scales tracking while preserving the designed spacing for reopen');
            const autoSaved = new DOMParser().parseFromString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2">' +
                front.actions.buildOverlaySvgString([{ ...ledTitle, leading: null, text: 'One two three four five six seven eight nine ten' }]) +
                '</svg>', 'image/svg+xml');
            const reloadedAuto = front.actions.extractOverlayElements(autoSaved, 'auto-leading-round-trip')[0];
            check(reloadedAuto.leading === null, 'Saved automatic leading reloads as automatic');
            // Spine lettering: Illustrator point text turned 90 degrees and condensed to 70%.
            const spineSvg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2"><defs><style>' +
                '.st2 { font-family: CormorantSC-SemiBold, \'Cormorant SC\'; font-size: 77.5px; font-weight: 600; } ' +
                '.st2, .st3 { fill: #005d9c; }</style></defs><g id="hoakit-overlays">' +
                '<text id="Spine_letters_L" class="st2" transform="translate(117.7 34) rotate(90) scale(.7 1)">' +
                '<tspan x="0" y="0">DIRECTOR’S BINDER</tspan></text></g></svg>';
            const spineDoc = new DOMParser().parseFromString(spineSvg, 'image/svg+xml');
            const spine = front.actions.extractOverlayElements(spineDoc, 'rotated-point-text')[0];
            check(spine.rotation === 90 && Math.abs(spine.glyphScaleX - 0.7) < 0.001 && spine.font.size === 77.5 &&
                spine.font.family === 'Cormorant SC' && spine.color === '#005d9c' && !spine.autoFit,
                'Rotated, condensed Illustrator type keeps its rotation, horizontal scale, size, typeface, and color');
            const inkBox = markup => {
                const probe = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                probe.setAttribute('viewBox', '0 0 612.5 792.2');
                probe.style.cssText = 'position:absolute; visibility:hidden; width:612.5px; height:792.2px;';
                probe.innerHTML = '<style>.st2 { font-family: \'Cormorant SC\'; font-size: 77.5px; font-weight: 600; }</style>' +
                    `<g>${markup}</g>`;
                document.body.appendChild(probe);
                const bb = probe.querySelector('g').getBBox();
                probe.remove();
                return bb;
            };
            const original = inkBox(new XMLSerializer().serializeToString(spineDoc.querySelector('text')));
            const spineSaved = front.actions.buildOverlaySvgString([spine]);
            const drawn = inkBox(spineSaved.replace(/^<g id="hoakit-overlays">|<\/g>$/g, ''));
            check(['x', 'y', 'width', 'height'].every(k => Math.abs(drawn[k] - original[k]) < 1.5) && drawn.height > drawn.width * 4,
                `Rotated text is drawn vertically where Illustrator placed it (${['x', 'y', 'width', 'height'].map(k => `${k} ${drawn[k].toFixed(1)}/${original[k].toFixed(1)}`).join(', ')})`);
            const spineText = new DOMParser().parseFromString(`<svg xmlns="http://www.w3.org/2000/svg">${spineSaved}</svg>`, 'image/svg+xml').querySelector('text');
            check(new Set(Array.from(spineText.querySelectorAll('tspan')).map(span => span.getAttribute('y'))).size === 1,
                'Rotated point text stays on one line');
            const letters = Array.from(spineText.querySelectorAll('tspan'));
            check(letters.length === 'DIRECTOR’SBINDER'.length && letters.every(span => span.textContent.length === 1) &&
                letters.every((span, i) => i === 0 || Number(span.getAttribute('x')) > Number(letters[i - 1].getAttribute('x'))),
                'Horizontally scaled text places each letter, so PDF output keeps the scaled spacing');
            const spineReloaded = front.actions.extractOverlayElements(
                new DOMParser().parseFromString(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2">${spineSaved}</svg>`, 'image/svg+xml'),
                'rotated-round-trip')[0];
            check(spineReloaded.rotation === 90 && spineReloaded.glyphScaleX === 0.7 && spineReloaded.font.size === 77.5 &&
                ['x', 'y', 'width', 'height'].every(k => Math.abs(spineReloaded[k] - spine[k]) < 0.01),
                'Saved rotated text reloads unchanged');
            const plainReloaded = front.actions.extractOverlayElements(
                new DOMParser().parseFromString(`<svg xmlns="http://www.w3.org/2000/svg">${front.actions.buildOverlaySvgString([{ ...spine, rotation: 0, glyphScaleX: 1 }])}</svg>`, 'image/svg+xml'),
                'unrotated-round-trip')[0];
            check(plainReloaded.rotation === 0 && plainReloaded.glyphScaleX === 1 &&
                !/transform=/.test(front.actions.buildOverlaySvgString([plainReloaded])),
                'Unrotated text saves without a transform');
            const turnedAreaDoc = new DOMParser().parseFromString(
                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2"><g id="hoakit-overlays">' +
                '<rect id="Spine-container" x="100" y="40" width="80" height="480" fill="none"/>' +
                '<text id="Spine" font-size="40" transform="translate(120 40) rotate(90)"><tspan x="0" y="0">Spine</tspan></text>' +
                '</g></svg>', 'image/svg+xml');
            const turnedArea = front.actions.extractOverlayElements(turnedAreaDoc, 'rotated-area-text')[0];
            check(turnedArea.rotation === 90 && turnedArea.autoFit && turnedArea.align === 'left' &&
                Math.abs(turnedArea.width - 480) < 0.01 && Math.abs(turnedArea.height - 80) < 0.01 &&
                Math.abs(turnedArea.x + 240 - 140) < 0.01 && Math.abs(turnedArea.y + 40 - 280) < 0.01 &&
                turnedArea.container && Math.abs(turnedArea.container.width - 480) < 0.01,
                'Rotated area text wraps along the length of its container');
            check(fields.every(el => el.color === '#ffffff' && el.font.size === 16 && el.font.weight === '700' &&
                el.font.family === 'Open Sans'), 'Typeface, color, size, and weight come from Illustrator CSS classes');
            const left = fields.find(el => el.displayId === 'Subtitle-1');
            check(Math.abs(left.x - 58.1) < 0.01 && Math.abs(left.width - 173.6) < 0.01 && left.align === 'center' && left.autoFit,
                'Container bounds define the text box, and centered placement is inferred');
            check(Math.abs(left.y + left.font.size - 644.2) < 0.01 && Math.abs(left.y + left.height - 779.7) < 0.01,
                'The first baseline stays where Illustrator placed it and the box ends at the container bottom');
            front.state.elements = fields;
            subtitleInput.value = 'Governing Documents and Guidance for Operating Redwood Acres';
            await front.actions.applyCoverTextFromDialog();
            check(fields.every(el => el.text === subtitleInput.value), 'Every numbered Subtitle field is substituted');
            const svgRoot = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svgRoot.innerHTML = front.actions.buildOverlaySvgString([left]);
            const leftText = svgRoot.querySelector('text');
            const lineMeasure = document.createElement('canvas').getContext('2d');
            const measuredLineWidth = (textNode, span) => {
                lineMeasure.font = `${textNode.getAttribute('font-style')} ${textNode.getAttribute('font-weight')} ${textNode.getAttribute('font-size')}px "${textNode.getAttribute('font-family')}"`;
                return lineMeasure.measureText(span.textContent).width;
            };
            const textLines = textNode => {
                const lines = new Map();
                textNode.querySelectorAll('tspan').forEach(span => {
                    const y = Number(span.getAttribute('y'));
                    if (!lines.has(y)) lines.set(y, []);
                    lines.get(y).push(span);
                });
                return Array.from(lines.values());
            };
            const lineEdges = (textNode, spans) => ({
                left: Number(spans[0].getAttribute('x')),
                right: Number(spans.at(-1).getAttribute('x')) + measuredLineWidth(textNode, spans.at(-1))
            });
            check(leftText.getAttribute('text-anchor') === 'middle' && leftText.querySelectorAll('tspan').length > 1 &&
                textLines(leftText).every(spans => {
                    const edges = lineEdges(leftText, spans);
                    return spans.every(span => span.getAttribute('text-anchor') === 'start') &&
                        Math.abs((edges.left + edges.right) / 2 - 144.9) < 0.1;
                }),
                'Long values wrap into lines centered within the container');
            left.text = Array(30).fill('Governing Documents').join(' ');
            svgRoot.innerHTML = front.actions.buildOverlaySvgString([left]);
            const fitted = svgRoot.querySelector('text');
            const fittedSize = Number(fitted.getAttribute('font-size'));
            check(fittedSize < 16 && textLines(fitted).length * fittedSize * 1.2 <= left.height &&
                fitted.getAttribute('data-font-size') === '16' && left.font.size === 16,
                'Overlong values shrink to fit while the designed size is retained');
            left.text = subtitleInput.value;
            const exported = await front.actions.buildMergedSvg({ width: 612.5, height: 792.2, svgDoc: illustratorDoc }, fields);
            const exportedDoc = new DOMParser().parseFromString(exported, 'image/svg+xml');
            check(!exportedDoc.querySelector('[id$="-container"]'), 'Containers are not drawn in exported artwork');
            const reloaded = front.actions.extractOverlayElements(exportedDoc, 'container-round-trip')
                .find(el => el.displayId === 'Subtitle-1');
            check(reloaded.x === left.x && Math.abs(reloaded.width - left.width) < 0.01 && reloaded.align === 'center' &&
                reloaded.autoFit && reloaded.font.size === 16 && reloaded.field === 'subtitle',
                'Saved SVGs reload with the same text box, alignment, fitting, size, and field');
            check(reloaded.container && reloaded.container.x === left.container.x &&
                reloaded.container.width === left.container.width,
                'Saved SVGs retain the container used for realignment');
            front.state.elements = [...fields, imported.find(el => el.id === 'panel')];
            const subtitle = () => front.state.elements.find(el => el.id === 'subtitle-1');
            front.actions.selectCoverElementById('panel');
            check(front.element('coverTextControls').style.display === 'none',
                'Text attributes are hidden when a non-text element is selected');
            front.actions.selectCoverElementById('subtitle-1');
            check(front.element('coverTextControls').style.display === 'contents' &&
                front.element('coverContainerAlign').style.display === 'flex' &&
                front.element('coverInputAlign').value === 'center',
                'Selecting container text shows text attributes, its alignment, and container buttons');
            front.actions.updateCoverElementField('width', '100');
            front.actions.alignCoverTextToContainer('center');
            check(Math.abs(subtitle().x + 50 - (58.1 + 173.6 / 2)) < 0.01, 'Center button centers a resized box on its container');
            front.actions.alignCoverTextToContainer('right');
            check(Math.abs(subtitle().x + 100 - (58.1 + 173.6)) < 0.01, 'Right button aligns the box with the container right edge');
            front.actions.alignCoverTextToContainer('left');
            check(Math.abs(subtitle().x - 58.1) < 0.01, 'Left button aligns the box with the container left edge');
            front.actions.updateCoverElementField('leading', '24');
            front.actions.updateCoverElementField('align', 'right');
            svgRoot.innerHTML = front.actions.buildOverlaySvgString([subtitle()]);
            const ledSpans = Array.from(svgRoot.querySelectorAll('tspan'));
            // Auto-fit may shrink the text; leading shrinks in proportion to the designed size.
            const ledSize = Number(svgRoot.querySelector('text').getAttribute('font-size'));
            const ledLines = textLines(svgRoot.querySelector('text'));
            check(ledLines.length > 1 && Math.abs(ledLines[1][0].getAttribute('y') - ledSpans[0].getAttribute('y') - 24 * ledSize / 16) < 0.01 &&
                svgRoot.querySelector('text').getAttribute('text-anchor') === 'end' &&
                Math.abs(lineEdges(svgRoot.querySelector('text'), ledLines[0]).right - (58.1 + 100)) < 0.1,
                'Leading sets line spacing and Align positions lines within the box');
            front.actions.updateCoverElementField('leading', '');
            const breakText = 'Governing Documents\nand Guidance for Operating Redwood Acres';
            subtitleInput.value = 'Governing Documents and Guidance for Operating Redwood Acres';
            // Wide enough that without the typed break, the first line would continue past "Documents".
            front.actions.updateCoverElementField('width', '400');
            front.actions.updateCoverElementField('text', breakText);
            await front.actions.applyCoverTextFromDialog();
            check(subtitle().text === breakText, 'A typed line break survives while the wording matches the field value');
            svgRoot.innerHTML = front.actions.buildOverlaySvgString([subtitle()]);
            check(textLines(svgRoot.querySelector('text'))[0].map(span => span.textContent).join('') === 'GoverningDocuments',
                'A typed line break ends the line where it was typed');
            const breakDoc = new DOMParser().parseFromString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2">' +
                front.actions.buildOverlaySvgString([subtitle()]) + '</svg>', 'image/svg+xml');
            check(svgRoot.querySelectorAll('tspan').length > 1 &&
                front.actions.extractOverlayElements(breakDoc, 'typed-break-round-trip')[0].text === breakText,
                'Saved covers reload typed line breaks without turning automatic wraps into hard breaks');
            subtitleInput.value = 'A New Subtitle';
            await front.actions.applyCoverTextFromDialog();
            check(subtitle().text === breakText, 'Publication field changes preserve manually overridden cover text');
            const overriddenSubtitle = front.actions.extractOverlayElements(breakDoc, 'text-override-round-trip')[0];
            check(overriddenSubtitle.textOverride === true, 'Saved SVG reloads the manual text override flag');
            const restoredTemplate = front.actions.coverElementsForTemplate([overriddenSubtitle])[0];
            check(restoredTemplate.text === 'Subtitle' && !restoredTemplate.textOverride &&
                overriddenSubtitle.text === breakText && overriddenSubtitle.textOverride,
                'Template save restores the original placeholder without changing the document override');
            const templateDoc = new DOMParser().parseFromString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2">' +
                front.actions.buildOverlaySvgString([restoredTemplate]) + '</svg>', 'image/svg+xml');
            const templateReloaded = front.actions.extractOverlayElements(templateDoc, 'template-round-trip')[0];
            const originalElements = front.state.elements;
            front.state.elements = [templateReloaded];
            subtitleInput.value = 'A different association';
            await front.actions.applyCoverTextFromDialog();
            check(templateReloaded.text === 'A different association', 'The saved template follows a new publication field');
            front.state.elements = originalElements;
            subtitleInput.value = 'A New Subtitle';
            const beforeOverrideReload = front.state.elements;
            front.state.elements = [overriddenSubtitle];
            await front.actions.applyCoverTextFromDialog();
            check(front.state.elements[0].text === breakText, 'Reloaded override survives publication metadata refresh');
            front.state.elements = beforeOverrideReload;
            subtitle().textOverride = false;
            await front.actions.applyCoverTextFromDialog();
            check(subtitle().text === 'A New Subtitle', 'Unedited linked text continues following publication fields');
            subtitleInput.value = 'the HOA board\u2019s guide to well-run meetings';
            await front.actions.applyCoverTextFromDialog();
            const caseButtons = front.element('coverTextCase');
            front.actions.setCoverTextCase('upper');
            svgRoot.innerHTML = front.actions.buildOverlaySvgString([subtitle()]);
            check(svgRoot.querySelector('text').textContent.replace(/\s+/g, ' ') === 'THE HOA BOARD\u2019S GUIDE TO WELL-RUN MEETINGS' &&
                subtitle().text === subtitleInput.value &&
                caseButtons.querySelector('[data-text-case="upper"]').getAttribute('aria-pressed') === 'true',
                'Upper Case displays capitals and leaves the typed text unchanged');
            front.actions.setCoverTextCase('capital');
            svgRoot.innerHTML = front.actions.buildOverlaySvgString([subtitle()]);
            check(svgRoot.querySelector('text').textContent.replace(/\s+/g, ' ') === 'The HOA Board\u2019s Guide To Well-Run Meetings' &&
                caseButtons.querySelector('[data-text-case="upper"]').getAttribute('aria-pressed') === 'false',
                'Capital Case capitalizes each word, keeping acronyms and apostrophes intact');
            subtitleInput.value = 'operating rules for redwood acres';
            await front.actions.applyCoverTextFromDialog();
            svgRoot.innerHTML = front.actions.buildOverlaySvgString([subtitle()]);
            check(svgRoot.querySelector('text').textContent.replace(/\s+/g, ' ') === 'Operating Rules For Redwood Acres',
                'The case setting keeps applying when the profile wording changes');
            const caseDoc = new DOMParser().parseFromString('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 612.5 792.2">' +
                front.actions.buildOverlaySvgString([subtitle()]) + '</svg>', 'image/svg+xml');
            const caseReloaded = front.actions.extractOverlayElements(caseDoc, 'case-round-trip')[0];
            check(caseReloaded.textCase === 'capital' && caseReloaded.text === 'operating rules for redwood acres',
                'Saved covers reload the case setting and the typed text');
            front.actions.undoCoverChange();
            check(subtitle().textCase === 'upper', 'Undo restores the previous case');
            front.actions.redoCoverChange();
            front.actions.setCoverTextCase('capital');
            check(subtitle().textCase === null &&
                caseButtons.querySelector('[data-text-case="capital"]').getAttribute('aria-pressed') === 'false',
                'Clicking the active case turns it off');
            check(subtitle().leading === null, 'Clearing Leading restores automatic leading');
        } finally {
            subtitleInput.value = originalSubtitle;
        }
        check(normalizeFontFamilyName('Oswald-Bold, Oswald') === 'Oswald' &&
            normalizeFontFamilyName("CormorantSC-SemiBold, 'Cormorant SC'") === 'Cormorant SC' &&
            normalizeFontFamilyName('EncodeSansSemiCondensed-Medium') === 'Encode Sans Semi Condensed' &&
            normalizeFontFamilyName('Poppins-BoldItalic') === 'Poppins' &&
            normalizeFontFamilyName("OpenSans-Bold, 'Open Sans'") === 'Open Sans' &&
            normalizeFontFamilyName('Georgia') === 'Georgia',
            'Illustrator PostScript font names map to cover font families');
        check(normalizeFontWeightValue('Black') === '900' && normalizeFontWeightValue('ExtraBold') === '800' &&
            normalizeFontWeightValue('Extra Light') === '200' && normalizeFontWeightValue('Thin') === '100' &&
            normalizeFontWeightValue('SemiBold') === '600' && normalizeFontWeightValue('Bold') === '700',
            'Named font weights map to CSS weights');
        front.actions.populateFontFamilyOptions([]);
        const fontOptions = Array.from(front.element('coverInputFontFamily').options).map(option => option.value);
        check(COVER_FONT_FAMILIES.every(family => fontOptions.includes(family)), 'Every cover font is offered');
        front.actions.updateFontWeightOptionsForFamily('Oswald', '700');
        const oswaldWeights = Array.from(front.element('coverInputFontWeight').options).map(option => option.value);
        check(oswaldWeights.join() === '200,300,400,500,600,700' && front.element('coverInputFontWeight').value === '700',
            'Font weights offered match the installed weights');
        front.root.remove();
        await new Promise(resolve => setTimeout(resolve, 0));
        check(front.root === null && front.listeners.length === 0, 'Removing front must release its listeners');
        check(back.root.isConnected && back.listeners.length > 0, 'Removing front must not close back');
        check(JSON.stringify(publicationCoverEditor.state.elements) === original, 'The real publication must remain unchanged');
        return `${checks} rendered editor-instance checks passed.`;
    } finally {
        editors.forEach(editor => editor.dispose());
        fixture.remove();
    }
}
