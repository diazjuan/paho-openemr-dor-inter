<?php

/**
 * Feature 11-publish Spanish translations (D20). Key: English source, byte
 * for byte. Value: Spanish (Latin American and Spain). Sources already listed
 * by an earlier feature are not repeated. Stored messages (PublishMessages,
 * VerifyService) are passed to xl() as variables; tests/Publish checks that
 * each one is listed here.
 *
 * Developed with the assistance of AI.
 *
 * @package OpenEMR\Modules\PahoOpenemrDorInter
 * @license GNU General Public License 3
 */

return [
    // Screen (templates/publish/, templates/ips/index.html.twig).
    'Publishing sends this document to the national IPS repository.' => 'Publicar envía este documento al repositorio nacional de IPS.',
    'Sending the document to the national network...' => 'Enviando el documento a la red nacional...',
    'Open Configuration' => 'Abrir Configuración',
    'Publication result' => 'Resultado de la publicación',
    'Published' => 'Publicado',
    'HTTP' => 'HTTP',
    'Repository Bundle id' => 'ID del Bundle en el repositorio',
    'Retrieval id (documentId)' => 'ID de recuperación (documentId)',
    'masterIdentifier' => 'masterIdentifier',
    'Issues returned (OperationOutcome)' => 'Problemas devueltos (OperationOutcome)',
    'Verify' => 'Verificar',
    'Verification (ITI-67 and ITI-68)' => 'Verificación (ITI-67 e ITI-68)',
    'Check' => 'Comprobación',
    'Result' => 'Resultado',
    'Value found' => 'Valor encontrado',
    'Publication history of this patient' => 'Historial de publicaciones de este paciente',
    'Index id' => 'ID de índice',
    'Retrieval id' => 'ID de recuperación',
    'Verification' => 'Verificación',
    'Verified' => 'Verificado',
    'Not verified' => 'No verificado',
    'View result' => 'Ver resultado',
    'This patient has no publication yet.' => 'Este paciente aún no tiene publicaciones.',
    'Invalid request.' => 'Solicitud no válida.',
    'Publication not found.' => 'Publicación no encontrada.',

    // Notices (Publish\PublishPage::NOTICES).
    'A publication of this patient is already running. Wait for its result.' => 'Ya hay una publicación en curso para este paciente. Espere su resultado.',
    'This form was already sent once; the result of that attempt is shown.' => 'Este formulario ya se envió una vez; se muestra el resultado de ese intento.',

    // Results (Publish\PublishMessages).
    'Published.' => 'Publicado.',
    'Published. The platform returned no ids; use Verify to find the document.' => 'Publicado. La plataforma no devolvió IDs; use Verificar para encontrar el documento.',
    'Publishing is blocked. Resolve the warnings of the preview first.' => 'La publicación está bloqueada. Primero resuelva los avisos de la vista previa.',
    'The sender (sourceId) value is not set in Configuration.' => 'El valor del emisor (sourceId) no está configurado en Configuración.',
    'The document could not be assembled for sending.' => 'No se pudo armar el documento para el envío.',
    'Connection settings are incomplete. Check the settings listed below in Configuration.' => 'La configuración de conexión está incompleta. Revise en Configuración los ajustes indicados abajo.',
    'The platform rejected the credentials when requesting the token. Check client_id and client_secret in Configuration.' => 'La plataforma rechazó las credenciales al pedir el token. Revise client_id y client_secret en Configuración.',
    'The platform refused the credentials or the token, also after one token refresh. Check client_id and client_secret in Configuration.' => 'La plataforma rechazó las credenciales o el token, también después de renovar el token una vez. Revise client_id y client_secret en Configuración.',
    'Publish path not found (HTTP 404). Check the publish path in Configuration.' => 'Ruta de publicación no encontrada (HTTP 404). Revise la ruta de publicación en Configuración.',
    'The platform rejected the document. See the issues below.' => 'La plataforma rechazó el documento. Vea los problemas abajo.',
    'The platform answered with errors.' => 'La plataforma respondió con errores.',
    'Server error on the platform. Report the request ITI-65 and the time of this attempt to the platform team.' => 'Error del servidor de la plataforma. Informe al equipo de la plataforma la solicitud ITI-65 y la hora de este intento.',
    'Duplicate record error' => 'Error de registro duplicado',
    'Unexpected answer from the platform.' => 'Respuesta inesperada de la plataforma.',
    'The platform did not answer in time. Check the timeouts and the base URL in Configuration.' => 'La plataforma no respondió a tiempo. Revise los tiempos de espera y la URL base en Configuración.',
    'Could not connect to the platform. Check the base URL in Configuration and the network.' => 'No se pudo conectar con la plataforma. Revise la URL base en Configuración y la red.',
    'TLS certificate error. Check the setting to verify the TLS certificate and the base URL.' => 'Error de certificado TLS. Revise el ajuste de verificación del certificado TLS y la URL base.',
    'The platform answer could not be read.' => 'No se pudo leer la respuesta de la plataforma.',
    'Publishing failed inside OpenEMR. See the OpenEMR error log.' => 'La publicación falló dentro de OpenEMR. Vea el registro de errores de OpenEMR.',

    // Verificar (Publish\VerifyService).
    'Verified: the network returns the document that was sent.' => 'Verificado: la red devuelve el documento que se envió.',
    'The document is not listed by the document search (ITI-67) yet.' => 'La búsqueda de documentos (ITI-67) aún no lista el documento.',
    'The retrieved document does not match what was sent.' => 'El documento recuperado no coincide con lo enviado.',
    'The index entry has no retrieval id; the document cannot be retrieved.' => 'La entrada del índice no tiene ID de recuperación; no se puede recuperar el documento.',
    'Only a successful publication can be verified.' => 'Solo se puede verificar una publicación exitosa.',
    'The patient has no national identifier; the search needs one.' => 'El paciente no tiene identificador nacional; la búsqueda lo necesita.',
    'The verification call to the platform failed.' => 'Falló la consulta de verificación a la plataforma.',
    'Listed by ITI-67 (type 60591-5, status current)' => 'Listado por ITI-67 (tipo 60591-5, estado current)',
    'Index status' => 'Estado en el índice',
    'Retrieved by ITI-68' => 'Recuperado por ITI-68',
    'Patient identifier' => 'Identificador del paciente',

    // Settings (features/11-publish/settings.php).
    'Organization as author and custodian of the DocumentReference' => 'Organización como autor y custodio del DocumentReference',
    'Sends author and custodian of the published DocumentReference as a reference by identifier to this facility (organization identifier system and value). Turn off to send them out, as in the guide example.' => 'Envía el autor y el custodio del DocumentReference publicado como referencia por identificador a este establecimiento (sistema y valor del identificador de la organización). Desactívelo para no enviarlos, como en el ejemplo de la guía.',
    'Publications shown in the patient history' => 'Publicaciones mostradas en el historial del paciente',
    'Number of most recent publication attempts listed under Publicar IPS for the selected patient.' => 'Cantidad de intentos de publicación más recientes que se listan en Publicar IPS para el paciente seleccionado.',
];
