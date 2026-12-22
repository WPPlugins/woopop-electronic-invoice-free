<?php
/**
 * filtersAdmin.php
 *
 * @since      1.0.0
 * @author     alfiopiccione <alfio.piccione@gmail.com>
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2025 alfiopiccione <alfio.piccione@gmail.com>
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

use WcElectronInvoice\Integrations;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// if WooCommerce isn't active, do not add any filters
if (! \WcElectronInvoice\Functions\isWooCommerceActive()) {
    return;
}

$wc_el_inv_billingFields = include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/billingFields.php');
$wc_el_inv_wcTabs        = new \WcElectronInvoice\WooCommerce\Product\Tabs();
$wc_el_inv_optionPage    = \WcElectronInvoice\Admin\Settings\OptionPage::init();
$wc_el_inv_invoiceFields = new \WcElectronInvoice\WooCommerce\Fields\InvoiceFields((array)$wc_el_inv_billingFields, $wc_el_inv_optionPage);
$wc_el_inv_quickEdit     = new \WcElectronInvoice\WooCommerce\Product\QuickEditProduct();

//
//  array(
//      'filter'        => ''
//      'callback'      => ''
//      'priority'      => ''
//      'accepted_args' => ''
//  )
//
$wc_el_inv_filters = array(
    'admin' => array(
        'action' => array(
            /**
             * WooCommerce
             *
             * - set _date_processing_set              @since 6.0.4
             * - set _date_processing_set on orders that are created
             *   directly in "processing" (no pending->processing
             *   transition ever fires for them, e.g. some payment
             *   gateways)                              @since 7.0.1
             * - set invoice number on order completed @since 1.0.0
             * - set invoice number on order refund    @since 1.0.0
             * - set initial invoice number            @since 1.0.0
             * - extra billing fields                  @since 1.0.0
             * - edit invoice meta                     @since 1.0.0
             * - save invoice meta                     @since 1.0.0
             * - remove sent invoice attachment        @since 1.0.0
             */
            array(
                'filter'        => 'woocommerce_order_status_changed',
                'callback'      => function ($orderID, $from, $to) {
                    if ('processing' === $to) {
                        $order          = wc_get_order($orderID);
                        $processingDate = $order->get_meta('_date_processing_set');
                        if (is_null($processingDate) || $processingDate === '') {
                            $order->update_meta_data('_date_processing_set', current_time('mysql'));
                            $order->save();
                        }
                    }
                },
                'priority'      => 1,
                'accepted_args' => 3,
            ),
            array(
                'filter'        => 'woocommerce_new_order',
                'callback'      => function ($orderID) {
                    $order = wc_get_order($orderID);
                    if ($order && 'processing' === $order->get_status()) {
                        $processingDate = $order->get_meta('_date_processing_set');
                        if (is_null($processingDate) || $processingDate === '') {
                            $order->update_meta_data('_date_processing_set', current_time('mysql'));
                            $order->save();
                        }
                    }
                },
                'priority'      => 1,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'woocommerce_order_status_changed',
                'callback'      => 'WcElectronInvoice\\Functions\\setInvoiceNumberOnOrderCompleted',
                'priority'      => 20,
                'accepted_args' => 3,
            ),
            array(
                'filter'        => 'woocommerce_order_status_changed',
                'callback'      => 'WcElectronInvoice\\Xml\\CreateXml::createXMLOnOrderCompleted',
                'priority'      => PHP_INT_MAX,
                'accepted_args' => 3,
            ),
            array(
                'filter'   => 'woocommerce_refund_created',
                'callback' => 'WcElectronInvoice\\Functions\\setInvoiceNumberOnOrderRefund',
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_refund_created',
                'callback' => 'WcElectronInvoice\\Xml\\CreateXml::createXMLOnOrderCompleted',
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_admin_order_data_after_billing_address',
                'callback' => array($wc_el_inv_invoiceFields, 'viewBillingFieldsFilter'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_admin_order_data_after_order_details',
                'callback' => array($wc_el_inv_invoiceFields, 'editGeneralFieldsFilter'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_admin_order_data_after_order_details',
                'callback' => array($wc_el_inv_invoiceFields, 'missingFiscalDataOrderNotice'),
                'priority' => 15,
            ),
            array(
                'filter'   => 'woocommerce_admin_order_items_after_refunds',
                'callback' => array($wc_el_inv_invoiceFields, 'editInvoiceDataOrderRefund'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_admin_order_totals_after_refunded',
                'callback' => array($wc_el_inv_invoiceFields, 'refundedPaymentMethod'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_process_shop_order_meta',
                'callback' => array($wc_el_inv_invoiceFields, 'saveOrderMetaBox'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_process_shop_order_meta',
                'callback' => array($wc_el_inv_invoiceFields, 'saveRefundMetaBox'),
                'priority' => 20,
            ),

            /**
             * Add product panel data @since 3.0.0
             */
            array(
                'filter'   => 'woocommerce_product_data_panels',
                'callback' => array($wc_el_inv_wcTabs, 'wooCommerceProductDataPanel'),
                'priority' => 20,
            ),

            /**
             * Store product meta data @since 3.0.0
             */
            array(
                'filter'   => 'woocommerce_process_product_meta',
                'callback' => array($wc_el_inv_wcTabs, 'storeProductData'),
                'priority' => 20,
            ),

            /**
             * Quick Edit
             *
             * Quick Edit Featured display @since 2.5.2
             * Quick Edit Featured store   @since 2.5.2
             */
            array(
                'filter'        => 'manage_product_posts_custom_column',
                'callback'      => 'WcElectronInvoice\\WooCommerce\\Product\\QuickEditProduct::customColumn',
                'priority'      => 20,
                'accepted_args' => 2,
            ),

            array(
                'filter'        => 'quick_edit_custom_box',
                'callback'      => array($wc_el_inv_quickEdit, 'display'),
                'priority'      => 10,
                'accepted_args' => 2,
            ),
            array(
                'filter'        => 'bulk_edit_custom_box',
                'callback'      => array($wc_el_inv_quickEdit, 'displayBulk'),
                'priority'      => 10,
                'accepted_args' => 2,
            ),
            array(
                'filter'        => 'save_post',
                'callback'      => array($wc_el_inv_quickEdit, 'store'),
                'priority'      => 10,
                'accepted_args' => 2,
            ),

            /**
             * Add orders column @since 3.0.0
             */
            array(
                'filter'        => 'manage_woocommerce_page_wc-orders_custom_column',
                'callback'      => function ($column, $item) use ($wc_el_inv_invoiceFields) {
                    if ('billing_address' === $column) {
                        $wc_el_inv_invoiceFields->editGeneralFieldsFilter($item, false, false);

                        do_action('wc_el_inv-after_billing_address_wc-orders_custom_column', $item);
                    }
                },
                'priority'      => 20,
                'accepted_args' => 2,
            ),

            // Order notice
            array(
                'filter'   => 'admin_notices',
                'callback' => function () {
                    $screen = get_current_screen();

                    if (! isset($screen->post_type) || $screen->post_type !== 'shop_order') {
                        return;
                    }

                    // Controlla se i prezzi sono salvati IVA inclusa
                    if (get_option('woocommerce_prices_include_tax') === 'yes') {
                        echo sprintf(
                            '<div class="notice notice-warning pop-notice" style="margin-top:15px;"><p><strong>%s</strong> %s<br>%s<br><a href="%s" target="_blank">%s</a></p></div>',
                            esc_html_x('Warning:', 'iva_included_notice', WC_EL_INV_TEXTDOMAIN),
                            wp_kses(_x('Product prices are set as <u>tax inclusive</u>.', 'iva_included_notice', WC_EL_INV_TEXTDOMAIN), ['u' => []]),
                            esc_html_x('Invoice totals may not match the order totals.', 'iva_included_notice', WC_EL_INV_TEXTDOMAIN),
                            esc_url(\WcElectronInvoice\Functions\docsUrl('guides/configuration/woocommerce-tax-settings/')),
                            esc_html_x('Learn why', 'iva_included_notice', WC_EL_INV_TEXTDOMAIN)
                        );
                    }
                },
                'priority' => 10,
            ),
            array(
                'filter'   => 'admin_notices',
                'callback' => function () {
                    if (! function_exists('get_current_screen')) {
                        return;
                    }

                    $screen = get_current_screen();
                    if (! $screen) {
                        return;
                    }

                    $screenId   = isset($screen->id) ? (string)$screen->id : '';
                    $postType   = isset($screen->post_type) ? (string)$screen->post_type : '';
                    $isWooOrderScreen = 'shop_order' === $postType
                        || 'woocommerce_page_wc-orders' === $screenId
                        || 'wc-orders' === \WcElectronInvoice\Admin\AdminRoute::page();

                    if (! $isWooOrderScreen) {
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

            /**
             * Remember the document data of the order before WooCommerce's own order-data meta
             * box (and this plugin's own admin order fields) write the posted fields to it, to
             * tell afterwards whether the files already generated are still valid.
             *
             * woocommerce_process_shop_order_meta is the action WooCommerce fires - from both
             * the legacy post-based order screen (WC_Admin_Meta_Boxes::save_meta_boxes(), on
             * save_post) and the HPOS order screen (Internal\Admin\Orders\Edit::
             * handle_order_update()) - to let every meta box save its own fields; this plugin's
             * own InvoiceFields::saveOrderMetaBox() is already hooked on it at priority 20, and
             * WooCommerce's own WC_Meta_Box_Order_Data::save() (which sets the billing props and
             * calls $order->save(), the save that in turn fires woocommerce_update_order below)
             * runs at priority 40. Priority 1 here guarantees this runs before either.
             */
            array(
                'filter'        => 'woocommerce_process_shop_order_meta',
                'callback'      => function ($orderID) {
                    if (! $orderID || ! is_admin()) {
                        return;
                    }

                    \WcElectronInvoice\Functions\rememberDocumentData((int)$orderID);
                },
                'priority'      => 1,
                'accepted_args' => 1,
            ),

            /**
             * Note the bulk action WooCommerce applies to orders, so the PDF email attachment is skipped on a bulk
             * "mark completed".
             */
            array(
                'filter'        => 'woocommerce_bulk_action_ids',
                'callback'      => array('\\WcElectronInvoice\\Pdf\\CreatePdf', 'rememberBulkOrderAction'),
                'priority'      => 1,
                'accepted_args' => 3,
            ),

            /**
             * Delete meta xml/pdf url and file on order update, for the documents not sent yet
             */
            array(
                'filter'        => 'woocommerce_update_order',
                'callback'      => function ($orderID) {
                    if (! $orderID) {
                        return;
                    }

                    // Only the order edit screen of WooCommerce, which saves with its own nonce, asks to clear them. The
                    // classic screen sends `woocommerce_meta_nonce` ('woocommerce_save_data'), the custom orders table
                    // screen the generic `_wpnonce` ('update-order_{$orderID}'); either is verified here before the
                    // form is read, together with the capability to edit orders.
                    if (! isset($_POST['woocommerce_meta_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])), 'woocommerce_save_data')) {
                        if (! isset($_POST['_wpnonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'update-order_' . $orderID)) {
                            return;
                        }
                    }
                    if (! current_user_can('edit_shop_orders')) {
                        return;
                    }

                    if (! isset($_POST['action']) || 'edit_order' !== sanitize_text_field(wp_unslash($_POST['action']))) {
                        return;
                    }

                    $orderAction = isset($_POST['wc_order_action']) ? sanitize_key((string)wp_unslash($_POST['wc_order_action'])) : '';
                    if (in_array($orderAction, [
                        'send_order_details',
                        'send_order_details_admin',
                    ], true)) {
                        return;
                    }

                    // The files already generated are rebuilt on the next request for every document not sent
                    // yet, whether or not the fiscal data changed; the ones of a sent document stay, only
                    // "Annulla" lets them be built again (#387).
                    $order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($orderID,
                        'woocommerce');
                    if (! $order) {
                        return;
                    }

                    // Deleting a meta saves the order, which fires this hook again.
                    static $clearing = false;
                    if ($clearing) {
                        return;
                    }

                    $clearing = true;
                    try {
                        \WcElectronInvoice\Functions\clearUnsentDocumentAttachmentCache($order);
                    } finally {
                        $clearing = false;
                    }
                },
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            // Order status change hooks of the invoice channels this package does not target (SdI, Zoho): see
            // inc/other-channels/hooks-wc-admin.php, which a channel-vertical package leaves out.
            ...(\WcElectronInvoice\Functions\packageShips('other-channels')
                ? include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/hooks-wc-admin.php')
                : []),

            /**
             * PEPPOL via POP
             * Cron Jobs on order status change
             */
            array(
                'filter'        => 'woocommerce_order_status_changed',
                'callback'      => function ($orderID, $from, $to) {
                    if (! \WcElectronInvoice\Integrations::isInvoiceChannelActive(\WcElectronInvoice\Integrations::CHANNEL_PEPPOL)) {
                        return;
                    }

                    \WcElectronInvoice\PeppolApi::changeStatus($orderID, $from, $to);
                },
                'priority'      => 10,
                'accepted_args' => 3,
            ),

            /**
             * POP to Webhook
             * Cron Jobs on order status change
             */
            array(
                'filter'        => 'woocommerce_order_status_changed',
                'callback'      => function ($orderID, $from, $to) {
                    \WcElectronInvoice\Functions\webHookScheduledCron($orderID, $from, $to);
                },
                'priority'      => 10,
                'accepted_args' => 3,
            ),

            /**
             * Refund action for SdI via POP and Webhook
             */
            array(
                'filter'   => 'wc_el_inv-after_refund_order_item_td',
                'callback' => function ($refundID) {
                    // Closes the refund row the hook runs in and opens one for the buttons; the row that follows the hook closes it.
                    $output = '</tr><tr class="refund wc_el_inv__refund-invoice pop_sdi_and_webhook_actions"><td></td><td colspan="7">';
                    $output .= Integrations::appendConfiguredActions('', $refundID);
                    $output .= '</td>';

                    echo wp_kses($output, \WcElectronInvoice\Functions\adminActionsAllowedHtml());
                },
                'priority' => 30,
            ),
        ),
        'filter' => array(
            /**
             * WooCommerce
             *
             * - customer fields                  @since 1.0.0
             * - billing fields                   @since 1.0.0
             * - ajax customer fields             @since 1.0.0
             * - general setting invoice fields   @since 1.0.0
             * - general setting invoice sanitize @since 1.0.0
             * - wc general notice                @since 1.0.0
             */
            array(
                'filter'   => 'woocommerce_customer_meta_fields',
                'callback' => array($wc_el_inv_invoiceFields, 'customerFieldsFilter'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'woocommerce_admin_billing_fields',
                'callback' => array($wc_el_inv_invoiceFields, 'editBillingFieldsFilter'),
                'priority' => 20,
            ),
            array(
                'filter'        => 'woocommerce_ajax_get_customer_details',
                'callback'      => array($wc_el_inv_invoiceFields, 'foundCustomerMeta'),
                'priority'      => 20,
                'accepted_args' => 3,
            ),

            /**
             * Add product tab @since 1.0.0
             */
            array(
                'filter'   => 'woocommerce_product_data_tabs',
                'callback' => 'WcElectronInvoice\\WooCommerce\\Product\\Tabs::wooCommerceTabsFilter',
                'priority' => 20,
            ),

            /**
             * Add product column @since 3.0.0
             */
            array(
                'filter'   => 'manage_edit-product_columns',
                'callback' => 'WcElectronInvoice\\WooCommerce\\Product\\QuickEditProduct::reverseChargeColumn',
                'priority' => 20,
            ),
        ),
    ),
);

add_filter('wc_el_inv-filters_admin', function ($filtersAdmin) use ($wc_el_inv_filters) {

    $filtersAdmin['admin']['action'] = array_merge($filtersAdmin['admin']['action'], $wc_el_inv_filters['admin']['action']);
    $filtersAdmin['admin']['filter'] = array_merge($filtersAdmin['admin']['filter'], $wc_el_inv_filters['admin']['filter']);

    return $filtersAdmin;
}, 10, 1);
