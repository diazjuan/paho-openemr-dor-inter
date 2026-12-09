<?php

/**
 * In-memory ChartPdfSource for the issue 14 tests: rows per patient and the
 * bytes of each file. Records which ids were read, so a test can check that
 * a file over the stored size limit is never read. Test data only.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf\ChartPdfSource;

final class MemoryChartPdfSource implements ChartPdfSource
{
    /** @var array<int, array{pid: int, row: array, bytes: string}> */
    private array $files = [];
    /** @var list<int> */
    public array $read = [];

    /**
     * @param int    $pid   Owner.
     * @param int    $id    documents.id.
     * @param string $name  File name.
     * @param string $bytes Content.
     * @param int|null $size Stored size; null uses strlen($bytes).
     */
    public function add(int $pid, int $id, string $name, string $bytes, ?int $size = null): void
    {
        $row = ['id' => $id, 'name' => $name, 'date' => '2026-12-0' . ($id % 9 + 1) . ' 10:00', 'size' => $size ?? strlen($bytes)];
        $this->files[$id] = ['pid' => $pid, 'row' => $row, 'bytes' => $bytes];
    }

    public function listPdfs(int $pid, int $limit): array
    {
        $rows = [];
        foreach ($this->files as $file) {
            if ($file['pid'] === $pid && count($rows) < $limit) {
                $rows[] = $file['row'];
            }
        }
        return $rows;
    }

    public function find(int $pid, int $documentId): ?array
    {
        $file = $this->files[$documentId] ?? null;
        return $file !== null && $file['pid'] === $pid ? $file['row'] : null;
    }

    public function bytes(int $documentId): string
    {
        $this->read[] = $documentId;
        if (!isset($this->files[$documentId])) {
            throw new \RuntimeException('no such file');
        }
        return $this->files[$documentId]['bytes'];
    }
}
