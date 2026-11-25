// Run in a hydrated application page with the current stylesheet.
async function runAlertDialogScrollTests() {
    let checks = 0;
    let alert = null;
    const parents = [...document.querySelectorAll('.modal.show')];
    const check = (condition, message) => {
        if (!condition) throw new Error(message);
        checks++;
    };
    const open = async message => {
        showAlert(message, 'Alert scroll regression test', 'warning');
        await new Promise(resolve => setTimeout(resolve, 50));
        const alerts = document.querySelectorAll('.modal[data-alert-dialog="true"]');
        alert = alerts[alerts.length - 1];
        check(!!alert && !parents.includes(alert), 'Expected a new alert layer.');
        return alert;
    };
    const close = async () => {
        alert.querySelector('.modal-footer button').click();
        await new Promise(resolve => setTimeout(resolve, 0));
        check(!alert.isConnected, 'OK must close the alert.');
        alert = null;
    };
    try {
        await open(Array.from({ length: 100 }, (_, i) => `<p>Warning ${i + 1}: review this Word field.</p>`).join(''));
        const dialog = alert.querySelector('.modal-dialog');
        const content = alert.querySelector('.modal-content');
        const body = alert.querySelector('.modal-body');
        const header = alert.querySelector('.modal-header');
        const footer = alert.querySelector('.modal-footer');
        const headerBefore = header.getBoundingClientRect();
        const footerBefore = footer.getBoundingClientRect();
        check(headerBefore.top >= 0 && footerBefore.bottom <= innerHeight,
            'Header and footer must fit within the viewport.');
        check(body.scrollHeight > body.clientHeight, 'Long warnings must scroll inside the message area.');
        for (const element of [alert, dialog, content]) {
            check(element.scrollHeight <= element.clientHeight + 1, 'An outer dialog container overflowed.');
        }
        for (const position of [body.scrollHeight, 0]) {
            body.scrollTop = position;
            await new Promise(resolve => requestAnimationFrame(resolve));
            check(Math.abs(header.getBoundingClientRect().top - headerBefore.top) < 1,
                'Scrolling warnings moved the header.');
            check(Math.abs(footer.getBoundingClientRect().top - footerBefore.top) < 1,
                'Scrolling warnings moved the OK footer.');
        }
        check(body.scrollTop === 0, 'Warnings must scroll back to the beginning.');
        await close();
        check(parents.every(parent => parent.isConnected), 'Closing an alert removed a parent dialog.');
        await open('Short warning.');
        check(alert.querySelector('.modal-content').getBoundingClientRect().height < innerHeight - 8,
            'A short alert should retain its natural height.');
        await close();
        return { passed: checks };
    } finally {
        if (alert?.isConnected) await close();
    }
}
