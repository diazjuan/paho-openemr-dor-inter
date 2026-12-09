<?php

/**
 * ChartIssueStore kept in memory, so the IPS import is tested without the
 * OpenEMR lists table. Set $failTitle to make create() fail for one title.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartIssueStore;

final class MemoryChartIssueStore extends ChartIssueStore
{
    /** @var array<int, array> lists.id => record */
    public array $rows = [];
    public string $failTitle = '';
    private int $nextId = 500;

    public function existing(int $pid): array
    {
        $rows = [];
        foreach ($this->rows as $id => $row) {
            if ((int)$row['pid'] === $pid) {
                $rows[] = ['id' => $id, 'type' => $row['type'], 'title' => $row['title'], 'diagnosis' => (string)($row['diagnosis'] ?? '')];
            }
        }
        return $rows;
    }

    public function create(array $record): int
    {
        if ($record['title'] === $this->failTitle) {
            throw new \RuntimeException('Chart issue not created');
        }
        $id = $this->nextId++;
        $this->rows[$id] = $record;
        return $id;
    }
}
