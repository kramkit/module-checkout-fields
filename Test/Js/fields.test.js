'use strict';
const assert = require('assert');
const fs = require('fs');
const vm = require('vm');
const path = require('path');
const root = path.resolve(__dirname, '../../view/frontend/web/js');
function observable(initial) {
    let current = initial;
    const listeners = [];
    function result(value) { if (arguments.length) { current = value; listeners.forEach(fn => fn(value)); } return current; }
    result.subscribe = fn => listeners.push(fn);
    return result;
}
function load(file, dependencies, globals = {}) {
    let result;
    vm.runInNewContext(fs.readFileSync(path.join(root, file), 'utf8'), {
        define: (names, factory) => { result = factory(...names.map(name => dependencies[name])); },
        ...globals
    });
    return result;
}
const shipping = observable({carrier_code: 'flat', method_code: 'flat'});
const payment = observable({method: 'checkmo'});
const address = observable({countryId: 'US'});
const quote = {isVirtual: () => false, shippingAddress: address, billingAddress: address,
    shippingMethod: shipping, paymentMethod: payment};
const hooks = {requestModifiers: []};
const validators = {items: [], registerValidator(item) { this.items.push(item); }};
const config = {title: 'Details', values: {parent: 'yes', child: 'Kept'}, fields: [
    {code: 'parent', type: 'select', position: 'shipping', required: true, conditions: {}},
    {code: 'child', type: 'text', position: 'shipping', required: true,
        conditions: {parent: 'parent', equals: 'yes', countries: ['US'], shipping: ['flat_flat']}},
    {code: 'choice', type: 'multiselect', position: 'payment', required: true, conditions: {payment: ['checkmo']}},
    {code: 'agree', type: 'checkbox', position: 'payment', required: true, conditions: {}}
]};
let focused = null, navigated = null;
const model = load('model/fields.js', {
    ko: {observable}, 'mage/translate': value => value,
    'Magento_Checkout/js/model/quote': quote,
    'Magento_Checkout/js/model/step-navigator': {navigateTo: value => { navigated = value; }},
    'Magento_Checkout/js/model/payment/additional-validators': validators,
    'Magento_Checkout/js/model/payment/place-order-hooks': hooks
}, {window: {checkoutConfig: {kramkitCheckoutFields: config}},
    document: {getElementById: id => ({focus: () => { focused = id; }})}, setTimeout: fn => fn()});
assert.equal(model.visible(model.fields[1]), true);
assert.equal(model.validate('shipping'), true);
assert.equal(model.validate(null), false);
assert.equal(focused, 'kramkit-checkout-field-2');
model.fields[2].value(['a', 'b']);
model.fields[3].value('1');
assert.equal(validators.items[0].validate(), true);
const payload = {paymentMethod: {extension_attributes: {existing: 'value'}}};
hooks.requestModifiers[0]({}, payload);
assert.deepEqual(JSON.parse(payload.paymentMethod.extension_attributes.kramkit_checkout_fields),
    {parent: 'yes', child: 'Kept', choice: ['a', 'b'], agree: '1'});
assert.equal(payload.paymentMethod.extension_attributes.existing, 'value');
model.fields[0].value('no');
assert.equal(model.visible(model.fields[1]), false);
assert.equal(Object.hasOwn(model.values(), 'child'), false);
model.fields[0].value('yes');
assert.equal(model.fields[1].value(), 'Kept');
address({countryId: 'CA'});
assert.equal(model.visible(model.fields[1]), false);
address({countryId: 'US'});
shipping({carrier_code: 'other', method_code: 'x'});
assert.equal(model.visible(model.fields[1]), false);
shipping({carrier_code: 'flat', method_code: 'flat'});
payment({method: 'other'});
assert.equal(model.visible(model.fields[2]), false);
model.fields[3].value(undefined);
assert.equal(model.validate(null), false);
model.fields[1].value('');
assert.equal(model.validate(null), false);
assert.equal(navigated, 'shipping');
assert.equal(focused, 'kramkit-checkout-field-1');
model.fields[1].definition.type = 'number';
model.fields[1].value('01');
assert.equal(model.validate('shipping', true), false);
model.fields[1].value('-23.4');
assert.equal(model.validate('shipping', true), true);
model.fields[1].definition.type = 'date';
model.fields[1].value('2025-02-29');
assert.equal(model.validate('shipping', true), false);
model.fields[1].value('2024-02-29');
assert.equal(model.validate('shipping', true), true);
model.fields[1].definition.type = 'tel';
model.fields[1].value('+1 (555) 123-4567');
assert.equal(model.validate('shipping', true), true);
model.fields[1].value('phone');
assert.equal(model.validate('shipping', true), false);
const extender = load('mixin/payload-extender.js', {'KramKit_CheckoutFields/js/model/fields': model});
const output = extender(p => { p.addressInformation.extension_attributes = {other: 'yes'}; return p; })({addressInformation: {}});
assert.equal(output.addressInformation.extension_attributes.other, 'yes');
assert.equal(JSON.parse(output.addressInformation.extension_attributes.kramkit_checkout_fields).parent, 'yes');
console.log('Checkout field behavior tests passed');
