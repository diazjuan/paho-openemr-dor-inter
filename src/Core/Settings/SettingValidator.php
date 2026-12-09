<?php

/**
 * Checks and normalises one submitted setting value against its definition.
 *
 * Rejects only values that would break a request to the platform or the
 * storage row; anything else a hospital may legitimately need is accepted
 * (D14). Error texts are English sources for xl().
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings;

final class SettingValidator
{
    public const DEFAULT_TEXT_MAX = 255;

    /**
     * Longest secret accepted. CryptoGen output is a 3-character version plus
     * base64(HMAC 48 + IV 16 + AES-CBC blocks); 96 characters encrypt to 239
     * characters, inside globals.gl_value (VARCHAR 255).
     */
    public const SECRET_MAX = 96;

    /** urn:oid as used for FHIR identifier systems (FHIR datatype "oid"). */
    private const OID_URN_PATTERN = '/^urn:oid:[0-2](\.(0|[1-9][0-9]*))+$/';

    /** urn:uuid, RFC 4122 lowercase or uppercase hex. */
    private const UUID_URN_PATTERN = '/^urn:uuid:[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/';

    /** RFC 3986 path characters plus "{" "}" for placeholders such as {id}. */
    private const PATH_PATTERN = '/^\/[A-Za-z0-9\-._~\/{}$]*$/';

    /**
     * @param array  $definition Normalised definition from SettingsCatalogue.
     * @param string $raw        Submitted value (checkbox absent = ""; multiselect
     *                           values joined with SettingsCatalogue::LIST_SEPARATOR).
     * @return array{0: ?string, 1: ?string} [normalised value to store, error message].
     *               Exactly one of the two is null.
     */
    public static function check(array $definition, string $raw): array
    {
        $value = trim($raw);
        if ($definition['type'] === 'bool') {
            return [in_array($value, ['1', 'on', 'true'], true) ? '1' : '0', null];
        }
        if ($definition['type'] === 'multiselect') {
            return self::checkList($value, $definition);
        }
        if ($value === '') {
            return $definition['required'] ? [null, 'This field is required.'] : ['', null];
        }
        return match ($definition['type']) {
            'url' => self::checkUrl($value),
            'uri' => self::checkUri($value),
            'path' => self::checkPath($value, (string)($definition['contains'] ?? '')),
            'int' => self::checkInt($value, $definition),
            'select' => array_key_exists($value, $definition['options']) ? [$value, null] : [null, 'Choose one of the listed options.'],
            'secret' => strlen($value) <= self::SECRET_MAX ? [$value, null] : [null, 'The value is too long.'],
            default => self::checkText($value, $definition),
        };
    }

    /**
     * Identifier systems and profile bases: an absolute http(s) URL, urn:oid or
     * urn:uuid (FHIR "uri" as used in Identifier.system). Kept exactly as typed,
     * trailing slash included, because systems are compared byte for byte.
     */
    private static function checkUri(string $value): array
    {
        if (strlen($value) > self::DEFAULT_TEXT_MAX || preg_match('/\s/', $value) === 1) {
            return [null, 'Enter a URI such as https://... or urn:oid:...'];
        }
        if (preg_match(self::OID_URN_PATTERN, $value) === 1 || preg_match(self::UUID_URN_PATTERN, $value) === 1) {
            return [$value, null];
        }
        $parts = parse_url($value);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (filter_var($value, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return [null, 'Enter a URI such as https://... or urn:oid:...'];
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            return [null, 'The URL must not contain a query or a fragment.'];
        }
        return [$value, null];
    }

    /**
     * Multiselect: every item must be an option. Stored in option order,
     * without duplicates, so the same choice always stores the same string.
     */
    private static function checkList(string $value, array $definition): array
    {
        $items = array_filter(array_map('trim', explode(SettingsCatalogue::LIST_SEPARATOR, $value)), static fn(string $v): bool => $v !== '');
        $options = array_map('strval', array_keys($definition['options']));
        if (array_diff($items, $options) !== []) {
            return [null, 'Choose one of the listed options.'];
        }
        if ($items === [] && $definition['required']) {
            return [null, 'Choose at least one option.'];
        }
        return [implode(SettingsCatalogue::LIST_SEPARATOR, array_values(array_intersect($options, $items))), null];
    }

    private static function checkUrl(string $value): array
    {
        $value = rtrim($value, '/');
        $parts = parse_url($value);
        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        if (filter_var($value, FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true) || empty($parts['host'])) {
            return [null, 'Enter a full URL starting with https:// or http://.'];
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            return [null, 'The URL must not contain a query or a fragment.'];
        }
        return [$value, null];
    }

    private static function checkPath(string $value, string $contains): array
    {
        if (preg_match(self::PATH_PATTERN, $value) !== 1 || str_contains($value, '..')) {
            return [null, 'Enter a path that starts with / and has no spaces.'];
        }
        if ($contains !== '' && !str_contains($value, $contains)) {
            return [null, 'The path must keep the required placeholder (see the help text).'];
        }
        return [$value === '/' ? $value : rtrim($value, '/'), null];
    }

    private static function checkInt(string $value, array $definition): array
    {
        if (preg_match('/^\d{1,9}$/', $value) !== 1) {
            return [null, 'Enter a whole number.'];
        }
        $number = (int)$value;
        $min = (int)($definition['min'] ?? 0);
        $max = (int)($definition['max'] ?? PHP_INT_MAX);
        if ($number < $min || $number > $max) {
            return [null, 'The number is out of the allowed range.'];
        }
        return [(string)$number, null];
    }

    private static function checkText(string $value, array $definition): array
    {
        $maxLength = (int)($definition['max_length'] ?? self::DEFAULT_TEXT_MAX);
        if (mb_strlen($value) > $maxLength) {
            return [null, 'The value is too long.'];
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return [null, 'The value contains control characters.'];
        }
        if (isset($definition['pattern']) && preg_match($definition['pattern'], $value) !== 1) {
            return [null, (string)($definition['pattern_message'] ?? 'The value has an invalid format.')];
        }
        return [$value, null];
    }
}
