// Invoke with two disposable Playwright Pages in the SAME signed-in browser context.
// Only uniquely named test files are written; both workspaces are cleaned in finally.
async function runWorkspaceBrowserTests(normal, author) {
    const checks = [];
    const check = (condition, label) => {
        if (!condition) throw new Error(label);
        checks.push(label);
    };
    const file = `_workspace_test_${Date.now()}_${Math.random().toString(36).slice(2)}.txt`;
    const cover = file.replace(/\.txt$/, '.svg');
    const createdFiles = new Set();
    const createdCovers = new Set();
    const api = (tab, action, content = '') => tab.evaluate(async ({action, file, content}) => {
        const body = new URLSearchParams({
            action, content, pathFile: file,
            assn_ID: isAuthorMode() ? HOA_CONFIG.session.authorId : fields.assn_ID.value
        });
        const response = await hoaFetch('/docs_factory/utilities/file_functions.php', {method: 'POST', body});
        const data = await response.json();
        if (!response.ok || data.error) throw new Error(data.error || `File request failed (${response.status})`);
        return data;
    }, {action, file, content});
    const coverApi = (tab, deleting = false) => tab.evaluate(async ({cover, deleting}) => {
        const body = deleting ? {
            template_name: cover, source: isAuthorMode() ? 'author' : 'user'
        } : {
            output_name: cover, save_mode: 'template',
            svg_content: '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="blue"/></svg>'
        };
        const response = await hoaFetch('/docs_factory/utilities/' + (deleting ? 'delete_cover_template.php' : 'save_cover_svg.php'), {
            method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)
        });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.error || 'Cover fixture request failed');
        return data;
    }, {cover, deleting});
    const state = tab => tab.evaluate(() => ({
        mode: isAuthorMode(), theme: document.body.className,
        path: HOAWorkspaceStorage.getItem('currentPathFile'),
        active: currentActiveActivity
    }));

    try {
        const base = await normal.evaluate(() => location.origin);
        await Promise.all([
            normal.goto(base + '/pages/profiler_form.php?hoa_mode=normal'),
            author.goto(base + '/pages/profiler_form.php?hoa_mode=author')
        ]);
        await normal.waitForFunction(() => typeof fields !== 'undefined' && fields.assn_ID?.value?.length >= 14);
        await author.waitForFunction(() => document.getElementById('authorModeToggle')?.checked === true);
        check(normal.context() === author.context(), 'Pages share one browser session');
        await normal.evaluate(() => HOAWorkspaceStorage.setItem('currentPathFile', 'normal-fixture.md'));
        await author.evaluate(() => HOAWorkspaceStorage.setItem('currentPathFile', 'author-fixture.md'));
        check((await state(normal)).path === 'normal-fixture.md' && (await state(author)).path === 'author-fixture.md',
            'Window-local current documents remain independent');
        // Do not leave fake document-restore selections in the disposable pages.
        await Promise.all([normal, author].map(tab => tab.evaluate(() => HOAWorkspaceStorage.removeItem('currentPathFile'))));

        await normal.locator('#progress_create_img').click();
        await normal.waitForFunction(() => currentActiveActivity === 'create');
        await author.locator('#progress_create_img').click();
        await author.waitForFunction(() => currentActiveActivity === 'edit');
        check((await state(normal)).active === 'create' && (await state(author)).active === 'edit',
            'Actual Create chevrons route independently to Create and Edit');
        await normal.locator('#progress_edit_img').click();
        await normal.waitForFunction(() => currentActiveActivity === 'edit');
        await author.locator('#progress_edit_img').click();
        await author.waitForFunction(() => currentActiveActivity === 'publish');
        check((await state(normal)).active === 'edit' && (await state(author)).active === 'publish',
            'Actual Edit chevrons route independently to Edit and Publish');

        for (const [tab, content] of [[normal, 'normal workspace'], [author, 'author workspace'], [normal, 'normal workspace updated']]) {
            await api(tab, 'saveAs', content);
            createdFiles.add(tab);
        }
        const [normalFile, authorFile] = await Promise.all([api(normal, 'openFile'), api(author, 'openFile')]);
        check(normalFile.content === 'normal workspace updated' && authorFile.content === 'author workspace',
            'Interleaved writes and parallel reads use different filesystem roots');
        for (const tab of [normal, author]) {
            const result = await coverApi(tab);
            createdCovers.add(tab);
            check(result.url.includes(tab === normal ? '/userfiles/' : '/authorfiles/'),
                `${tab === normal ? 'Normal' : 'Author'} cover-template save uses its own library`);
        }
        const rejects = await normal.evaluate(async () => {
            const endpoint = '/docs_factory/utilities/file_functions.php';
            const old = await fetch(endpoint, {method: 'POST', body: new URLSearchParams({action: 'getFileList'})});
            const conflict = await hoaFetch(endpoint, {method: 'POST', body: new URLSearchParams({action: 'getFileList', isAuthorMode: 'true'})});
            const wrongAccount = await fetch(endpoint, {method: 'POST', headers: {...hoaRequestHeaders(), 'x-hoa-account': 'other-account'}});
            return [old.status, conflict.status, wrongAccount.status];
        });
        check(rejects.every(status => status === 409), 'Stale pages, conflicting modes, and changed logins are rejected');
        const profileConfirmation = await normal.evaluate(async () => {
            const previousName = fields.assn_name.value;
            fields.assn_name.value = 'Unsaved workspace test name';
            await showModeConfirmationDialog(document.getElementById('authorModeToggle'), true, false);
            const message = document.getElementById('modal_dialog').textContent;
            cancelModeSwitch();
            const retained = fields.assn_name.value === 'Unsaved workspace test name' && !isAuthorMode();
            fields.assn_name.value = previousName;
            return {message, retained};
        });
        check(profileConfirmation.message.includes('Discard Profile Changes & Switch') && profileConfirmation.retained,
            'Unsaved profile changes require explicit discard; cancellation preserves edits and mode');
        // A real mode transition reloads only this tab; the other page stays in author mode.
        await normal.evaluate(() => { HOAWorkspace.switchMode(true).catch(error => console.error(error)); });
        await normal.waitForURL(/hoa_mode=author/);
        await normal.waitForFunction(() => HOAWorkspace.mode === 'author');
        check((await state(author)).mode === true, 'Switching the other window does not change author mode');
        await normal.evaluate(() => { HOAWorkspace.switchMode(false).catch(error => console.error(error)); });
        await normal.waitForURL(/hoa_mode=normal/);
        await normal.waitForFunction(() => HOAWorkspace.mode === 'normal');
        await normal.reload();
        await normal.waitForFunction(() => typeof HOAWorkspace !== 'undefined');
        check((await state(normal)).mode === false && (await state(author)).mode === true,
            'Mode survives switching and refresh without affecting the other window');
        return checks;
    } finally {
        const failures = [];
        for (const tab of createdCovers) {
            try { await coverApi(tab, true); } catch (error) { failures.push(error.message); }
        }
        for (const tab of createdFiles) {
            try { await api(tab, 'deleteFile'); } catch (error) { failures.push(error.message); }
        }
        if (failures.length) throw new Error('Workspace fixture cleanup failed: ' + failures.join('; '));
    }
}
