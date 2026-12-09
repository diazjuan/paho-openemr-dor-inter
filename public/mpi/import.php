<?php

/**
 * "Importar" (spec F2 step 3). Requires patients/demo. POST only, CSRF verified.
 *
 * POST step=confirm, mpi_id: reads {fhir}/Patient/{mpi_id} and shows the data
 *      that will be created, or "Abrir" when the chart already exists.
 * POST step=import, mpi_id: reads the patient again from the MPI (posted
 *      demographics are never trusted), creates the chart through
 *      PatientService plus the paio_dor_patient_link row, audits, and opens
 *      the chart. When the chart already exists it only opens it.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Mpi\MpiPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'demo');
$page->requirePostCsrf();

$mpiId = is_string($_POST['mpi_id'] ?? null) ? trim($_POST['mpi_id']) : '';
$step = $_POST['step'] ?? '';
if ($step === 'confirm') {
    $page->render('@paio_dor/mpi/import.html.twig', MpiPage::confirm($page, $mpiId));
    exit;
}
if ($step === 'import') {
    $page->render('@paio_dor/mpi/imported.html.twig', MpiPage::import($page, $mpiId));
    exit;
}
http_response_code(400);
$page->render('@paio_dor/core/message.html.twig', ['title' => xl('Invalid request'), 'message' => xl('Unknown step.')]);
