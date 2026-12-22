<?php
/**
 * filtersAlways.php
 *
 * Hooks that must be registered on every request, whatever the context (front, admin or admin-ajax).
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
            // The tax code the customer typed: the Italian format and, in Peppol and KSeF shops, the minimum length of a
            // code outside Italy (#323). Before Paid Member Subscriptions creates the account, on the hooks its own tax
            // fields are validated on, and only where those fields are collected (something to pay, as PMS decides it).
            array(
                'filter'        => array('pms_process_checkout_validations', 'pms_register_form_validation'),
                'callback'      => function () {
                    $posted = \WcElectronInvoice\MembershipCheckout::posted(\WcElectronInvoice\MembershipCheckout::PMS, \WcElectronInvoice\MembershipCheckout::PMS_FIELDS);
                    if (empty($posted) || ! function_exists('pms_errors') || '' === (string)($posted['pay_gate'] ?? '')) {
                        return;
                    }

                    // A full discount: nobody pays, the billing details are not collected.
                    if (! empty($posted['discount_code'])
                        && function_exists('pms_in_get_discount_by_code') && pms_in_get_discount_by_code($posted['discount_code'])
                        && function_exists('pms_in_dc_check_is_full_discount')
                        && pms_in_dc_check_is_full_discount($posted['discount_code'], (int)($posted['subscription_plans'] ?? 0), ! empty($posted['recurring']))) {
                        return;
                    }

                    $message = \WcElectronInvoice\WooCommerce\Fields\InvoiceFields::membershipTaxCodeError(
                        (string)($posted['pms_tax_code'] ?? ''),
                        (string)($posted['pms_billing_country'] ?? ''),
                        (string)($posted['pms_invoice_type'] ?? ''),
                        (string)($posted['pms_choice_type'] ?? $posted['billing_choice_type'] ?? '')
                    );
                    if ('' === $message || ! empty(pms_errors()->get_error_messages('pms_tax_code'))) {
                        return;
                    }

                    pms_errors()->add('pms_tax_code', $message);
                },
                'priority'      => 20,
                'accepted_args' => 0,
            ),
        ),
        'filter' => array(),
    ),
);

add_filter('wc_el_inv-filters', function ($filtersInc) use ($wc_el_inv_filters) {

    $filtersInc['inc']['action'] = array_merge($filtersInc['inc']['action'], $wc_el_inv_filters['inc']['action']);
    $filtersInc['inc']['filter'] = array_merge($filtersInc['inc']['filter'], $wc_el_inv_filters['inc']['filter']);

    return $filtersInc;
}, 10, 1);
