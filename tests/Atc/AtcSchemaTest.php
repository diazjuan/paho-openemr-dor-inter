<?php

/**
 * features/07-atc/schema.sql and settings.php: only the allowed curated codes
 * are shipped (WHO terms, issue 07 comment of 2026-12-08), every codes INSERT
 * is guarded, A07CA00 is absent, and every seeded name_key equals
 * DrugNameNormalizer::normalize(drug_name).
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Atc/AtcSchemaTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcCode;
use OpenEMR\Modules\PahoOpenemrDorInter\Atc\DrugNameNormalizer;

require_once __DIR__ . '/../bootstrap.php';

/** Guide examples (Postman collection, oncology and medication examples of the IG package). */
const ALLOWED = [
    'R03AC02' => 'salbutamol', 'N02BE01' => 'paracetamol', 'C09CA01' => 'losartan', 'A10BA02' => 'metformin',
    'A07CA' => 'Oral rehydration salt formulations', 'L02BA01' => 'tamoxifen', 'J01CA04' => 'amoxicillin',
];

$sql = (string)file_get_contents(dirname(__DIR__, 2) . '/features/07-atc/schema.sql');
check($sql !== '', 'schema.sql readable');
check(str_contains($sql, '#IfNotRow code_types ct_key ATC'), 'code type insert guarded by #IfNotRow');
check(str_contains($sql, 'WHO Collaborating Centre for Drug Statistics Methodology'), 'WHO Centre cited');

$body = implode("\n", array_filter(explode("\n", $sql), fn($l) => !str_starts_with(ltrim($l), '--')));
check(!str_contains($body, 'A07CA00'), 'A07CA00 not shipped');

preg_match_all("/INSERT INTO `codes`.*?SELECT '([^']*)', '([^']*)', '([^']*)'.*?NOT EXISTS \\(SELECT 1 FROM `codes` c WHERE c.`code_type` = ct.`ct_id` AND c.`code` = '([^']*)'\\);/s", $body, $codes, PREG_SET_ORDER);
check(substr_count($body, 'INSERT INTO `codes`') === count($codes), 'every codes INSERT has its NOT EXISTS guard');
$shipped = [];
foreach ($codes as [, $text, $short, $code, $guard]) {
    check(isset(ALLOWED[$code]) && ALLOWED[$code] === $text && $text === $short, "code $code allowed, name unchanged");
    check($guard === $code && AtcCode::normalize($code) === $code, "code $code guard and shape");
    $shipped[$code] = true;
}
check(count($shipped) === count(ALLOWED), 'every guide example code shipped once');

preg_match_all("/SELECT '([^']*)', '([^']*)', '([^']*)', '([^']*)', 'curated' FROM DUAL\\s+WHERE NOT EXISTS \\(SELECT 1 FROM `paio_dor_atc_map` WHERE `name_key` = '([^']*)'\\);/", $body, $seeds, PREG_SET_ORDER);
check(substr_count($body, 'INSERT INTO `paio_dor_atc_map`') === count($seeds) && count($seeds) > 0, 'every curated mapping guarded');
foreach ($seeds as [, $key, $name, $code, $display, $guard]) {
    check($key === $guard && DrugNameNormalizer::normalize($name) === $key, "seed '$name' key matches the normalizer");
    check((ALLOWED[$code] ?? null) === $display, "seed '$name' maps to a shipped code with its index name");
}

$settings = require dirname(__DIR__, 2) . '/features/07-atc/settings.php';
$byKey = array_column($settings['settings'], null, 'key');
check($byKey['atc_code_type_enabled']['default'] === true, 'code type on by default');
check($byKey['atc_unmapped_behaviour']['default'] === 'block' && array_keys($byKey['atc_unmapped_behaviour']['options']) === ['block', 'text'], 'unmapped: block by default, text as option');
check($byKey['atc_system']['default'] === 'http://www.whocc.no/atc', 'guide system URI by default');
