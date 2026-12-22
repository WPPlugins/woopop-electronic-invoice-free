<?php
/**
 * TaxCodePolicy.php
 *
 * @since      {$_SINCE}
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

namespace WcElectronInvoice\WooCommerce\Fields;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Integrations;

/**
 * The one place that decides what happens to the customer's tax code (codice fiscale) at checkout
 * in the shops whose invoice channel does not use it (the "managed" contexts: Peppol and KSeF).
 *
 * Until now every checkout path (classic, blocks, PMPro, Cozmos) took the field away in those
 * contexts with its own copy of the same condition. A private customer can now leave the code,
 * optional, so that it is printed on the PDF; the decision lives here and every path reads it.
 *
 * - Visible: a private customer sees the field (optional by default). Company, freelance and any
 *   other customer type never do, as before. The filter `wc_el_inv-tax_code_visible` can switch it
 *   off: the checkout then behaves exactly as it did before this class existed.
 * - Required: false by default; the filter `wc_el_inv-tax_code_required` turns it on. Never while
 *   the field is not visible (a required hidden field is what broke the PMPro form on 25/02/2026).
 * - Outside the managed contexts nothing here applies: the tax code keeps its own rules
 *   (FiscalFieldRules and the checkout classes), and the filters are not run.
 *
 * Context values passed to the filters: "peppol" or "ksef".
 *
 * State per country (#323). For a private customer the policy answers, per billing country, one of
 * three states: required, optional or hidden. The sequence is always the same, in every checkout
 * path (classic, blocks, PMPro, Cozmos):
 *   1. the starting value: the field is visible and optional unless the shop chose otherwise in Settings, Checkout
 *      tab (option "Tax code for private customers", see privateSetting()); the default is the one of the
 *      7.2.0 behaviour, so a shop that never saved the option sees no difference;
 *   2. the filters `wc_el_inv-tax_code_visible` and `wc_el_inv-tax_code_required`;
 *   3. the rule "never required where it is not shown", applied AFTER the filters: with the option
 *      "VAT number and tax code for non-EU customers" not on "show" the checkout does not show the
 *      field to a customer of a country outside the EU, so the code is hidden there and never required,
 *      whatever the filter says. The country comes only from what the customer posted (an empty one is
 *      not known, the rule does not apply): a guest and a logged in customer get the same answer.
 *
 * The filters have the last word over the option: they receive the value the option gives as first argument
 * (with the default option, `true` for visible and `false` for required, exactly as before the option existed).
 *
 * Contract of the filters. `wc_el_inv-tax_code_visible` and `wc_el_inv-tax_code_required` must depend
 * only on the context, the customer type and the country they receive: the answer for every country
 * the shop serves is worked out once, when the checkout page loads, and handed to the checkout scripts
 * (see stateMap()), so a change of country needs no round trip. Any other data (cart, user role, ...)
 * is read at page load; if it changes afterwards the server has the last word, because it works the
 * same answer out again with the country actually posted. `wc_el_inv-tax_code_visible` receives the
 * country as fourth argument (empty when the question is not about one country, see stripped()); a
 * callback that accepts three arguments keeps working.
 *
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class TaxCodePolicy
{
    const CONTEXT_PEPPOL  = 'peppol';
    const CONTEXT_KSEF    = 'ksef';
    const CONTEXT_DEFAULT = 'default';

    /**
     * JS/PHP mode of the tax code for a private customer.
     *
     * - default:  not a managed context, the tax code keeps its previous rules.
     * - hidden:   managed context, the field is not shown (filter `wc_el_inv-tax_code_visible` false).
     * - optional: managed context, the field is shown and not required.
     * - required: managed context, the field is shown and required.
     */
    const MODE_DEFAULT  = 'default';
    const MODE_HIDDEN   = 'hidden';
    const MODE_OPTIONAL = 'optional';
    const MODE_REQUIRED = 'required';

    /**
     * Choices of the option "Tax code for private customers" (Settings, Checkout tab), shown in Peppol and KSeF
     * shops only. They give the starting value of visible and required to the filters, for a private customer.
     *
     * - optional:    shown, not required (the default, the behaviour of 7.2.0).
     * - hidden:      not shown in any country (same as the filter `wc_el_inv-tax_code_visible` returning false).
     * - required:    required in every country where the checkout shows the field.
     * - required_eu: required in the countries of the European Union.
     * - required_it: required in Italy only.
     */
    const SETTING_KEY         = 'tax_code_private';
    const SETTING_OPTIONAL    = 'optional';
    const SETTING_HIDDEN      = 'hidden';
    const SETTING_REQUIRED    = 'required';
    const SETTING_REQUIRED_EU = 'required_eu';
    const SETTING_REQUIRED_IT = 'required_it';

    /**
     * Result of validate().
     */
    const VALID     = '';
    const REQUIRED  = 'required';
    const INVALID   = 'invalid';
    const TOO_SHORT = 'too_short';

    /**
     * Minimum length of a tax code outside Italy, counted on the normalized value (normalize()). A guard
     * against typos: it applies when the field is filled, whether it is required or optional. Italy has the
     * codice fiscale format check instead. The one definition: the server (validate()) and the checkout
     * scripts (`tax_code_min_length`) both read it from here.
     */
    const MIN_LENGTH = 6;

    /**
     * User meta keys of the fields that businessFieldSavedToProfile() decides.
     */
    const PROFILE_VAT_NUMBER     = 'billing_vat_number';
    const PROFILE_RECIPIENT_CODE = 'billing_sdi_type';

    /**
     * Context of the shop: "peppol", "ksef" or "default" (any other one).
     *
     * @return string
     */
    public static function context(): string
    {
        if (Integrations::isPeppolContext()) {
            return self::CONTEXT_PEPPOL;
        }

        if (Integrations::isKsefContext()) {
            return self::CONTEXT_KSEF;
        }

        return self::CONTEXT_DEFAULT;
    }

    /**
     * Whether the shop is in a context where the tax code is managed here (Peppol or KSeF).
     *
     * @return bool
     */
    public static function isManagedContext(): bool
    {
        return self::CONTEXT_DEFAULT !== self::context();
    }

    /**
     * Whether the tax code field is shown to a customer of this type in a managed context.
     *
     * Only a private customer can see it. For a private customer the default is true and the filter
     * `wc_el_inv-tax_code_visible` can turn it off. Outside the managed contexts it returns false:
     * the field is not "visible because of this policy" there, the previous rules apply.
     *
     * Filter `wc_el_inv-tax_code_visible(bool $visible, string $context, string $customerType,
     * string $country)`, run for private customers only: $visible is true by default (false when the option
     * "Tax code for private customers" is on "Not shown"), $context is
     * "peppol" or "ksef", $customerType is "private", $country is the billing country (ISO 3166-1
     * alpha-2, upper case) or an empty string when the question is not about one country. Return false
     * to keep the field away (the checkout then behaves exactly as before the field could be shown).
     * This is the filter's own answer: the option for customers outside the EU is applied by state().
     *
     * @param string $customerType Customer type (private, company, freelance or custom).
     * @param string $country      Billing country, empty when not known or not relevant.
     *
     * @return bool
     */
    public static function visible(string $customerType = 'private', string $country = ''): bool
    {
        $context = self::context();
        if (self::CONTEXT_DEFAULT === $context || 'private' !== $customerType) {
            return false;
        }

        return (bool)apply_filters(
            'wc_el_inv-tax_code_visible',
            self::SETTING_HIDDEN !== self::privateSetting(),
            $context,
            $customerType,
            self::normalizeCountry($country)
        );
    }

    /**
     * Whether the checkout must take the tax code away (field, posted value, saved value) for a
     * customer of this type: a managed context where the field is not visible.
     *
     * This replaces the old "Peppol or KSeF" condition scattered over the checkout paths. When the
     * filter turns the field off, it is true for every customer type, which is exactly the old
     * behaviour.
     *
     * @param string $customerType Customer type, "private" when it is not known yet.
     *
     * @return bool
     */
    public static function stripped(string $customerType = 'private'): bool
    {
        return self::isManagedContext() && ! self::visible($customerType);
    }

    /**
     * Whether the tax code must be filled in by this customer.
     *
     * Always false when the field is not shown to this customer: filter `wc_el_inv-tax_code_visible`
     * false, or a country outside the EU while the shop does not show the fields there (see state()).
     * Otherwise the filter decides, false by default.
     *
     * Filter `wc_el_inv-tax_code_required(bool $required, string $context, string $customerType,
     * string $country)`: $required is false by default, $context is "peppol" or "ksef",
     * $customerType is "private", $country is the billing country (ISO 3166-1 alpha-2, upper
     * case, empty when not known yet). Return true to make the checkout ask for the tax code. $required is
     * what the option "Tax code for private customers" gives for that country (false by default).
     *
     * @param string $country      Billing country, empty when not known yet.
     * @param string $customerType Customer type.
     *
     * @return bool
     */
    public static function required(string $country = '', string $customerType = 'private'): bool
    {
        return self::MODE_REQUIRED === self::state($country, $customerType);
    }

    /**
     * What a customer of this type and country sees of the tax code. The one answer every checkout path
     * and the scripts rely on (see the class description for the sequence).
     *
     * @param string $country      Billing country, empty when not known yet.
     * @param string $customerType Customer type.
     *
     * @return string MODE_DEFAULT outside the managed contexts, otherwise MODE_HIDDEN, MODE_OPTIONAL or
     *                MODE_REQUIRED.
     */
    public static function state(string $country = '', string $customerType = 'private'): string
    {
        if (! self::isManagedContext()) {
            return self::MODE_DEFAULT;
        }

        $country = self::normalizeCountry($country);
        if (! self::visible($customerType, $country)) {
            return self::MODE_HIDDEN;
        }

        $required = self::requiredByFilter($country, $customerType);

        // Never required where it is not shown: after the filters, so that no filter can undo it.
        if (self::hiddenInCountry($country)) {
            return self::MODE_HIDDEN;
        }

        return $required ? self::MODE_REQUIRED : self::MODE_OPTIONAL;
    }

    /**
     * Whether the checkout does not show the tax code to a customer of this country: the option "VAT
     * number and tax code for non-EU customers" is not on "show" (it is "hide" by default) and the
     * country is outside the EU. Same list of EU countries and same test as the checkout scripts. An
     * empty country is not known: the rule does not apply.
     *
     * @param string $country Billing country.
     *
     * @return bool
     */
    public static function hiddenInCountry(string $country): bool
    {
        $country = self::normalizeCountry($country);
        if ('' === $country || 'show' === OptionPage::init()->getOptions('hide_outside_ue')) {
            return false;
        }

        return ! in_array($country, GeneralFields::getEuCountries(), true);
    }

    /**
     * Mode of the tax code for a private customer, as the checkout scripts read it from `tax_code_mode`
     * (the value for the default country of the page, see InvoiceFields::taxCodeCountryForScripts()).
     *
     * It keeps the meaning it had before the state per country: hidden only when the filter keeps the
     * field away, and the option for customers outside the EU is not applied. The scripts treat anything
     * but "optional" as "required" in the Italian branch, so a hidden answer for a shop country outside the
     * EU would turn the field required for an Italian customer. The state for every country, with that
     * option applied, is in state() and stateMap().
     *
     * @param string $country Billing country, empty when not known yet.
     *
     * @return string One of the MODE_* constants.
     */
    public static function mode(string $country = ''): string
    {
        if (! self::isManagedContext()) {
            return self::MODE_DEFAULT;
        }

        $country = self::normalizeCountry($country);
        if (! self::visible('private', $country)) {
            return self::MODE_HIDDEN;
        }

        return self::requiredByFilter($country, 'private') ? self::MODE_REQUIRED : self::MODE_OPTIONAL;
    }

    /**
     * The state of a private customer for each country, ready to be handed to the checkout scripts.
     *
     * Shape: `['default' => state, 'required' => [country, ...], 'hidden' => [country, ...]]`. A country
     * in neither list is optional; `default` is the state when the country is not known yet (empty).
     * Empty outside the managed contexts, where nothing applies.
     *
     * @param string[] $countries Countries to work out (the ones the shop serves).
     *
     * @return array
     */
    public static function stateMap(array $countries): array
    {
        if (! self::isManagedContext()) {
            return [];
        }

        $map = ['default' => self::state('', 'private'), 'required' => [], 'hidden' => []];
        foreach ($countries as $country) {
            $country = self::normalizeCountry((string)$country);
            if ('' === $country) {
                continue;
            }

            $state = self::state($country, 'private');
            if (self::MODE_REQUIRED === $state) {
                $map['required'][] = $country;
            } elseif (self::MODE_HIDDEN === $state) {
                $map['hidden'][] = $country;
            }
        }

        return $map;
    }

    /**
     * The option "Tax code for private customers" as one of the SETTING_* constants: any value that is not one of
     * the five choices (never saved, empty, a stale import) is the default, SETTING_OPTIONAL. Nothing is written.
     *
     * @return string
     */
    public static function privateSetting(): string
    {
        return self::sanitizeSetting(OptionPage::init()->getOptions(self::SETTING_KEY));
    }

    /**
     * Keep a value of the option "Tax code for private customers" only if it is one of the five choices.
     *
     * @param mixed $value Stored or posted value.
     *
     * @return string One of the SETTING_* constants, SETTING_OPTIONAL when the value is not a choice.
     */
    public static function sanitizeSetting($value): string
    {
        $value = is_string($value) ? $value : '';

        return in_array($value, self::settingChoices(), true) ? $value : self::SETTING_OPTIONAL;
    }

    /**
     * The five choices of the option "Tax code for private customers", default first.
     *
     * @return string[]
     */
    public static function settingChoices(): array
    {
        return [
            self::SETTING_OPTIONAL,
            self::SETTING_HIDDEN,
            self::SETTING_REQUIRED,
            self::SETTING_REQUIRED_EU,
            self::SETTING_REQUIRED_IT,
        ];
    }

    /**
     * Whether the option "Tax code for private customers" requires the tax code in this country: the starting
     * value of the filter `wc_el_inv-tax_code_required`. A country that is not known yet (empty) is required
     * only by "required in all countries"; the EU list is the one of hiddenInCountry().
     *
     * @param string $country Billing country, upper case.
     *
     * @return bool
     */
    private static function requiredBySetting(string $country): bool
    {
        switch (self::privateSetting()) {
            case self::SETTING_REQUIRED:
                return true;
            case self::SETTING_REQUIRED_EU:
                return '' !== $country && in_array($country, GeneralFields::getEuCountries(), true);
            case self::SETTING_REQUIRED_IT:
                return 'IT' === $country;
            default:
                return false;
        }
    }

    /**
     * The answer of the filter `wc_el_inv-tax_code_required` for a customer that sees the field. The filter
     * starts from what the option "Tax code for private customers" gives for the country.
     *
     * @param string $country      Billing country, upper case.
     * @param string $customerType Customer type.
     *
     * @return bool
     */
    private static function requiredByFilter(string $country, string $customerType): bool
    {
        return (bool)apply_filters(
            'wc_el_inv-tax_code_required',
            self::requiredBySetting($country),
            self::context(),
            $customerType,
            $country
        );
    }

    /**
     * @param string $country
     *
     * @return string Upper case, trimmed.
     */
    private static function normalizeCountry(string $country): string
    {
        return strtoupper(trim($country));
    }

    /**
     * Server-side check of the tax code a customer posted, for a managed context.
     *
     * - Not visible: nothing to check (the value is dropped by the caller).
     * - A receipt is never checked.
     * - Empty: an error only if the tax code is required.
     * - Filled: for an Italian customer the codice fiscale format; for any other country at least
     *   MIN_LENGTH letters or digits (no format check, tax codes differ by country), required or not.
     *
     * @param string $taxCode      The posted value.
     * @param string $country      Billing country.
     * @param string $customerType Customer type.
     * @param string $choiceType   Chosen document type (receipt, invoice) if any.
     * @param string $regexCF      Pattern of the Italian codice fiscale.
     *
     * @return string VALID, REQUIRED, INVALID or TOO_SHORT.
     */
    public static function validate(
        string $taxCode,
        string $country,
        string $customerType,
        string $choiceType,
        string $regexCF
    ): string {
        if (! self::visible($customerType, $country) || 'receipt' === $choiceType) {
            return self::VALID;
        }

        $taxCode = trim($taxCode);
        if ('' === $taxCode) {
            return self::required($country, $customerType) ? self::REQUIRED : self::VALID;
        }

        if ('IT' === strtoupper(trim($country))) {
            return preg_match($regexCF, $taxCode) ? self::VALID : self::INVALID;
        }

        return self::isTooShort($taxCode, $country) ? self::TOO_SHORT : self::VALID;
    }

    /**
     * The minimum length of a tax code outside Italy (see MIN_LENGTH), for the checkout scripts.
     *
     * @return int
     */
    public static function minLength(): int
    {
        return self::MIN_LENGTH;
    }

    /**
     * Whether a filled tax code is too short for a country other than Italy: fewer than MIN_LENGTH letters
     * or digits once normalized (so spaces and symbols do not count). An empty value is not "too short"
     * (it is valid unless the code is required), Italy has the format check, and a country where the
     * checkout does not show the field is never asked anything.
     *
     * @param string $taxCode The value as the customer typed it.
     * @param string $country Billing country.
     *
     * @return bool
     */
    public static function isTooShort(string $taxCode, string $country): bool
    {
        if ('' === trim($taxCode)) {
            return false;
        }

        $country = self::normalizeCountry($country);
        if ('IT' === $country || self::hiddenInCountry($country)) {
            return false;
        }

        $normalized = self::normalize($taxCode);
        $length     = function_exists('mb_strlen') ? mb_strlen($normalized, 'UTF-8') : strlen($normalized);

        return $length < self::MIN_LENGTH;
    }

    /**
     * Whether the tax code field is on screen for this customer at this checkout, decided the way the
     * checkout scripts decide it (#323, customer profile).
     *
     * - A receipt never shows it.
     * - Peppol and KSeF shops: state() decides (a private customer only, the filters, the option for
     *   customers outside the EU).
     * - Any other shop: a company or freelance customer does not see it when the tax code is disabled
     *   (option "Disable Fiscal Code": it never applies to a private customer); the classic checkout also
     *   hides it when no customer type is chosen and outside the EU when the option for those customers is
     *   not on "show". The block checkout of those shops shows it in both cases.
     *
     * @param string $customerType  Customer type posted (private, company, freelance or custom).
     * @param string $choiceType    Chosen document type (receipt, invoice) if any.
     * @param string $country       Billing country.
     * @param bool   $blockCheckout Whether the order comes from the block checkout.
     *
     * @return bool
     */
    public static function shownInCheckout(
        string $customerType,
        string $choiceType,
        string $country,
        bool $blockCheckout = false
    ): bool {
        if ('receipt' === $choiceType) {
            return false;
        }

        if (self::isManagedContext()) {
            return self::MODE_HIDDEN !== self::state($country, $customerType);
        }

        if (! $blockCheckout && ('' === $customerType || self::hiddenInCountry($country))) {
            return false;
        }

        return 'private' === $customerType || 'on' !== OptionPage::init()->getOptions('invoice_disable_cf');
    }

    /**
     * Whether the tax code of an order goes to the customer profile (user meta `billing_tax_code`).
     *
     * The profile follows the data of the last order, like the billing address, but only for the people
     * that own a tax code: the private and the freelance customer. The order is the fiscal source of
     * truth and keeps what it gets; this decides only the profile. A company, a receipt and a field that
     * is not on screen (see shownInCheckout()) leave the profile as it was, never reset by the empty
     * value of a hidden field. A field that is on screen and that the customer emptied on purpose is
     * saved empty.
     *
     * @param string $customerType  Customer type posted.
     * @param string $choiceType    Chosen document type, if any.
     * @param string $country       Billing country.
     * @param bool   $blockCheckout Whether the order comes from the block checkout.
     *
     * @return bool
     */
    public static function savedToProfile(
        string $customerType,
        string $choiceType,
        string $country,
        bool $blockCheckout = false
    ): bool {
        return 'company' !== $customerType
               && self::shownInCheckout($customerType, $choiceType, $country, $blockCheckout);
    }

    /**
     * Whether the VAT number or the recipient code of an order goes to the customer profile (user meta
     * `billing_vat_number` or `billing_sdi_type`), #330.
     *
     * The same ownership idea as the tax code (savedToProfile()), for the two fields that belong to the
     * business customers. The profile gets them only from a company or a freelance customer, never from a
     * private customer or a receipt, and never when the field is not on screen:
     * - VAT number: on screen unless the checkout hides it for the billing country (hiddenInCountry());
     * - recipient code: on screen only in a shop that is not Peppol or KSeF, with the option that disables
     *   the field off, and for an Italian billing country.
     * The order keeps what it gets, this decides only the profile. A field that is on screen and that the
     * customer emptied on purpose is saved empty by the caller, like the tax code. Any other field name is
     * not decided here and answers false.
     *
     * @param string $field        User meta key: `billing_vat_number` or `billing_sdi_type`.
     * @param string $customerType Customer type posted (private, company, freelance or custom).
     * @param string $choiceType   Chosen document type (receipt, invoice) if any.
     * @param string $country      Billing country.
     *
     * @return bool
     */
    public static function businessFieldSavedToProfile(
        string $field,
        string $customerType,
        string $choiceType,
        string $country
    ): bool {
        if (! in_array($customerType, ['company', 'freelance'], true) || 'receipt' === $choiceType) {
            return false;
        }

        if (self::PROFILE_VAT_NUMBER === $field) {
            return ! self::hiddenInCountry($country);
        }

        if (self::PROFILE_RECIPIENT_CODE === $field) {
            return 'IT' === self::normalizeCountry($country)
                   && ! self::isManagedContext()
                   && 'on' !== OptionPage::init()->getOptions('invoice_disable_pec_sdi');
        }

        return false;
    }

    /**
     * The tax code the checkout fills in for a logged in customer when it loads.
     *
     * The type saved in the profile decides: a company gets its VAT number (the tax code of a company is
     * its VAT number, the customer can change it), where the field is on screen for a company; anyone
     * else gets the tax code of the profile, as before.
     *
     * @param string $profileType    Customer type saved in the profile.
     * @param string $profileTaxCode Tax code saved in the profile.
     * @param string $profileVat     VAT number saved in the profile.
     *
     * @return string
     */
    public static function profilePrefill(string $profileType, string $profileTaxCode, string $profileVat): string
    {
        if ('company' === $profileType && self::shownInCheckout('company', '', '', true)) {
            return $profileVat;
        }

        return $profileTaxCode;
    }

    /**
     * The tax code as it goes to the API for a customer of a country other than Italy: upper
     * case, without spaces and without any character that is not a letter or a digit.
     *
     * @param string $taxCode
     *
     * @return string
     */
    public static function normalize(string $taxCode): string
    {
        $taxCode = (string)preg_replace('/[^\p{L}\p{N}]/u', '', $taxCode);

        return function_exists('mb_strtoupper') ? mb_strtoupper($taxCode, 'UTF-8') : strtoupper($taxCode);
    }

    /**
     * Last word on the tax code before it is sent to the API.
     *
     * Filter `wc_el_inv-tax_code_value(string $value, mixed $order)`: change the value or return
     * an empty string to send none. $order is the order (or refund) of the document, null when it
     * cannot be loaded.
     *
     * @param string $value The tax code ready to be sent ("" when none).
     * @param mixed  $order The order (or refund) of the document, or null when it cannot be loaded.
     *
     * @return string
     */
    public static function filterValue(string $value, $order = null): string
    {
        return (string)apply_filters('wc_el_inv-tax_code_value', $value, $order);
    }
}
