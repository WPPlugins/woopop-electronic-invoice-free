<?php
/**
 * UsageConsent.php
 *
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
 * Class UsageConsent
 *
 * The site owner's opt-in to share anonymous usage data with POP (see InstallPing for what is
 * sent). Off by default; nothing is reported until the administrator turns it on, and turning it
 * off stops every report at once.
 *
 * It is asked in two places only: the last step of the account wizard and the General settings
 * tab, where a single dismissible notice invites the choice. A channel-vertical package leaves
 * this class (and InstallPing) out, see `exclude_paths` in build/targets.json, and every caller
 * checks that the class exists.
 *
 * @since 7.1.0
 */
final class UsageConsent
{
    public const OPTION        = 'wc_el_inv_usage_consent';
    public const NOTICE_OPTION = 'wc_el_inv_usage_consent_notice_dismissed';
    public const AJAX_ACTION   = 'wc_el_inv_usage_consent_save';
    public const NONCE_ACTION  = 'wc_el_inv_usage_consent';

    /**
     * Register the AJAX handler.
     *
     * @return void
     */
    public static function init(): void
    {
        add_action('wp_ajax_' . self::AJAX_ACTION, [self::class, 'handleAjax']);
    }

    /**
     * Whether the administrator has agreed to share anonymous usage data.
     *
     * @return bool
     */
    public static function isGranted(): bool
    {
        return '1' === (string)get_option(self::OPTION, '');
    }

    /**
     * Whether the administrator has already made a choice, either way.
     *
     * @return bool
     */
    public static function hasAnswered(): bool
    {
        return false !== get_option(self::OPTION, false);
    }

    /**
     * Record the choice. Granting starts the reports, revoking stops them immediately.
     *
     * @param bool $granted
     *
     * @return void
     */
    public static function set(bool $granted): void
    {
        update_option(self::OPTION, $granted ? '1' : '0', false);

        if ($granted) {
            InstallPing::resume();

            return;
        }

        InstallPing::unschedule();
    }

    /**
     * The invitation is shown once: only while no choice was made and it was not dismissed.
     *
     * @return bool
     */
    public static function shouldShowNotice(): bool
    {
        return ! self::hasAnswered() && ! get_option(self::NOTICE_OPTION, false);
    }

    /**
     * AJAX: save the choice made from the General tab (`grant`, `revoke`) or dismiss the invitation.
     *
     * @return void
     */
    public static function handleAjax(): void
    {
        if (! check_ajax_referer(self::NONCE_ACTION, 'security', false)) {
            wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)], 401);

            return;
        }

        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)], 403);

            return;
        }

        $choice = isset($_POST['choice']) ? sanitize_key(wp_unslash((string)$_POST['choice'])) : '';

        switch ($choice) {
            case 'grant':
                self::set(true);
                break;
            case 'revoke':
                self::set(false);
                break;
            case 'dismiss':
                update_option(self::NOTICE_OPTION, '1', false);
                break;
            default:
                wp_send_json_error(['message' => esc_html__('Action not valid.', WC_EL_INV_TEXTDOMAIN)], 400);

                return;
        }

        wp_send_json_success(['granted' => self::isGranted()]);
    }

    /**
     * Print the one-time invitation, only while it applies.
     *
     * @return void
     */
    public static function renderInvitation(): void
    {
        if (! self::shouldShowNotice()) {
            return;
        }

        printf(
            '<div class="pop-notice notice-info wc_el_inv-usage-consent-notice"><p>%1$s</p><p><button type="button" class="button button-primary" data-wc-el-inv-usage="grant">%2$s</button> <button type="button" class="button" data-wc-el-inv-usage="dismiss">%3$s</button></p></div>',
            esc_html__('Help us make POP work better on your site: share anonymous usage data (your site URL and the versions of POP, WordPress, WooCommerce and PHP). No orders, customers or fiscal data are included, and you can turn it off at any time.', WC_EL_INV_TEXTDOMAIN),
            esc_html__('Yes, share', WC_EL_INV_TEXTDOMAIN),
            esc_html__('No, thanks', WC_EL_INV_TEXTDOMAIN)
        );
    }

    /**
     * Print the setting (a checkbox that saves as soon as it changes).
     *
     * @return void
     */
    public static function renderSetting(): void
    {
        printf(
            '<div class="wc_el_inv-usage-consent"><label for="wc_el_inv_usage_consent"><input type="checkbox" id="wc_el_inv_usage_consent"%1$s> <strong>%2$s</strong></label><p class="description">%3$s</p><span class="wc_el_inv-usage-consent-status" role="status" aria-live="polite"></span></div>',
            self::isGranted() ? ' checked="checked"' : '',
            esc_html__('Share anonymous usage data', WC_EL_INV_TEXTDOMAIN),
            esc_html__('Sends your site URL, the versions of POP, WordPress, WooCommerce and PHP, the site language and whether it is a multisite, once when you turn this on and then about once a week. No orders, customers or fiscal data. Off by default; turn it off at any time.', WC_EL_INV_TEXTDOMAIN)
        );
    }
}
