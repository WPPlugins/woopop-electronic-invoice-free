<?php
/**
 * Jobs.php
 *
 * @since      1.0.0
 * @package    WooPoPToFattureInCloud
 * @author     alfiopiccione <alfio.piccione@gmail.com>
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2025 POP
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 2
 * of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

namespace WooPoPToFattureInCloud;

use function WooPoPToFattureInCloud\Functions\createInvoice;
use function WooPoPToFattureInCloud\Functions\getActiveApi;
use function WooPoPToFattureInCloud\Functions\refreshOAuthToken;
use function WooPoPToFattureInCloud\Functions\sendInvoice;
use function WooPoPToFattureInCloud\Functions\verifyEInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Class Jobs
 *
 * @since  ${SINCE}
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
class Jobs
{
    /**
     * Api connected
     *
     * @var mixed
     */
    public static $connected;

    /**
     * Scheduled events option
     *
     * @var
     */
    private static $scheduledEventsOption;

    /**
     * Scheduled events time option
     *
     * @var
     */
    private static $scheduledEventsTimeOption;

    /**
     * Nonce
     *
     * @var false|string
     */
    private static $nonce;

    /**
     * Jobs constructor.
     */
    public function __construct()
    {
        self::$connected                 = getActiveApi();
        self::$scheduledEventsOption     = get_option('wfc_scheduled_events');
        self::$scheduledEventsTimeOption = get_option('wfc_scheduled_events_time') ?: 12;
        self::$nonce                     = wp_create_nonce('wfc_scripts-ajax_nonce');
    }

    /**
     * Job timing
     *
     * @return false|float|int
     */
    public static function jobTiming()
    {
        $devTime  = strtotime('now', time()) + MINUTE_IN_SECONDS + (int)wp_unique_id();
        $prodTime = strtotime('now', time()) + HOUR_IN_SECONDS * self::$scheduledEventsTimeOption + (int)wp_unique_id();

        $prodTime = apply_filters('wfc-job_timing', $prodTime);

        return 'dev' === WP_FATT_CLOUD ? $devTime : $prodTime;
    }

    /**
     * Scheduled
     *
     * @param string $hook       Action hook to execute when the event is run.
     * @param array  $data       Optional. Array containing arguments to pass to the
     *                           hook's callback function. Each value in the array is passed
     *                           to the callback as an individual parameter. The array keys
     *                           are ignored. Default: empty array.
     * @param int    $time       Unix timestamp (UTC) for when to next run the event.
     *
     * @return bool
     */
    public static function scheduled($hook, $data, $time)
    {
        $scheduled = wp_schedule_single_event(
            $time,
            $hook,
            is_array($data) ? $data : [$data]
        );

        if ($scheduled) {
            // Log
            \WooPoPToFattureInCloud\Functions\log("Scheduled - {$hook} time: {$time}\nData:\n" . wp_json_encode(
                    array($data)
                ) . "\n");

            return true;
        }

        return false;
    }

    /**
     * Change status trigger
     *
     * @param int    $orderID The order id
     * @param string $from    The from state
     * @param string $to      The to state
     *
     * @return bool
     */
    public static function changeStatus($orderID, $from, $to)
    {
        if ('on' !== self::$scheduledEventsOption) {
            return false;
        }

        // @todo allowed multi provider - testare che con provider null funzioni il metodo per recuperarlo dentro getOrder
        $provider = null; //'woocommerce';
        $order    = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($orderID, $provider);

        // Check if order exist.
        $checkSent = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $orderID, true, 'order',
            $provider);
        // Check if document exist
        $documentID = \WcElectronInvoice\Functions\getPostMeta('wfc-issued_document_id', null, $orderID, true, 'order',
            $provider);
        // Check WC_Order instance
        $wcOrderClass = \WooPoPToFattureInCloud\Functions\wcOrderClassName($order, '\WC_Order');

        if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
            ! $order instanceof $wcOrderClass) {
            return false;
        }

        // Return if total is 0
        if (floatval(0) === floatval($order->get_total())) {
            return false;
        }

        // Document id exist
        if (isset($documentID) && '' !== $documentID) {
            // Log
            \WooPoPToFattureInCloud\Functions\log("Document ID exist: {$documentID}" . "\n");

            return false;
        }

        // Sent
        if ('sent' === $checkSent) {
            // Log
            \WooPoPToFattureInCloud\Functions\log("Document is sent: {$checkSent}" . "\n");

            return false;
        }

        $valueOrderStatus = get_option('wfc_scheduled_order_status', 'completed');
        // FROM completed or FROM equal TO or TO not completed return false
        if ($valueOrderStatus === $from || $from === $to || $valueOrderStatus !== $to) {
            $nextScheduled = wp_next_scheduled(
                'WooPoPToFattureInCloudJobsScheduledImport',
                [$order->get_id()]
            );
            // Clear scheduled
            if ($nextScheduled) {
                wp_clear_scheduled_hook('WooPoPToFattureInCloudJobsScheduledImport', [$order->get_id()]);
            }

            return false;
        }

        // Scheduled Import
        $time          = self::jobTiming();
        $nextScheduled = wp_next_scheduled(
            'WooPoPToFattureInCloudJobsScheduledImport',
            [$order->get_id()]
        );
        if (! $nextScheduled) {
            self::scheduled(
                'WooPoPToFattureInCloudJobsScheduledImport',
                [$order->get_id()],
                $time
            );
        }

        return true;
    }

    /**
     * Auto complete trigger
     *
     * @param int $id The order id
     *
     * @return bool
     */
    public static function autoCompleted($id)
    {
        if ('on' !== self::$scheduledEventsOption) {
            return false;
        }

        // @todo allowed multi provider - testare che con provider null funzioni il metodo per recuperarlo dentro getOrder
        $provider = null; //'woocommerce';
        $order    = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($id, $provider);

        // Check if order exist.
        $checkSent = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $id, true, 'order', $provider);
        // Check if document exist
        $documentID = \WcElectronInvoice\Functions\getPostMeta('wfc-issued_document_id', null, $id, true, 'order',
            $provider);
        // Check WC_Order instance
        $wcOrderClass = \WooPoPToFattureInCloud\Functions\wcOrderClassName($order, '\WC_Order');

        if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
            ! $order instanceof $wcOrderClass) {
            return false;
        }

        // Return if total is 0
        if (floatval(0) === floatval($order->get_total())) {
            return false;
        }

        // Document id exist
        if (isset($documentID) && '' !== $documentID) {
            // Log
            \WooPoPToFattureInCloud\Functions\log("Document ID exist: {$documentID}" . "\n");

            return false;
        }

        // Sent
        if ('sent' === $checkSent) {
            // Log
            \WooPoPToFattureInCloud\Functions\log("Document is sent: {$checkSent}" . "\n");

            return false;
        }

        // Check status.
        $valueOrderStatus = get_option('wfc_scheduled_order_status', 'completed');
        $orderStatus      = $order->get_status();
        if ($valueOrderStatus === $orderStatus) {
            // Scheduled Import
            $time          = self::jobTiming();
            $nextScheduled = wp_next_scheduled(
                'WooPoPToFattureInCloudJobsScheduledImport',
                [$order->get_id()]
            );
            if (! $nextScheduled) {
                self::scheduled(
                    'WooPoPToFattureInCloudJobsScheduledImport',
                    [$order->get_id()],
                    $time
                );
            }

            return true;
        }

        return false;
    }

    /**
     * Create Invoice
     *
     * @param $ID
     *
     * @return void
     */
    public static function createInvoice($ID)
    {
        if (self::$connected && ! self::$connected->expireAccessToken || (int)self::$connected->expireAccessToken < time()) {
            $_POST = [
                'fcCreateInvoiceJobEvent' => true,
            ];
            refreshOAuthToken();

            // Log
            \WooPoPToFattureInCloud\Functions\log("OrderID: {$ID} - refreshOAuthToken: " . print_r(self::$connected,
                    true) . "\n");
        }

        // @todo allowed multi provider - testare che con provider null funzioni il metodo per recuperarlo dentro getOrder
        $provider = null; //'woocommerce';
        $order    = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($ID, $provider);

        // Return if document exist
        $documentID = \WcElectronInvoice\Functions\getPostMeta('wfc-issued_document_id', null, $order->get_id(), true,
            'order', $provider);
        if ($documentID) {
            return;
        }

        // Return if document is send
        $documentSend = \WcElectronInvoice\Functions\getPostMeta('wfc-issued_send_document', null, $order->get_id(),
            true, 'order', $provider);
        if ($documentSend) {
            return;
        }

        // Check scheduled running
        $nextScheduled = wp_get_scheduled_event(
            'WooPoPToFattureInCloudJobsScheduledImport',
            [$order->get_id()]
        );
        if (is_object($nextScheduled)) {
            if ($nextScheduled->timestamp &&
                1 === (int)did_action($nextScheduled->hook) &&
                doing_action($nextScheduled->hook) &&
                $nextScheduled->hook === current_action()
            ) {
                \WooPoPToFattureInCloud\Functions\log(
                    "OrderID {$ID} - Scheduled event:" . "\n" .
                    print_r($nextScheduled, true) . "\n" .
                    'METHOD: ' . __METHOD__
                );

                return;
            }
        }

        // Return if order not completed status
        $valueOrderStatus = get_option('wfc_scheduled_order_status', 'completed');
        $orderStatus      = $order->get_status();
        if ($valueOrderStatus !== $orderStatus) {
            // Log
            \WooPoPToFattureInCloud\Functions\log(
                "OrderID {$ID} Not completed status." . "\nWC_Order: " . print_r($order,
                    true) . "\n");

            return;
        }

        // Return if total is 0
        $disableInvoiceNumber = \WcElectronInvoice\Functions\disableInvoiceOnOrderTotalZero($order);
        if (true === apply_filters('wfc-create-invoice_send_invoice_zero',
                $disableInvoiceNumber,
                $order->get_total()
            )) {
            return;
        }

        $orderType  = $order->get_type();
        $orderID    = $order->get_id();
        $choiceType = $order->get_billing_choice_type() ?: 'invoice';

        try {
            // Set all post parameters to be passed to simulate the AJAX request
            if (! defined('DOING_AJAX')) {
                define('DOING_AJAX', true);
            }

            // Set $_POST data for request

            // Create Invoice or Receipt
            $_POST = [
                'ajaxAction'              => 'fcImportRequest',
                'fcCreateInvoiceJobEvent' => true,
                'nonce'                   => self::$nonce,
                'choiceType'              => $choiceType,
                'orderID'                 => $orderID,
                'provider'                => $provider,
                'orderType'               => $orderType,
            ];

            // Log
            $time = date('d-m-Y H:i:s', time());
            \WooPoPToFattureInCloud\Functions\log("[{$time}] Jobs createInvoice POST data " . print_r($_POST,
                    true) . "\n");

            /**
             * Filter create invoice by order data
             */
            $create = false;
            if (true === apply_filters('wfc-create-invoice_job_filter', true, $order)) {
                createInvoice();
                $create = true;
            }

            if (! $create) {
                // Log
                $time = date('d-m-Y H:i:s', time());
                \WooPoPToFattureInCloud\Functions\log("[{$time}] Jobs not createInvoice - used filter 'wfc-create-invoice_job_filter' " . print_r($_POST,
                        true) . "\n");

                return;
            }

            // Only invoice request
            if ('invoice' === $choiceType) {
                sleep(10);

                // Get invoice document id
                $docID     = \WcElectronInvoice\Functions\getPostMeta("wfc-issued_document_id", null, $orderID, true,
                    'order', $provider);
                $receiptID = \WcElectronInvoice\Functions\getPostMeta("wfc-receipt_document_id", null,
                    $orderID, true, 'order', $provider) ?: null;

                // Verify and Send only invoice
                if ($docID && ! $receiptID) {
                    // Verify
                    $_POST = [
                        'ajaxAction'              => 'fcVerifyRequest',
                        'fcCreateInvoiceJobEvent' => true,
                        'nonce'                   => self::$nonce,
                        'docID'                   => $docID,
                        'provider'                => $provider,
                        'id'                      => $orderID,
                    ];
                    verifyEInvoice();

                    sleep(10);

                    // Get valid document
                    $validDoc = \WcElectronInvoice\Functions\getPostMeta("wfc-issued_valid_document", null, $orderID,
                        true, 'order', $provider);

                    if ($validDoc) {
                        // Disabled sending option
                        $disabledSending = get_option('wfc_disabled_sending_sdi');

                        /**
                         * Filter hook for disabled send invoice to SDI
                         */
                        if ((true === apply_filters(
                                    'wfc-disabled_auto_send_invoice',
                                    false,
                                    $order->get_status(),
                                    $order)
                            ) ||
                            'on' === $disabledSending
                        ) {
                            return;
                        }

                        // Send
                        $_POST = [
                            'ajaxAction'              => 'fcSendInvoiceRequest',
                            'fcCreateInvoiceJobEvent' => true,
                            'nonce'                   => self::$nonce,
                            'docID'                   => $docID,
                            'provider'                => $provider,
                            'id'                      => $orderID,
                        ];
                        sendInvoice();
                    } else {
                        // not valid
                        $order->update_meta('wfc-issued_valid_document', false);
                        // Save
                        $order->save();
                    }
                }
            }
        } catch (\Exception $e) {
            if (401 === $e->getCode()) {
                $dataException = array(
                    'message'   => esc_html__('Unauthorized: the Token seems to be invalid, update it!',
                        WP_FATT_CLOUD_TEXTDOMAIN),
                    'e-message' => $e->getMessage(),
                    'code'      => $e->getCode(),
                );
            } else {
                $dataException = array(
                    'message' => 'dev' === WP_FATT_CLOUD ?
                        esc_html('Exception when calling createInvoice: ' . $e->getMessage() . ' Trace: ' . $e->getTraceAsString()) :
                        esc_html('Exception when calling createInvoice:'),
                    'code'    => $e->getCode(),
                );
            }

            wp_send_json($dataException);
            die();
        }
    }

    /**
     * Twice daily Upload Invoice
     *
     * @return void
     * @throws \Exception
     */
    public static function twiceDailyCreateInvoice()
    {
        $data = getActiveApi();
        if (! $data->active) {
            return;
        }

        $valueCronJobTwiceDaily = get_option('wfc_scheduled_twicedaily_events');
        if ('on' === $valueCronJobTwiceDaily) {

            if (! wp_next_scheduled('twiceDailyWooPoPToFattureInCloudJobsScheduledUpload')) {
                wp_schedule_event(time(),
                    'twicedaily',
                    'twiceDailyWooPoPToFattureInCloudJobsScheduledUpload'
                );
            }

            add_action("twiceDailyWooPoPToFattureInCloudJobsScheduledUpload", function () {
                $timeZone = new \WcElectronInvoice\Utils\TimeZone();
                $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
                $now      = new \DateTime('now');
                $now->setTimezone($timeZone);
                $daysAgo = $now->modify('-7 days');
                $out     = $daysAgo->getTimestamp();
                $args    = array(
                    'status'         => array('completed'),
                    'limit'          => -1,
                    'orderby'        => 'date',
                    'order'          => 'DESC',
                    // search meta _invoice_sent
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'meta_key'       => '_invoice_sent',
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                    'meta_value'     => 'sent',
                    'meta_compare'   => '!=',
                    // Completed last 7 days
                    'date_completed' => ">{$out}",
                    'return'         => 'ids',
                );

                $orders = \WcElectronInvoice\Providers\OrderQuery::instance()->getProvidersOrders($args);

                // Log
                $counts = count($orders);
                \WooPoPToFattureInCloud\Functions\log(
                    "Jobs twiceDailyFattureInCloudJobsScheduledUpload orders: {$counts}\n args: " .
                    print_r($args, true) . "\n"
                );

                try {
                    if (! empty($orders)) {
                        // @todo allowed multi provider - testare che con provider null funzioni il metodo per recuperarlo dentro getOrder
                        //       Mirco: non so chi abbia lasciato questa nota, ma assolutamente no. Provider NULL non lo passi.
                        //       Scopri chi è il provider e passi l'informazione corretta subito. NOn lo puoi certo dedurre da un ID.
                        //       Quindi, piuttosto, qua sopra: foreach registered providers => get orders last 7 days => loop orders
                        $provider = 'woocommerce';
                        foreach ($orders as $orderID) {
                            // it's useless but I'll check
                            $checkSent = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $orderID, true,
                                'order', $provider);
                            if ('sent' === $checkSent) {
                                continue;
                            }

                            // Continue if document exist
                            $documentID = \WcElectronInvoice\Functions\getPostMeta('wfc-issued_document_id', null,
                                $orderID, true, 'order', $provider);
                            if ($documentID) {
                                continue;
                            }

                            // Continue if document is send
                            $documentSend = \WcElectronInvoice\Functions\getPostMeta('wfc-issued_send_document', null,
                                $orderID, true, 'order', $provider);
                            if ($documentSend) {
                                continue;
                            }

                            self::createInvoice($orderID);
                        }
                    }
                } catch (\Exception $e) {
                    // Log
                    \WooPoPToFattureInCloud\Functions\log(
                        "Jobs twiceDailyFattureInCloudJobsScheduledUpload: {$e->getCode()} - {$e->getMessage()}" . "\n"
                    );
                }
            });
        } else {
            wp_clear_scheduled_hook('twiceDailyWooPoPToFattureInCloudJobsScheduledUpload');
        }
    }
}