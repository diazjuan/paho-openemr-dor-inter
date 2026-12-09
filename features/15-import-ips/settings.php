<?php

/**
 * Feature 15-import-ips settings (D5, D14; spec "Configuration Catalogue",
 * Receiving group). The switch "Allow importing IPS items" (ips_item_import,
 * default on) comes from 02-settings and is reused as is. This file adds the
 * equivalence rule that decides when a received item is marked "Ya existe".
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

use OpenEMR\Modules\PahoOpenemrDorInter\ImportIps\ChartEquivalence;

return [
    'settings' => [
        ['key' => 'ips_import_match', 'group' => 'receiving', 'order' => 45, 'type' => 'select', 'required' => true,
            'default' => ChartEquivalence::RULE_CODE_THEN_TEXT,
            'label' => 'Rule for items already in the chart',
            'help' => 'Decides when an item of a received IPS is shown as "Ya existe" and left unticked. The comparison is made with the problems, allergies or medications of the same kind in the chart.',
            'options' => [
                ChartEquivalence::RULE_CODE_THEN_TEXT => 'Same code; same text when the item or the chart entry has no code',
                ChartEquivalence::RULE_CODE_OR_TEXT => 'Same code or same text',
                ChartEquivalence::RULE_CODE_ONLY => 'Same code only',
            ]],
    ],
];
