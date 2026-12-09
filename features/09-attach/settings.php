<?php

/**
 * Feature 09-attach settings (D14; spec "Configuration Catalogue", Receiving
 * group). The Documents category itself is documents_category from
 * 02-settings and is reused as is.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'received_summary_format', 'group' => 'receiving', 'order' => 32, 'type' => 'select', 'required' => true,
            'default' => 'pdf',
            'options' => ['pdf' => 'PDF file', 'text' => 'Plain text file'],
            'label' => 'Format of the generated summary',
            'help' => 'Used when "Attach to the chart" is pressed on a document that carries no PDF, such as an IPS.'],
        ['key' => 'documents_notice_on_open', 'group' => 'receiving', 'order' => 34, 'type' => 'bool',
            'default' => true,
            'label' => 'Show new network documents on Abrir',
            'help' => 'On Abrir the module lists the documents of the patient in the network and shows how many are new since the last visit. Adds one request to the platform.'],
    ],
];
