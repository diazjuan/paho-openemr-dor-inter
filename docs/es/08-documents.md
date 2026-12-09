# 8. Documentos en la red

La pantalla **Documentos en la red** muestra los documentos clínicos que la red nacional tiene
publicados para un paciente de PAIO: resúmenes del paciente (IPS) e informes de laboratorio
(LAB). **Ver** abre cada documento en forma legible, con el PDF del laboratorio dentro de la
página.

Adjuntar un documento a la historia clínica, el aviso «Nuevo» y la importación de elementos de
un IPS se describen en los capítulos 9 y 15.

## 8.1 Permisos

La pantalla, la vista del documento y el PDF requieren acceso a datos clínicos del paciente
(`patients/med`). Un usuario sin ese permiso recibe «Acceso denegado». Cada búsqueda, cada
documento abierto y cada PDF mostrado quedan en la auditoría del módulo (usuario, hora,
paciente, resultado), sin el número de cédula.

## 8.2 Cómo se abre

En **Inicio** pulse **Ver documentos** en la tarjeta **Documentos en la red**.

## 8.3 Elegir el paciente y buscar

1. En **Paciente** elija el paciente. La lista muestra los pacientes importados desde el MPI
   (capítulo 3), con su cédula.
2. Pulse **Buscar documentos**.

El módulo consulta el registro de documentos de la red (transacción ITI-67):

```
GET {URL base}{ruta de búsqueda}?patient.identifier={sistema}|{cédula}&status={estado}&type={tipos}
```

- La clave de búsqueda es la **cédula** del paciente con su sistema, no el ID MPI.
- `type` lleva un código LOINC por cada tipo de documento activado en Configuración, separados
  por coma: IPS `60591-5`, LAB `11502-2` (también ECR `68991-9` y ONCO `115562-1` si se
  activan).
- `status` es el filtro de estado de Configuración. Con «Vigentes y reemplazados» el módulo
  hace dos consultas (`current` y `superseded`), porque la plataforma no acepta los dos valores
  en una sola.

Debajo del botón se recuerdan los tipos y el estado que se están consultando.

Una historia que no fue importada del MPI también se puede abrir con
`documents/index.php?pid={pid}` si su cédula está en el campo configurado («Campo de OpenEMR que
guarda la cédula»). Si el paciente no tiene cédula, aparece «Este paciente no tiene
identificador nacional. Importe primero el paciente desde el MPI.».

## 8.4 La lista

![Los 4 informes de laboratorio de la cédula de prueba 40269418327](img/08-documents/01-lista-lab.png)

| Columna | Contenido |
| --- | --- |
| Tipo de documento | Resumen del paciente (IPS), Informe de laboratorio (LAB), u otro tipo con su código. |
| Fecha | Fecha del documento (`DocumentReference.date`) en la hora del servidor. Los más recientes primero. |
| Organización emisora | Establecimiento o laboratorio que publicó el documento. |
| Estado | **Vigente** (`current`), **Reemplazado** (`superseded`) o **Registrado por error**. |
| Ver | Abre el documento. |

Si la red no tiene documentos para el paciente aparece **Sin resultados**. No es un error.

### Organización emisora

El registro de la red de prueba no envía el autor ni el custodio en la entrada del índice. Para
mostrar la organización, el módulo lee el documento (ITI-68) y toma el nombre de la
organización custodia de la `Composition`. Lo guarda, de modo que cada documento se lee una sola
vez. El ajuste «Documentos leídos para conocer la organización emisora» (por defecto 20, 0 lo
desactiva) limita cuántos documentos se leen en cada búsqueda.

### Registro de documentos vistos

Cada documento de la lista queda registrado en la tabla del módulo `paio_dor_document_seen`
para esa historia, con la fecha de la primera vez que se listó. El capítulo 9 usa ese registro
para marcar los documentos nuevos.

## 8.5 Ver documento

**Ver** recupera el documento de la red (transacción ITI-68):

```
GET {URL base}{ruta de recuperación}   con {id} = ID de documento
```

El ID de documento se toma de `content.attachment.url` de la entrada del índice. La dirección
que trae la plataforma nunca se llama: el módulo toma solo el identificador y arma la dirección
con la URL base y la ruta de recuperación de Configuración. Si una dirección apunta a puertos
internos (8080, 8083 a 8087), tampoco se usa.

Solo se puede abrir un documento que apareció en la lista de ese paciente.

La vista muestra:

- **Encabezado**: título, tipo, fecha, estado, organización emisora, autor, paciente y perfil
  del documento (por ejemplo `BundleNPSDO` o `BundleLabDO`).
- **Identificadores de la plataforma** (desplegable): ID MPI, ID de índice
  (DocumentReference), ID del Bundle (repositorio) e ID de documento (recuperación). Son cuatro
  identificadores distintos y el módulo los guarda por separado.
- **Una sección por cada sección de la Composition**, con su texto y sus entradas.
- **Otros recursos del documento**, si los hay fuera de las secciones.

### Informe de laboratorio (LAB)

La sección «Informe de laboratorio» muestra el DiagnosticReport: estado, fechas, **conclusión**
y archivo adjunto. Si el informe trae resultados (Observation), aparecen debajo con su valor,
unidad y rango de referencia. Algunos laboratorios envían solo el PDF, sin resultados.

![Informe de laboratorio con la conclusión del DiagnosticReport](img/08-documents/02-ver-lab.png)

La sección «Documento PDF» (código `99999-9`) muestra el PDF dentro de la página.
**Descargar PDF** lo guarda en el equipo.

![PDF de Amadita Laboratorio Clínico dentro de la página](img/08-documents/03-ver-lab-pdf.png)

El aviso en inglés sobre los permisos del archivo lo pone el visor de PDF del navegador; su
idioma depende del navegador, no del módulo.

### Resumen del paciente (IPS)

Un IPS muestra sus tres secciones obligatorias: **condiciones** (problemas), **medicamentos** y
**alergias**, y cualquier otra sección que traiga (vacunas, resultados, signos vitales). Cada
entrada aparece como texto: diagnóstico con su código, estado clínico y de verificación,
inicio; medicamento con su código ATC, estado y dosis; alergia con su tipo, criticidad y
reacción.

![Documentos del paciente de ejemplo de la guía (cédula 00019980317)](img/08-documents/04-lista-ips.png)

![IPS de ejemplo de la guía con sus secciones de condiciones, medicamentos y alergias](img/08-documents/05-ver-ips.png)

### Recursos no reconocidos

Un recurso de un tipo que el módulo no resume no se pierde: aparece como «Recurso no reconocido:
JSON sin procesar», en un bloque desplegable con su contenido.

## 8.6 Seguridad del contenido recibido

Los documentos vienen de otras instituciones y se tratan como contenido no confiable:

- Todo se muestra como texto. El HTML de los textos narrativos se convierte en texto; ningún
  HTML del documento se inserta en la página.
- El PDF se entrega con tipo `application/pdf` y `Content-Disposition` (`inline` para verlo,
  `attachment` para descargarlo), nunca como página web.
- El módulo no guarda el contenido de los documentos; cada vista los vuelve a pedir a la red.

## 8.7 Errores

| Situación | Mensaje |
| --- | --- |
| Faltan ajustes de conexión | «La configuración de conexión está incompleta» y el nombre de los ajustes a completar. |
| Red, tiempo agotado o certificado | El paso, la ruta y los ajustes a revisar. |
| HTTP 401 o 403 | La plataforma rechazó las credenciales o el token. El módulo pide un token nuevo una vez y repite la consulta antes de mostrar el error. |
| HTTP 404 en la recuperación | «Documento no encontrado en el repositorio.» |
| HTTP 404 en la búsqueda | La ruta de búsqueda no existe; revise «Ruta de búsqueda (ITI-67)». |
| HTTP 400 o 422 | Tabla con severidad, código, diagnóstico y expresión del OperationOutcome. Por ejemplo «status no reconocido para DocumentReference.». |
| HTTP 500, 501 o 502 | El código y la solicitud y hora que debe informar al equipo de la plataforma. |
| Documento que no está en la lista del paciente | «El documento no está en la lista de este paciente. Abra la lista de nuevo.» |

Cada error queda en la auditoría del módulo.

## 8.8 Ajustes que usa esta pantalla

En **Configuración**, grupo **Recepción**:

| Ajuste | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| Tipos de documento listados | IPS y LAB | Tipos que se piden en la búsqueda (`type`). |
| Filtro de estado | Solo vigentes (`current`) | Estado que se pide en la búsqueda (`status`). |
| Documentos leídos para conocer la organización emisora | 20 | Lecturas ITI-68 por búsqueda cuando el índice no trae la organización. 0 lo desactiva. |

También usa, en **Conexión**, la URL base, «Ruta de búsqueda (ITI-67)» (`/DocumentReference`),
«Ruta de recuperación (ITI-68)» (`/documents/{id}`), las credenciales, TLS y los tiempos de
espera; y en **Paciente**, el sistema del identificador y el campo que guarda la cédula.

## 8.9 Datos de prueba

Las capturas usan datos de prueba de la red de la Conectatón:

- Cédula `40269418327` (ID MPI 1674): 4 informes de laboratorio publicados el 25 y el 30 de
  noviembre de 2026; el informe `cdbf8eb2...` es de Amadita Laboratorio Clínico y trae un PDF.
- Cédula `00019980317`: paciente de los ejemplos de la guía nacional, con IPS publicados por la
  colección de ejemplos. No está en el MPI; su historia de prueba se creó a mano en PAIO con la
  cédula en el campo Identificación nacional (`ss`), copiada también en Identificador externo.

Ninguno corresponde a una persona real.
