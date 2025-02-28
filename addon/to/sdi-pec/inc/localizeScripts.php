<?php
/**
 * localizeScripts.php
 *
 * @since      ${SINCE}
 * @package    ${NAMESPACE}
 * @author     POP <info@popapi.io>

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
        'wsdipecScripts' => array(
            'ajaxUrl'       => untrailingslashit(admin_url('admin-ajax.php')),
            'ajaxNonce'     => wp_create_nonce('wsdipec_scripts-ajax_nonce'),
            'feConfigured'  => get_option('wsdipec_smtp_configured') ?: null,
            'messageLabel'  => __('Message:', WP_FATT_SDI_PEC_TEXTDOMAIN),
            'dateLabel'     => __('Data: ', WP_FATT_SDI_PEC_TEXTDOMAIN),
            'responseLabel' => __('Response of the request :', WP_FATT_SDI_PEC_TEXTDOMAIN),
            'mode'          => WP_FATT_SDI_MODE,
        ),
    ));
}

return apply_filters('woopopsdi-scripts_localize_list', $scripts);
