<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

function wc_el_inv_pmproIsWpUserProfileScreen() {
	if ( ! is_admin() ) {
		return false;
	}

	global $pagenow;
	return in_array( (string) $pagenow, [ 'profile.php', 'user-edit.php' ], true );
}

function wc_el_inv_pmproAddCheckoutInvoiceFields() {
	global $pmpro_countries;
	
	$pop_pmproInvoiceFields = [];
	$is_wp_user_profile = wc_el_inv_pmproIsWpUserProfileScreen();
	$isPeppolContext = \WcElectronInvoice\Integrations::isPeppolContext();
	$isKsefContext = \WcElectronInvoice\Integrations::isKsefContext();
	$disable_tax_code = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions( 'invoice_disable_cf' );
	$global_section_url = '#pop-global-invoice-fields';
	$global_section_msg = sprintf(
		'%s <a href="%s">%s</a>',
		'<span class="dashicons dashicons-info-outline" aria-hidden="true"></span> ' . esc_html__( 'This provider section is read-only in this screen.', WC_EL_INV_TEXTDOMAIN ),
		esc_url( $global_section_url ),
		esc_html__( 'Go to POP Invoice Fields section', WC_EL_INV_TEXTDOMAIN )
	);

	$fields = apply_filters( 'wc_el_inv-billing_fields', [] );

    // @todo migliorare questo codice capendo il motivo per cui il filtro non torna i fields
    if ( empty( $fields ) ) {
        $fields = include_once \WcElectronInvoice\Plugin::getPluginDirPath( '/inc/billingFields.php' );
    }

	$pop_mandatory_fields = [];
	if ( pmpro_is_checkout() ) {
		// What the checkout form posted, only from a submission that carries the nonce printed with the fields.
		$posted                      = \WcElectronInvoice\MembershipCheckout::posted( \WcElectronInvoice\MembershipCheckout::PMPRO, \WcElectronInvoice\MembershipCheckout::PMPRO_FIELDS );
		$current_billing_invoice_type = $posted['billing_invoice_type'] ?? '';
		$current_billing_country      = $posted['bcountry'] ?? ( $posted['billing_country'] ?? '' );
		$current_billing_choice_type  = $posted['billing_choice_type'] ?? '';

		// The same rules as the WooCommerce checkout, in one place. PMPro enforces these flags on the
		// server too (pmpro_checkout_order_creation_checks), not only through the browser.
		$pop_mandatory_fields = \WcElectronInvoice\WooCommerce\Fields\FiscalFieldRules::pmproRequiredFields(
			$current_billing_country,
			in_array( $current_billing_country, \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getEuCountries(), true ),
			$current_billing_invoice_type,
			$current_billing_choice_type,
			'required' === \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions( 'invoice_required' ),
			(string) $disable_tax_code,
			(string) \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions( 'invoice_disable_pec_sdi' ),
			$isPeppolContext || $isKsefContext,
			( $isPeppolContext || $isKsefContext ) && \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::required( (string) $current_billing_country, 'private' )
		);
	}

	foreach ( $fields as $field_name => $field ) {
		if (($isPeppolContext || $isKsefContext) && 'billing_sdi_type' === $field_name) {
			continue;
		}

		// The tax code stays for a private customer (optional unless the filter makes it required).
		if ( 'billing_tax_code' === $field_name && \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::stripped( 'private' ) ) {
			continue;
		}

		if ( $field_name === 'billing_vat_number' ) {
			$required = false;
			if ( isset( $pop_mandatory_fields['billing_company'] ) ) {
				$required = $pop_mandatory_fields['billing_company'];
			}
			$pop_pmproInvoiceFields[] = new PMPro_Field (
				'billing_company',
				'text',
				array(
					'profile'        => true,
					'required'       => $is_wp_user_profile ? false : $required,
					'class'          => 'input',
					'label'          => __( 'Name of the company', WC_EL_INV_TEXTDOMAIN ),
					'memberslistcsv' => true,
					'attributes'     => $is_wp_user_profile ? [ 'disabled' => 'disabled' ] : [],
				)
			);
		}

		$field['hint']           = $field['description'];
		$field['profile']        = true;
		$field['memberslistcsv'] = true;
		$field['required']       = $is_wp_user_profile ? false : ( $pop_mandatory_fields[ $field_name ] ?? false );
		if ( $is_wp_user_profile ) {
			$field['attributes'] = [ 'disabled' => 'disabled' ];
		}

		$field['class'] = (array) $field['class'];
		$field['class'] = implode( ' ', array_filter( $field['class'] ) );

		if ( isset( $field['default'] ) ) {
			$field['default'] = apply_filters( "wc_el_inv-{$field_name}_default", $field['default'] );
		}

		// todo: during checkout, I sould change the required values to true depending on the billing_invoice_type (private, freelance, company).
		//  so javascript will only hide/show fields accordingly. and make validation.
		$pop_pmproInvoiceFields[] = new PMPro_Field(
			$field_name,
			$field['type'],
			$field
		);
	}

	// move billing_company field before billing_vat_number. use array_search and array_slice or similar.
	/*
	$pop_pmproInvoiceFields = array_merge(
		array_slice( $pop_pmproInvoiceFields, 0, array_search( 'billing_vat_number', array_keys( $pop_pmproInvoiceFields ) ), true ),
		array( 'billing_company' => $pop_pmproInvoiceFields['billing_company'] ),
		array_slice( $pop_pmproInvoiceFields, array_search( 'billing_vat_number', array_keys( $pop_pmproInvoiceFields ) ), null, true )
	);
	*/

	// admin only address fields
	if ( is_admin() ) {
		$pop_pmproInvoiceFields[] = new PMPro_Field( "pmpro_baddress1", "text", array(
			"label"    => __( 'Billing Address 1', WC_EL_INV_TEXTDOMAIN ),
			"size"     => 40,
			"profile"  => true,
			"required" => false,
		) );
		/*
		$pop_pmproInvoiceFields[] = new PMPro_Field( "pmpro_baddress2", "text", array(
			"label"    => __( 'Billing Address 2', WC_EL_INV_TEXTDOMAIN ),
			"size"     => 40,
			"profile"  => true,
			"required" => false
		) );
		*/
		$pop_pmproInvoiceFields[] = new PMPro_Field( "pmpro_bcity", "text", array(
			"label"    => __( 'Billing City', WC_EL_INV_TEXTDOMAIN ),
			"size"     => 40,
			"profile"  => true,
			"required" => false
		) );
		$pop_pmproInvoiceFields[] = new PMPro_Field( "pmpro_bstate", "text", array(
			"label"    => __( 'Billing State', WC_EL_INV_TEXTDOMAIN ),
			"size"     => 10,
			"profile"  => true,
			"required" => false
		) );
		$pop_pmproInvoiceFields[] = new PMPro_Field( "pmpro_bzipcode", "text", array(
			"label"    => __( 'Billing Postal Code', WC_EL_INV_TEXTDOMAIN ),
			"size"     => 10,
			"profile"  => true,
			"required" => false
		) );
		$pop_pmproInvoiceFields[] = new PMPro_Field( "pmpro_bcountry", "select", array(
			"label"    => __( 'Billing Country', WC_EL_INV_TEXTDOMAIN ),
			"profile"  => true,
			"required" => false,
			"options"  => array_merge( array( "" => "- choose one -" ), $pmpro_countries )
		) );
		$pop_pmproInvoiceFields[] = new PMPro_Field( "pmpro_bphone", "text", array(
			"label"    => __( 'Billing Phone', WC_EL_INV_TEXTDOMAIN ),
			"size"     => 40,
			"profile"  => true,
			"required" => false
		) );
	}
	
	// define the field group
	$field_group = pmpro_get_field_group_by_name( 'pop-invoice-fields' );

	//add the fields into a new checkout_boxes area of the checkout page
	foreach ( $pop_pmproInvoiceFields as $field ) {
		// add to the field group
		pmpro_add_user_field( 'pop-invoice-fields', $field );
	}

	$field_group->label       = __( 'Invoice Fields', WC_EL_INV_TEXTDOMAIN );
	$field_group->description = __( 'These fields are used to collect billing information needed for invoices.', WC_EL_INV_TEXTDOMAIN );
	if ( $is_wp_user_profile ) {
		$field_group->description .= ' ' . wp_kses_post( $global_section_msg );
	}
}

/**
 * Register fields for the admin member edit page.
 * On fields saving, the fields are loaded on admin_init, instead of a later hook.
 * So, we should hook the fields to the admin_init hook, before the pmpro_checkout_boxes_fields run.
 */
add_action( 'admin_init', 'wc_el_inv_pmproAddCheckoutInvoiceFields', 1 );

/**
 * Register fields for the checkout page, just after the pmpro_checkout_boxes_fields run (at priority = 10)
 * Doing this later, we can show our fields after the pmpro_checkout_boxes_fields fields.
 */
/**
 * Whether the level being purchased needs the POP invoice fields at checkout.
 *
 * Free (one time) and free-forever (recurring) levels have no payment, so no invoice fields.
 *
 * @param object $level The level at checkout, from pmpro_getLevelAtCheckout().
 *
 * @return bool
 */
function wc_el_inv_pmproCheckoutNeedsInvoiceFields( $level ) {
	return ! ( $level->initial_payment <= 0 && ( ! pmpro_isLevelRecurring( $level ) || $level->billing_amount <= 0 ) );
}

add_action( 'pmpro_checkout_boxes', function () {
	if ( ! wc_el_inv_pmproCheckoutNeedsInvoiceFields( pmpro_getLevelAtCheckout() ) ) {
		return;
	}

	// wp_enqueue_script( 'pop-pmpro-invoice-fields', WC_EL_INV_URL . 'assets/js/pmpro-invoiceFields.js', [ 'jquery' ], WC_EL_INV_VERSION, true );
	wc_el_inv_pmproAddCheckoutInvoiceFields();
}, 20 );

/**
 * Make PMPro enforce the required POP invoice fields on the server.
 *
 * PMPro checks the required user fields (pmpro_registration_checks_for_user_fields(), priority 10 on
 * pmpro_checkout_order_creation_checks) against the fields registered at that moment. The POP fields
 * are otherwise registered only when the form is shown (pmpro_checkout_boxes), which is after the
 * submission was already validated, so a direct request without the browser checks was accepted with
 * no invoice data. Registering them just before PMPro's own check makes it list the missing ones in
 * the checkout form, and only for the levels that show the fields.
 *
 * The fields are registered only for the check and taken out again right after it: PMPro shows every
 * registered group by itself in the checkout boxes, and POP shows its own group in its own spot
 * (wc_el_inv_pmproShowInvoiceFieldsAtCheckout), so leaving them registered would show them twice.
 *
 * Nothing is read or saved here: PMPro has already verified its own checkout nonce, and it is the
 * one that validates and stores the fields.
 */
add_filter( 'pmpro_checkout_order_creation_checks', function ( $okay ) {
	$level = pmpro_getLevelAtCheckout();
	if ( empty( $level->id ) || ! wc_el_inv_pmproCheckoutNeedsInvoiceFields( $level ) ) {
		return $okay;
	}

	wc_el_inv_pmproAddCheckoutInvoiceFields();

	return $okay;
}, 5 );

add_filter( 'pmpro_checkout_order_creation_checks', function ( $okay ) {
	global $pmpro_user_fields;
	unset( $pmpro_user_fields['pop-invoice-fields'] );

	return $okay;
}, 11 );

function wc_el_inv_pmproShowInvoiceFieldsAtCheckout() {
	// The nonce of this plugin that goes with the invoice fields: they are only read from a submission that carries it.
	\WcElectronInvoice\MembershipCheckout::nonceField( \WcElectronInvoice\MembershipCheckout::PMPRO );

	$field_group = pmpro_get_field_group_by_name( 'pop-invoice-fields' );
	$field_group->display( [
		'markup'               => 'card',
		'scope'                => 'checkout',
		'prefill_from_request' => true,
		'show_required'        => true,
	] );
}

add_action( 'pmpro_checkout_after_payment_information_fields', 'wc_el_inv_pmproShowInvoiceFieldsAtCheckout' );
