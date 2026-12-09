<?php

/**
 * In-memory SettingsStore for tests.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsStore;

final class ArraySettingsStore implements SettingsStore
{
    /** @var array<string, string> */
    public array $values;

    /** @var int Number of write() calls. */
    public int $writes = 0;

    public function __construct(array $values = [])
    {
        $this->values = $values;
    }

    public function readAll(): array
    {
        return $this->values;
    }

    public function write(string $key, string $value): void
    {
        $this->writes++;
        $this->values[$key] = $value;
    }
}
