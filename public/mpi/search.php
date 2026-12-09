<?php

/**
 * "Buscar paciente (MPI)" page (spec F2 steps 1 and 2). Requires patients/demo.
 *
 * GET: empty search form.
 * POST: csrf_token_form, action (search or match), cedula, given, family,
 *       birth_date (dd/mm/yyyy), gender, province, phone, email.
 *       action=search: GET {fhir}/Patient with identifier={system}|{value}
 *       when a cédula is typed, otherwise the filled fields (AND).
 *       action=match: POST {fhir}/$match with a Parameters body.
 *       Fewer fields than setting mpi_min_fields and no cédula: message, no
 *       request. Results show "Importar" or "Abrir". POST keeps the patient
 *       data out of the URL and the web server log.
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

$post = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $page->requirePostCsrf();
    $post = $_POST;
}
$page->render('@paio_dor/mpi/search.html.twig', MpiPage::search($page, $post));
