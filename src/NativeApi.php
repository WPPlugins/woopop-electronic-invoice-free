<?php

namespace WcElectronInvoice;

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\Utils\TimeZone;
use function WcElectronInvoice\Functions\disableInvoiceOnOrderTotalZero;
use function WcElectronInvoice\Functions\getXmlFromOrder;
use function WcElectronInvoice\Functions\sendEmailToAdminForError;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * NativeApi: what every native "via POP" channel client shares (PEPPOL, KSeF, Zoho and the SdI one): the
 * document context of an action, the scheduling of the WP-Cron jobs, and the provider-timeout confirmation
 * flow. The per-channel clients extend it.
 */
class NativeApi
{
    /**
     * Normalize mixed document type inputs to provider order types.
     *
     * @param string $documentType
     *
     * @return string
     */
    protected static function normalizeProviderDocumentType(string $documentType): string
    {
        $documentType = strtolower(trim($documentType));
        $documentType = str_replace('-', '_', sanitize_key($documentType));

        if ('credit_note' === $documentType || 'shop_order_refund' === $documentType) {
            return 'shop_order_refund';
        }

        return 'shop_order';
    }

    /**
     * Resolve the concrete provider document targeted by UI/admin actions.
     *
     * @param int|string  $id
     * @param string      $provider
     * @param array|null  $item
     * @param string|null $documentType
     * @param int|string  $parentId
     *
     * @return array<string,mixed>
     */
    protected static function resolveActionDocumentContext($id, string $provider = 'woocommerce', ?array $item = null, ?string $documentType = null, $parentId = 0): array
    {
        if ($item && ! $provider) {
            $provider = isset($item['order_provider']) ? (string)$item['order_provider'] : '';
            $provider = ! $provider && isset($item['provider']) ? (string)$item['provider'] : $provider;
        }

        $provider      = sanitize_key((string)$provider);
        $resolvedOrder = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder((int)$id, $provider);
        $requestedType = $documentType ?: (string)($item['document_type'] ?? $item['order_type'] ?? '');
        $requestedType = self::normalizeProviderDocumentType(
            $requestedType ?: (is_object($resolvedOrder) && method_exists($resolvedOrder, 'get_type') ? (string)$resolvedOrder->get_type() : 'shop_order')
        );

        $documentParentId = (int)$parentId;
        if ($item && isset($item['parent_id'])) {
            $documentParentId = (int)$item['parent_id'];
        } elseif (! $documentParentId && is_object($resolvedOrder) && method_exists($resolvedOrder, 'get_parent_id')) {
            $documentParentId = (int)$resolvedOrder->get_parent_id();
        }

        $document = \WcElectronInvoice\Functions\resolveProviderDocument((int)$id, $provider, $requestedType, $documentParentId);
        if (! $document) {
            $document = $resolvedOrder;
        }

        $orderType = $requestedType;
        if (is_object($document) && method_exists($document, 'get_type')) {
            $orderType = (string)$document->get_type();
        }

        return [
            'provider'      => $provider,
            'order'         => $resolvedOrder,
            'document'      => $document,
            'order_type'    => $orderType,
            'document_type' => \WcElectronInvoice\Functions\resolveDocumentTypeFromOrderType($orderType),
            'parent_id'     => $documentParentId,
        ];
    }

    /**
     * The document that holds the customer data (type, VAT number, tax code) of an action document.
     *
     * A refund never carries them, they live on the parent order (#246). The parent is resolved through
     * OrderQuery, like BuildXml does, because get_parent_order() may hand back a raw WC_Order without the
     * provider getters. Anything that is not a refund, or a refund whose parent cannot be resolved, is
     * returned as it is.
     *
     * @param mixed $document
     *
     * @return mixed
     */
    protected static function resolveCustomerDataDocument($document)
    {
        if (! is_object($document) || ! method_exists($document, 'get_type') || 'shop_order_refund' !== $document->get_type()) {
            return $document;
        }
        if (! method_exists($document, 'get_parent_id') || ! method_exists($document, 'get_provider')) {
            return $document;
        }

        $parentId = (int)$document->get_parent_id();
        $provider = (string)$document->get_provider();
        if ($parentId < 1 || '' === $provider) {
            return $document;
        }

        $parent = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($parentId, $provider);

        return is_object($parent) ? $parent : $document;
    }

    /**
     * Persist invoice sent flags through the provider abstraction.
     *
     * @param mixed $document
     * @param mixed $timestamp
     *
     * @return void
     */
    protected static function markDocumentAsSent($document, $timestamp = null): void
    {
        if (! is_object($document)) {
            return;
        }

        $timestamp = null === $timestamp ? time() : (int)$timestamp;
        if (method_exists($document, 'set_invoice_sent')) {
            $document->set_invoice_sent('sent');
        } elseif (method_exists($document, 'update_meta')) {
            $document->update_meta('_invoice_sent', 'sent');
        }

        if (method_exists($document, 'set_invoice_sent_timestamp')) {
            $document->set_invoice_sent_timestamp($timestamp);
        } elseif (method_exists($document, 'update_meta')) {
            $document->update_meta('_invoice_sent_timestamp', $timestamp);
        }
    }


    /**
     * scheduledOptions
     *
     * @return object
     */
    public static function scheduledOptions()
    {
        $automaticSendingActive = get_option('wc_el_inv-enable_automatic_sending');

        return (object)[
            'status' => get_option('wc_el_inv-automatic_sending_status'),
            'active' => $automaticSendingActive,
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

        $devTime  = time() + MINUTE_IN_SECONDS * 5 + wp_rand(1, 10);
        $prodTime = time() + HOUR_IN_SECONDS * (int)$scheduledOptions->time + wp_rand(1, 10);
        $prodTime = apply_filters('wc_el_inv-job_timing', $prodTime);

        if ('notify' === $type) {
            // Notifications default 2 hour
            $notifyTiming = apply_filters("wc_el_inv-job_notify_timing_default", 2);
            $devTime      = time() + MINUTE_IN_SECONDS * 5 + wp_rand(1, 10);
            $prodTime     = time() + (HOUR_IN_SECONDS * $notifyTiming) + wp_rand(1, 10);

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

        $timeZone = new TimeZone();
        $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
        $dateTime = new \DateTime('now');
        $dateTime->setTimezone($timeZone);
        $date = $dateTime->format('d/m/Y H:i');

        if ($scheduled) {
            // Log
            \WcElectronInvoice\Functions\log("Scheduled - {$hook} \nDate: {$date} \nTimeStamp: {$time}\nEvent Data: " . wp_json_encode(array($data)) . "\n");

            return true;
        }

        \WcElectronInvoice\Functions\log("Scheduled Error - {$hook} \nDate: {$date} \nTimeStamp: {$time}\nEvent Data: " . wp_json_encode(array($data)) . "\n");

        return false;
    }

    /**
     * Confirm native (SDI/PEPPOL) timeout-pending send by manual UUID input.
     *
     * @return void
     */
    public static function confirmNativeSendWithUuid()
    {
        if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)]);
            return;
        }
        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)]);
            return;
        }

        $provider = isset( $_POST['provider'] ) && is_scalar( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';
        $id       = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $channel  = isset( $_POST['channel'] ) && is_scalar( $_POST['channel'] ) ? sanitize_text_field( wp_unslash( $_POST['channel'] ) ) : '';
        $requestedType = isset( $_POST['document_type'] ) && is_scalar( $_POST['document_type'] ) ? sanitize_text_field( wp_unslash( $_POST['document_type'] ) ) : '';
        $uuid     = isset( $_POST['uuid'] ) && is_scalar( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '';
        $action   = isset( $_POST['action'] ) && is_scalar( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : null;

        if ('confirmNativeSendWithUuid' !== $action) {
            wp_send_json_error([
                'message' => esc_html__('Action not valid.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        if (! in_array($channel, ['sdi', 'peppol', 'ksef'], true)) {
            wp_send_json_error([
                'message' => esc_html__('Action not valid.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        if (! \WcElectronInvoice\Functions\canMarkInvoiceSentWithUuid($uuid)) {
            wp_send_json_error([
                'message' => esc_html__('UUID is required.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        $context = self::resolveActionDocumentContext((int)$id, $provider, null, $requestedType);
        $order   = $context['document'];
        if (! $order) {
            wp_send_json_error([
                'message' => esc_html__('Order not found.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        $pending        = \WcElectronInvoice\Functions\normalizeBooleanMeta(
            $order->get_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingMetaKey())
        );
        $pendingChannel = (string)$order->get_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingChannelMetaKey());
        if (! $pending || $pendingChannel !== $channel) {
            wp_send_json_error([
                'message' => esc_html__('Timeout verification is not pending for this channel.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        $documentType  = $context['document_type'];
        $channelPrefix = \WcElectronInvoice\Functions\resolveNativeChannelPrefix($channel);
        if ('' === $channelPrefix) {
            wp_send_json_error([
                'message' => esc_html__('Action not valid.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        $metaKey = \WcElectronInvoice\Functions\buildUuidMetaKey($channelPrefix, $documentType);
        $order->update_meta($metaKey, $uuid);
        self::markDocumentAsSent($order);
        self::clearNativeTimeoutPending($order);
        $order->save();

        wp_send_json_success([
            'message' => esc_html__('UUID saved and invoice marked as sent.', WC_EL_INV_TEXTDOMAIN),
            'uuid'    => $uuid,
            'channel' => $channel,
        ]);
    }

    /**
     * Cancel native timeout pending state and re-enable send action.
     *
     * @return void
     */
    public static function cancelNativeTimeoutPending()
    {
        if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)]);
            return;
        }
        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)]);
            return;
        }

        $provider = isset( $_POST['provider'] ) && is_scalar( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';
        $id       = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $channel  = isset( $_POST['channel'] ) && is_scalar( $_POST['channel'] ) ? sanitize_text_field( wp_unslash( $_POST['channel'] ) ) : '';
        $requestedType = isset( $_POST['document_type'] ) && is_scalar( $_POST['document_type'] ) ? sanitize_text_field( wp_unslash( $_POST['document_type'] ) ) : '';
        $action   = isset( $_POST['action'] ) && is_scalar( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : null;

        if ('cancelNativeTimeoutPending' !== $action) {
            wp_send_json_error([
                'message' => esc_html__('Action not valid.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        if (! in_array($channel, ['sdi', 'peppol', 'ksef', 'zoho'], true)) {
            wp_send_json_error([
                'message' => esc_html__('Action not valid.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        $context = self::resolveActionDocumentContext((int)$id, $provider, null, $requestedType);
        $order   = $context['document'];
        if (! $order) {
            wp_send_json_error([
                'message' => esc_html__('Order not found.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        $pending        = \WcElectronInvoice\Functions\normalizeBooleanMeta(
            $order->get_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingMetaKey())
        );
        $pendingChannel = (string)$order->get_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingChannelMetaKey());
        if (! $pending || $pendingChannel !== $channel) {
            wp_send_json_error([
                'message' => esc_html__('Timeout verification is not pending for this channel.', WC_EL_INV_TEXTDOMAIN),
            ]);

            return;
        }

        self::clearNativeTimeoutPending($order);
        $order->save();

        wp_send_json_success([
            'message' => esc_html__('Timeout status removed. Send action is enabled again.', WC_EL_INV_TEXTDOMAIN),
            'channel' => $channel,
        ]);
    }

    /**
     * Store timeout pending verification metadata on order.
     *
     * @param mixed  $order
     * @param string $channel
     * @param string $documentType
     *
     * @return void
     */
    public static function markNativeTimeoutPending($order, string $channel, string $documentType = 'invoice'): void
    {
        if (! is_object($order) || ! method_exists($order, 'update_meta')) {
            return;
        }

        $channel = strtolower(trim($channel));
        if (! in_array($channel, ['sdi', 'peppol', 'ksef', 'zoho'], true)) {
            return;
        }

        $order->update_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingMetaKey(), 'yes');
        $order->update_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingChannelMetaKey(), $channel);
        $order->update_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingDocumentTypeMetaKey(), $documentType);
        $order->update_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingTimestampMetaKey(), time());
        $order->save();
    }

    /**
     * Clear timeout pending verification metadata on order.
     *
     * @param mixed $order
     *
     * @return void
     */
    public static function clearNativeTimeoutPending($order): void
    {
        if (! is_object($order) || ! method_exists($order, 'delete_meta')) {
            return;
        }

        $order->delete_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingMetaKey());
        $order->delete_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingChannelMetaKey());
        $order->delete_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingDocumentTypeMetaKey());
        $order->delete_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingTimestampMetaKey());
        $order->save();
    }
}
