<?php
/**
 * CreatePdf.php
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

namespace WcElectronInvoice\Pdf;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Integrations;
use WcElectronInvoice\Plugin;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\WooCommerce\Fields\GeneralFields;
use WcElectronInvoice\Xml\CreateXml;
use WcElectronInvoice\Xml\CreditNoteNotSupportedException;
use WcElectronInvoice\Xml\CreditNoteSupport;
use WcElectronInvoice\Xml\ExportRequest;
use function WcElectronInvoice\Functions\disableInvoiceOnOrderTotalZero;
use function WcElectronInvoice\Functions\getPostType;

/**
 * Class CreatePdf
 *
 * @since  1.0.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class CreatePdf
{
    /**
     * List type
     *
     * @since 1.0.0
     */
    const LIST_TYPE = 'shop_order';

    /**
     * The bulk action WooCommerce is applying to the orders of the list in this request, or an empty string.
     *
     * @since 7.1.0
     *
     * @var string
     */
    private static $bulkOrderAction = '';

    /**
     * Remember the bulk action WooCommerce is about to apply to orders.
     *
     * Hooked on "woocommerce_bulk_action_ids", which WooCommerce applies, with the action it was asked for, before it
     * changes any order (in the classic and in the custom-tables orders list): the status emails that follow can then
     * tell a bulk status change from a single one without anyone reading the request. The ids go back unchanged.
     *
     * @since 7.1.0
     *
     * @param mixed  $ids    The order ids.
     * @param mixed  $action The bulk action.
     * @param string $type   The kind of object the action applies to.
     *
     * @return mixed
     */
    public static function rememberBulkOrderAction($ids, $action = '', $type = '')
    {
        if ('order' === $type) {
            self::$bulkOrderAction = is_string($action) ? sanitize_key($action) : '';
        }

        return $ids;
    }

    /**
     * CreatePdf constructor.
     *
     * @since  1.0.0
     */
    public function __construct()
    {
        /* ... */
    }

    /**
     * Progressive file number
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    public static function progressiveFileNumber($ordersData)
    {
        // Controlla che $ordersData sia un oggetto con proprietà 'id'
        if (! is_object($ordersData) || ! property_exists($ordersData, 'id')) {
            return '';
        }

        $documentType = $ordersData->document_type ?? $ordersData->order_type ?? 'shop_order';
        $parentId     = $ordersData->parent_id ?? 0;
        $order        = \WcElectronInvoice\Functions\resolveProviderDocument(
            $ordersData->id,
            $ordersData->provider,
            (string)$documentType,
            $parentId
        );
        if (! $order) {
            return '';
        }

        $offset = 1000000; // offset

        $number = $order->get_order_number_invoice();
        if ($order instanceof \WcElectronInvoice\Providers\OrderRefund) {
            $number = $order->get_meta("refund_number_invoice-{$order->get_id()}");
        }

        $number = (int)$number;

        if ($number >= 1) {
            $dateCompleted = $order->get_date_completed();
            if(is_object($dateCompleted)) {
                $number = $number + (int)$dateCompleted->format('i');
            }
            $number = base_convert($number, 10, 36);
        } else {
            $dateCompleted = $order->get_date_completed();
            if(is_object($dateCompleted)) {
                $number = $number + $order->get_id() + (int)$dateCompleted->format('i');
            }
            $number = base_convert($number, 10, 36);
        }

        $number = substr($number, -5);
        $number = str_pad($number, 5, '0', STR_PAD_LEFT);

        $number = apply_filters('wc_el_inv-invoice_progressive_file_number', $number, $order->get_id(), 'pdf');

        return strtoupper($number);
    }

    /**
     * Remove Sent Invoice attachment file
     *
     * @return bool
     * @since 1.0.0
     *
     */
    public function removeSentInvoice($return, $emilID, $emailObj)
    {
        if (is_subclass_of($emailObj, 'WC_Email') && 'customer_completed_order' === $emilID) {
            // Get xml file
            $tempPDF = glob(
                \WcElectronInvoice\Functions\getSecureTempDir('pdf') . '*'
            );

            if (! empty($tempPDF) && count($tempPDF) > 1) {
                foreach ($tempPDF as $file) {
                    if (file_exists($file) && is_file($file)) {
                        $info = pathinfo($file);
                        if ('index' === $info['filename'] && 'php' === $info['extension']) {
                            continue;
                        }
                        if ('invoice' !== $info['filename']) {
                            wp_delete_file($file);
                        }
                    }
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Attachments Pdf To Email (WooCommerce provider)
     *
     * Always returns a list of file paths, as the "woocommerce_email_attachments" filter expects. When the PDF
     * cannot be created (the request that renders it fails, answers with something that is not a PDF, the file
     * cannot be written...) the attachments that came in are returned untouched, so the email goes out without the
     * PDF, and the reason is written to the log (WP_DEBUG only, no secrets). It never returns an error page as an
     * attachment and never stops the email with wp_die().
     *
     * @param array|string $attachments The attachments of the email so far.
     * @param string       $emailID
     * @param mixed        $order
     *
     * @return array
     * @since 1.0.0
     *
     */
    public function attachmentsPdfToEmail($attachments, $emailID, $order)
    {
        $provider    = 'woocommerce';
        $attachments = self::normalizeAttachments($attachments);

        // Order null and not support email id, return!
        $wcOrderClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');
        if (! $order instanceof $wcOrderClass && ! in_array($emailID, array(
                'send_order_details',
                'customer_invoice',
                'customer_completed_order',
                'custom_email_completed_order_pdf_invoice',
                'custom_email_completed_order_pdf_receipt',
            ))) {
            // Expected case, not an error: WooCommerce sends many emails that are not about an order
            // (new account, verify email, payment gateway enabled). Nothing to attach, nothing to log.
            return $attachments;
        }

        // Send attachments via email ?
        $active          = OptionPage::init()->getOptions('invoice_via_email');
        $forceAttachment = in_array($emailID, array(
            'custom_email_completed_order_pdf_invoice',
            'custom_email_completed_order_pdf_receipt',
        ), true);

        // Not send/create attachments for the bulk action
        if ('mark_completed' === self::$bulkOrderAction) {
            return $attachments;
        }

        if ('on' !== $active && ! $forceAttachment) {
            return $attachments;
        }

        $order = OrderQuery::instance()->getProviderOrder($order->get_id(), $provider);
        // check if all variables properly set
        if (! is_object($order) || ! isset($emailID)) {
            return $attachments;
        }

        // Skip User emails
        if ($order instanceof \WP_User) {
            return $attachments;
        }

        if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order')) {
            return $attachments;
        }

        // Disable invoice order PDF email whit total zero
        if (disableInvoiceOnOrderTotalZero($order)) {
            return $attachments;
        }

        $orderID = $order->get_id();

        if (! $orderID) {
            return $attachments;
        }

        // Skip if order not completed
        if (! $order->has_status('completed')) {
            return $attachments;
        }

        // do not process low stock notifications, user emails etc!
        if (in_array($emailID, array(
                'no_stock',
                'low_stock',
                'backorder',
                'customer_new_account',
                'customer_reset_password',
            )) || getPostType($orderID) !== self::LIST_TYPE) {
            return $attachments;
        }

        // Default email ID
        $allowedEmailID = array(
            'send_order_details',
            'customer_invoice',
            'customer_completed_order',
            'custom_email_completed_order_pdf_invoice',
            'custom_email_completed_order_pdf_receipt',
        );

        /**
         * Filter wc email id for allowed attachment
         */
        $allowedEmailID = apply_filters('wc_el_inv-allowed_email_id_for_attachment', $allowedEmailID, $orderID);

        if (in_array($emailID, $allowedEmailID, true)) {
            if (\WcElectronInvoice\Functions\packageShips('germany-bundle') && Integrations::isGermanyBundleContext()) {
                return \WcElectronInvoice\GermanyBundle::completedOrderAttachments($order);
            }

            try {

                // Pdf type conditions
                switch ($emailID) {
                    default :
                    case 'custom_email_completed_order_pdf_invoice':
                        $type = 'invoice';
                        break;
                    case 'custom_email_completed_order_pdf_receipt':
                        $type = 'receipt';
                        break;
                }

                // Invoice or Receipt
                $choiceTypeModifier = $order->get_meta('_billing_choice_type');
                if (is_subclass_of($order, '\WcElectronInvoice\Providers\Order') && 'receipt' === $choiceTypeModifier) {
                    $type = 'receipt';
                }

                if (false === apply_filters('wc_el_inv-use_external_attachments', false)) {
                    $pdfOutput = $this->requestPdfBody($orderID, $provider, $type);
                } else {
                    // Filter for external attachments
                    $pdfOutput = apply_filters('wc_el_inv-attachments_invoice_pdf_output', null, $order->get_id());
                }

                // File name, only worth building when there is a PDF to attach
                $fileName = '';
                if (self::isPdfBody($pdfOutput)) {
                    $data           = new \stdClass();
                    $data->id       = $orderID;
                    $data->provider = $provider;

                    $vatNumber = preg_replace('/^' . preg_quote(GeneralFields::getGeneralInvoiceOptionCountryState(),
                            '/') . '/',
                        '', GeneralFields::getGeneralInvoiceOptionVatNumber()
                    );
                    $fileName  = GeneralFields::getGeneralInvoiceOptionCountryState() . $vatNumber . '_' . self::progressiveFileNumber($data) . '.pdf';
                }

                return $this->buildAttachment($order, $fileName, $pdfOutput, $attachments);
            } catch (\Throwable $e) {
                // Whatever went wrong, the email still goes out with the attachments it had.
                \WcElectronInvoice\Functions\log(sprintf(
                    'Completed order email, order %d: the PDF attachment was skipped because of an error (%s: %s)',
                    $orderID,
                    get_class($e),
                    self::briefForLog($e->getMessage())
                ));

                return $attachments;
            }
        }

        return $attachments;
    }

    /**
     * Build Attachment
     *
     * Writes the PDF to the temporary folder and returns the list with its path. Always returns an array: when
     * $pdf is not a PDF (an error page, a login page, an empty answer...), or the file cannot be written, it
     * returns $originalAttachments and logs the reason, so the caller can send the email without the PDF.
     *
     * @param mixed $order               The provider order.
     * @param string $fileName           Name of the attached file.
     * @param mixed $pdf                 The body to attach, expected to be a PDF.
     * @param array $originalAttachments What to return when there is nothing to attach.
     *
     * @return array
     * @since  1.0.0
     *
     */
    public function buildAttachment($order, $fileName, $pdf, $originalAttachments = array())
    {
        $originalAttachments = self::normalizeAttachments($originalAttachments);
        $orderID             = is_object($order) && method_exists($order, 'get_id') ? (int)$order->get_id() : 0;

        if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order')) {
            \WcElectronInvoice\Functions\log(sprintf('Completed order email, order %d: the PDF attachment was skipped, the order is not a provider order', $orderID));

            return $originalAttachments;
        }

        if (! self::isPdfBody($pdf)) {
            \WcElectronInvoice\Functions\log(sprintf(
                'Completed order email, order %d: the PDF attachment was skipped, no PDF to attach (%s)',
                $orderID,
                self::describeBody($pdf)
            ));

            return $originalAttachments;
        }

        $pdfDir      = \WcElectronInvoice\Functions\getSecureTempDir('pdf');
        $scratchPath = $pdfDir . wp_generate_uuid4() . '.pdf';

        if (! \WcElectronInvoice\Functions\fsPutContents($scratchPath, $pdf)) {
            // Not wp_die(): a folder that cannot be written must not stop the email, it only goes without the PDF.
            \WcElectronInvoice\Functions\log(sprintf(
                'Completed order email, order %d: the PDF attachment was skipped, the temporary folder is not writable (%s)',
                $orderID,
                $pdfDir
            ));

            return $originalAttachments;
        }

        // Copy temp file
        $finalPath = $pdfDir . $fileName;
        $tempFile  = \WcElectronInvoice\Functions\fsCopy($scratchPath, $finalPath);

        \WcElectronInvoice\Functions\fsDelete($scratchPath);

        if (! $tempFile) {
            \WcElectronInvoice\Functions\log(sprintf(
                'Completed order email, order %d: the PDF attachment was skipped, the file could not be copied (%s)',
                $orderID,
                $pdfDir
            ));

            return $originalAttachments;
        }

        return array($finalPath);
    }

    /**
     * Ask the site for the PDF of an order (a request to the site itself) and return the body of the answer.
     *
     * Two ways in, the same ones the plugin already uses for the admin and for the customer link:
     * - the document endpoint of the admin, which needs the session of an administrator (the cookies of the
     *   running request), tried first when the running request is one;
     * - the customer link of the order, which needs only the nonce minted for that order. It is the one that works
     *   when the order is completed with no administrator session behind the request: a payment gateway
     *   notification, the automatic completion of a paid order, a scheduled task, WP-CLI. The document endpoint
     *   answers those with a redirect to the login page.
     *
     * Returns the PDF, or an empty string when no attempt gave one. Every failed attempt is logged (code, type and
     * size of the answer, never the whole body, the cookies or the keys).
     *
     * @param int    $orderID
     * @param string $provider
     * @param string $type 'invoice' or 'receipt'
     *
     * @return string
     */
    private function requestPdfBody($orderID, $provider, $type)
    {
        $key        = OptionPage::getK();
        $nonce      = \WcElectronInvoice\Functions\createOrderPdfNonce($orderID, (string)$provider);
        $capability = apply_filters('wc_el_inv-options-capability', Plugin::$capability);
        $attempts   = array();

        if (current_user_can($capability)) {
            $url = esc_url_raw(add_query_arg([
                self::LIST_TYPE => $orderID,
                'provider'      => $provider,
                'key'           => $key,
                'format'        => 'pdf',
                'nonce'         => $nonce,
                '_wpnonce'      => ExportRequest::nonce(),
                'choice_type'   => $type,
                'v'             => time(),
            ], site_url('/' . \WcElectronInvoice\EndPoint\Endpoints::ENDPOINT)));

            $attempts['document endpoint'] = array(
                $url,
                \WcElectronInvoice\Functions\getSessionCookieArgs('application/pdf', 'admin', $url),
            );
        }

        $url = esc_url_raw(add_query_arg([
            self::LIST_TYPE => $orderID,
            'provider'      => $provider,
            'key'           => $key,
            'format'        => 'pdf',
            'choice_type'   => $type,
            'action'        => 'receipt' === $type ? 'receipt_pdf' : 'invoice_pdf',
            'nonce'         => $nonce,
            'route'         => '/pop-wp/v1/invoice/' . $orderID,
            'v'             => time(),
        ], site_url('/')));

        $attempts['customer link'] = array(
            $url,
            \WcElectronInvoice\Functions\getSessionCookieArgs('application/pdf', 'front', $url),
        );

        foreach ($attempts as $name => $attempt) {
            // Without cookies getSessionCookieArgs() has no options at all, and the request would get the default
            // 5 seconds: not enough for a PDF that is built on the fly.
            $args     = $attempt[1] + array('timeout' => 15, 'headers' => array('Accept' => 'application/pdf'));
            $response = wp_remote_get($attempt[0], $args);

            if (is_wp_error($response)) {
                \WcElectronInvoice\Functions\log(sprintf(
                    'Completed order email, order %d: the request for the PDF (%s) failed (%s)',
                    $orderID,
                    $name,
                    self::briefForLog($response->get_error_message())
                ));
                continue;
            }

            $body = wp_remote_retrieve_body($response);
            if (self::isPdfBody($body)) {
                return $body;
            }

            $contentType = wp_remote_retrieve_header($response, 'content-type');
            \WcElectronInvoice\Functions\log(sprintf(
                'Completed order email, order %d: the request for the PDF (%s) did not return a PDF (HTTP %s, %s)',
                $orderID,
                $name,
                wp_remote_retrieve_response_code($response),
                self::describeBody($body, is_array($contentType) ? implode(', ', $contentType) : (string)$contentType)
            ));
        }

        return '';
    }

    /**
     * The attachments of a "woocommerce_email_attachments" call as a list of paths.
     *
     * @param mixed $attachments
     *
     * @return array
     */
    private static function normalizeAttachments($attachments)
    {
        if (is_array($attachments)) {
            return $attachments;
        }

        return is_string($attachments) && '' !== $attachments ? array($attachments) : array();
    }

    /**
     * Whether a body is a PDF file.
     *
     * @param mixed $body
     *
     * @return bool
     */
    private static function isPdfBody($body)
    {
        return is_string($body) && 0 === strpos($body, '%PDF-');
    }

    /**
     * What a body is, for the log: size, type and a short plain-text start. Never the whole body, and no address:
     * the pages a failed request ends on (a login page, a redirect) may carry the keys of the request.
     *
     * @param mixed  $body
     * @param string $contentType
     *
     * @return string
     */
    private static function describeBody($body, $contentType = '')
    {
        if (! is_string($body)) {
            return 'type ' . gettype($body);
        }

        if ('' === $body) {
            return 'no content';
        }

        $text = preg_replace('#https?://\S+#i', '', wp_strip_all_tags($body));

        return sprintf(
            'content type "%s", %d bytes, starts with "%s"',
            self::briefForLog($contentType, 60),
            strlen($body),
            self::briefForLog(is_string($text) ? $text : '', 80)
        );
    }

    /**
     * A short single-line piece of text for the log, without addresses.
     *
     * @param string $text
     * @param int    $limit
     *
     * @return string
     */
    private static function briefForLog($text, $limit = 160)
    {
        $text = preg_replace('#https?://\S+#i', '', (string)$text);
        $text = preg_replace('/\b([\w-]*(?:key|nonce|token|cookie|passw(?:or)?d|secret|authorization)[\w-]*)\s*[=:]\s*\S+/i', '$1=[redacted]', (string)$text);
        $text = trim((string)preg_replace('/[^\x20-\x7E]+/', ' ', (string)$text));
        $text = trim((string)preg_replace('/\s+/', ' ', $text));

        return strlen($text) > $limit ? substr($text, 0, $limit) . '...' : $text;
    }

    /**
     * Create PDF
     *
     * @param $xmlData
     *
     * @return mixed
     * @since  1.0.0
     *
     */
    public function buildPdf($xmlData)
    {
        // The verified document request (see ExportRequest).
        $getFormat = ExportRequest::get('format');
        $getNonce  = ExportRequest::get('nonce');
        $data      = ! empty($xmlData) && ! empty($xmlData[0]) ? (object)$xmlData[0] : null;
        // Override choice_type from the request value
        $choiceType = ExportRequest::get('choice_type');

        if (! $data) {
            return $xmlData;
        }

        // Default type choice.
        $data->choice_type = 'invoice';
        if ($choiceType) {
            $data->choice_type = $choiceType;
        }

        // Who may view this specific order's PDF: plugin admins, the order's own
        // customer (if logged in), or a request carrying the nonce minted for this
        // exact order id of this provider (the "view invoice" link sent to the customer,
        // which may not always be logged in when they click it). The provider is the one
        // of the document that was loaded, never a default.
        $isAuthorized = \WcElectronInvoice\Functions\currentUserCanAccessOrderPdf(
            property_exists($data, 'id') ? $data->id : 0,
            (string)($data->provider ?? ''),
            $getNonce
        );

        // Block unauthorized requests for this order's PDF
        if ('pdf' === $getFormat && ! $isAuthorized && 'dev' !== WC_EL_INV_ENV) {
            wp_send_json(esc_html__('ERROR: you can not view the PDF for security and privacy issues. To view it you must be logged in',
                WC_EL_INV_TEXTDOMAIN), 400);
            die();
        }

        if ('pdf' !== $getFormat) {
            return $xmlData;
        }

        $xml = new CreateXml(new \SimpleXMLElement(
                '<?xml version="1.0" encoding="UTF-8"?><xmlns:p:FatturaElettronica/>',
                LIBXML_NOERROR,
                false,
                'p',
                true)
        );

        // PDF file name
        $VatNumber            = preg_replace('/^' . preg_quote(GeneralFields::getGeneralInvoiceOptionCountryState(),
                '/') . '/',
            '', GeneralFields::getGeneralInvoiceOptionVatNumber()
        );
        // No code for a document that cannot be built (#483).
        $fileName             = '' === CreditNoteSupport::blockedReason($data)
            ? GeneralFields::getGeneralInvoiceOptionCountryState() . $VatNumber . '_' . self::progressiveFileNumber($xmlData[0])
            : '';
        $xmlData[0]->filename = $fileName;

        try {
            return $xml->createFromCloud($xmlData, 'pdf');
        } catch (CreditNoteNotSupportedException $e) {
            \WcElectronInvoice\Functions\log('POP [buildPdf] ' . $e->getMessage());
            \WcElectronInvoice\Functions\exportDownloadError(CreditNoteNotSupportedException::userMessage(),
                CreditNoteNotSupportedException::CODE, 422);
        }
    }

    /**
     * Create PDF
     *
     * @param array $xmlData The args for create Pdf
     *
     * @return mixed
     */
    public static function create($xmlData)
    {
        try {
            $instance = new CreatePdf();

            return $instance->buildPdf($xmlData);
        } catch (\Exception $e) {
            \WcElectronInvoice\Functions\sendDocumentPageHeaders();
            echo esc_html__('Create PDF Exception: ', WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage()) . "\n";
        }
    }
}
