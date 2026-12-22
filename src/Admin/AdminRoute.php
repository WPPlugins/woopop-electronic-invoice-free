<?php
/**
 * AdminRoute.php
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
 * Class AdminRoute
 *
 * Which admin screen of the plugin is being shown: the settings page and its tab.
 *
 * The page comes from WordPress ($plugin_page, which wp-admin/admin.php fills from the "page" argument and normalizes
 * before any plugin code runs). The tab and the wizard flag are navigation arguments of the plugin's own settings page.
 * Every link the plugin prints to one of them carries a navigation nonce (url(), withNonce()); the reader checks it first
 * and, without a valid one, answers as if no tab had been asked, which is the General tab. An address typed by hand,
 * bookmarked or linked from the documentation therefore opens General. The tab is typed and sanitized, and read here and
 * nowhere else.
 *
 * @since  7.1.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class AdminRoute
{
    /**
     * Slug of the plugin settings page.
     *
     * @since 7.1.0
     */
    const OPTIONS_PAGE = 'wc_el_inv-options-page';

    /**
     * Name of the query argument that carries the navigation nonce.
     *
     * @since 7.2.0
     */
    const NAV_ARGUMENT = '_wc_el_inv_nav';

    /**
     * Action of the navigation nonce.
     *
     * @since 7.2.0
     */
    const NAV_ACTION = 'wc_el_inv-navigate';

    /**
     * The admin page being shown (the "page" argument as WordPress resolved it), or an empty string.
     *
     * @since 7.1.0
     *
     * @return string
     */
    public static function page(): string
    {
        $page = $GLOBALS['plugin_page'] ?? '';

        return is_string($page) ? sanitize_key($page) : '';
    }

    /**
     * Whether the plugin settings page is the one being shown.
     *
     * @since 7.1.0
     *
     * @return bool
     */
    public static function isOptionsPage(): bool
    {
        return self::OPTIONS_PAGE === self::page();
    }

    /**
     * The tab of the settings page being shown, or an empty string.
     *
     * @since 7.1.0
     *
     * @return string
     */
    public static function tab(): string
    {
        return self::navigationArgument('tab');
    }

    /**
     * The "wizard" flag of the settings page ("init" opens the setup wizard), or an empty string.
     *
     * @since 7.1.0
     *
     * @return string
     */
    public static function wizard(): string
    {
        return self::navigationArgument('wizard');
    }

    /**
     * Address of the settings page, or of one of its tabs, with the navigation nonce the reader asks for.
     *
     * Not escaped: pass it through esc_url() to print it, esc_url_raw() to store or redirect to it. The nonce belongs to
     * the logged-in user, so call this when the page is built (after "init"), never at plugin load.
     *
     * @since 7.2.0
     *
     * @param string               $tab  Tab key (an empty string opens the page without a tab).
     * @param array<string,string> $args More query arguments, after the tab (for example ['wizard' => 'init']).
     *
     * @return string
     */
    public static function url(string $tab = '', array $args = []): string
    {
        return admin_url(self::slug($tab, $args));
    }

    /**
     * The same address relative to the admin folder ("admin.php?page=..."), as the entries of the admin menu take it.
     *
     * @since 7.2.0
     *
     * @param string               $tab  Tab key (an empty string opens the page without a tab).
     * @param array<string,string> $args More query arguments, after the tab (for example ['wizard' => 'init']).
     *
     * @return string
     */
    public static function slug(string $tab = '', array $args = []): string
    {
        $query = ['page' => self::OPTIONS_PAGE];
        if ('' !== $tab) {
            $query['tab'] = $tab;
        }

        return self::withNonce(add_query_arg(array_merge($query, $args), 'admin.php'));
    }

    /**
     * An address that already goes to the settings page, with the navigation nonce added.
     *
     * @since 7.2.0
     *
     * @param string $url Address of the settings page, with or without a tab.
     *
     * @return string
     */
    public static function withNonce(string $url): string
    {
        return add_query_arg(self::NAV_ARGUMENT, wp_create_nonce(self::NAV_ACTION), $url);
    }

    /**
     * Read one navigation argument of the settings page.
     *
     * @param string $name Argument name.
     *
     * @return string A key (lowercase letters, digits, dashes and underscores), or an empty string.
     */
    private static function navigationArgument(string $name): string
    {
        // The nonce functions are defined by WordPress after the plugins are loaded: asked before that, there is no tab.
        if (! function_exists('wp_verify_nonce')) {
            return '';
        }

        if ( ! isset( $_GET['_wc_el_inv_nav'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wc_el_inv_nav'] ) ), 'wc_el_inv-navigate' ) ) {
            return '';
        }

        $value = isset( $_GET[$name] ) && is_scalar( $_GET[$name] ) ? sanitize_key( wp_unslash( $_GET[$name] ) ) : '';

        return is_string($value) ? $value : '';
    }
}
