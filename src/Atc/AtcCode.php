<?php

/**
 * Shape checks for ATC codes and parsing of OpenEMR code fields.
 *
 * A medication may carry a 5th level code (chemical substance, 7 characters,
 * R03AC02) or a 4th level code (5 characters, A07CA). The 4th level is needed
 * because some groups have no substance codes: oral rehydration salts are
 * A07CA, and the guide example A07CA00 does not exist in the ATC index
 * (checked at https://atcddd.fhi.no/atc_ddd_index/?code=A07CA00 on 2026-12-08).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc;

final class AtcCode
{
    /** code_types.ct_key added by schema.sql. */
    public const CODE_TYPE_KEY = 'ATC';

    /** Letter, 2 digits, 2 letters, then optionally 2 digits (WHO ATC structure, levels 4 and 5). */
    public const PATTERN = '/^[A-Z][0-9]{2}[A-Z]{2}(?:[0-9]{2})?$/';

    /** OpenEMR separates several codes in lists.diagnosis with ";". */
    private const LIST_SEPARATOR = ';';

    /** Bound on parsed entries so a damaged field cannot cost unbounded work. */
    private const MAX_ENTRIES = 50;

    /**
     * @param string $code Candidate code, any case, may have spaces around it.
     * @return string|null Upper case code when it has a level 4 or 5 shape, else null.
     */
    public static function normalize(string $code): ?string
    {
        $upper = strtoupper(trim($code));
        return preg_match(self::PATTERN, $upper) === 1 ? $upper : null;
    }

    /**
     * Find the first ATC code in an OpenEMR code field such as
     * "RXCUI:1049630;ATC:R03AC02".
     *
     * @param string|null $codes   Value of lists.diagnosis or a similar "TYPE:code;TYPE:code" field.
     * @param string      $typeKey Code type key to look for (case-insensitive).
     * @return string|null The code, upper case, or null when none is present or valid.
     */
    public static function firstFromCodeField(?string $codes, string $typeKey = self::CODE_TYPE_KEY): ?string
    {
        if ($codes === null || trim($codes) === '' || $typeKey === '') {
            return null;
        }
        $entries = array_slice(explode(self::LIST_SEPARATOR, $codes), 0, self::MAX_ENTRIES);
        foreach ($entries as $entry) {
            $parts = explode(':', trim($entry), 2);
            if (count($parts) !== 2 || strcasecmp(trim($parts[0]), $typeKey) !== 0) {
                continue;
            }
            $code = self::normalize($parts[1]);
            if ($code !== null) {
                return $code;
            }
        }
        return null;
    }
}
