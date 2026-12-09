<?php

/**
 * Builds the BundleNPSDO document of one patient (spec F5 step 1, "FHIR
 * Mapping"): Composition first, then Patient, Organization, Practitioner and
 * the clinical resources, every entry with a urn:uuid fullUrl and every
 * reference pointing at one of them.
 *
 * The UUID source and the time are injected so tests get a fixed Bundle.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalCodes;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalSectionBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf\PdfSectionBuilder;

final class IpsBuilder
{
    private IpsOptions $options;
    /** @var \Closure(): string Returns a new lowercase UUID. */
    private \Closure $uuid;

    /**
     * @param IpsOptions    $options Settings.
     * @param \Closure|null $uuid    fn(): string returning a UUID; null uses random version 4 UUIDs.
     */
    public function __construct(IpsOptions $options, ?\Closure $uuid = null)
    {
        $this->options = $options;
        $this->uuid = $uuid ?? \Closure::fromCallable([self::class, 'randomUuid']);
    }

    /**
     * @param array      $chart        ChartReader::read() result.
     * @param array|null $practitioner PractitionerProfileService::profile() of the author; null leaves the
     *                                 Practitioner out (author setting "organization").
     * @param string     $timestamp    Document time, ISO 8601 with offset.
     * @return array Bundle (type document).
     * @throws \InvalidArgumentException When the chart has no patient array.
     */
    public function build(array $chart, ?array $practitioner, string $timestamp): array
    {
        if (!isset($chart['patient']) || !is_array($chart['patient'])) {
            throw new \InvalidArgumentException('Chart has no patient');
        }
        $patientRef = $this->urn();
        $orgRef = $this->urn();
        $practitionerRef = $practitioner !== null ? $this->urn() : null;
        $entries = [
            [$patientRef, ResourceFactory::patient($chart['patient'], $this->options)],
            [$orgRef, ResourceFactory::organization($this->options)],
        ];
        if ($practitioner !== null) {
            $entries[] = [$practitionerRef, ResourceFactory::practitioner($practitioner, $this->options)];
        }
        $sections = $this->clinicalEntries($chart, $patientRef, $timestamp, $entries);
        $sections += OptionalSectionBuilder::addEntries($this->options->optional, $chart, $patientRef, $orgRef, \Closure::fromCallable([$this, 'urn']), $entries);
        // Issue 14: chart PDFs chosen by the clinician (D3a), last section; absent when none.
        $pdfSection = PdfSectionBuilder::addEntries($chart[PdfSectionBuilder::CHART_KEY] ?? null, $patientRef, $this->options, \Closure::fromCallable([$this, 'urn']), $entries);
        $composition = $this->composition($chart['patient'], $patientRef, $orgRef, $practitionerRef, $sections, $timestamp);
        if ($pdfSection !== null) {
            $composition['section'][] = $pdfSection;
        }
        array_unshift($entries, [$this->urn(), $composition]);
        return [
            'resourceType' => 'Bundle',
            'meta' => ['profile' => [$this->options->profile(IpsCodes::PROFILE_BUNDLE)]],
            'identifier' => ['system' => $this->options->documentSystem, 'value' => ($this->uuid)()],
            'type' => 'document',
            'timestamp' => $timestamp,
            'entry' => array_map(static fn(array $e): array => ['fullUrl' => $e[0], 'resource' => $e[1]], $entries),
        ];
    }

    /**
     * @return string Random version 4 UUID.
     * @throws \Random\RandomException When the system has no randomness source.
     */
    public static function randomUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * Adds the clinical resources to $entries.
     *
     * @return array<string, list<array{ref: string, text: string}>> Section key => entries.
     */
    private function clinicalEntries(array $chart, string $patientRef, string $timestamp, array &$entries): array
    {
        $sections = [IpsCodes::SECTION_PROBLEMS => [], IpsCodes::SECTION_MEDICATIONS => [], IpsCodes::SECTION_ALLERGIES => []];
        foreach ($chart['problems'] ?? [] as $item) {
            $ref = $this->urn();
            $entries[] = [$ref, ClinicalResourceFactory::condition($item, $patientRef, $this->options)];
            $sections[IpsCodes::SECTION_PROBLEMS][] = ['ref' => $ref, 'text' => self::codedText($item['title'], $item['codes'])];
        }
        foreach ($chart['allergies'] ?? [] as $item) {
            $ref = $this->urn();
            $entries[] = [$ref, ClinicalResourceFactory::allergy($item, $patientRef, $this->options)];
            $sections[IpsCodes::SECTION_ALLERGIES][] = ['ref' => $ref, 'text' => $item['title']];
        }
        foreach ($chart['medications'] ?? [] as $med) {
            $ref = $this->urn();
            $entries[] = [$ref, ClinicalResourceFactory::medication($med, $patientRef, $this->options, $timestamp)];
            $code = $med['atc']->hasCode() ? ' (' . $med['atc']->code . ')' : '';
            $sections[IpsCodes::SECTION_MEDICATIONS][] = ['ref' => $ref, 'text' => $med['name'] . $code];
        }
        return $sections;
    }

    private function composition(array $patient, string $patientRef, string $orgRef, ?string $practitionerRef, array $sections, string $timestamp): array
    {
        $name = trim(implode(' ', $patient['given']) . ' ' . $patient['family'] . ' ' . ($patient['second_surname'] ?? ''));
        $title = 'Resumen del paciente: ' . $name;
        return [
            'resourceType' => 'Composition',
            'meta' => ['profile' => [$this->options->profile($this->options->compositionProfile)]],
            'status' => 'final',
            'type' => ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, IpsCodes::DOCUMENT_TYPE_CODE, IpsCodes::DOCUMENT_TYPE_DISPLAY)]],
            'subject' => ['reference' => $patientRef],
            'date' => $timestamp,
            'author' => $this->authors($orgRef, $practitionerRef),
            'title' => $title,
            'custodian' => ['reference' => $orgRef],
            'section' => array_map([$this, 'section'], array_keys($sections), array_values($sections)),
            'text' => ResourceFactory::narrative($title),
        ];
    }

    private function authors(string $orgRef, ?string $practitionerRef): array
    {
        $authors = [];
        if ($practitionerRef !== null && $this->options->authorIncludesPractitioner()) {
            $authors[] = ['reference' => $practitionerRef];
        }
        if ($this->options->authorMode !== IpsOptions::AUTHOR_PRACTITIONER || $authors === []) {
            $authors[] = ['reference' => $orgRef];
        }
        return $authors;
    }

    /**
     * An empty required section carries emptyReason and a narrative (IPS base).
     */
    private function section(string $key, array $items): array
    {
        $definition = IpsCodes::SECTIONS[$key] ?? OptionalCodes::SECTIONS[$key];
        $section = [
            'title' => $definition['title'],
            'code' => ['coding' => [ResourceFactory::coding(IpsCodes::LOINC, $definition['code'], $definition['display'])]],
        ];
        if ($items === []) {
            $section['text'] = ResourceFactory::narrative(IpsCodes::EMPTY_SECTION_TEXT);
            $section['emptyReason'] = ['coding' => [ResourceFactory::coding(IpsCodes::EMPTY_REASON_SYSTEM, IpsCodes::EMPTY_REASON_CODE, IpsCodes::EMPTY_REASON_DISPLAY)]];
            return $section;
        }
        $section['text'] = ResourceFactory::narrative(implode('; ', array_column($items, 'text')) . '.');
        $section['entry'] = array_map(static fn(array $i): array => ['reference' => $i['ref']], $items);
        return $section;
    }

    private static function codedText(string $title, array $codes): string
    {
        $first = $codes[0]['code'] ?? '';
        return $first === '' ? $title : $title . ' ' . $first;
    }

    private function urn(): string
    {
        return 'urn:uuid:' . ($this->uuid)();
    }
}
