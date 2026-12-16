<?php

/**
 * Install SQL is safe to run again and never removes data (issue 16).
 *
 * Static checks on table.sql and every features/<NN-slug>/schema.sql:
 * - table.sql holds no statements (the Module Manager runs it as is);
 * - every CREATE TABLE creates a paio_dor_ table inside its own #IfNotTable guard;
 * - every statement outside an #If block is an INSERT with a NOT EXISTS guard;
 * - #If and #EndIf are balanced;
 * - no DROP, TRUNCATE or DELETE in the SQL or in the install code, so disable,
 *   unregister and reinstall keep the data.
 * The run on a clean OpenEMR instance (row counts before and after a second
 * apply) is recorded in issue 16 and docs/es/16-instalacion.md.
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Install/InstallSqlTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;

require_once __DIR__ . '/../bootstrap.php';

/** Statements that remove data or tables; none may appear in install code. */
const DESTRUCTIVE = '/\b(DROP\s+(TABLE|DATABASE|COLUMN)|TRUNCATE|DELETE\s+FROM)\b/i';

/**
 * Split a schema file into statements, each tagged with the guard line in force.
 *
 * @param string $sql File content.
 * @return array{statements: list<array{guard: ?string, sql: string}>, balanced: bool}
 */
function splitStatements(string $sql): array
{
    $statements = [];
    $guard = null;
    $balanced = true;
    $buffer = '';
    foreach (explode("\n", $sql) as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue;
        }
        if (str_starts_with($trimmed, '#EndIf')) {
            $balanced = $balanced && $guard !== null;
            $guard = null;
            continue;
        }
        if (str_starts_with($trimmed, '#If')) {
            $balanced = $balanced && $guard === null;
            $guard = $trimmed;
            continue;
        }
        $buffer .= $line . "\n";
        if (str_ends_with($trimmed, ';')) {
            $statements[] = ['guard' => $guard, 'sql' => trim($buffer)];
            $buffer = '';
        }
    }
    return ['statements' => $statements, 'balanced' => $balanced && $guard === null && trim($buffer) === ''];
}

$moduleDir = dirname(__DIR__, 2);

$tableSql = (string)file_get_contents($moduleDir . '/table.sql');
check(splitStatements($tableSql)['statements'] === [], 'table.sql holds no statements');

$registry = new FeatureRegistry($moduleDir . '/features');
$schemas = $registry->files(FeatureRegistry::FILE_SCHEMA);
check(count($schemas) > 0, 'feature schema files found');

foreach ($schemas as $feature => $path) {
    $sql = (string)file_get_contents($path);
    $parsed = splitStatements($sql);
    check($parsed['balanced'], "$feature: #If and #EndIf balanced");
    check(preg_match(DESTRUCTIVE, $sql) !== 1, "$feature: no DROP, TRUNCATE or DELETE");
    foreach ($parsed['statements'] as $statement) {
        $text = $statement['sql'];
        $first = strtoupper((string)strtok(ltrim($text), " \n("));
        if (preg_match('/^CREATE TABLE `([a-z0-9_]+)`/', $text, $m) === 1) {
            check(str_starts_with($m[1], 'paio_dor_'), "$feature: table {$m[1]} has the module prefix");
            check($statement['guard'] === '#IfNotTable ' . $m[1], "$feature: CREATE TABLE {$m[1]} inside its #IfNotTable guard");
            continue;
        }
        // Issue 25: a column added to a module table runs only while the column is missing.
        if (preg_match('/^ALTER TABLE `(paio_dor_[a-z0-9_]+)` ADD COLUMN `([a-z0-9_]+)`/', $text, $m) === 1) {
            check($statement['guard'] === '#IfMissingColumn ' . $m[1] . ' ' . $m[2], "$feature: ADD COLUMN {$m[2]} inside its #IfMissingColumn guard");
            continue;
        }
        if ($statement['guard'] === null) {
            check($first === 'INSERT' && str_contains($text, 'NOT EXISTS'), "$feature: unguarded $first carries a NOT EXISTS guard");
            continue;
        }
        check(str_starts_with($statement['guard'], '#IfNot'), "$feature: $first runs only under an #IfNot guard");
    }
}

foreach (['ModuleManagerListener.php', 'src/Core/Install/ModuleInstaller.php', 'src/Core/Install/TranslationInstaller.php'] as $file) {
    $code = (string)file_get_contents($moduleDir . '/' . $file);
    check($code !== '' && preg_match(DESTRUCTIVE, $code) !== 1, "$file: removes no data");
}

$listener = (string)file_get_contents($moduleDir . '/ModuleManagerListener.php');
check(str_contains($listener, "in_array(\$methodName, ['install', 'enable', 'upgrade_sql'], true)"), 'only install, enable and upgrade_sql apply files; disable and unregister keep everything');
