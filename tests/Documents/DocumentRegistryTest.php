<?php

/**
 * ITI-67 and ITI-68 through DorHttpClient with recorded responses: query
 * shape, the 4 LAB documents of cédula 40269418327, documentId taken from
 * content.attachment.url, internal ports never called, the four ids kept
 * apart, errors per spec "Errors" (OperationOutcome, one token refresh on 401).
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Documents/DocumentRegistryTest.php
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
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentException;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentIdResolver;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentReferenceParser;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRegistryService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRetrieveService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentTypes;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NetworkDocumentsService;

require_once __DIR__ . '/../bootstrap.php';

const CEDULA_SYSTEM = 'https://digital.msp.gob.do/fhir/sid/cedula';
const BASE = 'https://169.58.127.30:5000';
const LAB_ID = 'cdbf8eb209f027dd2148220777af1fc7db995ebe';

function client(FakeTransport $transport): DorHttpClient
{
    $settings = new ConnectionSettings(
        BASE,
        ['token' => '/auth/token', 'fhir' => '/fhir', 'publish' => '/transaction', 'search' => '/DocumentReference', 'retrieve' => '/documents/{id}'],
        'client-a',
        'secret-a',
        false,
        10,
        30
    );
    return new DorHttpClient($settings, $transport, new MemoryTokenStore(), static fn(): int => 1_000_000);
}

function token(string $value = 'fake-token'): HttpResult
{
    return HttpResult::response(200, json_encode(['access_token' => $value, 'token_type' => 'Bearer', 'expires_in' => 900]));
}

function registry(FakeTransport $transport): DocumentRegistryService
{
    return new DocumentRegistryService(client($transport), new DocumentReferenceParser());
}

/** No request may go to an internal port (spec "Identifier Rules"). */
function noInternalPort(FakeTransport $transport): bool
{
    foreach ($transport->requests as $request) {
        if (preg_match('#:(8080|808[3-7])(/|$)#', $request->url) === 1 || !str_starts_with($request->url, BASE . '/')) {
            return false;
        }
    }
    return true;
}

// Types and statuses (settings received_document_types and status_filter).
check(DocumentTypes::typeFilter(['IPS', 'LAB']) === 'http://loinc.org|60591-5,http://loinc.org|11502-2', 'type filter: one LOINC token per enabled type');
check(DocumentTypes::typeFilter(['LAB']) === 'http://loinc.org|11502-2', 'type filter with LAB only');
checkThrows(static fn() => DocumentTypes::typeFilter([]), \InvalidArgumentException::class, 'no type enabled refused');
check(DocumentTypes::statuses('all') === ['current', 'superseded'], 'status "all" is two requests');
checkThrows(static fn() => DocumentTypes::statuses('current,superseded'), \InvalidArgumentException::class, 'unknown status filter refused');
checkThrows(static fn() => DocumentRegistryService::queries(CEDULA_SYSTEM, '4026|9', ['LAB'], 'current'), \InvalidArgumentException::class, 'identifier with a pipe refused');

// ITI-67 with the recorded searchset (2026-12-08).
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, fixture('documents-iti67-cedula-40269418327.json')));
$documents = registry($transport)->search(CEDULA_SYSTEM, '40269418327', ['IPS', 'LAB'], 'current');
check(
    $transport->requests[1]->url === BASE . '/DocumentReference?patient.identifier=https%3A%2F%2Fdigital.msp.gob.do%2Ffhir%2Fsid%2Fcedula%7C40269418327'
        . '&status=current&type=http%3A%2F%2Floinc.org%7C60591-5%2Chttp%3A%2F%2Floinc.org%7C11502-2',
    'ITI-67 URL: patient.identifier, status and type on the configured base'
);
check(count($transport->requests) === 2, 'one token request and one search, no paging link followed');
check(count($documents) === 4, 'four documents listed');
check(array_unique(array_map(static fn($d) => $d->typeCode, $documents)) === ['11502-2'], 'all four are LAB 11502-2');
check($documents[0]->indexId === '1413' && $documents[0]->documentId === LAB_ID, 'newest first: index 1413, document cdbf8eb2...');
check($documents[0]->date === '2026-11-30T13:54:49+00:00' && $documents[0]->status === 'current', 'date and status kept');
check(array_map(static fn($d) => $d->indexId, $documents) === ['1413', '1411', '1372', '1369'], 'sorted by date, newest first');
foreach ($documents as $d) {
    check(strlen($d->documentId) === 40 && $d->documentId !== $d->indexId && !str_contains($d->documentId, '/'), 'documentId ' . $d->documentId . ' is the 40-char retrieval id, not the index id');
}
check($documents[0]->organization === '', 'DR index sends no author or custodian');
check(DocumentTypes::label('11502-2', 'Laboratory report') === 'Laboratory report (LAB)', 'LAB label');

// documentId extraction and internal ports.
check(DocumentIdResolver::fromAttachmentUrl(BASE . '/documents/' . LAB_ID) === LAB_ID, 'id from the platform ITI-68 URL');
foreach ([8080, 8083, 8084, 8085, 8086, 8087] as $port) {
    check(DocumentIdResolver::fromAttachmentUrl('http://169.58.127.30:' . $port . '/fhir/Bundle/' . LAB_ID) === LAB_ID, 'id extracted from a :' . $port . ' URL');
}
check(DocumentIdResolver::fromAttachmentUrl('http://x/documents/..') === null, 'dot segment refused');
check(DocumentIdResolver::fromAttachmentUrl('http://x/documents/a%2Fb') === null, 'encoded slash refused');
check(DocumentIdResolver::fromAttachmentUrl('') === null, 'empty URL gives no id');

$internal = json_decode(fixture('documents-iti67-cedula-40269418327.json'), true);
$internal['entry'][0]['resource']['content'][0]['attachment']['url'] = 'http://169.58.127.30:8084/fhir/Bundle/' . LAB_ID;
$internal['link'] = [['relation' => 'next', 'url' => 'http://fhir-registry:8080/fhir?_getpages=x']];
$transport = (new FakeTransport())->queue(
    token(),
    HttpResult::response(200, json_encode($internal)),
    HttpResult::response(200, fixture('documents-iti68-lab-cdbf8eb2.json'))
);
$client = client($transport);
$found = (new DocumentRegistryService($client, new DocumentReferenceParser()))->search(CEDULA_SYSTEM, '40269418327', ['LAB'], 'current');
$fromInternal = array_values(array_filter($found, static fn($d) => $d->indexId === '1369'))[0];
(new DocumentRetrieveService($client))->retrieve($fromInternal->documentId);
check($fromInternal->documentId === LAB_ID, 'documentId taken from a :8084 attachment URL');
check($transport->requests[2]->url === BASE . '/documents/' . LAB_ID, 'ITI-68 rebuilt from settings, the :8084 URL is not called');
check(noInternalPort($transport), 'no request to ports 8080 or 8083 to 8087');

// Four ids kept apart in the seen rows.
$seen = new MemoryDocumentSeenRepository();
$transport = (new FakeTransport())->queue(
    token(),
    HttpResult::response(200, fixture('documents-iti67-cedula-40269418327.json')),
    HttpResult::response(200, fixture('documents-iti68-lab-cdbf8eb2.json'))
);
$client = client($transport);
$service = new NetworkDocumentsService(new DocumentRegistryService($client, new DocumentReferenceParser()), new DocumentRetrieveService($client), $seen);
$listed = $service->listForPatient(['pid' => 7, 'system' => CEDULA_SYSTEM, 'value' => '40269418327'], ['IPS', 'LAB'], 'current', 1);
$row = $seen->find(7, LAB_ID);
check(count($seen->rows) === 4, 'each listed document recorded in paio_dor_document_seen');
check($row['index_id'] === '1413' && $row['document_id'] === LAB_ID && $row['bundle_id'] === LAB_ID && $row['first_seen_at'] === 'first', 'index_id, document_id and bundle_id in separate fields');
check($listed[0]->organization === 'Amadita Laboratorio Clínico', 'organization read from Composition.custodian of the document');
check(count($transport->requests) === 3, 'org lookup limited to the setting (1 read)');
check(noInternalPort($transport), 'list with lookups calls only the configured base');

// Organization remembered: no second read on the next visit.
$transport->queue(HttpResult::response(200, fixture('documents-iti67-cedula-40269418327.json')));
$again = $service->listForPatient(['pid' => 7, 'system' => CEDULA_SYSTEM, 'value' => '40269418327'], ['LAB'], 'current', 0);
check($again[0]->organization === 'Amadita Laboratorio Clínico' && count($transport->requests) === 4, 'stored organization reused without ITI-68');

// open() only for a listed document; ITI-68 view model.
checkThrows(static fn() => $service->open(8, LAB_ID), \InvalidArgumentException::class, 'document not listed for another chart is refused');
checkThrows(static fn() => $service->open(7, '../x'), \InvalidArgumentException::class, 'invalid documentId refused');
$transport->queue(HttpResult::response(200, fixture('documents-iti68-lab-cdbf8eb2.json')));
$opened = $service->open(7, LAB_ID);
check($opened['seen']['index_id'] === '1413' && $opened['document']['bundle_id'] === LAB_ID, 'open returns the seen row and the parsed document');

// Errors.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(400, '{"resourceType":"OperationOutcome","issue":[{"severity":"error","code":"invalid","diagnostics":"status no reconocido para DocumentReference."}]}'));
try {
    registry($transport)->search(CEDULA_SYSTEM, '40269418327', ['LAB'], 'current');
    check(false, '400 must throw');
} catch (DocumentException $e) {
    check($e->httpStatus === 400 && $e->operation === 'search' && $e->issues[0]['diagnostics'] === 'status no reconocido para DocumentReference.', '400: OperationOutcome issues kept for the table');
}
$transport = (new FakeTransport())->queue(token('t1'), HttpResult::response(401, ''), token('t2'), HttpResult::response(200, fixture('documents-iti67-cedula-40269418327.json')));
$afterRefresh = registry($transport)->search(CEDULA_SYSTEM, '40269418327', ['LAB'], 'current');
check(count($afterRefresh) === 4 && count($transport->requests) === 4, '401: one token refresh and one retry');
check($transport->requests[3]->headers['Authorization'] === 'Bearer t2', 'retry uses the new token');
$transport = (new FakeTransport())->queue(token('t1'), HttpResult::response(401, ''), token('t2'), HttpResult::response(401, ''));
try {
    registry($transport)->search(CEDULA_SYSTEM, '40269418327', ['LAB'], 'current');
    check(false, 'second 401 must throw');
} catch (DocumentException $e) {
    check($e->httpStatus === 401 && count($transport->requests) === 4, 'second 401 reported, no third attempt');
}
$transport = (new FakeTransport())->queue(token(), HttpResult::response(404, '{"error":"Document index not found"}'));
try {
    (new DocumentRetrieveService(client($transport)))->retrieve(str_repeat('0', 40));
    check(false, '404 must throw');
} catch (DocumentException $e) {
    check($e->httpStatus === 404 && $e->operation === 'retrieve' && $e->issues[0]['code'] === 'Document index not found', '404 on ITI-68 reported with the platform text');
}
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, fixture('mpi-search-empty-searchset.json')));
check(registry($transport)->search(CEDULA_SYSTEM, '00000000000', ['LAB'], 'current') === [], 'empty searchset is not an error');
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, '{"resourceType":"Bundle","type":"searchset","entry":[]}'), HttpResult::response(200, '{"resourceType":"Bundle","type":"searchset","entry":[]}'));
registry($transport)->search(CEDULA_SYSTEM, '40269418327', ['LAB'], 'all');
check(str_contains($transport->requests[1]->url, 'status=current') && str_contains($transport->requests[2]->url, 'status=superseded'), 'status "all" sends current then superseded');
$transport = (new FakeTransport())->queue(HttpResult::failed(HttpResult::FAIL_READ_TIMEOUT, 'timeout'));
checkThrows(static fn() => registry($transport)->search(CEDULA_SYSTEM, '40269418327', ['LAB'], 'current'), DorClientException::class, 'timeout surfaces as DorClientException');
