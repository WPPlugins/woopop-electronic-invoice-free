<?php
/**
 * Production config
 */

// Site Domain (wp-pop.com)
const WC_EL_INV_POP_DOMAIN = 'popapi.io';
const WC_EL_INV_API_DOMAIN = 'https://' . WC_EL_INV_POP_DOMAIN;
const WC_EL_INV_API_URL    = WC_EL_INV_API_DOMAIN . '/wp-json/api/v1/';

/* ------------------------------------------------------------------------------------ */
// Api api/v1 - Routes
const XML_FACTURAE_API_ROUTE = WC_EL_INV_API_URL . 'facturae-xml';
const XML_API_ROUTE          = WC_EL_INV_API_URL . 'create-xml';
const PDF_API_ROUTE          = WC_EL_INV_API_URL . 'create-pdf';

/* ------------------------------------------------------------------------------------ */
// Api for update-plugin / allowed-addon
const WC_EL_INV_POP_API_DOMAIN = 'https://' . WC_EL_INV_POP_DOMAIN;
const WC_EL_INV_POP_API_URL    = WC_EL_INV_POP_API_DOMAIN . '/wp-json/wp-pop/v1/';
// Api wp-pop/v1 Routes
const ALLOWED_ADDON_API_ROUTE  = WC_EL_INV_POP_API_URL . 'allowed-addon';

/* ------------------------------------------------------------------------------------ */
// Notifications
const WC_EL_INV_POP_NOTIFICATIONS_JSON = WC_EL_INV_API_DOMAIN . '/wp-content/notifications/v1/notifications.json';

/* ------------------------------------------------------------------------------------ */
// X-API-KEY
define('WC_EL_INV_X_API_KEY', str_replace('=', '0',
        base64_encode(md5(WC_EL_INV_NAME . '_' . WC_EL_INV_TEXTDOMAIN . '_' . WC_EL_INV_VERSION)))
);

