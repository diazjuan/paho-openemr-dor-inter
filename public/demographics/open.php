<?php

/**
 * "Abrir" with demographics compare (spec F2 step 4, D1). Requires
 * patients/demo. POST only, CSRF verified on every step.
 *
 * POST step=compare, pid, mpi_id: reads {fhir}/Patient/{mpi_id}, compares it
 *      with the chart and either opens the chart or shows the differences.
 *      With setting demographics_compare off the chart opens at once.
 * POST step=update, pid, mpi_id, fields[]: reads the MPI again and writes only
 *      the checked fields that still differ, then opens the chart.
 * Both steps add the new network documents notice of 09-attach (D2); the
 * chart then waits for a click instead of opening by itself.
 * "Abrir sin actualizar" is a button on the panel that opens the chart with
 * no request to this endpoint, so it cannot change anything.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Demographics\DemographicsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Documents\NewDocumentsNotice;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'demo');
$page->requirePostCsrf();

$pid = (int)($_POST['pid'] ?? 0);
$mpiId = is_string($_POST['mpi_id'] ?? null) ? trim($_POST['mpi_id']) : '';
$step = $_POST['step'] ?? '';
if ($step === 'compare') {
    $vars = DemographicsPage::open($page, $pid, $mpiId);
    // 09-attach (D2): the compare step starts a new care and checks the network documents.
    $vars['new_documents'] = $vars['state'] === 'error' ? null : NewDocumentsNotice::forOpen($page, $pid, true);
    $page->render('@paio_dor/demographics/open.html.twig', $vars);
    exit;
}
if ($step === 'update') {
    $posted = $_POST['fields'] ?? [];
    $checked = is_array($posted) ? array_values(array_filter($posted, 'is_string')) : [];
    $vars = DemographicsPage::update($page, $pid, $mpiId, $checked);
    $vars['new_documents'] = $vars['state'] === 'error' ? null : NewDocumentsNotice::forOpen($page, $pid, false);
    $page->render('@paio_dor/demographics/open.html.twig', $vars);
    exit;
}
http_response_code(400);
$page->render('@paio_dor/core/message.html.twig', ['title' => xl('Invalid request'), 'message' => xl('Unknown step.')]);
