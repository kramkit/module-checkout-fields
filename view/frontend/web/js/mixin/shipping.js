define(['KramKit_CheckoutFields/js/model/fields'], function (model) {
    'use strict';
    return function (target) {
        return target.extend({
            validateShippingInformation: function () {
                var valid = this._super();
                return model.validate('shipping') && valid;
            }
        });
    };
});
