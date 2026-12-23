define([
    'uiComponent',
    'jquery',
    'mage/translate'
], function (Component, $, $t) {
    'use strict';

    return Component.extend({
        defaults: {
            generateUrl: '',
            entityId: null,
            otp: null,
            otpExpiresAt: null,
            activeOtpCount: 0,
            isNewClient: true
        },

        initialize: function () {
            this._super();
            this.updateState();
            return this;
        },

        initObservable: function () {
            this._super().observe([
                'otp',
                'otpExpiresAt',
                'activeOtpCount',
                'isNewClient'
            ]);
            return this;
        },

        updateState: function () {
            var source = this.source;
            if (source && source.data) {
                var data = source.data;
                this.entityId = data.entity_id || null;
                this.isNewClient(!this.entityId);
                this.activeOtpCount(parseInt(data.active_otp_count, 10) || 0);
            }
        },

        generateOtp: function () {
            var self = this;

            if (!this.entityId) {
                return;
            }

            $.ajax({
                url: this.generateUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    entity_id: this.entityId,
                    form_key: window.FORM_KEY
                },
                showLoader: true,
                success: function (response) {
                    if (response.success) {
                        self.otp(response.otp);
                        self.otpExpiresAt(response.expires_at);
                        self.activeOtpCount(self.activeOtpCount() + 1);
                    } else {
                        alert(response.message || $t('Failed to generate OTP'));
                    }
                },
                error: function () {
                    alert($t('An error occurred while generating OTP'));
                }
            });
        },

        copyOtp: function () {
            var otp = this.otp();
            if (otp && navigator.clipboard) {
                navigator.clipboard.writeText(otp).then(function () {
                    alert($t('OTP copied to clipboard'));
                });
            }
        }
    });
});
