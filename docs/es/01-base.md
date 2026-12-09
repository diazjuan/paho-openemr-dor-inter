# 1. Instalación, menú, Inicio y conexión

## 1.1 Requisitos

- OpenEMR 8.3.0 con PHP 8.5 y la extensión curl (incluida en la imagen oficial).
- Usuario con permiso de administrador (`admin/super`) para instalar y configurar.
- Credenciales de la plataforma nacional para este establecimiento: `client_id` y
  `client_secret`. Las entregan los organizadores; cada establecimiento tiene las suyas.
- Acceso de red desde el servidor de OpenEMR hasta la URL de la plataforma (en la prueba,
  `https://169.58.127.30:5000`).

## 1.2 Instalación

1. Copie la carpeta `paho-openemr-dor-inter` dentro de
   `interface/modules/custom_modules/` de OpenEMR. No se modifica ningún archivo de OpenEMR.
2. Entre en **Módulos > Manejar módulos**. El módulo aparece como `paho-openemr-dor-inter`
   en el listado de módulos personalizados.
3. Pulse **Instalar**. Se crean las tablas del módulo (prefijo `paio_dor_`) y las traducciones
   al español.
4. Pulse **Enable** para activarlo. Para desactivarlo pulse **Disable**; los datos y la
   configuración se conservan y vuelven a estar disponibles al activarlo de nuevo.

![Manejar módulos con el módulo activo](img/01-base/01-gestionar-modulos.png)

El icono de engranaje de la fila abre la página de Configuración del módulo.

## 1.3 Entrada en el menú

Con el módulo activo, el menú principal **Módulos** muestra una sola entrada,
**PAIO Interoperabilidad DOR**. El texto se puede cambiar en Configuración (ajuste
«Etiqueta del menú»). La entrada la ven los usuarios con acceso a datos demográficos de
pacientes.

![Menú Módulos con la entrada del módulo](img/01-base/02-menu-modulos.png)

## 1.4 Inicio

La entrada del menú abre la página de Inicio en una pestaña de OpenEMR:

- Título con el nombre del módulo, el país y el establecimiento (ajustes «Nombre del país» y
  «Nombre del establecimiento»).
- Indicador de conexión arriba a la derecha. Al abrir la página se comprueba la conexión con la
  plataforma: en verde «Conexión OK · servidor · token válido»; en rojo «Sin conexión» con el
  código HTTP cuando lo hay; «Sin configurar» si faltan las credenciales. Al pasar el ratón se
  ve el detalle.
- Cuatro tarjetas: **Buscar paciente (MPI)**, **Documentos en la red**, **Publicar IPS** y
  **Configuración**. Cada usuario ve solo las tarjetas que su perfil permite; Configuración
  solo la ven los administradores.
- Tabla **Últimas publicaciones**. Muestra los últimos documentos IPS publicados desde esta
  instancia. Mientras no haya publicaciones muestra «Aún no se ha publicado ningún documento.»

![Inicio](img/01-base/03-inicio.png)

Las funciones Buscar paciente, Documentos en la red y Publicar IPS se describen en sus propios
capítulos. Mientras no estén instaladas, su botón abre una página que indica que la función
estará disponible próximamente.

![Página de función pendiente](img/01-base/09-pagina-pendiente.png)

## 1.5 Configuración

Solo para administradores. Se abre desde la tarjeta **Configuración** de Inicio o desde el
engranaje en Manejar módulos. Los ajustes están agrupados; a la derecha de cada campo se ve su
valor por defecto. Pulse **Guardar** al final de la página para guardar todos los grupos.

![Configuración](img/01-base/04-configuracion.png)

### General

| Ajuste | Significado | Por defecto |
| --- | --- | --- |
| Etiqueta del menú | Texto de la entrada en el menú Módulos. Recargue OpenEMR para ver el cambio. | PAIO Interoperabilidad DOR |
| Conservación de la auditoría (días) | Los registros de auditoría más antiguos se borran. 0 los conserva todos. | 365 |

### Conexión

| Ajuste | Significado | Por defecto |
| --- | --- | --- |
| URL base | Punto de entrada a la plataforma. Hoy OpenHIM; en producción, la URL del proxy Gazelle. Sin barra final. | `https://169.58.127.30:5000` |
| Ruta del token | Ruta para pedir el token de acceso. | `/auth/token` |
| Ruta FHIR del MPI | Ruta del servidor FHIR del MPI. | `/fhir` |
| Ruta de publicación (ITI-65) | Ruta para publicar documentos. | `/transaction` |
| Ruta de búsqueda (ITI-67) | Ruta para buscar documentos de un paciente. | `/DocumentReference` |
| Ruta de recuperación (ITI-68) | Ruta para descargar un documento. Debe contener `{id}`. | `/documents/{id}` |
| client_id | Identificador del establecimiento en la plataforma. | vacío |
| client_secret | Clave del establecimiento. Se guarda cifrada y nunca se muestra. | vacío |
| Verificar el certificado TLS | Comprueba el certificado del servidor. | desactivado |
| Tiempo máximo de conexión (segundos) | Espera máxima para abrir la conexión. | 10 |
| Tiempo máximo de respuesta (segundos) | Espera máxima para recibir la respuesta completa. | 30 |

**client_secret.** El campo siempre aparece vacío. A la derecha se indica «Configurado» o
«Sin configurar». Si lo deja en blanco al guardar, se conserva la clave guardada. Para
cambiarla, escriba la nueva. Para borrarla, marque «Borrar el valor guardado».

**Certificado TLS.** El laboratorio de prueba usa un certificado que no es de confianza, por eso
la verificación viene desactivada. Actívela en producción.

### Institución

| Ajuste | Significado | Por defecto |
| --- | --- | --- |
| Nombre del país | Se muestra en el título de Inicio. | República Dominicana |
| Nombre del establecimiento | Se muestra en el título de Inicio. | PAIO Hospital - Republica Dominicana |

### Validación

Si un valor no es válido no se guarda nada y el campo se marca en rojo con el motivo. Por
ejemplo, una ruta de recuperación sin `{id}`, una URL que no empieza por `https://` o
`http://`, o un tiempo fuera de rango.

![Error de validación](img/01-base/08-configuracion-validacion.png)

## 1.6 Probar conexión

El botón **Probar conexión** está al final del grupo Conexión. Usa los valores **guardados**:
guarde primero si cambió algo. La prueba:

1. Pide un token nuevo con `client_id` y `client_secret`.
2. Consulta el MPI con `GET {URL base}{Ruta FHIR}/Patient?_count=1`.

Resultados posibles:

| Resultado | Qué significa | Qué revisar |
| --- | --- | --- |
| **Conexión OK** con los tiempos del token y de la consulta | Credenciales y red correctas. | Nada. |
| **La plataforma rechazó las credenciales (HTTP 401)** | El `client_id` o el `client_secret` no son válidos. La tabla muestra el error devuelto (por ejemplo `invalid_client`). | client_id y client_secret. |
| **La plataforma no respondió a tiempo** | El servidor no contestó dentro del tiempo máximo. | URL base, red del servidor y los tiempos máximos que indica el mensaje. |
| **No se pudo conectar con la plataforma** | El nombre o la dirección no responden. | URL base. |
| **Error del certificado TLS** | El certificado no es de confianza. | «Verificar el certificado TLS» y URL base. |
| **La plataforma respondió con HTTP nnn** | La consulta FHIR falló; si el servidor envía un OperationOutcome se muestra en una tabla con gravedad, código, diagnóstico y expresión. | Ruta FHIR (404) o avisar al equipo de la plataforma (5xx). |

Cada mensaje indica el paso (solicitud del token o consulta FHIR), la ruta usada y los ajustes
que conviene revisar.

![Probar conexión correcta](img/01-base/05-probar-conexion-ok.png)

![Credenciales rechazadas](img/01-base/06-probar-conexion-401.png)

![Tiempo agotado](img/01-base/07-probar-conexion-tiempo-agotado.png)

Cada prueba queda registrada en la auditoría del módulo (usuario, fecha, resultado). Nunca se
registran el token ni la clave.

## 1.7 Seguridad

- La clave (`client_secret`) se guarda cifrada con el cifrado de OpenEMR y no se vuelve a
  mostrar.
- El token de acceso dura como máximo 15 minutos, se guarda solo en la sesión del servidor y
  nunca en la base de datos ni en los registros.
- Configuración y Probar conexión requieren permiso de administrador.

## 1.8 Ajustes en la pantalla Globales

Los mismos ajustes, salvo `client_secret`, aparecen también en la pantalla **Globales** del menú **Administrativo**,
sección «PAIO Interoperabilidad DOR». Se recomienda editarlos en la página de Configuración del
módulo, que valida cada valor y permite probar la conexión.
