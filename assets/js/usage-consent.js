/* global jQuery, wc_el_inv_usage_consent */
(function ($) {
    'use strict';

    var cfg = window.wc_el_inv_usage_consent || {};
    if (!cfg.action) {
        return;
    }

    var $status = $('.wc_el_inv-usage-consent-status');
    var $checkbox = $('#wc_el_inv_usage_consent');

    function save(choice) {
        return $.post(cfg.ajax_url, {
            action: cfg.action,
            security: cfg.nonce,
            choice: choice,
        });
    }

    function showStatus(message) {
        $status.text(message);
    }

    $('.wc_el_inv-usage-consent-notice [data-wc-el-inv-usage]').on('click', function () {
        var choice = $(this).attr('data-wc-el-inv-usage');
        var $notice = $(this).closest('.wc_el_inv-usage-consent-notice');

        save(choice)
            .done(function (response) {
                $notice.remove();
                if ($checkbox.length) {
                    $checkbox.prop('checked', !!(response && response.data && response.data.granted));
                }
            })
            .fail(function () {
                showStatus(cfg.error);
            });
    });

    $checkbox.on('change', function () {
        var wanted = this.checked;

        save(wanted ? 'grant' : 'revoke')
            .done(function () {
                showStatus(cfg.saved);
                $('.wc_el_inv-usage-consent-notice').remove();
            })
            .fail(function () {
                $checkbox.prop('checked', !wanted);
                showStatus(cfg.error);
            });
    });
})(jQuery);
