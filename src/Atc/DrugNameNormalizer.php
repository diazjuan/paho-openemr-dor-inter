<?php

/**
 * Turns a drug name into the key used by paio_dor_atc_map.name_key, so
 * "Losartán", " LOSARTAN " and "losartan" find the same row (issue 07).
 *
 * Rules: Unicode NFC, lower case, accents removed, every run of white space
 * becomes one space, ends trimmed. Punctuation and doses are kept, because
 * "Metformina 850 mg" and "Metformina" may need different rows.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc;

final class DrugNameNormalizer
{
    /** Column size of paio_dor_atc_map.name_key. */
    public const MAX_LENGTH = 191;

    /** Used when ext-intl is missing; covers Spanish, Portuguese and French letters. */
    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
    ];

    /**
     * @param string $name Drug name as typed or as stored in lists.title / prescriptions.drug.
     * @return string Normalized key; "" when the name holds only white space.
     * @throws \InvalidArgumentException When the name is not valid UTF-8 or the key exceeds MAX_LENGTH.
     */
    public static function normalize(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) {
            throw new \InvalidArgumentException('The drug name is not valid text.');
        }
        $text = mb_strtolower($name, 'UTF-8');
        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($text, \Normalizer::FORM_D);
            if ($decomposed === false) {
                throw new \InvalidArgumentException('The drug name is not valid text.');
            }
            $text = (string)preg_replace('/\p{Mn}+/u', '', $decomposed);
        } else {
            $text = strtr($text, self::ACCENTS);
        }
        $key = trim((string)preg_replace('/\s+/u', ' ', $text));
        if (mb_strlen($key, 'UTF-8') > self::MAX_LENGTH) {
            throw new \InvalidArgumentException('Enter the drug name (up to 191 characters).');
        }
        return $key;
    }
}
