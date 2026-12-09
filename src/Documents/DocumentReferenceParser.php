<?php

/**
 * Reads an ITI-67 searchset into NetworkDocument values. Never reads
 * entry.fullUrl or Bundle.link: they point at the internal registry
 * (http://fhir-registry:8080/...) and are not followed.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

final class DocumentReferenceParser
{
    /** Entries read from one searchset; a patient with more is not expected on the platform. */
    public const MAX_ENTRIES = 500;

    /**
     * @param array $bundle Decoded searchset.
     * @return list<NetworkDocument> DocumentReference entries only, in the order received.
     * @throws \UnexpectedValueException When the body is not a searchset Bundle.
     */
    public function parseSearchset(array $bundle): array
    {
        if (($bundle['resourceType'] ?? null) !== 'Bundle' || ($bundle['type'] ?? null) !== 'searchset') {
            throw new \UnexpectedValueException('Not a searchset Bundle');
        }
        $documents = [];
        foreach (array_slice((array)($bundle['entry'] ?? []), 0, self::MAX_ENTRIES) as $entry) {
            $resource = is_array($entry) ? ($entry['resource'] ?? null) : null;
            if (is_array($resource) && ($resource['resourceType'] ?? null) === 'DocumentReference') {
                $documents[] = $this->parseDocumentReference($resource);
            }
        }
        return $documents;
    }

    /**
     * @param array $resource Decoded DocumentReference.
     * @return NetworkDocument
     */
    public function parseDocumentReference(array $resource): NetworkDocument
    {
        $coding = self::loincCoding($resource['type'] ?? []);
        $attachment = self::firstAttachment($resource);
        return new NetworkDocument(
            self::str($resource['id'] ?? ''),
            DocumentIdResolver::fromAttachmentUrl(self::str($attachment['url'] ?? '')) ?? '',
            self::str($coding['code'] ?? ''),
            self::str($coding['display'] ?? ''),
            self::str($resource['status'] ?? ''),
            self::str($resource['date'] ?? ''),
            self::organization($resource),
            self::str($resource['masterIdentifier']['value'] ?? ''),
            self::str($attachment['contentType'] ?? '')
        );
    }

    /** @return array The LOINC coding of the type, else the first coding. */
    private static function loincCoding(mixed $type): array
    {
        $codings = is_array($type) ? (array)($type['coding'] ?? []) : [];
        foreach ($codings as $coding) {
            if (is_array($coding) && ($coding['system'] ?? '') === DocumentTypes::LOINC_SYSTEM) {
                return $coding;
            }
        }
        $first = $codings[0] ?? [];
        return is_array($first) ? $first : [];
    }

    private static function firstAttachment(array $resource): array
    {
        foreach ((array)($resource['content'] ?? []) as $content) {
            if (is_array($content) && is_array($content['attachment'] ?? null)) {
                return $content['attachment'];
            }
        }
        return [];
    }

    /** custodian.display, else the first author display. The DR index sends neither today. */
    private static function organization(array $resource): string
    {
        $custodian = self::str($resource['custodian']['display'] ?? '');
        if ($custodian !== '') {
            return $custodian;
        }
        foreach ((array)($resource['author'] ?? []) as $author) {
            $display = is_array($author) ? self::str($author['display'] ?? '') : '';
            if ($display !== '') {
                return $display;
            }
        }
        return '';
    }

    private static function str(mixed $value): string
    {
        return is_scalar($value) ? mb_substr(trim((string)$value), 0, 255) : '';
    }
}
