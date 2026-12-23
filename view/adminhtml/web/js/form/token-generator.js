define([
    'uiComponent',
    'jquery',
    'mage/translate',
    'Magento_Ui/js/modal/confirm'
], function (Component, $, $t, confirm) {
    'use strict';

    return Component.extend({
        defaults: {
            generateTokenUrl: '',
            revokeTokenUrl: '',
            entityId: null,
            isNewClient: true,
            generatedToken: null,
            modules: {
                tokenSource: '${ $.tokenProvider }'
            }
        },

        initialize: function () {
            this._super();
            this.updateState();
            return this;
        },

        initObservable: function () {
            this._super().observe([
                'isNewClient',
                'generatedToken'
            ]);
            return this;
        },

        updateState: function () {
            var source = this.source;
            if (source && source.data) {
                var data = source.data;
                this.entityId = data.entity_id || null;
                this.isNewClient(!this.entityId);
            }
        },

        generateToken: function () {
            var self = this;

            if (!this.entityId) {
                return;
            }

            confirm({
                title: $t('Generate Access Token'),
                content: $t('The new token will be shown only once. It does not expire and works until it is revoked. Existing tokens keep working.'),
                actions: {
                    confirm: function () {
                        self.request(self.generateTokenUrl, {}, function (response) {
                            self.generatedToken(response.token);
                        });
                    }
                }
            });
        },

        revokeToken: function (actionIndex, tokenId) {
            this.request(this.revokeTokenUrl, {token_id: tokenId});
        },

        revokeAllTokens: function () {
            var self = this;

            confirm({
                title: $t('Revoke All Access Tokens'),
                content: $t('All AI clients connected with this MCP client will lose access immediately.'),
                actions: {
                    confirm: function () {
                        self.request(self.revokeTokenUrl, {all: 1}, function () {
                            self.generatedToken(null);
                        });
                    }
                }
            });
        },

        request: function (url, data, onSuccess) {
            var self = this;

            $.ajax({
                url: url,
                type: 'POST',
                dataType: 'json',
                data: $.extend({entity_id: this.entityId, form_key: window.FORM_KEY}, data),
                showLoader: true,
                success: function (response) {
                    if (!response.success) {
                        alert(response.message || $t('The request failed'));
                        return;
                    }

                    self.tokenSource(function (source) {
                        source.reload({refresh: true});
                    });
                    if (onSuccess) {
                        onSuccess(response);
                    }
                },
                error: function () {
                    alert($t('An error occurred while processing the request'));
                }
            });
        },

        copyToken: function () {
            var token = this.generatedToken();
            if (token && navigator.clipboard) {
                navigator.clipboard.writeText(token).then(function () {
                    alert($t('Token copied to clipboard'));
                });
            }
        }
    });
});
