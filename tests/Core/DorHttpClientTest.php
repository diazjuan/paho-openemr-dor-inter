<?php

/**
 * DorHttpClient: URL building, token expiry and storage, single retry on 401,
 * transport failures naming the setting to check. Uses FakeTransport with
 * recorded platform responses.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Core/DorHttpClientTest.php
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

require_once __DIR__ . '/../bootstrap.php';

function settings(array $override = []): ConnectionSettings
{
    $v = $override + [
        'base' => 'https://169.58.127.30:5000', 'id' => 'client-a', 'secret' => 'secret-a', 'tls' => false,
        'paths' => ['token' => '/auth/token', 'fhir' => '/fhir', 'publish' => '/transaction', 'search' => '/DocumentReference', 'retrieve' => '/documents/{id}'],
    ];
    return new ConnectionSettings($v['base'], $v['paths'], $v['id'], $v['secret'], $v['tls'], 10, 30);
}

function tokenOk(string $token = 'fake-token-1', int $expiresIn = 900): HttpResult
{
    return HttpResult::response(200, json_encode(['access_token' => $token, 'token_type' => 'Bearer', 'expires_in' => $expiresIn]));
}

$now = 1_000_000;
$clock = function () use (&$now): int {
    return $now;
};

// URL building: one place, from settings.
$client = new DorHttpClient(settings(), new FakeTransport(), new MemoryTokenStore(), $clock);
check($client->url('token') === 'https://169.58.127.30:5000/auth/token', 'token URL');
check($client->url('fhir', 'Patient', ['_count' => '1']) === 'https://169.58.127.30:5000/fhir/Patient?_count=1', 'FHIR search URL');
check(
    $client->url('fhir', 'Patient', ['identifier' => 'https://digital.msp.gob.do/fhir/sid/cedula|40269418327'])
    === 'https://169.58.127.30:5000/fhir/Patient?identifier=https%3A%2F%2Fdigital.msp.gob.do%2Ffhir%2Fsid%2Fcedula%7C40269418327',
    'identifier query encoded'
);
check($client->url('fhir', 'Patient', [['birthdate', 'ge2001-01-01'], ['birthdate', 'le2001-12-31']]) === 'https://169.58.127.30:5000/fhir/Patient?birthdate=ge2001-01-01&birthdate=le2001-12-31', 'repeated query names');
check($client->url('fhir', '$match') === 'https://169.58.127.30:5000/fhir/$match', '$match sub path');
check($client->url('retrieve', '', [], ['id' => 'cdbf8eb209f027dd2148220777af1fc7db995ebe']) === 'https://169.58.127.30:5000/documents/cdbf8eb209f027dd2148220777af1fc7db995ebe', 'retrieve URL fills {id}');
check($client->url('search', '', ['status' => 'current']) === 'https://169.58.127.30:5000/DocumentReference?status=current', 'search URL');
checkThrows(fn() => $client->url('retrieve'), \InvalidArgumentException::class, 'unfilled {id} rejected');
checkThrows(fn() => $client->url('fhir', '../admin'), \InvalidArgumentException::class, 'dot-dot sub path rejected');
checkThrows(fn() => $client->url('fhir', 'Patient?x=1'), \InvalidArgumentException::class, 'query in sub path rejected');
checkThrows(fn() => $client->url('nowhere'), \InvalidArgumentException::class, 'unknown endpoint rejected');
$proxy = new DorHttpClient(settings(['base' => 'https://gazelle.example.do/proxy']), new FakeTransport(), new MemoryTokenStore(), $clock);
check($proxy->url('fhir', 'Patient/1674') === 'https://gazelle.example.do/proxy/fhir/Patient/1674', 'base URL with a path (Gazelle proxy)');
check($client->isPlatformUrl('https://169.58.127.30:5000/documents/abc'), 'platform URL accepted');
check(!$client->isPlatformUrl('http://169.58.127.30:8080/fhir/Patient/1674'), 'internal HAPI 8080 URL refused');

// Token is requested once, then reused until it expires.
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(200, fixture('mpi-searchset-cedula-40269418327.json')), HttpResult::response(200, '{}'));
$store = new MemoryTokenStore();
$client = new DorHttpClient(settings(), $transport, $store, $clock);
$response = $client->get('fhir', 'Patient', ['identifier' => 'https://digital.msp.gob.do/fhir/sid/cedula|40269418327']);
check($response->status === 200 && $response->json()['total'] === 1, 'recorded MPI searchset returned');
check($transport->requests[0]->method === 'POST' && $transport->requests[0]->url === 'https://169.58.127.30:5000/auth/token', 'token requested first');
check(json_decode((string)$transport->requests[0]->body, true) === ['client_id' => 'client-a', 'client_secret' => 'secret-a'], 'token body carries the credentials');
check($transport->requests[1]->headers['Authorization'] === 'Bearer fake-token-1', 'bearer header set');
check($transport->requests[1]->verifyTls === false && $transport->requests[1]->connectTimeout === 10 && $transport->requests[1]->readTimeout === 30, 'TLS and timeouts from settings');
$client->get('fhir', 'Patient');
check(count($transport->requests) === 3, 'token reused within its life');

// Expiry: never beyond 900 s even if the server says more; margin applied.
$transport = (new FakeTransport())->queue(tokenOk('t-long', 3600));
$store = new MemoryTokenStore();
$client = new DorHttpClient(settings(), $transport, $store, $clock);
$client->token();
$scopeProbe = new \ReflectionMethod($client, 'tokenScope');
$scope = $scopeProbe->invoke($client);
check($store->get($scope, $now + DorHttpClient::MAX_TOKEN_TTL - DorHttpClient::EXPIRY_MARGIN - 1) === 't-long', 'token valid just before 900 s minus margin');
check($store->get($scope, $now + DorHttpClient::MAX_TOKEN_TTL) === null, 'token never used at or after 900 s');
$transport->queue(tokenOk('t-2'));
$now += DorHttpClient::MAX_TOKEN_TTL;
check($client->token()['token'] === 't-2' && count($transport->requests) === 2, 'expired token replaced by a new request');
$now = 1_000_000;

// Changing credentials invalidates the stored token (scope).
$other = new DorHttpClient(settings(['secret' => 'other']), (new FakeTransport())->queue(tokenOk('t-other')), $store, $clock);
check($other->token()['token'] === 't-other', 'token not shared across credentials');

// 401 on a call: one refresh, one retry.
$transport = (new FakeTransport())->queue(tokenOk('t-old'), HttpResult::response(401, ''), tokenOk('t-new'), HttpResult::response(200, '{"resourceType":"Bundle"}'));
$client = new DorHttpClient(settings(), $transport, new MemoryTokenStore(), $clock);
$response = $client->get('fhir', 'Patient');
check($response->status === 200 && $response->retried, '401 refreshed and retried once');
check(count($transport->requests) === 4 && $transport->requests[3]->headers['Authorization'] === 'Bearer t-new', 'retry uses the new token');

// A second 401 is returned, not retried again.
$transport = (new FakeTransport())->queue(tokenOk(), HttpResult::response(401, ''), tokenOk('t-2'), HttpResult::response(401, ''));
$client = new DorHttpClient(settings(), $transport, new MemoryTokenStore(), $clock);
$response = $client->get('fhir', 'Patient');
check($response->status === 401 && count($transport->requests) === 4, 'second 401 returned after exactly one retry');

// Token request rejected: auth failure with parsed OAuth error.
$transport = (new FakeTransport())->queue(HttpResult::response(401, fixture('token-401-invalid-client.json')));
$client = new DorHttpClient(settings(), $transport, new MemoryTokenStore(), $clock);
try {
    $client->get('fhir', 'Patient');
    check(false, 'wrong secret must throw');
} catch (DorClientException $e) {
    check($e->kind === DorClientException::KIND_AUTH && $e->httpStatus === 401 && $e->step === 'token', 'wrong secret: auth failure at token step');
    check($e->settingKeys === ['client_id', 'client_secret'], 'wrong secret: names the credential settings');
    check(($e->issues[0]['code'] ?? '') === 'invalid_client', 'OAuth error parsed');
    check(!str_contains($e->getMessage(), 'secret-a'), 'exception message carries no secret');
}

// Transport failures name the step, the path and the setting.
$cases = [
    [HttpResult::FAIL_CONNECT_TIMEOUT, ['connect_timeout', 'base_url']],
    [HttpResult::FAIL_READ_TIMEOUT, ['read_timeout']],
    [HttpResult::FAIL_CONNECT, ['base_url']],
    [HttpResult::FAIL_TLS, ['verify_tls', 'base_url']],
];
foreach ($cases as [$failure, $keys]) {
    $client = new DorHttpClient(settings(), (new FakeTransport())->queue(HttpResult::failed($failure, 'detail')), new MemoryTokenStore(), $clock);
    try {
        $client->token();
        check(false, "$failure must throw");
    } catch (DorClientException $e) {
        check($e->kind === $failure && $e->settingKeys === $keys && $e->path === '/auth/token' && $e->step === 'token', "$failure names " . implode(',', $keys));
    }
}

// Missing configuration fails before any network call.
$transport = new FakeTransport();
$client = new DorHttpClient(settings(['secret' => '']), $transport, new MemoryTokenStore(), $clock);
try {
    $client->token();
    check(false, 'missing secret must throw');
} catch (DorClientException $e) {
    check($e->kind === DorClientException::KIND_CONFIG && $e->settingKeys === ['client_secret'] && $transport->requests === [], 'missing secret: config error, no request');
}

// Token response without access_token.
$client = new DorHttpClient(settings(), (new FakeTransport())->queue(HttpResult::response(200, '{"foo":1}')), new MemoryTokenStore(), $clock);
checkThrows(fn() => $client->token(), DorClientException::class, 'token response without access_token rejected');
