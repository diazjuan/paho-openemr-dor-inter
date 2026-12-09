<?php

/**
 * Feature 20-national-id Spanish translations (D20). Key: the English source
 * passed to xl()/xlt(), byte for byte. Value: Spanish text for Spanish (Latin
 * American) and Spanish (Spain).
 *
 * "National ID" is a new constant on purpose: the core constant "S.S." is
 * left as it is because other OpenEMR screens use it (issue 20).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Demographics layout title of the ss field (layout_options DEM ss), shown through xl().
    'National ID' => 'Identificación nacional',

    // Settings (group "patient" comes from 02-settings).
    'National ID (ss)' => 'Identificación nacional (ss)',
    'Also copy the cédula into External ID' => 'Copiar la cédula también en ID externo',
    'Importar and "Actualizar datos" also write the cédula into External ID (pubpid), and a chart is also found by it. Applies when the cédula field is National ID (ss).'
        => 'Importar y «Actualizar datos» también escriben la cédula en ID externo (pubpid), y la historia también se encuentra por ese campo. Aplica cuando el campo de la cédula es Identificación nacional (ss).',
    'Demographics label of the ss field' => 'Etiqueta del campo ss en Datos demográficos',
    'Title of the ss field in Demographics and of its Patient Finder column. "National ID" shows as "Identificación nacional" in Spanish. Applied on install, enable and save while the title is still the OpenEMR default ("S.S.", "SSN") or the last value set here; a title changed in the Admin menu is kept. Empty changes nothing.'
        => 'Título del campo ss en Datos demográficos y de su columna en el Localizador. «National ID» se muestra como «Identificación nacional» en español. Se aplica al instalar, habilitar y guardar mientras el título siga siendo el de OpenEMR («S.S.», «SSN») o el último valor puesto aquí; un título cambiado en el menú Administrativo se conserva. Vacío no cambia nada.',

    // Importar confirmation (03-mpi-search page).
    'Cédula (National ID field)' => 'Cédula (campo Identificación nacional)',
    'Cédula (National ID and External ID fields)' => 'Cédula (campos Identificación nacional e ID externo)',
];
