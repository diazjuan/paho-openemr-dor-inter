<?php

/**
 * Issue 04, full MPI search: parameter building for every field, birth date
 * dd/mm/yyyy to YYYY-MM-DD, the minimum fields rule, the $match Parameters
 * body, $match response parsing (recorded answer for "bundless" born
 * 2001-01-25), $match errors, and the network documents count query.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Mpi/MpiSearchFiltersTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\MemoryTokenStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\DocumentCounter;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiException;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiMatchService;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatientParser;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiSearchCriteria;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiSearchService;

require_once __DIR__ . '/../bootstrap.php';

const SYSTEM = 'https://digital.msp.gob.do/fhir/sid/cedula';
const SECOND = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO';
const PROFILE = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/PatientDO';
const TODAY = '2026-12-08';
const BASE = 'https://mpi.example.test:5000';

function client(FakeTransport $transport): DorHttpClient
{
    $settings = new ConnectionSettings(
        BASE,
        ['token' => '/auth/token', 'fhir' => '/fhir', 'publish' => '/transaction', 'search' => '/DocumentReference', 'retrieve' => '/documents/{id}'],
        'client-test',
        'secret-test',
        false,
        10,
        30
    );
    return new DorHttpClient($settings, $transport, new MemoryTokenStore(), static fn(): int => 1_000_000);
}

function tokenOk(): HttpResult
{
    return HttpResult::response(200, json_encode(['access_token' => 'fake-token', 'token_type' => 'Bearer', 'expires_in' => 900]));
}

function criteria(array $input): MpiSearchCriteria
{
    return MpiSearchCriteria::fromInput($input, TODAY);
}

function matcher(FakeTransport $transport): MpiMatchService
{
    return new MpiMatchService(client($transport), new MpiPatientParser(SYSTEM, SECOND), SYSTEM, 'CED', PROFILE);
}

/** @return array<string, string> Decoded query of a recorded request URL. */
function queryOf(string $url): array
{
    $pairs = [];
    foreach (explode('&', (string)parse_url($url, PHP_URL_QUERY)) as $pair) {
        [$name, $value] = explode('=', $pair, 2);
        $pairs[rawurldecode($name)] = rawurldecode($value);
    }
    return $pairs;
}

// Parameter building, one field at a time (context 9d).
$cases = [
    'given' => ['prueba final', ['given', 'prueba final']],
    'family' => ['bundl', ['family', 'bundl']],
    'birth_date' => ['25/01/2001', ['birthdate', '2001-01-25']],
    'gender' => ['female', ['gender', 'female']],
    'province' => ['Distrito Nacional', ['address-state', 'Distrito Nacional']],
    'phone' => ['849-555-0138', ['phone', '8495550138']],
    'email' => ['daniel.prueba916@example.com', ['email', 'daniel.prueba916@example.com']],
];
foreach ($cases as $field => [$typed, $expected]) {
    check(criteria([$field => $typed])->query(SYSTEM) === [$expected], "$field maps to {$expected[0]}={$expected[1]}");
}
$all = criteria(array_map(static fn(array $c): string => $c[0], $cases));
check(count($all->query(SYSTEM)) === 7 && $all->filledCount() === 7, 'all seven fields sent together (AND)');
check(array_column($all->query(SYSTEM), 0) === ['given', 'family', 'birthdate', 'gender', 'address-state', 'phone', 'email'], 'parameters in form order');
$withCedula = criteria(['cedula' => '402-6941832-7', 'family' => 'bundl', 'gender' => 'female']);
check($withCedula->query(SYSTEM) === [['identifier', SYSTEM . '|40269418327']], 'with a cédula only the identifier is sent');
check($withCedula->used() === [['field' => 'cedula', 'value' => '40269418327']], 'criteria shown: the cédula alone');

// Birth date: dd/mm/yyyy to YYYY-MM-DD.
check(MpiSearchCriteria::parseBirthDate('25/01/2001') === '2001-01-25', 'dd/mm/yyyy');
check(MpiSearchCriteria::parseBirthDate('5/1/2001') === '2001-01-05', 'd/m/yyyy padded');
check(MpiSearchCriteria::parseBirthDate('25-01-2001') === '2001-01-25', 'dd-mm-yyyy');
check(MpiSearchCriteria::parseBirthDate('2001-01-25') === '2001-01-25', 'YYYY-MM-DD kept');
check(MpiSearchCriteria::parseBirthDate('31/02/2001') === null, 'impossible date refused');
check(MpiSearchCriteria::parseBirthDate('01/25/2001') === null, 'month 25 refused (no mm/dd guess)');
check(isset(criteria(['birth_date' => '01/01/2027'])->errors['birth_date']), 'future birth date refused');
check(isset(criteria(['birth_date' => 'ayer'])->errors['birth_date']), 'text birth date refused');

// Field checks: separators that change FHIR search meaning are refused.
check(isset(criteria(['family' => 'bund,les'])->errors['family']), 'comma (OR) refused in surname');
check(isset(criteria(['given' => 'a|b'])->errors['given']), 'pipe refused in given name');
check(isset(criteria(['family' => str_repeat('a', 101)])->errors['family']), 'surname over 100 characters refused');
check(criteria(['family' => "  Pérez   de la  Rosa "])->values['family'] === 'Pérez de la Rosa', 'spaces collapsed, accents kept');
check(isset(criteria(['gender' => 'f'])->errors['gender']), 'gender outside the list refused');
check(isset(criteria(['phone' => '12ab'])->errors['phone']), 'phone with letters refused');
check(isset(criteria(['email' => 'no-at-sign'])->errors['email']), 'invalid email refused');
check(isset(criteria(['cedula' => '40-2|x'])->errors['cedula']), 'invalid cédula refused');
checkThrows(fn() => criteria(['family' => 'bund,les'])->query(SYSTEM), \LogicException::class, 'criteria with errors build no query');
checkThrows(fn() => criteria([])->query(SYSTEM), \LogicException::class, 'empty criteria build no query');

// Minimum fields rule (setting mpi_min_fields, default 2).
check(!criteria(['family' => 'bundl'])->meetsMinimum(2), 'one field, no cédula: refused');
check(criteria(['family' => 'bundl', 'birth_date' => '25/01/2001'])->meetsMinimum(2), 'two fields: accepted');
check(criteria(['cedula' => '40269418327'])->meetsMinimum(2), 'cédula alone: accepted');
check(criteria(['family' => 'bundl'])->meetsMinimum(1), 'setting 1: one field accepted');
check(!criteria(['family' => 'bundl', 'gender' => 'female'])->meetsMinimum(3), 'setting 3: two fields refused');
check(!criteria([])->meetsMinimum(1) && criteria([])->isEmpty(), 'empty form refused');
checkThrows(fn() => criteria(['family' => 'x'])->meetsMinimum(0), \InvalidArgumentException::class, 'minimum out of range rejected');

// Search with the recorded response: surname "bundl" and birth date 2001-01-25 return 1672, 1673, 1674.
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(200, fixture('mpi-search-family-bundl-birthdate-2001-01-25.json')));
$search = new MpiSearchService(client($transport), new MpiPatientParser(SYSTEM, SECOND), SYSTEM);
$found = $search->searchByCriteria(criteria(['family' => 'bundl', 'birth_date' => '25/01/2001']));
check($transport->requests[1]->url === BASE . '/fhir/Patient?family=bundl&birthdate=2001-01-25', 'GET /fhir/Patient?family=bundl&birthdate=2001-01-25');
check(array_map(static fn($p): string => $p->mpiId, $found) === ['1672', '1673', '1674'], 'MPI patients 1672, 1673, 1674');

// $match Parameters body (organizers' collection shape).
$params = matcher(new FakeTransport())->parameters(criteria([
    'cedula' => '40269418327', 'given' => 'prueba final', 'family' => 'bundless', 'birth_date' => '25/01/2001',
    'gender' => 'female', 'province' => 'Distrito Nacional', 'phone' => '8495550138', 'email' => 'daniel.prueba916@example.com',
]));
check($params['resourceType'] === 'Parameters' && count($params['parameter']) === 2, 'Parameters with two parameters');
check($params['parameter'][0] === ['name' => 'resourceType', 'valueString' => 'Patient'], 'resourceType = Patient as valueString');
$patient = $params['parameter'][1]['resource'];
check($params['parameter'][1]['name'] === 'resource' && $patient['resourceType'] === 'Patient', 'resource = Patient');
check($patient['meta']['profile'] === [PROFILE], 'meta.profile PatientDO');
check($patient['identifier'][0]['system'] === SYSTEM && $patient['identifier'][0]['value'] === '40269418327', 'identifier system and value');
check($patient['identifier'][0]['type']['coding'][0] === ['system' => MpiMatchService::IDENTIFIER_TYPE_SYSTEM, 'code' => 'CED'], 'identifier type CED');
check($patient['name'] === [['family' => 'bundless', 'given' => ['prueba final']]], 'name family and given as typed');
check($patient['gender'] === 'female' && $patient['birthDate'] === '2001-01-25', 'gender and birthDate YYYY-MM-DD');
check($patient['telecom'] === [['system' => 'phone', 'value' => '8495550138'], ['system' => 'email', 'value' => 'daniel.prueba916@example.com']], 'telecom phone and email');
check($patient['address'] === [['state' => 'Distrito Nacional']], 'address.state');
$small = matcher(new FakeTransport())->parameters(criteria(['family' => 'bundless', 'birth_date' => '25/01/2001']))['parameter'][1]['resource'];
check(array_keys($small) === ['resourceType', 'meta', 'name', 'birthDate'] && $small['name'] === [['family' => 'bundless']], 'only filled fields go into the Patient');
checkThrows(fn() => matcher(new FakeTransport())->parameters(criteria([])), \LogicException::class, 'empty criteria: no $match body');

// $match request and recorded response.
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(200, fixture('mpi-match-bundless-2001-01-25.json')));
$candidates = matcher($transport)->match(criteria(['given' => 'prueba final', 'family' => 'bundless', 'birth_date' => '25/01/2001', 'gender' => 'female']));
$request = $transport->requests[1];
check($request->method === 'POST' && $request->url === BASE . '/fhir/$match', 'POST {fhir}/$match');
check(($request->headers['Content-Type'] ?? '') === 'application/fhir+json', 'Content-Type application/fhir+json');
$sent = json_decode((string)$request->body, true);
check($sent['resourceType'] === 'Parameters' && $sent['parameter'][1]['resource']['birthDate'] === '2001-01-25', 'body is the Parameters resource');
check(array_map(static fn($c): string => $c->patient->mpiId, $candidates) === ['1674', '1672', '1673'], 'candidates in MPI order 1674, 1672, 1673');
check($candidates[0]->score === 0.75 && $candidates[0]->grade === 'possible', 'score 0.75 and grade possible');
check(abs($candidates[1]->score - 0.7125) < 0.0001, 'second score about 0.71');
$noScore = matcher(new FakeTransport())->parseCandidates(['resourceType' => 'Bundle', 'type' => 'searchset', 'entry' => [
    ['resource' => ['resourceType' => 'Patient', 'id' => '9'], 'search' => ['mode' => 'match']],
    ['resource' => ['resourceType' => 'OperationOutcome']],
]]);
check(count($noScore) === 1 && $noScore[0]->score === null && $noScore[0]->grade === '', 'no score: null; non-Patient entries skipped');
check(matcher(new FakeTransport())->parseCandidates(['resourceType' => 'Bundle', 'type' => 'searchset']) === [], 'no entry: no candidates');
checkThrows(fn() => matcher(new FakeTransport())->parseCandidates(['resourceType' => 'OperationOutcome']), \UnexpectedValueException::class, 'not a Bundle refused');

// $match errors: OperationOutcome kept for the error panel (spec "Errors").
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(500, fixture('mpi-match-500-missing-resourcetype.json')));
try {
    matcher($transport)->match(criteria(['family' => 'bundless', 'birth_date' => '25/01/2001']));
    check(false, '500 throws');
} catch (MpiException $e) {
    check($e->operation === 'match' && $e->httpStatus === 500 && $e->path === '/fhir/$match', '500: operation match, path /fhir/$match');
    check(($e->issues[0]['severity'] ?? '') === 'error' && str_contains($e->issues[0]['diagnostics'] ?? '', 'HAPI-0389'), '500: OperationOutcome issue parsed');
}
$catalogue = \OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue::fromFeatureArrays(
    (new \OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays('settings.php')
);
$message = \OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiMessages::describe(new MpiException('match', '/fhir/$match', 500, [['severity' => 'error', 'code' => 'processing', 'diagnostics' => 'x', 'expression' => '']]), $catalogue, '2026-12-08 10:00:00');
check(str_contains($message['detail'], 'POST /fhir/$match') && count($message['issues']) === 1, '5xx message names POST /fhir/$match and lists the issue');
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(422, fixture('operation-outcome-invalid-birthdate.json')));
checkThrows(fn() => matcher($transport)->match(criteria(['family' => 'x', 'gender' => 'male'])), MpiException::class, '422 throws MpiException');

// Settings exist and default to the spec values (D14).
$definitions = [];
foreach (['mpi_min_fields', 'mpi_match_button', 'mpi_documents_column'] as $key) {
    $definitions[$key] = $catalogue->definition($key)['default'];
}
check($definitions === ['mpi_min_fields' => 2, 'mpi_match_button' => true, 'mpi_documents_column' => true], 'settings: minimum 2, $match on, documents column on');

// Documents column: ITI-67 count per result.
$parser = new MpiPatientParser(SYSTEM, SECOND);
$patients = $parser->parseSearchset(json_decode(fixture('mpi-search-family-bundl-birthdate-2001-01-25.json'), true));
$p1674 = $patients[2];
$counter = new DocumentCounter(client(new FakeTransport()), SYSTEM, ['IPS', 'LAB'], 'current');
check($counter->query($p1674) === [
    ['patient.identifier', SYSTEM . '|40269418327'], ['status', 'current'], ['type', 'http://loinc.org|60591-5,http://loinc.org|11502-2'],
], 'count query: identifier, status, enabled types joined with commas');
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(200, json_encode(['resourceType' => 'Bundle', 'type' => 'searchset', 'total' => 4, 'entry' => []])));
$counter = new DocumentCounter(client($transport), SYSTEM, ['IPS', 'LAB'], 'all');
check($counter->count($p1674) === 4, 'count is Bundle.total');
$q = queryOf($transport->requests[1]->url);
check(str_starts_with($transport->requests[1]->url, BASE . '/DocumentReference?') && $q['status'] === 'current,superseded', 'status all sends current,superseded');
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(200, json_encode(['resourceType' => 'Bundle', 'type' => 'searchset', 'entry' => [[], []]])));
check((new DocumentCounter(client($transport), SYSTEM, ['LAB'], 'current'))->count($p1674) === 2, 'no total: number of entries');
$uuid = $patients[1];
check($uuid->mpiId === '1673' && $counter->count($uuid) === null, 'no cédula of the system (MPI 1673): not counted, no request');
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(502, ''));
checkThrows(fn() => (new DocumentCounter(client($transport), SYSTEM, ['IPS'], 'current'))->count($p1674), MpiException::class, 'count failure throws MpiException');
checkThrows(fn() => new DocumentCounter(client(new FakeTransport()), SYSTEM, ['XYZ'], 'current'), \InvalidArgumentException::class, 'unknown types only: rejected');
checkThrows(fn() => new DocumentCounter(client(new FakeTransport()), SYSTEM, ['IPS'], 'draft'), \InvalidArgumentException::class, 'unknown status filter rejected');
