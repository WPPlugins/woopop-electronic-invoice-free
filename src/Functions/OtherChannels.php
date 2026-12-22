<?php
/**
 * OtherChannels.php
 *
 * Procedural helpers of the invoice channels a channel-vertical package does not target: the Aruba / SdI via PEC
 * upload helpers, the send-credit charge of the Fatture in Cloud, Aruba and SdI via PEC add-ons and the readable
 * description of the SdI validation errors. Loaded by requires.php only when the package ships OtherChannels.
 *
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 */

namespace WcElectronInvoice\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Map Aruba/SDI-PEC upload precondition reason to normalized metadata.
 *
 * @param string $channel
 * @param string $reason
 *
 * @return array{code:int,message_key:string}
 */
function mapUploadPreconditionError(string $channel, string $reason): array
{
    $channel = strtolower(trim($channel));
    $reason  = strtolower(trim($reason));

    if ('aruba' !== $channel && 'sdi_pec' !== $channel) {
        return ['code' => 501, 'message_key' => 'upload_error'];
    }

    $map = [
        'xml_invalid'             => ['code' => 501, 'message_key' => 'xml_invalid'],
        'invalid_email_recipient' => ['code' => 501, 'message_key' => 'invalid_email_recipient'],
        'upload_failed'           => ['code' => 501, 'message_key' => 'upload_failed'],
        'empty_upload_filename'   => ['code' => 501, 'message_key' => 'empty_upload_filename'],
    ];

    if (isset($map[$reason])) {
        return $map[$reason];
    }

    return ['code' => 501, 'message_key' => 'upload_error'];
}

/**
 * Build Aruba upload payload in a deterministic format.
 *
 * @param string $xmlBase64
 *
 * @return array<string,mixed>
 */
function buildArubaUploadPayload(string $xmlBase64): array
{
    return [
        'dataFile'        => $xmlBase64,
        'credential'      => '',
        'domain'          => '',
        'senderPIVA'      => '',
        'skipExtraSchema' => false,
    ];
}

/**
 * Charge one send credit for an SDK-direct addon (fattureincloud, aruba, sdi-pec) after
 * its own direct send to the provider has already succeeded. See
 * docs/fic-aruba-pec-send-credit-plan.md: these three addons never route the send itself
 * through popApi()/pop-api — this is the only point where pop-api learns a send happened
 * at all, and the only point where the credit is charged. Never called before the send is
 * confirmed successful, so there is no rollback/refund path to build.
 *
 * Best-effort: a failure here (network, pop-api down) is logged but never undoes or
 * blocks the already-successful send — the document already reached the provider.
 *
 * @param string $addon          'fattureincloud', 'aruba', or 'sdi-pec'.
 * @param string $documentNumber The real invoice/credit-note number POP or the provider
 *                                assigned to this document (FIC's own returned number for
 *                                'fattureincloud', POP's assigned number for 'aruba'/
 *                                'sdi-pec'). Stored as-is in pop-api's user-visible log —
 *                                display only, NOT the idempotency key (see $orderId).
 * @param string      $orderId            WooCommerce order/refund id — the base
 *                                         idempotency key on pop-api's side (a retry for
 *                                         the same order never charges twice). Deliberately
 *                                         not $documentNumber: a provider (Fatture in
 *                                         Cloud) can reassign a deleted document's number
 *                                         to a different order, which silently defeated
 *                                         idempotency when the number alone was used —
 *                                         found via a real staging test. $orderId is stable
 *                                         and under our own control, never reassigned
 *                                         externally.
 * @param string|null $providerDocumentId Optional: the provider's own internal document id
 *                                         (currently only meaningful for Fatture in Cloud —
 *                                         pass `$issuedDocumentInv->getData()->getId()`,
 *                                         NOT `getNumber()`, which is the reassignable one).
 *                                         When supplied, a genuine resend of the same order
 *                                         after the user deletes it on the provider's side
 *                                         charges again (a real, distinct send action), while
 *                                         a retry of the same attempt (same provider id)
 *                                         stays protected from a double charge. Aruba and
 *                                         SdI via PEC have no delete action in their own UI,
 *                                         so this stays null for them — $orderId alone is
 *                                         correct there.
 *
 * @return bool True if the credit was charged (or already had been, for a repeated
 *              order/document), false on any failure.
 */
function chargeSendCredit(string $addon, string $documentNumber, string $orderId, ?string $providerDocumentId = null): bool
{
    $licenseKey = \WcElectronInvoice\Admin\Settings\OptionPage::init()->getOptions('license_key') ?: null;
    if (! $licenseKey) {
        log("chargeSendCredit - missing license_key for addon '{$addon}', document '{$documentNumber}'");

        return false;
    }

    if ('' === trim($documentNumber)) {
        log("chargeSendCredit - missing document number for addon '{$addon}', order '{$orderId}'");

        return false;
    }

    if ('' === trim($orderId)) {
        log("chargeSendCredit - missing order id for addon '{$addon}', document '{$documentNumber}', cannot charge without an idempotency key");

        return false;
    }

    $body = array(
        'license_key'     => $licenseKey,
        'environment'     => getPopApiEnvironment(),
        'addon'           => $addon,
        'correlation_id'  => $documentNumber,
        'order_id'        => $orderId,
    );

    if (null !== $providerDocumentId && '' !== trim($providerDocumentId)) {
        $body['provider_document_id'] = $providerDocumentId;
    }

    $response = wp_remote_post(QUOTA_CHARGE_SEND_API_ROUTE, array(
        'headers'     => array(
            'Content-Type' => 'application/json; charset=UTF-8',
            'X-API-Key'    => $licenseKey,
        ),
        'timeout'     => 10,
        'redirection' => 5,
        'sslverify'   => true,
        'body'        => wp_json_encode($body),
    ));

    if (is_wp_error($response)) {
        log("chargeSendCredit - request error for addon '{$addon}', document '{$documentNumber}': " . $response->get_error_message());

        return false;
    }

    $code = (int)wp_remote_retrieve_response_code($response);
    if ($code < 200 || $code >= 300) {
        log("chargeSendCredit - non-2xx response ({$code}) for addon '{$addon}', document '{$documentNumber}': " . wp_remote_retrieve_body($response));

        return false;
    }

    return true;
}

/**
 * Fields of the SdI invoice that the validation of the XML can reject, with the label shown to the merchant and the
 * kind of hint that explains where to fix them.
 *
 * Keys are the property paths of the SdI tags with every list index generalized to [*] and compared in lower case.
 * A path matches a key when it ends with it, so a prefix added by the API does not matter; the longest key wins.
 * A path that matches nothing is shown as it is, never dropped.
 *
 * @return array<string,array{label:string,hint:string}>
 */
function sdiViolationFields(): array
{
    $parties = array(
        'cessionarioCommittente' => array(
            // translators: %s: name of an invoice field, for example "VAT number".
            'template' => __('%s (customer)', WC_EL_INV_TEXTDOMAIN),
            'hints'    => array('vat' => 'customer_vat', 'tax_code' => 'customer_tax_code', 'other' => 'customer'),
        ),
        'cedentePrestatore'      => array(
            // translators: %s: name of an invoice field, for example "VAT number".
            'template' => __('%s (seller)', WC_EL_INV_TEXTDOMAIN),
            'hints'    => array('vat' => 'seller', 'tax_code' => 'seller', 'other' => ''),
        ),
    );

    $partyFields = array(
        'datiAnagrafici.idFiscaleIVA.idCodice'    => array(__('VAT number', WC_EL_INV_TEXTDOMAIN), 'vat'),
        'datiAnagrafici.codiceFiscale'            => array(__('Tax Code', WC_EL_INV_TEXTDOMAIN), 'tax_code'),
        'datiAnagrafici.anagrafica.denominazione' => array(__('Company name', WC_EL_INV_TEXTDOMAIN), 'other'),
        'datiAnagrafici.anagrafica.nome'          => array(__('First name', WC_EL_INV_TEXTDOMAIN), 'other'),
        'datiAnagrafici.anagrafica.cognome'       => array(__('Last name', WC_EL_INV_TEXTDOMAIN), 'other'),
        'sede.indirizzo'                          => array(__('Address', WC_EL_INV_TEXTDOMAIN), 'other'),
        'sede.numeroCivico'                       => array(__('Street number', WC_EL_INV_TEXTDOMAIN), 'other'),
        'sede.cap'                                => array(__('Postcode', WC_EL_INV_TEXTDOMAIN), 'other'),
        'sede.comune'                             => array(__('City', WC_EL_INV_TEXTDOMAIN), 'other'),
        'sede.provincia'                          => array(__('Province', WC_EL_INV_TEXTDOMAIN), 'other'),
        'sede.nazione'                            => array(__('Country', WC_EL_INV_TEXTDOMAIN), 'other'),
    );

    $fields = array();
    foreach ($parties as $party => $partyConfig) {
        foreach ($partyFields as $path => $field) {
            $fields["{$party}.{$path}"] = array(
                'label' => sprintf($partyConfig['template'], $field[0]),
                'hint'  => $partyConfig['hints'][$field[1]],
            );
        }
    }
    $fields['cedentePrestatore.datiAnagrafici.regimeFiscale'] = array(
        'label' => sprintf($parties['cedentePrestatore']['template'], __('Tax regime', WC_EL_INV_TEXTDOMAIN)),
        'hint'  => 'seller',
    );

    $fixed = array(
        'datiTrasmissione.codiceDestinatario'                 => array(__('Recipient code', WC_EL_INV_TEXTDOMAIN), 'customer'),
        'datiTrasmissione.pecDestinatario'                    => array(__('Recipient PEC address', WC_EL_INV_TEXTDOMAIN), 'customer'),
        'datiGeneraliDocumento.tipoDocumento'                 => array(__('Document type', WC_EL_INV_TEXTDOMAIN), ''),
        'datiGeneraliDocumento.divisa'                        => array(__('Currency', WC_EL_INV_TEXTDOMAIN), ''),
        'datiGeneraliDocumento.data'                          => array(__('Invoice Date', WC_EL_INV_TEXTDOMAIN), ''),
        'datiGeneraliDocumento.numero'                        => array(__('Invoice number', WC_EL_INV_TEXTDOMAIN), ''),
        'datiGeneraliDocumento.importoTotaleDocumento'        => array(__('Document total', WC_EL_INV_TEXTDOMAIN), ''),
        'dettaglioLinee[*].descrizione'                       => array(__('Line description', WC_EL_INV_TEXTDOMAIN), ''),
        'dettaglioLinee[*].quantita'                          => array(__('Line quantity', WC_EL_INV_TEXTDOMAIN), ''),
        'dettaglioLinee[*].prezzoUnitario'                    => array(__('Line unit price', WC_EL_INV_TEXTDOMAIN), ''),
        'dettaglioLinee[*].prezzoTotale'                      => array(__('Line total price', WC_EL_INV_TEXTDOMAIN), ''),
        'dettaglioLinee[*].aliquotaIVA'                       => array(__('Line VAT rate', WC_EL_INV_TEXTDOMAIN), ''),
        'dettaglioLinee[*].natura'                            => array(__('Line VAT nature', WC_EL_INV_TEXTDOMAIN), 'nature'),
        'datiRiepilogo[*].aliquotaIVA'                        => array(__('Summary VAT rate', WC_EL_INV_TEXTDOMAIN), ''),
        'datiRiepilogo[*].natura'                             => array(__('Summary VAT nature', WC_EL_INV_TEXTDOMAIN), 'nature'),
        'datiRiepilogo[*].imponibileImporto'                  => array(__('Taxable amount', WC_EL_INV_TEXTDOMAIN), ''),
        'datiRiepilogo[*].imposta'                            => array(__('VAT amount', WC_EL_INV_TEXTDOMAIN), ''),
        'datiRiepilogo[*].riferimentoNormativo'               => array(__('Legal reference', WC_EL_INV_TEXTDOMAIN), 'nature'),
        'datiPagamento[*].dettaglioPagamento[*].modalitaPagamento'   => array(__('Payment method', WC_EL_INV_TEXTDOMAIN), ''),
        'datiPagamento[*].dettaglioPagamento[*].importoPagamento'    => array(__('Payment amount', WC_EL_INV_TEXTDOMAIN), ''),
        'datiPagamento[*].dettaglioPagamento[*].IBAN'                => array(__('IBAN', WC_EL_INV_TEXTDOMAIN), 'iban'),
        'datiPagamento[*].dettaglioPagamento[*].istitutoFinanziario' => array(__('Bank name', WC_EL_INV_TEXTDOMAIN), 'iban'),
    );
    foreach ($fixed as $path => $field) {
        $fields[$path] = array('label' => $field[0], 'hint' => $field[1]);
    }

    $normalized = array();
    foreach ($fields as $path => $field) {
        $normalized[strtolower($path)] = $field;
    }
    uksort($normalized, static function ($a, $b) {
        return strlen($b) <=> strlen($a);
    });

    return $normalized;
}

/**
 * Explanation of where a validation error is fixed.
 *
 * @param string $kind Hint kind of sdiViolationFields(): iban, nature, customer, customer_vat, customer_tax_code, seller.
 *
 * @return string Empty when the kind has no hint.
 */
function sdiViolationHint(string $kind): string
{
    switch ($kind) {
        case 'iban':
            return __('The IBAN comes from the first account of WooCommerce > Settings > Payments > Direct bank transfer: check that the account details are correct.', WC_EL_INV_TEXTDOMAIN);
        case 'nature':
            return __('Check the VAT nature set for the order and in the invoice settings.', WC_EL_INV_TEXTDOMAIN);
        case 'customer_vat':
            return __('Check the VAT number in the customer billing details of the order.', WC_EL_INV_TEXTDOMAIN);
        case 'customer_tax_code':
            return __('Check the tax code in the customer billing details of the order.', WC_EL_INV_TEXTDOMAIN);
        case 'customer':
            return __('Check the customer billing details of the order.', WC_EL_INV_TEXTDOMAIN);
        case 'seller':
            return __('Check your company details in the General tab of the invoice settings.', WC_EL_INV_TEXTDOMAIN);
    }

    return '';
}

/**
 * Turn the property path of a violation into the key used by sdiViolationFields().
 *
 * "dettaglioLinee[0].natura" and "dettaglioLinee.0.natura" both become "dettaglioLinee[*].natura".
 *
 * @param string $path
 *
 * @return string
 */
function normalizeSdiViolationPath(string $path): string
{
    $path = trim($path);
    $path = (string)preg_replace('/\[\d+\]/', '[*]', $path);
    $path = (string)preg_replace('/\.\d+(?=\.|$)/', '[*]', $path);

    return strtolower($path);
}

/**
 * Describe one violation of the SdI validation in plain words.
 *
 * The API answers with propertyPath, propertyContent, message and code. The path is translated into the name of the
 * field when it is known; an unknown path is kept as it is, so no information is lost.
 *
 * @param array<string,mixed>|object $violation
 *
 * @return array{field:string,path:string,value:string,reason:string,hint:string,code:string}
 */
function describeSdiViolation($violation): array
{
    $violation = (array)$violation;
    $scalar    = static function ($value): string {
        if (null === $value) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_scalar($value)) {
            return trim((string)$value);
        }

        return trim((string)wp_json_encode($value));
    };

    $path    = $scalar($violation['propertyPath'] ?? null);
    $value   = $scalar($violation['propertyContent'] ?? null);
    $reason  = $scalar($violation['message'] ?? null);
    $code    = $scalar($violation['code'] ?? null);
    $field   = '' !== $path ? $path : __('Unknown field', WC_EL_INV_TEXTDOMAIN);
    $hint    = '';

    if ('' !== $path) {
        $normalized = normalizeSdiViolationPath($path);
        foreach (sdiViolationFields() as $key => $known) {
            if ($normalized === $key || substr($normalized, -strlen($key) - 1) === ".{$key}") {
                $field = $known['label'];
                $hint  = sdiViolationHint($known['hint']);
                break;
            }
        }
    }

    return array(
        'field'  => $field,
        'path'   => $path,
        'value'  => '' !== $value ? $value : __('(empty)', WC_EL_INV_TEXTDOMAIN),
        'reason' => $reason,
        'hint'   => $hint,
        'code'   => $code,
    );
}

/**
 * Describe every violation of an SdI validation response.
 *
 * @param mixed $violations The violations list of the response, as decoded by json_decode().
 *
 * @return array<int,array{field:string,path:string,value:string,reason:string,hint:string,code:string}>
 */
function describeSdiViolations($violations): array
{
    if (! is_array($violations) && ! is_object($violations)) {
        return array();
    }

    $items = array();
    foreach ((array)$violations as $violation) {
        if (is_array($violation) || is_object($violation)) {
            $items[] = describeSdiViolation($violation);
        }
    }

    return $items;
}

/**
 * Plain text for the validation errors stored on the document and shown next to it.
 *
 * One block per field: its name, the value sent, the reason and, when known, the suggestion. The last line of each
 * block keeps what the API sent (path and code), so the original detail can be recovered from the stored text.
 *
 * @param array<int,array<string,string>> $items  Output of describeSdiViolations().
 * @param string                          $detail General description sent by the API; may be empty.
 *
 * @return string
 */
function formatSdiViolationsText(array $items, string $detail = ''): string
{
    $blocks = array();
    foreach ($items as $item) {
        $lines   = array();
        $lines[] = sprintf('%s: %s', __('Field', WC_EL_INV_TEXTDOMAIN), $item['field']);
        $lines[] = sprintf('%s: %s', __('Value sent', WC_EL_INV_TEXTDOMAIN), $item['value']);
        if ('' !== $item['reason']) {
            $lines[] = sprintf('%s: %s', __('Reason', WC_EL_INV_TEXTDOMAIN), $item['reason']);
        }
        if ('' !== $item['hint']) {
            $lines[] = sprintf('%s: %s', __('Suggestion', WC_EL_INV_TEXTDOMAIN), $item['hint']);
        }
        $technical = trim($item['path'] . ('' !== $item['code'] ? " [{$item['code']}]" : ''));
        if ('' !== $technical) {
            $lines[] = sprintf('%s: %s', __('Technical detail', WC_EL_INV_TEXTDOMAIN), $technical);
        }
        $blocks[] = implode("\n", $lines);
    }

    $text = implode("\n\n", $blocks);
    if ('' !== trim($detail)) {
        $text = trim($detail) . "\n\n" . $text;
    }

    return $text;
}
