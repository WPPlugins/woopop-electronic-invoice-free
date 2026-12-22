<?php
/**
 * scripts.php
 *
 * @since      5.5.4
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

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

// if WooCommerce isn't active, do not add any filters
if ( ! \WcElectronInvoice\Functions\isWooCommerceActive() ) {
	return [];
}

// Get the Environment.
$wc_el_inv_dev = ! ! ( 'dev' === WC_EL_INV_ENV );
$wc_el_inv_isSdiContext = \WcElectronInvoice\Integrations::isSdiContext();
$wc_el_inv_activeJsCfCheck = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('invoice_active_js_cf_check');
// The tax code checker library is left out of a channel-vertical package without SdI.
$wc_el_inv_loadCfScript = $wc_el_inv_isSdiContext && 'on' === $wc_el_inv_activeJsCfCheck
    && \WcElectronInvoice\Functions\packageShips('codice-fiscale');

$wc_el_inv_wcScripts = array();

// load scripts for WooCommerce Frontend
if ( ! is_admin() ) {
    $wc_el_inv_wcScripts = array_merge($wc_el_inv_wcScripts, array(
        array(
            'handle'    => 'wc_el_inv_cf',
            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/cf/codice-fiscale.js'),
            'deps'      => array(),
            'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'in_footer' => true,
            'enqueue'   => $wc_el_inv_loadCfScript && (is_account_page() || is_checkout() ?: false),
        ),
        // The tax code state per country, read by the invoice scripts of every provider: loaded before them.
        array(
            'handle'    => 'wc_el_inv_tax_code_state',
            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/taxCodeState.js'),
            'deps'      => array(),
            'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'in_footer' => true,
            'enqueue'   => is_account_page() || is_checkout() ?: \WcElectronInvoice\Functions\isWcBlockCheckoutPage(),
        ),
        array(
            'handle'    => 'wc_el_inv_invoice',
            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/invoiceFields.js'),
            'deps'      => array('wc_el_inv_tax_code_state'),
            'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'in_footer' => true,
            'enqueue'   => is_account_page() || is_checkout() ?: \WcElectronInvoice\Functions\isWcBlockCheckoutPage(),
        ),
    ));
}

add_filter( 'wc_el_inv-scripts_list', function ( $scripts ) use ( $wc_el_inv_wcScripts ) {
	return array_merge( $scripts, $wc_el_inv_wcScripts );
}, 10, 1 );
