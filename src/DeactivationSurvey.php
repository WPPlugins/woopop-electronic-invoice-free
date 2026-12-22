<?php
/**
 * DeactivationSurvey.php
 *
 * @since      7.1.0
 * @package    WcElectronInvoice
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

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Class DeactivationSurvey
 *
 * The feedback survey shown on the plugins page when the site owner deactivates the plugin: the
 * reason and the optional comment are sent to POP's lifecycle endpoint. A channel-vertical package
 * leaves this class and assets/js/deactivate-survey.js out (see `exclude_paths` in
 * build/targets.json), so it never contacts that endpoint: every caller checks
 * \WcElectronInvoice\Functions\packageShips('deactivation-survey') first.
 */
class DeactivationSurvey
{
    /**
     * Strings and settings the survey script reads (wp_localize_script data of wc_el_inv_deactivate).
     *
     * @return array<string, mixed>
     */
    public static function localizedData(): array
    {
        return array(
            'ajax_url'            => untrailingslashit(admin_url('admin-ajax.php')),
            'nonce'               => wp_create_nonce('pop_deactivation_nonce'),
            'logo_url'            => WC_EL_INV_URL . 'assets/images/pop.svg',
            'plugin_file'         => defined('WC_EL_INV_PLUGIN_BASENAME') ? WC_EL_INV_PLUGIN_BASENAME : WC_EL_INV_PLUGIN_DIR . '/index.php',
            'title'               => esc_html__('A quick feedback before you go?', WC_EL_INV_TEXTDOMAIN),
            'desc'                => esc_html__('It would help us a lot to know the reason, so we can improve.', WC_EL_INV_TEXTDOMAIN),
            'reason_label'        => esc_html__('Why are you deactivating?', WC_EL_INV_TEXTDOMAIN),
            'message_label'       => esc_html__('Additional comments (optional)', WC_EL_INV_TEXTDOMAIN),
            'message_placeholder' => esc_html__('Tell us more...', WC_EL_INV_TEXTDOMAIN),
            'deactivate'          => esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN),
            'reasons'             => array(
                'placeholder'      => esc_html__('— Select a reason —', WC_EL_INV_TEXTDOMAIN),
                'too_expensive'    => esc_html__('The plan costs too much', WC_EL_INV_TEXTDOMAIN),
                'setup_issue'      => esc_html__('Problems during setup', WC_EL_INV_TEXTDOMAIN),
                'missing_feature'  => esc_html__('A feature I need is missing', WC_EL_INV_TEXTDOMAIN),
                'not_working'      => esc_html__('The plugin is not working properly', WC_EL_INV_TEXTDOMAIN),
                'not_needed'       => esc_html__('I no longer need it', WC_EL_INV_TEXTDOMAIN),
                'switched_plugin'  => esc_html__('I chose another plugin/solution', WC_EL_INV_TEXTDOMAIN),
                'other'            => esc_html__('Other', WC_EL_INV_TEXTDOMAIN),
            ),
        );
    }

    /**
     * wp_ajax_pop_send_deactivation_feedback callback.
     *
     * @return void
     */
    public static function handleAjax(): void
    {
        check_ajax_referer('pop_deactivation_nonce', 'nonce');

        if (! current_user_can('activate_plugins')) {
            wp_send_json_error(null, 403);
            return;
        }

        $reason  = isset($_POST['reason']) ? sanitize_text_field(wp_unslash($_POST['reason'])) : '';
        $message = isset($_POST['message']) ? sanitize_textarea_field(wp_unslash($_POST['message'])) : '';

        $result = self::sendLifecycleEvent($reason, $message);

        wp_send_json($result ?? ['success' => false, 'code' => 0, 'body' => 'skipped']);
    }

    /**
     * Fire a non-blocking lifecycle event to POP API on deactivation.
     *
     * Called from the AJAX handler before WordPress processes the deactivation URL,
     * so the full WP environment (options, HTTP API) is still available.
     *
     * @param string $reason  Machine-readable reason slug from the survey.
     * @param string $message Optional free-text comment from the user.
     *
     * @return array|null Normalized response array, or null when the call was skipped.
     * @since  6.9.3
     */
    public static function sendLifecycleEvent(string $reason = '', string $message = ''): ?array
    {
        if (! defined('WC_EL_INV_LIFECYCLE_URL')) {
            return null;
        }

        $licenseKey = (string) (\WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('license_key') ?: '');
        if ('' === $licenseKey) {
            return null;
        }

        $payload = [
            'platform' => 'wordpress',
            'reason'   => $reason,
            'message'  => $message,
            'site_url' => get_site_url(),
        ];

        if (defined('WC_EL_INV_ENV') && 'dev' === WC_EL_INV_ENV) {
            $payload['force'] = true;
        }

        $response = wp_remote_post(WC_EL_INV_LIFECYCLE_URL, [
            'body'    => wp_json_encode($payload),
            'headers' => [
                'Content-Type' => 'application/json',
                'X-API-Key'    => $licenseKey,
            ],
            'timeout' => 10,
        ]);

        if (is_wp_error($response)) {
            return [
                'success' => false,
                'code'    => 0,
                'body'    => $response->get_error_message(),
            ];
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        return [
            'success' => $code >= 200 && $code < 300,
            'code'    => $code,
            'body'    => is_array($data) ? $data : $body,
        ];
    }
}
