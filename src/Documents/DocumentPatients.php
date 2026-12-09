<?php

/**
 * PAIO charts that can be used in "Documentos en la red": charts linked to
 * the MPI (paio_dor_patient_link), and any chart whose configured cédula
 * field holds a valid identifier when it is opened directly by pid.
 *
 * The national identifier (system and value) is the ITI-67 key, never the
 * MPI id (spec "Identifier Rules").
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiSearchService;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientLinkRepository;

class DocumentPatients
{
    /** Charts offered in the selector. */
    public const MAX_LIST = 300;

    private string $identifierSystem;
    private string $cedulaField;

    /**
     * @param string $identifierSystem Setting patient_identifier_system.
     * @param string $cedulaField      Setting patient_cedula_field: ss, pubpid or module.
     */
    public function __construct(string $identifierSystem, string $cedulaField)
    {
        $this->identifierSystem = trim($identifierSystem);
        $this->cedulaField = $cedulaField;
    }

    /**
     * @return list<array{pid: int, name: string, identifier: string}> Linked charts, by last name.
     */
    public function linked(): array
    {
        $rows = [];
        $sql = 'SELECT l.pid, l.identifier_value, p.fname, p.lname FROM ' . PatientLinkRepository::TABLE . ' l'
            . ' JOIN patient_data p ON p.pid = l.pid ORDER BY p.lname, p.fname, l.pid LIMIT ' . self::MAX_LIST;
        $result = sqlStatement($sql);
        while ($result !== false && ($row = sqlFetchArray($result)) && count($rows) < self::MAX_LIST) {
            $rows[] = [
                'pid' => (int)$row['pid'],
                'name' => trim($row['fname'] . ' ' . $row['lname']),
                'identifier' => (string)$row['identifier_value'],
            ];
        }
        return $rows;
    }

    /**
     * @param int $pid patient_data.pid.
     * @return array{pid: int, name: string, system: string, value: string, mpi_patient_id: string}|null
     *         Null when the chart does not exist or has no valid national identifier.
     */
    public function find(int $pid): ?array
    {
        if ($pid <= 0) {
            return null;
        }
        $patient = sqlQuery('SELECT pid, fname, lname, ss, pubpid FROM patient_data WHERE pid = ?', [$pid]);
        if (!is_array($patient) || empty($patient['pid'])) {
            return null;
        }
        $name = trim($patient['fname'] . ' ' . $patient['lname']);
        $link = (new PatientLinkRepository())->findByPid($pid);
        if ($link !== null) {
            return ['pid' => $pid, 'name' => $name, 'system' => (string)$link['identifier_system'],
                'value' => (string)$link['identifier_value'], 'mpi_patient_id' => (string)($link['mpi_patient_id'] ?? '')];
        }
        if (!in_array($this->cedulaField, PatientLinkRepository::CEDULA_FIELDS, true) || $this->identifierSystem === '') {
            return null;
        }
        $value = MpiSearchService::normaliseIdentifier((string)($patient[$this->cedulaField] ?? ''));
        if ($value === null) {
            return null;
        }
        return ['pid' => $pid, 'name' => $name, 'system' => $this->identifierSystem, 'value' => $value, 'mpi_patient_id' => ''];
    }
}
