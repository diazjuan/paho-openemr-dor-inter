<?php

/**
 * Common start of every module page and endpoint under public/.
 *
 * Usage, at the top level of an endpoint (not inside a function, because
 * globals.php must run in the global scope):
 *
 *   $sessionAllowWrite = true;   // only when the page stores the platform token
 *   require_once __DIR__ . '/_bootstrap.php';          // from public/
 *   require_once __DIR__ . '/../_bootstrap.php';       // from public/<feature>/
 *
 * Afterwards $page (Core\Web\Page) is ready. Stops with a message when the
 * module is not enabled. Applies new or changed feature SQL and translation
 * files (ModuleInstaller::ensureCurrent) before the page runs.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

require_once __DIR__ . '/../../../../globals.php';

use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Core\ModulesClassLoader;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Install\ModuleInstaller;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleServices;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;

$paioDorModule = sqlQuery('SELECT mod_active FROM modules WHERE mod_directory = ?', [basename(dirname(__DIR__))]);
if ((int)($paioDorModule['mod_active'] ?? 0) !== 1) {
    http_response_code(404);
    echo xlt('This module is not enabled.');
    exit;
}

// The loader registers the namespace when the module is enabled; this keeps
// the page working if it is reached before the module bootstrap ran.
(new ModulesClassLoader($GLOBALS['fileroot']))->registerNamespaceIfNotExists(
    'OpenEMR\\Modules\\PahoOpenemrDorInter\\',
    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'src'
);

$page = new Page(
    SessionWrapperFactory::getInstance()->getActiveSession(),
    new ModuleServices(SessionWrapperFactory::getInstance()->getActiveSession())
);
ModuleInstaller::ensureCurrent($page->services()->registry());
// Feature 07-atc: code_types.ct_active follows setting atc_code_type_enabled.
\OpenEMR\Modules\PahoOpenemrDorInter\Atc\AtcCodeCatalogue::syncFromSettings($page->services()->settings());
