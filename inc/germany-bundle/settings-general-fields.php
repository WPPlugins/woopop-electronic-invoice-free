<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Germany document corridor on the General tab: the choice between PEPPOL and the ZUGFeRD / Factur-X bundle for
// German orders, and the credit usage panel of the bundle. Included by inc/settings/pageSettingsFields.php (same
// scope: $wc_el_inv_shopCountry and $uidOption come from there) only when the package ships it. It sets
// $generalShopFieldsForDE and $germanyViaPOPFields; the page empties the panel unless the bundle context is on.

                        if ('DE' === $wc_el_inv_shopCountry) {
    $generalShopFieldsForDE = array(
        array(
            'title' => '',
            'type'  => 'title',
            'desc'  => esc_html__(
                'Choose whether documents for German orders are sent as PEPPOL or as a ZUGFeRD/Factur-X hybrid PDF.',
                WC_EL_INV_TEXTDOMAIN
            ),
            'id'    => 'store_invoice_de_document_corridor',
        ),
        array(
            'id'                => 'wc_el_inv-de_document_corridor',
            'type'              => 'select',
            'title'             => esc_html__('Document channel:', WC_EL_INV_TEXTDOMAIN),
            'desc'              => '',
            'options'           => array(
                \WcElectronInvoice\GermanyBundle::CORRIDOR_PEPPOL  => esc_html__('PEPPOL', WC_EL_INV_TEXTDOMAIN),
                \WcElectronInvoice\GermanyBundle::CORRIDOR_ZUGFERD => esc_html__('ZUGFeRD / Factur-X', WC_EL_INV_TEXTDOMAIN),
            ),
            'class'             => 'wc-enhanced-select',
            'default'           => \WcElectronInvoice\GermanyBundle::CORRIDOR_PEPPOL,
            'value'             => \WcElectronInvoice\GermanyBundle::corridor() ?: \WcElectronInvoice\GermanyBundle::CORRIDOR_PEPPOL,
            'custom_attributes' => array(
                'disabled' => $uidOption ? 'disabled' : false,
                'readonly' => $uidOption ? 'readonly' : false,
            ),
        ),
        array(
            'type' => 'sectionend',
            'id'   => 'store_invoice_de_document_corridor',
        ),
    );

    if ($uidOption) {
        $generalShopFieldsForDE = \WcElectronInvoice\Functions\injectDisabledFieldHint(
            $generalShopFieldsForDE,
            esc_html__('Managed from your connected POP account - disconnect to edit it here.', WC_EL_INV_TEXTDOMAIN)
        );
    }
}


$germanyViaPOPFields = array(
    array(
        'title' => sprintf('%s', esc_html__('ZUGFeRD:', WC_EL_INV_TEXTDOMAIN)),
        'type'  => 'title',
        'desc'  => sprintf(
            '<div class="pop_api_info"><p><b>%s</b></p><p>%s</p><ul><li>%s</li></ul><p>%s</p></div>',
            esc_html(_x('Credit Usage Information for Each ZUGFeRD Document', 'zugferd_pop_api_info', WC_EL_INV_TEXTDOMAIN)),
            esc_html(_x('For every ZUGFeRD document generated, the consumer uses one bundle operation with a fixed cost.', 'zugferd_pop_api_info', WC_EL_INV_TEXTDOMAIN)),
            esc_html(_x('- 1 credit is used for each ZUGFeRD bundle generation.', 'zugferd_pop_api_info', WC_EL_INV_TEXTDOMAIN)),
            esc_html(_x('This panel does not use PEPPOL live/sandbox statuses because ZUGFeRD follows a dedicated Germany corridor.', 'zugferd_pop_api_info', WC_EL_INV_TEXTDOMAIN))
        ),
        'id'    => 'zugferd_via_pop_data',
    ),
    array(
        'type' => 'sectionend',
        'id'   => 'zugferd_via_pop_data',
    ),
);
