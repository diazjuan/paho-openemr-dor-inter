<?php

/**
 * Issue 23: import of the vital signs of a received IPS. Fixture
 * ips-bundle-vitals.json is the IPS this module published for test patient
 * pid 103 with the vital signs section on (8 Observations, metric units).
 * Checks: unit conversion to form_vitals units, items offered only with the
 * setting on, one encounter and one vitals form per measurement time,
 * unreadable vital signs shown but not selectable and never blocking the
 * rest, no second import, claim released on failure.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/ImportIps/VitalSignsImportTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartEquivalence;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ImportIpsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\IpsImportService;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\IpsItemExtractor;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\VitalSignsMap;

require_once __DIR__ . '/../bootstrap.php';

const DOC = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const PULSE = 'urn:uuid:83faef04-4595-4c42-a1e9-b90fbd705ade';
const TEMP = 'urn:uuid:1c36246f-f08a-45cb-920b-0d77794a670a';
const WEIGHT = 'urn:uuid:bb0787f8-0256-4710-8f7f-198400b25821';
const BP = 'urn:uuid:37281cba-eed3-446c-b8b9-834978ef1ace';

date_default_timezone_set('UTC');
$bundle = json_decode(fixture('ips-bundle-vitals.json'), true);
$patient = ['pid' => 103, 'system' => 'https://digital.msp.gob.do/fhir/sid/cedula', 'value' => '40269418327'];
$actor = ['user_id' => 1, 'username' => 'admin', 'groupname' => 'Default'];
$codeTypes = ImportIpsPage::codeTypes('http://www.whocc.no/atc');

/** Service with fresh in-memory stores. */
function vitalsService(array $codeTypes, bool $on, ?MemoryChartVitalsStore $vitals = null, ?MemoryImportItemRepository $imports = null): IpsImportService
{
    return new IpsImportService(new MemoryChartIssueStore(), $imports ?? new MemoryImportItemRepository(), new IpsItemExtractor($codeTypes, $on),
        new ChartEquivalence(ChartEquivalence::RULE_CODE_THEN_TEXT), $on ? ($vitals ?? new MemoryChartVitalsStore()) : null);
}

/** @return array<string, array> items by resource id */
function vitalItems(array $review): array
{
    $items = [];
    foreach ($review['groups'] as $group) {
        foreach ($group['items'] as $item) {
            $items[$item['resource_id']] = $item;
        }
    }
    return array_filter($items, static fn(array $i): bool => $i['list_type'] === VitalSignsMap::LIST_TYPE);
}

/** Bundle with one Observation changed. */
function withObservation(array $bundle, string $fullUrl, callable $change): array
{
    foreach ($bundle['entry'] as $i => $entry) {
        if ($entry['fullUrl'] === $fullUrl) {
            $bundle['entry'][$i]['resource'] = $change($entry['resource']);
        }
    }
    return $bundle;
}

// Unit conversion to the units form_vitals stores.
check(abs(VitalSignsMap::toStorage('weight', 65.0, 'kg') - 143.300470) < 0.0001, '65 kg stored as 143.3 lb');
check(abs(VitalSignsMap::toStorage('height', 165.0, 'cm') - 64.960630) < 0.0001, '165 cm stored as 64.96 in');
check(VitalSignsMap::toStorage('temperature', 37.0, 'Cel') === 98.6, '37 Cel stored as 98.6 degF');
check(VitalSignsMap::toStorage('temperature', 98.6, '[degF]') === 98.6, 'degF kept');
check(VitalSignsMap::toStorage('weight', 150.0, '[lb_av]') === 150.0, 'pounds kept');
check(VitalSignsMap::toStorage('weight', 65.0, 'stone') === null, 'unknown unit refused');
check(VitalSignsMap::toStorage('pulse', 72.0, 'kg') === null, 'unit of another kind refused');

// Setting off: no vital sign offered, other items unchanged.
$off = vitalsService($codeTypes, false)->review($patient, DOC, $bundle);
check(vitalItems($off) === [] && $off['counts']['total'] === 1, 'setting off: only the problem is offered');

// Setting on: 8 vital signs, all ticked, converted.
$vitalsStore = new MemoryChartVitalsStore();
$imports = new MemoryImportItemRepository();
$service = vitalsService($codeTypes, true, $vitalsStore, $imports);
$items = vitalItems($service->review($patient, DOC, $bundle));
check(count($items) === 8, 'eight vital signs offered');
check(array_filter($items, static fn(array $i): bool => !$i['checked']) === [], 'every readable vital sign ticked');
check($items[BP]['vitals'] === ['bps' => 120.0, 'bpd' => 80.0] && $items[BP]['details'] === '120 mmHg / 80 mmHg', 'blood pressure panel read from its components');
check($items[TEMP]['vitals'] === ['temperature' => 98.6] && $items[TEMP]['effective'] === '2026-12-09 08:00:00', 'temperature converted, time kept');
check($items[PULSE]['code_value'] === 'LOINC:8867-4' && $items[PULSE]['existing_id'] === null, 'LOINC code kept, no "Ya existe" check');

// Import: one encounter, one vitals form with every value.
$result = $service->import($patient, DOC, $bundle, array_keys($items), $actor);
check(count($result['created']) === 8 && $result['failed'] === [], 'eight vital signs imported');
check(count($vitalsStore->encounters) === 1 && count($vitalsStore->forms) === 1, 'one encounter and one vitals form (same time)');
$form = array_values($vitalsStore->forms)[0];
check(count($form['values']) === 9 && $form['values']['pulse'] === 72.0 && $form['date'] === '2026-12-09 08:00:00', 'vitals form holds the nine columns');
check(str_contains($form['note'], 'Received through the national network') && str_contains(array_values($vitalsStore->encounters)[0]['reason'], '2026-12-09'), 'source noted on the form and the encounter');
foreach ($imports->rows as $row) {
    check($row['list_type'] === 'vitals' && $row['list_id'] === array_key_first($vitalsStore->forms), 'import row ' . $row['resource_id'] . ' points to the vitals form');
}

// Second time: "Ya importado", nothing created.
$again = vitalItems($service->review($patient, DOC, $bundle));
check($again[PULSE]['imported'] && !$again[PULSE]['selectable'], 'imported vital sign not selectable again');
$second = $service->import($patient, DOC, $bundle, [PULSE], $actor);
check($second['created'] === [] && $second['skipped'] === [PULSE] && count($vitalsStore->forms) === 1, 'second import creates nothing');

// Unreadable vital signs: shown, not selectable, the rest still imported.
$odd = withObservation($bundle, TEMP, static fn(array $r): array => ['valueQuantity' => ['value' => 37, 'unit' => 'K', 'code' => 'K']] + $r);
$odd = withObservation($odd, WEIGHT, static function (array $r): array {
    unset($r['valueQuantity']);
    return $r;
});
$odd = withObservation($odd, PULSE, static function (array $r): array {
    unset($r['effectiveDateTime']);
    return $r;
});
$oddStore = new MemoryChartVitalsStore();
$oddService = vitalsService($codeTypes, true, $oddStore);
$oddItems = vitalItems($oddService->review($patient, DOC, $odd));
check($oddItems[TEMP]['problem'] === VitalSignsMap::PROBLEM_UNIT && !$oddItems[TEMP]['selectable'], 'unknown unit shown, not selectable');
check($oddItems[WEIGHT]['problem'] === VitalSignsMap::PROBLEM_VALUE && $oddItems[PULSE]['problem'] === VitalSignsMap::PROBLEM_DATE, 'missing value and missing date reported');
$selectable = array_keys(array_filter($oddItems, static fn(array $i): bool => $i['selectable']));
$oddResult = $oddService->import($patient, DOC, $odd, array_merge($selectable, [TEMP]), $actor);
check(count($oddResult['created']) === 5 && $oddResult['failed'] === [TEMP], 'five readable vital signs imported, the posted unreadable one failed');
check(!isset(array_values($oddStore->forms)[0]['values']['temperature']), 'unreadable value not written');

// Unknown code in the section: shown, not selectable.
$unknown = withObservation($bundle, PULSE, static fn(array $r): array => ['code' => ['coding' => [['system' => VitalSignsMap::LOINC, 'code' => '8287-5', 'display' => 'Head circumference by tape']]]] + $r);
$unknownItems = vitalItems(vitalsService($codeTypes, true)->review($patient, DOC, $unknown));
check($unknownItems[PULSE]['problem'] === VitalSignsMap::PROBLEM_CODE && $unknownItems[PULSE]['title'] === 'Head circumference by tape [8287-5]', 'unsupported code shown with its own text');

// A failed vitals form releases the claims; a later request reuses the encounter.
$failStore = new MemoryChartVitalsStore();
$failImports = new MemoryImportItemRepository();
$failService = vitalsService($codeTypes, true, $failStore, $failImports);
$failStore->failVitals = true;
$failed = $failService->import($patient, DOC, $bundle, [PULSE, TEMP], $actor);
check(count($failed['failed']) === 2 && $failImports->rows === [], 'failed vitals form released both claims');
$failStore->failVitals = false;
$failStore->byDocument['103|' . DOC] = array_key_first($failStore->encounters);
$retry = $failService->import($patient, DOC, $bundle, [PULSE, TEMP], $actor);
check(count($retry['created']) === 2 && count($failStore->encounters) === 1, 'retry imports and reuses the encounter of the document');

// Category vital-signs outside the section is offered; a lab Observation is not.
$moved = $bundle;
$moved['entry'][0]['resource']['section'][3]['entry'] = [];
$movedItems = vitalItems(vitalsService($codeTypes, true)->review($patient, DOC, $moved));
check(count($movedItems) === 8, 'vital signs found by category when no section lists them');
$lab = withObservation($moved, PULSE, static function (array $r): array {
    $r['category'] = [['coding' => [['code' => 'laboratory']]]];
    return $r;
});
check(count(vitalItems(vitalsService($codeTypes, true)->review($patient, DOC, $lab))) === 7, 'laboratory Observation outside the section not offered');
check(str_contains(IpsImportService::vitalsNote(['organization' => '', 'document_date' => '']), 'unknown organization'), 'note without organization');
