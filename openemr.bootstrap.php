<?php

/**
 * Module entry point, loaded by OpenEMR on every request while the module is
 * enabled. Registers the namespace and the event listeners. Changes no core
 * file or core table schema.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter;

use OpenEMR\Core\ModulesClassLoader;

/**
 * @global ModulesClassLoader $classLoader Injected by the OpenEMR module loader.
 */
$classLoader->registerNamespaceIfNotExists(
    'OpenEMR\\Modules\\PahoOpenemrDorInter\\',
    __DIR__ . DIRECTORY_SEPARATOR . 'src'
);

/**
 * @global \Symfony\Component\EventDispatcher\EventDispatcher $eventDispatcher
 *         Injected by the OpenEMR module loader.
 */
$bootstrap = new Bootstrap($eventDispatcher);
$bootstrap->subscribeToEvents();
