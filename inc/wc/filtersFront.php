<?php
/**
 * filtersFront.php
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

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// if WooCommerce isn't active, do not add any filters
if (! \WcElectronInvoice\Functions\isWooCommerceActive()) {
    return;
}

$wc_el_inv_fields        = include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/billingFields.php');
$wc_el_inv_endPointApi   = new \WcElectronInvoice\EndPoint\Endpoints();
$wc_el_inv_optionPage    = \WcElectronInvoice\Admin\Settings\OptionPage::init();
$wc_el_inv_invoiceFields = new \WcElectronInvoice\WooCommerce\Fields\InvoiceFields((array)$wc_el_inv_fields, $wc_el_inv_optionPage);

//
//  array(
//      'filter'        => ''
//      'callback'      => ''
//      'priority'      => ''
//      'accepted_args' => ''
//  )
//
$wc_el_inv_filtersFront = array(
    'front' => array(
        'action' => array(
            /**
             * Validation checkout for payment_method (ppec_paypal, ppcp-gateway)
             */
            array(
                'filter'        => 'woocommerce_after_checkout_validation',
                'callback'      => array($wc_el_inv_invoiceFields, 'validation'),
                'priority'      => 20,
                'accepted_args' => 2,
            ),
            // One message for a required tax code left empty: after WooCommerce validated the fields.
            array(
                'filter'        => 'woocommerce_after_checkout_validation',
                'callback'      => array($wc_el_inv_invoiceFields, 'dropDuplicateTaxCodeError'),
                'priority'      => 99,
                'accepted_args' => 2,
            ),
            // The customer profile keeps its tax code when the order does not own one (company, receipt, field not
            // on screen), and its VAT number and recipient code when the order is not a company or freelance one that
            // sees them. The first filter reads what the customer posted before the others change it.
            array(
                'filter'        => 'woocommerce_checkout_posted_data',
                'callback'      => array($wc_el_inv_invoiceFields, 'rememberClassicProfileTaxCode'),
                'priority'      => 1,
                'accepted_args' => 1,
            ),
            // Peppol and KSeF shops: a tax code posted for a country where the field is not shown is dropped.
            array(
                'filter'        => 'woocommerce_checkout_posted_data',
                'callback'      => array($wc_el_inv_invoiceFields, 'dropClassicHiddenCountryTaxCode'),
                'priority'      => 2,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'woocommerce_checkout_update_customer',
                'callback'      => array($wc_el_inv_invoiceFields, 'keepProfileTaxCode'),
                'priority'      => 20,
                'accepted_args' => 2,
            ),
            array(
                'filter'        => 'default_checkout_billing_tax_code',
                'callback'      => array($wc_el_inv_invoiceFields, 'prefillTaxCode'),
                'priority'      => 20,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'woocommerce_order_details_after_customer_address',
                'callback'      => array($wc_el_inv_invoiceFields, 'renderTaxInformationAfterBillingAddress'),
                'priority'      => 30,
                'accepted_args' => 2,
            ),

            /**
             * WooCommerce
             *
             * - checkout process @since 1.0.0
             * - address process @since 1.0.0
             */
            array(
                'filter'   => array(
                    'woocommerce_before_checkout_process',
                    'woocommerce_checkout_process',
                    'woocommerce_after_save_address_validation',
                ),
                'callback' => array($wc_el_inv_invoiceFields, 'process'),
                'priority' => 20,
            ),

            /**
             * Add custom meta for check shipping to different address
             *
             * @since 1.0.0
             */
            array(
                'filter'        => 'woocommerce_checkout_order_processed',
                'callback'      => array($wc_el_inv_invoiceFields, 'haveShippingAddress'),
                'priority'      => 20,
                'accepted_args' => 3,
            ),

            /**
             * - WC auto completed and processing order - Set the invoice number if necessary
             *
             * @since 1.0.0
             */
            array(
                'filter'   => array(
                    'woocommerce_payment_complete',
                    'woocommerce_pre_payment_complete',
                    'woocommerce_order_status_completed',
                    'woocommerce_order_status_processing',
                ),
                'callback' => 'WcElectronInvoice\\Functions\\setInvoiceNumberOnOrderAutoCompleted',
                'priority' => 10,
            ),

            array(
                'filter'   => array(
                    'woocommerce_payment_complete',
                    'woocommerce_pre_payment_complete',
                    'woocommerce_order_status_completed',
                ),
                'callback' => 'WcElectronInvoice\\Xml\\CreateXml::createXMLOnOrderCompleted',
                'priority' => 10,
            ),

            /**
             * Action front WC orders
             * - REST route for invoice/receipt PDF
             * - Create invoice/receipt PDF
             */
            array(
                'filter'   => 'rest_api_init',
                'callback' => function () {
                    register_rest_route('pop-wp/v1', '/invoice/(?P<order_id>\d+)', [
                        'methods'             => 'GET',
                        'callback'            => function ($request) {
                            // The permission_callback below has already checked this same id and provider: the
                            // provider is explicit and registered (never inferred), and the order loaded here is the
                            // one it checked. Both read the provider through the same function, so they cannot differ.
                            $orderID    = (int)$request['order_id'];
                            $params     = $request->get_params();
                            $provider   = \WcElectronInvoice\Functions\validOrderPdfProvider($params['provider'] ?? '');
                            $action     = isset($params['action']) && is_scalar($params['action']) ? sanitize_key((string)$params['action']) : '';
                            $nonce      = isset($params['nonce']) && is_scalar($params['nonce']) ? sanitize_text_field((string)$params['nonce']) : '';
                            $orderQuery = \WcElectronInvoice\Providers\OrderQuery::instance();

                            if ('' === $provider || ('invoice_pdf' !== $action && 'receipt_pdf' !== $action)) {
                                return new WP_Error('invalid_provider', __('Invalid provider parameter.', WC_EL_INV_TEXTDOMAIN), ['status' => 400]);
                            }

                            try {
                                $order = $orderQuery->getProviderOrder($orderID, $provider);
                            } catch (\Throwable $e) {
                                return new WP_Error('invalid_provider', __('Invalid provider parameter.', WC_EL_INV_TEXTDOMAIN), ['status' => 400]);
                            }

                            if (! is_object($order)) {
                                return new WP_Error('order_not_found', __('Order not found for provider.', WC_EL_INV_TEXTDOMAIN), ['status' => 404]);
                            }

                            $choiceTypeModifier = $order->get_meta('_billing_choice_type');

                            $type = 'invoice';
                            if (is_subclass_of($order,
                                    '\WcElectronInvoice\Providers\Order') && 'receipt' === $choiceTypeModifier) {
                                $type = 'receipt';
                            }

                            $key      = WcElectronInvoice\Admin\Settings\OptionPage::getK();
                            $url      = esc_url_raw(add_query_arg([
                                'shop_order'  => $orderID,
                                'provider'    => $provider,
                                'key'         => $key,
                                'format'      => 'pdf',
                                'choice_type' => $type,
                                'action'      => $action,
                                'nonce'       => $nonce,
                                // The loopback below is this same request, with the same visitor: the nonce it is checked with
                                // before anything else of it is read (see the "wp" callback further down).
                                'wc_el_inv_loopback' => wp_create_nonce('wc_el_inv_pop_invoice_loopback'),
                                'route'       => $request->get_route(),
                                'v'           => time(),
                            ], site_url('/')));
                            $response = wp_remote_get($url,
                                \WcElectronInvoice\Functions\getSessionCookieArgs('application/pdf', 'front'));

                            if (is_wp_error($response)) {
                                return new WP_Error('pdf_error', 'PDF recovery error', ['status' => 500]);
                            }

                            $pdfOutput = wp_remote_retrieve_body($response);

                            // With the "HTML documents" option on, the answer is an HTML page by design (the same
                            // value CloudApi reads): that case is served as it always was. Otherwise anything that is
                            // not a PDF (a redirect, a home or login page, an error, an empty answer) is an error,
                            // not a file that cannot be opened. The customer gets the generic message; the details
                            // go to the log only.
                            if ('on' !== \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('invoice_html') &&
                                ! \WcElectronInvoice\Functions\isPdfDocumentResponse(wp_remote_retrieve_response_code($response), $pdfOutput)
                            ) {
                                \WcElectronInvoice\Functions\log(sprintf(
                                    'PDF route, order %d: the internal request did not return a PDF (%s)',
                                    $orderID,
                                    \WcElectronInvoice\Functions\describeResponseForLog(
                                        wp_remote_retrieve_response_code($response),
                                        wp_remote_retrieve_header($response, 'content-type'),
                                        $pdfOutput
                                    )
                                ));

                                return new WP_Error('pdf_error', 'PDF recovery error', ['status' => 502]);
                            }

                            $headers   = wp_remote_retrieve_headers($response);
                            $filename  = 'invoice.pdf';
                            // With the option "Generate proforma in HTML" on, the body is the proforma page, not a PDF
                            // (the value popApi() reads, not a guess from the body).
                            $htmlProforma = 'on' === \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('invoice_html');

                            if (isset($headers['content-disposition']) &&
                                preg_match('/filename="?([^"]+)"?/i', $headers['content-disposition'], $matches)
                            ) {
                                $filename = sanitize_file_name($matches[1]);
                            }
                            if (ob_get_length()) {
                                ob_end_clean();
                            }

                            // The PDF is a download (application/pdf); the proforma page is shown (text/html, inline).
                            // The headers of both are in customerInvoiceResponseHeaders(); the function that prints the
                            // body adds nosniff and, for the page, the Content-Security-Policy.
                            foreach (\WcElectronInvoice\Functions\customerInvoiceResponseHeaders(
                                $htmlProforma,
                                $filename,
                                strlen($pdfOutput),
                                (string)get_option('blog_charset')
                            ) as $headerLine) {
                                header($headerLine);
                            }

                            \WcElectronInvoice\Functions\emitDocumentBody((string)$pdfOutput);
                            exit;
                        },
                        'permission_callback' => function ($request) {
                            $params = $request->get_params();
                            $action = $params['action'] ?? '';

                            if ('invoice_pdf' !== $action && 'receipt_pdf' !== $action) {
                                return false;
                            }

                            // The provider must be named in the request and registered: it is part of what the nonce is
                            // bound to and of the order that is checked, so it is never guessed here or in the callback.
                            $provider = \WcElectronInvoice\Functions\validOrderPdfProvider($params['provider'] ?? '');
                            $nonce    = isset($params['nonce']) && is_scalar($params['nonce']) ? sanitize_text_field((string)$params['nonce']) : null;

                            return \WcElectronInvoice\Functions\currentUserCanAccessOrderPdf(
                                (int)$request['order_id'],
                                $provider,
                                $nonce
                            );
                        },
                    ]);
                },
                'priority' => 10,
            ),
            array(
                'filter'   => 'wp',
                'callback' => function () {
                    // The loopback request of the REST route above carries a nonce of its own: nothing else is read
                    // before it is verified, which keeps this callback out of every other page view. The customer
                    // link to the PDF then carries the nonce minted for that one order (the REST route that serves
                    // it checks who may ask first).
                    if (! isset($_GET['wc_el_inv_loopback']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['wc_el_inv_loopback'])), 'wc_el_inv_pop_invoice_loopback')) {
                        return;
                    }

                    $orderID = isset($_GET['shop_order']) && is_scalar($_GET['shop_order']) ? absint(wp_unslash($_GET['shop_order'])) : 0;
                    $nonce   = isset($_GET['nonce']) && is_scalar($_GET['nonce']) ? sanitize_text_field(wp_unslash((string)$_GET['nonce'])) : '';
                    if (! $orderID || '' === $nonce) {
                        return;
                    }
                    // The nonce was minted for one order id of one provider: find which one (only the registered
                    // providers are tried), then require that the request names that same provider. The provider
                    // of the request is read after the nonce, never before.
                    $nonceProvider = '';
                    foreach (array_keys(\WcElectronInvoice\Providers\OrderQuery::instance()->get_providers()) as $candidateProvider) {
                        if (wp_verify_nonce($nonce, \WcElectronInvoice\Functions\orderPdfNonceAction($orderID, (string)$candidateProvider))) {
                            $nonceProvider = (string)$candidateProvider;
                            break;
                        }
                    }
                    if ('' === $nonceProvider) {
                        return;
                    }

                    $provider   = isset( $_GET['provider'] ) && is_scalar( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : false;
                    if ($provider !== $nonceProvider) {
                        return;
                    }
                    $key        = isset( $_GET['key'] ) && is_scalar( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : false;
                    $format     = isset( $_GET['format'] ) && is_scalar( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : false;
                    $choiceType = isset( $_GET['choice_type'] ) && is_scalar( $_GET['choice_type'] ) ? sanitize_key( wp_unslash( $_GET['choice_type'] ) ) : false;
                    $action     = isset( $_GET['action'] ) && is_scalar( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : false;
                    $route      = isset( $_GET['route'] ) && is_scalar( $_GET['route'] ) ? sanitize_text_field( wp_unslash( $_GET['route'] ) ) : false;

                    if ($route === "/pop-wp/v1/invoice/{$orderID}" &&
                        $provider && $key && $format && $choiceType &&
                        ('invoice_pdf' === $action || 'receipt_pdf' === $action)
                    ) {
                        // Filter XML data and create PDF
                        add_filter('wc_el_inv-xml_data_filter', 'WcElectronInvoice\\Pdf\\CreatePdf::create');
                        \WcElectronInvoice\Xml\ExportRequest::activate([
                            'shop_order'  => $orderID,
                            'provider'    => $provider,
                            'key'         => $key,
                            'format'      => $format,
                            'choice_type' => $choiceType,
                            'nonce'       => $nonce,
                        ]);
                        $xml = new \WcElectronInvoice\Xml\BuildXml();
                        $xml->send();
                        exit();
                    }
                },
                'priority' => 10,
            ),

            // Auto-completed order hooks of the invoice channels this package does not target (SdI, Zoho): see
            // inc/other-channels/hooks-wc-front.php, which a channel-vertical package leaves out.
            ...(\WcElectronInvoice\Functions\packageShips('other-channels')
                ? include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/hooks-wc-front.php')
                : []),

            /**
             * PEPPOL via POP
             * Cron Jobs on order auto completed
             */
            array(
                'filter'        => array(
                    'woocommerce_payment_complete',
                    'woocommerce_payment_complete_order_status_completed',
                    'woocommerce_payment_complete_order_status_processing',
                    'woocommerce_order_status_completed',
                    'woocommerce_order_status_processing',
                ),
                'callback'      => function ($orderID) {
                    if (! \WcElectronInvoice\Integrations::isInvoiceChannelActive(\WcElectronInvoice\Integrations::CHANNEL_PEPPOL)) {
                        return;
                    }

                    \WcElectronInvoice\PeppolApi::autoCompleted($orderID);
                },
                'priority'      => 10,
                'accepted_args' => 1,
            ),

            /**
             * POP to Webhook
             * Cron Jobs on order auto completed
             */
            array(
                'filter'   => array(
                    'woocommerce_payment_complete',
                    'woocommerce_payment_complete_order_status_completed',
                    'woocommerce_payment_complete_order_status_processing',
                    'woocommerce_order_status_completed',
                    'woocommerce_order_status_processing',
                ),
                'callback' => function ($orderID) {
                    \WcElectronInvoice\Functions\webHookScheduledCron($orderID);
                },
                'priority' => 10,
            ),

        ),
        'filter' => array(
            /**
             * Filter Order Json Data
             */
            array(
                'filter'   => array(
                    'wc_el_inv-orders_json_data',
                    'wc_el_inv-orders_refund_json_data',
                ),
                'callback' => 'WcElectronInvoice\\Xml\\CreateXml::filterData',
                'priority' => 10,
            ),

            /**
             * WooCommerce
             *
             * - my account formatted address      @since 1.0.0
             * - billing fields                     @since 1.0.0
             * - formatted address replacements    @since 1.0.0
             * - my account order action           @since 1.0.0
             */
            array(
                'filter'        => 'woocommerce_billing_fields',
                'callback'      => array($wc_el_inv_invoiceFields, 'billingAddressFields'),
                'priority'      => PHP_INT_MAX,
                'accepted_args' => 3,
            ),
            array(
                'filter'        => 'woocommerce_order_formatted_billing_address',
                'callback'      => array($wc_el_inv_invoiceFields, 'orderFormattedBillingAddress'),
                'priority'      => 20,
                'accepted_args' => 2,
            ),
            array(
                'filter'        => 'woocommerce_my_account_my_address_formatted_address',
                'callback'      => array($wc_el_inv_invoiceFields, 'myAccountFormattedAddress'),
                'priority'      => 20,
                'accepted_args' => 3,
            ),
            array(
                'filter'        => 'woocommerce_filter_fields_for_order_confirmation',
                'callback'      => array($wc_el_inv_invoiceFields, 'filterOrderConfirmationFields'),
                'priority'      => 20,
                'accepted_args' => 5,
            ),
            array(
                'filter'        => 'render_block',
                'callback'      => array($wc_el_inv_invoiceFields, 'appendTaxInformationToOrderConfirmationBillingBlock'),
                'priority'      => 20,
                'accepted_args' => 2,
            ),
            array(
                'filter'        => 'woocommerce_my_account_my_orders_actions',
                'callback'      => array($wc_el_inv_invoiceFields, 'actionsFront'),
                'priority'      => 20,
                'accepted_args' => 2,
            ),
        ),
    ),
);

add_filter('wc_el_inv-filters_front', function ($filters) use ($wc_el_inv_filtersFront) {
    $filters['front']['action'] = array_merge($filters['front']['action'], $wc_el_inv_filtersFront['front']['action']);
    $filters['front']['filter'] = array_merge($filters['front']['filter'], $wc_el_inv_filtersFront['front']['filter']);

    return $filters;
}, 10, 1);
