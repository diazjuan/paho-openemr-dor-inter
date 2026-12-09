<?php

/**
 * Feature 20-national-id settings (issue 20, D14).
 *
 * The cédula stays in patient_data.ss, shown as "National ID"
 * ("Identificación nacional") in Demographics, and is copied into pubpid
 * (External ID). This file re-declares patient_cedula_field from 02-settings
 * only to rename its ss option; key, default and the other options are kept.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'patient_cedula_field', 'group' => 'patient', 'order' => 30, 'type' => 'select', 'required' => true,
            'label' => 'OpenEMR field holding the cédula', 'default' => 'ss',
            'help' => 'Where the module reads and writes the national identifier of a patient. "Module table only" leaves the OpenEMR demographics untouched.',
            'options' => ['ss' => 'National ID (ss)', 'pubpid' => 'External ID field (pubpid)', 'module' => 'Module table only']],
        ['key' => 'patient_cedula_copy_pubpid', 'group' => 'patient', 'order' => 32, 'type' => 'bool',
            'label' => 'Also copy the cédula into External ID', 'default' => true,
            'help' => 'Importar and "Actualizar datos" also write the cédula into External ID (pubpid), and a chart is also found by it. Applies when the cédula field is National ID (ss).'],
        ['key' => 'national_id_label', 'group' => 'patient', 'order' => 34, 'type' => 'text', 'max_length' => 64,
            'label' => 'Demographics label of the ss field', 'default' => 'National ID',
            'help' => 'Title of the ss field in Demographics and of its Patient Finder column. "National ID" shows as "Identificación nacional" in Spanish. Applied on install, enable and save while the title is still the OpenEMR default ("S.S.", "SSN") or the last value set here; a title changed in the Admin menu is kept. Empty changes nothing.'],
    ],
];
