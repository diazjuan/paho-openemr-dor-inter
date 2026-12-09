<?php

/**
 * Every literal passed to xl()/xlt()/xla()/xlj() or the Twig |xl* filters in
 * the module has a Spanish entry in some features/<NN-slug>/translations.es.php,
 * so nothing shows in English (D20). Strings OpenEMR core already translates
 * may be listed in CORE_TRANSLATED instead.
 *
 * Uses the extraction patterns of the openemr-translations skill. Only
 * literals are checked; dynamic sources (setting labels, card texts) are
 * checked by listing them as literals in the feature files.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Core/TranslationCoverageTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;

require_once __DIR__ . '/../bootstrap.php';

/** Verified in lang_definitions (lang_id 4) on 2026-12-08. */
const CORE_TRANSLATED = ['Access Denied', 'Cancel', 'Date', 'Default', 'Document', 'Error', 'Patient', 'Save', 'Status', 'View', 'Yes', 'No', 'Code'];

$root = dirname(__DIR__, 2);
$known = CORE_TRANSLATED;
foreach ((new FeatureRegistry($root . '/features'))->loadArrays(FeatureRegistry::FILE_TRANSLATIONS_ES) as $map) {
    $known = array_merge($known, array_keys($map));
}
$known = array_flip($known);

$patterns = [
    '/\bxl[tjap]?\s*\(\s*\'((?:[^\'\\\\]|\\\\.){2,}?)\'/',
    '/\bxl[tjap]?\s*\(\s*"((?:[^"\\\\]|\\\\.){2,}?)"/',
    '/\'((?:[^\'\\\\]|\\\\.){2,}?)\'\s*\|\s*xl[tjap]?\b/',
    '/"((?:[^"\\\\]|\\\\.){2,}?)"\s*\|\s*xl[tjap]?\b/',
];
$missing = [];
$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    $path = $file->getPathname();
    if (preg_match('#/(tests|references|docs|\.git)/#', $path) || !preg_match('/\.(php|twig)$/', $path)) {
        continue;
    }
    $source = (string)file_get_contents($path);
    foreach ($patterns as $pattern) {
        preg_match_all($pattern, $source, $matches);
        foreach ($matches[1] as $literal) {
            $literal = trim(stripcslashes($literal));
            if ($literal !== '' && $literal[0] !== '$' && !isset($known[$literal])) {
                $missing[substr($path, strlen($root) + 1) . ': ' . $literal] = true;
            }
        }
    }
}
foreach (array_keys($missing) as $line) {
    echo 'MISSING ' . $line . PHP_EOL;
}
check($missing === [], 'every xl literal has a Spanish translation');

// Labels and texts from settings.php and home.php are passed to xl() as variables.
$registry = new FeatureRegistry($root . '/features');
$dynamic = [];
foreach ($registry->loadArrays(FeatureRegistry::FILE_SETTINGS) as $data) {
    foreach ($data['groups'] ?? [] as $g) {
        $dynamic[] = $g['label'];
        if (!empty($g['description'])) {
            $dynamic[] = $g['description'];
        }
    }
    foreach ($data['settings'] ?? [] as $s) {
        $dynamic[] = $s['label'];
        if (!empty($s['help'])) {
            $dynamic[] = $s['help'];
        }
        foreach ($s['options'] ?? [] as $label) {
            $dynamic[] = $label;
        }
    }
    // Issue 21: help texts replaced by a presentation overlay.
    foreach ($data['help'] ?? [] as $help) {
        if ($help !== '') {
            $dynamic[] = $help;
        }
    }
}
foreach ($registry->loadArrays(FeatureRegistry::FILE_HOME) as $data) {
    foreach ($data['cards'] ?? [] as $c) {
        array_push($dynamic, $c['title'], $c['description'], $c['button']);
    }
}
$missingDynamic = array_values(array_filter(array_unique($dynamic), fn($t) => !isset($known[$t])));
foreach ($missingDynamic as $text) {
    echo 'MISSING (settings/home) ' . $text . PHP_EOL;
}
check($missingDynamic === [], 'every setting label, help and card text has a Spanish translation');
