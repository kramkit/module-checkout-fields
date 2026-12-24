'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

function observable(value) {
    const subscribers = [];
    function property(next) {
        if (!arguments.length) {
            return value;
        }
        value = next;
        subscribers.forEach(callback => callback());
    }
    property.subscribe = callback => subscribers.push(callback);
    return property;
}

const address = observable({country_id: 'US'});
const shipping = observable({carrier_code: 'flat', method_code: 'flat'});
const payment = observable({method: 'checkmo'});
const token = 'a8'.repeat(32);
const config = {
    files: {invoice: 'Quote.txt'},
    values: {gift: '1', invoice: token},
    fields: [
        {code: 'gift', type: 'checkbox', position: 'shipping', conditions: {shipping: ['flat_flat']}},
        {code: 'note', type: 'text', position: 'payment', required: true, conditions: {
            countries: ['US', 'CA'],
            match: 'all',
            rules: [
                {match: 'any', rules: [
                    {type: 'parent', field: 'gift', value: '1'},
                    {type: 'countries', values: ['CA']}
                ]},
                {match: 'all', rules: [{type: 'payment', values: ['checkmo']}]}
            ]
        }},
        {code: 'invoice', type: 'file', position: 'payment', conditions: {}}
    ]
};
const checkoutDependencies = {
    ko: {observable},
    'mage/translate': value => value,
    'Magento_Checkout/js/model/quote': {
        isVirtual: () => false,
        shippingAddress: address,
        shippingMethod: shipping,
        paymentMethod: payment
    },
    'Magento_Checkout/js/model/payment/additional-validators': {registerValidator() {}},
    'Magento_Checkout/js/model/payment/place-order-hooks': {requestModifiers: []}
};
let model;
vm.runInNewContext(fs.readFileSync(path.resolve(__dirname, '../../view/frontend/web/js/model/fields.js'), 'utf8'), {
    window: {checkoutConfig: {kramkitCheckoutFields: config}},
    define: (names, factory) => { model = factory(...names.map(name => checkoutDependencies[name])); }
});

assert.equal(model.visible(model.fields[1]), true);
assert.equal(model.validate('shipping', true), true);
assert.equal(model.validate('payment', true), false);
model.fields[1].value('Keep this');
assert.equal(model.validate('payment', true), true);
shipping({carrier_code: 'other', method_code: 'other'});
assert.equal(model.visible(model.fields[1]), false);
assert.equal(Object.hasOwn(model.values(), 'note'), false);
address({countryId: 'CA'});
assert.equal(model.visible(model.fields[1]), true);
assert.equal(model.values().note, 'Keep this');
payment({method: 'card'});
assert.equal(model.visible(model.fields[1]), false);

const file = model.fields[2];
assert.equal(file.fileName(), 'Quote.txt');
assert.equal(model.values().invoice, token);
file.uploading(true);
assert.equal(model.validate('payment', true), false);
file.uploading(false);
file.value(token.toUpperCase());
assert.equal(model.validate('payment', true), false);
file.value('');
assert.equal(model.validate('payment', true), true);
assert.equal(Object.hasOwn(model.values(), 'invoice'), false);

console.log('Grouped checkout visibility and file token validation passed.');
