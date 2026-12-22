<?php
/**
 * Utils.php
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

namespace WcElectronInvoice\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Integrations;
use WcElectronInvoice\Plugin;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\Sanitize\Arrays;
use WcElectronInvoice\Sanitize\Text;
use WcElectronInvoice\WooCommerce\Fields\GeneralFields;
use WcElectronInvoice\WooCommerce\Fields\InvoiceFields;
use WcElectronInvoice\Xml\CreateXml;

/**
 * Filter Input
 *
 * @param array  $data    The haystack of the elements.
 * @param string $key     The key of the element within the haystack to filter.
 * @param int    $filter  The filter to use.
 * @param array  $options The option for the filter var.
 *
 * @return bool|mixed The value filtered on success false if filter fails or key doesn't exists.
 * @uses  filter_var() To filter the value.
 *
 * @since 1.0.0
 *
 */
function filterInput($data, $key, $filter = FILTER_DEFAULT, $options = array())
{
    // Support for PHP >= 8.1
    // 513 = FILTER_SANITIZE_STRING
    if ((phpversion() >= 8.1) && $filter === 513) {
        $filter = FILTER_UNSAFE_RAW;
    }

    if (isset($data[$key])) {
        // If the value is an array, filter recursively
        if (is_array($data[$key])) {
            return array_map(function ($value) use ($filter, $options) {
                return filter_var($value, $filter, $options);
            }, $data[$key]);
        }

        // Filter single value
        return filter_var($data[$key], $filter, $options);
    }

    return false;
}

/**
 * Read one value from request data (`$_POST`, `$_GET`, ...), unslashed and sanitized.
 *
 * WordPress adds slashes to request data, so a value must be unslashed before it is used; this does it
 * and sanitizes according to $type. The caller is responsible for having verified the request (nonce
 * and capability) before reading, as with any request data.
 *
 * Types: 'text' (sanitize_text_field), 'key' (sanitize_key), 'int' (cast), 'digits' (only the characters of an
 * integer are kept, as a string, like FILTER_SANITIZE_NUMBER_INT), 'email', 'url', 'textarea',
 * 'raw' (unslashed only: the caller sanitizes it, e.g. JSON that is decoded and cleaned afterwards) and
 * 'array' (every value sanitized with sanitize_text_field).
 *
 * @since 7.1.0
 *
 * @param array|mixed $source  The request array, e.g. $_POST.
 * @param string      $key     The key to read.
 * @param string      $type    How to sanitize the value.
 * @param mixed       $default Returned when the key is missing.
 *
 * @return mixed
 */
function requestField($source, string $key, string $type = 'text', $default = '')
{
    if (! is_array($source) || ! isset($source[$key])) {
        return $default;
    }

    return sanitizeFieldValue(wp_unslash($source[$key]), $type, $default);
}

/**
 * Sanitize one value according to $type (see requestField() for the types).
 *
 * The value must already be unslashed: request data goes through requestField(), which unslashes first.
 *
 * @since 7.1.0
 *
 * @param mixed  $value   The unslashed value.
 * @param string $type    How to sanitize the value.
 * @param mixed  $default Returned when the value has the wrong shape for the type.
 *
 * @return mixed
 */
function sanitizeFieldValue($value, string $type = 'text', $default = '')
{
    switch ($type) {
        case 'array':
            return is_array($value) ? map_deep($value, 'sanitize_text_field') : $default;
        case 'raw':
            return $value;
        case 'int':
            return is_scalar($value) ? (int)$value : $default;
        case 'digits':
            return is_scalar($value) ? (string)preg_replace('/[^0-9+\-]/', '', (string)$value) : $default;
        case 'key':
            return is_scalar($value) ? sanitize_key((string)$value) : $default;
        case 'email':
            return is_scalar($value) ? sanitize_email((string)$value) : $default;
        case 'url':
            return is_scalar($value) ? esc_url_raw((string)$value) : $default;
        case 'textarea':
            return is_scalar($value) ? sanitize_textarea_field((string)$value) : $default;
        case 'text':
        default:
            return is_scalar($value) ? sanitize_text_field((string)$value) : $default;
    }
}

/**
 * Read one value from data that is already unslashed (WooCommerce's posted checkout data, an internal
 * array), sanitized according to $type.
 *
 * Same as requestField() minus the unslash: running wp_unslash() twice would strip real backslashes.
 *
 * @since 7.1.0
 *
 * @param array|mixed $source  The data, e.g. the posted checkout data.
 * @param string      $key     The key to read.
 * @param string      $type    How to sanitize the value.
 * @param mixed       $default Returned when the key is missing.
 *
 * @return mixed
 */
function sanitizedField($source, string $key, string $type = 'text', $default = '')
{
    if (! is_array($source) || ! isset($source[$key])) {
        return $default;
    }

    return sanitizeFieldValue($source[$key], $type, $default);
}

/**
 * Pick some fields of the request data, unslashed and sanitized, to hand to an extensible filter or action
 * in place of the whole request array.
 *
 * A text value is sanitized with sanitize_text_field(), an array value item by item; keys that are
 * missing from the request are left out.
 *
 * @since 7.1.0
 *
 * @param array|mixed $source The request array, e.g. $_POST.
 * @param string[]    $keys   The keys to pick.
 *
 * @return array
 */
function requestFields($source, array $keys): array
{
    $fields = [];

    foreach ($keys as $key) {
        if (! is_array($source) || ! isset($source[$key])) {
            continue;
        }

        $value        = wp_unslash($source[$key]);
        $fields[$key] = is_array($value)
            ? map_deep($value, 'sanitize_text_field')
            : (is_scalar($value) ? sanitize_text_field((string)$value) : '');
    }

    return $fields;
}

/**
 * Pick some fields of data that is already unslashed (the parameters a handler has just read from its request), to hand
 * on in place of the whole array.
 *
 * Same as requestFields() minus the unslash: running wp_unslash() twice would strip real backslashes.
 *
 * @since 7.2.0
 *
 * @param array|mixed $source The unslashed data.
 * @param string[]    $keys   The keys to pick.
 *
 * @return array
 */
function sanitizedFields($source, array $keys): array
{
    $fields = [];

    foreach ($keys as $key) {
        if (! is_array($source) || ! isset($source[$key])) {
            continue;
        }

        $value        = $source[$key];
        $fields[$key] = is_array($value)
            ? map_deep($value, 'sanitize_text_field')
            : (is_scalar($value) ? sanitize_text_field((string)$value) : '');
    }

    return $fields;
}

/**
 * The parameters of the internal call (WP-Cron) being run, or null outside of one.
 *
 * WP-Cron runs the same actions as the browser, but there is no request to read from: the cron callback hands
 * over its parameters instead (see runInternalRequest()), and code deeper in the flow reads them through
 * requestParam() rather than from $_POST.
 *
 * @since 7.1.0
 *
 * @param array|null|false $set Pass an array (or null to clear) to change it; false only reads.
 *
 * @return array|null
 */
function internalRequestContext($set = false)
{
    static $context = null;

    if (false !== $set) {
        $context = $set;
    }

    return $context;
}

/**
 * Run a callback as an internal call with its own parameters (no request, no $_POST).
 *
 * @since 7.1.0
 *
 * @param array    $request  The parameters (id, provider, action, method...).
 * @param callable $callback Receives the parameters.
 *
 * @return mixed
 */
function runInternalRequest(array $request, callable $callback)
{
    $previous = internalRequestContext();
    internalRequestContext($request);

    try {
        return $callback($request);
    } finally {
        internalRequestContext($previous);
    }
}

/**
 * Hand the parameters of a verified AJAX action to the code deeper in its flow, as an internal call does.
 *
 * The AJAX handlers that start a document flow call this once they have verified the nonce and the capability, with
 * the parameters they have just read, so that requestParam() answers from them and never from $_POST. An internal call
 * (WP-Cron) already has its context and is left alone. The AJAX request ends with the handler, so nothing is cleared.
 *
 * @since 7.1.0
 *
 * @param array $request   The parameters the handler read ("action", "method"...); only those two are kept.
 * @param bool  $unslashed True when the handler has already unslashed and sanitized them where it read them from the
 *                         request (they are then only sanitized again, never unslashed twice).
 *
 * @return void
 */
function bindRequestParams(array $request, bool $unslashed = false): void
{
    if (null !== internalRequestContext()) {
        return;
    }

    internalRequestContext($unslashed ? sanitizedFields($request, ['action', 'method']) : requestFields($request, ['action', 'method']));
}

/**
 * Read a parameter of the running action: from its internal call or from the parameters its AJAX handler bound.
 *
 * It never reads the request: the handler (see bindRequestParams()) or the cron callback (see runInternalRequest())
 * hands the parameters over after the action's nonce and capability check.
 *
 * @since 7.1.0
 *
 * @param string $key     Parameter name.
 * @param string $type    See requestField().
 * @param mixed  $default Returned when the parameter is missing.
 *
 * @return mixed
 */
function requestParam(string $key, string $type = 'text', $default = '')
{
    $context = internalRequestContext();

    return requestField(is_array($context) ? $context : [], $key, $type, $default);
}

/**
 * The posted settings form, unslashed, or an empty array when the request is not a verified submission of it.
 *
 * WordPress's options.php verifies the settings nonce ("<option group>-options") before it calls the sanitize
 * callback; the same nonce is verified here, so the extra fields of the form (tab, environment, checkboxes) are
 * only ever read from a genuine submission and never from another request that happens to update the options.
 *
 * @since 7.1.0
 *
 * @param string $optionsName Name of the option the form saves.
 *
 * @return array
 */
function verifiedSettingsPost(string $optionsName): array
{
    if (! isset($_POST['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), $optionsName . '_group-options')) {
        return [];
    }

    // The whole form, unslashed and put through the sanitizer of the plugin's settings (sanitize(), the one the
    // register_setting() callback uses): its callers read a few fields of it and sanitize them once more, and that
    // second pass changes nothing on a value that went through the first.
    return (array)sanitize(wp_unslash($_POST));
}

/**
 * The fields of a submitted WooCommerce checkout or address form, unslashed and sanitized, or an empty array when the
 * request is not a verified submission of one of them.
 *
 * WooCommerce verifies the nonce of its checkout ('woocommerce-process_checkout') and of its address form
 * ('woocommerce-edit_address') when it processes the submission; the same nonce is verified here, before the
 * fields are read, so the "required" rules of the fiscal fields are only ever computed from a genuine submission.
 * A guest's nonce is tied to the WooCommerce session, set up before the plugin loads its fields.
 *
 * @since 7.1.0
 *
 * @param string[] $keys The fields to read.
 *
 * @return array
 */
function wcCheckoutPost(array $keys): array
{
    // The checkout form posts its own nonce field, the address form another, WooCommerce also accepts the generic
    // `_wpnonce` for either: the first one that checks out is enough.
    if (! isset($_POST['woocommerce-process-checkout-nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['woocommerce-process-checkout-nonce'])), 'woocommerce-process_checkout')) {
        if (! isset($_POST['woocommerce-edit-address-nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['woocommerce-edit-address-nonce'])), 'woocommerce-edit_address')) {
            if (! isset($_POST['_wpnonce']) || (! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'woocommerce-process_checkout') && ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'woocommerce-edit_address'))) {
                return [];
            }
        }
    }

    // The fields asked for, unslashed and sanitized where they are read (same as requestFields(): a list of values
    // item by item, anything else as text).
    $fields = [];
    foreach ($keys as $key) {
        if (! isset($_POST[$key])) {
            continue;
        }

        $fields[$key] = is_array($_POST[$key])
            ? map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field')
            : (is_scalar($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '');
    }

    return $fields;
}

/**
 * Whether a key belongs to the plugin's own options ("wc_el_inv-..." or "wc_el_inv_..."). Anything else must never be
 * written to the options table, or into the plugin's settings, from the settings form or from an import.
 *
 * @since 7.1.0
 *
 * @param mixed $key
 *
 * @return bool
 */
function isPluginOptionKey($key): bool
{
    return is_string($key) && (0 === strpos($key, 'wc_el_inv-') || 0 === strpos($key, 'wc_el_inv_'));
}

/**
 * Keep only the plugin's own options from an imported collection, sanitized like the form input.
 *
 * @since 7.1.0
 *
 * @param mixed $decoded The decoded JSON of the import field.
 *
 * @return array
 */
function sanitizeImportedOptions($decoded): array
{
    if (! is_array($decoded)) {
        return [];
    }

    $clean = [];
    foreach ($decoded as $key => $value) {
        if (! isPluginOptionKey($key)) {
            continue;
        }

        $clean[$key] = sanitizeNestedOptionValues(sanitize($value));
    }

    return $clean;
}

/**
 * Sanitize every scalar nested under the value of an option, whatever its key.
 *
 * sanitize() cleans a nested value only when its own key carries the plugin prefix; a posted or imported option
 * that holds an array could so keep values with other keys as they came. Scalars that are not text (numbers,
 * booleans) are kept, strings go through sanitize_text_field(); a value that is not an array is returned as it is,
 * the first level keeps the treatment of sanitize().
 *
 * @param mixed $value The value of an option, already put through sanitize().
 *
 * @return mixed
 */
function sanitizeNestedOptionValues($value)
{
    if (! is_array($value)) {
        return $value;
    }

    $clean = [];
    foreach ($value as $key => $item) {
        if (is_array($item)) {
            $clean[$key] = sanitizeNestedOptionValues($item);
            continue;
        }

        $clean[$key] = is_string($item) ? sanitize_text_field($item) : $item;
    }

    return $clean;
}

/**
 * Resolve the current user plan level from the wizard cache when available.
 *
 * @return string
 */
function getCurrentUserPlanLevel(): string
{
    $cachedLevel = (string)get_option('pop_user_level', '');

    if (class_exists('\\WcElectronInvoice\\Wizard') &&
        method_exists('\\WcElectronInvoice\\Wizard', 'popGetUserLevel')
    ) {
        $resolvedLevel = (string)\WcElectronInvoice\Wizard::popGetUserLevel();
        if ('' !== $resolvedLevel) {
            return $resolvedLevel;
        }
    }

    return '' !== $cachedLevel ? $cachedLevel : 'free';
}

/**
 * Compare plan levels using the public POP level ordering.
 *
 * @param string $level
 * @param string $compare
 *
 * @return bool
 */
function isUserPlanLevelGte(string $level, string $compare): bool
{
    $levels = ['free', 'basic', 'growth', 'pro', 'enterprise'];

    $levelIndex   = array_search($level, $levels, true);
    $compareIndex = array_search($compare, $levels, true);

    if (false === $levelIndex || false === $compareIndex) {
        return false;
    }

    return $levelIndex >= $compareIndex;
}

/**
 * Return the premium badge label based on the required plan and current level.
 *
 * Free users still see the generic paid label, while paid users see the exact
 * entry plan for the locked feature.
 *
 * @param string      $requiredLevel
 * @param string|null $currentLevel
 *
 * @return string
 */
function getPremiumBadgeLabel(string $requiredLevel, ?string $currentLevel = null): string
{
    $currentLevel = null !== $currentLevel && '' !== $currentLevel ? $currentLevel : getCurrentUserPlanLevel();

    if (! isUserPlanLevelGte($currentLevel, 'basic')) {
        return esc_html__('Paid only', WC_EL_INV_TEXTDOMAIN);
    }

    return sprintf(
        // translators: %s: required plan level name.
        esc_html__('From %s', WC_EL_INV_TEXTDOMAIN),
        ucfirst($requiredLevel)
    );
}

/**
 * Convert HTML and shortcode content to readable plain text.
 *
 * @param mixed $string
 * @param bool  $removeBreaks
 *
 * @return string
 */
function plainTextFromHtml($string, $removeBreaks = false): string
{
    if (null === $string) {
        return '';
    }

    if (! is_scalar($string)) {
        return '';
    }

    $string = (string)$string;
    if ('' === $string) {
        return '';
    }

    $string = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', ' ', $string);
    $string = preg_replace('/<img[^>]+\>/i', ' ', $string);
    $string = preg_replace('/<(br|\/p|\/div|\/li|\/tr|\/td|\/th|\/h[1-6])[^>]*>/i', "\n", $string);
    $string = strip_shortcodes($string);
    $string = wp_strip_all_tags($string);
    $string = html_entity_decode($string, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $string = mb_convert_encoding($string, 'UTF-8', 'auto');
    $string = str_replace("\xc2\xa0", ' ', $string);
    $string = preg_replace("/\r\n?/", "\n", $string);
    $string = preg_replace("/[ \t]+\n/", "\n", $string);
    $string = preg_replace("/\n{3,}/", "\n\n", $string);
    $string = preg_replace('/ {2,}/', ' ', $string);

    if ($removeBreaks) {
        $string = preg_replace('/\s+/', ' ', $string);
    }

    return trim($string);
}

/**
 * Normalize text for SDI / fiscal XML nodes.
 *
 * @param mixed $string
 * @param bool  $removeBreaks
 * @param bool  $preserveDashes
 *
 * @return string
 */
function normalizeSdiText($string, $removeBreaks = false, $preserveDashes = false): string
{
    $string = plainTextFromHtml($string, $removeBreaks);
    if ('' === $string) {
        return '';
    }

    $string = str_replace('€', ' EUR ', $string);
    $string = str_replace('&', ' AND ', $string);
    $string = str_replace('#', ' NUM ', $string);
    $string = str_replace('%', ' PCT ', $string);
    $string = str_replace(array('!', '*', '^', '£', '$', '@', '§', '_', '\\', '/'), ' ', $string);
    $string = str_replace(array('<', '>', '"', "'", '`'), ' ', $string);
    $string = preg_replace('/[´`“”’]/u', ' ', $string);
    $string = preg_replace('/[–]/u', ' ', $string);

    if (! $preserveDashes && ! filter_var($string, FILTER_VALIDATE_EMAIL)) {
        $string = str_replace('-', ' ', $string);
    }

    $string = normalizeSdiAscii($string);

    if ($removeBreaks) {
        $string = preg_replace('/\s+/', ' ', $string);
    }

    $string = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $string);
    $string = removeEmoji($string);
    $string = preg_replace($removeBreaks ? '/\s+/' : '/ {2,}/', ' ', $string);

    return trim($string);
}

/**
 * Normalize SDI text to a conservative ASCII subset.
 *
 * @param string $string
 *
 * @return string
 */
function normalizeSdiAscii($string): string
{
    $string = strtr($string, array(
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
        'Æ' => 'AE', 'Ç' => 'C', 'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'Ð' => 'D', 'Ñ' => 'N',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'Ý' => 'Y', 'Þ' => 'TH',
        'ß' => 'ss', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
        'å' => 'a', 'æ' => 'ae', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e',
        'ë' => 'e', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ð' => 'd',
        'ñ' => 'n', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ø' => 'o', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y',
        'þ' => 'th', 'ÿ' => 'y', 'Œ' => 'OE', 'œ' => 'oe', 'Š' => 'S', 'š' => 's',
        'Ž' => 'Z', 'ž' => 'z', 'Ł' => 'L', 'ł' => 'l', 'Ą' => 'A', 'ą' => 'a',
        'Ć' => 'C', 'ć' => 'c', 'Ę' => 'E', 'ę' => 'e', 'Ń' => 'N', 'ń' => 'n',
        'Ś' => 'S', 'ś' => 's', 'Ź' => 'Z', 'ź' => 'z', 'Ż' => 'Z', 'ż' => 'z',
    ));

    if (function_exists('remove_accents')) {
        $string = remove_accents($string);
    } elseif (function_exists('iconv')) {
        $normalized = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $string);
        if (false !== $normalized) {
            $string = $normalized;
        }
    }

    return strtr($string, array(
        'Æ' => 'AE',
        'æ' => 'ae',
        'Œ' => 'OE',
        'œ' => 'oe',
        'Ø' => 'O',
        'ø' => 'o',
        'Ð' => 'D',
        'ð' => 'd',
        'Þ' => 'TH',
        'þ' => 'th',
        'ß' => 'ss',
        'Ł' => 'L',
        'ł' => 'l',
    ));
}

/**
 * Normalize text for PEPPOL / UBL business text nodes.
 *
 * @param mixed $string
 * @param bool  $removeBreaks
 *
 * @return string
 */
function normalizePeppolText($string, $removeBreaks = false): string
{
    $string = plainTextFromHtml($string, $removeBreaks);
    if ('' === $string) {
        return '';
    }

    if ($removeBreaks) {
        $string = preg_replace('/\s+/', ' ', $string);
    }

    $string = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $string);
    $string = preg_replace($removeBreaks ? '/\s+/' : '/ {2,}/', ' ', $string);

    return trim($string);
}

/**
 * removeEmoji
 *
 * @param $string
 *
 * @return array|mixed|string|string[]|null
 */
function removeEmoji($string)
{
    // Match Enclosed Alphanumeric Supplement
    $regexAlphanumeric = '/[\x{1F100}-\x{1F1FF}]/u';
    $clearString       = preg_replace($regexAlphanumeric, '', $string);

    // Match Miscellaneous Symbols and Pictographs
    $regexSymbols = '/[\x{1F300}-\x{1F5FF}]/u';
    $clearString  = preg_replace($regexSymbols, '', $clearString);

    // Match Emoticons
    $regexEmoticons = '/[\x{1F600}-\x{1F64F}]/u';
    $clearString    = preg_replace($regexEmoticons, '', $clearString);

    // Match Transport And Map Symbols
    $regexTransport = '/[\x{1F680}-\x{1F6FF}]/u';
    $clearString    = preg_replace($regexTransport, '', $clearString);

    // Match Supplemental Symbols and Pictographs
    $regexSupplemental = '/[\x{1F900}-\x{1F9FF}]/u';
    $clearString       = preg_replace($regexSupplemental, '', $clearString);

    // Match Miscellaneous Symbols
    $regexMisc   = '/[\x{2600}-\x{26FF}]/u';
    $clearString = preg_replace($regexMisc, '', $clearString);

    // Match Dingbats
    $regexDingbats = '/[\x{2700}-\x{27BF}]/u';
    $clearString   = preg_replace($regexDingbats, '', $clearString);

    if ('' !== $clearString && is_string($clearString)) {
        $string = $clearString;
    }

    return $string;
}

/**
 * Sanitize function
 *
 * @param $input string|array The string or array to sanitize
 *
 * @return array|bool|string  Sanitized value text or array, otherwise false
 * @since 1.0.0
 *
 */
function sanitize($input)
{
    if (is_string($input)) {
        try {
            return Text::sanitize($input);
        } catch (\Exception $e) {
            echo esc_html__('Input is not a string: ', WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage()) . "\n";
        };
    } elseif (is_int($input) || is_numeric($input)) {
        try {
            return strpos($input, '.') !== false ? (float)$input : (int)$input;
        } catch (\Exception $e) {
            echo esc_html__('Input is not a int/float value: ',
                    WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage()) . "\n";
        };
    } elseif (is_array($input)) {
        try {
            return Arrays::sanitize($input);
        } catch (\Exception $e) {
            echo esc_html__('Input is not an array: ', WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage()) . "\n";
        };
    } else {
        return false;
    }
}

/**
 * WpMl Switch language
 *
 * @since 1.0.0
 */
function switchLang()
{
    if (isWpmlActive() && defined('ICL_LANGUAGE_CODE')) {
        global $sitepress;
        $sitepress->switch_lang(ICL_LANGUAGE_CODE);
    }
}

/**
 * Get current lang
 *
 * @return string
 * @since 1.0.0
 *
 */
function getCurrentLanguage()
{
    if (isWpmlActive() && defined('ICL_LANGUAGE_CODE') && ! empty(ICL_LANGUAGE_CODE)) {
        return strtolower(substr(trim((string) ICL_LANGUAGE_CODE), 0, 2));
    }

    $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
    $locale = trim((string) $locale);
    if ('' === $locale) {
        return '';
    }

    if (preg_match('/^([a-z]{2})[_-]?[A-Z]{0,2}$/i', $locale, $matches)) {
        return strtolower((string) $matches[1]);
    }

    return strtolower(substr($locale, 0, 2));
}

/**
 * Resolve the POP document language override.
 *
 * Priority:
 * 1. Customer country id, when available.
 * 2. WordPress locale mapped to a POP country/language code.
 *
 * @param string|null $customerCountryId
 *
 * @return string|null
 */
function resolveDocumentLanguageOverride(?string $customerCountryId = null): ?string
{
    $customerCountryId = strtoupper(trim((string)$customerCountryId));
    if ('' !== $customerCountryId) {
        return $customerCountryId;
    }

    $locale = (string)get_locale();
    if ('' === $locale) {
        return null;
    }

    if (preg_match('/^[a-z]{2}[_-]([A-Z]{2})$/', $locale, $matches)) {
        return strtoupper((string)$matches[1]);
    }

    $language = strtoupper((string)substr($locale, 0, 2));
    if (preg_match('/^[A-Z]{2}$/', $language)) {
        return $language;
    }

    return null;
}

/**
 * Resolve the current WordPress locale in normalized form.
 *
 * @return string|null
 */
function resolveWpLocaleLanguageCode(): ?string
{
    $locale = trim((string)get_locale());
    if ('' === $locale) {
        return null;
    }

    if (preg_match('/^([a-z]{2})[_-]([A-Z]{2})$/', $locale, $matches)) {
        return strtolower((string)$matches[1]) . '_' . strtoupper((string)$matches[2]);
    }

    if (preg_match('/^[a-z]{2}$/', $locale)) {
        return strtolower($locale);
    }

    return str_replace('-', '_', $locale);
}

/**
 * TODO: add cozmos
 * TODO: use apply_filters and hook from single for-addons.
 *
 * @return mixed|string|void
 */
function getBusinessBillingCountry()
{
    if (isWooCommerceActive()) {
        $shop_location = wc_get_base_location();
        $shop_country  = $shop_location['country'];

        if (! empty($shop_country)) {
            return $shop_country;
        }
    }

    if (isPaidMembershipsProActive()) {
        $business_address   = get_option('pmpro_business_address', []);
        $merchantVatCountry = $business_address['billing_country'] ?? '';
        if (! empty($merchantVatCountry)) {
            return $merchantVatCountry;
        }
    }

    return '';
}

/**
 * Send a JSON response back to an Ajax request, indicating failure.
 *
 * If the `$data` parameter is a WP_Error object, the errors
 * within the object are processed and output as an array of error
 * codes and corresponding messages. All other types are output
 * without further processing.
 *
 * @param mixed $data        Data to encode as JSON, then print and die.
 * @param int   $status_code The HTTP status code to output.
 *
 * @since 1.0.0
 *
 */
function sendJsonError($data = null, $status_code = null)
{
    $response = array('success' => false);

    if (isset($data)) {
        if (is_wp_error($data)) {
            $result = array();
            foreach ($data->errors as $code => $messages) {
                foreach ($messages as $message) {
                    $result[] = array('code' => $code, 'message' => $message);
                }
            }

            $response['data'] = $result;
        } else {
            $response['data'] = $data;
        }
    }

    sendJson($response, $status_code);
}

/**≤
 * Send a JSON response back to an Ajax request.
 *
 * @param mixed $response    Variable (usually an array or object) to encode as JSON,
 *                           then print and die.
 * @param int   $status_code The HTTP status code to output.
 *
 * @since 1.0.0
 *
 */
function sendJson($response, $status_code = null)
{
    @header('Content-Type: application/json; charset=' . get_option('blog_charset'));

    if (null !== $status_code) {
        status_header($status_code);
    }

    echo wp_json_encode($response);

    if (wp_doing_ajax()) {
        wp_die('', '', array(
            'response' => null,
        ));
    } else {
        die;
    }
}

/**
 * Get Post Meta
 *
 * Reads the meta of an order or refund through the provider. When the id is not an order, the meta of a
 * WooCommerce product or variation is read instead (per product settings such as the reverse charge and the
 * gift product toggles). Any other post type returns the default.
 *
 * @param        $key
 * @param mixed  $default
 * @param int    $post
 * @param bool   $single
 * @param string $type
 * @param string $provider This must be provided. Defaulted to "woocommerce" just to avoid rewriting all the old code
 *
 * @return false|mixed|null
 */
function getPostMeta($key, $default = false, $post = 0, $single = true, $type = 'order', $provider = 'woocommerce')
{
    // Provider support
    $order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($post, $provider);
    if (is_subclass_of($order, '\WcElectronInvoice\Providers\Order') ||
        is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {

        return $order->get_meta($key, $single) ?? $default;
    }

    return getProductMeta($key, $default, $post, $single, $provider);
}

/**
 * Get the meta of a WooCommerce product or variation (not of an order).
 *
 * Only WooCommerce products are read, and only when the post really is a product or a variation: an id that is
 * not an order may still be the id of an unrelated post (a PMPro level, an order stored as a post).
 *
 * @param string $key
 * @param mixed  $default Returned when the meta does not exist or is empty. A null default returns the stored value as is.
 * @param int    $post    Product or variation id.
 * @param bool   $single
 * @param string $provider
 *
 * @return mixed
 */
function getProductMeta($key, $default, $post, $single = true, $provider = 'woocommerce')
{
    $postId = is_numeric($post) ? absint($post) : 0;
    if ('woocommerce' !== $provider || ! $postId ||
        ! in_array(get_post_type($postId), array('product', 'product_variation'), true)
    ) {
        return $default;
    }

    if (! metadata_exists('post', $postId, $key) && null !== $default) {
        return $default;
    }

    $metaValue = get_post_meta($postId, $key, $single);
    if (($single && '' === $metaValue || ! $single && empty($metaValue)) && null !== $default) {
        return $default;
    }

    return $metaValue;
}

/**
 * getPostType
 *
 * @param        $postID
 * @param string $type
 *
 * @return false|string|null
 */
function getPostType($postID, $type = 'order')
{
    // WooCommerce Support for High-Performance Order Storage
    if ('order' === $type && class_exists('\Automattic\WooCommerce\Utilities\OrderUtil') &&
        \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()
    ) {
        return \Automattic\WooCommerce\Utilities\OrderUtil::get_order_type($postID) ?: null;
    } else {
        return get_post_type($postID) ?: null;
    }
}

/**
 * No Key message
 *
 * @param $key
 *
 * @return bool
 * @since 1.0.0
 *
 */
function noKey($key)
{
    if (! $key) {
        return true;
    }

    return false;
}

/**
 * Is Associative Array
 *
 * @param array $array The array to know if is associative or not.
 *
 * @return bool         True if array is associative, false otherwise.
 * @since  1.0.0
 *
 */
function isArrayAssoc(array $array)
{
    return array_keys($array) !== range(0, count($array) - 1);
}

/**
 * Implode Assoc
 *
 * Implode an associative array
 *
 * @param string $glue    The string to use for separate the elements value.
 * @param string $assGlue The string to use to separate key and value.
 * @param array  $arr     The array to implode.
 *
 * @return string|bool The array imploded. False if $arr is not an array. False if $arr is not associative.
 * @since 1.0.0
 *
 */
function implodeAssoc($glue, $assGlue, $arr)
{
    if (wp_is_numeric_array($arr)) {
        return false;
    }

    // The string.
    $string = '';

    foreach ($arr as $k => $v) {
        if (! $v) {
            continue;
        }

        $string .= $k . $assGlue . $v . $glue;
    }

    // Remove the latest glue string.
    $string = rtrim($string, $glue);

    return $string;
}

/**
 * Insert an element into array in a specific position
 *
 * @param array $needle    The array to insert in.
 * @param array $haystack  The array to insert on.
 * @param mixed $pos       The key or index where the array should be inserted.
 * @param bool  $preserve  If the original value and positions should be preserved.
 * @param bool  $recursive To merge recursively or not the result array.
 *
 * @return array            The new merged array
 * @since  1.0.0
 *
 */
function arrayInsertInPos($needle, array &$haystack, $pos, $preserve = false, $recursive = false)
{
    $keys = array_filter(array_intersect(array_keys($needle), array_keys($haystack)), 'is_string');

    if (is_array($pos)) {
        list($key, $before) = $pos;
        $before = (isset($before) && true === $before) ? true : false;
        $pos    = array_search($key, array_keys($haystack), true);
        $pos    = $before ? $pos : $pos + 1;
    }

    if ($keys) {
        if ($preserve) {
            $arr =& $needle;
        } else {
            $arr =& $haystack;
        }

        foreach ($keys as $k => $v) {
            unset($arr[$v]);
        }
    }

    $start    = array_splice($haystack, 0, (int)$pos);
    $func     = $recursive ? 'array_merge_recursive' : 'array_merge';
    $haystack = call_user_func_array($func, array($start, (array)$needle, $haystack));

    return $haystack;
}

/**
 * Merge two arrays.
 *
 * @param array $a1 First array to merge.
 * @param array $a2 Second array to merge.
 *
 * @return array
 * @since 5.5.4
 */
function arrayOverlay($a1, $a2)
{

    foreach ($a1 as $k => $v) {
        if (! array_key_exists($k, $a2)) {
            continue;
        }
        if (is_array($v) && is_array($a2[$k])) {
            $a1[$k] = wc_array_overlay($v, $a2[$k]);
        } else {
            $a1[$k] = $a2[$k];
        }
    }

    return $a1;
}

/**
 * User to sort checkout fields based on priority with uasort.
 *
 * @param array $a First field to compare.
 * @param array $b Second field to compare.
 *
 * @return int
 * @since 5.5.4
 */
function checkoutFieldsUasortComparison($a, $b)
{
    /*
     * We are not guaranteed to get a priority
     * setting. So don't compare if they don't
     * exist.
     */
    if (! isset($a['priority'], $b['priority'])) {
        return 0;
    }

    return uasortComparison($a['priority'], $b['priority']);
}

/**
 * User to sort two values with ausort.
 *
 * @param int $a First value to compare.
 * @param int $b Second value to compare.
 *
 * @return int
 * @since 5.5.4
 */
function uasortComparison($a, $b)
{
    if ($a === $b) {
        return 0;
    }

    return ($a < $b) ? -1 : 1;
}

/**
 * showAdminNotice
 *
 * @param $messageText
 * @param $type
 * @param $notice_class
 * @param $hook
 *
 * @return void
 */
function showAdminNotice(
    $messageText,
    $type = 'updated',
    $notice_class = 'pop-notice',
    $hook = 'admin_notices',
    $html = false
) {
    $message = '<div class="notice ' . esc_attr($notice_class) . ' notice-' . esc_attr($type) . '  is-dismissible">';
    if (! $html) {
        $messageText = esc_html($messageText);
    }

    $noticeAllowedHtml = ['div' => ['class' => true], 'p' => [], 'b' => [], 'br' => [], 'u' => [], 'span' => ['class' => true]];
    $messageText       = wp_kses($messageText, $noticeAllowedHtml);
    $message           .= '<p>' . $messageText . '</p>';
    $message           .= '</div>';

    if ($hook) {
        add_action($hook, function () use ($message, $noticeAllowedHtml) {
            echo wp_kses($message, $noticeAllowedHtml);
        });
    } else {
        echo wp_kses($message, $noticeAllowedHtml);
    }
}

/**
 * The name of the plugin that is running, as its main file header says.
 *
 * The header is rewritten for every package built from this code (the Belgium package is not called like the core),
 * so it is the one place that is always right.
 *
 * @param string|null $file The main plugin file; the running plugin's own when omitted.
 *
 * @return string
 */
function pluginDisplayName($file = null)
{
    $name = '';

    if (null === $file && defined('WC_EL_INV_DIR') && defined('WC_EL_INV_PLUGIN_BASENAME')) {
        $file = WC_EL_INV_DIR . basename(WC_EL_INV_PLUGIN_BASENAME);
    }

    if (is_string($file) && is_readable($file) && function_exists('get_file_data')) {
        $data = get_file_data($file, ['Name' => 'Plugin Name']);
        $name = trim((string)($data['Name'] ?? ''));
    }

    if ('' === $name) {
        $name = defined('WC_EL_INV_NAME') ? (string)WC_EL_INV_NAME : 'POP';
    }

    return $name;
}

/**
 * pluginNotice
 *
 * @return void
 * @since 1.0.0
 *
 */
function pluginNotice()
{
    if (! haveAnActiveProvider()) :
        $message = sprintf(
            '<b>%s</b><br>%s %s',
            esc_html(pluginDisplayName()),
            esc_html__(
                'Warning: there is no active provider, the plugin needs a provider to work.',
                WC_EL_INV_TEXTDOMAIN
            ),
            esc_html__(
                'Please activate WooCommerce or a supported membership plugin (Paid Memberships Pro, Paid Member Subscriptions).',
                WC_EL_INV_TEXTDOMAIN
            )
        );
        showAdminNotice($message, 'error', 'pop-notice', 'admin_notices', true);
    endif;
}

/**
 * Helper for get Wc Order class name
 *
 * @param $obj
 * @param $classname
 *
 * @return string
 *
 * @since 2.2
 * - Support for WC Admin package
 *
 */
function wcOrderClassName($obj, $classname)
{
    if (isWooCommerceActive() && \WC()->version >= '4.0.1') {
        if ('\WC_Order' === $classname) {
            if ($obj instanceof \WC_Order) {
                return '\WC_Order';
            } elseif ($obj instanceof \Automattic\WooCommerce\Admin\Overrides\Order) {
                return '\Automattic\WooCommerce\Admin\Overrides\Order';
            }
        } elseif ('\WC_Order_Refund' === $classname) {
            if ($obj instanceof \WC_Order_Refund) {
                return '\WC_Order_Refund';
            } elseif ($obj instanceof \Automattic\WooCommerce\Admin\Overrides\OrderRefund) {
                return '\Automattic\WooCommerce\Admin\Overrides\OrderRefund';
            }
        } else {
            return $classname;
        }
    }

    return $classname;
}

/**
 * getNoTaxProductItemsTotals
 *
 * @param $items
 *
 * @return float
 * @since 4.5.4
 */
function getNoTaxProductItemsTotals($items)
{
    $totalsNoTaxProduct = 0;

    if (! empty($items)) {
        foreach ($items as $item) {
            if (0 === (int)$item['total_tax']) {
                $totalsNoTaxProduct += floatval($item['total']);
            }
        }
    }

    return floatval($totalsNoTaxProduct);
}

/**
 * Get customer
 *
 * @param $customerID
 *
 * @return bool|null
 */
function setCustomerLocation($customerID)
{
    if (! isWooCommerceActive()) {
        return null;
    }

    // Read-only, used only to detect whether this request is on a relevant page path.
    $requestUri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
    $parse      = '' !== $requestUri ? wp_parse_url($requestUri) : array();
    if (! empty($parse) && isset($parse['path'])) {
        $path = explode('/', $parse['path']);
        $path = array_filter($path);
        if (! in_array('wc-inv', $path, true) &&
            ! in_array('wp-admin', $path, true)
        ) {
            return false;
        }
    }

    try {
        // Init customer by ID
        $initCustomer = new \WC_Customer($customerID);

        add_filter('woocommerce_get_tax_location', function ($location, $taxClass, $customer) use ($initCustomer) {
            if ($initCustomer instanceof \WC_Customer) {
                $location = array(
                    $initCustomer->get_billing_country(),
                    $initCustomer->get_billing_state(),
                    $initCustomer->get_billing_postcode(),
                    $initCustomer->get_billing_city(),
                );
            }

            return $location;
        }, 3, 20);

        return true;
    } catch (\Exception $e) {
        return null;
    }
}

/**
 * Payment Method Code info
 *
 * @param $order
 *
 * @return mixed|string|void
 * @since 4.1.5
 *
 */
function paymentMethodCode($order, $refundCheck = true)
{
    if (! property_exists($order, 'payment_method') &&
        ! property_exists($order, 'refunded') &&
        ! isset($order->refunded['refunded_payment_method'])
    ) {
        return '';
    }

    /**
     * Payment method for refunded:
     */
    if ('shop_order_refund' === $order->order_type &&
        isset($order->refunded['refunded_payment_method'])
    ) {
        if ('' === $order->refunded['refunded_payment_method']) {
            return sprintf('<b style="color:#007cba;">MP01</b> - %s', esc_html__('Cash', WC_EL_INV_TEXTDOMAIN));
        }
        switch ($order->refunded['refunded_payment_method']) {
            default:
            case 'MP01':
                return sprintf('<b style="color:#007cba;">MP01</b> - %s',
                    esc_html__('Cash', WC_EL_INV_TEXTDOMAIN));
            case 'MP02':
                return sprintf('<b style="color:#007cba;">MP02</b> - %s',
                    esc_html__('Bank cheque', WC_EL_INV_TEXTDOMAIN));
            case 'MP03':
                return sprintf('<b style="color:#007cba;">MP03</b> - %s',
                    esc_html__('Circular check', WC_EL_INV_TEXTDOMAIN));
            case 'MP05':
                return sprintf('<b style="color:#007cba;">MP05</b> - %s',
                    esc_html__('Wire transfer', WC_EL_INV_TEXTDOMAIN));
            case 'MP08':
                return sprintf('<b style="color:#007cba;">MP08</b> - %s',
                    esc_html__('Credit card', WC_EL_INV_TEXTDOMAIN));
        }
    }

    $payment_method = null;
    $methodTitle    = null;
    $code           = null;
    if (property_exists($order, 'payment_method')) {
        $payment_method = false !== strpos($order->payment_method, 'stripe') ? 'stripe' : $payment_method;
        $payment_method = false !== strpos($order->payment_method, 'paypal') ? 'paypal' : $payment_method;
    }

    if (property_exists($order, 'payment_method')) {
        if (! $payment_method) {
            $payment_method = $order->payment_method;
        }

        if (property_exists($order, 'payment_method_title')) {
            $methodTitle = $order->payment_method_title;
        }

        if (empty($methodTitle) && $payment_method === 'cod') {
            $methodTitle = esc_html__('Cash', WC_EL_INV_TEXTDOMAIN);
        }

        if ($payment_method) {
            $code = getPaymentMethodInvoiceCode($payment_method);
        }
    }

    if ($payment_method && $methodTitle && $code) {
        return apply_filters('wc_el_inv-default_payment_method_invoice_table',
            sprintf('<b style="color:#007cba;">%s</b> - %s', $code, $methodTitle),
            $code, $payment_method
        );
    }
}

/**
 * getPaymentMethodInvoiceCode
 *
 * @param $payment_method
 *
 * @return string
 */
function getPaymentMethodInvoiceCode($payment_method)
{
    $credit_card_methods = [
        'paypal',
        'ppec_paypal',
        'ppcp',
        'ppcp-gateway',
        'ppcp-card-button-gateway',
        'ppcp-credit-card-gateway',
        'scalapay',
        'wc-scalapay-payin3',
        'wc-scalapay-payin4',
        'woocommerce_payments',
        'stripe',
        'stripe_cc',
        'xpay',
        'soisy',
        'igfs',
        'revolut_cc',
    ];

    $method_code_map = [
        'cod'         => 'MP01',
        'bacs'        => 'MP05',
        '18app'       => 'MP05',
        'docente'     => 'MP05',
        'cheque'      => 'MP02',
        'stripe_sepa' => 'MP19',
    ];

    if (isset($method_code_map[$payment_method])) {
        $code = $method_code_map[$payment_method];
    } elseif (in_array($payment_method, $credit_card_methods)) {
        $code = 'MP08';
    } else {
        // fallback
        $code = 'MP08';
    }

    return apply_filters('wc_el_inv-payment_method-invoice-code', $code, $payment_method);
}

/**
 * invoicePaymentMethodOrderCode
 *
 * @param $order
 *
 * @return mixed|string|void|null
 */
function invoicePaymentMethodOrderCode($order)
{
    $payment_method = null;

    if (is_int($order)) {
        $order = wc_get_order($order);
    }

    if (method_exists($order, 'get_payment_method')) {
        $payment_method = $order->get_payment_method();
        $payment_method = false !== strpos($payment_method, 'stripe') ? 'stripe' : $payment_method;
        $payment_method = false !== strpos($payment_method, 'paypal') ? 'paypal' : $payment_method;
    }

    /**
     * Payment method for order:
     *
     * - Bacs
     * - Cheque
     * - PayPal Express Checkout
     * - Stripe
     * - Stripe SEPA
     * - ..... etc
     */
    if (method_exists($order, 'get_payment_method')) {
        if (! $payment_method) {
            $payment_method = $order->get_payment_method();
        }

        $code = getPaymentMethodInvoiceCode($payment_method);

        return apply_filters('wc_el_inv-invoice_default_payment_method', $code, $payment_method);
    }
}

/**
 * checkOptions
 *
 * @param $type
 *
 * @return bool true field is isset, false field is empty (verification)
 */
function checkOptions($type = null): bool
{
    if (! $type) {
        return false;
    }

    $country = get_option("wc_el_inv-general_store_country", false);

    $required = [
        $country,
        get_option("wc_el_inv-general_store_your_name", false),
        get_option("wc_el_inv-general_store_your_surname", false),
        get_option("wc_el_inv-general_store_company_name", false),
        get_option("wc_el_inv-general_store_vat_number", false),
    ];

    // Tax regime only applies to IT/ES (same condition used in
    // inc/settings/pageSettingsFields.php to hide the field for every other
    // country) - requiring it unconditionally here permanently blocked
    // document generation for every other country, since the field is never
    // shown for them and the option can never be set.
    if (in_array($country, ['IT', 'ES'], true)) {
        $required[] = get_option("wc_el_inv-general_store_tax_regime", false);
    }

    if ('general' === $type &&
        (in_array(false, $required, true) || in_array('', $required, true))
    ) {
        return false;
    }

    if ('numeration' === $type) {
        if (\WcElectronInvoice\Integrations::otherAddonLoaded(\WcElectronInvoice\Integrations::CHANNEL_FIC)) {
            return true;
        }

        if (! boolval(OptionPage::init()->getOptions('number_next_invoice'))) {
            OptionPage::init()->setOption('number_next_invoice', 1);

            return true;
        }
    }

    if ('checkout' === $type &&
        ! boolval(OptionPage::init()->getOptions('invoice_required'))
    ) {
        OptionPage::init()->setOption('invoice_required', 'required');

        return true;
    }

    return true;
}

/**
 * Flag that the next wp-admin page load should prompt the merchant to
 * complete the minimal fiscal data (General tab), after a document
 * generation attempt was blocked by checkOptions('general').
 *
 * @return void
 */
function flagMissingFiscalDataForNextAdminView(): void
{
    update_option('wc_el_inv-missing_fiscal_data_pending', true, false);
}

/**
 * Send an admin email about a blocked generation, at most once every 24
 * hours, so a queue of orders blocked by the same missing fiscal data does
 * not send one email per order.
 *
 * @return void
 */
function notifyAdminMissingFiscalDataByEmail(): void
{
    $lastSent = (int)get_option('wc_el_inv-missing_fiscal_data_email_sent_at', 0);
    if ($lastSent && (time() - $lastSent) < DAY_IN_SECONDS) {
        return;
    }

    update_option('wc_el_inv-missing_fiscal_data_email_sent_at', time(), false);

    $subject = __('Action needed: some documents could not be generated', WC_EL_INV_TEXTDOMAIN);
    $body    = sprintf(
        // translators: %s: URL to the General settings tab.
        __("Some documents could not be generated automatically because your company's fiscal data is incomplete.\n\nComplete the General tab to resume automatic generation:\n%s",
            WC_EL_INV_TEXTDOMAIN),
        admin_url('admin.php?page=wc_el_inv-options-page&tab=general')
    );

    sendEmailToAdminForError($subject, $body);
}

/**
 * Mark an order, cross-provider (WooCommerce/PMPro/Cozmos), as blocked by
 * missing fiscal data — used to surface it later in the order list/edit view.
 *
 * @param int|string $orderId
 * @param string     $provider
 *
 * @return void
 */
function flagOrderMissingFiscalData($orderId, string $provider): void
{
    if (empty($orderId) || empty($provider)) {
        return;
    }

    try {
        $order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($orderId, $provider);
    } catch (\Exception $e) {
        return;
    }

    if (! $order) {
        return;
    }

    $order->update_meta('_pop_missing_fiscal_data', current_time('mysql'));
}

/**
 * Clear the "blocked by missing fiscal data" flag set by
 * flagOrderMissingFiscalData(), cross-provider (WooCommerce/PMPro/Cozmos) —
 * called once a generation attempt for this order gets past the
 * checkOptions('general') gate, so the order list/edit view stops showing a
 * stale "Blocked" notice for an order whose document has since been
 * generated (e.g. after the store's fiscal data was completed, or a bug
 * that wrongly blocked it was fixed).
 *
 * @param int|string $orderId
 * @param string     $provider
 *
 * @return void
 */
function clearOrderMissingFiscalData($orderId, string $provider): void
{
    if (empty($orderId) || empty($provider)) {
        return;
    }

    try {
        $order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($orderId, $provider);
    } catch (\Exception $e) {
        return;
    }

    if (! $order || ! $order->get_meta('_pop_missing_fiscal_data')) {
        return;
    }

    $order->delete_meta('_pop_missing_fiscal_data');
}

/**
 * getN4RefNormative
 *
 * @param $get
 *
 * @return array|bool|mixed|string
 */
function getN4RefNormative($get = 'name')
{
    $default = null; // key 999
    $value   = OptionPage::init()->getOptions('invoice_ref_normative_N4_nature') ?: $default;

    // No selection
    if (! $value || "999" === $value) {
        return null;
    }

    $options = array(
        '19' => esc_html__("Exempt VAT pursuant to art.10 of D.P.R 633/1972", WC_EL_INV_TEXTDOMAIN),
        '24' => esc_html__("Exempt VAT pursuant to art. 10, paragraph 1, no. 18 of D.P.R. 633/1972",
            WC_EL_INV_TEXTDOMAIN),
        '25' => esc_html__("Exempt VAT pursuant to art. 10, paragraph 20 of D.P.R. 633/72", WC_EL_INV_TEXTDOMAIN),
        '27' => esc_html__("Exempt VAT pursuant to art.10 no.27 of D.P.R 633/1972", WC_EL_INV_TEXTDOMAIN),
        '37' => esc_html__("Exempt VAT pursuant to art. 10, paragraph 9 of D.P.R. 633/72", WC_EL_INV_TEXTDOMAIN),
        '45' => esc_html__("Non taxable pursuant to art. 9", WC_EL_INV_TEXTDOMAIN),
    );

    if ('name' === $get) {
        return $options[$value];
    }

    return $value;
}

/**
 * Normative reference of the lines with nature N5 (margin scheme), used in the PDF.
 *
 * A saved text is returned as it is, for any shop. With nothing saved, only the travel agencies regime (RF11, art.
 * 74-ter DPR 633/72, documented with N5: circular of the Italian Revenue Agency 1/E of 7 February 2017) has a default;
 * every other shop gets an empty string (#533).
 *
 * @return string
 */
function getN5RefNormative()
{
    $default = 'RF11' === \WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionTaxRegime()
        ? "Escluso Art.74 ter D.P.R. 633/72"
        : '';

    return OptionPage::init()->getOptions('invoice_ref_normative_N5_nature') ?: $default;
}

/**
 * isXml
 *
 * @param $string
 *
 * @return object
 */
function isXml($string): object
{
    $prev = libxml_use_internal_errors(true);

    if (! is_string($string)) {
        return (object)array(
            'valid'      => false,
            'xml'        => false,
            'xml_string' => false,
            'errors'     => [
                'error'  => sprintf('param string is %s', gettype($string)),
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r -- legitimate operational logging, not leftover debug code
                'string' => print_r($string, true),
            ],
        );
    }

    $docXml = simplexml_load_string($string);
    $errors = libxml_get_errors();
    libxml_clear_errors();
    libxml_use_internal_errors($prev);

    $valid = false !== $docXml && empty($errors);

    return (object)array(
        'valid'      => $valid,
        'xml'        => $docXml,
        'xml_string' => $string,
        'errors'     => $errors,
    );
}

/**
 * getXmlFromOrder
 *
 * @param $order
 * @param string|null $addon Identifies the addon (fattureincloud, aruba, sdi-pec) this
 *                            generation is a prelude to sending through, when called from
 *                            one of those SDK-direct integrations. Carried through to
 *                            popApi() as data.integration.addon for correlation/tracking
 *                            only — it does not charge a send credit by itself; each addon
 *                            charges its own send credit after its own direct send to the
 *                            provider succeeds.
 *
 * @info The request is finalized with an api call
 *
 * @return false|string
 */
function getXmlFromOrder($order, ?string $addon = null)
{
    if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
        ! is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
    ) {
        return false;
    }

    $orderProviderClass = null;
    if (is_subclass_of($order, '\WcElectronInvoice\Providers\Order')) {
        $orderProviderClass = '\WcElectronInvoice\Providers\Order';
    } elseif (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
        $orderProviderClass = '\WcElectronInvoice\Providers\OrderRefund';
    }

    $order = resolveProviderDocument(
        $order->id,
        $order->get_provider(),
        is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund') ? 'shop_order_refund' : 'shop_order',
        method_exists($order, 'get_parent_id') ? $order->get_parent_id() : 0
    );
    if (! $order) {
        return false;
    }

    // I check and update the formatted number
    checkAndUpdateFormattedNumber($order);

    $buildXml = new \WcElectronInvoice\Xml\BuildXml();
    $buildXml->singleOrderXmlData($order, $orderProviderClass);
    if ($addon && ! empty($buildXml->xmlData[0])) {
        $buildXml->xmlData[0]->addon = $addon;
    }
    $createXml = new CreateXml(new \SimpleXMLElement(
            '<?xml version="1.0" encoding="UTF-8"?><xmlns:p:FatturaElettronica/>',
            LIBXML_NOERROR,
            false,
            'p',
            true)
    );

    if ((defined('DOING_AJAX') && DOING_AJAX || defined('DOING_CRON') && DOING_CRON)) {
        $action = \WcElectronInvoice\Functions\requestParam('action', 'text', null);
        $method = \WcElectronInvoice\Functions\requestParam('method', 'text', null);
        if (
            (
                'createAndSendInvoice' === $action
                || 'createAndSendUblInvoice' === $action
                || 'createAndSendKsefInvoice' === $action
                || 'createAndSendZohoInvoice' === $action
            ) &&
            \WcElectronInvoice\Functions\isBackgroundExecutionMode($method, ['cronjob', 'ajax'])
        ) {
            try {
                return $createXml->create($buildXml->xmlData);
            } catch (\WcElectronInvoice\Xml\CreditNoteNotSupportedException $e) {
                // Nothing is sent (#483): same answers as for the lock error below.
                log('POP [getXmlFromOrder] ' . $e->getMessage());
                if (shouldRespondWithImmediateError($method, ['cronjob']) && ! (defined('DOING_CRON') && DOING_CRON)) {
                    wp_send_json_error([
                        'message' => \WcElectronInvoice\Xml\CreditNoteNotSupportedException::userMessage(),
                        'code'    => \WcElectronInvoice\Xml\CreditNoteNotSupportedException::CODE,
                    ], 422);
                }

                return false;
            } catch (\WcElectronInvoice\Xml\ProgressiveLockException $e) {
                // Nothing is sent without the file name code (#454). A send started from the admin gets the reason
                // as a JSON error; the cron logs it and the caller treats the missing XML as a failed send.
                log('POP [getXmlFromOrder] ' . $e->getMessage());
                if (shouldRespondWithImmediateError($method, ['cronjob']) && ! (defined('DOING_CRON') && DOING_CRON)) {
                    wp_send_json_error([
                        'message' => \WcElectronInvoice\Xml\ProgressiveLockException::userMessage(),
                        'code'    => \WcElectronInvoice\Xml\ProgressiveLockException::CODE,
                    ], 503);
                }

                return false;
            } catch (\WcElectronInvoice\Xml\DocumentBlockedException $e) {
                // The document cannot say what it has to (#532): the same answers, with the reason of the block.
                log('POP [getXmlFromOrder] ' . $e->getMessage());
                if (shouldRespondWithImmediateError($method, ['cronjob']) && ! (defined('DOING_CRON') && DOING_CRON)) {
                    wp_send_json_error([
                        'message' => $e->getMessage(),
                        'code'    => $e->reasonCode(),
                    ], 422);
                }

                return false;
            }
        }
    }

    // Create xml. The body is captured, the headers create() sends for it are not: put them back (#489), or the page
    // this runs in (the save of an order in the admin) is served as XML and the browser cannot show it.
    $headersBefore = headers_list();
    ob_start();
    try {
        $createXml->create($buildXml->xmlData);
    } catch (\WcElectronInvoice\Xml\CreditNoteNotSupportedException $e) {
        ob_end_clean();
        log('POP [getXmlFromOrder] ' . $e->getMessage());

        return false;
    } catch (\WcElectronInvoice\Xml\ProgressiveLockException $e) {
        ob_end_clean();
        // The callers (fallback of the order completion and of the e-mail attachment, webhooks) treat a missing
        // XML as a failure: the document is not built without its code (#454).
        log('POP [getXmlFromOrder] ' . $e->getMessage());

        return false;
    } catch (\WcElectronInvoice\Xml\DocumentBlockedException $e) {
        ob_end_clean();
        log('POP [getXmlFromOrder] ' . $e->getMessage());

        return false;
    } finally {
        restoreDocumentHeaders($headersBefore);
    }

    return ob_get_clean();
}

/**
 * What it takes to give a response back the headers that say what it is, after a document was built inside it only to
 * be read: the Content-Type and Content-Disposition of before, or none of them when there was none.
 *
 * @since 7.4.0
 *
 * @param string[] $before The header lines before the document was built, as headers_list() gives them.
 * @param string[] $after  The header lines after it.
 *
 * @return array{remove: string[], send: string[]} The header names to remove and the header lines to send again.
 */
function documentHeadersToRestore(array $before, array $after): array
{
    $result = ['remove' => [], 'send' => []];

    foreach (['Content-Type', 'Content-Disposition'] as $name) {
        $line = static function (array $headers) use ($name): string {
            $found = '';
            foreach ($headers as $header) {
                if (0 === stripos((string)$header, $name . ':')) {
                    $found = (string)$header;
                }
            }

            return $found;
        };

        $old = $line($before);
        if ($old === $line($after)) {
            continue;
        }

        if ('' === $old) {
            $result['remove'][] = $name;
        } else {
            $result['send'][] = $old;
        }
    }

    return $result;
}

/**
 * Apply documentHeadersToRestore() to the current response.
 *
 * @since 7.4.0
 *
 * @param string[] $before The header lines before the document was built.
 *
 * @return void
 */
function restoreDocumentHeaders(array $before): void
{
    if (headers_sent()) {
        return;
    }

    $restore = documentHeadersToRestore($before, headers_list());
    foreach ($restore['remove'] as $name) {
        header_remove($name);
    }
    foreach ($restore['send'] as $header) {
        header($header);
    }
}

/**
 * Return the requested document type for endpoint-style requests.
 *
 * @param string $default
 *
 * @return string
 */
function getRequestedProviderDocumentType(string $default = 'shop_order'): string
{
    // Asked through the verified document request (see Xml\ExportRequest).
    $documentType = \WcElectronInvoice\Xml\ExportRequest::get('document_type');
    $documentType = is_string($documentType) ? sanitize_key($documentType) : '';

    if ('shop_order_refund' === $documentType) {
        return 'shop_order_refund';
    }

    return $default;
}

/**
 * Resolve a provider document by id/provider/type.
 *
 * This is required for PMPro refunds because order and refund share the same
 * source order id but must still be addressable as distinct document entities.
 *
 * @param int|string $objectId
 * @param string     $provider
 * @param string     $documentType
 * @param int|string $parentId
 *
 * @return \WcElectronInvoice\Providers\OrderAbstract|null
 */
function resolveProviderDocument($objectId, $provider, string $documentType = 'shop_order', $parentId = 0)
{
    $provider = sanitize_key((string)$provider);
    $objectId = (int)$objectId;
    $parentId = (int)$parentId;
    if ($objectId < 1 || '' === $provider) {
        return null;
    }

    $order = OrderQuery::instance()->getProviderOrder($objectId, $provider);
    if (! $order) {
        return null;
    }

    if ('shop_order_refund' !== $documentType) {
        return $order;
    }

    if (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
        return $order;
    }

    if (! method_exists($order, 'get_refunds')) {
        return null;
    }

    $refunds = $order->get_refunds();
    if (! is_array($refunds) || empty($refunds)) {
        return null;
    }

    foreach ($refunds as $refund) {
        if (! is_subclass_of($refund, '\WcElectronInvoice\Providers\OrderRefund')) {
            continue;
        }

        if ($parentId > 0 && method_exists($refund, 'get_parent_id') && (int)$refund->get_parent_id() !== $parentId) {
            continue;
        }

        return $refund;
    }

    return null;
}

/**
 * User ids that own a document for the purposes of currentUserCanAccessOrderPdf().
 *
 * A refund (credit note) carries no customer of its own in WooCommerce
 * (`get_user_id()` is 0), so its owner is the customer of the parent order (#210).
 * The refund's own user id is kept as well, for providers whose refunds do carry it.
 * Ids below 1 (guest orders) are never returned, so they can not match a logged-in user.
 *
 * @param mixed  $order    Provider order/refund object.
 * @param string $provider
 *
 * @return int[]
 */
function resolveOrderPdfOwnerIds($order, string $provider): array
{
    if (! is_object($order) || ! method_exists($order, 'get_user_id')) {
        return [];
    }

    $ownerIds = [(int)$order->get_user_id()];

    if (is_subclass_of($order, '\\WcElectronInvoice\\Providers\\OrderRefund') && method_exists($order, 'get_parent_id')) {
        $parentId = (int)$order->get_parent_id();
        if ($parentId > 0) {
            try {
                $parent = OrderQuery::instance()->getProviderOrder($parentId, $provider);
            } catch (\Throwable $e) {
                $parent = null;
            }

            if (is_object($parent) && method_exists($parent, 'get_user_id')) {
                $ownerIds[] = (int)$parent->get_user_id();
            }
        }
    }

    return array_values(array_filter($ownerIds, static function ($id) {
        return $id > 0;
    }));
}

/**
 * The nonce action of the link to the PDF of one document. It binds the order id AND the provider: the ids of
 * WooCommerce, Paid Memberships Pro and Paid Member Subscriptions orders live in different tables and can be the
 * same number, so a nonce minted for one provider's order must never be accepted for another provider's order.
 * The nonce is created and verified with this one function.
 *
 * @param int|string $orderID
 * @param string     $provider Provider name as registered in OrderQuery (e.g. 'woocommerce').
 *
 * @return string
 */
function orderPdfNonceAction($orderID, string $provider): string
{
    return 'wc_el_inv_pop_invoice_' . sanitize_key($provider) . '_' . absint($orderID);
}

/**
 * Create the nonce of the link to the PDF of the given document of the given provider.
 *
 * @param int|string $orderID
 * @param string     $provider
 *
 * @return string
 */
function createOrderPdfNonce($orderID, string $provider): string
{
    return (string)wp_create_nonce(orderPdfNonceAction($orderID, $provider));
}

/**
 * Whether the nonce was minted for this order id of this provider.
 *
 * @param string|null $nonce
 * @param int|string  $orderID
 * @param string      $provider
 *
 * @return bool
 */
function verifyOrderPdfNonce(?string $nonce, $orderID, string $provider): bool
{
    if (null === $nonce || '' === $nonce || '' === $provider || absint($orderID) < 1) {
        return false;
    }

    return false !== wp_verify_nonce($nonce, orderPdfNonceAction($orderID, $provider));
}

/**
 * The provider of a request for a PDF, when it names one that is registered: explicit, never guessed. Anything else
 * ('' for a missing or unknown one) is refused by the route before any order is loaded.
 *
 * @param mixed $provider Raw value of the request.
 *
 * @return string
 */
function validOrderPdfProvider($provider): string
{
    if (! is_scalar($provider)) {
        return '';
    }

    $provider = sanitize_key((string)$provider);

    return '' !== $provider && is_object(OrderQuery::instance()->get_provider($provider)) ? $provider : '';
}

/**
 * Whether the current request may view the given order's invoice/receipt
 * PDF: plugin admins, the order's own customer (if logged in), or a request
 * carrying the nonce minted specifically for this order id of this provider
 * (the "view invoice" link the customer receives, which may be clicked while
 * logged out).
 *
 * The provider must be named and registered, for everyone: the order that is
 * checked here is the one the route loads afterwards, resolved from the same
 * provider and the same id, never inferred.
 *
 * @param int|string  $orderID
 * @param string      $provider
 * @param string|null $nonce
 *
 * @return bool
 */
function currentUserCanAccessOrderPdf($orderID, string $provider, ?string $nonce = null): bool
{
    $provider = validOrderPdfProvider($provider);
    $orderID  = (int)$orderID;

    if ('' === $provider || $orderID < 1) {
        return false;
    }

    if (current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
        return true;
    }

    try {
        $order = OrderQuery::instance()->getProviderOrder($orderID, $provider);
    } catch (\Throwable $e) {
        $order = null;
    }

    if (is_user_logged_in() && in_array(get_current_user_id(), resolveOrderPdfOwnerIds($order, $provider), true)) {
        return true;
    }

    return verifyOrderPdfNonce($nonce, $orderID, $provider);
}

/**
 * removeProductTotalZeroOption
 *
 * @return bool
 */
function removeProductTotalZeroOption()
{
    $bool                   = false;
    $removeProductTotalZero = OptionPage::init()->getOptions('remove_product_from_invoice_is_total_zero');
    if ('on' === $removeProductTotalZero) {
        $bool = true;
    }

    return $bool;
}

/**
 * multiCurrencyConversion
 *
 * @param $amount
 * @param $from
 * @param $to
 *
 * @return float|string
 */
function multiCurrencyConversion($amount, $from, $to)
{
    if (is_string($amount)) {
        $amount = (float)$amount;
    }

    if ($from === $to) {
        return (float)$amount;
    }

    if (! function_exists('WC_Payments_Multi_Currency')) {
        /**
         * Fallback conversion when WooCommerce Payments Multi-Currency is not
         * active. An external plugin can hook this filter to supply a
         * converted amount from its own exchange-rate source; without a
         * listener, the amount is returned unconverted (previous behavior).
         *
         * @param float  $amount Raw amount, unconverted.
         * @param string $from   Source currency code.
         * @param string $to     Target currency code.
         */
        return (float)apply_filters('wc_el_inv-multi_currency_conversion_fallback', $amount, $from, $to);
    }

    if ('EUR' === $from) {
        // return current amount.
        return (float)$amount;
    }

    try {
        // return currency conversion amount.
        return WC_Payments_Multi_Currency()->get_raw_conversion($amount, $to, $from);
    } catch (\WCPay\MultiCurrency\Exceptions\InvalidCurrencyException $ic) {
        log('\WCPay\MultiCurrency\Exceptions\InvalidCurrencyException: ' . $ic->getMessage());

        return (float)apply_filters('wc_el_inv-multi_currency_conversion_fallback', $amount, $from, $to);
    } catch (\WCPay\MultiCurrency\Exceptions\InvalidCurrencyRateException $ir) {
        log('\WCPay\MultiCurrency\Exceptions\InvalidCurrencyRateException: ' . $ir->getMessage());

        return (float)apply_filters('wc_el_inv-multi_currency_conversion_fallback', $amount, $from, $to);
    }
}

/**
 * Mask the value of every secret in a text that is about to be logged or e-mailed.
 *
 * Understands the shapes a dump takes: print_r (`[license_key] => abc`), JSON (`"license_key":"abc"`), PHP array
 * literals (`'license_key' => 'abc'`) and HTTP header lines (`X-API-Key: abc`). A key is a secret when its name is
 * `key` or contains license_key, api_key, token, password, secret, authorization or cookie.
 *
 * @param mixed $text
 *
 * @return string
 */
function redactSecrets($text)
{
    $text   = (string)$text;
    $name   = '(?:key|[\w-]*(?:license[_-]?key|api[_-]?key|token|passw(?:or)?d|secret|authorization|cookie)[\w-]*)';
    $mask   = '[redacted]';
    $scalar = '-?\d[\w.+-]*|true|false|null';

    $patterns = [
        // print_r: [name] => value (the line ends the value; nested "Array"/"Object" lines have no value to hide).
        '/(\[' . $name . '\]\s*=>[ \t]*+)(?!Array\b|[\w\\\\]+ Object\b)[^\r\n]*/i' => '$1' . $mask,
        // JSON: "name":"value" or "name":123
        '/("' . $name . '"\s*:\s*)("(?:[^"\\\\]|\\\\.)*"|' . $scalar . ')/i'      => '$1"' . $mask . '"',
        // PHP literal: 'name' => 'value'
        '/(\'' . $name . '\'[ \t]*=>[ \t]*)(\'(?:[^\'\\\\]|\\\\.)*\'|' . $scalar . ')/i' => '$1\'' . $mask . '\'',
        // Header line: Authorization: Bearer abc / X-API-Key: abc / Cookie: a=b
        '/\b((?:authorization|x-api-key|cookie)\s*:[ \t]*)[^\r\n]*/i'            => '$1' . $mask,
    ];

    foreach ($patterns as $pattern => $replacement) {
        $redacted = preg_replace($pattern, $replacement, $text);
        if (null !== $redacted) {
            $text = $redacted;
        }
    }

    return $text;
}

/**
 * Shorten a text to a number of characters, marking the cut.
 *
 * @param mixed $text
 * @param int   $limit
 *
 * @return string
 */
function truncateForLog($text, $limit = 2000)
{
    $text = (string)$text;

    if (strlen($text) <= $limit) {
        return $text;
    }

    return substr($text, 0, $limit) . '... [truncated, ' . strlen($text) . ' bytes]';
}

/**
 * Log
 *
 * Writes only with WP_DEBUG on, and never a secret: the text goes through redactSecrets() first.
 *
 * @param $message
 */
function log($message)
{
    if (defined('WP_DEBUG') && WP_DEBUG) {
        $message = WC_EL_INV_NAME . "\n" . redactSecrets($message) . "\n# ------------------------------------------- #\n";
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
        error_log($message);
    }
}

/**
 * getDiagnosticLogStatusOptionKey
 *
 * @param string $logKey
 *
 * @return string
 */
function getDiagnosticLogStatusOptionKey($logKey)
{
    return 'wc_el_inv_log_status_' . sanitize_key((string)$logKey);
}

/**
 * normalizeDiagnosticLogConfig
 *
 * @param array $args
 *
 * @return array
 */
function normalizeDiagnosticLogConfig(array $args)
{
    // Diagnostic logs live in the uploads directory, next to the generated documents.
    $contentDir = documentStorageBaseDir();
    $logKey     = sanitize_key($args['key'] ?? $args['log_dir_slug'] ?? '');
    $dirSlug    = sanitize_key($args['log_dir_slug'] ?? $logKey);
    $fileName   = sanitize_file_name($args['log_file_name'] ?? 'debug.log');
    $capability = (string)($args['capability'] ?? 'manage_options');
    $pluginName = (string)($args['plugin_name'] ?? (defined('WC_EL_INV_NAME') ? WC_EL_INV_NAME : 'POP'));

    return array(
        'key'          => $logKey,
        'enabled'      => ! empty($args['enabled']),
        'plugin_name'  => $pluginName,
        'capability'   => $capability,
        'log_dir_slug' => $dirSlug,
        'log_file_name'=> $fileName,
        'dir_path'     => trailingslashit($contentDir) . $dirSlug . '/',
        'file_path'    => trailingslashit($contentDir) . $dirSlug . '/' . $fileName,
    );
}

/**
 * setDiagnosticLogStatus
 *
 * @param array  $config
 * @param string $message
 *
 * @return void
 */
function setDiagnosticLogStatus(array $config, $message)
{
    update_option(getDiagnosticLogStatusOptionKey($config['key']), array(
        'message'    => (string)$message,
        'updated_at' => time(),
    ));
}

/**
 * clearDiagnosticLogStatus
 *
 * @param array $config
 *
 * @return void
 */
function clearDiagnosticLogStatus(array $config)
{
    update_option(getDiagnosticLogStatusOptionKey($config['key']), array());
}

/**
 * getDiagnosticLogStatus
 *
 * @param array $config
 *
 * @return array
 */
function getDiagnosticLogStatus(array $config)
{
    $status = get_option(getDiagnosticLogStatusOptionKey($config['key']), array());

    return is_array($status) ? $status : array();
}

/**
 * prepareDiagnosticLog
 *
 * @param array $args
 * @param bool  $createMissing
 *
 * @return array
 */
function prepareDiagnosticLog(array $args, $createMissing = true)
{
    $config = normalizeDiagnosticLogConfig($args);
    $status = array(
        'key'           => $config['key'],
        'enabled'       => $config['enabled'],
        'dir_path'      => $config['dir_path'],
        'file_path'     => $config['file_path'],
        'dir_exists'    => is_dir($config['dir_path']),
        'file_exists'   => file_exists($config['file_path']),
        'dir_writable'  => false,
        'file_writable' => false,
        'ready'         => false,
        'error'         => '',
    );

    $storedStatus = getDiagnosticLogStatus($config);
    if (! empty($storedStatus['message'])) {
        $status['error'] = (string)$storedStatus['message'];
    }

    if (! $config['enabled']) {
        return $status;
    }

    if (! $status['dir_exists'] && $createMissing) {
        $created = wp_mkdir_p($config['dir_path']) || fsMkdir($config['dir_path']);

        if (! $created) {
            $status['error'] = "Unable to create log directory: {$config['dir_path']}";
            setDiagnosticLogStatus($config, $status['error']);

            return $status;
        }

        $status['dir_exists'] = true;
    }

    $status['dir_writable'] = $status['dir_exists'] && fsIsWritable($config['dir_path']);
    if (! $status['dir_writable']) {
        $status['error'] = "Log directory is not writable: {$config['dir_path']}";
        setDiagnosticLogStatus($config, $status['error']);

        return $status;
    }

    if (! $status['file_exists'] && $createMissing) {
        if (fsPutContents($config['file_path'], '')) {
            $status['file_exists'] = true;
        }
    }

    $status['file_exists']   = file_exists($config['file_path']);
    $status['file_writable'] = $status['file_exists'] ? fsIsWritable($config['file_path']) : $status['dir_writable'];

    if (! $status['file_exists']) {
        $status['error'] = "Unable to create log file: {$config['file_path']}";
        setDiagnosticLogStatus($config, $status['error']);

        return $status;
    }

    if (! $status['file_writable']) {
        $status['error'] = "Log file is not writable: {$config['file_path']}";
        setDiagnosticLogStatus($config, $status['error']);

        return $status;
    }

    $status['ready'] = true;
    $status['error'] = '';
    clearDiagnosticLogStatus($config);

    return $status;
}

/**
 * writeDiagnosticLog
 *
 * @param string $message
 * @param array  $args
 *
 * @return bool
 */
function writeDiagnosticLog($message, array $args)
{
    $config = normalizeDiagnosticLogConfig($args);

    if (! $config['enabled']) {
        return false;
    }

    $status = prepareDiagnosticLog($config, true);
    if (! $status['ready']) {
        if (! empty($status['error'])) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
            error_log($status['error']);
        }

        return false;
    }

    $fullMessage = $config['plugin_name'] . "\n" . trim(redactSecrets($message)) . "\n# ------------------------------------------- #\n";
    $logEntry    = '[' . date_i18n('d/m/Y H:i') . '] - ' . $fullMessage . PHP_EOL;
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
    $written     = error_log($logEntry, 3, $status['file_path']);

    if (! $written) {
        $errorMessage = "Unable to write log file: {$status['file_path']}";
        setDiagnosticLogStatus($config, $errorMessage);
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- legitimate operational logging, not leftover debug code
        error_log($errorMessage);

        return false;
    }

    clearDiagnosticLogStatus($config);

    return true;
}

/**
 * getDiagnosticLogRegistry
 *
 * @return array
 */
function getDiagnosticLogRegistry()
{
    $logs       = apply_filters('wc_el_inv-diagnostic_logs', array());
    $normalized = array();

    foreach ($logs as $key => $config) {
        if (! is_array($config)) {
            continue;
        }

        if (empty($config['key']) && is_string($key)) {
            $config['key'] = $key;
        }

        $config = normalizeDiagnosticLogConfig($config);
        if (empty($config['key'])) {
            continue;
        }

        $normalized[$config['key']] = $config;
    }

    return $normalized;
}

/**
 * getDiagnosticLogViewerUrl
 *
 * @param string $logKey
 *
 * @return string
 */
function getDiagnosticLogViewerUrl($logKey)
{
    $logKey = sanitize_key((string)$logKey);
    // Two nonces: the viewer's own (checked before the request is read at all) and one signed for this log.
    $url = admin_url('admin-post.php?action=wc_el_inv_view_log&log_key=' . rawurlencode($logKey) . '&log_sig=' . wp_create_nonce('wc_el_inv_view_log_' . $logKey));

    return wp_nonce_url($url, 'wc_el_inv_view_log');
}

/**
 * viewDiagnosticLog
 *
 * @return void
 */
function viewDiagnosticLog()
{
    // The link carries the nonce of the viewer and, for the log it opens, a second one signed with the log key (see
    // getDiagnosticLogViewerUrl()). The first is verified before anything else of the request is read; the second,
    // once the log is known, together with the capability that log asks for, and before anything is read from the log.
    if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'wc_el_inv_view_log')) {
        wp_die('Invalid log request', 'Access denied', array('response' => 403));
    }

    $logKey   = isset($_GET['log_key']) ? sanitize_key(wp_unslash($_GET['log_key'])) : '';
    $registry = getDiagnosticLogRegistry();

    if (! $logKey || empty($registry[$logKey])) {
        wp_die('Log not found', 'Log not found', array('response' => 404));
    }

    if (! isset($_GET['log_sig']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['log_sig'])), 'wc_el_inv_view_log_' . $logKey)) {
        wp_die('Invalid log request', 'Access denied', array('response' => 403));
    }

    if (! current_user_can($registry[$logKey]['capability'])) {
        wp_die('You do not have access to this log', 'Access denied', array('response' => 403));
    }

    $status = prepareDiagnosticLog($registry[$logKey], true);
    if (! $status['ready'] || ! is_readable($status['file_path'])) {
        $message = ! empty($status['error']) ? $status['error'] : 'Unable to read log file';
        wp_die(esc_html($message), 'Log unavailable', array('response' => 500));
    }

    // Diagnostic logs live in the uploads directory, next to the generated documents.
    $contentDir = documentStorageBaseDir();
    $rootPath   = realpath($contentDir);
    $filePath   = realpath($status['file_path']);

    if (! $rootPath || ! $filePath || strpos($filePath, $rootPath) !== 0) {
        wp_die('You do not have access to this log', 'Access denied', array('response' => 403));
    }

    nocache_headers();
    streamFileForDownload($filePath, basename($filePath), 'text/plain; charset=' . get_option('blog_charset'), 'inline');
    exit;
}

/**
 * Wrapper for mb_strtoupper which see's if supported first.
 *
 * @param string $string String to format.
 *
 * @return string
 * @since  5.5.4
 */
function strtoupper($string)
{
    $string = $string ?? '';

    return function_exists('mb_strtoupper') ? mb_strtoupper($string) : strtoupper($string);
}

/**
 * getSessionCookieArgs
 *
 * Arguments for a request the site makes to itself. Only these cookies of the visitor are handed on, unslashed and
 * sanitized, every other one is dropped:
 * - the WordPress login cookie and the WooCommerce session cookie (names that contain wordpress_logged_in or
 *   wp_woocommerce_session), in every call;
 * - the WordPress authentication cookie (AUTH_COOKIE, SECURE_AUTH_COOKIE, exact names), outside the customer PDF
 *   call ($location "front" with a PDF): the requests of the administrator go to wp-admin/admin.php, where WordPress
 *   recognizes the user from that cookie and not from the login one.
 *
 * Shape, as it always was: the customer PDF call answers an empty array when no cookie is handed on; any other call
 * answers the arguments (timeout, cookies, Accept header) whenever the visitor has at least one cookie.
 *
 * Every cookie is bound to the host of the requested address (host-only), so a redirect to another host gets none of
 * them: without a domain WordPress would send a cookie to any host. When no host can be read, no cookie is handed on.
 *
 * @param string $accept
 * @param string $location
 * @param string $url      The address the request is for; the site address when empty.
 *
 * @return array
 */
function getSessionCookieArgs(string $accept = 'application/pdf', string $location = 'admin', string $url = ''): array
{
    $host      = loopbackCookieHost('' !== $url ? $url : (string)site_url('/'));
    $front     = ('front' === $location && 'application/pdf' === $accept);
    $authNames = array();
    if (! $front) {
        foreach (array('AUTH_COOKIE', 'SECURE_AUTH_COOKIE') as $constant) {
            if (defined($constant) && is_string(constant($constant)) && '' !== constant($constant)) {
                $authNames[] = constant($constant);
            }
        }
    }

    $cookies    = array();
    $args       = array();
    $hasCookies = false;

    foreach ($_COOKIE as $name => $value) {
        $hasCookies = true;
        $name       = sanitize_text_field(wp_unslash((string)$name));
        $isSession  = stripos($name, 'wordpress_logged_in') !== false || stripos($name, 'wp_woocommerce_session') !== false;
        if (! $isSession && ! in_array($name, $authNames, true)) {
            continue;
        }

        if (! is_string($value) || '' === $host) {
            continue;
        }

        $cookies[] = new \WP_Http_Cookie([
            'name'      => $name,
            'value'     => sanitize_text_field(wp_unslash($value)),
            'domain'    => $host,
            'host_only' => true,
        ]);
    }

    if (! empty($cookies) || (! $front && $hasCookies)) {
        $args = [
            'timeout' => 15,
            'cookies' => $cookies,
            'headers' => [
                'Accept' => $accept,
            ],
        ];
    }

    return $args;
}


/**
 * The host of an address written the way the HTTP library of WordPress compares it with the domain of a cookie: lower
 * case, without the port, an international name in its "xn--" form.
 *
 * @param string $url
 *
 * @return string Empty when the address has no host.
 */
function loopbackCookieHost(string $url): string
{
    // WordPress 6.2 renamed the classes of the library; the plugin still runs on 6.0.
    $iriClass  = class_exists('\WpOrg\Requests\Iri') ? '\WpOrg\Requests\Iri' : '\Requests_IRI';
    $idnaClass = class_exists('\WpOrg\Requests\IdnaEncoder') ? '\WpOrg\Requests\IdnaEncoder' : '\Requests_IDNAEncoder';

    if (class_exists($iriClass) && class_exists($idnaClass)) {
        $iri = new $iriClass($url);

        return (string)$idnaClass::encode((string)$iri->ihost);
    }

    return strtolower((string)wp_parse_url($url, PHP_URL_HOST));
}

/**
 * Resolve the current POP platform identifier used by notifications conditions.
 *
 * @return string
 */
function getCurrentPlatform(): string
{
    $platform = apply_filters('wc_el_inv-current_platform', 'wordpress');
    if (! is_string($platform) || '' === trim($platform)) {
        return 'wordpress';
    }

    return sanitize_key($platform);
}

/**
 * evaluateCondition
 *
 * @param $condition
 *
 * @return bool|int
 */
function evaluateCondition($condition)
{
    if (empty($condition) || ! is_array($condition)) {
        return false;
    }

    $key      = $condition[0] ?? null;
    $operator = $condition[2] ?? null;
    $value    = $condition[3] ?? null;

    if (! $key || ! $operator || $value === null) {
        return false;
    }

    $value = 'empty' === $value || 'null' === $value || 'undefined' === $value ? '' : $value;

    switch ($key) {
        case 'platform_is':
            $platform = getCurrentPlatform();

            return compareValues($platform, $operator, sanitize_key((string)$value));
        case 'check_plugin_version':
        case 'plugins_active':
            $plugin_file = $condition[1];
            $is_active   = is_plugin_active($plugin_file);
            if ($is_active) {
                $current_version = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin_file)['Version'] ?? null;
                if ($current_version) {
                    return compareValues($current_version, $operator, $value);
                }
            }

            return false;
        case 'pop_license':
            $license_value = OptionPage::init()->getOptions('license_key');

            return compareValues($license_value, $operator, $value);

        default:
            return false;
    }
}

/**
 * compareValues
 *
 * @param $a
 * @param $operator
 * @param $b
 *
 * @return bool|int
 */
function compareValues($a, $operator, $b)
{
    switch ($operator) {
        case '=':
        case '==':
            return $a == $b;
        case '===':
            return $a === $b;
        case '!=':
            return $a != $b;
        case '!==':
            return $a !== $b;
        case '<':
            return version_compare($a, $b, '<');
        case '<=':
            return version_compare($a, $b, '<=');
        case '>':
            return version_compare($a, $b, '>');
        case '>=':
            return version_compare($a, $b, '>=');
        default:
            return false;
    }
}

/**
 * containsNumber
 *
 * @param $string
 * @param $number
 *
 * @return bool
 */
function containsNumber($string, $number)
{
    $number = (string)$number;

    $pattern = '/(^|[^0-9])0*' . preg_quote($number, '/') . '([^0-9]|$)/';

    return preg_match($pattern, $string) === 1;
}

/**
 * returnLocalFile
 *
 * @param $data
 * @param $returnFile
 *
 * @return false|string|void
 */
function returnLocalFile($data, $returnFile)
{
    if (! apply_filters('wc_el_inv-use_local_cache', true)) {
        return;
    }

    $objID     = isset($data['id']) ? intval($data['id']) : 0;
    $view      = isset($data['view']) && $data['view'];
    $save      = isset($data['save']) && $data['save'];
    $save_bulk = isset($data['save_bulk']) && $data['save_bulk'];

    $holder = resolveLocalFileHolder($data);
    if (! $holder) {
        return;
    }
    $order = $holder['order'];
    $type  = $holder['type'];

    $xml_invoice_file              = $order->get_meta('pop_invoice_file_xml') ?: null;
    $xml_credit_note_file          = $order->get_meta('pop_credit_note_file_xml') ?: null;
    $xml_invoice_file_stylized     = $order->get_meta('pop_invoice_file_xml_stylized') ?: null;
    $xml_credit_note_file_stylized = $order->get_meta('pop_credit_note_file_xml_stylized') ?: null;
    $pdf_invoice_file              = $order->get_meta('pop_invoice_file_pdf') ?: null;
    $pdf_credit_note_file          = $order->get_meta('pop_credit_note_file_pdf') ?: null;

    // The document bundle formats are served from their own catalog.
    if (packageShips('germany-bundle') && \WcElectronInvoice\GermanyBundle::isFormat($returnFile)) {
        \WcElectronInvoice\GermanyBundle::serveLocalFile((string)$returnFile, $order, $type, $objID);

        return;
    }

    // If the XML or PDF file already exists, use its content or URL
    if ('xml' === $returnFile &&
        ($xml_invoice_file && file_exists(documentAbsolutePath($xml_invoice_file)) ||
         $xml_credit_note_file && file_exists(documentAbsolutePath($xml_credit_note_file)) ||
         $xml_invoice_file_stylized && file_exists(documentAbsolutePath($xml_invoice_file_stylized)) ||
         $xml_credit_note_file_stylized && file_exists(documentAbsolutePath($xml_credit_note_file_stylized))
        )
    ) {
        $xml_path = resolveLocalXmlCachePath(
            $type,
            $view,
            $xml_invoice_file,
            $xml_credit_note_file,
            $xml_invoice_file_stylized,
            $xml_credit_note_file_stylized
        );

        if ($xml_path) {
            $full_path = documentAbsolutePath($xml_path);

            if (! file_exists($full_path)) {
                // I use return otherwise if I want to generate invoices via wp cli and it doesn't find the file it blocks the process
                return;
            }

            if (! isInsideDocumentStorage($full_path)) {
                // Se il percorso non è all'interno della cartella di WordPress, blocca l'accesso
                sendDocumentPageHeaders();
                wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
            }

            $extension = pathinfo($full_path, PATHINFO_EXTENSION);
            $extension = strtolower($extension);
            if ($extension === 'xml') {
                $mimeType = getMimeType($full_path);
                if ($mimeType !== 'application/xml' && $mimeType !== 'text/xml') {
                    sendDocumentPageHeaders();
                    wp_die('File type mismatch', 'Access denied', ['response' => 403]);
                }
            } else {
                sendDocumentPageHeaders();
                wp_die('File type not allowed', 'Access denied', ['response' => 403]);
            }

            if (! isInternalRequest()) {
                sendDocumentPageHeaders();
                wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
            }

            // single Download file
            if (true === $save && false === $save_bulk) {
                if (file_exists($full_path)) {
                    streamFileForDownload($full_path, basename($full_path), 'application/octet-stream');
                    exit;
                }
            } elseif (false === $save_bulk) {
                // Single file redirect for view
                if (file_exists($full_path)) {
                    if (defined('DOING_CRON') && DOING_CRON || defined('DOING_AJAX') && DOING_AJAX) {
                        return fsGetContents($full_path);
                    } else {
                        $mime = getMimeType($full_path);
                        streamFileForDownload($full_path, basename($full_path), $mime, 'inline');
                        exit;
                    }
                }
            } else {
                // Return local file string
                return fsGetContents(documentAbsolutePath($xml_path));
            }
        }
    } elseif ('pdf' === $returnFile &&
              ($pdf_invoice_file && file_exists(documentAbsolutePath($pdf_invoice_file)) ||
               $pdf_credit_note_file && file_exists(documentAbsolutePath($pdf_credit_note_file)))
    ) {
        $pdf_path = 'shop_order_refund' === $type ? $pdf_credit_note_file : $pdf_invoice_file;
        if ($pdf_path) {
            serveLocalPdfDocument($pdf_path, 'inline');
        }
    }
}

/**
 * The record that holds the saved files of a document request, and the type of the document.
 *
 * An invoice keeps its files on its order. A WooCommerce credit note keeps them on its own refund, the notes of the
 * previous schema only when the order has a single one (#227); the credit note of a membership plugin keeps them on its
 * order.
 *
 * @param array $data The document request: id, order_provider, document_type, parent_id.
 *
 * @return array{order: object, type: string}|null
 */
function resolveLocalFileHolder(array $data): ?array
{
    $objID    = isset($data['id']) ? intval($data['id']) : 0;
    $provider = isset($data['order_provider']) ? sanitize_text_field($data['order_provider']) : '';
    $type     = isset($data['document_type']) ? sanitize_key((string)$data['document_type']) : getRequestedProviderDocumentType();
    $parentId = isset($data['parent_id']) ? intval($data['parent_id']) : 0;

    $order = resolveProviderDocument($objID, $provider, $type, $parentId);
    if (! $order) {
        return null;
    }

    if (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
        $type = 'shop_order_refund';
        if (creditNoteHasOwnRecord($order)) {
            $order = resolveCreditNoteFilesHolder($order, $provider);
        } else {
            $order = resolveProviderDocument($order->get_parent_id(), $provider, 'shop_order', $order->get_parent_id());
        }
    } else {
        $type = 'shop_order';
    }

    return is_object($order) ? ['order' => $order, 'type' => $type] : null;
}

/**
 * The saved XML file of a document, when it can be used instead of building the document again (#467).
 *
 * The same file the download serves (returnLocalFile()), with the same checks, but nothing is sent to the browser:
 * the caller uses it. Empty when the local cache is off (filter wc_el_inv-use_local_cache), when the document has no
 * saved file or the file is missing (it was never built, an Undo or the clean of a document not sent removed it, #387),
 * or when the file is not a document of the storage.
 *
 * @param array $data The document request: id, order_provider, document_type, parent_id, view.
 *
 * @return string Absolute path of the file, or ''.
 */
function savedDocumentXmlPath(array $data): string
{
    if (! apply_filters('wc_el_inv-use_local_cache', true)) {
        return '';
    }

    $holder = resolveLocalFileHolder($data);
    if (! $holder) {
        return '';
    }

    $order = $holder['order'];
    $path  = resolveLocalXmlCachePath(
        $holder['type'],
        isset($data['view']) && $data['view'],
        $order->get_meta('pop_invoice_file_xml') ?: null,
        $order->get_meta('pop_credit_note_file_xml') ?: null,
        $order->get_meta('pop_invoice_file_xml_stylized') ?: null,
        $order->get_meta('pop_credit_note_file_xml_stylized') ?: null
    );
    if (! $path) {
        return '';
    }

    $fullPath = documentAbsolutePath($path);
    if (! file_exists($fullPath) || ! isInsideDocumentStorage($fullPath) || ! isInternalRequest()) {
        return '';
    }

    $extension = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
    $mimeType  = getMimeType($fullPath);
    if ('xml' !== $extension || ('application/xml' !== $mimeType && 'text/xml' !== $mimeType)) {
        return '';
    }

    return $fullPath;
}

/**
 * Stream a cached PDF document after the checks every local file goes through: it must exist, sit inside the
 * document storage, be a real PDF and be asked for by an internal request. Exits after streaming.
 *
 * @param string $pdf_path    Stored path of the document.
 * @param string $disposition 'inline' to show it, 'attachment' to download it.
 *
 * @return void
 */
function serveLocalPdfDocument($pdf_path, string $disposition)
{
    $full_path = documentAbsolutePath($pdf_path);

    if (! file_exists($full_path)) {
        // I use return otherwise if I want to generate invoices via wp cli and it doesn't find the file it blocks the process
        return;
    }

    if (! isInsideDocumentStorage($full_path)) {
        // Se il percorso non è all'interno della cartella di WordPress, blocca l'accesso
        sendDocumentPageHeaders();
        wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
    }

    $extension = pathinfo($full_path, PATHINFO_EXTENSION);
    $extension = strtolower($extension);
    if ($extension === 'pdf') {
        $mimeType = getMimeType($full_path);

        if ($mimeType !== 'application/pdf') {
            sendDocumentPageHeaders();
            wp_die('File type mismatch', 'Access denied', ['response' => 403]);
        }
    } else {
        sendDocumentPageHeaders();
        wp_die('File type not allowed', 'Access denied', ['response' => 403]);
    }

    if (! isInternalRequest()) {
        sendDocumentPageHeaders();
        wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
    }

    if (file_exists($full_path)) {
        $mime = getMimeType($full_path); // probabilmente application/pdf
        streamFileForDownload($full_path, basename($full_path), $mime, $disposition);
        exit;
    }
}

/**
 * Resolve the local cached XML path to serve.
 *
 * For view-mode, stylized XML is preferred when present; otherwise the plain XML
 * file is used as a fallback. This is required for channels such as PEPPOL/KSeF
 * that do not persist dedicated stylized XML files locally.
 *
 * @param string      $documentType
 * @param bool        $view
 * @param string|null $invoiceXmlPath
 * @param string|null $creditNoteXmlPath
 * @param string|null $invoiceStylizedPath
 * @param string|null $creditNoteStylizedPath
 *
 * @return string|null
 */
function resolveLocalXmlCachePath(
    string $documentType,
    bool $view,
    ?string $invoiceXmlPath,
    ?string $creditNoteXmlPath,
    ?string $invoiceStylizedPath,
    ?string $creditNoteStylizedPath
): ?string {
    $isRefund = ('shop_order_refund' === $documentType);

    if (! $view) {
        return $isRefund ? $creditNoteXmlPath : $invoiceXmlPath;
    }

    if ($isRefund) {
        return $creditNoteStylizedPath ?: $creditNoteXmlPath;
    }

    return $invoiceStylizedPath ?: $invoiceXmlPath;
}

/**
 * Resolve which document endpoint actions are available for the current
 * network/customer context.
 *
 * @param string|null $customerType
 * @param string|null $country
 *
 * @return array<string,bool>
 */
function resolveDocumentEndpointActionVisibility(?string $customerType, ?string $country = null): array
{
    if (packageShips('germany-bundle') && Integrations::isGermanyBundleContext()) {
        return \WcElectronInvoice\GermanyBundle::actionVisibility();
    }

    $shopCountry  = strtoupper(trim((string)$country));
    $customerType = trim((string)$customerType);
    $context      = Integrations::resolveDocumentEndpointContext($shopCountry);

    if ('' === $shopCountry) {
        $shopCountry = Integrations::getNormalizedShopCountry();
    }

    // No SdI/PEPPOL/KSeF channel exists at all for this shop's country (e.g.
    // UAE/GCC Zoho-only accounts) — there is no valid document type to
    // generate, regardless of customer type or active connector. This does
    // not affect the native "send" action buttons (Integrations::
    // getConfiguredActionCallbacks() already gates those independently by
    // active channel), only the XML/PDF generation links handled here.
    if (Integrations::ACTIONS_NONE === $context) {
        return [
            'xml'      => false,
            'xml_view' => false,
            'xml_save' => false,
            'pdf'      => true,
        ];
    }

    $pdfOnlyCustomerTypes = apply_filters('wc_el_inv-pdf_only_customer_types_by_native_context', [
        Integrations::ACTIONS_SDI => [
            'SM' => ['private'],
        ],
        Integrations::ACTIONS_PEPPOL => [
            '*' => ['private'],
        ],
        Integrations::ACTIONS_KSEF => [
            '*' => ['private'],
        ],
    ], $shopCountry);

    $isPdfOnly = false;
    if (is_array($pdfOnlyCustomerTypes) && isset($pdfOnlyCustomerTypes[$context]) && is_array($pdfOnlyCustomerTypes[$context])) {
        $contextMap = $pdfOnlyCustomerTypes[$context];

        if (isset($contextMap[$shopCountry]) && is_array($contextMap[$shopCountry])) {
            $isPdfOnly = in_array($customerType, $contextMap[$shopCountry], true);
        } elseif (isset($contextMap['*']) && is_array($contextMap['*'])) {
            $isPdfOnly = in_array($customerType, $contextMap['*'], true);
        }
    }

    return [
        'xml'      => ! $isPdfOnly,
        'xml_view' => ! $isPdfOnly && Integrations::ACTIONS_SDI === $context,
        'xml_save' => ! $isPdfOnly,
        'pdf'      => true,
    ];
}

/**
 * Inline SVG icon for document/action buttons, colored via currentColor so it
 * follows the button's own CSS color instead of a hardcoded fill. Kept as a
 * single small line-icon set (same viewBox, stroke width, stroke style) so
 * every action across the invoice list uses one consistent icon language
 * instead of a mix of generic dashicons.
 *
 * @param string $name one of: check, undo, refresh, bell, eye, eye-off, copy,
 *                     download, document, archive, code, x, receipt,
 *                     credit-note, filter, search, list, settings, cart, hash,
 *                     sliders, grid, wand, arrow-right, help, info, warning,
 *                     check-circle, x-circle, upload, trash
 *
 * @return string
 */
function popActionIcon(string $name): string
{
    $paths = [
        'check'    => '<path d="M4 10.5l3.5 3.5L16 5.5"/>',
        'upload'   => '<path d="M10 13V5"/><path d="M6.5 8.5L10 5l3.5 3.5"/><path d="M4 15.5h12"/>',
        'trash'    => '<path d="M4 6h12"/><path d="M8 6V4.5a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1V6"/><path d="M5.5 6l0.7 9.8a1 1 0 0 0 1 0.9h5.6a1 1 0 0 0 1-0.9L14.5 6"/><path d="M8.3 9v5M11.7 9v5"/>',
        'undo'     => '<path d="M5 5v4h4"/><path d="M5.5 9a6 6 0 1 1 1.5 5.5"/>',
        'refresh'  => '<path d="M15.5 6.5A6.5 6.5 0 1 0 16.5 11"/><path d="M15.5 3v4h-4"/>',
        'bell'     => '<path d="M6 8a4 4 0 0 1 8 0c0 3 1 4 1.5 5h-11C5 12 6 11 6 8z"/><path d="M8.5 15.5a1.5 1.5 0 0 0 3 0"/>',
        'eye'      => '<path d="M2 10s3-5.5 8-5.5 8 5.5 8 5.5-3 5.5-8 5.5-8-5.5-8-5.5z"/><circle cx="10" cy="10" r="2.3"/>',
        'eye-off'  => '<path d="M2 10s3-5.5 8-5.5 8 5.5 8 5.5-3 5.5-8 5.5-8-5.5-8-5.5z"/><circle cx="10" cy="10" r="2.3"/><path d="M3.5 3.5l13 13"/>',
        'copy'     => '<rect x="7" y="7" width="9" height="10" rx="1"/><path d="M13 7V4a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v9a1 1 0 0 0 1 1h3"/>',
        'download' => '<path d="M10 3v9"/><path d="M6.5 8.5L10 12l3.5-3.5"/><path d="M3.5 14.5v2a1 1 0 0 0 1 1h11a1 1 0 0 0 1-1v-2"/>',
        'document' => '<path d="M5 2.5h6.5l3.5 3.5v11.5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-14a1 1 0 0 1 1-1z"/><path d="M11.5 2.5v3.5h3.5"/>',
        'archive'  => '<rect x="3" y="4" width="14" height="13" rx="1"/><path d="M3 8h14"/><path d="M8.5 8v2a1.5 1.5 0 0 0 3 0V8"/>',
        'code'     => '<path d="M7 5.5L2.5 10l4.5 4.5"/><path d="M13 5.5L17.5 10l-4.5 4.5"/>',
        'x'        => '<path d="M5.5 5.5l9 9M14.5 5.5l-9 9"/>',
        'receipt'  => '<path d="M5 2.5h10v14.5l-1.5-1-1.5 1-1.5-1-1.5 1-1.5-1-1.5 1-1.5-1V2.5z"/><path d="M7 6.5h6M7 9.5h6M7 12.5h4"/>',
        'credit-note' => '<path d="M4.5 2.5h6.5l3.5 3.5v9.2a1 1 0 0 1-1 1h-9a1 1 0 0 1-1-1v-11.7a1 1 0 0 1 1-1z"/><path d="M11 2.5v3.5h3.5"/><circle cx="14" cy="15" r="3.5"/><path d="M12.3 15h3.4"/>',
        'filter'   => '<path d="M3 4h14l-5.5 6.5v4.5l-3 1.5v-6z"/>',
        'search'   => '<circle cx="8.5" cy="8.5" r="5.5"/><path d="M16 16l-3.7-3.7"/>',
        'list'     => '<path d="M3 5.5h14M3 10h14M3 14.5h14"/>',
        'settings' => '<circle cx="10" cy="10" r="2.5"/><path d="M10 3v2.2M10 14.8V17M3 10h2.2M14.8 10H17M5.3 5.3l1.5 1.5M13.2 13.2l1.5 1.5M14.7 5.3l-1.5 1.5M6.8 13.2l-1.5 1.5"/>',
        'cart'     => '<path d="M3 3h2l1.6 9.4a1.5 1.5 0 0 0 1.5 1.3h6.4a1.5 1.5 0 0 0 1.5-1.2L17.5 7H6"/><circle cx="8.5" cy="16.5" r="1.2"/><circle cx="14.5" cy="16.5" r="1.2"/>',
        'hash'     => '<path d="M7 3L5.5 17M14.5 3L13 17M3.5 7.5h13M2.5 12.5h13"/>',
        'sliders'  => '<path d="M4 4v12M10 4v12M16 4v12"/><circle cx="4" cy="8" r="1.8"/><circle cx="10" cy="12" r="1.8"/><circle cx="16" cy="6" r="1.8"/>',
        'grid'     => '<rect x="3" y="3" width="6" height="6" rx="1"/><rect x="11" y="3" width="6" height="6" rx="1"/><rect x="3" y="11" width="6" height="6" rx="1"/><rect x="11" y="11" width="6" height="6" rx="1"/>',
        'wand'     => '<path d="M5 15l8-8"/><path d="M13.5 3.2l0.6 1.4 1.4 0.6-1.4 0.6-0.6 1.4-0.6-1.4-1.4-0.6 1.4-0.6z"/>',
        'arrow-right' => '<path d="M4 10h12M12 5l5 5-5 5"/>',
        'help'     => '<circle cx="10" cy="10" r="8"/><path d="M7.5 7.8a2.5 2.5 0 1 1 3.5 2.3c-0.8 0.4-1 0.9-1 1.6"/><circle cx="10" cy="14.3" r="0.9" fill="currentColor" stroke="none"/>',
        'info'     => '<circle cx="10" cy="10" r="8"/><path d="M10 9v5"/><circle cx="10" cy="6.2" r="0.9" fill="currentColor" stroke="none"/>',
        'warning'  => '<path d="M10 3 17.5 17h-15z"/><path d="M10 7.5v5"/><circle cx="10" cy="15" r="0.9" fill="currentColor" stroke="none"/>',
        'check-circle' => '<circle cx="10" cy="10" r="8"/><path d="M6.5 10.2l2.3 2.3 4.7-4.7"/>',
        'x-circle' => '<circle cx="10" cy="10" r="8"/><path d="M7.5 7.5l5 5M12.5 7.5l-5 5"/>',
    ];

    if (! isset($paths[$name])) {
        return '';
    }

    return '<svg class="pop-action-icon" viewBox="0 0 20 20" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}

/**
 * wp_kses() allowed-tags map for popActionIcon()'s output. The markup is
 * always built from the hardcoded $paths whitelist above (never from user
 * input), so this is a belt-and-suspenders escape rather than a real
 * trust boundary - but Plugin Check's EscapeOutput sniff can't see that,
 * so every echo site needs to run the string through an escaping function
 * it recognizes.
 *
 * @return array<string, array<string, bool>>
 */
function popActionIconAllowedHtml(): array
{
    return [
        'svg' => [
            'class'           => true,
            'viewbox'         => true,
            'width'           => true,
            'height'          => true,
            'fill'            => true,
            'stroke'          => true,
            'stroke-width'    => true,
            'stroke-linecap'  => true,
            'stroke-linejoin' => true,
            'aria-hidden'     => true,
        ],
        'path'   => ['d' => true],
        'circle' => ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true],
        'rect'   => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true],
    ];
}

/**
 * wp_kses() allowed-tags map for the document number shown in the "Dati documento" box
 * and in the refund rows of the order screen. The number is plain text, or the small
 * markup the `wc_el_inv-list-table-invoice-number` filter returns (Invoices in Cloud:
 * a span, or a sync link with an icon). Anything else is stripped.
 *
 * @return array<string, array<string, bool>>
 */
function invoiceNumberAllowedHtml(): array
{
    return array_merge(
        [
            'p'      => ['class' => true],
            'strong' => [],
            'br'     => [],
            'span'   => ['class' => true, 'title' => true],
            'a'      => [
                'class'      => true,
                'id'         => true,
                'title'      => true,
                'href'       => true,
                'data-id'    => true,
                'data-docid' => true,
            ],
        ],
        popActionIconAllowedHtml()
    );
}

/**
 * Echo popActionIcon() already run through wp_kses() with its own allowed-tags
 * map, so call sites don't each need to repeat the wp_kses() wrapping.
 *
 * @param string $name see popActionIcon().
 *
 * @return void
 */
function echoPopActionIcon(string $name): void
{
    echo wp_kses(popActionIcon($name), popActionIconAllowedHtml());
}

/**
 * wp_kses() allowed-tags map for documentTypeIcon()'s output (a <span> wrapping
 * popActionIcon()'s SVG). Same belt-and-suspenders rationale as
 * popActionIconAllowedHtml(): the label and icon name are always our own
 * translated string and the fixed icon whitelist, never user input.
 *
 * @return array<string, array<string, bool>>
 */
function documentTypeIconAllowedHtml(): array
{
    return array_merge(
        ['span' => ['class' => true, 'title' => true]],
        popActionIconAllowedHtml()
    );
}

/**
 * wp_kses() allowed-tags map for the small "tax information" HTML blocks built by
 * WooCommerce\Fields\InvoiceFields::getTaxInformationHtml() (the order-confirmation
 * and order-email variants): headings, a styled wrapper and label/value paragraphs,
 * all built from our own translated labels plus esc_html()-escaped values.
 *
 * @return array<string, array<string, bool>>
 */
function taxInformationAllowedHtml(): array
{
    return [
        'h2'     => [],
        'div'    => ['class' => true, 'style' => true],
        'p'      => [],
        'strong' => [],
        'br'     => [],
    ];
}

/**
 * wp_kses() allowed-tags map for the admin XML orders list filter bar/summary
 * (Admin\Settings\Fields\XmlOrdersList): filter dropdowns, the search box, the
 * bulk-action buttons and the summary counters. Built from our own translated
 * labels, a fixed set of provider names/keys (never user input - see
 * OrdersProviderAbstract::name()/get_label()) and popActionIcon()'s SVGs.
 *
 * @return array<string, array<string, bool>>
 */
function xmlOrdersListAllowedHtml(): array
{
    return array_merge(
        [
            'div'    => ['class' => true, 'id' => true],
            'span'   => ['class' => true],
            'label'  => ['for' => true, 'id' => true],
            'select' => ['id' => true, 'name' => true],
            'option' => ['value' => true, 'selected' => true],
            'a'      => ['href' => true, 'class' => true, 'title' => true, 'id' => true, 'target' => true],
            'input'  => ['type' => true, 'name' => true, 'id' => true, 'class' => true, 'placeholder' => true, 'value' => true, 'title' => true],
            'h3'     => [],
            'p'      => ['class' => true],
            'strong' => [],
            'hr'     => [],
            'b'      => [],
        ],
        popActionIconAllowedHtml()
    );
}

/**
 * wp_kses() allowed-tags map for the small dismissible admin notices built by
 * buildCreditBannerAdminNoticeHtml() and buildConnectNudgeAdminNoticeHtml()
 * (src/Functions/CloudApi.php): a text block plus one or two action links, built
 * from our own translated strings and esc_url()'d hrefs.
 *
 * @return array<string, array<string, bool>>
 */
function inlineNoticeAllowedHtml(): array
{
    return [
        'div'    => ['class' => true],
        'p'      => [],
        'strong' => [],
        'br'     => [],
        'a'      => ['class' => true, 'href' => true, 'target' => true, 'rel' => true],
    ];
}

/**
 * wp_kses() allowed-tags map for OptionPage::pageTab(): the settings-page tab
 * strip (list of links with a status icon) plus the addon "fields incomplete"
 * inline SweetAlert notice, all built from our own translated labels and
 * popActionIcon()'s SVGs.
 *
 * @return array<string, array<string, bool>>
 */
function pageTabsAllowedHtml(): array
{
    return array_merge(
        [
            'ul'     => ['class' => true],
            'li'     => ['class' => true],
            'a'      => ['class' => true, 'href' => true],
            'span'   => ['class' => true, 'title' => true],
            'div'    => ['class' => true],
            'p'      => [],
        ],
        popActionIconAllowedHtml()
    );
}

/**
 * wp_kses() allowed-tags map for the document and send action buttons of the order and refund screens: the
 * radio inputs and labels of the document type, the mark-as-sent and endpoint links with their icons, the buttons of
 * every send channel (their ids and data-* attributes are what the admin script reads) and the notices under them.
 *
 * The links carry no script: the buttons the admin script handles use "#" as href, and wp_kses() drops any
 * javascript: address.
 *
 * @since 7.1.0
 *
 * @return array<string, array<string, bool>>
 */
function adminActionsAllowedHtml(): array
{
    return array_merge(
        [
            'div'    => ['class' => true, 'id' => true, 'style' => true],
            'p'      => ['class' => true, 'style' => true],
            'span'   => ['class' => true, 'id' => true, 'style' => true, 'title' => true],
            'strong' => [],
            'small'  => [],
            'br'     => [],
            'hr'     => [],
            'h2'     => [],
            'h3'     => [],
            'h4'     => [],
            'abbr'   => ['title' => true, 'style' => true],
            'label'  => ['class' => true, 'for' => true],
            'input'  => [
                'class'       => true,
                'id'          => true,
                'name'        => true,
                'type'        => true,
                'value'       => true,
                'placeholder' => true,
                'style'       => true,
                'checked'     => true,
                'disabled'    => true,
            ],
            'a'      => [
                'class'    => true,
                'id'       => true,
                'href'     => true,
                'target'   => true,
                'rel'      => true,
                'title'    => true,
                'style'    => true,
                'disabled' => true,
                'data-*'   => true,
            ],
            'tr'     => ['class' => true, 'data-*' => true],
            'td'     => ['class' => true, 'colspan' => true, 'width' => true],
        ],
        popActionIconAllowedHtml()
    );
}

/**
 * wp_kses() allowed-tags map for channelStatusCard(): sections, status badges and lists, reference values as a
 * definition list, the documentation links and the status icons.
 *
 * @since 7.1.0
 *
 * @return array<string, array<string, bool>>
 */
function channelCardAllowedHtml(): array
{
    return array_merge(
        [
            'div'  => ['class' => true],
            'span' => ['class' => true],
            'ul'   => ['class' => true],
            'li'   => ['class' => true],
            'dl'   => ['class' => true],
            'dt'   => [],
            'dd'   => [],
            'p'    => ['class' => true],
            'a'    => ['href' => true, 'target' => true, 'rel' => true, 'class' => true],
        ],
        popActionIconAllowedHtml()
    );
}

/**
 * wp_kses() allowed-tags map for disabledFieldHint(): the help badge and its tooltip.
 *
 * @since 7.1.0
 *
 * @return array<string, array<string, bool>>
 */
function disabledFieldHintAllowedHtml(): array
{
    return [
        'span' => ['class' => true, 'tabindex' => true, 'aria-hidden' => true],
    ];
}

/**
 * wp_kses() allowed-tags map for the stand-alone pages shown when a document request is blocked (quota reached or a
 * business error of the POP API): the page skeleton, the plugin's own stylesheet and script tags, and the message.
 *
 * @since 7.1.0
 *
 * @return array<string, array<string, bool>>
 */
function popApiFallbackPageAllowedHtml(): array
{
    return [
        'html'   => ['lang' => true],
        'head'   => [],
        'meta'   => ['charset' => true],
        'title'  => [],
        'link'   => ['rel' => true, 'id' => true, 'href' => true, 'media' => true, 'type' => true],
        'script' => ['src' => true, 'id' => true, 'type' => true],
        'body'   => [],
        'div'    => ['class' => true],
        'img'    => ['class' => true, 'src' => true, 'alt' => true],
        'h1'     => [],
        'p'      => ['class' => true, 'id' => true],
        'strong' => [],
        'a'      => ['class' => true, 'href' => true, 'target' => true, 'rel' => true],
        'button' => ['type' => true, 'id' => true, 'class' => true],
    ];
}

/**
 * Print a stand-alone fallback page built by buildPopApiOverquotaHtmlFallback() or
 * buildPopApiDocumentErrorHtmlFallback().
 *
 * The page is escaped where it is printed: wp_kses() with popApiFallbackPageAllowedHtml(). The document type
 * declaration is printed apart, wp_kses() does not keep it. It goes out with X-Content-Type-Options: nosniff and the
 * policy of documentFallbackPageContentSecurityPolicy() (sendDocumentPageHeaders()), whichever of its callers prints it.
 *
 * @since 7.1.0
 *
 * @param string $page The page, with or without its document type declaration.
 *
 * @return void
 */
function echoPopApiFallbackPage(string $page): void
{
    // These pages load their own style sheet and script (see popApiFallbackPageAssets()), which the policy of the
    // proforma would block: they get their own policy, see documentFallbackPageContentSecurityPolicy().
    sendDocumentPageHeaders(true);

    echo '<!DOCTYPE html>';
    echo wp_kses((string)preg_replace('/^\s*<!DOCTYPE html>/i', '', $page), popApiFallbackPageAllowedHtml());
}

/**
 * Whether a header is among the lines already sent for a response, whatever the case of its name.
 *
 * @since 7.2.3
 *
 * @param string[] $sent The header lines already sent, as headers_list() gives them.
 * @param string   $name The header name, without the colon.
 *
 * @return bool
 */
function responseHasHeader(array $sent, string $name): bool
{
    foreach ($sent as $line) {
        if (0 === stripos((string)$line, $name . ':')) {
            return true;
        }
    }

    return false;
}

/**
 * The Content-Security-Policy of an HTML response of the document endpoints.
 *
 * The one place this string is written: the proforma in HTML (documentResponseHeaders()) and the HTML pages of the
 * document flow that can take it (documentPageHeaders()) both read it here, so the two cannot drift. The template of
 * the proforma has no script, style sheet or font of its own; what it loads is images (the logo of the shop and the ones
 * of the footer text, which may be on another site or inline) and the inline styles of its own tags. Nothing else may
 * run or load in it.
 *
 * @since 7.2.3
 *
 * @return string
 */
function documentPageContentSecurityPolicy(): string
{
    return "default-src 'none'; img-src https: http: data:; style-src 'unsafe-inline'";
}

/**
 * The Content-Security-Policy of the stand-alone fallback pages of the document endpoints (the overquota and the document
 * error pages of echoPopApiFallbackPage()).
 *
 * The one place this string is written. These pages are not the proforma: besides the images (the logo) and the styles
 * of the proforma policy they load the style sheet and the script of the plugin (document-fallback.css and
 * document-fallback.js, printed with wp_print_styles() / wp_print_scripts() from the plugin's own URL, which is on the
 * site's host), and have no inline script and no inline style tag. So the same policy plus 'self' for styles and for
 * scripts: the files of the plugin run, nothing inline does.
 *
 * @since 7.2.3
 *
 * @return string
 */
function documentFallbackPageContentSecurityPolicy(): string
{
    return "default-src 'none'; img-src https: http: data:; style-src 'self' 'unsafe-inline'; script-src 'self'";
}

/**
 * The headers an HTML response of the document endpoints must carry on top of the ones already sent: nosniff and,
 * when a policy is given, that Content-Security-Policy. A header the caller has already sent is left as it is.
 *
 * @since 7.2.3
 *
 * @param string[]    $sent   The header lines already sent for this response, as headers_list() gives them.
 * @param string|null $policy The policy to send (documentPageContentSecurityPolicy() or
 *                            documentFallbackPageContentSecurityPolicy()), or null for none.
 *
 * @return string[] The header lines to add.
 */
function documentPageHeaders(array $sent, ?string $policy): array
{
    $headers = [];
    if (! responseHasHeader($sent, 'X-Content-Type-Options')) {
        $headers[] = 'X-Content-Type-Options: nosniff';
    }
    if (null !== $policy && ! responseHasHeader($sent, 'Content-Security-Policy')) {
        $headers[] = 'Content-Security-Policy: ' . $policy;
    }

    return $headers;
}

/**
 * Send the headers of an HTML page of the document endpoints (an error page, a message printed before the request ends)
 * before the page is printed, as the proforma in HTML gets them from emitDocumentBody(): see documentPageHeaders().
 *
 * It cannot do anything once the output has started (the headers are gone with it), and does not try to: a page that
 * is printed after other output keeps the headers that output went with.
 *
 * @since 7.2.3
 *
 * @param bool $fallbackPage True for the overquota and document error pages of echoPopApiFallbackPage(): they load a
 *                           style sheet and a script of the plugin, so they get documentFallbackPageContentSecurityPolicy()
 *                           instead of the policy of the proforma.
 *
 * @return void
 */
function sendDocumentPageHeaders(bool $fallbackPage = false): void
{
    if (headers_sent()) {
        return;
    }

    $policy = $fallbackPage ? documentFallbackPageContentSecurityPolicy() : documentPageContentSecurityPolicy();
    foreach (documentPageHeaders(headers_list(), $policy) as $header) {
        header($header);
    }
}

/**
 * The headers a document response must carry on top of the ones its caller has already sent.
 *
 * Every response that emitDocumentBody() prints is a file and says what file it is: a Content-Type that names it, a
 * Content-Disposition (the callers send "attachment" for a download; "inline" is what a browser does without one, said
 * out loud) and X-Content-Type-Options: nosniff, so a browser holds to that type and never guesses that a body it was
 * told is XML, a PDF or JSON is an HTML page. A caller that sent no Content-Type at all (PHP would answer text/html)
 * gets application/octet-stream. The proforma in HTML, the one response that is a page, also gets a Content-Security-Policy
 * that allows only images and inline styles (see documentPageContentSecurityPolicy()).
 *
 * @since 7.2.0
 *
 * @param string[] $sent The header lines already sent for this response, as headers_list() gives them.
 *
 * @return string[] The header lines to add.
 */
function documentResponseHeaders(array $sent): array
{
    $has = static function (string $name) use ($sent): bool {
        return responseHasHeader($sent, $name);
    };

    $headers = [];
    if (! $has('Content-Type')) {
        $headers[] = 'Content-Type: application/octet-stream';
    }
    if (! $has('Content-Disposition')) {
        $headers[] = 'Content-Disposition: inline';
    }
    // The one document that is a page: the proforma in HTML (see documentPageContentSecurityPolicy()).
    $headers = array_merge($headers, documentPageHeaders($sent, isHtmlDocumentResponse($sent) ? documentPageContentSecurityPolicy() : null));

    return $headers;
}

/**
 * Whether the response of a document is the proforma in HTML: the last Content-Type its caller sent (the last one
 * wins, as in the browser) is text/html.
 *
 * @since 7.3.3
 *
 * @param string[] $sent The header lines already sent for this response, as headers_list() gives them.
 *
 * @return bool
 */
function isHtmlDocumentResponse(array $sent): bool
{
    $type = '';
    foreach ($sent as $line) {
        if (0 === stripos((string)$line, 'Content-Type:')) {
            $type = strtolower(trim(substr((string)$line, strlen('Content-Type:'))));
        }
    }

    return 0 === strpos($type, 'text/html');
}

/**
 * Whether the body of a document is a file (XML, PDF, ZIP) by what it starts with.
 *
 * The Content-Type of the response is not enough to tell a page from a file: a document built inside a web request
 * that already sent its headers (WP-Cron after it closed the response, for one) sees the text/html of that request,
 * and create() cannot replace it. The proforma in HTML never starts like any of these.
 *
 * @since 7.3.4
 *
 * @param string $body The body to print.
 *
 * @return bool
 */
function isFileDocumentBody(string $body): bool
{
    return 1 === preg_match('/^(?:\xEF\xBB\xBF)?\s*(?:<\?xml\s|%PDF-|PK\x03\x04)/', $body);
}

/**
 * wp_kses() allowed-tags map for the proforma in HTML that the POP API builds from the order.
 *
 * The tags of a post (wp_kses_allowed_html('post'): tables, text, headings, lists, images, inline styles filtered by
 * safecss_filter_attr()), which also cover the footer text and the extra data of the shop that the API already
 * filtered with wp_kses_post(); the skeleton of the page (html, head, meta, title, body); none of the form controls
 * or embedded media of a post, which a proforma never has. Nothing that runs: no script, iframe, form, style sheet
 * or event attribute.
 *
 * @since 7.3.3
 *
 * @return array<string, array<string, bool>>
 */
function documentHtmlAllowedHtml(): array
{
    $allowed = wp_kses_allowed_html('post');
    foreach (['button', 'textarea', 'fieldset', 'label', 'legend', 'object', 'audio', 'video', 'track', 'dialog', 'meter', 'progress'] as $tag) {
        unset($allowed[$tag]);
    }

    $allowed['html']  = ['lang' => true, 'dir' => true];
    $allowed['head']  = [];
    $allowed['meta']  = ['charset' => true, 'http-equiv' => true, 'content' => true];
    $allowed['title'] = [];
    $allowed['body']  = ['class' => true, 'id' => true, 'style' => true];

    return $allowed;
}

/**
 * Send the body of a generated document (XML, PDF, ZIP, CSV, JSON) to the browser, as it is.
 *
 * This is the one place where the plugin prints a document body. It is not HTML to be escaped: the callers have already
 * sent the Content-Type and Content-Disposition of the file, documentResponseHeaders() completes them (and adds
 * X-Content-Type-Options: nosniff), the browser downloads or renders the body as that type and never parses it as a
 * page, and the content is a file the plugin or its API generated, not request input. No escaping function can leave
 * such a body intact: esc_html() and wp_kses() change the characters an XML or a binary file is made of and corrupt it
 * (an XML invoice is also fiscally sensitive down to its byte content).
 *
 * The one body that is HTML is the proforma of the option "Generate proforma in HTML": the page the POP API builds
 * from the order, sent as text/html (with nosniff and a Content-Security-Policy that lets it load images and apply its inline
 * styles and nothing else) because that is what the option is for. That body is a page, so it is escaped: wp_kses()
 * with documentHtmlAllowedHtml(), the document type declaration printed apart (wp_kses() does not keep it), as
 * echoPopApiFallbackPage() does. The Content-Security-Policy stays on top of it.
 *
 * Alternatives that were weighed and not taken: readfile() or fpassthru() need the body in a file (it is in memory, and
 * writing a temporary file for every view would only add one) and are reported as direct filesystem calls; printf(),
 * print and exit() are output constructs like echo; writing to php://output with file_put_contents() or fwrite() would
 * print the same bytes while hiding the output from the checks, which is not a safer way to do it.
 *
 * @since 7.1.0
 *
 * @param string $body The file content.
 *
 * @return void
 */
function emitDocumentBody(string $body): void
{
    $sent = headers_list();
    if (! headers_sent()) {
        foreach (documentResponseHeaders($sent) as $header) {
            header($header);
        }
    }

    // The proforma in HTML: a page, escaped with its own allowlist. A file is never filtered, whatever the response
    // around it says (#516).
    if (isHtmlDocumentResponse($sent) && ! isFileDocumentBody($body)) {
        if (preg_match('/^\s*<!DOCTYPE html>/i', $body)) {
            echo '<!DOCTYPE html>';
            $body = (string)preg_replace('/^\s*<!DOCTYPE html>/i', '', $body);
        }
        echo wp_kses($body, documentHtmlAllowedHtml());

        return;
    }

    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- see the docblock: a file body served with its own non-HTML Content-Type, not HTML output.
    echo $body;
}

/**
 * Whether the answer of the site to itself is a PDF document: a 2xx code and the PDF header in the first 1024 bytes.
 *
 * PDF readers accept some junk before the header, up to that limit, so a stray notice printed before the document
 * does not turn a working PDF into an error. An empty body, a redirect, an error code and a page (a home page, a
 * login page, an error page) are not a PDF.
 *
 * @since 7.2.2
 *
 * @param mixed $code The HTTP status code of the answer.
 * @param mixed $body The body of the answer.
 *
 * @return bool
 */
function isPdfDocumentResponse($code, $body): bool
{
    $code = is_numeric($code) ? (int)$code : 0;
    if ($code < 200 || $code > 299 || ! is_string($body)) {
        return false;
    }

    return false !== strpos(substr($body, 0, 1024), '%PDF-');
}

/**
 * What an answer is, for the log: code, content type, size and a short plain-text start. Never the whole body and
 * no address: the pages a failed request ends on (a login page, a redirect) may carry the keys of the request.
 *
 * @since 7.2.2
 *
 * @param mixed $code        The HTTP status code of the answer.
 * @param mixed $contentType The Content-Type header (a string, or a list when it was sent more than once).
 * @param mixed $body        The body of the answer.
 *
 * @return string
 */
function describeResponseForLog($code, $contentType, $body): string
{
    if (is_array($contentType)) {
        $contentType = implode(', ', array_map('strval', $contentType));
    }

    $start = '';
    if (is_string($body) && '' !== $body) {
        $start = (string)preg_replace('#https?://\S+#i', '', substr($body, 0, 200));
        $start = trim((string)preg_replace('/[^\x20-\x7E]+/', ' ', $start));
        $start = trim((string)preg_replace('/\s+/', ' ', $start));
        $start = substr($start, 0, 80);
    }

    return sprintf(
        'HTTP %s, content type "%s", %s, starts with "%s"',
        is_numeric($code) ? (string)(int)$code : 'unknown',
        substr(trim((string)preg_replace('/[^\x20-\x7E]+/', ' ', (string)$contentType)), 0, 60),
        is_string($body) && '' !== $body ? strlen($body) . ' bytes' : 'no content',
        $start
    );
}

/**
 * The headers the customer route of the invoice (pop-wp/v1/invoice/<id>) sends with the document it relays.
 *
 * The document is a PDF, served as a download. With the option "Generate proforma in HTML" on, what the internal
 * request returns is the proforma page, not a PDF: it is answered as the page it is (text/html, shown in the browser
 * like the admin view of the same document, no file name) and emitDocumentBody() adds nosniff and the
 * Content-Security-Policy. The choice is made from the option, the value popApi() reads, never from the body.
 * Neither case is cached.
 *
 * @since 7.2.3
 *
 * @param bool   $htmlProforma Whether the option "Generate proforma in HTML" is on.
 * @param string $filename     File name of the PDF download (already sanitized).
 * @param int    $length       Length of the body in bytes.
 * @param string $charset      Character set of the site, for the HTML page.
 *
 * @return string[] The header lines, in the order they are sent.
 */
function customerInvoiceResponseHeaders(bool $htmlProforma, string $filename, int $length, string $charset): array
{
    return [
        $htmlProforma ? 'Content-Type: text/html; charset=' . $charset : 'Content-Type: application/pdf',
        $htmlProforma ? 'Content-Disposition: inline' : 'Content-Disposition: attachment; filename="' . $filename . '"',
        'Content-Length: ' . $length,
        'Cache-Control: no-store, no-cache, must-revalidate, max-age=0',
        'Pragma: no-cache',
    ];
}

/**
 * Small "why is this disabled" badge for a settings field, reusing the same
 * .tooltip-trigger/.custom-tooltip pattern already used (and made touch-
 * accessible) for the blocked-integration-card tooltips - one visual/interaction
 * model for "here's why this is locked" instead of a silent grayed-out field.
 *
 * A dashicon (not an inline SVG) is used deliberately: this markup is echoed
 * through renderers that run their own wp_kses() pass (TableFields::output(),
 * Fields\Text::field()) which strip <svg> from the allowed-tags list, so an
 * inline popActionIcon() would silently vanish here.
 *
 * @param string $reasonHtml Already-escaped/trusted explanation text.
 *
 * @return string
 */
function disabledFieldHint(string $reasonHtml): string
{
    return '<span class="tooltip-trigger disabled field-hint" tabindex="0">'
        . '<span class="dashicons dashicons-editor-help" aria-hidden="true"></span>'
        . '<span class="custom-tooltip">' . $reasonHtml . '</span>'
        . '</span>';
}

/**
 * Append disabledFieldHint() to every disabled field in a TableFields-style
 * array, keyed off the same 'custom_attributes.disabled' flag already used to
 * disable the input - so the explanation can never drift out of sync with the
 * disabled state the way a separately-maintained condition could.
 *
 * @param array<int, array<string, mixed>> $fields
 * @param string                           $reasonHtml
 *
 * @return array<int, array<string, mixed>>
 */
function injectDisabledFieldHint(array $fields, string $reasonHtml): array
{
    foreach ($fields as $key => $field) {
        $type = $field['type'] ?? '';
        if (in_array($type, ['title', 'sectionend'], true)) {
            continue;
        }
        if (empty($field['custom_attributes']['disabled'])) {
            continue;
        }

        $hint = disabledFieldHint($reasonHtml);
        $fields[$key]['desc'] = trim(($field['desc'] ?? '') . ' ' . $hint);
    }

    return $fields;
}

/**
 * Compact status pill: light tint background + dark ink text/icon, never a full-color
 * fill with a white icon (fails the contrast check documented in the plugin-wide UI/UX
 * audit for #F26B5E/#4AACAA). "Not active" uses a neutral gray tint, not red — the
 * common case here is simply "not connected yet", not an error.
 *
 * @param bool   $active
 * @param string $activeLabel
 * @param string $inactiveLabel
 *
 * @return string
 */
function channelStatusBadge(bool $active, string $activeLabel, string $inactiveLabel): string
{
    $class = $active ? 'is-active' : 'is-inactive';
    $icon  = $active ? popActionIcon('check-circle') : popActionIcon('x-circle');
    $label = $active ? $activeLabel : $inactiveLabel;

    return sprintf('<span class="pop-status-badge %s">%s %s</span>', $class, $icon, esc_html($label));
}

/**
 * Per-channel connection status card: one compact badge per environment (Live/Sandbox)
 * instead of a green/red icon repeated per field, and reference values as a compact
 * key/value list instead of always-disabled text inputs. Replaces the row-per-field
 * layout previously built from connectionStatusIcon()/raw dashicons in the Generali
 * tab's SdI/PEPPOL/KSeF/Zoho connection sections.
 *
 * @param array  $environments Ordered list of environments, each:
 *                              [
 *                                  'label'    => string|null (e.g. 'Live', 'Sandbox', or null for a single-section channel),
 *                                  'active'   => bool (drives the section badge),
 *                                  'statuses' => [[string $label, bool $active], ...] secondary booleans (e.g. digital signature),
 *                                  'fields'   => [[string $label, string $value], ...] reference values, empty ones are skipped,
 *                              ]
 * @param string $docLinksHtml Optional pre-built links markup (kept from the existing rows).
 *
 * @return string
 */
function channelStatusCard(array $environments, string $docLinksHtml = ''): string
{
    $sections = '';

    foreach ($environments as $environment) {
        $label    = (string)($environment['label'] ?? '');
        $active   = ! empty($environment['active']);
        $statuses = (array)($environment['statuses'] ?? []);
        $fields   = (array)($environment['fields'] ?? []);

        $statusItems = '';
        foreach ($statuses as $status) {
            [$statusLabel, $statusActive] = $status;
            $statusItems .= sprintf(
                '<li class="%s">%s %s</li>',
                $statusActive ? 'is-active' : 'is-inactive',
                $statusActive ? popActionIcon('check') : popActionIcon('x'),
                esc_html($statusLabel)
            );
        }

        $fieldItems = '';
        foreach ($fields as $field) {
            [$fieldLabel, $fieldValue] = $field;
            if ('' === trim((string)$fieldValue)) {
                continue;
            }
            $fieldItems .= sprintf(
                '<div class="pop-channel-card__meta-row"><dt>%s</dt><dd>%s</dd></div>',
                esc_html($fieldLabel),
                esc_html($fieldValue)
            );
        }

        $sections .= '<div class="pop-channel-card__section">';
        $sections .= '<div class="pop-channel-card__section-header">';
        if ('' !== $label) {
            $sections .= sprintf('<span class="pop-channel-card__env-label">%s</span>', esc_html($label));
        }
        $sections .= channelStatusBadge($active, esc_html__('Connected', WC_EL_INV_TEXTDOMAIN), esc_html__('Not connected', WC_EL_INV_TEXTDOMAIN));
        $sections .= '</div>';
        if ('' !== $statusItems) {
            $sections .= '<ul class="pop-channel-card__status-list">' . $statusItems . '</ul>';
        }
        if ('' !== $fieldItems) {
            $sections .= '<div class="pop-channel-card__meta">' . $fieldItems . '</div>';
        }
        $sections .= '</div>';
    }

    $links = '' !== $docLinksHtml ? '<div class="pop-channel-card__links">' . $docLinksHtml . '</div>' : '';

    return '<div class="pop-channel-card">' . $sections . $links . '</div>';
}

/**
 * Document-type icon: shape differentiates the type (invoice/receipt/credit note),
 * color only reinforces it, rather than color being the sole signal. Shared between
 * the invoice list table and the single order edit screen, which both render this.
 *
 * @param string $icon  popActionIcon() name: document, receipt, or credit-note
 * @param string $title
 *
 * @return string
 */
function documentTypeIcon(string $icon, string $title): string
{
    $colorClass = 'credit-note' === $icon ? 'color_red' : '';

    return sprintf(
        '<span class="%s" title="%s">%s</span>',
        $colorClass,
        $title,
        popActionIcon($icon)
    );
}

/**
 * Append standard document endpoint action links.
 *
 * @param string $output
 * @param array  $urls
 * @param bool   $checkSent
 * @param array  $visibility
 *
 * @return string
 */
function appendDocumentEndpointActions(string $output, array $urls, bool $checkSent, array $visibility): string
{
    if (packageShips('germany-bundle')) {
        $output = \WcElectronInvoice\GermanyBundle::appendActionLinks($output, $urls, $visibility);
    }

    if (! empty($visibility['xml']) && ! empty($urls['xml'])) {
        $output .= sprintf(
            '<a class="pop-action button button-secondary action-endpoint" %1$s href="%2$s" title="%3$s">%4$s</a>',
            false === $checkSent ? 'target="_blank"' : '',
            $urls['xml'],
            esc_html__('Get XML', WC_EL_INV_TEXTDOMAIN),
            popActionIcon('code')
        );
    }

    if (! empty($visibility['xml_view']) && ! empty($urls['xml_view'])) {
        $output .= sprintf(
            '<a class="pop-action button button-primary action-endpoint" %1$s href="%2$s" title="%3$s">%4$s</a>',
            false === $checkSent ? 'target="_blank"' : '',
            $urls['xml_view'],
            esc_html__('View XML', WC_EL_INV_TEXTDOMAIN),
            popActionIcon('eye')
        );
    }

    if (! empty($visibility['xml_save']) && ! empty($urls['xml_save'])) {
        $output .= sprintf(
            '<a class="pop-action button button-secondary button-save action-endpoint action-download" %1$s href="%2$s" title="%3$s" %4$s>%5$s</a>',
            false === $checkSent ? 'target="_blank"' : '',
            false === $checkSent ? $urls['xml_save'] : '#',
            false === $checkSent ?
                esc_html__('Save XML', WC_EL_INV_TEXTDOMAIN) :
                esc_html__('Disabled', WC_EL_INV_TEXTDOMAIN),
            false === $checkSent ? '' : 'disabled="disabled"',
            popActionIcon('download')
        );
    }

    if (! empty($visibility['pdf']) && ! empty($urls['pdf'])) {
        $output .= sprintf(
            '<a class="pop-action button button-secondary button-pdf action-endpoint" %1$s href="%2$s" title="%3$s">%4$s</a>',
            'target="_blank"',
            $urls['pdf'],
            esc_html__('View PDF', WC_EL_INV_TEXTDOMAIN),
            popActionIcon('document')
        );
    }

    return $output;
}

/**
 * Return absolute existing cached document paths for the given order.
 *
 * @param mixed $order
 *
 * @return array<string,string>
 */
function getCachedDocumentAttachmentPaths($order): array
{
    $paths = getCachedDocumentAttachmentMetaPaths($order);
    $resolved = [];
    foreach ($paths as $key => $relativePath) {
        if ('' === $relativePath) {
            continue;
        }

        $absolutePath = documentAbsolutePath($relativePath);
        if (file_exists($absolutePath) && is_file($absolutePath)) {
            $resolved[$key] = $absolutePath;
        }
    }

    return $resolved;
}

/**
 * The document that holds the cached files of a credit note (#227).
 *
 * The files of a credit note live on its own refund. The notes generated before that kept a single set on the parent
 * order, one for the whole order and the last one generated; that set is attributed to a refund only when the order
 * has a single refund, so it cannot be the file of another note. With more refunds it belongs to none: the cache of
 * the refund is missing and the right document is generated and stored on the refund.
 *
 * Any document that is not a credit note with a record of its own (an order, a refund of a membership plugin that
 * shares the order storage) is returned as it is.
 *
 * @param mixed  $document
 * @param string $provider Provider name; read from the document when empty.
 *
 * @return mixed The refund itself, or the parent order that holds the files of its only refund.
 */
function resolveCreditNoteFilesHolder($document, string $provider = '')
{
    if (! creditNoteHasOwnRecord($document)) {
        return $document;
    }

    $keys = array_keys(getCachedDocumentAttachmentDefinitions($document, false, 'credit_note'));
    foreach ($keys as $key) {
        if ('' !== trim((string)$document->get_meta($key))) {
            return $document;
        }
    }

    $parent = creditNoteParentOrder($document, $provider);
    if (! $parent || ! method_exists($parent, 'get_meta') || ! method_exists($parent, 'get_refunds')) {
        return $document;
    }

    $refunds = $parent->get_refunds();
    if (! is_array($refunds) || 1 !== count($refunds)) {
        return $document;
    }

    foreach ($keys as $key) {
        if ('' !== trim((string)$parent->get_meta($key))) {
            return $parent;
        }
    }

    return $document;
}

/**
 * Return raw cached document meta paths without checking file existence.
 *
 * @param mixed $order
 *
 * @return array<string,string>
 */
function getCachedDocumentAttachmentMetaPaths($order): array
{
    if (! is_object($order) || ! method_exists($order, 'get_meta')) {
        return [];
    }

    $isRefund = is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund');
    if ($isRefund) {
        $order = resolveCreditNoteFilesHolder($order);
    }
    $keys = $isRefund ? [
        'xml' => 'pop_credit_note_file_xml',
        'pdf' => 'pop_credit_note_file_pdf',
    ] : [
        'xml' => 'pop_invoice_file_xml',
        'pdf' => 'pop_invoice_file_pdf',
    ];
    if (packageShips('germany-bundle')) {
        $keys += \WcElectronInvoice\GermanyBundle::cachedMetaKeys($isRefund);
    }

    // Force each provider to reload meta from its data store before reading.
    // WooCommerce Order re-reads from HPOS; other providers implement a no-op.
    $order->refresh_meta_data();

    $paths = [];
    foreach ($keys as $alias => $metaKey) {
        $paths[$alias] = (string)$order->get_meta($metaKey);
    }

    return $paths;
}

/**
 * Return cached document attachment entries with labels and file status.
 *
 * @param mixed       $order
 * @param bool        $includeRelated When true, include both invoice and credit note slots.
 * @param string|null $documentType   'invoice' or 'credit_note' to read the slots of that document, whatever $order is (#387).
 *
 * @return array<int,array<string,mixed>>
 */
function getCachedDocumentAttachmentDisplayEntries($order, bool $includeRelated = false, ?string $documentType = null): array
{
    if (! is_object($order) || ! method_exists($order, 'get_meta')) {
        return [];
    }

    $definitions = getCachedDocumentAttachmentDefinitions($order, $includeRelated, $documentType);
    if (empty($definitions)) {
        return [];
    }

    if (method_exists($order, 'refresh_meta_data')) {
        $order->refresh_meta_data();
    }

    $entries = [];
    foreach ($definitions as $metaKey => $definition) {
        $relativePath = (string)$order->get_meta($metaKey);
        if ('' === $relativePath) {
            continue;
        }

        $absolutePath = documentAbsolutePath($relativePath);
        $exists       = file_exists($absolutePath) && is_file($absolutePath);

        $entries[] = [
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- 'meta_key' here is a plain array key for a data structure, not a WP_Query/get_posts() argument
            'meta_key'        => $metaKey,
            'document_type'   => $definition['document_type'],
            'document_label'  => $definition['document_label'],
            'format'          => $definition['format'],
            'format_label'    => $definition['format_label'],
            'relative_path'   => $relativePath,
            'absolute_path'   => $absolutePath,
            'exists'          => $exists,
        ];
    }

    return $entries;
}

/**
 * Delete cached document attachments and related meta keys.
 *
 * @param mixed       $order
 * @param bool        $includeRelated When true, include both invoice and credit note slots.
 * @param string|null $documentType   'invoice' or 'credit_note' to clear the slots of that document, whatever $order is:
 *                                    the credit note files of a WooCommerce refund sit on its parent order (#387).
 *
 * @return array<string,mixed>
 */
function clearCachedDocumentAttachmentCache($order, bool $includeRelated = false, ?string $documentType = null): array
{
    $entries = getCachedDocumentAttachmentDisplayEntries($order, $includeRelated, $documentType);
    $result  = [
        'deleted_files'     => 0,
        'deleted_meta'      => 0,
        'deleted_meta_keys' => [],
    ];

    if (empty($entries) || ! method_exists($order, 'delete_meta')) {
        return $result;
    }

    foreach ($entries as $entry) {
        if (! empty($entry['absolute_path']) && file_exists($entry['absolute_path']) && is_file($entry['absolute_path'])) {
            // wp_delete_file() (unlike unlink()) returns void, so success is
            // checked the same way WordPress core itself does: the file is
            // gone afterwards.
            wp_delete_file($entry['absolute_path']);
            if (! file_exists($entry['absolute_path'])) {
                $result['deleted_files']++;
            }
        }

        $order->delete_meta($entry['meta_key']);
        $result['deleted_meta']++;
        $result['deleted_meta_keys'][] = $entry['meta_key'];
    }

    if ($result['deleted_meta'] > 0 && method_exists($order, 'save')) {
        $order->save();
    }

    return $result;
}

/**
 * Meta keys that hold the UUID a channel got for the document when it was sent.
 *
 * @param string $documentType 'invoice' or 'credit_note'.
 *
 * @return string[]
 */
function documentChannelUuidMetaKeys(string $documentType): array
{
    return array_map(static function ($channelPrefix) use ($documentType) {
        return buildUuidMetaKey($channelPrefix, $documentType);
    }, ['sdi_pop', 'peppol_pop', 'ksef_pop']);
}

/**
 * Whether the invoice or the credit notes of an order already left the shop (#387).
 *
 * A document is sent when its status is "sent" (also when it was only marked as sent) or when a channel stored its UUID.
 * The credit notes share one slot of files on the order, so they count as sent when any of them is.
 *
 * @param mixed  $order        Provider order that holds the files and the sending data.
 * @param string $documentType 'invoice' or 'credit_note'.
 *
 * @return bool
 */
function isDocumentSent($order, string $documentType): bool
{
    if (! is_object($order) || ! method_exists($order, 'get_meta')) {
        return false;
    }

    foreach (documentChannelUuidMetaKeys($documentType) as $uuidMetaKey) {
        if (canMarkInvoiceSentWithUuid($order->get_meta($uuidMetaKey))) {
            return true;
        }
    }

    if ('credit_note' !== $documentType) {
        return method_exists($order, 'get_invoice_sent') && 'sent' === (string)$order->get_invoice_sent();
    }

    $refunds = method_exists($order, 'get_refunds') ? $order->get_refunds() : [];
    foreach (is_array($refunds) ? $refunds : [] as $refund) {
        if (! is_object($refund)) {
            continue;
        }

        // The provider refunds read the flag themselves, a WooCommerce refund only has its meta.
        $sent = method_exists($refund, 'get_invoice_sent')
            ? $refund->get_invoice_sent()
            : (method_exists($refund, 'get_meta') ? $refund->get_meta('_invoice_sent') : '');
        if ('sent' === (string)$sent) {
            return true;
        }

        // Some channels keep the UUID of a credit note on the refund itself, not on the order.
        if (method_exists($refund, 'get_meta')) {
            foreach (documentChannelUuidMetaKeys($documentType) as $uuidMetaKey) {
                if (canMarkInvoiceSentWithUuid($refund->get_meta($uuidMetaKey))) {
                    return true;
                }
            }
        }
    }

    return false;
}

/**
 * Delete the cached files of the documents of an order that were not sent yet, the ones of a sent document stay (#387).
 *
 * For the save of the order in the admin: nothing left the shop for a document not sent, so its files are rebuilt
 * from the data the order has now, with or without a change of the fiscal data. A sent document keeps its files;
 * to build them again the document has to be undone.
 *
 * @param mixed $order Provider order that holds the files.
 *
 * @return array<string,mixed> Same shape as clearCachedDocumentAttachmentCache().
 */
function clearUnsentDocumentAttachmentCache($order): array
{
    $result = [
        'deleted_files'     => 0,
        'deleted_meta'      => 0,
        'deleted_meta_keys' => [],
    ];

    foreach (['invoice', 'credit_note'] as $documentType) {
        if (isDocumentSent($order, $documentType)) {
            continue;
        }

        $cleared                     = clearCachedDocumentAttachmentCache($order, false, $documentType);
        $result['deleted_files']    += $cleared['deleted_files'];
        $result['deleted_meta']     += $cleared['deleted_meta'];
        $result['deleted_meta_keys'] = array_merge($result['deleted_meta_keys'], $cleared['deleted_meta_keys']);
    }

    // The files of a credit note live on its own refund, so the rule applies to each note on its own (#227): the note
    // not sent is built again, the one sent keeps its files.
    $refunds = is_object($order) && method_exists($order, 'get_refunds') ? $order->get_refunds() : [];
    foreach (is_array($refunds) ? $refunds : [] as $refund) {
        $refund = creditNoteDocumentOf($refund, $order);
        if (! creditNoteHasOwnRecord($refund) || isCreditNoteRefundSent($refund)) {
            continue;
        }

        $cleared                     = clearCachedDocumentAttachmentCache($refund, false, 'credit_note');
        $result['deleted_files']    += $cleared['deleted_files'];
        $result['deleted_meta']     += $cleared['deleted_meta'];
        $result['deleted_meta_keys'] = array_merge($result['deleted_meta_keys'], $cleared['deleted_meta_keys']);
    }

    return $result;
}

/**
 * A refund as the provider wraps it, so its meta can be deleted: WooCommerce's get_refunds() hands back raw refunds.
 *
 * @param mixed $refund A refund of the list of $order.
 * @param mixed $order  The order the refund belongs to.
 *
 * @return mixed The wrapped refund, or $refund itself when nothing can wrap it.
 */
function creditNoteDocumentOf($refund, $order)
{
    if (! is_object($refund) || method_exists($refund, 'delete_meta') || ! method_exists($refund, 'get_id')) {
        return $refund;
    }

    $provider = is_object($order) && method_exists($order, 'get_provider') ? (string)$order->get_provider() : '';
    if ('' === $provider) {
        return $refund;
    }

    $wrapped = OrderQuery::instance()->getProviderOrder((int)$refund->get_id(), $provider);

    return is_object($wrapped) ? $wrapped : $refund;
}

/**
 * Whether the credit note of one refund left the shop: marked as sent, or with the UUID of a channel (#227).
 *
 * @param mixed $refund Refund with its own record.
 *
 * @return bool
 */
function isCreditNoteRefundSent($refund): bool
{
    if (! is_object($refund) || ! method_exists($refund, 'get_meta')) {
        return false;
    }

    $sent = method_exists($refund, 'get_invoice_sent') ? $refund->get_invoice_sent() : $refund->get_meta('_invoice_sent');
    if ('sent' === (string)$sent) {
        return true;
    }

    foreach (documentChannelUuidMetaKeys('credit_note') as $uuidMetaKey) {
        if (canMarkInvoiceSentWithUuid($refund->get_meta($uuidMetaKey))) {
            return true;
        }
    }

    return false;
}

/**
 * Resolve the cached attachment meta definitions for the provided document.
 *
 * @param mixed       $order
 * @param bool        $includeRelated
 * @param string|null $documentType   'invoice' or 'credit_note': only the slots of that document, which wins over
 *                                    $includeRelated and over the type of $order.
 *
 * @return array<string,array<string,string>>
 */
function getCachedDocumentAttachmentDefinitions($order, bool $includeRelated = false, ?string $documentType = null): array
{
    $invoiceDefinitions = [
        'pop_invoice_file_xml' => [
            'document_type'  => 'invoice',
            'document_label' => __('Invoice', WC_EL_INV_TEXTDOMAIN),
            'format'         => 'xml',
            'format_label'   => __('XML', WC_EL_INV_TEXTDOMAIN),
        ],
        'pop_invoice_file_xml_stylized' => [
            'document_type'  => 'invoice',
            'document_label' => __('Invoice', WC_EL_INV_TEXTDOMAIN),
            'format'         => 'xml_stylized',
            'format_label'   => __('Stylized XML', WC_EL_INV_TEXTDOMAIN),
        ],
        'pop_invoice_file_pdf' => [
            'document_type'  => 'invoice',
            'document_label' => __('Invoice', WC_EL_INV_TEXTDOMAIN),
            'format'         => 'pdf',
            'format_label'   => __('PDF', WC_EL_INV_TEXTDOMAIN),
        ],
    ];
    $creditNoteDefinitions = [
        'pop_credit_note_file_xml' => [
            'document_type'  => 'credit_note',
            'document_label' => __('Credit Note', WC_EL_INV_TEXTDOMAIN),
            'format'         => 'xml',
            'format_label'   => __('XML', WC_EL_INV_TEXTDOMAIN),
        ],
        'pop_credit_note_file_xml_stylized' => [
            'document_type'  => 'credit_note',
            'document_label' => __('Credit Note', WC_EL_INV_TEXTDOMAIN),
            'format'         => 'xml_stylized',
            'format_label'   => __('Stylized XML', WC_EL_INV_TEXTDOMAIN),
        ],
        'pop_credit_note_file_pdf' => [
            'document_type'  => 'credit_note',
            'document_label' => __('Credit Note', WC_EL_INV_TEXTDOMAIN),
            'format'         => 'pdf',
            'format_label'   => __('PDF', WC_EL_INV_TEXTDOMAIN),
        ],
    ];
    if (packageShips('germany-bundle')) {
        // After the PDF of each document type, where the plugin always listed them.
        $invoiceDefinitions    += \WcElectronInvoice\GermanyBundle::attachmentDefinitions('invoice');
        $creditNoteDefinitions += \WcElectronInvoice\GermanyBundle::attachmentDefinitions('credit_note');
    }
    $allDefinitions = $invoiceDefinitions + $creditNoteDefinitions;

    if (in_array($documentType, ['invoice', 'credit_note'], true)) {
        return array_filter($allDefinitions, static function ($definition) use ($documentType) {
            return $definition['document_type'] === $documentType;
        });
    }

    if ($includeRelated) {
        return $allDefinitions;
    }

    $isRefund = is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund');
    if (! $isRefund && is_object($order) && method_exists($order, 'get_type')) {
        $isRefund = 'shop_order_refund' === (string)$order->get_type();
    }

    $targetDocumentType = $isRefund ? 'credit_note' : 'invoice';

    return array_filter($allDefinitions, static function ($definition) use ($targetDocumentType) {
        return $definition['document_type'] === $targetDocumentType;
    });
}

/**
 * xmlNoInCache
 *
 * @param     $order
 * @param int $counter
 *
 * @return int
 */
function xmlNoInCache($order, int $counter = 0): int
{
    $invoice_file = $order->get_meta('pop_invoice_file_xml');
    // The files of a credit note sit on its refund (or, for the notes of the previous schema, on the order).
    $credit_note_file = resolveCreditNoteFilesHolder($order)->get_meta('pop_credit_note_file_xml');

    $invoice_exists     = $invoice_file && file_exists(documentAbsolutePath($invoice_file));
    $credit_note_exists = $credit_note_file && file_exists(documentAbsolutePath($credit_note_file));

    if (! $invoice_exists && ! $credit_note_exists) {
        $counter++;
    }

    return $counter;
}

/**
 * getMimeType
 *
 * @param $full_path
 *
 * @return string
 */
function getMimeType($full_path): string
{
    $extension = strtolower(pathinfo($full_path, PATHINFO_EXTENSION));

    $mimeTypes = [
        'xml' => 'application/xml',
        'pdf' => 'application/pdf',
        'csv' => 'text/csv',
        'txt' => 'text/plain',
        'zip' => 'application/zip',
    ];

    if (isset($mimeTypes[$extension])) {
        return $mimeTypes[$extension];
    }

    if (function_exists('mime_content_type')) {
        return mime_content_type($full_path);
    }

    return 'application/octet-stream';
}

/**
 * isInternalRequest
 *
 * @return bool
 */
function isInternalRequest()
{
    return is_user_logged_in() || defined('DOING_CRON') || defined('DOING_AJAX') || defined('REST_REQUEST');
}

/**
 * Whether the request is Elementor's editor (the page being edited, or one of its AJAX calls).
 *
 * Asked to Elementor itself, which knows its own request shape (the editor page and its AJAX calls) and works it out
 * on demand, so the plugin does not read the request.
 *
 * @since 7.1.0
 *
 * @return bool
 */
function isElementorEditorRequest(): bool
{
    if (! class_exists('\\Elementor\\Plugin')) {
        return false;
    }

    $editor = \Elementor\Plugin::$instance->editor ?? null;

    return is_object($editor) && method_exists($editor, 'is_edit_mode') && (bool)$editor->is_edit_mode();
}

/**
 * popNoticeIfNginx
 *
 * @return void
 */
function popNoticeIfNginx()
{
    $is_wpe = function_exists('is_wpe') && is_wpe();

    if (isset($GLOBALS['is_nginx'])) {
        $is_nginx = (bool)$GLOBALS['is_nginx'];
    } else {
        $is_nginx = false;
        if (isset($_SERVER['SERVER_SOFTWARE'])) {
            $is_nginx = stripos(sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])), 'nginx') !== false;
        }
    }

    if ($is_wpe) {
        $is_nginx = true;
    }

    $is_nginx = apply_filters('wc_el_inv-is_nginx_server', $is_nginx);

    if ($is_nginx) {
        if (\WcElectronInvoice\Admin\AdminRoute::isOptionsPage() && 'invoice' === \WcElectronInvoice\Admin\AdminRoute::tab()) {
            echo '<div class="pop-notice notice-info">';
            echo sprintf(
                '<p>%s <strong>%s</strong> %s <a href="%s" target="_blank">%s</a></p>',
                wp_kses(popActionIcon('info'), popActionIconAllowedHtml()),
                esc_html__('You are using NGINX:', WC_EL_INV_TEXTDOMAIN),
                esc_html__('You can apply custom rewrite or protection rules directly in the server configuration file.',
                    WC_EL_INV_TEXTDOMAIN),
                esc_url(docsUrl('guides/configuration/generated-files-storage/')),
                esc_html__('Read the guide', WC_EL_INV_TEXTDOMAIN)
            );
            echo '</div>';
        }
    }
}

/**
 * sanMarinoSupport
 *
 * @param $customerType
 * @param $customerCountry
 *
 * @return object
 */
function sanMarinoSupport($customerType = null, $customerCountry = null): object
{
    $noViesCheck   = false;
    $shopSMCountry = get_option('wc_el_inv-general_store_sm_country', null);
    // The onboarding wizard (native and legacy) represents San Marino directly as
    // general_store_country = 'SM', an ISO 3166-1 alpha-2 value like any other - it never
    // sets the legacy general_store_sm_country flag, which predates that. Recognize both
    // so merchants onboarded before and after this change are treated consistently.
    // Reads the raw option directly (not GeneralFields::getGeneralInvoiceOptionCountryState()
    // or Integrations::getNormalizedShopCountry(), which both call back into this very
    // function to resolve San Marino - going through either here is infinite recursion).
    $rawShopCountry = strtoupper(trim((string)get_option('wc_el_inv-general_store_country', '')));
    if ('yes' === $shopSMCountry
        || (defined('WC_EL_INV_SM_TEST') && WC_EL_INV_SM_TEST)
        || 'SM' === $rawShopCountry
    ) {
        $shopSMCountry = 'SM';
    }

    if (! $customerType && ! $customerCountry) {
        return (object)[
            'shopCountry'     => $shopSMCountry,
            'customerType'    => null,
            'customerCountry' => null,
            'nature'          => null,
            'refNormative'    => null,
            'noViesCheck'     => null,
        ];
    }

    if ('SM' === $shopSMCountry) {
        if ('private' === $customerType && 'IT' === $customerCountry) {
            $nature            = "N2.2";
            $refNormativeValue = "Fuori campo IVA";
            $noViesCheck       = true;
        } elseif (('company' === $customerType || 'freelance' === $customerType) && 'IT' === $customerCountry) {
            $nature            = "N3.3";
            $refNormativeValue = "Non imp. art. 71 D.P.R. 633/72";
            $noViesCheck       = true;
        }
    }

    return (object)[
        'shopCountry'     => $shopSMCountry,
        'customerType'    => $customerType,
        'customerCountry' => $customerCountry,
        'nature'          => $nature ?? '',
        'refNormative'    => $refNormativeValue ?? '',
        'noViesCheck'     => $noViesCheck,
    ];
}

/**
 * Link that dismisses an admin notice: the current page plus the dismiss flag, with a nonce for that flag.
 *
 * Dismissing writes an option or user meta, so a plain link that anyone could trick an administrator
 * into opening (an image on another site, say) would not do.
 *
 * @param string $flag The query argument that carries the dismiss action.
 *
 * @return string
 */
function noticeDismissUrl(string $flag): string
{
    return wp_nonce_url(add_query_arg($flag, '1'), 'wc_el_inv-' . $flag);
}

/**
 * Whether this request is a genuine click on a notice dismiss link made by noticeDismissUrl().
 *
 * @param string $flag The query argument that carries the dismiss action.
 *
 * @return bool
 */
function isNoticeDismissRequest(string $flag): bool
{
    if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'wc_el_inv-' . $flag)) {
        return false;
    }

    return isset($_GET[$flag])
        && current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability));
}

/**
 * Whether the customer's VAT number should be sent to VIES for the reverse charge mapping.
 *
 * VIES only knows EU VAT numbers, so a non-EU number is never checked: it would always fail
 * and only cost a remote call.
 *
 * @param string $country             Customer country (ISO 3166-1 alpha-2)
 * @param mixed  $customerInvoiceType 'private', 'company' or 'freelance'
 * @param mixed  $vatNumber           Customer VAT number
 *
 * @return bool
 */
function shouldCheckViesForReverseCharge($country, $customerInvoiceType, $vatNumber): bool
{
    return ! empty($vatNumber)
           && in_array($customerInvoiceType, ['company', 'freelance'], true)
           && in_array($country, GeneralFields::getEuCountries(), true);
}

/**
 * Build the reverse charge mapping type that names the nature / normative reference options
 * (`wc_el_inv-{type}_nature_code`, `wc_el_inv-{type}_normative_reference`).
 *
 * Available types are `ue_private`, `ue_company`, `ue_company_no_vies`, `extra_ue_private` and
 * `extra_ue_company`. The `_no_vies` variant exists only for EU companies whose VAT number failed
 * the VIES check: a non-EU customer can never be VIES validated, so it always uses the plain
 * `extra_ue_*` mapping.
 *
 * @param string    $country             Customer country (ISO 3166-1 alpha-2)
 * @param mixed     $customerInvoiceType 'private', 'company' or 'freelance'
 * @param bool|null $viesValid           VIES result, null when no VIES check was run
 *
 * @return string
 */
function reverseChargeMappingType($country, $customerInvoiceType, ?bool $viesValid = null): string
{
    $isEuCountry = in_array($country, GeneralFields::getEuCountries(), true);
    $prefix      = $isEuCountry ? 'ue_' : 'extra_ue_';
    $type        = in_array($customerInvoiceType, ['company', 'freelance'], true) ? 'company' : 'private';

    if ($isEuCountry && 'company' === $type && false === $viesValid) {
        $type .= '_no_vies';
    }

    return $prefix . $type;
}

/**
 * The nature code as a document carries it.
 *
 * The nature selector keys carry a numeric suffix that only tells which legal reference is paired with the
 * code ("N3.1_1": code N3.1, first reference). The suffix is not part of the code and a document that carries it
 * is rejected, so it is dropped here. The match is strict (the "N", one digit from 1 to 7, an optional second
 * level, an underscore and digits): any other value, such as a code without suffix, a free text or an empty
 * string, comes back identical.
 *
 * @param string $nature Nature as saved on the order or in the settings
 *
 * @return string
 */
function normalizeNatureCode(string $nature): string
{
    if (1 === preg_match('/^(N[1-7](?:\.[0-9])?)_[0-9]+$/', $nature, $matches)) {
        return $matches[1];
    }

    return $nature;
}

/**
 * popReviewNoticeInit
 *
 * @return void
 */
function popReviewNoticeInit()
{
    $uidOption = (int)get_option('pop_account_user_id', false);
    if (! $uidOption) {
        return;
    }

    $userID         = get_current_user_id();
    $shouldRedirect = false;

    // Set activation date if none exists
    if (! get_option('pop_review_activation_date')) {
        update_option('pop_review_activation_date', current_time('timestamp'));
    }

    // If the user clicked "Do not show again"
    if (isNoticeDismissRequest('pop_hide_review_notice_forever')) {
        update_user_meta($userID, 'pop_hide_review_notice_forever', 1);
        $shouldRedirect = true;
    }

    // If the user has temporarily dismissed the notice
    if (isNoticeDismissRequest('pop_dismiss_review_notice')) {
        update_user_meta($userID, 'pop_review_notice_dismissed_at', current_time('timestamp'));
        $shouldRedirect = true;
    }

    if ($shouldRedirect) {
        // Rebuilds the current URL without custom parameters
        $url = remove_query_arg(['pop_dismiss_review_notice', 'pop_hide_review_notice_forever', '_wpnonce']);
        wp_safe_redirect($url);
        exit;
    }
}

/**
 * popReviewNoticeDisplay
 *
 * @return void
 */
function popReviewNoticeDisplay()
{
    $isProd = (defined('WC_EL_INV_ENV') && WC_EL_INV_ENV === 'prod');

    $uidOption = (int)get_option('pop_account_user_id', false);
    if (! $uidOption) {
        return;
    }

    $userID = get_current_user_id();

    if (! \WcElectronInvoice\Admin\AdminRoute::isOptionsPage()) {
        return;
    }

    if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability)) && 'prod' == WC_EL_INV_ENV) {
        return;
    }

    $dismissedForever = (bool)get_user_meta($userID, 'pop_hide_review_notice_forever', true);
    if ($dismissedForever && 'prod' == WC_EL_INV_ENV) {
        return;
    }

    $activationTime = get_option('pop_review_activation_date');
    if (
        $isProd &&
        (
            ! $activationTime ||
            (time() - $activationTime) < 14 * DAY_IN_SECONDS
        )
    ) {
        return;
    }

    $dismissedAt = (int)get_user_meta($userID, 'pop_review_notice_dismissed_at', true);
    if (
        $isProd &&
        $dismissedAt &&
        (time() - $dismissedAt) < 30 * DAY_IN_SECONDS
    ) {
        return;
    }

    $dismissUrl     = noticeDismissUrl('pop_dismiss_review_notice');
    $hideForeverUrl = noticeDismissUrl('pop_hide_review_notice_forever');
    $licenseKey     = OptionPage::init()->getOptions('license_key') ?? null;

    ?>
    <div class="notice notice-info pop_reviews pop-notice pop-inline-notice is-dismissible">
        <div class="pop-inline-notice__text">
            <p>
                <strong>
                    <?php echo esc_html_x('Let others know what you think!', 'review notice', WC_EL_INV_TEXTDOMAIN); ?>
                </strong><br>
                <?php
                printf(
                    '%s <a href="%s" target="_blank" rel="noopener noreferrer">%s <span class="stars">
<span class="dashicons dashicons-star-filled"></span>
<span class="dashicons dashicons-star-filled"></span>
<span class="dashicons dashicons-star-filled"></span>
<span class="dashicons dashicons-star-filled"></span>
<span class="dashicons dashicons-star-filled"></span></span></a><br><small style="color: #666;"><i>%s</i></small>',
                    esc_html_x('Your review helps improve POP and guide others in choosing the right plugin.', 'review notice',
                        WC_EL_INV_TEXTDOMAIN),
                    esc_url(WC_EL_INV_API_DOMAIN . "?reviews=add&token={$licenseKey}"),
                    esc_html_x('Leave a 5-star review', 'review notice', WC_EL_INV_TEXTDOMAIN),
                    esc_html_x('Personalized link, used for statistical purposes only.', 'review notice', WC_EL_INV_TEXTDOMAIN),
                );
                ?>
            </p>
        </div>
        <div class="pop-inline-notice__actions">
            <a href="<?php echo esc_url($dismissUrl); ?>" class="button-primary">
                <?php echo esc_html_x('Remind me later', 'review notice', WC_EL_INV_TEXTDOMAIN); ?>
            </a>
            <a href="<?php echo esc_url($hideForeverUrl); ?>" class="button button-secondary">
                <?php echo esc_html_x('Don’t show again', 'review notice', WC_EL_INV_TEXTDOMAIN); ?>
            </a>
        </div>
    </div>

    <?php
}

/**
 * @return void
 */
function processFileBatch()
{
    if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)]);
        return;
    }

    $offset = isset( $_POST['offset'] ) && is_scalar( $_POST['offset'] ) ? (int) $_POST['offset'] : false;
    $limit  = isset( $_POST['limit'] ) && is_scalar( $_POST['limit'] ) ? (int) $_POST['limit'] : false;

    $storedTempData = get_option('temp_order_filtered');
    if (! $storedTempData) {
        wp_send_json_error(['message' => esc_html__('No data found.', WC_EL_INV_TEXTDOMAIN)]);
        return;
    }

    if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability)) &&
        ! current_user_can('manage_network')
    ) {
        wp_send_json_error(['message' => esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN)]);
        return;
    }

    bindRequestParams(['action' => 'processFileBatch']);

    if ($offset === 0) {
        delete_transient('pop_xml_files_created');
        delete_transient('wc_el_inv_xml_files_skipped');
        CreateXml::deleteTempXmlFiles(true);
        CreateXml::deleteTempZipFiles(true);
    }

    $batch            = array_slice($storedTempData, $offset, $limit);
    $generatedFiles   = [];
    $skippedDocuments = [];
    foreach ($batch as $xml) {
        $provider = '';
        $documentType = 'shop_order';
        $parentId = 0;
        if (is_object($xml)) {
            $provider = $xml->provider ?? $xml->order_provider ?? '';
            $documentType = $xml->document_type ?? $xml->order_type ?? 'shop_order';
            $parentId = isset($xml->parent_id) ? (int)$xml->parent_id : 0;
        } elseif (is_array($xml)) {
            $provider = $xml['provider'] ?? $xml['order_provider'] ?? '';
            $documentType = $xml['document_type'] ?? $xml['order_type'] ?? 'shop_order';
            $parentId = isset($xml['parent_id']) ? (int)$xml['parent_id'] : 0;
        }
        $provider = $provider ?: 'woocommerce';
        $documentType = sanitize_key((string)$documentType);

        $order = resolveProviderDocument($xml->id, $provider, $documentType, $parentId);

        if (! $order) {
            continue;
        }

        if (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
            if (creditNoteHasOwnRecord($order)) {
                $filesHolder = resolveCreditNoteFilesHolder($order, $provider);
            } else {
                $filesHolder = resolveProviderDocument($order->get_parent_id(), $provider, 'shop_order', $order->get_parent_id());
            }
            if (! $filesHolder) {
                continue;
            }

            $invoice_file     = '';
            $credit_note_file = $filesHolder->get_meta('pop_credit_note_file_xml');
        } else {
            $invoice_file     = $order->get_meta('pop_invoice_file_xml');
            $credit_note_file = $order->get_meta('pop_credit_note_file_xml');
        }

        $invoice_path     = documentAbsolutePath($invoice_file);
        $credit_note_path = documentAbsolutePath($credit_note_file);

        $invoice_exists     = $invoice_file && file_exists($invoice_path);
        $credit_note_exists = $credit_note_file && file_exists($credit_note_path);

        log(sprintf(
            '[processFileBatch] order #%s type=%s | invoice_file=%s | invoice_exists=%s | credit_note_exists=%s',
            $xml->id ?? '?',
            $documentType,
            $invoice_file ?: '(none)',
            $invoice_exists ? 'YES' : 'NO',
            $credit_note_exists ? 'YES' : 'NO'
        ));

        // A file built before the merchant chose the nature of the lines without VAT goes through the builder (#532).
        if (packageShips('other-channels')) {
            $isRefundFile = 'shop_order_refund' === $documentType;
            if (\WcElectronInvoice\ItalianZeroRate::savedFileMayBeOutdated(
                (int)($isRefundFile ? $order->get_parent_id() : $order->get_id()),
                $isRefundFile ? (int)$order->get_id() : 0,
                $provider
            )) {
                $invoice_exists = $credit_note_exists = false;
            }
        }

        if ('shop_order_refund' === $documentType && $credit_note_exists) {
            log('[processFileBatch] → using cached credit note: ' . $credit_note_path);
            $generatedFiles[] = $credit_note_path;
        } elseif ('shop_order_refund' !== $documentType && $invoice_exists) {
            log('[processFileBatch] → using cached invoice: ' . $invoice_path);
            $generatedFiles[] = $invoice_path;
        } elseif ($credit_note_exists) {
            log('[processFileBatch] → using cached credit note fallback: ' . $credit_note_path);
            $generatedFiles[] = $credit_note_path;
        } else {
            log('[processFileBatch] → no cache, generating via singleOrderXmlData()');
            // Lightweight summaries in temp_order_filtered carry only list-view fields (id, total, dates, etc.).
            // createFromCloud() needs the full order data (billing, items, vat_number, sdi_type, …).
            // Re-build via BuildXml::singleOrderXmlData(), which is the same path used for single-order XML.
            $orderProviderInterface = 'shop_order_refund' === $documentType
                ? '\WcElectronInvoice\Providers\OrderRefund'
                : '\WcElectronInvoice\Providers\Order';

            $builder = new \WcElectronInvoice\Xml\BuildXml();
            $builder->singleOrderXmlData($order, $orderProviderInterface);
            $xmlLoop = $builder->getXmlData();

            if (empty($xmlLoop)) {
                continue;
            }

            $data             = new CreateXml(new \SimpleXMLElement(
                '<?xml version="1.0" encoding="UTF-8"?><xmlns:p:FatturaElettronica/>',
                LIBXML_NOERROR,
                false,
                'p',
                true
            ));
            try {
                $generatedFiles[] = $data->create($xmlLoop);
            } catch (\WcElectronInvoice\Xml\CreditNoteNotSupportedException $e) {
                log('POP [processFileBatch] ' . $e->getMessage());
                $skippedDocuments[] = [
                    'id'       => (int)$order->get_id(),
                    'provider' => $provider,
                    'reason'   => \WcElectronInvoice\Xml\CreditNoteNotSupportedException::userMessage(),
                ];
            } catch (\WcElectronInvoice\Xml\DocumentBlockedException $e) {
                log('POP [processFileBatch] ' . $e->getMessage());
                $skippedDocuments[] = ['id' => (int)$order->get_id(), 'provider' => $provider, 'reason' => $e->getMessage()];
            } catch (\WcElectronInvoice\Xml\ProgressiveLockException $e) {
                // The document is left out of the archive and listed in a note inside it; the others go on (#454).
                log('POP [processFileBatch] ' . $e->getMessage());
                $skippedDocuments[] = ['id' => (int)$order->get_id(), 'provider' => $provider];
            }
        }
    }

    $existingFiles = get_transient('pop_xml_files_created') ?: [];
    $allFiles      = array_merge($existingFiles, $generatedFiles);
    set_transient('pop_xml_files_created', $allFiles, 60 * 30); // 30 minuti

    $allSkipped = array_merge(get_transient('wc_el_inv_xml_files_skipped') ?: [], $skippedDocuments);
    set_transient('wc_el_inv_xml_files_skipped', $allSkipped, 60 * 30);

    $done = ($offset + $limit) >= count($storedTempData);

    if ($done) {
        delete_transient('wc_el_inv_xml_files_skipped');
        if (empty($allFiles) && ! empty($allSkipped)) {
            $reason = (string)($allSkipped[0]['reason'] ?? '');
            wp_send_json_error([
                'message' => '' !== $reason ? $reason : \WcElectronInvoice\Xml\ProgressiveLockException::userMessage(),
                'code'    => '' !== $reason
                    ? \WcElectronInvoice\Xml\CreditNoteNotSupportedException::CODE
                    : \WcElectronInvoice\Xml\ProgressiveLockException::CODE,
                'skipped' => $allSkipped,
            ]);

            return;
        }
        $skippedNote = writeSkippedDocumentsNote($allSkipped);
        if ('' !== $skippedNote) {
            $allFiles[] = $skippedNote;
        }

        // File name
        $vatNumber   = preg_replace('/^' . preg_quote(GeneralFields::getGeneralInvoiceOptionCountryState(),
                '/') . '/',
            '', GeneralFields::getGeneralInvoiceOptionVatNumber()
        );
        $fileName    = GeneralFields::getGeneralInvoiceOptionCountryState() . $vatNumber;
        $zipFileName = "{$fileName}_" . gmdate('Y-m-d_h-i');

        $tempZipDir  = getSecureTempDir('zip');
        $zipFileName = "{$zipFileName}.zip";

        $zipCreated = CreateXml::createZip($allFiles, $tempZipDir . $zipFileName);

        if ($zipCreated) {
            delete_transient('xml_batch_data');
            delete_transient('xml_files_created');

            wp_send_json_success([
                'done'      => true,
                'current'   => $offset + $limit,
                'all_files' => $allFiles,
                'skipped'   => $allSkipped,
                'zip_url'   => add_query_arg([
                    'action' => 'wc_el_inv_download_temp_zip',
                    'file'   => rawurlencode($zipFileName),
                    'nonce'  => wp_create_nonce('wc_el_inv_ajax-ajax_nonce'),
                ], admin_url('admin-ajax.php')),
            ]);
        } else {
            wp_send_json_error(['message' => esc_html__('Error: ZIP file not created.', WC_EL_INV_TEXTDOMAIN)]);
        }
    } else {
        wp_send_json_success([
            'done'          => false,
            'current'       => $offset + $limit,
            'current_files' => $allFiles,
            'total'         => count($storedTempData), // aggiungi questo
        ]);
    }
}

/**
 * Resolves a requested temp-zip filename to a safe absolute path inside the
 * protected zip temp dir, or false if the name is empty, not a .zip, or would
 * resolve outside that directory (path traversal via basename()/realpath()
 * containment, defense in depth even though sanitize_file_name()+basename()
 * already strip path separators).
 *
 * @param string $requestedFile
 *
 * @return string|false
 */
function resolveTempZipDownloadPath($requestedFile)
{
    $fileName = sanitize_file_name(basename((string)$requestedFile));
    if (! $fileName || 'zip' !== strtolower(pathinfo($fileName, PATHINFO_EXTENSION))) {
        return false;
    }

    $tempZipDir = getSecureTempDir('zip');
    $realDir    = realpath($tempZipDir);
    $realFile   = realpath($tempZipDir . $fileName);

    if (! $realDir || ! $realFile || 0 !== strpos($realFile, $realDir)) {
        return false;
    }

    return $realFile;
}

/**
 * Ajax handler: streams a ZIP built by processFileBatch() from the protected temp
 * storage, then deletes it. Replaces the old wp_safe_redirect()/zip_url to a public,
 * plugin-relative URL - the file now lives under wp_upload_dir() behind an .htaccess
 * deny-all, so the browser must go through this authenticated endpoint to fetch it.
 *
 * @return void
 */
function downloadTempZip()
{
    if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
        sendDocumentPageHeaders();
        wp_die(esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN), 'Access denied', ['response' => 403]);
    }

    if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability)) &&
        ! current_user_can('manage_network')
    ) {
        sendDocumentPageHeaders();
        wp_die(esc_html__('Forbidden.', WC_EL_INV_TEXTDOMAIN), 'Access denied', ['response' => 403]);
    }

    $requestedFile = isset( $_GET['file'] ) && is_scalar( $_GET['file'] ) ? sanitize_text_field( wp_unslash( $_GET['file'] ) ) : false;
    $realFile      = resolveTempZipDownloadPath($requestedFile);

    if (! $realFile) {
        sendDocumentPageHeaders();
        wp_die(esc_html__('Invalid file request.', WC_EL_INV_TEXTDOMAIN), 'Access denied', ['response' => 403]);
    }

    if (! streamFileForDownload($realFile, basename($realFile), 'application/zip')) {
        sendDocumentPageHeaders();
        wp_die(esc_html__('File not found.', WC_EL_INV_TEXTDOMAIN), 'Not found', ['response' => 404]);
    }

    // Not deleted after streaming: kept around, same as the previous zip_url-to-public-URL
    // behavior, so the "Last Download" admin convenience link (XmlOrdersList.php) and a
    // re-click on the same link still find it; deleteTempZipFiles() (wp_loaded, gated by
    // the same capability) is still the actual cleanup path, same as before this fix.
    exit;
}

/**
 * isWcBlockCheckoutPage
 *
 * @return bool
 */
function isWcBlockCheckoutPage()
{
    if (! function_exists('has_block')) {
        return false;
    }

    global $post;

    if (! $post instanceof \WP_Post) {
        return false;
    }

    return has_block('woocommerce/checkout', $post->ID);
}

/**
 * isStoreApiRequest
 *
 * @return bool
 */
function isStoreApiRequest()
{
    static $result;
    if (null !== $result) {
        return $result;
    }

    $result = false;

    if (defined('REST_REQUEST') && REST_REQUEST) {
        if (isset($GLOBALS['wp']->query_vars['rest_route'])) {
            $rest_route = (string)$GLOBALS['wp']->query_vars['rest_route'];
            if (false !== strpos($rest_route, 'wc/store')) {
                $result = true;
            }
        }

        if (! $result && ! empty($_SERVER['REQUEST_URI'])) {
            $uri = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));
            if (false !== strpos($uri, '/wc/store/') || false !== strpos($uri, '/wc/store')) {
                $result = true;
            }
        }
    }

    return (bool)apply_filters('wc_el_inv-is_store_api_request', $result);
}

/**
 * pmProViesCheck
 *
 * @return void
 */
function popCheckoutViesCheck()
{
    // A native wp_ajax_/wp_ajax_nopriv_ action (inc/wc/filters.php), not a WooCommerce-verified
    // hook: unlike InvoiceFields' checkout-hook handlers, nothing else checks a nonce before this
    // runs, so a forged cross-site request could zero out the current session's VAT/tax via
    // WC()->customer. The same general-purpose nonce already localized as
    // wc_el_inv_invoice.ajax_nonce (assets/js/invoiceFields.js) is now sent and checked here.
    if (! check_ajax_referer('wc_el_inv_ajax-ajax_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => esc_html__('Unauthorized.', WC_EL_INV_TEXTDOMAIN)]);

        return;
    }

    $customerInvoiceType = trim(sanitize(( isset( $_POST['invoice_type'] ) && is_scalar( $_POST['invoice_type'] ) ? sanitize_text_field( wp_unslash( $_POST['invoice_type'] ) ) : false ))) ?: null;
    $customerChoiceType  = trim(sanitize(( isset( $_POST['choice_type'] ) && is_scalar( $_POST['choice_type'] ) ? sanitize_key( wp_unslash( $_POST['choice_type'] ) ) : false ))) ?: null;
    $taxCode             = trim(sanitize(( isset( $_POST['tax_code'] ) && is_scalar( $_POST['tax_code'] ) ? sanitize_text_field( wp_unslash( $_POST['tax_code'] ) ) : false ))) ?: null;
    $vatNumber           = trim(sanitize(( isset( $_POST['vat_number'] ) && is_scalar( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : false ))) ?: null;
    $country             = trim(sanitize(( isset( $_POST['country'] ) && is_scalar( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : false ))) ?: null;

    // Reset exemption up front for every early-return path below (option
    // off, same-country, receipt, missing data): only the successful VIES
    // validation further down re-sets it to true. Without this, clearing an
    // already-validated VAT number hit the "missing data" branch and left
    // the customer flagged exempt from an earlier check, so tax stayed
    // removed instead of coming back.
    if (function_exists('WC') && WC()->customer) {
        WC()->customer->set_is_vat_exempt(false);
    }

    if ('yes' !== \WcElectronInvoice\WooCommerce\Fields\TaxFields::getViesCheck()) {
        wp_send_json_success([
            'message'       => null,
            'vies'          => 'not_necessary',
            'log_message'   => esc_html__('Vies control not necessary', WC_EL_INV_TEXTDOMAIN),
            'update_totals' => true,
        ]);
    }

    // Vies validation only occurs when the customer's country is
    // different from the seller's country e.g. (FR customer, IT seller)
    if (\WcElectronInvoice\WooCommerce\Fields\GeneralFields::getGeneralInvoiceOptionCountryState() === $country) {
        wp_send_json_success([
            'message'       => null,
            'vies'          => 'not_necessary',
            'log_message'   => esc_html__('Vies control not necessary', WC_EL_INV_TEXTDOMAIN),
            'update_totals' => true,
        ]);
    }

    if ('receipt' === $customerChoiceType) {
        wp_send_json_success([
            'message'       => null,
            'vies'          => 'not_necessary',
            'log_message'   => esc_html__('Vies control not necessary', WC_EL_INV_TEXTDOMAIN),
            'update_totals' => true,
        ]);
    }

    if ('private' !== $customerInvoiceType && empty($vatNumber) || empty($country)) {
        wp_send_json_error([
            'message'       => esc_html__('Missing data for VAT verification.', WC_EL_INV_TEXTDOMAIN),
            'vies'          => 'error_missing_data',
            'update_totals' => true,
        ]);
    }

    $vatCode = normalizeVatForVies($vatNumber, $country);

    // Retry count
    $retryCacheKey = 'wc_el_inv-vies_' . $country . '_' . $vatCode . '_retries';
    $retryCount    = (int)get_transient($retryCacheKey);

    try {
        $valid = InvoiceFields::viesCheck($vatCode, $country);

        if ($valid) {
            WC()->customer->set_is_vat_exempt(true);
            wp_send_json_success([
                'message'       => esc_html__('VAT valid for VIES', WC_EL_INV_TEXTDOMAIN),
                'vies'          => $valid,
                'country'       => $country,
                'vat_code'      => $vatCode,
                'retry_count'   => $retryCount,
                'update_totals' => false,
                // it is not necessary as the removal of taxes already causes a change in the data
            ]);
        } else {
            WC()->customer->set_is_vat_exempt(false);

            // viesCheck() also returns false when the VIES service itself
            // rejected the request (blocked, member state unavailable, too
            // many concurrent requests, ...) instead of actually validating
            // it as invalid. Surface that specific, accurate reason when one
            // was recorded, instead of always claiming the VAT is invalid.
            $viesException = get_transient('wc_el_inv-vies_exception_' . $country . '_' . $vatCode);
            $message       = (is_object($viesException) && ! empty($viesException->message_string))
                ? esc_html($viesException->message_string)
                : esc_html__('The VAT number entered is not valid for VIES', WC_EL_INV_TEXTDOMAIN);

            wp_send_json_error([
                'message'       => $message,
                'vies'          => $valid,
                'country'       => $country,
                'vat_code'      => $vatCode,
                'retry_count'   => $retryCount,
                'update_totals' => true,
            ]);
        }
    } catch (\Exception $e) {
        wp_send_json_error([
            'message'       => esc_html__('Error during VIES verification: ', WC_EL_INV_TEXTDOMAIN) . $e->getMessage(),
            'vies'          => 'error_data',
            'country'       => $country,
            'vat_code'      => $vatCode,
            'retry_count'   => $retryCount,
            'update_totals' => true,
        ]);
    }
}

/**
 * Normalize VIES member state code when VIES expects a non-ISO prefix.
 *
 * @param string|null $country
 *
 * @return string
 */
function normalizeViesCountryCode($country = null)
{
    $countryCode = strtoupper((string)$country);
    $countryCode = preg_replace('/[^A-Z]/', '', $countryCode);

    if ('GR' === $countryCode) {
        return 'EL';
    }

    return (string)$countryCode;
}

/**
 * Normalize VAT number for VIES checks (IT + EU).
 *
 * Keeps only alphanumeric characters, uppercases letters,
 * and removes an optional leading country prefix when present.
 *
 * @param string|null $vatNumber
 * @param string|null $country
 *
 * @return string
 */
function normalizeVatForVies($vatNumber, $country = null)
{
    $vatCode = strtoupper((string)$vatNumber);
    $vatCode = preg_replace('/[^A-Z0-9]/', '', $vatCode);

    $countryCode = normalizeViesCountryCode($country);

    if (! empty($countryCode) && 0 === strpos($vatCode, $countryCode)) {
        $vatCode = substr($vatCode, strlen($countryCode));
    }

    return (string)$vatCode;
}

/**
 * Translate an invoice-type label (e.g. the "Private"/"Company"/"Freelance" options of the
 * customer type select).
 *
 * The label can be typed by the admin (billing_invoice_type_list option), so it is not a
 * fixed msgid and cannot be handed to a gettext function as a variable. The standard labels
 * are listed here as literal strings, so they keep resolving to the plugin's translations
 * (and stay extractable by the translation tools); any custom label is returned as typed.
 *
 * @param string $label
 *
 * @return string
 */
function translateInvoiceTypeLabel($label): string
{
    $label = (string)$label;

    $translatable = array(
        'Private'   => __('Private', WC_EL_INV_TEXTDOMAIN),
        'Company'   => __('Company', WC_EL_INV_TEXTDOMAIN),
        'Freelance' => __('Freelance', WC_EL_INV_TEXTDOMAIN),
    );

    return $translatable[$label] ?? $label;
}

/**
 * Print the "Contact us" link shown on the admin settings page.
 *
 * A plain link to the support ticket page: it loads nothing from a third party and sends nothing
 * until the user follows it.
 *
 * @return void
 */
function printContactUsLink(): void
{
    $url = apply_filters('wc_el_inv-contact_us_url', 'https://popapi.io/ticket-support/');

    printf(
        '<a class="wc_el_inv-contact-us" href="%1$s" target="_blank" rel="noopener noreferrer"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span><span>%2$s</span></a>',
        esc_url((string) $url),
        esc_html__('Contact us', WC_EL_INV_TEXTDOMAIN)
    );
}

/**
 * Whether the current admin screen is one where POP's own admin styles and scripts are needed.
 *
 * They are loaded only there, so they never restyle or slow down unrelated admin screens: POP's
 * pages, the WooCommerce order and product screens, user profiles, the plugins list (deactivation
 * survey), WooCommerce settings and the membership plugins POP integrates with (PMPro, Paid Member
 * Subscriptions). Unknown or missing screen information keeps the assets, so nothing is lost by mistake.
 *
 * @since 7.1.0
 *
 * @param \WP_Screen|object|null $screen Screen to test; null reads the current screen.
 *
 * @return bool
 */
function isPopAdminScreen($screen = null): bool
{
    if (null === $screen && function_exists('get_current_screen')) {
        $screen = get_current_screen();
    }

    if (! is_object($screen) || ! isset($screen->id)) {
        return true;
    }

    $id       = (string)$screen->id;
    $postType = isset($screen->post_type) ? (string)$screen->post_type : '';

    $isPopScreen = false !== strpos($id, 'wc_el_inv')
        || in_array($postType, ['shop_order', 'shop_order_refund', 'product'], true)
        || 0 === strpos($id, 'woocommerce_page_wc-orders')
        || in_array($id, ['woocommerce_page_wc-settings', 'plugins', 'profile', 'user-edit'], true)
        || false !== strpos($id, 'pmpro')
        || false !== strpos($id, 'pms-')
        || false !== strpos($id, 'paid-member');

    /**
     * Filter whether POP's admin styles and scripts load on a screen.
     *
     * @param bool   $isPopScreen Whether the screen needs them.
     * @param object $screen      The current screen.
     */
    return (bool)apply_filters('wc_el_inv-is_admin_screen', $isPopScreen, $screen);
}

/**
 * Base directory where POP stores the documents it generates (inside the WordPress uploads directory).
 *
 * @since 7.1.0
 *
 * @return string Normalized absolute path, without trailing slash.
 */
function documentStorageBaseDir(): string
{
    $uploads = wp_upload_dir(null, false);

    return untrailingslashit(wp_normalize_path((string)($uploads['basedir'] ?? '')));
}

/**
 * Absolute path of a stored document.
 *
 * Stored paths end in "pop-xml/2026/09/file.xml" (also pop-pdf, pop-ubl, pop-ksef, and the folder of a package that
 * saves one more kind of document, see GermanyBundle::STORAGE_KIND). Documents
 * saved by older versions carry a "wp-content/uploads/" prefix that only held when the uploads directory
 * sat in wp-content: whatever comes before the "pop-*" folder is ignored, so both forms resolve inside the
 * real uploads directory.
 *
 * @since 7.1.0
 *
 * @param string|null $storedPath Path as saved in the order meta.
 *
 * @return string Absolute path, or an empty string when there is nothing stored.
 */
function documentAbsolutePath($storedPath): string
{
    $stored = ltrim(wp_normalize_path((string)$storedPath), '/');
    if ('' === $stored) {
        return '';
    }

    $folders = ['ubl', 'xml', 'ksef', 'pdf'];
    if (packageShips('germany-bundle')) {
        $folders[] = \WcElectronInvoice\GermanyBundle::STORAGE_KIND;
    }
    if (preg_match('#(?:^|/)(pop-(?:' . implode('|', $folders) . ')/.+)$#', $stored, $matches)) {
        $stored = $matches[1];
    }

    return documentStorageBaseDir() . '/' . $stored;
}

/**
 * Path to save in the order meta for a document: relative to the uploads directory.
 *
 * @since 7.1.0
 *
 * @param string $absolutePath Absolute path of the file or folder.
 *
 * @return string
 */
function documentRelativePath($absolutePath): string
{
    $absolute = wp_normalize_path((string)$absolutePath);
    $base     = documentStorageBaseDir() . '/';

    return 0 === strpos($absolute, $base) ? substr($absolute, strlen($base)) : ltrim($absolute, '/');
}

/**
 * Folder of one document inside the month folder of the stored files, with trailing slash ("woocommerce-123/").
 *
 * The file of a document keeps the name sent to the channel (the SdI checks it), so two documents with the same name
 * must not share a folder: the last one saved would overwrite the other and a download would give the file of another
 * order (#454). Provider and id of the record that holds the files tell the documents apart (WooCommerce, PMPro and
 * PMS ids can be the same number). Files saved before keep their stored path.
 *
 * @param mixed  $order    Record that holds the files of the document.
 * @param string $provider Provider of the record.
 *
 * @return string Empty string when the record has no id.
 */
function documentStorageFolder($order, $provider): string
{
    $id = is_object($order) && method_exists($order, 'get_id') ? (int)$order->get_id() : 0;
    if ($id < 1) {
        return '';
    }

    $provider = sanitize_key((string)$provider);

    return ('' !== $provider ? $provider : 'woocommerce') . '-' . $id . '/';
}

/**
 * Whether a file really is inside the documents storage (symlinks and ".." resolved).
 *
 * @since 7.1.0
 *
 * @param string $path Absolute path.
 *
 * @return bool
 */
function isInsideDocumentStorage($path): bool
{
    $real = realpath((string)$path);
    $base = realpath(documentStorageBaseDir());

    return false !== $real && false !== $base && 0 === strpos(wp_normalize_path($real), trailingslashit(wp_normalize_path($base)));
}
