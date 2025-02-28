<?php

namespace WooPoPCozmosLabsPMS\Providers;

use WcElectronInvoice\Providers\OrdersProviderAbstract;
use function WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class OrdersProvider extends OrdersProviderAbstract {

	/**
	 * @inheritDoc
	 */
	public function getOrders( $args = array(), $onlyCount = false ) {

        // PMS order query extracts payments using only one status
        // so we need to query for each status separately
        // and merge the results
        $payments = array();

        if(isCozmoslabsPaidMemberSubscriptionsActive()) {
            if ( empty( $args ) ) {
                $args = array(
                    'status' => array( 'pending', 'refunded', 'completed' )
                );
            }

            $args = $this->mapArgs( $args );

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
	 * @param $orderId
	 */
	public function getOrder( $orderId ) {
        if(isCozmoslabsPaidMemberSubscriptionsActive()) {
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
		return __( 'CozmosLabs PMS', WPPMS_DOMAIN );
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

		// map the date_created to date
		// date as array of dates, search for dates between the two dates
		// date as string, search for dates equal to the date
		if ( isset( $args['date_created'] ) ) {

			$dates = explode( '...', $args['date_created'] );
			foreach ( $dates as $key => $date ) {
				$dates[ $key ] = date( 'Y-m-d H:i:s', $date );
			}

			if ( sizeof( $dates ) < 2 ) {
				$dates = $dates[0];
			}

			unset( $args['date_created'] );
			$args['date'] = $dates;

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
		$discount_code = isset( $_REQUEST['discount_code'] ) ? $_REQUEST['discount_code'] : '';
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
        $this->pms_payment_save_form($payment);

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

	}

	/**
	 * @param $payment
	 *
	 * @return void
	 */
    public function pms_payment_save_form($payment = null) {

        if(is_null($payment)) {
            return;
        }

        $fields_to_save = $this->admin_payment_billing_fields($payment->id);

        foreach ($fields_to_save as $key => $field) {
            $value = isset($_REQUEST[$key]) ? $_REQUEST[$key] : '';
            if(!empty($value)){
	            pms_update_payment_meta($payment->id, $key, $value);
            }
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
        if(empty($wcFields)) {
            $wcFields = include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/billingFields.php');
        }

		$wcFields = $this->mapWcFieldsToPMSFields( $wcFields );

        // Remove PMS default pms_vat_number field
        unset($tax_fields['pms_vat_number']);

        $tax_fields = array_merge($tax_fields, $wcFields);

		return $tax_fields;
	}

	/**
     * Add the extra fields to the admin payment form
	 * @param $payment
	 *
	 * @return void
	 */
	public function payment_edit_form_field( $payment = null ) {

		if ( ! pms_in_tax_eu_vat_enabled() ) {
			return;
		}

        $payment_id = !is_null($payment) ? $payment->id : 0;

        $customerType = null;
        foreach ( $this->admin_payment_billing_fields($payment_id) as $index => $field ) {
            $meta_value     = \pms_get_payment_meta($payment_id, $field['name'], true);
            if('pms_invoice_type' === $field['name']) {
                $customerType = $meta_value;
            }

            if('pms_choice_type' === $field['name'] && '' === $meta_value) {
                $field['value'] = '';
            } elseif('private' === $customerType && 'pms_vat_number' === $field['name']) {
                $field['value'] = '';
            } else {
                $field['value'] = ! empty($meta_value) ? $meta_value : $field['default'];
            }

            $this->printField( $field, $payment_id );
        }

	}

	/**
     * Get the billing fields for the admin payment form
	 * @param $payment_id
	 *
	 * @return array
	 */
    private function admin_payment_billing_fields($payment_id = 0) {

        $payment = pms_get_payment($payment_id);

        $customer_id = !$payment && isset($payment->user_id) && $payment->user_id > 0 ? $payment->user_id : 0;

	    // retrieve fields from POP and adding some payment fields like billing city, zip, etc
	    $wcFields= [
		    'pms_billing_first_name' => [
			    'label' => esc_attr__('First Name', WPPMS_DOMAIN),
			    'id' => 'pms_billing_first_name',
			    'type' => 'text',
			    'default' => get_user_meta($customer_id, 'pms_billing_first_name') ? get_user_meta($customer_id, 'pms_billing_first_name') : '',
		    ],
		    'pms_billing_last_name' => [
			    'label' => esc_attr__('Last Name', WPPMS_DOMAIN),
			    'type' => 'text',
			    'id' => 'pms_billing_last_name',
			    'default' => get_user_meta($customer_id, 'pms_billing_last_name') ? get_user_meta($customer_id, 'pms_billing_last_name') : '',
		    ],
		    'pms_billing_email' => [
			    'label' => esc_attr__('Email', WPPMS_DOMAIN),
			    'type' => 'email',
			    'id' => 'pms_billing_email',
			    'default' => get_user_meta($customer_id, 'pms_billing_email') ? get_user_meta($customer_id, 'pms_billing_email') : '',
		    ],
		    'pms_billing_company' => [
			    'label' => esc_attr__('Billing Company', WPPMS_DOMAIN),
			    'type' => 'text',
			    'id' => 'pms_billing_company',
			    'default' => get_user_meta($customer_id, 'pms_billing_company') ? get_user_meta($customer_id, 'pms_billing_company') : '',
		    ],
		    'pms_billing_address' => [
			    'label' => esc_attr__('Billing Address', WPPMS_DOMAIN),
			    'type' => 'text',
			    'id' => 'pms_billing_address',
			    'default' => pms_get_payment_meta('pms_billing_address') ? pms_get_payment_meta('pms_billing_address') : '',
		    ],
		    'pms_billing_city' => [
			    'label' => esc_attr__('Billing City', WPPMS_DOMAIN),
			    'type' => 'text',
			    'id' => 'pms_billing_city',
			    'default' => pms_get_payment_meta('pms_billing_city') ? pms_get_payment_meta('pms_billing_city') : '',
		    ],
		    'pms_billing_zip' => [
			    'label' => esc_attr__('Billing ZIP Code', WPPMS_DOMAIN),
			    'type' => 'text',
			    'id' => 'pms_billing_zip',
			    'default' => pms_get_payment_meta('pms_billing_zip') ? pms_get_payment_meta('pms_billing_zip') : '',
		    ],
		    'pms_billing_state' => [
			    'label' => esc_attr__('Billing State', WPPMS_DOMAIN),
			    'type' => 'text',
			    'id' => 'pms_billing_state',
			    'default' => pms_get_payment_meta('pms_billing_state') ? pms_get_payment_meta('pms_billing_state') : '',
		    ],
		    'pms_billing_country' => [
			    'label' => esc_attr__('Billing Country', WPPMS_DOMAIN),
			    'type' => 'select',
			    'id' => 'pms_billing_country',
                'options' => \pms_get_countries(),
			    'default' => '',
		    ]
	    ];

        if(is_admin()) {
            /** @var $wcFields array * */
            $wcFields = apply_filters( 'wc_el_inv-billing_fields', $wcFields );
        } else {
            $wcFields = include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/cozmoslabs-pms/billingFields.php');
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

		foreach ( $wcFields as $index => $field ) {

            // replace billing with pms only if is in the start of the string
			$index    = preg_replace( '/^billing/', 'pms', $index );
			$class    = preg_replace( '/_/', '-', $index );
			$required = isset( $field['required'] ) ? $field['required'] : 0;
			$default  = isset( $field['default'] ) ? $field['default'] : '';

            $tax_fields[ $index ] = array(
				'section'         => 'billing_details',
				'name'            => $index,
				'type'            => isset( $field['type'] ) ? $field['type'] : 'text',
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
	 * @param $field
	 * @param $payment_id
	 *
	 * @return void
	 */
    private function printField($field, $payment_id = 0)
    {

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        ob_start(); ?>

        <div class="pms-form-field-<?php echo esc_attr($field['wrapper_class']); ?> cozmoslabs-form-field-wrapper">
            <label class="cozmoslabs-form-field-label"
                   for="pms-vat-number"><?php echo esc_attr($field['label']); ?></label>
            <?php switch (esc_attr($field['type'])) {
                case 'text': ?>
                    <input type="text" name="<?php echo esc_attr($field['name']); ?>"
                           id="<?php echo esc_attr($field['name']); ?>"
                           class="cozmoslabs-form-field cozmoslabs-form-field-text"
                           value="<?php echo esc_attr($field['value']); ?>"/>
                    <?php break;
                case 'email': ?>
                    <input type="text" name="<?php echo esc_attr($field['name']); ?>"
                           id="<?php echo esc_attr($field['name']); ?>"
                           class="cozmoslabs-form-field cozmoslabs-form-field-text"
                           value="<?php echo esc_attr($field['value']); ?>"/>
                    <?php break;
                case 'select': ?>
                    <select name="<?php echo esc_attr($field['name']); ?>" id="<?php echo esc_attr($field['name']); ?>"
                            class="cozmoslabs-form-field cozmoslabs-form-field-select">
                        <?php foreach ($field['options'] as $key => $label): ?>
                            <option <?php selected($key, esc_attr($field['value'])) ?>
                                    value="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php break;
            } ?>
        </div>

        <?php
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo ob_get_clean();
    }
}
