<?php
/**
 * ExportRequest.php
 *
 * @since      7.1.0
 * @package    WcElectronInvoice\Xml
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

namespace WcElectronInvoice\Xml;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Plugin;

/**
 * Class ExportRequest
 *
 * The one place that reads and verifies the request of the document endpoint (wp-admin/admin.php with
 * `format=...`): the download, view and save links of an order, the XML list and its CSV export.
 *
 * Everything the export code needs from the request (format, view, save, bulk, choice type...) is read here,
 * once, after the nonce and the capability have been verified, and handed to the rest of the flow through get().
 * Nothing downstream reads $_GET again, so no export code runs on a request that was not verified.
 *
 * @since  7.1.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class ExportRequest
{
    /**
     * Nonce action of the links built by the plugin for the document endpoint.
     *
     * @since 7.1.0
     */
    const NONCE_ACTION = 'wc_el_inv_export';

    /**
     * Name of the query argument that carries the nonce.
     *
     * @since 7.1.0
     */
    const NONCE_FIELD = '_wpnonce';

    /**
     * What the export flow may read, with how each value is sanitized (see requestField()).
     *
     * @since 7.1.0
     */
    const PARAMS = [
        'format'        => 'key',
        'key'           => 'text',
        'view'          => 'key',
        'save'          => 'text',
        'all'           => 'text',
        'type'          => 'key',
        'choice_type'   => 'key',
        'shop_order'    => 'text',
        'provider'      => 'key',
        'parent_id'     => 'int',
        'addon'         => 'text',
        'document_type' => 'key',
        'xml_state'     => 'text',
        'param_args'    => 'key',
        'nonce'         => 'text',
    ];

    /**
     * Formats the document endpoint serves (a package that ships the document bundle adds its formats, see formats()).
     *
     * @since 7.1.0
     */
    const FORMATS = ['xml', 'pdf'];

    /**
     * Formats the document endpoint serves in this package.
     *
     * @since 7.1.0
     *
     * @return string[]
     */
    public static function formats(): array
    {
        if (\WcElectronInvoice\Functions\packageShips('germany-bundle')) {
            return array_merge(self::FORMATS, \WcElectronInvoice\GermanyBundle::FORMATS);
        }

        return self::FORMATS;
    }

    /**
     * The verified parameters of the running export request, or null when there is none.
     *
     * @since 7.1.0
     *
     * @var array|null
     */
    private static $params = null;

    /**
     * Whether the running export request was authorized.
     *
     * @since 7.1.0
     *
     * @var bool
     */
    private static $authorized = false;

    /**
     * Nonce for the links of the document endpoint.
     *
     * @since 7.1.0
     *
     * @return string
     */
    public static function nonce(): string
    {
        return wp_create_nonce(self::NONCE_ACTION);
    }

    /**
     * Add the nonce to the query arguments of a link to the document endpoint.
     *
     * @since 7.1.0
     *
     * @param array $args The query arguments of the link.
     *
     * @return array
     */
    public static function withNonce(array $args): array
    {
        $args[self::NONCE_FIELD] = self::nonce();

        return $args;
    }

    /**
     * Verify the request of an admin link to the document endpoint and keep what it asks for.
     *
     * Runs on every wp-admin request, so a request that is not a document request at all (no key, no known
     * format, no order or bulk flag) is simply not ours and leaves everything as it is. A document request
     * needs the plugin capability and the nonce of the link; a request that carries the right capability but a
     * missing, expired or foreign nonce is refused instead of silently ignored.
     *
     * @since 7.1.0
     *
     * @return bool True when the request is a verified document request.
     */
    public static function fromAdminLink(): bool
    {
        if (self::$authorized) {
            return true;
        }

        // Only whether the arguments are there is looked at before the check, never their value: a request that is
        // not a document request at all is not ours and leaves everything as it is.
        $isDocumentRequest = isset($_GET['key'], $_GET['format'])
                             && (isset($_GET['shop_order']) || isset($_GET['all']));
        if (! $isDocumentRequest) {
            return false;
        }

        $capability = apply_filters('wc_el_inv-options-capability', Plugin::$capability);
        if (! current_user_can($capability)) {
            return false;
        }

        // The nonce of the links built with withNonce() (field NONCE_FIELD, action NONCE_ACTION). A request that
        // asks for a document and has the capability, with a missing, expired or foreign nonce, is refused instead
        // of silently ignored.
        if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), self::NONCE_ACTION)) {
            \WcElectronInvoice\Functions\exportDownloadError(
                __('This link has expired or is not valid. Reload the page and try again.', WC_EL_INV_TEXTDOMAIN),
                'invalid_link',
                403
            );

            return false;
        }

        // What the export flow may read (PARAMS), unslashed and sanitized where it is read: the nonce and the capability
        // are verified above.
        $params = [];
        if (isset($_GET['format'])) {
            $params['format'] = is_scalar($_GET['format']) ? sanitize_key(wp_unslash($_GET['format'])) : false;
        }
        if (isset($_GET['key'])) {
            $params['key'] = is_scalar($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : false;
        }
        if (isset($_GET['view'])) {
            $params['view'] = is_scalar($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : false;
        }
        if (isset($_GET['save'])) {
            $params['save'] = is_scalar($_GET['save']) ? sanitize_text_field(wp_unslash($_GET['save'])) : false;
        }
        if (isset($_GET['all'])) {
            $params['all'] = is_scalar($_GET['all']) ? sanitize_text_field(wp_unslash($_GET['all'])) : false;
        }
        if (isset($_GET['type'])) {
            $params['type'] = is_scalar($_GET['type']) ? sanitize_key(wp_unslash($_GET['type'])) : false;
        }
        if (isset($_GET['choice_type'])) {
            $params['choice_type'] = is_scalar($_GET['choice_type']) ? sanitize_key(wp_unslash($_GET['choice_type'])) : false;
        }
        if (isset($_GET['shop_order'])) {
            $params['shop_order'] = is_scalar($_GET['shop_order']) ? sanitize_text_field(wp_unslash($_GET['shop_order'])) : false;
        }
        if (isset($_GET['provider'])) {
            $params['provider'] = is_scalar($_GET['provider']) ? sanitize_key(wp_unslash($_GET['provider'])) : false;
        }
        if (isset($_GET['parent_id'])) {
            $params['parent_id'] = is_scalar($_GET['parent_id']) ? (int)$_GET['parent_id'] : false;
        }
        if (isset($_GET['addon'])) {
            $params['addon'] = is_scalar($_GET['addon']) ? sanitize_text_field(wp_unslash($_GET['addon'])) : false;
        }
        if (isset($_GET['document_type'])) {
            $params['document_type'] = is_scalar($_GET['document_type']) ? sanitize_key(wp_unslash($_GET['document_type'])) : false;
        }
        if (isset($_GET['xml_state'])) {
            $params['xml_state'] = is_scalar($_GET['xml_state']) ? sanitize_text_field(wp_unslash($_GET['xml_state'])) : false;
        }
        if (isset($_GET['param_args'])) {
            $params['param_args'] = is_scalar($_GET['param_args']) ? sanitize_key(wp_unslash($_GET['param_args'])) : false;
        }
        if (isset($_GET['nonce'])) {
            $params['nonce'] = is_scalar($_GET['nonce']) ? sanitize_text_field(wp_unslash($_GET['nonce'])) : false;
        }

        self::$params     = $params;
        self::$authorized = true;

        return true;
    }

    /**
     * Whether the request asks to clean up the temporary export files, and may do it.
     *
     * Reached by the "wp_loaded" cleanup of the temporary files, before the export itself: the request has to
     * carry the nonce of the export links (the CSV export link asks for the cleanup with `all=true`) and the
     * plugin capability.
     *
     * @since 7.1.0
     *
     * @return bool
     */
    public static function cleanupRequested(): bool
    {
        $asked = isset($_GET['all']) || isset($_GET['removeTempFile']);
        if (! $asked) {
            return false;
        }

        $capability = apply_filters('wc_el_inv-options-capability', Plugin::$capability);
        if (! current_user_can($capability)) {
            return false;
        }

        if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), self::NONCE_ACTION)) {
            return false;
        }

        $all    = isset( $_GET['all'] ) && is_scalar( $_GET['all'] ) ? sanitize_text_field( wp_unslash( $_GET['all'] ) ) : false;
        $remove = isset( $_GET['removeTempFile'] ) && is_scalar( $_GET['removeTempFile'] ) ? sanitize_text_field( wp_unslash( $_GET['removeTempFile'] ) ) : false;

        return 'true' === $all || 'true' === $remove;
    }

    /**
     * Take over a document request that the caller has already authorized with its own nonce.
     *
     * The customer link to the PDF of an order is authorized by a nonce minted for that one order (and by the
     * REST route that serves it), not by the capability, so the caller verifies that and hands the values it
     * read over here.
     *
     * @since 7.1.0
     *
     * @param array $params What the request asks for, keyed like PARAMS.
     *
     * @return void
     */
    public static function activate(array $params): void
    {
        self::$params     = self::readParams($params);
        self::$authorized = true;
    }

    /**
     * Forget the running export request.
     *
     * @since 7.1.0
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$params     = null;
        self::$authorized = false;
    }

    /**
     * Whether a verified document request is running.
     *
     * @since 7.1.0
     *
     * @return bool
     */
    public static function isAuthorized(): bool
    {
        return self::$authorized;
    }

    /**
     * One value of the verified request, or $default when there is no verified request or it did not carry it.
     *
     * @since 7.1.0
     *
     * @param string $key     One of the keys of PARAMS.
     * @param mixed  $default Returned when the value is missing.
     *
     * @return mixed
     */
    public static function get(string $key, $default = false)
    {
        if (null === self::$params || ! array_key_exists($key, self::$params)) {
            return $default;
        }

        return self::$params[$key];
    }

    /**
     * Keep the known parameters of an array that is already unslashed (the parameters a caller verified and read
     * itself), sanitized.
     *
     * @since 7.1.0
     *
     * @param array $source The parameters, keyed like PARAMS.
     *
     * @return array
     */
    private static function readParams(array $source): array
    {
        $params = [];
        foreach (self::PARAMS as $key => $type) {
            if (isset($source[$key])) {
                $params[$key] = \WcElectronInvoice\Functions\sanitizedField($source, $key, $type, false);
            }
        }

        return $params;
    }
}
