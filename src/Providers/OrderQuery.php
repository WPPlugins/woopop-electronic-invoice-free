<?php

namespace WcElectronInvoice\Providers;

defined('ABSPATH') || die('Not allowed.');

class OrderQuery
{

    /**
     * @var OrdersProviderAbstract[]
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
    public function getProvidersOrders(array $args = array())
    {
	    if ( ! empty( $args['limit'] ) && $args['limit'] == - 1 ) {
		    $args['limit'] = apply_filters( 'wc_el_inv-list-orders-limit-max', 500 );
	    }
		
        /**
         * Enqueue all order providers
         *
         * @hook wc_el_inv-enquque_data_providers
         *
         * @param OrdersProviderAbstract $this
         *
         * @return void
         */
        do_action('wc_el_inv-enqueue_orders_provider', $this);

        $orders = array();

        foreach ($this->ordersProviders as $provider) {

            foreach ($provider->getOrders($args) as $order) {
				$orders[] = $order;
            }
        }

        return $orders;
    }

    /**
     * Get order by id and provider name
     *
     * @param int $order_id
     * @param string|OrdersProviderAbstract $provider
     *
     * @return OrderAbstract|null
     */
    public function getProviderOrder($order_id, $provider)
    {
        /**
         * Enqueue all order providers
         *
         * @hook wc_el_inv-enquque_data_providers
         *
         * @param OrdersProviderAbstract $this
         *
         * @return void
         */
        do_action('wc_el_inv-enqueue_orders_provider', $this);


		// TODO: POP 7.0 should support provider name as string (only) and fail if provider is not provided.
	    if ( empty( $provider ) ) {
		    $provider = 'woocommerce';
	    }
		
		if( is_string( $provider ) ){
			$provider = $this->get_provider( $provider );
		}

	    if ( $provider ) {
		    return $provider->getOrder( $order_id );
	    }

        // Get provider from orders
	    // Codice subottimale. Disattivato.
	    /*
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
	    */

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
	    $this->ordersProviders[ $provider->name() ] = $provider;
    }

    /**
     * Return providers list
     *
     * @return OrdersProviderAbstract[]
     */
    public function get_providers()
    {
        return $this->ordersProviders;
    }

	/**
	 * Return a single provider
	 * 
	 * @param string $provider_name
	 *
	 * @return OrdersProviderAbstract|null
	 */
	public function get_provider( $provider_name ){
		return $this->ordersProviders[ $provider_name ] ?? null;
	}

}
