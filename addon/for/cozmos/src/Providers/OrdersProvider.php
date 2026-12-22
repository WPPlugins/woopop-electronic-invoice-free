<?php

namespace WooPoPCozmosLabsPMS\Providers;

use WcElectronInvoice\Providers\OrdersProviderAbstract;
use function WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class OrdersProvider extends OrdersProviderAbstract {

	/**
	 * Lowest and highest date of the PMS payments date column, used for the open end of a one-sided date filter.
	 */
	const DATE_FILTER_OPEN_START = '1970-01-01 00:00:00';
	const DATE_FILTER_OPEN_END   = '9999-12-31 23:59:59';

	/**
	 * @inheritDoc
	 */
	public function getOrders( $args = array(), $onlyCount = false ) {

		$payments = array();

		if ( isCozmoslabsPaidMemberSubscriptionsActive() ) {

			if ( empty( $args ) ) {
				$args = array(
					'status' => OrdersProviderAbstract::ORDERS_DEFAULT_LIST_STATUSES
				);
			}

			$args = $this->mapArgs( $args );

			// PMS order query extracts payments using only one status
			// so we need to query for each status separately
			// and merge the results
			foreach ( $args['status'] as $status ) {

				$newArgs           = $args;
				$newArgs['status'] = $status;
				$taxProvider       = new TaxesProvider();
				foreach ( \pms_get_payments( $newArgs ) as $index => $payment ) {
					$payments[] = new Order( $payment, $this, $taxProvider );
				}
			}
		}

		return $payments;
	}

	/**
	 * @inheritDoc
	 */
	public function getOrderSummaries( $args = array() ) {
		$summaries = array();

		foreach ( $this->getOrders( $args ) as $order ) {
			if ( ! $order ) {
				continue;
			}

			$summaries[] = $this->buildOrderSummary( $order );
		}

		return $summaries;
	}

	/**
	 * @param $orderId
	 */
	public function getOrder( $orderId ) {
		if ( isCozmoslabsPaidMemberSubscriptionsActive() ) {
			return new Order( pms_get_payment( $orderId ), $this, new TaxesProvider() );
		}

		return null;
	}

	/**
	 * @inheritDoc
	 */
	public function name() {
		return 'cozmoslabspms';
	}

	/**
	 * @inheritDoc
	 *
	 */
	public function get_label() {
		return __( 'CozmosLabs PMS', WC_EL_INV_TEXTDOMAIN );
	}

	/**
	 * @param $args
	 *
	 * @return array|mixed
	 */
	public function mapArgs( $args ) {

		// map the status to the ones used by WooCommerce
		if ( isset( $args['status'] ) ) {
			foreach ( $args['status'] as $key => $value ) {
				if ( $value == 'processing' ) {
					$args['status'][ $key ] = 'pending';
				}
			}
		}

		// map the date_created, or the date_completed, to date
		// PMS has one date for a payment (the "date" column) and it is both the date the payment was created and the date
		// the list shows for a completed one, so both WooCommerce filters land on it (the completed state sends
		// date_completed, every other state date_created).
		// PMS reads "date" as an array of two dates (between them, both required) or as a string (equal to the date).
		// The filter reaches this point as ">ts", "<ts", "ts...ts", "YYYY-MM-DD" or a single timestamp: see parseDateFilter().
		foreach ( array( 'date_created', 'date_completed' ) as $dateKey ) {

			if ( ! array_key_exists( $dateKey, $args ) ) {
				continue;
			}

			$filter = $this->parseDateFilter( $args[ $dateKey ] );
			unset( $args[ $dateKey ] );

			if ( $filter ) {
				// gmdate(), not date(): identical output under WordPress (which always
				// forces the UTC default timezone), but not flagged by Plugin Check.
				if ( 'single' === $filter['type'] ) {
					$args['date'] = gmdate( 'Y-m-d H:i:s', $filter['from'] );
				} else {
					// An open end becomes the lowest / highest date of the column, as PMS needs both bounds.
					$args['date'] = array(
						null !== $filter['from'] ? gmdate( 'Y-m-d H:i:s', $filter['from'] ) : self::DATE_FILTER_OPEN_START,
						null !== $filter['to'] ? gmdate( 'Y-m-d H:i:s', $filter['to'] ) : self::DATE_FILTER_OPEN_END,
					);
				}
			}

		}

		return $args;
	}

	/**
	 * Save the tax rate and discount total in payment meta
	 * on payment insertx
	 *
	 * @param $payment_id
	 * @param $data
	 *
	 * @return void
	 */
	public function on_payment_insert( $payment_id, $data ) {

		if ( ! $payment_id ) {
			return;
		}

		// get the payment
		$payment = pms_get_payment( $payment_id );
		if ( ! $payment ) {
			return;
		}

		// get tax rates and save them in payment meta
		$taxSettings = TaxesProvider::get_tax_settings();
		if ( $taxSettings['enable_tax'] ) {

			$taxRate = isset( $taxSettings['default_tax_rate'] ) ? $taxSettings['default_tax_rate'] : 0;
			pms_update_payment_meta( $payment->id, 'pms_tax_rate', $taxRate );

		}


		// get the discount code and calculate the discount total based on type (percentage or fixed)
		// save it in payment meta
		// The code is the one PMS has validated and saved with the payment, not a value read back from the request.
		$discount_code = ! empty( $payment->discount_code ) ? sanitize_text_field( (string) $payment->discount_code ) : '';
		if ( ! empty( $discount_code ) ) {
			$discount_code = pms_in_get_discount_by_code( $discount_code );
			if ( ! $discount_code ) {
				return;
			}

			$discount_type   = $discount_code->type;
			$discount_amount = $discount_code->amount;
			$discount_total  = $discount_type === 'percentage' ? $payment->total * $discount_amount / 100 : $discount_amount;
			pms_update_payment_meta( $payment->id, 'pms_discount_total', $discount_total );
		}

		// save the billing fields
		$this->pms_payment_save_form( $payment );

		$this->maybeCreateXmlOnCompletedPayment( $payment->id );

	}

	/**
	 * Save the tax rate and discount total in payment meta
	 * on payment update
	 *
	 * @param $payment
	 * @param $order
	 *
	 * @return mixed
	 */
	public function on_payment_admin_edit( $id, $data, $old_data ) {

		if ( ! $id ) {
			return;
		}

		$payment = pms_get_payment( $id );

		// get the discount code and
		// save the discount total in payment meta
		// calculate the discount total based on type (percentage or fixed)
		if ( ! empty( $payment->discount_code ) ) {
			$subscription    = pms_get_subscription_plan( $payment->subscription_id );
			$discount_code   = pms_in_get_discount_by_code( $payment->discount_code );
			$discount_type   = $discount_code->type;
			$discount_amount = $discount_code->amount;
			$discount_total  = $discount_type === 'percent' ? $subscription->price * $discount_amount / 100 : $discount_amount;
			pms_update_payment_meta( $payment->id, 'pms_discount_total', $discount_total );
		}

		// get tax rates and save them in payment meta
		$taxSettings = TaxesProvider::get_tax_settings();
		if ( $taxSettings['enable_tax'] ) {

			$taxRate = isset( $taxSettings['default_tax_rate'] ) ? $taxSettings['default_tax_rate'] : 0;
			pms_update_payment_meta( $payment->id, 'pms_tax_rate', $taxRate );

		}

		// The files already generated are rebuilt for every document not sent yet, whether or not
		// the payment data changed; the ones of a sent document stay, only "Annulla" lets them be
		// built again (#387).
		$orderProvider = $this->getOrder( $payment->id );
		if ( $orderProvider instanceof Order ) {
			\WcElectronInvoice\Functions\clearUnsentDocumentAttachmentCache( $orderProvider );
		}

		$previousStatus = isset( $old_data['status'] ) ? (string) $old_data['status'] : '';
		$this->maybeCreateXmlOnCompletedPayment( $payment->id, $previousStatus );

	}

	/**
	 * Payment columns (see PMS_Payment's own properties) that never change what an invoice or
	 * credit note document contains: status is the very change this must not react to (moving
	 * a payment to refunded must not invalidate the invoice already generated), the gateway/
	 * transaction/profile fields are not printed on any generated document, and logs/
	 * ip_address/member_subscription_id are pure bookkeeping.
	 */
	const NON_FISCAL_PAYMENT_COLUMNS = [
		'status',
		'payment_gateway',
		'transaction_id',
		'profile_id',
		'ip_address',
		'logs',
		'member_subscription_id',
	];

	/**
	 * Whether $data - the columns pms_payment_update's update() call actually changed - touches
	 * a payment column the generated documents are built from (the amount, feeding the single
	 * line item's price, or the plan/date). Answers true (treat as changed, the safe side) for
	 * any column this method does not know to be safe to ignore.
	 *
	 * @param array $data
	 *
	 * @return bool
	 */
	private function corePaymentDataChanged( array $data ): bool {
		return (bool) array_diff( array_keys( $data ), self::NON_FISCAL_PAYMENT_COLUMNS );
	}

	/**
	 * The billing/fiscal payment data a payment's invoice and credit note documents are built
	 * from, read through the same public Order provider accessors the document builders
	 * themselves call (get_billing_company(), get_vat_number(), and so on), not through raw
	 * payment meta. first/last name have no dedicated accessor on this provider (only the
	 * private get_billing_data() and the full get_data() expose them), so those two go through
	 * get_meta() - itself a public accessor - instead.
	 *
	 * The payment total/tax and the completed date are deliberately not part of this snapshot:
	 * they are core pms_payments columns already covered by corePaymentDataChanged() above,
	 * compared there against the genuinely-before state PMS itself passes to
	 * on_payment_admin_edit(). By the time this snapshot's "before" half runs (on
	 * pms_payment_edit_form_field, fired only while rendering the edit-payment page - always
	 * after process_data() already applied any core-column change earlier in the same request,
	 * on 'init') that value would already be the new one on both sides of the comparison.
	 *
	 * @param int $paymentId
	 *
	 * @return array<string, mixed>
	 */
	public function documentDataSnapshot( int $paymentId ): array {
		$order = $this->getOrder( $paymentId );
		if ( ! $order instanceof Order ) {
			return [];
		}

		return [
			'choice_type'          => (string) $order->get_billing_choice_type(),
			'invoice_type'         => (string) $order->get_invoice_type(),
			'sdi_type'             => (string) $order->get_sdi_type(),
			'vat_number'           => (string) $order->get_vat_number(),
			'tax_code'             => (string) $order->get_billing_tax_code(),
			'company'              => (string) $order->get_billing_company(),
			'first_name'           => (string) $order->get_meta( 'pms_billing_first_name' ),
			'last_name'            => (string) $order->get_meta( 'pms_billing_last_name' ),
			'address_1'            => (string) $order->get_billing_address_1(),
			'city'                 => (string) $order->get_billing_city(),
			'state'                => (string) $order->get_billing_state(),
			'postcode'             => (string) $order->get_billing_postcode(),
			'country'              => (string) $order->get_billing_country(),
			'order_number_invoice' => (string) $order->get_order_number_invoice(),
			'nature_rc'            => (string) $order->get_nature_rc(),
			'ref_norm_rc'          => (string) $order->get_ref_norm_rc(),
		];
	}

	/**
	 * Billing/fiscal document data of a payment, as it was before the admin edit-payment screen
	 * saved it, by payment id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $documentDataBaseline = [];

	/**
	 * Remember the billing/fiscal document data of a payment before the admin edit-payment
	 * screen saves it.
	 *
	 * Hooked on pms_payment_edit_form_field at a priority before pms_payment_save_form() (the
	 * callback that actually writes the posted billing fields to payment meta): only the first
	 * call per payment counts, it is the state the cached files were generated from.
	 *
	 * @param \PMS_Payment|null $payment
	 *
	 * @return void
	 */
	public function rememberBillingDocumentData( $payment = null ): void {
		$paymentId = ( $payment && isset( $payment->id ) ) ? (int) $payment->id : 0;
		if ( $paymentId < 1 || isset( self::$documentDataBaseline[ $paymentId ] ) ) {
			return;
		}

		self::$documentDataBaseline[ $paymentId ] = $this->documentDataSnapshot( $paymentId );
	}

	/**
	 * Whether the billing/fiscal document data of a payment is not what
	 * rememberBillingDocumentData() saw.
	 *
	 * Pops the remembered baseline (unset after reading), the same contract as this plugin's
	 * documentDataChanged()/pmproDocumentDataChanged() equivalents for WooCommerce and PMPro.
	 * Answers true when nothing was remembered: with no baseline to compare, the cached files
	 * are treated as stale, which is the safe side.
	 *
	 * @param int $paymentId
	 *
	 * @return bool
	 */
	public function billingDocumentDataChanged( int $paymentId ): bool {
		if ( ! isset( self::$documentDataBaseline[ $paymentId ] ) ) {
			return true;
		}

		$baseline = self::$documentDataBaseline[ $paymentId ];
		unset( self::$documentDataBaseline[ $paymentId ] );

		return $baseline !== $this->documentDataSnapshot( $paymentId );
	}

	/**
	 * Whether the request is the post of the billing fields form this addon prints on the edit-payment
	 * screen, with its own nonce (the same check pms_payment_save_form() makes before it saves them).
	 *
	 * pms_payment_edit_form_field also fires when the page is only displayed: that is not a save.
	 *
	 * @return bool
	 */
	private function paymentFormWasPosted(): bool {
		if ( ! isset( $_POST['wc_el_inv_pms_payment_save_form_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wc_el_inv_pms_payment_save_form_nonce'] ) ), 'wc_el_inv_pms_payment_save_form' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Clear the cached invoice/credit note files of the documents of a payment that were not sent
	 * yet, when the billing form of the edit-payment screen is saved (#387).
	 *
	 * Hooked on pms_payment_edit_form_field at a priority after pms_payment_save_form(), so the
	 * files are rebuilt from the billing fields just saved; the files of a sent document stay.
	 *
	 * @param \PMS_Payment|null $payment
	 *
	 * @return void
	 */
	public function clearUnsentCacheOnPaymentFormSave( $payment = null ): void {
		$paymentId = ( $payment && isset( $payment->id ) ) ? (int) $payment->id : 0;
		if ( $paymentId < 1 || ! $this->paymentFormWasPosted() ) {
			return;
		}

		$orderProvider = $this->getOrder( $paymentId );
		if ( $orderProvider instanceof Order ) {
			\WcElectronInvoice\Functions\clearUnsentDocumentAttachmentCache( $orderProvider );
		}
	}

	/**
	 * Trigger XML saving only when the payment is in completed state.
	 *
	 * @param int         $paymentId
	 * @param string|null $previousStatus
	 *
	 * @return void
	 */
	private function maybeCreateXmlOnCompletedPayment( $paymentId, $previousStatus = null ) {
		if ( ! $paymentId ) {
			return;
		}

		$order = $this->getOrder( $paymentId );
		if ( ! $order instanceof Order ) {
			return;
		}

		$currentStatus = (string) $order->get_status();
		if ( 'completed' !== $currentStatus ) {
			return;
		}

		if ( null !== $previousStatus && 'completed' === $this->normalizePaymentStatus( $previousStatus ) ) {
			return;
		}

		\WcElectronInvoice\Xml\CreateXml::createXMLOnProviderOrderCompleted( $paymentId, $this->name() );
	}

	/**
	 * Normalize raw Cozmos payment statuses to POP provider statuses.
	 *
	 * @param string $status
	 *
	 * @return string
	 */
	private function normalizePaymentStatus( $status ) {
		switch ( (string) $status ) {
			case 'completed':
				return 'completed';
			case 'pending':
				return 'processing';
			case 'failed':
				return 'failed';
			case 'cancelled':
				return 'cancelled';
			case 'refunded':
				return 'refunded';
			default:
				return 'unknown';
		}
	}

	/**
	 * @param $payment
	 *
	 * @return void
	 */
	public function pms_payment_save_form( $payment = null ) {

		if ( is_null( $payment ) ) {
			return;
		}

		// This callback runs on pms_payment_edit_form_field, which PMS fires
		// while rendering the edit-payment form - before any nonce field on
		// that same form is even printed, and regardless of whether the form
		// was actually submitted. Only act on a real POST of that form,
		// verified against our OWN nonce (printed by payment_edit_form_field()
		// above, hooked on the same action) rather than PMS's own
		// 'pms_payment_nonce' - relying on a third party's internal nonce
		// action/field name would silently stop these fields from saving if
		// PMS ever renamed either one; otherwise a plain page view - or a
		// crafted link carrying these field names as GET parameters - would
		// silently overwrite this payment's billing meta.
		if ( ! isset( $_POST['wc_el_inv_pms_payment_save_form_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wc_el_inv_pms_payment_save_form_nonce'] ) ), 'wc_el_inv_pms_payment_save_form' ) ) {
			return;
		}

		$fields_to_save = $this->admin_payment_billing_fields( $payment->id );

		foreach ( $fields_to_save as $key => $field ) {
			if ( ! array_key_exists( $key, $_POST ) ) {
				continue;
			}

			$value = map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' );
			pms_update_payment_meta( $payment->id, $key, $value );
		}

	}

	/**
	 * Add extra fields to the admin payment form
	 *
	 * @param $fields
	 *
	 * @return mixed
	 */
	public function tax_extra_fields( $tax_fields ) {

		// retrieve fields from WC billing fields
		/** @var $wcFields array * */
		$wcFields = apply_filters( 'wc_el_inv-billing_fields', array() );

		// @todo migliorare questo codice capendo il motivo per cui il filtro non torna i fields
		if ( empty( $wcFields ) ) {
			$wcFields = include_once \WcElectronInvoice\Plugin::getPluginDirPath( '/inc/billingFields.php' );
		}

		$wcFields = $this->mapWcFieldsToPMSFields( $wcFields );

		// Remove PMS default pms_vat_number field
		unset( $tax_fields['pms_vat_number'] );

		$tax_fields = array_merge( $tax_fields, $wcFields );

		return $tax_fields;
	}

	/**
	 * Add the extra fields to the admin payment form
	 *
	 * @param $payment
	 *
	 * @return void
	 */
	public function payment_edit_form_field( $payment = null ) {
		$payment_id = ! is_null( $payment ) ? $payment->id : 0;

		// Our own nonce, verified by pms_payment_save_form() below - deliberately
		// not PMS's own 'pms_payment_nonce' (see that method for why), so a
		// future rename on PMS's side can't silently stop these fields from
		// saving. Printed here because this callback and the save callback are
		// both hooked on the same pms_payment_edit_form_field action, so this
		// still ends up inside the same <form> PMS renders around it.
		wp_nonce_field( 'wc_el_inv_pms_payment_save_form', 'wc_el_inv_pms_payment_save_form_nonce' );

		if ( ! $this->isPmsTaxEuVatEnabled() ) {
			echo '<div class="notice notice-warning inline pms-notice"><p>' .
			     esc_html__(
				     'POP billing fields are unavailable on this payment because the Paid Member Subscriptions module "Tax & EU VAT" is not active. Enable that module to edit the fiscal billing fields from this screen.',
				     WC_EL_INV_TEXTDOMAIN
			     ) .
			     '</p></div>';
			$this->renderCachedDocumentFilesPanel( $payment_id );
			return;
		}

		$customerType = null;
		foreach ( $this->admin_payment_billing_fields( $payment_id ) as $index => $field ) {
			$meta_value = \pms_get_payment_meta( $payment_id, $field['name'], true );
			if ( 'pms_invoice_type' === $field['name'] ) {
				$customerType = $meta_value;
			}

			if ( 'pms_choice_type' === $field['name'] && '' === $meta_value ) {
				$field['value'] = '';
			} elseif ( 'private' === $customerType && 'pms_vat_number' === $field['name'] ) {
				$field['value'] = '';
			} else {
				$field['value'] = ! empty( $meta_value ) ? $meta_value : $field['default'];
			}

			$this->printField( $field, $payment_id );
		}

		$this->renderCachedDocumentFilesPanel( $payment_id );

	}

	/**
	 * PMS exposes this helper only when the related tax/VAT module is loaded.
	 * Fall back to the addon tax settings to avoid fatals on admin payment pages.
	 *
	 * @return bool
	 */
	private function isPmsTaxEuVatEnabled() {

		if ( function_exists( 'pms_in_tax_eu_vat_enabled' ) ) {
			return (bool) pms_in_tax_eu_vat_enabled();
		}

		return (bool) TaxesProvider::get_tax_settings( 'enable_tax', false );
	}

	/**
	 * Get the billing fields for the admin payment form
	 *
	 * @param $payment_id
	 *
	 * @return array
	 */
	private function admin_payment_billing_fields( $payment_id = 0 ) {

		$payment = pms_get_payment( $payment_id );

		$customer_id = $payment && isset( $payment->user_id ) && $payment->user_id > 0 ? $payment->user_id : 0;

		// retrieve fields from POP and adding some payment fields like billing city, zip, etc
		$wcFields = [
			'pms_billing_first_name' => [
				'label'   => esc_attr__( 'First Name', WC_EL_INV_TEXTDOMAIN ),
				'id'      => 'pms_billing_first_name',
				'type'    => 'text',
				'default' => (string) get_user_meta( $customer_id, 'pms_billing_first_name', true ),
			],
			'pms_billing_last_name'  => [
				'label'   => esc_attr__( 'Last Name', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'text',
				'id'      => 'pms_billing_last_name',
				'default' => (string) get_user_meta( $customer_id, 'pms_billing_last_name', true ),
			],
			'pms_billing_email'      => [
				'label'   => esc_attr__( 'Email', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'email',
				'id'      => 'pms_billing_email',
				'default' => (string) get_user_meta( $customer_id, 'pms_billing_email', true ),
			],
			'pms_billing_company'    => [
				'label'   => esc_attr__( 'Billing Company', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'text',
				'id'      => 'pms_billing_company',
				'default' => (string) get_user_meta( $customer_id, 'pms_billing_company', true ),
			],
			'pms_billing_address'    => [
				'label'   => esc_attr__( 'Billing Address', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'text',
				'id'      => 'pms_billing_address',
				'default' => (string) pms_get_payment_meta( $payment_id, 'pms_billing_address', true ),
			],
			'pms_billing_city'       => [
				'label'   => esc_attr__( 'Billing City', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'text',
				'id'      => 'pms_billing_city',
				'default' => (string) pms_get_payment_meta( $payment_id, 'pms_billing_city', true ),
			],
			'pms_billing_zip'        => [
				'label'   => esc_attr__( 'Billing ZIP Code', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'text',
				'id'      => 'pms_billing_zip',
				'default' => (string) pms_get_payment_meta( $payment_id, 'pms_billing_zip', true ),
			],
			'pms_billing_state'      => [
				'label'   => esc_attr__( 'Billing State', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'text',
				'id'      => 'pms_billing_state',
				'default' => (string) pms_get_payment_meta( $payment_id, 'pms_billing_state', true ),
			],
			'pms_billing_country'    => [
				'label'   => esc_attr__( 'Billing Country', WC_EL_INV_TEXTDOMAIN ),
				'type'    => 'select',
				'id'      => 'pms_billing_country',
				'options' => \pms_get_countries(),
				'default' => '',
			]
		];

		if ( is_admin() ) {
			/** @var $wcFields array * */
			$wcFields = apply_filters( 'wc_el_inv-billing_fields', $wcFields );
		} else {
  		$wcFields = include_once \WcElectronInvoice\Plugin::getPluginDirPath( '/addon/for/cozmos/inc/billingFields.php' );
		}

		return $this->mapWcFieldsToPMSFields( $wcFields );

	}

	/**
	 * Map the WC billing fields to PMS fields
	 * for the PMS registration form
	 *
	 * @param $wcFields
	 *
	 * @return array
	 */
	private function mapWcFieldsToPMSFields( $wcFields ) {

		$tax_fields = array();
		$isPeppolContext = \WcElectronInvoice\Integrations::isPeppolContext();
		$isKsefContext = \WcElectronInvoice\Integrations::isKsefContext();

		foreach ( $wcFields as $index => $field ) {

			// replace billing with pms only if is in the start of the string
			$index    = preg_replace( '/^billing/', 'pms', $index );
			$class    = preg_replace( '/_/', '-', $index );
			$required = isset( $field['required'] ) ? $field['required'] : 0;
			$default  = isset( $field['default'] ) ? $field['default'] : '';
			$type     = isset( $field['type'] ) ? $field['type'] : 'text';

			if ( 'hidden' === $type ) {
				continue;
			}

                if ( ( $isPeppolContext || $isKsefContext ) && 'pms_sdi_type' === $index ) {
                    continue;
                }

                // The tax code stays for a private customer (optional unless the filter makes it required).
                if ( 'pms_tax_code' === $index && \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::stripped( 'private' ) ) {
                    continue;
                }

			$tax_fields[ $index ] = array(
				'section'         => 'billing_details',
				'name'            => $index,
				'type'            => $type,
				'label'           => isset( $field['label'] ) ? $field['label'] : '',
				'description'     => isset( $field['description'] ) ? $field['description'] : '',
				'required'        => $required,
				'default'         => $default,
				'element_wrapper' => 'li',
				'wrapper_class'   => 'pms-' . $class,
			);

			// if select, add options
			if ( isset( $field['options'] ) ) {
				$tax_fields[ $index ]['options'] = $field['options'];
			}

		}

		return $tax_fields;
	}

	/**
	 * Render a read-only summary of cached generated files.
	 *
	 * @param int $payment_id
	 *
	 * @return void
	 */
	private function renderCachedDocumentFilesPanel( $payment_id = 0 ) {

		if ( $payment_id < 1 ) {
			return;
		}

		$order = $this->getOrder( $payment_id );
		if ( ! $order instanceof Order ) {
			return;
		}

		$entries = \WcElectronInvoice\Functions\getCachedDocumentAttachmentDisplayEntries( $order, true );
		?>
		<div class="cozmoslabs-form-subsection-wrapper" id="cozmoslabs-subsection-pop-generated-files">
			<h3 class="cozmoslabs-subsection-title"><?php esc_html_e( 'POP Generated Files Cache', WC_EL_INV_TEXTDOMAIN ); ?></h3>
			<p><?php esc_html_e( 'These cached files are cleared automatically when payment data changes and are rebuilt on the next document generation.', WC_EL_INV_TEXTDOMAIN ); ?></p>
			<?php if ( empty( $entries ) ) : ?>
				<div class="notice notice-info inline pms-notice"><p><?php esc_html_e( 'No cached generated files are currently stored for this payment.', WC_EL_INV_TEXTDOMAIN ); ?></p></div>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
					<tr>
						<th><?php esc_html_e( 'Document', WC_EL_INV_TEXTDOMAIN ); ?></th>
						<th><?php esc_html_e( 'Format', WC_EL_INV_TEXTDOMAIN ); ?></th>
						<th><?php esc_html_e( 'Relative Path', WC_EL_INV_TEXTDOMAIN ); ?></th>
						<th><?php esc_html_e( 'Status', WC_EL_INV_TEXTDOMAIN ); ?></th>
					</tr>
					</thead>
					<tbody>
					<?php foreach ( $entries as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( $entry['document_label'] ); ?></td>
							<td><?php echo esc_html( $entry['format_label'] ); ?></td>
							<td><code><?php echo esc_html( $entry['relative_path'] ); ?></code></td>
							<td><?php echo esc_html( $entry['exists'] ? __( 'Available on disk', WC_EL_INV_TEXTDOMAIN ) : __( 'Meta present but file missing', WC_EL_INV_TEXTDOMAIN ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * @param $field
	 * @param $payment_id
	 *
	 * @return void
	 */
	private function printField( $field, $payment_id = 0 ) {

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		ob_start(); ?>

      <div class="pms-form-field-<?php echo esc_attr( $field['wrapper_class'] ); ?> cozmoslabs-form-field-wrapper">
        <label class="cozmoslabs-form-field-label"
               for="pms-vat-number"><?php echo esc_attr( $field['label'] ); ?></label>
		  <?php switch ( esc_attr( $field['type'] ) ) {
			  case 'text': ?>
                <input type="text" name="<?php echo esc_attr( $field['name'] ); ?>"
                       id="<?php echo esc_attr( $field['name'] ); ?>"
                       class="cozmoslabs-form-field cozmoslabs-form-field-text"
                       value="<?php echo esc_attr( $field['value'] ); ?>"/>
				  <?php break;
			  case 'email': ?>
                <input type="text" name="<?php echo esc_attr( $field['name'] ); ?>"
                       id="<?php echo esc_attr( $field['name'] ); ?>"
                       class="cozmoslabs-form-field cozmoslabs-form-field-text"
                       value="<?php echo esc_attr( $field['value'] ); ?>"/>
				  <?php break;
			  case 'select': ?>
                <select name="<?php echo esc_attr( $field['name'] ); ?>" id="<?php echo esc_attr( $field['name'] ); ?>"
                        class="cozmoslabs-form-field cozmoslabs-form-field-select">
					<?php foreach ( $field['options'] as $key => $label ): ?>
                      <option <?php selected( $key, esc_attr( $field['value'] ) ) ?>
                          value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
                </select>
				  <?php break;
		  } ?>
      </div>

		<?php
		echo wp_kses(
			ob_get_clean(),
			array(
				'div'    => array( 'class' => true ),
				'label'  => array( 'class' => true, 'for' => true ),
				'input'  => array( 'type' => true, 'name' => true, 'id' => true, 'class' => true, 'value' => true ),
				'select' => array( 'name' => true, 'id' => true, 'class' => true ),
				'option' => array( 'value' => true, 'selected' => true ),
			)
		);
	}
}
