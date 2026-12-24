define([
    'ko',
    'mage/translate',
    'Magento_Checkout/js/model/quote',
    'Magento_Checkout/js/model/step-navigator',
    'Magento_Checkout/js/model/payment/additional-validators',
    'Magento_Checkout/js/model/payment/place-order-hooks'
], function (ko, $t, quote, stepNavigator, validators, hooks) {
    'use strict';

    var config = (window.checkoutConfig || {}).kramkitCheckoutFields || {},
        byCode = Object.create(null),
        fields = (config.fields || []).map(function (definition, index) {
            var initial = (config.values || {})[definition.code], field = {
                definition: definition,
                id: 'kramkit-checkout-field-' + index,
                value: ko.observable(definition.type === 'multiselect' ?
                    (Array.isArray(initial) ? initial.slice() : []) :
                    (typeof initial === 'string' ? initial : '')),
                error: ko.observable(''),
                uploading: ko.observable(false),
                fileName: ko.observable((config.files || {})[definition.code] || '')
            };

            field.value.subscribe(function () { field.error(''); });
            byCode[definition.code] = field;
            return field;
        });

    function visibility() {
        var address = quote.isVirtual() ? quote.billingAddress() : quote.shippingAddress(),
            shipping = quote.shippingMethod(), payment = quote.paymentMethod(),
            cache = Object.create(null),
            context = {
                countries: address && (address.countryId || address.country_id),
                shipping: shipping && (shipping.carrier_code + '_' + shipping.method_code),
                payment: payment && payment.method
            };

        function matches(rule) {
            var parent, parentValue;
            if (rule.type !== 'parent') {
                return rule.values && rule.values.indexOf(context[rule.type]) !== -1;
            }
            parent = byCode[rule.field];
            if (!parent || !evaluate(parent)) { return false; }
            parentValue = parent.value();
            return Array.isArray(parentValue) ? parentValue.indexOf(rule.value) !== -1 : parentValue === rule.value;
        }

        function compare(match, items, test) {
            return match === 'any' ? items.some(test) : items.every(test);
        }

        function evaluate(field) {
            var definition = field.definition, conditions = definition.conditions || {}, code = definition.code;
            if (!(code in cache)) {
                cache[code] = false;
                cache[code] = Object.keys(context).every(function (type) {
                    var values = conditions[type];
                    return !values || !values.length || matches({type: type, values: values});
                }) && (!conditions.parent || matches({
                    type: 'parent', field: conditions.parent, value: conditions.equals
                })) && (!conditions.rules || compare(conditions.match, conditions.rules, function (group) {
                    return compare(group.match, group.rules, matches);
                }));
            }
            return cache[code];
        }

        return evaluate;
    }

    function visible(field) {
        return visibility()(field);
    }

    function values() {
        var result = Object.create(null), isVisible = visibility();
        fields.forEach(function (field) {
            var value = field.value();
            if (isVisible(field) && (Array.isArray(value) ? value.length : value != null && value !== '') &&
                (field.definition.type !== 'checkbox' || value === '1')) {
                result[field.definition.code] = value;
            }
        });
        return result;
    }

    function validDate(value) {
        var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value), date;
        if (!match || Number(match[1]) < 1) { return false; }
        date = new Date(0);
        date.setUTCFullYear(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
        return date.getUTCFullYear() === Number(match[1]) && date.getUTCMonth() === Number(match[2]) - 1 &&
            date.getUTCDate() === Number(match[3]);
    }

    function validate(position, hideError) {
        var first = null, isVisible = visibility();
        fields.forEach(function (field) {
            var def = field.definition, value = field.value(), error = '', empty;
            if (position && def.position !== position || !isVisible(field)) {
                field.error('');
                return;
            }
            empty = Array.isArray(value) ? !value.length : value == null || !String(value).trim();
            if (def.type === 'checkbox' && value === '0') {
                empty = true;
            }
            if (def.type === 'file') {
                empty = value == null || value === '';
            }
            if (def.type === 'file' && field.uploading()) {
                error = $t('Wait for the file upload to finish.');
            } else if (def.required && empty) {
                error = $t('This is a required field.');
            } else if (!empty && def.type === 'file' && (typeof value !== 'string' || !/^[a-f0-9]{64}$/.test(value))) {
                error = $t('Please upload the file again.');
            } else if (!empty && def.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) {
                error = $t('Please enter a valid email address.');
            } else if (!empty && def.type === 'number' && !/^-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?$/.test(value)) {
                error = $t('Please enter a valid number.');
            } else if (!empty && def.type === 'date' && !validDate(value)) {
                error = $t('Please enter a valid date.');
            } else if (!empty && def.type === 'tel' && (!/^[+0-9 ().-]{1,50}$/.test(value) || !/[0-9]/.test(value))) {
                error = $t('Please enter a valid telephone number.');
            } else if (!empty && typeof value === 'string' && /[<>\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value)) {
                error = $t('Please enter a valid value.');
            } else if (!empty && ['file', 'radio', 'select'].indexOf(def.type) === -1 &&
                typeof value === 'string' && def.maxLength && Array.from(value).length > def.maxLength) {
                error = $t('This value is too long.');
            }
            if (!hideError) {
                field.error(error);
            }
            if (error && !first) {
                first = field;
            }
        });
        if (first && !hideError) {
            if (!position && first.definition.position === 'shipping' && !quote.isVirtual()) {
                stepNavigator.navigateTo('shipping');
            }
            setTimeout(function () {
                var element = document.getElementById(first.id);
                if (element) { element.focus(); }
            }, 0);
        }
        return !first;
    }

    if (fields.length) {
        validators.registerValidator({validate: function (hideError) { return validate(null, hideError); }});
        hooks.requestModifiers.push(function (headers, payload) {
            if (payload.paymentMethod) {
                payload.paymentMethod.extension_attributes = payload.paymentMethod.extension_attributes || {};
                payload.paymentMethod.extension_attributes.kramkit_checkout_fields = JSON.stringify(values());
            }
        });
    }

    return {title: config.title || '', fields: fields, visible: visible, values: values, validate: validate};
});
