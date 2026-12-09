<?php

/**
 * Feature 08-documents settings (D14; spec "Configuration Catalogue",
 * Receiving group). The document types and the status filter come from
 * 02-settings (received_document_types, status_filter) and are reused as is.
 *
 * documents_org_lookup_max exists because the DR index entries carry no author
 * or custodian (checked 2026-12-08): the issuing organization is only inside
 * the document, so the list may read documents to show it.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'settings' => [
        ['key' => 'documents_org_lookup_max', 'group' => 'receiving', 'order' => 25, 'type' => 'int', 'required' => true,
            'min' => 0, 'max' => 50, 'default' => 20,
            'label' => 'Documents read to find the issuing organization',
            'help' => 'When the index entry has no author or custodian, the list reads up to this many documents (ITI-68) to show the organization. Each name is kept, so a document is read once. 0 turns this off.'],
    ],
];
