<?php

/**
 * Fixed test data for the IPS tests (issue 10): options with the guide
 * defaults, a chart assembled from tests/fixtures/ips-chart-rows.json, a
 * practitioner profile in the shape of PractitionerProfileService::profile(),
 * a fake ATC lookup and a counting UUID source. Test data only.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcCode;
use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcLookupResult;
use OpenEMR\Modules\PahoOpenemrDorInter\Atc\DrugNameNormalizer;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\ChartAssembler;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\MedicationMerger;

final class IpsFixtures
{
    public const TODAY = '2026-12-08';
    public const TIMESTAMP = '2026-12-08T10:30:00-04:00';
    public const ATC = 'http://www.whocc.no/atc';

    /**
     * @param array $overrides Constructor argument name => value.
     * @return IpsOptions Guide defaults with an organization value set.
     */
    public static function options(array $overrides = []): IpsOptions
    {
        $values = $overrides + [
            'profileBase' => 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition',
            'compositionProfile' => 'CompositionDONPS',
            'authorMode' => 'both',
            'medicationsSource' => 'both',
            'unmappedBehaviour' => 'block',
            'documentSystem' => 'https://digital.msp.gob.do/fhir/sid/documento',
            'orgSystem' => 'https://digital.msp.gob.do/identifiers/organization',
            'orgValue' => 'ORG-TEST-001',
            'orgType' => 'prov',
            'facilityName' => 'Hospital de prueba',
            'patientSystem' => 'https://digital.msp.gob.do/fhir/sid/cedula',
            'patientIdType' => 'CED',
            'cedulaField' => 'ss',
            'secondSurnameUrl' => 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO',
            'localValidation' => true,
            'validateUrl' => '',
        ];
        return new IpsOptions(...$values);
    }

    /** @return array Raw rows of the fixture file. */
    public static function rows(): array
    {
        return json_decode(fixture('ips-chart-rows.json'), true, 32, JSON_THROW_ON_ERROR);
    }

    /**
     * @param IpsOptions $options Options.
     * @param array|null $rows    Raw rows; null uses the fixture.
     * @param array      $map     Normalized drug name => ATC code for the fake mapping table.
     * @return array Chart array as ChartReader::read() returns it.
     */
    public static function chart(IpsOptions $options, ?array $rows = null, array $map = []): array
    {
        $rows ??= self::rows();
        return [
            'pid' => (int)$rows['patient']['pid'],
            'patient' => ChartAssembler::patient($rows['patient'], $rows['link'], $options),
            'problems' => ChartAssembler::problems($rows['problems'], self::TODAY),
            'allergies' => ChartAssembler::allergies($rows['allergies'], self::TODAY),
            'medications' => MedicationMerger::merge($rows['medications'], $rows['prescriptions'], $options->medicationsSource, self::lookup($map), self::TODAY),
            'truncated' => false,
        ];
    }

    /**
     * @param array $map Normalized drug name => ATC code.
     * @return \Closure Fake of AtcLookupService::lookup(): coded from the field, then the map, else unmapped.
     */
    public static function lookup(array $map = []): \Closure
    {
        return static function (?string $field, string $name) use ($map): AtcLookupResult {
            $code = AtcCode::firstFromCodeField($field);
            if ($code !== null) {
                return new AtcLookupResult(AtcLookupResult::CODED, $code, 'salbutamol', self::ATC);
            }
            $key = DrugNameNormalizer::normalize($name);
            if (isset($map[$key])) {
                return new AtcLookupResult(AtcLookupResult::MAPPED, $map[$key], 'mapped ' . $map[$key], self::ATC, 1);
            }
            return new AtcLookupResult(AtcLookupResult::UNMAPPED, null, null, self::ATC);
        };
    }

    /**
     * @param bool $complete False gives a user without a profile row.
     * @return array Profile in the shape of PractitionerProfileService::profile().
     */
    public static function practitioner(bool $complete = true): array
    {
        $base = ['user_id' => 5, 'username' => 'opsdoc01', 'given' => 'Laura', 'family' => 'Rodríguez Martínez', 'second_surname' => null];
        if (!$complete) {
            return $base + ['complete' => false, 'problems' => ['no_profile'], 'identifier' => null, 'specialty' => null];
        }
        return array_merge($base, [
            'complete' => true, 'problems' => [], 'second_surname' => 'Martínez',
            'identifier' => [
                'type' => 'EX', 'type_display' => 'Exequátur',
                'type_system' => 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSIdentificadoresPersona',
                'system' => 'https://digital.msp.gob.do/fhir/sid/exequatur', 'value' => 'EX-TEST-0001',
            ],
            'specialty' => ['code' => 'MG', 'display' => 'Medicina general', 'system' => 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSEspecialidadDO', 'defaulted' => false],
        ]);
    }

    /** @return \Closure Returns 00000000-0000-4000-8000-000000000001, ...002, and so on. */
    public static function uuids(): \Closure
    {
        $n = 0;
        return static function () use (&$n): string {
            $n++;
            return sprintf('00000000-0000-4000-8000-%012d', $n);
        };
    }

    /**
     * @param array $bundle Document Bundle.
     * @return array<string, array> fullUrl => resource.
     */
    public static function byFullUrl(array $bundle): array
    {
        $out = [];
        foreach ($bundle['entry'] as $entry) {
            $out[$entry['fullUrl']] = $entry['resource'];
        }
        return $out;
    }
}
