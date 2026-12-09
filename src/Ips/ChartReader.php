<?php

/**
 * Reads the chart data of one patient for the IPS: patient_data, the module
 * link row (cédula, second surname), lists (problems, allergies, medications)
 * and prescriptions. Read only; bound parameters only. The mapping itself is
 * in ChartAssembler and MedicationMerger, which are tested without a database.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalChartReader;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientLinkRepository;

final class ChartReader
{
    /** Rows read per list type; a chart with more items is cut, the preview says so. */
    public const MAX_ROWS = 200;

    /** Patients listed by the selector search. */
    public const MAX_SEARCH = 25;

    private const PATIENT_COLUMNS = 'pid, fname, mname, lname, DOB, sex, street, city, state, postal_code, country_code, phone_cell, phone_home, email, ss, pubpid';
    private const LIST_COLUMNS = 'id, type, title, diagnosis, begdate, enddate, activity, verification, comments, severity_al, date';
    private const RX_COLUMNS = 'id, drug, active, start_date, end_date, dosage, drug_dosage_instructions, note';

    /**
     * @param int        $pid      patient_data.pid.
     * @param IpsOptions $options  Patient identifier and medication source settings.
     * @param \Closure   $atc      fn(?string $codeField, string $name): AtcLookupResult.
     * @param string     $today    Y-m-d.
     * @return array|null {pid, patient, problems, allergies, medications, truncated} plus the keys of the optional
     *                    sections that are on (OptionalChartReader); null when the patient does not exist.
     * @throws \InvalidArgumentException When $pid is not positive.
     */
    public function read(int $pid, IpsOptions $options, \Closure $atc, string $today): ?array
    {
        if ($pid <= 0) {
            throw new \InvalidArgumentException('pid must be positive');
        }
        $row = sqlQuery('SELECT ' . self::PATIENT_COLUMNS . ' FROM patient_data WHERE pid = ?', [$pid]);
        if (!is_array($row) || empty($row['pid'])) {
            return null;
        }
        $link = (new PatientLinkRepository())->findByPid($pid);
        $problems = $this->listRows($pid, 'medical_problem');
        $allergies = $this->listRows($pid, 'allergy');
        $listMeds = $this->listRows($pid, 'medication');
        $rx = $this->prescriptions($pid);
        $optional = (new OptionalChartReader())->read($pid, $options->optional, new \DateTimeZone(date_default_timezone_get()));
        return $optional + [
            'pid' => $pid,
            'patient' => ChartAssembler::patient($row, $link, $options),
            'problems' => ChartAssembler::problems($problems, $today),
            'allergies' => ChartAssembler::allergies($allergies, $today),
            'medications' => MedicationMerger::merge($listMeds, $rx, $options->medicationsSource, $atc, $today),
            'truncated' => max(count($problems), count($allergies), count($listMeds), count($rx)) >= self::MAX_ROWS,
        ];
    }

    /**
     * Patients for the selector, matched on name, cédula field or external id.
     *
     * @param string $query Text typed by the user; under 2 characters returns no row.
     * @return list<array{pid: int, name: string, dob: string, ss: string, pubpid: string}>
     */
    public function search(string $query): array
    {
        $query = trim($query);
        if (mb_strlen($query, 'UTF-8') < 2) {
            return [];
        }
        $like = '%' . addcslashes($query, '%_\\') . '%';
        $result = sqlStatement(
            "SELECT pid, fname, mname, lname, DOB, ss, pubpid FROM patient_data WHERE CONCAT_WS(' ', fname, mname, lname) LIKE ?"
            . ' OR ss LIKE ? OR pubpid LIKE ? ORDER BY lname, fname, pid LIMIT ' . self::MAX_SEARCH,
            [$like, $like, $like]
        );
        $rows = [];
        for ($i = 0; $i < self::MAX_SEARCH; $i++) {
            $row = sqlFetchArray($result);
            if (!is_array($row)) {
                break;
            }
            $rows[] = [
                'pid' => (int)$row['pid'],
                'name' => trim(preg_replace('/\s+/u', ' ', $row['fname'] . ' ' . $row['mname'] . ' ' . $row['lname']) ?? ''),
                'dob' => ChartAssembler::date($row['DOB'] ?? ''),
                'ss' => (string)($row['ss'] ?? ''),
                'pubpid' => (string)($row['pubpid'] ?? ''),
            ];
        }
        return $rows;
    }

    private function listRows(int $pid, string $type): array
    {
        $result = sqlStatement(
            'SELECT ' . self::LIST_COLUMNS . ' FROM lists WHERE pid = ? AND type = ? ORDER BY begdate DESC, id DESC LIMIT ' . self::MAX_ROWS,
            [$pid, $type]
        );
        return self::fetchAll($result);
    }

    private function prescriptions(int $pid): array
    {
        $result = sqlStatement(
            'SELECT ' . self::RX_COLUMNS . ' FROM prescriptions WHERE patient_id = ? AND active = 1 ORDER BY start_date DESC, id DESC LIMIT ' . self::MAX_ROWS,
            [$pid]
        );
        return self::fetchAll($result);
    }

    private static function fetchAll(mixed $result): array
    {
        $rows = [];
        for ($i = 0; $i < self::MAX_ROWS; $i++) {
            $row = sqlFetchArray($result);
            if (!is_array($row)) {
                break;
            }
            $rows[] = $row;
        }
        return $rows;
    }
}
