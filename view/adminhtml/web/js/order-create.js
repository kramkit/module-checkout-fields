define(['jquery', 'KramKit_CheckoutFields/js/order-fields'], function ($, orderFields) {
    'use strict';

    return function (target) {
        var prototype = window.AdminOrder.prototype,
            prepareArea = prototype.prepareArea,
            prepareParams = prototype.prepareParams,
            loadAreaResponseHandler = prototype.loadAreaResponseHandler,
            selector = '#order-kramkit_fields';

        $(function () {
            $('#edit_form').on('input change', selector + ' .kramkit-order-inputs :input', function () {
                orderFields.refresh(selector);
            });
            orderFields.refresh(selector);
        });

        prototype.prepareArea = function (area) {
            var result = prepareArea.call(this, area),
                blocks = Array.isArray(result) ? result : String(result).split(',');

            if ($(selector).find('.kramkit-order-answers').length &&
                blocks.indexOf('data') === -1 && blocks.indexOf('kramkit_fields') === -1) {
                blocks = blocks.concat('kramkit_fields');
            }
            return Array.isArray(result) ? blocks : blocks.join(',');
        };

        prototype.prepareParams = function (params) {
            var result = prepareParams.call(this, params);

            orderFields.refresh(selector);
            $(selector).find('input[type="hidden"]').each(function () {
                result[this.name] = this.value;
            });
            return result;
        };

        prototype.loadAreaResponseHandler = function (response) {
            var result = loadAreaResponseHandler.call(this, response);

            orderFields.refresh(selector);
            return result;
        };

        return target;
    };
});
