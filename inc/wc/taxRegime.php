<?php
/**
 * taxRegime.php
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

return apply_filters('wc_el_inv-general_shop_tax_regime', array(
    'IT' => array(
        'RF01' => esc_html__('Ordinary', WC_EL_INV_TEXTDOMAIN),
        'RF02' => esc_html__('Small taxpayers (art.1, c.96-117, L. 244/07)', WC_EL_INV_TEXTDOMAIN),
        'RF03' => esc_html__('New productive initiatives (art.13, L. 388/00)', WC_EL_INV_TEXTDOMAIN),
        'RF04' => esc_html__('Agriculture and related activities and fishing (artt.34 and 34-bis, DPR 633/72)',
            WC_EL_INV_TEXTDOMAIN),
        'RF05' => esc_html__('Sale of salts and tobacco (art.74, c.1, DPR 633/72)', WC_EL_INV_TEXTDOMAIN),
        'RF06' => esc_html__('Matchstick trade (art.74, c.1, DPR 633/72)', WC_EL_INV_TEXTDOMAIN),
        'RF07' => esc_html__('Publishing (art.74, c.1, DPR 633/72)', WC_EL_INV_TEXTDOMAIN),
        'RF08' => esc_html__('Management of public telephone services (art.74, c.1, DPR 633/72)', WC_EL_INV_TEXTDOMAIN),
        'RF09' => esc_html__('Resale of public transportation and parking documents (art.74, c.1, DPR 633/72)',
            WC_EL_INV_TEXTDOMAIN),
        'RF10' => esc_html__('Entertainment, games, and other activities as per the tariff attached to DPR 640/72 (art.74, c.6, DPR 633/72)',
            WC_EL_INV_TEXTDOMAIN),
        'RF11' => esc_html__('Travel and tourism agencies (art.74-ter, DPR 633/72)', WC_EL_INV_TEXTDOMAIN),
        'RF12' => esc_html__('Agritourism (art.5, c.2, L. 413/91)', WC_EL_INV_TEXTDOMAIN),
        'RF13' => esc_html__('Door-to-door sales (art.25-bis, c.6, DPR 600/73)', WC_EL_INV_TEXTDOMAIN),
        'RF14' => esc_html__('Resale of used goods, art objects, antiques, or collectibles (art.36, DL 41/95)',
            WC_EL_INV_TEXTDOMAIN),
        'RF15' => esc_html__('Art auction sales agencies for art objects, antiques, or collectibles (art.40-bis, DL 41/95)',
            WC_EL_INV_TEXTDOMAIN),
        'RF16' => esc_html__('Cash VAT for P.A. (art.6, c.5, DPR 633/72)', WC_EL_INV_TEXTDOMAIN),
        'RF17' => esc_html__('Cash VAT (art. 32-bis, DL 83/2012)', WC_EL_INV_TEXTDOMAIN),
        'RF19' => esc_html__('Flat-rate regime (art.1, c.54-89, L. 190/2014)', WC_EL_INV_TEXTDOMAIN),
        'RF18' => esc_html__('Other', WC_EL_INV_TEXTDOMAIN),
    ),
    'ES' => array(
        'RF01' => esc_html__('General Regime (Ordinary)', WC_EL_INV_TEXTDOMAIN),
        'RF02' => esc_html__('Simplified Regime', WC_EL_INV_TEXTDOMAIN),
        'RF03' => esc_html__('Objective Estimation or Modules Regime', WC_EL_INV_TEXTDOMAIN),
        'RF04' => esc_html__('Self-employed Regime', WC_EL_INV_TEXTDOMAIN),
        'RF05' => esc_html__('Special Regime for Agriculture, Livestock, and Fishing', WC_EL_INV_TEXTDOMAIN),
        'RF06' => esc_html__('Equivalence Surcharge Regime', WC_EL_INV_TEXTDOMAIN),
        'RF07' => esc_html__('Large Companies Regime', WC_EL_INV_TEXTDOMAIN),
        'RF08' => esc_html__('Corporate Regime', WC_EL_INV_TEXTDOMAIN),
        'RF09' => esc_html__('Non-profit Entities Tax Regime', WC_EL_INV_TEXTDOMAIN),
        'RF10' => esc_html__('Cash VAT Regime', WC_EL_INV_TEXTDOMAIN),
        'RF11' => esc_html__('Group of Entities Regime', WC_EL_INV_TEXTDOMAIN),
        'RF12' => esc_html__('Exemption Regime', WC_EL_INV_TEXTDOMAIN),
        'RF13' => esc_html__('Communities of Goods Regime', WC_EL_INV_TEXTDOMAIN),
    ),
));