<?php
/**
 * BuildQuery.php
 *
 * @since      1.0.0
 * @package    WcElectronInvoice\Xml
 * @author     alfiopiccione <alfio.piccione@gmail.com>

 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2025 POP
 *
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; either version 2
 * of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 */

namespace WcElectronInvoice\Xml;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\EndPoint\Endpoints;
use WcElectronInvoice\Functions as F;
use WcElectronInvoice\Providers\OrdersProviderAbstract;
use WcElectronInvoice\Utils\Helpers;

/**
 * Class BuildQuery
 *
 * @since  1.0.0
 * @author alfiopiccione <alfio.piccione@gmail.com>
 */
class BuildQuery extends Endpoints
{
    /**
     * Xml Query
     *
     * @return @return bool|\WC_Order|\WC_Order_Query|\WC_Order_Refund|null
     * @since  1.0.0
     */
    public function xmlQuery()
    {
        $wpQuery = F\getWpQuery();
        $query   = null;
        $documentType = F\getRequestedProviderDocumentType();

        // What the request asks for was read, once, by ExportRequest after the nonce and the capability of the link
        // were verified (or after the order's own nonce, for the customer PDF).
        $getKey    = ExportRequest::get('key');
        $key       = get_query_var('key');
        $getFormat = ExportRequest::get('format');
        $format    = get_query_var('format');
        // Get order completed data.
        $dateOrderCompleted = get_query_var('date_completed');
        // Date ID
        $dateIN = get_query_var('date_in');
        // Date ID
        $dateOUT = get_query_var('date_out');
        // get orders provider
        $getProvider    = ExportRequest::get('provider');
        $ordersProvider = get_query_var('provider');
        $provider       = $ordersProvider ?: $getProvider;

        if ('json' === $format) {
            return null;
        }

        // Setup data for query
        // Real endpoint URL is wp-admin/admin.php (see Endpoints::ENDPOINT), so is_admin() is true for every
        // legitimate admin-initiated single-order download too: it only means "some logged-in user reached
        // wp-admin". The request is authorized only when ExportRequest verified it: the link's nonce together
        // with the plugin capability, or the nonce minted for this order (customer PDF).
        $data = Helpers::setQueryData(array(
            'getKey'         => $getKey,
            'key'            => $key,
            'getFormat'      => $getFormat,
            'format'         => $format,
            'provider'       => $provider,
            'admin_endpoint' => ExportRequest::isAuthorized(),
        ), $wpQuery, $this);

        if (is_object($data)) {
            // Set arguments for query
            switch ($data->postType) {
                case 'shop_order':
                    $args = array(
                        'status'   => OrdersProviderAbstract::ORDERS_DEFAULT_LIST_STATUSES,
                        'limit'    => -1,
                        'orderby'  => 'date',
                        'order'    => 'ASC',
                        'provider' => $provider,
                    );

                    // Filter Order by date completed
                    if (isset($dateIN) && '' !== $dateIN && '' === $dateOUT) {
                        $args['date_modified'] = ">{$dateIN}";
                    } elseif ('' === $dateIN && isset($dateOUT) && '' !== $dateOUT) {
                        $args['date_modified'] = "<{$dateOUT}";
                    } elseif (isset($dateIN) && '' !== $dateIN && isset($dateOUT) && '' !== $dateOUT) {
                        $args['date_modified'] = "{$dateIN}...{$dateOUT}";
                    }

                    // Equal date
                    if (isset($dateIN) &&
                        isset($dateOUT) &&
                        '' !== $dateIN &&
                        '' !== $dateOUT &&
                        $dateIN === $dateOUT
                    ) {
                        $date                  = wp_date('Y-m-d', intval($dateIN));
                        $args['date_modified'] = "{$date}";
                    }

                    if (isset($data->idTag) && '' !== $data->idTag) {
                        $args['order_id'] = intval($data->idTag);
                        $args['document_type'] = $documentType;
                    }
                    break;
                default:
                    $args = array();
                    break;
            }

            // Set query
            $query = Helpers::setQuery($data->postType, $args);

            if ($query && ! empty($args['order_id'])) {
                $query = F\resolveProviderDocument(
                    $args['order_id'],
                    $provider,
                    $args['document_type'] ?? 'shop_order',
                    ExportRequest::get('parent_id') ?: 0
                );
            }
        }

        return $query;
    }
}
