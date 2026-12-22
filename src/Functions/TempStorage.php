<?php
/**
 * TempStorage.php
 *
 * Secure, WP_Filesystem-based scratch storage for generated documents (XML/PDF/ZIP)
 * that used to live in tempXml/tempPdf/tempZip inside the plugin folder. Those folders
 * are wiped on every plugin update and were reachable by a direct, unauthenticated URL.
 *
 * @since      7.1.0
 * @author     alfiopiccione <alfio.piccione@gmail.com>
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2026 POP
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

namespace WcElectronInvoice\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Initializes the global $wp_filesystem (direct-method credentials are not requested;
 * on setups where WP_Filesystem() can't determine a working method the caller sees the
 * usual false/failed-write return value from the wrapper it called).
 *
 * @return \WP_Filesystem_Base|null
 */
function getFilesystem()
{
    if (! function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    global $wp_filesystem;
    if (! $wp_filesystem instanceof \WP_Filesystem_Base) {
        WP_Filesystem();
    }

    return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
}

/**
 * Returns the protected scratch directory for a given document type, creating it and
 * its .htaccess guard if missing. Lives under wp_upload_dir(), never inside the plugin
 * folder, and never returned as a public URL by any caller.
 *
 * @param string $type 'xml', 'pdf' or 'zip'.
 *
 * @return string Trailing-slashed absolute path.
 */
function getSecureTempDir($type)
{
    $type       = preg_replace('/[^a-z]/', '', strtolower($type));
    $upload_dir = wp_upload_dir();
    $dir        = trailingslashit($upload_dir['basedir']) . 'pop-tmp/' . $type . '/';

    ensureHtaccessProtection($dir);

    return $dir;
}

/**
 * Writes $content to $path via WP_Filesystem.
 *
 * @return bool
 */
function fsPutContents($path, $content)
{
    $fs = getFilesystem();
    if (! $fs) {
        return false;
    }

    return (bool)$fs->put_contents($path, $content, FS_CHMOD_FILE);
}

/**
 * Writes the note added to a ZIP of documents when some of them were not created (#454): the reason and the
 * documents left out, so the user sees them in the archive instead of finding fewer files.
 *
 * @param array $documents Each item: 'id' and 'provider' of a document not created.
 *
 * @return string Absolute path of the note, or '' when it could not be written.
 */
function writeSkippedDocumentsNote(array $documents)
{
    if (empty($documents)) {
        return '';
    }

    // One block per reason; a document without a reason was left out by the lock of its file name.
    $byReason = [];
    foreach ($documents as $document) {
        $reason = (string)($document['reason'] ?? \WcElectronInvoice\Xml\ProgressiveLockException::userMessage());

        $byReason[$reason][] = sprintf(
            /* translators: 1: document id, 2: order provider (woocommerce, pmpro, ...) */
            __('Document #%1$d (%2$s)', WC_EL_INV_TEXTDOMAIN),
            (int)($document['id'] ?? 0),
            sanitize_key((string)($document['provider'] ?? ''))
        );
    }

    $lines = [];
    foreach ($byReason as $reason => $names) {
        $lines = array_merge($lines, empty($lines) ? [] : [''], [$reason, ''], $names);
    }

    $path = getSecureTempDir('xml') . 'documents-not-created-' . gmdate('Ymd-His') . '.txt';

    return fsPutContents($path, implode("\n", $lines) . "\n") ? $path : '';
}

/**
 * Copies $source to $destination via WP_Filesystem.
 *
 * @return bool
 */
function fsCopy($source, $destination)
{
    $fs = getFilesystem();
    if (! $fs) {
        return false;
    }

    return $fs->copy($source, $destination, true, FS_CHMOD_FILE);
}

/**
 * Deletes $path via WP_Filesystem. Never fatal: cleanup of a scratch file that fails
 * to delete is not worth interrupting the request for.
 *
 * @return bool
 */
function fsDelete($path)
{
    $fs = getFilesystem();
    if (! $fs || ! $fs->exists($path)) {
        return false;
    }

    return $fs->delete($path);
}

/**
 * @return bool
 */
function fsIsWritable($path)
{
    $fs = getFilesystem();

    return $fs ? $fs->is_writable($path) : false;
}

/**
 * @return bool
 */
function fsChmod($path, $mode)
{
    $fs = getFilesystem();

    return $fs ? $fs->chmod($path, $mode) : false;
}

/**
 * Creates $path (and parents) if missing, via WP_Filesystem.
 *
 * @return bool
 */
function fsMkdir($path)
{
    $fs = getFilesystem();
    if (! $fs) {
        return false;
    }

    return $fs->is_dir($path) || wp_mkdir_p($path);
}

/**
 * Reads $path via WP_Filesystem. Returns false if missing/unreadable.
 *
 * @return string|false
 */
function fsGetContents($path)
{
    $fs = getFilesystem();
    if (! $fs || ! $fs->exists($path)) {
        return false;
    }

    return $fs->get_contents($path);
}

/**
 * Builds one CSV line (same quoting/escaping rules as fputcsv()'s defaults),
 * so a CSV export can be built in memory and saved via WP_Filesystem instead
 * of streamed to a raw fopen() handle.
 *
 * @param array $fields
 *
 * @return string
 */
function buildCsvLine(array $fields)
{
    $out = array();
    foreach ($fields as $field) {
        $field = (string)$field;
        if (false !== strpbrk($field, ",\"\n\r")) {
            $field = '"' . str_replace('"', '""', $field) . '"';
        }
        $out[] = $field;
    }

    return implode(',', $out) . "\r\n";
}

/**
 * Streams $path to the browser as a download/inline response and exits.
 * Returns false (without exiting) only if the file can't be read.
 *
 * @param string $path
 * @param string $downloadName
 * @param string $contentType
 * @param string $disposition 'attachment' or 'inline'.
 *
 * @return bool
 */
function streamFileForDownload($path, $downloadName, $contentType, $disposition = 'attachment')
{
    $fs = getFilesystem();
    if (! $fs || ! $fs->exists($path)) {
        return false;
    }

    $contents = $fs->get_contents($path);
    if (false === $contents) {
        return false;
    }

    header('Content-Type: ' . $contentType);
    header('Content-Disposition: ' . $disposition . '; filename="' . sanitize_file_name($downloadName) . '"');
    header('Content-Length: ' . strlen($contents));
    emitDocumentBody((string)$contents);

    return true;
}

/**
 * Whether the current request asks for a JSON response (fetch/XHR callers).
 *
 * @param string|null $accept Accept header override, defaults to the request's.
 *
 * @return bool
 */
function requestAcceptsJson($accept = null)
{
    if (null === $accept) {
        $accept = isset($_SERVER['HTTP_ACCEPT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
    }

    return false !== stripos((string)$accept, 'application/json');
}

/**
 * Reports a failed export download: JSON for fetch callers, wp_die() page otherwise.
 *
 * @param string $message   Plain, already translated message (escaped here).
 * @param string $code      Machine-readable error code.
 * @param int    $status    HTTP status.
 * @param string $fileUrl   Optional link the user can follow instead.
 * @param string $linkLabel Translated label for $fileUrl.
 *
 * @return void
 */
function exportDownloadError($message, $code, $status = 500, $fileUrl = '', $linkLabel = '')
{
    if (requestAcceptsJson()) {
        $payload = ['code' => (string)$code, 'message' => (string)$message];
        if ('' !== $fileUrl) {
            $payload['file_url']   = esc_url_raw($fileUrl);
            $payload['link_label'] = (string)$linkLabel;
        }
        wp_send_json_error($payload, $status);

        return;
    }

    $html = esc_html($message);
    if ('' !== $fileUrl) {
        $html = sprintf('%s <a href="%s" target="_blank">%s</a>', $html, esc_url($fileUrl), esc_html($linkLabel));
    }
    // The page has no script and takes the same headers as the proforma in HTML: see sendDocumentPageHeaders().
    sendDocumentPageHeaders();
    wp_die(wp_kses($html, ['a' => ['href' => true, 'target' => true]]), 'error', ['response' => (int)$status]);
}
