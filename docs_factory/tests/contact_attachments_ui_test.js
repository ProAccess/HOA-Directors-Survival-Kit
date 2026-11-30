const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

class Element {
    constructor() {
        this.listeners = {};
        this.children = [];
        this.dataset = {};
        this.textContent = '';
        this.value = '';
        this.classList = { add() {}, remove() {} };
    }
    addEventListener(event, callback) {
        (this.listeners[event] ||= []).push(callback);
    }
    dispatch(event, properties = {}) {
        for (const callback of this.listeners[event] || []) {
            callback({ preventDefault() {}, ...properties });
        }
    }
    append(...children) { this.children.push(...children); }
    replaceChildren() { this.children = []; }
    setAttribute() {}
}

const elements = Object.fromEntries(
    ['msg_form', 'contact_files', 'drop-area', 'contact_file_list', 'contact_file_total', 'contact_file_error']
        .map(id => [id, new Element()])
);
elements.msg_form.dataset = { maxFiles: '4', maxBytes: '6000000' };
const document = {
    getElementById: id => elements[id],
    createElement: () => new Element(),
    createTextNode: text => ({ textContent: text }),
};
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../js/contact-attachments.js'), 'utf8'), { document });
const form = elements.msg_form;
const input = elements.contact_files;
const list = elements.contact_file_list;
const error = elements.contact_file_error;
const file = (name, size) => ({ name, size });
const choose = (...files) => { input.files = files; input.dispatch('change'); };
const drop = (...files) => elements['drop-area'].dispatch('drop', { dataTransfer: { files } });
const submitted = () => {
    const data = new Map([['attachments[]', ['native input value']]]);
    form.dispatch('formdata', { formData: {
        delete: key => data.delete(key),
        append: (key, value) => data.set(key, [...(data.get(key) || []), value.name]),
    } });
    return data.get('attachments[]') || [];
};

assert.deepEqual(submitted(), []);
choose(file('first.txt', 2));
drop(file('second.txt', 3));
assert.deepEqual(submitted(), ['first.txt', 'second.txt']);
assert.match(elements.contact_file_total.textContent, /5 bytes/);
list.children[0].children[1].dispatch('click');
assert.deepEqual(submitted(), ['second.txt']);
choose(file('third.txt', 0), file('fourth.txt', 1), file('fifth.txt', 1));
choose(file('excess.txt', 1));
assert.match(error.textContent, /no more than 4/);
assert.deepEqual(submitted(), ['second.txt', 'third.txt', 'fourth.txt', 'fifth.txt']);
form.dispatch('reset');
assert.deepEqual(submitted(), []);
choose(file('exact.bin', 6000000));
assert.deepEqual(submitted(), ['exact.bin']);
drop(file('too-big.bin', 1));
assert.match(error.textContent, /size exceeds/);
assert.deepEqual(submitted(), ['exact.bin']);
list.children[0].children[1].dispatch('click');
assert.equal(error.textContent, '');
assert.deepEqual(submitted(), []);
console.log('PASS attachment picker, drop, removal, limits, reset, and FormData');
