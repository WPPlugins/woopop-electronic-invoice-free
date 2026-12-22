<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Checkout tab options of the invoice channels that collect the PEC/SDI recipient code and the tax code, for
// inc/settings/pageSettingsFields.php (included in the scope of the switch that builds the fields: $this, $page).
        if (! \WcElectronInvoice\Integrations::isPeppolContext() && ! \WcElectronInvoice\Integrations::isKsefContext()) {
            $this->fieldsArgs[] = array(
                'field_id'       => 'invoice_disable_pec_sdi_options_fields',
                'field_title'    => esc_html__('Disable PEC/SDI', WC_EL_INV_TEXTDOMAIN),
                'field_callback' => array(
                    new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                        'id'          => 'wc_el_inv-settings-invoice_disable_pec_sdi',
                        'name'        => 'wc_el_inv-settings-invoice_disable_pec_sdi',
                        'label'       => esc_html__('Disable PEC/unique code field in (checkout / my-account)',
                            WC_EL_INV_TEXTDOMAIN),
                        'description' => sprintf('%s',
                            esc_html__('Disable the PEC/unique code field in the checkout (the recipient code will be set to "0000000")',
                                WC_EL_INV_TEXTDOMAIN)
                        ),
                    ), $this, $page),
                    'field',
                ),
                'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                'field_section'  => 'setting_section_provider-integration',
                'field_args'     => array('class' => 'invoice_disable_pec_sdi'),
            );
            $this->fieldsArgs[] = array(
                'field_id'       => 'invoice_disable_cf_options_fields',
                'field_title'    => esc_html__('Disable Fiscal Code', WC_EL_INV_TEXTDOMAIN),
                'field_callback' => array(
                    new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                        'id'          => 'wc_el_inv-settings-invoice_disable_cf',
                        'name'        => 'wc_el_inv-settings-invoice_disable_cf',
                        'label'       => esc_html__('Disable the tax code field in (checkout / my-account)',
                            WC_EL_INV_TEXTDOMAIN),
                        'description' => sprintf('%s',
                            esc_html__('Disable the tax code from the checkout and from my-account (only for companies and freelancers)',
                                WC_EL_INV_TEXTDOMAIN)
                        ),
                    ), $this, $page),
                    'field',
                ),
                'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                'field_section'  => 'setting_section_provider-integration',
                'field_args'     => array('class' => 'invoice_disable_cf'),
            );
            $this->fieldsArgs[] = array(
                'field_id'       => 'invoice_active_js_cf_check_options_fields',
                'field_title'    => esc_html__('Verify Tax Code', WC_EL_INV_TEXTDOMAIN),
                'field_callback' => array(
                    new \WcElectronInvoice\Admin\Settings\Fields\Checkbox(array(
                        'id'          => 'wc_el_inv-settings-invoice_active_js_cf_check',
                        'name'        => 'wc_el_inv-settings-invoice_active_js_cf_check',
                        'label'       => esc_html__('Enable checking of the tax code field (client side)',
                            WC_EL_INV_TEXTDOMAIN),
                        'description' => sprintf('%s',
                            esc_html__('By activating the control of the Fiscal Code only for the "Private" customer type, the value of the Fiscal Code will be validated through a correspondence between the Fiscal Code and the Name and Surname fields',
                                WC_EL_INV_TEXTDOMAIN)
                        ),
                    ), $this, $page),
                    'field',
                ),
                'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                'field_section'  => 'setting_section_provider-integration',
                'field_args'     => array('class' => 'invoice_active_js_cf_check'),
            );
        }
