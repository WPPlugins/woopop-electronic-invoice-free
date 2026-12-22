<?php
/**
 * tu-iva-references.php
 *
 * Normative references POP writes itself (menus of the nature, San Marino, default of N5) and the text that replaces
 * each of them in a document dated from 1 January 2027: from that date the D.Lgs. 19 January 2026 n. 10 (Testo unico
 * IVA, GU n. 24 of 30/01/2026, S.O. n. 4/L) applies (art. 171) and repeals the articles of the DPR 633/72 and of the
 * DL 331/93 cited here (art. 170). Only the references whose article of the Testo unico is certain are listed, with
 * the article only (N3.5 also carries the letter d) of art. 45, comma 1, checked on the GU, decision of the owner):
 * the heading of each article of the Testo unico names its source article (GU) and the concordance
 * TrovaTU of the MEF confirms it (getpopapi/pop-cloud-api#200, getpopapi/pop-wordpress#458). A text that is not
 * listed is never changed, a saved value is never rewritten: the replacement happens when the document is generated.
 *
 * Left out because not certain: the forfettario (L. 190/2014), N3.6 (its text does not cite a real act), the long
 * text of N7. N6.5, N6.6 and N6.8 cite art. 64 like the other N6.x (decision of the owner): art. 64, comma 8, of the
 * Testo unico limits those cases to operations carried out up to 31/12/2026, which is reported and decided apart.
 *
 * @since      7.3.2
 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

return array(
    // Date of the document from which the new text is used (art. 171 D.Lgs. 10/2026).
    'from' => '2027-01-01',
    // Text written by POP => text from the date above.
    'map'  => array(
        'Escl. art. 15 DPR 633/72'                         => 'Escl. art. 29 D.Lgs. 10/2026',
        'Non soggetta art.7 ter DPR 633/72'                => 'Non soggetta art. 17 D.Lgs. 10/2026',
        'Non imp. art.7 ter D.P.R. 633/72'                 => 'Non imp. art. 17 D.Lgs. 10/2026',
        'Non sogg. art. 7-quater D.P.R. 633/72'            => 'Non sogg. art. 18 D.Lgs. 10/2026',
        'Non Imp. Art.74 quotidiani/libri'                 => 'Non imp. art. 139 D.Lgs. 10/2026 quotidiani/libri',
        'Non imp. art.8 DPR 633/72'                        => 'Non imp. art. 45 D.Lgs. 10/2026',
        'Non imp. art. 8, comma 1, lett. a D.P.R. 633/72'  => 'Non imp. art. 45 D.Lgs. 10/2026',
        'Non imp. art. 41 D.L. 331/93'                     => 'Non imp. art. 39 D.Lgs. 10/2026',
        'Non imp. art. 71 D.P.R. 633/72'                   => 'Non imp. art. 50 D.Lgs. 10/2026',
        'Non imp. art.72 DPR 633/72'                       => 'Non imp. art. 52 D.Lgs. 10/2026',
        'Non imp. art.8/c D.P.R. 633/72'                   => 'Non imp. art. 45, comma 1, lett. d) D.Lgs. 10/2026',
        'Esente art. 10 DPR 633/72'                        => 'Esente art. 37 D.Lgs. 10/2026',
        'Escluso Art.74 ter D.P.R. 633/72'                 => 'Escluso art. 141 D.Lgs. 10/2026',
        'Rev. charge art. 74/7-8 DPR 633/72'               => 'Rev. charge art. 139 D.Lgs. 10/2026',
        'Rev. charge art. 17/5 DPR 633/72'                 => 'Rev. charge art. 64 D.Lgs. 10/2026',
        'Rev. charge art. 17/6/a DPR 633/72'               => 'Rev. charge art. 64 D.Lgs. 10/2026',
        'Rev. charge art. 17/6/a-bis DPR 633/72'           => 'Rev. charge art. 64 D.Lgs. 10/2026',
        'Rev. charge art. 17/6/a-ter DPR 633/72'           => 'Rev. charge art. 64 D.Lgs. 10/2026',
        'Rev. charge art. 17/6/b DPR 633/72'               => 'Rev. charge art. 64 D.Lgs. 10/2026',
        'Rev. charge art. 17/6/c DPR 633/72'               => 'Rev. charge art. 64 D.Lgs. 10/2026',
        'Rev. charge art. 17/6/d-bis,d-ter,d-quater DPR 633/72' => 'Rev. charge art. 64 D.Lgs. 10/2026',
        'Inversione contabile art.7 ter DPR 633/72'        => 'Inversione contabile art. 17 D.Lgs. 10/2026',
        // Options of the exempt (N4) normative reference (settings, Invoice tab), Italian and English texts: the number
        // of art. 10 is dropped, the article of the Testo unico is certain, the letter is not (decision of the owner).
        "Operazione esente IVA ai sensi dell'art.10 del D.P.R. 633/1972"                  => "Operazione esente IVA ai sensi dell'art. 37 del D.Lgs. 10/2026",
        "Operazione esente IVA ai sensi dell'art. 10, comma 1, n. 18 del D.P.R. 633/1972" => "Operazione esente IVA ai sensi dell'art. 37 del D.Lgs. 10/2026",
        "Operazione esente IVA ai sensi dell'art. 10, comma 20 del D.P.R. 633/72"         => "Operazione esente IVA ai sensi dell'art. 37 del D.Lgs. 10/2026",
        "Operazione esente IVA ai sensi dell'art.10 n.27 del D.P.R. 633/1972"             => "Operazione esente IVA ai sensi dell'art. 37 del D.Lgs. 10/2026",
        "Operazione esente IVA ai sensi dell'art. 10, comma 9 del D.P.R. 633/72"          => "Operazione esente IVA ai sensi dell'art. 37 del D.Lgs. 10/2026",
        // Texts of "Italian customers: lines without VAT" (#532): letters of art. 37 read on Normattiva (m mandate
        // and brokerage, v education, dd funeral services).
        "Operazione esente IVA ai sensi dell'art. 10 del D.P.R. 633/1972"                 => "Operazione esente IVA ai sensi dell'art. 37 del D.Lgs. 10/2026",
        "Operazione esente IVA ai sensi dell'art. 10, n. 20 del D.P.R. 633/1972"          => "Operazione esente IVA ai sensi dell'art. 37, lett. v) del D.Lgs. 10/2026",
        "Operazione esente IVA ai sensi dell'art. 10, n. 27 del D.P.R. 633/1972"          => "Operazione esente IVA ai sensi dell'art. 37, lett. dd) del D.Lgs. 10/2026",
        "Operazione esente IVA ai sensi dell'art. 10, n. 9 del D.P.R. 633/1972"           => "Operazione esente IVA ai sensi dell'art. 37, lett. m) del D.Lgs. 10/2026",
        'Exempt VAT pursuant to art.10 of D.P.R 633/1972'                                 => 'Exempt VAT pursuant to art. 37 of D.Lgs. 10/2026',
        'Exempt VAT pursuant to art. 10, paragraph 1, no. 18 of D.P.R. 633/1972'          => 'Exempt VAT pursuant to art. 37 of D.Lgs. 10/2026',
        'Exempt VAT pursuant to art. 10, paragraph 20 of D.P.R. 633/72'                   => 'Exempt VAT pursuant to art. 37 of D.Lgs. 10/2026',
        'Exempt VAT pursuant to art.10 no.27 of D.P.R 633/1972'                           => 'Exempt VAT pursuant to art. 37 of D.Lgs. 10/2026',
        'Exempt VAT pursuant to art. 10, paragraph 9 of D.P.R. 633/72'                    => 'Exempt VAT pursuant to art. 37 of D.Lgs. 10/2026',
    ),
);
