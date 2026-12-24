define(['jquery'], function ($) {
    'use strict';

    var contextKeys = {countries: 'country', shipping: 'shipping', payment: 'payment'};

    function meetsParent(values, code, expected) {
        var value = values[code];

        return Array.isArray(value) ? value.indexOf(expected) !== -1 : value === expected;
    }

    function includeRule(rule, context, active) {
        if (rule.type === 'parent') {
            return meetsParent(active, rule.field, rule.value);
        }

        return rule.values.indexOf(String(context[contextKeys[rule.type]] || '')) !== -1;
    }

    function include(conditions, context, active) {
        var legacy = Object.keys(contextKeys).every(function (key) {
            return !conditions[key] || conditions[key].indexOf(String(context[contextKeys[key]] || '')) !== -1;
        });

        if (!legacy || (conditions.parent && !meetsParent(active, conditions.parent, conditions.equals))) {
            return false;
        }

        return !conditions.rules || conditions.rules[conditions.match === 'any' ? 'some' : 'every'](function (group) {
            return group.rules[group.match === 'any' ? 'some' : 'every'](function (rule) {
                return includeRule(rule, context, active);
            });
        });
    }

    function inputValue(input) {
        if (input.is(':checkbox')) {
            return input.is(':checked') ? '1' : '';
        }

        return input.val() || '';
    }

    function refresh(container) {
        var root = $(container),
            payload = root.find('input.kramkit-order-answers'),
            fieldset = root.find('.kramkit-order-inputs'),
            all = Object.assign(Object.create(null), JSON.parse(payload.val() || '{}')),
            active = Object.create(null),
            context = fieldset.data('context') || {};

        fieldset.children('[data-code]').each(function () {
            var field = $(this),
                code = field.attr('data-code'),
                value = inputValue(field.find('input, select, textarea').first()),
                show = include(field.data('conditions'), context, active);

            field.prop('hidden', !show);
            all[code] = value;
            if (show && value.length) {
                active[code] = value;
            }
        });
        if (payload.length) {
            payload.val(JSON.stringify(all));
        }
    }

    function initialize(config, element) {
        var container = $(element);

        container.on('input change', '.kramkit-order-inputs :input', function () {
            refresh(container);
        });
        refresh(container);
    }

    initialize.refresh = refresh;

    return initialize;
});
