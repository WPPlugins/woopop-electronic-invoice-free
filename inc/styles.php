<?php
/**
 * style.php
 *
 * @since      1.0.0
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

$wc_el_inv_styles = array();

// Get the Environment.
$wc_el_inv_dev = ! ! ('dev' === WC_EL_INV_ENV);

if (! is_admin()) {
    $wc_el_inv_styles = array_merge($wc_el_inv_styles, array(
        array(
            'handle' => 'wc_el_inv-front_style',
            'file'   => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/css/wc-inv-front.css'),
            'deps'   => array(),
            'ver'    => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'media'  => 'all',
        ),
    ));
} else {
    $wc_el_inv_isPopPluginPage = \WcElectronInvoice\Admin\AdminRoute::isOptionsPage();

    // Admin bar item and menu entry: on every admin screen, they touch only POP's own nodes.
    $wc_el_inv_styles[] = array(
        'handle' => 'wc_el_inv-admin_menu_style',
        'file'   => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/css/wc-inv-admin-menu.css'),
        'deps'   => array(),
        'ver'    => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
        'media'  => 'all',
    );

    // The rest only where POP's screens are (see isPopAdminScreen()).
    if (\WcElectronInvoice\Functions\isPopAdminScreen()) {
        $wc_el_inv_styles = array_merge($wc_el_inv_styles, array(
            array(
                'handle' => 'wc_el_inv-swal2',
                'file'   => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/css/vendor/sweetalert2/sweetalert2.min.css'),
                'deps'   => array(),
                'ver'    => WC_EL_INV_VERSION,
                'media'  => 'all',
                'enqueue' => $wc_el_inv_isPopPluginPage,
            ),
            array(
                'handle' => 'wc_el_inv-jquery-ui',
                'file'   => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/css/vendor/jquery-ui/jquery-ui.min.css'),
                'deps'   => array(),
                'ver'    => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
                'media'  => 'all',
            ),
            array(
                'handle' => 'wc_el_inv-admin_style',
                'file'   => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/css/wc-inv-admin.css'),
                'deps'   => array(),
                'ver'    => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
                'media'  => 'all',
            ),
        ));

        // Styles of the invoice channels a channel-vertical package does not target: left out of such a package.
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $wc_el_inv_styles[] = array(
                'handle' => 'wc_el_inv-other_channels_admin_style',
                'file'   => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/css/other-channels-admin.css'),
                'deps'   => array('wc_el_inv-admin_style'),
                'ver'    => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
                'media'  => 'all',
            );
        }
    }
}

return apply_filters('wc_el_inv-styles_list', $wc_el_inv_styles);
