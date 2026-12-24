define(['KramKit_CheckoutFields/js/model/fields'], function (model) {
    'use strict';
    return function (original) {
        return function (payload) {
            var result = original(payload);
            if (model.fields.length) {
                result.addressInformation.extension_attributes = result.addressInformation.extension_attributes || {};
                result.addressInformation.extension_attributes.kramkit_checkout_fields = JSON.stringify(model.values());
            }
            return result;
        };
    };
});
