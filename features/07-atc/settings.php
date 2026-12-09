<?php

/**
 * Feature 07-atc settings (D9, D14; spec "Configuration Catalogue", IPS group).
 * Labels and help are English sources for xl(); Spanish is in translations.es.php.
 *
 * atc_unmapped_behaviour is the catalogue row "Unmapped medication"; it lives
 * here, next to the ATC code type, and must not be declared again elsewhere.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'groups' => [
        ['id' => 'atc', 'label' => 'ATC codes', 'order' => 65,
            'description' => 'ATC code type for medications and the drug name to ATC mapping used when publishing the IPS.'],
    ],
    'settings' => [
        ['key' => 'atc_code_type_enabled', 'group' => 'atc', 'order' => 10, 'type' => 'bool',
            'label' => 'ATC code type in the medication form', 'default' => true,
            'help' => 'Shows the ATC codes in the code picker of the medication issue form. Applied when a module page is opened.'],
        ['key' => 'atc_unmapped_behaviour', 'group' => 'atc', 'order' => 20, 'type' => 'select', 'required' => true,
            'label' => 'Medication without ATC code', 'default' => 'block',
            'options' => [
                'block' => 'Block publishing until an ATC code is chosen',
                'text' => 'Send the medication as text without a code',
            ],
            'help' => 'What the IPS publish preview does with a medication that has no ATC code and no row in Mapeo ATC.'],
        ['key' => 'atc_system', 'group' => 'atc', 'order' => 30, 'type' => 'url', 'required' => true,
            'label' => 'ATC code system', 'default' => 'http://www.whocc.no/atc',
            'help' => 'System URI sent with each ATC code. The national guide uses http://www.whocc.no/atc.'],
    ],
];
