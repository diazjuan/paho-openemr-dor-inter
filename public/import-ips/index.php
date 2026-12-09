<?php

/**
 * "Importar elementos del IPS" (spec F3 step 5, D5). Requires patients/med.
 *
 * GET:  pid, document_id. Retrieves the IPS (ITI-68) and lists its problems,
 *       allergies and medications by section, marked "Ya existe" or
 *       "Ya importado". Creates nothing.
 * POST: csrf_token_form, pid, document_id, items[] (resource ids ticked by
 *       the clinician). Retrieves the document again, creates one chart row
 *       per selected item, records it in paio_dor_import_item and the audit
 *       table, then shows the review again with the result.
 *
 * Refused, with nothing created, when the setting ips_item_import is off, the
 * document is not an IPS listed for this chart, or its patient identifier is
 * not the chart's.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ImportIpsPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'med');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $page->requirePostCsrf();
    $pid = max(0, (int)($_POST['pid'] ?? 0));
    $documentId = is_string($_POST['document_id'] ?? null) ? $_POST['document_id'] : '';
    $selected = is_array($_POST['items'] ?? null) ? array_values($_POST['items']) : [];
    $session = SessionWrapperFactory::getInstance()->getActiveSession();
    $actor = [
        'user_id' => $page->userId(),
        'username' => (string)$session->get('authUser', ''),
        'groupname' => (string)$session->get('authProvider', ''),
    ];
    $page->render('@paio_dor/import-ips/review.html.twig', ImportIpsPage::confirm($page, $pid, $documentId, $selected, $actor));
    exit;
}

$pid = max(0, (int)($_GET['pid'] ?? 0));
$documentId = is_string($_GET['document_id'] ?? null) ? $_GET['document_id'] : '';
$page->render('@paio_dor/import-ips/review.html.twig', ImportIpsPage::review($page, $pid, $documentId));
