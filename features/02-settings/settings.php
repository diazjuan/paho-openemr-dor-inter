<?php

/**
 * Feature 02-settings: the rest of the spec "Configuration Catalogue", so a
 * hospital can set every value before the feature that uses it is built
 * (D13, D14). Connection, General and the two Inicio labels stay in 01-base.
 *
 * Every definition here is 'overridable' and every group 'shared': the
 * feature that later uses a setting may declare the same key with a more
 * precise definition, and may declare the same group id, without a duplicate
 * error (see SettingsCatalogue). Keys are the contract; reuse them.
 *
 * Defaults come from the national guide 0.2.2, its package and the organizers'
 * Postman collection. Values marked "assumed" are not in the guide; they follow
 * the guide's naming and are documented as changeable.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

// Wrapped in a closure: FeatureRegistry requires this file inside one of its
// methods, so top-level variables would land in that method's scope.
return (static function (): array {
    /** Identifier system of the cédula in the guide examples and the Postman collection. */
    $cedulaSystem = 'https://digital.msp.gob.do/fhir/sid/cedula';

    /** LOINC code pattern: digits, dash, check digit. */
    $loincPattern = '/^\d{1,7}-\d$/';

    /**
     * Common keys for every definition of this file.
     *
     * @param array $definition One setting.
     * @return array The setting, overridable by the feature that uses it.
     */
    $catalogue = static fn(array $definition): array => $definition + ['overridable' => true];

    return [
        'groups' => [
            ['id' => 'patient', 'label' => 'Patient', 'order' => 40, 'shared' => true,
                'description' => 'How patients are identified on the national platform and in OpenEMR.'],
            ['id' => 'practitioner', 'label' => 'Professional identity', 'order' => 50, 'shared' => true,
                'description' => 'Identity of the professionals who sign the published documents.'],
            ['id' => 'ips', 'label' => 'IPS (patient summary)', 'order' => 60, 'shared' => true,
                'description' => 'Content and publication of the patient summary (IPS).'],
            ['id' => 'receiving', 'label' => 'Receiving', 'order' => 70, 'shared' => true,
                'description' => 'Documents received from the national network.'],
            ['id' => 'mpi_search', 'label' => 'MPI search', 'order' => 80, 'shared' => true,
                'description' => 'Search screen of the national patient index (MPI).'],
        ],
        'settings' => array_map($catalogue, [
            // Institution (group declared by 01-base).
            ['key' => 'org_identifier_system', 'group' => 'institution', 'order' => 30, 'type' => 'uri', 'required' => true,
                'label' => 'Organization identifier system', 'default' => 'https://digital.msp.gob.do/identifiers/organization',
                'help' => 'Organization.identifier.system of this facility in the published documents.'],
            ['key' => 'org_identifier_value', 'group' => 'institution', 'order' => 40, 'type' => 'text', 'max_length' => 64,
                'label' => 'Organization identifier value', 'default' => '',
                'help' => 'Code of this facility. Each hospital has its own. Required before publishing.'],
            ['key' => 'org_type', 'group' => 'institution', 'order' => 50, 'type' => 'select', 'required' => true,
                'label' => 'Organization type', 'default' => 'prov',
                'help' => 'Code from the HL7 organization-type list, as in the guide examples.',
                'options' => [
                    'prov' => 'Healthcare Provider (prov)', 'dept' => 'Hospital Department (dept)', 'team' => 'Organizational team (team)',
                    'govt' => 'Government (govt)', 'ins' => 'Insurance Company (ins)', 'pay' => 'Payer (pay)',
                    'edu' => 'Educational Institute (edu)', 'reli' => 'Religious Institution (reli)', 'crs' => 'Clinical Research Sponsor (crs)',
                    'cg' => 'Community Group (cg)', 'bus' => 'Non-Healthcare Business or Corporation (bus)', 'other' => 'Other (other)',
                ]],
            ['key' => 'source_id_system', 'group' => 'institution', 'order' => 60, 'type' => 'uri', 'required' => true,
                'label' => 'Sender (sourceId) system', 'default' => 'https://digital.msp.gob.do/fhir/sid/institucion-emisora',
                'help' => 'System of the SubmissionSet sourceId (IHE MHD) sent with each publication.'],
            ['key' => 'source_id_value', 'group' => 'institution', 'order' => 70, 'type' => 'text', 'max_length' => 64,
                'label' => 'Sender (sourceId) value', 'default' => '',
                'help' => 'Sender code of this facility, given by the organizers. Required before publishing.'],
            ['key' => 'document_identifier_system', 'group' => 'institution', 'order' => 80, 'type' => 'uri', 'required' => true,
                'label' => 'Document identifier system', 'default' => 'https://digital.msp.gob.do/fhir/sid/documento',
                'help' => 'System of Bundle.identifier and DocumentReference.masterIdentifier of each published document.'],

            // Patient.
            ['key' => 'patient_identifier_system', 'group' => 'patient', 'order' => 10, 'type' => 'uri', 'required' => true,
                'label' => 'Patient identifier system', 'default' => $cedulaSystem,
                'help' => 'System of the national identifier used to search the MPI and the documents of a patient.'],
            ['key' => 'patient_identifier_type', 'group' => 'patient', 'order' => 20, 'type' => 'select', 'required' => true,
                'label' => 'Patient identifier type', 'default' => 'CED',
                'help' => 'Identifier type code from VSTipoIdentifPacDO.',
                'options' => ['CED' => 'Cédula (CED)', 'PAS' => 'Passport (PAS)', 'NSS' => 'Social security number (NSS)',
                    'RN' => 'National registry (RN)', 'MR' => 'Medical record (MR)']],
            ['key' => 'patient_cedula_field', 'group' => 'patient', 'order' => 30, 'type' => 'select', 'required' => true,
                'label' => 'OpenEMR field holding the cédula', 'default' => 'ss',
                'help' => 'Where the module reads and writes the national identifier of a patient. "Module table only" leaves the OpenEMR demographics untouched.',
                'options' => ['ss' => 'Social security number field (ss)', 'pubpid' => 'External ID field (pubpid)', 'module' => 'Module table only']],

            // Practitioner.
            ['key' => 'practitioner_system_ced', 'group' => 'practitioner', 'order' => 10, 'type' => 'uri', 'required' => true,
                'label' => 'Identifier system for cédula (CED)', 'default' => $cedulaSystem,
                'help' => 'Practitioner.identifier.system when the professional is identified by cédula. The guide requires a system (CORE-004).'],
            ['key' => 'practitioner_system_pas', 'group' => 'practitioner', 'order' => 20, 'type' => 'uri', 'required' => true,
                'label' => 'Identifier system for passport (PAS)', 'default' => 'https://digital.msp.gob.do/fhir/sid/pasaporte',
                'help' => 'Assumed value that follows the guide naming. Change it when the organizers publish the official system.'],
            ['key' => 'practitioner_system_ex', 'group' => 'practitioner', 'order' => 30, 'type' => 'uri', 'required' => true,
                'label' => 'Identifier system for exequatur (EX)', 'default' => 'https://digital.msp.gob.do/fhir/sid/exequatur',
                'help' => 'Assumed value that follows the guide naming. Change it when the organizers publish the official system.'],
            ['key' => 'practitioner_default_specialty', 'group' => 'practitioner', 'order' => 40, 'type' => 'select', 'required' => true,
                'label' => 'Default specialty', 'default' => 'MG',
                'help' => 'Used when a professional has no specialty in Profesionales (VSEspecialidadDO).',
                'options' => ['MG' => 'General medicine (MG)', 'MI' => 'Internal medicine (MI)', 'PED' => 'Pediatrics (PED)',
                    'GINOBS' => 'Gynecology and obstetrics (GINOBS)', 'CARD' => 'Cardiology (CARD)', 'ENF' => 'Nursing (ENF)',
                    'FARM' => 'Pharmacy (FARM)']],
            ['key' => 'composition_author', 'group' => 'practitioner', 'order' => 50, 'type' => 'select', 'required' => true,
                'label' => 'Author of the Composition', 'default' => 'both',
                'help' => 'Who is declared as Composition.author of the published IPS.',
                'options' => ['both' => 'Practitioner and organization', 'practitioner' => 'Practitioner only', 'organization' => 'Organization only']],

            // IPS content and publishing.
            ['key' => 'composition_profile', 'group' => 'ips', 'order' => 10, 'type' => 'select', 'required' => true,
                'label' => 'Composition profile', 'default' => 'CompositionDONPS',
                'help' => 'Profile declared in Composition.meta.profile. The guide requires CompositionDONPS; the Postman example uses CompositionDO.',
                'options' => ['CompositionDONPS' => 'CompositionDONPS (guide)', 'CompositionDO' => 'CompositionDO (Postman example)']],
            ['key' => 'profile_base_url', 'group' => 'ips', 'order' => 20, 'type' => 'uri', 'required' => true,
                'label' => 'Profile canonical base', 'default' => 'https://digital.msp.gob.do/fhir/conectaton/StructureDefinition',
                'help' => 'Prefix of every meta.profile. The profile name is added after a slash. Change it only when a new guide version moves the profiles.'],
            ['key' => 'ips_section_immunizations', 'group' => 'ips', 'order' => 30, 'type' => 'bool',
                'label' => 'Include immunizations section', 'default' => false,
                'help' => 'Optional IPS section, off in the guide profile. Problems, allergies and medications are always sent.'],
            ['key' => 'ips_section_results', 'group' => 'ips', 'order' => 40, 'type' => 'bool',
                'label' => 'Include results section', 'default' => false,
                'help' => 'Optional IPS section, off in the guide profile.'],
            ['key' => 'ips_section_vital_signs', 'group' => 'ips', 'order' => 50, 'type' => 'bool',
                'label' => 'Include vital signs section', 'default' => false,
                'help' => 'Optional IPS section, off in the guide profile.'],
            ['key' => 'medications_source', 'group' => 'ips', 'order' => 60, 'type' => 'select', 'required' => true,
                'label' => 'Medications source', 'default' => 'both',
                'help' => 'Where the medications of the IPS come from.',
                'options' => ['both' => 'Medication list and prescriptions, without duplicates', 'list' => 'Medication list only',
                    'prescriptions' => 'Active prescriptions only']],
            ['key' => 'atc_code_type_enabled', 'group' => 'ips', 'order' => 70, 'type' => 'bool',
                'label' => 'ATC code type enabled', 'default' => true,
                'help' => 'Offers ATC codes when a medication is recorded, so it is published with a code.'],
            ['key' => 'atc_unmapped_behaviour', 'group' => 'ips', 'order' => 80, 'type' => 'select', 'required' => true,
                'label' => 'Medication without ATC code', 'default' => 'block',
                'help' => 'What happens on publish when a medication has no ATC code.',
                'options' => ['block' => 'Block publishing until an ATC code is chosen', 'text' => 'Send it as text only']],
            ['key' => 'pdf_attach_allowed', 'group' => 'ips', 'order' => 90, 'type' => 'bool',
                'label' => 'Allow attaching PDFs to the IPS', 'default' => true,
                'help' => 'Shows the PDF option in Publicar IPS. The guide IPS examples carry no PDF.'],
            ['key' => 'pdf_attach_default', 'group' => 'ips', 'order' => 100, 'type' => 'bool',
                'label' => 'PDF checkbox checked by default', 'default' => false],
            ['key' => 'pdf_section_code', 'group' => 'ips', 'order' => 110, 'type' => 'text', 'required' => true, 'max_length' => 10,
                'pattern' => $loincPattern, 'pattern_message' => 'Enter a LOINC code such as 99999-9.',
                'label' => 'LOINC code of the PDF section', 'default' => '99999-9',
                'help' => 'Code of the "Documento PDF" section, as in the guide laboratory documents.'],
            ['key' => 'republish_mode', 'group' => 'ips', 'order' => 120, 'type' => 'select', 'required' => true,
                'label' => 'Republishing', 'default' => 'replace',
                'help' => 'When the patient already has an IPS published from PAIO.',
                'options' => ['replace' => 'Replace the previous IPS (relatesTo replaces)', 'add' => 'Only add the new IPS']],
            ['key' => 'local_validation', 'group' => 'ips', 'order' => 130, 'type' => 'bool',
                'label' => 'Validate locally before sending', 'default' => true,
                'help' => 'Checks the required guide fields before publishing and lists what is missing.'],
            ['key' => 'validate_url', 'group' => 'ips', 'order' => 140, 'type' => 'url',
                'label' => 'Remote $validate URL', 'default' => '',
                'help' => 'Optional. Full URL of a FHIR $validate operation. Empty means no remote validation.'],

            // Receiving.
            ['key' => 'received_document_types', 'group' => 'receiving', 'order' => 10, 'type' => 'multiselect', 'required' => true,
                'label' => 'Document types listed', 'default' => 'IPS,LAB',
                'help' => 'Types shown in Documentos en la red.',
                'options' => ['IPS' => 'Patient summary (IPS, LOINC 60591-5)', 'LAB' => 'Laboratory report (LAB, LOINC 11502-2)',
                    'ECR' => 'Epidemiological notification (ECR, LOINC 68991-9)', 'ONCO' => 'Oncology summary (ONCO, LOINC 115562-1)']],
            ['key' => 'status_filter', 'group' => 'receiving', 'order' => 20, 'type' => 'select', 'required' => true,
                'label' => 'Status filter', 'default' => 'current',
                'help' => 'DocumentReference status asked for in the search.',
                'options' => ['current' => 'Current only (current)', 'superseded' => 'Replaced only (superseded)', 'all' => 'Current and replaced']],
            ['key' => 'documents_category', 'group' => 'receiving', 'order' => 30, 'type' => 'text', 'required' => true, 'max_length' => 64,
                'label' => 'OpenEMR Documents category', 'default' => 'Red Nacional',
                'help' => 'Category where received PDFs and summaries are saved in the chart. Created when missing.'],
            ['key' => 'ips_item_import', 'group' => 'receiving', 'order' => 40, 'type' => 'bool',
                'label' => 'Allow importing IPS items', 'default' => true,
                'help' => 'Lets the clinician import problems, allergies and medications of a received IPS, one by one.'],
            ['key' => 'demographics_compare', 'group' => 'receiving', 'order' => 50, 'type' => 'bool',
                'label' => 'Compare demographics on Abrir', 'default' => true,
                'help' => 'Compares MPI and PAIO data when a chart is opened and offers to update after confirmation.'],

            // MPI search.
            ['key' => 'mpi_min_fields', 'group' => 'mpi_search', 'order' => 10, 'type' => 'int', 'required' => true, 'min' => 1, 'max' => 7,
                'label' => 'Minimum fields without cédula', 'default' => 2,
                'help' => 'Fields the user must fill to search without a cédula (name, surname, birth date, sex, province, phone, email).'],
            ['key' => 'mpi_match_button', 'group' => 'mpi_search', 'order' => 20, 'type' => 'bool',
                'label' => 'Show the possible matches ($match) button', 'default' => true],
            ['key' => 'mpi_documents_column', 'group' => 'mpi_search', 'order' => 30, 'type' => 'bool',
                'label' => 'Show the network documents column', 'default' => true,
                'help' => 'Counts the documents of each result. Adds one request per result.'],
        ]),
    ];
})();
