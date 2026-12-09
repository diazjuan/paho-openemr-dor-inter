<?php

/**
 * DocumentSeenRepository kept in memory, so the network documents service is
 * tested without a database.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentSeenRepository;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NetworkDocument;

final class MemoryDocumentSeenRepository extends DocumentSeenRepository
{
    /** @var array<string, array> "pid|documentId" => row */
    public array $rows = [];

    public function record(int $pid, NetworkDocument $document): void
    {
        if ($pid <= 0 || $document->documentId === '') {
            throw new \InvalidArgumentException('pid and documentId are required');
        }
        $key = $pid . '|' . $document->documentId;
        $old = $this->rows[$key] ?? ['bundle_id' => null, 'issuing_org' => null, 'first_seen_at' => 'first'];
        $this->rows[$key] = [
            'id' => count($this->rows) + 1, 'pid' => $pid, 'document_id' => $document->documentId,
            'index_id' => $document->indexId, 'bundle_id' => $old['bundle_id'], 'type_code' => $document->typeCode,
            'status' => $document->status, 'issuing_org' => $document->organization !== '' ? $document->organization : $old['issuing_org'],
            'document_date' => self::serverTime($document->date), 'first_seen_at' => $old['first_seen_at'],
        ];
    }

    public function rememberRetrieved(int $pid, string $documentId, string $bundleId, string $organization): void
    {
        $key = $pid . '|' . $documentId;
        if (!isset($this->rows[$key])) {
            return;
        }
        if ($bundleId !== '') {
            $this->rows[$key]['bundle_id'] = $bundleId;
        }
        if ($organization !== '') {
            $this->rows[$key]['issuing_org'] = $organization;
        }
    }

    public function find(int $pid, string $documentId): ?array
    {
        return $this->rows[$pid . '|' . $documentId] ?? null;
    }

    public function organizations(int $pid): array
    {
        $map = [];
        foreach ($this->rows as $row) {
            if ($row['pid'] === $pid && (string)$row['issuing_org'] !== '') {
                $map[$row['document_id']] = (string)$row['issuing_org'];
            }
        }
        return $map;
    }
}
