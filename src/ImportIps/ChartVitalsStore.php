<?php

/**
 * Writes received vital signs into the chart (issue 23): one encounter per
 * received document, one vitals form per measurement time. Creation goes
 * through OpenEMR's EncounterService and VitalsService, the calls the core
 * encounter and vitals forms make, so no core file is touched.
 *
 * Not final: tests replace it with an in-memory store.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

use OpenEMR\Common\Uuid\UuidRegistry;
use OpenEMR\Services\EncounterService;
use OpenEMR\Services\VitalsService;

class ChartVitalsStore
{
    /** form_encounter.external_id of the encounters this import creates (column is VARCHAR(20)). */
    public const ENCOUNTER_MARKER = 'PAIODOR-RECV';

    /** form_vitals.note is VARCHAR(255). */
    public const MAX_NOTE = 255;

    private string $category;
    private string $classCode;

    /**
     * @param string $category  openemr_postcalendar_categories.pc_constant_id (setting ips_import_vitals_category).
     * @param string $classCode _ActEncounterCode option (setting ips_import_vitals_class).
     * @throws \InvalidArgumentException When either is empty.
     */
    public function __construct(string $category, string $classCode)
    {
        if (trim($category) === '' || trim($classCode) === '') {
            throw new \InvalidArgumentException('Encounter category and class are required');
        }
        $this->category = trim($category);
        $this->classCode = trim($classCode);
    }

    /**
     * Encounter that an earlier import of the same document created.
     *
     * @param int    $pid        patient_data.pid, positive.
     * @param string $documentId Mediator retrieval id.
     * @return int|null form_encounter.encounter; null when there is none.
     */
    public function encounterFor(int $pid, string $documentId): ?int
    {
        $row = sqlQuery(
            'SELECT f.encounter FROM ' . ImportItemRepository::TABLE . ' i'
            . " JOIN forms f ON f.formdir = 'vitals' AND f.form_id = i.list_id AND f.pid = i.pid AND f.deleted = 0"
            . ' WHERE i.pid = ? AND i.document_id = ? AND i.list_type = ? AND i.list_id IS NOT NULL ORDER BY i.id LIMIT 1',
            [$pid, $documentId, VitalSignsMap::LIST_TYPE]
        );
        // sqlQuery gives false for no row; a database error is raised by OpenEMR itself.
        return is_array($row) && !empty($row['encounter']) ? (int)$row['encounter'] : null;
    }

    /**
     * Create the encounter that holds the vitals of one received document.
     *
     * @param int    $pid    patient_data.pid, positive.
     * @param string $date   Encounter date, Y-m-d H:i:s.
     * @param string $reason Encounter reason (source organization and document date).
     * @param array{user_id: int, username: string, groupname: string} $actor Logged-in user.
     * @return int form_encounter.encounter.
     * @throws \RuntimeException When the patient, the category or the user is unknown, or the core service fails.
     */
    public function createEncounter(int $pid, string $date, string $reason, array $actor): int
    {
        $patient = sqlQuery('SELECT uuid FROM patient_data WHERE pid = ?', [$pid]);
        $category = sqlQuery('SELECT pc_catid FROM openemr_postcalendar_categories WHERE pc_constant_id = ?', [$this->category]);
        $user = sqlQuery('SELECT id, facility_id, authorized FROM users WHERE id = ?', [(int)($actor['user_id'] ?? 0)]);
        if (!is_array($patient) || empty($patient['uuid']) || !is_array($category) || !is_array($user)) {
            throw new \RuntimeException('Patient, encounter category or user not found');
        }
        $result = (new EncounterService())->insertEncounter(UuidRegistry::uuidToString($patient['uuid']), [
            'date' => $date, 'reason' => $reason, 'pc_catid' => (int)$category['pc_catid'], 'class_code' => $this->classCode,
            'facility_id' => (int)$user['facility_id'], 'billing_facility' => (int)$user['facility_id'],
            'provider_id' => (int)$user['authorized'] === 1 ? (int)$user['id'] : 0,
            'external_id' => self::ENCOUNTER_MARKER, 'sensitivity' => 'normal',
            'user' => (string)($actor['username'] ?? ''), 'group' => (string)($actor['groupname'] ?? ''),
        ]);
        $encounter = $result->hasErrors() ? 0 : (int)($result->getFirstDataResult()['encounter'] ?? 0);
        if ($encounter <= 0) {
            throw new \RuntimeException('Encounter not created: ' . json_encode([$result->getValidationMessages(), $result->getInternalErrors()]));
        }
        return $encounter;
    }

    /**
     * Create one vitals form in the encounter.
     *
     * @param int                  $pid       patient_data.pid, positive.
     * @param int                  $encounter form_encounter.encounter.
     * @param string               $date      Measurement time, Y-m-d H:i:s.
     * @param array<string, float> $values    form_vitals column => value in storage units (VitalSignsMap).
     * @param string               $note      Source note, cut to MAX_NOTE.
     * @param array{user_id: int, username: string, groupname: string} $actor Logged-in user.
     * @return int form_vitals.id.
     * @throws \InvalidArgumentException When there is no value or a column is not a vital sign.
     * @throws \RuntimeException When the core service returns no id.
     */
    public function createVitals(int $pid, int $encounter, string $date, array $values, string $note, array $actor): int
    {
        if ($values === [] || array_diff(array_keys($values), array_values(VitalSignsMap::CODES)) !== []) {
            throw new \InvalidArgumentException('Vital sign values are required');
        }
        $saved = (new VitalsService())->save($values + [
            'pid' => $pid, 'eid' => $encounter, 'date' => $date, 'activity' => 1, 'authorized' => 1,
            'user' => (string)($actor['username'] ?? ''), 'groupname' => (string)($actor['groupname'] ?? ''),
            'note' => mb_substr($note, 0, self::MAX_NOTE),
        ]);
        $id = (int)($saved['id'] ?? 0);
        if ($id <= 0) {
            throw new \RuntimeException('Vitals form not created');
        }
        return $id;
    }
}
