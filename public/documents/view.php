<?php

/**
 * "Ver documento" (spec F3 step 3). Requires patients/med.
 *
 * GET: pid, document_id. Runs ITI-68 for a document that was listed for this
 * chart and shows Composition sections, entries, DiagnosticReport results,
 * the PDF inline and unknown resources as raw JSON. Read only.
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

$pid = max(0, (int)($_GET['pid'] ?? 0));
$documentId = is_string($_GET['document_id'] ?? null) ? $_GET['document_id'] : '';
$page->render('@paio_dor/documents/view.html.twig', DocumentsPage::view($page, $pid, $documentId));
