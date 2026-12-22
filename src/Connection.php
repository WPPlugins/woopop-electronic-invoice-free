<?php
/**
 * License.php
 *
 * @since      1.1.0
 * @package    WcElectronInvoice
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

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;

/**
 * Class License
 *
 * @since  1.1.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
final class Connection
{
    /**
     * Plugin License check on "admin_init"
     *
     * @since  1.0.0
     */
    public static function check() {
      $tab       = \WcElectronInvoice\Admin\AdminRoute::tab();
      $uidOption = (int) get_option( 'pop_account_user_id', false );
  
      if ( ! is_admin() ) {
        return;
      }
  
      $isPluginSettingsPage = \WcElectronInvoice\Admin\AdminRoute::isOptionsPage();
      $isGeneralContext     = $isPluginSettingsPage && ( ! $tab || 'general' === $tab );

      // Maybe show a "configure account" message, except on the settings general/wizard
      // views and while the generation-aware "connect your account to send" nudge is
      // showing (that one is more specific and benefit-framed — see CloudApi.php).
      if ( ! $uidOption && 'wizard' !== $tab && ! $isGeneralContext
           && ! \WcElectronInvoice\Functions\shouldShowConnectNudge() ) {
        add_action( 'wc_el_inv-plugin_header_notice', function () {
          // Not allowed
          self::configurationAccountMessage();
        } );
      }
  
      // Set the top-right license status to "not connected"
      if ( ! $uidOption || ! OptionPage::getK() ) {
        add_action( 'wc_el_inv-plugin_header_license_info', function () {
          ?>
                <div class="license_status_info invalid">
                  <?php \WcElectronInvoice\Functions\echoPopActionIcon('x-circle'); ?>
            <?php esc_html_e(
              'Not connected',
              WC_EL_INV_TEXTDOMAIN
            ); ?>
                </div>
          <?php
        } );
      } else {
        // Set the top-right license status to the user plan
        $level = \WcElectronInvoice\Wizard::popGetUserLevel();
        add_action( 'wc_el_inv-plugin_header_license_info', function () use ( $level ) {
          ?>
                <div class="license_status_info valid">
                  <?php \WcElectronInvoice\Functions\echoPopActionIcon('check-circle'); ?>
                  <a href="<?php echo esc_url( WC_EL_INV_API_DOMAIN . '/mio-account/pop-account/' ); ?>">
            <?php // translators: %s: the account's plan name. ?>
            <?php echo sprintf( esc_html__( '%s Plan', WC_EL_INV_TEXTDOMAIN ), esc_html( ucfirst( $level ) ) ); ?>
                  </a>
                </div>
          <?php
        } );
      }
    }

    /**
     * Configure Account message
     *
     * @since 1.1.0
     *
     */
    private static function configurationAccountMessage()
    { ?>
        <div class="pop-notice notice-error">
            <?php echo sprintf('<p>%1$s %2$s</p><p><a class="button button-primary" href="%3$s">%4$s</a></p>',
                wp_kses(\WcElectronInvoice\Functions\popActionIcon('warning'), \WcElectronInvoice\Functions\popActionIconAllowedHtml()),
                esc_html__('You need an account to begin using POP. Click the button to start the account configuration wizard.',
                    WC_EL_INV_TEXTDOMAIN),
                esc_url(\WcElectronInvoice\Admin\AdminRoute::url('wizard', array('wizard' => 'init'))),
                esc_html__('Configure Account', WC_EL_INV_TEXTDOMAIN)
            ); ?>
        </div>
        <?php
    }
}
