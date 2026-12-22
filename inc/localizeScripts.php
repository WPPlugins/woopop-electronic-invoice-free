<?php
/**
 * localizeScripts.php
 *
 * @since      1.0.0
 * @author     alfiopiccione <alfio.piccione@gmail.com>
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2025 POP
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 2
 * of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

$page       = \WcElectronInvoice\Admin\Settings\OptionPage::init();
$wc_el_inv_options    = $page->getOptions();
$wc_el_inv_countries  = new \WcElectronInvoice\Utils\Countries();
$wc_el_inv_wcFieldPos = $page->getOptions('billing_fields_position') ?: false;
$wc_el_inv_country    = is_user_logged_in() ?
    get_user_meta(get_current_user_id(), 'billing_country', true) :
    $wc_el_inv_countries->get_base_country();

$wc_el_inv_euVatCountry = $wc_el_inv_countries->get_european_union_countries();

$wc_el_inv_scripts = array();
// Wizard texts of the invoice channels this package does not target: inc/other-channels, which a
// channel-vertical package leaves out (the wizard script copes with the missing entries).
$wc_el_inv_otherWizard = \WcElectronInvoice\Functions\packageShips('other-channels')
    ? include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/localize-wizard.php')
    : array();
// Wizard texts of the document bundle flow: inc/germany-bundle, which a package that is not for Germany leaves
// out (the wizard script copes with the missing entries).
$wc_el_inv_germanyWizard = \WcElectronInvoice\Functions\packageShips('germany-bundle')
    ? include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/germany-bundle/localize-wizard.php')
    : array();
$wc_el_inv_isPeppolContext = \WcElectronInvoice\Integrations::isPeppolContext();
$wc_el_inv_isKsefContext   = \WcElectronInvoice\Integrations::isKsefContext();

$wc_el_inv_disablePecSdi = $page->getOptions('invoice_disable_pec_sdi');
$wc_el_inv_disableCf = $page->getOptions('invoice_disable_cf');
$wc_el_inv_activeJsCfCheck = $page->getOptions('invoice_active_js_cf_check');
if ($wc_el_inv_isPeppolContext || $wc_el_inv_isKsefContext) {
    $wc_el_inv_disablePecSdi = 'on';
    $wc_el_inv_disableCf = 'on';
    $wc_el_inv_activeJsCfCheck = 'off';
}

$wc_el_inv_isPopPluginPage   = \WcElectronInvoice\Admin\AdminRoute::isOptionsPage();

// Shown once, on the next admin page load after a blocked generation attempt.
$wc_el_inv_showMissingFiscalDataDialog = (bool) get_option('wc_el_inv-missing_fiscal_data_pending', false);
if ($wc_el_inv_showMissingFiscalDataDialog) {
    delete_option('wc_el_inv-missing_fiscal_data_pending');
}

// Live state (not one-time): lets the click on a generation action show the
// dialog immediately instead of navigating to a blocked-request page first.
$wc_el_inv_missingFiscalDataNow = ! \WcElectronInvoice\Functions\checkOptions('general');

$mode           = defined('WC_EL_INV_ENV') ? WC_EL_INV_ENV : null;
// WordPress's own switch for debug assets turns the scripts' console logging on.
if (defined('SCRIPT_DEBUG') && SCRIPT_DEBUG) {
    $mode = 'dev';
}

if (! is_admin()) {
    $wc_el_inv_scripts = array_merge($wc_el_inv_scripts, array(
        'wc_el_inv_invoice' => array(
            'mode'                 => $mode,
            'ajax_url'             => untrailingslashit(admin_url('admin-ajax.php')),
            'ajax_nonce'           => wp_create_nonce('wc_el_inv_ajax-ajax_nonce'),
            'rest_nonce'           => wp_create_nonce('wp_rest'),
            'store_api_nonce'      => wp_create_nonce('wc_store_api'),
            'invoice_required'     => 'required' === $page->getOptions('invoice_required') ? 1 : 0,
            'wc_fields_pos'        => $wc_el_inv_wcFieldPos,
            'user_level'           => \WcElectronInvoice\Wizard::popGetUserLevel(),
            'is_peppol_context'    => $wc_el_inv_isPeppolContext ? 1 : 0,
            'shop_country'         => \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState(),
            'hide_outside_ue'      => $page->getOptions('hide_outside_ue'),
            'disable_pec_sdi'      => $wc_el_inv_disablePecSdi,
            'disable_cf'           => $wc_el_inv_disableCf,
            'active_js_cf_check'   => $wc_el_inv_activeJsCfCheck,
            // What a private customer sees of the tax code: default (the usual rules), hidden, optional or required.
            // Peppol and KSeF shops only, decided in TaxCodePolicy (disable_cf above keeps applying to company and freelance).
            'tax_code_mode'        => \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::mode(\WcElectronInvoice\WooCommerce\Fields\InvoiceFields::taxCodeCountryForScripts()),
            'country'              => $wc_el_inv_country ?: '',
            'user_country'         => get_user_meta(get_current_user_id(), 'billing_country', true) ?: '',
            'eu_vat_country'       => $wc_el_inv_euVatCountry ?: '',
            'required_text'        => esc_html__('required', WC_EL_INV_TEXTDOMAIN),
            'not_required_text'    => esc_html__('not required', WC_EL_INV_TEXTDOMAIN),
            'vies_valid_label'     => esc_html__('VAT valid for VIES', WC_EL_INV_TEXTDOMAIN),
            'vies_not_valid_label' => esc_html__('The VAT number entered is not valid for VIES', WC_EL_INV_TEXTDOMAIN),
            // Same string the classic checkout already shows next to the order
            // total when reverse charge zeroes the tax (InvoiceFields.php,
            // woocommerce_cart_totals_order_total_html filter).
            'vat_tax_removed_label' => esc_html__('VAT tax 0 (Taxes Removed)', WC_EL_INV_TEXTDOMAIN),
            'invalid_tax_code'     => esc_html__('Invalid Tax Code, check the name and surname entered.',
                WC_EL_INV_TEXTDOMAIN),
            'company_label'        => esc_html__('Company', WC_EL_INV_TEXTDOMAIN),
            'sdi_label'            => esc_html(\WcElectronInvoice\Functions\recipientCodeText('label')),
            'sdi_placeholder'      => esc_html(\WcElectronInvoice\Functions\recipientCodeText('placeholder')),
            'sdi_description'      => esc_html(\WcElectronInvoice\Functions\recipientCodeText('description')),
            'pop_block_message' => [
                // translators: %s: the untranslated checkout field label.
                'required'        => __('The "%s" field is required.', WC_EL_INV_TEXTDOMAIN),
                // translators: %s: the untranslated checkout field label.
                'vat_tax__length' => __('The "%s" field must be at least 6 characters long.', WC_EL_INV_TEXTDOMAIN),
                // translators: %s: the untranslated checkout field label.
                'sdi_length'      => __('The "%s" field must be 7 characters long.', WC_EL_INV_TEXTDOMAIN),
                // translators: %s: the untranslated checkout field label.
                'min_length'      => __('The "%s" field must be at least 3 characters long.', WC_EL_INV_TEXTDOMAIN),
            ],
        ),
    ));

    // Peppol and KSeF shops: what a private customer sees of the tax code in each country the shop serves
    // (required, hidden, optional for the rest), worked out once here so a change of country needs no round
    // trip. Not localized elsewhere: `tax_code_mode` stays `default` and the tax code keeps its own rules.
    $wc_el_inv_taxCodeState = \WcElectronInvoice\WooCommerce\Fields\InvoiceFields::taxCodeStateForScripts();
    if (! empty($wc_el_inv_taxCodeState)) {
        $wc_el_inv_scripts['wc_el_inv_invoice']['tax_code_state'] = $wc_el_inv_taxCodeState;
        // Minimum length of a tax code filled in outside Italy: the one definition, the same the server checks.
        $wc_el_inv_scripts['wc_el_inv_invoice']['tax_code_min_length'] = \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::minLength();
    }
} else {
    $wc_el_inv_scripts = array_merge($wc_el_inv_scripts, array(
        'wc_el_inv_admin' => array(
            'mode'                              => defined('WC_EL_INV_ENV') ? WC_EL_INV_ENV : null,
            'ajax_url'                          => untrailingslashit(admin_url('admin-ajax.php')),
            'ajax_nonce'                        => wp_create_nonce('wc_el_inv_ajax-ajax_nonce'),
            'rest_nonce'                        => wp_create_nonce('wp_rest'),
            'store_api_nonce'                   => wp_create_nonce('wc_store_api'),
            'wc_fields_pos'                     => $wc_el_inv_wcFieldPos,
            'user_level'                        => \WcElectronInvoice\Wizard::popGetUserLevel(),
            'shop_country'                      => \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState(),
            'count_filtered'                    => $wc_el_inv_isPopPluginPage ? count((array)get_option('temp_order_filtered', [])) : 0,
            'start_download'                    => __('download starting... 0%', WC_EL_INV_TEXTDOMAIN),
            // Confirmation before the bulk XML download of the XML list: documents with no saved file are generated.
            'bulk_xml_confirm_title'            => __('Download the XML files?', WC_EL_INV_TEXTDOMAIN),
            /* translators: 1: number of documents, 2: the filters of the list (for example "from 2026-11-01 to 2026-11-30, Invoice"). */
            'bulk_xml_confirm_text'             => __('%1$s documents of the list will be included (%2$s). The documents that do not have a saved XML file yet are generated now.', WC_EL_INV_TEXTDOMAIN),
            /* translators: 1: first date, 2: last date of the list. */
            'bulk_xml_confirm_period'           => __('from %1$s to %2$s', WC_EL_INV_TEXTDOMAIN),
            'bulk_xml_confirm_button'           => __('Download XML', WC_EL_INV_TEXTDOMAIN),
            'bulk_xml_confirm_cancel'           => __('Cancel', WC_EL_INV_TEXTDOMAIN),
            'sdi_notice_details'                => __('Details', WC_EL_INV_TEXTDOMAIN),
            'sdi_notice_path'                   => __('Path', WC_EL_INV_TEXTDOMAIN),
            'sdi_notice_content'                => __('Content', WC_EL_INV_TEXTDOMAIN),
            'sdi_notice_message'                => __('Message', WC_EL_INV_TEXTDOMAIN),
            'sdi_notice_value'                  => __('Value sent', WC_EL_INV_TEXTDOMAIN),
            'sdi_notice_reason'                 => __('Reason', WC_EL_INV_TEXTDOMAIN),
            'sdi_notice_hint'                   => __('Suggestion', WC_EL_INV_TEXTDOMAIN),
            'overquota_title_default'           => __('POP API limit reached', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_default'         => __('The action could not be completed because a POP API billing limit blocked the request. Check your account status on popapi.io to continue.',
                WC_EL_INV_TEXTDOMAIN),
            'overquota_title_disabled'          => __('Overquota disabled', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_disabled'        => __('The action could not be completed because overquota is disabled for this account. Enable overquota on popapi.io to continue.', WC_EL_INV_TEXTDOMAIN),
            'overquota_title_settlement_required' => __('Pending billing settlement required', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_settlement_required' => __('The action could not be completed because a billing settlement is required before overquota can be used again. Check your account on popapi.io and settle the pending amount to unblock the request.', WC_EL_INV_TEXTDOMAIN),
            'overquota_title_quota_limit'       => __('Plan limit reached', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_quota_limit'     => __('The action could not be completed because the plan credit limit has been reached and overquota is not currently available. Check your account status on popapi.io to continue.', WC_EL_INV_TEXTDOMAIN),
            'overquota_title_cap_reached'       => __('Monthly overquota cap reached', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_cap_reached'     => __('The action could not be completed because the overquota cap has been reached. Increase the cap on popapi.io to continue.', WC_EL_INV_TEXTDOMAIN),
            'overquota_title_payment_required'  => __('Payment method required', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_payment_required'=> __('The action could not be completed because no valid payment method is available for overquota. Update the payment method on popapi.io to continue.',
                WC_EL_INV_TEXTDOMAIN),
            'overquota_title_unpaid'            => __('Unpaid overquota charges', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_unpaid'          => __('The action could not be completed because there are overdue overquota charges older than 30 days. Settle the pending amount on popapi.io to continue.',
                WC_EL_INV_TEXTDOMAIN),
            'overquota_title_guardrail'         => __('Billing verification unavailable', WC_EL_INV_TEXTDOMAIN),
            'overquota_message_guardrail'       => __('The action could not be completed because billing verification is temporarily unavailable. Try again later or contact support if the problem persists.',
                WC_EL_INV_TEXTDOMAIN),
            'overquota_cta_open_pop'            => __('Open POP', WC_EL_INV_TEXTDOMAIN),
            'overquota_cta_contact_support'     => __('Contact support', WC_EL_INV_TEXTDOMAIN),
            'overquota_step_label'              => __('Next step', WC_EL_INV_TEXTDOMAIN),
            'required_text'                     => esc_html__('required', WC_EL_INV_TEXTDOMAIN),
            'not_required_text'                 => esc_html__('not required', WC_EL_INV_TEXTDOMAIN),
            'text_edit'                         => esc_html__('Edit', WC_EL_INV_TEXTDOMAIN),
            'text_save'                         => esc_html__('Save', WC_EL_INV_TEXTDOMAIN),
            'manual_reset_checkbox'             => esc_html__('Start a new numeration from this value', WC_EL_INV_TEXTDOMAIN),
            'manual_reset_help'                 => esc_html__('Use this only if previous numbers belong to tests or to a closed series. Existing documents will not be deleted.', WC_EL_INV_TEXTDOMAIN),
            'manual_reset_confirm'              => esc_html__('Confirm only if you want to start a new numeration segment from this value. Previous numbers in the same series will be ignored for next-number alignment.', WC_EL_INV_TEXTDOMAIN),
            'search_by_id'                      => esc_html__('Enter the order number to be searched',
                WC_EL_INV_TEXTDOMAIN),
            'select_date_filter'                => esc_html__('Select dates to filter', WC_EL_INV_TEXTDOMAIN),
            'renumber_not_data'                 => esc_html__('Set data for renumber', WC_EL_INV_TEXTDOMAIN),
            'invoice_sent_confirm'              => esc_html__(
                'WARNING: You are about to set the "SENT to invoice" status, do you want to confirm?',
                WC_EL_INV_TEXTDOMAIN
            ),
            'invoice_undo_confirm'              => esc_html__(
                'WARNING: You are about to set the "NOT SENT to invoice" status, do you want to confirm?',
                WC_EL_INV_TEXTDOMAIN
            ),
            'bulk_invoice_cb'                   => esc_html__(
                'First you must select one or more checkbox',
                WC_EL_INV_TEXTDOMAIN
            ),
            'refund_item_disabled_text'         => esc_html__(
                'Refund disabled: first you need to send the generated credit note',
                WC_EL_INV_TEXTDOMAIN
            ),
            'refund_amount_read_only_info_text' => esc_html__(
                'Before sending the invoice you cannot make a refund, on the total but only on the lines of the order',
                WC_EL_INV_TEXTDOMAIN
            ),
            'timeout_uuid_required'             => esc_html__(
                'UUID is required.',
                WC_EL_INV_TEXTDOMAIN
            ),
            'timeout_cancel_confirm'            => esc_html__(
                'Confirm only if POP support has explicitly verified that the document was NOT created/sent. This action re-enables send and may create duplicates if verification is incorrect.',
                WC_EL_INV_TEXTDOMAIN
            ),
            'show_missing_fiscal_data_dialog'   => $wc_el_inv_showMissingFiscalDataDialog,
            'missing_fiscal_data_now'           => $wc_el_inv_missingFiscalDataNow,
            'missing_fiscal_data_title'         => esc_html__('Complete your fiscal data', WC_EL_INV_TEXTDOMAIN),
            'missing_fiscal_data_message'       => esc_html__('We could not generate that document because some of your company\'s fiscal data is missing. Complete the General tab to continue.',
                WC_EL_INV_TEXTDOMAIN),
            'missing_fiscal_data_cta'           => esc_html__('Complete now', WC_EL_INV_TEXTDOMAIN),
            'general_tab_url'                   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('general')),
            // translators: %s: example VAT number format for the selected country.
            'vat_format_hint'                   => esc_html__('This does not look like a valid VAT number for the selected country. Expected format example: %s.',
                WC_EL_INV_TEXTDOMAIN),
            'pop_disconnect_confirm'            => esc_html__(
                'You are about to disconnect this site from your POP account. Your active channel will stop sending documents until you reconnect. Do you want to continue?',
                WC_EL_INV_TEXTDOMAIN
            ),
        ),
        // The plugins-page feedback survey is left out of a channel-vertical package.
        'wc_el_inv_deactivate' => \WcElectronInvoice\Functions\packageShips('deactivation-survey')
            ? \WcElectronInvoice\DeactivationSurvey::localizedData()
            : array(),
        'wc_el_inv_integration' => array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('ajax_option_save_nonce'),
            'active'   => esc_html__('active', WC_EL_INV_TEXTDOMAIN),
            'mode'     => WC_EL_INV_ENV,
            'error'    => esc_html__("Error saving option.", WC_EL_INV_TEXTDOMAIN),
            // Options whose switch reloads the page, and the options that depend on another one.
            'reload_options'    => array_merge(
                array(
                    'wc_el_inv-addon-cozmos',
                    'wc_el_inv-addon-pmpro',
                    'wc_el_inv-addon-peppol-via-pop',
                ),
                \WcElectronInvoice\Functions\packageShips('other-channels') ? \WcElectronInvoice\OtherChannels::reloadOptions() : array()
            ),
            'dependent_options' => \WcElectronInvoice\Functions\packageShips('other-channels')
                ? \WcElectronInvoice\OtherChannels::dependentOptions()
                : new \stdClass(),
        ),
        'wc_el_inv_usage_consent' => array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'action'   => class_exists('\WcElectronInvoice\UsageConsent') ? \WcElectronInvoice\UsageConsent::AJAX_ACTION : '',
            'nonce'    => wp_create_nonce('wc_el_inv_usage_consent'),
            'saved'    => esc_html__('Saved.', WC_EL_INV_TEXTDOMAIN),
            'error'    => esc_html__('Error saving option.', WC_EL_INV_TEXTDOMAIN),
        ),
        // Nested strings are not decoded by wp_localize_script(), so they are not HTML-escaped here: the wizard script
        // writes them with textContent, and an escaped apostrophe would show as &#039;.
        'wc_el_inv_wizard'      => array_merge(array(
            'ajax_url'         => admin_url('admin-ajax.php'),
            'pop_general_page' => \WcElectronInvoice\Admin\AdminRoute::url('general'),
            'nonce'            => wp_create_nonce('pop_native_wizard_nonce'),
            'mode'             => WC_EL_INV_ENV,
            'environment'      => get_option('wc_el_inv_environment', 'live'),
            'lang'             => substr(get_locale(), 0, 2),
            'countries'        => include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/companyCountries.php'),
            // Same source of truth as Integrations::isUblCountry() - lets the wizard
            // resolve the PEPPOL sidebar context immediately from the country field,
            // the same way IT/SM (SdI) and PL (KSeF) already do, instead of waiting for
            // a server round-trip to refresh wizard_variant/capabilities.
            'ubl_countries'    => defined('WC_EL_INV_UBL_COUNTRIES') && is_array(WC_EL_INV_UBL_COUNTRIES)
                ? WC_EL_INV_UBL_COUNTRIES
                : array(),
            // Channel-vertical build (e.g. Belgium/PEPPOL): the country field must show
            // as locked here too, same as the General tab - the authoritative
            // enforcement is server-side in Wizard::nativeWizardSaveStep(), this only
            // drives the disabled/pre-filled UI state.
            'locked_country'   => \WcElectronInvoice\Functions\targetLockedCountry(),
            'i18n'             => array(
                'email_label'       => __('Email address', WC_EL_INV_TEXTDOMAIN),
                'email_placeholder' => __('you@example.com', WC_EL_INV_TEXTDOMAIN),
                'email_intro'       => __('Enter your email to connect your POP account. Without an account, the POP service already builds your documents from the order data; the account is only needed to send them through one of the supported delivery channels.', WC_EL_INV_TEXTDOMAIN),
                'email_invalid'     => __('Please enter a valid email address.', WC_EL_INV_TEXTDOMAIN),
                'continue'          => __('Continue', WC_EL_INV_TEXTDOMAIN),
                'otp_label'         => __('Verification code', WC_EL_INV_TEXTDOMAIN),
                'otp_intro'         => __('We sent a 6-digit code to your email.', WC_EL_INV_TEXTDOMAIN),
                'otp_invalid'       => __('Please enter the 6-digit code.', WC_EL_INV_TEXTDOMAIN),
                'verify'            => __('Verify', WC_EL_INV_TEXTDOMAIN),
                'back'              => __('Back', WC_EL_INV_TEXTDOMAIN),
                'resend_code'       => __('Resend code', WC_EL_INV_TEXTDOMAIN),
                'resend_wait'       => __('You can resend the code in {seconds}s.', WC_EL_INV_TEXTDOMAIN),
                'details_intro'     => __('A few details about your company, then you are all set.', WC_EL_INV_TEXTDOMAIN),
                'optional_heading'  => __('Optional details', WC_EL_INV_TEXTDOMAIN),
                'save_continue'     => __('Save and continue', WC_EL_INV_TEXTDOMAIN),
                'field_required'    => __('This field is required.', WC_EL_INV_TEXTDOMAIN),
                'channels_intro'    => __('Choose which delivery channels to activate now. You can always change this later from the Integrations tab.', WC_EL_INV_TEXTDOMAIN),
                'channels_intro_none' => __('No official delivery channel is required for your country yet. Review and confirm to finish connecting your account.', WC_EL_INV_TEXTDOMAIN),
                'skip_for_now'      => __('Skip for now', WC_EL_INV_TEXTDOMAIN),
                'finish'            => __('Finish', WC_EL_INV_TEXTDOMAIN),
                'connecting'        => __('Connecting your account…', WC_EL_INV_TEXTDOMAIN),
                'connected'         => __('Account connected! Redirecting…', WC_EL_INV_TEXTDOMAIN),
                'generic_error'     => __('Something went wrong. Please try again.', WC_EL_INV_TEXTDOMAIN),
                'reload_page'       => __('Reload the page', WC_EL_INV_TEXTDOMAIN),
                'reload_countdown'  => __('The page will reload in {seconds}s.', WC_EL_INV_TEXTDOMAIN),
                'step_account'      => __('Email', WC_EL_INV_TEXTDOMAIN),
                'step_verify'       => __('Verify', WC_EL_INV_TEXTDOMAIN),
                'step_details'      => __('Company details', WC_EL_INV_TEXTDOMAIN),
                'step_channels'     => __('Channels', WC_EL_INV_TEXTDOMAIN),
                'step_done'         => __('Done', WC_EL_INV_TEXTDOMAIN),
                'select_placeholder' => __('Select', WC_EL_INV_TEXTDOMAIN),
                'no_vat_checkbox_label' => __('I do not have a VAT number (micro-business / national tax ID)', WC_EL_INV_TEXTDOMAIN),
                'consent_disclaimer' => __('POP assists the user in sending electronic invoices but does not replace the accounting and tax checks required by law. The user must always verify the data entered, review acceptance or rejection notifications, and comply with legal deadlines. POP assumes no responsibility for errors, omissions, or delays resulting from a failure by the user to perform these checks.', WC_EL_INV_TEXTDOMAIN),
                'consent_privacy'   => __('I agree to the processing of my personal data in accordance with the privacy and cookie policy', WC_EL_INV_TEXTDOMAIN),
                'consent_newsletter' => __('I wish to receive periodic communications and promotions via email', WC_EL_INV_TEXTDOMAIN),
                'consent_usage'     => class_exists('\WcElectronInvoice\UsageConsent')
                    ? __('Optional: share anonymous usage data (your site URL and the versions of POP, WordPress, WooCommerce and PHP) to help us improve POP. No orders, customers or fiscal data. You can change this later in the General tab.', WC_EL_INV_TEXTDOMAIN)
                    : '',
                'consent_required'  => __('Please accept the required terms before continuing.', WC_EL_INV_TEXTDOMAIN),
                'summary_title'     => __('Summary', WC_EL_INV_TEXTDOMAIN),
            ),
            'field_hints' => array_merge(
                array(
                    'general_store_vat_number' => __('Enter your VAT number', WC_EL_INV_TEXTDOMAIN),
                    'general_store_tax_regime' => __('Please select your tax regime', WC_EL_INV_TEXTDOMAIN),
                    'company_technical_email'  => __('Email address of the person, either an internal employee or an external party (e.g. freelance developer or agency), who manages the IT infrastructure and must receive security alerts and service-interruption notices.', WC_EL_INV_TEXTDOMAIN),
                    'company_accounting_email' => __('Email address of the person who handles accounting and finance and should receive invoices and administrative service notices.', WC_EL_INV_TEXTDOMAIN),
                ),
                $wc_el_inv_otherWizard['field_hints'] ?? array()
            ),
            'sidebar_context' => array_merge(
                $wc_el_inv_germanyWizard['sidebar_context'] ?? array(),
                array(
                    'peppol' => array(
                        'title' => __('Register for PEPPOL from your site', WC_EL_INV_TEXTDOMAIN),
                        'intro' => __('With this guided wizard, you can register to the PEPPOL network through our certified partner in just a few steps:', WC_EL_INV_TEXTDOMAIN),
                        'steps' => array(
                            __('Select your country of origin.', WC_EL_INV_TEXTDOMAIN),
                            __('Fill in the company information requested by the certified partner.', WC_EL_INV_TEXTDOMAIN),
                            __('Activate your PEPPOL channel and start sending electronic invoices.', WC_EL_INV_TEXTDOMAIN),
                        ),
                        'note_label' => __('Note:', WC_EL_INV_TEXTDOMAIN),
                        'note' => __('The wizard registers your company on the international PEPPOL network. We only handle the technical delivery of invoices to the recipient PEPPOL access point; compliance with local tax rules remains your responsibility.', WC_EL_INV_TEXTDOMAIN),
                        'disclaimer_label' => __('Disclaimer:', WC_EL_INV_TEXTDOMAIN),
                        'disclaimer' => __('We do not provide tax or legal advice; consult your accountant for regulatory questions.', WC_EL_INV_TEXTDOMAIN),
                    ),
                ),
                $wc_el_inv_otherWizard['sidebar_context'] ?? array()
            ),
            'field_labels' => array_merge(
                array(
                    'general_store_country'                => __('Country', WC_EL_INV_TEXTDOMAIN),
                    'general_store_your_name'               => __('Name', WC_EL_INV_TEXTDOMAIN),
                    'general_store_your_surname'             => __('Surname', WC_EL_INV_TEXTDOMAIN),
                    'general_store_company_name'             => __('Company name', WC_EL_INV_TEXTDOMAIN),
                    'general_store_vat_number'                => __('VAT number / national tax ID', WC_EL_INV_TEXTDOMAIN),
                    'general_store_tax_regime'                => __('Tax regime', WC_EL_INV_TEXTDOMAIN),
                    'company_technical_email'                 => __('Technical contact email', WC_EL_INV_TEXTDOMAIN),
                    'company_accounting_email'                => __('Accounting contact email', WC_EL_INV_TEXTDOMAIN),
                    'general_store_phone'                     => __('Phone number', WC_EL_INV_TEXTDOMAIN),
                    'company_operate'                         => __('In which sector does your company operate?', WC_EL_INV_TEXTDOMAIN),
                    'company_employees'                       => __('How many employees does your company have?', WC_EL_INV_TEXTDOMAIN),
                    'company_main_market'                     => __('What is your main market?', WC_EL_INV_TEXTDOMAIN),
                ),
                $wc_el_inv_otherWizard['field_labels'] ?? array()
            ),
            'channel_labels' => array_merge(
                array(
                    'active_peppol_integration'    => __('Activate PEPPOL (official channel, via POP)', WC_EL_INV_TEXTDOMAIN),
                    'peppol_le_address'            => __('Legal entity address', WC_EL_INV_TEXTDOMAIN),
                    'peppol_le_city'               => __('Legal entity city', WC_EL_INV_TEXTDOMAIN),
                    'peppol_le_zipcode'            => __('Legal entity postal code', WC_EL_INV_TEXTDOMAIN),
                ),
                $wc_el_inv_germanyWizard['channel_labels'] ?? array(),
                $wc_el_inv_otherWizard['channel_labels'] ?? array()
            ),
        ), $wc_el_inv_germanyWizard['wizard'] ?? array()),
    ));
}

return apply_filters('wc_el_inv-scripts_localize_list', $wc_el_inv_scripts);
