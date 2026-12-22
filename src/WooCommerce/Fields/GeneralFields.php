<?php
/**
 * GeneralFields.php
 *
 * @since      1.0.0
 * @package    WcElectronInvoice\WooCommerce\Fields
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

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Utils\Countries;
use function WcElectronInvoice\Functions\sanMarinoSupport;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Class GeneralFields
 *
 * @since  1.0.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
class GeneralFields
{
    /**
     * Prefix option
     *
     * @since 1.0.0
     *
     * @var string
     */
    public static $optionPrefix = 'wc_el_inv-';

    /**
     * Get EU countries
     *
     * @return string[]
     */
    public static function getEuCountries()
    {
        $countries = new Countries();

        return $countries->get_european_union_countries();
    }

    /**
     * General store name
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionName()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-general_store_your_name',
            get_option(self::$optionPrefix . 'general_store_your_name')
        ) ?: '';
    }

    /**
     * General store surname
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionSurname()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-general_store_your_surname',
            get_option(self::$optionPrefix . 'general_store_your_surname')
        ) ?: '';
    }

    /**
     * General store company name
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionCompanyName()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        $companyName = get_option(self::$optionPrefix . 'general_store_company_name');

        return apply_filters('wc_el_inv-general_store_company_name',
            \WcElectronInvoice\Functions\plainTextFromHtml($companyName, true)
        ) ?: '';
    }

    /**
     * General store vat number
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionVatNumber()
    {
        $sanMarinoSupport = sanMarinoSupport();
        if ('SM' !== $sanMarinoSupport->shopCountry &&
            ! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())
        ) {
            return '';
        }

        return apply_filters('wc_el_inv-general_store_vat_number',
            get_option(self::$optionPrefix . 'general_store_vat_number')
        ) ?: '';
    }

    /**
     * General store email address
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionEmailAddress()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        $generalEmail    = get_option(self::$optionPrefix . 'general_store_email');
        $accountingEmail = get_option(self::$optionPrefix . 'company_accounting_email');

        if (! $generalEmail && $accountingEmail) {
            update_option(self::$optionPrefix . 'general_store_email', $accountingEmail);
        }

        $mail = $accountingEmail ?: $generalEmail;

        return apply_filters('wc_el_inv-general_store_email', $mail) ?: '';
    }

    /**
     * General store phone number
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionPhoneNumber()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-general_store_phone',
            get_option(self::$optionPrefix . 'general_store_phone')
        ) ?: '';
    }

    /**
     * General store tax regime
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionTaxRegime()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-general_store_tax_regime',
            get_option(self::$optionPrefix . 'general_store_tax_regime')
        ) ?: '';
    }

    /**
     * General store office register business
     *
     * @return mixed Value set for the option.
     * @since 2.2.1
     *
     */
    public static function getGeneralInvoiceOptionProvinceOfficeBusinessRegister()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-province_business_register_office',
            get_option(self::$optionPrefix . 'province_business_register_office')
        ) ?: '';
    }

    /**
     * General store REA number
     *
     * @return mixed Value set for the option.
     * @since 2.2.1
     *
     */
    public static function getGeneralInvoiceOptionReaNumber()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-rea_registration_number',
            get_option(self::$optionPrefix . 'rea_registration_number')
        ) ?: '';
    }

    /**
     * General store liquidation status
     *
     * @return mixed Value set for the option.
     * @since 2.2.1
     *
     */
    public static function getGeneralInvoiceOptionLiquidationStatus()
    {
        if (! in_array(self::getGeneralInvoiceOptionCountryState(), self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-liquidation_status',
            get_option(self::$optionPrefix . 'liquidation_status')
        ) ?: '';
    }

    /**
     * General store invoice country state
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionCountryState()
    {
        // Default
        $shopCountry = 'IT';

        // Configuration store country
        $shopCountry = get_option(self::$optionPrefix . 'general_store_country', $shopCountry);

        // San Marino support
        $sanMarinoSupport = sanMarinoSupport();
        if ('SM' === $sanMarinoSupport->shopCountry) {
            return 'SM';
        }

        if (! in_array($shopCountry, self::getEuCountries())) {
            return '';
        }

        return apply_filters('wc_el_inv-woocommerce_store_country_state',
            $shopCountry
        ) ?: '';
    }

    public static function isItalianShop() {
      return in_array( self::getGeneralInvoiceOptionCountryState(), [ 'IT', 'SM' ] );
    }
  
    public static function isItalianFreelanceShop() {
      $enable_tax_calculation = (bool) get_option( 'pop_pmpro_enable_tax_calculation' );
      $taxRegime              = GeneralFields::getGeneralInvoiceOptionTaxRegime();
  
      return self::isItalianShop() && ! $enable_tax_calculation && in_array( $taxRegime, [ 'RF19', 'RF02' ], true );
    }
  
    public static function isItalianStampDutyActive() {
      $enable_tax_calculation = (bool) get_option( 'pop_pmpro_enable_tax_calculation' );
      $addDuty                = OptionPage::init()->getOptions( 'add_stamp_duty' );
  
      return self::isItalianShop() && ! $enable_tax_calculation && 'on' === $addDuty;
    }

    public static function isItalianRivalsaActive() {
      $addRivalsa = OptionPage::init()->getOptions( 'add_rivalsa_inps' );

      return self::isItalianFreelanceShop() && 'on' === $addRivalsa;
    }
  
    /**
     * General store invoice country province
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionCountryProvince()
    {
        $country = get_option('woocommerce_default_country');
        $country = explode(':', $country);

        if (is_array($country) && count($country) === 1 && ! in_array($country[0], self::getEuCountries())) {
            return '';
        }

        // An EU country with no state (FR, DE...) has no second part: the filter gets null, as it always did, without
        // the warning of an undefined array key.
        return apply_filters('wc_el_inv-woocommerce_store_country_province',
            $country[1] ?? null
        ) ?: '';
    }

    /**
     * General store invoice city
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionCity()
    {
        $city = get_option('woocommerce_store_city');

        return apply_filters('wc_el_inv-woocommerce_store_city',
            \WcElectronInvoice\Functions\plainTextFromHtml($city, true)
        ) ?: '';
    }

    /**
     * General store invoice city
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralShippingLocation()
    {
        $location = get_option('woocommerce_ship_to_countries');

        return apply_filters('wc_el_inv-woocommerce_ship_to_countries',
            $location
        ) ?: '';
    }

    /**
     * General store invoice post code
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionPostCode()
    {
        $postcode = get_option('woocommerce_store_postcode');

        return apply_filters('wc_el_inv-woocommerce_store_postcode',
            $postcode
        ) ?: '';
    }

    /**
     * General store invoice post code
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceOptionAddress()
    {
        $address = get_option('woocommerce_store_address');

        return apply_filters('wc_el_inv-woocommerce_store_address',
            \WcElectronInvoice\Functions\plainTextFromHtml($address, true)
        ) ?: '';
    }

    /**
     * General store transmitter vat number
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceTransmitterOptionVatNumber()
    {
        $default = null;

        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $default = \WcElectronInvoice\OtherChannels::transmitterDefault('vat_number');
        }

        $numberTransmitter = get_option(self::$optionPrefix . 'general_store_vat_number_transmitter') ?: null;

        return apply_filters('wc_el_inv-general_store_vat_number_transmitter',
            $numberTransmitter ?? $default
        ) ?: '';
    }

    /**
     * General store transmitter phone
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceTransmitterOptionPhone()
    {
        $default = null;

        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $default = \WcElectronInvoice\OtherChannels::transmitterDefault('phone');
        }

        $phoneTransmitter = get_option(self::$optionPrefix . 'general_store_phone_transmitter') ?: null;

        return apply_filters('wc_el_inv-general_store_phone_transmitter',
            $phoneTransmitter ?? $default
        ) ?: '';
    }

    /**
     * General store transmitter email
     *
     * @return mixed Value set for the option.
     * @since 1.0.0
     *
     */
    public static function getGeneralInvoiceTransmitterOptionEmail()
    {
        $default = null;

        if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
            $default = \WcElectronInvoice\OtherChannels::transmitterDefault('email');
        }

        $emailTransmitter = get_option(self::$optionPrefix . 'general_store_email_transmitter') ?: null;

        return apply_filters('wc_el_inv-general_store_email_transmitter',
            $emailTransmitter ?? $default
        ) ?: '';
    }

}
