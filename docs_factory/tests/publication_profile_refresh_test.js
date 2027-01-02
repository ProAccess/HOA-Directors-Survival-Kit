const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');
const root = path.join(__dirname, '../..');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
const profiler = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const workspace = fs.readFileSync(path.join(root, 'js/workspace-context.js'), 'utf8');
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
        getElementById: id => id === 'pubGenErrMsg' ? { innerHTML: errorMessage } : catalog,
        querySelectorAll: selector => selector === '.pub-container' ? [card] : []
    },
    HOAWorkspaceStorage: { getItem: () => 'false' },
    processingStatusLocked: false,
    escapeHtml: value => value.replaceAll('<', '&lt;').replaceAll('>', '&gt;'),
    FormData, console, setTimeout: callback => callback(),
    $: () => ({ tooltip() {} }),
    updateTemplateAvailability: () => { availabilityUpdates++; },
    updateErrorMessage: message => { errorMessage = message; },
    hoaFetch: (url, options) => new Promise(resolve => {
        assert.equal(options.associationId, null, 'Catalog requests do not inherit a remembered association');
        pending.push({ resolve, profile: JSON.parse(options.body?.get('profileData') || '{}') });
    }),
    window: { hoaEdOrgCapture: { applyToFields() {} } }
});
vm.runInContext('const HOAWorkspace = {' +
    section(workspace, '        async responseError(', '        markProfileBaseline(') + '};', context);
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
    pending[3].resolve({ ok: false, status: 403, headers: new Headers({'Content-Type': 'text/html'}) });
    await failed;
    assert.match(errorMessage, /HTTP 403.*contact the site administrator/, 'proxy denials have useful fallback guidance');
    assert.equal(catalog.innerHTML, 'Another Association', 'failed request retains catalog');
    const recovered = context.loadPublications();
    pending[4].resolve({ok: true, text: async () => 'Recovered catalog'});
    await recovered;
    assert.equal(errorMessage, '', 'a successful refresh clears the earlier catalog error');

    const replacedFailure = context.loadPublications();
    pending[5].resolve({ ok: false, status: 403, headers: new Headers({'Content-Type': 'text/html'}) });
    await replacedFailure;
    errorMessage = 'Profile validation failed: choose a state.';
    const afterReplacement = context.loadPublications();
    pending[6].resolve({ok: true, text: async () => 'Recovered catalog'});
    await afterReplacement;
    assert.equal(errorMessage, 'Profile validation failed: choose a state.',
        'a catalog refresh does not erase an error another operation displayed');
    pending.splice(5, 2);

    const denied = new Response(JSON.stringify({error: 'Your login has changed. Reload the application before continuing.'}), {
        status: 409, headers: {'Content-Type': 'application/json'},
    });
    const changedLogin = context.loadPublications();
    pending[5].resolve(denied);
    await changedLogin;
    assert.match(errorMessage, /^Your login has changed\. Reload/);

    const fileDenial = new Response(JSON.stringify({
        accessDenied: true, message: 'This profile needs verified ownership. Contact the site administrator to request access.'
    }), {status: 403, headers: {'Content-Type': 'application/json'}});
    const publishPanel = {innerHTML: ''};
    Object.assign(context, {
        fields: {assn_ID: {value: 'REMEMBERED-ASSOCIATION'}},
        validatedTemplates: vm.runInContext('new Map()', context),
        Logger: {debug() {}},
        updatePublishButtonState() {},
        hoaFetch: async (_url, options) => {
            assert.equal(options.body.get('assn_ID'), 'REMEMBERED-ASSOCIATION');
            return fileDenial;
        },
    });
    context.document.getElementById = id => id === 'publish_publications_table' ? publishPanel : null;
    context.window.validatedTemplates = context.validatedTemplates;
    vm.runInContext(section(profiler, '        async function getFileList(', '        /**'), context);
    vm.runInContext(section(publish, '    async function loadPublicationsForPublishingInternal()', '    /**\n     * Alias for backward compatibility'), context);
    await context.loadPublicationsForPublishingInternal();
    assert.match(publishPanel.innerHTML, /needs verified ownership.*Contact the site administrator/);
    context.fields.assn_ID.value = '(Not yet determined)';
    context.hoaFetch = () => { assert.fail('No profile means no file or catalog request'); };
    await context.loadPublicationsForPublishingInternal();
    assert.match(publishPanel.innerHTML, /Sign in to publish your association/, 'Signed-out visitors are asked to sign in first');
    context.window.HOA_WORKSPACE_BOOTSTRAP = {account: 12};
    await context.loadPublicationsForPublishingInternal();
    assert.match(publishPanel.innerHTML, /Create or load an association profile before publishing/);
    delete context.window.HOA_WORKSPACE_BOOTSTRAP;

    context.fields.assn_ID.value = 'AUTHORIZED-ASSOCIATION';
    context.hoaFetch = async (url, options) => {
        if (options.body?.has('action')) return Response.json({files: []});
        assert.match(url, /pages\/publications\.php/);
        assert.equal(options.associationId, null);
        return Response.json({error: 'Your login has changed. Reload the application before continuing.'}, {status: 409});
    };
    await context.loadPublicationsForPublishingInternal();
    assert.match(publishPanel.innerHTML, /Your login has changed\. Reload/);
    const activation = section(profiler, '        async function activateCollapsible(', '        function activateActivityLink(');
    assert.match(activation, /activity === 'create'[\s\S]*?await loadPublications\(\)/, 'Create Documents entry refreshes edits made to profile');
    const clear = section(profiler, '        function clearFormForNewTestProfile()', '        // Global state for current test profile');
    assert.match(clear, /loadPublications\(\)/, 'clearing test profile refreshes catalog');
    console.log('PASS profile-load refresh, profile switching, stale response rejection, AI choices, errors, and Create Documents activation');
}
main().catch(error => { console.error(error); process.exitCode = 1; });
