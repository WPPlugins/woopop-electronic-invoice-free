<?php
/**
 * ordersRefundedJsonArgs.php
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

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (! isset($orderType) &&
    ! isset($customerID) &&
    empty($orderData) &&
    empty($itemsRefundedData) &&
    empty($itemsData) &&
    empty($invoiceMeta) &&
    empty($billingParentData)
) {
    return (object)array();
}

// Set meta data
if (! empty($itemsRefundedData)) {
    foreach ($itemsRefundedData as $index => $data) {
        $itemsData[$index]['provider'] = $orderData['provider'];
        if ('woocommerce' === $orderData['provider']) {
            $productID                       = isset($data['variation_id']) && 0 !== intval($data['variation_id']) ? intval($data['variation_id']) : intval($data['product_id']);
            $product                         = wc_get_product($productID);
            $itemsData[$index]['is_virtual'] = ($product && $product->is_virtual()) ? 'true' : 'false';
        } else {
            // @todo membership virtual default
            // membership
            $itemsData[$index]['is_virtual'] = 'true';
        }
        if (! empty($data['meta_data'])) {
            $itemsRefundedData[$index]['meta_data'] = array();
            foreach ($data['meta_data'] as $meta) {
                if ($meta instanceof WC_Meta_Data) {
                    $itemsRefundedData[$index]['meta_data'][] = $meta->get_data();
                }
            }
        }
    }
}

// Initialized data array
$data = array(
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

        return \WcElectronInvoice\Functions\stripTags($value);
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
    'items'            => $itemsRefundedData,
    'order_provider'   => $orderData['provider'],
    'provider'         => $orderData['provider'],
    'provider_label'   => $orderData['provider_label'],
);

if (! empty($itemsRefundedDataTax)) {
    $data['items_tax'] = $itemsRefundedDataTax;
}

if (! empty($itemsRefundedDataShipping)) {
    $data['items_shipping'] = $itemsRefundedDataShipping;
}

if (! empty($itemsRefundedDataFee)) {
    $data['items_fee'] = $itemsRefundedDataFee;
}

if (isset($invoiceNumber) && '' !== $invoiceNumber) {
    $data['invoice_number'] = $invoiceNumber;
}

if (isset($invoiceSent) && '' !== $invoiceSent) {
    $data['invoice_sent'] = $invoiceSent;
}

if (! empty($refundedData)) {
    $data['refunded'] = $refundedData;
}

if (! empty($refundedItem)) {
    $data['items_refunded'] = $refundedItem;
}

if (! empty($currentRefund)) {
    $data['current_refund_items'] = $currentRefund;
}

// Sanitize
$args = array(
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
    $args['items_tax'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($itemsRefundedDataShipping)) {
    $args['items_shipping'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($itemsRefundedDataFee)) {
    $args['items_fee'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (isset($invoiceNumber) && '' !== $invoiceNumber) {
    $args['invoice_number'] = FILTER_VALIDATE_INT;
}

if (isset($invoiceSent) && '' !== $invoiceSent) {
    $args['invoice_sent'] = FILTER_UNSAFE_RAW;
}

if (! empty($refundedData)) {
    $args['refunded'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($refundedItem)) {
    $args['items_refunded'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($currentRefund)) {
    $args['current_refund_items'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

/**
 * Filter data and filter var
 *
 * @since 1.0.0
 */
$data = apply_filters('wc_el_inv-orders_refund_json_data', $data);
$args = apply_filters('wc_el_inv-orders_refund_json_args_filter_var', $args);

$data = filter_var_array($data, $args);

return (object)$data;
