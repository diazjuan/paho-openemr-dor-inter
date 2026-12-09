<?php

/**
 * Feature 23-import-vitals settings (D14). Vital signs are an optional IPS
 * section in the guide (CompositionDONPS sectionVitalSigns 0..1), so their
 * import is off by default. The encounter category and class are hidden:
 * they only label the encounter that holds received vitals.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'ips_import_vitals', 'group' => 'receiving', 'order' => 46, 'type' => 'bool', 'default' => false,
            'label' => 'Import vital signs of a received IPS',
            'help' => 'Adds the vital signs of a received IPS to Importar elementos. They go to one encounter per received document and are never sent again in this facility\'s IPS.'],
        ['key' => 'ips_import_vitals_category', 'group' => 'receiving', 'order' => 47, 'type' => 'select', 'required' => true, 'hidden' => true,
            'label' => 'Category of the encounter for received vital signs', 'default' => 'office_visit',
            'help' => 'OpenEMR visit category of the encounter created for the vital signs of a received document.',
            'options' => ['office_visit' => 'Office Visit', 'established_patient' => 'Established Patient', 'new_patient' => 'New Patient',
                'preventive_care_services' => 'Preventive Care Services']],
        ['key' => 'ips_import_vitals_class', 'group' => 'receiving', 'order' => 48, 'type' => 'select', 'required' => true, 'hidden' => true,
            'label' => 'Class of the encounter for received vital signs', 'default' => 'AMB',
            'help' => 'HL7 ActEncounterCode of the encounter created for the vital signs of a received document.',
            'options' => ['AMB' => 'Outpatient (AMB)', 'VR' => 'Virtual Encounter (VR)', 'FLD' => 'Out in Field (FLD)']],
    ],
];
