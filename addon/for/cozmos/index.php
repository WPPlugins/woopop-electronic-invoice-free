<?php
/**
 * ADDON - POP for Paid Member Subscriptions (CozmosLabs)
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once plugin_dir_path( __FILE__ ) . 'vendor/autoload.php';

define('WPPMS_VERSION', '1.0.0');
// Plugin DIR
define('WPPMS_PLUGIN_DIR', basename(plugin_dir_path(__FILE__)));
define('WPPMS_URL', plugin_dir_url(__FILE__));
define('WPPMS_DIR', plugin_dir_path(__FILE__));
define('WPPMS_DOMAIN', 'pop-cozmoslabs-pms');

// Mode (dev or prod)
if ( ! defined( 'WPPMS' ) ) {
	define( 'WPPMS', 'prod' );
}


// Register the activation and deactivation hook.
register_activation_hook( __FILE__, array( 'WooPoPCozmosLabsPMS\\Activate', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WooPoPCozmosLabsPMS\\Deactivate', 'deactivate' ) );

add_action( 'init', function () {
	// Prevent init plugin in other ajax action
	if ( ! is_admin() && defined( 'DOING_AJAX' ) && DOING_AJAX ) {
		return;
	}

    // Load Localisation files.
    \WooPoPCozmosLabsPMS\Plugin::load_plugin_textdomain();

	$filters = array();

	if ( ! is_admin() ) {
		include_once \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath( '/inc/filtersFront.php' );
	} else {
		include_once \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath( '/inc/filtersAdmin.php' );
	}

    if(defined('DOING_AJAX') && DOING_AJAX) {
        include_once \WooPoPCozmosLabsPMS\Plugin::getPluginDirPath('/inc/filters.php');
    }

	$init = new WooPoPCozmosLabsPMS\Init( new WooPoPCozmosLabsPMS\Loader(), $filters );
	$init->init();

    /**
     * Register Paid_Member_Subscriptions provider
     */
    if(\WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive()) {
        $ordersProviderQuery = \WcElectronInvoice\Providers\OrderQuery::instance();
        $ordersProviderQuery->register_provider(new \WooPoPCozmosLabsPMS\Providers\OrdersProvider());
    }

}, 9 );

