<?php
/**
 * companyCountries.php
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
 * Enabled company registration countries, mirrored from the central catalog
 * (pop_get_country_catalog() in pop-site-theme/config.php) — same "enabled"
 * subset, kept manually in sync like WC_EL_INV_UBL_COUNTRIES already is.
 */
$wc_el_inv_companyCountries = apply_filters('wc_el_inv-general_shop_country', array(
    'AT' => esc_html__('Austria', WC_EL_INV_TEXTDOMAIN),
    'BE' => esc_html__('Belgium', WC_EL_INV_TEXTDOMAIN),
    'BG' => esc_html__('Bulgaria', WC_EL_INV_TEXTDOMAIN),
    'CY' => esc_html__('Cyprus', WC_EL_INV_TEXTDOMAIN),
    'CZ' => esc_html__('Czech Republic', WC_EL_INV_TEXTDOMAIN),
    'DE' => esc_html__('Germany', WC_EL_INV_TEXTDOMAIN),
    'DK' => esc_html__('Denmark', WC_EL_INV_TEXTDOMAIN),
    'EE' => esc_html__('Estonia', WC_EL_INV_TEXTDOMAIN),
    'FI' => esc_html__('Finland', WC_EL_INV_TEXTDOMAIN),
    'FR' => esc_html__('France', WC_EL_INV_TEXTDOMAIN),
    'GR' => esc_html__('Greece', WC_EL_INV_TEXTDOMAIN),
    'HR' => esc_html__('Croatia', WC_EL_INV_TEXTDOMAIN),
    'HU' => esc_html__('Hungary', WC_EL_INV_TEXTDOMAIN),
    'IE' => esc_html__('Ireland', WC_EL_INV_TEXTDOMAIN),
    'LT' => esc_html__('Lithuania', WC_EL_INV_TEXTDOMAIN),
    'LU' => esc_html__('Luxembourg', WC_EL_INV_TEXTDOMAIN),
    'LV' => esc_html__('Latvia', WC_EL_INV_TEXTDOMAIN),
    'MT' => esc_html__('Malta', WC_EL_INV_TEXTDOMAIN),
    'NL' => esc_html__('Netherlands', WC_EL_INV_TEXTDOMAIN),
    'PL' => esc_html__('Poland', WC_EL_INV_TEXTDOMAIN),
    'PT' => esc_html__('Portugal', WC_EL_INV_TEXTDOMAIN),
    'RO' => esc_html__('Romania', WC_EL_INV_TEXTDOMAIN),
    'SE' => esc_html__('Sweden', WC_EL_INV_TEXTDOMAIN),
    'SI' => esc_html__('Slovenia', WC_EL_INV_TEXTDOMAIN),
    'SK' => esc_html__('Slovakia', WC_EL_INV_TEXTDOMAIN),
    'GB' => esc_html__('United Kingdom', WC_EL_INV_TEXTDOMAIN),
    'CH' => esc_html__('Switzerland', WC_EL_INV_TEXTDOMAIN),
    'NO' => esc_html__('Norway', WC_EL_INV_TEXTDOMAIN),
    'IS' => esc_html__('Iceland', WC_EL_INV_TEXTDOMAIN),
    'IT' => esc_html__('Italy', WC_EL_INV_TEXTDOMAIN),
    'SM' => esc_html__('San Marino', WC_EL_INV_TEXTDOMAIN),
    'AE' => esc_html__('United Arab Emirates', WC_EL_INV_TEXTDOMAIN),
    'SA' => esc_html__('Saudi Arabia', WC_EL_INV_TEXTDOMAIN),
    'BH' => esc_html__('Bahrain', WC_EL_INV_TEXTDOMAIN),
    'KW' => esc_html__('Kuwait', WC_EL_INV_TEXTDOMAIN),
    'OM' => esc_html__('Oman', WC_EL_INV_TEXTDOMAIN),
    'QA' => esc_html__('Qatar', WC_EL_INV_TEXTDOMAIN),
));

// A package locked to one country offers that country only (the select is locked on it anyway).
$wc_el_inv_lockedCountry = \WcElectronInvoice\Functions\targetLockedCountry();
if ('' !== $wc_el_inv_lockedCountry && isset($wc_el_inv_companyCountries[$wc_el_inv_lockedCountry])) {
    $wc_el_inv_companyCountries = array($wc_el_inv_lockedCountry => $wc_el_inv_companyCountries[$wc_el_inv_lockedCountry]);
}

return $wc_el_inv_companyCountries;
