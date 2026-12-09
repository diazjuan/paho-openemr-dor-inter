<?php

/**
 * Database access for the demographics compare: the chart columns it reads,
 * the second surname and last_compared_at in paio_dor_patient_link.
 * Bound parameters only; column names come from class constants.
 *
 * Not final so tests can replace it with an in-memory double.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Demographics;

use OpenEMR\Common\Uuid\UuidRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientLinkRepository;

class DemographicsRepository
{
    /**
     * @param int $pid patient_data.pid.
     * @return array|null DemographicsCompareService::PATIENT_COLUMNS plus pid, null when the chart does not exist.
     */
    public function patientRow(int $pid): ?array
    {
        if ($pid <= 0) {
            return null;
        }
        $columns = '`' . implode('`, `', DemographicsCompareService::PATIENT_COLUMNS) . '`';
        $row = sqlQuery('SELECT pid, ' . $columns . ' FROM patient_data WHERE pid = ?', [$pid]);
        return is_array($row) && !empty($row['pid']) ? $row : null;
    }

    /**
     * @param int          $pid     patient_data.pid.
     * @param list<string> $columns Cédula columns, each one of PatientLinkRepository::CEDULA_FIELDS.
     * @return array<string, string> Column => current value; empty when the chart or the columns are missing.
     * @throws \InvalidArgumentException For a column outside the allowlist.
     */
    public function cedulaRow(int $pid, array $columns): array
    {
        if ($pid <= 0 || $columns === []) {
            return [];
        }
        foreach ($columns as $column) {
            if (!in_array($column, PatientLinkRepository::CEDULA_FIELDS, true)) {
                throw new \InvalidArgumentException('Unsupported cédula field');
            }
        }
        $row = sqlQuery('SELECT `' . implode('`, `', $columns) . '` FROM patient_data WHERE pid = ?', [$pid]);
        return is_array($row) ? array_map('strval', $row) : [];
    }

    /**
     * @param int $pid patient_data.pid.
     * @return array|null The link row of the chart, null when it has none (chart created by hand).
     */
    public function link(int $pid): ?array
    {
        return (new PatientLinkRepository())->findByPid($pid);
    }

    /**
     * @param int $pid patient_data.pid.
     * @return string Patient UUID as text, needed by PatientService::update().
     * @throws \RuntimeException When the chart has no UUID.
     */
    public function patientUuid(int $pid): string
    {
        $row = sqlQuery('SELECT uuid FROM patient_data WHERE pid = ?', [$pid]);
        $bytes = is_array($row) ? (string)($row['uuid'] ?? '') : '';
        if (strlen($bytes) !== 16) {
            throw new \RuntimeException('Chart has no UUID');
        }
        return UuidRegistry::uuidToString($bytes);
    }

    /**
     * Record the time of a successful compare.
     *
     * @param int $pid patient_data.pid; a chart without link row is left as is.
     * @throws \RuntimeException When the statement fails.
     */
    public function touchCompared(int $pid): void
    {
        $ok = sqlStatement('UPDATE ' . PatientLinkRepository::TABLE . ' SET last_compared_at = NOW() WHERE pid = ?', [$pid]);
        if ($ok === false) {
            throw new \RuntimeException('last_compared_at update failed');
        }
    }

    /**
     * @param int    $pid   patient_data.pid with a link row.
     * @param string $value Second surname from the MPI (D12).
     * @throws \RuntimeException When the statement fails.
     */
    public function updateSecondSurname(int $pid, string $value): void
    {
        $ok = sqlStatement('UPDATE ' . PatientLinkRepository::TABLE . ' SET second_surname = ? WHERE pid = ?', [$value === '' ? null : $value, $pid]);
        if ($ok === false) {
            throw new \RuntimeException('Second surname update failed');
        }
    }
}
