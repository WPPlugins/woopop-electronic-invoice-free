<?php
/**
 * XmlListFilters.php
 *
 * @since      7.1.0
 * @package    WcElectronInvoice\Admin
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

namespace WcElectronInvoice\Admin;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}


/**
 * Class XmlListFilters
 *
 * The filters, search, sorting and status messages of the XML documents list (settings page, "xml" tab).
 *
 * They narrow which orders the current administrator sees and which message is shown. The list is reached through a
 * link of the plugin (the "xml" tab, see AdminRoute), the "Filter" and "Search" buttons build their address from that
 * link, and WP_List_Table builds its sorting and paging links from the address of the page, so the navigation nonce of
 * the tab travels with every filter. It is checked first, here: without a valid one no filter is applied and the list
 * shows every order, as it does when none is chosen. Nothing here changes data or authorizes anything; the actions of
 * the list (download, view, save, ZIP) are separate requests with their own nonce and capability. Every value is read
 * here, once, typed and sanitized, and nowhere else.
 *
 * @since  7.1.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class XmlListFilters
{
    /**
     * The arguments of the list, each read with the sanitization of its type.
     *
     * Missing filters are false, as the list code has always treated them; sorting and messages default to ''.
     * The date filters are timestamps (or the literal 'NaN' the datepicker script writes for an empty date): any
     * other value is ignored like a missing one.
     *
     * @since 7.1.0
     *
     * @return array{provider: mixed, state: mixed, type: mixed, sent: mixed, date_in: mixed, date_out: mixed,
     *     search: mixed, orderby: string, order: string, found_order: mixed, created_zip: mixed,
     *     disabled_view: mixed}
     */
    public static function read(): array
    {
        // The nonce functions are defined by WordPress after the plugins are loaded: asked before that, nothing is filtered.
        if (! function_exists('wp_verify_nonce')) {
            return self::unfiltered();
        }

        if ( ! isset( $_GET['_wc_el_inv_nav'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wc_el_inv_nav'] ) ), 'wc_el_inv-navigate' ) ) {
            return self::unfiltered();
        }

        return [
            'provider'      => ( isset( $_GET['filter_provider'] ) && is_scalar( $_GET['filter_provider'] ) ? sanitize_key( wp_unslash( $_GET['filter_provider'] ) ) : false ),
            'state'         => ( isset( $_GET['filter_state'] ) && is_scalar( $_GET['filter_state'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_state'] ) ) : false ),
            'type'          => ( isset( $_GET['filter_type'] ) && is_scalar( $_GET['filter_type'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_type'] ) ) : false ),
            'sent'          => ( isset( $_GET['filter_sent'] ) && is_scalar( $_GET['filter_sent'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_sent'] ) ) : false ),
            'date_in'       => self::timestamp( isset( $_GET['date_in'] ) && is_scalar( $_GET['date_in'] ) ? sanitize_text_field( wp_unslash( $_GET['date_in'] ) ) : false ),
            'date_out'      => self::timestamp( isset( $_GET['date_out'] ) && is_scalar( $_GET['date_out'] ) ? sanitize_text_field( wp_unslash( $_GET['date_out'] ) ) : false ),
            'search'        => ( isset( $_GET['order_search'] ) && is_scalar( $_GET['order_search'] ) ? filter_var( wp_unslash( $_GET['order_search'] ), FILTER_SANITIZE_NUMBER_INT ) : false ),
            'orderby'       => (string)( isset( $_GET['orderby'] ) && is_scalar( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '' ),
            'order'         => (string)( isset( $_GET['order'] ) && is_scalar( $_GET['order'] ) ? sanitize_key( wp_unslash( $_GET['order'] ) ) : '' ),
            'found_order'   => ( isset( $_GET['found_order'] ) && is_scalar( $_GET['found_order'] ) ? sanitize_text_field( wp_unslash( $_GET['found_order'] ) ) : false ),
            'created_zip'   => ( isset( $_GET['created_zip'] ) && is_scalar( $_GET['created_zip'] ) ? sanitize_text_field( wp_unslash( $_GET['created_zip'] ) ) : false ),
            'disabled_view' => ( isset( $_GET['disabled_view'] ) && is_scalar( $_GET['disabled_view'] ) ? sanitize_text_field( wp_unslash( $_GET['disabled_view'] ) ) : false ),
        ];
    }

    /**
     * A date filter of the list: a timestamp, or the literal 'NaN' that the datepicker script writes for an empty date.
     *
     * The list turns the value into a date with DateTime::setTimestamp(), which raises a TypeError on a string such as
     * "2026-10-01" typed by hand in the address. Anything that is not a plain number is false, as if the filter was
     * not there. The value keeps the string type the list has always received.
     *
     * @param mixed $value The value read from the address, already sanitized.
     *
     * @return string|false
     */
    private static function timestamp($value)
    {
        if ('NaN' === $value) {
            return $value;
        }

        // Up to 12 digits: far beyond any real date, and always within the range of an integer.
        return is_string($value) && 1 === preg_match('/^[0-9]{1,12}$/', $value) ? $value : false;
    }

    /**
     * The arguments of a list with no filter, no search, no sorting and no message.
     *
     * @since 7.2.0
     *
     * @return array<string,mixed>
     */
    private static function unfiltered(): array
    {
        return [
            'provider'      => false,
            'state'         => false,
            'type'          => false,
            'sent'          => false,
            'date_in'       => false,
            'date_out'      => false,
            'search'        => false,
            'orderby'       => '',
            'order'         => '',
            'found_order'   => false,
            'created_zip'   => false,
            'disabled_view' => false,
        ];
    }
}
