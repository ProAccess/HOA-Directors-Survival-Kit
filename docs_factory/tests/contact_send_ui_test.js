const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../../pages/contact.php'), 'utf8');
const start = source.indexOf('async function fetchSendResponse(');
const end = source.indexOf('function validate_all_fields()', start);
assert.ok(start >= 0 && end > start);

async function checkSend(status, networkFailure = false) {
    const elements = {
        send: { disabled: false },
        contact_return: { hidden: true },
        contact_success_alert: { hidden: true },
        result_msg_top: { innerHTML: '' },
        result_msg_bottom: { innerHTML: '' },
        msg_form: { action: '/pages/contact.php' },
    };
    const fields = {
        user_name: { value: 'Visitor' },
        user_email: { value: 'visitor@example.test' },
        subject: { value: 'Test subject' },
        message: { value: 'Test message' },
    };
    let calls = 0;
    let completeRequest;
    const timers = [];
    const navigations = [];
    const context = vm.createContext({
        document: {
            getElementById: id => elements[id],
            createElement: () => ({
                set textContent(value) { this.innerHTML = value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); },
                innerHTML: '',
            }),
            forms: { msg_form: { elements: fields } },
            querySelector: selector => {
                assert.equal(selector, '#contact_return a');
                return { href: 'https://example.test/origin.php' };
            },
        },
        window: { location: { assign: url => navigations.push(url) } },
        setTimeout: (callback, delay) => timers.push({ callback, delay }),
        FormData: class {},
        console: { error() {} },
        validate_all_fields: () => true,
        fetch: () => {
            calls++;
            return new Promise((resolve, reject) => {
                completeRequest = () => networkFailure
                    ? reject(new Error('Fixture network failure'))
                    : resolve({ status, text: async () => status === 200 ? 'Message sent.' : 'Message could not be sent.' });
            });
        },
    });
    vm.runInContext(source.slice(start, end), context);
    vm.runInContext('sendMessage(); sendMessage();', context);
    assert.equal(calls, 1, 'double click makes only one request');
    assert.equal(elements.send.disabled, true, 'Send disabled while pending');
    completeRequest();
    await new Promise(resolve => setImmediate(resolve));
    const sent = status === 200 && !networkFailure;
    assert.equal(elements.send.disabled, sent);
    assert.equal(elements.contact_return.hidden, !sent);
    assert.equal(elements.contact_success_alert.hidden, !sent);
    assert.equal(navigations.length, 0, 'no immediate redirect');
    assert.equal(timers.length, sent ? 1 : 0, 'only successful sends schedule a redirect');
    assert.equal(fields.user_name.value, sent ? '' : 'Visitor');
    assert.equal(fields.user_email.value, sent ? '' : 'visitor@example.test');
    assert.equal(fields.subject.value, sent ? '' : 'Test subject');
    assert.equal(fields.message.value, sent ? '' : 'Test message');
    assert.match(elements.result_msg_bottom.innerHTML, sent ? /Successfully sent/ : /could not|Unable to confirm/);
    if (sent) {
        assert.equal(timers[0].delay, 3000, 'success alert remains for three seconds');
        timers[0].callback();
        assert.deepEqual(navigations, ['https://example.test/origin.php']);
        vm.runInContext('sendMessage()', context);
        assert.equal(calls, 1, 'cannot resend after success');
    }
    console.log(`PASS contact UI: ${networkFailure ? 'network failure' : status}`);
}

(async () => {
    await checkSend(200);
    await checkSend(400);
    await checkSend(0, true);
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
