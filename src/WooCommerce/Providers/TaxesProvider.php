<?php

namespace WcElectronInvoice\WooCommerce\Providers;
use WcElectronInvoice\Providers\TaxProviderAbstract;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class TaxesProvider extends TaxProviderAbstract {

	function get_rates( $tax_class = '', $customer = null ) {
		return \WC_Tax::get_rates( $tax_class, $customer );
	}

	function get_base_tax_rates() {
		return \WC_Tax::get_base_tax_rates();
	}

	function get_rates_for_tax_class( $tax_class ) {
		return \WC_Tax::get_rates_for_tax_class( $tax_class );
	}

	function get_shipping_tax_rates() {
		return \WC_Tax::get_shipping_tax_rates();
	}

	/**
	 * @inheritDoc
	 */
	function is_tax_enabled() {
		return get_option( 'woocommerce_calc_taxes' );
	}

	/**
	 * @inheritDoc
	 */
	function get_provider_key() {
		return 'woocommerce';
	}
}
