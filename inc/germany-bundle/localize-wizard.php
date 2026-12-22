<?php
if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Wizard texts of the Germany document corridor (PEPPOL or the ZUGFeRD / Factur-X bundle), for
// inc/localizeScripts.php. 'sidebar_context' and 'channel_labels' are merged into the matching lists of the wizard
// script data, 'wizard' is merged into the data itself; the script copes with a missing key.
return array(
    'sidebar_context' => array(
        'de' => array(
            'title' => __('Configure electronic invoicing for Germany', WC_EL_INV_TEXTDOMAIN),
            'intro' => __('This wizard lets you choose the document corridor that best fits your German invoicing flow directly from your site:', WC_EL_INV_TEXTDOMAIN),
            'steps' => array(
                __('Select Germany as your country of origin.', WC_EL_INV_TEXTDOMAIN),
                __('Choose ZUGFeRD or PEPPOL as your preferred corridor.', WC_EL_INV_TEXTDOMAIN),
                __('If you choose PEPPOL, complete the legal entity details required for activation.', WC_EL_INV_TEXTDOMAIN),
            ),
            'note_label' => __('Note:', WC_EL_INV_TEXTDOMAIN),
            'note' => __('ZUGFeRD does not require PEPPOL legal entity registration in this wizard. PEPPOL activation remains available when needed.', WC_EL_INV_TEXTDOMAIN),
            'disclaimer_label' => __('Disclaimer:', WC_EL_INV_TEXTDOMAIN),
            'disclaimer' => __('We do not provide tax or legal advice; consult your accountant for regulatory questions.', WC_EL_INV_TEXTDOMAIN),
        ),
    ),
    'channel_labels'  => array(
        'de_document_corridor' => __('Document channel', WC_EL_INV_TEXTDOMAIN),
    ),
    'wizard'          => array(
        'de_document_corridor_options' => array(
            'peppol'  => __('PEPPOL', WC_EL_INV_TEXTDOMAIN),
            'zugferd' => __('ZUGFeRD / Factur-X', WC_EL_INV_TEXTDOMAIN),
        ),
    ),
);
