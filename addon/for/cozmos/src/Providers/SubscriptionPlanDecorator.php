<?php

namespace WooPoPCozmosLabsPMS\Providers;

defined('ABSPATH') || die('Not allowed.');

/**
 * Extends PMS_Subscription_Plan to declare properties that are set during
 * invoice item building, avoiding PHP 8.2 dynamic-property deprecation warnings.
 */
class SubscriptionPlanDecorator extends \PMS_Subscription_Plan
{
    /** @var float|int */
    public $total_tax = 0;

    /** @var int */
    public $qty_refunded_for_item = 0;

    /** @var int */
    public $order_id = 0;
}
