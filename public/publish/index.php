<?php

/**
 * Publicar and Verificar (issue 11, F5 steps 5 and 6). Requires patients/med
 * (spec "Security"); POST only, CSRF checked.
 *
 * POST: csrf_token_form, pid and
 *       action=publish, author, submit_key  rebuilds the IPS, sends ITI-65, stores the attempt and
 *                                           redirects (303) to ips/index.php with the result;
 *       action=verify, publication          runs ITI-67 and ITI-68 for that attempt and shows the
 *                                           Publicar IPS page with the checks.
 * Any other method: 405. Unknown action or missing patient: 400.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'med');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
$page->requirePostCsrf();

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$pid = (int)($_POST['pid'] ?? 0);
$authorId = (int)($_POST['author'] ?? 0);
$template = '@paio_dor/ips/index.html.twig';

try {
    if ($action === PublishPage::ACTION_PUBLISH) {
        header('Location: ' . $page->url(PublishPage::publish($page, $_POST)), true, 303);
        exit;
    }
    if ($action === PublishPage::ACTION_VERIFY) {
        $verification = PublishPage::verify($page, $_POST);
        $publicationId = (int)($_POST['publication'] ?? 0);
        $page->render($template, PublishPage::vars($page, $pid, $publicationId, '', $verification)
            + IpsPage::vars($page, $pid, '', $authorId, false, null, null));
        exit;
    }
} catch (\InvalidArgumentException $e) {
    error_log('[PAIO DOR] Publish request refused: ' . $e->getMessage());
}
http_response_code(400);
$page->render($template, IpsPage::vars($page, $pid, '', $authorId, false, null, 'Invalid request.') + PublishPage::vars($page, $pid, 0));
