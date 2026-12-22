<?php

namespace POPxPMPro\Functions;

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\WooCommerce\Fields\GeneralFields;
use WcElectronInvoice\WooCommerce\Fields\InvoiceFields;
use WcElectronInvoice\WooCommerce\Fields\TaxFields;
use function WcElectronInvoice\Functions\normalizeVatForVies;
use function WcElectronInvoice\Functions\reverseChargeMappingType;
use function WcElectronInvoice\Functions\sanitize;
use function WcElectronInvoice\Functions\sanMarinoSupport;
use function WcElectronInvoice\Functions\shouldCheckViesForReverseCharge;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

/**
 * Utils
 */
class Utils {

	/**
	 * BuildXml::singleOrderRefund() checks is_subclass_of() against this, which is false for the
	 * adapter's own class, so it must be the core base class.
	 */
	const CREDIT_NOTE_REFUND_PROVIDER_CLASS = \WcElectronInvoice\Providers\OrderRefund::class;

	/**
	 * Whether a paid order being saved gets today as its invoice date (#526).
	 *
	 * Only an order with no date and no number yet: the number and the date are given together when the payment
	 * succeeds. An order already numbered without a date (saved before the date was kept) is saved again by PMPro
	 * itself, for a note or a gateway webhook, and must not move to that day; its document takes the order date.
	 *
	 * @since 7.3.5
	 *
	 * @param mixed $invoiceDate   The order_date_invoice meta.
	 * @param mixed $invoiceNumber The order_number_invoice meta.
	 *
	 * @return bool
	 */
	public static function pmProNeedsInvoiceDate($invoiceDate, $invoiceNumber): bool
	{
	    return empty($invoiceDate) && empty($invoiceNumber);
	}

	/**
	 * Empties the company-only order meta of a private order.
	 *
	 * The company fields stay in the checkout form (hidden, pre-filled from the user profile) when
	 * the customer picks "private", so PMPro saves them on the order anyway. The tax code is kept.
	 *
	 * @param int $orderId
	 *
	 * @return void
	 */
	public static function pmProClearCompanyDataOnPrivateOrder( int $orderId ): void {
		if ( $orderId < 1 || 'private' !== get_pmpro_membership_order_meta( $orderId, 'billing_invoice_type', true ) ) {
			return;
		}

		foreach ( [ 'billing_vat_number', 'billing_company', 'billing_sdi_type' ] as $metaKey ) {
			if ( '' !== (string) get_pmpro_membership_order_meta( $orderId, $metaKey, true ) ) {
				update_pmpro_membership_order_meta( $orderId, $metaKey, '' );
			}
		}
	}

	/**
	 * In-request PMPro order processing locks.
	 *
	 * Used to avoid recursive `pmpro_updated_order` / `pmpro_added_order`
	 * re-entry when POP updates PMPro order meta and PMPro triggers the same
	 * hook again during the same request.
	 *
	 * @var array<string, bool>
	 */
	protected static $pmproOrderProcessingLocks = [];

	/**
	 * Order meta the generated invoice / credit note files are built from, and that the admin
	 * order screen can change.
	 */
	const DOCUMENT_DATA_META_KEYS = [
		'billing_choice_type',
		'billing_invoice_type',
		'billing_sdi_type',
		'billing_vat_number',
		'billing_company',
		'billing_tax_code',
		'billing_firstname',
		'billing_lastname',
		'billing_address1',
		'billing_address2',
		'billing_city',
		'billing_state',
		'billing_postcode',
		'billing_country',
		'billing_phone',
		'order_number_invoice',
		'order_date_invoice',
		'nature_rc',
		'ref_norm_rc',
	];

	/**
	 * Document data of the orders, as it was before the admin order screen saved them, by order id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	protected static $documentDataBaseline = [];

	/**
	 * The data the invoice and credit note of an order are built from, read from the database.
	 *
	 * The status is not part of it: an order that becomes refunded gets a credit note, but the
	 * invoice already generated stays what it was.
	 *
	 * @param int $orderId
	 *
	 * @return array<string, mixed>
	 */
	public static function pmproDocumentDataSnapshot( int $orderId ): array {
		$order = new \MemberOrder( $orderId );

		$snapshot = [
			'subtotal'      => (string) ( $order->subtotal ?? '' ),
			'tax'           => (string) ( $order->tax ?? '' ),
			'total'         => (string) ( $order->total ?? '' ),
			'membership_id' => (string) ( $order->membership_id ?? '' ),
			// The admin order form has date, hour and minute fields only: saving it rewrites the order
			// time to the minute, so the seconds of a time stored earlier are not a change.
			'timestamp'     => is_numeric( $order->timestamp ?? '' ) ? (string) ( intdiv( (int) $order->timestamp, 60 ) * 60 ) : (string) ( $order->timestamp ?? '' ),
			'billing'       => (array) ( $order->billing ?? [] ),
			'meta'          => [],
		];

		foreach ( self::DOCUMENT_DATA_META_KEYS as $metaKey ) {
			$snapshot['meta'][ $metaKey ] = (string) get_pmpro_membership_order_meta( $orderId, $metaKey, true );
		}

		// The admin order form has date, hours and minutes fields only: saving it rewrites the invoice
		// date to the minute, so the seconds of a date stored earlier are not a change.
		$snapshot['meta']['order_date_invoice'] = substr( $snapshot['meta']['order_date_invoice'], 0, 16 );

		return $snapshot;
	}

	/**
	 * Remember the document data an order has right now, before the admin order screen saves it.
	 *
	 * Only the first call per order counts: it is the state the cached files were generated from.
	 *
	 * @param int $orderId
	 *
	 * @return void
	 */
	public static function pmproRememberDocumentData( int $orderId ): void {
		if ( $orderId < 1 || isset( self::$documentDataBaseline[ $orderId ] ) ) {
			return;
		}

		self::$documentDataBaseline[ $orderId ] = self::pmproDocumentDataSnapshot( $orderId );
	}

	/**
	 * Whether the document data of an order is not what pmproRememberDocumentData() saw.
	 *
	 * Answers true when nothing was remembered: with no baseline to compare, the cached files
	 * are treated as stale, which is the safe side.
	 *
	 * @param int $orderId
	 *
	 * @return bool
	 */
	public static function pmproDocumentDataChanged( int $orderId ): bool {
		if ( ! isset( self::$documentDataBaseline[ $orderId ] ) ) {
			return true;
		}

		$baseline = self::$documentDataBaseline[ $orderId ];
		unset( self::$documentDataBaseline[ $orderId ] );

		return $baseline !== self::pmproDocumentDataSnapshot( $orderId );
	}

	/**
	 * Acquire a PMPro order processing lock for the current request.
	 *
	 * @param int    $orderId
	 * @param string $scope
	 *
	 * @return bool
	 */
	public static function acquirePmproOrderProcessingLock( int $orderId, string $scope = 'default' ): bool {
		if ( $orderId < 1 ) {
			return true;
		}

		$scope   = sanitize_key( $scope ) ?: 'default';
		$lockKey = "{$scope}:{$orderId}";
		if ( isset( self::$pmproOrderProcessingLocks[ $lockKey ] ) ) {
			return false;
		}

		self::$pmproOrderProcessingLocks[ $lockKey ] = true;

		return true;
	}

	/**
	 * Release a PMPro order processing lock for the current request.
	 *
	 * @param int    $orderId
	 * @param string $scope
	 *
	 * @return void
	 */
	public static function releasePmproOrderProcessingLock( int $orderId, string $scope = 'default' ): void {
		if ( $orderId < 1 ) {
			return;
		}

		$scope   = sanitize_key( $scope ) ?: 'default';
		$lockKey = "{$scope}:{$orderId}";
		unset( self::$pmproOrderProcessingLocks[ $lockKey ] );
	}

	/**
	 * Level cost text ("$25.00 +IVA per Month") built with the price filters currently active.
	 *
	 * @param string|null $level_id
	 *
	 * @return string
	 */
	private static function pmProLevelCostText( $level_id ): string {
		if ( ! $level_id ) {
			return '';
		}

		$level          = pmpro_getLevel( $level_id );
		$billing_amount = pmpro_formatPrice( $level->billing_amount );
		if ( 1 == $level->cycle_number ) {
			// translators: %1$s - price, %2$s - period.
			return sprintf( esc_html__( '%1$s per %2$s', WC_EL_INV_TEXTDOMAIN ),
				$billing_amount,
				pmpro_translate_billing_period( $level->cycle_period, $level->cycle_number ) );
		}

		// translators: %1$s - price, %2$d - number, %3$s - period.
		return sprintf( esc_html__( '%1$s every %2$d %3$s', WC_EL_INV_TEXTDOMAIN ),
			$billing_amount, $level->cycle_number,
			pmpro_translate_billing_period( $level->cycle_period, $level->cycle_number ) );
	}

	/**
	 * pmProViesCheck
	 *
	 * @return void
	 */
	public static function pmProViesCheck() {
		// A native wp_ajax_/wp_ajax_nopriv_ action: nothing else checks a nonce before this runs. Same
		// general-purpose nonce as popCheckoutViesCheck(), localized as wc_el_inv_invoice.ajax_nonce.
		if ( ! check_ajax_referer( 'wc_el_inv_ajax-ajax_nonce', 'nonce', false ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', WC_EL_INV_TEXTDOMAIN ) ] );

			return;
		}

		$customerInvoiceType = trim( sanitize( ( isset( $_POST['invoice_type'] ) && is_scalar( $_POST['invoice_type'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_type'] ) ) : false ) ) ) ?: null;
		$level_id            = trim( sanitize( ( isset( $_POST['level'] ) && is_scalar( $_POST['level'] ) ? sanitize_text_field( wp_unslash( $_POST['level'] ) ) : false ) ) ) ?: null;
		$vatNumber           = trim( sanitize( ( isset( $_POST['vat_number'] ) && is_scalar( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : false ) ) ) ?: null;
		$country             = trim( sanitize( ( isset( $_POST['country'] ) && is_scalar( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : false ) ) ) ?: null;

		// The 'message' texts below are shown by the checkout script with jQuery .text(), which does not
		// decode HTML entities: they must be plain (translated) text, not esc_html__() output.
		// A private customer has no VAT number to check: the company fields stay in the form (hidden,
		// pre-filled from the profile), so answer with the price that includes the tax label.
		if ( 'private' === $customerInvoiceType ) {
			wp_send_json_success( [
				'log_message' => esc_html__( 'Vies control not necessary', WC_EL_INV_TEXTDOMAIN ),
				'message'     => null,
				'price'       => self::pmProLevelCostText( $level_id ),
			] );
		}

		// No need for vies control
		if ( 'IT' === $country ) {
			wp_send_json_success( [
				'log_message' => esc_html__( 'Vies control not necessary', WC_EL_INV_TEXTDOMAIN ),
				'message'     => null,
			] );
		}

		if ( empty( $vatNumber ) || empty( $country ) ) {
			wp_send_json_error( [
				'message' => __( 'Missing data for VAT verification.', WC_EL_INV_TEXTDOMAIN ),
			] );
		}

		$vatCode = normalizeVatForVies( $vatNumber, $country );

		try {
			$valid = InvoiceFields::viesCheck( $vatCode, $country );

			if ( $valid ) {
				// Remove tax label
				remove_filter( 'pmpro_format_price', 'wc_el_inv_pmproFormatPrice_CouncilDirective_2006_112_EC' );
				$cost_text = '';

				if ( $level_id ) {
					// Price excludes tax
					$level = pmpro_getLevel( $level_id );
					if ( 1 == $level->cycle_number ) {
						// translators: %1$s - price, %2$s - period.
						$cost_text = sprintf( esc_html__( '%1$s per %2$s', WC_EL_INV_TEXTDOMAIN ),
							pmpro_formatPrice( $level->billing_amount ),
							pmpro_translate_billing_period( $level->cycle_period, $level->cycle_number ) );
					} else {
						// translators: %1$s - price, %2$d - number, %3$s - period.
						$cost_text = sprintf( esc_html__( '%1$s every %2$d %3$s', WC_EL_INV_TEXTDOMAIN ),
							pmpro_formatPrice( $level->billing_amount ), $level->cycle_number,
							pmpro_translate_billing_period( $level->cycle_period, $level->cycle_number ) );
					}
				}
				wp_send_json_success( [
					'message' => __( 'VAT valid for VIES', WC_EL_INV_TEXTDOMAIN ),
					'price'   => "{$cost_text}",
				] );
			} else {
				// Price includes tax
				$cost_text = self::pmProLevelCostText( $level_id );

				wp_send_json_error( [
					'message' => __( 'The VAT number entered is not valid for VIES', WC_EL_INV_TEXTDOMAIN ),
					'price'   => "{$cost_text}",
				] );
			}
		} catch ( \Exception $e ) {
			wp_send_json_error( [
				'message' => __( 'Error during VIES verification: ', WC_EL_INV_TEXTDOMAIN ) . $e->getMessage(),
			] );
		}
	}

	/**
	 * pmProConnectedInvoiceNumber
	 *
	 * @param $obj
	 *
	 * @return string|void
	 * @throws \Exception
	 */
	public static function pmProConnectedInvoiceNumber( $obj ) {
		// PMPro use Order object - return parent invoice number
		$order = OrderQuery::instance()->getProviderOrder( $obj->id, 'pmpro' );
		if ( 'refunded' === $order->get_status() ) {
			$number = $order->get_meta( 'order_number_invoice' );

			$numerationType = $order->get_billing_choice_type() ?: 'invoice';
			$choiceType     = \WcElectronInvoice\Xml\ExportRequest::get( 'choice_type' );

			if ( $numerationType === 'invoice' && 'receipt' === $choiceType ) {
				$numerationType = 'receipt';
			} elseif ( 'invoice' === $choiceType ) {
				$numerationType = 'invoice';
			}

			$number = \WcElectronInvoice\Functions\buildFormattedInvoiceNumberValue( $order, $numerationType, (int) $number );

			$formattedNumber = $order->get_meta( "shop_order_formatted_number_{$order->get_id()}" ) ?? null;
			if ( $formattedNumber ) {
				return $formattedNumber;
			}

			return $number;
		}
	}

	/**
	 * pmProGetNetSubscriptionAmount
	 *
	 * @param float $amount
	 * @param int $order_id
	 *
	 * @return float|mixed
	 * @throws \Exception
	 */
	public static function pmProGetNetSubscriptionAmount( float $amount, int $order_id, $provider = 'pmpro' ) {
		if ( empty( $order_id ) ) {
			return $amount;
		}

		if ( 'pmpro' !== $provider ) {
			return $amount;
		}

		$order = OrderQuery::instance()->getProviderOrder( $order_id, 'pmpro' );

		$stampDuty = floatval( $order->get_meta( 'stamp_duty_fee_value' ) );
		$rivalsa   = floatval( $order->get_meta( 'rivalsa_fee_value' ) );

		$netAmount = $amount - $stampDuty - $rivalsa;

		if ( $netAmount < 0 ) {
			$netAmount = 0;
		}

		return max( 0, $netAmount );
	}

	/**
	 * Extend duplicate-check lookup for PMPro numeration.
	 *
	 * @param bool   $exists
	 * @param int    $number
	 * @param string $optionKeyName
	 *
	 * @return bool
	 */
	public static function pmproNextNumberAlreadyAssigned( $exists, $number, $optionKeyName ) {
		if ( $exists || (int) $number < 1 ) {
			return (bool) $exists;
		}

		$lastAssigned = self::pmproLastAssignedNumberForSeries( 0, $optionKeyName );

		return ( $lastAssigned > 0 && $lastAssigned === (int) $number );
	}

	/**
	 * Contribute PMPro last assigned candidate for current series.
	 *
	 * @param array  $candidate
	 * @param string $optionKeyName
	 *
	 * @return array
	 */
	public static function pmproLastAssignedCandidateForSeries( $candidate, $optionKeyName ) {
		$candidate = \WcElectronInvoice\Functions\normalizeLastAssignedCandidate( $candidate );

		if ( 'number_next_invoice' !== $optionKeyName && 'number_next_receipt' !== $optionKeyName ) {
			return $candidate;
		}

		try {
			$provider = OrderQuery::instance()->get_provider( 'pmpro' );
			if ( ! $provider || ! method_exists( $provider, 'getOrders' ) ) {
				return $candidate;
			}

			$limit = (int) apply_filters(
				'wc_el_inv-next_number_recent_provider_orders_limit',
				200,
				'pmpro',
				$optionKeyName,
				0
			);
			if ( $limit < 1 ) {
				$limit = 1;
			}

			$orders = $provider->getOrders( [
				'status'  => [ 'completed', 'processing' ],
				'limit'   => $limit,
				'orderby' => 'date',
				'order'   => 'DESC',
			] );
			if ( ! is_array( $orders ) ) {
				return $candidate;
			}

			$seriesContext = \WcElectronInvoice\Functions\getNextNumberSeriesContext( $optionKeyName );
			$pmproCandidate = [];

			foreach ( $orders as $order ) {
				if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
					continue;
				}

				$invoiceNumber = (int) $order->get_meta( 'order_number_invoice', true );
				if ( $invoiceNumber < 1 ) {
					continue;
				}

				$choiceType = (string) $order->get_meta( '_billing_choice_type', true );
				$isReceipt  = ( 'receipt' === $choiceType );
				if ( 'number_next_receipt' === $optionKeyName && ! $isReceipt ) {
					continue;
				}
				if ( 'number_next_invoice' === $optionKeyName && $isReceipt ) {
					continue;
				}

				if ( \WcElectronInvoice\Functions\isOrderInNextNumberSeries( $order, $seriesContext ) ) {
					$pmproCandidate = [
						'number'    => $invoiceNumber,
						'timestamp' => (int) \WcElectronInvoice\Functions\getOrderComparableTimestamp( $order ),
						'provider'  => 'pmpro',
						'order_id'  => method_exists( $order, 'get_id' ) ? (int) $order->get_id() : 0,
					];
					break;
				}
			}
		} catch ( \Throwable $e ) {
			return $candidate;
		}

		return \WcElectronInvoice\Functions\pickBetterLastAssignedCandidate( $candidate, $pmproCandidate );
	}

	/**
	 * Legacy int-based callback kept for backward compatibility.
	 *
	 * @param int    $lastAssigned
	 * @param string $optionKeyName
	 * @param array  $currentCandidate
	 *
	 * @return int
	 */
	public static function pmproLastAssignedNumberForSeries( $lastAssigned, $optionKeyName, $currentCandidate = [] ) {
		$baseCandidate = \WcElectronInvoice\Functions\normalizeLastAssignedCandidate( array_merge(
			[
				'number' => (int) $lastAssigned,
			],
			is_array( $currentCandidate ) ? $currentCandidate : []
		) );
		$bestCandidate = self::pmproLastAssignedCandidateForSeries( $baseCandidate, $optionKeyName );

		return (int) $bestCandidate['number'];
	}

	/** ---------------------------------------------------------- **
	 * RIVALSA
	 * ----------------------------------------------------------- **/

	/**
	 * pmProAddRivalsaFee
	 *
	 * Add fee and increment - initial_payment
	 *
	 * @param $level
	 *
	 * @return mixed
	 */
	public static function pmProAddRivalsaFee( $level ) {
		if ( ! GeneralFields::isItalianRivalsaActive() ) {
			return $level;
		}

		// Rivalsa INPS
		$addRivalsa = OptionPage::init()->getOptions( 'add_rivalsa_inps' );
		if ( 'on' !== $addRivalsa ) {
			return $level;
		}

		$initialPayment = floatval( $level->initial_payment );
		if ( $initialPayment > 0 ) {
			$fee_percentage = floatval( apply_filters( 'wc_el_inv-rivalsa_inps_aliquota', 0.04 ) );

			$level->initial_payment += $initialPayment * $fee_percentage;
			$level->billing_amount  += floatval( $level->billing_amount ) * $fee_percentage;

			// Salva dati per ordine
			$level->rivalsa_fee_name  = apply_filters( 'wc_el_inv-rivalsa_inps_name', 'Rivalsa INPS' );
			$level->rivalsa_fee_value = $initialPayment * $fee_percentage;
			$level->rivalsa_applied   = true;
		}

		return $level;
	}

	/**
	 * pmProShowRivalsaNotice
	 *
	 * @param $level
	 *
	 * @return void
	 */
	public static function pmProShowRivalsaNotice( $level ) {
		if ( ! GeneralFields::isItalianRivalsaActive() ) {
			return;
		}

		$addRivalsa    = OptionPage::init()->getOptions( 'add_rivalsa_inps' );
		$vat_rate      = floatval( $level->vat_rate ?? 0 );
		$initialAmount = floatval( $level->initial_payment );

		if ( 'on' === $addRivalsa && $vat_rate == 0 && $initialAmount > 0 ) {
			$rivalsa = $level->rivalsa_fee_value ?? 0;
			$message = sprintf(
				'<div class="pmpro_rivalsa_notice"><small>%s</small></div>',
				sprintf(
				/* translators: %s = rivalsa amount */
					__( 'INPS contribution (rivalsa) of €%s has been applied to this VAT-exempt transaction.',
						WC_EL_INV_TEXTDOMAIN ),
					number_format( $rivalsa, 2 )
				)
			);

			echo wp_kses_post( apply_filters( 'wc_el_inv-pmpro_rivalsa_notice_html', $message, $level ) );
		}
	}

	/**
	 * pmProShowInOrderRivalsaNotice
	 *
	 * @param $invoice
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function pmProShowInOrderRivalsaNotice( $invoice ) {
		$order     = OrderQuery::instance()->getProviderOrder( $invoice->id, 'pmpro' );
		$fee_name  = $order->get_meta( 'rivalsa_fee_name' );
		$fee_value = $order->get_meta( 'rivalsa_fee_value' );

		if ( empty( $fee_value ) ) {
			return;
		}

		printf(
			'<li><strong>%s:</strong> €%s</li>',
			esc_html( $fee_name ),
			number_format( (float) $fee_value, 2 )
		);
	}

	/** ---------------------------------------------------------- **
	 * BOLLO
	 * ----------------------------------------------------------- **/

	/**
	 * pmProAddStampDutyFee
	 *
	 * Add fee and increment - initial_payment
	 *
	 * @param $level
	 *
	 * @return mixed
	 */
	public static function pmProAddStampDutyFee( $level ) {
		if ( ! GeneralFields::isItalianStampDutyActive() ) {
			return $level;
		}

		$initialAmount = floatval( $level->initial_payment );
		if ( $initialAmount > 77.47 ) {
			$paidCustomerDuty = OptionPage::init()->getOptions( 'stamp_duty_paid_customer' );

			$fee_value = 2.00;

			if ( 'on' === $paidCustomerDuty ) {
				$level->initial_payment += $fee_value;

				if ( $level->billing_amount > 77.47 ) {
					$level->billing_amount += $fee_value;
				}
			}

			$level->stamp_duty_fee_name  = apply_filters( 'wc_el_inv-pmpro_stamp_duty_name', 'Imposta di Bollo' );
			$level->stamp_duty_fee_value = $fee_value;
			$level->stamp_duty_paid_by   = ( 'on' === $paidCustomerDuty ) ? 'customer' : 'merchant';
			$level->stamp_duty_applied   = true;
		}

		return $level;
	}

	/**
	 * pmProShowStampDutyNotice
	 *
	 * @param $level
	 *
	 * @return void
	 */
	public static function pmProShowStampDutyNotice( $level ) {
		if ( ! GeneralFields::isItalianStampDutyActive() ) {
			return $level;
		}

		$paidCustomerDuty = OptionPage::init()->getOptions( 'stamp_duty_paid_customer' );
		$initialAmount    = floatval( $level->initial_payment );

		// Apply only if no VAT and total > €77.47
		if ( $initialAmount > 77.47 ) {
			$fee_value = 2.00;
			if ( 'on' === $paidCustomerDuty ) {
				$message = sprintf(
					'<div class="pmpro_stamp_duty_notice"><small>%s</small></div>',
					sprintf(
					/* translators: %s = stamp duty amount (e.g. 2.00) */
						__( 'A stamp duty of €%s has been applied, as required for VAT-exempt transactions exceeding €77.47.',
							WC_EL_INV_TEXTDOMAIN ),
						number_format( $fee_value, 2 )
					)
				);
			} else {
				$message = sprintf(
					'<div class="pmpro_stamp_duty_notice"><small>%s</small></div>',
					sprintf(
					/* translators: %s = stamp duty amount (e.g. 2.00) */
						__( 'VAT-exempt transaction exceeding €77.47 — stamp duty of €%s paid by the merchant.',
							WC_EL_INV_TEXTDOMAIN ),
						number_format( $fee_value, 2 )
					)
				);
			}

			echo wp_kses_post( apply_filters( 'wc_el_inv-pmpro_stamp_duty_notice_html', $message, $level ) );
		}
	}

	/**
	 * pmProShowInOrderStampDutyNotice
	 *
	 * @param $invoice
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function pmProShowInOrderStampDutyNotice( $invoice ) {
		$order     = OrderQuery::instance()->getProviderOrder( $invoice->id, 'pmpro' );
		$fee_name  = $order->get_meta( 'stamp_duty_fee_name' );
		$fee_value = $order->get_meta( 'stamp_duty_fee_value' );

		if ( empty( $fee_value ) ) {
			return;
		}

		printf(
			'<li><strong>%s:</strong> €%s</li>',
			esc_html( $fee_name ),
			number_format( (float) $fee_value, 2 )
		);
	}

    /** ---------------------------------------------------------- **
     * CREDIT NOTE
     * ----------------------------------------------------------- **/

	/**
	 * Generate a credit note for a PMPro refunded order.
	 *
	 * - Only if the original invoice was already issued (order_number_invoice exists).
	 * - Uses the correct credit note numeration series:
	 *   number_next_credit_note or number_next_credit_note_receipt
	 * - Saves deterministic refund date.
	 * - Delegates XML generation to BuildXml passing the OrderRefund object.
	 *
	 * @param int    $orderId
	 * @param string $provider
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function pmProGenerateCreditNote($orderId, $provider = 'pmpro')
	{
		$orderId = (int) $orderId;
		if ($orderId < 1) {
			return;
		}

		$providerKey = sanitize_key($provider);
		$order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($orderId, $providerKey);
		if (! $order || ! method_exists($order, 'get_refunds')) {
			return;
		}

		// Guard: original invoice must be issued
		$originalInvoiceNumber = $order->get_meta('order_number_invoice', true);
		if (empty($originalInvoiceNumber)) {
			// No original invoice issued — do not generate credit note
			return;
		}

		$refunds = $order->get_refunds();
		if (empty($refunds) || ! is_array($refunds)) {
			return;
		}

		/** @var \POPxPMPro\Providers\OrderRefund $refund */
		$refund = $refunds[0];

		// Check if credit note number already assigned
		$creditNoteNumber = $refund->get_meta("refund_number_invoice-{$orderId}", true);
		if (! empty($creditNoteNumber)) {
			// Already generated — skip
			return;
		}

	// Determine correct numeration series for credit note:
	// Use the original order's billing_choice_type (invoice or receipt)
	$choiceType = $order->get_billing_choice_type() ?: 'invoice';
	$numerationSeries = ('receipt' === $choiceType)
		? 'credit_note_receipt'
		: 'credit_note';

	// Only use credit note series if it is active; otherwise fall back to standard series
	$isCreditNoteActive = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions("numeration_{$numerationSeries}_active");
	if ('on' !== $isCreditNoteActive) {
		// Fall back to standard invoice/receipt series
		$numerationSeries = ('receipt' === $choiceType) ? 'receipt' : 'invoice';
	}

	$number = \WcElectronInvoice\Functions\getNextInvoiceNumber("number_next_{$numerationSeries}");
		if (empty($number) || (int) $number < 1) {
			return;
		}

		// Save credit note number and formatted number
		$refund->update_meta("refund_number_invoice-{$orderId}", $number);
		\WcElectronInvoice\Functions\setFormattedInvoiceNumber($refund, $numerationSeries);
		$refund->save();

		// Save deterministic refund date (only if not already set)
		$refundedDate = $refund->get_meta('refunded_date', true);
		if (empty($refundedDate)) {
			$refundedDate = current_time('mysql');
			$refund->update_meta('refunded_date', $refundedDate);
		}

		// The XML is built (which calls the POP API) only when saving XML to a directory is enabled,
		// like the invoice path; otherwise the credit note number/date are all that is set on save.
		$enableSaving = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('invoice_saving_directory_xml_enable');
		if ('on' !== $enableSaving) {
			\WcElectronInvoice\Functions\log(
				sprintf('POP PMPro - Credit note numbered for order #%d, number: %s (XML saving disabled, no XML built)', $orderId, $number)
			);
			return;
		}

		// Generate XML using BuildXml with the OrderRefund object
		$buildXml = new \WcElectronInvoice\Xml\BuildXml();
		$buildXml->singleOrderXmlData($refund, self::CREDIT_NOTE_REFUND_PROVIDER_CLASS);

		if (empty($buildXml->xmlData)) {
			\WcElectronInvoice\Functions\log(
				sprintf('POP PMPro - Credit note XML skipped for order #%d: no refund data could be built', $orderId)
			);
			return;
		}

		$createXml = new \WcElectronInvoice\Xml\CreateXml(new \SimpleXMLElement(
			'<?xml version="1.0" encoding="UTF-8"?><xmlns:p:FatturaElettronica/>',
			LIBXML_NOERROR,
			false,
			'p',
			true)
		);

		// Capture XML output (mirrors getXmlFromOrder behavior)
		ob_start();
		try {
			$createXml->create($buildXml->xmlData);
		} catch (\WcElectronInvoice\Xml\DocumentBlockedException $e) {
			ob_end_clean();
			\WcElectronInvoice\Functions\log(
				sprintf('POP PMPro - Credit note XML not saved for order #%d: %s', $orderId, $e->getMessage())
			);
			return;
		} catch (\WcElectronInvoice\Xml\ProgressiveLockException $e) {
			// The credit note keeps its number; its XML is not saved without the file name code (#454).
			ob_end_clean();
			\WcElectronInvoice\Functions\log(
				sprintf('POP PMPro - Credit note XML not saved for order #%d: %s', $orderId, $e->getMessage())
			);
			return;
		}
		$xmlOutput = ob_get_clean();

		// create() sets XML download headers meant for a standalone XML response; this runs inside
		// the PMPro admin save request, whose HTML page would otherwise be served as application/xml.
		if (! headers_sent()) {
			header_remove('Content-Disposition');
			header('Content-Type: text/html; charset=' . get_option('blog_charset'));
		}

		// Save XML to file
		if ('on' === $enableSaving) {
			$xmlDir = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('invoice_saving_directory_xml');
			if (empty($xmlDir)) {
				$xmlDir = trailingslashit(wp_upload_dir()['basedir']) . 'pop-invoice';
				wp_mkdir_p($xmlDir);
			}

			$fileName = \WcElectronInvoice\Functions\getOrderInvoiceFileProgressiveNumber($refund);
			$file     = $xmlDir . "/TD04_refund_{$orderId}_" . $fileName . '.xml';

			// Use the same filter as CreateXml for file path
			$file = apply_filters(
				'wc_el_inv-invoice_create_xml_by_order_status_file',
				$file,
				$xmlDir,
				'TD04',
				'refund',
				$orderId,
				$fileName,
				$providerKey
			);

			\WcElectronInvoice\Functions\fsPutContents($file, $xmlOutput);
			\WcElectronInvoice\Functions\log(
				sprintf('POP PMPro - Credit note XML saved for order #%d: %s', $orderId, $file)
			);
		}

		\WcElectronInvoice\Functions\log(
			sprintf('POP PMPro - Credit note generated for order #%d, number: %s', $orderId, $number)
		);
	}

	/** ---------------------------------------------------------- **
	 * SAVE FEES
	 * ----------------------------------------------------------- **/

	/**
	 * Save Fees
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function pmProSaveFeesCheckout( $morder ) {
		\WcElectronInvoice\Functions\log(
			sprintf( 'POP PMPro - pmProSaveFees called for order #%d — %s', $morder->id, 'checkout' )
		);

		$order = OrderQuery::instance()->getProviderOrder( $morder->id, 'pmpro' );
		$level = $morder->membership_level ?? pmpro_getLevel( $morder->membership_id );

		// fetch from level
		$stamp_duty_fee_name  = $level->stamp_duty_fee_name ?? '';
		$stamp_duty_fee_value = $level->stamp_duty_fee_value ?? 0;
		$stamp_duty_paid_by   = $level->stamp_duty_paid_by ?? 'merchant';
		$stamp_duty_applied   = $level->stamp_duty_applied ?? false;

		if ( $stamp_duty_applied && $stamp_duty_fee_value > 0 ) {
			$order->update_meta( 'stamp_duty_fee_name', $stamp_duty_fee_name );
			$order->update_meta( 'stamp_duty_fee_value', $stamp_duty_fee_value );
			$order->update_meta( 'stamp_duty_paid_by', $stamp_duty_paid_by );
		}

		$rivalsa_fee_name  = $level->rivalsa_fee_name ?? '';
		$rivalsa_fee_value = $level->rivalsa_fee_value ?? 0;
		$rivalsa_applied   = $level->rivalsa_applied ?? false;

		if ( $rivalsa_applied && $rivalsa_fee_value > 0 ) {
			$order->update_meta( 'rivalsa_fee_name', $rivalsa_fee_name );
			$order->update_meta( 'rivalsa_fee_value', $rivalsa_fee_value );
		}
	}

	/**
	 * Save Fees
	 *
	 * @return void
	 * @throws \Exception
	 */
	public static function pmProSaveFeesRenewal( $morder ) {
		global $wpdb;

		\WcElectronInvoice\Functions\log(
			sprintf( 'POP PMPro - pmProSaveFees called for order #%d — %s', $morder->id, 'renewal' )
		);

		$order = OrderQuery::instance()->getProviderOrder( $morder->id, 'pmpro' );

		// Renewal (webhook)
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- querying a third-party plugin's own custom table (not a WP core table with object-cache support); already fully parameterized via $wpdb->prepare()
		$previous_order_id = $wpdb->get_var( $wpdb->prepare( "
            SELECT id FROM {$wpdb->pmpro_membership_orders}
            WHERE subscription_transaction_id = %s
              AND id <> %d
            ORDER BY id DESC
            LIMIT 1
        ", $morder->subscription_transaction_id, $morder->id ) );

		// todo: enhance. having a previous order is great to copy the configuration, but this is basically a workaround.
		//       we should re-calculate fees from the renewal gross, which might differ from the original order.
		//       and also the fees to be applied might differ is the amount changes.
		if ( $previous_order_id ) {
			$previousOrder = OrderQuery::instance()->getProviderOrder( $previous_order_id, 'pmpro' );
			// Copy meta from previous order
			$stamp_duty_fee_name  = $previousOrder->get_meta( 'stamp_duty_fee_name' );
			$stamp_duty_fee_value = $previousOrder->get_meta( 'stamp_duty_fee_value' );
			$stamp_duty_paid_by   = $previousOrder->get_meta( 'stamp_duty_paid_by' );
			$rivalsa_fee_name     = $previousOrder->get_meta( 'rivalsa_fee_name' );
			$rivalsa_fee_value    = $previousOrder->get_meta( 'rivalsa_fee_value' );

			if ( ! empty( $stamp_duty_fee_value ) ) {
				$order->update_meta( 'stamp_duty_fee_name', $stamp_duty_fee_name );
				$order->update_meta( 'stamp_duty_fee_value', $stamp_duty_fee_value );
				$order->update_meta( 'stamp_duty_paid_by', $stamp_duty_paid_by );
			}

			if ( ! empty( $rivalsa_fee_value ) ) {
				$order->update_meta( 'rivalsa_fee_name', $rivalsa_fee_name );
				$order->update_meta( 'rivalsa_fee_value', $rivalsa_fee_value );
			}
		}
	}

	public static function pmProSaveOrderNaturaRifNorm( $order, $country, $vatNumber, $customerInvoiceType ) {
		// EU customers need a VAT number to get a nature; a non-EU customer (private or company) is
		// identified by its country alone, since the extra_ue mapping does not depend on VIES.
		$needsVatNumber = in_array( $country, GeneralFields::getEuCountries(), true );
		if ( $country && ( $vatNumber || ! $needsVatNumber ) ) {

            $sanMarinoSupport    = sanMarinoSupport($customerInvoiceType, $country);

            // Country IT return no SM
            if ('SM' !== $sanMarinoSupport->shopCountry && 'IT' === $country) {
                return;
            }

			$vatNumber = str_replace( $country, '', (string) $vatNumber );

			// Only EU VAT numbers can be VIES validated, non-EU customers keep the plain extra_ue mapping.
			$vies = null;
			if ( shouldCheckViesForReverseCharge( $country, $customerInvoiceType, $vatNumber ) ) {
				$vies = InvoiceFields::viesCheck( $vatNumber, $country );
			}

			update_pmpro_membership_order_meta( $order->id, 'order_vies_check', (bool) $vies );

			// Mapping type used for retrieved nature or ref normative value
			$mappingType       = reverseChargeMappingType( $country, $customerInvoiceType, $vies );
			$nature            = TaxFields::getReverseChargeNature( $mappingType );
			$refNormative      = TaxFields::getReverseChargeRefNormative( $mappingType );
			$refNormativeValue = esc_html( $refNormative );

			if ( 'SM' === $sanMarinoSupport->shopCountry ) {
				$nature            = $sanMarinoSupport->nature;
				$refNormativeValue = $sanMarinoSupport->refNormative;
			}

			if ( '' !== $nature ) {
				// The filters receive the plugin's own checkout fields and the billing country, sanitized, not the whole request.
				$postedFields = array_intersect_key(
					\WcElectronInvoice\MembershipCheckout::posted( \WcElectronInvoice\MembershipCheckout::PMPRO, \WcElectronInvoice\MembershipCheckout::PMPRO_FIELDS ),
					array_flip( [ 'billing_country', 'bcountry', 'billing_vat_number', 'billing_invoice_type', 'billing_tax_code', 'billing_sdi_type', 'billing_choice_type', 'billing_company', 'level' ] )
				);
				$nature       = apply_filters( 'wc_el_inv-before_nature_rc_pmpro_save', $nature, $order->id, $postedFields );
				update_pmpro_membership_order_meta( $order->id, 'nature_rc', $nature );

				if ( '' !== $refNormativeValue ) {
					$refNormativeValue = apply_filters( 'wc_el_inv-before_ref_norm_rc_pmpro_save', $refNormativeValue, $order->id, $postedFields );
					update_pmpro_membership_order_meta( $order->id, 'ref_norm_rc', $refNormativeValue );
				}
			}
		}
	}

	public static function pmProAdjustRenewalTaxes( $order ) {
		global $wpdb;
		$debugTag = 'POP_PMPRO_RENEWAL_DEBUG';

		$enable_tax_calculation = get_option( 'pop_pmpro_enable_tax_calculation' );
		if ( ! $enable_tax_calculation ) {
			\WcElectronInvoice\Functions\log(
				sprintf( '%s pmProAdjustRenewalTaxes skipped (tax calc disabled) order_id=%d', $debugTag, (int) $order->id )
			);
			return $order;
		}

		//error_log( "2006112 into pmproAdjustRenewalTax" );

		// PMPro 3.2+ is needed, which introduced the pmpro business address setting.
		$business_country = wc_el_inv_pmproGetBusinessAddressCountry();
		//error_log( "2006112 business c=$business_country" );
		if ( empty( $business_country ) ) {
			\WcElectronInvoice\Functions\log(
				sprintf( '%s pmProAdjustRenewalTaxes skipped (missing business country) order_id=%d', $debugTag, (int) $order->id )
			);
			return $order;
		}

		$vat_number = get_pmpro_membership_order_meta( $order->id, 'billing_vat_number', true );
		//error_log( "2006112 vat no=$vat_number" );

		$customer_country = get_pmpro_membership_order_meta( $order->id, 'billing_country', true );
		if ( empty( $customer_country ) && ! empty( $order->billing_country ) ) {
			$customer_country = $order->billing_country;
		}
		if ( empty( $customer_country ) && isset( $order->billing->country ) ) {
			$customer_country = $order->billing->country;
		}
		if ( empty( $customer_country ) && ! empty( $order->user_id ) ) {
			$customer_country = get_user_meta( $order->user_id, 'pmpro_bcountry', true );
		}
		if ( empty( $customer_country ) && ! empty( $order->user_id ) ) {
			$customer_country = get_user_meta( $order->user_id, 'billing_country', true );
		}

		// calculate the tax rate
		$tax_rate = wc_el_inv_getTaxRateForCustomer( $business_country, $customer_country, $vat_number );
		//error_log( "2006112 tax rate=$tax_rate" );
		$vatMasked = '';
		if ( ! empty( $vat_number ) ) {
			$vatMasked = strlen( $vat_number ) > 4 ? str_repeat( '*', max( 0, strlen( $vat_number ) - 4 ) ) . substr( $vat_number, -4 ) : '****';
		}

		\WcElectronInvoice\Functions\log(
			sprintf(
				'%s pmProAdjustRenewalTaxes order_id=%d business_country=%s customer_country=%s vat=%s total_before=%s subtotal_before=%s tax_before=%s tax_rate=%s',
				$debugTag,
				(int) $order->id,
				(string) $business_country,
				(string) $customer_country,
				(string) $vatMasked,
				(string) ( $order->total ?? '' ),
				(string) ( $order->subtotal ?? '' ),
				(string) ( $order->tax ?? '' ),
				(string) $tax_rate
			)
		);

		$original_amount = $order->total / ( 1 + $tax_rate );
		$order->subtotal = round( $original_amount, 2 );

		$order->tax = $order->total - $order->subtotal;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- querying a third-party plugin's own custom table (not a WP core table with object-cache support); already fully parameterized via $wpdb->prepare()
		$updatedRows = $wpdb->update(
			$wpdb->pmpro_membership_orders,
			array( 'tax' => $order->tax, 'subtotal' => $order->subtotal ),
			array( 'id' => $order->id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		\WcElectronInvoice\Functions\log(
			sprintf(
				'%s pmProAdjustRenewalTaxes updated order_id=%d rows=%s db_error=%s subtotal_after=%s tax_after=%s',
				$debugTag,
				(int) $order->id,
				(string) $updatedRows,
				(string) ( $wpdb->last_error ?? '' ),
				(string) ( $order->subtotal ?? '' ),
				(string) ( $order->tax ?? '' )
			)
		);

		return $order;
	}
}
