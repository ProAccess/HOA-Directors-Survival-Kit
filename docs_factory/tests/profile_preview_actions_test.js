const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const context = vm.createContext({window: {}});
vm.runInContext(fs.readFileSync(path.join(root, 'js/profile-preview-actions.js'), 'utf8'), context);
const factory = context.window.HOAProfilePreviewActions;
assert.throws(() => factory.create({}, {}), /require isolated fields/);
assert.throws(() => factory.create({fields: {}}, {}), /notification callback/);
const button = {type: 'button', function: 'window.executed = true'};
const upload = {type: 'file', value: 'existing.pdf'};
const notices = [];
const actions = factory.create({fields: {button, upload}}, {notify: text => notices.push(text)});
const component = (name, field) => ({
    fldname: name,
    fld: field,
    $set: (object, key, value) => {object[key] = value;},
    $refs: {fileInput: {value: 'fake-path'}}
});

async function run() {
    actions.executeProfileButtonAction(component('button', button));
    assert.match(notices[0], /unavailable.*No action/i);
    assert.equal(context.window.executed, undefined, 'Draft action must never run.');
    assert.throws(() => actions.executeProfileButtonAction(component('button', {...button})), /does not belong/);
    assert.throws(() => actions.executeProfileButtonAction(component('upload', upload)), /does not belong/);
    const fileComponent = component('upload', upload);
    await actions.uploadProfileDocument(fileComponent, {name: 'private.pdf'});
    assert.match(upload.uploadStatus, /unavailable.*No file was uploaded/i);
    assert.equal(upload.uploading, false);
    assert.equal(upload.value, 'existing.pdf', 'Existing draft value must remain unchanged.');
    assert.equal(fileComponent.$refs.fileInput.value, '', 'The same file can be selected again.');
    await assert.rejects(actions.uploadProfileDocument(component('upload', {...upload})), /does not belong/);
    await assert.rejects(actions.uploadProfileDocument(component('button', button)), /does not belong/);
    await assert.rejects(actions.uploadProfileDocument({fldname: 'upload', fld: upload}), /cannot be displayed/);
    const other = factory.create({fields: {button: {...button}}}, {notify: () => assert.fail('Wrong preview')});
    assert.throws(() => other.executeProfileButtonAction(component('button', button)), /does not belong/);
    const admin = fs.readFileSync(path.join(root, 'pages/admin_forms.php'), 'utf8');
    assert.ok(admin.includes('/js/profile-preview-actions.js'));
    assert.doesNotMatch(admin, /HOAProfilePreviewActions\.create\(/);
    console.log('PASS preview actions block execution and uploads with isolated visible feedback');
}
run().catch(error => {console.error(error); process.exitCode = 1;});
