<?php

/**
 * Event subscriptions of the module. Integration with OpenEMR happens only
 * here, through core events; no core file is changed (spec "Constraints").
 *
 * - MenuEvent: one entry under the main Modules menu (child of "modimg"),
 *   labelled from the menu_label setting, opening Inicio.
 * - GlobalsInitializedEvent: a "PAIO Interoperabilidad DOR" section in
 *   Administration > Globals listing the non-secret settings, so they are
 *   visible with the other site settings. client_secret is left out on
 *   purpose: that screen would store it with encryptForDatabase(), which
 *   does not always encrypt, and could show it back.
 *
 * Every listener catches its own errors: a module failure must never break
 * the OpenEMR menu or the Globals screen.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter;

use OpenEMR\Events\Globals\GlobalsInitializedEvent;
use OpenEMR\Menu\MenuEvent;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleServices;
use OpenEMR\Services\Globals\GlobalSetting;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

class Bootstrap
{
    /** menu_id of the core "Modules" menu (interface/main/tabs/menu/menus/standard.json). */
    public const MODULES_MENU_ID = 'modimg';

    /** menu_id of our entry; unique among menu items. */
    public const MENU_ID = 'paio_dor_home';

    /** Clinicians reach Inicio; each page checks its own ACL again. */
    public const MENU_ACL = ['patients', 'demo'];

    private EventDispatcherInterface $eventDispatcher;

    public function __construct(EventDispatcherInterface $eventDispatcher)
    {
        $this->eventDispatcher = $eventDispatcher;
    }

    public function subscribeToEvents(): void
    {
        $this->eventDispatcher->addListener(MenuEvent::MENU_UPDATE, [$this, 'addMenuItem']);
        $this->eventDispatcher->addListener(GlobalsInitializedEvent::EVENT_HANDLE, [$this, 'addGlobalsSection']);
    }

    /**
     * Add the module entry under Modules.
     *
     * @param MenuEvent $event Core menu event.
     * @return MenuEvent The same event, menu updated when the Modules menu exists.
     */
    public function addMenuItem(MenuEvent $event): MenuEvent
    {
        try {
            $label = (string)(new ModuleServices())->settings()->get('menu_label');
            $item = new \stdClass();
            $item->requirement = 0;
            $item->target = 'mod';
            $item->menu_id = self::MENU_ID;
            $item->label = xl($label);
            $item->url = '/interface/modules/custom_modules/' . ModuleInfo::directoryName() . '/public/index.php';
            $item->children = [];
            $item->acl_req = self::MENU_ACL;
            $item->global_req = [];

            $menu = $event->getMenu();
            foreach ($menu as $parent) {
                if (($parent->menu_id ?? '') === self::MODULES_MENU_ID) {
                    $parent->children[] = $item;
                    break;
                }
            }
            $event->setMenu($menu);
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'Failed to add the menu item: ' . $e->getMessage());
        }
        return $event;
    }

    /**
     * Add the settings section to Administration > Globals.
     *
     * @param GlobalsInitializedEvent $event Core globals event.
     */
    public function addGlobalsSection(GlobalsInitializedEvent $event): void
    {
        try {
            $catalogue = (new ModuleServices())->settings()->catalogue();
            $service = $event->getGlobalsService();
            $section = 'PAIO Interoperabilidad DOR';
            $service->createSection($section);
            foreach ($catalogue->settings() as $key => $definition) {
                if ($definition['type'] === 'secret') {
                    continue;
                }
                $service->appendToSection($section, ModuleInfo::GLOBAL_PREFIX . $key, self::globalSetting($definition));
            }
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'Failed to add the Globals section: ' . $e->getMessage());
        }
    }

    private static function globalSetting(array $definition): GlobalSetting
    {
        $type = match ($definition['type']) {
            'bool' => GlobalSetting::DATA_TYPE_BOOL,
            'int' => GlobalSetting::DATA_TYPE_NUMBER,
            'select' => array_map(static fn($label): string => xl((string)$label), $definition['options']),
            default => GlobalSetting::DATA_TYPE_TEXT,
        };
        $default = $definition['type'] === 'bool' ? ($definition['default'] ? '1' : '0') : (string)$definition['default'];
        $help = $definition['help'] !== '' ? xl($definition['help']) . ' ' : '';
        // Issue 21: a hidden setting is changed only here, so say so instead of pointing to the module page.
        $where = $definition['hidden']
            ? xl('Not shown on the module Configuration page. Change it here only when needed.')
            : xl('Validated in PAIO Interoperabilidad DOR > Configuration.');
        return new GlobalSetting(xl($definition['label']), $type, $default, $help . $where);
    }
}
