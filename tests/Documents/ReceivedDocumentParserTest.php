<?php

/**
 * Received document view model with recorded documents (test data only):
 * LAB cdbf8eb2... (DiagnosticReport conclusion, Amadita PDF, no
 * Observations), LAB ab460136... (Observations through DiagnosticReport.result),
 * IPS 5fa1d69a... from the guide examples (three required sections). Unknown
 * resources kept as raw JSON; narrative reduced to text.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Documents/ReceivedDocumentParserTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\FhirText;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\ReceivedDocumentParser;

require_once __DIR__ . '/../bootstrap.php';

$parser = new ReceivedDocumentParser();

/** @return list<string> "label: value" of an item, for compact checks. */
function lines(array $item): array
{
    return array_map(static fn(array $l): string => $l['label'] . ': ' . $l['value'], $item['lines']);
}

// LAB with PDF only.
$labBundle = json_decode(fixture('documents-iti68-lab-cdbf8eb2.json'), true);
$lab = $parser->parse($labBundle);
check($lab['bundle_id'] === 'cdbf8eb209f027dd2148220777af1fc7db995ebe' && $lab['profile'] === 'BundleLabDO', 'LAB Bundle id and profile');
check(count($lab['sections']) === 2 && $lab['sections'][0]['code'] === '11502-2' && $lab['sections'][1]['code'] === '99999-9' && $lab['sections'][1]['title'] === 'Documento PDF', 'LAB sections 11502-2 and 99999-9');
$report = $lab['sections'][0]['items'][0];
check($report['type'] === 'DiagnosticReport' && $report['children'] === [], 'DiagnosticReport without Observations');
check(in_array('Conclusion: Informe documental de laboratorio. Los resultados se encuentran contenidos en el PDF adjunto.', lines($report), true), 'DiagnosticReport conclusion shown');
check($lab['custodian'] === 'Amadita Laboratorio Clínico', 'issuing organization from Composition.custodian');
check(count($lab['pdfs']) === 1 && $lab['pdfs'][0]['locator'] === 'b4' && $lab['pdfs'][0]['title'] === 'informe-laboratorio-5114096.pdf', 'one PDF, titled from presentedForm');
check($lab['sections'][1]['items'][0]['pdf'] === 'b4', 'Binary item links to its PDF');
$pdf = ReceivedDocumentParser::pdf($labBundle, 'b4');
check($pdf !== null && str_starts_with($pdf['bytes'], '%PDF-') && strlen($pdf['bytes']) > 10000, 'PDF bytes decoded');
check(ReceivedDocumentParser::pdf($labBundle, 'b1') === null, 'a locator that is not a PDF gives nothing');
check(ReceivedDocumentParser::organizationName($labBundle) === 'Amadita Laboratorio Clínico', 'organization name for the list');
check($lab['others'] === [], 'nothing left over');
check($lab['patient']['heading'] === 'prueba final bundle bundless', 'patient header');

// LAB with Observations.
$obs = $parser->parse(json_decode(fixture('documents-iti68-lab-observations-ab460136.json'), true));
$report = $obs['sections'][0]['items'][0];
check(count($report['children']) === 6, 'six Observations under the DiagnosticReport');
check($report['children'][0]['heading'] === 'Hemoglobina [718-7]' && in_array('Value: 13.6 g/dL', lines($report['children'][0]), true), 'Observation value with unit');
check($obs['others'] === [], 'Observations not repeated under other resources');

// IPS from the guide examples.
$ips = $parser->parse(json_decode(fixture('documents-iti68-ips-guide-5fa1d69a.json'), true));
$codes = array_map(static fn($s) => $s['code'], $ips['sections']);
check(count($ips['sections']) === 3, 'IPS has three sections');
check(str_contains($codes[0], '11450-4') && str_contains($codes[1], '10160-0') && str_contains($codes[2], '48765-2'), 'problems, medications and allergies sections');
check($ips['sections'][0]['items'][0]['heading'] === 'Dengue, no especificado [A97.9]', 'condition with ICD-10 code');
check(in_array('Clinical status: Active', lines($ips['sections'][0]['items'][0]), true), 'condition clinical status');
check(count($ips['sections'][1]['items']) === 3 && $ips['sections'][1]['items'][0]['heading'] === 'Salbutamol inhalado [R03AC02]', 'three medications with ATC');
check($ips['sections'][2]['items'][0]['heading'] === 'Penicilina / amoxicilina' && in_array('Criticality: High', lines($ips['sections'][2]['items'][0]), true), 'allergy as text, criticality');
check($ips['sections'][0]['narrative'] === 'Sospecha de dengue A97.9; antecedente de asma J45.0.', 'section narrative as text');
check($ips['authors'] === ['Prestador de salud ficticio'] && $ips['pdfs'] === [], 'author organization, no PDF');

// Unknown resources are kept, not dropped.
$bundle = json_decode(fixture('documents-iti68-ips-guide-5fa1d69a.json'), true);
$bundle['entry'][] = ['fullUrl' => 'urn:uuid:enc-1', 'resource' => ['resourceType' => 'Encounter', 'status' => 'finished']];
$bundle['entry'][] = ['fullUrl' => 'urn:uuid:x-1', 'resource' => ['resourceType' => 'FamilyMemberHistory', 'status' => 'completed', 'note' => [['text' => '<b>x</b>']]]];
$bundle['entry'][0]['resource']['section'][0]['entry'][] = ['reference' => 'urn:uuid:enc-1'];
$bundle['entry'][0]['resource']['section'][0]['entry'][] = ['reference' => 'urn:uuid:missing'];
$bundle['entry'][0]['resource']['section'][0]['text']['div'] = '<div><script>alert(1)</script><p>Linea &amp; uno</p><img src=x onerror=alert(2)></div>';
$extra = $parser->parse($bundle);
$items = $extra['sections'][0]['items'];
check($items[1]['type'] === 'Encounter' && str_contains((string)$items[1]['raw'], '"finished"'), 'unknown resource in a section shown as raw JSON');
check($items[2]['heading'] === 'Reference not found in the document', 'missing reference reported, not followed');
check(count($extra['others']) === 1 && $extra['others'][0]['type'] === 'FamilyMemberHistory' && $extra['others'][0]['raw'] !== null, 'unreferenced unknown resource under other resources');
check(!str_contains($extra['sections'][0]['narrative'], 'alert') && !str_contains($extra['sections'][0]['narrative'], '<') && str_contains($extra['sections'][0]['narrative'], 'Linea & uno'), 'narrative markup removed');

// Text helpers.
check(FhirText::concept(['coding' => [['system' => 'x', 'code' => 'c1']]]) === 'c1', 'coding without display shows the code');
check(FhirText::narrative(['div' => '<div>a<br/>b</div>']) === "a\nb", 'line breaks kept as new lines');
checkThrows(static fn() => $parser->parse(['resourceType' => 'Bundle', 'type' => 'document', 'entry' => []]), \UnexpectedValueException::class, 'Bundle without Composition refused');
