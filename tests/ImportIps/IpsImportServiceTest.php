<?php

/**
 * Feature 15-import-ips use cases with in-memory chart and import table:
 * review marks, one lists row per selected item with code, dates and the
 * source note, uniqueness on (pid, document id, resource id), refusal of a
 * document of another patient with nothing created, and release of the claim
 * when a chart row cannot be created.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/ImportIps/IpsImportServiceTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartEquivalence;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ImportIpsException;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ImportIpsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\IpsImportService;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\IpsItemExtractor;

require_once __DIR__ . '/../bootstrap.php';

const DOC = '5fa1d69ab1721c977145bfb6292a91cba323013f';
const CEDULA_SYSTEM = 'https://digital.msp.gob.do/fhir/sid/cedula';

$bundle = json_decode(fixture('documents-iti68-ips-guide-5fa1d69a.json'), true);
$maria = ['pid' => 102, 'system' => CEDULA_SYSTEM, 'value' => '000-1998031-7'];
$other = ['pid' => 101, 'system' => CEDULA_SYSTEM, 'value' => '40269418327'];
$actor = ['user_id' => 1, 'username' => 'admin', 'groupname' => 'Default'];

$chart = new MemoryChartIssueStore();
$chart->rows[62] = ['pid' => 102, 'type' => 'medical_problem', 'title' => 'Dengue, no especificado', 'diagnosis' => 'ICD10:A97.9'];
$imports = new MemoryImportItemRepository();
$service = new IpsImportService($chart, $imports, new IpsItemExtractor(ImportIpsPage::codeTypes('http://www.whocc.no/atc')),
    new ChartEquivalence(ChartEquivalence::RULE_CODE_THEN_TEXT));

/** @return array<string, array> items of a review by resource id */
function reviewItems(array $review): array
{
    $items = [];
    foreach ($review['groups'] as $group) {
        foreach ($group['items'] as $item) {
            $items[$item['resource_id']] = $item;
        }
    }
    return $items;
}

// Review: patient matches (identifier compared without dashes), existing problem marked and unticked.
$review = $service->review($maria, DOC, $bundle);
$items = reviewItems($review);
$dengue = 'urn:uuid:0c111f97-cee0-5fd1-8d3e-d886baa16588';
$allergy = 'urn:uuid:1e7f68a7-a9c9-578e-8fab-6b3f49f2fc0a';
check($review['patient_ok'] === true, 'document patient matches the chart');
check($review['counts']['total'] === 5 && $review['counts']['existing'] === 1, 'five items, one already in the chart');
check($items[$dengue]['existing_id'] === 62 && $items[$dengue]['checked'] === false && $items[$dengue]['selectable'] === true, '"Ya existe" item unticked but still selectable');
check($items[$allergy]['checked'] === true && $items[$allergy]['imported'] === false, 'new item ticked');
check($chart->rows !== [] && count($chart->rows) === 1 && $imports->rows === [], 'review creates nothing');

// Nothing selected or an unknown id: refused, nothing created.
checkThrows(static fn() => $service->import($maria, DOC, $bundle, [], $actor), ImportIpsException::class, 'empty selection refused');
checkThrows(static fn() => $service->import($maria, DOC, $bundle, ['urn:uuid:not-in-doc'], $actor), ImportIpsException::class, 'unknown resource id refused');

// Another patient's chart: refused, nothing created.
try {
    $service->import($other, DOC, $bundle, [$allergy], $actor);
    check(false, 'mismatch refused');
} catch (ImportIpsException $e) {
    check($e->reason === ImportIpsException::PATIENT_MISMATCH, 'document of another patient refused (patient_mismatch)');
}
check(count($chart->rows) === 1 && $imports->rows === [], 'refusal created no chart row and no import row');
$otherReview = $service->review($other, DOC, $bundle);
check($otherReview['patient_ok'] === false && $otherReview['counts']['selectable'] === 0, 'review for another patient offers nothing to import');

// An item whose subject is another Patient refuses the whole confirm.
$mixed = $bundle;
$mixed['entry'][] = ['fullUrl' => 'urn:uuid:other-patient', 'resource' => ['resourceType' => 'Patient',
    'identifier' => [['system' => CEDULA_SYSTEM, 'value' => '40269418327']]]];
foreach ($mixed['entry'] as $i => $entry) {
    if ($entry['fullUrl'] === $allergy) {
        $mixed['entry'][$i]['resource']['patient'] = ['reference' => 'urn:uuid:other-patient'];
    }
}
checkThrows(static fn() => $service->import($maria, DOC, $mixed, [$dengue, $allergy], $actor), ImportIpsException::class, 'item of another patient refuses the confirm');
check(count($chart->rows) === 1 && $imports->rows === [], 'nothing created when one selected item is of another patient');
check(reviewItems($service->review($maria, DOC, $mixed))[$allergy]['selectable'] === false, 'item of another patient cannot be ticked');

// Import the allergy and the three medications.
$selected = array_keys(array_filter($items, static fn(array $i): bool => $i['checked']));
$result = $service->import($maria, DOC, $bundle, $selected, $actor);
check(count($result['created']) === 4 && $result['skipped'] === [] && $result['failed'] === [], 'four chart rows created');
$created = array_column($result['created'], null, 'resource_id');
$allergyRow = $chart->rows[$created[$allergy]['list_id']];
check($allergyRow['type'] === 'allergy' && $allergyRow['title'] === 'Penicilina / amoxicilina' && $allergyRow['diagnosis'] === '', 'allergy created as text-titled row');
check($allergyRow['begdate'] === '2026-08-10 00:00:00', 'begin date stored');
check(str_contains($allergyRow['comments'], 'Prestador de salud ficticio') && str_contains($allergyRow['comments'], '2026-09-21'), 'note names the source organization and document date');
check($allergyRow['pid'] === 102 && $allergyRow['user'] === 'admin', 'row belongs to the chart and the user');
$atcRows = array_values(array_filter($chart->rows, static fn(array $r): bool => $r['type'] === 'medication'));
check(count($atcRows) === 3 && str_starts_with($atcRows[0]['diagnosis'], 'ATC:'), 'medications keep the ATC coded value');
check(count($imports->rows) === 4, 'one import row per created item');
foreach ($imports->rows as $row) {
    check($row['list_id'] > 0 && $row['document_id'] === DOC && $row['pid'] === 102, 'import row ' . $row['resource_type'] . ' completed with lists.id');
}

// Re-open: imported items are "Ya importado" and cannot be imported again.
$again = reviewItems($service->review($maria, DOC, $bundle));
check($again[$allergy]['imported'] === true && $again[$allergy]['selectable'] === false && $again[$allergy]['checked'] === false, 'imported item shown as "Ya importado", not selectable');
$second = $service->import($maria, DOC, $bundle, [$allergy], $actor);
check($second['created'] === [] && $second['skipped'] === [$allergy] && count($chart->rows) === 5, 'second import of the same item creates nothing');

// The same resource in another document is a different import (unique on pid, document id, resource id).
$elsewhere = $service->import($maria, 'ffffffffffffffffffffffffffffffffffffffff', $bundle, [$allergy], $actor);
check(count($elsewhere['created']) === 1, 'same resource from another document is imported (key includes the document id)');

// A failed chart row releases its claim so the item can be tried again.
$chart->failTitle = 'Dengue, no especificado';
$failed = $service->import($maria, DOC, $bundle, [$dengue], $actor);
check($failed['failed'] === [$dengue] && !isset($imports->imported(102, DOC)[$dengue]), 'failed creation released the claim');
$chart->failTitle = '';
$retry = $service->import($maria, DOC, $bundle, [$dengue], $actor);
check(count($retry['created']) === 1, 'item imported on retry after a failure');

// A suspected diagnosis stays marked: OpenEMR has no "provisional" option.
$dengueRow = $chart->rows[$retry['created'][0]['list_id']];
check($items[$dengue]['verification'] === 'provisional' && $items[$dengue]['verification_label'] === 'Provisional', 'provisional diagnosis is marked on the review');
check($dengueRow['verification'] === 'unconfirmed', 'provisional diagnosis stored as unconfirmed');
check(str_contains($dengueRow['comments'], 'Verification status in the document: Provisional.'), 'note keeps the verification status of the document');

// Every other verification code.
$byCode = static fn(string $code): array => IpsImportService::issueRecord(102, ['list_type' => 'medical_problem', 'title' => 'X', 'code_value' => 'ICD10:A90',
    'code' => 'A90', 'code_system' => '', 'begdate' => '', 'enddate' => '', 'verification' => $code, 'severity' => '', 'status_label' => '', 'details' => ''],
    ['organization' => 'Y', 'document_date' => '2026-09-21'], $actor);
check($byCode('differential')['verification'] === 'unconfirmed', 'differential diagnosis stored as unconfirmed');
foreach (['confirmed', 'unconfirmed', 'refuted', 'entered-in-error'] as $code) {
    $row = $byCode($code);
    check($row['verification'] === $code && !str_contains($row['comments'], 'Verification status'), $code . ' stored as sent, no extra note');
}
check(!array_key_exists('verification', $byCode('')), 'no verification in the document, none stored');

// Record shape and note helpers.
$record = IpsImportService::issueRecord(102, ['list_type' => 'allergy', 'title' => 'X', 'code_value' => '', 'code' => 'Z1', 'code_system' => 'http://example.org',
    'begdate' => '', 'enddate' => '', 'verification' => 'bogus', 'severity' => 'severe', 'status_label' => 'Active', 'details' => 'Urticaria'],
    ['organization' => '', 'document_date' => ''], $actor);
check(!array_key_exists('begdate', $record) && !array_key_exists('verification', $record) && $record['severity_al'] === 'severe', 'empty dates and unknown verification left out (table defaults apply), severity mapped');
check(str_contains($record['comments'], 'Z1 (http://example.org)') && str_contains($record['comments'], 'unknown organization') && str_contains($record['comments'], 'Urticaria'), 'code without code type kept as text in the note');
check(IpsImportService::belongsTo([['system' => CEDULA_SYSTEM, 'value' => '00019980317']], ['system' => 'urn:other', 'value' => '00019980317']) === false, 'same value under another system does not match');
checkThrows(static fn() => $service->review(['pid' => 0] + $maria, DOC, $bundle), \InvalidArgumentException::class, 'pid required');
