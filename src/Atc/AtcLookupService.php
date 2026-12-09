<?php

/**
 * Answers "which ATC code for this medication" (issue 07, used by the
 * publish preview in issue 10):
 *
 * 1. coded: the record's code field holds ATC:<code> (medication issue picker);
 * 2. mapped: paio_dor_atc_map has the normalized drug name;
 * 3. unmapped: neither.
 *
 * Read-only. What to do with an unmapped medication is the caller's choice,
 * driven by unmappedBehaviour().
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

final class AtcLookupService
{
    /** Guide value set medicamentos-do-vs includes this system. */
    public const DEFAULT_SYSTEM = 'http://www.whocc.no/atc';

    public const UNMAPPED_BLOCK = 'block';
    public const UNMAPPED_TEXT = 'text';

    private AtcMapRepository $map;
    private AtcCodeCatalogue $catalogue;
    private string $system;
    private string $unmappedBehaviour;

    /**
     * @param AtcMapRepository $map               Mapping table.
     * @param AtcCodeCatalogue $catalogue         ATC codes in OpenEMR `codes`, for display names.
     * @param string           $system            Code system URI put on every result.
     * @param string           $unmappedBehaviour UNMAPPED_BLOCK or UNMAPPED_TEXT.
     * @throws \InvalidArgumentException When system is empty or the behaviour is unknown.
     */
    public function __construct(AtcMapRepository $map, AtcCodeCatalogue $catalogue, string $system = self::DEFAULT_SYSTEM, string $unmappedBehaviour = self::UNMAPPED_BLOCK)
    {
        if (trim($system) === '') {
            throw new \InvalidArgumentException('ATC system URI is empty');
        }
        if (!in_array($unmappedBehaviour, [self::UNMAPPED_BLOCK, self::UNMAPPED_TEXT], true)) {
            throw new \InvalidArgumentException('Unknown unmapped behaviour ' . $unmappedBehaviour);
        }
        $this->map = $map;
        $this->catalogue = $catalogue;
        $this->system = trim($system);
        $this->unmappedBehaviour = $unmappedBehaviour;
    }

    /**
     * Build from the module settings atc_system and atc_unmapped_behaviour.
     *
     * @param SettingsService $settings Module settings.
     * @return self
     * @throws \OutOfBoundsException When the 07-atc settings are not declared.
     */
    public static function fromSettings(SettingsService $settings): self
    {
        return new self(
            new AtcMapRepository(),
            new AtcCodeCatalogue(),
            (string)$settings->get('atc_system'),
            (string)$settings->get('atc_unmapped_behaviour')
        );
    }

    /**
     * @param string|null $codeField Code field of the record, for example lists.diagnosis
     *                               ("ATC:R03AC02" or "RXCUI:123;ATC:A07CA"); null for prescriptions.
     * @param string      $drugName  lists.title or prescriptions.drug.
     * @return AtcLookupResult Coded first, then mapped, otherwise unmapped. A name that cannot
     *                         be normalized (invalid UTF-8, too long) reads as unmapped.
     */
    public function lookup(?string $codeField, string $drugName): AtcLookupResult
    {
        $code = AtcCode::firstFromCodeField($codeField);
        if ($code !== null) {
            return new AtcLookupResult(AtcLookupResult::CODED, $code, $this->catalogue->display($code), $this->system);
        }
        try {
            $row = $this->map->findByName($drugName);
        } catch (\InvalidArgumentException $e) {
            return new AtcLookupResult(AtcLookupResult::UNMAPPED, null, null, $this->system);
        }
        if ($row !== null) {
            $mapped = AtcCode::normalize((string)$row['atc_code']);
            if ($mapped !== null) {
                return new AtcLookupResult(AtcLookupResult::MAPPED, $mapped, (string)$row['atc_display'], $this->system, (int)$row['id']);
            }
        }
        return new AtcLookupResult(AtcLookupResult::UNMAPPED, null, null, $this->system);
    }

    /**
     * @return string UNMAPPED_BLOCK (publish waits for a code) or UNMAPPED_TEXT (send text only).
     */
    public function unmappedBehaviour(): string
    {
        return $this->unmappedBehaviour;
    }
}
