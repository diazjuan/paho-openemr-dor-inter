<?php

/**
 * Raw outcome of one HTTP exchange. Either a status code is set, or the
 * exchange failed before a response and failure says why.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class HttpResult
{
    /** Failure kinds a transport may report. */
    public const FAIL_CONNECT_TIMEOUT = 'connect_timeout';
    public const FAIL_READ_TIMEOUT = 'read_timeout';
    public const FAIL_CONNECT = 'connect';
    public const FAIL_TLS = 'tls';
    public const FAIL_OTHER = 'other';

    /**
     * @param int                   $status    HTTP status, 0 when the exchange failed.
     * @param array<string, string> $headers   Lowercase header name => value.
     * @param string                $body      Response body.
     * @param int                   $elapsedMs Wall time of the exchange in milliseconds.
     * @param string|null           $failure   One of the FAIL_* kinds, null on a response.
     * @param string                $detail    Transport error text for the log, never shown raw.
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        public readonly int $elapsedMs,
        public readonly ?string $failure = null,
        public readonly string $detail = ''
    ) {
    }

    /**
     * @param int    $status
     * @param string $body
     * @param array<string, string> $headers
     * @return self A response result (tests and transports).
     */
    public static function response(int $status, string $body, array $headers = [], int $elapsedMs = 1): self
    {
        return new self($status, $headers, $body, $elapsedMs);
    }

    /**
     * @param string $failure One of the FAIL_* kinds.
     * @param string $detail  Transport error text.
     * @return self A failed result.
     */
    public static function failed(string $failure, string $detail = '', int $elapsedMs = 1): self
    {
        return new self(0, [], '', $elapsedMs, $failure, $detail);
    }
}
