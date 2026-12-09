<?php

/**
 * Supplies the rows of the "Últimas publicaciones" table on Inicio.
 *
 * Feature 01-base ships no source, so the table shows its empty message. The
 * publishing feature declares its class in home.php under
 * 'recent_publications'. The class needs a constructor without arguments.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

namespace OpenEMR\Modules\PahoOpenemrDorInter\Home;

interface RecentPublicationsSource
{
    /**
     * @param int $limit Maximum rows, 1 to 50.
     * @return list<array{date: string, patient: string, identifier: string, document: string, status: string, ok: bool, url: string}>
     *         Display-ready values (already translated); url is relative to public/ or "".
     */
    public function latest(int $limit): array;
}
