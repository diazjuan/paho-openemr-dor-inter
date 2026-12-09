<?php

/**
 * Feature 01-base settings: General, Connection and the identity labels shown
 * on Inicio. Defaults come from the national guide and its Postman collection
 * (spec "Configuration Catalogue", D13, D14). Labels and help are English
 * sources for xl(); Spanish lives in translations.es.php.
 *
 * Shape: see src/Core/Settings/SettingsCatalogue.php and docs/ARCHITECTURE.md.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'groups' => [
        ['id' => 'general', 'label' => 'General', 'order' => 10],
        ['id' => 'connection', 'label' => 'Connection', 'order' => 20,
            'description' => 'National platform entry point and credentials of this facility.'],
        ['id' => 'institution', 'label' => 'Institution', 'order' => 30,
            'description' => 'Identity of this facility.'],
    ],
    'settings' => [
        ['key' => 'menu_label', 'group' => 'general', 'order' => 10, 'type' => 'text', 'required' => true, 'max_length' => 60,
            'label' => 'Menu label', 'default' => 'PAIO Interoperabilidad DOR',
            'help' => 'Text of the entry in the main Modules menu. Reload the page to see a change.'],
        ['key' => 'audit_retention_days', 'group' => 'general', 'order' => 20, 'type' => 'int', 'required' => true, 'min' => 0, 'max' => 3650,
            'label' => 'Audit retention (days)', 'default' => 365,
            'help' => 'Audit rows older than this are deleted. 0 keeps every row.'],

        ['key' => 'base_url', 'group' => 'connection', 'order' => 10, 'type' => 'url', 'required' => true,
            'label' => 'Base URL', 'default' => 'https://169.58.127.30:5000',
            'help' => 'OpenHIM entry point of the test platform. Change it to the Gazelle proxy URL when it is assigned. No trailing slash.'],
        ['key' => 'token_path', 'group' => 'connection', 'order' => 20, 'type' => 'path', 'required' => true,
            'label' => 'Token path', 'default' => '/auth/token'],
        ['key' => 'fhir_path', 'group' => 'connection', 'order' => 30, 'type' => 'path', 'required' => true,
            'label' => 'MPI FHIR path', 'default' => '/fhir'],
        ['key' => 'publish_path', 'group' => 'connection', 'order' => 40, 'type' => 'path', 'required' => true,
            'label' => 'Publish path (ITI-65)', 'default' => '/transaction'],
        ['key' => 'search_path', 'group' => 'connection', 'order' => 50, 'type' => 'path', 'required' => true,
            'label' => 'Search path (ITI-67)', 'default' => '/DocumentReference'],
        ['key' => 'retrieve_path', 'group' => 'connection', 'order' => 60, 'type' => 'path', 'required' => true, 'contains' => '{id}',
            'label' => 'Retrieve path (ITI-68)', 'default' => '/documents/{id}',
            'help' => '{id} is replaced by the document id.'],
        ['key' => 'client_id', 'group' => 'connection', 'order' => 70, 'type' => 'text', 'max_length' => 128,
            'label' => 'client_id', 'default' => '',
            'help' => 'Given by the organizers to each facility.'],
        ['key' => 'client_secret', 'group' => 'connection', 'order' => 80, 'type' => 'secret',
            'label' => 'client_secret', 'default' => '',
            'help' => 'Stored encrypted. Leave blank to keep the current value.'],
        ['key' => 'verify_tls', 'group' => 'connection', 'order' => 90, 'type' => 'bool',
            'label' => 'Verify TLS certificate', 'default' => false,
            'help' => 'Off only for the test laboratory, whose certificate is not trusted. Turn it on in production.'],
        ['key' => 'connect_timeout', 'group' => 'connection', 'order' => 100, 'type' => 'int', 'required' => true, 'min' => 1, 'max' => 120,
            'label' => 'Connect timeout (seconds)', 'default' => 10],
        ['key' => 'read_timeout', 'group' => 'connection', 'order' => 110, 'type' => 'int', 'required' => true, 'min' => 1, 'max' => 600,
            'label' => 'Read timeout (seconds)', 'default' => 30],

        ['key' => 'country_label', 'group' => 'institution', 'order' => 10, 'type' => 'text', 'required' => true, 'max_length' => 80,
            'label' => 'Country label', 'default' => 'República Dominicana'],
        ['key' => 'facility_name', 'group' => 'institution', 'order' => 20, 'type' => 'text', 'required' => true, 'max_length' => 120,
            'label' => 'Facility name', 'default' => 'PAIO Hospital - Republica Dominicana'],
    ],
];
