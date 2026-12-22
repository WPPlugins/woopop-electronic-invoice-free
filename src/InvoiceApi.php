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
 * InvoiceApi integration - ACUBE (Italian Invoicing API)
 *
 * @see https://docs.acubeapi.com/documentation/gov-it/
 */
class InvoiceApi extends NativeApi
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
        $isLiveActive            = 'active' === get_option("wc_el_inv-active_sdipop_integration");
        $isSandboxActive         = 'active' === get_option("wc_el_inv-active_sdipop_integration_sandbox");
        $suffix                  = (! $isLiveActive && $isSandboxActive) ? '_sandbox' : '';
        $sdiViaPOPSignature      = get_option("wc_el_inv-business_apply_signature{$suffix}");
        $sdiViaPOPStorage        = get_option("wc_el_inv-business_apply_legal_storage{$suffix}");

        return (object)[
            'active_plugin_integration' => (bool)$integrationPluginActive,
            'active_integration'        => $isLiveActive || $isSandboxActive,
            'live_integration'          => $isLiveActive,
            'sandbox_integration'       => $isSandboxActive,
            'active_signature'          => 'active' === $sdiViaPOPSignature,
            'active_storage'            => 'active' === $sdiViaPOPStorage,
            'live_signature'            => 'active' === get_option('wc_el_inv-business_apply_signature'),
            'live_storage'              => 'active' === get_option('wc_el_inv-business_apply_legal_storage'),
            'sandbox_signature'         => 'active' === get_option('wc_el_inv-business_apply_signature_sandbox'),
            'sandbox_storage'           => 'active' === get_option('wc_el_inv-business_apply_legal_storage_sandbox'),
        ];
    }

    /**
     * `environment` for the helper routes of the SdI channel (notifications, legal preservation) (#506).
     *
     * The API reads a request with no `environment` as live and checks the production registration of the account, so a
     * shop in Sandbox with the production channel not registered was refused. Only a shop really in Sandbox sends it: a
     * live shop keeps the request it always sent.
     *
     * @return array{environment?: string}
     */
    public static function sandboxEnvironmentParam(): array
    {
        return 'sandbox' === \WcElectronInvoice\Functions\getPopApiEnvironment() ? ['environment' => 'sandbox'] : [];
    }

    /**
     * The message of an API answer that refused the request (#506).
     *
     * The API wraps a refusal ("Unauthorized action - business registered false") inside `data`, in an HTTP 200: with no
     * message at the top the button showed "Unexpected response from server". Returns '' when the answer is not a refusal.
     *
     * @param mixed $data The decoded API body.
     *
     * @return string
     */
    public static function apiRefusalMessage($data): string
    {
        if (! is_array($data) || ! isset($data['data']) || ! is_array($data['data'])) {
            return '';
        }
        $inner = $data['data'];
        if (false !== ($inner['success'] ?? null) && ! (is_numeric($inner['code'] ?? null) && (int)$inner['code'] >= 400)) {
            return '';
        }

        return isset($inner['message']) && is_string($inner['message']) ? trim($inner['message']) : '';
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
        if (! $getSdiPOPIntegrationData->active_plugin_integration ||
            ! $getSdiPOPIntegrationData->active_integration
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
        $uuid = $order->get_meta(\WcElectronInvoice\Functions\buildUuidMetaKey('sdi_pop', 'invoice'));
        if ($uuid) {
            // Log
            \WcElectronInvoice\Functions\log("changeStatus > UUID exist: {$uuid}" . "\n");

            return false;
        }

        // Check if the invoice was already sent
        $checkSent = $order->get_meta("_invoice_sent", true);
        if ('sent' === $checkSent) {
            // Log
            \WcElectronInvoice\Functions\log("changeStatus > Document is sent: {$checkSent}" . "\n");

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
        } else {
            \WcElectronInvoice\Functions\log("Event already scheduled for order {$order->get_id()} and provider {$provider} to the " . gmdate('Y-m-d H:i:s',
                    $nextScheduled));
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
        if (! $getSdiPOPIntegrationData->active_plugin_integration ||
            ! $getSdiPOPIntegrationData->active_integration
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
        $uuid = $order->get_meta(\WcElectronInvoice\Functions\buildUuidMetaKey('sdi_pop', 'invoice'));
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
            \WcElectronInvoice\Functions\log("autoCompleted > UUID exist: {$uuid}" . "\n");

            return false;
        }

        // Sent
        if ('sent' === $checkSent) {
            // Log
            \WcElectronInvoice\Functions\log("autoCompleted > Document is sent: {$checkSent}" . "\n");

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
            } else {
                \WcElectronInvoice\Functions\log("Event already scheduled for order {$order->get_id()} and provider {$provider} to the " . gmdate('Y-m-d H:i:s',
                        $nextScheduled));
            }

            return true;
        }

        return false;
    }

    /**
     * The UUID SdI gave to a document, with the reading of the credit notes sent before it moved to their refund.
     *
     * @param mixed  $document     Invoice or credit note, as the provider wraps it.
     * @param string $documentType 'invoice' or 'credit_note'.
     * @param string $provider
     *
     * @return array{uuid:string,ambiguous:bool} ambiguous: sent with the previous schema, the UUID of the order
     *                                          cannot be assigned to a single note.
     */
    protected static function resolveDocumentUuid($document, string $documentType, string $provider = ''): array
    {
        $uuidMetaKey = \WcElectronInvoice\Functions\buildUuidMetaKey('sdi_pop', $documentType);
        if ('credit_note' !== $documentType) {
            return ['uuid' => trim((string)$document->get_meta($uuidMetaKey)), 'ambiguous' => false];
        }

        $resolved = \WcElectronInvoice\Functions\resolveCreditNoteLegacyUuid($document, $uuidMetaKey, $provider);

        return ['uuid' => $resolved['uuid'], 'ambiguous' => 'ambiguous' === $resolved['source']];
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
    public static function actions($output, $id, $item = null, $provider = 'woocommerce'): string
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        if (! $getSdiPOPIntegrationData->active_plugin_integration) {
            return $output;
        }
        // Get provider from item data
        if ($item && ! $provider) {
            $provider = isset($item['order_provider']) ? $item['order_provider'] : null;
            $provider = ! $provider && isset($item['provider']) ? $item['provider'] : $provider;
        }

        $context           = self::resolveActionDocumentContext($id, (string)$provider, is_array($item) ? $item : null);
        $orderProvider     = $context['document'];
        if (! $orderProvider) {
            return $output;
        }
        $uuidMetaKey       = \WcElectronInvoice\Functions\buildUuidMetaKey('sdi_pop', $context['document_type']);
        $notificationsKey  = \WcElectronInvoice\Functions\buildNotificationsMetaKey('sdi_pop', $context['document_type']);
        $validationMetaKey = \WcElectronInvoice\Functions\buildValidationErrorsMetaKey('sdi_pop', $context['document_type']);
        $uuidState         = self::resolveDocumentUuid($orderProvider, $context['document_type'], (string)$provider);
        $uuid              = $uuidState['uuid'] ?: null;
        $legacyAmbiguous   = $uuidState['ambiguous'];
        $checkSent         = method_exists($orderProvider, 'get_invoice_sent') ? $orderProvider->get_invoice_sent() : null;
        $notificationsData = $orderProvider->get_meta($notificationsKey) ?: null;
        $errorsData        = $orderProvider->get_meta($validationMetaKey) ?: null;
        $timeoutPending    = \WcElectronInvoice\Functions\normalizeBooleanMeta(
            $orderProvider->get_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingMetaKey())
        );
        $timeoutChannel     = (string)($orderProvider->get_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingChannelMetaKey()) ?: '');
        $timeoutDocType     = (string)($orderProvider->get_meta(\WcElectronInvoice\Functions\buildNativeTimeoutPendingDocumentTypeMetaKey()) ?: $context['document_type']);
        $orderNumberInvoice = method_exists($orderProvider, 'get_order_number_invoice') ? (string)$orderProvider->get_order_number_invoice() : '';
        $buttonDocumentType = $context['order_type'];

        $send = __('Invoice', WC_EL_INV_TEXTDOMAIN);
        if ($orderProvider->get_type() === 'shop_order_refund' || (is_array($item) && 'shop_order_refund' === $item['order_type'])) {
            $send = __('Credit note', WC_EL_INV_TEXTDOMAIN);
        }
        $sent          = __('Sent', WC_EL_INV_TEXTDOMAIN);
        $notifications = __('Notifications', WC_EL_INV_TEXTDOMAIN);
        $preserve      = __('Preserve', WC_EL_INV_TEXTDOMAIN);

        $sendIcon          = \WcElectronInvoice\Functions\popActionIcon('upload');
        $sentIcon          = \WcElectronInvoice\Functions\popActionIcon('check');
        $notificationsIcon = \WcElectronInvoice\Functions\popActionIcon('bell');
        $preserveIcon      = \WcElectronInvoice\Functions\popActionIcon('archive');

        $output .= '<div class="sdi_pop_actions">';
        $output .= sprintf('<hr><h4>%s:</h4>', __('SdI', WC_EL_INV_TEXTDOMAIN));
        if ($timeoutPending && 'sdi' === $timeoutChannel) {
            $output .= sprintf(
                '<div class="pop-notice notice-warning timeout-native-pending"><p>%s</p><p>%s%s</p></div>',
                esc_html__('Send not confirmed due to provider timeout. Do not resend: verify with POP support and enter document UUID.',
                    WC_EL_INV_TEXTDOMAIN),
                esc_html__('Invoice number: ', WC_EL_INV_TEXTDOMAIN),
                esc_html('' !== $orderNumberInvoice ? $orderNumberInvoice : 'N/A')
            );
            $output .= sprintf(
                '<input type="text" class="native-timeout-uuid-input" style="display:block;width:100%%;min-width:100%%;margin:0 0 8px 0;" id="native_timeout_uuid_%1$s" placeholder="%2$s" />',
                esc_attr($id),
                esc_attr__('Enter verified UUID', WC_EL_INV_TEXTDOMAIN)
            );
            $output .= sprintf(
                '<a href="#" data-provider="%1$s" data-id="%2$s" data-channel="sdi" data-document-type="%3$s" class="api-action confirm-timeout-uuid button button-primary" id="api_confirm_timeout_uuid_%2$s">%4$s</a>',
                esc_attr($provider),
                esc_attr($id),
                esc_attr($timeoutDocType),
                esc_html__('Confirm UUID', WC_EL_INV_TEXTDOMAIN)
            );
            $output .= sprintf(
                '<a href="#" data-provider="%1$s" data-id="%2$s" data-channel="sdi" data-document-type="%4$s" class="api-action cancel-timeout-pending button button-secondary" id="api_cancel_timeout_%2$s">%3$s</a>',
                esc_attr($provider),
                esc_attr($id),
                esc_html__('Cancel timeout', WC_EL_INV_TEXTDOMAIN),
                esc_attr($buttonDocumentType)
            );
            $output .= '</div>';

            return $output;
        }

        if ($legacyAmbiguous) {
            // Sent with a previous version of the plugin: the UUID of the order cannot be told apart between its notes.
            $output .= "<a disabled='disabled' title='" . esc_attr($sent) . "' data-provider='{$provider}' data-id='{$id}' class='disabled created button button-secondary' id='api_created_{$id}'>{$sentIcon}</a>";
            $output .= '<div style="margin: 10px 0 0 0;" class="pop-notice notice-warning"><p>' . esc_html__('This credit note was sent with a previous version of the plugin, and its UUID cannot be assigned to a single credit note of this order. It is shown as sent and cannot be sent again from here.', WC_EL_INV_TEXTDOMAIN) . '</p></div>';
        } elseif ($uuid) {
            // Created
            $output .= "<a disabled='disabled' title='" . esc_attr($sent) . "' data-provider='{$provider}' data-id='{$id}' data-uuid='{$uuid}' class='disabled created button button-secondary' id='api_created_{$id}'>{$sentIcon}</a>";
            // Notifications
            if (! $getSdiPOPIntegrationData->active_integration) {
                $output .= "<a disabled='disabled' title='" . esc_attr($notifications) . "' data-provider='{$provider}' data-id='{$id}' data-document-type='{$buttonDocumentType}' data-uuid='{$uuid}' class='disabled notifications button button-primary' id='api_notifications_{$id}'>{$notificationsIcon}</a>";
            } else {
                $output .= "<a href='#' title='" . esc_attr($notifications) . "' data-provider='{$provider}' data-id='{$id}' data-document-type='{$buttonDocumentType}' data-uuid='{$uuid}' class='api-action notifications button button-primary' id='api_notifications_{$id}'>{$notificationsIcon}</a>";
            }

            if (! empty($notificationsData)) {
                foreach ($notificationsData as $notification) {
                    $typeClass = isset($notification['type']) && preg_match("/<[^<]+>/",
                        $notification['type']) === 1 ? 'PRESERVE' : $notification['type'];
                    if ('PRESERVE' === $typeClass && 400 === (int)$notification['code']) {
                        if ($getSdiPOPIntegrationData->active_storage) {
                            if (! $getSdiPOPIntegrationData->active_integration) {
                                $output .= "<a disabled='disabled' title='" . esc_attr($preserve) . "' data-provider='{$provider}' data-id='{$id}' data-document-type='{$buttonDocumentType}' data-uuid='{$uuid}' class='disabled preserve button button-primary' id='api_preserve_{$id}'>{$preserveIcon}</a>";
                            } else {
                                $output .= "<a href='#' title='" . esc_attr($preserve) . "' data-provider='{$provider}' data-id='{$id}' data-document-type='{$buttonDocumentType}' data-uuid='{$uuid}' class='api-action preserve button button-primary' id='api_preserve_{$id}'>{$preserveIcon}</a>";
                            }
                        }
                        break;
                    }
                }
            }
        } else {
            // Create
            if (! $getSdiPOPIntegrationData->active_integration) {
                $output .= "<a disabled='disabled' title='" . esc_attr($send) . "' data-provider='{$provider}' data-id='{$id}' data-document-type='{$buttonDocumentType}' data-uuid='{$uuid}' class='disabled create button button-primary' id='api_create_{$id}'>{$sendIcon}</a>";
            } else {
                $output .= "<a href='#' title='" . esc_attr($send) . "' data-provider='{$provider}' data-id='{$id}' data-document-type='{$buttonDocumentType}' data-uuid='{$uuid}' class='api-action create button button-primary' id='api_create_{$id}'>{$sendIcon}</a>";
            }
        }
        $output .= '</div>';

        if ($uuid && ! empty($notificationsData) && 'sent' === $checkSent) {
            $output .= '<div style="margin: 10px 0 0 0;" class="pop-notice notice-info">';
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
            $output .= '</div>';
        }

        if (! empty($errorsData) && 'sent' !== $checkSent) {
            $output .= '<div style="margin: 10px 0 0 0;" class="pop-notice notice-error">';
            $output .= "<p class='errors'>" . nl2br(esc_html((string)$errorsData)) . '</p>';
            $output .= '</div>';
        }

        return $output;
    }

    /**
     * createAndSendInvoice
     *
     * @return mixed|void
     * @throws \Exception
     */
    public static function createAndSendInvoice($internalRequest = null)
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        // An internal call (WP-Cron) hands over its own parameters as an array; a browser request needs the nonce and the
        // capability. WordPress itself calls AJAX hooks with an empty string as first argument, which is not an array.
        if (! is_array($internalRequest)) {
            if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
                wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)]);
                return;
            }
            if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)]);
                return;
            }
        }

        // An internal call hands its own parameters over; a browser request has just been verified above, and its fields are
        // unslashed and sanitized where they are read.
        $provider = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'provider')
            : ( isset( $_POST['provider'] ) && is_scalar( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '' );
        $id = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'id')
            : ( isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '' );
        $action = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'action', 'text', null)
            : ( isset( $_POST['action'] ) && is_scalar( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : null );
        $method = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'method', 'text', null)
            : ( isset( $_POST['method'] ) && is_scalar( $_POST['method'] ) ? sanitize_text_field( wp_unslash( $_POST['method'] ) ) : null );
        $requestedType = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'document_type')
            : ( isset( $_POST['document_type'] ) && is_scalar( $_POST['document_type'] ) ? sanitize_text_field( wp_unslash( $_POST['document_type'] ) ) : '' );
        \WcElectronInvoice\Functions\bindRequestParams(
            is_array($internalRequest) ? $internalRequest : ['action' => $action, 'method' => $method],
            ! is_array($internalRequest)
        );

        \WcElectronInvoice\Functions\markCreditBannerEligible();

        if (! \WcElectronInvoice\Integrations::isInvoiceChannelActive(\WcElectronInvoice\Integrations::CHANNEL_SDIPOP)) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                $preconditionError = \WcElectronInvoice\Functions\mapNativeCreateAndSendPreconditionError('sdi',
                    'channel_mismatch');
                wp_send_json_error([
                    'message' => esc_html__('Action not allowed: another integration channel is active.',
                        WC_EL_INV_TEXTDOMAIN),
                    'code'    => $preconditionError['code'],
                ]);
            }

            return;
        }

        if (! $getSdiPOPIntegrationData->active_plugin_integration ||
            ! $getSdiPOPIntegrationData->active_integration
        ) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                $preconditionError = \WcElectronInvoice\Functions\mapNativeCreateAndSendPreconditionError('sdi',
                    'integration_inactive');
                wp_send_json_error([
                    'message' => esc_html__('Action not allowed.',
                        WC_EL_INV_TEXTDOMAIN),
                    'code'    => $preconditionError['code'],
                ]);
            }

            return;
        }

        // I check the action parameter if it does not match I get an error
        if ('createAndSendInvoice' !== $action) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                $preconditionError = \WcElectronInvoice\Functions\mapNativeCreateAndSendPreconditionError('sdi',
                    'action_invalid');
                wp_send_json_error([
                    'message' => esc_html__('Action not valid.',
                        WC_EL_INV_TEXTDOMAIN),
                    'code'    => $preconditionError['code'],
                ]);
            }

            return;
        }

        $context       = self::resolveActionDocumentContext((int)$id, $provider, null, $requestedType);
        $order         = $context['document'];
        if (! $order) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('Order not found.', WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }
        $type    = $context['document_type'];
        $metaKey = \WcElectronInvoice\Functions\buildUuidMetaKey('sdi_pop', $type);

        $uuidState = self::resolveDocumentUuid($order, $type, (string)$provider);
        $uuid      = $uuidState['uuid'];
        // Document id exist
        if ('' !== $uuid) {
            // Log
            \WcElectronInvoice\Functions\log(
                \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi', "UUID exist: {$uuid}") . "\n"
            );

            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                $preconditionError = \WcElectronInvoice\Functions\mapNativeCreateAndSendPreconditionError('sdi',
                    'uuid_already_exists');
                wp_send_json_error([
                    'message' => \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        // translators: %s: the already-existing UUID.
                        sprintf(esc_html__('UUID exist: %s', WC_EL_INV_TEXTDOMAIN), $uuid)),
                    'code'    => $preconditionError['code'],
                ]);
            }

            return;
        }

        // Sent before the UUID moved to the credit note: it belongs to one of several notes of the order, so no note
        // of those can be sent again.
        if ($uuidState['ambiguous']) {
            \WcElectronInvoice\Functions\log(
                \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi', 'UUID of the order not assignable to a single credit note') . "\n"
            );

            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                $preconditionError = \WcElectronInvoice\Functions\mapNativeCreateAndSendPreconditionError('sdi',
                    'uuid_already_exists');
                wp_send_json_error([
                    'message' => \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        esc_html__('This credit note was sent with a previous version of the plugin and cannot be sent again from here.', WC_EL_INV_TEXTDOMAIN)),
                    'code'    => $preconditionError['code'],
                ]);
            }

            return;
        }

        $lockKey      = \WcElectronInvoice\Functions\buildDbLockKey('sdi', 'create_and_send', (int)$order->get_id(),
            (string)$provider, $metaKey);
        $lockDecision = \WcElectronInvoice\Functions\evaluateLockBusyDecision(
            \WcElectronInvoice\Functions\acquireDbLock($lockKey, 0),
            \WcElectronInvoice\Functions\isBackgroundExecutionMode($method, ['cronjob'])
        );
        if (! $lockDecision['continue']) {
            if ($lockDecision['respond_error']) {
                $lockError = \WcElectronInvoice\Functions\mapLockBusyError('sdi', 'create_and_send');
                wp_send_json_error([
                    'message' => esc_html__('Action skipped: another send/create process is already running for this order.',
                        WC_EL_INV_TEXTDOMAIN),
                    'code'    => $lockError['code'],
                ]);
            }

            return;
        }

        try {
            add_filter('wc_el_inv-params_filter_before_api_request', function ($params) {
                $integrationMeta = \WcElectronInvoice\Functions\buildNativeCreateIntegrationMeta('sdi');
                if (! empty($integrationMeta['integration'])) {
                    $params['integration'] = $integrationMeta['integration'];
                }

                return $params;
            });

            $data             = getXmlFromOrder($order);
            $decodedJson      = \WcElectronInvoice\Functions\safeJsonDecode($data);
            $response         = $decodedJson['data'];
            $overquotaPayload = \WcElectronInvoice\Functions\extractPopApiOverquotaUiPayload($response);
            if (\WcElectronInvoice\Functions\isLikelyTimeoutError($data)) {
                self::markNativeTimeoutPending($order, 'sdi', $type);
            }

            if (is_array($overquotaPayload)) {
                \WcElectronInvoice\Functions\persistPopApiOverquotaState($order, $overquotaPayload);
                \WcElectronInvoice\Functions\log(
                    \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        'overquota block while generating XML') .
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
                    "\n" . print_r($overquotaPayload, true) . "\n"
                );

                if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                    wp_send_json_error($overquotaPayload, (int)($overquotaPayload['status'] ?? 500));
                }

                return;
            }

            if (! $decodedJson['ok'] || ! is_object($response)) {
                if (\WcElectronInvoice\Functions\isLikelyTimeoutError($data)) {
                    self::markNativeTimeoutPending($order, 'sdi', $type);
                }
                \WcElectronInvoice\Functions\log(
                    \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        'check json response: Invalid response from the XML generator:') .
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
                    "\n" . print_r($data, true) .
                    (! empty($decodedJson['error']) ? "\njson_error: " . $decodedJson['error'] : '') . "\n"
                );

                if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                    wp_send_json_error([
                        'message' => \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                            esc_html__('Invalid response from the XML generator.',
                                WC_EL_INV_TEXTDOMAIN)),
                        'raw'     => $data,
                        'error'   => $decodedJson['error'],
                    ]);
                }

                return;
            }

            if (
                ! property_exists($response, 'message') ||
                ! property_exists($response, 'data') ||
                ! property_exists($response, 'xml_string')
            ) {
                if (\WcElectronInvoice\Functions\isLikelyTimeoutError($response)) {
                    self::markNativeTimeoutPending($order, 'sdi', $type);
                }
                \WcElectronInvoice\Functions\log(
                    \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        'check json property: Invalid response from the XML generator:') .
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
                    "\n" . print_r($response, true) . "\n"
                );

                if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                    wp_send_json_error([
                        'message' => \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                            esc_html__('Invalid response from the XML generator.',
                                WC_EL_INV_TEXTDOMAIN)),
                        'check'   => 'json property',
                        'raw'     => $response,
                    ]);
                }

                return;
            }

            if (! $response->success) {
                if (\WcElectronInvoice\Functions\isLikelyTimeoutError($response)) {
                    self::markNativeTimeoutPending($order, 'sdi', $type);
                }
                \WcElectronInvoice\Functions\log(
                    \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        'check success: Invalid response from the XML generator') .
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
                    "\n" . print_r($response, true) . "\n"
                );

                if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                    $message = \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        esc_html__('Invalid response from the XML generator.',
                            WC_EL_INV_TEXTDOMAIN));
                    $detail  = \WcElectronInvoice\Functions\extractNativeErrorDetail($response);
                    if ('' !== $detail) {
                        $message .= ' ' . $detail;
                    }
                    // The dialog lists the fields to fix in plain words; the API answer stays in the payload.
                    $raw           = $response;
                    $readableItems = \WcElectronInvoice\Functions\describeSdiViolations($response->response->data->violations ?? []);
                    if ([] !== $readableItems) {
                        $raw                      = clone $response;
                        $raw->readable_violations = $readableItems;
                    }
                    wp_send_json_error([
                        'message' => $message,
                        'check'   => 'success',
                        'raw'     => $raw,
                    ]);
                }

                return;
            }

            $responseData = is_object($response->data ?? null) ? $response->data : null;
            $responseUuid = (is_object($responseData) && property_exists($responseData,
                    'uuid')) ? (string)$responseData->uuid : '';
            if (! \WcElectronInvoice\Functions\canMarkInvoiceSentWithUuid($responseUuid)) {
                \WcElectronInvoice\Functions\log(
                    \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        'check uuid: Invalid response from the XML generator') .
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
                    "\n" . print_r($response, true) . "\n"
                );

                if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                    $preconditionError = \WcElectronInvoice\Functions\mapNativeCreateAndSendPreconditionError('sdi',
                        'response_uuid_missing');
                    $message           = \WcElectronInvoice\Functions\prefixNativeFlowMessage('sdi',
                        esc_html__('Invalid response from the XML generator.',
                            WC_EL_INV_TEXTDOMAIN));
                    $detail            = \WcElectronInvoice\Functions\extractNativeErrorDetail($response);
                    if ('' !== $detail) {
                        $message .= ' ' . $detail;
                    }
                    wp_send_json_error([
                        'message' => $message,
                        'check'   => 'uuid',
                        'raw'     => $response,
                        'code'    => $preconditionError['code'],
                    ]);
                }

                return;
            }

            // The UUID belongs to this document: the invoice or this credit note (its own refund).
            $order->update_meta($metaKey, $responseUuid);

            if (\WcElectronInvoice\Functions\canMarkInvoiceSentWithUuid($responseUuid)) {
                self::markDocumentAsSent($order);
                self::clearNativeTimeoutPending($order);
                \WcElectronInvoice\Functions\clearPopApiOverquotaState($order);
            }
        } finally {
            \WcElectronInvoice\Functions\releaseDbLock($lockKey);
        }

        if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
            wp_send_json_success([
                'message'  => $response->message,
                'provider' => $provider,
                'order_id' => $id,
                'uuid'     => $responseUuid,
                'xml'      => $response->xml_string,
            ]);

            return;
        }

        // Notify
        if ($uuid = $responseUuid) {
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

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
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
    public static function notificationsInvoice($internalRequest = null)
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $licenseKey               = OptionPage::init()->getOptions('license_key') ?: null;
        // An internal call (WP-Cron) hands over its own parameters as an array; a browser request needs the nonce and the
        // capability. WordPress itself calls AJAX hooks with an empty string as first argument, which is not an array.
        if (! is_array($internalRequest)) {
            if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
                wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)]);
                return;
            }
            if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)]);
                return;
            }
        }

        // An internal call hands its own parameters over; a browser request has just been verified above, and its fields are
        // unslashed and sanitized where they are read.
        $uuid = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'uuid')
            : ( isset( $_POST['uuid'] ) && is_scalar( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '' );
        $provider = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'provider')
            : ( isset( $_POST['provider'] ) && is_scalar( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '' );
        $id = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'id')
            : ( isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '' );
        $action = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'action', 'text', null)
            : ( isset( $_POST['action'] ) && is_scalar( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : null );
        $method = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'method', 'text', null)
            : ( isset( $_POST['method'] ) && is_scalar( $_POST['method'] ) ? sanitize_text_field( wp_unslash( $_POST['method'] ) ) : null );
        $requestedType = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'document_type')
            : ( isset( $_POST['document_type'] ) && is_scalar( $_POST['document_type'] ) ? sanitize_text_field( wp_unslash( $_POST['document_type'] ) ) : '' );

        if (! $getSdiPOPIntegrationData->active_plugin_integration ||
            ! $getSdiPOPIntegrationData->active_integration
        ) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('Action not allowed.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        // I check the action parameter if it does not match I get an error
        if ('notificationsInvoice' !== $action) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('Action not valid.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        $context           = self::resolveActionDocumentContext((int)$id, $provider, null, $requestedType);
        $order             = $context['document'];
        if (! $order) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('Order not found.', WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }
        $notificationsKey  = \WcElectronInvoice\Functions\buildNotificationsMetaKey('sdi_pop', $context['document_type']);
        $notificationsMeta = $order->get_meta($notificationsKey);

        if ('' === $uuid) {
            \WcElectronInvoice\Functions\log("notificationsInvoice - check uuid: Missing uuid parameter" . "\n");

            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('notificationsInvoice - check uuid: Missing uuid parameter',
                        WC_EL_INV_TEXTDOMAIN),
                    'uuid'    => $uuid,
                ]);
            }

            return;
        }

        if ($uuid && ! empty($notificationsMeta[$uuid])) {
            \WcElectronInvoice\Functions\log("notificationsInvoice - check notifications for uuid: Exist notifications for uuid" . "\n");

            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message'            => esc_html__('notificationsInvoice - check notifications for uuid: Exist notifications for uuid',
                        WC_EL_INV_TEXTDOMAIN),
                    'uuid'               => $uuid,
                    'notifications_uuid' => $notificationsMeta[$uuid],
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
                    'X-API-Key'    => $licenseKey,
                ],
                'body'    => json_encode([
                    'license_key' => "{$licenseKey}",
                    'integration' => [
                        'uuid' => "{$uuid}",
                    ],
                ] + self::sandboxEnvironmentParam()),
                'timeout' => 5,
            ]
        );

        $data = [];
        if (is_wp_error($response)) {
            $message = $response->get_error_message();
            $code    = $response->get_error_code();
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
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

        // a refusal of the API inside an HTTP 200 (#506): show its own message
        if (! $message || ! is_string($message)) {
            $refusal = self::apiRefusalMessage($data);
            if ('' !== $refusal) {
                $message = $refusal;
            }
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
                            $message .= sprintf("%s", $text) . "\n";
                        } elseif ('MC' === $type) {
                            $text    = __('The invoice delivery by the Interchange System (SDI) has failed.',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("%s", $text) . "\n";
                        } elseif ('NS' === $type) {
                            $text = __('The invoice was rejected by the Interchange System (SDI) which returned a specific error code.',
                                WC_EL_INV_TEXTDOMAIN);

                            $error     = '';
                            $errorList = $notification['message']['lista_errori'] ?? [];
                            if (isset($errorList['Errore']) && is_array($errorList['Errore'])) {
                                $errore    = $errorList['Errore'];
                                $errorList = isset($errore['Codice']) ? [$errore] : $errore;
                            }
                            if (! empty($errorList)) {
                                foreach ((array)$errorList as $errorItem) {
                                    $error .= "\n" . __('Code: ',
                                            WC_EL_INV_TEXTDOMAIN) . ($errorItem['Codice'] ?? '') .
                                              "\n" . __('Description: ',
                                            WC_EL_INV_TEXTDOMAIN) . ($errorItem['Descrizione'] ?? '') .
                                              "\n" . __('Suggestion: ',
                                            WC_EL_INV_TEXTDOMAIN) . ($errorItem['Suggerimento'] ?? '') . "\n";
                                }
                            }

                            $message .= sprintf("%s %s", $text, $error) . "\n";
                        } elseif ('AT' === $type) {
                            $text    = __('The invoice delivery by the Exchange System (SDI) was not successful. No further delivery attempts will be made.',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("%s", $text) . "\n";
                        } elseif ('DT' === $type) {
                            $text    = __('The invoice was delivered by the Interchange System (SDI) but the customer did not send any response within 15 days of delivery.',
                                WC_EL_INV_TEXTDOMAIN);
                            $message .= sprintf("%s", $text) . "\n";
                        } elseif ('NE' === $type) {
                            if ('EC01' === $notification['message']['esito_committente']['esito']) {
                                $text    = __('The customer has accepted the invoice delivered by the Interchange System (SDI).',
                                    WC_EL_INV_TEXTDOMAIN);
                                $message .= sprintf("%s", $text) . "\n";
                            } elseif ('EC02' === $notification['message']['esito_committente']['esito']) {
                                $text    = __('The customer refused the invoice delivered by the Interchange System (SDI).',
                                    WC_EL_INV_TEXTDOMAIN);
                                $message .= sprintf("%s", $text) . "\n";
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
                    // Log
                    $logMessage = wp_strip_all_tags($message);
                    \WcElectronInvoice\Functions\log($logMessage);

                    // translators: %s: order ID.
                    $subject   = sprintf(esc_html__('POP - SDI Reject Notification – Order ID %s',
                        WC_EL_INV_TEXTDOMAIN), $order->get_id());
                    // translators: %s: order ID.
                    $emailBody = sprintf(esc_html__('Hi,
					The invoice for the order with ID %s has received a rejection notification from the SDI.
					We recommend that you access the management area to check the rejection details and, if necessary, proceed with the correction and resending of the document.',
                            WC_EL_INV_TEXTDOMAIN) . "\n-----------------\n" . esc_html($logMessage), $order->get_id());

                    sendEmailToAdminForError($subject, $emailBody);
                }

                /**
                 * Preserve document request
                 */
                $getSdiPOPIntegrationData = InvoiceApi::getSdiPOPIntegrationData();
                if ($getSdiPOPIntegrationData->active_storage) {
                    if (in_array('RC', $types) || in_array('MC', $types)) {
                        $invoiceNumber = $order->get_order_number_invoice();
                        $preserve      = wp_remote_post(
                            esc_url_raw(WC_EL_INV_API_URL . 'sdi-via-pop/document-preserve'),
                            [
                                'headers' => [
                                    'Content-Type' => 'application/json',
                                    'X-API-Key'    => $licenseKey,
                                ],
                                'body'    => json_encode([
                                    'license_key'    => "{$licenseKey}",
                                    'invoice_number' => "{$invoiceNumber}",
                                    'integration'    => [
                                        'uuid' => "{$uuid}",
                                    ],
                                ] + self::sandboxEnvironmentParam()),
                                'timeout' => 15,
                            ]
                        );
                        if (is_wp_error($preserve)) {
                            $message = $preserve->get_error_message();
                            $code    = $preserve->get_error_code();
                            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
                            error_log('preserve request error: ' . $message);
                        } else {
                            $code            = wp_remote_retrieve_response_code($preserve);
                            $preserveBody    = wp_remote_retrieve_body($preserve);
                            $preserveData    = json_decode($preserveBody, true);
                            $preserveMessage = $preserveData['message'];

                            if (! empty($preserveData)) {
                                // Append message for toast
                                $message .= sprintf("%s", $preserveMessage) . "\n";

                                if (200 !== $code) {
                                    $icon = \WcElectronInvoice\Functions\popActionIcon('warning');
                                } else {
                                    $icon = \WcElectronInvoice\Functions\popActionIcon('archive');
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
                                    'type'    => \WcElectronInvoice\Functions\popActionIcon('warning'),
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

                if (\WcElectronInvoice\Functions\isBackgroundExecutionMode($method, ['cronjob'])) {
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
            $order->update_meta($notificationsKey, $notificationsMeta);
        }

        if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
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

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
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
    public static function preserveInvoice($internalRequest = null)
    {
        $getSdiPOPIntegrationData = self::getSdiPOPIntegrationData();
        $licenseKey               = OptionPage::init()->getOptions('license_key') ?: null;
        // An internal call (WP-Cron) hands over its own parameters as an array; a browser request needs the nonce and the
        // capability. WordPress itself calls AJAX hooks with an empty string as first argument, which is not an array.
        if (! is_array($internalRequest)) {
            if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
                wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)]);
                return;
            }
            if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)]);
                return;
            }
        }

        // An internal call hands its own parameters over; a browser request has just been verified above, and its fields are
        // unslashed and sanitized where they are read.
        $uuid = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'uuid')
            : ( isset( $_POST['uuid'] ) && is_scalar( $_POST['uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['uuid'] ) ) : '' );
        $provider = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'provider')
            : ( isset( $_POST['provider'] ) && is_scalar( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '' );
        $id = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'id')
            : ( isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '' );
        $action = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'action', 'text', null)
            : ( isset( $_POST['action'] ) && is_scalar( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : null );
        $method = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'method', 'text', null)
            : ( isset( $_POST['method'] ) && is_scalar( $_POST['method'] ) ? sanitize_text_field( wp_unslash( $_POST['method'] ) ) : null );
        $requestedType = is_array($internalRequest)
            ? \WcElectronInvoice\Functions\requestField($internalRequest, 'document_type')
            : ( isset( $_POST['document_type'] ) && is_scalar( $_POST['document_type'] ) ? sanitize_text_field( wp_unslash( $_POST['document_type'] ) ) : '' );

        if (! $getSdiPOPIntegrationData->active_plugin_integration ||
            ! $getSdiPOPIntegrationData->active_integration
        ) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('Action not allowed.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        // I check the action parameter if it does not match I get an error
        if ('preserveInvoice' !== $action) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('Action not valid.',
                        WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }

        $context       = self::resolveActionDocumentContext((int)$id, $provider, null, $requestedType);
        $order         = $context['document'];
        if (! $order) {
            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
                wp_send_json_error([
                    'message' => esc_html__('Order not found.', WC_EL_INV_TEXTDOMAIN),
                ]);
            }

            return;
        }
        $notificationsKey = \WcElectronInvoice\Functions\buildNotificationsMetaKey('sdi_pop', $context['document_type']);

        if ('' === $uuid) {
            \WcElectronInvoice\Functions\log("check uuid > Missing uuid parameter" . "\n");

            if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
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
            $notificationsData = $order->get_meta($notificationsKey) ?: null;

            if (! empty($notificationsData)) {
                foreach ($notificationsData as $notification) {
                    if ('RC' === $notification['type'] || 'MC' === $notification['type']) {
                        $invoiceNumber = $order->get_order_number_invoice();
                        $preserve      = wp_remote_post(
                            esc_url_raw(WC_EL_INV_API_URL . 'sdi-via-pop/document-preserve'),
                            [
                                'headers' => [
                                    'Content-Type' => 'application/json',
                                    'X-API-Key'    => $licenseKey,
                                ],
                                'body'    => json_encode([
                                    'license_key'    => "{$licenseKey}",
                                    'invoice_number' => "{$invoiceNumber}",
                                    'integration'    => [
                                        'uuid' => "{$uuid}",
                                    ],
                                ] + self::sandboxEnvironmentParam()),
                                'timeout' => 15,
                            ]
                        );
                        if (is_wp_error($preserve)) {
                            $message = $preserve->get_error_message();
                            $code    = $preserve->get_error_code();
                            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
                            error_log('preserve request error: ' . $message);
                        } else {
                            $code         = wp_remote_retrieve_response_code($preserve);
                            $preserveBody = wp_remote_retrieve_body($preserve);
                            $preserveData = json_decode($preserveBody, true);
                            $message      = $preserveData['message'];

                            if (200 !== $code) {
                                $icon = \WcElectronInvoice\Functions\popActionIcon('warning');
                            } else {
                                $icon = \WcElectronInvoice\Functions\popActionIcon('archive');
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
        $notificationsStored = $order->get_meta($notificationsKey);
        if (! empty($notificationsMeta)) {
            $notificationsMeta = array_merge($notificationsStored, $notificationsMeta);
            $order->update_meta($notificationsKey, $notificationsMeta);
        }

        if (\WcElectronInvoice\Functions\shouldRespondWithImmediateError($method, ['cronjob'])) {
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

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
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
