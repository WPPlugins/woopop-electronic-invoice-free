<?php

namespace WcElectronInvoice\Providers;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class TaxesQuery {

	protected static $instance;

	private $taxProviders = [];

	/**
	 * Get tax provider by its key
	 * @param $provider_name
	 *
	 * @return TaxProviderAbstract
	 */
	public function getTaxProvider( $provider_key ) {

		/**
		 * Enqueue all order providers
		 * @hook wc_el_inv-enqueue_data_taxes_providers
		 *
		 * @param TaxProviderAbstract $this
		 *
		 * @return void
		 */
		do_action( 'wc_el_inv-enqueue_taxes_provider', $this );

		return isset($this->taxProviders[ $provider_key ]) ? $this->taxProviders[ $provider_key ] : null;


	}

	/**
	 * Return a single instance of OrderQuery
	 *
	 * @return TaxesQuery
	 */
	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new TaxesQuery();
		}

		return self::$instance;
	}

	/**
	 * Register a products provider
	 *
	 * @param TaxProviderAbstract $provider
	 *
	 * @return void
	 */
	public function register_provider( TaxProviderAbstract $provider ) {

		if ( ! in_array( $provider->get_provider_key(), $this->taxProviders ) ) {
			$this->taxProviders[$provider->get_provider_key()] = $provider;
		}

	}

}
