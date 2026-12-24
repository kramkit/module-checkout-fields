'use strict';
const assert = require('node:assert/strict');
const path = require('node:path');
const fs = require('node:fs');
const vm = require('node:vm');
const src = path.join(__dirname, '../../view/frontend/web/js/');
let validator, modifier, focus;
const quote = {
    isVirtual: () => true,
    billingAddress: () => ({countryId: 'US'}),
    shippingAddress: () => { throw new Error('A virtual cart should use the billing address.'); },
    shippingMethod: () => null,
    paymentMethod: () => ({method: 'checkmo'})
};
function observable(value) {
    const callbacks = [];
    function property(next) {
        if (!arguments.length) { return value; }
        value = next;
        callbacks.forEach(callback => callback());
    }
    property.subscribe = callback => callbacks.push(callback);
    return property;
}
function build(config) {
    let result;
    const dependencies = {
        ko: {observable},
        'mage/translate': value => value,
        'Magento_Checkout/js/model/quote': quote,
        'Magento_Checkout/js/model/payment/additional-validators': {
            registerValidator: v => { validator = v; }
        },
        'Magento_Checkout/js/model/payment/place-order-hooks': {
            requestModifiers: {push: v => { modifier = v; }}
        }
    };
    vm.runInNewContext(fs.readFileSync(src + 'model/fields.js', 'utf8'), {
        window: {checkoutConfig: config}, setTimeout: fn => fn(),
        document: {getElementById: id => ({focus: () => { focus = id; }})},
        define: (names, factory) => { result = factory(...names.map(name => dependencies[name])); }
    });
    return result;
}
assert.equal(build({}).fields.length, 0);
assert.equal(validator, undefined);
assert.equal(modifier, undefined);
const fields = require('../../examples/acceptance.json').filter(field => field.position !== 'shipping');
const model = build({kramkitCheckoutFields: {fields, values: {reference: '0'}}});
model.fields[0].value('1');
assert.equal(validator.validate(), false);
assert.equal(focus, model.fields[1].id);
assert.match(model.fields[1].error(), /required/);
model.fields[1].value('世界');
assert.equal(validator.validate(), true);
const payload = {paymentMethod: {extension_attributes: {agreement_ids: ['1']}}};
modifier({}, payload);
assert.deepEqual(JSON.parse(payload.paymentMethod.extension_attributes.kramkit_checkout_fields),
    {gift: '1', greeting: '世界', reference: '0'});
assert.deepEqual(payload.paymentMethod.extension_attributes.agreement_ids, ['1']);
model.fields[0].value(undefined);
assert.equal(validator.validate(), true);
assert.deepEqual({...model.values()}, {reference: '0'});
console.log('Disabled, virtual checkout, required payment field and consent coexistence passed.');
