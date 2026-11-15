const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
const moduleSource = fs.readFileSync(path.join(__dirname, '../../js/profile-form-components.js'), 'utf8');
function extract(start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    return source.slice(from, to);
}
const liveState = {status: 'ready', results: {name: {message: 'Live'}}};
let liveChecks = 0;
const context = vm.createContext({
    getCurrentProfileValidation: async () => liveState,
    profileValidation: {current: () => liveState},
    checkSectionsVerified: celebrate => { assert.equal(celebrate, false); liveChecks++; },
    formVerifiedAtLeastOnce: false,
    window: {}
});
vm.runInContext('var field = {' + extract('                        async validate(silent)',
    '                        applyValidationResult: function(result)') + '};', context);
vm.runInContext(moduleSource, context);
context.window.HOAProfileFormComponents.registerSection({
    component(name, options) {
        assert.equal(name, 'input-section');
        context.section = options.methods;
    }
});
vm.runInContext('var root = {' + extract('                        getProfileComponentValidation()',
    '                        readProfileFieldHelp(text)') + '};', context);

async function run() {
    assert.equal(await context.root.getProfileComponentValidation(), liveState);
    assert.equal(context.root.isProfileComponentValidationCurrent(liveState), true);
    assert.equal(context.root.isProfileComponentValidationCurrent({status: 'ready'}), false);
    context.root.recheckProfileAfterFieldValidation();
    assert.equal(liveChecks, 0);
    context.formVerifiedAtLeastOnce = true;
    context.root.recheckProfileAfterFieldValidation();
    context.root.recheckProfileAfterSectionValidation();
    assert.equal(liveChecks, 2);

    const state = {status: 'ready', results: {name: {message: 'Draft'}}};
    const events = [];
    const draftRoot = {
        async getProfileComponentValidation() { events.push('request'); return state; },
        isProfileComponentValidationCurrent(value) { events.push('freshness'); return value === state; },
        recheckProfileAfterFieldValidation() { events.push('field-recheck'); },
        recheckProfileAfterSectionValidation() { events.push('section-recheck'); },
        $emit(name) { events.push(name); }
    };
    const component = {
        $root: draftRoot, fldname: 'name', fld: {type: 'checkbox_h', options: {yes: true}, value: false},
        applyDisableRules() { events.push('disable'); },
        applyValidationResult(result) { events.push(result.message); return ['', result.message]; }
    };
    assert.deepEqual(await context.field.validate.call(component, false), ['', 'Draft']);
    assert.equal(component.fld.value, true);
    assert.deepEqual(events, ['disable', 'request', 'freshness', 'Draft', 'field-recheck']);
    events.length = 0;
    const section = {$root: draftRoot, applySectionValidation(results, silent) {
        assert.equal(results, state.results);
        assert.equal(silent, true);
        events.push('section-applied');
        return 2;
    }};
    assert.equal(await context.section.validateSec.call(section, true), 2);
    assert.deepEqual(events, ['bv::hide::tooltip', 'request', 'freshness', 'section-applied', 'section-recheck']);

    draftRoot.isProfileComponentValidationCurrent = () => false;
    events.length = 0;
    assert.equal(await context.field.validate.call(component, false), null);
    assert.deepEqual(events, ['disable', 'request']);
    assert.equal(await context.section.validateSec.call(section, false), null);
    assert.equal(liveChecks, 2, 'The draft root must not trigger live checks.');
    draftRoot.getProfileComponentValidation = async () => { throw new Error('Validation unavailable'); };
    await assert.rejects(context.field.validate.call(component, false), /Validation unavailable/);
    console.log('PASS component validation delegates to its own root and preserves stale-result checks');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
