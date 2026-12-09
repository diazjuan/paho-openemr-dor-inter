<?php

/**
 * "Documentos en la red" (spec F3 steps 1 and 2). Requires patients/med.
 *
 * GET:  patient selector; ?pid= preselects a chart.
 * POST: csrf_token_form, pid. Runs ITI-67 for the national identifier of the
 *       chart and lists type, date, issuing organization and status. Each
 *       listed document is recorded in paio_dor_document_seen.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Documents\DocumentsPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'med');

$run = false;
$pid = (int)($_GET['pid'] ?? 0);
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $page->requirePostCsrf();
    $run = true;
    $pid = (int)($_POST['pid'] ?? 0);
}
$page->render('@paio_dor/documents/index.html.twig', DocumentsPage::index($page, max(0, $pid), $run));
