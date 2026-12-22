<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

?>
                    <!-- ksef via pop --->
                    <?php if (! $wc_el_inv_hideKsefEndpoints && \WcElectronInvoice\Functions\packageShips('card-ksef')) : ?>
                    <div class="col-3">
                        <div title="<?php echo $wc_el_inv_ksefState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                             class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_ksefState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_statusKSeFViaPop->ksef_integration && $wc_el_inv_ksefPOPActive): ?>plugin-active<?php endif; ?>"
                             data-option-name="wc_el_inv-addon-ksef-via-pop"
                             data-option-value="<?php echo $wc_el_inv_statusKSeFViaPop->ksef_integration && $wc_el_inv_ksefPOPActive ? 0 : 1 ?>">
                            <span class="integration_button"
                                  data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                  data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_statusKSeFViaPop->ksef_integration && $wc_el_inv_ksefPOPActive) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                            <img alt="ksef-via-pop"
                                 src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-ksef.jpg'); ?>">
                            <h5><?php echo esc_html_x('KSeF (official)', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                            <p><?php echo esc_html_x('Send invoices to the Polish National e-Invoicing System (KSeF) without external management software: everything directly from POP, automatically.',
                                    'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                            <a target="_blank" href="https://popapi.io/integration/ksef/">
                                <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                    WC_EL_INV_TEXTDOMAIN); ?>
                            </a>
                            <?php if ($wc_el_inv_ksefState->tooltipHtml) : ?>
                                <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_ksefState->tooltipHtml); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- zoho via pop --->
                    <?php if (! $wc_el_inv_hideZohoEndpoint && \WcElectronInvoice\Functions\packageShips('zoho')) : ?>
                    <div class="col-3">
                        <div title="<?php echo $wc_el_inv_zohoState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                             class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_zohoState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_statusZohoViaPop->zoho_integration && $wc_el_inv_zohoPOPActive): ?>plugin-active<?php endif; ?>"
                             data-option-name="wc_el_inv-addon-zoho-via-pop"
                             data-option-value="<?php echo $wc_el_inv_statusZohoViaPop->zoho_integration && $wc_el_inv_zohoPOPActive ? 0 : 1 ?>">
                            <span class="integration_button"
                                  data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                  data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_statusZohoViaPop->zoho_integration && $wc_el_inv_zohoPOPActive) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                            <img alt="zoho-via-pop"
                                 src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-zoho.jpg'); ?>">
                            <h5><?php echo esc_html_x('Zoho (via POP)', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                            <p><?php echo esc_html_x('Send invoices to Zoho through POP as the exclusive channel for this site, with the same local activation flow used by the native POP integrations.',
                                    'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                            <a target="_blank" href="https://popapi.io/integration/zoho/">
                                <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                    WC_EL_INV_TEXTDOMAIN); ?>
                            </a>
                            <?php if ($wc_el_inv_zohoState->tooltipHtml) : ?>
                                <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_zohoState->tooltipHtml); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
