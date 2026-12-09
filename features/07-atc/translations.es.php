<?php

/**
 * Feature 07-atc Spanish translations (D20). Key: English source, byte for
 * byte. Value: Spanish (Latin American and Spain).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Settings.
    'ATC codes' => 'Códigos ATC',
    'ATC code type for medications and the drug name to ATC mapping used when publishing the IPS.' => 'Tipo de código ATC para medicamentos y mapeo de nombre de medicamento a código ATC usado al publicar el IPS.',
    'ATC code type in the medication form' => 'Tipo de código ATC en el formulario de medicamentos',
    'Shows the ATC codes in the code picker of the medication issue form. Applied when a module page is opened.' => 'Muestra los códigos ATC en el selector de códigos del formulario de medicamentos. Se aplica al abrir una página del módulo.',
    'Medication without ATC code' => 'Medicamento sin código ATC',
    'Block publishing until an ATC code is chosen' => 'Bloquear la publicación hasta elegir un código ATC',
    'Send the medication as text without a code' => 'Enviar el medicamento como texto sin código',
    'What the IPS publish preview does with a medication that has no ATC code and no row in Mapeo ATC.' => 'Qué hace la vista previa de publicación del IPS con un medicamento sin código ATC y sin fila en Mapeo ATC.',
    'ATC code system' => 'Sistema de códigos ATC',
    'System URI sent with each ATC code. The national guide uses http://www.whocc.no/atc.' => 'URI del sistema enviada con cada código ATC. La guía nacional usa http://www.whocc.no/atc.',

    // Home card.
    'ATC mapping' => 'Mapeo ATC',
    'Drug name to ATC code table for medications recorded without a code.' => 'Tabla de nombre de medicamento a código ATC para los medicamentos registrados sin código.',
    'Open ATC mapping' => 'Abrir Mapeo ATC',

    // Code type label shown in the OpenEMR code picker (code_types.ct_label).
    'ATC Medication' => 'ATC Medicamento',

    // Mapeo ATC page.
    'Mapping saved.' => 'Mapeo guardado.',
    'Mapping deleted.' => 'Mapeo eliminado.',
    'Nothing was saved.' => 'No se guardó nada.',
    'Medications recorded as free text or prescribed without a code get their ATC code from this table, by drug name. Upper and lower case, accents and extra spaces are ignored.' => 'Los medicamentos registrados como texto libre o recetados sin código toman su código ATC de esta tabla, por nombre del medicamento. Se ignoran mayúsculas, tildes y espacios de más.',
    'Disabled' => 'Desactivado',
    'ATC code type not installed' => 'Tipo de código ATC no instalado',
    'Change in Configuration' => 'Cambiar en Configuración',
    'Codes loaded' => 'Códigos cargados',
    'To add other ATC codes to the picker use Admin > Coding > Codes, code type ATC.' => 'Para agregar otros códigos ATC al selector use Administrativo > Codificación > Códigos, tipo de código ATC.',
    'Open Codes' => 'Abrir Códigos',
    'Source: WHO Collaborating Centre for Drug Statistics Methodology, ATC classification index with DDDs, 2026. Codes and names are used without changes.' => 'Fuente: WHO Collaborating Centre for Drug Statistics Methodology, ATC classification index with DDDs, 2026. Los códigos y nombres se usan sin cambios.',
    'Edit mapping' => 'Editar mapeo',
    'Add mapping' => 'Agregar mapeo',
    'Drug name' => 'Nombre del medicamento',
    'As written in the medication list or prescription' => 'Como está escrito en la lista de medicamentos o en la receta',
    'ATC code' => 'Código ATC',
    'ATC name' => 'Nombre ATC',
    'Filled from the code list when left blank' => 'Se completa desde la lista de códigos si se deja vacío',
    'Filter' => 'Filtrar',
    'Drug name or ATC code' => 'Nombre del medicamento o código ATC',
    'Show all' => 'Mostrar todo',
    'Origin' => 'Origen',
    'Shipped with the module' => 'Incluido en el módulo',
    'Added on site' => 'Agregado en el establecimiento',
    'Edit' => 'Editar',
    'Delete' => 'Eliminar',
    'No mapping found.' => 'No se encontró ningún mapeo.',
    'Only the first rows are shown. Use the filter.' => 'Solo se muestran las primeras filas. Use el filtro.',
    'Delete this mapping?' => '¿Eliminar este mapeo?',

    // Validation messages (Atc\AtcMapPage, AtcMapRepository, DrugNameNormalizer).
    'Unknown action.' => 'Acción desconocida.',
    'Enter an ATC code of 5 or 7 characters, such as A07CA or R03AC02.' => 'Ingrese un código ATC de 5 o 7 caracteres, por ejemplo A07CA o R03AC02.',
    'Enter the drug name (up to 191 characters).' => 'Ingrese el nombre del medicamento (hasta 191 caracteres).',
    'Enter the ATC name (up to 255 characters).' => 'Ingrese el nombre ATC (hasta 255 caracteres).',
    'This drug name is already mapped.' => 'Este nombre de medicamento ya tiene un mapeo.',
    'The row no longer exists.' => 'La fila ya no existe.',
    'The drug name is not valid text.' => 'El nombre del medicamento no es un texto válido.',
];
