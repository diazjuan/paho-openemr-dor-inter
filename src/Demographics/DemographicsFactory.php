<?php

/**
 * Builds DemographicsOpenService from the module settings for one request,
 * with the real MPI reader, the 03 patient matcher and OpenEMR's
 * PatientService. Only pages use it; tests build the service with fakes.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Demographics;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleServices;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiFactory;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatient;
use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\CedulaColumns;
use OpenEMR\Services\PatientService;

final class DemographicsFactory
{
    /**
     * @param ModuleServices $services Per-request services.
     * @return DemographicsOpenService
     */
    public static function service(ModuleServices $services): DemographicsOpenService
    {
        $mpi = new MpiFactory($services);
        $search = $mpi->search();
        $matcher = $mpi->matcher();
        $repository = new DemographicsRepository();
        return new DemographicsOpenService(
            static fn(string $mpiId): MpiPatient => $search->read($mpiId),
            static fn(MpiPatient $patient): int => (int)$matcher->decide($patient)['pid'],
            $repository,
            static function (int $pid, array $columns) use ($repository): void {
                self::writePatient($repository->patientUuid($pid), $columns);
            },
            new CedulaColumns($mpi->cedulaField(), $mpi->copyPubpid())
        );
    }

    /**
     * @param string $uuid    Patient UUID as text.
     * @param array  $columns patient_data column => value; a partial update, other columns stay.
     * @throws DemographicsException When OpenEMR's validator or the update rejects the data.
     */
    private static function writePatient(string $uuid, array $columns): void
    {
        $result = (new PatientService())->update($uuid, $columns);
        if ($result->isValid() && $result->getInternalErrors() === []) {
            return;
        }
        $details = [];
        foreach ((array)$result->getValidationMessages() as $field => $messages) {
            $details[] = $field . ': ' . (is_array($messages) ? implode(', ', array_map('strval', $messages)) : (string)$messages);
        }
        foreach ((array)$result->getInternalErrors() as $error) {
            $details[] = is_scalar($error) ? (string)$error : (string)json_encode($error);
        }
        throw new DemographicsException('OpenEMR rejected the patient data.', $details);
    }
}
