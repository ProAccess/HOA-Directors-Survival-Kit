const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const publish = fs.readFileSync(path.join(root, 'pages/publish.php'), 'utf8');
const generate = fs.readFileSync(path.join(root, 'pages/generate.php'), 'utf8');
function section(source, start, end) {
    const from = source.indexOf(start);
    const to = source.indexOf(end, from);
    assert.ok(from >= 0 && to > from, start);
    return source.slice(from, to);
}
let body = '';
let reads = 0;
const context = vm.createContext({
    loadTemplateContent: async () => { reads++; return body; },
    getCurrentModeForStorage: () => 'author',
    normalizeValidationPath: value => value.replace(/^templates\//, ''),
    HOAWorkspaceStorage: { getItem: () => null },
});
vm.runInContext(section(generate, '    function markdownBodyIsEmpty(', '    async function handoffCoverOnlyPublication('), context);
vm.runInContext(section(publish, '    async function resolvePublicationAiEnhancementAllowed(', '    async function openPublicationInfoModal('), context);
vm.runInContext(section(publish, '    function getLegalOptimizationStorageKey(', '    function applyPublicationAvailableFormats('), context);
vm.runInContext(section(publish, '    function applyPublicationAvailableFormats(', '    async function requestFixedPublicationReadiness('), context);

async function run() {
    const settings = { cover_enabled: true, cover_template: 'cover/front.svg' };
    for (const allow of [true, false]) {
        assert.equal(await context.resolvePublicationAiEnhancementAllowed({ ...settings, allow_ai_enhancement: allow }, 'Cover.md'), allow);
    }
    assert.equal(reads, 0, 'explicit settings do not need a content read');
    for (const empty of ['', ' \r\n', '---\ntitle: Cover\n---\n']) {
        body = empty;
        assert.equal(await context.resolvePublicationAiEnhancementAllowed(settings, 'Cover.md'), false);
    }
    body = 'Body requiring jurisdiction-specific customization';
    assert.equal(await context.resolvePublicationAiEnhancementAllowed(settings, 'Body.md'), true);
    assert.equal(await context.resolvePublicationAiEnhancementAllowed({}, 'Body.md'), true);
    assert.equal(await context.resolvePublicationAiEnhancementAllowed({ ...settings, cover_enabled: false }, 'Body.md'), true);
    await assert.rejects(context.resolvePublicationAiEnhancementAllowed({ allow_ai_enhancement: 'yes' }, 'Body.md'), /AI Enhancement must be checked or unchecked/);
    body = null;
    await assert.rejects(context.resolvePublicationAiEnhancementAllowed(settings, 'Cover.md'), /Cannot read publication/);

    const optimization = {
        checked: true,
        disabled: false,
        closest: () => ({ classList: { toggle: (name, hidden) => { optimization.hidden = hidden; } } })
    };
    const integration = {
        checked: true,
        disabled: false,
        closest: () => ({ classList: { toggle: (name, hidden) => { integration.hidden = hidden; } } })
    };
    const row = {
        dataset: { pubName: 'Guide', selectedMdFile: 'Guide/Main.md' },
        querySelector: selector => selector === '.legal-optimization-checkbox' ? optimization :
            selector === '.governing-integration-checkbox' ? integration : null,
        querySelectorAll: () => []
    };
    for (const [yaml, disabled] of [
        [{ allow_ai_enhancement: false }, true],
        [{ allow_ai_enhancement: true }, false],
        [{ customized: false, allow_ai_enhancement: true }, true],
        [{ customized: true, customize: false, allow_ai_enhancement: true }, true],
        [{ customized: true, allow_ai_enhancement: true }, false]
    ]) {
        context.applyPublicationAvailableFormats(row, yaml);
        assert.equal(optimization.disabled, disabled);
        assert.equal(optimization.hidden, disabled, 'Publish hides disallowed optimization after save or variant load');
        assert.equal(integration.disabled, disabled);
        assert.equal(integration.hidden, disabled);
        if (disabled) assert.equal(optimization.checked, false);
    }
    const preferences = new Map();
    context.HOAWorkspaceStorage = {
        getItem: key => preferences.get(key) ?? null,
        setItem: (key, value) => preferences.set(key, value)
    };
    let change;
    const table = { dataset: {}, addEventListener: (type, listener) => { change = listener; } };
    context.document = { getElementById: () => table };
    context.showAlert = (title, message) => { throw new Error(message); };
    vm.runInContext(section(publish, '    function bindPublicationVariantSelectionHandlers(', '    async function '), context);
    context.bindPublicationVariantSelectionHandlers();
    context.applyPublicationAvailableFormats(row, { allow_ai_enhancement: true });
    assert.equal(optimization.checked, true, 'a new variant keeps the existing checked default');
    assert.equal(integration.checked, false, 'governing integration starts unchecked');
    const integrationEvent = { target: { closest: selector => selector === '.governing-integration-checkbox' ? {
        checked: integration.checked, disabled: integration.disabled, closest: () => row
    } : null } };
    integration.checked = true;
    await change(integrationEvent);
    integration.checked = false;
    context.restoreGoverningIntegrationPreference(row);
    assert.equal(integration.checked, true, 'governing choice survives a rebuilt checkbox');
    const event = { target: { closest: selector => selector === '.legal-optimization-checkbox' ? {
        checked: optimization.checked, disabled: false, closest: () => row
    } : null } };
    optimization.checked = false;
    event.target.closest = selector => selector === '.legal-optimization-checkbox' ? {
        checked: optimization.checked, disabled: optimization.disabled, closest: () => row
    } : null;
    await change(event);
    optimization.checked = true;
    context.restoreLegalOptimizationPreference(row);
    assert.equal(optimization.checked, false, 'an unchecked preference survives a rebuilt checkbox');
    row.dataset.selectedMdFile = 'Guide/Other.md';
    context.applyPublicationAvailableFormats(row, { allow_ai_enhancement: true });
    assert.equal(optimization.checked, true, 'another variant has an independent default');
    assert.equal(integration.checked, false, 'another variant starts with governing integration off');
    await change(event);
    context.applyPublicationAvailableFormats(row, { allow_ai_enhancement: false });
    assert.equal(optimization.checked, false);
    context.applyPublicationAvailableFormats(row, { allow_ai_enhancement: true });
    assert.equal(optimization.checked, true, 'disallowing optimization does not erase its saved true preference');
    row.dataset.selectedMdFile = 'Guide/Main.md';
    context.applyPublicationAvailableFormats(row, { allow_ai_enhancement: true });
    assert.equal(optimization.checked, false, 'switching back restores the first variant');
    assert.equal(integration.checked, true, 'the governing choice is independent of state optimization');
    context.applyPublicationAvailableFormats(row, { allow_ai_enhancement: false });
    assert.equal(integration.checked, false, 'disallowed AI cannot use governing integration');
    context.applyPublicationAvailableFormats(row, { allow_ai_enhancement: true });
    assert.equal(integration.checked, true, 'temporarily disallowing AI preserves the governing preference');
    context.getCurrentModeForStorage = () => 'normal';
    context.restoreLegalOptimizationPreference(row);
    assert.equal(optimization.checked, true, 'operating modes do not share preferences');
    context.getCurrentModeForStorage = () => 'author';
    preferences.set(context.getLegalOptimizationStorageKey(row), 'invalid');
    assert.throws(() => context.restoreLegalOptimizationPreference(row), /invalid/);
    preferences.delete(context.getLegalOptimizationStorageKey(row));
    preferences.set(context.getGoverningIntegrationStorageKey(row), 'invalid');
    assert.throws(() => context.restoreGoverningIntegrationPreference(row), /invalid/);
    preferences.delete(context.getGoverningIntegrationStorageKey(row));
    const testPublishChoice = section(publish, '        const legalOptimizationEnabled =', "        console.log('🔧 Test Publish checkbox state:");
    const generationChoice = section(publish, '                const legalOptimizationEnabledForGeneration =', "                console.log('🔧 Legal optimization handoff:");
    const conversionChoice = section(publish, '            const legalOptEnabled =', "            convertFormData.append('legal_optimization'");
    context.document = { getElementById: () => null };
    context.templateId = 'Guide';
    context.templateIdForLegal = 'Guide';
    for (const disabled of [true, false]) {
        optimization.disabled = disabled;
        optimization.checked = true;
        Object.assign(context, {
            legalOptimizationCheckbox: optimization, legalOptimizationEnabledOverride: true,
            legalOptCheckboxForGeneration: optimization, aiOptimizationEnabled: true,
            legalOptCheckbox: optimization, fixedPublication: false, isAuthorMode: true, allowAiEnhancement: true
        });
        for (const [choice, result] of [
            [testPublishChoice, 'legalOptimizationEnabled'],
            [generationChoice, 'legalOptimizationEnabledForGeneration'],
            [conversionChoice, 'legalOptEnabled']
        ]) {
            assert.equal(vm.runInContext(`(() => { ${choice}; return ${result}; })()`, context), !disabled,
                `${result} cannot override a disallowed AI setting`);
        }
        context.allowAiEnhancement = false;
        context.legalOptCheckbox.disabled = false;
        assert.equal(vm.runInContext(`(() => { ${conversionChoice}; return legalOptEnabled; })()`, context), false,
            'conversion cannot enable AI when YAML disallows it even without a checkbox');
    }
    assert.ok(publish.includes('yamlData.allow_ai_enhancement = await resolvePublicationAiEnhancementAllowed(yamlData, selectedPath)'),
        'Publish resolves legacy cover-only defaults when loading a row');
    assert.match(publish, /#publish_publications_table \.publication-fixed-optimization\s*\{\s*display:\s*none !important;/,
        'publication visibility overrides the author-mode visibility rule');

    const input = {};
    context.document = { getElementById: () => input };
    const initialization = section(publish, "        const allowAiEnhancement = document.getElementById('modal_allowAiEnhancement');", "        const prePublished = document.getElementById('modal_prePublished');");
    const save = "yamlData.allow_ai_enhancement = getCheckboxValue('modal_allowAiEnhancement');";
    assert.ok(publish.includes(save));
    for (const allowed of [true, false]) {
        context.yamlData = { allow_ai_enhancement: allowed };
        vm.runInContext(`{${initialization}}`, context);
        assert.equal(input.checked, allowed, 'Properties reflects the resolved saved setting');
        context.getCheckboxValue = id => {
            assert.equal(id, 'modal_allowAiEnhancement');
            return input.checked;
        };
        context.yamlData = {};
        vm.runInContext(save, context);
        assert.equal(context.yamlData.allow_ai_enhancement, allowed, 'save persists both checked and unchecked');
    }
    assert.ok(publish.indexOf('id="modal_customize"') < publish.indexOf('id="modal_allowAiEnhancement"'));
    assert.ok(publish.includes('Allow AI enhancement for legal topics. New documents then begin with a page asking for attorney review. If unsure, leave checked.'));
    console.log('PASS AI enhancement settings, legacy defaults, Properties save, Publish visibility, optimization guards, and invalid input');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
