<?php
if (! defined('ABSPATH')) {
exit; // Exit if accessed directly.
}

// State of the integration cards of the invoice channels this package does not target (SdI and its
// add-ons, KSeF, Zoho). Included by inc/integrations.php in its own scope, after the shared variables
// ($wc_el_inv_shopCountry, $wc_el_inv_isWizardCompleted, $wc_el_inv_preWizardMessage, ...) are set.

$wc_el_inv_ficActive        = boolval(get_option('wc_el_inv-addon-fattureincloud'));
$wc_el_inv_ficStockActive   = boolval(get_option('wc_el_inv-addon-fattureincloud-stock'));
$wc_el_inv_ficReceiptActive = boolval(get_option('wc_el_inv-addon-fattureincloud-receipts'));
$wc_el_inv_sdiPecActive     = boolval(get_option('wc_el_inv-addon-sdi-pec'));
$wc_el_inv_arubaActive      = boolval(get_option('wc_el_inv-addon-aruba'));
$wc_el_inv_sdiPOPActive     = boolval(get_option('wc_el_inv-addon-sdi-via-pop'));
$wc_el_inv_ksefPOPActive    = boolval(get_option('wc_el_inv-addon-ksef-via-pop'));
$wc_el_inv_zohoPOPActive    = boolval(get_option('wc_el_inv-addon-zoho-via-pop'));

// Sdi via POP
$wc_el_inv_statusSdiViaPop = \WcElectronInvoice\InvoiceApi::getSdiPOPIntegrationData();
// KSeF via POP
$wc_el_inv_statusKSeFViaPop = \WcElectronInvoice\Functions\targetHidesChannel('ksef')
    ? (object)['active_plugin_integration' => false, 'ksef_integration' => false, 'live_integration' => false, 'sandbox_integration' => false]
    : \WcElectronInvoice\KsefApi::getKsefPOPIntegrationData();
// Zoho via POP
$wc_el_inv_statusZohoViaPop = \WcElectronInvoice\OtherChannels::zohoData();
$wc_el_inv_sanMarinoSupport   = \WcElectronInvoice\Functions\sanMarinoSupport();
$wc_el_inv_isItalyEndpointCountry = $wc_el_inv_isItalyCountry || 'SM' === $wc_el_inv_sanMarinoSupport->shopCountry;
$wc_el_inv_isPolandCountry    = \WcElectronInvoice\Integrations::isKsefCountryContext($wc_el_inv_shopCountry);
// Channel-vertical build: hide the endpoint cards for other channels entirely
// (they can never be enabled here - canEnableAddonOption() already refuses - so a
// greyed-out card is just noise). No-op in the core plugin.
$wc_el_inv_hideSdiEndpoints  = \WcElectronInvoice\Functions\targetHidesChannel('sdi');
$wc_el_inv_hideKsefEndpoints = \WcElectronInvoice\Functions\targetHidesChannel('ksef');
$wc_el_inv_hideZohoEndpoint  = \WcElectronInvoice\Functions\targetHidesChannel('zoho');
$wc_el_inv_sdiPopConflict    = $wc_el_inv_hasExclusiveInvoiceConflict(\WcElectronInvoice\Integrations::CHANNEL_SDIPOP);
$wc_el_inv_arubaConflict     = $wc_el_inv_hasExclusiveInvoiceConflict(\WcElectronInvoice\Integrations::CHANNEL_ARUBA);
$wc_el_inv_ficConflict       = $wc_el_inv_hasExclusiveInvoiceConflict(\WcElectronInvoice\Integrations::CHANNEL_FIC);
$wc_el_inv_sdiPecConflict    = $wc_el_inv_hasExclusiveInvoiceConflict(\WcElectronInvoice\Integrations::CHANNEL_SDIPEC);
$wc_el_inv_ksefConflict      = $wc_el_inv_hasExclusiveInvoiceConflict(\WcElectronInvoice\Integrations::CHANNEL_KSEF);
$wc_el_inv_zohoConflict      = $wc_el_inv_hasExclusiveInvoiceConflict(\WcElectronInvoice\Integrations::CHANNEL_ZOHO);


/**
 * Card disabled/tooltip state, most permanent reason first: a country
 * mismatch stays true no matter what the user does next, so it must win
 * over "complete the wizard" — otherwise completing the wizard would not
 * even fix the problem. Conflict and wizard-completion come next
 * (resolvable, but not yet resolved); "activate in your POP account"
 * dependency messages are last, since they only make sense once
 * everything above is already clear.
 */
$wc_el_inv_sdiPopState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [! $wc_el_inv_isItalyEndpointCountry, esc_html__('You cannot activate SdI (official): the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
    [$wc_el_inv_sdiPopConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
    [! $wc_el_inv_statusSdiViaPop->active_integration, sprintf('%s <a href="%s" target="_blank">%s</a>',
        esc_html__('Activate the integration in your account first.', WC_EL_INV_TEXTDOMAIN),
        esc_url(\WcElectronInvoice\Functions\docsUrl('guides/integrations/sdi-via-pop/')),
        esc_html__('Learn how', WC_EL_INV_TEXTDOMAIN)
    )],
]);

$wc_el_inv_arubaState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [! $wc_el_inv_isItalyEndpointCountry, esc_html__('You cannot activate Aruba Business: the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
    [$wc_el_inv_arubaConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
]);

$wc_el_inv_ficState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [! $wc_el_inv_isItalyEndpointCountry, esc_html__('You cannot activate Fatture in Cloud: the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
    [$wc_el_inv_ficConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
]);

$wc_el_inv_ficRcState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [! $wc_el_inv_isItalyEndpointCountry, esc_html__('You cannot activate Fatture in Cloud (receipts): the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
    [$wc_el_inv_ficConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
    [! $wc_el_inv_ficActive, esc_html__('Activate Fatture in Cloud first to enable this add-on.', WC_EL_INV_TEXTDOMAIN)],
]);

$wc_el_inv_ficMsState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [! $wc_el_inv_isItalyEndpointCountry, esc_html__('You cannot activate Fatture in Cloud (warehouse management): the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
    [$wc_el_inv_ficConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
    [! $wc_el_inv_ficActive, esc_html__('Activate Fatture in Cloud first to enable this add-on.', WC_EL_INV_TEXTDOMAIN)],
]);

$wc_el_inv_sdiPecState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [! $wc_el_inv_isItalyEndpointCountry, esc_html__('You cannot activate SdI via PEC: the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
    [$wc_el_inv_sdiPecConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
]);



$wc_el_inv_ksefState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [! $wc_el_inv_isPolandCountry, esc_html__('You cannot activate KSeF (official): the country configured for this account does not support this endpoint.', WC_EL_INV_TEXTDOMAIN)],
    [$wc_el_inv_ksefConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
    [! $wc_el_inv_statusKSeFViaPop->ksef_integration, sprintf('%s <a href="%s" target="_blank">%s</a>',
        esc_html__('Activate the integration in your account first.', WC_EL_INV_TEXTDOMAIN),
        esc_url(\WcElectronInvoice\Functions\docsUrl('guides/integrations/ksef/')),
        esc_html__('Learn how', WC_EL_INV_TEXTDOMAIN)
    )],
]);

$wc_el_inv_zohoState = \WcElectronInvoice\Admin\IntegrationCardState::resolve([
    [$wc_el_inv_zohoConflict, esc_html($wc_el_inv_exclusiveInvoiceMessage)],
    [! $wc_el_inv_isWizardCompleted, esc_html($wc_el_inv_preWizardMessage)],
    [! $wc_el_inv_statusZohoViaPop->zoho_integration, sprintf('%s <a href="%s" target="_blank">%s</a>',
        esc_html__('Activate and connect Zoho in your POP account first.', WC_EL_INV_TEXTDOMAIN),
        esc_url('https://popapi.io/integration/zoho/'),
        esc_html__('Learn how', WC_EL_INV_TEXTDOMAIN)
    )],
]);
