<?php

/**
 * Builds what the "Publicar IPS" screen shows before anything leaves the
 * hospital (F5 steps 1, 2 and 4): the document Bundle, the sections with
 * their items, the warnings and whether publishing is allowed.
 *
 * Pure apart from what is injected: the chart array (ChartReader), the
 * author profile (PractitionerProfileService) and the builder.
 *
 * Warning shape: level (danger|warning|info), message (English source for
 * xl()), detail (untranslated value, "" when none), blocking (bool).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcLookupResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalSectionBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalSections;

final class IpsPreview
{
    public const MSG_NO_CEDULA = 'The patient has no cédula. Import the patient from the MPI or fill the cédula field of the chart.';
    public const MSG_NO_PROFILE = 'The author has no complete profile in Profesionales (identifier type and value).';
    public const MSG_DEFAULT_SPECIALTY = 'The author has no specialty in Profesionales; the default specialty is sent.';
    public const MSG_NO_ORG_VALUE = 'The organization identifier value is not set in Configuration.';
    public const MSG_ATC_BLOCK = 'Medication without ATC code. Choose the code to publish.';
    public const MSG_ATC_TEXT = 'Medication without ATC code. It is sent as text.';
    public const MSG_TRUNCATED = 'The chart has more records than the document can carry; only the most recent are included.';

    private IpsOptions $options;
    private IpsBuilder $builder;

    public function __construct(IpsOptions $options, IpsBuilder $builder)
    {
        $this->options = $options;
        $this->builder = $builder;
    }

    /**
     * @param array      $chart     ChartReader::read() result.
     * @param array|null $author    PractitionerProfileService::profile() of the chosen author; null when none.
     * @param string     $timestamp Document time, ISO 8601 with offset.
     * @return array{bundle: array, sections: list<array>, warnings: list<array>, can_publish: bool,
     *               local_issues: list<array>, unmapped: list<string>}
     */
    public function preview(array $chart, ?array $author, string $timestamp): array
    {
        $practitioner = $this->options->authorIncludesPractitioner() ? $author : null;
        $bundle = $this->builder->build($chart, $practitioner, $timestamp);
        $localIssues = $this->options->localValidation ? (new IpsValidator($this->options))->validate($bundle) : [];
        $warnings = array_merge($this->identityWarnings($chart, $author), $this->medicationWarnings($chart['medications']));
        $warnings = array_merge($warnings, self::requiredWarnings($localIssues, array_column($warnings, 'message')));
        if (!empty($chart['truncated'])) {
            $warnings[] = self::warning('warning', self::MSG_TRUNCATED, '', false);
        }
        $blocked = array_filter($warnings, static fn(array $w): bool => $w['blocking']);
        return [
            'bundle' => $bundle,
            'sections' => self::sections($chart, $this->options->optional),
            'warnings' => $warnings,
            'can_publish' => $blocked === [],
            'local_issues' => $localIssues,
            'unmapped' => self::unmappedNames($chart['medications']),
        ];
    }

    /**
     * @param array                 $chart    ChartReader::read() result.
     * @param OptionalSections|null $optional Optional sections that are on (issue 12); null lists none.
     * @return list<array{key: string, code: string, title: string, items: list<array>}>
     *         Items: label, codes (text), status ("" or coded|mapped|unmapped for medications), sources.
     *         Optional sections follow, with optional = true and items carrying value and date.
     */
    public static function sections(array $chart, ?OptionalSections $optional = null): array
    {
        $problems = array_map(static fn(array $i): array => [
            'label' => $i['title'], 'codes' => self::codesText($i['codes']), 'status' => '', 'sources' => [], 'dosage' => '',
        ], $chart['problems']);
        $allergies = array_map(static fn(array $i): array => [
            'label' => $i['title'], 'codes' => self::codesText($i['codes']), 'status' => '', 'sources' => [], 'dosage' => '',
        ], $chart['allergies']);
        $medications = array_map(static fn(array $m): array => [
            'label' => $m['name'],
            'codes' => $m['atc']->hasCode() ? 'ATC ' . $m['atc']->code . ($m['atc']->display ? ' ' . $m['atc']->display : '') : '',
            'status' => $m['atc']->status,
            'sources' => $m['sources'],
            'dosage' => $m['dosage'],
        ], $chart['medications']);
        $out = [];
        foreach ([IpsCodes::SECTION_PROBLEMS => $problems, IpsCodes::SECTION_ALLERGIES => $allergies, IpsCodes::SECTION_MEDICATIONS => $medications] as $key => $items) {
            $definition = IpsCodes::SECTIONS[$key];
            $out[] = ['key' => $key, 'code' => $definition['code'], 'title' => $definition['title'], 'items' => $items];
        }
        return $optional === null ? $out : array_merge($out, OptionalSectionBuilder::previewSections($optional, $chart));
    }

    private function identityWarnings(array $chart, ?array $author): array
    {
        $warnings = [];
        if ($chart['patient']['identifier'] === null) {
            $warnings[] = self::warning('danger', self::MSG_NO_CEDULA, '', true);
        }
        if ($this->options->authorIncludesPractitioner()) {
            if ($author === null || empty($author['complete'])) {
                $detail = $author === null ? '' : trim(($author['given'] ?? '') . ' ' . ($author['family'] ?? ''));
                $warnings[] = self::warning('danger', self::MSG_NO_PROFILE, $detail, true);
            } elseif (!empty($author['specialty']['defaulted'])) {
                $warnings[] = self::warning('info', self::MSG_DEFAULT_SPECIALTY, (string)$author['specialty']['code'], false);
            }
        }
        if ($this->options->orgValue === '') {
            $warnings[] = self::warning('danger', self::MSG_NO_ORG_VALUE, '', true);
        }
        return $warnings;
    }

    /**
     * Error issues of the local rules as blocking warnings. An issue already
     * explained by an identity warning (same cause) is not listed twice.
     *
     * @param list<array>  $issues   IpsValidator::validate() result.
     * @param list<string> $existing Messages of the warnings found so far.
     * @return list<array> Warnings; message is the issue diagnostics, detail its location.
     */
    private static function requiredWarnings(array $issues, array $existing): array
    {
        $coveredBy = [
            'Patient.identifier is required (missing cédula).' => self::MSG_NO_CEDULA,
            'Practitioner.identifier is required. Complete the profile in Profesionales.' => self::MSG_NO_PROFILE,
            'Organization.identifier needs a system and a value. Set the organization identifier value in Configuration.' => self::MSG_NO_ORG_VALUE,
        ];
        $warnings = [];
        foreach ($issues as $issue) {
            $cause = $coveredBy[$issue['diagnostics']] ?? null;
            if ($issue['severity'] !== IpsValidator::ERROR || ($cause !== null && in_array($cause, $existing, true))) {
                continue;
            }
            $warnings[] = self::warning('danger', $issue['diagnostics'], $issue['expression'], true);
        }
        return $warnings;
    }

    private function medicationWarnings(array $medications): array
    {
        $warnings = [];
        foreach (self::unmappedNames($medications) as $name) {
            $warnings[] = $this->options->blocksUnmapped()
                ? self::warning('danger', self::MSG_ATC_BLOCK, $name, true)
                : self::warning('warning', self::MSG_ATC_TEXT, $name, false);
        }
        return $warnings;
    }

    /**
     * @return list<string> Names of medications with no ATC code.
     */
    private static function unmappedNames(array $medications): array
    {
        $names = [];
        foreach ($medications as $med) {
            if ($med['atc']->status === AtcLookupResult::UNMAPPED) {
                $names[] = $med['name'];
            }
        }
        return $names;
    }

    private static function codesText(array $codes): string
    {
        return implode(', ', array_map(static fn(array $c): string => $c['type'] . ' ' . $c['code'], $codes));
    }

    private static function warning(string $level, string $message, string $detail, bool $blocking): array
    {
        return ['level' => $level, 'message' => $message, 'detail' => $detail, 'blocking' => $blocking];
    }
}
