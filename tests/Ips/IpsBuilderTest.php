<?php

/**
 * IPS builder (issue 10): chart rows to BundleNPSDO. Fixed data from
 * tests/fixtures/ips-chart-rows.json and a counting UUID source, so the
 * Bundle is the same on every run. Covers the acceptance criteria on the
 * three sections, meta.profile, urn:uuid references, Composition first,
 * document identifier system, practitioner identifier system (CORE-004),
 * empty sections, the Composition profile and author settings, and the
 * structure of the Postman IPS example.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Ips/IpsBuilderTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\ChartAssembler;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPreview;

require_once __DIR__ . '/../bootstrap.php';

$options = IpsFixtures::options();
$chart = IpsFixtures::chart($options);

// Chart: one active problem (the resolved one is dropped), one allergy, two medication records merged into one.
check(count($chart['problems']) === 1 && $chart['problems'][0]['codes'][0]['code'] === 'A97.9', 'one active ICD-10 problem');
check(count($chart['allergies']) === 1 && $chart['allergies'][0]['codes'] === [], 'one text-only allergy');
check(count($chart['medications']) === 1, 'list medication and prescription of the same drug become one');
check($chart['medications'][0]['sources'] === ['list', 'prescription'], 'merged medication keeps both sources');
check($chart['medications'][0]['dosage'] === '2 inhalaciones cada 6 horas', 'prescription dosage fills the list record');
check($chart['patient']['family'] === 'Rodríguez' && $chart['patient']['second_surname'] === 'Peña', 'second surname comes from the link table and is not repeated in family');

// Diagnosis codes: a final dot is removed, the dot of a subcategory stays.
$codes = static fn(string $field): array => array_column(ChartAssembler::codes($field), 'code');
check($codes('ICD10:I10.') === ['I10'], 'ICD-10 code typed with a final dot');
check($codes('ICD10:E08.22;ICD10:I10. ;SNOMED-CT:38341003') === ['E08.22', 'I10', '38341003'], 'other codes are unchanged');
check($codes('ICD10:.') === [] && $codes('ICD10:') === [] && $codes('I10') === [], 'a field without a usable code gives none');
$dotted = $chart;
$dotted['problems'][0]['codes'] = ChartAssembler::codes('ICD10:I10.');
$dotted['problems'][0]['title'] = 'hypertension';
$json = (string)json_encode((new IpsBuilder($options, IpsFixtures::uuids()))->build($dotted, IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP));
check(str_contains($json, '"code":"I10"') && str_contains($json, 'hypertension I10.<') && !str_contains($json, 'I10..'), 'document sends I10 and the section text has one dot');

// Preview sections.
$preview = (new IpsPreview($options, new IpsBuilder($options, IpsFixtures::uuids())))->preview($chart, IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
$sections = array_column($preview['sections'], 'items', 'code');
check(array_keys($sections) === ['11450-4', '48765-2', '10160-0'], 'preview shows the three required sections');
check(count($sections['11450-4']) === 1 && $sections['11450-4'][0]['codes'] === 'ICD10 A97.9', 'problem section item with its ICD-10 code');
check(count($sections['48765-2']) === 1 && $sections['48765-2'][0]['label'] === 'Penicilina / amoxicilina', 'allergy section item as text');
check(count($sections['10160-0']) === 1 && str_starts_with($sections['10160-0'][0]['codes'], 'ATC R03AC02'), 'medication section has one item with ATC');
check($preview['can_publish'] === true, 'complete guide-like chart can be published');
check($preview['local_issues'] === [], 'local validation finds nothing in the built Bundle');

// Bundle structure.
$bundle = $preview['bundle'];
$base = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/';
check($bundle['type'] === 'document' && $bundle['meta']['profile'] === [$base . 'BundleNPSDO'], 'Bundle is a BundleNPSDO document');
check($bundle['identifier']['system'] === 'https://digital.msp.gob.do/fhir/sid/documento' && $bundle['identifier']['value'] !== '', 'Bundle identifier uses the document identifier system setting');
check($bundle['timestamp'] === IpsFixtures::TIMESTAMP, 'timestamp set');
check($bundle['entry'][0]['resource']['resourceType'] === 'Composition', 'Composition is the first entry');
$resources = IpsFixtures::byFullUrl($bundle);
$allProfiles = true;
$allUrn = true;
foreach ($bundle['entry'] as $entry) {
    $allProfiles = $allProfiles && !empty($entry['resource']['meta']['profile'][0]);
    $allUrn = $allUrn && preg_match('/^urn:uuid:[0-9a-f-]{36}$/', $entry['fullUrl']) === 1;
}
check($allProfiles, 'every resource declares meta.profile');
check($allUrn, 'every fullUrl is a urn:uuid');
$json = json_encode($bundle);
preg_match_all('/"reference":"([^"]+)"/', $json, $refs);
check($refs[1] !== [] && array_diff($refs[1], array_keys($resources)) === [], 'every reference resolves to an entry fullUrl');

// Composition.
$composition = $bundle['entry'][0]['resource'];
check($composition['meta']['profile'] === [$base . 'CompositionDONPS'], 'Composition profile follows the setting (default CompositionDONPS)');
check($composition['type']['coding'][0]['code'] === '60591-5' && $composition['status'] === 'final', 'Composition type 60591-5, status final');
check(count($composition['author']) === 2, 'author setting both: practitioner and organization');
check($resources[$composition['author'][0]['reference']]['resourceType'] === 'Practitioner', 'first author is the practitioner');
check($resources[$composition['custodian']['reference']]['resourceType'] === 'Organization', 'custodian is the organization');

// Practitioner identifier (CORE-004) and Patient identifier.
$practitioner = $resources[$composition['author'][0]['reference']];
check($practitioner['identifier'][0]['system'] === 'https://digital.msp.gob.do/fhir/sid/exequatur', 'practitioner identifier carries the system of its type');
check($practitioner['identifier'][0]['type']['coding'][0]['code'] === 'EX' && $practitioner['qualification'][0]['code']['coding'][0]['code'] === 'MG', 'practitioner type EX and specialty MG');
check($practitioner['name'][0]['family'] === 'Rodríguez' && $practitioner['name'][0]['extension'][0]['valueString'] === 'Martínez', 'practitioner second surname in its extension');
$patient = $resources[$composition['subject']['reference']];
check($patient['identifier'][0]['type']['coding'][0]['code'] === 'CED' && $patient['identifier'][0]['value'] === '00019980317', 'patient cédula with type CED');
check($patient['name'][0]['given'] === ['María', 'Altagracia'] && $patient['birthDate'] === '1998-03-14' && $patient['gender'] === 'female', 'patient name, birth date and gender');

// Medication statement.
$meds = array_values(array_filter($resources, static fn(array $r): bool => $r['resourceType'] === 'MedicationStatement'));
check(count($meds) === 1, 'one MedicationStatement after deduplication');
check($meds[0]['medicationCodeableConcept']['coding'][0] === ['system' => 'http://www.whocc.no/atc', 'code' => 'R03AC02', 'display' => 'salbutamol'], 'ATC coding from the record');

// Structure matches the Postman IPS example except the Composition profile.
$postman = json_decode(fixture('ips-postman-document.json'), true);
$profilesOf = static fn(array $b): array => array_map(static fn(array $e): string => $e['resource']['resourceType'] . ' ' . basename($e['resource']['meta']['profile'][0]), $b['entry']);
$ours = array_values(array_unique($profilesOf($bundle)));
$theirs = array_values(array_unique($profilesOf($postman)));
check(array_slice($ours, 1) === array_slice($theirs, 1), 'resource order and profiles match the Postman example');
check($theirs[0] === 'Composition CompositionDO' && $ours[0] === 'Composition CompositionDONPS', 'only the Composition profile differs (setting)');
$codesOf = static fn(array $b): array => array_map(static fn(array $s): string => $s['code']['coding'][0]['code'] . ' ' . $s['title'], $b['entry'][0]['resource']['section']);
check($codesOf($bundle) === $codesOf($postman), 'section codes, titles and order match the Postman example');
check($postman['identifier']['system'] === $bundle['identifier']['system'], 'same document identifier system as the Postman example');

// Composition profile and author settings.
$doOptions = IpsFixtures::options(['compositionProfile' => 'CompositionDO', 'authorMode' => 'organization']);
$doBundle = (new IpsBuilder($doOptions, IpsFixtures::uuids()))->build(IpsFixtures::chart($doOptions), null, IpsFixtures::TIMESTAMP);
check($doBundle['entry'][0]['resource']['meta']['profile'] === [$base . 'CompositionDO'], 'Composition profile CompositionDO when set');
$doResources = IpsFixtures::byFullUrl($doBundle);
check(count($doBundle['entry'][0]['resource']['author']) === 1 && $doResources[$doBundle['entry'][0]['resource']['author'][0]['reference']]['resourceType'] === 'Organization', 'author setting organization');
check(!in_array('Practitioner', array_column(array_column($doBundle['entry'], 'resource'), 'resourceType'), true), 'no Practitioner entry when only the organization authors');

// Empty sections carry emptyReason and narrative.
$rows = IpsFixtures::rows();
$rows['problems'] = $rows['allergies'] = $rows['medications'] = $rows['prescriptions'] = [];
$empty = (new IpsBuilder($options, IpsFixtures::uuids()))->build(IpsFixtures::chart($options, $rows), IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
$emptyOk = true;
foreach ($empty['entry'][0]['resource']['section'] as $section) {
    $emptyOk = $emptyOk && !isset($section['entry']) && $section['emptyReason']['coding'][0]['code'] === 'unavailable' && str_contains($section['text']['div'], 'No hay información');
}
check(count($empty['entry'][0]['resource']['section']) === 3 && $emptyOk, 'three sections even when empty, with emptyReason and narrative');

// Narrative escapes markup from the chart.
$rows = IpsFixtures::rows();
$rows['allergies'][0]['title'] = '<script>x</script> & co';
$escapedBundle = (new IpsBuilder($options, IpsFixtures::uuids()))->build(IpsFixtures::chart($options, $rows), null, IpsFixtures::TIMESTAMP);
$divs = '';
foreach ($escapedBundle['entry'] as $entry) {
    $divs .= ($entry['resource']['text']['div'] ?? '');
    foreach ($entry['resource']['section'] ?? [] as $section) {
        $divs .= $section['text']['div'];
    }
}
check(!str_contains($divs, '<script>') && str_contains($divs, '&lt;script&gt;x&lt;/script&gt; &amp; co'), 'narrative text is escaped');

checkThrows(static fn() => (new IpsBuilder($options))->build([], null, IpsFixtures::TIMESTAMP), \InvalidArgumentException::class, 'chart without patient is rejected');
check(preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', IpsBuilder::randomUuid()) === 1, 'random UUIDs are version 4');
