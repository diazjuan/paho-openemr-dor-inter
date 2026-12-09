<?php

/**
 * Feature 08-documents home card: replaces the 01-base placeholder card
 * "network-documents" with the real page. Texts reuse the 01-base sources.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'cards' => [
        [
            'id' => 'network-documents', 'order' => 20, 'icon' => 'docs-network', 'style' => 'primary',
            'title' => 'Network documents',
            'description' => 'View the patient documents published in the national network (IPS, laboratory) and attach them to the chart.',
            'button' => 'View documents',
            'url' => 'documents/index.php', 'acl' => ['patients', 'med'],
        ],
    ],
];
