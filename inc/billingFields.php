<?php
// billingField for WooCommerce
if (\WcElectronInvoice\Functions\isWooCommerceActive()) {
    include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/wc/billingFields.php');
}  // billingField for Cozmoslabs PaidMember Subscriptions
elseif (\WcElectronInvoice\Functions\isCozmoslabsPaidMemberSubscriptionsActive()) {
    include_once \WcElectronInvoice\Plugin::getPluginDirPath('/inc/cozmoslabs-pms/billingFields.php');
}

/**
 * Billing fields
 * @var array $billingFields
 */
return apply_filters( 'wc_el_inv-billing_fields', [] );
