<?php

namespace WcElectronInvoice\WooCommerce\Providers;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class Product extends \WcElectronInvoice\Providers\ProductAbstract {
	/**
	 * @var \WC_Product
	 */
	protected $product;


	public function get_id() {
		return $this->product->get_id();
	}

	public function get_sku() {
		return $this->product->get_sku();
	}

	public function get_tax_class() {
		// TODO andrea: does WooCommerce have some other tax class except for the empty one?
		return '';
	}

	public function get_tax_status() {
		// TODO implement
		return '';
	}
}
