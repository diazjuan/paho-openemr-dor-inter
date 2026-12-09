<?php

/**
 * Turns a ConnectionTester result into translated text for the screen.
 *
 * Every failure names the step, the path and the settings to check (spec
 * "Errors"). Uses xl(), so it runs inside OpenEMR or in tests with a stub.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;

final class ConnectionMessages
{
    /**
     * @param array             $result    Result of ConnectionTester::run().
     * @param SettingsCatalogue $catalogue Used to name settings by their label.
     * @return array{ok: bool, title: string, detail: string, badge: string, issues: list<array>, http_status: int}
     */
    public static function describe(array $result, SettingsCatalogue $catalogue): array
    {
        $host = (string)($result['host'] ?? '');
        if (!empty($result['ok'])) {
            return [
                'ok' => true,
                'title' => xl('Connection OK'),
                'detail' => sprintf(
                    xl('Token in %s ms, FHIR query in %s ms, total %s ms.'),
                    (int)$result['token_ms'],
                    (int)$result['fhir_ms'],
                    (int)$result['latency_ms']
                ),
                'badge' => xl('Connection OK') . ' · ' . $host . ' · ' . xl('valid token'),
                'issues' => [],
                'http_status' => (int)$result['http_status'],
            ];
        }
        return [
            'ok' => false,
            'title' => self::failureTitle($result),
            'detail' => self::failureDetail($result, $catalogue),
            'badge' => self::failureBadge($result, $host),
            'issues' => (array)($result['issues'] ?? []),
            'http_status' => (int)($result['http_status'] ?? 0),
        ];
    }

    private static function failureTitle(array $result): string
    {
        $status = (int)($result['http_status'] ?? 0);
        return match ((string)$result['kind']) {
            DorClientException::KIND_CONFIG => xl('Connection settings are incomplete'),
            DorClientException::KIND_AUTH => sprintf(xl('The platform rejected the credentials (HTTP %s)'), $status),
            HttpResult::FAIL_CONNECT_TIMEOUT, HttpResult::FAIL_READ_TIMEOUT => xl('The platform did not answer in time'),
            HttpResult::FAIL_CONNECT => xl('Could not connect to the platform'),
            HttpResult::FAIL_TLS => xl('TLS certificate error'),
            DorClientException::KIND_HTTP => sprintf(xl('The platform answered with HTTP %s'), $status),
            DorClientException::KIND_INVALID_RESPONSE => xl('The platform answered with an unexpected response'),
            default => xl('Connection failed'),
        };
    }

    private static function failureDetail(array $result, SettingsCatalogue $catalogue): string
    {
        $step = $result['step'] === 'token' ? xl('token request') : xl('FHIR query');
        $labels = [];
        foreach ((array)($result['setting_keys'] ?? []) as $key) {
            $labels[] = $catalogue->has($key) ? '«' . xl($catalogue->definition($key)['label']) . '»' : $key;
        }
        return sprintf(
            xl('Step: %s. Path: %s. Check the settings: %s.'),
            $step,
            (string)$result['path'],
            implode(', ', $labels)
        );
    }

    private static function failureBadge(array $result, string $host): string
    {
        if ($result['kind'] === DorClientException::KIND_CONFIG) {
            return xl('Not configured');
        }
        $status = (int)($result['http_status'] ?? 0);
        $suffix = $status > 0 ? ' · HTTP ' . $status : '';
        return xl('No connection') . ' · ' . $host . $suffix;
    }
}
