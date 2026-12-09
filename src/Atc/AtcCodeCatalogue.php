<?php

/**
 * Reads the ATC codes loaded in OpenEMR `codes` and switches the ATC code
 * type on or off in `code_types` (setting atc_code_type_enabled, D14).
 *
 * Only data rows are touched; no core file changes. code_types.ct_active is
 * what core reads to show or hide a code type in the code pickers.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Atc;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;

final class AtcCodeCatalogue
{
    /** Bound on the codes listed in the Mapeo ATC code list. */
    public const MAX_CODES = 5000;

    /**
     * @param string $code ATC code, any case.
     * @return string|null code_text of the active code under the ATC code type, or null when absent.
     */
    public function display(string $code): ?string
    {
        $normalized = AtcCode::normalize($code);
        if ($normalized === null) {
            return null;
        }
        $row = sqlQuery(
            'SELECT c.code_text FROM codes c JOIN code_types ct ON ct.ct_id = c.code_type'
            . ' WHERE ct.ct_key = ? AND c.code = ? AND c.active = 1 LIMIT 1',
            [AtcCode::CODE_TYPE_KEY, $normalized]
        );
        $text = is_array($row) ? trim((string)($row['code_text'] ?? '')) : '';
        return $text === '' ? null : $text;
    }

    /**
     * @return list<array{code: string, text: string}> Active ATC codes ordered by code, at most MAX_CODES.
     */
    public function all(): array
    {
        $result = sqlStatement(
            'SELECT c.code, c.code_text FROM codes c JOIN code_types ct ON ct.ct_id = c.code_type'
            . ' WHERE ct.ct_key = ? AND c.active = 1 ORDER BY c.code LIMIT ' . self::MAX_CODES,
            [AtcCode::CODE_TYPE_KEY]
        );
        $codes = [];
        while (($row = sqlFetchArray($result)) && count($codes) < self::MAX_CODES) {
            $codes[] = ['code' => (string)$row['code'], 'text' => (string)$row['code_text']];
        }
        return $codes;
    }

    /**
     * @return bool|null True or false from code_types.ct_active; null when the ATC row is missing.
     */
    public function codeTypeActive(): ?bool
    {
        $row = sqlQuery('SELECT ct_active FROM code_types WHERE ct_key = ?', [AtcCode::CODE_TYPE_KEY]);
        if (!is_array($row) || !array_key_exists('ct_active', $row)) {
            return null;
        }
        return (int)$row['ct_active'] === 1;
    }

    /**
     * Make code_types.ct_active follow the setting. Writes only on a difference.
     *
     * @param bool $enabled Value of setting atc_code_type_enabled.
     * @return bool True when the row now matches; false when the ATC row is missing (install not run yet).
     */
    public function syncCodeType(bool $enabled): bool
    {
        $current = $this->codeTypeActive();
        if ($current === null) {
            error_log(ModuleInfo::LOG_PREFIX . 'ATC code type row missing; install has not run yet');
            return false;
        }
        if ($current !== $enabled) {
            sqlStatement('UPDATE code_types SET ct_active = ? WHERE ct_key = ?', [$enabled ? 1 : 0, AtcCode::CODE_TYPE_KEY]);
        }
        return true;
    }

    /**
     * Apply setting atc_code_type_enabled to code_types. Called on every
     * module page load (public/_bootstrap.php), so a change saved in
     * Configuración is in place when the user returns to the medication form.
     * A change made in Administration > Globals applies on the next module page.
     * Never throws: a failure is logged and the page goes on.
     *
     * @param SettingsService $settings Module settings.
     */
    public static function syncFromSettings(SettingsService $settings): void
    {
        try {
            (new self())->syncCodeType((bool)$settings->get('atc_code_type_enabled'));
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'ATC code type sync failed: ' . $e->getMessage());
        }
    }
}
