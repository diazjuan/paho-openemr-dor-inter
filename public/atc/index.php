<?php

/**
 * Mapeo ATC: drug name to ATC code table (issue 07, D9). Requires admin/super
 * (spec "Security").
 *
 * GET:  ?q=<filter> narrows the list; ?edit=<id> loads a row into the form;
 *       ?done=saved|deleted shows the notice after a change.
 * POST: csrf_token_form, action=save (id optional, drug_name, atc_code,
 *       atc_display) or action=delete (id). Success redirects (303) to
 *       ?done=...; a rejected input shows the page again with the message
 *       and the submitted values, nothing stored.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcMapPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('admin', 'super');

$filter = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$template = '@paio_dor/atc/index.html.twig';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $page->requirePostCsrf();
    $result = AtcMapPage::handlePost($page, $_POST);
    if ($result['done'] !== null) {
        header('Location: ' . $page->url('atc/index.php?done=' . urlencode($result['done'])), true, 303);
        exit;
    }
    http_response_code(422);
    $page->render($template, AtcMapPage::vars($page, $filter, 0, null, $result['error'], $result['form']));
    exit;
}

$done = is_string($_GET['done'] ?? null) ? $_GET['done'] : null;
$editId = (int)($_GET['edit'] ?? 0);
$page->render($template, AtcMapPage::vars($page, $filter, $editId, $done, null, []));
