<?php

/**
 * ChartVitalsStore kept in memory, so the import of vital signs is tested
 * without OpenEMR encounters and vitals forms. Set $failVitals to make
 * createVitals() fail.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartVitalsStore;

final class MemoryChartVitalsStore extends ChartVitalsStore
{
    /** @var array<int, array> encounter => pid, date, reason */
    public array $encounters = [];
    /** @var array<int, array> form_vitals.id => pid, encounter, date, values, note */
    public array $forms = [];
    /** @var array<string, int> "pid|document" => encounter, what encounterFor() finds after a completed import */
    public array $byDocument = [];
    public bool $failVitals = false;
    private int $nextEncounter = 900;
    private int $nextForm = 700;

    public function __construct()
    {
        parent::__construct('office_visit', 'AMB');
    }

    public function encounterFor(int $pid, string $documentId): ?int
    {
        return $this->byDocument[$pid . '|' . $documentId] ?? null;
    }

    public function createEncounter(int $pid, string $date, string $reason, array $actor): int
    {
        $encounter = $this->nextEncounter++;
        $this->encounters[$encounter] = ['pid' => $pid, 'date' => $date, 'reason' => $reason, 'user' => $actor['username']];
        return $encounter;
    }

    public function createVitals(int $pid, int $encounter, string $date, array $values, string $note, array $actor): int
    {
        if ($this->failVitals) {
            throw new \RuntimeException('Vitals form not created');
        }
        $id = $this->nextForm++;
        $this->forms[$id] = ['pid' => $pid, 'encounter' => $encounter, 'date' => $date, 'values' => $values, 'note' => $note];
        return $id;
    }
}
