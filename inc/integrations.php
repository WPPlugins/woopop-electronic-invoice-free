<?php

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}
?>

<div class="pop-integration-wrapper">
    <h1><?php \WcElectronInvoice\Functions\echoPopActionIcon('grid'); ?> <?php echo esc_html_x('All integrations', 'integration',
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
    $wc_el_inv_shopCountry      = get_option('wc_el_inv-general_store_country', null);
    $wc_el_inv_licenseKey       = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('license_key') ?: null;
    $wc_el_inv_uidOption        = (int)get_option('pop_account_user_id', false);
    $wc_el_inv_isWizardCompleted = ! empty($wc_el_inv_licenseKey) && $wc_el_inv_uidOption > 0;
    $wc_el_inv_preWizardMessage  = __('Complete the wizard to use this integration.', WC_EL_INV_TEXTDOMAIN);
    $wc_el_inv_isWooCommerceActive  = \WcElectronInvoice\Functions\isWooCommerceActive();
    $wc_el_inv_showWooEntrypoint    = true;
    $wc_el_inv_isCozmosActive      = \WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive();
    $wc_el_inv_isPmProActive       = \WcElectronInvoice\Functions\isPaidMembershipsProActive();
    // Plan no longer gates these two membership bridges — only whether the third-party
    // plugin they bridge into (Cozmos / Paid Memberships Pro) is itself active locally.
    $wc_el_inv_statusCozMosPms     = $wc_el_inv_isCozmosActive;
    $wc_el_inv_statusPMPro         = $wc_el_inv_isPmProActive;
    $wc_el_inv_hasCozmosEntrypoint = in_array('wc_el_inv-addon-cozmos', \WcElectronInvoice\Integrations::$addonOptions, true);
    $wc_el_inv_hasPmProEntrypoint  = in_array('wc_el_inv-addon-pmpro', \WcElectronInvoice\Integrations::$addonOptions, true);

    $wc_el_inv_czmActive        = boolval(get_option('wc_el_inv-addon-cozmos'));
    $wc_el_inv_pmProActive      = boolval(get_option('wc_el_inv-addon-pmpro'));
    $wc_el_inv_peppolPOPActive  = boolval(get_option('wc_el_inv-addon-peppol-via-pop'));

    $wc_el_inv_isItalyCountry     = 'IT' === $wc_el_inv_shopCountry;
    $wc_el_inv_isUblCountry       = \WcElectronInvoice\Integrations::isUblCountry((string) $wc_el_inv_shopCountry);
    // PEPPOL via POP
    $wc_el_inv_statusPEPPOLViaPop = \WcElectronInvoice\PeppolApi::getPEPPOLPOPIntegrationData();
    $wc_el_inv_activeInvoiceChannel = \WcElectronInvoice\Integrations::resolveActiveInvoiceChannel();
    $wc_el_inv_exclusiveInvoiceMessage = __('This site can use only one invoice channel at a time. Disable the current channel before enabling another one.', WC_EL_INV_TEXTDOMAIN);
    $wc_el_inv_hasExclusiveInvoiceConflict = static function (string $channel) use ($wc_el_inv_activeInvoiceChannel): bool {
        return \WcElectronInvoice\Integrations::CHANNEL_NONE !== $wc_el_inv_activeInvoiceChannel &&
               $wc_el_inv_activeInvoiceChannel !== $channel;
    };
    $wc_el_inv_peppolConflict    = $wc_el_inv_hasExclusiveInvoiceConflict(\WcElectronInvoice\Integrations::CHANNEL_PEPPOL);
    // Cards of the invoice channels this package does not target (SdI and its add-ons, KSeF, Zoho): their
    // state, cards and help links live in inc/other-channels, which a channel-vertical package leaves out.
    if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
        include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/integrations-state.php');
    }

    $wc_el_inv_peppolState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
        [! $wc_el_inv_isUblCountry || $wc_el_inv_isItalyCountry, esc_html__('You cannot activate PEPPOL (official): the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
        [$wc_el_inv_peppolConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
        [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
        [! $wc_el_inv_statusPEPPOLViaPop->peppol_integration, sprintf('%s <a href="%s" target="_blank">%s</a>',
            esc_html__('Activate the integration in your account first.', WC_EL_INV_TEXTDOMAIN),
            esc_url(\WcElectronInvoice\Functions\docsUrl('guides/integrations/peppol/')),
            esc_html__('Learn how', WC_EL_INV_TEXTDOMAIN)
        )],
    ]);

    /**
     * PMPro/Cozmos are membership bridges, not invoice-channel endpoints: the
     * wizard/POP-account plan no longer gates them (see comment above), only
     * whether the third-party plugin they bridge into is active locally. So
     * unlike the endpoint cards above, wizard completion isn't a real
     * blocking reason here - it only changes which message is shown once the
     * card is already disabled for the real reason (plugin not active).
     */
    $wc_el_inv_pmProMessage = ! $wc_el_inv_isWizardCompleted
        ? esc_html($wc_el_inv_preWizardMessage)
        : sprintf('%s <a href="%s" target="_blank">%s</a>',
            esc_html__('Activate the related plugin first.', WC_EL_INV_TEXTDOMAIN),
            esc_url(\WcElectronInvoice\Functions\integrationPageUrl('paid-memberships-pro')),
            esc_html__('Learn how', WC_EL_INV_TEXTDOMAIN)
        );
    $wc_el_inv_pmProState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
        [! $wc_el_inv_statusPMPro, $wc_el_inv_pmProMessage],
    ]);

    $wc_el_inv_cozmosMessage = ! $wc_el_inv_isWizardCompleted
        ? esc_html($wc_el_inv_preWizardMessage)
        : sprintf('%s <a href="%s" target="_blank">%s</a>',
            esc_html__('Activate the related plugin first.', WC_EL_INV_TEXTDOMAIN),
            esc_url(\WcElectronInvoice\Functions\integrationPageUrl('paid-member-subscriptions')),
            esc_html__('Learn how', WC_EL_INV_TEXTDOMAIN)
        );
    $wc_el_inv_cozmosState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
        [! $wc_el_inv_statusCozMosPms, $wc_el_inv_cozmosMessage],
    ]);
    ?>
    <div class="integration-wrapper">
        <div class="integration">
            <?php
            // Global Addon Entrypoint
            if ($wc_el_inv_showWooEntrypoint || $wc_el_inv_hasCozmosEntrypoint || $wc_el_inv_hasPmProEntrypoint) : ?>
                <h3 style="padding: 0 15px;"><?php echo esc_html__('Entrypoint:', WC_EL_INV_TEXTDOMAIN); ?></h3>
                <div class="d-flex">
                    <!-- woocommerce --->
                    <div class="col-3">
                        <div title="<?php echo ! $wc_el_inv_isWooCommerceActive ? esc_html__('not available',
                            WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                             class="tooltip-trigger card <?php echo ! $wc_el_inv_isWooCommerceActive ? 'disabled' : 'plugin-active'; ?>">
                            <img alt="pop-woocommerce"
                                 src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-woocommerce.jpg'); ?>">
                            <h5><?php echo esc_html__('WooCommerce', WC_EL_INV_TEXTDOMAIN); ?></h5>
                            <p><?php echo esc_html_x('POP was born on WooCommerce and knows it deeply: manage the entire e-invoicing cycle.',
                                    'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                            <a target="_blank" href="https://popapi.io/integration/woocommerce/">
                                <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                    WC_EL_INV_TEXTDOMAIN); ?>
                            </a>
                        </div>
                    </div>
                    <!-- pmpro --->
                    <?php if ($wc_el_inv_hasPmProEntrypoint) : ?>
                        <div class="col-3">
                            <div title="<?php echo $wc_el_inv_pmProState->disabled ?
                                esc_html__('not available', WC_EL_INV_TEXTDOMAIN) :
                                esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                 data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_pmProState->disabled ? 'disabled' : '';
                                 echo $wc_el_inv_pmProActive && class_exists('POPxPMPro\Plugin') ? 'plugin-active' : ''; ?>"
                                 data-option-name="wc_el_inv-addon-pmpro"
                                 data-option-value="<?php echo $wc_el_inv_pmProActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_pmProActive && class_exists('POPxPMPro\Plugin')) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                                <img alt="pop-pmpro"
                                     src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-paid-memberships-pro.jpg'); ?>">
                                <h5><?php echo esc_html_x('Paid Memberships Pro', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo esc_html_x('Automate e-invoicing for your WordPress subscriptions and ensure full tax compliance with no hassle.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integration/paid-memberships-pro/">
                                    <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                                <?php if ($wc_el_inv_pmProState->tooltipHtml) : ?>
                                    <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_pmProState->tooltipHtml); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <!-- cozmos --->
                    <?php if ($wc_el_inv_hasCozmosEntrypoint) : ?>
                        <div class="col-3">
                            <div title="<?php echo $wc_el_inv_cozmosState->disabled ?
                                esc_html__('not available', WC_EL_INV_TEXTDOMAIN) :
                                esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                                 data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                 data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"
                                 class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_cozmosState->disabled ? 'disabled' : '';
                                 echo $wc_el_inv_czmActive && class_exists('WooPoPCozmosLabsPMS\Plugin') ? 'plugin-active' : ''; ?>"
                                 data-option-name="wc_el_inv-addon-cozmos"
                                 data-option-value="<?php echo $wc_el_inv_czmActive ? 0 : 1 ?>">
                                <span class="integration_button"
                                      data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                      data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_czmActive && class_exists('WooPoPCozmosLabsPMS\Plugin')) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                                <img alt="pop-cozmos"
                                     src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-paid-member-subscriptions.jpg'); ?>">
                                <h5><?php echo esc_html_x('Paid Member Subscriptions', 'integration_info',
                                        WC_EL_INV_TEXTDOMAIN); ?></h5>
                                <p><?php echo esc_html_x('Automate e-invoicing for your subscriptions and manage everything from WordPress, with a single tool.',
                                        'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                                <a target="_blank" href="https://popapi.io/integration/paid-member-subscriptions/">
                                    <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                        WC_EL_INV_TEXTDOMAIN); ?>
                                </a>
                                <?php if ($wc_el_inv_cozmosState->tooltipHtml) : ?>
                                    <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_cozmosState->tooltipHtml); ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
                <h3 style="padding: 0 15px;"><?php echo esc_html__('Endpoint:', WC_EL_INV_TEXTDOMAIN); ?></h3>

                <?php if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
                    include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/integrations-cards.php');
                } ?>
            <?php // Addon Endpoint for UBL countries and PL country (KSeF) ?>
                <div class="d-flex">
                    <!-- peppol via pop --->
                    <div class="col-3">
                        <div title="<?php echo $wc_el_inv_peppolState->disabled ? esc_html__('not available', WC_EL_INV_TEXTDOMAIN) : esc_html__('available', WC_EL_INV_TEXTDOMAIN); ?>"
                             class="tooltip-trigger card save-option-button <?php echo $wc_el_inv_peppolState->disabled ? 'disabled' : ''; ?> <?php if ($wc_el_inv_statusPEPPOLViaPop->peppol_integration && $wc_el_inv_peppolPOPActive): ?>plugin-active<?php endif; ?>"
                             data-option-name="wc_el_inv-addon-peppol-via-pop"
                             data-option-value="<?php echo $wc_el_inv_statusPEPPOLViaPop->peppol_integration && $wc_el_inv_peppolPOPActive ? 0 : 1 ?>">
                            <span class="integration_button"
                                  data-enable="<?php esc_html_e('Activate', WC_EL_INV_TEXTDOMAIN); ?>"
                                  data-disable="<?php esc_html_e('Deactivate', WC_EL_INV_TEXTDOMAIN); ?>"><?php echo ($wc_el_inv_statusPEPPOLViaPop->peppol_integration && $wc_el_inv_peppolPOPActive) ? esc_html__('Deactivate', WC_EL_INV_TEXTDOMAIN) : esc_html__('Activate', WC_EL_INV_TEXTDOMAIN); ?></span>
                            <img alt="pop-peppol"
                                 src="<?php echo esc_url(WC_EL_INV_URL . 'assets/images/integrations/pop-peppol.jpg'); ?>">
                            <h5><?php echo esc_html_x('PEPPOL (official)', 'integration_info', WC_EL_INV_TEXTDOMAIN); ?></h5>
                            <p><?php echo esc_html_x('Send invoices through the PEPPOL network without external management software: everything directly from POP, automatically.',
                                    'integration_info', WC_EL_INV_TEXTDOMAIN); ?></p>
                            <a target="_blank" href="https://popapi.io/integration/peppol/">
                                <?php \WcElectronInvoice\Functions\echoPopActionIcon('arrow-right'); ?> <?php echo esc_html__('Documentation',
                                    WC_EL_INV_TEXTDOMAIN); ?>
                            </a>
                            <?php if ($wc_el_inv_peppolState->tooltipHtml) : ?>
                                <div class="custom-tooltip"><?php echo wp_kses_post($wc_el_inv_peppolState->tooltipHtml); ?></div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (\WcElectronInvoice\Functions\packageShips('other-channels')) {
                        include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/integrations-cards-extra.php');
                    } ?>
                </div>
        </div>
        <div class="help-center sidebar">
            <h3><a class="" target="_blank" href="<?php echo esc_url(\WcElectronInvoice\Functions\docsUrl()); ?>"><?php \WcElectronInvoice\Functions\echoPopActionIcon('help'); ?> <?php echo esc_html__('Help Center',
                        WC_EL_INV_TEXTDOMAIN); ?></a>
            </h3>

            <?php
            // Help links, in order. The ones of the channels this package does not target come from
            // inc/other-channels (integrations-help.php): 'after_pmpro' and 'after_webhook' are the links
            // that go after the Paid Memberships Pro one and after the Webhook one.
            $wc_el_inv_otherHelpLinks = \WcElectronInvoice\Functions\packageShips('other-channels')
                ? include \WcElectronInvoice\Plugin::getPluginDirPath('/inc/other-channels/integrations-help.php')
                : [];
            $wc_el_inv_helpLinks      = [
                'intro'    => ['guides/getting-started/', _x('Introduction', 'help_link', WC_EL_INV_TEXTDOMAIN)],
                'config'   => ['guides/configuration/', _x('General configuration', 'help_link', WC_EL_INV_TEXTDOMAIN)],
                'pmpro'    => ['guides/integrations/paid-memberships-pro/', _x('Paid Memberships Pro', 'help_link', WC_EL_INV_TEXTDOMAIN)],
                'peppol'   => ['guides/integrations/peppol/', _x('PEPPOL', 'help_link', WC_EL_INV_TEXTDOMAIN)],
                'webhook'  => ['guides/integrations/webhook/', _x('Webhook', 'help_link', WC_EL_INV_TEXTDOMAIN)],
                'support'  => ['guides/troubleshooting/', _x('Support', 'help_link', WC_EL_INV_TEXTDOMAIN)],
            ];
            $wc_el_inv_helpOrder = array_merge(
                ['intro', 'config', 'pmpro'],
                array_keys($wc_el_inv_otherHelpLinks['after_pmpro'] ?? []),
                ['peppol', 'webhook'],
                array_keys($wc_el_inv_otherHelpLinks['after_webhook'] ?? []),
                ['support']
            );
            $wc_el_inv_helpLinks = array_merge($wc_el_inv_helpLinks, $wc_el_inv_otherHelpLinks['after_pmpro'] ?? [], $wc_el_inv_otherHelpLinks['after_webhook'] ?? []);
            ?>
            <ol>
                <?php foreach ($wc_el_inv_helpOrder as $wc_el_inv_helpKey) : ?>
                    <li><a target="_blank"
                           href="<?php echo esc_url(\WcElectronInvoice\Functions\docsUrl($wc_el_inv_helpLinks[$wc_el_inv_helpKey][0])); ?>"><?php echo esc_html($wc_el_inv_helpLinks[$wc_el_inv_helpKey][1]); ?></a></li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
    <hr>
</div>
