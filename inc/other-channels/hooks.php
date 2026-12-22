<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Hooks of the invoice channels this package does not target, for inc/wc/filters.php.
return [
    /**
     * Cron Jobs Import KSeF
     *
     * Not registered when the package does not ship KsefApi (see build/targets.json
     * exclude_paths).
     */
    ...(class_exists('\\WcElectronInvoice\\KsefApi') ? [
        array(
            'filter'        => array(
                'PoPToKSeFJobsScheduledImport',
            ),
            'callback'      => function ($orderID, $provider) {
                \WcElectronInvoice\Functions\runInternalRequest([
                    'id'       => $orderID,
                    'provider' => $provider,
                    'action'   => 'createAndSendKsefInvoice',
                    'method'   => 'cronjob',
                ], function ($request) {
                    \WcElectronInvoice\KsefApi::createAndSendKsefInvoice($request);
                });
            },
            'priority'      => 10,
            'accepted_args' => 2,
        ),
    ] : []),

    /**
     * Cron Jobs Import Zoho
     *
     * Not registered when the package does not ship ZohoApi (see build/targets.json exclude_paths).
     */
    ...(class_exists('\\WcElectronInvoice\\ZohoApi') ? [
        array(
            'filter'        => array(
                'PoPToZohoJobsScheduledImport',
            ),
            'callback'      => function ($orderID, $provider) {
                \WcElectronInvoice\Functions\runInternalRequest([
                    'id'       => $orderID,
                    'provider' => $provider,
                    'action'   => 'createAndSendZohoInvoice',
                    'method'   => 'cronjob',
                ], function ($request) {
                    \WcElectronInvoice\ZohoApi::createAndSendZohoInvoice($request);
                });
            },
            'priority'      => 10,
            'accepted_args' => 2,
        ),
    ] : []),

    /**
     * Cron Jobs Import XML (FatturaPA)
     */
    array(
        'filter'        => array(
            'PoPToSDIJobsScheduledImport',
        ),
        'callback'      => function ($orderID, $provider) {
            \WcElectronInvoice\Functions\runInternalRequest([
                'id'       => $orderID,
                'provider' => $provider,
                'action'   => 'createAndSendInvoice',
                'method'   => 'cronjob',
            ], function ($request) {
                \WcElectronInvoice\InvoiceApi::createAndSendInvoice($request);
            });
        },
        'priority'      => 10,
        'accepted_args' => 2,
    ),

    /**
     * Cron Jobs Notify
     */
    array(
        'filter'        => array(
            'PoPToSDIJobsScheduledNotify',
        ),
        'callback'      => function ($orderID, $uuid, $provider) {
            \WcElectronInvoice\Functions\runInternalRequest([
                'id'       => $orderID,
                'uuid'     => $uuid,
                'provider' => $provider,
                'action'   => 'notificationsInvoice',
                'method'   => 'cronjob',
            ], function ($request) {
                \WcElectronInvoice\InvoiceApi::notificationsInvoice($request);
            });
        },
        'priority'      => 10,
        'accepted_args' => 3,
    ),
];
