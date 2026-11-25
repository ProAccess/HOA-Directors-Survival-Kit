const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/edit.php'), 'utf8');
const start = source.indexOf('            window.hoaKitSearchShortcuts.handler = function(e)');
const end = source.indexOf('            // Install the event listener', start);
assert.ok(start >= 0 && end > start);
for (const platform of ['MacIntel', 'Win32']) {
    for (const custom of [false, true]) {
        const calls = [];
        let hidden = false;
        let ready = true;
        let focused = false;
        const cm = {
            focus: () => { focused = true; },
            hasFocus: () => focused,
            execCommand: command => calls.push(command)
        };
        const context = vm.createContext({
            navigator: { platform },
            document: { getElementById: () => ({ classList: { contains: () => hidden } }) },
            USE_CUSTOM_SEARCH: custom,
            theEditor: { get codemirror() { return ready ? cm : null; } },
            window: {
                hoaKitSearchShortcuts: {},
                editorSearchFunctions: Object.fromEntries(['customFind', 'customReplace', 'findNext', 'findPrev']
                    .map(command => [command, () => calls.push(command)]))
            },
            console
        });
        vm.runInContext(source.slice(start, end), context);
        const key = (key, extra = {}) => {
            const event = {
                key, metaKey: platform === 'MacIntel', ctrlKey: platform !== 'MacIntel',
                shiftKey: false, altKey: false,
                preventDefault() { this.prevented = true; },
                stopPropagation() {},
                stopImmediatePropagation() { this.stopped = true; },
                ...extra
            };
            context.window.hoaKitSearchShortcuts.handler(event);
            return event;
        };
        assert.equal(key('f').prevented, true, 'Find is intercepted without requiring editor focus');
        assert.equal(calls.pop(), custom ? 'customFind' : 'find');
        assert.equal(focused, true);
        const replace = platform === 'MacIntel' ? key('f', { altKey: true }) : key('h');
        assert.equal(replace.prevented, true);
        assert.equal(calls.pop(), custom ? 'customReplace' : 'replace');
        if (platform === 'MacIntel') {
            assert.equal(key('F', { shiftKey: true }).prevented, true);
            assert.equal(calls.pop(), custom ? 'customReplace' : 'replace');
        }
        key('g');
        assert.equal(calls.pop(), 'findNext');
        key('g', { shiftKey: true });
        assert.equal(calls.pop(), 'findPrev');
        assert.equal(key('s').prevented, undefined, 'Save is unaffected');
        hidden = true;
        assert.equal(key('f').prevented, undefined, 'Other activity pages keep browser Find');
        hidden = false;
        ready = false;
        assert.equal(key('f').prevented, undefined, 'Unavailable editor does not swallow Find');
        ready = true;
        assert.equal(key('f', { defaultPrevented: true }).prevented, undefined);
    }
}
assert.match(source, /"Cmd-F": "find"/);
assert.match(source, /"Ctrl-F": "find"/);
assert.ok(source.includes('window.hoaKitSearchShortcuts?.cleanup?.();'));
assert.match(source, /const USE_CUSTOM_SEARCH = true;/, 'The bundled editor must use our custom Find dialog');
console.log('PASS editor Find/Replace, platform shortcuts, focus transitions, page scope, and reinstall cleanup');
