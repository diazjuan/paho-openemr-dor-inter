<?php

/**
 * FeatureRegistry and HomeCards: folder order, per-feature files load, the
 * shipped features are valid, a later card overrides an earlier one.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Core/FeatureRegistryTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
use OpenEMR\Modules\PahoOpenemrDorInter\Home\HomeCards;

require_once __DIR__ . '/../bootstrap.php';

// Shipped features load cleanly (catches a broken file from any feature).
$registry = new FeatureRegistry(dirname(__DIR__, 2) . '/features');
$features = $registry->features();
check(in_array('01-base', $features, true), '01-base present');
$sorted = $features;
sort($sorted, SORT_STRING);
check($features === $sorted, 'features in folder order');
SettingsCatalogue::fromFeatureArrays($registry->loadArrays(FeatureRegistry::FILE_SETTINGS));
check(true, 'every settings.php is valid');
$home = HomeCards::fromFeatureArrays($registry->loadArrays(FeatureRegistry::FILE_HOME));
check(count($home->all()) >= 4, 'at least the four Inicio cards');
foreach ($registry->loadArrays(FeatureRegistry::FILE_TRANSLATIONS_ES) as $feature => $map) {
    foreach ($map as $en => $es) {
        if (!is_string($en) || !is_string($es) || trim($es) === '') {
            check(false, "translation entry in $feature is not a non-empty string pair");
        }
    }
}
check(true, 'every translations.es.php maps strings to strings');
check(strlen($registry->fingerprint()) === 40, 'fingerprint is a SHA-1');

// Temporary tree: order, invalid names ignored, override by id, ACL filter.
$dir = sys_get_temp_dir() . '/paio-dor-features-' . getmypid();
foreach (['10-later', '02-early', 'bad name'] as $name) {
    if (!is_dir("$dir/$name") && !mkdir("$dir/$name", 0700, true)) {
        check(false, 'cannot create temp folder');
    }
}
$card = fn(string $id, string $url, array $acl) => ['id' => $id, 'title' => 'T', 'description' => 'D', 'button' => 'B', 'icon' => 'publish', 'url' => $url, 'acl' => $acl];
file_put_contents("$dir/02-early/home.php", '<?php return ' . var_export(['cards' => [$card('a', 'placeholder.php?card=a', ['patients', 'demo']), $card('s', 'settings/index.php', ['admin', 'super'])]], true) . ';');
file_put_contents("$dir/10-later/home.php", '<?php return ' . var_export(['cards' => [$card('a', 'mpi/search.php', ['patients', 'demo'])]], true) . ';');
$tmp = new FeatureRegistry($dir);
check($tmp->features() === ['02-early', '10-later'], 'invalid folder names ignored, order kept');
$cards = HomeCards::fromFeatureArrays($tmp->loadArrays(FeatureRegistry::FILE_HOME));
check($cards->all()['a']['url'] === 'mpi/search.php' && $cards->all()['a']['feature'] === '10-later', 'later feature overrides card by id');
$visible = $cards->visible(fn(string $s, string $v): bool => $s === 'patients');
check(count($visible) === 1 && $visible[0]['id'] === 'a', 'ACL filter hides admin card');
checkThrows(fn() => HomeCards::fromFeatureArrays(['01-x' => ['cards' => [$card('z', '../x.php', ['a', 'b'])]]]), \LogicException::class, 'card URL leaving public/ rejected');
checkThrows(fn() => HomeCards::fromFeatureArrays(['01-x' => ['cards' => [['id' => 'q']]]]), \LogicException::class, 'incomplete card rejected');
array_map('unlink', glob("$dir/*/home.php") ?: []);
array_map('rmdir', glob("$dir/*") ?: []);
rmdir($dir);
