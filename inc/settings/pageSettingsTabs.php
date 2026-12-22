<?php
/**
 * pageSettingsTabs.php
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

$wc_el_inv_uidOption = (int)get_option('pop_account_user_id', false);
$tabs      = array(
    // General tab.
    'general'              => array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('settings'),
            esc_html__('General', WC_EL_INV_TEXTDOMAIN),
        ),
        'section_id' => 'setting_section_general',
        'submit'     => true,
    ),
    // Provider Integration.
    'provider-integration' => array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('cart'),
            esc_html__('Checkout', WC_EL_INV_TEXTDOMAIN),
        ),
        'section_id' => 'setting_section_provider-integration',
        'submit'     => true,
    ),
    // Numeration.
    'numeration'           => array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('hash'),
            esc_html__('Numeration', WC_EL_INV_TEXTDOMAIN),
        ),
        'section_id' => 'setting_section_numeration',
        'submit'     => true,
    ),
    // Invoice / Documents
    'invoice'              => array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('document'),
            esc_html__('Documents', WC_EL_INV_TEXTDOMAIN),
        ),
        'section_id' => 'setting_section_invoice',
        'submit'     => true,
    ),
    // Advanced
    'advanced'             => array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('sliders'),
            esc_html__('Advanced', WC_EL_INV_TEXTDOMAIN),
        ),
        'section_id' => 'setting_section_advanced',
        'submit'     => true,
    ),
    // Xml tab.
    'xml'                  => array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('list'),
            esc_html__('Invoices', WC_EL_INV_TEXTDOMAIN),
        ),
        'section_id' => 'setting_section_xml',
        'submit'     => false,
    ),
);

$tabs['integration'] = array(
    'header'     => array(
        \WcElectronInvoice\Functions\popActionIcon('grid'),
        esc_html__('Integrations', WC_EL_INV_TEXTDOMAIN),
    ),
    'section_id' => 'setting_section_integration',
    'submit'     => false,
);

// Addon of an invoice channel this package does not target: the tab is titled after the one that is switched on.
$wc_el_inv_addonTitle = \WcElectronInvoice\Functions\packageShips('other-channels')
    ? \WcElectronInvoice\OtherChannels::activeAddonTitle()
    : null;
if ($wc_el_inv_addonTitle) {
    $tabs['addon'] = array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('settings'),
            esc_html($wc_el_inv_addonTitle),
        ),
        'section_id' => 'setting_section_addon',
        'submit'     => true,
    );
}
if (! $wc_el_inv_uidOption) {
    // Wizard tab.
    $tabs['wizard'] = array(
        'header'     => array(
            \WcElectronInvoice\Functions\popActionIcon('wand'),
            esc_html__('Wizard setup', WC_EL_INV_TEXTDOMAIN),
        ),
        'section_id' => 'setting_section_wizard',
        'submit'     => false,
    );
}

return apply_filters('wc_el_inv-page_settings_tab', $tabs);
