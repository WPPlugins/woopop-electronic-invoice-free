<?php
/**
 * QuickEditProduct.php
 *
 * @since      {$_SINCE}
 * @package    WcElectronInvoice\WooCommerce\Product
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

namespace WcElectronInvoice\WooCommerce\Product;

use WcElectronInvoice\WooCommerce\Fields\TaxFields;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Class QuickEditProduct
 *
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
class QuickEditProduct
{
    private $type = 'product';

    /**
     * Column
     *
     * @param $columns
     *
     * @return array
     */
    public static function reverseChargeColumn($columns)
    {
        $reverseChargeGlobalActive = TaxFields::getReverseChargeActiveGlobally();
        if('yes' !== $reverseChargeGlobalActive) {
            $customColumn = array(
                'reverse_charge' => sprintf('<span class="wc-reverse_charge parent-tips" data-tip="%s" title="%s">%s</span>',
                    esc_html_x('Reverse Charge', 'admin-table-list', WC_EL_INV_TEXTDOMAIN),
                    esc_html__('Active Reverse Charge', WC_EL_INV_TEXTDOMAIN),
                    \WcElectronInvoice\Functions\popActionIcon('check-circle')
                ),
            );

            $columns = \WcElectronInvoice\Functions\arrayInsertInPos($customColumn, $columns, 8);
        }

        return $columns;
    }

    /**
     * customColumn
     *
     * @param $columnName
     * @param $postID
     */
    public static function customColumn($columnName, $postID)
    {
        $reverseChargeGlobalActive = TaxFields::getReverseChargeActiveGlobally();
        if('yes' !== $reverseChargeGlobalActive) {
            switch ($columnName) {
                case'reverse_charge':
                    $currencySymbol = get_woocommerce_currency_symbol();
                    $product = wc_get_product($postID);
                    $activeRC = $product->get_meta('_active_reverse_charge');
                    if ('yes' === $activeRC) {
                        echo '<input style="display:none;" type="checkbox" readonly="readonly" checked="checked"/>';
                        echo sprintf('<span class="wc-reverse_charge-state is-active" title="%s">%s</span>',
                            esc_html__('Reverse charge activated', WC_EL_INV_TEXTDOMAIN),
                            wp_kses(\WcElectronInvoice\Functions\popActionIcon('check-circle'), \WcElectronInvoice\Functions\popActionIconAllowedHtml())
                        );
                    } else {
                        echo '<input style="display:none;" type="checkbox" readonly="readonly"/>';
                        echo sprintf('<span class="wc-reverse_charge-state" title="%s">%s</span>',
                            esc_html__('Reverse charge disabled', WC_EL_INV_TEXTDOMAIN),
                            wp_kses(\WcElectronInvoice\Functions\popActionIcon('x-circle'), \WcElectronInvoice\Functions\popActionIconAllowedHtml())
                        );
                    }
                    break;
                default:
                    break;
            }
        }
    }

    /**
     * Tags and attributes of the quick edit and bulk edit fieldsets.
     *
     * @return array<string, array<string, bool>>
     */
    private static function inlineEditAllowedHtml()
    {
        return array(
            'fieldset' => array('class' => true),
            'div'      => array('class' => true),
            'h4'       => array(),
            'label'    => array('class' => true),
            'input'    => array('name' => true, 'id' => true, 'type' => true, 'value' => true),
            'span'     => array('class' => true),
        );
    }

    /**
     * Display "reverse_charge" in custom quick edit
     *
     * @param $column
     * @param $screen
     *
     * @since 2.5.2
     *
     */
    public function display($column, $screen)
    {
        $output = '';

        $reverseChargeGlobalActive = TaxFields::getReverseChargeActiveGlobally() ?: false;
        if('yes' === $reverseChargeGlobalActive) {
            return;
        }

        // No product type?
        if ($screen !== $this->type) {
            return;
        }

        // No featured column.
        if ('reverse_charge' !== $column && $screen === $this->type) {
            return;
        }

        // Nonce.
        wp_nonce_field('reverse_charge_active_nonce', 'reverse_charge_active_nonce');

        // Fieldset.
        $output .= '<fieldset class="inline-edit-col-left inline-edit-reverse_charge"><div class="inline-edit-col column-edit-reverse_charge">';
        $output .= '<h4>' . esc_html__('Activate / Deactivate Reverse Charge.', WC_EL_INV_TEXTDOMAIN) . '</h4>';
        $output .= '<label class="alignleft  label-edit-reverse_charge">';
        $output .= '<input name="active_reverse_charge" id="active_reverse_charge" type="checkbox">';
        $output .= '<span class="checkbox-title">' . esc_html__('Activate Reverse Charge.',
                WC_EL_INV_TEXTDOMAIN) . '</span>';
        $output .= '</label>';
        $output .= '</div></fieldset>';

        echo wp_kses($output, self::inlineEditAllowedHtml());
    }

    /**
     * Display "reverse_charge" in custom bulk quick edit
     *
     * @param $column
     * @param $screen
     *
     * @return void
     */
    public function displayBulk($column, $screen)
    {
        $output = '';

        $reverseChargeGlobalActive = TaxFields::getReverseChargeActiveGlobally() ?: false;
        if('yes' === $reverseChargeGlobalActive) {
            return;
        }

        // No product type?
        if ($screen !== $this->type) {
            return;
        }

        // No featured column.
        if ('reverse_charge' !== $column && $screen === $this->type) {
            return;
        }

        // Nonce.
        wp_nonce_field('reverse_charge_active_nonce', 'reverse_charge_active_nonce');

        // Fieldset.
        $output .= '<fieldset class="inline-edit-col-left inline-edit-reverse_charge"><div class="inline-edit-col column-edit-reverse_charge">';
        $output .= '<h4>' . esc_html__('Activate / Deactivate Reverse Charge.', WC_EL_INV_TEXTDOMAIN) . '</h4>';
        $output .= '<label class="alignleft  label-edit-reverse_charge">';
        $output .= '<input name="active_reverse_charge" id="active_reverse_charge" type="checkbox">';
        $output .= '<span class="checkbox-title">' . esc_html__('Activate Reverse Charge.',
                WC_EL_INV_TEXTDOMAIN) . '</span>';
        $output .= '</label>';
        $output .= '<input type="hidden" name="active_reverse_charge_bulk_edit" value="1" />';
        $output .= '</div></fieldset>';

        echo wp_kses($output, self::inlineEditAllowedHtml());
    }

    /**
     * Store "featured" in custom quick edit
     *
     * @param $postID
     * @param $post
     *
     * @return bool
     * @since 2.5.2
     *
     */
    public function store($postID, $post)
    {
        $reverseChargeGlobalActive = TaxFields::getReverseChargeActiveGlobally() ?: false;
        if('yes' === $reverseChargeGlobalActive) {
            return false;
        }

        // Don't save revisions and autosaves.
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return false;
        }

        if (wp_is_post_revision($postID) || wp_is_post_autosave($postID)) {
            return false;
        }

        // Verify the nonce of the quick edit / bulk edit form (see display() and displayBulk()) before anything
        // else of the request is read. A save that does not come from those forms stops here.
        if (! isset($_REQUEST['reverse_charge_active_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['reverse_charge_active_nonce'])), 'reverse_charge_active_nonce')) {
            return false;
        }

        // Current user cap check.
        if (! current_user_can('edit_post', $postID)) {
            return false;
        }

        // Don't save for revisions.
        if (isset($post->post_type) && $post->post_type === 'revision') {
            return $postID;
        }

        // Return if is post type not listings type.
        if (isset($_REQUEST['active_reverse_charge_bulk_edit']) &&
            1 === (int)$_REQUEST['active_reverse_charge_bulk_edit']
        ) {
            if (! isset($_REQUEST['post_type']) || sanitize_text_field(wp_unslash($_REQUEST['post_type'])) !== $this->type) {
                return false;
            }
        } else {
            if (! isset($_POST['post_type']) || sanitize_text_field(wp_unslash($_POST['post_type'])) !== $this->type) {
                return false;
            }
        }

        if (isset($_REQUEST['active_reverse_charge_bulk_edit']) &&
            1 === (int)$_REQUEST['active_reverse_charge_bulk_edit']
        ) {
            // Bulk save
            // Product ids to bulk-update: a list of ids from the bulk edit form, each one cast to int here
            // and capability-checked in the loop below.
            $posts = array_map('intval', (array)( isset( $_REQUEST['post'] ) && is_array( $_REQUEST['post'] ) ? map_deep( wp_unslash( $_REQUEST['post'] ), 'sanitize_text_field' ) : [] ));
            if (! empty($posts)) {
                $activate = array_key_exists('active_reverse_charge', $_REQUEST) &&
                    isset($_REQUEST['active_reverse_charge']) &&
                    'on' === sanitize_text_field(wp_unslash($_REQUEST['active_reverse_charge']));

                // $posts is the client-supplied list of product ids to bulk-update, not
                // necessarily the same post that triggered this save_post hook - the
                // current_user_can() check above only covers that one post, so every id
                // here needs its own capability check before being written to.
                foreach ($posts as $bulkPostID) {
                    $bulkPostID = (int)$bulkPostID;
                    if (! current_user_can('edit_post', $bulkPostID)) {
                        continue;
                    }

                    update_post_meta($bulkPostID, '_active_reverse_charge', $activate ? 'yes' : 'no');
                }
            }
        } else {
            // Quick Save.
            if (array_key_exists('active_reverse_charge', $_POST) &&
                isset($_REQUEST['active_reverse_charge']) &&
                'on' === sanitize_text_field(wp_unslash($_REQUEST['active_reverse_charge']))
            ) {
                update_post_meta($postID, '_active_reverse_charge', 'yes');
            } else {
                update_post_meta($postID, '_active_reverse_charge', 'no');
            }
        }
    }
}
