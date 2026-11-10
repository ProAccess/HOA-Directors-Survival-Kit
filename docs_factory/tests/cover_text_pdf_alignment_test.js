const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const { execFileSync } = require('node:child_process');

const source = fs.readFileSync(path.join(__dirname, '../../js/cover-editor-actions.js'), 'utf8');
const start = source.indexOf('        function createCoverTextSvgElement(');
const end = source.indexOf('\n        function buildOverlaySvgString(', start);
assert.ok(start >= 0 && end > start);
const escape = value => String(value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
function node(tag) {
    return {
        attributes: {}, children: [], textContent: '',
        setAttribute(name, value) { this.attributes[name] = value; },
        appendChild(child) { this.children.push(child); },
        serialize() {
            return `<${tag} ${Object.entries(this.attributes).map(([name, value]) => `${name}="${escape(value)}"`).join(' ')}>` +
                escape(this.textContent) + this.children.map(child => child.serialize()).join('') + `</${tag}>`;
        }
    };
}
const context = vm.createContext({
    document: {
        createElement: () => ({ getContext: () => ({
            // A 50px monospace font advances approximately 30 units per character.
            measureText: text => ({ width: text.length * 30 })
        }) }),
        createElementNS: (_ns, tag) => node(tag)
    },
    canonicalizeFontFamilyForSvg: value => value,
    coverDisplayText: element => element.text,
    writeCoverColorMetadata() {}, console
});
vm.runInContext(source.slice(start, end), context);
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'cover-text-pdf-'));
try {
    for (const align of ['center', 'right']) {
        const element = context.createCoverTextSvgElement({
            id: 'title', x: 25, y: 100, width: 550, height: 100, align,
            text: 'Redwood Acres', font: { size: 50, family: 'monospace' }
        });
        const svg = path.join(dir, `${align}.svg`);
        const pdf = path.join(dir, `${align}.pdf`);
        fs.writeFileSync(svg, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 595.3 841.9">' +
            element.serialize() + '</svg>');
        execFileSync('rsvg-convert', ['-f', 'pdf', '--width', '612', '--height', '792', '-o', pdf, svg]);
        const bbox = execFileSync('pdftotext', ['-bbox', pdf, '-'], { encoding: 'utf8' });
        const pageWidth = Number(bbox.match(/<page width="([^"]+)"/)[1]);
        const words = [...bbox.matchAll(/<word xMin="([^"]+)"[^>]*xMax="([^"]+)"[^>]*>/g)];
        assert.ok(words.length, 'PDF retains searchable title text');
        const left = Math.min(...words.map(word => Number(word[1])));
        const right = Math.max(...words.map(word => Number(word[2])));
        const actual = align === 'center' ? (left + right) / 2 : right;
        const expected = (align === 'center' ? 300 : 575) * pageWidth / 595.3;
        const errorAtLetterSize = Math.abs(actual - expected) * 612 / pageWidth;
        assert.ok(errorAtLetterSize < 2, `${align} title error ${errorAtLetterSize.toFixed(2)}pt exceeds 2pt`);
        console.log(`PASS actual ${align} PDF title position within ${errorAtLetterSize.toFixed(2)}pt`);
    }
} finally {
    for (const file of fs.readdirSync(dir)) fs.unlinkSync(path.join(dir, file));
    fs.rmdirSync(dir);
}
