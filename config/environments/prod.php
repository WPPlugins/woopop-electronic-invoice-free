<?php
/**
 * Production config
 */

// Api version "api"
const POP_API_STABLE_VERSION = 'v2';
const WC_EL_INV_POP_DOMAIN = 'popapi.io';
const WC_EL_INV_API_DOMAIN = 'https://' . WC_EL_INV_POP_DOMAIN;
const WC_EL_INV_API_URL    = WC_EL_INV_API_DOMAIN . '/wp-json/api/' . POP_API_STABLE_VERSION . '/';
/* ------------------------------------------------------------------------------------ */
/* ------------------------------------------------------------------------------------ */


/* ------------------------------------------------------------------------------------ */
// Api api/v1 - Routes
const XML_FACTURAE_API_ROUTE = WC_EL_INV_API_URL . 'facturae-xml';
const XML_API_ROUTE          = WC_EL_INV_API_URL . 'create-xml';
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
const ALLOWED_ADDON_API_ROUTE  = WC_EL_INV_POP_API_URL . 'allowed-addon';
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
// X-API-KEY
define('WC_EL_INV_X_API_KEY', str_replace('=', '0',
        base64_encode(md5(WC_EL_INV_NAME . '_' . WC_EL_INV_TEXTDOMAIN . '_' . WC_EL_INV_VERSION)))
);
/* ------------------------------------------------------------------------------------ */