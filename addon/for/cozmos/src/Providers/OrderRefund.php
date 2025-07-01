<?php

namespace WooPoPCozmosLabsPMS\Providers;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class OrderRefund extends \WcElectronInvoice\Providers\OrderRefund {
	/**
	 * @var \PMS_Payment
	 */
	protected $order;

	function set_id() {
		// TODO: Implement set_id() method.
	}

	function set_order( $order ) {
		// TODO: Implement set_order() method.
	}

	function set_data() {
		// TODO: Implement set_data() method.
	}

	function set_payment_method() {
		// TODO: Implement set_payment_method() method.
	}

	function get_data() {
		// TODO: Implement get_data() method.
	}

	function get_id() {
		// TODO: Implement get_id() method.
	}

	function get_status() {
		// TODO: Implement get_status() method.
	}

	function get_meta( $key, $default = '' ) {
		// TODO: Implement get_meta() method.
	}

	function update_meta( $key, $value ) {
		// TODO: Implement update_meta() method.
	}

	function delete_meta( $key ) {
		// TODO: Implement update_meta() method.
	}

	function get_total() {
		// TODO: Implement get_total() method.
	}

	function get_payment_method() {
		// TODO: Implement get_payment_method() method.
	}

	function get_parent_id() {
		// TODO: Implement get_parent_id() method.
	}

	function get_invoice_type() {
		// TODO: Implement get_invoice_type() method.
	}

	function get_billing_tax_code() {
		// TODO: Implement get_billing_tax_code() method.
	}

	function get_sdi_type() {
		// TODO: Implement get_sdi_type() method.
	}

	function get_user_id() {
		// TODO: Implement get_user_id() method.
	}

	function get_type() {
		// TODO: Implement get_type() method.
	}

	function get_type_label( $orderType ) {
		// TODO: Implement get_type_label() method.
	}

	function get_total_refunded() {
		// TODO: Implement get_total_refunded() method.
	}

	function get_refunds() {
		// TODO: Implement get_refunds() method.
	}

	function get_remaining_refund_amount() {
		// TODO: Implement get_remaining_refund_amount() method.
	}

	function get_remaining_refund_items() {
		// TODO: Implement get_remaining_refund_items() method.
	}

	function get_total_qty_refunded() {
		// TODO: Implement get_total_qty_refunded() method.
	}

	function get_qty_refunded_for_item() {
		// TODO: Implement get_qty_refunded_for_item() method.
	}

	function get_refund_payment_method() {
		// TODO: Implement get_refund_payment_method() method.
	}

	function get_total_refunded_for_item( $item_id, $item_type ) {
		// TODO: Implement get_total_refunded_for_item() method.
	}

	function get_tax_refunded_for_item( $item_id, $item_type ) {
		// TODO: Implement get_tax_refunded_for_item() method.
	}

	/**
	 * @inheritDoc
	 */
	function get_items( $type = 'line_item' ) {
		// TODO: Implement get_items() method.
	}

	function get_invoice_sent( $order_id = '' ) {
		// TODO: Implement get_invoice_sent() method.
	}

	function set_invoice_sent( $sent, $order_id = '' ) {
		// TODO: Implement set_invoice_sent() method.
	}

	function set_invoice_sent_timestamp( $timestamp, $order_id = '' ) {
		// TODO: Implement set_invoice_sent_timestamp() method.
	}

	function get_invoice_sent_timestamp( $order_id = '' ) {
		// TODO: Implement get_invoice_sent_timestamp() method.
	}

	function get_vat_number() {
		// TODO: Implement get_vat_number() method.
	}

	function get_order_number_invoice() {
		// TODO: Implement get_order_number_invoice() method.
	}

	function get_edit_user_url() {
		// TODO: Implement get_edit_order_url() method.
	}

	function get_edit_order_url() {
		// TODO: Implement get_edit_order_url() method.
	}

	function get_currency() {
		// TODO: Implement get_currency() method.
	}

	function get_currency_symbol( $currency ) {
		// TODO: Implement get_currency_symbol() method.
	}

	function get_billing_choice_type() {
		// TODO: Implement get_billing_choice_type() method.
	}

	function orders_json_data( $data ) {
		// TODO: Implement orders_json_data() method.
	}

	function orders_json_args_filter_var( $args ) {
		// TODO: Implement orders_json_args_filter_var() method.
	}

	function get_nature_rc() {
		// TODO: Implement get_nature_rc() method.
	}

	function get_ref_norm_rc() {
		// TODO: Implement get_ref_norm_rc() method.
	}

	function set_date_completed( $timestamp ) {
		// TODO: Implement set_date_completed() method.
	}

	function save() {
		// TODO: Implement save() method.
	}

	function get_parent_order() {
		// TODO: Implement get_parent_order() method.
	}

	function get_billing_country() {
		// TODO: Implement get_billing_country() method.
	}

	function get_date_created() {
		// TODO: Implement get_date_created() method.
	}

	function get_date_completed() {
		// TODO: Implement get_date_completed() method.
	}
}
