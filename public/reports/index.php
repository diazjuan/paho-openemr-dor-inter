<?php

/**
 * Notificar caso o cáncer (issue 25). Requires patients/med (spec "Security").
 *
 * GET:  ?q=<text> searches patients; ?pid=<pid> selects one (default: the patient open in OpenEMR);
 *       kind=ECR|ONCO, problem=<lists.id> and the form fields rebuild the preview;
 *       publication=<id> shows the result of one send.
 * POST: csrf_token_form and
 *       action=validate  runs the remote $validate and shows the page;
 *       action=send      sends the document (ITI-65) and redirects (303) with the result.
 * Unknown action: 400.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Reports\ReportPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'med');

$template = '@paio_dor/reports/index.html.twig';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    $request = $_GET;
    if (!isset($request['pid']) && !isset($request['q'])) {
        $request['pid'] = (int)($_SESSION['pid'] ?? 0);
    }
    $page->render($template, ReportPage::vars($page, $request));
    exit;
}

$page->requirePostCsrf();
$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
try {
    if ($action === ReportPage::ACTION_SEND) {
        header('Location: ' . $page->url(ReportPage::send($page, $_POST)), true, 303);
        exit;
    }
    if ($action === ReportPage::ACTION_VALIDATE) {
        $page->render($template, ReportPage::vars($page, $_POST, true));
        exit;
    }
} catch (\InvalidArgumentException $e) {
    error_log('[PAIO DOR] Report request refused: ' . $e->getMessage());
}
http_response_code(400);
$page->render($template, ['error' => 'Invalid request.'] + ReportPage::vars($page, $_POST));
