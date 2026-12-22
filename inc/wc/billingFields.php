<?php
/**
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

// if WooCommerce isn't active, do not add any filters
if (! \WcElectronInvoice\Functions\isWooCommerceActive() && ! is_admin()) {
    return;
}

$page        = \WcElectronInvoice\Admin\Settings\OptionPage::init();
$wc_el_inv_countries   = new \WcElectronInvoice\Utils\Countries();
$wc_el_inv_euVat       = $wc_el_inv_countries->get_european_union_countries();
$wc_el_inv_userCountry = get_user_meta(get_current_user_id(), 'billing_country', true);

// What the checkout (or the address form) posted, only from a submission whose nonce checks out
$wc_el_inv_posted = \WcElectronInvoice\Functions\wcCheckoutPost(['billing_sdi_type', 'billing_country', 'billing_choice_type', 'action', 'billing_invoice_type']);

// Sdi required condition
$wc_el_inv_sdi           = $wc_el_inv_posted['billing_sdi_type'] ?? false;
$wc_el_inv_country       = $wc_el_inv_posted['billing_country'] ?? false;
$wc_el_inv_choiceDocType = sanitize_key($wc_el_inv_posted['billing_choice_type'] ?? '') ?: false;
$action                  = sanitize_key($wc_el_inv_posted['action'] ?? '') ?: false;
$wc_el_inv_sdiRequired   = 'edit_address' !== $action &&
                 (in_array($wc_el_inv_userCountry, $wc_el_inv_euVat, true) || in_array($wc_el_inv_country, $wc_el_inv_euVat, true)) &&
                 ('IT' === $wc_el_inv_userCountry || 'IT' === $wc_el_inv_country);

// Disable Pec Unique code option
$wc_el_inv_disablePecSdi = $page->getOptions('invoice_disable_pec_sdi');
// Disable Tax code option
$wc_el_inv_disableTaxCode = $page->getOptions('invoice_disable_cf');
// Choice type
$wc_el_inv_choiceType = $page->getOptions('invoice_choice_type');
// Hide extra UE
$wc_el_inv_hideExtraUe = $page->getOptions('hide_outside_ue');
$wc_el_inv_isPeppolContext = \WcElectronInvoice\Integrations::isPeppolContext();
$wc_el_inv_isKsefContext   = \WcElectronInvoice\Integrations::isKsefContext();

// Order billing type list
// Default list
$wc_el_inv_fieldsInvoiceTypeDefault = array(
    'private'   => esc_html__('Private', WC_EL_INV_TEXTDOMAIN),
    'company'   => esc_html__('Company', WC_EL_INV_TEXTDOMAIN),
    'freelance' => esc_html__('Freelance', WC_EL_INV_TEXTDOMAIN),
);
$wc_el_inv_billingTypeLists         = $page->getOptions('billing_invoice_type_list') ?: $wc_el_inv_fieldsInvoiceTypeDefault;
// Custom list
if ($wc_el_inv_billingTypeLists && ! is_array($wc_el_inv_billingTypeLists)) {
    $wc_el_inv_billingTypeLists = str_replace(' ', '|', trim($wc_el_inv_billingTypeLists));
    $wc_el_inv_billingTypeLists = explode('|', $wc_el_inv_billingTypeLists);
    if (is_array($wc_el_inv_billingTypeLists) && count($wc_el_inv_billingTypeLists) <= 4 && count($wc_el_inv_billingTypeLists) > 0) {
        //$field0 = array('' => __('Customer type', WC_EL_INV_TEXTDOMAIN));
        $wc_el_inv_field1 = isset($wc_el_inv_billingTypeLists[0]) ? explode(':', $wc_el_inv_billingTypeLists[0]) : array();
        $wc_el_inv_field2 = isset($wc_el_inv_billingTypeLists[1]) ? explode(':', $wc_el_inv_billingTypeLists[1]) : array();
        $wc_el_inv_field3 = isset($wc_el_inv_billingTypeLists[2]) ? explode(':', $wc_el_inv_billingTypeLists[2]) : array();
        $wc_el_inv_field4 = isset($wc_el_inv_billingTypeLists[3]) ? explode(':', $wc_el_inv_billingTypeLists[3]) : array();
        // Mapping the fields
        if (! empty($wc_el_inv_field1)) {
            $wc_el_inv_field1 = array($wc_el_inv_field1[0] => \WcElectronInvoice\Functions\translateInvoiceTypeLabel(str_replace('_', ' ', $wc_el_inv_field1[1])));
        }
        if (! empty($wc_el_inv_field2)) {
            $wc_el_inv_field2 = array($wc_el_inv_field2[0] => \WcElectronInvoice\Functions\translateInvoiceTypeLabel(str_replace('_', ' ', $wc_el_inv_field2[1])));
        }
        if (! empty($wc_el_inv_field3)) {
            $wc_el_inv_field3 = array($wc_el_inv_field3[0] => \WcElectronInvoice\Functions\translateInvoiceTypeLabel(str_replace('_', ' ', $wc_el_inv_field3[1])));
        }
        if (! empty($wc_el_inv_field4)) {
            $wc_el_inv_field4 = array($wc_el_inv_field4[0] => \WcElectronInvoice\Functions\translateInvoiceTypeLabel(str_replace('_', ' ', $wc_el_inv_field4[1])));
        }
        $wc_el_inv_fieldsInvoiceType = array_merge($wc_el_inv_field1, $wc_el_inv_field2, $wc_el_inv_field3, $wc_el_inv_field4);
    } else {
        $wc_el_inv_fieldsInvoiceType = $wc_el_inv_fieldsInvoiceTypeDefault;
    }
} else {
    $wc_el_inv_fieldsInvoiceType = $wc_el_inv_fieldsInvoiceTypeDefault;
}

// Option required
$wc_el_inv_requiredOption = 'required' === $page->getOptions('invoice_required') ?? false;
$type           = $wc_el_inv_posted['billing_invoice_type'] ?? false;

// Init VAT required
$wc_el_inv_required = (true === $wc_el_inv_requiredOption && ('freelance' === $type || 'company' === $type || '' === $type)) ?? false;

// Set required tax code
$wc_el_inv_requiredTaxCode = $wc_el_inv_required;
// Set not required if field disabled and private customer
if ('on' === $wc_el_inv_disableTaxCode && $type !== 'private') {
    $wc_el_inv_requiredTaxCode = false;
}

// Set required invoice type
$wc_el_inv_requiredInvoiceType = true;

// Set required choice type
$wc_el_inv_requiredChoiceType = true;

// Set not required vat and invoice type if no IT
// Used on process checkout
$wc_el_inv_requiredVat = $wc_el_inv_required;
if (false === $wc_el_inv_requiredOption && ($wc_el_inv_userCountry && 'IT' !== $wc_el_inv_userCountry || $wc_el_inv_country && 'IT' !== $wc_el_inv_country)) {
    $wc_el_inv_requiredVat         = false;
    $wc_el_inv_requiredChoiceType  = false;
    $wc_el_inv_requiredInvoiceType = false;
}

// Set not required for doc type is receipt
if ('receipt' === $wc_el_inv_choiceDocType) {
    $wc_el_inv_requiredInvoiceType = $wc_el_inv_sdiRequired = $wc_el_inv_requiredVat = $wc_el_inv_requiredTaxCode = false;
}

// Set required vat for Extra UE vat required (freelance and company)
if (! in_array($wc_el_inv_country, $wc_el_inv_euVat) && $wc_el_inv_requiredOption && $type !== 'private') {
    $wc_el_inv_requiredVat = true;
}

// Set Extra UE tax code required (private)
if (! in_array($wc_el_inv_country, $wc_el_inv_euVat) && $wc_el_inv_requiredOption && $type === 'private' && $wc_el_inv_choiceDocType !== 'receipt') {
    $wc_el_inv_requiredTaxCode = true;
}

// Check doc type and set required invoice type
if ('invoice' === $wc_el_inv_choiceDocType) {
    $wc_el_inv_requiredInvoiceType = true;
}

// No UE and hide set all fields not required
// Use on process checkout
if ('hide' === $wc_el_inv_hideExtraUe && ! in_array($wc_el_inv_country, $wc_el_inv_euVat)) {
    $wc_el_inv_requiredInvoiceType = $wc_el_inv_sdiRequired = $wc_el_inv_requiredVat = $wc_el_inv_requiredTaxCode = $wc_el_inv_requiredChoiceType = false;
}

// Extra-UE must never require POP fiscal fields.
if (! empty($wc_el_inv_country) && ! in_array($wc_el_inv_country, $wc_el_inv_euVat, true)) {
    $wc_el_inv_requiredInvoiceType = $wc_el_inv_sdiRequired = $wc_el_inv_requiredVat = $wc_el_inv_requiredTaxCode = $wc_el_inv_requiredChoiceType = false;
}

// The tax code (codice fiscale) is an Italian concept: never required outside Italy,
// even when the option makes the fields required (only the VAT number follows the option).
if (! \WcElectronInvoice\WooCommerce\Fields\FiscalFieldRules::taxCodeCanBeRequired($wc_el_inv_country)) {
    $wc_el_inv_requiredTaxCode = false;
}

// No IT and hide set choice type field not required
// Used on process checkout
if ('hide' === $wc_el_inv_hideExtraUe && ! empty($wc_el_inv_country) && 'IT' !== $wc_el_inv_country) {
    $wc_el_inv_requiredChoiceType = false;
}

// Empty type required false
if (! $type) {
    $wc_el_inv_sdiRequired = $wc_el_inv_requiredVat = $wc_el_inv_requiredTaxCode = false;
}

// Private or custom no sdi required
if (($type !== 'company' && $type !== 'freelance')) {
    $wc_el_inv_sdiRequired = false;
}

/**
 * POP billing Fields
 */
$wc_el_inv_choiceInputType  = apply_filters('wc_el_inv-billing_choice_type', 'select'); // select or radio
$wc_el_inv_invoiceInputType = apply_filters('wc_el_inv-billing_invoice_type', 'select'); // select or radio

// Cached user level
$wc_el_inv_cachedLevel = get_option('pop_user_level');

$wc_el_inv_wcFields = array(
    // Choice document type
    'billing_choice_type'  => array(
        'id'          => 'billing_choice_type',
        'type'        => $wc_el_inv_choiceInputType, // select or radio
        'class'       => array(
            'wp_pop-' . WC_EL_INV_VERSION_CLASS . '__level_' . $wc_el_inv_cachedLevel,
            'wc_el_inv-type-field',
            'form-row-wide',
            'radio' === $wc_el_inv_choiceInputType ? 'form-radio_fields' : '',
        ),
        'label'       => esc_html__('Choose the type of document', WC_EL_INV_TEXTDOMAIN),
        'description' => '',
        'placeholder' => esc_html__('Choose the type of document', WC_EL_INV_TEXTDOMAIN),
        'required'    => $wc_el_inv_requiredChoiceType,
        // Not logged user or unsaved choice_type
        'default'     => apply_filters('wc_el_inv-billing_choice_type_default',
            is_user_logged_in() ? get_user_meta(get_current_user_id(), 'billing_choice_type', true) : 'receipt'),
        'options'     => array(
            ''        => esc_html__('Choose the type of document', WC_EL_INV_TEXTDOMAIN),
            'receipt' => esc_html_x('Receipt', 'invoice_choice', WC_EL_INV_TEXTDOMAIN),
            'invoice' => esc_html_x('Invoice', 'invoice_choice', WC_EL_INV_TEXTDOMAIN),
        ),
    ),
    // Invoice type
    'billing_invoice_type' => array(
        'id'          => 'billing_invoice_type',
        'type'        => $wc_el_inv_invoiceInputType, // select or radio
        'class'       => array(
            'wp_pop-' . WC_EL_INV_VERSION_CLASS . '__level_' . $wc_el_inv_cachedLevel,
            'wc_el_inv-invoice-field',
            'form-row-wide',
            'radio' === $wc_el_inv_invoiceInputType ? 'form-radio_fields' : '',
        ),
        'label'       => esc_html__('Customer type', WC_EL_INV_TEXTDOMAIN),
        'description' => esc_html__('Please select Customer type', WC_EL_INV_TEXTDOMAIN),
        'placeholder' => esc_html__('Customer type', WC_EL_INV_TEXTDOMAIN),
        'required'    => $wc_el_inv_requiredInvoiceType,
        // Not logged user or unsaved invoice_type
        'default'     => apply_filters('wc_el_inv-billing_invoice_type_default',
            is_user_logged_in() ? get_user_meta(get_current_user_id(), 'billing_invoice_type', true) : 'private'),
        'options'     => $wc_el_inv_fieldsInvoiceType,
    ),
    // Sdi
    'billing_sdi_type'     => array(
        'id'          => 'billing_sdi_type',
        'type'        => 'text',
        'class'       => array(
            'wp_pop-' . WC_EL_INV_VERSION_CLASS . '__level_' . $wc_el_inv_cachedLevel,
            'wc_el_inv-sdi-field',
            'form-row-wide',
        ),
        'label'       => esc_html(\WcElectronInvoice\Functions\recipientCodeText('label')),
        'description' => esc_html(\WcElectronInvoice\Functions\recipientCodeText('description')),
        'placeholder' => esc_html(\WcElectronInvoice\Functions\recipientCodeText('placeholder')),
        'required'    => $wc_el_inv_sdiRequired,
    ),
    // Vat
    'billing_vat_number'   => array(
        'id'          => 'billing_vat_number',
        'type'        => 'text',
        'class'       => array(
            'wp_pop-' . WC_EL_INV_VERSION_CLASS . '__level_' . $wc_el_inv_cachedLevel,
            'wc_el_inv-vat-field',
            'form-row-wide',
        ),
        'label'       => esc_html__('VAT number', WC_EL_INV_TEXTDOMAIN),
        'description' => esc_html__('Please enter your VAT number (numbers only)', WC_EL_INV_TEXTDOMAIN),
        'placeholder' => esc_html__('VAT number', WC_EL_INV_TEXTDOMAIN),
        'required'    => $wc_el_inv_requiredVat,
    ),
    // Tax code
    'billing_tax_code'     => array(
        'id'          => 'billing_tax_code',
        'type'        => 'text',
        'class'       => array(
            'wp_pop-' . WC_EL_INV_VERSION_CLASS . '__level_' . $wc_el_inv_cachedLevel,
            'wc_el_inv-taxcode-field',
            'form-row-wide',
        ),
        'label'       => esc_html__('Tax Code', WC_EL_INV_TEXTDOMAIN),
        'description' => esc_html__('Please enter your Tax Code', WC_EL_INV_TEXTDOMAIN),
        'placeholder' => esc_html__('Tax Code', WC_EL_INV_TEXTDOMAIN),
        'required'    => $wc_el_inv_requiredTaxCode,
    ),
);

// Remove Choice type select
if ('on' !== $wc_el_inv_choiceType && ! is_admin()) {
    unset($wc_el_inv_wcFields['billing_choice_type']);
}

// billing_choice_type Unset empty value to checkout
if ('on' === $wc_el_inv_choiceType && ! is_admin()) {
    unset($wc_el_inv_wcFields['billing_choice_type']['options']['']);
}

// In PEPPOL or KSeF context the SDI field must not exist at all. The tax code is kept for a private
// customer (optional, unless the filter makes it required), see TaxCodePolicy: when the filter keeps it
// away the field does not exist, as before.
if ($wc_el_inv_isPeppolContext || $wc_el_inv_isKsefContext) {
    unset($wc_el_inv_wcFields['billing_sdi_type']);
    if (\WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::stripped('private')) {
        unset($wc_el_inv_wcFields['billing_tax_code']);
    } else {
        // Required only for a private customer who asks for an invoice (the posted type decides: the field
        // is hidden by the checkout script for the other types, so it can never be required for them).
        $wc_el_inv_wcFields['billing_tax_code']['required'] = 'private' === $type
            && 'receipt' !== $wc_el_inv_choiceDocType
            && \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::required(
                (string)($wc_el_inv_country ?: $wc_el_inv_userCountry ?: $wc_el_inv_countries->get_base_country()),
                'private'
            );
    }
}

// Disable "billing_sdi_type" field only in front.
if ('on' === $wc_el_inv_disablePecSdi && ! is_admin() && isset($wc_el_inv_wcFields['billing_sdi_type'])) {
    $wc_el_inv_wcFields['billing_sdi_type']['required'] = '';
    $wc_el_inv_wcFields['billing_sdi_type']['class'][]  = 'hide';
    $wc_el_inv_wcFields['billing_sdi_type']['type']     = 'hidden';
    $wc_el_inv_wcFields['billing_sdi_type']['value']    = '';
}

// Set current value for user logged in
$wc_el_inv_userID = get_current_user_id();
if(! is_admin() && is_user_logged_in() && $wc_el_inv_userID) {
    if ('on' === $wc_el_inv_choiceType) {
        $wc_el_inv_wcFields['billing_choice_type']['value'] = get_user_meta($wc_el_inv_userID, 'billing_choice_type', true);
    }
    $wc_el_inv_wcFields['billing_invoice_type']['value'] = get_user_meta($wc_el_inv_userID, 'billing_invoice_type', true);
    if (isset($wc_el_inv_wcFields['billing_sdi_type'])) {
        $wc_el_inv_wcFields['billing_sdi_type']['value'] = get_user_meta($wc_el_inv_userID, 'billing_sdi_type', true);
    }
    $wc_el_inv_wcFields['billing_vat_number']['value'] = get_user_meta($wc_el_inv_userID, 'billing_vat_number', true);
    if (isset($wc_el_inv_wcFields['billing_tax_code'])) {
        // The type saved in the profile decides: a company gets its VAT number, anyone else the tax code of the profile.
        $wc_el_inv_wcFields['billing_tax_code']['value'] = \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::profilePrefill(
            (string)$wc_el_inv_wcFields['billing_invoice_type']['value'],
            (string)get_user_meta($wc_el_inv_userID, 'billing_tax_code', true),
            (string)$wc_el_inv_wcFields['billing_vat_number']['value']
        );
    }
}

if ($wc_el_inv_isPeppolContext && isset($wc_el_inv_wcFields['billing_sdi_type'])) {
    $wc_el_inv_wcFields['billing_sdi_type']['value'] = '';
}

add_filter('wc_el_inv-billing_fields', function ($billingFields) use ($wc_el_inv_wcFields) {
    return array_merge($billingFields, $wc_el_inv_wcFields);
});
