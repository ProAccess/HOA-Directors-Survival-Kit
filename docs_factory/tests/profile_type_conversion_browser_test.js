async function runProfileTypeConversionBrowserTests() {
    const value = 'First line\nSecond line';
    const text = document.createElement('input');
    text.type = 'text';
    text.value = value;
    const multiline = document.createElement('textarea');
    multiline.value = value;
    if (text.value !== 'First lineSecond line') throw new Error('Unexpected single-line input sanitization.');
    if (multiline.value !== value) throw new Error('Textarea did not preserve the newline.');
    const container = document.createElement('div');
    document.body.appendChild(container);
    const app = new Vue({
        data: {field: {type: 'text', value}},
        template: '<input type="text" v-model="field.value">'
    }).$mount(container);
    try {
        await Vue.nextTick();
        if (app.field.value !== value || app.$el.value !== 'First lineSecond line') {
            throw new Error('Vue model and displayed single-line value differ from the expected behavior.');
        }
        app.$el.dispatchEvent(new Event('input', {bubbles: true}));
        await Vue.nextTick();
        const saved = JSON.parse(JSON.stringify({subject: app.field}));
        if (saved.subject.value !== 'First lineSecond line') throw new Error('Editing must update the serialized value.');
        return {textValue: text.value, textareaValue: multiline.value, serializedAfterInput: saved.subject.value};
    } finally {
        app.$destroy();
        app.$el.remove();
    }
}
