const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const styles = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const rows = ['Cover', 'Handbook'].map(pubName => ({
    dataset: { pubName },
    classes: new Set(),
    classList: {
        toggle(name, enabled) {
            const row = rows.find(row => row.classList === this);
            if (enabled) row.classes.add(name);
            else row.classes.delete(name);
        },
    },
}));
const context = vm.createContext({
    document: { querySelectorAll: () => rows },
});
const start = source.indexOf('    function highlightPublicationRow(');
const end = source.indexOf('    async function openPublicationInfoModal(', start);
assert.ok(start >= 0 && end > start);
vm.runInContext(source.slice(start, end), context);
context.highlightPublicationRow('Cover');
assert.ok(rows[0].classes.has('publication-properties-active'));
assert.equal(rows[1].classes.size, 0);
context.highlightPublicationRow('Handbook');
assert.equal(rows[0].classes.size, 0, 'previous section loses the active highlight');
assert.ok(rows[1].classes.has('publication-properties-active'));
for (const [mode, color] of [['normal', 'norm'], ['author', 'dev']]) {
    assert.ok(styles.includes(`.${mode}-mode #publish_publications_table tr.publication-properties-active > td {
            background: <?php echo $color_lightest_${color}; ?> !important;`));
}
assert.ok(!styles.includes('tr[data-pub-kind="companion"] .template-list-title'));
assert.ok(source.includes('highlightPublicationRow(lastSelection.publicationName);'));
console.log('PASS active publication selection, mode-specific theme backgrounds, and title-band removal');
