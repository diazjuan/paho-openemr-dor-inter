<?php

/**
 * Profesionales page. Requires admin/super (spec "Security").
 *
 * GET: lists authorized active users with their practitioner profile;
 *      ?saved=<users.id> marks the row just saved.
 * POST: user_id, id_type, id_value, specialty_code, second_surname,
 *       csrf_token_form. Valid: stores, audits, redirects to ?saved=<id>.
 *       Invalid: shows the page again with the row errors, nothing stored.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Practitioner\PractitionersPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('admin', 'super');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $page->requirePostCsrf();
    $result = PractitionersPage::handlePost($page, $_POST);
    if ($result['errors'] === []) {
        $userId = (int)$result['user_id'];
        header('Location: ' . $page->url(PractitionersPage::PATH . '?saved=' . $userId . '#row-' . $userId), true, 303);
        exit;
    }
    $page->render('@paio_dor/practitioner/index.html.twig', PractitionersPage::vars($page, $result));
    exit;
}

$page->render('@paio_dor/practitioner/index.html.twig', PractitionersPage::vars($page, [], (int)($_GET['saved'] ?? 0)));
