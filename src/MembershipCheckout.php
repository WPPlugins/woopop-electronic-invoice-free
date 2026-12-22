<?php
/**
 * MembershipCheckout.php
 *
 * @since      7.1.0
 * @package    WcElectronInvoice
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

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Class MembershipCheckout
 *
 * The invoice fields that the forms of a membership plugin (Paid Memberships Pro, Paid Member Subscriptions) post
 * along with their own, read only from a request that carries a nonce of this plugin.
 *
 * Both plugins verify a nonce of their own before they process a checkout, but their nonce is theirs: a rename on
 * their side would turn a check that relies on it into one that always passes or always fails, without a word.
 * The form therefore prints a nonce of this plugin (nonceField()) next to the fields, and posted() reads the fields
 * only when it checks out.
 *
 * The check is made once per request, and the answer kept: a checkout that registers a new customer logs them in
 * before it saves the invoice fields, and the nonce of a guest no longer matches the logged-in user by then. The addon
 * asks for it first thing (see the addon bootstrap), before the checkout is processed.
 *
 * The same login has a second effect on the form. When the submission is refused after the customer was logged in
 * (a required field is missing), the form is printed again in the same request, with a fresh nonce. WordPress ties a
 * nonce to the user and to the session token of the login cookie, and it reads that token from $_COOKIE, which the
 * request has not got yet: the nonce would be made with an empty token while the browser sends the new cookie with the
 * next submission, so the second attempt would always fail the check and lose the invoice fields. followLogin() hands
 * the new cookie to the rest of the request, so the form is printed with the nonce the browser will be able to use.
 *
 * @since  7.1.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class MembershipCheckout
{
    /**
     * Nonce action of the Paid Memberships Pro checkout form.
     *
     * @since 7.1.0
     */
    const PMPRO = 'wc_el_inv_pmpro_checkout';

    /**
     * Nonce action of the order edit screen of Paid Memberships Pro (the invoice and credit note fields).
     *
     * @since 7.1.0
     */
    const PMPRO_ORDER = 'wc_el_inv_pmpro_order_edit';

    /**
     * Nonce action of the Paid Member Subscriptions forms.
     *
     * @since 7.1.0
     */
    const PMS = 'wc_el_inv_pms_checkout';

    /**
     * The fields the Paid Memberships Pro checkout posts that this plugin reads: its invoice fields, the billing
     * address in both of the names PMPro and this plugin use for it, and the level.
     *
     * @since 7.1.0
     */
    const PMPRO_FIELDS = [
        'billing_choice_type', 'billing_invoice_type', 'billing_sdi_type', 'billing_vat_number', 'billing_company',
        'billing_tax_code', 'billing_firstname', 'billing_lastname', 'billing_address1', 'billing_address2',
        'billing_city', 'billing_state', 'billing_postcode', 'billing_country', 'billing_phone', 'bfirstname',
        'blastname', 'baddress1', 'baddress2', 'bcity', 'bstate', 'bzipcode', 'bcountry', 'bphone', 'eucountry',
        'level', 'action',
    ];

    /**
     * The fields of the order edit screen of Paid Memberships Pro that this plugin reads: the invoice date and the
     * credit note number, date and sent status.
     *
     * @since 7.1.0
     */
    const PMPRO_ORDER_FIELDS = [
        'order_date_invoice', 'order_hours_invoice', 'order_minutes_invoice', 'refund_number_invoice',
        'refunded_date', 'refund_hours', 'refund_minutes', 'refund_invoice_sent',
    ];

    /**
     * The fields the Paid Member Subscriptions forms post that this plugin reads. `pms_choice_type` is the document
     * choice of the form; `pay_gate`, `discount_code`, `subscription_plans` and `recurring` tell whether the billing
     * details are collected at all (a free plan or a full discount has none), as Paid Member Subscriptions decides it.
     *
     * @since 7.1.0
     */
    const PMS_FIELDS = [
        'pms_billing_country', 'pms_vat_number', 'pms_invoice_type', 'pms_tax_code', 'pms_sdi_type', 'pms_choice_type',
        'billing_country', 'billing_choice_type', 'billing_invoice_type', 'billing_sdi_type', 'billing_company', 'action',
        'pay_gate', 'discount_code', 'subscription_plans', 'recurring',
    ];

    /**
     * Whether the request carries a valid nonce, per nonce action.
     *
     * @since 7.1.0
     *
     * @var array<string,bool>
     */
    private static $verdicts = [];

    /**
     * Print the hidden nonce field of a form.
     *
     * @since 7.1.0
     *
     * @param string $action One of the nonce actions of this class.
     *
     * @return void
     */
    public static function nonceField(string $action): void
    {
        wp_nonce_field($action, $action . '_nonce', false);
    }

    /**
     * The posted fields of a form that carries the nonce of this plugin, unslashed and sanitized, or an empty array
     * when the request is not a verified submission of that form.
     *
     * @since 7.1.0
     *
     * @param string   $action One of the nonce actions of this class.
     * @param string[] $keys   The fields to read; none only settles the verdict.
     *
     * @return array
     */
    public static function posted(string $action, array $keys = []): array
    {
        // The first call of the request settles the verdict and keeps it (see the class comment): a later call reads
        // the fields on that answer, because the logged-in customer no longer matches the nonce of the guest form.
        if (! array_key_exists($action, self::$verdicts)) {
            if (! isset($_POST[$action . '_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[$action . '_nonce'])), $action)) {
                self::$verdicts[$action] = false;

                return [];
            }

            self::$verdicts[$action] = true;
        }

        if (! self::$verdicts[$action]) {
            return [];
        }

        // The fields asked for, unslashed and sanitized where they are read (a list of values item by item, anything
        // else as text).
        $fields = [];
        foreach ($keys as $key) {
            if (! isset($_POST[$key])) {
                continue;
            }

            $fields[$key] = is_array($_POST[$key])
                ? map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field')
                : (is_scalar($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '');
        }

        if (self::PMPRO === $action && [] !== $keys) {
            $choice = $fields['billing_choice_type'] ?? (isset($_POST['billing_choice_type']) && is_scalar($_POST['billing_choice_type']) ? sanitize_text_field(wp_unslash($_POST['billing_choice_type'])) : '');
            if ('receipt' === $choice) {
                $fields = self::receiptFields($fields);
            }
        }

        return $fields;
    }

    /**
     * The posted fields of a Paid Memberships Pro receipt, as the classic checkout reads a receipt.
     *
     * The checkout script fills the VAT number, the recipient code and the tax code with placeholder values so that
     * the hidden fields validate, and leaves the customer type on what it was. A receipt has none of these: the type
     * is a private one and the four fields are empty, as InvoiceFields::process() does it. Only the keys that were
     * posted are changed: a key that is not there stays out.
     *
     * @since 7.2.2
     *
     * @param array $fields The sanitized posted fields.
     *
     * @return array
     */
    private static function receiptFields(array $fields): array
    {
        if (isset($fields['billing_invoice_type'])) {
            $fields['billing_invoice_type'] = 'private';
        }

        foreach (['billing_vat_number', 'billing_sdi_type', 'billing_tax_code', 'billing_company'] as $key) {
            if (isset($fields[$key])) {
                $fields[$key] = '';
            }
        }

        return $fields;
    }

    /**
     * From now on, let the new login cookie count for the rest of the request.
     *
     * Call it just before a membership plugin logs a new customer in during the checkout. wp_set_auth_cookie() only
     * sends the cookie: $_COOKIE keeps the request's own, so a nonce printed after the login is made for the new user
     * with an empty session token, and the one the browser submits next (with the cookie it just got) is checked
     * against the real token. Copying the cookie in makes the two agree. Nothing is read from the request here and no
     * check is skipped: the nonce is still bound to the user and to the session, only now to the right one.
     *
     * @since 7.2.0
     *
     * @return void
     */
    public static function followLogin(): void
    {
        add_action('set_logged_in_cookie', [self::class, 'adoptLoggedInCookie'], 10, 1);
    }

    /**
     * Put the login cookie that has just been set in $_COOKIE, so that the request sees the session it started.
     *
     * Hooked on set_logged_in_cookie by followLogin(). A login can set the cookie more than once in a request (PMPro
     * signs the customer in and then sets the cookie again): the browser keeps the last one, and so does this.
     *
     * @since 7.2.0
     *
     * @param mixed $loggedInCookie The cookie value WordPress is about to send.
     *
     * @return void
     */
    public static function adoptLoggedInCookie($loggedInCookie): void
    {
        if (is_string($loggedInCookie) && '' !== $loggedInCookie && defined('LOGGED_IN_COOKIE')) {
            $_COOKIE[LOGGED_IN_COOKIE] = $loggedInCookie;
        }
    }

    /**
     * Forget the answers kept for the running request.
     *
     * @since 7.1.0
     *
     * @return void
     */
    public static function reset(): void
    {
        self::$verdicts = [];
    }
}
