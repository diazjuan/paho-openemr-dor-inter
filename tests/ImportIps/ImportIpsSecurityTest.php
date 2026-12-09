<?php

/**
 * Storage and security rules of feature 15-import-ips: the import table is
 * unique on (pid, document_id, resource_id), the repository and chart reads
 * use bound parameters, a duplicate key on the claim returns 0, the endpoint checks patients/med and CSRF on POST, the template
 * escapes every value, the list button follows the setting, and the settings
 * are declared with the guide defaults (D14).
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/ImportIps/ImportIpsSecurityTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\ImportIps {

    $GLOBALS['__import'] = ['statements' => [], 'inserts' => []];

    function sqlStatement($sql, $params = [])
    {
        $GLOBALS['__import']['statements'][] = [$sql, $params];
        return 'result';
    }

    function sqlFetchArray($result)
    {
        return false;
    }
}

namespace OpenEMR\Common\Database {

    /** Stand-in for the core exception (tests run without OpenEMR). */
    class SqlQueryException extends \RuntimeException
    {
        public function __construct(public readonly string $sqlError = '')
        {
            parent::__construct($sqlError);
        }
    }

    /** Stand-in for the core class: the second insert of a key fails as MariaDB does. */
    class QueryUtils
    {
        public static function sqlInsert($sql, $params = [])
        {
            $GLOBALS['__import']['inserts'][] = [$sql, $params];
            if (count($GLOBALS['__import']['inserts']) === 3) {
                throw new SqlQueryException('Table full');
            }
            if (count($GLOBALS['__import']['inserts']) > 1) {
                throw new SqlQueryException("Duplicate entry '102-abc-x' for key 'uq_pid_document_resource'");
            }
            return 7;
        }
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartEquivalence;
    use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartIssueStore;
    use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ImportItemRepository;

    require_once __DIR__ . '/../bootstrap.php';

    $root = dirname(__DIR__, 2);

    // Schema.
    $schema = (string)file_get_contents($root . '/features/15-import-ips/schema.sql');
    check(str_contains($schema, '#IfNotTable paio_dor_import_item') && str_contains($schema, '#EndIf'), 'table creation guarded');
    check(str_contains($schema, 'UNIQUE KEY `uq_pid_document_resource` (`pid`, `document_id`, `resource_id`)'), 'unique on pid, document id, resource id');
    foreach (['`resource_type`', '`source_code`', '`list_id`', '`user_id`', '`created_at`'] as $column) {
        check(str_contains($schema, $column), 'column ' . $column);
    }
    check(str_contains($schema, 'REFERENCES `patient_data` (`pid`)'), 'named FK to patient_data');

    // Repository: bound parameters, a duplicate key on the claim returns 0, any other error throws.
    $repo = new ImportItemRepository();
    $item = ['resource_id' => "urn:uuid:x' OR 1=1", 'resource_type' => 'Condition', 'code_value' => 'ICD10:A97.9'];
    check($repo->claim(102, 'abc', $item, 1) === 7, 'first claim returns the row id');
    check($repo->claim(102, 'abc', $item, 1) === 0, 'second claim of the same item returns 0 (duplicate key)');
    checkThrows(static fn() => $repo->claim(102, 'abc', $item, 1), \RuntimeException::class, 'other insert errors are not taken as "already imported"');
    [$sql, $params] = $GLOBALS['__import']['inserts'][0];
    check(str_starts_with($sql, 'INSERT INTO paio_dor_import_item') && !str_contains($sql, 'OR 1=1') && $params[2] === "urn:uuid:x' OR 1=1", 'claim uses bound parameters');
    $repo->imported(102, 'abc');
    $repo->complete(7, 500, 'allergy');
    $repo->release(7);
    foreach ($GLOBALS['__import']['statements'] as [$statement, $bound]) {
        check(!str_contains($statement, 'abc') && $bound !== [], 'bound statement: ' . substr($statement, 0, 40));
    }
    check(str_contains(end($GLOBALS['__import']['statements'])[0], 'list_id IS NULL'), 'release never deletes a completed import');

    // Chart reads: bound pid, only the three importable types.
    (new ChartIssueStore())->existing(102);
    [$chartSql, $chartParams] = end($GLOBALS['__import']['statements']);
    check(str_contains($chartSql, "type IN ('medical_problem', 'allergy', 'medication')") && $chartParams === [102], 'chart read bound to the pid');
    checkThrows(static fn() => (new ChartIssueStore())->existing(0), \InvalidArgumentException::class, 'chart read needs a pid');
    checkThrows(static fn() => (new ChartIssueStore())->create(['pid' => 102, 'type' => 'allergy', 'title' => '']), \InvalidArgumentException::class, 'create needs a title');

    // Endpoint: ACL, CSRF, posted ids only.
    $endpoint = (string)file_get_contents($root . '/public/import-ips/index.php');
    check(str_contains($endpoint, "requireAcl('patients', 'med')"), 'endpoint requires patients/med');
    check(str_contains($endpoint, 'requirePostCsrf()'), 'POST checks the CSRF token');
    check(!preg_match('/\$_POST\[\'(title|code|diagnosis|comments)/', $endpoint), 'item content is never taken from the request');

    // Templates: every value escaped; the list button follows the setting.
    $template = (string)file_get_contents($root . '/templates/import-ips/review.html.twig');
    preg_match_all('/\{\{\s*(item|group|review|patient|result)\.[a-z_.]+\s*\}\}/', $template, $raw);
    check($raw[0] === [], 'no unescaped value in the review template');
    $list = (string)file_get_contents($root . '/templates/documents/index.html.twig');
    check(str_contains($list, "ips_import_url and row.type_code == '60591-5'"), '"Importar elementos" only on IPS rows and only with the setting on');
    $page = (string)file_get_contents($root . '/src/Documents/DocumentsPage.php');
    check(str_contains($page, "get('ips_item_import') ? \$page->url('import-ips/index.php') : ''"), 'button URL empty when ips_item_import is off');

    // Settings (D14): import switch from 02-settings defaults on; equivalence rule declared here.
    $settings02 = require $root . '/features/02-settings/settings.php';
    $switch = array_values(array_filter($settings02['settings'], static fn(array $s): bool => $s['key'] === 'ips_item_import'))[0];
    check($switch['default'] === true && $switch['type'] === 'bool', 'ips_item_import is a bool, default on');
    $settings15 = require $root . '/features/15-import-ips/settings.php';
    $rule = $settings15['settings'][0];
    check($rule['key'] === 'ips_import_match' && $rule['default'] === ChartEquivalence::RULE_CODE_THEN_TEXT, 'equivalence rule is a setting, default code then text');
    check(array_keys($rule['options']) === ChartEquivalence::RULES, 'every rule is an option');
}
