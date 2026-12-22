<?php
/**
 * filters.php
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

$wc_el_inv_filters = array(
    'inc' => array(
        'action' => array(
            // process checkout (register_payment)
            array(
                'filter'        => 'pms_register_payment',
                'callback'      => function ($payment_gateway_data) {
                    // What the PMS form posted, only from a submission that carries the nonce of this plugin
                    // (settled before PMS logged the customer in).
                    $posted = \WcElectronInvoice\MembershipCheckout::posted(\WcElectronInvoice\MembershipCheckout::PMS, \WcElectronInvoice\MembershipCheckout::PMS_FIELDS);
                    if ('pms_process_checkout' === ($posted['action'] ?? '')) {
                        $paymentID = (int)$payment_gateway_data['payment_id'];
                        if (! $paymentID) {
                            return;
                        }

                        foreach (['pms_invoice_type', 'pms_sdi_type', 'pms_vat_number', 'pms_tax_code'] as $key) {
                            // Peppol and KSeF: a stale tax code of a company or freelance form is never saved.
                            if ('pms_tax_code' === $key && \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::stripped((string)($posted['pms_invoice_type'] ?? 'private'))) {
                                continue;
                            }

                            if (isset($posted[$key])) {
                                pms_update_payment_meta($paymentID, $key, is_scalar($posted[$key]) ? (string)$posted[$key] : '');
                            }
                        }

                        $country              = ($posted['pms_billing_country'] ?? '') ?: false;
                        $vatNumber            = ($posted['pms_vat_number'] ?? '') ?: false;
                        $customerInvoiceType  = ($posted['pms_invoice_type'] ?? '') ?: false;
                        // EU customers need a VAT number to get a nature; a non-EU customer is identified by its
                        // country alone, since the extra_ue mapping does not depend on VIES.
                        $needsVatNumber = in_array($country, WcElectronInvoice\WooCommerce\Fields\GeneralFields::getEuCountries(), true);
                        if ($country && ($vatNumber || ! $needsVatNumber)) {
                            $sanMarinoSupport = \WcElectronInvoice\Functions\sanMarinoSupport($customerInvoiceType,
                                $country);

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

	                        $nature            = WcElectronInvoice\WooCommerce\Fields\TaxFields::getReverseChargeNature( $mappingType );
	                        $refNormative      = WcElectronInvoice\WooCommerce\Fields\TaxFields::getReverseChargeRefNormative( $mappingType );
	                        $refNormativeValue = esc_html( $refNormative );

	                        if ( 'SM' === $sanMarinoSupport->shopCountry ) {
		                        $nature            = $sanMarinoSupport->nature;
		                        $refNormativeValue = $sanMarinoSupport->refNormative;
	                        }

	                        if ( '' !== $nature ) {
		                        // The filters receive the plugin's own checkout fields and the billing country, sanitized, not the whole request.
		                        $postedFields = array_intersect_key( $posted, array_flip( [ 'pms_billing_country', 'pms_vat_number', 'pms_invoice_type', 'pms_tax_code', 'pms_sdi_type', 'billing_country', 'billing_choice_type', 'billing_company' ] ) );
		                        $nature       = apply_filters( 'wc_el_inv-before_nature_rc_pms_save', $nature, $paymentID, $postedFields );
		                        pms_update_payment_meta( $paymentID, 'nature_rc', $nature );
		                        if ( '' !== $refNormativeValue ) {
			                        $refNormativeValue = apply_filters( 'wc_el_inv-before_ref_norm_rc_pms_save', $refNormativeValue, $paymentID, $postedFields );
			                        pms_update_payment_meta( $paymentID, 'ref_norm_rc', $refNormativeValue );
		                        }
	                        }

	                        pms_update_payment_meta( $paymentID, 'order_vies_check', (bool) $vies );
                        }

                        $order         = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($paymentID, 'cozmoslabspms');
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
                    }
                },
                'priority'      => 99,
                'accepted_args' => 1,
            ),
        ),
        'filter' => array(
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
        )
    ),
);

add_filter('wc_el_inv-filters', function ($filtersInc) use ($wc_el_inv_filters) {

    $filtersInc['inc']['action'] = array_merge($filtersInc['inc']['action'], $wc_el_inv_filters['inc']['action']);
    $filtersInc['inc']['filter'] = array_merge($filtersInc['inc']['filter'], $wc_el_inv_filters['inc']['filter']);

    return $filtersInc;
}, 10, 1);
