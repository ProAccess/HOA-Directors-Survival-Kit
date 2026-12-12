const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
const start = source.indexOf('    async function runPublicationSaveCheck(');
const end = source.indexOf('    // Saving can take a while', start);
assert.ok(start >= 0 && end > start);
let dialog;
let timer;
let cleared;
const context = vm.createContext({
    AbortController,
    window: {},
    escapeHtml: text => text.replace(/</g, '&lt;'),
    showDialog: options => { dialog = options; },
    setTimeout: (callback, delay) => { timer = callback; assert.equal(delay, 30000); return 42; },
    clearTimeout: id => { cleared = id; }
});
vm.runInContext(source.slice(start, end), context);

async function run() {
    let choice = context.requestPublicationCoverSaveChoice('<front.svg>');
    assert.match(dialog.dialogMsg, /&lt;front.svg>/);
    dialog.onClose();
    assert.equal(await choice, 'cancel', 'closing the nested dialog resolves even while the parent remains open');
    assert.equal(context.window._coverSaveChoice, undefined);
    for (const selected of ['cancel', 'new', 'overwrite']) {
        choice = context.requestPublicationCoverSaveChoice('front.svg');
        context.window._coverSaveChoice = selected;
        dialog.onClose();
        assert.equal(await choice, selected, 'explicit cover choice is preserved');
        assert.equal(context.window._coverSaveChoice, undefined);
    }

    let signal;
    let finish;
    const check = context.runPublicationSaveCheck('Checking publication downloads', current => {
        signal = current;
        return new Promise(resolve => { finish = resolve; });
    });
    timer();
    await assert.rejects(check, /Checking publication downloads timed out/);
    assert.equal(signal.aborted, true, 'timeout cancels the outstanding check');
    assert.equal(cleared, 42);
    finish('late');

    cleared = null;
    assert.equal(await context.runPublicationSaveCheck('Checking', () => Promise.resolve('ready')), 'ready');
    assert.equal(cleared, 42, 'successful checks clear their timeout');
    await assert.rejects(context.runPublicationSaveCheck('Checking', () => Promise.reject(new Error('Unavailable'))), /Unavailable/);

    const wrapperStart = source.indexOf('    async function savePublicationPropertiesModal()');
    const wrapperEnd = source.indexOf('    async function savePublicationPropertiesNow()', wrapperStart);
    assert.ok(wrapperStart >= 0 && wrapperEnd > wrapperStart);
    const nodes = [];
    let deliveryRefreshed = false;
    let listenerRemoved = false;
    const footer = { insertBefore: node => nodes.push(node) };
    const saveButton = { disabled: false, parentElement: footer };
    const cancelButton = { disabled: false };
    const propertyDialog = {
        querySelector: () => saveButton,
        querySelectorAll: () => [saveButton, cancelButton]
    };
    context.document = {
        getElementById: id => id === 'modal_dialog' ? propertyDialog :
            id === 'modal_availableDownloads' ? { onDeliveryChanged: () => { deliveryRefreshed = true; } } : null,
        createElement: () => ({
            style: {},
            setAttribute() {},
            remove() { this.removed = true; }
        }),
        addEventListener() {},
        removeEventListener() { listenerRemoved = true; }
    };
    context.savePublicationPropertiesNow = () =>
        context.runPublicationSaveCheck('Checking publication downloads', () => new Promise(() => {}));
    vm.runInContext(source.slice(wrapperStart, wrapperEnd).replace(/<\?php[\s\S]*?\?>/g, ''), context);
    const saving = context.savePublicationPropertiesModal();
    assert.equal(saveButton.disabled, true);
    assert.equal(cancelButton.disabled, true);
    timer();
    await assert.rejects(saving, /Checking publication downloads timed out/);
    assert.equal(saveButton.disabled, false);
    assert.equal(cancelButton.disabled, false);
    assert.ok(nodes.every(node => node.removed), 'timeout removes the status and spinner');
    assert.equal(context.savePublicationPropertiesModal.inFlight, false);
    assert.ok(listenerRemoved && deliveryRefreshed, 'timeout restores dialog interaction');
    console.log('PASS nested cover-dialog dismissal, explicit choices, and bounded save checks');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
