# paho-openemr-dor-inter: architecture and feature contract

Audience: developers and agents adding a feature (one tracker issue) to this module.
Spec: `.scratch/paho-openemr-dor-inter/spec.md`. Decisions: `context.md` (D1 to D20).
User documentation is Spanish, under `docs/es/`. This file is English.

## 1. Identity

| Item | Value |
| --- | --- |
| Folder | `interface/modules/custom_modules/paho-openemr-dor-inter/` (derived at run time, never hardcoded) |
| PHP namespace | `OpenEMR\Modules\PahoOpenemrDorInter\` mapped to `src/` |
| Twig namespace | `@paio_dor/` mapped to `templates/` |
| Table prefix | `paio_dor_` |
| globals rows | `paio_dor_<setting key>` (gl_index 0); `paio_dor_sys_*` reserved for the module itself |
| Log prefix | `[PAIO DOR] ` |
| Menu | one item under the core Modules menu (`modimg`), label from setting `menu_label` |

No OpenEMR core file is changed. Integration is through core events (`MenuEvent`,
`GlobalsInitializedEvent`), core services and module-owned tables only.

## 2. Layout

```
manifest.json, composer.json, version.php, info.txt
openemr.bootstrap.php        registers the namespace, starts src/Bootstrap.php
ModuleManagerListener.php    install / enable / upgrade_sql apply every feature's SQL and translations
moduleConfig.php             gear icon in Manage Modules; redirects to Configuración
table.sql                    run by the Module Manager; holds no statements on purpose (see 5)
features/<NN-slug>/          per-feature registration files (see 3)
src/
  Bootstrap.php              menu item, Globals section
  Core/                      shared foundation, owned by 01-base
    ModuleInfo.php           identity constants, public URL builder
    ModuleServices.php       per-request service factory (registry, settings, HTTP client)
    Feature/FeatureRegistry  discovers features/<NN-slug>/
    Settings/                SettingsCatalogue, SettingsService, SettingValidator, stores, cipher
    Http/                    DorHttpClient, transports, token stores, OperationOutcomeParser,
                             ConnectionTester, ConnectionMessages
    Audit/AuditService       paio_dor_audit
    Install/                 ModuleInstaller, TranslationInstaller
    Web/Page                 ACL gate, CSRF, Twig, URLs, JSON replies
  Home/                      Inicio (cards merge, recent publications port)
  Settings/                  Configuración page
  <Feature>/                 one folder per later feature
templates/core|home|settings|<feature>/
public/_bootstrap.php        common start of every endpoint
public/index.php             Inicio (menu target)
public/connection_status.php home badge (JSON)
public/placeholder.php       stand-in for cards whose feature is not built
public/settings/             Configuración and Probar conexión
public/<feature>/            one folder per later feature
public/assets/css/dor.css, public/assets/js/*.js
tests/run.php, tests/bootstrap.php, tests/Support/, tests/fixtures/, tests/Core/, tests/<Feature>/
docs/ARCHITECTURE.md (this file), docs/es/ (Spanish user manual), docs/es/img/<NN-slug>/
```

## 3. Feature contract

A feature is one tracker issue. It owns:

| Path | Content |
| --- | --- |
| `features/<NN-slug>/` | registration files below. `NN` is the issue number (two digits), slug is lowercase with dashes, for example `03-mpi-search` |
| `src/<Feature>/` | services and page classes, namespace `OpenEMR\Modules\PahoOpenemrDorInter\<Feature>` |
| `templates/<feature>/` | Twig, referenced as `@paio_dor/<feature>/<file>.html.twig` |
| `public/<feature>/` | endpoints |
| `public/assets/js/<feature>.js`, `public/assets/css/<feature>.css` | optional assets |
| `tests/<Feature>/*Test.php`, `tests/fixtures/<feature>-*.json` | tests and recorded responses |
| `docs/es/NN-<slug>.md`, `docs/es/img/<NN-slug>/` | Spanish user documentation and screenshots |

Folders load in name order, so a feature may rely on tables and settings of a lower number.

### 3.1 `features/<NN-slug>/schema.sql` (optional)

OpenEMR SQL Upgrade syntax (`#IfNotTable`, `#IfMissingColumn`, `#IfNotRow`, ... `#EndIf`).
One guarded block per table or change. Rules from the `openemr-idempotent-sql` and
`openemr-module-scaffold` skills: backticks, `created_at`, named FKs to `patient_data(pid)`,
column comments, never drop on disable or uninstall. Never edit a block that has shipped; add a
new guarded block. Bump `v_patch` in `version.php` when the file changes (shared file, one line).

### 3.2 `features/<NN-slug>/settings.php` (optional)

```php
return [
    'groups' => [   // new groups only; add settings to an existing group by its id
        ['id' => 'mpi_search', 'label' => 'MPI search', 'order' => 60, 'description' => '...'],
    ],
    'settings' => [
        ['key' => 'mpi_min_fields', 'group' => 'mpi_search', 'type' => 'int', 'default' => 2,
         'min' => 1, 'max' => 7, 'required' => true, 'order' => 10,
         'label' => 'Minimum fields without cédula', 'help' => '...'],
    ],
];
```

Types: `text` (max_length, optional `pattern` and `pattern_message`), `url`, `uri` (identifier
systems: http(s) URL, `urn:oid:`, `urn:uuid:`, stored as typed), `path` (contains), `int` (min,
max), `bool`, `select` (options: stored value => English label), `multiselect` (same options,
stored comma-separated in option order; read with `$settings->getList('key')`), `secret`
(encrypted with CryptoGen, write-only).
Keys match `/^[a-z][a-z0-9_]{1,48}$/` and are unique across features; a duplicate throws.
Labels, help and option labels are English sources; add their Spanish to `translations.es.php`.
Existing groups: `general` (10), `connection` (20), `institution` (30), and from 02-settings
`patient` (40), `practitioner` (50), `ips` (60), `receiving` (70), `mpi_search` (80). Pick group
orders between or after these.

`features/02-settings/settings.php` declares every row of the spec "Configuration Catalogue"
ahead of the feature that uses it (issue 02). Check it before adding a key: reuse its key when the
concept is the same. Its settings carry `'overridable' => true` and its groups `'shared' => true`,
so a later feature may declare the same key (its definition replaces the 02 one) or the same
group id (ignored, the 02 group stays). Any other duplicate still throws. Configuración renders
every group and setting generically; each group has "Restaurar valores por defecto"
(`SettingsService::restoreDefaults($groupId)`, secrets kept, audit action
`settings_restore_defaults`). The Configuración page and the Globals section pick settings up with no
other change. Read values with `$services->settings()->get('key')` (typed: bool, int or string).

### 3.3 `features/<NN-slug>/home.php` (optional)

```php
return [
    'cards' => [
        ['id' => 'mpi-search', 'order' => 10, 'icon' => 'search-user', 'style' => 'primary',
         'title' => 'Search patient (MPI)', 'description' => '...', 'button' => 'Search patient',
         'url' => 'mpi/search.php', 'acl' => ['patients', 'demo']],
    ],
    'recent_publications' => \OpenEMR\Modules\PahoOpenemrDorInter\Publish\RecentPublications::class,
];
```

Cards merge by `id`; a later folder replaces an earlier card. 01-base ships placeholder cards
`mpi-search`, `network-documents`, `publish-ips` (pointing at `placeholder.php`) and `settings`.
A feature that delivers the real page returns the same id with its own URL. `url` is relative to
`public/`. Icons are symbol names in `templates/core/icons.html.twig`: `search-user`,
`docs-network`, `publish`, `settings`, `plug`, `back`, `pill` (07-atc), `check` (09-attach). `recent_publications` names a class
implementing `Home\RecentPublicationsSource` (no constructor arguments); it fills the
"Últimas publicaciones" table. The last declaration wins.

### 3.4 `features/<NN-slug>/translations.es.php` (required when the feature shows text)

`return ['English source' => 'Texto en español', ...];` Every literal passed to `xl()`, `xlt()`,
`xla()`, `xlj()` or the Twig filters `|xl`, `|xlt`, `|xla`, and every label, help and card text,
needs an entry. `tests/Core/TranslationCoverageTest.php` fails otherwise. Written for Spanish
(Latin American) and Spanish (Spain). The installer inserts missing definitions and updates only
definitions it wrote before (tracked in `paio_dor_translation`); a text someone else changed, or a
core string that already has a translation, is kept. So prefer specific English sources over
generic ones when the wording matters ("Configuration", not "Settings", which core translates as
"Ajustes").

## 4. Using the foundation

### 4.1 Endpoints

```php
<?php
$sessionAllowWrite = true;                       // only when the page calls the platform (token cache)
require_once __DIR__ . '/../_bootstrap.php';     // from public/<feature>/
/** @var \OpenEMR\Modules\PahoOpenemrDorInter\Core\Web\Page $page */
$page->requireAcl('patients', 'demo');           // every entry point, spec "Security"
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $page->requirePostCsrf();                    // CsrfUtils::verifyCsrfToken(..., 'default')
}
$page->render('@paio_dor/mpi/search.html.twig', ['rows' => $rows]);
```

- `_bootstrap.php` loads `globals.php`, refuses to run when the module is disabled, and applies
  new or changed feature SQL and translations before the page runs.
- Twig runs with autoescape off: use `|text` and `|attr` on every value, `|xlt` on literals.
  Templates extend `@paio_dor/core/layout.html.twig`; common variables: `csrf_token`,
  `home_url`, `assets_url`, `menu_label`. Page heading partial: `@paio_dor/core/page_head.html.twig`.
- JSON endpoints: `$page->requirePostCsrf(true)`, `$page->requireAcl(..., true)`, `Page::json($status, $data)`.
- Never call `CsrfUtils::collectCsrfToken()` without the session argument (fatal on 8.3.0); use
  `$page->csrfToken()`.

### 4.2 Platform calls

`DorHttpClient` is the only class that builds platform URLs or sends requests. Get it from
`$page->services()->httpClient()`; inject it into services so tests can pass a fake.

```php
$client->get(ConnectionSettings::FHIR, 'Patient', ['identifier' => $system . '|' . $value]);
$client->get(ConnectionSettings::FHIR, 'Patient/' . $mpiId);
$client->post(ConnectionSettings::FHIR, $json, '$match');
$client->post(ConnectionSettings::PUBLISH, $bundleJson);
$client->get(ConnectionSettings::SEARCH, '', [['patient.identifier', $id], ['status', 'current']]);
$client->get(ConnectionSettings::RETRIEVE, '', [], ['id' => $documentId]);
$client->isPlatformUrl($url);   // false for internal ports such as :8080; never follow those
```

- Returns `DorResponse` for any HTTP status (`isSuccess()`, `json()`, `issues()` parses an
  OperationOutcome). Throws `DorClientException` for missing settings, network failure, timeout,
  TLS error or a rejected token request; it carries `kind`, `step`, `path`, `settingKeys`,
  `httpStatus`, `issues` for the error message (spec "Errors").
- Token: requested on first use, kept in the session for at most 900 s minus a 30 s margin and
  never past `expires_in`, never in the database, logs or audit. On 401 the client gets a new
  token once and retries once.
- Sub path segments allow `[A-Za-z0-9-_.$]`; values go in query or placeholders, URL-encoded.

### 4.3 Audit

`AuditService::record($action, AuditService::OUTCOME_OK|OUTCOME_ERROR, $page->userId(), $pid, $targetId, $message)`.
Every failure writes a row. Never pass tokens or secrets; messages are also scrubbed.
Retention: setting `audit_retention_days`, purged in batches when Inicio loads.

### 4.4 Settings in code

`SettingsService::get()` returns the declared default when nothing is stored. Do not read
`$GLOBALS['paio_dor_*']` directly: stale within a request after a save, and the secret is
encrypted there.

## 5. Install and upgrade

- The Module Manager runs `table.sql` (root, no statements). It must stay at the root: OpenEMR
  8.3.0 reads `version.php` for the version column only when `table.sql` is at the root.
- `ModuleManagerListener` applies every `features/*/schema.sql` (SQL Upgrade service) and every
  `translations.es.php` on install, enable and upgrade_sql.
- `ModuleInstaller::ensureCurrent()` runs on each module page load. It compares a fingerprint of
  the schema and translation files (name, size, mtime) with globals row
  `paio_dor_sys_install_fingerprint` and re-applies when they changed, under a MariaDB named lock.
  A new feature's tables and translations appear on the next page load, no reinstall needed.
- After the translations, `ModuleInstaller::install()` calls `NationalIdSync::applyFromRegistry()`
  (issue 20): the ss titles in `layout_options` and `list_options` and the `pubpid` copy of linked
  charts. It logs its own failure and never stops the install.
- Disable and unregister keep all data. No table is dropped.

## 6. Tests

Plain PHP, no PHPUnit, no OpenEMR bootstrap (`openemr-module-tests-docs` skill).

```
docker exec paio_openemr php /var/www/localhost/htdocs/openemr/interface/modules/custom_modules/paho-openemr-dor-inter/tests/run.php
```

- Start each file with `require_once __DIR__ . '/../bootstrap.php';` (autoloads `src/` and
  `tests/Support/`, stubs `xl()`, gives `check()`, `checkThrows()`, `fixture()`).
- Platform: `Tests\FakeTransport` queues `HttpResult` values and records requests. Save recorded
  responses under `tests/fixtures/` (test data only, never tokens).
- Settings: `Tests\ArraySettingsStore` and `Tests\ReversingCipher`.
- Database: define `sqlQuery`, `sqlInsert`, `sqlStatement` stubs inside the namespace of the
  service under test (see `tests/Core/AuditServiceTest.php`).
- `tests/Core/FeatureRegistryTest.php` and `TranslationCoverageTest.php` check every feature's
  registration files, so run the whole suite before handing over.

## 7. Shared files

Owned by 01-base. Other features edit them only additively and list the edit in their result:

- `templates/core/icons.html.twig` (add a `<symbol>`), `public/assets/css/dor.css` (prefer a
  feature CSS file), `version.php` (patch bump), this file (append to a section), `docs/es/README.md`
  (add the link to the feature chapter).

## 8. Security checklist per endpoint

ACL at every entry point (`patients/demo` search/import/open, `patients/med` documents and
publishing, `admin/super` settings, Profesionales, Mapeo ATC). CSRF on every POST. Bound SQL
parameters only. Escape all output. Received documents are untrusted: text only, PDFs served with
`application/pdf` and `Content-Disposition`. No secrets or tokens in logs, audit, fixtures, docs.
