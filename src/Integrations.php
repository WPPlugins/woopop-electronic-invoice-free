<?php

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}


use function WcElectronInvoice\Functions\getActiveAddon;
use function WcElectronInvoice\Functions\getListKeyValue;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Integrations
 */
class Integrations
{
    /**
     * $addonPlugins
     *
     * @var string[]
     */
    public static $addonPlugins = array();

    /**
     * Addons product sku code
     *
     * @var string[]
     */
    public static $addonListCode = [
        'WP-POP-FIC'     => 'fattureincloud',
        'WP-POP-FIC-RC'  => 'fattureincloud-receipts',
        'WP-POP-FIC-MS'  => 'fattureincloud-stock',
        'WP-POP-AR'      => 'aruba',
        'WP-POP-SDI-PEC' => 'sdi-pec',
        'WP-POP-CZM-PMS' => 'cozmos', // is this useful?
        'WP-POP-PMPRO'   => 'pmpro',  // is this useful?
    ];

    /**
     * $addonCore
     *
     * @var string[]
     */
    public static $addonCore = array(
        'aruba'                   => WC_EL_INV_DIR . 'addon/to/aruba/index',
        'fattureincloud'          => WC_EL_INV_DIR . 'addon/to/fattureincloud/index',
        'fattureincloud-receipts' => WC_EL_INV_DIR . 'addon/to/fattureincloud-receipts/index',
        'fattureincloud-stock'    => WC_EL_INV_DIR . 'addon/to/fattureincloud-stock/index',
        'sdi-pec'                 => WC_EL_INV_DIR . 'addon/to/sdi-pec/index',
        'cozmos'                  => WC_EL_INV_DIR . 'addon/for/cozmos/index',
        'pmpro'                   => WC_EL_INV_DIR . 'addon/for/pmpro/index',
    );

    /**
     * Construct
     */
    public function __construct($plugins = array())
    {
        self::$addonPlugins = array_merge($plugins, self::$addonPlugins);
    }

    /**
     * haveIntegrationActive
     *
     * @return bool
     */
    public static function  haveIntegrationActive(): bool
    {
        // SDI via POP is not in the list as here we control the activation of
        // third party integrations (FIC, ARUBA, etc...), while SDI via POP is a "native" integration
        $options = [
            'wc_el_inv-addon-fattureincloud',
            'wc_el_inv-addon-sdi-pec',
            'wc_el_inv-addon-aruba',
        ];

        foreach ($options as $option) {
            if (boolval(get_option($option))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Load
     *
     * @return void
     */
    public function load()
    {
        if (! empty(self::$addonPlugins)) {
            add_action('init', [$this, 'disable']);
            add_action('wp_ajax_integration_save_option', [$this, 'save']);
            add_action('wc_el_inv-after_init', [$this, 'init']);
        }
    }

    /**
     * disableAddonPlugin
     *
     * @return void
     */
    public function disable()
    {
        $oneTimeExecutionOption = 'addon_plugins_deactivation_completed';
        if (get_option($oneTimeExecutionOption)) {
            return;
        }

        if (! function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $addonPluginsPath = self::$addonPlugins;
        foreach ($addonPluginsPath as $pluginSlug => $pluginOption) {
            $pluginPath = $pluginSlug . '/index.php';
            if (is_plugin_active($pluginPath)) {
                deactivate_plugins($pluginPath);
                update_option($pluginOption, "1");
            } else {
                update_option($pluginOption, "0");
            }
        }

        update_option($oneTimeExecutionOption, true);
    }

    /**
     * saveAddonIntegration
     *
     * @return void|null
     */
    public function save()
    {
        if (is_admin()) {
            if (! check_ajax_referer('ajax_option_save_nonce', 'security')) {
                return null;
            }

            $optionName  = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST, 'option_name',
                FILTER_UNSAFE_RAW)) ?: '';
            $optionValue = sanitize_text_field(\WcElectronInvoice\Functions\filterInput($_POST, 'option_value',
                FILTER_UNSAFE_RAW)) ?: '';

            if (! empty($optionName)) {
                update_option($optionName, $optionValue);
                wp_send_json(array(
                    'message' => $optionName . ': option saved',
                    'plugin'  => $optionName,
                    'status'  => 1 === (int)$optionValue ? 'active' : 'inactive',
                    'success' => true,
                ));
            } else {
                wp_send_json(array(
                    'message' => 'Empty option name',
                    'plugin'  => null,
                    'status'  => 'inactive',
                    'success' => false,
                ));
            }
        }
    }

    /**
     * init
     *
     * @return void
     */
    public function init()
    {
        // Get allowed addon list
        $allowedAddon = Plugin::allowedAddon();
        $list         = getListKeyValue($allowedAddon, 'item_code', 'status');

        // Get status from list
        $statusFic    = getActiveAddon('WP-POP-FIC', $list);
        $statusFicRc  = getActiveAddon('WP-POP-FIC-RC', $list);
        $statusFicMs  = getActiveAddon('WP-POP-FIC-MS', $list);
        $statusAruba  = getActiveAddon('WP-POP-AR', $list);
        $statusSdiPec = getActiveAddon('WP-POP-SDI-PEC', $list);
        $statusCzmPms = getActiveAddon('WP-POP-CZM-PMS', $list);
        $statusPmPro  = getActiveAddon('WP-POP-PMPRO', $list);

        // Get status option
        $sdiPecActive     = boolval(get_option('wc_el_inv-addon-sdi-pec'));
        $arubaActive      = boolval(get_option('wc_el_inv-addon-aruba'));
        $ficActive        = boolval(get_option('wc_el_inv-addon-fattureincloud'));
        $ficReceiptActive = boolval(get_option('wc_el_inv-addon-fattureincloud-receipts'));
        $ficStockActive   = boolval(get_option('wc_el_inv-addon-fattureincloud-stock'));
        $czmActive        = boolval(get_option('wc_el_inv-addon-cozmos'));
        $pmproActive      = boolval(get_option('wc_el_inv-addon-pmpro'));

        if ($statusFic) {
            if (! $arubaActive && ! $sdiPecActive && $ficActive) {
                require_once untrailingslashit(self::$addonCore['fattureincloud'] . '.php');
            }
        }
        if ($statusFicRc) {
            if (! $arubaActive && ! $sdiPecActive && $ficActive && $ficReceiptActive) {
                require_once untrailingslashit(self::$addonCore['fattureincloud-receipts'] . '.php');
            }
        }
        if ($statusFicMs) {
            if (! $arubaActive && ! $sdiPecActive && $ficActive && $ficStockActive) {
                require_once untrailingslashit(self::$addonCore['fattureincloud-stock'] . '.php');
            }
        }
        if ($statusAruba) {
            if (! $ficActive && ! $sdiPecActive && $arubaActive) {
                require_once untrailingslashit(self::$addonCore['aruba'] . '.php');
            }
        }
        if ($statusSdiPec) {
            if (! $arubaActive && ! $ficActive && $sdiPecActive) {
                require_once untrailingslashit(self::$addonCore['sdi-pec'] . '.php');
            }
        }
        if (\WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive() && $statusCzmPms && $czmActive) {
            require_once untrailingslashit(self::$addonCore['cozmos'] . '.php');
        }
	    if (\WcElectronInvoice\Functions\isPaidMembershipsProActive() && $statusPmPro && $pmproActive) {
		    require_once untrailingslashit(self::$addonCore['pmpro'] . '.php');
	    }
    }
}