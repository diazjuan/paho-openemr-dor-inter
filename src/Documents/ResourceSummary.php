<?php

/**
 * Readable lines for the resources the national profiles put in IPS and LAB
 * documents (spec "FHIR Mapping", received documents). A type not listed in
 * SUMMARISERS returns null and the caller shows it as raw JSON instead of
 * dropping it.
 *
 * Labels are English sources passed through xl(); values are plain text.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\FhirText as T;

final class ResourceSummary
{
    /** resourceType => method building its summary. */
    private const SUMMARISERS = [
        'Condition' => 'condition',
        'AllergyIntolerance' => 'allergy',
        'MedicationStatement' => 'medication',
        'MedicationRequest' => 'medication',
        'Immunization' => 'immunization',
        'Observation' => 'observation',
        'DiagnosticReport' => 'diagnosticReport',
        'Procedure' => 'procedure',
        'Binary' => 'binary',
        'Patient' => 'person',
        'Practitioner' => 'person',
        'Organization' => 'organization',
    ];

    /** Components of one Observation shown; panels carry a handful. */
    private const MAX_COMPONENTS = 30;

    /**
     * @param array $resource A resource of the document.
     * @return array{heading: string, lines: list<array{label: string, value: string}>}|null Null for an unknown type.
     */
    public static function summarise(array $resource): ?array
    {
        $method = self::SUMMARISERS[(string)($resource['resourceType'] ?? '')] ?? null;
        if ($method === null) {
            return null;
        }
        [$heading, $pairs] = self::$method($resource);
        $lines = [];
        foreach ($pairs as [$label, $value]) {
            if ($value !== '') {
                $lines[] = ['label' => xl($label), 'value' => $value];
            }
        }
        return ['heading' => $heading !== '' ? $heading : xl('No description'), 'lines' => $lines];
    }

    private static function condition(array $r): array
    {
        return [T::concept($r['code'] ?? null), [
            ['Clinical status', T::concept($r['clinicalStatus'] ?? null)],
            ['Verification status', T::concept($r['verificationStatus'] ?? null)],
            ['Severity', T::concept($r['severity'] ?? null)],
            ['Onset', T::choiceDate($r, 'onset')],
            ['Recorded', T::str($r['recordedDate'] ?? '')],
            ['Note', T::notes($r['note'] ?? [])],
        ]];
    }

    private static function allergy(array $r): array
    {
        $reactions = [];
        foreach (array_slice((array)($r['reaction'] ?? []), 0, 20) as $reaction) {
            if (!is_array($reaction)) {
                continue;
            }
            $signs = array_map([T::class, 'concept'], array_slice((array)($reaction['manifestation'] ?? []), 0, 20));
            $severity = T::codeLabel(T::str($reaction['severity'] ?? ''));
            $reactions[] = trim(implode(', ', array_filter($signs)) . ($severity !== '' ? ' (' . $severity . ')' : ''));
        }
        $categories = array_map(static fn($c): string => T::codeLabel(T::str($c)), (array)($r['category'] ?? []));
        return [T::concept($r['code'] ?? null), [
            ['Type', T::codeLabel(T::str($r['type'] ?? ''))],
            ['Category', implode(', ', array_filter($categories))],
            ['Criticality', T::codeLabel(T::str($r['criticality'] ?? ''))],
            ['Clinical status', T::concept($r['clinicalStatus'] ?? null)],
            ['Verification status', T::concept($r['verificationStatus'] ?? null)],
            ['Reaction', implode('; ', array_filter($reactions))],
            ['Onset', T::choiceDate($r, 'onset')],
            ['Recorded', T::str($r['recordedDate'] ?? '')],
            ['Note', T::notes($r['note'] ?? [])],
        ]];
    }

    private static function medication(array $r): array
    {
        $heading = T::concept($r['medicationCodeableConcept'] ?? null);
        if ($heading === '') {
            $heading = T::str($r['medicationReference']['display'] ?? '');
        }
        $dosages = [];
        foreach (array_slice((array)($r['dosage'] ?? ($r['dosageInstruction'] ?? [])), 0, 20) as $dosage) {
            $dosages[] = is_array($dosage) ? T::str($dosage['text'] ?? '') : '';
        }
        return [$heading, [
            ['Status', T::codeLabel(T::str($r['status'] ?? ''))],
            ['Effective', T::choiceDate($r, 'effective') ?: T::str($r['authoredOn'] ?? '')],
            ['Dosage', implode(' / ', array_filter($dosages))],
            ['Note', T::notes($r['note'] ?? [])],
        ]];
    }

    private static function immunization(array $r): array
    {
        return [T::concept($r['vaccineCode'] ?? null), [
            ['Status', T::codeLabel(T::str($r['status'] ?? ''))],
            ['Date', T::choiceDate($r, 'occurrence')],
            ['Lot number', T::str($r['lotNumber'] ?? '')],
            ['Note', T::notes($r['note'] ?? [])],
        ]];
    }

    private static function observation(array $r): array
    {
        $range = is_array($r['referenceRange'][0] ?? null) ? $r['referenceRange'][0] : [];
        $low = T::str($range['low']['value'] ?? '');
        $high = T::str($range['high']['value'] ?? '');
        $rangeText = T::str($range['text'] ?? '') ?: trim($low . ($low !== '' || $high !== '' ? ' - ' : '') . $high . ' ' . T::str($range['high']['unit'] ?? ($range['low']['unit'] ?? '')));
        $pairs = [
            ['Value', T::value($r)],
            ['Reference range', $rangeText === '-' ? '' : $rangeText],
            ['Interpretation', T::concept($r['interpretation'][0] ?? null)],
            ['Status', T::codeLabel(T::str($r['status'] ?? ''))],
            ['Effective', T::choiceDate($r, 'effective')],
            ['Note', T::notes($r['note'] ?? [])],
        ];
        foreach (array_slice((array)($r['component'] ?? []), 0, self::MAX_COMPONENTS) as $component) {
            if (is_array($component)) {
                $pairs[] = ['Component', T::concept($component['code'] ?? null) . ': ' . T::value($component)];
            }
        }
        return [T::concept($r['code'] ?? null), $pairs];
    }

    private static function diagnosticReport(array $r): array
    {
        $forms = [];
        foreach (array_slice((array)($r['presentedForm'] ?? []), 0, 20) as $form) {
            $forms[] = is_array($form) ? trim(T::str($form['title'] ?? '') . ' (' . T::str($form['contentType'] ?? '') . ')') : '';
        }
        $codes = array_map([T::class, 'concept'], array_slice((array)($r['conclusionCode'] ?? []), 0, 20));
        return [T::concept($r['code'] ?? null), [
            ['Status', T::codeLabel(T::str($r['status'] ?? ''))],
            ['Effective', T::choiceDate($r, 'effective')],
            ['Issued', T::str($r['issued'] ?? '')],
            ['Conclusion', T::str($r['conclusion'] ?? '')],
            ['Conclusion code', implode(', ', array_filter($codes))],
            ['Attached file', implode(', ', array_filter($forms, static fn(string $f): bool => $f !== '()'))],
        ]];
    }

    private static function procedure(array $r): array
    {
        return [T::concept($r['code'] ?? null), [
            ['Status', T::codeLabel(T::str($r['status'] ?? ''))],
            ['Date', T::choiceDate($r, 'performed')],
            ['Note', T::notes($r['note'] ?? [])],
        ]];
    }

    private static function binary(array $r): array
    {
        $data = is_string($r['data'] ?? null) ? $r['data'] : '';
        $bytes = (int)floor(strlen($data) * 3 / 4);
        return [T::str($r['contentType'] ?? ''), [
            ['Size', $bytes > 0 ? number_format($bytes / 1024, 1) . ' KB' : ''],
        ]];
    }

    private static function person(array $r): array
    {
        $qualifications = array_map(static fn($q): string => is_array($q) ? T::concept($q['code'] ?? null) : '', array_slice((array)($r['qualification'] ?? []), 0, 10));
        return [T::humanName($r['name'] ?? []), [
            ['Identifier', implode('; ', T::identifiers($r['identifier'] ?? []))],
            ['Sex', T::codeLabel(T::str($r['gender'] ?? ''))],
            ['Birth date', T::str($r['birthDate'] ?? '')],
            ['Specialty', implode(', ', array_filter($qualifications))],
        ]];
    }

    private static function organization(array $r): array
    {
        return [T::str($r['name'] ?? ''), [
            ['Identifier', implode('; ', T::identifiers($r['identifier'] ?? []))],
            ['Type', T::concept($r['type'][0] ?? null)],
        ]];
    }
}
