const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const loadExpressionValues = require('./profile_expression_values_fixture');
const loadProfileInput = require('./profile_input_component_fixture');
const { execFileSync } = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const source = fs.readFileSync(path.join(root, 'js/ed-org-capture.js'), 'utf8');
const fieldEdits = fs.readFileSync(path.join(root, 'js/ed-org-field-edits.js'), 'utf8');
const config = fs.readFileSync(path.join(root, 'docs_factory/config.php'), 'utf8');
const registryStart = config.indexOf('$educational_organizations = [');
const registryEnd = config.indexOf('$session_timeout', registryStart);
assert.ok(registryStart >= 0 && registryEnd > registryStart);
const php = process.env.PHP_BIN || '/Applications/MAMP/bin/php/php8.4.17/bin/php';
const settings = JSON.parse(execFileSync(php, ['-r',
    config.slice(registryStart, registryEnd)
    + 'echo json_encode(["educationalOrganizations" => $educational_organizations, "defaults" => ["edu_id" => $default_edu_id]]);'
], { encoding: 'utf8' }));

function setup(search = '', stored = {}, blockedStorage = false) {
    const storage = new Map(Object.entries(stored));
    const warnings = [];
    const window = {
        HOA_CONFIG: settings,
        location: { search },
        localStorage: {
            getItem(key) {
                if (blockedStorage) throw new Error('Storage disabled');
                return storage.get(key) ?? null;
            },
            setItem(key, value) {
                if (blockedStorage) throw new Error('Storage disabled');
                storage.set(key, value);
            },
            removeItem(key) {
                if (blockedStorage) throw new Error('Storage disabled');
                storage.delete(key);
            },
        },
    };
    const context = vm.createContext({
        window, URLSearchParams, console: { log() {}, warn: (...args) => warnings.push(args) },
    });
    vm.runInContext(fieldEdits, context);
    vm.runInContext(source, context);
    return { api: window.hoaEdOrgCapture, storage, warnings, context };
}

function values(fields) {
    return Object.fromEntries(Object.entries(fields).map(([key, field]) => [key, field.value]));
}

function expected(id) {
    return { edu_id: id, ...settings.educationalOrganizations[id] };
}

let count = 0;
function test(name, run) {
    run();
    count++;
    console.log('PASS ' + name);
}

test('registry has the configured names, abbreviations, and website logos', () => {
    assert.deepEqual({
        cai: settings.educationalOrganizations.cai,
        echo: settings.educationalOrganizations.echo,
    }, {
        cai: { edu_org: 'Community Associations Institute', edu_org_abbrev: 'CAI', edu_org_logo: 'logo-cai.png' },
        echo: { edu_org: 'Educational Community for HOA Homeowners', edu_org_abbrev: 'ECHO', edu_org_logo: 'logo-echo.png' },
    });
    for (const [id, entry] of Object.entries(settings.educationalOrganizations)) {
        if (id === 'null') continue;
        const image = fs.readFileSync(path.join(root, 'images', entry.edu_org_logo));
        assert.equal(image.subarray(1, 4).toString(), 'PNG');
    }
});

for (const id of ['cai', 'echo']) {
    test('URL ' + id + ' applies the complete registry entry and remembers only its identifier', () => {
        const { api, storage } = setup('?edu_id=' + id);
        const fields = {};
        api.applyToFields(fields);
        assert.deepEqual(values(fields), expected(id));
        assert.deepEqual([...storage.entries()], [['HOA_EDU_ID', id]]);
        assert.equal(api.getStored().id, id);
    });
}

test('explicit URL overrides saved profile organization as a unit', () => {
    const { api } = setup('?edu_id=echo');
    const fields = { assn_name: { value: 'Unchanged' } };
    api.applyToFields(fields, {
        edu_id: { value: 'cai' }, edu_org: { value: 'Old name' },
        edu_org_abbrev: { value: 'OLD' }, edu_org_logo: { value: 'old.png' },
    });
    assert.deepEqual(values(fields), { assn_name: 'Unchanged', ...expected('echo') });
});

test('identifier ignores case and surrounding spaces', () => {
    const { api } = setup('?edu_id=%20ECHO%20');
    const fields = {};
    api.applyToFields(fields);
    assert.deepEqual(values(fields), expected('echo'));
});

test('null clears branding across pages and new profiles until another organization is selected', () => {
    const first = setup('?edu_id=%20NULL%20', { HOA_EDU_ID: 'cai_bay' });
    assert.equal(first.storage.get('HOA_EDU_ID'), 'null');
    assert.equal(first.api.getStored().id, '');
    const fields = {};
    first.api.applyToFields(fields);
    assert.deepEqual(values(fields), {
        edu_id: '', edu_org: '', edu_org_abbrev: '', edu_org_logo: '',
    });

    const next = setup('', Object.fromEntries(first.storage));
    assert.equal(next.api.getStored().id, '');
    const nextFields = {};
    next.api.applyToFields(nextFields);
    assert.deepEqual(values(nextFields), values(fields));

    const unknown = setup('?edu_id=unknown', Object.fromEntries(first.storage));
    assert.equal(unknown.storage.get('HOA_EDU_ID'), 'null');
    const unknownFields = {};
    unknown.api.applyToFields(unknownFields);
    assert.deepEqual(values(unknownFields), values(fields));

    const selected = setup('?edu_id=echo', Object.fromEntries(first.storage));
    assert.equal(selected.storage.get('HOA_EDU_ID'), 'echo');
    assert.equal(selected.api.getStored().id, 'echo');
    const selectedFields = {};
    selected.api.applyToFields(selectedFields);
    assert.deepEqual(values(selectedFields), expected('echo'));
});

test('null preserves saved profile organization and custom fields', () => {
    for (const search of ['?edu_id=null', '']) {
        const { api } = setup(search, { HOA_EDU_ID: 'null' });
        const fields = {};
        api.applyToFields(fields, { edu_id: 'cai_bay', edu_org: 'Outdated' });
        assert.deepEqual(values(fields), expected('cai_bay'));
        api.applyToFields(fields, { edu_org: 'Local Education Group', edu_org_abbrev: 'LEG' });
        assert.deepEqual(values(fields), {
            edu_id: '', edu_org: 'Local Education Group', edu_org_abbrev: 'LEG', edu_org_logo: '',
        });
        api.applyToFields(fields, { edu_id: 'null', edu_org: 'Local Education Group' });
        assert.deepEqual(values(fields), {
            edu_id: 'null', edu_org: 'Local Education Group', edu_org_abbrev: '', edu_org_logo: '',
        });
    }
});

test('null works for the current page when browser storage is blocked', () => {
    const { api, warnings } = setup('?edu_id=null', {}, true);
    const fields = {};
    api.applyToFields(fields);
    assert.equal(api.getStored().id, '');
    assert.deepEqual(values(fields), {
        edu_id: '', edu_org: '', edu_org_abbrev: '', edu_org_logo: '',
    });
    assert.ok(warnings.length > 0);
});

test('no URL preserves a known profile instead of the remembered identifier', () => {
    const { api } = setup('', { HOA_EDU_ID: 'echo' });
    const fields = {};
    api.applyToFields(fields);
    api.applyToFields(fields, {
        edu_id: { value: 'cai' },
        edu_org: { value: 'Community Associations Institute' }, edu_org_abbrev: { value: 'CAI' },
        edu_org_logo: { value: 'logo-cai.png' },
    });
    assert.deepEqual(values(fields), expected('cai'));
});

test('custom profile is preserved without borrowing another organization logo', () => {
    const { api } = setup('', { HOA_EDU_ID: 'echo' });
    const fields = {};
    api.applyToFields(fields);
    api.applyToFields(fields, { edu_org: 'Local Education Group', edu_org_abbrev: 'LEG' });
    assert.deepEqual(values(fields), {
        edu_id: '', edu_org: 'Local Education Group', edu_org_abbrev: 'LEG', edu_org_logo: '',
    });
});

test('switching saved profiles fills from saved edu_id and clears unlinked profiles without defaults', () => {
    const { api } = setup('', { HOA_EDU_ID: 'echo' });
    const fields = {};
    api.applyToFields(fields, { edu_id: { value: 'cai' } });
    assert.deepEqual(values(fields), expected('cai'));
    api.applyToFields(fields, {});
    assert.deepEqual(values(fields), {
        edu_id: '', edu_org: '', edu_org_abbrev: '', edu_org_logo: '',
    });
});

test('new profile uses CAI when neither URL nor remembered identifier is present', () => {
    const fields = {};
    setup().api.applyToFields(fields);
    assert.deepEqual(values(fields), expected('cai'));
});

test('name and abbreviation URL parameters do not select organizations', () => {
    const { api } = setup('?edu_org=Other&edu_org_abbrev=OTHER');
    const fields = {};
    api.applyToFields(fields);
    assert.deepEqual(values(fields), expected('cai'));
});

test('unknown and prototype-property URL identifiers are reported and not used', () => {
    for (const id of ['missing', '__proto__', 'constructor', '']) {
        const { api, warnings, storage } = setup('?edu_id=' + id);
        const fields = {};
        api.applyToFields(fields);
        assert.deepEqual(values(fields), expected('cai'));
        assert.ok(warnings.length > 0);
        assert.equal(storage.has('HOA_EDU_ID'), false);
    }
});

test('stale remembered identifiers are reported and cannot supply arbitrary metadata', () => {
    const { api, warnings } = setup('', { HOA_EDU_ID: 'removed' });
    const fields = {};
    api.applyToFields(fields);
    assert.deepEqual(values(fields), expected('cai'));
    assert.ok(warnings.length > 0);
});

test('a saved valid edu_id refreshes blank or stale registry values on load', () => {
    const { api } = setup('', { HOA_EDU_ID: 'echo' });
    const fields = {};
    api.applyToFields(fields, {
        edu_id: { value: 'cai_bay' }, edu_org: { value: '' },
        edu_org_abbrev: { value: '' }, edu_org_logo: { value: 'images-md/logo-cai.png' },
    });
    assert.deepEqual(values(fields), expected('cai_bay'));
    setup('?edu_id=echo').api.applyToFields(fields, { edu_id: { value: 'cai' } });
    assert.deepEqual(values(fields), expected('echo'));
});

test('clearing or changing an org value unlinks edu_id and its logo, and the edit survives reload', () => {
    for (const [name, edit] of [['edu_org', ''], ['edu_org_abbrev', 'LEG']]) {
        const { api } = setup('?edu_id=cai_bay');
        const fields = {
            edu_org: { value: '', placeholder: 'Educational Organization' },
            edu_org_abbrev: { value: '', placeholder: 'Org. abbrev.' },
        };
        api.applyToFields(fields);
        fields[name].value = edit;
        assert.equal(api.handleFieldEdit(fields, name), true);
        const after = { ...expected('cai_bay'), edu_id: '', edu_org_logo: '', [name]: edit };
        assert.deepEqual(values(fields), after);
        const reloaded = {};
        setup('', { HOA_EDU_ID: 'cai_bay' }).api.applyToFields(reloaded, JSON.parse(JSON.stringify(fields)));
        assert.deepEqual(values(reloaded), after);
    }
});

test('edits matching the registry, unrelated fields, or unlinked profiles change nothing', () => {
    const { api } = setup('?edu_id=echo');
    const fields = { assn_name: { value: 'Redwood' } };
    api.applyToFields(fields);
    assert.equal(api.handleFieldEdit(fields, 'edu_org'), false);
    assert.equal(api.handleFieldEdit(fields, 'assn_name'), false);
    assert.deepEqual(values(fields), { assn_name: 'Redwood', ...expected('echo') });
    fields.edu_id.value = '';
    fields.edu_org.value = 'Other';
    assert.equal(api.handleFieldEdit(fields, 'edu_org'), false);
});

test('profile form change handler routes edits through the unlink helper', () => {
    const page = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
    const component = loadProfileInput(vm.createContext({window: {}}));
    assert.match(component.methods.reformatInput.toString(), /this\.\$root\.handleProfileFieldEdit\(this\.fldname\)/);
    assert.match(page, /hoaEdOrgCapture\?\.handleFieldEdit\(fields, fieldName\)/);
});

test('blocked browser storage reports the failure and still applies the current URL', () => {
    const { api, warnings } = setup('?edu_id=echo', {}, true);
    const fields = {};
    api.applyToFields(fields);
    assert.deepEqual(values(fields), expected('echo'));
    assert.ok(warnings.length > 0);
});

test('clearStored removes the identifier and permits the default again', () => {
    const { api, storage } = setup('?edu_id=echo');
    api.clearStored();
    assert.equal(storage.size, 0);
    const fields = {};
    api.applyToFields(fields);
    assert.deepEqual(values(fields), expected('cai'));
});

test('real profile assignment integrates registry fields on every profile load', () => {
    const page = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
    assert.ok(page.indexOf('window.HOA_CONFIG =') < page.indexOf("require __DIR__ . '/../docs_factory/educational_org_config.php'"));
    assert.match(page, /hoaEdOrgCapture\.applyToFields\(fields\);/);
    const start = page.indexOf('function assignFields(data)');
    const end = page.indexOf('//=============== Test Profile Management', start);
    const { context } = setup('?edu_id=echo');
    context.fields = { assn_name: { value: '' }, edu_org: { value: '' }, edu_org_abbrev: { value: '' } };
    vm.runInContext(page.slice(start, end), context);
    context.assignFields({ assn_name: { value: 'Redwood Acres' }, edu_org: { value: 'Old Group' } });
    assert.deepEqual(values(context.fields), { assn_name: 'Redwood Acres', ...expected('echo') });
    const serialized = JSON.parse(JSON.stringify(context.fields));
    const reload = setup('', { HOA_EDU_ID: 'cai' });
    const reloadedFields = {};
    reload.api.applyToFields(reloadedFields, serialized);
    assert.deepEqual(values(reloadedFields), expected('echo'));

    const blankReload = setup('', { HOA_EDU_ID: 'echo' });
    blankReload.context.fields = {};
    blankReload.api.applyToFields(blankReload.context.fields);
    vm.runInContext(page.slice(start, end), blankReload.context);
    blankReload.context.assignFields({
        edu_id: { value: 'cai' }, edu_org: { value: '' }, edu_org_abbrev: { value: '' },
    });
    assert.deepEqual(values(blankReload.context.fields), expected('cai'));
    blankReload.context.assignFields({
        edu_id: { value: '' }, edu_org: { value: '' }, edu_org_abbrev: { value: '' },
    });
    assert.deepEqual(values(blankReload.context.fields), {
        edu_id: '', edu_org: '', edu_org_abbrev: '', edu_org_logo: '',
    });
});

test('all active capture pages supply the shared registry before loading the helper', () => {
    const partial = fs.readFileSync(path.join(root, 'docs_factory/educational_org_config.php'), 'utf8');
    assert.ok(partial.indexOf('window.HOA_CONFIG.educationalOrganizations =') < partial.indexOf('<script src="/js/ed-org-capture.js?'));
    assert.ok(partial.indexOf('<script src="/js/ed-org-field-edits.js?') < partial.indexOf('<script src="/js/ed-org-capture.js?'));
    for (const file of ['index.php', 'pages/profiler_form.php']) {
        const page = fs.readFileSync(path.join(root, file), 'utf8');
        assert.match(page, /require __DIR__ .*educational_org_config\.php/);
        assert.doesNotMatch(page, /<script src="\/js\/ed-org-capture.js"/);
    }
    const rendered = execFileSync(php, ['-r',
        config.slice(registryStart, registryEnd)
        + 'include ' + JSON.stringify(path.join(root, 'docs_factory/educational_org_config.php')) + ';'
    ], { encoding: 'utf8' });
    const inline = rendered.slice(rendered.indexOf('<script>') + '<script>'.length, rendered.indexOf('</script>'));
    const context = vm.createContext({ window: {} });
    vm.runInContext(inline, context);
    assert.deepEqual(JSON.parse(JSON.stringify(context.window.HOA_CONFIG)), settings);
});

test('helper loaded without the registry skips capture quietly', () => {
    const window = { location: { search: '?edu_id=cai' } };
    const context = vm.createContext({ window, console });
    assert.doesNotThrow(() => vm.runInContext(source, context));
    assert.equal(window.hoaEdOrgCapture, undefined);
});

test('organization values reach the existing template evaluation data and Symfony engine', () => {
    const page = fs.readFileSync(path.join(root, 'pages/profiler_form.php'), 'utf8');
    const start = page.indexOf('function buildCurrentEvaluationData(templateData)');
    const end = page.indexOf('function expressionBatchKey(', start);
    for (const id of ['cai', 'echo']) {
        const { api, context } = setup('?edu_id=' + id);
        loadExpressionValues(context);
        const fields = {};
        api.applyToFields(fields);
        context.window.fields = fields;
        const helperStart = page.indexOf('function expressionFieldValue(');
        const helperEnd = page.indexOf('// Helper function to call Symfony processor', helperStart);
        vm.runInContext(page.slice(helperStart, helperEnd), context);
        vm.runInContext(page.slice(start, end), context);
        const data = context.buildCurrentEvaluationData({});
        assert.deepEqual(JSON.parse(JSON.stringify(data)), expected(id));
        const results = JSON.parse(execFileSync(php, ['-r',
            'require ' + JSON.stringify(path.join(root, 'vendor/autoload.php')) + ';'
            + '$variables = json_decode(stream_get_contents(STDIN), true);'
            + '$handler = new \\HOAKit\\TemplateExpressionHandler();'
            + '$results = []; foreach (array_keys($variables) as $name) {'
            + '$results[$name] = $handler->evaluate($name, $variables); }'
            + 'echo json_encode($results);'
        ], { input: JSON.stringify(data), encoding: 'utf8' }));
        for (const [key, value] of Object.entries(expected(id))) {
            assert.equal(results[key].success, true);
            assert.equal(results[key].result, value);
        }
    }
});

test('landing page welcome uses the selected logo at 250px and stays hidden without an identifier', () => {
    const landingPage = fs.readFileSync(path.join(root, 'index.php'), 'utf8');
    const marker = '<script id="edu-org-welcome-script">';
    const start = landingPage.indexOf(marker);
    assert.ok(start >= 0);
    const script = landingPage.slice(start + marker.length, landingPage.indexOf('</script>', start));
    assert.match(landingPage, /id="edu-org-welcome" hidden/);
    assert.match(landingPage, /id="edu-org-welcome-logo" width="250"/);
    assert.match(landingPage, /For members of/);
    assert.ok(landingPage.indexOf('id="edu-org-welcome"') < landingPage.indexOf('id="topOfPage"'));
    for (const [search, stored, blocked, expectedId] of [
        ['?edu_id=cai', {}, false, 'cai'],
        ['?edu_id=echo', {}, false, 'echo'],
        ['', { HOA_EDU_ID: 'echo' }, false, 'echo'],
        ['', {}, false, ''],
        ['?edu_id=unknown', {}, false, ''],
        ['?edu_id=echo', {}, true, 'echo'],
        ['?edu_id=null', { HOA_EDU_ID: 'cai' }, false, ''],
        ['', { HOA_EDU_ID: 'null' }, false, ''],
        ['?edu_id=null', {}, true, ''],
    ]) {
        const { context } = setup(search, stored, blocked);
        const elements = {
            'edu-org-welcome': { hidden: true },
            'edu-org-welcome-logo': { src: '', alt: '' },
        };
        context.document = { getElementById: id => elements[id] };
        vm.runInContext(script, context);
        assert.equal(elements['edu-org-welcome'].hidden, !expectedId);
        assert.equal(elements['edu-org-welcome-logo'].src,
            expectedId ? '/images/' + settings.educationalOrganizations[expectedId].edu_org_logo : '');
        assert.equal(elements['edu-org-welcome-logo'].alt,
            expectedId ? settings.educationalOrganizations[expectedId].edu_org : '');
    }
});

console.log(`${count} educational organization tests passed`);
