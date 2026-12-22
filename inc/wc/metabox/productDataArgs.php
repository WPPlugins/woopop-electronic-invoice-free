<?php
/**
 * productDataArgs.php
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

use WcElectronInvoice\WooCommerce\Fields\TaxFields;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

$wc_el_inv_product = null;
$wc_el_inv_productID = (int) get_the_ID(); // The product being edited: WordPress has set the global post for the edit screen.
if($wc_el_inv_productID > 0) {
    $wc_el_inv_product = wc_get_product($wc_el_inv_productID);
}

$wc_el_inv_args = array(
    // Active Reverse Charge
    'active-reverse-charge' => array(
        'container' => 'div',
        'target'    => 'reverse_charge-product-data',
        'field'     => array(
            'type' => 'woocommerce_wp_checkbox',
            'args' => array(
                'id'            => '_active_reverse_charge',
                'wrapper_class' => 'wc_el_inv_woo_custom_fields',
                'label'         => esc_html__('Activate Reverse Charge', WC_EL_INV_TEXTDOMAIN),
                'value'         => $wc_el_inv_product ? $wc_el_inv_product->get_meta('_active_reverse_charge') : '',
                'desc_tip'      => true,
                'description'   => esc_html__('Activate Reverse Charge for EU and non-EU customers',
                    WC_EL_INV_TEXTDOMAIN),
            ),
        ),
    ),
    'active-gift-product'   => array(
        'container' => 'div',
        'target'    => 'gift-product-data',
        'field'     => array(
            'type' => 'woocommerce_wp_checkbox',
            'args' => array(
                'id'            => '_active_gift_product',
                'wrapper_class' => 'wc_el_inv_woo_custom_fields',
                'label'         => esc_html__('Set this product as a gift', WC_EL_INV_TEXTDOMAIN),
                'value'         => $wc_el_inv_product ? $wc_el_inv_product->get_meta('_active_gift_product') : '',
                'desc_tip'      => true,
                'description'   => esc_html__('Activate the product as a gift. the product must have cost and tax (zero) to have an N2.2 nature on the invoice.',
                    WC_EL_INV_TEXTDOMAIN),
            ),
        ),
    ),
);

$wc_el_inv_reverseChargeGlobalActive = TaxFields::getReverseChargeActiveGlobally();
if ('yes' === $wc_el_inv_reverseChargeGlobalActive) {
    unset($wc_el_inv_args['active-reverse-charge']);
}

// @codingStandardsIgnoreLine
return apply_filters('wc_el_inv-product_data_inputs_args', $wc_el_inv_args);
