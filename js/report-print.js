/**
 * Prints a report the app wrote as Markdown, laid out as a page. The browser's print dialog can also save it as a PDF.
 * Handles only what the app's reports use: headings, paragraphs, bold, web links, and lists one level deep.
 */
(function (global) {
    'use strict';

    let prepared = null;

    function inline(text) {
        const kept = [];
        return text
            .replace(/\\([\\`*_{}\[\]#])/g, (_, character) => `\uE000${kept.push(character) - 1}\uE001`)
            .replace(/&(?!#?\w+;)/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;')
            .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
            .replace(/\[([^\]]+)\]\((https?:[^\s)]+)\)/g, '<a href="$2">$1</a>')
            .replace(/\uE000(\d+)\uE001/g, (_, index) => kept[index]);
    }

    /** A numbered item and the lines indented under it stay together, so a finding is not split between pages. */
    function toHtml(markdown) {
        const html = [];
        const open = [];
        const close = () => { while (open.length) html.push(`</${open.pop()}>`); };
        const inList = () => open[open.length - 1] === 'ul';
        for (const line of markdown.split('\n')) {
            const [, indent, marker, text] = /^(\s*)(#{1,3} |- |\d+\. )?(.*)$/.exec(line);
            if (!text) {
                close();
            } else if (marker?.startsWith('#')) {
                close();
                html.push(`<h${marker.length - 1}>${inline(text)}</h${marker.length - 1}>`);
            } else if (marker === '- ') {
                if (!inList()) {
                    html.push('<ul>');
                    open.push('ul');
                }
                html.push(`<li${indent && !open.includes('section') ? ' class="detail"' : ''}>${inline(text)}</li>`);
            } else if (marker) {
                close();
                html.push('<section>', `<p>${marker}${inline(text)}</p>`);
                open.push('section');
            } else {
                close();
                html.push(`<p>${inline(text)}</p>`);
            }
        }
        close();
        return html.join('\n');
    }

    global.HOAReportPrint = {
        toHtml,
        /** Names the report the Print button will print; null when its dialog closes. */
        prepare(report) {
            prepared = report;
        },
        /** False when the browser blocked the print window. */
        print() {
            if (!prepared) return false;
            const page = global.open('', '_blank', 'width=900,height=800');
            if (!page) return false;
            const title = inline(prepared.title);
            page.document.open();
            page.document.write(`<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>${title}</title><style>
                @page { margin: 0.8in; }
                body { font: 11pt/1.45 Georgia, "Times New Roman", serif; color: #000; max-width: 7.2in; margin: 0 auto; padding: 12px; }
                h1 { font-size: 17pt; } h2 { font-size: 13pt; margin-top: 1.6em; } h1, h2, h3 { font-family: Helvetica, Arial, sans-serif; break-after: avoid; }
                section { break-inside: avoid; margin: 0 0 1em; } section > p { margin-bottom: 0.3em; }
                ul { margin-top: 0.3em; padding-left: 1.4em; } li { margin-bottom: 0.25em; } li.detail { margin-left: 1.4em; }
                a { color: #000; }
                @media print { body { padding: 0; max-width: none; } }
            </style></head><body>${toHtml(prepared.markdown)}</body></html>`);
            page.document.close();
            page.focus();
            page.print();
            return true;
        }
    };
})(window);
