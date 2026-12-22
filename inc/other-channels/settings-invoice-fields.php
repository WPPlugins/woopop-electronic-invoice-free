<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Documents tab options of the Italian exempt transactions, for inc/settings/pageSettingsFields.php (included in
// the scope of the switch that builds the fields: $this, $page).
        $wc_el_inv_shopCountry = get_option('wc_el_inv-general_store_country', null);
        if ('IT' === $wc_el_inv_shopCountry && ('RF19' !== \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionTaxRegime() &&
                                      'RF02' !== \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionTaxRegime())
        ) {
            // The section of the lines without VAT is for the shops that invoice through SdI (#532). Any other
            // channel keeps the menu it had: the Fatture in Cloud add-on reads it.
            if (\WcElectronInvoice\ItalianZeroRate::shopIsSubject() &&
                \WcElectronInvoice\ItalianZeroRate::channelIsSubject()
            ) {
                $this->fieldsArgs[] = array(
                    'field_id'       => 'invoice_it_zero_rate',
                    'field_title'    => esc_html__('Italian customers: lines without VAT', WC_EL_INV_TEXTDOMAIN),
                    'field_callback' => array('\\WcElectronInvoice\\ItalianZeroRate', 'renderField'),
                    'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                    'field_section'  => 'setting_section_invoice',
                    'field_args'     => array('class' => 'invoice_ref_normative_N4'),
                );
            } else {
                $this->fieldsArgs[] = array(
                    'field_id'       => 'invoice_ref_normative_N4_nature',
                    'field_title'    => esc_html__('Normative reference for exempt transactions (N4 nature)',
                        WC_EL_INV_TEXTDOMAIN),
                    'field_callback' => array(
                        new \WcElectronInvoice\Admin\Settings\Fields\Select(array(
                            'id'          => 'wc_el_inv-settings-invoice_ref_normative_N4_nature',
                            'name'        => 'wc_el_inv-settings-invoice_ref_normative_N4_nature',
                            'label'       => esc_html__('Please select the normative reference to use',
                                WC_EL_INV_TEXTDOMAIN),
                            'options'     => array(
                                '999' => esc_html__("Select", WC_EL_INV_TEXTDOMAIN),
                                // N4 nature reference options
                                '19'  => esc_html__("Exempt VAT pursuant to art.10 of D.P.R 633/1972",
                                    WC_EL_INV_TEXTDOMAIN),
                                '24'  => esc_html__("Exempt VAT pursuant to art. 10, paragraph 1, no. 18 of D.P.R. 633/1972",
                                    WC_EL_INV_TEXTDOMAIN),
                                '25'  => esc_html__("Exempt VAT pursuant to art. 10, paragraph 20 of D.P.R. 633/72",
                                    WC_EL_INV_TEXTDOMAIN),
                                '27'  => esc_html__("Exempt VAT pursuant to art.10 no.27 of D.P.R 633/1972",
                                    WC_EL_INV_TEXTDOMAIN),
                                '37'  => esc_html__("Exempt VAT pursuant to art. 10, paragraph 9 of D.P.R. 633/72",
                                    WC_EL_INV_TEXTDOMAIN),
                                '45'  => esc_html__("Non taxable pursuant to art. 9", WC_EL_INV_TEXTDOMAIN),
                            ),
                            'description' => sprintf('%s',
                                esc_html__('This regulatory reference will be displayed in the xml and pdf invoice when the transactions are N4 (Exempt) in nature',
                                    WC_EL_INV_TEXTDOMAIN)
                            ),
                            'attrs'       => array(
                                'required' => 'required',
                            ),
                        ), $this, $page),
                        'field',
                    ),
                    'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                    'field_section'  => 'setting_section_invoice',
                    'field_args'     => array('class' => 'invoice_ref_normative_N4'),
                );
            }
            $this->fieldsArgs[] = array(
                'field_id'       => 'invoice_ref_normative_N5_nature',
                'field_title'    => esc_html__('Normative reference for margin scheme transactions (N5 nature)',
                    WC_EL_INV_TEXTDOMAIN),
                'field_callback' => array(
                    new \WcElectronInvoice\Admin\Settings\Fields\Text(array(
                        'id'          => 'wc_el_inv-settings-invoice_ref_normative_N5_nature',
                        'name'        => 'wc_el_inv-settings-invoice_ref_normative_N5_nature',
                        'label'       => esc_html__('Please set the normative reference to use', WC_EL_INV_TEXTDOMAIN),
                        'description' => sprintf('%s',
                            esc_html__('Shown in the PDF of the documents with lines of nature N5 (margin scheme, for example travel agencies under art. 74-ter). It does not change the XML.',
                                WC_EL_INV_TEXTDOMAIN)
                        ),
                        'value'       => \WcElectronInvoice\Functions\getN5RefNormative(),
                    ), $this, $page),
                    'field',
                ),
                'field_page'     => $this->sectionArgs['wc_el_inv_settings']['section_page'],
                'field_section'  => 'setting_section_invoice',
                'field_args'     => array('class' => 'invoice_ref_normative_N4'),
            );
        }
