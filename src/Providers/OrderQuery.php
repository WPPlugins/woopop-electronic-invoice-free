<?php

namespace WcElectronInvoice\Providers;

defined('ABSPATH') || die('Not allowed.');

class OrderQuery
{

    /**
     * @var OrdersProvider[]
     */
    private $ordersProviders = [];

    /**
     * @var OrderQuery $instance
     *
     */
    private static $instance;

    /**
     * Get all orders from all providers
     *
     * @param array $args
     *
     * @return OrderAbstract[]
     */
    public function getOrders(array $args = array())
    {
        /**
         * Enqueue all order providers
         *
         * @hook wc_el_inv-enquque_data_providers
         *
         * @param OrdersProvider $this
         *
         * @return void
         */
        do_action('wc_el_inv-enqueue_orders_provider', $this);

        $orders = array();

        foreach ($this->ordersProviders as $provider) {

            foreach ($provider->getOrders($args) as $order) {
                array_push($orders, $order);
            }
        }

        return $orders;
    }

    /**
     * Get order by id and provider name
     *
     * @param $order_id
     * @param $provider_name
     *
     * @return OrderAbstract|null
     */
    public function getOrder($order_id, $provider_name)
    {
        /**
         * Enqueue all order providers
         *
         * @hook wc_el_inv-enquque_data_providers
         *
         * @param OrdersProvider $this
         *
         * @return void
         */
        do_action('wc_el_inv-enqueue_orders_provider', $this);

        foreach ($this->ordersProviders as $provider) {
            if ($provider->name() === $provider_name) {
                return $provider->getOrder($order_id);
            }
        }

        // Get provider from orders
        if(! $provider_name) {
            foreach ($this->ordersProviders as $provider) {
                $orders = self::getOrders();
                foreach ($orders as $order) {
                    if ($order->get_id() == $order_id) {
                        return $provider->getOrder($order_id, $provider->name());
                    }
                }
            }
        }

        return null;
    }

    /**
     * Return a single instance of OrderQuery
     *
     * @return OrderQuery
     */
    public static function instance()
    {
        if (! isset(self::$instance)) {
            self::$instance = new OrderQuery();
        }

        return self::$instance;
    }

    /**
     * Register a data provider
     *
     * @param OrdersProviderAbstract $provider
     *
     * @return void
     */
    public function register_provider($provider)
    {
        if (! in_array($provider->name(), $this->ordersProviders) &&
            ! in_array($provider, $this->ordersProviders)
        ) {
            $this->ordersProviders[] = $provider;
        }
    }

    /**
     * Return providers list
     *
     * @return OrdersProvider[]
     */
    public function get_providers()
    {
        return $this->ordersProviders;
    }

}
