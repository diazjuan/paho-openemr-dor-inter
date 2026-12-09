<?php

/**
 * Turns an ITI-67 or ITI-68 failure into translated text (spec "Errors").
 *
 * Transport and token failures reuse ConnectionMessages (step, path,
 * settings to check). HTTP answers get a hint by status: 401/403
 * credentials, 404 not found, 400/422 the OperationOutcome table, 5xx a note
 * to report the request name and time.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;

final class DocumentMessages
{
    /**
     * @param \Throwable        $error     DorClientException, DocumentException or InvalidArgumentException.
     * @param SettingsCatalogue $catalogue Used to name settings by their label.
     * @param string            $time      Request time shown in 5xx notes.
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
        if ($error instanceof DocumentException) {
            $title = $error->operation === 'search'
                ? sprintf(xl('The document search (ITI-67) answered with HTTP %s'), $error->httpStatus)
                : sprintf(xl('The document retrieve (ITI-68) answered with HTTP %s'), $error->httpStatus);
            return ['title' => $title, 'detail' => self::httpHint($error, $time), 'issues' => $error->issues, 'http_status' => $error->httpStatus];
        }
        if ($error instanceof \InvalidArgumentException) {
            return ['title' => xl('Invalid request'), 'detail' => xl('The document is not in the list of this patient. Open the list again.'), 'issues' => [], 'http_status' => 0];
        }
        return ['title' => xl('Unexpected error'), 'detail' => xl('See the OpenEMR error log.'), 'issues' => [], 'http_status' => 0];
    }

    private static function httpHint(DocumentException $error, string $time): string
    {
        $status = $error->httpStatus;
        $request = $error->operation === 'search' ? 'ITI-67 GET ' . $error->path : 'ITI-68 GET ' . $error->path;
        return match (true) {
            $status === 401 || $status === 403 => xl('The platform refused the credentials or the token. Check client_id and client_secret in Configuration.'),
            $status === 404 => $error->operation === 'retrieve'
                ? xl('Document not found in the repository.')
                : sprintf(xl('Path not found: %s. Check the search path in Configuration.'), $error->path),
            $status === 400 || $status === 422 => xl('The platform rejected the request. See the details below.'),
            $status >= 500 => sprintf(xl('Server error. Report the request %s and the time %s to the platform team.'), $request, $time),
            $status >= 200 && $status < 300 => xl('The answer is not the expected FHIR document.'),
            default => sprintf(xl('Request: %s.'), $request),
        };
    }
}
