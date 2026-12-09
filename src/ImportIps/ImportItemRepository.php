<?php

/**
 * paio_dor_import_item: which items of a received IPS are already in the chart.
 *
 * An item is claimed (row inserted with list_id NULL) before its chart row is
 * created. The unique key (pid, document_id, resource_id) makes the claim
 * fail for an item imported before or being imported by a parallel request,
 * so an item can never reach the chart twice. A failed creation releases its
 * claim.
 *
 * Not final: tests replace it with an in-memory repository.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps;

use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Common\Database\SqlQueryException;

class ImportItemRepository
{
    public const TABLE = 'paio_dor_import_item';

    /** Rows read for one document; an IPS lists far fewer items. */
    public const MAX_ROWS = 2000;

    /**
     * @param int    $pid        patient_data.pid.
     * @param string $documentId Mediator retrieval id.
     * @return array<string, array{list_id: ?int, list_type: ?string, created_at: string}> resource_id => row.
     * @throws \RuntimeException When the query fails.
     */
    public function imported(int $pid, string $documentId): array
    {
        $result = sqlStatement(
            'SELECT resource_id, list_id, list_type, created_at FROM ' . self::TABLE . ' WHERE pid = ? AND document_id = ? LIMIT ' . self::MAX_ROWS,
            [$pid, $documentId]
        );
        if ($result === false) {
            throw new \RuntimeException('Imported items not read');
        }
        $rows = [];
        while (($row = sqlFetchArray($result)) && count($rows) < self::MAX_ROWS) {
            $rows[(string)$row['resource_id']] = [
                'list_id' => $row['list_id'] === null ? null : (int)$row['list_id'],
                'list_type' => $row['list_type'] === null ? null : (string)$row['list_type'],
                'created_at' => (string)$row['created_at'],
            ];
        }
        return $rows;
    }

    /**
     * Reserve an item for import.
     *
     * A plain INSERT whose duplicate-key error means "already claimed". INSERT
     * IGNORE is not used: with the OpenEMR SQL audit on, the id returned for an
     * ignored insert can be the audit log row id, not 0.
     *
     * @param int    $pid          patient_data.pid.
     * @param string $documentId   Mediator retrieval id.
     * @param array  $item         From IpsItemExtractor (resource_id, resource_type, code_value).
     * @param int    $userId       users.id of the clinician.
     * @return int Claim row id; 0 when the item is already claimed (imported before).
     * @throws \RuntimeException When the insert fails for another reason.
     */
    public function claim(int $pid, string $documentId, array $item, int $userId): int
    {
        $sql = 'INSERT INTO ' . self::TABLE . ' (pid, document_id, resource_id, resource_type, source_code, user_id, created_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, NOW())';
        $code = (string)($item['code_value'] ?? '');
        try {
            $id = (int)QueryUtils::sqlInsert($sql, [$pid, $documentId, (string)$item['resource_id'], (string)$item['resource_type'],
                $code === '' ? null : $code, $userId > 0 ? $userId : null]);
        } catch (SqlQueryException $e) {
            if (str_contains($e->sqlError, 'Duplicate entry')) {
                return 0;
            }
            throw new \RuntimeException('Import claim not written: ' . $e->sqlError, 0, $e);
        }
        if ($id <= 0) {
            throw new \RuntimeException('Import claim without id');
        }
        return $id;
    }

    /**
     * @param int    $claimId  Row id from claim().
     * @param int    $listId   lists.id created for the item.
     * @param string $listType lists.type.
     * @throws \RuntimeException When the row is not updated.
     */
    public function complete(int $claimId, int $listId, string $listType): void
    {
        if (sqlStatement('UPDATE ' . self::TABLE . ' SET list_id = ?, list_type = ? WHERE id = ?', [$listId, $listType, $claimId]) === false) {
            throw new \RuntimeException('Imported item not updated');
        }
    }

    /**
     * Drop a claim whose chart row could not be created, so the item can be tried again.
     *
     * @param int $claimId Row id from claim().
     * @throws \RuntimeException When the row is not deleted.
     */
    public function release(int $claimId): void
    {
        if (sqlStatement('DELETE FROM ' . self::TABLE . ' WHERE id = ? AND list_id IS NULL', [$claimId]) === false) {
            throw new \RuntimeException('Import claim not released');
        }
    }
}
