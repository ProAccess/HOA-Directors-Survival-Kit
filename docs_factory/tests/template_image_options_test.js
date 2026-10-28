// Guards the rule that Markdown image options stay on the image's line: ![alt](src){options}.
// Markdown Formatter (mervin.markdown-formatter) once surrounded every image with blank lines,
// detaching options into stray paragraphs and splitting checkbox table rows (commit 5934852f).
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '../..');
const roots = ['docs_factory/authorfiles', 'docs_factory/publications'];
// Files with "copy" or "exper" in the name are preserved versions that must not be edited.
const preserved = /copy|exper/i;

const detachedOptions = /!\[[^\]\n]*\]\([^)\n]*\)(?:[ \t]+|[ \t]*\r?\n\s*)\{\s*(?:\.|#|[\w.-]+=)/g;
const splitTableRow = /^\|[^\n]*\|[ \t]*\r?\n[ \t]*\r?\n!\[/mg;

function maskFences(text) {
    return text.replace(/^(```|~~~)[\s\S]*?^\1/mg, block => block.replace(/[^\n]/g, ' '));
}

function findings(text) {
    const masked = maskFences(text);
    const lineOf = index => masked.slice(0, index).split('\n').length;
    return [
        ...[...masked.matchAll(detachedOptions)].map(m => 'line ' + lineOf(m.index) + ': image options detached'),
        ...[...masked.matchAll(splitTableRow)].map(m => 'line ' + lineOf(m.index) + ': table row split before image'),
    ];
}

function templateFiles() {
    const files = [];
    function walk(dir) {
        for (const entry of fs.readdirSync(dir, { withFileTypes: true })) {
            const full = path.join(dir, entry.name);
            if (entry.isDirectory()) walk(full);
            else if (entry.name.endsWith('.md') && !preserved.test(entry.name)) files.push(full);
        }
    }
    for (const dir of roots) walk(path.join(root, dir));
    return files;
}

let count = 0;
function test(name, run) {
    run();
    count++;
    console.log('PASS ' + name);
}

test('detector flags every shape the formatter produced and accepts correct images', () => {
    const formatted = [
        '![Picnic](images-md/picnic.png)\n\n{position=float-right width=50%}',
        '![Picnic](images-md/picnic.png)\n{width=50%}',
        '![Picnic](images-md/picnic.png) {width=50%}',
        '![](a.png){width=12px .inline-icon} Yes ![](a.png)\n\n{width=12px .inline-icon} No',
        '| [Issue 1] |  \n\n![](a.png){width=12px class="inline-icon"} Yes |',
    ];
    for (const text of formatted) assert.ok(findings(text).length > 0, text);
    const correct = [
        '![Picnic](images-md/picnic.png){position=float-right width=50%}',
        '![]({edu_org_logo_path}){position=float-right width=30%}\nText {assn_name} follows.',
        '![Picnic](images-md/picnic.png)\n\n{assn_name} hosts the picnic.',
        '```\n![x](y.png)\n\n{width=50%}\n```',
        '| [Issue 1] |  ![](a.png){width=12px class="inline-icon"} Yes |',
    ];
    for (const text of correct) assert.deepEqual(findings(text), [], text);
});

test('every template Markdown file keeps image options on the image line', () => {
    const files = templateFiles();
    assert.ok(files.some(f => f.endsWith('Directors_Handbook/Directors Handbook core.md')));
    const problems = files.flatMap(file => findings(fs.readFileSync(file, 'utf8'))
        .map(problem => path.relative(root, file) + ' ' + problem));
    assert.deepEqual(problems, [], 'Rejoin each {options} block to its image:\n' + problems.join('\n'));
});

console.log(count + ' template image option tests passed');
