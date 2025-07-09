<?php
/**
 * filtersAdmin.php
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

use WcElectronInvoice\Wizard;
use function WcElectronInvoice\Functions\popDeleteSavedFiles;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// include filtersAdmin.php for WooCommerce
include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/filtersAdmin.php');

//$endPointApi   = new \WcElectronInvoice\EndPoint\Endpoints();
$billingFields = include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/billingFields.php');
$resources     = new \WcElectronInvoice\Resources();
$optionPage    = \WcElectronInvoice\Admin\Settings\OptionPage::init();
$invoiceFields = new \WcElectronInvoice\WooCommerce\Fields\InvoiceFields((array)$billingFields, $optionPage);

//  array(
//      'filter'        => ''
//      'callback'      => ''
//      'priority'      => ''
//      'accepted_args' => ''
//  )
//
$filtersAdmin = array(
    'admin' => array(
        'action' => array(
            /**
             * Admin notice
             */
            array(
                'filter'   => 'wc_el_inv-plugin_header_notice',
                'callback' => function () {
                    if ($messaggio = get_transient('wc_el_inv-options-saved-message')) {
                        \WcElectronInvoice\Functions\showAdminNotice($messaggio, 'success', '', null);
                        delete_transient('wc_el_inv-options-saved-message');
                    }

                    \WcElectronInvoice\Functions\popNoticeIfNginx();
                },
                'priority' => 10,
            ),

            /**
             * Disable console log
             */
            array(
                'filter'        => 'in_plugin_update_message-woopop-electronic-invoice/index.php',
                'callback'      => function ($data, $response) {
                    echo "<script>console.log = function (){}; window.console.log = function (){}</script>";
                },
                'priority'      => 10,
                'accepted_args' => 2,
            ),

            /**
             * Set Fallback number is setOption not save
             */
            array(
                'filter'   => 'init',
                'callback' => 'WcElectronInvoice\\Functions\\setCreditNoteFallBackNumeration',
                'priority' => PHP_INT_MAX,
            ),

            /**
             * Options
             *
             * - addPluginPage   @since 1.0.0
             * - pageOptionsInit @since 1.0.0
             */
            array(
                'filter'   => 'admin_menu',
                'callback' => array($optionPage, 'addPluginPage'),
                'priority' => 10,
            ),
            array(
                'filter'   => 'admin_init',
                'callback' => array($optionPage, 'pageOptionsInit'),
                'priority' => 10,
            ),

            /**
             * Enqueue @since 1.0.0
             */
            array(
                'filter'   => 'admin_enqueue_scripts',
                'callback' => array($resources, 'register'),
                'priority' => 10,
            ),
            array(
                'filter'   => 'admin_enqueue_scripts',
                'callback' => array($resources, 'enqueue'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'admin_enqueue_scripts',
                'callback' => array($resources, 'localizeScript'),
                'priority' => 30,
            ),

            /**
             * Ajax mark "sent/no_sent" invoice
             */
            array(
                'filter'   => 'wp_ajax_markInvoice',
                'callback' => array($invoiceFields, 'markInvoice'),
                'priority' => 10,
            ),

            /**
             * Headers
             */
            array(
                'filter'   => 'wc_el_inv-add_json_header',
                'callback' => function () {
                    /**
                     * No cache
                     */
                    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                    header('Cache-Control: post-check=0, pre-check=0', false);
                    header('Pragma: no-cache');

                    /**
                     * The origin parameter specifies a URI that may access the resource.
                     * The browser must enforce this. For requests
                     * without credentials, the server may specify "*" as a wildcard,
                     * thereby allowing any origin to access the resource.
                     */
                    header('Access-Control-Allow-Origin: *');

                    /**
                     * The Access-Control-Allow-Methods header specifies the method or methods allowed when accessing
                     * the resource. This is used in response to a preflight request. The conditions under
                     * which a request is preflighted are discussed above.
                     */
                    header('Access-Control-Allow-Methods: POST, GET');

                    /**
                     * The Access-Control-Allow-Credentials response header tells browsers whether to expose the
                     * response to frontend JavaScript code when the request's
                     * credentials mode (Request.credentials) is "include".
                     */
                    header('Access-Control-Allow-Credentials: true');
                },
                'priority' => 10,
            ),

            /**
             * Send xml @since 1.0.0
             */
            array(
                'filter'   => 'admin_init',
                'callback' => array(new \WcElectronInvoice\Xml\BuildXml(), 'send'),
                'priority' => 10,
            ),

            /**
             * Wizard Init
             */
            array(
                'filter'   => 'admin_init',
                'callback' => function () {
                    $wizard = new \WcElectronInvoice\Wizard();
                    $wizard->load();
                },
                'priority' => 10,
            ),

            /**
             * Disconnect Init
             */
            array(
                'filter'   => 'admin_init',
                'callback' => function () {
                    $page       = \WcElectronInvoice\Functions\filterInput($_GET, 'page');
                    $tab        = \WcElectronInvoice\Functions\filterInput($_GET, 'tab');
                    $disconnect = \WcElectronInvoice\Functions\filterInput($_GET, 'disconnect');
                    if ('true' === $disconnect && 'wc_el_inv-options-page' === $page && 'general' === $tab) {
                        // Save current pop user_id
                        update_option('pop_account_cached_user_id', get_option('pop_account_user_id'));
                        // Delete
                        delete_option('pop_account_user_id');
                        delete_option('pop_user_level');
                        delete_option('pop_user_level_expiration');
                        delete_option('pop_plugin_module_data');
                        delete_option('pop_plugin_last_check');
                        wp_redirect(admin_url('admin.php?page=wc_el_inv-options-page&tab=general'));
                        die();
                    }
                },
                'priority' => 10,
            ),

            /**
             * Update user license/level data
             */
            array(
                'filter'   => 'admin_init',
                'callback' => function () {
                    $forceUpdate     = \WcElectronInvoice\Functions\filterInput($_GET, 'forced_level_update',
                        FILTER_VALIDATE_INT);
                    $forceUpdateDone = \WcElectronInvoice\Functions\filterInput($_GET, 'forced_level_update_done',
                        FILTER_VALIDATE_INT);
                    if (1 === $forceUpdate) {
                        // Update user level and allowed addon data
                        $cachedLevel = get_option('pop_user_level');

                        $newLevel = \WcElectronInvoice\Wizard::popGetUserLevel(true);
                        if ($newLevel !== $cachedLevel) {
                            \WcElectronInvoice\Plugin::allowedAddon(true);
                        }

                        // Update the configuration to restore the data for SDI integration via POP that may have
                        // been deleted inside the plugin due to the switch to the Free tier
                        $licenseKey = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('license_key') ?? null;
                        $wizard     = new Wizard();
                        $wizard->updateConfig($licenseKey);

                        wp_safe_redirect(add_query_arg(array(
                            'forced_level_update'      => null,
                            'forced_level_update_done' => 1,
                        )));
                        exit;
                    }

                    if (1 === $forceUpdateDone) {
                        add_action('wc_el_inv-plugin_header_notice', function () {
                            \WcElectronInvoice\Functions\showAdminNotice(
                                __('License info updated.', WC_EL_INV_TEXTDOMAIN),
                                'success',
                                '',
                                null
                            );
                        });
                    }
                },
                'priority' => 20,
            ),

            /**
             * Delete cached files
             */
            array(
                'filter'   => 'wc_el_inv-delete_cached_legal_file',
                'callback' => function () {
                    $cached_user_id = (int)get_option('pop_account_cached_user_id', false);
                    $user_id        = (int)get_option('pop_account_user_id', false);
                    if (
                        $user_id > 0 &&
                        $cached_user_id > 0 &&
                        $cached_user_id !== $user_id
                    ) {
                        popDeleteSavedFiles();
                        delete_option('pop_account_cached_user_id');
                    }
                },
                'priority' => 0,
            ),

            /**
             * Init Connection check @since 1.1.0
             */
            array(
                'filter'   => 'admin_init',
                'callback' => array(new \WcElectronInvoice\Connection(), 'check'),
                'priority' => 30,
            ),

            /**
             * SDI POP createAndSendInvoice
             */
            array(
                'filter'   => 'wp_ajax_createAndSendInvoice',
                'callback' => 'WcElectronInvoice\\InvoiceApi::createAndSendInvoice',
                'priority' => 10,
            ),

            /**
             * SDI POP notificationsInvoice
             */
            array(
                'filter'   => 'wp_ajax_notificationsInvoice',
                'callback' => '\\WcElectronInvoice\\InvoiceApi::notificationsInvoice',
                'priority' => 10,
            ),

            /**
             * SDI POP preserveInvoice
             */
            array(
                'filter'   => 'wp_ajax_preserveInvoice',
                'callback' => '\\WcElectronInvoice\\InvoiceApi::preserveInvoice',
                'priority' => 10,
            ),

            /**
             * SDI POP createAndSendInvoice
             */
            array(
                'filter'   => 'wp_ajax_sendWebhook',
                'callback' => 'WcElectronInvoice\\Functions\\sendWebhook',
                'priority' => 10,
            ),
        ),
        'filter' => array(
            array(
                'filter'   => 'wc_el_inv-xml_data_filter',
                'callback' => 'WcElectronInvoice\\Pdf\\CreatePdf::create',
                'priority' => 30,
            ),
        ),
    ),
);

return apply_filters('wc_el_inv-filters_admin', $filtersAdmin);