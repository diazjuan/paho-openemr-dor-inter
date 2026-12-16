<?php

/**
 * Feature 25-case-reports Spanish translations (D20). Key: English source,
 * byte for byte. Sources already listed by an earlier feature are not repeated.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Home card.
    'Notify case or cancer' => 'Notificar caso o cáncer',
    'Send an epidemiological case notification or a cancer case to the national registry.' => 'Envíe una notificación individual de caso epidemiológico o un caso al Registro Nacional de Cáncer.',
    'Notify' => 'Notificar',
    // Screen (templates/reports/).
    'Epidemiological case notification' => 'Notificación de caso epidemiológico',
    'National cancer registry' => 'Registro Nacional de Cáncer',
    'Diagnosis from the chart' => 'Diagnóstico de la historia clínica',
    'No active cancer diagnosis with an ICD-10 code' => 'No hay diagnóstico de cáncer activo con código CIE-10',
    'No active problem with an ICD-10 code' => 'No hay problema activo con código CIE-10',
    'Use this diagnosis' => 'Usar este diagnóstico',
    'ICD-10 code' => 'Código CIE-10',
    'Diagnosis' => 'Diagnóstico',
    'Verification status' => 'Estado de verificación',
    'verification_provisional' => 'Provisional',
    'verification_differential' => 'Diferencial',
    'verification_unconfirmed' => 'No confirmado',
    'verification_confirmed' => 'Confirmado',
    'verification_refuted' => 'Descartado',
    'Date of diagnosis' => 'Fecha de diagnóstico',
    'Onset date (optional)' => 'Fecha de inicio de síntomas (opcional)',
    'Recorded date' => 'Fecha de registro',
    'CIE-O-3 topography' => 'Topografía CIE-O-3',
    'Topography name' => 'Nombre de la topografía',
    'Send to the national platform' => 'Enviar a la plataforma nacional',
    'Change the fields and press Validate to see the document again before sending.' => 'Si cambia los campos, pulse Validar para ver de nuevo el documento antes de enviarlo.',
    'Send result' => 'Resultado del envío',
    'Sent' => 'Enviado',
    'Documents of this kind sent for the patient' => 'Documentos de este tipo enviados para el paciente',
    'Find and select a patient to notify a case or a cancer diagnosis.' => 'Busque y seleccione un paciente para notificar un caso o un diagnóstico de cáncer.',
    'Invalid request.' => 'Solicitud no válida.',
    // Form checks (src/Reports/ReportInput.php, ReportPage.php).
    'Choose a diagnosis with an ICD-10 code.' => 'Elija un diagnóstico con código CIE-10.',
    'The diagnosis needs a name.' => 'El diagnóstico necesita un nombre.',
    'Enter the date of diagnosis (onset).' => 'Indique la fecha de diagnóstico.',
    'The onset date cannot be after the recorded date.' => 'La fecha de inicio no puede ser posterior a la fecha de registro.',
    'Enter the CIE-O-3 topography code, such as C50.4.' => 'Indique el código de topografía CIE-O-3, por ejemplo C50.4.',
    'The cancer document needs a malignant neoplasm code (ICD-10 C00 to C97 or D00 to D09).' => 'El documento de cáncer necesita un código de neoplasia maligna (CIE-10 C00 a C97 o D00 a D09).',
];
