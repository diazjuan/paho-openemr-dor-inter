<?php

/**
 * Medications of the IPS from the medication list and the active
 * prescriptions, without duplicates (D10, setting medications_source).
 *
 * Two records are the same medication when they share the ATC code, or, when
 * either has none, the normalized drug name (DrugNameNormalizer). The list
 * record wins; a prescription merged into it adds its dosage when the list
 * record has none. Each medication keeps the ids of every source record.
 *
 * Medication array: key, name, sources (list of "list"|"prescription"),
 * list_ids, rx_ids, atc (AtcLookupResult), start (Y-m-d or ""), dosage, note.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcLookupResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Atc\DrugNameNormalizer;

final class MedicationMerger
{
    public const SOURCE_LIST = 'list';
    public const SOURCE_PRESCRIPTION = 'prescription';

    /** Medications kept for one document; a chart with more is cut and reported by the caller. */
    public const MAX_MEDICATIONS = 200;

    /**
     * @param list<array> $listRows lists rows of type medication (id, title, diagnosis, begdate, enddate, activity, comments).
     * @param list<array> $rxRows   prescriptions rows (id, drug, active, start_date, end_date, dosage, drug_dosage_instructions, note).
     * @param string      $source   IpsOptions::MEDS_* value.
     * @param \Closure    $lookup   fn(?string $codeField, string $name): AtcLookupResult (AtcLookupService::lookup).
     * @param string      $today    Y-m-d; ended or inactive records are skipped.
     * @return list<array> Merged medications in list order, then prescription order.
     * @throws \InvalidArgumentException For an unknown source.
     */
    public static function merge(array $listRows, array $rxRows, string $source, \Closure $lookup, string $today): array
    {
        if (!in_array($source, [IpsOptions::MEDS_BOTH, IpsOptions::MEDS_LIST, IpsOptions::MEDS_PRESCRIPTIONS], true)) {
            throw new \InvalidArgumentException('Unknown medications source ' . $source);
        }
        $merged = [];
        if ($source !== IpsOptions::MEDS_PRESCRIPTIONS) {
            foreach ($listRows as $row) {
                if (ChartAssembler::isActive($row, $today)) {
                    self::add($merged, self::fromList($row, $lookup));
                }
            }
        }
        if ($source !== IpsOptions::MEDS_LIST) {
            foreach ($rxRows as $row) {
                if (ChartAssembler::isActive($row, $today)) {
                    self::add($merged, self::fromPrescription($row, $lookup));
                }
            }
        }
        return array_slice(array_values($merged), 0, self::MAX_MEDICATIONS);
    }

    /**
     * @param string               $name Drug name.
     * @param AtcLookupResult|null $atc  Lookup result.
     * @return string "atc:<code>" when coded or mapped, else "name:<normalized>"; "" for an unusable name.
     */
    public static function key(string $name, ?AtcLookupResult $atc): string
    {
        if ($atc !== null && $atc->hasCode()) {
            return 'atc:' . $atc->code;
        }
        try {
            $normalized = DrugNameNormalizer::normalize($name);
        } catch (\InvalidArgumentException $e) {
            return '';
        }
        return $normalized === '' ? '' : 'name:' . $normalized;
    }

    /**
     * @param array<string, array> $merged Medications by key, changed in place.
     * @param array                $med    Candidate.
     */
    private static function add(array &$merged, array $med): void
    {
        if ($med['name'] === '' || $med['key'] === '') {
            return;
        }
        $existing = self::findSame($merged, $med);
        if ($existing === null) {
            $merged[$med['key']] = $med;
            return;
        }
        $kept = &$merged[$existing];
        $kept['sources'] = array_values(array_unique(array_merge($kept['sources'], $med['sources'])));
        $kept['list_ids'] = array_merge($kept['list_ids'], $med['list_ids']);
        $kept['rx_ids'] = array_merge($kept['rx_ids'], $med['rx_ids']);
        if ($kept['dosage'] === '') {
            $kept['dosage'] = $med['dosage'];
        }
        if ($kept['start'] === '') {
            $kept['start'] = $med['start'];
        }
        unset($kept);
    }

    /**
     * A coded record and an uncoded record of the same drug name are the same
     * medication too, so the name key is compared as well as the ATC key.
     */
    private static function findSame(array $merged, array $med): ?string
    {
        if (isset($merged[$med['key']])) {
            return $med['key'];
        }
        foreach ($merged as $key => $kept) {
            if ($kept['name_key'] !== '' && $kept['name_key'] === $med['name_key']) {
                return (string)$key;
            }
        }
        return null;
    }

    private static function fromList(array $row, \Closure $lookup): array
    {
        $name = trim((string)($row['title'] ?? ''));
        $atc = $lookup(isset($row['diagnosis']) ? (string)$row['diagnosis'] : null, $name);
        return self::med($name, $atc, self::SOURCE_LIST, (int)($row['id'] ?? 0), ChartAssembler::date($row['begdate'] ?? ''), '', trim((string)($row['comments'] ?? '')));
    }

    private static function fromPrescription(array $row, \Closure $lookup): array
    {
        $name = trim((string)($row['drug'] ?? ''));
        $atc = $lookup(null, $name);
        $dosage = trim(trim((string)($row['dosage'] ?? '')) . ' ' . trim((string)($row['drug_dosage_instructions'] ?? '')));
        return self::med($name, $atc, self::SOURCE_PRESCRIPTION, (int)($row['id'] ?? 0), ChartAssembler::date($row['start_date'] ?? ''), $dosage, trim((string)($row['note'] ?? '')));
    }

    private static function med(string $name, AtcLookupResult $atc, string $source, int $id, string $start, string $dosage, string $note): array
    {
        return [
            'key' => self::key($name, $atc),
            'name_key' => self::key($name, null),
            'name' => $name,
            'sources' => [$source],
            'list_ids' => $source === self::SOURCE_LIST ? [$id] : [],
            'rx_ids' => $source === self::SOURCE_PRESCRIPTION ? [$id] : [],
            'atc' => $atc,
            'start' => $start,
            'dosage' => $dosage,
            'note' => $note,
        ];
    }
}
