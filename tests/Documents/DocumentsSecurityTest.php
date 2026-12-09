<?php

/**
 * Security and storage rules of feature 08-documents: schema keeps the ids
 * in separate columns, seen rows use bound parameters, endpoints check
 * patients/med and CSRF, templates never print document content unescaped,
 * the PDF endpoint sends application/pdf with Content-Disposition, and the
 * error texts follow spec "Errors".
 *
 *   docker exec paio_openemr php \
 *     /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/Documents/DocumentsSecurityTest.php
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Documents {

    $GLOBALS['__seen'] = ['statements' => [], 'queries' => []];

    function sqlStatement($sql, $params = [])
    {
        $GLOBALS['__seen']['statements'][] = [$sql, $params];
        return true;
    }

    function sqlQuery($sql, $params = [])
    {
        $GLOBALS['__seen']['queries'][] = [$sql, $params];
        return false;
    }
}

namespace OpenEMR\Modules\PahoOpenemrDorInter\Tests {

    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\DorClientException;
    use OpenEMR\Modules\PahoOpenemrDorInter\Core\Settings\SettingsCatalogue;
    use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentException;
    use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentMessages;
    use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentSeenRepository;
    use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NetworkDocument;

    require_once __DIR__ . '/../bootstrap.php';

    $root = dirname(__DIR__, 2);

    // Schema: one column per id, unique per chart and document, FK to the chart.
    $schema = (string)file_get_contents($root . '/features/08-documents/schema.sql');
    check(str_contains($schema, '#IfNotTable paio_dor_document_seen') && str_contains($schema, '#EndIf'), 'table creation guarded');
    foreach (['`document_id`', '`index_id`', '`bundle_id`', '`issuing_org`', '`document_date`', '`first_seen_at`'] as $column) {
        check(str_contains($schema, $column), 'column ' . $column);
    }
    check(str_contains($schema, 'UNIQUE KEY `uq_pid_document` (`pid`, `document_id`)'), 'one row per chart and document');
    check(str_contains($schema, 'REFERENCES `patient_data` (`pid`)'), 'named FK to patient_data');

    // Seen rows: bound parameters, organization kept when the new one is empty.
    $repo = new DocumentSeenRepository();
    $doc = new NetworkDocument('1413', 'cdbf8eb209f027dd2148220777af1fc7db995ebe', '11502-2', 'Laboratory report', 'current', '2026-11-30T13:54:49+00:00', '', 'urn:uuid:x', 'application/fhir+json');
    $repo->record(101, $doc);
    [$sql, $params] = $GLOBALS['__seen']['statements'][0];
    check(str_contains($sql, 'ON DUPLICATE KEY UPDATE') && str_contains($sql, "COALESCE(NULLIF(VALUES(issuing_org), ''), issuing_org)"), 'upsert keeps a known organization');
    check($params[0] === 101 && $params[1] === $doc->documentId && $params[2] === '1413' && $params[5] === null, 'ids bound separately, empty organization as NULL');
    check(!str_contains($sql, $doc->documentId), 'no value interpolated in SQL');
    checkThrows(static fn() => $repo->record(0, $doc), \InvalidArgumentException::class, 'pid required');
    check($repo->find(101, '') === null && $repo->find(101, 'x') === null, 'find returns null when absent');

    // Endpoints: ACL patients/med, CSRF on POST, PDF headers.
    foreach (['index.php', 'view.php', 'pdf.php'] as $file) {
        $code = (string)file_get_contents($root . '/public/documents/' . $file);
        check(str_contains($code, "requireAcl('patients', 'med')"), $file . ' requires patients/med');
    }
    $index = (string)file_get_contents($root . '/public/documents/index.php');
    check(str_contains($index, 'requirePostCsrf()'), 'list POST verifies CSRF');
    $pdf = (string)file_get_contents($root . '/public/documents/pdf.php');
    check(str_contains($pdf, "header('Content-Type: application/pdf')") && str_contains($pdf, "header('Content-Disposition: '"), 'PDF sent as application/pdf with Content-Disposition');
    check(str_contains($pdf, 'X-Content-Type-Options: nosniff'), 'PDF response not sniffed');

    // Templates: no raw output, every printed variable escaped.
    foreach (glob($root . '/templates/documents/*.twig') as $template) {
        $twig = (string)file_get_contents($template);
        check(!str_contains($twig, '|raw') && !str_contains($twig, 'autoescape false'), basename($template) . ' has no raw output');
        preg_match_all('/\{\{(.*?)\}\}/s', $twig, $outputs);
        foreach ($outputs[1] as $expression) {
            $expression = trim($expression);
            $safe = preg_match('/\|(text|attr|xlt)\b[^|]*$|\|(text)\|nl2br$/', $expression) === 1
                || preg_match("/^'[^']*'$/", $expression) === 1
                || preg_match('/\? \S+\|text : \'-\'$/', $expression) === 1
                || preg_match("/\\? '[^']*' : '[^']*'$/", $expression) === 1;
            check($safe, basename($template) . ' escapes {{ ' . $expression . ' }}');
        }
    }

    // Error texts (spec "Errors").
    $catalogue = SettingsCatalogue::fromFeatureArrays([]);
    $e500 = DocumentMessages::describe(new DocumentException('search', '/DocumentReference', 500), $catalogue, '2026-12-08 10:00:00');
    check(str_contains($e500['detail'], 'ITI-67 GET /DocumentReference') && str_contains($e500['detail'], '2026-12-08 10:00:00'), '5xx names the request and the time');
    $e404 = DocumentMessages::describe(new DocumentException('retrieve', '/documents/{id}', 404), $catalogue, 'now');
    check($e404['detail'] === 'Document not found in the repository.', '404 on retrieve: not found');
    $issues = [['severity' => 'error', 'code' => 'invalid', 'diagnostics' => 'd', 'expression' => 'e']];
    $e400 = DocumentMessages::describe(new DocumentException('search', '/DocumentReference', 400, $issues), $catalogue, 'now');
    check($e400['issues'] === $issues && $e400['http_status'] === 400, '400 keeps the OperationOutcome issues');
    $e401 = DocumentMessages::describe(new DocumentException('search', '/DocumentReference', 401), $catalogue, 'now');
    check(str_contains($e401['detail'], 'client_id'), '401 points at the credentials');
    $timeout = DocumentMessages::describe(new DorClientException('read_timeout', 'request', '/documents/{id}', ['read_timeout']), $catalogue, 'now');
    check(str_contains($timeout['detail'], '/documents/{id}'), 'timeout names the path');
}
