<?php

/**
 * Importar vs Abrir decision, import through the PatientService seam, link
 * row with MPI id and second surname, lock and transaction, no duplicates.
 * Database functions are stubbed in the Mpi namespace over an in-memory
 * patient list and link table.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Mpi/PatientImportTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi {

    $GLOBALS['__db'] = ['patients' => [], 'links' => [], 'calls' => [], 'lock' => 1, 'tx' => []];

    function sqlQuery($sql, $params = [])
    {
        $db = &$GLOBALS['__db'];
        $db['calls'][] = $sql;
        if (str_contains($sql, 'GET_LOCK')) {
            return ['got' => $db['lock']];
        }
        if (str_contains($sql, 'RELEASE_LOCK')) {
            return ['released' => 1];
        }
        if (str_contains($sql, 'FROM patient_data')) {
            preg_match('/`(\w+)` = \?/', $sql, $m);
            $pids = array_keys(array_filter($db['patients'], static fn(array $p): bool => ($p[$m[1]] ?? null) === $params[0]));
            return ['pid' => $pids === [] ? null : min($pids)];
        }
        foreach ($db['links'] as $link) {
            $hit = match (true) {
                str_contains($sql, 'identifier_system = ?') => $link['identifier_system'] === $params[0] && $link['identifier_value'] === $params[1],
                str_contains($sql, 'mpi_patient_id = ?') => $link['mpi_patient_id'] === $params[0],
                str_contains($sql, 'pid = ?') => $link['pid'] === $params[0],
                default => false,
            };
            if ($hit) {
                return $link;
            }
        }
        return false;
    }

    function sqlInsert($sql, $params = [])
    {
        $db = &$GLOBALS['__db'];
        $row = array_combine(PatientLinkRepository::FIELDS, $params);
        foreach ($db['links'] as $link) {
            if ($link['pid'] === $row['pid'] || ($link['identifier_system'] === $row['identifier_system'] && $link['identifier_value'] === $row['identifier_value'])) {
                throw new \RuntimeException('Duplicate entry for unique key');
            }
        }
        $db['links'][] = $row;
        return count($db['links']);
    }

    function sqlBeginTrans(): void
    {
        $GLOBALS['__db']['tx'][] = 'begin';
        $GLOBALS['__db']['snapshot'] = [$GLOBALS['__db']['patients'], $GLOBALS['__db']['links']];
    }

    function sqlCommitTrans($ok = true): void
    {
        $GLOBALS['__db']['tx'][] = 'commit';
    }

    function sqlRollbackTrans(): void
    {
        $GLOBALS['__db']['tx'][] = 'rollback';
        [$GLOBALS['__db']['patients'], $GLOBALS['__db']['links']] = $GLOBALS['__db']['snapshot'];
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\ImportException;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatientParser;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientImportService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientLinkRepository;
    use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientMatcher;

    require_once __DIR__ . '/../bootstrap.php';

    $system = 'https://digital.msp.gob.do/fhir/sid/cedula';
    $parser = new MpiPatientParser($system, 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO');
    $p1674 = $parser->parseSearchset(json_decode(fixture('mpi-searchset-cedula-40269418327.json'), true))[0];
    $maria = $parser->parsePatient(json_decode(fixture('mpi-search-patient-second-surname.json'), true));

    $inserted = [];
    $insertPatient = static function (array $data) use (&$inserted): int {
        $pid = 100 + count($GLOBALS['__db']['patients']) + 1;
        $GLOBALS['__db']['patients'][$pid] = $data;
        $inserted[] = $data;
        return $pid;
    };
    $build = static function (string $field) use ($insertPatient): array {
        $links = new PatientLinkRepository();
        $matcher = new PatientMatcher($links, $field);
        return [$matcher, new PatientImportService($links, $matcher, \Closure::fromCallable($insertPatient), $field)];
    };

    // Patient data mapping.
    $data = PatientImportService::patientData($p1674, 'ss');
    check($data['fname'] === 'prueba final' && $data['mname'] === 'bundle' && $data['lname'] === 'bundless', 'names mapped: first given, other given, family');
    check($data['DOB'] === '2001-01-25' && $data['sex'] === 'Female', 'birth date and sex');
    check($data['ss'] === '40269418327' && !isset($data['pubpid']), 'cédula in the configured field ss');
    check($data['state'] === 'Distrito Nacional' && $data['country_code'] === 'DO', 'province and country');
    check($data['phone_cell'] === '8495550138' && $data['email'] === 'daniel.prueba916@example.com', 'mobile phone and email');
    check(PatientImportService::patientData($p1674, 'pubpid')['pubpid'] === '40269418327', 'cédula in pubpid when configured');
    $moduleOnly = PatientImportService::patientData($p1674, 'module');
    check(!isset($moduleOnly['ss']) && !isset($moduleOnly['pubpid']), 'module-only keeps the cédula out of patient_data');
    $mariaData = PatientImportService::patientData($maria, 'ss');
    check($mariaData['lname'] === 'Pérez de la Rosa' && !str_contains(implode('|', $mariaData), 'Gómez'), 'second surname not merged into patient_data last name');

    // Blockers.
    check(PatientImportService::blocker($p1674) === null, '1674 can be imported');
    $uuid = $parser->parsePatient(['resourceType' => 'Patient', 'id' => '1673', 'gender' => 'female', 'birthDate' => '2001-01-25',
        'identifier' => [['system' => 'urn:ietf:rfc:3986', 'value' => '364e4859']], 'name' => [['family' => 'Bundle 3', 'given' => ['Prueba']]]]);
    check(PatientImportService::blocker($uuid) === 'The MPI record has no identifier of the configured system.', 'no cédula of the configured system blocks import');
    $noSex = $parser->parsePatient(['resourceType' => 'Patient', 'id' => '9', 'gender' => 'unknown', 'birthDate' => '2001-01-25',
        'identifier' => [['system' => $system, 'value' => '1']], 'name' => [['family' => 'Lopez', 'given' => ['Ana']]]]);
    check(str_contains((string)PatientImportService::blocker($noSex), 'Female or Male'), 'unknown sex blocks import');
    $translations = require dirname(__DIR__, 2) . '/features/03-mpi-search/translations.es.php';
    foreach ([$uuid, $noSex] as $blocked) {
        check(isset($translations[PatientImportService::blocker($blocked)]), 'blocker message has a Spanish translation');
    }

    // Decision before import: Importar.
    [$matcher, $importer] = $build('ss');
    check($matcher->decide($p1674) === ['action' => 'import', 'pid' => 0, 'via' => ''], 'not in PAIO: Importar');

    // Import creates one patient and one link.
    $result = $importer->import($p1674, 7);
    check($result['created'] === true && $result['pid'] === 101, 'chart created');
    check(count($inserted) === 1 && count($GLOBALS['__db']['links']) === 1, 'exactly one patient and one link');
    $link = $GLOBALS['__db']['links'][0];
    check($link['pid'] === 101 && $link['identifier_system'] === $system && $link['identifier_value'] === '40269418327', 'link: pid, system, value');
    check($link['mpi_patient_id'] === '1674' && $link['identifier_type'] === 'CED' && $link['imported_by'] === 7, 'link: MPI id, type, user');
    check($link['second_surname'] === null, 'link: empty second surname stored as NULL');
    check(array_slice($GLOBALS['__db']['tx'], -2) === ['begin', 'commit'], 'patient and link written in one transaction');
    check(count(array_filter($GLOBALS['__db']['calls'], static fn($s) => str_contains($s, 'GET_LOCK'))) === 1
        && count(array_filter($GLOBALS['__db']['calls'], static fn($s) => str_contains($s, 'RELEASE_LOCK'))) === 1, 'lock taken and released');

    // Second search: Abrir with the same pid; second import creates nothing.
    check($matcher->decide($p1674) === ['action' => 'open', 'pid' => 101, 'via' => 'identifier'], 'after import: Abrir, same pid');
    $again = $importer->import($p1674, 7);
    check($again === ['pid' => 101, 'created' => false] && count($inserted) === 1, 'second import opens, no duplicate');

    // Match by MPI id when the identifier changed at the MPI.
    $GLOBALS['__db']['links'][0]['identifier_value'] = 'OLD';
    check($matcher->decide($p1674)['via'] === 'mpi_id', 'match by MPI id');
    $GLOBALS['__db']['links'][0]['identifier_value'] = '40269418327';

    // Second surname stored in the link (D12).
    $result = $importer->import($maria, 7);
    check($GLOBALS['__db']['links'][1]['second_surname'] === 'Gómez', 'link keeps the second surname from SegundoApellidoDO');

    // Chart created by hand with the cédula in the configured field: Abrir, no import.
    $GLOBALS['__db']['patients'][50] = ['ss' => '22222222222'];
    $manual = $parser->parsePatient(['resourceType' => 'Patient', 'id' => '2000', 'gender' => 'male', 'birthDate' => '1980-02-03',
        'identifier' => [['system' => $system, 'value' => '22222222222']], 'name' => [['family' => 'Diaz', 'given' => ['Luis']]]]);
    check($matcher->decide($manual) === ['action' => 'open', 'pid' => 50, 'via' => 'field'], 'manual chart found by the cédula field');
    [$pubpidMatcher] = $build('pubpid');
    check($pubpidMatcher->decide($manual)['action'] === 'import', 'other field configured: not matched');
    [$moduleMatcher] = $build('module');
    check($moduleMatcher->decide($manual)['action'] === 'import', 'module-only: patient_data is not searched');

    // Failure after the patient insert rolls both back.
    $count = count($inserted);
    $links = count($GLOBALS['__db']['links']);
    $failingInsert = static function (array $data): int {
        $GLOBALS['__db']['patients'][999] = $data;
        $GLOBALS['__db']['links'][] = ['pid' => 0, 'identifier_system' => 'x', 'identifier_value' => 'x', 'mpi_patient_id' => 'x'];
        throw new \RuntimeException('db down');
    };
    $repo = new PatientLinkRepository();
    $failing = new PatientImportService($repo, new PatientMatcher($repo, 'ss'), \Closure::fromCallable($failingInsert), 'ss');
    $fresh = $parser->parsePatient(['resourceType' => 'Patient', 'id' => '3000', 'gender' => 'male', 'birthDate' => '1980-02-03',
        'identifier' => [['system' => $system, 'value' => '33333333333']], 'name' => [['family' => 'Diaz', 'given' => ['Luis']]]]);
    checkThrows(fn() => $failing->import($fresh, 7), ImportException::class, 'failure becomes ImportException');
    check(!isset($GLOBALS['__db']['patients'][999]) && count($GLOBALS['__db']['links']) === $links, 'rolled back: no patient, no link');

    // Busy lock: nothing created.
    $GLOBALS['__db']['lock'] = 0;
    checkThrows(fn() => $importer->import($fresh, 7), ImportException::class, 'busy lock refuses the import');
    check(count($inserted) === $count, 'nothing created while locked');
    $GLOBALS['__db']['lock'] = 1;

    // Input checks.
    checkThrows(fn() => new PatientMatcher(new PatientLinkRepository(), 'lname'), \InvalidArgumentException::class, 'unknown cédula field rejected');
    checkThrows(fn() => (new PatientLinkRepository())->insert(['pid' => 0]), \InvalidArgumentException::class, 'link insert without pid rejected');

    // Identifier type: from the MPI when sent, else the setting.
    $noType = $parser->parsePatient(['resourceType' => 'Patient', 'id' => '4000', 'gender' => 'female', 'birthDate' => '1975-07-08',
        'identifier' => [['system' => $system, 'value' => '44444444444']], 'name' => [['family' => 'Rosario', 'given' => ['Ana']]]]);
    $repo = new PatientLinkRepository();
    (new PatientImportService($repo, new PatientMatcher($repo, 'ss'), \Closure::fromCallable($insertPatient), 'ss', 'PAS'))->import($noType, 7);
    $last = $GLOBALS['__db']['links'][count($GLOBALS['__db']['links']) - 1];
    check($last['identifier_value'] === '44444444444' && $last['identifier_type'] === 'PAS', 'missing type code falls back to the setting');
}
