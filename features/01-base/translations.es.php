<?php

/**
 * Feature 01-base Spanish translations (D20). Key: the English source passed
 * to xl()/xlt(), byte for byte. Value: Spanish text for Spanish (Latin
 * American) and Spanish (Spain). Installed by TranslationInstaller, which
 * never overwrites a definition someone else changed.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Settings groups and fields.
    'General' => 'General',
    'Connection' => 'Conexión',
    'Institution' => 'Institución',
    'National platform entry point and credentials of this facility.' => 'Punto de entrada a la plataforma nacional y credenciales de este establecimiento.',
    'Identity of this facility.' => 'Identidad de este establecimiento.',
    'Menu label' => 'Etiqueta del menú',
    'Text of the entry in the main Modules menu. Reload the page to see a change.' => 'Texto de la entrada en el menú principal Módulos. Recargue la página para ver el cambio.',
    'Audit retention (days)' => 'Conservación de la auditoría (días)',
    'Audit rows older than this are deleted. 0 keeps every row.' => 'Se borran los registros de auditoría más antiguos que este plazo. 0 conserva todos.',
    'Base URL' => 'URL base',
    'OpenHIM entry point of the test platform. Change it to the Gazelle proxy URL when it is assigned. No trailing slash.' => 'Punto de entrada OpenHIM de la plataforma de prueba. Cámbiela por la URL del proxy Gazelle cuando se asigne. Sin barra final.',
    'Token path' => 'Ruta del token',
    'MPI FHIR path' => 'Ruta FHIR del MPI',
    'Publish path (ITI-65)' => 'Ruta de publicación (ITI-65)',
    'Search path (ITI-67)' => 'Ruta de búsqueda (ITI-67)',
    'Retrieve path (ITI-68)' => 'Ruta de recuperación (ITI-68)',
    '{id} is replaced by the document id.' => '{id} se reemplaza por el identificador del documento.',
    'client_id' => 'client_id',
    'Given by the organizers to each facility.' => 'Lo entregan los organizadores a cada establecimiento.',
    'client_secret' => 'client_secret',
    'Stored encrypted. Leave blank to keep the current value.' => 'Se guarda cifrado. Déjelo en blanco para conservar el valor actual.',
    'Verify TLS certificate' => 'Verificar el certificado TLS',
    'Off only for the test laboratory, whose certificate is not trusted. Turn it on in production.' => 'Desactivado solo para el laboratorio de prueba, cuyo certificado no es de confianza. Actívelo en producción.',
    'Connect timeout (seconds)' => 'Tiempo máximo de conexión (segundos)',
    'Read timeout (seconds)' => 'Tiempo máximo de respuesta (segundos)',
    'Country label' => 'Nombre del país',
    'Facility name' => 'Nombre del establecimiento',

    // Validation messages (src/Core/Settings).
    'This field is required.' => 'Este campo es obligatorio.',
    'Choose one of the listed options.' => 'Elija una de las opciones de la lista.',
    'The value is too long.' => 'El valor es demasiado largo.',
    'Enter a full URL starting with https:// or http://.' => 'Escriba una URL completa que empiece por https:// o http://.',
    'The URL must not contain a query or a fragment.' => 'La URL no debe tener parámetros de consulta ni fragmento.',
    'Enter a path that starts with / and has no spaces.' => 'Escriba una ruta que empiece por / y no tenga espacios.',
    'The path must keep the required placeholder (see the help text).' => 'La ruta debe conservar el marcador obligatorio (vea la ayuda).',
    'Enter a whole number.' => 'Escriba un número entero.',
    'The number is out of the allowed range.' => 'El número está fuera del rango permitido.',
    'The value contains control characters.' => 'El valor contiene caracteres de control.',
    'Invalid value.' => 'Valor no válido.',

    // Home cards and Inicio.
    'Search patient (MPI)' => 'Buscar paciente (MPI)',
    'Search by cédula or by name and birth date. Import the patient into PAIO.' => 'Buscar por cédula o por nombre y fecha de nacimiento. Importar el paciente a PAIO.',
    'Search patient' => 'Buscar paciente',
    'Network documents' => 'Documentos en la red',
    'View the patient documents published in the national network (IPS, laboratory) and attach them to the chart.' => 'Ver los documentos del paciente publicados en la red nacional (IPS, laboratorio) y adjuntarlos a la historia.',
    'View documents' => 'Ver documentos',
    'Publish IPS' => 'Publicar IPS',
    'Review the patient summary after the visit and publish it to the IPS repository.' => 'Revisar el resumen del paciente después de la atención y publicarlo en el repositorio IPS.',
    'Configuration' => 'Configuración',
    'Server, credentials, facility and identifiers of this instance. Test the connection.' => 'Servidor, credenciales, establecimiento e identificadores de esta instancia. Probar conexión.',
    'Configure' => 'Configurar',
    'Health facility' => 'Establecimiento',
    'Checking connection...' => 'Comprobando la conexión...',
    'Could not check the connection' => 'No se pudo comprobar la conexión',
    'Latest publications' => 'Últimas publicaciones',
    'Cédula' => 'Cédula',
    'No document has been published yet.' => 'Aún no se ha publicado ningún documento.',
    'This function will be available soon.' => 'Esta función estará disponible próximamente.',
    'Back to home' => 'Volver al inicio',

    // Configuración page.
    'Settings saved.' => 'Configuración guardada.',
    'Nothing was saved. Correct the marked fields.' => 'No se guardó nada. Corrija los campos marcados.',
    'Enabled' => 'Activado',
    'Configured' => 'Configurado',
    'Not configured' => 'Sin configurar',
    'Configured (hidden). Type to replace.' => 'Configurado (oculto). Escriba para reemplazarlo.',
    'Clear the stored value' => 'Borrar el valor guardado',
    'Test connection' => 'Probar conexión',
    'Uses the saved values. Save first after a change.' => 'Usa los valores guardados. Guarde primero si hizo cambios.',
    'Testing connection...' => 'Probando la conexión...',
    'The test could not run. Reload the page and try again.' => 'No se pudo ejecutar la prueba. Recargue la página e inténtelo de nuevo.',
    'Severity' => 'Gravedad',
    'Diagnostics' => 'Diagnóstico',
    'Expression' => 'Expresión',

    // Connection test results (src/Core/Http/ConnectionMessages.php).
    'Connection OK' => 'Conexión OK',
    'valid token' => 'token válido',
    'Token in %s ms, FHIR query in %s ms, total %s ms.' => 'Token en %s ms, consulta FHIR en %s ms, total %s ms.',
    'Connection settings are incomplete' => 'La configuración de conexión está incompleta',
    'The platform rejected the credentials (HTTP %s)' => 'La plataforma rechazó las credenciales (HTTP %s)',
    'The platform did not answer in time' => 'La plataforma no respondió a tiempo',
    'Could not connect to the platform' => 'No se pudo conectar con la plataforma',
    'TLS certificate error' => 'Error del certificado TLS',
    'The platform answered with HTTP %s' => 'La plataforma respondió con HTTP %s',
    'The platform answered with an unexpected response' => 'La plataforma dio una respuesta inesperada',
    'Connection failed' => 'Falló la conexión',
    'token request' => 'solicitud del token',
    'FHIR query' => 'consulta FHIR',
    'Step: %s. Path: %s. Check the settings: %s.' => 'Paso: %s. Ruta: %s. Revise los ajustes: %s.',
    'No connection' => 'Sin conexión',

    // Pages, menu and Module Manager.
    'You do not have permission to open this page.' => 'No tiene permiso para abrir esta página.',
    'Authentication Error' => 'Error de autenticación',
    'Page not found' => 'Página no encontrada',
    'The requested page does not exist.' => 'La página solicitada no existe.',
    'This module is not enabled.' => 'Este módulo no está habilitado.',
    'Validated in PAIO Interoperabilidad DOR > Configuration.' => 'Se valida en PAIO Interoperabilidad DOR > Configuración.',
    'The module tables could not be created. See the OpenEMR error log.' => 'No se pudieron crear las tablas del módulo. Revise el registro de errores de OpenEMR.',
];
