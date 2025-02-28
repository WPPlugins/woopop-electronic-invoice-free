<?php
/**
 * nature-es.php
 *
 * @since      ${SINCE}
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

return apply_filters('wc_el_inv-product_invoice_nature-es', array(
    ''       => esc_html__('-- Select VAT Exemption and Legal Reference --', WC_EL_INV_TEXTDOMAIN),
    'LIVA7'  => esc_html__('LIVA_7 - Not subject to VAT (Article 7 LIVA)', WC_EL_INV_TEXTDOMAIN),
    'LIVA8'  => esc_html__('LIVA_8 - Exempt operations under Article 8 LIVA (exemptions for healthcare and education services)',
        WC_EL_INV_TEXTDOMAIN),
    'LIVA10' => esc_html__('LIVA_10 - Exempt under Article 10 LIVA (books, newspapers, etc.)', WC_EL_INV_TEXTDOMAIN),
    'LIVA11' => esc_html__('LIVA_11 - Exempt under Article 11 LIVA (international transportation services)',
        WC_EL_INV_TEXTDOMAIN),
    'LIVA17' => esc_html__('LIVA_17 - Reverse charge under Article 17 LIVA (construction services)',
        WC_EL_INV_TEXTDOMAIN),
    'LIVA20' => esc_html__('LIVA_20 - Exempt operations under Article 20 LIVA (operations excluded from VAT)',
        WC_EL_INV_TEXTDOMAIN),
    'LIVA72' => esc_html__('LIVA_72 - Exempt under Article 72 LIVA (real estate transactions)', WC_EL_INV_TEXTDOMAIN),
    'LIVA79' => esc_html__('LIVA_79 - Reverse charge for EU transactions (Article 79 LIVA)', WC_EL_INV_TEXTDOMAIN),
    'LIVA84' => esc_html__('LIVA_84 - Reverse charge under Article 84 LIVA', WC_EL_INV_TEXTDOMAIN),
));