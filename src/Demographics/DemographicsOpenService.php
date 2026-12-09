<?php

/**
 * "Abrir" with demographics compare (spec F2 step 4, D1).
 *
 * compare() reads the patient from the MPI, checks that the posted chart is
 * the one the MPI patient resolves to, compares field by field and records
 * last_compared_at. update() reads the MPI again (posted values are never
 * trusted), compares again and writes only the checked fields that still
 * differ. Nothing is written without an explicit update() call.
 *
 * Collaborators are injected so tests run without network or OpenEMR:
 * $readMpi wraps MpiSearchService::read(), $resolvePid wraps
 * PatientMatcher::decide(), $writePatient wraps PatientService::update().
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Demographics;

use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatient;
use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\CedulaColumns;

final class DemographicsOpenService
{
    private \Closure $readMpi;
    private \Closure $resolvePid;
    private DemographicsRepository $repository;
    private \Closure $writePatient;
    private ?CedulaColumns $cedulaColumns;

    /**
     * @param \Closure               $readMpi      fn(string $mpiId): MpiPatient; throws MpiException, DorClientException or \InvalidArgumentException.
     * @param \Closure               $resolvePid   fn(MpiPatient $p): int, the PAIO pid of that patient, 0 when none.
     * @param DemographicsRepository $repository   Chart and link table access.
     * @param \Closure               $writePatient fn(int $pid, array $columns): void; throws DemographicsException when OpenEMR rejects the data.
     * @param CedulaColumns|null     $cedulaColumns Columns that must hold the MPI cédula after update() (issue 20); null writes none.
     */
    public function __construct(\Closure $readMpi, \Closure $resolvePid, DemographicsRepository $repository, \Closure $writePatient, ?CedulaColumns $cedulaColumns = null)
    {
        $this->cedulaColumns = $cedulaColumns;
        $this->readMpi = $readMpi;
        $this->resolvePid = $resolvePid;
        $this->repository = $repository;
        $this->writePatient = $writePatient;
    }

    /**
     * @param int    $pid   Chart the user wants to open.
     * @param string $mpiId MPI Patient.id of the search row.
     * @return array{comparison: list<array>, differences: list<array>}
     * @throws DemographicsException When the chart does not exist or belongs to another MPI patient.
     * @throws \Throwable            MPI read failures from $readMpi, unchanged, so the caller can still open the chart.
     */
    public function compare(int $pid, string $mpiId): array
    {
        [, $comparison] = $this->load($pid, $mpiId);
        $this->repository->touchCompared($pid);
        return ['comparison' => $comparison, 'differences' => DemographicsCompareService::differences($comparison)];
    }

    /**
     * @param int          $pid     Chart to update.
     * @param string       $mpiId   MPI Patient.id.
     * @param list<string> $checked Field keys the user checked; unknown keys are ignored.
     * @return list<string> Keys of the fields written, in display order; empty when nothing changed.
     * @throws DemographicsException When the chart is not the MPI patient's or OpenEMR rejects the data.
     * @throws \Throwable            MPI read failures from $readMpi; nothing is written then.
     */
    public function update(int $pid, string $mpiId, array $checked): array
    {
        [$patient, $comparison] = $this->load($pid, $mpiId);
        $keys = array_values(array_filter($checked, static fn($k): bool => is_string($k) && isset(DemographicsCompareService::FIELDS[$k])));
        $data = DemographicsCompareService::updateData($patient, $comparison, $keys);
        // The cédula goes with the checked fields only, so "nothing checked" still changes nothing.
        $cedula = $data['fields'] === [] ? [] : $this->pendingCedula($pid, $patient);
        if ($data['patient'] !== [] || $cedula !== []) {
            ($this->writePatient)($pid, $data['patient'] + $cedula);
        }
        if ($data['second_surname'] !== null) {
            $this->repository->updateSecondSurname($pid, $data['second_surname']);
        }
        $this->repository->touchCompared($pid);
        return $data['fields'];
    }

    /**
     * Cédula columns of the chart that differ from the MPI cédula, for
     * example pubpid still holding the pid (issue 20). Written together with
     * at least one checked field; the cédula is not a compared field, so it has no box.
     *
     * @return array<string, string> Column => cédula; empty when nothing to write.
     */
    private function pendingCedula(int $pid, MpiPatient $patient): array
    {
        if ($this->cedulaColumns === null || !$patient->hasNationalIdentifier()) {
            return [];
        }
        $row = $this->repository->cedulaRow($pid, $this->cedulaColumns->columns());
        return $this->cedulaColumns->pending($row, $patient->identifierValue);
    }

    /**
     * @return array{0: MpiPatient, 1: list<array>}
     */
    private function load(int $pid, string $mpiId): array
    {
        $row = $this->repository->patientRow($pid);
        if ($row === null) {
            throw new DemographicsException('The chart does not exist.');
        }
        $patient = ($this->readMpi)($mpiId);
        if (!$patient instanceof MpiPatient) {
            throw new \UnexpectedValueException('MPI reader returned no patient');
        }
        if ((int)($this->resolvePid)($patient) !== $pid) {
            throw new DemographicsException('This chart is not linked to the MPI patient.');
        }
        $link = $this->repository->link($pid);
        $secondSurname = $link === null ? null : (string)($link['second_surname'] ?? '');
        return [$patient, DemographicsCompareService::compare($patient, $row, $secondSurname)];
    }
}
