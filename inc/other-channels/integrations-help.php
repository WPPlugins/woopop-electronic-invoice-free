<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Help Center links of the invoice channels this package does not target, for inc/integrations.php:
// [ key => [ path inside the documentation, label ] ], grouped by the link they follow in the list.
return [
    'after_pmpro'   => [
        'sdi' => ['guides/integrations/sdi-via-pop/', _x('SdI via POP', 'help_link', WC_EL_INV_TEXTDOMAIN)],
    ],
    'after_webhook' => [
        'fic'         => ['guides/integrations/fatture-in-cloud-connect/', _x('Fatture in Cloud Add-on', 'help_link', WC_EL_INV_TEXTDOMAIN)],
        'fic-receipt' => ['guides/integrations/fatture-in-cloud-corrispettivi/', _x('Fatture in Cloud Fees Add-on', 'help_link', WC_EL_INV_TEXTDOMAIN)],
        'fic-stock'   => ['guides/integrations/fatture-in-cloud-warehouse-sync/', _x('Fatture in Cloud Warehouse Stock Add-on', 'help_link', WC_EL_INV_TEXTDOMAIN)],
        'sdi-pec'     => ['guides/integrations/sdi-via-pec/', _x('SdI via PEC Add-on', 'help_link', WC_EL_INV_TEXTDOMAIN)],
        'aruba'       => ['guides/integrations/aruba-connect/', _x('Aruba Add-on', 'help_link', WC_EL_INV_TEXTDOMAIN)],
    ],
];
