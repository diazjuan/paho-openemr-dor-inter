<?php

/**
 * Feature 10-ips home card: Publicar IPS now opens the preview screen
 * (replaces the 01-base placeholder card with the same id).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'cards' => [
        [
            'id' => 'publish-ips', 'order' => 30, 'icon' => 'publish', 'style' => 'success',
            'title' => 'Publish IPS',
            'description' => 'Review the patient summary after the visit and publish it to the IPS repository.',
            'button' => 'Publish IPS',
            'url' => 'ips/index.php', 'acl' => ['patients', 'med'],
        ],
    ],
];
