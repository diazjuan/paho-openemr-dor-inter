# paho-openemr-dor-inter: technical manual

Audience: the owner of the module and any developer who maintains it. The goal is that the whole
module can be understood without reading the code. User documentation for hospitals is separate
(Spanish, `docs/es/`). The Spanish version of this manual is `technical-manual.es.md`; both files
carry the same content.

State of record: module version 0.1.7, code at the end of issue 17 (end to end run of 2026-12-09),
national guide "Guía FHIR DO" 0.2.2 (package `msp.fhir.do`, FHIR R4 4.0.1). Every sample in this
manual is test data. No credential or token appears anywhere.

Contents

1. Purpose and scope
2. Architecture
3. Module structure and feature contract
4. FHIR basics needed for the rest
5. The four identifiers
6. Platform transactions with request and response samples
7. National profiles and field mappings (Track 1)
8. Flows step by step
9. Settings catalogue
10. Module tables
11. Security
12. Platform behaviours found during development
13. Decisions and open items
14. Troubleshooting
15. Testing
16. How to extend

---

## 1. Purpose and scope

The module connects PAIO (OpenEMR 8.3.0) to the national interoperability platform of the
Dominican Republic for the national connectathon, Track 1 (clinical documents). PAIO plays a
health facility, "PAIO Hospital - Republica Dominicana", and is:

- IPS producer: it builds the patient summary (IPS) from the chart in the national profiles and
  publishes it (IHE MHD ITI-65).
- IPS consumer: it lists (ITI-67), retrieves (ITI-68), shows, attaches and imports IPS documents
  published by other facilities.
- LAB consumer: it lists, retrieves, shows and attaches laboratory reports. PAIO never produces
  LAB reports (D6).
- MPI client: it searches the national patient index (MPI), imports a patient, opens the existing
  chart and compares demographics.

Out of scope: Track 2 (oncology) and Track 3 (epidemiological notification) (D4), creating
patients in the MPI, custom clinical forms, any change to OpenEMR core.

Ground rules that shape the code:

- No OpenEMR core change. Integration through core events, core services and module tables only.
- Replicable: nothing per instance is hardcoded. A new hospital installs the module and fills
  Configuración and Profesionales (D14, chapter 16 of the user manual).
- Configuration first: every value the guide leaves open, or that the organizers did not confirm,
  is a setting whose default follows the guide (D13, D14).
- OpenEMR runs in Spanish; every module string goes through `xl()`/`xlt()` with Spanish shipped by
  the module (D20).

---

## 2. Architecture

```
 PAIO (OpenEMR 8.3.0)
   module paho-openemr-dor-inter
     pages (public/*.php + Twig)  ->  services (src/)  ->  DorHttpClient (only HTTP client)
                                                            |  base_url setting
                                                            v
   Gazelle proxy (https://gazelle.racsel.org:11001, all hospitals)  ->  OpenHIM (https://169.58.127.30:5000)
                                                            |
       OpenHIM routes by path:  /auth/token   token (JWT, 900 s)
                                /fhir/...     MPI (HAPI FHIR MDM)
                                /transaction  document mediator  -> index registry + IPS / LAB repositories
                                /DocumentReference  index registry (search)
                                /documents/{id}     mediator (retrieve)
```

Central services of the platform (context.md section 3):

| Service | Role | How PAIO reaches it |
| --- | --- | --- |
| OpenHIM | Interoperability bus, entry point of every call, issues the JWT | `base_url` plus each path setting |
| Gazelle proxy | Entry point in front of OpenHIM, the same for all hospitals (https://gazelle.racsel.org:11001, assigned 2026-12-09). Passes every call to OpenHIM unchanged and records each transaction, so the organizers can monitor and validate the exchanges of every participant. Calls made straight to OpenHIM are not in that record | `base_url`; no code change |
| MPI (HAPI FHIR MDM) | Patient identification, `$match` routed to `$mdm-match` | `{base_url}{fhir_path}/Patient`, `/$match` |
| Document mediator | Validates, classifies and routes ITI-65 transactions; serves ITI-68 | `{publish_path}`, `{retrieve_path}` |
| Index registry | Stores DocumentReference (document metadata), answers ITI-67 | `{search_path}` |
| IPS and LAB repositories | Store the document Bundles | Never called directly; the mediator does it |

What PAIO never calls:

- The internal HAPI ports (MPI 8080, registry 8083, IPS 8084, LAB 8085, ECR 8086, ONCO 8087). MPI
  answers carry `link.url` and `entry.fullUrl` that point to `http://169.58.127.30:8080/fhir/...`;
  ITI-67 entries carry `http://fhir-registry:8080/...`. The module never follows them.
  `DorHttpClient::isPlatformUrl()` compares scheme, host and port with `base_url`.
- Any URL found inside a received document.

One exception to "only DorHttpClient talks to the outside": the optional remote `$validate`
(setting `validate_url`). `Ips\RemoteValidator` posts the document Bundle to that full URL with the
same transport, TLS and timeout settings but no token, because the organizers' validator
(`http://169.58.127.30:8080/fhir/Bundle/$validate`) is outside OpenHIM. It is empty by default.

Inside the module the layers are:

| Layer | Content | Rule |
| --- | --- | --- |
| Endpoints `public/<feature>/*.php` | Load `_bootstrap.php`, check ACL and CSRF, call a page class | No logic beyond request handling |
| Page classes `src/<Feature>/*Page.php` | Build the view variables, call services, write audit rows | No SQL, no HTTP |
| Services `src/<Feature>/*` | Business rules, FHIR building and parsing, repositories | Plain PHP, testable without OpenEMR |
| `Core/Http/DorHttpClient` | Base URL, paths, token, TLS, timeouts, retry | The only class that builds platform URLs |
| Templates `templates/<feature>/` | Twig, every value escaped, every literal translated | No logic |

![Inicio of the module (Spanish UI, test data)](img/technical-manual/02-inicio.png)

---

## 3. Module structure and feature contract

`docs/ARCHITECTURE.md` is the developer contract and stays the reference for file layout. Summary:

| Item | Value |
| --- | --- |
| Folder | `interface/modules/custom_modules/paho-openemr-dor-inter/` |
| PHP namespace | `OpenEMR\Modules\PahoOpenemrDorInter\` mapped to `src/` |
| Twig namespace | `@paio_dor/` mapped to `templates/` |
| Table prefix | `paio_dor_` |
| Settings storage | OpenEMR `globals` rows `paio_dor_<key>`, `gl_index` 0 |
| Log prefix | `[PAIO DOR] ` |
| Menu | One item under the core Modules menu (`modimg`), label from setting `menu_label` |
| Core events used | `MenuEvent::MENU_UPDATE` (menu), `GlobalsInitializedEvent` (Globals section) |
| Core services used | `PatientService` (insert, update), `PatientIssuesService::createIssue`, `Document::createDocument`, `CryptoGen`, `CsrfUtils`, `AclMain`, mPDF |

A feature is one tracker issue and lives in `features/<NN-slug>/`:

| File | Content |
| --- | --- |
| `schema.sql` | OpenEMR SQL Upgrade syntax (`#IfNotTable`, `#IfNotRow`, ...), one guarded block per change |
| `settings.php` | Groups and settings of the feature (section 9) |
| `home.php` | Cards of Inicio, merged by id |
| `translations.es.php` | English source => Spanish text for every literal of the feature |

Install and upgrade: the Module Manager runs the empty root `table.sql`; `ModuleManagerListener`
applies every feature `schema.sql` and translation file on install, enable and upgrade.
`Core\Install\ModuleInstaller::ensureCurrent()` runs on each page load, compares a fingerprint
(name, size, mtime of the feature files) with globals row `paio_dor_sys_install_fingerprint` and
re-applies when it changed, under a MariaDB named lock. Disable and unregister keep all data.

Translations: `TranslationInstaller` writes `lang_constants` and `lang_definitions` for Spanish
(Latin American) and Spanish (Spain) and remembers what it wrote in `paio_dor_translation`, so a
definition edited by a person is never overwritten.

Settings appear in two places: the module page Configuración (validated, grouped, with "Restaurar
valores por defecto" per group, secrets write-only), and Administration > Globals, section "PAIO
Interoperabilidad DOR" (every setting except the secret; validation happens only in
Configuración).

![Globals section of the module, client_id hidden in the picture](img/technical-manual/01-globales-seccion.png)

---

## 4. FHIR basics needed for the rest

- **Resource**: a JSON object with `resourceType` (Patient, Composition, Condition, ...). Each has
  an `id` given by the server that stores it.
- **Bundle**: a container of resources in `entry[]`. Three types matter here:
  - `document`: a clinical document. The first entry is a Composition (the table of contents);
    the other entries are the resources it references. An IPS is a document Bundle.
  - `transaction`: a set of create requests processed together. Each entry has
    `request.method` (`POST`) and `request.url` (resource type). ITI-65 sends one.
    The answer is a `transaction-response` with `response.status` and `response.location` per
    entry.
  - `searchset`: the answer to a search (`GET Patient?...`, `GET DocumentReference?...`), with
    `total` and one entry per match.
- **fullUrl and references**: inside a Bundle each entry has a `fullUrl`; other resources point
  to it with `{"reference": "<fullUrl>"}`. The module uses `urn:uuid:<uuid v4>` for every
  fullUrl it creates, so references resolve inside the Bundle without any server id.
- **meta.profile**: the canonical URL of the profile the resource claims to follow. The guide
  requires it on every resource (CORE-002). The module builds it as
  `{profile_base_url}/{ProfileName}`.
- **Cardinality**: `1..1` exactly one, `1..*` at least one, `0..1` optional. **Must support (MS)**:
  the sender must fill it when the data exists, the receiver must handle it.
- **Binding**: which code list a coded element uses. `required` means only codes of that value
  set; `extensible` means use the value set when a code fits, other codes or text otherwise.
- **CodeableConcept**: `coding[]` (system, code, display) plus `text`.
- **OperationOutcome**: the FHIR error and warning report. Each `issue` has `severity` (fatal,
  error, warning, information), `code`, `diagnostics` (free text) and `expression` (FHIRPath of
  the element). The module shows these four columns in every error table.
- **IHE MHD**: the IHE profile that defines the document sharing transactions on FHIR: ITI-65
  (Provide Document Bundle), ITI-67 (Find Document References), ITI-68 (Retrieve Document). The
  publication is a SubmissionSet (`List`), one DocumentReference (metadata) and the document.

---

## 5. The four identifiers

The platform uses four different ids. They are never interchangeable and the module keeps each
in its own column.

| Id | What it is | Where it comes from | Where the module keeps it | Used for |
| --- | --- | --- | --- | --- |
| `mpiPatientId` | `Patient.id` in the MPI (HAPI) | MPI search answer, `entry.resource.id` (for example 1674) | `paio_dor_patient_link.mpi_patient_id` | `GET {fhir}/Patient/{id}` on Abrir (demographics compare) |
| `indexId` | `DocumentReference.id` in the index registry | ITI-65 `response.location` of the DocumentReference entry; ITI-67 `entry.resource.id` (for example 1678) | `paio_dor_publication.index_id`, `paio_dor_document_seen.index_id` | `relatesTo` target on republish; matching a publication in ITI-67 |
| `bundleId` | `Bundle.id` of the document in the repository | ITI-65 `response.location` of the Bundle entry; `Bundle.id` of the ITI-68 answer | `paio_dor_publication.bundle_id`, `paio_dor_document_seen.bundle_id` | Display and verification |
| `documentId` | Retrieval id of the mediator, 40 characters | Last path segment of `DocumentReference.content.attachment.url` in ITI-67 | `paio_dor_publication.document_id`, `paio_dor_document_seen.document_id`, `paio_dor_attachment.document_id`, `paio_dor_import_item.document_id` | `GET {retrieve_path}` with `{id}` = documentId (ITI-68) |

Rules in the code:

- `Documents\DocumentIdResolver::fromAttachmentUrl()` takes only the last path segment of
  `attachment.url`, checks it against `[A-Za-z0-9\-_.]{1,128}` and never calls the URL. The
  retrieve URL is always rebuilt from `base_url` and `retrieve_path`.
- The ITI-65 answer carries no documentId. The module stores index and bundle ids from the answer
  and fills `document_id` when the user presses **Verificar** (ITI-67 then ITI-68). On the DR
  platform documentId equals the repository Bundle id, but the module does not rely on that.
- The patient's national identifier (system plus value, for example
  `https://digital.msp.gob.do/fhir/sid/cedula|40269418327`) is the key of ITI-67 and of the PAIO
  lookup, not the MPI id.

Other identifiers that are not one of the four:

| Identifier | Meaning |
| --- | --- |
| `Bundle.identifier` (system `document_identifier_system`, value UUID) | Business identifier of the document, stored as `paio_dor_publication.document_identifier`; Verificar checks the retrieved document carries the same value |
| `DocumentReference.masterIdentifier` (`urn:ietf:rfc:3986`, `urn:uuid:...`) | Unique id of this document version, stored as `master_identifier`; Verificar finds the publication in ITI-67 by it |
| `DocumentReference.subject` in the registry (for example `Patient/1370`) | The platform's own copy of the Patient created by ITI-65 conditional create. It is not the MPI id (1674 for the same test patient). The module does not use it |
| `paio_dor_publication.id`, OpenEMR `pid`, `documents.id`, `lists.id` | Local ids |

![Publication history with index id, retrieval id and replaced index (test data)](img/technical-manual/03-historial-ids.png)

---

## 6. Platform transactions with request and response samples

All samples are test data recorded from the DR test platform (fixtures under `tests/fixtures/`)
or produced by the module's builders with the test fixtures. Long values are cut and marked
`(trimmed)` in the text before the block. Every call carries `Authorization: Bearer <token>`
except the token request; the token is never shown.

### 6.1 Token

`POST {base_url}{token_path}` (default `/auth/token`). Built in `DorHttpClient::requestToken()`.

```http
POST /auth/token HTTP/1.1
Content-Type: application/json
Accept: application/json

{"client_id": "<client_id of the facility>", "client_secret": "<secret>"}
```

```json
{"access_token": "<JWT>", "token_type": "Bearer", "expires_in": 900}
```

Rejected credentials answer 401 with `{"error":"invalid_client"}`. The token is kept in the PHP
session for `min(900, expires_in) - 30` seconds, scoped by a SHA-256 of base URL, client_id and
secret, so a change of any of them forces a new token. It is never written to the database, logs
or audit. On a 401 from any other call the client clears the token, asks for a new one once and
retries the call once.

### 6.2 Connection test (Probar conexión)

Token, then `GET {fhir_path}/Patient?_count=1`. Success needs HTTP 2xx and a `Bundle`. The page
shows the latency of each step, or the failing step, HTTP code and the settings to check.

### 6.3 MPI search by cédula

`Mpi\MpiSearchService`. With a cédula only the identifier is sent (dashes and spaces removed):

```http
GET /fhir/Patient?identifier=https%3A%2F%2Fdigital.msp.gob.do%2Ffhir%2Fsid%2Fcedula%7C40269418327
Accept: application/fhir+json
```

Answer (fixture `mpi-searchset-cedula-40269418327.json`, `meta` trimmed). Note `link.url` and
`fullUrl` on the internal port 8080:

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

An empty answer (`"total": 0`, no `entry`) is not an error: the page shows "Sin resultados".

### 6.4 MPI search by demographics

Without a cédula at least `mpi_min_fields` fields (default 2) are required. Parameters combine
with AND in form order: `given`, `family` (prefix match on the platform), `birthdate`
(`YYYY-MM-DD`), `gender`, `address-state`, `phone`, `email`. FHIR separators (`, | $ \`) are refused
in the form.

```http
GET /fhir/Patient?family=bundl&birthdate=2001-01-25
```

The answer is a searchset as in 6.3 (fixture `mpi-search-family-bundl-birthdate-2001-01-25.json`,
three patients 1672, 1673, 1674).

### 6.5 MPI read

On Abrir the module reads the linked patient by MPI id for the demographics compare:

```http
GET /fhir/Patient/1674
```

Answer: one Patient as in 6.3. HTTP 404 means "paciente no encontrado" in the MPI.

### 6.6 MPI $match (Posibles coincidencias)

`Mpi\MpiMatchService`. `POST {fhir_path}/$match` with a `Parameters` body. The `resourceType`
parameter is required by the platform: without it the MPI answers 500 HAPI-0389. The Patient
carries only the filled fields, `meta.profile` PatientDO and, when typed, the identifier with the
configured type (CED). The given name is sent as typed (one element).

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

Answer (fixture `mpi-match-bundless-2001-01-25.json`, resources trimmed to id and name):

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

The page shows the score as a percentage and the match grade.

### 6.7 ITI-65 publish (Provide Document Bundle)

`Publish\PublishService` and `Publish\TransactionBuilder`. `POST {publish_path}` (default
`/transaction`) with a `BundleTransaccDO`. Entry order: List (SubmissionSet), DocumentReference,
document Bundle (BundleNPSDO), Patient (a copy of the document Patient under its own fullUrl).

Sample produced by the module with the test fixture (patient of the guide example, fictitious).
The document Bundle and the Patient are trimmed; section 7 shows every resource.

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

Notes on the sample:

- `relatesTo` is present only when `republish_mode` = `replace` and the chart has an earlier
  successful publication from PAIO (section 8.9).
- `author` and `custodian` of the DocumentReference are sent by identifier (no resource in the
  transaction) when `publish_docref_org` is on and the organization value is set. The guide
  example sends neither.
- Every resource also carries a generated `text` narrative (removed above).

Success answer (fixture `publish-iti65-200-transaction-response.json`, HAPI outcomes trimmed):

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
        "diagnostics": "Successfully conditionally created resource \"2\". Existing resource matched URL \"identifier=https%3A%2F%2Fdigital.msp.gob... (trimmed)"}]}}}
  ]
}
```

`TransactionResponseParser` reads `response.location` per entry (type and id before
`_history`), so index id 1678 and bundle id `c73c1c32...` are stored. Entry status 300 or more,
or any outcome issue of severity error or fatal, makes the attempt an error.

Error answer (fixture `publish-iti65-400-operation-outcome.json`, document with an impossible
birth date and no family name, sent through the service in a test run):

```json
{"resourceType": "OperationOutcome", "issue": [{"severity": "error", "code": "processing",
  "diagnostics": "Repositorio clínico: HTTP 400. Revisar repositorio clínico antes de reintentar."}]}
```

### 6.8 ITI-67 search (Find Document References)

`Documents\DocumentRegistryService`. One request per status; types joined with a comma in one
`type` parameter (the platform refuses a repeated `type`):

```http
GET /DocumentReference?patient.identifier=https%3A%2F%2Fdigital.msp.gob.do%2Ffhir%2Fsid%2Fcedula%7C40269418327&status=current&type=http%3A%2F%2Floinc.org%7C60591-5%2Chttp%3A%2F%2Floinc.org%7C11502-2
```

Answer (fixture `documents-iti67-cedula-40269418327.json`, first entry, `text` and `meta` trimmed):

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

The entry has no `author` and no `custodian` even when the publisher sent them, so the list reads
the issuing organization from the document itself (section 12).

### 6.9 ITI-68 retrieve (Retrieve Document)

`Documents\DocumentRetrieveService`. `GET {retrieve_path}` with `{id}` replaced by the documentId:

```http
GET /documents/cdbf8eb209f027dd2148220777af1fc7db995ebe
Accept: application/fhir+json
```

Answer (fixture `documents-iti68-lab-cdbf8eb2.json`, entries reduced to their type):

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

A missing document answers 404 with `{"error":"Document index not found"}`, which is not an
OperationOutcome; the module shows the HTTP code and the step.

### 6.10 Remote $validate (optional)

When `validate_url` is set, **Validar** posts the document Bundle (not the transaction) to that
URL, without a token, and shows the returned OperationOutcome. The organizers' validator answered
0 errors for the module's IPS, with terminology warnings and "does not match any known slice"
information messages only.

---

## 7. National profiles and field mappings (Track 1)

Canonical base of every national profile: setting `profile_base_url`, default
`https://digital.msp.gob.do/fhir/conectaton/StructureDefinition`. Rules come from
`ig-0.2.2/profile-rules.txt`. Card. = cardinality in the guide (inherited IPS rules included
where they matter). "Guide" in the notes means the national guide 0.2.2.

OpenEMR sources are written `table.column`. Builders: `Ips\IpsBuilder`, `Ips\ResourceFactory`,
`Ips\ClinicalResourceFactory`, `Ips\Optional\OptionalResourceFactory`, `IpsPdf\PdfSectionBuilder`,
`Publish\TransactionBuilder`. Readers: `Ips\ChartReader`, `Ips\ChartAssembler`,
`Ips\MedicationMerger`, `Ips\Optional\OptionalChartReader`.

### 7.1 Code systems and value sets used

| Element | System | Codes | Source |
| --- | --- | --- | --- |
| Identifier type (patient and practitioner) | `https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSIdentificadoresPersona` | Patients (VSTipoIdentifPacDO): CED, PAS, NSS, RN, MR. Practitioners (VSTipoIdentifProfDO): CED, PAS, EX | Guide |
| Specialty | `https://digital.msp.gob.do/fhir/conectaton/CodeSystem/CSEspecialidadDO` | MG, MI, PED, GINOBS, CARD, ENF, FARM (VSEspecialidadDO) | Guide |
| Document and section types | `http://loinc.org` | 60591-5 IPS, 11450-4 problems, 10160-0 medications, 48765-2 allergies, 11369-6 immunizations, 30954-2 results, 8716-3 vital signs, 99999-9 PDF (setting) | Guide and IPS |
| Organization type | `http://terminology.hl7.org/CodeSystem/organization-type` | `prov` by default (setting) | Guide examples |
| Conditions | `http://hl7.org/fhir/sid/icd-10`, `http://id.who.int/icd/release/11/mms`, `http://snomed.info/sct`, RxNorm | From the OpenEMR code type of `lists.diagnosis` (ICD10, ICD11, SNOMED-CT, RXCUI) | `IpsCodes::CODE_SYSTEMS` |
| Medications | `http://www.whocc.no/atc` (setting `atc_system`) | ATC, extensible binding `medicamentos-do-vs` | Guide, D9 |
| Clinical and verification status | HL7 terminology `condition-clinical`, `condition-ver-status`, `allergyintolerance-clinical`, `allergyintolerance-verification` | FHIR codes | FHIR R4 |
| Empty section reason | `http://terminology.hl7.org/CodeSystem/list-empty-reason` | `unavailable` | IPS |
| Second surname | extension `SegundoApellidoDO` (setting `second_surname_extension_url`) | `valueString` | Guide, D12 |
| Vaccines | `http://hl7.org/fhir/sid/cvx` | CVX of `immunizations.cvx_code` | IPS (optional) |
| Units | `http://unitsofmeasure.org` | UCUM | IPS (optional) |

### 7.2 BundleNPSDO (the IPS document)

Base IPS Bundle. Composition must be CompositionDONPS; Patient PatientDO; Practitioner
PractitionerDO; Organization OrganizationDO.

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/BundleNPSDO` | CORE-002 |
| `identifier.system` | 1..1 | setting `document_identifier_system` | Default `https://digital.msp.gob.do/fhir/sid/documento` |
| `identifier.value` | 1..1 | random UUID v4 at build time | Stored as `paio_dor_publication.document_identifier` |
| `type` | 1..1 | fixed `document` | |
| `timestamp` | 1..1 | build time, ISO 8601 with offset | Same value used as Composition.date |
| `entry[0]` | 1..1 | Composition | Must be first |
| `entry[].fullUrl` | 1..1 | `urn:uuid:<uuid>` per entry | Local validation checks the pattern |
| entries | | Patient, Organization, Practitioner (when an author is chosen), Condition, AllergyIntolerance, MedicationStatement, optional sections, Binary (PDF) | Every reference resolves inside the Bundle |

### 7.3 CompositionDONPS (default) or CompositionDO

Profile from setting `composition_profile` (default CompositionDONPS as the guide requires; option
CompositionDO as in the Postman example).

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/{composition_profile}` | |
| `status` | 1..1 | fixed `final` | |
| `type` | 1..1 | LOINC 60591-5 "Patient summary Document" | |
| `subject` | 1..1 | reference to the Patient entry | PatientDO |
| `date` | 1..1 | build time | |
| `author` | 1..* | setting `composition_author`: `both` (default) Practitioner then Organization, `practitioner`, `organization` | With `practitioner` and no author profile, the Organization is used so author is never empty |
| `title` | 1..1 | "Resumen del paciente: " + given names, family, second surname | |
| `custodian` | 0..1 (MS) | reference to the Organization entry | OrganizationDO |
| `section` Problems | 1..1 (IPS) | LOINC 11450-4, title "Condiciones del Paciente" | Always present |
| `section` Medications | 1..1 (IPS) | LOINC 10160-0, title "Medicamentos" | Always present |
| `section` Allergies | 1..1 (IPS) | LOINC 48765-2, title "Alergias" | Always present |
| `section.text` | 1..1 | narrative: items joined with "; " | |
| `section.emptyReason` | 0..1 | `list-empty-reason#unavailable` with narrative "No hay información registrada en la historia clínica." | When the section has no entry |
| `section.entry` | 0..* | references to the resources of the section | |
| Optional sections | 0..1 each | Immunizations 11369-6, Results 30954-2, Vital signs 8716-3 | Only when the setting is on (D8), section 7.12 |
| PDF section | 0..1 | code `pdf_section_code` (99999-9), title `pdf_section_title` | Only when PDFs are chosen (D3a), section 7.13 |

### 7.4 PatientDO

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/PatientDO` | |
| `identifier` | 1..* | `paio_dor_patient_link` (system, value, type) when the chart was imported; otherwise the column of setting `patient_cedula_field` (`patient_data.ss` or `patient_data.pubpid`) with `patient_identifier_system` and `patient_identifier_type` | No identifier blocks publishing ("El paciente no tiene cédula") |
| `identifier.type` | 1..1, required binding VSTipoIdentifPacDO | link `identifier_type`, else setting `patient_identifier_type` (CED) | Display from the code (for example "Cédula") |
| `identifier.system` | 1..1 | link `identifier_system`, else `patient_identifier_system` | |
| `identifier.value` | 1..1 | link `identifier_value`, else `ss` or `pubpid` | |
| `name.family` | 1..1 | `patient_data.lname`, with the second surname removed when `lname` ends with it | The module never splits a last name on its own (D12) |
| `name.given` | 1..* | `patient_data.fname` + `mname`, split on spaces | |
| `name.extension` SegundoApellidoDO | 0..1 MS | `paio_dor_patient_link.second_surname` | URL from setting `second_surname_extension_url` |
| `telecom` | 0..* | `phone_cell`, else `phone_home` (system phone); `email` (system email) | Omitted when empty |
| `gender` | 1..1 | `patient_data.sex`: Female/F to `female`, Male/M to `male`, else `unknown` | |
| `birthDate` | 0..1 | `patient_data.DOB` | Omitted when empty or `0000-00-00` |
| `address.line`, `city`, `state`, `postalCode`, `country` | MS (city, state, country) | `street`, `city`, `state`, `postal_code`, `country_code` | Empty parts omitted |

### 7.5 PractitionerDO

The author is chosen on Publicar IPS (default: the logged-in user). Data from OpenEMR `users` plus
`paio_dor_practitioner` (D11), maintained in Profesionales.

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/PractitionerDO` | |
| `identifier.type` | MS, required binding VSTipoIdentifProfDO | `paio_dor_practitioner.id_type` (CED, PAS, EX) | Type system CSIdentificadoresPersona |
| `identifier.system` | 1..1 (CORE-004) | setting by type: `practitioner_system_ced`, `practitioner_system_pas`, `practitioner_system_ex` | PAS and EX defaults are assumed values in the guide naming; the guide example sends no system |
| `identifier.value` | 1..1 | `paio_dor_practitioner.id_value` | Missing type or value blocks publishing |
| `name.family` | 1..1 | `users.lname` without the second surname when it ends with it | |
| `name.given` | 1..* | `users.fname` split on spaces | A user without first name blocks publishing (seen in the end to end run) |
| `name.extension` SegundoApellidoDO | 0..1 MS | `paio_dor_practitioner.second_surname` | |
| `qualification.code` | required binding VSEspecialidadDO | `paio_dor_practitioner.specialty_code`, else setting `practitioner_default_specialty` (MG) | The preview shows an information note when the default is used |

Only users with `authorized = 1`, `active = 1` and a username are listed as authors.

### 7.6 OrganizationDO

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/OrganizationDO` | |
| `identifier.system` | 1..1 | setting `org_identifier_system` | Default `https://digital.msp.gob.do/identifiers/organization` |
| `identifier.value` | 1..1 | setting `org_identifier_value` | Per instance, empty by default; empty blocks publishing |
| `active` | MS | fixed `true` | |
| `type` | MS | setting `org_type` on `organization-type` | Default `prov` |
| `name` | 0..1 | OpenEMR facility name (primary business entity, else first active), fallback setting `facility_name` (issue 21) | |
| `telecom`, `address`, `partOf` | MS | not sent | No source in the settings yet |

### 7.7 ConditionDO

Source: `lists` rows with `type = 'medical_problem'`, `activity = 1` and `enddate` empty or not
before today, newest first, at most 200.

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/ConditionDO` | |
| `clinicalStatus` | 0..1 | fixed `active` | Only active rows are sent |
| `verificationStatus` | MS | `lists.verification` when it is a FHIR code (unconfirmed, provisional, differential, confirmed, refuted, entered-in-error) | Omitted otherwise |
| `code.coding` | 1..1 (IPS) | `lists.diagnosis` (`TYPE:code;TYPE:code`): each code whose type has a known system | ICD-10 in the guide examples; ICD-11 as recorded |
| `code.text` | | `lists.title` | A code type without a known system is dropped; the text stays |
| `subject` | 1..1 | Patient entry | |
| `onsetDateTime` | 0..1 | `lists.begdate` | |
| `recordedDate` | MS | `lists.date` | |
| `note` | MS | `lists.comments` | |
| `recorder`, `encounter` | MS | not sent | Gap: `lists` holds the user name, not a Practitioner the document carries |

### 7.8 AllergyIntoleranceDO

Source: `lists` rows with `type = 'allergy'`, same activity rule.

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/AllergyIntoleranceDO` | |
| `clinicalStatus` | MS | fixed `active` | |
| `verificationStatus` | MS | `lists.verification` when it is unconfirmed, confirmed, refuted or entered-in-error | |
| `criticality` | MS | `lists.severity_al`: mild, mild_to_moderate, moderate to `low`; moderate_to_severe, severe, life_threatening_severity, fatal to `high` | |
| `code` | 1..1 (IPS) | codes of `lists.diagnosis` when present, text `lists.title` | Guide examples use text only |
| `patient` | 1..1 | Patient entry | |
| `onsetDateTime`, `recordedDate` | | `begdate`, `date` | |
| `note` | | `comments` | |
| `category`, `recorder` | MS | not sent | No reliable source in `lists` |

### 7.9 MedicationStatementDO

Source by setting `medications_source` (D10): `both` (default) merges `lists` rows with
`type = 'medication'` and active rows of `prescriptions` (`active = 1`, end date empty or not
before today). Duplicates merge on the ATC code, else on the normalized drug name
(`Atc\DrugNameNormalizer`: lower case, no accents, single spaces). At most 200.

ATC lookup (`Atc\AtcLookupService`): 1) coded: `lists.diagnosis` holds `ATC:<code>` (picked in the
issue form, code type ATC added by the module); 2) mapped: `paio_dor_atc_map` has the normalized
name; 3) unmapped. Prescriptions have no code field, so they use the map only.

| FHIR element | Card. | OpenEMR source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/MedicationStatementDO` | |
| `status` | MS | fixed `active` | |
| `medicationCodeableConcept.coding` | 1..1, extensible binding to ATC | ATC code and display from the lookup, system setting `atc_system` | Unmapped: setting `atc_unmapped_behaviour` `block` (default, blocks publishing with an inline picker) or `text` (sent as text with a warning) |
| `medicationCodeableConcept.text` | | `lists.title` or `prescriptions.drug` | Always sent |
| `subject` | 1..1 | Patient entry | |
| `effectiveDateTime` | 1..1 (IPS effective[x]) | `lists.begdate` or `prescriptions.start_date`, else document time | |
| `dateAsserted` | MS | document time | |
| `dosage.text` | 0..* | `prescriptions.dosage` + `drug_dosage_instructions` | Kept from the first source that has it |
| `note` | MS | `lists.comments` or `prescriptions.note` | |
| `informationSource` | MS | not sent | |

### 7.10 Narrative

Every built resource carries `text.status = generated` and a one paragraph XHTML `div`
(`ResourceFactory::narrative()`, text escaped). Spanish wording: "Paciente: ...", "Profesional: ...",
"Metadatos del documento clínico", "Conjunto de envío de documentos (SubmissionSet)".

### 7.11 DocumentReferenceDONPS, ListDO, BundleTransaccDO

DocumentReferenceDONPS (base DocumentReferenceDO, base IHE MHD Minimal DocumentReference):

| FHIR element | Card. | Source or setting | Notes |
| --- | --- | --- | --- |
| `meta.profile` | 1..* | `{profile_base_url}/DocumentReferenceDONPS` | |
| `masterIdentifier` | 1..1 (MHD) | `urn:ietf:rfc:3986` + `urn:uuid:<uuid>` | Stored as `master_identifier` |
| `status` | 1..1, pattern `current` | fixed | |
| `type` | 1..1, pattern LOINC 60591-5 | fixed | |
| `subject.reference` | 1..1 | fullUrl of the Patient entry of the transaction | |
| `date` | 1..1 | build time | |
| `author`, `custodian` | MS (custodian) | identifier `org_identifier_system`/`org_identifier_value`, display `facility_name` | Only when `publish_docref_org` is on and the value is set |
| `relatesTo` | 0..* | `code = replaces`, `target = DocumentReference/{index_id}` of the last successful publication of the chart | Only with `republish_mode = replace` (D7) |
| `content.attachment.contentType` | MS | `application/fhir+json` | |
| `content.attachment.url` | MS | fullUrl of the document Bundle entry | The mediator replaces it by the retrieve URL |

ListDO (MHD SubmissionSet):

| FHIR element | Card. | Source or setting | Notes |
| --- | --- | --- | --- |
| `extension` ihe-sourceId | 1..1 (MHD) | system `source_id_system`, value `source_id_value` | Value per instance; empty blocks publishing ("emisor") |
| `status` / `mode` | 1..1 | `current` / `working` | |
| `code` | 1..1 | `MHDlistTypes#submissionset` | |
| `subject` | 1..1 | Patient entry | |
| `date` | 1..1 | build time | |
| `entry.item` | 1..* | DocumentReference entry | |

BundleTransaccDO (base IHE MHD Minimal ProvideBundle): `type = transaction`, entries 4 or more:
SubmissionSet (ListDO) 1, DocumentRefs exactly 1, FhirDocuments exactly 1, Patient 1 or more. The
module sends exactly four entries, all `POST`. The guide lists DocumentReferenceDO, DONotif,
DOOnco and DOLab as allowed DocumentRefs types; DocumentReferenceDONPS derives from
DocumentReferenceDO and the organizers' `$validate` accepted it.

### 7.12 Optional IPS sections (D8, off by default)

The national guide has no profile for these; the IPS profiles apply. Profile base: setting
`ips_optional_profile_base` (default `http://hl7.org/fhir/uv/ips/StructureDefinition`). Vital
signs use the FHIR R4 core profiles (`http://hl7.org/fhir/StructureDefinition/<name>`).

| Section | Setting | Resource and profile | OpenEMR source | Mapping |
| --- | --- | --- | --- | --- |
| Immunizations 11369-6 | `ips_section_immunizations` | Immunization, `Immunization-uv-ips` | `immunizations` (not `added_erroneously`, completion status empty, completed or partially administered), at most 200 | `vaccineCode` CVX `cvx_code` with text from `codes` (CVX) or list option; `occurrenceDateTime` `administered_date`; `lotNumber`; `note`; status `completed` |
| Results 30954-2 | `ips_section_results`, `ips_results_max` (20) | Observation, `Observation-results-laboratory-pathology-uv-ips` | `procedure_result` joined to `procedure_report` and active `procedure_order` of the patient | `code` LOINC `result_code` when it is LOINC, text `result_text`; `valueQuantity` (UCUM when the unit is valid) or `valueString`; `interpretation` from `abnormal`; `referenceRange.text` from `range`; `status` from `result_status`; category laboratory; performer the Organization |
| Vital signs 8716-3 | `ips_section_vital_signs`, `ips_vital_signs_entries` (1) | Observation, core profiles `bp`, `heartrate`, `resprate`, `bodytemp`, `oxygensat`, `bodyweight`, `bodyheight`, `bmi`, `headcircum` | last N `form_vitals` rows of non deleted `vitals` forms | One Observation per measure with LOINC (85354-9 with components 8480-6 and 8462-4, 8867-4, 9279-1, 8310-5, 2708-6, 29463-7, 8302-2, 39156-5, 9843-4) and UCUM units |

### 7.13 PDF section and BinaryDO (D3a)

The IPS has no PDF section in the guide. When `pdf_attach_allowed` is on, Publicar IPS shows the
checkbox "Adjuntar PDF de la historia" (default `pdf_attach_default`, off) and the PDFs of the
chart (`documents` with `foreign_id = pid`, `mimetype = application/pdf`, not deleted). Each file
is checked for the `%PDF-` header and the limits `pdf_max_files` (5), `pdf_max_file_kb` (2048) and
`pdf_max_total_kb` (5120).

| FHIR element | Source or setting | Notes |
| --- | --- | --- |
| Composition section | code LOINC `pdf_section_code` (99999-9 as in LAB), title `pdf_section_title` ("Documento PDF"), narrative lists the file names and dates | Last section |
| Binary `meta.profile` | `{profile_base_url}/BinaryDO` | |
| Binary `contentType` | `application/pdf` | MS in BinaryDO |
| Binary `securityContext` | Patient entry | |
| Binary `data` | base64 of the file | About one third larger than the file |

Checked 2026-12-08 (issue 14): an IPS with this section and one Binary passes the organizers'
`$validate` with 0 errors, is accepted by ITI-65 and comes back intact through ITI-68.

### 7.14 Received documents (consumer side)

`Documents\ReceivedDocumentParser` reads BundleNPSDO (IPS) and BundleLabDO (LAB: CompositionDOLab
with sections 11502-2 to DiagnosticReportDO and 99999-9 to BinaryDO, Observations when present).
Narrative XHTML is turned into text, references resolve inside the Bundle only, resources of an
unknown type are kept as raw JSON in a collapsible block, PDFs (Binary `application/pdf`) are
offered inline and for download. Nothing is dropped and no URL of the document is called.

Received profiles, element by element (where each value lands in PAIO):

| Profile and FHIR element | Card. | OpenEMR target or use | Notes |
| --- | --- | --- | --- |
| DocumentReferenceDONPS / DOLab `id` (ITI-67) | 1..1 | `document_seen.index_id` | indexId |
| `content.attachment.url` | MS | `document_seen.document_id` (last path segment) | documentId; URL never called |
| `type.coding` (LOINC) | 1..1 | `document_seen.type_code`, type label in the list | 60591-5 IPS, 11502-2 LAB, 68991-9 ECR, 115562-1 ONCO |
| `status` | 1..1 | `document_seen.status`, "Vigente" / "Reemplazado" | |
| `date` | 1..1 | `document_seen.document_date` (server time) | List order, newest first |
| `masterIdentifier.value` | 1..1 | matching on Verificar | |
| `custodian.display`, `author.display` | MS | `document_seen.issuing_org` | Absent on the DR registry; read from the document instead |
| BundleNPSDO / BundleLabDO `id` (ITI-68) | 1..1 | `document_seen.bundle_id` | bundleId |
| `identifier`, `timestamp`, `meta.profile` | 1..1 | header of Ver documento | |
| Composition `custodian`, `author` | MS | issuing organization (custodian, else Organization author, else first Organization) and author names | Cached in `document_seen.issuing_org` |
| Composition `section` (title, code, entries, text) | 1..* | one block per section in Ver documento and in the generated summary | Narrative as text |
| CompositionDOLab section 11502-2 to DiagnosticReportDO: `code`, `effective[x]`, `issued`, `conclusion`, `conclusionCode`, `result` (Observations), `presentedForm` | 1..1 (section) | shown in Ver documento and the summary | Observations one level deep |
| CompositionDOLab section 99999-9 to BinaryDO (`contentType` `application/pdf`, `data`) | 1..1 (section) | PDF viewer; "Adjuntar a la historia" saves it to `documents` in `documents_category` (`attachment.kind = pdf`), file name like `LAB-20261130-cdbf8eb2.pdf` | Also inline `presentedForm` PDFs |
| Patient `identifier` (system and value) | 1..* | must match the chart's national identifier to import items | |
| ConditionDO `code`, `verificationStatus`, `onset[x]` (else `recordedDate`), `clinicalStatus` | | `lists` type `medical_problem`: `diagnosis` (`TYPE:code`), `title`, `verification`, `begdate`; status and other details in `comments` | Import, D5 |
| AllergyIntoleranceDO `code`, `verificationStatus`, `onset[x]`, `reaction.severity` | | `lists` type `allergy`: same columns plus `severity_al` | Import, D5 |
| MedicationStatementDO `medicationCodeableConcept`, `effective[x]`, `dosage` | | `lists` type `medication`, `diagnosis` `ATC:<code>`, `begdate`; dosage text in `comments` | Import, D5 |
| Any other resource | | raw JSON block in Ver documento | Never dropped |

Import of IPS items (`ImportIps\IpsItemExtractor`): Condition to `lists.type = medical_problem`,
AllergyIntolerance to `allergy`, MedicationStatement to `medication`. The first coding whose
system maps to an OpenEMR code type (ICD-10 to `ICD10`, ICD-11 to `ICD11`, SNOMED, RxNorm, ATC
system to `ATC`) is stored in `lists.diagnosis` as `TYPE:code`; other codes go to the comment.
`lists.title` takes the text or display (at most 255 characters). The comment names the source:
"Importado del IPS de {organización}, fecha del documento {fecha}" plus the code and status found
in the document.

---

## 8. Flows step by step

Module tables are named without the `paio_dor_` prefix where the context is clear.

### 8.1 Configure (administrator, `admin/super`)

1. Configuración (`public/settings/index.php`) lists every group and setting of the catalogue.
2. Save validates each value (`SettingValidator`), writes changed rows to `globals`, encrypts
   `client_secret` with CryptoGen, and writes audit `settings_save`.
3. "Restaurar valores por defecto" per group restores defaults (secret kept), audit
   `settings_restore_defaults`.
4. "Probar conexión" (`public/settings/test_connection.php`, JSON, CSRF) runs 6.2.
   Tables: `globals`, `audit`.

### 8.2 Inicio

Shows country and facility labels, a connection badge (`public/connection_status.php`, the same
check as 6.2 with the cached token reused), the cards of every feature and "Últimas publicaciones" (latest rows of
`publication`). Each load purges audit rows older than `audit_retention_days`, at most 5000 per
load.

### 8.3 MPI search, import, open (`patients/demo`)

1. Buscar paciente (`public/mpi/search.php`): 6.3 or 6.4, or 6.6 with "Posibles coincidencias".
2. Each result shows whether it exists in PAIO (`Mpi\PatientMatcher`: link by identifier, then by
   MPI id, then the cédula field of `patient_data`, then `pubpid` when the copy is on) and, when `mpi_documents_column` is on, the
   count of network documents for the first 20 rows (ITI-67 `Bundle.total`).
3. **Importar** (`public/mpi/import.php`, POST, CSRF): re-reads the MPI record by id, refuses a
   record without the configured identifier, given name, first surname, full birth date or sex
   male/female; under a named lock and a database transaction creates the chart through
   `PatientService::insert()` (`fname` first given name, `mname` the others, `lname` family,
   `DOB`, `sex`, address, phone in `phone_cell` when `use = mobile`, email, the cédula in the
   column of `patient_cedula_field`, plus `pubpid` when `patient_cedula_copy_pubpid` is on) and the `patient_link` row (system, value, type, MPI id,
   second surname, user). Opens the chart.
4. **Abrir**: opens the existing chart; no duplicate is created.
   Tables: `patient_link`, `patient_data` (core), `audit` (`mpi_search`, `mpi_match`, `import`,
   `open`).

### 8.4 Demographics compare on Abrir (D1, setting `demographics_compare`)

`public/demographics/open.php` reads 6.5 and compares given names, first surname, second surname,
sex, birth date, province, city, country, phone and email. Differences are listed with
checkboxes. "Actualizar datos" reads the MPI again (posted values are never trusted) and writes
only the ticked fields through `PatientService::update()`; the second surname goes to
`patient_link`. When at least one field is ticked and `patient_cedula_copy_pubpid` is on, the
cédula columns (`ss`, `pubpid`) that differ from the MPI cédula are written in the same update
(`NationalId\CedulaColumns::pending()`). Tables: `patient_link.last_compared_at`, `patient_data` (core), audit
`demographics_compare`, `demographics_update`.

### 8.4a National ID label and pubpid copy (issue 20)

The cédula stays in `patient_data.ss`. `NationalId\NationalIdSync::apply()` runs from
`ModuleInstaller::install()` (install, enable, upgrade_sql and the first page load after the
feature files change) and from `SettingsPage` after a save or a group restore that changed
`national_id_label`, `patient_cedula_copy_pubpid` or `patient_cedula_field`. It:

1. Writes `national_id_label` into two data rows, never core code (`NationalId\NationalIdLabel`):
   `layout_options` form `DEM` field `ss` (core title "S.S.") and `list_options` list
   `ptlistcols` option `ss` (Patient Finder column, core title "SSN"). A row is changed only while
   its title is the core default or the last value the module wrote, kept in globals
   `paio_dor_sys_national_id_title` and `paio_dor_sys_national_id_finder`. The update carries
   `AND title = <old>` so a concurrent edit in Admin wins. Both titles are rendered through
   `xl()`, so the new constant "National ID" shows as "Identificación nacional"
   (`features/20-national-id/translations.es.php`). The core constants "S.S.", "SS" and "SSN"
   are not touched: "S.S." also labels the insurance subscriber SSN on the new patient form.
2. When the copy is on and the field is `ss`, copies the linked cédula into `pubpid` for charts
   that have a `paio_dor_patient_link` row, hold that cédula in `ss` and still carry the OpenEMR
   default `pubpid` (the pid as text) or an empty one. The comparison uses `BINARY` because
   `patient_data` (utf8mb4_general_ci) and the module tables (uca1400) have different collations.
   Hand-made charts are not changed.
3. Writes one audit row `national_id_apply` when something changed.

Failures in the installer path are logged and do not stop the install. Disabling the module keeps
the titles. To restore: empty `national_id_label`, then set "S.S." in Admin > Forms > Layouts
(Demographics, field ss) and "SSN" in Admin > Forms > Lists (Patient List Columns, option ss).

Core screens that still show "SS", "SSN" or "S.S." from code (not data), left unchanged:
`interface/main/finder/patient_select.php`, `multi_patients_finder.php`,
`interface/main/calendar/find_patient_popup.php`, `interface/patient_file/summary/browse.php`,
`interface/orders/patient_match_dialog.php`, `library/report.inc.php`,
`interface/patient_file/letter.php`, `interface/reports/collections_report.php`,
`interface/billing/indigent_patients_report.php`, and the insurance subscriber "S.S." in
`interface/new/new_comprehensive.php`. The chart header shows `pubpid`, so it now shows the
cédula.

### 8.5 New documents notice on Abrir (D2, setting `documents_notice_on_open`)

On Abrir the module stores the start of the current care in `care_start`, runs ITI-67 for the
patient and shows how many documents are new: a document is new when its `document_seen` row was
first written at or after the start of the current care. Needs `patients/med`.

### 8.6 Network documents list and view (`patients/med`)

1. Documentos en la red (`public/documents/index.php`): patient selector (PAIO charts with a
   national identifier), ITI-67 per status of `status_filter` (`all` sends two requests), types of
   `received_document_types`, newest first.
2. Each row is upserted in `document_seen` (document id, index id, type, status, date, issuing
   organization, first and last seen). The organization comes from the index when present, else
   from the document Composition custodian, read with ITI-68 for at most `documents_org_lookup_max`
   documents per list and cached in the row.
3. **Ver** (`public/documents/view.php`): ITI-68, parsed view (7.14), PDFs through
   `public/documents/pdf.php` (`application/pdf`, `Content-Disposition`, `nosniff`, no cache).
   Audit `documents_list`, `document_view`.

![Network documents of the test patient: the IPS republished with relatesTo stay "Vigente"](img/technical-manual/04-documentos-red.png)

### 8.7 Attach to the chart (D2, D3b)

"Adjuntar a la historia" (`public/documents/attach.php`, POST, CSRF): retrieves the document again,
claims the row `(pid, document_id, kind)` in `attachment` (unique key, so a double click or a
second attempt is refused), then saves through OpenEMR `Document::createDocument()` in the
category `documents_category` (created when missing): the PDF the document carries (`kind = pdf`),
or a generated summary (`kind = summary`) as PDF (mPDF) or text per `received_summary_format`. A
failed save frees the claim. Tables: `attachment`, `documents` and `categories` (core), audit.

### 8.8 Build, preview and validate the IPS (`patients/med`)

1. Publicar IPS (`public/ips/index.php`): patient search (name, cédula, external id), author
   selector (default the logged-in user).
2. `ChartReader` reads the chart (7.4 to 7.12) and `IpsBuilder` builds the document.
3. `IpsPreview` shows each section and item, and warnings. Blocking: no national identifier,
   author without complete profile, empty `org_identifier_value`, medication without ATC when
   `atc_unmapped_behaviour = block`, and every error of the local rules when `local_validation`
   is on. Not blocking: default specialty used, medication sent as text, chart truncated at 200
   rows.
4. The ATC picker in the preview saves a row in `atc_map` (audit `ips_atc_map_save`).
5. **Validar**: local rules (`IpsValidator`, `IpsResourceRules`, `OptionalResourceRules`) and the
   remote `$validate` when `validate_url` is set (6.10). "Ver JSON" shows the document.

### 8.9 Publish (ITI-65) and republish (D7)

1. **Publicar** (`public/publish/index.php`, POST, CSRF, random submit key per form):
   `PublishService` refuses a key already used (double click), takes a per-chart named lock,
   computes the replace target (`RepublishPolicy`: with `republish_mode = replace`, the `index_id`
   of the last successful publication of the chart), builds the transaction and sends it (6.7).
2. One `publication` row per attempt: status ok or error, HTTP code, index id, bundle id,
   document identifier, master identifier, replaced index id, short message, OperationOutcome
   issues (at most 50), SHA-256 of the body sent, submit key. No body, token or secret is stored.
   Audit `ips_publish`.
3. The result panel shows success with the ids, or the issues table (severity, code,
   diagnostics, expression).
4. **Verificar** (`ips_verify`): ITI-67 for type IPS and status current, finds the entry by
   master identifier (else index id), checks type and status, retrieves the document by its
   documentId (ITI-68) and checks the document identifier and the patient identifier. Fills the
   missing ids of the row and stores the verification result.

### 8.10 Import items of a received IPS (D5, setting `ips_item_import`)

`public/import-ips/index.php` (`patients/med`): retrieves the IPS again (posted data only names
resource ids, never item content), checks that the document Patient carries the chart's national
identifier, lists Conditions, AllergyIntolerances and MedicationStatements with checkboxes.
Marks: "Ya existe" (an equivalent active row of the same kind is in the chart, rule
`ips_import_match`), "Ya importado" (row in `import_item`). Confirm claims each item in
`import_item` (unique `(pid, document_id, resource_id)`) and then creates the `lists` row through
`PatientIssuesService::createIssue()` (core save events fire, `lists_touch` updated). Tables:
`import_item`, `lists` (core), audit.

Vital signs (issue 23, setting `ips_import_vitals`, off by default because the guide's
`sectionVitalSigns` is 0..1). `IpsItemExtractor` also offers the Observations the vital signs
section (8716-3) lists, or with category `vital-signs`. `VitalSignsMap` maps LOINC codes to
`form_vitals` columns (85354-9 panel with 8480-6/8462-4, 8867-4, 9279-1, 8310-5, 2708-6, 59408-5,
29463-7, 8302-2, 39156-5, 9843-4) and converts UCUM units to the storage units of `form_vitals`
(lb, in, degF). An unknown code or unit, no numeric value or no date makes the item
"No se puede importar" (shown, not selectable); it never blocks the others and a document without
vital signs gives no message. Confirm claims each Observation in `import_item` (`list_type`
`vitals`, `list_id` = `form_vitals.id`), finds or creates one encounter per document through
`EncounterService::insertEncounter()` (`external_id` `PAIODOR-RECV`, category and class from the
hidden settings `ips_import_vitals_category` and `ips_import_vitals_class`), and creates one vitals
form per measurement time through `VitalsService::save()`. A failure releases the claims of that
time. `OptionalChartReader` leaves out every `form_vitals` row listed in `import_item`, so received
vital signs are never published again by this facility.

### 8.11 Profesionales and Mapeo ATC (`admin/super`)

Profesionales (`public/practitioner/index.php`) edits `practitioner` per authorized active user
(id type, id value, specialty, second surname), audit per save. Mapeo ATC (`public/atc/index.php`)
adds, edits and deletes `atc_map` rows; the code must have the ATC shape (5 or 7 characters) and its display defaults to the name in the ATC code type. The setting
`atc_code_type_enabled` makes `code_types.ct_active` of ATC follow it, applied on the next module
page load.

---

## 9. Settings catalogue

66 settings in 9 groups, as declared by the feature files at the end of issue 17 (dumped from
`SettingsCatalogue`). Stored in `globals` as `paio_dor_<key>` (max 255 characters). "Decision"
names the decision or source that sets the default. Read with `SettingsService::get()`, never from
`$GLOBALS`.

![Configuración is the validated editor; this is the Globals view of the same rows](img/technical-manual/01-globales-seccion.png)

### General

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `menu_label` | Text of the Modules menu entry | PAIO Interoperabilidad DOR | text, 60 | context 9c |
| `audit_retention_days` | Audit rows older than this are purged; 0 keeps all | 365 | 0 to 3650 | spec Security, D14 |

### Connection

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `base_url` | Platform entry point (Gazelle proxy in front of OpenHIM) | `https://gazelle.racsel.org:11001` | http(s) URL | Postman collection, D14 |
| `token_path` | Token path | `/auth/token` | path | Postman collection |
| `fhir_path` | MPI FHIR path | `/fhir` | path | Postman collection |
| `publish_path` | ITI-65 path | `/transaction` | path | Postman collection |
| `search_path` | ITI-67 path | `/DocumentReference` | path | Postman collection |
| `retrieve_path` | ITI-68 path, `{id}` is the documentId | `/documents/{id}` | path with `{id}` | Postman collection |
| `client_id` | Client id of this facility | empty | text, 128 | per instance (context 8) |
| `client_secret` | Secret of this facility, encrypted, write-only | empty | secret | per instance |
| `verify_tls` | Verify the TLS certificate | off | on/off | context 9b (lab certificate untrusted) |
| `connect_timeout` | Connect timeout, seconds | 10 | 1 to 120 | D14 |
| `read_timeout` | Read timeout, seconds | 30 | 1 to 600 | D14 |

### Institution

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `country_label` | Country shown on Inicio | República Dominicana | text, 80 | context 5 |
| `facility_name` | Facility name, Organization.name | PAIO Hospital - Republica Dominicana | text, 120 | context 5 |
| `org_identifier_system` | Organization.identifier.system | `https://digital.msp.gob.do/identifiers/organization` | URI | guide examples, D13 |
| `org_identifier_value` | Organization.identifier.value, required to publish | empty | text, 64 | per instance, D14 |
| `org_type` | Organization.type | `prov` | prov, dept, team, govt, ins, pay, edu, reli, crs, cg, bus, other | guide examples |
| `source_id_system` | SubmissionSet sourceId system | `https://digital.msp.gob.do/fhir/sid/institucion-emisora` | URI | Postman collection |
| `source_id_value` | SubmissionSet sourceId value, required to publish | empty | text, 64 | per instance, D14 |
| `document_identifier_system` | Bundle.identifier.system of each document | `https://digital.msp.gob.do/fhir/sid/documento` | URI | Postman collection |

### Patient

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `patient_identifier_system` | National identifier system for MPI, ITI-67 and Patient.identifier | `https://digital.msp.gob.do/fhir/sid/cedula` | URI | guide |
| `patient_identifier_type` | Identifier type code | CED | CED, PAS, NSS, RN, MR | guide VSTipoIdentifPacDO |
| `patient_cedula_field` | OpenEMR column with the cédula; the ss option is labelled "National ID (ss)" | `ss` | ss, pubpid, module (module table only) | D14, issue 20 |
| `patient_cedula_copy_pubpid` | Also write the cédula into `pubpid` (External ID) on Importar and "Actualizar datos", and match charts by `pubpid` too. Only with `ss`; never with module-only | on | bool | issue 20 |
| `national_id_label` | Title written into `layout_options` DEM/ss (default "S.S.") and `list_options` ptlistcols/ss (default "SSN") while they are still the core default or the last module value | National ID | text, max 64, empty changes nothing | issue 20 |
| `second_surname_extension_url` | URL of the SegundoApellidoDO extension | `.../StructureDefinition/SegundoApellidoDO` | URL | D12 |

### Professional identity

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `practitioner_system_ced` | Practitioner identifier system for CED | `https://digital.msp.gob.do/fhir/sid/cedula` | URI | D11, CORE-004 |
| `practitioner_system_pas` | System for PAS | `https://digital.msp.gob.do/fhir/sid/pasaporte` (assumed) | URI | D11, D13 |
| `practitioner_system_ex` | System for EX (exequátur) | `https://digital.msp.gob.do/fhir/sid/exequatur` (assumed) | URI | D11, D13 |
| `practitioner_default_specialty` | Specialty when Profesionales has none | MG | MG, MI, PED, GINOBS, CARD, ENF, FARM | D11 |
| `composition_author` | Composition.author | both | both, practitioner, organization | D14 |

### IPS (patient summary)

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `composition_profile` | Composition profile | CompositionDONPS | CompositionDONPS, CompositionDO | guide; Postman uses CompositionDO (open item) |
| `profile_base_url` | Prefix of every meta.profile | `https://digital.msp.gob.do/fhir/conectaton/StructureDefinition` | URI | guide 0.2.2 |
| `ips_section_immunizations` | Send Immunizations | off | on/off | D8 |
| `ips_section_results` | Send Results | off | on/off | D8 |
| `ips_section_vital_signs` | Send Vital signs | off | on/off | D8 |
| `ips_optional_profile_base` | Profile base of optional sections | `http://hl7.org/fhir/uv/ips/StructureDefinition` | URI | D8 (guide depends on IPS 2.0.0-ballot) |
| `ips_vital_signs_entries` | Latest vitals forms sent | 1 | 1 to 20 | D8 |
| `ips_results_max` | Latest results sent | 20 | 1 to 100 | D8 |
| `medications_source` | Medication sources | both | both, list, prescriptions | D10 |
| `pdf_attach_allowed` | Show the PDF option | on | on/off | D3a |
| `pdf_attach_default` | PDF checkbox ticked by default | off | on/off | D3a |
| `pdf_section_code` | LOINC code of the PDF section | 99999-9 | LOINC pattern | D3a, LAB documents |
| `pdf_section_title` | Title of the PDF section | Documento PDF | text, 80 | D3a |
| `pdf_max_files` | PDFs per publication | 5 | 1 to 20 | D3a |
| `pdf_max_file_kb` | Size of one PDF, KB | 2048 | 10 to 20480 | D3a |
| `pdf_max_total_kb` | Size of all PDFs, KB | 5120 | 10 to 51200 | D3a |
| `republish_mode` | Republish behaviour | replace | replace, add | D7 |
| `local_validation` | Local rule check before sending | on | on/off | spec F5, D14 |
| `validate_url` | Remote `$validate` URL | empty | http(s) URL | spec F5, D14 |
| `publish_docref_org` | Organization as author and custodian of the DocumentReference | on | on/off | D14 (guide example sends none) |
| `publish_history_rows` | Rows in the patient history | 20 | 1 to 100 | D14 |

### ATC codes

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `atc_code_type_enabled` | ATC code type active in the medication issue form | on | on/off | D9 |
| `atc_unmapped_behaviour` | Medication without ATC on publish | block | block, text | D9 |
| `atc_system` | ATC system URI | `http://www.whocc.no/atc` | URL | guide, D9 |

### Receiving

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `received_document_types` | Types listed | IPS,LAB | IPS, LAB, ECR, ONCO (several) | D4, D6 |
| `status_filter` | DocumentReference status searched | current | current, superseded, all | D7, D14 |
| `documents_org_lookup_max` | Documents read per list to find the issuing organization | 20 | 0 to 50 | D2 (registry has no author) |
| `documents_category` | OpenEMR Documents category for received files | Red Nacional | text, 64 | D3b |
| `received_summary_format` | Format of the generated summary | pdf | pdf, text | D3b |
| `documents_notice_on_open` | New documents notice on Abrir | on | on/off | D2 |
| `ips_item_import` | Allow importing IPS items | on | on/off | D5 |
| `ips_import_match` | Rule for "Ya existe" | code_then_text | code_then_text, code_or_text, code_only | D5 |
| `ips_import_vitals` | Import vital signs of a received IPS | off | on/off | issue 23 (guide section 0..1) |
| `ips_import_vitals_category` | Category of the encounter for received vital signs | office_visit | office_visit, established_patient, new_patient, preventive_care_services | issue 23 |
| `ips_import_vitals_class` | Class of the encounter for received vital signs | AMB | AMB, VR, FLD | issue 23 |
| `demographics_compare` | Compare demographics on Abrir | on | on/off | D1 |

### MPI search

| Key | Meaning | Default | Allowed | Decision |
| --- | --- | --- | --- | --- |
| `mpi_min_fields` | Fields required without a cédula | 2 | 1 to 7 | context 9d, D14 |
| `mpi_match_button` | Show "Posibles coincidencias" | on | on/off | spec F2 |
| `mpi_documents_column` | Documents count column (one request per row) | on | on/off | D2 |

Settings declared twice: `features/02-settings` declares the whole spec catalogue as
`overridable`; a later feature may redeclare a key with a more precise definition. The ATC keys
moved to the group "ATC codes" (07-atc), `republish_mode` was refined by 13-republish.

### Settings hidden from Configuración (issue 21)

The owner review of 2026-12-08 hid 43 settings from the module Configuración page. They are not
deleted: each keeps its stored value, or its default when never stored. The list lives in
`features/21-simplify-settings/settings.php` (`hidden`), which also replaces some help texts
(`help`). `SettingsCatalogue` marks those keys `hidden`. `SettingsService::formModel()` leaves them out, and
a group with no visible setting (ATC codes, MPI search) is not rendered. The page saves with
`saveForm()`: each hidden key gets its current value in place of whatever was posted, every
setting is validated with the same rules as before, and only visible keys are written (a hidden
checkbox that is not posted keeps its value; a crafted post cannot change a hidden key). If a
hidden value fails validation (for example typed badly in Globals) nothing is saved and the
banner lists that setting. The restore button calls `restoreDefaults($group, true)`, which skips
hidden keys. `save()` and `restoreDefaults()` without the flag keep their earlier behaviour. The
catalogue is unchanged apart from `hidden` and the help texts (asserted in
`tests/Settings/HiddenSettingsTest.php`).

| Group | Hidden keys |
| --- | --- |
| Connection | `token_path`, `fhir_path`, `publish_path`, `search_path`, `retrieve_path`, `verify_tls` |
| Institution | `facility_name`, `org_identifier_system`, `org_type`, `source_id_system`, `document_identifier_system` |
| Patient | `patient_identifier_system`, `patient_cedula_field`, `patient_cedula_copy_pubpid`, `national_id_label`, `second_surname_extension_url` |
| Professional identity | `composition_author` |
| IPS | `ips_vital_signs_entries`, `ips_results_max`, `pdf_attach_default`, `pdf_section_code`, `pdf_section_title`, `pdf_max_files`, `pdf_max_file_kb`, `pdf_max_total_kb`, `local_validation`, `validate_url`, `publish_docref_org`, `publish_history_rows` |
| ATC codes | `atc_code_type_enabled`, `atc_unmapped_behaviour`, `atc_system` |
| Receiving | `status_filter`, `documents_org_lookup_max`, `documents_category`, `received_summary_format`, `documents_notice_on_open`, `ips_item_import`, `ips_import_match`, `demographics_compare`, `ips_import_vitals_category`, `ips_import_vitals_class` |
| MPI search | `mpi_min_fields`, `mpi_match_button`, `mpi_documents_column` |

**Where to change a hidden setting.** OpenEMR **Administration > Globals**, section "PAIO
Interoperabilidad DOR" (`admin/super`). Every non-secret setting is listed there; hidden ones carry
the note "Not shown on the module Configuration page. Change it here only when needed." That
screen does not run the module validators, so type the value in the form the tables above give
(paths start with `/`, `retrieve_path` keeps `{id}`, URIs exactly as the guide spells them). The
new value is read on the next request. Two exceptions:
- `national_id_label` and `patient_cedula_copy_pubpid` are applied to the Demographics layout and
  to linked charts by `NationalIdSync`; after changing them in Globals, disable and enable the
  module in Modules > Manage Modules so the install path applies them.
- `atc_code_type_enabled` is applied to the code type when a module page next opens.

To show a hidden setting again on Configuración, remove its key from the `hidden` list.

**Facility name and sourceId (issue 21).**
- Facility name: `InstitutionIdentity::facilityName()` reads OpenEMR **Administration > Clinic >
  Facilities**: the primary business entity, else the first active facility (lowest id); the
  stored `facility_name` is the fallback (no row, blank name or database error, which is logged).
  It feeds the Inicio header, `Organization.name` of the IPS and the DocumentReference display.
- sourceId value: no fallback (owner decision). `source_id_value` stays visible on Configuración,
  group Institution, right after the organization identifier value, with no help text (owner
  decision of 2026-12-08). It is per hospital and required to publish: each hospital sets it
  there. The publish notice "The sender (sourceId) value is not set in Configuration." links to
  Configuración.

---

## 10. Module tables

All tables use the `paio_dor_` prefix, InnoDB, utf8mb4, `created_at`. Foreign keys to
`patient_data(pid)` cascade on delete. No table is dropped on disable or uninstall. Created by
the feature `schema.sql` files with guarded blocks.

| Table | Feature | One row per | Key columns | Unique keys |
| --- | --- | --- | --- | --- |
| `paio_dor_audit` | 01 | module action | user_id, action, pid, target_id, outcome (ok, error), message (scrubbed, 255) | none; indexes on created_at, action, pid |
| `paio_dor_translation` | 01 | Spanish definition written by the module | cons_id, lang_id, definition | (cons_id, lang_id) |
| `paio_dor_patient_link` | 03 | PAIO chart linked to the MPI | pid, identifier_system, identifier_value, identifier_type, mpi_patient_id, second_surname, imported_by, imported_at, last_compared_at | pid; (identifier_system, identifier_value) |
| `paio_dor_practitioner` | 06 | OpenEMR user | user_id (FK users), id_type, id_value, specialty_code, second_surname, updated_by | user_id |
| `paio_dor_atc_map` | 07 | normalized drug name | name_key, drug_name, atc_code, atc_display, source (curated, user), created_by, updated_by | name_key |
| `paio_dor_document_seen` | 08 | (chart, network document) | pid, document_id, index_id, bundle_id, type_code, status, issuing_org, document_date, first_seen_at, last_seen_at | (pid, document_id) |
| `paio_dor_attachment` | 09 | (chart, document, kind) saved to Documents | pid, document_id, kind (pdf, summary), openemr_document_id, category_id, file_name, user_id | (pid, document_id, kind) |
| `paio_dor_care_start` | 09 | chart | pid, started_at (last Abrir), user_id | pid (primary key) |
| `paio_dor_publication` | 11 | publication attempt | pid, encounter, attempted_at, user_id, status, http_status, index_id, bundle_id, document_id, document_identifier, master_identifier, replaced_index_id, message, outcome_issues (JSON), request_hash, submit_key, verify_status, verify_message, verified_at | submit_key |
| `paio_dor_import_item` | 15 | (chart, IPS, resource) imported | pid, document_id, resource_id, resource_type, source_code, list_id, list_type, user_id | (pid, document_id, resource_id) |

Data the module writes in core tables (data only, no schema change):

| Core table | What | When |
| --- | --- | --- |
| `globals` | `paio_dor_<key>` settings, `paio_dor_sys_install_fingerprint` | Configuración, install |
| `code_types` | row `ATC` (ct_id 900 or higher, drug picker on, fee sheet off); `ct_active` follows `atc_code_type_enabled` | install, page load |
| `codes` | 7 curated ATC codes (R03AC02, N02BE01, C09CA01, A10BA02, A07CA, L02BA01, J01CA04), WHO ATC index 2026 | install |
| `categories` | "Red Nacional" (and the category of `documents_category` when it changes) | install, first attach |
| `lang_constants`, `lang_definitions` | Spanish translations | install, page load after a change |
| `patient_data`, `lists`, `lists_touch`, `documents` | charts, issues, files, through core services | Importar, Actualizar datos, Importar elementos, Adjuntar |

Test data: `features/06-profesionales/schema.sql` seeds profiles for users `opsdoc01` to
`opsdoc10` when they exist (identifier type EX, values `EX-TEST-0001` and up). An instance without
those users gets no rows.

---

## 11. Security

| Topic | Rule in the code |
| --- | --- |
| ACL | Checked at every endpoint (`Page::requireAcl()`): `patients/demo` for Inicio, MPI search, import, open, connection badge; `patients/med` for documents, view, PDF, attach, import items, IPS preview and publish; `admin/super` for Configuración, Probar conexión, Profesionales, Mapeo ATC. Cards are hidden without the ACL |
| CSRF | Every POST verifies `csrf_token_form` with `CsrfUtils::verifyCsrfToken($token, $session, 'default')`. `collectCsrfToken()` is never called without the session argument (fatal on 8.3.0) |
| Token | Kept in the PHP session, at most `min(900, expires_in) - 30` s, scoped by base URL and credentials, never in the database, logs, audit or pages. One refresh and one retry on 401 |
| Secret storage | `client_secret` encrypted with OpenEMR `CryptoGen::encryptStandard()` in `globals`; the form shows only "set" or "not set"; blank keeps the current value; never listed in Globals |
| Audit | Every failure and every write action records a row. `AuditService::scrub()` removes bearer tokens, JWT-shaped strings and secrets from messages |
| SQL | Bound parameters only; LIKE patterns escaped; named locks (`GET_LOCK`) for import, publish and install |
| Output | Twig with `|text`, `|attr`; every literal through `xlt` |
| Received content | Untrusted: narrative to text, no HTML injected, PDFs served with `Content-Type: application/pdf`, `Content-Disposition`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`; references resolved inside the Bundle only |
| Platform URLs | Only `base_url` plus path settings; internal ports never called; sub path segments limited to `[A-Za-z0-9-_.$]`; query values URL-encoded |
| Double submit | Publish: random submit key per form, unique in `publication`; attach and import: unique keys claimed before the core write |
| Test data | Only fictitious data in fixtures, screenshots and docs |

---

## 12. Platform behaviours found during development

Observed on the DR test platform through OpenHIM, 2026-12-08 and 2026-12-09.

| Behaviour | Seen in | How the module handles it |
| --- | --- | --- |
| `relatesTo replaces` is accepted and stored on the new DocumentReference, but the target is not marked superseded: ITI-67 `status=current` lists both, `status=superseded` returns 0 | issues 13 and 17 | Default stays `replace` (no harm, ready when the platform applies it). Receivers see every version; the newest is first |
| Several document types work only comma-joined in one `type` parameter; a repeated `type` returns 400 | issue 08 | `DocumentTypes::typeFilter()` joins with commas |
| `status=current,superseded` returns 400 "status no reconocido para DocumentReference" | issue 08, rechecked for this manual | Documentos en la red sends one request per status. Known gap: the MPI documents column (`Mpi\DocumentCounter`) still sends `current,superseded` when `status_filter = all` (section 14) |
| ITI-67 entries carry no `author` and no `custodian`, even when the publisher sent them | issue 08 | Organization read from the document Composition custodian (ITI-68), limited by `documents_org_lookup_max`, cached in `document_seen` |
| ITI-67 refuses a search without patient and status ("ITI-67 requiere patient o patient.identifier y status."), and `GET DocumentReference/{id}` returns an empty body | issue 13 | Every search carries `patient.identifier` and `status`; index entries are read only through a search |
| The ITI-65 answer has `response.location` per entry but no documentId | issue 11 | documentId filled by Verificar from ITI-67 |
| documentId equals the repository `Bundle.id` | issues 11, 17 | Not relied on |
| `DocumentReference.subject` in the registry is the platform's own Patient (for example `Patient/1370`), matched by conditional create on the identifier (Patient entry answers `200 OK`), not the MPI Patient (1674) | issue 11 | Ignored; ITI-67 searches by `patient.identifier` |
| MPI searchset `link.url` and `fullUrl`, and registry `fullUrl`, point to internal hosts (`:8080`, `fhir-registry:8080`) | context 9b, issue 08 | Never followed; ids taken from `resource.id` |
| `$match` without the `resourceType` parameter returns 500 HAPI-0389 | issue 04 | Always sent |
| `_summary=count` is ignored on ITI-67 | issue 04 | Count read from `Bundle.total` |
| ITI-68 404 body is `{"error":"Document index not found"}`, not an OperationOutcome | issue 08 | HTTP code and step shown |
| `family` search is a prefix match; `birthdate` alone returns many patients | context 9d | Minimum fields rule (`mpi_min_fields`) |
| Postman IPS example declares CompositionDO while BundleNPSDO requires CompositionDONPS | guide reading | Setting `composition_profile`, default per guide |
| An IPS with an extra PDF section (99999-9 + BinaryDO) passes `$validate` (0 errors, "does not match any known slice" information) and round trips intact | issue 14 | PDF attachment allowed, checkbox off by default |
| The guide example Practitioner has no identifier system; CORE-004 requires one | guide reading | Systems per identifier type are settings |
| LAB PDFs may disagree with the FHIR Patient (sex, birth date) | context 9b | Shown as received; nothing corrected |
| The lab certificate is not trusted | context 9b | `verify_tls` off by default, on for production |
| The guide example patient (cédula 00019980317) has documents in the network but is not in the MPI | issue 08 | A local chart with that cédula in `ss` can list them |

---

## 13. Decisions and open items

Full text in `.scratch/paho-openemr-dor-inter/context.md`. All decided by the owner on 2026-12-08.

| Id | Decision | Reason |
| --- | --- | --- |
| D1 | On Abrir, compare MPI and PAIO demographics; update only after confirmation | The clinician decides what enters the record |
| D2 | On Abrir, notice of new network documents; mark new ones; the user chooses what to attach; no duplicates; record who attached what | Clinical record control, no duplicates, audit trail |
| D3a | Chart PDFs can be attached to the published IPS, per publication checkbox | Share PDFs the IPS profile does not carry |
| D3b | PDFs of received documents can be saved to the chart, following D2 | LAB reports carry the result as PDF |
| D4 | Track 1 first, complete (IPS and LAB); tracks 2 and 3 later | Scope and time |
| D5 | A received IPS can be viewed, attached, and its problems, allergies and medications imported item by item after review | Use of outside information under clinician control |
| D6 | PAIO does not produce or publish LAB reports | Laboratories do that |
| D7 | Republishing is a setting: replace previous (relatesTo replaces) or only add | Platform support not confirmed |
| D8 | IPS content sticks to the guide: problems, allergies, medications; immunizations, results and vital signs are settings, off | Guide profiles first |
| D9 | ATC: code type with a curated list plus a drug name to ATC mapping, picker for unmapped medications | Guide binds medications to ATC; OpenEMR has no ATC |
| D10 | Medications from the medication list plus active prescriptions, deduplicated | Both places are used in practice |
| D11 | Practitioner data in a module table and screen Profesionales | OpenEMR users have no DR identifiers or specialty |
| D12 | Second surname as an explicit field; never split last names | Splitting is unreliable |
| D13 | No questions to the organizers; defaults from the guide and its examples | No time before the event |
| D14 | Everything that may vary is a setting in the configuration panel | Replication to other hospitals and countries |
| D15 | Detailed Spanish documentation shareable with the hospitals | Hospitals install and use it alone |
| D16 | Documentation in Word OPS/PAHO and Markdown | Sharing and versioning |
| D17 | Documentation written alongside development, with screenshots of every window | Accuracy |
| D18 | Technical manual for the owner, Markdown, English and Spanish (this file) | Understand the module without the code |
| D19 | Per finished issue, commit and push to the private repository; one final push to the public one | Repository flow |
| D20 | OpenEMR always in Spanish; every module string translated by the module | Users and screenshots in Spanish |

Open items and their status:

| Item | Status |
| --- | --- |
| Does the registry mark the replaced IPS superseded? | Open. Observed: not applied (issues 13, 17). Ask the organizers |
| PDF inside the IPS | Closed 2026-12-08: DR `$validate` 0 errors, ITI-65 and ITI-68 round trip. HL7 validator CLI run dropped by owner decision |
| ATC redistribution terms | Closed 2026-12-08: only the 7 guide and collection codes are shipped, with the WHO 2026 citation |
| CompositionDO in the Postman example | Setting; default CompositionDONPS per guide |
| Guide version 0.2.1 (collection) or 0.2.2 (published) | Built against 0.2.2 |
| Organization identifier and sender (sourceId) values of each hospital | Per instance settings, to fill with the organizers' values |
| Practitioner identifier systems for PAS and EX | Assumed values, settings |
| Gazelle proxy URL | Closed 2026-12-09: `https://gazelle.racsel.org:11001`, default `base_url`. It records every transaction; repeat through Gazelle any test step that needs evidence. Its certificate chain lacks the Let's Encrypt intermediate, so keep `verify_tls` off |
| MPI documents column with `status_filter = all` | Open gap, section 14 |

---

## 14. Troubleshooting

### 14.1 Reading an error

Every error message names the step (token, request, search, retrieve, publish), the path called,
the HTTP code and the settings to check. When the platform returns an OperationOutcome, the page
shows one row per issue: severity, code, diagnostics, expression. Diagnostics with `HAPI-NNNN`
come from the HAPI servers behind OpenHIM. The audit table keeps the same summary:

```sql
SELECT created_at, action, pid, target_id, outcome, message
FROM paio_dor_audit ORDER BY id DESC LIMIT 20;
```

Server side details go to the OpenEMR PHP error log with the prefix `[PAIO DOR]`.

### 14.2 By HTTP code or failure

| Code or failure | Meaning | What to check |
| --- | --- | --- |
| Missing settings (no request sent) | `base_url`, a path, `client_id` or `client_secret` empty | The settings named in the message |
| Network failure | No connection to `base_url` | URL, port, firewall, VPN, DNS |
| Connect or read timeout | No answer in time | `connect_timeout`, `read_timeout`, platform status |
| TLS error | Certificate not trusted | `verify_tls` (off only for the test lab), `base_url` scheme |
| 401 or 403 on the token | Credentials rejected (`invalid_client`) | `client_id`, `client_secret` of this facility |
| 401 on a call | Token expired or revoked; the client refreshed once and retried | If it persists, credentials or permissions of the client on OpenHIM |
| 404 | Wrong path, or unknown id (MPI read: patient not found; ITI-68: `Document index not found`) | Path settings; the id used |
| 400 or 422 | FHIR content refused | The OperationOutcome table; for publish, Validar first |
| 409 with `Identificador ambiguo para Patient` | The document registry holds several Patient records with the same identifier | Report the national id, the time and the masterIdentifier to the organizers; publishing again does not solve it |
| 500, 501, 502 | Platform server error | Report the request name (for example ITI-65) and the time of the attempt to the organizers |
| Empty searchset | Not an error | "Sin resultados" |

### 14.3 Token expiry

Tokens live 900 s. The module renews 30 s before the end and once more on a 401. "Probar
conexión" always asks for a new token. A change of base URL or credentials makes the cached token
unusable at once.

### 14.4 Publishing blocked

The preview lists the cause: no cédula (import the patient or fill the cédula field), author
profile incomplete (Profesionales, and first and last name in the OpenEMR user), organization
value or sender value empty (Configuración, Institution), medication without ATC (pick it in the
preview or add it in Mapeo ATC), local rule errors (the expression names the element).

### 14.5 Known gap: MPI documents column with status "all"

With `status_filter = all`, `Mpi\DocumentCounter` sends `status=current,superseded`, which the
platform refuses with 400 (checked again 2026-12-08). The search page still works; the documents
column shows no number and an audit row `mpi_documents_count` with outcome error is written.
Documentos en la red is not affected. Workaround: keep `status_filter = current` (default) or turn
off `mpi_documents_column`. Fix: make `DocumentCounter` use `DocumentTypes::statuses()` and add
the totals of one request per status.

### 14.6 Local stack: permission reset trap

Recreating the `openemr/openemr` container (`docker compose up -d` with changes,
`--force-recreate`, `down` and `up`) makes the entrypoint set OpenEMR files read-only (folders 500,
files 400), including a bind-mounted `custom_modules`. `git pull` then fails. `docker compose
restart` does not do this. Save the modes before (`find custom_modules -exec stat -c '%a %n' {} +`,
on macOS `stat -f '%Lp %N'`) and restore folders then files after. Full procedure: `README.md` and
`docs/es/16-instalacion.md` section 16.9.

### 14.7 Other

- New feature tables or translations do not appear: open any module page; `ensureCurrent()`
  re-applies when the fingerprint changed. If a lock is held, the next load retries.
- Text in English on a module page: a literal missing from `translations.es.php`;
  `tests/Core/TranslationCoverageTest.php` lists it. Core OpenEMR strings are not module text.
- ATC codes missing in the medication form: `atc_code_type_enabled` on, then open a module page.

---

## 15. Testing

Plain PHP harness, no PHPUnit, no OpenEMR bootstrap:

```
docker exec paio_openemr php /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/run.php
```

`tests/run.php` runs every `*Test.php` in its own process and reports the total (39 files, 0
failed on 2026-12-08). Main pieces:

| Piece | Purpose |
| --- | --- |
| `tests/bootstrap.php` | Autoload of `src/` and `tests/Support/`, `xl()` stub, `check()`, `checkThrows()`, `fixture()` |
| `Support/FakeTransport` | Queues recorded `HttpResult` values and records the requests sent |
| `Support/ArraySettingsStore`, `ReversingCipher` | Settings without database or CryptoGen |
| Namespace-local `sqlQuery`/`sqlStatement`/`sqlInsert` stubs | Repositories tested without a database |
| `Support/IpsFixtures`, `OptionalFixtures`, memory repositories | Chart rows, deterministic UUIDs, in-memory stores |
| `tests/fixtures/*.json` | Answers recorded from the DR platform (test patients only, no token) |

What the tests cover: token cache and one retry on 401, OperationOutcome parsing, settings
validation and restore, feature registry and translation coverage, install SQL, MPI search
criteria, minimum fields, `$match` body and scores, import and matcher, demographics compare,
practitioner validation, ATC normalizer and lookup, ITI-67 parsing and documentId extraction,
received document parsing, attach uniqueness, IPS builder per profile (required elements,
meta.profile, references resolve, three required sections), local validator, medication merge,
optional sections, PDF section, transaction shape, response parsing, republish target, verify, IPS
import extraction and equivalence rules, security checks of endpoints, National ID label ownership and pubpid copy (issue 20).

Browser checks: Playwright scripts per issue in `paio8/.tools/browser/` (`issueNN-*.mjs`), with
login from `paio8/.env`. The end to end run with two instances is recorded in
`docs/es/17-recorrido.md`.

Validation of the IPS: local rules on every preview; the organizers' `$validate`
(`http://169.58.127.30:8080/fhir/Bundle/$validate`) returned 0 errors for the generated document,
with and without the PDF section.

---

## 16. How to extend

### 16.1 A new setting

Add it to the `settings.php` of the feature that uses it (or reuse a key of `02-settings`), with
type, default from the guide, help, group and order; add the label and help to
`translations.es.php`; read it with `$services->settings()->get('key')`. Configuración and the
Globals section show it with no other change. To keep it off Configuración, add its key to
`hidden` in `features/21-simplify-settings/settings.php`. Add a row to section 9 of this manual.

### 16.2 A new feature

Create `features/<NN-slug>/` and the matching `src/<Feature>/`, `templates/<feature>/`,
`public/<feature>/`, tests and Spanish docs, as `docs/ARCHITECTURE.md` describes. Every endpoint
loads `_bootstrap.php`, checks ACL and CSRF, and uses `DorHttpClient` for any platform call.
Bump `v_patch` in `version.php` when SQL changes.

### 16.3 Receiving another document type (ECR, ONCO)

The transport and the list already handle any LOINC type: `received_document_types` offers ECR
(68991-9) and ONCO (115562-1). The view shows unknown resources as JSON. To show them as readable
sections, extend `ReceivedDocumentParser` and `ResourceSummary` for the new resources
(ConditionCasoEpidemiologicoDO, PrimaryCancerConditionDO, ...).

### 16.4 Producing another document type

Reuse `TransactionBuilder` (it takes any document Bundle with one Patient): add a builder for the
new Bundle and Composition, a DocumentReference profile and type code (today fixed to
DocumentReferenceDONPS and 60591-5 in `TransactionBuilder`), local rules, and a publish page.

### 16.5 Another country

Change the settings: base URL and paths, identifier systems, type codes, profile base,
organization and sender values, labels. Code lists that are constants today
(`IpsCodes::PATIENT_ID_TYPES`, `SPECIALTIES`, the identifier type and specialty code systems in
`IpsCodes` and `PractitionerCodes`) would need to become settings or a per-country file.

### 16.6 Keeping this manual true

When a change alters a profile mapping, a setting, a table or a platform call, update the
matching section here and in `technical-manual.es.md`. The settings table can be regenerated from
`SettingsCatalogue::fromFeatureArrays()` (see `tests/Settings/FullCatalogueTest.php` for how to
load it).
