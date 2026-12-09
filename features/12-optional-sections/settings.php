<?php

/**
 * Feature 12-optional-sections settings (D8, D14; spec "Configuration
 * Catalogue", IPS group: optional sections). The three on/off switches
 * (ips_section_immunizations, ips_section_results, ips_section_vital_signs)
 * are declared by 02-settings; this file adds the values that shape those
 * sections when they are on. Labels and help are English sources for xl().
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'ips_optional_profile_base', 'group' => 'ips', 'order' => 52, 'type' => 'uri', 'required' => true,
            'label' => 'IPS profile base of the optional sections', 'default' => 'http://hl7.org/fhir/uv/ips/StructureDefinition',
            'help' => 'Prefix of meta.profile for Immunization and results Observation. The national guide has no profile for them and depends on IPS 2.0.0-ballot. Vital signs use the FHIR R4 core profiles.'],
        ['key' => 'ips_vital_signs_entries', 'group' => 'ips', 'order' => 54, 'type' => 'int', 'required' => true,
            'label' => 'Vital signs entries sent', 'default' => 1, 'min' => 1, 'max' => 20,
            'help' => 'Number of most recent vitals forms of the patient sent in the Vital signs section.'],
        ['key' => 'ips_results_max', 'group' => 'ips', 'order' => 56, 'type' => 'int', 'required' => true,
            'label' => 'Results sent', 'default' => 20, 'min' => 1, 'max' => 100,
            'help' => 'Maximum number of most recent procedure results sent in the Results section.'],
    ],
];
