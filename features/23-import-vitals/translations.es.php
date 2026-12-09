<?php

/**
 * Feature 23-import-vitals Spanish translations (D20). Key: English source,
 * byte for byte. Value: Spanish (Latin American and Spain).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Settings (features/23-import-vitals/settings.php).
    'Import vital signs of a received IPS' => 'Importar signos vitales de un IPS recibido',
    'Adds the vital signs of a received IPS to Importar elementos. They go to one encounter per received document and are never sent again in this facility\'s IPS.' => 'Agrega los signos vitales de un IPS recibido a Importar elementos. Se guardan en una atención por cada documento recibido y nunca se vuelven a enviar en el IPS de este establecimiento.',
    'Category of the encounter for received vital signs' => 'Categoría de la atención para signos vitales recibidos',
    'OpenEMR visit category of the encounter created for the vital signs of a received document.' => 'Categoría de visita de OpenEMR de la atención creada para los signos vitales de un documento recibido.',
    'Class of the encounter for received vital signs' => 'Clase de la atención para signos vitales recibidos',
    'HL7 ActEncounterCode of the encounter created for the vital signs of a received document.' => 'Código HL7 ActEncounterCode de la atención creada para los signos vitales de un documento recibido.',
    'Office Visit' => 'Consulta',
    'Established Patient' => 'Paciente establecido',
    'New Patient' => 'Paciente nuevo',
    'Preventive Care Services' => 'Servicios de atención preventiva',
    'Outpatient (AMB)' => 'Ambulatoria (AMB)',
    'Virtual Encounter (VR)' => 'Atención virtual (VR)',
    'Out in Field (FLD)' => 'En terreno (FLD)',

    // Import screen (templates/import-ips/review.html.twig, ImportIps\VitalSignsMap, IpsImportService).
    'Vital signs' => 'Signos vitales',
    'Vital sign (kind)' => 'Signo vital',
    'This IPS has no items to import.' => 'Este IPS no tiene elementos para importar.',
    'Vital signs go to one encounter per received document.' => 'Los signos vitales se guardan en una atención por cada documento recibido.',
    'Not importable' => 'No se puede importar',
    'Vital sign code not supported' => 'código de signo vital no admitido',
    'Unit not supported' => 'unidad no admitida',
    'No numeric value' => 'sin valor numérico',
    'No measurement date' => 'sin fecha de medición',
    'Received through the national network: IPS of %s, document date %s.' => 'Recibido por la red nacional: IPS de %s, fecha del documento %s.',
    'Blood pressure' => 'Presión arterial',
    'Systolic blood pressure' => 'Presión arterial sistólica',
    'Diastolic blood pressure' => 'Presión arterial diastólica',
    'Heart rate' => 'Frecuencia cardiaca',
    'Respiratory rate' => 'Frecuencia respiratoria',
    'Body temperature' => 'Temperatura corporal',
    'Oxygen saturation' => 'Saturación de oxígeno',
    'Body weight' => 'Peso corporal',
    'Body height' => 'Talla',
    'Body mass index' => 'Índice de masa corporal',
    'Head circumference' => 'Perímetro cefálico',
];
