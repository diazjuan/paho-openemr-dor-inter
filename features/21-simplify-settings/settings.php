<?php

/**
 * Feature 21-simplify-settings: what the module Configuración page shows
 * (issue 21, owner review of 2026-12-08).
 *
 * This file declares no setting. It only changes how settings of earlier
 * features are presented:
 *   hidden  keys not rendered on the Configuración page. Their stored value
 *           or default keeps working; Save and "Restaurar valores por
 *           defecto" never change them. They stay editable in
 *           Administración > Globales, module section.
 *   help    key => new English help text; "" removes the help.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    'hidden' => [
        // Conexión: paths and TLS follow the guide and the Postman collection.
        'token_path', 'fhir_path', 'publish_path', 'search_path', 'retrieve_path', 'verify_tls',
        // Institución: the name comes from OpenEMR Centros, systems from the guide. The sourceId
        // value stays visible: each hospital has its own.
        'facility_name', 'org_identifier_system', 'org_type', 'source_id_system',
        'document_identifier_system',
        // Paciente (the last three were added by issue 20).
        'patient_identifier_system', 'second_surname_extension_url',
        'patient_cedula_field', 'patient_cedula_copy_pubpid', 'national_id_label',
        // Identidad del profesional.
        'composition_author',
        // IPS.
        'ips_vital_signs_entries', 'ips_results_max', 'pdf_attach_default', 'pdf_section_code',
        'pdf_section_title', 'pdf_max_files', 'pdf_max_file_kb', 'pdf_max_total_kb',
        'local_validation', 'validate_url', 'publish_docref_org', 'publish_history_rows',
        // Códigos ATC: the whole group.
        'atc_code_type_enabled', 'atc_unmapped_behaviour', 'atc_system',
        // Recepción.
        'status_filter', 'documents_org_lookup_max', 'documents_category', 'received_summary_format',
        'documents_notice_on_open', 'ips_item_import', 'ips_import_match', 'demographics_compare',
        // Búsqueda en el MPI: the whole group.
        'mpi_min_fields', 'mpi_match_button', 'mpi_documents_column',
    ],
    'help' => [
        'base_url' => 'Gazelle proxy of the national platform, the same for every hospital.',
        'org_identifier_value' => 'Code of this facility.',
        'source_id_value' => '',
        'practitioner_system_ced' => '',
        'practitioner_system_pas' => '',
        'practitioner_system_ex' => '',
        'composition_profile' => '',
        'profile_base_url' => '',
        'ips_section_immunizations' => '',
        'ips_section_results' => '',
        'ips_section_vital_signs' => '',
        'ips_optional_profile_base' => '',
        'pdf_attach_allowed' => '',
        'republish_mode' => '',
    ],
];
