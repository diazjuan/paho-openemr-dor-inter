<?php

/**
 * Reads the ITI-65 answer (spec F5 step 6, "Identifier Rules").
 *
 * Success is a 2xx answer with no error or fatal issue. Ids come from the
 * transaction-response entries: response.location "DocumentReference/{id}"
 * gives index_id, "Bundle/{id}" gives bundle_id, and a returned
 * DocumentReference with content.attachment.url gives document_id. Entries
 * are also matched by position with the request (List, DocumentReference,
 * Bundle, Patient) when the location has no type. An id that is not shaped
 * like a FHIR id is dropped, never stored. A missing id is not an error:
 * Verificar can learn it from ITI-67.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\OperationOutcomeParser;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentIdResolver;

final class TransactionResponseParser
{
    /** FHIR id rule (R4 "id" type): letters, digits, "-" and ".", 1 to 64 characters. */
    public const FHIR_ID = '/^[A-Za-z0-9\-.]{1,64}$/';

    /** Resource types of the request entries, in order (TransactionBuilder). */
    public const REQUEST_ORDER = ['List', 'DocumentReference', 'Bundle', 'Patient'];

    /** Entries looked at; the request has four. */
    private const MAX_ENTRIES = 20;
    private const JSON_DEPTH = 512;

    /**
     * @param int    $status HTTP status of the answer.
     * @param string $body   Raw body.
     * @return array{ok: bool, http_status: int, index_id: string, bundle_id: string, document_id: string,
     *               issues: list<array>}
     */
    public static function parse(int $status, string $body): array
    {
        $result = ['ok' => false, 'http_status' => $status, 'index_id' => '', 'bundle_id' => '', 'document_id' => '', 'issues' => []];
        $data = json_decode($body, true, self::JSON_DEPTH);
        $data = is_array($data) ? $data : [];
        $result['issues'] = OperationOutcomeParser::parse($body);
        if (($data['resourceType'] ?? null) === 'Bundle') {
            $result = self::readEntries($data, $result);
        }
        $hasError = self::hasError($result['issues']);
        $result['ok'] = $status >= 200 && $status < 300 && !$hasError;
        return $result;
    }

    /**
     * @param list<array> $issues Parsed issues.
     * @return bool True when one issue is error or fatal.
     */
    public static function hasError(array $issues): bool
    {
        foreach ($issues as $issue) {
            if (in_array($issue['severity'] ?? '', ['error', 'fatal'], true)) {
                return true;
            }
        }
        return false;
    }

    private static function readEntries(array $bundle, array $result): array
    {
        $entries = array_slice((array)($bundle['entry'] ?? []), 0, self::MAX_ENTRIES);
        foreach (array_values($entries) as $position => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $response = is_array($entry['response'] ?? null) ? $entry['response'] : [];
            if (is_array($response['outcome'] ?? null)) {
                $result['issues'] = array_merge($result['issues'], OperationOutcomeParser::parse((string)json_encode($response['outcome'])));
            }
            if (self::entryFailed($response)) {
                $result['issues'][] = ['severity' => 'error', 'code' => 'processing', 'diagnostics' => 'Entry status ' . mb_substr((string)$response['status'], 0, 40), 'expression' => 'Bundle.entry[' . $position . ']'];
            }
            [$type, $id] = self::location((string)($response['location'] ?? ''), self::REQUEST_ORDER[$position] ?? '');
            $resource = is_array($entry['resource'] ?? null) ? $entry['resource'] : [];
            if ($type === '' && isset($resource['resourceType'])) {
                $type = (string)$resource['resourceType'];
                $id = self::fhirId((string)($resource['id'] ?? ''));
            }
            $result = self::assign($result, $type, $id, $resource);
        }
        return $result;
    }

    private static function assign(array $result, string $type, string $id, array $resource): array
    {
        if ($type === 'DocumentReference') {
            $result['index_id'] = $result['index_id'] ?: $id;
            $url = (string)($resource['content'][0]['attachment']['url'] ?? '');
            $documentId = $url === '' || str_starts_with($url, 'urn:') ? null : DocumentIdResolver::fromAttachmentUrl($url);
            $result['document_id'] = $result['document_id'] ?: (string)$documentId;
        }
        if ($type === 'Bundle') {
            $result['bundle_id'] = $result['bundle_id'] ?: $id;
        }
        return $result;
    }

    /**
     * @param string $location    response.location, for example "DocumentReference/12/_history/1" or a full URL.
     * @param string $defaultType Type of the request entry at the same position.
     * @return array{0: string, 1: string} Type and id; ['', ''] when nothing usable.
     */
    public static function location(string $location, string $defaultType): array
    {
        $path = (string)parse_url(trim($location), PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', $path), static fn(string $s): bool => $s !== ''));
        $history = array_search('_history', $segments, true);
        if ($history !== false) {
            $segments = array_slice($segments, 0, (int)$history);
        }
        $count = count($segments);
        if ($count >= 2 && preg_match('/^[A-Z][A-Za-z]+$/', $segments[$count - 2]) === 1) {
            return [$segments[$count - 2], self::fhirId($segments[$count - 1])];
        }
        if ($count === 1 && $defaultType !== '') {
            return [$defaultType, self::fhirId($segments[0])];
        }
        return ['', ''];
    }

    private static function entryFailed(array $response): bool
    {
        $status = (int)substr(trim((string)($response['status'] ?? '')), 0, 3);
        return $status >= 300;
    }

    private static function fhirId(string $id): string
    {
        return preg_match(self::FHIR_ID, $id) === 1 ? $id : '';
    }
}
