<?php
/**
 * SandboxDryRun.php
 *
 * @author     POP <info@popapi.io>
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright 2025 POP <info@popapi.io>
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

namespace WooPoPToSdIPec\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Build the response returned instead of a real PEC send when
 * `wc_el_inv_environment` is sandbox — see
 * docs/fic-aruba-pec-sandbox-dry-run-plan.md. Pure/testable on purpose: no
 * PHPMailer instance, no SMTP connection, only the already-resolved message
 * fields are needed.
 *
 * @param string     $subject
 * @param string     $smtpPecTo
 * @param string     $smtpUser
 * @param string     $fileName
 * @param string|int $orderID
 *
 * @return array<string,mixed>
 */
function buildSdiPecSandboxDryRunResponse(string $subject, string $smtpPecTo, string $smtpUser, string $fileName, $orderID): array
{
    return array(
        'dry_run' => true,
        'body'    => array(
            'subject'  => $subject,
            'to'       => $smtpPecTo,
            'from'     => $smtpUser,
            'fileName' => $fileName . '.xml',
        ),
        'message' => __('Sandbox mode: the SdI via PEC channel does not provide a test environment separate from your real PEC mailbox. To avoid sending a real PEC while in sandbox, POP verified your mailbox connection and credentials without sending the message. Switch to live mode to send the real invoice. Note: this check does not guarantee the real send will succeed, some rules only apply at send time.',
            WP_FATT_SDI_PEC_TEXTDOMAIN),
        'orderID' => $orderID,
        'code'    => 200,
    );
}
