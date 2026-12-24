define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    var typeLabels = [
            ['text', 'Short text'], ['textarea', 'Long text'], ['email', 'Email address'],
            ['tel', 'Telephone'], ['number', 'Number'], ['date', 'Date'], ['select', 'Dropdown'],
            ['radio', 'Radio buttons'], ['multiselect', 'Multiple selection'], ['checkbox', 'Checkbox'],
            ['file', 'File upload']
        ],
        ruleTypes = [
            ['countries', 'Country'], ['shipping', 'Shipping method'], ['payment', 'Payment method'],
            ['groups', 'Customer group'], ['skus', 'Product SKU'], ['categories', 'Product category'],
            ['attribute', 'Product attribute'], ['minSubtotal', 'Minimum subtotal'], ['cart', 'Cart type'],
            ['parent', 'Earlier field value']
        ],
        choices = ['select', 'radio', 'multiselect'],
        legacyLists = ['countries', 'shipping', 'payment', 'groups', 'skus'],
        flags = [
            ['enabled', 'Enabled'], ['required', 'Required'], ['customer', 'Customer orders'],
            ['email', 'Order emails'], ['grid', 'Admin order grid'], ['documents', 'Order documents']
        ],
        lists = {
            countries: 'Two-letter country codes such as US or NL.',
            shipping: 'Exact shipping method codes such as flatrate_flatrate.',
            payment: 'Exact payment method codes such as checkmo.',
            groups: 'Numeric customer group IDs. The guest group is 0.',
            skus: 'Exact product SKUs.',
            categories: 'Numeric IDs of categories assigned to products.',
            attribute: 'Exact stored values. For dropdown or multiselect attributes, enter option IDs.'
        },
        cartTypes = [['physical', 'Physical'], ['virtual', 'Virtual']],
        steps = [['shipping', 'Shipping'], ['payment', 'Payment']],
        matches = [['all', 'All (AND)'], ['any', 'Any (OR)']],
        starters = {
            delivery_note: ['Delivery note', 'textarea', 'shipping'],
            purchase_order: ['Purchase order number', 'text', 'payment'],
            gift_message: ['Gift message', 'textarea', 'payment'],
            contact_phone: ['Contact phone', 'tel', 'shipping']
        };

    function option(select, value, label) {
        select.append($('<option>').val(value).text(label));
    }

    function setOptions(select, entries, value, translate) {
        entries.forEach(function (entry) {
            option(select, entry[0], translate === false ? entry[1] : $t(entry[1]));
        });
        select.val(value == null ? '' : value);
    }

    function usableText(value, max, required) {
        return typeof value === 'string' && (!required || !!value.trim()) &&
            Array.from(value).length <= max && !/[<>\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
    }

    function availableChoices(field) {
        if (!field) { return []; }
        return field.type === 'checkbox' ? [['1', $t('Checked')]] : (field.options || []).map(function (item) {
            return [item.value, item.label || item.value];
        });
    }

    function parentRules(field) {
        var conditions = field.conditions, references = [];
        if (conditions.parent) { references.push([conditions, 'parent', 'equals']); }
        (conditions.rules || []).forEach(function (group) {
            group.rules.forEach(function (rule) {
                if (rule.type === 'parent') { references.push([rule, 'field', 'value']); }
            });
        });
        return references;
    }

    function legacyRules(conditions) {
        var result = [];
        legacyLists.forEach(function (type) {
            if (conditions[type] && conditions[type].length) { result.push({type: type, values: conditions[type]}); }
        });
        if (conditions.cart && conditions.cart !== 'any') { result.push({type: 'cart', value: conditions.cart}); }
        if (conditions.minSubtotal) { result.push({type: 'minSubtotal', value: conditions.minSubtotal}); }
        if (conditions.parent || conditions.equals) {
            result.push({type: 'parent', field: conditions.parent || '', value: conditions.equals || ''});
        }
        return result;
    }

    function validShape(parsed) {
        function object(value) { return value !== null && typeof value === 'object' && !Array.isArray(value); }
        function keys(value, allowed) {
            return object(value) && Object.keys(value).every(function (key) { return allowed.indexOf(key) !== -1; });
        }
        function string(value) { return typeof value === 'string'; }
        function strings(value) { return Array.isArray(value) && value.every(string); }
        function optional(value, allowed, check) {
            return allowed.every(function (key) { return !Object.hasOwn(value, key) || check(value[key]); });
        }
        function rule(value) {
            if (!object(value) || !ruleTypes.some(function (entry) { return entry[0] === value.type; })) {
                return false;
            }
            if (value.type === 'attribute') {
                return keys(value, ['type', 'code', 'values']) && string(value.code) && strings(value.values);
            }
            if (value.type === 'parent') {
                return keys(value, ['type', 'field', 'value']) && string(value.field) && string(value.value);
            }
            if (value.type === 'cart' || value.type === 'minSubtotal') {
                return keys(value, ['type', 'value']) && string(value.value);
            }
            return keys(value, ['type', 'values']) && strings(value.values);
        }
        function groups(value) {
            return Array.isArray(value) && value.length <= 12 && value.every(function (group) {
                return keys(group, ['match', 'rules']) && matches.some(function (entry) { return group.match === entry[0]; }) &&
                    Array.isArray(group.rules) && group.rules.length <= 12 && group.rules.every(rule);
            });
        }
        function conditions(value) {
            var legacyStrings = ['cart', 'minSubtotal', 'parent', 'equals'];
            return Array.isArray(value) ? !value.length : keys(value, legacyLists.concat(legacyStrings, ['match', 'rules'])) &&
                optional(value, legacyLists, strings) && optional(value, legacyStrings, string) &&
                optional(value, ['rules'], groups) && optional(value, ['match'], function (match) {
                    return ['all', 'any'].indexOf(match) !== -1 && Array.isArray(value.rules);
                });
        }

        return Array.isArray(parsed) && parsed.length <= 40 && parsed.every(function (field) {
            var stringsKeys = ['code', 'label', 'type', 'position', 'hint', 'placeholder'],
                flagsKeys = flags.map(function (flag) { return flag[0]; });
            return keys(field, stringsKeys.concat(flagsKeys, ['maxLength', 'options', 'conditions'])) &&
                optional(field, stringsKeys, string) &&
                optional(field, flagsKeys, function (value) { return typeof value === 'boolean'; }) &&
                optional(field, ['maxLength'], function (value) { return typeof value === 'number'; }) &&
                optional(field, ['conditions'], conditions) &&
                optional(field, ['options'], function (options) {
                    return Array.isArray(options) && options.every(function (item) {
                        return keys(item, ['value', 'label']) && string(item.value) && string(item.label);
                    });
                });
        });
    }

    return function (config, element) {
        var source = document.getElementById(config.inputId), root = $(element),
            title = document.getElementById(config.titleId), fields, panel, editor, notice, announcement,
            preview, scenario, previewRows, previewStages, previewValues = new Map(),
            previewContext = Object.create(null), attributes = Object.create(null), expanded = new Map(),
            selectedPosition = '', drag, dropMark, raw, rawActions, addButton, starter;

        if (!source) { return; }

        function button(label, handler, classes, icon) {
            return $('<button>', {type: 'button', 'class': classes || 'action-secondary'}).text(icon || $t(label))
                .attr(icon ? {'title': $t(label), 'aria-label': $t(label)} : {}).on('click', handler);
        }

        function labelled(container, label, control, help) {
            var row = $('<label>', {'class': 'kcf-input'}).append($('<span>').text($t(label)), control);
            if (help) { row.append($('<small>').text($t(help))); }
            container.append(row);
            return row;
        }

        function input(container, label, value, change, attrs, help) {
            var node = $('<input>', $.extend({type: 'text'}, attrs)).val(value == null ? '' : value);
            node.on('input', function () { change(this.value); changed(); });
            labelled(container, label, node, help);
            return node;
        }

        function select(container, label, value, entries, change, customLabels) {
            var node = $('<select>');
            setOptions(node, entries, value, !customLabels);
            node.on('change', function () { change(this.value); changed(); });
            labelled(container, label, node);
            return node;
        }

        function lineList(container, label, values, change, help) {
            var node = $('<textarea>', {rows: 2}).val((values || []).join('\n'));
            node.on('input', function () {
                change(this.value.split(/\r?\n/).filter(function (line) { return !!line.trim(); }));
                changed();
            });
            labelled(container, label, node, help);
        }

        function fieldName(field) {
            return field.label || field.code || $t('Untitled field');
        }

        function parse(value) {
            var result = value.trim() ? JSON.parse(value) : [];
            if (!validShape(result)) { throw new Error('Invalid configuration'); }
            return result.map(function (field) {
                field.conditions = field.conditions && !Array.isArray(field.conditions) ? field.conditions : {};
                field.options = field.options || [];
                field.enabled = field.enabled !== false;
                field.position = field.position || 'payment';
                field.type = field.type || 'text';
                if (field.type === 'file') { privateFile(field); }
                return field;
            });
        }

        function privateFile(field) {
            flags.slice(2).forEach(function (entry) { field[entry[0]] = false; });
        }

        function unique(base) {
            var code = base.slice(0, 48), counter = 2, suffix;
            while (fields.some(function (field) { return field.code === code; })) {
                suffix = '_' + counter++;
                code = base.slice(0, 48 - suffix.length) + suffix;
            }
            return code;
        }

        function chooseParent(field) {
            return fields.slice(0, fields.indexOf(field)).filter(function (candidate) {
                return choices.concat(['checkbox']).indexOf(candidate.type) !== -1 &&
                    (field.position === 'payment' || candidate.position === 'shipping');
            });
        }

        function checkRule(rule, field, error) {
            if (rule.type === 'payment' && field.position === 'shipping') {
                error('Payment methods are available only on the payment step.');
            }
            if (rule.type === 'parent') {
                var parent = chooseParent(field).find(function (candidate) { return candidate.code === rule.field; });
                if (!parent || !availableChoices(parent).some(function (entry) { return entry[0] === rule.value; })) {
                    error('Choose an earlier field and one of its available values.');
                }
                return;
            }
            if (rule.type === 'minSubtotal' && !/^(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,4})?$/.test(rule.value || '')) {
                error('Enter a valid base currency subtotal.');
            }
            if (rule.type === 'cart' && !cartTypes.concat([['any']]).some(function (entry) { return entry[0] === rule.value; })) {
                error('Choose a cart type.');
            }
            if (rule.type === 'attribute' && !/^[a-z][a-z0-9_]{0,59}$/.test(rule.code || '')) {
                error('Enter a valid product attribute code.');
            }
            if (!Object.hasOwn(lists, rule.type)) { return; }
            var values = rule.values || [], formats = {
                countries: /^[A-Z]{2}$/, shipping: /^[a-zA-Z0-9_.-]+$/, payment: /^[a-zA-Z0-9_.-]+$/,
                groups: /^[0-9]+$/, categories: /^[1-9][0-9]{0,9}$/
            };
            if (!values.length || values.length > 100 || new Set(values).size !== values.length ||
                !values.every(function (value) {
                    return usableText(value, 255, true) && (!formats[rule.type] || formats[rule.type].test(value));
                })) {
                error('Enter 1 to 100 valid and distinct values for each condition.');
            }
        }

        function errors() {
            var result = [], seen = new Set();
            fields.forEach(function (field) {
                function error(message) { result.push(fieldName(field) + ' — ' + $t(message)); }
                if (!/^[a-z][a-z0-9_]{0,47}$/.test(field.code || '') ||
                    ['constructor', 'prototype'].indexOf(field.code) !== -1) {
                    error('Enter a valid field code.');
                }
                if (seen.has(field.code)) { error('Field codes must be unique.'); }
                seen.add(field.code);
                if (!usableText(field.label, 255, true)) { error('Enter a plain-text label of up to 255 characters.'); }
                if (!usableText(field.hint || '', 1000, false) || !usableText(field.placeholder || '', 1000, false)) {
                    error('Help text and placeholders must use at most 1000 plain-text characters.');
                }
                if (!typeLabels.some(function (entry) { return entry[0] === field.type; })) { error('Choose a field type.'); }
                if (!steps.some(function (entry) { return entry[0] === field.position; })) { error('Choose a checkout step.'); }
                if (field.maxLength != null && (!Number.isInteger(field.maxLength) || field.maxLength < 1 || field.maxLength > 2000)) {
                    error('Maximum length must be between 1 and 2000.');
                }
                if (choices.indexOf(field.type) !== -1) {
                    if (!field.options.length || field.options.length > 100) { error('Add 1 to 100 options.'); }
                    if (new Set(field.options.map(function (item) { return item.value; })).size !== field.options.length ||
                        field.options.some(function (item) { return !usableText(item.value, 255, true) || !usableText(item.label, 255, true); })) {
                        error('Every option needs a unique value and a plain-text label.');
                    }
                } else if (field.options.length) {
                    error('Remove the options or choose a field type that uses them.');
                }
                legacyRules(field.conditions).forEach(function (rule) { checkRule(rule, field, error); });
                (field.conditions.rules || []).forEach(function (group) {
                    if (!group.rules.length) { error('Add a condition or remove the empty group.'); }
                    group.rules.forEach(function (rule) { checkRule(rule, field, error); });
                });
            });
            return result;
        }

        function showErrors() {
            var problems = errors(), list = $('<ul>');
            notice.empty().prop('hidden', !problems.length);
            if (problems.length) {
                problems.forEach(function (problem) { list.append($('<li>').text(problem)); });
                notice.append($('<strong>').text($t('Check these settings before saving.')), list);
            }
            return !problems.length;
        }

        function changed() {
            source.value = JSON.stringify(fields);
            $(source).trigger('change');
            if (!notice.prop('hidden')) { showErrors(); }
            drawPreview();
        }

        function addField(code, label, type, step) {
            if (fields.length >= 40) {
                announcement.text($t('A maximum of 40 checkout fields is allowed.'));
                return;
            }
            var field = {code: unique(code), label: $t(label), type: type, position: step,
                enabled: true, required: false, options: [], conditions: {}};
            fields.push(field);
            expanded.set(field, {card: true, rules: false});
            changed();
            render(field, 'label');
        }

        function reorder(field, target, action) {
            var previous = fields.indexOf(field), next = fields.slice(), positions = new Map();
            if (source.disabled || target < 0 || target >= fields.length || previous === target) { return; }
            next.splice(previous, 1);
            next.splice(target, 0, field);
            next.forEach(function (candidate, index) { positions.set(candidate.code, index); });
            if (next.some(function (candidate, index) {
                return parentRules(candidate).some(function (reference) {
                    var parent = reference[0][reference[1]];
                    return positions.has(parent) && positions.get(parent) >= index &&
                        fields.findIndex(function (entry) { return entry.code === parent; }) < fields.indexOf(candidate);
                });
            })) {
                announcement.text($t('Keep the parent field before every field that depends on it.'));
                return;
            }
            fields = next;
            announcement.text($t('%1 moved to position %2 of %3.').replace('%1', fieldName(field))
                .replace('%2', target + 1).replace('%3', fields.length));
            changed();
            render(field, action || 'summary');
        }

        function clearDrop() {
            if (dropMark) { dropMark.removeClass('kcf-drop-before kcf-drop-after'); }
            dropMark = null;
        }

        function bindDrag(card, handle, field) {
            handle.on('dragstart', function (event) {
                if (source.disabled) { event.preventDefault(); return; }
                var transfer = event.originalEvent.dataTransfer;
                transfer.setData('text/plain', field.code || fieldName(field));
                transfer.effectAllowed = 'move';
                transfer.setDragImage(card.find('summary')[0], 20, 16);
                drag = field;
                card.addClass('kcf-dragging');
            }).on('dragend', function () {
                drag = null;
                card.removeClass('kcf-dragging');
                clearDrop();
            });
            card.on('dragover', function (event) {
                if (!drag || drag === field || source.disabled) { return; }
                event.preventDefault();
                event.originalEvent.dataTransfer.dropEffect = 'move';
                var bounds = card.find('summary')[0].getBoundingClientRect(),
                    after = event.originalEvent.clientY >= bounds.top + bounds.height / 2;
                clearDrop();
                dropMark = card.addClass(after ? 'kcf-drop-after' : 'kcf-drop-before');
            }).on('drop', function (event) {
                if (!drag || drag === field || source.disabled) { return; }
                event.preventDefault();
                var origin = fields.indexOf(drag), destination = fields.indexOf(field) +
                    (card.hasClass('kcf-drop-after') ? 1 : 0);
                clearDrop();
                reorder(drag, destination > origin ? destination - 1 : destination);
                drag = null;
                editor.find('.kcf-dragging').removeClass('kcf-dragging');
            });
        }

        function renderOptions(container, field) {
            var list = $('<div>', {'class': 'kcf-options'}), actions = $('<div>', {'class': 'kcf-actions'}),
                add = button('Add option', function () {
                    field.options.push({value: '', label: ''});
                    changed();
                    render(field, 'option-' + (field.options.length - 1));
                }).prop('disabled', field.options.length >= 100).attr('data-kcf-focus', 'add-option');
            field.options.forEach(function (item, index) {
                var row = $('<div>', {'class': 'kcf-option-row'});
                input(row, 'Option label', item.label, function (value) { item.label = value; }, {maxlength: 255});
                input(row, 'Stored value', item.value, function (value) { item.value = value; }, {maxlength: 255})
                    .attr('data-kcf-focus', 'option-' + index);
                row.append(button('Remove option', function () {
                    field.options.splice(index, 1);
                    changed();
                    render(field, 'add-option');
                }, 'kcf-icon-button', '×'));
                list.append(row);
            });
            container.append(list, actions.append(add));
        }

        function renderRuleControls(container, rule, field, commit, focus) {
            var type = rule.type, parent, parentEntries, valueEntries;
            if (type === 'parent') {
                var parents = chooseParent(field);
                parent = parents.find(function (candidate) { return candidate.code === rule.field; });
                parentEntries = [['', $t('Choose a field')]].concat(parents.map(function (candidate) {
                    return [candidate.code, fieldName(candidate) + ' (' + candidate.code + ')'];
                }));
                if (rule.field && !parent) { parentEntries.push([rule.field, rule.field]); }
                select(container, 'Parent field', rule.field, parentEntries, function (value) {
                    rule.field = value;
                    rule.value = '';
                    commit();
                    render(field, focus);
                }, true).attr('data-kcf-focus', focus);
                valueEntries = [['', $t('Choose a value')]].concat(availableChoices(parent));
                if (rule.value && !valueEntries.some(function (entry) { return entry[0] === rule.value; })) {
                    valueEntries.push([rule.value, rule.value]);
                }
                select(container, 'Parent value', rule.value, valueEntries, function (value) {
                    rule.value = value;
                    commit();
                }, true);
                return;
            }
            if (type === 'cart') {
                select(container, 'Cart type', rule.value, [['any', 'Any']].concat(cartTypes), function (value) {
                    rule.value = value;
                    commit();
                });
                return;
            }
            if (type === 'minSubtotal') {
                input(container, 'Minimum subtotal', rule.value, function (value) {
                    rule.value = value;
                    commit();
                }, {inputmode: 'decimal'}, 'Amount in the store base currency.');
                return;
            }
            if (type === 'attribute') {
                input(container, 'Attribute code', rule.code, function (value) {
                    rule.code = value;
                    commit();
                }, {maxlength: 60}, 'The exact product attribute code, such as color.');
            }
            lineList(container, 'Values (one per line)', rule.values, function (values) {
                rule.values = values;
                commit();
            }, lists[type]);
        }

        function renderRules(field) {
            var rules = $('<details>', {'class': 'kcf-rules'}).prop('open', expanded.get(field).rules),
                conditions = field.conditions, groups = conditions.rules || [], legacy = legacyRules(conditions),
                summary = $('<summary>', {'data-kcf-focus': 'rules'}).text($t('Display conditions'));
            rules.append(summary);
            rules.on('toggle', function () {
                if (expanded.has(field)) { expanded.get(field).rules = this.open; }
            });
            if (legacy.length) {
                var legacySection = $('<div>', {'class': 'kcf-rule-group'}).append($('<h4>').text($t('Always require all existing conditions')));
                legacy.forEach(function (rule, index) {
                    var row = $('<div>', {'class': 'kcf-rule-row'}), type = rule.type,
                        label = ruleTypes.find(function (entry) { return entry[0] === type; })[1];
                    row.append($('<strong>').text($t(label)));
                    renderRuleControls(row, rule, field, function () {
                        if (type === 'parent') {
                            conditions.parent = rule.field;
                            conditions.equals = rule.value;
                        } else {
                            conditions[type] = rule.values || rule.value;
                        }
                    }, 'legacy-' + index);
                    row.append(button('Remove condition', function () {
                        if (type === 'parent') { delete conditions.equals; }
                        delete conditions[type];
                        changed();
                        render(field, 'rules');
                    }, 'kcf-icon-button', '×'));
                    legacySection.append(row);
                });
                rules.append(legacySection);
            }
            if (groups.length > 1) {
                select(rules, 'How groups combine', conditions.match || 'all', matches, function (value) {
                    conditions.match = value;
                });
            }
            if (!legacy.length && !groups.length) {
                rules.append($('<p>', {'class': 'kcf-note'}).text($t('This field appears whenever its checkout step is available.')));
            } else {
                rules.append($('<p>', {'class': 'kcf-note'}).text(
                    $t('Each condition matches any of its listed values. Use separate conditions to require multiple matches.')
                ));
            }
            groups.forEach(function (group, index) {
                var box = $('<div>', {'class': 'kcf-rule-group'}), header = $('<div>', {'class': 'kcf-rule-header'}),
                    action = 'add-rule-' + index;
                header.append($('<h4>').text($t('Group %1').replace('%1', index + 1)), button('Remove group', function () {
                    groups.splice(index, 1);
                    if (!groups.length) {
                        delete conditions.rules;
                        delete conditions.match;
                    }
                    changed();
                    render(field, 'add-group');
                }, 'kcf-icon-button', '×'));
                box.append(header);
                select(box, 'How conditions combine in this group', group.match, matches, function (value) {
                    group.match = value;
                });
                group.rules.forEach(function (rule, ruleIndex) {
                    var row = $('<div>', {'class': 'kcf-rule-row'}), selector = 'rule-' + index + '-' + ruleIndex,
                        allowed = ruleTypes.filter(function (entry) {
                            return entry[0] !== 'payment' || field.position === 'payment' || rule.type === 'payment';
                        });
                    select(row, 'Condition', rule.type, allowed, function (value) {
                        group.rules[ruleIndex] = newRule(value);
                        render(field, selector);
                    }).attr('data-kcf-focus', selector);
                    renderRuleControls(row, rule, field, function () {}, selector + '-parent');
                    row.append(button('Remove condition', function () {
                        group.rules.splice(ruleIndex, 1);
                        changed();
                        render(field, action);
                    }, 'kcf-icon-button', '×'));
                    box.append(row);
                });
                box.append(button('Add condition', function () {
                    group.rules.push(newRule('countries'));
                    changed();
                    render(field, 'rule-' + index + '-' + (group.rules.length - 1));
                }).attr('data-kcf-focus', action).prop('disabled', group.rules.length >= 12));
                rules.append(box);
            });
            rules.append(button('Add condition group', function () {
                conditions.match = conditions.match || 'all';
                conditions.rules = groups;
                groups.push({match: 'all', rules: [newRule('countries')]});
                changed();
                render(field, 'rule-' + (groups.length - 1) + '-0');
            }).attr('data-kcf-focus', 'add-group').prop('disabled', groups.length >= 12));
            return rules;
        }

        function newRule(type) {
            var rule = {type: type};
            if (Object.hasOwn(lists, type)) { rule.values = []; }
            if (type === 'attribute') { rule.code = ''; }
            if (type === 'parent') { rule.field = ''; rule.value = ''; }
            if (type === 'cart') { rule.value = 'physical'; }
            if (type === 'minSubtotal') { rule.value = ''; }
            return rule;
        }

        function renderCard(field, index) {
            var card = $('<section>', {'class': 'kcf-card'}).data('field', field),
                header = $('<div>', {'class': 'kcf-card-header'}),
                handle = $('<span>', {'class': 'kcf-drag-handle', 'aria-hidden': 'true', title: $t('Drag to reorder')}).text('⠿'),
                details = $('<details>', {'class': 'kcf-card-details'}),
                summary = $('<summary>', {'data-kcf-focus': 'summary'}),
                label = $('<strong>').text(fieldName(field)), meta = $('<span>', {'class': 'kcf-card-meta'}),
                order = $('<div>', {'class': 'kcf-card-order'}), body = $('<div>', {'class': 'kcf-card-body'}),
                actions = $('<div>', {'class': 'kcf-actions'}), grid = $('<div>', {'class': 'kcf-grid'}),
                flagRow = $('<div>', {'class': 'kcf-flags'}), previousCode = field.code;

            if (!expanded.has(field)) { expanded.set(field, {card: false, rules: false}); }
            details.prop('open', expanded.get(field).card).on('toggle', function () {
                if (expanded.has(field)) { expanded.get(field).card = this.open; }
            });
            function refreshCard() {
                var type = typeLabels.find(function (entry) { return entry[0] === field.type; }),
                    step = steps.find(function (entry) { return entry[0] === field.position; });
                label.text(fieldName(field));
                var details = [$t(type ? type[1] : 'Unknown type'), $t(step ? step[1] : 'Unknown step')];
                if (!field.enabled) { details.push($t('Disabled')); }
                meta.text(details.join(' · '));
                card.toggleClass('kcf-card-disabled', !field.enabled);
            }
            refreshCard();
            summary.append(label, meta);
            details.append(summary, body);
            order.append(button('Move field up', function () { reorder(field, index - 1, 'up'); }, 'kcf-icon-button', '↑')
                .attr({'data-kcf-focus': 'up', 'aria-label': $t('Move %1 up').replace('%1', fieldName(field))})
                .prop('disabled', index === 0));
            order.append(button('Move field down', function () { reorder(field, index + 1, 'down'); }, 'kcf-icon-button', '↓')
                .attr({'data-kcf-focus': 'down', 'aria-label': $t('Move %1 down').replace('%1', fieldName(field))})
                .prop('disabled', index === fields.length - 1));
            header.append(handle, order);
            card.append(header, details);
            bindDrag(card, handle, field);

            input(grid, 'Label', field.label, function (value) { field.label = value; refreshCard(); }, {maxlength: 255})
                .attr('data-kcf-focus', 'label');
            input(grid, 'Field code', field.code, function (value) { field.code = value; }, {maxlength: 48},
                'Start with a lowercase letter. Use lowercase letters, numbers and underscores.')
                .on('change', function () {
                    if (previousCode && previousCode !== field.code &&
                        /^[a-z][a-z0-9_]{0,47}$/.test(field.code) &&
                        !fields.some(function (item) { return item !== field && item.code === field.code; })) {
                        fields.forEach(function (item) {
                            parentRules(item).forEach(function (ref) {
                                if (ref[0][ref[1]] === previousCode) { ref[0][ref[1]] = field.code; }
                            });
                        });
                        previousCode = field.code;
                        changed();
                    }
                });
            select(grid, 'Type', field.type, typeLabels, function (value) {
                if (value === 'textarea' && field.maxLength === 255) { delete field.maxLength; }
                if (field.type === 'textarea' && value !== 'textarea' && field.maxLength === 1000) { delete field.maxLength; }
                field.type = value;
                if (choices.indexOf(value) === -1) { field.options = []; }
                if (value === 'file') { privateFile(field); }
                render(field, 'type');
            }).attr('data-kcf-focus', 'type');
            select(grid, 'Checkout step', field.position, steps, function (value) {
                field.position = value;
                render(field, 'step');
            }).attr('data-kcf-focus', 'step');
            if (['checkbox', 'radio', 'select', 'multiselect', 'date', 'file'].indexOf(field.type) === -1) {
                input(grid, 'Placeholder', field.placeholder, function (value) { field.placeholder = value; }, {maxlength: 1000});
            }
            input(grid, 'Help text', field.hint, function (value) { field.hint = value; }, {maxlength: 1000});
            if (['text', 'textarea', 'email', 'tel', 'number'].indexOf(field.type) !== -1) {
                input(grid, 'Maximum length', field.maxLength, function (value) {
                    if (value === '') { delete field.maxLength; } else { field.maxLength = Number(value); }
                }, {type: 'number', min: 1, max: 2000, placeholder: field.type === 'textarea' ? 1000 : 255});
            }
            body.append(grid);
            if (choices.indexOf(field.type) !== -1) { renderOptions(body, field); }

            flags.forEach(function (entry, flagIndex) {
                if (field.type === 'file' && flagIndex >= 2) { return; }
                var checkbox = $('<input>', {type: 'checkbox'}).prop('checked', !!field[entry[0]]);
                checkbox.on('change', function () { field[entry[0]] = this.checked; refreshCard(); changed(); });
                flagRow.append($('<label>').append(checkbox, document.createTextNode(' ' + $t(entry[1]))));
            });
            if (field.type !== 'file') {
                body.append($('<p>', {'class': 'kcf-sharing-label'}).text($t('Also show answers in selected channels.')));
            } else {
                body.append($('<p>', {'class': 'kcf-sharing-label'}).text($t('Staff can download attachments from the order in Admin.')));
            }
            body.append(flagRow, renderRules(field));
            actions.append(button('Duplicate', function () {
                if (fields.length >= 40) { return; }
                var copy = JSON.parse(JSON.stringify(field));
                copy.code = unique((field.code || 'field') + '_copy');
                fields.splice(index + 1, 0, copy);
                expanded.set(copy, {card: true, rules: false});
                changed();
                render(copy, 'label');
            }).prop('disabled', fields.length >= 40));
            actions.append(button('Remove field', function () {
                if (!window.confirm($t('Remove %1?').replace('%1', fieldName(field)))) { return; }
                fields.splice(index, 1);
                expanded.delete(field);
                previewValues.delete(field);
                changed();
                render(fields[Math.min(index, fields.length - 1)], 'summary');
                if (!fields.length) { addButton.trigger('focus'); }
            }, 'kcf-remove'));
            body.append(actions);
            return card;
        }

        function render(focusField, focusControl) {
            editor.empty();
            fields.forEach(function (field, index) {
                var card = renderCard(field, index);
                editor.append(card);
                if (field === focusField) {
                    var control = card.find('[data-kcf-focus="' + focusControl + '"]');
                    card.data('focus-target', control.length && !control.prop('disabled') ? control :
                        card.find('[data-kcf-focus="summary"]'));
                }
            });
            if (!fields.length) {
                editor.append($('<p>', {'class': 'kcf-empty'}).text($t('Add a field to start building the checkout form.')));
            }
            syncDisabled();
            editor.children().each(function () {
                var control = $(this).data('focus-target');
                if (control) { control.trigger('focus'); $(this).removeData('focus-target'); }
            });
        }

        function compare(match, items, test) {
            return match === 'any' ? items.some(test) : items.every(test);
        }

        function previewVisibility() {
            var active = Object.create(null);
            function test(rule) {
                if (rule.type === 'parent') {
                    return [].concat(active[rule.field] || []).indexOf(rule.value) !== -1;
                }
                if (rule.type === 'cart') { return rule.value === 'any' || previewContext.cart === rule.value; }
                if (rule.type === 'minSubtotal') { return Number(previewContext.minSubtotal || 0) >= Number(rule.value); }
                var values = rule.type === 'attribute' ? attributes[rule.code] : previewContext[rule.type];
                if (rule.type === 'shipping' && previewContext.cart === 'virtual') { return false; }
                return (rule.values || []).some(function (value) {
                    return [].concat(values || []).indexOf(value) !== -1;
                });
            }

            var counts = {shipping: 0, payment: 0}, virtual = previewContext.cart === 'virtual';
            previewRows.forEach(function (entry) {
                var field = entry.field, conditions = field.conditions, position = virtual ? 'payment' : field.position,
                    visible = field.enabled && legacyRules(conditions).every(test) &&
                        (!conditions.rules || compare(conditions.match, conditions.rules, function (group) {
                            return group.rules.length && compare(group.match, group.rules, test);
                        }));
                entry.row.prop('hidden', !visible);
                if (visible) {
                    active[field.code] = previewValues.get(field);
                    counts[position]++;
                }
            });
            steps.forEach(function (entry) {
                var position = entry[0];
                previewStages[position].section.prop('hidden', virtual && position === 'shipping');
                previewStages[position].empty.prop('hidden', counts[position] > 0);
            });
        }

        function previewScenario(contextBox) {
            var distinct = Object.create(null), usedAttributes = Object.create(null), hasSubtotal = false;
            function collect(rule) {
                if (rule.type === 'minSubtotal') { hasSubtotal = true; }
                if (rule.type === 'attribute' && rule.code) {
                    usedAttributes[rule.code] = (usedAttributes[rule.code] || []).concat(rule.values || []);
                } else if (Object.hasOwn(lists, rule.type) && rule.type !== 'attribute') {
                    distinct[rule.type] = (distinct[rule.type] || []).concat(rule.values || []);
                }
            }
            fields.filter(function (field) { return field.enabled; }).forEach(function (field) {
                legacyRules(field.conditions).forEach(collect);
                (field.conditions.rules || []).forEach(function (group) { group.rules.forEach(collect); });
            });
            var picker = $('<select>');
            setOptions(picker, cartTypes, previewContext.cart);
            picker.on('change', function () {
                previewContext.cart = this.value;
                drawPreview();
                contextBox.find('select').first().trigger('focus');
            });
            labelled(contextBox, 'Cart type', picker);
            function addPicker(label, values, state, key, multiple) {
                var node = $('<select>').prop('multiple', multiple),
                    uniqueValues = Array.from(new Set(values));
                if (!multiple) { option(node, '', $t('Unspecified')); }
                uniqueValues.forEach(function (value) { option(node, value, value); });
                state[key] = multiple ? (state[key] || []).filter(function (value) {
                    return uniqueValues.indexOf(value) !== -1;
                }) : (uniqueValues.indexOf(state[key]) !== -1 ? state[key] : '');
                node.val(state[key]).on('change', function () { state[key] = node.val(); previewVisibility(); });
                labelled(contextBox, label, node);
            }
            ruleTypes.forEach(function (entry) {
                var type = entry[0], values = distinct[type];
                if (values && values.length && (type !== 'shipping' || previewContext.cart !== 'virtual')) {
                    addPicker(entry[1], values, previewContext, type, ['categories', 'skus'].indexOf(type) !== -1);
                }
            });
            Object.keys(usedAttributes).forEach(function (code) {
                addPicker(code, usedAttributes[code], attributes, code, true);
            });
            if (hasSubtotal) {
                var subtotal = $('<input>', {type: 'number', min: 0, step: 'any'}).val(previewContext.minSubtotal || '');
                subtotal.on('input', function () { previewContext.minSubtotal = this.value; previewVisibility(); });
                labelled(contextBox, 'Subtotal (base currency)', subtotal);
            }
        }

        function previewControl(field, index) {
            var value = previewValues.get(field), type = field.type, options = availableChoices(field), control,
                id = element.id + '-preview-' + index, hint = field.hint ? id + '-hint' : null,
                row = $('<div>', {'class': 'kcf-preview-field'}), label = $('<label>', {'for': id}).text(fieldName(field));

            if (field.required) { label.append($('<span>', {'class': 'kcf-required', 'aria-hidden': 'true'}).text(' *')); }
            if (type === 'radio') {
                control = $('<fieldset>', {'class': 'kcf-preview-radio'});
                control.append($('<legend>').append(label.contents()));
                options.forEach(function (entry, optionIndex) {
                    var radio = $('<input>', {type: 'radio', id: id + '-' + optionIndex, name: id,
                        'aria-describedby': hint}).attr('form', id + '-preview-only').val(entry[0])
                        .prop('checked', entry[0] === value);
                    radio.on('change', function () {
                        previewValues.set(field, this.value);
                        previewVisibility();
                    });
                    control.append($('<label>').append(radio, document.createTextNode(' ' + entry[1])));
                });
                row.append(control);
            } else {
                if (type === 'select' || type === 'multiselect') {
                    control = $('<select>', {id: id}).prop('multiple', type === 'multiselect');
                    if (type === 'select') { option(control, '', $t('Please select an option')); }
                    setOptions(control, options, value, false);
                } else if (type === 'file') {
                    control = $('<input>', {id: id, type: 'file'});
                } else if (type === 'textarea') {
                    control = $('<textarea>', {id: id, rows: 3, placeholder: field.placeholder}).val(value);
                } else {
                    control = $('<input>', {id: id, type: type, placeholder: field.placeholder}).val(value);
                    if (type === 'number') { control.attr('step', 'any'); }
                }
                control.attr('form', id + '-preview-only').prop('checked', type === 'checkbox' && value === '1');
                control.on('input change', function () {
                    previewValues.set(field, type === 'checkbox' ? (this.checked ? '1' : '') : control.val());
                    previewVisibility();
                });
                if (type === 'checkbox') {
                    label.prepend(control, document.createTextNode(' '));
                    row.append(label);
                } else {
                    row.append(label, control);
                }
            }
            control.attr({'aria-describedby': hint, 'aria-required': field.required ? 'true' : null});
            if (field.hint) { row.append($('<small>', {id: hint}).text(field.hint)); }
            return row;
        }

        function drawPreview() {
            if (!preview) { return; }
            scenario.empty();
            previewScenario(scenario);
            preview.empty();
            previewRows = [];
            previewStages = {};
            preview.append($('<h4>', {'class': 'kcf-preview-title'}).text(title && title.value.trim() || $t('Additional order details')));
            steps.forEach(function (entry) {
                var section = $('<section>', {'class': 'kcf-preview-stage'}), empty = $('<p>', {'class': 'kcf-note'})
                    .text($t('No fields match this scenario.'));
                section.append($('<h5>').text($t(entry[1])), empty);
                preview.append(section);
                previewStages[entry[0]] = {section: section, empty: empty};
            });
            fields.forEach(function (field, index) {
                if (!field.enabled || !steps.some(function (entry) { return entry[0] === field.position; }) ||
                    !typeLabels.some(function (entry) { return entry[0] === field.type; })) { return; }
                var position = previewContext.cart === 'virtual' ? 'payment' : field.position,
                    row = previewControl(field, index);
                previewStages[position].section.append(row);
                previewRows.push({field: field, row: row});
            });
            previewVisibility();
        }

        function syncDisabled() {
            panel.prop('disabled', source.disabled);
            editor.find('.kcf-drag-handle').attr('draggable', !source.disabled);
            root.find('.kcf-inherited').prop('hidden', !source.disabled);
            addButton.prop('disabled', fields.length >= 40);
        }

        function checkSave(event) {
            if (!source.disabled && !showErrors()) {
                event.preventDefault();
                notice.trigger('focus');
            }
        }

        try {
            fields = parse(source.value);
        } catch (error) {
            root.append($('<p>', {'class': 'message message-error'}).text(
                $t('The saved JSON could not be opened. Correct it in the text area before using the builder.')
            ));
            return;
        }

        $(source).hide();
        previewContext.cart = 'physical';
        panel = $('<fieldset>', {'class': 'kcf-builder', 'aria-label': $t('Checkout field builder')});
        var toolbar = $('<div>', {'class': 'kcf-toolbar'}), contextBox = $('<details>', {'class': 'kcf-preview-context'}),
            columns = $('<div>', {'class': 'kcf-columns'}), canvas = $('<div>', {'class': 'kcf-canvas'}),
            previewPanel = $('<aside>', {'class': 'kcf-preview'});
        starter = $('<select>', {'aria-label': $t('Starter field')});
        setOptions(starter, [['', 'Choose a starter']].concat(Object.keys(starters).map(function (key) {
            return [key, starters[key][0]];
        })), '');
        addButton = button('Add field', function () { addField('new_field', 'New field', 'text', 'payment'); }, 'action-primary');
        var starterButton = button('Add starter', function () {
            var key = starter.val();
            if (starters[key]) {
                addField(key, starters[key][0], starters[key][1], starters[key][2]);
                starter.val('').trigger('change');
            }
        }).prop('disabled', true);
        starter.on('change', function () { starterButton.prop('disabled', !this.value); });
        toolbar.append(addButton, $('<div>', {'class': 'kcf-toolbar-starter'}).append(starter, starterButton),
            button('Import / export JSON', function () {
                raw.val(JSON.stringify(fields, null, 2)).prop('hidden', false).trigger('focus');
                rawActions.prop('hidden', false);
            }, 'kcf-link-button'));

        raw = $('<textarea>', {'class': 'kcf-json', rows: 8, 'aria-label': $t('JSON import and export'), hidden: true});
        rawActions = $('<div>', {'class': 'kcf-actions', hidden: true});
        rawActions.append(button('Apply JSON', function () {
            var parsed;
            try {
                parsed = parse(raw.val());
            } catch (error) {
                notice.text($t('Enter a valid JSON array of up to 40 checkout field objects.')).prop('hidden', false);
                raw.trigger('focus');
                return;
            }
            if (!window.confirm($t('Replace the checkout fields with this configuration?'))) { return; }
            fields = parsed;
            expanded.clear();
            previewValues.clear();
            raw.prop('hidden', true);
            rawActions.prop('hidden', true);
            changed();
            render();
            addButton.trigger('focus');
        }), button('Close JSON editor', function () {
            raw.prop('hidden', true);
            rawActions.prop('hidden', true);
            showErrors();
            toolbar.find('.kcf-link-button').trigger('focus');
        }));
        notice = $('<div>', {'class': 'kcf-error', role: 'alert', tabindex: '-1', hidden: true});
        announcement = $('<div>', {'class': 'kcf-visually-hidden', role: 'status', 'aria-atomic': 'true'});
        editor = $('<div>', {'class': 'kcf-fields'});
        scenario = $('<div>', {'class': 'kcf-scenario'});
        contextBox.append($('<summary>').text($t('Preview conditions')), scenario);
        preview = $('<div>', {'class': 'kcf-preview-content'});
        previewPanel.append($('<h3>').text($t('Shopper preview')), contextBox, preview);
        canvas.append($('<h3>').text($t('Checkout fields')),
            $('<p>', {'class': 'kcf-reorder-help'}).text($t('Drag the handle or use the move buttons to change the order.')),
            editor);
        panel.append(toolbar, raw, rawActions, notice, announcement, columns.append(canvas, previewPanel));
        root.append($('<p>', {'class': 'kcf-inherited', hidden: true}).text(
            $t('This scope inherits its fields. Clear the inheritance checkbox to edit.')
        ), panel);
        render();
        drawPreview();
        $(source.form).on('beforeSubmit.kcfBuilder', checkSave);
        source.form.addEventListener('submit', checkSave, true);
        if (title) { $(title).on('input change', drawPreview); }
        new MutationObserver(syncDisabled).observe(source, {attributes: true, attributeFilter: ['disabled']});
        $(source).closest('tr').find('input[type=checkbox]').on('change', function () {
            window.setTimeout(syncDisabled, 0);
        });
    };
});
