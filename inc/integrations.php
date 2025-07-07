<?php

use WcElectronInvoice\InvoiceApi;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}
?>

<style>
  .custom-tooltip {
    position:         absolute;
    top:              16px;
    left:             0;
    right:            0;
    max-width:        80%;
    height:           auto;
    margin:           0 auto;
    background-color: red;
    color:            white;
    padding:          12px;
    border-radius:    2px;
    font-size:        13px;
    opacity:          0;
    transition:       opacity 0.2s ease;
    z-index:          9999;
    pointer-events:   all;
  }

  .custom-tooltip a {
    text-decoration: underline;
  }

  .custom-tooltip * {
    color: #fff !important;
  }

  .tooltip-trigger:hover .custom-tooltip {
    opacity: 1;
  }
</style>

<div class="pop-integration-wrapper">
    <h1><span class="dashicons dashicons-store"></span> <?php echo esc_html_x('All integrations', 'integration',
            WC_EL_INV_TEXTDOMAIN); ?></h1>
    <p><?php
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo sprintf("%s<br><small>%s <b>%s</b></small>",
            esc_html_x('Here you will find all our pro extensions to easily integrate advanced solutions and automate your invoicing.',
                'integration', WC_EL_INV_TEXTDOMAIN),
            esc_html_x('Do you have special needs or do you need to integrate other services? Write to us at',
                'integration', WC_EL_INV_TEXTDOMAIN),
            'info@popapi.io'
        ); ?>
    </p>

    <?php
    $shopCountry  = get_option('wc_el_inv-general_store_country', null);
    $allowedAddon = \WcElectronInvoice\Plugin::allowedAddon();
    $list         = \WcElectronInvoice\Functions\getListKeyValue($allowedAddon, 'item_code', 'status');
    // Addon level >= pro
    $statusFic    = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-FIC', $list);
    $statusFicRc  = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-FIC-RC', $list);
    $statusFicMs  = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-FIC-MS', $list);
    $statusAruba  = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-AR', $list);
    $statusSdiPec = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-SDI-PEC', $list);
    // Addon level >= free
    $czmPms          = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-CZM-PMS', $list);
    $pmPro           = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-PMPRO', $list);
    $statusCozMosPms = \WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive() && $czmPms;
    $statusPMPro     = \WcElectronInvoice\Functions\isPaidMembershipsProActive() && $pmPro;

    $ficActive        = boolval(get_option('wc_el_inv-addon-fattureincloud'));
    $ficStockActive   = boolval(get_option('wc_el_inv-addon-fattureincloud-stock'));
    $ficReceiptActive = boolval(get_option('wc_el_inv-addon-fattureincloud-receipts'));
    $sdiPecActive     = boolval(get_option('wc_el_inv-addon-sdi-pec'));
    $arubaActive      = boolval(get_option('wc_el_inv-addon-aruba'));
    $czmActive        = boolval(get_option('wc_el_inv-addon-cozmos'));
    $pmproActive      = boolval(get_option('wc_el_inv-addon-pmpro'));
    $sdiPOPActive     = boolval(get_option('wc_el_inv-addon-sdi-via-pop'));

    // Sdi via pop
    $statusSdiViaPop = InvoiceApi::getSdiPOPIntegrationData();
    ?>
    <div class="integration-wrapper">
        <div class="integration">
            <?php
            // Global Addon FOR
            if ($statusCozMosPms || $statusPMPro) : ?>
                <h3 style="padding: 0 15px;"><?php echo esc_html__('Entrypoint:', WC_EL_INV_TEXTDOMAIN); ?></h3>
                <div class="d-flex">
                    <?php if (in_array('wc_el_inv-addon-cozmos', \WcElectronInvoice\Integrations::$addonPlugins)) : ?>
                        <!-- cozmos --->
                        <div class="col-3">
                            <div title="<?php echo ! $statusCozMosPms || $pmproActive ?
                                esc_html__('not available', WC_EL_INV_TEXTDOMAIN) :
                                esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="card save-option-button <?php echo ! $statusCozMosPms || $pmproActive ? 'disabled' : '';
                                 echo $czmActive && class_exists('WooPoPCozmosLabsPMS\Plugin') ? 'plugin-active' : ''; ?>"
                                 data-option-name="wc_el_inv-addon-cozmos"
                                 data-option-value="<?php echo $czmActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                                <img alt="pop-cozmos"
                                     src="<?php echo WC_EL_INV_API_DOMAIN . "/entrypoint-logo/pop-paid-member-subscriptions.jpg"; ?>">
                                <h5><?php echo _x('Paid Member Subscriptions', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo _x('Automate e-invoicing for your subscriptions and manage everything from WordPress, with a single tool.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integrazioni/paid-member-subscriptions/">
                                    <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if (in_array('wc_el_inv-addon-pmpro', \WcElectronInvoice\Integrations::$addonPlugins)) : ?>
                        <!-- pmpro --->
                        <div class="col-3">
                            <div title="<?php echo ! $statusPMPro || $czmActive ?
                                esc_html__('not available', WC_EL_INV_TEXTDOMAIN) :
                                esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="card save-option-button <?php echo ! $statusPMPro || $czmActive ? 'disabled' : '';
                                 echo $pmproActive && class_exists('POPxPMPro\Plugin') ? 'plugin-active' : ''; ?>"
                                 data-option-name="wc_el_inv-addon-pmpro"
                                 data-option-value="<?php echo $pmproActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                                <img alt="pop-pmpro"
                                     src="<?php echo WC_EL_INV_API_DOMAIN . "/entrypoint-logo/pop-paid-memberships-pro.jpg"; ?>">
                                <h5><?php echo _x('Paid Memberships Pro', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo _x('Automate e-invoicing for your WordPress subscriptions and ensure full tax compliance with no hassle.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integrazioni/paid-memberships-pro/">
                                    <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php
            // Addon TO for italy
            if ('IT' === $shopCountry) : ?>
                <h3 style="padding: 0 15px;"><?php echo esc_html__('Endpoint:', WC_EL_INV_TEXTDOMAIN); ?></h3>

                <div class="d-flex">
                    <!-- sdi via pop --->
                    <div class="col-3">
                        <div title="<?php echo ! $statusSdiViaPop->active_integration ? esc_html__('not available',
                            WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                             class="tooltip-trigger card save-option-button <?php echo ! $statusSdiViaPop->active_integration || ($ficActive || $sdiPecActive || $arubaActive) ? 'disabled' : ''; ?> <?php if ($statusSdiViaPop->active_integration && $sdiPOPActive): ?>plugin-active<?php endif; ?>"
                             data-option-name="wc_el_inv-addon-sdi-via-pop"
                             data-option-value="<?php echo $statusSdiViaPop->active_integration && $sdiPOPActive ? 0 : 1 ?>">
                            <span class="integration_button"
                                  data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                  data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                            <img alt="sdi-via-pop"
                                 src="<?php echo WC_EL_INV_API_DOMAIN . "/endpoint-logo/integrazione-sdi-via-pop.jpg"; ?>">
                            <h5><?php echo _x('SdI (ufficiale)', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                            <p><?php echo _x('Invia le fatture allo SdI senza gestionali esterni: tutto da POP, in automatico.',
                                    'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                            <a target="_blank" href="https://popapi.io/integrazioni/sdi-ufficiale/">
                                <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                    WC_EL_INV_TEXTDOMAIN); ?>
                            </a>
                            <?php
                            $level = \WcElectronInvoice\Wizard::popGetUserLevel();
                            if (! $statusSdiViaPop->active_integration &&
                                \WcElectronInvoice\Wizard::isUserLevelGte($level, 'growth')) : ?>
                                <div class="custom-tooltip"><?php echo sprintf('%s <a href="https://help.popapi.io/come-attivare-invio-sdi-nativo/" target="_blank">%s</a></a>',
                                        __('Attiva prima l\'integrazione nel tuo account.', WC_EL_INV_TEXTDOMAIN),
                                        __('Scopri come', WC_EL_INV_TEXTDOMAIN)
                                    ); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <!-- aruba --->
                    <?php if (in_array('wc_el_inv-addon-aruba',
                        \WcElectronInvoice\Integrations::$addonPlugins)) : ?>
                        <div class="col-3">
                            <div title="<?php echo ! $statusAruba && 'prod' === WC_EL_INV_ENV || $ficActive || $sdiPecActive || $sdiPOPActive ? esc_html__('not available',
                                WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="card save-option-button <?php echo ! $statusAruba && 'prod' === WC_EL_INV_ENV || $ficActive || $sdiPecActive || $sdiPOPActive ? 'disabled' : ''; ?> <?php if ($arubaActive && class_exists('WooPoPToFattureAruba\Plugin')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-aruba"
                                 data-option-value="<?php echo $arubaActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                                <img alt="pop-aruba"
                                     src="<?php echo WC_EL_INV_API_DOMAIN . "/endpoint-logo/pop-aruba-business.jpg"; ?>">
                                <h5><?php echo _x('Aruba Business', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo _x('Invia le fatture ad Aruba Business dal tuo e-commerce, in modo conforme e automatico.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integrazioni/aruba-business/">
                                    <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <!-- fatture in cloud --->
                    <?php if (in_array('wc_el_inv-addon-fattureincloud',
                        \WcElectronInvoice\Integrations::$addonPlugins)) : ?>
                        <div class="col-3">
                            <div title="<?php echo ! $statusFic && 'prod' === WC_EL_INV_ENV || $sdiPecActive || $arubaActive || $sdiPOPActive ? esc_html__('not available',
                                WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="card save-option-button <?php echo ! $statusFic && 'prod' === WC_EL_INV_ENV || $sdiPecActive || $arubaActive || $sdiPOPActive ? 'disabled' : ''; ?> <?php if ($ficActive && class_exists('WooPoPToFattureInCloud\Plugin')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-fattureincloud"
                                 data-option-value="<?php echo $ficActive ? 0 : 1 ?>">
                            <span class="integration_button"
                                  data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                  data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                                <img alt="pop-fatture-in-cloud"
                                     src="<?php echo WC_EL_INV_API_DOMAIN . "/endpoint-logo/pop-fatture-in-cloud.jpg"; ?>">
                                <h5><?php echo _x('Fatture in Cloud', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo _x('Automatizza fatturazione, magazzino e invio allo SdI con POP e Fatture in Cloud.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integrazioni/fatture-in-cloud/">
                                    <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="d-flex">
                    <!-- fatture in cloud receipt --->
                    <?php if (in_array('wc_el_inv-addon-fattureincloud-receipts',
                        \WcElectronInvoice\Integrations::$addonPlugins)) : ?>
                        <div class="col-3">
                            <div title="<?php echo ! $statusFicRc && 'prod' === WC_EL_INV_ENV || ! $ficActive || $sdiPecActive || $arubaActive ? esc_html__('not available',
                                WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="card save-option-button <?php echo ! $statusFicRc && 'prod' === WC_EL_INV_ENV || ! $ficActive || $sdiPecActive || $arubaActive ? 'disabled' : ''; ?> <?php if ($ficActive && $ficReceiptActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_RECEIPTS_NAME')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-fattureincloud-receipts"
                                 data-option-value="<?php echo $ficReceiptActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                                <img alt="pop-fatture-in-cloud-corrispettivi"
                                     src="<?php echo WC_EL_INV_API_DOMAIN . "/endpoint-logo/integrazione-fic-corrispettivi.jpg"; ?>">
                                <h5><?php echo _x('Fatture in Cloud (corrispettivi)', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo _x('Genera corrispettivi dalle ricevute e-commerce con l’integrazione POP per Fatture in Cloud.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank"
                                   href="https://popapi.io/integrazioni/fatture-in-cloud-corrispettivi/">
                                    <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <!-- fatture in cloud stock --->
                    <?php if (in_array('wc_el_inv-addon-fattureincloud-stock',
                        \WcElectronInvoice\Integrations::$addonPlugins)) : ?>
                        <div class="col-3">
                            <div title="<?php echo ! $statusFicMs && 'prod' === WC_EL_INV_ENV || ! $ficActive || $sdiPecActive || $arubaActive ? esc_html__('not available',
                                WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="card save-option-button <?php echo ! $statusFicMs && 'prod' === WC_EL_INV_ENV || ! $ficActive || $sdiPecActive || $arubaActive ? 'disabled' : ''; ?> <?php if ($ficActive && $ficStockActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_STOCK_NAME')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-fattureincloud-stock"
                                 data-option-value="<?php echo $ficStockActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                                <img alt="pop-fatture-in-cloud-magazzino"
                                     src="<?php echo WC_EL_INV_API_DOMAIN . "/endpoint-logo/integrazione-fic-magazzino.jpg"; ?>">
                                <h5><?php echo _x('Fatture in Cloud (gestione magazzino)', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo _x('Sincronizza lo stock tra e-commerce e Fatture in Cloud ed elimina errori e doppioni.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank"
                                   href="https://popapi.io/integrazioni/fatture-in-cloud-gestione-magazzino/">
                                    <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                    <!-- sdi via pec --->
                    <?php if (in_array('wc_el_inv-addon-sdi-pec',
                        \WcElectronInvoice\Integrations::$addonPlugins)) : ?>
                        <div class="col-3">
                            <div title="<?php echo ! $statusSdiPec && 'prod' === WC_EL_INV_ENV || $ficActive || $arubaActive || $sdiPOPActive ? esc_html__('not available',
                                WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="card save-option-button <?php echo ! $statusSdiPec && 'prod' === WC_EL_INV_ENV || $ficActive || $arubaActive || $sdiPOPActive ? 'disabled' : ''; ?> <?php if ($sdiPecActive && class_exists('WooPoPToSdIPec\Plugin')): ?>plugin-active<?php endif; ?>"
                                 data-option-name="wc_el_inv-addon-sdi-pec"
                                 data-option-value="<?php echo $sdiPecActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"></span>
                                <img alt="pop-sdi-pec"
                                     src="<?php echo WC_EL_INV_API_DOMAIN . "/endpoint-logo/pop-sdi-pec.jpg"; ?>">
                                <h5><?php echo _x('SdI via PEC', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo _x('Invia le fatture via PEC allo SdI dal tuo e-commerce, con controllo e semplicità.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integrazioni/sdi-via-pec/">
                                    <span class="dashicons dashicons-arrow-right-alt"></span> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="help-center sidebar">
            <h3><a class="" href="https://help.popapi.io/"><span
                            class="dashicons dashicons-sos"></span> <?php echo esc_html_x('Help Center',
                        WC_EL_INV_TEXTDOMAIN); ?></a>
            </h3>

            <ol>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/introduzione/"><?php echo esc_html_x('Introduction',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/configurazione-generale/"><?php echo esc_html_x('General configuration',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/sdi-via-pop/"><?php echo esc_html_x('SdI via POP',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-fatture-in-cloud/"><?php echo esc_html_x('Fatture in Cloud Add-on',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-fatture-in-cloud-corrispettivi/"><?php echo esc_html_x('Fatture in Cloud Fees Add-on',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-fatture-in-cloud-magazzino/"><?php echo esc_html_x('Fatture in Cloud Warehouse Stock Add-on',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-sdi/"><?php echo esc_html_x('SdI via PEC Add-on',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-aruba/"><?php echo esc_html_x('Aruba Add-on',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/supporto/"><?php echo esc_html_x('Support',
                            'help_link', WC_EL_INV_TEXTDOMAIN); ?></a></li>
            </ol>
        </div>
    </div>
    <hr>
</div>

<?php
$localized = json_encode(array(
    'ajax_url' => admin_url('admin-ajax.php'),
    'nonce'    => wp_create_nonce('ajax_option_save_nonce'),
    'active'   => esc_html__('active', WC_EL_INV_TEXTDOMAIN),
    'mode'     => WC_EL_INV_ENV,
    'error'    => esc_html__("Error saving option.", WC_EL_INV_TEXTDOMAIN),
));
echo "<script type='text/javascript'>\n/* <![CDATA[ */\n";
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
echo "integration" . " = {$localized}\n";
echo "/* ]]> */</script>\n";
?>
<script id="integration">
    window.integration = integration || {};
    jQuery(document).ready(function ($) {
        if ('dev' === window.integration.mode) {
            console.log('window.integration', window.integration);
        }
        $(".save-option-button:not(.disabled) .integration_button").on("click", function () {
            const card = $(this).closest('.save-option-button');
            const optionName = card.data("option-name");
            const optionValue = card.data("option-value");
            card.addClass("loading");

            $.ajax({
                url: window.integration.ajax_url,
                method: "POST",
                data: {
                    action: "integration_save_option",
                    security: window.integration.nonce,
                    option_name: optionName,
                    option_value: optionValue,
                },
                success: function (response) {
                    if ('dev' === window.integration.mode) {
                        console.log('response', response);
                    }
                    if (response.success) {
                        let $module = $("[data-option-name='" + response.plugin + "']");
                        if ('dev' === window.integration.mode) {
                            console.log('module', $module);
                        }
                        if ("active" === response.status) {
                            $module.find('.active').remove();
                            $module.addClass('plugin-active').data('option-value', 0);

                            if (['wc_el_inv-addon-fattureincloud'].includes(response.plugin)) {
                                $("[data-option-name='wc_el_inv-addon-fattureincloud-stock']").removeClass('disabled');
                                $("[data-option-name='wc_el_inv-addon-fattureincloud-receipts']").removeClass('disabled');
                            }

                            if ([
                                'wc_el_inv-addon-fattureincloud',
                                'wc_el_inv-addon-aruba',
                                'wc_el_inv-addon-sdi-pec',
                                'wc_el_inv-addon-cozmos',
                                'wc_el_inv-addon-pmpro',
                                'wc_el_inv-addon-sdi-via-pop'
                            ].includes(response.plugin)) {
                                location.reload();
                            }
                        } else {
                            $module.find('.active').remove();
                            $module.removeClass('plugin-active').data('option-value', 1);

                            if ('wc_el_inv-addon-fattureincloud' === response.plugin) {
                                let $activeElemStock = $("[data-option-name='wc_el_inv-addon-fattureincloud-stock']");
                                let $activeElemReceipts = $("[data-option-name='wc_el_inv-addon-fattureincloud-receipts']");
                                $activeElemStock.find('.active').remove();
                                $activeElemReceipts.find('.active').remove();

                                $activeElemStock.removeClass('plugin-active').addClass('disabled').data('option-value', 1);
                                $activeElemReceipts.removeClass('plugin-active').addClass('disabled').data('option-value', 1);
                            }

                            if ([
                                'wc_el_inv-addon-fattureincloud',
                                'wc_el_inv-addon-aruba',
                                'wc_el_inv-addon-sdi-pec',
                                'wc_el_inv-addon-cozmos',
                                'wc_el_inv-addon-pmpro',
                                'wc_el_inv-addon-sdi-via-pop'
                            ].includes(response.plugin)) {
                                location.reload();
                            }
                        }
                    } else {
                        alert(response.message);
                    }
                },
                error: function () {
                    alert(window.integration.error);
                },
                complete: function () {
                    card.removeClass("loading");
                },
            });
        });
    });
</script>
