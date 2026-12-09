<?php

/**
 * Verificar (issue 11 round trip) with a stubbed transport: ITI-67 for the
 * patient with type 60591-5 and status current, the entry found by
 * masterIdentifier, ITI-68 by its documentId, and the checks on document
 * identifier and patient. Values shaped like the publication of 2026-12-08
 * (index 1678). Also the translation of every stored message. Test data only.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Publish/VerifyServiceTest.php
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
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentException;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentReferenceParser;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRegistryService;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentRetrieveService;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\VerifyService;

require_once __DIR__ . '/../bootstrap.php';

const BASE = 'https://169.58.127.30:5000';
const CEDULA = ['system' => 'https://digital.msp.gob.do/fhir/sid/cedula', 'value' => '40269418327'];
const DOC_ID = 'c73c1c32e96dcce4eba35e0a0560717b1a8a9167';
const MASTER = 'urn:uuid:85bd61e7-9918-477c-a6be-70bea12b7b3c';
const DOC_IDENTIFIER = '395ac7c4-c00e-4e2d-93cc-1042f4f4bd14';

function verifier(FakeTransport $transport): VerifyService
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
    $client = new DorHttpClient($settings, $transport, new MemoryTokenStore(), static fn(): int => 1_000_000);
    return new VerifyService(new DocumentRegistryService($client, new DocumentReferenceParser()), new DocumentRetrieveService($client));
}

function searchset(string $master, string $status = 'current'): string
{
    $docRef = [
        'resourceType' => 'DocumentReference', 'id' => '1678', 'status' => $status, 'masterIdentifier' => ['value' => $master],
        'type' => ['coding' => [['system' => 'http://loinc.org', 'code' => '60591-5']]], 'date' => '2026-12-09T01:35:20+00:00',
        'content' => [['attachment' => ['contentType' => 'application/fhir+json', 'url' => BASE . '/documents/' . DOC_ID]]],
    ];
    return (string)json_encode(['resourceType' => 'Bundle', 'type' => 'searchset', 'entry' => [['resource' => $docRef]]]);
}

function document(string $identifier, string $cedula = '40269418327'): string
{
    return (string)json_encode(['resourceType' => 'Bundle', 'id' => DOC_ID, 'type' => 'document', 'identifier' => ['value' => $identifier], 'entry' => [
        ['resource' => ['resourceType' => 'Composition']],
        ['resource' => ['resourceType' => 'Patient', 'identifier' => [['system' => CEDULA['system'], 'value' => $cedula]]]],
    ]]);
}

function token(): HttpResult
{
    return HttpResult::response(200, (string)json_encode(['access_token' => 'tok-verify', 'expires_in' => 900]));
}

$row = ['id' => 1, 'status' => 'ok', 'index_id' => '1678', 'document_id' => null, 'master_identifier' => MASTER, 'document_identifier' => DOC_IDENTIFIER];

// Round trip found and matching.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, searchset(MASTER)), HttpResult::response(200, document(DOC_IDENTIFIER)));
$result = verifier($transport)->verify($row, CEDULA);
check(str_contains($transport->requests[1]->url, '/DocumentReference?patient.identifier=') && str_contains($transport->requests[1]->url, 'status=current')
    && str_contains($transport->requests[1]->url, 'type=http%3A%2F%2Floinc.org%7C60591-5'), 'ITI-67 with patient identifier, status current and type 60591-5');
check($transport->requests[2]->url === BASE . '/documents/' . DOC_ID, 'ITI-68 for the documentId of the found entry');
check($result['ok'] === true && $result['message'] === VerifyService::OK, 'verified');
check(count($result['checks']) === 6 && !in_array(false, array_column($result['checks'], 'ok'), true), 'six checks pass');
check($result['ids'] === ['index_id' => '1678', 'bundle_id' => DOC_ID, 'document_id' => DOC_ID], 'ids learnt for the row');

// Found by index id when the masterIdentifier is absent from the index.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, searchset('urn:uuid:other')), HttpResult::response(200, document(DOC_IDENTIFIER)));
check(verifier($transport)->verify($row, CEDULA)['ok'] === true, 'found by index id');

// Mismatches.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, searchset(MASTER)), HttpResult::response(200, document('another-identifier')));
$bad = verifier($transport)->verify($row, CEDULA);
check($bad['ok'] === false && $bad['message'] === VerifyService::MISMATCH, 'other document identifier: mismatch');
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, searchset(MASTER)), HttpResult::response(200, document(DOC_IDENTIFIER, '00000000000')));
check(verifier($transport)->verify($row, CEDULA)['message'] === VerifyService::MISMATCH, 'other patient: mismatch');
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, searchset(MASTER, 'superseded')), HttpResult::response(200, document(DOC_IDENTIFIER)));
check(verifier($transport)->verify($row, CEDULA)['ok'] === false, 'index status not current: not verified');

// Not listed, not published, no identifier.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(200, (string)json_encode(['resourceType' => 'Bundle', 'type' => 'searchset'])));
$missing = verifier($transport)->verify(['index_id' => '9', 'master_identifier' => 'urn:uuid:x'] + $row, CEDULA);
check($missing['message'] === VerifyService::NOT_LISTED && count($transport->requests) === 2, 'not listed: no ITI-68');
$transport = new FakeTransport();
check(verifier($transport)->verify(['status' => 'error'] + $row, CEDULA)['message'] === VerifyService::NOT_PUBLISHED && $transport->requests === [], 'error row: nothing called');
check(verifier($transport)->verify($row, null)['message'] === VerifyService::NO_IDENTIFIER && $transport->requests === [], 'no identifier: nothing called');

// Platform error is thrown for the page to describe.
$transport = (new FakeTransport())->queue(token(), HttpResult::response(500, ''));
checkThrows(static fn() => verifier($transport)->verify($row, CEDULA), DocumentException::class, 'ITI-67 500 thrown as DocumentException');

// Every stored message and label has a Spanish translation.
$spanish = require dirname(__DIR__, 2) . '/features/11-publish/translations.es.php';
$known = $spanish + (require dirname(__DIR__, 2) . '/features/08-documents/translations.es.php');
$sources = array_merge(PublishMessages::ALL, VerifyService::ALL, VerifyService::CHECKS, array_values(PublishPage::NOTICES));
$untranslated = array_values(array_filter($sources, static fn(string $s): bool => !isset($known[$s])));
foreach ($untranslated as $text) {
    echo 'MISSING ' . $text . PHP_EOL;
}
check($untranslated === [], 'every publish and verify message has a Spanish translation');
