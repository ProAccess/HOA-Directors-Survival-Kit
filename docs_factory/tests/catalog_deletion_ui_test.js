const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');

const source = fs.readFileSync(require('node:path').join(__dirname, '../../pages/admin.php'), 'utf8');
const script = source.slice(source.indexOf('<!-- Template Catalog actions'))
    .match(/<script>([\s\S]*?)<\/script>/)[1].replace(/<\?php[\s\S]*?\?>/g, '"test-csrf"');

class Element {
    constructor() {
        this.listeners = {};
        this.children = [];
        this.disabled = false;
        this.textContent = '';
    }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    appendChild(child) { this.children.push(child); }
    prepend(child) { this.children.unshift(child); }
    replaceChildren() { this.children = []; }
    setAttribute() {}
    focus() { this.focused = true; }
    remove() { this.removed = true; }
}

const elements = new Map();
const get = (id) => {
    if (!elements.has(id)) elements.set(id, new Element());
    return elements.get(id);
};
const entryInput = new Element();
entryInput.value = 'unpublish';
entryInput.checked = true;
const packageInput = get('catalogDeletePackage');
packageInput.value = 'delete';
const rows = new Map([11, 12, 21].map((id) => [id, new Element()]));
rows.get(11).dataset = {pubId: '11'};
const deleteButton = new Element();
deleteButton.closest = () => rows.get(11);
const modalEvents = {};
let visible = false;
let click;
let pending;
let reloads = 0;
let confirmAction = true;
const requests = [];
const replies = [];
const modal = {
    on(name, handler) { modalEvents[name] = handler; },
    modal(action) {
        if (action === 'hide') {
            const event = {preventDefault() { this.prevented = true; }};
            modalEvents['hide.bs.modal'](event);
            if (event.prevented) return;
        }
        visible = action === 'show';
        if (visible) modalEvents['shown.bs.modal']();
    }
};
vm.runInNewContext(script, {
    window: {location: {reload() { reloads++; }}, confirm: () => confirmAction},
    document: {
        getElementById: get,
        querySelectorAll: () => [entryInput, packageInput],
        querySelector(selector) {
            if (selector.includes('data-pub-id')) {
                return rows.get(Number(selector.match(/"(\d+)"/)[1]));
            }
            return selector.includes(':checked') ? (packageInput.checked ? packageInput : entryInput) : entryInput;
        },
        createElement: () => new Element(),
        createTextNode: (text) => ({textContent: text}),
        addEventListener(name, handler) { if (name === 'click') click = handler; }
    },
    $: () => modal,
    URLSearchParams,
    fetch: async (url, options) => {
        requests.push(Object.fromEntries(new URLSearchParams(options.body)));
        const reply = replies.shift();
        assert.ok(reply, 'unexpected network request');
        if (reply.wait) await new Promise((resolve) => { pending = resolve; });
        return {ok: reply.success, json: async () => reply};
    }
});
const flush = () => new Promise(setImmediate);
const preview = {
    success: true, title: '<script>not HTML</script>', folder: 'authors/1/templates/Shared',
    entries: [{id: 11, title: 'Guide', file: 'Guide.md'}, {id: 12, title: 'Companion', file: 'Art.md'}],
    package_allowed: true, confirmation: 'fingerprint'
};
const open = async (reply = preview) => {
    replies.push(reply);
    click({target: {closest: (selector) => selector === '.catalog-action-delete' ? deleteButton : null}});
    await flush();
};

(async () => {
    await open();
    assert.equal(visible, true);
    assert.equal(get('catalogDeleteCancel').focused, true);
    assert.equal(get('catalogDeleteName').textContent, preview.title);
    assert.equal(get('catalogDeleteEntries').children.length, 2);
    assert.equal(requests[0].csrf, 'test-csrf');
    assert.equal(get('catalogDeleteConfirm').textContent, 'Unpublish package');
    modal.modal('hide');
    assert.equal(requests.length, 1, 'cancel must not send deletion');
    console.log('PASS preview lists all shared entries safely, defaults to unpublish and Cancel');

    await open();
    packageInput.checked = true;
    packageInput.listeners.change();
    assert.match(get('catalogDeleteWarning').textContent, /60-day download and 62-day cleanup/);
    assert.match(get('catalogDeleteWarning').textContent, /Edits and resubmission freeze/);
    replies.push({success: true, message: 'Scheduled', wait: true});
    const request = get('catalogDeleteConfirm').listeners.click.call(get('catalogDeleteConfirm'));
    await flush();
    assert.equal(get('catalogDeleteConfirm').disabled, true);
    assert.equal(packageInput.disabled, true);
    assert.equal(entryInput.disabled, true);
    assert.equal(get('catalogDeleteCancel').disabled, true);
    modal.modal('hide');
    assert.equal(visible, true, 'cannot close while deleting');
    const beforeDoubleClick = requests.length;
    await get('catalogDeleteConfirm').listeners.click.call(get('catalogDeleteConfirm'));
    assert.equal(requests.length, beforeDoubleClick, 'double-click must not delete twice');
    pending();
    await request;
    assert.equal(requests.at(-1).scope, 'delete');
    assert.equal(requests.at(-1).action, 'retire_catalog_package');
    assert.equal(requests.at(-1).confirmation, 'fingerprint');
    assert.equal(reloads, 1, 'reload shows durable status and deadlines');
    assert.equal(visible, false);
    assert.equal(packageInput.disabled, false);
    assert.equal(entryInput.disabled, false);
    assert.equal(get('catalogDeleteCancel').disabled, false);
    console.log('PASS schedule warning, in-flight protection, confirmed scope and durable dashboard refresh');

    packageInput.checked = false;
    await open({...preview, package_allowed: false});
    assert.equal(packageInput.disabled, true);
    assert.equal(entryInput.disabled, true);
    assert.equal(get('catalogDeleteConfirm').disabled, true, 'unsafe identity disables both package actions');
    await open(preview);
    replies.push({success: false, message: 'Catalog changed'});
    await get('catalogDeleteConfirm').listeners.click.call(get('catalogDeleteConfirm'));
    assert.equal(visible, true);
    assert.equal(get('catalogDeleteError').textContent, 'Catalog changed');
    assert.equal(get('catalogDeleteConfirm').disabled, false);
    console.log('PASS unsafe package option disabled and server errors keep dialog open');
    const retirementBtn = new Element();
    retirementBtn.dataset = {action: 'cancel_retirement', id: '42'};
    confirmAction = false;
    const before = requests.length;
    click({target: {closest: (selector) => selector === '.catalog-retirement-action' ? retirementBtn : null}});
    assert.equal(requests.length, before, 'canceling confirmation makes no request');
    confirmAction = true;
    replies.push({success: true});
    click({target: {closest: (selector) => selector === '.catalog-retirement-action' ? retirementBtn : null}});
    await flush();
    assert.equal(requests.at(-1).action, 'cancel_retirement');
    assert.equal(requests.at(-1).retirement_id, '42');
    assert.equal(requests.at(-1).csrf, 'test-csrf');
    retirementBtn.dataset.action = 'retry_retirement';
    replies.push({success: false, message: 'Notification failed'});
    click({target: {closest: (selector) => selector === '.catalog-retirement-action' ? retirementBtn : null}});
    await flush();
    assert.equal(retirementBtn.disabled, false);
    assert.equal(get('catalogActionAlerts').children[0].children[0].textContent, 'Notification failed');
    console.log('PASS cancellation confirmation and retry errors use CSRF and visible feedback');
})().catch((error) => {
    console.error(error);
    process.exitCode = 1;
});
