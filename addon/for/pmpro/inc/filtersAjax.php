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

use WcElectronInvoice\WooCommerce\Fields\InvoiceFields;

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
             * Vies check
             */
            array(
	            'filter'   => array( 'wp_ajax_pmProViesCheck', 'wp_ajax_nopriv_pmProViesCheck' ),
	            'callback' => [ \POPxPMPro\Functions\Utils::class, 'pmProViesCheck' ],
	            'priority' => 10,
            ),
        ),
        'filter' => array()
    ),
);

add_filter('wc_el_inv-filters', function ($filtersInc) use ($wc_el_inv_filters) {

    $filtersInc['inc']['action'] = array_merge($filtersInc['inc']['action'], $wc_el_inv_filters['inc']['action']);
    $filtersInc['inc']['filter'] = array_merge($filtersInc['inc']['filter'], $wc_el_inv_filters['inc']['filter']);

    return $filtersInc;
}, 10, 1);

return $wc_el_inv_filters;
