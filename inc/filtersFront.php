<?php
/**
 * filtersFront.php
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

// include filtersFront.php for WooCommerce
include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/filtersFront.php');

//$endPointApi   = new \WcElectronInvoice\EndPoint\Endpoints();
$wc_el_inv_resources     = new \WcElectronInvoice\Resources();

//
//  array(
//      'filter'        => ''
//      'callback'      => ''
//      'priority'      => ''
//      'accepted_args' => ''
//  )
//
$wc_el_inv_filtersFront = array(
    'front' => array(
        'action' => array(
            /**
             * Enqueue @since 1.0.0
             */
            array(
                'filter'   => 'wp_enqueue_scripts',
                'callback' => array($wc_el_inv_resources, 'enqueue'),
                'priority' => 20,
            ),
            array(
                'filter'   => 'wp_enqueue_scripts',
                'callback' => array($wc_el_inv_resources, 'localizeScript'),
                'priority' => 30,
            ),
        ),
        'filter' => array(),
    ),
);

return apply_filters('wc_el_inv-filters_front', $wc_el_inv_filtersFront);
