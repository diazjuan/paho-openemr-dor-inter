<?php

/**
 * Local rules of IpsValidator for the resources of the optional sections:
 * Immunization-uv-ips (status, vaccineCode, patient, occurrence),
 * Observation-results-laboratory-pathology-uv-ips (category laboratory,
 * subject, effective, performer 1..*) and the R4 core vital signs profiles
 * (category vital-signs, LOINC code, UCUM quantity, rule vs-2).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsValidator;

final class OptionalResourceRules
{
    private const E = IpsValidator::ERROR;

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource Immunization.
     * @param string       $path     Location prefix.
     */
    public static function immunization(IpsValidator $v, array $resource, string $path): void
    {
        if (($resource['status'] ?? '') === '') {
            $v->add(self::E, 'required', 'Immunization.status is required.', $path . '.status');
        }
        if (empty($resource['vaccineCode']['coding']) && ($resource['vaccineCode']['text'] ?? '') === '') {
            $v->add(self::E, 'required', 'Immunization.vaccineCode needs a coding or a text.', $path . '.vaccineCode');
        }
        if (empty($resource['patient']['reference'])) {
            $v->add(self::E, 'required', 'The patient reference is required.', $path . '.patient');
        }
        if (empty($resource['occurrenceDateTime']) && empty($resource['occurrenceString'])) {
            $v->add(self::E, 'required', 'Immunization.occurrence is required.', $path . '.occurrence[x]');
        }
    }

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource Observation (result or vital sign).
     * @param string       $path     Location prefix.
     */
    public static function observation(IpsValidator $v, array $resource, string $path): void
    {
        $category = (string)($resource['category'][0]['coding'][0]['code'] ?? '');
        if (!in_array($category, ['laboratory', 'vital-signs'], true)) {
            $v->add(self::E, 'code-invalid', 'Observation.category must be laboratory or vital-signs.', $path . '.category', $category);
        }
        if (($resource['status'] ?? '') === '') {
            $v->add(self::E, 'required', 'Observation.status is required.', $path . '.status');
        }
        if (empty($resource['code']['coding']) && ($resource['code']['text'] ?? '') === '') {
            $v->add(self::E, 'required', 'The code needs a coding or a text.', $path . '.code');
        }
        if (empty($resource['subject']['reference'])) {
            $v->add(self::E, 'required', 'The patient reference is required.', $path . '.subject');
        }
        if (empty($resource['effectiveDateTime']) && empty($resource['effectivePeriod'])) {
            $v->add(self::E, 'required', 'Observation.effective is required.', $path . '.effective[x]');
        }
        if ($category === 'laboratory' && empty($resource['performer'])) {
            $v->add(self::E, 'required', 'Observation.performer is required by the IPS results profile.', $path . '.performer');
        }
        if ($category === 'vital-signs') {
            self::vitalSign($v, $resource, $path);
        }
    }

    private static function vitalSign(IpsValidator $v, array $resource, string $path): void
    {
        if (($resource['code']['coding'][0]['system'] ?? '') !== 'http://loinc.org') {
            $v->add(self::E, 'code-invalid', 'A vital sign needs a LOINC code.', $path . '.code');
        }
        $quantities = isset($resource['valueQuantity']) ? [$resource['valueQuantity']] : array_column(is_array($resource['component'] ?? null) ? $resource['component'] : [], 'valueQuantity');
        if ($quantities === []) {
            $v->add(self::E, 'required', 'A vital sign needs a value or components (vs-2).', $path . '.value[x]');
        }
        foreach ($quantities as $quantity) {
            if (($quantity['system'] ?? '') !== OptionalCodes::UCUM || ($quantity['code'] ?? '') === '') {
                $v->add(self::E, 'code-invalid', 'A vital sign value needs a UCUM unit.', $path . '.valueQuantity');
            }
        }
    }
}
