define(['uiComponent', 'KramKit_CheckoutFields/js/model/fields', 'mage/url', 'mage/translate'],
    function (Component, model, url, $t) {
        'use strict';

        return Component.extend({
            defaults: {template: 'KramKit_CheckoutFields/fields', position: ''},
            initialize: function () {
                this._super();
                this.title = model.title;
                this.fields = model.fields.filter(function (field) {
                    return field.definition.position === this.position;
                }, this);
                this.isVisible = model.visible;
                return this;
            },
            remove: function (field) {
                var input = document.getElementById(field.id);
                if (input) {
                    input.value = '';
                }
                field.fileName('');
                field.value('');
                field.error('');
            },
            upload: function (field, event) {
                var input = event.target, file = input.files[0], data = new FormData(),
                    failure = $t('The file could not be uploaded. Try again.');

                if (!file || field.uploading()) {
                    return;
                }
                field.uploading(true);
                field.error('');
                field.value('');
                field.fileName('');
                data.append('file', file);
                data.append('code', field.definition.code);
                data.append('form_key', window.checkoutConfig.formKey);
                return fetch(url.build('kramkitfields/file/upload'), {
                    method: 'POST', body: data, credentials: 'same-origin'
                }).then(function (response) {
                    return response.json();
                }).then(function (result) {
                    if (!result.success) {
                        field.error(result.message || failure);
                        return;
                    }
                    field.fileName(result.name);
                    field.value(result.token);
                }).catch(function () {
                    field.error(failure);
                }).finally(function () {
                    input.value = '';
                    field.uploading(false);
                });
            }
        });
    });
