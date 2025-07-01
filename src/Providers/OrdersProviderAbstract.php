<?php

namespace WcElectronInvoice\Providers;

abstract class OrdersProviderAbstract {

	const ORDERS_DEFAULT_LIST_STATUSES = ['processing', 'completed', 'refunded'];

	/**
	 * Get orders
	 *
	 * @param array $args
	 *
	 * @return array
	 */
	public abstract function getOrders( $args = array());

	/**
	 * Get order
	 * @param $orderId
	 *
	 * @return mixed
	 */
	public abstract function getOrder( $orderId );

	/**
	 * Enqueue the provider
	 *
	 * @return void
	 */
	public function enqueue() {
		OrderQuery::instance()->register_provider( $this );
	}

	/**
	 * Maps WooCommerce's query args to the provider's query args
	 * @param $args
	 *
	 * @return mixed
	 */
	abstract function mapArgs( $args );

	/**
	 * Get the provider name (slug, like woocommerce, pmpro, etc.)
	 * @return string
	 */
	public abstract function name();

	/**
	 * Get the provider label (like WooCommerce, PMPro, etc.)
	 * @return string
	 */
	public abstract function get_label();

}
