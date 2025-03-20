<?php
/**
 * CreateXml.php
 *
 * @since      1.0.0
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

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Plugin;
use WcElectronInvoice\Providers\DateTimeProvider;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\Providers\ProductsQuery;
use WcElectronInvoice\Providers\TaxesQuery;
use WcElectronInvoice\Utils\TimeZone;
use WcElectronInvoice\WooCommerce\Fields\GeneralFields;
use WcElectronInvoice\WooCommerce\Fields\InvoiceFields;
use WcElectronInvoice\WooCommerce\Fields\TaxFields;
use WcElectronInvoice\WooCommerce\Providers\OrdersProvider;
use WcElectronInvoice\WooCommerce\Providers\TaxesProvider;
use function WcElectronInvoice\Functions\containsNumber;
use function WcElectronInvoice\Functions\disableInvoiceOnOrderTotalZero;
use function WcElectronInvoice\Functions\getN4RefNormative;
use function WcElectronInvoice\Functions\getN5RefNormative;
use function WcElectronInvoice\Functions\getNoTaxProductItemsTotals;
use function WcElectronInvoice\Functions\getPostMeta;
use function WcElectronInvoice\Functions\getPostType;
use function WcElectronInvoice\Functions\getXmlFromOrder;
use function WcElectronInvoice\Functions\isWooCommerceActive;
use function WcElectronInvoice\Functions\isXml;
use function WcElectronInvoice\Functions\multiCurrencyConversion;
use function WcElectronInvoice\Functions\popApi;
use function WcElectronInvoice\Functions\setFormattedInvoiceNumber;

/**
 * Class CreateXml
 *
 * @since  1.0.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class CreateXml
{
    /**
     * List type
     *
     * @since 1.0.0
     */
    const LIST_TYPE = 'shop_order';

    /**
     * Code Type
     *
     * @since 1.0.0
     */
    const CODE_TYPE = 'INTERNO';

    /**
     * Shipping code
     *
     * @since 1.0.0
     */
    const CODE_SHIPPING = 'SHIPPING';

    /**
     * Shipping code
     *
     * @since 1.0.0
     */
    const CODE_STAMP_DUTY = 'BOLLO';

    /**
     * Fee code
     *
     * @since 1.0.0
     */
    const CODE_FEE = 'FEE';

    /**
     * Refund code
     *
     * @since 1.0.0
     */
    const CODE_REFUND = 'REFUND';

    /**
     * Extra Italian SDI code
     *
     * @since 1.0.0
     */
    const NO_IT_SDI_CODE = 'XXXXXXX';

    /**
     * Sent increment number
     *
     * @since 1.0.0
     *
     * @var int
     */
    private static $sentNumber = 1;

    /**
     * XML Element
     *
     * @since 1.0.0
     *
     * @var \SimpleXMLElement
     */
    private $xml;

    /**
     * Regex Web Service Code
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $regexWEBSERV = "/^[a-zA-Z0-9]{7}$/i";

    /**
     * Regex PEC
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $regexPEC = "/^(?:[a-z0-9!#$%&'*+\/=?^_`{|}~-]+(?:\.[a-z0-9!#$%&'*+\/=?^_`{|}~-]+)*|\"(?:[\x01-\x08\x0b\x0c\x0e-\x1f\x21\x23-\x5b\x5d-\x7f]|\\[\x01-\x09\x0b\x0c\x0e-\x7f])*\")@(?:\w*.?pec(?:.?\w+)*)$/i";

    /**
     * Regex Legal Mail
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $regexLEGALMAIL = "/^(?:[a-z0-9!#$%&'*+\/=?^_`{|}~-]+(?:\.[a-z0-9!#$%&'*+\/=?^_`{|}~-]+)*|\"(?:[\x01-\x08\x0b\x0c\x0e-\x1f\x21\x23-\x5b\x5d-\x7f]|\\[\x01-\x09\x0b\x0c\x0e-\x7f])*\")@(?:\w*.?legalmail(?:.?\w+)*)$/i";

    /**
     * Regex Tax Code
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $regexCF = "/^([A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST]{1}[0-9LMNPQRSTUV]{2}[A-Za-z]{1}[0-9LMNPQRSTUV]{3}[A-Z]{1})$/i";

    /**
     * Regex VAT Code
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $regexVAT = "/^(ATU[0-9]{8}|BE0[0-9]{9}|BG[0-9]{9,10}|CY[0-9]{8}L|CZ[0-9]{8,10}|DE[0-9]{9}|DK[0-9]{8}|EE[0-9]{9}|(EL|GR)[0-9]{9}|ES[0-9A-Z][0-9]{7}[0-9A-Z]|FI[0-9]{8}|FR[0-9A-Z]{2}[0-9]{9}|GB([0-9]{9}([0-9]{3})?|[A-Z]{2}[0-9]{13})|HU[0-9]{8}|IE[0-9][A-Z0-9][0-9]{5}[A-Z]{1,2}|IT[0-9]{11}|LT([0-9]{9}|[0-9]{12})|LU[0-9]{8}|LV[0-9]{11}|MT[0-9]{8}|NL[0-9]{9}B[0-9]{2}|PL[0-9]{10}|PT[0-9]{9}|RO[0-9]{2,10}|SE[0-9]{12}|SI[0-9]{8}|SK[0-9]{10})$/i";

    /**
     * /**
     * CreateXml constructor.
     *
     * @param \SimpleXMLElement $element
     *
     * @since 1.0.0
     *
     */
    public function __construct(\SimpleXMLElement $element)
    {
        $this->xml = $element;
    }

    /**
     * Add Processing Instruction
     *
     * @param $name
     * @param $value
     *
     * @since 1.0.0
     *
     */
    private function addProcessingInstruction($name, $value)
    {
        // Create a DomElement from this simpleXML object
        $domSxe = dom_import_simplexml($this->xml);

        // Create a handle to the owner doc of this xml
        $domParent = $domSxe->ownerDocument;

        // Find the topmost element of the domDocument
        $xpath        = new \DOMXPath($domParent);
        $firstElement = $xpath->evaluate('/*[1]')->item(0);

        // Add the processing instruction before the topmost element
        $pi = $domParent->createProcessingInstruction($name, $value);
        $domParent->insertBefore($pi, $firstElement);
    }

    /**
     * Version
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function version($ordersData)
    {
        // Not set invoice type? FPR12 format default
        if (! property_exists($ordersData[0], 'invoice_type') ||
            empty($ordersData[0]->invoice_type) ||
            ! isset($ordersData[0]->invoice_type) ||
            ($ordersData[0]->invoice_type && '' === $ordersData[0]->invoice_type)
        ) {
            return 'FPR12';
        }

        switch ($ordersData[0]->invoice_type) {
            case 'freelance':
            case 'private':
            case 'company':
                return 'FPR12';
                break;
            default:
                break;
        }
    }

    /**
     * Date modified
     *
     * @param $order
     *
     * @return string
     * @since 1.0.0
     */
    private function dateLastModified($order)
    {
        $dateOrder = $order->date_modified;

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime($dateOrder);
            $date->setTimezone($timeZone);

            return $date->format('Y-m-d');
        } catch (\Exception $e) {
            echo esc_html__('Error DateTime in dateLastModified: ', WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage());
        }
    }

    /**
     * Date invoice
     *
     * @param $order
     *
     * @return string
     */
    private function dateInvoice($order)
    {
        if (! property_exists($order, 'id') &&
            ! property_exists($order, 'order_provider') &&
            ! property_exists($order, 'provider')
        ) {
            return '';
        }

        $provider    = $order->order_provider ?? $order->provider;
        $dateInvoice = null;

        if ('shop_order_refund' === $order->order_type) {
            $order       = OrderQuery::instance()->getProviderOrder($order->id, $provider);
            $dateInvoice = $order->get_date_created();
        } elseif ('shop_order' === $order->order_type) {
            $order       = OrderQuery::instance()->getProviderOrder($order->id, $provider);
            $dateInvoice = $order->get_date_completed();

            $processingDate = $order->get_meta('_date_processing_set');
            if (! is_null($processingDate) &&
                '' !== $processingDate &&
                'no_sent' === $order->get_invoice_sent() &&
                'processing' === $order->get_status()
            ) {
                $dateInvoice = new DateTimeProvider($processingDate);
            }
        }

        /**
         * Filter invoice date
         */
        $dateInvoice = apply_filters('wc_el_inv-date-invoice', $dateInvoice);

        if ($dateInvoice) {
            return $dateInvoice->date_i18n('Y-m-d');
        }

        return $dateInvoice;
    }

    /**
     * Date completed
     *
     * @param      $order
     * @param bool $parent
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function dateCompleted($order, $parent = false)
    {
        if (! property_exists($order, 'id') &&
            ! property_exists($order, 'order_provider') &&
            ! property_exists($order, 'provider')
        ) {
            return '';
        }

        $dateOrder = $order->date_created;
        $provider  = $order->order_provider ?? $order->provider;

        // Get parent order if current data is refund
        if ($parent && 'shop_order_refund' === $order->order_type) {
            $parentOrder = OrderQuery::instance()->getProviderOrder($order->parent_id, $provider);

            // Parent order created
            $dateOrder = $parentOrder->get_date_created();
            $dateOrder = $dateOrder->format('c');
        }

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime($dateOrder);
            $date->setTimezone($timeZone);

            return $date->format('Y-m-d');
        } catch (\Exception $e) {
            echo esc_html__('Error DateTime in dateCompleted: ', WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage());
        }
    }

    /**
     * Unique Progressive code
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function progressiveUniqueCode($ordersData)
    {
        if (! property_exists($ordersData[0], 'date_completed') &&
            ! property_exists($ordersData[0], 'date_modified') &&
            ! property_exists($ordersData[0], 'id')
        ) {
            return '';
        }

        try {
            $completedDate = isset($ordersData[0]->date_completed) ? $ordersData[0]->date_completed : $ordersData[0]->date_modified;
            $timeZone      = new TimeZone();
            $timeZone      = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date          = new \DateTime($completedDate);
            $date->setTimezone($timeZone);

            $schema = site_url('/') . $ordersData[0]->id . $date->format('y');

            return wp_create_nonce($schema);
        } catch (\Exception $e) {
            echo esc_html__('Error DateTime in progressiveUniqueCode: ',
                    WC_EL_INV_TEXTDOMAIN) . esc_html($e->getMessage());
        }
    }

    /**
     * Format
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function formatTransmission($ordersData)
    {
        // Not set invoice type? FPR12 format default
        if (! property_exists($ordersData[0], 'invoice_type') ||
            empty($ordersData[0]->invoice_type) ||
            ! isset($ordersData[0]->invoice_type) ||
            (isset($ordersData[0]->invoice_type) && '' === $ordersData[0]->invoice_type)
        ) {
            return 'FPR12';
        }

        // Set format
        return apply_filters('wc_el_inv-format_transmission_xml', 'FPR12', $ordersData[0]->invoice_type);
    }

    /**
     * Code or Pec
     *
     * @param $ordersData
     * @param $type
     *
     * @return null|string
     * @since 1.0.0
     *
     */
    private function codeOrPec($ordersData, $type)
    {
        if (! property_exists($ordersData[0], 'sdi_type')) {
            return '';
        }

        $country = $this->customerCountry($ordersData);

        // Get pec
        $pec         = preg_match($this->regexPEC, $ordersData[0]->sdi_type) ? $ordersData[0]->sdi_type : null;
        $legalMail   = preg_match($this->regexLEGALMAIL, $ordersData[0]->sdi_type) ? $ordersData[0]->sdi_type : null;
        $generalMail = false !== filter_var($ordersData[0]->sdi_type,
            FILTER_VALIDATE_EMAIL) ? $ordersData[0]->sdi_type : null;

        if (null === $pec && null === $legalMail && $generalMail) {
            $pec = $generalMail;
        }

        $pec = $pec ?: $legalMail;

        $invoiceType = $ordersData[0]->invoice_type;

        switch ($invoiceType) {
            case 'private':
                $code     = ! preg_match($this->regexWEBSERV, $ordersData[0]->sdi_type) ?
                    '0000000' : $ordersData[0]->sdi_type;
                $emailPec = '0000000' !== $code ? $pec : null;
                break;
            case 'freelance':
            case 'company':
                $code     = ! preg_match($this->regexWEBSERV,
                    $ordersData[0]->sdi_type) && $pec || '' === $ordersData[0]->sdi_type ?
                    '0000000' : $ordersData[0]->sdi_type;
                $emailPec = '0000000' === $code ? $pec : null;
                break;
            default:
                $emailPec = '';
                $code     = '0000000';
                break;
        }

        switch ($type) {
            case 'pec':
                return $emailPec;
            case 'code':
                return 'IT' === $country ? strtoupper($code) : self::NO_IT_SDI_CODE;
            default:
                return '';
        }
    }

    /**
     * Customer country
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerCountry($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        return $ordersData[0]->billing['country'] ?? '';
    }

    /**
     * Customer vat
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerVatNumber($ordersData)
    {
        if (! property_exists($ordersData[0], 'vat_number')) {
            return '';
        }

        return $ordersData[0]->vat_number ?? '';
    }

    /**
     * Customer Tax Code
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerTaxCodeNumber($ordersData)
    {
        if (! property_exists($ordersData[0], 'tax_code')) {
            return '';
        }

        $euVatCountry = GeneralFields::getEuCountries();
        $country      = $this->customerCountry($ordersData);

        if ('private' !== $ordersData[0]->invoice_type) {
            // If VAT format
            if (preg_match($this->regexVAT, $country . $ordersData[0]->tax_code)) {
                $taxCode = $ordersData[0]->tax_code;

                return isset($ordersData[0]->tax_code) ? strtoupper($taxCode) : '';
            }
        }

        if ((! in_array($country, $euVatCountry, true) || $country !== 'IT') &&
            'private' === $ordersData[0]->invoice_type
        ) {
            return '';
        }

        return isset($ordersData[0]->tax_code) && preg_match($this->regexCF, $ordersData[0]->tax_code) ?
            strtoupper($ordersData[0]->tax_code) : '';
    }

    /**
     * Customer company
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerCompany($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        $customerCompany = $ordersData[0]->billing['company'] ?? '';
        $customerCompany = str_replace('`', "&rsquo;", $customerCompany);
        $customerCompany = str_replace('´', "&rsquo;", $customerCompany);

        if ('private' === $ordersData[0]->invoice_type) {
            return '';
        }

        return \WcElectronInvoice\Functions\stripTags($customerCompany);
    }

    /**
     * Customer name
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerName($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        $name = $ordersData[0]->billing['first_name'] ?? '';
        $name = str_replace('`', "&rsquo;", $name);
        $name = str_replace('´', "&rsquo;", $name);

        return \WcElectronInvoice\Functions\stripTags($name);
    }

    /**
     * Customer last name
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerLastName($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        $lastName = $ordersData[0]->billing['last_name'] ?? '';
        $lastName = str_replace('`', "&rsquo;", $lastName);
        $lastName = str_replace('´', "&rsquo;", $lastName);

        return \WcElectronInvoice\Functions\stripTags($lastName);
    }

    /**
     * Customer address
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerAddress($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        $address = $ordersData[0]->billing['address_1'] ?? '';

        return \WcElectronInvoice\Functions\stripTags($address);
    }

    /**
     * Customer post code
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerPostCode($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        $postCode = $ordersData[0]->billing['postcode'] ?? '';
        $country  = $this->customerCountry($ordersData);

        if ('IT' !== $country) {
            $postCode = '00000';
        }

        return apply_filters('wc_el_inv-customer_postcode', $postCode, $country, $ordersData);
    }

    /**
     * Customer city
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerCity($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        return \WcElectronInvoice\Functions\stripTags($ordersData[0]->billing['city'] ?? '');
    }

    /**
     * Customer state
     *
     * @param $ordersData
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function customerState($ordersData)
    {
        if (! property_exists($ordersData[0], 'billing')) {
            return '';
        }

        return \WcElectronInvoice\Functions\stripTags($ordersData[0]->billing['state'] ?? '', true, true);
    }

    /**
     * Payment Method
     *
     * @param $order
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function paymentMethod($order)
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
            $method = $order->refunded['refunded_payment_method'];
            if ('' === $order->refunded['refunded_payment_method']) {
                $method = 'MP01';
            }

            return $method;
        }

        $payment_method = null;
        if (property_exists($order, 'payment_method')) {
            $payment_method = false !== strpos($order->payment_method, 'stripe') ? 'stripe' : $payment_method;
            $payment_method = false !== strpos($order->payment_method, 'paypal') ? 'paypal' : $payment_method;
        }

        /**
         * Payment method for order:
         *
         * - Bacs
         * - Cheque
         * - PayPal Express Checkout
         * - Stripe
         * - Stripe SEPA
         */
        if (property_exists($order, 'payment_method')) {
            if (! $payment_method) {
                $payment_method = $order->payment_method;
            }
            switch ($payment_method) {
                case 'cod':
                    return 'MP01';
                case 'bacs':
                case '18app':
                case 'docente':
                    return 'MP05';
                case 'cheque':
                    return 'MP02';
                case 'paypal':
                case 'ppec_paypal':
                case 'ppcp':
                case 'ppcp-gateway':
                case 'ppcp-card-button-gateway':
                case 'ppcp-credit-card-gateway':
                case 'wc-scalapay-payin3':
                case 'wc-scalapay-payin4':
                case 'woocommerce_payments':
                case 'stripe':
                case 'stripe_cc':
                case 'xpay':
                case 'soisy':
                case 'igfs':
                    return 'MP08';
                case 'stripe_sepa':
                    return 'MP19';
                default:
                    return apply_filters('wc_el_inv-default_payment_method_xml_invoice', 'MP01', $payment_method);
            }
        }
    }

    /**
     * Product Description
     *
     * @param      $item
     * @param null $type
     *
     * @return string|string[]|null
     * @since 1.0.0
     *
     */
    private function productDescription($item, $type = null)
    {
        // Return item name
        if (! isset($item['product_id']) || 0 === (int)$item['product_id']) {
            return $item['name'];
        }

        $post = get_post(intval($item['product_id']));

        $productViewDesc = OptionPage::init()->getOptions('invoice_description_type');
        $productViewMeta = OptionPage::init()->getOptions('invoice_product_meta');

        /**
         * Filter - description excerpt + title or only title
         */
        if ('on' === $productViewDesc && $post->post_excerpt ||
            true === apply_filters('wc_el_inv-product_excerpt_description_xml_invoice', false) && $post->post_excerpt
        ) {
            $description = $post->post_title . ' ' . $post->post_excerpt;
        } else {
            $description = $post->post_title;
        }

        /**
         * Filter - Product Meta data
         */
        if ('on' === $productViewMeta ||
            true === apply_filters('wc_el_inv-product_meta_description_xml_invoice', false)
        ) {

            /**
             * Filter hidden meta list
             */
            $hiddenMetaData = apply_filters('wc_el_inv-product_meta_hidden_list', array(
                '_qty',
                '_tax_class',
                '_product_id',
                '_variation_id',
                '_line_subtotal',
                '_line_subtotal_tax',
                '_line_total',
                '_line_tax',
                'method_id',
                'cost',
                '_reduced_stock',
                '_restock_refunded_items',
            ));

            $metaString = '';
            if (! empty($item['meta_data'])) {
                foreach ($item['meta_data'] as $index => $meta) {
                    $sep = $index === count($item['meta_data']) - 1 ? '' : ', ';
                    // Remove pa_ from meta key
                    $key = str_replace(array('pa_'), '', $meta['key']);
                    // Remove hidden check '_'
                    $sub = substr($key, 0, 1);
                    if (in_array($key, $hiddenMetaData, true) || '_' === $sub) {
                        continue;
                    }
                    if (is_array($meta['value'])) {
                        continue;
                    }
                    $metaString = $metaString . "{$key}: {$meta['value']}{$sep}";
                }

                $description = "{$description} {$metaString}";
            }
        }

        /**
         * Filter - description for item
         */
        $description = apply_filters('wc_el_inv-product_description_xml_invoice', $description, $item);

        if ('refund' === $type) {
            $description = sprintf('%s %s', esc_html__('Refund: ', WC_EL_INV_TEXTDOMAIN), "{$description}");
        }

        $description = mb_strimwidth($description, 0, 500, '');

        return \WcElectronInvoice\Functions\stripTags($description, true);
    }

    /**
     * Document type
     *
     * @param $order
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function documentType($order)
    {
        if (! property_exists($order, 'order_type')) {
            return '';
        }

        $docType = '';

        if (isset($order->order_type)) {
            // Set doc type
            switch ($order->order_type) {
                case 'shop_order':
                    $docType = 'TD01';
                    break;
                case 'shop_order_refund':
                    $docType = 'TD04';
                    break;
                default:
                    $docType = '';
                    break;
            }
        }

        return $docType;
    }

    /**
     * Tax Rate
     *
     * @param        $item
     * @param string $get
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function taxRate($item, $get = 'rate')
    {
        // is always 'woocommerce'
        $provider    = isset($item['provider']) ? $item['provider'] : 'woocommerce';
        $taxProvider = TaxesQuery::instance()->getTaxProvider($provider);

        $taxRates  = array();
        $taxStatus = '';
        // Default product exist
        $productExist = true;

        if (! isset($item['product_id']) && ! isset($item['variation_id']) ||
            0 === (int)$item['product_id'] && 0 === (int)$item['variation_id']
        ) {
            $productExist = false;
            // Set base tax (standard)
            $taxRates = $taxProvider->get_base_tax_rates();
        }

        $taxEnabled = $taxProvider->is_tax_enabled();
        if ('yes' !== $taxEnabled || 0.00 === floatval($item['total_tax'])) {
            return $this->numberFormat(0.00, 0);
        }

        $id      = isset($item['variation_id']) && 0 !== intval($item['variation_id']) ? intval($item['variation_id']) : intval($item['product_id']);
        $product = ProductsQuery::instance()->getProduct($id, $provider);

        if (is_subclass_of($product, 'WcElectronInvoice\Providers\ProductAbstract') || is_subclass_of($product,
                'WC_Abstract_Legacy_Product')) {

            $productExist = true;
            // Get rates by order tax class
            $orderTaxRates = isset($item['tax_class']) ? $taxProvider->get_rates($item['tax_class']) : null;
            // Get rates by product tax class
            $taxRates  = $orderTaxRates ?: $taxProvider->get_rates($product->get_tax_class());
            $taxStatus = $product->get_tax_status();

            // Double check get rates by billing country
            $order = OrderQuery::instance()->getProviderOrder($item['order_id'], $provider);
            $taxes = $taxProvider->get_rates_for_tax_class($product->get_tax_class());

            if (! empty($taxes)) {
                foreach ($taxes as $tax) {
                    // Get tax rate from taxes by country
                    if ($tax->tax_rate_country === $order->get_billing_country() &&
                        0 === (int)$tax->city_count) {
                        return $this->numberFormat($tax->tax_rate, 0);
                    }

                    // Get tax rate from taxes by country and city
                    $city = strtoupper($order->get_billing_city());
                    if ($tax->tax_rate_country === $order->get_billing_country() &&
                        0 < (int)$tax->city_count &&
                        in_array($city, $tax->city, true)
                    ) {
                        return $this->numberFormat($tax->tax_rate, 0);
                    }

                    // Empty taxRate, State, Country
                    if (empty($taxRates) &&
                        isset($tax->tax_rate) &&
                        '' === $tax->tax_rate_country &&
                        null === $tax->city &&
                        (! isset($tax->city)) &&
                        0 === (int)$tax->city_count
                    ) {
                        return $this->numberFormat($tax->tax_rate, 0);
                    }
                }
            }
        }

        // Get base tax rates
        if (empty($taxRates)) {
            $taxRates = $taxProvider->get_base_tax_rates();
        }

        if ($taxProvider instanceof TaxesProvider) {
            $taxRate = reset($taxRates);
        } else {
            $taxRate = $taxRates;
        }

        switch ($get) {
            case 'rate':
                if ('' === $taxStatus && ! $productExist) {
                    return 0.00 !== floatval($item['total_tax']) ? $this->numberFormat($taxRate[$get],
                        0) : $this->numberFormat(0.00, 0);
                } else {
                    return $taxStatus === 'taxable' && 0.00 !== floatval($item['total_tax']) ? $this->numberFormat($taxRate[$get],
                        0) : $this->numberFormat(0.00, 0);
                }
            default:
                return '';
        }
    }

    /**
     * Vies valid or Extra UE TAX rate
     *
     * @param $ordersData
     * @param $defaultVat
     * @param $vies
     *
     * @return int
     */
    private function viesValidTaxRate($ordersData, $defaultVat, $vies)
    {
        // UE valid VIES rate or Extra UE
        if ($vies &&
            in_array($this->customerCountry($ordersData), GeneralFields::getEuCountries(), true) &&
            'IT' !== $this->customerCountry($ordersData)
        ) {
            return 0;
        } elseif (! in_array($this->customerCountry($ordersData), GeneralFields::getEuCountries(), true)) {
            return 0;
        }

        return $defaultVat;
    }

    /**
     * Shipping Rate
     *
     * @param $provider
     *
     * @return mixed|string+
     * @since 1.0.0
     */
    private function shippingRate($provider)
    {
        $taxProvider = TaxesQuery::instance()->getTaxProvider($provider);
        $taxRates    = $taxProvider->get_shipping_tax_rates();
        if (empty($taxRates)) {
            $taxRates = $taxProvider->get_base_tax_rates();
        }

        if (empty($taxRates)) {
            return '';
        }

        $taxRate = reset($taxRates);

        if ('no' === $taxRate['shipping']) {
            return '';
        }

        return $taxRate['rate'];
    }

    /**
     * Invoice Number
     *
     * @param $order
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function invoiceNumber($order, $parent = false)
    {
        if ($order->provider instanceof OrdersProvider) {
            $provider = $order->provider->name();
        } else {
            $provider = ! empty($order->provider) ? $order->provider : 'woocommerce';
        }

        if (
            is_subclass_of($order, '\WcElectronInvoice\Providers\Order') ||
            is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
        ) {
            $id = $order->get_id();
        } else {
            $id = $order->id;
        }

        $order = OrderQuery::instance()->getProviderOrder($id, $provider);

        if (! $order) {
            return '';
        }

        $options = OptionPage::init();
        $number  = 0;
        $prefix  = '';
        $number  = $order->get_meta('order_number_invoice');
        if (is_subclass_of($order, 'WcElectronInvoice\Providers\OrderRefund')) {
            $orderParent    = OrderQuery::instance()->getProviderOrder($order->get_parent_id(), $provider);
            $numerationType = $orderParent->get_billing_choice_type() ?: 'invoice';
            $number         = $order->get_meta("refund_number_invoice-{$order->get_id()}");
            if ('receipt' === $numerationType) {
                $numerationType = 'credit_note_receipt';
            } else {
                $numerationType = 'credit_note';
            }
        } else {
            $orderParent = OrderQuery::instance()->getProviderOrder($order->get_id(), $provider);
            // Numeration type
            $numerationType = $orderParent->get_billing_choice_type() ?: 'invoice';
            $choiceType     = \WcElectronInvoice\Functions\filterInput($_GET, 'choice_type', FILTER_UNSAFE_RAW);

            if ($numerationType === 'invoice' && 'receipt' === $choiceType) {
                $numerationType = 'receipt';
            } elseif ('invoice' === $choiceType) {
                $numerationType = 'invoice';
            }
        }

        // Number of digits
        $digits = $options->getOptions('number_digits_in_invoice');
        $digits = isset($digits) && '' !== $digits ? $digits : 2;
        // Prefix
        $prefix = $options->getOptions("prefix_{$numerationType}_number");

        /**
         * Invoice prefix filter
         */
        $prefix = apply_filters("wc_el_inv-prefix_{$numerationType}", $prefix, $order);

        // Suffix
        $suffix           = $options->getOptions('suffix_invoice_number');
        $suffixYear       = $options->getOptions('suffix_year_invoice_number');
        $suffixYearFormat = $options->getOptions('suffix_year_format_invoice_number') ?: 'Y';
        if ('on' === $suffixYear) {
            if ('shop_order' === $order->get_type()) {
                $created = $order->has_status('completed') ? $order->get_date_completed() : $order->get_date_created();
            } else {
                $created = $order->get_date_created();
            }
            $suffix = "/" . $created->format($suffixYearFormat);
        } else {
            $suffix = isset($suffix) && '' !== $suffix ? $suffix : '';
        }

        /**
         * Invoice suffix filter
         */
        $suffix = apply_filters('wc_el_inv-suffix_number', $suffix, $order);

        $formattedNumber = $order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}") ?? null;

        // Fix formatted number (contain order number)
        if ($formattedNumber && ! containsNumber($formattedNumber, $number)) {
            $order->update_meta('order_number_invoice', $number);
            setFormattedInvoiceNumber($order, $numerationType, $number);
            // Save
            $order->save();
        }

        if ($formattedNumber) {
            $number = apply_filters('wc_el_inv-normalize_formatted_number', $formattedNumber, $order);
            // Update formatted if number invoice is numeric value
            if (is_numeric($number) && ($prefix || $number)) {
                $number = "{$prefix}{$number}{$suffix}";
                $order->update_meta("{$order->get_type()}_formatted_number_{$order->get_id()}", $number);
                $order->save();
            }

            return $number;
        }

        // Invoice number
        $invNumber = str_pad($number, $digits, '0', STR_PAD_LEFT);

        // Invoice number
        $number = isset($number) && 0 !== $number && '' !== $number ? "{$prefix}{$invNumber}{$suffix}" : $order->get_id();

        $order->update_meta("{$order->get_type()}_formatted_number_{$order->get_id()}", $number);
        $order->save();

        return apply_filters('wc_el_inv-create-xml-invoice-number', $number, $order, $prefix);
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
        if (! property_exists($ordersData[0], 'id')) {
            return '';
        }

        $order = OrderQuery::instance()->getProviderOrder($ordersData[0]->id, $ordersData[0]->provider);

        $number = $order->get_meta('order_number_invoice');

        if (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
            $number = $order->get_meta("refund_number_invoice-{$order->get_id()}");
        }

        // Fix if not increment number (used FIC addon)
        $saveBulk = \WcElectronInvoice\Functions\filterInput($_GET, 'all', FILTER_UNSAFE_RAW);
        $saveFile = \WcElectronInvoice\Functions\filterInput($_GET, 'save', FILTER_UNSAFE_RAW);
        if ('true' === $saveBulk && 'true' === $saveFile && class_exists('WooPoPToFattureInCloud\Plugin')) {
            $number = 'ORDER_' . $order->get_id();
        } else {
            if ($number >= 1) {
                $number = base_convert($number, 10, 36);
                $number = str_pad($number, 5, '0', STR_PAD_LEFT);
            } else {
                $number = 'ORDER_' . $order->get_id();
            }
        }

        /**
         * Filter number
         */
        $number = apply_filters('wc_el_inv-invoice_progressive_file_number', $number, $order->get_id());

        return strtoupper($number);
    }

    /**
     * Increment number
     *
     * @return int
     * @since 1.0.0
     *
     */
    private function increment(): int
    {
        $number = self::$sentNumber++;

        return str_pad($number, 5, '0', STR_PAD_LEFT);
    }

    /**
     * createXMLOnOrderCompleted
     *
     * @param $orderID
     * @param $from
     * @param $to
     *
     * @return void
     */
    public static function createXMLOnOrderCompleted($orderID, $from = null, $to = null)
    {
        $level = \WcElectronInvoice\Wizard::popGetUserLevel();
	    if (!\WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth')) {
            return;
        }

        $enableSaving = OptionPage::init()->getOptions('invoice_saving_directory_xml_enable');
        $xmlDir       = OptionPage::init()->getOptions('invoice_saving_directory_xml');

        if ('on' !== $enableSaving) {
            return;
        }

        // Support provider
        // @todo far diventare provider based
        $provider = 'woocommerce';

        $order = OrderQuery::instance()->getProviderOrder($orderID, $provider);

        // Check if refund
        $docTypeCode = "TD01";
        $docType     = "order";
        if ('shop_order_refund' === $order->get_type()) {
            $order       = wc_get_order($order->get_parent_id());
            $docTypeCode = "TD04";
            $docType     = "refund";
        }

        // Check if order exist.
        if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
            ! is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
            return;
        }

        // Disable invoice order whit total zero
        if (disableInvoiceOnOrderTotalZero($order)) {
            return;
        }

        $orderRefund = null;
        if (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
            // Refund order
            $orderRefund = $order;
        }

        /**
         * Filter order status for create xml
         * default: "completed"
         */
        $statusAllowed = apply_filters('wc_el_inv-invoice_create_xml_by_order_status', 'completed', $order);

        if ($from && $to) {
            if ($statusAllowed === $from || $statusAllowed !== $to) {
                return;
            }
        }

        if (($from !== $to && $statusAllowed === $to) || $statusAllowed === $order->get_status()) {

            if (! $xmlDir) {
                // Create default dir
                $uploadsWooPopDir = trailingslashit(wp_upload_dir()['basedir']) . 'pop-invoice';
                wp_mkdir_p($uploadsWooPopDir);
            }

            $key     = \WcElectronInvoice\Admin\Settings\OptionPage::getK();
            $type    = $order->get_meta('billing_choice_type');
            $url     = esc_url_raw(add_query_arg([
                self::LIST_TYPE => $orderID,
                'provider'      => $provider,
                'key'           => $key,
                'format'        => 'xml',
                'choice_type'   => $type,
            ],
                site_url('/' . \WcElectronInvoice\EndPoint\Endpoints::ENDPOINT)));
            $xml     = wp_remote_get($url, \WcElectronInvoice\Functions\getSessionCookieArgs());
            $bodyXml = wp_remote_retrieve_body($xml);

            // Fallback for get XML
            if (! $bodyXml) {
                if ('shop_order_refund' === $order->get_type()) {
                    // Get xml from order
                    $bodyXml = getXmlFromOrder($orderRefund);
                } else {
                    // Get xml from order
                    $bodyXml = getXmlFromOrder($order);
                }
            }

            // Is valid XML ?
            $isXml = isXml($bodyXml);

            // Not valid ?
            if (! $isXml->valid) {
                return;
            }

            // Xml file name
            $dataForFileName = array(
                (object)array(
                    'id'       => $orderID,
                    'provider' => $provider,
                ),
            );
            $fileName        = GeneralFields::getGeneralInvoiceOptionCountryState() .
                               GeneralFields::getGeneralInvoiceOptionVatNumber() . '_' .
                               self::progressiveFileNumber($dataForFileName);

            if (! $xmlDir) {
                $uploadDir = trailingslashit(wp_get_upload_dir()['basedir']) . 'pop-invoice';
            } else {
                $uploadDir = $xmlDir;
            }
            $file = $uploadDir . "/{$docTypeCode}_{$docType}_{$orderID}_" . $fileName . '.xml';

            /**
             * Filter file path
             */
            $file = apply_filters('wc_el_inv-invoice_create_xml_by_order_status_file',
                $file,
                $uploadDir,
                $docTypeCode,
                $docType,
                $orderID,
                $fileName
            );

            if (! $bodyXml) {
                $bodyXml = $isXml->xml_string;
            }

            if ('IT' === GeneralFields::getGeneralInvoiceOptionCountryState()) {
                // Stupid SimpleXMLElement!! replace "xmlns:p:FatturaElettronica" in "p:FatturaElettronica"
                $bodyXml = preg_replace('/xmlns:p:FatturaElettronica/', 'p:FatturaElettronica', $bodyXml);
            }

            file_put_contents($file, $bodyXml);
        }
    }

    /**
     * Doc ID
     *
     * @param $order
     *
     * @return int The doc ID
     * @since 1.0.0
     *
     */
    private function docID($order)
    {
        $id = $order->id;

        // If Refund get id of the parent.
        if ('shop_order_refund' === $order->order_type) {
            if ($order->provider instanceof OrdersProvider) {
                $provider = $order->provider->name();
            } else {
                $provider = ! empty($order->provider) ? $order->provider : 'woocommerce';
            }
            $order = OrderQuery::instance()->getProviderOrder($order->parent_id, $provider);

            // return parent invoice number
            return $this->invoiceNumber($order);
        }

        return intval($id);
    }

    /**
     * Number Format
     *
     * @param int  $number
     * @param int  $decimals
     * @param bool $abs
     *
     * @return string
     * @since 1.0.0
     *
     */
    private function numberFormat($number = 0, $decimals = null, $abs = true)
    {
        if (null === $number) {
            return null;
        }

        if (is_string($number)) {
            $number = floatval($number);
        }

        if ($abs) {
            $number = abs($number);
        }

        if (null === $decimals) {
            $decimals = apply_filters('wc_el_inv-price_num_decimals', get_option('woocommerce_price_num_decimals', 2));
        }

        // specific number format for xml
        return number_format($number, $decimals, '.', '');
    }

    /**
     * Percentage Discount
     *
     * @param $initial
     * @param $discounted
     *
     * @return float|int
     * @since 1.0.0
     *
     */
    private function percentageDiscount($initial, $discounted)
    {
        if ($discounted) {
            $percent = (($initial - $discounted) / $initial) * 100;

            if (0.00 === floatval($percent)) {
                return 100;
            } else {
                return $percent;
            }
        }
    }

    /**
     * Total
     *
     * @param $order
     * @param $summary
     *
     * @return mixed  The total order or total refunded
     * @since 1.0.0
     *
     */
    private function total($order, $summary = array())
    {
        if ('shop_order_refund' === $order->order_type) {

            $provider = ! empty($order->provider) ? $order->provider : 'woocommerce';
            $orderObj = OrderQuery::instance()->getProviderOrder($order->parent_id, $provider);

            $invoiceSent = $orderObj->get_invoice_sent($order->parent_id);

            $orderTotals = 0;
            if (! empty($summary)) {
                foreach ($summary as $index => $totals) {
                    foreach ($totals as $total) {
                        $orderTotals += ($total['total'] + $total['total_tax']);
                    }
                }

                if ('sent' === $invoiceSent) {
                    return $orderTotals;
                }
            }

            return $order->amount;
        } elseif ('shop_order' === $order->order_type) {
            return $order->total;
        }

        // Default totals
        return $order->total;
    }

    /**
     * Save xml files in temp dir
     *
     * @param $fileName
     *
     * @return string The file path
     * @since 1.1.0
     *
     */
    private function saveXmlFiles($fileName, $isXml, $xmlString = null)
    {
        $tempXmlDir = Plugin::getPluginDirPath('/') . "/tempXml/";
        if (! is_dir($tempXmlDir)) {
            wp_mkdir_p(trailingslashit($tempXmlDir));
            if (! is_writable($tempXmlDir)) {
                @chmod($tempXmlDir, 0755);
                if (! is_writable($tempXmlDir)) {
                    wp_die(esc_html__('The directory is not writable even after attempting to change permissions. Please check server settings.',
                        WC_EL_INV_TEXTDOMAIN));
                }
            }
        }

        $file = Plugin::getPluginDirPath('/') . '/tempXml/' . $fileName . '.xml';

        ob_start();
        if (! $xmlString) {
            $xmlString = $isXml->xml_string;
        }

        if ('IT' === GeneralFields::getGeneralInvoiceOptionCountryState()) {
            // Stupid SimpleXMLElement!! replace "xmlns:p:FatturaElettronica" in "p:FatturaElettronica"
            $xmlString = preg_replace('/xmlns:p:FatturaElettronica/', 'p:FatturaElettronica', $xmlString);
        }

        file_put_contents($file, $xmlString);
        ob_get_clean();

        return $file;
    }

    /**
     * Delete Temp files
     *
     * @hooked wp_loaded
     *
     * @return bool
     * @since  1.1.0
     *
     */
    public static function deleteTempXmlFiles()
    {
        $saveBulk = \WcElectronInvoice\Functions\filterInput($_GET, 'all', FILTER_UNSAFE_RAW);
        $remove   = \WcElectronInvoice\Functions\filterInput($_GET, 'removeTempFile', FILTER_UNSAFE_RAW);

        // Get xml file
        $tempXml = glob(
            Plugin::getPluginDirPath('/') . '/tempXml/*'
        );

        if (('true' === $saveBulk || 'true' === $remove) && ! empty($tempXml)) {
            if (! empty($tempXml)) {
                foreach ($tempXml as $file) {
                    $fileInfo = pathinfo($file);
                    if ('index' === $fileInfo['filename'] && 'php' === $fileInfo['extension']) {
                        continue;
                    }
                    if ('invoice' === $fileInfo['filename']) {
                        continue;
                    }
                    if (file_exists($file)) {
                        unlink($file);
                    }
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Delete Temp Zip files
     *
     * @hooked wp_loaded
     *
     * @return bool
     * @since  1.1.0
     *
     */
    public static function deleteTempZipFiles()
    {
        $saveBulk = \WcElectronInvoice\Functions\filterInput($_GET, 'all', FILTER_UNSAFE_RAW);
        $remove   = \WcElectronInvoice\Functions\filterInput($_GET, 'removeTempFile', FILTER_UNSAFE_RAW);

        // Get zip file
        $tempZip = glob(
            Plugin::getPluginDirPath('/') . '/tempZip/*'
        );

        if (('true' === $saveBulk || 'true' === $remove) && ! empty($tempZip)) {
            if (! empty($tempZip)) {
                foreach ($tempZip as $file) {
                    if (file_exists($file)) {
                        $info = pathinfo($file);
                        if ('index' === $info['filename'] && 'php' === $info['extension']) {
                            continue;
                        }
                        unlink($file);
                    }
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Create Zip
     *
     * @param array  $files
     * @param string $destination
     * @param bool   $overwrite
     *
     * @return bool
     * @since 1.1.0
     *
     */
    public static function createZip($files = array(), $destination = '', $overwrite = false)
    {
        // If the zip file already exists and overwrite is false, return false.
        if (file_exists($destination) && ! $overwrite) {
            return false;
        }

        // Vars
        $valid_files = array();
        // If files were passed in..
        if (is_array($files)) {
            // Cycle through each file.
            foreach ($files as $file) {
                // Make sure the file exists.
                if (file_exists($file)) {
                    $valid_files[] = $file;
                }
            }
        }
        // If we have good files...
        if (count($valid_files)) {
            // Create the archive.
            $zip = new \ZipArchive();

            if ($zip->open($destination, $overwrite ? \ZIPARCHIVE::OVERWRITE : \ZIPARCHIVE::CREATE) !== true) {
                return false;
            }

            // Add the files.
            foreach ($valid_files as $file) {
                $clearFile = substr($file, strrpos($file, '/') + 1);
                $zip->addFile($file, $clearFile);
            }
            // Close the zip -- done!
            $zip->close();

            // Check to make sure the file exists.
            return file_exists($destination);
        } else {
            return false;
        }
    }

    /**
     * Filter Order data
     *
     * @param $ordersData
     *
     * @return mixed
     */
    public static function filterData($ordersData)
    {
        $orderID       = $ordersData['id'];
        $orderType     = $ordersData['order_type'];
        $orderRefunded = $ordersData['refunded'];
        $orderTotal    = $ordersData['total'];

        $provider = ! empty($ordersData['provider']) ? $ordersData['provider'] : 'woocommerce';
        $orderObj = OrderQuery::instance()->getProviderOrder($orderID, $provider);

        $sentInvoiceCheck = $orderObj->get_invoice_sent($orderID);

        if ('shop_order' === $orderType && 'no_sent' === $sentInvoiceCheck && ! empty($orderRefunded)) {
            $ordersData['total'] = $orderTotal - $orderRefunded['total_refunded'];
        }

        return $ordersData;
    }

    /**
     * Calc Unit price from total and total tax
     *
     * @param      $item
     * @param null $ordersData
     * @param null $vies
     *
     * @return float|int
     * @since 2.2.0
     */
    public function calcUnitPrice($item, $ordersData = null, $vies = null)
    {
        $total    = $item['total'] ?? 0;
        $subtotal = $item['subtotal'] ?? 0;
        $totalTax = $item['total_tax'] ?? 0;
        $quantity = $item['quantity'] ?? 1;

        $provider    = $item['provider'] ?? 'woocommerce';
        $taxProvider = TaxesQuery::instance()->getTaxProvider($provider);
        $decimals    = apply_filters('wc_el_inv-price_num_decimals', get_option('woocommerce_price_num_decimals', 2));

        // When working with 2 decimals I align the totals otherwise the sum
        // between total and total_tax creates discrepancies
        if (2 === (int)$decimals) {
            $total    = round($total, 2);
            $subtotal = round($subtotal, 2);
        }

        $unitTaxedPrice = 0;
        if (abs($subtotal) > abs($total) && $quantity > 0) {
            $unitTaxedPrice = (abs($subtotal) / abs($quantity));
        } else {
            if (abs($quantity) > 0) {
                // Gross price tax included
                $unitTaxedPrice = ((abs($total) + abs($totalTax)) / $quantity);
            }
        }

        // Vat
        $taxEnabled = $taxProvider->is_tax_enabled();
        $vat        = 0;
        if ('yes' === $taxEnabled && 0.00 !== floatval($totalTax)) {
            $vat = $this->numberFormat($this->taxRate($item), 2);
            if ($ordersData && $vies) {
                $vat = $this->viesValidTaxRate($ordersData, $vat, $vies);

                // Fix no woocommerce provider price no tax
                if (0 === $vat && 'woocommerce' !== $provider) {
                    $unitTaxedPrice = (abs($total) / $quantity);
                }
            }
        }

        if ($subtotal > $total) {
            $finalPrice = floatval($unitTaxedPrice);
        } else {
            // Net price excluding taxes
            $finalPrice = floatval($unitTaxedPrice) / (1 + (floatval($vat) / 100));
        }

        return $this->numberFormat($finalPrice, $decimals); // es: $unitTaxedPrice / 1,22 or 1.04
    }

    /**
     * Attachments Xml To Email
     *
     * @param        $attachments
     * @param        $emailID
     * @param        $order
     * @param string $type
     *
     * @return array|false|string
     * @since 3.0.0
     *
     */
    public function attachmentXmlToEmail($attachments, $emailID, $order, string $type = 'invoice')
    {
        $provider = 'woocommerce';

        // Send attachments via email ?
        $active = OptionPage::init()->getOptions('invoice_via_email');

        if ('on' !== $active) {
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

        $orderID = $order->get_id();

        if (! $orderID) {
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

        if ('custom_email_completed_order_xml_invoice' === $emailID) {

            try {
                $key = OptionPage::getK();
                $url = esc_url_raw(add_query_arg([
                    self::LIST_TYPE => $orderID,
                    'provider'      => $provider,
                    'key'           => $key,
                    'format'        => 'xml',
                    'choice_type'   => $type,
                    'v'             => time(),
                ],
                    site_url('/' . \WcElectronInvoice\EndPoint\Endpoints::ENDPOINT)));
                // The request is finalized with an api call to api
                $xml     = wp_remote_get($url, \WcElectronInvoice\Functions\getSessionCookieArgs());
                $bodyXml = wp_remote_retrieve_body($xml);

                // Fallback for get XML
                if (! $bodyXml) {
                    // Get xml from order
                    // The request is finalized with an api call to api
                    $bodyXml = getXmlFromOrder($order);
                }

                // Is valid XML ?
                $isXml = isXml($bodyXml);

                // Not valid ?
                if (! $isXml->valid) {
                    return $attachments;
                }

                // File name
                $dataForFileName = array(
                    (object)array(
                        'id'       => $orderID,
                        'provider' => $provider,
                    ),
                );
                $fileName        = GeneralFields::getGeneralInvoiceOptionCountryState() .
                                   GeneralFields::getGeneralInvoiceOptionVatNumber() . '_' .
                                   self::progressiveFileNumber($dataForFileName) . '.xml';

                // Return attachments
                return $this->buildAttachment($order, $fileName, $bodyXml);
            } catch (\Exception $e) {
                return '';
            }
        }

        return $attachments;
    }

    /**
     * Build Attachment
     *
     * @param $order
     * @param $fileName
     * @param $attachments
     *
     * @return array
     * @since 3.0.0
     *
     */
    public function buildAttachment($order, $fileName, $attachments)
    {
        if (! is_subclass_of($order, 'WcElectronInvoice\Providers\Order')) {
            return $attachments;
        }

        // Get pdf data & store in temp file
        $xmlData = $attachments;
        $xmlPath = Plugin::getPluginDirPath('/tempXml/invoice.xml');
        file_put_contents($xmlPath, $xmlData);

        // Initialize new attachments
        $attachments = array();

        // Copy temp file
        $tempFile = copy(
            $xmlPath,
            Plugin::getPluginDirPath('/tempXml') . '/' . $fileName
        );

        if ($tempFile) {
            $attachments[] = Plugin::getPluginDirPath('/tempXml') . '/' . $fileName;
        }

        return $attachments;
    }

    /**
     * viesCheckOrderMeta
     *
     * @param $order
     *
     * @return false
     */
    public static function viesCheckOrderMeta($order)
    {
        $provider = ! empty($order->provider) ? $order->provider : 'woocommerce';

        if (! is_subclass_of($order, 'WcElectronInvoice\Providers\Order')) {
            $orderObj = OrderQuery::instance()->getProviderOrder($order->id, $provider);
        } else {
            $orderObj = $order;
        }

        $orderViesCheck = false;
        // Order vies check meta data
        if (is_subclass_of($orderObj, 'WcElectronInvoice\Providers\Order')) {
            $orderViesCheck = $orderObj->get_meta('order_vies_check') ?: false;
        }

        return $orderViesCheck;
    }

    /**
     * Create
     *
     * @info  tool verifica xml: https://fex-app.com/servizi/verifica
     *
     * @param $ordersData
     *
     * @return string The file path
     * @since 1.0.0
     *
     */
    public function create($ordersData)
    {
        $view       = \WcElectronInvoice\Functions\filterInput($_GET, 'view', FILTER_UNSAFE_RAW);
        $saveFile   = (bool)\WcElectronInvoice\Functions\filterInput($_GET, 'save', FILTER_UNSAFE_RAW);
        $saveBulk   = (bool)\WcElectronInvoice\Functions\filterInput($_GET, 'all', FILTER_UNSAFE_RAW);
        $choiceType = \WcElectronInvoice\Functions\filterInput($_GET, 'choice_type', FILTER_UNSAFE_RAW);

        // GET variable
        $ordersData[0]->view        = $view ?: false;
        $ordersData[0]->save        = $saveFile ?: false;
        $ordersData[0]->save_bulk   = $saveBulk ?: false;
        $ordersData[0]->choice_type = $choiceType ?: 'invoice';

        // Xml file name
        $fileName = GeneralFields::getGeneralInvoiceOptionCountryState() .
                    GeneralFields::getGeneralInvoiceOptionVatNumber() . '_' .
                    self::progressiveFileNumber($ordersData);

        $ordersData[0]->filename = $fileName;

        $style = Plugin::getPluginDirUrl('/assets/css/invoice/fatturaPA_v1.2.2.xsl');
        if ($style && $ordersData[0]->view) {
            $this->addProcessingInstruction(
                'xml-stylesheet',
                "type='text/xsl' href='{$style}'"
            );
        }

        // API Request to api
        return $this->createFromCloud($ordersData);
    }

    /**
     * createFromCloud
     *
     * @info API Request to api
     *
     * @param        $ordersData
     * @param string $returnFile
     *
     * @return string
     *
     */
    public function createFromCloud($ordersData, $returnFile = 'xml')
    {
        $obj = (object)$ordersData[0];
        // If receipt invoice_type is private
        if ('receipt' === $obj->choice_type) {
            $obj->invoice_type = 'private';
        }

        $docType = 'invoice';
        if ('shop_order_refund' === $obj->order_type) {
            $docType = 'credit_note';
        }

        /**
         * BACS
         */
        $iban        = null;
        $bankName    = null;
        $accountName = null;
        $bacs        = get_option('woocommerce_bacs_accounts');
        if (! empty($bacs) && is_array($bacs)) {
            // First bacs account
            $bankName    = $bacs[0]['bank_name'];
            $accountName = $bacs[0]['account_name'];
            $iban        = $bacs[0]['iban'];
        }

        $nature             = apply_filters('wc_el_inv-nature_rc', TaxFields::getNature($obj), $obj);
        $refNorm            = apply_filters('wc_el_inv-ref_norm_rc', TaxFields::getRefN($obj), $obj);
        $provider           = ! empty($obj->provider) ? $obj->provider : 'woocommerce';
        $viesCheckOrderMeta = self::viesCheckOrderMeta($obj);
        $taxesProvider      = TaxesQuery::instance()->getTaxProvider($provider);

        /**
         * Get Vies data for check
         */
        $ordersProviderQuery = \WcElectronInvoice\Providers\OrderQuery::instance();
        $providers           = $ordersProviderQuery->get_providers();
        // Default vies check is active
        $invoiceViesCheck = isWooCommerceActive() && count($providers) === 1 ? TaxFields::getViesCheck() : 'yes';
        $vies             = false;
        if ('yes' === $invoiceViesCheck) {
            // Return vies meta data
            if ('yes' === $viesCheckOrderMeta || 1 === (int)$viesCheckOrderMeta || true === $viesCheckOrderMeta) {
                $vies = true;
            } else {
                $customerVatNumber = $this->customerVatNumber($ordersData);
                $customerCountry   = $this->customerCountry($ordersData);
                if ($customerVatNumber && $customerCountry) {
                    $vies = InvoiceFields::viesCheck($customerVatNumber, $customerCountry, true);
                    if (! is_bool($vies)) {
                        $vies = (is_object($vies) && $vies->valid);
                    }
                }
            }
        }

        // Prefix
        $prefix = OptionPage::init()->getOptions("prefix_{$docType}_number");

        // Suffix
        $suffix           = OptionPage::init()->getOptions('suffix_invoice_number');
        $suffixYear       = OptionPage::init()->getOptions('suffix_year_invoice_number');
        $suffixYearFormat = OptionPage::init()->getOptions('suffix_year_format_invoice_number') ?: 'Y';
        if ('on' === $suffixYear) {
            $suffix = date($suffixYearFormat);
        } else {
            $suffix = isset($suffix) && '' !== $suffix ? $suffix : '';
        }

        $level = \WcElectronInvoice\Wizard::popGetUserLevel();
        if ('credit_note' === $docType && !\WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth')) {
            wp_die(esc_html__('Error: The free plan does not allow credit note creation.', WC_EL_INV_TEXTDOMAIN));
        }

        /**
         * Init params data
         */
        $params['license_key']    = OptionPage::init()->getOptions('license_key');
        $params['plugin_version'] = WC_EL_INV_VERSION;
        $params['data']           = array(
            'id'                     => $obj->id,
            'order_provider'         => $obj->order_provider,
            'xml_style'              => Plugin::getPluginDirUrl('/assets/css/invoice/fatturaPA_v1.2.2.xsl'),
            'view'                   => $obj->view ?? false,
            'save'                   => $obj->save ?? false,
            'save_bulk'              => $obj->save_bulk ?? false,
            'filename'               => $obj->filename, // File name
            'type'                   => $docType, // Invoice od Credit note
            'version'                => $this->version($ordersData),
            'customer_type'          => $obj->invoice_type,
            'file_type'              => $obj->choice_type,
            // DatiTrasmissione
            'transmitter_data'       => array(
                'transmitter_id'      => array(
                    'country_id' => GeneralFields::getGeneralInvoiceOptionCountryState(),
                    'id_code'    => GeneralFields::getGeneralInvoiceTransmitterOptionVatNumber() ?: GeneralFields::getGeneralInvoiceOptionVatNumber(),
                ),
                'progressive'         => $this->progressiveUniqueCode($ordersData),
                'transmitter_format'  => $this->formatTransmission($ordersData),
                'sdi_code'            => $this->codeOrPec($ordersData, 'code'),
                'transmitter_contact' => array(
                    'phone' => GeneralFields::getGeneralInvoiceTransmitterOptionPhone() ?: GeneralFields::getGeneralInvoiceOptionPhoneNumber(),
                    'email' => GeneralFields::getGeneralInvoiceTransmitterOptionEmail() ?: GeneralFields::getGeneralInvoiceOptionEmailAddress(),
                ),
                'recipient_pec'       => $this->codeOrPec($ordersData, 'pec') ?? '',
            ),
            // CedentePrestatore
            'transfer_lender'        => array(
                'personal_data'    => array(
                    'tax_id_vat' => array(
                        'country_id' => GeneralFields::getGeneralInvoiceOptionCountryState(),
                        'id_code'    => GeneralFields::getGeneralInvoiceOptionVatNumber(),
                        'tax_regime' => GeneralFields::getGeneralInvoiceOptionTaxRegime(),
                    ),
                    //'company_name' => '',
                    //'first_name' => '',
                    //'last_name' => '',
                ),
                'place'            => array(
                    'address'     => GeneralFields::getGeneralInvoiceOptionAddress(),
                    'zip_code'    => GeneralFields::getGeneralInvoiceOptionPostCode(),
                    'city'        => GeneralFields::getGeneralInvoiceOptionCity(),
                    'province_id' => GeneralFields::getGeneralInvoiceOptionCountryProvince(),
                    'country_id'  => GeneralFields::getGeneralInvoiceOptionCountryState(),
                ),
                'rea_registration' => array(
                    'office'             => GeneralFields::getGeneralInvoiceOptionProvinceOfficeBusinessRegister() ?? '',
                    'number'             => GeneralFields::getGeneralInvoiceOptionReaNumber() ?? '',
                    'liquidation_status' => GeneralFields::getGeneralInvoiceOptionLiquidationStatus() ?? '',
                ),
                'contact'          => array(
                    'phone' => GeneralFields::getGeneralInvoiceOptionPhoneNumber() ?? '',
                    'email' => GeneralFields::getGeneralInvoiceOptionEmailAddress() ?? '',
                ),
            ),
            // CessionarioCommittente
            'transferee_client'      => array(
                'personal_data' => array(
                    'tax_id_vat'   => array(
                        'country_id' => $this->customerCountry($ordersData),
                        'id_code'    => $this->customerVatNumber($ordersData),
                    ),
                    'tax_id_code'  => $this->customerTaxCodeNumber($ordersData) ?? '',
                    'company_name' => $this->customerCompany($ordersData) ?? '',
                    'first_name'   => $this->customerName($ordersData) ?? '',
                    'last_name'    => $this->customerLastName($ordersData) ?? '',
                ),
                'place'         => array(
                    'address'     => $this->customerAddress($ordersData),
                    'zip_code'    => $this->customerPostCode($ordersData),
                    'city'        => $this->customerCity($ordersData),
                    'province_id' => $this->customerState($ordersData),
                    'country_id'  => $this->customerCountry($ordersData),
                ),
            ),
            // FatturaElettronicaBody
            'invoice_body'           => array(
                // #2.1
                'general_data'          => array(
                    'doc_type'       => $this->documentType($obj),
                    'currency'       => apply_filters('wc_el_inv-xml_currency', 'EUR', $obj->currency),
                    'date'           => $this->dateInvoice($obj),
                    'invoice_number' => $this->invoiceNumber($obj),
                    'invoice_prefix' => $prefix,
                    'invoice_suffix' => $suffix,
                ),
                // #2.1.1.6
                'stamp_data'            => array(
                    //'virtual' => '',
                    //'amount'  => '',
                ),
                // #2.1.1.7
                'provident_fund'        => array(
                    //'type'                     => '',
                    //'rate'                     => '',
                    //'amount_contribution_fund' => '',
                    //'taxable_amount'           => '',
                    //'taxable_amount_rate'      => '',
                ),
                // #2.1.1.9
                'total_document_amount' => $this->numberFormat(
                    multiCurrencyConversion($this->total($obj), $obj->currency, 'EUR'),
                    2
                ),
            ),
            // DatiOrdineAcquisto
            'purchase_order_data'    => array(
                //'id'   => '',
                //'date' => '',
            ),
            // DatiFattureCollegate
            'connected_invoice_data' => array(
                //'id'   => '',
                //'date' => '',
            ),
            // DettaglioLinee
            'order_items'            => array(),
            // DatiRiepilogo
            'summary_data'           => array(),
            // DatiPagamento
            'payment_data'           => array(
                'terms_payment'   => '',
                'payment_amount'  => '',
                'payment_details' => '',

                'beneficiary'           => '',
                'financial_institution' => '',
                'iban'                  => '',
            ),
        );

        /**
         * transfer_lender
         */
        if (GeneralFields::getGeneralInvoiceOptionCompanyName()) {
            $params['data']['transfer_lender']['personal_data']['company_name'] = GeneralFields::getGeneralInvoiceOptionCompanyName();
        }
        if (! GeneralFields::getGeneralInvoiceOptionCompanyName()) {
            $params['data']['transfer_lender']['personal_data']['first_name'] = GeneralFields::getGeneralInvoiceOptionName();
            $params['data']['transfer_lender']['personal_data']['last_name']  = GeneralFields::getGeneralInvoiceOptionSurname();
        }

        /**
         * connected_invoice_data
         */
        if ('shop_order_refund' === $obj->order_type) {
            $docID                                            = $this->docID($obj);
            $params['data']['connected_invoice_data']['id']   = $docID;
            $params['data']['connected_invoice_data']['date'] = $this->dateCompleted($obj, true);
        } else {
            $docID                                         = $this->docID($obj);
            $params['data']['purchase_order_data']['id']   = "#{$docID}";
            $params['data']['purchase_order_data']['date'] = $this->dateCompleted($obj);
        }

        /**
         * invoice_body > stamp_data
         */
        // It is not convenient to move it to the cloud as it is an internal logic of the POP plugin
        // Moving it to the cloud means sending other data.
        if (true === apply_filters('wc_el_inv-stamp_duty_enable', true, $obj)) {
            $totalsNoTaxProduct = getNoTaxProductItemsTotals($obj->items);
            if ('shop_order' === $obj->order_type &&
                (! $taxesProvider->is_tax_enabled() && ! $nature && ! $refNorm) ||
                ($totalsNoTaxProduct > 0.00) ||
                true === apply_filters('wc_el_inv-stamp_duty_force_apply', false, $obj)
            ) {
                $addDuty = OptionPage::init()->getOptions('add_stamp_duty');
                if ('on' === $addDuty) {
                    if ((isset($obj->total_tax) && 0 === (int)$obj->total_tax) ||
                        true === apply_filters('wc_el_inv-stamp_duty_force_apply', false, $obj)
                    ) {
                        if (floatval($obj->total) > floatval('77.47')) {
                            $params['data']['invoice_body']['stamp_data']['virtual'] = 'SI';
                            $params['data']['invoice_body']['stamp_data']['amount']  = $this->numberFormat(floatval('2.00'),
                                2);
                        }
                    }
                }
            }
        }

        /**
         * invoice_body > provident_fund
         */
        // It is not convenient to move it to the cloud as it is an internal logic of the POP plugin
        // Moving it to the cloud means sending other data.
        if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
            'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
        ) {
            if (true === apply_filters('wc_el_inv-rivalsa_inps_enable', true, $obj)) {
                $addRivalsa = OptionPage::init()->getOptions('add_rivalsa_inps');
                if ('on' === $addRivalsa && 'invoice' === $docType) {
                    if (! empty($obj->items_fee)) {
                        $itemRefundFeeName = null;
                        foreach ($obj->items_fee as $itemFees) {
                            if (! empty($itemFees['refund_fee'])) {
                                $itemRefundFeeName = isset($itemFees['refund_fee']['name']) ? trim($itemFees['refund_fee']['name']) : '';
                            }
                        }
                        foreach ($obj->items_fee as $itemFees) {
                            if (! isset($itemFees['refund_fee']) && ! $itemRefundFeeName) {
                                $itemFeeName    = isset($itemFees['name']) ? trim($itemFees['name']) : '';
                                $rivalsaFeeName = apply_filters('wc_el_inv-rivalsa_inps_name', 'Rivalsa INPS');
                                if ($itemFeeName === $rivalsaFeeName) {
                                    $totalsNoTaxProduct                                                           = getNoTaxProductItemsTotals($obj->items);
                                    $params['data']['invoice_body']['provident_fund']['type']                     = 'TC22';
                                    $params['data']['invoice_body']['provident_fund']['rate']                     = apply_filters('wc_el_inv-rivalsa_inps-AlCassa',
                                        '4.00');
                                    $params['data']['invoice_body']['provident_fund']['amount_contribution_fund'] = $this->numberFormat($itemFees['total'],
                                        2);
                                    $params['data']['invoice_body']['provident_fund']['taxable_amount']           = $this->numberFormat($totalsNoTaxProduct,
                                        2);
                                    $params['data']['invoice_body']['provident_fund']['taxable_amount_rate']      = apply_filters('wc_el_inv-rivalsa_inps-AliquotaIVA',
                                        '0.00');
                                    $params['data']['invoice_body']['provident_fund']['nature']                   = apply_filters('wc_el_inv-rivalsa_inps-Natura',
                                        'N2.2');
                                }
                            }
                        }
                    }
                }
            }
        }

        /**
         * order_items (shop_order)
         */
        if (! empty($obj->items) && 'shop_order' === $obj->order_type) {
            // ********************************************************************************************** //
            // Shop order items
            // ********************************************************************************************** //
            foreach ($obj->items as $item) {
                $id      = isset($item['variation_id']) && '0' !== $item['variation_id'] ? $item['variation_id'] : $item['product_id'];
                $product = ProductsQuery::instance()->getProduct($id, $obj->provider);

                // product code
                $code = isset($id) && 0 !== (int)$id ? "{$id}" : $item['id'];

                // Total item refund
                if (0 === intval($item['quantity'])) {
                    continue;
                }

                // Remove product to zero total
                if (true === apply_filters('wc_el_inv-shop_items_remove_product_zero_total', false) &&
                    0.00 === floatval($item['total']) && 0.00 === floatval($item['subtotal'])
                ) {
                    continue;
                }

                // Set discount unit
                $discountUnit = $this->numberFormat((($item['subtotal'] - $item['total'])));
                // Set Unit Price if have discount or not
                $PrezzoUnitario = multiCurrencyConversion($this->calcUnitPrice($item, $ordersData, $vies),
                    $obj->currency, 'EUR');

                if ('0' !== $obj->discount_total && $this->numberFormat($item['subtotal']) > $this->numberFormat($item['total'])) {
                    $discountType       = 'SC';
                    $discountPercentage = $this->numberFormat($this->percentageDiscount($item['subtotal'],
                        $item['total']), 2);
                    $discountUnit       = multiCurrencyConversion($discountUnit, $obj->currency, 'EUR');
                    $PrezzoTotale       = multiCurrencyConversion($item['total'], $obj->currency, 'EUR');
                } else {
                    $discountType       = null;
                    $discountPercentage = null;
                    $discountUnit       = null;
                    // Total
                    $total        = ($this->numberFormat($PrezzoUnitario) * abs($item['quantity']));
                    $PrezzoTotale = multiCurrencyConversion($total, $obj->currency, 'EUR');
                }

                $itemNature = '';

                /**
                 * 1. Company UE and valid VIES
                 * 2. Company and Private extra UE
                 * 3. All other cases (including EU companies with invalid VIES)
                 */
                // Regime forfettario / minimi
                if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                    'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                ) {
                    $itemRate = $this->numberFormat(0, 2);

                    if ($nature) {
                        $itemNature = $nature;
                    } else {
                        $itemNature = 'N2.2';
                    }
                } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                    // Agenzie viaggi e turismo (art.74-ter, DPR 633/72)
                    // Zero rate if total tax is zero
                    if ((0.00 === floatval($item['total_tax']))) {
                        $rate = 0;
                    } else {
                        $rate = $this->taxRate($item);
                    }
                    $itemRate = $this->numberFormat($rate, 2);
                    if (floatval($rate) === 0.00) {
                        $itemNature = 'N5';
                    } else {
                        if ($nature) {
                            $itemNature = $nature;
                        }
                    }
                } else {
                    // Reverse charge
                    if ($nature && true === $vies &&
                        in_array($this->customerCountry($ordersData), GeneralFields::getEuCountries(), true) &&
                        'IT' !== $this->customerCountry($ordersData)
                    ) {
                        $itemRate   = $this->numberFormat(0, 2);
                        $itemNature = $nature;
                    } elseif ($nature && ! in_array($this->customerCountry($ordersData),
                            GeneralFields::getEuCountries(), true)) {
                        $itemRate   = $this->numberFormat(0, 2);
                        $itemNature = $nature;
                    } else {
                        // Zero rate if total tax is zero
                        if ((0.00 === floatval($item['total_tax']))) {
                            $rate = 0;
                        } else {
                            $rate = $this->taxRate($item);
                        }
                        $itemRate = $this->numberFormat($rate, 2);
                        if ($product instanceof \WC_Product && 'none' === $product->get_tax_status() ||
                            (0.00 === floatval($item['total_tax']))
                        ) {
                            $gift = getPostMeta('_active_gift_product', null, $item['product_id'], true, 'product');
                            if ('yes' === $gift) {
                                $itemNature = 'N2.2';
                            } else {
                                if (getN4RefNormative()) {
                                    $itemNature = 'N4';
                                } else {
                                    if (! $nature) {
                                        $itemNature = 'N2.2';
                                    } else {
                                        $itemNature = $nature;
                                    }
                                    $itemNature = apply_filters('wc_el_inv-no_tax_regime_iva_natura', $itemNature,
                                        $obj);
                                }
                            }
                        } elseif ($nature && $refNorm && in_array($this->customerCountry($ordersData),
                                GeneralFields::getEuCountries(), true)) {
                            $itemNature = $nature;
                        }
                    }
                }

                // #2.2.1
                $params['data']['order_items'][] = array(
                    'item_code'        => array(
                        'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                        'value' => $code,
                    ),
                    'description'      => $this->productDescription($item),
                    'quantity'         => $this->numberFormat($item['quantity'], 2),
                    'unit'             => 'N.',
                    'discount_type'    => $discountType ?? '',
                    'discount_percent' => 0 < $discountPercentage ? $this->numberFormat($discountPercentage) : '',
                    'discount_amount'  => $this->numberFormat($discountUnit) ?? '',
                    'unit_price'       => $this->numberFormat($PrezzoUnitario),
                    'total_price'      => $this->numberFormat($PrezzoTotale),
                    'rate'             => $this->numberFormat($itemRate, 2),
                    'nature'           => $itemNature,
                );
            }
            // Add order Fee
            if (! empty($obj->items_fee)) {
                $itemsFees    = $obj->items_fee;
                $itemFeeTotal = $itemFeeTotalTax = $refundFee = $rate = $itemFeeName = null;
                // Set data fee
                foreach ($itemsFees as $key => $itemFees) {
                    if (! isset($itemFees['refund_fee'])) {
                        $itemFeeName = isset($itemFees['name']) ? trim($itemFees['name']) : '';
                        // Get tax by country
                        $country  = $this->customerCountry($ordersData);
                        $city     = strtoupper($this->customerCity($ordersData));
                        $taxClass = $itemFees['tax_class'] ?? null;

                        if ($taxClass) {
                            $taxes    = \WC_Tax::get_rates_for_tax_class($taxClass);
                            $taxRates = array();
                            foreach ($taxes as $tax) {
                                $taxRates = $tax;

                                // Get tax rate from taxes by country
                                if ($tax->tax_rate_country === $country &&
                                    0 === (int)$tax->city_count
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }

                                // Get tax rate from taxes by country and city
                                if ($tax->tax_rate_country === $country &&
                                    0 < (int)$tax->city_count &&
                                    in_array($city, $tax->city, true)
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }
                            }
                        }

                        if (empty($taxRates)) {
                            $taxRates = \WC_Tax::get_base_tax_rates();
                            if (! empty($taxRates)) {
                                $taxRate = reset($taxRates);
                                $rate    = is_array($taxRate) ? $taxRate['rate'] : $taxRate->tax_rate;
                            }
                        } elseif (is_object($taxRates)) {
                            $rate = $this->numberFormat($taxRates->tax_rate, 0);
                        } else {
                            if (! empty($taxRates)) {
                                $taxRate = reset($taxRates);
                                $rate    = is_array($taxRate) ? $taxRate['rate'] : $taxRate->tax_rate;
                            } else {
                                $rate = 0;
                            }
                        }

                        $itemFeeTotal    = isset($itemsFees[$key]['total']) ? $itemsFees[$key]['total'] : null;
                        $itemFeeTotalTax = isset($itemsFees[$key]['total_tax']) ? $itemsFees[$key]['total_tax'] : null;

                        // Zero rate if total tax is zero
                        if (0.00 === floatval($itemFeeTotalTax)) {
                            $rate = 0;
                        }
                    }
                    $refundFee = isset($itemFees['refund_fee']) ? $itemFees['refund_fee'] : null;

                    // Refund fee - recalculate fee total and total tax
                    if (! $refundFee && ! empty($refundFee)) {
                        $itemFeeTotal    = floatval($itemFeeTotal) - floatval($refundFee['total']);
                        $itemFeeTotalTax = floatval($itemFeeTotalTax) - floatval($refundFee['total_tax']);
                    }

                    // #2.2.1
                    $rivalsaFeeName   = apply_filters('wc_el_inv-rivalsa_inps_name', 'Rivalsa INPS');
                    $stampDutyFeeName = apply_filters('wc_el_inv-stamp_duty_name', 'Imposta di Bollo');
                    if ($stampDutyFeeName !== $itemFeeName && $rivalsaFeeName !== $itemFeeName) {
                        if (isset($itemFees['name']) && $itemFeeTotal) {
                            $itemFeeTotal = multiCurrencyConversion($itemFeeTotal, $obj->currency, 'EUR');
                            $itemRate     = $itemNature = '';
                            if (0.00 !== floatval($itemFeeTotal) || 0.00 !== floatval($itemFeeTotalTax)) {
                                /**
                                 * 1. Company UE and valid VIES
                                 * 2. Company and Private extra UE
                                 * 3. All other cases (including EU companies with invalid VIES)
                                 */
                                // Regime forfettario / minimi
                                if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                                    'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                                ) {
                                    $itemRate = $this->numberFormat(0, 2);
                                    if ($nature) {
                                        $itemNature = $nature;
                                    } else {
                                        $itemNature = 'N2.2';
                                    }
                                } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                                    // Agenzie viaggi e turismo (art.74-ter, DPR 633/72)
                                    $itemRate = $this->numberFormat($rate, 2);
                                    if (floatval($rate) === 0.00) {
                                        $itemNature = 'N5';
                                    } else {
                                        if ($nature) {
                                            $itemNature = $nature;
                                        }
                                    }
                                } else {
                                    // Reverse charge
                                    if ($nature && true === $vies &&
                                        in_array($this->customerCountry($ordersData),
                                            GeneralFields::getEuCountries(),
                                            true) &&
                                        'IT' !== $this->customerCountry($ordersData)
                                    ) {
                                        $itemRate   = $this->numberFormat(0, 2);
                                        $itemNature = $nature;
                                    } elseif ($nature && ! in_array($this->customerCountry($ordersData),
                                            GeneralFields::getEuCountries(),
                                            true)) {
                                        $itemRate   = $this->numberFormat(0, 2);
                                        $itemNature = $nature;
                                    } else {
                                        $itemRate = $this->numberFormat($rate, 2);
                                        if (0.00 === floatval($itemFeeTotalTax)) {
                                            if (! $nature) {
                                                $itemNature = 'N2.2';
                                            } else {
                                                $itemNature = $nature;
                                            }
                                            $itemNature = apply_filters('wc_el_inv-no_tax_regime_iva_natura',
                                                $itemNature, $obj);
                                        } elseif ($nature && $refNorm && in_array($this->customerCountry($ordersData),
                                                GeneralFields::getEuCountries(), true)) {
                                            $itemNature = $nature;
                                        }
                                    }
                                }
                            }
                            $params['data']['order_items'][] = array(
                                'item_code'        => array(
                                    'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                                    'value' => apply_filters('wc_el_inv-CODE_FEE', self::CODE_FEE),
                                ),
                                'description'      => $itemFeeName,
                                'quantity'         => $this->numberFormat('1', 2),
                                'unit'             => 'N.',
                                'discount_type'    => '',
                                'discount_percent' => '',
                                'discount_amount'  => '',
                                'unit_price'       => $this->numberFormat($itemFeeTotal, null, false),
                                'total_price'      => $this->numberFormat($itemFeeTotal, null, false),
                                'rate'             => $this->numberFormat($itemRate, 2),
                                'nature'           => $itemNature,
                            );
                        }
                    }
                }
                if (0.00 !== floatval($itemFeeTotal) || 0.00 !== floatval($itemFeeTotalTax)) {
                    // #2.2.1
                    $stampDutyFeeName = apply_filters('wc_el_inv-stamp_duty_name', 'Imposta di Bollo');
                    if ($stampDutyFeeName === $itemFeeName) {
                        // Virtual Duty charged to the customer
                        $addDuty            = OptionPage::init()->getOptions('add_stamp_duty');
                        $paidCustomerDuty   = OptionPage::init()->getOptions('stamp_duty_paid_customer');
                        $totalsNoTaxProduct = getNoTaxProductItemsTotals($obj->items);
                        if ('shop_order' === $obj->order_type &&
                            (! $taxesProvider->is_tax_enabled() && ! $nature && ! $refNorm) ||
                            ($totalsNoTaxProduct > 0.00) ||
                            true === apply_filters('wc_el_inv-stamp_duty_by_customer_apply', false, $obj)
                        ) {
                            if ('on' === $addDuty && 'on' === $paidCustomerDuty) {
                                if ((isset($obj->total_tax) && 0 === (int)$obj->total_tax) ||
                                    true === apply_filters('wc_el_inv-stamp_duty_by_customer_apply', false, $obj)
                                ) {
                                    if (floatval($obj->total) > floatval('77.47')) {
                                        // #2.2.1
                                        $params['data']['order_items'][] = array(
                                            'item_code'        => array(
                                                'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                                                'value' => apply_filters('wc_el_inv-CODE_STAMP_DUTY',
                                                    self::CODE_STAMP_DUTY),
                                            ),
                                            'description'      => __('Virtual stamp duty charged to the customer',
                                                WC_EL_INV_TEXTDOMAIN),
                                            'quantity'         => $this->numberFormat('1', 2),
                                            'unit'             => 'N.',
                                            'discount_type'    => '',
                                            'discount_percent' => '',
                                            'discount_amount'  => '',
                                            'unit_price'       => $this->numberFormat(2),
                                            'total_price'      => $this->numberFormat(2),
                                            'rate'             => $this->numberFormat(0, 2),
                                            'nature'           => apply_filters('wc_el_inv-stamp_duty_by_customer-Natura',
                                                'N2.2'),
                                        );
                                    }
                                }
                            }
                        }
                    }
                }
            }
            // ********************************************************************************************** //
            // Not expected in the xml file, we manage it as a product!
            // Shipping rate tax
            // Shipping line
            $shippingTitle = '';
            if ('disabled' !== GeneralFields::getGeneralShippingLocation()) {
                if ($this->numberFormat(0) !== $this->numberFormat($obj->shipping_total)) {
                    // Check if is refund total shipping
                    $provider            = ! empty($obj->provider) ? $obj->provider : 'woocommerce';
                    $orderForShipping    = OrderQuery::instance()->getProviderOrder($obj->id, $provider);
                    $totalShipping       = floatval($orderForShipping->get_shipping_total());
                    $totalShippingTax    = floatval($orderForShipping->get_shipping_tax());
                    $shippingTotalRefund = false;
                    $refunded            = $refundedTax = 0;
                    $taxRates            = array();
                    foreach ($orderForShipping->get_items('shipping') as $itemID => $item) {
                        $shippingData  = $item->get_data();
                        $shippingTitle = $shippingData['name'];
                        // Get tax by country
                        $country = $this->customerCountry($ordersData);
                        $city    = strtoupper($this->customerCity($ordersData));
                        $taxes   = $taxesProvider->get_rates_for_tax_class($item->get_tax_class());
                        if (! empty($taxes)) {
                            $taxRates = array();

                            foreach ($taxes as $tax) {
                                $taxRates = $tax;

                                // Get tax rate from taxes by country
                                if ($tax->tax_rate_country === $country &&
                                    0 === (int)$tax->city_count
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }

                                // Get tax rate from taxes by country and city
                                if ($tax->tax_rate_country === $country &&
                                    0 < (int)$tax->city_count &&
                                    in_array($city, $tax->city, true)
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }
                            }
                        }

                        if (! empty($taxRates) && is_object($taxRates)) {
                            $id = $taxRates->tax_rate_id;
                            // Refund total
                            $refunded = floatval($orderForShipping->get_total_refunded_for_item($itemID,
                                'shipping'));
                            // Refund tax
                            if (1 === intval($taxRates->tax_rate_shipping)) {
                                $refundedTax = floatval($orderForShipping->get_tax_refunded_for_item($itemID,
                                    $id[0],
                                    'shipping')
                                );
                            }
                        }

                        if ($refunded === $totalShipping && $refundedTax === $totalShippingTax) {
                            $shippingTotalRefund = true;
                            // Reset shipping total data
                            $obj->shipping_total = $this->numberFormat(0);
                        } else {

                            if (isset($obj->items_shipping[1]) && is_array($obj->items_shipping[1])) {
                                $dataShippingPartialRefund = $obj->items_shipping[1]['refund_shipping'];
                                $totalShipping             = $orderForShipping->get_shipping_total() - $dataShippingPartialRefund['total'];
                                $totalShippingTax          = $orderForShipping->get_shipping_tax() - $dataShippingPartialRefund['total_tax'];
                            }
                        }
                    }

                    if (! $shippingTotalRefund) {
                        // Rate based local tax
                        if (! empty($taxRates) &&
                            0.00 !== floatval($totalShippingTax)
                        ) {
                            if (is_object($taxRates)) {
                                $rate = $this->numberFormat($taxRates->tax_rate, 0);
                            } elseif (is_array($taxRates) && is_object($taxRates[0])) {
                                $rate = $this->numberFormat($taxRates[0]->tax_rate, 0);
                            }
                        } elseif (0.00 === floatval($totalShippingTax)) {
                            // Zero rate if total tax is zero
                            $rate = 0;
                        } else {
                            $rate = $this->shippingRate($provider);
                        }

                        /**
                         * Shipping description
                         */
                        $shippingDescForInvoice = $shippingTitle ?: 'Spedizione';
                        $shippingDescForInvoice = apply_filters('wc_el_inv-shipping_description_for_invoice',
                            'Spedizione' . ' ' . $shippingDescForInvoice);

                        $totalShipping = multiCurrencyConversion($totalShipping, $obj->currency, 'EUR');

                        $itemNature = '';

                        /**
                         * 1. Company UE and valid VIES
                         * 2. Company and Private extra UE
                         * 3. All other cases (including EU companies with invalid VIES)
                         */
                        // Regime forfettario / minimi
                        if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                            'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                        ) {
                            $itemRate = $this->numberFormat(0, 2);
                            if ($nature) {
                                $itemNature = $nature;
                            } else {
                                $itemNature = 'N2.2';
                            }
                        } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                            // Agenzie viaggi e turismo (art.74-ter, DPR 633/72)
                            $itemRate = $this->numberFormat($rate, 2);
                            if (floatval($rate) === 0.00) {
                                $itemNature = 'N5';
                            } else {
                                if ($nature) {
                                    $itemNature = $nature;
                                }
                            }
                        } else {
                            // Reverse charge
                            if ($nature && true === $vies &&
                                in_array($this->customerCountry($ordersData), GeneralFields::getEuCountries(),
                                    true) &&
                                'IT' !== $this->customerCountry($ordersData)
                            ) {
                                $itemRate   = $this->numberFormat(0, 2);
                                $itemNature = $nature;
                            } elseif ($nature && ! in_array($this->customerCountry($ordersData),
                                    GeneralFields::getEuCountries(), true)) {
                                $itemRate   = $this->numberFormat(0, 2);
                                $itemNature = $nature;
                            } else {
                                $itemRate = $this->numberFormat($rate, 2);
                                if (0.00 === floatval($totalShippingTax)) {
                                    $itemNature = apply_filters('wc_el_inv-shipping_notax_nature', 'N2.2', $obj);
                                } elseif ($nature && $refNorm && in_array($this->customerCountry($ordersData),
                                        GeneralFields::getEuCountries(), true)) {
                                    $itemNature = $nature;
                                }
                            }
                        }

                        // #2.2.1
                        $params['data']['order_items'][] = array(
                            'item_code'        => array(
                                'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                                'value' => apply_filters('wc_el_inv-CODE_SHIPPING', self::CODE_SHIPPING),
                            ),
                            'description'      => \WcElectronInvoice\Functions\stripTags($shippingDescForInvoice, true),
                            'quantity'         => $this->numberFormat('1', 2),
                            'unit'             => 'N.',
                            'discount_type'    => '',
                            'discount_percent' => '',
                            'discount_amount'  => '',
                            'unit_price'       => $this->numberFormat($totalShipping),
                            'total_price'      => $this->numberFormat($totalShipping),
                            'rate'             => $this->numberFormat($itemRate, 2),
                            'nature'           => $itemNature,
                        );
                    }
                }
            }
            // ********************************************************************************************** //
            // Refund order
            // ********************************************************************************************** //
        } elseif (! empty($obj->current_refund_items) && 'shop_order_refund' === $obj->order_type) {
            // Set refund item meta data for product
            $refundItemMeta = array();
            if (! empty($obj->items)) {
                foreach ($obj->items as $item) {
                    $id                  = isset($item['variation_id']) && '0' !== $item['variation_id'] ? $item['variation_id'] : $item['product_id'];
                    $refundItemMeta[$id] = $item['meta_data'];
                }
            }

            // Refund items
            foreach ($obj->current_refund_items as $item) {
                // product code
                $productID = isset($item['product_id']) ? $item['product_id'] : null;
                $id        = isset($item['variation_id']) && '0' !== $item['variation_id'] ? $item['variation_id'] : $productID;
                $code      = isset($id) ? "{$id}" : '';
                $provider  = ! empty($obj->provider) ? $obj->provider : 'woocommerce';
                $product   = ProductsQuery::instance()->getProduct($id, $provider);

                // Refund product
                if ($product) {
                    // Zero rate if total tax is zero
                    if ((0.00 === floatval($item['total_tax']))) {
                        $rate = 0;
                    } else {
                        $rate = $this->taxRate($item);
                    }

                    // Set item meta data
                    $item['meta_data'] = $refundItemMeta[$id];

                    // Unit price
                    $unitPrice    = multiCurrencyConversion($this->calcUnitPrice($item, $ordersData, $vies),
                        $obj->currency, 'EUR');
                    $PrezzoTotale = multiCurrencyConversion(abs($item['total']), $obj->currency, 'EUR');

                    $itemNature = '';

                    /**
                     * 1. Company UE and valid VIES
                     * 2. Company and Private extra UE
                     * 3. All other cases (including EU companies with invalid VIES)
                     */
                    // Regime forfettario / minimi
                    if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                        'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                    ) {
                        $itemRate = $this->numberFormat(0, 2);
                        if ($nature) {
                            $itemNature = $nature;
                        } else {
                            $itemNature = 'N2.2';
                        }
                    } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                        // Agenzie viaggi e turismo (art.74-ter, DPR 633/72)
                        $itemRate = $this->numberFormat($rate, 2);
                        if (floatval($rate) === 0.00) {
                            $itemNature = 'N5';
                        } else {
                            if ($nature) {
                                $itemNature = $nature;
                            }
                        }
                    } else {
                        // Reverse charge
                        if ($nature && true === $vies &&
                            in_array($this->customerCountry($ordersData), GeneralFields::getEuCountries(),
                                true) &&
                            'IT' !== $this->customerCountry($ordersData)
                        ) {
                            $itemRate   = $this->numberFormat(0, 2);
                            $itemNature = $nature;
                        } elseif ($nature && ! in_array($this->customerCountry($ordersData),
                                GeneralFields::getEuCountries(),
                                true)) {
                            $itemRate   = $this->numberFormat(0, 2);
                            $itemNature = $nature;
                        } else {
                            $itemRate = $this->numberFormat($rate, 2);
                            if ($product instanceof \WC_Product && 'none' === $product->get_tax_status() ||
                                (0.00 === floatval($item['total_tax']) || 0.00 === abs($item['total_tax']))
                            ) {
                                $gift = getPostMeta('_active_gift_product', null, $item['product_id'], true,
                                    'product');
                                if ('yes' === $gift) {
                                    $itemNature = 'N2.2';
                                } else {
                                    if (getN4RefNormative()) {
                                        $itemNature = 'N4';
                                    } else {
                                        if (! $nature) {
                                            $itemNature = 'N2.2';
                                        } else {
                                            $itemNature = $nature;
                                        }
                                        $itemNature = apply_filters('wc_el_inv-no_tax_regime_iva_natura', $itemNature,
                                            $obj);
                                    }
                                }
                            } elseif ($nature && $refNorm && in_array($this->customerCountry($ordersData),
                                    GeneralFields::getEuCountries(), true)) {
                                $itemNature = $nature;
                            }
                        }
                    }

                    // #2.2.1
                    $params['data']['order_items'][] = array(
                        'item_code'        => array(
                            'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                            'value' => $code,
                        ),
                        'description'      => $this->productDescription($item, 'refund'),
                        'quantity'         => $this->numberFormat(abs($item['quantity']), 2),
                        'unit'             => 'N.',
                        'discount_type'    => '',
                        'discount_percent' => '',
                        'discount_amount'  => '',
                        'unit_price'       => $this->numberFormat($unitPrice),
                        'total_price'      => $this->numberFormat($PrezzoTotale),
                        'rate'             => $this->numberFormat($itemRate, 2),
                        'nature'           => $itemNature,
                    );
                }

                // Refund Fee
                if (isset($item['refund_type']) && 'fee' === $item['refund_type']) {
                    $itemFeeName = $item['name'];
                    $total       = isset($item['total']) ? $item['total'] : 0;
                    $totalTax    = isset($item['total_tax']) ? $item['total_tax'] : 0;

                    $itemsFees = $obj->items_fee;
                    foreach ($itemsFees as $key => $itemFees) {
                        // Get fee data
                        if (! isset($itemFees['refund_fee'])) {
                            $total    = isset($itemsFees[$key]['total']) ? $itemsFees[$key]['total'] : null;
                            $totalTax = isset($itemsFees[$key]['total_tax']) ? $itemsFees[$key]['total_tax'] : null;
                        }

                        // Get tax class
                        $taxClass = $itemFees['tax_class'] ?? null;
                        if ($taxClass) {
                            $taxRates = array();
                            $taxes    = $taxesProvider->get_rates_for_tax_class($taxClass);
                            foreach ($taxes as $tax) {
                                $taxRates = $tax;

                                // Get tax rate from taxes by country
                                if ($tax->tax_rate_country === $country &&
                                    0 === (int)$tax->city_count
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }

                                // Get tax rate from taxes by country and city
                                if ($tax->tax_rate_country === $country &&
                                    0 < (int)$tax->city_count &&
                                    in_array($city, $tax->city, true)
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }
                            }
                        }
                        if (empty($taxRates)) {
                            $taxRates = $taxesProvider->get_rates_for_tax_class($taxClass);
                            if (! empty($taxRates)) {
                                $taxRate = reset($taxRates);
                                $rate    = is_array($taxRate) ? $taxRate['rate'] : $taxRate->tax_rate;
                            }
                        } elseif (is_object($taxRates)) {
                            $rate = $this->numberFormat($taxRates->tax_rate, 0);
                        } else {
                            if (! empty($taxRates)) {
                                $taxRate = reset($taxRates);
                                $rate    = is_array($taxRate) ? $taxRate['rate'] : $taxRate->tax_rate;
                            } else {
                                $rate = 0;
                            }
                        }

                        // Rate based local tax
                        if (! empty($taxRates) &&
                            is_object($taxRates) &&
                            (0.00 !== floatval($totalTax) || 0.00 !== abs($totalTax))
                        ) {
                            $rate = $this->numberFormat($taxRates->tax_rate, 0);
                        } else {
                            $rate = $item['tax_rate'];
                        }
                        if (0.00 === floatval($totalTax) || 0.00 === abs($totalTax)) {
                            // Zero rate if total tax is zero
                            $rate = 0;
                        }

                        // Set item fee data
                        if (isset($itemFees['name']) && $itemFeeName === $itemFees['name'] && $item['total']) {

                            $PrezzoUnitario = multiCurrencyConversion($item['total'], $obj->currency, 'EUR');
                            $PrezzoTotale   = multiCurrencyConversion($item['total'], $obj->currency, 'EUR');

                            $itemNature = '';

                            /**
                             * 1. Company UE and valid VIES
                             * 2. Company and Private extra UE
                             * 3. All other cases (including EU companies with invalid VIES)
                             */
                            // Regime forfettario / minimi
                            if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                                'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                            ) {
                                $itemRate = $this->numberFormat(0, 2);
                                if ($nature) {
                                    $itemNature = $nature;
                                } else {
                                    $itemNature = 'N2.2';
                                }
                            } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                                $itemRate = $this->numberFormat($rate, 2);
                                if (floatval($rate) === 0.00) {
                                    $itemNature = 'N5';
                                } else {
                                    if ($nature) {
                                        $itemNature = $nature;
                                    }
                                }
                            } else {
                                // Reverse charge
                                if ($nature && true === $vies &&
                                    in_array($this->customerCountry($ordersData),
                                        GeneralFields::getEuCountries(),
                                        true) &&
                                    'IT' !== $this->customerCountry($ordersData)
                                ) {
                                    $itemRate   = $this->numberFormat(0, 2);
                                    $itemNature = $nature;
                                } elseif ($nature && ! in_array($this->customerCountry($ordersData),
                                        GeneralFields::getEuCountries(),
                                        true)) {
                                    $itemRate   = $this->numberFormat(0, 2);
                                    $itemNature = $nature;
                                } else {
                                    $itemRate = $this->numberFormat($rate, 2);
                                    if (0.00 === floatval($rate) || 0.00 === abs($rate)) {
                                        $stampDutyFeeName = apply_filters('wc_el_inv-stamp_duty_name',
                                            'Imposta di Bollo');
                                        $rivalsaFeeName   = apply_filters('wc_el_inv-rivalsa_inps_name',
                                            'Rivalsa INPS');
                                        if ($stampDutyFeeName === $item['name']) {
                                            $itemNature = 'N1';
                                        }
                                        if ($rivalsaFeeName === $item['name']) {
                                            $itemNature = 'N2.2';
                                        }
                                    } elseif ($nature && $refNorm && in_array($this->customerCountry($ordersData),
                                            GeneralFields::getEuCountries(), true)) {
                                        $itemNature = $nature;
                                    }
                                }
                            }

                            // #2.2.1
                            $params['data']['order_items'][] = array(
                                'item_code'        => array(
                                    'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                                    'value' => apply_filters('wc_el_inv-CODE_FEE', self::CODE_FEE),
                                ),
                                'description'      => __("Rimborso {$item['name']}"),
                                'quantity'         => $this->numberFormat('1', 2),
                                'unit'             => 'N.',
                                'discount_type'    => '',
                                'discount_percent' => '',
                                'discount_amount'  => '',
                                'unit_price'       => $this->numberFormat($PrezzoUnitario),
                                'total_price'      => $this->numberFormat($PrezzoTotale),
                                'rate'             => $this->numberFormat($itemRate, 2),
                                'nature'           => $itemNature,
                            );
                        }
                    }
                }

                // Refund Shipping
                if (isset($item['method_id']) && isset($item['refund_type']) && 'shipping' === $item['refund_type']) {
                    $total    = isset($item['total']) ? $item['total'] : 0;
                    $totalTax = isset($item['total_tax']) ? $item['total_tax'] : 0;

                    // Recalculate totals
                    if (isset($obj->items_shipping[1]) && is_array($obj->items_shipping[1])) {
                        $refundShipping = $obj->items_shipping[1];
                        $total          = $refundShipping['refund_shipping']['total'];
                        $totalTax       = $refundShipping['refund_shipping']['total_tax'];
                        if (0 === abs($totalTax)) {
                            $totalTax = $item['total_tax'] - $refundShipping['refund_shipping']['total_tax'];
                        }
                    }

                    // Shipping tax
                    $taxRates         = array();
                    $shippingTitle    = '';
                    $orderForShipping = OrderQuery::instance()->getProviderOrder($obj->id, $provider);

                    foreach ($orderForShipping->get_items('shipping') as $itemID => $shipItem) {
                        $shippingData  = $shipItem->get_data();
                        $shippingTitle = $shippingData['name'];
                        // Get tax by country
                        $country = $this->customerCountry($ordersData);
                        $city    = strtoupper($this->customerCity($ordersData));

                        $taxes = $taxesProvider->get_rates_for_tax_class($shipItem->get_tax_class());
                        if (! empty($taxes)) {
                            $taxRates = array();

                            foreach ($taxes as $tax) {
                                $taxRates = $tax;

                                // Get tax rate from taxes by country
                                if ($tax->tax_rate_country === $country &&
                                    0 === (int)$tax->city_count
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }

                                // Get tax rate from taxes by country and city
                                if ($tax->tax_rate_country === $country &&
                                    0 < (int)$tax->city_count &&
                                    in_array($city, $tax->city, true)
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }
                            }
                        }
                    }

                    // Rate based local tax
                    if (! empty($taxRates) &&
                        is_object($taxRates) &&
                        0.00 !== floatval($totalTax)
                    ) {
                        $shippingRate = $this->numberFormat($taxRates->tax_rate, 0);
                    } elseif (0.00 === floatval($totalTax) || 0.00 === abs($totalTax)) {
                        // Zero rate if total tax is zero
                        $shippingRate = 0;
                    } else {
                        $shippingRate = $this->shippingRate($provider);
                    }

                    /**
                     * Shipping description
                     */
                    $shippingDescForInvoice = $shippingTitle ?: 'Spedizione';
                    $shippingDescForInvoice = apply_filters('wc_el_inv-shipping_description_for_invoice',
                        'Spedizione' . ' ' . $shippingDescForInvoice);

                    $PrezzoUnitario = multiCurrencyConversion($total, $obj->currency, 'EUR');
                    $PrezzoTotale   = multiCurrencyConversion($total, $obj->currency, 'EUR');

                    $itemNature = '';

                    /**
                     * 1. Company UE and valid VIES
                     * 2. Company and Private extra UE
                     * 3. All other cases (including EU companies with invalid VIES)
                     */
                    // Regime forfettario / minimi
                    if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                        'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                    ) {
                        $itemRate = $this->numberFormat(0, 2);
                        if ($nature) {
                            $itemNature = $nature;
                        } else {
                            $itemNature = 'N2.2';
                        }
                    } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                        $itemRate = $this->numberFormat($shippingRate, 2);
                        if (floatval($shippingRate) === 0.00) {
                            $itemNature = 'N5';
                        } else {
                            if ($nature) {
                                $itemNature = $nature;
                            }
                        }
                    } else {
                        // Reverse charge
                        if ($nature && true === $vies &&
                            in_array($this->customerCountry($ordersData), GeneralFields::getEuCountries(),
                                true) &&
                            'IT' !== $this->customerCountry($ordersData)
                        ) {
                            $itemRate   = $this->numberFormat(0, 2);
                            $itemNature = $nature;
                        } elseif ($nature && ! in_array($this->customerCountry($ordersData),
                                GeneralFields::getEuCountries(),
                                true)) {
                            $itemRate   = $this->numberFormat(0, 2);
                            $itemNature = $nature;
                        } else {
                            $itemRate = $this->numberFormat($shippingRate, 2);
                            if (0.00 === floatval($shippingRate)) {
                                $itemNature = apply_filters('wc_el_inv-shipping_notax_nature', 'N2.2', $obj);
                            } elseif ($nature && $refNorm && in_array($this->customerCountry($ordersData),
                                    GeneralFields::getEuCountries(), true)) {
                                $itemNature = $nature;
                            }
                        }
                    }

                    // #2.2.1
                    $params['data']['order_items'][] = array(
                        'item_code'        => array(
                            'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                            'value' => apply_filters('wc_el_inv-CODE_SHIPPING', self::CODE_SHIPPING),
                        ),
                        'description'      => \WcElectronInvoice\Functions\stripTags('Rimborso ' . $shippingDescForInvoice,
                            true),
                        'quantity'         => $this->numberFormat('1', 2),
                        'unit'             => 'N.',
                        'discount_type'    => '',
                        'discount_percent' => '',
                        'discount_amount'  => '',
                        'unit_price'       => $this->numberFormat($PrezzoUnitario),
                        'total_price'      => $this->numberFormat($PrezzoTotale),
                        'rate'             => $this->numberFormat($itemRate, 2),
                        'nature'           => $itemNature,
                    );
                }
            }
        }
        // No items refunded
        if ('shop_order_refund' === $obj->order_type &&
            empty($obj->current_refund_items) &&
            floatval(abs($obj->amount)) === floatval(abs($obj->refunded['total_refunded']))
        ) {

            $PrezzoUnitario = multiCurrencyConversion($obj->amount, $obj->currency, 'EUR');
            $PrezzoTotale   = multiCurrencyConversion(abs($obj->total), $obj->currency, 'EUR');

            // #2.2.1
            $params['data']['order_items'][] = array(
                'item_code'        => array(
                    'type'  => apply_filters('wc_el_inv-CODE_TYPE', self::CODE_TYPE),
                    'value' => apply_filters('wc_el_inv-CODE_SHIPPING', self::CODE_SHIPPING),
                ),
                'description'      => sprintf('%s %s', esc_html__('Refund: ', WC_EL_INV_TEXTDOMAIN), "{$obj->reason}"),
                'quantity'         => $this->numberFormat('1', 2),
                'unit'             => 'N.',
                'discount_type'    => '',
                'discount_percent' => '',
                'discount_amount'  => '',
                'unit_price'       => $this->numberFormat($PrezzoUnitario),
                'total_price'      => $this->numberFormat($PrezzoTotale),
                'rate'             => '',
                'nature'           => '',
            );
        }

        /**
         * summary_data
         */
        // ********************************************************************************************** //
        // Summary Shop Order
        // ********************************************************************************************** //
        $summaryData = null;
        $summaryRate = array();

        if (! empty($obj->items) && 'shop_order' === $obj->order_type) {
            $addShipping = false;
            foreach ($obj->items as $item) {
                $productID = isset($item['product_id']) ? $item['product_id'] : null;
                $id        = isset($item['variation_id']) && '0' !== $item['variation_id'] ? $item['variation_id'] : $productID;
                $product   = ProductsQuery::instance()->getProduct($id, $obj->provider);

                // Remove product to zero total
                if (true === apply_filters('wc_el_inv-shop_items_remove_product_zero_total', false) &&
                    0.00 === floatval($item['total']) && 0.00 === floatval($item['subtotal'])
                ) {
                    continue;
                }

                // Discount total
                $discountTotal = $this->numberFormat((($item['subtotal'] - $item['total'])));
                // Total price
                $unitForTotal = $this->numberFormat($this->calcUnitPrice($item, $ordersData, $vies));
                $totalPrice   = $this->numberFormat(($unitForTotal * abs($item['quantity'])));

                $itemTotalTax = $item['total_tax'];
                if ($vies && 'woocommerce' !== $obj->provider) {
                    $itemTotalTax = 0;
                }

                // Is gift?
                // TODO: Use the provider to get the gift status
                $gift = getPostMeta('_active_gift_product', null, $item['product_id'], true, 'product');
                // Summary for product
                $summaryRate[$this->taxRate($item)][] = array(
                    'type'      => 'product',
                    'total'     => $this->numberFormat(($totalPrice - $discountTotal)),
                    'total_tax' => abs($itemTotalTax),
                    'gift'      => $gift,
                );

                $totalShipping    = $obj->shipping_total;
                $totalShippingTax = $obj->shipping_tax;

                if (false === $addShipping &&
                    'disabled' !== GeneralFields::getGeneralShippingLocation() &&
                    $product instanceof \WC_Product &&
                    ! $product->is_virtual()
                ) {
                    $addShipping = true;

                    if (isset($obj->items_shipping[1]) && is_array($obj->items_shipping[1])) {
                        $dataShippingPartialRefund = $obj->items_shipping[1]['refund_shipping'];
                        $totalShipping             = $obj->shipping_total - $dataShippingPartialRefund['total'];
                        $totalShippingTax          = $obj->shipping_tax - $dataShippingPartialRefund['total_tax'];
                    }

                    // Shipping tax
                    $provider         = ! empty($obj->provider) ? $obj->provider : 'woocommerce';
                    $orderForShipping = OrderQuery::instance()->getProviderOrder($obj->id, $provider);

                    foreach ($orderForShipping->get_items('shipping') as $itemID => $shipItem) {
                        $shippingData  = $shipItem->get_data();
                        $shippingTitle = $shippingData['name'];
                        // Get tax by country
                        $country = $this->customerCountry($ordersData);
                        $city    = strtoupper($this->customerCity($ordersData));
                        $taxes   = $taxesProvider->get_rates_for_tax_class($shipItem->get_tax_class());
                        if (! empty($taxes)) {
                            $taxRates = array();

                            foreach ($taxes as $tax) {
                                $taxRates = $tax;

                                // Get tax rate from taxes by country
                                if ($tax->tax_rate_country === $country &&
                                    0 === (int)$tax->city_count
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }

                                // Get tax rate from taxes by country and city
                                if ($tax->tax_rate_country === $country &&
                                    0 < (int)$tax->city_count &&
                                    in_array($city, $tax->city, true)
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }
                            }
                        }
                    }

                    // Rate based local tax
                    if (! empty($taxRates) &&
                        is_object($taxRates) &&
                        0.00 !== floatval($totalShippingTax)
                    ) {
                        $shippingRate = $this->numberFormat($taxRates->tax_rate, 0);
                    } elseif (0.00 === floatval($totalShippingTax)) {
                        // Zero rate if total tax is zero
                        $shippingRate = 0;
                    } else {
                        $shippingRate = $this->shippingRate($provider);
                    }

                    // Fix no woocommerce provider price no tax
                    if ($vies && 'woocommerce' !== $obj->provider) {
                        $totalShippingTax = 0;
                    }

                    // Add if have shipping cost
                    if ((0.00 !== floatval($totalShipping))) {
                        $summaryRate[$shippingRate][] = array(
                            'type'      => 'shipping',
                            'total'     => $this->numberFormat($totalShipping),
                            'total_tax' => '0' !== $totalShippingTax ? abs($totalShippingTax) : 0,
                        );
                    }
                }
            }
            // Summary Refund Order
        } elseif (! empty($obj->current_refund_items) && 'shop_order_refund' === $obj->order_type) {
            foreach ($obj->current_refund_items as $item) {
                if (! isset($item['quantity']) && isset($item['refund_type']) &&
                    ('shipping' === $item['refund_type'] || 'fee' === $item['refund_type'])
                ) {
                    $quantity = 1;
                } else {
                    // Default 1 for shipping refund
                    $quantity = isset($item['quantity']) ? $item['quantity'] : 1;
                }
                $total    = isset($item['total']) ? abs($this->calcUnitPrice($item, $ordersData,
                        $vies) * abs($quantity)) : 0;
                $totalTax = isset($item['total_tax']) ? $item['total_tax'] : 0;

                // Fix no woocommerce provider price no tax
                if ($vies && 'woocommerce' !== $obj->provider) {
                    $totalTax = 0;
                }

                // Set product summary
                if (isset($item['product_id'])) {
                    // Is gift?
                    $gift = getPostMeta('_active_gift_product', null, $item['product_id'], true, 'product');
                    // Summary for product
                    $summaryRate[$this->taxRate($item)][] = array(
                        'type'      => 'product',
                        'total'     => $this->numberFormat($total),
                        'total_tax' => abs($totalTax),
                        'gift'      => $gift,
                    );
                }

                // Shipping
                // Recalculate totals
                if (isset($obj->items_shipping[1]) && is_array($obj->items_shipping[1])) {
                    $refundShipping = $obj->items_shipping[1];
                    $total          = $refundShipping['refund_shipping']['total'];
                    $totalTax       = $refundShipping['refund_shipping']['total_tax'];
                    if (0 === abs($totalTax)) {
                        $totalTax = $item['total_tax'] - $refundShipping['refund_shipping']['total_tax'];
                    }
                }

                if (isset($item['method_id']) && isset($item['refund_type']) && 'shipping' === $item['refund_type']) {
                    // Shipping tax
                    $total    = isset($item['total']) ? $item['total'] : 0;
                    $totalTax = isset($item['total_tax']) ? $item['total_tax'] : 0;

                    $provider         = ! empty($obj->provider) ? $obj->provider : 'woocommerce';
                    $orderForShipping = OrderQuery::instance()->getProviderOrder($obj->id, $provider);

                    foreach ($orderForShipping->get_items('shipping') as $itemID => $shipItem) {
                        $shippingData  = $shipItem->get_data();
                        $shippingTitle = $shippingData['name'];
                        // Get tax by country
                        $country = $this->customerCountry($ordersData);
                        $city    = strtoupper($this->customerCity($ordersData));
                        $taxes   = \WC_Tax::get_rates_for_tax_class($shipItem->get_tax_class());
                        if (! empty($taxes)) {
                            $taxRates = array();
                            foreach ($taxes as $tax) {
                                $taxRates = $tax;

                                // Get tax rate from taxes by country
                                if ($tax->tax_rate_country === $country &&
                                    0 === (int)$tax->city_count
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }

                                // Get tax rate from taxes by country and city
                                if ($tax->tax_rate_country === $country &&
                                    0 < (int)$tax->city_count &&
                                    in_array($city, $tax->city, true)
                                ) {
                                    $taxRates = $tax;
                                    break;
                                }
                            }
                        }
                    }
                    // Rate based local tax
                    if (! empty($taxRates) &&
                        is_object($taxRates) &&
                        0.00 !== floatval($totalTax)
                    ) {
                        $shippingRate = $this->numberFormat($taxRates->tax_rate, 0);
                    } elseif (0.00 === floatval($totalTax)) {
                        // Zero rate if total tax is zero
                        $shippingRate = 0;
                    } else {
                        $shippingRate = $this->shippingRate($provider);
                    }

                    // Fix no woocommerce provider price no tax
                    if ($vies && 'woocommerce' !== $obj->provider) {
                        $totalTax = 0;
                    }

                    $summaryRate[$shippingRate][] = array(
                        'type'      => 'shipping',
                        'total'     => $this->numberFormat($total),
                        'total_tax' => abs($totalTax),
                    );
                }

                if (isset($item['refund_type']) && 'fee' === $item['refund_type']) {
                    $total    = $item['total'] ?? 0;
                    $totalTax = $item['total_tax'] ?? 0;
                    $rate     = $item['tax_rate'];

                    if (0.00 === floatval($totalTax) || 0.00 === abs($totalTax)) {
                        // Zero rate if total tax is zero
                        $rate = 0;
                    }

                    // Fix no woocommerce provider price no tax
                    if ($vies && 'woocommerce' !== $obj->provider) {
                        $totalTax = 0;
                    }

                    $summaryRate[$rate][] = array(
                        'type'      => 'fee',
                        'total'     => $this->numberFormat($total),
                        'total_tax' => abs($totalTax),
                    );
                }
            }
        }
        // Add summaryRate fee
        if (! empty($obj->items_fee)) {
            $itemsFees    = $obj->items_fee;
            $itemFeeTotal = $itemFeeTotalTax = $refundFee = $rate = null;
            foreach ($itemsFees as $key => $itemFees) {
                // Get tax by country
                $country  = $this->customerCountry($ordersData);
                $city     = strtoupper($this->customerCity($ordersData));
                $taxClass = $itemFees['tax_class'] ?? null;

                if ($taxClass) {
                    $taxRates = array();
                    $taxRates = OrderQuery::instance()->getProviderOrder($obj->id,
                        $obj->provider)->get_tax_provider()->get_rates_for_tax_class($taxClass);
                    foreach ($taxRates as $tax) {
                        $taxRates = $tax;

                        // Get tax rate from taxes by country
                        if ($tax->tax_rate_country === $country &&
                            0 === (int)$tax->city_count
                        ) {
                            $taxRates = $tax;
                            break;
                        }

                        // Get tax rate from taxes by country and city
                        if ($tax->tax_rate_country === $country &&
                            0 < (int)$tax->city_count &&
                            in_array($city, $tax->city, true)
                        ) {
                            $taxRates = $tax;
                            break;
                        }
                    }
                }

                if (empty($taxRates)) {
                    $taxRates = OrderQuery::instance()->getProviderOrder($obj->id,
                        $obj->provider)->get_tax_provider()->get_base_tax_rates();
                    if (! empty($taxRates)) {
                        $taxRate = reset($taxRates);
                        $rate    = is_array($taxRate) ? $taxRate['rate'] : $taxRate->tax_rate;
                    }
                } elseif (is_object($taxRates)) {
                    $rate = $this->numberFormat($taxRates->tax_rate, 0);
                } else {
                    if (! empty($taxRates)) {
                        $taxRate = reset($taxRates);
                        $rate    = is_array($taxRate) ? $taxRate['rate'] : $taxRate->tax_rate;
                    } else {
                        $rate = 0;
                    }
                }

                if (! isset($itemFees['refund_fee'])) {
                    $itemFeeTotal    = isset($itemsFees[$key]['total']) ? $itemsFees[$key]['total'] : null;
                    $itemFeeTotalTax = isset($itemsFees[$key]['total_tax']) ? $itemsFees[$key]['total_tax'] : null;
                }

                $refundFee = isset($itemFees['refund_fee']) ? $itemFees['refund_fee'] : null;

                if (isset($itemFees['name']) && $itemFeeTotal) {
                    // Refund fee
                    if (! empty($refundFee)) {
                        $itemFeeTotal    = floatval($itemFeeTotal) - floatval($refundFee['total']);
                        $itemFeeTotalTax = floatval($itemFeeTotalTax) - floatval($refundFee['total_tax']);
                    }
                    if (0.00 !== floatval($itemFeeTotalTax)) {
                        $feeRate = $rate;
                    } else {
                        $feeRate = 0;
                    }

                    // Fix no woocommerce provider price no tax
                    if ($vies && 'woocommerce' !== $obj->provider) {
                        $itemFeeTotalTax = 0;
                    }

                    if ((0.00 !== floatval($itemFeeTotal))) {
                        if ('shop_order' === $obj->order_type) {
                            $summaryRate[$feeRate][] = array(
                                'type'      => 'fee',
                                'total'     => $this->numberFormat($itemFeeTotal, null, false),
                                'total_tax' => $this->numberFormat($itemFeeTotalTax, 2, false),
                            );
                        }
                    }
                }
            }
        }
        // #2.2.2
        if (! empty($summaryRate)) {
            $summaryTotalTax     = 0;
            $summaryTotalCalcTax = 0;
            $summaryTotal        = 0;
            $roundedTotal        = 0;

            /**
             * Dati riepilogo per Natura e Aliquota
             */
            $summaryRateByNature = array();
            foreach ($summaryRate as $rate => $data) {
                foreach ($data as $dataItem) {
                    // item calc Tax
                    $dataItem['calc_item_tax'] = (is_numeric($dataItem['total']) && is_numeric($rate))
                        ? $dataItem['total'] * floatval($rate) / 100
                        : 0;
                    // Tax rate
                    $dataItem['rate'] = $rate;
                    if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                        'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                    ) {
                        // Regime forfettario / minimi
                        if ($nature) {
                            $natureCode = $nature;
                        } else {
                            $natureCode = 'N2.2';
                        }
                    } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                        // Agenzie viaggi e turismo (art.74-ter, DPR 633/72)
                        if (floatval($rate) === 0.00) {
                            $natureCode = 'N5';
                        } else {
                            if ($nature) {
                                $natureCode = $nature;
                            } else {
                                // total_tax not zero
                                $natureCode = 'null';
                            }
                        }
                    } else {
                        if ('shipping' === $dataItem['type'] && 0.00 === floatval($dataItem['total_tax'])) {
                            if ($nature) {
                                $natureCode = $nature;
                            } else {
                                $natureCode = apply_filters('wc_el_inv-shipping_notax_nature', 'N2.2', $obj);
                            }
                        } elseif ('fee' === $dataItem['type'] && 0.00 === floatval($dataItem['total_tax'])) {
                            if ($nature) {
                                $natureCode = $nature;
                            } else {
                                $natureCode = 'N2.2';
                            }
                            $natureCode = apply_filters('wc_el_inv-fee_notax_nature', $natureCode, $obj);
                        } else {
                            if ('product' === $dataItem['type'] &&
                                'no' === $dataItem['gift'] &&
                                0.00 === floatval($dataItem['total_tax']) &&
                                getN4RefNormative()
                            ) {
                                if ($nature) {
                                    $natureCode = $nature;
                                } else {
                                    $natureCode = 'N4';
                                }
                            } else {
                                if (0.00 === floatval($dataItem['total_tax'])) {
                                    if ($nature) {
                                        $natureCode = $nature;
                                    } else {
                                        $natureCode = 'N2.2';
                                    }
                                    $natureCode = apply_filters('wc_el_inv-ordinary_regime_notax_nature', $natureCode,
                                        $obj);
                                } else {
                                    if ($nature) {
                                        $natureCode = $nature;
                                    } else {
                                        // total_tax not zero
                                        $natureCode = 'null';
                                    }
                                }
                            }
                        }
                    }

                    /**
                     * Filter nature_rc after
                     */
                    $natureCode = apply_filters('wc_el_inv-nature_rc_after', $natureCode, $obj);

                    $summaryRateByNature[$rate][$natureCode][] = $dataItem;
                }
            }
            foreach ($summaryRateByNature as $rate => $dataByNature) {
                foreach ($dataByNature as $natureCode => $dataItem) {
                    $natureHaveGift   = false;
                    $refNormTextGift  = null;
                    $refNormTextNoIva = null;
                    $refNormTextIva   = null;
                    $refNormTextN4    = null;
                    $refNormTextN5    = null;
                    $refNormText      = $refNorm;

                    foreach ($dataItem as $sumItem) {
                        // totals (2 decimals and "woocommerce_price_num_decimals" value)
                        $total2Dec = floatval($this->numberFormat($sumItem['total'], 2, false));
                        $total6Dec = floatval($this->numberFormat($sumItem['total'], null, false));
                        // Sum total tax ("woocommerce_price_num_decimals" value and 6 decimals)
                        $summaryTotalTax     += floatval($this->numberFormat($sumItem['total_tax'], null, false));
                        $summaryTotalCalcTax += floatval($this->numberFormat($sumItem['calc_item_tax'], 6, false));
                        // Sum of totals (2 decimals and "woocommerce_price_num_decimals" value)
                        $roundedTotal += floatval($this->numberFormat($total2Dec, 2, false));
                        $summaryTotal += floatval($this->numberFormat($total6Dec, null, false));

                        // Check nature for gift
                        if (0.00 === floatval($sumItem['total_tax']) &&
                            0.00 === floatval($sumItem['total']) &&
                            0 === $rate &&
                            'yes' === $sumItem['gift'] &&
                            'N2.2' === $natureCode
                        ) {
                            $natureHaveGift = true;
                        }
                    }

                    $summaryDataNature = '';

                    /**
                     * 1. Company UE and valid VIES
                     * 2. Company and Private extra UE
                     * 3. All other cases (including EU companies with invalid VIES)
                     */
                    // Regime forfettario / minimi
                    if ('RF19' === GeneralFields::getGeneralInvoiceOptionTaxRegime() ||
                        'RF02' === GeneralFields::getGeneralInvoiceOptionTaxRegime()
                    ) {
                        $summaryDataRate = $this->numberFormat(0, 2);
                    } elseif ('RF11' === GeneralFields::getGeneralInvoiceOptionTaxRegime()) {
                        // Agenzie viaggi e turismo (art.74-ter, DPR 633/72)
                        $summaryDataRate = $this->numberFormat($rate, 2);
                    } else {
                        // Reverse charge
                        if ($nature && true === $vies &&
                            in_array($this->customerCountry($ordersData), GeneralFields::getEuCountries(),
                                true) &&
                            'IT' !== $this->customerCountry($ordersData)
                        ) {
                            $summaryDataRate = $this->numberFormat(0, 2);
                        } elseif ($nature && ! in_array($this->customerCountry($ordersData),
                                GeneralFields::getEuCountries(), true)) {
                            $summaryDataRate = $this->numberFormat(0, 2);
                        } else {
                            $summaryDataRate = $this->numberFormat($rate, 2);
                        }
                    }

                    if ('null' !== $natureCode) {
                        $summaryDataNature = $natureCode;
                    }

                    // Round
                    // Calculation of the rounding between the total to 2 decimal places and the total to 6 decimal places
                    $roundTotal        = $this->numberFormat($roundedTotal - $summaryTotal, 6, false);
                    $ImponibileImporto = multiCurrencyConversion($summaryTotal, $obj->currency, 'EUR');
                    $Imposta           = multiCurrencyConversion($summaryTotalCalcTax, $obj->currency, 'EUR');

                    // to correct any discrepancies between the line-by-line totals and the document total.
                    $ImportoTotale  = multiCurrencyConversion($this->total($obj), $obj->currency, 'EUR');
                    $checkTotals    = floatval($ImponibileImporto + $summaryTotalCalcTax);
                    $roundTotal     += ($checkTotals - $ImportoTotale);
                    $Arrotondamento = multiCurrencyConversion($roundTotal, $obj->currency, 'EUR');

                    // 2.2.2.8
                    if (('RF19' !== GeneralFields::getGeneralInvoiceOptionTaxRegime() &&
                         'RF02' !== GeneralFields::getGeneralInvoiceOptionTaxRegime())
                    ) {
                        if (0.00 === floatval($summaryTotalTax)) {
                            if (is_object($summaryData) &&
                                property_exists($summaryData, 'Natura') &&
                                $natureHaveGift &&
                                'N2.2' === end($summaryData->Natura)
                            ) {
                                // Ref for GIFT
                                $refNormTextGift = true;
                            } elseif (is_object($summaryData) &&
                                      property_exists($summaryData, 'Natura') &&
                                      'N4' === $summaryData->Natura->__toString() &&
                                      getN4RefNormative()
                            ) {
                                // Ref for N4
                                $refNormTextN4 = true;
                            } elseif (is_object($summaryData) &&
                                      property_exists($summaryData, 'Natura') &&
                                      'N5' === $summaryData->Natura->__toString()) {
                                $refNormTextN5 = true;
                            } else {
                                // Ref for no IVA
                                $refNormTextNoIva = true;
                            }

                            // No ref?
                            if (! $refNorm) {
                                $refNormText = apply_filters(
                                    'wc_el_inv-nature_ref_norm_default',
                                    esc_html__("IVA esente ai sensi dell'art. 2, comma 2 del D.P.R. 633/1972",
                                        WC_EL_INV_TEXTDOMAIN),
                                    $summaryData
                                );
                            }

                            // N5 ref
                            if ($refNormTextN5) {
                                $refNormText = apply_filters(
                                    'wc_el_inv-nature_n5_ref_norm',
                                    getN5RefNormative(),
                                    $summaryData
                                );
                            }

                            // N4 ref
                            if ($refNormTextN4) {
                                $refNormText = apply_filters(
                                    'wc_el_inv-nature_n4_ref_norm',
                                    getN4RefNormative(),
                                    $summaryData
                                );
                            }
                        }
                    }

                    if (is_object($summaryData) && $refNorm && 'IT' !== $this->customerCountry($ordersData)
                    ) {
                        $refNormTextIva = true;
                        $refNormText    = $refNorm;
                    }

                    /**
                     * Filter ref_normative
                     */
                    $refNormText = apply_filters('wc_el_inv-summary_ref_normative',
                        $refNormText,
                        $obj,
                        // variables that define the type of reference
                        $refNormTextNoIva,
                        $refNormTextGift,
                        $refNormTextIva
                    );

                    $params['data']['summary_data'][] = array(
                        'rate'           => $this->numberFormat($summaryDataRate, 2),
                        'nature'         => $summaryDataNature,
                        'ref_normative'  => $refNormText && '' !== $refNormText ? $refNormText : '',
                        'rounding'       => $this->numberFormat($Arrotondamento, null, false),
                        'taxable_amount' => $this->numberFormat($ImponibileImporto, 2, false),
                        'tax'            => $this->numberFormat($Imposta, 2, false),
                        /**
                         * Filter vat_kind
                         *
                         * empty default - Allowed value: [I, D, S]
                         * I = immediata,
                         * D = differita,
                         * S = split payment
                         */
                        'vat_kind'       => apply_filters('wc_el_inv-vat_kind', null),
                    );

                    // Reset total
                    $summaryTotalTax = $summaryTotal = 0;
                }
            }
        }

        /**
         * payment_data
         */
        $params['data']['payment_data']['terms_payment'] = 'TP02';
        $payMethod                                       = $this->paymentMethod($obj);
        if ('MP05' === $payMethod) {
            if ($accountName) {
                $params['data']['payment_data']['beneficiary'] = $accountName;
            }
        }
        $params['data']['payment_data']['payment_details'] = $payMethod;

        // Total Payments
        if ('shop_order_refund' === $obj->order_type &&
            ! empty($obj->refunded) &&
            '0' !== $obj->refunded['total_refunded']
        ) {
            // Current total refunded
            $totalRefundedAmount                              = $obj->amount;
            $ImportoPagamento                                 = multiCurrencyConversion($totalRefundedAmount,
                $obj->currency, 'EUR');
            $params['data']['payment_data']['payment_amount'] = $this->numberFormat($ImportoPagamento, 2);
        } else {
            $ImportoPagamento                                 = multiCurrencyConversion($this->total($obj,
                $summaryRate), $obj->currency, 'EUR');
            $params['data']['payment_data']['payment_amount'] = $this->numberFormat($ImportoPagamento, 2);
        }

        if ('MP05' === $payMethod) {
            if ($bankName) {
                $params['data']['payment_data']['financial_institution'] = $bankName;
            }
            if ($iban) {
                $params['data']['payment_data']['iban'] = $iban;
            }
        }

        /**
         * API POST request
         */
        $getXmlState         = \WcElectronInvoice\Functions\filterInput($_GET, 'xml_state', FILTER_UNSAFE_RAW);
        $invoiceCountryState = GeneralFields::getGeneralInvoiceOptionCountryState();

        if ($getXmlState) {
            $invoiceCountryState = $getXmlState;
        }

        if ('xml' === $returnFile) {
            $apiRoute = null;
            switch ($invoiceCountryState) {
                default:
                case 'IT':
                    if (defined('XML_API_ROUTE') && XML_API_ROUTE) {
                        $apiRoute = XML_API_ROUTE;
                    }
                    break;
                case 'ES':
                    if (defined('XML_FACTURAE_API_ROUTE') && XML_FACTURAE_API_ROUTE) {
                        $apiRoute = XML_FACTURAE_API_ROUTE;
                    }
                    break;
            }

            $result = false;
            if ($apiRoute) {
                $result = popApi($apiRoute, ['method' => 'POST'], $params, $returnFile);
            }

            // Is valid XML ?
            $isXml = isXml($result);

            if (isset($params['data']['save_bulk']) && true === $params['data']['save_bulk']) {
                // Not valid ?
                if (! $isXml->valid && 'shop_order' === $obj->order_type) {
                    $isXml->error_message = esc_html__('Request error: xml not valid', WC_EL_INV_TEXTDOMAIN);
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo print_r($isXml, true);
                    die;
                }

                // Save files in temp dir
                // return the file path
                return $this->saveXmlFiles($params['data']['filename'], $isXml, $result);
            } else {
                // Not valid ?
                if (! $isXml->valid && 'shop_order' === $obj->order_type) {
                    $isXml->error_message = esc_html__('Request error: xml not valid', WC_EL_INV_TEXTDOMAIN);
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    echo print_r($isXml, true);
                    die;
                }
                // Single xml
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo trim($result);
                die;
            }
        } elseif ('pdf' === $returnFile) {
            // Customer country
            $country = $this->customerCountry($ordersData) !== null
                ? strtoupper($this->customerCountry($ordersData))
                : null;

            $countryToLocale = Plugin::$countryToLocale;
            $popLocale = $countryToLocale[$country] ?? 'en_GB';
            if ($popLocale) {
                add_filter('plugin_locale', function ($locale, $domain) use ($popLocale) {
                    if ('el-inv' === $domain) {
                        return $popLocale;
                    }

                    return $locale;
                }, PHP_INT_MAX, 2);
                Plugin::load_plugin_textdomain();
            }

            $options = \WcElectronInvoice\Admin\Settings\OptionPage::init();
            $text    = 'shop_order_refund' === $obj->order_type ?
                esc_html__('Credit note', WC_EL_INV_TEXTDOMAIN) :
                esc_html__('Proforma invoice', WC_EL_INV_TEXTDOMAIN);

            $logoUrl     = $options->getOptions('invoice_pdf_logo_url');
            $invoiceHtml = $options->getOptions('invoice_html');

            $docType = '';
            switch ($obj->order_type) {
                case 'shop_order':
                    $docType = esc_html__('Invoice', WC_EL_INV_TEXTDOMAIN);
                    if ('receipt' === $obj->choice_type) {
                        $docType = esc_html__('Receipt', WC_EL_INV_TEXTDOMAIN);
                    }
                    break;
                case 'shop_order_refund':
                    $docType = esc_html__('Credit note', WC_EL_INV_TEXTDOMAIN);
                    break;
                default:
                    break;
            }

            $docType = apply_filters('wc_el_inv-pdf_docType_title', $docType, $obj);

            $reaStatus = GeneralFields::getGeneralInvoiceOptionLiquidationStatus();
            if ('LS' === $reaStatus) {
                $reaStatus = $reaStatus . ' - ' . esc_html__('in liquidation', WC_EL_INV_TEXTDOMAIN);
            } elseif ('LN' === $reaStatus) {
                $reaStatus = $reaStatus . ' - ' . esc_html__('not in liquidation', WC_EL_INV_TEXTDOMAIN);
            }

            ob_start();
            do_action('wc_el_inv-invoice_pdf_head_general_extra_data');
            $extraData = ob_get_clean();

            $params['data']['pdf']['invoice_html']     = $invoiceHtml;
            $params['data']['pdf']['file_type']        = $obj->choice_type; // Invoice or Receipt
            $params['data']['pdf']['doc_type']         = $docType;
            $params['data']['pdf']['watermark']        = true;
            $params['data']['pdf']['watermark_text']   = $text;
            $params['data']['pdf']['logo_url']         = $logoUrl ?: false;
            $params['data']['pdf']['company']          = apply_filters('wc_el_inv-invoice_pdf_logo_text',
                GeneralFields::getGeneralInvoiceOptionCompanyName());
            $params['data']['pdf']['head']             = array(
                'store_info_name'           => array(
                    'label' => esc_html__('Name:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionName(),
                ),
                'store_info_lastname'       => array(
                    'label' => esc_html__('Surname:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionSurname(),
                ),
                'store_info_company_name'   => array(
                    'label' => esc_html__('Company:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionCompanyName(),
                ),
                'store_info_vat'            => array(
                    'label' => esc_html__('VAT:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionCountryState() . GeneralFields::getGeneralInvoiceOptionVatNumber(),
                ),
                'store_info_extra_data'     => array(
                    'label' => false,
                    'value' => $extraData,
                ),
                'store_info_tax_regime'     => array(
                    'label' => esc_html__('Code Tax Regime:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionTaxRegime(),
                ),
                'store_info_rea_office'     => array(
                    'label' => esc_html__('Province business register office:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionProvinceOfficeBusinessRegister(),
                ),
                'store_info_rea_number'     => array(
                    'label' => esc_html__('REA number:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionReaNumber(),
                ),
                'store_info_rea_liq_status' => array(
                    'label' => esc_html__('Liquidation status:', WC_EL_INV_TEXTDOMAIN),
                    'value' => $reaStatus,
                ),
                'store_info_address'        => array(
                    'label' => esc_html__('Address:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionAddress() . ' ' .
                               GeneralFields::getGeneralInvoiceOptionCity() . ' ' .
                               GeneralFields::getGeneralInvoiceOptionPostCode() . ' ' .
                               GeneralFields::getGeneralInvoiceOptionCountryState() . ' ' .
                               GeneralFields::getGeneralInvoiceOptionCountryProvince(),
                ),
                'store_info_rea_phone'      => array(
                    'label' => esc_html__('Phone:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionPhoneNumber(),
                ),
                'store_info_rea_email'      => array(
                    'label' => esc_html__('Email:', WC_EL_INV_TEXTDOMAIN),
                    'value' => GeneralFields::getGeneralInvoiceOptionEmailAddress(),
                ),
            );
            $params['data']['pdf']['billing']          = $obj->billing;
            $params['data']['pdf']['shipping']         = $obj->shipping ?: array();
            $params['data']['pdf']['nature_rc']        = $nature;
            $params['data']['pdf']['ref_norm_rc']      = $nature;
            $params['data']['pdf']['total_tax']        = $obj->total_tax;
            $params['data']['pdf']['ref_n5_normative'] = getN5RefNormative();
            $params['data']['pdf']['footer_text']      = $options->getOptions('invoice_pdf_footer', true);

            if (defined('PDF_API_ROUTE') && PDF_API_ROUTE) {
                $result = popApi(PDF_API_ROUTE, ['method' => 'POST'], $params, $returnFile);
                // Single PDF
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo trim($result);
            }
            die;
        }
    }
}
