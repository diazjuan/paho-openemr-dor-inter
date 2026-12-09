<?php

/**
 * Feature 22-ips-default-author settings (D14). The guide does not say who
 * signs the IPS; the default follows the patient's care team so a session
 * opened as admin does not block publishing.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

use OpenEMR\Modules\PahoOpenemrDorInter\Ips\IpsDefaultAuthor;

return [
    'settings' => [
        ['key' => 'ips_default_author', 'group' => 'practitioner', 'order' => 60, 'type' => 'select', 'required' => true,
            'label' => 'Default author in Publicar IPS', 'default' => IpsDefaultAuthor::MODE_CARE_TEAM,
            'help' => 'Author selected when Publicar IPS opens. The user can still pick another one in the list.',
            'options' => [
                IpsDefaultAuthor::MODE_CARE_TEAM => 'Care team professional with a complete profile, else the logged-in user',
                IpsDefaultAuthor::MODE_LOGGED_IN => 'Logged-in user',
            ]],
    ],
];
