<?php

/**
 * Feature 15-import-ips parsing and equivalence: the IPS of the Postman
 * collection (María Altagracia sample, cédula 00019980317) and the same
 * document as recorded from the DR network (ITI-68 5fa1d69a...) give the
 * same importable items, grouped by section; ChartEquivalence marks
 * "Ya existe" by code, by text, or both, per setting ips_import_match.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/ImportIps/IpsItemExtractorTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartEquivalence;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ImportIpsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\IpsItemExtractor;

require_once __DIR__ . '/../bootstrap.php';

$extractor = new IpsItemExtractor(ImportIpsPage::codeTypes('http://www.whocc.no/atc'));
$postman = $extractor->extract(json_decode(fixture('ips-postman-document.json'), true));
$network = $extractor->extract(json_decode(fixture('documents-iti68-ips-guide-5fa1d69a.json'), true));

// Document header.
check($postman['organization'] === 'Prestador de salud ficticio', 'source organization from Composition.custodian');
check(str_starts_with($postman['document_date'], '2026-09-21'), 'document date from Composition.date');
check(in_array(['system' => 'https://digital.msp.gob.do/fhir/sid/cedula', 'value' => '00019980317'], $postman['patient_identifiers'], true), 'patient cédula read from Composition.subject');

// Groups follow the Composition sections; only the three importable types.
$titles = array_column($postman['groups'], 'title');
check(count($postman['items']) === 5, 'five importable items (1 condition, 1 allergy, 3 medications)');
check(in_array('Condiciones del Paciente', $titles, true), 'problems section kept as a group');
foreach ($postman['groups'] as $group) {
    check($group['code'] !== '', 'group ' . $group['title'] . ' carries its LOINC section code');
}
$byType = [];
foreach ($postman['items'] as $item) {
    $byType[$item['resource_type']][] = $item;
}
check(count($byType['Condition']) === 1 && count($byType['AllergyIntolerance']) === 1 && count($byType['MedicationStatement']) === 3, 'items by resource type');

$condition = $byType['Condition'][0];
check($condition['list_type'] === 'medical_problem', 'Condition becomes a medical_problem');
check($condition['code_value'] === 'ICD10:A97.9', 'ICD-10 code kept as coded value ICD10:A97.9');
check($condition['title'] === 'Dengue, no especificado', 'title from the coding display');
check($condition['begdate'] === '2026-09-17', 'begin date from onsetDateTime');
check($condition['status'] === 'active', 'clinical status read');
check($condition['resource_id'] === 'urn:uuid:0c111f97-cee0-5fd1-8d3e-d886baa16588', 'resource id is the entry fullUrl');

$allergy = $byType['AllergyIntolerance'][0];
check($allergy['list_type'] === 'allergy' && $allergy['code_value'] === '' && $allergy['code'] === '', 'allergy of the guide is text only');
check($allergy['title'] === 'Penicilina / amoxicilina', 'allergy title from code.text');
check($allergy['begdate'] === '2026-08-10', 'allergy begin date');

$atc = array_column($byType['MedicationStatement'], 'code_value');
sort($atc);
check($atc === ['ATC:A07CA00', 'ATC:N02BE01', 'ATC:R03AC02'], 'ATC codes kept as coded values, even when not in the local code type');
check($byType['MedicationStatement'][0]['begdate'] === '2026-09-21', 'medication begin date from effectiveDateTime');
foreach ($postman['items'] as $item) {
    check(in_array(['system' => 'https://digital.msp.gob.do/fhir/sid/cedula', 'value' => '00019980317'], $item['patient_identifiers'], true), $item['resource_type'] . ' subject resolves to the document patient');
}

// The network copy gives the same items.
check(array_keys($network['items']) == array_keys($postman['items']), 'network copy (ITI-68) has the same resource ids');
check(array_column($network['items'], 'code_value') === array_column($postman['items'], 'code_value'), 'network copy has the same codes');

// A system without an OpenEMR code type stays text; the ATC system follows the setting.
$other = (new IpsItemExtractor(ImportIpsPage::codeTypes('http://example.org/atc')))->extract(json_decode(fixture('ips-postman-document.json'), true));
$meds = array_values(array_filter($other['items'], static fn(array $i): bool => $i['resource_type'] === 'MedicationStatement'));
check($meds[0]['code_value'] === '' && $meds[0]['code'] !== '' && $meds[0]['code_system'] === 'http://www.whocc.no/atc', 'unknown system: code kept as text with its system');

// A Bundle without Composition is refused.
checkThrows(static fn() => $extractor->extract(['resourceType' => 'Bundle', 'type' => 'document', 'entry' => []]), \UnexpectedValueException::class, 'Bundle without Composition refused');

// Entries no section lists are offered in their own group, not dropped.
$loose = json_decode(fixture('ips-postman-document.json'), true);
foreach ($loose['entry'] as $i => $entry) {
    if ($entry['resource']['resourceType'] === 'Composition') {
        $loose['entry'][$i]['resource']['section'] = [];
    }
}
$looseItems = $extractor->extract($loose);
check(count($looseItems['groups']) === 1 && count($looseItems['items']) === 5, 'entries outside sections are grouped apart');

// Equivalence rules.
$chart = [
    ['id' => 62, 'type' => 'medical_problem', 'title' => 'Dengue', 'diagnosis' => 'icd10:a97.9'],
    ['id' => 63, 'type' => 'allergy', 'title' => 'PENICILINA  amoxicilina', 'diagnosis' => ''],
    ['id' => 64, 'type' => 'medication', 'title' => 'Salbutamol inhalado', 'diagnosis' => ''],
    ['id' => 65, 'type' => 'medication', 'title' => 'Otro', 'diagnosis' => 'RXCUI:1;ATC:N02BE01'],
];
$default = new ChartEquivalence(ChartEquivalence::RULE_CODE_THEN_TEXT);
$either = new ChartEquivalence(ChartEquivalence::RULE_CODE_OR_TEXT);
$codeOnly = new ChartEquivalence(ChartEquivalence::RULE_CODE_ONLY);
$salbutamol = array_values(array_filter($byType['MedicationStatement'], static fn(array $i): bool => $i['code'] === 'R03AC02'))[0];
$paracetamol = array_values(array_filter($byType['MedicationStatement'], static fn(array $i): bool => $i['code'] === 'N02BE01'))[0];
check($default->findEquivalent($condition, $chart) === 62, 'same code, case and type prefix compared in upper case');
check($default->findEquivalent($allergy, $chart) === 63, 'no code: same normalised text matches');
check($default->findEquivalent($salbutamol, $chart) === 64, 'default rule: coded item matches an uncoded chart row by text');
$codedChart = [['id' => 66, 'type' => 'medication', 'title' => 'Salbutamol inhalado', 'diagnosis' => 'ATC:R03AC01']];
check($default->findEquivalent($salbutamol, $codedChart) === null, 'default rule: coded item does not match a row with another code by text');
check($codeOnly->findEquivalent($salbutamol, $chart) === null, 'code_only rule: coded item never matches an uncoded row');
check($either->findEquivalent($salbutamol, $chart) === 64, 'code_or_text rule: matches by text');
check($default->findEquivalent($paracetamol, $chart) === 65, 'code found in a multi-code diagnosis');
check($codeOnly->findEquivalent($allergy, $chart) === null, 'code_only rule: text only item never marked');
check($default->findEquivalent(['list_type' => 'allergy'] + $condition, $chart) === null, 'rows of another kind are not compared');
check(ChartEquivalence::normaliseText(' Acetaminofén  ORAL ') === 'acetaminofen oral', 'text normalisation removes accents and case');
checkThrows(static fn() => new ChartEquivalence('fuzzy'), \InvalidArgumentException::class, 'unknown rule refused');
