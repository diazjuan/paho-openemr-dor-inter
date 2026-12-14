<?php

/**
 * English sources (translated with xl() at display) for each publish
 * outcome, following spec "Errors". The stored message is always one of these
 * constants, so it can be translated; variable detail (step, path, settings,
 * HTTP status) goes into the issues list shown under it.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Publish;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;

final class PublishMessages
{
    public const OK = 'Published.';
    public const OK_NO_IDS = 'Published. The platform returned no ids; use Verify to find the document.';
    public const BLOCKED = 'Publishing is blocked. Resolve the warnings of the preview first.';
    public const NO_SENDER = 'The sender (sourceId) value is not set in Configuration.';
    public const INVALID_DOCUMENT = 'The document could not be assembled for sending.';
    public const CONFIG = 'Connection settings are incomplete. Check the settings listed below in Configuration.';
    public const AUTH_TOKEN = 'The platform rejected the credentials when requesting the token. Check client_id and client_secret in Configuration.';
    public const AUTH = 'The platform refused the credentials or the token, also after one token refresh. Check client_id and client_secret in Configuration.';
    public const NOT_FOUND = 'Publish path not found (HTTP 404). Check the publish path in Configuration.';
    public const REJECTED = 'The platform rejected the document. See the issues below.';
    public const ANSWERED_ERRORS = 'The platform answered with errors.';
    public const SERVER = 'Server error on the platform. Report the request ITI-65 and the time of this attempt to the platform team.';
    public const DUPLICATE = 'Duplicate record error';
    public const UNEXPECTED = 'Unexpected answer from the platform.';
    public const TIMEOUT = 'The platform did not answer in time. Check the timeouts and the base URL in Configuration.';
    public const NETWORK = 'Could not connect to the platform. Check the base URL in Configuration and the network.';
    public const TLS = 'TLS certificate error. Check the setting to verify the TLS certificate and the base URL.';
    public const INVALID_RESPONSE = 'The platform answer could not be read.';
    public const INTERNAL = 'Publishing failed inside OpenEMR. See the OpenEMR error log.';

    /** Every message, for the translation coverage test. */
    public const ALL = [
        self::OK, self::OK_NO_IDS, self::BLOCKED, self::NO_SENDER, self::INVALID_DOCUMENT, self::CONFIG, self::AUTH_TOKEN,
        self::AUTH, self::NOT_FOUND, self::REJECTED, self::ANSWERED_ERRORS, self::SERVER, self::DUPLICATE, self::UNEXPECTED,
        self::TIMEOUT, self::NETWORK, self::TLS, self::INVALID_RESPONSE, self::INTERNAL,
    ];

    /**
     * @param array $parsed TransactionResponseParser::parse() result.
     * @return string One of the constants.
     */
    public static function forResponse(array $parsed): string
    {
        $status = (int)$parsed['http_status'];
        return match (true) {
            $parsed['ok'] && $parsed['index_id'] === '' && $parsed['document_id'] === '' => self::OK_NO_IDS,
            (bool)$parsed['ok'] => self::OK,
            $status === 401 || $status === 403 => self::AUTH,
            $status === 404 => self::NOT_FOUND,
            $status === 400 || $status === 422 => self::REJECTED,
            $status === 409 && self::isAmbiguousPatient($parsed['issues']) => self::DUPLICATE,
            $status >= 500 => self::SERVER,
            $status >= 200 && $status < 300 => self::ANSWERED_ERRORS,
            default => self::UNEXPECTED,
        };
    }

    /**
     * The document registry holds several Patient records with the same
     * identifier. The platform has no code of its own for this, only the text
     * "Identificador ambiguo para Patient" (DR platform, 2026-12-13).
     *
     * @param list<array> $issues Parsed OperationOutcome issues.
     * @return bool True when one issue says so.
     */
    private static function isAmbiguousPatient(array $issues): bool
    {
        foreach ($issues as $issue) {
            if (preg_match('/ambiguo.*\bPatient\b/iu', (string)($issue['diagnostics'] ?? '')) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param DorClientException $error Failure before an answer could be used.
     * @return array{message: string, issues: list<array>} Issues: platform issues plus one row naming the step,
     *         the path and the settings to check.
     */
    public static function forClientError(DorClientException $error): array
    {
        $message = match ($error->kind) {
            DorClientException::KIND_CONFIG => self::CONFIG,
            DorClientException::KIND_AUTH => self::AUTH_TOKEN,
            DorClientException::KIND_INVALID_RESPONSE => self::INVALID_RESPONSE,
            HttpResult::FAIL_CONNECT_TIMEOUT, HttpResult::FAIL_READ_TIMEOUT => self::TIMEOUT,
            HttpResult::FAIL_TLS => self::TLS,
            DorClientException::KIND_HTTP => self::UNEXPECTED,
            default => self::NETWORK,
        };
        $where = [
            'severity' => 'error',
            'code' => $error->kind,
            'diagnostics' => 'Step: ' . $error->step . '; path: ' . $error->path
                . ($error->httpStatus > 0 ? '; HTTP ' . $error->httpStatus : '')
                . ($error->settingKeys !== [] ? '; settings: ' . implode(', ', $error->settingKeys) : ''),
            'expression' => '',
        ];
        return ['message' => $message, 'issues' => array_merge($error->issues, [$where])];
    }
}
