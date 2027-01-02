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

const searchStart = source.indexOf('            window.editorSearchFunctions = {');
const searchEnd = source.indexOf('\n            };', searchStart);
const searchSetupEnd = source.indexOf('            // UPGRADE-SAFE APPROACH:', searchEnd);
assert.ok(searchStart >= 0 && searchEnd > searchStart && searchSetupEnd > searchEnd);

function searchFixture(text, replacement = '') {
    let selection = [0, 0];
    const position = ch => ({line: 0, ch});
    const pending = new Map();
    let timerId = 0;
    const listeners = new Map();
    const prompts = [];
    let continueFromStart = false;
    const cm = {
        on: (event, listener) => listeners.set(event, listener),
        setValue(value) {
            text = value;
            selection = [0, 0];
            listeners.get('change')?.(cm, {origin: 'setValue'});
        },
        getValue: () => text,
        getCursor: side => position(side === 'to' ? Math.max(...selection) : selection[1]),
        setCursor: pos => { selection = [pos.ch, pos.ch]; },
        indexFromPos: pos => pos.ch,
        posFromIndex: position,
        getRange: (from, to) => text.slice(from.ch, to.ch),
        getSearchCursor(pattern, from = position(0)) {
            const iterator = text.matchAll(typeof pattern === 'string' ? new RegExp(pattern, 'g') : pattern);
            let match;
            return {
                findNext() {
                    do { match = iterator.next().value; } while (match && match.index < from.ch);
                    return !!match;
                },
                from: () => position(match.index),
                to: () => position(match.index + match[0].length)
            };
        },
        replaceRange(value, from, to) {
            text = text.slice(0, from.ch) + value + text.slice(to.ch);
            selection = [from.ch + value.length, from.ch + value.length];
        },
        getAllMarks: () => [],
        markText() {},
        setSelection: (from, to) => { selection = [from.ch, to.ch]; },
        scrollIntoView() {}
    };
    const elements = {
        searchInput: {value: 'cat'}, replaceInput: {value: replacement},
        searchResults: {style: {}}
    };
    const window = {
        searchDialogEditor: cm, HOA_CONFIG: {search_highlight_limit: 1},
        confirm: message => { prompts.push(message); return continueFromStart; }
    };
    const flush = () => {
        for (const [id, callback] of pending) {
            pending.delete(id);
            callback();
        }
    };
    vm.runInNewContext(source.slice(searchStart, searchSetupEnd), {
        window, console, codeMirror: cm, document: {getElementById: id => elements[id]},
        setTimeout: callback => { pending.set(++timerId, callback); return timerId; },
        clearTimeout: id => pending.delete(id)
    });
    const search = window.editorSearchFunctions;
    search.performLiveSearch();
    flush();
    return { cm, search, prompts, get selection() { return selection; },
        allowWrap() { continueFromStart = true; } };
}

function replaceIn(text, currentMatch, replacement, expectedText, expectedSelection, wrap = null) {
    const fixture = searchFixture(text, replacement);
    const { cm, search, prompts } = fixture;
    if (wrap) fixture.allowWrap();
    for (let i = 0; i < currentMatch; i++) search.dialogFindNext();
    search.dialogReplace();
    assert.equal(cm.getValue(), expectedText);
    assert.deepEqual(fixture.selection, expectedSelection, 'Replace immediately advances or leaves the caret after the edit');
    assert.equal(prompts.length, wrap === null ? 0 : 1);
    if (wrap === false) {
        search.dialogFindNext();
        assert.deepEqual(fixture.selection, expectedSelection, 'Next still asks before wrapping after a cancelled Replace wrap');
        assert.equal(prompts.length, 2);
    }
}

replaceIn('cat cat          cat', 1, 'dog?', 'cat dog?          cat', [18, 21]);
replaceIn('cat   cat', 0, 'cat cat', 'cat cat   cat', [10, 13]);
replaceIn('cat cat', 1, '', 'cat ', [0, 3], true);
replaceIn('cat cat', 1, 'dog', 'cat dog', [7, 7], false);
replaceIn('cat', 0, 'cat cat', 'cat cat', [7, 7]);
replaceIn('catcat', 0, '', 'cat', [0, 3]);
const gap = ' '.repeat(2048);
replaceIn(`cat cat${gap}cat`, 1, 'dog', `cat dog${gap}cat`, [2055, 2058]);
console.log('PASS single replacement advances, wraps, and skips newly inserted matches');

for (const next of [({search}) => search.dialogFindNext(), ({search, cm}) => search.findNext(cm)]) {
    const fixture = searchFixture('cat cat');
    next(fixture);
    assert.deepEqual(fixture.selection, [4, 7]);
    assert.equal(fixture.prompts.length, 0, 'No prompt while there is another match ahead');
    next(fixture);
    assert.deepEqual(fixture.prompts, ['Reached end of file. Continue from start?']);
    assert.deepEqual(fixture.selection, [4, 7], 'Cancel leaves the last match selected');
    fixture.allowWrap();
    next(fixture);
    assert.equal(fixture.prompts.length, 2);
    assert.deepEqual(fixture.selection, [0, 3], 'Confirm selects the first match');

    const moved = searchFixture('cat cat cat cat');
    next(moved);
    moved.cm.setCursor({line: 0, ch: 12});
    next(moved);
    assert.deepEqual(moved.selection, [12, 15], 'Next starts at the moved caret, including a match at that position');
    moved.cm.setCursor({line: 0, ch: 0});
    next(moved);
    assert.deepEqual(moved.selection, [0, 3], 'Moving backward finds the first match without wrapping');
    assert.equal(moved.prompts.length, 0);
}
console.log('PASS forward Find starts at the caret and asks before wrapping by dialog or keyboard');

const switchedFile = searchFixture('cat cat', 'dog');
switchedFile.search.dialogReplace();
switchedFile.cm.setValue(''); // Close after saving.
switchedFile.cm.setValue('cathedral cat');
assert.deepEqual(switchedFile.selection, [0, 0], 'Opening the next file does not move the cursor');
switchedFile.search.dialogFindNext();
assert.deepEqual(switchedFile.selection, [0, 3], 'Next finds the first match in the new file');
switchedFile.search.dialogFindNext();
assert.deepEqual(switchedFile.selection, [10, 13], 'Next uses the new file positions, not the previous results');
assert.equal(switchedFile.prompts.length, 0);
switchedFile.cm.setValue('no matches here');
switchedFile.search.dialogReplace();
assert.equal(switchedFile.cm.getValue(), 'no matches here', 'Replace cannot use a match from a different file');
console.log('PASS open Find dialog keeps its query and drops old positions when switching files');
