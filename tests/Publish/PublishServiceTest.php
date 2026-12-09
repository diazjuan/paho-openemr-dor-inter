<?php

/**
 * PublishService with a stubbed HTTP transport and stubbed DB functions
 * (issue 11): ITI-65 POST to {base}{publish path} with a Bearer token, one
 * history row per attempt (success or error) with the four ids apart, spec
 * "Errors" (network failure, 401 with one refresh and retry, 404, 400/422,
 * 5xx), double submit and running lock, no token or secret stored.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Publish/PublishServiceTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish {

    /** In-memory paio_dor_publication: rows by id, plus the lock flag. */
    $GLOBALS['__pub'] = ['rows' => [], 'locked' => false, 'released' => 0];

    function sqlInsert($sql, $params = [])
    {
        $row = array_combine(PublicationRepository::FIELDS, $params);
        $row['id'] = count($GLOBALS['__pub']['rows']) + 1;
        $row['attempted_at'] = '2026-12-08 10:00:0' . $row['id'];
        $GLOBALS['__pub']['rows'][$row['id']] = $row;
        return $row['id'];
    }

    function sqlQuery($sql, $params = [])
    {
        if (str_contains($sql, 'GET_LOCK')) {
            return ['got' => $GLOBALS['__pub']['locked'] ? 0 : 1];
        }
        if (str_contains($sql, 'RELEASE_LOCK')) {
            $GLOBALS['__pub']['released']++;
            return ['released' => 1];
        }
        if (str_contains($sql, 'submit_key = ?')) {
            foreach ($GLOBALS['__pub']['rows'] as $row) {
                if ($row['submit_key'] === $params[0]) {
                    return $row;
                }
            }
            return false;
        }
        if (str_contains($sql, 'WHERE id = ? AND pid = ?')) {
            $row = $GLOBALS['__pub']['rows'][$params[0]] ?? null;
            return ($row !== null && (int)$row['pid'] === (int)$params[1]) ? $row : false;
        }
        throw new \LogicException('Unexpected query ' . $sql);
    }

    function sqlStatement($sql, $params = [])
    {
        if (str_starts_with($sql, 'UPDATE')) {
            $row = &$GLOBALS['__pub']['rows'][$params[5]];
            $row['verify_status'] = $params[0];
            $row['index_id'] = $row['index_id'] ?? ($params[2] ?: null);
            $row['document_id'] = $row['document_id'] ?? ($params[4] ?: null);
            return true;
        }
        $rows = array_values(array_filter($GLOBALS['__pub']['rows'], static fn($r) => (int)$r['pid'] === (int)$params[0]));
        return array_reverse($rows);
    }

    function sqlFetchArray(&$result)
    {
        return array_shift($result) ?? false;
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit {

    $GLOBALS['__audit'] = [];

    function sqlInsert($sql, $params = [])
    {
        $GLOBALS['__audit'][] = $params;
        return count($GLOBALS['__audit']);
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionSettings;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorHttpClient;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\MemoryTokenStore;
    use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublicationRepository;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishMessages;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishOptions;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishPage;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\TransactionBuilder;

    require_once __DIR__ . '/../bootstrap.php';

    const BASE = 'https://169.58.127.30:5000';
    const SECRET = 'secret-test-value';
    const TOKEN = 'eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiJ0ZXN0In0.c2lnbmF0dXJl';

    function service(FakeTransport $transport, string $sender = 'SENDER-TEST'): PublishService
    {
        $settings = new ConnectionSettings(
            BASE,
            ['token' => '/auth/token', 'fhir' => '/fhir', 'publish' => '/transaction', 'search' => '/DocumentReference', 'retrieve' => '/documents/{id}'],
            'client-test',
            SECRET,
            false,
            10,
            30
        );
        $client = new DorHttpClient($settings, $transport, new MemoryTokenStore(), static fn(): int => 1_000_000);
        $options = new PublishOptions('https://digital.msp.gob.do/fhir/conectaton/StructureDefinition', 'https://digital.msp.gob.do/fhir/sid/institucion-emisora', $sender, 'https://digital.msp.gob.do/identifiers/organization', 'ORG-TEST-001', 'Hospital de prueba', true, 20);
        return new PublishService($client, new PublicationRepository(), new TransactionBuilder($options));
    }

    function token(string $value = TOKEN): HttpResult
    {
        return HttpResult::response(200, (string)json_encode(['access_token' => $value, 'token_type' => 'Bearer', 'expires_in' => 900]));
    }

    function attempt(array $overrides = []): array
    {
        $options = IpsFixtures::options();
        $chart = IpsFixtures::chart($options, null, ['salbutamol inhalado' => 'R03AC02']);
        $document = (new IpsBuilder($options, IpsFixtures::uuids()))->build($chart, IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
        return $overrides + [
            'pid' => 101, 'user_id' => 5, 'encounter' => null, 'document' => $document, 'can_publish' => true,
            'submit_key' => bin2hex(random_bytes(16)), 'timestamp' => IpsFixtures::TIMESTAMP,
        ];
    }

    function lastRow(): array
    {
        return end($GLOBALS['__pub']['rows']);
    }

    // Success with the recorded answer.
    $transport = (new FakeTransport())->queue(token(), HttpResult::response(200, fixture('publish-iti65-200-transaction-response.json')));
    $result = service($transport)->publish(attempt());
    check($result['outcome'] === PublishService::DONE && $result['ok'] === true && $result['id'] === 1, 'success stored as row 1');
    $post = $transport->requests[1];
    check($post->method === 'POST' && $post->url === BASE . '/transaction', 'ITI-65 POST to {base}{publish path}');
    check($post->headers['Authorization'] === 'Bearer ' . TOKEN && $post->headers['Content-Type'] === 'application/fhir+json', 'Bearer token and FHIR JSON');
    $sent = json_decode((string)$post->body, true);
    check($sent['type'] === 'transaction' && count($sent['entry']) === 4, 'body is the BundleTransaccDO');
    $row = lastRow();
    check($row['status'] === 'ok' && $row['http_status'] === 200, 'row status ok, HTTP 200');
    check($row['index_id'] === '1678' && $row['bundle_id'] === 'c73c1c32e96dcce4eba35e0a0560717b1a8a9167' && $row['document_id'] === null, 'four ids in separate columns (documentId unknown until Verificar)');
    check($row['document_identifier'] === $sent['entry'][2]['resource']['identifier']['value'], 'document identifier stored');
    check($row['master_identifier'] === $sent['entry'][1]['resource']['masterIdentifier']['value'], 'masterIdentifier stored');
    check($row['request_hash'] === hash('sha256', (string)$post->body), 'request hash of the body sent');
    check($row['message'] === PublishMessages::OK && $row['user_id'] === 5 && $row['pid'] === 101, 'message, user and patient');
    check($GLOBALS['__pub']['released'] === 1, 'lock released');
    check(end($GLOBALS['__audit'])[1] === 'ips_publish' && end($GLOBALS['__audit'])[4] === 'ok', 'audit row ok');

    // Double click: same key returns the first attempt, nothing sent.
    $same = attempt(['submit_key' => $row['submit_key']]);
    $transport = new FakeTransport();
    $again = service($transport)->publish($same);
    check($again['outcome'] === PublishService::DUPLICATE && $again['id'] === 1 && $transport->requests === [], 'second POST of the same form sends nothing');
    // Running publish of the same chart.
    $GLOBALS['__pub']['locked'] = true;
    $busy = service($transport = new FakeTransport())->publish(attempt());
    check($busy['outcome'] === PublishService::BUSY && $transport->requests === [] && count($GLOBALS['__pub']['rows']) === 1, 'publish refused while another one runs');
    $GLOBALS['__pub']['locked'] = false;

    // Forced error with the recorded OperationOutcome.
    $transport = (new FakeTransport())->queue(token(), HttpResult::response(400, fixture('publish-iti65-400-operation-outcome.json')));
    $result = service($transport)->publish(attempt());
    $row = lastRow();
    check($result['ok'] === false && $row['status'] === 'error' && $row['http_status'] === 400, '400 stored as error row');
    $issues = json_decode($row['outcome_issues'], true);
    check($issues[0]['severity'] === 'error' && $issues[0]['code'] === 'processing', 'OperationOutcome issues stored');
    check($row['message'] === PublishMessages::REJECTED && $row['index_id'] === null, 'rejected message, no ids');
    check(end($GLOBALS['__audit'])[4] === 'error', 'audit row error');

    // 401: one token refresh and one retry, then the error.
    $transport = (new FakeTransport())->queue(token('tok-first-AAA'), HttpResult::response(401, ''), token('tok-second-BBB'), HttpResult::response(401, ''));
    service($transport)->publish(attempt());
    check(count($transport->requests) === 4 && $transport->requests[3]->headers['Authorization'] === 'Bearer tok-second-BBB', '401: new token once, request retried once');
    check(lastRow()['message'] === PublishMessages::AUTH && lastRow()['http_status'] === 401, '401 after retry stored with the credentials message');
    $transport = (new FakeTransport())->queue(token('tok-first-AAA'), HttpResult::response(401, ''), token('tok-second-BBB'), HttpResult::response(200, fixture('publish-iti65-200-transaction-response.json')));
    check(service($transport)->publish(attempt())['ok'] === true, '401 then success after refresh is a success');

    // 404, 5xx, token rejected, network failure, timeout.
    service((new FakeTransport())->queue(token(), HttpResult::response(404, 'Not Found')))->publish(attempt());
    check(lastRow()['message'] === PublishMessages::NOT_FOUND, '404: publish path message');
    service((new FakeTransport())->queue(token(), HttpResult::response(500, (string)json_encode(['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'fatal', 'code' => 'exception', 'diagnostics' => 'boom']]]))))->publish(attempt());
    check(lastRow()['message'] === PublishMessages::SERVER && json_decode(lastRow()['outcome_issues'], true)[0]['diagnostics'] === 'boom', '500: report message and diagnostics');
    service((new FakeTransport())->queue(HttpResult::response(401, (string)json_encode(['error' => 'invalid_client']))))->publish(attempt());
    check(lastRow()['message'] === PublishMessages::AUTH_TOKEN && lastRow()['http_status'] === 401, 'token refused: credentials message');
    service((new FakeTransport())->queue(token(), HttpResult::failed(HttpResult::FAIL_CONNECT, 'connection refused')))->publish(attempt());
    $row = lastRow();
    $where = json_decode($row['outcome_issues'], true);
    check($row['status'] === 'error' && $row['http_status'] === 0 && $row['message'] === PublishMessages::NETWORK, 'network failure stored as error, HTTP 0');
    check(str_contains(end($where)['diagnostics'], 'Step: request; path: /transaction; settings: base_url'), 'network failure names step, path and setting');
    service((new FakeTransport())->queue(token(), HttpResult::failed(HttpResult::FAIL_READ_TIMEOUT)))->publish(attempt());
    check(lastRow()['message'] === PublishMessages::TIMEOUT && str_contains(lastRow()['outcome_issues'], 'read_timeout'), 'timeout names the timeout setting');

    // Nothing sent when blocked or without sender.
    $transport = new FakeTransport();
    service($transport)->publish(attempt(['can_publish' => false]));
    check($transport->requests === [] && lastRow()['message'] === PublishMessages::BLOCKED && lastRow()['status'] === 'error', 'blocked preview: nothing sent, error row');
    service($transport, '')->publish(attempt());
    check($transport->requests === [] && lastRow()['message'] === PublishMessages::NO_SENDER, 'empty sender: nothing sent, error row');
    checkThrows(static fn() => service(new FakeTransport())->publish(attempt(['submit_key' => 'x'])), \InvalidArgumentException::class, 'malformed submit key refused');
    checkThrows(static fn() => service(new FakeTransport())->publish(attempt(['pid' => 0])), \InvalidArgumentException::class, 'pid 0 refused');

    // No token or secret in any stored row or audit message.
    $stored = json_encode([$GLOBALS['__pub']['rows'], $GLOBALS['__audit']]);
    check(!str_contains($stored, TOKEN) && !str_contains($stored, 'tok-first-AAA') && !str_contains($stored, 'tok-second-BBB') && !str_contains($stored, SECRET) && !str_contains($stored, 'Bearer'), 'no token or secret stored');

    // History rows for the publish screen.
    $history = array_map([PublishPage::class, 'display'], (new PublicationRepository())->history(101, 20));
    check(count($history) === count($GLOBALS['__pub']['rows']) && $history[0]['id'] === lastRow()['id'], 'history lists every attempt, newest first');
    check($history[count($history) - 1]['ok'] === true && $history[count($history) - 1]['index_id'] === '1678', 'first attempt shown as ok with its index id');
    $errorRow = array_values(array_filter($history, static fn($h) => (int)$h['http_status'] === 400))[0];
    check($errorRow['ok'] === false && $errorRow['issues'][0]['code'] === 'processing', 'error row shows its issues');
    check((new PublicationRepository())->history(0, 20) === [], 'no history without a patient');
    check((new PublicationRepository())->find(1, 999) === null, 'a row of another chart is not returned');
}
