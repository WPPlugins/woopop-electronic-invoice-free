<?php
/**
 * InstallPing.php
 *
 * @since      6.9.12
 * @package    WcElectronInvoice
 *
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

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Class InstallPing
 *
 * Reports a one-off "plugin_activated" event to POP's central lifecycle endpoint so we
 * can measure real activations vs. plugin downloads — independently of whether the site
 * ever completes the onboarding wizard. Since 6.9.x also keeps a lightweight, current
 * snapshot of the site's version/environment up to date via a separate "state" ping.
 *
 * Opt-in only (see UsageConsent): while the site owner has not agreed, nothing is sent.
 *
 * Runs entirely via WP-Cron, never inline in a real visitor's/admin's page request:
 * - Activate::activate() only schedules the cron, it never makes an HTTP call itself.
 * - init() self-heals the schedule for sites that were already active before this
 *   feature shipped (or already completed the activation ping under an older version):
 *   any request (front-end or admin) re-registers the cron if it's missing, no plugin
 *   reactivation required.
 * - All wp_remote_post() calls happen inside the cron job, which runs in its own
 *   WP-Cron-spawned request — they can block there without adding latency to a real
 *   customer request.
 * - The activation ping stops for good after a confirmed 2xx, and gives up after
 *   MAX_ATTEMPTS daily failures so a site with outbound requests blocked doesn't keep a
 *   cron job alive forever trying it.
 * - Once activation is confirmed (or was already confirmed under an older version), the
 *   same daily cron keeps running — cheaply, a local option comparison — to report both
 *   version changes and a periodic liveness heartbeat. This is a deliberate change from
 *   "ping once, stop forever": to see version-adoption over time we need to know about
 *   updates, not just the first activation, and pop_install_state.last_seen_at is only a
 *   meaningful "is this site still active" signal if it is refreshed on its own cadence
 *   rather than only when the version happens to change. A network call fires either when
 *   the installed version has genuinely changed since the last report, or when
 *   STATE_PING_INTERVAL has elapsed since the last successful state ping, whichever comes
 *   first.
 *
 * @since 6.9.12
 */
class InstallPing
{
    private const CRON_HOOK = 'pop_install_ping_cron';
    private const OPTION_SENT = 'pop_install_ping_sent';
    private const OPTION_ATTEMPTS = 'pop_install_ping_attempts';
    private const OPTION_SOURCE = 'pop_install_ping_source';
    private const OPTION_GAVE_UP = 'pop_install_ping_gave_up';
    private const OPTION_REPORTED_VERSION = 'pop_install_ping_reported_version';
    private const OPTION_STATE_LAST_SENT_AT = 'pop_install_ping_state_last_sent_at';
    private const MAX_ATTEMPTS = 30;

    // How often to re-send the state ping even when the version has not changed, so
    // pop_install_state.last_seen_at stays a real "still active" signal rather than
    // freezing at the last version change. Matches the daily cron's cadence with slack.
    private const STATE_PING_INTERVAL = 7 * DAY_IN_SECONDS;

    // Same internal secret already used by pop-site-theme/pop-api for other
    // system-to-system calls (e.g. shopify/update-user-level). Hardening (move to a
    // proper constant/env shared across repos) is tracked separately.
    private const SHARED_KEY = 'b0o8VmtkdFl+fE4/RD5iMVU1Pisxc3NYclojQUQrVW05L2loeXstJW80a2Y5RSpkY1MqWmh7VTVhQEdLS3xsXg==';

    /**
     * Wire the cron handler and self-heal the schedule.
     *
     * Runs regardless of whether the activation ping already succeeded, because the
     * cron is also responsible for the ongoing version-state check — unless we've
     * already given up entirely (e.g. outbound requests permanently blocked).
     *
     * @since 6.9.12
     *
     * @return void
     */
    public static function init(): void
    {
        add_action(self::CRON_HOOK, [self::class, 'handleCron']);

        if (! self::hasConsent()) {
            // A site that scheduled the job before reporting became opt-in must not keep it.
            if (wp_next_scheduled(self::CRON_HOOK)) {
                self::unschedule();
            }

            return;
        }

        if (! get_option(self::OPTION_GAVE_UP) && ! wp_next_scheduled(self::CRON_HOOK)) {
            self::scheduleCron('self_heal');
        }
    }

    /**
     * Whether the site owner has agreed to report to POP.
     *
     * Reporting is opt-in and off by default: nothing is sent, and no cron job is kept, until the
     * administrator turns on "Share anonymous usage data" (see UsageConsent).
     *
     * @return bool
     */
    private static function hasConsent(): bool
    {
        return UsageConsent::isGranted();
    }

    /**
     * Start reporting after the administrator has agreed: forget a previous "gave up" state and
     * schedule the cron job.
     *
     * @since 7.1.0
     *
     * @return void
     */
    public static function resume(): void
    {
        delete_option(self::OPTION_GAVE_UP);
        delete_option(self::OPTION_ATTEMPTS);

        self::scheduleCron('consent');
    }

    /**
     * Stop reporting: remove the scheduled cron job.
     *
     * @since 7.1.0
     *
     * @return void
     */
    public static function unschedule(): void
    {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /**
     * Schedule the daily ping cron (idempotent). Records which trigger caused the very
     * first scheduling — used as the `source` reported with the activation ping.
     *
     * @since 6.9.12
     *
     * @param string $source 'activation' (fresh Activate::activate()) or 'self_heal'
     *                       (an already-active site recovered via init()).
     *
     * @return void
     */
    public static function scheduleCron(string $source = 'activation'): void
    {
        if (! self::hasConsent()) {
            return;
        }

        if (! get_option(self::OPTION_SOURCE)) {
            update_option(self::OPTION_SOURCE, $source);
        }

        if (! wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'daily', self::CRON_HOOK);
        }
    }

    /**
     * Cron callback: send the activation ping if not already confirmed (retrying with a
     * capped attempt count), then check for a version change and report it if found.
     *
     * @since 6.9.12
     *
     * @return void
     */
    public static function handleCron(): void
    {
        if (! self::hasConsent()) {
            return;
        }

        if (! get_option(self::OPTION_SENT)) {
            if (self::sendActivationPing()) {
                update_option(self::OPTION_SENT, 1);
                delete_option(self::OPTION_ATTEMPTS);
            } else {
                $attempts = (int) get_option(self::OPTION_ATTEMPTS, 0) + 1;
                update_option(self::OPTION_ATTEMPTS, $attempts);

                if ($attempts >= self::MAX_ATTEMPTS) {
                    // Same connectivity problem would block the state ping too — give
                    // up entirely rather than keep a cron alive forever for nothing.
                    update_option(self::OPTION_GAVE_UP, 1);
                    wp_clear_scheduled_hook(self::CRON_HOOK);
                }

                return;
            }
        }

        self::maybeSendStatePing();
    }

    /**
     * @since 6.9.12
     *
     * @return bool True on a confirmed 2xx response.
     */
    private static function sendActivationPing(): bool
    {
        if (! defined('WC_EL_INV_LIFECYCLE_INSTALL_URL')) {
            return false;
        }

        $response = wp_remote_post(WC_EL_INV_LIFECYCLE_INSTALL_URL, [
            'timeout' => 5,
            'headers' => [
                'Content-Type' => 'application/json',
                'Shared-Key'   => self::SHARED_KEY,
            ],
            'body' => wp_json_encode([
                'event_type'  => 'plugin_activated',
                'platform'    => 'wordpress',
                'site_id'     => self::getSiteId(),
                'site_url'    => get_site_url(),
                'source'      => (string) get_option(self::OPTION_SOURCE, 'activation'),
                'plugin_slug' => defined('WC_EL_INV_PLUGIN_SLUG') ? (string) WC_EL_INV_PLUGIN_SLUG : '',
            ]),
        ]);

        $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);

        return $status >= 200 && $status < 300;
    }

    /**
     * Report the current plugin/environment version and refresh the site's liveness
     * heartbeat. Fires when the version differs from the last one successfully reported,
     * or when STATE_PING_INTERVAL has elapsed since the last successful state ping —
     * whichever comes first. Silent no-op on failure: the next daily cron run simply
     * tries again, no attempt cap needed here since the call only fires when there is
     * genuinely new information to report or the heartbeat is due.
     *
     * @since 6.9.12
     *
     * @return void
     */
    private static function maybeSendStatePing(): void
    {
        $currentVersion = defined('WC_EL_INV_VERSION') ? (string) WC_EL_INV_VERSION : '';

        if ('' === $currentVersion) {
            return;
        }

        $versionChanged = $currentVersion !== get_option(self::OPTION_REPORTED_VERSION, '');
        $lastSentAt = (int) get_option(self::OPTION_STATE_LAST_SENT_AT, 0);

        if (! self::shouldSendStatePing($versionChanged, $lastSentAt)) {
            return;
        }

        if (! defined('WC_EL_INV_LIFECYCLE_STATE_URL')) {
            return;
        }

        $response = wp_remote_post(WC_EL_INV_LIFECYCLE_STATE_URL, [
            'timeout' => 5,
            'headers' => [
                'Content-Type' => 'application/json',
                'Shared-Key'   => self::SHARED_KEY,
            ],
            'body' => wp_json_encode([
                'platform'     => 'wordpress',
                'site_id'      => self::getSiteId(),
                'site_url'     => get_site_url(),
                'version'      => $currentVersion,
                'wc_version'   => defined('WC_VERSION') ? (string) WC_VERSION : '',
                'php_version'  => phpversion(),
                'wp_version'   => get_bloginfo('version'),
                'locale'       => get_locale(),
                'is_multisite' => is_multisite(),
                'plugin_slug'  => defined('WC_EL_INV_PLUGIN_SLUG') ? (string) WC_EL_INV_PLUGIN_SLUG : '',
            ]),
        ]);

        $status = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);

        if ($status >= 200 && $status < 300) {
            update_option(self::OPTION_REPORTED_VERSION, $currentVersion);
            update_option(self::OPTION_STATE_LAST_SENT_AT, time());
        }
    }

    /**
     * Pure gating decision for the state ping, factored out for unit testing: send when
     * the version changed since the last report, or when STATE_PING_INTERVAL has elapsed
     * since the last successful send (0 counts as "never sent", always due).
     *
     * @since 7.1.0
     *
     * @param bool $versionChanged Whether the installed version differs from the last
     *                             one successfully reported.
     * @param int  $lastSentAt     Unix timestamp of the last successful state ping, or 0
     *                             if none was ever sent.
     *
     * @return bool
     */
    private static function shouldSendStatePing(bool $versionChanged, int $lastSentAt): bool
    {
        if ($versionChanged) {
            return true;
        }

        return (time() - $lastSentAt) >= self::STATE_PING_INTERVAL;
    }

    /**
     * @since 6.9.12
     *
     * @return string
     */
    private static function getSiteId(): string
    {
        $host = wp_parse_url(get_site_url(), PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }
}
