<?php
/**
 * ordersRefundedJsonArgs.php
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

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * @var \WcElectronInvoice\Providers\OrderAbstract $parentOrder
 */

$wc_el_inv_provider      = null;
$wc_el_inv_providerLabel = null;
if (is_subclass_of($parentOrder, '\WcElectronInvoice\Providers\OrderRefund')) {
    $wc_el_inv_provider      = $parentOrder->get_provider();
    $wc_el_inv_providerLabel = $parentOrder->get_provider_label();
} elseif (! empty($orderData)) {
    $wc_el_inv_provider      = $orderData['provider'];
    $wc_el_inv_providerLabel = $orderData['provider_label'];
}

if (! isset($orderType) &&
    ! isset($customerID) &&
    empty($orderData) &&
    empty($wc_el_inv_itemsRefundedData) &&
    empty($wc_el_inv_itemsData) &&
    empty($invoiceMeta) &&
    empty($billingParentData)
) {
    return (object)array();
}

// Set meta data
if (! empty($wc_el_inv_itemsRefundedData)) {
    foreach ($wc_el_inv_itemsRefundedData as $wc_el_inv_index => $wc_el_inv_data) {
        $wc_el_inv_itemsData[$wc_el_inv_index]['provider'] = $orderData['provider'];
        if ('woocommerce' === $orderData['provider']) {
            $wc_el_inv_productID                       = isset($wc_el_inv_data['variation_id']) && 0 !== intval($wc_el_inv_data['variation_id']) ? intval($wc_el_inv_data['variation_id']) : intval($wc_el_inv_data['product_id']);
            $wc_el_inv_product                         = wc_get_product($wc_el_inv_productID);
            $wc_el_inv_itemsData[$wc_el_inv_index]['is_virtual'] = ($wc_el_inv_product && $wc_el_inv_product->is_virtual()) ? 'true' : 'false';
        } else {
            // @todo membership virtual default
            // membership
            $wc_el_inv_itemsData[$wc_el_inv_index]['is_virtual'] = 'true';
        }
        if (! empty($wc_el_inv_data['meta_data'])) {
            $wc_el_inv_itemsRefundedData[$wc_el_inv_index]['meta_data'] = array();
            foreach ($wc_el_inv_data['meta_data'] as $wc_el_inv_meta) {
                if ($wc_el_inv_meta instanceof WC_Meta_Data) {
                    $wc_el_inv_itemsRefundedData[$wc_el_inv_index]['meta_data'][] = $wc_el_inv_meta->get_data();
                }
            }
        }
    }
}

// Initialized data array
$wc_el_inv_data = array(
    'order_type'       => $orderType,
    'id'               => $orderData['id'],
    'parent_id'        => $orderData['parent_id'],
    'status'           => $orderData['status'],
    'currency'         => $orderData['currency'],
    'currency_symbol'  => $orderData['currency_symbol'],
    'date_created'     => $orderData['date_created'],
    'date_modified'    => $orderData['date_modified'],
    'discount_total'   => $orderData['discount_total'],
    'discount_tax'     => $orderData['discount_tax'],
    'customer_id'      => $customerID,
    'billing'          => array_combine(array_keys($billingParentData), array_map(function ($value, $key) {
        if ($key === 'state') {
            return $value;
        }

        return \WcElectronInvoice\Functions\plainTextFromHtml($value);
    }, $billingParentData, array_keys($billingParentData))),
    'tax_code'         => $invoiceMeta['tax_code'],
    'vat_number'       => $invoiceMeta['vat_number'],
    'invoice_type'     => $invoiceMeta['invoice_type'],
    'sdi_type'         => $invoiceMeta['sdi_type'],
    'choice_type'      => $invoiceMeta['choice_type'],
    'shipping_total'   => $orderData['shipping_total'],
    'shipping_tax'     => $orderData['shipping_tax'],
    'cart_tax'         => $orderData['cart_tax'],
    'total'            => $orderData['total'],
    'total_tax'        => $orderData['total_tax'],
    'amount'           => $orderData['amount'],
    'reason'           => $orderData['reason'],
    'refunded_by'      => $orderData['refunded_by'],
    'refunded_payment' => $orderData['refunded_payment'],
    'items'            => $wc_el_inv_itemsRefundedData,
    'order_provider'   => $wc_el_inv_provider,
    'provider'         => $wc_el_inv_provider,
    'provider_label'   => $wc_el_inv_providerLabel,
);

if (! empty($itemsRefundedDataTax)) {
    $wc_el_inv_data['items_tax'] = $itemsRefundedDataTax;
}

if (! empty($itemsRefundedDataShipping)) {
    $wc_el_inv_data['items_shipping'] = $itemsRefundedDataShipping;
}

if (! empty($itemsRefundedDataFee)) {
    $wc_el_inv_data['items_fee'] = $itemsRefundedDataFee;
}

if (isset($invoiceNumber) && '' !== $invoiceNumber) {
    $wc_el_inv_data['invoice_number'] = $invoiceNumber;
}

if (isset($invoiceSent) && '' !== $invoiceSent) {
    $wc_el_inv_data['invoice_sent'] = $invoiceSent;
}

if (! empty($refundedData)) {
    $wc_el_inv_data['refunded'] = $refundedData;
}

if (! empty($refundedItem)) {
    $wc_el_inv_data['items_refunded'] = $refundedItem;
}

if (! empty($currentRefund)) {
    $wc_el_inv_data['current_refund_items'] = $currentRefund;
}

// Sanitize
$wc_el_inv_args = array(
    'order_type'       => FILTER_UNSAFE_RAW,
    'id'               => FILTER_VALIDATE_INT,
    'parent_id'        => FILTER_VALIDATE_INT,
    'status'           => FILTER_UNSAFE_RAW,
    'date_created'     => array(
        'date'          => FILTER_UNSAFE_RAW,
        'timezone_type' => FILTER_VALIDATE_INT,
        'timezone'      => FILTER_UNSAFE_RAW,
    ),
    'date_modified'    => array(
        'date'          => FILTER_UNSAFE_RAW,
        'timezone_type' => FILTER_VALIDATE_INT,
        'timezone'      => FILTER_UNSAFE_RAW,
    ),
    'discount_total'   => FILTER_UNSAFE_RAW,
    'discount_tax'     => FILTER_UNSAFE_RAW,
    'customer_id'      => FILTER_VALIDATE_INT,
    'billing'          => array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    ),
    'tax_code'         => FILTER_UNSAFE_RAW,
    'vat_number'       => FILTER_UNSAFE_RAW,
    'invoice_type'     => FILTER_UNSAFE_RAW,
    'sdi_type'         => FILTER_UNSAFE_RAW,
    'choice_type'      => FILTER_UNSAFE_RAW,
    'shipping_total'   => FILTER_UNSAFE_RAW,
    'shipping_tax'     => FILTER_UNSAFE_RAW,
    'cart_tax'         => FILTER_UNSAFE_RAW,
    'total'            => FILTER_UNSAFE_RAW,
    'total_tax'        => FILTER_UNSAFE_RAW,
    'amount'           => FILTER_UNSAFE_RAW,
    'reason'           => FILTER_UNSAFE_RAW,
    'refunded_by'      => FILTER_UNSAFE_RAW,
    'refunded_payment' => FILTER_UNSAFE_RAW,
    'items'            => array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    ),
    'order_provider'   => FILTER_UNSAFE_RAW,
    'provider'         => FILTER_UNSAFE_RAW,
    'provider_label'   => FILTER_UNSAFE_RAW,
    'currency'         => FILTER_UNSAFE_RAW,
    'currency_symbol'  => FILTER_UNSAFE_RAW,
);

if (! empty($itemsRefundedDataTax)) {
    $wc_el_inv_args['items_tax'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($itemsRefundedDataShipping)) {
    $wc_el_inv_args['items_shipping'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($itemsRefundedDataFee)) {
    $wc_el_inv_args['items_fee'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (isset($invoiceNumber) && '' !== $invoiceNumber) {
    $wc_el_inv_args['invoice_number'] = FILTER_VALIDATE_INT;
}

if (isset($invoiceSent) && '' !== $invoiceSent) {
    $wc_el_inv_args['invoice_sent'] = FILTER_UNSAFE_RAW;
}

if (! empty($refundedData)) {
    $wc_el_inv_args['refunded'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($refundedItem)) {
    $wc_el_inv_args['items_refunded'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($currentRefund)) {
    $wc_el_inv_args['current_refund_items'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

/**
 * Filter data and filter var
 *
 * @since 1.0.0
 */
$wc_el_inv_data = apply_filters('wc_el_inv-orders_refund_json_data', $wc_el_inv_data);
$wc_el_inv_args = apply_filters('wc_el_inv-orders_refund_json_args_filter_var', $wc_el_inv_args);

$wc_el_inv_data = filter_var_array($wc_el_inv_data, $wc_el_inv_args);

return (object)$wc_el_inv_data;
