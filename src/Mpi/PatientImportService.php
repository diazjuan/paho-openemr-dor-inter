<?php

/**
 * Creates a PAIO chart from an MPI patient (spec F2 step 3).
 *
 * The chart is created through OpenEMR's PatientService (passed in as
 * $insertPatient so tests can replace it). In one transaction, under a named
 * lock per national identifier, the service checks again that no chart
 * exists, creates the patient_data row, and writes the paio_dor_patient_link
 * row with the MPI id and the second surname (D12). A second request for the
 * same identifier waits for the lock and then opens the chart created by the
 * first one; the unique keys on the link table stop any duplicate that slips
 * past.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\CedulaColumns;

final class PatientImportService
{
    /** Seconds to wait for a concurrent import of the same identifier. */
    public const LOCK_TIMEOUT = 10;

    /** FHIR gender code => list_options "sex" option_id. OpenEMR's validator needs 4 to 30 characters, so "UNK" cannot be imported. */
    public const GENDER_MAP = ['female' => 'Female', 'male' => 'Male'];

    private PatientLinkRepository $links;
    private PatientMatcher $matcher;
    private \Closure $insertPatient;
    private string $cedulaField;
    private string $defaultIdentifierType;
    private bool $copyPubpid;

    /**
     * @param PatientLinkRepository $links         Link table access.
     * @param PatientMatcher        $matcher       Same repository and field setting.
     * @param \Closure              $insertPatient fn(array $patientData): int, the new pid; throws ImportException when rejected.
     * @param string                $cedulaField   Setting patient_cedula_field.
     * @param string                $defaultIdentifierType Setting patient_identifier_type, stored when the MPI sends no type code.
     * @param bool                  $copyPubpid    Setting patient_cedula_copy_pubpid (issue 20).
     */
    public function __construct(PatientLinkRepository $links, PatientMatcher $matcher, \Closure $insertPatient, string $cedulaField, string $defaultIdentifierType = 'CED', bool $copyPubpid = false)
    {
        $this->copyPubpid = $copyPubpid;
        $this->defaultIdentifierType = $defaultIdentifierType;
        $this->links = $links;
        $this->matcher = $matcher;
        $this->insertPatient = $insertPatient;
        $this->cedulaField = $cedulaField;
    }

    /**
     * Why this MPI record cannot become a chart, or null when it can.
     *
     * @param MpiPatient $patient Patient from the MPI.
     * @return string|null English source for xl().
     */
    public static function blocker(MpiPatient $patient): ?string
    {
        if (!$patient->hasNationalIdentifier()) {
            return 'The MPI record has no identifier of the configured system.';
        }
        if ($patient->given === [] || mb_strlen($patient->family) < 2) {
            return 'The MPI record has no given name or no first surname.';
        }
        if (\DateTime::createFromFormat('!Y-m-d', $patient->birthDate) === false || strlen($patient->birthDate) !== 10) {
            return 'The MPI record has no complete birth date.';
        }
        if (!isset(self::GENDER_MAP[$patient->gender])) {
            return 'OpenEMR needs the sex Female or Male; the MPI record has another value.';
        }
        return null;
    }

    /**
     * patient_data values for PatientService::insert().
     *
     * @param MpiPatient $patient     Importable patient (blocker() returned null).
     * @param string     $cedulaField Setting patient_cedula_field.
     * @param bool       $copyPubpid  Setting patient_cedula_copy_pubpid: also write the cédula into pubpid.
     * @return array<string, string> Column => value; empty values are left out. Without
     *         pubpid, OpenEMR sets pubpid to the new pid.
     * @throws \InvalidArgumentException For an unknown field value.
     */
    public static function patientData(MpiPatient $patient, string $cedulaField, bool $copyPubpid = false): array
    {
        $given = $patient->given;
        $data = [
            'fname' => (string)array_shift($given),
            'mname' => implode(' ', $given),
            'lname' => $patient->family,
            'DOB' => $patient->birthDate,
            'sex' => self::GENDER_MAP[$patient->gender] ?? '',
            'street' => $patient->address['street'],
            'city' => $patient->address['city'],
            'state' => $patient->address['state'],
            'postal_code' => $patient->address['postal_code'],
            'country_code' => $patient->address['country'],
            ($patient->phoneUse === 'mobile' ? 'phone_cell' : 'phone_home') => $patient->phone,
            'email' => filter_var($patient->email, FILTER_VALIDATE_EMAIL) !== false ? $patient->email : '',
        ];
        $data += (new CedulaColumns($cedulaField, $copyPubpid))->values($patient->identifierValue);
        return array_filter($data, static fn(string $v): bool => $v !== '');
    }

    /**
     * Create the chart, or return the existing one.
     *
     * @param MpiPatient $patient Patient read from the MPI by id right before the call.
     * @param int        $userId  users.id of the importer.
     * @return array{pid: int, created: bool}
     * @throws ImportException When the record cannot be imported, the lock is busy, or OpenEMR rejects the data.
     */
    public function import(MpiPatient $patient, int $userId): array
    {
        $blocker = self::blocker($patient);
        if ($blocker !== null) {
            throw new ImportException($blocker);
        }
        $lock = 'paio_dor_import_' . sha1($patient->identifierSystem . '|' . $patient->identifierValue);
        $got = sqlQuery('SELECT GET_LOCK(?, ?) AS got', [$lock, self::LOCK_TIMEOUT]);
        if ((int)($got['got'] ?? 0) !== 1) {
            throw new ImportException('Another import of this patient is running. Try again in a moment.');
        }
        try {
            $existing = $this->matcher->decide($patient);
            if ($existing['action'] === PatientMatcher::ACTION_OPEN) {
                return ['pid' => $existing['pid'], 'created' => false];
            }
            return ['pid' => $this->createInTransaction($patient, $userId), 'created' => true];
        } finally {
            sqlQuery('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }
    }

    private function createInTransaction(MpiPatient $patient, int $userId): int
    {
        sqlBeginTrans();
        try {
            $pid = ($this->insertPatient)(self::patientData($patient, $this->cedulaField, $this->copyPubpid));
            if (!is_int($pid) || $pid <= 0) {
                throw new ImportException('OpenEMR did not create the chart.');
            }
            $this->links->insert([
                'pid' => $pid,
                'identifier_system' => $patient->identifierSystem,
                'identifier_value' => $patient->identifierValue,
                'identifier_type' => $patient->identifierType !== '' ? $patient->identifierType : $this->defaultIdentifierType,
                'mpi_patient_id' => $patient->mpiId,
                'second_surname' => $patient->secondSurname,
                'imported_by' => $userId > 0 ? $userId : null,
            ]);
            sqlCommitTrans();
            return $pid;
        } catch (\Throwable $e) {
            sqlRollbackTrans();
            if ($e instanceof ImportException) {
                throw $e;
            }
            error_log('[PAIO DOR] Import failed: ' . $e->getMessage());
            throw new ImportException('The chart could not be created. See the OpenEMR error log.');
        }
    }
}
