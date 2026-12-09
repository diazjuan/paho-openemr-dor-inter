<?php

/**
 * Stand-in page for home cards whose feature is not built yet.
 *
 * GET: card (id of a home card). Requires the ACL declared by that card.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

require_once __DIR__ . '/_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Home\HomeCards;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$cardId = isset($_GET['card']) && is_string($_GET['card']) ? $_GET['card'] : '';
$cards = HomeCards::fromFeatureArrays($page->services()->registry()->loadArrays(FeatureRegistry::FILE_HOME))->all();
$card = $cards[$cardId] ?? null;
if ($card === null) {
    $page->requireAcl('patients', 'demo');
    http_response_code(404);
    $page->render('@paio_dor/core/message.html.twig', [
        'title' => xl('Page not found'),
        'message' => xl('The requested page does not exist.'),
    ]);
    exit;
}
$page->requireAcl($card['acl'][0], $card['acl'][1]);
$page->render('@paio_dor/core/placeholder.html.twig', [
    'title' => xl($card['title']),
    'description' => xl($card['description']),
    'icon' => $card['icon'],
]);
