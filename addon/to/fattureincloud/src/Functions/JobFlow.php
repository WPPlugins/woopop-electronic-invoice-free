<?php
/**
 * JobFlow.php
 *
 * Helpers shared by the manual (AJAX) and the scheduled (WP-Cron) paths of the document creation (#456).
 *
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

namespace WooPoPToFattureInCloud\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Seconds before its expiry in which the access token is already renewed.
 *
 * A token that expires while a job is running makes every later call of the same run fail with 401
 * (for example between the receipt and the corrispettivo of the same order).
 */
const FIC_TOKEN_REFRESH_MARGIN = 300;

/**
 * Whether the access token must be renewed before calling Fatture in Cloud.
 *
 * @param mixed    $expiresAt Expiry timestamp stored in `wfc_access_token_expires_in` (empty when unknown).
 * @param int|null $now       Current timestamp, null for time().
 * @param int      $margin    Seconds of margin before the expiry.
 *
 * @return bool
 */
function ficTokenNeedsRefresh($expiresAt, $now = null, $margin = FIC_TOKEN_REFRESH_MARGIN)
{
    $now       = null === $now ? time() : (int)$now;
    $expiresAt = is_numeric($expiresAt) ? (int)$expiresAt : 0;

    return $expiresAt <= 0 || $expiresAt < $now + (int)$margin;
}

/**
 * Ends one failed branch of createInvoice().
 *
 * Manual request: the JSON response ends the request, as always. Job: the lock is released, the error is logged
 * and false is returned, so the job goes on with the next order instead of ending the whole WP-Cron process.
 *
 * @param array       $response The response the manual request receives.
 * @param mixed       $jobEvent Whether the call comes from the job.
 * @param string|null $lockKey  Lock of the order, when already taken.
 * @param int|null    $status   HTTP status of the JSON response.
 *
 * @return bool|void
 */
function ficCreateInvoiceStop(array $response, $jobEvent, $lockKey = null, $status = null)
{
    if (is_string($lockKey) && '' !== $lockKey && function_exists('\WcElectronInvoice\Functions\releaseDbLock')) {
        \WcElectronInvoice\Functions\releaseDbLock($lockKey);
    }

    if (! $jobEvent) {
        wp_send_json($response, $status);
        die();
    }

    $message = isset($response['message']) ? $response['message'] : '';
    if (! is_scalar($message)) {
        $message = wp_json_encode($message);
    }
    $firstLine = strtok((string)$message, "\r\n");
    $firstLine = false === $firstLine ? '' : $firstLine;
    if (function_exists('\WcElectronInvoice\Functions\truncateForLog')) {
        $firstLine = \WcElectronInvoice\Functions\truncateForLog($firstLine, 200);
    }

    log(
        'createInvoice (job) stopped: OrderID ' . (isset($response['orderID']) ? $response['orderID'] : '-') .
        ' | code=' . (isset($response['code']) ? $response['code'] : '-') .
        ' | message=' . $firstLine . "\n"
    );

    return false;
}
