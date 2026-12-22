<?php
/**
 * RemoteNotifications.php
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
 * Class RemoteNotifications
 *
 * The notices the POP server publishes as a JSON feed (WC_EL_INV_POP_NOTIFICATIONS_JSON), shown on
 * POP's own settings page. A channel-vertical package leaves this class out (see `exclude_paths`
 * in build/targets.json), so it never contacts that server: the caller checks
 * \WcElectronInvoice\Functions\packageShips('remote-notifications') first.
 */
class RemoteNotifications
{
    /**
     * The HTML of the one notification that applies to this site right now, or false/null when
     * there is none or the feed cannot be read.
     *
     * @return false|string|void
     */
    public static function get()
    {
        $transient_name = 'pop_admin_notifications';
        $data           = get_transient($transient_name);

        if ($data === false || 'dev' === WC_EL_INV_ENV) {
            $response = wp_remote_get(WC_EL_INV_POP_NOTIFICATIONS_JSON, ['timeout' => 3]);

            if (is_wp_error($response)) {
                return;
            }

            $responseCode = (int)wp_remote_retrieve_response_code($response);
            if (($responseCode < 200 || $responseCode >= 300)) {
                return;
            }

            $data = json_decode(wp_remote_retrieve_body($response), true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
                return;
            }

            set_transient($transient_name, $data, HOUR_IN_SECONDS * 12);
        }

        $data = array_filter($data);
        foreach ($data as $notification) {
            if (is_array($notification) &&
                isset($notification['name']) &&
                isset($notification['title']) &&
                ( ! empty($notification['show_if']) ||
                  ! empty($notification['hide_if']) ||
                  ( ! empty($notification['starts']) || ! empty($notification['ends']) )
                )
            ) {
                switch ($notification['type']) {
                    case 'general':
                    default:
                        $type_class = 'notice-info';
                        break;
                    case 'error':
                        $type_class = 'notice-error';
                        break;
                }

                $current_date = current_time('Y-m-d');
                $start_date   = $notification['starts'] ?? '';
                $end_date     = $notification['ends'] ?? '';

                $show_by_date = true;
                if (! empty($start_date) && $current_date < $start_date) {
                    $show_by_date = false;
                }
                if (! empty($end_date) && $current_date > $end_date) {
                    $show_by_date = false;
                }

                if (! $show_by_date) {
                    continue;
                }
                $conditions_met = true;
                if (! empty($notification['show_if'])) {
                    $show_if = array_filter($notification['show_if']);
                    foreach ($show_if as $key => $condition) {
                        if (! \WcElectronInvoice\Functions\evaluateCondition([$key, ...$condition])) {
                            $conditions_met = false;
                            break;
                        }
                    }
                }

                if (! empty($notification['hide_if'])) {
                    $hide_if = array_filter($notification['hide_if']);
                    foreach ($hide_if as $key => $condition) {
                        if (\WcElectronInvoice\Functions\evaluateCondition([$key, ...$condition])) {
                            $conditions_met = false;
                            break;
                        }
                    }
                }

                if (! $conditions_met) {
                    continue;
                }

                $dismissable = $notification['dismissable'] ? 'is-dismissible' : '';
                $dashicon    = $notification['dashicon'] ? '<span class="dashicons dashicons-' . esc_attr($notification['dashicon']) . '"></span>' : '';

                return sprintf('<div class="pop_notifications pop-notice notice %s %s priority_%s %s"><h3>%s %s</h3>%s</div>',
                    esc_attr($type_class),
                    esc_attr($dismissable),
                    esc_attr($notification['priority']),
                    esc_html($notification['name']),
                    $dashicon,
                    esc_html($notification['title']),
                    wp_kses_post($notification['content']),
                );
            } else {
                return false;
            }
        }
    }

    /**
     * wp_kses() allowed-tags map for get(): the wrapper markup we build ourselves (div/h3/span
     * dashicon) plus wp_kses_post()'s own tag set for the remotely-fetched 'content' field, so a
     * compromised or MITM'd feed still can't inject anything beyond post-level HTML.
     *
     * @return array<string, array<string, bool>>
     */
    public static function allowedHtml(): array
    {
        return array_merge(
            wp_kses_allowed_html('post'),
            [
                'div'  => ['class' => true],
                'h3'   => [],
                'span' => ['class' => true],
            ]
        );
    }
}
