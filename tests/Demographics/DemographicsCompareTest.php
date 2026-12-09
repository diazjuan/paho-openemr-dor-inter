<?php

/**
 * Demographics compare on "Abrir" (issue 05, D1): field by field compare
 * (equal, different, missing on either side, phone by digits), partial
 * update with only the checked fields, chart and link checks, MPI failure
 * path. The repository is an in-memory double; MPI reads and PatientService
 * are closures. Test data only.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Demographics/DemographicsCompareTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Demographics\DemographicsCompareService as Compare;
use OpenEMR\Modules\PahoOpenemrDorInter\Demographics\DemographicsException;
use OpenEMR\Modules\PahoOpenemrDorInter\Demographics\DemographicsOpenService;
use OpenEMR\Modules\PahoOpenemrDorInter\Demographics\DemographicsRepository;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiException;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatient;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatientParser;

require_once __DIR__ . '/../bootstrap.php';

const SYSTEM = 'https://digital.msp.gob.do/fhir/sid/cedula';
const SECOND_URL = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO';

/** In-memory chart and link row; records every write. */
final class MemoryDemographicsRepository extends DemographicsRepository
{
    public array $writes = [];

    public function __construct(public ?array $row, public ?array $linkRow)
    {
    }

    public function patientRow(int $pid): ?array
    {
        return ($this->row !== null && (int)$this->row['pid'] === $pid) ? $this->row : null;
    }

    public function link(int $pid): ?array
    {
        return $this->linkRow;
    }

    public function patientUuid(int $pid): string
    {
        return '00000000-0000-0000-0000-000000000000';
    }

    public function touchCompared(int $pid): void
    {
        $this->writes[] = ['touch', $pid];
    }

    public function updateSecondSurname(int $pid, string $value): void
    {
        $this->writes[] = ['second_surname', $pid, $value];
    }
}

/** The PatientDO guide example (fixture), fake data. */
function mpiPatient(): MpiPatient
{
    $resource = json_decode(fixture('mpi-search-patient-second-surname.json'), true);
    $patient = (new MpiPatientParser(SYSTEM, SECOND_URL))->parsePatient($resource);
    check($patient instanceof MpiPatient, 'fixture parses as a Patient');
    return $patient;
}

/** A chart holding the same data as the fixture, with harmless formatting changes. */
function sameRow(): array
{
    return [
        'pid' => 7, 'fname' => 'MARÍA', 'mname' => '', 'lname' => 'Pérez  de la Rosa', 'sex' => 'Female', 'DOB' => '1990-05-15',
        'city' => 'Santo Domingo', 'state' => 'distrito nacional', 'country_code' => 'DO',
        'phone_home' => '+1 (809) 555 6789', 'phone_cell' => '', 'email' => 'Maria.Perez@example.do',
    ];
}

function statuses(array $comparison): array
{
    return array_column($comparison, 'status', 'key');
}

// --- field by field compare ---------------------------------------------------
$mpi = mpiPatient();
$all = statuses(Compare::compare($mpi, sameRow(), 'Gómez'));
check(count(array_unique($all)) === 1 && reset($all) === Compare::STATUS_EQUAL, 'same data with case, spacing and phone format differences: all equal');
check(Compare::phoneDigits('+1-809-555-6789') === '18095556789', 'phone normalised to digits');
check(count($all) === count(Compare::FIELDS), 'every field compared when the chart has a link row');
check(!isset(statuses(Compare::compare($mpi, sameRow(), null))['second_surname']), 'second surname skipped when the chart has no link row');

$row = ['lname' => 'Pérez', 'DOB' => '0000-00-00', 'email' => '', 'city' => 'Santiago'] + sameRow();
$cmp = Compare::compare($mpi, $row, '');
$st = statuses($cmp);
check($st['family'] === Compare::STATUS_DIFFERENT, 'different first surname detected');
check($st['city'] === Compare::STATUS_DIFFERENT, 'different city detected');
check($st['birth_date'] === Compare::STATUS_MISSING_PAIO, 'zero date in PAIO counts as missing in PAIO');
check($st['email'] === Compare::STATUS_MISSING_PAIO, 'empty email in PAIO is missing in PAIO');
check($st['second_surname'] === Compare::STATUS_MISSING_PAIO, 'second surname missing in the link row');
check($st['given'] === Compare::STATUS_EQUAL, 'given names still equal');
$diffKeys = array_column(Compare::differences($cmp), 'key');
check($diffKeys === ['family', 'second_surname', 'birth_date', 'city', 'email'], 'differences listed in display order: ' . implode(',', $diffKeys));

$noPhone = new MpiPatient('1', ['María'], 'Pérez de la Rosa', '', SYSTEM, '1', 'CED', '1', 'unknown', '1990-05', $mpi->address, '', '', 'not-an-email');
$st = statuses(Compare::compare($noPhone, sameRow(), 'Gómez'));
check($st['phone'] === Compare::STATUS_MISSING_MPI, 'phone missing in the MPI');
check($st['gender'] === Compare::STATUS_MISSING_MPI, 'unknown MPI gender cannot be written, so it is missing in the MPI');
check($st['second_surname'] === Compare::STATUS_MISSING_MPI, 'second surname missing in the MPI');
check(!in_array('phone', array_column(Compare::differences(Compare::compare($noPhone, sameRow(), 'Gómez')), 'key'), true), 'missing in the MPI is never offered');
$byKey = array_column(Compare::compare($noPhone, sameRow(), 'Gómez'), null, 'key');
check($byKey['birth_date']['status'] === Compare::STATUS_DIFFERENT && !$byKey['birth_date']['updatable'], 'partial MPI birth date shown but not updatable');
check($byKey['email']['status'] === Compare::STATUS_DIFFERENT && !$byKey['email']['updatable'], 'malformed MPI email shown but not updatable');

// --- partial update -----------------------------------------------------------
$data = Compare::updateData($mpi, $cmp, ['family', 'email', 'given', 'bogus']);
check($data['fields'] === ['family', 'email'], 'only checked fields that differ are written (equal and unknown ignored)');
check($data['patient'] === ['lname' => 'Pérez de la Rosa', 'email' => 'maria.perez@example.do'], 'patient_data columns for the checked fields only');
check($data['second_surname'] === null, 'second surname untouched when unchecked');
$data = Compare::updateData($mpi, $cmp, ['second_surname', 'birth_date']);
check($data['patient'] === ['DOB' => '1990-05-15'] && $data['second_surname'] === 'Gómez', 'second surname goes to the link table, birth date to DOB');
$phoneRow = ['phone_home' => '809-000-0000'] + sameRow();
$data = Compare::updateData($mpi, Compare::compare($mpi, $phoneRow, 'Gómez'), ['phone']);
check($data['patient'] === ['phone_home' => '+1-809-555-6789'], 'phone without use written to phone_home');

// --- service: compare, update, refusals ---------------------------------------
$writes = [];
$writer = static function (int $pid, array $columns) use (&$writes): void {
    $writes[] = [$pid, $columns];
};
$read = static fn(string $id): MpiPatient => $mpi;
$resolve7 = static fn(MpiPatient $p): int => 7;

$repo = new MemoryDemographicsRepository(sameRow(), ['pid' => 7, 'second_surname' => 'Gómez']);
$service = new DemographicsOpenService($read, $resolve7, $repo, \Closure::fromCallable($writer));
$result = $service->compare(7, 'PatientDOExample');
check($result['differences'] === [], 'no differences: nothing to show');
check($repo->writes === [['touch', 7]] && $writes === [], 'compare records last_compared_at and writes nothing else');

$repo = new MemoryDemographicsRepository($row, ['pid' => 7, 'second_surname' => null]);
$service = new DemographicsOpenService($read, $resolve7, $repo, \Closure::fromCallable($writer));
check(count($service->compare(7, 'PatientDOExample')['differences']) === 5, 'compare returns the five differences');
check($writes === [], 'compare alone never writes patient_data');
$fields = $service->update(7, 'PatientDOExample', ['city', 'second_surname']);
check($fields === ['second_surname', 'city'], 'update returns the fields written');
check($writes === [[7, ['city' => 'Santo Domingo']]], 'patient_data gets only the checked city');
check(in_array(['second_surname', 7, 'Gómez'], $repo->writes, true), 'second surname written to the link row');
$writes = [];
check($service->update(7, 'PatientDOExample', []) === [] && $writes === [], 'nothing checked: nothing written');

$service = new DemographicsOpenService($read, static fn(MpiPatient $p): int => 99, $repo, \Closure::fromCallable($writer));
checkThrows(static fn() => $service->update(7, 'PatientDOExample', ['city']), DemographicsException::class, 'chart that the MPI patient does not resolve to is refused');
$service = new DemographicsOpenService($read, $resolve7, new MemoryDemographicsRepository(null, null), \Closure::fromCallable($writer));
checkThrows(static fn() => $service->compare(7, 'PatientDOExample'), DemographicsException::class, 'missing chart is refused');
check($writes === [], 'refusals write nothing');

// --- MPI failure path ---------------------------------------------------------
$failing = static function (string $id): MpiPatient {
    throw new MpiException('read', '/fhir/Patient/' . $id, 404);
};
$repo = new MemoryDemographicsRepository($row, ['pid' => 7]);
$service = new DemographicsOpenService(\Closure::fromCallable($failing), $resolve7, $repo, \Closure::fromCallable($writer));
checkThrows(static fn() => $service->compare(7, 'PatientDOExample'), MpiException::class, 'MPI 404 reaches the page, which opens the chart with a notice');
checkThrows(static fn() => $service->update(7, 'PatientDOExample', ['city']), MpiException::class, 'MPI failure during update is reported');
check($repo->writes === [] && $writes === [], 'MPI failure writes nothing, not even last_compared_at');
