<?php
/**
 * CloudApi.php
 *
 * @since      1.0.0
 * @package    ${NAMESPACE}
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

namespace WcElectronInvoice\Functions;

use WcElectronInvoice\Providers\OrderQuery;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * @param        $url
 * @param array  $args
 * @param array  $params
 * @param string $return
 *
 * @return mixed|string|null
 */
function popApi($url, array $args = array(), array $params = array(), string $return = 'string')
{
    if (! empty($params)) {
        $paramArgs = \WcElectronInvoice\Functions\filterInput($_GET, 'param_args', FILTER_UNSAFE_RAW);

        /**
         * @since 6.0.0
         * Having the user id, means the wizard has been completed.
         *
         * Some time in the future we can get rid of the user id and just check for a license_key.
         * This is just a temporary solution to avoid breaking changes, since the license_key was there even before 6.0.0.
         */
        $uid = (int)get_option('pop_account_user_id', false);
        if (empty($uid)) {
            $subject   = esc_html__('Complete Your Account Setup', WC_EL_INV_TEXTDOMAIN);
            $emailBody = esc_html__('To start generating electronic invoices (XML and PDF) using our plugin, you need to create an account on https://popapi.io.
				We’ve integrated a handy setup wizard directly into the plugin to guide you through the account creation process:
				1. Log in to your WordPress site.
				2. Go to the “General” section of the plugin and click on “Configure Account”, or navigate to the “Wizard Setup” section.
				3. Follow the wizard to complete the registration.
				Once the setup is complete, you’ll be able to generate electronic invoices without issues!
				For support inquiries, feel free to contact us at support@popapi.io.
				Thank you for choosing POP,
				The POP Team
				', WC_EL_INV_TEXTDOMAIN);

            sendEmailToAdminForError($subject, $emailBody);

            if (empty($params['license_key'])) {
                exit;
            }
        }

        /**
         * Filter params before json_encode and api request
         */
        $params = apply_filters('wc_el_inv-params_filter_before_api_request', $params);

        $json         = json_encode($params);
        $args['body'] = $json;

        // Returns the json of the API request
        if ('true' === $paramArgs) {
            $params['url_request'] = $url;
            wp_send_json($params, 200);
            exit;
        }
    }

    if (empty($args['body'])) {
        $data = array(
            'msg'  => __('Error: Empty body data', WC_EL_INV_TEXTDOMAIN),
            'code' => 500,
        );
        wp_send_json($data, 200, JSON_PRETTY_PRINT);
        exit;
    }

    // Get the base directory of uploads
    $upload_dir = wp_upload_dir();
    $year       = date('Y');
    $month      = date('m');

    $fileName = $params['data']['filename'];
    $objID    = $params['data']['id'];
    $provider = $params['data']['order_provider'];

    // Get order obj
    $order = OrderQuery::instance()->getProviderOrder($objID, $provider);
    $type  = $order->get_type();
    if (is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')) {
        $order = OrderQuery::instance()->getProviderOrder($order->get_parent_id(), $provider);
    }

    // Save directory for XML and PDF
    $xml_dir = trailingslashit($upload_dir['basedir']) . "pop-xml/{$year}/{$month}/";
    $pdf_dir = trailingslashit($upload_dir['basedir']) . "pop-pdf/{$year}/{$month}/";

    // File paths based on the requested name
    $wp_content_path  = trailingslashit(WP_CONTENT_DIR);
    $relative_xml_dir = str_replace($wp_content_path, 'wp-content/', $xml_dir);
    $relative_pdf_dir = str_replace($wp_content_path, 'wp-content/', $pdf_dir);

    $xml_file_path = $relative_xml_dir . $fileName . '.xml';
    if ('xml' === $return && true === boolval($params['data']['view'])) {
        $xml_file_path = $relative_xml_dir . $fileName . '_stylized.xml';
    }
    $pdf_file_path = $relative_pdf_dir . $fileName . '.pdf';

    $xml_invoice_file              = $order->get_meta('pop_invoice_file_xml') ?: null;
    $xml_credit_note_file          = $order->get_meta('pop_credit_note_file_xml') ?: null;
    $xml_invoice_file_stylized     = $order->get_meta('pop_invoice_file_xml_stylized') ?: null;
    $xml_credit_note_file_stylized = $order->get_meta('pop_credit_note_file_xml_stylized') ?: null;
    $pdf_invoice_file              = $order->get_meta('pop_invoice_file_pdf') ?: null;
    $pdf_credit_note_file          = $order->get_meta('pop_credit_note_file_pdf') ?: null;

    // If the XML or PDF file already exists, use its content or URL
    if ('xml' === $return &&
        (file_exists(ABSPATH . $xml_invoice_file) ||
         file_exists(ABSPATH . $xml_credit_note_file) ||
         file_exists(ABSPATH . $xml_invoice_file_stylized) ||
         file_exists(ABSPATH . $xml_credit_note_file_stylized)
        )
    ) {
        $xml_path = null;

        if (false === boolval($params['data']['view']) && 'shop_order_refund' === $type) {
            $xml_path = $xml_credit_note_file;
        } elseif (false === boolval($params['data']['view']) && 'shop_order' === $type) {
            $xml_path = $xml_invoice_file;
        }
        if (true === boolval($params['data']['view']) && 'shop_order_refund' === $type) {
            $xml_path = $xml_credit_note_file_stylized;
        } elseif (true === boolval($params['data']['view']) && 'shop_order' === $type) {
            $xml_path = $xml_invoice_file_stylized;
        }

        if ($xml_path) {
            // single Download file
            if (isset($params['data']['save']) && true === boolval($params['data']['save']) && false === boolval($params['data']['save_bulk'])) {
                $full_path = ABSPATH . $xml_path;
                if (file_exists($full_path)) {
                    header('Content-Type: application/octet-stream');
                    header('Content-Disposition: attachment; filename="' . basename($full_path) . '"');
                    header('Content-Length: ' . filesize($full_path));
                    readfile($full_path);
                    exit;
                }
            } elseif(false === boolval($params['data']['save_bulk'])) {
                // Single file redirect for view
                $file_url = esc_url(home_url("/{$xml_path}"));
                wp_redirect($file_url);
                exit;
            } else {
                // Return local file string
                return file_get_contents(ABSPATH . $xml_path);
            }
        }
    } elseif ('pdf' === $return && (file_exists(ABSPATH . $pdf_invoice_file) || file_exists(ABSPATH . $pdf_credit_note_file))) {
        if ('shop_order_refund' === $type) {
            $pdf_path = $pdf_credit_note_file;
        } else {
            $pdf_path = $pdf_invoice_file;
        }
        if ($pdf_path) {
            $file_url = esc_url(home_url("/{$pdf_path}"));
            wp_redirect($file_url);
            exit;
        }
    }

    // Creating directories if they do not exist
    if (! file_exists($xml_dir)) {
        wp_mkdir_p($xml_dir);
    }
    if (! file_exists($pdf_dir)) {
        wp_mkdir_p($pdf_dir);
    }

    /**
     * Filter args before api request
     */
    $args = apply_filters('wc_el_inv-args_filter_before_api_request', $args);

    // Initialize retry data
    $maxAttempts = 3;
    $attempt     = 0;
    $delay       = 1;

    // Initialize response data
    $result   = null;
    $response = null;
    $code     = 0;
    $body     = null;

    // Request args
    $args = wp_parse_args($args, array(
        'headers'     => array('Content-Type' => 'application/json; charset=UTF-8'),
        'timeout'     => 6,
        'redirection' => 5,
        'sslverify'   => true,
        'compress'    => true,
        'cookies'     => array(),
    ));

    while ($attempt < $maxAttempts) {
        $response = wp_remote_request($url, $args);

        if (! is_wp_error($response)) {
            $code = (int)wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            if ($code === 404 || ($code >= 200 && $code < 300)) {
                break;
            }
        }

        $attempt++;
        sleep($delay);
        $delay += 1;
    }

    // API Error
    if (is_wp_error($response) || ($code < 200 || $code >= 300)) {
        if (json_decode($body) === null && json_last_error() !== JSON_ERROR_NONE) {
            $body = json_encode([
                'error' => is_wp_error($response) ? $response->get_error_message() : esc_html__('POP Api error',
                    WC_EL_INV_TEXTDOMAIN),
            ]);
        }

        error_log("POP Api error: " . $body);
        // Unauthorized error
        // @see allowedUserAction "pop-cloud-api" or WP_Error from api
        // POP api error
        $subject = esc_html__('POP Api error', WC_EL_INV_TEXTDOMAIN);
        sendEmailToAdminForError($subject, $body . "\n\n");

        @header('Content-Type: application/json; charset=' . get_option('blog_charset'));
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        echo $body;
        die();
    }

    // Render response
    if ($body) {
        // Save xml file
        if (isset($params['data']['save']) && true === $params['data']['save'] && false === $params['data']['save_bulk']) {
            // Set header for open dialog and save xml file.
            @header("Content-Disposition: attachment;filename={$fileName}.xml");
        }
        if ('xml' === $return) {
            @header('Content-Type: text/xml; charset=' . get_option('blog_charset'));
            $result = $body;
        } elseif ('string' === $return) {
            @header('Content-Type: text/plain; charset=' . get_option('blog_charset'));
            $result = $body;
        } elseif ('pdf' === $return) {
            if ('on' !== $params['data']['pdf']['invoice_html']) {
                @header('Content-Type: application/pdf; charset=' . get_option('blog_charset'));
                @header("Content-Disposition: attachment;filename={$fileName}.pdf");
            } else {
                @header('Content-Type: text/html; charset=' . get_option('blog_charset'));
            }
            $result = $body;
        } elseif ('json' === $return) {
            @header('Content-Type: application/json; charset=' . get_option('blog_charset'));
            $result = json_decode($body);
        }

        // Store file
        if (is_subclass_of($order, '\WcElectronInvoice\Providers\Order') ||
            is_subclass_of($order, '\WcElectronInvoice\Providers\OrderRefund')
        ) {
            if ('xml' === $return && false === boolval($params['data']['view'])) {
                if ($result = popSaveFileSafely($body, $fileName . '.xml', $xml_dir)) {
                    // Store file and save pop_credit_note_file_xml or pop_invoice_file_xmlmeta
                    if ('shop_order_refund' === $type) {
                        $order->update_meta('pop_credit_note_file_xml', $xml_file_path);
                    } else {
                        $order->update_meta('pop_invoice_file_xml', $xml_file_path);
                    }
                    $order->save();
                }
            } elseif ('xml' === $return && true === boolval($params['data']['view'])) {
                if ($result = popSaveFileSafely($body, $fileName . '_stylized.xml', $xml_dir)) {
                    // Store file and save pop_credit_note_file_xml or pop_invoice_file_xmlmeta
                    if ('shop_order_refund' === $type) {
                        $order->update_meta('pop_credit_note_file_xml_stylized', $xml_file_path);
                    } else {
                        $order->update_meta('pop_invoice_file_xml_stylized', $xml_file_path);
                    }
                    $order->save();
                }
            } elseif ('pdf' === $return && 'on' !== $params['data']['pdf']['invoice_html']) {
                if ($result = popSaveFileSafely($body, $fileName . '.pdf', $pdf_dir)) {
                    // Store file and save pop_credit_note_file_pdf or pop_invoice_file_pdf meta
                    if ('shop_order_refund' === $type) {
                        $order->update_meta('pop_credit_note_file_pdf', $pdf_file_path);
                    } else {
                        $order->update_meta('pop_invoice_file_pdf', $pdf_file_path);
                    }
                    $order->save();
                }
            }
        }
    }

    return $result;
}

/**
 * sendEmailToAdminForError
 *
 * @param $emailBody
 *
 * @return void
 */
function sendEmailToAdminForError($subject, $emailBody)
{
    $adminEmail = get_bloginfo('admin_email');
    if (function_exists('wp_mail')) {
        $headers   = array('Content-Type: text/html; charset=UTF-8');
        $emailBody = nl2br($emailBody);
        wp_mail($adminEmail, $subject, $emailBody, $headers);
    }
}

/**
 * popSaveFileSafely
 *
 * @param $content
 * @param $filename
 * @param $target_dir
 *
 * @return bool
 */
function popSaveFileSafely($content, $filename, $target_dir)
{
    remove_all_filters('wp_delete_file');
    remove_all_filters('wp_delete_file_resized');

    // Disabilita la cancellazione automatica dei file temporanei
    add_filter('wp_delete_file', '__return_false');

    // Assicurati che la cartella di destinazione esista e sia scrivibile
    if (! file_exists($target_dir)) {
        wp_mkdir_p($target_dir); // Crea la cartella se non esiste
    }

    if (! is_writable($target_dir)) {
        chmod($target_dir, 0755); // Assicurati che la cartella sia scrivibile
    }

    // Scriviamo direttamente il contenuto nel file nella cartella di destinazione
    $final_path = trailingslashit($target_dir) . $filename;

    // Scrivi il contenuto nel file finale
    if ($put = file_put_contents($final_path, $content)) {
        error_log('file put ' . $put);

        return $content;
    } else {
        error_log("Error saving file.");

        return false;
    }
}

