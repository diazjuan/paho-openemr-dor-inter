<?php

/**
 * Settings store backed by rows of the core `globals` table.
 *
 * The spec stores module settings "through OpenEMR globals in a module
 * section", so each setting is one row named "paio_dor_<key>" with gl_index 0.
 * No core schema is changed; only rows with the module prefix are written.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;

final class GlobalsSettingsStore implements SettingsStore
{
    /** globals.gl_value is VARCHAR(255). */
    public const MAX_VALUE_LENGTH = 255;

    /**
     * @inheritdoc
     */
    public function readAll(): array
    {
        // Escaped underscores: "_" is a LIKE wildcard.
        $like = str_replace('_', '\\_', ModuleInfo::GLOBAL_PREFIX) . '%';
        $result = sqlStatement('SELECT gl_name, gl_value FROM globals WHERE gl_name LIKE ? AND gl_index = 0', [$like]);
        if ($result === false || $result === null) {
            throw new \RuntimeException('Cannot read module settings from globals');
        }
        $values = [];
        $prefixLength = strlen(ModuleInfo::GLOBAL_PREFIX);
        while ($row = sqlFetchArray($result)) {
            $values[substr((string)$row['gl_name'], $prefixLength)] = (string)$row['gl_value'];
        }
        return $values;
    }

    /**
     * @inheritdoc
     */
    public function write(string $key, string $value): void
    {
        if (strlen($value) > self::MAX_VALUE_LENGTH) {
            throw new \RuntimeException('Setting value too long for globals: ' . $key);
        }
        sqlStatement(
            'REPLACE INTO globals (gl_name, gl_index, gl_value) VALUES (?, 0, ?)',
            [ModuleInfo::GLOBAL_PREFIX . $key, $value]
        );
    }
}
