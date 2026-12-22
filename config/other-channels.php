<?php
/**
 * Api routes of the invoice channels a channel-vertical package does not target (SdI, FacturAE, KSeF) and the
 * send-credit charge of the Fatture in Cloud, Aruba and SdI via PEC add-ons. Loaded by index.php after the
 * environment file, only when the package ships it.
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

const XML_FACTURAE_API_ROUTE = WC_EL_INV_API_URL . 'facturae-xml';
const XML_API_ROUTE          = WC_EL_INV_API_URL . 'create-xml';
const XML_KSEF_API_ROUTE     = WC_EL_INV_API_URL . 'create-ksef-xml';
// Send-credit charge for SDK-direct addons (FIC/Aruba/SdI-PEC): called only after their
// own direct send to the provider succeeds, see docs/fic-aruba-pec-send-credit-plan.md.
const QUOTA_CHARGE_SEND_API_ROUTE = WC_EL_INV_API_URL . 'quota/charge-send';
