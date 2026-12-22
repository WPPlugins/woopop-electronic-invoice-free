<?php
/**
 * DocumentBlockedException.php
 *
 * @since      Unreleased
 * @package    WcElectronInvoice\Xml
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 */

namespace WcElectronInvoice\Xml;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * A document that must not be sent as it would be built. The message is written for the user by whoever throws it and
 * carries the reason code of the JSON answers. getXmlFromOrder() and the document endpoint catch it: nothing is sent.
 */
class DocumentBlockedException extends \RuntimeException
{
    /**
     * @var string
     */
    private $reasonCode;

    /**
     * Message of the last document blocked in this request (the add-ons read it after getXmlFromOrder() returns false).
     *
     * @var string
     */
    private static $lastMessage = '';

    public function __construct(string $message, string $reasonCode)
    {
        parent::__construct($message);
        $this->reasonCode  = $reasonCode;
        self::$lastMessage = $message;
    }

    public function reasonCode(): string
    {
        return $this->reasonCode;
    }

    public static function lastMessage(): string
    {
        return self::$lastMessage;
    }
}
