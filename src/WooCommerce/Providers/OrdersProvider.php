<?php

namespace WcElectronInvoice\WooCommerce\Providers;


use WcElectronInvoice\Providers\OrdersProviderAbstract;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class OrdersProvider extends OrdersProviderAbstract {

	/**
	 * @inheritDoc
	 */
	public function getOrders( $args = array() ) {

		$tax_provider = new \WcElectronInvoice\WooCommerce\Providers\TaxesProvider();
		$query        = new \WC_Order_Query( $args );
		$orders       = [];

		foreach ( $query->get_orders() as $index => $orderId ) {

			$order = wc_get_order( $orderId );

			if ( $order instanceof \Automattic\WooCommerce\Admin\Overrides\OrderRefund || $order instanceof \WC_Order_Refund ) {
				$orders[] = new OrderRefund(
					$order,
					$this,
					$tax_provider
				);
				continue;
			}

			if ( $order instanceof \Automattic\WooCommerce\Admin\Overrides\Order || $order instanceof \WC_Order ) {
				$orders[] = new Order(
					$order,
					$this,
					$tax_provider
				);
				continue;
			}

		}

		return $orders;

	}

	/**
	 * @param $orderId
	 *
	 * @return bool|\WC_Order
	 */
	public function getOrder( $orderId ) {

		foreach ( $this->getOrders(['limit' => -1]) as $order ) {
			if ( $order->get_id() == $orderId ) {
				return $order;
			}
		}

		return wc_get_order($orderId);
	}

	/**
	 * @inerhitDoc
	 */
	public function name() {
		return 'woocommerce';
	}

	/**
	 * @inheritDoc
	 */
	public function get_label() {
		return __( 'WooCommerce', WC_EL_INV_TEXTDOMAIN );
	}

	/**
	 * @inheritDoc
	 */
	function mapArgs( $args ) {
		return $args;
	}
}
