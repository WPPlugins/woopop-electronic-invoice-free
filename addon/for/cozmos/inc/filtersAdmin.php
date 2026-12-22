<?php
/**
 * filtersAdmin.php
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

$wc_el_inv_orderProvider    = new \WooPoPCozmosLabsPMS\Providers\OrdersProvider();
$wc_el_inv_productsProvider = new \WooPoPCozmosLabsPMS\Providers\ProductsProvider();
$wc_el_inv_taxesProvider    = new \WooPoPCozmosLabsPMS\Providers\TaxesProvider();

//
//  array(
//      'filter'        => ''
//      'callback'      => ''
//      'priority'      => ''
//      'accepted_args' => ''
//  )
//
$wc_el_inv_filters = array(
    'admin' => array(
        'action' => array(

            // save POP order meta after the payment has been created
            array(
                'filter'        => 'pms_payment_insert',
                'callback'      => array($wc_el_inv_orderProvider, 'on_payment_insert'),
                'priority'      => 100,
                'accepted_args' => 2,
            ),

            // save some payment meta after the payment is updated (e.g. payment update from admin)
            array(
                'filter'        => 'pms_payment_update',
                'callback'      => array($wc_el_inv_orderProvider, 'on_payment_admin_edit'),
                'priority'      => 100,
                'accepted_args' => 3,
            ),

            // Remember the billing/fiscal document data of the payment before
            // pms_payment_save_form() below writes the posted billing fields to payment meta,
            // to tell afterwards whether the files already generated are still valid.
            array(
                'filter'        => 'pms_payment_edit_form_field',
                'callback'      => array($wc_el_inv_orderProvider, 'rememberBillingDocumentData'),
                'priority'      => 1,
                'accepted_args' => 1,
            ),

            // save the admin payment form
            // lower priority to save the form before showing the fields
            array(
                'filter'        => 'pms_payment_edit_form_field',
                'callback'      => array($wc_el_inv_orderProvider, 'pms_payment_save_form'),
                'priority'      => 9,
                'accepted_args' => 2,
            ),

            // Clear the cached invoice/credit note files of the documents not sent yet when the
            // billing form is saved, after pms_payment_save_form() wrote the fields: a sent
            // document keeps its files.
            array(
                'filter'        => 'pms_payment_edit_form_field',
                'callback'      => array($wc_el_inv_orderProvider, 'clearUnsentCacheOnPaymentFormSave'),
                'priority'      => 20,
                'accepted_args' => 1,
            ),

            // adding fields to the admin payment edit form
            array(
                'filter'        => 'pms_payment_edit_form_field',
                'callback'      => array($wc_el_inv_orderProvider, 'payment_edit_form_field'),
                'priority'      => 99,
                'accepted_args' => 2,
            ),

            // adding fields to the admin payment edit form
            array(
                'filter'        => 'pms_payment_add_new_form_field',
                'callback'      => array($wc_el_inv_orderProvider, 'payment_edit_form_field'),
                'priority'      => 99,
                'accepted_args' => 0,
            ),

            // registering the products provider for PMS
            array(
                'filter'        => 'wc_el_inv-enqueue_orders_provider',
                'callback'      => array($wc_el_inv_orderProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            // registering the products provider for PMS
            array(
                'filter'        => 'wc_el_inv-enqueue_products_provider',
                'callback'      => array($wc_el_inv_productsProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            // registering the taxes provider for PMS
            array(
                'filter'        => 'wc_el_inv-enqueue_taxes_provider',
                'callback'      => array($wc_el_inv_taxesProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),
        ),
        'filter' => array()
    ),
);

add_filter('wc_el_inv-filters_admin', function ($filtersAdmin) use ($wc_el_inv_filters) {

    $filtersAdmin['admin']['action'] = array_merge($filtersAdmin['admin']['action'], $wc_el_inv_filters['admin']['action']);
    $filtersAdmin['admin']['filter'] = array_merge($filtersAdmin['admin']['filter'], $wc_el_inv_filters['admin']['filter']);

    return $filtersAdmin;
}, 10, 1);
