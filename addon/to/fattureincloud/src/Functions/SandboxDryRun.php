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

namespace WooPoPToFattureInCloud\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Message shown in place of a real client create/update on Fatture in Cloud
 * when `wc_el_inv_environment` is sandbox — see
 * docs/fic-aruba-pec-sandbox-dry-run-plan.md. `listClients()`/`createClient()`/
 * `modifyClient()` are never called in this branch, so there is no real
 * client id to report.
 *
 * @return string
 */
function ficSandboxClientMessage(): string
{
    return '<br>' . __('Sandbox mode: customer master data was not looked up or created/updated on Fatture in Cloud.', WP_FATT_CLOUD_TEXTDOMAIN);
}

/**
 * Build the response returned instead of a real Fatture in Cloud document
 * creation when `wc_el_inv_environment` is sandbox — see
 * docs/fic-aruba-pec-sandbox-dry-run-plan.md. Pure/testable on purpose: no
 * FIC SDK object, no `createIssuedDocument()` call, only the already-built
 * request body and the order id are needed.
 *
 * @param array      $body    The Fatture in Cloud document body that would have been sent.
 * @param string|int $orderID
 *
 * @return array<string,mixed>
 */
function buildFicSandboxDryRunResponse(array $body, $orderID): array
{
    return array(
        'dry_run' => true,
        'body'    => json_encode($body),
        'message' => __('Sandbox mode: Fatture in Cloud does not provide a test environment separate from your real account. To avoid creating a real document while in sandbox, POP validated everything it could (order data, customer data) without creating it. Switch to live mode to create the real document. Note: this check does not guarantee the real creation will succeed, some rules only apply at creation time.',
            WP_FATT_CLOUD_TEXTDOMAIN),
        'code'    => 200,
    );
}
