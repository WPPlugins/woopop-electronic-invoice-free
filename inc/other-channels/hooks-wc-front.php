<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Order auto-completed hooks of the invoice channels this package does not target, for inc/wc/filtersFront.php.
return [
    /**
     * SDI via POP
     * Cron Jobs on order auto completed
     */
    array(
        'filter'        => array(
            'woocommerce_payment_complete',
            'woocommerce_payment_complete_order_status_completed',
            'woocommerce_payment_complete_order_status_processing',
            'woocommerce_order_status_completed',
            'woocommerce_order_status_processing',
        ),
        'callback'      => function ($orderID) {
            if (! \WcElectronInvoice\Integrations::isInvoiceChannelActive(\WcElectronInvoice\Integrations::CHANNEL_SDIPOP)) {
                return;
            }

            \WcElectronInvoice\InvoiceApi::autoCompleted($orderID);
        },
        'priority'      => 10,
        'accepted_args' => 1,
    ),

    /**
     * Zoho via POP
     * Cron Jobs on order auto completed
     *
     * Not registered when the package does not ship ZohoApi (see build/targets.json exclude_paths).
     */
    ...(class_exists('\\WcElectronInvoice\\ZohoApi') ? [
        array(
            'filter'        => array(
                'woocommerce_payment_complete',
                'woocommerce_payment_complete_order_status_completed',
                'woocommerce_payment_complete_order_status_processing',
                'woocommerce_order_status_completed',
                'woocommerce_order_status_processing',
            ),
            'callback'      => function ($orderID) {
                if (! \WcElectronInvoice\Integrations::isInvoiceChannelActive(\WcElectronInvoice\Integrations::CHANNEL_ZOHO)) {
                    return;
                }

                \WcElectronInvoice\ZohoApi::autoCompleted($orderID);
            },
            'priority'      => 10,
            'accepted_args' => 1,
        ),
    ] : []),
];
