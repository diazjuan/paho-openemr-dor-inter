# 3. Buscar paciente en el MPI por cédula, Importar y Abrir

La pantalla **Buscar paciente (MPI)** consulta el Índice Maestro de Pacientes (MPI) de la
plataforma nacional por número de cédula. Si el paciente aún no tiene historia clínica en PAIO,
**Importar** la crea con los datos del MPI. Si ya la tiene, **Abrir** la muestra sin crear nada.

La búsqueda por nombre, apellido, fecha de nacimiento y otros filtros, y el botón
«Posibles coincidencias», se describen en el capítulo 4.

## 3.1 Permisos

La pantalla requiere acceso a datos demográficos de pacientes (`patients/demo`). Un usuario sin
ese permiso recibe «Acceso denegado». Cada búsqueda e importación queda registrada en la tabla
de auditoría del módulo (usuario, hora, paciente, resultado), sin el número de cédula.

## 3.2 Cómo se abre

En **Inicio** pulse **Buscar paciente** en la tarjeta **Buscar paciente (MPI)**. La pantalla
se abre en la misma pestaña del módulo.

![Pantalla Buscar paciente (MPI) vacía](img/03-mpi-search/01-buscar.png)

## 3.3 Buscar por cédula

1. Escriba la cédula en el campo **Cédula**. Puede escribirla con o sin guiones
   (`402-6941832-7` o `40269418327`); el módulo quita los guiones y los espacios.
2. Pulse **Buscar**. Con cédula se busca solo por cédula: el módulo envía al MPI
   `GET {URL base}{ruta FHIR del MPI}/Patient?identifier={sistema}|{cédula}`.
3. **Limpiar** vacía el formulario y los resultados.

Si la cédula contiene letras o símbolos no admitidos, aparece «Escriba la cédula: solo dígitos,
se admiten guiones.» y no se envía nada.

Si el MPI no tiene ningún paciente con esa cédula, aparece **Sin resultados**. No es un error.

![Búsqueda sin resultados](img/03-mpi-search/02-sin-resultados.png)

## 3.4 Resultados

La tabla muestra, para cada paciente del MPI:

| Columna | Contenido |
| --- | --- |
| Nombre(s) | Todos los nombres de pila, en el orden del MPI. |
| Apellidos | Primer apellido y, si el MPI lo envía, el segundo apellido. |
| Cédula / identificador | La cédula del sistema configurado. Si el registro no tiene cédula de ese sistema, se muestra el primer identificador tal como lo envía el MPI (por ejemplo un UUID). |
| Sexo, Nacimiento, Provincia | Datos del MPI. |
| ID MPI | Identificador del paciente en el MPI (`Patient.id`). |
| En PAIO | **Sí** si el paciente ya tiene historia clínica en PAIO; **No** en otro caso. |
| Botón | **Importar** (verde) si no está en PAIO; **Abrir** si ya está. |

![Resultado de la búsqueda de la cédula de prueba 40269418327, paciente aún no importado](img/03-mpi-search/03-resultados-importar.png)

Un paciente se considera **En PAIO** cuando se cumple una de estas condiciones, en este orden:

1. Ya fue importado con esa cédula (tabla de enlace del módulo).
2. Ya fue importado con ese ID MPI.
3. Una historia creada a mano en PAIO tiene esa cédula en el campo configurado
   (ajuste «Campo de OpenEMR que guarda la cédula»).

Solo cuentan las cédulas del sistema configurado (ajuste «Sistema del identificador del
paciente»). Un identificador de otro sistema nunca se usa para enlazar.

Cuando un registro no se puede importar, en lugar del botón aparece el motivo:

| Motivo | Qué significa |
| --- | --- |
| El registro del MPI no tiene un identificador del sistema configurado. | El paciente no tiene cédula del sistema configurado; no se puede enlazar de forma segura. |
| El registro del MPI no tiene nombre o primer apellido. | OpenEMR exige nombre y apellido (al menos dos letras). |
| El registro del MPI no tiene la fecha de nacimiento completa. | OpenEMR exige fecha completa (año, mes y día). |
| OpenEMR necesita el sexo Femenino o Masculino; el registro del MPI tiene otro valor. | El MPI envía «other» o «unknown», que OpenEMR no acepta al crear una historia. |

## 3.5 Importar

1. Pulse **Importar** en la fila del paciente.
2. El módulo vuelve a leer el paciente del MPI (`Patient/{ID MPI}`) y muestra los datos que va
   a crear. Revíselos.
3. Pulse **Confirmar importación**, o **Cancelar** para volver a la búsqueda sin crear nada.

![Confirmación de la importación con los datos del MPI](img/20-national-id/04-confirmar-importacion.png)

Al confirmar, el módulo:

- Crea la historia clínica con el servicio de pacientes de OpenEMR, con nombre(s), primer
  apellido, sexo, fecha de nacimiento, dirección, teléfono (móvil o de casa según el MPI) y
  correo electrónico.
- Guarda la cédula en el campo configurado: **Identificación nacional** (`ss`, valor por
  defecto), **ID externo** (`pubpid`) o solo en la tabla del módulo. Con el ajuste «Copiar la
  cédula también en ID externo» (activado por defecto) la cédula va también a **Identificador
  externo**, el número que OpenEMR muestra junto al nombre del paciente (capítulo 20).
- Guarda en la tabla de enlace del módulo (`paio_dor_patient_link`) la cédula con su sistema y
  tipo, el ID MPI, el **segundo apellido** y la fecha de importación.
- Registra la acción en la auditoría.
- Abre la historia clínica del paciente en la pestaña de paciente de OpenEMR.

![Historia clínica abierta después de importar](img/20-national-id/05-historia-importada.png)

### Segundo apellido

El segundo apellido se toma solo de la extensión **SegundoApellidoDO** del nombre en el MPI
(guía nacional 0.2.2). El apellido nunca se divide: un primer apellido compuesto como
«Pérez de la Rosa» se guarda completo como primer apellido. Si el MPI no envía la extensión, el
segundo apellido queda vacío. La URL de la extensión es un ajuste («URL de la extensión del
segundo apellido») con el valor de la guía por defecto.

### Sin duplicados

- La confirmación vuelve a comprobar si el paciente ya está en PAIO. Si alguien lo importó
  entre la búsqueda y la confirmación, el módulo abre esa historia y no crea otra.
- Dos importaciones simultáneas de la misma cédula se ordenan: la segunda espera a la primera
  y abre la historia creada.
- La tabla de enlace no admite dos filas para la misma historia ni para la misma cédula.
- La historia y el enlace se crean juntos: si uno falla, no queda ninguno.

## 3.6 Abrir

En una búsqueda posterior de la misma cédula la columna **En PAIO** muestra **Sí** y el botón
es **Abrir**. Abrir muestra la historia existente en la pestaña de paciente. No crea nada ni
cambia datos.

![Segunda búsqueda: el paciente ya está en PAIO y el botón es Abrir](img/03-mpi-search/06-resultados-abrir.png)

## 3.7 Errores

Si la plataforma no responde o responde con error, la pantalla muestra un recuadro rojo:

| Situación | Mensaje |
| --- | --- |
| Faltan ajustes de conexión | «La configuración de conexión está incompleta» y el nombre de los ajustes a completar. |
| Red, tiempo agotado o certificado | El paso (token o consulta FHIR), la ruta y los ajustes a revisar. |
| HTTP 401 o 403 | La plataforma rechazó las credenciales o el token. Revise client_id y client_secret. El módulo pide un token nuevo una vez antes de mostrar el error. |
| HTTP 404 | Al leer un paciente: «Paciente no encontrado en el MPI». En la búsqueda: la ruta FHIR del MPI no existe. |
| HTTP 400 o 422 | Tabla con severidad, código, diagnóstico y expresión del OperationOutcome. |
| HTTP 500, 501 o 502 | El código, el detalle y la solicitud y hora que debe informar al equipo de la plataforma. |

Cada error queda en la auditoría del módulo.

## 3.8 Ajustes que usa esta pantalla

Se editan en **Configuración**, grupo **Paciente**:

| Ajuste | Valor por defecto | Para qué sirve |
| --- | --- | --- |
| Sistema del identificador del paciente | `https://digital.msp.gob.do/fhir/sid/cedula` | Sistema de la cédula en la búsqueda y al enlazar. |
| Tipo de identificador del paciente | `CED` | Tipo que se guarda con el enlace cuando el MPI no lo envía. |
| Campo de OpenEMR que guarda la cédula | `ss` (Identificación nacional) | Dónde guarda la historia importada la cédula. |
| Copiar la cédula también en ID externo | Activado | Escribe la cédula también en `pubpid` y busca la historia también por ese campo. |
| URL de la extensión del segundo apellido | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/SegundoApellidoDO` | De dónde se lee el segundo apellido. |

También usa los ajustes de **Conexión** (URL base, ruta FHIR del MPI, credenciales, TLS y
tiempos de espera).

## 3.9 Direcciones internas del MPI

El MPI de prueba devuelve en `Bundle.link.url` y en `entry.fullUrl` direcciones del servidor
interno (`http://...:8080/fhir/...`). El módulo no las usa nunca: cualquier consulta posterior
se construye con la URL base configurada y el `Patient.id`.

## 3.10 Datos de prueba

Las capturas usan el paciente de prueba del MPI con cédula `40269418327` (ID MPI 1674), que no
corresponde a una persona real.
