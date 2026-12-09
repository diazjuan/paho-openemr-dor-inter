<?php

/**
 * MedicationMerger (D10, setting medications_source): list only,
 * prescriptions only, both without duplicates; inactive and ended records
 * are skipped. Fixed rows, fake ATC lookup.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Ips/MedicationMergerTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\MedicationMerger;

require_once __DIR__ . '/../bootstrap.php';

$list = [
    ['id' => 1, 'title' => 'Salbutamol inhalado', 'diagnosis' => 'ATC:R03AC02', 'begdate' => '2026-01-01', 'enddate' => null, 'activity' => 1],
    ['id' => 2, 'title' => 'Metformina', 'diagnosis' => '', 'begdate' => '2026-01-01', 'enddate' => null, 'activity' => 1],
    ['id' => 3, 'title' => 'Amoxicilina', 'diagnosis' => '', 'begdate' => '2025-01-01', 'enddate' => '2025-02-01', 'activity' => 1],
    ['id' => 4, 'title' => 'Losartán', 'diagnosis' => '', 'begdate' => '2025-01-01', 'enddate' => null, 'activity' => 0],
];
$rx = [
    ['id' => 10, 'drug' => 'METFORMINA ', 'active' => 1, 'start_date' => '2026-02-01', 'end_date' => null, 'dosage' => '850 mg', 'drug_dosage_instructions' => ''],
    ['id' => 11, 'drug' => 'Acetaminofén', 'active' => 1, 'start_date' => '2026-02-01', 'end_date' => null, 'dosage' => '', 'drug_dosage_instructions' => ''],
    ['id' => 12, 'drug' => 'Albuterol', 'active' => 1, 'start_date' => '2026-02-01', 'end_date' => null, 'dosage' => '', 'drug_dosage_instructions' => ''],
];
$lookup = IpsFixtures::lookup(['albuterol' => 'R03AC02', 'metformina' => 'A10BA02']);
$today = IpsFixtures::TODAY;

$both = MedicationMerger::merge($list, $rx, 'both', $lookup, $today);
check(array_column($both, 'name') === ['Salbutamol inhalado', 'Metformina', 'Acetaminofén'], 'both: three medications, ended and inactive skipped');
check($both[0]['list_ids'] === [1] && $both[0]['rx_ids'] === [12], 'same ATC code under another name merges (R03AC02)');
check($both[1]['sources'] === ['list', 'prescription'] && $both[1]['dosage'] === '850 mg', 'same name in other case merges and keeps the dosage');
check($both[2]['atc']->status === 'unmapped', 'prescription without mapping stays unmapped');

$listOnly = MedicationMerger::merge($list, $rx, 'list', $lookup, $today);
check(array_column($listOnly, 'name') === ['Salbutamol inhalado', 'Metformina'], 'list only');
$rxOnly = MedicationMerger::merge($list, $rx, 'prescriptions', $lookup, $today);
check(array_column($rxOnly, 'name') === ['METFORMINA', 'Acetaminofén', 'Albuterol'], 'prescriptions only');
checkThrows(static fn() => MedicationMerger::merge([], [], 'all', $lookup, $today), \InvalidArgumentException::class, 'unknown source rejected');
check(MedicationMerger::merge([['id' => 5, 'title' => '  ', 'activity' => 1]], [], 'both', $lookup, $today) === [], 'blank names are skipped');
