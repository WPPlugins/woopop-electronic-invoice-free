<?php
/**
 * localizeScripts.php
 *
 * @since      ${SINCE}
 * @package    ${NAMESPACE}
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

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

$scripts = array();

if (is_admin()) {
    $scripts = array_merge($scripts, array(
        'wfcScripts' => array(
            'ajaxUrl'       => untrailingslashit(admin_url('admin-ajax.php')),
            'ajaxNonce'     => wp_create_nonce('wfc_scripts-ajax_nonce'),
            'fcConnected'   => (get_option('wfc_store_login') && get_option('wfc_access_token')) ?: null,
            'messageLabel'  => __('Message:', WP_FATT_CLOUD_TEXTDOMAIN),
            'responseLabel' => __('Response of the request :', WP_FATT_CLOUD_TEXTDOMAIN),
            'wait'          => __('Do not close this tab, please wait...', WP_FATT_CLOUD_TEXTDOMAIN),
            'wait_timeout'  => __('Time out, click Connect again to generate another verification code',
                WP_FATT_CLOUD_TEXTDOMAIN),
            'mode'          => WP_FATT_CLOUD,
            'plugin_dir'    => WP_FATT_CLOUD_DIR,
            'plugin_url'    => WP_FATT_CLOUD_URL,
        ),
    ));
}

return apply_filters('wfc-scripts_localize_list', $scripts);
