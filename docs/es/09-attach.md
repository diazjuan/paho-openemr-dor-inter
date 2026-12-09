# 9. Adjuntar documentos recibidos

Cuando un profesional abre un paciente que tiene documentos en la red nacional, PAIO le avisa
cuántos son nuevos desde la última atención y le deja elegir cuáles entran en la historia
clínica. Nada se guarda en la historia sin que el profesional lo pida.

- **Aviso de documentos nuevos** al pulsar **Abrir** (capítulo 3) y en **Documentos en la red**
  (capítulo 8).
- Marca **Nuevo** en cada documento que no se había visto en una atención anterior.
- **Adjuntar a la historia** guarda el PDF del documento, o un resumen generado cuando el
  documento no trae PDF, en los **Documentos** del paciente de OpenEMR.
- Un documento no se puede adjuntar dos veces al mismo paciente: el botón muestra **Ya
  adjuntado** con la fecha y el usuario.
- Cada acción queda en la auditoría del módulo.

Todos los datos de las capturas son datos de prueba del laboratorio de la plataforma.

## 9.1 Permisos

| Acción | Permiso de OpenEMR |
| --- | --- |
| Ver el aviso de documentos nuevos al Abrir | `patients/demo` para Abrir y `patients/med` para consultar los documentos. Sin `patients/med` la historia se abre sin aviso. |
| Documentos en la red, Ver documento, Adjuntar a la historia | `patients/med` |

Adjuntar es siempre un envío de formulario protegido con el token CSRF de OpenEMR. Un envío sin
token válido se rechaza y no guarda nada.

## 9.2 Aviso de documentos nuevos al Abrir

1. Busque el paciente en **Buscar paciente** (capítulo 3) y pulse **Abrir**.
2. El módulo compara los datos demográficos (capítulo 5) y consulta los documentos del paciente
   en la red (ITI-67, la misma consulta de **Documentos en la red**).
3. Si hay documentos que no se habían visto antes, aparece el aviso
   **«N documentos nuevos en la red desde la última atención»** con el botón **Ver
   documentos**. En ese caso la historia no se abre sola: pulse **Abrir historia clínica**
   cuando haya leído el aviso.

![Aviso al Abrir: 5 documentos nuevos en la red desde la última atención](img/09-attach/01-aviso-abrir.png)

Si no hay documentos nuevos, no aparece aviso y la historia se abre sola, como antes.

Si la plataforma no responde, el aviso dice «No se pudieron consultar los documentos de este
paciente en la red. Revise Documentos en la red.» y la historia se abre igual. El error queda en
la auditoría.

### Qué cuenta como nuevo

Cada **Abrir** empieza una atención. Un documento es **Nuevo** cuando el módulo lo vio por
primera vez para ese paciente en la atención actual:

- La primera vez que se abre un paciente, todos sus documentos en la red son nuevos.
- Al abrirlo de nuevo, solo son nuevos los documentos publicados desde la atención anterior.
- Durante la misma atención, la lista de **Documentos en la red** sigue marcando como nuevos
  los documentos que trajo el aviso.
- Si un paciente nunca se abrió con **Abrir**, en **Documentos en la red** son nuevos los
  documentos que aparecen por primera vez en esa búsqueda.

## 9.3 Marca «Nuevo» en Documentos en la red

**Ver documentos** en el aviso abre **Documentos en la red** con el paciente ya buscado. El
mismo aviso aparece encima de la lista y cada documento nuevo lleva la marca **Nuevo** junto al
tipo de documento.

![Lista con la marca Nuevo y el botón Adjuntar a la historia](img/09-attach/02-lista-nuevos.png)

## 9.4 Adjuntar a la historia

En la lista, cada documento tiene el botón **Adjuntar a la historia**:

1. Pulse **Adjuntar a la historia** en la fila del documento.
2. El módulo descarga el documento de la red (ITI-68) y lo guarda en los **Documentos** del
   paciente con el servicio de documentos de OpenEMR, en la categoría configurada
   (por defecto **Red Nacional**).
3. La pantalla de resultado muestra el archivo, la categoría, el usuario y la hora.

![El PDF del informe de laboratorio guardado en la categoría Red Nacional](img/09-attach/03-pdf-adjuntado.png)

Qué se guarda:

| Documento | Archivo guardado |
| --- | --- |
| Con PDF (por ejemplo un informe de laboratorio LAB) | El PDF tal como vino en el documento, sin cambios. Nombre: `LAB-{fecha}-{id}.pdf`. |
| Sin PDF (por ejemplo un resumen del paciente IPS) | Un resumen generado a partir del documento: encabezado, secciones y entradas, los mismos datos que muestra **Ver documento**. Nombre: `IPS-{fecha}-{id}-resumen.pdf` (o `.txt`, según Configuración). |

La fecha del nombre es la fecha del documento y el id son los primeros 8 caracteres del
identificador de recuperación del documento.

En **Ver documento** (capítulo 8) los mismos botones aparecen bajo el encabezado:

- **Adjuntar el PDF a la historia** cuando el documento trae PDF.
- **Adjuntar un resumen** para guardar además un resumen del mismo documento.
- **Adjuntar a la historia (resumen)** cuando el documento no trae PDF.

Desde la pantalla de resultado:

- **Abrir los Documentos del paciente** abre la pantalla **Documentos** de OpenEMR en la pestaña
  del paciente.
- **Volver a la lista** repite la búsqueda del paciente.
- **Ver documento** abre el documento recibido.

### Resumen de un IPS

![Un IPS sin PDF guardado como resumen en PDF](img/09-attach/07-ips-resumen.png)

El resumen es un archivo nuevo escrito por PAIO. La última línea dice «Resumen generado por
PAIO a partir del documento recibido de la red nacional.». El texto del documento se copia como
texto; nada del documento recibido se interpreta como código.

## 9.5 Ya adjuntado: sin duplicados

Un documento se adjunta una sola vez por paciente y por clase de archivo (PDF o resumen). Después
de adjuntarlo, la fila muestra **Ya adjuntado** con la fecha y el usuario, en lugar del botón.

![La fila del informe adjuntado muestra Ya adjuntado, fecha y usuario](img/09-attach/04-lista-ya-adjuntado.png)

Si alguien intenta adjuntarlo otra vez (por ejemplo desde otra ventana abierta antes, o dos
clics a la vez), el módulo no guarda un segundo archivo y responde:

![Segundo intento rechazado: Este documento ya está en la historia](img/09-attach/05-segundo-adjunto-rechazado.png)

La regla la aplica la base de datos (clave única por paciente, documento y clase de archivo),
así que vale también con varios usuarios al mismo tiempo. Si guardar el archivo falla, el
registro se libera y se puede intentar de nuevo.

## 9.6 El archivo en los Documentos del paciente

En la historia del paciente, menú **Documentos**, la categoría **Red Nacional** contiene los
archivos adjuntados, con la fecha en que se adjuntaron. Se ven, descargan y gestionan como
cualquier otro documento de OpenEMR.

![Documentos del paciente: categoría Red Nacional con el PDF y el resumen del laboratorio](img/09-attach/06-documentos-paciente.png)

El módulo no escribe en la carpeta de documentos directamente: usa el servicio de documentos de
OpenEMR, así que se respetan el método de almacenamiento y el cifrado configurados en la
instalación.

## 9.7 Configuración

En **Configuración**, grupo **Recepción**:

| Opción | Por defecto | Uso |
| --- | --- | --- |
| Categoría de Documentos de OpenEMR | Red Nacional | Categoría donde se guardan los PDF y resúmenes. La categoría «Red Nacional» se crea al instalar el módulo si no existe. Si se escribe otro nombre y no existe, se crea la primera vez que se adjunta un documento. |
| Formato del resumen generado | Archivo PDF | Formato del resumen de un documento sin PDF: **Archivo PDF** o **Archivo de texto**. |
| Mostrar documentos nuevos de la red al Abrir | Activado | Con la opción desactivada, **Abrir** no consulta los documentos (una consulta menos a la plataforma) y no muestra aviso. La marca **Nuevo** sigue en **Documentos en la red**. |

![Opciones del grupo Recepción](img/09-attach/08-configuracion-recepcion.png)

## 9.8 Auditoría

Cada acción escribe una fila en la auditoría del módulo (`paio_dor_audit`) con fecha y hora,
usuario, paciente e identificador del documento:

| Acción | Resultado | Mensaje |
| --- | --- | --- |
| `document_attach` | ok | `kind pdf, OpenEMR document 15, category Red Nacional` |
| `document_attach` | error | `refused: already attached, kind pdf` (segundo intento) |
| `document_attach` | error | Tipo de error y código HTTP cuando falla la plataforma o el guardado |
| `documents_new_check` | ok | `ITI-67, 5 document(s), 5 new` (aviso al Abrir) |

La auditoría no guarda tokens, contraseñas ni el contenido de los documentos.

## 9.9 Mensajes de error

| Mensaje | Causa | Qué hacer |
| --- | --- | --- |
| «El documento no se adjuntó a la historia. Solicitud no válida» | El documento no está en la lista de este paciente. | Vuelva a buscar los documentos del paciente y adjunte desde la lista. |
| «El documento no se adjuntó a la historia. La recuperación del documento (ITI-68) respondió con HTTP …» | La plataforma no entregó el documento. | Ver la tabla de errores del capítulo 8. |
| «El documento no se adjuntó a la historia. Error inesperado» | OpenEMR no pudo guardar el archivo o crear la categoría. | Revise el registro de errores de OpenEMR (líneas `[PAIO DOR] document_attach`). |

## 9.10 Datos que guarda el módulo

| Tabla | Contenido |
| --- | --- |
| `paio_dor_attachment` | Paciente, identificador del documento, clase (pdf o resumen), id del documento de OpenEMR, categoría, nombre del archivo, usuario y hora. Una fila por paciente, documento y clase. |
| `paio_dor_care_start` | Hora del último **Abrir** de cada paciente; marca el inicio de la atención para el aviso de documentos nuevos. |
| `paio_dor_document_seen` | (capítulo 8) Primera vez que cada documento se listó para el paciente. |

Las tablas no se borran al desactivar o desinstalar el módulo.
