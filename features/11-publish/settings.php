<?php

/**
 * Feature 11-publish settings (D14). The publish path, sender (sourceId)
 * and organization identifiers already exist (01-base publish_path, 02-settings
 * source_id_*, org_identifier_*) and are reused as is.
 *
 * publish_docref_org exists because the guide example transaction sends no
 * author or custodian in the DocumentReference while the spec asks for the
 * Organization. The reference is by identifier, so no extra entry is sent;
 * a hospital can turn it off if the platform refuses it.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'publish_docref_org', 'group' => 'ips', 'order' => 150, 'type' => 'bool', 'default' => true,
            'label' => 'Organization as author and custodian of the DocumentReference',
            'help' => 'Sends author and custodian of the published DocumentReference as a reference by identifier to this facility (organization identifier system and value). Turn off to send them out, as in the guide example.'],
        ['key' => 'publish_history_rows', 'group' => 'ips', 'order' => 160, 'type' => 'int', 'required' => true,
            'min' => 1, 'max' => 100, 'default' => 20,
            'label' => 'Publications shown in the patient history',
            'help' => 'Number of most recent publication attempts listed under Publicar IPS for the selected patient.'],
    ],
];
