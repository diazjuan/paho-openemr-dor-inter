<?php

/**
 * Feature 07-atc home card: Mapeo ATC, for administrators.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'cards' => [
        [
            'id' => 'atc-map', 'order' => 95, 'icon' => 'pill', 'style' => 'secondary',
            'title' => 'ATC mapping',
            'description' => 'Drug name to ATC code table for medications recorded without a code.',
            'button' => 'Open ATC mapping',
            'url' => 'atc/index.php', 'acl' => ['admin', 'super'],
        ],
    ],
];
