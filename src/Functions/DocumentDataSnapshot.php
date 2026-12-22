<?php
/**
 * DocumentDataSnapshot.php
 *
 * @since      7.2.0
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2026 POP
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

defined('ABSPATH') || die('Not allowed.');

/**
 * The data a WooCommerce order's invoice and credit note documents are built from, read
 * straight from the order (billing fields, fiscal meta, totals, the two admin-editable dates).
 *
 * The status is not part of it: an order that becomes refunded gets a credit note, but the
 * invoice already generated stays what it was.
 *
 * @param int $orderId
 *
 * @return array<string, mixed>
 */
function documentDataSnapshot(int $orderId): array
{
    $order = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($orderId, 'woocommerce');
    if (! $order) {
        return [];
    }

    $dateCompleted = $order->get_date_completed();
    // The admin "Invoice Date" fields (order_date_invoice / order_hours_invoice /
    // order_minutes_invoice, see InvoiceFields::saveOrderMetaBox()) have no seconds input, so
    // resaving the form unchanged rewrites the completed date to the minute: the seconds of a
    // date stored earlier are not a real change. WooCommerce's own order date field is not
    // rounded here because its admin input carries a hidden seconds field
    // (order_date_second) that round-trips exactly.
    $dateCompletedMinute = ($dateCompleted instanceof \WC_DateTime)
        ? (string) (intdiv((int) $dateCompleted->getTimestamp(), 60) * 60)
        : '';

    return [
        'billing_choice_type'  => (string) $order->get_billing_choice_type(),
        'invoice_type'         => (string) $order->get_invoice_type(),
        'sdi_type'             => (string) $order->get_sdi_type(),
        'vat_number'           => (string) $order->get_vat_number(),
        'company'              => (string) $order->get_billing_company(),
        'tax_code'             => (string) $order->get_billing_tax_code(),
        'first_name'           => (string) $order->get_billing_first_name(),
        'last_name'            => (string) $order->get_billing_last_name(),
        'address_1'            => (string) $order->get_billing_address_1(),
        'address_2'            => (string) $order->get_billing_address_2(),
        'city'                 => (string) $order->get_billing_city(),
        'state'                => (string) $order->get_billing_state(),
        'postcode'             => (string) $order->get_billing_postcode(),
        'country'              => (string) $order->get_billing_country(),
        'phone'                => (string) $order->get_billing_phone(),
        'order_number_invoice' => (string) $order->get_order_number_invoice(),
        'nature_rc'            => (string) $order->get_nature_rc(),
        'ref_norm_rc'          => (string) $order->get_ref_norm_rc(),
        'total'                => (string) $order->get_total(),
        'total_tax'            => (string) $order->get_total_tax(),
        'date_created'         => (string) $order->get_date_created(),
        'date_completed'       => $dateCompletedMinute,
    ];
}

/**
 * The document data baseline of every order remembered in the current request, by order id.
 *
 * A function-static array reached only through this accessor: the addon/for/pmpro equivalent
 * (Utils::$documentDataBaseline) can be a class property because it already has a class; this
 * file only holds procedural helpers (see requires.php), so the baseline needs a place to live
 * that two different functions can both reach.
 *
 * @return array<int, array<string, mixed>>
 */
function &wcDocumentDataBaselineStore(): array
{
    static $baseline = [];

    return $baseline;
}

/**
 * Remember the document data an order has right now, before the admin order screen saves it.
 *
 * Only the first call per order counts: it is the state the cached files were generated from.
 *
 * @param int $orderId
 *
 * @return void
 */
function rememberDocumentData(int $orderId): void
{
    if ($orderId < 1) {
        return;
    }

    $baseline = &wcDocumentDataBaselineStore();
    if (isset($baseline[$orderId])) {
        return;
    }

    $baseline[$orderId] = documentDataSnapshot($orderId);
}

/**
 * Whether the document data of an order is not what rememberDocumentData() saw.
 *
 * Answers true when nothing was remembered: with no baseline to compare, the cached files are
 * treated as stale, which is the safe side.
 *
 * @param int $orderId
 *
 * @return bool
 */
function documentDataChanged(int $orderId): bool
{
    $baseline = &wcDocumentDataBaselineStore();
    if (! isset($baseline[$orderId])) {
        return true;
    }

    $previous = $baseline[$orderId];
    unset($baseline[$orderId]);

    return $previous !== documentDataSnapshot($orderId);
}
