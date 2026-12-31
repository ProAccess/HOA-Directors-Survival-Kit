(function () {
    'use strict';

    const config = window.HOA_LOCAL_HOUSEKEEPING;
    if (!config) return;

    async function request(action, approved = false) {
        const response = await fetch('/docs_factory/utilities/local_housekeeping_actions.php', {
            method: 'POST',
            body: new URLSearchParams({ action, csrf: config.csrf, approved: approved ? '1' : '0' })
        });
        const result = await response.json();
        if (!response.ok || !result.success) {
            throw new Error(result.error || 'Local housekeeping request failed.');
        }
        return result;
    }

    async function waitForDialog() {
        while (document.getElementById('modal_dialog')) {
            await new Promise(resolve => setTimeout(resolve, 500));
        }
    }

    window.HOALocalHousekeeping = {
        async check() {
            if (window.HOA_WORKSPACE_BOOTSTRAP?.mode !== 'author') return;
            try {
                const status = await request('status');
                const failed = !status.running && status.lastExit !== null && status.lastExit !== 0;
                // A failed run with a healthy schedule retries itself at the next noon or login.
                if (failed && !status.needsRepair) {
                    console.warn('Local housekeeping: the last run failed; see ~/Library/Logs/HOAKit/housekeeping-error.log. It retries at noon and at the next login.');
                    return;
                }
                if (!status.needsRepair) return;
                await waitForDialog();
                if (window.HOA_WORKSPACE_BOOTSTRAP?.mode !== 'author') return;
                showDialog({
                    modal: true,
                    title: 'Restore local housekeeping?',
                    dialogMsg: (failed ? '<p>The previous housekeeping run failed. Check ~/Library/Logs/HOAKit/housekeeping-error.log before retrying.</p>' : '')
                        + '<p>The local cleanup schedule or protected storage needs attention. Install a daily noon schedule using the current paths on this Mac?</p><p>The first run will remove expired files under the existing retention rules. Lost retirement archives cannot be restored automatically. Production is unaffected.</p>',
                    buttons: [
                        { text: 'Not now', onClick: 'closeDialog(event)' },
                        { text: 'Install and verify', onClick: 'HOALocalHousekeeping.install(event)' }
                    ]
                });
            } catch (error) {
                console.error('Local housekeeping check failed:', error);
                await waitForDialog();
                if (window.HOA_WORKSPACE_BOOTSTRAP?.mode !== 'author') return;
                showAlert(error.message, 'Local housekeeping check failed', 'error');
            }
        },

        async install(event) {
            const button = event.currentTarget;
            button.disabled = true;
            button.textContent = 'Installing and verifying...';
            try {
                await request('install', true);
                const deadline = Date.now() + 120000;
                let status;
                do {
                    await new Promise(resolve => setTimeout(resolve, 1000));
                    status = await request('status');
                    if (!status.needsRepair && !status.running && status.lastExit !== null) break;
                } while (Date.now() < deadline);
                if (status.needsRepair || status.running || status.lastExit === null) {
                    throw new Error('The scheduler was installed, but its first run could not be verified within two minutes. Check the local housekeeping logs.');
                }
                if (status.lastExit !== 0) {
                    throw new Error('The scheduler was installed, but housekeeping failed. Check ~/Library/Logs/HOAKit/housekeeping-error.log, correct the problem, and retry.');
                }
                closeDialog(event);
                showAlert('Daily noon housekeeping is installed and its first run completed successfully. Your Mac must be logged in and the MAMP database available.', 'Local housekeeping ready');
            } catch (error) {
                console.error('Local housekeeping installation failed:', error);
                closeDialog(event);
                showAlert(error.message, 'Local housekeeping installation failed', 'error');
            }
        }
    };
}());
