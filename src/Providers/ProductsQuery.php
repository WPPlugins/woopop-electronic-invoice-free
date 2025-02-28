<?php

namespace WcElectronInvoice\Providers;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class ProductsQuery {

	private static $instance;

	private $productsProviders = [];

	/**
	 * Get Products from all providers
	 * @param $args
	 *
	 * @return array
	 */
	public function getProducts( $args = array(), $provider_name = '' ) {

		/**
		 * Enqueue all products providers
		 * @hook wc_el_inv-enquque_data_providers
		 *
		 * @param ProductsProviderAbstract $this
		 *
		 * @return void
		 */
		do_action( 'wc_el_inv-enqueue_products_provider', $this );

		$products = array();

		foreach ( $this->productsProviders as $provider ) {

			// If provider name is not empty and the provider name is not the same as the provider name, skip
			if ( !empty($provider_name) && $provider->name() !== $provider_name ) {
				continue;
			}

			foreach ( $provider->getProducts( $args ) as $product ) {
				array_push( $products, $product );
			}

		}

		return $products;
	}

	/**
	 * Get product by id and provider name
	 * @param $product_id
	 * @param $provider_name
	 *
	 * @return ProductAbstract
	 */
	public function getProduct( $product_id, $provider_key ) {

		/**
		 * Enqueue all order providers
		 * @hook wc_el_inv-enquque_data_providers
		 *
		 * @param ProductsProviderAbstract $this
		 *
		 * @return void
		 */
		do_action( 'wc_el_inv-enqueue_products_provider', $this );

		foreach ( $this->productsProviders as $provider ) {
			if ( $provider->get_provider_key() === $provider_key ) {
				return $provider->getProduct( $product_id );
			}
		}


	}

	/**
	 * Return a single instance of OrderQuery
	 *
	 * @return ProductsQuery
	 */
	public static function instance() {
		if ( ! isset( self::$instance ) ) {
			self::$instance = new ProductsQuery();
		}

		return self::$instance;
	}

	/**
	 * Register a products provider
	 *
	 * @param ProductsProviderAbstract $provider
	 *
	 * @return void
	 */
	public function register_provider( ProductsProviderAbstract $provider ) {

		if ( ! in_array( $provider->get_provider_key(), $this->productsProviders ) ) {
			$this->productsProviders[] = $provider;
		}

	}

}
