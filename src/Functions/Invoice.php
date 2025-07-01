<?php
/**
 * Invoice.php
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

namespace WcElectronInvoice\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\Utils\TimeZone;

/**
 * getNextInvoiceNumber
 *
 * @param $optionKeyName
 *
 * @return false|int
 */
function getNextInvoiceNumber($optionKeyName)
{
    global $wpdb;

    $optionPage     = OptionPage::init();
    $optionName = $optionPage->optionsName;

    $maxAttempts = 5; // How many times to retry in case of conflict
    $attempt     = 0;

    while ($attempt < $maxAttempts) {
        $attempt++;

        // 1) Read the corresponding line in the DB
        // (NOTE: if that option doesn't exist at all, we create it with a basic array)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT option_id, option_value 
                 FROM {$wpdb->options}
                 WHERE option_name = '%s'
                 LIMIT 1",
                $optionName
            )
        );

        if (! $row) {
            // There is no option: I create it with the array that already has the subkey initialized to 1
            $arr = array($optionPage::$optionKey . $optionKeyName => 1);
            // Save with add_option (or update_option), and then "continue" to reread next time
            add_option($optionName, $arr, '', 'yes');
            continue;
        }

        // 2) We found the row. $row->option_value is the serialized string of the array
        $oldSerializedValue = $row->option_value;
        $arr                = maybe_unserialize($oldSerializedValue);

        // If for some reason it is not an array, we force an empty array
        if (! is_array($arr)) {
            $arr = array();
        }

        // 3) The subkey to manage is "we_inv_number_next_invoice"
        // or with prefix self::$optionKey + $optionKeyName
        $subKey = $optionPage::$optionKey . $optionKeyName;

        // Se non esiste la sub-chiave, la inizializziamo a 1
        if (! isset($arr[$subKey])) {
            $arr[$subKey] = 1;
        }

        // Current value
        $currentValue = (int)$arr[$subKey];
        if ($currentValue < 1) {
            $currentValue = 1;
        }

        // Let's increase by 1
        $newValue     = $currentValue + 1;
        $arr[$subKey] = $newValue;

        // 4) Serialize the new array
        $newSerializedValue = maybe_serialize($arr);

        // 5) We try the UPDATE with "optimistic concurrency":
        //// we update ONLY if option_value has not changed in the meantime.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updatedRows = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->options}
                 SET option_value = '%s'
                 WHERE option_id   = '%d'
                   AND option_value = '%s'",
                $newSerializedValue,
                $row->option_id,
                $oldSerializedValue
            )
        );

        if ($updatedRows === 1) {
            // SUCCESS: means that no other process has changed it after our reading
            // We return the "old" value, i.e. $currentValue
            return $currentValue;
        }
        // Otherwise, another process has modified it in the meantime. Let's try the loop again.
    }

    // If after X attempts we have failed to save, we return false.
    return false;
}

/**
 * Set invoice number on order completed
 *
 * @param $orderID
 * @param $from
 * @param $to
 *
 * @since 1.0.0
 *
 */
function setInvoiceNumberOnOrderCompleted($orderID, $from, $to)
{
    // Check if order exist.
    $order        = wc_get_order($orderID);
    $wcOrderClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');
    if (! $order instanceof $wcOrderClass) {
        return;
    }

    /**
     * Filters hook status check
     */
    $status1Check = apply_filters('wc_el_inv-set_invoice_number_status1_check', 'completed');
    $status2Check = apply_filters('wc_el_inv-set_invoice_number_status2_check', 'processing');

    if (($status1Check === $from)
        ||
        (
            $status1Check !== $to
            &&
            $status2Check !== $to
        )
    ) {
        return;
    }

    // Disable invoice order whit total zero
    if (disableInvoiceOnOrderTotalZero($order)) {
        return;
    }

    if (true === apply_filters('wc_el_inv-disabled_set_invoice_number', false, $order, $order->get_payment_method())) {
        return;
    }

    $checkSent = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $orderID);
    // Numeration type
    $numerationType = $order->get_meta('_billing_choice_type') ?: 'invoice';

    // Hook for change next numeration type option
    $numerationType = apply_filters('wc_el_inv-invoice_number_numeration_type', $numerationType, $order);

    if (($from !== $to)) {
        // Order invoice number
        $orderInvoiceNumber = $order->get_meta('order_number_invoice');
        if(! $orderInvoiceNumber) {
            // Get next invoice number option.
            $invoiceNumber = (int)getNextInvoiceNumber("number_next_{$numerationType}");
        } else {
            $invoiceNumber = (int)$orderInvoiceNumber;
        }

        if (false === $invoiceNumber) {
            error_log("[WcElectronInvoice] Unable to assign invoice number for order #{$orderID} with numeration type {$numerationType}");

            return;
        }

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-invoice_number_next_numeration_type', $numerationType, $order);

        if ((! $checkSent || 'no_sent' === $checkSent) && (! $orderInvoiceNumber)) {
            // Set invoice number for order.
            $order->update_meta_data('order_number_invoice', $invoiceNumber);
            // Set formatted number
            setFormattedInvoiceNumber($order, $numerationType);
            // Save
            $order->save();
        }

        // Fix formatted number (contain order number)
        $numberFormatted = $order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}") ?: null;
        if ($numberFormatted && ! containsNumber($numberFormatted, $invoiceNumber)) {
            $order->update_meta_data('order_number_invoice', $invoiceNumber);
            setFormattedInvoiceNumber($order, $numerationType, $invoiceNumber);
            // Save
            $order->save();
        }

        // If order/invoice sent on processing status, update completed date with created date
        if ('sent' === $checkSent && 'processing' === $from && 'completed' === $to) {
            $processingDate = $order->get_meta('_date_processing_set');
            if (is_null($processingDate) || $processingDate === '') {
                $processingDate = current_time('mysql');
                $order->update_meta_data('_date_processing_set', $processingDate);
                $order->save();
            }
            if($processingDate) {
                $order->set_date_completed($processingDate);
                $order->save();
            }
        }

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime('now');
            $date->setTimezone($timeZone);

            if (isset($checkSent) && '' === $checkSent) {
                // Set invoice sent data
                $order->update_meta_data('_invoice_sent', 'no_sent');
                $order->update_meta_data('_invoice_sent_timestamp', $date->getTimestamp());

                // Save
                $order->save();
            }
        } catch (\Exception $data_Exception) {
            echo esc_html('setInvoiceNumberOnOrderCompleted: ' . $data_Exception->getMessage()) . "\n";
            die();
        }
    }
}

/**
 * Set invoice number on order auto completed
 *
 * @param $orderID
 *
 * @since 1.0.0
 *
 */
function setInvoiceNumberOnOrderAutoCompleted($orderID)
{
    $order        = wc_get_order($orderID);
    $wcOrderClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');
    // Check if order exist.
    if (! $order instanceof $wcOrderClass) {
        return;
    }

    // Disable invoice order whit total zero
    if (disableInvoiceOnOrderTotalZero($order)) {
        return;
    }

    if (true === apply_filters('wc_el_inv-disabled_set_invoice_number', false, $order, $order->get_payment_method())) {
        return;
    }

    /**
     * Filters hook status check
     */
    $status1Check = apply_filters('wc_el_inv-set_invoice_number_status1_check', 'completed');
    $status2Check = apply_filters('wc_el_inv-set_invoice_number_status2_check', 'processing');

    // Check status.
    if ($status1Check === $order->get_status() || $status2Check === $order->get_status()) {
        $checkSent = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $order->get_id());
        // Numeration type
        $numerationType = $order->get_meta('_billing_choice_type') ?: 'invoice';

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-invoice_number_numeration_type', $numerationType, $order);

        // Order invoice number
        $orderInvoiceNumber = $order->get_meta('order_number_invoice');
        if(! $orderInvoiceNumber) {
            // Get next invoice number option.
            $invoiceNumber = (int)getNextInvoiceNumber("number_next_{$numerationType}");
        } else {
            $invoiceNumber = (int)$orderInvoiceNumber;
        }
        if (false === $invoiceNumber) {
            error_log("[WcElectronInvoice] Unable to assign invoice number for order #{$orderID} with numeration type {$numerationType}");

            return;
        }

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-invoice_number_next_numeration_type', $numerationType, $order);

        if ((! $checkSent || 'no_sent' === $checkSent) && (! $orderInvoiceNumber)) {
            // Set invoice number for order.
            $order->update_meta_data('order_number_invoice', $invoiceNumber);
            // Set formatted number
            setFormattedInvoiceNumber($order, $numerationType);

            // Save
            $order->save();
        }

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime('now');
            $date->setTimezone($timeZone);

            if (isset($checkSent) && '' === $checkSent) {
                // Set invoice sent data
                $order->update_meta_data('_invoice_sent', 'no_sent');
                $order->update_meta_data('_invoice_sent_timestamp', $date->getTimestamp());
            }

            // If order/invoice sent on processing status, update completed date with created date
            if ('sent' === $checkSent && 'processing' === $order->get_status()) {
                $processingDate = $order->get_meta('_date_processing_set');
                if (is_null($processingDate) || $processingDate === '') {
                    $processingDate = current_time('mysql');
                    $order->update_meta_data('_date_processing_set', $processingDate);
                    $order->save();
                }
                if($processingDate) {
                    $order->set_date_completed($processingDate);
                }
            } else {
                // Save date completed
                $wcDate = new \WC_DateTime($date->format('Y-m-d H:i:s'), $timeZone);
                $order->set_date_completed($wcDate);
            }

            // Save
            $order->save();
        } catch (\Exception $data_Exception) {

        }
    }
}

/**
 * Set invoice number on order refund
 *
 * NB: For credit notes, no competition conflict can occur as they are generated manually from within the order.
 *
 * @param $refundID
 *
 * @since 1.0.0
 *
 */
function setInvoiceNumberOnOrderRefund($refundID)
{
    $refund = wc_get_order($refundID);
    $order  = wc_get_order($refund->get_parent_id());

    // Disable invoice order whit total zero
    if (disableInvoiceOnOrderTotalZero($order)) {
        return;
    }

    if (true === apply_filters('wc_el_inv-disabled_set_refund_number_invoice', false, $order,
            $order->get_payment_method())) {
        return;
    }

    $checkOrderSent     = \WcElectronInvoice\Functions\getPostMeta('_invoice_sent', null, $order->get_id());
    $wcOrderRefundClass = \WcElectronInvoice\Functions\wcOrderClassName($refund, '\WC_Order_Refund');

    if ($refund instanceof $wcOrderRefundClass) {
        // Get next invoice number option.
        $options = OptionPage::init();
        // Type Credit note invoice
        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-credit_note_numeration_type', 'credit_note', $order);

        $defaultCreditNoteNumber    = $options->getOptions("number_next_{$numerationType}");
        $numerationCreditNoteActive = $options->getOptions("numeration_{$numerationType}_active");

        // Check parent order
        $parentNumerationType = $order->get_meta('_billing_choice_type');
        if ('receipt' === $parentNumerationType) {
            // Hook for change next numeration type option
            $numerationType = apply_filters('wc_el_inv-credit_note_receipt_numeration_type', 'credit_note_receipt',
                $order);
        }

        // Type Credit note receipt
        $numeration                        = $options->getOptions("number_next_{$numerationType}");
        $numerationCreditNoteReceiptActive = $options->getOptions("numeration_{$numerationType}_active");
        $invoiceNumberFallBack             = get_option("number_next_{$numerationType}");

        // Numeration credit note receipt
        if ('on' === $numerationCreditNoteReceiptActive &&
            (int)$numeration > 0 &&
            (int)$invoiceNumberFallBack > (int)$numeration
        ) {
            $numeration = $invoiceNumberFallBack;
        }

        // Numeration credit note invoice
        if ('on' === $numerationCreditNoteActive &&
            ! $numeration && (int)$defaultCreditNoteNumber > 0
        ) {
            $numeration = get_option("number_next_credit_note");
        }

        // Numeration invoice - backwards compatibility
        if (! $numeration ||
            ('on' !== $numerationCreditNoteReceiptActive && 'on' !== $numerationCreditNoteActive)
        ) {
            if ('receipt' === $parentNumerationType) {
                $numeration     = (int)$options->getOptions("number_next_receipt");
                $numerationType = 'receipt';
            } else {
                $numeration     = (int)$options->getOptions("number_next_invoice");
                $numerationType = 'invoice';
            }
        }

        // Hook for change next numeration type option
        $numerationType = apply_filters('wc_el_inv-credit_note_number_next_numeration_type', $numerationType, $order);

        try {
            $timeZone = new TimeZone();
            $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
            $date     = new \DateTime('now');
            $date->setTimezone($timeZone);

            // Increment invoice number only not total refund
            if (('' === $checkOrderSent || 'sent' === $checkOrderSent) &&
                0.00 <= (abs($order->get_total()) - abs($refund->get_total()))) {
                // Set next invoice number.
                $number = ($numeration + 1);
                $options->setOption("number_next_{$numerationType}", $number);
                // Set Fallback number is setOption not save (issue)
                update_option("number_next_{$numerationType}", $number);
            }

            // Set invoice number for order.
            $refund->update_meta_data("refund_number_invoice-{$refundID}", $numeration);
            // Set formatted number
            setFormattedInvoiceNumber($refund, $numerationType);

            $refund->update_meta_data("_invoice_sent-{$refundID}", 'no_sent');
            $refund->update_meta_data("_invoice_sent_timestamp", $date->getTimestamp());
            // Save
            $refund->save();
        } catch (\Exception $e) {

        }
    }
}

/**
 * setFormattedInvoiceNumber
 *
 * @param $order
 * @param $numerationType
 *
 * @return false|void
 */
function setFormattedInvoiceNumber($order, $numerationType, $updateNumber = false)
{
    $wcOrderClass       = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order');
    $wcOrderRefundClass = \WcElectronInvoice\Functions\wcOrderClassName($order, '\WC_Order_Refund');

    if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
        ! is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund') &&
        ! $order instanceof $wcOrderClass &&
        ! $order instanceof $wcOrderRefundClass
    ) {
		// not extending provider orders nor a woocommerce order
        return false;
    }

    if (! is_subclass_of($order, '\WcElectronInvoice\Providers\Order') &&
        ! is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
    ) {
	    // not extending provider orders, assume this is a woocommerce order
        $order = OrderQuery::instance()->getProviderOrder($order->get_id(), 'woocommerce');
    }

    $formattedNumber = $order->get_meta("{$order->get_type()}_formatted_number_{$order->get_id()}") ?? null;
    if ($formattedNumber && ! $updateNumber) {
        return apply_filters('wc_el_inv-normalize_formatted_number', $formattedNumber, $order);
    }

    $options = OptionPage::init();
    $number  = 0;
    if ('shop_order' === $order->get_type()) {
        $number = $order->get_meta('order_number_invoice');
    } elseif ('shop_order_refund' === $order->get_type()) {
        $number = $order->get_meta("refund_number_invoice-{$order->get_id()}");
    }

    // Number of digits
    $digits = $options->getOptions('number_digits_in_invoice');
    $digits = isset($digits) && '' !== $digits ? $digits : 2;
    // Prefix
    $prefix = $options->getOptions("prefix_{$numerationType}_number");

    /**
     * Invoice prefix filter
     */
    $prefix = apply_filters("wc_el_inv-formatted_number_prefix_{$numerationType}", $prefix, $order);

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
    $suffix = apply_filters('wc_el_inv-formatted_number_suffix_number', $suffix, $order);

    // Invoice number
    $invNumber = str_pad($number, $digits, '0', STR_PAD_LEFT);

    // Invoice number
    $numberFormatted = isset($number) && 0 !== $number && '' !== $number ? "{$prefix}{$invNumber}{$suffix}" : '';

    $numberFormatted = apply_filters('wc_el_inv-formatted_number_before_save', $numberFormatted, $invNumber, $prefix, $suffix, $order);
    $order->update_meta("{$order->get_type()}_formatted_number_{$order->get_id()}", $numberFormatted);
    $order->save();
}

/**
 * setCreditNoteFallBackNumeration
 *
 * @return void
 */
function setCreditNoteFallBackNumeration()
{
    $options                         = \WcElectronInvoice\Admin\Settings\OptionPage::init();
    $creditNoteNumber                = $options->getOptions('number_next_credit_note');
    $creditNoteNumberFallBack        = get_option("number_next_credit_note");
    $creditNoteReceiptNumber         = $options->getOptions('number_next_credit_note_receipt');
    $creditNoteReceiptNumberFallBack = get_option("number_next_credit_note_receipt");

    if (isset($creditNoteNumberFallBack) &&
        isset($creditNoteNumber) &&
        (int)$creditNoteNumber > 0 &&
        (int)$creditNoteNumberFallBack > (int)$creditNoteNumber) {
        $options->setOption("number_next_credit_note", $creditNoteNumberFallBack);
        update_option("number_next_credit_note", $creditNoteNumberFallBack);
    }
    if (isset($creditNoteReceiptNumberFallBack) &&
        isset($creditNoteReceiptNumber) &&
        (int)$creditNoteReceiptNumber > 0 &&
        (int)$creditNoteReceiptNumberFallBack > (int)$creditNoteReceiptNumber) {
        $options->setOption("number_next_credit_note_receipt", $creditNoteReceiptNumberFallBack);
        update_option("number_next_credit_note_receipt", $creditNoteReceiptNumberFallBack);
    }
}

/**
 * Disable invoice on order total zero
 *
 * @param $order
 *
 * @return bool
 */
function disableInvoiceOnOrderTotalZero($order)
{
    $options              = OptionPage::init();
    $disableInvoiceNumber = $options->getOptions('disable_invoice_number_order_zero');

    if ('on' === $disableInvoiceNumber &&
        is_subclass_of($order, '\WcElectronInvoice\Providers\Order')
    ) {
        $total = floatval($order->get_total());
        if ($total === 0.00 && 'refunded' !== $order->get_status()) {
            return true;
        }
    }

    return false;
}

/**
 * resetNumerationsOnYearChange
 *
 * @return void
 */
function resetNumerationsOnYearChange()
{
    $resetNumber = OptionPage::init()->getOptions("reset_numerations_year_change");
    if ($resetNumber && 'on' !== $resetNumber) {
        return;
    }

    try {
        $timeZone = new TimeZone();
        $timeZone = new \DateTimeZone($timeZone->getTimeZone()->getName());
        $now      = new \DateTime('now');
        $now->setTimezone($timeZone);

        $currentYear = get_option('wc_el_inv-current_year');
        if (! $currentYear) {
            update_option('wc_el_inv-current_year', $now->format('Y'));
        } else {
            if ((int)$currentYear < (int)$now->format('Y')) {
                $receiptNumberOption           = (int)OptionPage::init()->getOptions("number_next_receipt");
                $creditNoteNumberOption        = (int)OptionPage::init()->getOptions("number_next_credit_note");
                $creditNoteReceiptNumberOption = (int)OptionPage::init()->getOptions("number_next_credit_note_receipt");
                // Reset invoice
                OptionPage::init()->setOption('number_next_invoice', 1);
                // Reset receipt
                if (0 < $receiptNumberOption) {
                    OptionPage::init()->setOption('number_next_receipt', 1);
                }
                // Reset credit note invoice
                if (0 < $creditNoteNumberOption) {
                    OptionPage::init()->setOption('number_next_credit_note', 1);
                    update_option('number_next_credit_note', 1);
                }
                // Reset credit note receipt
                if (0 < $creditNoteReceiptNumberOption) {
                    OptionPage::init()->setOption('number_next_credit_note_receipt', 1);
                    update_option('number_next_credit_note_receipt', 1);
                }
                // Set new current year
                update_option('wc_el_inv-current_year', $now->format('Y'));
            }
        }
    } catch (\Exception $e) {

    }
}

/**
 * setNextNumber
 * Check and set the next number
 *
 * @return void
 */
function setNextNumber()
{
    $options    = \WcElectronInvoice\Admin\Settings\OptionPage::init();
    $nextNumber = $options->getOptions('number_next_invoice');
    if (! $nextNumber || (int)$nextNumber < 1) {
        $options->setOption('number_next_invoice', 1);
    }
}