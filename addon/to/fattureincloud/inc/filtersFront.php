<?php
/**
 * filtersFront.php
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

//
//  array(
//      'filter'        => '',
//      'callback'      => '',
//      'priority'      => '',
//      'accepted_args' => '',
//  )
//
return apply_filters('wfc-filters_front', array(
    'front' => array(
        'action' => array(
            /**
             * Cron Jobs on order auto completed
             */
            array(
                'filter'        => array(
                    'woocommerce_payment_complete',
                    'woocommerce_payment_complete_order_status_completed',
                    'woocommerce_payment_complete_order_status_processing',
                    'woocommerce_order_status_completed',
                    'woocommerce_order_status_processing',
                ),
                'callback'      => 'WooPoPToFattureInCloud\\Jobs::autoCompleted',
                'priority'      => 10,
            ),
        ),
        'filter' => array(),
    ),
));