<?php

/**
 * Takes the ITI-68 documentId out of DocumentReference.content.attachment.url
 * (spec "Identifier Rules").
 *
 * The URL itself is never called. On the DR platform it is the full ITI-68
 * URL on the configured base (https://host:5000/documents/{id}). When it
 * points elsewhere (internal ports 8080, 8083 to 8087) only its last path
 * segment is kept as the id, and DorHttpClient rebuilds the request from the
 * settings.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

final class DocumentIdResolver
{
    /** Accepted documentId: the DR mediator uses 40 hex characters; any FHIR-id-like value up to 128 is allowed. */
    public const ID_PATTERN = '/^[A-Za-z0-9\-_.]{1,128}$/';

    /** Longest attachment URL looked at. */
    private const MAX_URL_LENGTH = 2048;

    /**
     * @param string $url Value of content.attachment.url, absolute, relative or a bare id.
     * @return string|null The documentId, null when none can be taken safely.
     */
    public static function fromAttachmentUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > self::MAX_URL_LENGTH) {
            return null;
        }
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }
        $segments = array_values(array_filter(explode('/', $path), static fn(string $s): bool => $s !== ''));
        if ($segments === []) {
            return null;
        }
        $id = rawurldecode($segments[count($segments) - 1]);
        if ($id === '.' || $id === '..' || preg_match(self::ID_PATTERN, $id) !== 1) {
            return null;
        }
        return $id;
    }

    /**
     * @param string $id Candidate documentId from a request.
     * @return bool True when it may be sent to ITI-68.
     */
    public static function isValid(string $id): bool
    {
        return $id !== '.' && $id !== '..' && preg_match(self::ID_PATTERN, $id) === 1;
    }
}
