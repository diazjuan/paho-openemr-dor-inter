<?php

/**
 * Turns a received document Bundle (BundleNPSDO for IPS, BundleLabDO for
 * LAB) into a view model of plain text: header, Composition sections with
 * their entries, DiagnosticReport results, PDFs, and every other resource.
 *
 * Received content is untrusted (spec "Security"): narrative XHTML becomes
 * text, resources of an unknown type are kept as raw JSON text for a
 * collapsible block, nothing is dropped. References are resolved inside the
 * Bundle only; no URL in the document is ever called.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\FhirText as T;

final class ReceivedDocumentParser
{
    /** Bounds on what one document may make the page render. */
    public const MAX_ENTRIES = 1000;
    public const MAX_SECTIONS = 50;
    public const MAX_SECTION_ITEMS = 500;
    public const MAX_RAW_JSON = 20000;

    /** PDF bytes accepted from one Binary, 20 MB. */
    public const MAX_PDF_BYTES = 20971520;

    /** Resource types shown in the header, not again under "Other resources". */
    private const HEADER_TYPES = ['Composition', 'Patient', 'Organization', 'Practitioner', 'PractitionerRole'];

    /**
     * @param array $bundle Document Bundle from DocumentRetrieveService.
     * @return array{bundle_id: string, identifier: string, profile: string, timestamp: string,
     *               composition: array, patient: ?array, authors: list<string>, custodian: string,
     *               sections: list<array>, others: list<array>, pdfs: list<array>}
     * @throws \UnexpectedValueException When the Bundle has no Composition.
     */
    public function parse(array $bundle): array
    {
        $entries = self::entries($bundle);
        $index = self::referenceIndex($entries);
        $composition = self::composition($entries);
        if ($composition === null) {
            throw new \UnexpectedValueException('Document Bundle without Composition');
        }
        $used = [];
        $sections = [];
        foreach (array_slice((array)($composition['section'] ?? []), 0, self::MAX_SECTIONS) as $section) {
            if (is_array($section)) {
                $sections[] = $this->section($section, $entries, $index, $used);
            }
        }
        return [
            'bundle_id' => T::str($bundle['id'] ?? ''),
            'identifier' => T::str($bundle['identifier']['value'] ?? ''),
            'profile' => self::profileName($bundle),
            'timestamp' => T::str($bundle['timestamp'] ?? ''),
            'composition' => [
                'title' => T::str($composition['title'] ?? ''),
                'type' => T::concept($composition['type'] ?? null),
                'date' => T::str($composition['date'] ?? ''),
                'status' => T::codeLabel(T::str($composition['status'] ?? '')),
            ],
            'patient' => self::headerResource($composition['subject'] ?? null, $entries, $index),
            'authors' => self::names((array)($composition['author'] ?? []), $entries, $index),
            'custodian' => self::names([$composition['custodian'] ?? null], $entries, $index)[0] ?? '',
            'sections' => $sections,
            'others' => $this->others($entries, $used),
            'pdfs' => self::pdfList($entries),
        ];
    }

    /**
     * Issuing organization for the list: Composition.custodian, else the first
     * Organization author, else the first Organization of the Bundle.
     *
     * @param array $bundle Document Bundle.
     * @return string Organization name, '' when none.
     */
    public static function organizationName(array $bundle): string
    {
        $entries = self::entries($bundle);
        $index = self::referenceIndex($entries);
        $composition = self::composition($entries) ?? [];
        $candidates = array_merge([$composition['custodian'] ?? null], (array)($composition['author'] ?? []));
        foreach ($candidates as $reference) {
            $resource = self::resolve($reference, $entries, $index);
            if ($resource !== null && ($resource['resourceType'] ?? '') === 'Organization' && T::str($resource['name'] ?? '') !== '') {
                return T::str($resource['name']);
            }
        }
        foreach ($entries as $resource) {
            if (($resource['resourceType'] ?? '') === 'Organization' && T::str($resource['name'] ?? '') !== '') {
                return T::str($resource['name']);
            }
        }
        return '';
    }

    /**
     * PDF bytes for the PDF endpoint.
     *
     * @param array  $bundle  Document Bundle.
     * @param string $locator "b{entry}" for a Binary, "f{entry}-{form}" for inline DiagnosticReport.presentedForm data.
     * @return array{bytes: string, title: string}|null Null when the locator names no valid PDF.
     */
    public static function pdf(array $bundle, string $locator): ?array
    {
        foreach (self::pdfSources(self::entries($bundle)) as $source) {
            if ($source['locator'] !== $locator) {
                continue;
            }
            $bytes = base64_decode($source['data'], true);
            if ($bytes === false || strlen($bytes) > self::MAX_PDF_BYTES || !str_starts_with($bytes, '%PDF-')) {
                return null;
            }
            return ['bytes' => $bytes, 'title' => $source['title']];
        }
        return null;
    }

    private function section(array $section, array $entries, array $index, array &$used): array
    {
        $items = [];
        foreach (array_slice((array)($section['entry'] ?? []), 0, self::MAX_SECTION_ITEMS) as $reference) {
            $position = self::position($reference, $index);
            if ($position === null) {
                $items[] = self::unresolved($reference);
                continue;
            }
            $used[$position] = true;
            $items[] = $this->item($position, $entries, $index, $used);
        }
        return [
            'title' => T::str($section['title'] ?? '') ?: T::concept($section['code'] ?? null),
            'code' => T::str($section['code']['coding'][0]['code'] ?? ''),
            'narrative' => T::narrative($section['text'] ?? null),
            'empty_reason' => T::concept($section['emptyReason'] ?? null),
            'items' => $items,
        ];
    }

    /** One entry; a DiagnosticReport also carries its result Observations (one level, no recursion). */
    private function item(int $position, array $entries, array $index, array &$used): array
    {
        $item = self::leaf($position, $entries[$position]);
        if (($entries[$position]['resourceType'] ?? '') !== 'DiagnosticReport') {
            return $item;
        }
        foreach (array_slice((array)($entries[$position]['result'] ?? []), 0, self::MAX_SECTION_ITEMS) as $reference) {
            $child = self::position($reference, $index);
            if ($child !== null) {
                $used[$child] = true;
                $item['children'][] = self::leaf($child, $entries[$child]);
            }
        }
        return $item;
    }

    private static function leaf(int $position, array $resource): array
    {
        $type = T::str($resource['resourceType'] ?? '');
        $summary = ResourceSummary::summarise($resource);
        $isPdf = $type === 'Binary' && T::str($resource['contentType'] ?? '') === 'application/pdf';
        return [
            'type' => $type,
            'heading' => $summary['heading'] ?? $type,
            'lines' => $summary['lines'] ?? [],
            'raw' => $summary === null ? self::rawJson($resource) : null,
            'pdf' => $isPdf ? 'b' . $position : null,
            'children' => [],
        ];
    }

    private static function unresolved(mixed $reference): array
    {
        $text = is_array($reference) ? T::str($reference['reference'] ?? ($reference['display'] ?? '')) : '';
        return ['type' => '', 'heading' => xl('Reference not found in the document'), 'lines' => [['label' => xl('Reference'), 'value' => $text]],
            'raw' => null, 'pdf' => null, 'children' => []];
    }

    /** Entries not shown in a section or the header: known types summarised, unknown types as raw JSON. */
    private function others(array $entries, array $used): array
    {
        $others = [];
        foreach ($entries as $position => $resource) {
            if (isset($used[$position]) || in_array($resource['resourceType'] ?? '', self::HEADER_TYPES, true)) {
                continue;
            }
            $others[] = self::leaf($position, $resource);
        }
        return $others;
    }

    private static function headerResource(mixed $reference, array $entries, array $index): ?array
    {
        $resource = self::resolve($reference, $entries, $index);
        if ($resource === null) {
            return null;
        }
        return ResourceSummary::summarise($resource) ?? ['heading' => T::str($resource['resourceType'] ?? ''), 'lines' => []];
    }

    /** @return list<string> Names of the referenced resources, or the reference display. */
    private static function names(array $references, array $entries, array $index): array
    {
        $names = [];
        foreach (array_slice($references, 0, 20) as $reference) {
            $resource = self::resolve($reference, $entries, $index);
            $name = $resource === null ? '' : (($resource['resourceType'] ?? '') === 'Organization' ? T::str($resource['name'] ?? '') : T::humanName($resource['name'] ?? []));
            if ($name === '' && is_array($reference)) {
                $name = T::str($reference['display'] ?? '');
            }
            if ($name !== '') {
                $names[] = $name;
            }
        }
        return $names;
    }

    /** @return list<array{locator: string, title: string, size: int}> */
    private static function pdfList(array $entries): array
    {
        $list = [];
        foreach (self::pdfSources($entries) as $source) {
            $list[] = ['locator' => $source['locator'], 'title' => $source['title'], 'size' => (int)floor(strlen($source['data']) * 3 / 4)];
        }
        return $list;
    }

    /** Binary resources and inline presentedForm attachments whose content type is application/pdf. */
    private static function pdfSources(array $entries): array
    {
        $titles = self::presentedFormTitles($entries);
        $sources = [];
        foreach ($entries as $position => $resource) {
            $type = $resource['resourceType'] ?? '';
            if ($type === 'Binary' && ($resource['contentType'] ?? '') === 'application/pdf' && is_string($resource['data'] ?? null)) {
                $sources[] = ['locator' => 'b' . $position, 'title' => $titles[$position] ?? '', 'data' => $resource['data']];
            }
            if ($type !== 'DiagnosticReport') {
                continue;
            }
            foreach (array_slice((array)($resource['presentedForm'] ?? []), 0, 20, true) as $n => $form) {
                if (is_array($form) && ($form['contentType'] ?? '') === 'application/pdf' && is_string($form['data'] ?? null)) {
                    $sources[] = ['locator' => 'f' . $position . '-' . $n, 'title' => T::str($form['title'] ?? ''), 'data' => $form['data']];
                }
            }
        }
        return $sources;
    }

    /** @return array<int, string> Binary position => presentedForm title that points at it. */
    private static function presentedFormTitles(array $entries): array
    {
        $index = self::referenceIndex($entries);
        $titles = [];
        foreach ($entries as $resource) {
            if (($resource['resourceType'] ?? '') !== 'DiagnosticReport') {
                continue;
            }
            foreach (array_slice((array)($resource['presentedForm'] ?? []), 0, 20) as $form) {
                $position = is_array($form) ? self::position(['reference' => $form['url'] ?? ''], $index) : null;
                if ($position !== null) {
                    $titles[$position] = T::str($form['title'] ?? '');
                }
            }
        }
        return $titles;
    }

    /** @return array<int, array> Position => resource, first MAX_ENTRIES entries that carry a resource. */
    private static function entries(array $bundle): array
    {
        $entries = [];
        foreach (array_slice((array)($bundle['entry'] ?? []), 0, self::MAX_ENTRIES) as $position => $entry) {
            if (is_array($entry) && is_array($entry['resource'] ?? null)) {
                $entries[$position] = $entry['resource'] + ['_fullUrl' => T::str($entry['fullUrl'] ?? '')];
            }
        }
        return $entries;
    }

    /** @return array<string, int> fullUrl and "Type/id" => position. */
    private static function referenceIndex(array $entries): array
    {
        $index = [];
        foreach ($entries as $position => $resource) {
            if ($resource['_fullUrl'] !== '') {
                $index[$resource['_fullUrl']] = $position;
            }
            $id = T::str($resource['id'] ?? '');
            if ($id !== '') {
                $index[T::str($resource['resourceType'] ?? '') . '/' . $id] = $position;
            }
        }
        return $index;
    }

    private static function position(mixed $reference, array $index): ?int
    {
        $ref = is_array($reference) ? T::str($reference['reference'] ?? '') : '';
        if ($ref === '') {
            return null;
        }
        if (isset($index[$ref])) {
            return $index[$ref];
        }
        // An absolute reference such as https://host/fhir/Patient/1 matches the entry Patient/1 of this Bundle.
        if (preg_match('#([A-Za-z]+/[A-Za-z0-9\-.]{1,64})$#', $ref, $m) === 1 && isset($index[$m[1]])) {
            return $index[$m[1]];
        }
        return null;
    }

    private static function resolve(mixed $reference, array $entries, array $index): ?array
    {
        $position = self::position($reference, $index);
        return $position === null ? null : $entries[$position];
    }

    private static function composition(array $entries): ?array
    {
        foreach ($entries as $resource) {
            if (($resource['resourceType'] ?? '') === 'Composition') {
                return $resource;
            }
        }
        return null;
    }

    private static function profileName(array $bundle): string
    {
        $profile = T::str($bundle['meta']['profile'][0] ?? '');
        $slash = strrpos($profile, '/');
        return $slash === false ? $profile : substr($profile, $slash + 1);
    }

    private static function rawJson(array $resource): string
    {
        unset($resource['_fullUrl']);
        $json = json_encode($resource, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        return mb_substr($json === false ? '' : $json, 0, self::MAX_RAW_JSON);
    }
}
