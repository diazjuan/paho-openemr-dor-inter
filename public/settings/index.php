<?php

/**
 * Configuración page. Requires admin/super (spec "Security").
 *
 * GET: shows the form; ?saved=1 shows the saved notice; ?restored=<group>
 *      shows the restore notice.
 * POST: settings[<key>] values (settings[<key>][] for a multiselect),
 *       clear_secret[] keys, csrf_token_form.
 *       Valid: stores and redirects to ?saved=1. Invalid: shows the form
 *       again with the errors, nothing stored.
 * POST with restore_group=<group id>: puts that group back to the guide
 *       defaults (other submitted values are ignored), writes an audit row
 *       and redirects to ?restored=<group id>. Unknown group: HTTP 400.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Settings\SettingsPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('admin', 'super');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $page->requirePostCsrf();
    $restoreGroup = $_POST['restore_group'] ?? null;
    if (is_string($restoreGroup) && $restoreGroup !== '') {
        if (!SettingsPage::handleRestore($page, $restoreGroup)) {
            http_response_code(400);
            $page->render('@paio_dor/settings/index.html.twig', SettingsPage::vars($page));
            exit;
        }
        header('Location: ' . $page->url('settings/index.php?restored=' . rawurlencode($restoreGroup)), true, 303);
        exit;
    }
    $result = SettingsPage::handlePost($page, $_POST);
    if ($result['errors'] === []) {
        header('Location: ' . $page->url('settings/index.php?saved=1'), true, 303);
        exit;
    }
    $page->render('@paio_dor/settings/index.html.twig', SettingsPage::vars($page, $result['errors'], $result['submitted']));
    exit;
}

$page->render('@paio_dor/settings/index.html.twig', SettingsPage::vars(
    $page,
    [],
    [],
    isset($_GET['saved']),
    is_string($_GET['restored'] ?? null) ? $_GET['restored'] : ''
));
