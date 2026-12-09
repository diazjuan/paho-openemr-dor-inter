<?php

/**
 * Chart PDFs in the IPS (issue 14, D3a): section and Binary entries only when
 * the setting allows it, the checkbox is on and files are selected; base64
 * equal to the file; references resolve inside the Bundle; size and count
 * limits refuse before anything is built; the request parser and the
 * "Ver JSON" copy. Fixed chart of issue 10 and synthetic PDFs (test data).
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/IpsPdf/PdfAttachTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsBuilder;
use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPreview;
use OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf\PdfAttachOptions;
use OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf\PdfAttachmentLoader;
use OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf\PdfIpsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\IpsPdf\PdfSelection;

require_once __DIR__ . '/../bootstrap.php';

const PID = 101;
const NATIONAL = 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/';

$pdfA = "%PDF-1.4\n% PAIO test file A\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n";
$pdfB = "%PDF-1.7\n% PAIO test file B " . str_repeat('x', 3000) . "\n%%EOF\n";
$source = new MemoryChartPdfSource();
$source->add(PID, 11, 'informe-a.pdf', $pdfA);
$source->add(PID, 12, 'informe-b.pdf', $pdfB);
$source->add(PID, 13, 'falso.pdf', 'not a pdf at all');
$source->add(PID, 14, 'grande.pdf', '%PDF-1.4 big', 5 * 1024 * 1024);
$source->add(202, 15, 'otro-paciente.pdf', $pdfA);

$ipsOptions = IpsFixtures::options();
$build = static function (array $request, PdfAttachOptions $pdfOptions) use ($ipsOptions, $source): array {
    $state = PdfIpsPage::stateFor($pdfOptions, PID, $request, $source);
    $chart = IpsFixtures::chart($ipsOptions, null, ['salbutamol inhalado' => 'R03AC02']);
    $chart[PdfIpsPage::CHART_KEY] = $state['attachment'];
    $preview = (new IpsPreview($ipsOptions, new IpsBuilder($ipsOptions, IpsFixtures::uuids())))
        ->preview($chart, IpsFixtures::practitioner(), IpsFixtures::TIMESTAMP);
    return ['state' => $state, 'preview' => PdfIpsPage::decoratePreview($preview, $state)];
};
$binaries = static fn(array $bundle): array => array_values(array_filter(
    array_column($bundle['entry'], 'resource'),
    static fn(array $r): bool => $r['resourceType'] === 'Binary'
));
$pdfSection = static function (array $bundle, string $code): ?array {
    foreach ($bundle['entry'][0]['resource']['section'] as $section) {
        if ($section['code']['coding'][0]['code'] === $code) {
            return $section;
        }
    }
    return null;
};
$on = new PdfAttachOptions();
$baseline = $build([], new PdfAttachOptions(false))['preview']['bundle'];

// Off, unchecked, or nothing selected: no section, no Binary, same document.
foreach ([
    'setting off with a selection' => [['pdf_form' => '1', 'pdf_attach' => '1', 'pdf_ids' => ['11']], new PdfAttachOptions(false)],
    'checkbox off with a selection' => [['pdf_form' => '1', 'pdf_ids' => ['11']], $on],
    'checkbox on, nothing selected' => [['pdf_form' => '1', 'pdf_attach' => '1'], $on],
    'page opened, default unchecked' => [['pdf_ids' => ['11']], $on],
] as $label => [$request, $options]) {
    $result = $build($request, $options);
    check($binaries($result['preview']['bundle']) === [], $label . ': no Binary entry');
    check($pdfSection($result['preview']['bundle'], '99999-9') === null, $label . ': no PDF section');
    check($result['preview']['bundle'] === $baseline, $label . ': document equal to the one without PDF');
}
check($build([], new PdfAttachOptions(false))['state']['visible'] === false, 'setting off: picker hidden');
$none = $build(['pdf_form' => '1', 'pdf_attach' => '1'], $on);
check($none['preview']['can_publish'] === true && end($none['preview']['warnings'])['message'] === PdfIpsPage::MSG_NONE_SELECTED, 'checked without files: info notice, publishing allowed');
check(count($none['state']['files']) === 4, 'picker lists only the PDFs of this patient');

// Two PDFs selected.
$two = $build(['pdf_form' => '1', 'pdf_attach' => '1', 'pdf_ids' => ['11', '12', '11']], $on);
$bundle = $two['preview']['bundle'];
$bins = $binaries($bundle);
check(count($bins) === 2, 'two Binary entries (repeated id counted once)');
check($bins[0]['meta']['profile'] === [NATIONAL . 'BinaryDO'], 'Binary declares BinaryDO');
check($bins[0]['contentType'] === 'application/pdf', 'contentType application/pdf');
check(base64_decode($bins[0]['data'], true) === $pdfA && base64_decode($bins[1]['data'], true) === $pdfB, 'base64 decodes to the exact file bytes');
$section = $pdfSection($bundle, '99999-9');
check($section !== null && $section['title'] === 'Documento PDF', 'one section with code 99999-9 and title Documento PDF');
check($section['code']['coding'][0]['system'] === 'http://loinc.org', 'section code is LOINC');
check(str_contains($section['text']['div'], 'informe-a.pdf') && str_contains($section['text']['div'], 'informe-b.pdf'), 'section narrative names the files');
$urls = IpsFixtures::byFullUrl($bundle);
$targets = array_map(static fn(array $e): string => $urls[$e['reference']]['resourceType'] ?? 'missing', $section['entry']);
check($targets === ['Binary', 'Binary'], 'section entries resolve to the Binary entries');
check(isset($urls[$bins[0]['securityContext']['reference']]) && $urls[$bins[0]['securityContext']['reference']]['resourceType'] === 'Patient', 'securityContext resolves to the Patient');
check(end($bundle['entry'][0]['resource']['section']) === $section, 'PDF section is the last section');
check(count($bundle['entry'][0]['resource']['section']) === 4, 'required sections kept');
check($two['preview']['local_issues'] === [], 'local validation passes with the PDF section');
check($two['preview']['can_publish'] === true, 'publishing allowed');
$previewSection = end($two['preview']['sections']);
check($previewSection['key'] === 'pdf' && count($previewSection['items']) === 2 && $previewSection['items'][0]['label'] === 'informe-a.pdf', 'preview lists the PDF section with its files');

// Section code and title from settings.
$custom = $build(['pdf_form' => '1', 'pdf_attach' => '1', 'pdf_ids' => ['11']], new PdfAttachOptions(true, false, '55107-7', 'Adjuntos'));
$section = $pdfSection($custom['preview']['bundle'], '55107-7');
check($section !== null && $section['title'] === 'Adjuntos' && count($section['entry']) === 1, 'configured code and title used');

// Default checked: the page opens with the checkbox on.
check(PdfSelection::fromRequest(['pdf_ids' => ['11']], new PdfAttachOptions(true, true))->effectiveIds() === [11], 'default checked takes the selection without pdf_form');
check(PdfSelection::fromRequest(['pdf_ids' => ['x', '-3', '0', '7']], $on)->ids === [7], 'non numeric and non positive ids dropped');

// Limits: refused before building, blocking, nothing attached.
$refusals = [
    'file over the per file limit' => [['14'], PdfAttachmentLoader::MSG_FILE_TOO_LARGE, $on],
    'total over the per publication limit' => [['11', '12'], PdfAttachmentLoader::MSG_TOTAL_TOO_LARGE, new PdfAttachOptions(true, false, '99999-9', 'Documento PDF', 5, 10, 3)],
    'too many files' => [['11', '12'], PdfAttachmentLoader::MSG_TOO_MANY, new PdfAttachOptions(true, false, '99999-9', 'Documento PDF', 1)],
    'file that is not a PDF' => [['13'], PdfAttachmentLoader::MSG_NOT_PDF, $on],
    'file of another patient' => [['15'], PdfAttachmentLoader::MSG_NOT_FOUND, $on],
];
foreach ($refusals as $label => [$ids, $message, $options]) {
    $source->read = [];
    $result = $build(['pdf_form' => '1', 'pdf_attach' => '1', 'pdf_ids' => $ids], $options);
    $messages = array_column(array_filter($result['preview']['warnings'], static fn(array $w): bool => $w['blocking']), 'message');
    check(in_array($message, $messages, true), $label . ': blocking warning');
    check($result['preview']['can_publish'] === false, $label . ': publishing blocked');
    check($binaries($result['preview']['bundle']) === [], $label . ': nothing attached');
}
$source->read = [];
$build(['pdf_form' => '1', 'pdf_attach' => '1', 'pdf_ids' => ['14']], $on);
check($source->read === [], 'a file over the stored size is never read');
checkThrows(static fn() => new PdfAttachOptions(true, false, 'ABC'), \InvalidArgumentException::class, 'section code must be LOINC');
checkThrows(static fn() => new PdfAttachOptions(true, false, '99999-9', 'Documento PDF', 0), \InvalidArgumentException::class, 'maximum files at least 1');

// "Ver JSON" copy keeps the document small; the sent document is untouched.
$shown = PdfIpsPage::displayBundle($two['preview']['bundle']);
$shownBins = $binaries($shown);
check(str_ends_with($shownBins[1]['data'], ' base64)') && strlen($shownBins[1]['data']) < 100, 'Ver JSON shortens Binary.data');
check(base64_decode($binaries($two['preview']['bundle'])[1]['data'], true) === $pdfB, 'document keeps the full data');
