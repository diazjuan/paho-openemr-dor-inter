<?php

/**
 * Feature 01-base home cards. The three clinical cards point at a placeholder
 * page until their features replace them: a later feature returns a card with
 * the same id from its own home.php, and the later definition wins.
 *
 * Card fields: id, order, title, description, button, icon (name of a symbol
 * in templates/core/icons.html.twig), style (primary | success | secondary),
 * url (relative to public/), acl ([section, value]). Texts are English
 * sources for xl().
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
            'url' => 'placeholder.php?card=mpi-search', 'acl' => ['patients', 'demo'],
        ],
        [
            'id' => 'network-documents', 'order' => 20, 'icon' => 'docs-network', 'style' => 'primary',
            'title' => 'Network documents',
            'description' => 'View the patient documents published in the national network (IPS, laboratory) and attach them to the chart.',
            'button' => 'View documents',
            'url' => 'placeholder.php?card=network-documents', 'acl' => ['patients', 'med'],
        ],
        [
            'id' => 'publish-ips', 'order' => 30, 'icon' => 'publish', 'style' => 'success',
            'title' => 'Publish IPS',
            'description' => 'Review the patient summary after the visit and publish it to the IPS repository.',
            'button' => 'Publish IPS',
            'url' => 'placeholder.php?card=publish-ips', 'acl' => ['patients', 'med'],
        ],
        [
            'id' => 'settings', 'order' => 90, 'icon' => 'settings', 'style' => 'secondary',
            'title' => 'Configuration',
            'description' => 'Server, credentials, facility and identifiers of this instance. Test the connection.',
            'button' => 'Configure',
            'url' => 'settings/index.php', 'acl' => ['admin', 'super'],
        ],
    ],
];
