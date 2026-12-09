<?php

/**
 * Posts the IPS document Bundle to a remote FHIR $validate operation (setting
 * validate_url; the organizers' HAPI server is
 * http://169.58.127.30:8080/fhir/Bundle/$validate) and reads the
 * OperationOutcome (F5 step 4).
 *
 * This is not a platform call: the URL is a full URL given by the
 * administrator and no token is sent (the Postman request "Validar
 * BundleTransaccDO" uses no auth), so DorHttpClient is not used. TLS
 * verification and timeouts follow the connection settings.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpRequest;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\HttpTransport;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\OperationOutcomeParser;

final class RemoteValidator
{
    /** Failure kinds returned in 'error' (English sources for xl()). */
    public const ERROR_NO_URL = 'The remote $validate URL is not set.';
    public const ERROR_NETWORK = 'The validator did not answer. Check the remote $validate URL and the network.';
    public const ERROR_NO_OUTCOME = 'The validator answered without an OperationOutcome.';

    private HttpTransport $transport;
    private string $url;
    private bool $verifyTls;
    private int $connectTimeout;
    private int $readTimeout;

    /**
     * @param HttpTransport $transport      Transport (CurlTransport, or a fake in tests).
     * @param string        $url            Setting validate_url; empty disables the call.
     * @param bool          $verifyTls      Setting verify_tls.
     * @param int           $connectTimeout Seconds, at least 1.
     * @param int           $readTimeout    Seconds, at least 1.
     * @throws \InvalidArgumentException When a timeout is below 1 or the URL is not http(s).
     */
    public function __construct(HttpTransport $transport, string $url, bool $verifyTls, int $connectTimeout, int $readTimeout)
    {
        $url = trim($url);
        if ($url !== '' && preg_match('#^https?://#i', $url) !== 1) {
            throw new \InvalidArgumentException('The validator URL must start with http:// or https://');
        }
        if ($connectTimeout < 1 || $readTimeout < 1) {
            throw new \InvalidArgumentException('Timeouts must be at least one second');
        }
        $this->transport = $transport;
        $this->url = $url;
        $this->verifyTls = $verifyTls;
        $this->connectTimeout = $connectTimeout;
        $this->readTimeout = $readTimeout;
    }

    /** @return bool True when a URL is configured. */
    public function isConfigured(): bool
    {
        return $this->url !== '';
    }

    /** @return string The configured URL, for the result panel. */
    public function url(): string
    {
        return $this->url;
    }

    /**
     * @param array $bundle Document Bundle.
     * @return array{status: int, issues: list<array>, error: ?string, elapsed_ms: int}
     *         error is one of the ERROR_* sources, null when an OperationOutcome was read.
     *         A 4xx or 5xx carrying an OperationOutcome is a result, not an error.
     */
    public function validate(array $bundle): array
    {
        if ($this->url === '') {
            return ['status' => 0, 'issues' => [], 'error' => self::ERROR_NO_URL, 'elapsed_ms' => 0];
        }
        $body = json_encode($bundle, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            throw new \InvalidArgumentException('The Bundle cannot be encoded as JSON');
        }
        $result = $this->transport->send(new HttpRequest(
            'POST',
            $this->url,
            ['Content-Type' => 'application/fhir+json', 'Accept' => 'application/fhir+json'],
            $body,
            $this->verifyTls,
            $this->connectTimeout,
            $this->readTimeout
        ));
        return self::read($result);
    }

    private static function read(HttpResult $result): array
    {
        if ($result->failure !== null) {
            return ['status' => 0, 'issues' => [], 'error' => self::ERROR_NETWORK, 'elapsed_ms' => $result->elapsedMs];
        }
        $decoded = json_decode($result->body, true, 64);
        if (!is_array($decoded) || ($decoded['resourceType'] ?? '') !== 'OperationOutcome') {
            return ['status' => $result->status, 'issues' => [], 'error' => self::ERROR_NO_OUTCOME, 'elapsed_ms' => $result->elapsedMs];
        }
        return ['status' => $result->status, 'issues' => OperationOutcomeParser::parse($result->body), 'error' => null, 'elapsed_ms' => $result->elapsedMs];
    }
}
