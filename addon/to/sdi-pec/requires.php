<?php
/**
 * requires.php
 *
 * @since      1.0.0
 * @author     POP <info@popapi.io>

 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright 2025 POP <info@popapi.io>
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

require_once \WooPoPToSdIPec\Plugin::getPluginDirPath('/vendor/autoload.php');
require_once \WooPoPToSdIPec\Plugin::getPluginDirPath('/src/Functions/Utils.php');
require_once \WooPoPToSdIPec\Plugin::getPluginDirPath('/src/Functions/SandboxDryRun.php');
require_once \WooPoPToSdIPec\Plugin::getPluginDirPath('/src/Functions/Api.php');

// plugin options
\WooPoPToSdIPec\Functions\addonOptions();
