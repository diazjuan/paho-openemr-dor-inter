<?php

/**
 * A response received from the platform after authentication.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class DorResponse
{
    /** JSON nesting accepted when decoding; FHIR Bundles are deep but bounded. */
    private const JSON_DEPTH = 512;

    /**
     * @param int                   $status    HTTP status.
     * @param array<string, string> $headers   Lowercase header name => value.
     * @param string                $body      Raw body.
     * @param int                   $elapsedMs Time of the final exchange, in milliseconds.
     * @param bool                  $retried   True when a 401 forced one token refresh and retry.
     */
    public function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        public readonly int $elapsedMs,
        public readonly bool $retried = false
    ) {
    }

    /** @return bool True for 2xx. */
    public function isSuccess(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * @return array|null Decoded JSON object, or null when the body is not JSON.
     */
    public function json(): ?array
    {
        $data = json_decode($this->body, true, self::JSON_DEPTH);
        return is_array($data) ? $data : null;
    }

    /**
     * @return list<array{severity: string, code: string, diagnostics: string, expression: string}>
     */
    public function issues(): array
    {
        return OperationOutcomeParser::parse($this->body);
    }
}
