<?php
/**
 * pageSettingsFields.php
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

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\TaxesQuery;
use WcElectronInvoice\WooCommerce\Fields\GeneralFields;
use function WcElectronInvoice\Functions\checkOptions;

// Renders the SdI/PEPPOL/KSeF/Zoho connection status card built by
// channelStatusCard() as a plain full-width table row, via TableFields::output()'s
// generic "default: do_action(...)" dispatch for unknown field types. This file is
// include_once'd, so the hook is registered exactly once per request.
add_action('wc_el_inv-pop_table_field_channel_card', function ($value) {
    echo '<tr class="pop-channel-card-row"><td colspan="2">';
    echo wp_kses((string)($value['card_html'] ?? ''), \WcElectronInvoice\Functions\channelCardAllowedHtml());
    echo '</td></tr>';
});

$page = \WcElectronInvoice\Admin\Settings\OptionPage::init();
$tabs = $this->tabs;

$wc_el_inv_active  = $this->checkPageTab($tabs);
$wc_el_inv_section = isset($tabs[$wc_el_inv_active]['section_id']) ? $tabs[$wc_el_inv_active]['section_id'] : '';
// Invoice
$wc_el_inv_invoiceNumber         = $page->getOptions('number_next_invoice');
$wc_el_inv_invoiceNumberDisabled = isset($wc_el_inv_invoiceNumber) && '' !== $wc_el_inv_invoiceNumber ? 'disabled' : '';
// Receipt
$wc_el_inv_receiptNumber         = $page->getOptions('number_next_receipt');
$wc_el_inv_receiptNumberDisabled = isset($wc_el_inv_receiptNumber) && '' !== $wc_el_inv_receiptNumber ? 'disabled' : '';
// Credit note
$wc_el_inv_creditNoteNumber                = $page->getOptions('number_next_credit_note');
$wc_el_inv_creditNoteNumberDisabled        = isset($wc_el_inv_creditNoteNumber) && '' !== $wc_el_inv_creditNoteNumber ? 'disabled' : '';
$wc_el_inv_creditNoteReceiptNumber         = $page->getOptions('number_next_credit_note_receipt');
$wc_el_inv_creditNoteReceiptNumberDisabled = isset($wc_el_inv_creditNoteReceiptNumber) && '' !== $wc_el_inv_creditNoteReceiptNumber ? 'disabled' : '';

// The "next number" fields above render through Fields\Text, whose own
// 'description' arg is plain esc_html'd text (no markup allowed) - so the
// disabled-reason hint can't go through that path like the TableFields-based
// tabs. Fields\Text already fires this action right after echoing the input,
// unescaped, which is exactly the extension point needed here.
add_action('wc_el_inv-input_text_after_input_action', function ($args) use (
    $wc_el_inv_invoiceNumberDisabled,
    $wc_el_inv_receiptNumberDisabled,
    $wc_el_inv_creditNoteNumberDisabled,
    $wc_el_inv_creditNoteReceiptNumberDisabled
) {
    $lockedNumberFields = [
        'wc_el_inv-settings-number_next_invoice'             => $wc_el_inv_invoiceNumberDisabled,
        'wc_el_inv-settings-number_next_receipt'              => $wc_el_inv_receiptNumberDisabled,
        'wc_el_inv-settings-number_next_credit_note'          => $wc_el_inv_creditNoteNumberDisabled,
        'wc_el_inv-settings-number_next_credit_note_receipt' => $wc_el_inv_creditNoteReceiptNumberDisabled,
    ];

    $fieldId = $args['id'] ?? '';
    if (empty($lockedNumberFields[$fieldId])) {
        return;
    }

    $reasonHtml = esc_html__('Locked once saved, to keep your document numbering sequential. Click the pencil icon if you really need to change it.', WC_EL_INV_TEXTDOMAIN);
    echo wp_kses(\WcElectronInvoice\Functions\disabledFieldHint($reasonHtml), \WcElectronInvoice\Functions\disabledFieldHintAllowedHtml());
});

switch ($wc_el_inv_section) {
    // General Tab
    case 'setting_section_general' :
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_general',
            'section_title'    => '', //esc_html__('General options', WC_EL_INV_TEXTDOMAIN),
            'section_callback' => function () {
                $taxRegime  = get_option("wc_el_inv-general_store_tax_regime", false);
                $uidOption  = (int)get_option('pop_account_user_id', false);
                $licenseKey = OptionPage::init()->getOptions('license_key') ?? null;

                if ($licenseKey && $uidOption && $uidOption > 0) :

                    if (in_array($taxRegime, ['RF19', 'RF02'])) {
                        $taxProviderWC     = TaxesQuery::instance()->getTaxProvider('woocommerce');
                        $taxProviderPMPro  = TaxesQuery::instance()->getTaxProvider('pmpro');
                        $taxProviderCozmos = TaxesQuery::instance()->getTaxProvider('cozmoslabspms');

                        $taxEnable = false;
                        if (! empty($taxProviderWC) && 'yes' === $taxProviderWC->is_tax_enabled()) {
                            $taxEnable = true;
                        } elseif (! empty($taxProviderPMPro) && 'yes' === $taxProviderPMPro->is_tax_enabled()) {
                            $taxEnable = true;
                        } elseif (! empty($taxProviderCozmos) && 'yes' === $taxProviderCozmos->is_tax_enabled()) {
                            $taxEnable = true;
                        }
                        if ($taxEnable) {
                            echo sprintf('<div style="margin:0 8px 10px;" class="pop-notice notice-error"><p>%s %s</p></div>',
                                wp_kses(\WcElectronInvoice\Functions\popActionIcon('info'), \WcElectronInvoice\Functions\popActionIconAllowedHtml()),
                                esc_html__('For the selected tax regimes (RF19 – Forfettario, RF02 – Minimi), taxes must be disabled in your store settings. If taxes remain enabled, the system will generate orders that are inconsistent with the selected tax regime, which may lead to invalid invoices.',
                                    WC_EL_INV_TEXTDOMAIN)
                            );
                        }
                    }

                    echo sprintf('<div style="margin:0 8px;" class="pop-notice notice-info"><p>%s %s - <a target="_blank" href="https://popapi.io/ticket-support/">%s popapi.io</a></p></div>',
                        wp_kses(\WcElectronInvoice\Functions\popActionIcon('info'), \WcElectronInvoice\Functions\popActionIconAllowedHtml()),
                        esc_html__('If you need to modify this data, please go to the customer area and open a ticket.',
                            WC_EL_INV_TEXTDOMAIN),
                        esc_html_x('Support', 'help_link', WC_EL_INV_TEXTDOMAIN)
                    );
                endif;

                // One-time invitation to share anonymous usage data, right under the notice above
                // (absent from channel-vertical packages).
                if (class_exists('\WcElectronInvoice\UsageConsent')) {
                    \WcElectronInvoice\UsageConsent::renderInvitation();
                }
            },
            'section_page'     => 'wc_el_inv-options-page',
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'license_key_options_fields',
            'field_title'    => esc_html__('Api Key', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'id'          => 'wc_el_inv-settings-license_key',
                    'name'        => 'wc_el_inv-settings-license_key',
                    'description' => '(*) ' . esc_html__('Before changing the API key, create another key from the API panel of your account.',
                            WC_EL_INV_TEXTDOMAIN),
                    'attrs'       => array(
                        'readonly' => 'readonly',
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_general',
            'field_args'     => array('class' => 'license_key hidden'),
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'key_options_fields',
            'field_title'    => esc_html__('License key confirmation', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\KeyField(array(
                    'id'          => 'wc_el_inv-settings-key',
                    'name'        => 'wc_el_inv-settings-key',
                    'description' => esc_html__('NB: re-enter the license key for confirmation.',
                        WC_EL_INV_TEXTDOMAIN),
                    'attrs'       => array(
                        'readonly' => 'readonly',
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_general',
            'field_args'     => array('class' => 'license_key hidden'),
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'secret_key_options_fields',
            'field_title'    => esc_html__('Api Key', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => 'WcElectronInvoice\\Admin\\Settings\\Fields\\KeyField::secretKey',
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_general',
            'field_args'     => array('class' => 'secret_key hidden'),
        );
        // POP account disconnect -------------------- /
        $this->fieldsArgs[] = array(
            'field_id'       => 'pop_cloud_disconnect',
            'field_title'    => '',
            'field_callback' => function () {
                $uidOption  = (int)get_option('pop_account_user_id', false);
                $licenseKey = OptionPage::init()->getOptions('license_key') ?? null;

                echo '<div class="GeneralInvoiceData_output_fields">';
                if ($uidOption) {
                    $disconnect = esc_url_raw(wp_nonce_url(add_query_arg([
                        'page'       => 'wc_el_inv-options-page',
                        'tab'        => 'general',
                        'disconnect' => 'true',
                    ], admin_url('/admin.php')), 'wc_el_inv_pop_disconnect'));

                    $license_refresh_url = esc_url_raw(wp_nonce_url(add_query_arg([
                        'page'                => 'wc_el_inv-options-page',
                        'tab'                 => 'general',
                        'forced_level_update' => '1',
                    ], admin_url('/admin.php')), 'wc_el_inv_forced_level_update'));

                    $country        = strtoupper(trim((string)GeneralFields::getGeneralInvoiceOptionCountryState()));
                    $taxRegime      = \WcElectronInvoice\Functions\otherChannelsData('tax-regime');
                    $regime         = get_option("wc_el_inv-general_store_tax_regime", false);
                    $storeTaxRegime = $regime;
                    if ($regime && $country && is_array($taxRegime)) {
                        $regimeLabel        = null;
                        $taxRegimeByCountry = $taxRegime[$country] ?? null;
                        if (is_array($taxRegimeByCountry) &&
                            isset($taxRegimeByCountry[$regime])
                        ) {
                            $regimeLabel = $taxRegimeByCountry[$regime];
                        }

                        if (is_string($regimeLabel) && '' !== $regimeLabel) {
                            $storeTaxRegime = $regime . ' - ' . $regimeLabel;
                        }
                    }

                    $name    = get_option("wc_el_inv-general_store_your_name", '');
                    $surname = get_option("wc_el_inv-general_store_your_surname", '');
                    $company = get_option("wc_el_inv-general_store_company_name", '');
                    $vat     = get_option("wc_el_inv-general_store_vat_number", '');

                    echo '<div class="pop_account_panel">';
                    echo '<p style="margin-bottom:5px;font-size:13px;">';
                    // translators: 1: first name, 2: last name, 3: company name, 4: VAT number.
                    echo sprintf(esc_html__('You are logged in as %1$s %2$s (%3$s - %4$s)', WC_EL_INV_TEXTDOMAIN),
                        esc_html($name), esc_html($surname), esc_html($company), esc_html($vat));
                    echo '</p>';

                    echo '<p style="margin-bottom:5px;font-size:13px;">';
                    $licenseKey = OptionPage::init()->getOptions('license_key') ?? null;
                    echo sprintf('%s: <code>%s</code>', esc_html__('Active API key', WC_EL_INV_TEXTDOMAIN),
                        esc_html((string)$licenseKey));
                    echo '</p>';

                    echo '<p style="margin-bottom:25px;font-size:13px;">';
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo sprintf('<a id="change_api_key" href="javascript:;">%s</a> %s',
                        esc_html__('Click here', WC_EL_INV_TEXTDOMAIN),
                        esc_html__('if you want to change the API key', WC_EL_INV_TEXTDOMAIN));
                    echo '</p>';

                    $currentEnv = get_option('wc_el_inv_environment', 'live');
                    echo '<p class="wc_el_inv_environment_div">';
                    echo '<label for="wc_el_inv_environment"><b>' . esc_html__('Environment:',
                            WC_EL_INV_TEXTDOMAIN) . ' </b></label>';
                    echo '<select id="wc_el_inv_environment" name="wc_el_inv_environment">';
                    echo '<option value="live" ' . selected($currentEnv, 'live', false) . '>' . esc_html__('Live',
                            WC_EL_INV_TEXTDOMAIN) . '</option>';
                    echo '<option value="sandbox" ' . selected($currentEnv, 'sandbox',
                            false) . '>' . esc_html__('Sandbox', WC_EL_INV_TEXTDOMAIN) . '</option>';
                    echo '</select>';
                    echo '<span class="wc_el_inv_environment_button_wrap"><button class="button button-secondary" type="submit" id="save_environment">' . esc_html__('Save',
                            WC_EL_INV_TEXTDOMAIN) . '</button></span>';
                    echo '</p>';

                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo '<div class="pop_account_panel_actions" style="display: flex">';
                    echo sprintf('<a id="button_pop_cloud_license_refresh" class="button button-secondary" style="margin-right: 10px" href="%s">%s</a>',
                        esc_url($license_refresh_url),
                        esc_html__('Update license info', WC_EL_INV_TEXTDOMAIN)
                    );
                    echo sprintf('<a id="button_pop_cloud_disconnect" class="button button-primary" href="%s"><span class="dashicons dashicons-unlock"></span> %s</a>',
                        esc_url($disconnect),
                        esc_html__('Disconnect from POP', WC_EL_INV_TEXTDOMAIN)
                    );
                    echo '</div>';
                    echo '</div>';
                } else {
                    echo sprintf(
                        '<div class="pop-notice notice-info" style="margin:0 0 15px;"><p>%1$s %2$s <a href="%3$s">%4$s</a></p></div>',
                        wp_kses(\WcElectronInvoice\Functions\popActionIcon('info'), \WcElectronInvoice\Functions\popActionIconAllowedHtml()),
                        esc_html__('You can already fill in your fiscal data below to generate documents. Connect a POP account when you need to send them through one of the supported channels.',
                            WC_EL_INV_TEXTDOMAIN),
                        esc_url(\WcElectronInvoice\Admin\AdminRoute::url('wizard', array('wizard' => 'init'))),
                        esc_html__('Configure Account', WC_EL_INV_TEXTDOMAIN)
                    );
                }
                // Anonymous usage data setting (absent from channel-vertical packages).
                if (class_exists('\WcElectronInvoice\UsageConsent')) {
                    \WcElectronInvoice\UsageConsent::renderSetting();
                }
                // General invoice data
                if (class_exists('\WcElectronInvoice\Admin\Settings\TableFields') &&
                        method_exists('\WcElectronInvoice\Admin\Settings\TableFields', 'output')
                    ) {
                        $getPEPPOLPOPIntegrationData = \WcElectronInvoice\PeppolApi::getPEPPOLPOPIntegrationData();
                        $activeInvoiceChannel        = \WcElectronInvoice\Integrations::resolveActiveInvoiceChannel();
                        $taxRegime                   = \WcElectronInvoice\Functions\otherChannelsData('tax-regime');
                        $countryCode                 = GeneralFields::getGeneralInvoiceOptionCountryState() ?: 'IT';
                        $verificationField           = ! checkOptions('general') ? 'field-verification' : '';
                        $sanMarinoSupport            = \WcElectronInvoice\Functions\sanMarinoSupport();
                        $smCountry                   = $sanMarinoSupport->shopCountry;
                        $wc_el_inv_shopCountry                 = get_option('wc_el_inv-general_store_country', null);
                        // Channel-vertical build: the shop country is fixed to the target country
                        // and must not be editable (same lock behavior as a connected account).
                        $countryFieldLocked          = $uidOption || \WcElectronInvoice\Functions\targetLockedCountry() !== '';
                        $generalShopFields           = apply_filters('wc_el_inv-general_shop_fields', array(
                            // Invoice data
                            array(
                                'title' => '',
                                'type'  => 'title',
                                'desc'  => esc_html__(
                                    'This data will be used for the correct generation of XML and PDF documents',
                                    WC_EL_INV_TEXTDOMAIN
                                ),
                                'id'    => 'store_invoice',
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_country',
                                'type'              => 'select',
                                'title'             => esc_html__('Company registration country:',
                                    WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                'options'           => include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/companyCountries.php'),
                                'class'             => 'wc-enhanced-select ' . $verificationField,
                                'default'           => '',
                                'value'             => 'SM' === $smCountry ? $smCountry : $wc_el_inv_shopCountry,
                                'custom_attributes' => array(
                                    'disabled' => $countryFieldLocked ? 'disabled' : false,
                                    'readonly' => $countryFieldLocked ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_your_name',
                                'type'              => 'text',
                                'title'             => esc_html__('Name:', WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                'placeholder'       => '',
                                'default'           => '',
                                'class'             => $verificationField,
                                'custom_attributes' => array(
                                    'disabled' => $uidOption ? 'disabled' : false,
                                    'readonly' => $uidOption ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_your_surname',
                                'type'              => 'text',
                                'title'             => esc_html__('Surname:', WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                'placeholder'       => '',
                                'default'           => '',
                                'class'             => $verificationField,
                                'custom_attributes' => array(
                                    'disabled' => $uidOption ? 'disabled' : false,
                                    'readonly' => $uidOption ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_company_name',
                                'type'              => 'text',
                                'title'             => esc_html__('(*) Company Name:', WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                //esc_html__('Please enter your company name', WC_EL_INV_TEXTDOMAIN),
                                'placeholder'       => '',
                                'default'           => '',
                                'class'             => $verificationField,
                                'custom_attributes' => array(
                                    'required' => 'required',
                                    'disabled' => $uidOption ? 'disabled' : false,
                                    'readonly' => $uidOption ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_vat_number',
                                'type'              => 'text',
                                'title'             => esc_html__('(*) VAT number:', WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                //esc_html__('Please enter your VAT code (numbers only)', WC_EL_INV_TEXTDOMAIN),
                                'placeholder'       => '',
                                'default'           => '',
                                'class'             => $verificationField,
                                'custom_attributes' => array(
                                    'required' => 'required',
                                    'disabled' => $uidOption ? 'disabled' : false,
                                    'readonly' => $uidOption ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_tax_regime',
                                'type'              => 'select',
                                'title'             => esc_html__('(*) Tax Regime:', WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                'options'           => ! empty($taxRegime[$countryCode]) ? $taxRegime[$countryCode] : array(),
                                'class'             => 'wc-enhanced-select ' . $verificationField,
                                'default'           => '',
                                'custom_attributes' => array(
                                    'required' => 'required',
                                    'disabled' => $uidOption ? 'disabled' : false,
                                    'readonly' => $uidOption ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_phone',
                                'type'              => 'text',
                                'title'             => esc_html__('Phone number:', WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                'placeholder'       => '',
                                'default'           => '',
                                'custom_attributes' => array(
                                    'disabled' => $uidOption ? 'disabled' : false,
                                    'readonly' => $uidOption ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'id'                => 'wc_el_inv-general_store_email',
                                'type'              => 'text',
                                'title'             => esc_html__('Email address:', WC_EL_INV_TEXTDOMAIN),
                                'desc'              => '',
                                'placeholder'       => '',
                                'default'           => '',
                                'value'             => GeneralFields::getGeneralInvoiceOptionEmailAddress(),
                                'custom_attributes' => array(
                                    'disabled' => $uidOption ? 'disabled' : false,
                                    'readonly' => $uidOption ? 'readonly' : false,
                                ),
                            ),
                            array(
                                'type' => 'sectionend',
                                'id'   => 'store_invoice',
                            ),
                        ));

                        if ($uidOption) {
                            $generalShopFields = \WcElectronInvoice\Functions\injectDisabledFieldHint(
                                $generalShopFields,
                                esc_html__('Managed from your connected POP account - disconnect to edit it here.', WC_EL_INV_TEXTDOMAIN)
                            );
                        }

                        // Tax regime only applies to IT/ES (see inc/other-channels/tax-regime.php).
                        // Keep it visible before the country is first saved, so it is
                        // not hidden behind an extra save round-trip; hide it once a
                        // different country has actually been saved.
                        if (! empty($wc_el_inv_shopCountry) && ! in_array($wc_el_inv_shopCountry, ['IT', 'ES'], true)) {
                            $generalShopFields = array_values(array_filter($generalShopFields, static function ($field) {
                                return ! isset($field['id']) || 'wc_el_inv-general_store_tax_regime' !== $field['id'];
                            }));
                        }

                        // Company, transmitter and SdI / KSeF / Zoho panels of the invoice channels this package does not
                        // target: inc/other-channels, which a channel-vertical package leaves out.
                        $generalShopFieldsForIT = [];
                        $transmitterFields      = [];
                        $sdiViaPOPFields        = [];
                        $ksefViaPOPFields       = [];
                        $zohoViaPOPFields       = [];
                        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
                            include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/settings-general-fields.php');
                        }

                        $generalShopFieldsForDE = [];
                        $germanyViaPOPFields    = [];
                        if (\WcElectronInvoice\Functions\packageShips('germany-bundle')) {
                            include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/germany-bundle/settings-general-fields.php');
                        }

                        // PEPPOL
                        $peppolViaPOPFields = array(
                            // PEPPOL data
                            array(
                                'title' => sprintf('%s',
                                    esc_html__('PEPPOL:', WC_EL_INV_TEXTDOMAIN)),
                                'type'  => 'title',
                                'desc'  => sprintf('<div class="pop_api_info"><p><b>%s</b></p><p>%s</p><ul><li>%s</li></ul></div>',
                                    _x('Credit Usage Information for Each UBL Document', 'peppol_pop_api_info',
                                        WC_EL_INV_TEXTDOMAIN),
                                    _x("For every UBL document sent via the PEPPOL network, credits will be automatically deducted based on the services used. Here's how credit consumption works:",
                                        'peppol_pop_api_info', WC_EL_INV_TEXTDOMAIN),
                                    _x("- 1 credit is used for sending the UBL document through the PEPPOL network.",
                                        'peppol_pop_api_info',
                                        WC_EL_INV_TEXTDOMAIN),
                                ),
                                'id'    => 'peppol_via_pop_data',
                            ),
                            array(
                                'type'      => 'channel_card',
                                'id'        => 'peppol_via_pop_data',
                                'card_html' => \WcElectronInvoice\Functions\channelStatusCard(
                                    array(
                                        array(
                                            'label'  => esc_html__('Live', WC_EL_INV_TEXTDOMAIN),
                                            'active' => $getPEPPOLPOPIntegrationData->live_integration &&
                                                        $getPEPPOLPOPIntegrationData->active_plugin_integration,
                                            'fields' => array(
                                                array(esc_html__('Identifier scheme', WC_EL_INV_TEXTDOMAIN), (string)$getPEPPOLPOPIntegrationData->identifier_scheme),
                                                array(esc_html__('Identifier value', WC_EL_INV_TEXTDOMAIN), (string)$getPEPPOLPOPIntegrationData->identifier_value),
                                                array(esc_html__('UUID', WC_EL_INV_TEXTDOMAIN), (string)$getPEPPOLPOPIntegrationData->legal_entity_uuid),
                                                array(esc_html__('Address', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-peppol_le_address', '')),
                                                array(esc_html__('City', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-peppol_le_city', '')),
                                                array(esc_html__('ZipCode', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-peppol_le_zipcode', '')),
                                            ),
                                        ),
                                        array(
                                            'label'  => esc_html__('Sandbox', WC_EL_INV_TEXTDOMAIN),
                                            'active' => $getPEPPOLPOPIntegrationData->sandbox_integration &&
                                                        $getPEPPOLPOPIntegrationData->active_plugin_integration,
                                            'fields' => array(
                                                array(esc_html__('Identifier scheme', WC_EL_INV_TEXTDOMAIN), (string)$getPEPPOLPOPIntegrationData->identifier_scheme_sandbox),
                                                array(esc_html__('Identifier value', WC_EL_INV_TEXTDOMAIN), (string)$getPEPPOLPOPIntegrationData->identifier_value_sandbox),
                                                array(esc_html__('UUID', WC_EL_INV_TEXTDOMAIN), (string)$getPEPPOLPOPIntegrationData->legal_entity_uuid_sandbox),
                                                array(esc_html__('Address', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-peppol_le_address_sandbox', '')),
                                                array(esc_html__('City', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-peppol_le_city_sandbox', '')),
                                                array(esc_html__('ZipCode', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-peppol_le_zipcode_sandbox', '')),
                                            ),
                                        ),
                                    ),
                                    sprintf('<p class="pop_doc_links"><a target="_blank" href="' . WC_EL_INV_API_DOMAIN . '/my-account/api-integrations/">%s</a> | <a target="_blank" href="%s">%s</a></p>',
                                        __('Edit configuration', WC_EL_INV_TEXTDOMAIN),
                                        esc_url(\WcElectronInvoice\Functions\docsUrl('guides/integrations/peppol/')),
                                        __('Documentation', WC_EL_INV_TEXTDOMAIN)
                                    )
                                ),
                            ),
                            array(
                                'type' => 'sectionend',
                                'id'   => 'peppol_via_pop_data',
                            ),
                        );

                        // Not allowed PEPPOL data
                        if (! \WcElectronInvoice\Integrations::isUblCountry((string)$wc_el_inv_shopCountry)) {
                            $peppolViaPOPFields = [];
                        }

                        if (\WcElectronInvoice\Integrations::isGermanyBundleContext()) {
                            $peppolViaPOPFields = [];
                        } else {
                            $germanyViaPOPFields = [];
                        }


                        $sanMarinoSupport = \WcElectronInvoice\Functions\sanMarinoSupport();
                        $wc_el_inv_shopCountry      = get_option('wc_el_inv-general_store_country', null);
                        if ('IT' !== $wc_el_inv_shopCountry && 'SM' !== $sanMarinoSupport->shopCountry) {
                            // Reset array if country not IT
                            $transmitterFields = [];
                            $sdiViaPOPFields   = [];
                        } else {
                            // Reset array if country is IT
                            $peppolViaPOPFields  = [];
                            $germanyViaPOPFields = [];
                            $ksefViaPOPFields    = [];
                        }

                        if (\WcElectronInvoice\Integrations::CHANNEL_ZOHO === $activeInvoiceChannel) {
                            $transmitterFields   = [];
                            $sdiViaPOPFields     = [];
                            $peppolViaPOPFields  = [];
                            $germanyViaPOPFields = [];
                            $ksefViaPOPFields    = [];
                        }

                        // Fields posted through this form must use the nested
                        // wc_el_inv_options[...] name, or sanitizeOptions() never
                        // sees them in $input — same fix documented for dynamic
                        // JS checkboxes elsewhere in this settings form.
                        $optionsName    = $this->optionsName;
                        $nestFieldNames = static function (array $fields) use ($optionsName) {
                            foreach ($fields as &$field) {
                                if (! empty($field['id']) && empty($field['field_name'])) {
                                    $field['field_name'] = $optionsName . '[' . $field['id'] . ']';
                                }
                            }
                            unset($field);

                            return $fields;
                        };
                        // Integration status fields (SdI/PEPPOL/KSeF/Zoho "via POP")
                        // are informational only, never editable by the merchant —
                        // force-lock them regardless of connection status.
                        $lockIntegrationFields = static function (array $fields) {
                            foreach ($fields as &$field) {
                                if (isset($field['custom_attributes']) && is_array($field['custom_attributes'])) {
                                    if (array_key_exists('disabled', $field['custom_attributes'])) {
                                        $field['custom_attributes']['disabled'] = 'disabled';
                                    }
                                    if (array_key_exists('readonly', $field['custom_attributes'])) {
                                        $field['custom_attributes']['readonly'] = 'readonly';
                                    }
                                }
                            }
                            unset($field);

                            return $fields;
                        };

                        $generalShopFields      = $nestFieldNames($generalShopFields);
                        $generalShopFieldsForIT = $nestFieldNames($generalShopFieldsForIT);
                        $generalShopFieldsForDE = $nestFieldNames($generalShopFieldsForDE);
                        $transmitterFields      = $nestFieldNames($transmitterFields);

                        $sdiViaPOPFields     = $lockIntegrationFields($sdiViaPOPFields);
                        $peppolViaPOPFields  = $lockIntegrationFields($peppolViaPOPFields);
                        $germanyViaPOPFields = $lockIntegrationFields($germanyViaPOPFields);
                        $ksefViaPOPFields    = $lockIntegrationFields($ksefViaPOPFields);
                        $zohoViaPOPFields    = $lockIntegrationFields($zohoViaPOPFields);

                        // Transmitter data.
                        $generalShopFields = array_merge($generalShopFields, $generalShopFieldsForIT, $generalShopFieldsForDE,
                            $transmitterFields, $sdiViaPOPFields, $peppolViaPOPFields, $germanyViaPOPFields, $ksefViaPOPFields, $zohoViaPOPFields);
                        \WcElectronInvoice\Admin\Settings\TableFields::output((array)$generalShopFields);
                    }
                    echo '</div>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_general',
            'field_args'     => array('class' => 'pop_account'),
        );
        // ------------------------------------------- /
        break;
    // Numeration
    case 'setting_section_numeration':
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_numeration',
            'section_title'    => '', //esc_html__('Numeration', WC_EL_INV_TEXTDOMAIN),
            'section_callback' => '',
            'section_page'     => 'wc_el_inv-options-page',
        );
        // Global
        $this->fieldsArgs[] = array(
            'field_id'       => 'numeration_global_title',
            'field_title'    => sprintf('<h4>%s</h4>', esc_html__('Global', WC_EL_INV_TEXTDOMAIN)),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'number_digits_in_invoice_options_fields',
            'field_title'    => esc_html__('Number of digits (enter 4 to display 13 as 0013)', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'type'        => 'number',
                    'id'          => 'wc_el_inv-settings-number_digits_in_invoice',
                    'name'        => 'wc_el_inv-settings-number_digits_in_invoice',
                    'value'       => 3,
                    'description' => sprintf('%s',
                        esc_html__('Enter a value from 1 to 6.', WC_EL_INV_TEXTDOMAIN)
                    ),
                    'attrs'       => array(
                        'min' => 1,
                        'max' => 6,
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'number_digits'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'reset_numerations_year_change_options_fields',
            'field_title'    => esc_html__('Reset the numbers at each year change', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-reset_numerations_year_change',
                    'name'        => 'wc_el_inv-settings-reset_numerations_year_change',
                    'label'       => esc_html__('Reset the numbers', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('The numbering of invoices, receipts and credit notes will be reset every year on January 1st',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'reset_numerations'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'suffix_invoice_number_options_fields',
            'field_title'    => esc_html__('Suffix', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'id'          => 'wc_el_inv-settings-suffix_invoice_number',
                    'name'        => 'wc_el_inv-settings-suffix_invoice_number',
                    'description' => esc_html__('Enter a letter as a suffix (or select the option below "year as suffix")',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'suffix_invoice'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'suffix_year_invoice_number_options_fields',
            'field_title'    => esc_html__('Suffix year', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-suffix_year_invoice_number',
                    'name'        => 'wc_el_inv-settings-suffix_year_invoice_number',
                    'label'       => esc_html__('Set the year as a suffix', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Selecting the option, the year of order creation will be set as a suffix.',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'suffix_year'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'suffix_year_format_invoice_number_options_fields',
            'field_title'    => esc_html__('Format date', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Radio(array(
                    'id'          => 'wc_el_inv-settings-suffix_year_format_invoice_number',
                    'name'        => 'wc_el_inv-settings-suffix_year_format_invoice_number',
                    'description' => esc_html__('Set the year format', WC_EL_INV_TEXTDOMAIN),
                    'default'     => 'Y',
                    'options'     => array(
                        'y' => sprintf('<code>/%s</code>',
                            current_time('y')
                        ),
                        'Y' => sprintf('<code>/%s</code>',
                            current_time('Y')
                        ),
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'suffix_year_format'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_numeration_global_bottom',
            'field_title'    => '',
            'field_callback' => function () {
                echo '<hr>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        // Invoice
        $this->fieldsArgs[] = array(
            'field_id'       => 'numeration_invoice_title',
            'field_title'    => sprintf('<h4>%s</h4>', esc_html__('Invoice', WC_EL_INV_TEXTDOMAIN)),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'prefix_invoice_number_options_fields',
            'field_title'    => esc_html__('Prefix invoice', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'id'          => 'wc_el_inv-settings-prefix_invoice_number',
                    'name'        => 'wc_el_inv-settings-prefix_invoice_number',
                    'value'       => '',
                    'description' => null,
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'prefix_invoice'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'number_next_invoice_options_fields',
            'field_title'    => esc_html__('Number of the next invoice', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'type'        => 'number',
                    'id'          => 'wc_el_inv-settings-number_next_invoice',
                    'name'        => 'wc_el_inv-settings-number_next_invoice',
                    'value'       => 1,
                    'class'       => ! checkOptions('numeration') ? 'field-verification' : '',
                    'description' => sprintf('%s',
                        esc_html__('Enter a number from which to start generating the invoice numbering',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                    'attrs'       => array(
                        'required' => 'required',
                        'min'      => 1,
                        'disabled' => $wc_el_inv_invoiceNumberDisabled,
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'number_next_invoice'),
        );

        // Hook for extend invoice progressive number
        do_action('wc_el_inv-page_settings_fields_extend_invoice_progressive_number', $wc_el_inv_section, $this);

        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_numeration_invoice_bottom',
            'field_title'    => '',
            'field_callback' => function () {
                echo '<hr>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        // Receipt
        $this->fieldsArgs[] = array(
            'field_id'       => 'numeration_receipt_title',
            'field_title'    => sprintf('<h4>%s</h4>', esc_html__('Receipt', WC_EL_INV_TEXTDOMAIN)),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'prefix_receipt_number_options_fields',
            'field_title'    => esc_html__('Prefix receipt', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'id'          => 'wc_el_inv-settings-prefix_receipt_number',
                    'name'        => 'wc_el_inv-settings-prefix_receipt_number',
                    'value'       => '',
                    'description' => null,
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'prefix_receipt'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'number_next_receipt_options_fields',
            'field_title'    => esc_html__('Number of the next receipt', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'type'        => 'number',
                    'id'          => 'wc_el_inv-settings-number_next_receipt',
                    'name'        => 'wc_el_inv-settings-number_next_receipt',
                    'value'       => 1,
                    'description' => sprintf('%s',
                        esc_html__('Enter the starting number for receipt numbering (minimum 1). Receipts must always use their own separate numbering sequence.',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                    'attrs'       => array(
                        'required' => 'required',
                        'min'      => 1,
                        'disabled' => $wc_el_inv_receiptNumberDisabled,
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'number_next_receipt'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_numeration_receipt_bottom',
            'field_title'    => '',
            'field_callback' => function () {
                echo '<hr>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        // Credit note invoice
        $this->fieldsArgs[] = array(
            'field_id'       => 'numeration_credit_note_title',
            'field_title'    => sprintf('<h4>%s %s</h4>',
                esc_html__('Credit note', WC_EL_INV_TEXTDOMAIN),
                esc_html__('(relating to invoices)', WC_EL_INV_TEXTDOMAIN)
            ),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'prefix_credit_note_number_options_fields',
            'field_title'    => esc_html__('Prefix credit note', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'id'          => 'wc_el_inv-settings-prefix_credit_note_number',
                    'name'        => 'wc_el_inv-settings-prefix_credit_note_number',
                    'value'       => '',
                    'description' => null,
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'prefix_credit_note'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'numeration_credit_note_active',
            'field_title'    => esc_html__('Separate numbering', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-numeration_credit_note_active',
                    'name'        => 'wc_el_inv-settings-numeration_credit_note_active',
                    'label'       => esc_html__('Use separate numbering', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Selecting the option you will be able to define separate numbering',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'numeration_credit_note'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'number_next_credit_note_options_fields',
            'field_title'    => esc_html__('Number of the next credit note', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'type'        => 'number',
                    'id'          => 'wc_el_inv-settings-number_next_credit_note',
                    'name'        => 'wc_el_inv-settings-number_next_credit_note',
                    'value'       => 0,
                    'label'       => esc_html__('Numerator for credit notes generated from an invoice',
                        WC_EL_INV_TEXTDOMAIN),
                    'description' => sprintf('%s',
                        esc_html__('Enter a number from which to start generating the credit note numbering (set zero to use invoice numbering)',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                    'attrs'       => array(
                        'required' => 'required',
                        'min'      => 0,
                        'disabled' => $wc_el_inv_creditNoteNumberDisabled,
                        'readonly' => false,
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'number_next_credit_note'),
        );
        // Credit note receipt
        $this->fieldsArgs[] = array(
            'field_id'       => 'numeration_credit_note_receipt_title',
            'field_title'    => sprintf('<h4>%s %s</h4>',
                esc_html__('Credit note', WC_EL_INV_TEXTDOMAIN),
                esc_html__('(relating to receipts)', WC_EL_INV_TEXTDOMAIN)
            ),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'prefix_credit_note_receipt_number_options_fields',
            'field_title'    => esc_html__('Prefix credit note', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'id'          => 'wc_el_inv-settings-prefix_credit_note_receipt_number',
                    'name'        => 'wc_el_inv-settings-prefix_credit_note_receipt_number',
                    'value'       => '',
                    'description' => null,
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'prefix_credit_note_receipt'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'numeration_credit_note_receipt_active',
            'field_title'    => esc_html__('Separate numbering', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-numeration_credit_note_receipt_active',
                    'name'        => 'wc_el_inv-settings-numeration_credit_note_receipt_active',
                    'label'       => esc_html__('Use separate numbering', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Selecting the option you will be able to define separate numbering',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'numeration_credit_note_receipt'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'number_next_credit_note_receipt_options_fields',
            'field_title'    => esc_html__('Number of the next credit note', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'type'        => 'number',
                    'id'          => 'wc_el_inv-settings-number_next_credit_note_receipt',
                    'name'        => 'wc_el_inv-settings-number_next_credit_note_receipt',
                    'value'       => 0,
                    'label'       => esc_html__('Numerator for credit notes generated from a receipt',
                        WC_EL_INV_TEXTDOMAIN),
                    'description' => sprintf('%s',
                        esc_html__('Enter a number from which to start generating the credit note numbering (set zero to use invoice numbering)',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                    'attrs'       => array(
                        'required' => 'required',
                        'min'      => 0,
                        'disabled' => $wc_el_inv_creditNoteReceiptNumberDisabled,
                        'readonly' => false,
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_numeration',
            'field_args'     => array('class' => 'number_next_credit_note_receipt'),
        );
        break;
    // Invoice / Documents
    case 'setting_section_invoice':
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_invoice',
            'section_title'    => '', //esc_html__('Documents', WC_EL_INV_TEXTDOMAIN),
            'section_callback' => '',
            'section_page'     => 'wc_el_inv-options-page',
        );
        // Global
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_invoice',
            'field_title'    => sprintf('<h4>%s</h4>', esc_html__('Global', WC_EL_INV_TEXTDOMAIN)),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'disable_invoice_number_order_zero_options_fields',
            'field_title'    => esc_html__('Disable document if total zero', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-disable_invoice_number_order_zero',
                    'name'        => 'wc_el_inv-settings-disable_invoice_number_order_zero',
                    'label'       => esc_html__('Disable document', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Disable document and disable the number increment if order total is zero.',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'disable_invoice_number_order_zero'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'remove_product_from_invoice_is_total_zero_options_fields',
            'field_title'    => esc_html__('Remove products with a zero total the invoice', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-remove_product_from_invoice_is_total_zero',
                    'name'        => 'wc_el_inv-settings-remove_product_from_invoice_is_total_zero',
                    'label'       => esc_html__('Remove products', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Remove products with a zero total from the invoice',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'remove_product_from_invoice_is_total_zero'),
        );

        // Normative references of the Italian exempt transactions (N4, N5): see
        // inc/other-channels/settings-invoice-fields.php, which a channel-vertical package leaves out.
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/settings-invoice-fields.php');
        }
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_doc_global_bottom',
            'field_title'    => '',
            'field_callback' => function () {
                echo '<hr>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
        );
        // Save xml dir
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_xml_saving',
            'field_title'    => sprintf('<h4>%s</h4>', esc_html__('XML Directory', WC_EL_INV_TEXTDOMAIN)),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_saving_directory_xml_enable',
            'field_title'    => esc_html__('Enable saving to directory', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-invoice_saving_directory_xml_enable',
                    'name'        => 'wc_el_inv-settings-invoice_saving_directory_xml_enable',
                    'label'       => esc_html__('Enable saving',
                        WC_EL_INV_TEXTDOMAIN),
                    'description' => sprintf('%s',
                        esc_html__('By activating this option you can save the xml file in a directory on your server',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'invoice_product_meta'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_saving_directory_xml',
            'field_title'    => esc_html__('XML saving directory',
                WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'id'          => 'wc_el_inv-settings-invoice_saving_directory_xml',
                    'name'        => 'wc_el_inv-settings-invoice_saving_directory_xml',
                    'label'       => esc_html__('Please set the directory', WC_EL_INV_TEXTDOMAIN),
                    'description' => sprintf('%s',
                        esc_html__('Sets the directory for saving xml. the xml is saved when the order status changes to "completed".
                        the default directory is "wp-content/uploads/pop-invoice" - NB: if you use a custom directory the folder must be present on the server',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'invoice_ref_normative_N4'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_xml_saving_bottom',
            'field_title'    => '',
            'field_callback' => function () {
                echo '<hr>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
        );
        // PDF
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_pdf',
            'field_title'    => sprintf('<h4>%s</h4>', esc_html__('PDF Documents', WC_EL_INV_TEXTDOMAIN)),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_in_my_orders_options_fields',
            'field_title'    => esc_html__('My Orders documents', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-invoice_in_my_orders',
                    'name'        => 'wc_el_inv-settings-invoice_in_my_orders',
                    'label'       => esc_html__('Download PDF', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Activate to view the link to download the pdf in the list of orders in my account',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'invoice_in_my_orders'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_via_email_options_fields',
            'field_title'    => esc_html__('Email documents', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-invoice_via_email',
                    'name'        => 'wc_el_inv-settings-invoice_via_email',
                    'label'       => esc_html__('Proforma invoice via email', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Active the sending of the invoice/receipt in PDF format via e-mail upon completion of the order',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'invoice_via_email'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_html_options_fields',
            'field_title'    => esc_html__('HTML documents', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-invoice_html',
                    'name'        => 'wc_el_inv-settings-invoice_html',
                    'label'       => esc_html__('(*) Generate proforma in HTML', WC_EL_INV_TEXTDOMAIN),
                    'description' => sprintf('%s - (*) %s',
                        esc_html__('View the invoice (pdf) in HTML - (activate only if the PDF generation presents problems)',
                            WC_EL_INV_TEXTDOMAIN),
                        esc_html__('NB: by activating this option the document will not be attached to the email',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'invoice_html'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_pdf_logo_url_options_fields',
            'field_title'    => esc_html__('PDF Logo', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                    'type'        => 'url',
                    'id'          => 'wc_el_inv-settings-invoice_pdf_logo_url',
                    'name'        => 'wc_el_inv-settings-invoice_pdf_logo_url',
                    'description' => sprintf('%s - %s',
                        esc_html__('Enter the url of the logo for the invoice (.jpg format)',
                            WC_EL_INV_TEXTDOMAIN),
                        esc_html__('(Leave the field blank if you want the company name to be inserted as text)',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'invoice_pdf_logo'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_pdf_footer_options_fields',
            'field_title'    => esc_html__('PDF footer text', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\TextArea(array(
                    'id'          => 'wc_el_inv-settings-invoice_pdf_footer',
                    'name'        => 'wc_el_inv-settings-invoice_pdf_footer',
                    'description' => esc_html__('Enter the text for the PDF invoice footer.', WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
            'field_args'     => array('class' => 'invoice_pdf_footer'),
        );
        $this->fieldsArgs[] = array(
            'field_id'       => 'hr_pdf_bottom',
            'field_title'    => '',
            'field_callback' => function () {
                echo '<hr>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_invoice',
        );

        if ('IT' === \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState()) {
            // Stamp duty
            $this->fieldsArgs[] = array(
                'field_id'       => 'hr_stamp_duty',
                'field_title'    => sprintf('<h4>%s</h4>', esc_html__('Stamp duty', WC_EL_INV_TEXTDOMAIN)),
                'field_callback' => function () {
                },
                'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                'field_section'  => 'setting_section_invoice',
            );
            $this->fieldsArgs[] = array(
                'field_id'       => 'add_stamp_duty_options_fields',
                'field_title'    => esc_html__('Add virtual stamp duty on invoices', WC_EL_INV_TEXTDOMAIN),
                'field_callback' => array(
                    new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                        'id'          => 'wc_el_inv-settings-add_stamp_duty',
                        'name'        => 'wc_el_inv-settings-add_stamp_duty',
                        'label'       => esc_html__('Add virtual stamp', WC_EL_INV_TEXTDOMAIN),
                        'description' => esc_html__('The duty stamp must be applied when electronic invoices (and pdfs) are issued without VAT and if the amount exceeds 77.47€.',
                            WC_EL_INV_TEXTDOMAIN),
                    ), $this, $page),
                    'field',
                ),
                'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                'field_section'  => 'setting_section_invoice',
                'field_args'     => array('class' => 'add_stamp_duty'),
            );
        }

        /**
         * Extend options fields
         */
        do_action('wc_el_inv-page_setting_section_invoice', $wc_el_inv_section, $this->sectionArgs, $this->fieldsArgs);

        if ('IT' === \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState()) {
            // Close section
            if (! doing_action('wc_el_inv-page_setting_section_invoice')) {
                $this->fieldsArgs[] = array(
                    'field_id'       => 'hr_doc_stamp_duty_bottom',
                    'field_title'    => '',
                    'field_callback' => function () {
                        echo '<hr>';
                    },
                    'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                    'field_section'  => 'setting_section_invoice',
                );
            }
        }

        break;
    // Provider Integration
    case 'setting_section_provider-integration':
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_provider-integration',
            'section_title'    => '', //esc_html__('Checkout', WC_EL_INV_TEXTDOMAIN),
            'section_callback' => array($page, 'fieldsVatRules'),
            'section_page'     => 'wc_el_inv-options-page',
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'checkout_title',
            'field_title'    => sprintf('<h4>%s</h4>', esc_html__('Checkout', WC_EL_INV_TEXTDOMAIN)),
            'field_callback' => function () {
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_provider-integration',
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'invoice_required_options_fields',
            'field_title'    => esc_html__('VAT number for EU customers',
                WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Radio(array(
                    'id'          => 'wc_el_inv-settings-invoice_required',
                    'name'        => 'wc_el_inv-settings-invoice_required',
                    // The Italian rules (tax code, recipient code) belong to the channels this package may not ship.
                    'description' => \WcElectronInvoice\Functions\packageShips('other-channels')
                        ? \WcElectronInvoice\OtherChannels::euVatDescription()
                        : esc_html__('Applies to customers in EU countries. When set to Yes, they must choose the customer type and business customers (companies and freelancers) must enter their VAT number. When set to No, these fields are optional.',
                            WC_EL_INV_TEXTDOMAIN),
                    'default'     => 'not-required',
                    'class'       => ! checkOptions('checkout') ? 'field-verification' : '',
                    'options'     => array(
                        'required'     => esc_html__('Yes, make the fields required', WC_EL_INV_TEXTDOMAIN),
                        'not-required' => esc_html__('No, don\'t make the fields required', WC_EL_INV_TEXTDOMAIN),
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_provider-integration',
            'field_args'     => array('class' => 'invoice_required'),
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'hide_outside_ue_options_fields',
            'field_title'    => esc_html__('VAT number and tax code for non-EU customers',
                WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Radio(array(
                    'id'          => 'wc_el_inv-settings-hide_outside_ue',
                    'name'        => 'wc_el_inv-settings-hide_outside_ue',
                    'description' => '',
                    'default'     => 'hide',
                    'options'     => array(
                        'show' => esc_html__('Yes, show fields', WC_EL_INV_TEXTDOMAIN),
                        'hide' => esc_html__('No, don\'t show the fields',
                            WC_EL_INV_TEXTDOMAIN),
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_provider-integration',
            'field_args'     => array('class' => 'hide_outside_ue'),
        );
        // Tax code of a private customer: only where the shop manages it itself (Peppol and KSeF shops). Elsewhere the
        // tax code keeps its own rules and nothing is shown. The text names no invoice channel: this file ships in
        // every package. The filters wc_el_inv-tax_code_visible and wc_el_inv-tax_code_required keep the last word.
        if (\WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::isManagedContext()) {
            $this->fieldsArgs[] = array(
                'field_id'       => 'tax_code_private_options_fields',
                'field_title'    => esc_html__('Tax code for private customers', WC_EL_INV_TEXTDOMAIN),
                'field_callback' => array(
                    new \WcElectronInvoice\Admin\Settings\Fields\Radio(array(
                        'id'          => 'wc_el_inv-settings-tax_code_private',
                        'name'        => 'wc_el_inv-settings-tax_code_private',
                        'description' => esc_html__('What a private customer is asked for in the tax code field at checkout. Companies and freelancers never see this field. A required tax code is asked only in the countries where the checkout shows the field: with "No, don\'t show the fields" in the setting above, customers outside the EU do not see it and are never asked for it, so "Required in all countries where the field is shown" then means the EU countries.',
                            WC_EL_INV_TEXTDOMAIN),
                        'default'     => \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::SETTING_OPTIONAL,
                        'options'     => array(
                            \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::SETTING_OPTIONAL    => esc_html__('Optional', WC_EL_INV_TEXTDOMAIN),
                            \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::SETTING_HIDDEN      => esc_html__('Not shown', WC_EL_INV_TEXTDOMAIN),
                            \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::SETTING_REQUIRED    => esc_html__('Required in all countries where the field is shown', WC_EL_INV_TEXTDOMAIN),
                            \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::SETTING_REQUIRED_EU => esc_html__('Required in EU countries', WC_EL_INV_TEXTDOMAIN),
                            \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::SETTING_REQUIRED_IT => esc_html__('Required in Italy only', WC_EL_INV_TEXTDOMAIN),
                        ),
                    ), $this, $page),
                    'field',
                ),
                'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                'field_section'  => 'setting_section_provider-integration',
                'field_args'     => array('class' => 'tax_code_private'),
            );
        }
        // Invoice billing fields position
        $this->fieldsArgs[] = array(
            'field_id'       => 'billing_fields_position_options_fields',
            'field_title'    => esc_html__('Position of the fields (e-invoice) in the checkout form',
                WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Radio(array(
                    'id'          => 'wc_el_inv-settings-billing_fields_position',
                    'name'        => 'wc_el_inv-settings-billing_fields_position',
                    'description' => '',
                    'default'     => 'bottom',
                    'options'     => array(
                        'top'    => sprintf('<img title="%1$s" alt="%1$s" width="80" src="%2$s"><br>%1$s',
                            esc_html__('Place on the head', WC_EL_INV_TEXTDOMAIN),
                            esc_url(WC_EL_INV_URL . 'assets/images/top.png')
                        ),
                        'bottom' => sprintf('<img title="%1$s" alt="%1$s" width="80" src="%2$s"><br>%1$s',
                            esc_html__('Place on the bottom', WC_EL_INV_TEXTDOMAIN),
                            esc_url(WC_EL_INV_URL . 'assets/images/bottom.png')
                        ),
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_provider-integration',
            'field_args'     => array('class' => 'billing_fields_position'),
        );
        // Billing type list
        $this->fieldsArgs[] = array(
            'field_id'       => 'billing_invoice_type_list_options_fields',
            'field_title'    => esc_html__('Customer type list', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\TextArea(array(
                    'id'           => 'wc_el_inv-settings-billing_invoice_type_list',
                    'name'         => 'wc_el_inv-settings-billing_invoice_type_list',
                    'description'  => sprintf('%s - %s - %s',
                        esc_html__('Enter the list in the order you prefer (remember that the "company, freelance, private" keys cannot be modified)',
                            WC_EL_INV_TEXTDOMAIN),
                        esc_html__('Format: (key:Label) enter one "key:Label" per line without spaces',
                            WC_EL_INV_TEXTDOMAIN),
                        esc_html__('To insert label composed of multiple words, use "_" e.g. Custom_customer',
                            WC_EL_INV_TEXTDOMAIN)
                    ),
                    'value'        => "private:Private\ncompany:Company\nfreelance:Freelance",
                    'allowed_html' => false,
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_provider-integration',
            'field_args'     => array('class' => 'invoice_type_list'),
        );
        // Checkbox checkout option
        $this->fieldsArgs[] = array(
            'field_id'       => 'invoice_choice_type_options_fields',
            'field_title'    => esc_html__('Invoice or Receipt', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                    'id'          => 'wc_el_inv-settings-invoice_choice_type',
                    'name'        => 'wc_el_inv-settings-invoice_choice_type',
                    'label'       => esc_html__('Activate the choice of receipt', WC_EL_INV_TEXTDOMAIN),
                    'description' => esc_html__('Activate the select for choosing the type of document (invoice or receipt)',
                            WC_EL_INV_TEXTDOMAIN) . ' - ' .
                                     esc_html__('Attention: if the customer chooses the receipt in this case a tax document will have to be issued.',
                                         WC_EL_INV_TEXTDOMAIN
                                     ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_provider-integration',
            'field_args'     => array('class' => 'invoice_choice_type'),
        );
        // Recipient code (PEC/SDI) and tax code options: only for the invoice channels that collect them, see
        // inc/other-channels/settings-checkout-fields.php, which a channel-vertical package leaves out.
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/settings-checkout-fields.php');
        }
        break;
    // Xml Invoice Tab
    case 'setting_section_xml':
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_xml',
            'section_title'    => array(//esc_html__('Invoice table', WC_EL_INV_TEXTDOMAIN),
            ),
            // After option form
            'section_callback' => function () {
                new \WcElectronInvoice\Admin\Settings\Fields\XmlOrdersList();
            },
            'section_page'     => 'wc_el_inv-options-page',
        );
        break;
    // Advanced
    case 'setting_section_advanced':
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_advanced',
            'section_title'    => '',
            'section_callback' => function () {
                echo '<nav class="nav_section_advanced" id="wc_output_fields_nav"><ul>';
                /**
                 * Extend nav
                 */
                do_action('wc_el_inv-page_setting_provider_integration_nav');

                $sanMarinoSupport = \WcElectronInvoice\Functions\sanMarinoSupport();
                $wc_el_inv_shopCountry      = \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState();
                if ('IT' === $wc_el_inv_shopCountry || 'SM' === $sanMarinoSupport->shopCountry ||
                    in_array($wc_el_inv_shopCountry, \WcElectronInvoice\Xml\CreateXml::$allowedUBLZone)
                ) {
                    echo sprintf('<li><a href="#automatic-sending">%s</a></li>',
                        esc_html__('Automatic invoice sending', WC_EL_INV_TEXTDOMAIN)
                    );
                }

                echo sprintf('<li><a href="#webhook">%s</a></li>',
                    esc_html__('Webhook', WC_EL_INV_TEXTDOMAIN)
                );

                echo sprintf('<li><a href="#import-export">%s</a></li>',
                    esc_html__('Import/Export', WC_EL_INV_TEXTDOMAIN)
                );
                echo '</ul></nav>';
            },
            'section_page'     => 'wc_el_inv-options-page',
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'export_collections_options_fields',
            'field_title'    => esc_html__('Export options', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\TextArea(array(
                    'id'          => 'wc_el_inv-settings-export_collections',
                    'name'        => 'wc_el_inv-settings-export_collections',
                    'description' => esc_html__('Copy this collection of options to import your POP configuration into another installation',
                        WC_EL_INV_TEXTDOMAIN),
                    'value'       => OptionPage::init()->getOptionJsonCollections(),
                    'attrs'       => array(
                        'readonly' => 'readonly',
                    ),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_advanced',
            'field_args'     => array('class' => 'export_collections'),
        );
        $this->fieldsArgs[]                      = array(
            'field_id'       => 'import_collections_options_fields',
            'field_title'    => esc_html__('Import options', WC_EL_INV_TEXTDOMAIN),
            'field_callback' => array(
                new \WcElectronInvoice\Admin\Settings\Fields\TextArea(array(
                    'id'          => 'wc_el_inv-settings-import_collections',
                    'name'        => 'wc_el_inv-settings-import_collections',
                    'always_empty' => true,
                    'description' => esc_html__('Paste the options collection from another installation here to import the POP configuration',
                        WC_EL_INV_TEXTDOMAIN),
                ), $this, $page),
                'field',
            ),
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_advanced',
            'field_args'     => array('class' => 'import_collections'),
        );
        // Reverse charge
        $this->fieldsArgs[] = array(
            'field_id'       => 'reverse_charge_options_fields',
            'field_title'    => '',
            'field_callback' => function () {
                /**
                 * Extend fields
                 */
                do_action('wc_el_inv-page_setting_provider_integration_fields');
                /**
                 * Reverse options for all provider
                 */
                if (! \WcElectronInvoice\Functions\isWooCommerceActive() &&
                    \WcElectronInvoice\Functions\haveAnActiveProvider() &&
                    in_array(\WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState(),
                        \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getEuCountries())
                ) {
                    add_action('wc_el_inv-page_setting_provider_integration_fields', function () {
                        $wc_el_inv_shopCountry = \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState();
                        if ('ES' === $wc_el_inv_shopCountry) {
                            $nature = \WcElectronInvoice\Functions\otherChannelsData('nature-es');
                        } else {
                            $nature = \WcElectronInvoice\Functions\otherChannelsData('nature');
                        }
                        echo '<div class="ReverseChargeData_output_fields">';
                        $taxInvoiceFields = apply_filters('wc_el_inv-reverse_charge_inputs_args', array(
                            array(
                                'title_html' => esc_html__('Reverse Charge', WC_EL_INV_TEXTDOMAIN),
                                'type'       => 'title',
                                'desc'       => '',
                                'id'         => 'reverse_charge_invoice',
                            ),

                            ...\WcElectronInvoice\WooCommerce\Fields\ReverseChargeSettings::getSettingsMappingFields(
                                ! empty($nature) ? $nature : array(),
                                array(),
                                $wc_el_inv_shopCountry
                            ),

                            array(
                                'type' => 'sectionend',
                                'id'   => 'tax_invoice',
                            ),
                        ));
                        // Reverse Charge fields
                        \WcElectronInvoice\Admin\Settings\TableFields::output((array)$taxInvoiceFields);
                        echo '</div>';
                    });
                }
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_advanced',
            'field_args'     => array('class' => 'reverse_charge'),
        );
        // Automatic sending
        $this->fieldsArgs[] = array(
            'field_id'       => 'automatic_sending_options_fields',
            'field_title'    => '',
            'field_callback' => function () {
                $sanMarinoSupport = \WcElectronInvoice\Functions\sanMarinoSupport();
                $wc_el_inv_shopCountry      = \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState();

                $getPEPPOLPOPIntegrationData = \WcElectronInvoice\PeppolApi::getPEPPOLPOPIntegrationData();
                $activeInvoiceChannel        = \WcElectronInvoice\Integrations::resolveActiveInvoiceChannel();
                echo '<div class="AutomaticInvoiceSending_output_fields">';

                $statusDesc = $timeDesc = '';
                $automaticSendingEnabled = true;

                // Descriptions and readiness of the invoice channels this package does not target (Zoho, SdI, KSeF):
                // see inc/other-channels/settings-auto-sending.php, which a channel-vertical package leaves out.
                $otherAutoSending = \WcElectronInvoice\Functions\packageShips('other-channels')
                    ? include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/settings-auto-sending.php')
                    : null;

                if (null !== $otherAutoSending) {
                    $statusDesc              = $otherAutoSending['status'];
                    $timeDesc                = $otherAutoSending['time'];
                    $automaticSendingEnabled = $automaticSendingEnabled && $otherAutoSending['enabled'];
                } elseif (in_array($wc_el_inv_shopCountry, \WcElectronInvoice\Xml\CreateXml::$allowedUBLZone)) {
                    $statusDesc = esc_html__('Select the order status (e.g., completed, processing, etc.) that should trigger the automatic invoice submission via PEPPOL. When an order reaches the selected status, a cron job will be scheduled to automatically send the invoice through the PEPPOL network.',
                        WC_EL_INV_TEXTDOMAIN);
                    $timeDesc   = esc_html__('Specify how many hours should pass after the selected order status is set before automatically sending the invoice via PEPPOL. The value defines the delay time, in hours, before the cron job for invoice submission through the PEPPOL network is triggered.',
                        WC_EL_INV_TEXTDOMAIN);
                    $automaticSendingEnabled = $automaticSendingEnabled &&
                                               $getPEPPOLPOPIntegrationData->active_plugin_integration &&
                                               $getPEPPOLPOPIntegrationData->peppol_integration;
                }

                $sdiPOPAutomations = apply_filters('wc_el_inv-automatic_sending_inputs_args', array(
                    array(
                        'title_html' => esc_html__('Automations', WC_EL_INV_TEXTDOMAIN),
                        'type'       => 'title',
                        'desc'       => '',
                        'id'         => 'automatic_sending_invoice',
                    ),
                    array(
                        'id'                => 'wc_el_inv-enable_automatic_sending',
                        'type'              => 'checkbox',
                        'title'             => esc_html__('Automatic sending:', WC_EL_INV_TEXTDOMAIN),
                        'desc'              => esc_html__('Enable automatic sending', WC_EL_INV_TEXTDOMAIN),
                        'class'             => 'enable-automatic-sending',
                        'desc_tip'          => false,
                        'default'           => '',
                        'custom_attributes' => array(
                            $automaticSendingEnabled ? false : 'disabled' => 'disabled',
                            $automaticSendingEnabled ? false : 'readonly' => 'readonly',
                        ),
                    ),
                    array(
                        'id'                => 'wc_el_inv-automatic_sending_status',
                        'type'              => 'select',
                        'title'             => esc_html__('Auto-send status:', WC_EL_INV_TEXTDOMAIN),
                        'desc'              => '<small>' . $statusDesc . '</small>',
                        'options'           => apply_filters('wc_el_inv-sdi_pop_cron_job_statuses', [
                            'completed'  => __('Completed', WC_EL_INV_TEXTDOMAIN),
                            'processing' => __('Processing', WC_EL_INV_TEXTDOMAIN),
                        ]),
                        'class'             => 'wc-enhanced-select automatic-sending-status-select',
                        'desc_tip'          => false,
                        'default'           => '',
                        'custom_attributes' => array(
                            $automaticSendingEnabled ? false : 'disabled' => 'disabled',
                            $automaticSendingEnabled ? false : 'readonly' => 'readonly',
                        ),
                    ),
                    array(
                        'id'                => 'wc_el_inv-automatic_sending_time',
                        'type'              => 'number',
                        'title'             => esc_html__('Delay before sending (in hours)', WC_EL_INV_TEXTDOMAIN),
                        'desc'              => '<small>' . $timeDesc . '</small>',
                        'class'             => 'automatic-sending-time',
                        'desc_tip'          => false,
                        'default'           => '1',
                        'custom_attributes' => array(
                            $automaticSendingEnabled ? false : 'disabled' => 'disabled',
                            $automaticSendingEnabled ? false : 'readonly' => 'readonly',
                        ),
                    ),
                    array(
                        'type' => 'sectionend',
                        'id'   => 'automatic_sending',
                    ),
                ));

                if (! $automaticSendingEnabled) {
                    $sdiPOPAutomations = \WcElectronInvoice\Functions\injectDisabledFieldHint(
                        $sdiPOPAutomations,
                        esc_html__('Activate the corresponding delivery channel in your POP account first to turn this on.', WC_EL_INV_TEXTDOMAIN)
                    );
                }

                \WcElectronInvoice\Admin\Settings\TableFields::output((array)$sdiPOPAutomations);
                echo '</div>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_advanced',
            'field_args'     => array('class' => 'automatic_sending'),
        );
        // Webhook
        $this->fieldsArgs[] = array(
            'field_id'       => 'pop_webhook_options_fields',
            'field_title'    => '',
            'field_callback' => function () {
                echo '<div class="POPWebhook_output_fields">';
                $popWebhook = apply_filters('wc_el_inv-pop_webhook_inputs_args', array(
                    array(
                        'title_html' => esc_html__('Webhook', WC_EL_INV_TEXTDOMAIN),
                        'type'       => 'title',
                        'desc'       => '',
                        'id'         => 'pop_webhook',
                    ),
                    array(
                        'id'       => 'wc_el_inv-enable_pop_webhook',
                        'type'     => 'checkbox',
                        'title'    => esc_html__('Active:', WC_EL_INV_TEXTDOMAIN),
                        'desc'     => esc_html__('Enable webhook', WC_EL_INV_TEXTDOMAIN),
                        'class'    => 'enable-pop-webhook',
                        'desc_tip' => false,
                        'default'  => '',
                    ),
                    array(
                        'id'          => 'wc_el_inv-pop_webhook_id',
                        'type'        => 'text',
                        'title'       => esc_html__('Webhook id', WC_EL_INV_TEXTDOMAIN),
                        'desc'        => '<small>' . esc_html__('Copy the webhook id from your account > integrations > webhook and enter the id you want to activate here.',
                                WC_EL_INV_TEXTDOMAIN) . '</small>',
                        'class'       => 'pop-webhook-id',
                        'desc_tip'    => false,
                        'default'     => '',
                        'placeholder' => 'popWh_9fuitylf',
                    ),
                    array(
                        'id'       => 'wc_el_inv-enable_automatic_sending_webhook',
                        'type'     => 'checkbox',
                        'title'    => esc_html__('Automatic sending:', WC_EL_INV_TEXTDOMAIN),
                        'desc'     => esc_html__('Enable automatic sending', WC_EL_INV_TEXTDOMAIN),
                        'class'    => 'enable-automatic-sending',
                        'desc_tip' => false,
                        'default'  => '',
                    ),
                    array(
                        'id'       => 'wc_el_inv-automatic_sending_webhook_status',
                        'type'     => 'select',
                        'title'    => esc_html__('Auto-send status:', WC_EL_INV_TEXTDOMAIN),
                        'desc'     => '<small>' . esc_html__('Select the order status (e.g. completed, processing, etc.) that should trigger automatic sending of the xml invoice or JSON data. When an order reaches the selected status, a cron job will be scheduled to automatically send to the webhook.',
                                WC_EL_INV_TEXTDOMAIN) . '</small>',
                        'options'  => apply_filters('wc_el_inv-webhook_cron_job_statuses', [
                            'completed'  => __('Completed', WC_EL_INV_TEXTDOMAIN),
                            'processing' => __('Processing', WC_EL_INV_TEXTDOMAIN),
                        ]),
                        'class'    => 'wc-enhanced-select automatic-sending-status-select',
                        'desc_tip' => false,
                        'default'  => '',
                    ),
                    array(
                        'id'       => 'wc_el_inv-automatic_sending_webhook_time',
                        'type'     => 'number',
                        'title'    => esc_html__('Delay before sending (in hours)', WC_EL_INV_TEXTDOMAIN),
                        'desc'     => '<small>' . esc_html__('Specifies how many hours should elapse after the selected order status is set before automatically sending data to the webhook. The value defines the delay time, in hours, before the cron job is triggered to send.',
                                WC_EL_INV_TEXTDOMAIN) . '</small>',
                        'class'    => 'automatic-sending-time',
                        'desc_tip' => false,
                        'default'  => '1',
                    ),
                    array(
                        'type' => 'sectionend',
                        'id'   => 'pop_webhook',
                    ),
                ));
                \WcElectronInvoice\Admin\Settings\TableFields::output((array)$popWebhook);
                echo '</div>';
            },
            'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
            'field_section'  => 'setting_section_advanced',
            'field_args'     => array('class' => 'pop_webhook'),
        );
        break;
    // Addon
    case 'setting_section_addon':
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_addon',
            'section_title'    => array(),
            // After option form
            'section_callback' => function () {
                do_action('wc_el_inv-addon');
            },
            'section_page'     => 'wc_el_inv-options-page',
        );
        break;
    // Integrations
    case 'setting_section_integration':
        // @phpstan-ignore-next-line
        $this->sectionArgs['wc_el_inv_settings'] = array(
            'section_id'       => 'setting_section_integration',
            'section_title'    => array(),
            // After option form
            'section_callback' => function () {
                include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/integrations.php');
                do_action('wc_el_inv-integration');
            },
            'section_page'     => 'wc_el_inv-options-page',
        );
        break;
    default:
        // @phpstan-ignore-next-line
        $this->sectionArgs = array();
        // @phpstan-ignore-next-line
        $this->fieldsArgs[] = array();
        break;
}

/**
 * Extend options fields
 */
// @phpstan-ignore-next-line
do_action('wc_el_inv-page_settings_fields', $wc_el_inv_section, $this);
