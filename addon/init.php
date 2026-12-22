<?php
/**
 * Addon init
 *
 *
 * @author     alfiopiccione <alfio.piccione@gmail.com>
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 *  Copyright (C) 2025 alfiopiccione <alfio.piccione@gmail.com>
 *
 *  This program is free software; you can redistribute it and/or
 *  modify it under the terms of the GNU General Public License
 *  as published by the Free Software Foundation; either version 2
 *  of the License, or (at your option) any later version.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}

// Option names of the integrations built into POP. The add-ons of the invoice channels a package does not
// target come from OtherChannels, which a channel-vertical package leaves out.
$wc_el_inv_integrations = new \WcElectronInvoice\Integrations(array_merge(
    \WcElectronInvoice\Functions\packageShips('other-channels') ? \WcElectronInvoice\OtherChannels::addonOptions() : array(),
    array(
        'wc_el_inv-addon-cozmos',
        'wc_el_inv-addon-pmpro',
    )
));
$wc_el_inv_integrations->load();
