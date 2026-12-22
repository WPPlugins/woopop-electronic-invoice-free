<?php
/**
 * requires.php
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

require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/Utils.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/Target.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/Lock.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/Conditionals.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/Invoice.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/Query.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/CloudApi.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/TempStorage.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/Webhooks.php');
require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/DocumentDataSnapshot.php');

// Helpers of the invoice channels a channel-vertical package does not target.
if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
    require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Functions/OtherChannels.php');
}

// Autoloader
if (phpversion() >= 7.4) {
    // Autoload PSR-4
    require_once \WcElectronInvoice\Plugin::getPluginDirPath('/vendor/autoload.php');
} else {
    require_once \WcElectronInvoice\Plugin::getPluginDirPath('/src/Autoloader.php');
    // Setup Autoloader.
    $wc_el_inv_autoloaderMapping = \WcElectronInvoice\Plugin::getPluginDirPath('/inc/autoloaderMapping.php');
    if (file_exists($wc_el_inv_autoloaderMapping)) {
        $wc_el_inv_loaderMap = include $wc_el_inv_autoloaderMapping;
        $wc_el_inv_loader = new \WcElectronInvoice\Autoloader();
        $wc_el_inv_loader->addNamespaces($wc_el_inv_loaderMap);
        $wc_el_inv_loader->register();
    } else {
        throw new Exception('autoloaderMapping not found');
    }
}
