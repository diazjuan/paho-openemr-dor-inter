<?php

/**
 * Feature 12-optional-sections Spanish translations (D20). Key: English
 * source, byte for byte. Value: Spanish (Latin American and Spain). Sources
 * already listed by an earlier feature are not repeated.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Settings (features/12-optional-sections/settings.php).
    'IPS profile base of the optional sections' => 'Base de perfiles IPS de las secciones opcionales',
    'Prefix of meta.profile for Immunization and results Observation. The national guide has no profile for them and depends on IPS 2.0.0-ballot. Vital signs use the FHIR R4 core profiles.' => 'Prefijo de meta.profile para Immunization y para las Observation de resultados. La guía nacional no define perfiles para ellos y depende de IPS 2.0.0-ballot. Los signos vitales usan los perfiles base de FHIR R4.',
    'Vital signs entries sent' => 'Registros de signos vitales enviados',
    'Number of most recent vitals forms of the patient sent in the Vital signs section.' => 'Cantidad de formularios de signos vitales más recientes del paciente que se envían en la sección Signos vitales.',
    'Results sent' => 'Resultados enviados',
    'Maximum number of most recent procedure results sent in the Results section.' => 'Cantidad máxima de resultados de procedimientos más recientes que se envían en la sección Resultados.',

    // Preview (templates/ips/).
    'Optional section' => 'Sección opcional',
    'Optional sections' => 'Secciones opcionales',
    'None (guide)' => 'Ninguna (guía)',
    'No records. The optional section is not sent.' => 'Sin registros. La sección opcional no se envía.',
    'Lot' => 'Lote',

    // Local validation (src/Ips/Optional/OptionalResourceRules.php).
    'Immunization.status is required.' => 'Immunization.status es obligatorio.',
    'Immunization.vaccineCode needs a coding or a text.' => 'Immunization.vaccineCode necesita un coding o un texto.',
    'Immunization.occurrence is required.' => 'Immunization.occurrence es obligatorio.',
    'Observation.category must be laboratory or vital-signs.' => 'Observation.category debe ser laboratory o vital-signs.',
    'Observation.status is required.' => 'Observation.status es obligatorio.',
    'Observation.effective is required.' => 'Observation.effective es obligatorio.',
    'Observation.performer is required by the IPS results profile.' => 'Observation.performer es obligatorio en el perfil IPS de resultados.',
    'A vital sign needs a LOINC code.' => 'Un signo vital necesita un código LOINC.',
    'A vital sign needs a value or components (vs-2).' => 'Un signo vital necesita un valor o componentes (vs-2).',
    'A vital sign value needs a UCUM unit.' => 'El valor de un signo vital necesita una unidad UCUM.',
];
