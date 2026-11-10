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
});
vm.runInContext(section(generate, '    function markdownBodyIsEmpty(', '    async function handoffCoverOnlyPublication('), context);
vm.runInContext(section(publish, '    async function resolvePublicationAiEnhancementAllowed(', '    async function openPublicationInfoModal('), context);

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
    await assert.rejects(context.resolvePublicationAiEnhancementAllowed({ allow_ai_enhancement: 'yes' }, 'Body.md'), /Allow AI Enhancement/);
    body = null;
    await assert.rejects(context.resolvePublicationAiEnhancementAllowed(settings, 'Cover.md'), /Cannot read publication/);

    const input = {};
    context.document = { getElementById: () => input };
    const initialization = section(publish, "        const allowAiEnhancement = document.getElementById('modal_allowAiEnhancement');", "        const customized = document.getElementById('modal_customized');");
    const save = section(publish, "            yamlData.allow_ai_enhancement = getCheckboxValue('modal_allowAiEnhancement');", '            const formatControls =');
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
    assert.ok(publish.indexOf('id="modal_allowAiEnhancement"') < publish.indexOf('id="modal_customized"'));
    assert.ok(publish.includes('For documents containing jurisdiction-, CC&amp;Rs- and/or Bylaws-sensitive material, check this box so it can be customized for compliance with such requirements.'));
    console.log('PASS AI enhancement explicit settings, legacy defaults, Properties initialization/save, placement, tooltip, and invalid input');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
