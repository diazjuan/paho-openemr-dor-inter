<?php

/**
 * Reads the importable items of a received IPS (BundleNPSDO): Condition,
 * AllergyIntolerance and MedicationStatement entries, grouped by the
 * Composition section that lists them (spec F3 step 5, D5). With vital signs
 * on (issue 23), also the vital sign Observations: those the vital signs
 * section lists or whose category is vital-signs (VitalSignsMap).
 *
 * Received content is untrusted (spec "Security"): every value is plain text
 * through FhirText, references are resolved inside the Bundle only and no URL
 * in the document is called. A coding whose system has no OpenEMR code type
 * (setting-driven map) is kept as text on the item, never added to a code type.
 *
 * Pure: no database, no OpenEMR call except xl() for the group title of
 * entries no section lists.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\FhirText as T;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\ReceivedDocumentParser;

final class IpsItemExtractor
{
    /** Importable resource type => OpenEMR lists.type. */
    public const LIST_TYPES = [
        'Condition' => 'medical_problem',
        'AllergyIntolerance' => 'allergy',
        'MedicationStatement' => 'medication',
    ];

    /** Longest resource id kept as is; longer ids are stored as "sha1:<hash>" (column is VARCHAR(200)). */
    public const MAX_RESOURCE_ID = 200;

    /** lists.title is VARCHAR(255). */
    public const MAX_TITLE = 255;

    /** @var array<string, string> FHIR system URI => OpenEMR code type key. */
    private array $codeTypes;

    private bool $importVitals;

    /**
     * @param array<string, string> $codeTypes FHIR system URI => OpenEMR code type key, for example
     *                                         'http://hl7.org/fhir/sid/icd-10' => 'ICD10', ATC system => 'ATC'.
     * @param bool                  $importVitals Offer vital sign Observations (setting ips_import_vitals).
     */
    public function __construct(array $codeTypes, bool $importVitals = false)
    {
        $this->importVitals = $importVitals;
        $this->codeTypes = [];
        foreach ($codeTypes as $system => $type) {
            if (is_string($system) && $system !== '' && is_string($type) && preg_match('/^[A-Z0-9\-]{1,20}$/', $type) === 1) {
                $this->codeTypes[$system] = $type;
            }
        }
    }

    /**
     * @param array $bundle Document Bundle from DocumentRetrieveService.
     * @return array{bundle_id: string, organization: string, document_date: string,
     *               patient_identifiers: list<array{system: string, value: string}>,
     *               groups: list<array{title: string, code: string, items: list<array>}>,
     *               items: array<string, array>}
     *         items is keyed by resource_id. See item() for the item shape.
     * @throws \UnexpectedValueException When the Bundle has no Composition.
     */
    public function extract(array $bundle): array
    {
        $entries = self::entries($bundle);
        $index = self::referenceIndex($entries);
        $composition = null;
        foreach ($entries as $resource) {
            if (($resource['resourceType'] ?? '') === 'Composition') {
                $composition = $resource;
                break;
            }
        }
        if ($composition === null) {
            throw new \UnexpectedValueException('Document Bundle without Composition');
        }
        $subject = self::resolve($composition['subject'] ?? null, $entries, $index);
        [$groups, $items] = $this->groups($composition, $entries, $index);
        return [
            'bundle_id' => T::str($bundle['id'] ?? ''),
            'organization' => ReceivedDocumentParser::organizationName($bundle),
            'document_date' => T::str($composition['date'] ?? ''),
            'patient_identifiers' => self::patientIdentifiers($subject),
            'groups' => $groups,
            'items' => $items,
        ];
    }

    /** @return array{0: list<array>, 1: array<string, array>} Groups in section order, and every item by resource_id. */
    private function groups(array $composition, array $entries, array $index): array
    {
        $groups = [];
        $items = [];
        foreach (array_slice((array)($composition['section'] ?? []), 0, ReceivedDocumentParser::MAX_SECTIONS) as $section) {
            if (!is_array($section)) {
                continue;
            }
            $group = ['title' => T::str($section['title'] ?? '') ?: T::concept($section['code'] ?? null),
                'code' => T::str($section['code']['coding'][0]['code'] ?? ''), 'items' => []];
            foreach (array_slice((array)($section['entry'] ?? []), 0, ReceivedDocumentParser::MAX_SECTION_ITEMS) as $reference) {
                $position = self::position($reference, $index);
                if ($position === null || isset($items[self::resourceId($entries[$position])])) {
                    continue;
                }
                $item = $this->item($entries[$position], $entries, $index, $group['code']);
                if ($item !== null) {
                    $group['items'][] = $item;
                    $items[$item['resource_id']] = $item;
                }
            }
            if ($group['items'] !== []) {
                $groups[] = $group;
            }
        }
        // Entries of an importable type that no section lists are still offered, never dropped.
        $loose = ['title' => xl('Entries not listed in a section'), 'code' => '', 'items' => []];
        foreach ($entries as $resource) {
            $item = isset($items[self::resourceId($resource)]) ? null : $this->item($resource, $entries, $index, '');
            if ($item !== null) {
                $loose['items'][] = $item;
                $items[$item['resource_id']] = $item;
            }
        }
        if ($loose['items'] !== []) {
            $groups[] = $loose;
        }
        return [$groups, $items];
    }

    /**
     * @return array{resource_id: string, resource_type: string, list_type: string, title: string, code: string,
     *               code_system: string, code_value: string, begdate: string, enddate: string, status: string,
     *               status_label: string, verification: string, severity: string, details: string,
     *               patient_identifiers: list<array{system: string, value: string}>,
     *               vitals: array<string, float>, effective: string, problem: string}|null
     *         Null when the resource is not of an importable type. Dates are Y-m-d or ''.
     *         vitals, effective (Y-m-d H:i:s) and problem are set for vital signs only.
     */
    private function item(array $resource, array $entries, array $index, string $sectionCode): ?array
    {
        $type = T::str($resource['resourceType'] ?? '');
        if ($type === 'Observation') {
            return $this->importVitals && self::isVitalSign($resource, $sectionCode) ? $this->vitalItem($resource, $entries, $index) : null;
        }
        if (!isset(self::LIST_TYPES[$type])) {
            return null;
        }
        $fields = match ($type) {
            'Condition' => self::conditionFields($resource),
            'AllergyIntolerance' => self::allergyFields($resource),
            default => self::medicationFields($resource, $entries, $index),
        };
        $coding = $this->pickCoding($fields['concept']);
        $title = T::str($fields['concept']['text'] ?? '') ?: ($coding['display'] ?: T::concept($fields['concept']));
        $patientRef = $type === 'AllergyIntolerance' ? ($resource['patient'] ?? null) : ($resource['subject'] ?? null);
        return [
            'resource_id' => self::resourceId($resource),
            'resource_type' => $type,
            'list_type' => self::LIST_TYPES[$type],
            'title' => mb_substr($title !== '' ? $title : $coding['code'], 0, self::MAX_TITLE),
            'code' => $coding['code'],
            'code_system' => $coding['system'],
            'code_value' => $coding['type'] !== '' ? $coding['type'] . ':' . $coding['code'] : '',
            'begdate' => self::day($fields['begin']),
            'enddate' => self::day($fields['end']),
            'status' => $fields['status'],
            'status_label' => $fields['status'] === '' ? '' : T::codeLabel($fields['status']),
            'verification' => T::str($resource['verificationStatus']['coding'][0]['code'] ?? ''),
            'severity' => $fields['severity'],
            'details' => $fields['details'],
            'patient_identifiers' => self::patientIdentifiers(self::resolve($patientRef, $entries, $index)),
            'vitals' => [], 'effective' => '', 'problem' => '',
        ];
    }

    /** Vital sign Observation as an item; same shape as item(). */
    private function vitalItem(array $resource, array $entries, array $index): array
    {
        $read = VitalSignsMap::read($resource);
        $effective = self::dateTime(T::choiceDate($resource, 'effective') ?: T::str($resource['effectivePeriod']['start'] ?? ''));
        $status = T::str($resource['status'] ?? '');
        return [
            'resource_id' => self::resourceId($resource),
            'resource_type' => 'Observation',
            'list_type' => VitalSignsMap::LIST_TYPE,
            // Only the module's own labels are translated; text from the document is shown as received.
            'title' => mb_substr($read['label'] === '' ? $read['code'] : ($read['known'] ? xl($read['label']) : $read['label']), 0, self::MAX_TITLE),
            'code' => $read['code'],
            'code_system' => $read['code'] !== '' ? VitalSignsMap::LOINC : '',
            'code_value' => $read['code'] !== '' ? 'LOINC:' . $read['code'] : '',
            'begdate' => substr($effective, 0, 10),
            'enddate' => '',
            'status' => $status,
            'status_label' => $status === '' ? '' : T::codeLabel($status),
            'verification' => '',
            'severity' => '',
            'details' => $read['shown'],
            'patient_identifiers' => self::patientIdentifiers(self::resolve($resource['subject'] ?? null, $entries, $index)),
            'vitals' => $read['values'],
            'effective' => $effective,
            'problem' => $effective === '' && $read['problem'] === '' ? VitalSignsMap::PROBLEM_DATE : $read['problem'],
        ];
    }

    /** Listed in the vital signs section, or category vital-signs anywhere in the document. */
    private static function isVitalSign(array $resource, string $sectionCode): bool
    {
        if ($sectionCode === VitalSignsMap::SECTION_CODE) {
            return true;
        }
        foreach (array_slice((array)($resource['category'] ?? []), 0, 10) as $category) {
            foreach (array_slice(is_array($category) ? (array)($category['coding'] ?? []) : [], 0, 10) as $coding) {
                if (is_array($coding) && T::str($coding['code'] ?? '') === 'vital-signs') {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * FHIR dateTime => 'Y-m-d H:i:s' in the server time zone; a date alone gets 00:00:00.
     * '' when the value is not a valid date.
     */
    private static function dateTime(string $value): string
    {
        $day = self::day($value);
        if ($day === '' || strlen($value) <= 10) {
            return $day === '' ? '' : $day . ' 00:00:00';
        }
        try {
            $moment = new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            return $day . ' 00:00:00';
        }
        return $moment->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    /** @return array{concept: array, begin: string, end: string, status: string, severity: string, details: string} */
    private static function conditionFields(array $r): array
    {
        return [
            'concept' => is_array($r['code'] ?? null) ? $r['code'] : [],
            'begin' => T::choiceDate($r, 'onset') ?: T::str($r['recordedDate'] ?? ''),
            'end' => T::str($r['abatementDateTime'] ?? '') ?: T::str($r['abatementPeriod']['end'] ?? ''),
            'status' => T::str($r['clinicalStatus']['coding'][0]['code'] ?? ''),
            'severity' => T::concept($r['severity'] ?? null),
            'details' => T::notes($r['note'] ?? []),
        ];
    }

    /** @return array{concept: array, begin: string, end: string, status: string, severity: string, details: string} */
    private static function allergyFields(array $r): array
    {
        $reactions = [];
        $severity = '';
        foreach (array_slice((array)($r['reaction'] ?? []), 0, 20) as $reaction) {
            if (!is_array($reaction)) {
                continue;
            }
            $severity = $severity ?: T::str($reaction['severity'] ?? '');
            foreach (array_slice((array)($reaction['manifestation'] ?? []), 0, 20) as $manifestation) {
                $reactions[] = T::concept($manifestation);
            }
        }
        $notes = T::notes($r['note'] ?? []);
        return [
            'concept' => is_array($r['code'] ?? null) ? $r['code'] : [],
            'begin' => T::choiceDate($r, 'onset') ?: T::str($r['recordedDate'] ?? ''),
            'end' => '',
            'status' => T::str($r['clinicalStatus']['coding'][0]['code'] ?? ''),
            'severity' => $severity,
            'details' => trim(implode(', ', array_filter($reactions)) . ($notes !== '' ? ' / ' . $notes : ''), ' /'),
        ];
    }

    /** @return array{concept: array, begin: string, end: string, status: string, severity: string, details: string} */
    private static function medicationFields(array $r, array $entries, array $index): array
    {
        $concept = is_array($r['medicationCodeableConcept'] ?? null) ? $r['medicationCodeableConcept'] : [];
        if ($concept === []) {
            $medication = self::resolve($r['medicationReference'] ?? null, $entries, $index);
            $concept = is_array($medication['code'] ?? null) ? $medication['code'] : [];
        }
        $dosage = [];
        foreach (array_slice((array)($r['dosage'] ?? []), 0, 10) as $line) {
            $dosage[] = is_array($line) ? T::str($line['text'] ?? '') : '';
        }
        return [
            'concept' => $concept,
            'begin' => T::choiceDate($r, 'effective') ?: T::str($r['dateAsserted'] ?? ''),
            'end' => T::str($r['effectivePeriod']['end'] ?? ''),
            'status' => T::str($r['status'] ?? ''),
            'severity' => '',
            'details' => implode(' / ', array_filter($dosage)),
        ];
    }

    /**
     * First coding whose system has an OpenEMR code type; else the first coding with a code, kept as text.
     *
     * @return array{type: string, system: string, code: string, display: string}
     */
    private function pickCoding(array $concept): array
    {
        $fallback = ['type' => '', 'system' => '', 'code' => '', 'display' => ''];
        foreach (array_slice((array)($concept['coding'] ?? []), 0, 20) as $coding) {
            if (!is_array($coding) || T::str($coding['code'] ?? '') === '') {
                continue;
            }
            $candidate = ['type' => '', 'system' => T::str($coding['system'] ?? ''), 'code' => T::str($coding['code']), 'display' => T::str($coding['display'] ?? '')];
            $type = $this->codeTypes[$candidate['system']] ?? '';
            // A code with ";" or ":" would corrupt the lists.diagnosis list format, so it stays text.
            if ($type !== '' && preg_match('/^[^;:\s]{1,64}$/', $candidate['code']) === 1) {
                return ['type' => $type] + $candidate;
            }
            $fallback = $fallback['code'] === '' ? $candidate : $fallback;
        }
        return $fallback;
    }

    /**
     * @param mixed $patient Resolved Patient resource or null.
     * @return list<array{system: string, value: string}>
     */
    private static function patientIdentifiers(mixed $patient): array
    {
        if (!is_array($patient) || ($patient['resourceType'] ?? '') !== 'Patient') {
            return [];
        }
        $identifiers = [];
        foreach (array_slice((array)($patient['identifier'] ?? []), 0, 20) as $identifier) {
            if (is_array($identifier) && T::str($identifier['value'] ?? '') !== '') {
                $identifiers[] = ['system' => T::str($identifier['system'] ?? ''), 'value' => T::str($identifier['value'])];
            }
        }
        return $identifiers;
    }

    /** FHIR date, dateTime or partial date => Y-m-d; '' when it does not start with a year. */
    private static function day(string $value): string
    {
        if (preg_match('/^(\d{4})(?:-(\d{2}))?(?:-(\d{2}))?/', $value, $m) !== 1) {
            return '';
        }
        $month = $m[2] ?? '';
        $day = $m[3] ?? '';
        $date = $m[1] . '-' . ($month !== '' ? $month : '01') . '-' . ($day !== '' ? $day : '01');
        return checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)$m[1]) ? $date : '';
    }

    /** Stable id of a resource inside its document: entry fullUrl, else Type/id, else a hash of its content. */
    private static function resourceId(array $resource): string
    {
        $id = $resource['_fullUrl'];
        if ($id === '' && T::str($resource['id'] ?? '') !== '') {
            $id = T::str($resource['resourceType'] ?? '') . '/' . T::str($resource['id']);
        }
        if ($id === '') {
            unset($resource['_fullUrl']);
            $id = (string)json_encode($resource, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
            return 'sha1:' . sha1($id);
        }
        return strlen($id) > self::MAX_RESOURCE_ID ? 'sha1:' . sha1($id) : $id;
    }

    /** @return array<int, array> Position => resource with _fullUrl, first MAX_ENTRIES entries. */
    private static function entries(array $bundle): array
    {
        $entries = [];
        foreach (array_slice((array)($bundle['entry'] ?? []), 0, ReceivedDocumentParser::MAX_ENTRIES) as $position => $entry) {
            if (is_array($entry) && is_array($entry['resource'] ?? null)) {
                $entries[$position] = $entry['resource'] + ['_fullUrl' => T::str($entry['fullUrl'] ?? '')];
            }
        }
        return $entries;
    }

    /** @return array<string, int> fullUrl and "Type/id" => position. */
    private static function referenceIndex(array $entries): array
    {
        $index = [];
        foreach ($entries as $position => $resource) {
            if ($resource['_fullUrl'] !== '') {
                $index[$resource['_fullUrl']] = $position;
            }
            $id = T::str($resource['id'] ?? '');
            if ($id !== '') {
                $index[T::str($resource['resourceType'] ?? '') . '/' . $id] = $position;
            }
        }
        return $index;
    }

    private static function position(mixed $reference, array $index): ?int
    {
        $ref = is_array($reference) ? T::str($reference['reference'] ?? '') : '';
        if ($ref === '') {
            return null;
        }
        if (isset($index[$ref])) {
            return $index[$ref];
        }
        // An absolute reference such as https://host/fhir/Patient/1 matches the entry Patient/1 of this Bundle.
        if (preg_match('#([A-Za-z]+/[A-Za-z0-9\-.]{1,64})$#', $ref, $m) === 1 && isset($index[$m[1]])) {
            return $index[$m[1]];
        }
        return null;
    }

    private static function resolve(mixed $reference, array $entries, array $index): ?array
    {
        $position = self::position($reference, $index);
        return $position === null ? null : $entries[$position];
    }
}
