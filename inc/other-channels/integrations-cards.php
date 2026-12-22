<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

?>
                <div class="d-flex">
                    <!-- sdi via pop --->
                    <?php if (! $wc_el_inv_hideSdiEndpoints && \WcElectronInvoice\Functions\packageShips('card-sdi')) : ?>
                    <div class="col-3">
                        <div title="<?php echo $wc_el_inv_sdiPopState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                             class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_sdiPopState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_statusSdiViaPop->active_integration && $wc_el_inv_sdiPOPActive): ?>plugin-active<?php endif; ?>"
                             data-option-name="wc_el_inv-addon-sdi-via-pop"
                             data-option-value="<?php echo $wc_el_inv_statusSdiViaPop->active_integration && $wc_el_inv_sdiPOPActive ? 0 : 1 ?>">
                            <span class="integration_button"
                                  data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                  data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_statusSdiViaPop->active_integration && $wc_el_inv_sdiPOPActive) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                            <img alt="sdi-via-pop"
                                 src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-sdi.jpg'); ?>">
                            <h5><?php echo esc_html_x('SdI (official)', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                            <p><?php echo esc_html_x('Send invoices to SdI without external management software: everything directly from POP, automatically.',
                                    'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                            <a target="_blank" href="https://popapi.io/integration/sdi/">
                                <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                    WC_EL_INV_TEXTDOMAIN); ?>
                            </a>
                            <?php if ($wc_el_inv_sdiPopState->tooltipHtml) : ?>
                                <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_sdiPopState->tooltipHtml); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <!-- aruba --->
                    <?php if (! $wc_el_inv_hideSdiEndpoints && \WcElectronInvoice\Functions\packageShips('card-aruba') && in_array('wc_el_inv-addon-aruba',
                        \WcElectronInvoice\Integrations::$addonOptions)) : ?>
                        <div class="col-3">
                            <div title="<?php echo $wc_el_inv_arubaState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_arubaState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_arubaActive && class_exists('WooPoPToFattureAruba\Plugin')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-aruba"
                                 data-option-value="<?php echo $wc_el_inv_arubaActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_arubaActive && class_exists('WooPoPToFattureAruba\Plugin')) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                                <img alt="pop-aruba"
                                     src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-aruba-business.jpg'); ?>">
                                <h5><?php echo esc_html_x('Aruba Business', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo esc_html_x('Send invoices to Aruba Business from your e-commerce in a compliant and automated way.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integration/aruba-business/">
                                    <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                                <?php if ($wc_el_inv_arubaState->tooltipHtml) : ?>
                                    <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_arubaState->tooltipHtml); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <!-- fatture in cloud --->
                    <?php if (! $wc_el_inv_hideSdiEndpoints && \WcElectronInvoice\Functions\packageShips('card-fic') && in_array('wc_el_inv-addon-fattureincloud',
                        \WcElectronInvoice\Integrations::$addonOptions)) : ?>
                        <div class="col-3">
                            <div title="<?php echo $wc_el_inv_ficState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_ficState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_ficActive && class_exists('WooPoPToFattureInCloud\Plugin')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-fattureincloud"
                                 data-option-value="<?php echo $wc_el_inv_ficActive ? 0 : 1 ?>">
                            <span class="integration_button"
                                  data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                  data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_ficActive && class_exists('WooPoPToFattureInCloud\Plugin')) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                                <img alt="pop-fatture-in-cloud"
                                     src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-fatture-in-cloud.jpg'); ?>">
                                <h5><?php echo esc_html_x('Fatture in Cloud', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo esc_html_x('Automate invoicing, warehouse management, and SdI delivery with POP and Fatture in Cloud.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integration/fatture-in-cloud/">
                                    <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                                <?php if ($wc_el_inv_ficState->tooltipHtml) : ?>
                                    <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_ficState->tooltipHtml); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="d-flex">
                    <!-- fatture in cloud receipt --->
                    <?php if (! $wc_el_inv_hideSdiEndpoints && \WcElectronInvoice\Functions\packageShips('card-fic-receipts') && in_array('wc_el_inv-addon-fattureincloud-receipts',
                        \WcElectronInvoice\Integrations::$addonOptions)) : ?>
                        <div class="col-3">
                            <div title="<?php echo $wc_el_inv_ficRcState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_ficRcState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_ficActive && $wc_el_inv_ficReceiptActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_RECEIPTS_NAME')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-fattureincloud-receipts"
                                 data-option-value="<?php echo $wc_el_inv_ficReceiptActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_ficActive && $wc_el_inv_ficReceiptActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_RECEIPTS_NAME')) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                                <img alt="pop-fatture-in-cloud-corrispettivi"
                                     src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-fatture-in-cloud-corrispettivi.jpg'); ?>">
                                <h5><?php echo esc_html_x('Fatture in Cloud (receipts)', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo esc_html_x('Generate receipts from e-commerce orders with the POP integration for Fatture in Cloud.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank"
                                   href="https://popapi.io/integration/fatture-in-cloud-receipts/">
                                    <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                                <?php if ($wc_el_inv_ficRcState->tooltipHtml) : ?>
                                    <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_ficRcState->tooltipHtml); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <!-- fatture in cloud stock --->
                    <?php if (! $wc_el_inv_hideSdiEndpoints && \WcElectronInvoice\Functions\packageShips('card-fic-stock') && in_array('wc_el_inv-addon-fattureincloud-stock',
                        \WcElectronInvoice\Integrations::$addonOptions)) : ?>
                        <div class="col-3">
                            <div title="<?php echo $wc_el_inv_ficMsState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_ficMsState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_ficActive && $wc_el_inv_ficStockActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_STOCK_NAME')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-fattureincloud-stock"
                                 data-option-value="<?php echo $wc_el_inv_ficStockActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_ficActive && $wc_el_inv_ficStockActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_STOCK_NAME')) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                                <img alt="pop-fatture-in-cloud-magazzino"
                                     src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-fatture-in-cloud-magazzino.jpg'); ?>">
                                <h5><?php echo esc_html_x('Fatture in Cloud (warehouse management)', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo esc_html_x('Sync stock between your e-commerce and Fatture in Cloud to eliminate errors and duplicates.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank"
                                   href="https://popapi.io/integration/fatture-in-cloud-inventory-management/">
                                    <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                                <?php if ($wc_el_inv_ficMsState->tooltipHtml) : ?>
                                    <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_ficMsState->tooltipHtml); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <!-- sdi via pec --->
                    <?php if (! $wc_el_inv_hideSdiEndpoints && \WcElectronInvoice\Functions\packageShips('card-sdi-pec') && in_array('wc_el_inv-addon-sdi-pec',
                        \WcElectronInvoice\Integrations::$addonOptions)) : ?>
                        <div class="col-3">
                            <div title="<?php echo $wc_el_inv_sdiPecState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_sdiPecState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_sdiPecActive && class_exists('WooPoPToSdIPec\Plugin')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-sdi-pec"
                                 data-option-value="<?php echo $wc_el_inv_sdiPecActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_sdiPecActive && class_exists('WooPoPToSdIPec\Plugin')) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                                <img alt="pop-sdi-pec"
                                     src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-sdi-pec.jpg'); ?>">
                                <h5><?php echo esc_html_x('SdI via PEC', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo esc_html_x('Send invoices to SdI via PEC from your e-commerce, with control and simplicity.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integration/pec-interchange-system/">
                                    <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                                <?php if ($wc_el_inv_sdiPecState->tooltipHtml) : ?>
                                    <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_sdiPecState->tooltipHtml); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
