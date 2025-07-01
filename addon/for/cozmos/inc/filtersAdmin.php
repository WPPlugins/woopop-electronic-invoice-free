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
		        'callback'      => function ( $payment ) {
			        if ( ! $payment ) {
				        return;
			        }

			        // Get order obj
			        $order = OrderQuery::instance()->getProviderOrder( $payment->id, 'cozmoslabspms' );

			        if ( isset( $_POST['pms-action'] ) && 'edit_payment' === $_POST['pms-action'] ) {
				        $meta_keys = [
					        'pop_invoice_file_xml',
					        'pop_invoice_file_xml_stylized',
					        'pop_invoice_file_pdf',
				        ];

				        foreach ( $meta_keys as $meta_key ) {
					        $file_path = $order->get_meta( $meta_key );

					        if ( $file_path && file_exists( ABSPATH . $file_path ) && is_file( ABSPATH . $file_path ) ) {
						        if ( unlink( ABSPATH . $file_path ) ) { // Delete file
							        $order->delete_meta( $meta_key ); // Delete meta
							        $order->save();
						        }
					        }
				        }
			        }
			        if ( ! empty( $_POST ) ) {
				        $xml_file          = $order->get_meta( 'pop_invoice_file_xml' );
				        $xml_file_stylized = $order->get_meta( 'pop_invoice_file_xml_stylized' );
				        $pdf_file          = $order->get_meta( 'pop_invoice_file_pdf' );

				        if ( $xml_file || $xml_file_stylized || $pdf_file ) {
					        echo '<style>.pop-cozmoslabs p {margin:0;width:100%}</style>';
					        echo '<div class="pop-cozmoslabs cozmoslabs-form-field-wrapper">';
					        if ( $xml_file ) {
						        echo sprintf( '<p><label class="cozmoslabs-form-field-label">pop_invoice_file_xml:</label> %s</p>', esc_html( $xml_file ) );
					        }
					        if ( $xml_file_stylized ) {
						        echo sprintf( '<p><label class="cozmoslabs-form-field-label">pop_invoice_file_xml_stylized:</label> %s</p>', esc_html( $xml_file_stylized ) );
					        }
					        if ( $pdf_file ) {
						        echo sprintf( '<p><label class="cozmoslabs-form-field-label">pop_invoice_file_pdf:</label> %s</p>', esc_html( $pdf_file ) );
					        }
					        echo '</div>';
				        }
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
        'filter' => array()
    ),
);

add_filter('wc_el_inv-filters_admin', function ($filtersAdmin) use ($filters) {

    $filtersAdmin['admin']['action'] = array_merge($filtersAdmin['admin']['action'], $filters['admin']['action']);
    $filtersAdmin['admin']['filter'] = array_merge($filtersAdmin['admin']['filter'], $filters['admin']['filter']);

    return $filtersAdmin;
}, 10, 1);
