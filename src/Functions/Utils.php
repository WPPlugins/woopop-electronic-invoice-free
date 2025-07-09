<?php
/**
 * Utils.php
 *
 * @since      1.0.0
 * @package    ${NAMESPACE}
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
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\Sanitize\Arrays;
use WcElectronInvoice\Sanitize\Text;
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
 * Strip Content
 *
 * @param      $string
 * @param bool $removeBreaks
 *
 * @return null|string|string[]
 * @since 1.0.0
 *
 */
function stripTags($string, $removeBreaks = false, $preserveDashes = false)
{
    // Strip tags
    $string = strip_tags($string);
    // UTF8 string conversion.
    $string = html_entity_decode($string, ENT_COMPAT, 'UTF-8');
    $string = mb_convert_encoding($string, 'UTF-8', 'auto');
    // Replace Multiple spaces with single space
    $string = preg_replace('/ +/', ' ', $string);
    // Strip shortcode
    $string = rtrim(strip_shortcodes($string), "\n\t\r");
    // Strip images.
    $string = preg_replace('/<img[^>]+\>/i', '', $string);
    // Strip div.
    $string = preg_replace("/<div>(.*?)<\/div>/", "$1", $string);
    // Strip scripts.
    $string = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $string);
    // Convert € symbol
    $string = str_replace('€', 'EUR', $string);
    // Convert & symbol
    $string = str_replace('&', 'E', $string);
    $string = str_replace('#', '[HASH-TAG]', $string);
    // Remove illegal charset
    $string = str_replace(array('<', '>', '"', "'", "`", "´", "“", "”", "’"), ' ', $string);
    // Convert dash
    if (! $preserveDashes && ! filter_var($string, FILTER_VALIDATE_EMAIL)) {
        $string = str_replace(array('-', '–', '_'), ' ', $string);
    }
    // Convert per cent
    $string = str_replace('%', '[PERCENT]', $string);
    // Convert accents
    $unwantedArray = array(
        'Š' => 'S',
        'š' => 's',
        'Ž' => 'Z',
        'ž' => 'z',
        'À' => 'A',
        'Á' => 'A',
        'Â' => 'A',
        'Ã' => 'A',
        'Ä' => 'A',
        'Å' => 'A',
        'Æ' => 'A',
        'Ç' => 'C',
        'È' => 'E',
        'É' => 'E',
        'Ê' => 'E',
        'Ë' => 'E',
        'Ì' => 'I',
        'Í' => 'I',
        'Î' => 'I',
        'Ï' => 'I',
        'Ñ' => 'N',
        'Ò' => 'O',
        'Ó' => 'O',
        'Ô' => 'O',
        'Õ' => 'O',
        'Ö' => 'O',
        'Ø' => 'O',
        'Ù' => 'U',
        'Ú' => 'U',
        'Û' => 'U',
        'Ü' => 'U',
        'Ý' => 'Y',
        'Þ' => 'B',
        'ß' => 'Ss',
        'à' => 'a',
        'á' => 'a',
        'â' => 'a',
        'ã' => 'a',
        'ä' => 'a',
        'å' => 'a',
        'æ' => 'a',
        'ç' => 'c',
        'è' => 'e',
        'é' => 'e',
        'ê' => 'e',
        'ë' => 'e',
        'ì' => 'i',
        'í' => 'i',
        'î' => 'i',
        'ï' => 'i',
        'ð' => 'o',
        'ñ' => 'n',
        'ò' => 'o',
        'ó' => 'o',
        'ô' => 'o',
        'õ' => 'o',
        'ö' => 'o',
        'ø' => 'o',
        'ù' => 'u',
        'ú' => 'u',
        'û' => 'u',
        'ü' => 'u',
        'ý' => 'y',
        'þ' => 'b',
        'ÿ' => 'y',
    );
    $string        = strtr($string, $unwantedArray);
    // Normalize string
    $string = preg_replace("/[^A-Za-z0-9.]]/u", ' ', $string);
    // Remove emoji
    $string = removeEmoji($string);

    // Remove breaks
    if ($removeBreaks) {
        $string = preg_replace('/\s+/', ' ', $string);
        $string = preg_replace('/[\r\n\t ]+/', ' ', $string);
    }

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
    } elseif (is_int($input)) {
        try {
            return $input;
        } catch (\Exception $e) {
            echo esc_html__('Input is not a int value: ', WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage()) . "\n";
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
    $lang   = '';
    $locale = substr(get_locale(), 0, -3);

    if ($locale) {
        $lang = $locale;
    }

    if (isWpmlActive() && defined('ICL_LANGUAGE_CODE') && ! empty(ICL_LANGUAGE_CODE)) {
        $lang = ICL_LANGUAGE_CODE;
    }

    return $lang;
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

    return $default;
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

    $message .= '<p>' . $messageText . '</p>';
    $message .= '</div>';

    if ($hook) {
        add_action($hook, function () use ($message, $type, $notice_class) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo $message;
        });
    } else {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $message;
    }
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
        $message = sprintf('<b>%s</b><br>%s', esc_html__(
            'POP – Electronic Invoices & Legal Documents Generator for eCommerce (ex-POP)',
            WC_EL_INV_TEXTDOMAIN
        ), esc_html__(
            'Warning: there is no active provider, the plugin needs a provider to work.',
            WC_EL_INV_TEXTDOMAIN
        ));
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

    $parse = ! empty($_SERVER) ? parse_url($_SERVER['REQUEST_URI']) : array();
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

    $required = [
        get_option("wc_el_inv-general_store_country", false),
        get_option("wc_el_inv-general_store_your_name", false),
        get_option("wc_el_inv-general_store_your_surname", false),
        get_option("wc_el_inv-general_store_company_name", false),
        get_option("wc_el_inv-general_store_vat_number", false),
        get_option("wc_el_inv-general_store_tax_regime", false),
    ];

    if ('general' === $type &&
        (in_array(false, $required, true) && in_array('', $required, true))
    ) {
        return false;
    }

    if ('numeration' === $type) {
        if (class_exists('WooPoPToFattureInCloud\Plugin')) {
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
 * getN5RefNormative
 *
 * @param $get
 *
 * @return array|bool|mixed|string
 */
function getN5RefNormative()
{
    $default = "Escluso Art.74 ter D.P.R. 633/72";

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
            'errors'     => ['error' => 'param string is array', 'string' => print_r($string, true)],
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
 *
 * @info The request is finalized with an api call
 *
 * @return false|string
 */
function getXmlFromOrder($order)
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

    $order = OrderQuery::instance()->getProviderOrder($order->id, $order->provider);
    if (! $order) {
        return false;
    }

    $buildXml = new \WcElectronInvoice\Xml\BuildXml();
    $buildXml->singleOrderXmlData($order, $orderProviderClass);
    $createXml = new CreateXml(new \SimpleXMLElement(
            '<?xml version="1.0" encoding="UTF-8"?><xmlns:p:FatturaElettronica/>',
            LIBXML_NOERROR,
            false,
            'p',
            true)
    );

    $xml = $createXml->create($buildXml->xmlData);

    ob_start();
    // Create xml
    echo $xml;

    return ob_get_clean();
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
    if (! function_exists('WC_Payments_Multi_Currency')) {
        // return current amount.
        return (float)$amount;
    }

    if ('EUR' === $from) {
        // return current amount.
        return (float)$amount;
    }

    if (is_string($amount)) {
        $amount = (float)$amount;
    }

    try {
        // return currency conversion amount.
        return WC_Payments_Multi_Currency()->get_raw_conversion($amount, $to, $from);
    } catch (\WCPay\MultiCurrency\Exceptions\InvalidCurrencyException $ic) {
        log('\WCPay\MultiCurrency\Exceptions\InvalidCurrencyException: ' . $ic->getMessage());

        // return current amount.
        return (float)$amount;
    } catch (\WCPay\MultiCurrency\Exceptions\InvalidCurrencyRateException $ir) {
        log('\WCPay\MultiCurrency\Exceptions\InvalidCurrencyRateException: ' . $ir->getMessage());

        // return current amount.
        return (float)$amount;
    }
}

/**
 * Log
 *
 * @param $message
 */
function log($message)
{
    if (defined('WP_DEBUG') && WP_DEBUG) {
        $message = WC_EL_INV_NAME . "\n{$message}\n# ------------------------------------------- #\n";
        error_log($message);
    }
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
 * @param string $accept
 * @param string $location
 *
 * @return array
 */
function getSessionCookieArgs(string $accept = 'application/pdf', string $location = 'admin'): array
{
    $cookies = array();
    $args    = array();

    if ('front' === $location && 'application/pdf' === $accept) {
        foreach ($_COOKIE as $name => $value) {
            if (stripos($name, 'wordpress_logged_in') !== false || stripos($name, 'wp_woocommerce_session') !== false) {
                $cookies[] = new \WP_Http_Cookie(['name' => $name, 'value' => $value]);
            }
        }
    } else {
        foreach ($_COOKIE as $name => $value) {
            $cookies[] = new \WP_Http_Cookie(['name' => $name, 'value' => $value]);
        }
    }

    if (! empty($cookies)) {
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
 * getListKeyValue
 *
 * @param $list
 * @param $key_field
 * @param $value_field
 *
 * @return array
 */
function getListKeyValue($list, $key_field, $value_field)
{
    $result = [];
    if (is_array($list) && ! empty($list)) {
        foreach ($list as $item) {
            if (isset($item[$key_field]) && isset($item[$value_field])) {
                $result[$item[$key_field]] = $item[$value_field];
            }
        }
    }

    return $result;
}

/**
 * getActiveAddon
 *
 * @param $code
 * @param $data
 *
 * @return bool
 */
function getActiveAddon($code, $data)
{
    if ('dev' === WC_EL_INV_ENV) {
        return true;
    }

    if (! empty($code) && in_array($code, array_keys(Integrations::$addonListCode), true)) {
        if (array_key_exists($code, $data)) {
            return ($data[$code] === 'active');
        }
    }

    return false;
}

/**
 * POP notifications
 *
 * @return false|string|void
 */
function notifications()
{
    $transient_name = 'pop_admin_notifications';
    $data           = get_transient($transient_name);

    if ($data === false || 'dev' === WC_EL_INV_ENV) {
        $response = wp_remote_get(WC_EL_INV_POP_NOTIFICATIONS_JSON, ['timeout' => 3]);

        if (is_wp_error($response)) {
            return;
        }

        $responseCode = (int)wp_remote_retrieve_response_code($response);
        if (($responseCode < 200 || $responseCode >= 300)) {
            return;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($data)) {
            return;
        }

        set_transient($transient_name, $data, HOUR_IN_SECONDS * 12);
    }

    $data = array_filter($data);
    foreach ($data as $notification) {
        if (is_array($notification) &&
            isset($notification['name']) &&
            isset($notification['title']) &&
            ! empty($notification['show_if']) ||
            ! empty($notification['hide_if'])
        ) {
            switch ($notification['type']) {
                case 'general':
                default:
                    $type_class = 'notice-info';
                    break;
                case 'error':
                    $type_class = 'notice-error';
                    break;
            }

            $current_date = date('Y-m-d');
            $start_date   = $notification['starts'];
            $end_date     = $notification['ends'];

            if ($current_date < $start_date || $current_date > $end_date) {
                continue;
            }
            $conditions_met = true;
            if (! empty($notification['show_if'])) {
                $show_if = array_filter($notification['show_if']);
                foreach ($show_if as $key => $condition) {
                    if (! evaluateCondition([$key, ...$condition])) {
                        $conditions_met = false;
                        break;
                    }
                }
            }

            if (! empty($notification['hide_if'])) {
                $hide_if = array_filter($notification['hide_if']);
                foreach ($hide_if as $key => $condition) {
                    if (evaluateCondition([$key, ...$condition])) {
                        $conditions_met = false;
                        break;
                    }
                }
            }

            if (! $conditions_met) {
                continue;
            }

            $dismissable = $notification['dismissable'] ? 'is-dismissible' : '';
            $dashicon    = $notification['dashicon'] ? '<span class="dashicons dashicons-' . $notification['dashicon'] . '"></span>' : '';

            return sprintf('<div class="pop_notifications notice %s %s priority_%s %s"><h3>%s %s</h3>%s</div>',
                esc_attr($type_class),
                esc_attr($dismissable),
                esc_attr($notification['priority']),
                esc_html($notification['name']),
                $dashicon,
                esc_html($notification['title']),
                $notification['content'],
            );
        } else {
            return false;
        }
    }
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
    if (! apply_filters('pop_use_local_cache', true)) {
        return;
    }

    $objID     = isset($data['id']) ? intval($data['id']) : 0;
    $provider  = isset($data['order_provider']) ? sanitize_text_field($data['order_provider']) : '';
    $view      = isset($data['view']) && $data['view'];
    $save      = isset($data['save']) && $data['save'];
    $save_bulk = isset($data['save_bulk']) && $data['save_bulk'];

    // Get order obj
    $order = OrderQuery::instance()->getProviderOrder($objID, $provider);
    $type  = $order->get_type();
    if (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
        $order = OrderQuery::instance()->getProviderOrder($order->get_parent_id(), $provider);
    }

    $xml_invoice_file              = $order->get_meta('pop_invoice_file_xml') ?: null;
    $xml_credit_note_file          = $order->get_meta('pop_credit_note_file_xml') ?: null;
    $xml_invoice_file_stylized     = $order->get_meta('pop_invoice_file_xml_stylized') ?: null;
    $xml_credit_note_file_stylized = $order->get_meta('pop_credit_note_file_xml_stylized') ?: null;
    $pdf_invoice_file              = $order->get_meta('pop_invoice_file_pdf') ?: null;
    $pdf_credit_note_file          = $order->get_meta('pop_credit_note_file_pdf') ?: null;

    // If the XML or PDF file already exists, use its content or URL
    if ('xml' === $returnFile &&
        ($xml_invoice_file && file_exists(ABSPATH . $xml_invoice_file) ||
         $xml_credit_note_file && file_exists(ABSPATH . $xml_credit_note_file) ||
         $xml_invoice_file_stylized && file_exists(ABSPATH . $xml_invoice_file_stylized) ||
         $xml_credit_note_file_stylized && file_exists(ABSPATH . $xml_credit_note_file_stylized)
        )
    ) {
        $xml_path = null;

        if (false === $view && 'shop_order_refund' === $type) {
            $xml_path = $xml_credit_note_file;
        } elseif (false === $view && 'shop_order' === $type) {
            $xml_path = $xml_invoice_file;
        }
        if (true === $view && 'shop_order_refund' === $type) {
            $xml_path = $xml_credit_note_file_stylized;
        } elseif (true === $view && 'shop_order' === $type) {
            $xml_path = $xml_invoice_file_stylized;
        }

        if ($xml_path) {
            $full_path = ABSPATH . $xml_path;

            if (! file_exists($full_path)) {
                // I use return otherwise if I want to generate invoices via wp cli and it doesn't find the file it blocks the process
                return;
            }

            if (strpos(realpath($full_path), ABSPATH) !== 0) {
                // Se il percorso non è all'interno della cartella di WordPress, blocca l'accesso
                wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
            }

            $extension = pathinfo($full_path, PATHINFO_EXTENSION);
            $extension = strtolower($extension);
            if ($extension === 'xml') {
                $mimeType = getMimeType($full_path);
                if ($mimeType !== 'application/xml' && $mimeType !== 'text/xml') {
                    wp_die('File type mismatch', 'Access denied', ['response' => 403]);
                }
            } else {
                wp_die('File type not allowed', 'Access denied', ['response' => 403]);
            }

            if (! isInternalRequest()) {
                wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
            }

            // single Download file
            if (true === $save && false === $save_bulk) {
                if (file_exists($full_path)) {
                    header('Content-Type: application/octet-stream');
                    header('Content-Disposition: attachment; filename="' . sanitize_file_name(basename($full_path)) . '"');
                    header('Content-Length: ' . filesize($full_path));
                    readfile($full_path);
                    exit;
                }
            } elseif (false === $save_bulk) {
                // Single file redirect for view
                if (file_exists($full_path)) {
                    if (defined('DOING_CRON') && DOING_CRON || defined('DOING_AJAX') && DOING_AJAX) {
                        return file_get_contents($full_path);
                    } else {
                        $mime = getMimeType($full_path);
                        header("Content-Type: {$mime}");
                        header('Content-Disposition: inline; filename="' . sanitize_file_name(basename($full_path)) . '"');
                        readfile($full_path);
                        exit;
                    }
                }
            } else {
                // Return local file string
                return file_get_contents(ABSPATH . $xml_path);
            }
        }
    } elseif ('pdf' === $returnFile &&
              ($pdf_invoice_file && file_exists(ABSPATH . $pdf_invoice_file) ||
               $pdf_credit_note_file && file_exists(ABSPATH . $pdf_credit_note_file))
    ) {
        if ('shop_order_refund' === $type) {
            $pdf_path = $pdf_credit_note_file;
        } else {
            $pdf_path = $pdf_invoice_file;
        }
        if ($pdf_path) {
            $full_path = ABSPATH . $pdf_path;

            if (! file_exists($full_path)) {
                // I use return otherwise if I want to generate invoices via wp cli and it doesn't find the file it blocks the process
                return;
            }

            if (strpos(realpath($full_path), ABSPATH) !== 0) {
                // Se il percorso non è all'interno della cartella di WordPress, blocca l'accesso
                wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
            }

            $extension = pathinfo($full_path, PATHINFO_EXTENSION);
            $extension = strtolower($extension);
            if ($extension === 'pdf') {
                $mimeType = getMimeType($full_path);

                if ($mimeType !== 'application/pdf') {
                    wp_die('File type mismatch', 'Access denied', ['response' => 403]);
                }
            } else {
                wp_die('File type not allowed', 'Access denied', ['response' => 403]);
            }

            if (! isInternalRequest()) {
                wp_die('You do not have access to this file', 'Access denied', ['response' => 403]);
            }

            if (file_exists($full_path)) {
                $mime = getMimeType($full_path); // probabilmente application/pdf
                header("Content-Type: {$mime}");
                header('Content-Disposition: inline; filename="' . sanitize_file_name(basename($full_path)) . '"');
                readfile($full_path);
                exit;
            }
        }
    }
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
            $is_nginx = stripos($_SERVER['SERVER_SOFTWARE'], 'nginx') !== false;
        }
    }

    if ($is_wpe) {
        $is_nginx = true;
    }

    $is_nginx = apply_filters('pop_is_nginx_server', $is_nginx);

    if ($is_nginx) {
        $page = \WcElectronInvoice\Functions\filterInput($_GET, 'page');
        $tab  = \WcElectronInvoice\Functions\filterInput($_GET, 'tab', FILTER_UNSAFE_RAW);

        if ('wc_el_inv-options-page' === $page && 'invoice' === $tab) {
            echo '<div class="pop-notice notice-info">';
            echo sprintf(
                '<p><span class="dashicons dashicons-info"></span> <strong>%s</strong> %s <a href="%s" target="_blank">%s</a></p>',
                esc_html__('You are using NGINX:', WC_EL_INV_TEXTDOMAIN),
                esc_html__('You can apply custom rewrite or protection rules directly in the server configuration file.',
                    WC_EL_INV_TEXTDOMAIN),
                esc_url('https://help.popapi.io/protezione-file-xml-pdf-pop-wordpress-nginx-apache/'),
                esc_html__('Read the guide', WC_EL_INV_TEXTDOMAIN)
            );
            echo '</div>';
        }
    }
}
