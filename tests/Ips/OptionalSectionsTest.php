<?php

/**
 * Optional IPS sections (issue 12): immunizations, results and vital signs,
 * each on and off. Fixed data from tests/fixtures/ips-optional-rows.json and
 * the counting UUID source of IpsFixtures. With all sections off the Bundle
 * must equal tests/fixtures/ips-bundle-issue10-guide.json, the output of the
 * issue 10 builder (commit fb228cf) for the same chart.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Ips/OptionalSectionsTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPreview;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsValidator;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\Optional\OptionalSections;

require_once __DIR__ . '/../bootstrap.php';

const JSON_FLAGS = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
const IPS = 'http://hl7.org/fhir/uv/ips/StructureDefinition/';

$build = static function (bool $imm, bool $res, bool $vit): array {
    $options = OptionalFixtures::options($imm, $res, $vit);
    return (new IpsPreview($options, new IpsBuilder($options, IpsFixtures::uuids())))
        ->preview(OptionalFixtures::chart($options), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
};

// All off: same bytes as issue 10, even with optional data in the chart.
$off = $build(false, false, false);
check(json_encode($off['bundle'], JSON_FLAGS) . "\n" === fixture('ips-bundle-issue10-guide.json'), 'all sections off: Bundle byte for byte equal to the issue 10 output');
$default = IpsFixtures::options();
$defaultBundle = (new IpsBuilder($default, IpsFixtures::uuids()))->build(OptionalFixtures::chart($default), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
check($defaultBundle === $off['bundle'], 'default options (no setting given) behave as all off');
check(count($off['sections']) === 3, 'all off: preview lists only the three required sections');

// Immunizations on.
$imm = $build(true, false, false);
$section = OptionalFixtures::section($imm['bundle'], '11369-6');
check($section !== null && $section['title'] === 'Inmunizaciones', 'immunizations on: section 11369-6 present');
$resources = OptionalFixtures::entriesOf($imm['bundle'], $section);
check(count($resources) === 1 && $resources[0]['resourceType'] === 'Immunization', 'one Immunization (the refused one is not sent)');
check($resources[0]['meta']['profile'] === [IPS . 'Immunization-uv-ips'], 'Immunization declares the IPS profile');
check($resources[0]['vaccineCode']['coding'][0]['system'] === 'http://hl7.org/fhir/sid/cvx' && $resources[0]['vaccineCode']['coding'][0]['code'] === '208', 'CVX coding');
check($resources[0]['status'] === 'completed' && $resources[0]['occurrenceDateTime'] === '2026-10-02T09:15:00-04:00', 'status completed and occurrence with offset');
check($resources[0]['lotNumber'] === 'LOT-TEST-01', 'lot number');
check(OptionalFixtures::section($imm['bundle'], '30954-2') === null && OptionalFixtures::section($imm['bundle'], '8716-3') === null, 'other optional sections stay out');
check($imm['local_issues'] === [], 'local validation passes with immunizations');

// Results on.
$res = $build(false, true, false);
$section = OptionalFixtures::section($res['bundle'], '30954-2');
check($section !== null && $section['title'] === 'Resultados', 'results on: section 30954-2 present');
$resources = OptionalFixtures::entriesOf($res['bundle'], $section);
check(count($resources) === 2, 'two results (the cancelled one is not sent)');
$hb = $resources[0];
check($hb['meta']['profile'] === [IPS . 'Observation-results-laboratory-pathology-uv-ips'], 'result declares the IPS results profile');
check($hb['code']['coding'][0] === ['system' => 'http://loinc.org', 'code' => '718-7'] && $hb['code']['text'] === 'Hemoglobina', 'LOINC code with the result name');
check($hb['valueQuantity'] === ['value' => 12.8, 'unit' => 'g/dL', 'system' => 'http://unitsofmeasure.org', 'code' => 'g/dL'], 'value with UCUM unit');
check($hb['category'][0]['coding'][0]['code'] === 'laboratory' && $hb['status'] === 'final', 'category laboratory, status final');
$byUrl = IpsFixtures::byFullUrl($res['bundle']);
check($byUrl[$hb['performer'][0]['reference']]['resourceType'] === 'Organization', 'performer is the organization (IPS performer 1..*)');
check($hb['referenceRange'] === [['text' => '12.0-16.0']] && $hb['interpretation'][0]['coding'][0]['code'] === 'N', 'reference range and interpretation');
$ns1 = $resources[1];
check(!isset($ns1['code']['coding']) && $ns1['code']['text'] === 'Dengue NS1' && $ns1['valueString'] === 'Positivo', 'result without LOINC is sent as text with a text value');
check($ns1['effectiveDateTime'] === '2026-10-04T11:00:00-04:00', 'zero collection date skipped, report date used');
check($res['local_issues'] === [], 'local validation passes with results');

// Vital signs on.
$vit = $build(false, false, true);
$section = OptionalFixtures::section($vit['bundle'], '8716-3');
check($section !== null && $section['title'] === 'Signos vitales', 'vital signs on: section 8716-3 present');
$resources = OptionalFixtures::entriesOf($vit['bundle'], $section);
check(count($resources) === 8, 'eight Observations for the eight recorded values (head circumference 0 is not recorded)');
$byCode = [];
foreach ($resources as $r) {
    $byCode[$r['code']['coding'][0]['code']] = $r;
}
check($byCode['29463-7']['valueQuantity'] === ['value' => 65.0, 'unit' => 'kg', 'system' => 'http://unitsofmeasure.org', 'code' => 'kg'], 'weight converted from lb to kg');
check($byCode['8302-2']['valueQuantity']['value'] === 165.0 && $byCode['8302-2']['valueQuantity']['code'] === 'cm', 'height converted from in to cm');
check($byCode['8310-5']['valueQuantity']['value'] === 37.0 && $byCode['8310-5']['valueQuantity']['code'] === 'Cel', 'temperature converted from F to Cel');
check($byCode['8867-4']['valueQuantity']['code'] === '/min' && $byCode['2708-6']['valueQuantity']['code'] === '%' && $byCode['39156-5']['valueQuantity']['code'] === 'kg/m2', 'heart rate, oxygen saturation and BMI in UCUM');
$bp = $byCode['85354-9'];
check($bp['component'][0]['code']['coding'][0]['code'] === '8480-6' && $bp['component'][0]['valueQuantity']['value'] === 120.0 && $bp['component'][1]['valueQuantity']['code'] === 'mm[Hg]', 'blood pressure panel with systolic and diastolic in mm[Hg]');
check($bp['meta']['profile'] === ['http://hl7.org/fhir/StructureDefinition/bp'] && $byCode['29463-7']['meta']['profile'] === ['http://hl7.org/fhir/StructureDefinition/bodyweight'], 'R4 core vital signs profiles');
check($bp['category'][0]['coding'][0]['code'] === 'vital-signs', 'category vital-signs');
check($vit['local_issues'] === [], 'local validation passes with vital signs');

// All on: order, references, preview.
$all = $build(true, true, true);
$codes = array_map(static fn(array $s): string => $s['code']['coding'][0]['code'], $all['bundle']['entry'][0]['resource']['section']);
check($codes === ['11450-4', '10160-0', '48765-2', '11369-6', '30954-2', '8716-3'], 'required sections first, then immunizations, results, vital signs');
check($all['local_issues'] === [] && $all['can_publish'], 'all on: no local issue, publishing allowed');
preg_match_all('/"reference":"([^"]+)"/', json_encode($all['bundle']), $refs);
check(array_diff($refs[1], array_keys(IpsFixtures::byFullUrl($all['bundle']))) === [], 'every reference resolves inside the document');
$previewKeys = array_column($all['sections'], 'key');
check($previewKeys === ['problems', 'allergies', 'medications', 'immunizations', 'results', 'vital_signs'], 'preview lists the optional sections after the required ones');
$vitalsPreview = $all['sections'][5];
check($vitalsPreview['optional'] === true && count($vitalsPreview['items']) === 8 && $vitalsPreview['items'][0]['value'] === '120/80 mmHg', 'preview vital signs items with value text');

// On but empty: the section is not sent, the preview still shows it.
$options = OptionalFixtures::options(true, false, false);
$chart = OptionalFixtures::chart($options);
$chart[OptionalSections::IMMUNIZATIONS] = [];
$empty = (new IpsPreview($options, new IpsBuilder($options, IpsFixtures::uuids())))->preview($chart, IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
check(OptionalFixtures::section($empty['bundle'], '11369-6') === null, 'immunizations on without records: section left out');
check($empty['sections'][3]['key'] === 'immunizations' && $empty['sections'][3]['items'] === [], 'preview shows the empty optional section');

// Local rules catch broken optional resources.
$broken = $all['bundle'];
foreach ($broken['entry'] as $i => $entry) {
    if ($entry['resource']['resourceType'] === 'Observation' && $entry['resource']['category'][0]['coding'][0]['code'] === 'laboratory') {
        unset($broken['entry'][$i]['resource']['performer']);
    }
    if ($entry['resource']['resourceType'] === 'Immunization') {
        unset($broken['entry'][$i]['resource']['occurrenceDateTime'], $broken['entry'][$i]['resource']['meta']);
    }
    if (($entry['resource']['code']['coding'][0]['code'] ?? '') === '29463-7') {
        unset($broken['entry'][$i]['resource']['valueQuantity']['system']);
    }
}
$issues = array_column((new IpsValidator(OptionalFixtures::options(true, true, true)))->validate($broken), 'diagnostics');
check(in_array('Observation.performer is required by the IPS results profile.', $issues, true), 'missing performer reported');
check(in_array('Immunization.occurrence is required.', $issues, true), 'missing occurrence reported');
check(in_array('Every resource must declare meta.profile.', $issues, true), 'missing meta.profile reported on an optional resource');
check(in_array('A vital sign value needs a UCUM unit.', $issues, true), 'vital sign without UCUM system reported');

// Settings bounds.
checkThrows(static fn() => new OptionalSections(true, false, false, 'not a url'), \InvalidArgumentException::class, 'profile base must be http(s)');
checkThrows(static fn() => new OptionalSections(false, false, true, OptionalSections::DEFAULT_PROFILE_BASE, 0), \InvalidArgumentException::class, 'vital signs entries at least 1');
checkThrows(static fn() => new OptionalSections(false, true, false, OptionalSections::DEFAULT_PROFILE_BASE, 1, 101), \InvalidArgumentException::class, 'results at most 100');
check((new OptionalSections())->enabled() === [], 'default: no optional section (D8)');
