(function (global) {
    'use strict';

    const coverFontLoads = new Map();
    const loadedCoverFonts = new Set();
    let coverTextClipboard = null;

    global.HOACreateCoverEditorActions = function (publicationCoverEditor) {
        const fontCandidates = new Set();

        function isSvgCoverUrl(url) {
            if (!url) return false;
            const parsedUrl = new URL(url, global.location.href);
            const assetPath = parsedUrl.searchParams.get('path') || parsedUrl.pathname;
            return assetPath.toLowerCase().endsWith('.svg');
        }

        // "Subtitle-1", "Subtitle_2" and Illustrator's data-name="Subtitle" all identify the subtitle field.
        function coverFieldKey(name) {
            return parseCoverColorName(name).base.toLowerCase().replace(/[-_ ]?\d+$/, '');
        }

        function cleanCoverArtworkName(name) {
            return (name || '').toString().replace(/_x(?:200b|0a|0d|09)_|[\u200b\r\n\t]/gi, '').trim();
        }

        function normalizeCoverSvgNames(doc) {
            const root = doc.documentElement;
            // Illustrator can export its only layer as the SVG root rather than a group.
            if (root?.localName === 'svg' && root.getAttribute('id') === 'hoakit-overlays') {
                const overlay = doc.createElementNS('http://www.w3.org/2000/svg', 'g');
                overlay.setAttribute('id', 'hoakit-overlays');
                root.removeAttribute('id');
                Array.from(root.children).forEach(node => {
                    if (!['defs', 'style', 'title', 'desc', 'metadata'].includes(node.localName)) overlay.appendChild(node);
                });
                root.appendChild(overlay);
            }
            // Older merges retained root artwork after promoting it into the editable overlay.
            const overlayIds = new Set(Array.from(doc.querySelectorAll('#hoakit-overlays > [id]'))
                .map(node => node.getAttribute('id')));
            Array.from(doc.documentElement.children).forEach(node => {
                if (['rect', 'path', 'polygon', 'ellipse', 'circle', 'line', 'polyline', 'text'].includes(node.localName) &&
                    !node.closest('#hoakit-overlays') &&
                    overlayIds.has(node.getAttribute('id'))) node.remove();
            });
            const renamed = new Map();
            const ids = new Set();
            const nodes = Array.from(doc.querySelectorAll('[id]'));
            for (const node of nodes) {
                const oldId = node.getAttribute('id');
                const id = cleanCoverArtworkName(oldId);
                if (!id || ids.has(id)) throw new Error(`Cover artwork names conflict after removing invisible characters: ${oldId}`);
                ids.add(id);
                if (oldId !== id) renamed.set(oldId, id);
            }
            for (const node of nodes) {
                const oldId = node.getAttribute('id');
                if (renamed.has(oldId)) node.setAttribute('id', renamed.get(oldId));
            }
            doc.querySelectorAll('[data-name]').forEach(node =>
                node.setAttribute('data-name', cleanCoverArtworkName(node.getAttribute('data-name'))));
            // Illustrator retains duplicate layer names but appends a copy number to each unique ID.
            const names = new Map();
            doc.querySelectorAll('[id]').forEach(node => {
                const name = node.getAttribute('data-name') || node.getAttribute('id');
                names.set(name, (names.get(name) || 0) + 1);
            });
            doc.querySelectorAll('[data-name][id]').forEach(node => {
                const name = node.getAttribute('data-name');
                const id = node.getAttribute('id');
                if (names.get(name) < 2 || !id.startsWith(name)) return;
                const copy = id.slice(name.length).match(/^_?(\d+)$/);
                if (!copy) return;
                const parsed = parseCoverColorName(name);
                const base = parsed.base;
                const numbered = /-container$/i.test(base) ?
                    base.replace(/-container$/i, `-${copy[1]}-container`) : `${base}-${copy[1]}`;
                node.setAttribute('data-name', numbered + name.slice(base.length));
            });
            rewriteCoverSvgReferences(doc, renamed);
        }

        function parseCoverColorName(name) {
            // Illustrator encodes invisible zero-width spaces in object names as _x200B_.
            let base = cleanCoverArtworkName(name);
            const rules = {};
            let fit = null;
            let baselineFixed = false;
            const suffix = /-(?:(fill|stroke)-)?(accent(?:-(?:darkest|darker|dark|medium|lightest|lighter|light))?|hex-[0-9a-f]{6}|none)$/i;
            let match;
            while (true) {
                if (/-baseline-fixed$/i.test(base)) {
                    if (baselineFixed) throw new Error(`Conflicting cover baseline instructions: ${name}`);
                    baselineFixed = true;
                    base = base.slice(0, -'-baseline-fixed'.length);
                    continue;
                }
                const fitting = base.match(/-fit-([^-]*)$/i);
                if (fitting) {
                    const mode = fitting[1].toLowerCase();
                    if (!['wrap', 'shrink', 'line', 'grow', 'sandwich'].includes(mode)) throw new Error(`Unknown cover text fitting instruction: ${name}`);
                    if (fit) throw new Error(`Conflicting cover text fitting instructions: ${name}`);
                    fit = mode;
                    base = base.slice(0, fitting.index);
                    continue;
                }
                match = base.match(suffix);
                if (!match) break;
                if (match[2].toLowerCase() === 'none' && !match[1]) break;
                const paints = match[1] ? [match[1].toLowerCase()] : ['fill', 'stroke'];
                paints.forEach(paint => { if (!rules[paint]) rules[paint] = match[2].toLowerCase(); });
                base = base.slice(0, match.index);
            }
            return { base, rules, fit, baselineFixed };
        }

        function coverColorRuleValue(rule, palette) {
            if (rule === 'none') return 'none';
            if (rule?.startsWith('hex-')) return '#' + rule.slice(4);
            if (!rule) return null;
            if (!palette[rule]) throw new Error(`Unknown cover palette shade: ${rule}`);
            return palette[rule];
        }

        function coverColorPalette() {
            return publicationCoverEditor.runtimeCoverPalette ||
                buildAccentPalette(getElementValue('modal_accentColor') || ACCENT_DEFAULT);
        }

        function applyCoverSvgColorRules(svgDoc, palette, inherited = {}) {
            const classStyles = parseSvgClassRules(svgDoc);
            const paintOf = (node, paint, parentPaints) => {
                let value = node.getAttribute(paint) || '';
                (node.getAttribute('class') || '').split(/\s+/).forEach(cls => {
                    if (classStyles[cls]?.[paint]) value = classStyles[cls][paint];
                });
                (node.getAttribute('style') || '').split(';').forEach(declaration => {
                    const at = declaration.indexOf(':');
                    if (at >= 0 && declaration.slice(0, at).trim().toLowerCase() === paint) {
                        value = declaration.slice(at + 1).trim();
                    }
                });
                return !value || value === 'inherit' ? parentPaints[paint] : value;
            };
            const walk = (node, parentRules, parentPaints) => {
                if (!node?.getAttribute) return;
                const savedRules = {};
                for (const paint of ['fill', 'stroke']) {
                    const value = node.getAttribute(`data-cover-inherited-${paint}`);
                    if (value) savedRules[paint] = value;
                }
                const rules = { ...parentRules, ...savedRules, ...parseCoverColorName(
                    node.getAttribute('data-name') || node.getAttribute('id')).rules };
                const paints = {
                    fill: paintOf(node, 'fill', parentPaints),
                    stroke: paintOf(node, 'stroke', parentPaints)
                };
                // Change only painted leaves. Group fills must not turn a child's explicit fill="none" into paint.
                if (['path', 'rect', 'circle', 'ellipse', 'polygon', 'polyline', 'line', 'text', 'tspan', 'use'].includes(node.localName)) {
                    for (const paint of ['fill', 'stroke']) {
                        const rule = rules[paint];
                        const value = paints[paint];
                        if (!rule || !value || /^url\(/i.test(value) ||
                            (/^(none|transparent)$/i.test(value) && node.getAttribute(`data-cover-${paint}-painted`) !== '1')) continue;
                        const color = coverColorRuleValue(rule, palette);
                        node.setAttribute(`data-cover-${paint}-painted`, '1');
                        node.setAttribute(paint, color);
                        if (node.style) {
                            node.style.setProperty(paint, color);
                        } else {
                            const styles = (node.getAttribute('style') || '').split(';')
                                .filter(declaration => declaration.split(':')[0].trim().toLowerCase() !== paint);
                            node.setAttribute('style', [...styles.filter(Boolean), `${paint}:${color}`].join(';'));
                        }
                    }
                }
                // Pass the original paint, not the recolored value, to descendants.
                Array.from(node.children).forEach(child => {
                    if (!['style', 'linearGradient', 'radialGradient', 'pattern', 'clipPath', 'mask'].includes(child.localName)) {
                        walk(child, rules, paints);
                    }
                });
            };
            walk(svgDoc.documentElement, inherited, { fill: '#000000', stroke: 'none' });
        }

        function applyCoverElementColorRules(el, palette) {
            const rules = { ...el.inheritedColorRules, ...parseCoverColorName(el.displayId || el.id).rules };
            if (el.type === 'group' && el.groupSvg) {
                for (const key of ['groupSvg', 'resolvedGroupSvg']) {
                    if (!el[key]) continue;
                    const doc = new DOMParser().parseFromString(el[key], 'image/svg+xml');
                    if (doc.querySelector('parsererror')) throw new Error(`Invalid SVG artwork for group ${el.id}`);
                    applyCoverSvgColorRules(doc, palette, rules);
                    el[key] = new XMLSerializer().serializeToString(doc.documentElement);
                }
                return;
            }
            if (!['text', 'shape', 'clip'].includes(el.type)) return;
            for (const paint of ['fill', 'stroke']) {
                const key = paint === 'fill' ? 'color' : 'stroke';
                const value = el[key];
                if (!rules[paint] || !value || /^(none|transparent|url\()/i.test(value)) continue;
                el[key] = coverColorRuleValue(rules[paint], palette);
                if (paint === 'fill') el.fill = el[key];
            }
        }

        function setCoverElementColorRule(el, paint, rule) {
            if (!el.svgId) el.svgId = el.displayId || el.id;
            const parsed = parseCoverColorName(el.displayId || el.id);
            const rules = { ...parsed.rules, [paint]: rule };
            const otherPaint = paint === 'fill' ? 'stroke' : 'fill';
            const otherValue = otherPaint === 'fill' ? el.color : el.stroke;
            const otherAbsent = !otherValue || ['none', 'transparent'].includes(otherValue);
            if (el.type !== 'group' && otherAbsent && rules[otherPaint] !== 'none') {
                delete rules[otherPaint];
            }
            const shorthand = rule !== 'none' && el.type !== 'group' && otherAbsent && !rules[otherPaint];
            el.displayId = parsed.base + (shorthand ? `-${rule}` :
                rules.fill && rules.fill !== 'none' && rules.fill === rules.stroke ? `-${rules.fill}` :
                ['fill', 'stroke'].filter(key => rules[key]).map(key => `-${key}-${rules[key]}`).join('')) +
                (parsed.fit ? `-fit-${parsed.fit}` : '') + (parsed.baselineFixed ? '-baseline-fixed' : '');
        }

        function findCoverPhotoNode(doc) {
            return Array.from(doc.querySelectorAll('[id]')).find(node =>
                ['photo_1', 'photo_x5f_1', 'photo-1'].includes(
                    parseCoverColorName(node.getAttribute('data-name') || node.getAttribute('id')).base.toLowerCase())) || null;
        }

        function writeCoverColorMetadata(node, el) {
            for (const paint of ['fill', 'stroke']) {
                if (el.inheritedColorRules?.[paint]) {
                    node.setAttribute(`data-cover-inherited-${paint}`, el.inheritedColorRules[paint]);
                }
            }
        }

        function finalizeCoverSvgColors(doc, elements) {
            const renamed = new Map();
            const exported = new Map(Array.from(doc.querySelectorAll('#hoakit-overlays > [id]'))
                .map(node => [node.getAttribute('id'), node]));
            for (const el of elements) {
                const name = el.displayId || el.id;
                const node = exported.get(name);
                if (node) writeCoverColorMetadata(node, el);
                if (el.svgId && el.svgId !== name) renamed.set(el.svgId, name);
            }
            rewriteCoverSvgReferences(doc, renamed);
            applyCoverSvgColorRules(doc, coverColorPalette());
        }

        function rewriteCoverSvgReferences(doc, renamed) {
            // Preserve fragment links when importing clean names or exporting color edits.
            if (renamed.size) doc.querySelectorAll('*').forEach(node => {
                Array.from(node.attributes).forEach(attr => {
                    if (!['href', 'fill', 'stroke', 'clip-path', 'mask', 'filter', 'marker-start', 'marker-mid',
                        'marker-end', 'style', 'cursor'].includes(attr.localName)) return;
                    let value = attr.value.replace(/url\((['"]?)#([^)'"]+)\1\)/g,
                        (all, quote, id) => renamed.has(id) ? `url(${quote}#${renamed.get(id)}${quote})` : all);
                    if (attr.localName === 'href' && value.startsWith('#') && renamed.has(value.slice(1))) {
                        value = '#' + renamed.get(value.slice(1));
                    }
                    if (value !== attr.value) node.setAttributeNS(attr.namespaceURI, attr.name, value);
                });
                if (node.localName === 'style') {
                    for (const [oldId, id] of renamed) {
                        const escaped = oldId.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                        node.textContent = node.textContent.replace(new RegExp(`#${escaped}(?![\\w-])`, 'g'), () => `#${id}`);
                    }
                }
            });
        }

        function coverPlaceholderMatch(text, key) {
            const value = (text || '').trim().toLowerCase();
            return value === key || value === `${key}:` || value === `{${key}}` || value === `{${key}_complete}`;
        }

        const coverPublicationFields = ['title', 'subtitle', 'firm', 'date', 'byline', 'author', 'position'];

        function coverTemplatePlaceholder(el) {
            if (el.templatePlaceholder != null) return el.templatePlaceholder;
            const field = el.field || coverFieldKey(el.displayId || el.id);
            const firstLine = (el.text || '').split(/\r?\n/)[0].trim();
            if (coverPublicationFields.includes(field)) {
                if (typeof el.originalText === 'string' && el.originalText.includes('{') &&
                    findBalancedExpressions(el.originalText).some(expression => !expression.isIncomplete)) {
                    return el.originalText;
                }
                if (coverFieldKey(firstLine) === field || coverPlaceholderMatch(firstLine, field)) return el.text;
                return field[0].toUpperCase() + field.slice(1);
            }
            return coverPlaceholderMatch(firstLine, 'byline') ? el.text : null;
        }

        function restoreCoverGroupTemplateText(node) {
            const source = node.getAttribute('data-cover-template-node');
            if (!source) return;
            const parsed = new DOMParser().parseFromString(source, 'image/svg+xml');
            if (parsed.querySelector('parsererror') || parsed.documentElement.localName !== 'text') {
                throw new Error('Invalid saved cover template text');
            }
            for (const name of ['data-text', 'data-text-override', 'data-cover-original-text', 'data-cover-template-placeholder']) {
                if (parsed.documentElement.hasAttribute(name)) {
                    node.setAttribute(name, parsed.documentElement.getAttribute(name));
                } else {
                    node.removeAttribute(name);
                }
            }
            while (node.firstChild) node.removeChild(node.firstChild);
            Array.from(parsed.documentElement.childNodes).forEach(child => node.appendChild(node.ownerDocument.importNode(child, true)));
        }

        function coverElementsForTemplate(elements) {
            return elements.map(el => {
                if (el?.type === 'text') {
                    const placeholder = coverTemplatePlaceholder(el);
                    return placeholder === null ? el : {
                        ...el,
                        text: placeholder,
                        originalText: placeholder,
                        textOverride: false,
                        templatePlaceholder: placeholder
                    };
                }
                if (el?.type === 'group' && el.groupSvg) {
                    const doc = new DOMParser().parseFromString(el.groupSvg, 'image/svg+xml');
                    if (doc.querySelector('parsererror')) throw new Error(`Invalid SVG artwork for group ${el.id}`);
                    doc.querySelectorAll('text[data-cover-template-node]').forEach(restoreCoverGroupTemplateText);
                    return { ...el, groupSvg: new XMLSerializer().serializeToString(doc.documentElement), resolvedGroupSvg: null };
                }
                return el;
            });
        }

        // Controls with their own typing and native undo; sliders, color wells, checkboxes, and dropdowns have none.
        const COVER_TEXT_ENTRY = 'textarea, [contenteditable="true"], input:not([type="range"]):not([type="color"])' +
            ':not([type="checkbox"]):not([type="radio"]):not([type="button"])';

        function isCoverTextEntry(node) {
            return !!node?.closest?.(COVER_TEXT_ENTRY);
        }

        // Pending typing uses the main page's field history; applied changes use cover history.
        const committedFieldValues = new WeakMap();

        function rememberCommittedFieldValue(field) {
            if (isCoverTextEntry(field) && 'value' in field) {
                committedFieldValues.set(field, field.value);
                HOAPlainFieldHistory.reset(field);
            }
        }

        function hasUncommittedTyping(field) {
            if (!('value' in field) || !committedFieldValues.has(field)) return true;
            return field.value !== committedFieldValues.get(field);
        }

        // Class rules from an SVG's <style> blocks, keyed by class name. Handles Illustrator's grouped selectors
        // (".st0, .st1 { fill: none; }"); later rules win and add to earlier ones, as in CSS. Only plain class
        // selectors are applied; @-rules and compound selectors are ignored.
        function parseSvgClassRules(svgDoc) {
            const map = {};
            Array.from(svgDoc?.querySelectorAll?.('style') || []).forEach(styleNode => {
                const css = (styleNode.textContent || '').replace(/\/\*[\s\S]*?\*\//g, '');
                const rule = /([^{}]+)\{([^}]*)\}/g;
                let m;
                while ((m = rule.exec(css)) !== null) {
                    const props = {};
                    // Split declarations on semicolons outside parentheses and quotes (data: URLs contain them).
                    const declarations = [];
                    let current = '', depth = 0, quote = '';
                    for (const ch of m[2]) {
                        if (quote) {
                            if (ch === quote) quote = '';
                        } else if (ch === '"' || ch === "'") {
                            quote = ch;
                        } else if (ch === '(') {
                            depth++;
                        } else if (ch === ')') {
                            depth = Math.max(0, depth - 1);
                        } else if (ch === ';' && depth === 0) {
                            declarations.push(current);
                            current = '';
                            continue;
                        }
                        current += ch;
                    }
                    declarations.push(current);
                    declarations.forEach(declaration => {
                        const at = declaration.indexOf(':');
                        if (at < 0) return;
                        const key = declaration.slice(0, at).trim().toLowerCase();
                        const value = declaration.slice(at + 1).trim();
                        if (key && value) props[key] = value;
                    });
                    m[1].split(',').forEach(selector => {
                        const cls = selector.trim().match(/^\.([A-Za-z0-9_-]+)$/);
                        if (cls) map[cls[1]] = Object.assign(map[cls[1]] || {}, props);
                    });
                }
            });
            return map;
        }

        function handleCoverEditorKeydown(evt) {
            if (!publicationCoverEditor.root?.contains(evt.target)) return;
            if (HOACoverEditor.forElement(evt.target) !== publicationCoverEditor) return;
            const keyRaw = (evt.key || evt.code || evt.keyCode || '').toString();
            const key = keyRaw.toLowerCase();
            const keyCode = evt.keyCode;
            const isDeleteKey = key === 'delete' || key === 'backspace' || keyCode === 46 || keyCode === 8;
            if (isCoverTextEntry(evt.target) && isDeleteKey) return;

            // Delete/backspace should work without a modifier key.
            if (isDeleteKey) {
                const primaryId = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ? publicationCoverEditor.state.selectedIds[0] : publicationCoverEditor.state.selectedId;
                if (primaryId) {
                    evt.preventDefault();
                    evt.stopPropagation();
                    evt.stopImmediatePropagation();
                    handleCoverDeleteClick(evt, primaryId);
                }
                return;
            }

            const isMac = navigator.platform && navigator.platform.toLowerCase().includes('mac');
            const mod = isMac ? evt.metaKey : evt.ctrlKey;
            if (!mod) return;
            const isRedo = (key === 'z' && evt.shiftKey) || key === 'y';

            if (key === 's') {
                evt.preventDefault();
                evt.stopPropagation();
                evt.stopImmediatePropagation();
                return;
            }

            if (key === 'z' || isRedo) {
                evt.preventDefault();
                evt.stopPropagation();
                evt.stopImmediatePropagation();
                if (isCoverTextEntry(evt.target) &&
                    (hasUncommittedTyping(evt.target) || (isRedo && HOAPlainFieldHistory.canRedo(evt.target)))) {
                    HOAPlainFieldHistory.restore(evt.target, isRedo);
                    return;
                }
                ensureCoverHistoryInitialized();
                if (isRedo) {
                    redoCoverChange();
                } else {
                    undoCoverChange();
                }
                // The field now shows the restored value; that is its new starting point.
                rememberCommittedFieldValue(evt.target);
            }
        }

        function copyCoverText(evt) {
            if (!publicationCoverEditor.root?.contains(evt.target) ||
                HOACoverEditor.forElement(evt.target) !== publicationCoverEditor ||
                isCoverTextEntry(evt.target) || !evt.clipboardData) return;
            const ids = publicationCoverEditor.state.selectedIds || [];
            const id = ids.length === 1 ? ids[0] : (!ids.length ? publicationCoverEditor.state.selectedId : null);
            const element = publicationCoverEditor.state.elements.find(el => el.id === id);
            if (!element || element.type !== 'text') return;
            const token = `HOA Cover Builder text ${Date.now()}-${Math.random()}`;
            evt.clipboardData.setData('text/plain', token);
            coverTextClipboard = { token, element: JSON.parse(JSON.stringify(element)) };
            evt.preventDefault();
            evt.stopPropagation();
        }

        async function pasteCoverText(evt) {
            if (!publicationCoverEditor.root?.contains(evt.target) ||
                HOACoverEditor.forElement(evt.target) !== publicationCoverEditor ||
                isCoverTextEntry(evt.target) || !evt.clipboardData || !coverTextClipboard ||
                evt.clipboardData.getData('text/plain') !== coverTextClipboard.token ||
                !publicationCoverEditor.state.background) return;
            evt.preventDefault();
            evt.stopPropagation();
            const isCurrent = publicationCoverEditor.sessionGuard();
            const element = JSON.parse(JSON.stringify(coverTextClipboard.element));
            const field = element.field || coverFieldKey(element.displayId || element.id);
            if (coverPublicationFields.includes(field)) {
                element.field = field;
                element.textOverride = false;
                element.text = field[0].toUpperCase() + field.slice(1);
                element.originalText = element.text;
                element.templatePlaceholder = element.text;
            }
            try {
                await applyCoverTextFromDialog({ elements: [element], allowEmpty: true });
                if (!isCurrent()) return;
                const originalName = element.displayId || element.id || 'text';
                const base = parseCoverColorName(originalName).base;
                const stem = coverPublicationFields.includes(field) ? base.replace(/[-_ ]?\d+$/, '') : base;
                const suffix = originalName.slice(base.length);
                const names = new Set((publicationCoverEditor.state.elements || [])
                    .flatMap(el => [el.id, el.displayId, el.svgId].filter(Boolean).map(name => name.toLowerCase())));
                publicationCoverEditor.state.background?.svgDoc?.querySelectorAll('[id], [data-name]').forEach(node => {
                    for (const name of [node.getAttribute('id'), node.getAttribute('data-name')]) {
                        if (name) names.add(name.toLowerCase());
                    }
                });
                let name = originalName;
                let number = 2;
                while (names.has(name.toLowerCase())) name = `${stem}-${number++}${suffix}`;
                element.id = name.toLowerCase();
                element.displayId = name;
                element.svgId = name;
                delete element.parentId;
                element.z = publicationCoverEditor.state.elements.length ?
                    Math.max(...publicationCoverEditor.state.elements.map(el => el.z || 0)) + 1 : 0;
                ensureCoverHistoryInitialized();
                insertCoverElementAtTop(element, element.id);
                pushCoverHistory();
            } catch (error) {
                console.error('Unable to paste cover text:', error);
                alert(`Unable to paste cover text: ${error.message}`);
            }
        }

        function resetCoverHistory() {
            publicationCoverEditor.resetHistory();
        }

        function ensureCoverHistoryInitialized() {
            if (publicationCoverEditor.history.length === 0) {
                pushCoverHistory();
            }
        }

        function captureCoverState() {
            return publicationCoverEditor.captureState();
        }

        function pushCoverHistory() {
            publicationCoverEditor.pushHistory();
        }

        function restoreCoverState(targetIndex) {
            if (!publicationCoverEditor.restoreState(targetIndex, normalizeCoverElements)) return;
            renderCoverElementList();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            updateCoverColorModeUI();
            updateAspectLockUI();
        }

        function undoCoverChange() {
            ensureCoverHistoryInitialized();
            if (publicationCoverEditor.historyIndex > 0) {
                restoreCoverState(publicationCoverEditor.historyIndex - 1);
            }
        }

        function redoCoverChange() {
            ensureCoverHistoryInitialized();
            if (publicationCoverEditor.historyIndex < publicationCoverEditor.history.length - 1) {
                restoreCoverState(publicationCoverEditor.historyIndex + 1);
            }
        }

        function attachCoverUndoListeners() {
            const dlg = publicationCoverEditor.root;
            if (!dlg) return;
            publicationCoverEditor.listen(window, 'keydown', handleCoverEditorKeydown, true);
            publicationCoverEditor.listen(window, 'copy', copyCoverText, true);
            publicationCoverEditor.listen(window, 'paste', pasteCoverText, true);
            // Safari doesn't focus clicked buttons, rows, or SVG, so shortcuts would target the page body and
            // Safari would treat Cmd-Z as Undo Close Tab. Clicking in the Cover Builder keeps focus inside it.
            const builder = publicationCoverEditor.element('modal_coverBuilder');
            if (!builder) return;
            if (!builder.hasAttribute('tabindex')) builder.setAttribute('tabindex', '-1');
            builder.style.outline = 'none';
            publicationCoverEditor.listen(builder, 'pointerdown', focusCoverBuilderAfterClick, true);
            publicationCoverEditor.listen(builder, 'change', focusCoverBuilderAfterChange, true);
            publicationCoverEditor.listen(builder, 'focusin', evt => rememberCommittedFieldValue(evt.target), true);
        }

        function focusCoverBuilderSoon() {
            // After the browser's own focus handling; clicked rows and buttons are re-rendered and would lose focus.
            // Callers only invoke this for non-text controls, so focus left in an earlier text field is stale.
            setTimeout(() => {
                const builder = publicationCoverEditor.element('modal_coverBuilder');
                if (builder?.isConnected) builder.focus({ preventScroll: true });
            }, 0);
        }

        function focusCoverBuilderAfterClick(evt) {
            // Dropdowns and color wells keep focus while their pickers are open; their change event refocuses.
            if (isCoverTextEntry(evt.target) || evt.target?.closest?.('select, input[type="color"]')) return;
            focusCoverBuilderSoon();
        }

        function focusCoverBuilderAfterChange(evt) {
            if (isCoverTextEntry(evt.target)) {
                // After the change handlers have applied (and rewritten) the field's value.
                setTimeout(() => rememberCommittedFieldValue(evt.target), 0);
                return;
            }
            focusCoverBuilderSoon();
        }

        function extractOverlayElements(svgDoc, context = 'default', options = {}) {
            console.log('cover overlay extract start', {
                hasDoc: !!svgDoc,
                context
            });
            if (!svgDoc) return [];
            normalizeCoverSvgNames(svgDoc);
            if (!options.preserveColors) applyCoverSvgColorRules(svgDoc, coverColorPalette());
            // getElementById is unreliable on DOMParser SVG docs; use querySelector
            const overlay = svgDoc.querySelector('#hoakit-overlays') || svgDoc.getElementById('hoakit-overlays');
            if (!overlay) {
                console.warn('extractOverlayElements: hoakit-overlays group not found in SVG doc', {
                    context
                });
                return [];
            }
            if (!overlay.childNodes || overlay.childNodes.length === 0) {
                console.warn('extractOverlayElements: hoakit-overlays group is empty', {
                    context
                });
                return [];
            }
            // Debug: summarize overlay nodes
            const overlayTags = Array.from(overlay.querySelectorAll('*')).map(n => (n.tagName || '').toLowerCase());
            console.debug('cover overlay debug', {
                context,
                totalNodes: overlayTags.length,
                tagCounts: overlayTags.reduce((acc, t) => {
                    acc[t] = (acc[t] || 0) + 1;
                    return acc;
                }, {})
            });
            const elems = [];
            let z = 0;
            const toNum = (v, d = 0) => {
                const n = parseFloat(v);
                return Number.isFinite(n) ? n : d;
            };
            // Build class style map from <style> blocks so stroke widths/colors on lines survive round-trip
            const classStyles = parseSvgClassRules(svgDoc);

            const styleMap = (node) => {
                const out = {};
                // Class rules first; an inline style attribute overrides them, as in CSS.
                const clsList = ((node.getAttribute && node.getAttribute('class')) || '').split(/\s+/).filter(Boolean);
                clsList.forEach(c => {
                    const props = classStyles[c];
                    if (props) Object.assign(out, props);
                });
                const inline = (node.getAttribute && node.getAttribute('style')) || '';
                if (inline) {
                    inline.split(';').map(p => p.trim()).filter(Boolean).forEach(kv => {
                        const at = kv.indexOf(':');
                        const k = at < 0 ? '' : kv.slice(0, at).trim();
                        const v = at < 0 ? '' : kv.slice(at + 1).trim();
                        if (k && v) out[k.toLowerCase()] = v;
                    });
                }
                return out;
            };
            const pickOpacity = (node) => {
                const styles = styleMap(node);
                const fo = toNum(node.getAttribute('fill-opacity'), NaN);
                const so = toNum(node.getAttribute('stroke-opacity'), NaN);
                const o = toNum(node.getAttribute('opacity'), NaN);
                const fos = toNum(styles['fill-opacity'], NaN);
                const sos = toNum(styles['stroke-opacity'], NaN);
                const os = toNum(styles['opacity'], NaN);
                const val = [fo, fos, o, os, so, sos].find(v => Number.isFinite(v));
                return Number.isFinite(val) ? val : 1;
            };
            const measureWithContext = (node) => {
                try {
                    const root = svgDoc.documentElement;
                    if (!root) return null;
                    const tempSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                    // Preserve sizing to make transforms accurate
                    const vb = root.getAttribute('viewBox');
                    if (vb) tempSvg.setAttribute('viewBox', vb);
                    const w = root.getAttribute('width');
                    const h = root.getAttribute('height');
                    if (w) tempSvg.setAttribute('width', w);
                    if (h) tempSvg.setAttribute('height', h);
                    tempSvg.style.position = 'absolute';
                    tempSvg.style.visibility = 'hidden';
                    tempSvg.style.pointerEvents = 'none';
                    svgDoc.querySelectorAll('defs, style').forEach(def => tempSvg.appendChild(def.cloneNode(true)));
                    const clone = node.cloneNode(true);
                    const wrapper = document.createElementNS('http://www.w3.org/2000/svg', 'g');
                    wrapper.appendChild(clone);
                    tempSvg.appendChild(wrapper);
                    document.body.appendChild(tempSvg);
                    const bb = wrapper.getBBox();
                    document.body.removeChild(tempSvg);
                    return bb;
                } catch (_e) {
                    return null;
                }
            };
            const isContainer = node => /-container$/i.test(parseCoverColorName(
                node.getAttribute('data-name') || node.getAttribute('id')).base);
            // Author-drawn text areas: "Subtitle-1" wraps within the box drawn as "Subtitle-1-container".
            const containers = new Map(Array.from(overlay.children).filter(isContainer).map(node => [
                parseCoverColorName(node.getAttribute('data-name') || node.getAttribute('id')).base.toLowerCase().replace(/-container$/, ''),
                measureWithContext(node)
            ]));
            // Illustrator wraps named point text in a group. A matching container makes that
            // simple wrapper a text field, not a piece of artwork to scale as a whole.
            Array.from(overlay.children).forEach(group => {
                const name = group.getAttribute('data-name') || group.getAttribute('id');
                const box = containers.get(parseCoverColorName(name).base.toLowerCase());
                if (group.localName !== 'g' || !box || box.width <= 0 || box.height <= 0 ||
                    group.children.length !== 1 || group.firstElementChild.localName !== 'text') return;
                const child = group.firstElementChild;
                if (child.hasAttribute('id') || child.hasAttribute('data-name') ||
                    [group, child].some(node => ['clip-path', 'mask', 'filter', 'transform']
                        .some(attr => (attr !== 'transform' && node.hasAttribute(attr)) || styleMap(node)[attr]))) return;
                const text = child.cloneNode(true);
                const inheritedProperties = ['fill', 'stroke', 'stroke-width', 'fill-opacity', 'stroke-opacity',
                    'font-family', 'font-size', 'font-weight', 'font-style', 'letter-spacing', 'text-anchor', 'visibility'];
                const groupStyles = styleMap(group);
                const childStyles = styleMap(child);
                inheritedProperties.forEach(key => {
                    if (child.hasAttribute(key) || childStyles[key]) return;
                    const value = groupStyles[key] || group.getAttribute(key);
                    if (value) text.style.setProperty(key, value);
                });
                Array.from(group.attributes).forEach(attr => {
                    if (attr.name === 'id' || attr.name === 'data-name' || attr.name.startsWith('data-')) {
                        if (!text.hasAttribute(attr.name)) text.setAttribute(attr.name, attr.value);
                    }
                });
                const transform = [group.getAttribute('transform'), child.getAttribute('transform')].filter(Boolean).join(' ');
                if (transform) text.setAttribute('transform', transform);
                const opacityOf = node => toNum(styleMap(node).opacity || node.getAttribute('opacity'), 1);
                const opacity = opacityOf(group) * opacityOf(child);
                text.setAttribute('opacity', opacity);
                text.style.setProperty('opacity', opacity);
                if ((groupStyles.display || group.getAttribute('display')) === 'none') text.style.setProperty('display', 'none');
                group.replaceWith(text);
            });
            const nodeList = Array.from(overlay.children).filter(node => !isContainer(node) && !node.hasAttribute('data-cover-sandwich'));
            nodeList.forEach(node => {
                if (!node || node.nodeType !== 1) return;
                const tag = (node.tagName || '').toLowerCase();
                const idRaw = node.getAttribute('id') || `${tag}_${z}`;
                const authoredName = node.getAttribute('data-name') || idRaw;
                const fitting = parseCoverColorName(authoredName).fit;
                if (fitting && tag !== 'text') {
                    throw new Error(`Cover text fitting requires an editable text element with a matching container: ${authoredName}`);
                }
                const id = idRaw.toLowerCase();
                const opacity = pickOpacity(node);
                const styles = styleMap(node);
                const hiddenAttr = node.getAttribute('data-hidden');
                const displayAttr = node.getAttribute('display') || styles['display'] || '';
                const visible = !(hiddenAttr === '1' || displayAttr === 'none');
                // SVG paints in document order; Illustrator can retain stale Cover Builder data-z values.
                const zVal = z;
                // Try to use bbox within a measured SVG context to include transforms
                let bbox = measureWithContext(node);
                if (!bbox || (!bbox.width && !bbox.height && !bbox.x && !bbox.y)) {
                    try {
                        bbox = node.getBBox();
                    } catch (_e) {}
                }
                let x = bbox ? bbox.x : toNum(node.getAttribute('x'), 0);
                let y = bbox ? bbox.y : toNum(node.getAttribute('y'), 0);
                const w = bbox ? bbox.width : toNum(node.getAttribute('width'), 0);
                const h = bbox ? bbox.height : toNum(node.getAttribute('height'), 0);

                if (tag === 'text') {
                    // Cover Builder exports keep the typed text in data-text. Otherwise read tspan children
                    // individually and join with newlines (node.textContent would run lines together).
                    const tspans = Array.from(node.querySelectorAll('tspan'));
                    const savedText = node.getAttribute('data-text');
                    const textContent = savedText !== null ? savedText.trim() : tspans.length ?
                        tspans.map(ts => ts.textContent || '').join('\n').trim() :
                        (node.textContent || '').trim();
                    // Attributes come from Cover Builder exports; Illustrator exports put these in CSS classes.
                    const textStyle = name => node.getAttribute(name) || styles[name] || '';
                    const fs = toNum(node.getAttribute('data-font-size'), toNum(textStyle('font-size'), h || 18));
                    const spacingStyle = textStyle('letter-spacing');
                    const letterSpacing = toNum(node.getAttribute('data-letter-spacing'),
                        /em$/i.test(spacingStyle) && !/rem$/i.test(spacingStyle) ?
                            toNum(spacingStyle, 0) * fs : toNum(spacingStyle, 0));
                    const fam = canonicalizeFontFamilyForSvg(textStyle('font-family') || 'OpenSans') || 'OpenSans';
                    const color = normalizeHexColor(textStyle('fill')) || textStyle('fill') || '#000000';
                    // Prefer data-width/data-height saved at write time; otherwise use bbox size
                    let savedW = toNum(node.getAttribute('data-width'), 0);
                    let savedH = toNum(node.getAttribute('data-height'), 0);
                    let savedX = toNum(node.getAttribute('data-x'), NaN);
                    let savedY = toNum(node.getAttribute('data-y'), NaN);
                    let align = node.getAttribute('data-align') || '';
                    if (!align) {
                        const first = tspans[0] || node;
                        const anchor = first.getAttribute('text-anchor') || styleMap(first)['text-anchor'] || textStyle('text-anchor');
                        align = anchor === 'middle' ? 'center' : anchor === 'end' ? 'right' : anchor === 'start' ? 'left' : '';
                    }
                    let autoFit = node.getAttribute('data-autofit') === '1';
                    const savedLeading = toNum(node.getAttribute('data-leading'), 0);
                    let leading = savedLeading > 0 ? savedLeading : null;
                    const isBuilderExport = node.hasAttribute('data-width');
                    const matrix = node.transform?.baseVal?.consolidate?.()?.matrix || null;
                    // Illustrator sets rotated or horizontally scaled type with transform="... rotate(90) scale(.7 1)".
                    // Cover Builder exports record the same as data-rotation and data-glyph-scale-x.
                    const shape = coverTextTransformShape(matrix);
                    let rotation = isBuilderExport ? toNum(node.getAttribute('data-rotation'), 0) : shape.rotation;
                    let glyphScaleX = isBuilderExport ? toNum(node.getAttribute('data-glyph-scale-x'), 1) : shape.glyphScaleX;
                    if (!(glyphScaleX > 0)) glyphScaleX = 1;
                    const transformedType = !isBuilderExport && (rotation !== 0 || Math.abs(glyphScaleX - 1) > 0.001 || Math.abs(shape.sizeScale - 1) > 0.001);
                    // Illustrator writes no leading value; a multi-line placeholder reveals it as baseline spacing.
                    // Cover Builder exports (data-width) record leading explicitly, so automatic stays automatic.
                    if (!leading && !isBuilderExport && tspans.length > 1) {
                        const y0 = toNum(tspans[0].getAttribute('y'), NaN);
                        const y1 = toNum(tspans[1].getAttribute('y'), NaN);
                        const gap = Number.isFinite(y0) && Number.isFinite(y1) ? y1 - y0 : toNum(tspans[1].getAttribute('dy'), NaN);
                        if (Number.isFinite(gap) && gap > 0) leading = +(gap * shape.sizeScale).toFixed(2);
                    }
                    const savedContainer = ['x', 'y', 'width', 'height'].map(k => toNum(node.getAttribute(`data-container-${k}`), NaN));
                    let container = savedContainer.every(Number.isFinite) && savedContainer[2] > 0 && savedContainer[3] > 0 ?
                        { x: savedContainer[0], y: savedContainer[1], width: savedContainer[2], height: savedContainer[3] } : null;
                    const box = containers.get(parseCoverColorName(authoredName).base.toLowerCase());
                    const fitMode = node.getAttribute('data-fit-mode') || fitting;
                    const baselineFixed = node.getAttribute('data-baseline-fixed') === '1' ||
                        parseCoverColorName(authoredName).baselineFixed;
                    if (baselineFixed && !['line', 'grow', 'sandwich'].includes(fitMode)) {
                        throw new Error(`A fixed baseline requires single-line fitting: ${authoredName}`);
                    }
                    if (fitMode && !['wrap', 'shrink', 'line', 'grow', 'sandwich'].includes(fitMode)) {
                        throw new Error(`Unknown cover text fitting mode: ${fitMode}`);
                    }
                    if (fitMode && !(container || (box && box.width > 0 && box.height > 0))) {
                        throw new Error(`Cover text fitting requires a matching container: ${authoredName}`);
                    }
                    const fsEff = transformedType ? +(fs * shape.sizeScale).toFixed(2) : fs;
                    if (transformedType) {
                        // The box is laid out unrotated and turned about its center, so place it from the point where
                        // Illustrator starts the first baseline; the start stays exact even if the measured length is not.
                        const first = tspans[0] || node;
                        const flat = node.cloneNode(true);
                        flat.removeAttribute('transform');
                        const local = measureWithContext(flat);
                        const localStartX = local && local.width ? local.x : toNum(first.getAttribute('x'), 0);
                        const runLength = (local && local.width ? local.width : fs * 0.6 * textContent.length) * shape.lengthScale;
                        const start = { x: matrix.a * localStartX + matrix.c * toNum(first.getAttribute('y'), 0) + matrix.e,
                            y: matrix.b * localStartX + matrix.d * toNum(first.getAttribute('y'), 0) + matrix.f };
                        const turn = (dx, dy, deg) => {
                            const r = deg * Math.PI / 180;
                            return { x: dx * Math.cos(r) - dy * Math.sin(r), y: dx * Math.sin(r) + dy * Math.cos(r) };
                        };
                        if (box && box.width > 0 && box.height > 0) {
                            const quarterTurn = Math.abs(Math.sin(rotation * Math.PI / 180)) > 0.5;
                            savedW = quarterTurn ? box.height : box.width;
                            savedH = quarterTurn ? box.width : box.height;
                            savedX = box.x + box.width / 2 - savedW / 2;
                            savedY = box.y + box.height / 2 - savedH / 2;
                            // The container is kept in the text's own (unrotated) frame, where alignment applies.
                            container = { x: savedX, y: savedY, width: savedW, height: savedH };
                            if (!align) {
                                const back = turn(start.x - (box.x + box.width / 2), start.y - (box.y + box.height / 2), -rotation);
                                const runStart = box.x + box.width / 2 + back.x;
                                const tolerance = Math.max(2, savedW * 0.05);
                                const leftGap = runStart - savedX;
                                const rightGap = savedX + savedW - (runStart + runLength);
                                align = leftGap <= tolerance ? 'left' : (rightGap <= tolerance ? 'right' : 'center');
                            }
                            autoFit = true;
                        } else {
                            // Point text: headroom keeps a font that loads after measuring from forcing a line break.
                            savedW = runLength * 1.1;
                            savedH = fsEff * 1.2 + (Math.max(1, tspans.length) - 1) * (leading || fsEff * 1.2);
                            const centerX = align === 'center' ? runLength / 2 :
                                align === 'right' ? runLength - savedW / 2 : savedW / 2;
                            const center = turn(centerX, savedH / 2 - fsEff, rotation);
                            savedX = start.x + center.x - savedW / 2;
                            savedY = start.y + center.y - savedH / 2;
                        }
                    } else if (box && box.width > 0 && box.height > 0) {
                        container = { x: box.x, y: box.y, width: box.width, height: box.height };
                        // Keep Illustrator's first baseline; box coordinates are the text-box origin.
                        const first = tspans[0] || node;
                        const localX = toNum(first.getAttribute('x') ?? node.getAttribute('x'), 0);
                        const localY = toNum(first.getAttribute('y') ?? node.getAttribute('y'), 0);
                        const baselineY = matrix ? matrix.b * localX + matrix.d * localY + matrix.f : localY;
                        savedX = box.x;
                        savedW = box.width;
                        savedY = Math.max(box.y - fs, baselineY - fs);
                        savedH = box.y + box.height - savedY;
                        if (!align && bbox) {
                            // Gap equality depends on font loading; flush edges do not.
                            const tolerance = Math.max(2, box.width * 0.05);
                            const leftGap = bbox.x - box.x;
                            const rightGap = box.x + box.width - (bbox.x + bbox.width);
                            align = leftGap <= tolerance ? 'left' : (rightGap <= tolerance ? 'right' : 'center');
                        }
                        autoFit = true;
                    } else if (!isBuilderExport) {
                        const first = tspans[0] || node;
                        const localX = toNum(first.getAttribute('x') ?? node.getAttribute('x'), 0);
                        const localY = toNum(first.getAttribute('y') ?? node.getAttribute('y'), 0);
                        const anchorX = matrix ? matrix.a * localX + matrix.c * localY + matrix.e : localX;
                        const baselineY = matrix ? matrix.b * localX + matrix.d * localY + matrix.f : localY;
                        savedW = (w || fs * 0.6 * textContent.length) * 1.1;
                        savedH = fs * 1.2 + (Math.max(1, tspans.length) - 1) * (leading || fs * 1.2);
                        savedX = align === 'center' ? anchorX - savedW / 2 : align === 'right' ? anchorX - savedW : anchorX;
                        savedY = baselineY - fs;
                    }
                    const authoredBaseline = savedY + fsEff;
                    if (fitMode && !isBuilderExport && container) {
                        savedX = container.x;
                        savedY = container.y;
                        savedW = container.width;
                        savedH = container.height;
                    }
                    const finalW = savedW || (w || Math.max(fs * 2, (textContent.length ? fs * 0.6 * textContent.length : 0), 20));
                    const finalH = savedH || (h || fs * 1.2);
                    if (Number.isFinite(savedX)) x = savedX;
                    if (Number.isFinite(savedY)) {
                        y = savedY;
                    } else if (savedW && savedH && tspans.length) {
                        // Earlier Cover Builder SVGs stored the first baseline at box y + font size.
                        x = toNum(tspans[0].getAttribute('x'), x);
                        y = toNum(tspans[0].getAttribute('y'), y + fs) - fs;
                    }
                    const lockedAttr = node.getAttribute('data-locked');
                    const locked = lockedAttr === '1' || lockedAttr === 'true';
                    elems.push({
                        id,
                        displayId: authoredName,
                        type: 'text',
                        x,
                        y,
                        width: finalW,
                        height: finalH,
                        color,
                        stroke: textStyle('stroke') || 'none',
                        strokeWidth: toNum(textStyle('stroke-width'), 0),
                        opacity,
                        font: {
                            size: fsEff,
                            weight: textStyle('font-weight') || 'normal',
                            style: textStyle('font-style') || 'normal',
                            family: fam
                        },
                        rotation,
                        glyphScaleX,
                        letterSpacing: letterSpacing * (isBuilderExport ? 1 : shape.sizeScale),
                        align: align || 'left',
                        autoFit,
                        fitMode,
                        baselineFixed,
                        baselineOffset: baselineFixed ? toNum(node.getAttribute('data-baseline-offset'), authoredBaseline - savedY) : null,
                        leading,
                        textCase: ['capital', 'upper'].includes(node.getAttribute('data-text-case')) ? node.getAttribute('data-text-case') : null,
                        container,
                        field: coverFieldKey(node.getAttribute('data-name') || idRaw),
                        text: textContent,
                        textOverride: node.getAttribute('data-text-override') === '1' && textContent.trim().length > 0,
                        originalText: node.getAttribute('data-cover-original-text') ?? textContent,
                        templatePlaceholder: node.getAttribute('data-cover-template-placeholder'),
                        z: zVal,
                        locked,
                        visible
                    });
                    z++;
                    return;
                }

                if (tag === 'image') {
                    const href = node.getAttribute('href') || node.getAttribute('xlink:href') || '';
                    const lockedAttr = node.getAttribute('data-locked');
                    const locked = lockedAttr === '1' || lockedAttr === 'true';
                    elems.push({
                        id,
                        displayId: authoredName,
                        type: 'image',
                        x,
                        y,
                        width: w,
                        height: h,
                        imagePath: href,
                        opacity,
                        z: zVal,
                        locked,
                        visible
                    });
                    z++;
                    return;
                }

                if (['rect', 'polygon', 'path', 'line', 'ellipse', 'g'].includes(tag)) {
                    const fill = node.getAttribute('fill') || styles['fill'] || node.getAttribute('stroke') || styles['stroke'] || '#000000';
                    const strokeAttr = node.getAttribute('stroke');
                    const strokeStyle = styles['stroke'];
                    const strokeRaw = (strokeAttr !== null && strokeAttr !== undefined && strokeAttr !== '') ?
                        strokeAttr :
                        ((strokeStyle !== null && strokeStyle !== undefined && strokeStyle !== '') ? strokeStyle : null);
                    const strokeWidthAttr = toNum(node.getAttribute('stroke-width'), NaN);
                    const strokeWidthStyle = toNum(styles['stroke-width'], NaN);
                    let stroke = (strokeRaw === null || strokeRaw === undefined) ? 'none' : strokeRaw;
                    if (stroke === 'transparent') stroke = 'none';
                    let strokeWidth = Number.isFinite(strokeWidthAttr) ? strokeWidthAttr :
                        (Number.isFinite(strokeWidthStyle) ? strokeWidthStyle : (tag === 'line' ? 1 : 0));
                    // If stroke is explicitly none/transparent, force strokeWidth to 0 even if an attr/style carried a default
                    if (stroke === 'none' || stroke === 'transparent') {
                        strokeWidth = 0;
                    }
                    let shapeKind = 'rect';
                    if (tag === 'polygon') shapeKind = 'polygon';
                    else if (tag === 'path') shapeKind = 'path';
                    else if (tag === 'line') shapeKind = 'line';
                    else if (tag === 'ellipse') shapeKind = 'ellipse';
                    else if (tag === 'g') shapeKind = 'group';
                    const common = {
                        id,
                        displayId: authoredName,
                        type: tag === 'g' ? 'group' : 'shape',
                        x,
                        y,
                        width: w,
                        height: h,
                        color: fill,
                        fill,
                        stroke,
                        strokeWidth,
                        opacity,
                        z: zVal,
                        visible
                    };
                    z++;
                    if (shapeKind === 'group') {
                        const clone = node.cloneNode(true);
                        [clone, ...clone.querySelectorAll('*')].forEach(child => {
                            const styles = styleMap(child);
                            Object.entries(styles).forEach(([name, value]) => {
                                if (!child.style.getPropertyValue(name)) child.style.setProperty(name, value);
                            });
                        });
                        clone.removeAttribute('id');
                        clone.removeAttribute('data-name');
                        clone.removeAttribute('class');
                        clone.removeAttribute('opacity');
                        clone.removeAttribute('display');
                        clone.removeAttribute('data-hidden');
                        clone.style.removeProperty('opacity');
                        clone.style.removeProperty('display');
                        common.groupSvg = new XMLSerializer().serializeToString(clone);
                        common.groupBounds = { x, y, width: w, height: h };
                        common.locked = ['1', 'true'].includes(node.getAttribute('data-locked'));
                    } else if (shapeKind === 'polygon' && node.getAttribute('points')) {
                        common.shape = 'polygon';
                        common.points = parsePolygonPoints(node.getAttribute('points'));
                    } else if (shapeKind === 'path' && node.getAttribute('d')) {
                        common.shape = 'path';
                        common.pathData = node.getAttribute('d');
                        common.pathViewW = w || 1;
                        common.pathViewH = h || 1;
                        common.pathOffsetX = 0;
                        common.pathOffsetY = 0;
                        common.baseWidth = w || 1;
                        common.baseHeight = h || 1;
                    } else if (shapeKind === 'line') {
                        common.shape = 'line';
                        common.x1 = toNum(node.getAttribute('x1'), x);
                        common.y1 = toNum(node.getAttribute('y1'), y);
                        common.x2 = toNum(node.getAttribute('x2'), x + w);
                        common.y2 = toNum(node.getAttribute('y2'), y + h);
                        // Prefer stroke-width from styles for lines; fallback to explicit attr then default 1
                        common.strokeWidth = toNum(node.getAttribute('stroke-width'), toNum(styles['stroke-width'], 1));
                        // Recompute width/height from endpoints to avoid slope when scaling
                        common.width = Math.abs(common.x2 - common.x1) || 1;
                        common.height = Math.abs(common.y2 - common.y1) || 1;
                        console.debug('cover line extract', {
                            id: common.id,
                            rawId: idRaw,
                            cls: (node.getAttribute('class') || ''),
                            stroke: common.stroke,
                            strokeWidth: common.strokeWidth,
                            styles,
                            x1: common.x1,
                            y1: common.y1,
                            x2: common.x2,
                            y2: common.y2,
                            width: common.width,
                            height: common.height
                        });
                    } else if (shapeKind === 'ellipse') {
                        common.shape = 'ellipse';
                    } else if (shapeKind === 'rect') {
                        common.shape = 'rect';
                    }
                    elems.push(common);
                    return;
                }
            });
            elems.forEach(el => {
                const node = nodeList.find(item => (item.getAttribute('id') || '').toLowerCase() === el.id);
                if (!node) return;
                el.svgId = node.getAttribute('id');
                const ancestors = [];
                for (let parent = node.parentElement; parent; parent = parent.parentElement) ancestors.unshift(parent);
                el.inheritedColorRules = {};
                ancestors.forEach(parent => Object.assign(el.inheritedColorRules,
                    parseCoverColorName(parent.getAttribute('data-name') || parent.getAttribute('id')).rules));
                for (const paint of ['fill', 'stroke']) {
                    const value = node.getAttribute(`data-cover-inherited-${paint}`);
                    if (value) el.inheritedColorRules[paint] = value;
                }
            });
            // Explicit overlays list topmost first, as Illustrator's Layers panel does, for every template source.
            elems.sort((a, b) => (b.z || 0) - (a.z || 0));
            return elems;
        }

        function ensureCoverDragListeners() {
            if (publicationCoverEditor.drag.bound) return;
            publicationCoverEditor.drag.bound = true;
            publicationCoverEditor.listen(window, 'pointermove', handleCoverPointerMove);
            publicationCoverEditor.listen(window, 'pointerup', endCoverDrag);
            publicationCoverEditor.listen(window, 'pointercancel', endCoverDrag);
        }

        function parsePolygonPoints(value) {
            const coordinates = value.trim().split(/[\s,]+/).map(Number);
            if (coordinates.length < 6 || coordinates.length % 2 ||
                !coordinates.every(Number.isFinite)) {
                throw new Error('Cover polygon has invalid points: expected at least three complete coordinate pairs.');
            }
            const points = [];
            for (let i = 0; i < coordinates.length; i += 2) {
                points.push({ x: coordinates[i], y: coordinates[i + 1] });
            }
            return points;
        }

        function normalizeHexColor(hex) {
            if (!hex) return null;
            let h = hex.trim();
            if (!h.startsWith('#')) h = '#' + h;
            if (h.length === 4) {
                h = '#' + h[1] + h[1] + h[2] + h[2] + h[3] + h[3];
            }
            if (!/^#[0-9a-fA-F]{6}$/.test(h)) return null;
            return h.toLowerCase();
        }

        function cssColorToHex(val) {
            if (!val) return null;
            const v = val.trim().toLowerCase();
            if (!v) return null;
            if (v === 'black') return '#000000';
            if (v === 'white') return '#ffffff';
            if (v === 'gray' || v === 'grey') return '#808080';
            const rgbMatch = v.match(/^rgba?\(([^)]+)\)/);
            if (rgbMatch) {
                const parts = rgbMatch[1].split(',').map(p => parseFloat(p.trim()));
                if (parts.length >= 3 && parts.every(n => Number.isFinite(n))) {
                    return rgbToHex(parts[0], parts[1], parts[2]);
                }
            }
            const hex = normalizeHexColor(v);
            if (hex) return hex;
            return null;
        }

        function colorBrightness(hex) {
            const rgb = hexToRgb(hex);
            if (!rgb) return null;
            return (rgb.r + rgb.g + rgb.b) / (255 * 3); // 0..1 simple average
        }

        function isNeutralHex(hex) {
            const rgb = hexToRgb(hex);
            if (!rgb) return false;
            const max = Math.max(rgb.r, rgb.g, rgb.b);
            const min = Math.min(rgb.r, rgb.g, rgb.b);
            return (max - min) <= 2; // treat near-equal channels as gray
        }

        function colorInPalette(hex, palette) {
            if (!palette) return false;
            const norm = normalizeHexColor(hex);
            return Object.values(palette).some(c => normalizeHexColor(c) === norm);
        }

        function closestPaletteByBrightness(hex, palette) {
            const norm = normalizeHexColor(hex);
            if (!norm || !palette) return null;
            const targetB = colorBrightness(norm);
            if (targetB === null) return null;
            let best = null;
            let bestDiff = Infinity;
            Object.values(palette).forEach(val => {
                const b = colorBrightness(val);
                if (b === null) return;
                const diff = Math.abs(b - targetB);
                if (diff < bestDiff) {
                    bestDiff = diff;
                    best = val;
                }
            });
            return best;
        }

        async function maybeApplyAccentPaletteToElements() {
            const palette = coverColorPalette();
            (publicationCoverEditor.state.elements || []).forEach(el => applyCoverElementColorRules(el, palette));
            publicationCoverEditor.colorsAdjusted = true;
        }

        async function evaluateCoverExpression(rawText) {
            const text = (rawText || '').toString();
            if (!text.includes('{')) return text;
            try {
                if (typeof evalExpressions === 'function') {
                    const result = await evalExpressions(null, 'cover dialog text', text, true);
                    return result ?? text;
                }
                if (typeof evalExpressionsSync === 'function') {
                    return evalExpressionsSync(null, 'cover dialog text', text) ?? text;
                }
            } catch (err) {
                console.warn('cover text evaluation failed', err);
            }
            return text;
        }

        async function applyCoverTextFromDialog(options = {}) {
            const sessionIsCurrent = publicationCoverEditor.sessionGuard();
            const isCurrent = () => sessionIsCurrent() && !options.signal?.aborted;
            const elements = options.elements || publicationCoverEditor.state.elements;
            const values = options.values;
            const evaluate = options.evaluateText || evaluateCoverExpression;
            const rawTitle = String(values?.title ?? (getElementValue('modal_yamlTitle') || fullYamlObjectForModal?.cover?.title || '')).trim();
            const rawSubtitle = String(values?.subtitle ?? (getElementValue('modal_yamlSubtitle') || fullYamlObjectForModal?.cover?.subtitle || '')).trim();
            const rawFirm = String(values?.firm ?? getElementValue('modal_yamlFirm')).trim();
            const rawDate = String(values?.date ?? (getElementValue('modal_yamlDate') || fullYamlObjectForModal?.cover?.date || '')).trim();
            const rawByline = String(values?.byline ?? (
                getElementValue('modal_yamlAuthorPreview') ||
                fullYamlObjectForModal?.author_byline ||
                fullYamlObjectForModal?.byline ||
                fullYamlObjectForModal?.cover?.byline ||
                ''
            )).trim();
            const rawAuthor = String(values?.author ?? (getElementValue('modal_yamlAuthor') || fullYamlObjectForModal?.author || '')).trim();
            const rawPosition = String(values?.position ?? (getElementValue('modal_yamlAuthorPosition') || fullYamlObjectForModal?.author_position || '')).trim();
            const [title, subtitle, firm, date, byline, author, position] = await Promise.all([
                evaluate(rawTitle),
                evaluate(rawSubtitle),
                evaluate(rawFirm),
                evaluate(rawDate),
                evaluate(rawByline),
                evaluate(rawAuthor),
                evaluate(rawPosition)
            ]);
            if (!isCurrent()) return;
            const map = {
                title,
                subtitle,
                firm,
                date,
                byline,
                author,
                position
            };
            const groupUpdates = await Promise.all(elements
                .filter(el => el?.type === 'group' && el.groupSvg)
                .map(async el => {
                    const doc = new DOMParser().parseFromString(el.groupSvg, 'image/svg+xml');
                    if (doc.querySelector('parsererror')) throw new Error(`Invalid SVG artwork for group ${el.id}`);
                    await Promise.all(Array.from(doc.querySelectorAll('text')).map(async node => {
                        restoreCoverGroupTemplateText(node);
                        const raw = node.textContent || '';
                        const field = coverFieldKey(node.getAttribute('data-name') || node.getAttribute('id'));
                        const key = Object.keys(map).find(key => field === key || coverPlaceholderMatch(raw, key));
                        const text = key ? map[key] : await evaluate(raw);
                        if ((!text && !options.allowEmpty && key !== 'firm') || text === raw) return;
                        if (!node.hasAttribute('data-cover-template-node')) {
                            node.setAttribute('data-cover-template-node', new XMLSerializer().serializeToString(node));
                        }
                        const spans = Array.from(node.querySelectorAll('tspan'));
                        if (spans.length) {
                            spans[0].textContent = text;
                            spans.slice(1).forEach(span => { span.textContent = ''; });
                        } else {
                            node.textContent = text;
                        }
                    }));
                    return { el, svg: new XMLSerializer().serializeToString(doc.documentElement) };
                }));
            if (!isCurrent()) return;
            const expressionUpdates = await Promise.all(elements
                .filter(el => el?.type === 'text' && !el.textOverride)
                .map(async el => {
                    const field = el.field || coverFieldKey(el.displayId || el.id);
                    const source = coverTemplatePlaceholder(el) ?? el.originalText ?? el.text;
                    if (typeof source !== 'string' || !source.includes('{') || coverPlaceholderMatch(source, field) ||
                        !findBalancedExpressions(source).some(expression => !expression.isIncomplete)) return null;
                    return { el, text: await evaluate(source) };
                }));
            if (!isCurrent()) return;
            const expressionText = new Map(expressionUpdates.filter(Boolean).map(({ el, text }) => [el, text]));
            groupUpdates.forEach(({ el, svg }) => { el.resolvedGroupSvg = svg; });

            elements.forEach(el => {
                if (el?.type !== 'text') return;
                if (el.templatePlaceholder == null) {
                    const placeholder = coverTemplatePlaceholder(el);
                    if (placeholder !== null) el.templatePlaceholder = placeholder;
                }
                if (el.textOverride && (el.text || '').trim()) return;
                el.textOverride = false;
                if (expressionText.has(el)) {
                    el.text = expressionText.get(el);
                    return;
                }
                if (!(el.text || '').trim() && el.originalText != null) el.text = el.originalText;
                const key = el.field || coverFieldKey(el.displayId || el.id);
                const mapped = map[key];
                if (mapped || ((options.allowEmpty || key === 'firm') && Object.prototype.hasOwnProperty.call(map, key))) {
                    // Line breaks typed into the Text box survive while the wording still matches the value.
                    const words = text => (text || '').replace(/\s+/g, ' ').trim();
                    if (words(el.text) !== words(mapped)) el.text = mapped;
                    return;
                }
                if (map.byline && coverPlaceholderMatch(el.text, 'byline')) {
                    el.text = map.byline;
                }
            });
        }

        async function prepareRuntimeCoverPatches(svgDoc, values, evaluateText, accentColor, options = {}) {
            if (!svgDoc?.documentElement || svgDoc.documentElement.localName !== 'svg' ||
                svgDoc.querySelector('parsererror') || typeof evaluateText !== 'function') {
                throw new Error('The saved cover SVG is invalid.');
            }
            const overlays = svgDoc.querySelectorAll('#hoakit-overlays');
            if (overlays.length !== 1 || overlays[0] === svgDoc.documentElement) {
                throw new Error('The cover needs one editable overlay. Save it again in Cover Builder.');
            }
            const overlay = overlays[0];
            const pathOf = node => {
                const path = [];
                while (node !== svgDoc.documentElement) {
                    if (!node.parentElement) throw new Error('Invalid cover text location.');
                    path.unshift(Array.from(node.parentElement.children).indexOf(node));
                    node = node.parentElement;
                }
                return path;
            };
            const expected = new Map(Array.from(overlay.querySelectorAll('text')).map(node => {
                const path = pathOf(node);
                node.setAttribute('data-runtime-cover-path', JSON.stringify(path));
                return [JSON.stringify(path), node.parentElement === overlay];
            }));

            if (svgDoc.querySelector('script, foreignObject, iframe, object, embed, animate, animateTransform, set')) {
                throw new Error('The cover contains unsupported active artwork.');
            }
            const checkCss = value => {
                if (/@import|\\/i.test(value)) throw new Error('The cover contains an unsupported stylesheet.');
                for (const match of value.matchAll(/url\s*\(\s*(['"]?)(.*?)\1\s*\)/gi)) {
                    if (!match[2].trim().startsWith('#')) throw new Error('The cover contains an external style resource.');
                }
            };
            svgDoc.querySelectorAll('*').forEach(node => {
                Array.from(node.attributes).forEach(attribute => {
                    if (/^on/i.test(attribute.localName)) throw new Error('The cover contains an active event handler.');
                    if (attribute.localName === 'base' && attribute.namespaceURI === 'http://www.w3.org/XML/1998/namespace') {
                        node.removeAttributeNode(attribute);
                        return;
                    }
                    if (attribute.localName === 'href') {
                        if (node.localName === 'image') {
                            node.removeAttributeNode(attribute);
                        } else if (attribute.value && !attribute.value.startsWith('#')) {
                            throw new Error('The cover contains an external artwork reference.');
                        }
                    }
                    if (!attribute.name.startsWith('data-') && attribute.localName !== 'href') checkCss(attribute.value);
                });
                if (node.localName === 'style') checkCss(node.textContent || '');
            });

            publicationCoverEditor.runtimeCoverPalette = buildAccentPalette(accentColor || ACCENT_DEFAULT);
            let elements = extractOverlayElements(svgDoc, 'runtime cover', { preserveColors: !!options.templateMode });
            if (options.templateMode) elements = coverElementsForTemplate(elements);
            publicationCoverEditor.state.elements = elements;
            if (!options.templateMode) await applyCoverTextFromDialog({ values, evaluateText, allowEmpty: true });
            await ensureCoverFontsLoaded(elements);

            const patches = [];
            const emitted = new Set();
            const add = (path, patch) => {
                if (!expected.has(path) || emitted.has(path)) throw new Error('Cover text no longer matches its saved design.');
                emitted.add(path);
                patches.push({ path: JSON.parse(path), ...patch });
            };
            for (const el of elements) {
                if (el.type === 'text') {
                    const node = Array.from(overlay.children).find(child => child.getAttribute('id') === el.svgId);
                    const path = node?.getAttribute('data-runtime-cover-path');
                    if (!path || !expected.get(path)) throw new Error('The cover text layout needs to be saved again.');
                    const text = createCoverTextSvgElement(el, svgDoc);
                    if (el.visible === false) text.setAttribute('opacity', '0');
                    let rules = null;
                    if (el.fitMode === 'sandwich') {
                        if (node.nextElementSibling?.getAttribute('data-cover-sandwich') !== '1') {
                            throw new Error('The sandwich borders are missing. Save the cover again.');
                        }
                        rules = createCoverSandwichRules(el, text, svgDoc);
                    }
                    Array.from(text.attributes).forEach(attribute => {
                        if (attribute.name === 'id' || attribute.name.startsWith('data-')) text.removeAttributeNode(attribute);
                    });
                    const patch = { text_svg: new XMLSerializer().serializeToString(text) };
                    if (rules) {
                        const lines = rules.querySelectorAll('line');
                        patch.sandwich = ['x1', 'x2', 'y1', 'stroke-width'].map(name =>
                            Number(lines[0].getAttribute(name)));
                        patch.sandwich.push(Number(lines[1].getAttribute('y1')));
                    }
                    if (options.templateMode) {
                        patch.template_text = String(el.text ?? '');
                        patch.template_placeholder = coverTemplatePlaceholder(el);
                    }
                    add(path, patch);
                } else if (el.type === 'group' && el.groupSvg) {
                    const group = new DOMParser().parseFromString(el.resolvedGroupSvg || el.groupSvg, 'image/svg+xml');
                    if (group.querySelector('parsererror')) throw new Error('Invalid grouped cover artwork.');
                    group.querySelectorAll('text[data-runtime-cover-path]').forEach(node =>
                        add(node.getAttribute('data-runtime-cover-path'), { group_text: node.textContent || '' }));
                }
            }
            if (emitted.size !== expected.size) throw new Error('Some cover text could not be prepared. Save the cover again.');
            return patches;
        }

        async function prepareReusableCoverPatches(svgDoc, accentColor) {
            return prepareRuntimeCoverPatches(svgDoc, {}, async text => text, accentColor, { templateMode: true });
        }

        function renderCoverColorSwatches() {
            const wrap = publicationCoverEditor.element('coverColorSwatches');
            if (!wrap) return;
            const palette = buildAccentPalette(getElementValue('modal_accentColor') || ACCENT_DEFAULT);
            const primaryId = Array.isArray(publicationCoverEditor.state.selectedIds) ? publicationCoverEditor.state.selectedIds[0] : publicationCoverEditor.state.selectedId;
            const selEl = publicationCoverEditor.state.elements?.find(e => e.id === primaryId);
            const mode = (publicationCoverEditor.state.colorMode === 'stroke') ? 'stroke' : 'fill';
            const currentRule = parseCoverColorName(selEl?.displayId || selEl?.id).rules[mode] ||
                selEl?.inheritedColorRules?.[mode];
            const currentRaw = mode === 'stroke' ? (selEl?.stroke ?? '') : (selEl?.color ?? '');
            const currentColor = normalizeHexColor(currentRaw) || cssColorToHex(currentRaw);
            const currentIsNone = !currentRaw || ['transparent', 'none'].includes((currentRaw || '').toLowerCase());
            const keys = ['accent-darkest', 'accent-darker', 'accent-dark', 'accent-medium', 'accent', 'accent-light', 'accent-lighter', 'accent-lightest'];
            const swatchHtml = keys.map(k => {
                const val = palette?.[k] || '';
                const title = k.replace('accent-', '').replace('-', ' ');
                const isSelected = currentRule === k;
                const border = isSelected ? '2px solid #222' : '1px solid #ccc';
                const shadow = isSelected ? '0 0 0 2px #ddd' : 'none';
                return `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${border}; box-shadow:${shadow}; background:${val};" title="${title}" onclick="HOACoverEditor.forElement(this).actions.selectCoverColorSwatch('${val}', false, '${k}')"></button>`;
            });
            const noneBorder = currentIsNone ? '2px solid #222' : '1px solid #ccc';
            const noneShadow = currentIsNone ? '0 0 0 2px #ddd' : 'none';
            const noFill = `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${noneBorder}; box-shadow:${noneShadow}; background:#fff; background-image:linear-gradient(135deg, transparent 45%, #d00 45%, #d00 55%, transparent 55%);" title="No fill" onclick="HOACoverEditor.forElement(this).actions.selectCoverColorSwatch('transparent', true)"></button>`;
            const blackNorm = normalizeHexColor('#000000');
            const whiteNorm = normalizeHexColor('#ffffff');
            const blackSelected = (!currentRule || currentRule === 'hex-000000') && blackNorm === currentColor;
            const whiteSelected = (!currentRule || currentRule === 'hex-ffffff') && whiteNorm === currentColor;
            const blackBtn = `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${blackSelected ? '2px solid #222' : '1px solid #ccc'}; box-shadow:${blackSelected ? '0 0 0 2px #ddd' : 'none'}; background:#000;" title="black" onclick="HOACoverEditor.forElement(this).actions.selectCoverColorSwatch('#000000')"></button>`;
            const whiteBtn = `<button type="button" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; border:${whiteSelected ? '2px solid #222' : '1px solid #ccc'}; box-shadow:${whiteSelected ? '0 0 0 2px #ddd' : 'none'}; background:#fff;" title="white" onclick="HOACoverEditor.forElement(this).actions.selectCoverColorSwatch('#ffffff')"></button>`;
            const divider = `<div style="width:1px; height:22px; background:#ccc; margin:0 4px;"></div>`;
            wrap.innerHTML = [blackBtn, whiteBtn, noFill, divider, ...swatchHtml].join('');
        }

        function selectCoverColorSwatch(val, isNone = false, paletteKey = null) {
            const mode = (publicationCoverEditor.state.colorMode === 'stroke') ? 'stroke' : 'fill';
            const targetVal = isNone ? 'transparent' : val;
            const inp = publicationCoverEditor.element('coverInputColor');
            if (inp) {
                if (isNone) {
                    inp.value = '#ffffff';
                } else if (val) {
                    inp.value = val;
                }
            }
            syncCoverHexField(targetVal);
            updateCoverElementField(mode === 'stroke' ? 'stroke' : 'color', targetVal, paletteKey);
            renderCoverColorSwatches();
        }

        function handleCoverColorInputChange(val) {
            const mode = (publicationCoverEditor.state.colorMode === 'stroke') ? 'stroke' : 'fill';
            syncCoverHexField(val);
            updateCoverElementField(mode === 'stroke' ? 'stroke' : 'color', val);
            renderCoverColorSwatches();
        }

        // The native color picker shows RGB in some browsers, so the hex value is shown and editable beside it.
        function syncCoverHexField(val) {
            const field = publicationCoverEditor.element('coverInputColorHex');
            if (!field) return;
            const none = !val || ['transparent', 'none'].includes(String(val).trim().toLowerCase());
            const hex = none ? null : cssColorToHex(String(val));
            field.value = hex ? hex.toUpperCase() : '';
            field.placeholder = none ? 'None' : '#RRGGBB';
            field.classList.remove('is-invalid');
        }

        function handleCoverHexInputChange(field) {
            if (!field) return;
            const typed = field.value.trim();
            const hex = /^#?([0-9a-f]{3}|[0-9a-f]{6})$/i.test(typed) ? normalizeHexColor(typed) : null;
            if (!hex) {
                // Keep the typing so it can be corrected; the swatch and element are unchanged.
                field.classList.add('is-invalid');
                return;
            }
            const inp = publicationCoverEditor.element('coverInputColor');
            if (inp) inp.value = hex;
            // Return applies the color and leaving the field fires change again; apply (and add an undo step) once.
            const key = publicationCoverEditor.state.colorMode === 'stroke' ? 'stroke' : 'color';
            const ids = publicationCoverEditor.state.selectedIds?.length ? publicationCoverEditor.state.selectedIds :
                (publicationCoverEditor.state.selectedId ? [publicationCoverEditor.state.selectedId] : []);
            const targets = publicationCoverEditor.state.elements.filter(el => ids.includes(el.id));
            if (targets.length && targets.every(el => cssColorToHex(String(el[key] || '')) === hex &&
                parseCoverColorName(el.displayId || el.id).rules[key === 'color' ? 'fill' : 'stroke'] === `hex-${hex.slice(1)}`)) {
                syncCoverHexField(hex);
                return;
            }
            handleCoverColorInputChange(hex);
        }

        function setCoverColorMode(mode) {
            const next = mode === 'stroke' ? 'stroke' : 'fill';
            publicationCoverEditor.state.colorMode = next;
            updateCoverColorModeUI();
            syncCoverElementControls();
        }

        function updateCoverColorModeUI() {
            const mode = (publicationCoverEditor.state.colorMode === 'stroke') ? 'stroke' : 'fill';
            const fillBtn = publicationCoverEditor.element('coverColorModeFill');
            const strokeBtn = publicationCoverEditor.element('coverColorModeStroke');
            if (fillBtn) {
                fillBtn.classList.toggle('btn-primary', mode === 'fill');
                fillBtn.classList.toggle('btn-light', mode !== 'fill');
            }
            if (strokeBtn) {
                strokeBtn.classList.toggle('btn-primary', mode === 'stroke');
                strokeBtn.classList.toggle('btn-light', mode !== 'stroke');
            }
        }

        function clearCoverSelection() {
            publicationCoverEditor.state.selectedIds = [];
            publicationCoverEditor.state.selectedId = '';
            syncCoverElementControls();
            renderCoverOverlay(publicationCoverEditor.state.background);
        }

        function handleCoverBackgroundClick(evt) {
            // If we have a background photo proxy, select it when clicking the open background
            if (!evt || evt.target?.id === 'coverBuilderOverlaySvg') {
                const proxy = (publicationCoverEditor.state.elements || []).find(e => e.isBackgroundProxy);
                if (proxy) {
                    if (window?.HOA_CONFIG?.debug) {
                        console.debug('cover background click -> select proxy', {
                            proxyId: proxy.id,
                            x: proxy.x,
                            y: proxy.y,
                            w: proxy.width,
                            h: proxy.height,
                            photoHref: publicationCoverEditor.state.photoHref || proxy.imagePath || ''
                        });
                    }
                    publicationCoverEditor.state.selectedIds = [proxy.id];
                    publicationCoverEditor.state.selectedId = proxy.id;
                    renderCoverElementList();
                    if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
                    return;
                }
                clearCoverSelection();
            }
        }

        async function loadCoverTemplateBackground(url, accentHex = null) {
            const isCurrent = publicationCoverEditor.sessionGuard();
            if (!url) return null;
            const isSvg = isSvgCoverUrl(url);
            if (!isSvg && publicationCoverEditor.templateCache.has(url)) return publicationCoverEditor.templateCache.get(url);
            // For SVG, skip cache to avoid stale rendering issues

            if (isSvg) {
                try {
                    // Revalidate so a design re-exported while the dialog is open is never read from the HTTP cache.
                    const resp = await hoaFetch(url, {
                        credentials: 'same-origin',
                        cache: 'no-cache'
                    });
                    if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                    const text = await resp.text();
                    if (!isCurrent()) return null;
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(text, 'image/svg+xml');
                    normalizeCoverSvgNames(doc);
                    const svgEl = doc.documentElement;
                    const vb = svgEl.getAttribute('viewBox');
                    let width = parseFloat(svgEl.getAttribute('width')) || 1000;
                    let height = parseFloat(svgEl.getAttribute('height')) || 1300;
                    if (vb) {
                        const parts = vb.split(/\s+/).map(parseFloat);
                        if (parts.length === 4) {
                            width = parts[2];
                            height = parts[3];
                        }
                    }
                    // Normalize linked image hrefs to absolute URLs so previews render reliably
                    const baseForSvg = url;
                    const imageNodes = Array.from(doc.querySelectorAll('image, image[xlink\\:href], image[*|href]'));
                    let firstImageDataUrl = null;
                    let firstImageAbsHref = null;
                    if (window?.HOA_CONFIG?.debug) {
                        console.debug('cover template images found', {
                            count: imageNodes.length,
                            hrefs: imageNodes.slice(0, 3).map(img => ({
                                href: img.getAttribute('href'),
                                xlink: img.getAttribute('xlink:href'),
                                ns: img.getAttributeNS('http://www.w3.org/1999/xlink', 'href')
                            }))
                        });
                    }

                    for (const img of imageNodes) {
                        const href = img.getAttribute('href') || img.getAttribute('xlink:href') || img.getAttributeNS('http://www.w3.org/1999/xlink', 'href');
                        if (href && !href.startsWith('data:')) {
                            try {
                                const absBase = hoaRequestUrl(resolveDocumentCoverAssetUrl(new URL(href, baseForSvg).toString()));
                                const candidates = [absBase];
                                // Some assets are stored with literal "%20" in filename; browser decodes %20 to spaces.
                                // Try an escaped-percent variant to address files literally named with "%20".
                                if (absBase.includes('%20')) {
                                    candidates.push(absBase.replace(/%20/g, '%2520'));
                                }
                                // Try a normalized URI encoding variant as a final fallback.
                                candidates.push(encodeURI(decodeURI(absBase)));

                                let resolved = absBase;
                                for (const candidate of candidates) {
                                    try {
                                        const testResp = await hoaFetch(candidate, {
                                            credentials: 'same-origin'
                                        });
                                        if (testResp.ok) {
                                            resolved = candidate;
                                            break;
                                        }
                                    } catch (_testErr) {}
                                }

                                img.setAttribute('href', resolved);
                                img.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', resolved);
                                if (!firstImageAbsHref) firstImageAbsHref = resolved;
                                if (!firstImageDataUrl && typeof toDataUrl === 'function') {
                                    try {
                                        firstImageDataUrl = await toDataUrl(resolved);
                                    } catch (_e2) {
                                        firstImageDataUrl = null;
                                    }
                                }
                            } catch (_e) {
                                // leave as-is
                            }
                        } else if (href && href.startsWith('data:') && !firstImageDataUrl) {
                            firstImageDataUrl = href;
                            firstImageAbsHref = href;
                        }
                    }

                    // If we still didn't inline the first image, try once more using the resolved absolute href
                    if (!firstImageDataUrl && firstImageAbsHref) {
                        try {
                            firstImageDataUrl = await toDataUrl(firstImageAbsHref);
                        } catch (_e3) {
                            firstImageDataUrl = null;
                        }
                    }
                    // Preserve base for relative refs and ensure xlink namespace is present
                    if (!svgEl.getAttribute('xml:base')) {
                        svgEl.setAttribute('xml:base', baseForSvg.substring(0, baseForSvg.lastIndexOf('/') + 1));
                    }
                    if (!svgEl.getAttribute('xmlns:xlink')) {
                        svgEl.setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
                    }
                    const fontFaces = extractFontFaces(doc);
                    if (fontFaces && fontFaces.length) {
                        ensureFontFacesInjected(url, fontFaces);
                    }
                    const fontFamilies = collectFontFamilies(doc);
                    ensureFallbackFontsFromFamilies(fontFamilies);

                    applyCoverSvgColorRules(doc, buildAccentPalette(accentHex || ACCENT_DEFAULT));

                    // Render from a clone with hidden template text and removed baked overlays so UI overlay toggles work
                    const renderDoc = doc.cloneNode(true);
                    renderDoc.querySelectorAll('[id], [data-name]').forEach(node => {
                        if (/-container$/i.test(parseCoverColorName(node.getAttribute('data-name') || node.id).base)) node.remove();
                    });
                    hideOriginalTemplateText(renderDoc);
                    hideOriginalTemplateShapes(renderDoc);
                    Array.from(renderDoc.querySelectorAll('#hoakit-overlays')).forEach(n => n.parentNode && n.parentNode.removeChild(n));

                    const serializer = new XMLSerializer();
                    const normalizedSvg = serializer.serializeToString(renderDoc);
                    if (!isCurrent()) return null;
                    publicationCoverEditor.originalSvgText = normalizedSvg;
                    if (window?.HOA_CONFIG?.debug) {
                        console.debug('cover template cached svg', {
                            hasText: !!publicationCoverEditor.originalSvgText,
                            length: publicationCoverEditor.originalSvgText?.length || 0,
                            sourceUrl: url
                        });
                    }
                    const svgBlob = new Blob([normalizedSvg], {
                        type: 'image/svg+xml'
                    });
                    const dataUrl = URL.createObjectURL(svgBlob);
                    const bg = {
                        dataUrl,
                        sourceUrl: url,
                        width,
                        height,
                        svgText: normalizedSvg,
                        svgDoc: doc,
                        imageDataUrl: firstImageDataUrl || null,
                        imageAbsHref: firstImageAbsHref || null,
                        fontFamilies: fontFamilies
                    };
                    return bg;
                } catch (err) {
                    console.error('Failed to load SVG cover template', err);
                    return null;
                }
            }

            if (typeof pdfjsLib === 'undefined') {
                console.warn('pdf.js not available; cannot rasterize cover template');
                return null;
            }
            try {
                const loadingTask = pdfjsLib.getDocument(url);
                const pdf = await loadingTask.promise;
                const page = await pdf.getPage(1);
                const viewport = page.getViewport({
                    scale: 1.5
                });
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                await page.render({
                    canvasContext: ctx,
                    viewport
                }).promise;
                const dataUrl = canvas.toDataURL('image/png');
                const bg = {
                    dataUrl,
                    width: viewport.width,
                    height: viewport.height
                };
                if (!isCurrent()) return null;
                publicationCoverEditor.templateCache.set(url, bg);
                return bg;
            } catch (err) {
                console.error('Failed to rasterize cover template', err);
                return null;
            }
        }

        function renderCoverHandles(el) {
            if (!el) return '';
            const size = 12;
            const x = Number(el.x) || 0;
            const y = Number(el.y) || 0;
            const w = Number(el.width) || 0;
            const h = Number(el.height) || 0;
            const handles = [{
                    k: 'nw',
                    cx: x,
                    cy: y
                },
                {
                    k: 'ne',
                    cx: x + w,
                    cy: y
                },
                {
                    k: 'sw',
                    cx: x,
                    cy: y + h
                },
                {
                    k: 'se',
                    cx: x + w,
                    cy: y + h
                }
            ];
            return handles.map(hd => `<rect x="${hd.cx - size/2}" y="${hd.cy - size/2}" width="${size}" height="${size}" fill="#fff" stroke="#007bff" stroke-width="2" rx="2" ry="2" cursor="nwse-resize" onpointerdown="HOACoverEditor.forElement(this).actions.startCoverDrag(event,'${el.id}','${hd.k}')"></rect>`).join('');
        }

        function renderCoverHandlesAtOrigin(w, h, id = '') {
            const size = 12;
            const handles = [{
                    k: 'nw',
                    cx: 0,
                    cy: 0
                },
                {
                    k: 'ne',
                    cx: w,
                    cy: 0
                },
                {
                    k: 'sw',
                    cx: 0,
                    cy: h
                },
                {
                    k: 'se',
                    cx: w,
                    cy: h
                }
            ];
            return handles.map(hd => `<rect x="${hd.cx - size/2}" y="${hd.cy - size/2}" width="${size}" height="${size}" fill="#fff" stroke="#007bff" stroke-width="2" rx="2" ry="2" cursor="nwse-resize" onpointerdown="HOACoverEditor.forElement(this).actions.startCoverDrag(event,'${id}','${hd.k}')"></rect>`).join('');
        }

        async function renderCoverTemplateCardPreview(card) {
            const host = card.querySelector('[data-cover-card-preview]');
            if (!host) return;
            const isCurrent = publicationCoverEditor.sessionGuard();
            const scratch = new HOACoverEditor();
            scratch.actions = global.HOACreateCoverEditorActions(scratch);
            let bg;
            try {
                bg = await scratch.actions.loadCoverTemplateBackground(
                    card.getAttribute('data-preview') || card.getAttribute('data-url'),
                    getElementValue('modal_accentColor') || ACCENT_DEFAULT);
                if (!bg?.svgDoc) throw new Error('Unable to load the SVG preview.');
                const elements = scratch.actions.extractOverlayElements(bg.svgDoc, 'template-card-preview');
                await ensureCoverFontsLoaded(elements);
                if (!isCurrent() || !card.isConnected) return;
                const doc = bg.svgDoc.cloneNode(true);
                normalizeFontFamiliesInDoc(doc);
                const overlay = doc.querySelector('#hoakit-overlays');
                if (overlay) {
                    elements.filter(el => el.type === 'text').forEach(el => {
                        const node = Array.from(overlay.children).find(child => child.getAttribute('id') === el.svgId);
                        if (node) {
                            const text = createCoverTextSvgElement(el, doc);
                            if (el.fitMode === 'sandwich') {
                                const oldRules = node.nextElementSibling;
                                if (oldRules?.getAttribute('data-cover-sandwich') !== '1') throw new Error('The sandwich borders are missing.');
                                oldRules.replaceWith(createCoverSandwichRules(el, text, doc));
                            }
                            node.replaceWith(text);
                        }
                    });
                }
                // Isolate Illustrator's class names while sharing the application's loaded fonts.
                const shadow = host.shadowRoot || host.attachShadow({ mode: 'open' });
                const svg = document.importNode(doc.documentElement, true);
                svg.setAttribute('width', '100%');
                svg.setAttribute('height', '100%');
                svg.style.cssText = 'display:block;width:100%;height:100%;pointer-events:none;';
                shadow.replaceChildren(svg);
                host.textContent = '';
            } catch (error) {
                console.error('Cover template card preview failed:', error);
                if (isCurrent() && card.isConnected) host.textContent = `Preview unavailable: ${error.message}`;
            } finally {
                if (bg?.dataUrl?.startsWith('blob:')) URL.revokeObjectURL(bg.dataUrl);
                scratch.dispose();
            }
        }

        function createCoverGroupSvgElement(el, doc = document) {
            const svgNS = 'http://www.w3.org/2000/svg';
            const parsed = new DOMParser().parseFromString(el.resolvedGroupSvg || el.groupSvg, 'image/svg+xml');
            if (parsed.querySelector('parsererror')) throw new Error(`Invalid SVG artwork for group ${el.id}`);
            const group = doc.createElementNS(svgNS, 'g');
            group.setAttribute('id', el.displayId || el.id || '');
            group.setAttribute('data-z', el.z ?? 0);
            group.setAttribute('data-locked', el.locked ? '1' : '0');
            group.setAttribute('opacity', el.opacity ?? 1);
            if (el.visible === false) {
                group.setAttribute('data-hidden', '1');
                group.setAttribute('opacity', '0');
            }
            const bounds = el.groupBounds;
            const x = Number(el.x) || 0;
            const y = Number(el.y) || 0;
            const w = Number(el.width) || 0;
            const h = Number(el.height) || 0;
            const sx = bounds.width ? w / bounds.width : 1;
            const sy = bounds.height ? h / bounds.height : 1;
            const positioned = doc.createElementNS(svgNS, 'g');
            positioned.setAttribute('transform',
                `translate(${x + w / 2},${y + h / 2}) rotate(${Number(el.rotation) || 0}) ` +
                `scale(${el.flipX ? -sx : sx},${el.flipY ? -sy : sy}) ` +
                `translate(${-bounds.x - bounds.width / 2},${-bounds.y - bounds.height / 2})`);
            positioned.appendChild(doc.importNode(parsed.documentElement, true));
            group.appendChild(positioned);
            writeCoverColorMetadata(group, el);
            const colorDoc = new DOMParser().parseFromString(new XMLSerializer().serializeToString(group), 'image/svg+xml');
            if (colorDoc.querySelector('parsererror')) throw new Error(`Invalid SVG artwork for group ${el.id}`);
            applyCoverSvgColorRules(colorDoc, coverColorPalette());
            return doc.importNode(colorDoc.documentElement, true);
        }

        function renderCoverElementSvg(el) {
            if (!el) return '';
            const x = Number(el.x) || 0;
            const y = Number(el.y) || 0;
            const w = Number(el.width) || 0;
            const h = Number(el.height) || 0;
            // Background proxy: don't render the actual image to avoid double-visuals; show selection/handles only
            if (el.isBackgroundProxy) {
                const isSelected = Array.isArray(publicationCoverEditor.state.selectedIds) ? publicationCoverEditor.state.selectedIds.includes(el.id) : publicationCoverEditor.state.selectedId === el.id;
                const outline = `<rect x="${x}" y="${y}" width="${Math.max(w,1)}" height="${Math.max(h,1)}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>`;
                const handles = isSelected ? renderCoverHandles(el) : '';
                const hitbox = `<rect x="${x}" y="${y}" width="${Math.max(w,1)}" height="${Math.max(h,1)}" fill="transparent" opacity="0" onpointerdown="HOACoverEditor.forElement(this).actions.startCoverDrag(event,'${el.id}','move')" onclick="HOACoverEditor.forElement(this).actions.handleCoverElementClick(event,'${el.id}')" style="pointer-events:auto;"></rect>`;
                return `<g>${hitbox}${outline}${handles}</g>`;
            }
            const color = el.color || '#000000';
            const fill = el.fill || color;
            let stroke = (el.stroke !== undefined && el.stroke !== null && el.stroke !== '') ? el.stroke : 'none';
            if (stroke === 'transparent') stroke = 'none';
            const strokeWidthRaw = Number(el.strokeWidth);
            let strokeWidth = Number.isFinite(strokeWidthRaw) ? Math.max(0, strokeWidthRaw) : (stroke === 'none' ? 0 : 1);
            // If stroke is explicitly none/transparent, force width to 0 even if a default width was carried through
            if (stroke === 'none' || stroke === 'transparent') {
                strokeWidth = 0;
            }
            const rotation = Number(el.rotation) || 0;
            const opacity = el.opacity !== undefined ? el.opacity : 1;
            const isSelected = Array.isArray(publicationCoverEditor.state.selectedIds) ? publicationCoverEditor.state.selectedIds.includes(el.id) : publicationCoverEditor.state.selectedId === el.id;
            const selStroke = isSelected ? 'stroke="#007bff" stroke-width="2"' : '';
            const click = el.id ? `onclick="HOACoverEditor.forElement(this).actions.handleCoverElementClick(event,'${el.id}')"` : '';
            const drag = el.id ? `onpointerdown="HOACoverEditor.forElement(this).actions.startCoverDrag(event,'${el.id}','move')"` : '';
            const outline = isSelected ? `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>` : '';
            const handles = isSelected ? renderCoverHandles(el) : '';
            const selOutline = `<rect x="0" y="0" width="${w}" height="${h}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>`;
            const selHandles = renderCoverHandlesAtOrigin(w, h, el.id || '');
            if (el.type === 'group' && el.groupSvg) {
                const group = createCoverGroupSvgElement(el);
                group.setAttribute('pointer-events', 'none');
                const hitbox = `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="transparent" ${drag} ${click} style="pointer-events:auto;"></rect>`;
                return `<g cursor="move">${group.outerHTML}${outline}${hitbox}${handles}</g>`;
            }
            if (el.type === 'text') {
                const text = createCoverTextSvgElement(el);
                const rules = el.fitMode === 'sandwich' ? createCoverSandwichRules(el, text) : null;
                text.removeAttribute('id');
                text.setAttribute('pointer-events', 'none');
                const hitbox = `<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="transparent" opacity="0" ${drag} ${click} style="pointer-events:auto;"></rect>`;
                // The outline, hitbox, and handles turn with rotated text so they cover what is drawn.
                const turned = rotation ? ` transform="rotate(${rotation} ${x + w / 2} ${y + h / 2})"` : '';
                return `<g cursor="move"><g${turned}>${outline}${hitbox}</g>${text.outerHTML}${rules ? rules.outerHTML : ''}<g${turned}>${handles}</g></g>`;
            }
            if (el.type === 'image' && el.imagePath) {
                const href = hoaRequestUrl(el.imagePath);
                return `<g ${drag} ${click} cursor="move">${outline}<image href="${href}" x="${x}" y="${y}" width="${w}" height="${h}" opacity="${opacity}" ${selStroke}></image>${handles}</g>`;
            }
            if (el.type === 'shape') {
                const kind = el.shape || 'rect';
                const opacityVal = opacity;
                const flipX = el.flipX ? -1 : 1;
                const flipY = el.flipY ? -1 : 1;
                const cx = x + w / 2;
                const cy = y + h / 2;
                const needTransform = (flipX !== 1 || flipY !== 1 || rotation !== 0);
                const transform = needTransform ? `transform="translate(${cx},${cy}) rotate(${rotation}) scale(${flipX},${flipY}) translate(-${cx},-${cy})"` : '';
                const selectionGroup = isSelected ? `<g transform="translate(${x},${y}) ${needTransform ? `translate(${w/2},${h/2}) rotate(${rotation}) scale(${flipX},${flipY}) translate(${-w/2},${-h/2})` : ''}">${selOutline}${selHandles}</g>` : '';
                // Consistent hitbox so shapes can be grabbed even if fills are transparent
                const hitbox = `<rect x="${x}" y="${y}" width="${Math.max(w,1)}" height="${Math.max(h,1)}" fill="transparent" opacity="0.01" ${drag} ${click} style="pointer-events:auto;"></rect>`;
                const groupAttrs = `${drag} ${click} cursor="move"`;
                if (kind === 'ellipse') {
                    return `<g ${groupAttrs}>${selectionGroup}<ellipse cx="${x + w/2}" cy="${y + h/2}" rx="${w/2}" ry="${h/2}" fill="${fill}" fill-opacity="${opacity}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacity};stroke:${stroke};" ${selStroke} ${transform}></ellipse>${hitbox}</g>`;
                }
                if (kind === 'polygon' && Array.isArray(el.points)) {
                    const pts = el.points.map(p => `${p.x},${p.y}`).join(' ');
                    return `<g ${groupAttrs}>${selectionGroup}<polygon points="${pts}" fill="${fill}" fill-opacity="${opacity}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacity};stroke:${stroke};" ${selStroke} ${transform}></polygon>${hitbox}</g>`;
                }
                if (kind === 'path' && el.pathData) {
                    const viewW = Math.max(1, Number(el.pathViewW) || Number(el.baseWidth) || w || 1);
                    const viewH = Math.max(1, Number(el.pathViewH) || Number(el.baseHeight) || h || 1);
                    const targetW = Math.max(1, w || Number(el.baseWidth) || viewW);
                    const targetH = Math.max(1, h || Number(el.baseHeight) || viewH);
                    const scaleX = targetW / viewW;
                    const scaleY = targetH / viewH;
                    const fx = el.flipX ? -1 : 1;
                    const fy = el.flipY ? -1 : 1;
                    const rot = Number(el.rotation) || 0;
                    const centerX = targetW / 2;
                    const centerY = targetH / 2;
                    const offX = Number(el.pathOffsetX) || 0;
                    const offY = Number(el.pathOffsetY) || 0;
                    if (window?.HOA_CONFIG?.debug) {
                        console.debug('cover path render', {
                            id: el.id,
                            viewW,
                            viewH,
                            targetW,
                            targetH,
                            scaleX,
                            scaleY,
                            flipX: !!el.flipX,
                            flipY: !!el.flipY,
                            rotation: rot,
                            offX,
                            offY,
                            x,
                            y
                        });
                    }
                    const pathTransform = `translate(${x},${y}) translate(${centerX},${centerY}) rotate(${rot}) translate(${-centerX},${-centerY}) scale(${scaleX * fx},${scaleY * fy}) translate(${-offX},${-offY})`;
                    // Keep selection aligned to final size without re-scaling: translate+rotate only
                    const selTransform = rot !== 0 ? `translate(${x},${y}) translate(${targetW/2},${targetH/2}) rotate(${rot}) translate(-${targetW/2},-${targetH/2})` : `translate(${x},${y})`;
                    const selectionGroup = isSelected ? `<g transform="${selTransform}">${selOutline}${selHandles}</g>` : '';
                    // Render anchored to element top-left: translate to (x,y), rotate around element center, then scale path from its bbox origin
                    return `<g ${groupAttrs}>${selectionGroup}<g transform="${pathTransform}"><path d="${el.pathData}" fill="${fill}" fill-opacity="${opacityVal}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacityVal};stroke:${stroke};" ${selStroke}></path></g>${hitbox}</g>`;
                }
                if (kind === 'line') {
                    const lx1 = Number.isFinite(el.x1) ? el.x1 : x;
                    const ly1 = Number.isFinite(el.y1) ? el.y1 : y;
                    let lx2 = Number.isFinite(el.x2) ? el.x2 : (x + w);
                    let ly2 = Number.isFinite(el.y2) ? el.y2 : (y + h);
                    if (Math.abs(ly2 - ly1) < 0.5) ly2 = ly1; // keep horizontal when nearly horizontal
                    // Derive bbox from endpoints to keep selection/hitbox aligned
                    const minX = Math.min(lx1, lx2);
                    const minY = Math.min(ly1, ly2);
                    const lineW = Math.max(1, Math.abs(lx2 - lx1));
                    const lineH = Math.max(1, Math.abs(ly2 - ly1));
                    // If a transform matrix exists on the original SVG node, bake it in (lines should have no rotation in cover elements)
                    el.x = minX;
                    el.y = minY;
                    el.width = lineW;
                    el.height = lineH;
                    const selOutlineLine = `<rect x="0" y="0" width="${lineW}" height="${lineH}" fill="none" stroke="#007bff" stroke-width="2" stroke-dasharray="4 3" pointer-events="none"></rect>`;
                    const selHandlesLine = renderCoverHandlesAtOrigin(lineW, lineH, el.id || '');
                    const selectionGroupLine = isSelected ? `<g transform="translate(${minX},${minY})">${selOutlineLine}${selHandlesLine}</g>` : '';
                    return `<g ${groupAttrs}>${selectionGroupLine}<line x1="${lx1}" y1="${ly1}" x2="${lx2}" y2="${ly2}" stroke="${stroke}" stroke-width="${strokeWidth}" ${selStroke} ${transform} stroke-linecap="round" fill="none"></line>${hitbox}</g>`;
                }
                return `<g ${groupAttrs}>${selectionGroup}<rect x="${x}" y="${y}" width="${w}" height="${h}" fill="${fill}" fill-opacity="${opacity}" stroke="${stroke}" stroke-width="${strokeWidth}" style="fill:${fill};fill-opacity:${opacity};stroke:${stroke};" ${selStroke} ${transform}></rect>${hitbox}</g>`;
            }
            return '';
        }

        function handleCoverElementClick(evt, id) {
            if (!id) return;
            evt?.stopPropagation();
            const multi = evt && (evt.metaKey || evt.ctrlKey || evt.shiftKey);

            async function toDataUrl(href) {
                const resp = await hoaFetch(href, {
                    credentials: 'same-origin'
                });
                if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
                const blob = await resp.blob();
                return await new Promise((resolve, reject) => {
                    const reader = new FileReader();
                    reader.onerror = () => reject(new Error('FileReader error'));
                    reader.onload = () => resolve(reader.result);
                    reader.readAsDataURL(blob);
                });
            }
            const selTarget = publicationCoverEditor.state.elements.find(e => e.id === id);
            if (selTarget && selTarget.locked) return; // locked elements are not selectable

            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) ? [...publicationCoverEditor.state.selectedIds] : [];
            if (publicationCoverEditor.drag.moved) {
                // The click following a drag must not collapse or toggle the moved selection.
                if (!ids.includes(id)) ids.push(id);
                publicationCoverEditor.state.selectedIds = ids;
            } else if (multi) {
                if (ids.includes(id)) {
                    // toggle off
                    const next = ids.filter(x => x !== id);
                    publicationCoverEditor.state.selectedIds = next.length ? next : [id];
                } else {
                    ids.push(id);
                    publicationCoverEditor.state.selectedIds = ids;
                }
            } else {
                publicationCoverEditor.state.selectedIds = [id];
            }
            // In the preview Shift adds a single element (elements there have no order); a later Shift-click in the
            // Elements list extends a range from here.
            publicationCoverEditor.selectionAnchor = id;
            publicationCoverEditor.state.selectedId = publicationCoverEditor.state.selectedIds[0];
            // Keep photoFrame synced to background proxy when it is selected so its coords are preserved
            const selEl = publicationCoverEditor.state.elements.find(e => e.id === publicationCoverEditor.state.selectedId);
            if (selEl && selEl.isBackgroundProxy) {
                const beforeProxy = {
                    x: selEl.x,
                    y: selEl.y,
                    w: selEl.width,
                    h: selEl.height
                };
                const beforeFrame = publicationCoverEditor.state.photoFrame ? {
                    x: publicationCoverEditor.state.photoFrame.x,
                    y: publicationCoverEditor.state.photoFrame.y,
                    w: publicationCoverEditor.state.photoFrame.width,
                    h: publicationCoverEditor.state.photoFrame.height
                } : null;
                // If the frame is missing or zeroed, re-hydrate from the SVG before syncing
                const frame = publicationCoverEditor.state.photoFrame;
                const needsHydrate = !frame || !Number.isFinite(frame.x) || !Number.isFinite(frame.y) || !Number.isFinite(frame.width) || frame.width === 0 || !Number.isFinite(frame.height) || frame.height === 0;
                let updatedFrame = false;
                if (needsHydrate) {
                    const hydrated = hydratePhotoFrameFromSvg();
                    if (hydrated) {
                        selEl.x = hydrated.x;
                        selEl.y = hydrated.y;
                        selEl.width = hydrated.width;
                        selEl.height = hydrated.height;
                        selEl.baseWidth = hydrated.intrinsicWidth || hydrated.width;
                        selEl.baseHeight = hydrated.intrinsicHeight || hydrated.height;
                        updatedFrame = true;
                    }
                }
                syncPhotoFrameFromProxy(selEl);
                // Do NOT rebuild background on simple selection; rebuild happens on drag/change-photo.
                const afterProxy = {
                    x: selEl.x,
                    y: selEl.y,
                    w: selEl.width,
                    h: selEl.height
                };
                const afterFrame = publicationCoverEditor.state.photoFrame ? {
                    x: publicationCoverEditor.state.photoFrame.x,
                    y: publicationCoverEditor.state.photoFrame.y,
                    w: publicationCoverEditor.state.photoFrame.width,
                    h: publicationCoverEditor.state.photoFrame.height
                } : null;
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover background click position', {
                        updatedFrame,
                        beforeProxy,
                        afterProxy,
                        beforeFrame,
                        afterFrame,
                        photoHref: publicationCoverEditor.state.photoHref || '',
                        bgVersion: publicationCoverEditor.state.background?.version || 0
                    });
                }
            }
            renderCoverElementList();
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
        }

        function getCoverPointerCoords(evt) {
            const svg = publicationCoverEditor.element('coverBuilderOverlaySvg');
            if (!svg || !svg.viewBox) return null;
            const rect = svg.getBoundingClientRect();
            const vb = svg.viewBox.baseVal;
            const x = ((evt.clientX - rect.left) / rect.width) * vb.width;
            const y = ((evt.clientY - rect.top) / rect.height) * vb.height;
            return {
                x,
                y
            };
        }

        function startCoverDrag(evt, id, mode = 'move') {
            const el = publicationCoverEditor.state.elements.find(e => e.id === id);
            if (!el) return;
            if (el.locked) {
                return;
            }
            // If background proxy lacks size, hydrate from frame/SVG or fallback to bg dimensions to enable drag
            if (el.isBackgroundProxy && (!Number.isFinite(el.width) || el.width === 0 || !Number.isFinite(el.height) || el.height === 0)) {
                const hydrated = hydratePhotoFrameFromSvg();
                const frame = hydrated || publicationCoverEditor.state.photoFrame;
                const bg = publicationCoverEditor.state.background;
                const w = frame && Number.isFinite(frame.width) && frame.width > 0 ? frame.width : (bg?.width || 800);
                const h = frame && Number.isFinite(frame.height) && frame.height > 0 ? frame.height : (bg?.height || 1100);
                el.x = frame && Number.isFinite(frame.x) ? frame.x : 0;
                el.y = frame && Number.isFinite(frame.y) ? frame.y : 0;
                el.width = w;
                el.height = h;
                el.baseWidth = el.baseWidth || w;
                el.baseHeight = el.baseHeight || h;
            }

            const pos = getCoverPointerCoords(evt);
            if (!pos) return;
            // Capture pre-drag state to allow multiple undo steps
            pushCoverHistory();
            // A Shift-, Command-, or Control-click adds or removes the element in handleCoverElementClick, which runs
            // after this; replacing the selection here would discard the elements already selected.
            const selectedIds = publicationCoverEditor.state.selectedIds || [];
            if (!(evt.shiftKey || evt.metaKey || evt.ctrlKey) && !(mode === 'move' && selectedIds.includes(id))) {
                publicationCoverEditor.state.selectedIds = [id];
                publicationCoverEditor.state.selectedId = id;
            }
            const moveIds = mode === 'move' && selectedIds.includes(id) ? selectedIds : [id];
            publicationCoverEditor.drag.moveOrigins = publicationCoverEditor.state.elements
                .filter(element => moveIds.includes(element.id) && !element.locked)
                .map(element => ({
                    id: element.id,
                    x: Number(element.x) || 0,
                    y: Number(element.y) || 0,
                    x1: Number.isFinite(element.x1) ? element.x1 : 0,
                    y1: Number.isFinite(element.y1) ? element.y1 : 0,
                    x2: Number.isFinite(element.x2) ? element.x2 : 0,
                    y2: Number.isFinite(element.y2) ? element.y2 : 0,
                    points: Array.isArray(element.points) ? element.points.map(point => ({ ...point })) : null
                }));
            publicationCoverEditor.drag.active = true;
            publicationCoverEditor.drag.id = id;
            publicationCoverEditor.drag.mode = mode;
            publicationCoverEditor.drag.startX = pos.x;
            publicationCoverEditor.drag.startY = pos.y;
            publicationCoverEditor.drag.origX = Number(el.x) || 0;
            publicationCoverEditor.drag.origY = Number(el.y) || 0;
            publicationCoverEditor.drag.origW = Number(el.width) || Number(el.baseWidth) || Number(el.pathViewW) || 0;
            publicationCoverEditor.drag.origH = Number(el.height) || Number(el.baseHeight) || Number(el.pathViewH) || 0;
            publicationCoverEditor.drag.origX1 = Number.isFinite(el.x1) ? el.x1 : null;
            publicationCoverEditor.drag.origY1 = Number.isFinite(el.y1) ? el.y1 : null;
            publicationCoverEditor.drag.origX2 = Number.isFinite(el.x2) ? el.x2 : null;
            publicationCoverEditor.drag.origY2 = Number.isFinite(el.y2) ? el.y2 : null;
            publicationCoverEditor.drag.origPoints = Array.isArray(el.points) ? el.points.map(p => ({
                x: Number(p.x) || 0,
                y: Number(p.y) || 0
            })) : null;
            publicationCoverEditor.drag.axisLock = null; // 'x' or 'y' when modifier-constrained
            publicationCoverEditor.drag.moved = false;
            evt.stopPropagation();
            evt.preventDefault();
        }

        function handleCoverPointerMove(evt) {
            if (!publicationCoverEditor.drag.active) return;
            const el = publicationCoverEditor.state.elements.find(e => e.id === publicationCoverEditor.drag.id);
            if (!el || el.locked) return;
            ensureCoverElementBases(el);
            const pos = getCoverPointerCoords(evt);
            if (!pos) return;
            let dx = pos.x - publicationCoverEditor.drag.startX;
            let dy = pos.y - publicationCoverEditor.drag.startY;
            // Shift or Command locks movement to the dominant axis (horizontal or vertical).
            if (publicationCoverEditor.drag.mode === 'move') {
                if (evt?.shiftKey || evt?.metaKey) {
                    if (!publicationCoverEditor.drag.axisLock) {
                        publicationCoverEditor.drag.axisLock = Math.abs(dx) >= Math.abs(dy) ? 'x' : 'y';
                    }
                    if (publicationCoverEditor.drag.axisLock === 'x') dy = 0;
                    if (publicationCoverEditor.drag.axisLock === 'y') dx = 0;
                } else {
                    publicationCoverEditor.drag.axisLock = null;
                }
            }
            // For text elements, allow free resize regardless of aspect lock
            const lockAspect = (el.type === 'text') ? false : (publicationCoverEditor.state.aspectLocked || (evt && evt.shiftKey));
            const baseW = el.baseWidth || publicationCoverEditor.drag.origW || 1;
            const baseH = el.baseHeight || publicationCoverEditor.drag.origH || 1;
            const markMoved = () => {
                if (!publicationCoverEditor.drag.moved) {
                    if (Math.abs(dx) > 0.25 || Math.abs(dy) > 0.25) publicationCoverEditor.drag.moved = true;
                }
            };
            if (publicationCoverEditor.drag.mode === 'move') {
                markMoved();
                for (const origin of publicationCoverEditor.drag.moveOrigins) {
                    const moving = publicationCoverEditor.state.elements.find(element => element.id === origin.id);
                    if (!moving || moving.locked) continue;
                    ensureCoverElementBases(moving);
                    moving.x = origin.x + dx;
                    moving.y = origin.y + dy;
                    if (moving.shape === 'line') {
                        moving.x1 = origin.x1 + dx;
                        moving.y1 = origin.y1 + dy;
                        moving.x2 = origin.x2 + dx;
                        moving.y2 = origin.y2 + dy;
                        // Update bbox so hitboxes/selection stay aligned
                        const minX = Math.min(moving.x1, moving.x2);
                        const minY = Math.min(moving.y1, moving.y2);
                        const maxX = Math.max(moving.x1, moving.x2);
                        const maxY = Math.max(moving.y1, moving.y2);
                        moving.x = minX;
                        moving.y = minY;
                        moving.width = Math.max(1, maxX - minX);
                        moving.height = Math.max(1, maxY - minY);
                    }
                    if (moving.shape === 'polygon' && Array.isArray(origin.points)) {
                        moving.points = translatePolygon(origin.points, dx, dy);
                        const bb = getPolygonBBox(moving.points);
                        if (bb) {
                            moving.x = bb.x;
                            moving.y = bb.y;
                            moving.width = bb.width;
                            moving.height = bb.height;
                        }
                    }
                }
            } else {
                // resize with optional aspect lock (shift enforces lock)
                const mode = publicationCoverEditor.drag.mode;
                let newX = publicationCoverEditor.drag.origX;
                let newY = publicationCoverEditor.drag.origY;
                let newW = publicationCoverEditor.drag.origW;
                let newH = publicationCoverEditor.drag.origH;

                if (lockAspect) {
                    const sx = mode.includes('e') ? (publicationCoverEditor.drag.origW + dx) / baseW : (mode.includes('w') ? (publicationCoverEditor.drag.origW - dx) / baseW : null);
                    const sy = mode.includes('s') ? (publicationCoverEditor.drag.origH + dy) / baseH : (mode.includes('n') ? (publicationCoverEditor.drag.origH - dy) / baseH : null);
                    let targetScale = 1;
                    if (sx !== null && sy !== null) {
                        targetScale = Math.max(sx, sy);
                    } else {
                        targetScale = (sx !== null ? sx : (sy !== null ? sy : 1));
                    }
                    targetScale = Math.max(0.05, targetScale);

                    // Preserve aspect using best-known ratios
                    const ratio = (() => {
                        if (Number.isFinite(el.aspectRatio) && el.aspectRatio > 0) return el.aspectRatio;
                        const bw = Number(el.baseWidth) || Number(el.pathViewW) || baseW;
                        const bh = Number(el.baseHeight) || Number(el.pathViewH) || baseH;
                        if (bw && bh) return bh / bw;
                        return baseH && baseW ? baseH / baseW : 1;
                    })();

                    newW = Math.max(10, baseW * targetScale);
                    newH = Math.max(10, baseH * targetScale);
                    if (Number.isFinite(ratio) && ratio > 0) {
                        newH = newW * ratio;
                    }
                    if (mode.includes('w')) {
                        newX = publicationCoverEditor.drag.origX + (publicationCoverEditor.drag.origW - newW);
                    }
                    if (mode.includes('n')) {
                        newY = publicationCoverEditor.drag.origY + (publicationCoverEditor.drag.origH - newH);
                    }
                    el.scale = targetScale;
                } else {
                    if (mode.includes('e')) {
                        newW = Math.max(10, publicationCoverEditor.drag.origW + dx);
                    }
                    if (mode.includes('s')) {
                        newH = Math.max(10, publicationCoverEditor.drag.origH + dy);
                    }
                    if (mode.includes('w')) {
                        newW = Math.max(10, publicationCoverEditor.drag.origW - dx);
                        newX = publicationCoverEditor.drag.origX + dx;
                    }
                    if (mode.includes('n')) {
                        newH = Math.max(10, publicationCoverEditor.drag.origH - dy);
                        newY = publicationCoverEditor.drag.origY + dy;
                    }
                    const scaleW = newW / (baseW || 1);
                    const scaleH = newH / (baseH || 1);
                    el.scale = Math.max(scaleW, scaleH);
                }
                if (el.shape === 'polygon' && Array.isArray(publicationCoverEditor.drag.origPoints)) {
                    const origBB = getPolygonBBox(publicationCoverEditor.drag.origPoints) || {
                        x: publicationCoverEditor.drag.origX,
                        y: publicationCoverEditor.drag.origY,
                        width: publicationCoverEditor.drag.origW,
                        height: publicationCoverEditor.drag.origH
                    };
                    const originX = mode.includes('w') ? (origBB.x + origBB.width) : origBB.x;
                    const originY = mode.includes('n') ? (origBB.y + origBB.height) : origBB.y;
                    const sx = lockAspect ? (newW / (origBB.width || 1)) : (newW / (origBB.width || 1));
                    const sy = lockAspect ? (newH / (origBB.height || 1)) : (newH / (origBB.height || 1));
                    const pts = scalePolygon(publicationCoverEditor.drag.origPoints, sx, sy, originX, originY);
                    el.points = pts;
                    const bb = getPolygonBBox(pts);
                    if (bb) {
                        el.x = bb.x;
                        el.y = bb.y;
                        el.width = bb.width;
                        el.height = bb.height;
                    } else {
                        el.x = newX;
                        el.y = newY;
                        el.width = newW;
                        el.height = newH;
                    }
                } else {
                    el.x = newX;
                    el.y = newY;
                    el.width = newW;
                    el.height = newH;
                }
                if (!publicationCoverEditor.drag.moved) {
                    if (Math.abs(newW - publicationCoverEditor.drag.origW) > 0.25 || Math.abs(newH - publicationCoverEditor.drag.origH) > 0.25 || Math.abs(newX - publicationCoverEditor.drag.origX) > 0.25 || Math.abs(newY - publicationCoverEditor.drag.origY) > 0.25) {
                        publicationCoverEditor.drag.moved = true;
                    }
                }
            }
            syncCoverElementControls();
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
            evt.preventDefault();
        }

        function endCoverDrag() {
            if (!publicationCoverEditor.drag.active) return;
            publicationCoverEditor.drag.active = false;
            const finishedIds = publicationCoverEditor.drag.mode === 'move'
                ? publicationCoverEditor.drag.moveOrigins.map(origin => origin.id)
                : [publicationCoverEditor.drag.id];
            publicationCoverEditor.drag.id = null;
            // Only commit and rebuild if there was real movement
            if (publicationCoverEditor.drag.moved) {
                pushCoverHistory();
                for (const finishedId of finishedIds) {
                    if (finishedId) applyProxyToBackgroundById(finishedId);
                }
            }
        }

        function renderCoverOverlay(bg) {
            const container = publicationCoverEditor.element('coverBuilderPreview');
            if (!container) return;
            if (!bg || !bg.dataUrl) {
                container.innerHTML = '<span style="color:#888; font-size:0.9em;">Select a cover template first.</span>';
                updateAddElementAvailability();
                publicationCoverEditor.notifyStateChanged?.();
                return;
            }
            container.setAttribute('tabindex', '0');
            container.addEventListener('mousedown', () => {
                try {
                    container.focus();
                } catch (_e) {}
            }, {
                once: true,
                capture: true
            });
            const aspect = bg.width && bg.height ? `${bg.width}/${bg.height}` : '8.5/11';
            container.style.aspectRatio = aspect;
            const bgUrl = bg.dataUrl + (bg.version ? `#v=${bg.version}` : '');
            const elements = Array.isArray(publicationCoverEditor.state.elements) ? publicationCoverEditor.state.elements : [];
            // Ensure background proxy has valid box; hydrate from frame/SVG if zero
            const frame = publicationCoverEditor.state.photoFrame;
            const bgProxyHyd = elements.find(e => e.isBackgroundProxy);
            const needsHydrateFrame = !frame || !Number.isFinite(frame.x) || !Number.isFinite(frame.y) || !Number.isFinite(frame.width) || frame.width === 0 || !Number.isFinite(frame.height) || frame.height === 0;
            const needsHydrateProxy = bgProxyHyd && (!Number.isFinite(bgProxyHyd.width) || bgProxyHyd.width === 0 || !Number.isFinite(bgProxyHyd.height) || bgProxyHyd.height === 0);
            if (needsHydrateFrame || needsHydrateProxy) {
                const hydrated = hydratePhotoFrameFromSvg();
                if (hydrated) {
                    publicationCoverEditor.state.photoFrame = hydrated;
                    if (bgProxyHyd) {
                        bgProxyHyd.x = hydrated.x;
                        bgProxyHyd.y = hydrated.y;
                        bgProxyHyd.width = hydrated.width;
                        bgProxyHyd.height = hydrated.height;
                        bgProxyHyd.baseWidth = hydrated.intrinsicWidth || hydrated.width;
                        bgProxyHyd.baseHeight = hydrated.intrinsicHeight || hydrated.height;
                    }
                } else if (bgProxyHyd) {
                    const w = (frame && Number.isFinite(frame.width) && frame.width > 0) ? frame.width : (bg.width || 800);
                    const h = (frame && Number.isFinite(frame.height) && frame.height > 0) ? frame.height : (bg.height || 1100);
                    bgProxyHyd.x = (frame && Number.isFinite(frame.x)) ? frame.x : 0;
                    bgProxyHyd.y = (frame && Number.isFinite(frame.y)) ? frame.y : 0;
                    bgProxyHyd.width = w;
                    bgProxyHyd.height = h;
                    bgProxyHyd.baseWidth = bgProxyHyd.baseWidth || w;
                    bgProxyHyd.baseHeight = bgProxyHyd.baseHeight || h;
                }
            }
            // Final safety: if proxy still zero, force to background size
            if (bgProxyHyd && (!Number.isFinite(bgProxyHyd.width) || bgProxyHyd.width === 0 || !Number.isFinite(bgProxyHyd.height) || bgProxyHyd.height === 0)) {
                const w = bg.width || frame?.width || 800;
                const h = bg.height || frame?.height || 1100;
                bgProxyHyd.width = w;
                bgProxyHyd.height = h;
                bgProxyHyd.baseWidth = bgProxyHyd.baseWidth || w;
                bgProxyHyd.baseHeight = bgProxyHyd.baseHeight || h;
            }
            const selectedSet = new Set(Array.isArray(publicationCoverEditor.state.selectedIds) ? publicationCoverEditor.state.selectedIds : []);
            if (publicationCoverEditor.state.authorOmitBylinePermission) {
                const bylineEl = elements.find(e => (e.id || '').toLowerCase() === 'byline');
                if (bylineEl && !bylineEl._omitPermissionApplied) {
                    if (bylineEl.visible !== false) bylineEl.visible = false;
                    bylineEl._omitPermissionApplied = true;
                }
            }
            const hideBgImage = elements.some(el => (el?.isBackgroundProxy || (el?.id || '').toLowerCase().startsWith('photo_')) && el.visible === false);
            const renderOrdered = [...elements].filter(el => el.visible !== false).sort((a, b) => (a.z || 0) - (b.z || 0));
            const selectedEls = renderOrdered.filter(el => selectedSet.has(el.id));
            const topSelectedZ = selectedEls.length ? Math.max(...selectedEls.map(el => el.z || 0)) : null;
            const svgShapes = renderOrdered.map(renderCoverElementSvg).join('');

            // If the background photo proxy is hidden, paint an opaque mask over its area so the
            // embedded photo in the background <object> is visually suppressed.
            const photoProxy = elements.find(e => e.isBackgroundProxy);
            const photoMask = (photoProxy && photoProxy.visible === false && publicationCoverEditor.state.photoFrame) ?
                (() => {
                    const f = publicationCoverEditor.state.photoFrame;
                    const fx = Number(f.x) || 0;
                    const fy = Number(f.y) || 0;
                    const fw = Number(f.width || f.intrinsicWidth) || (bg.width || 1000);
                    const fh = Number(f.height || f.intrinsicHeight) || (bg.height || 1300);
                    return `<rect x="${fx}" y="${fy}" width="${fw}" height="${fh}" fill="#ffffff" opacity="1" pointer-events="none"></rect>`;
                })() :
                '';
            // Hitboxes for selection: locked elements should not block picking lower z elements behind them
            // Skip hitboxes for currently selected elements so their resize handles remain clickable
            const buildHitbox = (el) => {
                const x = Number(el.x) || 0;
                const y = Number(el.y) || 0;
                const w = Math.max(1, Number(el.width) || 1);
                const h = Math.max(1, Number(el.height) || 1);
                let hx = x,
                    hy = y,
                    hw = w,
                    hh = h;
                if (el.shape === 'line' && Number.isFinite(el.x1) && Number.isFinite(el.y1) && Number.isFinite(el.x2) && Number.isFinite(el.y2)) {
                    const minX = Math.min(el.x1, el.x2);
                    const minY = Math.min(el.y1, el.y2);
                    const maxX = Math.max(el.x1, el.x2);
                    const maxY = Math.max(el.y1, el.y2);
                    hx = minX;
                    hy = minY;
                    hw = Math.max(1, maxX - minX || 1);
                    hh = Math.max(1, maxY - minY || 1);
                }
                return {
                    hx,
                    hy,
                    hw,
                    hh
                };
            };

            // Hitboxes for unselected, draggable elements (avoid blocking selected handles)
            const selectedHitboxes = renderOrdered
                .filter(el => !selectedSet.has(el.id))
                .filter(el => !el.locked)
                .filter(el => topSelectedZ === null || (el.z || 0) >= topSelectedZ)
                .map(el => {
                    const {
                        hx,
                        hy,
                        hw,
                        hh
                    } = buildHitbox(el);
                    const dragAttr = `onpointerdown="HOACoverEditor.forElement(this).actions.startCoverDrag(event,'${el.id}','move')"`;
                    const clickAttr = `onclick="HOACoverEditor.forElement(this).actions.handleCoverElementClick(event,'${el.id}')"`;
                    return `<rect x="${hx}" y="${hy}" width="${hw}" height="${hh}" fill="transparent" opacity="0" ${dragAttr} ${clickAttr} style="pointer-events:auto;"></rect>`;
                }).join('');

            // Dedicated hitboxes for currently selected elements so newly added text boxes can always be dragged
            const selectedDragHitboxes = renderOrdered
                .filter(el => selectedSet.has(el.id))
                .filter(el => !el.locked)
                // Do not overlay resize handles for images/shapes/clip or background proxy; rely on handles
                .filter(el => !el.isBackgroundProxy && (el.type === 'text'))
                .map(el => {
                    const {
                        hx,
                        hy,
                        hw,
                        hh
                    } = buildHitbox(el);
                    return `<rect x="${hx}" y="${hy}" width="${hw}" height="${hh}" fill="transparent" opacity="0.01" onpointerdown="HOACoverEditor.forElement(this).actions.startCoverDrag(event,'${el.id}','move')" onclick="HOACoverEditor.forElement(this).actions.handleCoverElementClick(event,'${el.id}')" style="pointer-events:auto; cursor: move;"></rect>`;
                }).join('');

            // Dedicated hitbox for background proxy to guarantee selection/drag, even if ordering or locking of other elements interferes
            const bgProxyHitbox = (() => {
                const p = photoProxy;
                const isSelected = p && selectedSet.has(p.id);
                if (!p || p.locked || p.visible === false || !isSelected) return '';
                const hx = Number(p.x) || 0;
                const hy = Number(p.y) || 0;
                const hw = Number(p.width) || 1;
                const hh = Number(p.height) || 1;
                // Transparent hitbox for the selected background proxy only
                return `<rect x="${hx}" y="${hy}" width="${hw}" height="${hh}" fill="transparent" opacity="0.01" onpointerdown="HOACoverEditor.forElement(this).actions.startCoverDrag(event,'${p.id}','move')" onclick="HOACoverEditor.forElement(this).actions.handleCoverElementClick(event,'${p.id}')" style="pointer-events:all; cursor: move;"></rect>`;
            })();
            const renderBgUrl = (() => {
                if (!hideBgImage || !bg?.svgDoc) return bgUrl;
                try {
                    const cloned = bg.svgDoc.cloneNode(true);
                    cloned.querySelectorAll('image').forEach(img => {
                        img.setAttribute('opacity', '0');
                        img.style.opacity = '0';
                    });
                    const serialized = new XMLSerializer().serializeToString(cloned.documentElement);
                    return 'data:image/svg+xml;utf8,' + encodeURIComponent(serialized);
                } catch (_e) {
                    return bgUrl;
                }
            })();

            const zoomVal = Number(publicationCoverEditor.state.previewZoom) || 1;
            container.innerHTML = `
                <div data-cover-zoom-outer style="position:relative; width:100%; height:100%; display:flex; align-items:flex-start; justify-content:center; overflow:hidden;">
                    <div data-cover-zoom-wrap style="position:relative; width:100%; height:100%; transform:scale(${zoomVal}); transform-origin:center top;">
                        <object data="${renderBgUrl}" type="image/svg+xml" style="position:absolute; inset:0; width:100%; height:100%; pointer-events:none;" onload="this.style.background='transparent'; this.style.transform='translate(0,0)';"></object>
                        <svg id="coverBuilderOverlaySvg" viewBox="0 0 ${bg.width || 1000} ${bg.height || 1300}" preserveAspectRatio="xMidYMid meet" style="position:absolute; inset:0; width:100%; height:100%; pointer-events:auto;" onclick="HOACoverEditor.forElement(this).actions.handleCoverBackgroundClick(event)">
                            ${photoMask}
                            ${selectedDragHitboxes}
                            ${svgShapes}
                            ${selectedHitboxes}
                            ${bgProxyHitbox}
                        </svg>
                    </div>
                </div>
            `;
            ensureCoverDragListeners();
            updateAddElementAvailability();
            applyCoverPreviewZoom();
            rerenderAfterCoverFontsLoad();
            updateCoverFitStatus();
            // Every load, edit, undo, and clear ends with a render; let Save buttons follow the design now shown.
            publicationCoverEditor.notifyStateChanged?.();
        }

        function bundledCoverFont(el) {
            const family = canonicalizeFontFamilyForSvg(el.font?.family || 'sans-serif');
            if (!global.HOA_COVER_BUNDLED_FAMILIES?.includes(family)) return null;
            const weight = normalizeFontWeightValue(el.font?.weight || '400');
            const style = el.font?.style === 'italic' ? 'italic' : 'normal';
            return { family, weight, style, key: `${family}:${weight}:${style}` };
        }

        function coverMeasurementFamily(el) {
            const font = bundledCoverFont(el);
            return font && loadedCoverFonts.has(font.key) ? JSON.stringify(`HOA Cover ${font.family}`) :
                canonicalizeFontFamilyForSvg(el.font?.family || 'sans-serif');
        }

        // Line breaks are measured on a canvas; a web font still loading would be measured with fallback metrics.
        function coverTextFontsPending(elements) {
            if (!global.document?.fonts) return [];
            const specs = new Set((elements || []).filter(el => el?.type === 'text' && !bundledCoverFont(el)).map(el =>
                `${el.font?.style || 'normal'} ${el.font?.weight || 'normal'} ${Number(el.font?.size) || 16}px "${canonicalizeFontFamilyForSvg(el.font?.family || 'sans-serif')}"`));
            return [...specs].filter(spec => {
                try {
                    return !document.fonts.check(spec);
                } catch (_e) {
                    return false;
                }
            });
        }

        async function ensureCoverFontsLoaded(elements = publicationCoverEditor.state.elements) {
            if (!global.document?.fonts) return false;
            const fonts = new Map((elements || []).filter(el => el?.type === 'text')
                .map(bundledCoverFont).filter(Boolean).map(font => [font.key, font]));
            const newlyLoaded = [...fonts.keys()].some(key => !loadedCoverFonts.has(key));
            await Promise.all([...fonts.values()].map(font => {
                if (!coverFontLoads.has(font.key)) {
                    const load = (async () => {
                        if (!global.HOA_COVER_FONT_URL) throw new Error('The bundled cover font endpoint is unavailable.');
                        const url = new URL(global.HOA_COVER_FONT_URL, global.location.href);
                        url.search = new URLSearchParams({ family: font.family, weight: font.weight, style: font.style });
                        const response = await fetch(url);
                        if (!response.ok) throw new Error(`Cannot load cover font ${font.family} (${response.status}).`);
                        const style = response.headers.get('X-Cover-Font-Style');
                        if (!['normal', 'italic'].includes(style)) throw new Error(`Invalid cover font response for ${font.family}.`);
                        const face = new FontFace(`HOA Cover ${font.family}`, await response.arrayBuffer(),
                            { weight: font.weight, style });
                        await face.load();
                        document.fonts.add(face);
                        loadedCoverFonts.add(font.key);
                    })().catch(error => {
                        coverFontLoads.delete(font.key);
                        throw error;
                    });
                    coverFontLoads.set(font.key, load);
                }
                return coverFontLoads.get(font.key);
            }));
            const pending = coverTextFontsPending(elements);
            await Promise.all(pending.map(spec => document.fonts.load(spec)));
            return newlyLoaded || pending.length > 0;
        }

        function rerenderAfterCoverFontsLoad() {
            if (!global.document?.fonts) return;
            publicationCoverEditor.listen(global, 'hoakit-webfonts-loaded', rerenderAfterCoverFontsLoad);
            const isCurrent = publicationCoverEditor.sessionGuard();
            ensureCoverFontsLoaded().then(loaded => {
                if (loaded && isCurrent() && publicationCoverEditor.state.background) {
                    renderCoverOverlay(publicationCoverEditor.state.background);
                }
            }).catch(error => console.error('Unable to load cover fonts:', error));
        }

        function applyCoverPreviewZoom() {
            const wrap = publicationCoverEditor.element('coverBuilderPreview')?.querySelector('[data-cover-zoom-wrap]');
            const z = Math.max(0.5, Math.min(3, Number(publicationCoverEditor.state.previewZoom) || 1));
            publicationCoverEditor.state.previewZoom = z;
            if (wrap) {
                wrap.style.transform = `scale(${z})`;
                wrap.style.transformOrigin = 'center top';
            }
            const label = publicationCoverEditor.element('coverPreviewZoomLabel');
            if (label) {
                label.textContent = Math.round(z * 100) + '%';
            }
        }

        function adjustCoverPreviewZoom(delta) {
            const current = Number(publicationCoverEditor.state.previewZoom) || 1;
            publicationCoverEditor.state.previewZoom = current + delta;
            applyCoverPreviewZoom();
        }

        function renderCoverElementList() {
            const treeContainer = publicationCoverEditor.element('coverElementTree');
            if (!treeContainer) return;
            publicationCoverEditor.state.elements = normalizeCoverElements(publicationCoverEditor.state.elements || []);
            const elements = Array.isArray(publicationCoverEditor.state.elements) ? publicationCoverEditor.state.elements : [];
            const needsZ = elements.some(el => typeof el.z !== 'number');
            if (needsZ) updateCoverZFromOrder(elements);
            const orderedElements = [...elements].sort((a, b) => (b.z || 0) - (a.z || 0));
            if (!Array.isArray(publicationCoverEditor.state.selectedIds)) {
                publicationCoverEditor.state.selectedIds = [];
                if (window?.HOA_CONFIG?.debug) {
                    console.debug('cover path render', {
                        id: el.id,
                        viewW,
                        viewH,
                        targetW,
                        targetH,
                        scaleX,
                        scaleY,
                        flipX: !!el.flipX,
                        flipY: !!el.flipY,
                        rotation: rot,
                        offX,
                        offY,
                        x,
                        y
                    });
                }
            }
            if (!publicationCoverEditor.state.selectedIds.length && orderedElements.length) {
                publicationCoverEditor.state.selectedIds = [orderedElements[0].id];
            }
            publicationCoverEditor.state.selectedId = publicationCoverEditor.state.selectedIds[0] || '';
            const selectedSet = new Set(publicationCoverEditor.state.selectedIds);
            const tree = buildCoverElementTree(orderedElements);

            const renderNode = (node, depth = 0) => {
                const isSelected = selectedSet.has(node.id);
                const eye = node.visible === false ? '👁' : '👁';
                const eyeOpacity = node.visible === false ? 0.45 : 1;
                const effectiveLocked = !!node.locked;
                const lockIcon = effectiveLocked ? '🔒' : '🔓';
                // Emoji color doesn't respond to CSS color reliably; use button opacity for clear dimming
                const lockOpacity = effectiveLocked ? 1 : 0.35;
                const indent = depth * 14;
                const rowBg = isSelected ? '#eef2ff' : 'transparent';
                const rowBorder = isSelected ? '1px solid #cdd7ff' : '1px solid transparent';
                const dragAttrs = `draggable="true" ondragstart="HOACoverEditor.forElement(this).actions.handleCoverListDragStart(event,'${node.id}')" ondragover="HOACoverEditor.forElement(this).actions.handleCoverListDragOver(event,'${node.id}')" ondragleave="HOACoverEditor.forElement(this).actions.handleCoverListDragLeave(event,'${node.id}')" ondrop="HOACoverEditor.forElement(this).actions.handleCoverListDrop(event,'${node.id}')"`;
                const isDropTarget = publicationCoverEditor.listDrag.targetId === node.id;
                const dropStyle = isDropTarget ? 'box-shadow: inset 0 2px 0 0 #0d6efd;' : '';
                const label = node.displayId || node.id || node.type || 'element';
                const typeBadge = node.type ? `<span style="font-size:0.75em; color:#666;">${node.type}</span>` : '';
                const extraBadge = node.isBackgroundProxy ? `<span style="font-size:0.75em; color:#0a58ca;">(background)</span>` : '';
                const childHtml = (node.children || []).map(child => renderNode(child, depth + 1)).join('');
                return `
                    <div class="cover-tree-row" data-id="${node.id}" onclick="HOACoverEditor.forElement(this).actions.selectCoverElementById('${node.id}', event)" ${dragAttrs} style="display:flex; align-items:center; gap:6px; padding:4px 6px; margin:1px 0; cursor:grab; background:${rowBg}; border-radius:4px; border:${rowBorder}; ${dropStyle}">
                        <button type="button" aria-label="Toggle visibility" title="${node.visible === false ? 'Hidden (click to show)' : 'Visible (click to hide)'}" onclick="return HOACoverEditor.forElement(this).actions.handleCoverVisibilityClick(event, '${node.id}')" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; min-width:0; line-height:1;">
                            <span style="opacity:${eyeOpacity * 0.8}; display:inline-block; transform: translateY(-1px); font-size:13px; color:#666;">${eye}</span>
                        </button>
                        <button type="button" aria-label="Toggle lock" title="${effectiveLocked ? 'Locked (click to unlock)' : 'Unlocked (click to lock)'}" onclick="return HOACoverEditor.forElement(this).actions.handleCoverLockClick(event, '${node.id}')" class="btn btn-light btn-sm" style="width:22px; height:22px; padding:0; min-width:0; line-height:1; opacity:${lockOpacity * 0.9};">
                            <span style="display:inline-block; transform: translateY(-1px); font-size:13px; color:#666;">${lockIcon}</span>
                        </button>
                        <div style="flex:1; display:flex; align-items:center; gap:6px; margin-left:${indent}px;">
                            <span style="font-weight:${isSelected ? '600' : '500'}; color:#333;">${label}</span>
                            ${typeBadge}${extraBadge}
                        </div>
                        <button type="button" aria-label="Delete element" title="Delete element" onclick="return HOACoverEditor.forElement(this).actions.handleCoverDeleteClick(event, '${node.id}')" class="btn btn-light btn-sm" style="width:18px; height:18px; padding:0; min-width:0; line-height:1; margin-left:auto; font-size:12px; display:flex; align-items:center; justify-content:center;">
                            🗑
                        </button>
                    </div>
                    ${childHtml}
                `;
            };

            if (!tree.length) {
                treeContainer.innerHTML = '<div style="color:#777; padding:4px 0;">No elements loaded.</div>';
            } else {
                treeContainer.innerHTML = tree.map(n => renderNode(n, 0)).join('');
            }

            syncCoverElementControls();
            updateAspectLockUI();
            applyCoverElementListCollapseState();
            updateAddElementAvailability();
        }

        function updateAddElementAvailability() {
            const btn = publicationCoverEditor.element('coverAddElementBtn');
            const sel = publicationCoverEditor.element('coverAddElementSelect');
            const enabled = !!(publicationCoverEditor.state && publicationCoverEditor.state.background && publicationCoverEditor.state.background.dataUrl);
            if (btn) btn.disabled = !enabled;
            if (sel) sel.disabled = !enabled;
        }

        function handleCoverExportFormatChange(val) {
            publicationCoverEditor.state.exportFormat = val || 'jpeg-high';
            publicationCoverEditor.state.exportQuality = getExportQualityForFormat(publicationCoverEditor.state.exportFormat);
            publicationCoverEditor.state.dirty = true;
        }

        function getExportQualityForFormat(format) {
            const fmt = (format || '').toLowerCase();
            if (fmt === 'jpeg-high') return 0.9;
            if (fmt === 'jpeg-medium-high') return 0.8;
            if (fmt === 'jpeg-medium') return 0.6;
            return null; // PNG or default
        }

        function toggleCoverElementList() {
            const block = publicationCoverEditor.element('coverElementListRow');
            if (!block) return;
            publicationCoverEditor.elementListCollapsed = !publicationCoverEditor.elementListCollapsed;
            applyCoverElementListCollapseState();
        }

        function expandCoverElementList() {
            if (publicationCoverEditor.elementListCollapsed) {
                publicationCoverEditor.elementListCollapsed = false;
                applyCoverElementListCollapseState();
            }
        }

        function applyProxyToBackgroundById(id) {
            const proxy = publicationCoverEditor.state.elements.find(e => e.id === id && e.isBackgroundProxy);
            if (!proxy) return;
            syncPhotoFrameFromProxy(proxy);
            coverRebuildBackgroundSvg(publicationCoverEditor.state.photoHref || proxy.imagePath || '', proxy, 'applyProxyToBackgroundById');
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
        }

        function syncPhotoFrameFromProxy(proxy) {
            if (!proxy) return;
            publicationCoverEditor.state.photoFrame = {
                x: proxy.x,
                y: proxy.y,
                width: proxy.width,
                height: proxy.height,
                intrinsicWidth: proxy.baseWidth || proxy.width,
                intrinsicHeight: proxy.baseHeight || proxy.height,
                parentId: proxy.parentId || null
            };
        }

        function readCoverPhotoFrame(node) {
            if (!node) return null;
            const x = parseFloat(node.getAttribute('x')) || 0;
            const y = parseFloat(node.getAttribute('y')) || 0;
            const width = parseFloat(node.getAttribute('width'));
            const height = parseFloat(node.getAttribute('height'));
            if (!Number.isFinite(width) || width <= 0 || !Number.isFinite(height) || height <= 0) {
                console.error('Cover photo has no valid SVG width and height:', node.id);
                return null;
            }
            // Detached SVG images have an empty getBBox(); their attributes and transform are still available.
            const matrix = node.transform.baseVal.consolidate()?.matrix;
            const corners = [[x, y], [x + width, y], [x, y + height], [x + width, y + height]]
                .map(([px, py]) => matrix ? {
                    x: matrix.a * px + matrix.c * py + matrix.e,
                    y: matrix.b * px + matrix.d * py + matrix.f
                } : { x: px, y: py });
            const left = Math.min(...corners.map(point => point.x));
            const top = Math.min(...corners.map(point => point.y));
            return {
                x: left, y: top,
                width: Math.max(...corners.map(point => point.x)) - left,
                height: Math.max(...corners.map(point => point.y)) - top,
                intrinsicWidth: width, intrinsicHeight: height,
                originalTransform: node.getAttribute('transform') || '',
                parentId: null
            };
        }

        function hydratePhotoFrameFromSvg() {
            const bg = publicationCoverEditor.state.background;
            if (!bg || !bg.svgDoc) return null;
            const photoId = publicationCoverEditor.state.photoId || 'photo_x5F_1';
            let node = bg.svgDoc.querySelector(`#${CSS.escape(photoId)}`) || bg.svgDoc.getElementById(photoId);
            if (!node) {
                node = findCoverPhotoNode(bg.svgDoc);
            }
            if (!node) {
                node = bg.svgDoc.querySelector('image');
            }
            if (!node) return null;
            return readCoverPhotoFrame(node);
        }

        function applyCoverElementListCollapseState() {
            const block = publicationCoverEditor.element('coverElementListRow');
            const treeShell = publicationCoverEditor.element('coverElementTreeShell');
            const tree = publicationCoverEditor.element('coverElementTree');
            const inlineChevron = publicationCoverEditor.element('coverElementInlineChevron');
            if (!block || !treeShell || !tree) return;
            if (publicationCoverEditor.elementListCollapsed) {
                treeShell.style.maxHeight = '46px';
                tree.style.maxHeight = '44px';
                block.style.display = 'block';
                if (inlineChevron) inlineChevron.textContent = '▾';
            } else {
                treeShell.style.maxHeight = 'calc(100vh - 280px)';
                tree.style.maxHeight = 'calc(100vh - 300px)';
                block.style.display = 'block';
                if (inlineChevron) inlineChevron.textContent = '▴';
            }
        }

        function toggleCoverAspectLock() {
            publicationCoverEditor.state.aspectLocked = !publicationCoverEditor.state.aspectLocked;
            updateAspectLockUI();
        }

        function applyCoverListDropHighlight(el, active) {
            if (!el || !el.style) return;
            el.style.boxShadow = active ? 'inset 0 2px 0 0 #0d6efd' : '';
            el.style.background = '';
        }

        function handleCoverListDragStart(evt, id) {
            const el = (publicationCoverEditor.state.elements || []).find(e => e.id === id);
            if (!el || el.locked) {
                if (evt && evt.preventDefault) evt.preventDefault();
                return;
            }
            publicationCoverEditor.listDrag.id = id;
            publicationCoverEditor.listDrag.targetId = null;
            if (evt?.dataTransfer) {
                evt.dataTransfer.effectAllowed = 'move';
                evt.dataTransfer.setData('text/plain', id);
            }
        }

        function handleCoverListDragOver(evt, targetId) {
            if (!publicationCoverEditor.listDrag.id || publicationCoverEditor.listDrag.id === targetId) return;
            if (evt && evt.preventDefault) evt.preventDefault();
            if (evt?.dataTransfer) evt.dataTransfer.dropEffect = 'move';
            publicationCoverEditor.listDrag.targetId = targetId;
            applyCoverListDropHighlight(evt?.currentTarget, true);
        }

        function handleCoverListDrop(evt, targetId) {
            if (evt && evt.preventDefault) evt.preventDefault();
            const srcId = publicationCoverEditor.listDrag.id;
            applyCoverListDropHighlight(evt?.currentTarget, false);
            publicationCoverEditor.listDrag.targetId = null;
            publicationCoverEditor.listDrag.id = null;
            if (!srcId || !targetId || srcId === targetId) return;
            const arr = publicationCoverEditor.state.elements ? [...publicationCoverEditor.state.elements] : [];
            const fromIdx = arr.findIndex(e => e.id === srcId);
            const toIdx = arr.findIndex(e => e.id === targetId);
            if (fromIdx === -1 || toIdx === -1) return;
            const [moved] = arr.splice(fromIdx, 1);
            const insertIdx = fromIdx < toIdx ? Math.max(0, toIdx - 1) : toIdx;
            arr.splice(insertIdx, 0, moved);
            publicationCoverEditor.state.elements = normalizeCoverElements(arr);
            // Recompute z-order to match the new list ordering so visual stacking follows the drag result
            updateCoverZFromOrder(publicationCoverEditor.state.elements);
            publicationCoverEditor.state.selectedIds = [moved.id];
            publicationCoverEditor.state.selectedId = moved.id;
            renderCoverElementList();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            pushCoverHistory();
        }

        function handleCoverListDragLeave(evt, targetId) {
            if (!publicationCoverEditor.listDrag.id) return;
            // Only clear highlight if leaving the current target
            if (publicationCoverEditor.listDrag.targetId === targetId) {
                publicationCoverEditor.listDrag.targetId = null;
                applyCoverListDropHighlight(evt?.currentTarget, false);
            }
        }

        function updateAspectLockUI() {
            const icon = publicationCoverEditor.element('coverAspectIcon');
            const btn = publicationCoverEditor.element('coverAspectToggle');
            if (icon) {
                icon.textContent = publicationCoverEditor.state.aspectLocked ? '🔗' : '⇆';
                icon.style.color = '';
            }
            if (btn) {
                btn.classList.remove('btn-primary');
                btn.classList.add('btn-light');
                btn.title = publicationCoverEditor.state.aspectLocked ? 'Aspect ratio locked (click to unlock)' : 'Aspect ratio free (click to lock)';
                btn.style.backgroundColor = '';
                btn.style.borderColor = '';
            }
        }

        function updateCoverZFromOrder(elements) {
            if (!Array.isArray(elements)) return;
            const total = elements.length;
            elements.forEach((el, idx) => {
                // Reverse z so first in list is on top (AI-style stacking order)
                el.z = total - idx;
                if (el.isBackgroundProxy) {
                    el.z = -1; // keep behind overlays; selection via list/hitbox
                }
            });
        }

        function selectCoverElement(selectEl) {
            // Backward compatibility: allow string id or event target
            if (!selectEl) return;
            if (typeof selectEl === 'string') {
                selectCoverElementById(selectEl);
                return;
            }
            const ids = Array.from(selectEl.selectedOptions || []).map(o => o.value).filter(Boolean);
            if (!ids.length && selectEl.value) ids.push(selectEl.value);
            selectCoverElementById(ids[0] || '', null, ids);
        }

        function selectCoverElementById(id, evt = null, multiIds = null) {
            if (!id) return;
            if (evt) evt.stopPropagation();
            let ids = Array.isArray(multiIds) && multiIds.length ? multiIds : [id];
            const current = Array.isArray(publicationCoverEditor.state.selectedIds) ? publicationCoverEditor.state.selectedIds : [];
            const toggle = !!(evt && (evt.metaKey || evt.ctrlKey));
            // The range starts at the last clicked row, or at the current selection when nothing has been clicked yet
            // (the list selects its first row when it opens).
            const anchor = publicationCoverEditor.selectionAnchor || current[0] || null;
            if (!multiIds && evt?.shiftKey && anchor && anchor !== id) {
                // Shift-click selects the rows from the last clicked row to this one, in the order shown;
                // with Command or Control held, the range is added to the current selection.
                const shown = publicationCoverEditor.root ?
                    Array.from(publicationCoverEditor.root.querySelectorAll('.cover-tree-row[data-id]')).map(row => row.getAttribute('data-id')) : [];
                const order = shown.includes(anchor) && shown.includes(id) ? shown : publicationCoverEditor.state.elements.map(el => el.id);
                const [from, to] = [order.indexOf(anchor), order.indexOf(id)].sort((a, b) => a - b);
                const range = from >= 0 ? order.slice(from, to + 1) : [id];
                ids = toggle ? [...current, ...range.filter(x => !current.includes(x))] : range;
            } else if (!multiIds && (toggle || evt?.shiftKey)) {
                // Command- or Control-click (or Shift-click with no earlier click) adds a row or removes it.
                ids = current.includes(id) ? current.filter(x => x !== id) : [...current, id];
                if (!ids.length) ids = [id];
                publicationCoverEditor.selectionAnchor = id;
            } else if (!multiIds) {
                publicationCoverEditor.selectionAnchor = id;
            }
            publicationCoverEditor.state.selectedIds = ids;
            publicationCoverEditor.state.selectedId = ids[0] || '';
            syncCoverElementControls();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            renderCoverElementList();
            renderCoverColorSwatches();
        }

        function toggleCoverElementVisibility(id, evt) {
            if (evt) {
                evt.stopPropagation();
                evt.preventDefault();
            }
            if (!id) return;
            const el = publicationCoverEditor.state.elements.find(e => e.id === id);
            if (!el) return;
            const idLower = (id || '').toLowerCase();
            const currentVisible = !((el.visible === false) || (el.visible === 'false') || (el.visible === 0) || (el.visible === '0'));
            const nextVisible = !currentVisible;

            // Prevent hiding byline unless permission granted
            if (idLower === 'byline' && nextVisible === false && !publicationCoverEditor.state.authorOmitBylinePermission) {
                // Double-check modal checkbox state in case state desynced
                const chk = publicationCoverEditor.element('modal_authorOmitBylinePermission');
                if (chk && chk.checked) {
                    publicationCoverEditor.state.authorOmitBylinePermission = true;
                }
            }
            if (idLower === 'byline' && nextVisible === false && !publicationCoverEditor.state.authorOmitBylinePermission) {
                showInlineBylineWarning('Disabling a byline may be a copyright violation. Permission has not been granted to remove it.');
                return false;
            }
            pushCoverHistory();
            const childrenByParent = new Map();
            (publicationCoverEditor.state.elements || []).forEach(e => {
                const p = (e.parentId || '').toLowerCase();
                if (!childrenByParent.has(p)) childrenByParent.set(p, []);
                childrenByParent.get(p).push(e);
            });

            const cascadeIds = new Set();
            const stack = [idLower];
            while (stack.length) {
                const cur = stack.pop();
                cascadeIds.add(cur);
                const kids = childrenByParent.get(cur) || [];
                kids.forEach(k => stack.push((k.id || '').toLowerCase()));
            }

            publicationCoverEditor.state.elements = publicationCoverEditor.state.elements.map(e => {
                const key = (e.id || '').toLowerCase();
                if (cascadeIds.has(key)) {
                    return Object.assign({}, e, {
                        visible: nextVisible
                    });
                }
                return e;
            });
            renderCoverElementList();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            renderCoverColorSwatches();
            pushCoverHistory();
            return false;
        }

        function handleCoverVisibilityClick(evt, id) {
            console.log('cover visibility click', {
                id,
                target: evt?.target?.className
            });
            return toggleCoverElementVisibility(id, evt);
        }

        function handleCoverLockClick(evt, id) {
            if (evt) {
                evt.stopPropagation();
                evt.preventDefault();
            }
            if (!id) return false;
            const el = publicationCoverEditor.state.elements.find(e => e.id === id);
            if (!el) return false;
            pushCoverHistory();
            el.locked = !el.locked;
            publicationCoverEditor.state.dirty = true;
            // If locked, drop from selection so it cannot stay active
            if (el.locked) {
                publicationCoverEditor.state.selectedIds = (publicationCoverEditor.state.selectedIds || []).filter(selId => selId !== el.id);
                if (publicationCoverEditor.state.selectedId === el.id) {
                    publicationCoverEditor.state.selectedId = publicationCoverEditor.state.selectedIds[0] || '';
                }
            }
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover lock toggle', {
                    id,
                    locked: el.locked
                });
            }
            renderCoverElementList();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            return false;
        }

        function deleteCoverElementById(id) {
            if (!id) return;
            const toRemove = new Set();
            const walk = (targetId) => {
                toRemove.add(targetId.toLowerCase());
                (publicationCoverEditor.state.elements || []).forEach(el => {
                    if ((el.parentId || '').toLowerCase() === targetId.toLowerCase()) {
                        walk(el.id);
                    }
                });
            };
            walk(id);
            publicationCoverEditor.state.elements = (publicationCoverEditor.state.elements || []).filter(el => !toRemove.has((el.id || '').toLowerCase()));
            // Clean selection
            publicationCoverEditor.state.selectedIds = (publicationCoverEditor.state.selectedIds || []).filter(sel => !toRemove.has((sel || '').toLowerCase()));
            if (publicationCoverEditor.state.selectedIds.length === 0 && publicationCoverEditor.state.elements.length) {
                publicationCoverEditor.state.selectedIds = [publicationCoverEditor.state.elements[0].id];
            }
            publicationCoverEditor.state.selectedId = publicationCoverEditor.state.selectedIds[0] || '';
        }

        function flipCoverElement(axis) {
            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ? publicationCoverEditor.state.selectedIds : (publicationCoverEditor.state.selectedId ? [publicationCoverEditor.state.selectedId] : []);
            if (!ids.length) return;
            pushCoverHistory();
            publicationCoverEditor.state.elements = publicationCoverEditor.state.elements.map(el => {
                if (ids.includes(el.id)) {
                    const next = Object.assign({}, el);
                    if (axis === 'x') next.flipX = !next.flipX;
                    if (axis === 'y') next.flipY = !next.flipY;
                    return next;
                }
                return el;
            });
            renderCoverElementList();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            pushCoverHistory();
        }

        function rotateCoverElement() {
            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ? publicationCoverEditor.state.selectedIds : (publicationCoverEditor.state.selectedId ? [publicationCoverEditor.state.selectedId] : []);
            if (!ids.length) return;
            pushCoverHistory();
            publicationCoverEditor.state.elements = publicationCoverEditor.state.elements.map(el => {
                if (ids.includes(el.id)) {
                    const next = Object.assign({}, el);
                    const rot = Number(next.rotation) || 0;
                    next.rotation = (rot + 90) % 360;
                    return next;
                }
                return el;
            });
            renderCoverElementList();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            pushCoverHistory();
        }

        function handleCoverDeleteClick(evt, id) {
            if (evt) {
                evt.stopPropagation();
                evt.preventDefault();
            }
            if (!id) return false;
            const el = publicationCoverEditor.state.elements.find(e => e.id === id);
            if (el && el.isBackgroundProxy) {
                alert('The background photo control cannot be deleted.');
                return false;
            }
            if (el && el.locked) {
                alert('This element is locked. Unlock it to make changes.');
                return false;
            }
            pushCoverHistory();
            deleteCoverElementById(id);
            renderCoverElementList();
            if (publicationCoverEditor.state.background) {
                renderCoverOverlay(publicationCoverEditor.state.background);
            }
            renderCoverColorSwatches();
            pushCoverHistory();
            return false;
        }

        function updateCoverFitStatus() {
            const status = publicationCoverEditor.element('coverFitStatus');
            if (!status) return;
            const id = publicationCoverEditor.state.selectedIds?.[0] || publicationCoverEditor.state.selectedId;
            const el = publicationCoverEditor.state.elements.find(element => element.id === id);
            status.textContent = '';
            if (el?.type !== 'text') return;
            const rendered = createCoverTextSvgElement(el);
            const size = Number(rendered.getAttribute('font-size'));
            const overflow = rendered.getAttribute('data-fit-overflow') === '1';
            status.textContent = `Rendered size: ${+size.toFixed(2)} pt.` +
                (overflow ? ' Text overflows; enlarge the text box or choose a shrinking mode.' :
                    size < 4 ? ' Text is very small; enlarge the text box and check readability.' : '');
            status.className = overflow || size < 4 ? 'text-warning' : 'text-muted';
        }

        function syncCoverElementControls() {
            const primaryId = Array.isArray(publicationCoverEditor.state.selectedIds) ? publicationCoverEditor.state.selectedIds[0] : publicationCoverEditor.state.selectedId;
            publicationCoverEditor.state.selectedId = primaryId || publicationCoverEditor.state.selectedId;
            const el = publicationCoverEditor.state.elements.find(e => e.id === primaryId);
            const textControls = publicationCoverEditor.element('coverTextControls');
            if (textControls) textControls.style.display = el?.type === 'text' ? 'contents' : 'none';
            const fittingInput = publicationCoverEditor.element('coverInputFitMode');
            if (fittingInput) {
                fittingInput.value = el?.fitMode || '';
                fittingInput.disabled = !el || el.type !== 'text' || !!el.locked;
            }
            const baselineInput = publicationCoverEditor.element('coverInputBaselineFixed');
            if (baselineInput) {
                baselineInput.checked = !!el?.baselineFixed;
                baselineInput.disabled = el?.type !== 'text' || !!el?.locked || !['line', 'grow', 'sandwich'].includes(el?.fitMode);
            }
            updateCoverFitStatus();
            const containerAlign = publicationCoverEditor.element('coverContainerAlign');
            if (containerAlign) containerAlign.style.display = el?.type === 'text' && el.container ? 'flex' : 'none';
            const setVal = (id, val) => {
                const node = publicationCoverEditor.element(id);
                if (node) node.value = val !== undefined && val !== null ? val : '';
            };
            if (el?.type === 'text') {
                setVal('coverInputAlign', ['center', 'right'].includes(el.align) ? el.align : 'left');
                publicationCoverEditor.element('coverTextCase')?.querySelectorAll('[data-text-case]').forEach(button => {
                    const active = button.getAttribute('data-text-case') === el.textCase;
                    button.setAttribute('aria-pressed', String(active));
                    button.style.background = active ? '#d6dae0' : '';
                    button.style.borderColor = active ? '#8a929a' : '';
                });
                setVal('coverInputLeading', el.leading || '');
                const leadingInput = publicationCoverEditor.element('coverInputLeading');
                if (leadingInput) leadingInput.placeholder = `Auto (${+((el.font?.size || 16) * 1.2).toFixed(1)})`;
            }
            if (!el) {
                setVal('coverInputX', '');
                setVal('coverInputY', '');
                setVal('coverInputW', '');
                setVal('coverInputH', '');
                setVal('coverInputScale', '');
                setVal('coverInputFontSize', '');
                setVal('coverInputColor', '#000000');
                syncCoverHexField('#000000');
                setVal('coverInputStrokeWidth', 0);
                setVal('coverInputOpacity', 100);
                setVal('coverInputOpacityNumber', 100);
                setVal('coverInputText', '');
                setVal('coverInputZ', '');
                setVal('coverInputFontFamily', '');
                setVal('coverInputFontWeight', 'normal');
                setVal('coverInputFontStyle', 'normal');
                updateAspectLockUI();
                updateCoverColorModeUI();
                renderCoverColorSwatches();
                return;
            }

            ensureCoverElementBases(el);
            setVal('coverInputX', el.x || 0);
            setVal('coverInputY', el.y || 0);
            setVal('coverInputW', el.width || 0);
            setVal('coverInputH', el.height || 0);
            setVal('coverInputScale', (el.scale || 1).toFixed(2));
            setVal('coverInputFontSize', el.font?.size || 16);
            const mode = (publicationCoverEditor.state.colorMode === 'stroke') ? 'stroke' : 'fill';
            const currentColorVal = mode === 'stroke' ? (el.stroke || '#333333') : (el.color || '#000000');
            setVal('coverInputColor', currentColorVal);
            syncCoverHexField(currentColorVal);
            const inferredStrokeWidth = (() => {
                if (el.stroke === 'none' || el.stroke === 'transparent') return 0;
                if (el.strokeWidth !== undefined && el.strokeWidth !== null) return el.strokeWidth;
                return 1;
            })();
            setVal('coverInputStrokeWidth', inferredStrokeWidth);
            const opVal = el.opacity !== undefined ? el.opacity : 1;
            setVal('coverInputOpacity', Math.round(opVal * 100));
            setVal('coverInputOpacityNumber', Math.round(opVal * 100));
            setVal('coverInputText', el.text || '');
            setVal('coverInputZ', el.z || 0);
            setVal('coverInputFontFamily', el.font?.family || '');
            updateFontWeightOptionsForFamily(el.font?.family || '', el.font?.weight || '400');
            setVal('coverInputFontWeight', el.font?.weight || 'normal');
            setVal('coverInputFontStyle', el.font?.style || 'normal');
            updateAspectLockUI();
            if (Array.isArray(publicationCoverEditor.state.fontFamilies) && publicationCoverEditor.state.fontFamilies.length) {
                populateFontFamilyOptions(publicationCoverEditor.state.fontFamilies);
            } else {
                populateFontFamilyOptions([]); // default common list
            }
            updateCoverColorModeUI();
            renderCoverColorSwatches();
        }

        function ensureCoverElementBases(el) {
            if (!el) return;
            if (!Number.isFinite(el.baseWidth) || el.baseWidth <= 0) el.baseWidth = Number(el.width) || 1;
            if (!Number.isFinite(el.baseHeight) || el.baseHeight <= 0) el.baseHeight = Number(el.height) || 1;
            if (el.shape === 'polygon' && Array.isArray(el.points)) {
                if (!el.basePoints) {
                    el.basePoints = el.points.map(p => ({
                        x: Number(p.x) || 0,
                        y: Number(p.y) || 0
                    }));
                }
                const bb = getPolygonBBox(el.points);
                if (bb) {
                    el.baseWidth = el.baseWidth || bb.width || 1;
                    el.baseHeight = el.baseHeight || bb.height || 1;
                }
            }
            if (el.shape === 'path') {
                // Always anchor base dims to the path's own viewBox/bbox so scaling matches intrinsic size
                const pvw = Number(el.pathViewW) || Number(el.width) || 1;
                const pvh = Number(el.pathViewH) || Number(el.height) || 1;
                el.baseWidth = Math.max(1, pvw);
                el.baseHeight = Math.max(1, pvh);
                // Guard against tiny or zero dimensions from malformed SVGs
                el.baseWidth = Math.max(1, el.baseWidth);
                el.baseHeight = Math.max(1, el.baseHeight);
                // Keep viewBox dimensions aligned with base dimensions to avoid runaway scale factors
                if (!Number.isFinite(el.pathViewW) || el.pathViewW <= 0) {
                    el.pathViewW = el.baseWidth;
                }
                if (!Number.isFinite(el.pathViewH) || el.pathViewH <= 0) {
                    el.pathViewH = el.baseHeight;
                    // Prefer stroke-width from styles/attr; if stroke is explicitly none and width is missing, keep width at 0
                    const lineStrokeWidthAttr = toNum(node.getAttribute('stroke-width'), NaN);
                    const lineStrokeWidthStyle = toNum(styles['stroke-width'], NaN);
                    if (Number.isFinite(lineStrokeWidthAttr)) {
                        common.strokeWidth = lineStrokeWidthAttr;
                    } else if (Number.isFinite(lineStrokeWidthStyle)) {
                        common.strokeWidth = lineStrokeWidthStyle;
                    } else {
                        common.strokeWidth = (common.stroke === 'none' || common.stroke === 'transparent') ? 0 : 1;
                    }
                    if (common.stroke === 'none' || common.stroke === 'transparent') {
                        common.strokeWidth = 0;
                    }
                    el.width = el.baseWidth;
                }
                if (!Number.isFinite(el.height) || el.height <= 0) {
                    el.height = el.baseHeight;
                }
                el.width = Math.max(1, el.width);
                el.height = Math.max(1, el.height);
                if (!Number.isFinite(el.aspectRatio) || el.aspectRatio <= 0) {
                    el.aspectRatio = el.baseWidth ? (el.baseHeight / el.baseWidth) : null;
                }
                // Keep captured offsets; rendering will normalize by translating -offset to anchor scaling
                if (!Number.isFinite(el.pathOffsetX)) el.pathOffsetX = 0;
                if (!Number.isFinite(el.pathOffsetY)) el.pathOffsetY = 0;
            }
            if (!Number.isFinite(el.rotation)) el.rotation = 0;
            if (!Number.isFinite(el.scale) || el.scale <= 0) {
                const bw = el.baseWidth || 1;
                el.scale = (Number(el.width) || bw) / bw;
                if (!Number.isFinite(el.scale) || el.scale <= 0) el.scale = 1;
            }
        }

        function applyScaleToElement(el, scale) {
            if (el.locked) return;
            ensureCoverElementBases(el);
            const safeScale = Math.max(0.01, scale);
            const bw = Math.max(1, el.baseWidth || 1);
            const bh = Math.max(1, el.baseHeight || 1);
            const cx = (Number(el.x) || 0) + (Number(el.width) || 0) / 2;
            const cy = (Number(el.y) || 0) + (Number(el.height) || 0) / 2;
            if (el.shape === 'polygon' && Array.isArray(el.points) && Array.isArray(el.basePoints)) {
                const bbBase = getPolygonBBox(el.basePoints) || {
                    cx,
                    cy
                };
                const newPts = scalePolygon(el.basePoints, safeScale, safeScale, bbBase.cx ?? cx, bbBase.cy ?? cy);
                const bb = getPolygonBBox(newPts);
                if (bb) {
                    el.points = newPts;
                    el.x = bb.x;
                    el.y = bb.y;
                    el.width = bb.width;
                    el.height = bb.height;
                }
            } else {
                const newW = Math.max(1, bw * safeScale);
                const newH = Math.max(1, bh * safeScale);
                el.width = newW;
                el.height = newH;
                el.x = cx - newW / 2;
                el.y = cy - newH / 2;
            }
            el.scale = safeScale;
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover scale apply', {
                    id: el.id,
                    type: el.type,
                    safeScale,
                    baseWidth: bw,
                    baseHeight: bh,
                    width: el.width,
                    height: el.height,
                    x: el.x,
                    y: el.y
                });
            }
        }

        function getPolygonBBox(points) {
            if (!Array.isArray(points) || !points.length) return null;
            const xs = points.map(p => Number(p.x) || 0);
            const ys = points.map(p => Number(p.y) || 0);
            const minX = Math.min(...xs);
            const maxX = Math.max(...xs);
            const minY = Math.min(...ys);
            const maxY = Math.max(...ys);
            return {
                x: minX,
                y: minY,
                width: maxX - minX,
                height: maxY - minY,
                cx: (minX + maxX) / 2,
                cy: (minY + maxY) / 2
            };
        }

        function translatePolygon(points, dx, dy) {
            return (points || []).map(p => ({
                x: (Number(p.x) || 0) + dx,
                y: (Number(p.y) || 0) + dy
            }));
        }

        function scalePolygon(points, sx, sy, ox, oy) {
            const originX = Number(ox) || 0;
            const originY = Number(oy) || 0;
            return (points || []).map(p => {
                const px = Number(p.x) || 0;
                const py = Number(p.y) || 0;
                return {
                    x: originX + (px - originX) * sx,
                    y: originY + (py - originY) * sy
                };
            });
        }

        function updateCoverElementField(field, value, paletteKey = null) {
            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ? publicationCoverEditor.state.selectedIds : (publicationCoverEditor.state.selectedId ? [publicationCoverEditor.state.selectedId] : []);
            if (!ids.length) return;
            if (field === 'baselineFixed') {
                const selected = publicationCoverEditor.state.elements.filter(el => ids.includes(el.id) && !el.locked);
                if (selected.some(el => el.type !== 'text' || !['line', 'grow', 'sandwich'].includes(el.fitMode))) {
                    alert('A fixed baseline is available only for single-line text fitting.');
                    syncCoverElementControls();
                    return;
                }
            }
            if (field === 'fitMode') {
                if (!['', 'wrap', 'shrink', 'line', 'grow', 'sandwich'].includes(value)) {
                    alert('Select a valid text fitting mode.');
                    syncCoverElementControls();
                    return;
                }
                const selected = publicationCoverEditor.state.elements.filter(el => ids.includes(el.id) && !el.locked);
                if (selected.some(el => el.type !== 'text')) {
                    alert('Text fitting is available only for editable text. Select text elements only.');
                    syncCoverElementControls();
                    return;
                }
                if (value && selected.some(el => !el.container)) {
                    if (!confirm('This text has no container. Use its current text box as the fitting area?')) {
                        syncCoverElementControls();
                        return;
                    }
                }
            }
            if (field === 'color' || field === 'stroke') {
                if (publicationCoverEditor.state.elements.some(el => ids.includes(el.id) && el.type === 'image')) {
                    alert('Images cannot be recolored. Select text, a shape, or an artwork group.');
                    return;
                }
                if (!['none', 'transparent'].includes(value) && !cssColorToHex(String(value))) {
                    alert('Enter a valid solid color.');
                    return;
                }
                if (paletteKey && !coverColorPalette()[paletteKey]) throw new Error(`Unknown cover palette shade: ${paletteKey}`);
            }
            pushCoverHistory();
            const applyTo = publicationCoverEditor.state.elements.filter(e => ids.includes(e.id) && !e.locked);
            if (!applyTo.length) {
                alert('This element is locked. Unlock it to make changes.');
                return;
            }
            applyTo.forEach(el => {
                ensureCoverElementBases(el);
                if (field === 'opacity') {
                    const raw = parseFloat(value);
                    const op = Math.max(0, Math.min(100, isNaN(raw) ? 0 : raw));
                    const frac = op / 100;
                    el.opacity = frac;
                    const num = publicationCoverEditor.element('coverInputOpacityNumber');
                    const rng = publicationCoverEditor.element('coverInputOpacity');
                    if (num) num.value = op;
                    if (rng && rng.value != op) rng.value = op;
                } else if (field === 'baselineFixed') {
                    if (value && !el.baselineFixed) {
                        const rendered = createCoverTextSvgElement(el);
                        el.baselineOffset = Number(rendered.getAttribute('data-first-baseline')) - el.y;
                    }
                    el.baselineFixed = !!value;
                    if (!value) el.baselineOffset = null;
                    el.displayId = cleanCoverArtworkName(el.displayId || el.id).replace(/-baseline-fixed/gi, '') +
                        (value ? '-baseline-fixed' : '');
                } else if (field === 'fitMode') {
                    if (value && !el.container) {
                        el.container = { x: el.x, y: el.y, width: el.width, height: el.height };
                    }
                    el.displayId = cleanCoverArtworkName(el.displayId || el.id).replace(/-fit-[^-]+/i, '') +
                        (value ? `-fit-${value}` : '');
                    el.fitMode = value || null;
                    if (!['line', 'grow', 'sandwich'].includes(value)) {
                        el.baselineFixed = false;
                        el.baselineOffset = null;
                        el.displayId = el.displayId.replace(/-baseline-fixed/gi, '');
                    }
                } else if (field === 'text') {
                    if (el.originalText == null) el.originalText = el.text || '';
                    el.text = value;
                    el.textOverride = value.trim().length > 0;
                } else if (field === 'align') {
                    el.align = ['center', 'right'].includes(value) ? value : 'left';
                } else if (field === 'leading') {
                    const leading = parseFloat(value);
                    el.leading = Number.isFinite(leading) && leading > 0 ? leading : null;
                } else if (field === 'imagePath') {
                    el.imagePath = value;
                } else if (field === 'color') {
                    const wasAbsent = !el.color || ['none', 'transparent'].includes(el.color);
                    if (el.type !== 'group' && wasAbsent && ['none', 'transparent'].includes(value)) return;
                    const next = value || '#000000';
                    el.color = next;
                    el.fill = next;
                    el.stroke = el.stroke === undefined ? 'none' : el.stroke;
                    setCoverElementColorRule(el, 'fill', paletteKey || (['none', 'transparent'].includes(next) ?
                        'none' : `hex-${cssColorToHex(next).slice(1)}`));
                    applyCoverElementColorRules(el, coverColorPalette());
                    console.log('cover element color set', {
                        id: el.id,
                        type: el.type,
                        shape: el.shape,
                        fill: el.fill,
                        stroke: el.stroke,
                        pathDataLen: (el.pathData || '').length
                    });
                } else if (field === 'stroke') {
                    const wasAbsent = !el.stroke || ['none', 'transparent'].includes(el.stroke);
                    if (el.type !== 'group' && wasAbsent && ['none', 'transparent'].includes(value)) return;
                    el.stroke = value || '#333333';
                    setCoverElementColorRule(el, 'stroke', paletteKey || (['none', 'transparent'].includes(el.stroke) ?
                        'none' : `hex-${cssColorToHex(el.stroke).slice(1)}`));
                    applyCoverElementColorRules(el, coverColorPalette());
                    // If any background proxy was edited, push changes to background photo
                    const proxy = applyTo.find(e => e.isBackgroundProxy);
                    if (proxy) {
                        coverRebuildBackgroundSvg(publicationCoverEditor.state.photoHref || proxy.imagePath || '', proxy, 'updateField:stroke');
                    }
                } else if (field === 'strokeWidth') {
                    const w = parseFloat(value);
                    el.strokeWidth = Number.isFinite(w) ? Math.max(0, w) : el.strokeWidth;
                } else if (field === 'width') {
                    if (el.isBackgroundProxy) {
                        coverRebuildBackgroundSvg(publicationCoverEditor.state.photoHref || el.imagePath || '', el, 'updateField:width-pre');
                    }
                    const newW = Math.max(1, parseFloat(value) || 0);
                    const forceFree = el.type === 'text';
                    if (publicationCoverEditor.state.aspectLocked && !forceFree) {
                        const scale = newW / (el.baseWidth || newW || 1);
                        applyScaleToElement(el, scale);
                    } else {
                        el.width = newW;
                        el.scale = newW / (el.baseWidth || newW || 1);
                    }
                    if (el.isBackgroundProxy) {
                        coverRebuildBackgroundSvg(publicationCoverEditor.state.photoHref || el.imagePath || '', el, 'updateField:width-post');
                    }
                } else if (field === 'height') {
                    const newH = Math.max(1, parseFloat(value) || 0);
                    const forceFree = el.type === 'text';
                    if (publicationCoverEditor.state.aspectLocked && !forceFree) {
                        const scale = newH / (el.baseHeight || newH || 1);
                        applyScaleToElement(el, scale);
                    } else {
                        el.height = newH;
                        el.scale = newH / (el.baseHeight || newH || 1);
                    }
                } else if (field === 'scale') {
                    const s = Math.max(0.01, parseFloat(value) || 1);
                    applyScaleToElement(el, s);
                } else {
                    el[field] = parseFloat(value) || 0;
                }
            });
            // If any background proxy was edited, push changes to background photo and ensure base dims are sane
            const proxy = applyTo.find(e => e.isBackgroundProxy);
            if (proxy) {
                if (!Number.isFinite(proxy.baseWidth) || proxy.baseWidth <= 0) proxy.baseWidth = proxy.width || publicationCoverEditor.state.photoFrame?.width || 400;
                if (!Number.isFinite(proxy.baseHeight) || proxy.baseHeight <= 0) proxy.baseHeight = proxy.height || publicationCoverEditor.state.photoFrame?.height || 300;
                coverRebuildBackgroundSvg(publicationCoverEditor.state.photoHref || proxy.imagePath || '', proxy, 'updateField:proxy-edit');
            }
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
            if (['color', 'stroke', 'fitMode', 'baselineFixed'].includes(field)) renderCoverElementList();
            pushCoverHistory();
        }

        function updateCoverElementFont(subField, value) {
            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ? publicationCoverEditor.state.selectedIds : (publicationCoverEditor.state.selectedId ? [publicationCoverEditor.state.selectedId] : []);
            if (!ids.length) return;
            let normalizedVal = value;
            if (subField === 'family' && value) {
                ensureFallbackFontsFromFamilies([value]);
                updateFontWeightOptionsForFamily(value, publicationCoverEditor.element('coverInputFontWeight')?.value || '400');
            }
            if (subField === 'weight') {
                normalizedVal = normalizeFontWeightValue(value);
            }
            pushCoverHistory();
            const applyTo = publicationCoverEditor.state.elements.filter(e => ids.includes(e.id) && !e.locked);
            if (!applyTo.length) {
                alert('This element is locked. Unlock it to make changes.');
                return;
            }
            applyTo.forEach(el => {
                el.font = el.font || {};
                if (subField === 'size') {
                    el.font[subField] = parseFloat(normalizedVal) || 0;
                } else {
                    el.font[subField] = normalizedVal || '';
                }
            });
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
            pushCoverHistory();
            if (subField === 'size') syncCoverElementControls();
        }

        // Moves the selected text box horizontally to its Illustrator container; text alignment within the box is unchanged.
        // Toggles a display case for the selected text boxes; choosing the active case turns it off.
        function setCoverTextCase(textCase) {
            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ?
                publicationCoverEditor.state.selectedIds : [publicationCoverEditor.state.selectedId].filter(Boolean);
            const targets = publicationCoverEditor.state.elements.filter(e => ids.includes(e.id) && e.type === 'text');
            if (!targets.length) return;
            const editable = targets.filter(e => !e.locked);
            if (!editable.length) {
                alert('This element is locked. Unlock it to make changes.');
                return;
            }
            const next = editable.every(el => el.textCase === textCase) ? null : textCase;
            pushCoverHistory();
            editable.forEach(el => { el.textCase = next; });
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
            syncCoverElementControls();
            pushCoverHistory();
        }

        function alignCoverTextToContainer(position) {
            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ?
                publicationCoverEditor.state.selectedIds : [publicationCoverEditor.state.selectedId].filter(Boolean);
            const targets = publicationCoverEditor.state.elements.filter(e => ids.includes(e.id) && e.type === 'text' && e.container);
            if (!targets.length) return;
            const editable = targets.filter(e => !e.locked);
            if (!editable.length) {
                alert('This element is locked. Unlock it to make changes.');
                return;
            }
            pushCoverHistory();
            editable.forEach(el => {
                const box = el.container;
                const width = Number(el.width) || 0;
                el.x = position === 'left' ? box.x :
                    position === 'right' ? box.x + box.width - width :
                    box.x + (box.width - width) / 2;
            });
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
            syncCoverElementControls();
            pushCoverHistory();
        }

        function updateFontWeightOptionsForFamily(family, currentWeight) {
            const weightSel = publicationCoverEditor.element('coverInputFontWeight');
            if (!weightSel) return;
            const fam = normalizeFontFamilyName(family || '').toLowerCase();
            const normalizedCurrent = normalizeFontWeightValue(currentWeight || '400');

            // Catalog of supported weights per allowed family; keep values numeric for CSS
            const catalog = {
                // Weights installed on the server; Debian's Open Sans has no Medium (500).
                'open sans': ['300', '400', '600', '700', '800'],
                'cormorant sc': ['300', '400', '500', '600', '700'],
                'encode sans semi condensed': ['100', '200', '300', '400', '500', '600', '700', '800', '900'],
                'mea culpa': ['400'],
                'oswald': ['200', '300', '400', '500', '600', '700'],
                'poppins': ['100', '200', '300', '400', '500', '600', '700', '800', '900'],
                'arial': ['400', '700'],
                'helvetica': ['400', '700'],
                'times new roman': ['400', '700'],
                'georgia': ['400', '700'],
                'garamond': ['400', '700'],
                'courier new': ['400', '700'],
                'verdana': ['400', '700']
            };

            const weights = catalog[fam] || ['400', '600', '700'];
            const unique = Array.from(new Set(weights));
            weightSel.innerHTML = unique.map(w => `<option value="${w}">${fontWeightLabel(w)}</option>`).join('');

            // Pick the closest available weight; default to 400
            const desired = unique.includes(normalizedCurrent) ? normalizedCurrent : (unique.includes('400') ? '400' : unique[0]);
            weightSel.value = desired;
        }

        function maybeTintSvgImage(el, color, opacity) {
            const isCurrent = publicationCoverEditor.sessionGuard();
            if (!el || !el.imagePath || !el.imagePath.toLowerCase().endsWith('.svg')) return;
            const key = `${el.imagePath}__${color}__${opacity}`;
            if (publicationCoverEditor.tintedSvgCache.has(key)) {
                const cached = publicationCoverEditor.tintedSvgCache.get(key);
                if (cached && cached !== el.tintedImagePath) {
                    el.tintedImagePath = cached;
                    if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
                }
                return;
            }
            // async fetch and tint
            hoaFetch(el.imagePath, {
                credentials: 'same-origin'
            }).then(resp => resp.text()).then(txt => {
                if (!isCurrent()) return;
                // Replace fills and class fills with chosen color
                let patched = txt;
                const hex = (color || '').trim();
                if (hex) {
                    patched = patched.replace(/fill\s*:\s*#[0-9a-fA-F]{3,8}/g, `fill:${hex}`);
                    patched = patched.replace(/fill\s*=\s*"#[0-9a-fA-F]{3,8}"/g, `fill="${hex}"`);
                    patched = patched.replace(/fill\s*=\s*'#[0-9a-fA-F]{3,8}'/g, `fill='${hex}'`);
                    // For paths lacking fill, inject via style on path elements
                    patched = patched.replace(/<path([^>]*?)(?=>)/g, (m, attrs) => {
                        if (/fill\s*=/.test(attrs)) return `<path${attrs}`;
                        const styleMatch = attrs.match(/style\s*=\s*"([^"]*)"/);
                        if (styleMatch) {
                            const newStyle = `${styleMatch[1]};fill:${hex};`;
                            return `<path${attrs.replace(styleMatch[0], `style="${newStyle}"`)}>`;
                        }
                        return `<path${attrs} style="fill:${hex};">`;
                    });
                }
                // Apply opacity if provided
                if (opacity !== undefined) {
                    const op = Number(opacity);
                    if (Number.isFinite(op)) {
                        patched = patched.replace(/fill-opacity\s*:\s*[0-9.]+/g, `fill-opacity:${op}`);
                        patched = patched.replace(/fill-opacity\s*=\s*"[0-9.]+"/g, `fill-opacity="${op}"`);
                        patched = patched.replace(/fill-opacity\s*=\s*'[0-9.]+'/g, `fill-opacity='${op}'`);
                    }
                }
                const blob = new Blob([patched], {
                    type: 'image/svg+xml'
                });
                const url = URL.createObjectURL(blob);
                publicationCoverEditor.tintedSvgCache.set(key, url);
                el.tintedImagePath = url;
                if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
            }).catch(() => {
                if (!isCurrent()) return;
                publicationCoverEditor.tintedSvgCache.set(key, el.imagePath);
            });
        }

        async function seedElementsFromSvg(svgDoc, viewW, viewH) {
            const isCurrent = publicationCoverEditor.sessionGuard();
            if (!svgDoc) return;
            console.log('cover seed start', {
                viewW,
                viewH,
                lineCount: svgDoc.querySelectorAll('line').length,
                path: publicationCoverEditor.templateSource || 'unknown'
            });
            const existingIds = new Set();
            const autoCounters = {
                group: 1,
                text: 1,
                image: 1,
                shape: 1,
                clip: 1
            };
            const ensureId = (typeHint, rawId) => {
                let base = (rawId || '').trim();
                if (!base) {
                    base = `${typeHint || 'element'}_${autoCounters[typeHint] || 1}`;
                    autoCounters[typeHint] = (autoCounters[typeHint] || 1) + 1;
                }
                let finalId = base;
                let bump = 1;
                while (existingIds.has(finalId.toLowerCase())) {
                    finalId = `${base}_${bump++}`;
                }
                return finalId;
            };
            const nodeVisible = (node) => {
                const disp = (node.getAttribute('display') || '').toLowerCase();
                const vis = (node.getAttribute('visibility') || '').toLowerCase();
                const hidden = node.getAttribute('data-hidden');
                const op = parseFloat(node.getAttribute('opacity'));
                if (hidden === '1') return false;
                if (disp === 'none' || vis === 'hidden') return false;
                if (Number.isFinite(op) && op === 0) return false;
                return true;
            };
            const findParentId = (node) => {
                let p = node ? node.parentNode : null;
                while (p && p.nodeType === 1) {
                    const pid = p.getAttribute && p.getAttribute('id');
                    if (pid) return pid.toLowerCase();
                    p = p.parentNode;
                }
                return null;
            };
            const normalizeIdForPrefix = (id) => {
                if (!id) return '';
                // Illustrator often encodes hyphen as _x002d_; normalize so type detection works for element-*, photo-*, etc.
                return id.toLowerCase().replace(/_x002d_/g, '-');
            };
            const idPrefixType = (id) => {
                if (!id) return null;
                const low = normalizeIdForPrefix(id);
                if (low.startsWith('group_') || low.startsWith('group-')) return 'group';
                if (low.startsWith('text_') || low.startsWith('text-')) return 'text';
                if (low.startsWith('photo_') || low.startsWith('photo-') || low.startsWith('image_') || low.startsWith('image-')) return 'image';
                if (low.startsWith('clip_') || low.startsWith('clip-')) return 'clip';
                if (low.startsWith('element_') || low.startsWith('element-')) return 'shape';
                return null;
            };
            const tagType = (tag) => {
                const t = (tag || '').toLowerCase();
                if (t === 'g') return 'group';
                if (t === 'text') return 'text';
                if (t === 'image') return 'image';
                if (t === 'clippath') return 'clip';
                if (['rect', 'ellipse', 'polygon', 'path', 'line'].includes(t)) return 'shape';
                return null;
            };
            // Class styles from <style> blocks, reduced to the properties seeding uses
            const styleMap = Object.fromEntries(Object.entries(parseSvgClassRules(svgDoc)).map(([cls, css]) => {
                const props = {};
                if (css.fill) props.fill = css.fill;
                if (css.opacity) props.opacity = parseFloat(css.opacity);
                if (css['fill-opacity']) props.fillOpacity = parseFloat(css['fill-opacity']);
                if (css.stroke) props.stroke = css.stroke;
                if (css['stroke-width']) props.strokeWidth = parseFloat(css['stroke-width']);
                if (css['stroke-miterlimit']) props.strokeMiterlimit = parseFloat(css['stroke-miterlimit']);
                if (css['font-size']) props.fontSize = parseFloat(css['font-size']);
                if (css['font-family']) props.fontFamily = css['font-family'].replace(/['"]/g, '');
                if (css['font-style']) props.fontStyle = css['font-style'];
                if (css['font-weight']) props.fontWeight = css['font-weight'];
                return [cls, props];
            }));
            const classStyle = (node) => {
                const cls = (node.getAttribute('class') || '').split(/\s+/).filter(Boolean);
                return cls.reduce((acc, c) => Object.assign(acc, styleMap[c] || {}), {});
            };
            const inlineStyle = (node) => {
                const styleTxt = (node && node.getAttribute('style')) || '';
                if (!styleTxt) return {};
                const out = {};
                styleTxt.split(';').forEach(p => {
                    const [k, v] = p.split(':').map(s => s && s.trim());
                    if (!k || !v) return;
                    const key = k.toLowerCase();
                    if (key === 'fill') out.fill = v;
                    if (key === 'fill-opacity') out.fillOpacity = parseFloat(v);
                    if (key === 'opacity') out.opacity = parseFloat(v);
                    if (key === 'stroke') out.stroke = v;
                    if (key === 'stroke-width') out.strokeWidth = parseFloat(v);
                    if (key === 'font-size') out.fontSize = parseFloat(v);
                    if (key === 'font-family') out.fontFamily = v.replace(/['"]/g, '');
                    if (key === 'font-style') out.fontStyle = v;
                    if (key === 'font-weight') out.fontWeight = v;
                });
                return out;
            };
            const mergedStyle = (node) => Object.assign({}, classStyle(node), inlineStyle(node));
            const pickText = (id, fallbackId) => svgDoc.getElementById(id) || (fallbackId ? svgDoc.getElementById(fallbackId) : null);
            const allTexts = Array.from(svgDoc.querySelectorAll('text'));
            const toNum = (v, def = 0) => {
                const n = parseFloat(v);
                return Number.isFinite(n) ? n : def;
            };
            const getOpacity = (node, cls, fallback = 1) => {
                const opAttr = toNum(node.getAttribute('opacity'), NaN);
                const fillOpAttr = toNum(node.getAttribute('fill-opacity'), NaN);
                const clsOp = Number.isFinite(cls.opacity) ? cls.opacity : NaN;
                const clsFillOp = Number.isFinite(cls.fillOpacity) ? cls.fillOpacity : NaN;
                const val = [opAttr, fillOpAttr, clsOp, clsFillOp].find(v => Number.isFinite(v));
                return Number.isFinite(val) ? val : fallback;
            };
            const parseTransformOffset = (node) => {
                const t = (node.getAttribute('transform') || '').trim();
                if (!t) return {
                    tx: 0,
                    ty: 0,
                    a: 1,
                    b: 0,
                    c: 0,
                    d: 1,
                    e: 0,
                    f: 0
                };
                // matrix(a b c d e f)
                const m = t.match(/matrix\s*\(\s*([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s+([\d.+-eE]+)\s*\)/);
                if (m) {
                    const a = parseFloat(m[1]) || 1;
                    const b = parseFloat(m[2]) || 0;
                    const c = parseFloat(m[3]) || 0;
                    const d = parseFloat(m[4]) || 1;
                    const e = parseFloat(m[5]) || 0;
                    const f = parseFloat(m[6]) || 0;
                    const tx = e;
                    const ty = f;
                    return {
                        tx,
                        ty,
                        a,
                        b,
                        c,
                        d,
                        e,
                        f
                    };
                }
                const tr = t.match(/translate\s*\(\s*([\d.+-eE]+)(?:[\s,]+([\d.+-eE]+))?\s*\)/);
                if (tr) {
                    const tx = parseFloat(tr[1]) || 0;
                    const ty = parseFloat(tr[2]) || 0;
                    return {
                        tx,
                        ty,
                        a: 1,
                        b: 0,
                        c: 0,
                        d: 1,
                        e: tx,
                        f: ty
                    };
                }
                return {
                    tx: 0,
                    ty: 0,
                    a: 1,
                    b: 0,
                    c: 0,
                    d: 1,
                    e: 0,
                    f: 0
                };
            };
            const applyMatrix = (mat, x, y) => {
                const a = Number(mat?.a) || 1;
                const b = Number(mat?.b) || 0;
                const c = Number(mat?.c) || 0;
                const d = Number(mat?.d) || 1;
                const e = Number(mat?.e) || 0;
                const f = Number(mat?.f) || 0;
                return {
                    x: (a * x) + (c * y) + e,
                    y: (b * x) + (d * y) + f
                };
            };

            const multiplyMatrix = (m1, m2) => {
                const a1 = m1.a,
                    b1 = m1.b,
                    c1 = m1.c,
                    d1 = m1.d,
                    e1 = m1.e,
                    f1 = m1.f;
                const a2 = m2.a,
                    b2 = m2.b,
                    c2 = m2.c,
                    d2 = m2.d,
                    e2 = m2.e,
                    f2 = m2.f;
                return {
                    a: a1 * a2 + c1 * b2,
                    b: b1 * a2 + d1 * b2,
                    c: a1 * c2 + c1 * d2,
                    d: b1 * c2 + d1 * d2,
                    e: a1 * e2 + c1 * f2 + e1,
                    f: b1 * e2 + d1 * f2 + f1
                };
            };

            const getCumulativeTransform = (node) => {
                let mat = {
                    a: 1,
                    b: 0,
                    c: 0,
                    d: 1,
                    e: 0,
                    f: 0
                };
                let cur = node;
                while (cur && cur !== svgDoc) {
                    const m = parseTransformOffset(cur);
                    mat = multiplyMatrix(mat, m);
                    cur = cur.parentNode;
                }
                return mat;
            };

            const applyMatrixToRect = (mat, x, y, w, h) => {
                const pts = [
                    applyMatrix(mat, x, y),
                    applyMatrix(mat, x + w, y),
                    applyMatrix(mat, x, y + h),
                    applyMatrix(mat, x + w, y + h)
                ];
                const xs = pts.map(p => p.x);
                const ys = pts.map(p => p.y);
                const minX = Math.min(...xs);
                const maxX = Math.max(...xs);
                const minY = Math.min(...ys);
                const maxY = Math.max(...ys);
                return {
                    x: minX,
                    y: minY,
                    width: maxX - minX,
                    height: maxY - minY
                };
            };
            const seededTextNodes = new WeakSet();

            const findTextNodeByIdOrLabel = (id, label) => {
                const byId = pickText(id);
                if (byId) return byId;
                const target = (label || id || '').trim().toLowerCase();
                return allTexts.find(t => (t.textContent || '').trim().toLowerCase() === target) || null;
            };

            const elems = [];
            const sourceOrder = new Map(Array.from(svgDoc.querySelectorAll('*'))
                .map((node, index) => [node, index]));

            // We add groups in DOM order during traversal to preserve stacking
            const addText = (id, label, fillDefault, sizeDefault) => {
                const node = findTextNodeByIdOrLabel(id, label);
                if (!node) return;
                // If the text node already has an id, let generic traversal handle it to avoid duplicates
                if (node.hasAttribute('id')) return;
                const nodeId = ensureId('text', id);
                const transform = getCumulativeTransform(node);
                const clsInline = inlineStyle(node);
                const clsClass = classStyle(node);
                const cls = Object.assign({}, clsClass, clsInline);
                const fsAttr = toNum(node.getAttribute('font-size'), NaN);
                const fsInline = Number.isFinite(cls.fontSize) ? cls.fontSize : NaN;
                const fsClass = Number.isFinite(clsClass.fontSize) ? clsClass.fontSize : NaN;
                let fs = Number.isFinite(fsAttr) ? fsAttr : (Number.isFinite(fsClass) ? fsClass : sizeDefault);
                const first = node.querySelector('tspan') || node;
                const x = toNum(first.getAttribute('x') ?? node.getAttribute('x'), 0);
                const y = toNum(first.getAttribute('y') ?? node.getAttribute('y'), 0);
                const fill = clsInline.fill || node.getAttribute('fill') || clsClass.fill || fillDefault;
                const mapped = applyMatrix(transform, x, y);
                const text = (node.textContent || '').trim();
                const familyAttr = normalizeFontFamilyName(node.getAttribute('font-family'));
                if (familyAttr) {
                    addFontFamilyCandidate(familyAttr);
                }
                const textEl = {
                    id: nodeId.toLowerCase(),
                    displayId: label || id,
                    type: 'text',
                    parentId: findParentId(node),
                    x: mapped.x,
                    y: mapped.y - fs,
                    width: viewW * 0.8,
                    height: fs * 1.2,
                    color: fill,
                    opacity: getOpacity(node, cls, 1),
                    font: {
                        size: fs,
                        weight: cls.fontWeight || 'normal',
                        style: cls.fontStyle || 'normal',
                        family: familyAttr || normalizeFontFamilyName(cls.fontFamily) || ''
                    },
                    text,
                    colorFromStyle: Boolean(clsInline.fill || clsClass.fill),
                    z: sourceOrder.get(node)
                };
                ensureCoverElementBases(textEl);
                elems.push(textEl);
                existingIds.add(textEl.id);
                seededTextNodes.add(node);
            };
            // Use empty default fills so dialog accent recoloring can apply when no explicit fill is present
            addText('Title', 'Title', '', 36);
            addText('Subtitle', 'Subtitle', '', 24);
            addText('Date', 'Date', '', 18);
            addText('Byline', 'Byline', '', 18);

            // Skip auto-seeding the photo image; background renders it from SVG
            let backgroundPhotoFrame = null;
            let backgroundPhotoId = null;
            const photoNode = findCoverPhotoNode(svgDoc);
            if (photoNode) {
                try {
                    backgroundPhotoFrame = readCoverPhotoFrame(photoNode);
                    if (backgroundPhotoFrame) backgroundPhotoFrame.parentId = findParentId(photoNode);
                    backgroundPhotoId = photoNode.getAttribute('id') || null;
                    const hrefRaw = photoNode.getAttribute('href') || photoNode.getAttribute('xlink:href') || '';
                    if (hrefRaw) {
                        publicationCoverEditor.state.photoHref = hrefRaw;
                    }
                } catch (_e) {}
            }

            // Named shapes
            const pointsBBox = (pts) => {
                return getPolygonBBox(parsePolygonPoints(pts));
            };

            const pushShape = (id, fallback) => {
                const node = svgDoc.getElementById(id) || (fallback ? svgDoc.getElementById(fallback) : null);
                if (!node) return;
                const nodeId = ensureId('shape', id); // This line is unchanged
                const {
                    tx,
                    ty
                } = parseTransformOffset(node);
                let x = toNum(node.getAttribute('x'), 0) + tx;
                let y = toNum(node.getAttribute('y'), 0) + ty;
                let w = toNum(node.getAttribute('width'), 100);
                let h = toNum(node.getAttribute('height'), 100);
                const tag = (node.tagName || '').toLowerCase();
                let points = null;
                let pathData = '';
                let shapeOffsetX = 0;
                let shapeOffsetY = 0;
                let shapeViewW = w;
                let shapeViewH = h;
                if (tag === 'polygon' && node.getAttribute('points')) {
                    const bb = pointsBBox(node.getAttribute('points'));
                    if (bb) {
                        x = bb.x + tx;
                        y = bb.y + ty;
                        w = bb.width;
                        h = bb.height;
                    }
                    points = parsePolygonPoints(node.getAttribute('points'));
                }
                if (tag === 'path') {
                    pathData = node.getAttribute('d') || '';
                    // best-effort bbox for path
                    try {
                        const bb = node.getBBox();
                        if (bb) {
                            x = bb.x + tx;
                            y = bb.y + ty;
                            w = bb.width;
                            h = bb.height;
                            // Capture offsets so rendering can normalize path origin
                            shapeOffsetX = bb.x;
                            shapeOffsetY = bb.y;
                            shapeViewW = bb.width;
                            shapeViewH = bb.height;
                            if (window?.HOA_CONFIG?.debug) {
                                console.debug('cover path seed bbox', {
                                    id,
                                    rawId: node.getAttribute('id'),
                                    bbx: bb.x,
                                    bby: bb.y,
                                    bbw: bb.width,
                                    bbh: bb.height,
                                    tx,
                                    ty
                                });
                            }
                        }
                    } catch (_e) {}
                }
                // If still missing dimensions, try getBBox
                if (!w || !h) {
                    try {
                        const bb = node.getBBox();
                        if (bb) {
                            x = bb.x + tx;
                            y = bb.y + ty;
                            w = bb.width;
                            h = bb.height;
                            if (tag === 'path') {
                                shapeOffsetX = shapeOffsetX ?? bb.x;
                                shapeOffsetY = shapeOffsetY ?? bb.y;
                                shapeViewW = shapeViewW ?? bb.width;
                                shapeViewH = shapeViewH ?? bb.height;
                                if (window?.HOA_CONFIG?.debug) {
                                    console.debug('cover path seed bbox (fallback)', {
                                        id,
                                        rawId: node.getAttribute('id'),
                                        bbx: bb.x,
                                        bby: bb.y,
                                        bbw: bb.width,
                                        bbh: bb.height,
                                        tx,
                                        ty
                                    });
                                }
                            }
                        }
                    } catch (_e) {}
                }
                const clsInline = inlineStyle(node);
                const clsClass = classStyle(node);
                const cls = Object.assign({}, clsClass, clsInline);
                const fill = clsInline.fill || node.getAttribute('fill') || clsClass.fill || '#cccccc';
                let stroke = clsInline.stroke || node.getAttribute('stroke') || clsClass.stroke || 'none';
                if (stroke === 'transparent') stroke = 'none';
                let strokeWidth = Number.isFinite(clsInline.strokeWidth) ? clsInline.strokeWidth : toNum(node.getAttribute('stroke-width'), clsClass.strokeWidth ?? NaN);
                if (!Number.isFinite(strokeWidth)) {
                    strokeWidth = (stroke === 'none' || stroke === 'transparent') ? 0 : 1;
                }
                if (stroke === 'none' || stroke === 'transparent') {
                    strokeWidth = 0;
                }
                const opacity = getOpacity(node, cls, 1);
                const shapeEl = {
                    id: nodeId.toLowerCase(),
                    displayId: id,
                    type: 'shape',
                    shape: points ? 'polygon' : (tag === 'ellipse' ? 'ellipse' : (tag === 'path' ? 'path' : (tag === 'line' ? 'line' : 'rect'))),
                    parentId: findParentId(node),
                    points: points || undefined,
                    pathData: pathData || undefined,
                    x,
                    y,
                    width: w,
                    height: h,
                    pathOffsetX: typeof shapeOffsetX === 'number' ? shapeOffsetX : 0,
                    pathOffsetY: typeof shapeOffsetY === 'number' ? shapeOffsetY : 0,
                    pathViewW: typeof shapeViewW === 'number' ? shapeViewW : w,
                    pathViewH: typeof shapeViewH === 'number' ? shapeViewH : h,
                    color: fill,
                    stroke,
                    strokeWidth,
                    opacity: opacity,
                    colorFromStyle: Boolean(clsInline.fill || clsClass.fill),
                    strokeFromStyle: Boolean(clsInline.stroke || clsClass.stroke || Number.isFinite(clsInline.strokeWidth) || Number.isFinite(clsClass.strokeWidth)),
                    z: sourceOrder.get(node)
                };
                if (tag === 'line') {
                    shapeEl.x1 = toNum(node.getAttribute('x1'), x);
                    shapeEl.y1 = toNum(node.getAttribute('y1'), y);
                    shapeEl.x2 = toNum(node.getAttribute('x2'), x + w);
                    shapeEl.y2 = toNum(node.getAttribute('y2'), y + h);
                    // Recompute width/height from endpoints to preserve horizontal/vertical intent
                    shapeEl.width = Math.abs(shapeEl.x2 - shapeEl.x1) || w || 1;
                    shapeEl.height = Math.abs(shapeEl.y2 - shapeEl.y1) || h || 1;
                    console.log('cover seed line', {
                        id: shapeEl.id,
                        rawId: node.getAttribute('id'),
                        cls: node.getAttribute('class') || '',
                        stroke: stroke,
                        strokeWidth: strokeWidth,
                        inlineStroke: clsInline.stroke,
                        inlineStrokeWidth: clsInline.strokeWidth,
                        clsStroke: cls.stroke,
                        clsStrokeWidth: cls.strokeWidth,
                        x1: shapeEl.x1,
                        y1: shapeEl.y1,
                        x2: shapeEl.x2,
                        y2: shapeEl.y2,
                        width: shapeEl.width,
                        height: shapeEl.height
                    });
                }
                if (window?.HOA_CONFIG?.debug && shapeEl.shape === 'path') {
                    console.debug('cover path seed final', {
                        id: shapeEl.id,
                        displayId: shapeEl.displayId,
                        x: shapeEl.x,
                        y: shapeEl.y,
                        width: shapeEl.width,
                        height: shapeEl.height,
                        pathOffsetX: shapeEl.pathOffsetX,
                        pathOffsetY: shapeEl.pathOffsetY,
                        pathViewW: shapeEl.pathViewW,
                        pathViewH: shapeEl.pathViewH,
                        baseWidth: shapeEl.baseWidth,
                        baseHeight: shapeEl.baseHeight
                    });
                }
                ensureCoverElementBases(shapeEl);
                elems.push(shapeEl);
                existingIds.add(shapeEl.id);
            };
            // Rely on generic traversal for named shapes to preserve DOM order

            // Generic traversal to capture remaining nodes (including groups) with hierarchy
            const decodeId = (id) => {
                if (!id) return '';
                let s = id;
                s = s.replace(/_x5f_/gi, '_'); // underscore
                s = s.replace(/_x002d_/gi, '-'); // dash
                s = s.replace(/_x3c_/gi, ''); // strip encoded '<'
                s = s.replace(/_x3e_/gi, ''); // strip encoded '>'
                s = s.replace(/^_+|_+$/g, ''); // trim leading/trailing underscores
                return s;
            };
            const deriveDisplayId = (rawId, resolvedType) => {
                if (!rawId) return rawId;
                const decoded = decodeId(rawId);
                const m = decoded.match(/^element_(?:x5f_)?(.+)/i);
                if (m && m[1]) return m[1];
                return decoded;
            };

            const addGenericNode = (node, parentId = null) => {
                if (!node || node.nodeType !== 1) return;
                if (seededTextNodes.has(node)) return; // already added via seeding
                const tag = (node.tagName || '').toLowerCase();
                const traverseKids = () => Array.from(node.children || []).forEach(child => addGenericNode(child, parentId));
                // Skip non-rendering containers; only descend
                if (['defs', 'metadata', 'style', 'title', 'desc'].includes(tag)) return traverseKids();
                // Skip masks/patterns/clipPath as elements; descend to allow contained shapes to surface
                if (['mask', 'pattern', 'clippath'].includes(tag)) return traverseKids();
                // Skip <use> entirely (avoid duplicates); we can inline later if needed
                if (tag === 'use') return;

                let rawId = node.getAttribute('id') || '';
                // If a text node lacks id, derive one from its content to preserve ordering without duplication
                if (!rawId && tag === 'text') {
                    if (seededTextNodes.has(node)) return traverseKids();
                    const txt = (node.textContent || '').trim() || 'text';
                    rawId = txt.toLowerCase().replace(/[^a-z0-9]+/g, '_');
                    // If this derived id already exists (e.g., Title/Date/Byline placeholders), skip to avoid dup
                    if (existingIds.has(rawId)) return traverseKids();
                }
                // Only surface elements that carry an id; unnamed non-text nodes create noise
                if (!rawId) return traverseKids();
                const typeFromTag = tagType(tag);
                const typeFromPrefix = idPrefixType(rawId);
                let resolvedType = typeFromTag || typeFromPrefix;

                // Fallback: only treat unknown ids as shapes if the tag is shape-like or carries geometry
                if (!resolvedType && rawId) {
                    const hasGeomAttrs = node.hasAttribute('d') || node.hasAttribute('points') || node.hasAttribute('x') || node.hasAttribute('y') || node.hasAttribute('width') || node.hasAttribute('height');
                    const shapeLikeTag = ['rect', 'ellipse', 'polygon', 'path', 'circle', 'line', 'polyline'].includes(tag);
                    if (shapeLikeTag || hasGeomAttrs) {
                        resolvedType = 'shape';
                    }
                }

                if (!resolvedType) {
                    // Non-rendering/container node (e.g., switch); still walk its children
                    return traverseKids();
                }

                // Only create elements for drawable tags or groups; otherwise just walk children
                const drawableTags = ['polygon', 'path', 'rect', 'ellipse', 'line', 'polyline', 'image', 'text'];
                const isGroup = tag === 'g';
                const isDrawable = drawableTags.includes(tag);
                if (!(isGroup || isDrawable || resolvedType === 'clip')) {
                    return traverseKids();
                }
                const nodeId = ensureId(resolvedType, rawId);
                const nodeIdLower = nodeId.toLowerCase();
                if (!existingIds.has(nodeIdLower)) {
                    const vis = nodeVisible(node);
                    const clipPathAttr = node.getAttribute('clip-path') || '';
                    let clipPathId = null;
                    let clipPathDef = null;
                    if (clipPathAttr) {
                        const m = clipPathAttr.match(/#([^\)]+)/);
                        if (m && m[1]) {
                            clipPathId = m[1];
                            const clipNode = svgDoc.getElementById(clipPathId);
                            if (clipNode) {
                                clipPathDef = clipNode.outerHTML;
                            }
                        }
                    }

                    const baseEl = {
                        id: nodeIdLower,
                        displayId: deriveDisplayId(rawId, resolvedType) || rawId || nodeId,
                        type: resolvedType,
                        parentId: parentId || findParentId(node),
                        visible: vis,
                        z: sourceOrder.get(node),
                        clipPath: clipPathAttr || '',
                        clipPathId,
                        clipPathDef
                    };
                    if (resolvedType === 'group') {
                        elems.push(baseEl);
                        existingIds.add(baseEl.id);
                    } else if (resolvedType === 'text') {
                        // Fallback text: bbox-based sizing
                        const transform = getCumulativeTransform(node);
                        const {
                            tx,
                            ty
                        } = transform;
                        let x = toNum(node.getAttribute('x'), 0);
                        let y = toNum(node.getAttribute('y'), 0);
                        let w = viewW * 0.8;
                        let h = 24;
                        const clsInline = inlineStyle(node);
                        const clsClass = classStyle(node);
                        const cls = Object.assign({}, clsClass, clsInline);
                        let fs = toNum(node.getAttribute('font-size'), Number.isFinite(cls.fontSize) ? cls.fontSize : 24);
                        try {
                            const bb = node.getBBox();
                            if (bb) {
                                x = bb.x;
                                y = bb.y;
                                w = bb.width || w;
                                h = bb.height || h;
                                fs = Math.max(fs, bb.height || fs);
                            }
                        } catch (_e) {}
                        // Apply cumulative transform to anchor (and indirectly to bbox)
                        const mapped = applyMatrix(transform, x, y);
                        x = mapped.x;
                        y = mapped.y;
                        const fill = clsInline.fill || node.getAttribute('fill') || clsClass.fill || '#000000';
                        const text = (node.textContent || '').trim();
                        const fam = normalizeFontFamilyName(node.getAttribute('font-family')) || normalizeFontFamilyName(cls.fontFamily) || '';
                        const textEl = Object.assign(baseEl, {
                            x,
                            y,
                            width: w,
                            height: h || fs * 1.2,
                            color: fill,
                            opacity: getOpacity(node, cls, 1),
                            font: {
                                size: fs,
                                weight: cls.fontWeight || 'normal',
                                style: cls.fontStyle || 'normal',
                                family: fam
                            },
                            text,
                            colorFromStyle: Boolean(clsInline.fill || clsClass.fill)
                        });
                        ensureCoverElementBases(textEl);
                        elems.push(textEl);
                        existingIds.add(textEl.id);
                    } else if (resolvedType === 'image') {
                        const {
                            tx,
                            ty
                        } = parseTransformOffset(node);
                        let x = toNum(node.getAttribute('x'), 0) + tx;
                        let y = toNum(node.getAttribute('y'), 0) + ty;
                        let w = toNum(node.getAttribute('width'), 100);
                        let h = toNum(node.getAttribute('height'), 100);
                        try {
                            const bb = node.getBBox();
                            if (bb) {
                                if (!w) w = bb.width;
                                if (!h) h = bb.height;
                                if (!x) x = bb.x + tx;
                                if (!y) y = bb.y + ty;
                            }
                        } catch (_e) {}
                        const cls = mergedStyle(node);
                        const href = node.getAttribute('href') || node.getAttribute('xlink:href') || '';
                        const imgEl = Object.assign(baseEl, {
                            type: 'image',
                            x,
                            y,
                            width: w,
                            height: h,
                            opacity: getOpacity(node, cls, 1),
                            imagePath: href || '',
                            baseWidth: w,
                            baseHeight: h,
                            scale: 1
                        });
                        ensureCoverElementBases(imgEl);
                        elems.push(imgEl);
                        existingIds.add(imgEl.id);
                    } else if (resolvedType === 'shape' || resolvedType === 'clip') {
                        const {
                            tx,
                            ty
                        } = parseTransformOffset(node);
                        let x = toNum(node.getAttribute('x'), 0) + tx;
                        let y = toNum(node.getAttribute('y'), 0) + ty;
                        let w = toNum(node.getAttribute('width'), 100);
                        let h = toNum(node.getAttribute('height'), 100);
                        let points = null;
                        let pathData = '';
                        if (tag === 'polygon' && node.getAttribute('points')) {
                            points = parsePolygonPoints(node.getAttribute('points'));
                            const bb = getPolygonBBox(points);
                            if (bb) {
                                x = bb.x + tx;
                                y = bb.y + ty;
                                w = bb.width;
                                h = bb.height;
                            }
                        }
                        if (tag === 'path') {
                            pathData = node.getAttribute('d') || '';
                            try {
                                const bb = node.getBBox();
                                if (bb) {
                                    x = bb.x + tx;
                                    y = bb.y + ty;
                                    w = bb.width;
                                    h = bb.height;
                                }
                            } catch (_e) {}
                        }
                        if (tag === 'line') {
                            // Derive dimensions from endpoints; fall back to bbox if needed
                            const x1 = toNum(node.getAttribute('x1'), x);
                            const y1 = toNum(node.getAttribute('y1'), y);
                            const x2 = toNum(node.getAttribute('x2'), x + w);
                            const y2 = toNum(node.getAttribute('y2'), y + h);
                            const minX = Math.min(x1, x2);
                            const minY = Math.min(y1, y2);
                            const lineW = Math.max(1, Math.abs(x2 - x1));
                            const lineH = Math.max(1, Math.abs(y2 - y1));
                            x = minX;
                            y = minY;
                            w = lineW;
                            h = lineH;
                        }
                        if (!w || !h) {
                            try {
                                const bb = node.getBBox();
                                if (bb) {
                                    x = bb.x + tx;
                                    y = bb.y + ty;
                                    w = bb.width;
                                    h = bb.height;
                                }
                            } catch (_e) {}
                        }
                        const clsInline = inlineStyle(node);
                        const clsClass = classStyle(node);
                        const cls = Object.assign({}, clsClass, clsInline);
                        const fill = node.getAttribute('fill') || clsInline.fill || clsClass.fill || '#cccccc';
                        let stroke = node.getAttribute('stroke') || clsInline.stroke || clsClass.stroke || 'none';
                        if (stroke === 'transparent') stroke = 'none';
                        let strokeWidth = Number.isFinite(clsInline.strokeWidth) ? clsInline.strokeWidth : toNum(node.getAttribute('stroke-width'), clsClass.strokeWidth ?? NaN);
                        if (!Number.isFinite(strokeWidth)) {
                            strokeWidth = (stroke === 'none' || stroke === 'transparent') ? 0 : 1;
                        }
                        if (stroke === 'none' || stroke === 'transparent') {
                            strokeWidth = 0;
                        }
                        const opacity = getOpacity(node, cls, 1);
                        const shapeType = points ? 'polygon' : (tag === 'ellipse' ? 'ellipse' : (tag === 'path' ? 'path' : (tag === 'line' || tag === 'polyline' ? 'line' : 'rect')));
                        const shapeEl = Object.assign(baseEl, {
                            type: resolvedType === 'clip' ? 'clip' : 'shape',
                            shape: shapeType,
                            points: points || undefined,
                            pathData: pathData || undefined,
                            x,
                            y,
                            width: w,
                            height: h,
                            color: fill,
                            stroke,
                            strokeWidth,
                            opacity: opacity,
                            colorFromStyle: Boolean(clsInline.fill || clsClass.fill),
                            strokeFromStyle: Boolean(clsInline.stroke || clsClass.stroke || Number.isFinite(clsInline.strokeWidth) || Number.isFinite(clsClass.strokeWidth))
                        });
                        if (shapeType === 'line') {
                            shapeEl.x1 = toNum(node.getAttribute('x1'), x);
                            shapeEl.y1 = toNum(node.getAttribute('y1'), y);
                            shapeEl.x2 = toNum(node.getAttribute('x2'), x + w);
                            shapeEl.y2 = toNum(node.getAttribute('y2'), y + h);
                            shapeEl.width = Math.abs(shapeEl.x2 - shapeEl.x1) || shapeEl.width || 1;
                            shapeEl.height = Math.abs(shapeEl.y2 - shapeEl.y1) || shapeEl.height || 1;
                            console.log('cover generic line', {
                                id: shapeEl.id,
                                rawId: rawId,
                                cls: node.getAttribute('class') || '',
                                stroke: stroke,
                                strokeWidth: strokeWidth,
                                inlineStroke: clsInline.stroke,
                                inlineStrokeWidth: clsInline.strokeWidth,
                                clsStroke: cls.stroke,
                                clsStrokeWidth: cls.strokeWidth,
                                x1: shapeEl.x1,
                                y1: shapeEl.y1,
                                x2: shapeEl.x2,
                                y2: shapeEl.y2,
                                width: shapeEl.width,
                                height: shapeEl.height
                            });
                        }
                        ensureCoverElementBases(shapeEl);
                        elems.push(shapeEl);
                        existingIds.add(shapeEl.id);
                    }
                }
                // Ensure the parent id we pass is stable (the id we resolved for this node)
                const nextParentId = nodeIdLower;
                // Recurse children
                Array.from(node.children || []).forEach(child => addGenericNode(child, nextParentId));
            };

            const svgRoot = svgDoc.documentElement;
            Array.from(svgRoot.children || []).forEach(child => addGenericNode(child, null));

            publicationCoverEditor.state.photoFrame = backgroundPhotoFrame;
            publicationCoverEditor.state.photoId = backgroundPhotoId;

            // Drop empty groups that have no children to avoid listing inert containers
            const childrenByParent = new Map();
            elems.forEach(el => {
                const p = (el.parentId || '').toLowerCase();
                if (!p) return;
                if (!childrenByParent.has(p)) childrenByParent.set(p, []);
                childrenByParent.get(p).push(el.id);
            });
            const hasChildren = (id) => (childrenByParent.get(id) || []).length > 0;
            const filtered = elems.filter(el => (el.type || '').toLowerCase() !== 'group' || hasChildren(el.id));
            // Drop duplicate background photo_1 when an explicit photo-* exists
            const images = filtered.filter(el => (el.type || '').toLowerCase() === 'image');
            const hasNamedPhoto = images.some(img => img.displayId && img.displayId !== 'photo_1');
            const protectedIds = (() => {
                try {
                    const ids = new Set();
                    const findClipId = (imgNode) => {
                        let cur = imgNode;
                        while (cur && cur.nodeType === 1) {
                            const cp = cur.getAttribute && cur.getAttribute('clip-path');
                            if (cp && cp.match(/url\(#.+\)/i)) {
                                return cp.replace(/.*url\(#([^\)]+)\).*/, '$1');
                            }
                            cur = cur.parentNode;
                        }
                        return null;
                    };
                    const imgNodes = Array.from(svgDoc.querySelectorAll('image'));
                    for (const imgNode of imgNodes) {
                        const cid = findClipId(imgNode);
                        if (cid) {
                            ids.add(cid.toLowerCase());
                            if (imgNode.id) ids.add(imgNode.id.toLowerCase());
                            break; // first clipped image treated as background photo
                        }
                    }
                    return ids;
                } catch (_e) {
                    return new Set();
                }
            })();

            let finalFiltered = filtered.filter(el => {
                if (/-container$/i.test(parseCoverColorName(el.displayId || el.id).base)) return false;
                if ((el.type || '').toLowerCase() !== 'image') return true;
                if (el.displayId === 'photo_1' && hasNamedPhoto) return false;
                const idLower = (el.id || el.displayId || '').toLowerCase();
                if (protectedIds.size && protectedIds.has(idLower)) return false;
                return true;
            });
            // Legacy templates keep fields at the SVG root; reuse explicit-overlay text/container layout.
            const rootContainers = Array.from(svgRoot.children).filter(node =>
                /-container$/i.test(parseCoverColorName(node.getAttribute('data-name') || node.id).base));
            if (rootContainers.length) {
                const textDoc = svgDoc.cloneNode(true);
                const overlay = textDoc.createElementNS('http://www.w3.org/2000/svg', 'g');
                overlay.setAttribute('id', 'hoakit-overlays');
                const fieldNames = new Set(rootContainers.map(node =>
                    parseCoverColorName(node.getAttribute('data-name') || node.id).base.toLowerCase().replace(/-container$/, '')));
                Array.from(textDoc.documentElement.children).forEach(node => {
                    const name = parseCoverColorName(node.getAttribute('data-name') || node.id).base.toLowerCase();
                    if (/-container$/i.test(name) || (node.localName === 'text' && fieldNames.has(name))) {
                        overlay.appendChild(node);
                    }
                });
                textDoc.documentElement.appendChild(overlay);
                const textElements = new Map(extractOverlayElements(textDoc, 'legacy-text-containers')
                    .filter(el => el.type === 'text').map(el => [el.id, el]));
                finalFiltered = finalFiltered.map(el => textElements.has(el.id) ?
                    { ...textElements.get(el.id), z: el.z } : el);
            }
            // Reassign z based on DOM traversal order to match source stacking
            finalFiltered.sort((a, b) => a.z - b.z);
            finalFiltered.forEach((el, idx) => {
                el.z = idx;
            });

            elems.length = 0;
            finalFiltered.forEach(el => elems.push(el));

            if (elems.length) {
                // Debug aid: log imported element ids/types to verify naming and presence
                if (window?.HOA_CONFIG?.debug) {
                    try {
                        console.info('Cover import elements', elems.map(el => ({
                            id: el.id,
                            displayId: el.displayId,
                            type: el.type,
                            parentId: el.parentId
                        })));
                    } catch (_e) {}
                }
                publicationCoverEditor.state.elements = normalizeCoverElements(elems);
                publicationCoverEditor.state.selectedIds = [elems[0].id];
                publicationCoverEditor.state.selectedId = elems[0].id;
                if (fontCandidates.size) {
                    publicationCoverEditor.state.fontFamilies = Array.from(fontCandidates);
                }
                await applyCoverTextFromDialog();
                if (!isCurrent()) return;
                await maybeApplyAccentPaletteToElements();
                if (!isCurrent()) return;
                pushCoverHistory();
            }
        }

        function addFontFamilyCandidate(fam) {
            const f = normalizeFontFamilyName((fam || '').trim());
            if (!f) return;
            fontCandidates.add(f.replace(/['"]/g, ''));
        }

        function nudgeCoverZ(delta) {
            const ids = Array.isArray(publicationCoverEditor.state.selectedIds) && publicationCoverEditor.state.selectedIds.length ? publicationCoverEditor.state.selectedIds : (publicationCoverEditor.state.selectedId ? [publicationCoverEditor.state.selectedId] : []);
            if (!ids.length) return;
            pushCoverHistory();
            const targets = publicationCoverEditor.state.elements.filter(e => ids.includes(e.id) && !e.locked);
            if (!targets.length) {
                alert('This element is locked. Unlock it to make changes.');
                return;
            }
            targets.forEach(el => {
                el.z = (el.z || 0) + delta;
            });
            renderCoverElementList();
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
            pushCoverHistory();
        }

        function nextElementId(prefix) {
            const existing = (publicationCoverEditor.state.elements || []).map(e => e.id || '');
            let maxN = 0;
            existing.forEach(id => {
                const m = id.match(new RegExp('^' + prefix + '_(\\d+)$'));
                if (m) {
                    const n = parseInt(m[1], 10);
                    if (Number.isFinite(n) && n > maxN) maxN = n;
                }
            });
            return `${prefix}_${maxN + 1}`;
        }

        function insertCoverElementAtTop(newEl, selectId) {
            publicationCoverEditor.state.elements = [newEl, ...(publicationCoverEditor.state.elements || [])];
            publicationCoverEditor.state.selectedIds = [selectId || newEl.id];
            publicationCoverEditor.state.selectedId = selectId || newEl.id;
            renderCoverElementList();
            if (publicationCoverEditor.state.background) renderCoverOverlay(publicationCoverEditor.state.background);
        }

        function addCoverImageElement() {
            const id = nextElementId('image');
            const newEl = {
                id,
                displayId: id,
                type: 'image',
                x: 200,
                y: 200,
                width: 400,
                height: 300,
                opacity: 1,
                z: (publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 0),
                imagePath: '',
                baseWidth: 400,
                baseHeight: 300,
                scale: 1,
                visible: true
            };
            insertCoverElementAtTop(newEl, id);
            openCoverImageBrowser(id, publicationCoverEditor);
            pushCoverHistory();
        }

        function ensureUserPhotoElement() {
            const existing = publicationCoverEditor.state.elements.find(e => e.id === 'photo_user');
            if (existing) return existing.id;
            let frame = publicationCoverEditor.state.photoFrame;
            // Fallback: synthesize a frame from saved photoHref dimensions so local templates remain editable
            if (!frame || !Number.isFinite(frame.width) || !Number.isFinite(frame.height)) {
                if (publicationCoverEditor.state.photoHref || publicationCoverEditor.state.photoLocalPath) {
                    const bg = publicationCoverEditor.state.background;
                    frame = {
                        x: 0,
                        y: 0,
                        width: bg?.width || 800,
                        height: bg?.height || 1100,
                        intrinsicWidth: bg?.width || 800,
                        intrinsicHeight: bg?.height || 1100,
                        originalTransform: ''
                    };
                    publicationCoverEditor.state.photoFrame = frame;
                }
            }
            if (!frame || !Number.isFinite(frame.width) || !Number.isFinite(frame.height)) {
                alert('This cover template does not define a replaceable photo frame.');
                return null;
            }
            const zTop = publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 0;
            const imgEl = {
                id: 'photo_user',
                displayId: 'photo_1 (background)',
                type: 'image',
                x: frame.x,
                y: frame.y,
                width: frame.width || frame.intrinsicWidth || 400,
                height: frame.height || frame.intrinsicHeight || 300,
                baseWidth: frame.width || frame.intrinsicWidth || 400,
                baseHeight: frame.height || frame.intrinsicHeight || 300,
                opacity: 1,
                z: zTop,
                imagePath: publicationCoverEditor.state.photoHref || '',
                scale: 1,
                parentId: frame.parentId || null,
                visible: true,
                isBackgroundProxy: true,
                targetPhotoId: publicationCoverEditor.state.photoId || 'photo_x5F_1'
            };
            insertCoverElementAtTop(imgEl, 'photo_user');
            ensureCoverElementBases(imgEl);
            return 'photo_user';
        }

        function changeCoverPhoto() {
            const targetId = ensureUserPhotoElement();
            if (!targetId) return;
            publicationCoverEditor.state.photoTargetId = targetId;
            toggleInlineCoverPhotoChooser(true);
            refreshInlineCoverPhotoChooser();
        }

        function toggleInlineCoverPhotoChooser(show) {
            const panel = publicationCoverEditor.element('coverInlinePhotoChooser');
            if (!panel) return;
            panel.style.display = show ? 'block' : 'none';
        }

        function renderInlineCoverPhotoChooserItems(items = []) {
            const grid = publicationCoverEditor.element('coverInlinePhotoChooserGrid');
            if (!grid) return;
            if (!Array.isArray(items) || items.length === 0) {
                grid.innerHTML = '<div style="padding:12px; color:#666; font-size:0.85em;">No images found in images-md.</div>';
                return;
            }

            const html = items.map((item) => {
                const name = String(item.name || 'image');
                const safeName = name.replace(/"/g, '&quot;');
                const safePath = String(item.path || '').replace(/"/g, '&quot;');
                const safeUrl = String(item.url || '').replace(/"/g, '&quot;');
                return `
                    <button type="button" class="btn btn-light" title="${safeName}" onclick="HOACoverEditor.forElement(this).actions.selectInlineCoverPhoto('${safePath}', '${safeName}', '${safeUrl}')"
                            style="text-align:left; border:1px solid #ddd; border-radius:4px; padding:6px; background:#fff; cursor:pointer;">
                        <div style="width:100%; height:64px; border:1px solid #eee; border-radius:3px; overflow:hidden; display:flex; align-items:center; justify-content:center; background:#fafafa;">
                            <img src="${safeUrl}" alt="${safeName}" style="max-width:100%; max-height:100%; object-fit:contain;" />
                        </div>
                        <div style="font-size:11px; color:#333; margin-top:4px; word-break:break-word;">${safeName}</div>
                    </button>
                `;
            }).join('');

            grid.innerHTML = `<div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(120px, 1fr)); gap:8px;">${html}</div>`;
        }

        async function refreshInlineCoverPhotoChooser() {
            const isCurrent = publicationCoverEditor.sessionGuard();
            const grid = publicationCoverEditor.element('coverInlinePhotoChooserGrid');
            if (!grid) return;
            grid.innerHTML = '<div style="padding:10px; color:#666; font-size:0.85em;">Loading images...</div>';

            try {
                const fileUtilsUrl = (window.HOA_CONFIG && window.HOA_CONFIG.url_path_file_utils) ? window.HOA_CONFIG.url_path_file_utils : FILE_UTILS_URL;
                const isAuthorMode = (HOAWorkspaceStorage.getItem('isAuthorMode') || '').toLowerCase() === 'true';
                const selection = typeof getLastPublicationSelection === 'function' ? getLastPublicationSelection() : null;
                const pubFolder = selection?.publicationName || null;
                const authorId = window.HOA_CONFIG?.session?.authorId || window.HOA_CONFIG?.session?.uid || (typeof getAuthorID === 'function' ? getAuthorID() : null) || (typeof COVER_SESSION_USER_ID !== 'undefined' ? COVER_SESSION_USER_ID : null);
                const assnId = (fields && fields.assn_ID && fields.assn_ID.value) ? fields.assn_ID.value : (typeof getAssnID === 'function' ? getAssnID() : '');
                const userId = isAuthorMode ? authorId : assnId;

                const imagesPath = (pubFolder ? `${pubFolder}/images-md/` : 'images-md/');
                const list = await getFileList(userId, imagesPath);
                if (!isCurrent()) return;
                const files = Array.isArray(list?.files) ? list.files : [];
                const imageFiles = files.filter(f => {
                    const nm = String(f?.name || '').toLowerCase();
                    return nm && !nm.startsWith('.') && /\.(png|jpg|jpeg|gif|webp|svg)$/i.test(nm);
                });

                const items = imageFiles.map(f => {
                    const fullPath = imagesPath + f.name;
                    const url = hoaRequestUrl(`${fileUtilsUrl}?action=getFile&assn_ID=${encodeURIComponent(userId || '')}&path=${encodeURIComponent(fullPath)}`);
                    return {
                        name: f.name,
                        path: fullPath,
                        url,
                    };
                });

                renderInlineCoverPhotoChooserItems(items);
            } catch (err) {
                grid.innerHTML = `<div style="padding:10px; color:#b00; font-size:0.85em;">Unable to load images: ${err.message}</div>`;
            }
        }

        async function selectInlineCoverPhoto(absPath, fileName, href) {
            const isCurrent = publicationCoverEditor.sessionGuard();
            const targetId = publicationCoverEditor.state.photoTargetId || ensureUserPhotoElement();
            const el = publicationCoverEditor.state.elements.find(e => e.id === targetId);
            if (!el) return;

            const lower = String(href || '').toLowerCase();
            if (lower.endsWith('.svg')) {
                const converted = await convertSvgImageToShape(el, href);
                if (!isCurrent()) return;
                if (!converted) {
                    el.imagePath = href;
                }
            } else {
                el.imagePath = href;
            }

            if (el.isBackgroundProxy) {
                publicationCoverEditor.state.photoHref = href;
                publicationCoverEditor.state.photoLocalPath = absPath;
                coverRebuildBackgroundSvg(href, el, 'change-photo-inline');
            }
            renderCoverOverlay(publicationCoverEditor.state.background);
            renderCoverElementList();
            pushCoverHistory();
            toggleInlineCoverPhotoChooser(false);
        }

        function addCoverTextElement(inheritCurrentFont = false) {
            const id = nextElementId('text');
            const fontFam = inheritCurrentFont ? (publicationCoverEditor.element('coverInputFontFamily')?.value || '') : '';
            const fontWeightVal = inheritCurrentFont ? (publicationCoverEditor.element('coverInputFontWeight')?.value || '400') : '400';
            const fontStyleVal = inheritCurrentFont ? (publicationCoverEditor.element('coverInputFontStyle')?.value || 'normal') : 'normal';
            const newEl = {
                id,
                displayId: id,
                type: 'text',
                text: 'New Text',
                x: 160,
                y: 160,
                width: 200,
                height: 40,
                baseWidth: 200,
                baseHeight: 40,
                color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                opacity: 1,
                z: (publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 1),
                font: {
                    family: fontFam,
                    weight: normalizeFontWeightValue(fontWeightVal),
                    style: fontStyleVal,
                    size: 24
                },
                visible: true
            };
            if (fontFam) {
                ensureFallbackFontsFromFamilies([fontFam]);
            }
            insertCoverElementAtTop(newEl, id);
            pushCoverHistory();
        }

        function addCoverRectElement() {
            const id = nextElementId('rect');
            const newEl = {
                id,
                displayId: id,
                type: 'shape',
                shape: 'rect',
                x: 140,
                y: 140,
                width: 180,
                height: 120,
                baseWidth: 180,
                baseHeight: 120,
                color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                stroke: 'none',
                strokeWidth: 0,
                opacity: 1,
                visible: true,
                rotation: 0,
                z: (publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 1)
            };
            insertCoverElementAtTop(newEl, id);
            pushCoverHistory();
        }

        function addCoverLineElement() {
            const id = nextElementId('line');
            const newEl = {
                id,
                displayId: id,
                type: 'shape',
                shape: 'line',
                x: 160,
                y: 200,
                width: 240,
                height: 2,
                baseWidth: 240,
                baseHeight: 2,
                color: 'transparent',
                fill: 'transparent',
                stroke: '#333333',
                strokeWidth: 2,
                opacity: 1,
                visible: true,
                rotation: 0,
                z: (publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 1)
            };
            insertCoverElementAtTop(newEl, id);
            pushCoverHistory();
        }

        function addCoverRightTriangleElement() {
            const id = nextElementId('triangle');
            const w = 180;
            const h = 140;
            const x = 180;
            const y = 180;
            const pts = [{
                x: x,
                y: y + h
            }, {
                x: x,
                y: y
            }, {
                x: x + w,
                y: y + h
            }];
            const newEl = {
                id,
                displayId: id,
                type: 'shape',
                shape: 'polygon',
                points: pts,
                basePoints: pts.map(p => ({
                    ...p
                })),
                x,
                y,
                width: w,
                height: h,
                baseWidth: w,
                baseHeight: h,
                color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                stroke: '#333333',
                strokeWidth: 1,
                opacity: 1,
                visible: true,
                rotation: 0,
                z: (publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 1)
            };
            insertCoverElementAtTop(newEl, id);
            pushCoverHistory();
        }

        function addCoverCircleElement() {
            const id = nextElementId('circle');
            const size = 160;
            const x = 200;
            const y = 200;
            const newEl = {
                id,
                displayId: id,
                type: 'shape',
                shape: 'ellipse',
                x,
                y,
                width: size,
                height: size,
                baseWidth: size,
                baseHeight: size,
                color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                stroke: '#333333',
                strokeWidth: 1,
                opacity: 1,
                visible: true,
                rotation: 0,
                z: (publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 1)
            };
            insertCoverElementAtTop(newEl, id);
            pushCoverHistory();
        }

        function addCoverOvalElement() {
            const id = nextElementId('oval');
            const w = 220;
            const h = 140;
            const x = 180;
            const y = 220;
            const newEl = {
                id,
                displayId: id,
                type: 'shape',
                shape: 'ellipse',
                x,
                y,
                width: w,
                height: h,
                baseWidth: w,
                baseHeight: h,
                color: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                fill: getElementValue('modal_accentColor') || ACCENT_DEFAULT,
                stroke: '#333333',
                strokeWidth: 1,
                opacity: 1,
                visible: true,
                rotation: 0,
                z: (publicationCoverEditor.state.elements.length ? Math.max(...publicationCoverEditor.state.elements.map(e => e.z || 0)) + 1 : 1)
            };
            insertCoverElementAtTop(newEl, id);
            pushCoverHistory();
        }

        function addSelectedCoverElement() {
            const select = publicationCoverEditor.element('coverAddElementSelect');
            const val = (select && select.value) || 'image';
            if (val === 'text') {
                return addCoverTextElement(true);
            }
            if (val === 'image') return addCoverImageElement();
            if (val === 'line') return addCoverLineElement();
            if (val === 'rect') return addCoverRectElement();
            if (val === 'triangle') return addCoverRightTriangleElement();
            if (val === 'circle') return addCoverCircleElement();
            if (val === 'oval') return addCoverOvalElement();
        }

        async function convertSvgImageToShape(el, svgUrl) {
            if (!el || !svgUrl || !svgUrl.toLowerCase().endsWith('.svg')) return false;
            try {
                const resp = await hoaFetch(svgUrl, {
                    credentials: 'same-origin'
                });
                if (!resp.ok) return false;
                const text = await resp.text();
                const parser = new DOMParser();
                const doc = parser.parseFromString(text, 'image/svg+xml');
                const pathNode = doc.querySelector('path');
                if (!pathNode) return false;

                // Clone into a live SVG to compute bbox
                const tmpSvg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
                tmpSvg.setAttribute('style', 'position:absolute; visibility:hidden; width:0; height:0;');
                const imported = document.importNode(pathNode, true);
                tmpSvg.appendChild(imported);
                document.body.appendChild(tmpSvg);
                let bb = null;
                try {
                    bb = imported.getBBox();
                } catch (_e) {}
                document.body.removeChild(tmpSvg);

                const d = imported.getAttribute('d') || pathNode.getAttribute('d') || '';
                if (!d) return false;
                const fillAttr = imported.getAttribute('fill') || pathNode.getAttribute('fill');
                const fill = (fillAttr && fillAttr.toLowerCase() === 'none') ? '#1c75bc' : (fillAttr || '#1c75bc');
                const vbParts = (doc.documentElement.getAttribute('viewBox') || '').split(/\s+/).map(Number);
                const vbW = vbParts.length === 4 ? vbParts[2] : null;
                const vbH = vbParts.length === 4 ? vbParts[3] : null;
                const width = vbW || bb?.width || Number(el.width) || 100;
                const height = vbH || bb?.height || Number(el.height) || 100;

                el.type = 'shape';
                el.shape = 'path';
                el.pathData = d;
                el.imagePath = '';
                el.color = el.fill || fill || '#000000';
                el.fill = el.color;
                el.stroke = 'none';
                el.width = width;
                el.height = height;
                el.pathViewW = vbW || bb?.width || width || 1;
                el.pathViewH = vbH || bb?.height || height || 1;
                el.aspectRatio = (el.pathViewW && el.pathViewH) ? (el.pathViewH / el.pathViewW) : (height && width ? (height / width) : null);
                el.baseWidth = el.baseWidth && el.baseWidth > 0 ? el.baseWidth : el.pathViewW;
                el.baseHeight = el.baseHeight && el.baseHeight > 0 ? el.baseHeight : el.pathViewH;
                return true;
            } catch (err) {
                console.warn('convertSvgImageToShape failed', err);
                return false;
            }
        }

        function coverRebuildBackgroundSvg(newPhotoHref, proxyEl = null, reason = 'unknown') {
            if (!publicationCoverEditor.originalSvgText) {
                console.log('cover photo swap aborted: no cached svg');
                return;
            }
            const fallbackHref = proxyEl?.imagePath || publicationCoverEditor.state.photoHref || publicationCoverEditor.state.background?.imageAbsHref || publicationCoverEditor.state.background?.dataUrl || '';
            const activeHref = newPhotoHref || publicationCoverEditor.state.photoHref || fallbackHref;
            if (!activeHref) {
                console.warn('cover photo swap aborted: no photo href available');
                return;
            }
            // Skip redundant rebuilds if href and frame match last applied
            const cache = publicationCoverEditor.state.photoSwapCache;
            if (cache && cache.href === activeHref && proxyEl) {
                const sameBox = cache.x === proxyEl.x && cache.y === proxyEl.y && cache.w === proxyEl.width && cache.h === proxyEl.height;
                if (sameBox) {
                    if (window?.HOA_CONFIG?.debug) {
                        console.debug('cover photo swap skipped (no changes)', {
                            href: activeHref,
                            reason,
                            box: {
                                x: proxyEl.x,
                                y: proxyEl.y,
                                w: proxyEl.width,
                                h: proxyEl.height
                            }
                        });
                    }
                    return;
                }
            }
            publicationCoverEditor.state.photoHref = activeHref;
            // Debug logging can be noisy; keep it concise
            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover photo swap start', {
                    href: activeHref,
                    reason,
                    box: proxyEl ? {
                        x: proxyEl.x,
                        y: proxyEl.y,
                        w: proxyEl.width,
                        h: proxyEl.height
                    } : null
                });
            }
            const doc = new DOMParser().parseFromString(publicationCoverEditor.originalSvgText, 'image/svg+xml');

            // Remove template placeholder text so only evaluated overlays show
            ['Title', 'Subtitle', 'Date'].forEach(id => {
                const n = doc.getElementById(id);
                if (n && n.parentNode) n.parentNode.removeChild(n);
            });
            doc.querySelectorAll('text').forEach(n => {
                const t = (n.textContent || '').trim();
                if (t === 'Title' || t === 'Subtitle' || t === 'Date') {
                    if (n.parentNode) n.parentNode.removeChild(n);
                }
            });

            // Swap photo href on known ids (case/format resilient)
            const targetId = publicationCoverEditor.state.photoId || 'photo_x5F_1';
            const idCandidates = [
                targetId,
                'photo_x5F_1',
                'photo_x5f_1',
                'photo_1',
                'photo-1',
                'photo'
            ];
            const photoNodes = [];
            const seen = new Set();
            idCandidates.forEach((id) => {
                const node = doc.getElementById(id);
                if (node && node.tagName && node.tagName.toLowerCase() === 'image' && !seen.has(node)) {
                    seen.add(node);
                    photoNodes.push(node);
                }
            });

            // Fallback: if no known id exists, use the first image element so selected
            // photo still applies rather than leaving broken template href/questionmark.
            if (!photoNodes.length) {
                const firstImage = doc.querySelector('image');
                if (firstImage) {
                    photoNodes.push(firstImage);
                    if (!publicationCoverEditor.state.photoId) {
                        publicationCoverEditor.state.photoId = firstImage.getAttribute('id') || 'photo_1';
                    }
                }
            }

            if (!photoNodes.length) {
                console.warn('cover photo swap aborted: no image nodes found in svg');
                return;
            }

            photoNodes.forEach(img => {
                img.setAttributeNS('http://www.w3.org/1999/xlink', 'href', activeHref);
                img.setAttribute('href', activeHref);
                if (img.hasAttribute('xlink:href')) {
                    img.setAttribute('xlink:href', activeHref);
                }
                if ((img.getAttribute('href') || '').startsWith('data:')) {
                    img.setAttribute('href', activeHref);
                }

                // If a proxy element is provided, map its position/size to the background photo
                if (proxyEl) {
                    const px = Number(proxyEl.x) || 0;
                    const py = Number(proxyEl.y) || 0;
                    let pw = Number(proxyEl.width) || (publicationCoverEditor.state.photoFrame?.width) || (publicationCoverEditor.state.photoFrame?.intrinsicWidth) || 400;
                    let ph = Number(proxyEl.height) || (publicationCoverEditor.state.photoFrame?.height) || (publicationCoverEditor.state.photoFrame?.intrinsicHeight) || 300;
                    if (!Number.isFinite(proxyEl.baseWidth) || proxyEl.baseWidth <= 0) proxyEl.baseWidth = pw;
                    if (!Number.isFinite(proxyEl.baseHeight) || proxyEl.baseHeight <= 0) proxyEl.baseHeight = ph;
                    if (pw > 0 && ph > 0) {
                        img.setAttribute('width', pw);
                        img.setAttribute('height', ph);
                        img.setAttribute('x', px);
                        img.setAttribute('y', py);
                        img.removeAttribute('transform');

                        // Keep proxy in sync with what we applied
                        proxyEl.width = pw;
                        proxyEl.height = ph;
                        proxyEl.x = px;
                        proxyEl.y = py;
                    }
                }
            });

            const svgString = new XMLSerializer().serializeToString(doc.documentElement);
            const dataUrl = URL.createObjectURL(new Blob([svgString], { type: 'image/svg+xml' }));
            publicationCoverEditor.previewObjectUrls.add(dataUrl);

            // Keep cached original in sync so subsequent rebuilds start from latest positions
            publicationCoverEditor.originalSvgText = svgString;

            // Keep background state in sync so overlay uses the updated photo
            if (publicationCoverEditor.state.background) {
                const nextVersion = (publicationCoverEditor.state.background.version || 0) + 1;
                publicationCoverEditor.state.background = Object.assign({}, publicationCoverEditor.state.background, {
                    dataUrl,
                    svgDoc: doc,
                    imageAbsHref: activeHref || publicationCoverEditor.state.background.imageAbsHref || null,
                    imageDataUrl: null, // will be (re)inlined during merge
                    version: nextVersion
                });
            }

            // Cache last applied photo swap to prevent redundant rebuilds on click
            if (proxyEl) {
                publicationCoverEditor.state.photoSwapCache = {
                    href: activeHref,
                    x: proxyEl.x,
                    y: proxyEl.y,
                    w: proxyEl.width,
                    h: proxyEl.height,
                    version: publicationCoverEditor.state.background?.version || 0,
                    reason
                };
            }

            // Force the live <object> to reload the updated SVG immediately so the photo tracks the proxy on first drag
            try {
                const obj = publicationCoverEditor.element('coverBuilderPreview')?.querySelector('object');
                if (obj && publicationCoverEditor.state.background) {
                    const ver = publicationCoverEditor.state.background.version || 0;
                    obj.data = `${publicationCoverEditor.state.background.dataUrl}#v=${ver}`;
                }
            } catch (_e) {}

            // Keep photoFrame aligned with latest proxy/image box
            if (proxyEl) {
                publicationCoverEditor.state.photoFrame = {
                    x: proxyEl.x,
                    y: proxyEl.y,
                    width: proxyEl.width,
                    height: proxyEl.height,
                    intrinsicWidth: proxyEl.baseWidth || proxyEl.width,
                    intrinsicHeight: proxyEl.baseHeight || proxyEl.height
                };
            }

            if (window?.HOA_CONFIG?.debug) {
                console.debug('cover photo swap done');
            }
        }

        function populateFontFamilyOptions(families) {
            const sel = publicationCoverEditor.element('coverInputFontFamily');
            if (!sel) return;
            const allowedFamilies = [...COVER_FONT_FAMILIES, 'Arial', 'Helvetica', 'Times New Roman', 'Georgia', 'Garamond', 'Courier New', 'Verdana'];
            const allowedSet = new Set(allowedFamilies.map(f => normalizeFontFamilyName(f).toLowerCase()));
            const seen = new Set();
            const entries = [];

            const addIfAllowed = (fam) => {
                const v = normalizeFontFamilyName(fam || '');
                if (!v) return;
                const key = v.toLowerCase();
                if (!allowedSet.has(key)) return;
                if (seen.has(key)) return;
                seen.add(key);
                entries.push(v);
            };

            (Array.isArray(families) ? families : []).forEach(addIfAllowed);
            allowedFamilies.forEach(addIfAllowed);

            const current = sel.value;
            entries.sort((a, b) => a.localeCompare(b, undefined, {
                sensitivity: 'base'
            }));
            sel.innerHTML = entries.map(f => `<option value="${f.replace(/"/g, '&quot;')}">${f}</option>`).join('');
            if (current && seen.has(current.toLowerCase())) {
                sel.value = current;
            }
        }

        // Splits a text transform into the parts the editor models: rotation (degrees), horizontal glyph
        // scaling relative to the font size (Illustrator's horizontal scale), and the font-size scale.
        function coverTextTransformShape(matrix) {
            if (!matrix) return { rotation: 0, glyphScaleX: 1, sizeScale: 1, lengthScale: 1 };
            const lengthScale = Math.hypot(matrix.a, matrix.b) || 1;
            const sizeScale = Math.abs((matrix.a * matrix.d - matrix.b * matrix.c) / lengthScale) || 1;
            let rotation = Math.round(Math.atan2(matrix.b, matrix.a) * 18000 / Math.PI) / 100;
            rotation = ((rotation % 360) + 360) % 360;
            return { rotation, glyphScaleX: +(lengthScale / sizeScale).toFixed(4), sizeScale, lengthScale };
        }

        // Text as displayed: the typed text with the box's case setting applied (the typed text itself is unchanged).
        function coverDisplayText(el) {
            const text = (el?.text || '').toString();
            if (el?.textCase === 'upper') return text.toLocaleUpperCase();
            // Like CSS text-transform: capitalize; other letters keep their case so acronyms such as HOA survive.
            if (el?.textCase === 'capital') return text.replace(/(^|[\s\-\u2013\u2014\/(\["\u201C\u2018])(\p{Ll})/gu, (_m, before, letter) => before + letter.toLocaleUpperCase());
            return text;
        }

        function createCoverTextSvgElement(el, doc = document) {
            const svgNS = 'http://www.w3.org/2000/svg';
            const x = Number(el.x) || 0;
            const y = Number(el.y) || 0;
            const w = Number(el.width) || 0;
            const h = Number(el.height) || 0;
            const designSize = Number(el.font?.size) || 16;
            const fw = el.font?.weight || 'normal';
            const fst = el.font?.style || 'normal';
            const fam = canonicalizeFontFamilyForSvg(el.font?.family || 'sans-serif');
            const measureFamily = coverMeasurementFamily(el);
            const align = ['center', 'right'].includes(el.align) ? el.align : 'left';
            const leading = Number(el.leading) > 0 ? Number(el.leading) : null;
            const rotation = Number(el.rotation) || 0;
            const glyphScaleX = Number(el.glyphScaleX) > 0 ? Number(el.glyphScaleX) : 1;
            const designSpacing = Number(el.letterSpacing) || 0;
            const fitMode = el.fitMode;
            if (fitMode && (!['wrap', 'shrink', 'line', 'grow', 'sandwich'].includes(fitMode) ||
                !el.container || !(w > 0 && h > 0))) {
                throw new Error(`Invalid fitting mode or missing text container for ${el.displayId || el.id}`);
            }
            const singleLine = ['line', 'grow', 'sandwich'].includes(fitMode);
            const baselineOffset = Number(el.baselineOffset);
            const fixedBaseline = singleLine && el.baselineFixed;
            if (fixedBaseline && (!Number.isFinite(baselineOffset) || baselineOffset <= 0 || baselineOffset >= h)) {
                throw new Error(`Fixed cover baseline must be inside its text box: ${el.displayId || el.id}`);
            }
            const spacingAt = size => designSpacing * size / designSize;
            // Absolute leading shrinks proportionally with auto-fit; otherwise it is 1.2 x font size.
            const lineHeightAt = size => leading ? leading * size / designSize : size * 1.2;
            if (!createCoverTextSvgElement.wrapContext) {
                createCoverTextSvgElement.wrapContext = document.createElement('canvas').getContext('2d');
            }
            const ctx = createCoverTextSvgElement.wrapContext;
            const measureAt = (text, size) => ctx.measureText(text).width +
                Math.max(0, Array.from(text).length - 1) * spacingAt(size);
            const wrapAt = size => {
                ctx.font = `${fst} ${fw} ${size}px ${measureFamily}`;
                if (singleLine) {
                    const line = coverDisplayText(el).replace(/\s+/g, ' ').trim();
                    const metrics = ctx.measureText(line || 'H');
                    const reference = ctx.measureText('Hg');
                    const ascent = Math.max(reference.actualBoundingBoxAscent, metrics.actualBoundingBoxAscent);
                    const descent = Math.max(reference.actualBoundingBoxDescent, metrics.actualBoundingBoxDescent);
                    if (fixedBaseline && (!Number.isFinite(ascent) || !Number.isFinite(descent))) {
                        throw new Error(`Unable to measure cover font baseline bounds: ${fam}`);
                    }
                    return { wrapped: [line], fits: measureAt(line, size) * glyphScaleX <= w &&
                        (fixedBaseline ? descent <= h - baselineOffset : size * 1.2 <= h) };
                }
                const wrapped = [];
                let tooWide = false;
                for (const rawLine of coverDisplayText(el).split(/\r?\n/)) {
                    let line = '';
                    for (const word of rawLine.split(/\s+/)) {
                        const candidate = line ? `${line} ${word}` : word;
                        if (line && w > 0 && measureAt(candidate, size) * glyphScaleX > w) {
                            wrapped.push(line);
                            line = word;
                        } else {
                            line = candidate;
                        }
                        if (w > 0 && measureAt(word, size) * glyphScaleX > w) tooWide = true;
                    }
                    wrapped.push(line);
                }
                return { wrapped, fits: !tooWide && (h <= 0 || size * 1.2 + (wrapped.length - 1) * lineHeightAt(size) <= h) };
            };
            let fs = designSize;
            let { wrapped: lines, fits } = wrapAt(fs);
            if (fitMode && fitMode !== 'wrap') {
                // Height bounds growth; binary search also handles unbroken names without
                // a four-point floor that could leave encoded fitting overflowing.
                let low = 0;
                let high = ['grow', 'sandwich'].includes(fitMode) ? h / 1.2 : Math.min(designSize, h / 1.2);
                if (fixedBaseline) {
                    ctx.font = `${fst} ${fw} ${designSize}px ${measureFamily}`;
                    const line = coverDisplayText(el).replace(/\s+/g, ' ').trim();
                    const descent = Math.max(ctx.measureText('Hg').actualBoundingBoxDescent,
                        ctx.measureText(line).actualBoundingBoxDescent);
                    const width = measureAt(line, designSize) * glyphScaleX;
                    const widthLimit = width > 0 ? w * designSize / width : Infinity;
                    const heightLimit = descent > 0 ? (h - baselineOffset) * designSize / descent : Infinity;
                    high = ['grow', 'sandwich'].includes(fitMode) ? Math.min(widthLimit, heightLimit) : designSize;
                    if (!Number.isFinite(high)) high = designSize;
                }
                if (wrapAt(high).fits) {
                    fs = high;
                } else {
                    for (let step = 0; step < 40; step++) {
                        const mid = (low + high) / 2;
                        if (wrapAt(mid).fits) low = mid;
                        else high = mid;
                    }
                    fs = low;
                }
                ({ wrapped: lines, fits } = wrapAt(fs));
                if (!(fs > 0) || !fits) throw new Error(`Cover text cannot fit its container: ${el.displayId || el.id}`);
                if (fs < 4) console.warn('Fitted cover text is smaller than four points; enlarge its container', { id: el.id });
            } else if (!fitMode) {
                // Preserve the previous auto-fit behavior for artwork without instructions.
                while (el.autoFit && w > 0 && !fits && fs > 4) {
                    fs = Math.max(4, fs - 0.5);
                    ({ wrapped: lines, fits } = wrapAt(fs));
                }
            }
            if ((fitMode === 'wrap' || el.autoFit) && !fits) console.warn('Cover text does not fit its text box', { id: el.id, text: el.text });
            const anchorX = align === 'center' ? x + w / 2 : align === 'right' ? x + w : x;
            const text = doc.createElementNS(svgNS, 'text');
            const attrs = {
                id: el.displayId || el.id || '',
                'data-z': el.z ?? 0,
                'data-locked': el.locked ? '1' : '0',
                'data-x': x,
                'data-y': y,
                'data-width': w,
                'data-height': h,
                'data-align': align,
                fill: el.color || '#000000',
                stroke: el.stroke || 'none',
                'stroke-width': el.strokeWidth || 0,
                'fill-opacity': el.opacity ?? 1,
                'font-size': fs,
                'font-weight': fw,
                'font-style': fst,
                'font-family': fam,
                'text-anchor': align === 'center' ? 'middle' : align === 'right' ? 'end' : 'start'
            };
            if (fitMode) attrs['data-fit-mode'] = fitMode;
            if (el.baselineFixed) {
                attrs['data-baseline-fixed'] = '1';
                attrs['data-baseline-offset'] = baselineOffset;
            }
            if (!fits) attrs['data-fit-overflow'] = '1';
            if (el.autoFit || fitMode) {
                if (el.autoFit) attrs['data-autofit'] = '1';
                attrs['data-font-size'] = designSize;
            }
            if (leading) attrs['data-leading'] = leading;
            if (designSpacing) {
                attrs['data-letter-spacing'] = designSpacing;
                attrs['letter-spacing'] = spacingAt(fs);
            }
            if (['capital', 'upper'].includes(el.textCase)) attrs['data-text-case'] = el.textCase;
            // Turned about the box center; horizontal glyph scaling is anchored at the alignment point.
            const transforms = [];
            if (rotation) {
                attrs['data-rotation'] = rotation;
                transforms.push(`rotate(${rotation} ${x + w / 2} ${y + h / 2})`);
            }
            if (glyphScaleX !== 1) {
                attrs['data-glyph-scale-x'] = glyphScaleX;
                transforms.push(`translate(${anchorX} 0) scale(${glyphScaleX} 1) translate(${-anchorX} 0)`);
            }
            if (transforms.length) attrs.transform = transforms.join(' ');
            // The typed text, so manual line breaks reload without turning automatic wraps into hard breaks.
            attrs['data-text'] = (el.text || '').toString();
            if (el.textOverride) attrs['data-text-override'] = '1';
            if (el.originalText != null) attrs['data-cover-original-text'] = el.originalText;
            const placeholder = coverTemplatePlaceholder(el);
            if (placeholder !== null) attrs['data-cover-template-placeholder'] = placeholder;
            if (el.container) {
                attrs['data-container-x'] = el.container.x;
                attrs['data-container-y'] = el.container.y;
                attrs['data-container-width'] = el.container.width;
                attrs['data-container-height'] = el.container.height;
            }
            Object.entries(attrs).forEach(([name, value]) => text.setAttribute(name, value));
            writeCoverColorMetadata(text, el);
            // librsvg's PDF output squeezes the letters of horizontally scaled text but not the spacing between
            // them. Its font-run widths also differ from the browser during page resizing; explicit letter
            // positions preserve centered/right alignment as well as tracked and horizontally scaled text.
            const placeEachLetter = glyphScaleX !== 1 || designSpacing !== 0 || align !== 'left';
            let firstBaseline = y + fs;
            if (fixedBaseline) {
                firstBaseline = y + baselineOffset;
            } else if (singleLine) {
                // A fixed capital reference avoids wording-dependent jumps and size-dependent top padding.
                ctx.font = `${fst} ${fw} 1000px ${measureFamily}`;
                const ascent = ctx.measureText('H').actualBoundingBoxAscent;
                if (!Number.isFinite(ascent) || ascent <= 0) {
                    throw new Error(`Unable to measure the cover font's capital height: ${fam}`);
                }
                firstBaseline = y + fs * ascent / 1000;
            }
            if (placeEachLetter || singleLine) ctx.font = `${fst} ${fw} ${fs}px ${measureFamily}`;
            text.setAttribute('data-first-baseline', firstBaseline);
            lines.forEach((line, index) => {
                // Element coordinates are the text-box origin, not the first baseline.
                const baseline = firstBaseline + index * lineHeightAt(fs);
                if (!placeEachLetter) {
                    const span = doc.createElementNS(svgNS, 'tspan');
                    // Resolve alignment before export: librsvg can offset centered/ended text chunks incorrectly.
                    const lineWidth = measureAt(line, fs);
                    span.setAttribute('x', align === 'center' ? anchorX - lineWidth / 2 :
                        align === 'right' ? anchorX - lineWidth : anchorX);
                    span.setAttribute('text-anchor', 'start');
                    span.setAttribute('y', baseline);
                    span.textContent = line;
                    text.appendChild(span);
                    return;
                }
                const chars = Array.from(line);
                const lineWidth = measureAt(line, fs);
                const start = align === 'center' ? anchorX - lineWidth / 2 : align === 'right' ? anchorX - lineWidth : anchorX;
                let prefix = '';
                chars.forEach((ch, charIndex) => {
                    prefix += ch;
                    if (!/\s/.test(ch)) {
                        const span = doc.createElementNS(svgNS, 'tspan');
                        // Where this letter starts, including kerning with the letter before it.
                        span.setAttribute('x', +(start + ctx.measureText(prefix).width - ctx.measureText(ch).width +
                            charIndex * spacingAt(fs)).toFixed(3));
                        span.setAttribute('letter-spacing', '0');
                        span.setAttribute('y', baseline);
                        span.setAttribute('text-anchor', 'start');
                        span.textContent = ch;
                        text.appendChild(span);
                    }
                });
            });
            return text;
        }

        function createCoverSandwichRules(el, text, doc = document) {
            const style = global.HOA_COVER_SANDWICH_STYLE;
            const border = Number(style?.border_em);
            const margin = Number(style?.pdf_margin_em);
            if (!(border > 0 && border <= 1 && margin > 0 && margin <= 1)) {
                throw new Error('The sandwich style settings are unavailable or invalid.');
            }
            const size = Number(text.getAttribute('font-size'));
            const baseline = Number(text.getAttribute('data-first-baseline'));
            const x = Number(el.x) || 0;
            const width = Number(el.width) || 0;
            const designSize = Number(el.font?.size) || 16;
            const spacing = (Number(el.letterSpacing) || 0) * size / designSize;
            const line = coverDisplayText(el).replace(/\s+/g, ' ').trim();
            const ctx = createCoverTextSvgElement.wrapContext;
            ctx.font = `${el.font?.style || 'normal'} ${el.font?.weight || 'normal'} ${size}px ${coverMeasurementFamily(el)}`;
            const metrics = ctx.measureText(line || 'H');
            const cap = ctx.measureText('H').actualBoundingBoxAscent;
            const descent = Math.max(ctx.measureText('gjpqy').actualBoundingBoxDescent, metrics.actualBoundingBoxDescent);
            const lineWidth = line ? ctx.measureText(line).width + Math.max(0, Array.from(line).length - 1) * spacing : 0;
            const align = ['center', 'right'].includes(el.align) ? el.align : 'left';
            const start = align === 'center' ? x + (width - lineWidth) / 2 :
                align === 'right' ? x + width - lineWidth : x;
            const thickness = size * border;
            if (![size, baseline, cap, descent, lineWidth, start, thickness].every(Number.isFinite) ||
                !(size > 0 && cap > 0 && descent >= 0 && lineWidth >= 0 && thickness > 0)) {
                throw new Error('Unable to measure sandwich text and borders.');
            }
            const ns = 'http://www.w3.org/2000/svg';
            const group = doc.createElementNS(ns, 'g');
            group.setAttribute('data-cover-sandwich', '1');
            group.setAttribute('pointer-events', 'none');
            const fillRule = { ...el.inheritedColorRules, ...parseCoverColorName(el.displayId || el.id).rules }.fill;
            if (fillRule) group.setAttribute('data-cover-inherited-stroke', fillRule);
            const transform = text.getAttribute('transform');
            if (transform) group.setAttribute('transform', transform);
            for (const name of ['opacity', 'visibility', 'display']) {
                if (text.getAttribute(name) !== null) group.setAttribute(name, text.getAttribute(name));
            }
            const fill = text.getAttribute('fill') || '#000000';
            const opacity = text.getAttribute('fill-opacity') || '1';
            for (const y of [baseline - cap - descent - size * margin - thickness / 2,
                baseline + descent + size * margin + thickness / 2]) {
                const rule = doc.createElementNS(ns, 'line');
                for (const [name, value] of Object.entries({
                    x1: start, x2: start + lineWidth, y1: y, y2: y,
                    stroke: fill, 'stroke-width': thickness, 'stroke-opacity': opacity
                })) rule.setAttribute(name, value);
                group.appendChild(rule);
            }
            return group;
        }

        function buildOverlaySvgString(elems) {
            if (!Array.isArray(elems) || !elems.length) return '';
            const ordered = [...elems].sort((a, b) => (a.z || 0) - (b.z || 0));
            const esc = (s) => (s || '').toString().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
            const parts = ['<g id="hoakit-overlays">'];
            ordered.forEach(el => {
                if (!el) return;
                const x = Number(el.x) || 0;
                const y = Number(el.y) || 0;
                const w = Number(el.width) || 0;
                const h = Number(el.height) || 0;
                const color = el.color || '#000000';
                const opacity = el.opacity !== undefined ? el.opacity : 1;
                const elId = esc(el.displayId || el.id || '');
                const elZ = el.z != null ? el.z : 0;
                // XML serialization escapes line breaks in attributes (data-text); outerHTML would not.
                if (el.type === 'group' && el.groupSvg) {
                    parts.push(new XMLSerializer().serializeToString(createCoverGroupSvgElement(el)));
                } else if (el.type === 'text') {
                    const text = createCoverTextSvgElement(el);
                    parts.push(new XMLSerializer().serializeToString(text));
                    if (el.fitMode === 'sandwich') parts.push(new XMLSerializer().serializeToString(createCoverSandwichRules(el, text)));
                } else if (el.type === 'image' && el.imagePath) {
                    parts.push(`<image id="${elId}" data-z="${elZ}" href="${esc(el.imagePath)}" x="${x}" y="${y}"${w ? ` width="${w}"` : ''}${h ? ` height="${h}"` : ''} opacity="${opacity}" />`);
                } else if (el.type === 'shape') {
                    const fill = esc(el.fill || color);
                    parts.push(`<rect id="${elId}" data-z="${elZ}" x="${x}" y="${y}" width="${w}" height="${h}" fill="${fill}" fill-opacity="${opacity}" />`);
                }
            });
            parts.push('</g>');
            const doc = new DOMParser().parseFromString(
                `<svg xmlns="http://www.w3.org/2000/svg">${parts.join('')}</svg>`, 'image/svg+xml');
            finalizeCoverSvgColors(doc, elems);
            return new XMLSerializer().serializeToString(doc.querySelector('#hoakit-overlays'));
        }

        async function buildMergedSvg(bg, elements, stripTemplateText = false) {
            try {
                const svgNS = 'http://www.w3.org/2000/svg';
                const width = Number(bg?.width) || 0;
                const height = Number(bg?.height) || 0;
                if (!width || !height) return null;

                const COVER_MERGE_DEBUG = (window?.HOA_CONFIG?.debug || window?.COVER_MERGE_DEBUG) ? true : false;
                const logCover = COVER_MERGE_DEBUG ? console.log.bind(console) : null;
                // Exported line breaks must be measured with the final fonts.
                await ensureCoverFontsLoaded(elements);
                if (logCover) {
                    logCover('cover merge start', {
                        width,
                        height,
                        elementsCount: Array.isArray(elements) ? elements.length : 0,
                        stripTemplateText
                    });
                }

                // Track whether background photo should be hidden based on proxy visibility
                const hideBgImage = Array.isArray(elements) && elements.some(el => (el?.isBackgroundProxy || (el?.id || '').toLowerCase().startsWith('photo_')) && el.visible === false);

                let doc;
                if (bg?.svgDoc) {
                    doc = bg.svgDoc.cloneNode(true);
                    normalizeCoverSvgNames(doc);
                    doc.querySelectorAll('[id], [data-name]').forEach(node => {
                        if (/-container$/i.test(parseCoverColorName(node.getAttribute('data-name') || node.id).base)) node.remove();
                    });
                } else if (bg?.dataUrl) {
                    // Build a fresh SVG using the raster background
                    doc = document.implementation.createDocument(svgNS, 'svg');
                    const root = doc.documentElement;
                    root.setAttribute('xmlns', svgNS);
                    root.setAttribute('xmlns:xlink', 'http://www.w3.org/1999/xlink');
                    root.setAttribute('width', width);
                    root.setAttribute('height', height);
                    root.setAttribute('viewBox', `0 0 ${width} ${height}`);
                    const img = doc.createElementNS(svgNS, 'image');
                    img.setAttribute('href', bg.dataUrl);
                    img.setAttribute('x', 0);
                    img.setAttribute('y', 0);
                    img.setAttribute('width', width);
                    img.setAttribute('height', height);
                    img.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                    root.appendChild(img);
                } else {
                    return null;
                }

                const root = doc.documentElement;

                // Inject gentle font fallbacks so dropdown families keep their intended serif/sans/mono character when rasterized
                (() => {
                    const existing = doc.getElementById('hoakit-font-fallbacks');
                    if (existing && existing.parentNode) existing.parentNode.removeChild(existing);
                    const style = doc.createElementNS(svgNS, 'style');
                    style.setAttribute('id', 'hoakit-font-fallbacks');
                    style.textContent = `
    @font-face { font-family: 'GaramondFallback'; src: local('Garamond'), local('Apple Garamond'), local('EB Garamond'), local('Garamond Premr Pro'), local('GARA'), local('EBGaramond-Regular'), local('Times New Roman'), local('Georgia'); }
    @font-face { font-family: 'OpenSansFallback'; src: local('Open Sans'), local('OpenSans'), local('Arial'), local('Helvetica'); }
    @font-face { font-family: 'ArialFallback'; src: local('Arial'), local('Helvetica'); }
    @font-face { font-family: 'HelveticaFallback'; src: local('Helvetica'), local('Arial'); }
    @font-face { font-family: 'TimesFallback'; src: local('Times New Roman'), local('Times'), local('Georgia'); }
    @font-face { font-family: 'GeorgiaFallback'; src: local('Georgia'), local('Times New Roman'), local('Times'); }
    @font-face { font-family: 'CourierFallback'; src: local('Courier New'), local('Courier'), local('Menlo'), local('Monaco'), local('Consolas'), local('Liberation Mono'); }
    @font-face { font-family: 'VerdanaFallback'; src: local('Verdana'), local('Arial'), local('Helvetica'); }

    text[font-family*="Garamond"], tspan[font-family*="Garamond"] {
        font-family: 'Garamond', 'GaramondFallback', 'Apple Garamond', 'EB Garamond', 'Times New Roman', 'Georgia', serif;
    }
    text[font-family*="Open Sans"], tspan[font-family*="Open Sans"] {
        font-family: 'Open Sans', 'OpenSansFallback', 'Arial', 'Helvetica', sans-serif;
    }
    text[font-family*="Arial"], tspan[font-family*="Arial"] {
        font-family: 'Arial', 'ArialFallback', 'Helvetica', sans-serif;
    }
    text[font-family*="Helvetica"], tspan[font-family*="Helvetica"] {
        font-family: 'Helvetica', 'HelveticaFallback', 'Arial', sans-serif;
    }
    text[font-family*="Times New Roman"], tspan[font-family*="Times New Roman"] {
        font-family: 'Times New Roman', 'TimesFallback', 'Georgia', serif;
    }
    text[font-family*="Georgia"], tspan[font-family*="Georgia"] {
        font-family: 'Georgia', 'GeorgiaFallback', 'Times New Roman', 'Times', serif;
    }
    text[font-family*="Courier"], tspan[font-family*="Courier"] {
        font-family: 'Courier New', 'CourierFallback', 'Courier', 'Menlo', 'Monaco', 'Consolas', monospace;
    }
    text[font-family*="Verdana"], tspan[font-family*="Verdana"] {
        font-family: 'Verdana', 'VerdanaFallback', 'Arial', 'Helvetica', sans-serif;
    }
    `;
                    // Prefer defs; otherwise prepend to root
                    let defs = root.querySelector('defs');
                    if (!defs) {
                        defs = doc.createElementNS(svgNS, 'defs');
                        root.insertBefore(defs, root.firstChild);
                    }
                    defs.appendChild(style);
                })();

                // Ensure we have a visible background image: prefer inlined data URL, else absolute href; avoid blob/object URLs
                // Normalize hrefs that may be missing a slash after cover_templates/
                const normalizeImgHref = (href) => {
                    if (!href) return href;
                    if (/^https?:/i.test(href) || href.startsWith('data:')) return href;
                    return href.replace(/(cover_templates)([^/])/i, '$1/$2');
                };

                const toAbsolute = (href) => {
                    if (!href) return href;
                    if (/^https?:/i.test(href) || href.startsWith('data:')) return href;
                    try {
                        return new URL(href.replace(/^\/*/, '/'), window.location.origin).toString();
                    } catch (_e) {
                        return href;
                    }
                };

                const candidateHref = (() => {
                    if (publicationCoverEditor.state?.photoHref) return publicationCoverEditor.state.photoHref;
                    if (publicationCoverEditor.state?.photoLocalPath) return publicationCoverEditor.state.photoLocalPath;
                    if (bg?.imageAbsHref) return bg.imageAbsHref;
                    return null;
                })();

                // Do NOT inline the photo; keep original href to preserve clip/group relationships
                let inlineHref = bg?.imageDataUrl || null;
                if (!inlineHref && candidateHref) {
                    const raw = candidateHref;
                    const abs = normalizeImgHref(toAbsolute(raw));
                    // Only inline if already a data URL; otherwise leave as external href
                    if (abs.startsWith('data:')) {
                        inlineHref = abs;
                    }
                }

                const bgHref = normalizeImgHref(candidateHref || inlineHref || bg?.imageAbsHref || null);
                const targetId = publicationCoverEditor.state?.photoId || 'photo_x5F_1';
                const images = Array.from(root.querySelectorAll('image')).filter(img => !img.closest('#hoakit-overlays'));
                const photoCandidate = findCoverPhotoNode(doc);
                const basePhotoEl = photoCandidate?.closest('#hoakit-overlays') ? null : photoCandidate;
                const hasBaseImages = images.length > 0 || !!basePhotoEl;
                const findClipChain = (img) => {
                    let cur = img;
                    while (cur && cur.nodeType === 1) {
                        const cAttr = cur.getAttribute('clip-path');
                        if (cAttr) return cAttr;
                        const cStyle = (cur.getAttribute('style') || '').match(/clip-path\s*:\s*url\([^\)]+\)/i);
                        if (cStyle && cStyle[0]) return cStyle[0].replace(/.*url\(([^)]+)\).*/, 'url($1)');
                        cur = cur.parentNode;
                    }
                    return null;
                };
                const hasClippedBase = images.some(img => !!findClipChain(img));
                const photoProxy = (elements || []).find(el => el?.isBackgroundProxy);

                if (logCover) {
                    logCover('cover merge base image state', {
                        images: images.map(i => ({
                            id: i.id || '',
                            clip: findClipChain(i)
                        })),
                        basePhotoEl: basePhotoEl ? (basePhotoEl.id || '(no-id)') : null,
                        hasBaseImages,
                        hasClippedBase,
                        bgHref
                    });
                }

                if (images.length && (bgHref || photoProxy)) {
                    const pickImage = () => {
                        const clipped = images.find(img => !!findClipChain(img));
                        if (clipped) return clipped;
                        const byId = images.find(img => img.id === targetId);
                        if (byId) return byId;
                        return images[0] || null;
                    };

                    const img = pickImage();
                    if (img) {
                        // Update href only; leave clip-path/group intact
                        if (bgHref) {
                            img.setAttribute('href', bgHref);
                            img.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', bgHref);
                        }
                        // Export the current proxy geometry into this clone, not the live background.
                        if (photoProxy) {
                            if (![photoProxy.x, photoProxy.y, photoProxy.width, photoProxy.height].every(value => Number.isFinite(Number(value))) ||
                                Number(photoProxy.width) <= 0 || Number(photoProxy.height) <= 0) {
                                throw new Error('The cover photo has invalid position or size. Adjust the photo before saving.');
                            }
                            img.setAttribute('x', Number(photoProxy.x) || 0);
                            img.setAttribute('y', Number(photoProxy.y) || 0);
                            img.setAttribute('width', Number(photoProxy.width));
                            img.setAttribute('height', Number(photoProxy.height));
                            img.removeAttribute('transform');
                        }
                        img.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                        if (hideBgImage) {
                            img.setAttribute('opacity', '0');
                            img.style.opacity = '0';
                        }
                        // If no clip chain exists, wrap the image in a group with a known clip-path to restore clipping
                        const existingClip = findClipChain(img);
                        if (!existingClip) {
                            const candidateIds = ['clip_x5f_1', 'clip_1', 'clip-x5f-1', 'clip-1'];
                            let chosenClip = null;
                            for (const cid of candidateIds) {
                                if (doc.getElementById(cid) || root.getElementById(cid)) {
                                    chosenClip = cid;
                                    break;
                                }
                            }
                            if (chosenClip) {
                                const parent = img.parentNode;
                                const wrapper = doc.createElementNS(svgNS, 'g');
                                wrapper.setAttribute('clip-path', `url(#${chosenClip})`);
                                // Insert wrapper in place of the image
                                if (parent) {
                                    parent.replaceChild(wrapper, img);
                                } else {
                                    root.appendChild(wrapper);
                                }
                                wrapper.appendChild(img);
                            }
                        }
                    }
                } else if (bgHref && width && height && !root.querySelector('#hoakit-overlays image')) {
                    const baseImg = doc.createElementNS(svgNS, 'image');
                    baseImg.setAttribute('href', bgHref);
                    baseImg.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', bgHref);
                    baseImg.setAttribute('x', 0);
                    baseImg.setAttribute('y', 0);
                    baseImg.setAttribute('width', width);
                    baseImg.setAttribute('height', height);
                    baseImg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                    if (hideBgImage) {
                        baseImg.setAttribute('opacity', '0');
                        baseImg.style.opacity = '0';
                    }
                    root.insertBefore(baseImg, root.firstChild);
                }

                // Remove any prior injected overlays
                const old = doc.getElementById('hoakit-overlays');
                const explicitOverlayIds = new Set(Array.from(old?.children || [])
                    .map(node => (node.getAttribute('id') || '').toLowerCase()));
                if (old && old.parentNode) old.parentNode.removeChild(old);

                const promotedIds = new Set((elements || []).filter(el => !el.isBackgroundProxy)
                    .flatMap(el => [el.svgId, el.displayId, el.id].filter(Boolean)));
                Array.from(root.children).forEach(node => {
                    if (['rect', 'path', 'polygon', 'ellipse', 'circle', 'line', 'polyline', 'text'].includes(node.localName) &&
                        promotedIds.has(node.getAttribute('id'))) node.remove();
                });

                if (stripTemplateText) {
                    removeTemplateTextNodes(doc);
                    hideOriginalTemplateShapes(doc);
                }

                const overlayGroup = doc.createElementNS(svgNS, 'g');
                overlayGroup.setAttribute('id', 'hoakit-overlays');

                // Gather clip defs we must promote (e.g., clip_1) before rendering
                const overlayClipIds = new Set();
                // Use root-level defs so clips are visible to base images
                let defsRoot = root.querySelector('defs');
                if (!defsRoot) {
                    defsRoot = doc.createElementNS(svgNS, 'defs');
                    root.insertBefore(defsRoot, root.firstChild);
                }

                // Preserve incoming order (already matches DOM traversal); do not resort by z
                const filteredElements = (() => {
                    if (!hasBaseImages) return elements || [];
                    const blockIds = new Set(['clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1', 'photo-1', 'photo_1', 'photo']);
                    return (elements || []).filter(el => {
                        if (!el) return false;
                        const idLower = (el.id || el.displayId || '').toLowerCase();
                        if (explicitOverlayIds.has((el.svgId || el.displayId || el.id || '').toLowerCase())) return true;
                        return !blockIds.has(idLower);
                    });
                })();

                const ordered = [...filteredElements]
                    // Paint lower z first so higher z overlays draw on top in the merged SVG
                    .sort((a, b) => (a?.z || 0) - (b?.z || 0));

                if (logCover) {
                    logCover('cover merge overlay elements', ordered.map(el => ({
                        id: el?.id || el?.displayId || '',
                        type: el?.type,
                        shape: el?.shape,
                        kind: el?.kind
                    })));
                }

                const applyHidden = (node, el) => {
                    if (!node || !el) return;
                    if (el.visible === false || el.visible === 'false' || el.visible === 0 || el.visible === '0') {
                        node.setAttribute('data-hidden', '1');
                        node.setAttribute('opacity', '0');
                    }
                };

                // First pass: promote clip polygons (clip_1 and x5f variants) into clipPath defs; do not render them visibly
                ordered.forEach(el => {
                    if (!el) return;
                    const type = el.type || 'text';
                    const kind = (el.shape || el.kind || type || '').toLowerCase();
                    if (hasBaseImages) {
                        // If base has images, ignore overlay clip shapes entirely
                        return;
                    }
                    if (type === 'shape' && ['clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1'].includes(el.id)) {
                        const cpId = 'clip_1';
                        if (!overlayClipIds.has(cpId)) {
                            const cp = doc.createElementNS(svgNS, 'clipPath');
                            cp.setAttribute('id', cpId);
                            const poly = doc.createElementNS(svgNS, 'polygon');
                            poly.setAttribute('points', el.points || '');
                            if (el.fill) poly.setAttribute('fill', el.fill);
                            cp.appendChild(poly);
                            defsRoot.appendChild(cp);
                            overlayClipIds.add(cpId);
                        }
                    }
                });

                ordered.forEach(el => {
                    if (!el) return;
                    const type = el.type || 'text';
                    const kind = (el.shape || el.kind || type || '').toLowerCase();
                    const idLower = (el.id || el.displayId || '').toLowerCase();
                    if (hasBaseImages && !explicitOverlayIds.has((el.svgId || el.displayId || el.id || '').toLowerCase()) &&
                        ['clip_1', 'clip-x5f-1', 'clip_x5f_1', 'clip-1', 'photo-1', 'photo_1', 'photo'].includes(idLower)) {
                        return; // skip overlay clip/photo when base already has clipped image
                    }
                    const x = Number(el.x) || 0;
                    const y = Number(el.y) || 0;
                    const w = Number(el.width) || 0;
                    const h = Number(el.height) || 0;
                    const color = el.color || '#000000';
                    const opacity = el.opacity !== undefined ? el.opacity : 1;
                    const strokeWidth = Number(el.strokeWidth) || 0;
                    const rotation = Number(el.rotation) || 0;
                    const flipX = el.flipX ? -1 : 1;
                    const flipY = el.flipY ? -1 : 1;
                    const fs = el.font?.size || 16;
                    if (type === 'group' && el.groupSvg) {
                        overlayGroup.appendChild(createCoverGroupSvgElement(el, doc));
                    } else if (type === 'text') {
                        const t = createCoverTextSvgElement(el, doc);
                        applyHidden(t, el);
                        overlayGroup.appendChild(t);
                        if (el.fitMode === 'sandwich') {
                            const rules = createCoverSandwichRules(el, t, doc);
                            applyHidden(rules, el);
                            overlayGroup.appendChild(rules);
                        }
                    } else if (type === 'image' && el.imagePath) {
                        // Skip background proxy elements: they are UI-only helpers and the real
                        // photo image (with its clip-path) already lives in the base SVG.
                        if (el.isBackgroundProxy) {
                            return; // do not add proxy as overlay image
                        }
                        const overlayId = (el.svgId || el.displayId || el.id || '').toLowerCase();
                        const isBaseImage = images.some(image =>
                            [el.svgId, el.displayId, el.id].some(id => id && id === image.id));
                        if (isBaseImage && !explicitOverlayIds.has(overlayId)) return;
                        // Ensure clipPath defs are present if needed
                        let overlayDefs = overlayGroup.querySelector('defs');
                        if (!overlayDefs) {
                            overlayDefs = doc.createElementNS(svgNS, 'defs');
                            overlayGroup.insertBefore(overlayDefs, overlayGroup.firstChild);
                        }
                        if (el.clipPathDef && el.clipPathId && !overlayDefs.querySelector(`#${el.clipPathId}`)) {
                            try {
                                const tmp = new DOMParser().parseFromString(`<svg xmlns="${svgNS}">${el.clipPathDef}</svg>`, 'image/svg+xml');
                                const cp = tmp.documentElement.firstElementChild;
                                if (cp) overlayDefs.appendChild(doc.importNode(cp, true));
                            } catch (_e) {}
                        }
                        const imgEl = doc.createElementNS(svgNS, 'image');
                        imgEl.setAttribute('id', el.displayId || el.id || '');
                        imgEl.setAttribute('data-z', el.z ?? 0);
                        imgEl.setAttribute('href', el.imagePath);
                        imgEl.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', el.imagePath);
                        imgEl.setAttribute('x', x);
                        imgEl.setAttribute('y', y);
                        if (w) imgEl.setAttribute('width', w);
                        if (h) imgEl.setAttribute('height', h);
                        imgEl.setAttribute('opacity', opacity);
                        imgEl.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                        if (el.clipPath && el.clipPathId) {
                            imgEl.setAttribute('clip-path', `url(#${el.clipPathId})`);
                        }
                        // If clipPathId exists, wrap image in a group that carries clip-path, mirroring source structure
                        if (el.clipPathId) {
                            const g = doc.createElementNS(svgNS, 'g');
                            g.setAttribute('clip-path', `url(#${el.clipPathId})`);
                            g.appendChild(imgEl);
                            applyHidden(g, el);
                            overlayGroup.appendChild(g);
                        } else {
                            applyHidden(imgEl, el);
                            overlayGroup.appendChild(imgEl);
                        }
                    } else if (type === 'shape') {
                        const fill = el.fill || color;
                        const stroke = el.stroke || 'none';
                        if (el.isBackgroundProxy) {
                            return;
                        }
                        const makeTransform = (extra = '') => {
                            const cx = x + w / 2;
                            const cy = y + h / 2;
                            const pieces = [
                                `translate(${cx},${cy})`,
                                `rotate(${rotation})`,
                                `scale(${flipX},${flipY})`,
                                `translate(${-cx},${-cy})`
                            ];
                            if (extra) pieces.push(extra);
                            return pieces.join(' ');
                        };

                        if (kind === 'ellipse') {
                            const ell = doc.createElementNS(svgNS, 'ellipse');
                            ell.setAttribute('id', el.displayId || el.id || '');
                            ell.setAttribute('data-z', el.z != null ? el.z : 0);
                            ell.setAttribute('data-locked', el.locked ? '1' : '0');
                            ell.setAttribute('cx', x + w / 2);
                            ell.setAttribute('cy', y + h / 2);
                            ell.setAttribute('rx', w / 2);
                            ell.setAttribute('ry', h / 2);
                            ell.setAttribute('fill', fill);
                            ell.setAttribute('fill-opacity', opacity);
                            if (stroke !== 'none' && strokeWidth > 0) {
                                ell.setAttribute('stroke', stroke);
                                ell.setAttribute('stroke-width', strokeWidth);
                            }
                            if (rotation || flipX !== 1 || flipY !== 1) {
                                ell.setAttribute('transform', makeTransform());
                            }
                            applyHidden(ell, el);
                            overlayGroup.appendChild(ell);
                        } else if (kind === 'polygon' && Array.isArray(el.points)) {
                            const poly = doc.createElementNS(svgNS, 'polygon');
                            poly.setAttribute('id', el.displayId || el.id || '');
                            poly.setAttribute('data-z', el.z != null ? el.z : 0);
                            poly.setAttribute('data-locked', el.locked ? '1' : '0');
                            const pts = el.points.map(p => `${Number(p.x) || 0},${Number(p.y) || 0}`).join(' ');
                            poly.setAttribute('points', pts);
                            poly.setAttribute('fill', fill);
                            poly.setAttribute('fill-opacity', opacity);
                            if (stroke !== 'none' && strokeWidth > 0) {
                                poly.setAttribute('stroke', stroke);
                                poly.setAttribute('stroke-width', strokeWidth);
                            }
                            if (rotation || flipX !== 1 || flipY !== 1) {
                                poly.setAttribute('transform', makeTransform());
                            }
                            applyHidden(poly, el);
                            overlayGroup.appendChild(poly);
                        } else if (type === 'image' && el.imagePath) {
                            const isExplicitOverlay = explicitOverlayIds.has(
                                (el.svgId || el.displayId || el.id || '').toLowerCase());
                            if (hasBaseImages && !isExplicitOverlay) return;
                            const imgEl = doc.createElementNS(svgNS, 'image');
                            imgEl.setAttribute('id', el.displayId || el.id || '');
                            imgEl.setAttribute('data-z', el.z ?? 0);
                            imgEl.setAttribute('href', el.imagePath);
                            imgEl.setAttributeNS('http://www.w3.org/1999/xlink', 'xlink:href', el.imagePath);
                            imgEl.setAttribute('x', x);
                            imgEl.setAttribute('y', y);
                            if (w) imgEl.setAttribute('width', w);
                            if (h) imgEl.setAttribute('height', h);
                            imgEl.setAttribute('opacity', opacity);
                            imgEl.setAttribute('preserveAspectRatio', 'xMidYMid meet');
                            if (!isExplicitOverlay && overlayClipIds.has('clip_1') && root.querySelector('clipPath#clip_1')) {
                                imgEl.setAttribute('clip-path', 'url(#clip_1)');
                            }
                            applyHidden(imgEl, el);
                            overlayGroup.appendChild(imgEl);
                        } else if (type === 'shape') {
                            const r = doc.createElementNS(svgNS, 'rect');
                            r.setAttribute('id', el.displayId || el.id || '');
                            r.setAttribute('data-z', el.z != null ? el.z : 0);
                            r.setAttribute('data-locked', el.locked ? '1' : '0');
                            r.setAttribute('x', x);
                            r.setAttribute('y', y);
                            r.setAttribute('width', w);
                            r.setAttribute('height', h);
                            r.setAttribute('fill', fill);
                            r.setAttribute('fill-opacity', opacity);
                            if (stroke !== 'none' && strokeWidth > 0) {
                                r.setAttribute('stroke', stroke);
                                r.setAttribute('stroke-width', strokeWidth);
                            }
                            if (rotation || flipX !== 1 || flipY !== 1) {
                                r.setAttribute('transform', makeTransform());
                            }
                            applyHidden(r, el);
                            overlayGroup.appendChild(r);
                        }
                    }
                });

                root.appendChild(overlayGroup);
                finalizeCoverSvgColors(doc, elements);
                const serializer = new XMLSerializer();
                return serializer.serializeToString(doc);
            } catch (err) {
                console.error('buildMergedSvg failed:', err);
                return null;
            }
        }

        function scheduleAccentCoverReapply() {
            if (!publicationCoverEditor.currentTemplate && !publicationCoverEditor.state.background) return;
            publicationCoverEditor.scheduleAccentUpdate(() => {
                applyAccentToActiveCover(true);
            }, 120);
        }

        async function applyAccentToActiveCover(forceBgReload = true) {
            const isCurrent = publicationCoverEditor.sessionGuard();
            const accentHex = getElementValue('modal_accentColor') || ACCENT_DEFAULT;
            if (!accentHex) return;
            if (!publicationCoverEditor.currentTemplate && !publicationCoverEditor.state.background) return;

            const tplInfo = parseCoverTemplateLocation(publicationCoverEditor.currentTemplate || '');
            if (!publicationCoverEditor.templateSource && tplInfo?.source) publicationCoverEditor.templateSource = tplInfo.source;

            publicationCoverEditor.colorsAdjusted = false;
            publicationCoverEditor.hueAdjusted = false;

            if (forceBgReload && publicationCoverEditor.currentTemplate) {
                try {
                    const bg = await loadCoverTemplateBackground(publicationCoverEditor.currentTemplate, accentHex);
                    if (!isCurrent()) return;
                    if (bg) publicationCoverEditor.state.background = bg;
                } catch (err) {
                    console.warn('cover accent background reload failed', err);
                }
            }

            await maybeApplyAccentPaletteToElements();
            if (!isCurrent()) return;

            publicationCoverEditor.state.dirty = true;
            renderCoverOverlay(publicationCoverEditor.state.background);
            renderCoverElementList();
        }

        async function updateCoverTemplatePreview() {
            publicationCoverEditor.previewVersion++;
            const isCurrent = publicationCoverEditor.sessionGuard();
            if (!publicationCoverEditor.currentTemplate && !publicationCoverEditor.previewCleared && publicationCoverEditor.savedTemplate) {
                publicationCoverEditor.currentTemplate = publicationCoverEditor.savedTemplate;
            }

            if (publicationCoverEditor.previewCleared && !publicationCoverEditor.currentTemplate) {
                publicationCoverEditor.state.background = null;
                renderCoverOverlay(null);
                renderCoverElementList();
                updateAddElementAvailability();
                return;
            }

            if (!publicationCoverEditor.currentTemplate) {
                publicationCoverEditor.state.background = null;
                renderCoverOverlay(null);
                updateAddElementAvailability();
                return;
            }

            // Proof should prefer the SVG template; only fall back to composed PNG when template is non-SVG
            // Load background raster for live overlay preview from the template (not the proof PNG)
            const accentHex = getElementValue('modal_accentColor') || ACCENT_DEFAULT;
            const bg = await loadCoverTemplateBackground(publicationCoverEditor.currentTemplate, accentHex);
            if (!isCurrent()) return;
            publicationCoverEditor.state.background = bg;
            const tplInfo = parseCoverTemplateLocation(publicationCoverEditor.currentTemplate || bg?.sourceUrl || '');
            publicationCoverEditor.templateSource = tplInfo.source;
            const skipTransformsForLocal = publicationCoverEditor.templateSource === 'author' || publicationCoverEditor.templateSource === 'user';
            publicationCoverEditor.colorsAdjusted = false;
            publicationCoverEditor.hueAdjusted = false;
            publicationCoverEditor.state.photoSwapCache = null;
            if (bg && Array.isArray(bg.fontFamilies)) {
                publicationCoverEditor.state.fontFamilies = bg.fontFamilies;
                populateFontFamilyOptions(bg.fontFamilies);
            }
            const hasSavedElements = Array.isArray(publicationCoverEditor.state.elements) && publicationCoverEditor.state.elements.length > 0;

            const hasExplicitOverlays = !!bg?.svgDoc?.querySelector('#hoakit-overlays');
            if (skipTransformsForLocal || hasExplicitOverlays) {
                // Explicit overlay groups use the same importer regardless of template storage.
                let loaded = false;
                if (bg && bg.svgDoc) {
                    console.log('cover overlay call: parsed svgDoc (local)', {
                        hasDoc: !!bg?.svgDoc,
                        rootTag: bg?.svgDoc?.documentElement?.tagName,
                        viewBox: bg?.svgDoc?.documentElement?.getAttribute?.('viewBox'),
                        width: bg?.svgDoc?.documentElement?.getAttribute?.('width'),
                        height: bg?.svgDoc?.documentElement?.getAttribute?.('height')
                    });
                    console.log('cover overlay call: loadCoverFromSavedSvg', {
                        hasDoc: !!bg?.svgDoc,
                        viewW: bg?.width,
                        viewH: bg?.height
                    });
                    const overlayElems = extractOverlayElements(bg.svgDoc, 'loadCoverFromSavedSvg');
                    const protectedIds = (() => {
                        try {
                            const ids = new Set();
                            const imgNodes = Array.from(bg.svgDoc.querySelectorAll('image'));
                            for (const imgNode of imgNodes) {
                                if (imgNode.closest('#hoakit-overlays')) continue;
                                const clipAttr = imgNode.getAttribute('clip-path');
                                if (clipAttr && clipAttr.match(/url\(#.+\)/i)) {
                                    const clipId = clipAttr.replace(/.*url\(#([^\)]+)\).*/, '$1');
                                    if (clipId) ids.add(clipId.toLowerCase());
                                    if (imgNode.id) ids.add(imgNode.id.toLowerCase());
                                    break; // take the first clipped image as the background photo
                                }
                            }
                            return ids;
                        } catch (_e) {
                            return new Set();
                        }
                    })();

                    const filteredOverlay = overlayElems.filter(el => {
                        const idLower = (el.id || el.displayId || '').toLowerCase();
                        if (protectedIds.has(idLower)) return false;
                        return true;
                    });
                    if (filteredOverlay.length) {
                        publicationCoverEditor.state.elements = normalizeCoverElements(filteredOverlay);
                        loaded = true;
                    } else {
                        publicationCoverEditor.state.elements = [];
                    }
                    // Detect photo frame from saved SVG (mirrors what seedElementsFromSvg does for shared templates)
                    if (!publicationCoverEditor.state.photoFrame) {
                        const photoNode = findCoverPhotoNode(bg.svgDoc);
                        if (photoNode && !photoNode.closest('#hoakit-overlays')) {
                            try {
                                publicationCoverEditor.state.photoFrame = readCoverPhotoFrame(photoNode);
                                // Record the actual node id so swaps target the right element.
                                if (photoNode.id && !publicationCoverEditor.state.photoId) {
                                    publicationCoverEditor.state.photoId = photoNode.id;
                                }
                                if (!publicationCoverEditor.state.photoHref) {
                                    const href = photoNode.getAttribute('href') || photoNode.getAttribute('xlink:href') || '';
                                    if (href) publicationCoverEditor.state.photoHref = href;
                                }
                            } catch (_pbe) {}
                        }
                    }
                }
                if (!loaded) {
                    console.warn('Local template missing hoakit-overlays; no elements loaded');
                    publicationCoverEditor.state.elements = [];
                    renderCoverElementList();
                    updateAddElementAvailability();
                    renderCoverOverlay(bg);
                    return;
                }
                // Seed a background proxy element if a photo frame was detected and no proxy exists yet,
                // so the eye icon is available to show/hide the background photo without clicking "Change Photo"
                const hasProxy = publicationCoverEditor.state.elements.some(e => e.isBackgroundProxy || e.id === 'photo_user');
                if (!hasProxy && publicationCoverEditor.state.photoFrame) {
                    const f = publicationCoverEditor.state.photoFrame;
                    const zMin = publicationCoverEditor.state.elements.length ?
                        Math.min(...publicationCoverEditor.state.elements.map(e => e.z || 0)) - 1 :
                        -9999;
                    const proxy = {
                        id: 'photo_user',
                        displayId: 'photo_1 (background)',
                        type: 'image',
                        x: f.x || 0,
                        y: f.y || 0,
                        width: f.width || f.intrinsicWidth || bg?.width || 800,
                        height: f.height || f.intrinsicHeight || bg?.height || 1100,
                        baseWidth: f.width || f.intrinsicWidth || bg?.width || 800,
                        baseHeight: f.height || f.intrinsicHeight || bg?.height || 1100,
                        opacity: 1,
                        z: zMin,
                        imagePath: publicationCoverEditor.state.photoHref || publicationCoverEditor.state.photoLocalPath || '',
                        scale: 1,
                        visible: true,
                        isBackgroundProxy: true,
                        locked: false,
                        // Use the detected photo element id so swaps hit the right node.
                        targetPhotoId: publicationCoverEditor.state.photoId || 'photo_x5F_1'
                    };
                    publicationCoverEditor.state.elements.push(proxy);
                    publicationCoverEditor.state.elements = normalizeCoverElements(publicationCoverEditor.state.elements);
                }
            } else {
                if (bg && bg.svgDoc && !hasSavedElements) {
                    await seedElementsFromSvg(bg.svgDoc, bg.width, bg.height);
                    if (!isCurrent()) return;
                }
                await applyCoverTextFromDialog();
                if (!isCurrent()) return;
                await maybeApplyAccentPaletteToElements();
                if (!isCurrent()) return;
            }

            if (skipTransformsForLocal || hasExplicitOverlays) {
                await applyCoverTextFromDialog();
                if (!isCurrent()) return;
            }

            // Ensure photo frame is hydrated immediately after load so later clicks don't trigger a rebuild that can nudge the background
            if (!publicationCoverEditor.state.photoFrame && bg && bg.svgDoc) {
                const hydratedFrame = hydratePhotoFrameFromSvg();
                if (hydratedFrame) {
                    publicationCoverEditor.state.photoFrame = hydratedFrame;
                    const proxyInit = publicationCoverEditor.state.elements.find(e => e.isBackgroundProxy);
                    if (proxyInit) {
                        proxyInit.x = hydratedFrame.x;
                        proxyInit.y = hydratedFrame.y;
                        proxyInit.width = hydratedFrame.width;
                        proxyInit.height = hydratedFrame.height;
                        proxyInit.baseWidth = hydratedFrame.intrinsicWidth || hydratedFrame.width;
                        proxyInit.baseHeight = hydratedFrame.intrinsicHeight || hydratedFrame.height;
                        // If the template image has an href and we haven't captured it yet, keep it
                        if (!publicationCoverEditor.state.photoHref) {
                            publicationCoverEditor.state.photoHref = proxyInit.imagePath || publicationCoverEditor.state.photoLocalPath || '';
                        }
                    }
                }
            }
            // Reapply persisted photo swap if available and file exists
            if ((publicationCoverEditor.state.photoHref || publicationCoverEditor.state.photoLocalPath) && publicationCoverEditor.state.background) {
                const persistedHref = publicationCoverEditor.state.photoHref || publicationCoverEditor.state.photoLocalPath;
                try {
                    const resp = await hoaFetch(persistedHref, {
                        method: 'HEAD',
                        credentials: 'same-origin'
                    });
                    if (!isCurrent()) return;
                    if (resp.ok) {
                        coverRebuildBackgroundSvg(persistedHref, null, 'persisted-photo-swap');
                    } else if (window?.HOA_CONFIG?.debug) {
                        console.debug('persisted photo missing, skipping swap', {
                            href: persistedHref,
                            status: resp.status
                        });
                    }
                } catch (_e) {
                    if (window?.HOA_CONFIG?.debug) {
                        console.debug('persisted photo check failed, skipping swap', {
                            href: persistedHref
                        });
                    }
                }
                if (!isCurrent()) return;
            }
            // Ensure a selectable background photo proxy exists when a photo frame is present
            (function ensurePhotoProxy() {
                const hasProxy = publicationCoverEditor.state.elements.some(e => e.isBackgroundProxy || e.id === 'photo_user');
                if (!hasProxy && publicationCoverEditor.state.photoFrame) {
                    const f = publicationCoverEditor.state.photoFrame;
                    const zMin = publicationCoverEditor.state.elements.length ?
                        Math.min(...publicationCoverEditor.state.elements.map(e => e.z || 0)) - 1 :
                        -9999;
                    const proxy = {
                        id: 'photo_user',
                        displayId: 'photo_1 (background)',
                        type: 'image',
                        x: f.x || 0,
                        y: f.y || 0,
                        width: f.width || f.intrinsicWidth || bg?.width || 800,
                        height: f.height || f.intrinsicHeight || bg?.height || 1100,
                        baseWidth: f.width || f.intrinsicWidth || bg?.width || 800,
                        baseHeight: f.height || f.intrinsicHeight || bg?.height || 1100,
                        opacity: 1,
                        z: zMin,
                        imagePath: publicationCoverEditor.state.photoHref || publicationCoverEditor.state.photoLocalPath || '',
                        scale: 1,
                        visible: true,
                        isBackgroundProxy: true,
                        locked: false,
                        targetPhotoId: 'photo_x5F_1'
                    };
                    publicationCoverEditor.state.elements.push(proxy);
                    publicationCoverEditor.state.elements = normalizeCoverElements(publicationCoverEditor.state.elements);
                }
            })();

            // Final filter: drop overlay items that match background clipped photo/clip IDs
            publicationCoverEditor.state.elements = normalizeCoverElements(
                filterElementsAgainstBackground(publicationCoverEditor.state.elements, publicationCoverEditor.state.background?.svgDoc)
            );

            await maybeApplyAccentPaletteToElements();
            if (!isCurrent()) return;

            renderCoverOverlay(publicationCoverEditor.state.background);
            renderCoverElementList();
            ensureCoverHistoryInitialized();
            publicationCoverEditor.state.dirty = false; // loading a template is not a user edit
            updateAddElementAvailability();
        }

        return {
            scheduleAccentCoverReapply,
            applyAccentToActiveCover,
            updateCoverTemplatePreview,
            handleCoverEditorKeydown,
            resetCoverHistory,
            ensureCoverHistoryInitialized,
            captureCoverState,
            pushCoverHistory,
            restoreCoverState,
            undoCoverChange,
            redoCoverChange,
            attachCoverUndoListeners,
            extractOverlayElements,
            ensureCoverDragListeners,
            normalizeHexColor,
            cssColorToHex,
            colorBrightness,
            isNeutralHex,
            colorInPalette,
            closestPaletteByBrightness,
            maybeApplyAccentPaletteToElements,
            evaluateCoverExpression,
            applyCoverTextFromDialog,
            coverElementsForTemplate,
            prepareRuntimeCoverPatches,
            prepareReusableCoverPatches,
            renderCoverColorSwatches,
            selectCoverColorSwatch,
            handleCoverColorInputChange,
            syncCoverHexField,
            handleCoverHexInputChange,
            setCoverColorMode,
            updateCoverColorModeUI,
            clearCoverSelection,
            handleCoverBackgroundClick,
            loadCoverTemplateBackground,
            renderCoverTemplateCardPreview,
            renderCoverHandles,
            renderCoverHandlesAtOrigin,
            renderCoverElementSvg,
            handleCoverElementClick,
            getCoverPointerCoords,
            startCoverDrag,
            handleCoverPointerMove,
            endCoverDrag,
            renderCoverOverlay,
            applyCoverPreviewZoom,
            adjustCoverPreviewZoom,
            renderCoverElementList,
            updateAddElementAvailability,
            handleCoverExportFormatChange,
            getExportQualityForFormat,
            toggleCoverElementList,
            expandCoverElementList,
            applyProxyToBackgroundById,
            syncPhotoFrameFromProxy,
            hydratePhotoFrameFromSvg,
            applyCoverElementListCollapseState,
            toggleCoverAspectLock,
            applyCoverListDropHighlight,
            handleCoverListDragStart,
            handleCoverListDragOver,
            handleCoverListDrop,
            handleCoverListDragLeave,
            updateAspectLockUI,
            updateCoverZFromOrder,
            selectCoverElement,
            selectCoverElementById,
            toggleCoverElementVisibility,
            handleCoverVisibilityClick,
            handleCoverLockClick,
            deleteCoverElementById,
            flipCoverElement,
            rotateCoverElement,
            handleCoverDeleteClick,
            syncCoverElementControls,
            ensureCoverElementBases,
            applyScaleToElement,
            getPolygonBBox,
            translatePolygon,
            scalePolygon,
            updateCoverElementField,
            updateCoverElementFont,
            alignCoverTextToContainer,
            setCoverTextCase,
            updateFontWeightOptionsForFamily,
            maybeTintSvgImage,
            seedElementsFromSvg,
            addFontFamilyCandidate,
            nudgeCoverZ,
            nextElementId,
            insertCoverElementAtTop,
            addCoverImageElement,
            ensureUserPhotoElement,
            changeCoverPhoto,
            toggleInlineCoverPhotoChooser,
            renderInlineCoverPhotoChooserItems,
            refreshInlineCoverPhotoChooser,
            selectInlineCoverPhoto,
            addCoverTextElement,
            addCoverRectElement,
            addCoverLineElement,
            addCoverRightTriangleElement,
            addCoverCircleElement,
            addCoverOvalElement,
            addSelectedCoverElement,
            convertSvgImageToShape,
            coverRebuildBackgroundSvg,
            populateFontFamilyOptions,
            createCoverTextSvgElement,
            buildOverlaySvgString,
            buildMergedSvg
        };
    };
})(globalThis);
