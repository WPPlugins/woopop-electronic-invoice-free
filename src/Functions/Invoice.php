<?php
/**
 * Invoice.php
 *
 * @since      1.0.0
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

namespace WcElectronInvoice\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\Utils\TimeZone;

/**
 * getNextInvoiceNumber
 *
 * @param $optionKeyName
 *
 * @return false|int
 */
function getNextInvoiceNumber($optionKeyName)
{
    global $wpdb;

    $optionPage = OptionPage::init();
    $optionName = $optionPage->optionsName;

    $maxAttempts = 5; // How many times to retry in case of conflict
    $attempt     = 0;
    $scanLimit   = (int)apply_filters('wc_el_inv-next_number_scan_limit', 50, $optionKeyName);
    if ($scanLimit < 1) {
        $scanLimit = 1;
    }

    while ($attempt < $maxAttempts) {
        $attempt++;

        // 1) Read the corresponding line in the DB
        // (NOTE: if that option doesn't exist at all, we create it with a basic array)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT option_id, option_value
                 FROM {$wpdb->options}
                 WHERE option_name = %s
                 LIMIT 1",
                $optionName
            )
        );

        if (! $row) {
            // There is no option: I create it with the array that already has the subkey initialized to 1
            $arr = array($optionPage::$optionKey . $optionKeyName => 1);
            // Save with add_option (or update_option), and then "continue" to reread next time
            add_option($optionName, $arr, '', 'yes');
            continue;
        }

        // 2) We found the row. $row->option_value is the serialized string of the array
        $oldSerializedValue = $row->option_value;
        $arr                = maybe_unserialize($oldSerializedValue);

        // If for some reason it is not an array, we force an empty array
        if (! is_array($arr)) {
            $arr = array();
        }

        // 3) The subkey to manage is "we_inv_number_next_invoice"
        // or with prefix self::$optionKey + $optionKeyName
        $subKey = $optionPage::$optionKey . $optionKeyName;

        // Se non esiste la sub-chiave, la inizializziamo a 1
        if (! isset($arr[$subKey])) {
            $arr[$subKey] = 1;
        }

        // Current value
        $currentValue = (int)$arr[$subKey];
        if ($currentValue < 1) {
            $currentValue = 1;
        }

        $lastAssignedCandidate = getLastAssignedInvoiceCandidateForSeries($optionKeyName);
        $lastAssigned          = (int)$lastAssignedCandidate['number'];
        if ($lastAssigned > 0 && $currentValue <= $lastAssigned) {
            $currentValue = $lastAssigned + 1;
        }

        $checked = 0;
        while (
            $checked < $scanLimit
            &&
            isInvoiceNumberAlreadyAssigned($currentValue, $optionKeyName)
        ) {
            $currentValue++;
            $checked++;
        }

        if (
            $checked >= $scanLimit
            &&
            isInvoiceNumberAlreadyAssigned($currentValue, $optionKeyName)
        ) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
            error_log("[WcElectronInvoice] Unable to align next invoice number for {$optionKeyName}: scan limit reached at {$currentValue}");

            return false;
        }

        // Let's increase by 1
        $newValue     = $currentValue + 1;
        $arr[$subKey] = $newValue;

        // 4) Serialize the new array
        $newSerializedValue = maybe_serialize($arr);

        // 5) We try the UPDATE with "optimistic concurrency":
        //// we update ONLY if option_value has not changed in the meantime.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updatedRows = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options}
                 SET option_value = %s
                 WHERE option_id   = %d
                   AND option_value = %s",
                $newSerializedValue,
                $row->option_id,
                $oldSerializedValue
            )
        );

        if ($updatedRows === 1) {
            // The row was written with raw SQL, so WordPress (and any persistent object cache) still holds the
            // previous array. Drop it the way core does after a direct write, otherwise get_option() and
            // OptionPage::setOption() keep working on the old counter and can write it back.
            wp_cache_delete($optionName, 'options');
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');

            // SUCCESS: means that no other process has changed it after our reading
            // We return the "old" value, i.e. $currentValue
            return $currentValue;
        }
        // Otherwise, another process has modified it in the meantime. Let's try the loop again.
    }

    // If after X attempts we have failed to save, we return false.
    return false;
}

/**
 * Return the visible custom field key used for the SdI filename progressive.
 */
function getInvoiceFileProgressiveMetaKey(): string
{
    return 'invoice_progressive_file_number';
}

/**
 * Return the meta key used for the filename progressive of a credit note that lives in the
 * same meta storage as its invoice (see isRefundSharingParentStorage()).
 */
function getCreditNoteFileProgressiveMetaKey(): string
{
    return 'wc_el_inv_credit_note_progressive_file_number';
}

/**
 * Whether the document is a refund that has no record of its own: its id is the id of the
 * order it refunds, so it reads and writes the meta of that order (PMPro).
 *
 * A WooCommerce refund is a record with its own id and its own meta, so it is not shared.
 *
 * @param mixed $order
 */
function isRefundSharingParentStorage($order): bool
{
    if (
        ! is_object($order)
        || ! method_exists($order, 'get_type')
        || ! method_exists($order, 'get_id')
        || ! method_exists($order, 'get_parent_id')
    ) {
        return false;
    }

    return 'shop_order_refund' === (string)$order->get_type()
        && (int)$order->get_id() > 0
        && (int)$order->get_id() === (int)$order->get_parent_id();
}

/**
 * Whether the document is a credit note that has a record and meta of its own, apart from the order it refunds
 * (a WooCommerce refund). The data of such a note (channel UUID, cached files) lives on the refund itself (#227).
 *
 * A refund of a membership plugin shares the storage of its order, and Cozmos refunds are the payment itself: for
 * those the storage already is the order, nothing is moved and the previous handling stays.
 *
 * @param mixed $document
 */
function creditNoteHasOwnRecord($document): bool
{
    if (
        ! is_object($document)
        || ! method_exists($document, 'get_type')
        || ! method_exists($document, 'get_parent_id')
        || 'shop_order_refund' !== (string)$document->get_type()
    ) {
        return false;
    }

    return (int)$document->get_parent_id() > 0 && ! isRefundSharingParentStorage($document);
}

/**
 * The order a credit note with its own record refunds, as the provider wraps it.
 *
 * @param mixed  $refund
 * @param string $provider Provider name; read from the refund when empty.
 *
 * @return object|null
 */
function creditNoteParentOrder($refund, string $provider = '')
{
    if (! creditNoteHasOwnRecord($refund)) {
        return null;
    }

    $provider = creditNoteProviderName($refund, $provider);
    if ('' === $provider) {
        return null;
    }

    $parent = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder((int)$refund->get_parent_id(), $provider);

    return is_object($parent) ? $parent : null;
}

/**
 * The provider name of a credit note: the one given, else the one the document knows.
 *
 * @param mixed  $refund
 * @param string $provider
 */
function creditNoteProviderName($refund, string $provider = ''): string
{
    if ('' === $provider && is_object($refund) && method_exists($refund, 'get_provider')) {
        $provider = (string)$refund->get_provider();
    }

    return $provider;
}

/**
 * The channel UUID of a credit note, with the reading of the notes sent before the data moved to the refund (#227).
 *
 * Before, the UUID of the credit note sat on the parent order whatever the refund was, so it belonged to the first
 * note sent (the panel showed every refund as sent, a second note could not be sent from it). Reading never writes:
 *
 * - the refund has a UUID of its own: that one ("own");
 * - otherwise, with a UUID on the parent order, the candidates are the refunds of the order marked as sent that have
 *   no UUID of their own. A single candidate, this refund, gets the UUID of the parent ("legacy"). More candidates
 *   cannot be told apart: none gets it, all stay sent ("ambiguous"). A refund that is not a candidate (never sent, or
 *   undone) gets nothing and can be sent ("none");
 * - a refund that shares the storage of its order has no fallback, its storage is the answer.
 *
 * @param mixed  $refund
 * @param string $uuidMetaKey The meta key of the channel UUID of a credit note.
 * @param string $provider    Provider name; read from the refund when empty.
 *
 * @return array{uuid:string,source:string,parent:?object} source is own, legacy, ambiguous or none.
 */
function resolveCreditNoteLegacyUuid($refund, string $uuidMetaKey, string $provider = ''): array
{
    $result = ['uuid' => '', 'source' => 'none', 'parent' => null];
    if (! is_object($refund) || ! method_exists($refund, 'get_meta')) {
        return $result;
    }

    $own = trim((string)$refund->get_meta($uuidMetaKey));
    if ('' !== $own) {
        return ['uuid' => $own, 'source' => 'own', 'parent' => null];
    }

    $parent = creditNoteParentOrder($refund, $provider);
    if (! $parent || ! method_exists($parent, 'get_meta') || ! method_exists($parent, 'get_refunds')) {
        return $result;
    }

    $legacy = trim((string)$parent->get_meta($uuidMetaKey));
    if ('' === $legacy) {
        return $result;
    }

    $candidates   = 0;
    $isCandidate  = false;
    $providerName = creditNoteProviderName($refund, $provider);
    $refunds      = $parent->get_refunds();
    foreach (is_array($refunds) ? $refunds : [] as $other) {
        // The list of the order keeps the refunds as they were loaded: the state of each one is read again.
        if (is_object($other) && method_exists($other, 'get_id')) {
            $fresh = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder((int)$other->get_id(), $providerName);
            $other = is_object($fresh) ? $fresh : $other;
        }
        if (! is_object($other) || ! method_exists($other, 'get_meta')) {
            continue;
        }
        if ('' !== trim((string)$other->get_meta($uuidMetaKey)) || 'sent' !== (string)$other->get_meta('_invoice_sent')) {
            continue;
        }

        $candidates++;
        if (method_exists($other, 'get_id') && (int)$other->get_id() === (int)$refund->get_id()) {
            $isCandidate = true;
        }
    }

    if (! $isCandidate) {
        return $result;
    }

    $result['parent'] = $parent;
    if (1 === $candidates) {
        $result['uuid']   = $legacy;
        $result['source'] = 'legacy';
    } else {
        $result['source'] = 'ambiguous';
    }

    return $result;
}

/**
 * Return the meta key holding the filename progressive of the given document.
 *
 * Invoice and credit note of a provider whose refund shares the order storage must not share
 * the progressive too: the generated files are named after it, so the last one generated would
 * overwrite the other on disk.
 *
 * @param mixed $order
 */
function getOrderInvoiceFileProgressiveMetaKey($order): string
{
    return isRefundSharingParentStorage($order)
        ? getCreditNoteFileProgressiveMetaKey()
        : getInvoiceFileProgressiveMetaKey();
}

/**
 * Return the option key used for the global filename progressive sequence.
 */
function getInvoiceFileProgressiveSequenceOptionKey(): string
{
    return 'wc_el_inv-invoice_file_progressive_sequence';
}

/**
 * Format the filename progressive as a 5-char uppercase base36 code.
 */
function formatInvoiceFileProgressiveCode(int $sequence): string
{
    $sequence = max(0, $sequence);
    $code     = strtoupper(base_convert((string)$sequence, 10, 36));

    if (strlen($code) > 5) {
        $code = substr($code, -5);
    }

    return str_pad($code, 5, '0', STR_PAD_LEFT);
}

/**
 * Seconds to wait for the lock of the filename progressive before giving up with an error (#454).
 */
const INVOICE_FILE_PROGRESSIVE_LOCK_TIMEOUT = 10;

/**
 * Read the global filename progressive sequence from the database, never from the options cache (#454).
 *
 * The option is autoloaded: get_option() answers with the value loaded at the start of the request, so a request
 * that runs while another one reserves codes (the loopback of the order completion, an action on several orders, two
 * downloads at the same time) would reserve a code already given. Falls back to get_option() only where there is no
 * database object to ask (the unit tests).
 *
 * @return int
 */
function readInvoiceFileProgressiveSequence(): int
{
    global $wpdb;

    $optionKey = getInvoiceFileProgressiveSequenceOptionKey();

    if (isset($wpdb) && is_object($wpdb) && ! empty($wpdb->options) &&
        method_exists($wpdb, 'prepare') && method_exists($wpdb, 'get_var')
    ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the counter must be read from the database inside the lock, the cached value can be stale (#454)
        $value = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $optionKey));

        return null === $value ? 0 : max(0, (int)$value);
    }

    return max(0, (int)get_option($optionKey, 0));
}

/**
 * Reserve the next global filename progressive sequence.
 *
 * The counter is read from the database and written while the lock is held, so two requests never get the same value
 * and the counter never goes back (#454). When the lock cannot be obtained the reservation stops with an error: going
 * on without it is what gave the same code to different orders.
 *
 * @return int
 * @throws \WcElectronInvoice\Xml\ProgressiveLockException When the lock of the counter cannot be obtained.
 */
function reserveInvoiceFileProgressiveSequence(): int
{
    $lockKey = buildDbLockKey('invoice', 'file_progressive_sequence');
    if (! acquireDbLock($lockKey, INVOICE_FILE_PROGRESSIVE_LOCK_TIMEOUT)) {
        throw new \WcElectronInvoice\Xml\ProgressiveLockException('POP: the progressive of the document file name could not be reserved (the counter is locked by another request). Try again in a moment.');
    }

    try {
        $next = readInvoiceFileProgressiveSequence() + 1;
        // The value in the options cache is never higher than the one just read from the database, so update_option()
        // always writes the new value (and refreshes the cache of this request).
        update_option(getInvoiceFileProgressiveSequenceOptionKey(), $next);

        return $next;
    } finally {
        releaseDbLock($lockKey);
    }
}

/**
 * Read or reserve the 5-char filename progressive for an order.
 *
 * When $reserveNew is true a new code is always generated and persisted, so
 * each new transmission can use a different SdI filename.
 *
 * A code is reserved under a lock of the document, after reading its meta again from the database: when another
 * request (the loopback of the order completion, a second download) has just saved a code, that code is used and no
 * second one is reserved (#454).
 *
 * @param mixed $order
 *
 * @return string
 * @throws \WcElectronInvoice\Xml\ProgressiveLockException When a lock cannot be obtained.
 */
function getOrderInvoiceFileProgressiveNumber($order, bool $reserveNew = false): string
{
    if (! is_object($order) || ! method_exists($order, 'get_id') || ! method_exists($order, 'get_meta')) {
        return '';
    }

    $metaKey = getOrderInvoiceFileProgressiveMetaKey($order);
    $stored  = readStoredInvoiceFileProgressive($order, $metaKey);

    if (! $reserveNew && '' !== $stored) {
        return apply_filters('wc_el_inv-invoice_progressive_file_number', $stored, $order->get_id(), 'xml');
    }

    $provider = method_exists($order, 'get_provider') ? (string)$order->get_provider() : 'woocommerce';
    $lockKey  = buildDbLockKey('invoice', 'file_progressive', (int)$order->get_id(), $provider ?: 'woocommerce', $metaKey);
    if (! acquireDbLock($lockKey, INVOICE_FILE_PROGRESSIVE_LOCK_TIMEOUT)) {
        throw new \WcElectronInvoice\Xml\ProgressiveLockException(sprintf('POP: the progressive of the document file name of order %d could not be reserved (the document is locked by another request). Try again in a moment.', (int)$order->get_id()));
    }

    try {
        if (! $reserveNew) {
            // Another request may have saved a code while this one was waiting, or before it with a cache this request
            // still holds: read the meta again from the database.
            if (method_exists($order, 'refresh_meta_data')) {
                $order->refresh_meta_data();
            }
            $stored = readStoredInvoiceFileProgressive($order, $metaKey);
            if ('' !== $stored) {
                return apply_filters('wc_el_inv-invoice_progressive_file_number', $stored, $order->get_id(), 'xml');
            }
        }

        $code = formatInvoiceFileProgressiveCode(reserveInvoiceFileProgressiveSequence());

        if (method_exists($order, 'update_meta')) {
            $order->update_meta($metaKey, $code);
        } elseif (method_exists($order, 'update_meta_data')) {
            $order->update_meta_data($metaKey, $code);
        }

        if (method_exists($order, 'save')) {
            $order->save();
        }
    } finally {
        releaseDbLock($lockKey);
    }

    return apply_filters('wc_el_inv-invoice_progressive_file_number', $code, $order->get_id(), 'xml');
}

/**
 * The filename progressive stored on a document, or an empty string when it has none or it is not a valid code.
 *
 * @param mixed  $order
 * @param string $metaKey
 *
 * @return string
 */
function readStoredInvoiceFileProgressive($order, string $metaKey): string
{
    $stored = strtoupper(trim((string)$order->get_meta($metaKey)));

    return preg_match('/^[A-Z0-9]{5}$/', $stored) ? $stored : '';
}
/**
 * Check if candidate invoice number is already assigned.
 *
 * @param int    $number
 * @param string $optionKeyName
 *
 * @return bool
 */
function isInvoiceNumberAlreadyAssigned(int $number, string $optionKeyName): bool
{
    if ($number < 1) {
        return false;
    }

    global $wpdb;

    $exists = false;

    if ('number_next_invoice' === $optionKeyName || 'number_next_receipt' === $optionKeyName) {
        $lastAssignedCandidate = getLastAssignedInvoiceCandidateForSeries($optionKeyName);
        $lastAssigned          = (int)$lastAssignedCandidate['number'];
        $exists       = ($lastAssigned > 0 && $lastAssigned === $number);

        if (! $exists && isset($wpdb) && is_object($wpdb) && isset($wpdb->postmeta, $wpdb->posts) && ! function_exists('wc_get_orders')) {
            $boundary = getNextNumberSeriesResetBoundary($optionKeyName);
            $segmentMetaKey = getNextNumberSeriesSegmentMetaKey($optionKeyName);
            $typeWhere = '';
            if ('number_next_receipt' === $optionKeyName) {
                $typeWhere = " AND type_meta.meta_value = 'receipt' ";
            } else {
                $typeWhere = " AND (type_meta.meta_id IS NULL OR type_meta.meta_value = '' OR type_meta.meta_value = 'invoice') ";
            }

            $boundaryWhere = '';
            $segmentJoin = '';
            $queryArgs = array($number);
            if (! empty($boundary['segment_id'])) {
                $segmentJoin = " LEFT JOIN {$wpdb->postmeta} segment_meta ON segment_meta.post_id = posts.ID AND segment_meta.meta_key = %s ";
                $boundaryWhere = " AND segment_meta.meta_value = %s ";
                // In the order of the placeholders in the query: join, number, segment.
                $queryArgs = array($segmentMetaKey, $number, (string)$boundary['segment_id']);
            }

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- verified safe: querying a third-party-shaped table via $wpdb directly (no WP object-cache group applies); {$segmentJoin}/{$typeWhere}/{$boundaryWhere} are literal SQL fragments, their values are bound by prepare(). A stacked "ignore" comment here only suppresses the single next physical line, which would be another comment, not the statement below - disable/enable is the only reliable way to cover a multi-line statement.
            $exists = (bool)$wpdb->get_var(
                $wpdb->prepare(
                    "SELECT inv_meta.meta_id
                     FROM {$wpdb->postmeta} inv_meta
                     INNER JOIN {$wpdb->posts} posts ON posts.ID = inv_meta.post_id
                     LEFT JOIN {$wpdb->postmeta} type_meta ON type_meta.post_id = posts.ID AND type_meta.meta_key = '_billing_choice_type'
                     {$segmentJoin}
                     WHERE inv_meta.meta_key = 'order_number_invoice'
                       AND CAST(inv_meta.meta_value AS UNSIGNED) = %d
                       AND posts.post_type = 'shop_order'
                       AND posts.post_status <> 'trash'
                       {$typeWhere}
                       {$boundaryWhere}
                     LIMIT 1",
                    ...$queryArgs
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
    }

    /**
     * Filter duplicate-number lookup so integrations/providers can extend check.
     *
     * @param bool   $exists
     * @param int    $number
     * @param string $optionKeyName
     */
    return (bool)apply_filters('wc_el_inv-next_number_already_assigned', $exists, $number, $optionKeyName);
}

/**
 * Resolve shared last assigned invoice candidate across providers for current series.
 *
 * @param string $optionKeyName
 *
 * @return array{number:int,timestamp:int,provider:string,order_id:int}
 */
function getLastAssignedInvoiceCandidateForSeries(string $optionKeyName): array
{
    $candidate = getLastAssignedInvoiceCandidateForCurrentSeries($optionKeyName);
    $candidate = normalizeLastAssignedCandidate($candidate);
    $seriesContext = getNextNumberSeriesContext($optionKeyName);
    $resetBoundary = getNextNumberSeriesResetBoundary($optionKeyName, null, $seriesContext);

    /**
     * Allow providers/integrations to contribute last assigned candidate for the active series.
     *
     * @param array  $candidate     Candidate array ['number'=>int,'timestamp'=>int,'provider'=>string,'order_id'=>int]
     * @param string $optionKeyName
     */
    $candidate = apply_filters('wc_el_inv-next_number_last_assigned_candidate_for_series', $candidate, $optionKeyName);
    $candidate = normalizeLastAssignedCandidate($candidate);
    $candidate = applyNextNumberResetBoundaryToCandidate($candidate, $resetBoundary);

    // Backward compatibility for integrations still using the legacy integer filter.
    if ((int)$candidate['number'] < 1 && empty($resetBoundary['reset_at'])) {
        $legacyNumber = (int)apply_filters(
            'wc_el_inv-next_number_last_assigned_for_series',
            0,
            $optionKeyName,
            $candidate
        );
        if ($legacyNumber > 0) {
            $candidate['number'] = $legacyNumber;
        }
    }

    return $candidate;
}

/**
 * Resolve last assigned invoice number for the current series.
 *
 * @param string $optionKeyName
 *
 * @return int
 */
function getLastAssignedInvoiceNumberForCurrentSeries(string $optionKeyName): int
{
    $candidate = getLastAssignedInvoiceCandidateForCurrentSeries($optionKeyName);

    return (int)$candidate['number'];
}

/**
 * Resolve last assigned invoice candidate (number + timestamp) for current WooCommerce series context.
 *
 * @param string $optionKeyName
 *
 * @return array{number:int,timestamp:int,provider:string,order_id:int}
 */
function getLastAssignedInvoiceCandidateForCurrentSeries(string $optionKeyName): array
{
    if (! function_exists('wc_get_orders') || ! function_exists('wc_get_order')) {
        return [
            'number'    => 0,
            'timestamp' => 0,
            'provider'  => '',
            'order_id'  => 0,
        ];
    }

    $recentOrdersLimit = (int)apply_filters('wc_el_inv-next_number_recent_orders_limit', 200, $optionKeyName, 0);
    if ($recentOrdersLimit < 1) {
        $recentOrdersLimit = 1;
    }

    $ordersArgs = [
        'type'    => 'shop_order',
        'status'  => 'any',
        'limit'   => $recentOrdersLimit,
        'return'  => 'ids',
        'orderby' => 'date',
        'order'   => 'DESC',
    ];

    /**
     * Filter recent-orders query used to detect duplicate numbers.
     *
     * @param array  $ordersArgs
     * @param string $optionKeyName
     * @param int    $number
     */
    $ordersArgs = apply_filters('wc_el_inv-next_number_recent_orders_args', $ordersArgs, $optionKeyName, 0);

    $seriesContext = getNextNumberSeriesContext($optionKeyName);
    $resetBoundary = getNextNumberSeriesResetBoundary($optionKeyName, null, $seriesContext);
    $recentOrderIDs = wc_get_orders($ordersArgs);
    if (! is_array($recentOrderIDs)) {
        return [
            'number'    => 0,
            'timestamp' => 0,
            'provider'  => '',
            'order_id'  => 0,
        ];
    }

    foreach ($recentOrderIDs as $orderID) {
        $order = is_object($orderID) ? $orderID : wc_get_order($orderID);
        if (! is_object($order) || ! method_exists($order, 'get_meta')) {
            continue;
        }

        $invoiceNumber = (int)$order->get_meta('order_number_invoice');
        if ($invoiceNumber < 1) {
            continue;
        }

        $choiceType = (string)$order->get_meta('_billing_choice_type');
        $isReceipt  = ('receipt' === $choiceType);
        if ('number_next_receipt' === $optionKeyName && ! $isReceipt) {
            continue;
        }
        if ('number_next_invoice' === $optionKeyName && $isReceipt) {
            continue;
        }

        if (isOrderInNextNumberSeries($order, $seriesContext)) {
            $candidateTimestamp = getOrderComparableTimestamp($order);
            if (! isOrderInsideNextNumberResetBoundary($order, $optionKeyName, $resetBoundary, $candidateTimestamp)) {
                continue;
            }

            $orderID = method_exists($order, 'get_id') ? (int)$order->get_id() : (int)$orderID;
            return [
                'number'    => $invoiceNumber,
                'timestamp' => $candidateTimestamp,
                'provider'  => 'woocommerce',
                'order_id'  => $orderID,
            ];
        }
    }

    return [
        'number'    => 0,
        'timestamp' => 0,
        'provider'  => '',
        'order_id'  => 0,
    ];
}

/**
 * Normalize candidate shape and scalar types.
 *
 * @param mixed $candidate
 *
 * @return array{number:int,timestamp:int,provider:string,order_id:int}
 */
function normalizeLastAssignedCandidate($candidate): array
{
    if (! is_array($candidate)) {
        $candidate = [];
    }

    return [
        'number'    => isset($candidate['number']) ? (int)$candidate['number'] : 0,
        'timestamp' => isset($candidate['timestamp']) ? (int)$candidate['timestamp'] : 0,
        'provider'  => isset($candidate['provider']) ? (string)$candidate['provider'] : '',
        'order_id'  => isset($candidate['order_id']) ? (int)$candidate['order_id'] : 0,
    ];
}

/**
 * Pick the better candidate using chronological priority.
 *
 * @param array $current
 * @param array $incoming
 *
 * @return array{number:int,timestamp:int,provider:string,order_id:int}
 */
function pickBetterLastAssignedCandidate(array $current, array $incoming): array
{
    $current  = normalizeLastAssignedCandidate($current);
    $incoming = normalizeLastAssignedCandidate($incoming);

    if ($incoming['number'] < 1) {
        return $current;
    }

    if ($incoming['timestamp'] > $current['timestamp']) {
        return $incoming;
    }

    if ($incoming['timestamp'] === $current['timestamp']) {
        if ($incoming['number'] > $current['number']) {
            return $incoming;
        }

        if ($incoming['number'] === $current['number'] && $incoming['order_id'] > $current['order_id']) {
            return $incoming;
        }
    }

    return $current;
}

/**
 * Resolve a comparable timestamp for numeration ordering from an order object.
 *
 * @param mixed $order
 *
 * @return int
 */
function getOrderComparableTimestamp($order): int
{
    if (! is_object($order)) {
        return 0;
    }

    $date = null;
    if (method_exists($order, 'get_date_completed')) {
        $date = $order->get_date_completed();
    }

    $hasValidDate = false;
    if ($date instanceof \DateTimeInterface) {
        $hasValidDate = true;
    } elseif (is_numeric($date)) {
        $hasValidDate = true;
    } elseif (is_string($date) && '' !== trim($date)) {
        $hasValidDate = true;
    }

    if (! $hasValidDate && method_exists($order, 'get_date_created')) {
        $date = $order->get_date_created();
    }

    if ($date instanceof \DateTimeInterface) {
        return (int)$date->getTimestamp();
    }

    if (is_numeric($date)) {
        return (int)$date;
    }

    if (is_string($date) && '' !== trim($date)) {
        $timestamp = strtotime($date);
        if (false !== $timestamp) {
            return (int)$timestamp;
        }
    }

    return 0;
}

/**
 * Build current series context (type/prefix/year token) for next-number alignment.
 *
 * @param string $optionKeyName
 *
 * @return array{numeration_type:string,prefix:string,suffix_year_enabled:bool,reset_year_enabled:bool,year_scope_enabled:bool,suffix_year_format:string,year_token:string}
 */
function getNextNumberSeriesContext(string $optionKeyName): array
{
    return getNextNumberSeriesContextFromOptions($optionKeyName);
}

/**
 * Build current series context (type/prefix/year token) for next-number alignment using a specific options snapshot.
 *
 * @param string     $optionKeyName
 * @param array|null $optionsSnapshot
 *
 * @return array{numeration_type:string,prefix:string,suffix_year_enabled:bool,reset_year_enabled:bool,year_scope_enabled:bool,suffix_year_format:string,year_token:string}
 */
function getNextNumberSeriesContextFromOptions(string $optionKeyName, ?array $optionsSnapshot = null): array
{
    $numerationType = ('number_next_receipt' === $optionKeyName) ? 'receipt' : 'invoice';

    $prefix = (string)getNextNumberSeriesOptionValue("prefix_{$numerationType}_number", '', $optionsSnapshot);
    $prefix = (string)apply_filters('wc_el_inv-next_number_series_prefix', $prefix, $optionKeyName, $numerationType);

    $suffixYearEnabled = ('on' === (string)getNextNumberSeriesOptionValue('suffix_year_invoice_number', 'off', $optionsSnapshot));
    $resetYearEnabled  = ('on' === (string)getNextNumberSeriesOptionValue('reset_numerations_year_change', 'off', $optionsSnapshot));
    $yearScopeEnabled  = $suffixYearEnabled || $resetYearEnabled;
    $suffixYearFormat  = (string)getNextNumberSeriesOptionValue('suffix_year_format_invoice_number', '', $optionsSnapshot);
    if ('' === $suffixYearFormat) {
        $suffixYearFormat = 'Y';
    }

    $yearToken = '';
    if ($yearScopeEnabled) {
        // Suffix-year mode keeps the configured format; yearly reset-only mode scopes by calendar year.
        // Use the site-local year so it matches how the order date year is read at
        // numberSeriesMatchesContext() (WC_DateTime->format()) and at
        // resetNumerationsOnYearChange() (site timezone); otherwise the series year
        // check misfires around New Year for shops not on UTC.
        $yearToken = $suffixYearEnabled ? current_time($suffixYearFormat) : current_time('Y');
    }

    return [
        'numeration_type'     => $numerationType,
        'prefix'              => $prefix,
        'suffix_year_enabled' => $suffixYearEnabled,
        'reset_year_enabled'  => $resetYearEnabled,
        'year_scope_enabled'  => $yearScopeEnabled,
        'suffix_year_format'  => $suffixYearFormat,
        'year_token'          => $yearToken,
    ];
}

/**
 * Read a numeration option either from a raw option snapshot or from persisted options.
 *
 * @param string     $key
 * @param mixed      $default
 * @param array|null $optionsSnapshot
 *
 * @return mixed
 */
function getNextNumberSeriesOptionValue(string $key, $default = '', ?array $optionsSnapshot = null)
{
    if (is_array($optionsSnapshot)) {
        $prefixedKey = OptionPage::$optionKey . $key;
        if (array_key_exists($prefixedKey, $optionsSnapshot)) {
            return $optionsSnapshot[$prefixedKey];
        }
        if (array_key_exists($key, $optionsSnapshot)) {
            return $optionsSnapshot[$key];
        }
    }

    $value = OptionPage::init()->getOptions($key);

    return false === $value ? $default : $value;
}

/**
 * Build a persistent series key for manual numeration resets.
 *
 * @param array $seriesContext
 *
 * @return string
 */
function buildNextNumberSeriesKey(array $seriesContext): string
{
    $numerationType = isset($seriesContext['numeration_type']) ? (string)$seriesContext['numeration_type'] : 'invoice';
    $prefix         = isset($seriesContext['prefix']) ? (string)$seriesContext['prefix'] : '';
    $yearToken      = isset($seriesContext['year_token']) ? (string)$seriesContext['year_token'] : '';

    return implode('|', [$numerationType, $prefix, $yearToken]);
}

/**
 * Return the manual-reset map stored in plugin options.
 *
 * @param array|null $optionsSnapshot
 *
 * @return array
 */
function getManualNumerationResetSeriesMap(?array $optionsSnapshot = null): array
{
    $resets = getNextNumberSeriesOptionValue('manual_numeration_resets', [], $optionsSnapshot);

    return is_array($resets) ? $resets : [];
}

/**
 * Return the active manual-reset boundary for the requested series.
 *
 * @param string     $optionKeyName
 * @param array|null $optionsSnapshot
 * @param array|null $seriesContext
 *
 * @return array
 */
function getNextNumberSeriesResetBoundary(string $optionKeyName, ?array $optionsSnapshot = null, ?array $seriesContext = null): array
{
    if (null === $seriesContext) {
        $seriesContext = getNextNumberSeriesContextFromOptions($optionKeyName, $optionsSnapshot);
    }

    $seriesKey = buildNextNumberSeriesKey($seriesContext);
    $resets    = getManualNumerationResetSeriesMap($optionsSnapshot);
    $boundary  = isset($resets[$seriesKey]) && is_array($resets[$seriesKey]) ? $resets[$seriesKey] : [];

    $boundary = array_merge([
        'series_key'       => $seriesKey,
        'segment_id'       => '',
        'numeration_type'  => (string)$seriesContext['numeration_type'],
        'prefix'           => (string)$seriesContext['prefix'],
        'year_token'       => (string)$seriesContext['year_token'],
        'start_from'       => 0,
        'reset_at'         => 0,
        'reset_by_user_id' => 0,
    ], $boundary);

    return (array)apply_filters('wc_el_inv-next_number_series_reset_boundary', $boundary, $optionKeyName, $seriesContext);
}

/**
 * Persist a manual numeration reset for the active series into an option snapshot.
 *
 * @param string     $optionKeyName
 * @param int        $startFrom
 * @param array      $optionsSnapshot
 * @param int|null   $timestamp
 * @param int|null   $userId
 *
 * @return array
 */
function registerManualNumerationResetForSeries(
    string $optionKeyName,
    int $startFrom,
    array $optionsSnapshot,
    ?int $timestamp = null,
    ?int $userId = null
): array {
    $seriesContext = getNextNumberSeriesContextFromOptions($optionKeyName, $optionsSnapshot);
    $seriesKey     = buildNextNumberSeriesKey($seriesContext);
    $resets        = getManualNumerationResetSeriesMap($optionsSnapshot);
    $timestamp     = $timestamp ?: time();
    $userId        = null === $userId ? (function_exists('get_current_user_id') ? (int)get_current_user_id() : 0) : $userId;

    $resets[$seriesKey] = [
        'series_key'       => $seriesKey,
        'segment_id'       => $seriesKey . '|' . $timestamp,
        'numeration_type'  => (string)$seriesContext['numeration_type'],
        'prefix'           => (string)$seriesContext['prefix'],
        'year_token'       => (string)$seriesContext['year_token'],
        'start_from'       => max(1, (int)$startFrom),
        'reset_at'         => (int)$timestamp,
        'reset_by_user_id' => (int)$userId,
    ];

    $optionsSnapshot[OptionPage::$optionKey . 'manual_numeration_resets'] = $resets;

    return $optionsSnapshot;
}

/**
 * Return the order meta key used to tag the active numeration segment.
 *
 * @param string $optionKeyName
 *
 * @return string
 */
function getNextNumberSeriesSegmentMetaKey(string $optionKeyName): string
{
    return ('number_next_receipt' === $optionKeyName) ? '_receipt_numeration_segment_id' : '_invoice_numeration_segment_id';
}

/**
 * Check whether a candidate timestamp belongs to the active reset segment.
 *
 * @param int   $timestamp
 * @param array $boundary
 *
 * @return bool
 */
function isTimestampInsideNextNumberResetBoundary(int $timestamp, array $boundary): bool
{
    $resetAt = isset($boundary['reset_at']) ? (int)$boundary['reset_at'] : 0;
    if ($resetAt < 1) {
        return true;
    }

    return $timestamp >= $resetAt;
}

/**
 * Check whether an order belongs to the currently active numeration reset segment.
 *
 * @param mixed  $order
 * @param string $optionKeyName
 * @param array  $boundary
 * @param int    $fallbackTimestamp
 *
 * @return bool
 */
function isOrderInsideNextNumberResetBoundary($order, string $optionKeyName, array $boundary, int $fallbackTimestamp = 0): bool
{
    if (empty($boundary['segment_id'])) {
        return isTimestampInsideNextNumberResetBoundary($fallbackTimestamp, $boundary);
    }

    if (! is_object($order) || ! method_exists($order, 'get_meta')) {
        return false;
    }

    $segmentMetaKey = getNextNumberSeriesSegmentMetaKey($optionKeyName);
    $segmentId      = (string)$order->get_meta($segmentMetaKey);

    return '' !== $segmentId && $segmentId === (string)$boundary['segment_id'];
}

/**
 * Remove candidates that belong to a pre-reset segment.
 *
 * @param array $candidate
 * @param array $boundary
 *
 * @return array{number:int,timestamp:int,provider:string,order_id:int}
 */
function applyNextNumberResetBoundaryToCandidate(array $candidate, array $boundary): array
{
    $candidate = normalizeLastAssignedCandidate($candidate);
    if (! empty($boundary['segment_id']) && '' === (string)$candidate['provider']) {
        return $candidate;
    }
    if (! isTimestampInsideNextNumberResetBoundary((int)$candidate['timestamp'], $boundary)) {
        return [
            'number'    => 0,
            'timestamp' => 0,
            'provider'  => '',
            'order_id'  => 0,
        ];
    }

    return $candidate;
}

/**
 * Tag an order with the active numeration segment when a manual reset is in effect.
 *
 * @param mixed  $order
 * @param string $optionKeyName
 *
 * @return void
 */
function assignOrderToActiveNumerationSegment($order, string $optionKeyName): void
{
    if (! is_object($order) || ! method_exists($order, 'update_meta_data')) {
        return;
    }

    $boundary = getNextNumberSeriesResetBoundary($optionKeyName);
    if (empty($boundary['segment_id'])) {
        return;
    }

    $order->update_meta_data(getNextNumberSeriesSegmentMetaKey($optionKeyName), (string)$boundary['segment_id']);
}

/**
 * Check whether an order belongs to the active next-number series.
 *
 * @param mixed $order
 * @param array $seriesContext
 *
 * @return bool
 */
function isOrderInNextNumberSeries($order, array $seriesContext): bool
{
    if (! is_object($order)) {
        return false;
    }

    $formattedPrefix = '';
    if (
        method_exists($order, 'get_meta')
        &&
        method_exists($order, 'get_type')
        &&
        method_exists($order, 'get_id')
    ) {
        $formatted = (string)$order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}");
        if ('' === $formatted) {
            $formatted = (string)$order->get_meta("shop_order_formatted_number_{$order->get_id()}");
        }
        if (preg_match('/^\D*/u', $formatted, $matches)) {
            $formattedPrefix = (string)$matches[0];
        }
    }

    if ((string)$seriesContext['prefix'] !== $formattedPrefix) {
        return false;
    }

    if (! empty($seriesContext['year_scope_enabled'])) {
        $seriesYear = '';
        $date       = null;
        if (method_exists($order, 'get_date_completed')) {
            $date = $order->get_date_completed();
        }
        if (! $date && method_exists($order, 'get_date_created')) {
            $date = $order->get_date_created();
        }
        if ($date instanceof \DateTimeInterface) {
            $seriesYear = ! empty($seriesContext['suffix_year_enabled']) ?
                $date->format((string)$seriesContext['suffix_year_format']) :
                $date->format('Y');
        }
        if ($seriesYear !== (string)$seriesContext['year_token']) {
            return false;
        }
    }

    return true;
}

/**
 * removeDuplicateMeta
 *
 * remove duplicate invoice meta key
 *
 * @param $orderID
 *
 * @return array|false
 */
function removeDuplicateMeta($orderID)
{
    $order = wc_get_order($orderID);
    if (! $order) {
        return false;
    }

    $numberInvoice = $order->get_meta('order_number_invoice');

    if (! empty($numberInvoice)) {
        return false;
    }

    $meta_keys = [
        'nature_rc',
        'ref_norm_rc',
        'order_number_invoice',
        "shop_order_formatted_number_{$orderID}",
    ];

    $removed = [];

    $all_meta = $order->get_meta_data();
    foreach ($meta_keys as $meta_key) {
        $values = [];
        foreach ($all_meta as $meta) {
            if ($meta->key === $meta_key) {
                $values[] = $meta->value;
            }
        }

        if (count($values) > 1) {
            $to_keep = array_filter($values);
            $to_keep = end($to_keep);

            foreach ($all_meta as $meta) {
                if ($meta->key === $meta_key) {
                    $removed[] = $meta_key;
                    $order->delete_meta_data($meta_key);
                }
            }

            if ($to_keep) {
                $order->update_meta_data($meta_key, $to_keep);
            }
        }
    }

    $order->save();
    if (! empty($removed)) {
        \WcElectronInvoice\Functions\log('removeDuplicateMeta: ' . implode(', ', $removed));

        return $removed;
    }

    return false;
}

/**
 * Set invoice number on order completed
 *
 * @param $orderID
 * @param $from
 * @param $to
 *
 * @since 1.0.0
 *
 */
function setInvoiceNumberOnOrderCompleted($orderID, $from, $to)
{
    // Check if order exist.
    $order        = wc_get_order($orderID);
    $wcOrderClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');
    if (! $order instanceof $wcOrderClass) {
        return;
    }

    /**
     * Filters hook status check
     */
    $status1Check = apply_filters('wc_el_inv-set_invoice_number_status1_check', 'completed');
    $status2Check = apply_filters('wc_el_inv-set_invoice_number_status2_check', 'processing');

    if (($status1Check === $from)
        ||
        (
            $status1Check !== $to
            &&
            $status2Check !== $to
        )
    ) {
        return;
    }

    // Disable invoice order whit total zero
    if (disableInvoiceOnOrderTotalZero($order)) {
        return;
    }

    if (true === apply_filters('wc_el_inv-disabled_set_invoice_number', false, $order, $order->get_payment_method())) {
        return;
    }

    $checkSent = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $orderID);
    // Numeration type
    $numerationType = $order->get_meta('_billing_choice_type') ?: 'invoice';

    // Hook for change next numeration type option
    $numerationType = apply_filters('wc_el_inv-invoice_number_numeration_type', $numerationType, $order);

    if (($from !== $to)) {
        // Order invoice number
        $orderInvoiceNumber = $order->get_meta('order_number_invoice') ?? null;
        if (! $orderInvoiceNumber) {
            $recoveredNumber = recoverOrderInvoiceNumberFromFormatted($order, $numerationType);
            if ($recoveredNumber > 0) {
                $order->update_meta_data('order_number_invoice', $recoveredNumber);
                setFormattedInvoiceNumber($order, $numerationType, true);
                $order->save();
                $orderInvoiceNumber = $recoveredNumber;
            }
        }
        if (! $orderInvoiceNumber) {
            // Get next invoice number option.
            $invoiceNumber = (int)getNextInvoiceNumber("number_next_{$numerationType}");
        } else {
            $invoiceNumber = (int)$orderInvoiceNumber;
        }

        if (! $invoiceNumber) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
            error_log("[WcElectronInvoice] Unable to assign invoice number for order #{$orderID} with numeration type {$numerationType}");

            return;
        }

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-invoice_number_next_numeration_type', $numerationType, $order);

        if (! $orderInvoiceNumber) {
            // Set invoice number for order.
            $order->update_meta_data('order_number_invoice', $invoiceNumber);
            assignOrderToActiveNumerationSegment($order, "number_next_{$numerationType}");
            // Set formatted number
            setFormattedInvoiceNumber($order, $numerationType, true);
        }

        // Fix formatted number (contain order number)
        $numberFormatted = $order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}") ?: null;
        if ($numberFormatted && ! containsNumber($numberFormatted, $invoiceNumber)) {
            // Set invoice number for order.
            $order->update_meta_data('order_number_invoice', $invoiceNumber);
            assignOrderToActiveNumerationSegment($order, "number_next_{$numerationType}");
            // Set formatted number
            setFormattedInvoiceNumber($order, $numerationType, true);
        }

        // If order/invoice sent on processing status, update completed date with created date
        $processingDate = $order->get_meta('_date_processing_set');
        if ('sent' === $checkSent && 'processing' === $from && 'completed' === $to) {
            if (is_null($processingDate) || $processingDate === '') {
                $processingDate = current_time('mysql');
                $order->update_meta_data('_date_processing_set', $processingDate);
            }
            if ($processingDate) {
                $order->set_date_completed($processingDate);
            }
        }

        // Save
        $order->save();

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime('now');
            $date->setTimezone($timeZone);

            if (! $processingDate) {
                $wcDate = new \WC_DateTime($date->format('Y-m-d H:i:s'), $timeZone);
                $order->set_date_completed($wcDate);
                $order->save();
            }

            if (isset($checkSent) && '' === $checkSent) {
                // Set invoice sent data
                $order->update_meta_data('_invoice_sent', 'no_sent');
                $order->update_meta_data('_invoice_sent_timestamp', $date->getTimestamp());
            }

            // Save
            $order->save();
        } catch (\Exception $data_Exception) {
            echo esc_html('setInvoiceNumberOnOrderCompleted: ' . $data_Exception->getMessage()) . "\n";
            die();
        }
    }
}

/**
 * Set invoice number on order auto completed
 *
 * @param $orderID
 *
 * @since 1.0.0
 *
 */
function setInvoiceNumberOnOrderAutoCompleted($orderID)
{
    $order        = wc_get_order($orderID);
    $wcOrderClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');
    // Check if order exist.
    if (! $order instanceof $wcOrderClass) {
        return;
    }

    // Disable invoice order whit total zero
    if (disableInvoiceOnOrderTotalZero($order)) {
        return;
    }

    if (true === apply_filters('wc_el_inv-disabled_set_invoice_number', false, $order, $order->get_payment_method())) {
        return;
    }

    /**
     * Filters hook status check
     */
    $status1Check = apply_filters('wc_el_inv-set_invoice_number_status1_check', 'completed');
    $status2Check = apply_filters('wc_el_inv-set_invoice_number_status2_check', 'processing');

    // Check status.
    if ($status1Check === $order->get_status() || $status2Check === $order->get_status()) {
        $checkSent = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $order->get_id());
        // Numeration type
        $numerationType = $order->get_meta('_billing_choice_type') ?: 'invoice';

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-invoice_number_numeration_type', $numerationType, $order);

        // Order invoice number
        $orderInvoiceNumber = $order->get_meta('order_number_invoice');
        if (! $orderInvoiceNumber) {
            $recoveredNumber = recoverOrderInvoiceNumberFromFormatted($order, $numerationType);
            if ($recoveredNumber > 0) {
                $order->update_meta_data('order_number_invoice', $recoveredNumber);
                setFormattedInvoiceNumber($order, $numerationType, true);
                $order->save();
                $orderInvoiceNumber = $recoveredNumber;
            }
        }
        if (! $orderInvoiceNumber) {
            // Get next invoice number option.
            $invoiceNumber = (int)getNextInvoiceNumber("number_next_{$numerationType}");
        } else {
            $invoiceNumber = (int)$orderInvoiceNumber;
        }
        if ($invoiceNumber <= 0) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
            error_log("[WcElectronInvoice] Unable to assign invoice number for order #{$orderID} with numeration type {$numerationType}");

            return;
        }

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-invoice_number_next_numeration_type', $numerationType, $order);

        if (! $orderInvoiceNumber) {
            // Set invoice number for order.
            $order->update_meta_data('order_number_invoice', $invoiceNumber);
            assignOrderToActiveNumerationSegment($order, "number_next_{$numerationType}");
            // Set formatted number
            setFormattedInvoiceNumber($order, $numerationType, true);

            // Save
            $order->save();
        }

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime('now');
            $date->setTimezone($timeZone);

            if (isset($checkSent) && '' === $checkSent) {
                // Set invoice sent data
                $order->update_meta_data('_invoice_sent', 'no_sent');
                $order->update_meta_data('_invoice_sent_timestamp', $date->getTimestamp());
            }

            // If order/invoice sent on processing status, update completed date with created date
            if ('sent' === $checkSent && 'processing' === $order->get_status()) {
                $processingDate = $order->get_meta('_date_processing_set');
                if (is_null($processingDate) || $processingDate === '') {
                    $processingDate = current_time('mysql');
                    $order->update_meta_data('_date_processing_set', $processingDate);
                    $order->save();
                }
                if ($processingDate) {
                    $order->set_date_completed($processingDate);
                }
            } else {
                // Save date completed
                $wcDate = new \WC_DateTime($date->format('Y-m-d H:i:s'), $timeZone);
                $order->set_date_completed($wcDate);
            }

            // Save
            $order->save();
        } catch (\Exception $data_Exception) {

        }
    }
}

/**
 * Set invoice number on order refund
 *
 * NB: For credit notes, no competition conflict can occur as they are generated manually from within the order.
 *
 * @param $refundID
 *
 * @since 1.0.0
 *
 */
function setInvoiceNumberOnOrderRefund($refundID)
{
    $refund = wc_get_order($refundID);
    $order  = wc_get_order($refund->get_parent_id());

    // Disable invoice order whit total zero
    if (disableInvoiceOnOrderTotalZero($order)) {
        return;
    }

    if (true === apply_filters('wc_el_inv-disabled_set_refund_number_invoice', false, $order,
            $order->get_payment_method())) {
        return;
    }

    $checkOrderSent     = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $order->get_id());
    $wcOrderRefundClass = \WcElectronInvoice\Functions\wcOrderClassName($refund, '\WC_Order_Refund');

    if ($refund instanceof $wcOrderRefundClass) {
        // Get next invoice number option.
        $options = OptionPage::init();
        // Type Credit note invoice
        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-credit_note_numeration_type', 'credit_note', $order);

        $defaultCreditNoteNumber    = $options->getOptions("number_next_{$numerationType}");
        $numerationCreditNoteActive = $options->getOptions("numeration_{$numerationType}_active");

        // Check parent order
        $parentNumerationType = $order->get_meta('_billing_choice_type');
        if ('receipt' === $parentNumerationType) {
            // Hook for change next numeration type option
            $numerationType = apply_filters('wc_el_inv-credit_note_receipt_numeration_type', 'credit_note_receipt',
                $order);
        }

        // Type Credit note receipt
        $numeration                        = $options->getOptions("number_next_{$numerationType}");
        $numerationCreditNoteReceiptActive = $options->getOptions("numeration_{$numerationType}_active");
        $invoiceNumberFallBack             = get_option("number_next_{$numerationType}");

        // Numeration credit note receipt
        if ('on' === $numerationCreditNoteReceiptActive &&
            (int)$numeration > 0 &&
            (int)$invoiceNumberFallBack > (int)$numeration
        ) {
            $numeration = $invoiceNumberFallBack;
        }

        // Numeration credit note invoice
        if ('on' === $numerationCreditNoteActive &&
            ! $numeration && (int)$defaultCreditNoteNumber > 0
        ) {
            $numeration = get_option("number_next_credit_note");
        }

        // Numeration invoice - backwards compatibility
        $usesSharedNumeration = false;
        if (! $numeration ||
            ('on' !== $numerationCreditNoteReceiptActive && 'on' !== $numerationCreditNoteActive)
        ) {
            if ('receipt' === $parentNumerationType) {
                $numeration     = (int)getNextInvoiceNumber('number_next_receipt');
                $numerationType = 'receipt';
            } else {
                $numeration     = (int)getNextInvoiceNumber('number_next_invoice');
                $numerationType = 'invoice';
            }
            $usesSharedNumeration = true;
        }

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-credit_note_number_next_numeration_type', $numerationType, $order);

        if ($numeration <= 0) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
            error_log("[WcElectronInvoice] Unable to assign refund number for refund #{$refundID} with numeration type {$numerationType}");

            return;
        }

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime('now');
            $date->setTimezone($timeZone);

            // Increment invoice number only not total refund
            if (('' === $checkOrderSent || 'sent' === $checkOrderSent) &&
                0.00 <= (abs($order->get_total()) - abs($refund->get_total())) &&
                ! $usesSharedNumeration) {
                // Set next invoice number.
                $number = ($numeration + 1);
                $options->setOption("number_next_{$numerationType}", $number);
                // Set Fallback number is setOption not save (issue)
                update_option("number_next_{$numerationType}", $number);
            }

            // Set invoice number for order.
            $refund->update_meta_data("refund_number_invoice-{$refundID}", $numeration);
            // Set formatted number
            setFormattedInvoiceNumber($refund, $numerationType);

            $refund->update_meta_data("_invoice_sent-{$refundID}", 'no_sent');
            $refund->update_meta_data("_invoice_sent_timestamp", $date->getTimestamp());
            // Save
            $refund->save();
        } catch (\Exception $e) {

        }
    }
}

/**
 * setFormattedInvoiceNumber
 *
 * @param $order
 * @param $numerationType
 *
 * @return false|void
 */
function setFormattedInvoiceNumber($order, $numerationType, $updateNumber = false)
{
    $wcOrderClass       = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');
    $wcOrderRefundClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order_Refund');

    if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
        ! is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund') &&
        ! $order instanceof $wcOrderClass &&
        ! $order instanceof $wcOrderRefundClass
    ) {
        // not extending provider orders nor a woocommerce order
        return false;
    }

    if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
        ! is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
    ) {
        // not extending provider orders, assume this is a woocommerce order
        $order = OrderQuery::instance()->getProviderOrder($order->get_id(), 'woocommerce');
    }

    $formattedNumber = $order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}") ?? null;
    if ($formattedNumber && ! $updateNumber) {
        return apply_filters('wc_el_inv-normalize_formatted_number', $formattedNumber, $order);
    }

    $number = getStoredInvoiceNumberValue($order, (string)$numerationType);
    $resolvedNumerationType = resolveStoredInvoiceNumerationType($order, (string)$numerationType);

    $options = OptionPage::init();
    $digits  = $options->getOptions('number_digits_in_invoice');
    $digits  = isset($digits) && '' !== $digits ? $digits : 2;

    $prefix = $options->getOptions("prefix_{$resolvedNumerationType}_number");
    $prefix = apply_filters("wc_el_inv-formatted_number_prefix_{$resolvedNumerationType}", $prefix, $order);

    $suffix           = $options->getOptions('suffix_invoice_number');
    $suffixYear       = $options->getOptions('suffix_year_invoice_number');
    $suffixYearFormat = $options->getOptions('suffix_year_format_invoice_number') ?: 'Y';
    if ('on' === $suffixYear) {
        if ('shop_order' === $order->get_type()) {
            $created = $order->has_status('completed') ? $order->get_date_completed() : $order->get_date_created();
        } else {
            $created = $order->get_date_created();
        }

        if (! $created instanceof \DateTimeInterface) {
            $created = new \DateTime();
        }

        $suffix = "/" . $created->format($suffixYearFormat);
    } else {
        $suffix = isset($suffix) && '' !== $suffix ? $suffix : '';
    }

    $suffix           = apply_filters('wc_el_inv-formatted_number_suffix_number', $suffix, $order);
    $invNumber        = str_pad((string)max(0, (int)$number), (int)$digits, '0', STR_PAD_LEFT);
    $numberFormatted  = buildFormattedInvoiceNumberValue($order, (string)$numerationType, (int)$number);

    $numberFormatted = apply_filters('wc_el_inv-formatted_number_before_save', $numberFormatted, $invNumber, $prefix,
        $suffix, $order);

    $order->update_meta("{$order->get_type()}_formatted_number_{$order->get_id()}", $numberFormatted);
    $order->save();
}

/**
 * Resolve the raw numeric invoice number stored on the order/refund.
 *
 * @param mixed       $order
 * @param string|null $numerationType
 *
 * @return int
 */
function getStoredInvoiceNumberValue($order, ?string $numerationType = null): int
{
    if (! is_object($order) || ! method_exists($order, 'get_type') || ! method_exists($order, 'get_meta')) {
        return 0;
    }

    $numerationType = sanitize_key((string)$numerationType);

    if (in_array($numerationType, array('credit_note', 'credit_note_receipt'), true) &&
        method_exists($order, 'get_id')) {
        return (int)$order->get_meta("refund_number_invoice-{$order->get_id()}");
    }

    if ('shop_order' === $order->get_type()) {
        return (int)$order->get_meta('order_number_invoice');
    }

    if ('shop_order_refund' === $order->get_type() && method_exists($order, 'get_id')) {
        return (int)$order->get_meta("refund_number_invoice-{$order->get_id()}");
    }

    return 0;
}

/**
 * Normalize numeration type used for stored numbers / formatted prefixes.
 *
 * Credit note prefixes must only be used when the dedicated numeration is
 * enabled and initialized with a positive next number. Otherwise refunds fall
 * back to the base invoice/receipt series.
 *
 * @param mixed  $order
 * @param string $numerationType
 *
 * @return string
 */
function resolveStoredInvoiceNumerationType($order, string $numerationType = ''): string
{
    $numerationType = sanitize_key($numerationType);
    if (! in_array($numerationType, array('credit_note', 'credit_note_receipt'), true)) {
        return $numerationType;
    }

    $options = OptionPage::init();
    $active  = $options->getOptions("numeration_{$numerationType}_active");
    $next    = (int)$options->getOptions("number_next_{$numerationType}");
    if ('on' === $active && $next > 0) {
        return $numerationType;
    }

    if ('credit_note_receipt' === $numerationType) {
        return 'receipt';
    }

    return 'invoice';
}

/**
 * Build the formatted invoice number without persisting it.
 *
 * Returns an empty string when the raw numeric invoice number is missing or invalid.
 *
 * @param mixed    $order
 * @param string   $numerationType
 * @param int|null $number
 *
 * @return string
 */
function buildFormattedInvoiceNumberValue($order, string $numerationType, ?int $number = null): string
{
    if (! is_object($order) || ! method_exists($order, 'get_type') || ! method_exists($order, 'get_meta')) {
        return '';
    }

    $resolvedNumerationType = resolveStoredInvoiceNumerationType($order, $numerationType);

    if (null === $number) {
        $number = getStoredInvoiceNumberValue($order, $numerationType);
    }
    $number = (int)$number;
    if ($number < 1) {
        return '';
    }

    $options = OptionPage::init();

    $digits = $options->getOptions('number_digits_in_invoice');
    $digits = isset($digits) && '' !== $digits ? $digits : 2;

    $prefix = $options->getOptions("prefix_{$resolvedNumerationType}_number");
    $prefix = apply_filters("wc_el_inv-formatted_number_prefix_{$resolvedNumerationType}", $prefix, $order);

    $suffix           = $options->getOptions('suffix_invoice_number');
    $suffixYear       = $options->getOptions('suffix_year_invoice_number');
    $suffixYearFormat = $options->getOptions('suffix_year_format_invoice_number') ?: 'Y';
    if ('on' === $suffixYear) {
        if ('shop_order' === $order->get_type()) {
            $created = $order->has_status('completed') ? $order->get_date_completed() : $order->get_date_created();
        } else {
            $created = $order->get_date_created();
        }

        if (! $created instanceof \DateTimeInterface) {
            $created = new \DateTime();
        }

        $suffix = "/" . $created->format($suffixYearFormat);
    } else {
        $suffix = isset($suffix) && '' !== $suffix ? $suffix : '';
    }

    $suffix    = apply_filters('wc_el_inv-formatted_number_suffix_number', $suffix, $order);
    $invNumber = str_pad((string)$number, (int)$digits, '0', STR_PAD_LEFT);

    return "{$prefix}{$invNumber}{$suffix}";
}

/**
 * Try to recover the raw invoice number from an existing formatted number.
 *
 * @param \WC_Order $order
 * @param string    $numerationType
 *
 * @return int
 */
function recoverOrderInvoiceNumberFromFormatted($order, $numerationType): int
{
    $formattedNumber = $order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}") ?? null;
    if (! $formattedNumber) {
        return 0;
    }

    $normalized = apply_filters('wc_el_inv-normalize_formatted_number', $formattedNumber, $order);
    if (is_numeric($normalized) && (int)$normalized > 0) {
        return (int)$normalized;
    }

    $candidate = (string)$formattedNumber;
    $options   = OptionPage::init();

    $prefix = $options->getOptions("prefix_{$numerationType}_number");
    $prefix = apply_filters("wc_el_inv-formatted_number_prefix_{$numerationType}", $prefix, $order);
    if (is_string($prefix) && '' !== $prefix && 0 === strpos($candidate, $prefix)) {
        $candidate = substr($candidate, strlen($prefix));
    }

    $suffix           = $options->getOptions('suffix_invoice_number');
    $suffixYear       = $options->getOptions('suffix_year_invoice_number');
    $suffixYearFormat = $options->getOptions('suffix_year_format_invoice_number') ?: 'Y';
    if ('on' === $suffixYear) {
        $created = $order->has_status('completed') ? $order->get_date_completed() : $order->get_date_created();
        if (! $created instanceof \DateTimeInterface) {
            $created = new \DateTime();
        }
        $suffix = "/" . $created->format($suffixYearFormat);
    } else {
        $suffix = isset($suffix) && '' !== $suffix ? $suffix : '';
    }
    $suffix = apply_filters('wc_el_inv-formatted_number_suffix_number', $suffix, $order);
    if (is_string($suffix) && '' !== $suffix && substr($candidate, -strlen($suffix)) === $suffix) {
        $candidate = substr($candidate, 0, -strlen($suffix));
    }

    $candidate = trim($candidate);

    if (ctype_digit($candidate) && (int)$candidate > 0) {
        return (int)$candidate;
    }

    return 0;
}

/**
 * setCreditNoteFallBackNumeration
 *
 * @return void
 */
function setCreditNoteFallBackNumeration()
{
    $options                         = \WcElectronInvoice\Admin\Settings\OptionPage::init();
    $creditNoteNumber                = $options->getOptions('number_next_credit_note');
    $creditNoteNumberFallBack        = get_option("number_next_credit_note");
    $creditNoteReceiptNumber         = $options->getOptions('number_next_credit_note_receipt');
    $creditNoteReceiptNumberFallBack = get_option("number_next_credit_note_receipt");

    if (isset($creditNoteNumberFallBack) &&
        isset($creditNoteNumber) &&
        (int)$creditNoteNumber > 0 &&
        (int)$creditNoteNumberFallBack > (int)$creditNoteNumber) {
        $options->setOption("number_next_credit_note", $creditNoteNumberFallBack);
        update_option("number_next_credit_note", $creditNoteNumberFallBack);
    }
    if (isset($creditNoteReceiptNumberFallBack) &&
        isset($creditNoteReceiptNumber) &&
        (int)$creditNoteReceiptNumber > 0 &&
        (int)$creditNoteReceiptNumberFallBack > (int)$creditNoteReceiptNumber) {
        $options->setOption("number_next_credit_note_receipt", $creditNoteReceiptNumberFallBack);
        update_option("number_next_credit_note_receipt", $creditNoteReceiptNumberFallBack);
    }
}

/**
 * Disable invoice on order total zero
 *
 * @param $order
 *
 * @return bool
 */
function disableInvoiceOnOrderTotalZero($order)
{
    $options              = OptionPage::init();
    $disableInvoiceNumber = $options->getOptions('disable_invoice_number_order_zero');

    if ('on' === $disableInvoiceNumber &&
        (is_subclass_of($order, '\WcElectronInvoice\Providers\Order') || $order instanceof \WC_Abstract_Order)
    ) {
        $total = floatval($order->get_total());
        if ($total === 0.00 && 'refunded' !== $order->get_status()) {
            return true;
        }
    }

    return false;
}


/**
 * Evaluate behavior when a DB lock is required for an action.
 *
 * @param bool $lockAcquired
 * @param bool $isBackgroundJob
 *
 * @return array{continue:bool,respond_error:bool,reason:string}
 */
function evaluateLockBusyDecision(bool $lockAcquired, bool $isBackgroundJob): array
{
    if ($lockAcquired) {
        return [
            'continue'      => true,
            'respond_error' => false,
            'reason'        => 'ok',
        ];
    }

    if ($isBackgroundJob) {
        return [
            'continue'      => false,
            'respond_error' => false,
            'reason'        => 'lock_busy_background_skip',
        ];
    }

    return [
        'continue'      => false,
        'respond_error' => true,
        'reason'        => 'lock_busy_foreground_error',
    ];
}

/**
 * Map lock-busy context to normalized error metadata.
 *
 * @param string $channel
 * @param string $action
 *
 * @return array{code:int,message_key:string}
 */
function mapLockBusyError(string $channel, string $action): array
{
    $channel = strtolower(trim($channel));
    $action  = strtolower(trim($action));
    $key     = "{$channel}:{$action}";

    $map = [
        'fic:create_invoice'      => ['code' => 409, 'message_key' => 'action_skipped_create'],
        'fic:send_invoice'        => ['code' => 409, 'message_key' => 'action_skipped_send'],
        'sdi:create_and_send'     => ['code' => 409, 'message_key' => 'action_skipped_send_create'],
        'peppol:create_and_send'  => ['code' => 409, 'message_key' => 'action_skipped_send_create'],
        'ksef:create_and_send'    => ['code' => 409, 'message_key' => 'action_skipped_send_create'],
        'zoho:create_and_send'    => ['code' => 409, 'message_key' => 'action_skipped_send_create'],
        'aruba:upload_invoice'    => ['code' => 409, 'message_key' => 'action_skipped_upload'],
        'sdi_pec:upload_invoice'  => ['code' => 409, 'message_key' => 'action_skipped_upload'],
    ];

    if (isset($map[$key])) {
        return $map[$key];
    }

    return ['code' => 409, 'message_key' => 'action_skipped'];
}

/**
 * Map SDI/PEPPOL native create/send precondition reason to normalized metadata.
 *
 * @param string $channel
 * @param string $reason
 *
 * @return array{code:int,message_key:string}
 */
function mapNativeCreateAndSendPreconditionError(string $channel, string $reason): array
{
    $channel = strtolower(trim($channel));
    $reason  = strtolower(trim($reason));

    $map = [
        'channel_mismatch'     => ['code' => 422, 'message_key' => 'action_not_allowed_channel'],
        'integration_inactive' => ['code' => 422, 'message_key' => 'action_not_allowed'],
        'action_invalid'       => ['code' => 422, 'message_key' => 'action_not_valid'],
        'uuid_already_exists'  => ['code' => 422, 'message_key' => 'uuid_exists'],
        'response_uuid_missing' => ['code' => 422, 'message_key' => 'response_uuid_missing'],
    ];

    if ('sdi' !== $channel && 'peppol' !== $channel && 'ksef' !== $channel && 'zoho' !== $channel) {
        return ['code' => 422, 'message_key' => 'action_not_allowed'];
    }

    if (isset($map[$reason])) {
        return $map[$reason];
    }

    return ['code' => 422, 'message_key' => 'action_not_allowed'];
}



/**
 * Build integration metadata for native create/send XML generation.
 *
 * @param string $channel
 *
 * @return array<string,mixed>
 */
function buildNativeCreateIntegrationMeta(string $channel): array
{
    $channel = strtolower(trim($channel));

    if ('sdi' === $channel) {
        return [
            'integration' => [
                'use'    => 'sdi-via-pop',
                'action' => 'create',
            ],
        ];
    }

    if ('peppol' === $channel) {
        return [
            'integration' => [
                'use'    => 'peppol-via-pop',
                'action' => 'create',
            ],
        ];
    }

    if ('ksef' === $channel) {
        return [
            'integration' => [
                'use'    => 'ksef-via-pop',
                'action' => 'create',
            ],
        ];
    }

    if ('zoho' === $channel) {
        return [
            'integration' => [
                'use'    => 'zoho-via-pop',
                'action' => 'create',
            ],
        ];
    }

    return [];
}

/**
 * Check if current execution mode is a background one.
 *
 * @param string|null $mode
 * @param array       $backgroundModes
 *
 * @return bool
 */
function isBackgroundExecutionMode(?string $mode, array $backgroundModes = ['cronjob', 'feCronJobUploadRequest']): bool
{
    if (! is_string($mode) || '' === $mode) {
        return false;
    }

    return in_array($mode, $backgroundModes, true);
}

/**
 * Normalize meta/option values to boolean consistently.
 *
 * @param mixed $value
 *
 * @return bool
 */
function normalizeBooleanMeta($value): bool
{
    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
}

/**
 * Resolve integration document type from order type.
 *
 * @param string $orderType
 *
 * @return string
 */
function resolveDocumentTypeFromOrderType(string $orderType): string
{
    return 'shop_order' === $orderType ? 'invoice' : 'credit_note';
}

/**
 * Check if current execution should return immediate (foreground) errors.
 *
 * @param string|null $mode
 * @param array       $backgroundModes
 *
 * @return bool
 */
function shouldRespondWithImmediateError(
    ?string $mode,
    array $backgroundModes = ['cronjob', 'feCronJobUploadRequest']
): bool {
    return ! isBackgroundExecutionMode($mode, $backgroundModes);
}

/**
 * Build UUID meta key for native integrations.
 *
 * @param string $channelPrefix
 * @param string $documentType
 *
 * @return string
 */
function buildUuidMetaKey(string $channelPrefix, string $documentType): string
{
    $channelPrefix = trim($channelPrefix);
    $documentType  = trim($documentType);

    return "{$channelPrefix}-{$documentType}_uuid";
}

/**
 * Build notifications meta key for native integrations.
 *
 * @param string $channelPrefix
 * @param string $documentType
 *
 * @return string
 */
function buildNotificationsMetaKey(string $channelPrefix, string $documentType): string
{
    $channelPrefix = trim($channelPrefix);
    $documentType  = trim($documentType);

    return "{$channelPrefix}-{$documentType}_notifications";
}

/**
 * Build validation errors meta key for native integrations.
 *
 * Writer and reader must share this key, otherwise the errors of a credit note
 * are stored under the invoice key and never shown (#227).
 *
 * @param string $channelPrefix
 * @param string $documentType
 *
 * @return string
 */
function buildValidationErrorsMetaKey(string $channelPrefix, string $documentType): string
{
    $channelPrefix = trim($channelPrefix);
    $documentType  = trim($documentType);

    return "{$channelPrefix}-{$documentType}_validation_errors";
}

/**
 * Build KSeF reference number meta key for native integrations.
 *
 * @param string $channelPrefix
 * @param string $documentType
 *
 * @return string
 */
function buildKsefReferenceMetaKey(string $channelPrefix, string $documentType): string
{
    $channelPrefix = trim($channelPrefix);
    $documentType  = trim($documentType);

    return "{$channelPrefix}-{$documentType}_ksef_reference";
}

/**
 * Build meta key used to mark native timeout pending verification.
 *
 * @return string
 */
function buildNativeTimeoutPendingMetaKey(): string
{
    return '_native_timeout_pending_verification';
}

/**
 * Build meta key for native timeout pending channel.
 *
 * @return string
 */
function buildNativeTimeoutPendingChannelMetaKey(): string
{
    return '_native_timeout_pending_channel';
}

/**
 * Build meta key for native timeout pending timestamp.
 *
 * @return string
 */
function buildNativeTimeoutPendingTimestampMetaKey(): string
{
    return '_native_timeout_pending_at';
}

/**
 * Build meta key for native timeout pending document type.
 *
 * @return string
 */
function buildNativeTimeoutPendingDocumentTypeMetaKey(): string
{
    return '_native_timeout_pending_document_type';
}

/**
 * Resolve native channel meta prefix from logical channel name.
 *
 * @param string $channel
 *
 * @return string
 */
function resolveNativeChannelPrefix(string $channel): string
{
    $channel = strtolower(trim($channel));
    if ('sdi' === $channel) {
        return 'sdi_pop';
    }
    if ('peppol' === $channel) {
        return 'peppol_pop';
    }

    if ('ksef' === $channel) {
        return 'ksef_pop';
    }

    if ('zoho' === $channel) {
        return 'zoho_pop';
    }

    return '';
}

/**
 * Detect timeout-like failures in mixed error payloads (string/array/object).
 *
 * @param mixed $value
 *
 * @return bool
 */
function isLikelyTimeoutError($value): bool
{
    if (is_string($value)) {
        $haystack = strtolower($value);
        $needles  = [
            'timed out',
            'timeout',
            'curl error 28',
            'operation timed out',
            'connection timed out',
            'http request failed',
        ];

        foreach ($needles as $needle) {
            if (false !== strpos($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    if (is_array($value) || is_object($value)) {
        // Every caller (InvoiceApi/KsefApi/ZohoApi/PeppolApi) runs from a wp_ajax_ or WP-Cron
        // handler, always well after wp_json_encode() is loaded.
        $encoded = wp_json_encode($value);
        if (is_string($encoded) && '' !== $encoded) {
            return isLikelyTimeoutError($encoded);
        }
    }

    return false;
}

/**
 * Extract readable native integration error detail from mixed raw payloads.
 *
 * @param mixed $raw
 *
 * @return string
 */
function extractNativeErrorDetail($raw): string
{
    $status = '';
    $detail = '';
    $title  = '';
    $msg    = '';

    if (is_object($raw)) {
        $status = isset($raw->code) ? (string)$raw->code : '';
        $msg    = isset($raw->message) && is_string($raw->message) ? trim($raw->message) : '';

        if (isset($raw->data) && is_object($raw->data)) {
            $status = '' !== $status ? $status : (isset($raw->data->status) ? (string)$raw->data->status : '');
            $detail = isset($raw->data->detail) && is_string($raw->data->detail) ? trim($raw->data->detail) : '';
            $title  = isset($raw->data->title) && is_string($raw->data->title) ? trim($raw->data->title) : '';
        }
    } elseif (is_array($raw)) {
        $status = isset($raw['code']) ? (string)$raw['code'] : '';
        $msg    = isset($raw['message']) && is_string($raw['message']) ? trim($raw['message']) : '';

        if (isset($raw['data']) && is_array($raw['data'])) {
            $status = '' !== $status ? $status : (isset($raw['data']['status']) ? (string)$raw['data']['status'] : '');
            $detail = isset($raw['data']['detail']) && is_string($raw['data']['detail']) ? trim($raw['data']['detail']) : '';
            $title  = isset($raw['data']['title']) && is_string($raw['data']['title']) ? trim($raw['data']['title']) : '';
        }
    }

    $genericMessages = [
        'risposta non valida',
        'invalid response',
        'an error occurred',
    ];

    $msgLower   = strtolower($msg);
    $titleLower = strtolower($title);
    foreach ($genericMessages as $genericMessage) {
        if ($msgLower === $genericMessage) {
            $msg = '';
        }
        if ($titleLower === $genericMessage) {
            $title = '';
        }
    }

    $bestText = $detail ?: ($msg ?: $title);
    if ('' === $bestText) {
        return '';
    }

    return '' !== $status ? "[{$status}] {$bestText}" : $bestText;
}

/**
 * Safely decode JSON from mixed payloads.
 *
 * @param mixed $raw
 * @param bool  $assoc
 *
 * @return array{ok:bool,data:mixed,error:string}
 */
function safeJsonDecode($raw, bool $assoc = false): array
{
    if (! is_string($raw)) {
        return [
            'ok'    => false,
            'data'  => null,
            'error' => 'json_decode_input_not_string',
        ];
    }

    $trimmed = trim($raw);
    if ('' === $trimmed) {
        return [
            'ok'    => false,
            'data'  => null,
            'error' => 'json_decode_input_empty',
        ];
    }

    $decoded = json_decode($raw, $assoc);
    if (JSON_ERROR_NONE !== json_last_error()) {
        return [
            'ok'    => false,
            'data'  => null,
            'error' => json_last_error_msg(),
        ];
    }

    return [
        'ok'    => true,
        'data'  => $decoded,
        'error' => '',
    ];
}

/**
 * Prefix native integration messages with channel label.
 *
 * @param string $channel
 * @param string $message
 *
 * @return string
 */
function prefixNativeFlowMessage(string $channel, string $message): string
{
    $channel = strtolower(trim($channel));
    $prefix  = 'NATIVE';
    if ('sdi' === $channel) {
        $prefix = 'SDI';
    } elseif ('peppol' === $channel) {
        $prefix = 'PEPPOL';
    } elseif ('zoho' === $channel) {
        $prefix = 'ZOHO';
    } elseif ('ksef' === $channel) {
        $prefix = 'KSEF';
    }

    return sprintf('%s: %s', $prefix, trim($message));
}

/**
 * Minimal consistency check for marking invoice as sent using a UUID.
 *
 * @param mixed $uuid
 *
 * @return bool
 */
function canMarkInvoiceSentWithUuid($uuid): bool
{
    return is_string($uuid) && '' !== trim($uuid);
}

/**
 * Minimal consistency check for marking invoice as sent using an upload filename.
 *
 * @param mixed $uploadFileName
 *
 * @return bool
 */
function canMarkInvoiceSentWithUploadFileName($uploadFileName): bool
{
    return is_string($uploadFileName) && '' !== trim($uploadFileName);
}

/**
 * resetNumerationsOnYearChange
 *
 * @return void
 */
function resetNumerationsOnYearChange()
{
    // Only a ticked box resets. A box never ticked is not saved at all (false) and counts as off (#511).
    $resetEnabled = 'on' === OptionPage::init()->getOptions("reset_numerations_year_change");

    try {
        $timeZone = new TimeZone();
        $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
        $now      = new \DateTime('now');
        $now->setTimezone($timeZone);

        $currentYear = get_option('wc_el_inv-current_year');
        if (! $currentYear) {
            update_option('wc_el_inv-current_year', $now->format('Y'));

            return;
        }

        if ((int)$currentYear < (int)$now->format('Y')) {
            if ($resetEnabled) {
                $receiptNumberOption           = (int)OptionPage::init()->getOptions("number_next_receipt");
                $creditNoteNumberOption        = (int)OptionPage::init()->getOptions("number_next_credit_note");
                $creditNoteReceiptNumberOption = (int)OptionPage::init()->getOptions("number_next_credit_note_receipt");
                // Reset invoice
                OptionPage::init()->setOption('number_next_invoice', 1);
                // Reset receipt
                if (0 < $receiptNumberOption) {
                    OptionPage::init()->setOption('number_next_receipt', 1);
                }
                // Reset credit note invoice
                if (0 < $creditNoteNumberOption) {
                    OptionPage::init()->setOption('number_next_credit_note', 1);
                    update_option('number_next_credit_note', 1);
                }
                // Reset credit note receipt
                if (0 < $creditNoteReceiptNumberOption) {
                    OptionPage::init()->setOption('number_next_credit_note_receipt', 1);
                    update_option('number_next_credit_note_receipt', 1);
                }
            }

            // The year is followed with the box off too: ticking it later does not reset in the middle of the year.
            update_option('wc_el_inv-current_year', $now->format('Y'));
        }
    } catch (\Exception $e) {
        log('Error to resetNumerationsOnYearChange: ' . $e->getMessage());
    }
}

/**
 * setNextNumber
 * Check and set the next number
 *
 * @return void
 */
function setNextNumber()
{
    $options    = \WcElectronInvoice\Admin\Settings\OptionPage::init();
    $nextNumber = $options->getOptions('number_next_invoice');
    if (! $nextNumber || (int)$nextNumber < 1) {
        $options->setOption('number_next_invoice', 1);
    }
}

/**
 * checkAndUpdateFormattedNumber
 *
 * @param $order
 *
 * @return void
 */
function checkAndUpdateFormattedNumber($order)
{
    try {
        // Numeration type
        $numerationType  = $order->get_billing_choice_type() ?: 'invoice';
        $formattedNumber = $order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}") ?? null;
        $invoiceNumber   = $order->get_order_number_invoice();

        if ('shop_order_refund' === $order->get_type()) {
            $parentOrder    = OrderQuery::instance()->getProviderOrder($order->get_parent_id(), $order->get_provider());
            $numerationType = $parentOrder->get_billing_choice_type();
            $invoiceNumber  = $order->get_meta("refund_number_invoice-{$order->get_id()}");
            if ('receipt' === $numerationType) {
                $numerationType = 'credit_note_receipt';
            } else {
                $numerationType = 'credit_note';
            }
        }

        // Check if the invoice number has been saved correctly in the formatted number.
        if (! containsNumber($formattedNumber, $invoiceNumber)) {
            // Update formatted
            setFormattedInvoiceNumber($order, $numerationType, true);
        }
    } catch (\Exception $e) {
        /* --- */
    }
}

/**
 * Whether the invoice built from an order shows the refunds of that order (#386).
 *
 * An invoice not yet sent is still the order: a refund made before sending corrects it, so its lines and total follow
 * the refund. Once the invoice is sent, or marked as sent, it never changes: the refund belongs to its credit note.
 * A credit note is built from its own refund, never from this rule.
 *
 * @param string $orderType Document type: shop_order or shop_order_refund.
 * @param string $sentState Invoice sent state of the order: sent or no_sent.
 *
 * @return bool
 * @since 7.2.2
 */
function invoiceReflectsRefunds(string $orderType, string $sentState): bool
{
    return 'shop_order' === $orderType && 'sent' !== $sentState;
}

/**
 * A product line of the invoice without the refunded part (#386).
 *
 * Takes the line as the order holds it (quantity, subtotal, total and tax before any refund) and what was refunded
 * for that line, and gives the line as it stays after the refund: the quantity and amounts go down, never below
 * zero. A line refunded in full ends with quantity zero, which the document skips. The subtotal follows the
 * quantity so a discount keeps its rate; for a refund of an amount without quantity it follows the amount.
 *
 * @param array $item          Line as the order holds it.
 * @param float $refundedQty   Quantity refunded for the line (positive).
 * @param float $refundedTotal Amount refunded for the line, without tax (positive).
 * @param float $refundedTax   Tax refunded for the line (positive).
 *
 * @return array
 * @since 7.2.2
 */
function invoiceLineNetOfRefund(array $item, float $refundedQty, float $refundedTotal, float $refundedTax): array
{
    $quantity = (float)($item['quantity'] ?? 0);
    if ($quantity <= 0.0 || (0.0 === $refundedQty && 0.0 === $refundedTotal && 0.0 === $refundedTax)) {
        return $item;
    }

    $subtotal = (float)($item['subtotal'] ?? 0);
    $total    = (float)($item['total'] ?? 0);
    $totalTax = (float)($item['total_tax'] ?? 0);

    $netQuantity = max(0.0, $quantity - $refundedQty);
    if (0.0 === $netQuantity) {
        $netSubtotal = $netTotal = $netTax = 0.0;
    } else {
        $netTotal    = max(0.0, round($total - $refundedTotal, 2));
        $netTax      = max(0.0, round($totalTax - $refundedTax, 2));
        $netSubtotal = $refundedQty > 0.0
            ? round($subtotal * $netQuantity / $quantity, 2)
            : max(0.0, round($subtotal - $refundedTotal, 2));
    }

    $item['quantity']  = $netQuantity;
    $item['subtotal']  = $netSubtotal;
    $item['total']     = $netTotal;
    $item['total_tax'] = $netTax;

    return $item;
}

/**
 * What the refunds of an order took back from one of its lines (#386).
 *
 * @param mixed  $wcOrder WooCommerce order (anything with get_refunds() that returns refunds with get_items()).
 * @param int    $itemId  Id of the order line.
 * @param string $type    Kind of line: line_item for a product, fee for a fee.
 *
 * @return array{qty: float, total: float, tax: float} All positive; zero when the line was never refunded.
 * @since 7.2.2
 */
function refundedFiguresForOrderItem($wcOrder, int $itemId, string $type = 'line_item'): array
{
    $figures = ['qty' => 0.0, 'total' => 0.0, 'tax' => 0.0];
    if (! is_object($wcOrder) || ! method_exists($wcOrder, 'get_refunds')) {
        return $figures;
    }

    foreach ((array)$wcOrder->get_refunds() as $refund) {
        foreach ((array)$refund->get_items($type) as $refundItem) {
            if ((int)$refundItem->get_meta('_refunded_item_id') !== $itemId) {
                continue;
            }

            $figures['qty']   += abs((float)$refundItem->get_quantity());
            $figures['total'] += abs((float)$refundItem->get_total());
            $figures['tax']   += abs((float)$refundItem->get_total_tax());
        }
    }

    return $figures;
}
