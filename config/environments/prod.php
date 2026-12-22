<?php
/**
 * Production config
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Api version "api"
const POP_API_STABLE_VERSION = 'v2';
const WC_EL_INV_POP_DOMAIN   = 'popapi.io';
const WC_EL_INV_API_DOMAIN   = 'https://' . WC_EL_INV_POP_DOMAIN;
const WC_EL_INV_API_URL      = WC_EL_INV_API_DOMAIN . '/wp-json/api/' . POP_API_STABLE_VERSION . '/';
/* ------------------------------------------------------------------------------------ */
/* ------------------------------------------------------------------------------------ */

/* ------------------------------------------------------------------------------------ */
// Api api - Routes
const XML_UBL_API_ROUTE      = WC_EL_INV_API_URL . 'create-ubl';
const PDF_API_ROUTE          = WC_EL_INV_API_URL . 'create-pdf';
/* ------------------------------------------------------------------------------------ */
/* ------------------------------------------------------------------------------------ */

/* ------------------------------------------------------------------------------------ */
// Api version "wp-pop"
const POPAPI_IO_STABLE_VERSION = 'v1';
// Api for update-plugin / allowed-addon
const WC_EL_INV_POP_API_DOMAIN = 'https://' . WC_EL_INV_POP_DOMAIN;
const WC_EL_INV_POP_API_URL    = WC_EL_INV_POP_API_DOMAIN . '/wp-json/wp-pop/' . POPAPI_IO_STABLE_VERSION . '/';
// Api wp-pop/v1 Routes
const ALLOWED_ADDON_API_ROUTE   = WC_EL_INV_POP_API_URL . 'allowed-addon';
const WC_EL_INV_LIFECYCLE_URL   = WC_EL_INV_API_DOMAIN . '/wp-json/api/v2/lifecycle/uninstall';
const WC_EL_INV_LIFECYCLE_INSTALL_URL = WC_EL_INV_API_DOMAIN . '/wp-json/api/v2/lifecycle/install';
const WC_EL_INV_LIFECYCLE_STATE_URL = WC_EL_INV_API_DOMAIN . '/wp-json/api/v2/lifecycle/state';
// The real WP.org slug this build reports to lifecycle/install and lifecycle/state, so
// pop-api can tell which product is pinging it. Guarded (unlike its neighbors above):
// a channel-vertical build's config/target.php defines this first, with its own slug,
// before this file loads - see build-dist.sh's write_target_config().
if (! defined('WC_EL_INV_PLUGIN_SLUG')) {
    define('WC_EL_INV_PLUGIN_SLUG', 'woopop-electronic-invoice-free');
}
/* ------------------------------------------------------------------------------------ */
/* ------------------------------------------------------------------------------------ */

/* ------------------------------------------------------------------------------------ */
// Native in-plugin wizard (Fase 4): OTP + account-setup + credentials, same domain as
// WC_EL_INV_API_DOMAIN, separate versioned surface from the fiscal generation routes.
const WC_EL_INV_ONBOARDING_API_URL = WC_EL_INV_API_DOMAIN . '/wp-json/api/onboarding/v1/';
/* ------------------------------------------------------------------------------------ */
/* ------------------------------------------------------------------------------------ */

/* ------------------------------------------------------------------------------------ */
// Api version "notifications"
const POPAPI_NOTICE_STABLE_VERSION = 'v1';
// Notifications
const WC_EL_INV_POP_NOTIFICATIONS_JSON = WC_EL_INV_API_DOMAIN . '/wp-content/notifications/' . POPAPI_NOTICE_STABLE_VERSION . '/notifications.json';

/* ------------------------------------------------------------------------------------ */
/* ------------------------------------------------------------------------------------ */

/* ------------------------------------------------------------------------------------ */
// UBL countries allowed
const WC_EL_INV_UBL_COUNTRIES = [
    "AT", "BE", "BG", "CY", "CZ", "DE", "DK", "EE", "FI", "FR", "GR", "HR", "HU",
    "IE", "LT", "LU", "LV", "MT", "NL", "PT", "RO", "SE", "SI", "SK",
    "GB", "CH", "NO", "IS"
];

/* ------------------------------------------------------------------------------------ */
/* ------------------------------------------------------------------------------------ */
