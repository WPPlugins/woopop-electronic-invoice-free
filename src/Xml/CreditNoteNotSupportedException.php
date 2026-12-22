<?php
/**
 * CreditNoteNotSupportedException.php
 *
 * @since      7.3.3
 * @package    WcElectronInvoice\Xml
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 */

namespace WcElectronInvoice\Xml;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The credit note of a refund cannot be built as a valid document (#483), see CreditNoteSupport.
 *
 * Every caller of CreateXml::create() stops the document and tells the user (download, ZIP, send, PDF) or logs it.
 */
class CreditNoteNotSupportedException extends \RuntimeException
{
    /**
     * Error code used in JSON answers.
     */
    const CODE = 'credit_note_without_items';

    /**
     * Translated message for the user.
     *
     * @return string
     */
    public static function userMessage(): string
    {
        return __('The credit note cannot be generated: the refund is not linked to products, shipping or fees. Issue it outside this plugin.',
            WC_EL_INV_TEXTDOMAIN);
    }
}
