<?php

/**
 * ImportItemRepository kept in memory, with the same unique rule as the table
 * (pid, document_id, resource_id), so a second claim of an item returns 0.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ImportItemRepository;

final class MemoryImportItemRepository extends ImportItemRepository
{
    /** @var array<int, array> id => row */
    public array $rows = [];
    private int $nextId = 1;

    public function imported(int $pid, string $documentId): array
    {
        $found = [];
        foreach ($this->rows as $row) {
            if ($row['pid'] === $pid && $row['document_id'] === $documentId) {
                $found[$row['resource_id']] = ['list_id' => $row['list_id'], 'list_type' => $row['list_type'], 'created_at' => 'now'];
            }
        }
        return $found;
    }

    public function claim(int $pid, string $documentId, array $item, int $userId): int
    {
        foreach ($this->rows as $row) {
            if ($row['pid'] === $pid && $row['document_id'] === $documentId && $row['resource_id'] === $item['resource_id']) {
                return 0;
            }
        }
        $id = $this->nextId++;
        $this->rows[$id] = ['pid' => $pid, 'document_id' => $documentId, 'resource_id' => $item['resource_id'],
            'resource_type' => $item['resource_type'], 'source_code' => $item['code_value'] ?: null,
            'list_id' => null, 'list_type' => null, 'user_id' => $userId];
        return $id;
    }

    public function complete(int $claimId, int $listId, string $listType): void
    {
        $this->rows[$claimId]['list_id'] = $listId;
        $this->rows[$claimId]['list_type'] = $listType;
    }

    public function release(int $claimId): void
    {
        unset($this->rows[$claimId]);
    }
}
