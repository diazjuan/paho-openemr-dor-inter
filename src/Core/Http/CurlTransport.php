<?php

/**
 * HttpTransport over the PHP curl extension.
 *
 * No curl_close(): it is deprecated in PHP 8.5 and has no effect since 8.0;
 * the handle is released when it goes out of scope.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class CurlTransport implements HttpTransport
{
    /** Largest response accepted, in bytes. A LAB document with a PDF is about 25 KB; 20 MB leaves room for IPS with attachments. */
    public const MAX_RESPONSE_BYTES = 20 * 1024 * 1024;

    /** curl error numbers mapped to failure kinds (https://curl.se/libcurl/c/libcurl-errors.html). */
    private const CURLE_COULDNT_RESOLVE_HOST = 6;
    private const CURLE_COULDNT_CONNECT = 7;
    private const CURLE_OPERATION_TIMEDOUT = 28;
    private const TLS_ERRORS = [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91];

    /**
     * @inheritdoc
     */
    public function send(HttpRequest $request): HttpResult
    {
        $handle = curl_init();
        if ($handle === false) {
            return HttpResult::failed(HttpResult::FAIL_OTHER, 'curl_init failed', 0);
        }
        $responseHeaders = [];
        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => $request->connectTimeout,
            CURLOPT_TIMEOUT => $request->readTimeout,
            CURLOPT_SSL_VERIFYPEER => $request->verifyTls,
            CURLOPT_SSL_VERIFYHOST => $request->verifyTls ? 2 : 0,
            CURLOPT_HTTPHEADER => self::headerLines($request->headers),
            CURLOPT_MAXFILESIZE => self::MAX_RESPONSE_BYTES,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $colon = strpos($line, ':');
                if ($colon !== false) {
                    $responseHeaders[strtolower(trim(substr($line, 0, $colon)))] = trim(substr($line, $colon + 1));
                }
                return strlen($line);
            },
        ];
        if ($request->body !== null) {
            $options[CURLOPT_POSTFIELDS] = $request->body;
        }
        if (!curl_setopt_array($handle, $options)) {
            return HttpResult::failed(HttpResult::FAIL_OTHER, 'curl_setopt_array failed', 0);
        }
        $started = hrtime(true);
        $body = curl_exec($handle);
        $elapsedMs = (int)round((hrtime(true) - $started) / 1e6);
        if ($body === false) {
            return HttpResult::failed(self::failureKind($handle), curl_error($handle), $elapsedMs);
        }
        $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        return new HttpResult($status, $responseHeaders, (string)$body, $elapsedMs);
    }

    /**
     * @param \CurlHandle $handle Handle after a failed curl_exec().
     * @return string One of the HttpResult::FAIL_* kinds.
     */
    private static function failureKind(\CurlHandle $handle): string
    {
        $errno = curl_errno($handle);
        if ($errno === self::CURLE_OPERATION_TIMEDOUT) {
            // No completed connect time means the handshake never finished.
            $connected = (float)curl_getinfo($handle, CURLINFO_CONNECT_TIME) > 0.0;
            return $connected ? HttpResult::FAIL_READ_TIMEOUT : HttpResult::FAIL_CONNECT_TIMEOUT;
        }
        if ($errno === self::CURLE_COULDNT_RESOLVE_HOST || $errno === self::CURLE_COULDNT_CONNECT) {
            return HttpResult::FAIL_CONNECT;
        }
        if (in_array($errno, self::TLS_ERRORS, true)) {
            return HttpResult::FAIL_TLS;
        }
        return HttpResult::FAIL_OTHER;
    }

    /**
     * @param array<string, string> $headers
     * @return list<string> "Name: value" lines.
     */
    private static function headerLines(array $headers): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        return $lines;
    }
}
