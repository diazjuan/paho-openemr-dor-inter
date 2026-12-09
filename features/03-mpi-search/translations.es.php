<?php

/**
 * Feature 03-mpi-search Spanish translations (D20). Key: the English source
 * passed to xl()/xlt(), byte for byte. Value: Spanish text for Spanish (Latin
 * American) and Spanish (Spain).
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Setting second_surname_extension_url (group "patient" comes from 02-settings).
    'Second surname extension URL' => 'URL de la extensión del segundo apellido',
    'Extension of Patient.name that carries the second surname (SegundoApellidoDO). The last name is never split.' => 'Extensión de Patient.name que lleva el segundo apellido (SegundoApellidoDO). El apellido nunca se divide.',

    // Search page.
    'Run search' => 'Buscar',
    'Clear form' => 'Limpiar',
    'Home' => 'Inicio',
    'With a cédula the search uses only the cédula.' => 'Con cédula se busca solo por cédula.',
    'Enter the cédula: digits only, dashes allowed.' => 'Escriba la cédula: solo dígitos, se admiten guiones.',
    'No results' => 'Sin resultados',
    'result(s) in the MPI' => 'resultado(s) en el MPI',
    'Given names' => 'Nombre(s)',
    'Surnames' => 'Apellidos',
    'Cédula / identifier' => 'Cédula / identificador',
    'Sex' => 'Sexo',
    'Birth date' => 'Nacimiento',
    'Province' => 'Provincia',
    'MPI id' => 'ID MPI',
    'In PAIO' => 'En PAIO',
    'Yes, in PAIO' => 'Sí',
    'Not in PAIO' => 'No',
    'Open' => 'Abrir',
    'Import' => 'Importar',
    'Female' => 'Femenino',
    'Male' => 'Masculino',
    'Other' => 'Otro',
    'Unknown' => 'Desconocido',

    // Import confirmation and result.
    'Import patient' => 'Importar paciente',
    'This patient already has a chart in PAIO. Nothing will be created.' => 'Este paciente ya tiene historia clínica en PAIO. No se creará nada.',
    'A new chart will be created in PAIO with these data from the MPI:' => 'Se creará una historia clínica nueva en PAIO con estos datos del MPI:',
    'Confirm import' => 'Confirmar importación',
    'First surname' => 'Primer apellido',
    'Second surname' => 'Segundo apellido',
    'Cédula (S.S. field)' => 'Cédula (campo S.S.)',
    'Cédula (External ID field)' => 'Cédula (campo ID externo)',
    'Cédula (module table only)' => 'Cédula (solo tabla del módulo)',
    'Address' => 'Dirección',
    'Phone' => 'Teléfono',
    'Email address' => 'Correo electrónico',
    'Patient imported. Opening the chart...' => 'Paciente importado. Abriendo la historia clínica...',
    'The patient already had a chart. Opening it...' => 'El paciente ya tenía historia clínica. Abriéndola...',
    'Open chart' => 'Abrir historia clínica',
    'New search' => 'Nueva búsqueda',
    'Invalid request' => 'Solicitud no válida',
    'Unknown step.' => 'Paso desconocido.',
    'The MPI id is not valid.' => 'El ID MPI no es válido.',

    // Import refusals (PatientImportService, ImportException).
    'The MPI record has no identifier of the configured system.' => 'El registro del MPI no tiene un identificador del sistema configurado.',
    'The MPI record has no given name or no first surname.' => 'El registro del MPI no tiene nombre o primer apellido.',
    'The MPI record has no complete birth date.' => 'El registro del MPI no tiene la fecha de nacimiento completa.',
    'OpenEMR needs the sex Female or Male; the MPI record has another value.' => 'OpenEMR necesita el sexo Femenino o Masculino; el registro del MPI tiene otro valor.',
    'Another import of this patient is running. Try again in a moment.' => 'Hay otra importación de este paciente en curso. Inténtelo de nuevo en un momento.',
    'OpenEMR did not create the chart.' => 'OpenEMR no creó la historia clínica.',
    'The chart could not be created. See the OpenEMR error log.' => 'No se pudo crear la historia clínica. Consulte el registro de errores de OpenEMR.',
    'OpenEMR rejected the patient data.' => 'OpenEMR rechazó los datos del paciente.',

    // Errors (spec "Errors").
    'The MPI answered with HTTP %s' => 'El MPI respondió con HTTP %s',
    'The patient was not imported' => 'El paciente no se importó',
    'Unexpected error' => 'Error inesperado',
    'See the OpenEMR error log.' => 'Consulte el registro de errores de OpenEMR.',
    'The platform refused the credentials or the token. Check client_id and client_secret in Configuration.' => 'La plataforma rechazó las credenciales o el token. Revise client_id y client_secret en Configuración.',
    'Patient not found in the MPI.' => 'Paciente no encontrado en el MPI.',
    'Path not found: %s. Check the MPI FHIR path in Configuration.' => 'Ruta no encontrada: %s. Revise la ruta FHIR del MPI en Configuración.',
    'The MPI rejected the request. See the details below.' => 'El MPI rechazó la solicitud. Vea el detalle abajo.',
    'Server error. Report the request %s and the time %s to the platform team.' => 'Error del servidor. Informe al equipo de la plataforma la solicitud %s y la hora %s.',
    'The MPI answer is not the expected FHIR resource.' => 'La respuesta del MPI no es el recurso FHIR esperado.',
    'Request: %s.' => 'Solicitud: %s.',
];
