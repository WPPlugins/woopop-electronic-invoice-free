<?php

namespace POPxPMPro\Providers;

use WcElectronInvoice\Providers\OrdersProviderAbstract;

defined( 'ABSPATH' ) || die( 'Not allowed.' );

class OrdersProvider extends OrdersProviderAbstract {

    /**
     * @inheritDoc
     */
    public function getOrders( $args = array(), $onlyCount = false ) {
        global $wpdb;

        $orders      = array();
        $orderType   = '';

        if ( empty( $args ) ) {
            $args = array(
                'status' => OrdersProviderAbstract::ORDERS_DEFAULT_LIST_STATUSES
            );
        }

        $args = array_merge(
            array(
                'status'  => OrdersProviderAbstract::ORDERS_DEFAULT_LIST_STATUSES,
                'orderby' => 'date',
                'order'   => 'DESC',
                'limit'   => -1,
            ),
            $args
        );

        $args = $this->mapArgs( $args );
        if ( isset( $args['type'] ) ) {
            $orderType = sanitize_key( (string) $args['type'] );
        }

        // PMS order query extracts payments using only one status
        // so we need to query for each status separately
        // and merge the results
        foreach ( $args['status'] as $status ) {
            // TODO should also include refunded orders?
            // $status (and the timestamp bounds below) can trace back to an
            // unsanitized admin list-page filter value (FILTER_UNSAFE_RAW), so they
            // go through %s/%d placeholders via $wpdb->prepare(), nested directly in
            // the get_col() call - not just esc_sql()'d into a pre-built string,
            // which Plugin Check's PreparedSQL sniff (rightly) does not accept here.
            $conditions = [ 'status = %s' ];
            $queryArgs  = [ $status ];

            if ( ! empty( $args['timestamp'] ) && ! is_array($args['timestamp']) ) {
                $conditions[] = 'timestamp >= %s';
                $queryArgs[]  = $args['timestamp'];
            } elseif(! empty( $args['timestamp'] )) {
                $start = isset( $args['timestamp'][0] ) ? $args['timestamp'][0] : null;
                $end = isset( $args['timestamp'][1] ) ? $args['timestamp'][1] : null;
                if($start) {
                    $conditions[] = 'timestamp >= %s';
                    $queryArgs[]  = $start;
                }
                if($end) {
                    $conditions[] = 'timestamp <= %s';
                    $queryArgs[]  = $end;
                }
            }
            $this->addCompletedDateConditions( $args, $conditions, $queryArgs );
            // $where is only ever a join of literal SQL fragments and %s/%d
            // placeholder tokens from $conditions above - never raw data - so
            // interpolating it into the query template that $wpdb->prepare() below
            // receives is safe; PHPCS's PreparedSQL sniff still flags this as a
            // warning because it can't verify that statically.
            $where = implode( ' AND ', $conditions );

            $queryArgs[] = intval( $args['limit'] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- querying a third-party plugin's own custom table (not a WP core table with object-cache support); already fully parameterized via $wpdb->prepare()
            $orders_ids  = $wpdb->get_col( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- verified safe: built only from literal SQL fragments and %s/%d placeholders (never raw user data), or a column and direction taken from the fixed list of orderByClause()
                "SELECT id FROM {$wpdb->prefix}pmpro_membership_orders WHERE {$where} ORDER BY " . esc_sql( $this->orderByClause( $args ) ) . " LIMIT %d",
                ...$queryArgs
            ) );

            foreach ( $orders_ids as $order_id ) {
                $order = $this->getOrder( $order_id );
                if ( ! $order ) {
                    continue;
                }

                if ( 'shop_order_refund' === $orderType ) {
                    foreach ( $order->get_refunds() as $refund ) {
                        $orders[] = $refund;
                    }
                    continue;
                }

                $orders[] = $order;

                if ( '' === $orderType ) {
                    foreach ( $order->get_refunds() as $refund ) {
                        $orders[] = $refund;
                    }
                }
            }
        }

        return $orders;
    }

    /**
     * @inheritDoc
     */
    public function getOrderSummaries( $args = array() ) {
        global $wpdb;

        $summaries    = array();
        $orderType    = '';
        $summaryIndex = array();

        if ( empty( $args ) ) {
            $args = array(
                'status' => OrdersProviderAbstract::ORDERS_DEFAULT_LIST_STATUSES
            );
        }

        $args = array_merge(
            array(
                'status'  => OrdersProviderAbstract::ORDERS_DEFAULT_LIST_STATUSES,
                'orderby' => 'date',
                'order'   => 'DESC',
                'limit'   => -1,
            ),
            $args
        );

        $args = $this->mapArgs( $args );
        if ( isset( $args['type'] ) ) {
            $orderType = sanitize_key( (string) $args['type'] );
        }

        foreach ( $args['status'] as $status ) {
            // $status (and the timestamp bounds below) can trace back to an
            // unsanitized admin list-page filter value (FILTER_UNSAFE_RAW), so they
            // go through %s/%d placeholders via $wpdb->prepare(), nested directly in
            // the get_col() call - not just esc_sql()'d into a pre-built string,
            // which Plugin Check's PreparedSQL sniff (rightly) does not accept here.
            $conditions = [ 'status = %s' ];
            $queryArgs  = [ $status ];

            if ( ! empty( $args['timestamp'] ) && ! is_array( $args['timestamp'] ) ) {
                $conditions[] = 'timestamp >= %s';
                $queryArgs[]  = $args['timestamp'];
            } elseif ( ! empty( $args['timestamp'] ) ) {
                $start = isset( $args['timestamp'][0] ) ? $args['timestamp'][0] : null;
                $end = isset( $args['timestamp'][1] ) ? $args['timestamp'][1] : null;
                if ( $start ) {
                    $conditions[] = 'timestamp >= %s';
                    $queryArgs[]  = $start;
                }
                if ( $end ) {
                    $conditions[] = 'timestamp <= %s';
                    $queryArgs[]  = $end;
                }
            }
            $this->addCompletedDateConditions( $args, $conditions, $queryArgs );

            if ( ! empty( $args['include'] ) && is_array( $args['include'] ) ) {
                $conditions[] = 'id IN (' . implode( ',', array_fill( 0, count( $args['include'] ), '%d' ) ) . ')';
                $queryArgs    = array_merge( $queryArgs, array_map( 'intval', array_values( $args['include'] ) ) );
            }

            $where       = implode( ' AND ', $conditions );
            $queryArgs[] = intval( $args['limit'] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- querying a third-party plugin's own custom table (not a WP core table with object-cache support); already fully parameterized via $wpdb->prepare()
            $orderIds    = $wpdb->get_col( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- verified safe: built only from literal SQL fragments and %s/%d placeholders (never raw user data), or a column and direction taken from the fixed list of orderByClause()
                "SELECT id FROM {$wpdb->prefix}pmpro_membership_orders WHERE {$where} ORDER BY " . esc_sql( $this->orderByClause( $args ) ) . " LIMIT %d",
                ...$queryArgs
            ) );

            foreach ( $orderIds as $orderId ) {
                $order = $this->getOrder( $orderId );
                if ( ! $order ) {
                    continue;
                }

                if ( 'shop_order_refund' === $orderType ) {
                    foreach ( $order->get_refunds() as $refund ) {
                        $summary = $this->buildRefundSummary( $refund, $order );
                        $summaryIndex[ $summary['document_key'] ] = $summary;
                    }
                    continue;
                }

                $summary = $this->buildOrderSummary( $order );
                $summaryIndex[ $summary['document_key'] ] = $summary;

                if ( '' === $orderType ) {
                    foreach ( $order->get_refunds() as $refund ) {
                        $refundSummary = $this->buildRefundSummary( $refund, $order );
                        $summaryIndex[ $refundSummary['document_key'] ] = $refundSummary;
                    }
                }
            }
        }

        foreach ( $summaryIndex as $summary ) {
            $summaries[] = $summary;
        }

        return $summaries;
    }

    /**
     * @param $orderId
     */
    public function getOrder($orderId)
    {
        return new Order(new \MemberOrder($orderId), $this, new TaxesProvider());
    }

    /**
     * @inheritDoc
     */
    public function name() {
        return 'pmpro';
    }

    /**
     * @inheritDoc
     *
     */
    public function get_label() {
        return __( 'PMPro', WC_EL_INV_TEXTDOMAIN );
    }

    /**
     * Column and direction of the ORDER BY of the orders query. An identifier cannot be bound by prepare(), so only
     * the names listed here reach the query; anything else gets the newest orders first.
     *
     * @param array $args Mapped arguments.
     *
     * @return string
     */
    private function orderByClause( $args ) {
        $columns = array(
            'timestamp' => 'timestamp',
            'id'        => 'id',
            'code'      => 'code',
            'status'    => 'status',
            'total'     => 'total',
            'user_id'   => 'user_id',
        );
        $column  = isset( $args['orderby'] ) && is_string( $args['orderby'] ) ? strtolower( $args['orderby'] ) : '';
        $column  = isset( $columns[ $column ] ) ? $columns[ $column ] : 'timestamp';
        $order   = isset( $args['order'] ) && is_string( $args['order'] ) && 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

        return $column . ' ' . $order;
    }

    /**
     * @param $args
     *
     * @return array|mixed
     */
    public function mapArgs( $args ) {

        // map the status to the ones used by WooCommerce
        if ( isset( $args['status'] ) ) {
            foreach ( $args['status'] as $key => $value ) {
                if ( $value == 'processing' ) {
                    unset( $args['status'][ $key ] );
                }
                if ( $value == 'completed' ) {
                    $args['status'][ $key ] = 'success';
                }
            }

            $args['status'][] = 'cancelled';
        }

        if ( isset( $args['orderby'] ) && $args['orderby'] == 'date' ) {
            $args['orderby'] = 'timestamp';
        }

        // map the date_created to timestamp
        // The filter reaches this point as ">ts", "<ts", "ts...ts", "YYYY-MM-DD" or a single timestamp: see parseDateFilter().
        // getOrders() reads "timestamp" as an array of bounds (an empty one is not applied, so an open end is null)
        // or as a string (that date or later).
        if ( array_key_exists( 'date_created', $args ) ) {

            $filter = $this->parseDateFilter( $args['date_created'] );
            unset( $args['date_created'] );

            if ( $filter ) {
                // gmdate(), not date(): identical output under WordPress (which always
                // forces the UTC default timezone), but not flagged by Plugin Check.
                if ( 'single' === $filter['type'] ) {
                    $args['timestamp'] = gmdate( 'Y-m-d H:i:s', $filter['from'] );
                } else {
                    $args['timestamp'] = array(
                        null !== $filter['from'] ? gmdate( 'Y-m-d H:i:s', $filter['from'] ) : null,
                        null !== $filter['to'] ? gmdate( 'Y-m-d H:i:s', $filter['to'] ) : null,
                    );
                }
            }

        }

        // map the date_completed (sent by the list for the completed state) to the date the list shows for a completed order
        // That date is not the order timestamp: see addCompletedDateConditions(). Same forms as above, same bounds;
        // a single timestamp is "that date or later", as for the timestamp.
        if ( array_key_exists( 'date_completed', $args ) ) {

            $filter = $this->parseDateFilter( $args['date_completed'] );
            unset( $args['date_completed'] );

            if ( $filter ) {
                $args['completed_between'] = array(
                    null !== $filter['from'] ? gmdate( 'Y-m-d H:i:s', $filter['from'] ) : null,
                    null !== $filter['to'] ? gmdate( 'Y-m-d H:i:s', $filter['to'] ) : null,
                );
            }

        }

        return $args;
    }

    /**
     * Limit a query of the pmpro orders table to the date the list shows as "completed" for an order.
     *
     * `Order::get_date_completed()` is the invoice date (the `order_date_invoice` meta, which the admin can edit and the
     * checkout sets), or the order timestamp when the order has none. The `date_paid` meta is not used for it: nothing
     * in the plugin writes it, and `get_date_paid()` falls back to the timestamp. The filter has to use the same date as
     * the list, or an order shows a date outside the range it was filtered by. Both values are read as UTC, like the
     * bounds (see the `timestamp` filter), which is also how `get_date_completed()` reads them.
     *
     * Cost: one indexed lookup in the order meta table (by order id) for each order that passes the status condition,
     * and only when a completed list has a date filter.
     *
     * @param array $args       Mapped arguments: `completed_between` is array( from|null, to|null ).
     * @param array $conditions SQL conditions, literal fragments and %s placeholders only.
     * @param array $queryArgs  Values of the placeholders.
     *
     * @return void
     */
    private function addCompletedDateConditions( array $args, array &$conditions, array &$queryArgs ) {
        global $wpdb;

        if ( empty( $args['completed_between'] ) || ! is_array( $args['completed_between'] ) ) {
            return;
        }

        $ordersTable = $wpdb->prefix . 'pmpro_membership_orders';
        $metaTable   = $wpdb->prefix . 'pmpro_membership_ordermeta';
        $completed   = "COALESCE( ( SELECT NULLIF( om.meta_value, '' ) FROM {$metaTable} om WHERE om.pmpro_membership_order_id = {$ordersTable}.id AND om.meta_key = 'order_date_invoice' ORDER BY om.meta_id ASC LIMIT 1 ), {$ordersTable}.timestamp )";

        $start = isset( $args['completed_between'][0] ) ? $args['completed_between'][0] : null;
        $end   = isset( $args['completed_between'][1] ) ? $args['completed_between'][1] : null;
        if ( $start ) {
            $conditions[] = $completed . ' >= %s';
            $queryArgs[]  = $start;
        }
        if ( $end ) {
            $conditions[] = $completed . ' <= %s';
            $queryArgs[]  = $end;
        }
    }

    /**
     * Build PMPro-specific refund summary metadata.
     *
     * @param \POPxPMPro\Providers\OrderRefund $refund
     * @param \POPxPMPro\Providers\Order       $parentOrder
     *
     * @return array<string, mixed>
     */
    private function buildRefundSummary( $refund, $parentOrder ) {
        $refunds = (array) $parentOrder->get_refunds();
        $latestRefund = ! empty( $refunds ) ? end( $refunds ) : null;

        return $this->buildOrderSummary( $refund, array(
            'parent_invoice_number'         => (string) $parentOrder->get_order_number_invoice(),
            'parent_invoice_sent'           => $parentOrder->get_invoice_sent( $parentOrder->get_id() ),
            'parent_invoice_sent_timestamp' => $parentOrder->get_invoice_sent_timestamp( $parentOrder->get_id() ),
            'refund_invoice_sent_timestamp' => $refund->get_invoice_sent_timestamp( $refund->get_id() ),
            'refund_number'                 => (string) $refund->get_order_number_invoice(),
            'refund_count'                  => count( $refunds ),
            'is_latest_refund'              => $latestRefund ? ( (int) $latestRefund->get_id() === (int) $refund->get_id() ) : true,
        ) );
    }

    /**
     * Save the tax rate and discount total in payment meta
     * on payment insertx
     *
     * @param $payment_id
     * @param $data
     *
     * @return void
     */
    public function on_payment_insert( $payment_id, $data ) {
        // Legacy handler intentionally disabled:
        // this method is not registered on any current hook, so keeping business logic
        // here creates dead code and stale static-analysis warnings.
        // If re-enabled in the future, restore logic and initialize tax settings via
        // TaxesProvider::get_tax_settings().
        return;
    }

    /**
     * Save the tax rate and discount total in payment meta
     * on payment update
     *
     * @param $payment
     * @param $order
     *
     * @return mixed
     */
    public function on_payment_admin_edit( $id, $data, $old_data ) {
        // Legacy handler intentionally disabled:
        // this method is not registered on any current hook, so keeping business logic
        // here creates dead code and stale static-analysis warnings.
        // If re-enabled in the future, restore logic and initialize tax settings via
        // TaxesProvider::get_tax_settings().
        return;
    }

    /**
     * Add extra fields to the admin payment form
     *
     * @param $fields
     *
     * @return mixed
     */
    public function tax_extra_fields( $tax_fields ) {
        return [];
    }

}
