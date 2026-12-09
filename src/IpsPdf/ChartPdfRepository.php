<?php

/**
 * Reads the patient's PDFs from OpenEMR Documents (D3a). Rows come from the
 * core documents table; the bytes come from the core Document class, so
 * storage method, encryption and category ACL stay those of the
 * installation. Read only: nothing is written to core tables.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf;

final class ChartPdfRepository implements ChartPdfSource
{
    public const MIME_PDF = 'application/pdf';

    /** Rows read per list call; the picker shows the newest only. */
    public const MAX_LIST = 100;

    private const COLUMNS = 'id, name, size, date';

    /**
     * {@inheritDoc}
     *
     * Rows the user may not open (category ACL) are left out. A failing query
     * is logged and returns an empty list, so the publish screen still works.
     */
    public function listPdfs(int $pid, int $limit): array
    {
        if ($pid <= 0) {
            return [];
        }
        $limit = max(1, min($limit, self::MAX_LIST));
        $rows = [];
        try {
            $result = sqlStatement(
                'SELECT ' . self::COLUMNS . ' FROM documents WHERE foreign_id = ? AND mimetype = ? AND deleted = 0'
                . ' ORDER BY date DESC, id DESC LIMIT ' . $limit,
                [$pid, self::MIME_PDF]
            );
            for ($i = 0; $i < $limit && ($row = sqlFetchArray($result)); $i++) {
                if ($this->canOpen((int)$row['id'])) {
                    $rows[] = self::shape($row);
                }
            }
        } catch (\Throwable $e) {
            error_log('[PAIO DOR] Chart PDF list failed: ' . $e->getMessage());
            return [];
        }
        return $rows;
    }

    /** {@inheritDoc} */
    public function find(int $pid, int $documentId): ?array
    {
        if ($pid <= 0 || $documentId <= 0) {
            return null;
        }
        $row = sqlQuery(
            'SELECT ' . self::COLUMNS . ' FROM documents WHERE id = ? AND foreign_id = ? AND mimetype = ? AND deleted = 0',
            [$documentId, $pid, self::MIME_PDF]
        );
        if (!is_array($row) || !isset($row['id']) || !$this->canOpen($documentId)) {
            return null;
        }
        return self::shape($row);
    }

    /** {@inheritDoc} */
    public function bytes(int $documentId): string
    {
        if (!class_exists(\Document::class)) {
            throw new \RuntimeException('OpenEMR document service not loaded');
        }
        try {
            $data = (new \Document($documentId))->get_data();
        } catch (\Throwable $e) {
            throw new \RuntimeException('Document ' . $documentId . ' not readable: ' . $e->getMessage(), 0, $e);
        }
        if (!is_string($data) || $data === '') {
            throw new \RuntimeException('Document ' . $documentId . ' is empty or not readable');
        }
        return $data;
    }

    /** Category ACL of the core Documents screen. */
    private function canOpen(int $documentId): bool
    {
        if (!class_exists(\Document::class)) {
            return false;
        }
        return (new \Document($documentId))->can_access();
    }

    private static function shape(array $row): array
    {
        return [
            'id' => (int)$row['id'],
            'name' => (string)($row['name'] ?? ''),
            'date' => substr((string)($row['date'] ?? ''), 0, 16),
            'size' => max(0, (int)($row['size'] ?? 0)),
        ];
    }
}
