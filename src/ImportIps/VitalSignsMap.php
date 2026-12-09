<?php

/**
 * Received vital sign Observation => OpenEMR form_vitals column and value
 * (issue 23). Pure, no database.
 *
 * Codes are the FHIR R4 vital-signs profile codes the guide's
 * sectionVitalSigns uses (CompositionDONPS 0.2.2), plus SpO2 by pulse
 * oximetry (59408-5). Values are converted to the units form_vitals stores
 * (lb, in, degF), the same units OpenEMR keeps whatever the display setting.
 * A code or unit not listed here is reported as a problem, never guessed.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\FhirText as T;

final class VitalSignsMap
{
    /** Item list_type and paio_dor_import_item.list_type of a vital sign; list_id then holds form_vitals.id. */
    public const LIST_TYPE = 'vitals';

    public const LOINC = 'http://loinc.org';
    public const SECTION_CODE = '8716-3';
    public const PANEL_BP = '85354-9';

    /** LOINC code => form_vitals column. */
    public const CODES = [
        '8480-6' => 'bps', '8462-4' => 'bpd', '8867-4' => 'pulse', '9279-1' => 'respiration',
        '8310-5' => 'temperature', '2708-6' => 'oxygen_saturation', '59408-5' => 'oxygen_saturation',
        '29463-7' => 'weight', '8302-2' => 'height', '39156-5' => 'BMI', '9843-4' => 'head_circ',
    ];

    /** English label per column, translated with xl() where shown. */
    public const LABELS = [
        'bp' => 'Blood pressure', 'bps' => 'Systolic blood pressure', 'bpd' => 'Diastolic blood pressure',
        'pulse' => 'Heart rate', 'respiration' => 'Respiratory rate', 'temperature' => 'Body temperature',
        'oxygen_saturation' => 'Oxygen saturation', 'weight' => 'Body weight', 'height' => 'Body height',
        'BMI' => 'Body mass index', 'head_circ' => 'Head circumference',
    ];

    /** Problems an Observation can carry; English, shown through xl(). */
    public const PROBLEM_CODE = 'Vital sign code not supported';
    public const PROBLEM_UNIT = 'Unit not supported';
    public const PROBLEM_VALUE = 'No numeric value';
    public const PROBLEM_DATE = 'No measurement date';

    /** Largest value kept after conversion; above it the value is treated as wrong data. */
    private const MAX_VALUE = 10000.0;

    /** Pounds per kilogram divisor: 1 lb = 0.45359237 kg exactly (international avoirdupois pound). */
    private const KG_PER_LB = 0.45359237;

    /** 1 in = 2.54 cm exactly (international inch). */
    private const CM_PER_IN = 2.54;

    /**
     * Columns of one vital sign Observation.
     *
     * @param array $observation FHIR Observation from a received document (untrusted).
     * @return array{label: string, known: bool, code: string, values: array<string, float>, shown: string, problem: string}
     *         known: label is one of LABELS (English, to translate); else it is the document's own text.
     *         values holds form_vitals columns in storage units; empty when problem is set.
     *         shown is the value as written in the document, for the review screen.
     */
    public static function read(array $observation): array
    {
        $code = self::loincCode($observation['code'] ?? null);
        $out = ['label' => '', 'known' => true, 'code' => $code, 'values' => [], 'shown' => '', 'problem' => ''];
        if ($code === self::PANEL_BP) {
            return self::panel($observation, $out);
        }
        $column = self::CODES[$code] ?? null;
        if ($column === null) {
            $out['label'] = T::concept($observation['code'] ?? null);
            $out['known'] = false;
            $out['problem'] = self::PROBLEM_CODE;
            return $out;
        }
        $out['label'] = self::LABELS[$column];
        return self::single($column, $observation['valueQuantity'] ?? null, $out);
    }

    /**
     * Convert one value to the unit form_vitals stores.
     *
     * @param string $column form_vitals column (a value of CODES).
     * @param float  $value  Value in $ucum.
     * @param string $ucum   UCUM code, or the unit text when the document gives no code.
     * @return float|null Converted value; null when the unit is not accepted for the column.
     */
    public static function toStorage(string $column, float $value, string $ucum): ?float
    {
        $kind = match ($column) {
            'bps', 'bpd' => 'pressure', 'pulse', 'respiration' => 'rate', 'temperature' => 'temperature',
            'oxygen_saturation' => 'percent', 'weight' => 'mass', 'height', 'head_circ' => 'length', 'BMI' => 'bmi',
            default => '',
        };
        $unit = strtolower(trim($ucum));
        return match ($kind . '|' . $unit) {
            'pressure|mm[hg]', 'pressure|mmhg', 'percent|%', 'bmi|kg/m2', 'mass|[lb_av]', 'mass|lb', 'length|[in_i]', 'length|in',
            'temperature|[degf]', 'temperature|degf' => $value,
            'rate|/min', 'rate|{beats}/min', 'rate|{breaths}/min', 'rate|min-1' => $value,
            'temperature|cel', 'temperature|degc' => $value * 9 / 5 + 32,
            'mass|kg' => $value / self::KG_PER_LB,
            'mass|g' => $value / (self::KG_PER_LB * 1000),
            'length|cm' => $value / self::CM_PER_IN,
            'length|m' => $value * 100 / self::CM_PER_IN,
            default => null,
        };
    }

    /** Blood pressure panel: systolic and diastolic components. */
    private static function panel(array $observation, array $out): array
    {
        $out['label'] = self::LABELS['bp'];
        $shown = [];
        foreach (array_slice((array)($observation['component'] ?? []), 0, 10) as $component) {
            $column = is_array($component) ? (self::CODES[self::loincCode($component['code'] ?? null)] ?? '') : '';
            if ($column !== 'bps' && $column !== 'bpd') {
                continue;
            }
            $one = self::single($column, $component['valueQuantity'] ?? null, $out);
            if ($one['problem'] !== '') {
                return ['values' => []] + $one;
            }
            $out['values'] += $one['values'];
            $shown[$column] = $one['shown'];
        }
        if (!isset($out['values']['bps'], $out['values']['bpd'])) {
            return ['values' => [], 'problem' => self::PROBLEM_VALUE] + $out;
        }
        $out['shown'] = $shown['bps'] . ' / ' . $shown['bpd'];
        return $out;
    }

    /** One valueQuantity into one column. */
    private static function single(string $column, mixed $quantity, array $out): array
    {
        $raw = is_array($quantity) ? ($quantity['value'] ?? null) : null;
        if (!is_int($raw) && !is_float($raw) || !is_finite((float)$raw) || (float)$raw < 0) {
            $out['problem'] = self::PROBLEM_VALUE;
            return $out;
        }
        $unit = T::str($quantity['code'] ?? '') ?: T::str($quantity['unit'] ?? '');
        $value = self::toStorage($column, (float)$raw, $unit);
        $out['shown'] = trim(T::str((string)$raw) . ' ' . (T::str($quantity['unit'] ?? '') ?: $unit));
        if ($value === null || $value > self::MAX_VALUE) {
            $out['problem'] = $value === null ? self::PROBLEM_UNIT : self::PROBLEM_VALUE;
            return $out;
        }
        $out['values'] = [$column => round($value, 6)];
        return $out;
    }

    /** First LOINC code of a CodeableConcept; '' when there is none. */
    private static function loincCode(mixed $concept): string
    {
        foreach (array_slice(is_array($concept) ? (array)($concept['coding'] ?? []) : [], 0, 20) as $coding) {
            if (is_array($coding) && T::str($coding['system'] ?? '') === self::LOINC && T::str($coding['code'] ?? '') !== '') {
                return T::str($coding['code']);
            }
        }
        return '';
    }
}
