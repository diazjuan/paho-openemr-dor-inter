<?php

/**
 * Applies every feature's schema.sql and Spanish translations.
 *
 * Runs from ModuleManagerListener on install, enable and upgrade, and from
 * ensureCurrent() on module page loads when the registration files changed
 * since the last run. That second path lets a feature add its SQL and
 * translations without a manual reinstall. Every step is idempotent.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Install;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\NationalId\NationalIdSync;
use OpenEMR\Services\Utils\SQLUpgradeService;

final class ModuleInstaller
{
    /** globals row holding the fingerprint of the last applied files. */
    public const FINGERPRINT_GLOBAL = ModuleInfo::GLOBAL_PREFIX . 'sys_install_fingerprint';

    /** MariaDB named lock so two page loads never install at the same time. */
    private const LOCK_NAME = 'paio_dor_install';

    /**
     * Apply all schema and translation files now.
     *
     * @param FeatureRegistry $registry Feature folders.
     * @return array{schemas: list<string>, translations: array} Applied schema features and translation counts.
     * @throws \RuntimeException When a schema file fails; earlier files stay applied.
     */
    public static function install(FeatureRegistry $registry): array
    {
        $schemas = [];
        foreach ($registry->files(FeatureRegistry::FILE_SCHEMA) as $feature => $path) {
            self::applySqlFile($path);
            $schemas[] = $feature;
        }
        $translations = TranslationInstaller::install($registry->loadArrays(FeatureRegistry::FILE_TRANSLATIONS_ES));
        // Issue 20: ss layout title and pubpid copy. Logs its own failure; never stops the install.
        NationalIdSync::applyFromRegistry($registry);
        sqlStatement(
            'REPLACE INTO globals (gl_name, gl_index, gl_value) VALUES (?, 0, ?)',
            [self::FINGERPRINT_GLOBAL, $registry->fingerprint()]
        );
        return ['schemas' => $schemas, 'translations' => $translations];
    }

    /**
     * Install when the registration files changed since the last run.
     * Failures are logged and do not stop the page; the next load retries.
     *
     * @param FeatureRegistry $registry Feature folders.
     * @return bool True when the files are current after the call.
     */
    public static function ensureCurrent(FeatureRegistry $registry): bool
    {
        try {
            $row = sqlQuery('SELECT gl_value FROM globals WHERE gl_name = ? AND gl_index = 0', [self::FINGERPRINT_GLOBAL]);
            if (($row['gl_value'] ?? '') === $registry->fingerprint()) {
                return true;
            }
            $lock = sqlQuery('SELECT GET_LOCK(?, 0) AS got', [self::LOCK_NAME]);
            if ((int)($lock['got'] ?? 0) !== 1) {
                return false;
            }
            try {
                self::install($registry);
            } finally {
                sqlQuery('SELECT RELEASE_LOCK(?) AS released', [self::LOCK_NAME]);
            }
            return true;
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'Install of feature files failed: ' . $e->getMessage());
            return false;
        }
    }

    private static function applySqlFile(string $path): void
    {
        $service = new SQLUpgradeService();
        $service->setRenderOutputToScreen(false);
        $service->setThrowExceptionOnError(true);
        $service->upgradeFromSqlFile(basename($path), dirname($path));
    }
}
