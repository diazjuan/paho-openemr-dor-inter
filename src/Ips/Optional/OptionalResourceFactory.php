<?php

/**
 * Builds the resources of the optional IPS sections from the item arrays of
 * OptionalChartAssembler. The national guide has no profile for them, so they
 * declare the IPS base profiles (Immunization-uv-ips,
 * Observation-results-laboratory-pathology-uv-ips) and the FHIR R4 core vital
 * signs profiles. Pure: arrays in, FHIR arrays out.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsCodes;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\ResourceFactory;

final class OptionalResourceFactory
{
    /**
     * @param array            $item       Immunization item.
     * @param string           $patientRef urn:uuid of the Patient entry.
     * @param OptionalSections $sections   Profile base.
     * @return array Immunization, status completed; vaccineCode has the CVX coding when known and always the name as text.
     */
    public static function immunization(array $item, string $patientRef, OptionalSections $sections): array
    {
        $vaccine = ['text' => $item['vaccine']];
        if ($item['cvx'] !== '') {
            $display = str_starts_with($item['vaccine'], 'CVX ') ? null : $item['vaccine'];
            $vaccine = ['coding' => [ResourceFactory::coding(OptionalCodes::CVX, $item['cvx'], $display)]] + $vaccine;
        }
        $resource = [
            'resourceType' => 'Immunization',
            'meta' => ['profile' => [$sections->profile(OptionalCodes::PROFILE_IMMUNIZATION)]],
            'status' => 'completed',
            'vaccineCode' => $vaccine,
            'patient' => ['reference' => $patientRef],
            'occurrenceDateTime' => $item['date'],
        ];
        if ($item['lot'] !== '') {
            $resource['lotNumber'] = $item['lot'];
        }
        if ($item['note'] !== '') {
            $resource['note'] = [['text' => $item['note']]];
        }
        $resource['text'] = ResourceFactory::narrative('Vacuna: ' . $item['vaccine'] . ', ' . $item['date']);
        return $resource;
    }

    /**
     * @param array            $item       Result item.
     * @param string           $patientRef urn:uuid of the Patient entry.
     * @param string           $orgRef     urn:uuid of the Organization entry, the performer (required by the IPS profile).
     * @param OptionalSections $sections   Profile base.
     * @return array Observation with category laboratory; LOINC coding only when the result code is LOINC.
     */
    public static function result(array $item, string $patientRef, string $orgRef, OptionalSections $sections): array
    {
        $code = ['text' => $item['name']];
        if ($item['loinc'] !== '') {
            $code = ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, $item['loinc'])]] + $code;
        }
        $resource = [
            'resourceType' => 'Observation',
            'meta' => ['profile' => [$sections->profile(OptionalCodes::PROFILE_RESULT)]],
            'status' => $item['status'],
            'category' => [['coding' => [ResourceFactory::coding(OptionalCodes::OBSERVATION_CATEGORY, 'laboratory', 'Laboratory')]]],
            'code' => $code,
            'subject' => ['reference' => $patientRef],
            'effectiveDateTime' => $item['date'],
            'performer' => [['reference' => $orgRef]],
        ] + self::resultValue($item);
        if ($item['interpretation'] !== null) {
            $resource['interpretation'] = [['coding' => [ResourceFactory::coding(OptionalCodes::INTERPRETATION, $item['interpretation'])]]];
        }
        if ($item['note'] !== '') {
            $resource['note'] = [['text' => $item['note']]];
        }
        if ($item['range'] !== '') {
            $resource['referenceRange'] = [['text' => $item['range']]];
        }
        $resource['text'] = ResourceFactory::narrative($item['name'] . ': ' . self::valueText($item));
        return $resource;
    }

    /**
     * @param array  $item       Vitals item.
     * @param string $patientRef urn:uuid of the Patient entry.
     * @param string $orgRef     urn:uuid of the Organization entry, the performer (validator best practice).
     * @return list<array> One Observation per recorded value, each with its R4 core profile, LOINC code and UCUM unit.
     */
    public static function vitalSigns(array $item, string $patientRef, string $orgRef): array
    {
        $resources = [];
        foreach ($item['measures'] as $measure) {
            $definition = OptionalCodes::VITALS[$measure['key']];
            $resource = [
                'resourceType' => 'Observation',
                'meta' => ['profile' => [OptionalCodes::CORE_PROFILE_BASE . '/' . $definition['profile']]],
                'status' => 'final',
                'category' => [['coding' => [ResourceFactory::coding(OptionalCodes::OBSERVATION_CATEGORY, 'vital-signs', 'Vital Signs')]]],
                'code' => ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, $definition['loinc'], $definition['display'])], 'text' => $definition['label']],
                'subject' => ['reference' => $patientRef],
                'effectiveDateTime' => $item['date'],
                'performer' => [['reference' => $orgRef]],
            ];
            if ($measure['key'] === 'bp') {
                $resource['component'] = [
                    self::bpComponent(OptionalCodes::BP_SYSTOLIC, $measure['value'][0]),
                    self::bpComponent(OptionalCodes::BP_DIASTOLIC, $measure['value'][1]),
                ];
            } else {
                $resource['valueQuantity'] = self::quantity($measure['value'], $definition['unit'], $definition['ucum']);
            }
            $resource['text'] = ResourceFactory::narrative($definition['label'] . ': ' . self::measureText($measure));
            $resources[] = $resource;
        }
        return $resources;
    }

    /**
     * @param array $measure {key, value} of a vitals item.
     * @return string Value and unit, for narratives and the preview.
     */
    public static function measureText(array $measure): string
    {
        $unit = OptionalCodes::VITALS[$measure['key']]['unit'];
        if ($measure['key'] === 'bp') {
            return self::number($measure['value'][0]) . '/' . self::number($measure['value'][1]) . ' ' . $unit;
        }
        return self::number($measure['value']) . ' ' . $unit;
    }

    /**
     * @param array $item Result item.
     * @return string Value with its unit, for narratives and the preview.
     */
    public static function valueText(array $item): string
    {
        $value = is_float($item['value']) ? self::number($item['value']) : $item['value'];
        return trim($value . ' ' . $item['unit']);
    }

    private static function resultValue(array $item): array
    {
        if (!is_float($item['value'])) {
            return ['valueString' => $item['value']];
        }
        $quantity = ['value' => $item['value']];
        if ($item['unit'] !== '') {
            $quantity = $item['ucum'] ? self::quantity($item['value'], $item['unit'], $item['unit']) : $quantity + ['unit' => $item['unit']];
        }
        return ['valueQuantity' => $quantity];
    }

    private static function bpComponent(array $definition, float $value): array
    {
        return [
            'code' => ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, $definition['loinc'], $definition['display'])]],
            'valueQuantity' => self::quantity($value, 'mmHg', 'mm[Hg]'),
        ];
    }

    private static function quantity(float $value, string $unit, string $ucum): array
    {
        return ['value' => $value, 'unit' => $unit, 'system' => OptionalCodes::UCUM, 'code' => $ucum];
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
