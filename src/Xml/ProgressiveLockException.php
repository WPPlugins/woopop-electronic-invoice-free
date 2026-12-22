<?php
/**
 * ProgressiveLockException.php
 *
 * @since      7.3.2
 * @package    WcElectronInvoice\Xml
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
 */

namespace WcElectronInvoice\Xml;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The 5-char progressive of a document file name could not be reserved because a lock was not obtained (#454).
 *
 * The document is never built without its code: every caller of CreateXml::create() stops the document and tells
 * the user (download, ZIP, send) or logs it (cron, order completion).
 */
class ProgressiveLockException extends \RuntimeException
{
    /**
     * Error code used in JSON answers.
     */
    const CODE = 'file_progressive_locked';

    /**
     * Translated message for the user.
     *
     * @return string
     */
    public static function userMessage(): string
    {
        return __('The document was not created: another request is creating a document at the same time and its file name could not be reserved. Try again in a moment.',
            WC_EL_INV_TEXTDOMAIN);
    }
}
