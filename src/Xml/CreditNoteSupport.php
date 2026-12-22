<?php
/**
 * CreditNoteSupport.php
 *
 * @since      7.3.3
 * @package    WcElectronInvoice\Xml
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 */

namespace WcElectronInvoice\Xml;

use WcElectronInvoice\Integrations;
use WcElectronInvoice\WooCommerce\Fields\TaxFields;
use function WcElectronInvoice\Functions\isCreditNoteRefundSent;
use function WcElectronInvoice\Functions\sanMarinoSupport;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Whether the credit note of a WooCommerce refund without items, shipping or fees can be a valid document (#483).
 *
 * Such a refund has either no line at all or a single line without a VAT rate. It is not built when:
 * - there is no line: every channel asks for at least one;
 * - the order carried VAT: the line without a rate would take it away, and no rule says which rate it has;
 * - SdI, customer in Italy, no exemption code: a zero rate without "Natura" is refused (checks 00400 and 00429).
 * Every other case keeps its document. A credit note already sent is never touched.
 */
class CreditNoteSupport
{
    const NO_LINES = 'no_lines';
    const ORDER_WITH_VAT = 'order_with_vat';
    const SDI_WITHOUT_NATURE = 'sdi_without_nature';

    /**
     * The rule on the facts of the document.
     *
     * @param float  $amount          Amount of this refund.
     * @param float  $totalRefunded   Total refunded of the order.
     * @param float  $orderTax        VAT of the order.
     * @param bool   $sdiShop         The document goes to SdI from a shop that is not in San Marino.
     * @param string $customerCountry Billing country of the customer.
     * @param string $nature          Exemption code of the document.
     *
     * @return string One of the constants, or '' when the document can be built.
     */
    public static function reasonFor(
        float $amount,
        float $totalRefunded,
        float $orderTax,
        bool $sdiShop,
        string $customerCountry,
        string $nature
    ): string {
        // The same comparison CreateXml makes to add the single line of a refund without items.
        if (abs($amount) !== abs($totalRefunded)) {
            return self::NO_LINES;
        }

        if (abs($orderTax) > 0.0) {
            return self::ORDER_WITH_VAT;
        }

        if ($sdiShop && 'IT' === strtoupper($customerCountry) && '' === trim($nature)) {
            return self::SDI_WITHOUT_NATURE;
        }

        return '';
    }

    /**
     * The rule on the data of a document, as BuildXml gives them to CreateXml.
     *
     * Only a WooCommerce refund without items, shipping or fees is checked.
     *
     * @param object $document Data of the document.
     *
     * @return string One of the constants, or '' when the document can be built.
     */
    public static function blockedReason($document): string
    {
        $provider = ! empty($document->provider) ? (string)$document->provider : 'woocommerce';

        if ('woocommerce' !== $provider
            || 'shop_order_refund' !== ($document->order_type ?? '')
            || ! empty($document->current_refund_items)
            || ! function_exists('wc_get_order')
        ) {
            return '';
        }

        $refund = wc_get_order((int)($document->id ?? 0));
        if (! $refund || isCreditNoteRefundSent($refund)) {
            return '';
        }

        $parent = wc_get_order((int)($document->parent_id ?? 0));
        // The filters of createFromCloud(), so the code is the one the document would carry.
        $nature = apply_filters('wc_el_inv-nature_rc', TaxFields::getNature($document), $document);
        $nature = apply_filters('wc_el_inv-nature', $nature);

        return self::reasonFor(
            (float)($document->amount ?? 0),
            (float)($document->refunded['total_refunded'] ?? 0),
            $parent ? (float)$parent->get_total_tax() : 0.0,
            Integrations::isSdiCountryContext() && 'SM' !== sanMarinoSupport()->shopCountry,
            (string)($document->billing['country'] ?? ''),
            (string)$nature
        );
    }

    /**
     * The message for an integration that got no XML for a document: '' when this rule is not the cause.
     *
     * @param object $order Provider document the integration was building.
     *
     * @return string
     */
    public static function messageForOrder($order): string
    {
        if (! $order instanceof \WcElectronInvoice\Providers\OrderRefund
            && ! is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
        ) {
            return '';
        }

        $builder = new BuildXml();
        $builder->singleOrderXmlData($order, '\WcElectronInvoice\Providers\OrderRefund');
        $data = $builder->getXmlData();

        return ! empty($data[0]) && '' !== self::blockedReason((object)$data[0])
            ? CreditNoteNotSupportedException::userMessage()
            : '';
    }

    /**
     * Stop a document that cannot be valid.
     *
     * @param object $document Data of the document.
     *
     * @return void
     * @throws CreditNoteNotSupportedException
     */
    public static function assertSupported($document): void
    {
        if ('' !== self::blockedReason($document)) {
            throw new CreditNoteNotSupportedException(sprintf('POP: the credit note of refund %d is not built: the refund has no items, shipping or fees.', (int)($document->id ?? 0)));
        }
    }
}
