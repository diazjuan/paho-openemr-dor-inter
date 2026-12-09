<?php

/**
 * Adds the optional IPS sections to the document built by IpsBuilder and
 * lists them for the preview. A section is added only when its setting is on
 * and the chart has items for it; a section that is on but empty is left out
 * (the IPS base makes these sections 0..1). With every section off nothing is
 * added and no UUID is drawn, so the Bundle is the one of issue 10.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional;

final class OptionalSectionBuilder
{
    /**
     * @param OptionalSections $sections   Which sections are on.
     * @param array            $chart      Chart array; optional keys come from OptionalChartReader.
     * @param string           $patientRef urn:uuid of the Patient entry.
     * @param string           $orgRef     urn:uuid of the Organization entry.
     * @param \Closure         $urn        fn(): string returning a new urn:uuid.
     * @param array            $entries    Bundle entries [fullUrl, resource]; resources are appended.
     * @return array<string, list<array{ref: string, text: string}>> Section key => entries, in document order.
     */
    public static function addEntries(OptionalSections $sections, array $chart, string $patientRef, string $orgRef, \Closure $urn, array &$entries): array
    {
        $out = [];
        foreach ($sections->enabled() as $key) {
            $items = is_array($chart[$key] ?? null) ? $chart[$key] : [];
            $refs = [];
            foreach ($items as $item) {
                foreach (self::resources($key, $item, $patientRef, $orgRef, $sections) as $resource) {
                    $ref = $urn();
                    $entries[] = [$ref, $resource];
                    $refs[] = ['ref' => $ref, 'text' => self::narrativeText($resource)];
                }
            }
            if ($refs !== []) {
                $out[$key] = $refs;
            }
        }
        return $out;
    }

    /**
     * @param OptionalSections $sections Which sections are on.
     * @param array            $chart    Chart array.
     * @return list<array{key: string, code: string, title: string, optional: bool, items: list<array>}>
     *         Preview sections; items: label, codes, value, date (Y-m-d H:i, local time of the chart), status, sources, dosage.
     */
    public static function previewSections(OptionalSections $sections, array $chart): array
    {
        $out = [];
        foreach ($sections->enabled() as $key) {
            $definition = OptionalCodes::SECTIONS[$key];
            $items = is_array($chart[$key] ?? null) ? $chart[$key] : [];
            $out[] = ['key' => $key, 'code' => $definition['code'], 'title' => $definition['title'], 'optional' => true, 'items' => self::previewItems($key, $items)];
        }
        return $out;
    }

    private static function resources(string $key, array $item, string $patientRef, string $orgRef, OptionalSections $sections): array
    {
        return match ($key) {
            OptionalSections::IMMUNIZATIONS => [OptionalResourceFactory::immunization($item, $patientRef, $sections)],
            OptionalSections::RESULTS => [OptionalResourceFactory::result($item, $patientRef, $orgRef, $sections)],
            OptionalSections::VITAL_SIGNS => OptionalResourceFactory::vitalSigns($item, $patientRef, $orgRef),
        };
    }

    private static function previewItems(string $key, array $items): array
    {
        $rows = [];
        foreach ($items as $item) {
            if ($key === OptionalSections::IMMUNIZATIONS) {
                $rows[] = self::row($item['vaccine'], $item['cvx'] !== '' ? 'CVX ' . $item['cvx'] : '', $item['lot'], $item['date']);
            } elseif ($key === OptionalSections::RESULTS) {
                $rows[] = self::row($item['name'], $item['loinc'] !== '' ? 'LOINC ' . $item['loinc'] : '', OptionalResourceFactory::valueText($item), $item['date']);
            } else {
                foreach ($item['measures'] as $measure) {
                    $definition = OptionalCodes::VITALS[$measure['key']];
                    $rows[] = self::row($definition['label'], 'LOINC ' . $definition['loinc'], OptionalResourceFactory::measureText($measure), $item['date']);
                }
            }
        }
        return $rows;
    }

    private static function row(string $label, string $codes, string $value, string $date): array
    {
        $shown = str_contains($date, 'T') ? str_replace('T', ' ', substr($date, 0, 16)) : $date;
        return ['label' => $label, 'codes' => $codes, 'value' => $value, 'date' => $shown, 'status' => '', 'sources' => [], 'dosage' => ''];
    }

    /** Plain text of the resource narrative, for the section narrative. */
    private static function narrativeText(array $resource): string
    {
        return html_entity_decode(strip_tags((string)($resource['text']['div'] ?? '')), ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
