<?php

/**
 * Per-resource rules of IpsValidator, taken from ig-0.2.2/profile-rules.txt
 * (PatientDO, PractitionerDO, OrganizationDO, CompositionDONPS,
 * MedicationStatementDO) and the IPS base profiles they derive from
 * (Patient-uv-ips birthDate 1..1, Composition-uv-ips required sections,
 * section text, entry or emptyReason).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

final class IpsResourceRules
{
    private const E = IpsValidator::ERROR;
    private const W = IpsValidator::WARNING;

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource Patient.
     * @param string       $path     Location prefix.
     */
    public static function patient(IpsValidator $v, array $resource, string $path): void
    {
        $identifiers = self::list($resource['identifier'] ?? null);
        if ($identifiers === []) {
            $v->add(self::E, 'required', 'Patient.identifier is required (missing cédula).', $path . '.identifier');
        }
        foreach ($identifiers as $i => $identifier) {
            $at = $path . '.identifier[' . $i . ']';
            $code = self::typeCode($identifier);
            if (!isset(IpsCodes::PATIENT_ID_TYPES[$code])) {
                $v->add(self::E, 'code-invalid', 'Patient.identifier.type must be a code of VSTipoIdentifPacDO.', $at . '.type', $code);
            }
            self::systemAndValue($v, $identifier, $at, 'Patient.identifier needs a system and a value.');
        }
        self::name($v, $resource, $path, 'Patient.name.family is required.', 'Patient.name.given is required.');
        if (($resource['birthDate'] ?? '') === '') {
            $v->add(self::E, 'required', 'Patient.birthDate is required by the IPS.', $path . '.birthDate');
        }
        if (($resource['gender'] ?? '') === '') {
            $v->add(self::W, 'required', 'Patient.gender is missing.', $path . '.gender');
        }
    }

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource Practitioner.
     * @param string       $path     Location prefix.
     */
    public static function practitioner(IpsValidator $v, array $resource, string $path): void
    {
        $identifiers = self::list($resource['identifier'] ?? null);
        if ($identifiers === []) {
            $v->add(self::E, 'required', 'Practitioner.identifier is required. Complete the profile in Profesionales.', $path . '.identifier');
        }
        foreach ($identifiers as $i => $identifier) {
            $at = $path . '.identifier[' . $i . ']';
            $code = self::typeCode($identifier);
            if ($code !== '' && !in_array($code, IpsCodes::PRACTITIONER_ID_TYPES, true)) {
                $v->add(self::E, 'code-invalid', 'Practitioner.identifier.type must be a code of VSTipoIdentifProfDO.', $at . '.type', $code);
            }
            self::systemAndValue($v, $identifier, $at, 'Practitioner.identifier needs a system and a value (CORE-004).');
        }
        self::name($v, $resource, $path, 'Practitioner.name.family is required.', 'Practitioner.name.given is required.');
        foreach (self::list($resource['qualification'] ?? null) as $i => $qualification) {
            $code = (string)($qualification['code']['coding'][0]['code'] ?? '');
            if (!in_array($code, IpsCodes::SPECIALTIES, true)) {
                $v->add(self::E, 'code-invalid', 'Practitioner.qualification.code must be a code of VSEspecialidadDO.', $path . '.qualification[' . $i . '].code', $code);
            }
        }
    }

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource Organization.
     * @param string       $path     Location prefix.
     */
    public static function organization(IpsValidator $v, array $resource, string $path): void
    {
        $identifiers = self::list($resource['identifier'] ?? null);
        if ($identifiers === []) {
            $v->add(self::E, 'required', 'Organization.identifier is required.', $path . '.identifier');
        }
        foreach ($identifiers as $i => $identifier) {
            self::systemAndValue($v, $identifier, $path . '.identifier[' . $i . ']', 'Organization.identifier needs a system and a value. Set the organization identifier value in Configuration.');
        }
        if (($resource['name'] ?? '') === '') {
            $v->add(self::W, 'required', 'Organization.name is missing.', $path . '.name');
        }
    }

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource Composition.
     * @param string       $path     Location prefix.
     */
    public static function composition(IpsValidator $v, array $resource, string $path): void
    {
        if (($resource['status'] ?? '') === '') {
            $v->add(self::E, 'required', 'Composition.status is required.', $path . '.status');
        }
        if (($resource['type']['coding'][0]['code'] ?? '') !== IpsCodes::DOCUMENT_TYPE_CODE) {
            $v->add(self::E, 'code-invalid', 'Composition.type must be LOINC 60591-5.', $path . '.type', (string)($resource['type']['coding'][0]['code'] ?? ''));
        }
        $required = ['subject' => 'Composition.subject is required.', 'date' => 'Composition.date is required.', 'title' => 'Composition.title is required.'];
        foreach ($required as $field => $message) {
            if (empty($resource[$field])) {
                $v->add(self::E, 'required', $message, $path . '.' . $field);
            }
        }
        if (self::list($resource['author'] ?? null) === []) {
            $v->add(self::E, 'required', 'Composition.author is required.', $path . '.author');
        }
        if (empty($resource['custodian'])) {
            $v->add(self::W, 'required', 'Composition.custodian is missing.', $path . '.custodian');
        }
        self::sections($v, self::list($resource['section'] ?? null), $path);
    }

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource Condition or AllergyIntolerance.
     * @param string       $path     Location prefix.
     */
    public static function clinical(IpsValidator $v, array $resource, string $path): void
    {
        if (empty($resource['code']['coding']) && ($resource['code']['text'] ?? '') === '') {
            $v->add(self::E, 'required', 'The code needs a coding or a text.', $path . '.code');
        }
        $subject = $resource['resourceType'] === 'AllergyIntolerance' ? 'patient' : 'subject';
        if (empty($resource[$subject]['reference'])) {
            $v->add(self::E, 'required', 'The patient reference is required.', $path . '.' . $subject);
        }
    }

    /**
     * @param IpsValidator $v        Collector.
     * @param array        $resource MedicationStatement.
     * @param string       $path     Location prefix.
     */
    public static function medication(IpsValidator $v, array $resource, string $path): void
    {
        $concept = is_array($resource['medicationCodeableConcept'] ?? null) ? $resource['medicationCodeableConcept'] : [];
        if ($concept === [] || (empty($concept['coding']) && ($concept['text'] ?? '') === '')) {
            $v->add(self::E, 'required', 'MedicationStatement.medicationCodeableConcept is required.', $path . '.medicationCodeableConcept');
        } elseif (empty($concept['coding'])) {
            $v->add(self::W, 'code-invalid', 'Medication sent as text without an ATC code.', $path . '.medicationCodeableConcept', (string)($concept['text'] ?? ''));
        }
        if (($resource['status'] ?? '') === '') {
            $v->add(self::E, 'required', 'MedicationStatement.status is required.', $path . '.status');
        }
        if (empty($resource['subject']['reference'])) {
            $v->add(self::E, 'required', 'The patient reference is required.', $path . '.subject');
        }
        if (empty($resource['effectiveDateTime']) && empty($resource['effectivePeriod'])) {
            $v->add(self::E, 'required', 'MedicationStatement.effective is required by the IPS.', $path . '.effective[x]');
        }
    }

    private static function sections(IpsValidator $v, array $sections, string $path): void
    {
        $found = [];
        foreach ($sections as $i => $section) {
            $at = $path . '.section[' . $i . ']';
            $code = (string)($section['code']['coding'][0]['code'] ?? '');
            $found[$code] = true;
            if ($code === '' || ($section['title'] ?? '') === '') {
                $v->add(self::E, 'required', 'Every section needs a title and a code.', $at);
            }
            if (($section['text']['div'] ?? '') === '') {
                $v->add(self::E, 'required', 'Every section needs a narrative text.', $at . '.text');
            }
            if (self::list($section['entry'] ?? null) === [] && empty($section['emptyReason'])) {
                $v->add(self::E, 'required', 'A section without entries needs an emptyReason.', $at . '.emptyReason');
            }
        }
        foreach (IpsCodes::SECTIONS as $definition) {
            if (!isset($found[$definition['code']])) {
                $v->add(self::E, 'required', 'A required IPS section is missing.', $path . '.section', $definition['code']);
            }
        }
    }

    private static function name(IpsValidator $v, array $resource, string $path, string $familyMessage, string $givenMessage): void
    {
        $name = $resource['name'][0] ?? [];
        if (($name['family'] ?? '') === '') {
            $v->add(self::E, 'required', $familyMessage, $path . '.name[0].family');
        }
        if (self::list($name['given'] ?? null) === []) {
            $v->add(self::E, 'required', $givenMessage, $path . '.name[0].given');
        }
    }

    private static function systemAndValue(IpsValidator $v, array $identifier, string $at, string $message): void
    {
        if (($identifier['system'] ?? '') === '' || ($identifier['value'] ?? '') === '') {
            $v->add(self::E, 'required', $message, $at);
        }
    }

    private static function typeCode(array $identifier): string
    {
        return (string)($identifier['type']['coding'][0]['code'] ?? '');
    }

    private static function list(mixed $value): array
    {
        return is_array($value) ? array_values($value) : [];
    }
}
