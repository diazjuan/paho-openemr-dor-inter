<?php

/**
 * Feature 14-attach-pdf-to-ips settings (D3a, D14; spec "Configuration
 * Catalogue", IPS group). The switches pdf_attach_allowed and
 * pdf_attach_default and the section code pdf_section_code are declared by
 * 02-settings; this file adds the section title and the size limits that
 * keep a publication below what the platform accepts. Labels and help are
 * English sources for xl().
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'pdf_section_title', 'group' => 'ips', 'order' => 112, 'type' => 'text', 'required' => true, 'max_length' => 80,
            'label' => 'Title of the PDF section', 'default' => 'Documento PDF',
            'help' => 'Title of the IPS section that carries the attached PDFs. Default as in the guide laboratory documents.'],
        ['key' => 'pdf_max_files', 'group' => 'ips', 'order' => 114, 'type' => 'int', 'required' => true,
            'label' => 'Maximum PDFs per publication', 'default' => 5, 'min' => 1, 'max' => 20,
            'help' => 'Number of PDFs the clinician can attach to one IPS.'],
        ['key' => 'pdf_max_file_kb', 'group' => 'ips', 'order' => 116, 'type' => 'int', 'required' => true,
            'label' => 'Maximum size of one PDF (KB)', 'default' => 2048, 'min' => 10, 'max' => 20480,
            'help' => 'A larger PDF is refused before sending. The file travels in base64, about one third larger.'],
        ['key' => 'pdf_max_total_kb', 'group' => 'ips', 'order' => 118, 'type' => 'int', 'required' => true,
            'label' => 'Maximum size of all PDFs of one publication (KB)', 'default' => 5120, 'min' => 10, 'max' => 51200,
            'help' => 'Sum of the selected PDFs. Above it nothing is sent; the platform or its mediator may refuse large requests.'],
    ],
];
