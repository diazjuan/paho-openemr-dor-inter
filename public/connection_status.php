<?php

/**
 * JSON status for the Inicio badge: runs the "Probar conexión" check while
 * reusing a valid token (spec F1: the home badge uses the same check).
 *
 * POST: csrf_token_form. Requires patients/demo.
 * Response 200: {"ok": bool, "badge": string, "title": string, "detail": string}.
 * Response 403: {"ok": false, "message": string} on a bad token or missing ACL.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Http\ConnectionMessages;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;

/** @var Page $page */
$page->requirePostCsrf(true);
$page->requireAcl('patients', 'demo', true);

$result = $page->services()->connectionTester()->run(false);
$text = ConnectionMessages::describe($result, $page->services()->settings()->catalogue());
Page::json(200, [
    'ok' => $text['ok'],
    'badge' => $text['badge'],
    'title' => $text['title'],
    'detail' => $text['detail'],
]);
