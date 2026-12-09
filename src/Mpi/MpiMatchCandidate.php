<?php

/**
 * One candidate returned by the MPI $match operation.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

final class MpiMatchCandidate
{
    /**
     * @param MpiPatient $patient The candidate.
     * @param float|null $score   entry.search.score, 0 to 1; null when the MPI sends none.
     * @param string     $grade   match-grade extension code (certain, probable, possible, certainly-not) or ''.
     */
    public function __construct(
        public readonly MpiPatient $patient,
        public readonly ?float $score,
        public readonly string $grade
    ) {
    }
}
