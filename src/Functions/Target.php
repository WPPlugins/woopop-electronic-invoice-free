<?php
/**
 * Target.php
 *
 * Channel-vertical build helpers. A per-channel package (see
 * docs/channel-split-belgium-poc-plan.md) ships a build-injected config/target.php
 * that defines WC_EL_INV_TARGET_CHANNEL and WC_EL_INV_TARGET_LOCKED_COUNTRY. The
 * core plugin ships no such file, so every helper here is a no-op there and the
 * generic behavior is unchanged.
 *
 * @since      7.1.0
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

namespace WcElectronInvoice\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// This file is loaded by index.php before the rest of the plugin, so it is the one
// place two POP e-invoicing plugins (the generic one and a channel vertical, or two
// verticals) can briefly coexist in memory before the activation guard below sends
// the second one home. Guard the declarations so the second load is a harmless
// no-op instead of a "cannot redeclare" fatal; the winner's copy stays authoritative.
if (! function_exists(__NAMESPACE__ . '\\popInvoicingActivationConflict')) {

/**
 * Fiscal channel this package is built for ('peppol' / 'ksef' / 'sdi'), or '' in
 * the core plugin.
 *
 * @return string
 */
function targetChannel(): string
{
    if (! defined('WC_EL_INV_TARGET_CHANNEL')) {
        return '';
    }

    return strtolower(trim((string) WC_EL_INV_TARGET_CHANNEL));
}

/**
 * ISO 3166-1 alpha-2 country this package is locked to, or '' in the core plugin.
 *
 * @return string
 */
function targetLockedCountry(): string
{
    if (! defined('WC_EL_INV_TARGET_LOCKED_COUNTRY')) {
        return '';
    }

    return strtoupper(trim((string) WC_EL_INV_TARGET_LOCKED_COUNTRY));
}

/**
 * True when this is a channel-vertical build (either constant set).
 *
 * @return bool
 */
function isChannelTargetBuild(): bool
{
    return '' !== targetChannel() || '' !== targetLockedCountry();
}

/**
 * True when this build targets a channel and it is not $channel - i.e. UI and
 * entrypoints for $channel should be hidden. Always false in the core plugin.
 *
 * @param string $channel 'sdi' | 'peppol' | 'ksef'
 *
 * @return bool
 */
function targetHidesChannel(string $channel): bool
{
    $target = targetChannel();

    return '' !== $target && $target !== strtolower(trim($channel));
}

/**
 * Repo-relative marker file of each part a channel-vertical package can leave out (see
 * `exclude_paths` in build/targets.json). Presence-based on purpose: the guard follows what
 * the package really ships, so it cannot drift from the build and the generic plugin, which
 * ships every file, is unaffected.
 *
 * @return array<string,string>
 */
function prunableComponents(): array
{
    return [
        'zoho'                 => 'src/ZohoApi.php',
        'remote-notifications' => 'src/RemoteNotifications.php',
        'deactivation-survey'  => 'src/DeactivationSurvey.php',
        'codice-fiscale'       => 'assets/js/cf/codice-fiscale.js',
        'fatturapa-xsl'        => 'assets/css/invoice/fatturaPA_v1.2.2.xsl',
        // Catalog of the invoice channels a package does not target (SdI, its add-ons, KSeF, Zoho) and the
        // settings, integration and wizard partials under inc/other-channels that render them.
        'other-channels'       => 'src/OtherChannels.php',
        // The document bundle flow (hybrid PDF, PDF and XML in one request) and the settings, wizard and route files
        // under inc/germany-bundle and config that belong to it.
        'germany-bundle'       => 'src/GermanyBundle.php',
        // The SdI via POP client (the other native channel clients extend NativeApi and stay).
        'sdi-api'              => 'src/InvoiceApi.php',
        // Images of the integration cards of the other channels (the cards are already hidden in a
        // channel package by targetHidesChannel(); the presence check keeps an image out of the page
        // if the file is gone, whatever the reason).
        'card-sdi'             => 'assets/images/integrations/pop-sdi.jpg',
        'card-sdi-pec'         => 'assets/images/integrations/pop-sdi-pec.jpg',
        'card-aruba'           => 'assets/images/integrations/pop-aruba-business.jpg',
        'card-fic'             => 'assets/images/integrations/pop-fatture-in-cloud.jpg',
        'card-fic-receipts'    => 'assets/images/integrations/pop-fatture-in-cloud-corrispettivi.jpg',
        'card-fic-stock'       => 'assets/images/integrations/pop-fatture-in-cloud-magazzino.jpg',
        'card-ksef'            => 'assets/images/integrations/pop-ksef.jpg',
    ];
}

/**
 * Language folder of the POP documentation (docs.popapi.io) the links of this package point to: 'it'
 * in the generic plugin and in a package locked to Italy or San Marino, 'en' in any other
 * channel-vertical package (the documentation exists only in those two languages).
 *
 * @param string|null $lockedCountry Explicit value for tests; null reads the constant.
 * @param bool|null   $isTargetBuild Explicit value for tests; null reads the constants.
 *
 * @return string
 */
function docsLanguage($lockedCountry = null, $isTargetBuild = null): string
{
    $isTarget = null === $isTargetBuild ? isChannelTargetBuild() : (bool) $isTargetBuild;
    if (! $isTarget) {
        return 'it';
    }

    $country = null === $lockedCountry ? targetLockedCountry() : strtoupper(trim((string) $lockedCountry));

    return in_array($country, ['IT', 'SM'], true) ? 'it' : 'en';
}

/**
 * URL of a page of the POP documentation, in the language of this package (see docsLanguage()).
 *
 * @param string $path Path inside the language folder, e.g. 'guides/getting-started/'.
 *
 * @return string
 */
function docsUrl(string $path = ''): string
{
    return 'https://docs.popapi.io/' . docsLanguage() . '/' . ltrim($path, '/');
}

/**
 * URL of the page of an integration on popapi.io (Paid Memberships Pro, Paid Member Subscriptions, ...), in the
 * language of this package: the English page in a channel-vertical package, the address the plugin always linked
 * in the generic plugin and in a package that ships the other channels (the Italian one, kept in the catalog).
 *
 * @param string      $slug    Slug of the integration, e.g. 'paid-memberships-pro'.
 * @param string|null $baseDir Plugin root; null reads WC_EL_INV_DIR (tests pass a temp dir).
 *
 * @return string
 */
function integrationPageUrl(string $slug, $baseDir = null): string
{
    if (packageShips('other-channels', $baseDir)) {
        return \WcElectronInvoice\OtherChannels::integrationPageUrl($slug);
    }

    return 'https://popapi.io/integration/' . rawurlencode($slug) . '/';
}

/**
 * True when this package ships $component (see prunableComponents()). Always true in the
 * generic plugin. Every caller of a prunable class or asset checks this first, so a package
 * built without it never reaches for a file that is not there.
 *
 * @param string      $component Key of prunableComponents().
 * @param string|null $baseDir   Plugin root; null reads WC_EL_INV_DIR (tests pass a temp dir).
 *
 * @return bool
 */
function packageShips(string $component, $baseDir = null): bool
{
    $components = prunableComponents();
    if (! isset($components[$component])) {
        return false;
    }

    if (null === $baseDir) {
        $baseDir = defined('WC_EL_INV_DIR') ? WC_EL_INV_DIR : dirname(__DIR__, 2);
    }

    return is_file(rtrim((string) $baseDir, '/\\') . '/' . $components[$component]);
}

/**
 * A data table of the invoice channels a package does not target (the Italian tax regimes and VAT nature codes
 * under inc/other-channels), or an empty array when the package does not ship them: those tables only feed
 * the settings of an Italian or Spanish shop, which a package locked to another country never shows.
 *
 * @param string      $name    File name without extension: 'tax-regime', 'nature' or 'nature-es'.
 * @param string|null $baseDir Plugin root; null reads WC_EL_INV_DIR (tests pass a temp dir).
 *
 * @return array<string,mixed>
 */
function otherChannelsData(string $name, $baseDir = null): array
{
    if (null === $baseDir) {
        $baseDir = defined('WC_EL_INV_DIR') ? WC_EL_INV_DIR : dirname(__DIR__, 2);
    }

    $file = rtrim((string) $baseDir, '/\\') . '/inc/other-channels/' . basename($name) . '.php';
    if (! is_file($file)) {
        return [];
    }

    $data = include $file;

    return is_array($data) ? $data : [];
}

/**
 * Text of the recipient code (PEC or SDI code) checkout field and of its validation, or '' when the package
 * does not ship the invoice channels that collect it (the field is hidden and never validated there).
 * Not escaped: the caller escapes it where it prints it.
 *
 * @param string $key 'label', 'description', 'placeholder', 'invalid', 'not_correct' (a printf format with the
 *                    entered value), 'required' or 'column'.
 *
 * @return string
 */
function recipientCodeText(string $key): string
{
    return packageShips('other-channels') ? \WcElectronInvoice\OtherChannels::recipientCodeText($key) : '';
}

/**
 * A channel-vertical package shares option keys and hooks with the generic POP
 * plugin and with every other vertical, so only one may run per site. Returns a
 * short reason string when another POP e-invoicing plugin is already active (the
 * caller should show a notice and stop), or '' when clear.
 *
 * Always '' in the core plugin: it carries no config/target.php, so it never
 * yields - a vertical always defers to it (and to an earlier-loaded vertical).
 *
 * Must be called before this plugin defines WC_EL_INV_VERSION.
 *
 * @param bool|null       $isTargetBuild Explicit value for tests; null reads the constants.
 * @param string[]|null   $activePlugins Explicit list for tests; null reads active_plugins.
 *
 * @return string
 */
function popInvoicingActivationConflict($isTargetBuild = null, $activePlugins = null): string
{
    $isTarget = null === $isTargetBuild ? isChannelTargetBuild() : (bool) $isTargetBuild;
    if (! $isTarget) {
        return '';
    }

    // Another POP plugin (the generic one, or a vertical earlier in load order)
    // already loaded and claimed the shared runtime constant.
    if (defined('WC_EL_INV_VERSION')) {
        return 'already-loaded';
    }

    // Our own folder, whatever the main file is called (a channel-vertical package names its
    // main file after its slug, the generic plugin uses index.php).
    $selfDir = basename(dirname(__DIR__, 2));

    if (null === $activePlugins) {
        $activePlugins = (array) get_option('active_plugins', []);
        if (function_exists('is_multisite') && is_multisite()) {
            $activePlugins = array_merge(
                $activePlugins,
                array_keys((array) get_site_option('active_sitewide_plugins', []))
            );
        }
    }

    foreach ((array) $activePlugins as $entry) {
        if (! is_string($entry)) {
            continue;
        }
        $slug = strtok($entry, '/');
        if ($slug === $selfDir) {
            continue;
        }
        if ($slug === 'pop-wordpress'
            || strpos((string) $slug, 'woopop-electronic-invoice') === 0
            || strpos((string) $slug, 'pop-e-invoicing-for-') === 0
        ) {
            return 'other-active';
        }
    }

    return '';
}

/**
 * admin_notices callback: tell the site admin that two POP e-invoicing plugins
 * cannot run together. Registered by index.php only when
 * popInvoicingActivationConflict() returned non-empty.
 *
 * @return void
 */
function popInvoicingConflictNotice(): void
{
    // WC_EL_INV_TEXTDOMAIN is always defined by this point: index.php defines it
    // unconditionally (guarded only against redefinition, not against the check
    // itself) before popInvoicingActivationConflict() can ever return non-empty
    // and register this callback. No defensive fallback needed, and using the
    // constant directly (like every other translation call) lets the target
    // build's text-domain rewrite (see build-dist.sh) turn it into the
    // package's own literal domain string, same as everywhere else.
    $title   = esc_html__('POP e-invoicing', WC_EL_INV_TEXTDOMAIN);
    $message = esc_html__(
        'Another POP e-invoicing plugin is already active on this site. Only one can run at a time - deactivate the other POP plugin to use this one.',
        WC_EL_INV_TEXTDOMAIN
    );

    echo wp_kses_post('<div class="notice notice-error"><p><strong>' . $title . ':</strong> ' . $message . '</p></div>');
}

/**
 * In a country-locked build, force wc_el_inv-general_store_country to the target
 * country on every read and write, so the settings UI, channel resolution and XML
 * routing can never diverge from it. No-op in the core plugin.
 *
 * @param string|null $lockedCountry Explicit value for tests; null reads the constant.
 *
 * @return void
 */
function registerTargetCountryLock($lockedCountry = null): void
{
    $locked = null === $lockedCountry
        ? targetLockedCountry()
        : strtoupper(trim((string) $lockedCountry));

    if ('' === $locked) {
        return;
    }

    $force = static function () use ($locked) {
        return $locked;
    };

    add_filter('option_wc_el_inv-general_store_country', $force, PHP_INT_MAX);
    add_filter('default_option_wc_el_inv-general_store_country', $force, PHP_INT_MAX);
    add_filter('pre_update_option_wc_el_inv-general_store_country', $force, PHP_INT_MAX);
}

/**
 * A channel-vertical package renames the options it shares with the generic POP plugin (see
 * build/prefix-renames.php). On first run copy each value an older install stored under the
 * previous name to the new one, so a site that used the generic plugin keeps its numbering,
 * account link and settings. The old options are left in place and a value already stored
 * under the new name is never overwritten. A no-op in the core plugin, which ships no
 * config/prefix-map.php.
 *
 * @param array<string,string>|null $map Old name => new name; null reads config/prefix-map.php.
 *
 * @return int Number of options copied.
 */
function migrateRenamedOptions($map = null): int
{
    if (null === $map) {
        if (! isChannelTargetBuild()) {
            return 0;
        }

        $mapFile = (defined('WC_EL_INV_DIR') ? WC_EL_INV_DIR : trailingslashit(dirname(__DIR__, 2))) . 'config/prefix-map.php';
        if (! is_readable($mapFile)) {
            return 0;
        }

        $config = include $mapFile;
        $map    = is_array($config) && isset($config['options']) && is_array($config['options']) ? $config['options'] : [];
    }

    if ([] === $map) {
        return 0;
    }

    // One cheap lookup per request once the copy is done; a changed map runs it again.
    $doneKey = 'wc_el_inv_prefix_migration';
    $doneFor = md5((string) wp_json_encode($map));
    if (get_option($doneKey) === $doneFor) {
        return 0;
    }

    $missing = new \stdClass();
    $copied  = 0;
    foreach ($map as $old => $new) {
        $value = get_option($old, $missing);
        if ($missing === $value || $missing !== get_option($new, $missing)) {
            continue;
        }

        add_option($new, $value);
        $copied++;
    }

    update_option($doneKey, $doneFor);

    return $copied;
}

} // function_exists guard
