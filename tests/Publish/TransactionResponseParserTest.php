<?php

/**
 * ITI-65 answer parsing (issue 11) with the answers recorded on the DR test
 * platform on 2026-12-08 for test patient 40269418327: the 200
 * transaction-response (index id 1678, Bundle id c73c1c32...) and the 400
 * OperationOutcome of a forced error (Patient with an invalid birthDate and no
 * family name). Also location shapes and ids that must be dropped.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Publish/TransactionResponseParserTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\TransactionResponseParser;

require_once __DIR__ . '/../bootstrap.php';

const BUNDLE_ID = 'c73c1c32e96dcce4eba35e0a0560717b1a8a9167';

// Recorded success.
$ok = TransactionResponseParser::parse(200, fixture('publish-iti65-200-transaction-response.json'));
check($ok['ok'] === true && $ok['http_status'] === 200, 'recorded 200 transaction-response is a success');
check($ok['index_id'] === '1678', 'index_id from DocumentReference location');
check($ok['bundle_id'] === BUNDLE_ID, 'bundle_id from Bundle location');
check($ok['document_id'] === '', 'no documentId in the answer: left for Verificar, never guessed');
check($ok['index_id'] !== $ok['bundle_id'], 'ids kept apart');
check(count($ok['issues']) === 4 && array_unique(array_column($ok['issues'], 'severity')) === ['information'], 'four information issues from the entry outcomes');
check(PublishMessages::forResponse($ok) === PublishMessages::OK, 'message Published.');

// Recorded forced error.
$bad = TransactionResponseParser::parse(400, fixture('publish-iti65-400-operation-outcome.json'));
check($bad['ok'] === false && $bad['http_status'] === 400, 'recorded 400 is an error');
check(count($bad['issues']) === 1 && $bad['issues'][0]['severity'] === 'error' && $bad['issues'][0]['code'] === 'processing', 'OperationOutcome issue parsed');
check(str_contains($bad['issues'][0]['diagnostics'], 'HTTP 400'), 'diagnostics kept');
check($bad['index_id'] === '' && $bad['bundle_id'] === '', 'no ids on error');
check(PublishMessages::forResponse($bad) === PublishMessages::REJECTED, '400 message: rejected, see issues');

// 422 with expression.
$outcome = json_encode(['resourceType' => 'OperationOutcome', 'issue' => [
    ['severity' => 'error', 'code' => 'required', 'diagnostics' => 'Patient.name.family: minimum required = 1', 'expression' => ['Bundle.entry[2].resource.entry[1].resource.name[0]']],
]]);
$unprocessable = TransactionResponseParser::parse(422, $outcome);
check($unprocessable['issues'][0]['expression'] === 'Bundle.entry[2].resource.entry[1].resource.name[0]', 'expression kept');
check(PublishMessages::forResponse($unprocessable) === PublishMessages::REJECTED, '422 message: rejected');

// 2xx with an error outcome or a failed entry is not a success.
$twoHundredError = TransactionResponseParser::parse(200, $outcome);
check($twoHundredError['ok'] === false && PublishMessages::forResponse($twoHundredError) === PublishMessages::ANSWERED_ERRORS, '200 with an error issue is an error');
$failedEntry = json_encode(['resourceType' => 'Bundle', 'type' => 'transaction-response', 'entry' => [
    ['response' => ['status' => '201 Created', 'location' => 'List/1/_history/1']],
    ['response' => ['status' => '400 Bad Request']],
]]);
$partial = TransactionResponseParser::parse(200, $failedEntry);
check($partial['ok'] === false && $partial['issues'][0]['expression'] === 'Bundle.entry[1]', 'entry with status 400 makes the attempt an error');

// Other statuses (spec "Errors").
check(PublishMessages::forResponse(TransactionResponseParser::parse(401, '')) === PublishMessages::AUTH, '401 after retry: credentials message');
check(PublishMessages::forResponse(TransactionResponseParser::parse(404, 'Not Found')) === PublishMessages::NOT_FOUND, '404: publish path message');
$server = TransactionResponseParser::parse(502, (string)json_encode(['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'fatal', 'code' => 'exception', 'diagnostics' => 'upstream down']]]));
check(PublishMessages::forResponse($server) === PublishMessages::SERVER && $server['issues'][0]['diagnostics'] === 'upstream down', '5xx: code, diagnostics and report note');
$conflict = static fn(string $text): array => TransactionResponseParser::parse(409, (string)json_encode([
    'resourceType' => 'OperationOutcome',
    'issue' => [['severity' => 'error', 'code' => 'conflict', 'diagnostics' => $text]],
]));
$ambiguous = $conflict('Identificador ambiguo para Patient');
check(!$ambiguous['ok'] && PublishMessages::forResponse($ambiguous) === PublishMessages::DUPLICATE, '409 ambiguous Patient: duplicate record message');
check($ambiguous['issues'][0]['diagnostics'] === 'Identificador ambiguo para Patient', '409 keeps the detail of the platform');
check(PublishMessages::forResponse($conflict('Identificador ambiguo para Organization')) === PublishMessages::UNEXPECTED, '409 about another resource: unexpected answer');
check(PublishMessages::forResponse(TransactionResponseParser::parse(409, '')) === PublishMessages::UNEXPECTED, '409 without detail: unexpected answer');
check(PublishMessages::forResponse(TransactionResponseParser::parse(302, '')) === PublishMessages::UNEXPECTED, 'other status: unexpected answer');
$noIds = TransactionResponseParser::parse(201, (string)json_encode(['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'information', 'code' => 'informational', 'diagnostics' => 'stored']]]));
check($noIds['ok'] && PublishMessages::forResponse($noIds) === PublishMessages::OK_NO_IDS, 'success without ids asks to verify');
check(TransactionResponseParser::parse(200, 'not json')['ok'] === true, 'a 2xx body that is not JSON is still a success without ids');

// Location shapes.
check(TransactionResponseParser::location('DocumentReference/1678/_history/1', '') === ['DocumentReference', '1678'], 'relative location with history');
check(TransactionResponseParser::location('http://169.58.127.30:8080/fhir/Bundle/abc-1/_history/2', '') === ['Bundle', 'abc-1'], 'absolute location: id read, URL never called');
check(TransactionResponseParser::location('1678', 'DocumentReference') === ['DocumentReference', '1678'], 'bare id takes the type of the request entry');
check(TransactionResponseParser::location('DocumentReference/..%2F..', '')[1] === '', 'id with path characters dropped');
check(TransactionResponseParser::location('', 'List') === ['', ''], 'empty location');
$attachment = json_encode(['resourceType' => 'Bundle', 'type' => 'transaction-response', 'entry' => [
    ['response' => ['status' => '201', 'location' => 'List/1']],
    ['resource' => ['resourceType' => 'DocumentReference', 'id' => '77', 'content' => [['attachment' => ['url' => 'https://169.58.127.30:5000/documents/' . BUNDLE_ID]]]], 'response' => ['status' => '201']],
]]);
$withDoc = TransactionResponseParser::parse(200, $attachment);
check($withDoc['index_id'] === '77' && $withDoc['document_id'] === BUNDLE_ID, 'returned DocumentReference gives index id and documentId from the attachment URL');
