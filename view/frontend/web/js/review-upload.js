(function () {
    'use strict';

    document.addEventListener('change', async function (event) {
        const input = event.target, holder = input.closest('[data-kk-upload]');
        if (!holder || input.type !== 'file' || !input.files[0]) {
            return;
        }
        const file = input.files[0], data = new FormData(), token = holder.querySelector('input[type=hidden]'),
            message = holder.querySelector('[role=status]'), remove = holder.querySelector('button');
        token.value = '';
        remove.hidden = true;
        message.textContent = '';
        input.disabled = true;
        holder.setAttribute('aria-busy', 'true');
        try {
            data.append('form_key', input.form.elements.form_key.value);
            data.append('code', holder.dataset.code);
            data.append('file', file);
            const response = await fetch(holder.dataset.kkUpload, {method: 'POST', body: data});
            const result = await response.json();
            if (result.success) {
                token.value = result.token;
                message.textContent = result.name;
                remove.hidden = false;
            } else {
                message.textContent = result.message || holder.dataset.error;
            }
        } catch (error) {
            message.textContent = holder.dataset.error;
        } finally {
            input.disabled = false;
            input.value = '';
            holder.removeAttribute('aria-busy');
        }
    });
    document.addEventListener('click', function (event) {
        const button = event.target.closest('[data-kk-upload] button');
        if (button) {
            button.parentNode.querySelector('input[type=hidden]').value = '';
            button.parentNode.querySelector('[role=status]').textContent = '';
            button.hidden = true;
        }
    });
    document.addEventListener('submit', function (event) {
        if (event.target.querySelector('[data-kk-upload][aria-busy]')) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);
}());
