<?php

/**
 * Builds the template variables of Inicio (spec "Screens": title with
 * country and facility, status badge, cards, "Últimas publicaciones").
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Home;

use OpenEMR\Modules\PahoOpenemrDorInter\Core\Feature\FeatureRegistry;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\ModuleInfo;
use OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page;
use OpenEMR\Modules\PahoOpenemrDorInter\Institution\InstitutionIdentity;

final class HomePage
{
    /** Rows shown in "Últimas publicaciones". */
    public const PUBLICATIONS_LIMIT = 10;

    /**
     * @param Page $page Current page.
     * @return array Template variables for @paio_dor/home/index.html.twig.
     * @throws \LogicException When a feature declares an invalid card.
     */
    public static function vars(Page $page): array
    {
        $settings = $page->services()->settings();
        $home = HomeCards::fromFeatureArrays($page->services()->registry()->loadArrays(FeatureRegistry::FILE_HOME));
        $cards = [];
        foreach ($home->visible([$page, 'allowed']) as $card) {
            $cards[] = [
                'id' => $card['id'],
                'title' => xl($card['title']),
                'description' => xl($card['description']),
                'button' => xl($card['button']),
                'icon' => $card['icon'],
                'style' => $card['style'],
                'url' => $page->url($card['url']),
            ];
        }
        return [
            'country' => (string)$settings->get('country_label'),
            'facility' => InstitutionIdentity::facilityName($settings),
            'cards' => $cards,
            'publications' => self::publications($home, $page),
            'status_url' => $page->url('connection_status.php'),
        ];
    }

    /**
     * @return list<array> Rows from the declared source, empty when none or on error.
     */
    private static function publications(HomeCards $home, Page $page): array
    {
        $class = $home->publicationsSource();
        if ($class === null) {
            return [];
        }
        try {
            if (!class_exists($class) || !is_subclass_of($class, RecentPublicationsSource::class)) {
                throw new \LogicException('Not a RecentPublicationsSource: ' . $class);
            }
            $rows = (new $class())->latest(self::PUBLICATIONS_LIMIT);
            foreach ($rows as &$row) {
                $row['url'] = ($row['url'] ?? '') !== '' ? $page->url((string)$row['url']) : '';
            }
            return $rows;
        } catch (\Throwable $e) {
            error_log(ModuleInfo::LOG_PREFIX . 'Recent publications unavailable: ' . $e->getMessage());
            return [];
        }
    }
}
