<?php

/**
 * Persistence port for module settings, so SettingsService can be tested
 * without a database.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings;

interface SettingsStore
{
    /**
     * Stored raw values of every module setting.
     *
     * @return array<string, string> Setting key (without prefix) => stored string.
     * @throws \RuntimeException When the store cannot be read.
     */
    public function readAll(): array;

    /**
     * Store one raw value, replacing any previous value.
     *
     * @param string $key   Setting key without prefix.
     * @param string $value Raw string, at most 255 characters.
     * @throws \RuntimeException When the write fails.
     */
    public function write(string $key, string $value): void;
}
