<?php

/**
 * "Adjuntar a la historia" (spec F3 step 4, D2, D3b). Requires patients/med.
 *
 * POST only: csrf_token_form, pid, document_id, request (auto or summary).
 * Runs ITI-68 for a document listed for this chart and saves its PDF, or a
 * generated summary, to the patient's OpenEMR Documents in the category of
 * setting documents_category. A second attach of the same document and kind
 * is refused and shows who attached it and when.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\AttachPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'med');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    $page->render('@paio_dor/core/message.html.twig', ['title' => xl('Invalid request'), 'message' => xl('Use the Attach to the chart button.')]);
    exit;
}
$page->requirePostCsrf();

$pid = max(0, (int)($_POST['pid'] ?? 0));
$documentId = is_string($_POST['document_id'] ?? null) ? $_POST['document_id'] : '';
$request = is_string($_POST['request'] ?? null) ? $_POST['request'] : '';
$page->render('@paio_dor/documents/attach.html.twig', AttachPage::attach($page, $pid, $documentId, $request));
