<?php
/**
 * FiscalFieldRules.php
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

/**
 * Which fiscal fields a customer must fill in, by country.
 *
 * One definition shared by the checkout field flags (inc/wc/billingFields.php and the
 * PMPro / Cozmos copies), the classic and block checkout validation and the PMPro mandatory
 * fields, so they cannot drift apart.
 *
 * The "VAT number for EU customers" option (invoice_required) only decides the
 * VAT number: the tax code (codice fiscale) is an Italian concept, so it is never required
 * for a customer outside Italy, whatever the option says.
 *
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class FiscalFieldRules
{
    /**
     * Whether the tax code can be required for a customer of this country.
     *
     * Only Italy (or a country that is not known yet, which keeps the previous behavior).
     *
     * @param string $country ISO 3166-1 alpha-2 billing country, empty when unknown.
     *
     * @return bool
     */
    public static function taxCodeCanBeRequired($country)
    {
        $country = (string)$country;

        return '' === $country || 'IT' === $country;
    }

    /**
     * Whether the VAT number is required for a customer.
     *
     * - Italy: always, for companies and freelancers.
     * - Other EU countries: when the option "make the fields required" is on.
     * - Outside the EU: never (extra-EU customers are never blocked by POP fiscal fields).
     * - Country not known yet: as before, for companies and freelancers.
     *
     * @param string $country        Billing country, empty when unknown.
     * @param bool   $isEuCountry    Whether the country is in the EU.
     * @param string $invoiceType    Customer type (private, company, freelance or custom).
     * @param bool   $optionRequired Whether the option "make the fields required" is on.
     *
     * @return bool
     */
    public static function vatNumberRequired($country, $isEuCountry, $invoiceType, $optionRequired)
    {
        if ('company' !== $invoiceType && 'freelance' !== $invoiceType) {
            return false;
        }

        $country = (string)$country;
        if ('' === $country || 'IT' === $country) {
            return true;
        }

        return (bool)$isEuCountry && (bool)$optionRequired;
    }

    /**
     * PMPro checkout: which POP fields the customer must fill in.
     *
     * The same flags drive the "required" mark shown in the form and the server-side check that
     * PMPro runs before creating the order, so what the browser asks for and what the server
     * enforces cannot drift apart. The rules are the ones of the WooCommerce checkout:
     * - Extra-EU customers and customers who chose a receipt are never blocked.
     * - Customer type: Italy (or a country not known yet) or the option "VAT number for EU customers".
     * - VAT number and tax code: see vatNumberRequired() and taxCodeCanBeRequired().
     * - PEC / SDI code: Italian companies and freelancers, unless the SDI field is disabled.
     * - Company name: companies.
     * - Peppol and KSeF contexts have no SDI code and no tax code, except for a private customer who
     *   asks for an invoice: the tax code is then required only when $taxCodeRequiredInContext says so
     *   (see TaxCodePolicy), in any country.
     *
     * @param string $country        Billing country, empty when unknown.
     * @param bool   $isEuCountry    Whether the country is in the EU.
     * @param string $invoiceType    Customer type (private, company, freelance or custom).
     * @param string $choiceType     Chosen document type (receipt, invoice) if any.
     * @param bool   $optionRequired Whether the option "VAT number for EU customers" is on.
     * @param string $disableTaxCode "on" when the tax code is disabled for companies and freelancers.
     * @param string $disablePecSdi  "on" when the PEC/SDI code is disabled.
     * @param bool   $isPeppolOrKsef Whether the checkout is a Peppol or KSeF one.
     * @param bool   $taxCodeRequiredInContext Peppol/KSeF only: whether TaxCodePolicy makes the tax code required.
     *
     * @return array Field id => whether it is required.
     */
    public static function pmproRequiredFields(
        $country,
        $isEuCountry,
        $invoiceType,
        $choiceType,
        $optionRequired,
        $disableTaxCode,
        $disablePecSdi,
        $isPeppolOrKsef,
        $taxCodeRequiredInContext = false
    ) {
        $country     = (string)$country;
        $invoiceType = (string)$invoiceType;
        $none        = [
            'billing_invoice_type' => false,
            'billing_vat_number'   => false,
            'billing_tax_code'     => false,
            'billing_sdi_type'     => false,
            'billing_company'      => false,
        ];

        // Peppol and KSeF: the only fiscal field a customer can be asked for is the tax code of a private
        // customer who wants an invoice. The flag comes from TaxCodePolicy::required(), which already applies the
        // country: never required where the checkout does not show the field (#323).
        $contextTaxCode = (bool)$isPeppolOrKsef
                          && (bool)$taxCodeRequiredInContext
                          && 'private' === $invoiceType
                          && 'receipt' !== (string)$choiceType;

        if (('' !== $country && ! $isEuCountry) || 'receipt' === (string)$choiceType) {
            $none['billing_tax_code'] = $contextTaxCode;

            return $none;
        }

        $isBusiness = 'company' === $invoiceType || 'freelance' === $invoiceType;

        $required = [
            'billing_invoice_type' => (bool)$optionRequired || '' === $country || 'IT' === $country,
            'billing_vat_number'   => self::vatNumberRequired($country, $isEuCountry, $invoiceType, $optionRequired),
            'billing_tax_code'     => self::taxCodeCanBeRequired($country)
                                      && ! ('on' === (string)$disableTaxCode && 'private' !== $invoiceType),
            'billing_sdi_type'     => $isBusiness && 'IT' === $country && 'on' !== (string)$disablePecSdi,
            'billing_company'      => 'company' === $invoiceType,
        ];

        if ($isPeppolOrKsef) {
            $required['billing_tax_code'] = $contextTaxCode;
            $required['billing_sdi_type'] = false;
        }

        return $required;
    }

    /**
     * Block checkout: the POP fields that were left empty and must be filled in.
     *
     * @param array       $allFields        Ids of all the POP billing fields.
     * @param array       $additionalFields Values submitted with the block checkout.
     * @param string|null $choiceType       Chosen document type (receipt, invoice) if any.
     * @param string      $invoiceType      Customer type.
     * @param string      $country          Billing country.
     * @param string      $disableTaxCode   "on" when the tax code is disabled for companies and freelancers.
     * @param string      $disablePecSdi    "on" when the PEC/SDI code is disabled.
     * @param bool        $isPeppolOrKsef   Whether the checkout is a Peppol or KSeF one (no tax code).
     *
     * @return array Field id => submitted value, for each missing field.
     */
    public static function missingBlockFields(
        array $allFields,
        array $additionalFields,
        $choiceType,
        $invoiceType,
        $country,
        $disableTaxCode,
        $disablePecSdi,
        $isPeppolOrKsef
    ) {
        $missingFields = [];
        foreach ($allFields as $fieldId) {
            if (empty($additionalFields[$fieldId])) {
                $missingFields[$fieldId] = $additionalFields[$fieldId] ?? null;
            }
        }

        if (! $choiceType) {
            unset($missingFields['billing_choice_type']);
        }

        if ('receipt' === $choiceType) {
            return [];
        }

        // The tax code is an Italian concept: never required outside Italy.
        if (! self::taxCodeCanBeRequired($country)) {
            unset($missingFields['billing_tax_code']);
        }

        if ('private' === $invoiceType) {
            unset($missingFields['billing_vat_number']);
            unset($missingFields['billing_sdi_type']);
            if ($isPeppolOrKsef) {
                unset($missingFields['billing_tax_code']);
            }
        } elseif ('company' === $invoiceType || 'freelance' === $invoiceType) {
            if ('on' === $disableTaxCode) {
                unset($missingFields['billing_tax_code']);
            }
            if ('on' === $disablePecSdi || 'IT' !== $country) {
                unset($missingFields['billing_sdi_type']);
            }
        }

        return $missingFields;
    }
}
