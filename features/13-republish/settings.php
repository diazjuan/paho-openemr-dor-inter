<?php

/**
 * Feature 13-republish settings (D7, D14). Replaces the 02-settings
 * declaration of republish_mode with the wording of issue 13; the key and the
 * stored values (replace, add) stay, so a saved choice is kept.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

use OpenEMR\Modules\PahoOpenemrDorInter\Publish\RepublishPolicy;

return [
    'settings' => [
        ['key' => 'republish_mode', 'group' => 'ips', 'order' => 120, 'type' => 'select', 'required' => true,
            'label' => 'Republish behaviour', 'default' => RepublishPolicy::MODE_REPLACE,
            'help' => 'When the patient already has an IPS published from PAIO. Replace sends relatesTo replaces pointing to the last successful publication, so the platform marks it superseded. Only add sends each IPS as an independent document.',
            'options' => [
                RepublishPolicy::MODE_REPLACE => 'Replace the previous IPS',
                RepublishPolicy::MODE_ADD => 'Only add a new one',
            ]],
    ],
];
