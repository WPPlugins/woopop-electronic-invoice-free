<?php

namespace WcElectronInvoice\WooCommerce\Providers;


use WcElectronInvoice\Providers\OrdersProviderAbstract;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class OrdersProvider extends OrdersProviderAbstract {

	/**
	 * @inheritDoc
	 */
	public function getOrders( $args = array() ) {

		$query        = new \WC_Order_Query( $args );
		$orders       = [];

		foreach ( $query->get_orders() as $index => $orderId ) {
			$orders[] = $this->getOrder( $orderId );
		}

		return $orders;

	}

	/**
	 * @param $orderId
	 *
	 * @return null|\WcElectronInvoice\Providers\Order|\WcElectronInvoice\Providers\OrderRefund
	 */
	public function getOrder( $orderId ) {

		$order = wc_get_order( $orderId );
		if ( $order instanceof \WC_Order_Refund ) {
			return new OrderRefund(
				$order,
				$this,
				new TaxesProvider()
			);
		}

		if ( $order instanceof \WC_Order ) {
			return new Order(
				$order,
				$this,
				new TaxesProvider()
			);
		}

		return null;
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
