<?php

/**
 * Which optional IPS sections are sent (D8: all off by default, the guide
 * only asks for problems, allergies and medications) and the limits of each.
 * Immutable snapshot of the settings, read once per request (D14).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

final class OptionalSections
{
    public const IMMUNIZATIONS = 'immunizations';
    public const RESULTS = 'results';
    public const VITAL_SIGNS = 'vital_signs';

    /** Canonical base of the IPS 2.0.0-ballot profiles, the base the national guide 0.2.2 depends on. */
    public const DEFAULT_PROFILE_BASE = 'http://hl7.org/fhir/uv/ips/StructureDefinition';

    /** Bounds of the count settings; they keep the document and the reads small. */
    public const MAX_VITAL_SIGNS_ENTRIES = 20;
    public const MAX_RESULTS = 100;

    /**
     * @param bool   $immunizations     Send the Immunizations section (LOINC 11369-6).
     * @param bool   $results           Send the Results section (LOINC 30954-2).
     * @param bool   $vitalSigns        Send the Vital signs section (LOINC 8716-3).
     * @param string $profileBase       Canonical base of the IPS profiles, without trailing slash.
     * @param int    $vitalSignsEntries Most recent vitals forms read, 1 to MAX_VITAL_SIGNS_ENTRIES.
     * @param int    $resultsMax        Most recent procedure results read, 1 to MAX_RESULTS.
     * @throws \InvalidArgumentException When the base is not http(s) or a count is out of range.
     */
    public function __construct(
        public readonly bool $immunizations = false,
        public readonly bool $results = false,
        public readonly bool $vitalSigns = false,
        public readonly string $profileBase = self::DEFAULT_PROFILE_BASE,
        public readonly int $vitalSignsEntries = 1,
        public readonly int $resultsMax = 20
    ) {
        if (preg_match('#^https?://\S+$#', $profileBase) !== 1) {
            throw new \InvalidArgumentException('The IPS profile base must be an http(s) URL');
        }
        if ($vitalSignsEntries < 1 || $vitalSignsEntries > self::MAX_VITAL_SIGNS_ENTRIES) {
            throw new \InvalidArgumentException('Vital signs entries out of range');
        }
        if ($resultsMax < 1 || $resultsMax > self::MAX_RESULTS) {
            throw new \InvalidArgumentException('Results count out of range');
        }
    }

    /**
     * @param SettingsService $settings Module settings.
     * @return self Values of ips_section_* and the feature 12 settings.
     * @throws \OutOfBoundsException When a setting is not declared.
     * @throws \InvalidArgumentException When a stored value is out of range.
     */
    public static function fromSettings(SettingsService $settings): self
    {
        return new self(
            (bool)$settings->get('ips_section_immunizations'),
            (bool)$settings->get('ips_section_results'),
            (bool)$settings->get('ips_section_vital_signs'),
            rtrim(trim((string)$settings->get('ips_optional_profile_base')), '/'),
            (int)$settings->get('ips_vital_signs_entries'),
            (int)$settings->get('ips_results_max')
        );
    }

    /** @return list<string> Keys of the sections that are on, in document order. */
    public function enabled(): array
    {
        $on = [self::IMMUNIZATIONS => $this->immunizations, self::RESULTS => $this->results, self::VITAL_SIGNS => $this->vitalSigns];
        return array_keys(array_filter($on));
    }

    /**
     * @param string $name IPS profile name, for example Immunization-uv-ips.
     * @return string Canonical URL for meta.profile.
     */
    public function profile(string $name): string
    {
        return $this->profileBase . '/' . $name;
    }
}
