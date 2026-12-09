<?php

/**
 * Issue 02: "Restaurar valores por defecto" restores one group and writes a
 * paio_dor_audit row; an unknown group writes an error row and changes
 * nothing. The audit insert is stubbed in the AuditService namespace.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Settings/RestoreAuditTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit {

    $GLOBALS['__audit'] = ['inserts' => []];

    function sqlInsert($sql, $params = [])
    {
        $GLOBALS['__audit']['inserts'][] = [$sql, $params];
        return count($GLOBALS['__audit']['inserts']);
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
    use OpenEMR\Modules\PahoOpenemrDorInter\Settings\SettingsPage;

    require_once __DIR__ . '/../bootstrap.php';

    $arrays = (new FeatureRegistry(dirname(__DIR__, 2) . '/features'))->loadArrays(FeatureRegistry::FILE_SETTINGS);
    // Issue 21 hid the MPI search group, so the visible General group is restored here.
    $store = new ArraySettingsStore(['menu_label' => 'Otro', 'audit_retention_days' => '30', 'country_label' => 'Haití']);
    $settings = new SettingsService(SettingsCatalogue::fromFeatureArrays($arrays), $store, new ReversingCipher());

    check(SettingsPage::restoreGroup($settings, 7, 'general') === true, 'restore of a known group succeeds');
    check($settings->get('menu_label') === 'PAIO Interoperabilidad DOR' && $settings->get('audit_retention_days') === 365, 'group values back to defaults');
    check($settings->get('country_label') === 'Haití', 'other groups untouched');
    [$sql, $params] = $GLOBALS['__audit']['inserts'][0];
    check(str_contains($sql, 'paio_dor_audit'), 'audit row written to paio_dor_audit');
    check($params[0] === 7 && $params[1] === 'settings_restore_defaults' && $params[3] === 'general' && $params[4] === 'ok', 'audit row has user, action, group and outcome');
    check(str_contains($params[5], 'menu_label') && str_contains($params[5], 'audit_retention_days'), 'audit message lists the changed keys');

    $writes = $store->writes;
    check(SettingsPage::restoreGroup($settings, 7, 'no_such_group') === false, 'unknown group refused');
    check($store->writes === $writes, 'unknown group changes nothing');
    check($GLOBALS['__audit']['inserts'][1][1][4] === 'error', 'unknown group writes an error audit row');
}
