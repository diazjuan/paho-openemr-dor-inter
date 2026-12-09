<?php

/**
 * Feature 04-mpi-search-filters Spanish translations (D20): full MPI search
 * form, minimum fields rule, $match and the network documents column. Key:
 * the English source passed to xl()/xlt(), byte for byte. Sources already
 * declared by 01-base or 03-mpi-search are not repeated.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Search form.
    'e.g. María Altagracia' => 'Ej. María Altagracia',
    'Surname' => 'Apellido',
    '(starts with)' => '(empieza por)',
    'Birth date (day/month/year)' => 'Fecha de nacimiento',
    'dd/mm/yyyy' => 'dd/mm/aaaa',
    'All sexes' => 'Todos',
    'All provinces' => 'Todas',
    'mail@example.com' => 'correo@ejemplo.com',
    'Possible matches ($match)' => 'Posibles coincidencias ($match)',
    'More filters' => 'Más filtros',
    'Fewer filters' => 'Menos filtros',
    'Without a cédula, fill at least %s fields.' => 'Sin cédula, complete al menos %s campos.',
    'Without a cédula, fill at least %s fields. Nothing was sent to the MPI.' => 'Sin cédula, complete al menos %s campos. No se envió nada al MPI.',

    // Field checks (MpiSearchCriteria).
    'Choose a sex from the list.' => 'Elija un sexo de la lista.',
    'Enter the birth date as dd/mm/yyyy.' => 'Escriba la fecha de nacimiento como dd/mm/aaaa.',
    'The birth date cannot be in the future.' => 'La fecha de nacimiento no puede ser futura.',
    'Enter the phone with digits only, 7 to 15 digits.' => 'Escriba el teléfono solo con dígitos, de 7 a 15 dígitos.',
    'Enter a valid email address.' => 'Escriba un correo electrónico válido.',
    'Use letters, digits, spaces, dots, apostrophes or dashes only.' => 'Use solo letras, dígitos, espacios, puntos, apóstrofos o guiones.',

    // Results header and columns.
    'possible match(es) in the MPI' => 'posible(s) coincidencia(s) en el MPI',
    'Surname starts with' => 'Apellido empieza por',
    'and' => 'y',
    'Match score' => 'Puntaje',
    'Match grade: certain' => 'segura',
    'Match grade: probable' => 'probable',
    'Match grade: possible' => 'posible',
    'Match grade: certainly not' => 'no coincide',
    'The document count failed. Check the document search settings.' => 'No se pudo contar los documentos. Revise la configuración de búsqueda de documentos.',
    'Only the first %s results are counted.' => 'Solo se cuentan los primeros %s resultados.',
    'No cédula of the configured system; documents are indexed by it.' => 'Sin cédula del sistema configurado; los documentos se indexan por ella.',
];
