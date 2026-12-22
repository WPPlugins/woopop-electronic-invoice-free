<?php
/**
 * Api route of the Germany document bundle (ZUGFeRD / Factur-X). Loaded by index.php after the environment file,
 * only when the package ships it.
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

const XML_ZUGFERD_API_ROUTE = WC_EL_INV_API_URL . 'create-zugferd';
