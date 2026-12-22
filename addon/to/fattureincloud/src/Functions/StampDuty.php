<?php
/**
 * StampDuty.php
 *
 * Virtual stamp duty of a Fatture in Cloud document, read from the POP XML of the same order (#465).
 *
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

namespace WooPoPToFattureInCloud\Functions;

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

/**
 * Stamp duty of the document, as decided by the POP XML of the order (#465).
 *
 * The rule (which documents carry the virtual stamp duty) is decided once, by the POP API, and written in
 * `DatiGeneraliDocumento/DatiBollo` of the XML: the same XML sent to SdI via POP, Aruba and SdI-PEC. Fatture in
 * Cloud gets the same decision: `ImportoBollo` when `BolloVirtuale` is "SI", otherwise 0. No rule is computed here.
 *
 * @param \SimpleXMLElement|null $xml The parsed POP XML (FatturaElettronica).
 *
 * @return float
 */
function stampDutyFromPopXml($xml)
{
    if (! $xml instanceof \SimpleXMLElement || ! isset($xml->FatturaElettronicaBody)) {
        return 0.0;
    }

    $general = $xml->FatturaElettronicaBody[0]->DatiGenerali->DatiGeneraliDocumento;
    if (! isset($general->DatiBollo)) {
        return 0.0;
    }

    $stamp = $general->DatiBollo;
    if ('SI' !== strtoupper(trim((string)$stamp->BolloVirtuale))) {
        return 0.0;
    }

    $amount = (float)str_replace(',', '.', trim((string)$stamp->ImportoBollo));

    return $amount > 0 ? round($amount, 2) : 0.0;
}
