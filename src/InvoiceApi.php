<?php

namespace WcElectronInvoice;

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\OrderQuery;
use function WcElectronInvoice\Functions\disableInvoiceOnOrderTotalZero;
use function WcElectronInvoice\Functions\getXmlFromOrder;
use function WcElectronInvoice\Functions\sendEmailToAdminForError;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * InvoiceApi
 */
class InvoiceApi
{

    /**
     * getUserIntegrationData
     *
     * @param $userID
     *
     * @return object
     */
    public static function getSdiPOPIntegrationData(): object
    {
        $integrationPluginActive = get_option('wc_el_inv-addon-sdi-via-pop', false);
        $sdiViaPOP               = get_option("wc_el_inv-active_sdipop_integration");
        $sdiViaPOPSignature      = get_option("wc_el_inv-business_apply_signature");
        $sdiViaPOPStorage        = get_option("wc_el_inv-business_apply_legal_storage");

        return (object)[
            'active_plugin_integration' => $integrationPluginActive,
            'active_integration'        => 'active' === $sdiViaPOP,
            'active_signature'          => 'active' === $sdiViaPOPSignature,
            'active_storage'            => 'active' === $sdiViaPOPStorage,
        ];
    }

    /**
     * scheduledOptions
     *
     * @return object
     */
    public static function scheduledOptions()
    {
        return (object)[
            'status' => get_option('wc_el_inv-automatic_sending_status'),
            'active' => get_option('wc_el_inv-enable_automatic_sending'),
            'time'   => get_option('wc_el_inv-automatic_sending_time'),
            'nonce'  => wp_create_nonce('wc_el_inv-scheduled_nonce'),
        ];
    }

    /**
     * Job timing
     *
     * @return int|mixed|null
     */
    public static function jobTiming($type = null)
    {
        $scheduledOptions = self::scheduledOptions();

        $devTime  = strtotime('now', time()) + MINUTE_IN_SECONDS * 5 + (int)wp_unique_id();
        $prodTime = strtotime('now', time()) + HOUR_IN_SECONDS * $scheduledOptions->time + (int)wp_unique_id();
        $prodTime = apply_filters('wc_el_inv-job_timing', $prodTime);

        if ('notify' === $type) {
            // Notifications default 2 hour
            $notifyTiming = apply_filters("wc_el_inv-job_notify_timing_default", 2);
            $devTime      = strtotime('now', time()) + MINUTE_IN_SECONDS * 5 + (int)wp_unique_id();
            $prodTime     = strtotime('now', time()) + (HOUR_IN_SECONDS * $notifyTiming) + (int)wp_unique_id();

            $prodTime = apply_filters('wc_el_inv-job_notify_timing', $prodTime);
        }

        return 'dev' === WC_EL_INV_ENV ? $devTime : $prodTime;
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
    public static function scheduled(string $hook, array $data, int $time): bool
    {
        $scheduled = wp_schedule_single_event(
            $time,
            $hook,
            $data
        );

        if ($scheduled) {
            // Log
            \WcElectronInvoice\Functions\log("Scheduled - {$hook} time: {$time}\nData:\n" . wp_json_encode($data) . "\n");

            return true;
        }

        return false;
    }

    /**
     * Change status trigger
     *
     * @param int    $orderID
     * @param string $from
     * @param string $to
     * @param string $provider The provider (default woocommerce)
     *
     * @return bool
     * @throws \Exception
     */
    public static function changeStatus(int $orderID, string $from, string $to, string $provider = 'woocommerce'): bool
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $level                    = \WcElectronInvoice\Wizard::popGetUserLevel();
        if (! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth') ||
            (! $getSdiPOPIntegrationData->active_plugin_integration ||
             ! $getSdiPOPIntegrationData->active_integration)

        ) {
            return false;
        }

        $scheduledOptions = self::scheduledOptions();

        if ('yes' !== $scheduledOptions->active) {
            return false;
        }

        // Get order
        $order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($orderID, $provider);
        // Check WC_Order instance
        $wcOrderClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');

        if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
            ! $order instanceof $wcOrderClass) {
            return false;
        }

        // Return if total is 0
        if (disableInvoiceOnOrderTotalZero($order)) {
            return false;
        }

        // Check if uuid exist
        $uuid = $order->get_meta('sdi_pop-invoice_uuid');
        if ($uuid) {
            // Log
            \WcElectronInvoice\Functions\log("UUID exist: {$uuid}" . "\n");

            return false;
        }

        // Check if the invoice was already sent
        $checkSent = $order->get_meta("_invoice_sent", true);
        if ('sent' === $checkSent) {
            // Log
            \WcElectronInvoice\Functions\log("Document is sent: {$checkSent}" . "\n");

            return false;
        }

        $valueOrderStatus = $scheduledOptions->status;
        // FROM completed or FROM equal TO or TO not completed return false
        if ($valueOrderStatus === $from || $from === $to || $valueOrderStatus !== $to) {
            $nextScheduled = wp_next_scheduled(
                'PoPToSDIJobsScheduledImport',
                [$order->get_id(), $provider]
            );
            // Clear scheduled
            if ($nextScheduled) {
                wp_clear_scheduled_hook('PoPToSDIJobsScheduledImport', [$order->get_id(), $provider]);
            }

            return false;
        }

        // Scheduled Import
        $time          = self::jobTiming();
        $nextScheduled = wp_next_scheduled(
            'PoPToSDIJobsScheduledImport',
            [$order->get_id(), $provider]
        );

        if (! $nextScheduled) {
            self::scheduled(
                'PoPToSDIJobsScheduledImport',
                [$order->get_id(), $provider],
                $time
            );
        }

        return true;
    }

    /**
     * Auto complete trigger
     *
     * @param int    $id
     * @param string $provider The provider (default woocommerce)
     *
     * @return bool
     * @throws \Exception
     */
    public static function autoCompleted(int $id, string $provider = 'woocommerce'): bool
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $level                    = \WcElectronInvoice\Wizard::popGetUserLevel();
        if (! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth') ||
            (! $getSdiPOPIntegrationData->active_plugin_integration ||
             ! $getSdiPOPIntegrationData->active_integration)

        ) {
            return false;
        }

        $scheduledOptions = self::scheduledOptions();

        if ('yes' !== $scheduledOptions->active) {
            return false;
        }

        $order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($id, $provider);
        // Check if order exist.
        $checkSent = $order->get_meta("_invoice_sent", true);
        // Check if uuid exist
        $uuid = $order->get_meta('sdi_pop-invoice_uuid');
        // Check WC_Order instance
        $wcOrderClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');

        if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
            ! $order instanceof $wcOrderClass) {
            return false;
        }

        // Return if total is 0
        if (disableInvoiceOnOrderTotalZero($order)) {
            return false;
        }

        // Document id exist
        if (isset($uuid) && '' !== $uuid) {
            // Log
            \WcElectronInvoice\Functions\log("UUID exist: {$uuid}" . "\n");

            return false;
        }

        // Sent
        if ('sent' === $checkSent) {
            // Log
            \WcElectronInvoice\Functions\log("Document is sent: {$checkSent}" . "\n");

            return false;
        }

        // Check status.
        $valueOrderStatus = $scheduledOptions->status;
        $orderStatus      = $order->get_status();
        if ($valueOrderStatus === $orderStatus) {
            // Scheduled Import
            $time          = self::jobTiming();
            $nextScheduled = wp_next_scheduled(
                'PoPToSDIJobsScheduledImport',
                [$order->get_id(), $provider]
            );
            if (! $nextScheduled) {
                self::scheduled(
                    'PoPToSDIJobsScheduledImport',
                    [$order->get_id(), $provider],
                    $time
                );
            }

            return true;
        }

        return false;
    }

    /**
     * actions
     *
     * @param $output
     * @param $id
     * @param $item
     *
     * @return string
     */
    public static function actions($output, $id, $item, $provider = 'woocommerce'): string
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $level                    = \WcElectronInvoice\Wizard::popGetUserLevel();

        if ($item && ! $provider) {
            $provider = isset($item['order_provider']) ? $item['order_provider'] : null;
            $provider = ! $provider && isset($item['provider']) ? $item['provider'] : $provider;
        }

        $uuid = \WcElectronInvoice\Functions\getPostMeta("sdi_pop-invoice_uuid", null, $id, true, 'order',
            $provider) ?: null;

        $notificationsData = \WcElectronInvoice\Functions\getPostMeta("sdi_pop-invoice_notifications", null, $id, true,
            'order',
            $provider) ?: null;

        $send          = __('Send invoice', WC_EL_INV_TEXTDOMAIN);
        $sent          = __('Sent', WC_EL_INV_TEXTDOMAIN);
        $notifications = __('Notifications', WC_EL_INV_TEXTDOMAIN);
        $preserve      = __('Preserve', WC_EL_INV_TEXTDOMAIN);

        $output .= '<div class="sdi_pop_actions">';
        if ($uuid) {
            // Created
            $output .= "<a disabled='disabled' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='disabled created button button-secondary' id='api_created_{$id}'>{$sent}</a>";
            // Notifications
            if ((! $getSdiPOPIntegrationData->active_plugin_integration ||
                 ! $getSdiPOPIntegrationData->active_integration) ||
                ! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth')
            ) {
                $output .= "<a disabled='disabled' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='disabled notifications button button-primary' id='api_notifications_{$id}'>{$notifications}</a>";
            } else {
                $output .= "<a href='javascript:;' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='api-action notifications button button-primary' id='api_notifications_{$id}'>{$notifications}</a>";
            }

            if (! empty($notificationsData)) {
                foreach ($notificationsData as $notification) {
                    $typeClass = preg_match("/<[^<]+>/",
                        $notification['type']) === 1 ? 'PRESERVE' : $notification['type'];
                    if ('PRESERVE' === $typeClass && 400 === (int)$notification['code']) {
                        if ((! $getSdiPOPIntegrationData->active_plugin_integration ||
                             ! $getSdiPOPIntegrationData->active_integration) ||
                            ! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth')
                        ) {
                            $output .= "<a disabled='disabled' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='disabled preserve button button-primary' id='api_preserve_{$id}'>{$preserve}</a>";
                        } else {
                            $output .= "<a href='javascript:;' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='api-action preserve button button-primary' id='api_preserve_{$id}'>{$preserve}</a>";
                        }
                        break;
                    }
                }
            }
        } else {
            // Create
            if ((! $getSdiPOPIntegrationData->active_plugin_integration ||
                 ! $getSdiPOPIntegrationData->active_integration) ||
                ! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth')
            ) {
                $output .= "<a disabled='disabled' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='disabled create button button-primary' id='api_create_{$id}'>{$send}</a>";
            } else {
                $output .= "<a href='javascript:;' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='api-action create button button-primary' id='api_create_{$id}'>{$send}</a>";
            }
        }
        $output .= '</div>';

        if ($uuid && ! empty($notificationsData)) {
            $output .= '<div class="sdi_pop_notifications">';
            $types  = [];
            foreach ($notificationsData as $notification) {
                $type = $notification['type'] ?: 'NAN';
                if (! in_array($type, $types)) {
                    if ('NAN' !== $type) {
                        $typeClass = preg_match("/<[^<]+>/",
                            $notification['type']) === 1 ? 'PRESERVE' : $notification['type'];
                        $output    .= "<p class='type-{$typeClass}'>{$notification['type']}: {$notification['message']}</p>";
                    } else {
                        $output .= "<p class='type-NAN'>{$notification['message']}</p>";
                    }
                }

                $types[] = $type;
            }
        }
        $output .= '</div>';

        return $output;
    }

    /**
     * createAndSendInvoice
     *
     * @return mixed|void
     * @throws \Exception
     */
    public static function createAndSendInvoice()
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $level                    = \WcElectronInvoice\Wizard::popGetUserLevel();
        $provider                 = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST,
            'provider') ?? '');
        $id                       = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST, 'id') ?? '');
        $action                   = \WcElectronInvoice\Functions\filterInput($_POST, 'action') ?? null;
        $method                   = \WcElectronInvoice\Functions\filterInput($_POST, 'method') ?? null;

        if (! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth') ||
            (! $getSdiPOPIntegrationData->active_plugin_integration ||
             ! $getSdiPOPIntegrationData->active_integration)
        ) {
            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Action not allowed.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        // I check the action parameter if it does not match I get an error
        if ('createAndSendInvoice' !== $action) {
            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Action not valid.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        $order = OrderQuery::instance()->getProviderOrder((int)$id, $provider);

        add_filter('wc_el_inv-params_filter_before_api_request', function ($params) {
            $params['integration'] = [
                'use'    => 'sdi-via-pop',
                'action' => 'create',
            ];

            return $params;
        });

        $data     = getXmlFromOrder($order);
        $response = json_decode($data);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_object($response)) {
            \WcElectronInvoice\Functions\log("check json response > Invalid response from the XML generator:" . "\n" . print_r($data,
                    true) . "\n");

            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('check json response > Invalid response from the XML generator.',
                        WC_EL_INV_TEXTDOMAIN),
                    'raw'     => $data,
                ]);
            }

            return;
        }

        if (
            ! property_exists($response, 'message') ||
            ! property_exists($response, 'data') ||
            ! property_exists($response, 'xml_string')
        ) {
            \WcElectronInvoice\Functions\log("check json property > Invalid response from the XML generator:" . "\n" . print_r($response,
                    true) . "\n");

            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Invalid response from the XML generator.',
                        WC_EL_INV_TEXTDOMAIN),
                    'check'   => 'json property',
                    'raw'     => $response,
                ]);
            }

            return;
        }

        if (! $response->success) {
            \WcElectronInvoice\Functions\log("check success > Invalid response from the XML generator" . "\n" . print_r($response,
                    true) . "\n");

            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Invalid response from the XML generator.',
                        WC_EL_INV_TEXTDOMAIN),
                    'check'   => 'success',
                    'raw'     => $response,
                ]);
            }

            return;
        }

        $order->update_meta('sdi_pop-invoice_uuid', $response->data->uuid);
        $order->update_meta('_invoice_sent', 'sent');

        if ('cronjob' !== $method) {
            wp_send_json_success([
                'message'  => $response->message,
                'provider' => $provider,
                'order_id' => $id,
                'uuid'     => property_exists($response->data, 'uuid') ? $response->data->uuid : null,
                'xml'      => $response->xml_string,
            ]);

            return;
        }

        // Notify
        if ($uuid = property_exists($response->data, 'uuid') ? $response->data->uuid : null) {
            $time          = self::jobTiming('notify');
            $nextScheduled = wp_next_scheduled(
                'PoPToSDIJobsScheduledNotify',
                [$order->get_id(), $uuid, $provider]
            );
            if (! $nextScheduled) {
                self::scheduled(
                    'PoPToSDIJobsScheduledNotify',
                    [$order->get_id(), $uuid, $provider],
                    $time
                );
            }
        }

        \WcElectronInvoice\Functions\log($response->message . "\n" . print_r([
                'provider' => $provider,
                'order_id' => $id,
                'uuid'     => property_exists($response->data, 'uuid') ? $response->data->uuid : null,
                'xml'      => $response->xml_string,
            ],
                true) . "\n");

        return $response;
    }

    /**
     * notificationsInvoice
     *
     * The method is called either via Ajax or via Cron by running a request to /document-notifications.
     * if from the request I get notifications with RC or MC code
     * the request for legal preservation /document-preserve is made.
     *
     * If I don't get notifications and the method has been executed by cron it
     * reprograms the request until it gets a notification
     *
     * @return array|void|\WP_Error
     * @throws \Exception
     */
    public static function notificationsInvoice()
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $level                    = \WcElectronInvoice\Wizard::popGetUserLevel();
        $licenseKey               = OptionPage::init()->getOptions('license_key') ?: null;
        $uuid                     = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST, 'uuid') ?? '');
        $provider                 = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST,
            'provider') ?? '');
        $id                       = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST, 'id') ?? '');
        $action                   = \WcElectronInvoice\Functions\filterInput($_POST, 'action') ?? null;
        $method                   = \WcElectronInvoice\Functions\filterInput($_POST, 'method') ?? null;

        if (! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth') ||
            (! $getSdiPOPIntegrationData->active_plugin_integration ||
             ! $getSdiPOPIntegrationData->active_integration)
        ) {
            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Action not allowed.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        // I check the action parameter if it does not match I get an error
        if ('notificationsInvoice' !== $action) {
            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Action not valid.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        $order = OrderQuery::instance()->getProviderOrder($id, $provider);

        if ('' === $uuid) {
            \WcElectronInvoice\Functions\log("check uuid > Missing uuid parameter" . "\n");

            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Missing uuid parameter', WC_EL_INV_TEXTDOMAIN),
                    'uuid'    => $uuid,
                ]);
            }

            return;
        }

        /**
         * Notifications request
         */
        $response = wp_remote_post(
            esc_url_raw(WC_EL_INV_API_URL . 'sdi-via-pop/document-notifications'),
            [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'body'    => json_encode([
                    'license_key' => "{$licenseKey}",
                    'integration' => [
                        'uuid' => "{$uuid}",
                    ],
                ]),
                'timeout' => 5,
            ]
        );

        $data = [];
        if (is_wp_error($response)) {
            $message = $response->get_error_message();
            $code    = $response->get_error_code();
            error_log('method notificationsInvoice error: ' . $message);
        } else {
            $code    = wp_remote_retrieve_response_code($response);
            $body    = wp_remote_retrieve_body($response);
            $data    = json_decode($body, true);
            $message = $data['message'];
        }

        // response from wp_send_json_error
        if (! $message && ! $data['success']) {
            $message = $data['data'] ?: null;
        }

        // Initialize
        $notifications     = [];
        $notificationsMeta = [];

        // Check response data
        if (is_array($data['data']) && ! empty($data['data'])) {
            if (! empty($data['data']['hydra:member'])) {

                // clear scheduled
                wp_clear_scheduled_hook('PoPToSDIJobsScheduledNotify', [$order->get_id(), $uuid, $provider]);

                $message = __('Notifications', WC_EL_INV_TEXTDOMAIN) . ":\n";
                $text    = "";
                $types   = [];

                // Set all messages to be saved as metadata
                foreach ((array)$data['data']['hydra:member'] as $notification) {
                    $type = $notification['type'] ?: 'NAN';

                    if (! in_array($type, $types)) {
                        if ('RC' === $type) {
                            $text    = __('The invoice was delivered by the Interchange System (SDI).',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("<small>- %s</small>", $text) . "\n";
                        } elseif ('MC' === $type) {
                            $text    = __('The invoice delivery by the Interchange System (SDI) has failed.',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("<small>- %s</small>", $text) . "\n";
                        } elseif ('NS' === $type) {
                            $text    = __('The invoice was rejected by the Interchange System (SDI) which returned a specific error code.',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("<small>- %s</small>", $text) . "\n";
                        } elseif ('AT' === $type) {
                            $text    = __('The invoice delivery by the Exchange System (SDI) was not successful. No further delivery attempts will be made.',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("<small>- %s</small>", $text) . "\n";
                        } elseif ('DT' === $type) {
                            $text    = __('The invoice was delivered by the Interchange System (SDI) but the customer did not send any response within 15 days of delivery.',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("<small>- %s</small>", $text) . "\n";
                        } elseif ('NE' === $type) {
                            if ('EC01' === $notification['message']['esito_committente']['esito']) {
                                $text    = __('The customer has accepted the invoice delivered by the Interchange System (SDI).',
                                    WC_EL_INV_TEXTDOMAIN);
                                $message .= sprintf("<small>- %s</small>", $text) . "\n";
                            } elseif ('EC02' === $notification['message']['esito_committente']['esito']) {
                                $text    = __('The customer refused the invoice delivered by the Interchange System (SDI).',
                                    WC_EL_INV_TEXTDOMAIN);
                                $message .= sprintf("<small>- %s</small>", $text) . "\n";
                            }
                        }

                        $notificationsMeta[$notification['uuid']] = [
                            'type'    => $notification['type'],
                            'message' => $text,
                        ];
                    }

                    $types[] = $type;
                }

                if (in_array('NS', $types)) {
                    $subject   = sprintf(esc_html__('POP - SDI Reject Notification – Order ID %s',
                        WC_EL_INV_TEXTDOMAIN), $order->get_id());
                    $emailBody = sprintf(esc_html__('Hi,
					The invoice for the order with ID %s has received a rejection notification from the SDI.
					We recommend that you access the management area to check the rejection details and, if necessary, proceed with the correction and resending of the document.',
                        WC_EL_INV_TEXTDOMAIN), $order->get_id());

                    sendEmailToAdminForError($subject, $emailBody);
                }

                /**
                 * Preserve document request
                 */
                $getSdiPOPIntegrationData = InvoiceApi::getSdiPOPIntegrationData();
                if ($getSdiPOPIntegrationData->active_storage) {
                    if (in_array('RC', $types) || in_array('MC', $types)) {
                        $preserve = wp_remote_post(
                            esc_url_raw(WC_EL_INV_API_URL . 'sdi-via-pop/document-preserve'),
                            [
                                'headers' => [
                                    'Content-Type' => 'application/json',
                                ],
                                'body'    => json_encode([
                                    'license_key' => "{$licenseKey}",
                                    'integration' => [
                                        'uuid' => "{$uuid}",
                                    ],
                                ]),
                                'timeout' => 15,
                            ]
                        );
                        if (is_wp_error($preserve)) {
                            $message = $preserve->get_error_message();
                            $code    = $preserve->get_error_code();
                            error_log('preserve request error: ' . $message);
                        } else {
                            $code            = wp_remote_retrieve_response_code($preserve);
                            $preserveBody    = wp_remote_retrieve_body($preserve);
                            $preserveData    = json_decode($preserveBody, true);
                            $preserveMessage = $preserveData['message'];

                            if (! empty($preserveData)) {
                                // Append message for toast
                                $message .= sprintf("<small>- %s</small>", $preserveMessage) . "\n";

                                if (200 !== $code) {
                                    $icon = '<span class="dashicons dashicons-warning"></span>';
                                } else {
                                    $icon = '<span class="dashicons dashicons-archive"></span>';
                                }

                                $notificationsMeta[$uuid] = [
                                    'type'    => $icon,
                                    'message' => $preserveMessage,
                                    'code'    => $code,
                                ];

                                $notifications[$uuid] = [
                                    'type'    => 'PRESERVE',
                                    'message' => $preserveMessage,
                                    'code'    => $code,
                                ];
                            } else {
                                $notificationsMeta[$uuid] = [
                                    'type'    => '<span class="dashicons dashicons-warning"></span>',
                                    'message' => null,
                                    'code'    => $code,
                                ];

                                $notifications[$uuid] = [
                                    'type'    => 'PRESERVE',
                                    'message' => null,
                                    'code'    => $code,
                                ];
                            }
                        }
                    }
                }

                // I set all messages to show in toast
                foreach ((array)$data['data']['hydra:member'] as $notification) {
                    $notifications[$notification['uuid']] = [
                        'type'    => $notification['type'],
                        'message' => $message,
                    ];
                }
            } else {
                $notificationsMeta['NAN'] = [
                    'type'    => null,
                    'message' => $data['message'],
                ];

                if ('cronjob' === $method) {
                    // If no notification is present, I reschedule the cron for the request
                    $time          = self::jobTiming('notify');
                    $nextScheduled = wp_next_scheduled(
                        'PoPToSDIJobsScheduledNotify',
                        [$order->get_id(), $uuid, $provider]
                    );
                    if (! $nextScheduled) {
                        self::scheduled(
                            'PoPToSDIJobsScheduledNotify',
                            [$order->get_id(), $uuid, $provider],
                            $time
                        );
                    }
                }
            }
        }

        if (! empty($notificationsMeta)) {
            $order->update_meta('sdi_pop-invoice_notifications', $notificationsMeta);
        }

        if ('cronjob' !== $method) {
            wp_send_json_success([
                'message'           => $message,
                'notificationsMeta' => $notificationsMeta,
                'notifications'     => $notifications,
                'data'              => $data,
                'uuid'              => $uuid,
                'code'              => $code,
            ]);

            return;
        }

        \WcElectronInvoice\Functions\log($message . "\n" . print_r([
                'message'           => $message,
                'notificationsMeta' => $notificationsMeta,
                'notifications'     => $notifications,
                'data'              => $data,
                'uuid'              => $uuid,
                'code'              => $code,
            ],
                true) . "\n");

        return $response;
    }

    /**
     * preserveInvoice
     *
     * @return array|void|\WP_Error|null
     * @throws \Exception
     */
    public static function preserveInvoice()
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $level                    = \WcElectronInvoice\Wizard::popGetUserLevel();
        $licenseKey               = OptionPage::init()->getOptions('license_key') ?: null;
        $uuid                     = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST, 'uuid') ?? '');
        $provider                 = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST,
            'provider') ?? '');
        $id                       = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST, 'id') ?? '');
        $action                   = \WcElectronInvoice\Functions\filterInput($_POST, 'action') ?? null;
        $method                   = \WcElectronInvoice\Functions\filterInput($_POST, 'method') ?? null;

        if (! \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth') ||
            (! $getSdiPOPIntegrationData->active_plugin_integration ||
             ! $getSdiPOPIntegrationData->active_integration)
        ) {
            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Action not allowed.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        // I check the action parameter if it does not match I get an error
        if ('preserveInvoice' !== $action) {
            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Action not valid.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        $order = OrderQuery::instance()->getProviderOrder($id, $provider);

        if ('' === $uuid) {
            \WcElectronInvoice\Functions\log("check uuid > Missing uuid parameter" . "\n");

            if ('cronjob' !== $method) {
                wp_send_json_error([
                    'message' => esc_html__('Missing uuid parameter', WC_EL_INV_TEXTDOMAIN),
                    'uuid'    => $uuid,
                ]);
            }

            return;
        }

        // Initialize
        $notifications     = [];
        $notificationsMeta = [];
        $preserve          = null;
        $message           = null;
        $code              = null;
        $preserveData      = null;

        /**
         * Preserve document request
         */
        if ($getSdiPOPIntegrationData->active_storage) {
            $notificationsData = \WcElectronInvoice\Functions\getPostMeta("sdi_pop-invoice_notifications", null, $id,
                true,
                'order',
                $provider) ?: null;

            if (! empty($notificationsData)) {
                foreach ($notificationsData as $notification) {
                    if ('RC' === $notification['type'] || 'MC' === $notification['type']) {
                        $preserve = wp_remote_post(
                            esc_url_raw(WC_EL_INV_API_URL . 'sdi-via-pop/document-preserve'),
                            [
                                'headers' => [
                                    'Content-Type' => 'application/json',
                                ],
                                'body'    => json_encode([
                                    'license_key' => "{$licenseKey}",
                                    'integration' => [
                                        'uuid' => "{$uuid}",
                                    ],
                                ]),
                                'timeout' => 15,
                            ]
                        );
                        if (is_wp_error($preserve)) {
                            $message = $preserve->get_error_message();
                            $code    = $preserve->get_error_code();
                            error_log('preserve request error: ' . $message);
                        } else {
                            $code         = wp_remote_retrieve_response_code($preserve);
                            $preserveBody = wp_remote_retrieve_body($preserve);
                            $preserveData = json_decode($preserveBody, true);
                            $message      = $preserveData['message'];

                            if (200 !== $code) {
                                $icon = '<span class="dashicons dashicons-warning"></span>';
                            } else {
                                $icon = '<span class="dashicons dashicons-archive"></span>';
                            }

                            if (! empty($preserveData)) {
                                $notificationsMeta[$uuid] = [
                                    'type'    => $icon,
                                    'message' => $message,
                                    'code'    => $code,
                                ];

                                $notifications[$uuid] = [
                                    'type'    => 'PRESERVE',
                                    'message' => $message,
                                    'code'    => $code,
                                ];
                            } else {
                                $notificationsMeta[$uuid] = [
                                    'type'    => $icon,
                                    'message' => null,
                                    'code'    => $code,
                                ];

                                $notifications[$uuid] = [
                                    'type'    => 'PRESERVE',
                                    'message' => null,
                                    'code'    => $code,
                                ];
                            }
                        }
                    }
                }
            }
        }

        // Update notifications meta data
        $notificationsStored = $order->get_meta('sdi_pop-invoice_notifications');
        if (! empty($notificationsMeta)) {
            $notificationsMeta = array_merge($notificationsStored, $notificationsMeta);
            $order->update_meta('sdi_pop-invoice_notifications', $notificationsMeta);
        }

        if ('cronjob' !== $method) {
            wp_send_json_success([
                'message'           => $message,
                'notificationsMeta' => $notificationsMeta,
                'notifications'     => $notifications,
                'data'              => $preserveData,
                'uuid'              => $uuid,
                'code'              => $code,
            ]);

            return;
        }

        \WcElectronInvoice\Functions\log($message . "\n" . print_r([
                'message'           => $message,
                'notificationsMeta' => $notificationsMeta,
                'notifications'     => $notifications,
                'data'              => $preserveData,
                'uuid'              => $uuid,
                'code'              => $code,
            ],
                true) . "\n");

        return $preserve;
    }
}