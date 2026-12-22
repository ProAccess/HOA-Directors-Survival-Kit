const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const elements = new Map();
class Element {
    constructor(id = '') {
        this.id = id;
        this.hidden = false;
        this.disabled = false;
        this.children = [];
        this.listeners = {};
        this.dataset = {};
        this.textContent = '';
        if (id) elements.set(id, this);
    }
    addEventListener(name, callback) { this.listeners[name] = callback; }
    appendChild(child) { this.children.push(child); if (child.id) elements.set(child.id, child); }
    replaceChildren() { this.children = []; }
    querySelectorAll() { return this.children.filter((child) => child.dataset.authorAction); }
    set innerHTML(html) {
        for (const id of ['authorWithdrawalMessage', 'authorWithdrawalEntries', 'authorWithdrawalChoice']) new Element(id);
        for (const action of ['return', 'update', 'withdraw', 'restore', 'remove']) {
            const button = new Element();
            button.dataset.authorAction = action;
            this.children.push(button);
        }
        assert.doesNotMatch(html, /← Return to Publish/, 'return link is shared outside the centered panels');
        assert.match(html, /Documents users have already created are not changed/);
        assert.match(html, />Temporarily hide in catalog<\/button>/);
        assert.match(html, />Show in catalog<\/button>/);
        const tips = {
            update: 'Replace the published version with a new version.',
            withdraw: 'Temporarily hide in catalog so it cannot be selected by users.',
            restore: 'Unhide the selected entry in the catalog, making it selectable again by users. (Any administrator restrictions still apply.)',
            remove: 'Remove the published catalog entry(s) listed above and their related files. Your original development template files remain untouched and safe.'
        };
        for (const [action, tip] of Object.entries(tips)) {
            assert.ok(html.includes('data-author-action="' + action + '" title="' + tip + '"'),
                action + ' tooltip uses plain author-facing wording');
        }
        assert.match(html, />Unpublish\/remove publication and related files<\/button>/);
        assert.doesNotMatch(html, /distributed package|author-withdrawn|workflow/);
        assert.equal((html.match(/class="col-12 col-md-6 col-xl-3 d-flex flex-column mb-4"/g) || []).length, 4,
            'each action uses responsive Bootstrap columns');
        assert.equal((html.match(/class="dialog-button author-catalog-action"/g) || []).length, 4,
            'all action buttons use consistent wrapping and sizing');
        assert.match(html, /class="row align-items-end"/, 'complete action assemblies align along the bottom of each responsive row');
        assert.match(html, /margin-top: 15px;">Related catalog entries/, 'related entries heading has 15px top spacing');
        for (const description of ['Update', 'Hide', 'Show', 'Remove']) {
            const id = 'author' + description + 'Description';
            assert.match(html, new RegExp('<small id="' + id + '"[^>]*>[^<]+</small>\\s*<button[^>]*aria-describedby="' + id + '"'),
                description + ' has small descriptive text immediately above its button');
        }
        assert.doesNotMatch(html, /<p>You can publish a new version/);
    }
}
const activity = new Element('page_package-publish');
const packaging = new Element();
const unpublish = new Element();
const label = new Element();
const row = new Element();
row.dataset.pubName = 'Shared';
row.root = 'companion.md';
row.querySelector = (selector) => ({
    '.author-unpublish': unpublish,
    '.author-catalog-status': label,
    '.publish-format-select': {value: 'pdf'}
})[selector];
const focused = {focus(options) { this.restored = options.preventScroll; }};
let catalog = [
    {pub_id: 1, pub_author_ID: 7, pub_template_folder: 'Shared', pub_filename: 'main.md', pub_title: '<img src=x>', pub_enable: 1, pub_author_withdrawn: 0, catalog_status: {reason: 'Listed in Create Documents.'}},
    {pub_id: 2, pub_author_ID: 7, pub_template_folder: 'Shared', pub_filename: 'companion.md', pub_title: 'Companion', pub_enable: 0, pub_author_withdrawn: 0, catalog_status: {reason: 'Hidden by an administrator.'}}
];
let frozen = false;
let fail = false;
let confirm = true;
let version = 1;
const requests = [];
const confirmations = [];
const selections = [];
const transitions = [];
const updates = [];
const scrolls = [];
const docListeners = {};
const context = {
    window: {
        HOA_AUTHOR_CATALOG_CSRF: 'fixture-csrf', scrollY: 417,
        confirm(text) { confirmations.push(text); return confirm; },
        scrollTo(x, y) { scrolls.push([x, y]); }
    },
    document: {
        activeElement: focused,
        getElementById: (id) => elements.get(id),
        querySelectorAll: () => [row],
        querySelector: () => packaging,
        createElement: () => new Element(),
        addEventListener(name, callback) { docListeners[name] = callback; }
    },
    URLSearchParams,
    requestAnimationFrame: (callback) => callback(),
    getSelectedRootMdFileForTemplate: () => row.root,
    savePublicationSelection: (...args) => selections.push(args),
    activateCollapsible: async (name) => { transitions.push(name); },
    packageAndPublishTemplate: async (...args) => {
        updates.push(args);
        context.window.HOAAuthorPublication.remember(...args);
        context.window.HOAAuthorPublication.showPackaging();
        await context.activateCollapsible('package-publish');
    },
    fetch: async (url, options) => {
        assert.equal(url, '/docs_factory/utilities/publish_to_catalog.php');
        assert.equal(options.method, 'POST');
        const parameters = Object.fromEntries(options.body);
        assert.equal(parameters.csrf, 'fixture-csrf');
        assert.equal(parameters.authorId, undefined);
        requests.push(parameters);
        let response;
        if (fail && ['withdraw', 'restore', 'remove'].includes(parameters.action)) {
            return {ok: false, json: async () => ({success: false, error: 'Removal failed; package remains frozen.'})};
        }
        if (parameters.action === 'authorStatus') {
            response = {entries: catalog};
        } else if (parameters.action === 'authorPreview') {
            response = {entries: catalog, frozen, confirmation: 'preview-' + version};
        } else {
            assert.equal(parameters.pub_id, '2', 'chosen manifest entry, not primary');
            assert.equal(parameters.templateName, 'Shared');
            assert.equal(parameters.confirmation, 'preview-' + version);
            if (parameters.action === 'remove') catalog = [];
            else catalog[1].pub_author_withdrawn = parameters.action === 'withdraw' ? 1 : 0;
            version++;
            response = {message: 'Success; administrator visibility still applies.'};
        }
        return {ok: true, json: async () => JSON.parse(JSON.stringify({success: true, ...response}))};
    }
};
context.hoaFetch = context.fetch;
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../js/author-publication.js'), 'utf8'), context);
const api = context.window.HOAAuthorPublication;
const button = (action) => elements.get('authorWithdrawalDestination').children.find((item) => item.dataset.authorAction === action);
const click = async (action) => {
    elements.get('authorWithdrawalDestination').listeners.click({target: {closest: () => button(action)}});
    for (let i = 0; i < 8; i++) await new Promise(setImmediate);
};

(async () => {
    await api.refreshStatuses();
    assert.equal(unpublish.disabled, false, 'unpublish independent of validation and administrator Shown');
    assert.match(label.textContent, /Hidden by an administrator/);
    row.root = 'renamed-draft.md';
    docListeners.change({target: {closest: () => row}});
    assert.equal(unpublish.disabled, false, 'package remains manageable when development root has changed');
    assert.match(label.textContent, /selected development root is not in the catalog/);
    row.root = 'companion.md';
    await api.openWithdrawal(row);
    assert.equal(api.withdrawing, true);
    assert.equal(packaging.hidden, true);
    assert.equal(transitions.at(-1), 'package-publish');
    assert.equal(elements.get('authorWithdrawalEntries').children.length, 2);
    assert.equal(elements.get('authorWithdrawalEntries').children[0].textContent, '<img src=x> (main.md)', 'titles are text, never inserted HTML');
    assert.match(elements.get('authorWithdrawalEntries').children[1].textContent, /selected entry/);
    assert.equal(button('withdraw').disabled, false);
    assert.equal(button('restore').disabled, true);
    elements.get('authorWithdrawalDestination').listeners.change({target: {id: 'authorWithdrawalChoice', value: '1'}});
    assert.match(elements.get('authorWithdrawalEntries').children[0].textContent, /selected entry/);
    elements.get('authorWithdrawalDestination').listeners.change({target: {id: 'authorWithdrawalChoice', value: '2'}});
    await click('update');
    assert.deepEqual(updates, [['Shared', 'companion.md']], 'update follows existing validation flow for selected root');
    assert.equal(requests.filter((request) => ['withdraw', 'remove'].includes(request.action)).length, 0, 'update never withdraws first');
    assert.equal(packaging.hidden, false);
    await api.returnToPublish();
    assert.equal(transitions.at(-1), 'publish');
    assert.deepEqual(selections.at(-1), ['Shared', 'Shared/companion.md', 'pdf']);
    assert.deepEqual(scrolls.at(-1), [0, 417]);
    assert.equal(focused.restored, true);
    assert.equal(api.consumeReturn(), true, 'return skips table/form rebuild once');
    assert.equal(api.consumeReturn(), false);
    await api.openWithdrawal(row);
    await click('withdraw');
    assert.equal(catalog[1].pub_author_withdrawn, 1);
    assert.equal(catalog[1].pub_enable, 0, 'withdrawal leaves administrator hidden');
    assert.equal(button('withdraw').disabled, true);
    assert.equal(button('restore').disabled, false);
    await click('restore');
    assert.equal(catalog[1].pub_author_withdrawn, 0);
    assert.equal(catalog[1].pub_enable, 0, 'restore leaves administrator hidden');
    confirm = false;
    await click('remove');
    assert.equal(catalog.length, 2, 'cancel removal preserves package');
    assert.match(confirmations.at(-1), /all 2 published catalog entries/);
    confirm = true;
    fail = true;
    await click('remove');
    assert.match(elements.get('authorWithdrawalMessage').textContent, /remains frozen/);
    assert.equal(button('remove').disabled, true, 'failure invalidates old confirmation');
    assert.equal(button('return').disabled, false);
    fail = false;
    frozen = true;
    await api.openWithdrawal(row);
    for (const action of ['update', 'withdraw', 'restore', 'remove']) assert.equal(button(action).disabled, true);
    assert.match(elements.get('authorWithdrawalMessage').textContent, /removal is pending/);
    frozen = false;
    await api.openWithdrawal(row);
    await click('remove');
    assert.equal(catalog.length, 0);
    assert.equal(unpublish.disabled, true);
    assert.equal(button('remove').disabled, true);
    assert.equal(button('return').disabled, false);
    row.root = 'not-published.md';
    docListeners.change({target: {closest: () => row}});
    assert.equal(unpublish.disabled, true, 'unregistered selected root cannot withdraw another root');

    const publish = fs.readFileSync(path.join(__dirname, '../../pages/publish.php'), 'utf8');
    const main = fs.readFileSync(path.join(__dirname, '../../pages/profiler_form.php'), 'utf8');
    const packagePage = fs.readFileSync(path.join(__dirname, '../../pages/package_publish.php'), 'utf8');
    assert.match(publish, /if \(HOAAuthorPublication\.consumeReturn\(\)\)/);
    assert.match(main, /!window\.HOAAuthorPublication\?\.withdrawing/);
    assert.match(publish, /if \(!isTemplateValidated\(selectedMdFile\)\)/);
    assert.match(publish, /const shouldEnable = await checkTemplateFiles/);
    assert.match(publish, /📦 Publish…/);
    assert.match(publish, /'Test Publish' : 'Publish'/, 'genuine test rendering label unchanged');
    assert.match(packagePage, /← Return to Publish/);
    assert.match(packagePage, /<a href="#page_publish" onclick="event\.preventDefault\(\); HOAAuthorPublication\.returnToPublish\(\)">← Return to Publish<\/a>/);
    assert.ok(packagePage.indexOf('aria-label="Return navigation"') < packagePage.indexOf('<div class="package-publish-container">'),
        'shared plain-text return link sits outside the centered content');
    assert.equal((packagePage.match(/append\('csrf', window\.HOA_AUTHOR_CATALOG_CSRF\)/g) || []).length, 2);
    assert.doesNotMatch(fs.readFileSync(path.join(__dirname, '../../docs_factory/images/progress_test_publish.svg'), 'utf8'), />Test Publish</);
    console.log('PASS author Publish/Unpublish destination, update, withdraw, restore, remove, stale/failure/freeze, return state, CSRF, and activity/test-label flows');
})().catch((error) => { console.error(error); process.exitCode = 1; });
