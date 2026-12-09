<?php

/**
 * Name of this facility, as Inicio and the published documents show it
 * (issue 21).
 *
 * The owner hid facility_name from the Configuración page, so a hospital
 * types its name once in OpenEMR Administración > Centros. The stored
 * setting stays as the fallback, so an existing value keeps working.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Institution;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

final class InstitutionIdentity
{
    /**
     * The primary business entity, else the first active facility (lowest id).
     * An inactive primary entity is still the primary one: OpenEMR uses it as
     * the business name even when it is not a service location.
     */
    private const FACILITY_SQL = "SELECT name FROM facility"
        . " WHERE TRIM(name) <> '' AND (primary_business_entity = 1 OR inactive = 0)"
        . " ORDER BY primary_business_entity DESC, id ASC LIMIT 1";

    /**
     * Facility name for Inicio, Organization.name in the IPS and the
     * DocumentReference display.
     *
     * @param SettingsService $settings Module settings; facility_name is the fallback.
     * @return string Name from OpenEMR Centros, else the stored setting (trimmed).
     *         A database error is logged and the setting is used.
     * @throws \OutOfBoundsException When facility_name is not declared.
     */
    public static function facilityName(SettingsService $settings): string
    {
        $fallback = trim((string)$settings->get('facility_name'));
        try {
            $row = sqlQuery(self::FACILITY_SQL);
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'Facility name not read from OpenEMR Centros: ' . $e->getMessage());
            return $fallback;
        }
        $name = is_array($row) ? trim((string)($row['name'] ?? '')) : '';
        return $name !== '' ? $name : $fallback;
    }
}
