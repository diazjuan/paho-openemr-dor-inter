<?php

/**
 * ConnectionTester and ConnectionMessages: OK with latency, 401 credentials
 * message, timeout naming the setting, FHIR errors with OperationOutcome.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Core/ConnectionTesterTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionTester;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\MemoryTokenStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;

require_once __DIR__ . '/../bootstrap.php';

$catalogue = SettingsCatalogue::fromFeatureArrays((new FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays(FeatureRegistry::FILE_SETTINGS));

function tester(FakeTransport $transport, MemoryTokenStore $store = new MemoryTokenStore()): ConnectionTester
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
    return new ConnectionTester(new DorHttpClient($settings, $transport, $store));
}

$token = HttpResult::response(200, fixture('token-200-fake.json'), [], 120);

// OK path.
$transport = (new FakeTransport())->queue($token, HttpResult::response(200, '{"resourceType":"Bundle","type":"searchset"}', [], 340));
$result = tester($transport)->run(true);
check($result['ok'] && $result['token_ms'] === 120 && $result['fhir_ms'] === 340, 'OK with token and FHIR timings');
check($transport->requests[1]->url === 'https://169.58.127.30:5000/fhir/Patient?_count=1', 'runs GET {fhir}/Patient?_count=1');
$text = ConnectionMessages::describe($result, $catalogue);
check($text['ok'] && str_contains($text['detail'], '120') && str_contains($text['detail'], '340'), 'message shows latency');
check($text['badge'] === 'Connection OK · 169.58.127.30:5000 · valid token', 'badge text');

// Forced test discards a stored token; badge check reuses it.
$store = new MemoryTokenStore();
$transport = (new FakeTransport())->queue($token, HttpResult::response(200, '{"resourceType":"Bundle"}'), HttpResult::response(200, '{"resourceType":"Bundle"}'));
tester($transport, $store)->run(false);
$again = tester($transport, $store)->run(false);
check($again['ok'] && $again['token_reused'] && count($transport->requests) === 3, 'badge reuses a valid token');
$transport->queue($token, HttpResult::response(200, '{"resourceType":"Bundle"}'));
$forced = tester($transport, $store)->run(true);
check(!$forced['token_reused'] && count($transport->requests) === 5, 'Probar conexión requests a new token');

// Wrong secret: 401 at the token step.
$result = tester((new FakeTransport())->queue(HttpResult::response(401, fixture('token-401-invalid-client.json'))))->run(true);
$text = ConnectionMessages::describe($result, $catalogue);
check(!$result['ok'] && $result['step'] === 'token' && $result['http_status'] === 401, '401 at token step');
check($text['title'] === 'The platform rejected the credentials (HTTP 401)', '401 message');
check(str_contains($text['detail'], '«client_secret»') && str_contains($text['detail'], '/auth/token'), '401 detail names path and settings');
check($text['issues'][0]['code'] === 'invalid_client', '401 issues listed');

// Unreachable host: timeout names the setting.
$result = tester((new FakeTransport())->queue(HttpResult::failed(HttpResult::FAIL_CONNECT_TIMEOUT, 'Connection timed out')))->run(true);
$text = ConnectionMessages::describe($result, $catalogue);
check($text['title'] === 'The platform did not answer in time', 'timeout title');
check(str_contains($text['detail'], '«Connect timeout (seconds)»') && str_contains($text['detail'], '«Base URL»'), 'timeout names the settings to check');
check(str_contains($text['badge'], 'No connection'), 'timeout badge');

// FHIR step failure with an OperationOutcome.
$transport = (new FakeTransport())->queue($token, HttpResult::response(400, fixture('operation-outcome-invalid-birthdate.json')));
$result = tester($transport)->run(true);
check(!$result['ok'] && $result['step'] === 'fhir' && $result['http_status'] === 400 && count($result['issues']) === 1, 'FHIR 400 with parsed outcome');
$transport = (new FakeTransport())->queue($token, HttpResult::response(404, ''));
check(tester($transport)->run(true)['setting_keys'] === ['fhir_path'], 'FHIR 404 points at the FHIR path setting');
$transport = (new FakeTransport())->queue($token, HttpResult::response(200, '<html></html>'));
check(tester($transport)->run(true)['kind'] === 'invalid_response', 'non-FHIR 200 reported as unexpected');
