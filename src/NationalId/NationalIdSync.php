<?php

/**
 * Applies the issue 20 settings to OpenEMR data: the ss titles (Demographics
 * layout and Patient Finder column) and the pubpid copy of charts imported
 * before the copy existed.
 *
 * Runs from ModuleInstaller (install, enable, upgrade and the first page load
 * after the files change) and after a settings save that changed one of
 * SETTING_KEYS. Both steps are idempotent.
 *
 * Backfill scope: only charts with a paio_dor_patient_link row, whose
 * configured field holds the linked cédula and whose pubpid is still the
 * OpenEMR default (the pid as text) or empty. A pubpid a hospital typed is
 * never replaced.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\NationalId;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\CryptoGenCipher;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\GlobalsSettingsStore;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsService;
use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\PatientLinkRepository;

final class NationalIdSync
{
    /** Settings whose change needs apply() again. */
    public const SETTING_KEYS = ['national_id_label', 'patient_cedula_copy_pubpid', 'patient_cedula_field'];

    /**
     * Apply from the installer, which has no settings service yet.
     * Failures are logged and do not stop the install; the next save retries.
     *
     * @param FeatureRegistry $registry Feature folders.
     * @return array{label: string, finder: string, backfilled: int}|null Null when it failed.
     */
    public static function applyFromRegistry(FeatureRegistry $registry): ?array
    {
        try {
            $catalogue = SettingsCatalogue::fromFeatureArrays($registry->loadArrays(FeatureRegistry::FILE_SETTINGS));
            return self::apply(new SettingsService($catalogue, new GlobalsSettingsStore(), new CryptoGenCipher()), 0);
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'National ID settings not applied: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Apply the label and backfill pubpid, then write one audit row.
     *
     * @param SettingsService $settings Settings of the current request.
     * @param int             $userId   users.id of the actor; 0 for the installer.
     * @return array{label: string, finder: string, backfilled: int} NationalIdLabel results (layout, finder column) and charts updated.
     * @throws \RuntimeException When a statement fails.
     */
    public static function apply(SettingsService $settings, int $userId): array
    {
        $text = (string)$settings->get('national_id_label');
        $label = NationalIdLabel::applyTo(NationalIdLabel::TARGET_LAYOUT, $text);
        $finder = NationalIdLabel::applyTo(NationalIdLabel::TARGET_FINDER, $text);
        $columns = new CedulaColumns((string)$settings->get('patient_cedula_field'), (bool)$settings->get('patient_cedula_copy_pubpid'));
        $backfilled = $columns->copies() ? self::backfillPubpid($columns->columns()[0]) : 0;
        if ($label === NationalIdLabel::RESULT_APPLIED || $finder === NationalIdLabel::RESULT_APPLIED || $backfilled > 0) {
            AuditService::record(
                'national_id_apply',
                AuditService::OUTCOME_OK,
                $userId > 0 ? $userId : null,
                null,
                null,
                'Layout title: ' . $label . '. Finder column: ' . $finder . '. pubpid copies: ' . $backfilled
            );
        }
        return ['label' => $label, 'finder' => $finder, 'backfilled' => $backfilled];
    }

    /**
     * Copy the linked cédula into pubpid where pubpid is still the OpenEMR default.
     *
     * @param string $field Configured cédula column, one of PatientLinkRepository::CEDULA_FIELDS.
     * @return int Charts updated.
     * @throws \InvalidArgumentException For a field outside the allowlist.
     * @throws \RuntimeException When the statement fails.
     */
    public static function backfillPubpid(string $field): int
    {
        if (!in_array($field, PatientLinkRepository::CEDULA_FIELDS, true) || $field === CedulaColumns::COPY_COLUMN) {
            throw new \InvalidArgumentException('Unsupported cédula field for the pubpid copy');
        }
        // patient_data and the module table use different collations (utf8mb4_general_ci
        // and uca1400); BINARY compares the bytes and avoids "Illegal mix of collations".
        $where = 'BINARY pd.`' . $field . '` = BINARY l.identifier_value AND l.identifier_value <> \'\''
            . ' AND (pd.pubpid = \'\' OR BINARY pd.pubpid = BINARY CAST(pd.pid AS CHAR))';
        $row = sqlQuery('SELECT COUNT(*) AS n FROM patient_data pd JOIN ' . PatientLinkRepository::TABLE . ' l ON l.pid = pd.pid WHERE ' . $where);
        $count = is_array($row) ? (int)($row['n'] ?? 0) : 0;
        if ($count === 0) {
            return 0;
        }
        $ok = sqlStatement('UPDATE patient_data pd JOIN ' . PatientLinkRepository::TABLE . ' l ON l.pid = pd.pid SET pd.pubpid = l.identifier_value WHERE ' . $where);
        if ($ok === false) {
            throw new \RuntimeException('pubpid copy failed');
        }
        return $count;
    }
}
