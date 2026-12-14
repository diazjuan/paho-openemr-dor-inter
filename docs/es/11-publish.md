# 11. Publicar el IPS

## Publicar el IPS

Desde la vista previa de **Publicar IPS** (capítulo 10), el botón **Publicar** envía el resumen
del paciente al repositorio nacional de IPS a través de OpenHIM (transacción IHE MHD ITI-65). Cada
intento, con éxito o con error, queda en el historial de publicaciones del paciente y en la tabla
**Últimas publicaciones** de Inicio.

Requiere el permiso clínico de OpenEMR «Pacientes: historia médica» (`patients/med`).

Todos los datos de las capturas son datos de prueba (paciente de prueba con cédula 40269418327).

### 11.1 Antes de publicar

En **Configuración** deben estar completos:

| Grupo | Ajuste | Para qué sirve |
| --- | --- | --- |
| Conexión | URL base, ruta de publicación (`/transaction` por defecto), client_id, client_secret | Destino y credenciales del envío |
| Institución | Valor del emisor (sourceId) | Código del establecimiento que envía. Sin este valor el botón **Publicar** queda desactivado y aparece un aviso con el enlace **Abrir Configuración** |
| Institución | Sistema y valor del identificador de la organización | Autor y custodio del documento |
| IPS | Organización como autor y custodio del DocumentReference | Activado por defecto. Desactívelo si la plataforma no acepta el autor y el custodio en el índice |
| IPS | Publicaciones mostradas en el historial del paciente | Cantidad de intentos que se listan (20 por defecto) |

El botón **Publicar** solo está activo cuando la vista previa no tiene avisos que bloquean.

![Botón Publicar en la barra de acciones](img/11-publish/01-boton-publicar.png)

### 11.2 Qué se envía

Al pulsar **Publicar**, el módulo vuelve a armar el IPS desde la historia (el mismo documento de la
vista previa) y lo envuelve en un `Bundle` de tipo `transaction` con el perfil nacional
**BundleTransaccDO**:

| Entrada | Perfil | Contenido |
| --- | --- | --- |
| List | ListDO | Conjunto de envío (SubmissionSet): código `submissionset`, estado `current`, emisor (sourceId) de Configuración |
| DocumentReference | DocumentReferenceDONPS | Estado `current`, masterIdentifier `urn:uuid`, tipo LOINC 60591-5, adjunto `application/fhir+json` que apunta al documento |
| Bundle | BundleNPSDO | El documento IPS de la vista previa |
| Patient | PatientDO | El paciente del documento |

El token de acceso se pide en el momento y nunca se guarda en la base de datos.

Un doble clic no publica dos veces: el botón se desactiva al primer clic y el servidor no acepta
dos veces el mismo formulario. Si otra persona está publicando al mismo paciente en ese momento,
aparece el aviso «Ya hay una publicación en curso para este paciente».

### 11.3 Resultado con éxito

Después del envío la pantalla muestra **Resultado de la publicación**:

- **ID de índice (DocumentReference)**: identificador del documento en el registro de índices.
- **ID del Bundle en el repositorio**: identificador del documento en el repositorio IPS.
- **ID de recuperación (documentId)**: identificador para recuperar el documento (ITI-68). La
  plataforma no lo devuelve al publicar; se completa al pulsar **Verificar**.
- **Identificador del documento** y **masterIdentifier**: los valores que envió PAIO.
- Los mensajes informativos que devolvió la plataforma.

![Resultado de una publicación con éxito](img/11-publish/02-resultado-exito.png)

### 11.4 Verificar

**Verificar** comprueba que la red devuelve lo que se envió:

1. Busca los IPS del paciente por su cédula con estado `current` y tipo 60591-5 (ITI-67) y ubica
   el documento enviado.
2. Recupera ese documento (ITI-68).
3. Compara el identificador del documento y la cédula del paciente con lo enviado.

![Verificación de la publicación](img/11-publish/03-verificacion.png)

Si el documento todavía no aparece en la búsqueda, el resultado es «La búsqueda de documentos
(ITI-67) aún no lista el documento»; espere unos segundos y pulse **Verificar** otra vez.

### 11.5 Resultado con error

Si la plataforma rechaza el documento, el resultado se muestra en rojo con la tabla de problemas
que devolvió (OperationOutcome): gravedad, código, diagnóstico y expresión. El intento queda en el
historial con estado **Error**.

![Resultado de una publicación rechazada](img/11-publish/04-resultado-error.png)

| Situación | Mensaje | Qué hacer |
| --- | --- | --- |
| Sin conexión o tiempo agotado | No se pudo conectar con la plataforma / La plataforma no respondió a tiempo. La tabla indica el paso, la ruta y los ajustes a revisar | Revise la URL base, los tiempos de espera y la red |
| HTTP 401 o 403 | La plataforma rechazó las credenciales o el token, también después de renovar el token una vez | Revise client_id y client_secret |
| HTTP 404 | Ruta de publicación no encontrada | Revise la ruta de publicación |
| HTTP 400 o 422 | La plataforma rechazó el documento. Vea los problemas abajo | Corrija en la historia lo que indica la tabla y publique otra vez |
| HTTP 409, paciente ambiguo | Error de registro duplicado | La plataforma tiene más de un registro con la cédula del paciente. Informe al equipo de la plataforma la cédula, la hora del intento y el masterIdentifier; volver a publicar no lo resuelve |
| HTTP 500, 501 o 502 | Error del servidor de la plataforma | Informe al equipo de la plataforma la solicitud ITI-65 y la hora del intento |

### 11.6 Historial y Últimas publicaciones

Debajo del resultado, **Historial de publicaciones de este paciente** lista los intentos más
recientes con fecha, estado, código HTTP, ID de índice, ID de recuperación, mensaje y estado de la
verificación. **Ver resultado** vuelve a mostrar el detalle de un intento y **Verificar** lo
comprueba en la red.

![Historial de publicaciones del paciente](img/11-publish/05-historial.png)

En **Inicio**, la tabla **Últimas publicaciones** muestra los últimos intentos de todos los
pacientes. **Ver** abre el resultado del intento en la pantalla Publicar IPS.

![Últimas publicaciones en Inicio](img/11-publish/06-inicio-ultimas-publicaciones.png)

Las fechas son la hora del servidor de base de datos.

### 11.7 Qué se guarda

Cada intento se guarda en la tabla del módulo `paio_dor_publication`: paciente, usuario, fecha,
estado, código HTTP, los cuatro identificadores por separado (índice, Bundle, recuperación e
identificador del documento), los problemas devueltos y una huella (SHA-256) del envío. No se
guardan el token, el client_secret ni el contenido del documento. Cada intento también deja una
fila de auditoría (`ips_publish`, `ips_verify`).

La organización de la conectatón pidió no republicar el mismo documento con datos cambiantes sin
coordinarlo: publique solo pacientes de prueba y las veces necesarias. El reemplazo de un IPS
anterior se explica en el capítulo 13.
