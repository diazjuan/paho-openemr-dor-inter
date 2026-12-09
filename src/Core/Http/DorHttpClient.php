<?php

/**
 * The single HTTP client to the national platform (OpenHIM or Gazelle proxy).
 *
 * Owns, and is the only owner of: the base URL and paths, TLS verification,
 * timeouts, the access token and the Authorization header (spec
 * "Architecture"). No other class builds a platform URL; services ask this
 * class for an endpoint name plus a sub path.
 *
 * Token rules: requested from the token path with the client credentials,
 * kept in a TokenStore for at most 900 s (and never past the server's
 * expires_in), never written to the database, logs or audit. On HTTP 401 the
 * client fetches a new token once and retries the call once.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class DorHttpClient
{
    /** Longest token life accepted, in seconds (platform issues 900 s; spec "Security"). */
    public const MAX_TOKEN_TTL = 900;

    /** Seconds subtracted from the token life so it is not used at the edge of expiry. */
    public const EXPIRY_MARGIN = 30;

    /** Allowed characters of one sub path segment, for example "Patient", "1674", "$match". */
    private const SEGMENT_PATTERN = '/^[A-Za-z0-9\-_.$]+$/';

    /** Longest value accepted for a path placeholder such as {id}. */
    private const MAX_PARAM_LENGTH = 256;

    private ConnectionSettings $settings;
    private HttpTransport $transport;
    private TokenStore $tokens;

    /** @var \Closure(): int Current Unix time in seconds. */
    private \Closure $clock;

    public function __construct(ConnectionSettings $settings, HttpTransport $transport, TokenStore $tokens, ?\Closure $clock = null)
    {
        $this->settings = $settings;
        $this->transport = $transport;
        $this->tokens = $tokens;
        $this->clock = $clock ?? static fn(): int => time();
    }

    public function settings(): ConnectionSettings
    {
        return $this->settings;
    }

    /**
     * Build an absolute platform URL.
     *
     * @param string                          $endpoint   ConnectionSettings::TOKEN, FHIR, PUBLISH, SEARCH or RETRIEVE.
     * @param string                          $subPath    Segments appended after the endpoint path, for example "Patient/1674".
     * @param array<int|string, mixed>        $query      Name => value, or list of [name, value] pairs for repeated names.
     * @param array<string, string>           $pathParams Placeholder name => value, for example ['id' => '9a73...'].
     * @return string The URL.
     * @throws DorClientException       KIND_CONFIG when the base URL or the path is not set.
     * @throws \InvalidArgumentException When a sub path segment or placeholder value is not allowed.
     */
    public function url(string $endpoint, string $subPath = '', array $query = [], array $pathParams = []): string
    {
        $path = $this->settings->path($endpoint);
        if ($this->settings->baseUrl === '') {
            throw new DorClientException(DorClientException::KIND_CONFIG, 'request', $path, ['base_url']);
        }
        if ($path === '') {
            throw new DorClientException(DorClientException::KIND_CONFIG, 'request', $endpoint, [ConnectionSettings::PATH_SETTING[$endpoint]]);
        }
        $url = rtrim($this->settings->baseUrl, '/') . self::fillPlaceholders($path, $pathParams);
        if ($subPath !== '') {
            $url = rtrim($url, '/') . '/' . self::checkedSubPath($subPath);
        }
        $queryString = self::queryString($query);
        return $queryString === '' ? $url : $url . '?' . $queryString;
    }

    /**
     * True when $url points at the configured platform origin (scheme, host
     * and port). Used before following a URL returned by the platform, which
     * may point at internal ports such as 8080 (spec "Identifier Rules").
     *
     * @param string $url Absolute URL from a platform response.
     * @return bool
     */
    public function isPlatformUrl(string $url): bool
    {
        $base = parse_url($this->settings->baseUrl);
        $other = parse_url($url);
        if (!is_array($base) || !is_array($other)) {
            return false;
        }
        $origin = static fn(array $p): string => strtolower(($p['scheme'] ?? '') . '://' . ($p['host'] ?? '') . ':' . ($p['port'] ?? ''));
        return $origin($base) === $origin($other);
    }

    /**
     * Authenticated GET.
     *
     * @param string $endpoint   See url().
     * @param string $subPath    See url().
     * @param array  $query      See url().
     * @param array  $pathParams See url().
     * @param string $accept     Accept header.
     * @return DorResponse Any HTTP status; non-2xx is for the caller to interpret.
     * @throws DorClientException On missing settings, transport failure or a rejected token request.
     */
    public function get(string $endpoint, string $subPath = '', array $query = [], array $pathParams = [], string $accept = 'application/fhir+json'): DorResponse
    {
        $url = $this->url($endpoint, $subPath, $query, $pathParams);
        return $this->sendAuthorised('GET', $endpoint, $url, ['Accept' => $accept], null);
    }

    /**
     * Authenticated POST.
     *
     * @param string $endpoint    See url().
     * @param string $body        Request body, usually FHIR JSON.
     * @param string $subPath     See url().
     * @param string $contentType Content-Type header.
     * @return DorResponse Any HTTP status; non-2xx is for the caller to interpret.
     * @throws DorClientException On missing settings, transport failure or a rejected token request.
     */
    public function post(string $endpoint, string $body, string $subPath = '', string $contentType = 'application/fhir+json'): DorResponse
    {
        $url = $this->url($endpoint, $subPath);
        $headers = ['Accept' => 'application/fhir+json', 'Content-Type' => $contentType];
        return $this->sendAuthorised('POST', $endpoint, $url, $headers, $body);
    }

    /**
     * Return a valid access token, requesting one when none is stored.
     *
     * @param bool $forceNew Discard any stored token first ("Probar conexión").
     * @return array{token: string, elapsed_ms: int, reused: bool} elapsed_ms is 0 when reused.
     * @throws DorClientException KIND_CONFIG, KIND_AUTH, KIND_HTTP, KIND_INVALID_RESPONSE or a transport kind.
     */
    public function token(bool $forceNew = false): array
    {
        $this->requireCredentials();
        $scope = $this->tokenScope();
        if ($forceNew) {
            $this->tokens->clear();
        } else {
            $stored = $this->tokens->get($scope, ($this->clock)());
            if ($stored !== null) {
                return ['token' => $stored, 'elapsed_ms' => 0, 'reused' => true];
            }
        }
        return $this->requestToken($scope);
    }

    /**
     * @return array{token: string, elapsed_ms: int, reused: bool}
     */
    private function requestToken(string $scope): array
    {
        $path = $this->settings->path(ConnectionSettings::TOKEN);
        $body = json_encode(['client_id' => $this->settings->clientId, 'client_secret' => $this->settings->clientSecret]);
        if ($body === false) {
            throw new DorClientException(DorClientException::KIND_CONFIG, 'token', $path, ['client_id', 'client_secret']);
        }
        $headers = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
        $result = $this->transmit('POST', ConnectionSettings::TOKEN, $this->url(ConnectionSettings::TOKEN), $headers, $body, 'token');
        if ($result->status === 401 || $result->status === 403) {
            throw new DorClientException(DorClientException::KIND_AUTH, 'token', $path, ['client_id', 'client_secret'], $result->status, OperationOutcomeParser::parse($result->body));
        }
        if ($result->status < 200 || $result->status >= 300) {
            throw new DorClientException(DorClientException::KIND_HTTP, 'token', $path, ['base_url', 'token_path'], $result->status, OperationOutcomeParser::parse($result->body));
        }
        $data = json_decode($result->body, true, 8);
        $token = is_array($data) ? ($data['access_token'] ?? null) : null;
        if (!is_string($token) || $token === '') {
            throw new DorClientException(DorClientException::KIND_INVALID_RESPONSE, 'token', $path, ['base_url', 'token_path'], $result->status);
        }
        $lifetime = min(self::MAX_TOKEN_TTL, max(0, (int)($data['expires_in'] ?? self::MAX_TOKEN_TTL)));
        $this->tokens->put($scope, $token, ($this->clock)() + max(0, $lifetime - self::EXPIRY_MARGIN));
        return ['token' => $token, 'elapsed_ms' => $result->elapsedMs, 'reused' => false];
    }

    private function sendAuthorised(string $method, string $endpoint, string $url, array $headers, ?string $body): DorResponse
    {
        $headers['Authorization'] = 'Bearer ' . $this->token()['token'];
        $result = $this->transmit($method, $endpoint, $url, $headers, $body, 'request');
        if ($result->status !== 401) {
            return new DorResponse($result->status, $result->headers, $result->body, $result->elapsedMs);
        }
        // One refresh and one retry only: a second 401 is returned to the caller.
        $headers['Authorization'] = 'Bearer ' . $this->token(true)['token'];
        $retry = $this->transmit($method, $endpoint, $url, $headers, $body, 'request');
        return new DorResponse($retry->status, $retry->headers, $retry->body, $retry->elapsedMs, true);
    }

    private function transmit(string $method, string $endpoint, string $url, array $headers, ?string $body, string $step): HttpResult
    {
        $request = new HttpRequest($method, $url, $headers, $body, $this->settings->verifyTls, $this->settings->connectTimeout, $this->settings->readTimeout);
        $result = $this->transport->send($request);
        if ($result->failure === null) {
            return $result;
        }
        $path = $this->settings->path($endpoint);
        $settingKeys = match ($result->failure) {
            HttpResult::FAIL_CONNECT_TIMEOUT => ['connect_timeout', 'base_url'],
            HttpResult::FAIL_READ_TIMEOUT => ['read_timeout'],
            HttpResult::FAIL_TLS => ['verify_tls', 'base_url'],
            default => ['base_url'],
        };
        throw new DorClientException($result->failure, $step, $path, $settingKeys, 0, [], $result->detail);
    }

    private function requireCredentials(): void
    {
        $path = $this->settings->path(ConnectionSettings::TOKEN);
        if ($this->settings->clientId === '') {
            throw new DorClientException(DorClientException::KIND_CONFIG, 'token', $path, ['client_id']);
        }
        if ($this->settings->clientSecret === '') {
            throw new DorClientException(DorClientException::KIND_CONFIG, 'token', $path, ['client_secret']);
        }
    }

    /** A token is valid only for the base URL and credentials it was issued with. */
    private function tokenScope(): string
    {
        return hash('sha256', $this->settings->baseUrl . "\n" . $this->settings->clientId . "\n" . $this->settings->clientSecret);
    }

    private static function fillPlaceholders(string $path, array $pathParams): string
    {
        foreach ($pathParams as $name => $value) {
            $value = (string)$value;
            if ($value === '' || strlen($value) > self::MAX_PARAM_LENGTH) {
                throw new \InvalidArgumentException('Invalid value for path placeholder ' . $name);
            }
            $path = str_replace('{' . $name . '}', rawurlencode($value), $path);
        }
        if (str_contains($path, '{')) {
            throw new \InvalidArgumentException('Unfilled placeholder in platform path ' . $path);
        }
        return $path;
    }

    private static function checkedSubPath(string $subPath): string
    {
        $segments = explode('/', trim($subPath, '/'));
        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..' || preg_match(self::SEGMENT_PATTERN, $segment) !== 1) {
                throw new \InvalidArgumentException('Invalid platform sub path segment');
            }
        }
        return implode('/', $segments);
    }

    private static function queryString(array $query): string
    {
        $pairs = [];
        foreach ($query as $name => $value) {
            if (is_int($name) && is_array($value) && count($value) === 2) {
                [$name, $value] = array_values($value);
            }
            if (!is_scalar($value) || (string)$name === '') {
                throw new \InvalidArgumentException('Query parameters must be name => scalar or [name, scalar] pairs');
            }
            $pairs[] = rawurlencode((string)$name) . '=' . rawurlencode((string)$value);
        }
        return implode('&', $pairs);
    }
}
