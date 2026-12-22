<?php
/**
 * ADDON - POP for Paid Member Subscriptions (CozmosLabs)
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';

$wc_el_inv_bootstrap = function () {
	// Prevent init plugin in other ajax action
	if ( ! is_admin() && defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		return;
	}

	if ( ! \WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive() ) {
		return;
	}

	// Settle now whether this request is a submission of a PMS form that carries this plugin's nonce: PMS logs a
	// new customer in while it processes the form, and a guest's nonce no longer matches after that (see
	// MembershipCheckout).
	\WcElectronInvoice\MembershipCheckout::posted( \WcElectronInvoice\MembershipCheckout::PMS );

	$filters = array();

	// What must hold on every checkout, normal POST or AJAX (PMS processes the form through AJAX only with some
	// gateways), so it cannot depend on the context files below.
	include_once \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath( '/inc/filtersAlways.php' );

	if ( ! is_admin() ) {
		include_once \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath( '/inc/filtersFront.php' );
	} else {
		include_once \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath( '/inc/filtersAdmin.php' );
	}

	if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		include_once \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath( '/inc/filters.php' );
	}

	$init = new WooPoPCozmosLabsPMS\Init( new WooPoPCozmosLabsPMS\Loader(), $filters );
	$init->init();
};

if (did_action('init')) {
	$wc_el_inv_bootstrap();
} else {
	add_action('init', $wc_el_inv_bootstrap, 9);
}
