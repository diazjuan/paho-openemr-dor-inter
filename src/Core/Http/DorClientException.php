<?php

/**
 * Raised when a platform call cannot produce a usable response: missing
 * settings, network failure, timeout, TLS error, or a rejected token request.
 *
 * Carries what the screen needs to tell the user which step failed and which
 * setting to check (spec "Errors"). Never carries the token or the secret.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class DorClientException extends \RuntimeException
{
    /** Failure kinds. Transport kinds reuse HttpResult::FAIL_* values. */
    public const KIND_CONFIG = 'config';
    public const KIND_AUTH = 'auth';
    public const KIND_HTTP = 'http';
    public const KIND_INVALID_RESPONSE = 'invalid_response';

    /**
     * @param string       $kind        KIND_* or an HttpResult::FAIL_* value.
     * @param string       $step        "token" or "request".
     * @param string       $path        Configured path that was called, for display.
     * @param list<string> $settingKeys Settings the user should check.
     * @param int          $httpStatus  HTTP status when a response arrived, else 0.
     * @param list<array>  $issues      Parsed OperationOutcome or OAuth issues.
     * @param string       $logDetail   Technical detail for error_log only.
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $step,
        public readonly string $path,
        public readonly array $settingKeys,
        public readonly int $httpStatus = 0,
        public readonly array $issues = [],
        string $logDetail = ''
    ) {
        parent::__construct(trim("Platform call failed: $kind at $step $path. $logDetail"));
    }
}
