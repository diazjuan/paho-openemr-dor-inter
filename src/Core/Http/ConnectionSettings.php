<?php

/**
 * Immutable connection values for DorHttpClient, read from the Connection
 * settings group.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class ConnectionSettings
{
    /** Endpoint names, one per configurable path (spec "Configuration Catalogue"). */
    public const TOKEN = 'token';
    public const FHIR = 'fhir';
    public const PUBLISH = 'publish';
    public const SEARCH = 'search';
    public const RETRIEVE = 'retrieve';
    public const ENDPOINTS = [self::TOKEN, self::FHIR, self::PUBLISH, self::SEARCH, self::RETRIEVE];

    /** Setting key behind each endpoint path, named in error messages. */
    public const PATH_SETTING = [
        self::TOKEN => 'token_path',
        self::FHIR => 'fhir_path',
        self::PUBLISH => 'publish_path',
        self::SEARCH => 'search_path',
        self::RETRIEVE => 'retrieve_path',
    ];

    /**
     * @param string                $baseUrl        Platform base URL without trailing slash.
     * @param array<string, string> $paths          Endpoint name => path starting with "/".
     * @param string                $clientId       Platform client_id.
     * @param string                $clientSecret   Platform client_secret (plain, kept in memory only).
     * @param bool                  $verifyTls      Check the server certificate.
     * @param int                   $connectTimeout Seconds to wait for the TCP and TLS handshake, >= 1.
     * @param int                   $readTimeout    Seconds to wait for the whole response, >= 1.
     */
    public function __construct(
        public readonly string $baseUrl,
        public readonly array $paths,
        public readonly string $clientId,
        public readonly string $clientSecret,
        public readonly bool $verifyTls,
        public readonly int $connectTimeout,
        public readonly int $readTimeout
    ) {
    }

    /**
     * @param string $endpoint One of ENDPOINTS.
     * @return string The configured path.
     * @throws \InvalidArgumentException For an unknown endpoint.
     */
    public function path(string $endpoint): string
    {
        if (!in_array($endpoint, self::ENDPOINTS, true)) {
            throw new \InvalidArgumentException('Unknown platform endpoint: ' . $endpoint);
        }
        return (string)($this->paths[$endpoint] ?? '');
    }

    /**
     * Base URL without the scheme, for status display ("169.58.127.30:5000").
     *
     * @return string Host and optional port.
     */
    public function hostLabel(): string
    {
        $host = (string)parse_url($this->baseUrl, PHP_URL_HOST);
        $port = parse_url($this->baseUrl, PHP_URL_PORT);
        return $port ? $host . ':' . $port : $host;
    }
}
