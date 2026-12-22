<?php
/**
 * OtherChannels.php
 *
 * Catalog of the invoice channels that a channel-vertical package does not target: the SdI add-ons
 * (Fatture in Cloud, Aruba, SdI via PEC), SdI via POP, KSeF and Zoho. The generic plugin ships it and
 * the Belgium package leaves it out (see `exclude_paths` in build/targets.json), together with the
 * partials under inc/other-channels. Every caller checks
 * `\WcElectronInvoice\Functions\packageShips('other-channels')` first, so a package without this file
 * has no option, add-on, card or text of those channels.
 *
 * The rules are the ones `Integrations` always had for these channels, moved here unchanged.
 *
 * @since      7.1.2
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
 * OtherChannels
 */
final class OtherChannels
{
    /**
     * Option names of the third-party add-ons (addon/to) toggled from the Integrations screen.
     *
     * @var string[]
     */
    private const ADDON_OPTIONS = [
        'wc_el_inv-addon-aruba',
        'wc_el_inv-addon-fattureincloud',
        'wc_el_inv-addon-fattureincloud-stock',
        'wc_el_inv-addon-fattureincloud-receipts',
        'wc_el_inv-addon-sdi-pec',
    ];

    /**
     * Option names of the channels activated through the POP account.
     *
     * @var string[]
     */
    private const POP_CHANNEL_OPTIONS = [
        'wc_el_inv-addon-sdi-via-pop',
        'wc_el_inv-addon-ksef-via-pop',
        'wc_el_inv-addon-zoho-via-pop',
    ];

    /**
     * Add-on slug => main file of the add-on (without extension).
     *
     * @return array<string,string>
     */
    public static function addonCore(): array
    {
        return [
            'aruba'                   => WC_EL_INV_DIR . 'addon/to/aruba/index',
            'fattureincloud'          => WC_EL_INV_DIR . 'addon/to/fattureincloud/index',
            'fattureincloud-receipts' => WC_EL_INV_DIR . 'addon/to/fattureincloud-receipts/index',
            'fattureincloud-stock'    => WC_EL_INV_DIR . 'addon/to/fattureincloud-stock/index',
            'sdi-pec'                 => WC_EL_INV_DIR . 'addon/to/sdi-pec/index',
        ];
    }

    /**
     * Add-on product SKU => add-on slug.
     *
     * @return array<string,string>
     */
    public static function addonListCode(): array
    {
        return [
            'WP-POP-FIC'     => 'fattureincloud',
            'WP-POP-FIC-RC'  => 'fattureincloud-receipts',
            'WP-POP-FIC-MS'  => 'fattureincloud-stock',
            'WP-POP-AR'      => 'aruba',
            'WP-POP-SDI-PEC' => 'sdi-pec',
        ];
    }

    /**
     * Options of the add-ons the Integrations screen toggles.
     *
     * @return string[]
     */
    public static function addonOptions(): array
    {
        return self::ADDON_OPTIONS;
    }

    /**
     * Every option of these channels that the Integrations screen may save.
     *
     * @return string[]
     */
    public static function supportedOptions(): array
    {
        return array_merge(self::ADDON_OPTIONS, self::POP_CHANNEL_OPTIONS);
    }

    /**
     * Options of the third-party integrations whose activation counts for
     * `Integrations::haveIntegrationActive()` (SdI via POP is a native one and is not listed).
     *
     * @return string[]
     */
    public static function thirdPartyIntegrationOptions(): array
    {
        return [
            'wc_el_inv-addon-fattureincloud',
            'wc_el_inv-addon-sdi-pec',
            'wc_el_inv-addon-aruba',
        ];
    }

    /**
     * Options of the exclusive invoice channels of these channels (one channel at a time).
     *
     * @return string[]
     */
    public static function invoiceChannelOptions(): array
    {
        return [
            'wc_el_inv-addon-fattureincloud',
            'wc_el_inv-addon-aruba',
            'wc_el_inv-addon-sdi-pec',
            'wc_el_inv-addon-sdi-via-pop',
            'wc_el_inv-addon-ksef-via-pop',
            'wc_el_inv-addon-zoho-via-pop',
        ];
    }

    /**
     * Options switched off on disconnecting the POP account: the add-ons use their local SDK, not a cached
     * "via POP" flag, so nothing else resets them.
     *
     * @return string[]
     */
    public static function localSdkAddonOptions(): array
    {
        return [
            'wc_el_inv-addon-fattureincloud',
            'wc_el_inv-addon-fattureincloud-receipts',
            'wc_el_inv-addon-fattureincloud-stock',
            'wc_el_inv-addon-aruba',
            'wc_el_inv-addon-sdi-pec',
        ];
    }

    /**
     * The options of these channels that the wizard may write when the account sends them (see
     * WizardConfiguration): the activation switches and the options of the via-POP channel, live and sandbox.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function wizardConfigurationRules(): array
    {
        $switch = ['type' => 'switch', 'environments' => true];

        return [
            'active_sdipop_integration'    => $switch,
            'business_apply_signature'     => $switch,
            'business_apply_legal_storage' => $switch,
            'active_ksef_integration'      => $switch,
            'ksef_legal_entity_uuid'       => ['type' => 'pattern', 'pattern' => '/^[A-Za-z0-9\-]{1,64}$/', 'environments' => true],
            'ksef_le_nip'                  => ['type' => 'pattern', 'pattern' => '/^[A-Za-z0-9\-]{1,20}$/', 'environments' => true],
            'ksef_le_name'                 => ['type' => 'text', 'max' => 255, 'environments' => true],
            'ksef_le_address_line_1'       => ['type' => 'text', 'max' => 255],
            'ksef_le_city'                 => ['type' => 'text', 'max' => 100],
            'ksef_le_postcode'             => ['type' => 'text', 'max' => 20],
            'ksef_le_email'                => ['type' => 'email'],
        ];
    }

    /**
     * Cached "integration active on your account" flags that the via-POP channels of these channels read,
     * deleted on disconnecting the POP account.
     *
     * @return string[]
     */
    public static function cachedActivationFlags(): array
    {
        return [
            'wc_el_inv-active_sdipop_integration',
            'wc_el_inv-active_sdipop_integration_sandbox',
            'wc_el_inv-active_ksef_integration',
            'wc_el_inv-active_ksef_integration_sandbox',
        ];
    }

    /**
     * The add-on / channel options that only make sense in the SdI country context (IT/SM).
     *
     * @param bool $withSdiViaPop Include SdI via POP.
     *
     * @return string[]
     */
    public static function sdiContextOptions(bool $withSdiViaPop): array
    {
        $options = [
            'wc_el_inv-addon-fattureincloud',
            'wc_el_inv-addon-fattureincloud-receipts',
            'wc_el_inv-addon-fattureincloud-stock',
            'wc_el_inv-addon-aruba',
            'wc_el_inv-addon-sdi-pec',
        ];

        if ($withSdiViaPop) {
            $options[] = 'wc_el_inv-addon-sdi-via-pop';
        }

        return $options;
    }

    /**
     * Whether the main plugin class of an add-on is loaded.
     *
     * @param string $channel One of Integrations::CHANNEL_FIC / CHANNEL_ARUBA / CHANNEL_SDIPEC.
     *
     * @return bool
     */
    public static function addonLoaded(string $channel): bool
    {
        $classes = [
            Integrations::CHANNEL_FIC    => 'WooPoPToFattureInCloud\\Plugin',
            Integrations::CHANNEL_ARUBA  => 'WooPoPToFattureAruba\\Plugin',
            Integrations::CHANNEL_SDIPEC => 'WooPoPToSdIPec\\Plugin',
        ];

        return isset($classes[$channel]) && class_exists($classes[$channel]);
    }

    /**
     * Title of the settings tab of the add-on that is loaded (SdI via PEC first, then Aruba, then
     * Fatture in Cloud), or null when none is.
     *
     * @return string|null
     */
    public static function loadedAddonTitle(): ?string
    {
        if (self::addonLoaded(Integrations::CHANNEL_SDIPEC)) {
            return 'SdI PEC';
        }
        if (self::addonLoaded(Integrations::CHANNEL_ARUBA)) {
            return 'Fatture Aruba';
        }
        if (self::addonLoaded(Integrations::CHANNEL_FIC)) {
            return 'Fatture in Cloud';
        }

        return null;
    }

    /**
     * Title of the settings tab of the add-on that is switched on (SdI via PEC first, then Aruba, then
     * Fatture in Cloud), or null when none is.
     *
     * @return string|null
     */
    public static function activeAddonTitle(): ?string
    {
        if (boolval(get_option('wc_el_inv-addon-sdi-pec'))) {
            return 'SdI PEC';
        }
        if (boolval(get_option('wc_el_inv-addon-aruba'))) {
            return 'Fatture Aruba';
        }
        if (boolval(get_option('wc_el_inv-addon-fattureincloud'))) {
            return 'Fatture in Cloud';
        }

        return null;
    }

    /**
     * The Zoho readiness payload of the POP account, or an "off" payload with the same fields when
     * this package does not ship ZohoApi (a channel-vertical build without Zoho leaves the class out).
     *
     * @return object
     */
    public static function zohoData(): object
    {
        if (class_exists(__NAMESPACE__ . '\\ZohoApi')) {
            return \WcElectronInvoice\ZohoApi::getZohoPOPIntegrationData();
        }

        return self::zohoOff();
    }

    /**
     * The "off" Zoho payload: every field ZohoApi::getZohoPOPIntegrationData() returns, all empty.
     * The settings templates read these properties, so the two must stay in step.
     *
     * @return object
     */
    public static function zohoOff(): object
    {
        return (object)[
            'active_plugin_integration' => false,
            'zoho_integration'          => false,
            'available'                 => false,
            'connected'                 => false,
            'active_connector'          => '',
            'product'                   => '',
            'region'                    => '',
            'organization_id'           => '',
            'invoice_status'            => '',
            'create_contact_if_missing' => false,
            'token_expires_at'          => 0,
            'reason'                    => 'not_available',
            'message'                   => '',
        ];
    }

    /**
     * The channel that overrides every other one when it is switched on (Zoho), the value of
     * `Integrations::CHANNEL_NONE` when it is switched on but not ready, or null when it is off.
     *
     * @return string|null
     */
    public static function exclusiveChannel(): ?string
    {
        if (! (bool) get_option('wc_el_inv-addon-zoho-via-pop', false)) {
            return null;
        }

        return ! empty(self::zohoData()->zoho_integration) ? Integrations::CHANNEL_ZOHO : Integrations::CHANNEL_NONE;
    }

    /**
     * Status of each of these channels, for `Integrations::resolveActiveInvoiceChannel()`: the ones that come
     * before PEPPOL in its map and the ones that come after it.
     *
     * @param bool $beforePeppol
     *
     * @return array<string,bool>
     */
    public static function channelStatuses(bool $beforePeppol): array
    {
        if ($beforePeppol) {
            return [
                Integrations::CHANNEL_FIC    => (bool) get_option('wc_el_inv-addon-fattureincloud') &&
                                                self::addonLoaded(Integrations::CHANNEL_FIC),
                Integrations::CHANNEL_ARUBA  => (bool) get_option('wc_el_inv-addon-aruba') &&
                                                self::addonLoaded(Integrations::CHANNEL_ARUBA),
                Integrations::CHANNEL_SDIPEC => (bool) get_option('wc_el_inv-addon-sdi-pec') &&
                                                self::addonLoaded(Integrations::CHANNEL_SDIPEC),
                Integrations::CHANNEL_SDIPOP => (bool) get_option('wc_el_inv-addon-sdi-via-pop', false) &&
                                                Integrations::isSdiPopIntegrationActive(),
            ];
        }

        return [
            Integrations::CHANNEL_KSEF => (bool) get_option('wc_el_inv-addon-ksef-via-pop', false) &&
                                          Integrations::isKsefCountryContext(),
            Integrations::CHANNEL_ZOHO => false,
        ];
    }

    /**
     * Default priority of these channels in `Integrations::resolveActiveInvoiceChannel()`: the ones
     * that come before PEPPOL and the ones that come after it.
     *
     * @param bool $beforePeppol
     *
     * @return string[]
     */
    public static function priority(bool $beforePeppol): array
    {
        if ($beforePeppol) {
            return [
                Integrations::CHANNEL_FIC,
                Integrations::CHANNEL_ARUBA,
                Integrations::CHANNEL_SDIPEC,
                Integrations::CHANNEL_SDIPOP,
            ];
        }

        return [Integrations::CHANNEL_KSEF, Integrations::CHANNEL_ZOHO];
    }

    /**
     * Load the add-on that is switched on. FIC, Aruba and SdI via PEC exclude one another.
     *
     * @return void
     */
    public static function loadAddons(): void
    {
        $core             = self::addonCore();
        $sdiPecActive     = boolval(get_option('wc_el_inv-addon-sdi-pec'));
        $arubaActive      = boolval(get_option('wc_el_inv-addon-aruba'));
        $ficActive        = boolval(get_option('wc_el_inv-addon-fattureincloud'));
        $ficReceiptActive = boolval(get_option('wc_el_inv-addon-fattureincloud-receipts'));
        $ficStockActive   = boolval(get_option('wc_el_inv-addon-fattureincloud-stock'));

        if (! $arubaActive && ! $sdiPecActive && $ficActive) {
            require_once untrailingslashit($core['fattureincloud'] . '.php');
        }
        if (! $arubaActive && ! $sdiPecActive && $ficActive && $ficReceiptActive) {
            require_once untrailingslashit($core['fattureincloud-receipts'] . '.php');
        }
        if (! $arubaActive && ! $sdiPecActive && $ficActive && $ficStockActive) {
            require_once untrailingslashit($core['fattureincloud-stock'] . '.php');
        }
        if (! $ficActive && ! $sdiPecActive && $arubaActive) {
            require_once untrailingslashit($core['aruba'] . '.php');
        }
        if (! $arubaActive && ! $ficActive && $sdiPecActive) {
            require_once untrailingslashit($core['sdi-pec'] . '.php');
        }
    }

    /**
     * Switch off the stale active flags of these channels after a context or integration status change.
     *
     * @return void
     */
    public static function normalizeOptions(): void
    {
        if (! Integrations::isSdiCountryContext()) {
            foreach (self::sdiContextOptions(true) as $optionName) {
                if (boolval(get_option($optionName))) {
                    update_option($optionName, "0");
                }
            }
        }

        if (! Integrations::isSdiPopIntegrationActive()) {
            update_option('wc_el_inv-addon-sdi-via-pop', "0");
        }

        if (\WcElectronInvoice\Functions\targetHidesChannel('ksef')) {
            update_option('wc_el_inv-addon-ksef-via-pop', "0");
        } else {
            $ksefData = \WcElectronInvoice\KsefApi::getKsefPOPIntegrationData();
            if (! $ksefData->ksef_integration) {
                update_option('wc_el_inv-addon-ksef-via-pop', "0");
            }
        }

        if (! Integrations::isKsefCountryContext()) {
            update_option('wc_el_inv-addon-ksef-via-pop', "0");
        }

        if (\WcElectronInvoice\Functions\targetHidesChannel('zoho')) {
            update_option('wc_el_inv-addon-zoho-via-pop', "0");
        } elseif (empty(self::zohoData()->zoho_integration)) {
            update_option('wc_el_inv-addon-zoho-via-pop', "0");
        }
    }

    /**
     * Whether $optionName, one of these channels' options, can be switched on in the current context,
     * or null when it is not one of them.
     *
     * @param string $optionName
     *
     * @return bool|null
     */
    public static function canEnable(string $optionName): ?bool
    {
        if ('wc_el_inv-addon-sdi-via-pop' === $optionName) {
            return Integrations::isSdiCountryContext() &&
                   Integrations::isSdiPopIntegrationActive();
        }

        if ('wc_el_inv-addon-ksef-via-pop' === $optionName) {
            if (\WcElectronInvoice\Functions\targetHidesChannel('ksef')) {
                return false;
            }

            $ksefData = \WcElectronInvoice\KsefApi::getKsefPOPIntegrationData();

            return Integrations::isKsefCountryContext() &&
                   $ksefData->ksef_integration;
        }

        if ('wc_el_inv-addon-zoho-via-pop' === $optionName) {
            if (\WcElectronInvoice\Functions\targetHidesChannel('zoho')) {
                return false;
            }

            return ! empty(self::zohoData()->zoho_integration);
        }

        if (in_array($optionName, self::ADDON_OPTIONS, true)) {
            return Integrations::isSdiCountryContext();
        }

        return null;
    }

    /**
     * After switching an exclusive channel on: the Fatture in Cloud receipts and stock add-ons only work
     * with Fatture in Cloud itself, so any other selection switches them off.
     *
     * @param string $selectedOption
     *
     * @return void
     */
    public static function deactivateDependentAddons(string $selectedOption): void
    {
        if ('wc_el_inv-addon-fattureincloud' !== $selectedOption) {
            update_option('wc_el_inv-addon-fattureincloud-receipts', "0");
            update_option('wc_el_inv-addon-fattureincloud-stock', "0");
        }
    }

    /**
     * Run after one of these options was saved from the Integrations screen.
     *
     * @param string $optionName
     *
     * @return void
     */
    public static function afterOptionSaved(string $optionName): void
    {
        if ('wc_el_inv-addon-zoho-via-pop' === $optionName && class_exists(__NAMESPACE__ . '\\ZohoApi')) {
            \WcElectronInvoice\ZohoApi::clearZohoPOPIntegrationDataCache();
        }
    }

    /**
     * Native action callbacks of one of these channels, when its API class is loaded.
     *
     * @param string $context Integrations::ACTIONS_ZOHO, ACTIONS_KSEF or ACTIONS_SDI.
     *
     * @return array<int,callable>
     */
    public static function actionCallbacks(string $context): array
    {
        $apis = [
            Integrations::ACTIONS_ZOHO => __NAMESPACE__ . '\\ZohoApi',
            Integrations::ACTIONS_KSEF => __NAMESPACE__ . '\\KsefApi',
            Integrations::ACTIONS_SDI  => __NAMESPACE__ . '\\InvoiceApi',
        ];

        if (isset($apis[$context]) && class_exists($apis[$context])) {
            return [[$apis[$context], 'actions']];
        }

        return [];
    }

    /**
     * CSS class the admin wrapper carries while the add-on of $channel is loaded.
     *
     * @param string $channel Integrations::CHANNEL_FIC or Integrations::CHANNEL_ARUBA.
     *
     * @return string
     */
    public static function addonWrapperClass(string $channel): string
    {
        $classes = [
            Integrations::CHANNEL_FIC   => 'wc_el_inv-fic-addon',
            Integrations::CHANNEL_ARUBA => 'wc_el_inv-aruba-addon',
        ];

        return isset($classes[$channel]) && self::addonLoaded($channel) ? $classes[$channel] : '';
    }

    /**
     * Notice the add-ons show above the settings tab $tab, as HTML ('' when there is none).
     *
     * @param string $tab Active tab key.
     *
     * @return string
     */
    public static function tabNotice(string $tab): string
    {
        if (! self::addonLoaded(Integrations::CHANNEL_FIC) || 'numeration' !== $tab) {
            return '';
        }

        ob_start();
        ?>
        <div class="pop-notice notice-info">
            <p><?php \WcElectronInvoice\Functions\echoPopActionIcon('info'); ?>
                <?php esc_html_e(
                    'Some fields on this page have been disabled because you can now manage them from your account on Fatture in Cloud.',
                    WC_EL_INV_TEXTDOMAIN
                ); ?>
            </p>
        </div>
        <?php

        return (string) ob_get_clean();
    }

    /**
     * Default of a transmitter field while the Aruba add-on is loaded (the add-on transmits the documents
     * on behalf of the shop), null otherwise.
     *
     * @param string $field 'vat_number', 'phone' or 'email'.
     *
     * @return string|null
     */
    public static function transmitterDefault(string $field): ?string
    {
        $defaults = [
            'vat_number' => '01879020517',
            'phone'      => '05750505',
            'email'      => 'info@arubapec.it',
        ];

        return self::addonLoaded(Integrations::CHANNEL_ARUBA) && isset($defaults[$field]) ? $defaults[$field] : null;
    }

    /**
     * Drop the document data that SdI via POP and KSeF stored on the order or refund $order when the
     * document is undone (see InvoiceFields::clearIntegrationDataOnUndo()), for the channel that is active.
     *
     * @param object $order        Provider document (order or refund).
     * @param string $documentType Document type of $order.
     *
     * @return void
     */
    public static function clearIntegrationDataOnUndo($order, string $documentType): void
    {
        if (\WcElectronInvoice\InvoiceApi::getSdiPOPIntegrationData()->active_integration) {
            $uuidMetaKey = \WcElectronInvoice\Functions\buildUuidMetaKey('sdi_pop', $documentType);
            $legacy      = 'credit_note' === $documentType
                ? \WcElectronInvoice\Functions\resolveCreditNoteLegacyUuid($order, $uuidMetaKey)
                : null;

            // remove uuid and old notifications
            $order->delete_meta($uuidMetaKey);
            $order->delete_meta(\WcElectronInvoice\Functions\buildNotificationsMetaKey('sdi_pop', $documentType));

            // The UUID of a note sent before it moved to the refund sits on the parent order: it went with this note,
            // else it would be attributed to the next candidate. With several candidates it is not this note's.
            if (is_array($legacy) && 'legacy' === $legacy['source'] && is_object($legacy['parent'])) {
                $legacy['parent']->delete_meta($uuidMetaKey);
            }
        }

        if (! \WcElectronInvoice\Functions\targetHidesChannel('ksef') &&
            \WcElectronInvoice\KsefApi::getKsefPOPIntegrationData()->ksef_integration
        ) {
            // remove uuid and KSeF reference number
            $order->delete_meta(\WcElectronInvoice\Functions\buildUuidMetaKey('ksef_pop', $documentType));
            $order->delete_meta(\WcElectronInvoice\Functions\buildKsefReferenceMetaKey('ksef_pop', $documentType));
        }
    }

    /**
     * Whether the add-on of $channel is switched on in the settings.
     *
     * @param string $channel One of Integrations::CHANNEL_FIC / CHANNEL_ARUBA / CHANNEL_SDIPEC.
     *
     * @return bool
     */
    public static function addonActive(string $channel): bool
    {
        $options = [
            Integrations::CHANNEL_FIC    => 'wc_el_inv-addon-fattureincloud',
            Integrations::CHANNEL_ARUBA  => 'wc_el_inv-addon-aruba',
            Integrations::CHANNEL_SDIPEC => 'wc_el_inv-addon-sdi-pec',
        ];

        return isset($options[$channel]) && boolval(get_option($options[$channel]));
    }

    /**
     * Canonical add-on slug for the `addon` value of an internal XML request: the legacy query values
     * the add-ons send differ from the slugs used everywhere else (`SendCreditChargeService::ALLOWED_ADDONS`).
     *
     * @param string $slug Value read from the request.
     *
     * @return string
     */
    public static function normalizeAddonSlug(string $slug): string
    {
        $map = [
            'fattureincloud' => 'fattureincloud',
            'fatturearuba'   => 'aruba',
            'fatturesdi'     => 'sdi-pec',
        ];

        return $map[$slug] ?? $slug;
    }

    /**
     * Options that only work while another one is on: the Fatture in Cloud receipts and stock add-ons.
     *
     * @return array<string,string[]> Parent option => dependent options.
     */
    public static function dependentOptions(): array
    {
        return [
            'wc_el_inv-addon-fattureincloud' => [
                'wc_el_inv-addon-fattureincloud-stock',
                'wc_el_inv-addon-fattureincloud-receipts',
            ],
        ];
    }

    /**
     * Options whose switch on the Integrations screen reloads the page (the receipts and stock add-ons of
     * Fatture in Cloud only update their card).
     *
     * @return string[]
     */
    public static function reloadOptions(): array
    {
        return [
            'wc_el_inv-addon-fattureincloud',
            'wc_el_inv-addon-aruba',
            'wc_el_inv-addon-sdi-pec',
            'wc_el_inv-addon-sdi-via-pop',
            'wc_el_inv-addon-ksef-via-pop',
            'wc_el_inv-addon-zoho-via-pop',
        ];
    }

    /**
     * Mirror the per-environment activation state that the onboarding wizard reports for SdI and KSeF into
     * the local options (see Wizard::syncIntegrationStateOptions()).
     *
     * @param array<string,mixed> $environments     `environments` of the integration state.
     * @param array<string,mixed> $integrationState Whole integration state.
     *
     * @return void
     */
    public static function syncIntegrationState(array $environments, array $integrationState): void
    {
        foreach (['live' => '', 'sandbox' => '_sandbox'] as $environment => $suffix) {
            $sdi = is_array($environments[$environment]['sdi'] ?? null) ? $environments[$environment]['sdi'] : [];
            update_option("wc_el_inv-active_sdipop_integration{$suffix}", ! empty($sdi['enabled']) ? 'active' : '');
            update_option("wc_el_inv-business_apply_signature{$suffix}", ! empty($sdi['signature_enabled']) ? 'active' : '');
            update_option("wc_el_inv-business_apply_legal_storage{$suffix}", ! empty($sdi['legal_storage_enabled']) ? 'active' : '');
        }

        $ksef = is_array($integrationState['ksef'] ?? null) ? $integrationState['ksef'] : [];
        update_option('wc_el_inv-active_ksef_integration', ! empty($ksef['enabled']) ? 'active' : '');
        update_option('wc_el_inv-active_ksef_integration_sandbox', ! empty($ksef['enabled_sandbox']) ? 'active' : '');
    }

    /**
     * Switch the local flag of a channel on once the wizard connected the account and the channel is active
     * account-side (see the comments at the call sites in Wizard).
     *
     * @param bool $withKsef Also handle KSeF (the final wizard step does, the config refresh does not).
     *
     * @return void
     */
    public static function activateAfterWizard(bool $withKsef): void
    {
        if (Integrations::isSdiPopIntegrationActive()) {
            update_option('wc_el_inv-addon-sdi-via-pop', 1);
        }

        if ($withKsef && 'active' === get_option('wc_el_inv-active_ksef_integration')) {
            update_option('wc_el_inv-addon-ksef-via-pop', 1);
        }
    }

    /**
     * POP XML API route of the country-specific channels: Italy (SdI), Spain (FacturAE), Poland (KSeF).
     *
     * @param string $country Upper-case ISO country code.
     *
     * @return string|null Null when the country has no route of its own here.
     */
    public static function xmlApiRoute(string $country): ?string
    {
        $constants = [
            'IT' => 'XML_API_ROUTE',
            'ES' => 'XML_FACTURAE_API_ROUTE',
            'PL' => 'XML_KSEF_API_ROUTE',
        ];

        if (isset($constants[$country]) && defined($constants[$country]) && constant($constants[$country])) {
            return (string) constant($constants[$country]);
        }

        return null;
    }

    /**
     * Address of the page of an integration on popapi.io that the "Learn how" links of the Integrations screen have
     * always pointed to (the Italian site section); a package without this catalog links the English page instead.
     *
     * @param string $slug Slug of the integration, e.g. 'paid-memberships-pro'.
     *
     * @return string
     */
    public static function integrationPageUrl(string $slug): string
    {
        return 'https://popapi.io/integrazioni/' . rawurlencode($slug) . '/';
    }

    /**
     * Description of the "VAT number for EU customers" option while the Italian rules apply.
     *
     * @return string
     */
    public static function euVatDescription(): string
    {
        return esc_html__('Applies to customers in EU countries other than Italy. When set to Yes, they must choose the customer type and business customers (companies and freelancers) must enter their VAT number. When set to No, these fields are optional. The tax code is never required outside Italy, while Italian customers must always fill in the fiscal data needed for the invoice.', WC_EL_INV_TEXTDOMAIN);
    }

    /**
     * Print the note about the fields an Italian customer always has to fill in (shop in Italy only).
     *
     * @return void
     */
    public static function vatRulesNotice(): void
    {
        if ('IT' !== \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState()) {
            return;
        }

        echo sprintf('<div class="pop-notice notice-info"><p>%s <b>%s</b> %s</p><ol><li>%s</li><li>%s</li></ol></div>',
            wp_kses(\WcElectronInvoice\Functions\popActionIcon('info'), \WcElectronInvoice\Functions\popActionIconAllowedHtml()),
            esc_html__('Note:', WC_EL_INV_TEXTDOMAIN),
            esc_html__('For customers resident in Italy (IT), the following fields are always required:', WC_EL_INV_TEXTDOMAIN),
            esc_html__('Company or individual with a VAT number → VAT number, Tax Code, PEC, SDI recipient code.', WC_EL_INV_TEXTDOMAIN),
            esc_html__('Private → Tax Code.', WC_EL_INV_TEXTDOMAIN));
    }

    /**
     * Text of the recipient code (PEC or SDI code) checkout field and of its validation.
     *
     * @param string $key 'label', 'description', 'placeholder', 'invalid', 'not_correct', 'required' or 'column'.
     *
     * @return string
     */
    public static function recipientCodeText(string $key): string
    {
        switch ($key) {
            case 'label':
                return __('Certified e-mail (PEC) or the unique code', WC_EL_INV_TEXTDOMAIN);
            case 'description':
                return __('Please enter your certified e-mail (PEC) or the unique code', WC_EL_INV_TEXTDOMAIN);
            case 'placeholder':
                return __('E-mail (PEC) or the unique code', WC_EL_INV_TEXTDOMAIN);
            case 'invalid':
                return __('Enter a valid SDI code or PEC address.', WC_EL_INV_TEXTDOMAIN);
            case 'not_correct':
                // translators: %1$s: the PEC email or unique code entered, wrapped in <strong> tags.
                return __('E-mail (PEC) or Unique Code %1$s is not correct', WC_EL_INV_TEXTDOMAIN);
            case 'required':
                return __('E-mail (PEC) or Unique Code is required', WC_EL_INV_TEXTDOMAIN);
            case 'column':
                return __('SdI or PEC', WC_EL_INV_TEXTDOMAIN);
        }

        return '';
    }

    /**
     * Dedicated route of the background native actions of these channels (the Zoho sync), or null.
     *
     * @param string|null $action Internal request action.
     * @param string|null $method Internal request method.
     *
     * @return string|null
     */
    public static function backgroundIntegrationRoute(?string $action, ?string $method = null): ?string
    {
        $action = is_string($action) ? trim($action) : '';
        $method = is_string($method) ? trim($method) : '';

        if ('createAndSendZohoInvoice' === $action &&
            \WcElectronInvoice\Functions\isBackgroundExecutionMode($method, ['cronjob', 'ajax'])
        ) {
            return defined('WC_EL_INV_API_URL') && WC_EL_INV_API_URL
                ? WC_EL_INV_API_URL . 'integration/zoho/sync'
                : null;
        }

        return null;
    }
    /**
     * Reverse charge mappings whose normative reference text is saved as an option (`wc_el_inv-<type>_normative_reference`).
     *
     * @var string[]
     */
    private const TU_IVA_MAPPING_TYPES = ['ue_private', 'ue_company', 'ue_company_no_vies', 'extra_ue_private', 'extra_ue_company'];

    /**
     * Table of the normative references POP writes and their text from 1/1/2027 (inc/other-channels/tu-iva-references.php).
     *
     * @return array{from:string,map:array<string,string>}
     */
    public static function tuIvaReferenceTable(): array
    {
        $data = \WcElectronInvoice\Functions\otherChannelsData('tu-iva-references');

        return [
            'from' => isset($data['from']) && is_string($data['from']) ? $data['from'] : '2027-01-01',
            'map'  => isset($data['map']) && is_array($data['map']) ? $data['map'] : [],
        ];
    }

    /**
     * Text of a normative reference for a document of this date.
     *
     * From 1/1/2027 (D.Lgs. 10/2026, Testo unico IVA) a reference POP writes itself and that cites a repealed article of the
     * DPR 633/72 or of the DL 331/93 is replaced by the article of the Testo unico, only when the article is certain
     * (getpopapi/pop-cloud-api#200). Any other text, a text typed by the merchant included, is returned as it is. A missing
     * or unreadable date is the date of today, the date the document gets.
     *
     * @param string $text         Normative reference.
     * @param string $documentDate Date of the document, Y-m-d.
     *
     * @return string
     */
    public static function tuIvaReference(string $text, string $documentDate = ''): string
    {
        $table = self::tuIvaReferenceTable();
        $date  = substr(trim($documentDate), 0, 10);
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = (string) current_time('Y-m-d');
        }
        if (strcmp($date, $table['from']) < 0) {
            return $text;
        }

        $key = trim((string) preg_replace('/\s+/u', ' ', $text));

        return isset($table['map'][$key]) ? (string) $table['map'][$key] : $text;
    }

    /**
     * Replace the normative references of a document payload for the POP API by those of the Testo unico IVA when the
     * document is dated from 1/1/2027: the reference of the document (`data.ref_normative`) and the ones of its PDF
     * (`data.pdf.ref_norm_rc`, `data.pdf.ref_n5_normative`). The saved values (options, order meta) are never changed.
     * The Fatture in Cloud add-on does not use this payload for its documents: it matches the text with the VAT types of
     * the Fatture in Cloud account, which are not verified yet, and keeps the text as saved.
     *
     * @param array<string,mixed> $params Payload of popApi().
     *
     * @return array<string,mixed>
     */
    public static function applyTuIvaReferences(array $params): array
    {
        if (! isset($params['data']) || ! is_array($params['data'])) {
            return $params;
        }

        $date = '';
        if (isset($params['data']['invoice_body']['general_data']['date']) && is_scalar($params['data']['invoice_body']['general_data']['date'])) {
            $date = (string) $params['data']['invoice_body']['general_data']['date'];
        }

        if (isset($params['data']['ref_normative']) && is_string($params['data']['ref_normative'])) {
            $params['data']['ref_normative'] = self::tuIvaReference($params['data']['ref_normative'], $date);
        }
        foreach (['ref_norm_rc', 'ref_n5_normative'] as $key) {
            if (isset($params['data']['pdf'][$key]) && is_string($params['data']['pdf'][$key])) {
                $params['data']['pdf'][$key] = self::tuIvaReference($params['data']['pdf'][$key], $date);
            }
        }

        return $params;
    }

    /**
     * Saved normative references that cite the DPR 633/72 or the DL 331/93, by field label: the reverse charge mappings
     * and the reference of the N5 nature, as saved (never a computed default: a shop that saved nothing gets nothing). `automatic` holds the texts POP replaces by itself in the documents dated from
     * 1/1/2027, `manual` the texts the merchant has to update (typed by hand, or texts of POP with no certain replacement).
     *
     * @return array{automatic:array<string,string>,manual:array<string,string>}
     */
    public static function tuIvaSavedReferences(): array
    {
        $fields = [];
        if (\WcElectronInvoice\WooCommerce\Fields\ReverseChargeSettings::supportsNormativeReference()) {
            $labels = [
                'ue_private'         => __('Reverse charge, EU private customer', WC_EL_INV_TEXTDOMAIN),
                'ue_company'         => __('Reverse charge, EU company (VIES valid)', WC_EL_INV_TEXTDOMAIN),
                'ue_company_no_vies' => __('Reverse charge, EU company (VIES not valid)', WC_EL_INV_TEXTDOMAIN),
                'extra_ue_private'   => __('Reverse charge, non-EU private customer', WC_EL_INV_TEXTDOMAIN),
                'extra_ue_company'   => __('Reverse charge, non-EU company', WC_EL_INV_TEXTDOMAIN),
            ];
            foreach (self::TU_IVA_MAPPING_TYPES as $type) {
                $fields[$labels[$type]] = (string) get_option('wc_el_inv-' . $type . '_normative_reference', '');
            }
        }
        // Only what the merchant saved: getN5RefNormative() falls back to a default that cites the DPR, which would show
        // the notice in every shop that never set N5 (the replacement at generation still covers that default).
        $n5 = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('invoice_ref_normative_N5_nature');
        $fields[__('Normative reference for N5 transactions', WC_EL_INV_TEXTDOMAIN)] = is_string($n5) ? $n5 : '';

        $map    = self::tuIvaReferenceTable()['map'];
        $result = ['automatic' => [], 'manual' => []];

        // Italian customers, lines without VAT (#532): a text of the merchant is never rewritten.
        $zero  = ItalianZeroRate::choice();
        $label = __('Italian customers: lines without VAT', WC_EL_INV_TEXTDOMAIN);
        if (null !== $zero && ItalianZeroRate::REF_OTHER !== $zero['key']) {
            $fields[$label] = $zero['ref'];
        } elseif (null !== $zero && 1 === preg_match('/633\s*\/\s*(19)?72|331\s*\/\s*(19)?93/', $zero['ref'])) {
            $result['manual'][$label] = $zero['ref'];
        }
        foreach ($fields as $label => $text) {
            $text = trim((string) preg_replace('/\s+/u', ' ', $text));
            if ('' === $text || 1 !== preg_match('/633\s*\/\s*(19)?72|331\s*\/\s*(19)?93/', $text)) {
                continue;
            }
            $result[isset($map[$text]) ? 'automatic' : 'manual'][$label] = $text;
        }

        return $result;
    }

    /**
     * Notice of the settings tabs that hold normative references (invoice, provider integration, advanced) when a saved
     * reference cites the DPR 633/72 or the DL 331/93, repealed from 1/1/2027 by the D.Lgs. 10/2026 (Testo unico IVA).
     * Shop in Italy only; nothing when no saved reference cites them.
     *
     * @param string $tab Active tab key.
     *
     * @return string
     */
    public static function tuIvaSettingsNotice(string $tab): string
    {
        if (! in_array($tab, ['invoice', 'provider-integration', 'advanced'], true) ||
            'IT' !== \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState()
        ) {
            return '';
        }

        $saved = self::tuIvaSavedReferences();
        if (empty($saved['automatic']) && empty($saved['manual'])) {
            return '';
        }

        ob_start();
        ?>
        <div class="pop-notice notice-warning">
            <p><?php \WcElectronInvoice\Functions\echoPopActionIcon('info'); ?>
                <?php esc_html_e(
                    'From 1 January 2027 the new Italian VAT consolidated act (D.Lgs. 10/2026) replaces the articles of DPR 633/72 and DL 331/93 cited in your normative references.',
                    WC_EL_INV_TEXTDOMAIN
                ); ?>
            </p>
            <?php if (! empty($saved['automatic'])) : ?>
                <p><?php esc_html_e(
                    'These references are POP texts: in documents dated from 1 January 2027 POP writes the new article for you, nothing to change.',
                    WC_EL_INV_TEXTDOMAIN
                ); ?></p>
                <ul>
                    <?php foreach ($saved['automatic'] as $label => $text) : ?>
                        <li><?php echo esc_html($label . ': ' . $text . ' → ' . self::tuIvaReference($text, self::tuIvaReferenceTable()['from'])); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <?php if (! empty($saved['manual'])) : ?>
                <p><?php esc_html_e(
                    'These references are not changed by POP: update them yourself before 1 January 2027 with the article of D.Lgs. 10/2026 that applies.',
                    WC_EL_INV_TEXTDOMAIN
                ); ?></p>
                <ul>
                    <?php foreach ($saved['manual'] as $label => $text) : ?>
                        <li><?php echo esc_html($label . ': ' . $text); ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php

        return (string) ob_get_clean();
    }
}
