<?php
/**
 * ordersJsonArgs.php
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

/**
 * @var \WcElectronInvoice\Providers\OrderAbstract $order
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (! isset($orderType) &&
    ! isset($customerID) &&
    empty($orderData) &&
    empty($wc_el_inv_itemsData) &&
    empty($invoiceMeta)
) {
    return (object)array();
}

// Set meta data
if (! empty($wc_el_inv_itemsData)) {
    foreach ($wc_el_inv_itemsData as $wc_el_inv_index => $wc_el_inv_data) {
        $wc_el_inv_itemsData[$wc_el_inv_index]['provider'] = $order->get_provider();
        if ('woocommerce' === $order->get_provider()) {
            $wc_el_inv_productID                       = isset($wc_el_inv_data['variation_id']) && 0 !== intval($wc_el_inv_data['variation_id']) ? intval($wc_el_inv_data['variation_id']) : intval($wc_el_inv_data['product_id']);
            $wc_el_inv_product                         = wc_get_product($wc_el_inv_productID);
            $wc_el_inv_itemsData[$wc_el_inv_index]['is_virtual'] = ($wc_el_inv_product && $wc_el_inv_product->is_virtual()) ? 'true' : 'false';
        } else {
            // @todo membership virtual default
            // membership
            $wc_el_inv_itemsData[$wc_el_inv_index]['is_virtual'] = 'true';
        }
        if (! empty($wc_el_inv_data['meta_data'])) {
            $wc_el_inv_itemsData[$wc_el_inv_index]['meta_data'] = array();
            foreach ($wc_el_inv_data['meta_data'] as $wc_el_inv_meta) {
                if ($wc_el_inv_meta instanceof WC_Meta_Data) {
                    $wc_el_inv_itemsData[$wc_el_inv_index]['meta_data'][] = $wc_el_inv_meta->get_data();
                }
            }
        }
    }
}

// Initialized data array
$wc_el_inv_data = array(
    'order_type'           => $orderType,
    'order_provider'       => $order->get_provider(),
    'id'                   => $orderData['id'],
    'parent_id'            => $orderData['parent_id'],
    'status'               => $orderData['status'],
    'currency'             => $orderData['currency'],
    'currency_symbol'      => $orderData['currency_symbol'],
    'date_created'         => $orderData['date_created'],
    'date_modified'        => $orderData['date_modified'],
    'discount_total'       => $orderData['discount_total'],
    'discount_tax'         => $orderData['discount_tax'],
    'shipping_total'       => $orderData['shipping_total'],
    'shipping_tax'         => $orderData['shipping_tax'],
    'cart_tax'             => $orderData['cart_tax'],
    'total'                => $orderData['total'],
    'total_tax'            => $orderData['total_tax'],
    'amount'               => $orderData['total'],
    'customer_id'          => $customerID,
    'billing'              => array_combine(array_keys($orderData['billing']), array_map(function ($value, $key) {
        if ($key === 'state') {
            return $value;
        }

        return \WcElectronInvoice\Functions\plainTextFromHtml($value);
    }, $orderData['billing'], array_keys($orderData['billing']))),
    'tax_code'             => $invoiceMeta['tax_code'],
    'vat_number'           => $invoiceMeta['vat_number'],
    'invoice_type'         => $invoiceMeta['invoice_type'],
    'sdi_type'             => $invoiceMeta['sdi_type'],
    'choice_type'          => $invoiceMeta['choice_type'],
    'shipping_check'       => isset($shippingCheck) ? $shippingCheck : '',
    'shipping'             => array_combine(array_keys($orderData['shipping']), array_map(function ($value, $key) {
        if ($key === 'state') {
            return $value;
        }

        return \WcElectronInvoice\Functions\plainTextFromHtml($value);
    }, $orderData['shipping'], array_keys($orderData['shipping']))),
    'payment_method'       => $orderData['payment_method'],
    'payment_method_title' => $orderData['payment_method_title'],
    'customer_user_agent'  => $orderData['customer_user_agent'],
    'created_via'          => $orderData['created_via'],
    'customer_note'        => $orderData['customer_note'],
    'date_completed'       => $orderData['date_completed'],
    'date_paid'            => $orderData['date_paid'],
    'items'                => $wc_el_inv_itemsData,
    'provider'             => $orderData['provider'],
    'provider_label'       => $orderData['provider_label'],
);

if (! empty($itemsDataTax)) {
    $wc_el_inv_data['items_tax'] = $itemsDataTax;
}

if (! empty($itemsDataShip)) {
    $wc_el_inv_data['items_shipping'] = $itemsDataShip;
}

if (! empty($itemsDataFee)) {
    $wc_el_inv_data['items_fee'] = $itemsDataFee;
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

// Sanitize
$wc_el_inv_args = array(
    'order_type'           => FILTER_UNSAFE_RAW,
    'order_provider'       => FILTER_UNSAFE_RAW,
    'id'                   => FILTER_VALIDATE_INT,
    'parent_id'            => FILTER_VALIDATE_INT,
    'status'               => FILTER_UNSAFE_RAW,
    'date_created'         => array(
        'date'          => FILTER_UNSAFE_RAW,
        'timezone_type' => FILTER_VALIDATE_INT,
        'timezone'      => FILTER_UNSAFE_RAW,
    ),
    'date_modified'        => array(
        'date'          => FILTER_UNSAFE_RAW,
        'timezone_type' => FILTER_VALIDATE_INT,
        'timezone'      => FILTER_UNSAFE_RAW,
    ),
    'discount_total'       => FILTER_UNSAFE_RAW,
    'discount_tax'         => FILTER_UNSAFE_RAW,
    'shipping_total'       => FILTER_UNSAFE_RAW,
    'shipping_tax'         => FILTER_UNSAFE_RAW,
    'cart_tax'             => FILTER_UNSAFE_RAW,
    'total'                => FILTER_UNSAFE_RAW,
    'total_tax'            => FILTER_UNSAFE_RAW,
    'amount'               => FILTER_UNSAFE_RAW,
    'customer_id'          => FILTER_VALIDATE_INT,
    'billing'              => array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    ),
    'tax_code'             => FILTER_UNSAFE_RAW,
    'vat_number'           => FILTER_UNSAFE_RAW,
    'invoice_type'         => FILTER_UNSAFE_RAW,
    'sdi_type'             => FILTER_UNSAFE_RAW,
    'choice_type'          => FILTER_UNSAFE_RAW,
    'shipping_check'       => FILTER_UNSAFE_RAW,
    'shipping'             => array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    ),
    'payment_method'       => FILTER_UNSAFE_RAW,
    'payment_method_title' => FILTER_UNSAFE_RAW,
    'customer_user_agent'  => FILTER_UNSAFE_RAW,
    'created_via'          => FILTER_UNSAFE_RAW,
    'customer_note'        => FILTER_UNSAFE_RAW,
    'date_completed'       => array(
        'date'          => FILTER_UNSAFE_RAW,
        'timezone_type' => FILTER_VALIDATE_INT,
        'timezone'      => FILTER_UNSAFE_RAW,
    ),
    'date_paid'            => array(
        'date'          => FILTER_UNSAFE_RAW,
        'timezone_type' => FILTER_VALIDATE_INT,
        'timezone'      => FILTER_UNSAFE_RAW,
    ),
    'items'                => array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    ),
    'provider'             => FILTER_UNSAFE_RAW,
    'provider_label'       => FILTER_UNSAFE_RAW,
    'currency'             => FILTER_UNSAFE_RAW,
    'currency_symbol'      => FILTER_UNSAFE_RAW,
);

if (! empty($itemsDataTax)) {
    $wc_el_inv_args['items_tax'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($itemsDataShip)) {
    $wc_el_inv_args['items_shipping'] = array(
        'filter' => array(FILTER_UNSAFE_RAW),
        'flags'  => FILTER_FORCE_ARRAY,
    );
}

if (! empty($itemsDataFee)) {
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

/**
 * Filter data and filter var
 *
 * @since 1.0.0
 */
$wc_el_inv_data = apply_filters('wc_el_inv-orders_json_data', $wc_el_inv_data);
$wc_el_inv_args = apply_filters('wc_el_inv-orders_json_args_filter_var', $wc_el_inv_args);

$wc_el_inv_data = filter_var_array($wc_el_inv_data, $wc_el_inv_args);

return (object)$wc_el_inv_data;
