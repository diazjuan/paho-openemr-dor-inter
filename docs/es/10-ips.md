# 10. Publicar IPS: vista previa del IPS

## Vista previa del IPS

La pantalla **Publicar IPS** muestra el resumen del paciente (IPS) que PAIO enviaría a la red
nacional, sección por sección y con sus avisos, antes de que nada salga del hospital. Desde esta
vista previa no se publica nada: el envío al repositorio IPS es un paso aparte.

Se abre desde **Inicio > Publicar IPS**. Requiere el permiso clínico de OpenEMR
«Pacientes: historia médica» (`patients/med`).

### 10.1 Elegir el paciente y el autor

1. Escriba en **Paciente** el nombre, la cédula o el ID externo (al menos 2 caracteres) y pulse
   **Buscar paciente**.
2. En la lista pulse **Seleccionar** en la fila del paciente. Si ya tenía un paciente abierto en
   OpenEMR, la pantalla lo muestra directamente.
3. En **Autor (profesional)** elija el profesional que firma el documento. Por defecto es el
   primer profesional activo del equipo de cuidado del paciente que tiene perfil completo en
   **Profesionales**; si no hay ninguno, es el usuario conectado (ajuste «Autor por defecto en
   Publicar IPS»). Los usuarios marcados con `*` no tienen perfil en **Profesionales**.

![Buscar y seleccionar el paciente](img/10-ips/01-buscar-paciente.png)

Debajo del nombre del paciente se ve cómo está configurado el documento (perfil de la Composition,
autor, origen de los medicamentos y qué hacer con un medicamento sin código ATC). El enlace
**Cambiar en Configuración** abre el grupo «IPS (resumen del paciente)».

### 10.2 Qué contiene el IPS

El módulo arma un documento FHIR `Bundle` de tipo `document` con el perfil nacional
**BundleNPSDO** (guía FHIR DO 0.2.2):

| Recurso | Perfil | De dónde sale |
| --- | --- | --- |
| Composition (primera entrada) | **CompositionDONPS** por defecto, o CompositionDO (ajuste «Perfil de la Composition») | Construida por el módulo: tipo LOINC 60591-5, estado `final`, autor según el ajuste «Autor de la Composition», custodio la organización |
| Patient | PatientDO | Historia del paciente; cédula y segundo apellido de la importación desde el MPI |
| Practitioner | PractitionerDO | Usuario autor y su perfil en **Profesionales** (tipo y número de identificación, especialidad, segundo apellido) |
| Organization | OrganizationDO | Configuración: nombre del establecimiento, sistema y valor del identificador, tipo |
| Condition | ConditionDO | Problemas activos de la historia (código CIE-10 o CIE-11 como se registró) |
| AllergyIntolerance | AllergyIntoleranceDO | Alergias activas (código si lo tiene, si no el texto, como en el ejemplo de la guía) |
| MedicationStatement | MedicationStatementDO | Lista de medicamentos y recetas activas sin duplicados, con código ATC |

Reglas que aplica siempre:

- Cada recurso declara `meta.profile`.
- Cada entrada tiene un `fullUrl` `urn:uuid:` y todas las referencias apuntan a entradas del mismo
  documento.
- El identificador del documento usa el sistema del ajuste «Sistema del identificador de documento»
  (por defecto `https://digital.msp.gob.do/fhir/sid/documento`) y un UUID nuevo.
- El identificador del profesional lleva siempre su `system` (regla CORE-004), tomado de los ajustes
  del grupo «Identidad del profesional» según el tipo (CED, PAS o EX).
- Las tres secciones obligatorias del IPS van siempre: **Condiciones del Paciente** (LOINC 11450-4),
  **Alergias** (48765-2) y **Medicamentos** (10160-0). Una sección sin registros se envía vacía con
  el motivo `unavailable` y el texto «No hay información registrada en la historia clínica.».
- Solo se incluyen registros activos: sin fecha de fin o con fecha de fin futura.

Medicamentos: según el ajuste «Origen de los medicamentos» se toman de la lista de medicamentos, de
las recetas activas o de ambas. Con ambas, un mismo medicamento registrado en la lista y recetado
aparece una sola vez (mismo código ATC o mismo nombre, sin importar mayúsculas ni tildes). La
columna **Registrado en** muestra de dónde viene cada uno.

![Vista previa lista para publicar](img/10-ips/05-vista-previa.png)

En el ejemplo, el paciente de prueba tiene un problema con código CIE-10 (A97.9), una alergia
escrita como texto y el salbutamol registrado en la lista de medicamentos y también recetado: la
vista previa muestra un solo medicamento, con las dos etiquetas de origen y el código ATC R03AC02
tomado de **Mapeo ATC**.

### 10.3 Avisos

La caja verde **Listo para publicar** indica que no hay nada que bloquee. Si algo bloquea, la caja
roja **Publicación bloqueada** aparece, el botón **Publicar** queda desactivado y cada aviso que
bloquea lleva la etiqueta **Bloquea**.

| Aviso | Qué hacer |
| --- | --- |
| El paciente no tiene cédula | Importe el paciente desde el MPI o complete el campo de cédula (ajuste «Campo de OpenEMR que guarda la cédula») |
| El autor no tiene un perfil completo en Profesionales | Elija otro autor o complete su tipo y número de identificación en **Profesionales** (enlace en el aviso) |
| El autor no tiene especialidad | Solo informa: se envía la especialidad por defecto del ajuste |
| El valor del identificador de la organización no está definido | Complete «Valor del identificador de la organización» en Configuración |
| Medicamento sin código ATC | Elija el código en el selector ATC de la fila (10.4), o cambie el ajuste para enviarlo como texto |
| Un dato obligatorio de la guía falta (por ejemplo `Patient.birthDate`) | Complete el dato en la historia; el aviso indica el elemento que falta |

![Avisos que bloquean la publicación](img/10-ips/02-avisos.png)

### 10.4 Medicamento sin código ATC y selector ATC

El código ATC de cada medicamento se busca primero en el propio registro (tipo de código ATC
Medicamento) y después en **Mapeo ATC** por nombre (capítulo 7). Si no aparece, la fila se marca
**Sin código ATC** y muestra un selector:

1. Escriba o elija el **código ATC** (la lista ofrece los códigos ATC cargados).
2. Escriba el **nombre ATC** si el código no está en la lista; si está, puede dejarlo vacío.
3. Pulse **Guardar código ATC**. El nombre del medicamento y el código se guardan en Mapeo ATC y la
   vista previa se actualiza. La próxima vez ese nombre ya tiene código.

![Selector ATC en la fila del medicamento](img/10-ips/03-selector-atc.png)

![Código ATC guardado](img/10-ips/04-atc-guardado.png)

Qué pasa con un medicamento sin código depende del ajuste «Medicamento sin código ATC»:

- **Bloquear la publicación hasta elegir un código ATC** (por defecto): el aviso bloquea.
- **Enviar el medicamento como texto sin código**: el aviso solo informa y el medicamento se envía
  con su nombre en `medicationCodeableConcept.text`, sin `coding`.

![Medicamento enviado como texto](img/10-ips/08-sin-atc-como-texto.png)

### 10.5 Validar

El botón **Validar** revisa el documento y muestra el resultado debajo:

- **Validación local (reglas de la guía nacional)**, si el ajuste «Validar localmente antes de
  enviar» está activo. Revisa la estructura del documento, los elementos obligatorios, los
  `meta.profile`, las referencias y los códigos de los conjuntos de valores obligatorios
  VSTipoIdentifPacDO, VSTipoIdentifProfDO y VSEspecialidadDO.
- **Validación remota ($validate)**, si el ajuste «URL remota de $validate» tiene valor. El módulo
  envía el documento a esa URL y muestra el `OperationOutcome` en una tabla: gravedad, código,
  diagnóstico y ubicación. El validador de la Conectatón está en
  `http://169.58.127.30:8080/fhir/Bundle/$validate` (solo accesible desde redes autorizadas; no
  usa el token de OpenHIM).

Un aviso del validador remoto no impide publicar; un error sí debe corregirse. Los avisos
«CodeSystem is unknown» sobre LOINC, CIE-10 y ATC indican que el servidor de validación no tiene
esas terminologías cargadas, no un error del documento.

![Resultado de Validar](img/10-ips/06-validacion.png)

Cada validación queda en la auditoría del módulo (acción `ips_validate`).

### 10.6 Ver JSON

**Ver JSON** abre al final de la página el documento FHIR completo tal como se enviaría, para
revisarlo o copiarlo.

![Documento generado en JSON](img/10-ips/07-ver-json.png)

### 10.7 Ajustes que usa esta pantalla

Todos están en **Configuración** y se pueden cambiar por hospital:

| Grupo | Ajuste | Valor por defecto |
| --- | --- | --- |
| IPS | Perfil de la Composition | CompositionDONPS (guía); opción CompositionDO (ejemplo Postman) |
| IPS | Base canónica de los perfiles | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition` |
| IPS | Origen de los medicamentos | Lista y recetas, sin duplicados |
| IPS | Validar localmente antes de enviar | Activo |
| IPS | URL remota de $validate | Vacío (sin validación remota) |
| Códigos ATC | Medicamento sin código ATC | Bloquear la publicación |
| Códigos ATC | Sistema de códigos ATC | `http://www.whocc.no/atc` |
| Identidad del profesional | Autor de la Composition | Profesional y organización |
| Identidad del profesional | Autor por defecto en Publicar IPS | Profesional del equipo de cuidado con perfil completo; si no hay, el usuario conectado |
| Identidad del profesional | Sistema por tipo de identificación (CED, PAS, EX) | Ver capítulo 2 |
| Institución | Nombre, sistema y valor del identificador, tipo de la organización | Ver capítulo 2 |
| Institución | Sistema del identificador de documento | `https://digital.msp.gob.do/fhir/sid/documento` |
| Paciente | Sistema y tipo del identificador, campo de la cédula | Ver capítulo 2 |
