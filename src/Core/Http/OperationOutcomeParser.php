<?php

/**
 * Turns an error body from the platform into a short list of issues.
 *
 * Understands a FHIR OperationOutcome (spec "Errors": severity, code,
 * diagnostics, expression) and the OAuth error object the token endpoint
 * returns ({"error": "invalid_client"}). Anything else yields no issues; the
 * caller still has the HTTP status.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Http;

final class OperationOutcomeParser
{
    /** Issues kept from one outcome; the screen shows a table, not a dump. */
    public const MAX_ISSUES = 50;

    /** Longest diagnostics text kept, in characters. */
    public const MAX_TEXT = 1000;

    /** JSON nesting accepted; an OperationOutcome is shallow. */
    private const JSON_DEPTH = 64;

    /**
     * @param string $body Response body.
     * @return list<array{severity: string, code: string, diagnostics: string, expression: string}>
     */
    public static function parse(string $body): array
    {
        if ($body === '') {
            return [];
        }
        $data = json_decode($body, true, self::JSON_DEPTH);
        if (!is_array($data)) {
            return [];
        }
        if (($data['resourceType'] ?? null) === 'OperationOutcome') {
            return self::fromOutcome($data);
        }
        if (isset($data['error']) && is_string($data['error'])) {
            return [self::issue('error', $data['error'], (string)($data['error_description'] ?? ''), '')];
        }
        return [];
    }

    /**
     * @param array $outcome Decoded OperationOutcome.
     * @return list<array{severity: string, code: string, diagnostics: string, expression: string}>
     */
    private static function fromOutcome(array $outcome): array
    {
        $issues = [];
        foreach (array_slice((array)($outcome['issue'] ?? []), 0, self::MAX_ISSUES) as $issue) {
            if (!is_array($issue)) {
                continue;
            }
            $diagnostics = (string)($issue['diagnostics'] ?? ($issue['details']['text'] ?? ''));
            $expression = $issue['expression'] ?? ($issue['location'] ?? []);
            $issues[] = self::issue(
                (string)($issue['severity'] ?? ''),
                (string)($issue['code'] ?? ''),
                $diagnostics,
                implode(', ', array_map('strval', array_filter((array)$expression, 'is_scalar')))
            );
        }
        return $issues;
    }

    private static function issue(string $severity, string $code, string $diagnostics, string $expression): array
    {
        return [
            'severity' => mb_substr($severity, 0, 20),
            'code' => mb_substr($code, 0, 64),
            'diagnostics' => mb_substr($diagnostics, 0, self::MAX_TEXT),
            'expression' => mb_substr($expression, 0, self::MAX_TEXT),
        ];
    }
}
