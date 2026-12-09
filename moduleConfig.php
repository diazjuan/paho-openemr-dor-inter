<?php

/**
 * Target of the gear icon in Manage Modules. The module has one settings
 * screen (Configuración), so this page only sends the administrator there.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

require_once __DIR__ . '/../../../globals.php';

use OpenEMR\Common\Acl\AclMain;

if (!AclMain::aclCheckCore('admin', 'super')) {
    echo xlt('Access Denied');
    exit;
}
header('Location: ' . $GLOBALS['webroot'] . '/interface/modules/custom_modules/' . basename(__DIR__) . '/public/settings/index.php', true, 302);
exit;
