window.integration = wc_el_inv_integration || {};
// Options whose switch reloads the page, and the options that depend on another one ({parent: [child, ...]}).
window.integration.reload_options = window.integration.reload_options || [];
window.integration.dependent_options = window.integration.dependent_options || {};
jQuery(document).ready(function ($) {
    function notifyDialog(message, options) {
        options = options || {};

        if (!window.Swal || 'function' !== typeof window.Swal.fire) {
            window.alert(message);
            return Promise.resolve();
        }

        return window.Swal.fire({
            title: options.title || '',
            text: message,
            icon: options.icon || 'info',
            timer: options.timer || 2200,
            timerProgressBar: true,
            showConfirmButton: false,
        }).then(function () {
            return true;
        });
    }


    // The blocking tooltip on a disabled card only shows on :hover, which
    // touch devices have no reliable equivalent for. Tap the card to toggle
    // it open, tap elsewhere to close it; links inside (e.g. Documentation)
    // keep working normally instead of just opening the tooltip.
    $(document).on("click", ".tooltip-trigger.disabled", function (e) {
        if ($(e.target).closest("a").length) {
            return;
        }
        $(".tooltip-trigger.tooltip-open").not(this).removeClass("tooltip-open");
        $(this).toggleClass("tooltip-open");
    });
    $(document).on("click", function (e) {
        if (!$(e.target).closest(".tooltip-trigger").length) {
            $(".tooltip-trigger.tooltip-open").removeClass("tooltip-open");
        }
    });

    $(".save-option-button:not(.disabled) .integration_button").on("click", function () {
        const card = $(this).closest('.save-option-button');
        const optionName = card.data("option-name");
        const optionValue = card.data("option-value");
        card.addClass("loading");


        $.ajax({
            url: window.integration.ajax_url,
            method: "POST",
            data: {
                action: "integration_save_option",
                security: window.integration.nonce,
                option_name: optionName,
                option_value: optionValue,
            },
            success: function (response) {
                if (response.success) {
                    let $module = $("[data-option-name='" + response.plugin + "']");
                    if ("active" === response.status) {
                        $module.find('.active').remove();
                        $module.addClass('plugin-active').data('option-value', 0);
                        let $enabledButton = $module.find('.integration_button');
                        $enabledButton.text($enabledButton.data('disable'));

                        // Options that depend on this one (an add-on needs its parent integration) get enabled.
                        (window.integration.dependent_options[response.plugin] || []).forEach(function (dependentName) {
                            $("[data-option-name='" + dependentName + "']").removeClass('disabled');
                        });

                        if (window.integration.reload_options.includes(response.plugin)) {
                            location.reload();
                        }
                    } else {
                        $module.find('.active').remove();
                        $module.removeClass('plugin-active').data('option-value', 1);
                        let $disabledButton = $module.find('.integration_button');
                        $disabledButton.text($disabledButton.data('enable'));

                        // Switching an option off also switches off the options that depend on it.
                        (window.integration.dependent_options[response.plugin] || []).forEach(function (dependentName) {
                            let $dependent = $("[data-option-name='" + dependentName + "']");
                            $dependent.find('.active').remove();
                            $dependent.removeClass('plugin-active').addClass('disabled').data('option-value', 1);

                            let $dependentButton = $dependent.find('.integration_button');
                            $dependentButton.text($dependentButton.data('enable'));
                        });

                        if (window.integration.reload_options.includes(response.plugin)) {
                            location.reload();
                        }
                    }
                } else {
                    notifyDialog(response.message, {icon: 'error', timer: 2600});
                }
            },
            error: function () {
                notifyDialog(window.integration.error, {icon: 'error', timer: 2600});
            },
            complete: function () {
                card.removeClass("loading");
            },
        });
    });
});
