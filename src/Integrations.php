<?php

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\WooCommerce\Fields\GeneralFields;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Integrations
 */
class Integrations
{
    public const CHANNEL_NONE   = 'none';
    public const CHANNEL_FIC    = 'fic';
    public const CHANNEL_ARUBA  = 'aruba';
    public const CHANNEL_SDIPEC = 'sdi_pec';
    public const CHANNEL_SDIPOP = 'sdi_pop';
    public const CHANNEL_PEPPOL = 'peppol';
    public const CHANNEL_KSEF   = 'ksef';
    public const CHANNEL_ZOHO   = 'zoho';
    public const ACTIONS_NONE   = 'none';
    public const ACTIONS_SDI    = 'sdi';
    public const ACTIONS_PEPPOL = 'peppol';
    public const ACTIONS_KSEF   = 'ksef';
    public const ACTIONS_ZOHO   = 'zoho';

    /**
     * Option names of the integrations built into POP that have a settings entry point.
     *
     * @var string[]
     */
    public static $addonOptions = array();

    /**
     * Addons product sku code
     *
     * @var string[]
     */
    public static $addonListCode = [
        'WP-POP-CZM-PMS' => 'cozmos', // is this useful?
        'WP-POP-PMPRO'   => 'pmpro',  // is this useful?
    ];

    /**
     * $addonCore
     *
     * @var string[]
     */
    public static $addonCore = array(
        'cozmos'                  => WC_EL_INV_DIR . 'addon/for/cozmos/index',
        'pmpro'                   => WC_EL_INV_DIR . 'addon/for/pmpro/index',
    );

    /**
     * Addon options toggled from the Integrations screen. The ones of the invoice channels that a
     * channel-vertical package does not target come from OtherChannels, which that package leaves out.
     *
     * @var string[]
     */
    private static $supportedAddonOptions = [
        'wc_el_inv-addon-cozmos',
        'wc_el_inv-addon-pmpro',
        'wc_el_inv-addon-peppol-via-pop',
    ];

    /**
     * Membership entrypoints can coexist and must not be normalized as mutually exclusive.
     *
     * @var string[]
     */
    private static $membershipAddonOptions = [
        'wc_el_inv-addon-cozmos',
        'wc_el_inv-addon-pmpro',
    ];

    /**
     * Construct
     *
     * @param string[] $options Option names of the built-in integrations.
     */
    public function __construct($options = array())
    {
        self::$addonOptions = array_merge($options, self::$addonOptions);

        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            self::$addonListCode = array_merge(OtherChannels::addonListCode(), self::$addonListCode);
            self::$addonCore     = array_merge(OtherChannels::addonCore(), self::$addonCore);
        }
    }

    /**
     * Options the Integrations screen may save.
     *
     * @return string[]
     */
    private static function supportedAddonOptions(): array
    {
        $options = self::$supportedAddonOptions;
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $options = array_merge(OtherChannels::supportedOptions(), $options);
        }

        return $options;
    }

    /**
     * Whether the add-on of $channel (Integrations::CHANNEL_FIC, CHANNEL_ARUBA or CHANNEL_SDIPEC) is switched
     * on in the settings. Always false in a package without those add-ons.
     *
     * @param string $channel
     *
     * @return bool
     */
    public static function otherAddonActive(string $channel): bool
    {
        return \WcElectronInvoice\Functions\packageShips('other-channels') && OtherChannels::addonActive($channel);
    }

    /**
     * Whether the main plugin class of the add-on of $channel (Integrations::CHANNEL_FIC, CHANNEL_ARUBA or
     * CHANNEL_SDIPEC) is loaded. Always false in a package without those add-ons.
     *
     * @param string $channel
     *
     * @return bool
     */
    public static function otherAddonLoaded(string $channel): bool
    {
        return \WcElectronInvoice\Functions\packageShips('other-channels') && OtherChannels::addonLoaded($channel);
    }

    /**
     * haveIntegrationActive
     *
     * @return bool
     */
    public static function haveIntegrationActive($integration = null): bool
    {
        // Only the third party integrations count here (see OtherChannels), not the native ones.
        $options = \WcElectronInvoice\Functions\packageShips('other-channels')
            ? OtherChannels::thirdPartyIntegrationOptions()
            : [];

        if ($integration) {
            return boolval(get_option("wc_el_inv-addon-{$integration}"));
        }

        foreach ($options as $option) {
            if (boolval(get_option($option))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Status of the invoice channels this package does not target (none in a package without them): the ones
     * that come before PEPPOL in the channel map, or the ones that come after it.
     *
     * @param bool $beforePeppol
     *
     * @return array<string,bool>
     */
    private static function otherChannelStatuses(bool $beforePeppol): array
    {
        return \WcElectronInvoice\Functions\packageShips('other-channels')
            ? OtherChannels::channelStatuses($beforePeppol)
            : [];
    }

    /**
     * Default priority of the invoice channels this package does not target, before or after PEPPOL.
     *
     * @param bool $beforePeppol
     *
     * @return string[]
     */
    private static function otherChannelPriority(bool $beforePeppol): array
    {
        return \WcElectronInvoice\Functions\packageShips('other-channels')
            ? OtherChannels::priority($beforePeppol)
            : [];
    }

    /**
     * Resolve the active invoicing channel.
     *
     * The result is deterministic and exclusive:
     * one channel or "none".
     *
     * @return string
     */
    public static function resolveActiveInvoiceChannel(): string
    {
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $exclusive = OtherChannels::exclusiveChannel();
            if (null !== $exclusive) {
                return $exclusive;
            }
        }

        $channels = array_merge(
            self::otherChannelStatuses(true),
            [
                self::CHANNEL_PEPPOL => (bool)get_option('wc_el_inv-addon-peppol-via-pop', false) &&
                                        self::isPeppolIntegrationActive(),
            ],
            self::otherChannelStatuses(false)
        );

        $defaultChannels = $channels;
        $channels        = apply_filters('wc_el_inv-invoice_channels_status', $channels);
        if (! is_array($channels)) {
            $channels = $defaultChannels;
        }

        if (! empty($channels[self::CHANNEL_SDIPOP]) && ! empty($channels[self::CHANNEL_PEPPOL])) {
            $shopCountry = self::getNormalizedShopCountry();

            if (self::isSdiCountryContext($shopCountry)) {
                $channels[self::CHANNEL_PEPPOL] = false;
            } elseif (self::isPeppolCountryContext($shopCountry)) {
                $channels[self::CHANNEL_SDIPOP] = false;
            } else {
                $channels[self::CHANNEL_PEPPOL] = false;
            }
        }

        $defaultPriority = array_merge(
            self::otherChannelPriority(true),
            [self::CHANNEL_PEPPOL],
            self::otherChannelPriority(false)
        );

        $priority = apply_filters('wc_el_inv-invoice_channel_priority', $defaultPriority);

        if (! is_array($priority) || empty($priority)) {
            $priority = $defaultPriority;
        }

        foreach ($priority as $channel) {
            if (! is_string($channel) || '' === $channel) {
                continue;
            }
            if (isset($channels[$channel]) && (bool)$channels[$channel]) {
                return (string)$channel;
            }
        }

        return self::CHANNEL_NONE;
    }

    /**
     * Check if the provided channel is the resolved active one.
     *
     * @param string $channel
     *
     * @return bool
     */
    public static function isInvoiceChannelActive(string $channel): bool
    {
        return self::resolveActiveInvoiceChannel() === $channel;
    }

    /**
     * Check if at least one invoicing channel is active.
     *
     * @return bool
     */
    public static function hasAnyInvoiceChannelActive(): bool
    {
        return self::CHANNEL_NONE !== self::resolveActiveInvoiceChannel();
    }

    /**
     * Returns normalized configured shop country (fallback to saved option).
     *
     * @return string
     */
    public static function getNormalizedShopCountry(): string
    {
        $shopCountry = strtoupper(trim((string)GeneralFields::getGeneralInvoiceOptionCountryState()));
        if ('' === $shopCountry) {
            $shopCountry = strtoupper(trim((string)get_option(GeneralFields::$optionPrefix . 'general_store_country', '')));
        }

        return $shopCountry;
    }

    /**
     * Returns true when the current context uses the Germany document bundle flow (hybrid PDF, PDF and XML in one
     * request) instead of the separate XML and PDF documents. Always false in a package that does not ship it.
     *
     * @return bool
     */
    public static function isGermanyBundleContext(): bool
    {
        return \WcElectronInvoice\Functions\packageShips('germany-bundle') && GermanyBundle::isContext();
    }

    /**
     * Returns true if provided country belongs to configured UBL countries.
     * If UBL list is unavailable, any non-empty country is considered allowed.
     *
     * @param string $country
     *
     * @return bool
     */
    public static function isUblCountry(string $country): bool
    {
        $country = strtoupper(trim($country));
        if ('' === $country) {
            return false;
        }

        if (defined('WC_EL_INV_UBL_COUNTRIES') && is_array(WC_EL_INV_UBL_COUNTRIES) && ! empty(WC_EL_INV_UBL_COUNTRIES)) {
            return in_array($country, WC_EL_INV_UBL_COUNTRIES, true);
        }

        return true;
    }

    /**
     * Returns true if the SDI-POP integration is active (live or sandbox).
     *
     * @return bool
     */
    public static function isSdiPopIntegrationActive(): bool
    {
        return 'active' === get_option('wc_el_inv-active_sdipop_integration') ||
               'active' === get_option('wc_el_inv-active_sdipop_integration_sandbox');
    }

    /**
     * Returns true if the PEPPOL integration is active (live or sandbox).
     *
     * @return bool
     */
    public static function isPeppolIntegrationActive(): bool
    {
        return 'active' === get_option('wc_el_inv-active_peppol_integration') ||
               'active' === get_option('wc_el_inv-active_peppol_integration_sandbox');
    }

    /**
     * Returns true if country is SDI context (IT/SM).
     *
     * @param string|null $country
     *
     * @return bool
     */
    public static function isSdiCountryContext(?string $country = null): bool
    {
        $country = strtoupper(trim((string)$country));
        if ('' === $country) {
            $country = self::getNormalizedShopCountry();
        }

        return in_array($country, ['IT', 'SM'], true);
    }

    /**
     * Returns true if country is PEPPOL context (non IT/SM and UBL-enabled).
     *
     * @param string|null $country
     *
     * @return bool
     */
    public static function isPeppolCountryContext(?string $country = null): bool
    {
        $country = strtoupper(trim((string)$country));
        if ('' === $country) {
            $country = self::getNormalizedShopCountry();
        }

        if ('' === $country || self::isSdiCountryContext($country)) {
            return false;
        }

        return self::isUblCountry($country);
    }

    /**
     * Returns true if current context should be treated as PEPPOL.
     * Active channel takes precedence; country acts as robust fallback.
     *
     * @return bool
     */
    public static function isPeppolContext(): bool
    {
        return self::ACTIONS_PEPPOL === self::resolveNativeActionsContext();
    }

    /**
     * Returns true if current context should be treated as SDI.
     * Active channel takes precedence; country acts as robust fallback.
     *
     * @return bool
     */
    public static function isSdiContext(): bool
    {
        return self::ACTIONS_SDI === self::resolveNativeActionsContext();
    }

    /**
     * Remove the SDI-only keys from a create-xml payload when the shop is not in SDI
     * country context (IT/SM). Centralizes what used to be an inline `unset()` guarded
     * by a local `$isSdiCountryContext` flag in CreateXml::createFromCloud(), so the
     * SDI-only surface of that shared payload has one explicit, named entry point
     * instead of being implicit in a scattered conditional.
     *
     * `transmitter_data` is reduced, not removed: its `transmitter_id` (country and VAT
     * number of the seller) is not SDI-only, the POP API reads the country from it to pick
     * the PEPPOL zone of a send. The SdI transmission details next to it (progressive,
     * format, recipient code, PEC, contact) are dropped.
     *
     * @param array $params Payload array as built by CreateXml::createFromCloud(),
     *                       modified in place.
     * @param bool  $isSdiCountryContext
     *
     * @return void
     */
    public static function stripNonSdiInvoiceFields(array &$params, bool $isSdiCountryContext): void
    {
        if ($isSdiCountryContext) {
            return;
        }

        $transmitterId = $params['data']['transmitter_data']['transmitter_id'] ?? null;

        unset(
            $params['data']['version'],
            $params['data']['sdi_type'],
            $params['data']['transmitter_data'],
            $params['data']['vat_kind'],
            $params['data']['transfer_lender']['rea_registration'],
            $params['data']['xml_style']
        );

        if (is_array($transmitterId) && ! empty($transmitterId['country_id'])) {
            $params['data']['transmitter_data'] = ['transmitter_id' => $transmitterId];
        }
    }

    /**
     * Add the delivery country to the payload of an intra-EU supply of goods (#402).
     *
     * Only for a PEPPOL document whose exemption code is `VATEX-EU-IC`: the POP API asks for the country the goods go
     * to (category K) and answers with an error when it is missing. The block carries the country only, never the
     * address, and no date (the API uses the document date). The country is the shipping country of the order; when
     * it is empty or not a country code (checkout with a single address) the billing country is used. With neither
     * the block is not sent. Every other document, code and channel keeps its payload as it was.
     *
     * @param array $params         Payload array as built by CreateXml::createFromCloud(), modified in place.
     * @param bool  $isPeppolContext
     * @param mixed $shipping       Shipping address of the order (array with a `country` key), empty for providers
     *                              without shipping; a closure returning it, called only when the block is needed.
     * @param mixed $billing        Billing address of the order (array with a `country` key).
     *
     * @return void
     */
    public static function addPeppolDeliveryData(array &$params, bool $isPeppolContext, $shipping, $billing): void
    {
        if (! $isPeppolContext) {
            return;
        }

        $nature = $params['data']['nature'] ?? null;
        if (! is_string($nature) || 'VATEX-EU-IC' !== strtoupper(trim($nature))) {
            return;
        }

        if ($shipping instanceof \Closure) {
            $shipping = $shipping();
        }

        foreach (array($shipping, $billing) as $address) {
            $country = is_array($address) ? strtoupper(trim((string)($address['country'] ?? ''))) : '';
            if (1 === preg_match('/^[A-Z]{2}$/', $country)) {
                $params['data']['delivery_data'] = array('country' => $country);

                return;
            }
        }
    }

    /**
     * Do not send an exemption code with a PEPPOL document whose every line carries VAT (#122).
     *
     * The POP API reads `data.nature` as the exemption of the whole document and refuses it next to a line with VAT
     * (it never chooses which line is exempt), while it used to drop it silently. The code of a customer type whose
     * lines the plugin taxed (for example an EU company whose VAT number is not valid) therefore stays on the order
     * and is not sent. Only the unambiguous case is handled: at least one line and every line with a numeric rate
     * above zero. A document with a zero rate line, a line without a rate (the single refund line) or no line at
     * all keeps its payload, and so does any other channel. The delivery country is dropped with the code it was
     * added for (see addPeppolDeliveryData()).
     *
     * @param array $params          Payload array as built by CreateXml::createFromCloud(), modified in place.
     * @param bool  $isPeppolContext
     *
     * @return void
     */
    public static function dropPeppolNatureFromTaxedDocument(array &$params, bool $isPeppolContext): void
    {
        if (! $isPeppolContext) {
            return;
        }

        $nature = $params['data']['nature'] ?? null;
        if (! is_string($nature) || '' === trim($nature)) {
            return;
        }

        $lines = $params['data']['order_items'] ?? null;
        if (! is_array($lines) || array() === $lines) {
            return;
        }

        foreach ($lines as $line) {
            $rate = is_array($line) ? ($line['rate'] ?? '') : '';
            if (! is_numeric($rate) || (float)$rate <= 0.0) {
                return;
            }
        }

        $params['data']['nature'] = '';
        unset($params['data']['delivery_data']);
    }

    /**
     * Returns true if country is KSeF context (Poland).
     *
     * @param string|null $country
     *
     * @return bool
     */
    public static function isKsefCountryContext(?string $country = null): bool
    {
        $country = strtoupper(trim((string)$country));
        if ('' === $country) {
            $country = self::getNormalizedShopCountry();
        }

        return 'PL' === $country;
    }

    /**
     * Returns true if current context should be treated as KSeF.
     *
     * @return bool
     */
    public static function isKsefContext(): bool
    {
        return self::ACTIONS_KSEF === self::resolveNativeActionsContext();
    }

    /**
     * Resolve which native actions context should be used.
     *
     * @param string|null $country
     *
     * @return string
     */
    public static function resolveNativeActionsContext(?string $country = null): string
    {
        $activeChannel = self::resolveActiveInvoiceChannel();
        if (self::CHANNEL_ZOHO === $activeChannel) {
            return self::ACTIONS_ZOHO;
        }

        $country = strtoupper(trim((string)$country));
        if ('' === $country) {
            $country = self::getNormalizedShopCountry();
        }

        if (self::isKsefCountryContext($country)) {
            return self::ACTIONS_KSEF;
        }

        if (self::isSdiCountryContext($country)) {
            return self::ACTIONS_SDI;
        }

        if (self::isPeppolCountryContext($country)) {
            return self::ACTIONS_PEPPOL;
        }

        if (in_array($activeChannel, [
            self::CHANNEL_SDIPOP,
            self::CHANNEL_SDIPEC,
            self::CHANNEL_FIC,
            self::CHANNEL_ARUBA,
        ], true)) {
            return self::ACTIONS_SDI;
        }

        if (self::CHANNEL_PEPPOL === $activeChannel) {
            return self::ACTIONS_PEPPOL;
        }

        if (self::CHANNEL_ZOHO === $activeChannel) {
            return self::ACTIONS_ZOHO;
        }

        return self::ACTIONS_NONE;
    }

    /**
     * Resolve which fiscal corridor should drive document endpoint generation actions.
     *
     * Unlike send/sync actions, document generation must remain tied to the
     * country corridor even when an exclusive connector like Zoho is active.
     *
     * @param string|null $country
     *
     * @return string
     */
    public static function resolveDocumentEndpointContext(?string $country = null): string
    {
        $country = strtoupper(trim((string)$country));
        if ('' === $country) {
            $country = self::getNormalizedShopCountry();
        }

        if (self::isKsefCountryContext($country)) {
            return self::ACTIONS_KSEF;
        }

        if (self::isSdiCountryContext($country)) {
            return self::ACTIONS_SDI;
        }

        if (self::isPeppolCountryContext($country)) {
            return self::ACTIONS_PEPPOL;
        }

        return self::ACTIONS_NONE;
    }

    /**
     * Append configured native integration and webhook actions.
     *
     * @param string      $output
     * @param mixed       $id
     * @param array|null  $item
     * @param string|null $provider
     *
     * @return string
     */
    public static function appendConfiguredActions(string $output, $id, ?array $item = null, ?string $provider = 'woocommerce'): string
    {
        foreach (self::getConfiguredActionCallbacks() as $callback) {
            if (! is_callable($callback)) {
                continue;
            }

            $output = call_user_func($callback, $output, $id, $item, $provider ?: 'woocommerce');
        }

        if (\WcElectronInvoice\Functions\usePoPWebhook()) {
            $output = \WcElectronInvoice\Functions\webHookActions($output, $id, $item, $provider ?: 'woocommerce');
        }

        return $output;
    }

    /**
     * Resolve configured native action callbacks for current context.
     *
     * @return array<int, callable>
     */
    private static function getConfiguredActionCallbacks(): array
    {
        $callbacks     = [];
        $otherChannels = \WcElectronInvoice\Functions\packageShips('other-channels');

        if ($otherChannels && self::CHANNEL_ZOHO === self::resolveActiveInvoiceChannel()) {
            return OtherChannels::actionCallbacks(self::ACTIONS_ZOHO);
        }

        if (self::isGermanyBundleContext()) {
            return $callbacks;
        }

        $context   = self::resolveNativeActionsContext();

        if ($otherChannels && self::ACTIONS_SDI === $context && ! self::haveIntegrationActive()) {
            $callbacks = array_merge($callbacks, OtherChannels::actionCallbacks(self::ACTIONS_SDI));
        }

        if (self::ACTIONS_PEPPOL === $context) {
            $peppolApi = __NAMESPACE__ . '\\PeppolApi';
            if (class_exists($peppolApi)) {
                $callbacks[] = [$peppolApi, 'actions'];
            }
        }

        if ($otherChannels && self::ACTIONS_KSEF === $context) {
            $callbacks = array_merge($callbacks, OtherChannels::actionCallbacks(self::ACTIONS_KSEF));
        }

        return $callbacks;
    }

    /**
     * Load
     *
     * @return void
     */
    public function load()
    {
        if (! empty(self::$addonOptions)) {
            add_action('wp_ajax_integration_save_option', [$this, 'save']);
            add_action('wc_el_inv-after_init', [$this, 'init']);
        }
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

            if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)], 403);

                return null;
            }

            $optionName  = sanitize_text_field(( isset( $_POST['option_name'] ) && is_scalar( $_POST['option_name'] ) ? sanitize_text_field( wp_unslash( $_POST['option_name'] ) ) : false )) ?: '';
            $optionValue = sanitize_text_field(( isset( $_POST['option_value'] ) && is_scalar( $_POST['option_value'] ) ? sanitize_text_field( wp_unslash( $_POST['option_value'] ) ) : false )) ?: '';
            $optionValue = 1 === (int)$optionValue ? "1" : "0";

            if (! in_array($optionName, self::supportedAddonOptions(), true)) {
                wp_send_json(array(
                    'message' => esc_html__('Invalid integration option.', WC_EL_INV_TEXTDOMAIN),
                    'plugin'  => $optionName ?: null,
                    'status'  => 'inactive',
                    'success' => false,
                ));
            }

            if ("1" === $optionValue && ! $this->canEnableAddonOption($optionName)) {
                wp_send_json(array(
                    'message' => esc_html__('Integration not available for current account level/configuration.', WC_EL_INV_TEXTDOMAIN),
                    'plugin'  => $optionName,
                    'status'  => 'inactive',
                    'success' => false,
                ));
            }

            if (! empty($optionName)) {
                if (self::isInvoiceChannelOption($optionName) && "1" === $optionValue) {
                    $this->deactivateExclusiveInvoiceChannels($optionName);
                }

                update_option($optionName, $optionValue);

                if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
                    OtherChannels::afterOptionSaved($optionName);
                }

                wp_send_json(array(
                    // translators: %s: the internal option name that was just saved.
                    'message' => sprintf(esc_html__('%s: option saved', WC_EL_INV_TEXTDOMAIN), $optionName),
                    'plugin'  => $optionName,
                    'status'  => 1 === (int)$optionValue ? 'active' : 'inactive',
                    'success' => true,
                ));
            } else {
                wp_send_json(array(
                    'message' => esc_html__('Empty option name.', WC_EL_INV_TEXTDOMAIN),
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
        $this->normalizeAddonOptions();

        // Get status option
        $czmActive   = boolval(get_option('wc_el_inv-addon-cozmos'));
        $pmproActive = boolval(get_option('wc_el_inv-addon-pmpro'));

        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            OtherChannels::loadAddons();
        }
        $loadedAddonProvider = false;

        if (\WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive() && $czmActive) {
            require_once untrailingslashit(self::$addonCore['cozmos'] . '.php');
            $loadedAddonProvider = true;
        }
        if (\WcElectronInvoice\Functions\isPaidMembershipsProActive() && $pmproActive) {
            require_once untrailingslashit(self::$addonCore['pmpro'] . '.php');
            $loadedAddonProvider = true;
        }

        // Membership entrypoints are loaded after the core provider enqueue pass.
        // Re-run provider registration so late-loaded providers become available.
        if ($loadedAddonProvider) {
            do_action('wc_el_inv-enqueue_orders_provider');
            do_action('wc_el_inv-enqueue_taxes_provider');
            do_action('wc_el_inv-enqueue_products_provider');
        }
    }

    /**
     * Normalize addon options to avoid stale active flags after context/integration
     * status changes.
     *
     * @return void
     */
    private function normalizeAddonOptions(): void
    {
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            OtherChannels::normalizeOptions();
        }

        if (! self::isPeppolIntegrationActive()) {
            update_option('wc_el_inv-addon-peppol-via-pop', "0");
        }

        if (! self::isPeppolCountryContext()) {
            update_option('wc_el_inv-addon-peppol-via-pop', "0");
        }
    }

    /**
     * Validate if an addon option can be enabled for the current context/account
     * (country/integration status only — plan level no longer gates this).
     *
     * @param string $optionName
     *
     * @return bool
     */
    private function canEnableAddonOption(string $optionName): bool
    {
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $otherChannel = OtherChannels::canEnable($optionName);
            if (null !== $otherChannel) {
                return $otherChannel;
            }
        }

        if ('wc_el_inv-addon-peppol-via-pop' === $optionName) {
            return self::isPeppolCountryContext() &&
                   self::isPeppolIntegrationActive();
        }

        if ('wc_el_inv-addon-cozmos' === $optionName) {
            return \WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive();
        }

        if ('wc_el_inv-addon-pmpro' === $optionName) {
            return \WcElectronInvoice\Functions\isPaidMembershipsProActive();
        }

        return false;
    }

    /**
     * @param string $optionName
     *
     * @return bool
     */
    private static function isMembershipAddonOption(string $optionName): bool
    {
        return in_array($optionName, self::$membershipAddonOptions, true);
    }

    /**
     * Return whether the provided option belongs to the exclusive invoice-channel set.
     *
     * @param string $optionName
     *
     * @return bool
     */
    private static function isInvoiceChannelOption(string $optionName): bool
    {
        return in_array($optionName, self::getInvoiceChannelOptions(), true);
    }

    /**
     * Return the exclusive invoice-channel options.
     *
     * @return string[]
     */
    private static function getInvoiceChannelOptions(): array
    {
        $options = ['wc_el_inv-addon-peppol-via-pop'];
        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $options = array_merge(OtherChannels::invoiceChannelOptions(), $options);
        }

        return $options;
    }

    /**
     * Deactivate every mutually exclusive invoice-channel option except the selected one.
     *
     * @param string $selectedOption
     *
     * @return void
     */
    private function deactivateExclusiveInvoiceChannels(string $selectedOption): void
    {
        foreach (self::getInvoiceChannelOptions() as $optionName) {
            if ($optionName === $selectedOption) {
                continue;
            }

            update_option($optionName, "0");
        }

        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            OtherChannels::deactivateDependentAddons($selectedOption);
        }
    }

    /**
     * Integrations whose API answer is JSON (not an XML) that the caller of the document request reads as it is
     * (getpopapi/pop-wordpress#536: France was missing, so its answer became "xml not valid").
     * SdI and the connectors have their own handling, not listed here.
     */
    public static function answersJsonToCaller(string $integration): bool
    {
        return in_array($integration, ['Peppol_via_POP', 'KSeF_via_POP', 'France_via_POP'], true);
    }
}
