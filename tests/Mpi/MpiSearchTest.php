<?php

/**
 * MPI search: query building, searchset parsing with the recorded response
 * for cédula 40269418327 (MPI 1674), second surname from SegundoApellidoDO
 * only (D12), internal :8080 URLs never followed, errors per spec "Errors".
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Mpi/MpiSearchTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\MemoryTokenStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiException;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPatientParser;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiSearchService;

require_once __DIR__ . '/../bootstrap.php';

const CEDULA_SYSTEM = 'https://digital.msp.gob.do/fhir/sid/cedula';
const SECOND_SURNAME_URL = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO';

function service(FakeTransport $transport): MpiSearchService
{
    $settings = new ConnectionSettings(
        'https://169.58.127.30:5000',
        ['token' => '/auth/token', 'fhir' => '/fhir', 'publish' => '/transaction', 'search' => '/DocumentReference', 'retrieve' => '/documents/{id}'],
        'client-a',
        'secret-a',
        false,
        10,
        30
    );
    $client = new DorHttpClient($settings, $transport, new MemoryTokenStore(), static fn(): int => 1_000_000);
    return new MpiSearchService($client, new MpiPatientParser(CEDULA_SYSTEM, SECOND_SURNAME_URL), CEDULA_SYSTEM);
}

function token(): HttpResult
{
    return HttpResult::response(200, json_encode(['access_token' => 'fake-token', 'token_type' => 'Bearer', 'expires_in' => 900]));
}

// Query building.
check(MpiSearchService::identifierQuery(CEDULA_SYSTEM, '40269418327') === ['identifier' => CEDULA_SYSTEM . '|40269418327'], 'identifier query is system|value');
check(MpiSearchService::normaliseIdentifier(' 402-6941832-7 ') === '40269418327', 'dashes and spaces removed from the cédula');
check(MpiSearchService::normaliseIdentifier('') === null, 'empty cédula rejected');
check(MpiSearchService::normaliseIdentifier('4026|x') === null, 'pipe and symbols rejected');
check(MpiSearchService::normaliseIdentifier(str_repeat('1', 65)) === null, 'over 64 characters rejected');

// Search by cédula with the recorded response.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, fixture('mpi-searchset-cedula-40269418327.json')));
$patients = service($transport)->searchByIdentifier('40269418327');
$request = $transport->requests[1];
check(
    $request->method === 'GET' && $request->url === 'https://169.58.127.30:5000/fhir/Patient?identifier=https%3A%2F%2Fdigital.msp.gob.do%2Ffhir%2Fsid%2Fcedula%7C40269418327',
    'only identifier={system}|{value} is sent, on the configured base URL'
);
check(count($transport->requests) === 2, 'one token request and one search, nothing else followed');
check(count($patients) === 1, 'one patient parsed');
$p = $patients[0];
check($p->mpiId === '1674', 'MPI id 1674');
check($p->given === ['prueba final', 'bundle'] && $p->givenNames() === 'prueba final bundle', 'given names kept in order');
check($p->family === 'bundless', 'family name');
check($p->secondSurname === '', 'no extension, no second surname (never split)');
check($p->identifierSystem === CEDULA_SYSTEM && $p->identifierValue === '40269418327' && $p->identifierType === 'CED', 'national identifier and type');
check($p->gender === 'female' && $p->birthDate === '2001-01-25', 'gender and birth date');
check($p->address['state'] === 'Distrito Nacional' && $p->address['country'] === 'DO', 'province and country');
check($p->phone === '8495550138' && $p->phoneUse === 'mobile' && $p->email === 'daniel.prueba916@example.com', 'phone and email');

// Internal URLs are ignored: the parser never reads link or fullUrl.
$bundle = json_decode(fixture('mpi-searchset-cedula-40269418327.json'), true);
check(str_contains($bundle['entry'][0]['fullUrl'], ':8080') && str_contains($bundle['link'][0]['url'], ':8080'), 'fixture carries the internal :8080 URLs');
$bundle['entry'][0]['fullUrl'] = 'http://169.58.127.30:8080/fhir/Patient/9999';
$parser = new MpiPatientParser(CEDULA_SYSTEM, SECOND_SURNAME_URL);
check($parser->parseSearchset($bundle)[0]->mpiId === '1674', 'MPI id comes from Patient.id, not from fullUrl');

// Read uses base URL plus Patient.id.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, json_encode($bundle['entry'][0]['resource'])));
$read = service($transport)->read('1674');
check($transport->requests[1]->url === 'https://169.58.127.30:5000/fhir/Patient/1674', 'read built from settings plus Patient.id');
check($read->mpiId === '1674', 'read returns the patient');
checkThrows(fn() => service(new FakeTransport())->read('http://169.58.127.30:8080/fhir/Patient/1674'), \InvalidArgumentException::class, 'a URL is not accepted as MPI id');
checkThrows(fn() => service(new FakeTransport())->read('../x'), \InvalidArgumentException::class, 'path tricks rejected');

// Second surname from SegundoApellidoDO only (D12).
$withSecond = $parser->parsePatient(json_decode(fixture('mpi-search-patient-second-surname.json'), true));
check($withSecond->secondSurname === 'Gómez', 'second surname from the extension');
check($withSecond->family === 'Pérez de la Rosa', 'compound first surname kept whole');
check($withSecond->address['street'] === 'Calle Principal 456' && $withSecond->address['city'] === 'Santo Domingo', 'street and city');
$otherUrl = new MpiPatientParser(CEDULA_SYSTEM, 'https://example.org/other-extension');
check($otherUrl->parsePatient(json_decode(fixture('mpi-search-patient-second-surname.json'), true))->secondSurname === '', 'extension URL is a setting; another URL is not read');

// Identifier of another system: shown as returned, never matched.
$uuidPatient = ['resourceType' => 'Patient', 'id' => '1673', 'identifier' => [['system' => 'urn:ietf:rfc:3986', 'value' => '364e4859-aa7f-4c4f']], 'name' => [['family' => 'Bundle 3', 'given' => ['Prueba Desde']]]];
$u = $parser->parsePatient($uuidPatient);
check($u->displayIdentifier === '364e4859-aa7f-4c4f' && !$u->hasNationalIdentifier(), 'UUID identifier shown, not treated as cédula');

// Empty searchset is not an error.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, fixture('mpi-search-empty-searchset.json')));
check(service($transport)->searchByIdentifier('00019980317') === [], 'empty searchset gives no rows');

// HTTP errors.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(400, fixture('operation-outcome-invalid-birthdate.json')));
try {
    service($transport)->searchByIdentifier('40269418327');
    check(false, '400 throws');
} catch (MpiException $e) {
    check($e->httpStatus === 400 && count($e->issues) >= 1 && $e->path === '/fhir/Patient', '400 carries OperationOutcome issues and path');
}
$transport = (new FakeTransport())->queue(token(), HttpResult::response(404, ''));
try {
    service($transport)->read('1674');
    check(false, '404 throws');
} catch (MpiException $e) {
    check($e->httpStatus === 404 && $e->operation === 'read', '404 on read is patient not found');
}
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, '{"resourceType":"OperationOutcome"}'));
checkThrows(fn() => service($transport)->searchByIdentifier('40269418327'), MpiException::class, 'a 200 that is not a searchset is an error');
$transport = (new FakeTransport())->queue(token(), HttpResult::failed(HttpResult::FAIL_READ_TIMEOUT, 'timeout'));
checkThrows(fn() => service($transport)->searchByIdentifier('40269418327'), DorClientException::class, 'timeout surfaces as DorClientException');

// Error messages per spec "Errors".
$catalogue = \OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue::fromFeatureArrays(
    (new \OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays('settings.php')
);
$describe = static fn(\Throwable $e): array => \OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiMessages::describe($e, $catalogue, '2026-12-08 10:00:00');
$m = $describe(new MpiException('search', '/fhir/Patient', 400, [['severity' => 'error', 'code' => 'processing', 'diagnostics' => 'bad', 'expression' => 'Patient.birthDate']]));
check($m['http_status'] === 400 && count($m['issues']) === 1 && str_contains($m['title'], '400'), '400: code and OperationOutcome issues');
check(str_contains($describe(new MpiException('read', '/fhir/Patient/9', 404))['detail'], 'Patient not found'), '404 on read: patient not found');
check(str_contains($describe(new MpiException('search', '/fhir/Patient', 401))['detail'], 'client_secret'), '401: credentials hint');
$m = $describe(new MpiException('search', '/fhir/Patient', 502));
check(str_contains($m['detail'], 'GET /fhir/Patient') && str_contains($m['detail'], '2026-12-08 10:00:00') && !str_contains($m['detail'], '40269418327'), '5xx: request name and time, no identifier value');
$m = $describe(new DorClientException(HttpResult::FAIL_READ_TIMEOUT, 'request', '/fhir', ['read_timeout']));
check(str_contains($m['detail'], '/fhir') && str_contains($m['detail'], 'Read timeout'), 'timeout: path and setting to check');
