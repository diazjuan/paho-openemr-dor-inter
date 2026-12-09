# 2. Configuración

La página **Configuración** reúne los ajustes que cada establecimiento (staging, hospital1,
hospital2 y hospital3) revisa o completa. Los valores por defecto siguen la Guía FHIR de República
Dominicana 0.2.2 y la colección Postman de los organizadores.

La página muestra solo los ajustes que un establecimiento suele cambiar. Los ajustes técnicos
(rutas de la plataforma, sistemas de identificadores, límites de los PDF, reglas de recepción,
búsqueda en el MPI, códigos ATC) siguen la guía y no se muestran: conservan su valor y funcionan
igual (sección 2.12).

Solo los administradores (`admin/super`) pueden abrirla. Se abre desde la tarjeta
**Configuración** de Inicio o desde el engranaje del módulo en **Módulos > Manejar módulos**.

La página se simplificó tras la revisión del responsable del proyecto (8 de diciembre de 2026,
capítulo 21).

![Configuración completa](img/21-configuracion/01-configuracion.png)

## 2.1 Cómo se usa

- Los botones de la parte superior llevan a cada grupo: General, Conexión, Institución, Paciente,
  Identidad del profesional, IPS (resumen del paciente) y Recepción.
- A la derecha de cada campo se ve su valor por defecto («Por Defecto»).
- Las opciones cerradas se eligen en una lista desplegable o con casillas: no se puede escribir
  un valor fuera de la lista.
- **Guardar**, abajo, guarda todos los grupos a la vez. **Cancelar** descarta los cambios.
  Guardar solo cambia los ajustes que se ven en la página.
- **Restaurar valores por defecto**, al pie de cada grupo, devuelve los ajustes visibles de ese
  grupo a los valores de la guía. Pide confirmación. Los demás grupos y los ajustes que no se
  muestran no cambian. Los cambios sin guardar de la página se pierden. La clave `client_secret`
  se conserva. Cada restauración queda en la auditoría del módulo con el usuario, el grupo y los
  ajustes que cambiaron.

![Grupo restaurado](img/21-configuracion/08-restaurado.png)

Los valores por defecto están en el módulo, no en la base de datos. Una instancia nueva funciona
con ellos hasta que el administrador guarda la Configuración; desde ese momento los valores
guardados son los de esa instancia.

## 2.2 Validación

Al guardar, cada valor visible se revisa:

| Tipo de ajuste | Regla |
| --- | --- |
| URL | Empieza por `https://` o `http://`, tiene servidor y no lleva `?` ni `#`. |
| Sistema de identificador (URI) | URL `https://` o `http://`, o `urn:oid:...`, o `urn:uuid:...`. Sin espacios. Se guarda tal cual, porque la plataforma compara el sistema letra por letra. |
| Número | Entero dentro del rango indicado en las tablas de este capítulo. |
| Lista | Uno de los valores de la lista. |
| Casillas múltiples | Al menos una marcada cuando el ajuste es obligatorio. |

Si algún valor no es válido no se guarda nada. Arriba aparece «No se guardó nada. Corrija los
campos marcados.» y cada campo con error muestra el motivo en rojo.

![Error de validación en Conexión](img/21-configuracion/06-validacion.png)

Con valores válidos aparece «Configuración guardada.» y la página muestra lo guardado.

![Configuración guardada](img/21-configuracion/07-guardado.png)

## 2.3 General

![Grupo General](img/21-configuracion/grupo-general.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Etiqueta del menú | Texto de la entrada en el menú Módulos. | PAIO Interoperabilidad DOR | Si el establecimiento quiere otro nombre en el menú. Recargue OpenEMR para verlo. |
| Conservación de la auditoría (días) | Los registros de auditoría más antiguos que este plazo se borran. 0 los conserva todos. Rango 0 a 3650. | 365 | Según la política de conservación del establecimiento. |

## 2.4 Conexión

![Grupo Conexión](img/21-configuracion/grupo-connection.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| URL base | Proxy Gazelle de la plataforma nacional, delante de OpenHIM. Es la misma para todos los hospitales. Sin barra final. | `https://gazelle.racsel.org:11001` | Solo si los organizadores cambian el proxy. |
| client_id | Identificador del establecimiento en la plataforma. | vacío | Al instalar: lo entregan los organizadores. |
| client_secret | Clave del establecimiento. Se guarda cifrada y nunca se muestra. | vacío | Al instalar o cuando los organizadores la renueven. |
| Tiempo máximo de conexión (segundos) | Espera máxima para abrir la conexión. Rango 1 a 120. | 10 | Si la red del establecimiento es lenta. |
| Tiempo máximo de respuesta (segundos) | Espera máxima para recibir la respuesta completa. Rango 1 a 600. | 30 | Si las publicaciones grandes se cortan por tiempo. |

**client_secret.** El campo siempre aparece vacío. A la derecha se indica «Configurado» o
«Sin configurar». Si lo deja en blanco al guardar, se conserva la clave guardada. Para cambiarla,
escriba la nueva. Para borrarla, marque «Borrar el valor guardado».

Las rutas de la plataforma (token, FHIR, ITI-65, ITI-67, ITI-68) y la verificación del certificado
TLS no se muestran. Siguen la colección Postman de los organizadores; el certificado del
laboratorio de prueba no es de confianza, por eso la verificación viene desactivada.

## 2.5 Probar conexión

El botón **Probar conexión** está al final del grupo Conexión. Usa los valores **guardados**:
guarde primero si cambió algo. La prueba:

1. Pide un token nuevo con `client_id` y `client_secret`.
2. Consulta el MPI con `GET {URL base}{Ruta FHIR del MPI}/Patient?_count=1`.

| Resultado | Qué significa | Qué revisar |
| --- | --- | --- |
| **Conexión OK** con los tiempos del token y de la consulta | Credenciales y red correctas. | Nada. |
| **La plataforma rechazó las credenciales (HTTP 401)** | El `client_id` o el `client_secret` no son válidos. La tabla muestra el error devuelto (por ejemplo `invalid_client`). | client_id y client_secret. |
| **La plataforma no respondió a tiempo** | El servidor no contestó dentro del tiempo máximo. | URL base, red del servidor y los tiempos máximos que indica el mensaje. |
| **No se pudo conectar con la plataforma** | El nombre o la dirección no responden. | URL base. |
| **Error del certificado TLS** | El certificado no es de confianza. | URL base; avise al responsable técnico (verificación del certificado, sección 2.12). |
| **La plataforma respondió con HTTP nnn** | La consulta FHIR falló; si el servidor envía un OperationOutcome se muestra en una tabla con gravedad, código, diagnóstico y expresión. | Avise al responsable técnico (404, ruta FHIR) o al equipo de la plataforma (5xx). |

Cada mensaje indica el paso (solicitud del token o consulta FHIR), la ruta usada y los ajustes que
conviene revisar. Cada prueba queda en la auditoría del módulo (usuario, fecha, resultado). Nunca
se registran el token ni la clave.

![Probar conexión correcta](img/21-configuracion/02-probar-conexion.png)

![Credenciales rechazadas](img/01-base/06-probar-conexion-401.png)

![Tiempo agotado](img/01-base/07-probar-conexion-tiempo-agotado.png)

## 2.6 Institución

![Grupo Institución](img/21-configuracion/grupo-institution.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Nombre del país | Se muestra en el título de Inicio. | República Dominicana | Si el módulo se usa en otro país. |
| Valor del identificador de la organización | Código de este establecimiento. | vacío | Al instalar. Obligatorio antes de publicar. Cada hospital tiene el suyo. |
| Valor del emisor (sourceId) | Código del establecimiento que envía, en cada publicación. | vacío | Al instalar. Obligatorio antes de publicar. Cada hospital tiene el suyo. |

**Nombre del establecimiento.** El módulo toma el nombre de **Administrativo > Clínica > Centros** de
OpenEMR: el centro marcado como entidad comercial principal o, si no hay, el primer centro
activo. Ese nombre aparece en el título de Inicio, como nombre de la organización en la IPS
(`Organization.name`) y en los documentos publicados. Para cambiarlo, edite el centro en
OpenEMR.

![Inicio con el nombre del centro de OpenEMR](img/21-configuracion/03-inicio.png)

![Vista previa de la IPS: Organization.name con el nombre del centro](img/21-configuracion/04-vista-previa-ips.png)

## 2.7 Paciente

![Grupo Paciente](img/21-configuracion/grupo-patient.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Tipo de identificador del paciente | Tipo según VSTipoIdentifPacDO: CED, PAS, NSS, RN, MR. Se guarda con el enlace cuando el MPI no lo envía. | Cédula (CED) | Si el establecimiento identifica a sus pacientes con otro documento. |

El sistema del identificador nacional, el campo de OpenEMR que guarda la cédula, la copia en ID
externo, la etiqueta del campo `ss` y la extensión del segundo apellido no se muestran. Sus
valores por defecto son los que se describen a continuación.

La cédula se guarda en el campo `ss`, mostrado como **Identificación nacional**, y se copia en
**Identificador externo** (`pubpid`). Ver el capítulo 20.

## 2.8 Identidad del profesional

![Grupo Identidad del profesional](img/21-configuracion/grupo-practitioner.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Sistema del identificador para cédula (CED) | `Practitioner.identifier.system` de un profesional con cédula. La guía exige sistema (CORE-004). | `https://digital.msp.gob.do/fhir/sid/cedula` | Si los organizadores publican otro sistema. |
| Sistema del identificador para pasaporte (PAS) | Igual, para pasaporte. | `https://digital.msp.gob.do/fhir/sid/pasaporte` | La guía no lo define; el valor sigue su nomenclatura. Cámbielo cuando los organizadores publiquen el oficial. |
| Sistema del identificador para exequátur (EX) | Igual, para exequátur. | `https://digital.msp.gob.do/fhir/sid/exequatur` | Igual que el anterior. |
| Especialidad por defecto | Especialidad que se envía cuando un profesional no tiene una en Profesionales. Opciones de VSEspecialidadDO: MG, MI, PED, GINOBS, CARD, ENF, FARM. | Medicina general (MG) | Si la mayoría de los profesionales del establecimiento tiene otra especialidad. |
| Autor por defecto en Publicar IPS | Autor que aparece elegido al abrir Publicar IPS. El usuario puede elegir otro en la lista. | Profesional del equipo de cuidado del paciente con perfil completo; si no hay, el usuario conectado | Si el autor debe ser siempre quien inició la sesión: elija «Usuario conectado». |

El autor de la Composition no se muestra: por defecto son el profesional y la organización.

El botón **Abrir Profesionales** de este grupo abre la pantalla Profesionales (capítulo 6).

## 2.9 IPS (resumen del paciente)

![Grupo IPS (resumen del paciente)](img/21-configuracion/grupo-ips.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Perfil de la Composition | Perfil declarado en `Composition.meta.profile`: CompositionDONPS (guía) o CompositionDO (ejemplo de Postman). | CompositionDONPS (guía) | Si el validador de la plataforma rechaza CompositionDONPS. |
| Base canónica de los perfiles | Prefijo de cada `meta.profile`. | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition` | Solo si una nueva versión de la guía mueve los perfiles. |
| Incluir la sección de inmunizaciones | Sección opcional del IPS (capítulo 12). Problemas, alergias y medicamentos se envían siempre. | desactivado | Si los organizadores piden enviar inmunizaciones. |
| Incluir la sección de resultados | Sección opcional del IPS. | desactivado | Si los organizadores piden enviar resultados. |
| Incluir la sección de signos vitales | Sección opcional del IPS. | desactivado | Si los organizadores piden enviar signos vitales. |
| Base de perfiles IPS de las secciones opcionales | Prefijo de `meta.profile` de Immunization y de las Observation de resultados. | `http://hl7.org/fhir/uv/ips/StructureDefinition` | Solo si una nueva versión de la guía usa otros perfiles. |
| Origen de los medicamentos | Lista de medicamentos y recetas sin duplicados, solo la lista o solo las recetas activas. | Lista de medicamentos y recetas, sin duplicados | Si el establecimiento registra los medicamentos solo en uno de los dos lugares. |
| Permitir adjuntar PDF a la IPS | Muestra la casilla de PDF en Publicar IPS (capítulo 14). | activado | Desactívelo si la plataforma rechaza IPS con PDF. |
| Comportamiento al republicar | Con un IPS ya publicado desde PAIO: reemplazar el anterior (`relatesTo replaces`) o solo agregar uno nuevo (capítulo 13). | Reemplazar el IPS anterior | Si los organizadores piden conservar todos los IPS como independientes. |

No se muestran y siguen la guía: cantidad de signos vitales (1) y de resultados (20) enviados,
casilla de PDF marcada por defecto (no), código LOINC (`99999-9`) y título («Documento PDF») de la
sección PDF, límites de los PDF (5 archivos, 2048 KB por archivo, 5120 KB en total), validación
local antes de enviar (activada), URL remota de `$validate`, organización como autor y custodio
del DocumentReference (activado) y publicaciones mostradas en el historial (20).

## 2.10 Recepción

![Grupo Recepción](img/21-configuracion/grupo-receiving.png)

| Ajuste | Significado | Por defecto | Cuándo cambiarlo |
| --- | --- | --- | --- |
| Tipos de documento listados | Tipos que se muestran en Documentos en la red: IPS (LOINC 60591-5), LAB (11502-2), ECR (68991-9), ONCO (115562-1). | IPS y LAB | Cuando el establecimiento participe en los tracks de notificación (ECR) u oncología (ONCO). |
| Importar signos vitales de un IPS recibido | Agrega los signos vitales de un IPS recibido a Importar elementos. Se guardan en una atención por cada documento recibido y nunca se vuelven a enviar en el IPS de este establecimiento. | Desactivado | Cuando se quiera traer a la historia los signos vitales que envían otros establecimientos (sección opcional de la guía). |

No se muestran y siguen la guía: filtro de estado (solo vigentes), documentos leídos para conocer
la organización emisora (20), categoría de Documentos de OpenEMR («Red Nacional»), formato del
resumen generado (PDF), aviso de documentos nuevos al Abrir (activado), importar elementos de la
IPS (permitido), regla para elementos que ya están en la historia (mismo código; mismo texto
cuando falta el código), comparar datos demográficos al Abrir (activado) y la categoría
(Consulta) y clase (AMB) de la atención que guarda los signos vitales recibidos.

Los grupos **Códigos ATC** y **Búsqueda en el MPI** no se muestran: todos sus ajustes siguen la
guía (tipo de código ATC activado, bloquear la publicación de un medicamento sin código ATC,
sistema `http://www.whocc.no/atc`; 2 campos mínimos sin cédula, botón Posibles coincidencias y
columna de documentos en la red visibles).

## 2.11 Valores que debe completar cada establecimiento

Antes de publicar, cada hospital debe completar:

1. URL base (si los organizadores indican otra), `client_id` y `client_secret` (Conexión).
2. Valor del identificador de la organización (Institución).
3. Valor del emisor (sourceId) (Institución).
4. El nombre del establecimiento en **Administrativo > Clínica > Centros** de OpenEMR.
5. Los sistemas de pasaporte y exequátur si los organizadores publican los oficiales (Identidad
   del profesional).
6. El identificador de cada profesional que publica (capítulo 6).

## 2.12 Ajustes que no se muestran

Los ajustes que no aparecen en la página conservan su valor guardado o, si nunca se guardaron, el
valor de la guía. Ni **Guardar** ni **Restaurar valores por defecto** los cambian. Si un
establecimiento necesita otro valor (por ejemplo una ruta nueva de la plataforma o la verificación
del certificado en producción), lo cambia el responsable técnico; el procedimiento está en el
manual técnico del módulo.

Si un ajuste que no se muestra tiene un valor no válido, **Guardar** no guarda nada y el aviso
rojo nombra ese ajuste («Estos ajustes no se muestran en esta página...»). Avise al responsable
técnico.
