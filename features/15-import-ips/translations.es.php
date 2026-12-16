<?php

/**
 * Feature 15-import-ips Spanish translations (D20). Key: the English source
 * passed to xl()/xlt(), byte for byte. Value: Spanish text for Spanish (Latin
 * American) and Spanish (Spain). Sources defined by an earlier feature (Home,
 * Network documents, Back to the list, View document, Cédula, Issuing
 * organization...) are not repeated here.
 *
 * Kind labels carry "(kind)" in the English source because core already
 * translates the bare words with other meanings.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Setting ips_import_match (group "receiving" comes from 02-settings).
    'Rule for items already in the chart' => 'Regla para elementos que ya están en la historia',
    'Decides when an item of a received IPS is shown as "Ya existe" and left unticked. The comparison is made with the problems, allergies or medications of the same kind in the chart.' => 'Define cuándo un elemento de un IPS recibido se muestra como "Ya existe" y queda sin marcar. Se compara con los problemas, alergias o medicamentos del mismo tipo en la historia.',
    'Same code; same text when the item has no code' => 'Mismo código; mismo texto cuando el elemento no tiene código',
    'Same code; same text when the item or the chart entry has no code' => 'Mismo código; mismo texto cuando el elemento o la entrada de la historia no tiene código',
    'Same code or same text' => 'Mismo código o mismo texto',
    'Same code only' => 'Solo mismo código',

    // List button and review screen.
    'Import items' => 'Importar elementos',
    'Import items from the IPS' => 'Importar elementos del IPS',
    'Entries not listed in a section' => 'Entradas que no están en una sección',
    'Tick the items to bring into the chart and confirm. Items already in the chart are left unticked. Each item is created with a note naming the source organization and the document date.' => 'Marque los elementos que desea traer a la historia y confirme. Los que ya están en la historia quedan sin marcar. Cada elemento se crea con una nota que indica la organización de origen y la fecha del documento.',
    'This IPS has no problems, allergies or medications to import.' => 'Este IPS no tiene problemas, alergias ni medicamentos para importar.',
    'Kind' => 'Tipo',
    'Item to import' => 'Elemento',
    'Item start' => 'Inicio',
    'Item end' => 'Fin',
    'In the chart' => 'En la historia',
    'Problem (kind)' => 'Problema',
    'Allergy (kind)' => 'Alergia',
    'Medication (kind)' => 'Medicamento',
    'text only' => 'solo como texto',
    'No code' => 'Sin código',
    'Already imported' => 'Ya importado',
    'Already in the chart' => 'Ya existe',
    'Other patient' => 'Otro paciente',
    'Import selected items' => 'Importar elementos seleccionados',
    'item(s) in the document' => 'elemento(s) en el documento',
    'already in the chart' => 'ya existen en la historia',
    'already imported' => 'ya importados',

    // Result.
    'Items imported into the chart' => 'Elementos importados a la historia',
    'Problems' => 'Problemas',
    'Allergies' => 'Alergias',
    'Medications' => 'Medicamentos',
    'Already imported, not created again' => 'Ya importados, no se crearon otra vez',
    'Not created, see the OpenEMR error log' => 'No creados, vea el registro de errores de OpenEMR',
    'Open the chart' => 'Abrir la historia',

    // Refusals.
    'The patient identifier in the document does not match this PAIO patient. Nothing was imported.' => 'El identificador del paciente en el documento no coincide con este paciente de PAIO. No se importó nada.',
    'Tick at least one item to import.' => 'Marque al menos un elemento para importar.',
    'The selection does not match the document. Open the review again. Nothing was imported.' => 'La selección no coincide con el documento. Abra la revisión otra vez. No se importó nada.',
    'Only IPS documents listed for this patient can be imported. Open the list again.' => 'Solo se pueden importar documentos IPS listados para este paciente. Abra la lista otra vez.',
    'Importing IPS items is turned off in Configuration (Receiving).' => 'La importación de elementos del IPS está desactivada en Configuración (Recepción).',

    // Note written on each chart row (D5).
    'unknown organization' => 'organización desconocida',
    'Imported from the IPS of %s, document date %s.' => 'Importado del IPS de %s, fecha del documento %s.',
    'Code in the document: %s (%s).' => 'Código en el documento: %s (%s).',
    'Status in the document: %s.' => 'Estado en el documento: %s.',
    'Verification status in the document: %s.' => 'Estado de verificación en el documento: %s.',
];
