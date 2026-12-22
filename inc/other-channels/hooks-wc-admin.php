<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Order status change hooks of the invoice channels this package does not target, for inc/wc/filtersAdmin.php.
return [
    /**
     * SDI via POP
     * Cron Jobs on order status change
     */
    array(
        'filter'        => 'woocommerce_order_status_changed',
        'callback'      => function ($orderID, $from, $to) {
            if (! \WcElectronInvoice\Integrations::isInvoiceChannelActive(\WcElectronInvoice\Integrations::CHANNEL_SDIPOP)) {
                return;
            }

            \WcElectronInvoice\InvoiceApi::changeStatus($orderID, $from, $to);
        },
        'priority'      => 10,
        'accepted_args' => 3,
    ),

    /**
     * Zoho via POP
     * Cron Jobs on order status change
     *
     * Not registered when the package does not ship ZohoApi (see build/targets.json exclude_paths).
     */
    ...(class_exists('\\WcElectronInvoice\\ZohoApi') ? [
        array(
            'filter'        => 'woocommerce_order_status_changed',
            'callback'      => function ($orderID, $from, $to) {
                if (! \WcElectronInvoice\Integrations::isInvoiceChannelActive(\WcElectronInvoice\Integrations::CHANNEL_ZOHO)) {
                    return;
                }

                \WcElectronInvoice\ZohoApi::changeStatus($orderID, $from, $to);
            },
            'priority'      => 10,
            'accepted_args' => 3,
        ),
    ] : []),
];
