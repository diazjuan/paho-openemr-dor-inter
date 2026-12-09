<?php

/**
 * Decides whether an MPI patient already has a PAIO chart ("Abrir") or not
 * ("Importar"). Order: link by national identifier, link by MPI id, then a
 * chart created by hand holding the identifier in the configured field
 * (and in pubpid when the copy of issue 20 is on).
 * Identifiers of other systems never match (issue 03 risk note).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\CedulaColumns;

final class PatientMatcher
{
    public const ACTION_OPEN = 'open';
    public const ACTION_IMPORT = 'import';

    public const VIA_IDENTIFIER = 'identifier';
    public const VIA_MPI_ID = 'mpi_id';
    public const VIA_FIELD = 'field';

    private PatientLinkRepository $links;
    private CedulaColumns $columns;

    /**
     * @param PatientLinkRepository $links       Link table access.
     * @param string                $cedulaField Setting patient_cedula_field: ss, pubpid or module.
     * @param bool                  $copyPubpid  Setting patient_cedula_copy_pubpid: also look in pubpid (issue 20).
     * @throws \InvalidArgumentException For an unknown field value.
     */
    public function __construct(PatientLinkRepository $links, string $cedulaField, bool $copyPubpid = false)
    {
        $this->links = $links;
        $this->columns = new CedulaColumns($cedulaField, $copyPubpid);
    }

    /**
     * @param MpiPatient $patient Patient from the MPI.
     * @return array{action: string, pid: int, via: string} pid 0 and via '' for ACTION_IMPORT.
     */
    public function decide(MpiPatient $patient): array
    {
        if ($patient->hasNationalIdentifier()) {
            $link = $this->links->findByIdentifier($patient->identifierSystem, $patient->identifierValue);
            if ($link !== null) {
                return self::open((int)$link['pid'], self::VIA_IDENTIFIER);
            }
        }
        $link = $this->links->findByMpiId($patient->mpiId);
        if ($link !== null) {
            return self::open((int)$link['pid'], self::VIA_MPI_ID);
        }
        if (!$patient->hasNationalIdentifier()) {
            return ['action' => self::ACTION_IMPORT, 'pid' => 0, 'via' => ''];
        }
        foreach ($this->columns->columns() as $field) {
            $pid = $this->links->findPidByField($field, $patient->identifierValue);
            if ($pid !== null) {
                return self::open($pid, self::VIA_FIELD);
            }
        }
        return ['action' => self::ACTION_IMPORT, 'pid' => 0, 'via' => ''];
    }

    private static function open(int $pid, string $via): array
    {
        return ['action' => self::ACTION_OPEN, 'pid' => $pid, 'via' => $via];
    }
}
