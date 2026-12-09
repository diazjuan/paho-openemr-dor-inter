<?php

/**
 * Publicar IPS: preview, warnings, ATC picker, Validar and Ver JSON
 * (issue 10, F5 steps 1, 2 and 4). Requires patients/med (spec "Security").
 * Publicar posts to publish/index.php (issue 11), which redirects back here
 * with ?publication=<id> to show the result.
 *
 * Issue 14: every request may carry the PDF picker fields (pdf_form, pdf_attach, pdf_ids[]).
 * GET:  ?q=<text> searches patients; ?pid=<pid> selects one (default: the
 *       patient open in OpenEMR); ?author=<users.id> picks the author
 *       (default: logged-in user); ?done=atc_saved shows the notice.
 * POST: csrf_token_form, pid, author and
 *       action=validate               runs local and remote validation, shows the page;
 *       action=atc_map, drug_name, atc_code, atc_display
 *                                     saves the mapping and redirects (303) to the preview;
 *                                     a rejected code shows the page with the message (422).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

require_once __DIR__ . '/../_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsPage;
use OpenEMR\Modules\PahoOpenemrDorInter\Publish\PublishPage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'med');

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$input = $isPost ? $_POST : $_GET;
$pid = (int)($input['pid'] ?? ($isPost ? 0 : ($_SESSION['pid'] ?? 0)));
$authorId = (int)($input['author'] ?? 0);
$query = is_string($input['q'] ?? null) ? trim($input['q']) : '';
$template = '@paio_dor/ips/index.html.twig';
// Issue 11: Publicar form key, result of one attempt (?publication=) and the patient's history.
$publishNotice = is_string($_GET['pub_notice'] ?? null) ? $_GET['pub_notice'] : '';
$publishVars = PublishPage::vars($page, $pid, (int)($_GET['publication'] ?? 0), $publishNotice);

if ($isPost) {
    $page->requirePostCsrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if ($action === IpsPage::ACTION_ATC) {
        $error = IpsPage::saveAtc($page, $_POST);
        if ($error === null) {
            $back = 'ips/index.php?pid=' . $pid . '&author=' . $authorId . '&done=atc_saved';
            header('Location: ' . $page->url($back), true, 303);
            exit;
        }
        http_response_code(422);
        $page->render($template, $publishVars + IpsPage::vars($page, $pid, $query, $authorId, false, null, $error, $input));
        exit;
    }
    if ($action !== IpsPage::ACTION_VALIDATE) {
        http_response_code(400);
        $page->render($template, $publishVars + IpsPage::vars($page, $pid, $query, $authorId, false, null, 'Unknown action.', $input));
        exit;
    }
    $page->render($template, $publishVars + IpsPage::vars($page, $pid, $query, $authorId, true, null, null, $input));
    exit;
}

$done = is_string($_GET['done'] ?? null) ? $_GET['done'] : null;
$page->render($template, $publishVars + IpsPage::vars($page, $pid, $query, $authorId, false, $done, null, $input));
