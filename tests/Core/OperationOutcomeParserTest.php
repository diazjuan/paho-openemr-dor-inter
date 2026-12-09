<?php

/**
 * OperationOutcomeParser with a recorded OperationOutcome, an OAuth error and
 * non-FHIR bodies.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Core/OperationOutcomeParserTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorResponse;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\OperationOutcomeParser;

require_once __DIR__ . '/../bootstrap.php';

$issues = OperationOutcomeParser::parse(fixture('operation-outcome-invalid-birthdate.json'));
check(count($issues) === 1, 'recorded outcome has one issue');
check($issues[0]['severity'] === 'error' && $issues[0]['code'] === 'processing', 'severity and code');
check(str_contains($issues[0]['diagnostics'], 'HAPI-1940'), 'diagnostics kept');

$withExpression = json_encode(['resourceType' => 'OperationOutcome', 'issue' => [
    ['severity' => 'error', 'code' => 'required', 'details' => ['text' => 'Missing name'], 'expression' => ['Patient.name', 'Patient.name.family']],
    ['severity' => 'warning', 'code' => 'informational', 'location' => ['Bundle.entry[0]']],
]]);
$issues = OperationOutcomeParser::parse($withExpression);
check($issues[0]['diagnostics'] === 'Missing name', 'details.text used when diagnostics is absent');
check($issues[0]['expression'] === 'Patient.name, Patient.name.family', 'expressions joined');
check($issues[1]['expression'] === 'Bundle.entry[0]', 'location used when expression is absent');

$many = ['resourceType' => 'OperationOutcome', 'issue' => array_fill(0, 80, ['severity' => 'error', 'code' => 'x'])];
check(count(OperationOutcomeParser::parse(json_encode($many))) === OperationOutcomeParser::MAX_ISSUES, 'issue count capped');

$oauth = OperationOutcomeParser::parse(fixture('token-401-invalid-client.json'));
check($oauth[0]['code'] === 'invalid_client', 'OAuth error object parsed');

check(OperationOutcomeParser::parse('') === [], 'empty body: no issues');
check(OperationOutcomeParser::parse('<html>502</html>') === [], 'HTML body: no issues');
check(OperationOutcomeParser::parse('{"resourceType":"Bundle"}') === [], 'non-outcome JSON: no issues');

$response = new DorResponse(400, [], fixture('operation-outcome-invalid-birthdate.json'), 5);
check(!$response->isSuccess() && count($response->issues()) === 1, 'DorResponse exposes parsed issues');
