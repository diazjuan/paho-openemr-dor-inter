<?php

/**
 * Issue 25: the case notification and the cancer document carry what the
 * guide requires, in the shape of the guide examples, and the form checks
 * refuse what the guide would refuse.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\Reports\ReportBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Reports\ReportCodes;
use OpenEMR\Modules\PahoOpenemrDorInter\Reports\ReportInput;
use OpenEMR\Modules\PahoOpenemrDorInter\Reports\ReportPage;

require_once __DIR__ . '/../bootstrap.php';

$base = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition';
$options = new IpsOptions($base, 'CompositionDONPS', 'both', 'both', 'block', 'urn:ietf:rfc:3986', 'https://org.example/id',
    'ORG-1', 'prov', 'Hospital Prueba', 'https://pac.example/ced', 'CED', 'ss', $base . '/SegundoApellidoDO', true, '');
$n = 0;
$uuid = static function () use (&$n): string {
    $n++;
    return sprintf('00000000-0000-4000-8000-%012d', $n);
};
$patient = ['given' => ['Ana'], 'family' => 'Pérez', 'second_surname' => null, 'gender' => 'female', 'birth_date' => '1990-01-01',
    'address' => ['line' => '', 'city' => '', 'state' => '', 'postal_code' => '', 'country' => ''], 'phone' => '', 'email' => '',
    'identifier' => ['system' => 'https://pac.example/ced', 'value' => '00100000001', 'type' => 'CED']];

// Case notification, dengue as in the guide example.
$case = ReportInput::fromRequest(['kind' => 'ECR', 'code' => 'A90.', 'title' => 'Dengue', 'verification' => 'confirmed',
    'onset' => '2026-10-25', 'recorded' => '2026-10-26'], '2026-12-16');
check($case['errors'] === [], 'dengue case has no form error');
check($case['code'] === 'A90', 'trailing dot of the OpenEMR code removed');
check(ReportInput::icd10('C50.412') === 'C50.4' && ReportInput::icd10('c61.') === 'C61' && ReportInput::icd10('A97.9') === 'A97.9', 'ICD-10-CM codes sent as the WHO code');
$cm = ReportInput::fromRequest(['kind' => 'ONCO', 'code' => 'C50.412', 'title' => 'Mama', 'onset' => '2026-10-16', 'topography_code' => 'C50.4'], '2026-12-16');
check($cm['errors'] === [] && $cm['code'] === 'C50.4', 'C50.412 from the chart accepted as C50.4');
$bundle = (new ReportBuilder($options, $uuid))->build(ReportCodes::ECR, $patient, $case, '2026-10-26T10:00:00-04:00');
$entries = $bundle['entry'];
check($bundle['meta']['profile'] === [$base . '/BundleNotifDO'], 'Bundle profile BundleNotifDO');
check($bundle['type'] === 'document' && $bundle['identifier']['value'] !== '' && $bundle['timestamp'] !== '', 'identifier and timestamp present');
check(count($entries) >= 4, 'at least 4 entries (BundleNotifDO)');
check($entries[0]['resource']['resourceType'] === 'Composition', 'Composition first');
$composition = $entries[0]['resource'];
check($composition['type']['coding'][0]['code'] === '68991-9', 'Composition type 68991-9');
check($composition['meta']['profile'] === [$base . '/CompositionDONotif'], 'Composition profile CompositionDONotif');
$section = $composition['section'][0];
check($section['code']['coding'][0] === ['system' => 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSSeccionesNotificacionDO', 'code' => 'evento'], 'section evento of CSSeccionesNotificacionDO');
check($section['title'] !== '' && isset($section['text']['div']) && count($section['entry']) === 1, 'section has title, text and one entry');
$condition = $entries[3]['resource'];
check($section['entry'][0]['reference'] === $entries[3]['fullUrl'], 'section points at the case Condition');
check($condition['meta']['profile'] === [$base . '/ConditionCasoEpidemiologicoDO'], 'Condition profile ConditionCasoEpidemiologicoDO');
check($condition['category'][0]['coding'][0] === ['system' => 'https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSCategoriaNotificacionDO', 'code' => 'evento-epidemiologico'], 'category evento-epidemiologico');
check($condition['code']['coding'][0] === ['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => 'A90'], 'code ICD-10 A90');
check($condition['verificationStatus']['coding'][0]['code'] === 'confirmed' && $condition['clinicalStatus']['coding'][0]['code'] === 'active', 'statuses');
check($condition['recordedDate'] === '2026-10-26' && $condition['onsetDateTime'] === '2026-10-25', 'recorded and onset dates');
check($composition['author'][0]['reference'] === $entries[2]['fullUrl'] && $entries[2]['resource']['resourceType'] === 'Organization', 'author is the Organization');
check(!isset($composition['relatesTo']), 'no relatesTo (each notification stands alone)');

// Provisional case without onset, as in the Postman ECR A example.
$prov = ReportInput::fromRequest(['kind' => 'ECR', 'code' => 'A97.9', 'title' => 'Dengue, no especificado'], '2026-12-16');
check($prov['errors'] === [] && $prov['verification'] === 'provisional' && $prov['recorded'] === '2026-12-16', 'provisional default, recorded today');
$b2 = (new ReportBuilder($options, $uuid))->build(ReportCodes::ECR, $patient, $prov, '2026-12-16T10:00:00-04:00');
check(!isset($b2['entry'][3]['resource']['onsetDateTime']), 'onset left out when not given');

// Cancer document, as in the Postman ONCO B example.
$onco = ReportInput::fromRequest(['kind' => 'ONCO', 'code' => 'C61', 'title' => 'Tumor maligno de la próstata', 'verification' => 'confirmed',
    'onset' => '2026-09-01', 'recorded' => '2026-09-15', 'topography_code' => 'c61.9', 'topography_display' => 'Próstata'], '2026-12-16');
check($onco['errors'] === [], 'prostate cancer has no form error');
$b3 = (new ReportBuilder($options, $uuid))->build(ReportCodes::ONCO, $patient, $onco, '2026-09-15T10:00:00-04:00');
$c3 = $b3['entry'][0]['resource'];
check($b3['meta']['profile'] === [$base . '/BundleOncoDO'] && $c3['meta']['profile'] === [$base . '/CompositionDOOnco'], 'Onco profiles');
check($c3['type']['coding'][0]['code'] === '115562-1', 'Composition type 115562-1');
check($c3['section'][0]['code']['coding'][0]['code'] === 'diagnostico' && str_ends_with($c3['section'][0]['code']['coding'][0]['system'], '/CodeSystem/CSSeccionesOncoDO'), 'section diagnostico');
check($c3['author'] === [['reference' => $b3['entry'][2]['fullUrl']]], 'Onco author only the Organization');
$p3 = $b3['entry'][3]['resource'];
check($p3['meta']['profile'] === [$base . '/PrimaryCancerConditionDO'], 'PrimaryCancerConditionDO profile');
check($p3['bodySite'][0]['coding'][0] === ['system' => 'http://terminology.hl7.org/CodeSystem/icd-o-3', 'code' => 'C61.9', 'display' => 'Próstata'], 'bodySite CIE-O-3 C61.9');
check(array_keys($p3)[array_search('code', array_keys($p3), true) + 1] === 'bodySite', 'bodySite right after code');
check($p3['onsetDateTime'] === '2026-09-01', 'onset present (required)');

// Form checks.
$bad = ReportInput::fromRequest(['kind' => 'ONCO', 'code' => 'A90', 'title' => 'Dengue'], '2026-12-16');
check(in_array('Enter the date of diagnosis (onset).', $bad['errors'], true), 'cancer without onset refused');
check(in_array('Enter the CIE-O-3 topography code, such as C50.4.', $bad['errors'], true), 'cancer without topography refused');
check(in_array('The cancer document needs a malignant neoplasm code (ICD-10 C00 to C97 or D00 to D09).', $bad['errors'], true), 'non cancer code refused for ONCO');
$none = ReportInput::fromRequest(['kind' => 'ECR'], '2026-12-16');
check(in_array('Choose a diagnosis with an ICD-10 code.', $none['errors'], true), 'missing code refused');
$late = ReportInput::fromRequest(['kind' => 'ECR', 'code' => 'A90', 'title' => 'Dengue', 'onset' => '2026-12-20', 'recorded' => '2026-12-16'], '2026-12-16');
check(in_array('The onset date cannot be after the recorded date.', $late['errors'], true), 'onset after recorded refused');

// Diagnoses offered from the chart.
$problems = [
    ['id' => 1, 'title' => 'Dengue', 'codes' => [['type' => 'ICD10', 'system' => '', 'code' => 'A90.']], 'onset' => '2026-12-01', 'verification' => 'provisional'],
    ['id' => 2, 'title' => 'Ca próstata', 'codes' => [['type' => 'ICD10', 'system' => '', 'code' => 'C61.']], 'onset' => '', 'verification' => ''],
    ['id' => 3, 'title' => 'Texto libre', 'codes' => [], 'onset' => '', 'verification' => ''],
];
check(array_column(ReportPage::diagnoses($problems, 'ECR'), 'code') === ['A90', 'C61'], 'ECR offers every coded problem');
check(array_column(ReportPage::diagnoses($problems, 'ONCO'), 'code') === ['C61'], 'ONCO offers only cancer codes');
check(ReportCodes::docType('ONCO') === ['key' => 'ONCO', 'profile' => 'DocumentReferenceDOOnco', 'code' => '115562-1', 'display' => 'Oncology Clinical Document'], 'ONCO DocumentReference type');
