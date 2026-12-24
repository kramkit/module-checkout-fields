'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
let component, request, response;

function observable(value) {
    return function (next) {
        if (arguments.length) {
            value = next;
        }
        return value;
    };
}

const file = {name: 'Artwork.png'};
const input = {value: file.name, files: [file]};
const field = {
    id: 'proof', definition: {code: 'proof'}, uploading: observable(false), value: observable(''),
    fileName: observable(''), error: observable('')
};
const source = path.join(__dirname, '../../view/frontend/web/js/view/fields.js');
vm.runInNewContext(fs.readFileSync(source, 'utf8'), {
    window: {checkoutConfig: {formKey: 'checkout-session'}},
    document: {getElementById: id => id === field.id && input},
    FormData: class extends Map { append(key, value) { this.set(key, value); } },
    fetch: async (route, options) => {
        request = {route, options};
        return {json: async () => response};
    },
    define: (names, factory) => {
        component = factory({extend: value => value}, {}, {build: route => '/store/' + route}, text => text);
    }
});

(async () => {
    response = {success: true, name: file.name, token: 'ab'.repeat(32)};
    const upload = component.upload(field, {target: input});
    assert.equal(field.uploading(), true);
    await upload;
    assert.equal(request.route, '/store/kramkitfields/file/upload');
    assert.equal(request.options.method, 'POST');
    assert.equal(request.options.credentials, 'same-origin');
    assert.equal(request.options.body.get('form_key'), 'checkout-session');
    assert.equal(request.options.body.get('code'), 'proof');
    assert.equal(request.options.body.get('file'), file);
    assert.equal(field.uploading(), false);
    assert.equal(input.value, '');
    assert.equal(field.fileName(), file.name);
    assert.equal(field.value(), response.token);
    component.remove(field);
    assert.equal(field.fileName(), '');
    assert.equal(field.value(), '');
    response = {success: false, message: 'Invalid attachment'};
    await component.upload(field, {target: input});
    assert.equal(field.error(), response.message);
    assert.equal(field.uploading(), false);
    assert.equal(field.value(), '');
    console.log('Native attachment submission, removal and error handling passed.');
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
