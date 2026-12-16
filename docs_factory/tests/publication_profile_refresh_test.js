const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');
const root = path.join(__dirname, '../..');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
function section(source, start, end) {
    const first = source.indexOf(start);
    const last = source.indexOf(end, first);
    assert.ok(first >= 0 && last > first);
    return source.slice(first, last).replace(/<\?php[\s\S]*?\?>/g, '');
}
const pending = [];
const checkbox = { checked: false };
const card = { dataset: { pubId: '1' }, querySelector: () => checkbox };
const catalog = { innerHTML: '' };
let availabilityUpdates = 0;
let errorMessage = '';
const context = vm.createContext({
    fields: { assn_name: { value: '' }, formal_name: { value: '' } },
    document: {
        body: { classList: { contains: name => name === 'normal-mode' } },
        getElementById: () => catalog,
        querySelectorAll: selector => selector === '.pub-container' ? [card] : []
    },
    HOAWorkspaceStorage: { getItem: () => 'false' },
    FormData, console, setTimeout: callback => callback(),
    $: () => ({ tooltip() {} }),
    updateTemplateAvailability: () => { availabilityUpdates++; },
    updateErrorMessage: message => { errorMessage = message; },
    hoaFetch: (url, options) => new Promise(resolve => {
        pending.push({ resolve, profile: JSON.parse(options.body.get('profileData')) });
    }),
    window: { hoaEdOrgCapture: { applyToFields() {} } }
});
loadExpressionValues(context);
vm.runInContext(section(generate, '    function loadPublications()', '    // Use existing isProfileComplete'), context);
vm.runInContext(section(profiler, '        function expressionFieldValue(', '        // Helper function to call Symfony processor'), context);
vm.runInContext(section(profiler, '        function assignFields(data)', '        //=============== Test Profile Management'), context);
async function main() {
    const initial = context.loadPublications();
    assert.equal(pending[0].profile.assn_name, '');
    context.assignFields({ assn_name: { value: 'Redwood Acres' } });
    assert.equal(pending[1].profile.assn_name, 'Redwood Acres', 'profile load immediately refreshes metadata');
    pending[1].resolve({ ok: true, text: async () => 'An orientation and guide for operating Redwood Acres' });
    await new Promise(resolve => setImmediate(resolve));
    assert.match(catalog.innerHTML, /Redwood Acres/);
    pending[0].resolve({ ok: true, text: async () => 'An orientation and guide for operating ' });
    await initial;
    assert.match(catalog.innerHTML, /Redwood Acres/, 'late initial request cannot erase loaded profile metadata');
    assert.equal(checkbox.checked, false, 'refresh retains per-card AI choice');
    assert.equal(availabilityUpdates, 1, 'stale results do not update availability');
    context.assignFields({ assn_name: { value: 'Another Association' } });
    assert.equal(pending[2].profile.assn_name, 'Another Association', 'switching profiles refreshes metadata');
    pending[2].resolve({ ok: true, text: async () => 'Another Association' });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(catalog.innerHTML, 'Another Association');
    const failed = context.loadPublications();
    pending[3].resolve({ ok: false, status: 500 });
    await failed;
    assert.match(errorMessage, /HTTP 500/, 'current HTTP failures are surfaced');
    assert.equal(catalog.innerHTML, 'Another Association', 'failed request retains catalog');
    const activation = section(profiler, '        async function activateCollapsible(', '        function activateActivityLink(');
    assert.match(activation, /activity === 'create'[\s\S]*?await loadPublications\(\)/, 'Create Documents entry refreshes edits made to profile');
    const clear = section(profiler, '        function clearFormForNewTestProfile()', '        // Global state for current test profile');
    assert.match(clear, /loadPublications\(\)/, 'clearing test profile refreshes catalog');
    console.log('PASS profile-load refresh, profile switching, stale response rejection, AI choices, errors, and Create Documents activation');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
