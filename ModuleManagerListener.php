<?php

/**
 * Module Manager hooks (Administration > Modules > Manage Modules).
 *
 * The Manager runs table.sql itself, which holds no statements. On
 * install, enable and upgrade this listener applies every feature's
 * schema.sql and Spanish translations through ModuleInstaller, so features
 * keep their SQL in their own folder. Disable and unregister keep all data:
 * module tables are never dropped (spec "Module-Owned Tables").
 *
 * No namespace: the Manager loads this class globally and registers the
 * module namespace from getModuleNamespace() before calling it.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

use OpenEMR\Core\AbstractModuleActionListener;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Install\ModuleInstaller;

class ModuleManagerListener extends AbstractModuleActionListener
{
    /** Actions this listener reacts to; any other action keeps the Manager's status. */
    private const ACTIONS = ['install', 'enable', 'disable', 'unregister', 'install_sql', 'upgrade_sql'];

    /**
     * Dispatch a Module Manager action.
     *
     * @param string $methodName          Action name from the Manager (install, enable, ...), never request input.
     * @param string $modId               Module id.
     * @param string $currentActionStatus Status so far.
     * @return string Status to show; unchanged on success.
     */
    public function moduleManagerAction($methodName, $modId, string $currentActionStatus = 'Success'): string
    {
        if (!in_array($methodName, self::ACTIONS, true)) {
            return $currentActionStatus;
        }
        if (in_array($methodName, ['install', 'enable', 'upgrade_sql'], true)) {
            return self::applyFeatureFiles($currentActionStatus);
        }
        return $currentActionStatus;
    }

    /**
     * @return string The module namespace, trailing separator included.
     */
    public static function getModuleNamespace(): string
    {
        return 'OpenEMR\\Modules\\PahoOpenemrDorInter\\';
    }

    /**
     * @return ModuleManagerListener Instance for the Manager.
     */
    public static function initListenerSelf(): ModuleManagerListener
    {
        return new self();
    }

    /**
     * Apply schema and translation files of every feature.
     *
     * @param string $currentActionStatus Status so far.
     * @return string Unchanged status, or the status plus a translated error.
     */
    private static function applyFeatureFiles(string $currentActionStatus): string
    {
        // Runs even when the Manager reported a problem: every step is idempotent.
        try {
            ModuleInstaller::install(new FeatureRegistry(__DIR__ . '/features'));
            return $currentActionStatus;
        } catch (\Throwable $e) {
            error_log('[PAIO DOR] Feature install failed: ' . $e->getMessage());
            return xl('Error') . ': ' . xl('The module tables could not be created. See the OpenEMR error log.');
        }
    }
}
