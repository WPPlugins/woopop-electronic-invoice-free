<?php
/**
 * POP – E-invoicing Suite for WooCommerce: SdI, PEPPOL, KSeF
 *
 * Plugin Name: POP – E-invoicing Suite for WooCommerce: SdI, PEPPOL, KSeF
 * Plugin URI: https://popapi.io/
 * Description: Turn WooCommerce orders into compliant electronic invoices: generate XML and PDF for free, then send
 * them to SdI (Italy), PEPPOL (Belgium and the EU), KSeF (Poland) or ZUGFeRD (Germany), with fiscal data collected
 * at checkout.
 *
 * Version: 7.4.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: POP
 * Author URI: https://popapi.io/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: el-inv
 *
 * WC requires at least: 4.0
 * WC tested up to: 10.x.x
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

// Define mode
if (! defined('WC_EL_INV_ENV')) {
    define('WC_EL_INV_ENV', 'prod');
}

// Plugin default config. Guarded so that, when a second POP e-invoicing plugin
// briefly runs this file before the activation guard below sends it home, it does
// not warn about redefining these two constants.
if (! defined('WC_EL_INV_NAME')) {
    define('WC_EL_INV_NAME', 'POP Electronic Invoice');
}
if (! defined('WC_EL_INV_TEXTDOMAIN')) {
    define('WC_EL_INV_TEXTDOMAIN', 'el-inv');
}

// Channel-vertical target config: present only in a per-channel package (injected
// by build-dist.sh from build/targets.json), absent in the core plugin. Defines
// WC_EL_INV_TARGET_CHANNEL / WC_EL_INV_TARGET_LOCKED_COUNTRY before anything reads them.
$wc_el_inv_targetConfig      = trailingslashit(__DIR__) . 'config/target.php';
$wc_el_inv_wcElInvIsVertical = is_readable($wc_el_inv_targetConfig);
if ($wc_el_inv_wcElInvIsVertical) {
    require_once $wc_el_inv_targetConfig;
}

// A channel-vertical package shares option keys and hooks with the generic POP
// plugin and with every other vertical: only one may run per site. If another POP
// e-invoicing plugin is already active, show an admin notice and stop here, before
// this plugin defines WC_EL_INV_VERSION or loads any shared code. The core plugin
// carries no config/target.php, passes false, and never yields.
require_once trailingslashit(__DIR__) . 'src/Functions/Target.php';
if ('' !== \WcElectronInvoice\Functions\popInvoicingActivationConflict($wc_el_inv_wcElInvIsVertical, null)) {
    add_action('admin_notices', '\WcElectronInvoice\Functions\popInvoicingConflictNotice');

    return;
}

define('WC_EL_INV_VERSION', '7.4.0');
define('WC_EL_INV_VERSION_CLASS', str_replace('.', '_', WC_EL_INV_VERSION));
define('WC_EL_INV_PLUGIN_DIR', basename(plugin_dir_path(__FILE__)));
define('WC_EL_INV_PLUGIN_BASENAME', plugin_basename(__FILE__));
define('WC_EL_INV_DIR', plugin_dir_path(__FILE__));
define('WC_EL_INV_URL', plugin_dir_url(__FILE__));

// Plugin environments config (strict: no fallback to prod)
$wc_el_inv_rawEnv        = (string)WC_EL_INV_ENV;
$wc_el_inv_configBaseDir = trailingslashit(__DIR__) . 'config/environments/';

// Allow only safe env identifiers to avoid unexpected file resolution.
if (! preg_match('/^[a-zA-Z0-9_-]+$/', $wc_el_inv_rawEnv)) {
    if (is_admin()) {
        add_action('admin_notices', function () {
            $title   = esc_html__('POP - Environment configuration error:', WC_EL_INV_TEXTDOMAIN);
            $message = esc_html__('Invalid environment identifier configured in WC_EL_INV_ENV.', WC_EL_INV_TEXTDOMAIN);
            echo wp_kses_post('<div class="notice notice-error"><p><strong>' . $title . '</strong> ' . $message . '</p></div>');
        });
    }

    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
    error_log('[POP] Invalid WC_EL_INV_ENV value: ' . $wc_el_inv_rawEnv);

    return;
}

$wc_el_inv_configPath = $wc_el_inv_configBaseDir . $wc_el_inv_rawEnv . '.php';

if (! is_readable($wc_el_inv_configPath)) {
    if (is_admin()) {
        add_action('admin_notices', function () use ($wc_el_inv_configPath) {
            $title   = esc_html__('POP - Environment configuration error:', WC_EL_INV_TEXTDOMAIN);
            $message = sprintf(
                // translators: %s: absolute path of the missing/unreadable configuration file.
                esc_html__('Missing or unreadable configuration file: %s', WC_EL_INV_TEXTDOMAIN),
                esc_html($wc_el_inv_configPath)
            );
            echo wp_kses_post('<div class="notice notice-error"><p><strong>' . $title . '</strong> ' . $message . '</p></div>');
        });
    }

    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
    error_log('[POP] Environment config missing/unreadable: ' . $wc_el_inv_configPath);

    return;
}

require_once $wc_el_inv_configPath;

// Api routes of the invoice channels a channel-vertical package does not target: the file is left out of such a package.
if (is_readable(trailingslashit(__DIR__) . 'config/other-channels.php')) {
    require_once trailingslashit(__DIR__) . 'config/other-channels.php';
}

// Api route of the document bundle flow: the file is left out of a package that is not for Germany.
if (is_readable(trailingslashit(__DIR__) . 'config/germany-bundle.php')) {
    require_once trailingslashit(__DIR__) . 'config/germany-bundle.php';
}

// Base Requirements.
require_once untrailingslashit(WC_EL_INV_DIR . 'src/Plugin.php');
require_once untrailingslashit(WC_EL_INV_DIR . 'requires.php');

// Channel-vertical: lock the shop country to the target on every option read/write.
// No-op unless config/target.php defined WC_EL_INV_TARGET_LOCKED_COUNTRY.
\WcElectronInvoice\Functions\registerTargetCountryLock();

// Channel-vertical: copy the options this package renamed from the names an older install
// (the generic POP plugin) stored them under. No-op in the core plugin.
\WcElectronInvoice\Functions\migrateRenamedOptions();

require_once untrailingslashit(WC_EL_INV_DIR . 'addon/init.php');

\WcElectronInvoice\Cli\InvoiceCommand::register();

// Register the activation and deactivation hook.
register_activation_hook(__FILE__, array('WcElectronInvoice\\Activate', 'activate'));
register_deactivation_hook(__FILE__, array('WcElectronInvoice\\Deactivate', 'deactivate'));

// Plugin Init.
add_action('init', function () {

    if (method_exists(\WcElectronInvoice\Plugin::class, 'load_plugin_textdomain')) {
        // Load Localisation files.
        \WcElectronInvoice\Plugin::load_plugin_textdomain();
    }

    // Register WooCommerce provider (default)
    if (\WcElectronInvoice\Functions\isWooCommerceActive()) {
        $ordersProviderQuery = \WcElectronInvoice\Providers\OrderQuery::instance();
        $ordersProviderQuery->register_provider(new \WcElectronInvoice\WooCommerce\Providers\OrdersProvider());
    }

    // Anonymous usage data, only after the site owner opts in (UsageConsent), and the lifecycle
    // ping that reports it. Both are left out of channel-vertical packages (build/targets.json
    // exclude_paths), so every use checks that the class exists.
    if (class_exists(\WcElectronInvoice\UsageConsent::class)) {
        \WcElectronInvoice\UsageConsent::init();
    }
    if (class_exists(\WcElectronInvoice\InstallPing::class)) {
        \WcElectronInvoice\InstallPing::init();
    }

    // FIC/Aruba/SdI-PEC send-credit retry queue (schedules + self-heals its own WP-Cron job).
    // Absent on a channel-vertical build that excludes addon/to (see build/targets.json
    // exclude_paths) - none of its only callers ship there, so the class itself is excluded too.
    if (class_exists(\WcElectronInvoice\SendCreditRetryQueue::class)) {
        \WcElectronInvoice\SendCreditRetryQueue::init();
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

    // Load providers
    do_action('wc_el_inv-enqueue_orders_provider');
    do_action('wc_el_inv-enqueue_taxes_provider');
    do_action('wc_el_inv-enqueue_products_provider');

    // Settings plugin init.
    \WcElectronInvoice\Admin\Settings\OptionPage::init();

    // Providers not active, lets notice.
    if (! \WcElectronInvoice\Functions\haveAnActiveProvider()) {
        \WcElectronInvoice\Functions\pluginNotice();
    }
}, 10);

// After plugin bootstrap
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

/** ---------------------------------------------------------------------------------------------------------------- **/
/**
 * POP checkout > WooCommerce Block
 */
// Init editor block: when the block editor opens a page that holds the checkout block.
add_filter('replace_editor', function ($replace, $post) {
    if (\WcElectronInvoice\Functions\isWooCommerceActive()) {
        \WcElectronInvoice\WooCommerce\Fields\InvoiceFields::popCheckoutBlockEditorInit($post);
    }

    return $replace;
}, 10, 2);
// Init frontend block
add_action('template_redirect', function () {
    if (\WcElectronInvoice\Functions\isWooCommerceActive()) {
        $checkoutID = wc_get_page_id('checkout');
        if ($checkoutID && has_block('woocommerce/checkout', get_post_field('post_content', $checkoutID))) {
            if (is_checkout()) {
                \WcElectronInvoice\WooCommerce\Fields\InvoiceFields::popCheckoutBlockInit();
            }
        }
    }
});
// Validation
// use hook: woocommerce_store_api_cart_errors
add_action('init', function () {
    \WcElectronInvoice\WooCommerce\Fields\InvoiceFields::popCheckoutBlockValidationInit();
});
// Save meta
// use hook: woocommerce_store_api_checkout_update_order_from_request
add_action('init', function () {
    \WcElectronInvoice\WooCommerce\Fields\InvoiceFields::popCheckoutBlockSaveData();
});
/** ---------------------------------------------------------------------------------------------------------------- **/
