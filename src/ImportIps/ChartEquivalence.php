<?php

/**
 * Decides whether an item of a received IPS already has an equivalent in the
 * chart (spec F3 step 5, D5). The rule is the setting ips_import_match (D14).
 *
 * Codes are compared as "TYPE:CODE" in upper case, the form OpenEMR keeps in
 * lists.diagnosis ("ICD10:A97.9;ATC:R03AC02"). Text is compared after
 * normalisation: lower case, accents removed, punctuation turned into spaces,
 * spaces collapsed, so "Penicilina / Amoxicilina" equals "penicilina amoxicilina".
 *
 * Pure: no database, no OpenEMR call.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

final class ChartEquivalence
{
    /**
     * Same code; same text when the item or the chart row has no code. Default. A chart row
     * without a code is compared by text because list medications are uncoded and get their ATC
     * code only when published (ATC map), so an IPS coming back from the network would otherwise
     * never match them (found in the issue 17 end to end run).
     */
    public const RULE_CODE_THEN_TEXT = 'code_then_text';
    /** Same code, or same text, whichever matches. */
    public const RULE_CODE_OR_TEXT = 'code_or_text';
    /** Same code only; an item without a code is never marked. */
    public const RULE_CODE_ONLY = 'code_only';

    public const RULES = [self::RULE_CODE_THEN_TEXT, self::RULE_CODE_OR_TEXT, self::RULE_CODE_ONLY];

    /** Accented letters of Spanish and Portuguese text => plain letter. */
    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c',
    ];

    private string $rule;

    /**
     * @param string $rule One of RULES.
     * @throws \InvalidArgumentException For an unknown rule.
     */
    public function __construct(string $rule)
    {
        if (!in_array($rule, self::RULES, true)) {
            throw new \InvalidArgumentException('Unknown equivalence rule');
        }
        $this->rule = $rule;
    }

    /**
     * @param array{list_type: string, code_value: string, title: string} $item From IpsItemExtractor.
     * @param list<array{type: string, title: string, diagnosis: string}> $chartRows lists rows of the chart.
     * @return int|null lists.id of the first equivalent row, null when none.
     */
    public function findEquivalent(array $item, array $chartRows): ?int
    {
        $code = strtoupper(trim((string)($item['code_value'] ?? '')));
        $text = self::normaliseText((string)($item['title'] ?? ''));
        foreach ($chartRows as $row) {
            if (($row['type'] ?? '') !== ($item['list_type'] ?? '')) {
                continue;
            }
            $rowCodes = self::codes((string)($row['diagnosis'] ?? ''));
            if ($code !== '' && in_array($code, $rowCodes, true)) {
                return (int)($row['id'] ?? 0);
            }
            $useText = $this->rule === self::RULE_CODE_OR_TEXT
                || ($this->rule === self::RULE_CODE_THEN_TEXT && ($code === '' || $rowCodes === []));
            if ($useText && $text !== '' && self::normaliseText((string)($row['title'] ?? '')) === $text) {
                return (int)($row['id'] ?? 0);
            }
        }
        return null;
    }

    /**
     * @param string $diagnosis lists.diagnosis, for example "ICD10:A97.9;ATC:R03AC02".
     * @return list<string> Upper case "TYPE:CODE" values.
     */
    public static function codes(string $diagnosis): array
    {
        $codes = [];
        foreach (explode(';', $diagnosis) as $part) {
            $part = strtoupper(trim($part));
            if ($part !== '' && str_contains($part, ':')) {
                $codes[] = $part;
            }
        }
        return $codes;
    }

    /**
     * @param string $text Any title.
     * @return string Lower case, no accents, letters and digits separated by single spaces.
     */
    public static function normaliseText(string $text): string
    {
        $text = strtr(mb_strtolower(trim($text), 'UTF-8'), self::ACCENTS);
        $text = (string)preg_replace('/[^a-z0-9]+/u', ' ', $text);
        return trim($text);
    }
}
