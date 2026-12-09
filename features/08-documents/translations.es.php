<?php

/**
 * Feature 08-documents Spanish translations (D20). Key: the English source
 * passed to xl()/xlt(), byte for byte. Value: Spanish text for Spanish (Latin
 * American) and Spanish (Spain). Sources already defined by an earlier feature
 * (Home, Cédula, No results, MPI id...) are not repeated here.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Setting documents_org_lookup_max (group "receiving" comes from 02-settings).
    'Documents read to find the issuing organization' => 'Documentos leídos para conocer la organización emisora',
    'When the index entry has no author or custodian, the list reads up to this many documents (ITI-68) to show the organization. Each name is kept, so a document is read once. 0 turns this off.' => 'Cuando la entrada del índice no trae autor ni custodio, la lista lee hasta esta cantidad de documentos (ITI-68) para mostrar la organización. Cada nombre se guarda, así que un documento se lee una sola vez. 0 lo desactiva.',

    // List page.
    'Choose a patient with a national identifier' => 'Elija un paciente con identificador nacional',
    'Search documents' => 'Buscar documentos',
    'Patients imported from the MPI are listed. The search uses the national identifier of the patient.' => 'Se listan los pacientes importados del MPI. La búsqueda usa el identificador nacional del paciente.',
    'Types: %s. Status: %s.' => 'Tipos: %s. Estado: %s.',
    'document(s) in the network' => 'documento(s) en la red',
    'Document type' => 'Tipo de documento',
    'Issuing organization' => 'Organización emisora',
    'No retrieval id' => 'Sin id de recuperación',
    'This patient has no national identifier. Import the patient from the MPI first.' => 'Este paciente no tiene identificador nacional. Importe primero el paciente desde el MPI.',

    // Document types and statuses.
    'Patient summary (IPS)' => 'Resumen del paciente (IPS)',
    'Laboratory report (LAB)' => 'Informe de laboratorio (LAB)',
    'Epidemiological notification (ECR)' => 'Notificación epidemiológica (ECR)',
    'Oncology summary (ONCO)' => 'Resumen oncológico (ONCO)',
    'In force' => 'Vigente',
    'Replaced' => 'Reemplazado',
    'Entered in error' => 'Registrado por error',

    // View page.
    'View document' => 'Ver documento',
    'Back to the list' => 'Volver a la lista',
    'Author' => 'Autor',
    'Profile' => 'Perfil',
    'Platform identifiers' => 'Identificadores de la plataforma',
    'Index id (DocumentReference)' => 'ID de índice (DocumentReference)',
    'Bundle id (repository)' => 'ID del Bundle (repositorio)',
    'Document id (retrieval)' => 'ID de documento (recuperación)',
    'Document identifier' => 'Identificador del documento',
    'No entries' => 'Sin entradas',
    'PDF document' => 'Documento PDF',
    'Download PDF' => 'Descargar PDF',
    'Other resources in the document' => 'Otros recursos del documento',
    'Resource not recognised: raw JSON' => 'Recurso no reconocido: JSON sin procesar',
    'Results' => 'Resultados',
    'No description' => 'Sin descripción',
    'Reference not found in the document' => 'Referencia no encontrada en el documento',
    'Reference' => 'Referencia',

    // Resource summary labels.
    'Clinical status' => 'Estado clínico',
    'Verification status' => 'Estado de verificación',
    'Onset' => 'Inicio',
    'Recorded' => 'Registrado',
    'Note' => 'Nota',
    'Type' => 'Tipo',
    'Category' => 'Categoría',
    'Criticality' => 'Criticidad',
    'Reaction' => 'Reacción',
    'Effective' => 'Fecha efectiva',
    'Dosage' => 'Dosis',
    'Lot number' => 'Número de lote',
    'Value' => 'Valor',
    'Reference range' => 'Rango de referencia',
    'Interpretation' => 'Interpretación',
    'Component' => 'Componente',
    'Issued' => 'Emitido',
    'Conclusion' => 'Conclusión',
    'Conclusion code' => 'Código de conclusión',
    'Attached file' => 'Archivo adjunto',
    'Size' => 'Tamaño',
    'Identifier' => 'Identificador',

    // FHIR codes shown in summaries.
    'Active' => 'Activo',
    'Inactive' => 'Inactivo',
    'Resolved' => 'Resuelto',
    'Recurrence' => 'Recurrencia',
    'Relapse' => 'Recaída',
    'Remission' => 'Remisión',
    'Confirmed' => 'Confirmado',
    'Provisional' => 'Provisional',
    'Unconfirmed' => 'No confirmado',
    'Refuted' => 'Descartado',
    'Differential' => 'Diferencial',
    'Final' => 'Final',
    'Preliminary' => 'Preliminar',
    'Amended' => 'Modificado',
    'Corrected' => 'Corregido',
    'Registered' => 'Registrado',
    'Completed' => 'Completado',
    'Stopped' => 'Suspendido',
    'Intended' => 'Previsto',
    'Not taken' => 'No tomado',
    'On hold' => 'En pausa',
    'High' => 'Alta',
    'Low' => 'Baja',
    'Unable to assess' => 'No evaluable',
    'Allergy' => 'Alergia',
    'Intolerance' => 'Intolerancia',
    'Food' => 'Alimento',
    'Medication' => 'Medicamento',
    'Environment' => 'Ambiente',
    'Biologic' => 'Biológico',
    'Mild' => 'Leve',
    'Moderate' => 'Moderado',
    'Severe' => 'Grave',

    // Errors.
    'The document search (ITI-67) answered with HTTP %s' => 'La búsqueda de documentos (ITI-67) respondió con HTTP %s',
    'The document retrieve (ITI-68) answered with HTTP %s' => 'La recuperación del documento (ITI-68) respondió con HTTP %s',
    'Document not found in the repository.' => 'Documento no encontrado en el repositorio.',
    'Path not found: %s. Check the search path in Configuration.' => 'Ruta no encontrada: %s. Revise la ruta de búsqueda en Configuración.',
    'The platform rejected the request. See the details below.' => 'La plataforma rechazó la solicitud. Vea los detalles abajo.',
    'The answer is not the expected FHIR document.' => 'La respuesta no es el documento FHIR esperado.',
    'The document is not in the list of this patient. Open the list again.' => 'El documento no está en la lista de este paciente. Abra la lista de nuevo.',
    'The document could not be retrieved from the platform.' => 'No se pudo recuperar el documento de la plataforma.',
    'PDF not found in this document.' => 'No se encontró el PDF en este documento.',
];
