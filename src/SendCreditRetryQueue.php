<?php
/**
 * SendCreditRetryQueue.php
 *
 * @since      6.9.x
 * @package    WcElectronInvoice
 *
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2026 POP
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

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Class SendCreditRetryQueue
 *
 * Makes `chargeSendCredit()` (FIC/Aruba/SdI-PEC — see
 * docs/fic-aruba-pec-send-credit-plan.md) durable against a lost or failed call to
 * pop-api's `POST /v2/quota/charge-send`, without ever risking a double charge.
 *
 * Why this exists: `chargeSendCredit()` is a single synchronous `wp_remote_post()` with no
 * retry, called only after the provider (FIC/Aruba/PEC) already confirmed a real send. If
 * that one HTTP call fails — network blip, pop-api briefly down, PHP process killed before
 * the call even runs — nothing else ever notices: the credit is never charged, and until
 * now nothing recorded that fact anywhere, so recovering it required manually digging
 * through logs and cross-checking provider records order by order.
 *
 * Outbox pattern: `charge()` writes a durable "credit pending" marker on the order/refund,
 * saved to the DB, BEFORE attempting the real HTTP call — not after a failure is detected.
 * This is what closes the gap `chargeSendCredit()` alone cannot: even if the PHP process
 * dies between "provider confirmed the send" and "pop-api call attempted", the marker is
 * already on disk, and the hourly sweep below picks it up regardless. The marker is cleared
 * only once pop-api itself confirms the charge (`charged: true` or `already_charged: true`
 * — both mean "pop-api's own idempotency check already resolved this correctly").
 *
 * Never risks a double charge: pop-api's `/v2/quota/charge-send` is idempotent on
 * (addon, order_id[, provider_document_id]) — see `SendCreditChargeService` in the pop-api
 * repo. Every retry here reuses the exact same identifiers as the original attempt, so a
 * retry after an already-successful-but-lost response just gets `already_charged: true`
 * back and charges nothing extra. This queue adds no deduplication logic of its own; it
 * relies entirely on pop-api's existing idempotency, the same way the original attempt did.
 *
 * Retry cadence, deliberately never "gives up" (unlike `InstallPing`, which stops after 30
 * failed daily attempts because a missed activation ping has no financial consequence): a
 * charge owed for a real, already-delivered send is revenue, so the sweep keeps retrying
 * forever at a slow cadence rather than abandoning the record.
 *
 * Deliberately silent towards the site admin: no email, no order note. The site admin has
 * no reason to care whether pop-api ever confirms this charge — if it never does, they got
 * a free send, which is the opposite of a problem for them, and an order note about a
 * billing retry they can't act on would just be confusing noise on their own order. Any
 * visibility this needs belongs on POP's own side, not the client site — tracked
 * separately, not part of this class.
 *
 * @since 6.9.x
 */
class SendCreditRetryQueue
{
    private const CRON_HOOK = 'pop_send_credit_retry_cron';

    /** Order/refund meta key holding the pending-charge record (JSON-encoded array). */
    private const META_KEY = '_pop_send_credit_pending';

    /** Retry every cron tick (hourly) while the record is younger than this. */
    private const FAST_RETRY_WINDOW_SECONDS = DAY_IN_SECONDS;

    /** Once past the fast window, only retry this often. */
    private const SLOW_RETRY_INTERVAL_SECONDS = DAY_IN_SECONDS;

    /**
     * Wire the cron handler and self-heal the schedule, same pattern as `InstallPing`.
     *
     * @since 6.9.x
     *
     * @return void
     */
    public static function init(): void
    {
        add_action(self::CRON_HOOK, [self::class, 'handleCron']);

        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'hourly', self::CRON_HOOK);
        }
    }

    /**
     * Charge one send credit, durably. Replaces a direct `chargeSendCredit()` call at every
     * FIC/Aruba/SdI-PEC call site.
     *
     * @since 6.9.x
     *
     * @param \WC_Order|\WC_Order_Refund|\WcElectronInvoice\Providers\Order $order Order/refund
     *                             object already resolved by the caller (has `update_meta()`,
     *                             `get_meta()`, `save()` — the WC_Order interface, matching
     *                             what every FIC/Aruba/SdI-PEC call site already holds).
     * @param string      $addon               One of fattureincloud, aruba, sdi-pec.
     * @param string      $documentNumber      Real invoice/credit-note number.
     * @param string      $orderId             WooCommerce order/refund id — idempotency base.
     * @param string|null $providerDocumentId  Optional, FIC only — see `chargeSendCredit()`.
     *
     * @return void
     */
    public static function charge(
        $order,
        string $addon,
        string $documentNumber,
        string $orderId,
        ?string $providerDocumentId = null
    ): void {
        $pending = [
            'addon'                 => $addon,
            'document_number'       => $documentNumber,
            'order_id'              => $orderId,
            'provider_document_id'  => $providerDocumentId,
            'first_attempt'         => time(),
            'last_attempt'          => null,
            'attempts'              => 0,
        ];

        // Write + save BEFORE the real attempt: the durable marker must exist on disk even
        // if the process dies before (or during) the HTTP call below.
        self::setPending($order, $pending);

        self::attempt($order, $pending);
    }

    /**
     * Cron callback: sweep every order/refund with a pending record and retry the ones due.
     *
     * @since 6.9.x
     *
     * @return void
     */
    public static function handleCron(): void
    {
        if (! function_exists('wc_get_orders') || ! function_exists('wc_get_order')) {
            return;
        }

        foreach (['shop_order', 'shop_order_refund'] as $type) {
            $ids = wc_get_orders([
                'type'         => $type,
                'status'       => 'any',
                'limit'        => -1,
                'return'       => 'ids',
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- deliberate meta lookup, avoids a full table scan; the sniff's suggested alternative would be worse
                'meta_key'     => self::META_KEY,
                'meta_compare' => 'EXISTS',
            ]);

            if (! is_array($ids)) {
                continue;
            }

            foreach ($ids as $orderId) {
                $order = wc_get_order($orderId);
                if (! $order) {
                    continue;
                }

                $pending = self::getPending($order);
                if (null === $pending) {
                    continue;
                }

                if (self::dueForRetry($pending)) {
                    self::attempt($order, $pending);
                }
            }
        }
    }

    /**
     * Make one charge attempt and update the pending record accordingly.
     *
     * @since 6.9.x
     *
     * @param mixed $order
     * @param array  $pending
     *
     * @return bool True when pop-api confirmed the charge (or that it was already charged).
     */
    private static function attempt($order, array $pending): bool
    {
        $pending['attempts']++;
        $pending['last_attempt'] = time();

        $charged = \WcElectronInvoice\Functions\chargeSendCredit(
            $pending['addon'],
            $pending['document_number'],
            $pending['order_id'],
            $pending['provider_document_id']
        );

        if ($charged) {
            self::clearPending($order);

            return true;
        }

        self::setPending($order, $pending);

        return false;
    }

    /**
     * @since 6.9.x
     *
     * @param array $pending
     *
     * @return bool
     */
    private static function dueForRetry(array $pending): bool
    {
        $lastAttempt = $pending['last_attempt'] ?? $pending['first_attempt'];
        $age         = time() - $pending['first_attempt'];
        $sinceLast   = time() - $lastAttempt;

        if ($age < self::FAST_RETRY_WINDOW_SECONDS) {
            return true;
        }

        return $sinceLast >= self::SLOW_RETRY_INTERVAL_SECONDS;
    }

    /**
     * @since 6.9.x
     *
     * @param mixed $order
     *
     * @return array|null
     */
    private static function getPending($order): ?array
    {
        if (! method_exists($order, 'get_meta')) {
            return null;
        }

        $raw = $order->get_meta(self::META_KEY);
        if (empty($raw)) {
            return null;
        }

        $decoded = json_decode((string)$raw, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @since 6.9.x
     *
     * @param mixed $order
     * @param array  $pending
     *
     * @return void
     */
    private static function setPending($order, array $pending): void
    {
        if (! method_exists($order, 'update_meta')) {
            return;
        }

        $order->update_meta(self::META_KEY, json_encode($pending));

        if (method_exists($order, 'save')) {
            $order->save();
        }
    }

    /**
     * @since 6.9.x
     *
     * @param mixed $order
     *
     * @return void
     */
    private static function clearPending($order): void
    {
        if (method_exists($order, 'delete_meta_data')) {
            $order->delete_meta_data(self::META_KEY);
        } elseif (method_exists($order, 'update_meta')) {
            $order->update_meta(self::META_KEY, '');
        }

        if (method_exists($order, 'save')) {
            $order->save();
        }
    }
}
