<?php
/**
 * filtersAdmin.php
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

use WcElectronInvoice\Plugin;
use WcElectronInvoice\Wizard;
use function WcElectronInvoice\Functions\popDeleteSavedFiles;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// include filtersAdmin.php for WooCommerce
include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/filtersAdmin.php');

//$endPointApi   = new \WcElectronInvoice\EndPoint\Endpoints();
$wc_el_inv_billingFields = include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/billingFields.php');
$wc_el_inv_resources     = new \WcElectronInvoice\Resources();
$wc_el_inv_optionPage    = \WcElectronInvoice\Admin\Settings\OptionPage::init();
$wc_el_inv_invoiceFields = new \WcElectronInvoice\WooCommerce\Fields\InvoiceFields((array)$wc_el_inv_billingFields, $wc_el_inv_optionPage);

//  array(
//      'filter'        => ''
//      'callback'      => ''
//      'priority'      => ''
//      'accepted_args' => ''
//  )
//
$wc_el_inv_filtersAdmin = array(
    'admin' => array(
        'action' => array(
            /**
             * Admin notice
             */
            array(
                'filter'   => 'wc_el_inv-plugin_header_notice',
                'callback' => function () {
                    if ($message = get_transient('wc_el_inv-options-saved-message')) {
                        \WcElectronInvoice\Functions\showAdminNotice($message, 'success', 'pop-notice pop-flash-notice', null);
                        delete_transient('wc_el_inv-options-saved-message');
                    }

                    if ($warnings = get_transient('wc_el_inv-number-next-override-warning')) {
                        $labels = [
                            'number_next_invoice' => esc_html__('Invoice', WC_EL_INV_TEXTDOMAIN),
                            'number_next_receipt' => esc_html__('Receipt', WC_EL_INV_TEXTDOMAIN),
                        ];
                        foreach ($warnings as $optionKey => $info) {
                            $label   = $labels[$optionKey] ?? $optionKey;
                            $message = sprintf(
                                /* translators: 1: document type, 2: value set by user, 3: last assigned number, 4: value that will actually be used */
                                esc_html__('%1$s - the number you entered (%2$d) is lower than or equal to the last number already issued in the current series (%3$d). To prevent duplicate document numbers the system will use %4$d as the next number. To reset numbering for a new year enable "Reset numeration on year change" in settings.',
                                    WC_EL_INV_TEXTDOMAIN),
                                '<b>' . $label . '</b>',
                                $info['set_value'],
                                $info['last_assigned'],
                                $info['will_use']
                            );
                            \WcElectronInvoice\Functions\showAdminNotice($message, 'warning', 'pop-notice pop-flash-notice', null, true);
                        }
                        delete_transient('wc_el_inv-number-next-override-warning');
                    }

                    \WcElectronInvoice\Functions\popNoticeIfNginx();
                },
                'priority' => 10,
            ),
            array(
                'filter'   => 'wc_el_inv-plugin_header_notice',
                'callback' => function () {
                    if (! \WcElectronInvoice\Admin\AdminRoute::isOptionsPage() || 'xml' !== \WcElectronInvoice\Admin\AdminRoute::tab()) {
                        return;
                    }

                    $state = \WcElectronInvoice\Functions\getPopApiOverquotaState();
                    if (! is_array($state)) {
                        return;
                    }

                    echo wp_kses(
                        \WcElectronInvoice\Functions\buildPopApiOverquotaAdminNoticeHtml($state),
                        \WcElectronInvoice\Functions\inlineNoticeAllowedHtml()
                    );
                },
                'priority' => 15,
            ),
            array(
                'filter'   => 'wc_el_inv-plugin_header_notice',
                'callback' => 'WcElectronInvoice\\Functions\\creditBannerNoticeDisplay',
                'priority' => 16,
            ),
            array(
                'filter'   => 'wc_el_inv-plugin_header_notice',
                'callback' => 'WcElectronInvoice\\Functions\\connectNudgeNoticeDisplay',
                'priority' => 17,
            ),

            /**
             * PMPRo info notice
             */
//            array(
//                'filter'   => 'wc_el_inv-plugin_header_notice',
//                'callback' => function () {
//                    $page         = \WcElectronInvoice\Functions\requestField($_GET, 'page', 'key', false);
//                    $tab          = \WcElectronInvoice\Functions\requestField($_GET, 'tab', 'key', false);
//                    $allowedAddon = \WcElectronInvoice\Plugin::allowedAddon();
//                    $list         = \WcElectronInvoice\Functions\getListKeyValue($allowedAddon, 'item_code', 'status');
//                    $pmPro        = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-PMPRO', $list);
//                    $statusPMPro  = \WcElectronInvoice\Functions\isPaidMembershipsProActive() && $pmPro;
//                    $pmProActive  = boolval(get_option('wc_el_inv-addon-pmpro'));
//
//                    if ($pmPro && $statusPMPro && $pmProActive && 'wc_el_inv-options-page' === $page && 'integration' === $tab) {
//                        $message = __('You have activated the <b>POP integration for Paid Memberships Pro</b>. Please note this is a <b>beta version</b>:<br><u>The 4% INPS surcharge and the €2 digital stamp (bollo) chargeable to the customer are not yet supported.</u>',
//                            WC_EL_INV_TEXTDOMAIN);
//                        \WcElectronInvoice\Functions\showAdminNotice($message, 'warning', '', null, true);
//                    }
//                },
//                'priority' => 10,
//            ),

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
                'callback' => array($wc_el_inv_optionPage, 'addPluginPage'),
                'priority' => 10,
            ),
            array(
                'filter'   => 'admin_init',
                'callback' => array($wc_el_inv_optionPage, 'pageOptionsInit'),
                'priority' => 10,
            ),

            /**
             * Support entry point on the admin settings page
             *
             * Printed after the settings form via `do_action('wc_el_inv-after_settings_form');`.
             * A plain "Contact us" link to the ticket page, same on every package - no third-party
             * script is ever loaded.
             */
            array(
                'filter'   => 'wc_el_inv-after_settings_form',
                'callback' => function () {
                    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
                        return;
                    }

                    if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                        return;
                    }

                    \WcElectronInvoice\Functions\printContactUsLink();
                },
                'priority' => 20,
            ),

            /**
             * Body class that scopes POP's admin styles to the screens that load them.
             */
            array(
                'filter'   => 'admin_body_class',
                'callback' => function ($classes) {
                    return \WcElectronInvoice\Functions\isPopAdminScreen()
                        ? trim((string)$classes . ' wc_el_inv-screen')
                        : $classes;
                },
                'priority' => 10,
            ),

            /**
             * Enqueue @since 1.0.0
             */
            array(
                'filter'   => 'admin_enqueue_scripts',
                'callback' => array($wc_el_inv_resources, 'register'),
                'priority' => 10,
            ),
            array(
                'filter'   => 'admin_enqueue_scripts',
                'callback' => array($wc_el_inv_resources, 'enqueue'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'admin_enqueue_scripts',
                'callback' => array($wc_el_inv_resources, 'localizeScript'),
                'priority' => 30,
            ),

/**
             * Ajax mark "sent/no_sent" invoice
             */
            array(
                'filter'   => 'wp_ajax_markInvoice',
                'callback' => array($wc_el_inv_invoiceFields, 'markInvoice'),
                'priority' => 10,
            ),

            /**
             * Ajax processFileBatch for bulk download
             */
            array(
                'filter'   => 'wp_ajax_processFileBatch',
                'callback' => 'WcElectronInvoice\Functions\processFileBatch',
                'priority' => 10,
            ),

            /**
             * Ajax processFileBatch for bulk download
             */
            array(
                'filter'   => 'wp_ajax_processFileBatch',
                'callback' => 'WcElectronInvoice\\Functions\\processFileBatch',
                'priority' => 10,
            ),

            /**
             * Ajax authenticated download of a bulk-export ZIP built by processFileBatch()
             */
            array(
                'filter'   => 'wp_ajax_wc_el_inv_download_temp_zip',
                'callback' => 'WcElectronInvoice\\Functions\\downloadTempZip',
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
                    // The disconnect link carries its own nonce: nothing else is read before it is verified, together
                    // with the capability to manage the plugin.
                    if (! isset($_GET['disconnect'])) {
                        return;
                    }
                    if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'wc_el_inv_pop_disconnect')) {
                        return;
                    }
                    if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                        return;
                    }

                    $page       = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : false;
                    $tab        = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : false;
                    $disconnect = isset( $_GET['disconnect'] ) && is_scalar( $_GET['disconnect'] ) ? sanitize_text_field( wp_unslash( $_GET['disconnect'] ) ) : false;
                    if ('true' === $disconnect && 'wc_el_inv-options-page' === $page && 'general' === $tab) {
                        // Save current pop user_id
                        update_option('pop_account_cached_user_id', get_option('pop_account_user_id'));
                        // Delete
                        delete_option('pop_account_user_id');
                        delete_option('pop_user_level');
                        delete_option('pop_user_level_expiration');
                        delete_option('pop_plugin_module_data');
                        delete_option('pop_plugin_last_check');

                        // Not needed to reconnect (the external wizard authenticates from
                        // scratch); keeping it around let a disconnected account still look
                        // "active" to the via-POP integration checks below.
                        $wc_el_inv_optionPage = \WcElectronInvoice\Admin\Settings\OptionPage::init();
                        $wc_el_inv_optionPage->setOption('license_key', '');
                        $wc_el_inv_optionPage->setOption('key', '');

                        // Clear cached "integration active on your account" flags so the
                        // via-POP channels stop reporting active and get disabled by
                        // Integrations::normalizeAddonOptions() on next load.
                        // Zoho isn't listed here: its own status check already reads
                        // license_key directly instead of a cached flag.
                        delete_option('wc_el_inv-active_peppol_integration');
                        delete_option('wc_el_inv-active_peppol_integration_sandbox');
                        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
                            foreach (\WcElectronInvoice\OtherChannels::cachedActivationFlags() as $cachedFlag) {
                                delete_option($cachedFlag);
                            }

                            // The add-ons use the local SDK, not a "via POP" cached flag, so nothing
                            // else resets them automatically on disconnect: force them off directly
                            // here. Entrypoints (WooCommerce, PMPro, Cozmos) are not license-tied and
                            // stay untouched.
                            foreach (\WcElectronInvoice\OtherChannels::localSdkAddonOptions() as $localSdkAddonOption) {
                                if (boolval(get_option($localSdkAddonOption))) {
                                    update_option($localSdkAddonOption, "0");
                                }
                            }
                        }

                        wp_safe_redirect(\WcElectronInvoice\Admin\AdminRoute::url('general'));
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
                    // The link that sets forced_level_update carries the nonce below: nothing else of the request is
                    // read before it checks out.
                    if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'wc_el_inv_forced_level_update')) {
                        return;
                    }

                    // The nonce says the request came from that link; the capability says who may act on it.
                    if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability))) {
                        return;
                    }

                    $forceUpdate = isset($_GET['forced_level_update']) && is_scalar($_GET['forced_level_update']) ? (int)$_GET['forced_level_update'] : false;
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

                        // The success notice is shown on the page the redirect lands on, which has to prove with its own
                        // nonce that it is that redirect (see the callback below).
                        wp_safe_redirect(add_query_arg(array(
                            'forced_level_update'      => null,
                            'forced_level_update_done' => 1,
                            '_wpnonce'                 => wp_create_nonce('wc_el_inv_forced_level_update_done'),
                        )));
                        exit;
                    }
                },
                'priority' => 20,
            ),

            /**
             * Success notice after "Refresh license info": shown on the page the redirect above lands on, which
             * carries its own nonce.
             */
            array(
                'filter'   => 'admin_init',
                'callback' => function () {
                    if (! isset($_GET['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'wc_el_inv_forced_level_update_done')) {
                        return;
                    }

                    $forceUpdateDone = isset($_GET['forced_level_update_done']) && is_scalar($_GET['forced_level_update_done']) ? (int)$_GET['forced_level_update_done'] : false;
                    if (1 === $forceUpdateDone) {
                        add_action('wc_el_inv-plugin_header_notice', function () {
                            \WcElectronInvoice\Functions\showAdminNotice(
                                __('License info updated.', WC_EL_INV_TEXTDOMAIN),
                                'success',
                                'pop-notice pop-flash-notice',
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
             * PEPPOL POP createAndSendUblInvoice
             */
            array(
                'filter'   => 'wp_ajax_createAndSendUblInvoice',
                'callback' => 'WcElectronInvoice\\PeppolApi::createAndSendUblInvoice',
                'priority' => 10,
            ),

            /**
             * PEPPOL POP stateInvoice
             */
            array(
                'filter'   => 'wp_ajax_stateInvoice',
                'callback' => '\\WcElectronInvoice\\PeppolApi::stateInvoice',
                'priority' => 10,
            ),

            // Ajax actions of the invoice channels this package does not target (KSeF, Zoho, SdI): see
            // inc/other-channels/hooks-admin.php, which a channel-vertical package leaves out.
            ...(\WcElectronInvoice\Functions\packageShips('other-channels')
                ? include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/hooks-admin.php')
                : []),

            array(
                'filter'   => 'wp_ajax_confirmNativeSendWithUuid',
                'callback' => '\\WcElectronInvoice\\NativeApi::confirmNativeSendWithUuid',
                'priority' => 10,
            ),
            array(
                'filter'   => 'wp_ajax_cancelNativeTimeoutPending',
                'callback' => '\\WcElectronInvoice\\NativeApi::cancelNativeTimeoutPending',
                'priority' => 10,
            ),

            /**
             * POP sendWebhook
             */
            array(
                'filter'   => 'wp_ajax_sendWebhook',
                'callback' => 'WcElectronInvoice\\Functions\\sendWebhook',
                'priority' => 10,
            ),

            /**
             * POP deactivation lifecycle feedback
             *
             * Absent entirely on a channel-vertical build that doesn't ship DeactivationSurvey
             * (see build/targets.json exclude_paths).
             */
            ...(\WcElectronInvoice\Functions\packageShips('deactivation-survey') ? [
                array(
                    'filter'   => 'wp_ajax_pop_send_deactivation_feedback',
                    'callback' => 'WcElectronInvoice\\DeactivationSurvey::handleAjax',
                    'priority' => 10,
                ),
            ] : []),

            /**
             * POP notice reviews
             */
            array(
                'filter'   => 'admin_init',
                'callback' => 'WcElectronInvoice\\Functions\\popReviewNoticeInit',
                'priority' => 10,
            ),
            array(
                'filter'   => 'wc_el_inv-plugin_header_notice',
                'callback' => 'WcElectronInvoice\\Functions\\popReviewNoticeDisplay',
                'priority' => 10,
            ),

            /**
             * Free-plan credit banner dismiss handling (Fase 7). Display is registered
             * above via wc_el_inv-plugin_header_notice, next to the overquota notice.
             */
            array(
                'filter'   => 'admin_init',
                'callback' => 'WcElectronInvoice\\Functions\\creditBannerNoticeInit',
                'priority' => 10,
            ),

            /**
             * Connect-account nudge dismiss handling. Display is registered above via
             * wc_el_inv-plugin_header_notice.
             */
            array(
                'filter'   => 'admin_init',
                'callback' => 'WcElectronInvoice\\Functions\\connectNudgeNoticeInit',
                'priority' => 10,
            ),

            /**
             * POP invoice fields: centralized WordPress user profile section.
             * This is the only editable source in profile.php/user-edit.php to avoid
             * collisions with provider-specific duplicated fields.
             */
            array(
                'filter'        => [ 'show_user_profile', 'edit_user_profile' ],
                'callback'      => function ( $user ) {
                    if ( ! $user || ! isset( $user->ID ) ) {
                        return;
                    }

                    $isPeppolContext = \WcElectronInvoice\Integrations::isPeppolContext();
                    $isKsefContext   = \WcElectronInvoice\Integrations::isKsefContext();

                    $fields = apply_filters( 'wc_el_inv-billing_fields', [] );
                    if ( ! is_array( $fields ) ) {
                        $fields = [];
                    }

                    $defaultFields = [
                        'billing_choice_type'  => [
                            'label'       => esc_html__( 'Choose the type of document', WC_EL_INV_TEXTDOMAIN ),
                            'type'        => 'select',
                            'description' => '',
                            'options'     => [
                                'receipt' => esc_html_x( 'Receipt', 'invoice_choice', WC_EL_INV_TEXTDOMAIN ),
                                'invoice' => esc_html_x( 'Invoice', 'invoice_choice', WC_EL_INV_TEXTDOMAIN ),
                            ],
                        ],
                        'billing_invoice_type' => [
                            'label'       => esc_html__( 'Customer type', WC_EL_INV_TEXTDOMAIN ),
                            'type'        => 'select',
                            'description' => '',
                            'options'     => [
                                'private'   => esc_html__( 'Private', WC_EL_INV_TEXTDOMAIN ),
                                'company'   => esc_html__( 'Company', WC_EL_INV_TEXTDOMAIN ),
                                'freelance' => esc_html__( 'Freelance', WC_EL_INV_TEXTDOMAIN ),
                            ],
                        ],
                        'billing_sdi_type'     => [
                            'label'       => esc_html(\WcElectronInvoice\Functions\recipientCodeText('placeholder')),
                            'type'        => 'text',
                            'description' => '',
                        ],
                        'billing_vat_number'   => [
                            'label'       => esc_html__( 'VAT number', WC_EL_INV_TEXTDOMAIN ),
                            'type'        => 'text',
                            'description' => '',
                        ],
                        'billing_company'      => [
                            'label'       => esc_html__( 'Name of the company', WC_EL_INV_TEXTDOMAIN ),
                            'type'        => 'text',
                            'description' => '',
                        ],
                        'billing_tax_code'     => [
                            'label'       => esc_html__( 'Tax Code', WC_EL_INV_TEXTDOMAIN ),
                            'type'        => 'text',
                            'description' => '',
                        ],
                    ];

                    $orderedKeys = [ 'billing_choice_type', 'billing_invoice_type', 'billing_sdi_type', 'billing_vat_number', 'billing_company', 'billing_tax_code' ];
                    ?>
                    <div id="pop-global-invoice-fields-wrap">
                    <h2 id="pop-global-invoice-fields"><?php esc_html_e( 'Invoice Fields', WC_EL_INV_TEXTDOMAIN ); ?></h2>
                    <p><?php esc_html_e( 'These fields are used to collect billing information needed for invoices.', WC_EL_INV_TEXTDOMAIN ); ?></p>
                    <table class="form-table" role="presentation">
                        <tbody>
                        <?php foreach ( $orderedKeys as $key ) :
                            if ( ( $isPeppolContext || $isKsefContext ) && 'billing_sdi_type' === $key ) {
                                continue;
                            }
                            if ( 'billing_tax_code' === $key && \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::stripped( 'private' ) ) {
                                continue;
                            }
                            $field   = isset( $fields[ $key ] ) && is_array( $fields[ $key ] ) ? $fields[ $key ] : [];
                            $default = isset( $defaultFields[ $key ] ) ? $defaultFields[ $key ] : [];

                            $label       = isset( $field['label'] ) ? $field['label'] : ( $default['label'] ?? $key );
                            $type        = isset( $field['type'] ) ? $field['type'] : ( $default['type'] ?? 'text' );
                            $description = isset( $field['description'] ) ? $field['description'] : ( $default['description'] ?? '' );
                            $options     = isset( $field['options'] ) && is_array( $field['options'] ) ? $field['options'] : ( $default['options'] ?? [] );
                            $value       = get_user_meta( (int) $user->ID, $key, true );
                            ?>
                            <tr>
                                <th><label for="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label></th>
                                <td>
                                <?php if ( 'select' === $type ) : ?>
                                    <select name="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $key ); ?>">
                                        <option value=""><?php esc_html_e( 'Select', WC_EL_INV_TEXTDOMAIN ); ?></option>
                                        <?php foreach ( $options as $optionValue => $optionLabel ) : ?>
                                            <option value="<?php echo esc_attr( $optionValue ); ?>" <?php selected( (string) $value, (string) $optionValue ); ?>>
                                                <?php echo esc_html( $optionLabel ); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else : ?>
                                    <input type="text"
                                           class="regular-text"
                                           name="<?php echo esc_attr( $key ); ?>"
                                           id="<?php echo esc_attr( $key ); ?>"
                                           value="<?php echo esc_attr( (string) $value ); ?>"/>
                                <?php endif; ?>
                                <?php if ( ! empty( $description ) ) : ?>
                                    <p class="description"><?php echo esc_html( $description ); ?></p>
                                <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                    <?php
                },
                'priority'      => 20,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => [ 'personal_options_update', 'edit_user_profile_update' ],
                'callback'      => function ( $user_id ) {
                    // WP core (wp-admin/user-edit.php) verifies this exact nonce
                    // (check_admin_referer('update-user_' . $user_id)) and the edit_user
                    // capability before firing personal_options_update/edit_user_profile_update -
                    // this does not add protection on top of that, it makes the existing
                    // guarantee visible to a nonce-verification scanner that only recognizes an
                    // inline check in the same function.
                    if ( ! isset( $_POST['_wpnonce'] )
                        || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'update-user_' . $user_id )
                        || ! current_user_can( 'edit_user', $user_id )
                    ) {
                        return;
                    }

                    $meta_keys = [ 'billing_choice_type', 'billing_invoice_type', 'billing_sdi_type', 'billing_vat_number', 'billing_company', 'billing_tax_code' ];
                    foreach ( $meta_keys as $meta_key ) {
                        if ( ! array_key_exists( $meta_key, $_POST ) ) {
                            continue;
                        }

                        $value = is_scalar( $_POST[ $meta_key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $meta_key ] ) ) : '';
                        update_user_meta( $user_id, $meta_key, $value );
                    }
                },
                'priority'      => 20,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'admin_enqueue_scripts',
                'callback'      => function ($hookSuffix) {
                    if (! in_array($hookSuffix, [ 'profile.php', 'user-edit.php' ], true)) {
                        return;
                    }

                    $noticeHtml = wp_kses( \WcElectronInvoice\Functions\popActionIcon( 'info' ), \WcElectronInvoice\Functions\popActionIconAllowedHtml() ) . ' '
                        . esc_html__( 'This provider section is read-only in this screen.', WC_EL_INV_TEXTDOMAIN ) . ' '
                        . '<a href="#pop-global-invoice-fields">' . esc_html__( 'Go to POP Invoice Fields section', WC_EL_INV_TEXTDOMAIN ) . '</a>';

                    wp_enqueue_script(
                        'wc_el_inv-profile-readonly-notice',
                        WC_EL_INV_URL . 'assets/js/profile-readonly-notice.js',
                        array(),
                        WC_EL_INV_VERSION,
                        true
                    );
                    wp_add_inline_script(
                        'wc_el_inv-profile-readonly-notice',
                        'window.wcElInvProfileReadonly = ' . wp_json_encode( array( 'noticeHtml' => $noticeHtml ) ) . ';',
                        'before'
                    );
                },
                'priority'      => 99,
                'accepted_args' => 1,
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

return apply_filters('wc_el_inv-filters_admin', $wc_el_inv_filtersAdmin);
