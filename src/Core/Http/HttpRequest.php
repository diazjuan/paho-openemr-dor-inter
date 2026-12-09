<?php

/**
 * One outgoing HTTP request, already resolved to an absolute URL.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class HttpRequest
{
    /**
     * @param string                $method         GET or POST.
     * @param string                $url            Absolute URL.
     * @param array<string, string> $headers        Header name => value.
     * @param string|null           $body           Request body, null for none.
     * @param bool                  $verifyTls      Check the server certificate.
     * @param int                   $connectTimeout Seconds.
     * @param int                   $readTimeout    Seconds.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers,
        public readonly ?string $body,
        public readonly bool $verifyTls,
        public readonly int $connectTimeout,
        public readonly int $readTimeout
    ) {
    }
}
