# 4. Buscar paciente en el MPI por nombre, fecha de nacimiento y otros filtros; Posibles coincidencias

Este capítulo completa el capítulo 3. La pantalla **Buscar paciente (MPI)** permite buscar sin
cédula, con nombre, apellido, fecha de nacimiento y los filtros de **Más filtros**, y pedir al MPI
**Posibles coincidencias ($match)**. Los resultados usan los mismos botones **Importar** y
**Abrir** descritos en el capítulo 3.

Los permisos son los del capítulo 3 (`patients/demo`). Cada búsqueda y cada consulta de
coincidencias queda en la tabla de auditoría del módulo con los nombres de los campos usados y el
número de resultados, sin los valores escritos.

## 4.1 El formulario

![Formulario completo con Más filtros abierto](img/04-mpi-search-filters/01-formulario-completo.png)

Primera fila:

| Campo | Qué escribir | Parámetro enviado al MPI |
| --- | --- | --- |
| **Cédula** | Con o sin guiones (`402-6941832-7`). | `identifier={sistema}\|{cédula}` |
| **Nombre(s)** | Uno o más nombres, por ejemplo `María Altagracia`. | `given` |
| **Apellido (empieza por)** | El primer apellido completo o su comienzo: `bundl` encuentra `bundless` y `bundle 3`. | `family` |
| **Fecha de nacimiento** | Formato `dd/mm/aaaa`, por ejemplo `25/01/2001`. También se acepta `aaaa-mm-dd`. | `birthdate=2001-01-25` |

**Más filtros** abre una segunda fila. **Menos filtros** la cierra. Si alguno de estos campos
tiene un valor, la fila queda abierta después de buscar, para que el filtro en uso siempre se vea.

| Campo | Qué escribir | Parámetro enviado al MPI |
| --- | --- | --- |
| **Sexo** | Elija Femenino, Masculino, Otro o Desconocido. «Todos» no filtra. | `gender` |
| **Provincia** | Escriba o elija la provincia de la lista (las 31 provincias y el Distrito Nacional). Se acepta cualquier texto, porque el MPI guarda la provincia como texto libre. | `address-state` |
| **Teléfono** | Solo dígitos, de 7 a 15. El módulo quita espacios, guiones y paréntesis. | `phone` |
| **Correo electrónico** | Una dirección válida. | `email` |

Botones:

- **Buscar**: consulta `GET {URL base}{ruta FHIR del MPI}/Patient` con los campos llenos.
- **Posibles coincidencias ($match)**: ver 4.4.
- **Limpiar**: vacía el formulario y los resultados.

Los nombres, apellidos y provincias admiten letras (con tildes y ñ), dígitos, espacios, puntos,
apóstrofos y guiones. Las comas, barras verticales y otros símbolos se rechazan, porque en una
búsqueda FHIR cambian el sentido de la consulta. Un campo con un valor no válido muestra el motivo
debajo del campo y no se envía nada.

## 4.2 La regla de campos mínimos

- **Con cédula** se busca solo por cédula. Los demás campos se ignoran en la búsqueda.
- **Sin cédula** hay que llenar al menos **2** campos (valor por defecto). Los campos se combinan
  con «y»: el MPI devuelve solo los pacientes que cumplen todos.

Si faltan campos aparece «Sin cédula, complete al menos 2 campos. No se envió nada al MPI.» y no se
hace ninguna consulta. La regla vale también para **Posibles coincidencias**.

![Regla de campos mínimos](img/04-mpi-search-filters/02-regla-campos-minimos.png)

El número mínimo se cambia en **Configuración**, grupo «Búsqueda en el MPI», «Campos mínimos sin
cédula» (de 1 a 7).

## 4.3 Resultados

Sobre la tabla se muestra el número de resultados y los criterios usados, por ejemplo
«3 resultado(s) en el MPI · Apellido empieza por "bundl" y Nacimiento 25/01/2001».

![Resultados de Apellido "bundl" y fecha 25/01/2001](img/04-mpi-search-filters/03-resultados-apellido-nacimiento.png)

Las columnas son las del capítulo 3, más **Documentos en la red**: el número de documentos del
paciente publicados en la red nacional. El conteo usa la misma consulta que la pantalla
«Documentos en la red» (tipos de documento y filtro de estado de **Configuración**, grupo
«Recepción»). Un guion (`-`) indica que no se contó; pase el ratón sobre él para ver el motivo:

- el registro del MPI no tiene cédula del sistema configurado (los documentos se buscan por ella);
- la consulta de documentos falló (se registra en la auditoría como `mpi_documents_count`);
- el resultado está más allá de los primeros 20 (cada conteo es una consulta más a la plataforma).

Un registro del MPI sin cédula del sistema configurado (por ejemplo el MPI 1673, que tiene un
identificador UUID) no se puede importar; la fila muestra el motivo en lugar de **Importar**.

## 4.4 Posibles coincidencias ($match)

**Posibles coincidencias ($match)** pide al MPI los pacientes que se parecen a los datos del
formulario, aunque no coincidan exactamente. El módulo envía `POST {URL base}{ruta FHIR del
MPI}/$match` con un recurso `Parameters`:

- `resourceType` = `Patient`;
- `resource` = un `Patient` (perfil PatientDO) con los campos llenos: cédula con su tipo, nombre(s),
  apellido, sexo, fecha de nacimiento, teléfono, correo y provincia.

En esta consulta el apellido se compara completo, no por su comienzo.

La tabla agrega la columna **Puntaje**: el grado de parecido que calcula el MPI (de 0 % a 100 %)
y, entre paréntesis, su calificación (segura, probable, posible, no coincide). Los candidatos
vienen ordenados por el MPI, del más parecido al menos parecido. Si el MPI no envía puntaje, la
celda queda vacía.

![Posibles coincidencias con puntaje](img/04-mpi-search-filters/04-posibles-coincidencias.png)

**Importar** y **Abrir** funcionan igual que en una búsqueda normal.

## 4.5 Errores

Los errores se muestran como en el capítulo 3:

- sin conexión o tiempo de espera agotado: el paso, la ruta y el ajuste que conviene revisar;
- HTTP 401 o 403: credenciales o token;
- HTTP 400 o 422: la tabla del OperationOutcome del MPI (severidad, código, diagnóstico,
  expresión);
- HTTP 500, 501 o 502: el código, el diagnóstico y la solicitud (`POST /fhir/$match` o
  `GET /fhir/Patient?...`) con la hora, para informar al equipo de la plataforma.

## 4.6 Ajustes

En **Configuración**, grupo «Búsqueda en el MPI»:

| Ajuste | Valor por defecto | Efecto |
| --- | --- | --- |
| Campos mínimos sin cédula | 2 | Regla de 4.2. |
| Mostrar el botón Posibles coincidencias ($match) | Sí | Si se desactiva, el botón no aparece. |
| Mostrar la columna de documentos en la red | Sí | Si se desactiva, la columna no aparece y no se hacen las consultas de conteo. |

## 4.7 Datos de prueba

Las capturas usan los pacientes de prueba del entorno de la plataforma (MPI 1672, 1673 y 1674,
nacidos el 25/01/2001). No son datos reales.
