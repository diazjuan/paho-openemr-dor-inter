<?php

/**
 * Issue 21: the facility name comes from OpenEMR Centros, the stored
 * facility_name is the fallback. The sourceId value is unchanged (owner
 * decision: no fallback). sqlQuery is stubbed in the Institution namespace.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Institution/InstitutionIdentityTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Institution {

    /** @var array{row: mixed, throw: bool, sql: list<string>} */
    $GLOBALS['__facility'] = ['row' => false, 'throw' => false, 'sql' => []];

    function sqlQuery($sql, $binds = [])
    {
        $GLOBALS['__facility']['sql'][] = $sql;
        if ($GLOBALS['__facility']['throw']) {
            throw new \RuntimeException('database down');
        }
        return $GLOBALS['__facility']['row'];
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Institution\InstitutionIdentity;
    use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsOptions;
    use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishOptions;

    require_once __DIR__ . '/../bootstrap.php';

    function settingsWith(array $stored): SettingsService
    {
        $arrays = (new FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays(FeatureRegistry::FILE_SETTINGS);
        return new SettingsService(SettingsCatalogue::fromFeatureArrays($arrays), new ArraySettingsStore($stored), new ReversingCipher());
    }

    $settings = settingsWith(['facility_name' => 'Nombre guardado', 'org_identifier_value' => 'ORG-TEST']);

    $GLOBALS['__facility']['row'] = ['name' => ' Clínica PAIO '];
    check(InstitutionIdentity::facilityName($settings) === 'Clínica PAIO', 'facility name from OpenEMR Centros, trimmed');
    $sql = $GLOBALS['__facility']['sql'][0];
    check(str_contains($sql, 'primary_business_entity DESC') && str_contains($sql, 'inactive = 0'), 'primary business entity first, else an active facility');

    $GLOBALS['__facility']['row'] = false;
    check(InstitutionIdentity::facilityName($settings) === 'Nombre guardado', 'no facility row: stored setting');
    $GLOBALS['__facility']['row'] = ['name' => '  '];
    check(InstitutionIdentity::facilityName($settings) === 'Nombre guardado', 'blank facility name: stored setting');
    $GLOBALS['__facility']['throw'] = true;
    check(InstitutionIdentity::facilityName($settings) === 'Nombre guardado', 'database error: stored setting');
    $GLOBALS['__facility']['throw'] = false;

    // The options objects use the resolved values.
    $GLOBALS['__facility']['row'] = ['name' => 'Clínica PAIO'];
    $publish = PublishOptions::fromSettings($settings);
    check($publish->facilityName === 'Clínica PAIO', 'PublishOptions: DocumentReference display from OpenEMR Centros');
    check($publish->sourceValue === '', 'PublishOptions: empty sourceId value stays empty (no fallback)');
    $own = settingsWith(['source_id_value' => 'SID-TEST', 'org_identifier_value' => 'ORG-TEST']);
    check(PublishOptions::fromSettings($own)->sourceValue === 'SID-TEST', 'PublishOptions: stored sourceId value used as before');
    check(IpsOptions::fromSettings($settings)->facilityName === 'Clínica PAIO', 'IpsOptions: Organization.name from OpenEMR Centros');
}
