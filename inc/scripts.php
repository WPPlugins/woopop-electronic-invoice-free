<?php
/**
 * scripts.php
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

// include scripts.php for WooCommerce
include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/scripts.php');

$wc_el_inv_scripts = array();

// Get the Environment.
$wc_el_inv_dev = ! ! ('dev' === WC_EL_INV_ENV);

// Get current lang.
$wc_el_inv_lang = substr(get_bloginfo('language'), 0, 2);

if (! is_admin()) {
    $wc_el_inv_scripts = array_merge($wc_el_inv_scripts, array());
} else {

    $tab                       = \WcElectronInvoice\Admin\AdminRoute::tab();
    $wc_el_inv_isPopPluginPage = \WcElectronInvoice\Admin\AdminRoute::isOptionsPage();

    global $pagenow;
    $wc_el_inv_isPluginsPage = isset($pagenow) && 'plugins.php' === $pagenow;

    $wc_el_inv_scripts[] = array(
        'handle'    => 'wc_el_inv_swal2',
        'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/vendor/sweetalert2/sweetalert2.all.min.js'),
        'deps'      => array(),
        'ver'       => WC_EL_INV_VERSION,
        'in_footer' => true,
        'register'  => true,
        'enqueue'   => $wc_el_inv_isPopPluginPage,
    );

    $wc_el_inv_scripts[] = array(
        'handle'    => 'wc_el_inv_wizard',
        'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/wizard.js'),
        'deps'      => array('jquery', 'wc_el_inv_swal2'),
        'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
        'in_footer' => true,
        'enqueue'   => ($wc_el_inv_isPopPluginPage && $tab === 'wizard'),
    );

    $wc_el_inv_scripts[] = array(
        'handle'    => 'wc_el_inv_usage_consent',
        'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/usage-consent.js'),
        'deps'      => array('jquery'),
        'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
        'in_footer' => true,
        'enqueue'   => ($wc_el_inv_isPopPluginPage && in_array((string)$tab, array('', 'general'), true) && class_exists('\WcElectronInvoice\UsageConsent')),
    );

    $wc_el_inv_scripts[] = array(
        'handle'    => 'wc_el_inv_integration',
        'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/integration.js'),
        'deps'      => array('jquery', 'wc_el_inv_swal2'),
        'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
        'in_footer' => true,
        'enqueue'   => ($wc_el_inv_isPopPluginPage && $tab === 'integration'),
    );

    // The feedback survey is left out of a channel-vertical package.
    if (\WcElectronInvoice\Functions\packageShips('deactivation-survey')) {
        $wc_el_inv_scripts[] = array(
            'handle'    => 'wc_el_inv_deactivate',
            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/deactivate-survey.js'),
            'deps'      => array('jquery'),
            'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'in_footer' => true,
            'enqueue'   => $wc_el_inv_isPluginsPage,
        );
    }

    $wc_el_inv_scripts = array_merge($wc_el_inv_scripts, array(
        array(
            'handle'    => 'wc_el_inv_admin',
            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/admin.js'),
            'deps'      => array('underscore', 'jquery', 'wc_el_inv_swal2'),
            'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'in_footer' => true,
            // Only on POP's own screens, see isPopAdminScreen().
            'enqueue'   => \WcElectronInvoice\Functions\isPopAdminScreen(),
        ),

        // Admin actions of the invoice channels a channel-vertical package does not target (SdI via POP, KSeF,
        // Zoho): the script is left out of such a package.
        ...(\WcElectronInvoice\Functions\packageShips('other-channels') ? array(
            array(
                'handle'    => 'wc_el_inv_other_channels_admin',
                'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/other-channels-admin.js'),
                'deps'      => array('wc_el_inv_admin'),
                'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
                'in_footer' => true,
                'enqueue'   => \WcElectronInvoice\Functions\isPopAdminScreen(),
            ),
        ) : array()),

        array(
            'handle'    => 'wc_el_inv_datepicker',
            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl('assets/js/datePicker.js'),
            'deps'      => array('underscore', 'jquery', 'jquery-ui-datepicker'),
            'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'in_footer' => true,
            'register'  => true,
        ),
    ));

    // DatePicker Language.
    if (file_exists(\WcElectronInvoice\Plugin::getPluginDirPath("/assets/js/datepicker-lang/datepicker-{$wc_el_inv_lang}.js"))) {
        $wc_el_inv_scripts[] = array(
            'handle'    => 'datepicker-lang',
            'file'      => \WcElectronInvoice\Plugin::getPluginDirUrl("/assets/js/datepicker-lang/datepicker-{$wc_el_inv_lang}.js"),
            'dir'       => 'datepicker-lang',
            'deps'      => array('jquery', 'jquery-ui-datepicker'),
            'ver'       => $wc_el_inv_dev ? time() : WC_EL_INV_VERSION,
            'in_footer' => true,
            'register'  => true,
        );
    }
}

return apply_filters('wc_el_inv-scripts_list', $wc_el_inv_scripts);
