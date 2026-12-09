<?php

/**
 * Feature 11-publish: fills the "Últimas publicaciones" table on Inicio
 * from paio_dor_publication. The Publicar IPS card stays the 10-ips one.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'recent_publications' => \OpenEMR\Modules\PahoOpenemrDorInter\Publish\RecentPublications::class,
];
