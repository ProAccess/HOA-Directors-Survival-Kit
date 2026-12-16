(function (root) {
    'use strict';

    const styleFields = [
        ['pstyle', 'Paragraph style', ['', 'sandwich', 'dropcap2', 'dropcap3']],
        ['align', 'Alignment', ['', 'left', 'center', 'right', 'justify']],
        ['size', 'Text size', 'e.g. 12pt, 1.2em, 120%'],
        ['weight', 'Weight', ['', 'bold']],
        ['style', 'Text style', ['', 'italic']],
        ['font', 'Font family (HTML and Word)', 'e.g. Georgia'],
        ['color', 'Text color', 'e.g. accent-dark or #336699'],
        ['lineheight', 'Line height', 'e.g. 1.4'],
        ['offset', 'Vertical offset', 'e.g. -2pt'],
        ['dropcap.font', 'Drop-cap font', ['', 'sans', 'serif', 'decor']],
        ['dropcap.color', 'Drop-cap color', 'e.g. accent or #336699'],
        ['html.offset', 'HTML offset', 'e.g. -2pt'],
        ['pdf.offset', 'PDF offset', 'e.g. -2pt'],
        ['docx.offset', 'Word offset', 'e.g. -2pt'],
        ['docx.lineheight', 'Word line height', 'e.g. 1.4']
    ];
    const lineFields = [
        ['width', 'Width', 'e.g. 80%'],
        ['thickness', 'Thickness', 'e.g. 1px'],
        ['height', 'Legacy thickness (height)', 'e.g. 1px'],
        ['color', 'Color', 'e.g. accent or #336699'],
        ['lineheight', 'Line height', 'e.g. 1.4'],
        ['offset', 'Vertical offset', 'e.g. -2pt'],
        ['html.width', 'HTML width', 'e.g. 80%'],
        ['pdf.width', 'PDF width', 'e.g. 80%'],
        ['docx.width', 'Word width', 'e.g. 80%'],
        ['html.thickness', 'HTML thickness', 'e.g. 1px'],
        ['pdf.thickness', 'PDF thickness', 'e.g. 1px'],
        ['docx.thickness', 'Word thickness', 'e.g. 1px'],
        ['html.offset', 'HTML offset', 'e.g. -2pt'],
        ['pdf.offset', 'PDF offset', 'e.g. -2pt'],
        ['docx.offset', 'Word offset', 'e.g. -2pt']
    ];

    function parseMarker(raw, kind) {
        const head = raw.match(new RegExp('^\\{\\s*' + kind + '(?=\\s|:|;|\\})\\s*:?'));
        if (!head || !raw.endsWith('}')) throw new Error('This marker is incomplete or cannot be edited safely.');
        const tokens = [];
        const values = Object.create(null);
        let pos = head[0].length;
        while (pos < raw.length - 1) {
            const space = raw.slice(pos).match(/^[\s;]+/);
            if (space) pos += space[0].length;
            if (pos >= raw.length - 1) break;
            const start = pos;
            const rest = raw.slice(pos, -1);
            const pair = rest.match(/^([A-Za-z_][\w.-]*)\s*=\s*("[^"]*"|'[^']*'|[^\s{};"']+)/);
            if (pair) {
                const key = pair[1];
                if (Object.prototype.hasOwnProperty.call(values, key)) {
                    throw new Error(`The marker repeats "${key}". Resolve duplicate options in the editor first.`);
                }
                const token = pair[0];
                let value = pair[2];
                if (value[0] === '"' || value[0] === "'") value = value.slice(1, -1);
                if (!value || /[{}]/.test(value)) throw new Error(`The value of "${key}" cannot be edited safely.`);
                values[key] = value;
                pos += token.length;
                tokens.push({key, start, end: pos});
            } else {
                const attribute = rest.match(/^[.#][\w-]+(?=[\s;]|$)/);
                if (!attribute) throw new Error('The marker contains an unrecognized or incomplete option. Correct it in the editor first.');
                pos += attribute[0].length;
            }
            if (pos < raw.length - 1 && !/[\s;]/.test(raw[pos])) {
                throw new Error('The marker contains options that cannot be separated safely.');
            }
        }
        return {raw, values, tokens};
    }

    function encodeValue(value) {
        if (!value || /[{}\r\n]/.test(value)) throw new Error('Values cannot contain braces or line breaks.');
        if (/^[\w.#%+-]+$/.test(value)) return value;
        if (!value.includes('"')) return `"${value}"`;
        if (!value.includes("'")) return `'${value}'`;
        throw new Error('A value cannot contain both kinds of quotation marks.');
    }

    function serialize(kind, marker, values) {
        const fields = kind === 'style' ? styleFields : lineFields;
        const original = marker ? marker.values : {};
        const changes = [];
        const additions = [];
        for (const [key] of fields) {
            const value = (values[key] || '').trim();
            if (value === (original[key] || '')) continue;
            const token = marker?.tokens.find(item => item.key === key);
            const replacement = value ? `${key}=${encodeValue(value)}` : '';
            if (token) changes.push({...token, replacement});
            else if (replacement) additions.push(replacement);
        }
        if (!marker) {
            if (kind === 'style' && additions.length === 0) throw new Error('Choose at least one style option.');
            const result = `{${kind}${additions.length ? ' ' + additions.join(' ') : ''}}`;
            if (kind === 'style' && result.length > 400) throw new Error('This style marker is too long for template evaluation.');
            return result;
        }
        let result = marker.raw;
        for (const change of changes.sort((a, b) => b.start - a.start)) {
            result = result.slice(0, change.start) + change.replacement + result.slice(change.end);
        }
        if (additions.length) result = result.slice(0, -1) + ' ' + additions.join(' ') + '}';
        if (kind === 'style' && /^\{\s*style\s*:?[;\s]*\}$/i.test(result)) {
            throw new Error('Choose a style option, or use Remove Marker.');
        }
        if (kind === 'style' && result.length > 400) throw new Error('This style marker is too long for template evaluation.');
        return result;
    }

    function blockAt(text, caret) {
        if (!Number.isInteger(caret) || caret < 0 || caret > text.length) throw new Error('The cursor position is unavailable.');
        if (text.lastIndexOf('<!--', caret - 1) > text.lastIndexOf('-->', caret - 1)) {
            throw new Error('Place the cursor outside HTML comments.');
        }
        const lines = text.split('\n');
        let position = 0;
        let target = lines.length - 1;
        const starts = [];
        for (let i = 0; i < lines.length; i++) {
            starts.push(position);
            if (caret >= position && caret <= position + lines[i].length) {
                target = i;
                break;
            }
            position += lines[i].length + 1;
        }
        for (let i = starts.length; i < lines.length; i++) starts.push(starts[i - 1] + lines[i - 1].length + 1);
        if (lines[0]?.trim() === '---') {
            const end = lines.findIndex((line, i) => i > 0 && /^(---|\.\.\.)\s*$/.test(line));
            if (end < 0 || target <= end) throw new Error('Place the cursor in document text, outside YAML front matter.');
        }
        let fence = null;
        for (let i = 0; i <= target; i++) {
            const match = lines[i].match(/^ {0,3}(`{3,}|~{3,})(.*)$/);
            if (match) {
                const run = match[1];
                if (!fence) fence = {char: run[0], length: run.length};
                else if (run[0] === fence.char && run.length >= fence.length && !match[2].trim()) {
                    if (i === target) throw new Error('Styles cannot be edited inside a fenced code block.');
                    fence = null;
                }
                if (i === target) throw new Error('Styles cannot be edited inside a fenced code block.');
            } else if (i === target && fence) throw new Error('Styles cannot be edited inside a fenced code block.');
        }
        const line = lines[target];
        if (!line.trim()) throw new Error('Place the cursor in a paragraph or heading first.');
        const headingPrefix = line.match(/^ {0,3}#{1,6}\s+/);
        const heading = !!headingPrefix;
        const special = value => /^ {4,}|\t|^ {0,3}(?:>|[-+*]\s|\d+[.)]\s|`{3,}|~{3,}|#{1,6}\s)/.test(value);
        if (!heading && special(line)) throw new Error('This helper does not edit lists, quotes, indented code, or other complex blocks.');
        let first = target;
        let last = target;
        if (!heading) {
            while (first > 0 && lines[first - 1].trim() && !special(lines[first - 1])) first--;
            while (last + 1 < lines.length && lines[last + 1].trim() && !special(lines[last + 1])) last++;
        }
        const block = lines.slice(first, last + 1).join('\n');
        if (/^ {0,3}(?:=+|-{3,})\s*$/m.test(block) || /^\s*\|?[\s:|-]*\|[\s:|-]*$/m.test(block)) {
            throw new Error('Setext headings, tables, and horizontal rules must be edited directly in Markdown.');
        }
        if ((first > 0 && /^ {0,3}(?:>|[-+*]\s|\d+[.)]\s)/.test(lines[first - 1])) ||
            (last + 1 < lines.length && /^(?: {4,}|\t)\S/.test(lines[last + 1]))) {
            throw new Error('This paragraph may be part of a list, quote, or indented block. Edit its marker directly.');
        }
        const headingAttributes = heading ? line.match(/\s+\{[#.][^{}]*\}\s*$/) : null;
        return {start: starts[first], end: starts[last] + lines[last].length, heading,
            headingContentStart: heading ? starts[target] + headingPrefix[0].length : null,
            headingAttributesStart: headingAttributes ? starts[target] + headingAttributes.index : null,
            hasImage: /!\[|<img(?:\s|>)/i.test(block),
            hasFloat: /\\begin\s*\{wrapfigure\}|w:framePr/i.test(block)};
    }

    function protectedRanges(text) {
        const ranges = [];
        function closing(start, open, close) {
            let depth = 1;
            for (let i = start + 1; i < text.length; i++) {
                if (text[i] === '\\') { i++; continue; }
                if (text[i] === open) depth++;
                if (text[i] === close && --depth === 0) return i;
            }
            return -1;
        }
        for (let i = 0; i < text.length;) {
            if (text[i] === '\\') { i += 2; continue; }
            if (text.startsWith('<!--', i)) {
                const end = text.indexOf('-->', i + 4);
                const next = end < 0 ? text.length : end + 3;
                ranges.push({start: i, end: next, code: false});
                i = next;
            } else if (text[i] === '`') {
                let length = 1;
                while (text[i + length] === '`') length++;
                let next = i + length;
                let end = -1;
                while (next < text.length) {
                    if (text[next] !== '`') { next++; continue; }
                    let run = 1;
                    while (text[next + run] === '`') run++;
                    if (run === length) { end = next + run; break; }
                    next += run;
                }
                ranges.push({start: i, end: end < 0 ? text.length : end, code: true});
                i = end < 0 ? text.length : end;
            } else if (text[i] === '<') {
                const end = text.indexOf('>', i + 1);
                const next = end < 0 ? text.length : end + 1;
                ranges.push({start: i, end: next, code: false});
                i = next;
            } else if (text[i] === '[' || (text[i] === '!' && text[i + 1] === '[')) {
                const bracket = text[i] === '!' ? i + 1 : i;
                const end = closing(bracket, '[', ']');
                const open = end >= 0 ? text[end + 1] : '';
                if (open === '(' || open === '[') {
                    const tail = closing(end + 1, open, open === '(' ? ')' : ']');
                    const next = tail < 0 ? text.length : tail + 1;
                    ranges.push({start: i, end: next, code: false});
                    i = next;
                } else i++;
            } else i++;
        }
        return ranges;
    }

    function findTarget(text, caret, kind) {
        const block = blockAt(text, caret);
        const body = text.slice(block.start, block.end);
        const localCaret = caret - block.start;
        const protectedSpans = protectedRanges(body);
        if (protectedSpans.some(range => localCaret > range.start && localCaret < range.end)) {
            throw new Error('Place the cursor outside code, links, images, HTML, and comments.');
        }
        const markers = [];
        const re = /\{\s*(style|formline)(?=\s|:|;|})/gi;
        let match;
        while ((match = re.exec(body))) {
            const protectedSpan = protectedSpans.find(range => match.index >= range.start && match.index < range.end);
            if (protectedSpan) {
                if (!protectedSpan.code) throw new Error('A style marker inside a link, image, HTML, or comment must be edited directly.');
                continue;
            }
            const end = body.indexOf('}', re.lastIndex);
            if (end < 0 || body.slice(re.lastIndex, end).includes('{')) {
                throw new Error('An incomplete or nested marker must be corrected in the editor first.');
            }
            const markerKind = match[1].toLowerCase();
            markers.push({kind: markerKind, start: block.start + match.index, end: block.start + end + 1,
                raw: body.slice(match.index, end + 1)});
            re.lastIndex = end + 1;
        }
        const styles = markers.filter(marker => marker.kind === 'style');
        if (styles.length > 1) throw new Error('This paragraph has multiple style markers. Resolve them in the editor first.');
        const nearbyLines = markers.filter(item => item.kind === 'formline' && caret >= item.start && caret <= item.end);
        if (kind === 'formline' && nearbyLines.length > 1) {
            throw new Error('The cursor is between two form-line markers. Place it inside the one to edit.');
        }
        const marker = kind === 'style' ? styles[0] : nearbyLines[0];
        if (!marker) {
            if (block.heading && caret < block.headingContentStart) {
                throw new Error('Place the cursor after the heading marker, in the heading text.');
            }
            if (block.headingAttributesStart !== null && caret > block.headingAttributesStart) {
                throw new Error('Place the cursor before the heading attributes.');
            }
            const open = body.lastIndexOf('{', Math.max(0, localCaret - 1));
            const close = body.indexOf('}', open + 1);
            if (open >= 0 && close >= localCaret && localCaret > open) {
                throw new Error('Place the cursor outside the existing expression or marker.');
            }
            if (/[\p{L}\p{N}]/u.test(body[localCaret - 1] || '') && /[\p{L}\p{N}]/u.test(body[localCaret] || '')) {
                throw new Error('Place the cursor at a word boundary before inserting a marker.');
            }
        }
        return {block, marker: marker ? {...marker, ...parseMarker(marker.raw, kind)} : null};
    }

    function validate(kind, target, values) {
        const pstyle = (values.pstyle || '').toLowerCase();
        if (kind === 'style') {
            if (pstyle && !['sandwich', 'dropcap2', 'dropcap3'].includes(pstyle)) {
                throw new Error('Choose a supported named paragraph style.');
            }
            if (target.block.heading && pstyle) throw new Error('Named paragraph styles cannot be applied to headings.');
            if (target.block.hasImage || target.block.hasFloat) {
                throw new Error('Styles cannot be applied to paragraphs or headings containing images or floating content.');
            }
            if ((values['dropcap.font'] || values['dropcap.color']) && !/^dropcap[23]$/i.test(pstyle || '')) {
                throw new Error('Drop-cap options require a two- or three-line drop cap.');
            }
            if (pstyle === 'sandwich' && values.align && values.align !== 'center') {
                throw new Error('Sandwich paragraphs must be centered.');
            }
            if (/^dropcap[23]$/.test(pstyle || '') && ((values.align && values.align !== 'left') ||
                ['offset', 'html.offset', 'pdf.offset', 'docx.offset'].some(key => values[key]))) {
                throw new Error('Drop caps support left alignment and no paragraph offsets in PDF and Word.');
            }
            const dropcapFont = (values['dropcap.font'] || '').toLowerCase();
            if (dropcapFont && !['sans', 'poppins', 'serif', 'tinos', 'decor', 'meaculpa', 'mea culpa'].includes(dropcapFont)) {
                throw new Error('Choose a supported drop-cap font.');
            }
            if (/^dropcap[23]$/.test(pstyle || '') && ['decor', 'meaculpa', 'mea culpa'].includes(dropcapFont) &&
                (values.weight === 'bold' || values.style === 'italic')) {
                throw new Error('The decorative PDF drop-cap font does not support bold or italic.');
            }
        }
        for (const [key, value] of Object.entries(values)) {
            if (!value) continue;
            encodeValue(value);
            const namedSize = ['small', 'normal', 'large', 'larger', 'huge'].includes(value);
            if (kind === 'style' && key === 'size' && !namedSize &&
                (!/^(?:\d+(?:\.\d*)?|\.\d+)$|^\d+(?:\.\d*)?(?:px|pt|em|in|cm|mm|%)$/i.test(value) || parseFloat(value) <= 0)) {
                throw new Error('Text size needs a positive number or size such as 12pt or 1.2em.');
            }
            if (/(^|\.)color$/.test(key) && value.startsWith('#') &&
                !/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(value)) {
                throw new Error(`${key} needs a three- or six-digit hexadecimal color.`);
            }
            if (/(^|\.)offset$/.test(key) && !/^-?\d+(?:\.\d*)?(?:px|pt|in|cm|mm)$/i.test(value)) {
                throw new Error(`${key} needs a length such as -2pt or 3px.`);
            }
            if (/(^|\.)lineheight$/.test(key)) {
                const pattern = key === 'docx.lineheight'
                    ? /^(?:\d+(?:\.\d*)?|\.\d+)%?$/
                    : /^(?:\d+(?:\.\d*)?|\.\d+)(?:%|px|pt|em|in|cm|mm)?$/i;
                if (!pattern.test(value) || parseFloat(value) <= 0) {
                    throw new Error(`${key} needs a positive line height such as 1.4 or 140%.`);
                }
            }
            if (kind === 'formline' && /(^|\.)(width|thickness|height)$/.test(key)) {
                const units = key.endsWith('width') ? '(?:px|pt|in|cm|mm|%)' : '(?:px|pt|in|cm|mm)';
                if (!new RegExp(`^\\d+(?:\\.\\d*)?${units}$`, 'i').test(value) || parseFloat(value) <= 0) {
                    throw new Error(`${key} needs a positive length${key.endsWith('width') ? ' or percentage' : ''}.`);
                }
            }
        }
    }

    function mount(host, editor, isCurrentEditor, footer, closePanel) {
        host.replaceChildren();
        footer.replaceChildren();
        footer.hidden = true;
        const make = (tag, text, parent = host) => {
            const node = document.createElement(tag);
            if (text !== null) node.textContent = text;
            parent.appendChild(node);
            return node;
        };
        const cancel = make('button', 'Cancel', footer);
        cancel.type = 'button';
        cancel.className = 'dialog-button';
        cancel.addEventListener('click', () => {
            const shouldFocus = editor && typeof editor.focus === 'function' && isCurrentEditor();
            closePanel();
            if (shouldFocus) editor.focus();
        });
        footer.hidden = false;
        const help = make('p', 'Paragraph styles affect the whole paragraph or heading. Form lines are inserted at the cursor.');
        help.style.cssText = 'font-size:0.9em;color:#555;';
        const status = make('p', '', host);
        status.setAttribute('role', 'status');
        status.style.cssText = 'font-size:0.9em;color:#8a3b00;white-space:pre-wrap;';
        if (!editor || typeof editor.getDoc !== 'function') {
            status.textContent = 'Open a Markdown document in the editor to use Styles. Styles are not available in expression correction.';
            return;
        }
        const doc = editor.getDoc();
        const selections = editor.listSelections();
        if (selections.length !== 1 || selections[0].anchor.line !== selections[0].head.line ||
            selections[0].anchor.ch !== selections[0].head.ch) {
            status.textContent = 'Place a single cursor in the paragraph; clear any text selection first.';
            return;
        }
        const cursor = editor.getCursor();
        const caret = editor.indexFromPos(cursor);
        const source = editor.getValue();
        const targets = {};
        for (const kind of ['style', 'formline']) {
            try {
                targets[kind] = findTarget(source, caret, kind);
            } catch (error) {
                targets[kind] = {error: error.message};
            }
        }
        const label = make('label', 'Edit:', host);
        label.style.cssText = 'display:block;font-weight:bold;margin:8px 0;';
        const kindSelect = make('select', null, label);
        kindSelect.setAttribute('aria-label', 'Style type');
        for (const [value, text] of [['style', 'Paragraph / heading'], ['formline', 'Inline form line']]) {
            const option = make('option', text, kindSelect);
            option.value = value;
        }
        kindSelect.value = targets.formline.marker ? 'formline' : 'style';
        const fieldsByKind = {};
        const groups = {};
        const dropcapFields = [];
        const choiceLabels = {
            sandwich: 'Sandwich (borders above and below)',
            dropcap2: 'Drop cap (two lines)',
            dropcap3: 'Drop cap (three lines)',
            sans: 'Sans serif (Poppins)',
            serif: 'Serif (Tinos)',
            decor: 'Decorative (Mea Culpa)'
        };
        for (const [kind, fields] of [['style', styleFields], ['formline', lineFields]]) {
            const group = make('div', null);
            groups[kind] = group;
            const basic = make('div', null, group);
            const advanced = make('details', null, group);
            make('summary', 'Advanced / format-specific options', advanced);
            const inputs = {};
            fieldsByKind[kind] = inputs;
            for (const [key, text, choices] of fields) {
                const isAdvanced = key.includes('.') && !key.startsWith('dropcap.') ||
                    key === 'offset' || (kind === 'formline' && (key === 'height' || key === 'lineheight'));
                const field = make('label', text, isAdvanced ? advanced : basic);
                field.style.cssText = 'display:block;font-size:0.9em;margin:8px 0;';
                if (key.startsWith('dropcap.')) dropcapFields.push(field);
                const input = make(Array.isArray(choices) ? 'select' : 'input', null, field);
                input.style.cssText = 'display:block;width:100%;box-sizing:border-box;margin-top:3px;';
                input.setAttribute('aria-label', text);
                if (Array.isArray(choices)) {
                    for (const choice of choices) {
                        const option = make('option', choiceLabels[choice] || choice || 'Inherit / none', input);
                        option.value = choice;
                    }
                    const existing = targets[kind].marker?.values[key];
                    if (existing && !choices.includes(existing)) {
                        const option = make('option', `${existing} (existing)`, input);
                        option.value = existing;
                    }
                } else {
                    input.type = 'text';
                    input.placeholder = choices;
                }
                input.value = targets[kind].marker?.values[key] || '';
                if (isAdvanced && input.value) advanced.open = true;
                inputs[key] = input;
            }
        }
        const note = make('p', 'Sandwich borders follow text color. Decorative drop caps have PDF font restrictions. Font and line-height support varies by format; use Test Publish to check the result.');
        note.style.cssText = 'font-size:0.85em;color:#555;';
        const previewLabel = make('div', 'Code:', host);
        previewLabel.style.fontWeight = 'bold';
        const preview = make('code', '', host);
        preview.style.cssText = 'display:block;white-space:pre-wrap;overflow-wrap:anywhere;margin:5px 0 10px;';
        const remove = make('button', 'Remove Marker', footer);
        remove.type = 'button';
        remove.className = 'dialog-button';
        const apply = make('button', 'Apply', footer);
        apply.type = 'button';
        apply.className = 'dialog-button';
        const valuesFor = kind => Object.fromEntries(Object.entries(fieldsByKind[kind]).map(([key, input]) => [key, input.value.trim()]));
        function update() {
            const kind = kindSelect.value;
            const target = targets[kind];
            groups.style.style.display = kind === 'style' ? '' : 'none';
            groups.formline.style.display = kind === 'formline' ? '' : 'none';
            const showDropcap = /^dropcap[23]$/i.test(fieldsByKind.style.pstyle.value) ||
                fieldsByKind.style['dropcap.font'].value || fieldsByKind.style['dropcap.color'].value;
            for (const field of dropcapFields) field.style.display = showDropcap ? '' : 'none';
            remove.disabled = !target.marker;
            const unknown = target.marker ? Object.keys(target.marker.values)
                .filter(key => !Object.prototype.hasOwnProperty.call(fieldsByKind[kind], key)) : [];
            try {
                if (target.error) throw new Error(target.error);
                const values = valuesFor(kind);
                validate(kind, target, values);
                preview.textContent = serialize(kind, target.marker, values);
                status.textContent = unknown.length ? `Other existing options are preserved: ${unknown.join(', ')}.` :
                    (target.marker ? 'Editing the existing marker.' : 'A new marker will be inserted at the cursor.');
                apply.disabled = false;
            } catch (error) {
                preview.textContent = '';
                status.textContent = error.message;
                apply.disabled = true;
            }
        }
        function change(removeMarker) {
            try {
                if (!isCurrentEditor() || editor.getDoc() !== doc || editor.getValue() !== source ||
                    editor.listSelections().length !== 1 || editor.indexFromPos(editor.getCursor()) !== caret ||
                    editor.somethingSelected()) {
                    throw new Error('The document or cursor changed. Reopen the Styles tab to choose the target again.');
                }
                const kind = kindSelect.value;
                const target = targets[kind];
                const values = valuesFor(kind);
                if (!removeMarker) validate(kind, target, values);
                const replacement = removeMarker ? '' : serialize(kind, target.marker, values);
                const start = target.marker ? target.marker.start : caret;
                const end = target.marker ? target.marker.end : caret;
                editor.replaceRange(replacement, editor.posFromIndex(start), editor.posFromIndex(end), 'style-helper');
                const newCaret = caret < start ? caret : caret > end ? caret + replacement.length - (end - start) : start + replacement.length;
                editor.setCursor(editor.posFromIndex(newCaret));
                if (removeMarker) mount(host, editor, isCurrentEditor, footer, closePanel);
                else closePanel();
                editor.focus();
            } catch (error) {
                status.textContent = error.message;
            }
        }
        kindSelect.addEventListener('change', update);
        for (const inputs of Object.values(fieldsByKind)) {
            for (const input of Object.values(inputs)) {
                input.addEventListener('input', update);
                input.addEventListener('change', update);
            }
        }
        apply.addEventListener('click', () => change(false));
        remove.addEventListener('click', () => change(true));
        update();
    }

    const api = {findTarget, parseMarker, serialize, validate, mount};
    if (typeof module !== 'undefined' && module.exports) module.exports = api;
    root.HOATemplateStyleHelper = api;
})(typeof window !== 'undefined' ? window : globalThis);
