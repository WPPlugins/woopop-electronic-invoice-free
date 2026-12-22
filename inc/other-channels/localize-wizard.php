<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Wizard texts of the invoice channels this package does not target (SdI, KSeF, the generic channel card that
// names Zoho) and of the Italian company data, for inc/localizeScripts.php. Each key is merged into the
// matching list of the wizard script data; the script copes with a missing key.
return array(
    'field_hints'     => array(
                'liquidation_status'       => __('Select LN if your company is not in liquidation status, or LS if it is in liquidation.', WC_EL_INV_TEXTDOMAIN),
                'province_business_register_office' => __('Select the two-digit code of the province where your company is incorporated at the Italian Register of Companies office, for example RM for Rome or MI for Milan.', WC_EL_INV_TEXTDOMAIN),
                'general_store_vat_number_transmitter' => __('Enter your EU VAT number or tax code. If the transmitting entity is the company itself, the tax code and transmitter ID should be the same.', WC_EL_INV_TEXTDOMAIN),
                'general_store_phone_transmitter' => __('Specify the phone number of the person in the company responsible for invoice transmission.', WC_EL_INV_TEXTDOMAIN),
                'general_store_email_transmitter' => __('Specify the email address of the department in the company responsible for invoice transmission.', WC_EL_INV_TEXTDOMAIN),
    ),
    'field_labels'    => array(
                'province_business_register_office'       => __('REA province', WC_EL_INV_TEXTDOMAIN),
                'rea_registration_number'                 => __('REA number', WC_EL_INV_TEXTDOMAIN),
                'liquidation_status'                      => __('Company liquidation status', WC_EL_INV_TEXTDOMAIN),
                'general_store_vat_number_transmitter'    => __('Transmitter ID', WC_EL_INV_TEXTDOMAIN),
                'general_store_phone_transmitter'         => __('Transmitter phone number', WC_EL_INV_TEXTDOMAIN),
                'general_store_email_transmitter'         => __('Transmitter email', WC_EL_INV_TEXTDOMAIN),
    ),
    'channel_labels'  => array(
                'active_sdipop_integration'    => __('Activate SdI (official channel, via POP)', WC_EL_INV_TEXTDOMAIN),
                'business_apply_signature'     => __('Apply digital signature before sending', WC_EL_INV_TEXTDOMAIN),
                'business_apply_legal_storage' => __('Apply legal storage for sent documents', WC_EL_INV_TEXTDOMAIN),
                'active_ksef_integration'      => __('Activate KSeF (official channel, via POP)', WC_EL_INV_TEXTDOMAIN),
                'ksef_le_address_line_1'       => __('Legal entity address', WC_EL_INV_TEXTDOMAIN),
                'ksef_le_city'                 => __('Legal entity city', WC_EL_INV_TEXTDOMAIN),
                'ksef_le_postcode'             => __('Legal entity postal code', WC_EL_INV_TEXTDOMAIN),
                'ksef_le_email'                => __('Legal entity contact email', WC_EL_INV_TEXTDOMAIN),
    ),
    'sidebar_context' => array(
                'sdi' => array(
                    'title' => __('Configure SdI electronic invoicing', WC_EL_INV_TEXTDOMAIN),
                    'intro' => __('This wizard guides you in enabling the Italian SdI channel, also valid for San Marino, directly from your site:', WC_EL_INV_TEXTDOMAIN),
                    'steps' => array(
                        __('Select your country (Italy or San Marino).', WC_EL_INV_TEXTDOMAIN),
                        __('Fill in the company information required for SdI.', WC_EL_INV_TEXTDOMAIN),
                        __('Activate the SdI channel and start sending electronic invoices.', WC_EL_INV_TEXTDOMAIN),
                    ),
                    'note_label' => __('Note:', WC_EL_INV_TEXTDOMAIN),
                    'note' => __('We handle the technical dispatch to SdI; compliance with Italian tax rules remains your responsibility.', WC_EL_INV_TEXTDOMAIN),
                    'disclaimer_label' => __('Disclaimer:', WC_EL_INV_TEXTDOMAIN),
                    'disclaimer' => __('We do not provide tax or legal advice; consult your accountant for regulatory questions.', WC_EL_INV_TEXTDOMAIN),
                ),
                'ksef' => array(
                    'title' => __('Configure KSeF electronic invoicing', WC_EL_INV_TEXTDOMAIN),
                    'intro' => __('This wizard registers your Legal Entity for the Polish KSeF network directly from your site:', WC_EL_INV_TEXTDOMAIN),
                    'steps' => array(
                        __('Fill in the company information required for KSeF.', WC_EL_INV_TEXTDOMAIN),
                        __('Provide your legal entity address to register with KSeF.', WC_EL_INV_TEXTDOMAIN),
                        __('Complete the certificate activation in your account panel to start sending.', WC_EL_INV_TEXTDOMAIN),
                    ),
                    'note_label' => __('Note:', WC_EL_INV_TEXTDOMAIN),
                    'note' => __('Once the Legal Entity is registered, you still need to complete the certificate upload in your account panel to activate sending.', WC_EL_INV_TEXTDOMAIN),
                    'disclaimer_label' => __('Disclaimer:', WC_EL_INV_TEXTDOMAIN),
                    'disclaimer' => __('We do not provide tax or legal advice; consult your accountant for regulatory questions.', WC_EL_INV_TEXTDOMAIN),
                ),
                'basic' => array(
                    'title' => __('Invoicing for your country', WC_EL_INV_TEXTDOMAIN),
                    'intro' => __('No official electronic invoicing channel is required for your country. You can already generate documents locally, and connect the native Zoho connector from your account panel if you need automated billing.', WC_EL_INV_TEXTDOMAIN),
                    'steps' => array(),
                    'note_label' => '',
                    'note' => '',
                    'disclaimer_label' => '',
                    'disclaimer' => '',
                ),
    ),
);
