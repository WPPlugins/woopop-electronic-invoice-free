<?php
/**
 * GermanyBundle.php
 *
 * Germany document corridor: the ZUGFeRD / Factur-X bundle (hybrid PDF, PDF and XML) a German shop can choose
 * instead of PEPPOL. Everything that names it lives here and in `inc/germany-bundle`, which a package that is
 * not for Germany leaves out (`exclude_paths` of build/targets.json). The shared code reaches it only behind
 * `packageShips('germany-bundle')`.
 *
 * @since      7.1.0
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 */

namespace WcElectronInvoice;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use WcElectronInvoice\Admin\Settings\OptionPage;
use WcElectronInvoice\Providers\OrderQuery;
use WcElectronInvoice\Xml\CreateXml;
use WcElectronInvoice\Xml\ExportRequest;

/**
 * Class GermanyBundle
 */
final class GermanyBundle
{
    public const CORRIDOR_PEPPOL  = 'peppol';
    public const CORRIDOR_ZUGFERD = 'zugferd';

    /**
     * Document endpoint formats of the bundle: the hybrid PDF alone and the ZIP of the three files.
     */
    public const FORMATS = ['zugferd', 'zugferd_zip'];

    /**
     * Kind of document of the hybrid PDFs: the folder of the uploads directory they are saved to is "pop-" and this.
     */
    public const STORAGE_KIND = 'zugferd';

    /**
     * Folder (under the uploads directory) the hybrid PDFs are saved to.
     */
    public const STORAGE_FOLDER = 'pop-' . self::STORAGE_KIND;

    /**
     * The option of the bundle that the wizard may write when the account sends it (see WizardConfiguration).
     *
     * @return array<string,array<string,mixed>>
     */
    public static function wizardConfigurationRules(): array
    {
        return [
            'de_document_corridor' => ['type' => 'enum', 'values' => ['zugferd', 'peppol']],
        ];
    }

    /**
     * Return the configured Germany document corridor.
     *
     * Local option is the primary source. Filters and cached remote payloads can
     * override it until the dedicated local setting is fully rolled out.
     *
     * @return string
     */
    public static function corridor(): string
    {
        $corridor = trim((string)get_option('wc_el_inv-de_document_corridor', ''));

        if ('' === $corridor) {
            $cachedRemote = get_option('wc_el_inv-account_document_preferences', []);
            if (is_array($cachedRemote) && isset($cachedRemote['de_document_corridor'])) {
                $corridor = trim((string)$cachedRemote['de_document_corridor']);
            }
        }

        $corridor = strtolower(trim((string)apply_filters('wc_el_inv-de_document_corridor', $corridor)));

        return $corridor;
    }

    /**
     * Returns true when the current DE context must use the ZUGFeRD bundle flow.
     *
     * @return bool
     */
    public static function isContext(): bool
    {
        return 'DE' === Integrations::getNormalizedShopCountry() &&
               self::CORRIDOR_ZUGFERD === self::corridor();
    }

    /**
     * Whether $format is one of the bundle formats of the document endpoint.
     *
     * @param mixed $format
     *
     * @return bool
     */
    public static function isFormat($format): bool
    {
        return in_array($format, self::FORMATS, true);
    }

    /**
     * Whether $return is the value popApi() takes for the single hybrid PDF (the ZIP reuses the same API call).
     *
     * @param mixed $return
     *
     * @return bool
     */
    public static function isBundleReturn($return): bool
    {
        return 'zugferd' === $return;
    }

    /**
     * POP API route of the bundle for a German shop (the filter can override it, an empty route means "not configured").
     *
     * @param string $country
     *
     * @return string
     */
    public static function apiRoute(string $country): string
    {
        $route = defined('XML_ZUGFERD_API_ROUTE') && XML_ZUGFERD_API_ROUTE ? XML_ZUGFERD_API_ROUTE : '';

        return apply_filters('wc_el_inv-zugferd_api_route', $route, $country);
    }

    /**
     * Which document endpoint actions are shown for a shop in the bundle context.
     *
     * @return array<string,bool>
     */
    public static function actionVisibility(): array
    {
        return [
            'xml'         => false,
            'xml_view'    => false,
            'xml_save'    => false,
            'pdf'         => false,
            'zugferd'     => true,
            'zugferd_zip' => true,
        ];
    }

    /**
     * Document endpoint links of the bundle formats.
     *
     * @param callable $build Builds the URL of a format, with the arguments of the screen that calls.
     *
     * @return array<string,string>
     */
    public static function actionUrls(callable $build): array
    {
        return [
            'zugferd'     => $build('zugferd'),
            'zugferd_zip' => $build('zugferd_zip'),
        ];
    }

    /**
     * The two bundle action links, ahead of the standard ones.
     *
     * @param string               $output
     * @param array<string,string> $urls
     * @param array<string,bool>   $visibility
     *
     * @return string
     */
    public static function appendActionLinks(string $output, array $urls, array $visibility): string
    {
        if (! empty($visibility['zugferd']) && ! empty($urls['zugferd'])) {
            $output .= sprintf(
                '<a class="pop-action button button-primary action-endpoint action-download" target="_blank" href="%1$s" title="%2$s">%3$s</a>',
                $urls['zugferd'],
                esc_html__('Download ZUGFeRD PDF', WC_EL_INV_TEXTDOMAIN),
                \WcElectronInvoice\Functions\popActionIcon('document')
            );
        }

        if (! empty($visibility['zugferd_zip']) && ! empty($urls['zugferd_zip'])) {
            $output .= sprintf(
                '<a class="pop-action button button-secondary action-endpoint action-download" target="_blank" href="%1$s" title="%2$s">%3$s</a>',
                $urls['zugferd_zip'],
                esc_html__('Download ZUGFeRD Bundle (ZIP)', WC_EL_INV_TEXTDOMAIN),
                \WcElectronInvoice\Functions\popActionIcon('archive')
            );
        }

        return $output;
    }

    /**
     * Meta keys of the cached files, by alias, that the bundle adds to the ones of an invoice or a credit note.
     *
     * @param bool $isRefund
     *
     * @return array<string,string>
     */
    public static function cachedMetaKeys(bool $isRefund): array
    {
        return $isRefund
            ? ['zugferd_hybrid_pdf' => 'pop_credit_note_file_zugferd_hybrid_pdf']
            : ['zugferd_hybrid_pdf' => 'pop_invoice_file_zugferd_hybrid_pdf'];
    }

    /**
     * Cached attachment meta definition of the hybrid PDF, for an invoice or a credit note.
     *
     * @param string $documentType 'invoice' or 'credit_note'.
     *
     * @return array<string,array<string,string>>
     */
    public static function attachmentDefinitions(string $documentType): array
    {
        if ('credit_note' === $documentType) {
            return [
                'pop_credit_note_file_zugferd_hybrid_pdf' => [
                    'document_type'  => 'credit_note',
                    'document_label' => __('Credit Note', WC_EL_INV_TEXTDOMAIN),
                    'format'         => 'zugferd_hybrid_pdf',
                    'format_label'   => __('ZUGFeRD PDF', WC_EL_INV_TEXTDOMAIN),
                ],
            ];
        }

        return [
            'pop_invoice_file_zugferd_hybrid_pdf' => [
                'document_type'  => 'invoice',
                'document_label' => __('Invoice', WC_EL_INV_TEXTDOMAIN),
                'format'         => 'zugferd_hybrid_pdf',
                'format_label'   => __('ZUGFeRD PDF', WC_EL_INV_TEXTDOMAIN),
            ],
        ];
    }

    /**
     * The hybrid PDF in the cache information of a document (the paths stored and whether the files are readable).
     *
     * @param array<string,string> $metaPaths       Raw cached paths by alias, see getCachedDocumentAttachmentMetaPaths().
     * @param callable             $hasReadableFile Takes a stored path and an extension, returns bool.
     *
     * @return array{meta: array<string,string>, exists: array<string,bool>}
     */
    public static function cacheInfo(array $metaPaths, callable $hasReadableFile): array
    {
        $hybrid = isset($metaPaths['zugferd_hybrid_pdf']) ? (string)$metaPaths['zugferd_hybrid_pdf'] : '';

        return [
            'meta'   => ['zugferd_hybrid_pdf' => $hybrid],
            'exists' => ['zugferd_hybrid_pdf' => $hasReadableFile($hybrid, 'pdf')],
        ];
    }

    /**
     * Meta keys of the hybrid PDFs, to clear together with the other cached files when the order data change.
     *
     * @return string[]
     */
    public static function cachedFileMetaKeys(): array
    {
        return [
            'pop_invoice_file_zugferd_hybrid_pdf',
            'pop_credit_note_file_zugferd_hybrid_pdf',
        ];
    }

    /**
     * Serve the bundle formats from the local cache (no POP API call: no credits consumed when the files are saved).
     *
     * Exits after serving; returns when the files are not all cached, so that createFromCloud() generates them.
     *
     * @param string $returnFile 'zugferd' or 'zugferd_zip'.
     * @param mixed  $order      The invoice owner (the parent order of a refund).
     * @param string $type       'shop_order' or 'shop_order_refund'.
     * @param int    $objID
     *
     * @return void
     */
    public static function serveLocalFile(string $returnFile, $order, string $type, int $objID): void
    {
        $xml_invoice_file            = $order->get_meta('pop_invoice_file_xml') ?: null;
        $xml_credit_note_file        = $order->get_meta('pop_credit_note_file_xml') ?: null;
        $pdf_invoice_file            = $order->get_meta('pop_invoice_file_pdf') ?: null;
        $pdf_credit_note_file        = $order->get_meta('pop_credit_note_file_pdf') ?: null;
        $zugferd_hybrid_invoice_file = $order->get_meta('pop_invoice_file_zugferd_hybrid_pdf') ?: null;
        $zugferd_hybrid_credit_file  = $order->get_meta('pop_credit_note_file_zugferd_hybrid_pdf') ?: null;

        if ('zugferd_zip' === $returnFile) {
            // Serve a ZIP of all three ZUGFeRD artefacts from local cache.
            // No POP API call here: zero credits consumed when files are already saved.
            $filePaths = ('shop_order_refund' === $type)
                ? [$zugferd_hybrid_credit_file, $pdf_credit_note_file, $xml_credit_note_file]
                : [$zugferd_hybrid_invoice_file, $pdf_invoice_file, $xml_invoice_file];

            $absolutePaths = [];
            foreach ($filePaths as $path) {
                if ($path && file_exists(\WcElectronInvoice\Functions\documentAbsolutePath($path))) {
                    $absolutePaths[] = \WcElectronInvoice\Functions\documentAbsolutePath($path);
                }
            }

            if (count($absolutePaths) === 3) {
                $tempZipDir  = \WcElectronInvoice\Functions\getSecureTempDir('zip');
                $hybridPath  = 'shop_order_refund' === $type ? $zugferd_hybrid_credit_file : $zugferd_hybrid_invoice_file;
                $bundleBase  = $hybridPath ? preg_replace('/-zugferd\.pdf$/i', '', basename($hybridPath)) : ('zugferd-bundle-' . $objID);
                $zipFileName = sanitize_file_name($bundleBase . '-bundle.zip');
                $zipPath     = $tempZipDir . $zipFileName;
                if (CreateXml::createZip($absolutePaths, $zipPath, true)) {
                    \WcElectronInvoice\Functions\streamFileForDownload($zipPath, $zipFileName, 'application/zip');
                    \WcElectronInvoice\Functions\fsDelete($zipPath);
                    exit;
                }
            }

            // Files not fully cached: fall through so createFromCloud() triggers generation.
            return;
        }

        // Single hybrid PDF.
        if (! (
            $zugferd_hybrid_invoice_file && file_exists(\WcElectronInvoice\Functions\documentAbsolutePath($zugferd_hybrid_invoice_file)) ||
            $zugferd_hybrid_credit_file && file_exists(\WcElectronInvoice\Functions\documentAbsolutePath($zugferd_hybrid_credit_file))
        )) {
            return;
        }

        $pdf_path = 'shop_order_refund' === $type ? $zugferd_hybrid_credit_file : $zugferd_hybrid_invoice_file;
        if ($pdf_path) {
            \WcElectronInvoice\Functions\serveLocalPdfDocument($pdf_path, 'attachment');
        }
    }

    /**
     * The bundle of a document that is not cached yet: one POP API call, then the single hybrid PDF is sent to the
     * browser or the three files are zipped from the cache. Always ends the request.
     *
     * @param string      $returnFile 'zugferd' or 'zugferd_zip'.
     * @param string|null $apiRoute   Route of the bundle API.
     * @param array       $params     Payload of the POP API call.
     * @param object      $obj        Document data (id, provider, filename).
     * @param string      $country    Country of the invoice, for the log.
     *
     * @return void
     */
    public static function createFromCloud(string $returnFile, $apiRoute, array $params, $obj, string $country): void
    {
        $result = false;
        if ($apiRoute) {
            // zugferd_zip reuses the same API call as zugferd; files are saved to disk
            // by popApi() and we build the ZIP from the cached paths afterwards.
            $apiReturnFile = 'zugferd_zip' === $returnFile ? 'zugferd' : $returnFile;
            $result        = \WcElectronInvoice\Functions\popApi($apiRoute, ['method' => 'POST'], $params, $apiReturnFile);
        } else {
            \WcElectronInvoice\Functions\log(
                "createFromCloud > Missing ZUGFeRD API route for country {$country}\n"
            );
            \WcElectronInvoice\Functions\sendDocumentPageHeaders();
            echo esc_html__('ZUGFeRD API route not configured.', WC_EL_INV_TEXTDOMAIN);
            die();
        }

        if ('zugferd' === $returnFile) {
            // Single ZUGFeRD hybrid PDF download.
            \WcElectronInvoice\Functions\emitDocumentBody(trim((string)$result));
            die();
        }

        // Files were saved to disk by popApi() above; read all three from cache
        // and serve as a ZIP. No additional API call, no extra credits consumed.
        $providerOrder = OrderQuery::instance()
            ->getProviderOrder($obj->id, $obj->order_provider ?? 'woocommerce');
        if ($providerOrder) {
            $cachedPaths = \WcElectronInvoice\Functions\getCachedDocumentAttachmentPaths($providerOrder);
            if (count($cachedPaths) >= 3) {
                $tempZipDir  = \WcElectronInvoice\Functions\getSecureTempDir('zip');
                $zipFileName = sanitize_file_name(($obj->filename ?? ('zugferd-bundle-' . $obj->id)) . '-bundle.zip');
                $zipPath     = $tempZipDir . $zipFileName;
                if (CreateXml::createZip(array_values($cachedPaths), $zipPath, true)) {
                    \WcElectronInvoice\Functions\streamFileForDownload($zipPath, $zipFileName, 'application/zip');
                    \WcElectronInvoice\Functions\fsDelete($zipPath);
                    exit;
                }
            }
        }
        die();
    }

    /**
     * Resolve completed-order attachments for Germany ZUGFeRD.
     *
     * It reuses cached files when available and triggers at most one bundle
     * generation request when the cache is incomplete.
     *
     * @param mixed $order
     *
     * @return array<int,string>
     */
    public static function completedOrderAttachments($order): array
    {
        if (! Integrations::isGermanyBundleContext() || ! is_object($order) || ! method_exists($order, 'get_id')) {
            return [];
        }

        $providerOrder = OrderQuery::instance()->getProviderOrder($order->get_id(), 'woocommerce');
        if (! $providerOrder || ! is_subclass_of($providerOrder, '\WcElectronInvoice\Providers\Order')) {
            return [];
        }

        $cachedPaths = \WcElectronInvoice\Functions\getCachedDocumentAttachmentPaths($providerOrder);
        if (isset($cachedPaths['xml'], $cachedPaths['pdf'], $cachedPaths['zugferd_hybrid_pdf'])) {
            return array_values($cachedPaths);
        }

        $key = OptionPage::getK();
        $url = esc_url_raw(add_query_arg([
            'shop_order'  => $providerOrder->get_id(),
            'provider'    => 'woocommerce',
            'key'         => $key,
            'format'      => 'zugferd',
            'choice_type' => 'invoice',
            '_wpnonce'    => ExportRequest::nonce(),
            'v'           => time(),
        ], site_url('/' . \WcElectronInvoice\EndPoint\Endpoints::ENDPOINT)));

        wp_remote_get($url, \WcElectronInvoice\Functions\getSessionCookieArgs('application/pdf', 'admin', $url));

        $providerOrder = OrderQuery::instance()->getProviderOrder($order->get_id(), 'woocommerce');
        if (! $providerOrder || ! is_subclass_of($providerOrder, '\WcElectronInvoice\Providers\Order')) {
            return [];
        }

        $cachedPaths = \WcElectronInvoice\Functions\getCachedDocumentAttachmentPaths($providerOrder);
        if (isset($cachedPaths['xml'], $cachedPaths['pdf'], $cachedPaths['zugferd_hybrid_pdf'])) {
            return array_values($cachedPaths);
        }

        return [];
    }

    /**
     * Return the normalized ZUGFeRD bundle node from a POP API success payload.
     *
     * @param array|null $payload
     *
     * @return array|null
     */
    public static function bundlePayload(?array $payload): ?array
    {
        if (! is_array($payload)) {
            return null;
        }

        $candidate = $payload;
        if (isset($payload['data']) && is_array($payload['data'])) {
            $candidate = $payload['data'];
        }

        if (! isset($candidate['attachments']) || ! is_array($candidate['attachments'])) {
            return null;
        }

        if (! isset($candidate['attachments']['pdf'], $candidate['attachments']['xml'], $candidate['attachments']['hybrid_pdf'])) {
            return null;
        }

        return $candidate;
    }

    /**
     * The bundle node of the body of a POP API answer, or null when it is not a bundle.
     *
     * @param string $body
     *
     * @return array|null
     */
    public static function bundlePayloadFromBody($body): ?array
    {
        $decoded = \WcElectronInvoice\Functions\parsePopApiJsonBody($body);
        if ($decoded['ok']) {
            return self::bundlePayload($decoded['data']);
        }

        return null;
    }

    /**
     * Extract base64 file contents from a ZUGFeRD bundle attachment node.
     *
     * @param mixed $node
     *
     * @return string|null
     */
    public static function decodeAttachment($node): ?string
    {
        if (! is_array($node)) {
            return null;
        }

        $base64 = isset($node['content_base64']) ? (string)$node['content_base64'] : '';
        if ('' === $base64) {
            return null;
        }

        $decoded = base64_decode($base64, true);

        return false === $decoded ? null : $decoded;
    }

    /**
     * Headers of the hybrid PDF download and its content, for the answer of popApi().
     *
     * @param array  $bundle   Bundle node of the answer.
     * @param string $fileName File name, without extension.
     *
     * @return string
     */
    public static function hybridPdfResponse(array $bundle, string $fileName): string
    {
        $hybridPdf = self::decodeAttachment($bundle['attachments']['hybrid_pdf']);
        @header('Content-Type: application/pdf');
        @header("Content-Disposition: attachment;filename={$fileName}-zugferd.pdf");

        return is_string($hybridPdf) ? $hybridPdf : '';
    }

    /**
     * Save the three files of a bundle (XML, PDF, hybrid PDF) and the meta that points to them.
     *
     * @param array  $bundle          Bundle node of the answer.
     * @param string $fileName        File name, without extension.
     * @param string $type            'shop_order' or 'shop_order_refund'.
     * @param mixed  $order           Provider order that owns the files.
     * @param string $xmlDir          Absolute folder of the XML.
     * @param string $pdfDir          Absolute folder of the PDF.
     * @param string $xmlFilePath     Relative path to store in the meta for the XML.
     * @param string $pdfFilePath     Relative path to store in the meta for the PDF.
     * @param string $uploadsBaseDir  Base folder of the uploads.
     * @param string $year
     * @param string $month
     * @param string $documentDir     Folder of the document inside the month, with trailing slash (#454).
     *
     * @return void
     */
    public static function saveBundle(
        array $bundle,
        string $fileName,
        string $type,
        $order,
        string $xmlDir,
        string $pdfDir,
        string $xmlFilePath,
        string $pdfFilePath,
        string $uploadsBaseDir,
        string $year,
        string $month,
        string $documentDir = ''
    ): void {
        $zugferd_dir                  = trailingslashit($uploadsBaseDir) . self::STORAGE_FOLDER . "/{$year}/{$month}/{$documentDir}";
        $relative_zugferd_dir         = \WcElectronInvoice\Functions\documentRelativePath($zugferd_dir);
        $zugferd_hybrid_pdf_file_path = $relative_zugferd_dir . $fileName . '-zugferd.pdf';

        $xmlContent       = self::decodeAttachment($bundle['attachments']['xml']);
        $pdfContent       = self::decodeAttachment($bundle['attachments']['pdf']);
        $hybridPdfContent = self::decodeAttachment($bundle['attachments']['hybrid_pdf']);

        if (is_string($xmlContent) && '' !== $xmlContent) {
            \WcElectronInvoice\Functions\popSaveFileSafely($xmlContent, $fileName . '.xml', $xmlDir);
            if ('shop_order_refund' === $type) {
                $order->update_meta('pop_credit_note_file_xml', $xmlFilePath);
            } else {
                $order->update_meta('pop_invoice_file_xml', $xmlFilePath);
            }
        }

        if (is_string($pdfContent) && 0 === strpos($pdfContent, '%PDF-')) {
            \WcElectronInvoice\Functions\popSaveFileSafely($pdfContent, $fileName . '.pdf', $pdfDir);
            if ('shop_order_refund' === $type) {
                $order->update_meta('pop_credit_note_file_pdf', $pdfFilePath);
            } else {
                $order->update_meta('pop_invoice_file_pdf', $pdfFilePath);
            }
        }

        if (is_string($hybridPdfContent) && 0 === strpos($hybridPdfContent, '%PDF-')) {
            \WcElectronInvoice\Functions\popSaveFileSafely($hybridPdfContent, $fileName . '-zugferd.pdf', $zugferd_dir);
            if ('shop_order_refund' === $type) {
                $order->update_meta('pop_credit_note_file_zugferd_hybrid_pdf', $zugferd_hybrid_pdf_file_path);
            } else {
                $order->update_meta('pop_invoice_file_zugferd_hybrid_pdf', $zugferd_hybrid_pdf_file_path);
            }
        }

        $order->save();
    }

    /**
     * Absolute folder (with trailing slash) the hybrid PDFs are saved to, to delete with the other saved files.
     *
     * @param string $uploadsBaseDir
     *
     * @return string
     */
    public static function storageDir(string $uploadsBaseDir): string
    {
        return trailingslashit($uploadsBaseDir) . self::STORAGE_FOLDER . '/';
    }
}
