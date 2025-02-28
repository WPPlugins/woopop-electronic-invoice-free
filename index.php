<?php
/**
 * POP – Electronic Invoices & Legal Documents Generator for eCommerce (ex-WooPop)
 *
 * Plugin Name: POP – Electronic Invoices & Legal Documents Generator for eCommerce (ex-WooPop)
 * Plugin URI: https://popapi.io/
 * Description: POP automatically configures your e-commerce to comply with European tax regulations. Your e-commerce can generate electronic invoices in XML format and, thanks to our APIs, automatically transmit them to your accounting software and tax authorities.
 *
 * Version: 6.0.0
 * Author: POP
 * Author URI: https://popapi.io/
 *
 * WC requires at least: 4.0
 * WC tested up to: 9.x.x
 * License GPL 2 Text
 * Domain: el-inv
 *
 * Copyright (C) 2025 POP <info@popapi.io>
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

// Is localhost?
$whitelist   = array('127.0.0.1', '::1');
$isLocalhost = isset($_SERVER['REMOTE_ADDR']) && in_array($_SERVER['REMOTE_ADDR'], $whitelist);
if (! defined('IS_LOCALHOST')) {
    define("IS_LOCALHOST", $isLocalhost);
}

// Define mode
if (! defined('WC_EL_INV_ENV')) {
    define('WC_EL_INV_ENV', 'prod');
}

// Plugin default config
define('WC_EL_INV_NAME', 'POP Electronic Invoice');
define('WC_EL_INV_TEXTDOMAIN', 'el-inv');
define('WC_EL_INV_VERSION', '6.0.0');
define('WC_EL_INV_VERSION_CLASS', str_replace('.', '_', WC_EL_INV_VERSION));
define('WC_EL_INV_PLUGIN_DIR', basename(plugin_dir_path(__FILE__)));
define('WC_EL_INV_DIR', plugin_dir_path(__FILE__));
define('WC_EL_INV_URL', plugin_dir_url(__FILE__));

// Plugin environments config
$config = untrailingslashit(__DIR__ . '/config/environments/' . WC_EL_INV_ENV . '.php');
if(! $isLocalhost && 'dev' === WC_EL_INV_ENV && ! file_exists($config)) {
    echo sprintf('<div class="notice notice-error"><p><b>%s</b> %s</p></div>',
        esc_html__('POP - Development mode error:', WC_EL_INV_TEXTDOMAIN),
        esc_html__("file not exist > " . __DIR__ . '/config/environments/' . WC_EL_INV_ENV . '.php', WC_EL_INV_TEXTDOMAIN)
    );
    return;
}
require_once $config;

// Base Requirements.
require_once untrailingslashit(WC_EL_INV_DIR . 'src/Plugin.php');
require_once untrailingslashit(WC_EL_INV_DIR . 'requires.php');
require_once untrailingslashit(WC_EL_INV_DIR . 'addon/init.php');

// Register the activation and deactivation hook.
register_activation_hook(__FILE__, array('WcElectronInvoice\\Activate', 'activate'));
register_deactivation_hook(__FILE__, array('WcElectronInvoice\\Deactivate', 'deactivate'));

// Set priority for "plugin-information".
$tab      = \WcElectronInvoice\Functions\filterInput($_GET, 'tab');
$plugin   = \WcElectronInvoice\Functions\filterInput($_GET, 'plugin');
$priority = 10;
if ('plugin-information' === $tab && 'woopop-electronic-invoice' === $plugin) {
    $priority = PHP_INT_MAX;
}

// Plugin Init.
add_action('init', function () {
    // Load Localisation files.
    \WcElectronInvoice\Plugin::load_plugin_textdomain();

    // Register WooCommerce provider (default)
    if (\WcElectronInvoice\Functions\isWooCommerceActive()) {
        $ordersProviderQuery = \WcElectronInvoice\Providers\OrderQuery::instance();
        $ordersProviderQuery->register_provider(new \WcElectronInvoice\WooCommerce\Providers\OrdersProvider());
    }

    // Providers not active, lets notice.
    if (! \WcElectronInvoice\Functions\haveAnActiveProvider()) {
        \WcElectronInvoice\Functions\pluginNotice();
    }

    // Init - Check and set the next number
    \WcElectronInvoice\Functions\setNextNumber();

    // Reset numerations
    \WcElectronInvoice\Functions\resetNumerationsOnYearChange();

    $filters = array();

    // Global filter
    $filters = array_merge(
        $filters,
        include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/filters.php')
    );
    // Admin filter
    if (is_admin()) {
        $filters = array_merge(
            $filters,
            include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/filtersAdmin.php')
        );
    } // Front filter
    else {
        $filters = array_merge(
            $filters,
            include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/filtersFront.php')
        );
    }

    // Loader init.
    $init = new WcElectronInvoice\Init(new WcElectronInvoice\Loader(), $filters);
    $init->init();

    // Settings plugin init.
    \WcElectronInvoice\Admin\Settings\OptionPage::init();
}, $priority);

// After core init
// @hooked integrations
do_action('wc_el_inv-after_init');

// WooCommerce Support for High-Performance Order Storage
add_action('before_woocommerce_init', function () {
    if (\WcElectronInvoice\Functions\isWooCommerceActive()) {
        if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
                'custom_order_tables',
                __FILE__,
                true
            );
        }
    }
});
