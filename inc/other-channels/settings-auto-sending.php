<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Automatic sending panel of the invoice channels this package does not target, for
// inc/settings/pageSettingsFields.php (included in the scope of the field callback: $wc_el_inv_shopCountry,
// $sanMarinoSupport, $activeInvoiceChannel). Returns the descriptions and whether the channel is ready, or null
// when the shop is not in the context of one of those channels.
$getSdiPOPIntegrationData  = \WcElectronInvoice\InvoiceApi::getSdiPOPIntegrationData();
$getKSeFPOPIntegrationData = \WcElectronInvoice\Functions\targetHidesChannel('ksef')
    ? (object)['active_plugin_integration' => false, 'ksef_integration' => false, 'live_integration' => false, 'sandbox_integration' => false]
    : \WcElectronInvoice\KsefApi::getKsefPOPIntegrationData();
$getZohoPOPIntegrationData = \WcElectronInvoice\OtherChannels::zohoData();

$statusDesc = $timeDesc = '';
$enabled    = true;
$matched    = true;

if (\WcElectronInvoice\Integrations::CHANNEL_ZOHO === $activeInvoiceChannel) {
    $statusDesc = esc_html__('Select the order status (e.g., completed, processing, etc.) that should trigger the automatic invoice sync with Zoho. When an order reaches the selected status, a cron job will be scheduled to automatically send the document through the Zoho sync route.',
        WC_EL_INV_TEXTDOMAIN);
    $timeDesc   = esc_html__('Specify how many hours should pass after the selected order status is set before automatically syncing the document with Zoho. The value defines the delay time, in hours, before the cron job is triggered.',
        WC_EL_INV_TEXTDOMAIN);
    $enabled = $enabled &&
              $getZohoPOPIntegrationData->active_plugin_integration &&
                               $getZohoPOPIntegrationData->zoho_integration;
} elseif ('IT' === $wc_el_inv_shopCountry || 'SM' === $sanMarinoSupport->shopCountry) {
    $statusDesc = esc_html__('Select the order status (e.g., completed, processing, etc.) that should trigger the automatic invoice submission to SDI. When an order reaches the selected status, a cron job will be scheduled to automatically send the invoice to the Italian Exchange System (SDI).',
        WC_EL_INV_TEXTDOMAIN);
    $timeDesc   = esc_html__('Specify how many hours should pass after the selected order status is set before automatically sending the invoice to SDI. The value defines the delay time, in hours, before the cron job for invoice submission is triggered.',
        WC_EL_INV_TEXTDOMAIN);
    $enabled = $enabled &&
              $getSdiPOPIntegrationData->active_plugin_integration;
} elseif (\WcElectronInvoice\Integrations::CHANNEL_KSEF === $activeInvoiceChannel) {
    $statusDesc = esc_html__('Select the order status (e.g., completed, processing, etc.) that should trigger the automatic invoice submission to KSeF. When an order reaches the selected status, a cron job will be scheduled to automatically send the invoice through the Polish KSeF system.',
        WC_EL_INV_TEXTDOMAIN);
    $timeDesc   = esc_html__('Specify how many hours should pass after the selected order status is set before automatically sending the invoice to KSeF. The value defines the delay time, in hours, before the cron job for invoice submission is triggered.',
        WC_EL_INV_TEXTDOMAIN);
    $enabled = $enabled &&
              $getKSeFPOPIntegrationData->active_plugin_integration &&
                               $getKSeFPOPIntegrationData->ksef_integration;
} else {
    $matched = false;
}

if (! $matched) {
    return null;
}

return ['status' => $statusDesc, 'time' => $timeDesc, 'enabled' => $enabled];
