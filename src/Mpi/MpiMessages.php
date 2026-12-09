<?php

/**
 * Turns an MPI failure into translated text for the screen (spec "Errors").
 *
 * Transport and token failures reuse ConnectionMessages, so they name the
 * step, the path and the settings to check. HTTP answers get a hint by status
 * class: 401/403 credentials, 404 not found, 400/422 the OperationOutcome,
 * 5xx a note to report the request name and time.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Mpi;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;

final class MpiMessages
{
    /**
     * @param \Throwable        $error     DorClientException, MpiException or ImportException.
     * @param SettingsCatalogue $catalogue Used to name settings by their label.
     * @param string            $time      Request time shown in 5xx notes, for example "2026-12-08 14:03:10".
     * @return array{title: string, detail: string, issues: list<array>, http_status: int}
     */
    public static function describe(\Throwable $error, SettingsCatalogue $catalogue, string $time): array
    {
        if ($error instanceof DorClientException) {
            $text = ConnectionMessages::describe([
                'ok' => false, 'kind' => $error->kind, 'step' => $error->step === 'token' ? 'token' : 'fhir',
                'path' => $error->path, 'setting_keys' => $error->settingKeys, 'http_status' => $error->httpStatus,
                'issues' => $error->issues, 'host' => '',
            ], $catalogue);
            return ['title' => $text['title'], 'detail' => $text['detail'], 'issues' => $text['issues'], 'http_status' => $text['http_status']];
        }
        if ($error instanceof MpiException) {
            return [
                'title' => sprintf(xl('The MPI answered with HTTP %s'), $error->httpStatus),
                'detail' => self::httpHint($error, $time),
                'issues' => $error->issues,
                'http_status' => $error->httpStatus,
            ];
        }
        if ($error instanceof ImportException) {
            $detail = trim(xl($error->getMessage()) . ' ' . implode('; ', $error->details));
            return ['title' => xl('The patient was not imported'), 'detail' => $detail, 'issues' => [], 'http_status' => 0];
        }
        return ['title' => xl('Unexpected error'), 'detail' => xl('See the OpenEMR error log.'), 'issues' => [], 'http_status' => 0];
    }

    private static function httpHint(MpiException $error, string $time): string
    {
        $status = $error->httpStatus;
        $request = match ($error->operation) {
            'read' => 'GET ' . $error->path,
            'match' => 'POST ' . $error->path,
            default => 'GET ' . $error->path . '?...',
        };
        return match (true) {
            $status === 401 || $status === 403 => xl('The platform refused the credentials or the token. Check client_id and client_secret in Configuration.'),
            $status === 404 => $error->operation === 'read' ? xl('Patient not found in the MPI.') : sprintf(xl('Path not found: %s. Check the MPI FHIR path in Configuration.'), $error->path),
            $status === 400 || $status === 422 => xl('The MPI rejected the request. See the details below.'),
            $status >= 500 => sprintf(xl('Server error. Report the request %s and the time %s to the platform team.'), $request, $time),
            $status >= 200 && $status < 300 => xl('The MPI answer is not the expected FHIR resource.'),
            default => sprintf(xl('Request: %s.'), $request),
        };
    }
}
