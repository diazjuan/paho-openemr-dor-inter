<?php

/**
 * Import of problems, allergies and medications from a received IPS into the
 * chart, after the clinician's review (spec F3 step 5, D5).
 *
 * review() marks each item: "Ya existe" (an equivalent row is in the chart,
 * ChartEquivalence), "Ya importado" (paio_dor_import_item has it), and whether
 * it belongs to the PAIO patient. import() creates one lists row per selected
 * item and records it, so the same item is never imported twice.
 *
 * Vital signs (issue 23) go to one encounter per received document, created
 * on the first import, with one vitals form per measurement time. A vital
 * sign the module cannot read (code, unit, value or date) is shown but never
 * selectable, and never stops the other items.
 *
 * Both work on a Bundle the caller has just retrieved (ITI-68); posted data
 * only names resource ids, never item content.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\FhirText as T;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiSearchService;

final class IpsImportService
{
    /** Items one confirm may import. */
    public const MAX_SELECTED = 500;

    /** Allowed lists.verification values (core lists condition-verification and allergyintolerance-verification). */
    private const VERIFICATION_CODES = ['confirmed', 'unconfirmed', 'refuted', 'entered-in-error'];

    /**
     * FHIR condition-ver-status codes without an option in the core list => the parent code in the FHIR
     * hierarchy. The code of the document stays in the note, see comment().
     */
    private const VERIFICATION_PARENT = ['provisional' => 'unconfirmed', 'differential' => 'unconfirmed'];

    /** Verification codes that leave an item unticked on the review screen. */
    private const DOUBTFUL_VERIFICATION = ['refuted', 'entered-in-error'];

    /** AllergyIntolerance.reaction.severity => core list severity_ccda option. */
    private const SEVERITY = ['mild' => 'mild', 'moderate' => 'moderate', 'severe' => 'severe'];

    private ChartIssueStore $chart;
    private ImportItemRepository $imports;
    private IpsItemExtractor $extractor;
    private ChartEquivalence $equivalence;
    private ?ChartVitalsStore $vitals;

    /**
     * @param ChartVitalsStore|null $vitals Store for vital signs; null when the import of vital signs is off.
     */
    public function __construct(ChartIssueStore $chart, ImportItemRepository $imports, IpsItemExtractor $extractor, ChartEquivalence $equivalence,
        ?ChartVitalsStore $vitals = null)
    {
        $this->vitals = $vitals;
        $this->chart = $chart;
        $this->imports = $imports;
        $this->extractor = $extractor;
        $this->equivalence = $equivalence;
    }

    /**
     * @param array{pid: int, system: string, value: string} $patient    From DocumentPatients::find().
     * @param string                                         $documentId Mediator retrieval id.
     * @param array                                          $bundle     Retrieved document Bundle.
     * @return array{patient_ok: bool, organization: string, document_date: string, groups: list<array>, counts: array<string, int>}
     *         Each item gains: imported, existing_id, patient_ok, selectable, checked, verification_label ('' when
     *         confirmed or not sent).
     * @throws \InvalidArgumentException When pid is missing.
     * @throws \UnexpectedValueException When the Bundle has no Composition.
     * @throws \RuntimeException When the chart or the import table cannot be read.
     */
    public function review(array $patient, string $documentId, array $bundle): array
    {
        $pid = self::pid($patient);
        $document = $this->extractor->extract($bundle);
        $documentOk = self::belongsTo($document['patient_identifiers'], $patient);
        $imported = $this->imports->imported($pid, $documentId);
        $existing = $this->chart->existing($pid);
        $counts = ['total' => 0, 'imported' => 0, 'existing' => 0, 'selectable' => 0];
        foreach ($document['groups'] as $g => $group) {
            foreach ($group['items'] as $i => $item) {
                $item['imported'] = isset($imported[$item['resource_id']]);
                // An imported item matches the row it created; only "Ya importado" is shown then. Vital signs
                // are measurements, not chart entries, so they have no "Ya existe" check.
                $isVital = $item['list_type'] === VitalSignsMap::LIST_TYPE;
                $item['existing_id'] = $item['imported'] || $isVital ? null : $this->equivalence->findEquivalent($item, $existing);
                $item['patient_ok'] = $documentOk && self::belongsTo($item['patient_identifiers'], $patient);
                $item['selectable'] = !$item['imported'] && $item['patient_ok'] && $item['problem'] === '';
                $item['checked'] = $item['selectable'] && $item['existing_id'] === null
                    && !in_array($item['verification'], self::DOUBTFUL_VERIFICATION, true);
                $item['verification_label'] = in_array($item['verification'], ['', 'confirmed'], true) ? '' : T::codeLabel($item['verification']);
                $counts['total']++;
                $counts['imported'] += $item['imported'] ? 1 : 0;
                $counts['existing'] += $item['existing_id'] !== null ? 1 : 0;
                $counts['selectable'] += $item['selectable'] ? 1 : 0;
                $document['groups'][$g]['items'][$i] = $item;
            }
        }
        return ['patient_ok' => $documentOk, 'organization' => $document['organization'], 'document_date' => $document['document_date'],
            'groups' => $document['groups'], 'counts' => $counts];
    }

    /**
     * Create the selected items in the chart. The whole request is refused,
     * with nothing created, when the document or any selected item is not
     * the PAIO patient's, or when a selected id is unknown.
     *
     * @param array{pid: int, system: string, value: string} $patient     From DocumentPatients::find().
     * @param string                                         $documentId  Mediator retrieval id.
     * @param array                                          $bundle      Retrieved document Bundle.
     * @param list<string>                                   $selectedIds resource_id values ticked by the clinician.
     * @param array{user_id: int, username: string, groupname: string} $actor Logged-in user.
     * @return array{created: list<array{resource_id: string, list_id: int, list_type: string, title: string}>,
     *               skipped: list<string>, failed: list<string>}
     *         skipped: already imported; failed: creation error, logged, claim released.
     * @throws ImportIpsException On a refusal (see above).
     * @throws \InvalidArgumentException When pid is missing.
     * @throws \UnexpectedValueException When the Bundle has no Composition.
     * @throws \RuntimeException When the import table cannot be read.
     */
    public function import(array $patient, string $documentId, array $bundle, array $selectedIds, array $actor): array
    {
        $pid = self::pid($patient);
        $document = $this->extractor->extract($bundle);
        $selected = self::selection($selectedIds, $document['items']);
        if (!self::belongsTo($document['patient_identifiers'], $patient)) {
            throw new ImportIpsException(ImportIpsException::PATIENT_MISMATCH, 'Document patient does not match the chart');
        }
        foreach ($selected as $item) {
            if (!self::belongsTo($item['patient_identifiers'], $patient)) {
                throw new ImportIpsException(ImportIpsException::PATIENT_MISMATCH, 'Item ' . $item['resource_type'] . ' belongs to another patient');
            }
        }
        $imported = $this->imports->imported($pid, $documentId);
        $result = ['created' => [], 'skipped' => [], 'failed' => []];
        $vitals = array_filter($selected, static fn(array $item): bool => $item['list_type'] === VitalSignsMap::LIST_TYPE);
        foreach (array_diff_key($selected, $vitals) as $id => $item) {
            if (isset($imported[$id])) {
                $result['skipped'][] = $id;
                continue;
            }
            $created = $this->importOne($pid, $documentId, $item, $document, $actor);
            if ($created === null) {
                $result['skipped'][] = $id;
            } elseif ($created === 0) {
                $result['failed'][] = $id;
            } else {
                $result['created'][] = ['resource_id' => $id, 'list_id' => $created, 'list_type' => $item['list_type'], 'title' => $item['title']];
            }
        }
        return $vitals === [] ? $result : $this->importVitals($pid, $documentId, $vitals, $document, $actor, $imported, $result);
    }

    /**
     * Note on the encounter and the vitals form naming the source facility and the document date.
     *
     * @param array $document organization and document_date of the IPS.
     * @return string Translated text.
     */
    public static function vitalsNote(array $document): string
    {
        $organization = $document['organization'] !== '' ? $document['organization'] : xl('unknown organization');
        $date = substr((string)$document['document_date'], 0, 10);
        return sprintf(xl('Received through the national network: IPS of %s, document date %s.'), $organization, $date !== '' ? $date : '-');
    }

    /**
     * Selected vital signs, grouped by measurement time: one vitals form per time.
     *
     * @return array{created: list<array>, skipped: list<string>, failed: list<string>} $result with the vital signs added.
     */
    private function importVitals(int $pid, string $documentId, array $items, array $document, array $actor, array $imported, array $result): array
    {
        $byTime = [];
        foreach ($items as $id => $item) {
            if (isset($imported[$id])) {
                $result['skipped'][] = $id;
            } elseif ($item['problem'] !== '' || $this->vitals === null) {
                $result['failed'][] = $id;
            } else {
                $byTime[$item['effective']][$id] = $item;
            }
        }
        $encounter = null;
        foreach ($byTime as $time => $group) {
            [$result, $encounter] = $this->importVitalsAt($pid, $documentId, (string)$time, $group, $document, $actor, $result, $encounter);
        }
        return $result;
    }

    /**
     * Claim the vital signs of one time, then create the encounter (first time only) and the vitals form.
     * A failure releases the claims of that time, so they can be tried again.
     *
     * @return array{0: array, 1: ?int} Updated result and the encounter used.
     */
    private function importVitalsAt(int $pid, string $documentId, string $time, array $group, array $document, array $actor, array $result, ?int $encounter): array
    {
        $claims = [];
        $values = [];
        foreach ($group as $id => $item) {
            $claim = $this->imports->claim($pid, $documentId, $item, (int)($actor['user_id'] ?? 0));
            if ($claim <= 0) {
                $result['skipped'][] = $id;
                continue;
            }
            $claims[$id] = $claim;
            $values += $item['vitals'];
        }
        if ($claims === []) {
            return [$result, $encounter];
        }
        $note = self::vitalsNote($document);
        try {
            $encounter = $encounter ?? $this->vitals->encounterFor($pid, $documentId) ?? $this->vitals->createEncounter($pid, $time, $note, $actor);
            $formId = $this->vitals->createVitals($pid, $encounter, $time, $values, $note, $actor);
        } catch (\Throwable $e) {
            error_log('[PAIO DOR] ips_import vitals: ' . $e->getMessage());
            foreach ($claims as $id => $claim) {
                $this->imports->release($claim);
                $result['failed'][] = $id;
            }
            return [$result, $encounter];
        }
        foreach ($claims as $id => $claim) {
            $this->imports->complete($claim, $formId, VitalSignsMap::LIST_TYPE);
            $result['created'][] = ['resource_id' => $id, 'list_id' => $formId, 'list_type' => VitalSignsMap::LIST_TYPE, 'title' => $group[$id]['title']];
        }
        return [$result, $encounter];
    }

    /**
     * The lists row for one item.
     *
     * @param int   $pid      patient_data.pid.
     * @param array $item     From IpsItemExtractor.
     * @param array $document organization and document_date of the IPS.
     * @param array $actor    username and groupname.
     * @return array Columns for ChartIssueStore::create(). Columns without a value are left out, so the
     *               table default applies (lists.verification is NOT NULL with default '').
     */
    public static function issueRecord(int $pid, array $item, array $document, array $actor): array
    {
        $code = self::VERIFICATION_PARENT[$item['verification']] ?? $item['verification'];
        $verification = in_array($code, self::VERIFICATION_CODES, true) ? $code : null;
        $record = [
            'pid' => $pid,
            'type' => $item['list_type'],
            'title' => $item['title'],
            'diagnosis' => $item['code_value'],
            'begdate' => $item['begdate'] !== '' ? $item['begdate'] . ' 00:00:00' : null,
            'enddate' => $item['enddate'] !== '' ? $item['enddate'] . ' 00:00:00' : null,
            'comments' => self::comment($item, $document),
            'verification' => $verification,
            'severity_al' => $item['list_type'] === 'allergy' ? (self::SEVERITY[$item['severity']] ?? null) : null,
            'user' => (string)($actor['username'] ?? ''),
            'groupname' => (string)($actor['groupname'] ?? ''),
        ];
        return array_filter($record, static fn(mixed $value): bool => $value !== null);
    }

    /**
     * Note on the chart row naming the source facility and the document date (D5).
     *
     * @param array $item     From IpsItemExtractor.
     * @param array $document organization and document_date of the IPS.
     * @return string Translated text, at most 1000 characters.
     */
    public static function comment(array $item, array $document): string
    {
        $organization = $document['organization'] !== '' ? $document['organization'] : xl('unknown organization');
        $date = substr((string)$document['document_date'], 0, 10);
        $parts = [sprintf(xl('Imported from the IPS of %s, document date %s.'), $organization, $date !== '' ? $date : '-')];
        if ($item['code'] !== '' && $item['code_value'] === '') {
            $parts[] = sprintf(xl('Code in the document: %s (%s).'), $item['code'], $item['code_system'] !== '' ? $item['code_system'] : '-');
        }
        if ($item['status_label'] !== '') {
            $parts[] = sprintf(xl('Status in the document: %s.'), $item['status_label']);
        }
        if (isset(self::VERIFICATION_PARENT[$item['verification']])) {
            $parts[] = sprintf(xl('Verification status in the document: %s.'), T::codeLabel($item['verification']));
        }
        if ($item['details'] !== '') {
            $parts[] = $item['details'];
        }
        return mb_substr(implode(' ', $parts), 0, 1000);
    }

    /**
     * True when one identifier of the document Patient has the chart's system and value.
     *
     * @param list<array{system: string, value: string}>   $identifiers From IpsItemExtractor.
     * @param array{system: string, value: string}           $patient     Chart identifier.
     */
    public static function belongsTo(array $identifiers, array $patient): bool
    {
        $value = MpiSearchService::normaliseIdentifier((string)($patient['value'] ?? ''));
        $system = trim((string)($patient['system'] ?? ''));
        if ($value === null || $system === '') {
            return false;
        }
        foreach ($identifiers as $identifier) {
            if (trim($identifier['system']) === $system && MpiSearchService::normaliseIdentifier($identifier['value']) === $value) {
                return true;
            }
        }
        return false;
    }

    /** @return int|null lists.id; null when already claimed; 0 when the creation failed (logged). */
    private function importOne(int $pid, string $documentId, array $item, array $document, array $actor): ?int
    {
        $claim = $this->imports->claim($pid, $documentId, $item, (int)($actor['user_id'] ?? 0));
        if ($claim <= 0) {
            return null;
        }
        try {
            $listId = $this->chart->create(self::issueRecord($pid, $item, $document, $actor));
            $this->imports->complete($claim, $listId, $item['list_type']);
            return $listId;
        } catch (\Throwable $e) {
            error_log('[PAIO DOR] ips_import ' . $item['resource_type'] . ': ' . $e->getMessage());
            if (!isset($listId)) {
                $this->imports->release($claim);
                return 0;
            }
            // The chart row exists; the claim stays so the item is not imported again.
            return $listId;
        }
    }

    /**
     * @param list<mixed>          $selectedIds Posted ids.
     * @param array<string, array> $items       Items by resource_id.
     * @return array<string, array> Selected items by resource_id.
     * @throws ImportIpsException NOTHING_SELECTED or UNKNOWN_ITEM.
     */
    private static function selection(array $selectedIds, array $items): array
    {
        $selected = [];
        foreach (array_slice($selectedIds, 0, self::MAX_SELECTED) as $id) {
            if (!is_string($id) || !isset($items[$id])) {
                throw new ImportIpsException(ImportIpsException::UNKNOWN_ITEM, 'Selected item not in the document');
            }
            $selected[$id] = $items[$id];
        }
        if ($selected === []) {
            throw new ImportIpsException(ImportIpsException::NOTHING_SELECTED, 'No item selected');
        }
        return $selected;
    }

    private static function pid(array $patient): int
    {
        $pid = (int)($patient['pid'] ?? 0);
        if ($pid <= 0) {
            throw new \InvalidArgumentException('pid is required');
        }
        return $pid;
    }
}
