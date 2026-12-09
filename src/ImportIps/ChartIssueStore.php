<?php

/**
 * Reads and creates the chart's problems, allergies and medications (OpenEMR
 * lists) for the IPS import. Creation goes through OpenEMR's own
 * PatientIssuesService::createIssue, the same call the core issue form makes,
 * so the core save events fire and no core file is touched.
 *
 * Not final: tests replace it with an in-memory store.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

use OpenEMR\Services\PatientIssuesService;

class ChartIssueStore
{
    /** Rows read for the equivalence check; a chart with more issues than this is compared on the newest ones. */
    public const MAX_ROWS = 2000;

    /**
     * Active rows (activity = 1) of the three importable types.
     *
     * @param int $pid patient_data.pid.
     * @return list<array{id: int, type: string, title: string, diagnosis: string}>
     * @throws \InvalidArgumentException When $pid is not positive.
     * @throws \RuntimeException When the query fails.
     */
    public function existing(int $pid): array
    {
        if ($pid <= 0) {
            throw new \InvalidArgumentException('pid is required');
        }
        $result = sqlStatement(
            "SELECT id, type, title, diagnosis FROM lists WHERE pid = ? AND activity = 1"
            . " AND type IN ('medical_problem', 'allergy', 'medication') ORDER BY id DESC LIMIT " . self::MAX_ROWS,
            [$pid]
        );
        if ($result === false) {
            throw new \RuntimeException('Chart issues not read');
        }
        $rows = [];
        while (($row = sqlFetchArray($result)) && count($rows) < self::MAX_ROWS) {
            $rows[] = ['id' => (int)$row['id'], 'type' => (string)$row['type'], 'title' => (string)$row['title'], 'diagnosis' => (string)($row['diagnosis'] ?? '')];
        }
        return $rows;
    }

    /**
     * @param array $record lists columns: pid, type, title, diagnosis, begdate, enddate, comments,
     *                      verification, severity_al, user, groupname.
     * @return int lists.id of the new row.
     * @throws \InvalidArgumentException When pid, type or title is missing (also thrown by the core service).
     * @throws \RuntimeException When the core service returns no id.
     */
    public function create(array $record): int
    {
        if ((int)($record['pid'] ?? 0) <= 0 || ($record['type'] ?? '') === '' || ($record['title'] ?? '') === '') {
            throw new \InvalidArgumentException('pid, type and title are required');
        }
        $record['date'] = date('Y-m-d H:i:s');
        $record['activity'] = 1;
        $saved = (new PatientIssuesService())->createIssue($record);
        $id = (int)($saved['id'] ?? 0);
        if ($id <= 0) {
            throw new \RuntimeException('Chart issue not created');
        }
        // Same bookkeeping as the core issue form (library/lists.inc.php), for reports that read lists_touch.
        if (function_exists('setListTouch')) {
            setListTouch((int)$record['pid'], (string)$record['type']);
        }
        return $id;
    }
}
