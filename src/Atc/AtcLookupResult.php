<?php

/**
 * Answer of AtcLookupService for one medication. Immutable.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc;

final class AtcLookupResult
{
    /** The medication record carries an ATC code itself. */
    public const CODED = 'coded';
    /** The code comes from paio_dor_atc_map by drug name. */
    public const MAPPED = 'mapped';
    /** No code; the publish preview warns or sends text (setting atc_unmapped_behaviour). */
    public const UNMAPPED = 'unmapped';

    public readonly string $status;
    public readonly ?string $code;
    public readonly ?string $display;
    public readonly string $system;
    public readonly ?int $mapId;

    /**
     * @param string      $status CODED, MAPPED or UNMAPPED.
     * @param string|null $code   ATC code; null only when UNMAPPED.
     * @param string|null $display ATC name when known.
     * @param string      $system Code system URI (setting atc_system).
     * @param int|null    $mapId  paio_dor_atc_map.id when MAPPED.
     * @throws \InvalidArgumentException When status and code disagree.
     */
    public function __construct(string $status, ?string $code, ?string $display, string $system, ?int $mapId = null)
    {
        if (!in_array($status, [self::CODED, self::MAPPED, self::UNMAPPED], true)) {
            throw new \InvalidArgumentException('Unknown ATC lookup status ' . $status);
        }
        if (($status === self::UNMAPPED) !== ($code === null)) {
            throw new \InvalidArgumentException('An ATC lookup result has a code unless it is unmapped');
        }
        $this->status = $status;
        $this->code = $code;
        $this->display = $display;
        $this->system = $system;
        $this->mapId = $mapId;
    }

    /**
     * @return bool True when a code was found by either path.
     */
    public function hasCode(): bool
    {
        return $this->code !== null;
    }
}
