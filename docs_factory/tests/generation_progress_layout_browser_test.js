// Run on a disposable page on the application host; no documents are created.
async function runGenerationProgressLayoutTests() {
    const response = await fetch('/pages/profiler_form.php?hoa_mode=normal');
    if (!response.ok) throw new Error('Cannot load the generation stylesheet.');
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const style = Array.from(page.querySelectorAll('style')).find(element =>
        element.textContent.includes('body.normal-mode #pubGenErrMsgTop > img:first-child')
    );
    if (!style) throw new Error('Generation stylesheet not found.');

    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;left:0;top:0;width:650px;height:300px;z-index:-1';
    document.body.appendChild(frame);
    try {
        const doc = frame.contentDocument;
        doc.head.appendChild(style.cloneNode(true));
        doc.body.className = 'normal-mode';
        doc.body.innerHTML = '<p id="pubGenErrMsgTop" style="text-align:right;width:600px"></p>' +
            '<p id="pubGenErrMsg" style="text-align:right;width:600px"></p>';

        for (const id of ['pubGenErrMsgTop', 'pubGenErrMsg']) {
            const status = doc.getElementById(id);
            const positions = [];
            for (const message of ['Processing...', 'Assembling components and evaluating expressions...',
                'Preparing a substantially longer document generation status message for this profile']) {
                status.innerHTML = '<img src="/docs_factory/images/processing.gif" width="24" height="24" ' +
                    'style="margin-right:8px;vertical-align:middle"><span>' + message + '</span>';
                const image = status.querySelector('img').getBoundingClientRect();
                const box = status.getBoundingClientRect();
                if (Math.abs(image.right - box.right) > 1) throw new Error(`${id}: spinner is not at the right edge.`);
                positions.push(image.right);
            }
            if (Math.max(...positions) - Math.min(...positions) > 1) throw new Error(`${id}: spinner moved.`);
            status.innerHTML += '<button>Skip AI extraction</button>';
            const button = status.querySelector('button').getBoundingClientRect();
            const image = status.querySelector('img').getBoundingClientRect();
            if (button.right > image.left && button.left < image.right &&
                button.bottom > image.top && button.top < image.bottom) {
                throw new Error(`${id}: button overlaps spinner.`);
            }
        }

        doc.body.className = 'author-mode';
        const status = doc.getElementById('pubGenErrMsgTop');
        status.innerHTML = '<img src="/docs_factory/images/processing.gif" width="24" height="24" ' +
            'style="margin-right:8px;vertical-align:middle"><span>Author progress</span>';
        if (status.querySelector('img').getBoundingClientRect().right >=
            status.querySelector('span').getBoundingClientRect().left) {
            throw new Error('Author-mode spinner order changed.');
        }
        return 'PASS stationary normal-mode spinners and unchanged author-mode order';
    } finally {
        frame.remove();
    }
}
