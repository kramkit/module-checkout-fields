/* global hyvaCheckout, hyva, Magewire */
(() => {
    'use strict';

    const selector = '[data-kramkit-hyva-fields]';
    const views = new WeakMap();
    const pending = new Map();
    const uploads = new Set();
    let queue = Promise.resolve();
    let timer;
    let loaded = false;

    function roots() {
        return Array.from(document.querySelectorAll(selector));
    }

    function element(tag, attributes = {}, content = '') {
        const node = document.createElement(tag);
        Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
        node.textContent = content;
        return node;
    }

    async function post(url, data, fallback) {
        data.set('form_key', hyva.getFormKey());
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            body: data
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.success) {
            throw new Error(result?.message || fallback);
        }
        return result;
    }

    function alert(root, message, focus = false) {
        const error = root.querySelector('[data-kramkit-hyva-error]');
        error.textContent = message;
        error.hidden = !message;
        if (focus) {
            root.hidden = false;
            error.focus();
        }
    }

    function edit(root, code, value, file = '') {
        pending.set(code, {position: root.dataset.kramkitHyvaFields, value, file});
        alert(root, '');
        schedule();
    }

    function control(root, field) {
        const id = 'kramkit-hyva-field-' + field.code;
        const radio = field.type === 'radio';
        const row = element(radio ? 'fieldset' : 'div', {class: 'space-y-2'});
        const title = element(radio ? 'legend' : 'label', {class: 'block font-medium'}, field.label);
        const error = element('p', {id: id + '-error', class: 'text-red-700', role: 'alert'});
        const description = [];
        const inputs = [];
        let fileStatus;
        let removeFile;
        error.hidden = true;
        if (!radio) {
            title.htmlFor = id;
        }
        if (field.required) {
            title.append(element('span', {'aria-hidden': 'true'}, ' *'));
        }
        row.append(title);
        if (field.hint) {
            description.push(id + '-hint');
        }
        description.push(error.id);

        const register = (input, parent = row) => {
            input.id = inputs.length ? id + '-' + inputs.length : id;
            input.name = id;
            input.required = field.required && field.type !== 'file';
            input.setAttribute('aria-describedby', description.join(' '));
            inputs.push(input);
            parent.append(input);
        };
        const choice = {class: 'form-select w-full'};
        const text = {class: 'form-input w-full'};
        if (radio) {
            field.options.forEach(option => {
                const label = element('label', {class: 'flex items-center gap-2'});
                register(element('input', {type: 'radio', class: 'form-radio', value: option.value}), label);
                label.append(document.createTextNode(option.label));
                row.append(label);
            });
        } else if (field.type === 'select' || field.type === 'multiselect') {
            const select = element('select', choice);
            select.multiple = field.type === 'multiselect';
            if (!select.multiple) {
                select.append(element('option', {value: ''}, field.placeholder || root.dataset.select));
            }
            field.options.forEach(option => select.append(element('option', {value: option.value}, option.label)));
            register(select);
        } else if (field.type === 'checkbox') {
            register(element('input', {type: 'checkbox', class: 'form-checkbox', value: '1'}));
        } else if (field.type === 'file') {
            register(element('input', {type: 'file', accept: '.jpg,.jpeg,.png,.txt'}));
            fileStatus = element('span', {'aria-live': 'polite', class: 'block'});
            removeFile = element('button', {type: 'button', class: 'underline'}, root.dataset.removeFile);
            removeFile.addEventListener('click', () => {
                edit(root, field.code, '');
                fileStatus.textContent = '';
                removeFile.hidden = true;
            });
            row.append(fileStatus, removeFile);
        } else {
            const input = field.type === 'textarea'
                ? element('textarea', {class: 'form-textarea w-full', rows: '3'})
                : element('input', {...text, type: field.type === 'number' ? 'text' : field.type});
            if (field.type === 'number') {
                input.inputMode = 'decimal';
            }
            if (input.type !== 'date') {
                input.maxLength = field.maxLength;
                input.placeholder = field.placeholder;
            }
            register(input);
        }
        if (field.hint) {
            row.append(element('p', {id: id + '-hint', class: 'text-sm'}, field.hint));
        }
        row.append(error);

        const first = inputs[0];
        const value = () => {
            if (radio) {
                return inputs.find(input => input.checked)?.value || '';
            }
            if (first.multiple) {
                return Array.from(first.selectedOptions, option => option.value);
            }
            return first.type === 'checkbox' ? (first.checked ? '1' : '') : first.value;
        };
        if (fileStatus) {
            first.addEventListener('change', () => {
                const chosen = first.files[0];
                if (!chosen) {
                    return;
                }
                if (chosen.size > 2 * 1024 * 1024) {
                    alert(root, root.dataset.uploadLimit);
                    first.value = '';
                    return;
                }
                const data = new FormData();
                data.set('file', chosen);
                data.set('code', field.code);
                first.disabled = true;
                removeFile.disabled = true;
                const upload = post(root.dataset.uploadUrl, data, root.dataset.uploadError)
                    .then(result => edit(root, field.code, result.token, result.name))
                    .catch(exception => alert(root, exception.message))
                    .finally(() => {
                        uploads.delete(upload);
                        first.value = '';
                        first.disabled = false;
                        removeFile.disabled = false;
                    });
                uploads.add(upload);
            });
        } else {
            row.addEventListener('input', () => edit(root, field.code, value()));
            row.addEventListener('change', () => edit(root, field.code, value()));
        }

        return {
            row,
            inputs,
            setValue(answer, file, invalid) {
                if (fileStatus) {
                    fileStatus.textContent = file;
                    removeFile.hidden = !file;
                } else if (radio || first.type === 'checkbox') {
                    inputs.forEach(input => { input.checked = input.value === answer; });
                } else if (first.multiple) {
                    const values = Array.isArray(answer) ? answer : [];
                    Array.from(first.options).forEach(option => { option.selected = values.includes(option.value); });
                } else if (first.value !== (answer || '')) {
                    first.value = answer || '';
                }
                error.textContent = invalid || '';
                error.hidden = !invalid;
                inputs.forEach(input => input.setAttribute('aria-invalid', invalid ? 'true' : 'false'));
            }
        };
    }

    function render(root, data, positions, validate) {
        const position = root.dataset.kramkitHyvaFields;
        const previous = views.get(root);
        const fields = data.fields.filter(field => position !== 'final' ? field.position === position :
            !positions.includes(field.position) && (data.errors[field.code] || previous?.controls.has(field.code)));
        const signature = JSON.stringify(fields);
        let controls = previous?.controls;
        if (!previous || previous.signature !== signature) {
            controls = new Map(fields.map(field => [field.code, control(root, field)]));
            root.querySelector('[data-kramkit-hyva-controls]').replaceChildren(
                ...Array.from(controls.values(), current => current.row)
            );
            views.set(root, {signature, controls});
        }
        controls.forEach((current, code) => {
            const edited = pending.get(code);
            current.setValue(
                edited?.value ?? data.values[code],
                edited?.file ?? data.files[code] ?? '',
                validate ? data.errors[code] : null
            );
        });
        root.querySelector('h3').textContent = data.title;
        root.hidden = !fields.length;
    }

    function exchange(validate = false) {
        const task = async () => {
            const active = roots();
            if (!active.length) {
                return true;
            }
            if (validate) {
                await Promise.all(uploads);
            }
            const positions = active.map(root => root.dataset.kramkitHyvaFields);
            const final = positions.includes('final');
            const patch = Array.from(pending).filter(([, edit]) => final || positions.includes(edit.position));
            const data = new FormData();
            data.set('answers', JSON.stringify(Object.fromEntries(patch.map(([code, edit]) => [code, edit.value]))));
            if (validate || final) {
                data.set('validate', final ? 'shipping,payment' : positions.join(','));
            }
            try {
                const result = await post(active[0].dataset.saveUrl, data, active[0].dataset.saveError);
                patch.forEach(([code, edit]) => {
                    if (pending.get(code) === edit) {
                        pending.delete(code);
                    }
                });
                active.filter(root => root.isConnected).forEach(root => {
                    render(root, result, positions, validate);
                    if (validate) {
                        alert(root, '');
                    }
                });
                if (validate) {
                    const invalid = active.map(root => root.querySelector('[aria-invalid="true"]')).find(Boolean);
                    if (invalid) {
                        invalid.focus();
                        return false;
                    }
                }
                return true;
            } catch (exception) {
                if (validate || !views.has(active[0])) {
                    alert(active[0], exception.message, validate);
                    active[0].hidden = false;
                }
                return false;
            }
        };
        queue = queue.then(task, task);
        return queue;
    }

    function schedule() {
        clearTimeout(timer);
        timer = setTimeout(() => exchange(), 200);
    }

    function activate() {
        if (!roots().length || typeof hyvaCheckout === 'undefined') {
            return;
        }
        hyvaCheckout.validation.register('kramkit-checkout-fields', () => {
            clearTimeout(timer);
            return exchange(true);
        });
        schedule();
    }

    window.addEventListener('checkout:step:loaded', activate);
    window.addEventListener('private-content-loaded', schedule);
    window.addEventListener('magewire:available', () => {
        if (loaded) {
            return;
        }
        loaded = true;
        [
            'shipping_address_saved', 'shipping_address_activated', 'shipping_method_selected',
            'billing_address_saved', 'billing_address_activated', 'payment_method_selected',
            'coupon_code_applied', 'coupon_code_revoked'
        ].forEach(event => Magewire.on(event, schedule));
    });
    document.addEventListener('DOMContentLoaded', activate);
    window.addEventListener('pageshow', event => {
        if (event.persisted) {
            activate();
        }
    });
})();
