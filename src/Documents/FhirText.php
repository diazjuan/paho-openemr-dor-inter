<?php

/**
 * Plain text from FHIR datatypes of a received document. Every value returned
 * is text for the |text filter; narrative XHTML is reduced to text so no
 * markup from a document reaches a page (spec "Security").
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

final class FhirText
{
    /** Longest text kept from one value, in characters. */
    public const MAX_TEXT = 4000;

    /** Codes of the FHIR value sets shown in summaries => English source. Unknown codes are shown as sent. */
    private const CODE_LABELS = [
        'active' => 'Active', 'inactive' => 'Inactive', 'resolved' => 'Resolved', 'recurrence' => 'Recurrence',
        'relapse' => 'Relapse', 'remission' => 'Remission', 'confirmed' => 'Confirmed', 'provisional' => 'Provisional',
        'unconfirmed' => 'Unconfirmed', 'refuted' => 'Refuted', 'differential' => 'Differential',
        'entered-in-error' => 'Entered in error', 'final' => 'Final', 'preliminary' => 'Preliminary',
        'amended' => 'Amended', 'corrected' => 'Corrected', 'registered' => 'Registered', 'completed' => 'Completed',
        'stopped' => 'Stopped', 'intended' => 'Intended', 'not-taken' => 'Not taken', 'on-hold' => 'On hold',
        'high' => 'High', 'low' => 'Low', 'unable-to-assess' => 'Unable to assess', 'allergy' => 'Allergy',
        'intolerance' => 'Intolerance', 'food' => 'Food', 'medication' => 'Medication', 'environment' => 'Environment',
        'biologic' => 'Biologic', 'mild' => 'Mild', 'moderate' => 'Moderate', 'severe' => 'Severe',
        'female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'unknown' => 'Unknown',
    ];

    /** Elements whose content is code, not text; removed with their content. */
    private const CODE_ELEMENTS = '#<\s*(script|style)\b[^>]*>.*?<\s*/\s*\1\s*>#is';

    /** Block elements turned into line breaks before tags are removed. */
    private const BLOCK_TAGS = '#<\s*(br|/p|/div|/li|/tr|/h[1-6]|/table)\b[^>]*>#i';

    /**
     * @param mixed $value Any JSON value.
     * @return string Trimmed scalar text, '' for arrays, objects and null.
     */
    public static function str(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        return is_scalar($value) ? mb_substr(trim((string)$value), 0, self::MAX_TEXT) : '';
    }

    /**
     * @param mixed $concept CodeableConcept.
     * @return string text, else "display [code]" of the first coding with a display, else the first code.
     */
    public static function concept(mixed $concept): string
    {
        if (!is_array($concept)) {
            return '';
        }
        $text = self::str($concept['text'] ?? '');
        if ($text !== '') {
            return $text;
        }
        $codings = array_values(array_filter((array)($concept['coding'] ?? []), 'is_array'));
        foreach ($codings as $coding) {
            $display = self::str($coding['display'] ?? '');
            if ($display !== '') {
                $code = self::str($coding['code'] ?? '');
                return $code === '' ? $display : $display . ' [' . $code . ']';
            }
        }
        return isset($codings[0]) ? self::codeLabel(self::str($codings[0]['code'] ?? '')) : '';
    }

    /**
     * @param string $code Code of a FHIR value set, for example "active".
     * @return string Translated label, or the code itself when unknown.
     */
    public static function codeLabel(string $code): string
    {
        return isset(self::CODE_LABELS[$code]) ? xl(self::CODE_LABELS[$code]) : $code;
    }

    /**
     * @param mixed $narrative Narrative datatype ({status, div}).
     * @return string The text of the XHTML, tags removed, entities decoded, blank lines collapsed.
     */
    public static function narrative(mixed $narrative): string
    {
        $div = is_array($narrative) && is_string($narrative['div'] ?? null) ? $narrative['div'] : '';
        if ($div === '') {
            return '';
        }
        $text = preg_replace(self::CODE_ELEMENTS, '', $div) ?? '';
        $text = preg_replace(self::BLOCK_TAGS, "\n", $text) ?? '';
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $lines = array_filter(array_map(static fn(string $l): string => trim(preg_replace('/\s+/u', ' ', $l) ?? ''), explode("\n", $text)));
        return mb_substr(implode("\n", $lines), 0, self::MAX_TEXT);
    }

    /**
     * @param mixed $name HumanName list.
     * @return string "Given Family Second" of the first name; second surname from any extension valueString.
     */
    public static function humanName(mixed $name): string
    {
        $first = is_array($name) ? ($name[0] ?? null) : null;
        if (!is_array($first)) {
            return '';
        }
        $text = self::str($first['text'] ?? '');
        if ($text !== '') {
            return $text;
        }
        $parts = array_map([self::class, 'str'], (array)($first['given'] ?? []));
        $parts[] = self::str($first['family'] ?? '');
        foreach ((array)($first['extension'] ?? []) as $extension) {
            $parts[] = is_array($extension) ? self::str($extension['valueString'] ?? '') : '';
        }
        return implode(' ', array_filter($parts, static fn(string $p): bool => $p !== ''));
    }

    /**
     * @param mixed $identifiers Identifier list.
     * @return list<string> "TYPE value (system)" per identifier.
     */
    public static function identifiers(mixed $identifiers): array
    {
        $out = [];
        foreach (array_slice((array)$identifiers, 0, 10) as $identifier) {
            if (!is_array($identifier)) {
                continue;
            }
            $type = self::str($identifier['type']['coding'][0]['code'] ?? '');
            $value = self::str($identifier['value'] ?? '');
            $system = self::str($identifier['system'] ?? '');
            $out[] = trim(($type !== '' ? $type . ' ' : '') . $value . ($system !== '' ? ' (' . $system . ')' : ''));
        }
        return $out;
    }

    /**
     * @param array  $resource Resource.
     * @param string $prefix   Choice element name, for example "onset" or "effective".
     * @return string Value of {prefix}DateTime, {prefix}String or {prefix}Period.start.
     */
    public static function choiceDate(array $resource, string $prefix): string
    {
        foreach (['DateTime', 'Date', 'String', 'Instant'] as $suffix) {
            $value = self::str($resource[$prefix . $suffix] ?? '');
            if ($value !== '') {
                return $value;
            }
        }
        return self::str($resource[$prefix . 'Period']['start'] ?? '');
    }

    /**
     * @param array $holder Element that carries value[x] (Observation or component).
     * @return string Quantity "13.6 g/dL", string, concept, boolean or integer value.
     */
    public static function value(array $holder): string
    {
        if (is_array($holder['valueQuantity'] ?? null)) {
            $q = $holder['valueQuantity'];
            return trim(self::str($q['comparator'] ?? '') . self::str($q['value'] ?? '') . ' ' . self::str($q['unit'] ?? ($q['code'] ?? '')));
        }
        if (isset($holder['valueCodeableConcept'])) {
            return self::concept($holder['valueCodeableConcept']);
        }
        foreach (['valueString', 'valueInteger', 'valueBoolean', 'valueDateTime'] as $key) {
            if (array_key_exists($key, $holder)) {
                return self::str($holder[$key]);
            }
        }
        return '';
    }

    /**
     * @param mixed $notes Annotation list.
     * @return string Note texts joined with " / ".
     */
    public static function notes(mixed $notes): string
    {
        $texts = [];
        foreach (array_slice((array)$notes, 0, 20) as $note) {
            $texts[] = is_array($note) ? self::str($note['text'] ?? '') : '';
        }
        return implode(' / ', array_filter($texts, static fn(string $t): bool => $t !== ''));
    }
}
