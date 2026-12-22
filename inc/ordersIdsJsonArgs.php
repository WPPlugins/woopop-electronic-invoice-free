<?php
/**
 * ordersIdsJsonArgs.php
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

if (! isset($orderID) && empty($orderData)) {
    return (object)array();
}

// Initialized data array
$wc_el_inv_data = array(
    'id'            => intval($orderID),
    'date_modified' => $orderData['date_modified'],
);

// Sanitize
$wc_el_inv_args = array(
    'id'            => FILTER_VALIDATE_INT,
    'date_modified' => array(
        'date'          => FILTER_UNSAFE_RAW,
        'timezone_type' => FILTER_VALIDATE_INT,
        'timezone'      => FILTER_UNSAFE_RAW,
    ),
);

/**
 * Filter data and filter var
 *
 * @since 1.0.0
 */
$wc_el_inv_data = apply_filters('wc_el_inv-orders_ids_json_data', $wc_el_inv_data);
$wc_el_inv_args = apply_filters('wc_el_inv-orders_ids_json_args_filter_var', $wc_el_inv_args);

$wc_el_inv_data = filter_var_array($wc_el_inv_data, $wc_el_inv_args);

return (object)$wc_el_inv_data;
