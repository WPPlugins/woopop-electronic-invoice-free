<?php
/**
 * filtersFront.php
 *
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

use WcElectronInvoice\WooCommerce\Fields\InvoiceFields;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

//
//  array(
//      'filter'        => '',
//      'callback'      => '',
//      'priority'      => '',
//      'accepted_args' => '',
//  )
//
$wc_el_inv_orderProvider    = new \WooPoPCozmosLabsPMS\Providers\OrdersProvider();
$wc_el_inv_productsProvider = new \WooPoPCozmosLabsPMS\Providers\ProductsProvider();
$wc_el_inv_taxesProvider    = new \WooPoPCozmosLabsPMS\Providers\TaxesProvider();

$wc_el_inv_filters = array(
    'front' => array(
        'action' => array(

            // registering orders provider for PMS
            // registering here for xml and pdf preview and export
            array(
                'filter'        => 'wc_el_inv-enqueue_orders_provider',
                'callback'      => array($wc_el_inv_orderProvider, 'enqueue'),
                'priority'      => 11,
                'accepted_args' => 1,
            ),

            // save discount total and tax rate in payment meta
            array(
                'filter'        => 'pms_payment_insert',
                'callback'      => array($wc_el_inv_orderProvider, 'on_payment_insert'),
                'priority'      => 100,
                'accepted_args' => 2,
            ),

            // registering the products provider for PMS
            // registering in the front filters for XML and PDF preview and export
            array(
                'filter'        => 'wc_el_inv-enqueue_products_provider',
                'callback'      => array($wc_el_inv_productsProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            // registering the taxes provider for PMS
            // registering in the front filters for XML and PDF preview and export
            array(
                'filter'        => 'wc_el_inv-enqueue_taxes_provider',
                'callback'      => array($wc_el_inv_taxesProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            // The nonce of this plugin that goes with the invoice fields of the PMS forms: they are only read from a
            // submission that carries it. Printed on the same hooks PMS uses to print its extra fields, so it ends up
            // inside the same form.
            array(
                'filter'        => array(
                    'pms_register_form_bottom',
                    'pms_new_subscription_form_bottom',
                    'pms_upgrade_subscription_form_bottom',
                    'pms_renew_subscription_form_bottom',
                    'pms_retry_payment_form_bottom',
                    'pms_change_subscription_form_bottom',
                ),
                'callback'      => function () {
                    \WcElectronInvoice\MembershipCheckout::nonceField(\WcElectronInvoice\MembershipCheckout::PMS);
                },
                'priority'      => 49,
                'accepted_args' => 0,
            ),

            // PMS logs a new customer in right after it creates the account (automatic login), so a payment step that
            // fails prints the form again for a logged-in customer. The nonce of this plugin in that form must follow
            // the new session, or the next attempt loses the invoice fields (see MembershipCheckout::followLogin()).
            array(
                'filter'        => 'pms_register_form_after_create_user',
                'callback'      => array(\WcElectronInvoice\MembershipCheckout::class, 'followLogin'),
                'priority'      => 1,
                'accepted_args' => 0,
            ),

            // Frontend admin hint when PMS Tax & EU VAT is disabled and POP fiscal fields cannot render.
            array(
                'filter'        => array(
                    'pms_register_form_extra',
                    'pms_new_subscription_form_extra',
                    'pms_upgrade_subscription_form_extra',
                    'pms_change_subscription_form_extra',
                    'pms_renew_subscription_form_extra',
                    'pms_member_account_before_subscriptions_tab',
                    'pms_member_account_before_profile_tab',
                    'pms_member_account_before_payments_tab',
                ),
                'callback'      => function () {
                    static $printed = false;

                    if ( $printed || ! current_user_can( 'manage_options' ) ) {
                        return;
                    }

                    $taxModuleEnabled = function_exists( 'pms_in_tax_eu_vat_enabled' )
                        ? (bool) pms_in_tax_eu_vat_enabled()
                        : (bool) \WooPoPCozmosLabsPMS\Providers\TaxesProvider::get_tax_settings( 'enable_tax', false );

                    if ( $taxModuleEnabled ) {
                        return;
                    }

                    $printed = true;

                    echo '<div class="pop-notice notice-warning pms-notice"><p>' .
                         esc_html__(
                             'POP billing fields are hidden because the Paid Member Subscriptions module "Tax & EU VAT" is not active. Enable it to collect fiscal billing data on subscription forms.',
                             WC_EL_INV_TEXTDOMAIN
                         ) .
                         '</p></div>';
                },
                'priority'      => 5,
                'accepted_args' => 0,
            ),

            // validate vat number
            array(
                'filter'        => array(
                    'pms_payment_insert',
                    'pms_member_subscription_update',
                ),
                'callback'      => function ($payID, $data) {
                    // What the PMS form posted, only from a submission that carries the nonce of this plugin
                    // (settled before PMS logged the customer in).
                    $posted               = \WcElectronInvoice\MembershipCheckout::posted(\WcElectronInvoice\MembershipCheckout::PMS, \WcElectronInvoice\MembershipCheckout::PMS_FIELDS);
                    $country              = ($posted['pms_billing_country'] ?? '') ?: false;
                    $vatNumber            = ($posted['pms_vat_number'] ?? '') ?: false;
                    $customerInvoiceType  = ($posted['pms_invoice_type'] ?? '') ?: false;

                    if (! $country && ! $vatNumber) {
                        return false;
                    }

                    $sanMarinoSupport = \WcElectronInvoice\Functions\sanMarinoSupport($customerInvoiceType, $country);

                    // Country IT return no SM
                    if ('SM' !== $sanMarinoSupport->shopCountry && 'IT' === $country) {
                        return;
                    }

                    $vatNumber = str_replace($country, '', (string) $vatNumber);

                    // Only EU VAT numbers can be VIES validated, non-EU customers keep the plain extra_ue mapping.
                    $vies = null;
                    if (\WcElectronInvoice\Functions\shouldCheckViesForReverseCharge($country, $customerInvoiceType, $vatNumber)) {
                        $vies = InvoiceFields::viesCheck($vatNumber, $country);
                    }

                    // Mapping type used for retrieved nature or ref normative value
                    $mappingType = \WcElectronInvoice\Functions\reverseChargeMappingType($country, $customerInvoiceType, $vies);

                    $nature            = WcElectronInvoice\WooCommerce\Fields\TaxFields::getReverseChargeNature($mappingType);
                    $refNormative      = WcElectronInvoice\WooCommerce\Fields\TaxFields::getReverseChargeRefNormative($mappingType);
                    $refNormativeValue = esc_html($refNormative);

                    if ('SM' === $sanMarinoSupport->shopCountry) {
                        $nature            = $sanMarinoSupport->nature;
                        $refNormativeValue = $sanMarinoSupport->refNormative;
                    }

                    if ('' !== $nature) {
                        $nature = apply_filters('wc_el_inv-before_nature_rc_pms_save', $nature, $payID, $data);
                        pms_update_payment_meta($payID, 'nature_rc', $nature);
                        if ('' !== $refNormativeValue) {
                            $refNormativeValue = apply_filters('wc_el_inv-before_ref_norm_rc_pms_save', $refNormativeValue, $payID, $data);
                            pms_update_payment_meta($payID, 'ref_norm_rc', $refNormativeValue);
                        }
                    }

                    pms_update_payment_meta($payID, 'order_vies_check', (bool) $vies);

                    $order         = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($payID, 'cozmoslabspms');
                    $numberInvoice = $order->get_meta('order_number_invoice') ?: null;
                    if ($order instanceof WooPoPCozmosLabsPMS\Providers\Order && ! $numberInvoice) {
                        $numerationType = $order->get_billing_choice_type() ?: 'invoice';
                        $number         = \WcElectronInvoice\Functions\getNextInvoiceNumber("number_next_{$numerationType}");
                        if ($number) {
                            // Set invoice number for order.
                            $order->update_meta('order_number_invoice', $number);
                            // Set formatted number
                            \WcElectronInvoice\Functions\setFormattedInvoiceNumber($order, $numerationType);
                            // Save
                            $order->save();
                        }
                    }
                },
                'priority'      => 99,
                'accepted_args' => 2,
            ),
        ),
        'filter' => array(
            array(
                'filter'        => 'pms_get_tax_extra_fields',
                'callback'      => array($wc_el_inv_orderProvider, 'tax_extra_fields'),
                'priority'      => 99,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'wc_el_inv-scripts_list',
                'callback'      => function ($scripts) {
                    $enqueueOnPmsRegister = false;
                    if (function_exists('pms_get_page')) {
                        $registerPageId = (int) pms_get_page('register');
                        $enqueueOnPmsRegister = $registerPageId > 0 && is_page($registerPageId);
                    }

                    // A PMS page that opens its plan form (a plan link or a PMS action) also needs the script. The
                    // arguments come from links built by PMS and by the site owner, which cannot carry a nonce of this
                    // plugin; they only decide whether to enqueue the script on this page view, nothing is changed,
                    // stored or exposed (documented in tests/WpOrgScannerEmulationTest.php).
                    $enqueueOnPmsRegister = $enqueueOnPmsRegister
                        || '' !== ( isset( $_GET['subscription_plan'] ) && is_scalar( $_GET['subscription_plan'] ) ? sanitize_key( wp_unslash( $_GET['subscription_plan'] ) ) : '' )
                        || '' !== ( isset( $_GET['pms-action'] ) && is_scalar( $_GET['pms-action'] ) ? sanitize_key( wp_unslash( $_GET['pms-action'] ) ) : '' );

                    $isSdiContext = \WcElectronInvoice\Integrations::isSdiContext();
                    $activeJsCfCheck = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('invoice_active_js_cf_check');
                    $loadCfScript = $isSdiContext && 'on' === $activeJsCfCheck
                        && \WcElectronInvoice\Functions\packageShips('codice-fiscale');
                    $scriptPath = \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath('assets/js/invoiceFields.js');
                    $scriptFile = \WooPoPCozmosLabsPMS\Plugin::getPluginDirUrl('assets/js/invoiceFields.js');
                    if (file_exists(\WooPoPCozmosLabsPMS\Plugin::getPluginDirPath('assets/js/invoiceFields.min.js'))) {
                        $scriptPath = \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath('assets/js/invoiceFields.min.js');
                        $scriptFile = \WooPoPCozmosLabsPMS\Plugin::getPluginDirUrl('assets/js/invoiceFields.min.js');
                    }
                    $scriptVer = file_exists($scriptPath) ? filemtime($scriptPath) : WC_EL_INV_VERSION;

                    return array_merge($scripts, array(
                        array(
                            'handle'    => 'wc_el_inv_cf',
                            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/cf/codice-fiscale.js'),
                            'deps'      => array(),
                            'ver'       => WC_EL_INV_VERSION,
                            'in_footer' => true,
                            'enqueue'   => $loadCfScript && $enqueueOnPmsRegister,
                        ),
                        // The tax code state per country, loaded before the invoice script (core file).
                        array(
                            'handle'    => 'wc_el_inv_tax_code_state',
                            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/taxCodeState.js'),
                            'deps'      => array(),
                            'ver'       => WC_EL_INV_VERSION,
                            'in_footer' => true,
                            'enqueue'   => $enqueueOnPmsRegister,
                        ),
                        array(
                            'handle'    => 'wc_el_inv_invoice',
                            'file'      => $scriptFile,
                            'deps'      => array('wc_el_inv_tax_code_state'),
                            'ver'       => $scriptVer,
                            'in_footer' => true,
                            'enqueue'   => $enqueueOnPmsRegister,
                        ),
                    ));
                },
                'priority'      => 99,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'wc_el_inv-scripts_localize_list',
                'callback'      => function ($scripts) {
                    $scripts['wc_el_inv_invoice'] = array_merge($scripts['wc_el_inv_invoice'], array(
                        'pop_invalid_tax_code'   => __('Please enter a valid Tax Code.', WC_EL_INV_TEXTDOMAIN),
                        'pop_invalid_vat_number' => __('Please enter a valid VAT number.', WC_EL_INV_TEXTDOMAIN),
                        'pop_invalid_sdi_pec'    => \WcElectronInvoice\Functions\recipientCodeText('invalid'),
                    ));

                    return $scripts;
                },
                'priority'      => 99,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'wc_el_inv-next_number_already_assigned',
                'callback'      => 'WooPoPCozmosLabsPMS\\Functions\\Utils::cozmosNextNumberAlreadyAssigned',
                'priority'      => 20,
                'accepted_args' => 3,
            ),
            array(
                'filter'        => 'wc_el_inv-next_number_last_assigned_candidate_for_series',
                'callback'      => 'WooPoPCozmosLabsPMS\\Functions\\Utils::cozmosLastAssignedCandidateForSeries',
                'priority'      => 20,
                'accepted_args' => 2,
            ),
            array(
                'filter'        => 'wc_el_inv-next_number_last_assigned_for_series',
                'callback'      => 'WooPoPCozmosLabsPMS\\Functions\\Utils::cozmosLastAssignedNumberForSeries',
                'priority'      => 20,
                'accepted_args' => 3,
            ),
        ),
    ),
);

add_filter('wc_el_inv-filters_front', function ($filtersFront) use ($wc_el_inv_filters) {
    $filtersFront['front']['action'] = array_merge($filtersFront['front']['action'], $wc_el_inv_filters['front']['action']);
    $filtersFront['front']['filter'] = array_merge($filtersFront['front']['filter'], $wc_el_inv_filters['front']['filter']);

    return $filtersFront;
}, 10, 1);
