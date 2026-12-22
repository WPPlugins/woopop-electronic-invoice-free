<?php
/**
 * filters.php
 *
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

use POPxPMPro\Functions\Utils;
use WcElectronInvoice\WooCommerce\Fields\GeneralFields;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

//
//  array(
//      'filter'        => '',
//      'callback'      => '',
//      'priority'      => '',
//      'accepted_args' => '',
//  )
//

$wc_el_inv_filters = array(
    'inc' => array(
        'action' => array(
            /**
             * Save the invoice number
             */
            array(
                'filter'   => array('pmpro_added_order', 'pmpro_updated_order'),
                'callback' => function (\MemberOrder $order) {
                    if (empty($order->id)) {
                        return;
                    }

                    $orderId = (int) $order->id;
                    if (! \POPxPMPro\Functions\Utils::acquirePmproOrderProcessingLock($orderId, 'pmpro_order_persistence')) {
                        return;
                    }

                    try {
                        // The document request that is running, if any (verified by the export endpoint, see ExportRequest).
                        $currentFormat   = \WcElectronInvoice\Xml\ExportRequest::get('format');
                        $currentProvider = sanitize_key((string)\WcElectronInvoice\Xml\ExportRequest::get('provider'));
                        $currentOrderId  = (int)\WcElectronInvoice\Xml\ExportRequest::get('shop_order');
                        if (
                            in_array($currentFormat, array('xml', 'pdf'), true)
                            && 'pmpro' === $currentProvider
                            && $currentOrderId === $orderId
                        ) {
                            return;
                        }

                        $orderProvider = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($order->id, 'pmpro');
                        if (! $orderProvider instanceof POPxPMPro\Providers\Order) {
                            return;
                        }

                        // Re-read PMPro order status from DB to avoid stale status objects in hook payloads.
                        $freshPmproOrder = new \MemberOrder($order->id);
                        $currentStatus   = (string)($freshPmproOrder->status ?: $order->status);

                        if ('success' === $currentStatus) {
                            $invoiceMetaKeys = [
                                'billing_choice_type',
                                'billing_invoice_type',
                                'billing_sdi_type',
                                'billing_vat_number',
                                'billing_company',
                                'billing_tax_code',
                            ];
                            // What the checkout form posted, only from a submission that carries the nonce of this plugin.
                            $checkoutPosted = \WcElectronInvoice\MembershipCheckout::posted(\WcElectronInvoice\MembershipCheckout::PMPRO, \WcElectronInvoice\MembershipCheckout::PMPRO_FIELDS);
                            // What the order edit screen posted (invoice date, credit note), same rule.
                            $orderPosted = \WcElectronInvoice\MembershipCheckout::posted(\WcElectronInvoice\MembershipCheckout::PMPRO_ORDER, \WcElectronInvoice\MembershipCheckout::PMPRO_ORDER_FIELDS);

                            $resolveInvoiceMetaValue = static function (string $metaKey, bool $allowUserFallback = true) use ($order, $freshPmproOrder, $checkoutPosted) {
                                $postedValue = $checkoutPosted[$metaKey] ?? false;
                                if (is_string($postedValue)) {
                                    $postedValue = trim($postedValue);
                                }
                                if (! empty($postedValue)) {
                                    return sanitize_text_field($postedValue);
                                }

                                if ('billing_company' === $metaKey && isset($freshPmproOrder->billing->company)) {
                                    $company = trim((string)$freshPmproOrder->billing->company);
                                    if ('' !== $company) {
                                        return sanitize_text_field($company);
                                    }
                                }

                                $userID = (int)($order->user_id ?? 0);
                                if ($allowUserFallback && $userID > 0) {
                                    $userValue = get_user_meta($userID, $metaKey, true);
                                    if (is_string($userValue)) {
                                        $userValue = trim($userValue);
                                    }
                                    if ('' !== (string)$userValue) {
                                        return sanitize_text_field((string)$userValue);
                                    }
                                }

                                if ('billing_choice_type' === $metaKey) {
                                    return 'invoice';
                                }

                                return '';
                            };

                            foreach ($invoiceMetaKeys as $metaKey) {
                                // A private customer has no VAT number, company or SdI code: never complete them
                                // from the user's earlier company purchase (billing_invoice_type is resolved first).
                                if (
                                    'private' === get_pmpro_membership_order_meta($order->id, 'billing_invoice_type', true)
                                    && in_array($metaKey, ['billing_vat_number', 'billing_company', 'billing_sdi_type'], true)
                                ) {
                                    continue;
                                }

                                $currentValue = get_pmpro_membership_order_meta($order->id, $metaKey, true);
                                if (is_string($currentValue)) {
                                    $currentValue = trim($currentValue);
                                }
                                if ('' !== (string)$currentValue) {
                                    continue;
                                }

                                // The tax code of a private order comes from the checkout only: the one saved on the
                                // user may be the company's from an earlier purchase. The tax code of a company order
                                // comes from the checkout only too: the one saved on the user is a person's.
                                $orderInvoiceType = get_pmpro_membership_order_meta($order->id, 'billing_invoice_type', true);

                                // Peppol and KSeF: only a private customer can own a tax code, so no other type gets one
                                // from the user (an order with no type is read as private by the document) (#362).
                                if ('billing_tax_code' === $metaKey && \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::stripped((string)($orderInvoiceType ?: 'private'))) {
                                    continue;
                                }

                                $isTaxCodeOfPerson = 'billing_tax_code' === $metaKey && in_array($orderInvoiceType, ['private', 'company'], true);
                                $resolvedValue     = $resolveInvoiceMetaValue($metaKey, ! $isTaxCodeOfPerson);
                                if ('' === $resolvedValue) {
                                    continue;
                                }

                                update_pmpro_membership_order_meta($order->id, $metaKey, $resolvedValue);

                                // The VAT number and the recipient code fill an empty profile only for a company or freelance
                                // customer who sees the field (#330); the order above is completed as before.
                                $isBusinessField = in_array($metaKey, [\WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::PROFILE_VAT_NUMBER, \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::PROFILE_RECIPIENT_CODE], true);
                                if (
                                    (int)($order->user_id ?? 0) > 0
                                    && ! ('billing_tax_code' === $metaKey && 'company' === $orderInvoiceType)
                                    && (! $isBusinessField || \WcElectronInvoice\WooCommerce\Fields\TaxCodePolicy::businessFieldSavedToProfile(
                                        $metaKey,
                                        (string)$orderInvoiceType,
                                        (string)get_pmpro_membership_order_meta($order->id, 'billing_choice_type', true),
                                        (string)($checkoutPosted['bcountry'] ?? $checkoutPosted['billing_country'] ?? $freshPmproOrder->billing->country ?? '')
                                    ))
                                    && '' === (string)get_user_meta((int)$order->user_id, $metaKey, true)
                                ) {
                                    update_user_meta((int)$order->user_id, $metaKey, $resolvedValue);
                                }
                            }

                            Utils::pmProClearCompanyDataOnPrivateOrder((int) $order->id);

                            $existingInvoiceDate = $orderProvider->get_meta('order_date_invoice', true) ?: '';
                            $postedInvoiceDate   = null;

                        // Respect a manually provided invoice date when saving the order.
                        if (isset($orderPosted['order_date_invoice'], $orderPosted['order_hours_invoice'], $orderPosted['order_minutes_invoice'])) {
                            $rawInvoiceDate   = (string)$orderPosted['order_date_invoice'];
                            $rawInvoiceHours  = (string)$orderPosted['order_hours_invoice'];
                            $rawInvoiceMinute = (string)$orderPosted['order_minutes_invoice'];

                            if ('' !== $rawInvoiceDate && '' !== $rawInvoiceHours && '' !== $rawInvoiceMinute) {
                                $invoiceHours   = max(0, min(23, (int)$rawInvoiceHours));
                                $invoiceMinutes = max(0, min(59, (int)$rawInvoiceMinute));
                                $invoiceString  = sprintf('%s %02d:%02d', $rawInvoiceDate, $invoiceHours,
                                    $invoiceMinutes);

                                try {
                                    $postedInvoiceDate = (new \DateTime($invoiceString))->format('Y-m-d H:i:s');
                                } catch (\Exception $exception) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
                                    // Ignore invalid date formats.
                                }
                            }
                        }

                            $existingNumber = $orderProvider->get_meta('order_number_invoice', true);

                            if ($postedInvoiceDate && $existingInvoiceDate !== $postedInvoiceDate) {
                                update_pmpro_membership_order_meta($order->id, 'order_date_invoice',
                                    $postedInvoiceDate);
                            } elseif (Utils::pmProNeedsInvoiceDate($existingInvoiceDate, $existingNumber)) {
                                update_pmpro_membership_order_meta($order->id, 'order_date_invoice',
                                    current_time('mysql'));
                            }

                            $invoiceNumber = $orderProvider->get_meta('order_number_invoice', true) ?: null;
                            if (empty($invoiceNumber)) {
                                $numerationType = $orderProvider->get_billing_choice_type() ?: 'invoice';
                                $number         = \WcElectronInvoice\Functions\getNextInvoiceNumber("number_next_{$numerationType}");

                                // Set invoice number and formatted invoice number.
                                if ($number) {
                                    $orderProvider->update_meta('order_number_invoice', $number);
                                    \WcElectronInvoice\Functions\setFormattedInvoiceNumber($orderProvider,
                                        $numerationType);
                                }
                            }

                            \WcElectronInvoice\Xml\CreateXml::createXMLOnProviderOrderCompleted($order->id, 'pmpro');

                            return;
                        }

                        if ('refunded' === $currentStatus) {
                            // Use the dedicated PMPro credit note helper.
                            // It will:
                            // - check that the original invoice was issued
                            // - use the correct credit_note / credit_note_receipt series
                            // - save deterministic refund date
                            // - generate the credit note XML
                            Utils::pmProGenerateCreditNote($order->id, 'pmpro');

                            // Save editable credit note fields from POST (if provided)
                            $orderProvider = \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder($order->id, 'pmpro');
                            if ($orderProvider instanceof \POPxPMPro\Providers\Order) {
                                // Credit note number
                                // What the order edit screen posted for the credit note, only with the nonce of this plugin.
                                $orderPosted        = \WcElectronInvoice\MembershipCheckout::posted(\WcElectronInvoice\MembershipCheckout::PMPRO_ORDER, \WcElectronInvoice\MembershipCheckout::PMPRO_ORDER_FIELDS);
                                $postedRefundNumber = $orderPosted['refund_number_invoice'] ?? false;
                                if (is_string($postedRefundNumber) && '' !== trim($postedRefundNumber)) {
                                    $orderProvider->update_meta("refund_number_invoice-{$order->id}", sanitize_text_field($postedRefundNumber));
                                }

                                // Credit note date
                                if (isset($orderPosted['refunded_date'], $orderPosted['refund_hours'], $orderPosted['refund_minutes'])) {
                                    $rawRefundDate    = (string)$orderPosted['refunded_date'];
                                    $rawRefundHours   = (string)$orderPosted['refund_hours'];
                                    $rawRefundMinutes = (string)$orderPosted['refund_minutes'];

                                    if ('' !== $rawRefundDate && '' !== $rawRefundHours && '' !== $rawRefundMinutes) {
                                        $refundHours   = max(0, min(23, (int)$rawRefundHours));
                                        $refundMinutes = max(0, min(59, (int)$rawRefundMinutes));
                                        $refundString  = sprintf('%s %02d:%02d', $rawRefundDate, $refundHours, $refundMinutes);

                                        try {
                                            $refundDateFormatted = (new \DateTime($refundString))->format('Y-m-d H:i:s');
                                            $orderProvider->update_meta('refunded_date', $refundDateFormatted);
                                        } catch (\Exception $exception) {
                                            // Ignore invalid date formats.
                                        }
                                    }
                                }

                                // Credit note sent status
                                $postedRefundSent = $orderPosted['refund_invoice_sent'] ?? false;
                                if (is_string($postedRefundSent)) {
                                    $orderProvider->update_meta('refund_invoice_sent', sanitize_text_field($postedRefundSent));
                                }

                                return;
                            }
                        }
                    } finally {
                        \POPxPMPro\Functions\Utils::releasePmproOrderProcessingLock($orderId, 'pmpro_order_persistence');
                    }
                },
                'priority' => 100,
            ),

            /**
             * PMPro saves the checkout fields on the order in pmpro_after_checkout (priority 10), after
             * pmpro_added_order: clear the company fields it carried for a private customer.
             */
            array(
                'filter'        => 'pmpro_after_checkout',
                'callback'      => function ($userId, $order) {
                    if (is_object($order) && ! empty($order->id)) {
                        Utils::pmProClearCompanyDataOnPrivateOrder((int) $order->id);
                    }
                },
                'priority'      => 20,
                'accepted_args' => 2,
            ),

            /**
             * New renewal order
             */
            array(
                'filter'   => 'pmpro_subscription_payment_completed',
                'callback' => function ( $order ) {
                    $debugTag = 'POP_PMPRO_RENEWAL_DEBUG';

                    if ( ! $order->id ) {
                        \WcElectronInvoice\Functions\log( "{$debugTag} callback invoked with empty order id" );
                        return;
                    }

                    \WcElectronInvoice\Functions\log(
                        sprintf(
                            '%s callback start order_id=%d subscription_transaction_id=%s total=%s subtotal=%s tax=%s',
                            $debugTag,
                            (int) $order->id,
                            (string) ( $order->subscription_transaction_id ?? '' ),
                            (string) ( $order->total ?? '' ),
                            (string) ( $order->subtotal ?? '' ),
                            (string) ( $order->tax ?? '' )
                        )
                    );

                    $isPeppolContext = \WcElectronInvoice\Integrations::isPeppolContext();

                    global $wpdb;

                    // Data to sync on renewal
                    $meta_keys_group1 = [ 'billing_address1', 'billing_address2', 'billing_city', 'billing_postcode', 'billing_country', 'billing_state' ];
                    $meta_keys_group2 = [ 'billing_choice_type', 'billing_invoice_type', 'billing_sdi_type', 'billing_vat_number', 'billing_company', 'billing_tax_code' ];

                    // Try to fetch previous order for this subscription (may provide missing data)
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- querying a third-party plugin's own custom table (not a WP core table with object-cache support); already fully parameterized via $wpdb->prepare()
                    $previous_order_id = $wpdb->get_var( $wpdb->prepare( "
		            SELECT id FROM {$wpdb->pmpro_membership_orders}
		            WHERE subscription_transaction_id = %s
		              AND id <> %d
		            ORDER BY id DESC
		            LIMIT 1
		        ", $order->subscription_transaction_id, $order->id ) );
                    $previous_order   = $previous_order_id ? \WcElectronInvoice\Providers\OrderQuery::instance()->getProviderOrder( $previous_order_id, 'pmpro' ) : null;

                    // Helper to pick the best available value: current order (if already set), user meta, previous order meta
                    $pick_value = function ( $meta_key, $order_prop = null ) use ( $order, $previous_order, $previous_order_id ) {
                        $current = '';
                        if ( $order_prop && isset( $order->billing->$order_prop ) ) {
                            $current = $order->billing->$order_prop;
                        } else {
                            $current = get_pmpro_membership_order_meta( $order->id, $meta_key, true );
                        }

                        if ( ! empty( $current ) ) {
                            return $current;
                        }

                        // A private renewal never completes company data from the user profile (it may come from an
                        // earlier company purchase): only from the previous order below. The tax code never comes from
                        // the profile, for any customer type (#363): the order decides, then the previous order.
                        $skip_user_value = 'billing_tax_code' === $meta_key
                            || ( in_array( $meta_key, [ 'billing_vat_number', 'billing_company', 'billing_sdi_type' ], true )
                                && 'private' === get_pmpro_membership_order_meta( $order->id, 'billing_invoice_type', true ) );

                        $user_value = ( ! $skip_user_value && $order->user_id ) ? get_user_meta( $order->user_id, $meta_key, true ) : '';
                        if ( ! empty( $user_value ) ) {
                            return $user_value;
                        }

                        if ( $previous_order_id ) {
                            // Prefer explicit meta; fallback to billing property if available
                            $prev = get_pmpro_membership_order_meta( $previous_order_id, $meta_key, true );
                            if ( empty( $prev ) && $previous_order && $order_prop && isset( $previous_order->billing->$order_prop ) ) {
                                $prev = $previous_order->billing->$order_prop;
                            }

                            if ( ! empty( $prev ) ) {
                                return $prev;
                            }
                        }

                        return '';
                    };

                    // Sync address data (fill blanks from user meta or previous order)
                    $billing_changed = false;
                    if ( ! isset( $order->billing ) ) {
                        $order->billing = new stdClass();
                    }

                    foreach ( $meta_keys_group1 as $meta_key ) {
                        $order_prop_name = str_replace( 'billing_', '', $meta_key );
                        $best_value      = $pick_value( $meta_key, $order_prop_name );

                        if ( $best_value !== '' && ( ! isset( $order->billing->$order_prop_name ) || $order->billing->$order_prop_name !== $best_value ) ) {
                            $order->billing->$order_prop_name = $best_value;
                            $billing_changed                 = true;
                        }
                    }

                    if ( $billing_changed ) {
                        $order->saveOrder();
                        \WcElectronInvoice\Functions\log(
                            sprintf( '%s order billing synced and saved order_id=%d', $debugTag, (int) $order->id )
                        );
                    }

                    // Sync fiscal extras (invoice type, VAT, CF, etc.)
                    foreach ( $meta_keys_group2 as $meta_key ) {
                        $current_order_value = get_pmpro_membership_order_meta( $order->id, $meta_key, true );
                        $best_value          = $pick_value( $meta_key );

                        if ( $best_value !== '' && $current_order_value !== $best_value ) {
                            update_pmpro_membership_order_meta( $order->id, $meta_key, $best_value );
                        }
                    }

                    $renewalInvoiceType = get_pmpro_membership_order_meta( $order->id, 'billing_invoice_type', true ) ?: '';
                    if ( $isPeppolContext && 'private' === $renewalInvoiceType ) {
                        update_pmpro_membership_order_meta( $order->id, 'billing_company', '' );
                        if ( $order->user_id ) {
                            update_user_meta( $order->user_id, 'billing_company', '' );
                        }
                    }

                    // Maybe calculate fees/taxes
                    $enable_tax_calculation = get_option( 'pop_pmpro_enable_tax_calculation' );
                    if ( $enable_tax_calculation ) {
                        \WcElectronInvoice\Functions\log(
                            sprintf( '%s renewal tax calculation enabled order_id=%d', $debugTag, (int) $order->id )
                        );
                        Utils::pmProAdjustRenewalTaxes( $order );
                    } else {
                        \WcElectronInvoice\Functions\log(
                            sprintf(
                                '%s renewal tax calculation disabled order_id=%d is_italian_shop=%s',
                                $debugTag,
                                (int) $order->id,
                                GeneralFields::isItalianShop() ? 'yes' : 'no'
                            )
                        );
                        if ( GeneralFields::isItalianShop() ) {
                            // todo calcolare a ritroso... Bollo se attivo... Rivalsa se libero professionista e se è attiva.
                            Utils::pmProSaveFeesRenewal( $order );
                        }
                    }

                    // Calculate natura / rif normativa
                    $country             = $order->billing->country ?: false;
                    $vatNumber           = get_pmpro_membership_order_meta( $order->id, 'billing_vat_number', true ) ?: '';
                    $customerInvoiceType = get_pmpro_membership_order_meta( $order->id, 'billing_invoice_type', true ) ?: '';
                    $maskedVat           = '';
                    if ( ! empty( $vatNumber ) ) {
                        $maskedVat = strlen( $vatNumber ) > 4 ? str_repeat( '*', max( 0, strlen( $vatNumber ) - 4 ) ) . substr( $vatNumber, -4 ) : '****';
                    }

                    \WcElectronInvoice\Functions\log(
                        sprintf(
                            '%s before natura/rif order_id=%d country=%s invoice_type=%s vat=%s',
                            $debugTag,
                            (int) $order->id,
                            (string) $country,
                            (string) $customerInvoiceType,
                            (string) $maskedVat
                        )
                    );

                    Utils::pmProSaveOrderNaturaRifNorm( $order, $country, $vatNumber, $customerInvoiceType );

                    \WcElectronInvoice\Functions\log(
                        sprintf(
                            '%s callback end order_id=%d total=%s subtotal=%s tax=%s',
                            $debugTag,
                            (int) $order->id,
                            (string) ( $order->total ?? '' ),
                            (string) ( $order->subtotal ?? '' ),
                            (string) ( $order->tax ?? '' )
                        )
                    );
                },
                'priority' => 10,
            ),
        ),
        'filter' => array(
            /**
             * The tax code the customer typed: the Italian format and, in Peppol and KSeF shops, the minimum length of
             * a code outside Italy (#323). After PMPro checks the required fields (priority 10): a refused checkout
             * already has its message. Only for the levels that show the invoice fields, and only from a submission
             * that carries the nonce of this plugin.
             */
            array(
                'filter'        => 'pmpro_checkout_order_creation_checks',
                'callback'      => function ( $okay ) {
                    if ( ! $okay || ! function_exists( 'pmpro_getLevelAtCheckout' ) ) {
                        return $okay;
                    }

                    $level = pmpro_getLevelAtCheckout();
                    if ( empty( $level->id ) || ! wc_el_inv_pmproCheckoutNeedsInvoiceFields( $level ) ) {
                        return $okay;
                    }

                    $posted = \WcElectronInvoice\MembershipCheckout::posted( \WcElectronInvoice\MembershipCheckout::PMPRO, \WcElectronInvoice\MembershipCheckout::PMPRO_FIELDS );
                    if ( empty( $posted ) ) {
                        return $okay;
                    }

                    $message = \WcElectronInvoice\WooCommerce\Fields\InvoiceFields::membershipTaxCodeError(
                        (string) ( $posted['billing_tax_code'] ?? '' ),
                        (string) ( $posted['bcountry'] ?? $posted['billing_country'] ?? '' ),
                        (string) ( $posted['billing_invoice_type'] ?? '' ),
                        (string) ( $posted['billing_choice_type'] ?? '' )
                    );
                    if ( '' === $message ) {
                        return $okay;
                    }

                    global $pmpro_error_fields;
                    $pmpro_error_fields   = (array) $pmpro_error_fields;
                    $pmpro_error_fields[] = 'billing_tax_code';
                    pmpro_setMessage( $message, 'pmpro_error' );

                    return false;
                },
                'priority'      => 12,
                'accepted_args' => 1,
            ),
            array(
                'filter'        => 'wc_el_inv-next_number_already_assigned',
                'callback'      => 'POPxPMPro\\Functions\\Utils::pmproNextNumberAlreadyAssigned',
                'priority'      => 20,
                'accepted_args' => 3,
            ),
            array(
                'filter'        => 'wc_el_inv-next_number_last_assigned_candidate_for_series',
                'callback'      => 'POPxPMPro\\Functions\\Utils::pmproLastAssignedCandidateForSeries',
                'priority'      => 20,
                'accepted_args' => 2,
            ),
            array(
                'filter'        => 'wc_el_inv-next_number_last_assigned_for_series',
                'callback'      => 'POPxPMPro\\Functions\\Utils::pmproLastAssignedNumberForSeries',
                'priority'      => 20,
                'accepted_args' => 3,
            ),
        ),
    ),
);

add_filter('wc_el_inv-filters', function ($filtersInc) use ($wc_el_inv_filters) {

    $filtersInc['inc']['action'] = array_merge($filtersInc['inc']['action'], $wc_el_inv_filters['inc']['action']);
    $filtersInc['inc']['filter'] = array_merge($filtersInc['inc']['filter'], $wc_el_inv_filters['inc']['filter']);

    return $filtersInc;
}, 10, 1);

return $wc_el_inv_filters;
