<?php
/**
 * productTabArgs.php
 *
 * @since      ${SINCE}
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

$tabs = array(
    'product'      => array(
        'label'  => esc_html__('Reverse charge', WC_EL_INV_TEXTDOMAIN),
        'target' => 'reverse_charge-product-data',
    ),
    'product-gift' => array(
        'label'  => esc_html__('Gift product', WC_EL_INV_TEXTDOMAIN),
        'target' => 'gift-product-data',
    ),
);

$reverseChargeGlobalActive = TaxFields::getReverseChargeActiveGlobally();
if ('yes' === $reverseChargeGlobalActive) {
    unset($tabs['product']);
}

return apply_filters('wc_el_inv-product_data_tabs', $tabs);
