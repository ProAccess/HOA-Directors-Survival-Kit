const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const start = source.indexOf('        function updateButtonStates(newlyActiveActivity) {');
const end = source.indexOf('        // Add window resize listener', start);
assert.ok(start >= 0 && end > start);
const code = source.slice(start, end);

for (const isAuthor of [false, true]) {
    for (const isDocGenerated of [false, true]) {
        for (const activity of ['profile', 'edit', 'publish']) {
            const classes = new Set(['disabled']);
            const attributes = {};
            const image = {
                classList: {
                    remove: (...names) => names.forEach(name => classes.delete(name)),
                    add: name => classes.add(name)
                },
                setAttribute: (name, value) => { attributes[name] = value; }
            };
            const links = [];
            const scope = {
                document: { getElementById: id => id === 'progress_publish_img' ? { querySelector: () => image } : null },
                isAuthorMode: () => isAuthor,
                isDocGenerated,
                updateTemplatePeekTabVisibility() {}, updatePeekTabPositions() {}, updateInfoPeekTabVisibility() {},
                setTimeout() {}, activateActivityLink: (...args) => links.push(args),
                Logger: { debug() {} },
                $: () => ({ tooltip() {}, on() {} })
            };
            vm.runInNewContext(code, scope);
            scope.updateButtonStates(activity);
            const active = !isAuthor && activity === 'publish';
            assert.deepEqual([...classes], [active ? 'active' : 'outline']);
            assert.equal(attributes.alt, `Publish progress: ${active ? 'Active' : 'Enabled'}`);
            assert.ok(links.some(([name, enabled]) => name === 'publish' && enabled));
            if (!isAuthor) assert.match(attributes.title, active ? /Currently viewing/ : /Click to view and publish/);
        }
    }
}
console.log('PASS Publish navigation appearance matches its enabled state in both modes');
