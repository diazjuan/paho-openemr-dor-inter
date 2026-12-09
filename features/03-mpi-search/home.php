<?php

/**
 * Feature 03-mpi-search home card: replaces the 01-base placeholder card
 * "mpi-search" with the real MPI search page. Texts reuse the 01-base sources.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'cards' => [
        [
            'id' => 'mpi-search', 'order' => 10, 'icon' => 'search-user', 'style' => 'primary',
            'title' => 'Search patient (MPI)',
            'description' => 'Search by cédula or by name and birth date. Import the patient into PAIO.',
            'button' => 'Search patient',
            'url' => 'mpi/search.php', 'acl' => ['patients', 'demo'],
        ],
    ],
];
