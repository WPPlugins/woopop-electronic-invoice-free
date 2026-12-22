<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}
if ( \WcElectronInvoice\Functions\isWooCommerceActive() ) {
	include_once \WcElectronInvoice\Plugin::getPluginDirPath( '/inc/wc/billingFields.php' );
} elseif ( \WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive() ) {
	include_once \WcElectronInvoice\Plugin::getPluginDirPath( '/addon/for/cozmos/inc/billingFields.php' );
}elseif( \WcElectronInvoice\Functions\isPaidMembershipsProActive() ) {
	include_once \WcElectronInvoice\Plugin::getPluginDirPath( '/addon/for/pmpro/inc/billingFields.php' );
}

/**
 * Billing fields
 * @var array $billingFields
 */
return apply_filters( 'wc_el_inv-billing_fields', [] );
