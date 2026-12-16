// Formats inline ballot symbols in the editor preview, matching the publishing syntax.
(function (root, factory) {
    const api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    else root.HOAInlineSymbolPreview = api;
}(typeof window === 'undefined' ? globalThis : window, function () {
    'use strict';

    function defaultSize(text) {
        const value = typeof text === 'string' ? text.trim() : '';
        if (!/^(?:0|[1-9]\d*)(?:\.\d+)?$/.test(value) || Number(value) <= 0 || Number(value) > 100) {
            throw new Error('The server’s inline symbol configuration is invalid. Please tell your site administrator.');
        }
        return Number(value);
    }

    function parse(text, defaultValue) {
        const parts = [];
        const glyphs = /[☐☑☒▢]/g;
        const number = value => /^(?:\d+\.?\d*|\.\d+)$/.test(value) && Number.isFinite(Number(value)) ? Number(value) : null;
        let cursor = 0;
        let match;
        while ((match = glyphs.exec(text))) {
            if (match.index > cursor) parts.push({ text: text.slice(cursor, match.index) });
            const symbol = match[0];
            cursor = glyphs.lastIndex;
            const part = { symbol, size: defaultValue, relative: true };
            if (text[cursor] === '(') {
                const end = text.indexOf(')', cursor + 1);
                const contents = text.slice(cursor + 1, end === -1 ? text.length : end);
                if (/^\s*(?:[\d.]|[sS][\d.+-]|[cC]#|[yY][\d.+-])/.test(contents)) {
                    if (end === -1) throw new Error(`missing closing parenthesis after ${symbol}`);
                    const seen = new Set();
                    for (const raw of contents.split(',')) {
                        const token = raw.trim();
                        let kind, value;
                        if (/^[cC]/.test(token)) {
                            kind = 'color';
                            if (!/^[cC]#[0-9a-fA-F]{6}$/.test(token)) {
                                throw new Error(`invalid options for ${symbol}: color must be a six-digit hexadecimal value, such as c#336699`);
                            }
                            part.color = token.slice(1).toUpperCase();
                        } else if (/^[yY]/.test(token)) {
                            kind = 'offset';
                            const offset = token.match(/^[yY]([+-]?[\d.]+)px$/);
                            value = offset && number(offset[1].replace(/^[+-]/, ''));
                            if (value === null || value === false || value > 1000) {
                                throw new Error(`invalid options for ${symbol}: vertical offset must be in pixels from -1000px to 1000px, such as y-2px`);
                            }
                            part.offset = offset[1].startsWith('-') ? -value : value;
                        } else {
                            kind = 'size';
                            const sized = /^[sS]/.test(token);
                            let size = sized ? token.slice(1) : token;
                            const unit = size.match(/(em|pt|x)$/)?.[1] || '';
                            if (unit) size = size.slice(0, -unit.length);
                            value = number(size);
                            if (value === null || value <= 0 || (unit === 'pt' && !sized)
                                || (unit === 'pt' ? value > 1638 : value > 100)) {
                                throw new Error(`invalid options for ${symbol}: size must be a positive multiplier up to 100 or an s-prefixed point size up to 1638pt`);
                            }
                            part.size = value;
                            part.relative = unit !== 'pt';
                        }
                        if (seen.has(kind)) throw new Error(`invalid options for ${symbol}: duplicate ${kind} option`);
                        seen.add(kind);
                    }
                    cursor = end + 1;
                    glyphs.lastIndex = cursor;
                }
            }
            parts.push(part);
        }
        if (cursor < text.length) parts.push({ text: text.slice(cursor) });
        return parts;
    }

    function render(html, config, doc) {
        const template = doc.createElement('template');
        template.innerHTML = html;
        const errors = [];
        let size;
        try {
            size = defaultSize(config);
        } catch (error) {
            errors.push(error.message);
        }
        if (size !== undefined) {
            const walker = doc.createTreeWalker(template.content, 4);
            const nodes = [];
            while (walker.nextNode()) nodes.push(walker.currentNode);
            for (const node of nodes) {
                if (!/[☐☑☒▢]/.test(node.data)
                    || node.parentElement?.closest('code,pre,script,style,textarea,svg,math')) continue;
                let parts;
                try {
                    parts = parse(node.data, size);
                } catch (error) {
                    errors.push(error.message);
                    continue;
                }
                const fragment = doc.createDocumentFragment();
                for (const part of parts) {
                    if (part.text !== undefined) {
                        fragment.append(doc.createTextNode(part.text));
                    } else {
                        const span = doc.createElement('span');
                        span.className = 'hoa-inline-symbol';
                        span.textContent = part.symbol;
                        span.style.fontSize = part.size + (part.relative ? 'em' : 'pt');
                        if (part.color) span.style.color = part.color;
                        if (part.offset) {
                            span.style.position = 'relative';
                            span.style.top = -part.offset + 'px';
                        }
                        fragment.append(span);
                    }
                }
                node.replaceWith(fragment);
            }
        }
        if (errors.length) {
            const warning = doc.createElement('div');
            warning.className = 'hoa-inline-symbol-warning';
            warning.setAttribute('role', 'alert');
            warning.textContent = 'Inline symbol preview: ' + [...new Set(errors)].join('; ');
            template.content.prepend(warning);
        }
        return template.innerHTML;
    }

    return { defaultSize, parse, render };
}));
