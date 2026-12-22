<?php
/**
 * ADDON - POP to Fatture in Cloud - Receipts
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (! defined('WP_FATT_CLOUD_RECEIPTS')) {
    define('WP_FATT_CLOUD_RECEIPTS', 'prod');
}

// Define constant.
define('WP_FATT_CLOUD_RECEIPTS_NAME', 'POP to Fatture in Cloud - Receipts');
define('WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN', 'wfc_rc');
define('WP_FATT_CLOUD_RECEIPTS_VERSION', '1.2.1');
define('WP_FATT_CLOUD_RECEIPTS_API', get_option('wfc_api_url'));
// Plugin DIR
define('WP_FATT_CLOUD_RECEIPTS_PLUGIN_DIR', basename(plugin_dir_path(__FILE__)));
// Dirs
define('WP_FATT_CLOUD_RECEIPTS_DIR', plugin_dir_path(__FILE__));
// Uri
define('WP_FATT_CLOUD_RECEIPTS_URL', plugin_dir_url(__FILE__));

/**
 * Load Localisation files.
 *
 * Note: the first-loaded translation file overrides any following ones if the same translation is present.
 *
 * Locales found in:
 *      - WP_LANG_DIR/PLUGIN_LANGUAGE_DIR_PATH/TEXT_DOMAIN-LOCALE.mo
 *      - WP_LANG_DIR/plugins/TEXT_DOMAIN-LOCALE.mo
 */
function wfc_rc_load_plugin_textdomain()
{
    $locale = determine_locale();

    /**
     * Filter to adjust the WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN locale to use for translations.
     */
    $locale = apply_filters('plugin_locale', $locale, WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN);

    unload_textdomain(WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN, true);
    load_textdomain(WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN,
        WP_LANG_DIR . '/woopop-electronic-invoice/addon/to/' . WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN . '-' . $locale . '.mo');
    // Load plugin text-domain.
    load_plugin_textdomain(WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN, false,
        '/' . WC_EL_INV_PLUGIN_DIR . '/addon/to/' . WP_FATT_CLOUD_RECEIPTS_PLUGIN_DIR . '/languages/');
}

/**
 * Largest rounding difference, per line, accepted between the lines of the corrispettivo and the totals of the
 * receipt (#457). Each line is rounded to the cent once: a difference above one cent per line is not rounding.
 */
const WFC_RC_ROUNDING_TOLERANCE_PER_LINE = 0.01;

/**
 * Whether the issued receipt read from Fatture in Cloud carries all that the corrispettivo is built from.
 *
 * @param mixed $document \FattureInCloud\Model\IssuedDocument
 *
 * @return string Empty when complete, otherwise what is missing.
 */
function wfc_rc_document_missing($document)
{
    if (! $document instanceof \FattureInCloud\Model\IssuedDocument) {
        return 'receipt document';
    }
    if (null === $document->getAmountNet() || null === $document->getAmountGross()) {
        return 'receipt totals';
    }
    if (! $document->getSubject() || ! $document->getDate()) {
        return 'receipt subject or date';
    }
    $payments = $document->getPaymentsList();
    if (empty($payments) || ! is_object($payments[0]) || ! is_object($payments[0]->getPaymentAccount())) {
        return 'receipt payment account';
    }
    $items = $document->getItemsList();
    if (empty($items)) {
        return 'receipt lines';
    }
    foreach (array_values($items) as $index => $item) {
        if (null === $item->getNetPrice() || null === $item->getQty() ||
            ! is_object($item->getVat()) || null === $item->getVat()->getValue()
        ) {
            return "net price, quantity or VAT rate of receipt line {$index}";
        }
    }

    return '';
}

/**
 * Totals and lines of the corrispettivo from the issued receipt of the same order (#457).
 *
 * - Totals: `amount_net` / `amount_gross` copied from the receipt (computed by Fatture in Cloud), never recalculated.
 * - Line: net = net price (2 decimals, as Fatture in Cloud rounds the input) x quantity, less the line discount
 *   percentage, rounded to 2 decimals; gross = net x (1 + VAT rate of the line read from the receipt), 2 decimals.
 * - Rounding: when the sum of the lines differs from the totals by at most one cent per line, the difference is put
 *   on the line with the largest gross amount and returned in `rounding`, so the caller logs and stores it. A larger
 *   difference is not rounding (for example a stamp duty outside the lines): an error, nothing is sent.
 *
 * @param \FattureInCloud\Model\IssuedDocument $document
 *
 * @return array{error: string, amount_net: float, amount_gross: float, items_list: array, rounding: array|null}
 */
function wfc_rc_receipt_amounts($document)
{
    $result = array('error' => '', 'amount_net' => 0.0, 'amount_gross' => 0.0, 'items_list' => array(), 'rounding' => null);

    $missing = wfc_rc_document_missing($document);
    if ('' !== $missing) {
        $result['error'] = "Missing on the receipt read from Fatture in Cloud: {$missing}";

        return $result;
    }

    $totalNet   = round((float)$document->getAmountNet(), 2);
    $totalGross = round((float)$document->getAmountGross(), 2);
    $items      = array();
    $sumNet     = 0.0;
    $sumGross   = 0.0;
    $largest    = 0;

    foreach (array_values($document->getItemsList()) as $index => $item) {
        $rate     = (float)$item->getVat()->getValue();
        $discount = (float)$item->getDiscount();
        $net      = round(round((float)$item->getNetPrice(), 2) * (float)$item->getQty() * (1 - $discount / 100), 2);
        $gross    = round($net * (1 + $rate / 100), 2);

        $line = array(
            'amount_net'   => $net,
            'amount_gross' => $gross,
            'vat'          => array('id' => (int)$item->getVat()->getId()),
        );
        if ($item->getCategory()) {
            $line['category'] = (string)$item->getCategory();
        }

        $items[]  = $line;
        $sumNet   += $net;
        $sumGross += $gross;
        if (abs($gross) > abs($items[$largest]['amount_gross'])) {
            $largest = $index;
        }
    }

    $diffNet   = round($totalNet - $sumNet, 2);
    $diffGross = round($totalGross - $sumGross, 2);
    $tolerance = round(WFC_RC_ROUNDING_TOLERANCE_PER_LINE * count($items), 2);

    if (abs($diffNet) > $tolerance + 0.000001 || abs($diffGross) > $tolerance + 0.000001) {
        $result['error'] = sprintf(
            'The lines of the receipt (net %s, gross %s) do not match its totals (net %s, gross %s): not a rounding difference, corrispettivo not sent',
            number_format($sumNet, 2, '.', ''),
            number_format($sumGross, 2, '.', ''),
            number_format($totalNet, 2, '.', ''),
            number_format($totalGross, 2, '.', '')
        );

        return $result;
    }

    if (0.0 !== $diffNet || 0.0 !== $diffGross) {
        $items[$largest]['amount_net']   = round($items[$largest]['amount_net'] + $diffNet, 2);
        $items[$largest]['amount_gross'] = round($items[$largest]['amount_gross'] + $diffGross, 2);
        $result['rounding']              = array('line' => $largest, 'net' => $diffNet, 'gross' => $diffGross);
    }

    $result['amount_net']   = $totalNet;
    $result['amount_gross'] = $totalGross;
    $result['items_list']   = $items;

    return $result;
}

/**
 * Body of the corrispettivo from the issued receipt of the same order (before the `wfc_rc-receipt_body` filter).
 *
 * Date, numeration, description and payment account are the ones of the receipt, as before; amounts and lines
 * come from wfc_rc_receipt_amounts().
 *
 * @param \FattureInCloud\Model\IssuedDocument $document
 *
 * @return array{error: string, body: array, rounding: array|null}
 */
function wfc_rc_build_receipt_body($document)
{
    $amounts = wfc_rc_receipt_amounts($document);
    if ('' !== $amounts['error']) {
        return array('error' => $amounts['error'], 'body' => array(), 'rounding' => null);
    }

    $date    = $document->getDate();
    $account = $document->getPaymentsList()[0]->getPaymentAccount();

    return array(
        'error'    => '',
        'rounding' => $amounts['rounding'],
        'body'     => array(
            'data'                => array(
                'date'             => $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : (string)$date,
                'numeration'       => apply_filters('wfc_rc-numeration', $document->getNumeration()),
                'amount_net'       => $amounts['amount_net'],
                'amount_gross'     => $amounts['amount_gross'],
                'use_gross_prices' => false,
                // till_receipt / sales_receipt
                'type'             => apply_filters('wfc_rc-data_type', 'till_receipt'),
                'description'      => (string)$document->getSubject(),
                'payment_account'  => array(
                    'type' => $account->getType(),
                    'name' => $account->getName(),
                    'id'   => $account->getId(),
                ),
                'items_list'       => $amounts['items_list'],
            ),
            'autocomplete_number' => true,
        ),
    );
}

/**
 * The issued receipt of an order, read again from Fatture in Cloud (detailed fieldset).
 *
 * @param int|string $companyID
 * @param int|string $documentID
 *
 * @return \FattureInCloud\Model\IssuedDocument|null
 */
function wfc_rc_get_issued_receipt($companyID, $documentID)
{
    if (! $documentID) {
        return null;
    }

    $response = \WooPoPToFattureInCloud\Api::fattureInCloudIssuedDocumentsApi()->getIssuedDocument(
        $companyID,
        (int)$documentID,
        null,
        'detailed'
    );

    return is_object($response) ? $response->getData() : null;
}

/**
 * Id of a corrispettivo already registered on Fatture in Cloud with this description, or null (#457).
 *
 * After a 504 the corrispettivo may have been created anyway: it is looked up before a new attempt, so a retry
 * never registers it twice.
 *
 * @param object     $receiptsApi ReceiptsApi.
 * @param int|string $companyID
 * @param string     $description "WC Order: #ID".
 *
 * @return int|null
 */
function wfc_rc_find_existing_receipt_id($receiptsApi, $companyID, $description)
{
    $description = (string)$description;
    if ('' === $description) {
        return null;
    }

    // Filter syntax of the API: field op 'value'; the description is filterable on List Receipts.
    $query = "description = '" . str_replace("'", "\\'", $description) . "'";
    $list  = $receiptsApi->listReceipts($companyID, null, null, 1, 5, null, $query);
    $found = is_object($list) && method_exists($list, 'getData') ? $list->getData() : null;
    if (is_array($found)) {
        foreach ($found as $receipt) {
            if (is_object($receipt) && $description === (string)$receipt->getDescription() && $receipt->getId()) {
                return (int)$receipt->getId();
            }
        }
    }

    return null;
}

/**
 * Tell the admin that the corrispettivo of an order was not created (not the invoice, nor the receipt).
 *
 * @param int|string $orderID
 * @param string     $error
 *
 * @return void
 */
function wfc_rc_send_pending_email($orderID, $error)
{
    if ('on' !== get_option('wfc_error_sending_invoice') || ! function_exists('wp_mail')) {
        return;
    }

    wp_mail(
        get_bloginfo('admin_email'),
        // translators: %s: the order ID.
        sprintf(__('Corrispettivo not registered for order: #%s', WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN), $orderID),
        __('Oops, something is wrong!', WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN) . "\n" .
        __('Order: ', WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN) . '#' . $orderID . "\n" .
        __('The receipt was created on Fatture in Cloud, but its corrispettivo was not registered. It will be tried again automatically by the twice daily job; check it on Fatture in Cloud.',
            WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN) . "\n" .
        __('Errors:', WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN) . "\n" . $error
    );
}

/**
 * Create the corrispettivo of an order and store its id on that same order (#457).
 *
 * The order is always the one given, never read from the request. Totals and lines come from the issued receipt of
 * that order: on the first attempt the receipt just created (read again from Fatture in Cloud when the answer lacks
 * something), on a retry always read again from Fatture in Cloud; never recalculated from the order. A failure never
 * reaches the creation of the receipt: the order gets `wfc-receipt_pending` (last error, attempts, time) and the
 * admin a mail about the corrispettivo, once. A retry first looks for a corrispettivo with the same description.
 *
 * @param object                                    $order    Provider order (get_id, get_meta, update_meta, delete_meta).
 * @param \FattureInCloud\Model\IssuedDocument|null $document The receipt just created, or null to read it again.
 * @param bool                                      $isRetry
 *
 * @return array{created: bool, id: int|null, error: string, response: mixed, rounding: array|null}
 */
function wfc_rc_create_receipt_for_order($order, $document = null, $isRetry = false)
{
    $result = array('created' => false, 'id' => null, 'error' => '', 'response' => null, 'rounding' => null);

    try {
        $receiptsApi = \WooPoPToFattureInCloud\Api::fattureInCloudReceiptsApi();
        $companyID   = \WooPoPToFattureInCloud\Functions\getUserAndCompanies()->companyID;

        if ($isRetry || '' !== wfc_rc_document_missing($document)) {
            $document = wfc_rc_get_issued_receipt($companyID, $order->get_meta('wfc-receipt_document_id'));
        }

        $built = wfc_rc_build_receipt_body($document);
        if ('' !== $built['error']) {
            $result['error'] = $built['error'];
        } else {
            /**
             * Filter body
             */
            $receiptBody = apply_filters('wfc_rc-receipt_body', $built['body']);

            $existingID = $isRetry ? wfc_rc_find_existing_receipt_id(
                $receiptsApi,
                $companyID,
                isset($receiptBody['data']['description']) ? $receiptBody['data']['description'] : ''
            ) : null;

            if ($existingID) {
                $order->update_meta('wfc-receipt_id', $existingID);
                $order->delete_meta('wfc-receipt_pending');
                \WooPoPToFattureInCloud\Functions\log("Receipt (corrispettivo) OrderID {$order->get_id()} - already on Fatture in Cloud: {$existingID}, not created again\n");

                $result['created'] = true;
                $result['id']      = $existingID;

                return $result;
            }

            $createReceipt      = $receiptsApi->createReceipt(
                $companyID,
                new \FattureInCloud\Model\CreateReceiptRequest($receiptBody),
                $receiptsApi::contentTypes['createReceipt'][0]
            );
            $result['response'] = $createReceipt;
            $data               = is_object($createReceipt) ? $createReceipt->getData() : null;

            if (is_object($createReceipt) && $createReceipt->valid() && is_object($data) && $data->getId()) {
                // Stored at once, on the order of this receipt.
                $order->update_meta('wfc-receipt_id', $data->getId());
                $order->delete_meta('wfc-receipt_pending');
                if (is_array($built['rounding'])) {
                    // Declared, never silent: the cents moved to one line to match the totals of the receipt.
                    $order->update_meta('wfc-receipt_rounding', $built['rounding']);
                    \WooPoPToFattureInCloud\Functions\log(
                        "Receipt (corrispettivo) OrderID {$order->get_id()} - rounding difference on line {$built['rounding']['line']}: net {$built['rounding']['net']}, gross {$built['rounding']['gross']}\n"
                    );
                }

                $result['created']  = true;
                $result['id']       = (int)$data->getId();
                $result['rounding'] = $built['rounding'];

                return $result;
            }

            $result['error'] = is_object($data) ? (string)wp_json_encode($data->listInvalidProperties()) : 'Invalid response';
        }
    } catch (\Throwable $e) {
        $firstLine       = strtok((string)$e->getMessage(), "\r\n");
        $result['error'] = 'code ' . $e->getCode() . ': ' . (false === $firstLine ? '' : $firstLine);
    }

    $previous = $order->get_meta('wfc-receipt_pending');
    $attempts = is_array($previous) && isset($previous['attempts']) ? (int)$previous['attempts'] : 0;
    $order->update_meta('wfc-receipt_pending', array(
        'error'        => $result['error'],
        'attempts'     => $attempts + 1,
        'last_attempt' => time(),
    ));

    \WooPoPToFattureInCloud\Functions\log("Receipt (corrispettivo) OrderID {$order->get_id()} - not created, pending: {$result['error']}\n");

    // One mail per order: the retries only update the last error.
    if (! is_array($previous)) {
        wfc_rc_send_pending_email($order->get_id(), $result['error']);
    }

    return $result;
}

/**
 * Try again the corrispettivo of an order whose receipt exists (job, #457).
 *
 * Totals and lines are read again from the receipt on Fatture in Cloud; a corrispettivo with the same description
 * is looked for first.
 *
 * @param object $order Provider order.
 *
 * @return bool|null True created or found, false failed again, null nothing to send.
 */
function wfc_rc_retry_receipt($order)
{
    if (! is_object($order) || $order->get_meta('wfc-receipt_id') || ! $order->get_meta('wfc-receipt_document_id')) {
        return null;
    }

    $result = wfc_rc_create_receipt_for_order($order, null, true);

    return $result['created'];
}

// Init
$bootstrap = function () {

    // Load Localisation files.
    wfc_rc_load_plugin_textdomain();

    // Plugin check
    if (class_exists('\WooPoPToFattureInCloud\Api') &&
        method_exists('\WooPoPToFattureInCloud\Api', 'fattureInCloudReceiptsApi') &&
        \WooPoPToFattureInCloud\Functions\isWooCommerceActive() &&
        class_exists('WcElectronInvoice\\Plugin')
    ) {
        /**
         *  OAuthFlow - Append scope receipts
         */
        add_filter('wfc-oauth_flow_after_defined_access_permission', function ($scopes) {
            $permissionRec = WooPoPToFattureInCloud\Functions\filterInput($_POST, 'permissionRec', FILTER_VALIDATE_INT);
            if (1 === $permissionRec) {
                $scopes = "receipts:a " . $scopes;
            }

            return $scopes;
        });

        /**
         * Create Receipt (corrispettivo) after the issued receipt, on the order passed by the action (#457).
         */
        add_action('wfc-create_invoice', function ($issuedDocumentInv, $body, $order = null) {
            // Result of this request only: never carried over to the next order of a job.
            $GLOBALS['wfc_rc_last_result'] = null;

            if (! $issuedDocumentInv instanceof \FattureInCloud\Model\CreateIssuedDocumentResponse ||
                ! isset($body['data']['type']) || 'receipt' !== $body['data']['type'] || ! $issuedDocumentInv->valid()
            ) {
                return;
            }

            if (! is_object($order) || ! method_exists($order, 'update_meta')) {
                \WooPoPToFattureInCloud\Functions\log("Receipt (corrispettivo) skipped: no order passed to 'wfc-create_invoice'\n");

                return;
            }

            $GLOBALS['wfc_rc_last_result'] = wfc_rc_create_receipt_for_order($order, $issuedDocumentInv->getData());
        }, 20, 3);

        add_filter('wfc-create_invoice_message', function ($message) {
            $result = isset($GLOBALS['wfc_rc_last_result']) ? $GLOBALS['wfc_rc_last_result'] : null;
            if (! is_array($result)) {
                return $message;
            }

            if ($result['created']) {
                return $message . "<br>" . __('Receipt Document created successfully!', WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN);
            }

            return $message . "<br>" .
                   __('The corrispettivo was not registered: it will be tried again automatically.',
                       WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN) . ' ' . esc_html($result['error']);
        }, 20);

        add_filter('wfc-create_invoice_code', function ($code) {
            $result = isset($GLOBALS['wfc_rc_last_result']) ? $GLOBALS['wfc_rc_last_result'] : null;
            if (! is_array($result)) {
                return $code;
            }

            return $result['created'] ? 200 : 422;
        }, 20);

        add_filter('wfc-create_invoice_extra_result', function ($extraResult) {
            $result = isset($GLOBALS['wfc_rc_last_result']) ? $GLOBALS['wfc_rc_last_result'] : null;
            $GLOBALS['wfc_rc_last_result'] = null;
            if (! is_array($result)) {
                return $extraResult;
            }

            return wp_json_encode($result['response']);
        }, 20);

        /**
         * Retry Receipt (corrispettivo) from the twice daily job (#457).
         */
        add_action('wfc-retry_receipt', function ($order) {
            wfc_rc_retry_receipt($order);
        }, 20, 1);

        /**
         * Delete Receipt
         */
        add_action('wfc-delete_receipt', function () {
            // Get user company data
            $userAndCompanies = \WooPoPToFattureInCloud\Functions\getUserAndCompanies();
            $orderID          = WooPoPToFattureInCloud\Functions\filterInput($_POST, 'id', FILTER_UNSAFE_RAW);
            $order            = wc_get_order($orderID);
            if (! $order || is_wp_error($order)) {
                return;
            }

            try {
                $fattureInCloudReceiptsApi = \WooPoPToFattureInCloud\Api::fattureInCloudReceiptsApi();
                $docID                     = $order->get_meta('wfc-receipt_id');
                $fattureInCloudReceiptsApi->deleteReceipt(
                    (int)$userAndCompanies->companyID,
                    (int)$docID,
                    $fattureInCloudReceiptsApi::contentTypes['deleteReceipt'][0]
                );

                $order->delete_meta_data('wfc-receipt_id');
                $order->delete_meta_data('wfc-receipt_pending');
                $order->delete_meta_data('wfc-receipt_rounding');
                // Save
                $order->save();

                add_filter('wfc-delete_receipt_message', function ($message) use ($docID) {
                    // Message
                    return $message . "<br>" .
                           // translators: %s: the deleted receipt's document ID.
                           sprintf(esc_html__(
                               'Receipt Document ID %s successfully deleted',
                               WP_FATT_CLOUD_RECEIPTS_TEXTDOMAIN
                           ), $docID);
                }, 10);
            } catch (Exception $e) {
                // Not found
                if (404 === $e->getCode()) {
                    // Delete document meta id
                    $order->delete_meta_data('wfc-receipt_id');
                    // Save
                    $order->save();
                }
            }
        }, 20);
    }
};

if (did_action('init')) {
    $bootstrap();
} else {
    add_action('init', $bootstrap, 30);
}
