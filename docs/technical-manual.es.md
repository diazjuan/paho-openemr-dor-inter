# paho-openemr-dor-inter: manual técnico

Público: el responsable del módulo y cualquier desarrollador que lo mantenga. El objetivo es que el
módulo completo se pueda entender sin leer el código. La documentación de usuario para los
hospitales es aparte (español, `docs/es/`). La versión en inglés de este manual es
`technical-manual.en.md`; los dos archivos tienen el mismo contenido.

Estado de referencia: versión del módulo 0.1.7, código al final del issue 17 (recorrido completo
del 2026-12-09), guía nacional "Guía FHIR DO" 0.2.2 (paquete `msp.fhir.do`, FHIR R4 4.0.1). Todos
los ejemplos de este manual son datos de prueba. No aparece ninguna credencial ni token.

Contenido

1. Propósito y alcance
2. Arquitectura
3. Estructura del módulo y contrato de funcionalidades
4. Nociones de FHIR necesarias para el resto
5. Los cuatro identificadores
6. Transacciones con la plataforma, con ejemplos de solicitud y respuesta
7. Perfiles nacionales y correspondencia de campos (Track 1)
8. Flujos paso a paso
9. Catálogo de configuración
10. Tablas del módulo
11. Seguridad
12. Comportamientos de la plataforma encontrados durante el desarrollo
13. Decisiones y temas abiertos
14. Solución de problemas
15. Pruebas
16. Cómo ampliar el módulo

---

## 1. Propósito y alcance

El módulo conecta PAIO (OpenEMR 8.3.0) con la plataforma nacional de interoperabilidad de
República Dominicana para la Conectatón nacional, Track 1 (documentos clínicos). PAIO actúa como
establecimiento de salud, "PAIO Hospital - Republica Dominicana", y es:

- Productor de IPS: arma el resumen del paciente (IPS) desde la historia clínica en los perfiles
  nacionales y lo publica (IHE MHD ITI-65).
- Consumidor de IPS: lista (ITI-67), recupera (ITI-68), muestra, adjunta e importa documentos IPS
  publicados por otros establecimientos.
- Consumidor de LAB: lista, recupera, muestra y adjunta informes de laboratorio. PAIO nunca
  produce informes LAB (D6).
- Cliente del MPI: busca en el índice nacional de pacientes (MPI), importa un paciente, abre la
  historia existente y compara los datos demográficos.

Fuera de alcance: Track 2 (oncología) y Track 3 (notificación epidemiológica) (D4), crear
pacientes en el MPI, formularios clínicos propios, cualquier cambio en el núcleo de OpenEMR.

Reglas de base que dan forma al código:

- Ningún cambio en el núcleo de OpenEMR. La integración se hace solo con eventos del núcleo,
  servicios del núcleo y tablas del módulo.
- Replicable: nada propio de una instancia está fijo en el código. Un hospital nuevo instala el
  módulo y completa Configuración y Profesionales (D14, capítulo 16 del manual de usuario).
- Configuración primero: todo valor que la guía deja abierto, o que los organizadores no
  confirmaron, es un ajuste cuyo valor por defecto sigue la guía (D13, D14).
- OpenEMR funciona en español; cada texto del módulo pasa por `xl()`/`xlt()` con el español
  incluido en el módulo (D20).

---

## 2. Arquitectura

```
 PAIO (OpenEMR 8.3.0)
   módulo paho-openemr-dor-inter
     páginas (public/*.php + Twig)  ->  servicios (src/)  ->  DorHttpClient (único cliente HTTP)
                                                              |  ajuste base_url
                                                              v
   proxy Gazelle (https://gazelle.racsel.org:11001, todos los hospitales)  ->  OpenHIM (https://169.58.127.30:5000)
                                                              |
       OpenHIM enruta por ruta:  /auth/token        token (JWT, 900 s)
                                 /fhir/...          MPI (HAPI FHIR MDM)
                                 /transaction       mediador de documentos -> registro índice + repositorios IPS / LAB
                                 /DocumentReference registro índice (búsqueda)
                                 /documents/{id}    mediador (recuperación)
```

Servicios centrales de la plataforma (context.md, sección 3):

| Servicio | Función | Cómo llega PAIO |
| --- | --- | --- |
| OpenHIM | Bus de interoperabilidad, punto de entrada de toda llamada, emite el JWT | `base_url` más cada ajuste de ruta |
| Proxy Gazelle | Punto de entrada delante de OpenHIM, el mismo para todos los hospitales (https://gazelle.racsel.org:11001, asignado el 2026-12-09). Pasa cada llamada a OpenHIM sin cambios y registra cada transacción, para que los organizadores supervisen y validen los intercambios de cada participante. Las llamadas hechas directo a OpenHIM no quedan en ese registro | `base_url`; sin cambio de código |
| MPI (HAPI FHIR MDM) | Identificación de pacientes; `$match` se enruta a `$mdm-match` | `{base_url}{fhir_path}/Patient`, `/$match` |
| Mediador de documentos | Valida, clasifica y enruta las transacciones ITI-65; atiende ITI-68 | `{publish_path}`, `{retrieve_path}` |
| Registro índice | Guarda DocumentReference (metadatos del documento), responde ITI-67 | `{search_path}` |
| Repositorios IPS y LAB | Guardan los Bundle de documento | Nunca se llaman directamente; lo hace el mediador |

Lo que PAIO nunca llama:

- Los puertos internos de HAPI (MPI 8080, registro 8083, IPS 8084, LAB 8085, ECR 8086, ONCO
  8087). Las respuestas del MPI traen `link.url` y `entry.fullUrl` que apuntan a
  `http://169.58.127.30:8080/fhir/...`; las entradas de ITI-67 traen `http://fhir-registry:8080/...`.
  El módulo nunca las sigue. `DorHttpClient::isPlatformUrl()` compara esquema, host y puerto con
  `base_url`.
- Cualquier URL que venga dentro de un documento recibido.

Una excepción a "solo DorHttpClient habla con el exterior": el `$validate` remoto opcional (ajuste
`validate_url`). `Ips\RemoteValidator` envía el Bundle del documento a esa URL completa con el
mismo transporte y los mismos ajustes de TLS y tiempos, pero sin token, porque el validador de los
organizadores (`http://169.58.127.30:8080/fhir/Bundle/$validate`) está fuera de OpenHIM. Por
defecto está vacío.

Dentro del módulo las capas son:

| Capa | Contenido | Regla |
| --- | --- | --- |
| Puntos de entrada `public/<feature>/*.php` | Cargan `_bootstrap.php`, comprueban ACL y CSRF, llaman a una clase de página | Sin lógica más allá de la solicitud |
| Clases de página `src/<Feature>/*Page.php` | Preparan las variables de la vista, llaman servicios, escriben auditoría | Sin SQL, sin HTTP |
| Servicios `src/<Feature>/*` | Reglas de negocio, armado y lectura de FHIR, repositorios | PHP simple, se puede probar sin OpenEMR |
| `Core/Http/DorHttpClient` | URL base, rutas, token, TLS, tiempos, reintento | La única clase que arma URL de la plataforma |
| Plantillas `templates/<feature>/` | Twig, todo valor escapado, todo texto traducido | Sin lógica |

![Inicio del módulo (interfaz en español, datos de prueba)](img/technical-manual/02-inicio.png)

---

## 3. Estructura del módulo y contrato de funcionalidades

`docs/ARCHITECTURE.md` es el contrato para desarrolladores y sigue siendo la referencia de la
organización de archivos. Resumen:

| Elemento | Valor |
| --- | --- |
| Carpeta | `interface/modules/custom_modules/paho-openemr-dor-inter/` |
| Espacio de nombres PHP | `OpenEMR\Modules\PahoOpenemrDorInter\` en `src/` |
| Espacio de nombres Twig | `@paio_dor/` en `templates/` |
| Prefijo de tablas | `paio_dor_` |
| Almacenamiento de ajustes | Filas de `globals` de OpenEMR `paio_dor_<clave>`, `gl_index` 0 |
| Prefijo del registro de errores | `[PAIO DOR] ` |
| Menú | Una entrada en el menú Módulos del núcleo (`modimg`), etiqueta del ajuste `menu_label` |
| Eventos del núcleo usados | `MenuEvent::MENU_UPDATE` (menú), `GlobalsInitializedEvent` (sección en Globales) |
| Servicios del núcleo usados | `PatientService` (insert, update), `PatientIssuesService::createIssue`, `Document::createDocument`, `CryptoGen`, `CsrfUtils`, `AclMain`, mPDF |

Una funcionalidad es un issue del tracker y vive en `features/<NN-slug>/`:

| Archivo | Contenido |
| --- | --- |
| `schema.sql` | Sintaxis SQL Upgrade de OpenEMR (`#IfNotTable`, `#IfNotRow`, ...), un bloque con guarda por cambio |
| `settings.php` | Grupos y ajustes de la funcionalidad (sección 9) |
| `home.php` | Tarjetas de Inicio, combinadas por id |
| `translations.es.php` | Texto fuente en inglés => texto en español de cada literal de la funcionalidad |

Instalación y actualización: el Administrador de módulos ejecuta el `table.sql` vacío de la raíz;
`ModuleManagerListener` aplica cada `schema.sql` y cada archivo de traducciones al instalar,
habilitar y actualizar. `Core\Install\ModuleInstaller::ensureCurrent()` se ejecuta en cada carga de
página, compara una huella (nombre, tamaño y fecha de los archivos de las funcionalidades) con la
fila de globals `paio_dor_sys_install_fingerprint` y vuelve a aplicar cuando cambió, bajo un
bloqueo con nombre de MariaDB. Desactivar y anular el registro conservan todos los datos.

Traducciones: `TranslationInstaller` escribe `lang_constants` y `lang_definitions` para Spanish
(Latin American) y Spanish (Spain) y recuerda lo que escribió en `paio_dor_translation`, así nunca
sobrescribe una definición que una persona editó.

Los ajustes aparecen en dos lugares: la página Configuración del módulo (con validación, por
grupos, con "Restaurar valores por defecto" por grupo, secretos solo de escritura), y
Administración > Globales, sección "PAIO Interoperabilidad DOR" (todos los ajustes menos el
secreto; la validación ocurre solo en Configuración).

![Sección del módulo en Globales, client_id oculto en la imagen](img/technical-manual/01-globales-seccion.png)

---

## 4. Nociones de FHIR necesarias para el resto

- **Recurso**: un objeto JSON con `resourceType` (Patient, Composition, Condition, ...). Cada uno
  tiene un `id` que asigna el servidor que lo guarda.
- **Bundle**: un contenedor de recursos en `entry[]`. Aquí importan tres tipos:
  - `document`: un documento clínico. La primera entrada es una Composition (el índice del
    documento); las demás son los recursos a los que hace referencia. Un IPS es un Bundle de tipo
    document.
  - `transaction`: un conjunto de solicitudes de creación procesadas juntas. Cada entrada tiene
    `request.method` (`POST`) y `request.url` (tipo de recurso). ITI-65 envía una. La respuesta es
    un `transaction-response` con `response.status` y `response.location` por entrada.
  - `searchset`: la respuesta a una búsqueda (`GET Patient?...`, `GET DocumentReference?...`), con
    `total` y una entrada por resultado.
- **fullUrl y referencias**: dentro de un Bundle cada entrada tiene un `fullUrl`; los demás
  recursos apuntan a ella con `{"reference": "<fullUrl>"}`. El módulo usa `urn:uuid:<uuid v4>` en
  cada fullUrl que crea, así las referencias se resuelven dentro del Bundle sin ningún id de
  servidor.
- **meta.profile**: la URL canónica del perfil que el recurso declara seguir. La guía la exige en
  cada recurso (CORE-002). El módulo la arma como `{profile_base_url}/{NombreDelPerfil}`.
- **Cardinalidad**: `1..1` exactamente uno, `1..*` al menos uno, `0..1` opcional. **Must support
  (MS)**: el emisor debe completarlo cuando el dato existe y el receptor debe manejarlo.
- **Binding (vínculo)**: qué lista de códigos usa un elemento codificado. `required` significa solo
  códigos de ese conjunto de valores; `extensible` significa usar el conjunto cuando un código
  corresponde y, si no, otros códigos o texto.
- **CodeableConcept**: `coding[]` (system, code, display) más `text`.
- **OperationOutcome**: el informe FHIR de errores y advertencias. Cada `issue` tiene `severity`
  (fatal, error, warning, information), `code`, `diagnostics` (texto libre) y `expression`
  (FHIRPath del elemento). El módulo muestra estas cuatro columnas en cada tabla de errores.
- **IHE MHD**: el perfil IHE que define las transacciones de intercambio de documentos sobre FHIR:
  ITI-65 (Provide Document Bundle), ITI-67 (Find Document References), ITI-68 (Retrieve Document).
  La publicación es un SubmissionSet (`List`), un DocumentReference (metadatos) y el documento.

---

## 5. Los cuatro identificadores

La plataforma usa cuatro ids distintos. Nunca son intercambiables y el módulo guarda cada uno en
su propia columna.

| Id | Qué es | De dónde viene | Dónde lo guarda el módulo | Para qué se usa |
| --- | --- | --- | --- | --- |
| `mpiPatientId` | `Patient.id` en el MPI (HAPI) | Respuesta de búsqueda del MPI, `entry.resource.id` (por ejemplo 1674) | `paio_dor_patient_link.mpi_patient_id` | `GET {fhir}/Patient/{id}` al pulsar Abrir (comparación de datos) |
| `indexId` | `DocumentReference.id` en el registro índice | `response.location` de la entrada DocumentReference en ITI-65; `entry.resource.id` en ITI-67 (por ejemplo 1678) | `paio_dor_publication.index_id`, `paio_dor_document_seen.index_id` | Destino de `relatesTo` al republicar; ubicar una publicación en ITI-67 |
| `bundleId` | `Bundle.id` del documento en el repositorio | `response.location` de la entrada Bundle en ITI-65; `Bundle.id` de la respuesta ITI-68 | `paio_dor_publication.bundle_id`, `paio_dor_document_seen.bundle_id` | Presentación y verificación |
| `documentId` | Id de recuperación del mediador, 40 caracteres | Último segmento de la ruta de `DocumentReference.content.attachment.url` en ITI-67 | `paio_dor_publication.document_id`, `paio_dor_document_seen.document_id`, `paio_dor_attachment.document_id`, `paio_dor_import_item.document_id` | `GET {retrieve_path}` con `{id}` = documentId (ITI-68) |

Reglas en el código:

- `Documents\DocumentIdResolver::fromAttachmentUrl()` toma solo el último segmento de la ruta de
  `attachment.url`, lo comprueba contra `[A-Za-z0-9\-_.]{1,128}` y nunca llama esa URL. La URL de
  recuperación siempre se vuelve a armar con `base_url` y `retrieve_path`.
- La respuesta de ITI-65 no trae documentId. El módulo guarda los ids de índice y de Bundle de la
  respuesta y completa `document_id` cuando el usuario pulsa **Verificar** (ITI-67 y luego
  ITI-68). En la plataforma DR el documentId es igual al id del Bundle en el repositorio, pero el
  módulo no depende de eso.
- El identificador nacional del paciente (sistema más valor, por ejemplo
  `https://digital.msp.gob.do/fhir/sid/cedula|40269418327`) es la clave de ITI-67 y de la búsqueda
  en PAIO, no el id del MPI.

Otros identificadores que no son de los cuatro:

| Identificador | Significado |
| --- | --- |
| `Bundle.identifier` (sistema `document_identifier_system`, valor UUID) | Identificador de negocio del documento, guardado en `paio_dor_publication.document_identifier`; Verificar comprueba que el documento recuperado trae el mismo valor |
| `DocumentReference.masterIdentifier` (`urn:ietf:rfc:3986`, `urn:uuid:...`) | Id único de esta versión del documento, guardado en `master_identifier`; Verificar ubica la publicación en ITI-67 con él |
| `DocumentReference.subject` en el registro (por ejemplo `Patient/1370`) | La copia propia del Patient que la plataforma crea con la creación condicional de ITI-65. No es el id del MPI (1674 para el mismo paciente de prueba). El módulo no lo usa |
| `paio_dor_publication.id`, `pid` de OpenEMR, `documents.id`, `lists.id` | Ids locales |

![Historial de publicaciones con ID de índice, ID de recuperación e índice reemplazado (datos de prueba)](img/technical-manual/03-historial-ids.png)

---

## 6. Transacciones con la plataforma, con ejemplos de solicitud y respuesta

Todos los ejemplos son datos de prueba grabados en la plataforma de pruebas DR (fixtures en
`tests/fixtures/`) o producidos por los constructores del módulo con los datos de prueba. Los
valores largos se recortan y el texto anterior al bloque lo indica con "(recortado)". Toda llamada
lleva `Authorization: Bearer <token>` salvo la solicitud del token; el token nunca se muestra.

### 6.1 Token

`POST {base_url}{token_path}` (por defecto `/auth/token`). Se arma en
`DorHttpClient::requestToken()`.

```http
POST /auth/token HTTP/1.1
Content-Type: application/json
Accept: application/json

{"client_id": "<client_id del establecimiento>", "client_secret": "<secreto>"}
```

```json
{"access_token": "<JWT>", "token_type": "Bearer", "expires_in": 900}
```

Con credenciales rechazadas responde 401 con `{"error":"invalid_client"}`. El token se guarda en la
sesión PHP durante `min(900, expires_in) - 30` segundos, asociado a un SHA-256 de la URL base, el
client_id y el secreto, así un cambio en cualquiera de ellos obliga a pedir un token nuevo. Nunca
se escribe en la base de datos, el registro de errores ni la auditoría. Ante un 401 en cualquier
otra llamada, el cliente borra el token, pide uno nuevo una vez y reintenta la llamada una vez.

### 6.2 Prueba de conexión (Probar conexión)

Token y luego `GET {fhir_path}/Patient?_count=1`. El éxito exige HTTP 2xx y un `Bundle`. La página
muestra la latencia de cada paso, o el paso que falló, el código HTTP y los ajustes a revisar.

### 6.3 Búsqueda en el MPI por cédula

`Mpi\MpiSearchService`. Con cédula se envía solo el identificador (sin guiones ni espacios):

```http
GET /fhir/Patient?identifier=https%3A%2F%2Fdigital.msp.gob.do%2Ffhir%2Fsid%2Fcedula%7C40269418327
Accept: application/fhir+json
```

Respuesta (fixture `mpi-searchset-cedula-40269418327.json`, `meta` recortado). Note `link.url` y
`fullUrl` en el puerto interno 8080:

```json
{
  "resourceType": "Bundle",
  "type": "searchset",
  "total": 1,
  "link": [{"relation": "self", "url": "http://169.58.127.30:8080/fhir/Patient?identifier=..."}],
  "entry": [{
    "fullUrl": "http://169.58.127.30:8080/fhir/Patient/1674",
    "resource": {
      "resourceType": "Patient",
      "id": "1674",
      "meta": {"profile": ["https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/PatientDO"]},
      "identifier": [{
        "type": {"coding": [{"system": "https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSIdentificadoresPersona", "code": "CED", "display": "CED"}], "text": "CED"},
        "system": "https://digital.msp.gob.do/fhir/sid/cedula",
        "value": "40269418327"
      }],
      "active": true,
      "name": [{"use": "official", "family": "bundless", "given": ["prueba final", "bundle"]}],
      "telecom": [{"system": "phone", "value": "8495550138", "use": "mobile"}, {"system": "email", "value": "daniel.prueba916@example.com"}],
      "gender": "female",
      "birthDate": "2001-01-25",
      "address": [{"state": "Distrito Nacional", "country": "DO"}]
    },
    "search": {"mode": "match"}
  }]
}
```

Una respuesta vacía (`"total": 0`, sin `entry`) no es un error: la página muestra "Sin resultados".

### 6.4 Búsqueda en el MPI por datos demográficos

Sin cédula se exigen al menos `mpi_min_fields` campos (por defecto 2). Los parámetros se combinan
con Y en el orden del formulario: `given`, `family` (coincidencia por prefijo en la plataforma),
`birthdate` (`AAAA-MM-DD`), `gender`, `address-state`, `phone`, `email`. El formulario rechaza los
separadores FHIR (`, | $ \`).

```http
GET /fhir/Patient?family=bundl&birthdate=2001-01-25
```

La respuesta es un searchset como en 6.3 (fixture
`mpi-search-family-bundl-birthdate-2001-01-25.json`, tres pacientes 1672, 1673, 1674).

### 6.5 Lectura en el MPI

Al pulsar Abrir el módulo lee el paciente vinculado por su id del MPI para comparar los datos:

```http
GET /fhir/Patient/1674
```

Respuesta: un Patient como en 6.3. HTTP 404 significa "paciente no encontrado" en el MPI.

### 6.6 $match en el MPI (Posibles coincidencias)

`Mpi\MpiMatchService`. `POST {fhir_path}/$match` con un cuerpo `Parameters`. La plataforma exige el
parámetro `resourceType`: sin él el MPI responde 500 HAPI-0389. El Patient lleva solo los campos
completados, `meta.profile` PatientDO y, si se escribió, el identificador con el tipo configurado (CED). El nombre
se envía tal como se escribió (un solo elemento).

```json
{
  "resourceType": "Parameters",
  "parameter": [
    {"name": "resourceType", "valueString": "Patient"},
    {"name": "resource", "resource": {
      "resourceType": "Patient",
      "meta": {"profile": ["https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/PatientDO"]},
      "name": [{"family": "bundless", "given": ["prueba final"]}],
      "birthDate": "2001-01-25"
    }}
  ]
}
```

Respuesta (fixture `mpi-match-bundless-2001-01-25.json`, recursos recortados a id y nombre):

```json
{
  "resourceType": "Bundle",
  "type": "searchset",
  "entry": [
    {"resource": {"resourceType": "Patient", "id": "1674", "name": [{"use": "official", "family": "bundless", "given": ["prueba final", "bundle"]}]},
     "search": {"mode": "match", "score": 0.75,
       "extension": [{"url": "http://hl7.org/fhir/StructureDefinition/match-grade", "valueCode": "possible"}]}},
    {"resource": {"resourceType": "Patient", "id": "1672", "name": [{"use": "official", "family": "bundle 3", "given": ["prueba", "desde"]}]},
     "search": {"mode": "match", "score": 0.7124999955296516,
       "extension": [{"url": "http://hl7.org/fhir/StructureDefinition/match-grade", "valueCode": "possible"}]}}
  ]
}
```

La página muestra la puntuación como porcentaje y el grado de coincidencia.

### 6.7 ITI-65 publicar (Provide Document Bundle)

`Publish\PublishService` y `Publish\TransactionBuilder`. `POST {publish_path}` (por defecto
`/transaction`) con un `BundleTransaccDO`. Orden de las entradas: List (SubmissionSet),
DocumentReference, Bundle del documento (BundleNPSDO), Patient (copia del Patient del documento con
su propio fullUrl).

Ejemplo producido por el módulo con los datos de prueba (paciente del ejemplo de la guía, ficticio).
El Bundle del documento y el Patient están recortados; la sección 7 muestra cada recurso.

```json
{
  "resourceType": "Bundle",
  "meta": {"profile": ["https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/BundleTransaccDO"]},
  "type": "transaction",
  "entry": [
    {
      "fullUrl": "urn:uuid:00000000-0000-4000-8000-000000000105",
      "resource": {
        "resourceType": "List",
        "meta": {"profile": ["https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/ListDO"]},
        "extension": [{"url": "https://profiles.ihe.net/ITI/MHD/StructureDefinition/ihe-sourceId",
          "valueIdentifier": {"system": "https://digital.msp.gob.do/fhir/sid/institucion-emisora", "value": "SENDER-TEST"}}],
        "status": "current",
        "mode": "working",
        "code": {"coding": [{"system": "https://profiles.ihe.net/ITI/MHD/CodeSystem/MHDlistTypes", "code": "submissionset"}]},
        "subject": {"reference": "urn:uuid:00000000-0000-4000-8000-000000000101"},
        "date": "2026-12-08T10:30:00-04:00",
        "entry": [{"item": {"reference": "urn:uuid:00000000-0000-4000-8000-000000000102"}}]
      },
      "request": {"method": "POST", "url": "List"}
    },
    {
      "fullUrl": "urn:uuid:00000000-0000-4000-8000-000000000102",
      "resource": {
        "resourceType": "DocumentReference",
        "meta": {"profile": ["https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/DocumentReferenceDONPS"]},
        "masterIdentifier": {"system": "urn:ietf:rfc:3986", "value": "urn:uuid:00000000-0000-4000-8000-000000000104"},
        "status": "current",
        "type": {"coding": [{"system": "http://loinc.org", "code": "60591-5", "display": "Patient summary Document"}]},
        "subject": {"reference": "urn:uuid:00000000-0000-4000-8000-000000000101"},
        "date": "2026-12-08T10:30:00-04:00",
        "author": [{"identifier": {"system": "https://digital.msp.gob.do/identifiers/organization", "value": "ORG-TEST-001"}, "display": "Hospital de prueba"}],
        "custodian": {"identifier": {"system": "https://digital.msp.gob.do/identifiers/organization", "value": "ORG-TEST-001"}, "display": "Hospital de prueba"},
        "relatesTo": [{"code": "replaces", "target": {"reference": "DocumentReference/1678"}}],
        "content": [{"attachment": {"contentType": "application/fhir+json", "url": "urn:uuid:00000000-0000-4000-8000-000000000103"}}]
      },
      "request": {"method": "POST", "url": "DocumentReference"}
    },
    {
      "fullUrl": "urn:uuid:00000000-0000-4000-8000-000000000103",
      "resource": {"resourceType": "Bundle", "type": "document", "identifier": {"system": "https://digital.msp.gob.do/fhir/sid/documento", "value": "<uuid>"}},
      "request": {"method": "POST", "url": "Bundle"}
    },
    {
      "fullUrl": "urn:uuid:00000000-0000-4000-8000-000000000101",
      "resource": {"resourceType": "Patient", "identifier": [{"system": "https://digital.msp.gob.do/fhir/sid/cedula", "value": "00019980317"}]},
      "request": {"method": "POST", "url": "Patient"}
    }
  ]
}
```

Notas sobre el ejemplo:

- `relatesTo` aparece solo cuando `republish_mode` = `replace` y la historia tiene una publicación
  anterior exitosa desde PAIO (sección 8.9).
- `author` y `custodian` del DocumentReference se envían por identificador (sin recurso en la
  transacción) cuando `publish_docref_org` está activo y el valor de la organización está
  configurado. El ejemplo de la guía no envía ninguno de los dos.
- Cada recurso lleva además una narrativa `text` generada (quitada arriba).

Respuesta de éxito (fixture `publish-iti65-200-transaction-response.json`, resultados de HAPI
recortados):

```json
{
  "resourceType": "Bundle",
  "meta": {"profile": ["https://profiles.ihe.net/ITI/MHD/StructureDefinition/IHE.MHD.ProvideDocumentBundleResponse"]},
  "type": "transaction-response",
  "entry": [
    {"response": {"status": "201 Created", "location": "List/1677/_history/1"}},
    {"response": {"status": "201 Created", "location": "DocumentReference/1678/_history/1"}},
    {"response": {"status": "201 Created", "location": "Bundle/c73c1c32e96dcce4eba35e0a0560717b1a8a9167/_history/1"}},
    {"response": {"status": "200 OK", "location": "Patient/1370/_history/1",
      "outcome": {"resourceType": "OperationOutcome", "issue": [{"severity": "information", "code": "informational",
        "diagnostics": "Successfully conditionally created resource \"2\". Existing resource matched URL \"identifier=https%3A%2F%2Fdigital.msp.gob... (recortado)"}]}}}
  ]
}
```

`TransactionResponseParser` lee `response.location` de cada entrada (tipo e id antes de
`_history`), y así se guardan el id de índice 1678 y el id de Bundle `c73c1c32...`. Un estado de
entrada 300 o más, o cualquier issue de severidad error o fatal, convierte el intento en error.

Respuesta de error (fixture `publish-iti65-400-operation-outcome.json`, documento con fecha de
nacimiento imposible y sin apellido, enviado por el servicio en una prueba):

```json
{"resourceType": "OperationOutcome", "issue": [{"severity": "error", "code": "processing",
  "diagnostics": "Repositorio clínico: HTTP 400. Revisar repositorio clínico antes de reintentar."}]}
```

### 6.8 ITI-67 búsqueda (Find Document References)

`Documents\DocumentRegistryService`. Una solicitud por estado; los tipos van unidos con coma en un
solo parámetro `type` (la plataforma rechaza `type` repetido):

```http
GET /DocumentReference?patient.identifier=https%3A%2F%2Fdigital.msp.gob.do%2Ffhir%2Fsid%2Fcedula%7C40269418327&status=current&type=http%3A%2F%2Floinc.org%7C60591-5%2Chttp%3A%2F%2Floinc.org%7C11502-2
```

Respuesta (fixture `documents-iti67-cedula-40269418327.json`, primera entrada, `text` y `meta`
recortados):

```json
{
  "resourceType": "Bundle",
  "type": "searchset",
  "total": 4,
  "entry": [{
    "fullUrl": "http://fhir-registry:8080/fhir/DocumentReference/1369",
    "resource": {
      "resourceType": "DocumentReference",
      "id": "1369",
      "meta": {"profile": ["https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/DocumentReferenceDOLab"]},
      "masterIdentifier": {"system": "urn:ietf:rfc:3986", "value": "urn:uuid:b9ab8bc4-ffed-4858-89bb-78520f5a1b75"},
      "identifier": [{"system": "https://interop.msp.gob.do/fhir/sid/iti65-storage", "value": "document-reference-6d1f051b63d52899283ecbc181f78429056ad736"}],
      "status": "current",
      "type": {"coding": [{"system": "http://loinc.org", "code": "11502-2", "display": "Laboratory report"}]},
      "subject": {"reference": "Patient/1370"},
      "date": "2026-11-25T14:13:00+00:00",
      "content": [{"attachment": {"contentType": "application/fhir+json",
        "url": "https://169.58.127.30:5000/documents/6d1f051b63d52899283ecbc181f78429056ad736"}}]
    },
    "search": {"mode": "match"}
  }]
}
```

La entrada no trae `author` ni `custodian` aunque el publicador los haya enviado, por eso la lista
lee la organización emisora desde el propio documento (sección 12).

### 6.9 ITI-68 recuperación (Retrieve Document)

`Documents\DocumentRetrieveService`. `GET {retrieve_path}` con `{id}` reemplazado por el documentId:

```http
GET /documents/cdbf8eb209f027dd2148220777af1fc7db995ebe
Accept: application/fhir+json
```

Respuesta (fixture `documents-iti68-lab-cdbf8eb2.json`, entradas reducidas a su tipo):

```json
{
  "resourceType": "Bundle",
  "id": "cdbf8eb209f027dd2148220777af1fc7db995ebe",
  "meta": {"profile": ["https://digital.msp.gob.do/fhir/conectaton/StructureDefinition/BundleLabDO"]},
  "identifier": {"system": "https://digital.msp.gob.do/fhir/sid/documento", "value": "ca8b1aaf-b6e3-443e-8e8c-23dd0d02ea14"},
  "type": "document",
  "entry": [
    {"fullUrl": "urn:uuid:7ac5a009-f500-42de-87ec-987be8e230f4", "resource": {"resourceType": "Composition"}},
    {"fullUrl": "urn:uuid:9d8e235c-12ee-4f0d-b5ee-7c537b04c801", "resource": {"resourceType": "Patient"}},
    {"fullUrl": "urn:uuid:db963a37-112c-4580-b208-09c0514bc3f3", "resource": {"resourceType": "Organization"}},
    {"fullUrl": "urn:uuid:e0b4e696-c5b3-4e5f-98f1-c910bb9f35bc", "resource": {"resourceType": "DiagnosticReport"}},
    {"fullUrl": "urn:uuid:1e2edb28-2bee-461f-b659-bf059acca073", "resource": {"resourceType": "Binary"}}
  ]
}
```

Un documento inexistente responde 404 con `{"error":"Document index not found"}`, que no es un
OperationOutcome; el módulo muestra el código HTTP y el paso.

### 6.10 $validate remoto (opcional)

Cuando `validate_url` tiene valor, **Validar** envía el Bundle del documento (no la transacción) a
esa URL, sin token, y muestra el OperationOutcome devuelto. El validador de los organizadores
respondió 0 errores para el IPS del módulo, solo con advertencias de terminología y mensajes
informativos "does not match any known slice".

---

## 7. Perfiles nacionales y correspondencia de campos (Track 1)

Base canónica de todos los perfiles nacionales: ajuste `profile_base_url`, por defecto
`https://digital.msp.gob.do/fhir/conectaton/StructureDefinition`. Las reglas vienen de
`ig-0.2.2/profile-rules.txt`. Card. = cardinalidad en la guía (incluye reglas heredadas de IPS
cuando importan). "Guía" en las notas significa la guía nacional 0.2.2.

Los orígenes en OpenEMR se escriben `tabla.columna`. Constructores: `Ips\IpsBuilder`,
`Ips\ResourceFactory`, `Ips\ClinicalResourceFactory`, `Ips\Optional\OptionalResourceFactory`,
`IpsPdf\PdfSectionBuilder`, `Publish\TransactionBuilder`. Lectores: `Ips\ChartReader`,
`Ips\ChartAssembler`, `Ips\MedicationMerger`, `Ips\Optional\OptionalChartReader`.

### 7.1 Sistemas de códigos y conjuntos de valores usados

| Elemento | Sistema | Códigos | Fuente |
| --- | --- | --- | --- |
| Tipo de identificador (paciente y profesional) | `https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSIdentificadoresPersona` | Pacientes (VSTipoIdentifPacDO): CED, PAS, NSS, RN, MR. Profesionales (VSTipoIdentifProfDO): CED, PAS, EX | Guía |
| Especialidad | `https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSEspecialidadDO` | MG, MI, PED, GINOBS, CARD, ENF, FARM (VSEspecialidadDO) | Guía |
| Tipos de documento y de sección | `http://loinc.org` | 60591-5 IPS, 11450-4 problemas, 10160-0 medicamentos, 48765-2 alergias, 11369-6 inmunizaciones, 30954-2 resultados, 8716-3 signos vitales, 99999-9 PDF (ajuste) | Guía e IPS |
| Tipo de organización | `http://terminology.hl7.org/CodeSystem/organization-type` | `prov` por defecto (ajuste) | Ejemplos de la guía |
| Condiciones | `http://hl7.org/fhir/sid/icd-10`, `http://id.who.int/icd/release/11/mms`, `http://snomed.info/sct`, RxNorm | Según el tipo de código de OpenEMR en `lists.diagnosis` (ICD10, ICD11, SNOMED-CT, RXCUI) | `IpsCodes::CODE_SYSTEMS` |
| Medicamentos | `http://www.whocc.no/atc` (ajuste `atc_system`) | ATC, vínculo extensible `medicamentos-do-vs` | Guía, D9 |
| Estado clínico y de verificación | Terminología HL7 `condition-clinical`, `condition-ver-status`, `allergyintolerance-clinical`, `allergyintolerance-verification` | Códigos FHIR | FHIR R4 |
| Motivo de sección vacía | `http://terminology.hl7.org/CodeSystem/list-empty-reason` | `unavailable` | IPS |
| Segundo apellido | extensión `SegundoApellidoDO` (ajuste `second_surname_extension_url`) | `valueString` | Guía, D12 |
| Vacunas | `http://hl7.org/fhir/sid/cvx` | CVX de `immunizations.cvx_code` | IPS (opcional) |
| Unidades | `http://unitsofmeasure.org` | UCUM | IPS (opcional) |

### 7.2 BundleNPSDO (el documento IPS)

Basado en el Bundle de IPS. La Composition debe ser CompositionDONPS; Patient PatientDO;
Practitioner PractitionerDO; Organization OrganizationDO.

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/BundleNPSDO` | CORE-002 |
| `identifier.system` | 1..1 | ajuste `document_identifier_system` | Por defecto `https://digital.msp.gob.do/fhir/sid/documento` |
| `identifier.value` | 1..1 | UUID v4 aleatorio al armar | Se guarda en `paio_dor_publication.document_identifier` |
| `type` | 1..1 | fijo `document` | |
| `timestamp` | 1..1 | momento del armado, ISO 8601 con zona | El mismo valor se usa en Composition.date |
| `entry[0]` | 1..1 | Composition | Debe ir primera |
| `entry[].fullUrl` | 1..1 | `urn:uuid:<uuid>` por entrada | La validación local comprueba el patrón |
| entradas | | Patient, Organization, Practitioner (si se eligió autor), Condition, AllergyIntolerance, MedicationStatement, secciones opcionales, Binary (PDF) | Toda referencia se resuelve dentro del Bundle |

### 7.3 CompositionDONPS (por defecto) o CompositionDO

Perfil según el ajuste `composition_profile` (por defecto CompositionDONPS como exige la guía;
opción CompositionDO como en el ejemplo de Postman).

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/{composition_profile}` | |
| `status` | 1..1 | fijo `final` | |
| `type` | 1..1 | LOINC 60591-5 "Patient summary Document" | |
| `subject` | 1..1 | referencia a la entrada Patient | PatientDO |
| `date` | 1..1 | momento del armado | |
| `author` | 1..* | ajuste `composition_author`: `both` (por defecto) Practitioner y luego Organization, `practitioner`, `organization` | Con `practitioner` y sin perfil de autor se usa la Organization, así author nunca queda vacío |
| `title` | 1..1 | "Resumen del paciente: " + nombres, primer apellido, segundo apellido | |
| `custodian` | 0..1 (MS) | referencia a la entrada Organization | OrganizationDO |
| `section` Problemas | 1..1 (IPS) | LOINC 11450-4, título "Condiciones del Paciente" | Siempre presente |
| `section` Medicamentos | 1..1 (IPS) | LOINC 10160-0, título "Medicamentos" | Siempre presente |
| `section` Alergias | 1..1 (IPS) | LOINC 48765-2, título "Alergias" | Siempre presente |
| `section.text` | 1..1 | narrativa: elementos unidos con "; " | |
| `section.emptyReason` | 0..1 | `list-empty-reason#unavailable` con narrativa "No hay información registrada en la historia clínica." | Cuando la sección no tiene entradas |
| `section.entry` | 0..* | referencias a los recursos de la sección | |
| Secciones opcionales | 0..1 cada una | Inmunizaciones 11369-6, Resultados 30954-2, Signos vitales 8716-3 | Solo con el ajuste activo (D8), sección 7.12 |
| Sección PDF | 0..1 | código `pdf_section_code` (99999-9), título `pdf_section_title` | Solo cuando se eligen PDF (D3a), sección 7.13 |

### 7.4 PatientDO

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/PatientDO` | |
| `identifier` | 1..* | `paio_dor_patient_link` (sistema, valor, tipo) cuando la historia se importó; si no, la columna del ajuste `patient_cedula_field` (`patient_data.ss` o `patient_data.pubpid`) con `patient_identifier_system` y `patient_identifier_type` | Sin identificador se bloquea la publicación ("El paciente no tiene cédula") |
| `identifier.type` | 1..1, vínculo required VSTipoIdentifPacDO | `identifier_type` del vínculo; si no, ajuste `patient_identifier_type` (CED) | Display según el código (por ejemplo "Cédula") |
| `identifier.system` | 1..1 | `identifier_system` del vínculo; si no, `patient_identifier_system` | |
| `identifier.value` | 1..1 | `identifier_value` del vínculo; si no, `ss` o `pubpid` | |
| `name.family` | 1..1 | `patient_data.lname`, sin el segundo apellido cuando `lname` termina con él | El módulo nunca divide un apellido por su cuenta (D12) |
| `name.given` | 1..* | `patient_data.fname` + `mname`, separados por espacios | |
| `name.extension` SegundoApellidoDO | 0..1 MS | `paio_dor_patient_link.second_surname` | URL del ajuste `second_surname_extension_url` |
| `telecom` | 0..* | `phone_cell`, si no `phone_home` (system phone); `email` (system email) | Se omite si está vacío |
| `gender` | 1..1 | `patient_data.sex`: Female/F a `female`, Male/M a `male`, otro a `unknown` | |
| `birthDate` | 0..1 | `patient_data.DOB` | Se omite si está vacía o es `0000-00-00` |
| `address.line`, `city`, `state`, `postalCode`, `country` | MS (city, state, country) | `street`, `city`, `state`, `postal_code`, `country_code` | Las partes vacías se omiten |

### 7.5 PractitionerDO

El autor se elige en Publicar IPS (por defecto: el usuario conectado). Datos de `users` de OpenEMR
más `paio_dor_practitioner` (D11), mantenidos en Profesionales.

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/PractitionerDO` | |
| `identifier.type` | MS, vínculo required VSTipoIdentifProfDO | `paio_dor_practitioner.id_type` (CED, PAS, EX) | Sistema del tipo CSIdentificadoresPersona |
| `identifier.system` | 1..1 (CORE-004) | ajuste por tipo: `practitioner_system_ced`, `practitioner_system_pas`, `practitioner_system_ex` | Los valores por defecto de PAS y EX son supuestos con la nomenclatura de la guía; el ejemplo de la guía no envía sistema |
| `identifier.value` | 1..1 | `paio_dor_practitioner.id_value` | Sin tipo o valor se bloquea la publicación |
| `name.family` | 1..1 | `users.lname` sin el segundo apellido cuando termina con él | |
| `name.given` | 1..* | `users.fname` separado por espacios | Un usuario sin nombre bloquea la publicación (visto en el recorrido completo) |
| `name.extension` SegundoApellidoDO | 0..1 MS | `paio_dor_practitioner.second_surname` | |
| `qualification.code` | vínculo required VSEspecialidadDO | `paio_dor_practitioner.specialty_code`; si no, ajuste `practitioner_default_specialty` (MG) | La vista previa muestra una nota informativa cuando se usa el valor por defecto |

Solo se listan como autores los usuarios con `authorized = 1`, `active = 1` y nombre de usuario.

### 7.6 OrganizationDO

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/OrganizationDO` | |
| `identifier.system` | 1..1 | ajuste `org_identifier_system` | Por defecto `https://digital.msp.gob.do/identifiers/organization` |
| `identifier.value` | 1..1 | ajuste `org_identifier_value` | Por instancia, vacío por defecto; vacío bloquea la publicación |
| `active` | MS | fijo `true` | |
| `type` | MS | ajuste `org_type` en `organization-type` | Por defecto `prov` |
| `name` | 0..1 | nombre del centro de OpenEMR (entidad comercial principal, si no el primer activo), respaldo `facility_name` (issue 21) | |
| `telecom`, `address`, `partOf` | MS | no se envían | Todavía no hay ajuste de origen |

### 7.7 ConditionDO

Origen: filas de `lists` con `type = 'medical_problem'`, `activity = 1` y `enddate` vacía o no
anterior a hoy, de la más reciente a la más antigua, como máximo 200.

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/ConditionDO` | |
| `clinicalStatus` | 0..1 | fijo `active` | Solo se envían filas activas |
| `verificationStatus` | MS | `lists.verification` cuando es un código FHIR (unconfirmed, provisional, differential, confirmed, refuted, entered-in-error) | Si no, se omite |
| `code.coding` | 1..1 (IPS) | `lists.diagnosis` (`TIPO:código;TIPO:código`): cada código cuyo tipo tiene sistema conocido | CIE-10 en los ejemplos de la guía; CIE-11 tal como se registró |
| `code.text` | | `lists.title` | Un tipo de código sin sistema conocido se descarta; el texto queda |
| `subject` | 1..1 | entrada Patient | |
| `onsetDateTime` | 0..1 | `lists.begdate` | |
| `recordedDate` | MS | `lists.date` | |
| `note` | MS | `lists.comments` | |
| `recorder`, `encounter` | MS | no se envían | Brecha: `lists` guarda el nombre de usuario, no un Practitioner que el documento lleve |

### 7.8 AllergyIntoleranceDO

Origen: filas de `lists` con `type = 'allergy'`, misma regla de actividad.

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/AllergyIntoleranceDO` | |
| `clinicalStatus` | MS | fijo `active` | |
| `verificationStatus` | MS | `lists.verification` cuando es unconfirmed, confirmed, refuted o entered-in-error | |
| `criticality` | MS | `lists.severity_al`: mild, mild_to_moderate, moderate a `low`; moderate_to_severe, severe, life_threatening_severity, fatal a `high` | |
| `code` | 1..1 (IPS) | códigos de `lists.diagnosis` si existen, texto `lists.title` | Los ejemplos de la guía usan solo texto |
| `patient` | 1..1 | entrada Patient | |
| `onsetDateTime`, `recordedDate` | | `begdate`, `date` | |
| `note` | | `comments` | |
| `category`, `recorder` | MS | no se envían | Sin origen confiable en `lists` |

### 7.9 MedicationStatementDO

Origen según el ajuste `medications_source` (D10): `both` (por defecto) une las filas de `lists`
con `type = 'medication'` y las filas activas de `prescriptions` (`active = 1`, fecha de fin vacía o
no anterior a hoy). Los duplicados se unen por código ATC o, si no hay, por nombre normalizado del
medicamento (`Atc\DrugNameNormalizer`: minúsculas, sin acentos, espacios simples). Como máximo 200.

Búsqueda del ATC (`Atc\AtcLookupService`): 1) codificado: `lists.diagnosis` tiene `ATC:<código>`
(elegido en el formulario del problema, tipo de código ATC agregado por el módulo); 2) mapeado:
`paio_dor_atc_map` tiene el nombre normalizado; 3) sin mapear. Las recetas no tienen campo de
código, así que usan solo el mapeo.

| Elemento FHIR | Card. | Origen en OpenEMR o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/MedicationStatementDO` | |
| `status` | MS | fijo `active` | |
| `medicationCodeableConcept.coding` | 1..1, vínculo extensible a ATC | código y nombre ATC de la búsqueda, sistema del ajuste `atc_system` | Sin mapear: ajuste `atc_unmapped_behaviour` `block` (por defecto, bloquea la publicación con un selector en línea) o `text` (se envía como texto con una advertencia) |
| `medicationCodeableConcept.text` | | `lists.title` o `prescriptions.drug` | Siempre se envía |
| `subject` | 1..1 | entrada Patient | |
| `effectiveDateTime` | 1..1 (effective[x] de IPS) | `lists.begdate` o `prescriptions.start_date`; si no, la hora del documento | |
| `dateAsserted` | MS | hora del documento | |
| `dosage.text` | 0..* | `prescriptions.dosage` + `drug_dosage_instructions` | Se toma de la primera fuente que lo tenga |
| `note` | MS | `lists.comments` o `prescriptions.note` | |
| `informationSource` | MS | no se envía | |

### 7.10 Narrativa

Cada recurso armado lleva `text.status = generated` y un `div` XHTML de un párrafo
(`ResourceFactory::narrative()`, texto escapado). Textos en español: "Paciente: ...",
"Profesional: ...", "Metadatos del documento clínico", "Conjunto de envío de documentos
(SubmissionSet)".

### 7.11 DocumentReferenceDONPS, ListDO, BundleTransaccDO

DocumentReferenceDONPS (basado en DocumentReferenceDO, basado en IHE MHD Minimal
DocumentReference):

| Elemento FHIR | Card. | Origen o ajuste | Notas |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/DocumentReferenceDONPS` | |
| `masterIdentifier` | 1..1 (MHD) | `urn:ietf:rfc:3986` + `urn:uuid:<uuid>` | Se guarda en `master_identifier` |
| `status` | 1..1, patrón `current` | fijo | |
| `type` | 1..1, patrón LOINC 60591-5 | fijo | |
| `subject.reference` | 1..1 | fullUrl de la entrada Patient de la transacción | |
| `date` | 1..1 | momento del armado | |
| `author`, `custodian` | MS (custodian) | identificador `org_identifier_system`/`org_identifier_value`, display `facility_name` | Solo con `publish_docref_org` activo y el valor configurado |
| `relatesTo` | 0..* | `code = replaces`, `target = DocumentReference/{index_id}` de la última publicación exitosa de la historia | Solo con `republish_mode = replace` (D7) |
| `content.attachment.contentType` | MS | `application/fhir+json` | |
| `content.attachment.url` | MS | fullUrl de la entrada del Bundle del documento | El mediador la reemplaza por la URL de recuperación |

ListDO (SubmissionSet de MHD):

| Elemento FHIR | Card. | Origen o ajuste | Notas |
| --- | --- | --- | --- |
| `extension` ihe-sourceId | 1..1 (MHD) | sistema `source_id_system`, valor `source_id_value` | Valor por instancia; vacío bloquea la publicación ("emisor") |
| `status` / `mode` | 1..1 | `current` / `working` | |
| `code` | 1..1 | `MHDlistTypes#submissionset` | |
| `subject` | 1..1 | entrada Patient | |
| `date` | 1..1 | momento del armado | |
| `entry.item` | 1..* | entrada DocumentReference | |

BundleTransaccDO (basado en IHE MHD Minimal ProvideBundle): `type = transaction`, 4 entradas o más:
SubmissionSet (ListDO) 1, DocumentRefs exactamente 1, FhirDocuments exactamente 1, Patient 1 o más.
El módulo envía exactamente cuatro entradas, todas `POST`. La guía lista DocumentReferenceDO,
DONotif, DOOnco y DOLab como tipos permitidos de DocumentRefs; DocumentReferenceDONPS deriva de
DocumentReferenceDO y el `$validate` de los organizadores lo aceptó.

### 7.12 Secciones opcionales del IPS (D8, desactivadas por defecto)

La guía nacional no tiene perfil para estas; se aplican los perfiles de IPS. Base de perfiles:
ajuste `ips_optional_profile_base` (por defecto `http://hl7.org/fhir/uv/ips/StructureDefinition`).
Los signos vitales usan los perfiles del núcleo FHIR R4
(`http://hl7.org/fhir/StructureDefinition/<nombre>`).

| Sección | Ajuste | Recurso y perfil | Origen en OpenEMR | Correspondencia |
| --- | --- | --- | --- | --- |
| Inmunizaciones 11369-6 | `ips_section_immunizations` | Immunization, `Immunization-uv-ips` | `immunizations` (no `added_erroneously`, estado de completitud vacío, completed o partially administered), como máximo 200 | `vaccineCode` CVX `cvx_code` con texto de `codes` (CVX) o de la opción de lista; `occurrenceDateTime` `administered_date`; `lotNumber`; `note`; estado `completed` |
| Resultados 30954-2 | `ips_section_results`, `ips_results_max` (20) | Observation, `Observation-results-laboratory-pathology-uv-ips` | `procedure_result` unido a `procedure_report` y a `procedure_order` activa del paciente | `code` LOINC `result_code` cuando es LOINC, texto `result_text`; `valueQuantity` (UCUM cuando la unidad es válida) o `valueString`; `interpretation` desde `abnormal`; `referenceRange.text` desde `range`; `status` desde `result_status`; categoría laboratory; performer la Organization |
| Signos vitales 8716-3 | `ips_section_vital_signs`, `ips_vital_signs_entries` (1) | Observation, perfiles del núcleo `bp`, `heartrate`, `resprate`, `bodytemp`, `oxygensat`, `bodyweight`, `bodyheight`, `bmi`, `headcircum` | últimas N filas de `form_vitals` de formularios `vitals` no borrados | Una Observation por medida con LOINC (85354-9 con componentes 8480-6 y 8462-4, 8867-4, 9279-1, 8310-5, 2708-6, 29463-7, 8302-2, 39156-5, 9843-4) y unidades UCUM |

### 7.13 Sección PDF y BinaryDO (D3a)

El IPS no tiene sección PDF en la guía. Con `pdf_attach_allowed` activo, Publicar IPS muestra la
casilla "Adjuntar PDF de la historia" (por defecto `pdf_attach_default`, desmarcada) y los PDF de la
historia (`documents` con `foreign_id = pid`, `mimetype = application/pdf`, no borrados). Cada
archivo se comprueba por su encabezado `%PDF-` y por los límites `pdf_max_files` (5),
`pdf_max_file_kb` (2048) y `pdf_max_total_kb` (5120).

| Elemento FHIR | Origen o ajuste | Notas |
| --- | --- | --- |
| Sección de la Composition | código LOINC `pdf_section_code` (99999-9 como en LAB), título `pdf_section_title` ("Documento PDF"), la narrativa lista nombres y fechas de los archivos | Última sección |
| Binary `meta.profile` | `{profile_base_url}/BinaryDO` | |
| Binary `contentType` | `application/pdf` | MS en BinaryDO |
| Binary `securityContext` | entrada Patient | |
| Binary `data` | base64 del archivo | Cerca de un tercio más grande que el archivo |

Comprobado el 2026-12-08 (issue 14): un IPS con esta sección y un Binary pasa el `$validate` de los
organizadores con 0 errores, ITI-65 lo acepta y vuelve intacto por ITI-68.

### 7.14 Documentos recibidos (lado consumidor)

`Documents\ReceivedDocumentParser` lee BundleNPSDO (IPS) y BundleLabDO (LAB: CompositionDOLab con
las secciones 11502-2 hacia DiagnosticReportDO y 99999-9 hacia BinaryDO, Observations si existen).
La narrativa XHTML se convierte en texto, las referencias se resuelven solo dentro del Bundle, los
recursos de tipo desconocido se conservan como JSON en un bloque plegable, los PDF (Binary
`application/pdf`) se ofrecen en línea y para descargar. No se descarta nada y no se llama ninguna
URL del documento.

Perfiles recibidos, elemento por elemento (dónde queda cada valor en PAIO):

| Perfil y elemento FHIR | Card. | Destino en OpenEMR o uso | Notas |
| --- | --- | --- | --- |
| DocumentReferenceDONPS / DOLab `id` (ITI-67) | 1..1 | `document_seen.index_id` | indexId |
| `content.attachment.url` | MS | `document_seen.document_id` (último segmento de la ruta) | documentId; la URL nunca se llama |
| `type.coding` (LOINC) | 1..1 | `document_seen.type_code`, etiqueta de tipo en la lista | 60591-5 IPS, 11502-2 LAB, 68991-9 ECR, 115562-1 ONCO |
| `status` | 1..1 | `document_seen.status`, "Vigente" / "Reemplazado" | |
| `date` | 1..1 | `document_seen.document_date` (hora del servidor) | Orden de la lista, el más reciente primero |
| `masterIdentifier.value` | 1..1 | ubicación al Verificar | |
| `custodian.display`, `author.display` | MS | `document_seen.issuing_org` | Ausentes en el registro DR; se leen del documento |
| BundleNPSDO / BundleLabDO `id` (ITI-68) | 1..1 | `document_seen.bundle_id` | bundleId |
| `identifier`, `timestamp`, `meta.profile` | 1..1 | encabezado de Ver documento | |
| Composition `custodian`, `author` | MS | organización emisora (custodian; si no, Organization autora; si no, la primera Organization) y nombres de autores | Guardada en `document_seen.issuing_org` |
| Composition `section` (título, código, entradas, texto) | 1..* | un bloque por sección en Ver documento y en el resumen generado | Narrativa como texto |
| Sección 11502-2 de CompositionDOLab hacia DiagnosticReportDO: `code`, `effective[x]`, `issued`, `conclusion`, `conclusionCode`, `result` (Observations), `presentedForm` | 1..1 (sección) | se muestra en Ver documento y en el resumen | Observations a un solo nivel |
| Sección 99999-9 de CompositionDOLab hacia BinaryDO (`contentType` `application/pdf`, `data`) | 1..1 (sección) | visor de PDF; "Adjuntar a la historia" lo guarda en `documents` en `documents_category` (`attachment.kind = pdf`), nombre de archivo como `LAB-20261130-cdbf8eb2.pdf` | También PDF en línea de `presentedForm` |
| Patient `identifier` (sistema y valor) | 1..* | debe coincidir con el identificador nacional de la historia para importar elementos | |
| ConditionDO `code`, `verificationStatus`, `onset[x]` (si no, `recordedDate`), `clinicalStatus` | | `lists` tipo `medical_problem`: `diagnosis` (`TIPO:código`), `title`, `verification`, `begdate`; estado y otros detalles en `comments` | Importación, D5 |
| AllergyIntoleranceDO `code`, `verificationStatus`, `onset[x]`, `reaction.severity` | | `lists` tipo `allergy`: las mismas columnas más `severity_al` | Importación, D5 |
| MedicationStatementDO `medicationCodeableConcept`, `effective[x]`, `dosage` | | `lists` tipo `medication`, `diagnosis` `ATC:<código>`, `begdate`; texto de dosis en `comments` | Importación, D5 |
| Cualquier otro recurso | | bloque JSON en Ver documento | Nunca se descarta |

Importación de elementos del IPS (`ImportIps\IpsItemExtractor`): Condition a
`lists.type = medical_problem`, AllergyIntolerance a `allergy`, MedicationStatement a
`medication`. El primer coding cuyo sistema corresponde a un tipo de código de OpenEMR (CIE-10 a
`ICD10`, CIE-11 a `ICD11`, SNOMED, RxNorm, sistema ATC a `ATC`) se guarda en `lists.diagnosis` como
`TIPO:código`; los demás códigos van al comentario. `lists.title` toma el texto o el display (como
máximo 255 caracteres). El comentario nombra el origen: "Importado del IPS de {organización},
fecha del documento {fecha}" más el código y el estado encontrados en el documento.

---

## 8. Flujos paso a paso

Las tablas del módulo se nombran sin el prefijo `paio_dor_` cuando el contexto es claro.

### 8.1 Configurar (administrador, `admin/super`)

1. Configuración (`public/settings/index.php`) lista todos los grupos y ajustes del catálogo.
2. Guardar valida cada valor (`SettingValidator`), escribe las filas cambiadas en `globals`, cifra
   `client_secret` con CryptoGen y escribe la auditoría `settings_save`.
3. "Restaurar valores por defecto" por grupo restablece los valores (el secreto se conserva),
   auditoría `settings_restore_defaults`.
4. "Probar conexión" (`public/settings/test_connection.php`, JSON, CSRF) ejecuta 6.2.
   Tablas: `globals`, `audit`.

### 8.2 Inicio

Muestra el país y el establecimiento, un indicador de conexión (`public/connection_status.php`, la
misma comprobación de 6.2 reutilizando el token guardado), las tarjetas de cada funcionalidad y
"Últimas publicaciones" (últimas filas de `publication`). Cada carga borra las filas de auditoría
más antiguas que `audit_retention_days`, como máximo 5000 por carga.

### 8.3 Búsqueda en el MPI, importar, abrir (`patients/demo`)

1. Buscar paciente (`public/mpi/search.php`): 6.3 o 6.4, o 6.6 con "Posibles coincidencias".
2. Cada resultado indica si existe en PAIO (`Mpi\PatientMatcher`: vínculo por identificador, luego
   por id del MPI, luego por el campo de cédula de `patient_data` y por `pubpid` si la copia está
   activa) y, con `mpi_documents_column`
   activo, la cantidad de documentos en la red para las primeras 20 filas (`Bundle.total` de
   ITI-67).
3. **Importar** (`public/mpi/import.php`, POST, CSRF): vuelve a leer el registro del MPI por id,
   rechaza un registro sin el identificador configurado, sin nombre, sin primer apellido, sin
   fecha de nacimiento completa o con sexo distinto de male/female; bajo un bloqueo con nombre y
   una transacción de base de datos crea la historia con `PatientService::insert()` (`fname` primer
   nombre, `mname` los demás, `lname` apellido, `DOB`, `sex`, dirección, teléfono en `phone_cell`
   cuando `use = mobile`, correo, la cédula en la columna de `patient_cedula_field` y también en
   `pubpid` con `patient_cedula_copy_pubpid` activo) y la fila de
   `patient_link` (sistema, valor, tipo, id del MPI, segundo apellido, usuario). Abre la historia.
4. **Abrir**: abre la historia existente; no se crea ningún duplicado.
   Tablas: `patient_link`, `patient_data` (núcleo), `audit` (`mpi_search`, `mpi_match`, `import`,
   `open`).

### 8.4 Comparación de datos al Abrir (D1, ajuste `demographics_compare`)

`public/demographics/open.php` lee 6.5 y compara nombres, primer apellido, segundo apellido, sexo,
fecha de nacimiento, provincia, ciudad, país, teléfono y correo. Las diferencias se listan con
casillas. "Actualizar datos" vuelve a leer el MPI (nunca confía en los valores enviados por el
formulario) y escribe solo los campos marcados con `PatientService::update()`; el segundo apellido
va a `patient_link`. Con al menos un campo marcado y `patient_cedula_copy_pubpid` activo, las
columnas de la cédula (`ss`, `pubpid`) distintas de la cédula del MPI se escriben en la misma
actualización (`NationalId\CedulaColumns::pending()`). Tablas: `patient_link.last_compared_at`,
`patient_data` (núcleo), auditoría `demographics_compare`, `demographics_update`.

### 8.4a Etiqueta Identificación nacional y copia en pubpid (issue 20)

La cédula sigue en `patient_data.ss`. `NationalId\NationalIdSync::apply()` se ejecuta desde
`ModuleInstaller::install()` (instalar, habilitar, upgrade_sql y la primera carga de página después
de cambiar los archivos de las funcionalidades) y desde `SettingsPage` después de guardar o
restaurar un grupo cuando cambió `national_id_label`, `patient_cedula_copy_pubpid` o
`patient_cedula_field`. Hace lo siguiente:

1. Escribe `national_id_label` en dos filas de datos, nunca en código del núcleo
   (`NationalId\NationalIdLabel`): `layout_options` formulario `DEM` campo `ss` (título de
   OpenEMR "S.S.") y `list_options` lista `ptlistcols` opción `ss` (columna del Localizador,
   título de OpenEMR "SSN"). Una fila cambia solo mientras su título es el de OpenEMR o el último
   valor escrito por el módulo, guardado en los globals `paio_dor_sys_national_id_title` y
   `paio_dor_sys_national_id_finder`. El UPDATE lleva `AND title = <anterior>` para que gane una
   edición simultánea en Administrativo. Los dos títulos se muestran con `xl()`, así la constante
   nueva "National ID" aparece como "Identificación nacional"
   (`features/20-national-id/translations.es.php`). No se tocan las constantes "S.S.", "SS" y
   "SSN" del núcleo: "S.S." también nombra el número de seguro social del titular del seguro en
   el alta de paciente.
2. Con la copia activa y el campo `ss`, copia la cédula vinculada en `pubpid` de las historias con
   fila en `paio_dor_patient_link`, con esa cédula en `ss` y con el `pubpid` que pone OpenEMR (el
   pid como texto) o vacío. La comparación usa `BINARY` porque `patient_data`
   (utf8mb4_general_ci) y las tablas del módulo (uca1400) tienen distinta intercalación. Las
   historias creadas a mano no cambian.
3. Escribe una fila de auditoría `national_id_apply` cuando algo cambió.

Un fallo en la instalación se registra en el log y no detiene la instalación. Deshabilitar el
módulo conserva los títulos. Para volver atrás: vaciar `national_id_label` y escribir "S.S." en
Administrativo > Formularios > Disposición (Datos demográficos, campo ss) y "SSN" en
Administrativo > Formularios > Listas (Columnas Lista de Pacientes, opción ss).

Pantallas del núcleo que siguen mostrando "SS", "Nº SS" o "S.S." desde el código (no datos), sin
cambios: `interface/main/finder/patient_select.php`, `multi_patients_finder.php`,
`interface/main/calendar/find_patient_popup.php`, `interface/patient_file/summary/browse.php`,
`interface/orders/patient_match_dialog.php`, `library/report.inc.php`,
`interface/patient_file/letter.php`, `interface/reports/collections_report.php`,
`interface/billing/indigent_patients_report.php` y el "S.S." del titular del seguro en
`interface/new/new_comprehensive.php`. El encabezado de la historia muestra `pubpid`, por eso
ahora muestra la cédula.

### 8.5 Aviso de documentos nuevos al Abrir (D2, ajuste `documents_notice_on_open`)

Al Abrir el módulo guarda el inicio de la atención actual en `care_start`, ejecuta ITI-67 para el
paciente y muestra cuántos documentos son nuevos: un documento es nuevo cuando su fila de
`document_seen` se escribió por primera vez en el inicio de la atención actual o después. Requiere
`patients/med`.

### 8.6 Lista y vista de documentos en la red (`patients/med`)

1. Documentos en la red (`public/documents/index.php`): selector de paciente (historias de PAIO con
   identificador nacional), ITI-67 por cada estado de `status_filter` (`all` envía dos
   solicitudes), tipos de `received_document_types`, del más reciente al más antiguo.
2. Cada fila se inserta o actualiza en `document_seen` (id de documento, id de índice, tipo,
   estado, fecha, organización emisora, primera y última vez visto). La organización sale del
   índice cuando existe; si no, del custodian de la Composition del documento, leído con ITI-68 en
   como máximo `documents_org_lookup_max` documentos por lista y guardado en la fila.
3. **Ver** (`public/documents/view.php`): ITI-68, vista procesada (7.14), PDF por
   `public/documents/pdf.php` (`application/pdf`, `Content-Disposition`, `nosniff`, sin caché).
   Auditoría `documents_list`, `document_view`.

![Documentos en la red del paciente de prueba: los IPS republicados con relatesTo siguen «Vigente»](img/technical-manual/04-documentos-red.png)

### 8.7 Adjuntar a la historia (D2, D3b)

"Adjuntar a la historia" (`public/documents/attach.php`, POST, CSRF): vuelve a recuperar el
documento, reserva la fila `(pid, document_id, kind)` en `attachment` (clave única, así se rechaza
un doble clic o un segundo intento) y luego guarda con `Document::createDocument()` de OpenEMR en la
categoría `documents_category` (se crea si falta): el PDF que trae el documento (`kind = pdf`), o un
resumen generado (`kind = summary`) en PDF (mPDF) o texto según `received_summary_format`. Si el
guardado falla, se libera la reserva. Tablas: `attachment`, `documents` y `categories` (núcleo),
auditoría.

### 8.8 Armar, previsualizar y validar el IPS (`patients/med`)

1. Publicar IPS (`public/ips/index.php`): búsqueda de paciente (nombre, cédula, ID externo),
   selector de autor (por defecto el usuario conectado).
2. `ChartReader` lee la historia (7.4 a 7.12) e `IpsBuilder` arma el documento.
3. `IpsPreview` muestra cada sección y elemento, y las advertencias. Bloquean: sin identificador
   nacional, autor sin perfil completo, `org_identifier_value` vacío, medicamento sin ATC cuando
   `atc_unmapped_behaviour = block`, y cada error de las reglas locales cuando `local_validation`
   está activo. No bloquean: se usó la especialidad por defecto, medicamento enviado como texto,
   historia recortada a 200 filas.
4. El selector ATC de la vista previa guarda una fila en `atc_map` (auditoría `ips_atc_map_save`).
5. **Validar**: reglas locales (`IpsValidator`, `IpsResourceRules`, `OptionalResourceRules`) y el
   `$validate` remoto si `validate_url` tiene valor (6.10). "Ver JSON" muestra el documento.

### 8.9 Publicar (ITI-65) y republicar (D7)

1. **Publicar** (`public/publish/index.php`, POST, CSRF, clave de envío aleatoria por formulario):
   `PublishService` rechaza una clave ya usada (doble clic), toma un bloqueo con nombre por
   historia, calcula el destino del reemplazo (`RepublishPolicy`: con `republish_mode = replace`,
   el `index_id` de la última publicación exitosa de la historia), arma la transacción y la envía
   (6.7).
2. Una fila de `publication` por intento: estado ok o error, código HTTP, id de índice, id de
   Bundle, identificador del documento, master identifier, id de índice reemplazado, mensaje
   corto, issues del OperationOutcome (como máximo 50), SHA-256 del cuerpo enviado, clave de envío.
   No se guarda ni el cuerpo, ni el token, ni secretos. Auditoría `ips_publish`.
3. El panel de resultado muestra el éxito con los ids, o la tabla de issues (severidad, código,
   diagnóstico, expresión).
4. **Verificar** (`ips_verify`): ITI-67 con tipo IPS y estado current, ubica la entrada por master
   identifier (si no, por id de índice), comprueba tipo y estado, recupera el documento por su
   documentId (ITI-68) y comprueba el identificador del documento y el del paciente. Completa los
   ids que faltan en la fila y guarda el resultado de la verificación.

### 8.10 Importar elementos de un IPS recibido (D5, ajuste `ips_item_import`)

`public/import-ips/index.php` (`patients/med`): vuelve a recuperar el IPS (el formulario solo envía
ids de recurso, nunca el contenido del elemento), comprueba que el Patient del documento tiene el
identificador nacional de la historia, lista Conditions, AllergyIntolerances y
MedicationStatements con casillas. Marcas: "Ya existe" (hay en la historia una fila activa
equivalente del mismo tipo, regla `ips_import_match`), "Ya importado" (fila en `import_item`). Al
confirmar se reserva cada elemento en `import_item` (único `(pid, document_id, resource_id)`) y
luego se crea la fila de `lists` con `PatientIssuesService::createIssue()` (se disparan los eventos
de guardado del núcleo y se actualiza `lists_touch`). Tablas: `import_item`, `lists` (núcleo),
auditoría.

Signos vitales (issue 23, ajuste `ips_import_vitals`, apagado por defecto porque la
`sectionVitalSigns` de la guía es 0..1). `IpsItemExtractor` también ofrece las Observation que
lista la sección de signos vitales (8716-3) o que tienen la categoría `vital-signs`.
`VitalSignsMap` relaciona los códigos LOINC con las columnas de `form_vitals` (panel 85354-9 con
8480-6/8462-4, 8867-4, 9279-1, 8310-5, 2708-6, 59408-5, 29463-7, 8302-2, 39156-5, 9843-4) y convierte
las unidades UCUM a las unidades en que guarda `form_vitals` (lb, in, degF). Un código o unidad
desconocidos, la falta de valor numérico o de fecha dejan el elemento como «No se puede importar»
(se muestra, no se puede marcar); nunca bloquea a los demás y un documento sin signos vitales no
da ningún aviso. Al confirmar se reserva cada Observation en `import_item` (`list_type` `vitals`,
`list_id` = `form_vitals.id`), se busca o se crea una atención por documento con
`EncounterService::insertEncounter()` (`external_id` `PAIODOR-RECV`, categoría y clase de los
ajustes ocultos `ips_import_vitals_category` e `ips_import_vitals_class`) y se crea un formulario de
signos vitales por hora de medición con `VitalsService::save()`. Un fallo libera las reservas de
esa hora. `OptionalChartReader` excluye toda fila de `form_vitals` registrada en `import_item`, así
que los signos vitales recibidos nunca se vuelven a publicar desde este establecimiento.

### 8.11 Profesionales y Mapeo ATC (`admin/super`)

Profesionales (`public/practitioner/index.php`) edita `practitioner` por usuario autorizado y
activo (tipo de identificador, valor, especialidad, segundo apellido), con auditoría en cada
guardado. Mapeo ATC (`public/atc/index.php`) agrega, edita y borra filas de `atc_map`; el código
debe tener la forma ATC (5 o 7 caracteres) y su nombre toma por defecto el del tipo de código ATC.
El ajuste `atc_code_type_enabled` hace que `code_types.ct_active` de ATC lo siga, aplicado en la
siguiente carga de una página del módulo.

---

## 9. Catálogo de configuración

66 ajustes en 9 grupos, tal como los declaran los archivos de las funcionalidades al final del
issue 17 (extraídos de `SettingsCatalogue`). Se guardan en `globals` como `paio_dor_<clave>`
(máximo 255 caracteres). "Decisión" nombra la decisión o la fuente que fija el valor por defecto.
Se leen con `SettingsService::get()`, nunca desde `$GLOBALS`.

![Configuración es el editor con validación; esta es la vista en Globales de las mismas filas](img/technical-manual/01-globales-seccion.png)

### General

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `menu_label` | Texto de la entrada del menú Módulos | PAIO Interoperabilidad DOR | texto, 60 | context 9c |
| `audit_retention_days` | Se borran las filas de auditoría más antiguas; 0 conserva todas | 365 | 0 a 3650 | spec Security, D14 |

### Conexión

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `base_url` | Punto de entrada de la plataforma (proxy Gazelle delante de OpenHIM) | `https://gazelle.racsel.org:11001` | URL http(s) | colección Postman, D14 |
| `token_path` | Ruta del token | `/auth/token` | ruta | colección Postman |
| `fhir_path` | Ruta FHIR del MPI | `/fhir` | ruta | colección Postman |
| `publish_path` | Ruta de ITI-65 | `/transaction` | ruta | colección Postman |
| `search_path` | Ruta de ITI-67 | `/DocumentReference` | ruta | colección Postman |
| `retrieve_path` | Ruta de ITI-68, `{id}` es el documentId | `/documents/{id}` | ruta con `{id}` | colección Postman |
| `client_id` | Id de cliente de este establecimiento | vacío | texto, 128 | por instancia (context 8) |
| `client_secret` | Secreto de este establecimiento, cifrado, solo escritura | vacío | secreto | por instancia |
| `verify_tls` | Verificar el certificado TLS | desactivado | sí/no | context 9b (certificado del laboratorio no confiable) |
| `connect_timeout` | Tiempo máximo de conexión, segundos | 10 | 1 a 120 | D14 |
| `read_timeout` | Tiempo máximo de respuesta, segundos | 30 | 1 a 600 | D14 |

### Institución

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `country_label` | País mostrado en Inicio | República Dominicana | texto, 80 | context 5 |
| `facility_name` | Nombre del establecimiento, Organization.name | PAIO Hospital - Republica Dominicana | texto, 120 | context 5 |
| `org_identifier_system` | Organization.identifier.system | `https://digital.msp.gob.do/identifiers/organization` | URI | ejemplos de la guía, D13 |
| `org_identifier_value` | Organization.identifier.value, necesario para publicar | vacío | texto, 64 | por instancia, D14 |
| `org_type` | Organization.type | `prov` | prov, dept, team, govt, ins, pay, edu, reli, crs, cg, bus, other | ejemplos de la guía |
| `source_id_system` | Sistema del sourceId del SubmissionSet | `https://digital.msp.gob.do/fhir/sid/institucion-emisora` | URI | colección Postman |
| `source_id_value` | Valor del sourceId del SubmissionSet, necesario para publicar | vacío | texto, 64 | por instancia, D14 |
| `document_identifier_system` | Bundle.identifier.system de cada documento | `https://digital.msp.gob.do/fhir/sid/documento` | URI | colección Postman |

### Paciente

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `patient_identifier_system` | Sistema del identificador nacional para MPI, ITI-67 y Patient.identifier | `https://digital.msp.gob.do/fhir/sid/cedula` | URI | guía |
| `patient_identifier_type` | Código del tipo de identificador | CED | CED, PAS, NSS, RN, MR | guía VSTipoIdentifPacDO |
| `patient_cedula_field` | Columna de OpenEMR con la cédula; la opción ss se llama "Identificación nacional (ss)" | `ss` | ss, pubpid, module (solo tabla del módulo) | D14, issue 20 |
| `patient_cedula_copy_pubpid` | Escribe la cédula también en `pubpid` (Identificador externo) al Importar y en "Actualizar datos", y busca historias también por `pubpid`. Solo con `ss`; nunca con solo tabla del módulo | activado | bool | issue 20 |
| `national_id_label` | Título que se escribe en `layout_options` DEM/ss (por defecto "S.S.") y en `list_options` ptlistcols/ss (por defecto "SSN") mientras sigan siendo el de OpenEMR o el último valor del módulo | National ID | texto, máx. 64, vacío no cambia nada | issue 20 |
| `second_surname_extension_url` | URL de la extensión SegundoApellidoDO | `.../StructureDefinition/SegundoApellidoDO` | URL | D12 |

### Identidad del profesional

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `practitioner_system_ced` | Sistema del identificador del profesional para CED | `https://digital.msp.gob.do/fhir/sid/cedula` | URI | D11, CORE-004 |
| `practitioner_system_pas` | Sistema para PAS | `https://digital.msp.gob.do/fhir/sid/pasaporte` (supuesto) | URI | D11, D13 |
| `practitioner_system_ex` | Sistema para EX (exequátur) | `https://digital.msp.gob.do/fhir/sid/exequatur` (supuesto) | URI | D11, D13 |
| `practitioner_default_specialty` | Especialidad cuando Profesionales no tiene | MG | MG, MI, PED, GINOBS, CARD, ENF, FARM | D11 |
| `composition_author` | Composition.author | both | both, practitioner, organization | D14 |

### IPS (resumen del paciente)

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `composition_profile` | Perfil de la Composition | CompositionDONPS | CompositionDONPS, CompositionDO | guía; Postman usa CompositionDO (tema abierto) |
| `profile_base_url` | Prefijo de cada meta.profile | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition` | URI | guía 0.2.2 |
| `ips_section_immunizations` | Enviar Inmunizaciones | desactivado | sí/no | D8 |
| `ips_section_results` | Enviar Resultados | desactivado | sí/no | D8 |
| `ips_section_vital_signs` | Enviar Signos vitales | desactivado | sí/no | D8 |
| `ips_optional_profile_base` | Base de perfiles de las secciones opcionales | `http://hl7.org/fhir/uv/ips/StructureDefinition` | URI | D8 (la guía depende de IPS 2.0.0-ballot) |
| `ips_vital_signs_entries` | Últimos formularios de signos vitales enviados | 1 | 1 a 20 | D8 |
| `ips_results_max` | Últimos resultados enviados | 20 | 1 a 100 | D8 |
| `medications_source` | Fuentes de medicamentos | both | both, list, prescriptions | D10 |
| `pdf_attach_allowed` | Mostrar la opción de PDF | activado | sí/no | D3a |
| `pdf_attach_default` | Casilla de PDF marcada por defecto | desactivado | sí/no | D3a |
| `pdf_section_code` | Código LOINC de la sección PDF | 99999-9 | patrón LOINC | D3a, documentos LAB |
| `pdf_section_title` | Título de la sección PDF | Documento PDF | texto, 80 | D3a |
| `pdf_max_files` | PDF por publicación | 5 | 1 a 20 | D3a |
| `pdf_max_file_kb` | Tamaño de un PDF, KB | 2048 | 10 a 20480 | D3a |
| `pdf_max_total_kb` | Tamaño de todos los PDF, KB | 5120 | 10 a 51200 | D3a |
| `republish_mode` | Comportamiento al republicar | replace | replace, add | D7 |
| `local_validation` | Comprobación local de reglas antes de enviar | activado | sí/no | spec F5, D14 |
| `validate_url` | URL del `$validate` remoto | vacío | URL http(s) | spec F5, D14 |
| `publish_docref_org` | Organización como author y custodian del DocumentReference | activado | sí/no | D14 (el ejemplo de la guía no envía ninguno) |
| `publish_history_rows` | Filas en el historial del paciente | 20 | 1 a 100 | D14 |

### Códigos ATC

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `atc_code_type_enabled` | Tipo de código ATC activo en el formulario de medicamento | activado | sí/no | D9 |
| `atc_unmapped_behaviour` | Medicamento sin ATC al publicar | block | block, text | D9 |
| `atc_system` | URI del sistema ATC | `http://www.whocc.no/atc` | URL | guía, D9 |

### Recepción

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `received_document_types` | Tipos listados | IPS,LAB | IPS, LAB, ECR, ONCO (varios) | D4, D6 |
| `status_filter` | Estado del DocumentReference buscado | current | current, superseded, all | D7, D14 |
| `documents_org_lookup_max` | Documentos leídos por lista para hallar la organización emisora | 20 | 0 a 50 | D2 (el registro no trae author) |
| `documents_category` | Categoría de Documentos de OpenEMR para los archivos recibidos | Red Nacional | texto, 64 | D3b |
| `received_summary_format` | Formato del resumen generado | pdf | pdf, text | D3b |
| `documents_notice_on_open` | Aviso de documentos nuevos al Abrir | activado | sí/no | D2 |
| `ips_item_import` | Permitir importar elementos del IPS | activado | sí/no | D5 |
| `ips_import_match` | Regla de «Ya existe» | code_then_text | code_then_text, code_or_text, code_only | D5 |
| `ips_import_vitals` | Importar signos vitales de un IPS recibido | desactivado | sí/no | issue 23 (sección 0..1 en la guía) |
| `ips_import_vitals_category` | Categoría de la atención para signos vitales recibidos | office_visit | office_visit, established_patient, new_patient, preventive_care_services | issue 23 |
| `ips_import_vitals_class` | Clase de la atención para signos vitales recibidos | AMB | AMB, VR, FLD | issue 23 |
| `demographics_compare` | Comparar datos al Abrir | activado | sí/no | D1 |

### Búsqueda en el MPI

| Clave | Significado | Por defecto | Valores | Decisión |
| --- | --- | --- | --- | --- |
| `mpi_min_fields` | Campos exigidos sin cédula | 2 | 1 a 7 | context 9d, D14 |
| `mpi_match_button` | Mostrar "Posibles coincidencias" | activado | sí/no | spec F2 |
| `mpi_documents_column` | Columna con la cantidad de documentos (una solicitud por fila) | activado | sí/no | D2 |

Ajustes declarados dos veces: `features/02-settings` declara todo el catálogo de la spec como
`overridable`; una funcionalidad posterior puede volver a declarar una clave con una definición más
precisa. Las claves ATC pasaron al grupo "Códigos ATC" (07-atc) y `republish_mode` fue precisado
por 13-republish.

### Ajustes ocultos en Configuración (issue 21)

La revisión del responsable del proyecto del 8 de diciembre de 2026 ocultó 43 ajustes de la página
Configuración del módulo. No se borran: cada uno conserva su valor guardado o, si nunca se guardó,
su valor por defecto. La lista está en `features/21-simplify-settings/settings.php` (`hidden`),
que además reemplaza algunas ayudas (`help`). `SettingsCatalogue` marca esas claves como `hidden`.
`SettingsService::formModel()` las deja fuera, y un grupo sin ajustes visibles (Códigos ATC,
Búsqueda en el MPI) no se muestra. La página guarda con `saveForm()`: cada clave oculta recibe su
valor actual en lugar de lo enviado, todos los ajustes se validan con las mismas reglas de antes y
solo se escriben los visibles (una casilla oculta que no se envía conserva su valor; un envío
manipulado no cambia una clave oculta). Si un valor oculto no pasa la validación (por ejemplo, mal
escrito en Globales) no se guarda nada y el aviso nombra ese ajuste. El botón de restaurar llama a
`restoreDefaults($grupo, true)`, que omite las claves ocultas. `save()` y `restoreDefaults()` sin
el indicador conservan su comportamiento anterior. El catálogo no cambia salvo `hidden` y las
ayudas (comprobado en `tests/Settings/HiddenSettingsTest.php`).

| Grupo | Claves ocultas |
| --- | --- |
| Conexión | `token_path`, `fhir_path`, `publish_path`, `search_path`, `retrieve_path`, `verify_tls` |
| Institución | `facility_name`, `org_identifier_system`, `org_type`, `source_id_system`, `document_identifier_system` |
| Paciente | `patient_identifier_system`, `patient_cedula_field`, `patient_cedula_copy_pubpid`, `national_id_label`, `second_surname_extension_url` |
| Identidad del profesional | `composition_author` |
| IPS | `ips_vital_signs_entries`, `ips_results_max`, `pdf_attach_default`, `pdf_section_code`, `pdf_section_title`, `pdf_max_files`, `pdf_max_file_kb`, `pdf_max_total_kb`, `local_validation`, `validate_url`, `publish_docref_org`, `publish_history_rows` |
| Códigos ATC | `atc_code_type_enabled`, `atc_unmapped_behaviour`, `atc_system` |
| Recepción | `status_filter`, `documents_org_lookup_max`, `documents_category`, `received_summary_format`, `documents_notice_on_open`, `ips_item_import`, `ips_import_match`, `demographics_compare`, `ips_import_vitals_category`, `ips_import_vitals_class` |
| Búsqueda en el MPI | `mpi_min_fields`, `mpi_match_button`, `mpi_documents_column` |

**Dónde se cambia un ajuste oculto.** En OpenEMR, **Administrativo > Globales**, sección «PAIO
Interoperabilidad DOR» (`admin/super`). Ahí están todos los ajustes salvo los secretos; los
ocultos llevan la nota «No se muestra en la página Configuración del módulo. Cámbielo aquí solo
cuando sea necesario.». Esa pantalla no aplica las validaciones del módulo: escriba el valor con
la forma que indican las tablas de arriba (rutas que empiezan por `/`, `retrieve_path` con `{id}`,
URI tal como los escribe la guía). El valor nuevo se lee en la siguiente solicitud. Dos
excepciones:
- `national_id_label` y `patient_cedula_copy_pubpid` los aplica `NationalIdSync` a Datos
  demográficos y a las historias enlazadas; después de cambiarlos en Globales, desactive y active
  el módulo en Módulos > Manejar módulos para que el instalador los aplique.
- `atc_code_type_enabled` se aplica al tipo de código al abrir la siguiente página del módulo.

Para volver a mostrar un ajuste en Configuración, quite su clave de la lista `hidden`.

**Nombre del establecimiento y sourceId (issue 21).**
- Nombre del establecimiento: `InstitutionIdentity::facilityName()` lee **Administrativo > Clínica
  > Centros** de OpenEMR: la entidad comercial principal o, si no hay, el primer centro activo (id
  más bajo); `facility_name` guardado es el respaldo (sin fila, nombre vacío o error de base de
  datos, que se registra). Alimenta el título de Inicio, `Organization.name` de la IPS y el display
  del DocumentReference.
- Valor del sourceId: sin respaldo (decisión del responsable). `source_id_value` sigue visible en
  Configuración, grupo Institución, después del valor del identificador de la organización y sin
  texto de ayuda (decisión del responsable del 8 de diciembre de 2026). Es por hospital y necesario
  para publicar: cada hospital lo completa ahí. El aviso de Publicar «El valor del emisor
  (sourceId) no está configurado en Configuración.» enlaza a Configuración.

---

## 10. Tablas del módulo

Todas las tablas usan el prefijo `paio_dor_`, InnoDB, utf8mb4, `created_at`. Las claves foráneas a
`patient_data(pid)` borran en cascada. Ninguna tabla se elimina al desactivar o desinstalar. Las
crean los archivos `schema.sql` de las funcionalidades con bloques con guarda.

| Tabla | Funcionalidad | Una fila por | Columnas clave | Claves únicas |
| --- | --- | --- | --- | --- |
| `paio_dor_audit` | 01 | acción del módulo | user_id, action, pid, target_id, outcome (ok, error), message (depurado, 255) | ninguna; índices en created_at, action, pid |
| `paio_dor_translation` | 01 | definición en español escrita por el módulo | cons_id, lang_id, definition | (cons_id, lang_id) |
| `paio_dor_patient_link` | 03 | historia de PAIO vinculada al MPI | pid, identifier_system, identifier_value, identifier_type, mpi_patient_id, second_surname, imported_by, imported_at, last_compared_at | pid; (identifier_system, identifier_value) |
| `paio_dor_practitioner` | 06 | usuario de OpenEMR | user_id (FK users), id_type, id_value, specialty_code, second_surname, updated_by | user_id |
| `paio_dor_atc_map` | 07 | nombre de medicamento normalizado | name_key, drug_name, atc_code, atc_display, source (curated, user), created_by, updated_by | name_key |
| `paio_dor_document_seen` | 08 | (historia, documento en la red) | pid, document_id, index_id, bundle_id, type_code, status, issuing_org, document_date, first_seen_at, last_seen_at | (pid, document_id) |
| `paio_dor_attachment` | 09 | (historia, documento, tipo) guardado en Documentos | pid, document_id, kind (pdf, summary), openemr_document_id, category_id, file_name, user_id | (pid, document_id, kind) |
| `paio_dor_care_start` | 09 | historia | pid, started_at (último Abrir), user_id | pid (clave primaria) |
| `paio_dor_publication` | 11 | intento de publicación | pid, encounter, attempted_at, user_id, status, http_status, index_id, bundle_id, document_id, document_identifier, master_identifier, replaced_index_id, message, outcome_issues (JSON), request_hash, submit_key, verify_status, verify_message, verified_at | submit_key |
| `paio_dor_import_item` | 15 | (historia, IPS, recurso) importado | pid, document_id, resource_id, resource_type, source_code, list_id, list_type, user_id | (pid, document_id, resource_id) |

Datos que el módulo escribe en tablas del núcleo (solo datos, sin cambio de esquema):

| Tabla del núcleo | Qué | Cuándo |
| --- | --- | --- |
| `globals` | ajustes `paio_dor_<clave>`, `paio_dor_sys_install_fingerprint` | Configuración, instalación |
| `code_types` | fila `ATC` (ct_id 900 o mayor, selector de medicamentos activo, hoja de cargos no); `ct_active` sigue a `atc_code_type_enabled` | instalación, carga de página |
| `codes` | 7 códigos ATC seleccionados (R03AC02, N02BE01, C09CA01, A10BA02, A07CA, L02BA01, J01CA04), índice ATC de la OMS 2026 | instalación |
| `categories` | "Red Nacional" (y la categoría de `documents_category` cuando cambia) | instalación, primer adjunto |
| `lang_constants`, `lang_definitions` | traducciones al español | instalación, carga de página después de un cambio |
| `patient_data`, `lists`, `lists_touch`, `documents` | historias, problemas, archivos, mediante servicios del núcleo | Importar, Actualizar datos, Importar elementos, Adjuntar |

Datos de prueba: `features/06-profesionales/schema.sql` carga perfiles para los usuarios
`opsdoc01` a `opsdoc10` cuando existen (tipo de identificador EX, valores `EX-TEST-0001` en
adelante). Una instancia sin esos usuarios no recibe filas.

---

## 11. Seguridad

| Tema | Regla en el código |
| --- | --- |
| ACL | Se comprueba en cada punto de entrada (`Page::requireAcl()`): `patients/demo` para Inicio, búsqueda en el MPI, importar, abrir, indicador de conexión; `patients/med` para documentos, vista, PDF, adjuntar, importar elementos, vista previa y publicación del IPS; `admin/super` para Configuración, Probar conexión, Profesionales, Mapeo ATC. Las tarjetas se ocultan sin la ACL |
| CSRF | Todo POST verifica `csrf_token_form` con `CsrfUtils::verifyCsrfToken($token, $session, 'default')`. `collectCsrfToken()` nunca se llama sin el argumento de sesión (error fatal en 8.3.0) |
| Token | En la sesión PHP, como máximo `min(900, expires_in) - 30` s, asociado a la URL base y a las credenciales, nunca en la base de datos, el registro de errores, la auditoría ni las páginas. Una renovación y un reintento ante 401 |
| Almacenamiento del secreto | `client_secret` cifrado con `CryptoGen::encryptStandard()` de OpenEMR en `globals`; el formulario muestra solo "configurado" o "no configurado"; en blanco conserva el valor; nunca aparece en Globales |
| Auditoría | Cada fallo y cada acción de escritura registra una fila. `AuditService::scrub()` quita de los mensajes los tokens bearer, las cadenas con forma de JWT y los secretos |
| SQL | Solo parámetros enlazados; patrones LIKE escapados; bloqueos con nombre (`GET_LOCK`) para importar, publicar e instalar |
| Salida | Twig con `|text`, `|attr`; cada literal por `xlt` |
| Contenido recibido | No confiable: narrativa a texto, sin HTML inyectado, PDF servidos con `Content-Type: application/pdf`, `Content-Disposition`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`; referencias resueltas solo dentro del Bundle |
| URL de la plataforma | Solo `base_url` más los ajustes de ruta; los puertos internos nunca se llaman; segmentos de subruta limitados a `[A-Za-z0-9-_.$]`; valores de consulta codificados en URL |
| Doble envío | Publicar: clave de envío aleatoria por formulario, única en `publication`; adjuntar e importar: claves únicas reservadas antes de escribir en el núcleo |
| Datos de prueba | Solo datos ficticios en fixtures, capturas y documentación |

---

## 12. Comportamientos de la plataforma encontrados durante el desarrollo

Observados en la plataforma de pruebas DR a través de OpenHIM, 2026-12-08 y 2026-12-09.

| Comportamiento | Visto en | Cómo lo maneja el módulo |
| --- | --- | --- |
| `relatesTo replaces` se acepta y se guarda en el DocumentReference nuevo, pero el anterior no se marca superseded: ITI-67 `status=current` lista los dos, `status=superseded` devuelve 0 | issues 13 y 17 | El valor por defecto sigue en `replace` (no hace daño y queda listo cuando la plataforma lo aplique). Los receptores ven todas las versiones; la más reciente va primero |
| Varios tipos de documento funcionan solo unidos con coma en un parámetro `type`; un `type` repetido devuelve 400 | issue 08 | `DocumentTypes::typeFilter()` une con comas |
| `status=current,superseded` devuelve 400 "status no reconocido para DocumentReference" | issue 08, comprobado de nuevo para este manual | Documentos en la red envía una solicitud por estado. Brecha conocida: la columna de documentos del MPI (`Mpi\DocumentCounter`) todavía envía `current,superseded` cuando `status_filter = all` (sección 14) |
| Las entradas de ITI-67 no traen `author` ni `custodian`, aunque el publicador los haya enviado | issue 08 | Organización leída del custodian de la Composition del documento (ITI-68), limitada por `documents_org_lookup_max`, guardada en `document_seen` |
| ITI-67 rechaza una búsqueda sin paciente y estado ("ITI-67 requiere patient o patient.identifier y status."), y `GET DocumentReference/{id}` devuelve un cuerpo vacío | issue 13 | Toda búsqueda lleva `patient.identifier` y `status`; las entradas del índice se leen solo por búsqueda |
| La respuesta de ITI-65 trae `response.location` por entrada pero no el documentId | issue 11 | El documentId lo completa Verificar desde ITI-67 |
| El documentId es igual al `Bundle.id` del repositorio | issues 11, 17 | No se depende de ello |
| `DocumentReference.subject` en el registro es el Patient propio de la plataforma (por ejemplo `Patient/1370`), ubicado por creación condicional con el identificador (la entrada Patient responde `200 OK`), no el Patient del MPI (1674) | issue 11 | Se ignora; ITI-67 busca por `patient.identifier` |
| `link.url` y `fullUrl` del searchset del MPI, y `fullUrl` del registro, apuntan a hosts internos (`:8080`, `fhir-registry:8080`) | context 9b, issue 08 | Nunca se siguen; los ids se toman de `resource.id` |
| `$match` sin el parámetro `resourceType` devuelve 500 HAPI-0389 | issue 04 | Siempre se envía |
| `_summary=count` se ignora en ITI-67 | issue 04 | La cantidad se lee de `Bundle.total` |
| El cuerpo del 404 de ITI-68 es `{"error":"Document index not found"}`, no un OperationOutcome | issue 08 | Se muestran el código HTTP y el paso |
| La búsqueda por `family` es por prefijo; `birthdate` sola devuelve muchos pacientes | context 9d | Regla de campos mínimos (`mpi_min_fields`) |
| El ejemplo IPS de Postman declara CompositionDO mientras BundleNPSDO exige CompositionDONPS | lectura de la guía | Ajuste `composition_profile`, por defecto según la guía |
| Un IPS con una sección PDF adicional (99999-9 + BinaryDO) pasa `$validate` (0 errores, información "does not match any known slice") y vuelve intacto | issue 14 | Adjuntar PDF permitido, casilla desmarcada por defecto |
| El Practitioner del ejemplo de la guía no tiene sistema de identificador; CORE-004 lo exige | lectura de la guía | Los sistemas por tipo de identificador son ajustes |
| Los PDF de LAB pueden no coincidir con el Patient FHIR (sexo, fecha de nacimiento) | context 9b | Se muestran tal como llegan; no se corrige nada |
| El certificado del laboratorio no es confiable | context 9b | `verify_tls` desactivado por defecto, activar en producción |
| El paciente del ejemplo de la guía (cédula 00019980317) tiene documentos en la red pero no está en el MPI | issue 08 | Una historia local con esa cédula en `ss` puede listarlos |

---

## 13. Decisiones y temas abiertos

Texto completo en `.scratch/paho-openemr-dor-inter/context.md`. Todas decididas por el responsable
el 2026-12-08.

| Id | Decisión | Motivo |
| --- | --- | --- |
| D1 | Al Abrir, comparar datos del MPI y de PAIO; actualizar solo tras confirmación | El médico decide qué entra en la historia |
| D2 | Al Abrir, aviso de documentos nuevos en la red; marcar los nuevos; el usuario elige qué adjuntar; sin duplicados; registrar quién adjuntó qué | Control de la historia clínica, sin duplicados, trazabilidad |
| D3a | Los PDF de la historia se pueden adjuntar al IPS publicado, con una casilla por publicación | Compartir PDF que el perfil IPS no lleva |
| D3b | Los PDF de documentos recibidos se pueden guardar en la historia, según D2 | Los informes LAB traen el resultado en PDF |
| D4 | Primero Track 1 completo (IPS y LAB); tracks 2 y 3 más adelante | Alcance y tiempo |
| D5 | Un IPS recibido se puede ver, adjuntar, e importar sus problemas, alergias y medicamentos elemento por elemento tras revisión | Uso de información externa bajo control del médico |
| D6 | PAIO no produce ni publica informes LAB | Lo hacen los laboratorios |
| D7 | Republicar es un ajuste: reemplazar el anterior (relatesTo replaces) o solo agregar | Soporte de la plataforma no confirmado |
| D8 | El contenido del IPS se ciñe a la guía: problemas, alergias, medicamentos; inmunizaciones, resultados y signos vitales son ajustes, desactivados | Primero los perfiles de la guía |
| D9 | ATC: tipo de código con una lista seleccionada más un mapeo de nombre de medicamento a ATC, selector para medicamentos sin mapear | La guía vincula medicamentos a ATC; OpenEMR no tiene ATC |
| D10 | Medicamentos de la lista de medicamentos más las recetas activas, sin duplicados | En la práctica se usan los dos lugares |
| D11 | Datos del profesional en una tabla del módulo y la pantalla Profesionales | Los usuarios de OpenEMR no tienen identificadores ni especialidad DR |
| D12 | Segundo apellido como campo explícito; nunca dividir apellidos | Dividirlos no es confiable |
| D13 | Sin preguntas a los organizadores; valores por defecto de la guía y sus ejemplos | Sin tiempo antes del evento |
| D14 | Todo lo que puede variar es un ajuste del panel de configuración | Réplica en otros hospitales y países |
| D15 | Documentación detallada en español, compartible con los hospitales | Los hospitales instalan y usan el módulo solos |
| D16 | Documentación en Word OPS/PAHO y Markdown | Compartir y versionar |
| D17 | Documentación escrita junto con el desarrollo, con capturas de cada ventana | Exactitud |
| D18 | Manual técnico para el responsable, Markdown, inglés y español (este archivo) | Entender el módulo sin el código |
| D19 | Por issue terminado, commit y push al repositorio privado; un push final al público | Flujo de repositorios |
| D20 | OpenEMR siempre en español; cada texto del módulo traducido por el módulo | Usuarios y capturas en español |

Temas abiertos y su estado:

| Tema | Estado |
| --- | --- |
| ¿El registro marca superseded el IPS reemplazado? | Abierto. Observado: no se aplica (issues 13, 17). Consultar a los organizadores |
| PDF dentro del IPS | Cerrado el 2026-12-08: `$validate` DR con 0 errores, ida y vuelta por ITI-65 e ITI-68. La prueba con el validador HL7 por línea de comandos se descartó por decisión del responsable |
| Condiciones de redistribución de ATC | Cerrado el 2026-12-08: solo se incluyen los 7 códigos de la guía y de la colección, con la cita OMS 2026 |
| CompositionDO en el ejemplo de Postman | Ajuste; por defecto CompositionDONPS según la guía |
| Versión de la guía 0.2.1 (colección) o 0.2.2 (publicada) | Construido sobre 0.2.2 |
| Valores de identificador de organización y de emisor (sourceId) de cada hospital | Ajustes por instancia, a completar con los valores de los organizadores |
| Sistemas de identificador del profesional para PAS y EX | Valores supuestos, ajustes |
| URL del proxy Gazelle | Cerrado el 2026-12-09: `https://gazelle.racsel.org:11001`, valor por defecto de `base_url`. Registra cada transacción; repetir a través de Gazelle todo paso de prueba que necesite evidencia. Su cadena de certificados no incluye el intermedio de Let's Encrypt, por eso `verify_tls` sigue desactivado |
| Columna de documentos del MPI con `status_filter = all` | Brecha abierta, sección 14 |

---

## 14. Solución de problemas

### 14.1 Cómo leer un error

Cada mensaje de error nombra el paso (token, solicitud, búsqueda, recuperación, publicación), la
ruta llamada, el código HTTP y los ajustes a revisar. Cuando la plataforma devuelve un
OperationOutcome, la página muestra una fila por issue: severidad, código, diagnóstico, expresión.
Los diagnósticos con `HAPI-NNNN` vienen de los servidores HAPI detrás de OpenHIM. La tabla de
auditoría guarda el mismo resumen:

```sql
SELECT created_at, action, pid, target_id, outcome, message
FROM paio_dor_audit ORDER BY id DESC LIMIT 20;
```

Los detalles del servidor van al registro de errores PHP de OpenEMR con el prefijo `[PAIO DOR]`.

### 14.2 Por código HTTP o tipo de fallo

| Código o fallo | Significado | Qué revisar |
| --- | --- | --- |
| Faltan ajustes (no se envió nada) | `base_url`, una ruta, `client_id` o `client_secret` vacíos | Los ajustes nombrados en el mensaje |
| Fallo de red | No hay conexión con `base_url` | URL, puerto, cortafuegos, VPN, DNS |
| Tiempo agotado de conexión o de respuesta | Sin respuesta a tiempo | `connect_timeout`, `read_timeout`, estado de la plataforma |
| Error TLS | Certificado no confiable | `verify_tls` (desactivado solo para el laboratorio de pruebas), esquema de `base_url` |
| 401 o 403 en el token | Credenciales rechazadas (`invalid_client`) | `client_id`, `client_secret` de este establecimiento |
| 401 en una llamada | Token vencido o revocado; el cliente renovó una vez y reintentó | Si persiste, credenciales o permisos del cliente en OpenHIM |
| 404 | Ruta incorrecta, o id desconocido (lectura en el MPI: paciente no encontrado; ITI-68: `Document index not found`) | Ajustes de ruta; el id usado |
| 400 o 422 | Contenido FHIR rechazado | La tabla del OperationOutcome; para publicar, primero Validar |
| 409 con `Identificador ambiguo para Patient` | El registro de documentos tiene varios Patient con el mismo identificador | Informar a los organizadores la cédula, la hora y el masterIdentifier; republicar no lo resuelve |
| 500, 501, 502 | Error del servidor de la plataforma | Informar a los organizadores el nombre de la solicitud (por ejemplo ITI-65) y la hora del intento |
| Searchset vacío | No es un error | "Sin resultados" |

### 14.3 Vencimiento del token

Los tokens duran 900 s. El módulo renueva 30 s antes del final y una vez más ante un 401.
"Probar conexión" siempre pide un token nuevo. Un cambio de URL base o de credenciales hace que el
token guardado deje de servir de inmediato.

### 14.4 Publicación bloqueada

La vista previa indica la causa: sin cédula (importar el paciente o completar el campo de cédula),
perfil del autor incompleto (Profesionales, y nombre y apellido en el usuario de OpenEMR), valor de
organización o de emisor vacío (Configuración, Institución), medicamento sin ATC (elegirlo en la
vista previa o agregarlo en Mapeo ATC), errores de reglas locales (la expresión nombra el
elemento).

### 14.5 Brecha conocida: columna de documentos del MPI con estado "all"

Con `status_filter = all`, `Mpi\DocumentCounter` envía `status=current,superseded`, que la
plataforma rechaza con 400 (comprobado de nuevo el 2026-12-08). La página de búsqueda sigue
funcionando; la columna de documentos no muestra número y se escribe una fila de auditoría
`mpi_documents_count` con resultado error. Documentos en la red no se ve afectado. Solución
temporal: mantener `status_filter = current` (por defecto) o desactivar `mpi_documents_column`.
Corrección: que `DocumentCounter` use `DocumentTypes::statuses()` y sume los totales de una
solicitud por estado.

### 14.6 Entorno local: trampa de permisos

Recrear el contenedor `openemr/openemr` (`docker compose up -d` con cambios, `--force-recreate`,
`down` y `up`) hace que el arranque deje los archivos de OpenEMR en solo lectura (carpetas 500,
archivos 400), incluida una carpeta `custom_modules` montada desde el servidor. Después `git pull`
falla. `docker compose restart` no lo provoca. Guardar los modos antes
(`find custom_modules -exec stat -c '%a %n' {} +`, en macOS `stat -f '%Lp %N'`) y restaurar
carpetas y luego archivos. Procedimiento completo: `README.md` y `docs/es/16-instalacion.md`,
apartado 16.9.

### 14.7 Otros

- No aparecen tablas o traducciones de una funcionalidad nueva: abrir cualquier página del módulo;
  `ensureCurrent()` vuelve a aplicar cuando la huella cambió. Si hay un bloqueo tomado, la carga
  siguiente lo reintenta.
- Texto en inglés en una página del módulo: falta un literal en `translations.es.php`;
  `tests/Core/TranslationCoverageTest.php` lo indica. Los textos propios de OpenEMR no son del
  módulo.
- Faltan códigos ATC en el formulario de medicamento: `atc_code_type_enabled` activado y luego
  abrir una página del módulo.

---

## 15. Pruebas

Arnés de pruebas en PHP simple, sin PHPUnit y sin arrancar OpenEMR:

```
docker exec paio_openemr php /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/run.php
```

`tests/run.php` ejecuta cada `*Test.php` en su propio proceso e informa el total (39 archivos, 0
fallidos el 2026-12-08). Piezas principales:

| Pieza | Propósito |
| --- | --- |
| `tests/bootstrap.php` | Carga automática de `src/` y `tests/Support/`, sustituto de `xl()`, `check()`, `checkThrows()`, `fixture()` |
| `Support/FakeTransport` | Encola valores `HttpResult` grabados y registra las solicitudes enviadas |
| `Support/ArraySettingsStore`, `ReversingCipher` | Ajustes sin base de datos ni CryptoGen |
| Sustitutos `sqlQuery`/`sqlStatement`/`sqlInsert` en el espacio de nombres | Repositorios probados sin base de datos |
| `Support/IpsFixtures`, `OptionalFixtures`, repositorios en memoria | Filas de historia, UUID deterministas, almacenes en memoria |
| `tests/fixtures/*.json` | Respuestas grabadas en la plataforma DR (solo pacientes de prueba, sin token) |

Qué cubren las pruebas: caché del token y un reintento ante 401, lectura de OperationOutcome,
validación y restauración de ajustes, registro de funcionalidades y cobertura de traducciones, SQL
de instalación, criterios de búsqueda en el MPI, campos mínimos, cuerpo y puntuaciones de
`$match`, importación y comparador, comparación de datos, validación de profesionales, normalizador
y búsqueda ATC, lectura de ITI-67 y extracción del documentId, lectura de documentos recibidos,
unicidad de adjuntos, constructor del IPS por perfil (elementos obligatorios, meta.profile,
referencias que se resuelven, tres secciones obligatorias), validador local, unión de
medicamentos, secciones opcionales, sección PDF, forma de la transacción, lectura de la respuesta,
destino del reemplazo, verificación, extracción de elementos del IPS y reglas de equivalencia,
controles de seguridad de los puntos de entrada, propiedad de la etiqueta Identificación nacional y
copia en pubpid (issue 20).

Pruebas en el navegador: scripts de Playwright por issue en `paio8/.tools/browser/`
(`issueNN-*.mjs`), con inicio de sesión desde `paio8/.env`. El recorrido completo con dos
instancias está en `docs/es/17-recorrido.md`.

Validación del IPS: reglas locales en cada vista previa; el `$validate` de los organizadores
(`http://169.58.127.30:8080/fhir/Bundle/$validate`) devolvió 0 errores para el documento generado,
con y sin la sección PDF.

---

## 16. Cómo ampliar el módulo

### 16.1 Un ajuste nuevo

Agregarlo al `settings.php` de la funcionalidad que lo usa (o reutilizar una clave de
`02-settings`), con tipo, valor por defecto de la guía, ayuda, grupo y orden; agregar etiqueta y
ayuda a `translations.es.php`; leerlo con `$services->settings()->get('clave')`. Configuración y la
sección de Globales lo muestran sin otro cambio. Para que no aparezca en Configuración, agregue su
clave a `hidden` en `features/21-simplify-settings/settings.php`. Agregar una fila a la sección 9
de este manual.

### 16.2 Una funcionalidad nueva

Crear `features/<NN-slug>/` y los correspondientes `src/<Feature>/`, `templates/<feature>/`,
`public/<feature>/`, pruebas y documentación en español, como describe `docs/ARCHITECTURE.md`. Cada
punto de entrada carga `_bootstrap.php`, comprueba ACL y CSRF, y usa `DorHttpClient` para toda
llamada a la plataforma. Subir `v_patch` en `version.php` cuando cambia el SQL.

### 16.3 Recibir otro tipo de documento (ECR, ONCO)

El transporte y la lista ya manejan cualquier tipo LOINC: `received_document_types` ofrece ECR
(68991-9) y ONCO (115562-1). La vista muestra los recursos desconocidos como JSON. Para mostrarlos
como secciones legibles, ampliar `ReceivedDocumentParser` y `ResourceSummary` con los recursos
nuevos (ConditionCasoEpidemiologicoDO, PrimaryCancerConditionDO, ...).

### 16.4 Producir otro tipo de documento

Reutilizar `TransactionBuilder` (acepta cualquier Bundle de documento con un Patient): agregar un
constructor para el nuevo Bundle y la Composition, un perfil y un código de tipo de
DocumentReference (hoy fijos en DocumentReferenceDONPS y 60591-5 dentro de `TransactionBuilder`),
reglas locales y una página de publicación.

### 16.5 Otro país

Cambiar los ajustes: URL base y rutas, sistemas de identificador, códigos de tipo, base de
perfiles, valores de organización y emisor, etiquetas. Las listas de códigos que hoy son
constantes (`IpsCodes::PATIENT_ID_TYPES`, `SPECIALTIES`, los sistemas de códigos de tipo de
identificador y de especialidad en `IpsCodes` y `PractitionerCodes`) tendrían que pasar a ser
ajustes o un archivo por país.

### 16.6 Mantener este manual al día

Cuando un cambio altera una correspondencia de perfil, un ajuste, una tabla o una llamada a la
plataforma, actualizar la sección correspondiente aquí y en `technical-manual.en.md`. La tabla de
ajustes se puede regenerar con `SettingsCatalogue::fromFeatureArrays()` (ver
`tests/Settings/FullCatalogueTest.php` para cómo cargarlo).
