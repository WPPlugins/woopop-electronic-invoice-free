<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Ajax hooks of the invoice channels this package does not target, for inc/filtersAdmin.php.
return [
    /**
     * Italian customers, lines without VAT: the choice is still to be made (#532).
     */
    array(
        'filter'   => 'admin_notices',
        'callback' => '\\WcElectronInvoice\\ItalianZeroRate::adminNotice',
        'priority' => 10,
    ),

    /**
     * KSeF POP createAndSendKsefInvoice / ksefStateInvoice
     *
     * Absent entirely on a channel-vertical build that doesn't ship KsefApi
     * (see build/targets.json exclude_paths) - registering an ajax hook for a
     * class that doesn't exist in the package would fatal for any logged-in
     * user who ever triggered it.
     */
    ...(\WcElectronInvoice\Functions\targetHidesChannel('ksef') ? [] : [
        array(
            'filter'   => 'wp_ajax_createAndSendKsefInvoice',
            'callback' => 'WcElectronInvoice\\KsefApi::createAndSendKsefInvoice',
            'priority' => 10,
        ),
        array(
            'filter'   => 'wp_ajax_ksefStateInvoice',
            'callback' => '\\WcElectronInvoice\\KsefApi::ksefStateInvoice',
            'priority' => 10,
        ),
    ]),

    /**
     * Zoho POP createAndSendZohoInvoice
     *
     * Not registered when the package does not ship ZohoApi (see build/targets.json exclude_paths).
     */
    ...(class_exists('\\WcElectronInvoice\\ZohoApi') ? [
        array(
            'filter'   => 'wp_ajax_createAndSendZohoInvoice',
            'callback' => 'WcElectronInvoice\\ZohoApi::createAndSendZohoInvoice',
            'priority' => 10,
        ),
    ] : []),

    /**
     * SDI POP createAndSendInvoice
     */
    array(
        'filter'   => 'wp_ajax_createAndSendInvoice',
        'callback' => 'WcElectronInvoice\\InvoiceApi::createAndSendInvoice',
        'priority' => 10,
    ),

    /**
     * SDI POP notificationsInvoice
     */
    array(
        'filter'   => 'wp_ajax_notificationsInvoice',
        'callback' => '\\WcElectronInvoice\\InvoiceApi::notificationsInvoice',
        'priority' => 10,
    ),

    /**
     * SDI POP preserveInvoice
     */
    array(
        'filter'   => 'wp_ajax_preserveInvoice',
        'callback' => '\\WcElectronInvoice\\InvoiceApi::preserveInvoice',
        'priority' => 10,
    ),
];
