<?php

/**
 * Feature 05-demographics Spanish translations (D20). Key: the English
 * source passed to xl()/xlt(), byte for byte. Value: Spanish text for Spanish
 * (Latin American) and Spanish (Spain). Field labels shared with 03-mpi-search
 * (Given names, Sex, Phone...) are translated there.
 *
 * The setting demographics_compare is declared and translated by 02-settings.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Compare panel.
    'Opening the chart...' => 'Abriendo la historia clínica...',
    'The MPI data differ from the PAIO chart. Check the fields to bring from the MPI; unchecked fields stay as they are.' => 'Los datos del MPI son distintos de los de la historia clínica en PAIO. Marque los campos que desea traer del MPI; los campos sin marcar quedan como están.',
    'Update' => 'Actualizar',
    'Field' => 'Campo',
    'MPI value' => 'Valor en el MPI',
    'PAIO value' => 'Valor en PAIO',
    '(empty)' => '(vacío)',
    'Not available' => 'No disponible',
    'OpenEMR does not accept this MPI value.' => 'OpenEMR no acepta este valor del MPI.',
    'Update data' => 'Actualizar datos',
    'Open without updating' => 'Abrir sin actualizar',
    'City' => 'Ciudad',
    'Country' => 'País',

    // Results.
    'Data updated from the MPI:' => 'Datos actualizados desde el MPI:',
    'No field was checked. Nothing changed.' => 'No se marcó ningún campo. No se cambió nada.',
    'The data could not be compared with the MPI. The chart opens without changes.' => 'No se pudieron comparar los datos con el MPI. La historia clínica se abre sin cambios.',
    'The chart was not updated.' => 'La historia clínica no se actualizó.',
    'The chart cannot be opened from here.' => 'La historia clínica no se puede abrir desde aquí.',

    // DemographicsException messages.
    'The chart does not exist.' => 'La historia clínica no existe.',
    'This chart is not linked to the MPI patient.' => 'Esta historia clínica no está vinculada al paciente del MPI.',
];
