<?php

/**
 * Feature 03-mpi-search settings.
 *
 * The patient identity settings this feature reads (patient_identifier_system,
 * patient_identifier_type, patient_cedula_field) are declared by
 * 02-settings, together with the shared "patient" group, and are used as
 * declared there. This file adds the one setting 02-settings does not have:
 * the URL of the second surname extension (guide 0.2.2, SegundoApellidoDO,
 * D12, D14).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'second_surname_extension_url', 'group' => 'patient', 'order' => 40, 'type' => 'url', 'required' => true,
            'label' => 'Second surname extension URL', 'default' => 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO',
            'help' => 'Extension of Patient.name that carries the second surname (SegundoApellidoDO). The last name is never split.'],
    ],
];
