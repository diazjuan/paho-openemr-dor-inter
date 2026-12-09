<?php

/**
 * "Probar conexión" endpoint. Always requests a new token with the saved
 * credentials, then runs GET {fhir}/Patient?_count=1 (spec F1).
 *
 * POST: csrf_token_form. Requires admin/super.
 * Response 200: {"ok", "title", "detail", "badge", "http_status", "issues": [{severity, code, diagnostics, expression}]}.
 * Response 403: {"ok": false, "message"} on a bad token or missing ACL.
 * Writes one audit row (connection_test) with the outcome, never the token.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;

/** @var Page $page */
$page->requirePostCsrf(true);
$page->requireAcl('admin', 'super', true);

$result = $page->services()->connectionTester()->run(true);
$text = ConnectionMessages::describe($result, $page->services()->settings()->catalogue());
AuditService::record(
    'connection_test',
    $result['ok'] ? AuditService::OUTCOME_OK : AuditService::OUTCOME_ERROR,
    $page->userId(),
    null,
    null,
    $result['ok']
        ? 'OK ' . $result['latency_ms'] . ' ms'
        : $result['step'] . ' ' . $result['kind'] . ' HTTP ' . $result['http_status']
);
Page::json(200, $text);
