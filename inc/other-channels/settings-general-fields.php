<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// General tab fields of the invoice channels this package does not target: the Italian company data, the
// transmitter data, and the SdI, KSeF and Zoho panels. Included by inc/settings/pageSettingsFields.php inside
// the callback of the general section, in its scope ($uidOption, $verificationField, $wc_el_inv_shopCountry, ...).

$getSdiPOPIntegrationData  = \WcElectronInvoice\InvoiceApi::getSdiPOPIntegrationData();
$getKSeFPOPIntegrationData   = \WcElectronInvoice\Functions\targetHidesChannel('ksef')
    ? (object)['active_plugin_integration' => false, 'ksef_integration' => false, 'live_integration' => false, 'sandbox_integration' => false]
    : \WcElectronInvoice\KsefApi::getKsefPOPIntegrationData();
$getZohoPOPIntegrationData   = \WcElectronInvoice\OtherChannels::zohoData();

$generalShopFieldsForIT = [];
if ('IT' === $wc_el_inv_shopCountry) {
    $generalShopFieldsForIT = array(
        // Transmitter data
        array(
            'title'             => '',
            'type'              => 'title',
            'desc'              => '',
            'id'                => 'store_invoice_company_data',
            'custom_attributes' => array(
                'disabled' => $uidOption ? 'disabled' : false,
                'readonly' => $uidOption ? 'readonly' : false,
            ),
        ),
        array(
            'id'                => 'wc_el_inv-province_business_register_office',
            'type'              => 'text',
            'title'             => esc_html__('Province of Register of Companies office:',
                WC_EL_INV_TEXTDOMAIN),
            'desc'              => '',
            //esc_html__('Abbreviation of the province of the Register of Companies with which the company is registered eg: [MI], [RM], ...', WC_EL_INV_TEXTDOMAIN),
            'placeholder'       => '',
            'default'           => '',
            'custom_attributes' => array(
                'maxlength' => 2,
                'disabled'  => $uidOption ? 'disabled' : false,
                'readonly'  => $uidOption ? 'readonly' : false,
            ),
        ),
        array(
            'id'                => 'wc_el_inv-rea_registration_number',
            'type'              => 'text',
            'title'             => esc_html__('REA number:', WC_EL_INV_TEXTDOMAIN),
            'desc'              => '',
            //esc_html__('Company registration number', WC_EL_INV_TEXTDOMAIN),
            'placeholder'       => '',
            'default'           => '',
            'custom_attributes' => array(
                'maxlength' => 20,
                'disabled'  => $uidOption ? 'disabled' : false,
                'readonly'  => $uidOption ? 'readonly' : false,
            ),
        ),
        array(
            'id'                => 'wc_el_inv-liquidation_status',
            'type'              => 'text',
            'title'             => esc_html__('Liquidation status:', WC_EL_INV_TEXTDOMAIN),
            'desc'              => '',
            //esc_html__('Indicates whether the Company is in liquidation or not [LS] = in liquidation, [LN] = not in liquidation', WC_EL_INV_TEXTDOMAIN),
            'placeholder'       => '',
            'default'           => '',
            'custom_attributes' => array(
                'maxlength' => 2,
                'disabled'  => $uidOption ? 'disabled' : false,
                'readonly'  => $uidOption ? 'readonly' : false,
            ),
        ),
        array(
            'type' => 'sectionend',
            'id'   => 'store_invoice_company_data',
        ),
    );

    if ($uidOption) {
        $generalShopFieldsForIT = \WcElectronInvoice\Functions\injectDisabledFieldHint(
            $generalShopFieldsForIT,
            esc_html__('Managed from your connected POP account - disconnect to edit it here.', WC_EL_INV_TEXTDOMAIN)
        );
    }
}

$transmitterFields = array(
    // Transmitter data
    array(
        'title'             => sprintf('%s',
            esc_html__('Transmission Data:', WC_EL_INV_TEXTDOMAIN)),
        'type'              => 'title',
        'desc'              => sprintf('%s',
            esc_html__('The sender is the person who sends the XML file directly to the Exchange System and can be the company itself or an intermediary on its behalf. (optional fields)',
                WC_EL_INV_TEXTDOMAIN)),
        'id'                => 'store_invoice_transmitter',
        'custom_attributes' => array(
            'disabled' => $uidOption ? 'disabled' : false,
            'readonly' => $uidOption ? 'readonly' : false,
        ),
    ),
    array(
        'id'                => 'wc_el_inv-general_store_vat_number_transmitter',
        'type'              => 'text',
        'title'             => sprintf('%s',
            esc_html__('Transmitter ID:', WC_EL_INV_TEXTDOMAIN)),
        'desc'              => '',
        'placeholder'       => '',
        'default'           => '',
        'value'             => \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceTransmitterOptionVatNumber(),
        'custom_attributes' => array(
            'disabled' => $uidOption ? 'disabled' : false,
            'readonly' => $uidOption ? 'readonly' : false,
        ),
    ),
    array(
        'id'                => 'wc_el_inv-general_store_phone_transmitter',
        'type'              => 'text',
        'title'             => sprintf('%s',
            esc_html__('Transmitter Phone number:', WC_EL_INV_TEXTDOMAIN)),
        'desc'              => '',
        'placeholder'       => '',
        'default'           => '',
        'value'             => \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceTransmitterOptionPhone(),
        'custom_attributes' => array(
            'disabled' => $uidOption ? 'disabled' : false,
            'readonly' => $uidOption ? 'readonly' : false,
        ),
    ),
    array(
        'id'                => 'wc_el_inv-general_store_email_transmitter',
        'type'              => 'text',
        'title'             => sprintf('%s',
            esc_html__('Transmitter email address:', WC_EL_INV_TEXTDOMAIN)),
        'desc'              => '',
        'placeholder'       => '',
        'default'           => '',
        'value'             => \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceTransmitterOptionEmail(),
        'custom_attributes' => array(
            'disabled' => $uidOption ? 'disabled' : false,
            'readonly' => $uidOption ? 'readonly' : false,
        ),
    ),
    array(
        'type' => 'sectionend',
        'id'   => 'store_invoice_transmitter',
    ),
);

if ($uidOption) {
    $transmitterFields = \WcElectronInvoice\Functions\injectDisabledFieldHint(
        $transmitterFields,
        esc_html__('Managed from your connected POP account - disconnect to edit it here.', WC_EL_INV_TEXTDOMAIN)
    );
}
// SdI
$sdiViaPOPFields = array(
    // Sdi data
    array(
        'title' => sprintf('%s',
            esc_html__('SdI:', WC_EL_INV_TEXTDOMAIN)),
        'type'  => 'title',
        'desc'  => sprintf('<div class="pop_api_info"><p><b>%s</b></p><p>%s</p><ul><li>%s</li></ul><p><b>%s</b></p><p>%s</p><ul><li>%s</li><li>%s</li></ul></div>',
            _x('Credit Usage Information for Each Invoice', 'sdi_pop_api_info',
                WC_EL_INV_TEXTDOMAIN),
            _x("For every invoice sent to the SDI (Sistema di Interscambio), credits will be automatically deducted based on the services used. Here's how credit consumption works:",
                'sdi_pop_api_info', WC_EL_INV_TEXTDOMAIN),
            _x("- 1 credit is used for sending the invoice to the SDI.", 'sdi_pop_api_info',
                WC_EL_INV_TEXTDOMAIN),
            _x('Additional Services (Optional)', 'sdi_pop_api_info', WC_EL_INV_TEXTDOMAIN),
            _x('If you enable one or more of the following services, additional credits will be deducted:',
                'sdi_pop_api_info', WC_EL_INV_TEXTDOMAIN),
            _x("- Digital preservation: 1 additional credit is used to store the invoice according to legal requirements.",
                'sdi_pop_api_info', WC_EL_INV_TEXTDOMAIN),
            _x("- Digital signature: 1 additional credit is used to digitally sign the invoice before sending.",
                'sdi_pop_api_info', WC_EL_INV_TEXTDOMAIN)
        ),
        'id'    => 'sdi_via_pop_data',
    ),
    array(
        'type'      => 'channel_card',
        'id'        => 'sdi_via_pop_data',
        'card_html' => \WcElectronInvoice\Functions\channelStatusCard(
            array(
                array(
                    'label'    => esc_html__('Live', WC_EL_INV_TEXTDOMAIN),
                    'active'   => $getSdiPOPIntegrationData->live_integration &&
                                  $getSdiPOPIntegrationData->active_plugin_integration,
                    'statuses' => array(
                        array(esc_html__('Digital signature', WC_EL_INV_TEXTDOMAIN), $getSdiPOPIntegrationData->live_signature),
                        array(esc_html__('Legal storage', WC_EL_INV_TEXTDOMAIN), $getSdiPOPIntegrationData->live_storage),
                    ),
                ),
                array(
                    'label'    => esc_html__('Sandbox', WC_EL_INV_TEXTDOMAIN),
                    'active'   => $getSdiPOPIntegrationData->sandbox_integration &&
                                  $getSdiPOPIntegrationData->active_plugin_integration,
                    'statuses' => array(
                        array(esc_html__('Digital signature', WC_EL_INV_TEXTDOMAIN), $getSdiPOPIntegrationData->sandbox_signature),
                        array(esc_html__('Legal storage', WC_EL_INV_TEXTDOMAIN), $getSdiPOPIntegrationData->sandbox_storage),
                    ),
                ),
            ),
            sprintf('<p class="pop_doc_links"><a target="_blank" href="' . WC_EL_INV_API_DOMAIN . '/my-account/api-integrations/">%s</a> | <a target="_blank" href="https://docs.popapi.io/it/guides/integrations/sdi-via-pop/">%s</a></p>',
                __('Edit configuration', WC_EL_INV_TEXTDOMAIN),
                __('Documentation', WC_EL_INV_TEXTDOMAIN)
            )
        ),
    ),
    array(
        'type' => 'sectionend',
        'id'   => 'sdi_via_pop_data',
    ),
);

// KSeF
$ksefViaPOPFields = array(
    array(
        'title' => sprintf('%s', esc_html__('KSeF:', WC_EL_INV_TEXTDOMAIN)),
        'type'  => 'title',
        'desc'  => sprintf(
            '<div class="pop_api_info"><p><b>%s</b></p><p>%s</p><ul><li>%s</li></ul></div>',
            _x('Credit Usage Information for Each KSeF Document', 'ksef_pop_api_info', WC_EL_INV_TEXTDOMAIN),
            _x("For every invoice sent to the Polish KSeF system, credits will be automatically deducted based on the services used. Here's how credit consumption works:", 'ksef_pop_api_info', WC_EL_INV_TEXTDOMAIN),
            _x('- 1 credit is used for sending the document through the KSeF network.', 'ksef_pop_api_info', WC_EL_INV_TEXTDOMAIN)
        ),
        'id'    => 'ksef_via_pop_data',
    ),
    array(
        'type'      => 'channel_card',
        'id'        => 'ksef_via_pop_data',
        'card_html' => \WcElectronInvoice\Functions\channelStatusCard(
            array(
                array(
                    'label'  => esc_html__('Live', WC_EL_INV_TEXTDOMAIN),
                    'active' => $getKSeFPOPIntegrationData->live_integration &&
                                $getKSeFPOPIntegrationData->active_plugin_integration,
                    'fields' => array(
                        array(esc_html__('UUID', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-ksef_legal_entity_uuid', '')),
                        array(esc_html__('NIP', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-ksef_le_nip', '')),
                        array(esc_html__('Company name', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-ksef_le_name', '')),
                    ),
                ),
                array(
                    'label'  => esc_html__('Sandbox', WC_EL_INV_TEXTDOMAIN),
                    'active' => $getKSeFPOPIntegrationData->sandbox_integration &&
                                $getKSeFPOPIntegrationData->active_plugin_integration,
                    'fields' => array(
                        array(esc_html__('UUID', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-ksef_legal_entity_uuid_sandbox', '')),
                        array(esc_html__('NIP', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-ksef_le_nip_sandbox', '')),
                        array(esc_html__('Company name', WC_EL_INV_TEXTDOMAIN), (string)get_option('wc_el_inv-ksef_le_name_sandbox', '')),
                    ),
                ),
            ),
            sprintf(
                '<p class="pop_doc_links"><a target="_blank" href="' . WC_EL_INV_API_DOMAIN . '/my-account/api-integrations/">%s</a> | <a target="_blank" href="https://docs.popapi.io/it/guides/integrations/ksef/">%s</a></p>',
                __('Edit configuration', WC_EL_INV_TEXTDOMAIN),
                __('Documentation', WC_EL_INV_TEXTDOMAIN)
            )
        ),
    ),
    array(
        'type' => 'sectionend',
        'id'   => 'ksef_via_pop_data',
    ),
);
$zohoViaPOPFields = array(
    array(
        'title' => sprintf('%s', esc_html__('Zoho:', WC_EL_INV_TEXTDOMAIN)),
        'type'  => 'title',
        'desc'  => sprintf(
            '<div class="pop_api_info"><p><b>%s</b></p><p>%s</p><ul><li>%s</li></ul><p>%s</p></div>',
            esc_html(_x('Credit Usage Information for Each Zoho Document', 'zoho_pop_api_info', WC_EL_INV_TEXTDOMAIN)),
            esc_html(_x('For every document synced to Zoho in live mode, POP consumes one credit for the sync operation.', 'zoho_pop_api_info', WC_EL_INV_TEXTDOMAIN)),
            esc_html(_x('- 1 credit is used for each Zoho document sync in live mode.', 'zoho_pop_api_info', WC_EL_INV_TEXTDOMAIN)),
            esc_html(_x('This panel is informational only: Zoho activation remains controlled from the Integrations tab and uses a single exclusive local channel selection.', 'zoho_pop_api_info', WC_EL_INV_TEXTDOMAIN))
        ),
        'id'    => 'zoho_via_pop_data',
    ),
    array(
        'type'      => 'channel_card',
        'id'        => 'zoho_via_pop_data',
        'card_html' => \WcElectronInvoice\Functions\channelStatusCard(
            array(
                array(
                    'label'    => null,
                    'active'   => $getZohoPOPIntegrationData->zoho_integration,
                    'statuses' => array(
                        array(esc_html__('Local plugin integration', WC_EL_INV_TEXTDOMAIN), ! empty($getZohoPOPIntegrationData->active_plugin_integration)),
                        array(esc_html__('Zoho connected', WC_EL_INV_TEXTDOMAIN), ! empty($getZohoPOPIntegrationData->connected)),
                    ),
                    'fields'   => array(
                        array(esc_html__('POP account connector', WC_EL_INV_TEXTDOMAIN), (string)($getZohoPOPIntegrationData->active_connector ?: esc_html__('none', WC_EL_INV_TEXTDOMAIN))),
                        array(esc_html__('Zoho product', WC_EL_INV_TEXTDOMAIN), (string)($getZohoPOPIntegrationData->product ?: esc_html__('not available', WC_EL_INV_TEXTDOMAIN))),
                    ),
                ),
            ),
            sprintf('<p class="pop_doc_links"><a target="_blank" href="' . WC_EL_INV_API_DOMAIN . '/my-account/api-integrations/">%s</a> | <a target="_blank" href="https://docs.popapi.io/it/guides/integrations/zoho/">%s</a></p>',
                __('Edit configuration', WC_EL_INV_TEXTDOMAIN),
                __('Documentation', WC_EL_INV_TEXTDOMAIN)
            )
        ),
    ),
    array(
        'type' => 'sectionend',
        'id'   => 'zoho_via_pop_data',
    ),
);

// A package that does not ship Zoho has no Zoho panel.
if (! \WcElectronInvoice\Functions\packageShips('zoho')) {
    $zohoViaPOPFields = [];
}

// Not allowed KSeF data
if (! \WcElectronInvoice\Integrations::isKsefCountryContext((string)$wc_el_inv_shopCountry)) {
    $ksefViaPOPFields = [];
}
