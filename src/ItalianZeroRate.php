<?php
/**
 * ItalianZeroRate.php
 *
 * @since      Unreleased
 * @package    WcElectronInvoice
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 */

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\WooCommerce\Fields\GeneralFields;
use WcElectronInvoice\Xml\DocumentBlockedException;

/**
 * Nature and normative reference of the lines without VAT of Italian customers, on a shop in Italy that invoices
 * through SdI (#532). This is the only place that decides: what goes into the payload of a document, when the send is
 * stopped, what is saved on the order for its credit note and when a saved file cannot be used in its place.
 *
 * Sources (official): SdI technical specifications 1.9.1 and the AdE "Guida alla compilazione" (nature required on a
 * zero rate, with its normative reference of at most 100 characters; N4 is exempt), art. 10 DPR 633/72 and, for the
 * documents dated from 1/1/2027, art. 37 D.Lgs. 10/2026 (letters read on Normattiva: m mandate and brokerage, v
 * education, dd funeral services).
 *
 * Not decided here: the flat-rate schemes (RF19, RF02) and the travel agencies (RF11, the API writes N5) keep what
 * they had.
 */
class ItalianZeroRate
{
    const OPTION_NATURE    = 'it_zero_nature';
    const OPTION_REF       = 'it_zero_ref';
    const OPTION_REF_OTHER = 'it_zero_ref_other';

    /** Option of the menu the section replaces: the Fatture in Cloud add-on reads it as the id of its VAT type. */
    const LEGACY_OPTION = 'invoice_ref_normative_N4_nature';

    const META_NATURE  = 'wc_el_inv_it_zero_nature';
    const META_REF     = 'wc_el_inv_it_zero_ref';
    const META_REF_KEY = 'wc_el_inv_it_zero_ref_key';

    const NATURES   = ['N4', 'N2.2'];
    const REF_OTHER = 'other';
    const MAX_REF   = 100;

    const ERROR_TRANSIENT = 'wc_el_inv_it_zero_rate_error';

    const CODE_NOT_CHOSEN = 'it_zero_rate_nature_not_chosen';
    const CODE_UNSETTLED  = 'it_zero_rate_mixed_accessory';

    /**
     * Preset references, by option value. Italian legal texts: never translated.
     *
     * @return array<int|string,string>
     */
    public static function references(): array
    {
        return [
            '19' => "Operazione esente IVA ai sensi dell'art. 10 del D.P.R. 633/1972",
            '25' => "Operazione esente IVA ai sensi dell'art. 10, n. 20 del D.P.R. 633/1972",
            '27' => "Operazione esente IVA ai sensi dell'art. 10, n. 27 del D.P.R. 633/1972",
            '37' => "Operazione esente IVA ai sensi dell'art. 10, n. 9 del D.P.R. 633/1972",
        ];
    }

    /**
     * Whether the shop is one the rule is about: in Italy and not under a regime that decides the nature by itself.
     */
    public static function shopIsSubject(): bool
    {
        if ('IT' !== GeneralFields::getGeneralInvoiceOptionCountryState()) {
            return false;
        }

        return ! in_array(GeneralFields::getGeneralInvoiceOptionTaxRegime(), ['RF19', 'RF02', 'RF11'], true);
    }

    /**
     * Whether the documents of the shop are SdI documents the plugin builds: no channel, or SdI via POP, Aruba,
     * SdI-PEC. Fatture in Cloud and Zoho have their own documents and keep their payload.
     */
    public static function channelIsSubject(): bool
    {
        return in_array(Integrations::resolveActiveInvoiceChannel(), [
            Integrations::CHANNEL_NONE,
            Integrations::CHANNEL_SDIPOP,
            Integrations::CHANNEL_ARUBA,
            Integrations::CHANNEL_SDIPEC,
        ], true);
    }

    /**
     * The choice the merchant confirmed in the settings, or null. `ref` is the text in force until 31/12/2026 (or the
     * text of the merchant), `key` the value of the menu.
     *
     * @return array{nature:string,ref:string,key:string}|null
     */
    public static function choice(): ?array
    {
        $options = OptionPage::init();
        $nature  = (string)$options->getOptions(self::OPTION_NATURE);
        if ('N2.2' === $nature) {
            return ['nature' => 'N2.2', 'ref' => '', 'key' => ''];
        }
        if ('N4' !== $nature) {
            return null;
        }

        $key = (string)$options->getOptions(self::OPTION_REF);
        $ref = self::REF_OTHER === $key
            ? trim((string)$options->getOptions(self::OPTION_REF_OTHER, true))
            : (self::references()[$key] ?? '');

        return '' === $ref ? null : ['nature' => 'N4', 'ref' => $ref, 'key' => $key];
    }

    /**
     * Apply the rule to a payload whose lines are built.
     *
     * @param array<string,mixed> $params  Payload of popApi().
     * @param object              $obj     Order data of CreateXml::createFromCloud().
     * @param bool                $isSend  This request sends the document to SdI.
     * @param bool                $persist Save what is applied on the order (false for the payload preview).
     * @param bool                $isFile  The build makes the XML of the document (false for the courtesy PDF).
     *
     * @return array{params:array<string,mixed>,nature:?string,ref:?string,verbatim:?string} `nature` and `ref` are set
     *         only when the payload was changed; `verbatim` is a text of the merchant no later step may rewrite.
     *
     * @throws DocumentBlockedException When the document must not be sent, or its XML made, as it would be built.
     */
    public static function apply(array $params, $obj, bool $isSend, bool $persist = true, bool $isFile = true): array
    {
        $result = ['params' => $params, 'nature' => null, 'ref' => null, 'verbatim' => null];

        if (! self::shopIsSubject() || ! self::channelIsSubject()) {
            return $result;
        }

        $data = $params['data'] ?? [];
        // Italian customers only, and never over a nature the order or a filter already declares.
        if ('IT' !== ($data['transferee_client']['place']['country_id'] ?? '') || ! empty($data['nature'])) {
            return $result;
        }

        $isRefund = 'shop_order_refund' === ($obj->order_type ?? '');
        $provider = ! empty($obj->order_provider) ? $obj->order_provider : 'woocommerce';
        $order    = OrderQuery::instance()->getProviderOrder($isRefund ? (int)($obj->parent_id ?? 0) : (int)$obj->id, $provider);
        if (! is_object($order)) {
            return $result;
        }

        $lines = self::lines((array)($data['order_items'] ?? []));
        $saved = self::savedOnOrder($order);
        $sent  = \WcElectronInvoice\Functions\isDocumentSent($order, 'invoice');

        if ($sent) {
            // A sent invoice, and the credit notes that reverse it, keep what it was sent with: nothing for the
            // invoices sent before this rule.
            $choice = $saved;
        } elseif ($isRefund && null !== $saved) {
            $choice = $saved;
        } else {
            if (! $lines['zero_product']) {
                if ($persist && ! $isRefund && null !== $saved) {
                    self::forgetOnOrder($order);
                }

                return $result;
            }

            $choice = self::choice();
            if (null === $choice) {
                if ($isSend) {
                    self::block($order, $isRefund, self::notChosenMessage(), self::CODE_NOT_CHOSEN);
                }

                return $result;
            }

            // Not established (art. 12 DPR 633/72 does not say which operation a delivery or a cost follows when the
            // order has both taxed goods and goods without VAT): the plugin does not decide it.
            if ('N4' === $choice['nature'] && $lines['taxed_product'] && $lines['zero_accessory']) {
                if ($isSend) {
                    self::block($order, $isRefund, self::unsettledMessage(), self::CODE_UNSETTLED);
                }
                // Nor the XML to upload by hand: built as it is, it would say N2.2 without telling anyone.
                if ($persist && $isFile) {
                    throw new DocumentBlockedException(self::unsettledMessage(), self::CODE_UNSETTLED);
                }

                return $result;
            }

            if ($persist && ! $isRefund) {
                $order->update_meta(self::META_NATURE, $choice['nature']);
                $order->update_meta(self::META_REF, $choice['ref']);
                $order->update_meta(self::META_REF_KEY, $choice['key']);
            }
        }

        // N2.2 is what the API writes by itself: the payload stays as it is.
        if (null === $choice || 'N4' !== $choice['nature']) {
            return $result;
        }

        $params['data']['nature']            = 'N4';
        $params['data']['n4_ref_normative']  = $choice['ref'];
        $params['data']['ref_normative']     = $choice['ref'];

        return [
            'params'   => $params,
            'nature'   => 'N4',
            'ref'      => $choice['ref'],
            'verbatim' => self::REF_OTHER === $choice['key'] ? $choice['ref'] : null,
        ];
    }

    /**
     * Whether a saved file of this invoice or credit note may not say what the settings say now, so it has to be built
     * again. Only for a document not yet sent with a line without VAT, once the merchant has made a choice.
     *
     * @param object $obj Order data of CreateXml::createFromCloud().
     */
    public static function savedFileIsOutdated($obj): bool
    {
        if ('IT' !== ($obj->billing['country'] ?? '')) {
            return false;
        }

        $zero = false;
        foreach ((array)($obj->items ?? []) as $item) {
            if (0.0 === (float)($item['total_tax'] ?? 0) && 0.0 !== (float)($item['total'] ?? 0) &&
                0 !== (int)($item['quantity'] ?? 0)
            ) {
                $zero = true;
            }
        }
        if (! $zero) {
            return false;
        }

        $isRefund = 'shop_order_refund' === ($obj->order_type ?? '');

        return self::savedFileMayBeOutdated(
            (int)($isRefund ? ($obj->parent_id ?? 0) : $obj->id),
            $isRefund ? (int)$obj->id : 0,
            ! empty($obj->order_provider) ? $obj->order_provider : 'woocommerce'
        );
    }

    /**
     * The same question without the lines of the document, for who holds only its ids (the bulk generation): a true
     * answer means "build it", and the build still takes the saved file when its lines leave nothing to say.
     *
     * @param int $orderId  Order of the invoice, the parent one for a credit note.
     * @param int $refundId Refund of the credit note, 0 for the invoice.
     */
    public static function savedFileMayBeOutdated(int $orderId, int $refundId, string $provider): bool
    {
        $choice = self::choice();
        if (null === $choice || ! self::shopIsSubject() || ! self::channelIsSubject()) {
            return false;
        }

        $order = OrderQuery::instance()->getProviderOrder($orderId, $provider);
        // A credit note of a sent invoice says what the invoice said, and a sent document keeps its file.
        if (! is_object($order) || \WcElectronInvoice\Functions\isDocumentSent($order, 'invoice')) {
            return false;
        }
        if ($refundId) {
            $refund = OrderQuery::instance()->getProviderOrder($refundId, $provider);
            if (is_object($refund) && \WcElectronInvoice\Functions\isCreditNoteRefundSent($refund)) {
                return false;
            }
        }

        return self::savedOnOrder($order) !== $choice;
    }

    /**
     * Whether this request sends the document to SdI: the send of SdI via POP, or the upload of Aruba or SdI-PEC.
     *
     * @param object $obj Order data of CreateXml::createFromCloud().
     */
    public static function isSdiSend($obj): bool
    {
        if (in_array((string)($obj->addon ?? ''), ['aruba', 'sdi-pec'], true)) {
            return true;
        }

        $params = apply_filters('wc_el_inv-params_filter_before_api_request', []);

        return 'sdi-via-pop' === ($params['integration']['use'] ?? '');
    }

    /**
     * Clean the three settings of a submitted or imported form. An incomplete choice is not stored: the previous one
     * stays and the reason is shown on the field. A preset is copied to the option Fatture in Cloud reads.
     *
     * @param array<string,mixed> $options  Options about to be saved.
     * @param array<string,mixed> $previous Options before the save.
     *
     * @return array<string,mixed>
     */
    public static function sanitizeSettings(array $options, array $previous): array
    {
        $prefix    = OptionPage::$optionKey;
        $natureKey = $prefix . self::OPTION_NATURE;
        if (! array_key_exists($natureKey, $options)) {
            return $options;
        }

        $nature = (string)$options[$natureKey];
        $ref    = (string)($options[$prefix . self::OPTION_REF] ?? '');
        $other  = trim((string)($options[$prefix . self::OPTION_REF_OTHER] ?? ''));
        $length = function_exists('mb_strlen') ? mb_strlen($other, 'UTF-8') : strlen($other);
        $error  = '';

        if (! in_array($nature, self::NATURES, true)) {
            $nature = '';
        }
        if ('N4' === $nature) {
            if (self::REF_OTHER === $ref) {
                if ('' === $other || $length > self::MAX_REF || false !== strpbrk($other, '<>&')) {
                    $error = __('Choice not saved: write the normative reference in Italian, at most 100 characters, without the signs <, > and &.', WC_EL_INV_TEXTDOMAIN);
                }
            } elseif (! isset(self::references()[$ref])) {
                $error = __('Choice not saved: select the normative reference of the exempt lines.', WC_EL_INV_TEXTDOMAIN);
            }
        }

        if ('' !== $error) {
            // What was typed stays on screen next to the reason, so only what is missing has to be filled in.
            set_transient(self::ERROR_TRANSIENT, ['message' => $error, 'nature' => $nature, 'ref' => $ref, 'other' => $other], 60);
            foreach ([self::OPTION_NATURE, self::OPTION_REF, self::OPTION_REF_OTHER] as $key) {
                $options[$prefix . $key] = $previous[$prefix . $key] ?? '';
            }

            return $options;
        }

        $options[$natureKey]                       = $nature;
        $options[$prefix . self::OPTION_REF_OTHER] = $other;
        if ('N4' === $nature && self::REF_OTHER !== $ref) {
            $options[$prefix . self::LEGACY_OPTION] = (int)$ref;
        }

        return $options;
    }

    /**
     * The fields of the section "Italian customers: lines without VAT" (Settings, Documents).
     */
    public static function renderField(): void
    {
        $options = OptionPage::init();
        $name    = $options->optionsName;
        $prefix  = OptionPage::$optionKey;
        $nature  = (string)$options->getOptions(self::OPTION_NATURE);
        $ref     = (string)$options->getOptions(self::OPTION_REF);
        $other   = (string)$options->getOptions(self::OPTION_REF_OTHER, true);
        // The reference already chosen in the previous menu is proposed, and has to be confirmed by saving a nature.
        if ('' === $ref) {
            $legacy = (string)$options->getOptions(self::LEGACY_OPTION);
            $ref    = isset(self::references()[$legacy]) ? $legacy : '';
        }

        // The entries of the two menus are Italian in every language (decision of the owner, #532): no __() here.
        $natures = [
            ''     => 'Seleziona',
            'N4'   => 'N4 - Operazioni esenti',
            'N2.2' => 'N2.2 - Non soggette, altri casi',
        ];
        $refs    = ['' => 'Seleziona'] + self::references() + [self::REF_OTHER => 'Altro (scrivi il riferimento sotto)'];

        $refused = get_transient(self::ERROR_TRANSIENT);
        if (is_array($refused)) {
            delete_transient(self::ERROR_TRANSIENT);
            // Shown, not saved: the warning below still tells whether a choice is in force.
            $nature = (string)($refused['nature'] ?? '');
            $ref    = (string)($refused['ref'] ?? '');
            $other  = (string)($refused['other'] ?? '');
            echo '<p class="notice notice-error inline">' . esc_html((string)($refused['message'] ?? '')) . '</p>';
        }
        if (null === self::choice()) {
            echo '<p class="notice notice-warning inline">' . esc_html__('Choose and save: until then invoices of Italian customers with product lines without VAT are not sent to SdI.', WC_EL_INV_TEXTDOMAIN) . '</p>';
        }

        $select = static function (string $key, string $label, array $choices, string $current) use ($name, $prefix): void {
            $id = $prefix . $key;
            printf('<p><label for="%1$s">%2$s</label><br><select id="%1$s" name="%3$s[%1$s]">', esc_attr($id), esc_html($label), esc_attr($name));
            foreach ($choices as $value => $text) {
                printf('<option value="%1$s"%2$s>%3$s</option>', esc_attr((string)$value), selected((string)$value, $current, false), esc_html($text));
            }
            echo '</select></p>';
        };
        $select(self::OPTION_NATURE, __('Nature of the lines without VAT', WC_EL_INV_TEXTDOMAIN), $natures, $nature);
        $select(self::OPTION_REF, __('Normative reference (nature N4)', WC_EL_INV_TEXTDOMAIN), $refs, $ref);

        $id = $prefix . self::OPTION_REF_OTHER;
        printf(
            '<p><label for="%1$s">%2$s</label><br><input type="text" class="large-text" maxlength="%3$d" id="%1$s" name="%4$s[%1$s]" value="%5$s"></p>',
            esc_attr($id),
            esc_html__('Your reference, with "Altro": Italian text, at most 100 characters, written in the document as it is', WC_EL_INV_TEXTDOMAIN),
            (int)self::MAX_REF,
            esc_attr($name),
            esc_attr($other)
        );
        echo '<small>' . esc_html__('The chosen nature applies to all lines without VAT of Italian customers, except under the flat-rate scheme (and the travel agencies regime, nature N5). Gifts and stamp duty stay N2.2. POP does not handle healthcare services.', WC_EL_INV_TEXTDOMAIN) . '</small>';
        echo '<br><small>' . esc_html__('Gift vouchers are not recognized: the sale of a multi-purpose voucher is not a VAT operation and must not be invoiced, so orders that contain gift vouchers have to be handled by hand.', WC_EL_INV_TEXTDOMAIN) . '</small>';
    }

    /**
     * Admin notice while a shop has made no choice: also with no channel, where the XML is downloaded and uploaded by hand.
     */
    public static function adminNotice(): void
    {
        if (! current_user_can(apply_filters('wc_el_inv-options-capability', Plugin::$capability)) ||
            ! self::shopIsSubject() ||
            ! self::channelIsSubject() || null !== self::choice()
        ) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
            esc_html__('POP: choose the nature of the lines without VAT of your Italian customers. Until then their invoices with such lines are not sent to SdI, and an XML you download by hand can carry the wrong nature (N2.2): check it before you upload it.', WC_EL_INV_TEXTDOMAIN),
            esc_url(\WcElectronInvoice\Admin\AdminRoute::url('invoice')),
            esc_html__('Open the setting', WC_EL_INV_TEXTDOMAIN)
        );
    }

    /**
     * @param array<int,array<string,mixed>> $items Lines of the payload.
     *
     * @return array{taxed_product:bool,zero_product:bool,zero_accessory:bool}
     */
    private static function lines(array $items): array
    {
        $found = ['taxed_product' => false, 'zero_product' => false, 'zero_accessory' => false];
        foreach ($items as $item) {
            // A line of zero amount, product, delivery or cost, does not count: the document goes out as before
            // (decision of the owner, #532).
            if (0.0 === (float)($item['total_price'] ?? 0)) {
                continue;
            }
            $type = (string)($item['item_type'] ?? '');
            $zero = 0.0 === (float)($item['rate'] ?? 0);
            if ('product' === $type || 'product_refund' === $type) {
                if (! $zero) {
                    $found['taxed_product'] = true;
                } elseif (empty($item['gift_product'])) {
                    $found['zero_product'] = true;
                }
            } elseif ($zero && in_array($type, ['shipping', 'fee', 'shipping_refund', 'fee_refund'], true)) {
                $found['zero_accessory'] = true;
            }
        }

        return $found;
    }

    /**
     * @return array{nature:string,ref:string,key:string}|null
     */
    private static function savedOnOrder($order): ?array
    {
        $nature = (string)$order->get_meta(self::META_NATURE);
        if (! in_array($nature, self::NATURES, true)) {
            return null;
        }

        return [
            'nature' => $nature,
            'ref'    => (string)$order->get_meta(self::META_REF),
            'key'    => (string)$order->get_meta(self::META_REF_KEY),
        ];
    }

    private static function forgetOnOrder($order): void
    {
        foreach ([self::META_NATURE, self::META_REF, self::META_REF_KEY] as $key) {
            $order->delete_meta($key);
        }
    }

    private static function block($order, bool $isRefund, string $message, string $code): void
    {
        // Shown in the panel of the order (a send from the cron has nobody to answer to); a successful send clears it.
        $order->update_meta(
            \WcElectronInvoice\Functions\buildValidationErrorsMetaKey('sdi_pop', $isRefund ? 'credit_note' : 'invoice'),
            $message
        );

        throw new DocumentBlockedException($message, $code);
    }

    public static function notChosenMessage(): string
    {
        return __('Not sent to SdI: choose the nature of the lines without VAT of Italian customers in POP > Documents, "Italian customers: lines without VAT", then send again.', WC_EL_INV_TEXTDOMAIN);
    }

    public static function unsettledMessage(): string
    {
        return __('Not sent to SdI: this order has products with VAT, products without VAT and a delivery or cost without VAT. The nature of that delivery or cost is not established, so the plugin does not choose it. Issue this document outside the plugin.', WC_EL_INV_TEXTDOMAIN);
    }
}
