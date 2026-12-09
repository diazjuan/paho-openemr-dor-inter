<?php

/**
 * Fixed identity of the module: namespace, prefixes and filesystem layout.
 *
 * The deployed folder name is derived from this file's location, never
 * hardcoded, because the repository name and a staging deploy name can differ.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core;

final class ModuleInfo
{
    /** PHP namespace root, trailing separator included. */
    public const NAMESPACE_ROOT = 'OpenEMR\\Modules\\PahoOpenemrDorInter\\';

    /** Prefix of every module-owned table (spec "Module-Owned Tables"). */
    public const TABLE_PREFIX = 'paio_dor_';

    /** Prefix of every row this module writes to the core `globals` table. */
    public const GLOBAL_PREFIX = 'paio_dor_';

    /** Twig namespace for module templates: "@paio_dor/<feature>/<file>.html.twig". */
    public const TWIG_NAMESPACE = 'paio_dor';

    /** Prefix used in error_log lines so module messages are easy to grep. */
    public const LOG_PREFIX = '[PAIO DOR] ';

    /**
     * Absolute path of the module root folder.
     *
     * @return string Path without a trailing separator.
     */
    public static function rootDir(): string
    {
        return dirname(__DIR__, 2);
    }

    /**
     * Folder name under custom_modules/, as deployed.
     *
     * @return string For example "paho-openemr-dor-inter".
     */
    public static function directoryName(): string
    {
        return basename(self::rootDir());
    }

    /**
     * Web path of a file under the module's public/ folder.
     *
     * @param string $webroot  OpenEMR web root ($GLOBALS['webroot']), may be empty.
     * @param string $relative Path relative to public/, for example "settings/index.php".
     * @return string Absolute web path starting with the web root.
     * @throws \InvalidArgumentException When $relative tries to leave public/.
     */
    public static function publicUrl(string $webroot, string $relative): string
    {
        if (str_contains($relative, '..') || str_starts_with($relative, '/')) {
            throw new \InvalidArgumentException('Module URL must be relative to public/: ' . $relative);
        }
        return $webroot . '/interface/modules/custom_modules/' . self::directoryName() . '/public/' . $relative;
    }
}
