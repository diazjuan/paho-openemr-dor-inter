<?php

/**
 * "Probar conexión": request a token, then run GET {fhir}/Patient?_count=1
 * (spec F1). The home status badge runs the same check.
 *
 * Returns a plain result array the page renders; never throws for platform
 * problems, so the screen always has something to show.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class ConnectionTester
{
    private DorHttpClient $client;

    public function __construct(DorHttpClient $client)
    {
        $this->client = $client;
    }

    /**
     * @param bool $forceNewToken True for "Probar conexión" (checks the credentials
     *                            now); false for the home badge (reuses a valid token).
     * @return array{
     *   ok: bool, step: string, kind: string, http_status: int, path: string, host: string,
     *   latency_ms: int, token_ms: int, fhir_ms: int, token_reused: bool,
     *   setting_keys: list<string>, issues: list<array>
     * } step is "token" or "fhir" for the failing step, "" on success.
     */
    public function run(bool $forceNewToken): array
    {
        $result = $this->emptyResult();
        $started = hrtime(true);
        try {
            $token = $this->client->token($forceNewToken);
            $result['token_ms'] = $token['elapsed_ms'];
            $result['token_reused'] = $token['reused'];
            $response = $this->client->get(ConnectionSettings::FHIR, 'Patient', ['_count' => '1']);
            $result['fhir_ms'] = $response->elapsedMs;
            $result['http_status'] = $response->status;
            $result = $this->checkFhirResponse($result, $response);
        } catch (DorClientException $e) {
            if ($e->kind !== DorClientException::KIND_CONFIG) {
                // Missing settings are an expected state on a new install; only real failures are logged.
                error_log('[PAIO DOR] ' . $e->getMessage());
            }
            $result = array_merge($result, [
                'step' => $e->step === 'token' ? 'token' : 'fhir',
                'kind' => $e->kind,
                'http_status' => $e->httpStatus,
                'path' => $e->path,
                'setting_keys' => $e->settingKeys,
                'issues' => $e->issues,
            ]);
        }
        $result['latency_ms'] = (int)round((hrtime(true) - $started) / 1e6);
        return $result;
    }

    private function checkFhirResponse(array $result, DorResponse $response): array
    {
        $result['path'] = $this->client->settings()->path(ConnectionSettings::FHIR) . '/Patient';
        if (!$response->isSuccess()) {
            $result['step'] = 'fhir';
            $result['kind'] = DorClientException::KIND_HTTP;
            $result['issues'] = $response->issues();
            $result['setting_keys'] = match (true) {
                $response->status === 401 || $response->status === 403 => ['client_id', 'client_secret'],
                $response->status === 404 => ['fhir_path'],
                default => ['base_url'],
            };
            return $result;
        }
        $json = $response->json();
        if (($json['resourceType'] ?? null) !== 'Bundle') {
            $result['step'] = 'fhir';
            $result['kind'] = DorClientException::KIND_INVALID_RESPONSE;
            $result['setting_keys'] = ['base_url', 'fhir_path'];
            return $result;
        }
        $result['ok'] = true;
        return $result;
    }

    private function emptyResult(): array
    {
        return [
            'ok' => false,
            'step' => '',
            'kind' => '',
            'http_status' => 0,
            'path' => '',
            'host' => $this->client->settings()->hostLabel(),
            'latency_ms' => 0,
            'token_ms' => 0,
            'fhir_ms' => 0,
            'token_reused' => false,
            'setting_keys' => [],
            'issues' => [],
        ];
    }
}
