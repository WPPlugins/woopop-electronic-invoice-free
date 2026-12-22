<?php

namespace WcElectronInvoice\Cli;

use WcElectronInvoice\Abilities\InvoiceAbilities;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * WP-CLI commands for POP invoice ability parity.
 *
 * These commands call InvoiceAbilities::execute() with `bypass_capability`,
 * skipping the `manage_options` capability gate enforced for the MCP/Abilities
 * REST surface. Reaching this code at all already requires shell/WP-CLI access
 * to the host, which is a stronger trust boundary than a WordPress user
 * capability; no --user is needed to run any command here.
 */
class InvoiceCommand
{
    /**
     * Register the POP invoice command namespace when WP-CLI is available.
     *
     * @return void
     */
    public static function register()
    {
        if (! defined('WP_CLI') || ! WP_CLI || ! class_exists('\WP_CLI')) {
            return;
        }

        \WP_CLI::add_command('popapi invoice', __CLASS__);

        do_action('wc_el_inv-popapi_cli_init');
    }

    /**
     * Search POP invoices and credit notes.
     *
     * ## OPTIONS
     *
     * [--provider=<provider>]
     * : Restrict the search to a single provider.
     *
     * [--customer=<customer>]
     * : Match billing first name, last name, company, or email.
     *
     * [--address=<address>]
     * : Match billing address, city, state, or postcode.
     *
     * [--status=<status>]
     * : Restrict by order status.
     *
     * [--document_type=<document_type>]
     * : invoice/shop_order or credit_note/shop_order_refund.
     *
     * [--date_from=<date_from>]
     * : Only include documents created on or after YYYY-MM-DD.
     *
     * [--date_to=<date_to>]
     * : Only include documents created on or before YYYY-MM-DD.
     *
     * [--limit=<limit>]
     * : Maximum number of results to return. Default 10, capped at 50.
     *
     * [--offset=<offset>]
     * : Number of matching results to skip.
     *
     * [--format=<format>]
     * : Render format: table, csv, json, yaml, ids, or count.
     *
     * [--fields=<fields>]
     * : Comma-separated fields to include.
     *
     * @param array<int,string>    $args
     * @param array<string,mixed>  $assocArgs
     *
     * @return void
     */
    public function search($args, $assocArgs)
    {
        $request = $this->pickAssoc($assocArgs, [
            'provider',
            'customer',
            'address',
            'status',
            'document_type',
            'date_from',
            'date_to',
            'limit',
            'offset',
        ]);

        $result = $this->executeAbility(InvoiceAbilities::ABILITY_SEARCH, $request);
        $this->haltOnError($result);
        $this->displaySearchResult((array)$result, $assocArgs);
    }

    /**
     * Return structured POP invoice or credit-note data.
     *
     * ## OPTIONS
     *
     * <document_id>
     * : Provider document id.
     *
     * [--provider=<provider>]
     * : Provider name. Required when multiple providers are active.
     *
     * [--document_type=<document_type>]
     * : invoice/shop_order or credit_note/shop_order_refund.
     *
     * [--parent_id=<parent_id>]
     * : Parent order id for refund document resolution.
     *
     * [--format=<format>]
     * : Render format: table, csv, json, yaml, ids, or count.
     *
     * [--fields=<fields>]
     * : Comma-separated fields to include.
     *
     * @param array<int,string>    $args
     * @param array<string,mixed>  $assocArgs
     *
     * @return void
     */
    public function get($args, $assocArgs)
    {
        $this->displayDocumentResult(
            InvoiceAbilities::ABILITY_DATA,
            $this->buildDocumentRequest($args, $assocArgs),
            $assocArgs
        );
    }

    /**
     * Return cached POP invoice or credit-note XML metadata and content.
     *
     * ## OPTIONS
     *
     * <document_id>
     * : Provider document id.
     *
     * [--provider=<provider>]
     * : Provider name. Required when multiple providers are active.
     *
     * [--document_type=<document_type>]
     * : invoice/shop_order or credit_note/shop_order_refund.
     *
     * [--parent_id=<parent_id>]
     * : Parent order id for refund document resolution.
     *
     * [--raw]
     * : Print only the cached XML content.
     *
     * [--format=<format>]
     * : Render format: table, csv, json, yaml, ids, or count.
     *
     * [--fields=<fields>]
     * : Comma-separated fields to include.
     *
     * @param array<int,string>    $args
     * @param array<string,mixed>  $assocArgs
     *
     * @return void
     */
    public function xml($args, $assocArgs)
    {
        $request = $this->buildDocumentRequest($args, $assocArgs);
        $result  = $this->executeAbility(InvoiceAbilities::ABILITY_XML, $request);
        $this->haltOnError($result);

        if (! empty($assocArgs['raw'])) {
            $this->line(isset($result['xml_content']) ? (string)$result['xml_content'] : '');
            return;
        }

        $this->displayDocumentPayload((array)$result, $assocArgs);
    }

    /**
     * Return cached POP invoice or credit-note PDF metadata.
     *
     * ## OPTIONS
     *
     * <document_id>
     * : Provider document id.
     *
     * [--provider=<provider>]
     * : Provider name. Required when multiple providers are active.
     *
     * [--document_type=<document_type>]
     * : invoice/shop_order or credit_note/shop_order_refund.
     *
     * [--parent_id=<parent_id>]
     * : Parent order id for refund document resolution.
     *
     * [--format=<format>]
     * : Render format: table, csv, json, yaml, ids, or count.
     *
     * [--fields=<fields>]
     * : Comma-separated fields to include.
     *
     * @param array<int,string>    $args
     * @param array<string,mixed>  $assocArgs
     *
     * @return void
     */
    public function pdf($args, $assocArgs)
    {
        $this->displayDocumentResult(
            InvoiceAbilities::ABILITY_PDF,
            $this->buildDocumentRequest($args, $assocArgs),
            $assocArgs
        );
    }

    /**
     * @param string              $abilityName
     * @param array<string,mixed> $request
     *
     * @return array|object
     */
    private function executeAbility($abilityName, array $request)
    {
        // WP-CLI access to the host is the trust boundary here; no separate
        // WordPress capability check is meaningful on top of it.
        return InvoiceAbilities::execute($abilityName, $request, ['bypass_capability' => true]);
    }

    /**
     * @param array<int,string>   $args
     * @param array<string,mixed> $assocArgs
     *
     * @return array<string,mixed>
     */
    private function buildDocumentRequest(array $args, array $assocArgs)
    {
        if (empty($args[0])) {
            $this->error('The document_id argument is required.');
        }

        $request = $this->pickAssoc($assocArgs, [
            'provider',
            'document_type',
            'parent_id',
        ]);
        $request['document_id'] = (int)$args[0];

        return $request;
    }

    /**
     * @param string              $abilityName
     * @param array<string,mixed> $request
     * @param array<string,mixed> $assocArgs
     *
     * @return void
     */
    private function displayDocumentResult($abilityName, array $request, array $assocArgs)
    {
        $result = $this->executeAbility($abilityName, $request);
        $this->haltOnError($result);
        $this->displayDocumentPayload((array)$result, $assocArgs);
    }

    /**
     * @param array<string,mixed> $result
     * @param array<string,mixed> $assocArgs
     *
     * @return void
     */
    private function displaySearchResult(array $result, array $assocArgs)
    {
        $format = $this->resolveFormat($assocArgs);

        if ('count' === $format) {
            $this->line((string)(isset($result['count']) ? (int)$result['count'] : 0));
            return;
        }

        if ('ids' === $format) {
            $ids = [];
            foreach ((array)($result['results'] ?? []) as $item) {
                if (isset($item['document_id'])) {
                    $ids[] = (string)(int)$item['document_id'];
                }
            }
            $this->line(implode(' ', $ids));
            return;
        }

        if ('json' === $format || 'yaml' === $format) {
            $this->printValue($result, $format);
            return;
        }

        $items  = (array)($result['results'] ?? []);
        $fields = $this->resolveFields($assocArgs, [
            'document_id',
            'provider',
            'document_type',
            'parent_id',
            'invoice_number',
            'status',
            'total',
            'date_created',
        ]);

        $this->formatItems($format, $fields, $items);
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,mixed> $assocArgs
     *
     * @return void
     */
    private function displayDocumentPayload(array $payload, array $assocArgs)
    {
        $format = $this->resolveFormat($assocArgs);

        if ('count' === $format) {
            $this->line('1');
            return;
        }

        if ('ids' === $format) {
            $this->line(isset($payload['document_id']) ? (string)(int)$payload['document_id'] : '');
            return;
        }

        if ('json' === $format || 'yaml' === $format) {
            $this->printValue($payload, $format);
            return;
        }

        $fields = $this->resolveFields($assocArgs, [
            'document_id',
            'provider',
            'document_type',
            'invoice_number',
            'status',
            'total',
            'currency',
            'date_created',
            'channel',
        ]);

        $this->formatItems($format, $fields, [$payload]);
    }

    /**
     * @param array<string,mixed> $assocArgs
     * @param array<int,string>   $allowedKeys
     *
     * @return array<string,mixed>
     */
    private function pickAssoc(array $assocArgs, array $allowedKeys)
    {
        $picked = [];
        foreach ($allowedKeys as $key) {
            if (array_key_exists($key, $assocArgs) && '' !== $assocArgs[$key] && null !== $assocArgs[$key]) {
                $picked[$key] = $assocArgs[$key];
            }
        }

        return $picked;
    }

    /**
     * @param array<string,mixed> $assocArgs
     *
     * @return string
     */
    private function resolveFormat(array $assocArgs)
    {
        $format = isset($assocArgs['format']) ? sanitize_key((string)$assocArgs['format']) : 'table';
        $allowed = ['table', 'csv', 'json', 'yaml', 'ids', 'count'];

        return in_array($format, $allowed, true) ? $format : 'table';
    }

    /**
     * @param array<string,mixed> $assocArgs
     * @param array<int,string>   $defaultFields
     *
     * @return array<int,string>
     */
    private function resolveFields(array $assocArgs, array $defaultFields)
    {
        if (empty($assocArgs['fields'])) {
            return $defaultFields;
        }

        $fields = array_filter(array_map('trim', explode(',', (string)$assocArgs['fields'])));

        return ! empty($fields) ? array_values($fields) : $defaultFields;
    }

    /**
     * @param mixed $result
     *
     * @return void
     */
    private function haltOnError($result)
    {
        if (is_object($result) && class_exists('\WP_Error') && $result instanceof \WP_Error) {
            $this->error($result->get_error_message());
        }

        if (is_array($result) && ! empty($result['error'])) {
            $message = ! empty($result['message']) ? (string)$result['message'] : 'POP invoice command failed.';
            $this->error($message);
        }
    }

    /**
     * @param string            $format
     * @param array<int,string> $fields
     * @param array<int,mixed>  $items
     *
     * @return void
     */
    private function formatItems($format, array $fields, array $items)
    {
        if (class_exists('\WP_CLI\Formatter')) {
            $formatterArgs = ['format' => $format, 'fields' => implode(',', $fields)];
            $formatter = new \WP_CLI\Formatter($formatterArgs, $fields);
            $formatter->display_items($items);
            return;
        }

        $this->printValue($items, 'json');
    }

    /**
     * @param mixed  $value
     * @param string $format
     *
     * @return void
     */
    private function printValue($value, $format)
    {
        if (class_exists('\WP_CLI') && method_exists('\WP_CLI', 'print_value')) {
            \WP_CLI::print_value($value, ['format' => $format]);
            return;
        }

        $this->line($this->encodeJson($value));
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    private function encodeJson($value)
    {
        return (string)wp_json_encode($value);
    }

    /**
     * @param string $message
     *
     * @return void
     */
    private function line($message)
    {
        if (class_exists('\WP_CLI') && method_exists('\WP_CLI', 'line')) {
            \WP_CLI::line($message);
            return;
        }

        // The command is only registered under WP-CLI, which prints the line; with no WP-CLI there is no command line to print to.
    }

    /**
     * @param string $message
     *
     * @return void
     */
    private function error($message)
    {
        if (class_exists('\WP_CLI') && method_exists('\WP_CLI', 'error')) {
            \WP_CLI::error($message);
            return;
        }

        throw new \RuntimeException(esc_html((string)$message));
    }
}
