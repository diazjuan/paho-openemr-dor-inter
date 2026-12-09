<?php

/**
 * Builds ConditionDO, AllergyIntoleranceDO and MedicationStatementDO from the
 * chart arrays (spec "FHIR Mapping"). Pure. Only active records reach here
 * (ChartAssembler, MedicationMerger), so clinicalStatus is always "active".
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

final class ClinicalResourceFactory
{
    /**
     * @param array      $item       Problem array from ChartAssembler::problems().
     * @param string     $patientRef urn:uuid of the Patient entry.
     * @param IpsOptions $options    Profiles.
     * @return array Condition resource; code carries every known coding plus the title as text.
     */
    public static function condition(array $item, string $patientRef, IpsOptions $options): array
    {
        $resource = [
            'resourceType' => 'Condition',
            'meta' => ['profile' => [$options->profile(IpsCodes::PROFILE_CONDITION)]],
            'clinicalStatus' => ['coding' => [ResourceFactory::coding(IpsCodes::CONDITION_CLINICAL_SYSTEM, 'active')]],
        ];
        if ($item['verification'] !== null) {
            $resource['verificationStatus'] = ['coding' => [ResourceFactory::coding(IpsCodes::CONDITION_VERIFICATION_SYSTEM, $item['verification'])]];
        }
        $resource['code'] = self::concept($item['codes'], $item['title']);
        $resource['subject'] = ['reference' => $patientRef];
        self::dates($resource, $item, 'onsetDateTime');
        self::note($resource, $item['comments']);
        $resource['text'] = ResourceFactory::narrative($item['title']);
        return $resource;
    }

    /**
     * @param array      $item       Allergy array from ChartAssembler::allergies().
     * @param string     $patientRef urn:uuid of the Patient entry.
     * @param IpsOptions $options    Profiles.
     * @return array AllergyIntolerance resource; text only when the record has no code, as in the guide example.
     */
    public static function allergy(array $item, string $patientRef, IpsOptions $options): array
    {
        $resource = [
            'resourceType' => 'AllergyIntolerance',
            'meta' => ['profile' => [$options->profile(IpsCodes::PROFILE_ALLERGY)]],
            'clinicalStatus' => ['coding' => [ResourceFactory::coding(IpsCodes::ALLERGY_CLINICAL_SYSTEM, 'active')]],
        ];
        if ($item['verification'] !== null) {
            $resource['verificationStatus'] = ['coding' => [ResourceFactory::coding(IpsCodes::ALLERGY_VERIFICATION_SYSTEM, $item['verification'])]];
        }
        if ($item['criticality'] !== null) {
            $resource['criticality'] = $item['criticality'];
        }
        $resource['code'] = self::concept($item['codes'], $item['title']);
        $resource['patient'] = ['reference' => $patientRef];
        self::dates($resource, $item, 'onsetDateTime');
        self::note($resource, $item['comments']);
        $resource['text'] = ResourceFactory::narrative($item['title']);
        return $resource;
    }

    /**
     * @param array      $med        Medication array from MedicationMerger::merge().
     * @param string     $patientRef urn:uuid of the Patient entry.
     * @param IpsOptions $options    Profiles.
     * @param string     $timestamp  Document time, used for dateAsserted and when no start date is known.
     * @return array MedicationStatement. medicationCodeableConcept holds the ATC coding when known and
     *               always the drug name as text, so an unmapped medication travels as text.
     */
    public static function medication(array $med, string $patientRef, IpsOptions $options, string $timestamp): array
    {
        $concept = ['text' => $med['name']];
        if ($med['atc']->hasCode()) {
            $concept = ['coding' => [ResourceFactory::coding($med['atc']->system, (string)$med['atc']->code, $med['atc']->display)]] + $concept;
        }
        $resource = [
            'resourceType' => 'MedicationStatement',
            'meta' => ['profile' => [$options->profile(IpsCodes::PROFILE_MEDICATION)]],
            'status' => 'active',
            'medicationCodeableConcept' => $concept,
            'subject' => ['reference' => $patientRef],
            'effectiveDateTime' => $med['start'] !== '' ? $med['start'] : $timestamp,
            'dateAsserted' => $timestamp,
        ];
        if ($med['dosage'] !== '') {
            $resource['dosage'] = [['text' => $med['dosage']]];
        }
        self::note($resource, $med['note']);
        $resource['text'] = ResourceFactory::narrative(trim($med['name'] . ($med['dosage'] !== '' ? '; ' . $med['dosage'] : '')));
        return $resource;
    }

    /**
     * @param list<array{type: string, system: ?string, code: string}> $codes Parsed codes.
     * @param string $text Record title.
     * @return array CodeableConcept with codings of known systems and the title as text.
     */
    public static function concept(array $codes, string $text): array
    {
        $codings = [];
        foreach ($codes as $code) {
            if ($code['system'] !== null) {
                $codings[] = ResourceFactory::coding($code['system'], $code['code']);
            }
        }
        $concept = $codings === [] ? [] : ['coding' => $codings];
        if ($text !== '') {
            $concept['text'] = $text;
        }
        return $concept;
    }

    private static function dates(array &$resource, array $item, string $onsetKey): void
    {
        if ($item['onset'] !== '') {
            $resource[$onsetKey] = $item['onset'];
        }
        if ($item['recorded'] !== '') {
            $resource['recordedDate'] = $item['recorded'];
        }
    }

    private static function note(array &$resource, string $comments): void
    {
        if ($comments !== '') {
            $resource['note'] = [['text' => $comments]];
        }
    }
}
