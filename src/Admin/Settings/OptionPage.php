<?php
/**
 * OptionPage.php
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

namespace WcElectronInvoice\Admin\Settings;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Plugin;
use WcElectronInvoice\Wizard;
use function WcElectronInvoice\Functions\checkOptions;
use function WcElectronInvoice\Functions\requestField;
use function WcElectronInvoice\Functions\sanitize;
use function WcElectronInvoice\Functions\sanitizedField;

/**
 * Class OptionPage
 *
 * @since  1.0.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class OptionPage extends OptionFields
{
    /**
     * Instance
     *
     * @since 1.0.0
     *
     * @var object The instance of the class
     */
    private static $instance;

    /**
     * Holds the values to be used in the fields callbacks
     *
     * @since 1.0.0
     *
     * @var array
     */
    public $options;

    /**
     * Option Key
     *
     * @since 1.0.0
     *
     * @var string
     */
    public static string $optionKey = 'wc_el_inv-settings-';

    /**
     * The options group name
     *
     * @since 1.0.0
     *
     * @var string
     */
    public string $optionsName = 'wc_el_inv_options';

    /**
     * Menu Page Title
     *
     * @since 1.0.0
     *
     * @var string The text to be displayed in the title tags of the page when the menu is selected
     */
    private $menuPageTitle;

    /**
     * Menu Title
     *
     * @since 1.0.0
     *
     * @var string The text to be used for the menu
     */
    private $menuTitle;

    /**
     * Capability
     *
     * @since 1.0.0
     *
     * @var string The capability required for this menu to be displayed to the user.
     */
    private $capability;

    /**
     * Menu Slug
     *
     * @since 1.0.0
     *
     * @var string The slug name to refer to this menu by
     */
    private $menuSlug;

    /**
     * Callback Function
     *
     * @since 1.0.0
     *
     * @var string The function to be called to output the content for this page.
     */
    private $callback;

    /**
     * Menu icon
     *
     * @since 1.0.0
     *
     * @var string The icon for this page.
     */
    private $icon;

    /**
     * Contains arguments for sub menu page
     *
     * @since 1.0.0
     *
     * @var array
     */
    private $subPageArgs = array();

    /**
     * Whether the sections and fields of the open tab have been defined.
     *
     * @since 7.2.0
     *
     * @var bool
     */
    private $fieldsDefined = false;

    /**
     * Contains arguments for tabs
     *
     * @since 1.0.0
     *
     * @var array
     */
    public $tabs = array();

    /**
     * No sent invoice count
     *
     * @var bool|mixed|void
     */
    public static $noSentCount = false;

    /**
     * Constructor
     *
     * @since 1.0.0
     */
    private function __construct()
    {
        // Load Localisation files. Not before "init" (#470): the page can be built while the plugins load (Zoho and KSeF
        // read the license key through it), when the language of the user is not known yet; the "init" bootstrap of
        // index.php loads them.
        if (did_action('init') || doing_action('init')) {
            \WcElectronInvoice\Plugin::load_plugin_textdomain();
        }

        // Setting data setup
        $this->setup();
        $this->options = $this->getOptions();
    }

    /**
     * Setting data setup
     *
     * @since 1.0.0
     */
    private function setup()
    {
        // Args for menu page
        // The page is titled after the plugin that is running (its name in the plugin header), not a fixed text.
        $this->menuPageTitle = esc_html(\WcElectronInvoice\Functions\pluginDisplayName());
        // manage_options or min role shop_manager "manage_woocommerce"
        $this->capability = apply_filters('wc_el_inv-options-capability', Plugin::$capability);
        $this->menuSlug   = 'wc_el_inv-options-page';
        $this->callback   = array($this, 'createPage');
        $this->icon       = $this->menuIcon();

        // The settings fields are the ones of the open tab, and the tab is read from a link that carries a nonce: both
        // need WordPress to have defined the nonce functions, which it does after the plugins are loaded. The page may be
        // built before that (the first caller of OptionPage::init() decides), so the fields are defined at "init".
        // The translated texts of the page (menu title, tabs) are prepared there too (#470): translations load at "init".
        if (did_action('init')) {
            $this->defineSectionFields();
        } else {
            add_action('init', array($this, 'defineSectionFields'), 0);
        }
    }

    /**
     * Define the sections and fields of the open tab.
     *
     * Runs once, at "init" (or at once when the page is built later than that).
     *
     * @since 7.2.0
     */
    public function defineSectionFields()
    {
        if ($this->fieldsDefined) {
            return;
        }
        $this->fieldsDefined = true;

        // This runs at "init" priority 0, before the bootstrap of index.php loads the translations: load them first.
        if (! is_textdomain_loaded(WC_EL_INV_TEXTDOMAIN)) {
            \WcElectronInvoice\Plugin::load_plugin_textdomain();
        }

        $this->menuTitle = esc_html__('POP', WC_EL_INV_TEXTDOMAIN);
        $this->tabs      = include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/settings/pageSettingsTabs.php');

        // parent setup
        parent::sectionFields();
    }

    /**
     * The entries of the admin menu under the plugin, with the address of each tab.
     *
     * Built when the menu is, not before: the address of a tab carries a nonce, which exists only after "init".
     *
     * @since 7.2.0
     */
    private function setSubmenuArgs()
    {
        // Args for sub menu pages
        $this->subPageArgs['sub_menu_page'] = array(
            array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html__('General', WC_EL_INV_TEXTDOMAIN),
                'menuTitle'   => esc_html__('General', WC_EL_INV_TEXTDOMAIN),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('general'),
                'function'    => null,
            ),
            array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html__('Checkout', WC_EL_INV_TEXTDOMAIN),
                'menuTitle'   => esc_html__('Checkout', WC_EL_INV_TEXTDOMAIN),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('provider-integration'),
                'function'    => null,
            ),
            array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html__('Numeration', WC_EL_INV_TEXTDOMAIN),
                'menuTitle'   => esc_html__('Numeration', WC_EL_INV_TEXTDOMAIN),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('numeration'),
                'function'    => null,
            ),
            array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html__('Documents', WC_EL_INV_TEXTDOMAIN),
                'menuTitle'   => esc_html__('Documents', WC_EL_INV_TEXTDOMAIN),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('invoice'),
                'function'    => null,
            ),
            array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html__('Advanced', WC_EL_INV_TEXTDOMAIN),
                'menuTitle'   => esc_html__('Advanced', WC_EL_INV_TEXTDOMAIN),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('advanced'),
                'function'    => null,
            ),
            array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html__('Invoices', WC_EL_INV_TEXTDOMAIN),
                'menuTitle'   => esc_html__('Invoices', WC_EL_INV_TEXTDOMAIN),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('xml'),
                'function'    => null,
            ),
        );

        $loadedAddonTitle = \WcElectronInvoice\Functions\packageShips('other-channels')
            ? \WcElectronInvoice\OtherChannels::loadedAddonTitle()
            : null;
        if (null !== $loadedAddonTitle &&
            current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))
        ) {
            $addonPageTitle = $loadedAddonTitle;

            $this->subPageArgs['sub_menu_page'][] = array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html($addonPageTitle),
                'menuTitle'   => esc_html($addonPageTitle),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('addon'),
                'function'    => null,
            );
        }

        $this->subPageArgs['sub_menu_page'][] = array(
            'parent_slug' => $this->menuSlug,
            'page_title'  => esc_html__('Integrations', WC_EL_INV_TEXTDOMAIN),
            'menuTitle'   => esc_html__('Integrations', WC_EL_INV_TEXTDOMAIN),
            'capability'  => $this->capability,
            'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('integration'),
            'function'    => null,
        );

        $uidOption = (int)get_option('pop_account_user_id', false);
        if (! $uidOption) {
            $this->subPageArgs['sub_menu_page'][] = array(
                'parent_slug' => $this->menuSlug,
                'page_title'  => esc_html__('Wizard setup', WC_EL_INV_TEXTDOMAIN),
                'menuTitle'   => esc_html__('Wizard setup', WC_EL_INV_TEXTDOMAIN),
                'capability'  => $this->capability,
                'menuSlug'    => \WcElectronInvoice\Admin\AdminRoute::slug('wizard', array('wizard' => 'init')),
                'function'    => null,
            );
        }

        do_action('wc_el_inv-add_item_menu_main', $this);
    }

    /**
     * Get Plugin Capability
     *
     * @return string
     */
    public function getPluginCapability()
    {
        return $this->capability;
    }

    /**
     * Admin bar link
     *
     * @param \WP_Admin_Bar $adminBar
     *
     * @since 1.0.0
     *
     */
    public function adminToolbar(\WP_Admin_Bar $adminBar)
    {
        // The same capability the settings menu asks for (a role is not a capability).
        if (! is_user_logged_in() || ! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
            return;
        }

        if (! $adminBar instanceof \WP_Admin_Bar) {
            return;
        }

        $uidOption  = (int)get_option('pop_account_user_id', false);
        $licenseKey = $this->getOptions('license_key') ?? null;
        $connected  = (bool)($licenseKey || $uidOption);
        $status     = $connected ? 'active' : 'not-active' . ' ' . WC_EL_INV_ENV;

        $env   = get_option('wc_el_inv_environment', 'live');
        $isDev = ('dev' === WC_EL_INV_ENV);

        if ($isDev) {
            $this->menuTitle = $this->menuTitle . ' - ' . WC_EL_INV_ENV;
            $status          = "development" . ' environment-' . $env;

            if (in_array($env, ['live', 'sandbox'], true)) {
                $this->menuTitle = $this->menuTitle .": ". ucfirst($env);
            }
        } else {
            if (in_array($env, ['live', 'sandbox'], true)) {
                $this->menuTitle = $this->menuTitle . ': ' . ucfirst($env);
                $status          = $status . ' environment-' . $env;
            }
        }

        $adminBar->add_menu(array(
            'id'    => $this->optionsName,
            'title' => $this->adminBarTitle($env, $connected, $isDev),
            'href'  => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('general')),
            'meta'  => array(
                'class' => $status,
                'title' => wp_strip_all_tags($this->menuTitle),
            ),
        ));
        // Sum menu link
        $adminBar->add_menu(array(
            'parent' => $this->optionsName,
            'id'     => $this->optionsName . '-general',
            'title'  => esc_html__('General', WC_EL_INV_TEXTDOMAIN),
            'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('general')),
        ));
        $adminBar->add_menu(array(
            'parent' => $this->optionsName,
            'id'     => $this->optionsName . '-provider-integration',
            'title'  => esc_html__('Checkout', WC_EL_INV_TEXTDOMAIN),
            'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('provider-integration')),
        ));
        $adminBar->add_menu(array(
            'parent' => $this->optionsName,
            'id'     => $this->optionsName . '-numeration',
            'title'  => esc_html__('Numeration', WC_EL_INV_TEXTDOMAIN),
            'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('numeration')),
        ));
        $adminBar->add_menu(array(
            'parent' => $this->optionsName,
            'id'     => $this->optionsName . '-invoice',
            'title'  => esc_html__('Documents', WC_EL_INV_TEXTDOMAIN),
            'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('invoice')),
        ));
        $adminBar->add_menu(array(
            'parent' => $this->optionsName,
            'id'     => $this->optionsName . '-advanced',
            'title'  => esc_html__('Advanced', WC_EL_INV_TEXTDOMAIN),
            'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('advanced')),
        ));
        $adminBar->add_menu(array(
            'parent' => $this->optionsName,
            'id'     => $this->optionsName . '-xml',
            'title'  => esc_html__('Invoices', WC_EL_INV_TEXTDOMAIN),
            'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('xml')),
        ));
        $loadedAddonTitle = \WcElectronInvoice\Functions\packageShips('other-channels')
            ? \WcElectronInvoice\OtherChannels::loadedAddonTitle()
            : null;
        if (null !== $loadedAddonTitle &&
            current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))
        ) {
            $adminBar->add_menu(array(
                'parent' => $this->optionsName,
                'id'     => $this->optionsName . '-addon',
                'title'  => esc_html($loadedAddonTitle),
                'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('addon')),
            ));
        }

        $adminBar->add_menu(array(
            'parent' => $this->optionsName,
            'id'     => $this->optionsName . '-integration',
            'title'  => esc_html__('Integrations', WC_EL_INV_TEXTDOMAIN),
            'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('integration')),
        ));

        $uidOption = (int)get_option('pop_account_user_id', false);
        if (! $uidOption) {
            $adminBar->add_menu(array(
                'parent' => $this->optionsName,
                'id'     => $this->optionsName . '-wizard',
                'title'  => esc_html__('Wizard setup', WC_EL_INV_TEXTDOMAIN),
                'href'   => esc_url(\WcElectronInvoice\Admin\AdminRoute::url('wizard', array('wizard' => 'init'))),
            ));
        }

        do_action('wc_el_inv-add_item_menu_toolbar', $adminBar, $this);
    }

    /**
     * Get key
     *
     * Local URL-signing secret for the document download/view endpoints. Historically only
     * ever set when connecting a POP account (Wizard::setLicense()), which meant it stayed
     * empty - and every action that depends on it stayed hidden or broken - for accounts
     * that only use local invoice generation without connecting. Generated lazily here on
     * first use so it always exists regardless of connection state, consistent with local
     * generation not requiring a POP account.
     *
     * @return string
     */
    public static function getK()
    {
        $key = get_option('wc_el_inv-secret-api-key');
        if (! $key) {
            $key = wp_generate_password(32, false);
            update_option('wc_el_inv-secret-api-key', $key);
        }

        return $key;
    }

    /**
     * Sidebar menu icon: the last "P" mark from the POP logo, single flat
     * fill so WP-admin can recolor it to match the current color scheme
     * (per the add_menu_page() convention for base64 SVG icons).
     *
     * @return string
     */
    private function menuIcon(): string
    {
        $path = Plugin::getPluginDirPath('/assets/images/pop-mark-mono.svg');
        if (! file_exists($path)) {
            return '';
        }

        $svg = \WcElectronInvoice\Functions\fsGetContents($path);
        if (false === $svg) {
            return '';
        }

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Admin bar title: the same POP mark inlined (colored via currentColor, so it
     * follows the badge's white text) plus a WP-style environment pill (SANDBOX/LIVE,
     * colored by connection state) and, only in dev builds, a separate outline DEV
     * badge - keeping the plugin build channel and the account API environment as
     * two independent signals instead of merging them into one color.
     *
     * @param string $env       'sandbox' or 'live', the account's API environment.
     * @param bool   $connected Whether a POP account/license is connected.
     * @param bool   $isDev     Whether this is a dev build (WC_EL_INV_ENV === 'dev').
     *
     * @return string
     */
    private function adminBarTitle(string $env, bool $connected, bool $isDev): string
    {
        $icon = '<svg class="wc_el_inv-admin-bar-icon" viewBox="517.47 -15 297.53 384.96" width="12" height="15" '
            . 'fill="currentColor" aria-hidden="true"><path d="M770.4306,28.9313c11.7138,11.7179,21.5695,24.2895,'
            . '29.5694,37.6659V0h-66.0993c12.9365,7.8831,25.1259,17.531,36.5298,28.9313Z"/><path d="M748.1233,51.7456c'
            . '-24.4263-24.576-53.9357-36.872-88.5396-36.872-35.2578,0-65.2531,12.296-89.9971,36.872-24.7428,24.5851'
            . '-37.1138,54.3374-37.1138,89.2683v213.9511h57.2481l.001-112.069c18.7527,16.8207,42.0414,25.2276,69.8618,'
            . '25.2276,34.6038,0,64.1132-12.3709,88.5396-37.1149,24.4171-24.7418,36.6289-54.737,36.6289-89.9948,0-34.'
            . '9309-12.2118-64.6832-36.6289-89.2683ZM707.6142,189.771c-13.5856,13.4265-29.5957,20.1353-48.0305,20.'
            . '1353-19.4066,0-35.9027-6.7087-49.4881-20.1353-13.5833-13.4175-20.3738-29.6683-20.3738-48.757,0-18.755,'
            . '6.7904-34.9309,20.3738-48.5141,13.5854-13.5855,30.0814-20.3782,49.4881-20.3782,18.4348,0,34.4449,'
            . '6.7927,48.0305,20.3782,13.5831,13.5832,20.3738,29.7591,20.3738,48.5141,0,19.0887-6.7906,35.3395-'
            . '20.3738,48.757Z"/></svg>';

        $label = '<span class="screen-reader-text">' . esc_html__('POP', WC_EL_INV_TEXTDOMAIN) . '</span>';

        $pillClass = 'wc_el_inv-admin-bar-pill';
        $pillClass .= ! $connected ? ' is-disconnected' : ('sandbox' === $env ? ' is-sandbox' : ' is-live');
        $pillLabel = 'sandbox' === $env
            ? esc_html__('Sandbox', WC_EL_INV_TEXTDOMAIN)
            : esc_html__('Live', WC_EL_INV_TEXTDOMAIN);
        $pill = '<span class="' . esc_attr($pillClass) . '">' . strtoupper($pillLabel) . '</span>';

        $devBadge = $isDev
            ? '<span class="wc_el_inv-admin-bar-devbadge">' . esc_html__('DEV', WC_EL_INV_TEXTDOMAIN) . '</span>'
            : '';

        return $icon . $label . $pill . $devBadge;
    }

    /**
     * Return Options
     *
     * @param string $singleKey
     * @param bool   $allowedHtml
     *
     * @return array|bool|mixed|string $option The value of the option retrieved from the options array / single key
     *                                 value or false
     * @since 1.0.0
     *
     */
    public function getOptions($singleKey = '', $allowedHtml = false)
    {
        $options = get_option($this->optionsName);

        if (! empty($options) && is_array($options)) {
            if ('' === $singleKey) {
                return (array)$options;
            } else {
                if (isset($options[self::$optionKey . $singleKey])) {
                    if (! $allowedHtml) {
                        return \WcElectronInvoice\Functions\sanitize($options[self::$optionKey . $singleKey]);
                    } else {
                        return $options[self::$optionKey . $singleKey];
                    }
                }
            }
        }

        return false;
    }

    /**
     * Set Option
     *
     * @param $key
     * @param $value
     *
     * @return bool
     * @since 1.0.0
     */
    public function setOption($key, $value)
    {
        $options = get_option($this->optionsName);
        $update  = false;

        if (! empty($options) && is_array($options)) {
            if ('' !== $key && array_key_exists(self::$optionKey . $key, $options)) {
                // Old value
                $oldValue = $this->getOptions($key);

                // Standardize the values for the control.
                if (is_int($value)) {
                    $oldValue = (int)$oldValue;
                } elseif (is_string($value)) {
                    $oldValue = (string)$oldValue;
                }

                if ($value !== $oldValue) {
                    $currentValue                     = \WcElectronInvoice\Functions\sanitize($value);
                    $options[self::$optionKey . $key] = $currentValue;
                    $update                           = update_option($this->optionsName, $options);
                }
            }
        }

        return $update;
    }

    /**
     * getOptionJsonCollections
     *
     * @return mixed
     */
    public function getOptionJsonCollections()
    {
        $options = get_option($this->optionsName) ?? array();
        if (! empty($options)) {
            // Unset import field
            unset($options['wc_el_inv-settings-import_collections']);
            unset($options['wc_el_inv-settings-invoice_vies_check']);
        }

        // WC integration default options key
        $optionsKeyDefault = $this->wcIntegrationOptionKeys();
        $wcOptions         = array();
        foreach ($optionsKeyDefault as $key) {
            $wcOptions[$key] = get_option($key) ?? '';
        }

        $options = array_merge((array)$options, $wcOptions);

        return wp_json_encode((array)$options);
    }

    /**
     * The plugin options kept outside the settings array that the export carries and the import restores: the
     * only options (besides the ones of the component below) the general tab of the settings form may write.
     *
     * @return string[]
     */
    private function wcIntegrationOptionKeys(): array
    {
        return array(
            // General store
            'wc_el_inv-general_store_country',
            'wc_el_inv-general_store_sm_country',
            'wc_el_inv-general_store_your_name',
            'wc_el_inv-general_store_your_surname',
            'wc_el_inv-general_store_company_name',
            'wc_el_inv-general_store_vat_number',
            'wc_el_inv-general_store_tax_regime',
            'wc_el_inv-province_business_register_office',
            'wc_el_inv-rea_registration_number',
            'wc_el_inv-liquidation_status',
            'wc_el_inv-general_store_phone',
            'wc_el_inv-general_store_email',
            'wc_el_inv-general_store_vat_number_transmitter',
            'wc_el_inv-general_store_phone_transmitter',
            'wc_el_inv-general_store_email_transmitter',
            // Reverse charge
            'wc_el_inv-invoice_vies_check',
            'wc_el_inv-global_active_reverse_charge',
            'wc_el_inv-reverse_charge_tax_class',
            'wc_el_inv-ue_private_nature_code',
            'wc_el_inv-ue_private_normative_reference',
            'wc_el_inv-ue_company_nature_code',
            'wc_el_inv-ue_company_normative_reference',
            'wc_el_inv-ue_company_no_vies_nature_code',
            'wc_el_inv-ue_company_no_vies_normative_reference',
            'wc_el_inv-extra_ue_private_nature_code',
            'wc_el_inv-extra_ue_private_normative_reference',
            'wc_el_inv-extra_ue_company_nature_code',
            'wc_el_inv-extra_ue_company_normative_reference',
            // Automatic sending
            'wc_el_inv-automatic_sending_status',
            'wc_el_inv-enable_automatic_sending',
            'wc_el_inv-automatic_sending_time',
            // Webhook
            'wc_el_inv-enable_pop_webhook',
            'wc_el_inv-pop_webhook_id',
            'wc_el_inv-automatic_sending_webhook_status',
            'wc_el_inv-enable_automatic_sending_webhook',
            'wc_el_inv-automatic_sending_webhook_time',
        );
    }

    /**
     * The options the general tab of the settings form (or an import of an export) may write by name: the keys of
     * wcIntegrationOptionKeys() and the ones of the components that add a field to that tab. A key posted under any
     * other name is never turned into an option name.
     *
     * @return string[]
     */
    private function generalTabOptionKeys(): array
    {
        $keys = $this->wcIntegrationOptionKeys();

        if (\WcElectronInvoice\Functions\packageShips('germany-bundle')) {
            foreach (array_keys(\WcElectronInvoice\GermanyBundle::wizardConfigurationRules()) as $key) {
                $keys[] = 'wc_el_inv-' . $key;
            }
        }

        return $keys;
    }

    /**
     * Register and add settings
     *
     * @since 1.0.0
     */
    public function pageOptionsInit()
    {
        register_setting(
        // A settings group name. Should correspond to a whitelisted option key name.
            $this->optionsName . '_group',
            // The name of an option to sanitize and save.
            $this->optionsName,
            // The option is an array; its value is sanitized by the callback, scalars in depth.
            array(
                'type'              => 'array',
                'sanitize_callback' => array($this, 'sanitizeOptions'),
            )
        );

        /**
         * Add option and fields
         *
         * @since 1.0.0
         */
        $this->setAllSectionAndFields();
    }

    /**
     * Add options page
     *
     * @see   https://codex.wordpress.org/Function_Reference/add_menu_page
     *
     * @since 1.0.0
     */
    public function addPluginPage()
    {
        // This is the page "Settings".
        add_menu_page(
        // The text to be displayed in the title tags of the page when the menu is selected.
            $this->menuPageTitle,
            // The text to be used for the menu.
            $this->menuTitle,
            // The capability required for this menu to be displayed to the user.
            $this->capability,
            // The slug name to refer to this menu by (should be unique for this menu).
            $this->menuSlug,
            // The function to be called to output the content for this page.
            $this->callback,
            // The url to the icon to be used for this menu.
            $this->icon
        );

        /**
         * Add sub menu pages
         *
         * @since 1.0.0
         */
        $this->submenuPage();
    }

    /**
     * Add sub menu pages
     *
     * @param $subPageArgs
     *
     * @since 1.0.0
     *
     */
    private function addPluginSubmenuPage($subPageArgs)
    {
        if (empty($subPageArgs) || sizeof($subPageArgs) == 0) {
            return;
        }

        // This is the Sub page "Settings"
        foreach ($subPageArgs as $args) {
            add_submenu_page(
            // The slug name for the parent menu (or the file name of a standard WordPress admin page).
                $args['parent_slug'],
                // The text to be displayed in the title tags of the page when the menu is selected.
                $args['page_title'],
                // The text to be used for the menu.
                $args['menuTitle'],
                // The capability required for this menu to be displayed to the user.
                $args['capability'],
                // The slug name to refer to this menu by (should be unique for this menu).
                $args['menuSlug'],
                // The function that displays the page content for the menu page.
                $args['function'] ? array($this, $args['function']) : null
            );
        }
    }

    /**
     * Add sub menu page
     *
     * @return bool
     * @since 1.0.0
     *
     */
    public function submenuPage()
    {
        $this->setSubmenuArgs();

        if (empty($this->subPageArgs) || sizeof($this->subPageArgs) == 0) {
            return false;
        }

        // Add sub menu pages
        $this->addPluginSubmenuPage($this->subPageArgs['sub_menu_page']);
    }

    /**
     * Setting all section and fields
     *
     * @since 1.0.0
     */
    public function setAllSectionAndFields()
    {
        // Add section and fields
        $this->addSectionAndFields(
            $this->sectionAndFieldsOptions()
        );
    }

    /**
     * Add sections and fields in the settings
     *
     * @param array $sectionFields
     *
     * @return bool
     * @since 1.0.0
     *
     */
    private function addSectionAndFields(array $sectionFields)
    {
        if (empty($sectionFields) || count($sectionFields) === 0) {
            return false;
        }

        // Add the section settings.
        if (! empty($sectionFields['section'])) {
            $sectionsArgs = array_filter($sectionFields['section']);
            if (! empty($sectionsArgs)) {
                foreach ($sectionsArgs as $key => $section) {
                    // Check section title structure.
                    if (is_array($sectionFields['section'][$key]['section_title'])) {
                        $titleString  = $sectionFields['section'][$key]['section_title'][1] ?? '';
                        $sectionTitle = sprintf(
                            $sectionFields['section'][$key]['section_title'][0] ?? '',
                            $titleString
                        );
                    } else {
                        $sectionTitle = $sectionFields['section'][$key]['section_title'];
                    }

                    add_settings_section(
                    // Slug-name to identify the section. Used in the 'id' attribute of tags.
                        $sectionFields['section'][$key]['section_id'],
                        // Formatted title of the section. Shown as the heading for the section.
                        $sectionTitle,
                        // Function that echos out any content at the top of the section (between heading and fields).
                        $sectionFields['section'][$key]['section_callback'],
                        // The slug-name of the settings page on which to show the section.
                        $sectionFields['section'][$key]['section_page']
                    );
                }
            }
        }

        // Add the fields
        if (! empty($sectionFields['fields'])) {
            $fieldsArgs = array_filter($sectionFields['fields']);
            if (! empty($fieldsArgs)) {
                foreach ($fieldsArgs as $field) {
                    // Check empty field
                    if (empty($field)) {
                        continue;
                    }

                    add_settings_field(
                    // Slug-name to identify the field. Used in the 'id' attribute of tags.
                        $field['field_id'],
                        // Formatted title of the field. Shown as the label for the field during output.
                        wp_kses($field['field_title'], array(
                            'h4'    => array(),
                            'br'    => true,
                            'small' => true,
                            'span'  => array(
                                'class' => true,
                            ),
                        )),
                        // Function that fills the field with the desired form inputs. The function should echo its output.
                        $field['field_callback'],
                        // The slug-name of the settings page on which to show the section.
                        $field['field_page'],
                        // The slug-name of the section of the settings page.
                        $field['field_section'],
                        ! empty($field['field_args']) ? $field['field_args'] : array()
                    );
                }
            }
        }
    }

    /**
     * Check Actiore tab.
     *
     * @param $tabs
     *
     * @return string The active tab
     * @since 1.0.0
     *
     */
    public function checkPageTab($tabs)
    {
        $tab    = \WcElectronInvoice\Admin\AdminRoute::tab();
        $wizard = \WcElectronInvoice\Admin\AdminRoute::wizard();

        // Default active tab
        $activeTab = 'general';
        if ($tab && is_array($tabs)) {
            if (array_key_exists($tab, $tabs)) {
                $activeTab = $tab;
            }
        }

        if ('init' === $wizard) {
            // Show wizard template
            $activeTab = 'wizard';
        }

        return $activeTab;
    }

    /**
     * Page tabs
     *
     * @since 1.0.0
     */
    public function pageTab()
    {
        $tab    = \WcElectronInvoice\Admin\AdminRoute::tab();
        $wizard = \WcElectronInvoice\Admin\AdminRoute::wizard();
        if ('init' === $wizard || 'wizard' === $tab) {
            return;
        }

        $active = $this->checkPageTab($this->tabs);
        $output = '';

        if (! empty($this->tabs)) {
            $output = '<ul class="wc_el_inv__tabs active_' . $active . '">';
            $icon   = null;
            foreach ($this->tabs as $key => $tab) {
                $tabUrl = 'wizard' === $key
                    ? \WcElectronInvoice\Admin\AdminRoute::url('wizard', array('wizard' => 'init'))
                    : \WcElectronInvoice\Admin\AdminRoute::url((string) $key);

                if (is_array($tab['header']) && ! empty($tab['header'])) {
                    if ('provider-integration' === $key) {
                        $icon = ! checkOptions('checkout') ? '<span title="' . esc_html__('Complete the fields in the "Checkout" tab',
                                WC_EL_INV_TEXTDOMAIN) . '" class="field-verification">' . \WcElectronInvoice\Functions\popActionIcon('x') . '</span>' : '';
                    } elseif ('numeration' === $key) {
                        $icon = ! checkOptions('numeration') ? '<span title="' . esc_html__('Complete the fields in "Numeration"',
                                WC_EL_INV_TEXTDOMAIN) . '" class="field-verification">' . \WcElectronInvoice\Functions\popActionIcon('x') . '</span>' : '';
                    } else {
                        $icon = null;
                    }

                    $output .= sprintf('<li class="wc_el_inv__tabs--item %s">%s<a class="%s" href="%s">%s%s</a></li>',
                        "tab-{$key}",
                        $icon,
                        $key === $active ? 'active' : '',
                        $tabUrl,
                        isset($tab['header'][0]) ? $tab['header'][0] : '', // icon
                        $tab['header'][1] // label
                    );
                } else {
                    if (isset($tab['header'])) {
                        $output .= sprintf('<li class="wc_el_inv__tabs--item"><a class="%s" href="%s">%s</a></li>',
                            $key === $active ? 'active' : '',
                            $tabUrl,
                            $tab['header']
                        );
                    }
                }
            }
            $output .= '</ul>';

            // Warning info: the add-ons of the invoice channels this package does not target add theirs.
            if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
                $output .= \WcElectronInvoice\OtherChannels::tabNotice((string) $active);
                // Normative references that cite the DPR 633/72 or the DL 331/93, repealed from 1/1/2027 (#458).
                $output .= \WcElectronInvoice\OtherChannels::tuIvaSettingsNotice((string) $active);
            }
        }

        echo wp_kses($output, \WcElectronInvoice\Functions\pageTabsAllowedHtml());
    }

    /**
     * Options page callback
     *
     * @since 1.0.0
     */
    public function createPage()
    {
        $active          = $this->checkPageTab($this->tabs);
        $submit          = isset($this->tabs[$active]['submit']) ? $this->tabs[$active]['submit'] : true;
        // "wizard=init" forces the wizard tab, which has no entry in the tabs while the account is connected (see
        // inc/settings/pageSettingsTabs.php): use the section id the entry would have, so the wrapper class stays the same.
        $sectionId       = isset($this->tabs[$active]['section_id']) ? $this->tabs[$active]['section_id'] : "setting_section_{$active}";
        // Wrapper classes of the loaded add-ons of the invoice channels this package does not target.
        $ficAddonClass   = '';
        $arubaAddonClass = '';
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $ficAddonClass   = \WcElectronInvoice\OtherChannels::addonWrapperClass(\WcElectronInvoice\Integrations::CHANNEL_FIC);
            $arubaAddonClass = \WcElectronInvoice\OtherChannels::addonWrapperClass(\WcElectronInvoice\Integrations::CHANNEL_ARUBA);
        }
        $uidOption       = (int)get_option('pop_account_user_id', false);
        $noConnect       = ! $uidOption ? 'pop_not_connected' : 'pop_connected';

        // POP Notifications: the feed is left out of a channel-vertical package, see RemoteNotifications.
        $notifications      = \WcElectronInvoice\Functions\packageShips('remote-notifications')
            ? \WcElectronInvoice\RemoteNotifications::get()
            : false;
        $notificationsClass = $notifications ? 'have_notifications' : '';
        if ($notifications) {
            add_action('wc_el_inv-plugin_header_notice', function () use ($notifications) {
                echo wp_kses($notifications, \WcElectronInvoice\RemoteNotifications::allowedHtml());
            });
        }
        ?>

        <div class="wc_el_inv-wrapper no-js <?php echo esc_attr("{$notificationsClass} {$ficAddonClass} {$arubaAddonClass} current-{$sectionId}"); ?>">
            <form class="wc_el_inv-form <?php echo esc_attr($noConnect); ?>" id="options_form" name="options_form"
                  method="post" action="options.php">
                <input name="tab" type="hidden" value="<?php echo esc_attr($active); ?>">
                <header class="wc_el_inv__header">
                    <div id="icon-themes" class="icon32"></div>
                    <h2>
                        <img class="pop-logo" title="<?php echo esc_html__('POP', WC_EL_INV_TEXTDOMAIN); ?>"
                             src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/pop.svg'); ?>">
                        <small class="version">v<?php echo esc_attr(WC_EL_INV_VERSION); ?></small>
                        <?php do_action('wc_el_inv-plugin_header_license_info'); ?>
                    </h2>
                    <?php if (phpversion() < 7.4) : ?>
                        <p class="php_version">
                            <?php esc_html_e('POP 4.0.0 made some changes that require PHP 7.4. it is recommended to update the PHP version.',
                                WC_EL_INV_TEXTDOMAIN) ?>
                        </p>
                    <?php endif; ?>
                </header>

                <div class="wrap">
                    <?php do_action('wc_el_inv-plugin_header_notice'); ?>
                </div>

                <?php $this->pageTab(); ?>
                <?php
                // This hidden setting fields.
                settings_fields(
                // A settings group name. This should match the group name used in register_setting().
                    $this->optionsName . '_group'
                );
                // Prints out all settings sections added to a particular settings page.
                do_settings_sections(
                // The slug name of the page whos settings sections you want to output.
                    $this->menuSlug
                );

                /**
                 * Before closing Settings Form
                 *
                 * @since 3.2.4
                 */
                do_action('wc_el_inv-before_closing_settings_form');

                if ($submit) {
                    // A submit button.
                    submit_button(
                    // The text of the button (defaults to 'Save Changes').
                        esc_html__('Save data', WC_EL_INV_TEXTDOMAIN)
                    );
                }
                ?>
            </form>

            <?php
            /**
             * After Settings Form
             *
             * @since 1.0.0
             */
            do_action('wc_el_inv-after_settings_form');
            ?>
        </div>

        <?php
    }

    /**
     * Sub menu page
     *
     * @since 1.0.0
     */
    function subMenuPageCreate()
    {
    }

    /**
     * The posted settings form, or an empty array when the request is not a verified submission of it
     * (see Functions\verifiedSettingsPost()).
     *
     * @return array
     */
    private function verifiedSettingsPost(): array
    {
        return \WcElectronInvoice\Functions\verifiedSettingsPost($this->optionsName);
    }

    /**
     * Sanitize and Store each setting field as needed
     *
     * @param $input
     *
     * @return array|bool|string
     * @since 1.0.0
     *
     */
    public function sanitizeOptions($input)
    {
        // Extra fields of the settings form, only from a verified submission of it.
        $post = $this->verifiedSettingsPost();

        $this->sanitizeWCIntegrationOptions($post);

        // Save environment setting
        $env = \WcElectronInvoice\Functions\requestField($post, 'wc_el_inv_environment');
        if ($env && in_array($env, ['live', 'sandbox'], true)) {
            update_option('wc_el_inv_environment', $env);
        }

        $tab   = \WcElectronInvoice\Functions\requestField($post, 'tab', 'key');
        $input = (array)$input;

        // Unset export field
        unset($input['wc_el_inv-settings-export_collections']);

        // Only the plugin's own settings are accepted from the form: any other posted key is dropped.
        $input = array_filter($input, function ($key) {
            return \WcElectronInvoice\Functions\isPluginOptionKey($key);
        }, ARRAY_FILTER_USE_KEY);
        // Get import data: it is only the source of an import, never an option, so it is taken out of the input
        // before anything is sanitized or stored.
        $importData = $input['wc_el_inv-settings-import_collections'] ?? null;
        unset($input['wc_el_inv-settings-import_collections']);

        // Sanitize input
        $sanitizedValue = \WcElectronInvoice\Functions\sanitize($input);
        // A value that is an array is sanitized in depth, whatever the keys under it.
        if (is_array($sanitizedValue)) {
            $sanitizedValue = array_map('\WcElectronInvoice\Functions\sanitizeNestedOptionValues', $sanitizedValue);
            // sanitize() cleans a first-level text only under a `wc_el_inv-` key: a text under the other accepted
            // prefix (`wc_el_inv_`) is cleaned here. No field of the form posts such a key, so no text with line
            // breaks is affected; numbers and booleans are kept.
            foreach ($sanitizedValue as $key => $item) {
                if (is_string($item) && 0 !== strpos((string)$key, 'wc_el_inv-')) {
                    $sanitizedValue[$key] = sanitize_text_field($item);
                }
            }
        }

        // The stored options are the base the submitted values are merged into: none on the very first save.
        // The first save takes the same path as the next ones, so its values are sanitized too.
        if (! is_array($this->options)) {
            $this->options = array();
        }
        $currentOptions  = $sanitizedValue;
        $previousOptions = $this->options;

        // Set import data as current options
        if ($importData) {
            // Only the plugin's own options are accepted, sanitized like the form input.
            $currentOptions = \WcElectronInvoice\Functions\sanitizeImportedOptions(json_decode((string)$importData, true));
        }
        // The import field is never stored, not even when the imported JSON carries it.
        if (is_array($currentOptions)) {
            unset($currentOptions['wc_el_inv-settings-import_collections']);
        }

        if (! empty($currentOptions) && is_array($currentOptions)) {
            // Update old value
            foreach ($currentOptions as $key => $option) {
                // Current $_POST data
                if (isset($currentOptions[$key]) && $currentOptions[$key] !== ($this->options[$key] ?? null)) {
                    $this->options[$key] = $currentOptions[$key];
                }

                // Set Fallback number is setOption not save
                if ($key === 'wc_el_inv-settings-number_next_credit_note') {
                    update_option("number_next_credit_note", $option);
                }
                if ($key === 'wc_el_inv-settings-number_next_credit_note_receipt') {
                    update_option("number_next_credit_note_receipt", $option);
                }

                $checkBoxesNumeration  = array(
                    'wc_el_inv-settings-reset_numerations_year_change',
                    'wc_el_inv-settings-suffix_year_invoice_number',
                    'wc_el_inv-settings-numeration_credit_note_active',
                    'wc_el_inv-settings-numeration_credit_note_receipt_active',
                );
                $checkBoxesInvoice     = array(
                    'wc_el_inv-settings-disable_invoice_number_order_zero',
                    'wc_el_inv-settings-remove_product_from_invoice_is_total_zero',
                    'wc_el_inv-settings-invoice_description_type',
                    'wc_el_inv-settings-invoice_product_meta',
                    'wc_el_inv-settings-add_stamp_duty',
                    'wc_el_inv-settings-stamp_duty_paid_customer',
                    'wc_el_inv-settings-add_rivalsa_inps',
                    'wc_el_inv-settings-add_rivalsa_inps_paid_customer',
                    'wc_el_inv-settings-invoice_in_my_orders',
                    'wc_el_inv-settings-invoice_via_email',
                    'wc_el_inv-settings-invoice_html',
                    'wc_el_inv-settings-invoice_saving_directory_xml_enable',
                );
                $checkBoxesIntegration = array(
                    'wc_el_inv-settings-invoice_choice_type',
                    'wc_el_inv-settings-invoice_disable_pec_sdi',
                    'wc_el_inv-settings-invoice_disable_cf',
                    'wc_el_inv-settings-invoice_active_js_cf_check',
                );

                // When input is checkbox if not isset value is null
                // Forced off value
                // !! invoice tab and numeration have checkbox !!
                if ('invoice' === $tab || 'numeration' === $tab) {
                    if (! array_key_exists($key, $currentOptions) &&
                        ! isset($currentOptions[$key]) &&
                        null === $currentOptions[$key] &&
                        'on' === $currentOptions[$key]
                    ) {
                        // check ??
                        $this->options[$key] = 'off';
                    } else {
                        foreach ($this->options as $optionKey => $value) {
                            if ('numeration' === $tab) {
                                foreach ($checkBoxesNumeration as $name) {
                                    if (isset($this->options[$name]) && 'on' === $this->options[$name] && ! isset($currentOptions[$name])) {
                                        $this->options[$name] = 'off';
                                    }
                                }
                            } elseif ('invoice' === $tab) {
                                foreach ($checkBoxesInvoice as $name) {
                                    if (isset($this->options[$name]) && 'on' === $this->options[$name] && ! isset($currentOptions[$name])) {
                                        $this->options[$name] = 'off';
                                    }
                                }
                                // The select is only part of the form for an Italian shop: when it is not posted the
                                // stored value is left as it is.
                                $selectKey = 'wc_el_inv-settings-invoice_ref_normative_N4_nature';
                                if (isset($this->options[$selectKey]) && isset($currentOptions[$selectKey]) && $currentOptions[$selectKey] !== $this->options[$selectKey]) {
                                    $this->options[$selectKey] = $currentOptions[$selectKey];
                                }
                            }

                            if (isset($this->options[$optionKey]) && ! isset($currentOptions[$optionKey]) && 'off' === $this->options[$optionKey]) {
                                $this->options[$key] = $currentOptions[$key];
                            }
                        }
                    }
                } elseif ('provider-integration' === $tab) {
                    // When input is checkbox if not isset value is null
                    // Forced off value
                    // !! provider-integration have checkbox !!
                    if (! array_key_exists($key, $currentOptions) &&
                        ! isset($currentOptions[$key]) &&
                        null === $currentOptions[$key] &&
                        'on' === $currentOptions[$key]
                    ) {
                        // check ??
                        $this->options[$key] = 'off';
                    } else {
                        foreach ($this->options as $optionKey => $value) {
                            foreach ($checkBoxesIntegration as $name) {
                                if (isset($this->options[$name]) && 'on' === $this->options[$name] && ! isset($currentOptions[$name])) {
                                    $this->options[$name] = 'off';
                                }
                            }
                        }
                    }
                    foreach ($currentOptions as $optionKey => $value) {
                        if (isset($this->options[$optionKey]) && $this->options[$optionKey] !== $value) {
                            $this->options[$optionKey] = $value;
                        }
                    }
                } elseif ('general' === $tab) {
                    foreach ($currentOptions as $optionKey => $value) {
                        if (isset($this->options[$optionKey]) && $this->options[$optionKey] !== $value) {
                            $this->options[$optionKey] = $value;
                        }

                        // Wc integration options: only the plugin's own "wc_el_inv-..." options.
                        // The name of the option is never built from the form alone: it must be one of the options
                        // the general tab (and an export) carries.
                        if (\WcElectronInvoice\Functions\isPluginOptionKey($optionKey) && false === strpos($optionKey, '-settings-') && in_array($optionKey, $this->generalTabOptionKeys(), true)) {
                            update_option($optionKey, $value);
                        }
                    }
                }
            }

            // Merge options
            if ($currentOptions) {
                $this->options = array_merge($this->options, $currentOptions);
            }
        }

        // The import text is not kept: a value stored by an older version is removed by this save.
        unset($this->options['wc_el_inv-settings-import_collections']);

        // Italian customers, lines without VAT: an incomplete choice is not stored (#532).
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $this->options = \WcElectronInvoice\ItalianZeroRate::sanitizeSettings($this->options, $previousOptions);
        }

        // Tax code of a private customer: only one of the five choices is kept, a form or an import carrying anything
        // else falls back to the default. An option that is not there stays absent (nothing is written for it).
        $taxCodeKey = self::$optionKey . \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::SETTING_KEY;
        if (array_key_exists($taxCodeKey, $this->options)) {
            $this->options[$taxCodeKey] = \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::sanitizeSetting($this->options[$taxCodeKey]);
        }

        // Update configurations
        $config = $this->updatePopConfigurations($this->options);
        if ($config && $config->options) {
            $this->options = $config->options;
        }

        // Update license API key. Only the General form posts the license keys: when the stored options have no
        // license key (a new installation, another tab) there is nothing to hand to the wizard.
        $licenseKey = $this->options['wc_el_inv-settings-license_key'] ?? null;
        if (null !== $licenseKey && $licenseKey !== ($this->options['wc_el_inv-settings-key'] ?? null)) {
            $wizard = new Wizard();
            $wizard->setLicense($licenseKey);
            // update level
            \WcElectronInvoice\Wizard::popGetUserLevel(true);
        }

        // Warn when a manually set next-number is lower than the last assigned in the current series.
        $numberSeriesFields = [
            'wc_el_inv-settings-number_next_invoice' => 'number_next_invoice',
            'wc_el_inv-settings-number_next_receipt' => 'number_next_receipt',
        ];
        $postedOptions = isset($post[$this->optionsName]) && is_array($post[$this->optionsName]) ? $post[$this->optionsName] : [];
        $manualResetFields = [
            'wc_el_inv_manual_reset_number_next_invoice' => [
                'legacy_option_key' => 'wc_el_inv-settings-manual_reset_number_next_invoice',
                'number_field_key'  => 'wc_el_inv-settings-number_next_invoice',
                'option_key'        => 'number_next_invoice',
            ],
            'wc_el_inv_manual_reset_number_next_receipt' => [
                'legacy_option_key' => 'wc_el_inv-settings-manual_reset_number_next_receipt',
                'number_field_key'  => 'wc_el_inv-settings-number_next_receipt',
                'option_key'        => 'number_next_receipt',
            ],
        ];

        // Receipts always use their own separate numbering sequence; enforce minimum 1.
        $receiptKey = 'wc_el_inv-settings-number_next_receipt';
        if (isset($this->options[$receiptKey]) && (int)$this->options[$receiptKey] < 1) {
            $this->options[$receiptKey] = 1;
        }

        $manualResetApplied = [];
        foreach ($manualResetFields as $fieldKey => $config) {
            $optionKey      = $config['option_key'];
            $legacyOptionKey = $config['legacy_option_key'];
            $numberFieldKey = $config['number_field_key'];
            $resetRequested = (
                (! empty($post[$fieldKey]) && 'on' === (string)$post[$fieldKey])
                ||
                (! empty($postedOptions[$legacyOptionKey]) && 'on' === (string)$postedOptions[$legacyOptionKey])
                ||
                (! empty($this->options[$legacyOptionKey]) && 'on' === (string)$this->options[$legacyOptionKey])
            );
            $setValue       = isset($postedOptions[$numberFieldKey]) ? (int)$postedOptions[$numberFieldKey] : 0;
            if ($setValue < 1 && isset($this->options[OptionPage::$optionKey . $optionKey])) {
                $setValue = (int)$this->options[OptionPage::$optionKey . $optionKey];
            }

            if ($resetRequested && $setValue >= 1 && function_exists('\WcElectronInvoice\Functions\registerManualNumerationResetForSeries')) {
                $this->options = \WcElectronInvoice\Functions\registerManualNumerationResetForSeries($optionKey, $setValue, $this->options);
                $manualResetApplied[$optionKey] = true;
            }

            unset($this->options[$fieldKey], $this->options[$legacyOptionKey]);
        }

        $numberOverrideWarnings = [];
        foreach ($numberSeriesFields as $fieldKey => $optionKey) {
            $setValue = isset($this->options[$fieldKey]) ? (int)$this->options[$fieldKey] : 0;
            if (! empty($manualResetApplied[$optionKey])) {
                continue;
            }

            if ($setValue >= 1 && function_exists('\WcElectronInvoice\Functions\getLastAssignedInvoiceCandidateForSeries')) {
                $candidate    = \WcElectronInvoice\Functions\getLastAssignedInvoiceCandidateForSeries($optionKey);
                $lastAssigned = (int)$candidate['number'];
                if ($lastAssigned > 0 && $setValue <= $lastAssigned) {
                    $numberOverrideWarnings[$optionKey] = [
                        'set_value'    => $setValue,
                        'last_assigned' => $lastAssigned,
                        'will_use'     => $lastAssigned + 1,
                    ];
                }
            }
        }
        if (! empty($numberOverrideWarnings)) {
            set_transient('wc_el_inv-number-next-override-warning', $numberOverrideWarnings, 60);
        }

        // Save extra data.
        $this->saveExtraData();

        // Update message: only after a verified submission of the settings form. It is set here, at the very end
        // (saving can take a few seconds because of the remote license checks) and not when the class is created,
        // where the nonce functions are not loaded yet. It is shown once, on the page WordPress redirects to.
        if ('update' === ($post['action'] ?? '') && ! empty($post[$this->optionsName])) {
            set_transient('wc_el_inv-options-saved-message',
                esc_html__('Options saved successfully!', WC_EL_INV_TEXTDOMAIN), MINUTE_IN_SECONDS);
        }

        return $this->options;
    }

    /**
     * sanitizeWCIntegrationOptions
     *
     * @param $postData
     *
     * @return void
     */
    public function sanitizeWCIntegrationOptions($postData)
    {
        $sanitizedValue = sanitize($postData);
        $tab            = requestField($postData, 'tab', 'key');
        if ('advanced' === $tab) {
            // advanced default options key
            $optionsKeyDefault = array(
                // Reverse charge
                'wc_el_inv-invoice_vies_check',
                'wc_el_inv-global_active_reverse_charge',
                'wc_el_inv-reverse_charge_tax_class',
                'wc_el_inv-ue_private_nature_code',
                'wc_el_inv-ue_private_normative_reference',
                'wc_el_inv-ue_company_nature_code',
                'wc_el_inv-ue_company_normative_reference',
                'wc_el_inv-ue_company_no_vies_nature_code',
                'wc_el_inv-ue_company_no_vies_normative_reference',
                'wc_el_inv-extra_ue_private_nature_code',
                'wc_el_inv-extra_ue_private_normative_reference',
                'wc_el_inv-extra_ue_company_nature_code',
                'wc_el_inv-extra_ue_company_normative_reference',
                // Automatic sending
                'wc_el_inv-automatic_sending_status',
                'wc_el_inv-enable_automatic_sending',
                'wc_el_inv-automatic_sending_time',
                // Webhook
                'wc_el_inv-enable_pop_webhook',
                'wc_el_inv-pop_webhook_id',
                'wc_el_inv-automatic_sending_webhook_status',
                'wc_el_inv-enable_automatic_sending_webhook',
                'wc_el_inv-automatic_sending_webhook_time',
            );

            /**
             * Filter default options key
             */
            $optionsKey = apply_filters('wc_el_inv-provider-integration-fields-key', $optionsKeyDefault);
            if (empty($optionsKey)) {
                $optionsKey = $optionsKeyDefault;
            }

            if (! empty($optionsKey)) {
                foreach ($optionsKey as $key) {
                    // $sanitizedValue is the options array this callback has just sanitized: read it as it is.
                    $value = sanitizedField($sanitizedValue, $key, 'raw', false);
                    if ('wc_el_inv-global_active_reverse_charge' === $key && 1 === (int)$value ||
                        'wc_el_inv-invoice_vies_check' === $key && 1 === (int)$value ||
                        'wc_el_inv-enable_automatic_sending' === $key && 1 === (int)$value ||
                        'wc_el_inv-enable_pop_webhook' === $key && 1 === (int)$value ||
                        'wc_el_inv-enable_automatic_sending_webhook' === $key && 1 === (int)$value
                    ) {
                        update_option($key, 'yes');
                    } else {
                        update_option($key, $value);
                    }
                }
            }
        }
    }

    /**
     * updatePopConfigurations
     *
     * @return false|object
     */
    public function updatePopConfigurations($options)
    {
        $tab = requestField($this->verifiedSettingsPost(), 'tab', 'key');
        if ('provider-integration' === $tab) {
            $uidOption = (int)get_option('pop_account_user_id', false);
            if ($uidOption) {
                $wizard = new Wizard();
                // The license key is only in the stored options once it was saved: otherwise the wizard reads it itself.
                $config = $wizard->updateConfig($options['wc_el_inv-settings-license_key'] ?? null);

                // Set license_key from API
                if (property_exists($config, 'license_key') && isset($config->license_key)) {
                    $options['wc_el_inv-settings-license_key'] = $config->license_key;
                    $options['wc_el_inv-settings-key']         = $config->license_key;
                }

                return (object)array(
                    'config'  => $config,
                    'options' => $options,
                );
            }
        }

        return false;
    }

    /**
     * Save Extra Data.
     *
     * @since 1.0.0
     */
    public function saveExtraData()
    {
        $active    = $this->checkPageTab($this->tabs);
        $uidOption = (int)get_option('pop_account_user_id', false);

        // Key data saved: only the license key is read here, so read just that entry and sanitize it
        // instead of filtering the whole posted options array.
        $settingsPost  = $this->verifiedSettingsPost();
        $postedOptions = (isset($settingsPost[$this->optionsName]) && is_array($settingsPost[$this->optionsName])) ?
            $settingsPost[$this->optionsName] : [];
        $Lkey = (isset($postedOptions['wc_el_inv-settings-license_key']) && is_scalar($postedOptions['wc_el_inv-settings-license_key'])) ?
            sanitize_text_field((string)$postedOptions['wc_el_inv-settings-license_key']) : null;

        $secretApiKey = null;
        if (isset($Lkey) && '' !== $Lkey) {
            // reset allowedAddon and repeat the check
            \WcElectronInvoice\Plugin::allowedAddon(true);
            $currentLicense = get_option('wc_el_inv-license_check');
            if (! $currentLicense) {
                // Old data
                $currentLicense = get_transient('wc_el_inv-license_check');
                update_option('wc_el_inv-license_check', $currentLicense);
                delete_transient('wc_el_inv-license_check');
            }

            $licenseKey = OptionPage::init()->getOptions('license_key');
            $getK       = self::getK() ?: false;

            if (! $currentLicense || ($licenseKey !== $Lkey) || ! $getK) {
                if ($licenseKey !== $Lkey) {
                    update_option('wc_el_inv-license_check', null);
                }
            }

            if ('general' === $active &&
                array_key_exists('wc_el_inv-settings-key', $postedOptions)
            ) {
                if (! $currentLicense && ! $secretApiKey) {
                    // Delete license transient.
                    delete_option('wc_el_inv-license_check');
                    if (! $uidOption) {
                        update_option('wc_el_inv-secret-api-key', '');
                    }
                }
            }
        } else {
            delete_option('wc_el_inv-license_check');
            if (! $uidOption) {
                update_option('wc_el_inv-secret-api-key', '');
            }
        }
    }

    /**
     * Instance
     *
     * @param null
     *
     * @return OptionPage|object The Class Instance
     * @since 1.0.0
     *
     */
    public static function init()
    {
        if (null === self::$instance) {
            self::$instance = new self;
        }

        return self::$instance;
    }
}
