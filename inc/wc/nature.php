<?php
/**
 * nature.php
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

return apply_filters('wc_el_inv-product_invoice_nature', array(
    ''       => esc_html__('-- Select Nature and Regulatory Reference --', WC_EL_INV_TEXTDOMAIN),
    'N1'     => esc_html__('N1 - Escl. art. 15 DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N2.1_1' => esc_html__('N2.1 - Non soggetta art.7 ter DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N2.1_2' => esc_html__('N2.1 - Non imp. art.7 ter D.P.R. 633/72', WC_EL_INV_TEXTDOMAIN),
    'N2.1_3' => esc_html__('N2.1 - Non sogg. art. 7-quater D.P.R. 633/72', WC_EL_INV_TEXTDOMAIN),
    'N2.1_4' => esc_html__('N2.1 - Fuori campo IVA', WC_EL_INV_TEXTDOMAIN),
    'N2.1'   => esc_html__('N2.1 - Personalizzato', WC_EL_INV_TEXTDOMAIN),
    'N2.2_1' => esc_html__('N2.2 - Non soggette – altri casi', WC_EL_INV_TEXTDOMAIN),
    'N2.2_2' => esc_html__('N2.2 - Regime fiscale di vantaggio ex art. 1, commi 96-117, legge 24/12/2007 n. 244',
        WC_EL_INV_TEXTDOMAIN),
    'N2.2_3' => esc_html__('N2.2 - Fuori campo IVA', WC_EL_INV_TEXTDOMAIN),
    'N2.2_4' => esc_html__('N2.2 - Non Imp. Art.74 quotidiani/libri', WC_EL_INV_TEXTDOMAIN),
    'N2.2_5' => esc_html__('N2.2 - Non soggetta art. 1/54-89 L. 190/2014 e succ. modifiche/integrazioni',
        WC_EL_INV_TEXTDOMAIN),
    'N2.2'   => esc_html__('N2.2 - Personalizzato', WC_EL_INV_TEXTDOMAIN),
    'N3.1_1' => esc_html__('N3.1 - Non imp. art.8 DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N3.1_2' => esc_html__('N3.1 - Non imp. art. 8, comma 1, lett. a D.P.R. 633/72', WC_EL_INV_TEXTDOMAIN),
    'N3.1'   => esc_html__('N3.1 - Personalizzato', WC_EL_INV_TEXTDOMAIN),
    'N3.2'   => esc_html__('N3.2 - Non imp. art. 41 D.L. 331/93', WC_EL_INV_TEXTDOMAIN),
    'N3.3'   => esc_html__('N3.3 - Non imp. art. 71 D.P.R. 633/72', WC_EL_INV_TEXTDOMAIN),
    'N3.4'   => esc_html__('N3.4 - Non imp. art.72 DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N3.5'   => esc_html__('N3.5 - Non imp. art.8/c D.P.R. 633/72', WC_EL_INV_TEXTDOMAIN),
    'N3.6'   => esc_html__('N3.6 - Non imp. art. 40 D.L. 427/93', WC_EL_INV_TEXTDOMAIN),
    'N4'     => esc_html__('N4 - Esente art. 10 DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N5'     => esc_html__('N5 - Escluso Art.74 ter D.P.R. 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.1'   => esc_html__('N6.1 - Rev. charge art. 74/7-8 DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.2'   => esc_html__('N6.2 - Rev. charge art. 17/5 DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.3'   => esc_html__('N6.3 - Rev. charge art. 17/6/a DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.4'   => esc_html__('N6.4 - Rev. charge art. 17/6/a-bis DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.5'   => esc_html__('N6.5 - Rev. charge art. 17/6/b DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.6'   => esc_html__('N6.6 - Rev. charge art. 17/6/c DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.7'   => esc_html__('N6.7 - Rev. charge art. 17/6/a-ter DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.8'   => esc_html__('N6.8 - Rev. charge art. 17/6/d-bis,d-ter,d-quater DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N6.9'   => esc_html__('N6.9 - Inversione contabile art.7 ter DPR 633/72', WC_EL_INV_TEXTDOMAIN),
    'N7'     => esc_html__('N7 - IVA assolta in altro stato UE',
        WC_EL_INV_TEXTDOMAIN),
));