<?php
/**
 * Language.php
 *
 * @since      1.0.0
 * @author     alfiopiccione <alfio.piccione@gmail.com>

 * @license    http://opensource.org/licenses/gpl-2.0.php GPL v2
 *
 * Copyright (C) 2025 alfiopiccione <alfio.piccione@gmail.com>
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

namespace WooPoPToFattureInCloud\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Resolve the FIC issued-document PDF language from the order's billing
 * country. FIC validates data.language.code strictly, and only accepts a
 * small fixed set of languages — confirmed by reading FIC's own document
 * "Lingua" dropdown: Italiano, Inglese, Tedesco, Francese, Spagnolo,
 * Portoghese, Greco, Polacco, Sloveno (9 total). A country code (e.g. 'US',
 * 'BE') or an unsupported ISO 639-1 code (e.g. 'nl', tried for Belgium) is
 * rejected with "data.language.code field is not valid" — confirmed live.
 * Only 'en' has been individually re-verified end to end against FIC; the
 * other 8 codes are the standard ISO 639-1 codes for the language names in
 * FIC's own dropdown, not yet each re-tested with a real invoice.
 *
 * This is independent from the FatturaPA XML sent to SDI, which stays in
 * Italian regardless (schema tag names are fixed; this only changes how
 * FIC renders the customer-facing PDF).
 *
 * For multi-language countries the majority/most common business language
 * is used when it happens to be one of the 9 supported (e.g. Switzerland ->
 * German). When the majority language isn't supported but another official
 * language of that country is, the supported one is used instead (e.g.
 * Belgium -> French, since Dutch isn't in FIC's list). Any country with no
 * official language in FIC's list (all Nordic/Slavic-non-Polish/Baltic
 * languages, Arabic, Chinese, Japanese, Korean, Turkish, Russian, Romanian)
 * falls back to Italian rather than guessing another unsupported code.
 *
 * @param string|null $countryCode ISO 3166-1 alpha-2 billing country code.
 *
 * @return string ISO 639-1 language code, 'it' when the country is unknown
 *                 or its primary language isn't one of FIC's 9 supported.
 */
function resolveFicDocumentLanguage(?string $countryCode): string
{
    $countryCode = strtoupper(trim((string)$countryCode));

    $map = array(
        // Italian
        'IT' => 'it',
        'SM' => 'it',
        'VA' => 'it',
        // English
        'GB' => 'en',
        'US' => 'en',
        'IE' => 'en',
        'AU' => 'en',
        'NZ' => 'en',
        'CA' => 'en',
        'ZA' => 'en',
        'SG' => 'en',
        'MT' => 'en',
        'IN' => 'en',
        'PH' => 'en',
        'NG' => 'en',
        'KE' => 'en',
        'HK' => 'en',
        // German
        'DE' => 'de',
        'AT' => 'de',
        'CH' => 'de',
        'LI' => 'de',
        // French
        'FR' => 'fr',
        'MC' => 'fr',
        'LU' => 'fr',
        'SN' => 'fr',
        'CI' => 'fr',
        'BE' => 'fr', // Dutch (majority) unsupported by FIC; French is Belgium's other official language
        // Spanish
        'ES' => 'es',
        'MX' => 'es',
        'AR' => 'es',
        'CL' => 'es',
        'CO' => 'es',
        'PE' => 'es',
        'VE' => 'es',
        'UY' => 'es',
        'EC' => 'es',
        'GT' => 'es',
        'CR' => 'es',
        'PA' => 'es',
        'DO' => 'es',
        'BO' => 'es',
        'PY' => 'es',
        'CU' => 'es',
        // Portuguese
        'PT' => 'pt',
        'BR' => 'pt',
        'AO' => 'pt',
        'MZ' => 'pt',
        // Greek
        'GR' => 'el',
        'CY' => 'el',
        // Polish
        'PL' => 'pl',
        // Slovenian
        'SI' => 'sl',
    );

    return $map[$countryCode] ?? 'it';
}
