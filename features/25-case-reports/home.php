<?php

/**
 * Feature 25-case-reports home card: case notification (Track 3) and
 * oncology document for the national cancer registry (Track 2).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'cards' => [
        [
            'id' => 'case-reports', 'order' => 35, 'icon' => 'publish', 'style' => 'success',
            'title' => 'Notify case or cancer',
            'description' => 'Send an epidemiological case notification or a cancer case to the national registry.',
            'button' => 'Notify',
            'url' => 'reports/index.php', 'acl' => ['patients', 'med'],
        ],
    ],
];
