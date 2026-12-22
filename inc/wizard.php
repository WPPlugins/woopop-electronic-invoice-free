<?php

use WcElectronInvoice\Admin\Settings\OptionPage;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

$wc_el_inv_uidOption  = (int)get_option('pop_account_user_id', false);
$wc_el_inv_licenseKey = OptionPage::init()->getOptions('license_key') ?: null;
$wc_el_inv_secretKey  = OptionPage::getK() ?: null;

// Already connected: nothing to configure here, send the admin to the General tab.
if ($wc_el_inv_uidOption && $wc_el_inv_licenseKey && $wc_el_inv_secretKey) {
    wp_register_style('wc_el_inv-wizard-connected', false, array(), WC_EL_INV_VERSION);
    wp_enqueue_style('wc_el_inv-wizard-connected');
    wp_add_inline_style('wc_el_inv-wizard-connected', '.wc_el_inv-form.pop_connected{display:none !important;}');

    wp_register_script('wc_el_inv-wizard-connected', false, array(), WC_EL_INV_VERSION, true);
    wp_enqueue_script('wc_el_inv-wizard-connected');
    wp_add_inline_script(
        'wc_el_inv-wizard-connected',
        'window.location = ' . wp_json_encode(\WcElectronInvoice\Admin\AdminRoute::url('general')) . ';'
    );

    return;
}
?>

<div id="pop-native-wizard" class="pop-native-wizard">
    <div class="pop-native-wizard__logo">
        <img src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/pop-x-wordpress.svg'); ?>" alt="POP + WordPress">
    </div>

    <ol class="pop-native-wizard__steps" aria-hidden="true">
        <li class="pop-native-wizard__step is-active" data-step="account">
            <span class="pop-native-wizard__circle">1</span>
            <span class="pop-native-wizard__step-label" data-i18n="step_account"></span>
        </li>
        <li class="pop-native-wizard__step" data-step="verify">
            <span class="pop-native-wizard__circle">2</span>
            <span class="pop-native-wizard__step-label" data-i18n="step_verify"></span>
        </li>
        <li class="pop-native-wizard__step" data-step="details">
            <span class="pop-native-wizard__circle">3</span>
            <span class="pop-native-wizard__step-label" data-i18n="step_details"></span>
        </li>
        <li class="pop-native-wizard__step" data-step="channels">
            <span class="pop-native-wizard__circle">4</span>
            <span class="pop-native-wizard__step-label" data-i18n="step_channels"></span>
        </li>
        <li class="pop-native-wizard__step" data-step="done">
            <span class="pop-native-wizard__flag" aria-hidden="true">&#9873;</span>
            <span class="pop-native-wizard__step-label" data-i18n="step_done"></span>
        </li>
    </ol>

    <div class="pop-native-wizard__layout">
        <div class="pop-native-wizard__main">
            <div class="pop-native-wizard__panel" data-panel="account">
                <p class="pop-native-wizard__intro" data-i18n="email_intro"></p>
                <label class="pop-native-wizard__label" for="pop-wizard-email" data-i18n="email_label"></label>
                <input type="email" id="pop-wizard-email" class="pop-native-wizard__input" autocomplete="email">
                <p class="pop-native-wizard__error" data-error="account" hidden></p>
                <div class="pop-native-wizard__actions">
                    <button type="button" class="button-primary" id="pop-wizard-request-otp" data-i18n="continue"></button>
                </div>
            </div>

            <div class="pop-native-wizard__panel" data-panel="verify" hidden>
                <p class="pop-native-wizard__intro" data-i18n="otp_intro"></p>
                <label class="pop-native-wizard__label" for="pop-wizard-otp" data-i18n="otp_label"></label>
                <input type="text" id="pop-wizard-otp" class="pop-native-wizard__input pop-native-wizard__input--otp"
                       inputmode="numeric" maxlength="6" autocomplete="one-time-code">
                <p class="pop-native-wizard__error" data-error="verify" hidden></p>
                <div class="pop-native-wizard__actions">
                    <button type="button" class="button" id="pop-wizard-back-to-account" data-i18n="back"></button>
                    <button type="button" class="button-primary" id="pop-wizard-verify-otp" data-i18n="verify"></button>
                </div>
                <button type="button" class="pop-native-wizard__link" id="pop-wizard-resend-otp" data-i18n="resend_code"></button>
            </div>

            <div class="pop-native-wizard__panel" data-panel="details" hidden>
                <p class="pop-native-wizard__intro" data-i18n="details_intro"></p>
                <div id="pop-wizard-fields"></div>
                <details class="pop-native-wizard__optional-details">
                    <summary class="pop-native-wizard__optional-heading" data-i18n="optional_heading"></summary>
                    <div id="pop-wizard-optional-fields"></div>
                </details>
                <p class="pop-native-wizard__error" data-error="details" hidden></p>
                <div class="pop-native-wizard__actions">
                    <button type="button" class="button-primary" id="pop-wizard-save-step" data-i18n="save_continue"></button>
                </div>
            </div>

            <div class="pop-native-wizard__panel" data-panel="channels" hidden>
                <p class="pop-native-wizard__intro" data-i18n="channels_intro" id="pop-wizard-channels-intro"></p>
                <div id="pop-wizard-channels"></div>
                <div class="pop-native-wizard__consents">
                    <p class="pop-native-wizard__field pop-native-wizard__field--checkbox">
                        <label class="pop-native-wizard__checkbox-label">
                            <input type="checkbox" id="pop-wizard-consent-disclaimer" data-field="pop_disclaimer">
                            <span data-i18n="consent_disclaimer"></span>
                        </label>
                    </p>
                    <p class="pop-native-wizard__field pop-native-wizard__field--checkbox">
                        <label class="pop-native-wizard__checkbox-label">
                            <input type="checkbox" id="pop-wizard-consent-privacy" data-consent-local="privacy_cookie_policy">
                            <span data-i18n="consent_privacy"></span>
                        </label>
                    </p>
                    <p class="pop-native-wizard__field pop-native-wizard__field--checkbox">
                        <label class="pop-native-wizard__checkbox-label">
                            <input type="checkbox" id="pop-wizard-consent-newsletter" data-field="pop_newsletter">
                            <span data-i18n="consent_newsletter"></span>
                        </label>
                    </p>
                    <?php if (class_exists('\WcElectronInvoice\UsageConsent')) : ?>
                    <p class="pop-native-wizard__field pop-native-wizard__field--checkbox">
                        <label class="pop-native-wizard__checkbox-label">
                            <input type="checkbox" id="pop-wizard-consent-usage">
                            <span data-i18n="consent_usage"></span>
                        </label>
                    </p>
                    <?php endif; ?>
                </div>
                <p class="pop-native-wizard__error" data-error="channels" hidden></p>
                <div class="pop-native-wizard__actions">
                    <button type="button" class="button" id="pop-wizard-back-to-details" data-i18n="back"></button>
                    <button type="button" class="button" id="pop-wizard-skip-channels" data-i18n="skip_for_now"></button>
                    <button type="button" class="button-primary" id="pop-wizard-save-channels" data-i18n="finish"></button>
                </div>
            </div>

            <div class="pop-native-wizard__panel" data-panel="done" hidden>
                <div class="pop-native-wizard__spinner" aria-hidden="true"></div>
                <p class="pop-native-wizard__intro" id="pop-wizard-done-message"></p>
            </div>
        </div>

        <aside class="pop-native-wizard__sidebar">
            <div class="pop-native-wizard__sidebar-summary" id="pop-wizard-summary" hidden>
                <h4 data-i18n="summary_title"></h4>
                <ul id="pop-wizard-summary-list"></ul>
            </div>
            <div class="pop-native-wizard__sidebar-context" id="pop-wizard-context-card" hidden></div>
        </aside>
    </div>
</div>
