const assert = require('node:assert/strict');
const {spawnSync} = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const vm = require('node:vm');
const helper = require('../../js/template-style-helper.js');

function expectError(text, cursor, kind, message) {
    assert.throws(() => helper.findTarget(text, cursor, kind), message);
}

const original = 'First line\nsecond line{style font="Mea Culpa" color=accent pdf.offset=-2pt custom.option=keep .example}';
const target = helper.findTarget(original, 5, 'style');
assert.equal(target.marker.values.font, 'Mea Culpa');
const updated = helper.serialize('style', target.marker, {
    ...target.marker.values, color: '#123456', size: '14pt', 'pdf.offset': ''
});
assert.match(updated, /font="Mea Culpa"/);
assert.match(updated, /color=#123456/);
assert.match(updated, /custom\.option=keep/);
assert.match(updated, /\.example/);
assert.match(updated, /size=14pt/);
assert.doesNotMatch(updated, /pdf\.offset/);
assert.equal(helper.serialize('style', target.marker, target.marker.values), target.marker.raw);
const semicolon = helper.parseMarker("{style pstyle='sandwich';font='Times New Roman'}", 'style');
assert.equal(helper.serialize('style', semicolon, {...semicolon.values, pstyle: 'dropcap2'}),
    "{style pstyle=dropcap2;font='Times New Roman'}");
assert.equal(helper.serialize('style', null, {font: 'Mea Culpa', weight: 'bold'}),
    '{style weight=bold font="Mea Culpa"}');
assert.equal(helper.serialize('formline', null, {}), '{formline}');
assert.throws(() => helper.serialize('style', null, {}), /at least one/);
assert.throws(() => helper.parseMarker('{style size=12pt size=14pt}', 'style'), /repeats/);
assert.throws(() => helper.parseMarker('{style font="unfinished}', 'style'), /unrecognized|separated/);
assert.throws(() => helper.parseMarker('{STYLE size=12pt}', 'style'), /cannot be edited safely/);
assert.equal(helper.serialize('style', null, {font: 'Font; Family'}), '{style font="Font; Family"}');
assert.throws(() => helper.serialize('style', null, {font: 'bad {value}'}), /cannot contain/);
assert.throws(() => helper.serialize('style', helper.parseMarker('{style size=12pt}', 'style'), {size: ''}), /Remove Marker/);
assert.throws(() => helper.serialize('style', null, {font: 'a'.repeat(401)}), /too long/);

const inline = 'Before {formline width=80% pdf.width=20%} after';
const lineTarget = helper.findTarget(inline, inline.indexOf('width'), 'formline');
assert.equal(lineTarget.marker.values['pdf.width'], '20%');
assert.equal(helper.findTarget(inline, inline.indexOf(' after'), 'formline').marker.raw,
    '{formline width=80% pdf.width=20%}');
assert.equal(helper.findTarget(inline, inline.length, 'formline').marker, null);
assert.throws(() => helper.findTarget(inline, inline.indexOf('width'), 'style'), /outside/);
assert.equal(helper.findTarget('Text `{style size=9pt}` more', 4, 'style').marker, null);
expectError('Text `{style size=9pt}` more', 10, 'style', /outside code/);
expectError('Text {style size=12pt} more {style color=red}', 4, 'style', /multiple/);
expectError('{formline}{formline}', 10, 'formline', /between two/);
expectError('Text {style size=12pt', 4, 'style', /incomplete/);
expectError('Text {assn_name} here', 9, 'style', /outside/);
expectError('```md\nExample\n```', 8, 'style', /fenced code/);
expectError('---\ntitle: example\n---\nBody', 10, 'style', /YAML/);
expectError('- List item', 6, 'style', /lists/);
expectError('- List item\n  continuation', 18, 'style', /list/);
expectError('Word', 2, 'style', /word boundary/);
expectError('[link](https://example.test)', 12, 'style', /links/);
expectError('[link](https://example.test/a_(b)/end)', 32, 'style', /links/);
expectError('Text `unfinished code', 10, 'style', /outside code/);
expectError('<!-- comment\n\nanother line -->', 18, 'style', /comments/);
expectError('Text\n---', 2, 'style', /Setext/);
expectError('# Heading', 1, 'style', /heading marker/);
expectError('# Heading {#identifier}', 23, 'style', /heading attributes/);

assert.throws(() => helper.validate('style', helper.findTarget('# Heading', 9, 'style'), {pstyle: 'sandwich'}), /headings/);
assert.throws(() => helper.validate('style', helper.findTarget('Text ![alt](img.png)', 4, 'style'), {pstyle: 'dropcap2'}), /images/);
assert.throws(() => helper.validate('style', helper.findTarget('Text ![alt][ref]', 4, 'style'), {size: '12pt'}), /images/);
assert.throws(() => helper.validate('style', helper.findTarget('Text', 4, 'style'), {pstyle: 'sandwich', align: 'left'}), /centered/);
assert.throws(() => helper.validate('style', helper.findTarget('Text', 4, 'style'), {'dropcap.font': 'serif'}), /require/);
assert.throws(() => helper.validate('style', helper.findTarget('Text', 4, 'style'), {pstyle: 'dropcap2', 'pdf.offset': '1pt'}), /offset/);
assert.throws(() => helper.validate('formline', lineTarget, {width: 'invalid'}), /positive length/);
assert.throws(() => helper.validate('formline', lineTarget, {width: '.5in'}), /positive length/);
assert.throws(() => helper.validate('formline', lineTarget, {offset: '+2pt'}), /needs a length/);
assert.throws(() => helper.validate('style', helper.findTarget('Text', 4, 'style'), {size: 'bad'}), /Text size/);
assert.throws(() => helper.validate('style', helper.findTarget('Text', 4, 'style'), {size: '2rem'}), /Text size/);
assert.throws(() => helper.validate('style', helper.findTarget('Text', 4, 'style'), {color: '#12zz'}), /hexadecimal/);
assert.throws(() => helper.validate('style', helper.findTarget('Text', 4, 'style'), {lineheight: 'invalid'}), /positive line height/);

class Element {
    constructor(tag) {
        this.tagName = tag;
        this.children = [];
        this.attributes = {};
        this.style = {};
        this.listeners = {};
        this.value = '';
        this.textContent = '';
        this.disabled = false;
    }
    appendChild(child) { this.children.push(child); return child; }
    replaceChildren() { this.children = []; }
    setAttribute(name, value) { this.attributes[name] = value; }
    addEventListener(name, callback) { (this.listeners[name] ||= []).push(callback); }
    emit(name) { for (const callback of this.listeners[name] || []) callback(); }
}
global.document = {createElement: tag => new Element(tag)};
function descendants(root) { return [root, ...root.children.flatMap(descendants)]; }
function field(host, label) { return descendants(host).find(node => node.attributes['aria-label'] === label); }
function button(host, text) { return descendants(host).find(node => node.tagName === 'button' && node.textContent === text); }
function makeEditor(text, position) {
    const doc = {};
    let cursor = position;
    let selection = false;
    return {
        getDoc: () => doc,
        getValue: () => text,
        getCursor: () => ({line: 0, ch: cursor}),
        indexFromPos: pos => pos.ch,
        posFromIndex: index => ({line: 0, ch: index}),
        listSelections: () => [{anchor: {line: 0, ch: cursor}, head: {line: 0, ch: cursor + (selection ? 1 : 0)}}],
        somethingSelected: () => selection,
        replaceRange: (value, from, to) => { text = text.slice(0, from.ch) + value + text.slice(to.ch); },
        setCursor: pos => { cursor = pos.ch; },
        focus: () => {},
        select: () => { selection = true; },
        move: pos => { cursor = pos; }
    };
}
let editor = makeEditor('Hello world.', 12);
let host = new Element('div');
let footer = new Element('div');
let applied = 0;
const onApply = () => { applied++; };
helper.mount(host, editor, () => true, footer, onApply);
assert.equal(footer.hidden, false);
assert.deepEqual(footer.children.map(node => node.textContent), ['Cancel', 'Remove Marker', 'Apply']);
field(host, 'Paragraph style').value = 'dropcap2';
field(host, 'Paragraph style').emit('change');
field(host, 'Drop-cap font').value = 'serif';
field(host, 'Drop-cap font').emit('change');
assert.equal(button(footer, 'Apply').disabled, false);
button(footer, 'Apply').emit('click');
assert.equal(editor.getValue(), 'Hello world.{style pstyle=dropcap2 dropcap.font=serif}');
assert.equal(applied, 1);
helper.mount(host, editor, () => true, footer, onApply);
field(host, 'Drop-cap font').value = 'sans';
field(host, 'Drop-cap font').emit('change');
button(footer, 'Apply').emit('click');
assert.equal(editor.getValue(), 'Hello world.{style pstyle=dropcap2 dropcap.font=sans}');
assert.equal(applied, 2);
helper.mount(host, editor, () => true, footer, onApply);
button(footer, 'Remove Marker').emit('click');
assert.equal(editor.getValue(), 'Hello world.');
assert.equal(applied, 2);

editor = makeEditor(inline, inline.indexOf('width'));
host = new Element('div');
helper.mount(host, editor, () => true, footer, onApply);
assert.equal(field(host, 'Style type').value, 'formline');
field(host, 'Width').value = '60%';
field(host, 'Width').emit('input');
button(footer, 'Apply').emit('click');
assert.equal(editor.getValue(), 'Before {formline width=60% pdf.width=20%} after');
assert.equal(applied, 3);
helper.mount(host, editor, () => true, footer, onApply);
button(footer, 'Remove Marker').emit('click');
assert.equal(editor.getValue(), 'Before  after');

editor = makeEditor('First.', 6);
host = new Element('div');
helper.mount(host, editor, () => true, footer, onApply);
field(host, 'Text size').value = '12pt';
field(host, 'Text size').emit('input');
editor.move(0);
button(footer, 'Apply').emit('click');
assert.equal(editor.getValue(), 'First.');
assert.equal(applied, 3);
assert.ok(descendants(host).some(node => node.textContent.includes('cursor changed')));
button(footer, 'Cancel').emit('click');
assert.equal(editor.getValue(), 'First.');
assert.equal(applied, 4);
editor.select();
helper.mount(host, editor, () => true, footer, onApply);
assert.ok(descendants(host).some(node => node.textContent.includes('clear any text selection')));
assert.equal(footer.hidden, false);
assert.deepEqual(footer.children.map(node => node.textContent), ['Cancel']);
button(footer, 'Cancel').emit('click');
assert.equal(applied, 5);
helper.mount(host, null, () => false, footer, onApply);
assert.deepEqual(footer.children.map(node => node.textContent), ['Cancel']);
button(footer, 'Cancel').emit('click');
assert.equal(applied, 6);

const panelSource = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const panelStart = panelSource.indexOf('window.showPanelTab = function(tabName)');
const panelEnd = panelSource.indexOf('\n        };', panelStart);
assert.ok(panelStart >= 0 && panelEnd > panelStart);
const tabIds = ['Variables', 'Functions', 'Styles'].flatMap(name => [`panel${name}Tab`, `panel${name}Content`]);
const nodes = Object.fromEntries(tabIds.map(id => [id, new Element('div')]));
nodes.templatePanelFooter = new Element('div');
const mounts = [];
const storage = {};
const panelWindow = {templatePanelEditorContext: {codemirror: editor}};
const closeTemplatePanel = () => {};
const panelContext = vm.createContext({
    window: panelWindow,
    document: {getElementById: id => nodes[id] || null},
    HOAWorkspaceStorage: {setItem: (key, value) => { storage[key] = value; }, getItem: key => storage[key]},
    isAuthorMode: () => true,
    closeTemplatePanel,
    HOATemplateStyleHelper: {mount: (...args) => mounts.push(args)}
});
vm.runInContext(panelSource.slice(panelStart, panelEnd + '\n        };'.length)
    .replaceAll('<?php echo $color_dev; ?>', '#663399'), panelContext);
panelWindow.showPanelTab('styles');
assert.equal(nodes.panelStylesContent.style.display, 'block');
assert.equal(nodes.panelFunctionsContent.style.display, 'none');
assert.equal(mounts[0][1], editor);
assert.equal(mounts[0][2](), true);
assert.equal(mounts[0][3], nodes.templatePanelFooter);
assert.equal(mounts[0][4], closeTemplatePanel);
assert.equal(storage.templateHelperLastTab, 'styles');
panelWindow.showPanelTab('functions');
assert.equal(nodes.panelFunctionsContent.style.display, 'block');
assert.equal(nodes.panelStylesContent.style.display, 'none');
assert.equal(nodes.templatePanelFooter.hidden, true);
panelWindow.showPanelTab('unrecognized');
assert.equal(nodes.panelVariablesContent.style.display, 'block');
nodes.fixTextarea = new Element('textarea');
panelWindow.showPanelTab('styles');
assert.equal(mounts[1][1], null);

const generated = 'Styled paragraph.' + helper.serialize('style', null, {size: '12pt', weight: 'bold', color: '#336699'}) +
    '\n\nSign: ' + helper.serialize('formline', null, {width: '50px', thickness: '1px'}) + ' done.\n';
const filter = path.join(__dirname, '../gendocs/lua_filters/makeup.lua');
for (const format of ['html', 'latex']) {
    const result = spawnSync(process.env.PANDOC_BIN || 'pandoc', ['-f', 'markdown', '-t', format, `--lua-filter=${filter}`],
        {input: generated, encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    if (format === 'html') {
        assert.match(result.stdout, /font-size:12pt;font-weight:bold;color:#336699/);
        assert.match(result.stdout, /width:50px;border-bottom:1px/);
    } else {
        assert.match(result.stdout, /\\textbf\{\\textcolor\[HTML\]\{336699\}/);
        assert.match(result.stdout, /\\rule\[0pt\]\{37\.500pt\}\{0\.750pt\}/);
    }
}
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'hoa-style-helper-'));
const docx = path.join(temp, 'output.docx');
try {
    const result = spawnSync(process.env.PANDOC_BIN || 'pandoc',
        ['-f', 'markdown', '-t', 'docx', `--lua-filter=${filter}`, '-o', docx], {input: generated, encoding: 'utf8'});
    assert.equal(result.status, 0, result.stderr);
    const xml = spawnSync('unzip', ['-p', docx, 'word/document.xml'], {encoding: 'utf8'});
    assert.equal(xml.status, 0, xml.stderr);
    assert.match(xml.stdout, /<w:b(?:\s|\/|>)/);
    assert.match(xml.stdout, /<w:sz w:val="24"/);
    assert.match(xml.stdout, /<w:u w:val="single"/);
    assert.doesNotMatch(xml.stdout, /\{style|\{formline/);
} finally {
    if (fs.existsSync(docx)) fs.unlinkSync(docx);
    fs.rmdirSync(temp);
}
console.log('PASS style marker parsing, safe targeting, editor state, and HTML/LaTeX/Word rendering');
