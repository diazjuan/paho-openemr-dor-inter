<?php

/**
 * Shared start of every test file: class autoloading for src/, a global xl()
 * stub when OpenEMR is not loaded, and tiny assertion helpers.
 *
 * Tests run with plain PHP, no PHPUnit and no OpenEMR bootstrap. Each file
 * prints one line per assertion and exits non-zero on the first failure.
 * Run all with: docker exec paio_openemr php <module>/tests/run.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace {
    spl_autoload_register(static function (string $class): void {
        $prefixes = [
            'OpenEMR\\Modules\\PahoOpenemrDorInter\\Tests\\' => __DIR__ . '/Support/',
            'OpenEMR\\Modules\\PahoOpenemrDorInter\\' => dirname(__DIR__) . '/src/',
        ];
        foreach ($prefixes as $prefix => $dir) {
            if (str_starts_with($class, $prefix)) {
                $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
                return;
            }
        }
    });

    if (!function_exists('xl')) {
        /** Identity translation for tests: returns the English source. */
        function xl($constant)
        {
            return (string)$constant;
        }
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    /**
     * Assert a condition; print the result; exit 1 on failure.
     *
     * @param bool   $condition Must be true.
     * @param string $label     What is checked.
     */
    function check(bool $condition, string $label): void
    {
        echo ($condition ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
        if (!$condition) {
            exit(1);
        }
    }

    /**
     * Assert that $fn throws $class.
     *
     * @param callable $fn    Code under test.
     * @param string   $class Expected exception class.
     * @param string   $label What is checked.
     */
    function checkThrows(callable $fn, string $class, string $label): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            check($e instanceof $class, $label . ' (got ' . get_class($e) . ')');
            return;
        }
        check(false, $label . ' (nothing thrown)');
    }

    /**
     * @param string $name File in tests/fixtures/.
     * @return string File content.
     */
    function fixture(string $name): string
    {
        $content = file_get_contents(__DIR__ . '/fixtures/' . $name);
        if ($content === false) {
            throw new \RuntimeException('Missing fixture ' . $name);
        }
        return $content;
    }
}
