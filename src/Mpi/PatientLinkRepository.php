<?php

/**
 * Database access for paio_dor_patient_link and the PAIO lookups the MPI
 * search needs. Bound parameters only; column names come from constants.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

class PatientLinkRepository
{
    public const TABLE = 'paio_dor_patient_link';

    /** patient_data columns that may hold the cédula (setting patient_cedula_field). */
    public const CEDULA_FIELDS = ['ss', 'pubpid'];

    /** Setting value meaning "keep the identifier only in the link table". */
    public const FIELD_MODULE_ONLY = 'module';

    /** Columns written by insert(), in order. */
    public const FIELDS = ['pid', 'identifier_system', 'identifier_value', 'identifier_type', 'mpi_patient_id', 'second_surname', 'imported_by'];

    /**
     * @param string $system Identifier system.
     * @param string $value  Identifier value.
     * @return array|null The link row, null when none.
     */
    public function findByIdentifier(string $system, string $value): ?array
    {
        if ($system === '' || $value === '') {
            return null;
        }
        $row = sqlQuery('SELECT * FROM ' . self::TABLE . ' WHERE identifier_system = ? AND identifier_value = ?', [$system, $value]);
        return is_array($row) && !empty($row['pid']) ? $row : null;
    }

    /**
     * @param string $mpiId MPI Patient.id.
     * @return array|null The oldest link row for that MPI id, null when none.
     */
    public function findByMpiId(string $mpiId): ?array
    {
        if ($mpiId === '') {
            return null;
        }
        $row = sqlQuery('SELECT * FROM ' . self::TABLE . ' WHERE mpi_patient_id = ? ORDER BY id LIMIT 1', [$mpiId]);
        return is_array($row) && !empty($row['pid']) ? $row : null;
    }

    /**
     * @param int $pid patient_data.pid.
     * @return array|null The link row of that chart, null when none.
     */
    public function findByPid(int $pid): ?array
    {
        if ($pid <= 0) {
            return null;
        }
        $row = sqlQuery('SELECT * FROM ' . self::TABLE . ' WHERE pid = ?', [$pid]);
        return is_array($row) && !empty($row['pid']) ? $row : null;
    }

    /**
     * Charts created by hand that already hold the identifier in the configured field.
     *
     * @param string $field One of CEDULA_FIELDS; FIELD_MODULE_ONLY returns null.
     * @param string $value Identifier value.
     * @return int|null Lowest matching pid, null when none.
     * @throws \InvalidArgumentException For a field outside the allowlist.
     */
    public function findPidByField(string $field, string $value): ?int
    {
        if ($field === self::FIELD_MODULE_ONLY || $value === '') {
            return null;
        }
        if (!in_array($field, self::CEDULA_FIELDS, true)) {
            throw new \InvalidArgumentException('Unsupported cédula field');
        }
        $row = sqlQuery('SELECT MIN(pid) AS pid FROM patient_data WHERE `' . $field . '` = ?', [$value]);
        $pid = is_array($row) ? (int)($row['pid'] ?? 0) : 0;
        return $pid > 0 ? $pid : null;
    }

    /**
     * @param array $link Values for FIELDS; pid, identifier_system and identifier_value required.
     * @return int New row id.
     * @throws \InvalidArgumentException When a required value is missing.
     * @throws \RuntimeException         When the insert fails (for example a unique key).
     */
    public function insert(array $link): int
    {
        if ((int)($link['pid'] ?? 0) <= 0 || ($link['identifier_system'] ?? '') === '' || ($link['identifier_value'] ?? '') === '') {
            throw new \InvalidArgumentException('pid, identifier_system and identifier_value are required');
        }
        $values = [];
        foreach (self::FIELDS as $field) {
            $value = $link[$field] ?? null;
            $values[] = ($value === '' ? null : $value);
        }
        $placeholders = implode(', ', array_fill(0, count(self::FIELDS), '?'));
        $id = (int)sqlInsert('INSERT INTO ' . self::TABLE . ' (' . implode(', ', self::FIELDS) . ') VALUES (' . $placeholders . ')', $values);
        if ($id <= 0) {
            throw new \RuntimeException('Patient link insert failed');
        }
        return $id;
    }
}
