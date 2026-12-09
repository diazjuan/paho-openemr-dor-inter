<?php

/**
 * Inicio: the page the "PAIO Interoperabilidad DOR" menu entry opens.
 *
 * GET only. Requires patients/demo. The status badge is filled by
 * assets/js/home.js from connection_status.php.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

$sessionAllowWrite = true;
require_once __DIR__ . '/_bootstrap.php';

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Audit\AuditService;
use OpenEMR\Modules\PahoOpenemrDorInter\Home\HomePage;

/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'demo');
AuditService::purgeExpired((int)$page->services()->settings()->get('audit_retention_days'));
$page->render('@paio_dor/home/index.html.twig', HomePage::vars($page));
