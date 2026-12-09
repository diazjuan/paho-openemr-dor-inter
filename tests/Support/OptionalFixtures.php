<?php

/**
 * Fixed test data for the optional IPS sections (issue 12): options with
 * chosen sections on, and the IpsFixtures chart extended with the items of
 * tests/fixtures/ips-optional-rows.json. Test data only.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalChartAssembler;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalSections;

final class OptionalFixtures
{
    /** Fixed zone of the stored datetimes; the Dominican Republic has no daylight saving time. */
    public const ZONE = 'America/Santo_Domingo';

    /**
     * @param bool $immunizations Immunizations on.
     * @param bool $results       Results on.
     * @param bool $vitalSigns    Vital signs on.
     * @return IpsOptions Guide defaults of IpsFixtures with these sections.
     */
    public static function options(bool $immunizations, bool $results, bool $vitalSigns): IpsOptions
    {
        return IpsFixtures::options(['optional' => new OptionalSections($immunizations, $results, $vitalSigns)]);
    }

    /**
     * @param IpsOptions $options Options.
     * @return array IpsFixtures chart plus immunizations, results and vital_signs items
     *               (all three keys, whatever the settings; the builder must ignore those that are off).
     */
    public static function chart(IpsOptions $options): array
    {
        $rows = json_decode(fixture('ips-optional-rows.json'), true, 32, JSON_THROW_ON_ERROR);
        $tz = new \DateTimeZone(self::ZONE);
        return IpsFixtures::chart($options) + [
            OptionalSections::IMMUNIZATIONS => OptionalChartAssembler::immunizations($rows['immunizations'], $tz),
            OptionalSections::RESULTS => OptionalChartAssembler::results($rows['results'], $tz),
            OptionalSections::VITAL_SIGNS => OptionalChartAssembler::vitals($rows['vitals'], $tz),
        ];
    }

    /**
     * @param array  $bundle Document Bundle.
     * @param string $code   Section LOINC code.
     * @return array|null The Composition section with this code.
     */
    public static function section(array $bundle, string $code): ?array
    {
        foreach ($bundle['entry'][0]['resource']['section'] as $section) {
            if ($section['code']['coding'][0]['code'] === $code) {
                return $section;
            }
        }
        return null;
    }

    /**
     * @param array $bundle  Document Bundle.
     * @param array $section Composition section.
     * @return list<array> Resources the section entries point at.
     */
    public static function entriesOf(array $bundle, array $section): array
    {
        $byUrl = IpsFixtures::byFullUrl($bundle);
        return array_map(static fn(array $e): array => $byUrl[$e['reference']], $section['entry'] ?? []);
    }
}
