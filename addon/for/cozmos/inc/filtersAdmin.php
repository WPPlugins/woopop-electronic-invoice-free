<?php
/**
 * filtersAdmin.php
 *
 * @since      1.0.0
 * @package    ${NAMESPACE}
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

use WcElectronInvoice\Providers\OrderQuery;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

$orderProvider    = new \WooPoPCozmosLabsPMS\Providers\OrdersProvider();
$productsProvider = new \WooPoPCozmosLabsPMS\Providers\ProductsProvider();
$taxesProvider    = new \WooPoPCozmosLabsPMS\Providers\TaxesProvider();

//
//  array(
//      'filter'        => ''
//      'callback'      => ''
//      'priority'      => ''
//      'accepted_args' => ''
//  )
//
$filters = array(
    'admin' => array(
        'action' => array(

            // save WooPop order meta after the payment has been created
            array(
                'filter'        => 'pms_payment_insert',
                'callback'      => array($orderProvider, 'on_payment_insert'),
                'priority'      => 100,
                'accepted_args' => 2,
            ),

            // save some payment meta after the payment is updated (e.g. payment update from admin)
            array(
                'filter'        => 'pms_payment_update',
                'callback'      => array($orderProvider, 'on_payment_admin_edit'),
                'priority'      => 100,
                'accepted_args' => 3,
            ),

            // delete meta xml/pdf url and file on payment update
            array(
                'filter'        => 'pms_payment_edit_form_field',
                'callback'      => function ($payment) {
                    if (! $payment) {
                        return;
                    }

                    // Get order obj
                    $order = OrderQuery::instance()->getProviderOrder($payment->id, 'cozmoslabspms');

                    $xml_file                  = $order->get_meta('pop_invoice_file_xml');
                    $xml_file_stylized = $order->get_meta('pop_invoice_file_xml_stylized');
                    $pdf_file                  = $order->get_meta('pop_invoice_file_pdf');

                    if ($xml_file && isset($_POST['pms-action']) && 'edit_payment' === $_POST['pms-action']) {
                        if (file_exists(ABSPATH . $xml_file) && is_file(ABSPATH . $xml_file)) {
                            unlink(ABSPATH . $xml_file); // delete file
                            $order->delete_meta('pop_invoice_file_xml'); // delete meta
                            $order->save();
                        }
                    }

                    if ($xml_file_stylized && isset($_POST['pms-action']) && 'edit_payment' === $_POST['pms-action']) {
                        if (file_exists(ABSPATH . $xml_file_stylized) && is_file(ABSPATH . $xml_file_stylized)) {
                            unlink(ABSPATH . $xml_file_stylized); // delete file
                            $order->delete_meta('pop_invoice_file_xml_stylized'); // delete meta
                            $order->save();
                        }
                    }

                    if ($pdf_file && isset($_POST['pms-action']) && 'edit_payment' === $_POST['pms-action']) {
                        if (file_exists(ABSPATH . $pdf_file) && is_file(ABSPATH . $pdf_file)) {
                            unlink(ABSPATH . $pdf_file); // delete file
                            $order->delete_meta('pop_invoice_file_pdf'); // delete meta
                            $order->save();
                        }
                    }

                    if (empty($_POST) && ($xml_file || $xml_file_stylized || $pdf_file)) {
                        echo "<style>.pop-cozmoslabs p {margin:0;width:100%}</style>";
                        echo sprintf('<div class="pop-cozmoslabs cozmoslabs-form-field-wrapper"><p><label class="cozmoslabs-form-field-label">pop_invoice_file_xml:</label> %s</p><p><label class="cozmoslabs-form-field-label">pop_invoice_file_xml_stylized:</label> %s</p><p><label class="cozmoslabs-form-field-label">pop_invoice_file_pdf:</label> %s</p></div>',
                            $xml_file,
                            $xml_file_stylized,
                            $pdf_file
                        );
                    }
                },
                'priority'      => PHP_INT_MAX,
                'accepted_args' => 2,
            ),

            // save the admin payment form
            // lower priority to save the form before showing the fields
            array(
                'filter'        => 'pms_payment_edit_form_field',
                'callback'      => array($orderProvider, 'pms_payment_save_form'),
                'priority'      => 9,
                'accepted_args' => 2,
            ),

            // adding fields to the admin payment edit form
            array(
                'filter'        => 'pms_payment_edit_form_field',
                'callback'      => array($orderProvider, 'payment_edit_form_field'),
                'priority'      => 99,
                'accepted_args' => 2,
            ),

            // adding fields to the admin payment edit form
            array(
                'filter'        => 'pms_payment_add_new_form_field',
                'callback'      => array($orderProvider, 'payment_edit_form_field'),
                'priority'      => 99,
                'accepted_args' => 0,
            ),

            // registering the products provider for PMS
            array(
                'filter'        => 'wc_el_inv-enqueue_orders_provider',
                'callback'      => array($orderProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            // registering the products provider for PMS
            array(
                'filter'        => 'wc_el_inv-enqueue_products_provider',
                'callback'      => array($productsProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            // registering the taxes provider for PMS
            array(
                'filter'        => 'wc_el_inv-enqueue_taxes_provider',
                'callback'      => array($taxesProvider, 'enqueue'),
                'priority'      => 10,
                'accepted_args' => 1,
            ),
        ),
        'filter' => array(
            // Set invoice number if empty
            array(
                'filter'        => 'wc_el_inv-list-table-invoice-number',
                'callback'      => function ($number, $order, $prefix) {
                    if ($order instanceof WooPoPCozmosLabsPMS\Providers\Order && ! $number) {
                        $numerationType = $order->get_billing_choice_type();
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

                    return $number;
                },
                'priority'      => 10,
                'accepted_args' => 3,
            ),
        ),
    ),
);

add_filter('wc_el_inv-filters_admin', function ($filtersAdmin) use ($filters) {

    $filtersAdmin['admin']['action'] = array_merge($filtersAdmin['admin']['action'], $filters['admin']['action']);
    $filtersAdmin['admin']['filter'] = array_merge($filtersAdmin['admin']['filter'], $filters['admin']['filter']);

    return $filtersAdmin;
}, 10, 1);
