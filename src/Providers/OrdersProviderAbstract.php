<?php

namespace WcElectronInvoice\Providers;

use WcElectronInvoice\Utils\TimeZone;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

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
	 * Return lightweight normalized document summaries for the admin XML list.
	 *
	 * The summary shape is intentionally array-based because the list pipeline
	 * persists the merged index for later bulk resolution.
	 *
	 * @param array $args
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public abstract function getOrderSummaries( $args = array() );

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
	 * Highest timestamp a provider date column can hold (9999-12-31 23:59:59 UTC).
	 */
	const DATE_FILTER_MAX_TIMESTAMP = 253402300799;

	/**
	 * Break a WooCommerce style date filter ("date_created") into its bounds.
	 *
	 * The XML list builds the value for WooCommerce, which reads it natively, and each other provider has to
	 * translate it into its own date arguments. The forms it can take:
	 *
	 * - ">1790812800" / "<1790812800" (also ">=" and "<="): one bound, the other end is open (null);
	 * - "1790812800...1790899199": both bounds;
	 * - "2026-10-01": that whole day in the store time zone (first and last second);
	 * - "1790812800": a single moment, as the providers have always received it.
	 *
	 * Anything else (an empty value, a non-numeric one, a date that does not exist, a bound of 0) is not a filter:
	 * a bound of 0 is an open end, and a value with no usable bound at all gives null, so the caller drops the
	 * filter instead of handing a string to gmdate(), which expects an integer.
	 *
	 * @param mixed $value The value of the date filter.
	 *
	 * @return array{type: string, from: int|null, to: int|null}|null `type` is "single" or "range".
	 */
	protected function parseDateFilter( $value ) {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( $value );

		if ( 1 === preg_match( '/^[0-9]{1,12}$/', $value ) ) {
			$timestamp = $this->clampDateFilterTimestamp( $value );

			return $timestamp ? array( 'type' => 'single', 'from' => $timestamp, 'to' => $timestamp ) : null;
		}

		if ( 1 === preg_match( '/^(>=|>|<=|<)([0-9]{1,12})$/', $value, $matches ) ) {
			$timestamp = $this->clampDateFilterTimestamp( $matches[2] );
			if ( ! $timestamp ) {
				return null;
			}

			return '>' === $matches[1][0]
				? array( 'type' => 'range', 'from' => $timestamp, 'to' => null )
				: array( 'type' => 'range', 'from' => null, 'to' => $timestamp );
		}

		if ( 1 === preg_match( '/^([0-9]{1,12})\.\.\.([0-9]{1,12})$/', $value, $matches ) ) {
			$from = $this->clampDateFilterTimestamp( $matches[1] );
			$to   = $this->clampDateFilterTimestamp( $matches[2] );

			return $from || $to ? array( 'type' => 'range', 'from' => $from, 'to' => $to ) : null;
		}

		if ( 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/', $value ) ) {
			try {
				$timeZone = ( new TimeZone() )->getTimeZone();
			} catch ( \Exception $e ) {
				$timeZone = new \DateTimeZone( 'UTC' );
			}
			$start = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, $timeZone );
			if ( ! $start || $start->format( 'Y-m-d' ) !== $value ) {
				return null;
			}

			return array(
				'type' => 'range',
				'from' => $start->getTimestamp(),
				'to'   => $start->setTime( 23, 59, 59 )->getTimestamp(),
			);
		}

		return null;
	}

	/**
	 * A digits-only timestamp as an integer inside the range of a date column, or null for 0 (an open end).
	 *
	 * @param string $digits Up to 12 digits.
	 *
	 * @return int|null
	 */
	private function clampDateFilterTimestamp( $digits ) {
		$timestamp = min( (int) $digits, self::DATE_FILTER_MAX_TIMESTAMP );

		return $timestamp > 0 ? $timestamp : null;
	}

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

	/**
	 * Build a stable key for a provider document summary.
	 *
	 * @param array<string, mixed> $summary
	 *
	 * @return string
	 */
	protected function buildSummaryDocumentKey( array $summary ) {
		return implode( ':', array(
			isset( $summary['provider'] ) ? (string) $summary['provider'] : $this->name(),
			isset( $summary['document_type'] ) ? (string) $summary['document_type'] : 'shop_order',
			isset( $summary['id'] ) ? (string) $summary['id'] : '0',
			isset( $summary['parent_id'] ) ? (string) $summary['parent_id'] : '0',
		) );
	}

	/**
	 * Normalize a provider document into the XML-list summary contract.
	 *
	 * @param OrderAbstract         $order
	 * @param array<string, mixed>  $extra
	 *
	 * @return array<string, mixed>
	 */
	protected function buildOrderSummary( OrderAbstract $order, array $extra = array() ) {
		$dateCreated = method_exists( $order, 'get_date_created' ) ? $this->normalizeSummaryDateValue( $order->get_date_created() ) : null;
		$dateModified = method_exists( $order, 'get_date_modified' ) ? $this->normalizeSummaryDateValue( $order->get_date_modified() ) : null;
		$dateCompleted = method_exists( $order, 'get_date_completed' ) ? $this->normalizeSummaryDateValue( $order->get_date_completed() ) : null;

		$summary = array(
			'id'             => (int) $order->get_id(),
			'provider'       => $order->get_provider(),
			'provider_label' => $order->get_provider_label(),
			'document_type'  => (string) $order->get_type(),
			'order_type'     => (string) $order->get_type(),
			'parent_id'      => (int) $order->get_parent_id(),
			'status'         => (string) $order->get_status(),
			'date_created'   => $dateCreated,
			'date_modified'  => $dateModified,
			'date_completed' => $dateCompleted,
			'invoice_number' => (string) $order->get_order_number_invoice(),
			'invoice_sent'   => $order->get_invoice_sent(),
			'choice_type'    => (string) $order->get_billing_choice_type(),
			'invoice_type'   => (string) $order->get_invoice_type(),
			'total'          => (float) $order->get_total(),
			'total_tax'      => method_exists( $order, 'get_total_tax' ) ? (float) $order->get_total_tax() : 0.0,
			'total_refunded' => (float) $order->get_total_refunded(),
			'sort_date'      => $dateCompleted ?: $dateCreated ?: $dateModified ?: 0,
		);

		$summary = array_merge( $summary, $extra );
		if ( ! isset( $summary['document_key'] ) || '' === (string) $summary['document_key'] ) {
			$summary['document_key'] = $this->buildSummaryDocumentKey( $summary );
		}

		return $summary;
	}

	/**
	 * Normalize supported date values into Unix timestamps for cross-provider sort/filter.
	 *
	 * @param mixed $value
	 *
	 * @return int|null
	 */
	protected function normalizeSummaryDateValue( $value ) {
		if ( $value instanceof \WC_DateTime || $value instanceof \DateTimeInterface ) {
			return $value->getTimestamp();
		}

		if ( is_numeric( $value ) ) {
			return (int) $value;
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$timestamp = strtotime( $value );
			if ( false !== $timestamp ) {
				return (int) $timestamp;
			}
		}

		return null;
	}

}
