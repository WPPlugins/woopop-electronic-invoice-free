<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}
?>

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
    $shopCountry     = get_option('wc_el_inv-general_store_country', null);
    $allowedAddon    = \WcElectronInvoice\Plugin::allowedAddon();
    $list            = \WcElectronInvoice\Functions\getListKeyValue($allowedAddon, 'item_code', 'status');
    // Addon level >= pro
    $statusFic       = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-FIC', $list);
    $statusFicRc     = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-FIC-RC', $list);
    $statusFicMs     = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-FIC-MS', $list);
    $statusAruba     = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-AR', $list);
    $statusSdiPec    = \WcElectronInvoice\Functions\getActiveAddon('WP-POP-SDI-PEC', $list);
    // Addon level >= free
    $statusCozMosPms = \WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive();

    $ficActive        = boolval(get_option('wc_el_inv-addon-fattureincloud'));
    $ficStockActive   = boolval(get_option('wc_el_inv-addon-fattureincloud-stock'));
    $ficReceiptActive = boolval(get_option('wc_el_inv-addon-fattureincloud-receipts'));
    $sdiPecActive     = boolval(get_option('wc_el_inv-addon-sdi-pec'));
    $arubaActive      = boolval(get_option('wc_el_inv-addon-aruba'));
    $cozmosActive     = \WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive();
    ?>
    <div class="integration-wrapper">
        <div class="integration">
            <?php
            // Addon TO for italy
            if ('IT' === $shopCountry) : ?>
                <h3 style="padding: 0 15px;"><?php echo esc_html__('Addon TO:', WC_EL_INV_TEXTDOMAIN); ?></h3>
                <div class="d-flex">
                    <!-- fatture in cloud --->
                    <div class="col-3">
                        <a title="<?php echo ! $statusFic && 'prod' === WC_EL_INV_ENV ? esc_html__('not available',
                            WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"
                           class="save-option-button <?php echo ! $statusFic && 'prod' === WC_EL_INV_ENV || $sdiPecActive || $arubaActive ? 'disabled' : ''; ?> <?php if ($ficActive && class_exists('WooPoPToFattureInCloud\Plugin')): ?>plugin-active<?php endif; ?>"
                           data-option-name="wc_el_inv-addon-fattureincloud"
                           data-option-value="<?php echo $ficActive ? 0 : 1 ?>">
                            <?php if ($ficActive && class_exists('WooPoPToFattureInCloud\Plugin')): ?>
                                <span data-text="<?php esc_html_e('active', WC_EL_INV_TEXTDOMAIN) ?>"
                                      class="active"></span>
                            <?php endif; ?>
                            <img alt="pop-fatture-in-cloud" src="<?php echo WC_EL_INV_API_DOMAIN . "/marketplace/pop-fatture-in-cloud.jpg"; ?>">
                        </a>
                    </div>
                    <div class="col-3">
                        <a title="<?php echo ! $statusFicMs && 'prod' === WC_EL_INV_ENV ? esc_html__('not available',
                            WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"
                           class="save-option-button <?php echo ! $statusFicMs && 'prod' === WC_EL_INV_ENV || ! $ficActive || $sdiPecActive || $arubaActive ? 'disabled' : ''; ?> <?php if ($ficActive && $ficStockActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_STOCK_NAME')): ?>plugin-active<?php endif; ?>"
                           data-option-name="wc_el_inv-addon-fattureincloud-stock"
                           data-option-value="<?php echo $ficStockActive ? 0 : 1 ?>">
                            <?php if ($ficActive && $ficStockActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_STOCK_NAME')): ?>
                                <span data-text="<?php esc_html_e('active', WC_EL_INV_TEXTDOMAIN) ?>"
                                      class="active"></span>
                            <?php endif; ?>
                            <img alt="pop-fatture-in-cloud-magazzino"
                                 src="<?php echo WC_EL_INV_API_DOMAIN . "/marketplace/pop-fatture-in-cloud-magazzino.jpg"; ?>">
                        </a>
                    </div>
                    <div class="col-3">
                        <a title="<?php echo ! $statusFicRc && 'prod' === WC_EL_INV_ENV ? esc_html__('not available',
                            WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"
                           class="save-option-button <?php echo ! $statusFicRc && 'prod' === WC_EL_INV_ENV || ! $ficActive || $sdiPecActive || $arubaActive ? 'disabled' : ''; ?> <?php if ($ficActive && $ficReceiptActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_RECEIPTS_NAME')): ?>plugin-active<?php endif; ?>"
                           data-option-name="wc_el_inv-addon-fattureincloud-receipts"
                           data-option-value="<?php echo $ficReceiptActive ? 0 : 1 ?>">
                            <?php if ($ficActive && $ficReceiptActive && class_exists('WooPoPToFattureInCloud\Plugin') && defined('WP_FATT_CLOUD_RECEIPTS_NAME')): ?>
                                <span data-text="<?php esc_html_e('active', WC_EL_INV_TEXTDOMAIN) ?>"
                                      class="active"></span>
                            <?php endif; ?>
                            <img alt="pop-fatture-in-cloud-corrispettivi"
                                 src="<?php echo WC_EL_INV_API_DOMAIN . "/marketplace/pop-fatture-in-cloud-corrispettivi.jpg"; ?>">
                        </a>
                    </div>
                </div>
                <div class="d-flex">
                    <!-- sdi pec --->
                    <div class="col-3">
                        <a title="<?php echo ! $statusSdiPec && 'prod' === WC_EL_INV_ENV ? esc_html__('not available',
                            WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"
                           class="save-option-button <?php echo ! $statusSdiPec && 'prod' === WC_EL_INV_ENV || $ficActive || $arubaActive ? 'disabled' : ''; ?> <?php if ($sdiPecActive && class_exists('WooPoPToSdIPec\Plugin')): ?>plugin-active<?php endif; ?>"
                           data-option-name="wc_el_inv-addon-sdi-pec"
                           data-option-value="<?php echo $sdiPecActive ? 0 : 1 ?>">
                            <?php if ($sdiPecActive && class_exists('WooPoPToSdIPec\Plugin')): ?>
                                <span data-text="<?php esc_html_e('active', WC_EL_INV_TEXTDOMAIN) ?>"
                                      class="active"></span>
                            <?php endif; ?>
                            <img alt="pop-sdi-pec"
                                 src="<?php echo WC_EL_INV_API_DOMAIN . "/marketplace/pop-sdi-pec.jpg"; ?>">
                        </a>
                    </div>
                    <!-- aruba --->
                    <div class="col-3">
                        <a title="<?php echo ! $statusAruba && 'prod' === WC_EL_INV_ENV ? esc_html__('not available',
                            WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                           data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"
                           class="save-option-button <?php echo ! $statusAruba && 'prod' === WC_EL_INV_ENV || $ficActive || $sdiPecActive ? 'disabled' : ''; ?> <?php if ($arubaActive && class_exists('WooPoPToFattureAruba\Plugin')): ?>plugin-active<?php endif; ?>"
                           data-option-name="wc_el_inv-addon-aruba"
                           data-option-value="<?php echo $arubaActive ? 0 : 1 ?>">
                            <?php if ($arubaActive && class_exists('WooPoPToFattureAruba\Plugin')): ?>
                                <span data-text="<?php esc_html_e('active', WC_EL_INV_TEXTDOMAIN) ?>"
                                      class="active"></span>
                            <?php endif; ?>
                            <img alt="pop-aruba"
                                 src="<?php echo WC_EL_INV_API_DOMAIN . "/marketplace/pop-aruba.jpg"; ?>">
                        </a>
                    </div>
                </div>
            <?php endif; ?>
            <?php
            // Global Addon FOR
            if ($cozmosActive) : ?>
                <h3 style="padding: 0 15px;"><?php echo esc_html__('Addon FOR:', WC_EL_INV_TEXTDOMAIN); ?></h3>
                <div class="d-flex">
                    <!-- cozmos --->
                    <div class="col-3">
                        <a title="<?php echo esc_html__('active', WC_EL_INV_TEXTDOMAIN); ?>" class="plugin-active"
                           data-disable="<?php esc_html_e('active', WC_EL_INV_TEXTDOMAIN); ?>">
                            <img style="width:272px;height:196.84px;display:block;" alt="pop-cozmos" src="<?php echo WC_EL_INV_API_DOMAIN . "/marketplace/pop-paid-member-subscriptions.jpg"; ?>">
                        </a>
                    </div>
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
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/configurazione-generale/"><?php echo esc_html_x('General configuration',
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-fatture-in-cloud/"><?php echo esc_html_x('Fatture in Cloud Add-on',
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-fatture-in-cloud-corrispettivi/"><?php echo esc_html_x('Fatture in Cloud Fees Add-on',
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-fatture-in-cloud-magazzino/"><?php echo esc_html_x('Fatture in Cloud Warehouse Stock Add-on',
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-sdi/"><?php echo esc_html_x('SDI via PEC Add-on',
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/add-on-aruba/"><?php echo esc_html_x('Aruba Add-on',
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
                <li><a target="_blank"
                       href="https://help.popapi.io/category/supporto/"><?php echo esc_html_x('Support',
                            WC_EL_INV_TEXTDOMAIN); ?></a></li>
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
        $(".save-option-button:not(.disabled)").on("click", function () {
            const optionName = $(this).data("option-name");
            const optionValue = $(this).data("option-value");
            $(this).addClass("loading");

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
                            $module.addClass('plugin-active').prepend(
                                $("<span>", {
                                    "data-text": window.integration.active,
                                    "class": "active",
                                })
                            ).data('option-value', 0);

                            if (['wc_el_inv-addon-fattureincloud'].includes(response.plugin)) {
                                $("[data-option-name='wc_el_inv-addon-fattureincloud-stock']").removeClass('disabled');
                                $("[data-option-name='wc_el_inv-addon-fattureincloud-receipts']").removeClass('disabled');
                            }

                            if ([
                                'wc_el_inv-addon-fattureincloud',
                                'wc_el_inv-addon-aruba',
                                'wc_el_inv-addon-sdi-pec'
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
                                'wc_el_inv-addon-sdi-pec'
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
                    $(".save-option-button").removeClass("loading");
                },
            });
        });
    });
</script>
