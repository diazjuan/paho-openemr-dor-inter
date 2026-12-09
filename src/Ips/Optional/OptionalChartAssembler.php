<?php

/**
 * Turns raw OpenEMR rows (immunizations, procedure results, form_vitals) into
 * the plain item arrays of the optional IPS sections. No database access.
 *
 * Immunization item: id, cvx (code or ""), vaccine (text), date (FHIR dateTime), lot, note.
 * Result item: id, loinc (code or ""), name, value (float|string), unit, ucum (bool),
 * interpretation (v3 code or null), range, status (FHIR), date, note.
 * Vitals item: id, date, measures (list of {key, value}; bp value is [systolic, diastolic]).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional;

final class OptionalChartAssembler
{
    /** form_vitals stores imperial units whatever the display setting (OpenEMR vitals form converts on save). */
    private const KG_PER_LB = 0.45359237;
    private const CM_PER_IN = 2.54;

    /** LOINC code shape: up to 7 digits, a dash and a check digit. */
    private const LOINC_PATTERN = '/^\d{1,7}-\d$/';

    /** Unit text accepted as a UCUM code; anything else is sent as unit text only. */
    private const UCUM_PATTERN = '#^[A-Za-z0-9%/.*\[\]{}^\-]{1,30}$#';

    /**
     * @param list<array>   $rows immunizations rows with cvx_short, cvx_text and legacy_title (OptionalChartReader).
     * @param \DateTimeZone $tz   Time zone of the stored datetimes.
     * @return list<array> Administered immunizations with a vaccine name and a date; others are dropped.
     */
    public static function immunizations(array $rows, \DateTimeZone $tz): array
    {
        $items = [];
        foreach ($rows as $row) {
            $status = strtolower(self::str($row['completion_status'] ?? ''));
            $cvx = self::str($row['cvx_code'] ?? '');
            $vaccine = self::firstText([$row['cvx_short'] ?? '', $row['cvx_text'] ?? '', $row['legacy_title'] ?? '']);
            $date = self::dateTime($row['administered_date'] ?? '', $tz);
            if (!in_array($status, OptionalCodes::IMMUNIZATION_DONE, true) || $date === '' || ($vaccine === '' && $cvx === '')) {
                continue;
            }
            $items[] = [
                'id' => (int)($row['id'] ?? 0), 'cvx' => $cvx, 'vaccine' => $vaccine !== '' ? $vaccine : 'CVX ' . $cvx,
                'date' => $date, 'lot' => self::str($row['lot_number'] ?? ''), 'note' => self::str($row['note'] ?? ''),
            ];
        }
        return $items;
    }

    /**
     * @param list<array>   $rows procedure_result rows joined with their report (OptionalChartReader).
     * @param \DateTimeZone $tz   Time zone of the stored datetimes.
     * @return list<array> Results with a name, a value, a date and a status that may be sent.
     */
    public static function results(array $rows, \DateTimeZone $tz): array
    {
        $items = [];
        foreach ($rows as $row) {
            $status = OptionalCodes::RESULT_STATUS[strtolower(self::str($row['result_status'] ?? ''))] ?? null;
            $code = self::str($row['result_code'] ?? '');
            $loinc = preg_match(self::LOINC_PATTERN, $code) === 1 ? $code : '';
            $name = self::firstText([$row['result_text'] ?? '', $code]);
            $raw = self::str($row['result'] ?? '');
            $date = self::firstText(array_map(
                static fn(mixed $d): string => self::dateTime($d, $tz),
                [$row['date'] ?? '', $row['date_collected'] ?? '', $row['date_report'] ?? '']
            ));
            if ($status === null || $name === '' || $raw === '' || $date === '') {
                continue;
            }
            $unit = self::str($row['units'] ?? '');
            $items[] = [
                'id' => (int)($row['procedure_result_id'] ?? 0), 'loinc' => $loinc, 'name' => $name,
                'value' => is_numeric($raw) ? (float)$raw : $raw, 'unit' => $unit,
                'ucum' => $unit !== '' && preg_match(self::UCUM_PATTERN, $unit) === 1,
                'interpretation' => OptionalCodes::INTERPRETATION_CODES[strtolower(self::str($row['abnormal'] ?? ''))] ?? null,
                'range' => self::str($row['range'] ?? ''), 'status' => $status, 'date' => $date,
                'note' => self::str($row['comments'] ?? ''),
            ];
        }
        return $items;
    }

    /**
     * @param list<array>   $rows form_vitals rows (OptionalChartReader).
     * @param \DateTimeZone $tz   Time zone of the stored datetimes.
     * @return list<array> Vitals entries with at least one recorded value, values in UCUM units.
     */
    public static function vitals(array $rows, \DateTimeZone $tz): array
    {
        $items = [];
        foreach ($rows as $row) {
            $date = self::dateTime($row['date'] ?? '', $tz);
            $measures = self::measures($row);
            if ($date !== '' && $measures !== []) {
                $items[] = ['id' => (int)($row['id'] ?? 0), 'date' => $date, 'measures' => $measures];
            }
        }
        return $items;
    }

    /**
     * @param mixed         $value Stored date or datetime.
     * @param \DateTimeZone $tz    Time zone of the stored value.
     * @return string Y-m-d when there is no time, Y-m-d\TH:i:sP otherwise, "" when empty or invalid.
     */
    public static function dateTime(mixed $value, \DateTimeZone $tz): string
    {
        $text = self::str($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) === 1) {
            return $text === '0000-00-00' ? '' : $text;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $text) !== 1 || str_starts_with($text, '0000-00-00')) {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i' . (strlen($text) > 16 ? ':s' : ''), str_replace('T', ' ', $text), $tz);
        return $date === false ? '' : $date->format('Y-m-d\TH:i:sP');
    }

    /**
     * @return list<array{key: string, value: float|array}> Recorded values; zero or empty means not recorded.
     */
    private static function measures(array $row): array
    {
        $measures = [];
        $sys = self::positive($row['bps'] ?? null);
        $dia = self::positive($row['bpd'] ?? null);
        if ($sys !== null && $dia !== null) {
            $measures[] = ['key' => 'bp', 'value' => [round($sys), round($dia)]];
        }
        $converted = [
            'pulse' => self::scaled($row['pulse'] ?? null, 1.0, 0),
            'respiration' => self::scaled($row['respiration'] ?? null, 1.0, 0),
            'temperature' => self::celsius($row['temperature'] ?? null),
            'oxygen_saturation' => self::scaled($row['oxygen_saturation'] ?? null, 1.0, 0),
            'weight' => self::scaled($row['weight'] ?? null, self::KG_PER_LB, 1),
            'height' => self::scaled($row['height'] ?? null, self::CM_PER_IN, 1),
            'bmi' => self::scaled($row['BMI'] ?? null, 1.0, 1),
            'head_circ' => self::scaled($row['head_circ'] ?? null, self::CM_PER_IN, 1),
        ];
        foreach ($converted as $key => $value) {
            if ($value !== null) {
                $measures[] = ['key' => $key, 'value' => $value];
            }
        }
        return $measures;
    }

    private static function scaled(mixed $value, float $factor, int $decimals): ?float
    {
        $number = self::positive($value);
        return $number === null ? null : round($number * $factor, $decimals);
    }

    private static function celsius(mixed $value): ?float
    {
        $fahrenheit = self::positive($value);
        return $fahrenheit === null ? null : round(($fahrenheit - 32) * 5 / 9, 1);
    }

    private static function positive(mixed $value): ?float
    {
        $text = self::str($value);
        return is_numeric($text) && (float)$text > 0 ? (float)$text : null;
    }

    private static function firstText(array $values): string
    {
        foreach ($values as $value) {
            $text = self::str($value);
            if ($text !== '') {
                return $text;
            }
        }
        return '';
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
