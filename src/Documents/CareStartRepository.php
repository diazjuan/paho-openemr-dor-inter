<?php

/**
 * Database access for paio_dor_care_start: when the current care of a chart
 * began. "Abrir" starts a care; a network document first listed at or after
 * that time is "Nuevo" (D2). Times come from the database clock, the same
 * clock that fills paio_dor_document_seen.first_seen_at.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

class CareStartRepository
{
    public const TABLE = 'paio_dor_care_start';

    /**
     * Start a new care now.
     *
     * @param int $pid    patient_data.pid.
     * @param int $userId users.id of the clinician.
     * @return string Start time, "Y-m-d H:i:s" database time.
     * @throws \InvalidArgumentException When pid is missing.
     * @throws \RuntimeException         When the statement fails.
     */
    public function start(int $pid, int $userId): string
    {
        if ($pid <= 0) {
            throw new \InvalidArgumentException('pid is required');
        }
        $now = $this->now();
        $sql = 'INSERT INTO ' . self::TABLE . ' (pid, started_at, user_id) VALUES (?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE started_at = VALUES(started_at), user_id = VALUES(user_id)';
        if (sqlStatement($sql, [$pid, $now, $userId > 0 ? $userId : null]) === false) {
            throw new \RuntimeException('Care start not written');
        }
        return $now;
    }

    /**
     * Boundary of the "Nuevo" marker: the start of the current care, or now
     * when the chart was never opened with Abrir (then only documents listed
     * for the first time in this request are new).
     *
     * @param int $pid patient_data.pid.
     * @return string "Y-m-d H:i:s" database time.
     */
    public function boundary(int $pid): string
    {
        $row = $pid > 0 ? sqlQuery('SELECT started_at FROM ' . self::TABLE . ' WHERE pid = ?', [$pid]) : null;
        $started = is_array($row) ? (string)($row['started_at'] ?? '') : '';
        return $started !== '' ? $started : $this->now();
    }

    /**
     * Documents first listed for the chart since the start of its current
     * care, read from the database only (no platform call).
     *
     * @param int $pid patient_data.pid.
     * @return int 0 when the chart was never opened with Abrir.
     */
    public function newCount(int $pid): int
    {
        if ($pid <= 0) {
            return 0;
        }
        $row = sqlQuery(
            'SELECT COUNT(*) AS n FROM ' . DocumentSeenRepository::TABLE . ' s JOIN ' . self::TABLE . ' c ON c.pid = s.pid'
            . ' WHERE s.pid = ? AND s.first_seen_at >= c.started_at',
            [$pid]
        );
        return is_array($row) ? (int)($row['n'] ?? 0) : 0;
    }

    /** @return string Database time, so it compares with first_seen_at written by NOW(). */
    public function now(): string
    {
        $row = sqlQuery('SELECT NOW() AS now');
        $now = is_array($row) ? (string)($row['now'] ?? '') : '';
        if ($now === '') {
            throw new \RuntimeException('Database time not read');
        }
        return $now;
    }
}
