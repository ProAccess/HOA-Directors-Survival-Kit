// Use only in a disposable author page with an owned --browser-fixture publication.
async function runTemplateSettingsPersistenceTests(folder) {
    if (!/^TemplateSettingsTest_[a-f0-9]{12}$/.test(folder)) throw new Error('Use an owned settings fixture.');
    let checks = 0;
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    const wait = async predicate => {
        for (let i = 0; i < 200; i++) {
            if (predicate()) return;
            await new Promise(resolve => setTimeout(resolve, 50));
        }

        throw new Error('Timed out waiting for settings UI.');
    };
    const yamlPath = `${folder}/${folder}_YAML.yaml`;
    const call = async payload => {
        const data = new FormData();
        for (const [key, value] of Object.entries({assn_ID: fields.assn_ID.value, ...payload})) data.append(key, value);
        const base = String(HOA_CONFIG.url_base).replace(/\/+$/, '');
        const response = await hoaFetch(`${base}/docs_factory/utilities/file_functions.php`, {method: 'POST', body: data});
        return response.json();
    };
    const read = async () => {
        const result = await call({action: 'getYamlData', yamlFileRelativePath: yamlPath});
        check(result.success, result.message || 'Cannot read fixture YAML.');
        return jsyaml.load(result.data.trim().replace(/^---[ \t]*\r?\n/, '').replace(/\r?\n---[ \t]*$/, ''));
    };
    const alerts = [];
    const originalAlert = window.alert;
    window.alert = text => alerts.push(text);
    const originalFields = new Map();
    for (const [id, value] of Object.entries({
        budget_annual: 220000, num_homes: 150, dues_monthly: 680, pools: 1, hot_tubs: 1, tennis_courts: 2,
        pickle_ball_courts: 0, streets: 1, driveways: 4, parking_lots: 0, clubhouses: 1,
        elevators: 1, laundry_rooms: 1, assn_type: 'Condominium', month_fiscal_start: 'January',
        month_annual_meeting: 'June', num_homes_bldg: 8, clubhouse_ref: 'Clubhouse'
    })) {
        originalFields.set(id, fields[id]);
        fields[id] = {...fields[id], value: String(value)};
    }
    let table = document.getElementById('publish_publications_table');
    let ownedTable = false;
    if (!table) {
        table = document.createElement('table');
        table.id = 'publish_publications_table';
        document.body.appendChild(table);
        ownedTable = true;
    }
    let nestedTable = null;
    if (table.tagName !== 'TABLE') {
        nestedTable = document.createElement('table');
        table.appendChild(nestedTable);
    }
    const tableNode = nestedTable || table;
    const body = tableNode.tBodies[0] || tableNode.createTBody();
    const row = body.insertRow();
    row.dataset.pubName = folder;
    row.dataset.templateId = folder;
    row.dataset.selectedMdFile = `${folder}/Example.md`;
    row.dataset.selectedYamlFile = yamlPath;
    const openParent = async () => {
        if (!row.isConnected) document.getElementById('publish_publications_table').appendChild(tableNode);
        check(await openPublicationInfoModal(folder, 'Example.md') !== false, 'Cannot open fixture Properties.');
        await wait(() => document.getElementById('modal_templateSettingsPreview')?.querySelector('button'));
        document.getElementById('modal_coverEnabled').checked = false;
    };
    const child = () => document.querySelector('dialog.hoa-settings-preview');
    const openChild = async () => {
        document.getElementById('modal_templateSettingsPreview').querySelector('button').click();
        await wait(() => child()?.querySelector('p[role="status"]')?.textContent.includes('checks passed'));
    };
    const changeRoof = value => {
        const input = child().querySelector('input[aria-label="Roofs: Allocation weight"]');
        input.value = value;
        input.dispatchEvent(new Event('input'));
    };
    const apply = async () => {
        Array.from(child().querySelectorAll('button')).find(node => node.textContent === 'Apply to Publication Properties').click();
        await wait(() => !child());
    };
    try {
        await openParent();
        check(!document.getElementById('modal_authorOverridesSettings'), 'Legacy financial controls should not be present.');
        await openChild();
        changeRoof('0');
        await apply();
        check(!(await read()).template_settings, 'Child Apply wrote YAML before parent Save.');
        closeDialog();
        await openParent();
        await openChild();
        check(child().querySelector('input[aria-label="Roofs: Allocation weight"]').value === '14', 'Outer Cancel retained child edits.');
        changeRoof('0');
        await apply();
        await savePublicationPropertiesNow();
        check(alerts.length === 0, alerts.join('; '));
        const saved = await read();
        check(saved.template_settings?.values.roofs_allocation === 0, 'Parent Save lost zero.');
        check(saved.special_author_overrides.budget.operating_pct === 80 &&
            saved.special_author_overrides.enabled === false, 'Inactive legacy data was changed or activated.');
        check(await loadPublicationMetadata(folder, `${folder}/Example.md`), 'Runtime metadata/settings did not load.');
        check(fields.pub_setting_roofs_cost.value === 0, 'Generation did not receive saved settings.');
        check(fields.pub_setting_annual_transfer.value === 64900, 'Runtime changed the reserve transfer.');
        const base = String(HOA_CONFIG.url_base).replace(/\/+$/, '');
        const sources = await Promise.all(['calculated_values.md', 'reserve_example_values.md'].map(async file => {
            const response = await hoaFetch(`${base}/docs_factory/authorfiles/1/templates/Directors_Handbook/${file}`);
            if (!response.ok) throw new Error('Cannot read the financial calculation source.');
            return response.text();
        }));
        const source = sources[0].replace('{requireOnce("reserve_example_values.md")}', sources[1]);
        window._symphonyRuntimeVars = {};
        const rendered = await evalExpressions(null, 'Settings financial regression', source +
            '\nRESULT|{reserve_roofs_replacement_cost_example}|{stmt_reserve_transfer_annual_example}|{3 + 2}');
        check(rendered.trim().endsWith('RESULT|0|64900|5'),
            'Rendered financial expressions ignored saved settings or broke arithmetic.');
        fields.budget_annual.value = '330000';
        check(await loadPublicationMetadata(folder, `${folder}/Example.md`), 'Profile refresh failed.');
        check(fields.pub_setting_annual_transfer.value === 97350, 'Runtime froze profile-dependent calculations.');
        check(await loadPublicationMetadata(folder, `${folder}/Variant.md`), 'Variant-specific metadata did not load.');
        check(fields.pub_setting_roofs_cost.value > 100000, 'Saved values leaked between variants.');
        fields.budget_annual.value = '220000';
        await openParent();
        await openChild();
        check(child().querySelector('input[aria-label="Roofs: Allocation weight"]').value === '0', 'Saved settings did not survive reopening.');
        child().close();
        const concurrent = await read();
        concurrent.title = 'Changed by another window';
        const concurrentResult = await call({action: 'saveYamlString', yamlFileRelativePath: yamlPath,
            yamlContentString: jsyaml.dump(concurrent)});
        check(concurrentResult.success, concurrentResult.message);
        await savePublicationPropertiesNow();
        check(alerts.some(text => text.includes('another window')), 'Stale parent Save did not report a conflict.');
        check((await read()).title === 'Changed by another window', 'Stale dialog overwrote newer properties.');
        return {checks, savedRoofWeight: saved.template_settings.values.roofs_allocation};
    } finally {
        if (child()) child().close();
        closeDialog();
        row.remove();
        if (nestedTable) nestedTable.remove();
        if (ownedTable) table.remove();
        for (const [id, field] of originalFields) {
            if (field === undefined) delete fields[id];
            else fields[id] = field;
        }
        window.alert = originalAlert;
    }
}

async function runTemplateSettingsNormalModeTests(folder) {
    if (!/^TemplateSettingsTest_[a-f0-9]{12}$/.test(folder) || getCurrentModeForStorage() !== 'normal') {
        throw new Error('Use an owned normal-mode fixture.');
    }
    const base = String(HOA_CONFIG.url_base).replace(/\/+$/, '');
    const host = document.createElement('div');
    document.body.appendChild(host);
    const profile = {budget_annual: 220000, num_homes: 150, pools: 1, hot_tubs: 1, tennis_courts: 2,
        pickle_ball_courts: 0, streets: 1, driveways: 4, parking_lots: 0, clubhouses: 1,
        elevators: 1, laundry_rooms: 1, assn_type: 'Condominium'};
    const originals = new Map(Object.keys(profile).map(id => [id, fields[id]]));
    const yamlPath = `${folder}/${folder}_YAML.yaml`;
    const call = async payload => {
        const data = new FormData();
        for (const [key, value] of Object.entries({assn_ID: fields.assn_ID.value, ...payload})) data.append(key, value);
        const response = await hoaFetch(`${base}/docs_factory/utilities/file_functions.php`, {method: 'POST', body: data});
        return response.json();
    };
    const hash = async text => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',
        new TextEncoder().encode(text)))).map(value => value.toString(16).padStart(2, '0')).join('');
    try {
        for (const [id, value] of Object.entries(profile)) fields[id] = {...fields[id], value: String(value)};
        await HOATemplateSettingsPreview.initialize(host, folder);
        if (host.querySelector('button')) throw new Error('Normal users were offered settings editing.');
        if (!await loadPublicationMetadata(folder, `${folder}/Example.md`)) throw new Error('Normal settings resolution failed.');
        if (fields.pub_setting_roofs_cost.value !== 0 || fields.pub_setting_annual_transfer.value !== 64900) {
            throw new Error('Normal generation disagrees with author generation.');
        }
        const original = await call({action: 'getYamlData', yamlFileRelativePath: yamlPath});
        const data = jsyaml.load(original.data.trim().replace(/^---[ \t]*\r?\n/, '').replace(/\r?\n---[ \t]*$/, ''));
        data.template_settings.values.roofs_allocation = 14;
        const definition = await (await hoaFetch(`${base}/docs_factory/userfiles/${fields.assn_ID.value}/documents/${folder}/template-settings.json`)).text();
        const attempt = await call({action: 'saveYamlString', yamlFileRelativePath: yamlPath,
            yamlContentString: jsyaml.dump(data), templateSettingsProfile: JSON.stringify(profile),
            templateSettingsYamlRevision: await hash(original.data),
            templateSettingsDefinitionRevision: await hash(definition)});
        if (attempt.success || !attempt.message.includes('Only authors')) {
            throw new Error(`Normal editing was not explicitly rejected: ${attempt.message}`);
        }
        const after = await call({action: 'getYamlData', yamlFileRelativePath: yamlPath});
        if (after.data !== original.data) throw new Error('Rejected normal edit changed saved settings.');
        return {normalRuntimeMatches: true, editingHidden: true, serverEditRejected: true, sourceUnchanged: true};
    } finally {
        host.remove();
        for (const [id, field] of originals) {
            if (field === undefined) delete fields[id];
            else fields[id] = field;
        }
    }
}
