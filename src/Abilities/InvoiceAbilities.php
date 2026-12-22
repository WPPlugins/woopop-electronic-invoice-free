<?php

namespace WcElectronInvoice\Abilities;

use DateTimeInterface;
use WcElectronInvoice\Functions;
use WcElectronInvoice\Integrations;
use WcElectronInvoice\Providers\OrderQuery;

class InvoiceAbilities
{
    const ABILITY_CATEGORY = 'pop';

    const ABILITY_SEARCH = 'pop/search-invoices';
    const ABILITY_XML    = 'pop/get-invoice-xml';
    const ABILITY_PDF    = 'pop/get-invoice-pdf';
    const ABILITY_DATA   = 'pop/get-invoice-data';

    /**
     * Register the POP ability category when the host WP exposes an Ability API.
     *
     * @return void
     */
    public static function registerCategory()
    {
        $registerCategory = self::resolveRegisterCategoryCallback();
        if (! is_callable($registerCategory)) {
            return;
        }

        call_user_func($registerCategory, self::ABILITY_CATEGORY, [
            'label'       => __('POP', WC_EL_INV_TEXTDOMAIN),
            'description' => __('Abilities that search and retrieve POP electronic invoice and credit note documents.',
                WC_EL_INV_TEXTDOMAIN),
        ]);
    }

    /**
     * Register POP invoice abilities when the host WP exposes an Ability API.
     *
     * @return void
     */
    public static function register()
    {
        $registerAbility = self::resolveRegisterCallback();
        if (! is_callable($registerAbility)) {
            return;
        }

        foreach (self::getAbilityDefinitions() as $abilityName => $definition) {
            call_user_func($registerAbility, $abilityName, $definition);
        }
    }

    /**
     * Execute a POP invoice ability callback.
     *
     * @param string               $abilityName
     * @param mixed                $request
     * @param array<string,mixed>  $context Internal caller context. `bypass_capability` skips the
     *                                      capability gate for callers that already enforce their own
     *                                      trust boundary (e.g. WP-CLI, where shell access to the host
     *                                      is the actual permission check).
     *
     * @return array|object
     */
    public static function execute($abilityName, $request = [], array $context = [])
    {
        if (! self::canAccess($abilityName, $request, $context)) {
            return self::error('pop_ability_forbidden',
                __('You do not have permission to access POP invoice abilities.', WC_EL_INV_TEXTDOMAIN), 403);
        }

        if (self::ABILITY_SEARCH === $abilityName) {
            return self::executeSearch($request);
        }

        $resolved = self::resolveDocumentContext($request);
        if (isset($resolved['error'])) {
            return $resolved['error'];
        }

        $order        = $resolved['order'];
        $providerName = (string)$resolved['provider'];
        $documentType = (string)$resolved['document_type'];
        $parentId     = (int)$resolved['parent_id'];

        if (self::ABILITY_DATA === $abilityName) {
            return self::buildInvoiceDataPayload($order, $providerName, $documentType, $parentId);
        }

        if (self::ABILITY_XML === $abilityName) {
            return self::buildXmlPayload($order, $providerName, $documentType, $parentId);
        }

        if (self::ABILITY_PDF === $abilityName) {
            return self::buildPdfPayload($order, $providerName, $documentType, $parentId);
        }

        return self::error('pop_ability_not_found', __('Ability not found.', WC_EL_INV_TEXTDOMAIN), 404);
    }

    /**
     * Check ability permissions with explicit capability gate.
     *
     * @param string              $abilityName
     * @param mixed               $request
     * @param array<string,mixed> $context See execute().
     *
     * @return bool
     */
    public static function canAccess($abilityName, $request = [], array $context = [])
    {
        if (! empty($context['bypass_capability'])) {
            return true;
        }

        $defaultCapability = apply_filters('wc_el_inv-options-capability', 'manage_options');
        $capability        = apply_filters('wc_el_inv-abilities-capability', $defaultCapability, $abilityName, $request);

        return current_user_can((string)$capability);
    }

    /**
     * Resolve the registration callable (filter override first for testability).
     *
     * @return callable|null
     */
    private static function resolveRegisterCallback()
    {
        $registerAbility = apply_filters('wc_el_inv-abilities-register-callback', null);
        if (is_callable($registerAbility)) {
            return $registerAbility;
        }

        if (function_exists('wp_register_ability')) {
            return 'wp_register_ability';
        }

        if (function_exists('register_wp_ability')) {
            return 'register_wp_ability';
        }

        return null;
    }

    /**
     * Resolve the category registration callable (filter override first for testability).
     *
     * @return callable|null
     */
    private static function resolveRegisterCategoryCallback()
    {
        $registerCategory = apply_filters('wc_el_inv-abilities-register-category-callback', null);
        if (is_callable($registerCategory)) {
            return $registerCategory;
        }

        if (function_exists('wp_register_ability_category')) {
            return 'wp_register_ability_category';
        }

        return null;
    }

    /**
     * Return Ability API definitions.
     *
     * @return array<string,array<string,mixed>>
     */
    private static function getAbilityDefinitions()
    {
        $documentSchema = [
            'type'       => 'object',
            'properties' => [
                'provider'      => [
                    'type'        => 'string',
                    'description' => __('Provider name (woocommerce, pmpro, cozmoslabspms).', WC_EL_INV_TEXTDOMAIN),
                ],
                'document_id'   => [
                    'type'        => 'integer',
                    'description' => __('Order/document id. Use pop/search-invoices first if you do not already know it.',
                        WC_EL_INV_TEXTDOMAIN),
                ],
                'document_type' => [
                    'type'        => 'string',
                    'description' => __('Document type: invoice/shop_order or credit_note/shop_order_refund.',
                        WC_EL_INV_TEXTDOMAIN),
                ],
                'parent_id'     => [
                    'type'        => 'integer',
                    'description' => __('Optional parent order id for refund document resolution.',
                        WC_EL_INV_TEXTDOMAIN),
                ],
            ],
            'required'   => ['document_id'],
        ];

        $searchSchema = [
            'type'       => 'object',
            'properties' => [
                'provider'      => [
                    'type'        => 'string',
                    'description' => __('Restrict the search to a single provider (woocommerce, pmpro, cozmoslabspms). Omit to search all active providers.',
                        WC_EL_INV_TEXTDOMAIN),
                ],
                'customer'      => [
                    'type'        => 'string',
                    'description' => __('Free-text match against the customer name, company, or email on the billing details.',
                        WC_EL_INV_TEXTDOMAIN),
                ],
                'address'       => [
                    'type'        => 'string',
                    'description' => __('Free-text match against the billing address lines, city, state/province, or postcode.',
                        WC_EL_INV_TEXTDOMAIN),
                ],
                'status'        => [
                    'type'        => 'string',
                    'description' => __('Order status to filter by (e.g. completed, processing, refunded).', WC_EL_INV_TEXTDOMAIN),
                ],
                'document_type' => [
                    'type'        => 'string',
                    'description' => __('Restrict to invoice (shop_order) or credit_note (shop_order_refund).', WC_EL_INV_TEXTDOMAIN),
                ],
                'date_from'     => [
                    'type'        => 'string',
                    'description' => __('Only include documents created on or after this date (YYYY-MM-DD). Provide this when searching by customer/address for an older document: it narrows the underlying query and lets the search look further back reliably.',
                        WC_EL_INV_TEXTDOMAIN),
                ],
                'date_to'       => [
                    'type'        => 'string',
                    'description' => __('Only include documents created on or before this date (YYYY-MM-DD).', WC_EL_INV_TEXTDOMAIN),
                ],
                'limit'         => [
                    'type'        => 'integer',
                    'description' => __('Maximum number of results to return (default 10, capped at 50).', WC_EL_INV_TEXTDOMAIN),
                ],
                'offset'        => [
                    'type'        => 'integer',
                    'description' => __('Number of matching results to skip, for pagination. If a previous call returned has_more=true, repeat the same filters with offset increased by the previous limit to get the next page.', WC_EL_INV_TEXTDOMAIN),
                ],
            ],
        ];

        $mcpMeta = [
            'mcp' => [
                // Required for the ability to be discoverable/executable on the
                // default MCP Adapter server (mcp-adapter-default-server).
                'public' => true,
            ],
        ];

        return [
            self::ABILITY_SEARCH => [
                'label'               => __('POP Search Invoices', WC_EL_INV_TEXTDOMAIN),
                'description'         => __('Search POP invoices and credit notes across providers by customer, address, status, document type, or date range, returning matching document ids for use with pop/get-invoice-xml, pop/get-invoice-pdf, or pop/get-invoice-data. Customer/address search prioritizes the most recently created documents; if a document is not found and it may be old, retry with a date_from/date_to range covering it. If the response has has_more=true, more matches exist beyond the returned page; repeat the same call with offset increased by limit to continue.',
                    WC_EL_INV_TEXTDOMAIN),
                'category'            => self::ABILITY_CATEGORY,
                'input_schema'        => $searchSchema,
                'meta'                => $mcpMeta,
                'permission_callback' => function ($request) {
                    return self::canAccess(self::ABILITY_SEARCH, $request);
                },
                'execute_callback'    => function ($request) {
                    return self::execute(self::ABILITY_SEARCH, $request);
                },
            ],
            self::ABILITY_XML    => [
                'label'               => __('POP Invoice XML', WC_EL_INV_TEXTDOMAIN),
                'description'         => __('Return cached POP XML invoice or credit note for a provider document.',
                    WC_EL_INV_TEXTDOMAIN),
                'category'            => self::ABILITY_CATEGORY,
                'input_schema'        => $documentSchema,
                'meta'                => $mcpMeta,
                'permission_callback' => function ($request) {
                    return self::canAccess(self::ABILITY_XML, $request);
                },
                'execute_callback'    => function ($request) {
                    return self::execute(self::ABILITY_XML, $request);
                },
            ],
            self::ABILITY_PDF    => [
                'label'               => __('POP Invoice PDF', WC_EL_INV_TEXTDOMAIN),
                'description'         => __('Return cached POP PDF invoice or credit note for a provider document.',
                    WC_EL_INV_TEXTDOMAIN),
                'category'            => self::ABILITY_CATEGORY,
                'input_schema'        => $documentSchema,
                'meta'                => $mcpMeta,
                'permission_callback' => function ($request) {
                    return self::canAccess(self::ABILITY_PDF, $request);
                },
                'execute_callback'    => function ($request) {
                    return self::execute(self::ABILITY_PDF, $request);
                },
            ],
            self::ABILITY_DATA   => [
                'label'               => __('POP Invoice Data', WC_EL_INV_TEXTDOMAIN),
                'description'         => __('Return structured POP invoice data for a provider document.',
                    WC_EL_INV_TEXTDOMAIN),
                'category'            => self::ABILITY_CATEGORY,
                'input_schema'        => $documentSchema,
                'meta'                => $mcpMeta,
                'permission_callback' => function ($request) {
                    return self::canAccess(self::ABILITY_DATA, $request);
                },
                'execute_callback'    => function ($request) {
                    return self::execute(self::ABILITY_DATA, $request);
                },
            ],
        ];
    }

    /**
     * @param mixed $request
     *
     * @return array<string,mixed>
     */
    private static function executeSearch($request)
    {
        $requestData = self::normalizeRequestData($request);

        $provider     = isset($requestData['provider']) ? sanitize_key((string)$requestData['provider']) : '';
        $customer     = isset($requestData['customer']) ? trim((string)$requestData['customer']) : '';
        $address      = isset($requestData['address']) ? trim((string)$requestData['address']) : '';
        $status       = isset($requestData['status']) ? sanitize_key((string)$requestData['status']) : '';
        $documentType = self::normalizeDocumentType(isset($requestData['document_type']) ? $requestData['document_type'] : '');
        $dateFrom     = isset($requestData['date_from']) ? (string)$requestData['date_from'] : '';
        $dateTo       = isset($requestData['date_to']) ? (string)$requestData['date_to'] : '';
        $limit        = isset($requestData['limit']) ? (int)$requestData['limit'] : 10;
        $limit        = max(1, min(50, $limit ?: 10));
        $offset       = isset($requestData['offset']) ? max(0, (int)$requestData['offset']) : 0;

        $queryArgs = [
            'type'   => $documentType,
            // Providers such as the CozmosLabsPMS one require an array of
            // statuses to iterate over; always pass one, defaulting to the
            // same statuses used by the admin invoice list.
            'status' => '' !== $status
                ? [$status]
                : \WcElectronInvoice\Providers\OrdersProviderAbstract::ORDERS_DEFAULT_LIST_STATUSES,
        ];
        if ('' !== $provider) {
            $queryArgs['provider'] = $provider;
        }
        if ('' !== $dateFrom || '' !== $dateTo) {
            $queryArgs['date_created'] = self::buildDateRangeQuery($dateFrom, $dateTo);
        }

        $needsTextFilter = '' !== $customer || '' !== $address;
        $queryArgs['limit'] = $needsTextFilter
            ? self::resolveSearchHydrationLimit('' !== $dateFrom || '' !== $dateTo, $offset + $limit)
            // Fetch one extra summary beyond the current page so the loop
            // below can reliably tell whether more results exist.
            : $offset + $limit + 1;

        $summaries = OrderQuery::instance()->getProvidersOrderSummaries($queryArgs);

        usort($summaries, function ($a, $b) {
            return ($b['sort_date'] ?? 0) <=> ($a['sort_date'] ?? 0);
        });

        $wasSuspendingCacheAddition = function_exists('wp_suspend_cache_addition') && wp_suspend_cache_addition();
        if ($needsTextFilter && function_exists('wp_suspend_cache_addition')) {
            wp_suspend_cache_addition(true);
        }

        $results      = [];
        $matchedCount = 0;
        $hasMore      = false;
        foreach ($summaries as $summary) {
            if (count($results) >= $limit) {
                // There is at least one more candidate left to look at than
                // we needed, so more matches may exist beyond this page.
                $hasMore = true;
                break;
            }

            if ($needsTextFilter) {
                $order = Functions\resolveProviderDocument(
                    (int)$summary['id'],
                    (string)$summary['provider'],
                    (string)$summary['document_type'],
                    (int)$summary['parent_id']
                );

                $matches = $order && self::summaryMatchesCustomerAndAddress($order, $customer, $address);
                unset($order);

                if (! $matches) {
                    continue;
                }
            }

            $matchedCount++;
            if ($matchedCount <= $offset) {
                // Skip matches already returned by a previous page.
                continue;
            }

            $results[] = self::buildSearchResultItem($summary);
        }

        if ($needsTextFilter && function_exists('wp_suspend_cache_addition')) {
            wp_suspend_cache_addition($wasSuspendingCacheAddition);
        }

        return [
            'ability'  => self::ABILITY_SEARCH,
            'count'    => count($results),
            'offset'   => $offset,
            'has_more' => $hasMore,
            'results'  => $results,
        ];
    }

    /**
     * Decide how many candidates the customer/address text filter is allowed
     * to hydrate into full order objects.
     *
     * Hydrating a full order (needed to read billing fields) grows
     * WordPress's own object cache on every post/meta lookup, and nothing
     * frees it within a single request — a flat high limit exhausted a real
     * 128M memory_limit on live testing. Mirrors the admin invoice list's
     * dynamic-limit approach (see XmlOrderListTable::resolveDynamicListQueryLimit()):
     * a modest base, a wider allowance when a date range already narrows the
     * underlying DB query, scaled a little by how many results were asked
     * for, always capped to a hard maximum.
     *
     * @param bool $hasDateRange
     * @param int  $requestedLimit
     *
     * @return int
     */
    private static function resolveSearchHydrationLimit($hasDateRange, $requestedLimit)
    {
        $baseLimit = (int)apply_filters('wc_el_inv-abilities-search-hydrate-limit', 60);
        $hardMax   = (int)apply_filters('wc_el_inv-abilities-search-hydrate-limit-hard-max', 300);

        if (! $hasDateRange) {
            // No date range means the underlying query is unnarrowed, so the
            // safety cap always applies regardless of how many results were
            // requested — asking for more results does not make hydrating
            // more candidates any cheaper.
            return min($baseLimit, $hardMax);
        }

        // A date range already narrows the DB-level query, so it is safe to
        // look through more candidates, scaled a little by how many results
        // were actually requested.
        $datedLimit = (int)apply_filters('wc_el_inv-abilities-search-hydrate-limit-dated', 200);
        $limit      = max($datedLimit, $requestedLimit * 10);

        return min($limit, $hardMax);
    }

    /**
     * @param mixed  $order
     * @param string $customer
     * @param string $address
     *
     * @return bool
     */
    private static function summaryMatchesCustomerAndAddress($order, $customer, $address)
    {
        $billing = method_exists($order, 'get_data') ? (array)($order->get_data()['billing'] ?? []) : [];

        if ('' !== $customer) {
            $haystack = implode(' ', array_filter([
                $billing['first_name'] ?? '',
                $billing['last_name'] ?? '',
                $billing['company'] ?? '',
                $billing['email'] ?? '',
            ]));
            if (false === stripos($haystack, $customer)) {
                return false;
            }
        }

        if ('' !== $address) {
            $haystack = implode(' ', array_filter([
                $billing['address_1'] ?? '',
                $billing['address_2'] ?? '',
                $billing['city'] ?? '',
                $billing['state'] ?? '',
                $billing['postcode'] ?? '',
            ]));
            if (false === stripos($haystack, $address)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string,mixed> $summary
     *
     * @return array<string,mixed>
     */
    private static function buildSearchResultItem(array $summary)
    {
        $isRefund = 'shop_order_refund' === (string)($summary['document_type'] ?? '');

        return [
            'document_id'    => (int)($summary['id'] ?? 0),
            'provider'       => (string)($summary['provider'] ?? ''),
            'document_type'  => $isRefund ? 'credit_note' : 'invoice',
            'parent_id'      => (int)($summary['parent_id'] ?? 0),
            'invoice_number' => (string)($summary['invoice_number'] ?? ''),
            'status'         => (string)($summary['status'] ?? ''),
            'total'          => (float)($summary['total'] ?? 0.0),
            'date_created'   => self::formatDate($summary['date_created'] ?? null),
        ];
    }

    /**
     * @param string $dateFrom
     * @param string $dateTo
     *
     * @return string
     */
    private static function buildDateRangeQuery($dateFrom, $dateTo)
    {
        // Always emit a closed range of plain Unix timestamps, so every provider
        // receives the same bounds whichever of the two dates was given.
        $fromTimestamp = '' !== $dateFrom ? (int)strtotime($dateFrom . ' 00:00:00') : 0;
        $toTimestamp   = '' !== $dateTo ? (int)strtotime($dateTo . ' 23:59:59') : time();

        return "{$fromTimestamp}...{$toTimestamp}";
    }

    /**
     * @param mixed $request
     *
     * @return array<string,mixed>
     */
    private static function resolveDocumentContext($request)
    {
        $requestData   = self::normalizeRequestData($request);
        $documentId    = isset($requestData['document_id']) ? (int)$requestData['document_id'] : 0;
        $documentType  = self::normalizeDocumentType(isset($requestData['document_type']) ? $requestData['document_type'] : '');
        $parentId      = isset($requestData['parent_id']) ? (int)$requestData['parent_id'] : 0;
        $providerInput = isset($requestData['provider']) ? (string)$requestData['provider'] : '';
        $providerName  = self::resolveProviderName($providerInput);

        if ($documentId < 1) {
            return ['error' => self::error('pop_ability_invalid_document',
                __('The document_id argument is required.', WC_EL_INV_TEXTDOMAIN), 400)];
        }

        if ('' === $providerName) {
            return ['error' => self::error('pop_ability_invalid_provider',
                self::buildInvalidProviderMessage(), 400)];
        }

        $order = Functions\resolveProviderDocument($documentId, $providerName, $documentType, $parentId);
        if (! $order) {
            return ['error' => self::error('pop_ability_document_not_found',
                __('POP document not found for the given provider and id.', WC_EL_INV_TEXTDOMAIN), 404)];
        }

        return [
            'order'         => $order,
            'provider'      => $providerName,
            'document_type' => $documentType,
            'parent_id'     => $parentId,
        ];
    }

    /**
     * @return string
     */
    private static function buildInvalidProviderMessage()
    {
        $providers = array_keys((array)OrderQuery::instance()->get_providers());

        if (empty($providers)) {
            return __('A valid provider is required when multiple providers are active.', WC_EL_INV_TEXTDOMAIN);
        }

        return sprintf(
            /* translators: %s: comma-separated list of active provider names */
            __('A valid provider is required when multiple providers are active. Active providers: %s.', WC_EL_INV_TEXTDOMAIN),
            implode(', ', $providers)
        );
    }

    /**
     * @param mixed $request
     *
     * @return array<string,mixed>
     */
    private static function normalizeRequestData($request)
    {
        if (is_array($request)) {
            $args = $request;
        } elseif (is_object($request) && method_exists($request, 'get_params')) {
            $params = $request->get_params();
            $args   = is_array($params) ? $params : [];
        } else {
            $args = [];
        }

        if (isset($args['arguments']) && is_array($args['arguments'])) {
            return $args['arguments'];
        }

        return $args;
    }

    /**
     * @param string $documentType
     *
     * @return string
     */
    private static function normalizeDocumentType($documentType)
    {
        $documentType = sanitize_key((string)$documentType);

        if ('credit_note' === $documentType || 'shop_order_refund' === $documentType) {
            return 'shop_order_refund';
        }

        return 'shop_order';
    }

    /**
     * @param string $providerInput
     *
     * @return string
     */
    private static function resolveProviderName($providerInput)
    {
        $providerInput = sanitize_key((string)$providerInput);
        $providers     = OrderQuery::instance()->get_providers();
        if (empty($providers) || ! is_array($providers)) {
            return '';
        }

        if ('' !== $providerInput) {
            return isset($providers[$providerInput]) ? $providerInput : '';
        }

        if (1 === count($providers)) {
            return (string)key($providers);
        }

        return '';
    }

    /**
     * @param mixed  $order
     * @param string $providerName
     * @param string $documentType
     * @param int    $parentId
     *
     * @return array|object
     */
    private static function buildXmlPayload($order, $providerName, $documentType, $parentId)
    {
        $cacheInfo = self::resolveDocumentCacheInfo($order);
        $xmlPath   = '';

        if (! empty($cacheInfo['meta']['xml'])) {
            $xmlPath = (string)$cacheInfo['meta']['xml'];
        } elseif (! empty($cacheInfo['meta']['xml_stylized'])) {
            $xmlPath = (string)$cacheInfo['meta']['xml_stylized'];
        }

        if ('' === $xmlPath) {
            return self::error('pop_ability_xml_not_found',
                __('This document has no cached XML on file. This ability only serves already-generated, cached documents; it does not regenerate or fetch them from any remote service, so no alternative retrieval is available.', WC_EL_INV_TEXTDOMAIN), 404);
        }

        $xmlContent = self::readRelativeFile($xmlPath, 'xml');
        if (null === $xmlContent) {
            return self::error('pop_ability_xml_not_found',
                __('The cached XML file for this document is missing from local storage (the metadata exists but the file itself is gone). This ability only serves already-generated, cached documents; it does not regenerate or fetch them from any remote service, so no alternative retrieval is available.', WC_EL_INV_TEXTDOMAIN), 404);
        }

        $payload = self::buildInvoiceDataPayload($order, $providerName, $documentType, $parentId);
        if (! is_array($payload)) {
            return $payload;
        }

        $payload['ability']      = self::ABILITY_XML;
        $payload['source']       = 'cache';
        $payload['xml_path']     = $xmlPath;
        $payload['xml_url']      = self::buildFileUrl($xmlPath);
        $payload['xml_content']  = $xmlContent;

        return $payload;
    }

    /**
     * @param mixed  $order
     * @param string $providerName
     * @param string $documentType
     * @param int    $parentId
     *
     * @return array|object
     */
    private static function buildPdfPayload($order, $providerName, $documentType, $parentId)
    {
        $cacheInfo = self::resolveDocumentCacheInfo($order);
        $pdfPath   = ! empty($cacheInfo['meta']['pdf']) ? (string)$cacheInfo['meta']['pdf'] : '';
        if ('' === $pdfPath) {
            return self::error('pop_ability_pdf_not_found',
                __('This document has no cached PDF on file. This ability only serves already-generated, cached documents; it does not regenerate or fetch them from any remote service, so no alternative retrieval is available.', WC_EL_INV_TEXTDOMAIN), 404);
        }

        if (null === self::readRelativeFile($pdfPath, 'pdf')) {
            return self::error('pop_ability_pdf_not_found',
                __('The cached PDF file for this document is missing from local storage (the metadata exists but the file itself is gone). This ability only serves already-generated, cached documents; it does not regenerate or fetch them from any remote service, so no alternative retrieval is available.', WC_EL_INV_TEXTDOMAIN), 404);
        }

        $payload = self::buildInvoiceDataPayload($order, $providerName, $documentType, $parentId);
        if (! is_array($payload)) {
            return $payload;
        }

        $payload['ability']  = self::ABILITY_PDF;
        $payload['source']   = 'cache';
        $payload['pdf_path'] = $pdfPath;
        $payload['pdf_url']  = self::buildFileUrl($pdfPath);

        return $payload;
    }

    /**
     * @param mixed  $order
     * @param string $providerName
     * @param string $documentType
     * @param int    $parentId
     *
     * @return array<string,mixed>
     */
    private static function buildInvoiceDataPayload($order, $providerName, $documentType, $parentId)
    {
        $isRefund = is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
                    || (method_exists($order, 'get_type') && 'shop_order_refund' === (string)$order->get_type());
        $cacheInfo = self::resolveDocumentCacheInfo($order);

        return [
            'ability'            => self::ABILITY_DATA,
            'provider'           => (string)$providerName,
            'document_type'      => $isRefund ? 'credit_note' : 'invoice',
            'requested_type'     => $documentType,
            'document_id'        => method_exists($order, 'get_id') ? (int)$order->get_id() : 0,
            'order_id'           => $isRefund && method_exists($order, 'get_parent_id') ? (int)$order->get_parent_id() : (method_exists($order, 'get_id') ? (int)$order->get_id() : 0),
            'parent_id'          => $parentId,
            'invoice_number'     => method_exists($order, 'get_order_number_invoice') ? (string)$order->get_order_number_invoice() : '',
            'status'             => method_exists($order, 'get_status') ? (string)$order->get_status() : '',
            'choice_type'        => method_exists($order, 'get_billing_choice_type') ? (string)$order->get_billing_choice_type() : '',
            'customer_type'      => method_exists($order, 'get_invoice_type') ? (string)$order->get_invoice_type() : '',
            'total'              => method_exists($order, 'get_total') ? (float)$order->get_total() : 0.0,
            'total_tax'          => method_exists($order, 'get_total_tax') ? (float)$order->get_total_tax() : null,
            'currency'           => method_exists($order, 'get_currency') ? (string)$order->get_currency() : '',
            'date_created'       => self::formatDate(method_exists($order, 'get_date_created') ? $order->get_date_created() : null),
            'date_completed'     => self::formatDate(method_exists($order, 'get_date_completed') ? $order->get_date_completed() : null),
            'date_modified'      => self::formatDate(method_exists($order, 'get_date_modified') ? $order->get_date_modified() : null),
            'invoice_sent'       => method_exists($order, 'get_invoice_sent') ? (string)$order->get_invoice_sent() : '',
            'invoice_sent_at'    => method_exists($order, 'get_invoice_sent_timestamp') ? (int)$order->get_invoice_sent_timestamp() : 0,
            'channel'            => Integrations::resolveActiveInvoiceChannel(),
            'available_formats'  => $cacheInfo['available_formats'],
            'cache_meta'         => $cacheInfo['meta'],
            'cache_exists'       => $cacheInfo['exists'],
        ];
    }

    /**
     * @param mixed $order
     *
     * @return array<string,mixed>
     */
    private static function resolveDocumentCacheInfo($order)
    {
        $metaPaths = Functions\getCachedDocumentAttachmentMetaPaths($order);
        $isRefund  = is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
                     || (method_exists($order, 'get_type') && 'shop_order_refund' === (string)$order->get_type());

        $xmlMeta      = isset($metaPaths['xml']) ? (string)$metaPaths['xml'] : '';
        $pdfMeta      = isset($metaPaths['pdf']) ? (string)$metaPaths['pdf'] : '';
        $stylizedMeta = (string)Functions\resolveCreditNoteFilesHolder($order)->get_meta($isRefund ? 'pop_credit_note_file_xml_stylized' : 'pop_invoice_file_xml_stylized');

        $exists = [
            'xml'          => self::hasReadableRelativeFile($xmlMeta, 'xml'),
            'xml_stylized' => self::hasReadableRelativeFile($stylizedMeta, 'xml'),
            'pdf'          => self::hasReadableRelativeFile($pdfMeta, 'pdf'),
        ];
        $meta   = [
            'xml'          => $xmlMeta,
            'xml_stylized' => $stylizedMeta,
            'pdf'          => $pdfMeta,
        ];

        // The cached files of the Germany document bundle, when the package ships it.
        if (\WcElectronInvoice\Functions\packageShips('germany-bundle')) {
            $bundle = \WcElectronInvoice\GermanyBundle::cacheInfo($metaPaths, function ($path, $extension) {
                return self::hasReadableRelativeFile($path, $extension);
            });
            $exists += $bundle['exists'];
            $meta   += $bundle['meta'];
        }

        return [
            'meta'              => $meta,
            'exists'            => $exists,
            'available_formats' => array_values(array_keys(array_filter($exists))),
        ];
    }

    /**
     * @param string $relativePath
     * @param string $expectedExtension
     *
     * @return string|null
     */
    private static function readRelativeFile($relativePath, $expectedExtension)
    {
        $fullPath = self::resolveAbsolutePath($relativePath, $expectedExtension);
        if (null === $fullPath || ! file_exists($fullPath) || ! is_file($fullPath)) {
            return null;
        }

        $content = file_get_contents($fullPath);

        return false === $content ? null : $content;
    }

    /**
     * @param string $relativePath
     * @param string $expectedExtension
     *
     * @return bool
     */
    private static function hasReadableRelativeFile($relativePath, $expectedExtension)
    {
        return null !== self::resolveAbsolutePath($relativePath, $expectedExtension);
    }

    /**
     * @param string $relativePath
     * @param string $expectedExtension
     *
     * @return string|null
     */
    private static function resolveAbsolutePath($relativePath, $expectedExtension)
    {
        $fullPath = Functions\documentAbsolutePath($relativePath);
        if ('' === $fullPath) {
            return null;
        }

        if (! file_exists($fullPath) || ! is_file($fullPath)) {
            return null;
        }

        $realPath = realpath($fullPath);
        if (false === $realPath || ! Functions\isInsideDocumentStorage($realPath)) {
            return null;
        }

        if ($expectedExtension !== strtolower((string)pathinfo($realPath, PATHINFO_EXTENSION))) {
            return null;
        }

        return $realPath;
    }

    /**
     * @param string $relativePath
     *
     * @return string
     */
    private static function buildFileUrl($relativePath)
    {
        $relativePath = '/' . ltrim((string)$relativePath, '/');

        if (function_exists('site_url')) {
            return site_url($relativePath);
        }

        if (function_exists('home_url')) {
            return home_url($relativePath);
        }

        return $relativePath;
    }

    /**
     * @param mixed $date
     *
     * @return string|null
     */
    private static function formatDate($date)
    {
        if ($date instanceof DateTimeInterface) {
            return $date->format(DateTimeInterface::ATOM);
        }

        if (is_numeric($date) && (int)$date > 0) {
            return gmdate(DateTimeInterface::ATOM, (int)$date);
        }

        return null;
    }

    /**
     * @param string $code
     * @param string $message
     * @param int    $status
     *
     * @return array|object
     */
    private static function error($code, $message, $status)
    {
        if (class_exists('\WP_Error')) {
            return new \WP_Error($code, $message, ['status' => (int)$status]);
        }

        return [
            'error'   => true,
            'code'    => $code,
            'message' => $message,
            'status'  => (int)$status,
        ];
    }
}
