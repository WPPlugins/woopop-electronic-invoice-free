<?php
/**
 * SandboxDryRun.php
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

namespace WooPoPToFattureAruba\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Build the response returned instead of a real Aruba upload when
 * `wc_el_inv_environment` is sandbox — see
 * docs/fic-aruba-pec-sandbox-dry-run-plan.md. Pure/testable on purpose: no
 * WooCommerce order, no Aruba API call, only the already-built payload and
 * the order id are needed.
 *
 * @param array      $body    The Aruba upload payload that would have been sent.
 * @param string|int $orderID
 *
 * @return array<string,mixed>
 */
function buildArubaSandboxDryRunResponse(array $body, $orderID): array
{
    return array(
        'dry_run' => true,
        'body'    => $body,
        'message' => __('Sandbox mode: Aruba does not provide a test environment separate from your real account. To avoid creating a real invoice while in sandbox, POP validated everything it could (order data, XML) without sending it. Switch to live mode to send the real invoice. Note: this check does not guarantee the real send will succeed, some rules only apply at send time.',
            WP_FATT_ARUBA_TEXTDOMAIN),
        'orderID' => $orderID,
        'code'    => 200,
    );
}
