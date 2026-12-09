<?php

/**
 * Database access for paio_dor_attachment (D2, D3b). The unique key on
 * (pid, document_id, kind) is the duplicate guard: a save first claims its
 * row, so two clicks at the same time cannot both write a file.
 * Bound parameters only.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

class AttachmentRepository
{
    public const TABLE = 'paio_dor_attachment';

    public const KIND_PDF = 'pdf';
    public const KIND_SUMMARY = 'summary';
    public const KINDS = [self::KIND_PDF, self::KIND_SUMMARY];

    /** Rows read per chart; matches the bound of DocumentSeenRepository. */
    public const MAX_ROWS = DocumentSeenRepository::MAX_ROWS * 2;

    /**
     * Reserve the (pid, document, kind) slot before any file is written.
     *
     * @param int    $pid        patient_data.pid.
     * @param string $documentId Mediator retrieval id.
     * @param string $kind       KIND_PDF or KIND_SUMMARY.
     * @param int    $userId     users.id of the clinician.
     * @return int|null New row id, null when the slot is already taken.
     * @throws \InvalidArgumentException On a missing pid, document id or unknown kind.
     * @throws \RuntimeException         When the insert fails for another reason.
     */
    public function claim(int $pid, string $documentId, string $kind, int $userId): ?int
    {
        self::requireKey($pid, $documentId, $kind);
        $inserted = sqlStatement(
            'INSERT IGNORE INTO ' . self::TABLE . ' (pid, document_id, kind, user_id) VALUES (?, ?, ?, ?)',
            [$pid, $documentId, $kind, $userId > 0 ? $userId : null]
        );
        if ($inserted === false) {
            throw new \RuntimeException('Attachment row not claimed');
        }
        // An ignored duplicate reports 0 rows; the insert id is not reliable then, so read it by key.
        $count = sqlQuery('SELECT ROW_COUNT() AS n');
        if ((int)($count['n'] ?? 0) !== 1) {
            return null;
        }
        $row = sqlQuery('SELECT id FROM ' . self::TABLE . ' WHERE pid = ? AND document_id = ? AND kind = ?', [$pid, $documentId, $kind]);
        return (int)($row['id'] ?? 0) > 0 ? (int)$row['id'] : null;
    }

    /**
     * Store the OpenEMR document written for a claimed row.
     *
     * @return void
     * @throws \RuntimeException When the statement fails.
     */
    public function complete(int $id, int $openemrDocumentId, int $categoryId, string $fileName): void
    {
        $sql = 'UPDATE ' . self::TABLE . ' SET openemr_document_id = ?, category_id = ?, file_name = ? WHERE id = ?';
        if (sqlStatement($sql, [$openemrDocumentId, $categoryId, mb_substr($fileName, 0, 255), $id]) === false) {
            throw new \RuntimeException('Attachment row not completed');
        }
    }

    /**
     * Free a claimed row whose save failed, so the user can try again.
     *
     * @return void
     * @throws \RuntimeException When the statement fails.
     */
    public function release(int $id): void
    {
        $sql = 'DELETE FROM ' . self::TABLE . ' WHERE id = ? AND openemr_document_id IS NULL';
        if (sqlStatement($sql, [$id]) === false) {
            throw new \RuntimeException('Attachment row not released');
        }
    }

    /**
     * @param int    $pid        patient_data.pid.
     * @param string $documentId Mediator retrieval id.
     * @param string $kind       KIND_PDF or KIND_SUMMARY.
     * @return array|null The row with user_name, null when not attached.
     */
    public function find(int $pid, string $documentId, string $kind): ?array
    {
        if ($pid <= 0 || $documentId === '' || !in_array($kind, self::KINDS, true)) {
            return null;
        }
        $row = sqlQuery(self::selectSql() . ' WHERE a.pid = ? AND a.document_id = ? AND a.kind = ?', [$pid, $documentId, $kind]);
        return is_array($row) && !empty($row['id']) ? $row : null;
    }

    /**
     * @param int $pid patient_data.pid.
     * @return array<string, list<array>> documentId => attachment rows, oldest first.
     */
    public function forPatient(int $pid): array
    {
        $map = [];
        if ($pid <= 0) {
            return $map;
        }
        $result = sqlStatement(self::selectSql() . ' WHERE a.pid = ? ORDER BY a.id LIMIT ' . self::MAX_ROWS, [$pid]);
        while ($result !== false && ($row = sqlFetchArray($result))) {
            $map[(string)$row['document_id']][] = $row;
        }
        return $map;
    }

    private static function selectSql(): string
    {
        return 'SELECT a.id, a.pid, a.document_id, a.kind, a.openemr_document_id, a.category_id, a.file_name, a.user_id, a.created_at,'
            . " TRIM(CONCAT(COALESCE(u.fname, ''), ' ', COALESCE(u.lname, ''))) AS user_name, u.username"
            . ' FROM ' . self::TABLE . ' a LEFT JOIN users u ON u.id = a.user_id';
    }

    private static function requireKey(int $pid, string $documentId, string $kind): void
    {
        if ($pid <= 0 || $documentId === '' || !in_array($kind, self::KINDS, true)) {
            throw new \InvalidArgumentException('pid, document id and a known kind are required');
        }
    }
}
